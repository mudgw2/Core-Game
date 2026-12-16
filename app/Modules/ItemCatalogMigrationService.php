<?php
declare(strict_types=1);

namespace Core\Modules;

use RuntimeException;

/** Applies additive item-definition migrations without replacing live catalog data. */
final class ItemCatalogMigrationService
{
    public function __construct(
        private string $contentDir,
        private string $migrationFile,
        private string $backupDir
    ) {
        $this->contentDir = rtrim($this->contentDir, '/');
        $this->backupDir = rtrim($this->backupDir, '/');
    }

    /**
     * Add only definitions whose stable IDs are absent. Existing definitions, including
     * conflicting/custom definitions with the same ID, are never overwritten.
     */
    public function apply(): array
    {
        $catalogPath = $this->contentDir . '/items.json';
        if (!is_file($catalogPath) || !is_file($this->migrationFile)) {
            throw new RuntimeException('Item catalog or additive migration file is unavailable.');
        }
        if (!is_dir($this->contentDir) || !is_writable($this->contentDir)) {
            throw new RuntimeException('Item catalog directory is not writable.');
        }

        // Share the same lock as ContentManagementService so migrations cannot race edits.
        $lock = \Core\Storage\LockFile::open($this->contentDir . '/.content-management.lock');
        if ($lock === false) throw new RuntimeException('Could not open the content management lock.');
        try {
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('Could not acquire the content management lock.');
            $currentBytes = @file_get_contents($catalogPath);
            if ($currentBytes === false) throw new RuntimeException('Could not read the current item catalog.');
            $current = json_decode($currentBytes, true, 512, JSON_THROW_ON_ERROR);
            $migration = json_decode((string)file_get_contents($this->migrationFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($current) || ($current['schema_version'] ?? null) !== 1 || !is_array($current['entries'] ?? null)) {
                throw new RuntimeException('Current item catalog has an invalid structure; migration made no changes.');
            }
            if (!is_array($migration) || ($migration['schema_version'] ?? null) !== 1 || !is_array($migration['entries'] ?? null)) {
                throw new RuntimeException('Additive item migration has an invalid structure; migration made no changes.');
            }

            $added = [];
            $preserved = [];
            foreach ($migration['entries'] as $id => $definition) {
                if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $id) || !is_array($definition)) {
                    throw new RuntimeException('Additive item migration contains an invalid item definition.');
                }
                if (array_key_exists($id, $current['entries'])) {
                    $preserved[] = $id;
                    continue;
                }
                $current['entries'][$id] = $definition;
                $added[] = $id;
            }

            if ($added === []) {
                return ['changed' => false, 'added' => [], 'preserved_existing' => $preserved, 'revision' => (int)($current['revision'] ?? 1)];
            }

            $revision = is_int($current['revision'] ?? null) && $current['revision'] > 0 ? $current['revision'] : 1;
            if (!is_dir($this->backupDir) && !@mkdir($this->backupDir, 0770, true) && !is_dir($this->backupDir)) {
                throw new RuntimeException('Could not create item catalog backup directory; migration made no changes.');
            }
            $backupPath = $this->backupDir . '/items_pre_0.1.258_r' . $revision . '_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.json';
            if (@file_put_contents($backupPath, $currentBytes, LOCK_EX) === false) {
                throw new RuntimeException('Could not back up the current item catalog; migration made no changes.');
            }
            $backupBytes = @file_get_contents($backupPath);
            if ($backupBytes === false || !hash_equals(hash('sha256', $currentBytes), hash('sha256', $backupBytes))) {
                @unlink($backupPath);
                throw new RuntimeException('Item catalog backup verification failed; migration made no changes.');
            }

            $current['revision'] = $revision + 1;
            $current['content_version'] = '0.1.258';
            $current['updated_at'] = gmdate('c');
            $json = json_encode($current, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) . PHP_EOL;
            $tempPath = $catalogPath . '.migration-' . bin2hex(random_bytes(8)) . '.tmp';
            if (@file_put_contents($tempPath, $json, LOCK_EX) === false) throw new RuntimeException('Could not write the merged item catalog; original remains active.');
            try {
                $verified = json_decode((string)file_get_contents($tempPath), true, 512, JSON_THROW_ON_ERROR);
                if ($verified !== $current) throw new RuntimeException('Merged item catalog verification failed; original remains active.');
                if (!@rename($tempPath, $catalogPath)) throw new RuntimeException('Could not activate merged item catalog; original remains active.');
            } finally {
                if (is_file($tempPath)) @unlink($tempPath);
            }

            return ['changed' => true, 'added' => $added, 'preserved_existing' => $preserved, 'revision' => $current['revision'], 'backup_file' => basename($backupPath)];
        } finally {
            @flock($lock, LOCK_UN);
            @fclose($lock);
        }
    }
}
