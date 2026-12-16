<?php
declare(strict_types=1);
$root = __DIR__;
$expectedVersion = '0.1.319';
$files = ['app/Application.php' => '1bb790aa0071e15b04af6e09a58b53c75c64b59c18dedd05368e0739f6acf694',
    'player/planetary-environment.js' => 'beb15e130739b8eeec2daac752405109314b11b94e0a79a9515ce1dca662bedc',
    'config/version.php' => '2600962a6cc37664a1a463f9f4ef3cd65d2262b9a08e9741cac302b76dbbbfb2'];
$versionFile = $root . '/config/version.php';
$currentVersion = is_file($versionFile) ? require $versionFile : null;
if ($currentVersion !== $expectedVersion) { fwrite(STDERR, "ERROR: Expected CORE {$expectedVersion}; found " . (string)$currentVersion . ". No files changed.\n"); exit(1); }
foreach ($files as $relative => $expectedHash) {
    $target = $root . '/' . $relative;
    if (!is_file($target) || !hash_equals($expectedHash, hash_file('sha256', $target))) {
        fwrite(STDERR, "ERROR: Source mismatch for {$relative}. No files changed.\n"); exit(1);
    }
}
$backup = $root . '/storage/backups/patch-0.1.320-' . gmdate('Ymd-His');
if (!mkdir($backup, 0775, true) && !is_dir($backup)) { fwrite(STDERR, "ERROR: Could not create automatic code backup. No files changed.\n"); exit(1); }
$staged = [];
try {
    foreach (array_keys($files) as $relative) {
        $target = $root . '/' . $relative;
        $patch = $root . '/patch/' . $relative;
        if (!is_file($patch)) throw new RuntimeException("Missing patch file: {$relative}");
        $backupTarget = $backup . '/' . $relative;
        if (!is_dir(dirname($backupTarget))) mkdir(dirname($backupTarget), 0775, true);
        if (!copy($target, $backupTarget)) throw new RuntimeException("Could not back up {$relative}");
        $temp = $target . '.core320-' . bin2hex(random_bytes(4));
        if (file_put_contents($temp, file_get_contents($patch), LOCK_EX) === false) throw new RuntimeException("Could not stage {$relative}");
        $staged[$relative] = $temp;
    }
    foreach ($staged as $relative => $temp) {
        if (!rename($temp, $root . '/' . $relative)) throw new RuntimeException("Could not activate {$relative}");
    }
    if ((require $versionFile) !== '0.1.320') throw new RuntimeException('Release version verification failed after activation.');
} catch (Throwable $e) {
    foreach (array_keys($files) as $relative) {
        $saved = $backup . '/' . $relative;
        if (is_file($saved)) copy($saved, $root . '/' . $relative);
    }
    foreach ($staged as $temp) if (is_file($temp)) unlink($temp);
    fwrite(STDERR, 'ERROR: Patch activation failed; automatic rollback attempted: ' . $e->getMessage() . "\n"); exit(1);
}
echo 'CORE 0.1.320 installed. Updated ' . count($files) . " code files.\n";
echo 'Automatic code backup: ' . substr($backup, strlen($root) + 1) . "\n";
