<?php
declare(strict_types=1);

$root = dirname(__DIR__);
define('CORE_ROOT', $root);
require $root . '/bootstrap.php';
use Core\Modules\Accounts\PlayerAccountStore;

$base = sys_get_temp_dir() . '/core-account-storage-' . bin2hex(random_bytes(6));
if (!mkdir($base, 0700, true)) throw new RuntimeException('Could not create test directory.');
$file = $base . '/player-accounts.json';
$passed = 0;
$check = static function (bool $condition, string $name) use (&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $name);
    $passed++;
    echo "PASS: {$name}\n";
};
try {
    $store = new PlayerAccountStore($file, 200);
    $store->transact(static function (array $accounts, callable $save): void { $accounts['usr_test'] = ['id'=>'usr_test','email'=>'test@example.invalid']; $save($accounts); });
    $saved = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $check(isset($saved['usr_test']), 'atomic account create persists valid JSON');

    $before = hash_file('sha256', $file);
    file_put_contents($file, '{broken');
    $corruptHash = hash_file('sha256', $file);
    try { $store->transact(static fn(array $accounts, callable $save) => null); $thrown = false; }
    catch (RuntimeException) { $thrown = true; }
    $check($thrown && hash_file('sha256', $file) === $corruptHash, 'corrupt account JSON fails closed without overwrite');

    file_put_contents($file, json_encode($saved, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    $lock = fopen($file . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Could not prepare lock contention test.');
    try { $storeBusy = new PlayerAccountStore($file, 150); try { $storeBusy->transact(static fn(array $accounts, callable $save) => null); $busy = false; } catch (RuntimeException $e) { $busy = str_contains($e->getMessage(), 'busy'); } }
    finally { flock($lock, LOCK_UN); fclose($lock); }
    $check($busy, 'lock contention returns bounded timeout');

    $store->transact(static function (array $accounts, callable $save): void { $accounts['usr_test']['status'] = 'active'; $save($accounts); });
    $after = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $check(($after['usr_test']['status'] ?? null) === 'active', 'account storage recovers after lock release');
    echo "RESULT: {$passed} PASS, 0 FAIL\n";
} finally {
    foreach (glob($base . '/*') ?: [] as $path) @unlink($path);
    @rmdir($base);
}
