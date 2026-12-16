<?php
declare(strict_types=1);

namespace Core\Modules\Accounts;

use Core\Core\Logger;
use JsonException;
use RuntimeException;
use Throwable;

/** Single, fail-closed persistence boundary for player-accounts.json. */
final class PlayerAccountStore
{
    public function __construct(private readonly string $file, private readonly int $lockTimeoutMs = 3000) {}

    public function transact(callable $operation): mixed
    {
        $directory = dirname($this->file);
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            $this->fail('Account storage directory is unavailable', ['directory' => $directory]);
            throw new RuntimeException('Account storage is unavailable (directory).');
        }

        $lockPath = $this->file . '.lock';
        $lock = @fopen($lockPath, 'c');
        if ($lock === false && is_file($lockPath) && is_readable($lockPath)) $lock = @fopen($lockPath, 'r');
        if ($lock === false) {
            $this->fail('Account storage lock file could not be opened', $this->diagnostics($lockPath));
            throw new RuntimeException('Account storage is unavailable (lock file).');
        }

        $started = hrtime(true);
        $acquired = false;
        try {
            do {
                if (@flock($lock, LOCK_EX | LOCK_NB)) { $acquired = true; break; }
                usleep(50000);
            } while (((hrtime(true) - $started) / 1_000_000) < $this->lockTimeoutMs);

            if (!$acquired) {
                $waitMs = (int)((hrtime(true) - $started) / 1_000_000);
                $this->fail('Account storage lock acquisition timed out', $this->diagnostics($lockPath) + ['wait_ms' => $waitMs, 'timeout_ms' => $this->lockTimeoutMs]);
                throw new RuntimeException('Account storage is busy. Please retry shortly.');
            }

            $accounts = $this->readUnlocked();
            return $operation($accounts, function (array $next): void { $this->writeUnlocked($next); });
        } catch (Throwable $e) {
            if (!$e instanceof RuntimeException || !in_array($e->getMessage(), ['Account storage is busy. Please retry shortly.', 'Account storage is unavailable (directory).', 'Account storage is unavailable (lock file).'], true)) {
                Logger::error('Player account storage transaction failed', ['file' => basename($this->file), 'exception' => $e::class, 'error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            }
            throw $e;
        } finally {
            if ($acquired) @flock($lock, LOCK_UN);
            @fclose($lock);
        }
    }

    private function readUnlocked(): array
    {
        if (!file_exists($this->file)) return [];
        $raw = @file_get_contents($this->file);
        if ($raw === false) {
            $this->fail('Player account data could not be read', ['file' => basename($this->file), 'readable' => is_readable($this->file)]);
            throw new RuntimeException('Account data could not be read. No account changes were made.');
        }
        try { $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (JsonException $e) {
            $this->fail('Player account JSON is corrupt; refusing to treat it as empty', ['file' => basename($this->file), 'json_error' => $e->getMessage(), 'bytes' => strlen($raw)]);
            throw new RuntimeException('Account data is invalid. No account changes were made.', 0, $e);
        }
        if (!is_array($data)) {
            $this->fail('Player account JSON has an invalid root type', ['file' => basename($this->file)]);
            throw new RuntimeException('Account data has an invalid structure. No account changes were made.');
        }
        return $data;
    }

    private function writeUnlocked(array $accounts): void
    {
        try { $json = json_encode($accounts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL; }
        catch (JsonException $e) { throw new RuntimeException('Account data could not be encoded.', 0, $e); }
        $directory = dirname($this->file);
        $temporary = @tempnam($directory, '.core-accounts-');
        if ($temporary === false) {
            $this->fail('Player account temporary file could not be created', ['directory' => $directory, 'writable' => is_writable($directory)]);
            throw new RuntimeException('Account data could not be saved (temporary file).');
        }
        try {
            $handle = @fopen($temporary, 'wb');
            if ($handle === false) throw new RuntimeException('Account temporary file could not be opened.');
            try {
                $length = strlen($json); $offset = 0;
                while ($offset < $length) {
                    $written = fwrite($handle, substr($json, $offset));
                    if ($written === false || $written === 0) throw new RuntimeException('Account data write was incomplete.');
                    $offset += $written;
                }
                if (!fflush($handle)) throw new RuntimeException('Account data could not be flushed.');
                if (function_exists('fsync') && !@fsync($handle)) throw new RuntimeException('Account data could not be synchronized.');
            } finally { fclose($handle); }
            @chmod($temporary, 0660);
            $verifyRaw = @file_get_contents($temporary);
            if (!is_string($verifyRaw) || !hash_equals(hash('sha256', $json), hash('sha256', $verifyRaw))) throw new RuntimeException('Account temporary file verification failed.');
            try { $verified = json_decode($verifyRaw, true, 512, JSON_THROW_ON_ERROR); }
            catch (JsonException $e) { throw new RuntimeException('Account temporary JSON verification failed.', 0, $e); }
            if ($verified !== $accounts) throw new RuntimeException('Account temporary data did not match the requested data.');
            if (!@rename($temporary, $this->file)) throw new RuntimeException('Account data could not be atomically replaced.');
            $temporary = '';
            $saved = @file_get_contents($this->file);
            if (!is_string($saved) || !hash_equals(hash('sha256', $json), hash('sha256', $saved))) {
                $this->fail('Player account post-commit verification failed', ['file' => basename($this->file)]);
                throw new RuntimeException('Account save could not be verified.');
            }
        } catch (Throwable $e) {
            Logger::error('Player account atomic write failed', ['file' => basename($this->file), 'exception' => $e::class, 'error' => $e->getMessage(), 'directory_writable' => is_writable($directory)]);
            throw $e;
        } finally { if ($temporary !== '') @unlink($temporary); }
    }

    private function diagnostics(string $lockPath): array
    {
        $last = error_get_last();
        return ['lock_file' => basename($lockPath), 'directory_exists' => is_dir(dirname($lockPath)), 'directory_readable' => is_readable(dirname($lockPath)), 'directory_writable' => is_writable(dirname($lockPath)), 'lock_exists' => file_exists($lockPath), 'lock_readable' => is_readable($lockPath), 'lock_writable' => is_writable($lockPath), 'php_error' => $last['message'] ?? null];
    }

    private function fail(string $message, array $context): void { Logger::error($message, $context + ['storage' => 'player-accounts']); }
}
