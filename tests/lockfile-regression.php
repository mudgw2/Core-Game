<?php
declare(strict_types=1);

/** Focused regression checks for CORE 0.1.318 lock handling and ocean shader. */
$root = dirname(__DIR__);
require_once $root . '/app/Storage/LockFile.php';
$directory = sys_get_temp_dir() . '/core-lockfile-regression-' . bin2hex(random_bytes(6));
if (!mkdir($directory, 0770, true) && !is_dir($directory)) throw new RuntimeException('Cannot create test directory.');
try {
    $existing = $directory . '/existing.lock';
    file_put_contents($existing, '');
    chmod($existing, 0444);
    $handle = Core\Storage\LockFile::open($existing);
    if (!is_resource($handle) || !flock($handle, LOCK_EX | LOCK_NB)) throw new RuntimeException('Existing read-only lock file could not be exclusively locked.');
    flock($handle, LOCK_UN);
    fclose($handle);
    if ((fileperms($existing) & 0777) !== 0444) throw new RuntimeException('Existing lock permissions were unexpectedly changed.');

    $created = $directory . '/created.lock';
    $handle = Core\Storage\LockFile::open($created);
    if (!is_resource($handle) || !flock($handle, LOCK_EX | LOCK_NB)) throw new RuntimeException('New lock file could not be created and locked.');
    flock($handle, LOCK_UN);
    fclose($handle);

    foreach ([
        '/app/Simulation/SimulationClock.php',
        '/app/Modules/ItemCatalogMigrationService.php',
        '/app/Modules/ContentManagementService.php',
        '/app/Modules/ContentDeletionService.php',
        '/app/Modules/ContentIntegrityRepairService.php',
    ] as $relative) {
        $source = (string)file_get_contents($root . $relative);
        if (!str_contains($source, 'LockFile::open(')) throw new RuntimeException('LockFile helper is not used by ' . $relative);
    }
    $shader = (string)file_get_contents($root . '/player/planetary-environment.js');
    if (substr_count($shader, 'vec3 tangentB=normalize(cross(radial,tangentA));') !== 1) throw new RuntimeException('Ocean shader tangentB declaration is not unique.');
    echo "PASS: existing read-only lock files\nPASS: new lock creation\nPASS: all shared lock consumers\nPASS: ocean shader declaration\n";
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}
