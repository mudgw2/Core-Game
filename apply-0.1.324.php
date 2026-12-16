<?php
declare(strict_types=1);

$root = __DIR__;
$expectedVersion = '0.1.323';
$targetVersion = '0.1.324';
$files = [
    'player/planetary-environment.js' => '81f5d3b89d5345380a1bada70cac2ec76d27942c5f9a8636dadc803599506e0b',
    'config/version.php' => 'f36ef13695ad615c78ddf4effdadccdbdb07eb9715618c368c571dbe2efb3c00',
    'tests/run.php' => '072499685598753efb5d2c5aa020e84cc920ff8e0e363d91034aa1b64eb3721b',
];
$versionFile = $root . '/config/version.php';
$currentVersion = is_file($versionFile) ? require $versionFile : null;
if ($currentVersion !== $expectedVersion) {
    fwrite(STDERR, "ERROR: Expected CORE {$expectedVersion}; found " . (string)$currentVersion . ". No files changed.\n");
    exit(1);
}
foreach ($files as $relative => $expectedHash) {
    $target = $root . '/' . $relative;
    if (!is_file($target) || !hash_equals($expectedHash, hash_file('sha256', $target))) {
        fwrite(STDERR, "ERROR: Source mismatch for {$relative}. No files changed.\n");
        exit(1);
    }
}

$backup = $root . '/storage/backups/patch-' . $targetVersion . '-' . gmdate('Ymd-His');
if (!mkdir($backup, 0775, true) && !is_dir($backup)) {
    fwrite(STDERR, "ERROR: Could not create automatic code backup. No files changed.\n");
    exit(1);
}
$staged = [];
try {
    foreach (array_keys($files) as $relative) {
        $target = $root . '/' . $relative;
        $patch = $root . '/patch/' . $relative;
        if (!is_file($patch)) throw new RuntimeException("Missing patch file: {$relative}");
        $backupTarget = $backup . '/' . $relative;
        if (!is_dir(dirname($backupTarget)) && !mkdir(dirname($backupTarget), 0775, true) && !is_dir(dirname($backupTarget))) {
            throw new RuntimeException("Could not create backup directory for {$relative}");
        }
        if (!copy($target, $backupTarget)) throw new RuntimeException("Could not back up {$relative}");
        $temp = $target . '.core324-' . bin2hex(random_bytes(4));
        $contents = file_get_contents($patch);
        if ($contents === false || file_put_contents($temp, $contents, LOCK_EX) === false) {
            throw new RuntimeException("Could not stage {$relative}");
        }
        $staged[$relative] = $temp;
    }
    foreach ($staged as $relative => $temp) {
        if (!rename($temp, $root . '/' . $relative)) throw new RuntimeException("Could not activate {$relative}");
    }
    if ((require $versionFile) !== $targetVersion) throw new RuntimeException('Release version verification failed after activation.');
} catch (Throwable $e) {
    foreach (array_keys($files) as $relative) {
        $saved = $backup . '/' . $relative;
        if (is_file($saved)) copy($saved, $root . '/' . $relative);
    }
    foreach ($staged as $temp) if (is_file($temp)) unlink($temp);
    fwrite(STDERR, 'ERROR: Patch activation failed; automatic rollback attempted: ' . $e->getMessage() . "\n");
    exit(1);
}

echo "CORE {$targetVersion} installed. Updated " . count($files) . " files.\n";
echo 'Automatic code backup: ' . substr($backup, strlen($root) + 1) . "\n";
