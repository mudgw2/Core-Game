<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$expectedVersion = '0.1.322';
$targetVersion = '0.1.323';
$patchDirectory = __DIR__ . '/patch-0.1.323';
$files = [
    'player/system-view.js' => '8def858dd8249997a4aad8718a6a26e58710fd0c47b2232bf958a49b701e15f1',
    'player/astronomical-environment.js' => '9539cfe5b93532bf50fc57d4e64346f31d45d7c71b9ede1ab8ed684219e787ce',
    'tests/run.php' => '072499685598753efb5d2c5aa020e84cc920ff8e0e363d91034aa1b64eb3721b',
    'tests/hover-disabled-regression.php' => 'e529a632cb27973ba14c5d789acad4f6f3d7472755f35c9e500c48e9f5d488af',
    'config/version.php' => 'f36ef13695ad615c78ddf4effdadccdbdb07eb9715618c368c571dbe2efb3c00',
];

$remoteAddress = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$privateAddress = $remoteAddress === '127.0.0.1' || $remoteAddress === '::1'
    || (filter_var($remoteAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
        && (str_starts_with($remoteAddress, '10.')
            || str_starts_with($remoteAddress, '192.168.')
            || (preg_match('/^172\.(1[6-9]|2[0-9]|3[01])\./', $remoteAddress) === 1)));
if (!$privateAddress) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Update installation is restricted to a local/private network connection.';
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['core_update_csrf'])) $_SESSION['core_update_csrf'] = bin2hex(random_bytes(32));

$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$versionFile = $root . '/config/version.php';
$currentVersion = is_file($versionFile) ? (string)require $versionFile : 'unknown';
$error = '';
$success = '';
$backupName = '';

$createFullSnapshot = static function (string $projectRoot): string {
    if (!class_exists(ZipArchive::class)) throw new RuntimeException('PHP ZipArchive is not enabled. No project files were changed.');
    $stamp = gmdate('Ymd-His');
    $filename = 'CORE-full-backup-' . $stamp . '.zip';
    $destination = $projectRoot . '/' . $filename;
    $temporary = $destination . '.tmp';
    $zip = new ZipArchive();
    $opened = $zip->open($temporary, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if ($opened !== true) throw new RuntimeException('Could not create the full-project ZIP snapshot (ZipArchive code ' . (string)$opened . ').');

    $excludedDirectories = [
        'storage/cache', 'storage/sessions', 'storage/tmp', 'storage/logs',
        'update/patch-0.1.323'
    ];
    $excludedFiles = [
        'update/install-0.1.323.php'
    ];
    $addDirectory = static function (string $directory, string $relative) use (&$addDirectory, $zip, $excludedDirectories, $excludedFiles): void {
        $entries = scandir($directory);
        if ($entries === false) throw new RuntimeException('Could not read project directory while creating snapshot: ' . $relative);
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $absolute = $directory . DIRECTORY_SEPARATOR . $entry;
            $childRelative = ltrim($relative . '/' . $entry, '/');
            if (in_array($childRelative, $excludedDirectories, true)) continue;
            if (in_array($childRelative, $excludedFiles, true)) continue;
            if (strtolower(pathinfo($entry, PATHINFO_EXTENSION)) === 'zip' || preg_match('/^CORE-full-backup-.*\.zip(?:\.tmp)?$/i', $entry)) continue;
            if (str_ends_with($entry, '~') || str_starts_with($entry, '.#')) continue;
            if (is_link($absolute)) continue;
            if (is_dir($absolute)) {
                $addDirectory($absolute, $childRelative);
                continue;
            }
            if (is_file($absolute) && !$zip->addFile($absolute, $childRelative)) {
                throw new RuntimeException('Could not add file to full-project snapshot: ' . $childRelative);
            }
        }
    };

    try {
        $addDirectory($projectRoot, '');
        if (!$zip->close()) throw new RuntimeException('Could not finalize the full-project ZIP snapshot.');
        if (!is_file($temporary) || filesize($temporary) < 1024) throw new RuntimeException('The full-project ZIP snapshot is unexpectedly small.');
        if (!rename($temporary, $destination)) throw new RuntimeException('Could not publish the completed full-project ZIP snapshot.');
    } catch (Throwable $exception) {
        $zip->close();
        if (is_file($temporary)) unlink($temporary);
        throw $exception;
    }

    // Retain the five newest full snapshots; never include an archive inside another archive.
    $archives = glob($projectRoot . '/CORE-full-backup-*.zip') ?: [];
    usort($archives, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
    foreach (array_slice($archives, 5) as $oldArchive) @unlink($oldArchive);
    return $filename;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $submittedToken = (string)($_POST['csrf'] ?? '');
    if (!hash_equals((string)$_SESSION['core_update_csrf'], $submittedToken)) {
        $error = 'Security token expired. Reload this page and try again.';
    } elseif ($currentVersion !== $expectedVersion) {
        $error = 'Version check failed. Expected CORE ' . $expectedVersion . ', found ' . $currentVersion . '. No files changed.';
    } elseif (!class_exists(ZipArchive::class)) {
        $error = 'PHP ZipArchive is not enabled. No files changed; enable the PHP zip extension before installing.';
    } else {
        $codeBackup = $root . '/storage/backups/patch-' . $targetVersion . '-' . gmdate('Ymd-His');
        $staged = [];
        $backedUp = [];
        try {
            foreach ($files as $relative => $expectedHash) {
                $source = $patchDirectory . '/' . $relative;
                if (!is_file($source) || !hash_equals($expectedHash, hash_file('sha256', $source))) {
                    throw new RuntimeException('Patch payload missing or hash mismatch: ' . $relative . '. No project files changed.');
                }
            }
            if (!mkdir($codeBackup, 0775, true) && !is_dir($codeBackup)) throw new RuntimeException('Could not create automatic code rollback folder.');
            foreach (array_keys($files) as $relative) {
                $target = $root . '/' . $relative;
                if (!is_file($target)) throw new RuntimeException('Required target file is missing: ' . $relative);
                $saved = $codeBackup . '/' . $relative;
                if (!is_dir(dirname($saved)) && !mkdir(dirname($saved), 0775, true) && !is_dir(dirname($saved))) {
                    throw new RuntimeException('Could not create rollback directory for ' . $relative);
                }
                if (!copy($target, $saved)) throw new RuntimeException('Could not back up ' . $relative);
                $backedUp[] = $relative;
            }

            // The full-project snapshot is created before any live code is changed.
            $backupName = $createFullSnapshot($root);

            foreach (array_keys($files) as $relative) {
                $target = $root . '/' . $relative;
                $source = $patchDirectory . '/' . $relative;
                $temporary = $target . '.core323-' . bin2hex(random_bytes(5));
                $contents = file_get_contents($source);
                if ($contents === false || file_put_contents($temporary, $contents, LOCK_EX) === false) {
                    throw new RuntimeException('Could not stage update file: ' . $relative);
                }
                $staged[$relative] = $temporary;
            }
            foreach ($staged as $relative => $temporary) {
                if (!rename($temporary, $root . '/' . $relative)) throw new RuntimeException('Could not activate update file: ' . $relative);
            }
            if ((string)require $versionFile !== $targetVersion) throw new RuntimeException('Post-install version verification failed.');
            $_SESSION['core_update_csrf'] = bin2hex(random_bytes(32));
            $success = 'CORE ' . $targetVersion . ' installed successfully. Full-project snapshot: ' . $backupName . '. Code rollback copy: ' . substr($codeBackup, strlen($root) + 1) . '.';
            // Remove staged payload and this one-time installer after successful activation.
            $removeTree = static function (string $path) use (&$removeTree): void {
                if (!is_dir($path)) return;
                foreach (scandir($path) ?: [] as $entry) {
                    if ($entry === '.' || $entry === '..') continue;
                    $child = $path . DIRECTORY_SEPARATOR . $entry;
                    if (is_dir($child) && !is_link($child)) $removeTree($child); else @unlink($child);
                }
                @rmdir($path);
            };
            $removeTree($patchDirectory);
            @unlink(__FILE__);
        } catch (Throwable $exception) {
            foreach ($backedUp as $relative) {
                $saved = $codeBackup . '/' . $relative;
                if (is_file($saved)) @copy($saved, $root . '/' . $relative);
            }
            foreach ($staged as $temporary) if (is_file($temporary)) @unlink($temporary);
            $error = 'Update was not completed. Automatic rollback was attempted. ' . $exception->getMessage();
        }
    }
}

header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CORE update <?= $escape($targetVersion) ?></title>
<style>body{margin:0;background:#09121d;color:#e7f0f7;font:15px/1.6 system-ui,sans-serif}main{max-width:760px;margin:8vh auto;padding:28px;background:#132235;border:1px solid #2d4359;border-radius:14px}h1{margin:4px 0 14px}p{color:#bdccda}.status{padding:14px;border-radius:8px;background:#0b1826}.error{color:#ffd1d5;background:#351a22}.success{color:#b9f5d7;background:#123126}button{padding:12px 18px;border:0;border-radius:7px;background:#64d8e7;color:#06131b;font-weight:800;cursor:pointer}a{color:#7fe5f1}</style></head>
<body><main><p>CORE WORKBENCH · SOFTWARE UPDATE</p><h1>Install CORE <?= $escape($targetVersion) ?></h1>
<?php if ($success !== ''): ?><p class="status success"><?= $escape($success) ?></p><p><a href="../index.php">Return to the Workbench</a></p>
<?php else: ?>
<p class="status <?= $error !== '' ? 'error' : '' ?>"><?= $error !== '' ? $escape($error) : 'Current version: ' . $escape($currentVersion) . '. This update disables unreliable hover picking while retaining click-to-select in System View.' ?></p>
<p><strong>Backup behaviour:</strong> a timestamped ZIP of project source, configuration, tests, documentation, and persistent game data is created in the project root before code changes. Runtime logs, caches, sessions, temporary files, and ZIP archives are excluded. The newest five full snapshots are retained.</p>
<p><strong>Data safety:</strong> this patch does not modify universe, world, character, inventory, item catalogue, recipe, or account records.</p>
<?php if ($currentVersion === $expectedVersion && class_exists(ZipArchive::class)): ?>
<form method="post"><input type="hidden" name="csrf" value="<?= $escape((string)$_SESSION['core_update_csrf']) ?>"><button type="submit">Create full backup and install update</button></form>
<?php elseif (!class_exists(ZipArchive::class)): ?><p class="status error">PHP ZipArchive is not enabled; no files have been changed.</p>
<?php else: ?><p>Installer requires CORE <?= $escape($expectedVersion) ?> exactly. No files have been changed.</p><?php endif; ?>
<?php endif; ?></main></body></html>
