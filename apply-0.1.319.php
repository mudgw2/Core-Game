<?php
declare(strict_types=1);

/**
 * CORE 0.1.319 — planetary scene unit-scale correction.
 * Applies only to code files. No world, character, inventory, or JSON data is changed.
 */
$root = __DIR__;
$expectedVersion = '0.1.318';
$versionFile = $root . '/config/version.php';
if (!is_file($versionFile)) {
    fwrite(STDERR, "ERROR: Run this installer from the CORE application root.\n");
    exit(1);
}
$currentVersion = require $versionFile;
if ($currentVersion !== $expectedVersion) {
    fwrite(STDERR, "ERROR: Expected CORE {$expectedVersion}; found " . (string)$currentVersion . ". No files changed.\n");
    exit(1);
}
$files = [
    'player/world.js' => [
        'source' => __DIR__ . '/patch/player/world.js',
        'sha256' => '1dc4072708125650f0d878fe0d89da39fc65ff27544a4094f33caa77fa96fe38',
    ],
    'player/planetary-environment.js' => [
        'source' => __DIR__ . '/patch/player/planetary-environment.js',
        'sha256' => 'aff2463be44b46a3e705a887a9bb0cc5e273498afdaac966dbd89cca95c61d0e',
    ],
    'config/version.php' => [
        'source' => __DIR__ . '/patch/config/version.php',
        'sha256' => '3a70d02f9fd9035668ace71eb12d8b461973060bfc27e26ddf9b215d712c4fe2',
    ],
    'tests/run.php' => [
        'source' => __DIR__ . '/patch/tests/run.php',
        'sha256' => '88289bda75abef3eadb7dde6ff2b3a567a6a2029d95d57fa6f978c43a95ad819',
    ],
];
foreach ($files as $relative => $entry) {
    $target = $root . '/' . $relative;
    if (!is_file($target) || !is_file($entry['source'])) {
        fwrite(STDERR, "ERROR: Required file missing: {$relative}. No files changed.\n");
        exit(1);
    }
    if (!hash_equals($entry['sha256'], hash_file('sha256', $target))) {
        fwrite(STDERR, "ERROR: {$relative} does not match the verified 0.1.318 source. No files changed.\n");
        exit(1);
    }
}
$backupDir = $root . '/storage/backups/patch-0.1.319-' . date('Ymd-His');
if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true) && !is_dir($backupDir)) {
    fwrite(STDERR, "ERROR: Cannot create automatic code backup. No files changed.\n");
    exit(1);
}
$originals = [];
foreach ($files as $relative => $entry) {
    $target = $root . '/' . $relative;
    $originals[$relative] = file_get_contents($target);
    $backup = $backupDir . '/' . $relative;
    if (!is_dir(dirname($backup))) mkdir(dirname($backup), 0750, true);
    if (file_put_contents($backup, $originals[$relative], LOCK_EX) === false) {
        fwrite(STDERR, "ERROR: Cannot complete automatic backup. No files changed.\n");
        exit(1);
    }
}
$written = [];
try {
    foreach ($files as $relative => $entry) {
        $target = $root . '/' . $relative;
        $bytes = file_get_contents($entry['source']);
        if ($bytes === false) throw new RuntimeException("Cannot read patch payload: {$relative}");
        $tmp = $target . '.patch-0.1.319.tmp';
        $mode = fileperms($target) & 0777;
        if (file_put_contents($tmp, $bytes, LOCK_EX) !== strlen($bytes)) {
            @unlink($tmp);
            throw new RuntimeException("Cannot write temporary file: {$relative}");
        }
        @chmod($tmp, $mode);
        if (!rename($tmp, $target)) {
            @unlink($tmp);
            throw new RuntimeException("Atomic replacement failed: {$relative}");
        }
        $written[] = $relative;
    }
    if ((require $versionFile) !== '0.1.319') {
        throw new RuntimeException('Version activation check failed.');
    }
} catch (Throwable $e) {
    foreach (array_reverse($written) as $relative) {
        $target = $root . '/' . $relative;
        $tmp = $target . '.rollback.tmp';
        file_put_contents($tmp, $originals[$relative], LOCK_EX);
        rename($tmp, $target);
    }
    fwrite(STDERR, "ERROR: Patch activation failed and code files were rolled back: " . $e->getMessage() . "\n");
    exit(1);
}
echo "CORE 0.1.319 installed. Updated " . count($written) . " code files.\n";
echo "Automatic code backup: " . substr($backupDir, strlen($root) + 1) . "\n";
echo "No world or player data was modified.\n";
