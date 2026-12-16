<?php
declare(strict_types=1);

/**
 * CORE dependency-free test runner. All persistence tests use a temporary directory.
 * Run from the project root: php tests/run.php
 */
if (!defined('CORE_ROOT')) define('CORE_ROOT', dirname(__DIR__));
spl_autoload_register(static function (string $class): void {
    $prefix = 'Core\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = CORE_ROOT . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) require_once $file;
});

use Core\Modules\Universe\UniverseGenerator;
use Core\Modules\Universe\WorldGenerator;
use Core\Modules\Universe\UniverseService;
use Core\Storage\JsonStorage;
use Core\Modules\UniverseBackupService;
use Core\Modules\ContentCatalog;
use Core\Modules\ContentManagementService;
use Core\Modules\ContentDependencyService;
use Core\Modules\Characters\CharacterService;
use Core\Modules\Characters\CharacterScanService;
use Core\Modules\Characters\CharacterDiscoveryService;
use Core\Modules\Characters\CharacterCraftingService;

$passed = 0;
$failed = 0;
$failures = [];
$results = [];
$test = static function (string $name, callable $body) use (&$passed, &$failed, &$failures, &$results): void {
    try {
        $body();
        $passed++;
        $results[] = ['name' => $name, 'status' => 'PASS', 'details' => 'Passed'];
        if (!defined('CORE_QA_API_MODE')) echo "PASS  {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        $failures[] = [$name, $e->getMessage()];
        $results[] = ['name' => $name, 'status' => 'FAIL', 'details' => $e->getMessage()];
        if (!defined('CORE_QA_API_MODE')) echo "FAIL  {$name}: {$e->getMessage()}\n";
    }
};
$assert = static function (bool $condition, string $message = 'Assertion failed'): void {
    if (!$condition) throw new RuntimeException($message);
};
$equal = static function (mixed $expected, mixed $actual, string $message = ''): void {
    if ($expected !== $actual) {
        throw new RuntimeException(($message !== '' ? $message . ': ' : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
};

if (session_status() !== PHP_SESSION_ACTIVE) session_start();



$test('Constellation and System views distinguish Constellations, Star Systems, and Worlds without changing persisted keys', static function () use ($assert): void {
    $view = file_get_contents(CORE_ROOT . '/player/game.php');
    $script = file_get_contents(CORE_ROOT . '/player/player.js');
    $selection = file_get_contents(CORE_ROOT . '/player/selection.php');
    $assert(str_contains($view, '<dt>Constellations</dt>'), 'Universe summary does not label the top-level count as constellations.');
    $assert(str_contains($view, 'id="selectedWorldList"') && str_contains($script, 'WORLDS IN THIS SYSTEM'), 'Selected star system does not list its generated worlds.');
    $assert(str_contains($script, "viewButton.textContent='View Selected System'"), 'Star system detail action is not labeled correctly.');
    $assert(str_contains($view, 'Current Constellation') && str_contains($view, 'Current System'), 'Character location does not display Constellation and System separately.');
    $assert(str_contains($script, 'core:world-selected'), 'World list selection does not emit the shared world-selected event.');
    $assert(str_contains($script, 'star systems in') && str_contains($script, 'visibleSystems()'), 'Map status does not scope Systems to the selected Constellation.');
    $assert(str_contains($view, "nestedSystemRecord['worlds']"), 'Player payload does not populate nested Constellation -> System -> World hierarchy.');
    $assert(str_contains($selection, 'Last known constellation'), 'Character roster location label is not constellation-aware.');
    $assert(str_contains($script, 'current_system_id') && str_contains($script, 'system_id'), 'Existing internal system identifiers were unexpectedly removed.');
    $assert(str_contains($view, "'initialSystemId' => (string)("), 'Gameplay boot still allows a stale URL system_id to override the character location.');
    $assert(str_contains($script, "dispatchEvent(new CustomEvent('core:world-selected'"), 'World list clicks do not update the selected-world state.');
    $assert(str_contains($script, 'identity.constellationId !== currentConstellationId()'), 'Multiplayer grant validation does not verify the active Constellation identity.');
    $assert(str_contains(file_get_contents(CORE_ROOT . '/app/Application.php'), '\'constellationId\' => $currentConstellationId'), 'PHP multiplayer grant omits the active Constellation identity.');
});

$test('CORE 0.1.127 keeps entity labels and side navigation aligned with the hierarchy', static function () use ($assert): void {
    $view = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $script = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    $worldGenerator = (string)file_get_contents(CORE_ROOT . '/app/Modules/Universe/WorldGenerator.php');
    $shareEndpoint = (string)file_get_contents(CORE_ROOT . '/api/universe-share.php');
    $styles = (string)file_get_contents(CORE_ROOT . '/player/system-view.css');
    $assert(str_contains($view, '<h2>Constellation View</h2>') && str_contains($view, '<h2>Universe View</h2>'), 'Universe and Constellation navigation headings must remain distinct.');
    $assert(str_contains($view, 'id="constellationViewToolbar"') && str_contains($script, "$('constellationViewToolbar')?.classList.add('hidden')"), 'Constellation selection controls are not hidden in System View.');
    $assert(str_contains($view, 'system-list-panel') && strpos($view, 'id="selectedWorldList"') < strpos($view, 'id="systemViewCanvas"'), 'World navigation list is not positioned before the System visualization.');
    $assert(str_contains($view, 'id="constellationSystemList"') && str_contains($view, 'id="selectedWorldList"') && str_contains($script, "setEntityListMode('system')"), 'System View does not switch the shared left navigation panel to Worlds.');
    $assert(str_contains($worldGenerator, "'name' => 'World '"), 'Generated World names do not explicitly identify them as Worlds.');
    $assert(str_contains($shareEndpoint, "'/api/universe/share'") && str_contains($shareEndpoint, "public/index.php"), 'Direct share-code endpoint does not route through the authenticated application router.');
    $assert(str_contains($script, "request(api('universe-share.php')"), 'Gameplay Copy Key does not use the direct PHP share endpoint.');
});

$test('CORE 0.1.131 orders gameplay hierarchy and resolves selected-world entry against the active System', static function () use ($assert): void {
    $view = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $script = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    $selectedPanel = strpos($view, 'id="selectedPanel"');
    $worldInspector = strpos($view, 'id="systemWorldInspector"');
    $systemList = strpos($view, 'class="panel section-panel system-list-panel"');
    $multiplayer = strpos($view, 'class="panel section-panel multiplayer-panel"');
    $travel = strpos($view, 'class="panel section-panel travel-panel"');
    $universeData = strpos($view, 'id="universeDataPanel"');
    $assert($universeData !== false && $selectedPanel !== false && $worldInspector !== false && $systemList !== false && $multiplayer !== false && $travel !== false && $universeData < $selectedPanel && $selectedPanel < $worldInspector && $worldInspector < $systemList && $systemList < $multiplayer && $multiplayer < $travel, 'Sidebar order must follow Universe before System and World details, then entity list, Multiplayer, and navigation support.');
    $assert(str_contains($script, "viewButton.hidden=state.view==='system'") && str_contains($script, "if(viewButton) viewButton.hidden=true"), 'View Selected System remains visible after entering System View.');
    foreach (['currentSystemRecord()', 'selectedWorldEntryContext()', 'canEnterSelectedWorld()', 'normalizeEntityId', 'updateWorldEntryControl()', 'window.CORE_SYSTEM_VIEW?.activeSystemId', 'context.system.id', 'context.world.id'] as $needle) {
        $assert(str_contains($script, $needle), 'World entry selection is missing active-System validation: ' . $needle);
    }
    $assert(str_contains($script, 'state.selectedSystem = normalizeEntityId(system.id);'), 'Opening System View does not synchronize the active System identity.');
    $assert(str_contains($script, '].map(normalizeEntityId).filter(Boolean)'), 'Current-System candidates are not trimmed and blank values are not discarded.');
    $assert(str_contains($script, 'candidates.find(id => systems().some(system => normalizeEntityId(system.id) === id))'), 'A stale legacy location field can mask a valid System record.');
    $assert(str_contains($script, 'Ready to enter this generated World.'), 'Enabled Test World state does not explain the action.');
    $assert(str_contains($view, 'Enter Test World opens a temporary environment'), 'The Test World action does not explain its purpose before selection.');
});

$test('Constellation View opens at the character Constellation and navigation returns through contextual controls', static function () use ($assert): void {
    $view = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $script = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    foreach (['Constellation View', 'id="constellationSelect"', 'id="constellationSystemList"', 'id="selectedWorldList"', 'System View', 'Back to Constellation View'] as $needle) {
        $assert(str_contains($view, $needle), 'Navigation view is missing ' . $needle . '.');
    }
    foreach (['visibleSystems()', 'selectedConstellationId = currentConstellationId()', 'state.selectedConstellationId = system.constellation_id', "state.view = 'system'", "state.view='constellation'", "state.view = 'universe'", 'renderMap();'] as $needle) {
        $assert(str_contains($script, $needle), 'Navigation state is missing ' . $needle . '.');
    }
    $assert(!str_contains($script, 'drawSystemView(boot.initialSystemId)'), 'Play must open Constellation View rather than opening a System directly.');
    $assert(str_contains($script, 'state.character.active_universe_id || state.character.universe_id'), 'Shared-universe visitors must be validated against the active universe.');
    $assert(str_contains($script, 'state.selectedConstellationId = currentConstellationId()'), 'After travel, Constellation View must follow the character current Constellation.');
});

$test('Request strips the CORE deployment prefix when Apache rewrites to the public front controller', static function () use ($assert, $equal): void {
    $originalServer = $_SERVER;
    $originalGet = $_GET;
    try {
        // Simulate the common subdirectory deployment where DOCUMENT_ROOT is
        // already the CORE directory, making filesystem-only inference fail.
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/core-game/api/multiplayer/token';
        $_SERVER['SCRIPT_NAME'] = '/core-game/public/index.php';
        $_SERVER['DOCUMENT_ROOT'] = CORE_ROOT;
        $_GET = [];
        $request = Core\Http\Request::fromGlobals();
        $equal('POST', $request->method());
        $equal('/api/multiplayer/token', $request->path(), 'Mounted API path was not normalized');
    } finally {
        $_SERVER = $originalServer;
        $_GET = $originalGet;
    }
});

$test('player API ownership checks isolate character and universe records by account', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-player-security-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        $storage->write('characters', 'chr-owner-a', ['id' => 'chr-owner-a', 'owner_account_id' => 'usr-a', 'universe_id' => 'uni-shared']);
        $storage->write('characters', 'chr-owner-b', ['id' => 'chr-owner-b', 'owner_account_id' => 'usr-b', 'universe_id' => 'uni-shared']);
        $assert(Core\Http\PlayerApiSecurity::ownsCharacter($storage, 'chr-owner-a', 'usr-a'));
        $assert(!Core\Http\PlayerApiSecurity::ownsCharacter($storage, 'chr-owner-a', 'usr-b'));
        $assert(Core\Http\PlayerApiSecurity::ownsUniverse($storage, 'uni-shared', 'usr-a'));
        $assert(!Core\Http\PlayerApiSecurity::ownsUniverse($storage, 'uni-missing', 'usr-a'));
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});
$test('player API guard rejects unauthenticated access', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-player-security-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();





        $_SESSION = [];
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $request = new Core\Http\Request('GET', '/api/characters/record', ['character_id' => 'chr-any']);
        $response = Core\Http\PlayerApiSecurity::guard($request, $storage, ['app' => ['environment' => 'production']]);
        $assert($response instanceof Core\Http\Response, 'Unauthenticated request was not denied');
        $equal(401, $response->statusCode());
    } finally {
        $_SESSION = [];
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});
$test('player API guard blocks cross-account character reads and validates write CSRF', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-player-security-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        $storage->write('characters', 'chr-private', ['id' => 'chr-private', 'owner_account_id' => 'usr-owner', 'universe_id' => 'uni-private']);
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();


        $_SESSION = ['core_user' => ['id' => 'usr-other'], 'core_csrf' => 'test-csrf-token'];
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $read = new Core\Http\Request('GET', '/api/characters/record', ['character_id' => 'chr-private']);
        $denied = Core\Http\PlayerApiSecurity::guard($read, $storage, ['app' => ['environment' => 'production']]);
        $assert($denied instanceof Core\Http\Response, 'Cross-account read was not denied');
        $equal(404, $denied->statusCode());
        $writeWithoutToken = new Core\Http\Request('POST', '/api/characters/scan', [], [], json_encode(['character_id' => 'chr-private']));
        $csrfDenied = Core\Http\PlayerApiSecurity::guard($writeWithoutToken, $storage, ['app' => ['environment' => 'production']]);
        $assert($csrfDenied instanceof Core\Http\Response, 'Write without CSRF token was not denied');
        $equal(403, $csrfDenied->statusCode());
        $writeWithToken = new Core\Http\Request('POST', '/api/characters/scan', [], ['X-CORE-CSRF' => 'test-csrf-token'], json_encode(['character_id' => 'chr-private']));
        $ownerDenied = Core\Http\PlayerApiSecurity::guard($writeWithToken, $storage, ['app' => ['environment' => 'production']]);
        $equal(404, $ownerDenied?->statusCode(), 'Valid CSRF does not bypass ownership');
        $_SESSION['core_user']['id'] = 'usr-owner';
        $ownerAllowed = Core\Http\PlayerApiSecurity::guard($writeWithToken, $storage, ['app' => ['environment' => 'production']]);
        $equal(null, $ownerAllowed, 'Owner with valid CSRF should be allowed');
    } finally {
        $_SESSION = [];
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('surface harvesting enforces account ownership and CSRF through the central player API guard', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-surface-harvest-security-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        $storage->write('characters', 'chr-surface-owner', [
            'id' => 'chr-surface-owner',
            'owner_account_id' => 'usr-surface-owner',
            'universe_id' => 'uni-surface-owner',
        ]);
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SESSION = ['core_user' => ['id' => 'usr-surface-other'], 'core_csrf' => 'surface-csrf-token'];

        $body = json_encode(['character_id' => 'chr-surface-owner', 'universe_id' => 'uni-surface-owner', 'world_id' => 'wld-surface', 'node_id' => 'node-surface', 'quantity' => 1, 'expected_revision' => 0]);
        $withoutCsrf = new Core\Http\Request('POST', '/api/mining/surface-extract', [], [], $body);
        $csrfDenied = Core\Http\PlayerApiSecurity::guard($withoutCsrf, $storage, ['app' => ['environment' => 'production']]);
        $assert($csrfDenied instanceof Core\Http\Response, 'Surface harvesting write without CSRF was not denied.');
        $equal(403, $csrfDenied->statusCode(), 'Surface harvesting must reject missing CSRF.');

        $crossAccount = new Core\Http\Request('POST', '/api/mining/surface-extract', [], ['X-CORE-CSRF' => 'surface-csrf-token'], $body);
        $ownerDenied = Core\Http\PlayerApiSecurity::guard($crossAccount, $storage, ['app' => ['environment' => 'production']]);
        $assert($ownerDenied instanceof Core\Http\Response, 'Cross-account surface harvesting was not denied.');
        $equal(404, $ownerDenied->statusCode(), 'Cross-account surface harvesting must not disclose or mutate another account character.');

        $_SESSION['core_user']['id'] = 'usr-surface-owner';
        $ownerAllowed = Core\Http\PlayerApiSecurity::guard($crossAccount, $storage, ['app' => ['environment' => 'production']]);
        $equal(null, $ownerAllowed, 'The owning account with valid CSRF should pass the surface-harvest guard.');
    } finally {
        $_SESSION = [];
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('account archival disables sign-in while preserving identity and ownership references', static function () use ($assert, $equal): void {
    $accounts = [
        'usr-archive' => ['id' => 'usr-archive', 'email' => 'pilot@example.test', 'password_hash' => 'hash-kept', 'status' => 'active'],
    ];
    $archived = Core\Modules\Accounts\PlayerAccountArchiveService::archive($accounts, 'usr-archive', '2026-11-10T12:00:00+00:00');
    $equal('disabled', $archived['usr-archive']['status']);
    $equal('pilot@example.test', $archived['usr-archive']['email']);
    $equal('hash-kept', $archived['usr-archive']['password_hash']);
    $equal('2026-11-10T12:00:00+00:00', $archived['usr-archive']['archived_at']);
    $again = Core\Modules\Accounts\PlayerAccountArchiveService::archive($archived, 'usr-archive', '2026-11-11T12:00:00+00:00');
    $equal('2026-11-10T12:00:00+00:00', $again['usr-archive']['archived_at'], 'Repeated archival must preserve the first archive timestamp');
    $assert(isset($again['usr-archive']), 'Archived account record was removed');
});

$test('account administration archives rather than permanently deleting account records', static function () use ($assert): void {
    $api = (string)file_get_contents(CORE_ROOT . '/api/player-accounts-admin.php');
    $ui = (string)file_get_contents(CORE_ROOT . '/admin/player-account.php');
    $assert(str_contains($api, "if(\$action==='archive'||\$action==='delete')"), 'Archive action or legacy delete compatibility is missing.');
    $assert(str_contains($api, 'PlayerAccountArchiveService::archive'), 'Account API does not use the archive service.');
    $assert(str_contains($ui, 'Archive account') && str_contains($ui, "request('archive')"), 'Account UI does not use the archive workflow.');
    $assert(!str_contains($ui, 'Permanently delete this account'), 'Account UI still offers permanent deletion.');
});

// Syntax-check application PHP source roots only. The multiplayer service is
// a separate Node.js application; its node_modules/scripts tree can be
// intentionally unreadable to the Apache account and contains no PHP source.
$test('PHP syntax: all application PHP source files parse', static function () use ($assert): void {
    $sourceRoots = [
        CORE_ROOT . '/admin',
        CORE_ROOT . '/api',
        CORE_ROOT . '/app',
        CORE_ROOT . '/bin',
        CORE_ROOT . '/config',
        CORE_ROOT . '/install',
        CORE_ROOT . '/player',
        CORE_ROOT . '/public',
        CORE_ROOT . '/qa',
        CORE_ROOT . '/tests',
        CORE_ROOT . '/update',
    ];
    $files = [];
    foreach ([CORE_ROOT] as $root) {
        foreach (glob($root . '/*.php') ?: [] as $file) $files[] = $file;
    }
    foreach ($sourceRoots as $sourceRoot) {
        if (!is_dir($sourceRoot)) continue;
        if (!is_readable($sourceRoot)) {
            throw new RuntimeException('Application PHP source directory is not readable: ' . $sourceRoot);
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
                $files[] = $file->getPathname();
            }
        }
    }
    $files = array_values(array_unique($files));
    sort($files, SORT_STRING);

    // PHP_BINARY is not guaranteed to identify the PHP CLI executable when
    // this suite is launched through Apache's mod_php SAPI. Resolve a real
    // CLI binary explicitly instead of trying to execute an empty value or
    // the Apache server binary.
    $cliCandidates = [];
    $configuredCli = getenv('CORE_PHP_CLI');
    if (is_string($configuredCli) && trim($configuredCli) !== '') {
        $cliCandidates[] = trim($configuredCli);
    }
    $binaryName = basename(PHP_BINARY);
    if (preg_match('/^php(?:[0-9]+(?:\.[0-9]+)*)?$/i', $binaryName) === 1) {
        $cliCandidates[] = PHP_BINARY;
    }
    if (defined('PHP_BINDIR')) {
        $cliCandidates[] = rtrim(PHP_BINDIR, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'php';
    }
    foreach (explode(PATH_SEPARATOR, (string)getenv('PATH')) as $pathDirectory) {
        $pathDirectory = trim($pathDirectory);
        if ($pathDirectory === '' || !is_dir($pathDirectory)) continue;
        foreach (glob(rtrim($pathDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'php*') ?: [] as $candidate) {
            if (preg_match('/^php(?:[0-9]+(?:\.[0-9]+)*)?$/i', basename($candidate)) === 1) {
                $cliCandidates[] = $candidate;
            }
        }
    }

    $cliBinary = null;
    foreach (array_values(array_unique($cliCandidates)) as $candidate) {
        if (!is_file($candidate) || !is_executable($candidate)) continue;
        $probeOutput = [];
        $probeStatus = 1;
        exec(escapeshellarg($candidate) . ' -r ' . escapeshellarg('echo PHP_SAPI;') . ' 2>&1', $probeOutput, $probeStatus);
        if ($probeStatus === 0 && implode("\n", $probeOutput) === 'cli') {
            $cliBinary = $candidate;
            break;
        }
    }
    if ($cliBinary === null) {
        throw new RuntimeException('Unable to locate an executable PHP CLI binary for syntax checks. Set CORE_PHP_CLI to the PHP CLI executable path.');
    }

    foreach ($files as $file) {
        $output = [];
        $status = 1;
        $command = escapeshellarg($cliBinary) . ' -l ' . escapeshellarg($file) . ' 2>&1';
        exec($command, $output, $status);
        if ($status !== 0) throw new RuntimeException($file . ': ' . implode("\n", $output));
    }
    $assert(count($files) >= 100, 'Application PHP syntax scan did not discover the expected source files');
});

$test('item characteristic manager validates category schema and existing item values', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-schema-qa-' . bin2hex(random_bytes(6)); mkdir($dir,0770,true);
    try {
        $schemaPath = CORE_ROOT . '/config/content/item-characteristics.json';
        $schema = json_decode((string)file_get_contents($schemaPath),true,512,JSON_THROW_ON_ERROR);
        $manager = new Core\Modules\ItemCharacteristicsManagementService(CORE_ROOT . '/config/content',$dir);
        $result=$manager->validate($schema); $assert($result['valid']===true && $result['existing_items_checked']>=1,'Schema validation did not check existing items');
    } finally { if(is_dir($dir)){foreach(glob($dir.'/*')?:[] as $f)@unlink($f);@rmdir($dir);} }
});
$test('item characteristic manager rejects a schema that removes a used field', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-schema-qa-' . bin2hex(random_bytes(6)); mkdir($dir,0770,true);
    try {
        $schema=json_decode((string)file_get_contents(CORE_ROOT.'/config/content/item-characteristics.json'),true,512,JSON_THROW_ON_ERROR);
        unset($schema['categories']['resource']['fields']['rarity']);
        try {(new Core\Modules\ItemCharacteristicsManagementService(CORE_ROOT.'/config/content',$dir))->validate($schema);throw new RuntimeException('Schema removing a used field was accepted.');}
        catch(RuntimeException $e){$assert(str_contains($e->getMessage(),'invalidate existing items'),'Unexpected rejection message: '.$e->getMessage());}
    } finally { if(is_dir($dir)){foreach(glob($dir.'/*')?:[] as $f)@unlink($f);@rmdir($dir);} }
});
$test('item characteristic manager rejects invalid enum defaults', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-schema-qa-' . bin2hex(random_bytes(6)); mkdir($dir,0770,true);
    try {
        $schema=json_decode((string)file_get_contents(CORE_ROOT.'/config/content/item-characteristics.json'),true,512,JSON_THROW_ON_ERROR);
        $schema['categories']['resource']['fields']['rarity']['default']='not_an_option';
        try {(new Core\Modules\ItemCharacteristicsManagementService(CORE_ROOT.'/config/content',$dir))->validate($schema);throw new RuntimeException('Invalid enum default was accepted.');}
        catch(RuntimeException $e){$assert(str_contains($e->getMessage(),'Default value'),'Unexpected rejection message: '.$e->getMessage());}
    } finally { if(is_dir($dir)){foreach(glob($dir.'/*')?:[] as $f)@unlink($f);@rmdir($dir);} }
});

$test('universe settings accept integer form values and reject fractional or coerced values', static function () use ($assert, $equal): void {
    $generator = new UniverseGenerator();
    $equal(42, $generator->normalizeSettings(['system_density' => '42'])['system_density']);
    foreach ([42.5, '42.5', '4.2e1', true, false, null, -1, 101] as $invalid) {
        try {
            $generator->normalizeSettings(['system_density' => $invalid]);
            throw new RuntimeException('Invalid system_density value was accepted: ' . var_export($invalid, true));
        } catch (RuntimeException $e) {
            $assert(str_contains($e->getMessage(), 'must be an integer from 0 to 100'), 'Unexpected setting validation error: ' . $e->getMessage());
        }
    }
});

$test('same seed produces identical deterministic baseline', static function () use ($equal): void {
    $generator = new UniverseGenerator();
    $equal($generator->generate('qa-seed-alpha'), $generator->generate('qa-seed-alpha'));
});
$test('seed whitespace is normalized consistently', static function () use ($equal): void {
    $generator = new UniverseGenerator();
    $equal($generator->generate('  qa-seed-alpha  '), $generator->generate('qa-seed-alpha'));
});
$test('different seeds produce different universe identities', static function () use ($assert): void {
    $generator = new UniverseGenerator();
    $assert($generator->generate('qa-seed-alpha')['id'] !== $generator->generate('qa-seed-beta')['id'], 'Different seeds unexpectedly produced the same ID');
});
$test('generated system count and fields are internally consistent', static function () use ($assert): void {
    $baseline = (new UniverseGenerator())->generate('qa-seed-alpha');
    $assert($baseline['system_count'] >= 8 && $baseline['system_count'] <= 24, 'System count outside generator bounds (8–24)');
    $assert($baseline['system_count'] === count($baseline['systems']), 'system_count does not match systems array');
    $ids = [];
    foreach ($baseline['systems'] as $system) {
        $assert(isset($system['id'], $system['name'], $system['x'], $system['y'], $system['classification']), 'System missing required field');
        $assert(!in_array($system['id'], $ids, true), 'Duplicate system ID');
        $ids[] = $system['id'];
        $assert($system['x'] >= -10000 && $system['x'] <= 10000, 'X coordinate out of bounds');
        $assert($system['y'] >= -10000 && $system['y'] <= 10000, 'Y coordinate out of bounds');
    }
});
$test('universe generation builds deterministic Universe to Constellation to System hierarchy', static function () use ($assert, $equal): void {
    $generator = new UniverseGenerator();
    $baseline = $generator->generate('qa-universe-constellation-system-world');
    $again = $generator->generate('qa-universe-constellation-system-world');
    $equal($baseline, $again, 'Hierarchy generation is not deterministic.');
    $assert(($baseline['generator_version'] ?? 0) >= 3, 'Universe generator version was not advanced.');
    $assert(($baseline['constellation_count'] ?? 0) === count($baseline['constellations'] ?? []), 'Constellation count does not match the hierarchy.');
    $assert(($baseline['system_count'] ?? 0) === count($baseline['systems'] ?? []), 'System index count does not match the hierarchy.');
    $indexed = [];
    foreach ($baseline['constellations'] as $constellation) {
        $assert(isset($constellation['id'], $constellation['seed']) && str_starts_with($constellation['seed'], 'CON-'), 'Constellation identity or seed is missing.');
        $assert(($constellation['system_count'] ?? -1) === count($constellation['systems'] ?? []), 'Constellation system count is inconsistent.');
        foreach ($constellation['systems'] as $system) {
            $assert(($system['constellation_id'] ?? '') === $constellation['id'], 'System parent constellation ID is incorrect.');
            $assert(str_starts_with((string)($system['seed'] ?? ''), 'SYS-'), 'System seed is missing.');
            $assert(isset($system['star']['id'], $system['star']['spectral_class']), 'System primary star profile is missing.');
            $indexed[$system['id']] = $system;
        }
    }
    $assert(count($indexed) === count($baseline['systems']), 'Nested systems do not match the flat system index.');
    foreach ($baseline['systems'] as $system) {
        $assert(isset($indexed[$system['id']]), 'Flat system index contains an unparented system.');
        $assert($indexed[$system['id']] === $system, 'Flat system index differs from its nested constellation record.');
    }
    $worldGenerator = new WorldGenerator();
    foreach ($baseline['systems'] as $system) {
        foreach ($worldGenerator->generateForSystem($baseline['seed'], $system) as $world) {
            $assert(($world['system_id'] ?? '') === $system['id'], 'World does not identify its parent system.');
            $assert(($world['constellation_id'] ?? '') === $system['constellation_id'], 'World does not identify its parent constellation.');
            $assert(($world['system_seed'] ?? '') === $system['seed'], 'World does not retain its parent system seed.');
        }
    }
});

$test('world profiles are deterministic and stable for a universe seed and system ID', static function () use ($equal, $assert): void {
    $generator = new WorldGenerator();
    $system = ['id' => 'sys_world_qa', 'name' => 'QA System'];
    $first = $generator->generateForSystem('qa-world-seed', $system);
    $second = $generator->generateForSystem('qa-world-seed', $system);
    $equal($first, $second, 'Repeated world generation changed the profile.');
    $assert(count($first) >= 1 && count($first) <= 9, 'World count is outside expected bounds.');
    $ids = [];
    $uwps = [];
    foreach ($first as $world) {
        $assert(isset($world['id'], $world['name'], $world['type'], $world['uwp']), 'World is missing a required identity/profile field.');
        $assert(!in_array($world['id'], $ids, true), 'Duplicate world ID was generated.');
        $ids[] = $world['id'];
        $assert(strlen($world['uwp']) === 8, 'UWP must contain eight profile characters.');
        $assert(!in_array($world['uwp'], $uwps, true), 'Two worlds in the same system share a UWP.');
        $uwps[] = $world['uwp'];
        foreach (['size' => 10, 'atmosphere' => 15, 'hydrographics' => 10, 'population' => 10, 'government' => 15, 'law_level' => 15, 'tech_level' => 15] as $field => $maximum) {
            $assert(is_int($world[$field]) && $world[$field] >= 0 && $world[$field] <= $maximum, 'World field is outside its valid range: ' . $field);
        }
    }
    $assert($first !== $generator->generateForSystem('different-world-seed', $system), 'Different universe seeds produced identical world profiles.');
});
$test('world profiles include deterministic estimated physical data and coherent moon orbital records', static function () use ($assert, $equal): void {
    $generator = new WorldGenerator();
    $system = ['id' => 'sys_physical_qa', 'name' => 'Physical QA'];
    $first = $generator->generateForSystem('physical-world-seed', $system);
    $again = $generator->generateForSystem('physical-world-seed', $system);
    $equal($first, $again, 'Physical or moon data changed for an identical world seed.');
    foreach ($first as $world) {
        $physical = $world['physical'] ?? [];
        $assert(($physical['model'] ?? '') === 'seeded_estimate_v1' && ($physical['estimated'] ?? false) === true, 'World physical profile must identify itself as a deterministic estimate.');
        $assert(($physical['radius_km'] ?? 0) > 0 && ($physical['mass_earth'] ?? 0) > 0 && ($physical['surface_gravity_g'] ?? 0) > 0, 'World physical estimates must contain positive radius, mass, and gravity.');
        $assert(($physical['rotation_period_hours'] ?? 0) >= 8 && ($physical['axial_tilt_degrees'] ?? -1) >= 0 && ($physical['axial_tilt_degrees'] ?? 100) <= 45, 'World rotation or axial tilt estimate is outside its configured range.');
        $moons = $world['moons'] ?? null;
        $assert(is_array($moons) && count($moons) <= 3, 'World moon list must be a bounded array.');
        foreach ($moons as $index => $moon) {
            $assert(($moon['type'] ?? '') === 'moon' && ($moon['id'] ?? '') !== '', 'Generated moon is missing its stable identity or type.');
            $assert(($moon['diameter_km'] ?? 0) > 0 && ($moon['orbital_radius_planet_radii'] ?? 0) > 0 && ($moon['orbital_period_hours'] ?? 0) > 0, 'Generated moon has invalid orbital or physical data.');
            $assert(($moon['phase_degrees'] ?? -1) >= 0 && ($moon['phase_degrees'] ?? 360) <= 359, 'Generated moon phase is outside the expected range.');
        }
    }
});

$test('hierarchical procedural seeds are unique and deterministic at system and world levels', static function () use ($assert, $equal): void {
    $generator = new UniverseGenerator();
    $baseline = $generator->generate('qa-hierarchical-seed');
    $again = $generator->generate('qa-hierarchical-seed');
    $equal($baseline, $again, 'Hierarchical system seeds changed across identical generation.');
    $systemSeeds = [];
    foreach ($baseline['systems'] as $system) {
        $assert(is_string($system['seed'] ?? null) && str_starts_with($system['seed'], 'SYS-'), 'Generated system is missing its independent system seed.');
        $assert(!in_array($system['seed'], $systemSeeds, true), 'Two systems share a system seed.');
        $systemSeeds[] = $system['seed'];
    }
    $worldGenerator = new WorldGenerator();
    $worldSeeds = [];
    foreach ($baseline['systems'] as $system) {
        $worlds = $worldGenerator->generateForSystem($baseline['seed'], $system);
        foreach ($worlds as $world) {
            $assert(is_string($world['seed'] ?? null) && str_starts_with($world['seed'], 'WLD-'), 'World is missing its independent world seed.');
            $assert(($world['system_seed'] ?? '') === $system['seed'], 'World does not retain its parent system seed.');
            $assert(strlen((string)($world['uwp'] ?? '')) === 8, 'World UWP is not a complete eight-character profile.');
            $assert(!in_array($world['seed'], $worldSeeds, true), 'Two worlds share a world seed.');
            $worldSeeds[] = $world['seed'];
        }
    }
    $assert(count($worldSeeds) > count($baseline['systems']), 'The generated universe did not produce multiple individually seeded worlds.');
});
$test('universe deletion is blocked while a character from another home universe is visiting', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-shared-delete-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        $shared = (new UniverseService($storage))->createOrLoad('qa-shared-delete-target');
        $home = (new UniverseService($storage))->createOrLoad('qa-shared-delete-home');
        $storage->write('characters', 'chr-active-visitor', [
            'id' => 'chr-active-visitor', 'owner_account_id' => 'acct-visitor',
            'universe_id' => $home['id'], 'active_universe_id' => $shared['id'],
        ]);
        $service = new \Core\Modules\UniverseDeletionService($storage, new UniverseBackupService($storage, $dir . '/backups'));
        $blocked = false;
        try { $service->delete($shared['id'], 'DELETE UNIVERSE ' . $shared['id'], 0, 0, []); }
        catch (RuntimeException $e) { $blocked = str_contains($e->getMessage(), 'visiting it'); }
        $assert($blocked, 'Universe deletion did not block an active visitor.');
        $assert($storage->read('universes', $shared['id']) !== null, 'Shared universe was deleted despite its active visitor.');
        $assert($storage->read('characters', 'chr-active-visitor') !== null, 'Visiting character record was changed during blocked deletion.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('shared universe visit preserves home assignment and restores home location on exit', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-shared-universe-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        $ownerUniverse = (new UniverseService($storage))->createOrLoad('qa-shared-owner-seed');
        $visitorHome = (new UniverseService($storage))->createOrLoad('qa-shared-visitor-home-seed');
        $ownerSystem = $ownerUniverse['baseline']['systems'][0]['id'];
        $homeSystem = $visitorHome['baseline']['systems'][1]['id'] ?? $visitorHome['baseline']['systems'][0]['id'];
        $storage->write('characters', 'chr-share-owner', ['id' => 'chr-share-owner', 'owner_account_id' => 'acct-owner', 'universe_id' => $ownerUniverse['id'], 'current_system_id' => $ownerSystem, 'lifecycle' => ['enabled' => true, 'locked' => false]]);
        $storage->write('characters', 'chr-share-visitor', ['id' => 'chr-share-visitor', 'owner_account_id' => 'acct-visitor', 'universe_id' => $visitorHome['id'], 'current_system_id' => $homeSystem, 'location' => ['system_id' => $homeSystem, 'updated_at' => '2026-01-01T00:00:00Z'], 'lifecycle' => ['enabled' => true, 'locked' => false], 'revision' => 0]);
        $service = new \Core\Modules\Universe\SharedUniverseService($storage);
        $share = $service->createShareCode($ownerUniverse['id'], 'acct-owner');
        $assert(strlen($share['share_code']) === 32, 'Share code must contain 128 bits of random hexadecimal data.');
        $rotatedShare = $service->createShareCode($ownerUniverse['id'], 'acct-owner');
        $invalidated = false;
        try { $service->visit('chr-share-visitor', 'acct-visitor', $share['share_code']); } catch (RuntimeException) { $invalidated = true; }
        $assert($invalidated, 'Rotating the share code did not invalidate the previous code.');
        $savedUniverse = $storage->read('universes', $ownerUniverse['id']);
        $assert(!isset($savedUniverse['sharing']['share_code']), 'Raw share code must not be persisted.');
        $assert(isset($savedUniverse['sharing']['code_hash']), 'Share code hash was not persisted.');
        $visited = $service->visit('chr-share-visitor', 'acct-visitor', $rotatedShare['share_code']);
        $equal($visitorHome['id'], $visited['universe_id'], 'Visiting overwrote the character home universe.');
        $equal($ownerUniverse['id'], $visited['active_universe_id'], 'Character did not enter the shared universe.');
        $equal($ownerUniverse['baseline']['systems'][0]['constellation_id'], $visited['current_constellation_id'], 'Shared visit did not set the destination Constellation ID.');
        $equal($ownerUniverse['baseline']['systems'][0]['constellation_id'], $visited['location']['constellation_id'] ?? null, 'Shared visit location lost its Constellation ID.');
        $equal($ownerUniverse['id'], $visited['location']['universe_id'] ?? null, 'Shared visit location lost its active Universe ID.');
        $assert(\Core\Http\PlayerApiSecurity::canAccessUniverse($storage, $ownerUniverse['id'], 'acct-visitor'), 'Visitor cannot access the universe they joined.');
        $secondOwnerUniverse = (new UniverseService($storage))->createOrLoad('qa-shared-second-owner-seed');
        $storage->write('characters', 'chr-share-second-owner', ['id' => 'chr-share-second-owner', 'owner_account_id' => 'acct-second-owner', 'universe_id' => $secondOwnerUniverse['id'], 'current_system_id' => $secondOwnerUniverse['baseline']['systems'][0]['id'], 'lifecycle' => ['enabled' => true, 'locked' => false]]);
        $secondShare = $service->createShareCode($secondOwnerUniverse['id'], 'acct-second-owner');
        $switched = $service->visit('chr-share-visitor', 'acct-visitor', $secondShare['share_code']);
        $equal($visitorHome['id'], $switched['universe_id'], 'Switching shared universes changed the permanent home universe.');
        $equal($secondOwnerUniverse['id'], $switched['active_universe_id'], 'Visiting a second shared universe did not automatically switch the active universe.');
        $assert(!\Core\Http\PlayerApiSecurity::canAccessUniverse($storage, $ownerUniverse['id'], 'acct-visitor'), 'Visitor retained access to the previous shared universe after switching.');
        $assert(\Core\Http\PlayerApiSecurity::canAccessUniverse($storage, $secondOwnerUniverse['id'], 'acct-visitor'), 'Visitor did not gain access to the newly selected shared universe.');
        $failedSwitch = false;
        try { $service->visit('chr-share-visitor', 'acct-visitor', str_repeat('0', 32)); } catch (RuntimeException) { $failedSwitch = true; }
        $assert($failedSwitch, 'An invalid destination share code was accepted.');
        $stillSwitched = $storage->read('characters', 'chr-share-visitor');
        $equal($secondOwnerUniverse['id'], $stillSwitched['active_universe_id'], 'A failed destination validation changed the current active universe.');
        $returned = $service->leave('chr-share-visitor', 'acct-visitor');
        $equal($visitorHome['id'], $returned['universe_id'], 'Leaving did not preserve the home universe.');
        $assert(!isset($returned['active_universe_id']), 'Active shared universe was not cleared on exit.');
        $equal($homeSystem, $returned['current_system_id'], 'Home system was not restored on exit.');
        $assert(!\Core\Http\PlayerApiSecurity::canAccessUniverse($storage, $ownerUniverse['id'], 'acct-visitor'), 'Visitor retained shared-universe access after leaving.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('legacy universe baselines rebuild into the full hierarchy and reconcile active and home locations', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-hierarchy-rebuild-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        $baseline = (new UniverseGenerator())->generate('qa-legacy-hierarchy-seed');
        $legacyBaseline = $baseline;
        unset($legacyBaseline['constellations']);
        $legacyBaseline['hierarchy_version'] = 0;
        foreach ($legacyBaseline['systems'] as &$legacySystem) {
            unset($legacySystem['constellation_id'], $legacySystem['constellation_seed']);
        }
        unset($legacySystem);
        $universe = [
            'id' => $baseline['id'], 'seed' => $baseline['seed'], 'settings' => $baseline['settings'],
            'generator_version' => 2, 'hierarchy_version' => 0, 'baseline' => $legacyBaseline,
            'state' => ['schema_version' => 1, 'revision' => 9, 'changes' => [['type' => 'preserve-me']]],
            'sharing' => ['enabled' => true, 'code_hash' => hash('sha256', 'share-key')],
            'owner_account_id' => 'acct-owner',
        ];
        $storage->write('universes', $universe['id'], $universe);
        $storage->write('characters', 'chr-hierarchy-home', [
            'id' => 'chr-hierarchy-home', 'owner_account_id' => 'acct-home', 'universe_id' => $universe['id'],
            'current_system_id' => 'old-system-id', 'current_constellation_id' => 'old-constellation-id',
            'location' => ['system_id' => 'old-system-id'], 'revision' => 3,
        ]);
        $storage->write('characters', 'chr-hierarchy-visitor', [
            'id' => 'chr-hierarchy-visitor', 'owner_account_id' => 'acct-visitor', 'universe_id' => 'uni-home',
            'active_universe_id' => $universe['id'], 'current_system_id' => 'old-active-system',
            'location' => ['system_id' => 'old-active-system'], 'revision' => 4,
        ]);
        $storage->write('characters', 'chr-hierarchy-away', [
            'id' => 'chr-hierarchy-away', 'owner_account_id' => 'acct-away', 'universe_id' => $universe['id'],
            'active_universe_id' => 'uni-away', 'current_system_id' => 'active-away-system',
            'location' => ['system_id' => 'active-away-system'], 'revision' => 5,
            'home_location_snapshot' => ['current_system_id' => 'old-home-system', 'location' => ['system_id' => 'old-home-system']],
        ]);

        $rebuilt = (new UniverseService($storage))->ensureCurrentHierarchy($universe['id']);
        $first = $rebuilt['baseline']['systems'][0];
        $equal($universe['id'], $rebuilt['id'], 'Universe identity changed during hierarchy rebuild.');
        $equal(1, $rebuilt['hierarchy_version'], 'Hierarchy version was not upgraded.');
        $assert(isset($rebuilt['baseline']['constellations'][0]['systems'][0]), 'Nested Constellation -> System hierarchy was not rebuilt.');
        $equal(9, $rebuilt['state']['revision'], 'Persistent universe state revision was discarded.');
        $equal($universe['sharing'], $rebuilt['sharing'], 'Universe sharing metadata was discarded.');
        $home = $storage->read('characters', 'chr-hierarchy-home');
        $equal($first['id'], $home['current_system_id'], 'Home character was not moved to a valid regenerated System.');
        $equal($first['constellation_id'], $home['current_constellation_id'], 'Home character Constellation was not reconciled.');
        $visitor = $storage->read('characters', 'chr-hierarchy-visitor');
        $equal($first['id'], $visitor['current_system_id'], 'Active visitor was not moved to a valid regenerated System.');
        $equal($universe['id'], $visitor['location']['universe_id'], 'Active visitor location lost the regenerated Universe identity.');
        $away = $storage->read('characters', 'chr-hierarchy-away');
        $equal('active-away-system', $away['current_system_id'], 'Home-universe rebuild overwrote the visitor current location.');
        $equal($first['id'], $away['home_location_snapshot']['current_system_id'], 'Home location snapshot was not reconciled.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('world generation leaves the persisted universe baseline unchanged', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-world-qa-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        $universe = (new UniverseService($storage))->createOrLoad('qa-world-persistence-seed');
        $before = $storage->read('universes', $universe['id']);
        $generator = new WorldGenerator();
        foreach ($universe['baseline']['systems'] as $system) $generator->generateForSystem($universe['seed'], $system);
        $after = $storage->read('universes', $universe['id']);
        $equal($before, $after, 'Runtime world generation modified the persisted universe record.');
        $assert(!isset($after['baseline']['systems'][0]['worlds']), 'Derived worlds were written into persistent baseline data.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('create then load returns same universe ID and creation timestamp', static function () use ($equal, $assert): void {
    $dir = sys_get_temp_dir() . '/core-qa-' . bin2hex(random_bytes(8));
    try {
        $service = new UniverseService(new JsonStorage($dir));
        $first = $service->createOrLoad('qa-persistence-seed');
        $second = $service->createOrLoad('qa-persistence-seed');
        $equal($first['id'], $second['id'], 'Universe ID changed on reload');
        $equal($first['created_at'], $second['created_at'], 'created_at changed on reload');
        $equal($first['baseline'], $second['baseline'], 'Baseline changed on reload');
        $assert(is_file($dir . '/universes/' . $first['id'] . '.json'), 'Expected JSON persistence file was not created');
    } finally {
        if (is_dir($dir)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            rmdir($dir);
        }
    }
});
$test('atomic JSON storage round-trips and replaces complete records', static function () use ($equal, $assert): void {
    $dir = sys_get_temp_dir() . '/core-qa-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir);
        $record = ['payload' => str_repeat('CORE-', 4096), 'revision' => 1];
        $storage->write('records', 'sample', $record);
        $equal($record, $storage->read('records', 'sample'));
        $record['revision'] = 2;
        $storage->write('records', 'sample', $record);
        $equal($record, $storage->read('records', 'sample'));
        $assert(is_file($dir . '/records/sample.json.lock'), 'Per-record lock file missing');
        $temps = array_values(array_filter(scandir($dir . '/records') ?: [], static fn(string $n): bool => str_starts_with($n, '.core-')));
        $assert($temps === [], 'Temporary files remain after write');
    } finally {
        if (is_dir($dir)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            rmdir($dir);
        }
    }
});
$test('storage rejects malformed JSON records', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-qa-' . bin2hex(random_bytes(8));
    try {
        mkdir($dir . '/records', 0770, true);
        file_put_contents($dir . '/records/broken.json', '{invalid json');
        try { (new JsonStorage($dir))->read('records', 'broken'); }
        catch (RuntimeException $e) {
            $assert(str_contains($e->getMessage(), 'Stored JSON record is invalid'));
            return;
        }
        throw new RuntimeException('Malformed JSON was silently accepted');
    } finally {
        if (is_dir($dir)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            rmdir($dir);
        }
    }
});

$test('storage rejects unsafe path segments', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-qa-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir);
        try {
            $storage->read('../escape', 'record');
            throw new RuntimeException('Unsafe collection unexpectedly accepted');
        } catch (RuntimeException $e) {
            $assert(str_contains($e->getMessage(), 'Invalid storage path segment.'), 'Unexpected exception for unsafe collection');
        }
    } finally {
        if (is_dir($dir)) rmdir($dir);
    }
});


$test('universe lifecycle controls are reversible and revision checked', static function () use ($equal, $assert): void {
    $dir = sys_get_temp_dir() . '/core-cli-lifecycle-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir); $universe = (new UniverseService($storage))->createOrLoad('cli-lifecycle-seed'); $service = new Core\Modules\Universe\UniverseLifecycleService($storage);
        $locked = $service->apply($universe['id'], 'lock', 0); $equal(true, $locked['universe']['lifecycle']['locked']);
        $unlocked = $service->apply($universe['id'], 'unlock', 1); $equal(false, $unlocked['universe']['lifecycle']['locked']);
        try { $service->apply($universe['id'], 'disable', 0); throw new RuntimeException('Stale lifecycle revision accepted.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'revision conflict')); }
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('universe lifecycle guard blocks mutations but preserves reads', static function () use ($assert): void {
    $universe = ['id' => 'u', 'lifecycle' => ['enabled' => false, 'locked' => false]];
    try { Core\Modules\Universe\UniverseLifecycleGuard::assertCanPerformGameplayAction($universe); throw new RuntimeException('Disabled universe passed guard.'); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'Universe is disabled')); }
    $universe['lifecycle'] = ['enabled' => true, 'locked' => true];
    try { Core\Modules\Universe\UniverseLifecycleGuard::assertCanPerformGameplayAction($universe); throw new RuntimeException('Locked universe passed guard.'); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'Universe is locked')); }
    Core\Modules\Universe\UniverseLifecycleGuard::assertCanPerformGameplayAction(['id' => 'legacy']);
});

$test('universe backup and restore preserve data and refuse conflicts', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-cli-backup-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir . '/data');
        $universe = ['id' => 'cli_backup_universe', 'name' => 'CLI Backup', 'seed' => 'cli-backup-seed', 'baseline' => ['systems' => []], 'state' => ['changes' => []]];
        $character = ['id' => 'cli_backup_character', 'name' => 'CLI Pilot', 'universe_id' => $universe['id'], 'revision' => 1];
        $storage->write('universes', $universe['id'], $universe); $storage->write('characters', $character['id'], $character);
        $service = new UniverseBackupService($storage, $dir . '/backups'); $backup = $service->create($universe['id']);
        $storage->delete('characters', $character['id'], static fn(array $r) => null); $storage->delete('universes', $universe['id'], static fn(array $r) => null);
        $result = $service->restore($backup['backup_id']);
        $assert($result['verified'] === true, 'Restore did not verify.');
        $assert($storage->read('universes', $universe['id']) === $universe, 'Universe mismatch after restore.');
        $assert($storage->read('characters', $character['id']) === $character, 'Character mismatch after restore.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('atomic batch deletion removes related records and preserves lock-file identity', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-atomic-delete-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir . '/data');
        $universe = ['id' => 'atomic_universe', 'revision' => 1];
        $character = ['id' => 'atomic_character', 'universe_id' => $universe['id'], 'revision' => 1];
        $storage->write('universes', $universe['id'], $universe); $storage->write('characters', $character['id'], $character);
        $result = $storage->deleteBatchAtomically([
            ['collection' => 'universes', 'id' => $universe['id'], 'expected' => $universe],
            ['collection' => 'characters', 'id' => $character['id'], 'expected' => $character],
        ], 'ud_' . bin2hex(random_bytes(12)), static function (): void {});
        $equal(2, $result['deleted_count']); $equal(true, $result['verified']);
        $equal(null, $storage->read('universes', $universe['id'])); $equal(null, $storage->read('characters', $character['id']));
        $assert(is_file($dir . '/data/universes/' . $universe['id'] . '.json.lock'), 'Universe lock tombstone was removed.');
        $assert(is_file($dir . '/data/characters/' . $character['id'] . '.json.lock'), 'Character lock tombstone was removed.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('atomic batch deletion guard failure leaves every live record intact', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-atomic-delete-guard-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir . '/data');
        $universe = ['id' => 'atomic_guard_universe', 'revision' => 1];
        $character = ['id' => 'atomic_guard_character', 'universe_id' => $universe['id'], 'revision' => 1];
        $storage->write('universes', $universe['id'], $universe); $storage->write('characters', $character['id'], $character);
        $transactionId = 'ud_' . bin2hex(random_bytes(12));
        try {
            $storage->deleteBatchAtomically([
                ['collection' => 'universes', 'id' => $universe['id'], 'expected' => $universe],
                ['collection' => 'characters', 'id' => $character['id'], 'expected' => $character],
            ], $transactionId, static function (): void { throw new RuntimeException('injected guard failure'); });
            throw new RuntimeException('Guard failure was ignored.');
        } catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'before any live record was moved'), 'Unexpected guard error.'); }
        $equal($universe, $storage->read('universes', $universe['id']));
        $equal($character, $storage->read('characters', $character['id']));
        $assert(!is_dir($dir . '/data/.transactions/delete_' . $transactionId), 'Empty transaction staging directory remains.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('focused logs receive categorized events while preserving the central log', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-cli-logs-' . bin2hex(random_bytes(8));
    if (!mkdir($dir, 0770, true) && !is_dir($dir)) throw new RuntimeException('Could not create log test directory.');
    try {
        Core\Core\Logger::configure($dir . '/core.log', 'production');
        Core\Core\Logger::info('Request handled', ['method' => 'GET', 'path' => '/api/health']);
        Core\Core\Logger::error('Storage lock file could not be opened', ['collection' => 'universes', 'record_id' => 'qa']);
        Core\Core\Logger::critical('CRITICAL: universe deletion failed and automatic rollback could not be verified', ['universe_id' => 'qa', 'backup_id' => 'bkp_qa', 'rollback_failure' => 'test']);
        foreach (['core.log', 'api.log', 'storage.log', 'universe-deletion.log', 'backups.log', 'php-errors.log'] as $name) {
            $assert(is_file($dir . '/' . $name), 'Expected categorized log missing: ' . $name);
        }
        $assert(str_contains((string)file_get_contents($dir . '/core.log'), 'Request handled'), 'Central log did not retain the API event.');
        $assert(str_contains((string)file_get_contents($dir . '/storage.log'), 'lock file could not be opened'), 'Storage log lacks lock failure.');
        $assert(str_contains((string)file_get_contents($dir . '/universe-deletion.log'), 'rollback could not be verified'), 'Deletion log lacks critical event.');
        $assert(str_contains((string)file_get_contents($dir . '/backups.log'), 'rollback could not be verified'), 'Backup log lacks rollback failure event.');
    } finally {
        foreach (glob($dir . '/*.log') ?: [] as $file) @unlink($file);
        @rmdir($dir);
    }
});

$test('read-only existing record lock remains usable without changing its permissions', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-cli-lock-readonly-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir . '/data');
        $storage->write('universes', 'readonly_lock_universe', ['id' => 'readonly_lock_universe', 'revision' => 1]);
        $lock = $dir . '/data/universes/readonly_lock_universe.json.lock';
        if (!chmod($lock, 0444)) throw new RuntimeException('Could not make test lock read-only.');
        $storage->assertRecordLockUsable('universes', 'readonly_lock_universe');
        $storage->write('universes', 'readonly_lock_universe', ['id' => 'readonly_lock_universe', 'revision' => 2]);
        $equal(2, $storage->read('universes', 'readonly_lock_universe')['revision'] ?? null, 'Storage mutation failed with a readable read-only lock.');
        $assert((fileperms($lock) & 0222) === 0, 'CORE unexpectedly changed lock-file permissions.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) { if ($item->isDir()) @chmod($item->getPathname(), 0770); else @chmod($item->getPathname(), 0660); $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); } @rmdir($dir); }
    }
});

$test('storage mutation preflight validates collection write access', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-cli-storage-preflight-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir . '/data');
        $storage->assertCollectionWritable('characters');
        $storage->assertCollectionWritable('universes');
        $assert(is_dir($dir . '/data/characters') && is_dir($dir . '/data/universes'), 'Preflight did not ensure collection directories exist.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});


$test('game content catalogs load from editable JSON files', static function () use ($assert): void {
    $docs = ContentCatalog::allDocuments();
    $assert(isset($docs['items']['entries']['iron_ore'], $docs['items']['entries']['mineral_scanner']), 'Current resource/tool definitions are missing from the editable item catalog.');
    $assert(!isset($docs['items']['entries']['tech_insights']), 'Removed legacy junk item must not be reintroduced.');
    foreach ($docs as $name => $doc) $assert(($doc['schema_version'] ?? null) === 1 && is_array($doc['entries'] ?? null), 'Invalid JSON catalog structure: ' . $name);
});

$test('JSON recipes reference known items and positive quantities', static function () use ($assert): void {
    $items = ContentCatalog::entries('items');
    foreach (ContentCatalog::entries('recipes') as $id => $recipe) {
        $assert(is_array($recipe['inputs'] ?? null) && $recipe['inputs'] !== [], 'Recipe has no inputs: ' . $id);
        foreach ($recipe['inputs'] as $itemId => $quantity) $assert(isset($items[$itemId]) && is_int($quantity) && $quantity > 0, 'Recipe input is invalid: ' . $id . '/' . $itemId);
        $output = $recipe['output'] ?? [];
        $assert(isset($items[$output['resource'] ?? '']) && is_int($output['quantity'] ?? null) && $output['quantity'] > 0, 'Recipe output is invalid: ' . $id);
    }
});

$test('JSON discovery rewards reference known items and valid deterministic ranges', static function () use ($assert): void {
    $items = ContentCatalog::entries('items');
    foreach (ContentCatalog::entries('discoveries') as $id => $discovery) {
        $reward = $discovery['reward'] ?? [];
        $assert(isset($items[$reward['resource'] ?? '']), 'Discovery reward references unknown item: ' . $id);
        $assert(is_int($reward['minimum'] ?? null) && is_int($reward['maximum'] ?? null) && $reward['minimum'] > 0 && $reward['maximum'] >= $reward['minimum'], 'Discovery reward range is invalid: ' . $id);
    }
});

$test('JSON ship modules reference known items and support multiple modules per slot', static function () use ($assert): void {
    $docs = ContentCatalog::allDocuments(); $items = $docs['items']['entries'];
    if ($docs['ship_modules']['entries'] === []) { $assert($docs['ship_modules']['entries'] === [], 'An intentionally empty ship-module catalog must remain valid.'); return; }
    foreach ($docs['ship_modules']['entries'] as $id => $module) {
        $slot = $module['slot'] ?? '';
        $assert(is_string($slot) && $slot !== '', 'Ship module slot is missing: ' . $id);
        foreach (($module['inputs'] ?? []) as $itemId => $quantity) $assert(isset($items[$itemId]) && is_int($quantity) && $quantity > 0, 'Ship module input is invalid: ' . $id . '/' . $itemId);
    }
    $modules = $docs['ship_modules']['entries']; $first = reset($modules);
    $modules['qa_alternate_module'] = $first; $docs['ship_modules']['entries'] = $modules;
    ContentCatalog::validateDocuments($docs);
    $assert($modules['qa_alternate_module']['slot'] === $first['slot'], 'Regression fixture did not share a slot.');
});

$test('character creation definitions are JSON-backed and extensible', static function () use ($assert): void {
    $path = CORE_ROOT . '/storage/data/content/character-options.json';
    $options = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $assert(count($options['attributes'] ?? []) >= 6, 'Expected the six initial ability attributes.');
    $assert(count($options['roles'] ?? []) >= 1 && count($options['species'] ?? []) >= 1, 'Role/species options are missing.');
    foreach (['roles', 'species', 'attributes'] as $group) {
        $ids = [];
        foreach ($options[$group] as $entry) { $assert(is_string($entry['id'] ?? null) && $entry['id'] !== '', $group . ' entry has no stable ID.'); $assert(!isset($ids[$entry['id']]), $group . ' contains duplicate IDs.'); $ids[$entry['id']] = true; }
    }
});

$test('Starfinder-inspired point-buy costs are data-driven and reject over-budget ability arrays', static function () use ($assert, $equal): void {
    $options = \Core\Modules\Characters\CharacterCreationRules::definitions();
    $equal(10, $options['ability_generation']['points'] ?? null, 'Unexpected point-buy budget');
    $valid = \Core\Modules\Characters\CharacterCreationRules::validate($options, 'human', ['strength'=>12,'dexterity'=>14,'constitution'=>10,'intelligence'=>12,'wisdom'=>10,'charisma'=>11], 'wisdom');
    $equal(10, $valid['ability_points_spent'], 'Point-buy cost calculation is incorrect');
    $equal(10, $valid['base_attributes']['wisdom'], 'Human base Wisdom score is incorrect');
    $equal(12, $valid['attributes']['wisdom'], 'Human flexible species bonus was not applied');
    try {
        \Core\Modules\Characters\CharacterCreationRules::validate($options, 'human', ['strength'=>16,'dexterity'=>16,'constitution'=>10,'intelligence'=>10,'wisdom'=>10,'charisma'=>10], 'wisdom');
        throw new RuntimeException('Over-budget ability scores were accepted.');
    } catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'exceed the 10-point budget'), 'Unexpected over-budget rejection: ' . $e->getMessage()); }
});

$test('species ability adjustments are applied after point-buy and retained separately', static function () use ($assert, $equal): void {
    $options = \Core\Modules\Characters\CharacterCreationRules::definitions();
    $base = ['strength'=>10,'dexterity'=>12,'constitution'=>10,'intelligence'=>12,'wisdom'=>10,'charisma'=>10];
    $android = \Core\Modules\Characters\CharacterCreationRules::validate($options, 'android', $base, null);
    $equal(14, $android['attributes']['dexterity'], 'Android Dexterity adjustment is incorrect');
    $equal(14, $android['attributes']['intelligence'], 'Android Intelligence adjustment is incorrect');
    $equal(8, $android['attributes']['charisma'], 'Android Charisma adjustment is incorrect');
    $equal($base, $android['base_attributes'], 'Species adjustments overwrote base scores');
    $ysoki = \Core\Modules\Characters\CharacterCreationRules::validate($options, 'ysoki', $base, null);
    $equal(8, $ysoki['attributes']['strength'], 'Ysoki Strength adjustment is incorrect');
    $equal(14, $ysoki['attributes']['dexterity'], 'Ysoki Dexterity adjustment is incorrect');
    try { \Core\Modules\Characters\CharacterCreationRules::validate($options, 'android', $base, 'strength'); throw new RuntimeException('Non-human species accepted a flexible bonus field.'); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'does not use a flexible ability bonus'), 'Unexpected non-human bonus rejection: ' . $e->getMessage()); }
    try { \Core\Modules\Characters\CharacterCreationRules::validate($options, 'human', $base, 'unknown_attribute'); throw new RuntimeException('Unknown human bonus ability was accepted.'); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'valid ability for the human species bonus'), 'Unexpected human bonus rejection: ' . $e->getMessage()); }
    $defaultHuman = \Core\Modules\Characters\CharacterCreationRules::validate($options, 'human', $base, null);
    $equal('strength', $defaultHuman['human_bonus_attribute'], 'Human fallback ability choice was not deterministic.');
});

$test('new character persists Starfinder-inspired attributes and data-driven species and role IDs', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-character-profile-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir);
        $universe = (new UniverseService($storage))->createOrLoad('character-profile-seed');
        $character = (new CharacterService($storage))->create($universe['id'], 'Profile Tester', 'explorer', 'android', ['strength'=>12,'dexterity'=>14,'constitution'=>10,'intelligence'=>12,'wisdom'=>10,'charisma'=>11]);
        $saved = $storage->read('characters', $character['id']);
        $equal('explorer', $saved['role_id'] ?? null, 'Role ID was not persisted');
        $equal('android', $saved['species_id'] ?? null, 'Species ID was not persisted');
        $equal(16, $saved['attributes']['dexterity'] ?? null, 'Android Dexterity adjustment was not applied');
        $equal(14, $saved['base_attributes']['dexterity'] ?? null, 'Unmodified Dexterity score was not retained');
        $equal(10, $saved['ability_points_spent'] ?? null, 'Ability point-buy total was not persisted');
        $equal(6, count($saved['attributes'] ?? []), 'Unexpected initial attribute count');
        try { (new CharacterService($storage))->create($universe['id'], 'Invalid Role', 'not-a-role'); throw new RuntimeException('Unknown role was accepted.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'valid character role'), 'Unexpected role rejection: ' . $e->getMessage()); }
    } finally {
        if (is_dir($dir)) { $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($iterator as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('character can be created safely without a universe association', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-unassigned-character-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir);
        $character = (new CharacterService($storage))->create('', 'Unassigned Tester', 'explorer', 'human', ['strength'=>10,'dexterity'=>10,'constitution'=>10,'intelligence'=>10,'wisdom'=>10,'charisma'=>10], null, 'strength');
        $saved = $storage->read('characters', $character['id']);
        $equal(null, $saved['universe_id'] ?? null, 'Unassigned character unexpectedly has a universe');
        $equal(null, $saved['current_system_id'] ?? null, 'Unassigned character unexpectedly has a location');
        $equal(null, $saved['location'] ?? null, 'Unassigned character unexpectedly has location state');
        $assert(($saved['lifecycle']['last_action'] ?? '') === 'created_unassigned', 'Unassigned creation lifecycle marker missing');
    } finally {
        if (is_dir($dir)) { $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($iterator as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('player-created unassigned character persists its account owner', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-owner-qa-' . bin2hex(random_bytes(5));
    $storage = new \Core\Storage\JsonStorage($dir);
    try {
        $service = new \Core\Modules\Characters\CharacterService($storage);
        $character = $service->create('', 'Owner QA', 'explorer', 'human', [], 'usr_owner_qa', 'strength');
        $assert(($character['owner_account_id'] ?? null) === 'usr_owner_qa', 'Character owner account ID was not persisted.');
        $assert(($character['universe_id'] ?? null) === null, 'New character should remain unassigned.');
    } finally {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
        if (is_dir($dir)) rmdir($dir);
    }
});
$test('character universe assignment is owner-checked, revisioned, and initializes a valid starting location', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-character-assignment-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir);
        $universe = (new UniverseService($storage))->createOrLoad('assignment-service-seed');
        $character = (new CharacterService($storage))->create('', 'Assignment Tester', 'explorer', 'human', [], 'assignment-owner', 'strength');
        $assigned = (new Core\Modules\Characters\CharacterUniverseAssignmentService($storage))->assign($character['id'], 'assignment-owner', $universe['id']);
        $saved = $storage->read('characters', $character['id']);
        $equal('assigned', $assigned['_assignment_status'] ?? null, 'New assignment status was not reported.');
        $equal($universe['id'], $saved['universe_id'] ?? null, 'Universe ID was not committed.');
        $first = $universe['baseline']['systems'][0];
        $equal($first['id'], $saved['current_system_id'] ?? null, 'Character did not start in the first system.');
        $equal($first['id'], $saved['location']['system_id'] ?? null, 'Location projection does not match current system.');
        $equal(1, $saved['revision'] ?? null, 'Assignment did not increment character revision exactly once.');
        $equal('universe_assigned', $saved['lifecycle']['last_action'] ?? null, 'Assignment lifecycle action was not recorded.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('repeating the same character universe assignment is idempotent and preserves progress', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-character-assignment-repeat-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir);
        $universe = (new UniverseService($storage))->createOrLoad('assignment-repeat-seed');
        $character = (new CharacterService($storage))->create('', 'Repeat Assignment Tester', 'explorer', 'human', [], 'assignment-owner', 'strength');
        $service = new Core\Modules\Characters\CharacterUniverseAssignmentService($storage);
        $service->assign($character['id'], 'assignment-owner', $universe['id']);
        $secondSystem = $universe['baseline']['systems'][1];
        $storage->transact('characters', $character['id'], static function (array $record) use ($secondSystem): array {
            $record['current_system_id'] = $secondSystem['id'];
            $record['location'] = ['system_id' => $secondSystem['id'], 'updated_at' => '2026-01-01T00:00:00+00:00'];
            $record['revision'] = 7;
            $record['exploration']['explored_systems'][] = ['system_id' => $secondSystem['id'], 'name' => $secondSystem['name']];
            return $record;
        });
        $before = $storage->read('characters', $character['id']);
        $result = $service->assign($character['id'], 'assignment-owner', $universe['id']);
        $after = $storage->read('characters', $character['id']);
        $equal('already_assigned', $result['_assignment_status'] ?? null, 'Repeated assignment status was not reported.');
        $equal($before, $after, 'Repeated assignment reset or changed character progress.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('character universe assignment rejects another account and a different second universe without mutation', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-character-assignment-owner-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir);
        $universes = new UniverseService($storage);
        $first = $universes->createOrLoad('assignment-owner-first');
        $second = $universes->createOrLoad('assignment-owner-second');
        $character = (new CharacterService($storage))->create('', 'Ownership Assignment Tester', 'explorer', 'human', [], 'correct-owner', 'strength');
        $service = new Core\Modules\Characters\CharacterUniverseAssignmentService($storage);
        try { $service->assign($character['id'], 'wrong-owner', $first['id']); throw new RuntimeException('Foreign account assignment was accepted.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'ownership could not be verified'), 'Unexpected owner rejection.'); }
        $equal(null, $storage->read('characters', $character['id'])['universe_id'] ?? null, 'Foreign owner attempt changed the character.');
        $service->assign($character['id'], 'correct-owner', $first['id']);
        $before = $storage->read('characters', $character['id']);
        try { $service->assign($character['id'], 'correct-owner', $second['id']); throw new RuntimeException('Second universe assignment was accepted.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'already assigned to another universe'), 'Unexpected second-universe rejection.'); }
        $equal($before, $storage->read('characters', $character['id']), 'Rejected reassignment changed the character.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('character universe assignment respects universe and character lifecycle locks', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-character-assignment-lifecycle-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir);
        $universe = (new UniverseService($storage))->createOrLoad('assignment-lifecycle-seed');
        $character = (new CharacterService($storage))->create('', 'Lifecycle Assignment Tester', 'explorer', 'human', [], 'lifecycle-owner', 'strength');
        $storage->transact('characters', $character['id'], static function (array $record): array { $record['lifecycle']['locked'] = true; return $record; });
        try { (new Core\Modules\Characters\CharacterUniverseAssignmentService($storage))->assign($character['id'], 'lifecycle-owner', $universe['id']); throw new RuntimeException('Locked character was assigned.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'Character is locked'), 'Unexpected character lifecycle rejection.'); }
        $equal(null, $storage->read('characters', $character['id'])['universe_id'] ?? null, 'Locked character was partially assigned.');
        $storage->transact('characters', $character['id'], static function (array $record): array { $record['lifecycle']['locked'] = false; return $record; });
        $storage->transact('universes', $universe['id'], static function (array $record): array { $record['lifecycle'] = ['enabled' => true, 'locked' => true]; return $record; });
        try { (new Core\Modules\Characters\CharacterUniverseAssignmentService($storage))->assign($character['id'], 'lifecycle-owner', $universe['id']); throw new RuntimeException('Locked universe accepted assignment.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'Universe is locked'), 'Unexpected universe lifecycle rejection.'); }
        $equal(null, $storage->read('characters', $character['id'])['universe_id'] ?? null, 'Locked universe attempt partially assigned the character.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('Character records cannot be permanently deleted and remain available for archival', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-character-retention-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir); $service = new CharacterService($storage);
        $character = $service->create('', 'Retention QA Pilot', 'Explorer', 'human', [], 'qa-owner', 'strength');
        try { $service->deleteCharacter('', $character['id'], 'Retention QA Pilot', 0); throw new RuntimeException('Permanent character deletion unexpectedly succeeded.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'Permanent character deletion is disabled'), 'Retention policy should reject permanent deletion explicitly.'); }
        $saved = $storage->read('characters', $character['id']);
        $equal($character['id'], $saved['id']); $equal('Retention QA Pilot', $saved['name']);
        $equal('qa-owner', $saved['owner_account_id']);
    } finally { foreach (glob($dir . '/*') ?: [] as $file) { if (is_file($file)) @unlink($file); } @rmdir($dir); }
});


$test('Gameplay discovery, crafting, and ship fitting work with isolated content fixtures', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-gameplay-content-fixture-' . bin2hex(random_bytes(8));
    $content = $dir . '/content';
    mkdir($content, 0770, true);
    try {
        foreach (['items.json', 'recipes.json', 'discoveries.json', 'ship-modules.json', 'item-categories.json', 'item-characteristics.json', 'material-categories.json'] as $file) {
            copy(CORE_ROOT . '/config/content/' . $file, $content . '/' . $file);
        }
        $items = json_decode((string)file_get_contents($content . '/items.json'), true, 512, JSON_THROW_ON_ERROR);
        $rawOre = $items['entries']['iron_ore'];
        $rawOre['label'] = 'QA Raw Ore';
        $items['entries']['raw_ore'] = $rawOre;
        file_put_contents($content . '/items.json', json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $recipes = json_decode((string)file_get_contents($content . '/recipes.json'), true, 512, JSON_THROW_ON_ERROR);
        $recipes['entries'] = ['refine_ore' => ['label' => 'Refine Ore', 'description' => 'QA fixture', 'inputs' => ['raw_ore' => 2], 'output' => ['resource' => 'iron_ingot', 'quantity' => 1]]];
        file_put_contents($content . '/recipes.json', json_encode($recipes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $discoveries = json_decode((string)file_get_contents($content . '/discoveries.json'), true, 512, JSON_THROW_ON_ERROR);
        $discoveries['entries'] = ['mineral_signature' => ['label' => 'Mineral Signature', 'description' => 'QA signal', 'outcome' => 'A mineral deposit was catalogued.', 'reward' => ['resource' => 'raw_ore', 'minimum' => 2, 'maximum' => 2]]];
        $discoveries['scan_rules'] = ['minimum_signals' => 1, 'maximum_signals' => 1];
        file_put_contents($content . '/discoveries.json', json_encode($discoveries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $modules = json_decode((string)file_get_contents($content . '/ship-modules.json'), true, 512, JSON_THROW_ON_ERROR);
        $modules['entries'] = ['propulsion_array' => ['label' => 'Propulsion Array', 'slot' => 'propulsion', 'description' => 'QA fixture', 'inputs' => ['refined_alloy' => 1]]];
        file_put_contents($content . '/ship-modules.json', json_encode($modules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        Core\Modules\ContentCatalog::withContentRoot($content, static function () use ($dir, $assert, $equal): void {
            $storage = new JsonStorage($dir . '/data');
            $universe = (new UniverseService($storage))->createOrLoad('core-fixture-positive-gameplay');
            $character = (new CharacterService($storage))->create($universe['id'], 'Fixture Pilot');
            $record = $storage->read('characters', $character['id']);
            $record['inventory'] = ['resources' => ['raw_ore' => 4, 'refined_alloy' => 1], 'ledger' => []];
            $storage->write('characters', $character['id'], $record);

            $scan = (new CharacterScanService($storage))->scanCurrentSystem($universe['id'], $character['id'], 0);
            $equal('mineral_signature', $scan['scan']['discoveries'][0]['type'] ?? null, 'Fixture discovery signal was not generated.');
            $investigation = (new CharacterDiscoveryService($storage))->investigate($universe['id'], $character['id'], $scan['scan']['discoveries'][0]['id'], 1);
            $equal('raw_ore', $investigation['reward']['resource'] ?? null, 'Fixture investigation reward was not granted.');
            $equal(2, $investigation['character']['revision'], 'Investigation revision did not advance.');

            $craft = (new CharacterCraftingService($storage))->craft($universe['id'], $character['id'], 'refine_ore', 1, 2);
            $equal('crafted', $craft['crafting_status'], 'Fixture recipe did not craft.');
            $equal(4, $craft['character']['inventory']['resources']['raw_ore'] ?? null, 'Craft input was not consumed from the updated inventory.');
            $equal(1, $craft['character']['inventory']['resources']['iron_ingot'] ?? null, 'Craft output was not granted.');

            $fit = (new Core\Modules\Characters\CharacterFittingService($storage))->install($universe['id'], $character['id'], 'propulsion_array', 3);
            $equal('propulsion_array', $fit['character']['ship']['modules']['propulsion']['id'] ?? null, 'Fixture ship module was not installed.');
            $equal(4, $fit['character']['revision'], 'Ship fitting revision did not advance.');
        });
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('scan and investigation state persists in character JSON and uses JSON content', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-content-persist-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir);
        $universe = (new UniverseService($storage))->createOrLoad('content-persistence-seed');
        $characters = new CharacterService($storage);
        $character = $characters->create($universe['id'], 'Content Tester', 'Explorer', 'human', [], null, 'strength');
        $definitions = ContentCatalog::entries('discoveries');
        if ($definitions === []) { $before=$storage->read('characters',$character['id']); try { (new CharacterScanService($storage))->scanCurrentSystem($universe['id'],$character['id'],0); throw new RuntimeException('Empty discovery catalog unexpectedly produced a scan.'); } catch (RuntimeException $e) { $assert(str_contains($e->getMessage(),'No discovery signal definitions are configured'),'Empty discovery catalog was not handled cleanly: '.$e->getMessage()); $assert($before===$storage->read('characters',$character['id']),'Empty discovery scan changed character data.'); return; } }
        $scan = (new CharacterScanService($storage))->scanCurrentSystem($universe['id'], $character['id'], 0);
        $assert(count($scan['scan']['discoveries']) >= 1, 'Scan returned no discoveries.');
        foreach ($scan['scan']['discoveries'] as $discovery) $assert(isset($definitions[$discovery['type']]), 'Scan generated a signal absent from JSON definitions.');
        $first = $scan['scan']['discoveries'][0];
        $investigated = (new CharacterDiscoveryService($storage))->investigate($universe['id'], $character['id'], $first['id'], 1);
        $saved = $storage->read('characters', $character['id']);
        $assert(isset($saved['scans']['systems'][$first['system_id']]['discoveries'][0]['status']), 'Discovery status was not saved to character JSON.');
        $assert(!empty($saved['inventory']['ledger']), 'Discovery reward ledger was not saved to character JSON.');
        $assert(($investigated['reward']['resource'] ?? '') === ($definitions[$first['type']]['reward']['resource'] ?? null), 'Investigation reward did not follow the JSON definition.');
    } finally {
        if (is_dir($dir)) { $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($iterator as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('crafting consumes JSON recipe and persists inventory changes to character JSON', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-content-craft-' . bin2hex(random_bytes(8));
    try {
        $storage = new JsonStorage($dir);
        $universe = (new UniverseService($storage))->createOrLoad('content-crafting-seed');
        $character = (new CharacterService($storage))->create($universe['id'], 'Crafter', 'Explorer', 'human', [], null, 'strength');
        $character['inventory'] = ['resources' => ['raw_ore' => 6], 'ledger' => []];
        $storage->write('characters', $character['id'], $character);
        $availableRecipes=ContentCatalog::entries('recipes');
        if (!isset($availableRecipes['refine_ore'])) { $before=$storage->read('characters',$character['id']); try { (new CharacterCraftingService($storage))->craft($universe['id'],$character['id'],'refine_ore',2,0); throw new RuntimeException('Empty recipe catalog unexpectedly crafted an item.'); } catch (RuntimeException $e) { $assert(str_contains($e->getMessage(),'No crafting recipes are currently configured'),'Empty recipe catalog was not handled cleanly: '.$e->getMessage()); $assert($before===$storage->read('characters',$character['id']),'Empty crafting action changed character data.'); return; } }
        $recipe = $availableRecipes['refine_ore'];
        $result = (new CharacterCraftingService($storage))->craft($universe['id'], $character['id'], 'refine_ore', 2, 0);
        $saved = $storage->read('characters', $character['id']);
        $equal(0, $saved['inventory']['resources']['raw_ore'] ?? null, 'Input resource not consumed');
        $equal($recipe['output']['quantity'] * 2, $saved['inventory']['resources'][$recipe['output']['resource']] ?? null, 'Output resource not persisted');
        $assert(count($saved['inventory']['ledger']) === 2, 'Craft ledger entries were not persisted.');
        $assert(($result['recipe']['output']['resource'] ?? '') === $recipe['output']['resource'], 'Craft result differs from JSON recipe.');
    } finally {
        if (is_dir($dir)) { $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($iterator as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});


$test('content management validates cross-catalog references before saving', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-content-manager-' . bin2hex(random_bytes(8));
    try {
        $content = $dir . '/content'; mkdir($content, 0770, true);
        foreach (['items.json', 'recipes.json', 'discoveries.json', 'ship-modules.json'] as $file) copy(CORE_ROOT . '/config/content/' . $file, $content . '/' . $file);
        $itemsDoc=json_decode((string)file_get_contents($content.'/items.json'),true);$itemsDoc['entries']['raw_ore']=$itemsDoc['entries']['iron_ore'];$itemsDoc['entries']['raw_ore']['label']='Fixture Raw Ore';file_put_contents($content.'/items.json',json_encode($itemsDoc));
        $recipes = json_decode((string)file_get_contents($content . '/recipes.json'), true, 512, JSON_THROW_ON_ERROR);$recipes['entries']=['refine_ore'=>['label'=>'Refine Ore','description'=>'Fixture recipe','inputs'=>['raw_ore'=>1],'output'=>['resource'=>'iron_ingot','quantity'=>1]]];file_put_contents($content.'/recipes.json',json_encode($recipes));
        $manager = new ContentManagementService($content, $dir . '/backups');
        $recipes = json_decode((string)file_get_contents($content . '/recipes.json'), true, 512, JSON_THROW_ON_ERROR);
        $recipes['entries']['refine_ore']['inputs']['missing_resource'] = 1;
        try { $manager->validate('recipes', $recipes); throw new RuntimeException('Unknown item reference was accepted.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'Invalid recipe input'), 'Unexpected validation error: ' . $e->getMessage()); }
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('universe recipes accept material-category inputs and enforce Tool-class required tools', static function () use ($assert): void {
    $dir=sys_get_temp_dir().'/core-universe-category-recipe-'.bin2hex(random_bytes(5));mkdir($dir,0770,true);
    try {
        file_put_contents($dir.'/uni_categorytest.json',json_encode(['schema_version'=>1,'universe_id'=>'uni_categorytest','revision'=>3,'entries'=>['custom_recipe'=>['label'=>'Keep my recipe','inputs'=>[['item_id'=>'iron_ore','quantity'=>1]],'outputs'=>[['item_id'=>'iron_ingot','quantity'=>1]]]]]));
        $manager=new \Core\Modules\UniverseRecipeManagementService($dir,CORE_ROOT.'/config/content/workbench-recipes.json');
        $loaded=$manager->load('uni_categorytest');
        $assert(isset($loaded['entries']['custom_recipe'],$loaded['entries']['stone_mortar_pestle'],$loaded['entries']['silicate_powder']),'Starter recipes must be added to existing universes without removing existing recipes.');
        $recipe=['stone_mortar_pestle'=>['label'=>'Stone Mortar & Pestle','description'=>'Two stones form a simple hand tool.','inputs'=>[['material_category_id'=>'stone','quantity'=>2]],'outputs'=>[['item_id'=>'mortar_pestle','quantity'=>1]],'required_tools'=>[],'required_skills'=>[],'crafting_time'=>[],'crafting_cost'=>null]];
        $saved=$manager->save('uni_categorytest',$loaded['revision'],$recipe);
        $assert(($saved['entries']['stone_mortar_pestle']['inputs'][0]['material_category_id']??'')==='stone','Material category input must survive recipe save.');
        $bad=$recipe;$bad['stone_mortar_pestle']['required_tools']=[['item_id'=>'iron_ore','quantity'=>1]];$rejected=false;
        try{$manager->save('uni_categorytest',$saved['revision'],$bad);}catch(Throwable $e){$rejected=str_contains($e->getMessage(),'classified as a Tool');}
        $assert($rejected,'A resource must not be accepted as a required tool.');
    } finally { $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f)$f->isDir()?@rmdir($f->getPathname()):@unlink($f->getPathname());@rmdir($dir); }
});

$test('material categories are revision-checked and can be assigned to resource items', static function () use ($assert, $equal): void {
    $root=sys_get_temp_dir().'/core-material-category-'.bin2hex(random_bytes(5));mkdir($root.'/content',0770,true);mkdir($root.'/backups',0770,true);
    try {
        copy(CORE_ROOT.'/config/content/material-categories.json',$root.'/content/material-categories.json');
        copy(CORE_ROOT.'/config/content/items.json',$root.'/content/items.json');
        $manager=new \Core\Modules\MaterialCategoryManagementService($root.'/content/material-categories.json',$root.'/backups');
        $doc=$manager->load();$assert(isset($doc['entries']['stone']),'The starter Stone material category must exist.');
        $initialRevision=(int)$doc['revision'];
        $doc['entries']['ceramic']=['label'=>'Ceramic','description'=>'Fired clay materials.'];
        $saved=$manager->save($initialRevision,$doc['entries']);$equal($initialRevision+1,$saved['revision'],'Material category revision must increment exactly once.');
        $assert(is_file($root.'/backups/'.$saved['backup_file']),'Previous material category file must be backed up.');
        $items=json_decode((string)file_get_contents($root.'/content/items.json'),true);$items['entries']['fixture_stone']['material_category_id']='stone';
        file_put_contents($root.'/content/items.json',json_encode($items));
        $blocked=false;try{$manager->save($saved['revision'],['ceramic'=>['label'=>'Ceramic','description'=>'Fired clay materials.']]);}catch(Throwable $e){$blocked=str_contains($e->getMessage(),'still assigned');}
        $assert($blocked,'A material category assigned to an item must not be deleted.');
    } finally { $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f)$f->isDir()?@rmdir($f->getPathname()):@unlink($f->getPathname());@rmdir($root); }
});

$test('item categories are JSON-backed and reject unknown item category IDs', static function () use ($assert, $equal): void {
    $categories = ContentCatalog::itemCategoriesDocument();
    $assert(isset($categories['entries']['resource'], $categories['entries']['material'], $categories['entries']['component']), 'Expected configured item categories are missing.');
    $all = ContentCatalog::allDocuments();
    $assert(isset($all['item_categories']['entries']['resource']), 'Item categories are not exposed through the content API document.');

    $dir = sys_get_temp_dir() . '/core-content-category-' . bin2hex(random_bytes(8));
    try {
        $content = $dir . '/content'; mkdir($content, 0770, true);
        foreach (['items.json', 'recipes.json', 'discoveries.json', 'ship-modules.json'] as $file) copy(CORE_ROOT . '/config/content/' . $file, $content . '/' . $file);
        $manager = new ContentManagementService($content, $dir . '/backups');
        $items = json_decode((string)file_get_contents($content . '/items.json'), true, 512, JSON_THROW_ON_ERROR);
        $items['entries']['iron_ore']['category'] = 'freeform_typo';
        try { $manager->validate('items', $items); throw new RuntimeException('Unknown item category was accepted.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'Invalid item category'), 'Unexpected category validation error: ' . $e->getMessage()); }
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('item category field is a JSON-driven dropdown rather than free text', static function () use ($assert): void {
    $html = (string)file_get_contents(CORE_ROOT . '/index.php') . (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $assert(str_contains($html, 'function itemCategoryOptions(selected'), 'Category dropdown helper is missing.');
    $assert(str_contains($html, 'data-field="category" required'), 'Item category form does not render a required select control.');
    $assert(str_contains($html, 'Category</label><select id="entryField_category"'), 'Item category form does not use a select element.');
    $assert(str_contains($html, 'Item Category') && str_contains($html, 'itemCategoryOptions'), 'Workbench does not explain and render the JSON-backed item category selector.');
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $assert(str_contains($application, '/api/content/item-categories'), 'Dedicated item category API endpoint is missing.');
});

$test('content management atomically saves revisions and verifies previous catalog backup', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-content-manager-save-' . bin2hex(random_bytes(8));
    try {
        $content = $dir . '/content'; mkdir($content, 0770, true);
        foreach (['items.json', 'recipes.json', 'discoveries.json', 'ship-modules.json'] as $file) copy(CORE_ROOT . '/config/content/' . $file, $content . '/' . $file);
        $itemsDoc=json_decode((string)file_get_contents($content.'/items.json'),true);$itemsDoc['entries']['raw_ore']=$itemsDoc['entries']['iron_ore'];$itemsDoc['entries']['raw_ore']['label']='Fixture Raw Ore';file_put_contents($content.'/items.json',json_encode($itemsDoc));
        $doc = json_decode((string)file_get_contents($content . '/recipes.json'), true, 512, JSON_THROW_ON_ERROR);
        $doc['entries']=['refine_ore'=>['label'=>'Refine Ore','description'=>'Original fixture recipe','inputs'=>['raw_ore'=>1],'output'=>['resource'=>'iron_ingot','quantity'=>1]]];
        file_put_contents($content . '/recipes.json', json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $manager = new ContentManagementService($content, $dir . '/backups');
        $doc['entries']['refine_ore']['description'] = 'Updated by regression test.';
        $result = $manager->save('recipes', 1, $doc);
        $equal(2, $result['revision']);
        $saved = json_decode((string)file_get_contents($content . '/recipes.json'), true, 512, JSON_THROW_ON_ERROR);
        $equal('Updated by regression test.', $saved['entries']['refine_ore']['description']);
        $backupPath = $dir . '/backups/content/' . $result['backup_file'];
        $assert(is_file($backupPath), 'Previous content backup is missing.');
        $old = json_decode((string)file_get_contents($backupPath), true, 512, JSON_THROW_ON_ERROR);
        $assert($old['entries']['refine_ore']['description'] !== $saved['entries']['refine_ore']['description'], 'Backup does not contain the previous definition.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('content management round-trip verification preserves numeric item properties', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-content-manager-numeric-' . bin2hex(random_bytes(8));
    try {
        $content = $dir . '/content'; mkdir($content, 0770, true);
        foreach (['items.json', 'recipes.json', 'discoveries.json', 'ship-modules.json'] as $file) copy(CORE_ROOT . '/config/content/' . $file, $content . '/' . $file);
        $manager = new ContentManagementService($content, $dir . '/backups');
        $doc = json_decode((string)file_get_contents($content . '/items.json'), true, 512, JSON_THROW_ON_ERROR);
        $doc['entries']['iron_ore']['tl'] = 1;
        $doc['entries']['iron_ore']['ql'] = 2;
        $initialRevision = (int)($doc['revision'] ?? 1);
        $saved = $manager->save('items', $initialRevision, $doc);
        $equal($initialRevision + 1, $saved['revision'], 'Item catalog revision did not increment after numeric properties were normalized.');
        $reloaded = json_decode((string)file_get_contents($content . '/items.json'), true, 512, JSON_THROW_ON_ERROR);
        $assert(is_float($reloaded['entries']['iron_ore']['tl']), 'Tech Level should retain its numeric float representation through JSON verification.');
        $equal(1.0, $reloaded['entries']['iron_ore']['tl']);
        $equal(2.0, $reloaded['entries']['iron_ore']['ql']);
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('content management rejects stale revisions without overwriting newer content', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-content-manager-stale-' . bin2hex(random_bytes(8));
    try {
        $content = $dir . '/content'; mkdir($content, 0770, true);
        foreach (['items.json', 'recipes.json', 'discoveries.json', 'ship-modules.json'] as $file) copy(CORE_ROOT . '/config/content/' . $file, $content . '/' . $file);
        $itemsDoc=json_decode((string)file_get_contents($content.'/items.json'),true);$itemsDoc['entries']['raw_ore']=$itemsDoc['entries']['iron_ore'];$itemsDoc['entries']['raw_ore']['label']='Fixture Raw Ore';file_put_contents($content.'/items.json',json_encode($itemsDoc));
        $doc = json_decode((string)file_get_contents($content . '/recipes.json'), true, 512, JSON_THROW_ON_ERROR);
        $doc['entries']=['refine_ore'=>['label'=>'Refine Ore','description'=>'Initial fixture','inputs'=>['raw_ore'=>1],'output'=>['resource'=>'iron_ingot','quantity'=>1]]];
        $manager = new ContentManagementService($content, $dir . '/backups');
        $doc['entries']['refine_ore']['description'] = 'First update.';
        $manager->save('recipes', 1, $doc);
        $doc['entries']['refine_ore']['description'] = 'Stale update.';
        try { $manager->save('recipes', 1, $doc); throw new RuntimeException('Stale content revision was accepted.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'revision conflict'), 'Unexpected stale revision response: ' . $e->getMessage()); }
        $saved = json_decode((string)file_get_contents($content . '/recipes.json'), true, 512, JSON_THROW_ON_ERROR);
        $assert($saved['entries']['refine_ore']['description'] === 'First update.', 'Stale update overwrote newer content.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('item characteristic values persist through content save and reload', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-item-characteristics-roundtrip-' . bin2hex(random_bytes(8));
    try {
        $content = $dir . '/content'; mkdir($content, 0770, true);
        foreach (['items.json', 'recipes.json', 'discoveries.json', 'ship-modules.json'] as $file) copy(CORE_ROOT . '/config/content/' . $file, $content . '/' . $file);
        $manager = new ContentManagementService($content, $dir . '/backups');
        $doc = json_decode((string)file_get_contents($content . '/items.json'), true, 512, JSON_THROW_ON_ERROR);
        $initialRevision = is_int($doc['revision'] ?? null) && $doc['revision'] > 0 ? $doc['revision'] : 1;
        $doc['entries']['iron_ore']['characteristics']['rarity'] = 'exceptional';
        $saved = $manager->save('items', $initialRevision, $doc);
        $equal($initialRevision + 1, $saved['revision'], 'Item catalog revision did not increment.');
        $reloaded = json_decode((string)file_get_contents($content . '/items.json'), true, 512, JSON_THROW_ON_ERROR);
        $equal('exceptional', $reloaded['entries']['iron_ore']['characteristics']['rarity'], 'Characteristic value did not survive save/reload.');
        $backup = json_decode((string)file_get_contents($dir . '/backups/content/' . $saved['backup_file']), true, 512, JSON_THROW_ON_ERROR);
        $equal('common', $backup['entries']['iron_ore']['characteristics']['rarity'], 'Backup did not preserve the prior characteristic value.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); @rmdir($dir); }
    }
});

$test('item characteristics are defined in JSON and exposed by the aggregate content document', static function () use ($assert, $equal): void {
    $schema = ContentCatalog::itemCharacteristicsDocument();
    $assert(isset($schema['categories']['resource']['fields']['rarity']['options']['rare']), 'Rarity enum schema is missing.');
    $all = ContentCatalog::allDocuments();
    $assert(isset($all['item_characteristics']['entries']['resource']), 'Item characteristic schema is not exposed in aggregate content.');
    $assert(isset($all['items']['entries']['crystalline_gemstone']['characteristics']['rarity']), 'Existing item does not include characteristic metadata.');
    $equal('rare', $all['items']['entries']['crystalline_gemstone']['characteristics']['rarity']);
});

$test('required text characteristics reject blank and whitespace-only values', static function () use ($assert): void {
    $schema = ContentCatalog::itemCharacteristicsDocument();
    $schema['categories']['resource']['fields']['description_test'] = ['label'=>'Description test','type'=>'text','required'=>true,'min_length'=>1,'default'=>'valid'];
    foreach (['', '   '] as $bad) {
        $candidate = ContentCatalog::document('items');
        $candidate['entries']['iron_ore']['characteristics']['description_test'] = $bad;
        try { ContentCatalog::validateDocuments(['items'=>$candidate, 'recipes'=>ContentCatalog::document('recipes'), 'discoveries'=>ContentCatalog::document('discoveries'), 'ship_modules'=>ContentCatalog::document('ship_modules')], $schema); throw new RuntimeException('Blank required text was accepted.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'Invalid value for item characteristic'), 'Unexpected required-text validation error: '.$e->getMessage()); }
    }
});

$test('characteristic defaults and required text constraints are rendered in structured editor', static function () use ($assert): void {
    $html = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $assert(str_contains($html, 'field.default'), 'Schema defaults are not used to prefill characteristic controls.');
    $assert(str_contains($html, 'field.min_length'), 'Text minimum length is not rendered.');
    $assert(str_contains($html, 'if (control.required) throw new Error(`Characteristic ${key} is required.`)'), 'Required characteristic values are not enforced in the editor.');
});

$test('item characteristic values reject unknown enum values and unknown fields', static function () use ($assert): void {
    $items = ContentCatalog::document('items');
    $items['entries']['iron_ore']['characteristics']['rarity'] = 'ultra_cosmic';
    try { ContentCatalog::validateDocuments(['items'=>$items, 'recipes'=>ContentCatalog::document('recipes'), 'discoveries'=>ContentCatalog::document('discoveries'), 'ship_modules'=>ContentCatalog::document('ship_modules')]); throw new RuntimeException('Unknown characteristic enum value was accepted.'); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'Invalid value for item characteristic'), 'Unexpected characteristic validation error: ' . $e->getMessage()); }
    $items = ContentCatalog::document('items');
    $items['entries']['iron_ore']['characteristics']['made_up_field'] = 'bad';
    try { ContentCatalog::validateDocuments(['items'=>$items, 'recipes'=>ContentCatalog::document('recipes'), 'discoveries'=>ContentCatalog::document('discoveries'), 'ship_modules'=>ContentCatalog::document('ship_modules')]); throw new RuntimeException('Unknown characteristic field was accepted.'); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'Unknown item characteristic'), 'Unexpected unknown-field error: ' . $e->getMessage()); }
});

$test('structured item editor renders characteristic controls from the selected category schema', static function () use ($assert): void {
    $html = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $assert(str_contains($html, 'function renderCharacteristicFields(categoryId'), 'Dynamic characteristic renderer is missing.');
    $assert(str_contains($html, 'data-characteristic-type="enum"'), 'Enum characteristic dropdown rendering is missing.');
    $assert(str_contains($html, 'entry.characteristics=readCharacteristicValues()'), 'Item characteristics are not persisted from the structured form.');
    $assert(is_file(CORE_ROOT . '/config/content/item-characteristics.json'), 'Characteristic schema JSON is missing.');
    $app = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $assert(str_contains($app, '/api/content/item-characteristics'), 'Characteristic schema API route is missing.');
});

$test('Workbench defaults to structured content editing with optional advanced JSON', static function () use ($assert): void {
    $html = (string)file_get_contents(CORE_ROOT . '/index.php');
    foreach (['Content Studio', 'contentEntrySelect', 'contentAddEntryButton', 'contentDeleteEntryButton', 'contentApplyEntryButton', 'contentAdvancedDetails', 'contentUseJsonButton', 'contentRefreshJsonButton'] as $needle) {
        $assert(str_contains($html, $needle), 'Missing structured content editor feature: ' . $needle);
    }
    $assert((bool)preg_match('/<details id="contentAdvancedDetails">/', $html), 'Advanced JSON editor should be collapsed by default.');
});


$test('CORE runtime module provides only shared configuration and persistence', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-runtime-module-' . bin2hex(random_bytes(6));
    try {
        $config = ['storage' => ['path' => $dir . '/data']];
        $services = new Core\Modules\ServiceContainer();
        $registry = new Core\Modules\ModuleRegistry(new Core\Modules\ModuleContext($services));
        $registry->register(new Core\Modules\Core\CoreRuntimeModule($config));
        $order = $registry->bootAll();
        if ($order !== ['core.runtime']) throw new RuntimeException('Unexpected CORE runtime module boot order.');
        $assert($services->has('core.config'), 'Runtime config service was not registered.');
        $assert($services->has('core.storage'), 'Runtime storage service was not registered.');
        $assert(!$services->has('universe.service'), 'Runtime module must not own universe services.');
        $assert(!$services->has('character.service'), 'Runtime module must not own character services.');
        $assert($services->get('core.storage') instanceof JsonStorage, 'CORE runtime storage service has the wrong type.');
        $assert(is_dir($dir . '/data'), 'CORE runtime module did not initialize the configured storage directory.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('CORE domain modules compose services in declared dependency order', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-domain-modules-' . bin2hex(random_bytes(6));
    try {
        $config = ['storage' => ['path' => $dir . '/data']];
        $services = new Core\Modules\ServiceContainer();
        $registry = new Core\Modules\ModuleRegistry(new Core\Modules\ModuleContext($services));
        // Register in reverse dependency order to prove the registry resolves dependencies.
        $registry->register(new Core\Modules\Core\CoreContentModule());
        $registry->register(new Core\Modules\Core\CoreDataManagementModule());
        $registry->register(new Core\Modules\Mining\MiningModule());
        $registry->register(new Core\Modules\Skills\SkillsModule());
        $registry->register(new Core\Modules\Characters\CharacterModule());
        $registry->register(new Core\Modules\Universe\UniverseModule());
        $registry->register(new Core\Modules\Core\CoreRuntimeModule($config));
        $equal(
            ['core.runtime', 'core.universe', 'core.content', 'core.data-management', 'core.characters', 'core.skills', 'core.mining'],
            $registry->bootAll(),
            'CORE modules did not boot in dependency order.'
        );
        foreach ([
            'universe.service', 'universe.lifecycle', 'navigation.routes', 'universe.backups', 'universe.deletion',
            'character.service', 'character.universe-assignment', 'character.travel', 'character.scan', 'character.discovery', 'character.crafting',
            'character.fitting', 'character.lifecycle', 'character.skills', 'mining.service', 'data.management', 'content.characteristics', 'content.management',
        ] as $id) {
            $assert($services->has($id), 'Expected domain service was not registered: ' . $id);
        }
        $assert($services->get('universe.service') instanceof Core\Modules\Universe\UniverseService, 'Universe service has the wrong type.');
        $assert($services->get('character.service') instanceof Core\Modules\Characters\CharacterService, 'Character service has the wrong type.');
        $assert($services->get('character.universe-assignment') instanceof Core\Modules\Characters\CharacterUniverseAssignmentService, 'Character assignment service has the wrong type.');
        $assert($services->get('universe.deletion') instanceof Core\Modules\UniverseDeletionService, 'Universe deletion service has the wrong type.');
        $assert($services->get('character.skills') instanceof Core\Modules\Characters\CharacterSkillService, 'Character skills service has the wrong type.');
        $assert($services->get('mining.service') instanceof Core\Modules\Mining\MiningService, 'Mining service has the wrong type.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('player workflows boot and reuse the standard application module services', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-player-module-boot-' . bin2hex(random_bytes(6));
    try {
        $app = new Core\Application();
        $config = ['storage' => ['path' => $dir . '/data'], 'logging' => ['path' => $dir . '/logs/core.log']];
        $order = $app->bootDefaultModules($config);
        $equal(['core.runtime', 'core.universe', 'core.characters', 'core.skills', 'core.mining', 'core.data-management', 'core.content'], $order, 'Unexpected player workflow module boot order.');
        $assert($app->services()->get('core.storage') instanceof JsonStorage, 'Player workflow did not reuse module storage.');
        $assert($app->services()->get('universe.service') instanceof Core\Modules\Universe\UniverseService, 'Player workflow universe service was not booted.');
        $assert($app->services()->get('character.service') instanceof Core\Modules\Characters\CharacterService, 'Player workflow character service was not booted.');
        $assert($app->services()->get('character.universe-assignment') instanceof Core\Modules\Characters\CharacterUniverseAssignmentService, 'Player workflow assignment service was not booted.');
        $assert($app->services()->get('character.skills') instanceof Core\Modules\Characters\CharacterSkillService, 'Player workflow skills service was not booted.');
        $assert($app->services()->get('mining.service') instanceof Core\Modules\Mining\MiningService, 'Player workflow mining service was not booted.');
        $equal($order, $app->bootDefaultModules($config), 'Repeated default module boot should be idempotent.');
        $action = (string)file_get_contents(CORE_ROOT . '/player/player-action.php');
        foreach (['bootDefaultModules()', "get('core.storage')", "get('character.service')", "get('universe.service')", "get('character.universe-assignment')"] as $needle) {
            $assert(str_contains($action, $needle), 'Player action does not use shared module service: ' . $needle);
        }
        foreach (['new \\Core\\Storage\\JsonStorage', 'new \Core\Modules\Characters\\CharacterService', 'new \Core\Modules\Universe\\UniverseService', 'new \Core\Modules\Characters\\CharacterUniverseAssignmentService'] as $needle) {
            $assert(!str_contains($action, $needle), 'Player action still constructs a domain service directly: ' . $needle);
        }
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('module registry boots a demonstration module and exposes its service', static function () use ($assert, $equal): void {
    $services = new Core\Modules\ServiceContainer();
    $registry = new Core\Modules\ModuleRegistry(new Core\Modules\ModuleContext($services));
    $registry->register(new Core\Modules\Demo\DemoModule());
    $equal(['demo'], $registry->bootAll(), 'Unexpected module boot order.');
    $greeting = $services->get('demo.greeting');
    $assert(is_callable($greeting), 'Demo service was not registered as a callable.');
    $equal('Hello, CORE!', $greeting('CORE'), 'Demo module did not execute correctly.');
});
$test('module registry rejects duplicate module names', static function () use ($assert): void {
    $registry = new Core\Modules\ModuleRegistry(new Core\Modules\ModuleContext(new Core\Modules\ServiceContainer()));
    $registry->register(new Core\Modules\Demo\DemoModule());
    try { $registry->register(new Core\Modules\Demo\DemoModule()); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'already registered'), 'Unexpected duplicate-module error.'); return; }
    throw new RuntimeException('Duplicate module registration was accepted.');
});
$test('module registry rejects missing dependencies before booting modules', static function () use ($assert): void {
    $module = new class implements Core\Modules\ModuleInterface {
        public function name(): string { return 'needs_base'; }
        public function version(): string { return '1.0.0'; }
        public function dependencies(): array { return ['base']; }
        public function boot(Core\Modules\ModuleContext $context): void { throw new RuntimeException('Must not boot.'); }
    };
    $registry = new Core\Modules\ModuleRegistry(new Core\Modules\ModuleContext(new Core\Modules\ServiceContainer()));
    $registry->register($module);
    try { $registry->bootAll(); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), "requires missing module 'base'"), 'Unexpected missing-dependency error.'); return; }
    throw new RuntimeException('Missing module dependency was accepted.');
});
$test('module registry boots dependencies before dependent modules', static function () use ($equal): void {
    $order = [];
    $base = new class($order) implements Core\Modules\ModuleInterface {
        public array $order;
        public function __construct(array &$order) { $this->order =& $order; }
        public function name(): string { return 'base'; }
        public function version(): string { return '1.0.0'; }
        public function dependencies(): array { return []; }
        public function boot(Core\Modules\ModuleContext $context): void { $this->order[] = 'base'; }
    };
    $child = new class($order) implements Core\Modules\ModuleInterface {
        public array $order;
        public function __construct(array &$order) { $this->order =& $order; }
        public function name(): string { return 'child'; }
        public function version(): string { return '1.0.0'; }
        public function dependencies(): array { return ['base']; }
        public function boot(Core\Modules\ModuleContext $context): void { $this->order[] = 'child'; }
    };
    $registry = new Core\Modules\ModuleRegistry(new Core\Modules\ModuleContext(new Core\Modules\ServiceContainer()));
    $registry->register($child); $registry->register($base); $registry->bootAll();
    $equal(['base', 'child'], $order, 'Modules did not boot in dependency order.');
});
$test('module registry detects dependency cycles', static function () use ($assert): void {
    $a = new class implements Core\Modules\ModuleInterface {
        public function name(): string { return 'cycle_a'; }
        public function version(): string { return '1'; }
        public function dependencies(): array { return ['cycle_b']; }
        public function boot(Core\Modules\ModuleContext $context): void {}
    };
    $b = new class implements Core\Modules\ModuleInterface {
        public function name(): string { return 'cycle_b'; }
        public function version(): string { return '1'; }
        public function dependencies(): array { return ['cycle_a']; }
        public function boot(Core\Modules\ModuleContext $context): void {}
    };
    $registry = new Core\Modules\ModuleRegistry(new Core\Modules\ModuleContext(new Core\Modules\ServiceContainer()));
    $registry->register($a); $registry->register($b);
    try { $registry->bootAll(); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'dependency cycle'), 'Unexpected cycle error.'); return; }
    throw new RuntimeException('Module dependency cycle was accepted.');
});
$test('service container rejects duplicate IDs and reports missing services', static function () use ($assert, $equal): void {
    $services = new Core\Modules\ServiceContainer();
    $services->set('example.value', 42);
    $equal(42, $services->get('example.value'));
    try { $services->set('example.value', 99); throw new RuntimeException('Duplicate service ID was accepted.'); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'already registered'), 'Unexpected duplicate service error.'); }
    try { $services->get('missing'); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'not registered'), 'Unexpected missing service error.'); return; }
    throw new RuntimeException('Missing service lookup was accepted.');
});

$test('Universe assignment displays the player-entered seed instead of the internal universe ID', static function () use ($assert): void {
    $action = file_get_contents(CORE_ROOT . '/player/player-action.php');
    $selection = file_get_contents(CORE_ROOT . '/player/selection.php');
    $assert(is_string($action) && str_contains($action, "core_flash_universe_seed'] = \$seed"), 'Universe action must store the entered seed in a session flash.');
    $assert(is_string($selection) && str_contains($selection, 'Your universe seed:') && str_contains($selection, 'core_flash_universe_seed'), 'Selection screen must show and consume the seed flash.');
    $assert(str_contains($selection, 'unset($_SESSION[\'core_flash_universe_seed\'])'), 'Seed flash must be one-time.');
});
$test('Character creation includes an interactive Babylon.js primitive preview', static function () use ($assert): void {
    $page = file_get_contents(CORE_ROOT . '/player/character-create.php');
    $js = file_get_contents(CORE_ROOT . '/player/character-preview.js');
    $assert(is_string($page) && str_contains($page, 'cdn.babylonjs.com/9.40.0/babylon.js') && str_contains($page, 'characterPreviewCanvas'), 'Character creation page must include Babylon.js and its preview canvas.');
    foreach (['BABYLON.Engine', 'BABYLON.ArcRotateCamera', 'CreateSphere', 'CreateCylinder', 'CreateGround', 'CreateTorus', 'attachControl', 'previewColor', '3D preview failed'] as $needle) {
        $assert(is_string($js) && str_contains($js, $needle), 'Character preview script missing marker: ' . $needle);
    }
});

$test('Character creation workspace exposes explained sections and a neutral standing preview', static function () use ($assert): void {
    $page = (string)file_get_contents(CORE_ROOT . '/player/character-create.php');
    $script = (string)file_get_contents(CORE_ROOT . '/player/character-creation.js');
    $preview = (string)file_get_contents(CORE_ROOT . '/player/character-preview.js');
    foreach (['Appearance', 'Role', 'Attributes', 'Skills &amp; Feats', 'Traits &amp; Benefits', 'Inventory', 'Background', 'Misc'] as $section) {
        $assert(str_contains($page, $section), 'Character creation section is missing: ' . $section);
    }
    $assert(str_contains($page, 'role="tablist"') && str_contains($page, 'role="tabpanel"'), 'Character creation navigation needs accessible tabs and panels.');
    $assert(str_contains($script, 'activateTab') && str_contains($script, 'updateDescriptions'), 'Character creation tabs/descriptions are not wired.');
    $assert(str_contains($preview, 'Neutral standing idle') && str_contains($preview, 'Neutral rest pose'), 'Character preview must identify its neutral standing/rest state.');
    $assert(!preg_match('/walking\.start|walking\.speedRatio/i', $preview), 'Character creation preview must not start the walking animation.');
});

$test('Player game API root uses the public URL path, not the filesystem path', static function () use ($assert): void {
    $game = file_get_contents(CORE_ROOT . '/player/game.php');
    $js = file_get_contents(CORE_ROOT . '/player/player.js');
    $assert(is_string($game) && str_contains($game, '$urlRoot = rtrim(str_replace'), 'Player game page must derive a URL root from SCRIPT_NAME.');
    $assert(str_contains($game, 'data-api-root="<?= htmlspecialchars($urlRoot'), 'Player page must pass the URL root to its JavaScript.');
    $assert(str_contains($js, 'const api = path => `${apiRoot}/api/${path}`;'), 'Player API requests must be based on the public URL root.');
    $assert(is_file(CORE_ROOT . '/api/character-options.php'), 'Character options endpoint wrapper must exist.');
});

$test('Universe settings are deterministic, persisted in generated baseline, and affect identity', static function () use ($assert, $equal): void {
    $generator = new Core\Modules\Universe\UniverseGenerator();
    $aSettings = ['system_density'=>20,'anomaly_rate'=>10,'binary_star_rate'=>20,'nebula_presence'=>30];
    $bSettings = ['system_density'=>80,'anomaly_rate'=>60,'binary_star_rate'=>40,'nebula_presence'=>50];
    $a = $generator->generate('same-visible-seed', $aSettings);
    $equal($a, $generator->generate('same-visible-seed', $aSettings));
    $b = $generator->generate('same-visible-seed', $bSettings);
    $assert($a['id'] !== $b['id'], 'Different settings with the same seed must produce different universe IDs.');
    $equal($aSettings, $a['settings']);
    try { $generator->generate('invalid', ['system_density'=>101]); throw new RuntimeException('Out-of-range setting accepted.'); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), '0 to 100')); }
});
$test('Gameplay script only targets controls present on the game page and surfaces boot failures', static function () use ($assert): void {
    $game = (string)file_get_contents(CORE_ROOT . '/player/game.php'); $js = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    foreach (['notice','gameLayout','renderCanvas','mapStatus','universeName','travelButton','selectedName'] as $id) $assert(str_contains($game, 'id="' . $id . '"'), 'Gameplay page is missing required element ' . $id . '.');
    $assert(!str_contains($js, "$('universeForm')") && !str_contains($js, "$('characterRole')"), 'Gameplay script must not bind controls belonging to the removed creation screen.');
    $assert(str_contains($js, 'Could not enter gameplay:') && str_contains($js, 'non-JSON data'), 'Gameplay boot and API failures must be shown clearly.');
    $assert(str_contains($js, 'AbortSignal.timeout(12000)'), 'Gameplay API requests must time out instead of leaving the loading screen indefinitely.');
    $assert(str_contains($js, 'try { await loadNavigation(); } catch (error)') && str_contains($js, 'renderMap();'), 'Navigation API failure must not prevent the assigned universe map from rendering.');
});
$test('Play page boots assigned universe and selected character directly', static function () use ($assert): void {
    $game = file_get_contents(CORE_ROOT . '/player/game.php'); $js = file_get_contents(CORE_ROOT . '/player/player.js');
    $assert(str_contains($game, "'universe' => \$playerUniverse") && str_contains($game, "'character' => \$selectedCharacter") && str_contains($game, "'characterId' => \$selectedCharacterId"), 'Game page must pass its validated universe and character to JS.');
    $assert(str_contains($js, 'const boot = window.CORE_BOOT || {}') && str_contains($js, 'try { await loadNavigation(); } catch (error)') && str_contains($js, 'updateCharacterPanel();') && str_contains($js, 'renderMap();'), 'Player JS must boot the actual assigned universe and character without reseeding.');
});
$test('Universe creation exposes settings and uses server-generated Babylon preview data', static function () use ($assert): void {
    $page = file_get_contents(CORE_ROOT . '/player/universe-create.php');
    foreach (['system_density','anomaly_rate','binary_star_rate','nebula_presence','universePreviewCanvas','api/universe-preview.php'] as $needle) $assert(str_contains($page, $needle), 'Universe creation missing '.$needle);
});

$test('Character Selection removes disabled Play and provides separate 3D character and universe previews', static function () use ($assert): void {
    $selection = (string)file_get_contents(CORE_ROOT . '/player/selection.php');
    $assert(!str_contains($selection, 'Play · Universe required'), 'Disabled Play button is still present');
    $assert(str_contains($selection, 'character-portrait-canvas'), 'Character portrait canvas missing');
    $assert(str_contains($selection, 'character-universe-canvas'), 'Universe preview canvas missing');
    $assert(str_contains($selection, 'character-roster-preview.js'), 'Roster preview script is not loaded');
});
$test('Character selection has one account navigation action and shows player workflow progress', static function () use ($assert): void {
    $selection = (string)file_get_contents(CORE_ROOT . '/player/selection.php');
    $css = (string)file_get_contents(CORE_ROOT . '/player/player.css');
    $assert(str_contains($selection, 'aria-label="Player navigation"'), 'Player navigation needs an accessible label.');
    $assert(str_contains($selection, 'Account &amp; sign out'), 'Account navigation should clearly identify account/sign-out access.');
    $assert(!str_contains($selection, 'Account / sign out'), 'Duplicate account navigation item remains.');
    $assert(str_contains($selection, 'aria-label="Player setup progress"'), 'Player setup progress indicator is missing.');
    $assert(str_contains($selection, 'aria-current="step"'), 'Current workflow step must be announced accessibly.');
    $assert(str_contains($css, '.flow-steps') && str_contains($css, '@media(max-width:560px){.player-flow'), 'Responsive workflow progress styling is missing.');
});
$test('Gameplay does not expose redundant character creation action', static function () use ($assert): void {
    $game = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $js = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    $assert(!str_contains($game, 'id="newCharacterButton"'), 'Gameplay still exposes Create a character button');
    $assert(!str_contains($js, "$('newCharacterButton').addEventListener"), 'Gameplay still wires the removed character creation action');
});
$test('Workbench character listing requires an explicitly managed universe and never falls back to a global registry', static function () use ($assert): void {
    $workbench = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $refreshStart = strpos($workbench, 'async function refreshCharacters(');
    $refreshEnd = strpos($workbench, "document.getElementById('refreshCharactersButton')", $refreshStart);
    $assert($refreshStart !== false && $refreshEnd !== false && $refreshEnd > $refreshStart, 'Managed-universe character refresh function is missing.');
    $refreshBody = substr($workbench, $refreshStart, $refreshEnd - $refreshStart);
    $assert(str_contains($refreshBody, 'if (!currentUniverseId)'), 'Character listing must show the explicit no-selection state without a managed universe.');
    $assert(str_contains($refreshBody, 'api/admin-characters.php?'), 'Character listing must load the managed universe character API.');
    $assert(!str_contains($refreshBody, 'api/data-management.php') && !str_contains($refreshBody, 'api/admin-character-create.php'), 'Character listing must not fall back to a global cross-universe registry.');
});
$test('New universe records persist the original seed and generation settings', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-universe-settings-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        $settings = ['system_density'=>42,'anomaly_rate'=>18,'binary_star_rate'=>37,'nebula_presence'=>22];
        $universe = (new Core\Modules\Universe\UniverseService($storage))->createOrLoad('persistent-seed-test', $settings);
        $equal('persistent-seed-test', $universe['seed']);
        $equal($settings, $universe['settings']);
        $loaded = $storage->read('universes', $universe['id']);
        $equal('persistent-seed-test', $loaded['seed']);
        $equal($settings, $loaded['settings']);
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('Signed-in account portal continues to character selection', static function () use ($assert): void {
    $account = (string)file_get_contents(CORE_ROOT . '/player/account.php');
    $assert(str_contains($account, 'href="<?=$base?>/selection.php">Continue to character selection'), 'Signed-in account CTA must lead to character selection.');
    $assert(str_contains($account, 'authenticated API writes are protected by session CSRF validation'), 'Account page must not claim implemented authorization is missing.');
    $assert(!str_contains($account, 'href="<?=$base?>/game.php">Continue to game prototype'), 'Account portal must not bypass character selection.');
});
$test('Account listing is non-provisioning and exposes only safe management metadata', static function () use ($assert): void {
    $api = (string)file_get_contents(CORE_ROOT . '/api/player-accounts-admin.php');
    $workbench = (string)file_get_contents(CORE_ROOT . '/index.php') . (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $assert(!str_contains($api, 'test_account_provisioned') && !str_contains($api, 'On a fresh development install, provision a test account'), 'Listing must not create a development account as a side effect.');
    foreach (['account_type','status','created_at'] as $field) $assert(str_contains($api, "'" . $field . "'=>"), 'Account list must expose ' . $field . ' metadata.');
    foreach (['<th>Email</th>','<th>Type</th>','<th>Status</th>','<th>Created</th>'] as $column) $assert(str_contains($workbench, $column), 'Account table missing column ' . $column . '.');
    $assert(!str_contains($workbench, 'Test credentials: <strong>test@core.local</strong>'), 'Workbench must not display reusable test credentials in the account panel.');
});
$test('Player prototype QA matches authenticated boot-data architecture', static function () use ($assert): void {
    $js = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    $game = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    foreach (["BABYLON.Engine", "BABYLON.ArcRotateCamera", 'api(`navigation.php?universe_id=', "mesh.metadata={entityId:system.id,entityType:'system'}", 'api(`navigation-route.php?universe_id=', "api('character-travel.php')", 'const boot = window.CORE_BOOT || {}'] as $needle) {
        $assert(str_contains($js, $needle), 'Player JavaScript is missing current architecture marker: ' . $needle);
    }
    $assert(str_contains($game, "'universe' => \$playerUniverse") && str_contains($game, "'character' => \$selectedCharacter"), 'Gameplay page must inject the selected character and assigned universe.');
});

$test('Workbench Characters tab lists the managed universe with location and row-level actions', static function () use ($assert): void {
    $html = (string)file_get_contents(CORE_ROOT . '/index.php');
    $js = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $css = (string)file_get_contents(CORE_ROOT . '/assets/admin.css');
    foreach (['character-admin-table', 'characterManagedUniverse', 'openAddCharacterButton', 'characterSearch', 'characterFilter', 'characterFirstPage', 'characterPreviousPage', 'characterNextPage', 'characterLastPage', 'characterEditConstellation', 'characterEditSystem', 'characterEditWorld'] as $needle) {
        $assert(str_contains($html, $needle) || str_contains($js, $needle) || str_contains($css, $needle), 'Characters Workbench is missing expected feature: ' . $needle);
    }
    foreach (["['Character', 'Constellation', 'System', 'World', 'Status', 'Actions']", "editButton.textContent='Edit'", "toggleButton.textContent = lifecycle.enabled === false ? 'Enable' : 'Disable'", "deleteButton.textContent='Delete'", "fetch('api/admin-character-location.php'", "fetch('api/admin-character-archive.php'"] as $needle) {
        $assert(str_contains($js, $needle), 'Characters listing or action wiring is missing: ' . $needle);
    }
    $assert(str_contains($js, "new URLSearchParams({ universe_id: currentUniverseId") && str_contains($js, 'page: String(characterAdminPage)') && str_contains($js, 'pagination.total_pages'), 'Characters listing must use the managed universe and server-side pagination.');
    $assert(!str_contains($html, '<h2>Characters &amp; Travel</h2>'), 'The old Characters & Travel heading should be retired.');
    $assert(!str_contains($js, 'deleteCharacterButton'), 'Permanent character deletion controls must be absent.');
    $assert(!str_contains($css, '.character-admin-list{display:grid'), 'Character registry must not use the old card grid.');
});

$test('Gameplay navigation keeps Character Selection in the page header', static function () use ($assert): void {
    $html = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $assert(str_contains($html, 'class="character-selection-link"'), 'Character Selection should be a styled header navigation link.');
    $assert(!str_contains($html, 'map-back-link'), 'Character Selection must not be duplicated beside the map toolbar.');
});
$test('Gameplay map toolbar has no redundant Reset view control', static function () use ($assert): void {
    $html = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $js = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    $assert(!str_contains($html, 'resetMapView'), 'Reset view control should be removed from the map toolbar.');
    $assert(!str_contains($js, "$('resetMapView')"), 'Reset view handler should be removed with its control.');
});

$test('Workbench styles and behavior are loaded from dedicated assets', static function () use ($assert): void {
    $html = (string)file_get_contents(CORE_ROOT . '/index.php');
    $assert(str_contains($html, "assets/admin.css?v=<?= htmlspecialchars(\$coreReleaseVersion, ENT_QUOTES, 'UTF-8') ?>"), 'Workbench stylesheet asset is not referenced.');
    $assert(str_contains($html, "assets/admin.js?v=<?= htmlspecialchars(\$coreReleaseVersion, ENT_QUOTES, 'UTF-8') ?>"), 'Workbench JavaScript asset is not referenced.');
    $assert(!str_contains($html, '<style>') && !str_contains($html, '<script>'), 'Workbench still embeds its main stylesheet or script.');
    $assert(is_file(CORE_ROOT . '/assets/admin.css') && is_file(CORE_ROOT . '/assets/admin.js'), 'Extracted workbench assets are missing.');
});


$test('Player-facing copy uses universe terminology and current account security state', static function () use ($assert): void {
    $files = ['player/index.php', 'player/account.php', 'player/character-create.php', 'player/universe-create.php', 'player/selection.php', 'player/game.php'];
    foreach ($files as $file) {
        $source = (string)file_get_contents(CORE_ROOT . '/' . $file);
        $assert(!preg_match('/frontier/i', $source), 'Player-facing file still contains prohibited frontier wording: ' . $file);
    }
    $account = (string)file_get_contents(CORE_ROOT . '/player/account.php');
    $assert(str_contains($account, 'authenticated API writes are protected by session CSRF validation'), 'Account security notice is stale.');
    $game = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $assert(!str_contains($game, 'characterCreationScreen') && !str_contains($game, 'Full point-buy and species adjustments are not implemented yet'), 'Gameplay still contains the obsolete duplicate character-creation screen.');
});


$test('Character previews rotate the complete imported GLB rig toward the camera', static function () use ($assert): void {
    $creation = (string)file_get_contents(CORE_ROOT . '/player/character-preview.js');
    $roster = (string)file_get_contents(CORE_ROOT . '/player/character-roster-preview.js');
    foreach ([$creation, $roster] as $index => $js) {
        $assert(str_contains($js, 'result.transformNodes || []'), 'Preview ' . $index . ' must include imported transform nodes.');
        $assert(str_contains($js, 'new BABYLON.TransformNode('), 'Preview ' . $index . ' must rotate a wrapper around the complete rig.');
        $assert(str_contains($js, 'importedRoots.forEach((node) => { node.parent = modelRoot; })'), 'Preview ' . $index . ' must parent every imported root to the wrapper.');
        $assert(str_contains($js, 'modelRoot.rotation.y += Math.PI'), 'Preview ' . $index . ' must face the known +Z model front toward its -Z camera.');
    }
});
$test('System overview orbit tubes and planets share the same local orbital plane', static function () use ($assert): void {
    $js = (string)file_get_contents(CORE_ROOT . '/player/system-view.js');
    $assert(str_contains($js, 'BABYLON.MeshBuilder.CreateTube(`orbit-${index}`'), 'System orbit must be generated from explicit path geometry.');
    $assert(str_contains($js, 'orbitPath.push(new BABYLON.Vector3('), 'System orbit path must use explicit local coordinates.');
    $assert(str_contains($js, 'window.CORE_ORBITS.layout'), 'System view must use the shared orbital layout.');
    $assert(!str_contains($js, 'plane.rotation'), 'System view must not invent orbital inclinations.');
    $assert(!str_contains($js, 'orbit.rotation.x = Math.PI / 2'), 'System orbit must not be rotated away from the planet path.');
});
$test('Character selection location preview uses shared coplanar orbital geometry', static function () use ($assert): void {
    $js = (string)file_get_contents(CORE_ROOT . '/player/character-roster-preview.js');
    $assert(str_contains($js, 'window.CORE_ORBITS.layout'), 'Location preview must use the shared orbital layout.');
    $assert(str_contains($js, 'BABYLON.MeshBuilder.CreateTube'), 'Location preview must construct explicit orbit paths.');
    $assert(!str_contains($js, 'plane.rotation'), 'Location preview must not invent orbital inclinations.');
    $assert(str_contains($js, 'Math.sin(angle) * orbitRadius'), 'Location planet must use the same circular local path as its orbit.');
    $assert(!str_contains($js, 'Math.sin(angle) * orbit * .42'), 'Location preview must not use an elliptical planet path inside a circular ring.');
});

$test('Character creation persists the selected model tint for later views', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-character-appearance-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        $service = new CharacterService($storage);
        $character = $service->create('', 'Tint Persistence', 'explorer', 'human', [], 'tint-owner', null, ['tint' => '#a14bc7', 'saturation' => 145, 'brightness' => 115]);
        $equal('#a14bc7', $character['appearance']['tint'] ?? null, 'Selected character tint was not persisted.');
        $equal(145, $character['appearance']['saturation'] ?? null, 'Selected appearance saturation was not persisted.');
        $equal(115, $character['appearance']['brightness'] ?? null, 'Selected appearance brightness was not persisted.');
        $universe = (new UniverseService($storage))->createOrLoad('core-cli-appearance-tint-assigned');
        $assigned = $service->create($universe['id'], 'Assigned Tint', 'explorer', 'human', [], 'tint-owner', null, ['tint' => '#25a0d8', 'saturation' => 80, 'brightness' => 90]);
        $equal('#25a0d8', $assigned['appearance']['tint'] ?? null, 'Assigned character tint was not persisted.');
        $equal(80, $assigned['appearance']['saturation'] ?? null, 'Assigned character saturation was not persisted.');
        $equal(90, $assigned['appearance']['brightness'] ?? null, 'Assigned character brightness was not persisted.');
        $invalid = $service->create('', 'Tint Fallback', 'explorer', 'human', [], 'tint-owner', null, ['tint' => 'not-a-color']);
        $equal('#61d8e8', $invalid['appearance']['tint'] ?? null, 'Invalid tint did not fall back to the default.');
        $equal(100, $invalid['appearance']['saturation'] ?? null, 'Invalid saturation did not fall back to the default.');
        $equal(100, $invalid['appearance']['brightness'] ?? null, 'Invalid brightness did not fall back to the default.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});
$test('Active System resolution falls back when current_system_id is empty', static function () use ($assert, $equal): void {
    $equal('system-from-location', \Core\Modules\Characters\CharacterUniverseContext::activeSystemId([
        'current_system_id' => '',
        'location' => ['system_id' => 'system-from-location'],
    ]), 'An empty current_system_id prevented fallback to the nested active location.');
    $equal('system-from-location', \Core\Modules\Characters\CharacterUniverseContext::activeSystemId([
        'current_system_id' => '   ',
        'location' => ['system_id' => 'system-from-location'],
    ]), 'A whitespace current_system_id prevented fallback to the nested active location.');
    $equal('canonical-system', \Core\Modules\Characters\CharacterUniverseContext::activeSystemId([
        'current_system_id' => 'canonical-system',
        'location' => ['system_id' => 'other-system'],
    ]), 'A non-empty canonical current_system_id was not kept authoritative.');
    $worldPage = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $assert(str_contains($worldPage, 'CharacterUniverseContext::activeSystemId($character)'), 'Test-world server validation does not use canonical active-System resolution.');
});
$test('Universe Data is the first visible gameplay sidebar card', static function () use ($assert): void {
    $game = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $universe = strpos($game, 'id="universeDataPanel"');
    $selectedSystem = strpos($game, 'id="selectedPanel"');
    $assert($universe !== false && $selectedSystem !== false && $universe < $selectedSystem, 'Universe Data must appear before System and World detail cards in the sidebar.');
});
$test('Test-world entry is restricted to a generated world in the character current system', static function () use ($assert): void {
    $page = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $game = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $client = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    $worldClient = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $environmentClient = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    foreach (['CharacterLifecycleGuard::assertCanPerformGameplayAction', 'UniverseLifecycleGuard::assertCanPerformGameplayAction', '$systemId !== $currentSystemId', 'WorldGenerator())->generateForSystem', '$worldId'] as $needle) {
        $assert(str_contains($page, $needle), 'World entry validation is missing: ' . $needle);
    }
    $assert(str_contains($game, 'id="enterWorldButton"'), 'System inspector does not expose the test-world entry action.');
    $assert(str_contains($client, "core:world-selected") && str_contains($client, "world.php"), 'Gameplay client does not route the selected world into the test environment.');
    foreach (['keydown', 'keyup', 'camera.getDirection(BABYLON.Axis.Z)', 'speedWalk', 'SceneLoader.ImportMeshAsync', 'CORE_PLANETARY_ENVIRONMENT.load', 'CORE_PLANETARY_ENVIRONMENT.create', 'CORE_PLANETARY_ENVIRONMENT.moveOnSurface'] as $needle) {
        $assert(str_contains($worldClient, $needle), 'Test-world movement/rendering is missing: ' . $needle);
    }
    foreach (['api/world-geography.php', 'create(scene)', 'surfaceAtNormal', 'surfaceField', 'sampleHeight', 'moveOnSurface', 'getCoordinates', 'core-planetary-terrain'] as $needle) {
        $assert(str_contains($environmentClient, $needle), 'Planetary geography-to-terrain integration is missing: ' . $needle);
    }
    $assert(str_contains($worldClient, 'positionCameraAboveSurface') && str_contains($worldClient, 'camera.setPosition'), 'Planetary camera is not positioned relative to the character surface.');
    $assert(str_contains($worldClient, 'rotateVectorBetweenNormals'), 'Planetary camera orientation is not transported as the character moves across the globe.');
    $assert(!str_contains($environmentClient, 'core-planetary-spawn-marker'), 'Unwanted visible spawn marker remains in the planetary environment.');
    $assert(!str_contains($worldClient, 'sampleAtCoordinates(window.CORE_PLANETARY_ENVIRONMENT.getCoordinates'), 'Per-frame movement still performs redundant terrain resampling.');
    foreach (['worldMapOverlay', 'worldMapCanvas', 'worldOverlay', 'worldCoordinates', 'worldMapPlayerMarker'] as $needle) {
        $assert(str_contains($page, $needle) || str_contains($worldClient, $needle), 'Planetary navigation UI is missing: ' . $needle);
    }
    foreach (['showMainMenu', 'showCharacterInfo', 'showInventory', "key === 'm'", "key === 'c'", "key === 'i'", "key === 'escape'"] as $needle) {
        $assert(str_contains($worldClient, $needle), 'Planetary keyboard navigation is missing: ' . $needle);
    }
    $assert(!str_contains($page, 'world-coordinate-readout') && !str_contains($page, 'TEST WORLD · SESSION ONLY') && !str_contains($page, 'world-character-label'), 'Redundant test-world banner or character label remains in the 3D viewport.');
    foreach (['universeName', 'constellationName', "'universe' =>", "'constellation' =>"] as $needle) {
        $assert(str_contains($page, $needle), 'World header hierarchy is missing: ' . $needle);
    }
});
$test('Planetary character orientation uses supported Babylon.js quaternion APIs', static function () use ($assert): void {
    $worldClient = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($worldClient, 'function alignUpToSurface(normal)'), 'Planetary surface alignment helper is missing.');
    $assert(str_contains($worldClient, 'BABYLON.Quaternion.RotationAxis'), 'Surface alignment does not use a supported Babylon.js quaternion factory.');
    $assert(!str_contains($worldClient, 'BABYLON.Quaternion.FromUnitVectors'), 'Unsupported Quaternion.FromUnitVectors call remains in the world client.');
});
$test('Character appearance controls persist and render consistently', static function () use ($assert): void {
    $create = (string)file_get_contents(CORE_ROOT . '/player/character-create.php');
    $creationJs = (string)file_get_contents(CORE_ROOT . '/player/character-creation.js');
    $appearanceJs = (string)file_get_contents(CORE_ROOT . '/player/appearance.js');
    $service = (string)file_get_contents(CORE_ROOT . '/app/Modules/Characters/CharacterService.php');
    $selection = (string)file_get_contents(CORE_ROOT . '/player/selection.php');
    $roster = (string)file_get_contents(CORE_ROOT . '/player/character-roster-preview.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    foreach ([[$create, 'appearance[tint]'], [$create, 'previewSaturation'], [$create, 'previewBrightness'], [$create, 'data-appearance-preset'], [$creationJs, 'characterSaturationValue'], [$creationJs, 'characterBrightnessValue'], [$appearanceJs, 'applyToMaterial'], [$service, '\'appearance\' => $savedAppearance'], [$selection, 'data-saturation='], [$selection, 'data-brightness='], [$roster, 'canvas.dataset.saturation'], [$world, 'characterAppearance'], [$world, 'snapshot.appearanceSaturation'], [$world, 'snapshot.appearanceBrightness']] as [$source, $needle]) {
        $assert(str_contains($source, $needle), 'Character appearance pipeline is missing: ' . $needle);
    }
});

$test('Humanoid GLB animation library selects exact Walk and exposes all imported clips', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    foreach (["findClip('Walk')", "findClip('Run_Anime', 'Jog', 'Sprint', 'Run_Female')", 'window.CORE_ANIMATION_CATALOG', 'window.CORE_PLAY_ANIMATION', 'animationGroups.map(group =>'] as $needle) {
        $assert(str_contains($world, $needle), 'Humanoid animation selection/catalog support is missing: ' . $needle);
    }
    $assert(!str_contains($world, "find(group => /walk/i.test(group.name))"), 'Broad walk matching can select Crouch_Walk instead of Walk.');
});

$test('multiplayer token grant has a direct PHP endpoint that bypasses rewrite configuration', static function () use ($assert): void {
    $endpoint = (string)file_get_contents(CORE_ROOT . '/api/multiplayer-token.php');
    $playerClient = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    $worldClient = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $environmentClient = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $assert(str_contains($endpoint, "REQUEST_URI'] = '/api/multiplayer/token'") && str_contains($endpoint, "/public/index.php"), 'Direct multiplayer-token endpoint does not dispatch to the canonical application route.');
    $assert(str_contains($playerClient, '/api/multiplayer-token.php'), 'Player client does not use the direct multiplayer-token endpoint.');
    $assert(str_contains($worldClient, '/api/multiplayer-token.php'), 'World client does not use the direct multiplayer-token endpoint.');
});

$test('shared-universe API routes are rewritten to the application front controller', static function () use ($assert): void {
    $rules = (string)file_get_contents(CORE_ROOT . '/.htaccess');
    $client = (string)file_get_contents(CORE_ROOT . '/player/shared-universe.js');
    $assert(str_contains($rules, 'universe/(share|visit|leave|modules(?:/(preview|apply))?)') && str_contains($rules, 'multiplayer/token') && str_contains($rules, 'public/index.php'), 'Application-router JSON endpoints, including shared-universe, module-management and multiplayer-token routes, are not mapped to the front controller.');
    $assert(str_contains($client, 'content-type') && str_contains($client, 'non-JSON response'), 'Share-code client does not handle HTML/non-JSON API responses safely.');
});


$test('CORE 0.1.180 renders upright, readable Universe and Constellation labels and keeps Back navigation out of Universe View', static function () use ($assert): void {
    $page = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $script = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    $assert(str_contains($page, 'id="universeViewToolbar"') && str_contains($page, 'id="constellationViewToolbar" class="map-toolbar constellation-view-toolbar hidden"'), 'Universe and Constellation toolbars must have distinct initial visibility.');
    $assert(!str_contains($page, 'id="backToUniverseViewButton"'), 'Universe View navigation must not render a self-referential Back button.');
    foreach (['function renderUniverseMap()', 'constellations()', 'constellation-marker-', 'constellation-label-', 'createMapLabel(', 'texture.vScale = -1', 'selectConstellation(id)', "state.view = 'universe'"] as $needle) {
        $assert(str_contains($script, $needle), 'Universe hierarchy renderer is missing ' . $needle . '.');
    }
    $assert(str_contains($script, "if (state.view === 'universe') renderUniverseMap()"), 'Universe View must render the universe-level constellation overview.');
    $assert(str_contains($script, 'texture.vScale = -1') && str_contains($script, 'createMapLabel('), 'Map labels must be vertically corrected and use the shared readable-label renderer.');
    $assert(str_contains($script, 'constellation-label-system-') && str_contains($script, 'system.worlds?.length'), 'Constellation View must visibly identify each star system and its world count.');
    $assert(str_contains($script, 'View Selected Constellation'), 'Universe View must offer a contextual action to open the selected constellation.');
});

$test('CORE 0.1.180 preserves bright moon and orbital-path development visibility', static function () use ($assert): void {
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    foreach (['mesh.scaling.setAll(3.0)', 'radius: 54', 'moon.orbitMaterial.emissiveColor = BABYLON.Color3.White().scale(4.0)', 'const starNightFactor ='] as $needle) {
        $assert(str_contains($astronomy, $needle), 'Planetary celestial presentation is missing ' . $needle . '.');
    }
    $assert(str_contains($astronomy, 'moon.mesh.position.copyFrom(planetCenter.add(moonDirection.scale(orbitalRadius)))'), 'Moon mesh must be positioned in planet-centered world space.');
    $assert(str_contains($astronomy, 'moon.worldOrbitPoints = pathPoints'), 'Moon orbital paths must be real 3D geometry.');
});

$test('CORE 0.1.180 keeps planetary diagnostics separate away from the bottom-right connection display', static function () use ($assert): void {
    $page = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    $assert(str_contains($page, '<details><summary>Diagnostics</summary>'), 'Planetary diagnostics must be collapsed by default.');
    $assert(str_contains($css, 'left:1rem;bottom:1rem;right:auto'), 'Planetary diagnostics must use the separate bottom-left HUD position.');
});

$test('CORE 0.1.323 disables unreliable System View hover while preserving click selection', static function () use ($assert): void {
    $page = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $script = (string)file_get_contents(CORE_ROOT . '/player/system-view.js');
    $css = (string)file_get_contents(CORE_ROOT . '/player/system-view.css');
    $assert(str_contains($page, 'id="systemViewHoverLabel"'), 'System View is missing its hover label surface.');
    $assert(!str_contains($script, 'PointerEventTypes.POINTERMOVE'), 'System View hover picking must remain disabled until pointer handling is reliable.');
    $assert(str_contains($script, 'PointerEventTypes.POINTERPICK') && str_contains($script, 'selectWorld(world)'), 'System View must retain click-to-select world interaction.');
    $assert(str_contains($script, 'texture.vScale = -1'), 'System View body labels must render upright.');
    $assert(str_contains($css, '.system-view-hover-label'), 'System View hover label styling is missing.');
});

$test('CORE 0.1.203 preserves jump/run controls, lands fly mode at the current dry location, and initializes authoritative spawn', static function () use ($assert): void {
    $terrain = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    foreach (['core-local-terrain-relief', 'localPatchSizeKm = 512', 'localPatchSegments = 512', 'const maximumThirdPersonCameraRadiusKm = 0.024', 'updateLocalPatch', 'getAltitude(position)', 'includeLocalRelief', 'core-low-poly-ocean', 'findDrySpawnNormal', 'spawnSurface.water', 'updateWater'] as $needle) {
        $assert(str_contains($terrain, $needle), 'Local terrain relief/altitude implementation is missing ' . $needle . '.');
    }
    $assert(!str_contains($world, 'updateLocalPatch(groundPosition)'), 'Player movement must not recenter the fixed planetary terrain patch.');
    $assert(str_contains($terrain, 'Build it only once; movement must never alter its planetary coordinates.'), 'The high-resolution terrain patch must remain anchored in planetary coordinates.');
    $assert(str_contains($terrain, 'if (localPatchCenter || localPatchBuild || localPatchBuildScheduled) return;'), 'The local terrain patch must reject rebuild requests after its initial build.');
    $assert(str_contains($world, "event.code === 'F6'"), 'Developer fly mode must have an F6 toggle.');
    $assert(str_contains($world, "pressed.has('pageup')") && str_contains($world, "pressed.has('pagedown')"), 'Developer flight must use Page Up / Page Down for vertical movement.');
    $assert(str_contains($world, 'getSurfacePosition(camera.position)'), 'Exiting fly mode must land at the current camera location.');
    $assert(str_contains($world, "multiplayerRoom.send('set-position'"), 'Authoritative multiplayer position must be initialized from the validated dry-land spawn and updated after flight.');
    $assert(str_contains($world, '!developerFlyMode && multiplayerRoom && authoritativeTransform'), 'Server position interpolation must not pull the camera/avatar back while flying.');
    $assert(str_contains($world, 'flySpeed * delta'), 'Fly speed must not be bound to Shift.');
    $assert(!str_contains($world, "if (pressed.has(' ')) travel") && !str_contains($world, "pressed.has('shift') ? 4"), 'Space and Shift must not control flight elevation or speed.');
    $assert(str_contains($world, 'developerFlyMode'), 'Developer fly mode must have a separate movement state.');
    $assert(str_contains($world, 'Altitude:'), 'The planetary map must display current surface altitude.');
    $assert(str_contains($world, 'altitudeMeters.toLocaleString()'), 'The location HUD must display altitude in meters.');
});

$test('CORE 0.1.217 detects head submersion and switches to the imported swim animation', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $planet = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $assert(str_contains($world, "findClip('Swim_Fwd'") && str_contains($world, "findClip('Swim_Idle'") && str_contains($world, 'avatarHeadBone = bones.find('), 'The avatar must resolve a dedicated swim clip and a head bone from the imported GLB.');
    $assert(str_contains($world, 'getWaterSurfaceRadius(headPosition)') && str_contains($world, 'headRadius < waterRadius - 0.10'), 'Submersion must be based on the head position crossing the local water datum.');
    $assert(str_contains($world, 'if (isUnderwater) setAnimation(moving ? swimmingAnimation : swimmingIdleAnimation)') && str_contains($world, 'waterRadius + 0.16'), 'The swim clip must be held while submerged with hysteresis at the waterline.');
    $assert(str_contains($planet, 'getWaterSurfaceRadius(position)') && str_contains($planet, 'surfaceAtNormal(normal, false).water ? planetRadius : null'), 'The environment must report the ocean datum only at procedurally generated water locations.');
});

$test('CORE 0.1.219 improves first-person alignment, underwater visibility, water reflections, and atmospheric response', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $planet = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($world, 'camera.setPosition(eye.subtract(lookDirection.scale(0.00025)))') && str_contains($world, 'const lookDirection = facingDirection.scale(Math.cos(pitch))'), 'First-person entry must align the camera behind the current character heading.');
    $assert(str_contains($planet, 'waterMaterial.transparencyMode = BABYLON.Material.MATERIAL_ALPHABLEND') && str_contains($planet, 'float waterAlpha=mix(0.66,0.76,smoothstep(0.0,1.0,waterDepth))') && str_contains($planet, 'surfaceAlpha*=mix(1.0,0.30,underwater)'), 'The water surface must blend transparently, with greater transparency when viewed underwater.');
    $assert(str_contains($planet, 'uniform sampler2D skyTexture') && str_contains($planet, 'texture2D(skyTexture,skyUv)'), 'Near water must sample the generated night-sky texture for star reflections.');
    $assert(str_contains($planet, 'moonPosition0') && str_contains($planet, 'setWaterReflectionBodies'), 'Near water must receive actual moon positions for reflected lunar highlights.');
    $assert(str_contains($planet, 'isUnderwater(position)') && str_contains($astronomy, 'underwaterFog'), 'The astronomical environment must detect submersion and apply underwater fog.');
    $assert(str_contains($astronomy, 'const atmosphericFog = this.atmosphere?.fog || 0') && str_contains($astronomy, 'horizonStrength'), 'UWP atmospheric profiles must produce visible fog and scattering response.');
});

$test('Browser QA endpoint delegates to the canonical automated test suite', static function () use ($assert): void {
    $endpoint = (string)file_get_contents(CORE_ROOT . '/api/qa.php');
    $runner = (string)file_get_contents(CORE_ROOT . '/tests/run.php');
    $assert(str_contains($endpoint, "define('CORE_QA_API_MODE', true)") && str_contains($endpoint, "'/tests/run.php'"), 'Browser QA must delegate to tests/run.php.');
    $assert(str_contains($runner, "'results' => \$results") && str_contains($runner, 'CORE_QA_API_MODE'), 'Canonical runner must serialize structured browser results.');
});

$test('World generation maintenance repairs missing assets, snapshots prior state, preserves authored terrain edits, and revisions history', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-world-maintenance-' . bin2hex(random_bytes(5));
    $storage = new JsonStorage($dir);
    $universe = (new UniverseService($storage))->createOrLoad('world-maintenance-fixture');
    $system = $universe['baseline']['systems'][0];
    $world = (new WorldGenerator())->generateForSystem((string)$universe['seed'], $system)[0];
    $service = new Core\Modules\Universe\WorldGenerationMaintenanceService($storage);
    $before = $service->inspect($universe['id'], $system['id'], $world['id']);
    $assert(!$before['records']['world_geography']['exists'] && !$before['records']['world_terrain']['exists'], 'Fixture should begin without generated assets.');
    $repair = $service->run('repair_missing', $universe['id'], $system['id'], $world['id'], 1);
    $assert($repair['revision'] === 2 && $repair['persistent_player_data_modified'] === false, 'Repair should create revision 2 without touching player data.');
    $noOpRepair = $service->run('repair_missing', $universe['id'], $system['id'], $world['id'], 2);
    $assert(($noOpRepair['changed'] ?? true) === false && $noOpRepair['revision'] === 2, 'Repair should not create unnecessary revisions when all generated assets are valid.');
    $terrain = $storage->read('world_terrain', $world['id']);
    $terrain['terrain']['modifications'] = [['id'=>'player-feature-1','type'=>'mountain','latitude'=>1.0,'longitude'=>2.0,'radius_km'=>1.0,'height_km'=>0.5]];
    $storage->write('world_terrain', $world['id'], $terrain);
    $character = ['id'=>'fixture-character','inventory'=>['resources'=>['stone'=>7]],'revision'=>4];
    $storage->write('characters','fixture-character',$character);
    $regen = $service->run('regenerate', $universe['id'], $system['id'], $world['id'], 2);
    $afterTerrain = $storage->read('world_terrain', $world['id']);
    $assert($regen['revision'] === 3, 'Regeneration should increment generation revision.');
    $assert(($afterTerrain['terrain']['modifications'][0]['id'] ?? '') === 'player-feature-1', 'Authored terrain modification was not preserved.');
    $assert($storage->read('characters','fixture-character') === $character, 'Character/player data changed during regeneration.');
    $assert(is_array($storage->read('world_generation_snapshots',$regen['snapshot_id'])), 'Immutable pre-regeneration snapshot is missing.');
    $assert(is_array($storage->read('world_generation_history',$regen['history_id'])), 'Generation history event is missing.');
    $assert($service->inspect($universe['id'], $system['id'], $world['id'])['generation_revision'] === 3, 'Inspection did not report the active generation revision.');
});
$test('Hydrographics-10 terrain generates a deterministic dry starter island for surface spawning', static function () use ($assert, $equal): void {
    $world = ['id'=>'wld_full_ocean_fixture','seed'=>'WLD-FULL-OCEAN-FIXTURE','size'=>8,'uwp'=>'X86A0001','atmosphere'=>6,'hydrographics'=>10,'population'=>0,'starport'=>'X'];
    $geography = (new Core\Modules\Universe\PlanetaryGeographyGenerator())->generate($world);
    $terrain = (new Core\Modules\Universe\PlanetaryTerrainGenerator())->generate($world, $geography);
    $spawnLand = $terrain['generator']['parameters']['spawn_land'] ?? null;
    $assert(is_array($spawnLand) && ($spawnLand['model'] ?? '') === 'generated_starter_island', 'A fully ocean-covered world needs a generated starter island to support a dry surface spawn.');
    $assert((float)$spawnLand['radius_km'] > 0 && (float)$spawnLand['radius_km'] <= 1200, 'Starter island radius must be finite and bounded.');
    $again = (new Core\Modules\Universe\PlanetaryTerrainGenerator())->generate($world, $geography);
    $equal($spawnLand, $again['generator']['parameters']['spawn_land'], 'Starter island placement must be deterministic for a stable world seed.');
    $javascript = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $assert(str_contains($javascript, 'spawnIslandProgress') && str_contains($javascript, 'generatedSpawnLand?.latitude'), 'Surface sampling and initial spawn selection must consume the generated starter island.');
    $assert(Core\Modules\Universe\PlanetaryTerrainGenerator::GENERATOR_VERSION === 2, 'Terrain generator version must reflect the new generated spawn-land parameter.');
});

$test('World generation repair is strictly scoped to the selected world and reports its target', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-world-maintenance-scope-' . bin2hex(random_bytes(5));
    $storage = new JsonStorage($dir);
    $universe = (new UniverseService($storage))->createOrLoad('world-maintenance-scope-fixture');
    $system = null; $worlds = [];
    foreach ($universe['baseline']['systems'] as $candidateSystem) {
        $candidateWorlds = (new WorldGenerator())->generateForSystem((string)$universe['seed'], $candidateSystem);
        if (count($candidateWorlds) >= 2) { $system = $candidateSystem; $worlds = $candidateWorlds; break; }
    }
    $assert(is_array($system) && count($worlds) >= 2, 'Fixture requires a system with at least two worlds.');
    $selected = $worlds[0]; $sibling = $worlds[1];
    $siblingRecord = ['id'=>$sibling['id'],'universe_id'=>$universe['id'],'system_id'=>$system['id'],'terrain'=>['sentinel'=>'must-not-change'],'generation_revision'=>77];
    $storage->write('world_terrain', $sibling['id'], $siblingRecord);
    $service = new Core\Modules\Universe\WorldGenerationMaintenanceService($storage);
    $result = $service->run('repair_missing', $universe['id'], $system['id'], $selected['id'], 1);
    $assert(($result['target_world_id'] ?? '') === $selected['id'], 'Repair result must identify the selected target world.');
    $assert(($result['repair_scope'] ?? '') === 'selected_world_only', 'Repair result must explicitly guarantee selected-world scope.');
    $adminJs = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $assert(str_contains($adminJs, 'ONLY THIS SELECTED WORLD') && str_contains($adminJs, 'const repaired=(data.result.repaired_assets||[])'), 'Workbench must clearly confirm selected-world scope and report repaired assets.');
    $assert($storage->read('world_terrain', $sibling['id']) === $siblingRecord, 'Repair modified a sibling world in the same system.');
});

$test('World generation maintenance rejects stale revisions and cross-universe world IDs', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-world-maintenance-guard-' . bin2hex(random_bytes(5));
    $storage = new JsonStorage($dir); $universe=(new UniverseService($storage))->createOrLoad('world-maintenance-guard');
    $system=$universe['baseline']['systems'][0]; $world=(new WorldGenerator())->generateForSystem((string)$universe['seed'],$system)[0];
    $service=new Core\Modules\Universe\WorldGenerationMaintenanceService($storage);
    $service->run('repair_missing',$universe['id'],$system['id'],$world['id'],1);
    $stale=false; try{$service->run('regenerate',$universe['id'],$system['id'],$world['id'],1);}catch(Throwable $e){$stale=str_contains($e->getMessage(),'revision changed');}
    $assert($stale,'Stale generation revision was accepted.');
    $foreign=false; try{$service->inspect($universe['id'],$system['id'],'not-a-world');}catch(Throwable $e){$foreign=str_contains($e->getMessage(),'does not belong');}
    $assert($foreign,'Unknown or foreign world ID was accepted.');
});

$test('CORE 0.1.303 release version is centralized and matches the current release', static function () use ($assert): void {
    $version = require CORE_ROOT . '/config/version.php';
    $assert(is_string($version) && preg_match('/^0\.1\.\d+$/', $version) === 1, 'CORE release version must be centralized in config/version.php.');
    $worldPage = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($worldPage, '\'seed\' => $seed'), 'World boot data must expose the assigned universe seed for scoped test presentation.');
    $assert(str_contains($astronomy, "universeSeed === 'tttttt'"), 'Lunar visibility override must be restricted to the documented test universe seed.');
    $assert(str_contains($astronomy, 'index === 0 ? 1.5 : 1.85'), 'Test moons must use corrected near-planet orbital radii.');
});

$test('CORE 0.1.207 initializes the local avatar visible without an F6 toggle', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'playerRoot.setEnabled(true);'), 'The local avatar root must be enabled during spawn initialization.');
    $assert(str_contains($world, 'playerVisualRoot.setEnabled(true);'), 'The imported visual root must be enabled during model initialization.');
    $assert(str_contains($world, 'mesh.setEnabled(true);') && str_contains($world, 'mesh.isVisible = true;') && str_contains($world, 'mesh.visibility = 1;'), 'Imported render meshes must have enabled and visible state before the first frame.');
    $assert(str_contains($world, 'F6') && str_contains($world, 'developerFlyMode = !developerFlyMode;'), 'F6 must remain a developer fly-mode toggle, not an avatar visibility initializer.');
});

$test('Character selection provides an account-owned CSRF-protected delete action and hides archived characters', static function () use ($assert): void {
    $selection = (string)file_get_contents(CORE_ROOT . '/player/selection.php');
    foreach (['delete_character', 'hash_equals', 'owner_account_id', "['archived'] = true", 'character-delete-button', 'lifecycle'] as $needle) {
        $assert(str_contains($selection, $needle), 'Character deletion flow is missing: ' . $needle);
    }
});

$test('Test world uses the full viewport with overlay navigation and HUD', static function () use ($assert): void {
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    foreach (['position:fixed;inset:0', 'width:100%;height:100%', 'world-topbar'] as $needle) {
        $assert(str_contains($css, $needle), 'Full-viewport test world styling is missing: ' . $needle);
    }
});

$test('Test world uses a full-viewport canvas without global main constraints', static function () use ($assert): void {
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    foreach (['max-width:none!important', 'margin:0!important', 'padding:0!important', 'width:100vw!important', 'height:100vh!important'] as $needle) {
        $assert(str_contains($css, $needle), 'Full-viewport override is missing: ' . $needle);
    }
});

$test('Test world builds a real procedural idle animation when the GLB has no idle clip', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'createProceduralIdleAnimation'), 'Procedural idle animation builder is missing.');
    $assert(str_contains($world, 'new BABYLON.AnimationGroup'), 'Idle AnimationGroup is missing.');
    $assert(str_contains($world, 'rotationQuaternion'), 'Idle skeleton bone animation is missing.');
    $assert(str_contains($world, 'setAnimation(idleAnimation)'), 'Idle transition when movement stops is missing.');
});

$test('Character roster deletion posts to an active account-protected endpoint', static function () use ($assert): void {
    $selection = (string)file_get_contents(CORE_ROOT . '/player/selection.php');
    $endpoint = (string)file_get_contents(CORE_ROOT . '/api/character-delete.php');
    $assert(str_contains($selection, 'action="../api/character-delete.php"'), 'Roster delete form does not target the deletion endpoint.');
    $assert(str_contains($endpoint, 'REQUEST_METHOD'), 'Deletion endpoint does not restrict requests to POST.');
    $assert(str_contains($endpoint, 'hash_equals'), 'Deletion endpoint does not validate CSRF.');
    $assert(str_contains($endpoint, "'archived'"), 'Deletion endpoint does not archive the character.');
    $assert(!str_contains($endpoint, 'http_response_code(410)'), 'Deletion endpoint is still retired.');
});


$test('Character roster portrait selects the exact Walk animation, never Crouch_Walk', static function () use ($assert): void {
    $preview = (string)file_get_contents(CORE_ROOT . '/player/character-roster-preview.js');
    $assert(str_contains($preview, "String(group.name || '').trim().toLowerCase() === 'walk'"), 'Portrait animation does not select the exact Walk clip.');
    $assert(!str_contains($preview, 'find((group) => /walk/i.test(group.name))'), 'Broad walk matching can select Crouch_Walk.');
});

$test('Character selection and system view share the same coplanar orbital layout', static function () use ($assert): void {
    $helper = (string)file_get_contents(CORE_ROOT . '/player/orbital-mechanics.js');
    $roster = (string)file_get_contents(CORE_ROOT . '/player/character-roster-preview.js');
    $system = (string)file_get_contents(CORE_ROOT . '/player/system-view.js');
    $selection = (string)file_get_contents(CORE_ROOT . '/player/selection.php');
    $game = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $assert(str_contains($helper, 'window.CORE_ORBITS'), 'Shared orbital helper is missing.');
    $assert(str_contains($roster, 'window.CORE_ORBITS.layout'), 'Character selection does not use shared orbital layout.');
    $assert(str_contains($system, 'window.CORE_ORBITS.layout'), 'System view does not use shared orbital layout.');
    $assert(str_contains($selection, '/orbital-mechanics.js'), 'Character selection does not load orbital helper.');
    $assert(str_contains($game, '/orbital-mechanics.js'), 'Gameplay does not load orbital helper.');
    $assert(!str_contains($system, 'plane.rotation'), 'System view still invents inclined orbital planes.');
    $assert(!str_contains($roster, 'plane.rotation'), 'Character selection still invents inclined orbital planes.');
});


$test('Borderless interface contract removes component border declarations across all shared stylesheets', static function () use ($assert): void {
    $root = CORE_ROOT;
    $shared = (string)file_get_contents($root . '/assets/borderless.css');
    $assert(str_contains($shared, 'border: 0 !important'), 'The central borderless contract is missing its universal border reset.');
    $assert(str_contains($shared, '*::before'), 'Pseudo-elements are not covered by the borderless contract.');
    $assert(str_contains($shared, '::-webkit-slider-thumb'), 'Browser-native form-control parts are not covered.');
    foreach (['assets/admin.css', 'assets/admin-player-account.css', 'player/player.css', 'player/world.css', 'player/system-view.css'] as $relative) {
        $css = (string)file_get_contents($root . '/' . $relative);
        $assert(preg_match('/(?<![a-z-])border(?:-(?:top|right|bottom|left|width|style|color|image))?\s*:/i', $css) !== 1, 'A component border declaration remains in ' . $relative . '.');
    }
    $assert(!str_contains((string)file_get_contents($root . '/player/player.css'), 'box-shadow:inset 0 -2px'), 'The current workflow step still draws a border-like inset stripe.');
});

$test('Every CORE HTML surface loads the cache-busted borderless stylesheet last', static function () use ($assert): void {
    foreach (['index.php', 'player/index.php', 'player/account.php', 'player/selection.php', 'player/character-create.php', 'player/universe-create.php', 'player/game.php', 'player/world.php', 'admin/player-account.php'] as $relative) {
        $page = (string)file_get_contents(CORE_ROOT . '/' . $relative);
        $globalPosition = strrpos($page, 'borderless.css?v=');
        $lastStylesheetPosition = strrpos($page, 'rel="stylesheet"');
        $assert($globalPosition !== false, 'The borderless stylesheet is not loaded by ' . $relative . '.');
        $assert($lastStylesheetPosition !== false && $globalPosition > $lastStylesheetPosition, 'The borderless stylesheet is not the final stylesheet in ' . $relative . '.');
    }
});

$test('Standalone account administration uses external CSS and preserves keyboard focus indicators', static function () use ($assert): void {
    $page = (string)file_get_contents(CORE_ROOT . '/admin/player-account.php');
    $css = (string)file_get_contents(CORE_ROOT . '/assets/admin-player-account.css');
    $global = (string)file_get_contents(CORE_ROOT . '/assets/borderless.css');
    $assert(!str_contains($page, '<style>'), 'Standalone account administration still embeds its stylesheet.');
    $assert(str_contains($page, 'admin-player-account.css?v='), 'Standalone account administration does not load its external stylesheet.');
    $assert(str_contains($global, ':focus-visible'), 'The shared borderless stylesheet does not preserve keyboard focus visibility.');
    $assert(str_contains($css, 'button:focus-visible'), 'Standalone account administration has no keyboard focus styling.');
});


$test('Colyseus foundation defines isolated service and identity contracts', static function () use ($assert): void {
    $package = json_decode((string)file_get_contents(CORE_ROOT . '/multiplayer/package.json'), true);
    $identity = (string)file_get_contents(CORE_ROOT . '/multiplayer/src/contracts/MultiplayerIdentity.ts');
    $room = (string)file_get_contents(CORE_ROOT . '/multiplayer/src/contracts/RoomIdentity.ts');
    $movement = (string)file_get_contents(CORE_ROOT . '/multiplayer/src/contracts/MovementProtocol.ts');
    $architecture = (string)file_get_contents(CORE_ROOT . '/multiplayer/ARCHITECTURE.md');
    $assert(is_array($package) && ($package['private'] ?? false) === true, 'Multiplayer package must remain private.');
    $assert(str_starts_with((string)($package['dependencies']['@colyseus/core'] ?? ''), '^0.16.'), 'Colyseus core dependency must target the 0.16-compatible line.');
    $assert(!isset($package['dependencies']['colyseus']) && !isset($package['dependencies']['@colyseus/auth']), 'Umbrella Colyseus/auth dependency must not reintroduce Grant, elliptic, or uuid chains.');
    $assert(($package['overrides']['@colyseus/core']['nanoid'] ?? '') === '^3.3.18', 'Colyseus core must resolve NanoID to the patched 3.3.18 line.');
    $assert(($package['engines']['node'] ?? '') === '>=20', 'Multiplayer service must declare Node.js 20 or newer.');
    $assert(str_contains($identity, 'universeSeed') && str_contains($identity, 'universeId'), 'Identity contract must distinguish universe seed and saved universe ID.');
    $assert(str_contains($room, 'locationId: string | null'), 'Room identity must represent the currently optional location ID.');
    $assert(str_contains($movement, 'forward: -1 | 0 | 1') && !str_contains($movement, 'targetX'), 'Movement contract must express bounded input intent, not client target coordinates.');
    $assert(str_contains($architecture, 'Production joins require') && str_contains($architecture, 'HMAC-SHA256 grant'), 'Architecture must state the authentication implementation boundary.');
});

$test('Colyseus 0.16 server registers protected universe rooms with normalized location-aware matchmaking', static function () use ($assert): void {
    $root = CORE_ROOT . '/multiplayer';
    $package = json_decode((string)file_get_contents($root . '/package.json'), true);
    $server = (string)file_get_contents($root . '/src/server.ts');
    $room = (string)file_get_contents($root . '/src/rooms/UniverseRoom.ts');
    $identity = (string)file_get_contents($root . '/src/contracts/RoomIdentity.ts');
    $config = (string)file_get_contents($root . '/src/config/runtime.ts');
    $assert(is_array($package) && ($package['version'] ?? '') === '0.1.115', 'Multiplayer package version is not 0.1.115.');
    $assert(str_starts_with((string)($package['dependencies']['@colyseus/core'] ?? ''), '^0.16.'), 'Colyseus core must remain on the 0.16-compatible line.');
    $assert(str_contains($server, 'new Server(') && str_contains($server, 'createServer(app)') && str_contains($server, 'server.listen(config.port, config.host)'), 'Colyseus server does not initialize and bind using runtime configuration.');
    $assert(str_contains($server, 'new WebSocketTransport(') && str_contains($server, 'pingInterval: 10000') && str_contains($server, 'pingMaxRetries: 2'), 'WebSocket transport options are not configured on the transport instance.');
    foreach (['universeId', 'systemId', 'locationId'] as $field) {
        $assert(str_contains($server, '"' . $field . '"'), 'Matchmaking does not filter by ' . $field . '.');
    }
    foreach (['onCreate(', 'onAuth(', 'onJoin(', 'onLeave(', 'onDispose(', 'setMetadata('] as $needle) {
        $assert(str_contains($room, $needle), 'Universe room lifecycle is missing ' . $needle . '.');
    }
    $assert(str_contains($room, 'playerPresence') && str_contains($room, 'client.sessionId'), 'Transient server-side player presence is not keyed by Colyseus session ID.');
    $assert(str_contains($room, 'setSimulationInterval') && str_contains($room, 'player-transforms') && str_contains($room, 'receiveMovement'), 'Server-authoritative movement simulation and transform broadcasts are missing.');
    $assert(str_contains($room, 'isDevelopmentJoinAllowed') && str_contains($config, "nodeEnvironment !== 'production'") && str_contains($config, 'isLoopbackHost'), 'Development joins are not restricted to non-production loopback.');
    $assert(str_contains($identity, 'normalizeRoomIdentity') && str_contains($identity, 'JSON.stringify'), 'Room identity normalization or collision-safe key generation is missing.');
    $assert(str_contains((string)file_get_contents(CORE_ROOT . '/app/Application.php'), "'locationId' => \$locationId") && str_contains((string)file_get_contents(CORE_ROOT . '/player/world.php'), 'CORE_MULTIPLAYER_PUBLIC_URL'), 'PHP world-scoped grants or world multiplayer configuration are missing.');
    $assert(str_contains($server, '"/health"') && str_contains($server, '"php-hmac-grant"'), 'Health endpoint does not report the PHP authentication boundary.');
    $assert(str_contains((string)file_get_contents(CORE_ROOT . '/player/game.php'), 'colyseus.js@0.16.22'), 'The pinned Colyseus browser SDK is missing from the gameplay page.');
});

$test('Babylon gameplay can request a PHP grant and join the authenticated Colyseus universe room', static function () use ($assert): void {
    $page = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $client = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    $assert(str_contains($page, 'colyseus.js@0.16.22'), 'Gameplay page does not load the pinned Colyseus 0.16 browser SDK.');
    $assert(str_contains($page, 'CORE_MULTIPLAYER_PUBLIC_URL') && str_contains($page, 'data-multiplayer-url'), 'Gameplay page does not expose the validated public multiplayer URL.');
    $assert(str_contains($page, 'id="multiplayerConnectButton"') && str_contains($page, 'id="multiplayerStatus"'), 'Gameplay page is missing multiplayer session controls.');
    $assert(str_contains($client, '/api/multiplayer-token.php') && str_contains($client, 'client.auth.token = grant.token'), 'Browser client does not request and apply the PHP-issued authorization grant through the direct PHP endpoint.');
    $assert(str_contains($client, "joinOrCreate('universe'") && str_contains($client, 'locationId:') && str_contains($client, 'identity.characterId'), 'Browser client does not join the verified character universe/system room.');
    $assert(str_contains($client, 'refreshMultiplayerSystemRoom') && str_contains($client, 'pagehide'), 'Browser client does not migrate rooms after travel or leave on page exit.');
});

$test('Multiplayer movement bounds permit spherical planetary traversal', static function () use ($assert): void {
    $protocol = (string)file_get_contents(CORE_ROOT . '/multiplayer/src/contracts/MovementProtocol.ts');
    $assert(str_contains($protocol, 'MOVEMENT_WORLD_LIMIT = 100000'), 'Multiplayer movement bounds are too small for spherical planetary traversal.');
});

$test('Planetary test world uses a location-bound grant and sends movement intent to the server', static function () use ($assert): void {
    $page = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $client = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $assert(str_contains($page, 'colyseus.js@0.16.22') && str_contains($page, 'worldMultiplayerStatus'), 'World page does not load the pinned SDK or show shared-world status.');
    $assert(str_contains($client, "joinOrCreate('universe'") && str_contains($client, 'world_id: boot.world.id'), 'World client does not join a world-scoped room with a PHP grant.');
    $assert(str_contains($client, "send('move'") && str_contains($client, 'player-transforms') && str_contains($client, 'server-authoritative'), 'World client does not send bounded input and consume authoritative transforms.');
    $assert(str_contains($application, 'generateForSystem') && str_contains($application, "'locationId' => \$locationId"), 'PHP does not validate generated world membership before issuing a location-bound grant.');
});

$test('CORE 0.1.150 initializes eastward planetary travel and handles physical bracket keys', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'getEastTangent(playerRoot.position)'), 'Equatorial spawn must initialize an eastward tangent heading so forward travel changes longitude.');
    $assert(str_contains($world, "event.code === 'BracketLeft'") && str_contains($world, "event.code === 'BracketRight'"), 'Time controls must support physical bracket key codes.');
    $assert(str_contains($world, 'adjustTimeHours?.(timeBackward ? -1 : 1)'), 'Bracket keys must adjust simulated time in one-hour increments.');
});

$test('CORE 0.1.115 exposes shared-universe visit controls and hierarchical seed identities', static function () use ($assert): void {
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $selection = (string)file_get_contents(CORE_ROOT . '/player/selection.php');
    $sharedClient = (string)file_get_contents(CORE_ROOT . '/player/shared-universe.js');
    $worldGenerator = (string)file_get_contents(CORE_ROOT . '/app/Modules/Universe/WorldGenerator.php');
    $systemGenerator = (string)file_get_contents(CORE_ROOT . '/app/Modules/Universe/UniverseGenerator.php');
    $security = (string)file_get_contents(CORE_ROOT . '/app/Http/PlayerApiSecurity.php');
    foreach (["'/api/universe/share'", "'/api/universe/visit'", "'/api/universe/leave'"] as $route) $assert(str_contains($application, $route), 'Missing shared-universe route ' . $route);
    $assert(str_contains($selection, 'sharedUniverseVisitForm') && str_contains($selection, 'shared-universe-share') && str_contains($selection, 'shared-universe-leave'), 'Character roster does not expose sharing, visiting, and returning controls.');
    $assert(str_contains($sharedClient, "post('universe/visit'") && str_contains($sharedClient, "post('universe/leave'") && str_contains($sharedClient, "post('universe-share.php'"), 'Shared-universe client actions are incomplete.');
    $assert(str_contains($systemGenerator, "\$systemSeed = 'SYS-"), 'Star systems are not assigned independent seeds.');
    $assert(str_contains($worldGenerator, "'seed' => \$worldSeed") && str_contains($worldGenerator, "'system_seed' => \$systemSeed"), 'Worlds do not expose their independent seed and parent system seed.');
    $assert(str_contains($security, 'canAccessUniverse') && str_contains($application, 'CharacterUniverseContext::activeUniverseId'), 'Active shared-universe access is not reflected in authorization and multiplayer grants.');
    $deletion = (string)file_get_contents(CORE_ROOT . '/app/Modules/UniverseDeletionService.php');
    $assert(str_contains($deletion, 'activeVisitorsFor') && str_contains($deletion, 'joined this shared universe'), 'Universe deletion does not protect active visiting characters.');
});

$test('CORE 0.1.114 renders remote humanoids and interpolates authoritative player transforms', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $player = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    $room = (string)file_get_contents(CORE_ROOT . '/multiplayer/src/rooms/UniverseRoom.ts');
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    foreach (['createRemoteAvatar', 'createRemoteNameplate', 'updateRemotePlayers', 'shortestAngle', 'player-left', 'remote.running'] as $needle) {
        $assert(str_contains($world, $needle), 'Remote-player presentation is missing: ' . $needle);
    }
    $assert(str_contains($world, 'SceneLoader.ImportMeshAsync') && str_contains($world, 'CreateCapsule'), 'Remote players need GLB humanoids with a primitive fallback.');
    $assert(str_contains($world, 'appearanceTint') && str_contains($room, 'normalizeAppearanceTint'), 'Remote character appearance tint is not safely carried through the room snapshot.');
    $assert(str_contains($world, 'snapshot.appearanceSaturation') && str_contains($room, 'appearanceSaturation'), 'Remote character saturation is not safely carried through the room snapshot.');
    $assert(str_contains($world, 'snapshot.appearanceBrightness') && str_contains($room, 'appearanceBrightness'), 'Remote character brightness is not safely carried through the room snapshot.');
    $assert(str_contains($application, "'appearanceTint' => \$appearanceTint") && str_contains($application, "'appearanceSaturation' => \$appearanceSaturation") && str_contains($application, "'appearanceBrightness' => \$appearanceBrightness"), 'PHP grant does not derive the complete shared appearance configuration from the owned character record.');
    $game = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    $version = (string)file_get_contents(CORE_ROOT . '/config/version.php');
    $assert(str_contains($game, 'id="multiplayerConnectButton"') && str_contains($game, 'id="multiplayerCopyKeyButton"'), 'Gameplay must expose Connect/Disconnect and Copy Key controls.');
    $assert(str_contains($game, "'canShareUniverse' => " . '$canShareActiveUniverse') && str_contains($game, 'PlayerApiSecurity::ownsUniverse'), 'Copy Key must be limited to the active universe owner.');
    $assert(str_contains($player, "button.textContent = connected ? 'Disconnect'") && str_contains($player, 'universe-share.php'), 'Session disconnect and universe key actions are not wired.');
    $assert(str_contains($player, 'navigator.clipboard.writeText(key)'), 'Copy Key does not write the sharing key to the clipboard.');
    $assert(!str_contains($player, 'room.roomId') && !str_contains($player, 'room.id ||'), 'Internal Colyseus room IDs must not be exposed in player-facing session status.');
});





$test('CORE 0.1.164 preserves browser modifier shortcuts from gameplay keybindings', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'if (event.ctrlKey || event.metaKey || event.altKey) return;'), 'Gameplay shortcuts must ignore Ctrl, Command, and Alt modified key events.');
    $assert(str_contains($world, 'target.isContentEditable') && str_contains($world, "['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)"), 'Gameplay shortcuts must continue to ignore editable controls.');
});

$test('CORE 0.1.142 corrects panel toggles, non-blocking transparent map HUD, and map-centered spawn', static function () use ($assert): void {
    $planet = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $coreScene = (string)file_get_contents(CORE_ROOT . '/player/core-scene.js');
    $view = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    $sky = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($planet, 'new BABYLON.Vector3(1, 0, 0)'), 'Spawn must be at latitude 0 / longitude 0, the map center.');
    $assert(str_contains($world, 'keepCameraAboveTerrain(camera)') && str_contains($world, 'camera.setPosition(normal.scale(minimumRadius))'), 'Camera terrain clearance must be enforced during gameplay.');
    $assert(str_contains($world, 'camera.maxZ = Math.max(250000, 50000)') && str_contains($world, 'camera.fov = Math.max(camera.fov, 1.3)'), 'Camera far clipping must include the astronomical sky.');
    $assert(str_contains($view, '<aside id="worldMapOverlay"') && !str_contains($view, 'id="worldMapOverlay" class="world-map-overlay hidden" aria-modal'), 'Planetary map must be an in-world HUD aside, not a modal dialog.');
    $assert(str_contains($css, '.world-map-overlay{position:fixed;z-index:18;top:88px;right:18px;') && str_contains($css, 'background:transparent') && str_contains($css, 'pointer-events:none'), 'Map must be a transparent, frameless HUD that does not intercept gameplay input.');
    $assert(str_contains($world, "createGameplayWindow('character', 'Character Information'") && str_contains($world, "createGameplayWindow('inventory', 'Inventory'") && str_contains($world, "toggleGameplayWindow('character', showCharacterInfo)"), 'C and I must open independent floating windows and toggle only their own window.');
    $assert(str_contains($world, "if (!mapOverlay.classList.contains('hidden')) {") && str_contains($world, 'Compact Skills, Mining, and Inventory panels leave the world visible') && str_contains($world, "if (!overlay?.classList.contains('hidden') && !overlay.classList.contains('world-overlay-docked')) return;"), 'M must toggle the map without clearing other gameplay windows, and movement must remain enabled while the map is visible.');
    $assert(str_contains($world, 'const x = 360 + (coordinates.longitude * 2)') && str_contains($world, 'const y = 180 - (coordinates.latitude * 2)'), 'The global map projection must place the 0°,0° spawn at the exact map center.');
    $assert(str_contains($sky, 'this.moonMeshes = moons.map') && str_contains($sky, 'core-night-sky-stars'), 'Night sky must include a visible natural-satellite presentation and fog-independent stars.');
});

$test('CORE 0.1.144 uses a Babylon.js-supported matrix constructor for character orientation', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'BABYLON.Matrix.FromValues('), 'Character orientation must construct its basis using the supported Matrix.FromValues API.');
    $assert(str_contains($world, 'right.x, right.y, right.z, 0,') && str_contains($world, 'up.x, up.y, up.z, 0,'), 'Orientation matrix must store local right/up/forward vectors as Babylon matrix columns.');
    $assert(!str_contains($world, 'BABYLON.Matrix.FromXYZAxes'), 'Character orientation must not call the unavailable Matrix.FromXYZAxes API.');
});

$test('CORE 0.1.143 preserves character heading, centers planetary coordinate frames, improves night readability, and cleans map HUD', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $planet = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $sky = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $view = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    $version = (string)file_get_contents(CORE_ROOT . '/config/version.php');
    $assert(str_contains($world, 'function orientCharacterToSurface(normal, heading)') && str_contains($world, 'BABYLON.Matrix.FromValues(') && !str_contains($world, 'BABYLON.Matrix.FromXYZAxes'), 'Character orientation must combine surface alignment with an independent heading direction.');
    $assert(str_contains($world, 'facingDirection = rotateVectorBetweenNormals(facingDirection, previousNormal, surfaceNormal)') && str_contains($world, 'facingDirection = rotateVectorBetweenNormals(facingDirection, surfaceNormal, movedNormal)') && str_contains($world, 'orientCharacterToSurface(movedNormal, facingDirection)'), 'Movement must preserve and transport heading as the character traverses the spherical surface.');
    $assert(!str_contains($world, 'playerRoot.rotationQuaternion = alignUpToSurface(surfaceNormal)'), 'Per-frame surface alignment must not overwrite the character heading.');
    $assert(str_contains($planet, 'spawnNormal.scale(Math.cos(angle))') && str_contains($planet, 'spawnEast.scale(eastKm / distance)') && str_contains($planet, 'BABYLON.Vector3.Dot(spawnNormal, normal)'), 'Multiplayer/local coordinates must use the deterministic spawn-centered spherical map chart.');
    $assert(str_contains($sky, 'this.ambient.intensity = .92') && str_contains($sky, 'new BABYLON.Color3(.20, .22, .27)'), 'Planetary ambient fill must keep terrain readable during night conditions.');
    $assert(!str_contains($view, 'world-map-legend') && !str_contains($view, '>Water</span>') && str_contains($view, 'id="worldMapLocation"'), 'Map terrain legend must be removed while retaining the location readout directly below the map.');
    $assert(str_contains($css, '.world-map-location{display:block;margin:2px 0 0;'), 'Current location must sit immediately beneath the map without a legend gap.');
});



$test('CORE 0.1.145 corrects avatar basis orientation, improves night visibility, and consolidates the map HUD', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $sky = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $view = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    $version = (string)file_get_contents(CORE_ROOT . '/config/version.php');
    $assert(str_contains($world, 'right.x, right.y, right.z, 0,') && str_contains($world, 'up.x, up.y, up.z, 0,') && str_contains($world, 'correctedForward.x, correctedForward.y, correctedForward.z, 0,'), 'Avatar orientation basis must be assembled in Babylon column order.');
    $assert(str_contains($world, 'material.emissiveColor = material.diffuseColor.scale(.18)'), 'Player material must retain modest self-illumination for night visibility.');
    $assert(str_contains($sky, 'this.ambient.intensity = .92') && str_contains($sky, 'new BABYLON.Color3(.20, .22, .27)'), 'Night ambient illumination must be raised enough to preserve terrain readability.');
    $assert(!str_contains($view, 'TEST WORLD · SESSION ONLY') && !str_contains($view, 'world-map-heading'), 'Unnecessary world banner and map title must be removed from the 3D viewport.');
    $assert(str_contains($view, 'id="worldMapCanvas"') && str_contains($view, 'id="worldMapLocation"'), 'Map and current-location readout must remain grouped in one HUD element.');
    $assert(str_contains($css, '.world-map-overlay{position:absolute!important;') && str_contains($css, 'top:14px!important;left:14px!important;') && str_contains($css, 'height:auto!important;min-height:0!important;'), 'Map HUD must be positioned inside the 3D viewport with compact dimensions and no detached location gap.');
});

$test('CORE 0.1.133 integrates procedural Lifepath generation, age limits, profession direction, and locked background persistence', static function () use ($assert, $equal): void {
    $engine = new \Core\Modules\Characters\Lifepath\LifepathEngine();
    $first = $engine->generateLifepath('human', null, 'generate');
    $equal(13, $first['current_age'], 'Human Lifepath must begin at its configured post-maturation year');
    $equal(13, $first['maturation_age'], 'Maturation age metadata');
    $assert(count($first['history']) >= 2, 'Initial year must include upbringing and a yearly event.');
    $maximum = $engine->generateLifepath('human', $first['seed'], 'reload', 1000);
    $equal(85, $maximum['current_age'], 'Lifepath must stop at the species maximum age');
    $assert($maximum['at_maximum_age'] === true, 'Maximum-age state must be exposed to the client.');

    $view = (string)file_get_contents(CORE_ROOT . '/player/character-create.php');
    $client = (string)file_get_contents(CORE_ROOT . '/player/lifepath-creation.js');
    $service = (string)file_get_contents(CORE_ROOT . '/app/Modules/Characters/CharacterService.php');
    $endpoint = (string)file_get_contents(CORE_ROOT . '/api/lifepath.php');
    foreach (['backgroundSnapshot', 'lifepathTimeline', 'lifepathCareerMilestone', 'lifepathLock'] as $needle) {
        $assert(str_contains($view, $needle), 'Background tab is missing Lifepath UI element: ' . $needle);
    }
    foreach (['education', 'military', 'employment', 'independent', 'buildSnapshot', 'at_maximum_age'] as $needle) {
        $assert(str_contains($client, $needle), 'Lifepath client is missing workflow support: ' . $needle);
    }
    $assert(str_contains($endpoint, 'X_CORE_CSRF') && str_contains($endpoint, 'core_user'), 'Lifepath endpoint must require an authenticated, CSRF-protected session.');
    $assert(str_contains($service, "'background' => \$backgroundSnapshot") && str_contains($service, "'age' => \$backgroundSnapshot['age']"), 'Character records must persist the locked history snapshot and current age.');
    $assert(str_contains($service, 'validateBackgroundSnapshot') && str_contains($service, 'Lock the generated character history'), 'Server must reject incomplete or unlocked Lifepath snapshots.');

    $dir = sys_get_temp_dir() . '/core-lifepath-persist-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        $snapshot = [
            'locked' => true, 'species_key' => 'human', 'race' => $first['race'],
            'seed' => $first['seed'], 'age' => $first['current_age'],
            'maturation_age' => $first['maturation_age'], 'graduation_age' => $first['race']['graduation_age'],
            'max_allowable_age' => $first['max_allowable_age'], 'career_path' => null,
            'siblings' => $first['siblings'], 'history' => $first['history'],
        ];
        $savedCharacter = (new CharacterService($storage))->create('', 'Lifepath Persistence', 'explorer', 'human', [], 'lifepath-owner', 'strength', [], $snapshot);
        $saved = $storage->read('characters', $savedCharacter['id']);
        $equal(13, $saved['age'] ?? null, 'Character current age was not persisted.');
        $equal(true, $saved['background']['locked'] ?? false, 'Locked history was not persisted.');
        $equal($first['seed'], $saved['background']['seed'] ?? null, 'Lifepath seed was not retained.');
        $badSnapshot = $snapshot;
        $badSnapshot['locked'] = false;
        try {
            (new CharacterService($storage))->create('', 'Unlocked Lifepath', 'explorer', 'human', [], 'lifepath-owner', 'strength', [], $badSnapshot);
            throw new RuntimeException('An unlocked Lifepath snapshot was accepted.');
        } catch (RuntimeException $e) {
            $assert(str_contains($e->getMessage(), 'Lock the generated character history'), 'Unexpected unlocked-history rejection.');
        }
    } finally {
        if (is_dir($dir)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            @rmdir($dir);
        }
    }
});


$test('QA results, changelogs, and release notes use dedicated documentation folders', static function () use ($assert): void {
    foreach (['qa/QA-RESULTS-0.1.146.txt', 'changelog/CHANGELOG-0.1.146.txt', 'release/RELEASE-NOTES-0.1.146.md'] as $path) {
        $assert(is_file(CORE_ROOT . '/' . $path), 'Missing organized release document: ' . $path);
    }
    foreach (glob(CORE_ROOT . '/QA-RESULTS*.txt') ?: [] as $path) { if (!in_array(basename($path), ['QA-RESULTS-0.1.218.txt', 'QA-RESULTS-0.1.239.txt'], true)) $assert(false, 'QA result remains in project root: ' . basename($path)); }
    foreach (glob(CORE_ROOT . '/CHANGELOG*.txt') ?: [] as $path) $assert(false, 'Changelog remains in project root: ' . basename($path));
    foreach (glob(CORE_ROOT . '/RELEASE-NOTES-*.md') ?: [] as $path) $assert(false, 'Release note remains in project root: ' . basename($path));
});

$test('Planetary geography is deterministic, UWP-informed, and exposes stable hex/location records', static function () use ($assert, $equal): void {
    $world = [
        'id' => 'wld_test_001', 'seed' => 'WLD-TEST-SEED-001', 'uwp' => 'B866A99-C',
        'starport' => 'B', 'size' => 8, 'hydrographics' => 6, 'population' => 10,
    ];
    $generator = new \Core\Modules\Universe\PlanetaryGeographyGenerator();
    $first = $generator->generate($world);
    $second = $generator->generate($world);
    $equal($first, $second, 'Identical world inputs must produce identical geography.');
    $equal(320, $first['map']['hex_count'], 'Default map should contain 20 x 16 hexes.');
    $equal(192, $first['map']['water_hex_count'], 'Hydrographics 6 should produce 60% water coverage.');
    $equal(192, count(array_filter($first['map']['hexes'], static fn(array $hex): bool => $hex['water'])), 'Water hex count does not match hydrographics.');
    $assert(count($first['locations']['population_centers']) > 0, 'Populated world should receive population centers.');
    $equal(1, count($first['locations']['spaceports']), 'A/B/C/D/E starport should produce one geographic spaceport marker.');
    $ids = array_column($first['map']['hexes'], 'id');
    $equal(320, count(array_unique($ids)), 'Hex identifiers must be unique.');
    $different = $world;
    $different['seed'] = 'WLD-OTHER-SEED';
    $assert($first['generation_fingerprint'] !== $generator->generate($different)['generation_fingerprint'], 'Different world seeds should produce different geography.');
    $waterless = $world;
    $waterless['hydrographics'] = 0;
    $waterless['uwp'] = 'B860A99-C';
    $equal(0, $generator->generate($waterless)['map']['water_hex_count'], 'Hydrographics 0 should produce no water hexes.');
    $uninhabited = $world;
    $uninhabited['population'] = 0;
    $equal([], $generator->generate($uninhabited)['locations']['population_centers'], 'Population 0 should not produce population centers.');
    $noPort = $world;
    $noPort['starport'] = 'X';
    $equal([], $generator->generate($noPort)['locations']['spaceports'], 'X starport should not produce a spaceport.');
    try {
        $generator->generate(['id' => 'missing-seed', 'uwp' => 'A000000-0', 'size' => 0, 'hydrographics' => 0, 'population' => 0, 'starport' => 'A']);
        throw new RuntimeException('Missing world seed was accepted.');
    } catch (InvalidArgumentException $e) {
        $assert(str_contains($e->getMessage(), 'seed'), 'Unexpected invalid-world error.');
    }
});

$test('Planetary geography defines a physical spherical world independent of the legacy hex demo grid', static function () use ($assert, $equal): void {
    $world = ['id' => 'wld_sphere', 'seed' => 'SPHERE-SEED', 'uwp' => 'B866A99-C', 'starport' => 'B', 'size' => 8, 'hydrographics' => 6, 'population' => 10, 'type' => 'large_terrestrial'];
    $geography = (new \Core\Modules\Universe\PlanetaryGeographyGenerator())->generate($world);
    $equal(2, $geography['schema_version'], 'Spherical geography schema was not advanced.');
    $equal(6400, $geography['planet']['radius_km'], 'Planet radius must derive from the Traveller size code.');
    $equal(12800, $geography['planet']['diameter_km'], 'Planet diameter must be twice its radius.');
    $equal('spherical_latitude_longitude', $geography['planet']['coordinate_system'], 'Planetary coordinates are not spherical.');
    $equal('seeded_spherical_field', $geography['global_surface']['model'], 'Global surface generation is not seed-driven and spherical.');
    $equal(0.6, $geography['global_surface']['hydrographics_fraction'], 'Global surface does not expose its hydrographics target.');
    $equal(320, $geography['map']['hex_count'], 'Legacy hex data should remain available as a compatibility/demo reference.');
});

$test('Planetary geography API persists the first baseline without overwriting established geography', static function () use ($assert, $equal): void {
    $source = file_get_contents(CORE_ROOT . '/app/Application.php');
    $assert(is_string($source) && str_contains($source, "createIfAbsent('world_geography', \$worldId"), 'Geography API must persist its first baseline using atomic create-if-absent storage.');
    $assert(str_contains($source, "'universe_id' => \$universeId") && str_contains($source, "'system_id' => \$systemId"), 'Persisted geography must retain its owning universe and system identity.');

    $root = sys_get_temp_dir() . '/core-geography-persistence-' . bin2hex(random_bytes(5));
    try {
        $storage = new JsonStorage($root);
        $first = ['id' => 'wld_persist', 'universe_id' => 'uni_owner', 'system_id' => 'sys_owner', 'world_id' => 'wld_persist', 'geography' => ['generation_fingerprint' => 'first']];
        $second = $first;
        $second['geography']['generation_fingerprint'] = 'replacement';
        $equal($first, $storage->createIfAbsent('world_geography', 'wld_persist', $first), 'First generated geography should be stored.');
        $equal($first, $storage->createIfAbsent('world_geography', 'wld_persist', $second), 'A later generation must not overwrite the established baseline.');
    } finally {
        if (is_dir($root)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            @rmdir($root);
        }
    }
});

$test('Planetary terrain definitions are deterministic, editable, and independent from climate', static function () use ($assert, $equal): void {
    $world = ['id' => 'wld_terrain_test', 'seed' => 'TERRAIN-SEED-001', 'uwp' => 'B866A99-C', 'starport' => 'B', 'size' => 8, 'hydrographics' => 6, 'population' => 7];
    $geography = (new \Core\Modules\Universe\PlanetaryGeographyGenerator())->generate($world);
    $generator = new \Core\Modules\Universe\PlanetaryTerrainGenerator();
    $first = $generator->generate($world, $geography);
    $second = $generator->generate($world, $geography);
    $equal($first, $second, 'Terrain definitions must be deterministic for the same world.');
    $equal('spherical_domain_warped_fractal_noise', $first['generator']['model'], 'Terrain must use spherical domain-warped fractal noise.');
    $equal(0.6, $first['generator']['parameters']['hydrographics_fraction'], 'Terrain must retain the world hydrographics target.');
    $equal([], $first['modifications'], 'New worlds should start without authored terrain modifications.');
    $assert(in_array('volcano', $first['feature_schema']['supported_types'], true), 'Terrain feature schema must support volcanoes.');
    $assert(in_array('meteor_crater', $first['feature_schema']['supported_types'], true), 'Terrain feature schema must support meteor craters.');
    $climate = (new \Core\Modules\Universe\PlanetaryClimateGenerator())->generate($world, $geography);
    $assert(!isset($climate['generator']['parameters']['elevation_scale_km']), 'Climate must not own terrain elevation parameters.');
    $assert(isset($climate['parameters']['elevation_lapse_rate_c_per_km']), 'Climate should expose elevation as an environmental input.');
    $changed = $world;
    $changed['seed'] = 'TERRAIN-SEED-002';
    $assert($first['world']['terrain_seed'] !== $generator->generate($changed, $geography)['world']['terrain_seed'], 'Different world seeds must produce different terrain seeds.');
});

$test('Terrain and climate accept legacy geography records without rewriting them', static function () use ($assert, $equal): void {
    $world = ['id' => 'wld_legacy_geo', 'seed' => 'LEGACY-GEO-SEED', 'size' => 9, 'hydrographics' => 3, 'population' => 6, 'starport' => 'C'];
    // Schema v1 records predate the planet.radius_km field.
    $legacyGeography = [
        'schema_version' => 1,
        'world' => ['id' => $world['id'], 'size' => 9],
        'map' => ['columns' => 20, 'rows' => 16],
    ];
    $original = $legacyGeography;
    $terrain = (new \Core\Modules\Universe\PlanetaryTerrainGenerator())->generate($world, $legacyGeography);
    $climate = (new \Core\Modules\Universe\PlanetaryClimateGenerator())->generate($world, $legacyGeography);
    $equal(7200.0, $terrain['world']['radius_km'], 'Legacy size-9 geography should resolve to the established 7,200 km radius.');
    $equal(7200.0, $climate['parameters']['world_radius_km'], 'Climate should use the same resolved legacy radius.');
    $equal($original, $legacyGeography, 'Resolving legacy radius must not mutate or rewrite saved geography.');
});

$test('Persistent terrain and climate assets are created once and preserve developer edits', static function () use ($assert, $equal): void {
    $source = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $assert(str_contains($source, "createIfAbsent('world_terrain', \$worldId"), 'Terrain API must persist its first definition atomically.');
    $assert(str_contains($source, "createIfAbsent('world_climate', \$worldId"), 'Climate API must persist its first definition atomically.');
    $assert(is_file(CORE_ROOT . '/api/world-terrain.php'), 'Explicit terrain API endpoint is missing.');
    $root = sys_get_temp_dir() . '/core-terrain-persistence-' . bin2hex(random_bytes(5));
    try {
        $storage = new JsonStorage($root);
        $first = ['id' => 'wld_terrain_persist', 'universe_id' => 'uni_owner', 'system_id' => 'sys_owner', 'world_id' => 'wld_terrain_persist', 'terrain' => ['modifications' => []]];
        $edited = $first;
        $edited['terrain']['modifications'][] = ['id' => 'volcano_test', 'type' => 'volcano', 'latitude' => 12, 'longitude' => -44, 'radius_km' => 8, 'height_km' => 3];
        $equal($first, $storage->createIfAbsent('world_terrain', 'wld_terrain_persist', $first), 'Initial terrain asset should be stored.');
        $storage->write('world_terrain', 'wld_terrain_persist', $edited);
        $equal($edited, $storage->createIfAbsent('world_terrain', 'wld_terrain_persist', $first), 'Subsequent terrain generation must not overwrite a developer edit.');
    } finally {
        if (is_dir($root)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            @rmdir($root);
        }
    }
});

$test('Planetary terrain renderer consumes persistent fractal definitions and authored features', static function () use ($assert): void {
    $client = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    foreach (["api/world-terrain.php", 'terrainPayload.terrain', 'continental_frequency', 'regional_frequency', 'mountain_frequency', 'detail_frequency', 'domain_warp_strength', 'meteor_crater', 'volcano', 'surfaceAtNormal', 'moveOnSurface'] as $needle) {
        $assert(str_contains($client, $needle), 'Persistent fractal terrain integration is missing: ' . $needle);
    }
    $assert(str_contains($client, 'get terrain()') && str_contains($client, 'get climate()'), 'Loaded terrain and climate definitions should be available for diagnostics and future tools.');
});

$test('Planetary terrain renderer produces visible geometric relief at adequate mesh resolution', static function () use ($assert): void {
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $generator = (string)file_get_contents(CORE_ROOT . '/app/Modules/Universe/PlanetaryTerrainGenerator.php');
    $assert(str_contains($environment, 'const segments = 128;'), 'The distant planetary fallback mesh should remain lightweight because the local patch supplies close detail.');
    $assert(str_contains($environment, 'relief_exaggeration') && str_contains($environment, 'clamp(elevation * reliefExaggeration, -0.35, 12.0)'), 'Generated elevation exaggeration must be bounded to prevent extreme relief.');
    $assert(str_contains($environment, 'const coastalProgress = clamp(normalizedLand / 0.42, 0, 1);') && str_contains($environment, 'const coastalFade = water ? 0 : smooth(coastalProgress);'), 'Ordinary procedural terrain must transition gradually to sea level at coastlines.');
    $assert(str_contains($environment, 'elevation = water ? elevation : elevation * coastalFade;'), 'Coastal fading must affect procedural land elevation without disturbing the continuous ocean-floor profile.');
    $assert(str_contains($environment, 'const oceanDepthFraction = clamp((hydrographicsFraction - field) / Math.max(0.001, hydrographicsFraction), 0, 1);') && str_contains($environment, '? -oceanDepthScale * smooth(oceanDepthFraction)'), 'Seabed elevation must begin at sea level at the shoreline and deepen smoothly offshore.');
    $assert(str_contains($environment, 'if (!water) elevation = clamp(elevation * reliefExaggeration, -0.35, 12.0);'), 'Land relief exaggeration must be bounded and must not amplify underwater depth.');
    $assert(str_contains($environment, 'sampleRenderedGround(analyticPosition)') && str_contains($environment, 'localPatchScene.pickWithRay'), 'Local movement must resolve avatar support against the actual rendered terrain triangles when the detailed patch is available.');
    $assert(str_contains($environment, 'getGroundSurfaceRadius(position)'), 'The environment must expose the same analytic ground support radius used by movement.');
    $assert(str_contains($environment, 'elevation += landform * detailStrength * clamp(localReliefWeight, 0, 1) * coastalFade * coastalDetailDamping;'), 'Kilometer-scale local relief must taper at ordinary coastlines.');

    $assert(str_contains($environment, 'mesh.refreshBoundingInfo(true)'), 'Babylon bounds must be refreshed after terrain vertices are displaced.');
    $assert(str_contains($environment, 'positions.push(normal.x * radius, normal.y * radius, normal.z * radius);'), 'Generated elevation must displace actual clipped local-patch vertex positions.');
    $assert(str_contains($environment, 'const localPatchBatchSize = 4096;') && str_contains($environment, 'requestAnimationFrame(processBatch)'), 'Local terrain sampling must be spread across frames instead of blocking movement.');
    $assert(str_contains($environment, 'Stable, world-space surface breakup') && str_contains($environment, 'textureNoise'), 'Ground surface color variation must be deterministic and world-space stable.');
    $assert(str_contains($environment, 'material.specularPower = 72') && str_contains($environment, 'waterPhase'), 'Ocean rendering must include stronger specular highlights and animated wave displacement.');
    $assert(str_contains($environment, 'valueNoise3D(normal.x * 150 + 41.7') && str_contains($environment, 'valueNoise3D(normal.x * 330 + 7.4') && str_contains($environment, 'valueNoise3D(normal.x * 700 + 18.6') && str_contains($environment, 'valueNoise3D(normal.x * 1250 + 32.8'), 'Local terrain must sample broad through micro-scale landforms at a resolution visible on the player patch.');
    $assert(str_contains($environment, 'const landform = broadDetail * 3.2 + regionalDetail * 2.1 + fineDetail * 0.85 + microDetail * 0.30;'), 'Local terrain must contain signed rises and shallow valleys rather than a positive-only plateau offset.');
    $assert(str_contains($environment, "const detailStrength = terrain === 'mountains' ? 3.0 : (terrain === 'hills' ? 2.1 : 1.15);"), 'Local relief must preserve gentle plains while making hills and ridges visibly stronger.');
    $assert(str_contains($environment, 'function hashTerrainSeed(seed)'), 'Terrain seeds with WLD-/SYS- prefixes must be hashed as full strings rather than parsed as hexadecimal prefixes.');
    $assert(str_contains($environment, 'function waterBoundaryNormal(') && str_contains($environment, 'const waterPolygon = clipTriangle(false, waterClipThreshold);'), 'Ocean mesh must be clipped to the generated water classification.');
    $assert(str_contains($environment, 'const waterPolygon = clipTriangle(false, waterClipThreshold);') && str_contains($environment, 'all original grid vertices and triangles remain connected.'), 'Close-range ground must remain a continuous grid while the water overlay is clipped to its shoreline.');
    $assert(str_contains($environment, 'const radius = planetRadius + (shoreline ? 0.025 : surface.elevation + 0.025);') && str_contains($environment, 'const shoreWashFieldBand = hydrographicsFraction > 0 && hydrographicsFraction < 1'), 'Clipped land and water shoreline vertices must use an explicit shared sea-level datum rather than reclassifying a floating-point boundary sample.');
    $assert(str_contains($environment, 'waterFoamWeights.push(landWash);') && str_contains($environment, 'coreOceanFragmentShader') && str_contains($environment, 'waterGetWaves') && str_contains($environment, 'waterWaveShape') && str_contains($environment, 'shoreFade') && str_contains($environment, 'waterHeightAt') && str_contains($environment, 'material.setFloat(\'time\', waterPhase * 1.65)'), 'Near-shore water must render shader-driven animated foam crests without adding a fluid simulation.');
    $assert(str_contains($environment, "core-local-water-surface") && str_contains($environment, 'localWaterWaveWeights'), 'The close-range ocean must have its own aligned, animated water surface.');
    $assert(str_contains($environment, 'Land topology is intentionally not clipped at the shoreline') && str_contains($environment, 'const sourceIndices = localPatchTriangleIndices;') && str_contains($environment, 'CORE_TERRAIN_SYSTEM.commit(localPatchMesh'), 'Player-centered terrain must preserve one continuous height-displaced grid rather than clipping individual land triangles.');
    $assert(str_contains($environment, 'float shoreFade=mix(0.42,1.0,smoothstep(0.0,0.72,waterDepth));'), 'Ocean wave motion must fade to zero at the coastline.');
    $assert(str_contains($environment, 'terrainSeedNumber = hashTerrainSeed(seed);'), 'The full persistent world seed must drive deterministic terrain noise.');
    $assert(str_contains($environment, 'Build it only once; movement must never alter its planetary coordinates.'), 'Terrain patch must use fixed planetary coordinates.');
    $assert(str_contains($environment, 'if (localPatchCenter || localPatchBuild || localPatchBuildScheduled) return;'), 'Terrain patch must not rebuild after initial construction.');
    $assert(str_contains($generator, "'relief_exaggeration' => 2.5"), 'New persistent terrain definitions must declare their relief exaggeration explicitly.');
});

$test('High-hydrographics spawn land is shared by the terrain mesh and collision sampler', static function () use ($assert): void {
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $assert(str_contains($environment, 'function spawnIslandProgressAtNormal(normal)'), 'Spawn-island distance must be calculated from one deterministic spherical helper.');
    $assert(str_contains($environment, 'function effectiveSurfaceField(normal, rawField)'), 'The renderer and analytic sampler must share one effective land/ocean field.');
    $assert(str_contains($environment, 'hydrographicsFraction >= 0.9 && !terrainParameters.spawn_land'), 'Hydrographics-9 worlds without a saved starter island must receive a deterministic runtime island.');
    $assert(str_contains($environment, 'radius_km: 420'), 'The high-hydrographics starter island must provide a broad playable landmass rather than a tiny coastal spawn.');
    $assert(str_contains($environment, 'build.fields[vertex] = effectiveSurfaceField(direction, surfaceField(direction).field);'), 'Local terrain classification must use the same effective island mask as collision and sampling.');
    $assert(str_contains($environment, 'sourceFields[vertex] = effectiveSurfaceField(normal, surfaceField(normal).field);') && str_contains($environment, 'const isWater = effectiveSurfaceField(normal, surfaceField(normal).field) < threshold;'), 'Planet-scale and local water clipping must also respect the playable island mask.');
    $assert(str_contains($environment, 'const spawnLandFloor = hydrographicsFraction >= 1 ? spawnIslandProgress : (0.04 + 0.58 * spawnIslandProgress);'), 'Hydrographics-9 starter islands must transition gradually from sea-level beaches to rolling interior terrain.');
    $assert(str_contains($environment, 'const outwardIndices = [];') && str_contains($environment, 'faceX * radialX + faceY * radialY + faceZ * radialZ < 0'), 'Local terrain triangle winding must be corrected to face outward before Babylon back-face culling.');
    $assert(str_contains($environment, 'CORE planetary terrain mesh built.'), 'The completed local terrain mesh must report actual land vertex and elevation diagnostics.');
    $terrainCreate = strpos($environment, 'createLocalPatch(scene, spawn);');
    $terrainBuildKickoff = strpos($environment, 'updateLocalPatch(spawn, true);', $terrainCreate === false ? 0 : $terrainCreate);
    $terrainCreateReturn = strpos($environment, 'return { mesh, localPatch: localPatchMesh', $terrainCreate === false ? 0 : $terrainCreate);
    $assert($terrainCreate !== false && $terrainBuildKickoff !== false && $terrainCreateReturn !== false
        && $terrainCreate < $terrainBuildKickoff && $terrainBuildKickoff < $terrainCreateReturn,
        'Initial local terrain generation must be scheduled during scene construction before startup waits for terrain readiness.');
    $assert(str_contains($environment, 'This is not persisted and does not alter world records.'), 'Runtime starter-island derivation must explicitly avoid persistent world-data writes.');
});

$test('Planetary geography generator rejects unsafe map dimensions', static function () use ($assert): void {
    $generator = new \Core\Modules\Universe\PlanetaryGeographyGenerator();
    try {
        $generator->generate(['id' => 'wld', 'seed' => 'seed', 'uwp' => 'A000000-0', 'size' => 0, 'hydrographics' => 0, 'population' => 0, 'starport' => 'A'], 100, 100);
        throw new RuntimeException('Oversized geography dimensions were accepted.');
    } catch (InvalidArgumentException $e) {
        $assert(str_contains($e->getMessage(), 'dimensions'), 'Unexpected dimension validation error.');
    }
});


$test('Planetary test world passes complete generated system data to the astronomical renderer', static function () use ($assert): void {
    $view = file_get_contents(CORE_ROOT . '/player/world.php');
    $renderer = file_get_contents(CORE_ROOT . '/player/world.js');
    $helper = file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(is_string($view) && str_contains($view, "'system' => array_merge(\$system"), 'The world boot payload must retain full system astronomy data.');
    $assert(strpos($view, 'astronomical-environment.js') < strpos($view, 'world.js?v='), 'The astronomical helper must load before the world controller.');
    $assert(str_contains($renderer, 'CORE_ASTRONOMICAL_ENVIRONMENT.create(') && str_contains($renderer, 'camera.getTarget().subtract(camera.position).normalize()'), 'The world scene must initialize the astronomical renderer with the entry camera heading.');
    $assert(str_contains($renderer, 'CORE_ASTRONOMICAL_ENVIRONMENT.update(') && str_contains($renderer, 'camera.getTarget().subtract(camera.position).normalize()'), 'The astronomical simulation must receive the live camera heading during gameplay.');
    $assert(str_contains($helper, 'system?.stars') && str_contains($helper, 'system?.star'), 'The renderer must support both multi-star and legacy primary-star system records.');
    $assert(str_contains($helper, 'system?.central_body') && str_contains($helper, 'is_luminous'), 'Non-stellar central bodies must be represented without automatically treating them as stars.');
});

$test('CORE 0.1.323 disables celestial hover and preserves marker scale and terrain relief checks', static function () use ($assert): void {
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $systemView = (string)file_get_contents(CORE_ROOT . '/player/system-view.js');
    $terrain = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($astronomy, 'Math.tan(fov / 2) * SKY_RADIUS'), 'Distant system-world markers must use the inverse perspective projection rather than the oversized angular approximation.');
    $assert(!str_contains($astronomy, 'PointerEventTypes.POINTERMOVE'), 'Celestial hover picking must remain disabled until pointer handling is reliable.');
    $assert(str_contains($astronomy, 'staleCelestialTooltip?.remove()'), 'Any stale celestial hover tooltip must be removed.');
    $assert(!str_contains($systemView, 'PointerEventTypes.POINTERMOVE'), 'System View must not perform hover picking.');
    $assert(str_contains($terrain, 'const slopeShade = 0.62 + radialDot * 0.38') && str_contains($terrain, 'VertexBuffer.ColorKind, colors, true'), 'Near-field terrain vertex colours must receive deterministic radial-slope contrast.');
    $assert(str_contains($world, 'rotateVectorByQuaternion(BABYLON.Axis.Z, playerRoot.rotationQuaternion)') && str_contains($world, 'subtract(forward.scale(0.0068))'), 'Initial third-person camera must align behind the character heading rather than a fixed world axis.');
});

$test('CORE 0.1.184 passes generated system worlds to the sky renderer and simulates visible planetary positions', static function () use ($assert): void {
    $page = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($page, "'systemWorlds' => " . '$worlds'), 'Gameplay boot must include all generated worlds in the current system.');
    foreach (['systemPlanets', 'SYSTEM_PLANET_SCALE', 'const periodHours = 8760 * Math.pow(slot, 1.5)', 'entry.mesh.isVisible = true;', 'systemPlanetCount'] as $needle) {
        $assert(str_contains($astronomy, $needle), 'System sky simulation is missing ' . $needle . '.');
    }
});

$test('astronomical renderer uses planet-fixed world-space moon orbits with elapsed-time motion', static function () use ($assert): void {
    $script = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($script, 'this.moonMeshes = moons.map'), 'Renderer must create a mesh for every generated moon.');
    $assert(str_contains($script, 'moon.periodHours') && str_contains($script, 'moon.phase'), 'Moon orbital period and rotation phase must come from generated world data.');
    $assert(str_contains($script, 'this.orbitForward = BABYLON.Axis.Z.clone()') && str_contains($script, 'this.orbitRight = BABYLON.Axis.X.clone()'), 'Planet-fixed orbital axes must be initialized once and remain independent of later camera movement.');
    $assert(str_contains($script, 'const planetCenter = BABYLON.Vector3.Zero()') && str_contains($script, 'moon.mesh.position.copyFrom(planetCenter.add(moonDirection.scale(orbitalRadius)))'), 'Moon positions must be anchored around the planet world origin.');
    $assert(str_contains($script, 'moon.orbitRadiusWorld = orbitalRadius') && str_contains($script, 'moon.worldOrbitPoints = pathPoints'), 'Moon diagnostics and orbital tubes must use the same world-space orbital radius and points.');
    $assert(!str_contains($script, 'moonSkyBasis') && !str_contains($script, 'cameraForward.subtract(normal.scale'), 'Moon positions must not be recalculated from the live camera heading.');
    $assert(str_contains($script, 'const orbitalCycles = (this.elapsed / Math.max(1, this.dayLengthSeconds))'), 'Moon orbital position must advance from authoritative simulation elapsed time.');
    $assert(str_contains($script, 'material.disableLighting = true') && str_contains($script, 'debugMaterial.emissiveColor = BABYLON.Color3.White().scale(4.0)'), 'Development moons must remain bright and independent of scene lighting.');
    $assert(str_contains($script, 'material.depthFunction = BABYLON.Engine.ALWAYS') && str_contains($script, 'mesh.renderingGroupId = 3') && str_contains($script, 'moon.mesh.isVisible = this.isLunarVisibilityTest ? true : isAboveHorizon'), 'Development moon meshes must render after geometric horizon filtering.');
    $assert(!str_contains($script, 'core-moon-proof-overlay') && !str_contains($script, 'createElementNS(\'http://www.w3.org/2000/svg\''), 'Moon markers must not be rendered as screen-space overlays.');
    $assert(str_contains($script, 'moon.mesh?.dispose()') && str_contains($script, '(moon.orbitMeshes || [moon.orbitMesh]).forEach(mesh => mesh?.dispose())'), 'Moon meshes and all clipped orbital arcs must be disposed with the scene.');
    $assert(str_contains($script, 'worldAnchored: true') && str_contains($script, 'cameraRelative: false'), 'Diagnostics must explicitly report the world-space anchoring model.');
});

$test('planetary jump phases remain active in multiplayer and camera supports sky inspection', static function () use ($assert): void {
    $renderer = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $coreScene = (string)file_get_contents(CORE_ROOT . '/player/core-scene.js');
    $assert(str_contains($renderer, "jumpAnimationPhase === 'grounded') setAnimation(idleAnimation)") &&
        str_contains($renderer, "'Standing by · server controlled'"),
        'Multiplayer idle playback must be gated by grounded jump state.');
    $assert(str_contains($renderer, "jumpAnimationPhase === 'takeoff' && jumpVelocity <= 0") &&
        str_contains($renderer, "jumpAnimationPhase = 'airborne'"),
        'Takeoff must transition to airborne at the physical jump apex.');
    $assert(str_contains($renderer, 'camera.lowerBetaLimit = .08') &&
        str_contains($renderer, 'camera.upperBetaLimit = Math.PI - .08'),
        'Planetary camera pitch must permit looking toward both sky and ground.');
    $assert(str_contains($renderer, "if (key === 'f')") &&
        str_contains($renderer, "cameraMode === 'firstPerson' ? 'thirdPerson' : 'firstPerson'") &&
        str_contains($renderer, "camera._coreFirstPersonMode = mode === 'firstPerson'") &&
        str_contains($renderer, 'camera.upperRadiusLimit = 0.00025;') && !str_contains($renderer, 'camera.radius <= 2.45'),
        'F and wheel zoom must support a distinct first-person camera mode.');
    $assert(str_contains($renderer, "playerRoot.setEnabled(mode !== 'firstPerson'") &&
        str_contains($renderer, 'surfaceNormal.scale(0.00162)'),
        'First-person mode must move the camera to eye height and hide the player model.');
    $assert(str_contains($astronomy, 'this.orbitForward = BABYLON.Axis.Z.clone()') &&
        str_contains($astronomy, 'mesh.alwaysSelectAsActiveMesh = true') &&
        str_contains($astronomy, 'material.disableLighting = true'),
        'Planetary moons must use fixed 3D orbital coordinates and remain visibly rendered at night.');
});

$test('Universe 1337 System 01 supplies deterministic test moons to its previously moonless worlds only', static function () use ($assert, $equal): void {
    $generator = new WorldGenerator();
    $system = [
        'id' => 'sys_7c6a9d2f7d9b50a9',
        'seed' => 'SYS-830B59FB1D8A57BDC294C8D9',
        'constellation_id' => 'con_a6a6cc5189b909c6',
        'constellation_seed' => 'CON-5A47BB6697D4EFE54342A3B6',
        'name' => 'System 01',
    ];
    $worlds = $generator->generateForSystem('1337', $system);
    $again = $generator->generateForSystem('1337', $system);
    $equal($worlds, $again, '1337 test moons must be deterministic.');
    $assert(count($worlds) === 6, 'The 1337 test system should retain its six generated worlds.');
    foreach ($worlds as $world) {
        $assert(count($world['moons'] ?? []) >= 1, $world['name'] . ' should have at least one testable moon.');
    }
    $other = $generator->generateForSystem('not-1337', $system);
    $moonlessOther = array_filter($other, static fn(array $world): bool => ($world['type'] ?? '') === 'asteroid' || ($world['type'] ?? '') === 'desert');
    $assert(count(array_filter($moonlessOther, static fn(array $world): bool => count($world['moons'] ?? []) === 0)) > 0, 'The fixture override must not affect other universe seeds.');
});

$test('Legacy binary systems receive a deterministic presentation companion without rewriting universe records', static function () use ($assert): void {
    $helper = file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $universeGenerator = file_get_contents(CORE_ROOT . '/app/Modules/Universe/UniverseGenerator.php');
    $assert(is_string($helper) && str_contains($helper, 'derived_for_legacy_binary'), 'Legacy binary records must resolve a stable companion for sky rendering.');
    $assert(is_string($universeGenerator) && str_contains($universeGenerator, "'is_binary' => \$classification === 'binary'"), 'The existing binary classification source must remain intact.');
    $assert(!str_contains($helper, 'storage/data/'), 'The renderer must not read or mutate persistent player data.');
});




$test('CORE 0.1.146 uses A/D to turn the character and positions the map at the upper-right', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    $version = (string)file_get_contents(CORE_ROOT . '/config/version.php');
    $assert(str_contains($world, "const turnAmount = actionAnimationBusy ? 0 : ((pressed.has('d') || pressed.has('arrowright') ? 1 : 0)") && str_contains($world, "pressed.has('a') || pressed.has('arrowleft') ? 1 : 0"), 'A/D and left/right arrows must produce a signed turn input.');
    $assert(str_contains($world, 'BABYLON.Matrix.RotationAxis(radial, turnAmount * 2.4 * delta)') && str_contains($world, 'TransformNormal(facingDirection, turnRotation)'), 'Turning must rotate the persistent character heading around the local planetary surface normal.');
    $assert(str_contains($world, 'const direction = facingDirection.clone().scaleInPlace(forwardAmount)') && str_contains($world, 'rotateVectorBetweenNormals(facingDirection, surfaceNormal, movedNormal)'), 'W/S movement must follow the character heading while preserving heading over spherical movement.');
    $assert(str_contains($world, 'A / D or Left / Right') && str_contains($world, 'Turn left / right'), 'The in-game keybinding help must describe turning controls accurately.');
    $assert(str_contains($css, '.world-map-overlay{top:78px!important;right:20px!important;left:auto!important;') && str_contains($css, 'top:68px!important;right:12px!important;'), 'Map HUD must be positioned in the upper-right below the header on desktop and mobile.');
});


$test('CORE 0.1.317 ocean vertex shader declares its tangent basis once', static function () use ($assert): void {
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $start = strpos($environment, 'BABYLON.Effect.ShadersStore.coreOceanVertexShader');
    $end = strpos($environment, 'BABYLON.Effect.ShadersStore.coreOceanFragmentShader', $start === false ? 0 : $start);
    $assert($start !== false && $end !== false, 'Ocean vertex and fragment shader definitions must both exist.');
    $vertexShader = substr($environment, $start, $end - $start);
    $assert(substr_count($vertexShader, 'vec3 tangentB=normalize(cross(radial,tangentA));') === 1, 'Ocean vertex shader must declare tangentB exactly once to avoid GLSL redefinition errors.');
    $assert(str_contains($vertexShader, 'vec3 rbP=normalize(radial+tangentB*epsilon);') && str_contains($vertexShader, 'vec3 rbM=normalize(radial-tangentB*epsilon);'), 'Ocean normal estimation must continue using the tangentB basis.');
});

$test('CORE 0.1.151 persists the authoritative simulation clock across requests and adjustments', static function () use ($assert): void {
    $directory = sys_get_temp_dir() . '/core-clock-' . bin2hex(random_bytes(6));
    $first = \Core\Simulation\SimulationClock::update($directory, 'universe-test', 'world-test');
    usleep(30000);
    $second = \Core\Simulation\SimulationClock::update($directory, 'universe-test', 'world-test');
    $assert($second['elapsedSeconds'] > $first['elapsedSeconds'], 'Server clock did not advance between requests.');
    $adjusted = \Core\Simulation\SimulationClock::update($directory, 'universe-test', 'world-test', 3600);
    $assert($adjusted['elapsedSeconds'] >= $second['elapsedSeconds'] + 3599, 'Server-side time adjustment was not persisted.');
    $reloaded = \Core\Simulation\SimulationClock::update($directory, 'universe-test', 'world-test');
    $assert($reloaded['elapsedSeconds'] >= $adjusted['elapsedSeconds'], 'Clock regressed after a new request.');
    $otherWorld = \Core\Simulation\SimulationClock::update($directory, 'universe-test', 'another-world');
    $assert($otherWorld['elapsedSeconds'] < $reloaded['elapsedSeconds'], 'Clock state leaked between worlds.');
    foreach (glob($directory . '/simulation_clocks/*') ?: [] as $file) @unlink($file);
    @rmdir($directory . '/simulation_clocks');
    @rmdir($directory);
});

$test('CORE 0.1.151 bootstraps and synchronizes the world clock through the authenticated API', static function () use ($assert): void {
    $page = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $script = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $security = (string)file_get_contents(CORE_ROOT . '/app/Http/PlayerApiSecurity.php');
    $assert(str_contains($page, "'clock' => \$initialClock") && str_contains($page, "'csrfToken' =>"), 'World page must bootstrap server clock state and CSRF token.');
    $assert(str_contains($script, 'setInterval(() => this.syncClock(), 15000)') && str_contains($script, 'adjustTimeHours(hours)'), 'Client must periodically synchronize and submit time adjustments.');
    $assert(str_contains($script, 'pendingClockAdjustmentHours += adjustment') && str_contains($script, 'if (!synchronized) this.pendingClockAdjustmentHours += adjustmentHours'), 'Time adjustments must be queued during in-flight sync and retained after a failed request.');
    $assert(str_contains($application, "'/api/world/clock'") && str_contains($security, "'/api/world/clock'"), 'Clock API must be registered and protected by universe access and CSRF policy.');
});

$test('CORE 0.1.151 uses an explicit positive-longitude tangent for initial planetary travel', static function () use ($assert): void {
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($environment, 'new BABYLON.Vector3(-normal.z, 0, normal.x)'), 'East tangent must follow the spherical longitude derivative.');
    $assert(str_contains($environment, 'getEastTangent, getNorthTangent, getLocalMovementComponents, getCoordinates'), 'Planetary tangent basis must be exposed to the player controller.');
    $assert(str_contains($world, 'getEastTangent(playerRoot.position)'), 'Spawn heading must use the explicit east tangent.');
    $assert(str_contains($world, 'facingDirection.clone().scaleInPlace(forwardAmount)'), 'Movement input must not mutate the persistent heading vector.');
    $assert(str_contains($environment, 'Math.atan2(normal.z, normal.x)'), 'Displayed longitude must be derived from the same spherical position.');
});



$test('CORE 0.1.152 maps world-space movement onto server east/north axes', static function () use ($assert): void {
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $protocol = (string)file_get_contents(CORE_ROOT . '/multiplayer/src/contracts/MovementProtocol.ts');
    $assert(str_contains($environment, 'const probe = moveOnSurface(position, direction, 1)') && str_contains($environment, 'const next = toLocalCoordinates(probe)'), 'Movement must use the derivative of the same spawn-centered coordinate chart used by server transforms.');
    $assert(str_contains($world, 'getLocalMovementComponents(groundPosition, moveDirection)'), 'Multiplayer input must use planetary tangent components rather than world X/Z.');
    $assert(str_contains($world, 'Math.round(localMovement.east)') && str_contains($world, 'Math.round(localMovement.north)'), 'Signed east/north components must map to server strafe/X and forward/Z without losing direction.');
    $assert(str_contains($protocol, 'let x = strafe;') && str_contains($protocol, 'let z = forward;'), 'Server map axes must remain X=east and Z=north.');
});


$test('CORE 0.1.270 uses a spawn-centered spherical coordinate chart for multiplayer movement', static function () use ($assert): void {
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $assert(str_contains($environment, 'let spawnEast = new BABYLON.Vector3(0, 0, 1)') && str_contains($environment, 'let spawnNorth = new BABYLON.Vector3(0, 1, 0)'), 'The local movement chart must retain a deterministic east/north basis at its origin.');
    $assert(str_contains($environment, 'spawnEast = getEastTangent(spawnNormal)') && str_contains($environment, 'spawnNorth = getNorthTangent(spawnNormal)'), 'The chart basis must be centered on the selected dry spawn, not the planet global +X axis.');
    $assert(str_contains($environment, 'BABYLON.Vector3.Dot(spawnNormal, normal)') && str_contains($environment, 'BABYLON.Vector3.Dot(tangent, spawnEast)') && str_contains($environment, 'BABYLON.Vector3.Dot(tangent, spawnNorth)'), 'Local coordinate conversion must use the same spawn-centered spherical exponential map in both directions.');
    $assert(str_contains($environment, 'const probe = moveOnSurface(position, direction, 1)') && str_contains($environment, 'const next = toLocalCoordinates(probe)'), 'Movement components must be derived from the local chart differential at the current position.');
});

$test('CORE 0.1.156 connects GLB jump animation phases', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, "if (key === ' ' &&") && str_contains($world, 'beginJumpAnimation()'), 'Spacebar must initiate the jump animation state.');
    $assert(str_contains($world, "findClip('Jump_Start')") && str_contains($world, "findClip('Jump_air', 'Jump_2')") && str_contains($world, "findClip('Jump_Land')"), 'The GLB takeoff, airborne, and landing clips must be connected.');
    $assert(str_contains($world, 'beginLandingAnimation()') && str_contains($world, 'jumpVelocity -= gravityAcceleration * delta'), 'Landing animation and spherical gravity must remain connected.');
});

$test('CORE 0.1.156 retains player-facing world environmental details', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'showEnvironmentalBriefing') && str_contains($world, "key === 'v'"), 'World environment briefing must be accessible in gameplay.');
    $assert(str_contains($world, 'Atmosphere') && str_contains($world, 'Axial tilt') && str_contains($world, 'Hydrographics'), 'Briefing must expose available environmental properties.');
});

$test('CORE 0.1.157 renders a deterministic screen-space night sky', static function () use ($assert): void {
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($astronomy, 'new BABYLON.DynamicTexture') && str_contains($astronomy, 'core-night-sky-stars'), 'Stars must use a dedicated screen-space background layer.');
    $assert(str_contains($astronomy, 'for (let i = 0; i < 1800; i++)') && str_contains($astronomy, 'starTexture.update(false)'), 'The deterministic star texture must be populated and uploaded.');
    $assert(str_contains($astronomy, 'this.starLayer.alpha = clamp(starTwilight'), 'The background layer must fade in according to nighttime illumination.');
    $assert(str_contains($astronomy, 'this.starLayer?.dispose()') && str_contains($astronomy, 'this.starTexture?.dispose()'), 'Star layer and texture must be disposed cleanly.');
});

$test('CORE 0.1.158 restores reliable GLB animation-group playback', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(!str_contains($world, 'group.enableBlending = true') && !str_contains($world, 'group.blendingSpeed = 0.08'), 'The unverified per-group blending regression must remain disabled.');
    $assert(str_contains($world, 'activeAnimation.stop();') && str_contains($world, 'activeAnimation.start(true, 1'), 'Locomotion must use the established AnimationGroup stop/start path.');
    $assert(str_contains($world, 'group.start(false, 1, group.from, group.to, false)') && str_contains($world, "findClip('Jump_Start')") && str_contains($world, "findClip('Jump_air', 'Jump_2')") && str_contains($world, "findClip('Jump_Land')"), 'Takeoff, airborne, and landing clips must retain their established one-shot playback sequence.');
    $assert(str_contains($world, 'beginJumpAnimation()') && str_contains($world, 'beginLandingAnimation()'), 'Jump animation sequencing must remain connected to the jump physics state machine.');
});


$test('CORE 0.1.156 increases deterministic planetary terrain relief and color separation', static function () use ($assert): void {
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $assert(str_contains($environment, 'elevation_scale_km') && str_contains($environment, 'mountain_frequency'), 'Land elevation must use persistent relief and mountain parameters.');
    $assert(str_contains($environment, 'ocean_depth_scale_km'), 'Ocean depth must have visible deterministic variation.');
    $assert(str_contains($environment, 'initializeTerrain()') && str_contains($environment, 'terrainSeedNumber'), 'Terrain variation must remain deterministic from the persisted terrain seed.');
});



$test('CORE 0.1.167 planetary moon arcs use stable planet-space coordinates rather than camera-following sky coordinates', static function () use ($assert): void {
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($astronomy, 'this.orbitForward = BABYLON.Axis.Z.clone()'), 'A planet-fixed orbital reference direction must be established from the planet coordinate axes.');
    $assert(str_contains($astronomy, 'const planetCenter = BABYLON.Vector3.Zero()'), 'The parent planet center must be the orbital anchor.');
    $assert(str_contains($astronomy, 'const equatorialU = referenceU.scale(Math.cos(node))') && str_contains($astronomy, 'const equatorialV = BABYLON.Vector3.Cross(planetPole, equatorialU)') && str_contains($astronomy, 'equatorialV.scale(Math.cos(inclination))'), 'Orbital planes must be derived from the tilted planetary equator, ascending node, and inclination.');
    $assert(!str_contains($astronomy, 'cameraForward') && !str_contains($astronomy, 'moonSkyBasis'), 'Live camera direction must not determine moon world positions.');
    $assert(str_contains($astronomy, 'aboveLocalHorizon'), 'Diagnostics must continue reporting geometric horizon clearance.');
    $assert(str_contains($astronomy, 'screenProjection'), 'Diagnostics must continue reporting the camera projection of actual moon meshes.');
});

$test('CORE 0.1.168 makes moons self-lit and checks actual scene render participation', static function () use ($assert): void {
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($astronomy, 'material.disableLighting = true'), 'Moon material must not depend on local terrain lighting.');
    $assert(str_contains($astronomy, 'mesh.renderingGroupId = 3'), 'Moon meshes must render in the final 3D rendering group.');
    $assert(str_contains($astronomy, 'sceneContainsMoons'), 'Diagnostics must confirm moon meshes belong to the active scene.');
    $assert(str_contains($astronomy, 'activeThisFrame'), 'Diagnostics must report whether Babylon selected each moon for the frame.');
    $assert(str_contains($astronomy, 'materialReady'), 'Diagnostics must report material readiness.');
    $assert(str_contains($astronomy, 'horizonDot'), 'Diagnostics must calculate geometric horizon clearance against the planetary sphere.');
    $assert(str_contains($astronomy, 'aboveLocalHorizon'), 'Diagnostics must report whether each world-space moon is above the local horizon.');
});

$test('CORE 0.1.169 prevents terrain depth from suppressing geometrically clear moon meshes', static function () use ($assert): void {
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($astronomy, 'material.depthFunction = BABYLON.Engine.ALWAYS') && str_contains($astronomy, 'moon.mesh.isVisible = this.isLunarVisibilityTest ? true : isAboveHorizon'), 'Moon discs must use geometric horizon filtering rather than fragile terrain depth testing.');
    $assert(str_contains($astronomy, 'material.disableDepthWrite = true'), 'Moon rendering must not overwrite the scene depth buffer.');
    $assert(str_contains($astronomy, 'mesh.renderingGroupId = 3'), 'Moon meshes must render after terrain and ordinary world geometry.');
    $assert(str_contains($astronomy, 'material.alpha = 1') && str_contains($astronomy, 'BABYLON.Material.MATERIAL_OPAQUE'), 'Moon materials must remain fully opaque.');
    $assert(str_contains($astronomy, 'materialDepthFunction') && str_contains($astronomy, 'geometryPresent'), 'Diagnostics must expose material depth state and actual mesh geometry.');
    $assert(str_contains($astronomy, 'activeCameraIsSceneCamera'), 'Diagnostics must verify the camera used for projection is the active scene camera.');
});



$test('CORE 0.1.191 keeps celestial diagnostics opt-in and exposes independent developer controls', static function () use ($assert): void {
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($astronomy, 'MOON_DEBUG_VISUALS_DEFAULT = false'), 'Celestial diagnostics must be disabled by default for normal presentation.');
    $assert(str_contains($astronomy, 'setDeveloperOption(option, enabled)'), 'Developer options must be independently controllable.');
    $assert(str_contains($astronomy, 'physicalRadiusKm') && str_contains($astronomy, 'angularDiameter'), 'System-world apparent size must derive from physical radius and observer distance.');
    $assert(str_contains($astronomy, 'core-moon-debug-material-') && str_contains($astronomy, 'debugMaterial.emissiveColor'), 'Each moon must have a distinct bright emissive diagnostic appearance.');
    $assert(str_contains($astronomy, 'core-moon-orbit-') && str_contains($astronomy, 'BABYLON.MeshBuilder.CreateTube'), 'Each moon must have a visible orbital-path mesh.');
    $assert(str_contains($astronomy, 'setMoonDebugVisuals(enabled)'), 'Moon markers and orbital paths must have a single switch for a future settings control.');
    $assert(str_contains($astronomy, 'moonDebugVisuals: this.moonDebugVisuals') && str_contains($astronomy, 'orbitPathVisible'), 'Runtime diagnostics must report debug marker and orbit-path state.');
});



$test('CORE 0.1.182 renders white moon diagnostics as real planet-anchored 3D objects', static function () use ($assert): void {
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($astronomy, 'BABYLON.Color3.White().scale(4.0)'), 'Moon debug meshes must retain strong white emissive output.');
    $assert(str_contains($astronomy, 'BABYLON.Color3.White().scale(4.0)'), 'Orbital tubes must retain bright white emissive output.');
    $assert(!str_contains($astronomy, 'core-moon-proof-overlay') && !str_contains($astronomy, 'moonProofSvg'), 'The camera-fixed SVG proof overlay must be removed.');
    $assert(str_contains($astronomy, 'moon.mesh.position.copyFrom(planetCenter.add(moonDirection.scale(orbitalRadius)))'), 'Moon positions must be generated in planet-centered 3D world space.');
    $assert(str_contains($astronomy, 'BABYLON.MeshBuilder.CreateTube') && str_contains($astronomy, 'moon.worldOrbitPoints'), 'Visible orbital paths must be actual 3D tube meshes.');
    $assert(str_contains($astronomy, 'worldAnchored: true') && str_contains($astronomy, 'cameraRelative: false'), 'Diagnostics must distinguish world-anchored moons from camera-relative representations.');
});

$test('CORE 0.1.177 permanently removes the Constellation View grid', static function () use ($assert): void {
    $player = (string)file_get_contents(CORE_ROOT . '/player/player.js');
    $assert(!str_contains($player, "CreateGround('map-grid'"), 'Constellation View must not create a grid ground mesh.');
    $assert(!str_contains($player, "m.name==='map-grid'"), 'Constellation View cleanup must not depend on a grid mesh existing.');
});

$test('CORE 0.1.177 renders moons around their parent planets in System View', static function () use ($assert): void {
    $system = (string)file_get_contents(CORE_ROOT . '/player/system-view.js');
    $assert(str_contains($system, 'const moons = Array.isArray(world.moons) ? world.moons : []'), 'System View must consume each generated world moon list.');
    $assert(str_contains($system, 'moon-orbit-') && str_contains($system, 'satelliteOrbitRadius') && str_contains($system, 'satelliteOrbit.parent = planet'), 'System View must draw a moon orbit attached to its parent planet.');
    $assert(str_contains($system, 'view.moonEntries.forEach'), 'System View must advance moons around their parent planets.');
    $assert(str_contains($system, 'entry.parent.position.x') && str_contains($system, 'entry.parent.position.z'), 'Moon positions must follow their parent planet as it moves.');
});

$test('CORE 0.1.177 initializes the planetary moon orbit tube with the same topology used during updates', static function () use ($assert): void {
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($astronomy, 'MOON_ORBIT_PATH_SEGMENTS = 64'), 'Moon orbit path resolution must be defined once.');
    $assert(str_contains($astronomy, 'length: MOON_ORBIT_PATH_SEGMENTS * 4 + 1'), 'Initial moon tube path must contain 65 points.');
    $assert(str_contains($astronomy, 'step <= pathSegments'), 'Updated moon tube path must preserve the same point count.');
});


$test('CORE 0.1.178 captures browser and Babylon runtime diagnostics', static function () use ($assert): void {
    $client = (string)file_get_contents(CORE_ROOT . '/player/diagnostics.js');
    $game = (string)file_get_contents(CORE_ROOT . '/player/game.php');
    foreach (['unhandledrejection', 'webglcontextlost', 'console_error', 'snapshotScene', 'activeMeshNames', 'camera', 'webgl', 'download()', 'submit()'] as $needle) {
        $assert(str_contains($client, $needle), 'Browser diagnostics are missing ' . $needle . '.');
    }
    $assert(str_contains($client, 'screenProjection') && str_contains($client, 'inCameraFrustum') && str_contains($client, 'emissiveColor'), 'Scene diagnostics must expose mesh bounds, camera projection, and material brightness for sky-obstruction analysis.');
    $assert(str_contains($game, '/diagnostics.js?v=') && str_contains($game, 'diagnosticsDownload') && str_contains($game, 'diagnosticsSubmit'), 'Gameplay must load diagnostics and expose download/submit actions.');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $assert(str_contains($world, '/diagnostics.js?v=') && str_contains($world, 'id="diagnosticsDownload"') && str_contains($world, 'id="diagnosticsSubmit"'), 'Planetary test world must load diagnostics and expose report actions.');
});

$test('CORE 0.1.178 registers all primary Babylon scenes with diagnostics', static function () use ($assert): void {
    foreach (['player/player.js' => 'universe-constellation', 'player/system-view.js' => 'system-view', 'player/world.js' => 'planetary-world'] as $file => $label) {
        $source = (string)file_get_contents(CORE_ROOT . '/' . $file);
        $assert(str_contains($source, "captureScene") && str_contains($source, $label), $file . ' is not registered with browser diagnostics.');
    }
});

$test('CORE 0.1.178 stores authenticated bounded diagnostic reports', static function () use ($assert): void {
    $endpoint = (string)file_get_contents(CORE_ROOT . '/api/diagnostics-report.php');
    $logger = (string)file_get_contents(CORE_ROOT . '/app/Core/Logger.php');
    foreach (['currentUserId', 'hash_equals', '262144', 'core_csrf', 'storage/diagnostics', 'report_id'] as $needle) {
        $assert(str_contains($endpoint, $needle), 'Diagnostic endpoint is missing security/storage requirement: ' . $needle . '.');
    }
    $assert(str_contains($endpoint, 'array_slice($existing, 0') && str_contains($logger, '$maxBytes = 5 * 1024 * 1024'), 'Diagnostic reports and server logs must have bounded retention.');
    $assert(str_contains($logger, 'request_id') && str_contains($logger, 'core_version') && str_contains($logger, 'session_fingerprint'), 'Server log entries must include request correlation and CORE version context.');
});


$test('celestial sky markers use visible luminous colors', static function () use ($assert): void {
    $sky = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($sky, "BABYLON.Color3.White().scale(4.0)"), 'Moon orbit guides must use a luminous pale color.');
    $assert(str_contains($sky, "type.includes('ocean')") && str_contains($sky, "type.includes('desert')")
        && str_contains($sky, "type.includes('volcan')") && str_contains($sky, "type.includes('exotic')"),
        'System worlds must retain distinct type-based colors.');
    $assert(str_contains($sky, 'color.scale(4.5)'), 'System worlds must use stronger emissive color.');
    $assert(str_contains($sky, 'BABYLON.Material.MATERIAL_OPAQUE'), 'Celestial markers must render as opaque materials.');
});

$test('CORE 0.1.187 renders celestial guides in white and respects the planetary horizon', static function () use ($assert): void {
    $script = file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($script, 'moon.orbitMaterial.diffuseColor = BABYLON.Color3.White()'), 'Lunar orbit guides must be neutral white.');
    $assert(str_contains($script, 'moon.orbitMaterial.emissiveColor = BABYLON.Color3.White().scale(4.0)'), 'Lunar orbit guides must have strong white emissive output.');
    $assert(str_contains($script, 'moon.orbitMaterial.depthFunction = BABYLON.Engine.ALWAYS') && str_contains($script, 'instance: moon.orbitMesh'), 'Orbit guides must be geometrically clipped to the above-horizon portions before rendering.');
    $assert(str_contains($script, 'scene.setRenderingAutoClearDepthStencil(3, false)'), 'Celestial rendering must preserve the terrain depth buffer.');
    $assert(str_contains($script, 'mesh.billboardMode = BABYLON.Mesh.BILLBOARDMODE_ALL'), 'Distant system worlds must remain legible as sky discs.');
    $assert(str_contains($script, 'const angularDiameter = 2 * Math.atan(entry.physicalRadiusScene / distance)'), 'System-world markers must use angular size from physical radius and observer distance.');
    $assert(str_contains($script, 'const desiredPixels = clamp(pixelDiameter, 2.5, 220)'), 'System-world visibility floor must be restrained and must not normalize all world sizes.');
    $assert(str_contains($script, 'entry.mesh.isVisible = true;'), 'System worlds must use the geometric horizon visibility test.');
    $assert(str_contains($script, '5.61 + index * .09'), 'The test moons must begin in the fixed forward-facing planet-space orbital arc.');
});

$test('CORE 0.1.189 restores persistent full 3D lunar orbit tubes and bright white rendering', static function () use ($assert): void {
    $script = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($script, 'moon.orbitMaterial.emissiveColor = BABYLON.Color3.White().scale(4.0)'), 'Orbit paths must be bright neutral white.');
    $assert(str_contains($script, 'instance: moon.orbitMesh'), 'Orbit geometry must update the persistent tube instead of disposing and recreating clipped fragments.');
    $assert(!str_contains($script, 'const visibleArcs = []'), 'The unstable per-frame horizon-fragment clipping implementation must be removed.');
    $assert(str_contains($script, 'moon.visibleOrbitArcCount = this.moonDebugVisuals ? 1 : 0'), 'Diagnostics must report the persistent full orbit path.');
});

$test('CORE 0.1.189 keeps colored system worlds and test moons available to sky inspection', static function () use ($assert): void {
    $script = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($script, 'color.scale(4.5)'), 'System-world type colors must have stronger emissive output.');
    $assert(str_contains($script, 'entry.mesh.isVisible = true;') && str_contains($script, 'entry.mesh.visibility = 1;'), 'System-world markers must not be silently removed by the simplified horizon test.');
    $assert(str_contains($script, 'this.isLunarVisibilityTest ? true : isAboveHorizon'), 'Both test moons must remain available for the documented visibility test.');
    $assert(str_contains($script, 'camera.clone().add(direction.scale(SKY_RADIUS))'), 'Celestial marker placement must not mutate the active camera position.');
    $assert(str_contains($script, 'center.clone().add(direction.scale(SKY_RADIUS))'), 'Stellar marker placement must not mutate the observer position.');
});

$test('Planetary moon orbit tubes are not rebuilt every render frame', static function () use ($assert): void {
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $assert(str_contains($astronomy, 'orbitGeometryInitialized: false'), 'Moon orbit geometry initialization state is missing.');
    $assert(str_contains($astronomy, 'if (moon.orbitMesh && !moon.orbitGeometryInitialized)'), 'Orbit tube geometry must be created only once after orbital parameters are available.');
    $assert(str_contains($astronomy, 'moon.orbitGeometryInitialized = true;'), 'Orbit tube initialization must be marked complete.');
});

$test('CORE 0.1.190 keeps celestial materials independent of planetary scene fog', static function () use ($assert): void {
    $script = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    foreach ([
        'body.material.fogEnabled = false',
        'this.centralMaterial.fogEnabled = false',
        'material.fogEnabled = false',
        'debugMaterial.fogEnabled = false',
        'moon.orbitMaterial.fogEnabled = false'
    ] as $needle) {
        $assert(str_contains($script, $needle), "Celestial rendering must explicitly disable scene fog: {$needle}.");
    }
    $assert(str_contains($script, 'materialFogEnabled:'), 'Runtime diagnostics must report whether fog is enabled on a moon material.');
});

$test('CORE 0.1.206 resolves hexadecimal UWP atmosphere digits and reports true surface clearance', static function () use ($assert): void {
    $script = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    foreach (['function atmosphereProfile(world)', 'world?.atmosphere', 'scattering:', 'starFade:', 'this.atmosphere = atmosphereProfile(world)', 'scene.fogDensity = this.atmosphere.fog', 'const starNightFactor =', 'body.material.fogEnabled = false'] as $needle) {
        $assert(str_contains($script, $needle), "UWP-driven atmosphere rendering is missing requirement: {$needle}.");
    }
    $assert(str_contains($script, 'A-F remain conservative') && str_contains($script, 'explicit composition data'), 'Unspecified exotic atmosphere composition must not be invented from UWP alone.');
    $assert(str_contains($script, 'world?.uwp?.[2]') && str_contains($script, 'parseInt(text, 16)'), 'Atmosphere code must resolve the hexadecimal UWP digit, including code 4 in C9436CC4.');
    $planet = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $assert(str_contains($planet, 'return radialDistance - terrainRadius'), 'Altitude must report actual radial clearance above terrain, not terrain elevation above datum.');
    $assert(str_contains($planet, 'BABYLON.VertexData.ComputeNormals(positions, waterMesh.getIndices(), normals)'), 'Animated ocean normals must be recomputed to follow displaced waves.');
    $assert(str_contains($planet, 'const wave = (broad * 0.052 + cross * 0.026 + long * 0.014) * waterWaveWeights[index / 3]'), 'Ocean displacement must include visible multi-scale wave motion.');
});

$test('CORE 0.1.222 restores scroll-driven first-person camera transitions', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    foreach ([
        "canvas.addEventListener('wheel', onCameraWheel, { capture: true, passive: false })",
        "event.stopImmediatePropagation()",
        "setCameraMode('firstPerson')",
        "setCameraMode('close')",
        "canvas.removeEventListener('wheel', onCameraWheel, true)",
        "camera._coreFirstPersonMode = mode === 'firstPerson';"
    ] as $needle) {
        $assert(str_contains($world, $needle), 'Scroll-based first-person camera is missing ' . $needle . '.');
    }
    $assert(str_contains($world, "cameraMode === 'firstPerson'") && str_contains($world, 'camera.setPosition(eye.subtract(lookDirection.scale(0.00025)))'), 'First-person mode must retain its explicit eye-camera update path.');
    $assert(str_contains($world, 'const verticalLook = Math.max(-0.985, Math.min(0.985, BABYLON.Vector3.Dot(cameraLook, surfaceNormal)));') && str_contains($world, 'const pitch = Math.asin(verticalLook);'), 'First-person camera pitch must preserve vertical mouse-look while avatar heading remains tangent to the surface.');
});

$test('CORE 0.1.222 differentiates the primary star and fades background stars by solar altitude', static function () use ($assert): void {
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    foreach ([
        'isPrimary: index === 0',
        'core-primary-star-corona',
        'body.material.emissiveColor = body.color.scale(4.2)',
        'maximumSolarAltitude',
        'daylightFromHorizon',
        'this.starLayer.alpha = clamp(starTwilight, 0, 1)',
        'this.starLayer.isEnabled = alpha > 0.008'
    ] as $needle) {
        $assert(str_contains($astronomy, $needle), 'Primary-star/daylight rendering is missing ' . $needle . '.');
    }
});

$test('CORE 0.1.222 preserves animated swell and wave-dependent reflections without broken avatar ripples', static function () use ($assert): void {
    $planet = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    foreach ([
        'float waterHeightAt(vec3 radial,float waveTime,float shoreFade)',
        'float waterTotalHeight(vec3 radial,float baseRadius,float shoreFade)',
        '(layered-0.5)*2.35+swell*1.05',
        'vec3 localNormal=normalize(cross(paP-paM,pbP-pbM))',
        "material.setFloat('time', waterPhase * 1.65)",
    ] as $needle) {
        $assert(str_contains($planet, $needle), 'Wave/reflection interaction is missing ' . $needle . '.');
    }
    $assert(!str_contains($planet, 'avatarRipple') && !str_contains($planet, 'setWaterInteraction'), 'Avatar-triggered shader ripple effects must be removed.');
    $assert(!str_contains($world, 'updateAvatarWaterRipples') && !str_contains($world, 'core-avatar-water-ripple'), 'Broken visible swimming ripple rings must be removed from gameplay.');
});

$test('CORE 0.1.223 renders wave-driven shoreline run-up on the detailed beach and opens planetary visibility distance', static function () use ($assert): void {
    $planet = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($planet, 'const waterClipThreshold = Math.min(1, hydrographicsFraction + shoreWashFieldBand);'), 'The surf band must extend from the existing coastline field rather than defining an independent shoreline.');
    $assert(str_contains($planet, 'const surface = surfaceAtNormal(normal, true, edgeFade);'), 'The wash overlay must match detailed land elevation instead of hiding below the beach mesh.');
    $assert(str_contains($planet, 'float surge=smoothstep(0.44,0.68,vWaveHeight);') && str_contains($planet, 'float beachFoam=landWash*smoothstep(0.50,0.69,vWaveHeight)'), 'Wave crests must advance the visible wash and foam over land; receding phases must expose wet sand.');
    $assert(str_contains($astronomy, 'const visibleAtmosphericFog = atmosphericFog * 0.14;') && str_contains($astronomy, 'Math.max(visibleAtmosphericFog, underwaterFog)'), 'Above-water fog must be reduced for kilometre-scale terrain visibility without changing underwater attenuation.');
    $assert(str_contains($world, 'const lookDirection = facingDirection.scale(Math.cos(pitch))') && str_contains($world, 'surfaceNormal.scale(Math.sin(pitch))'), 'First-person pitch must move the camera vertically relative to local planetary up.');
});

$test('CORE 0.1.224 loads the data-driven skill catalogue and provides non-mutating default skill sheets', static function () use ($assert, $equal): void {
    $definitions = Core\Modules\Skills\SkillsCatalog::document();
    $equal(1, $definitions['schema_version'], 'Unexpected skills catalogue schema.');
    $equal(100, $definitions['experience_per_level'], 'Unexpected initial XP threshold.');
    foreach (['surveying', 'geology', 'mining'] as $skillId) $assert(isset($definitions['entries'][$skillId]), 'Missing initial skill definition: ' . $skillId);

    $dir = sys_get_temp_dir() . '/core-skills-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir . '/data');
        $universe = (new UniverseService($storage))->createOrLoad('1337');
        $character = (new CharacterService($storage))->create($universe['id'], 'Skill Tester');
        $service = new Core\Modules\Characters\CharacterSkillService($storage);
        $sheet = $service->getSheet($character['id']);
        $sheetIds = array_column($sheet['entries'], 'id');
        foreach (['surveying', 'geology', 'mining'] as $requiredSkillId) {
            $assert(in_array($requiredSkillId, $sheetIds, true), 'The default skill sheet is missing ' . $requiredSkillId . '.');
        }
        // The skill catalogue is intentionally extensible: additive migrations and
        // administrator-created skills must not make this baseline test brittle.
        $mining = array_values(array_filter($sheet['entries'], static fn(array $entry): bool => $entry['id'] === 'mining'))[0] ?? null;
        $assert(is_array($mining), 'Mining skill is missing from the default sheet.');
        $equal(0, $mining['level'], 'New characters must begin at skill level zero.');
        $assert(!array_key_exists('skills', $storage->read('characters', $character['id'])), 'Reading the default skill sheet must not migrate or mutate an existing character record.');

        $updated = $storage->transact('characters', $character['id'], static function (array $record) use ($service): array {
            $service->awardExperienceInRecord($record, 'mining', 100, 'qa_test');
            return $record;
        });
        $equal(1, $updated['skills']['entries']['mining']['level'], '100 XP should advance the initial mining skill to level one.');
        $equal(0, $updated['skills']['entries']['mining']['experience'], 'Level-up should consume the exact required XP.');
        $updated = $storage->transact('characters', $character['id'], static function (array $record) use ($service): array {
            $service->awardExperienceInRecord($record, 'mining', 200, 'qa_test');
            return $record;
        });
        $equal(2, $updated['skills']['entries']['mining']['level'], 'The next level must use the progressively higher XP threshold.');
        $equal(300, $updated['skills']['entries']['mining']['total_experience'], 'Total XP must accumulate across levels.');
        try {
            $storage->transact('characters', $character['id'], static function (array $record) use ($service): array {
                $service->awardExperienceInRecord($record, 'not_a_skill', 10, 'qa_test');
                return $record;
            });
            throw new RuntimeException('Unknown skill XP was accepted.');
        } catch (RuntimeException $e) {
            $assert(str_contains($e->getMessage(), 'Unknown skill'), 'Unknown skill rejection returned the wrong error.');
        }
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('CORE 0.1.285 keeps resources broadly available across solid worlds and applies deterministic rarity/UWP weighting', static function () use ($assert, $equal): void {
    $base = ['id'=>'wld_resource_test','seed'=>'resource-world-seed','type'=>'temperate','uwp'=>'B867A99-C','size'=>8,'atmosphere'=>6,'hydrographics'=>6];
    $first = Core\Modules\Mining\MiningCatalog::generateDeposits($base, 'cycle_9001');
    $repeat = Core\Modules\Mining\MiningCatalog::generateDeposits($base, 'cycle_9001');
    $equal($first, $repeat, 'World resource deposits must remain deterministic.');
    $suitabilityByType = [];
    foreach (['asteroid','airless','desert','exotic','large_terrestrial','ocean','temperate'] as $type) {
        $world = $base; $world['id'] = 'wld_' . $type; $world['type'] = $type;
        $deposits = Core\Modules\Mining\MiningCatalog::generateDeposits($world, 'cycle_9001');
        $assert(count($deposits) >= 6, 'Most configured resources should remain represented on solid world type ' . $type . '.');
        foreach ($deposits as $deposit) $assert(isset($deposit['resource_rarity'], $deposit['effective_spawn_chance'], $deposit['world_suitability']), 'Generated deposit must expose rarity/suitability diagnostics.');
        $suitabilityByType[$type] = $deposits[0]['world_suitability'];
    }
    $assert(count(array_unique($suitabilityByType)) > 1, 'Planet type must influence resource suitability rather than using identical world weights.');
    $wet = $base; $wet['id'] = 'wld_wet'; $wet['hydrographics'] = 10;
    $dry = $base; $dry['id'] = 'wld_dry'; $dry['hydrographics'] = 0;
    $wetDeposit = Core\Modules\Mining\MiningCatalog::generateDeposits($wet, 'cycle_9001')[0];
    $dryDeposit = Core\Modules\Mining\MiningCatalog::generateDeposits($dry, 'cycle_9001')[0];
    $assert($wetDeposit['world_suitability'] > $dryDeposit['world_suitability'], 'UWP hydrographics should influence suitability.');
    $gas = $base; $gas['type'] = 'gas_giant';
    try { Core\Modules\Mining\MiningCatalog::generateDeposits($gas, 'cycle_9001'); throw new RuntimeException('Gas giant unexpectedly allowed surface deposits.'); }
    catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'gas giant'), 'Unexpected gas-giant rejection.'); }
});

$test('CORE 0.1.224 surveys deterministic world deposits and atomically persists mining rewards, skill XP, and depletion', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-mining-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir . '/data');
        $universe = (new UniverseService($storage))->createOrLoad('1337');
        $system = $universe['baseline']['systems'][0];
        $worlds = (new WorldGenerator())->generateForSystem('1337', $system);
        $world = null;
        foreach ($worlds as $candidate) if (($candidate['type'] ?? '') !== 'gas_giant') { $world = $candidate; break; }
        $assert(is_array($world), 'QA seed did not produce a mineable starting-system world.');
        $character = (new CharacterService($storage))->create($universe['id'], 'Mining Tester');
        $skills = new Core\Modules\Characters\CharacterSkillService($storage);
        $mining = new Core\Modules\Mining\MiningService($storage, $skills);

        $before = $mining->status($universe['id'], $character['id'], $world['id']);
        $assert($before['surveyed'] === false, 'A new character must not have a pre-surveyed world.');
        $assert($before['mineable'] === true, 'A configured solid-surface world should be mineable.');
        $equal(0, $before['character_revision'], 'Initial character revision should be zero.');
        $generatedA = Core\Modules\Mining\MiningCatalog::generateDeposits($world);
        $generatedB = Core\Modules\Mining\MiningCatalog::generateDeposits($world);
        $equal($generatedA, $generatedB, 'Deposit generation must be deterministic for a stable world seed.');

        $survey = $mining->survey($universe['id'], $character['id'], $world['id'], 'iron_ore', 0, 0.0, 0.0);
        $equal('new_resource_cycle_surveyed', $survey['survey_status'], 'First survey should identify a new resource-cycle field.');
        $assert(count($survey['deposits']) >= 2 && count($survey['deposits']) === count(Core\Modules\Mining\MiningCatalog::resourcesForWorld($world)), 'Survey must persist one deterministic spawn record for every Content Item resource eligible on this world.');
        $equal(1, $survey['character_revision'], 'Survey must increment character revision once.');
        $equal(5, $survey['character']['skills']['entries']['surveying']['total_experience'], 'Hand surveying should award reduced Surveying XP.');
        $equal(2, $survey['character']['skills']['entries']['geology']['total_experience'], 'Hand surveying should award reduced Geology XP.');

        $repeatSurvey = $mining->survey($universe['id'], $character['id'], $world['id'], 'iron_ore', 1, 0.0, 0.0);
        $equal('already_surveyed', $repeatSurvey['survey_status'], 'Repeat survey should be idempotent.');
        $equal(1, $repeatSurvey['character_revision'], 'Repeat survey must not advance revision or award duplicate XP.');
        $equal(5, $repeatSurvey['character']['skills']['entries']['surveying']['total_experience'], 'Repeat survey duplicated surveying XP.');

        $deposit = null;
        foreach ($survey['deposits'] as $candidateDeposit) if (($candidateDeposit['resource_type'] ?? '') === 'iron_ore') { $deposit = $candidateDeposit; break; }
        $assert(is_array($deposit), 'Explicitly selected iron ore deposit is missing.');
        $targetCell = $survey['survey_map']['cells'][0];
        foreach ($survey['survey_map']['cells'] as $candidateCell) {
            if ((int)$candidateCell['concentration_percent'] > (int)$targetCell['concentration_percent']) $targetCell = $candidateCell;
        }
        $heatPercent = (int)$targetCell['concentration_percent'];
        $expectedYield = 1;
        $assert($heatPercent > 0, 'The QA survey field must contain at least one extractable square.');
        $extraction = $mining->extract($universe['id'], $character['id'], $world['id'], $deposit['id'], 10, 1, 'iron_ore', (int)$targetCell['row'], (int)$targetCell['column']);
        $equal('extracted', $extraction['extraction_status'], 'Extraction did not complete.');
        $equal($heatPercent, $extraction['reward']['heat_percent'], 'Extraction must use the concentration of the selected persisted survey square.');
        $equal($expectedYield, $extraction['reward']['quantity'], 'Level-zero extraction yield must scale by the selected square heat.');
        $equal(2, $extraction['character_revision'], 'Extraction must increment character revision once.');
        $savedAfterExtraction = $storage->read('characters', $character['id']);
        $equal(3, $savedAfterExtraction['mining']['schema_version'], 'Extraction must preserve the current mining-state schema version.');
        $equal($expectedYield, $extraction['character']['inventory']['resources'][$deposit['resource']], 'Heat-adjusted extracted resources were not persisted to inventory.');
        $equal(1, count($extraction['character']['inventory']['ledger']), 'Extraction must create one inventory ledger entry.');
        $equal(12, $extraction['character']['skills']['entries']['mining']['total_experience'], 'Mining XP was not persisted with the extraction.');
        $equal($deposit['initial_units'] - $expectedYield, $extraction['deposit']['remaining_units'], 'Deposit depletion does not match heat-adjusted extraction yield.');

        $after = $mining->status($universe['id'], $character['id'], $world['id']);
        $savedDeposit = null;
        foreach ($after['deposits'] as $entry) if ($entry['id'] === $deposit['id']) $savedDeposit = $entry;
        $assert(is_array($savedDeposit), 'Extracted deposit disappeared from persisted survey state.');
        $equal($extraction['deposit']['remaining_units'], $savedDeposit['remaining_units'], 'Deposit depletion did not survive reload.');
        try {
            $mining->extract($universe['id'], $character['id'], $world['id'], $deposit['id'], 10, 1, 'iron_ore', null, null);
            throw new RuntimeException('Stale extraction revision was accepted.');
        } catch (RuntimeException $e) {
            $assert(str_contains($e->getMessage(), 'revision conflict'), 'Stale extraction returned the wrong rejection.');
        }
        $unchanged = $storage->read('characters', $character['id']);
        $equal(2, $unchanged['revision'], 'Rejected stale extraction changed the character revision.');
        $equal(1, count($unchanged['inventory']['ledger']), 'Rejected stale extraction duplicated the inventory reward.');

        $secondCharacter = (new CharacterService($storage))->create($universe['id'], 'Second Mining Tester');
        $secondSurvey = $mining->survey($universe['id'], $secondCharacter['id'], $world['id'], 'iron_ore', 0, 0.0, 0.0);
        $publicGenerated = array_map(static function (array $entry): array { unset($entry['quality_level'], $entry['characteristics'], $entry['quality_discovered'], $entry['spawn_fingerprint']); return $entry; }, $generatedA);
        $equal($publicGenerated, $secondSurvey['deposits'], 'Different characters must see the same public deterministic spawn definitions.');
        $secondIron = null; foreach ($secondSurvey['deposits'] as $entry) if (($entry['resource_type'] ?? '') === 'iron_ore') { $secondIron = $entry; break; }
        $equal($deposit['initial_units'], $secondIron['initial_units'], 'Mining depletion must remain character-scoped in this prototype.');

        $gasGiant = null;
        foreach ($worlds as $candidate) if (($candidate['type'] ?? '') === 'gas_giant') { $gasGiant = $candidate; break; }
        if (!is_array($gasGiant)) { $gasGiant = $world; $gasGiant['type'] = 'gas_giant'; }
        try {
            Core\Modules\Mining\MiningCatalog::generateDeposits($gasGiant);
            throw new RuntimeException('Gas giant was accepted for conventional surface mining.');
        } catch (RuntimeException $e) {
            $assert(str_contains($e->getMessage(), 'gas giant'), 'Gas giant mining rejection returned the wrong error.');
        }
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('CORE 0.1.226 returns zero yield and makes no gameplay mutation from a 0-percent survey square', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-mining-cold-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir . '/data');
        $universe = (new UniverseService($storage))->createOrLoad('1337');
        $worlds = (new WorldGenerator())->generateForSystem('1337', $universe['baseline']['systems'][0]);
        $world = null;
        foreach ($worlds as $candidate) if (($candidate['type'] ?? '') !== 'gas_giant') { $world = $candidate; break; }
        $assert(is_array($world), 'Cold-square QA could not find a solid world.');
        $character = (new CharacterService($storage))->create($universe['id'], 'Cold Zone Tester');
        $skills = new Core\Modules\Characters\CharacterSkillService($storage);
        $mining = new Core\Modules\Mining\MiningService($storage, $skills);
        $survey = $mining->survey($universe['id'], $character['id'], $world['id'], 'iron_ore', 0, 0.0, 0.0);
        $deposit = null;
        foreach ($survey['deposits'] as $candidateDeposit) if (($candidateDeposit['resource_type'] ?? '') === 'iron_ore') { $deposit = $candidateDeposit; break; }
        $assert(is_array($deposit), 'Cold-square test could not find the explicitly selected resource spawn.');
        $coldCell = $survey['survey_map']['cells'][0];
        $storage->transact('characters', $character['id'], static function (array $record) use ($world, $coldCell): array {
            $cells = &$record['mining']['worlds'][$world['id']]['surveys']['iron_ore']['map']['cells'];
            foreach ($cells as &$cell) if ((int)$cell['row'] === (int)$coldCell['row'] && (int)$cell['column'] === (int)$coldCell['column']) { $cell['concentration_percent'] = 0; $cell['zone'] = 'cold'; }
            unset($cell);
            return $record;
        });
        $before = $storage->read('characters', $character['id']);
        $result = $mining->extract($universe['id'], $character['id'], $world['id'], $deposit['id'], 10, (int)$before['revision'], 'iron_ore', (int)$coldCell['row'], (int)$coldCell['column']);
        $equal('no_concentration', $result['extraction_status'], 'A zero-heat square must report no recoverable concentration.');
        $equal(0, $result['reward']['quantity'], 'A zero-heat square must produce zero resources.');
        $after = $storage->read('characters', $character['id']);
        $equal($before['revision'], $after['revision'], 'A zero-yield attempt must not advance the character revision.');
        $equal($before['mining']['worlds'][$world['id']]['deposits'], $after['mining']['worlds'][$world['id']]['deposits'], 'A zero-yield attempt must not deplete the vein.');
        $equal($before['inventory'] ?? [], $after['inventory'] ?? [], 'A zero-yield attempt must not alter inventory or the ledger.');
        $equal($before['skills']['entries']['mining']['total_experience'] ?? 0, $after['skills']['entries']['mining']['total_experience'] ?? 0, 'A zero-yield attempt must not award Mining XP.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('CORE 0.1.224 identifies gas giants as non-mineable before survey and leaves character state unchanged', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-mining-gas-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir . '/data');
        $universe = (new UniverseService($storage))->createOrLoad('gas-0');
        $system = $universe['baseline']['systems'][0];
        $worlds = (new WorldGenerator())->generateForSystem('gas-0', $system);
        $gasGiant = null;
        foreach ($worlds as $candidate) if (($candidate['type'] ?? '') === 'gas_giant') { $gasGiant = $candidate; break; }
        $assert(is_array($gasGiant), 'Gas-giant QA seed did not produce a gas giant in its starting system.');
        $character = (new CharacterService($storage))->create($universe['id'], 'Gas Giant Tester');
        $mining = new Core\Modules\Mining\MiningService($storage, new Core\Modules\Characters\CharacterSkillService($storage));
        $status = $mining->status($universe['id'], $character['id'], $gasGiant['id']);
        $assert($status['mineable'] === false, 'Gas giant must be marked non-mineable before survey.');
        $assert(str_contains((string)$status['unavailable_reason'], 'gas giant'), 'Gas giant status must explain why conventional mining is unavailable.');
        try {
            $mining->survey($universe['id'], $character['id'], $gasGiant['id'], 'iron_ore', 0, 0.0, 0.0);
            throw new RuntimeException('Gas giant survey was accepted.');
        } catch (RuntimeException $e) {
            $assert(str_contains($e->getMessage(), 'gas giant'), 'Gas giant survey returned the wrong rejection.');
        }
        $after = $storage->read('characters', $character['id']);
        $equal(0, $after['revision'], 'Rejected gas giant survey changed the character revision.');
        $assert(!isset($after['mining']), 'Rejected gas giant survey created mining state.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('CORE 0.1.224 wires skills and mining into player APIs and the game menu without 3D-node claims', static function () use ($assert): void {
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $security = (string)file_get_contents(CORE_ROOT . '/app/Http/PlayerApiSecurity.php');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $view = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    foreach (["'/api/characters/skills'", "'/api/mining/deposits'", "'/api/mining/survey'", "'/api/mining/extract'"] as $route) $assert(str_contains($application, $route), 'Missing skills/mining API route ' . $route . '.');
    foreach (['/api/characters/skills', '/api/mining/deposits', '/api/mining/survey', '/api/mining/extract', '/api/mining/surface-extract'] as $route) $assert(str_contains($security, "'{$route}'"), 'Missing account/CSRF policy for ' . $route . '.');
    foreach (['character-skills.php', 'mining-deposits.php', 'mining-survey.php', 'mining-extract.php', "data-menu=\"skills\"", "data-menu=\"mining\"", 'Choose a raw resource and survey the area.', 'world-survey-grid', 'data-mining-survey', 'status.mineable === false'] as $needle) $assert(str_contains($world, $needle), 'Missing skills/mining player UI behavior: ' . $needle . '.');
    $assert(str_contains($view, "'revision' => (int)"), 'Player world boot payload must include the character revision for safe gameplay mutations.');
    foreach (['api/character-skills.php', 'api/mining-deposits.php', 'api/mining-survey.php', 'api/mining-extract.php'] as $wrapper) $assert(is_file(CORE_ROOT . '/' . $wrapper), 'Missing API wrapper: ' . $wrapper . '.');
});



$test('CORE 0.1.225 creates a deterministic spherical surface heat field with skill-scaled scan radius', static function () use ($assert, $equal): void {
    $universe = (new UniverseGenerator())->generate('heat-field-qa');
    $system = $universe['systems'][0] ?? null;
    $assert(is_array($system), 'Heat-field QA universe did not produce a system.');
    $worlds = (new WorldGenerator())->generateForSystem('heat-field-qa', $system);
    $world = null;
    foreach ($worlds as $candidate) if (($candidate['type'] ?? '') !== 'gas_giant') { $world = $candidate; break; }
    $assert(is_array($world), 'Heat-field QA system did not produce a solid world.');
    $low = Core\Modules\Mining\MiningCatalog::generateSurveyHeatmap($world, 12.5, 179.9, 0, 'iron_ore');
    $repeat = Core\Modules\Mining\MiningCatalog::generateSurveyHeatmap($world, 12.5, 179.9, 0, 'iron_ore');
    $high = Core\Modules\Mining\MiningCatalog::generateSurveyHeatmap($world, 12.5, 179.9, 5, 'iron_ore');
    $equal(81, count($low['cells']), 'Nine-by-nine survey field should contain 81 sample cells.');
    $equal($low['cells'], $repeat['cells'], 'Identical world seeds and coordinates must produce identical concentration cells.');
    $equal(180, $low['range_meters'], 'Level-zero scan radius is incorrect.');
    $equal(920, $high['range_meters'], 'Level-five scan radius must be greater than the starting range.');
    $assert($high['range_meters'] > $low['range_meters'], 'Survey scan radius must grow with Surveying skill.');
    $assert(count(array_unique(array_column($low['cells'], 'concentration_percent'))) > 3, 'Local scan field should contain visible concentration variation.');
    $assert(count(array_filter($low['cells'], static fn(array $cell): bool => ($cell['zone'] ?? '') === 'hot')) > 0, 'Scan field should expose hot zones.');
    $assert(count(array_filter($low['cells'], static fn(array $cell): bool => ($cell['zone'] ?? '') === 'cold')) > 0, 'Scan field should expose cold zones.');
    $center = array_values(array_filter($low['cells'], static fn(array $cell): bool => ($cell['is_player_position'] ?? false)));
    $equal(1, count($center), 'Current player location marker must occur once in the field.');
    $assert((float)$center[0]['latitude'] > 12.49 && (float)$center[0]['latitude'] < 12.51, 'Player center sample latitude is incorrect.');
});

$test('CORE 0.1.225 persists new survey regions and prevents repeat-scan XP farming', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-mining-field-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir . '/data');
        $universe = (new UniverseService($storage))->createOrLoad('1337');
        $system = $universe['baseline']['systems'][0];
        $worlds = (new WorldGenerator())->generateForSystem('1337', $system);
        $world = null;
        foreach ($worlds as $candidate) if (($candidate['type'] ?? '') !== 'gas_giant') { $world = $candidate; break; }
        $assert(is_array($world), 'Mining field QA seed did not produce a solid world.');
        $character = (new CharacterService($storage))->create($universe['id'], 'Field Survey Tester');
        $mining = new Core\Modules\Mining\MiningService($storage, new Core\Modules\Characters\CharacterSkillService($storage));
        $first = $mining->survey($universe['id'], $character['id'], $world['id'], 'iron_ore', 0, 0.0, 0.0);
        $equal(4, count($first['survey_map']['cells']), 'Unequipped hand surveying should return a 2x2 heatmap.');
        $equal(true, $first['new_area'], 'First scan should register a newly surveyed area.');
        $equal(1, $first['character_revision'], 'First scan should increment character revision.');
        $equal(5, $first['character']['skills']['entries']['surveying']['total_experience'], 'Unequipped hand surveying should award reduced Surveying XP.');
        $repeat = $mining->survey($universe['id'], $character['id'], $world['id'], 'iron_ore', 1, 0.0, 0.0);
        $equal(false, $repeat['new_area'], 'Repeated scan of the same region should be read-only.');
        $equal(1, $repeat['character_revision'], 'Repeated scan should not increment character revision.');
        $equal(5, $repeat['character']['skills']['entries']['surveying']['total_experience'], 'Repeated scan should not award additional XP.');
        $next = $mining->survey($universe['id'], $character['id'], $world['id'], 'iron_ore', 1, 0.03, 0.04);
        $equal(true, $next['new_area'], 'A different survey region should be recorded.');
        $equal(2, $next['character_revision'], 'New scan region should increment character revision.');
        $equal(10, $next['character']['skills']['entries']['surveying']['total_experience'], 'A second hand-surveyed region should award reduced Surveying XP.');
        $status = $mining->status($universe['id'], $character['id'], $world['id']);
        $equal(2, $status['surveyed_region_count'], 'Surveyed region count did not persist.');
        $equal($next['survey_map']['cells'], $status['last_survey']['cells'], 'Last heatmap did not persist with the character.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('CORE 0.1.225 docks compact Skills, Mining, and Inventory panels and exposes survey/gameplay animation wiring', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    $assert(str_contains($world, "['skills', 'mining', 'inventory'].includes(panelKey)") && str_contains($world, "overlay.classList.toggle('world-overlay-docked', docked)"), 'Gameplay panels must dock instead of covering the center of the world.');
    $assert(str_contains($css, '.world-overlay.world-overlay-docked{inset:0;') && str_contains($css, 'right:14px;') , 'Docked panels must retain their right-side default placement.');
    $assert(str_contains($world, 'Array.from({ length: capacity }') && str_contains($world, 'const capacity = 60;') && str_contains($css, '.world-inventory-grid{display:grid;grid-template-columns:repeat(6'), 'Inventory must show a 60-cell compact grid.');
    $assert(str_contains($world, 'surveyHeatmapMarkup') && str_contains($world, 'world-survey-grid') && str_contains($world, 'is_player_position'), 'Surveying must display a heatmap with the current player position.');
    $assert(str_contains($world, "findClip('Interact', 'Idle_Listening')") && str_contains($world, "findClip('PickUp_Table', 'Interact')") && str_contains($world, 'playAvatarAction(\'survey\')') && str_contains($world, 'playAvatarAction(\'mining\')'), 'Surveying and mining actions must trigger imported avatar animation clips.');
    $assert(!preg_match('/(?:^|[;{])\\s*border-(?:top|bottom|left|right)\\s*:/m', $css), 'New gameplay UI must honor the shared borderless component contract.');
});

$test('CORE 0.1.226 applies saved survey-square heat to extraction and preserves the action disclosure state', static function () use ($assert): void {
    $service = (string)file_get_contents(CORE_ROOT . '/app/Modules/Mining/MiningService.php');
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    foreach (['$heatPercent = max(0, min(100, (int)($selectedCell[\'concentration_percent\'] ?? 0)))', '$heatAdjustedBase = (int)round($requestedUnits * ($heatPercent / 100)', '$heatPercent <= 0 || $heatAdjustedBase < 1', "'extraction_status' => " . '$noConcentration' . " ? 'no_concentration' : 'extracted'"] as $needle) {
        $assert(str_contains($service, $needle), 'Server-side heat-weighted extraction is missing ' . $needle . '.');
    }
    $assert(str_contains($application, '$body[\'survey_row\']') && str_contains($application, '$body[\'survey_column\']'), 'Extraction API must accept the selected survey-square coordinates.');
    $assert(str_contains($world, 'data-survey-cell') && str_contains($world, 'survey_row: selectedRow') && !str_contains($world, 'data-extract-here') && str_contains($world, 'data-extract-confirm'), 'Survey UI must not contain an Extract Here button; extraction remains available in its dedicated window.');
    $assert(str_contains($world, 'ensureExtractionWindow') && str_contains($world, 'openExtractionWindow') && str_contains($world, 'data-deposit-id'), 'Extraction must be performed from its dedicated movable window.');
});

$test('CORE 0.1.226 provides movable/resizable persistent gameplay windows and inventory item details', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    foreach (['core.gameplay-window-layout.v1:', 'saveWindowLayout', 'applyWindowLayout', 'world-window-resize-handle', 'pointermove', 'pointerup'] as $needle) {
        $assert(str_contains($world, $needle), 'Movable/resizable window management is missing ' . $needle . '.');
    }
    foreach (['[data-inventory-item]', 'event.detail >= 2', 'document.body.append(panel)', 'content-items.php', 'worldItemDetailsWindow', 'data-inventory-show-details'] as $needle) {
        $assert(str_contains($world, $needle), 'Inventory selection/details behavior is missing ' . $needle . '.');
    }
    $assert(str_contains($css, 'cursor:grab') && str_contains($css, 'cursor:nwse-resize') && str_contains($css, '.world-inventory-name') && str_contains($css, 'font-size:9px'), 'Gameplay window controls and readable inventory labels must be styled.');
});


$test('CORE 0.1.227 requires explicit resource selection and creates time-varying resource-specific spawns with hidden QL', static function () use ($assert, $equal): void {
    $universe = (new UniverseGenerator())->generate('resource-cycle-qa');
    $worlds = (new WorldGenerator())->generateForSystem('resource-cycle-qa', $universe['systems'][0]);
    $world = null;
    foreach ($worlds as $candidate) if (($candidate['type'] ?? '') !== 'gas_giant' && in_array($candidate['type'] ?? '', ['temperate','desert','large_terrestrial','airless','exotic','ocean','asteroid'], true)) { $world = $candidate; break; }
    $assert(is_array($world), 'Resource-cycle QA seed did not produce a mineable world.');
    $cycleA = Core\Modules\Mining\MiningCatalog::spawnCycle(1700000000);
    $cycleB = Core\Modules\Mining\MiningCatalog::spawnCycle(1700000000 + ((int)$cycleA['days'] * 86400));
    $assert($cycleA['id'] !== $cycleB['id'], 'Configured spawn cycle must produce a new cycle ID at its boundary.');
    $first = Core\Modules\Mining\MiningCatalog::generateDeposits($world, 'cycle_100');
    $second = Core\Modules\Mining\MiningCatalog::generateDeposits($world, 'cycle_101');
    $find = static function (array $list, string $resource): ?array { foreach ($list as $entry) if (($entry['resource_type'] ?? '') === $resource) return $entry; return null; };
    $firstIron = $find($first, 'iron_ore'); $secondIron = $find($second, 'iron_ore');
    $assert(is_array($firstIron) && is_array($secondIron), 'Iron ore spawn must exist on this world.');
    $assert($firstIron['spawn_fingerprint'] !== $secondIron['spawn_fingerprint'], 'Resource spawn identity must change between cycles.');
    $assert($firstIron['quality_level'] >= 1 && $firstIron['quality_level'] <= 100, 'Hidden resource QL is outside the 1–100 range.');
    $equal($firstIron['quality_level'], $firstIron['characteristics']['overall_quality'], 'Overall quality characteristic must match the spawn QL.');
    foreach (['conductivity','shock_resistance','unit_toughness'] as $key) $assert($firstIron['characteristics'][$key] >= 1 && $firstIron['characteristics'][$key] <= 100, 'Resource characteristic outside range: ' . $key);
    $public = Core\Modules\Mining\MiningService::redactHiddenResourceData(['mining' => ['worlds' => ['w' => ['deposits' => ['d' => $firstIron]]]], 'inventory' => ['resource_lots' => [['id' => 'l', 'item_id' => 'iron_ore', 'quantity' => 2, 'quality_level' => 99, 'characteristics' => ['conductivity' => 99]]]]]);
    $assert(!isset($public['mining']['worlds']['w']['deposits']['d']['quality_level']), 'Spawn QL leaked through the general character API projection.');
    $assert(!isset($public['inventory']['resource_lots'][0]['quality_level']) && !isset($public['inventory']['resource_lots'][0]['characteristics']), 'Hidden lot quality/statistics leaked through the inventory projection.');
});

$test('CORE 0.1.227 gives different resource types and spawn cycles independent heat fields', static function () use ($assert, $equal): void {
    $universe = (new UniverseGenerator())->generate('resource-heat-separation-qa');
    $worlds = (new WorldGenerator())->generateForSystem('resource-heat-separation-qa', $universe['systems'][0]);
    $world = null;
    foreach ($worlds as $candidate) if (($candidate['type'] ?? '') !== 'gas_giant') { $world = $candidate; break; }
    $assert(is_array($world), 'Heat-field separation QA needs a solid world.');
    $cycle = Core\Modules\Mining\MiningCatalog::spawnCycle();
    $mapIron = Core\Modules\Mining\MiningCatalog::generateSurveyHeatmap($world, 15.0, 21.0, 0, 'iron_ore', $cycle['id']);
    $mapCopper = Core\Modules\Mining\MiningCatalog::generateSurveyHeatmap($world, 15.0, 21.0, 0, 'copper_ore', $cycle['id']);
    $equal('iron_ore', $mapIron['resource_id'], 'Iron map should identify the selected resource.');
    $equal('copper_ore', $mapCopper['resource_id'], 'Copper map should identify the selected resource.');
    $assert($mapIron['cells'] !== $mapCopper['cells'], 'Different resource types must not share one heat distribution.');
    $nextCycle = 'cycle_' . ((int)substr($cycle['id'], 6) + 1);
    $mapNextCycle = Core\Modules\Mining\MiningCatalog::generateSurveyHeatmap($world, 15.0, 21.0, 0, 'iron_ore', $nextCycle);
    $assert($mapIron['cells'] !== $mapNextCycle['cells'], 'A new spawn cycle must produce a new heat distribution for the same resource.');
    $assert(strtotime($mapIron['cycle_ends_at']) > time(), 'The current heat map must report its actual resource-cycle end time.');
});

$test('CORE 0.1.227 enforces explicit resource choice, keeps QL out of yield, and preserves separate hidden-quality lots', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-resource-quality-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir . '/data');
        $universe = (new UniverseService($storage))->createOrLoad('1337');
        $worlds = (new WorldGenerator())->generateForSystem('1337', $universe['baseline']['systems'][0]);
        $world = null; foreach ($worlds as $candidate) if (($candidate['type'] ?? '') !== 'gas_giant') { $world = $candidate; break; }
        $assert(is_array($world), 'Quality QA could not find a solid world.');
        $character = (new CharacterService($storage))->create($universe['id'], 'Resource Quality Tester');
        $mining = new Core\Modules\Mining\MiningService($storage, new Core\Modules\Characters\CharacterSkillService($storage));
        try { $mining->survey($universe['id'], $character['id'], $world['id'], '', 0, 0.0, 0.0); throw new RuntimeException('Survey without a selected resource was accepted.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'Choose a specific resource'), 'Missing-resource survey rejection returned the wrong message.'); }
        $survey = $mining->survey($universe['id'], $character['id'], $world['id'], 'iron_ore', 0, 0.0, 0.0);
        $deposit = null; foreach ($survey['deposits'] as $entry) if (($entry['resource_type'] ?? '') === 'iron_ore') { $deposit = $entry; break; }
        $assert(is_array($deposit), 'Selected iron spawn is missing.');
        $cell = $survey['survey_map']['cells'][0];
        foreach ($survey['survey_map']['cells'] as $entry) if ((int)$entry['concentration_percent'] > (int)$cell['concentration_percent']) $cell = $entry;
        $assert((int)$cell['concentration_percent'] > 0, 'QA field has no extractable sample square.');
        $before = $storage->read('characters', $character['id']);
        $storedDeposit = &$before['mining']['worlds'][$world['id']]['deposits'][$deposit['id']];
        $storedDeposit['quality_level'] = 1;
        $storedDeposit['characteristics']['overall_quality'] = 1;
        $storage->write('characters', $character['id'], $before);
        $lowQl = $mining->extract($universe['id'], $character['id'], $world['id'], $deposit['id'], 10, (int)$before['revision'], 'iron_ore', (int)$cell['row'], (int)$cell['column']);
        $equal(1, $lowQl['reward']['quantity'], 'Unequipped hand surveying must cap extraction at one unit regardless of heat.');
        $after = $storage->read('characters', $character['id']);
        $lot = end($after['inventory']['resource_lots']);
        $equal(1, $lot['quality_level'], 'The raw material lot must preserve its hidden spawn QL.');
        $publicLot = end($lowQl['character']['inventory']['resource_lots']);
        $assert(!isset($publicLot['quality_level']), 'The player-facing lot projection must conceal undiscovered QL.');
        try { $mining->extract($universe['id'], $character['id'], $world['id'], $deposit['id'], 10, (int)$after['revision'], 'copper_ore', (int)$cell['row'], (int)$cell['column']); throw new RuntimeException('Mismatched selected resource was accepted.'); }
        catch (RuntimeException $e) { $assert(str_contains($e->getMessage(), 'does not match'), 'Mismatched resource rejection returned the wrong message.'); }
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('CORE 0.1.227 keeps first-person wheel transition until the camera is close to the avatar and uses a hand-sampling animation fallback', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'if (camera.radius <= 0.000285)') && str_contains($world, 'camera.lowerRadiusLimit = 0.00028;'), 'First-person transition should occur only after closer third-person zoom.');
    $assert(str_contains($world, "miningActionAnimation = findClip('PickUp_Table', 'Interact');"), 'Hand-sampling must not prefer a pickaxe/chopping animation.');
    $assert(str_contains($world, 'worldItemDetailsWindow') && str_contains($world, 'document.body.append(panel)') && str_contains($world, 'applyFloatingWindowLayout(\'inventory-item-details\''), 'Double-click item details must be a separate body-level floating window.');
    $latestPos = strpos($world, 'const latestSource = sources[sources.length - 1];');
    $sourcePos = strpos($world, 'const sourceWorld = lotSource.world_id || latestSource?.world_id ||');
    $assert($latestPos !== false && $sourcePos !== false && $latestPos < $sourcePos, 'Item detail source must be initialized before use.');
});

$test('CORE 0.1.228 registers every configured mining resource as a valid inventory item before module boot', static function () use ($assert, $equal): void {
    $mining = Core\Modules\Mining\MiningCatalog::document();
    $items = ContentCatalog::entries('items');
    foreach ($mining['resources'] as $resourceId => $resource) {
        $itemId = (string)($resource['item_id'] ?? '');
        $assert($itemId !== '' && isset($items[$itemId]), 'Mining resource ' . $resourceId . ' references an item missing from config/content/items.json.');
        $equal('resource', $items[$itemId]['category'] ?? null, 'Mining item ' . $itemId . ' must use the resource item category.');
        $assert(($items[$itemId]['stackable'] ?? false) === true, 'Raw mining resource ' . $itemId . ' must be stackable.');
    }
});


$test('CORE 0.1.229 analyzes a raw sample to reveal spawn QL and material properties across all lots from that spawn', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-resource-assay-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir . '/data');
        $universe = (new UniverseService($storage))->createOrLoad('1337');
        $worlds = (new WorldGenerator())->generateForSystem('1337', $universe['baseline']['systems'][0]);
        $world = null;
        foreach ($worlds as $candidate) if (($candidate['type'] ?? '') !== 'gas_giant' && in_array(($candidate['type'] ?? ''), Core\Modules\Mining\MiningCatalog::document()['resources']['iron_ore']['world_types'], true)) { $world = $candidate; break; }
        $assert(is_array($world), 'Resource assay QA could not find an iron-eligible solid world.');
        $character = (new CharacterService($storage))->create($universe['id'], 'Resource Assay Tester');
        $mining = new Core\Modules\Mining\MiningService($storage, new Core\Modules\Characters\CharacterSkillService($storage));
        $survey = $mining->survey($universe['id'], $character['id'], $world['id'], 'iron_ore', 0, 0.0, 0.0);
        $deposit = null;
        foreach ($survey['deposits'] as $candidateDeposit) if (($candidateDeposit['resource_type'] ?? '') === 'iron_ore') { $deposit = $candidateDeposit; break; }
        $assert(is_array($deposit) && ($deposit['spawn_active'] ?? false) === true, 'The QA seed must have an active iron spawn.');
        $cell = $survey['survey_map']['cells'][0];
        foreach ($survey['survey_map']['cells'] as $candidateCell) if ((int)$candidateCell['concentration_percent'] > (int)$cell['concentration_percent']) $cell = $candidateCell;
        $assert((int)$cell['concentration_percent'] > 0, 'The survey field must contain at least one positive concentration cell.');

        $first = $mining->extract($universe['id'], $character['id'], $world['id'], $deposit['id'], 10, $survey['character_revision'], 'iron_ore', (int)$cell['row'], (int)$cell['column']);
        $second = $mining->extract($universe['id'], $character['id'], $world['id'], $deposit['id'], 10, $first['character_revision'], 'iron_ore', (int)$cell['row'], (int)$cell['column']);
        $hiddenLots = $second['character']['inventory']['resource_lots'] ?? [];
        $equal(2, count($hiddenLots), 'Two hand-sampling actions should create two distinct raw material lots.');
        $assert(!array_key_exists('quality_level', $hiddenLots[0]) && ($hiddenLots[0]['quality_discovered'] ?? true) === false, 'Undiscovered QL must remain hidden in the player inventory projection.');
        $assert(!array_key_exists('characteristics', $hiddenLots[0]), 'Undiscovered material characteristics must remain hidden.');

        $lotId = (string)$hiddenLots[0]['id'];
        $analysis = $mining->analyzeResourceLot($universe['id'], $character['id'], $lotId, $second['character_revision']);
        $equal('analyzed', $analysis['analysis_status'], 'First field assay should reveal the spawn quality.');
        $equal(2, $analysis['analysis']['lots_revealed'], 'Analyzing one sample should identify every lot from the same resource spawn.');
        $assert($analysis['analysis']['quality_level'] >= 1 && $analysis['analysis']['quality_level'] <= 100, 'Discovered QL must be within the supported range.');
        foreach (['overall_quality', 'conductivity', 'shock_resistance', 'unit_toughness'] as $key) $assert(isset($analysis['analysis']['characteristics'][$key]), 'Field assay omitted material characteristic ' . $key . '.');
        foreach ($analysis['character']['inventory']['resource_lots'] as $lot) {
            $equal(true, $lot['quality_discovered'], 'Every same-spawn lot should be marked as identified.');
            $equal($analysis['analysis']['quality_level'], $lot['quality_level'], 'Discovered lots from one spawn should share the spawn QL.');
            $assert(is_array($lot['characteristics'] ?? null), 'Discovered material characteristics must be exposed to this character.');
        }

        $third = $mining->extract($universe['id'], $character['id'], $world['id'], $deposit['id'], 10, $analysis['character_revision'], 'iron_ore', (int)$cell['row'], (int)$cell['column']);
        $newLot = end($third['character']['inventory']['resource_lots']);
        $equal(true, $newLot['quality_discovered'], 'Future extraction from an already analyzed spawn should inherit its discovered QL state.');
        $equal($analysis['analysis']['quality_level'], $newLot['quality_level'], 'Future lots should retain the same spawn QL.');

        $repeat = $mining->analyzeResourceLot($universe['id'], $character['id'], $lotId, $third['character_revision']);
        $equal('already_analyzed', $repeat['analysis_status'], 'Repeat analysis must be idempotent.');
        $equal($third['character_revision'], $repeat['character_revision'], 'Repeat analysis must not advance the character revision.');
        try {
            $mining->analyzeResourceLot($universe['id'], $character['id'], $lotId, $second['character_revision']);
            throw new RuntimeException('Stale resource analysis revision was accepted.');
        } catch (RuntimeException $e) {
            $assert(str_contains($e->getMessage(), 'revision conflict'), 'Stale analysis returned the wrong rejection.');
        }
        $saved = Core\Modules\Mining\MiningService::redactHiddenResourceData($storage->read('characters', $character['id']));
        $savedLot = $saved['inventory']['resource_lots'][0] ?? [];
        $assert(($savedLot['quality_discovered'] ?? false) === true && isset($savedLot['quality_level']), 'The safe character record should reveal QL after the owner has analyzed it.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('CORE 0.1.229 exposes protected resource-analysis API and a sample-analysis action in the independent item details window', static function () use ($assert): void {
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $security = (string)file_get_contents(CORE_ROOT . '/app/Http/PlayerApiSecurity.php');
    $wrapper = (string)file_get_contents(CORE_ROOT . '/api/mining-analyze.php');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($application, "'/api/mining/analyze'") && str_contains($application, 'analyzeResourceLot'), 'The resource-analysis API route is missing.');
    $assert(str_contains($security, "'/api/mining/analyze'") && str_contains($wrapper, "'/api/mining/analyze'"), 'The resource-analysis endpoint wrapper or character security policy is missing.');
    $assert(str_contains($world, "playerApiPost('mining-analyze.php'") && str_contains($world, 'data-resource-analyze'), 'The item details window is missing its field-assay action.');
    $assert(str_contains($world, 'quality_discovered') && str_contains($world, 'Quality Level (QL)'), 'The item details window must show QL only after discovery.');
});

$test('CORE 0.1.230 provides monochrome skill actions, a persistent Hotbar, independent gameplay windows, and ESC UI restoration', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $view = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    $assert(str_contains($view, 'id="coreHotbar"') && str_contains($view, 'id="coreHotbarSlots"'), 'The bottom-centre Hotbar mount is missing.');
    foreach (['planetary.survey.open', 'planetary.mining.open', 'resources.analysis.open'] as $action) $assert(str_contains($world, $action), 'Missing registered skill action ' . $action . '.');
    foreach (["icon: 'radar'", "icon: 'pickaxe'", "icon: 'microscope'"] as $icon) $assert(str_contains($world, $icon), 'A monochrome white skill icon definition is missing: ' . $icon . '.');
    $assert(str_contains($world, 'stroke="#FFFFFF"') && str_contains($css, '.world-skill-action-icon svg') && str_contains($css, 'stroke:#fff'), 'Skill/Hotbar icons must render as white monochrome line icons.');
    foreach (['dragstart', 'dragover', 'dragleave', 'drop', 'handleHotbarDrop', 'saveHotbar'] as $hook) $assert(str_contains($world, $hook), 'Hotbar drag/drop or persistence hook is missing: ' . $hook . '.');
    $assert(str_contains($world, 'core.gameplay-hotbar.v1:') && str_contains($world, 'Array(6).fill(null)'), 'Hotbar must persist six slots per character.');
    $assert(str_contains($world, "createGameplayWindow('skills'") && str_contains($world, "createGameplayWindow('mining'") && str_contains($world, "createGameplayWindow('inventory'"), 'Skills, Mining and Inventory must be independent gameplay windows.');
    $assert(str_contains($world, 'menuSuspendedUiState') && str_contains($world, 'restore.windows.includes(key)'), 'ESC must temporarily hide and then restore open gameplay windows.');
    $assert(str_contains($world, "if (key === 'escape'") && str_contains($world, 'world-overlay-game-menu') && str_contains($css, 'z-index:10000!important'), 'ESC Game Menu must remain the highest-priority UI.');
    $assert(str_contains($world, 'diagnosticsPanel.classList.add(\'core-world-diagnostics-menu\')') && str_contains($view, 'id="coreWorldDiagnostics"') && str_contains($view, 'hidden>'), 'Diagnostics must be hidden from gameplay and moved into the Game Menu.');
    $assert(str_contains($world, 'renderInventory(stacks, entry.content)') && str_contains($world, 'data-inventory-item'), 'Inventory must remain independently open and receive its own item-selection input.');
});

$test('CORE 0.1.271 automatically exposes every Content Item resource to planetary survey and mining', static function () use ($assert, $equal): void {
    $source = CORE_ROOT . '/config/content';
    $dir = sys_get_temp_dir() . '/core-mining-content-items-' . bin2hex(random_bytes(6));
    if (!mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Could not create mining content fixture.');
    try {
        foreach (glob($source . '/*.json') ?: [] as $file) copy($file, $dir . '/' . basename($file));
        $itemsPath = $dir . '/items.json';
        $itemsDocument = json_decode((string)file_get_contents($itemsPath), true, 512, JSON_THROW_ON_ERROR);
        $assert(isset($itemsDocument['entries']['slate']), 'The Slate fixture item is missing from Content Items.');
        $itemsDocument['entries']['slate']['icon'] = 'assets/items/resources/minerals/slate.svg';
        $itemsDocument['entries']['slate']['icon_asset'] = 'items/slate/icon-0123456789abcdef0123-a1b2c3d4.svg';
        file_put_contents($itemsPath, json_encode($itemsDocument, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");

        ContentCatalog::withContentRoot($dir, static function () use ($assert, $equal): void {
            $world = ['id' => 'qa_slate_world', 'seed' => 'qa_slate_seed', 'type' => 'temperate'];
            $document = Core\Modules\Mining\MiningCatalog::document();
            $definition = $document['resources']['slate'] ?? null;
            $assert(is_array($definition), 'A Resource Content Item without a mining.json entry was not given default mining rules.');
            $equal('slate', $definition['item_id'] ?? null, 'Dynamic mining definition did not retain the stable Content Item ID.');
            $equal('stone', $definition['category'] ?? null, 'Dynamic mining definition did not inherit its Material Category.');
            $equal('hand_sampling', $definition['acquisition_method'] ?? null, 'New resources must be hand-surveyable by default.');
            $assert(in_array('temperate', $definition['world_types'] ?? [], true), 'Default resource rules omitted solid-surface world types.');
            $assert(!in_array('gas_giant', $definition['world_types'] ?? [], true), 'Default resource rules must not expose surface mining on gas giants.');

            $options = Core\Modules\Mining\MiningCatalog::resourcesForWorld($world);
            $slateOption = null;
            foreach ($options as $option) if (($option['id'] ?? '') === 'slate') $slateOption = $option;
            $assert(is_array($slateOption), 'Slate was not included in Planetary Survey resource options.');
            $equal('slate', $slateOption['item_id'] ?? null, 'Survey option does not point to the original Content Item.');
            $equal('Slate', $slateOption['label'] ?? null, 'Survey option did not use the Content Item display name.');
            $equal('assets/items/resources/minerals/slate.svg', $slateOption['icon'] ?? null, 'Survey option did not use the legacy Content Item SVG icon.');
            $equal('items/slate/icon-0123456789abcdef0123-a1b2c3d4.svg', $slateOption['icon_asset'] ?? null, 'Survey option did not expose the uploaded Content Management SVG asset reference.');
            $equal('stone', $slateOption['category'] ?? null, 'Survey option did not inherit the Material Category.');

            $deposits = Core\Modules\Mining\MiningCatalog::generateDeposits($world);
            $slateDeposit = null;
            foreach ($deposits as $deposit) if (($deposit['resource_type'] ?? '') === 'slate') $slateDeposit = $deposit;
            $assert(is_array($slateDeposit), 'Slate did not receive a deterministic world-cycle deposit definition.');
            $equal('slate', $slateDeposit['resource'] ?? null, 'Generated Slate deposit does not grant the stable Content Item ID.');
            $equal('Slate', $slateDeposit['resource_label'] ?? null, 'Generated deposit did not use the current Content Item label.');
            $heatmap = Core\Modules\Mining\MiningCatalog::generateSurveyHeatmap($world, 12.5, 33.0, 0, 'slate');
            $assert(is_array($heatmap['cells'] ?? null) && count($heatmap['cells']) > 0, 'Slate did not produce an independent survey heatmap.');
            $storageDir = sys_get_temp_dir() . '/core-mining-slate-service-' . bin2hex(random_bytes(6));
            try {
                $storage = new JsonStorage($storageDir);
                $universe = (new UniverseService($storage))->createOrLoad('qa-slate-resource-271');
                $system = $universe['baseline']['systems'][0];
                $worlds = (new WorldGenerator())->generateForSystem((string)$universe['seed'], $system);
                $mineableWorld = null;
                foreach ($worlds as $candidateWorld) {
                    if (($candidateWorld['type'] ?? '') === 'gas_giant') continue;
                    foreach (Core\Modules\Mining\MiningCatalog::generateDeposits($candidateWorld) as $candidateDeposit) {
                        if (($candidateDeposit['resource_type'] ?? '') === 'slate' && ($candidateDeposit['spawn_active'] ?? false) === true) {
                            $mineableWorld = $candidateWorld;
                            break 2;
                        }
                    }
                }
                $assert(is_array($mineableWorld), 'QA universe did not produce an active Slate deposit on a solid-surface world.');
                $character = (new CharacterService($storage))->create($universe['id'], 'Slate Mining Tester');
                $mining = new Core\Modules\Mining\MiningService($storage, new Core\Modules\Characters\CharacterSkillService($storage));
                $status = $mining->status($universe['id'], $character['id'], (string)$mineableWorld['id']);
                $assert(count(array_filter($status['resources'], static fn(array $entry): bool => ($entry['id'] ?? '') === 'slate')) === 1, 'Mining status did not expose Slate as a selectable resource.');
                $survey = $mining->survey($universe['id'], $character['id'], (string)$mineableWorld['id'], 'slate', (int)$character['revision'], 12.5, 33.0);
                $equal('new_resource_cycle_surveyed', $survey['survey_status'], 'Slate survey did not persist as a new resource-cycle survey.');
                $slateDeposit = null;
                foreach ($survey['deposits'] as $candidateDeposit) if (($candidateDeposit['resource_type'] ?? '') === 'slate') $slateDeposit = $candidateDeposit;
                $assert(is_array($slateDeposit) && ($slateDeposit['spawn_active'] ?? false) === true, 'Slate deposit was not retained in the character survey state.');
                $targetCell = $survey['survey_map']['cells'][0];
                foreach ($survey['survey_map']['cells'] as $candidateCell) if ((int)$candidateCell['concentration_percent'] > (int)$targetCell['concentration_percent']) $targetCell = $candidateCell;
                $extraction = $mining->extract($universe['id'], $character['id'], (string)$mineableWorld['id'], (string)$slateDeposit['id'], 1, (int)$survey['character_revision'], 'slate', (int)$targetCell['row'], (int)$targetCell['column']);
                $equal('extracted', $extraction['extraction_status'], 'Surveyed Slate could not be extracted through the existing mining pipeline.');
                $assert((int)($extraction['character']['inventory']['resources']['slate'] ?? 0) >= 1, 'Slate extraction did not grant the original Slate Content Item ID to inventory.');
            } finally {
                if (is_dir($storageDir)) {
                    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($storageDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
                    foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
                    rmdir($storageDir);
                }
            }
        });
    } finally {
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            rmdir($dir);
        }
    }
});

$test('CORE 0.1.231 includes the six approved resource SVGs in inventory, item details, and mining selection', static function () use ($assert): void {
    $items = ContentCatalog::entries('items');
    $expected = [
        'iron_ore' => 'assets/items/resources/metals/iron-ore.svg',
        'copper_ore' => 'assets/items/resources/metals/copper-ore.svg',
        'aluminum_ore' => 'assets/items/resources/metals/aluminum-ore.svg',
        'silicate_ore' => 'assets/items/resources/minerals/silicate-ore.svg',
        'crystalline_gemstone' => 'assets/items/resources/gemstones/crystalline-gemstone.svg',
        'radioactive_mineral' => 'assets/items/resources/radioactive/radioactive-mineral.svg',
    ];
    foreach ($expected as $itemId => $relativePath) {
        $assert(($items[$itemId]['icon'] ?? null) === $relativePath, 'Resource item is missing its approved SVG path: ' . $itemId);
        $assetPath = CORE_ROOT . '/' . $relativePath;
        $assert(is_file($assetPath), 'Resource SVG asset is missing: ' . $relativePath);
        $svg = (string)file_get_contents($assetPath);
        $assert(str_contains($svg, '<svg') && str_contains($svg, 'viewBox="0 0 128 128"'), 'Resource icon must be a native 128x128 SVG: ' . $itemId);
    }
    $resourceOptions = \Core\Modules\Mining\MiningCatalog::resourcesForWorld(['id' => 'qa_icon_world', 'seed' => 'qa_icon_world_seed', 'type' => 'temperate']);
    foreach ($resourceOptions as $resource) {
        if (isset($expected[$resource['item_id'] ?? ''])) {
            $assert(($resource['icon'] ?? null) === $expected[$resource['item_id']], 'Mining resource option omitted its item SVG: ' . (string)($resource['id'] ?? 'unknown'));
        }
    }
    $assert(count($resourceOptions) >= 4, 'Mining resource selector did not expose the available resource definitions.');
    $miningCatalog = (string)file_get_contents(CORE_ROOT . '/app/Modules/Mining/MiningCatalog.php');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    $assert(str_contains($miningCatalog, "'icon' => (string)"), 'Mining resource options do not expose their catalog icon paths.');
    foreach (['world-inventory-resource-icon', 'world-item-detail-resource-icon', 'world-mining-choice-icon', 'data-mining-resource-choice'] as $needle) {
        $assert(str_contains($world . $css, $needle), 'A resource icon UI surface is missing: ' . $needle);
    }
    $assert(str_contains($world, 'resourceIconMarkup') && str_contains($world, 'boot.version'), 'Resource images must use the shared safe, versioned asset URL helper.');
    $assert(str_contains($world, 'itemIconMarkup') && str_contains($world, 'icon_asset') && str_contains($world, 'content-item-asset.php'), 'Gameplay resource icons must resolve administrator-uploaded SVG assets through the stable item asset endpoint.');
    $assert(str_contains($miningCatalog, "'icon_asset' => (string)"), 'Mining options must expose uploaded SVG references from Content Items without duplicating them in mining.json.');
});


$test('CORE 0.1.232 opens a dedicated scalable SVG icon viewer and floating character/environment windows with key toggles', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    foreach ([
        'ensureResourceIconViewerWindow',
        'openResourceIconViewer(inventorySelectedItemId)',
        "event.target.closest('.world-inventory-resource-icon')",
        'worldResourceIconViewerStage',
        "applyFloatingWindowLayout('resource-icon-viewer'",
        "createGameplayWindow('character', 'Character Information'",
        "createGameplayWindow('environment', 'World Environment'",
        "toggleGameplayWindow('character', showCharacterInfo)",
        "toggleGameplayWindow('inventory', showInventory)",
        "toggleGameplayWindow('skills', showSkills)",
        "toggleGameplayWindow('environment', showEnvironmentalBriefing)",
        'resourceIconViewer: !!resourceIconViewerWindow'
    ] as $needle) {
        $assert(str_contains($world, $needle), 'CORE 0.1.232 floating-window behavior is missing: ' . $needle);
    }
    $assert(str_contains($world, "if (key === 'm') openWorldMap()"), 'M must continue toggling the planetary map.');
    $assert(str_contains($css, '.world-resource-icon-viewer-image') && str_contains($css, 'object-fit:contain') && str_contains($css, '.world-resource-icon-viewer-stage'), 'The resource SVG viewer must scale proportionally inside its resizable window.');
});


$test('CORE 0.1.272 refreshes the open inventory immediately after successful planetary extraction', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $extractionStart = strpos($world, 'async function runMiningExtraction(');
    $extractionEnd = strpos($world, '  function runSkillAction(', $extractionStart === false ? 0 : $extractionStart);
    $assert($extractionStart !== false && $extractionEnd !== false, 'Mining extraction handler could not be located.');
    $extractionHandler = substr($world, $extractionStart, $extractionEnd - $extractionStart);
    $assert(str_contains($extractionHandler, 'acceptCharacterMutation(data);') && str_contains($extractionHandler, 'await refreshInventoryAfterGameplayMutation();'), 'Successful extraction must refresh the inventory projection after accepting the authoritative character mutation.');
    $assert(str_contains($world, 'function refreshInventoryAfterGameplayMutation()') && str_contains($world, 'inventoryStacksFromCharacter()') && str_contains($world, 'renderInventory(stacks, entry.content)'), 'The shared inventory refresh must rebuild stacks and redraw an already-open Inventory window.');
    $assert(str_contains($world, 'itemCatalogCache?.[itemId]?.label') && str_contains($world, 'itemCatalogCache?.[itemId]?.icon'), 'Refreshed resource lots must use the current Content Item label and icon.');
});

$test('CORE 0.1.242 moves scanner equipment to inventory context actions, marks equipped items, previews its GLB, and opens extraction UI', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    $items = json_decode((string)file_get_contents(CORE_ROOT . '/config/content/items.json'), true);
    $assert(str_contains($world, "panel.addEventListener('contextmenu'") && str_contains($world, 'openInventoryContextMenu') && str_contains($world, 'runInventoryScannerEquip'), 'Inventory right-click must offer scanner Equip/Unequip actions.');
    $assert(!str_contains($world, 'data-scanner-toggle') && !str_contains($world, 'runScannerToggle'), 'Planetary Survey must not contain a separate scanner Equip/Unequip control.');
    $assert(str_contains($world, 'equippedIds.has(instanceId)') && str_contains($world, 'is-equipped') && str_contains($css, '.world-inventory-cell.has-item.is-equipped{outline:2px solid #ffd34e'), 'Equipped inventory items must be marked with a yellow outline.');
    $assert(str_contains($world, 'BABYLON.SceneLoader.ImportMeshAsync') && str_contains($world, 'worldInventoryItemModelPreview') && str_contains($world, 'openInventoryItemModelViewer'), 'Item details must render available GLB models and open an interactive larger 3D viewer.');
    $assert(is_array($items['entries']['mineral_scanner'] ?? null) && str_contains((string)($items['entries']['mineral_scanner']['model'] ?? ''), 'mineral_scanner_tool.glb'), 'Mineral Scanner content definition must reference its GLB asset.');
    $assert(str_contains($world, 'No survey tool equipped') && str_contains($world, 'detailed tool-assisted survey active') && !str_contains($world, 'data-extract-here'), 'Survey mode must be derived from equipped inventory state and remain separate from extraction UI.');
});

$test('CORE 0.1.241 equips a starter Mineral Scanner and switches between 2x2 hand survey and 9x9 scanner survey', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-scanner-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir . '/data');
        $universe = (new UniverseService($storage))->createOrLoad('1337');
        $world = null;
        foreach ((new WorldGenerator())->generateForSystem('1337', $universe['baseline']['systems'][0]) as $candidate) if (($candidate['type'] ?? '') !== 'gas_giant') { $world = $candidate; break; }
        $character = (new CharacterService($storage))->create($universe['id'], 'Scanner QA Tester');
        $mining = new Core\Modules\Mining\MiningService($storage, new Core\Modules\Characters\CharacterSkillService($storage));
        $status = $mining->status($universe['id'], $character['id'], $world['id']);
        $assert($status['scanner']['owned'] === true && $status['scanner']['equipped'] === false, 'New character must own, but not automatically equip, the Mineral Scanner.');
        $hand = $mining->survey($universe['id'], $character['id'], $world['id'], 'iron_ore', (int)$status['character_revision'], 0.0, 0.0);
        $equal(4, count($hand['survey_map']['cells']), 'Hand survey must use a 2x2 map.');
        $equal('hand_survey', $hand['survey_map']['survey_method'], 'Hand survey method was not recorded.');
        $equal(60, $hand['survey_map']['range_meters'], 'Hand survey should cover only a small local area.');
        $equipped = $mining->setScannerEquipped($universe['id'], $character['id'], (int)$hand['character_revision'], true);
        $assert($equipped['scanner']['equipped'] === true, 'Scanner did not equip.');
        $scan = $mining->survey($universe['id'], $character['id'], $world['id'], 'iron_ore', (int)$equipped['character_revision'], 0.0, 0.0);
        $equal(81, count($scan['survey_map']['cells']), 'Equipped scanner must use the detailed 9x9 map.');
        $equal('mineral_scanner', $scan['survey_map']['survey_method'], 'Scanner survey method was not recorded.');
        $assert($scan['survey_map']['range_meters'] > $hand['survey_map']['range_meters'], 'Scanner should cover a larger area than hand surveying.');
        $assert(str_contains((string)$scan['character']['inventory']['tools'][0]['model'], 'mineral_scanner_tool.glb'), 'Scanner GLB model reference is missing from inventory.');
        $ironDeposit = null;
        foreach ($scan['deposits'] as $candidateDeposit) if (($candidateDeposit['resource_type'] ?? '') === 'iron_ore') { $ironDeposit = $candidateDeposit; break; }
        $assert(is_array($ironDeposit), 'Scanner test did not find the iron deposit.');
        $hottest = $scan['survey_map']['cells'][0];
        foreach ($scan['survey_map']['cells'] as $candidateCell) if ((int)$candidateCell['concentration_percent'] > (int)$hottest['concentration_percent']) $hottest = $candidateCell;
        $assert((int)$hottest['concentration_percent'] > 20, 'Scanner QA heat field did not provide a useful extraction square.');
        $scannerExtraction = $mining->extract($universe['id'], $character['id'], $world['id'], $ironDeposit['id'], 10, (int)$scan['character_revision'], 'iron_ore', (int)$hottest['row'], (int)$hottest['column']);
        $assert((int)$scannerExtraction['reward']['quantity'] > 1, 'Equipped scanner survey should provisionally improve extraction over the one-unit hand-survey cap.');
        $unequipped = $mining->setScannerEquipped($universe['id'], $character['id'], (int)$scannerExtraction['character_revision'], false);
        $assert($unequipped['scanner']['equipped'] === false, 'Scanner did not unequip.');
        $assert(is_file(CORE_ROOT . '/assets/models/tools/mineral_scanner_tool.glb'), 'Scanner GLB asset is missing.');
        $assert(is_file(CORE_ROOT . '/api/mining-equip-scanner.php'), 'Scanner equipment API wrapper is missing.');
        $assert(str_contains((string)file_get_contents(CORE_ROOT . '/app/Application.php'), "'/api/mining/equip-scanner'"), 'Scanner equipment API route is missing.');
        $legacy = (new CharacterService($storage))->create($universe['id'], 'Legacy Scanner Tester');
        unset($legacy['inventory']);
        $storage->write('characters', $legacy['id'], $legacy);
        $migrated = $mining->status($universe['id'], $legacy['id'], $world['id']);
        $assert($migrated['scanner']['owned'] === true, 'Existing character did not receive the one-time starter scanner migration.');
        $equal(1, $migrated['character_revision'], 'Starter scanner migration should advance the character revision exactly once.');
        $migratedAgain = $mining->status($universe['id'], $legacy['id'], $world['id']);
        $equal(1, $migratedAgain['character_revision'], 'Repeated status reads must not duplicate the starter scanner or advance revision.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('CORE 0.1.233 persists per-universe module activation, applies dependency cascades, and preserves gameplay records', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-module-management-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir . '/data');
        $storage->write('universes', 'uni_module_a', ['id' => 'uni_module_a', 'seed' => 'module-a']);
        $storage->write('universes', 'uni_module_b', ['id' => 'uni_module_b', 'seed' => 'module-b']);
        $character = [
            'id' => 'chr_module_a', 'universe_id' => 'uni_module_a',
            'skills' => ['schema_version' => 1, 'entries' => ['mining' => ['level' => 2, 'experience' => 240]]],
            'mining' => ['schema_version' => 3, 'worlds' => ['wld_a' => ['deposits' => ['dep_a' => ['remaining' => 12]]]]],
            'inventory' => ['raw_resource_lots' => [['lot_id' => 'lot_a', 'resource_id' => 'iron_ore', 'quantity' => 8, 'quality_level' => 77]]],
        ];
        $storage->write('characters', 'chr_module_a', $character);
        $manager = new Core\Modules\Management\ModuleManagementService($storage);

        $first = $manager->getForUniverse('uni_module_a');
        $equal(['core.skills', 'core.mining'], $first['enabled_modules'], 'Existing gameplay mechanics must remain enabled during module-manager migration.');
        $assert($manager->isEnabled('uni_module_a', 'core.skills') && $manager->isEnabled('uni_module_a', 'core.mining'), 'Default migration unexpectedly disables an existing gameplay mechanic.');

        $disableSkillsWithMiningStillChecked = $manager->preview('uni_module_a', ['core.mining']);
        $equal([], $disableSkillsWithMiningStillChecked['enabled_modules_after'], 'Turning off Skills must cascade Mining off even if its checkbox remains checked.');
        $assert($disableSkillsWithMiningStillChecked['dependency_adjustments'] !== [], 'Skills-off dependency cascade must be explained.');

        $disableMining = $manager->preview('uni_module_a', ['core.skills']);
        $assert($disableMining['executable'] && $disableMining['data_preserved'], 'Disabling Mining should preview as an executable, data-preserving change.');
        $equal([['id' => 'core.mining', 'label' => 'Planetary Surveying & Hand Mining', 'from' => 'enabled', 'to' => 'disabled']], $disableMining['changes'], 'Mining disable preview contains unexpected changes.');
        $applied = $manager->apply('uni_module_a', ['core.skills'], $disableMining['expected_revision'], $disableMining['preview_hash']);
        $assert($applied['changed'] && !$manager->isEnabled('uni_module_a', 'core.mining') && $manager->isEnabled('uni_module_a', 'core.skills'), 'Mining activation state was not applied correctly.');
        $equal(1, $applied['configuration']['revision'], 'Module configuration revision did not advance.');

        $restoreBoth = $manager->preview('uni_module_a', ['core.skills', 'core.mining']);
        $manager->apply('uni_module_a', ['core.skills', 'core.mining'], $restoreBoth['expected_revision'], $restoreBoth['preview_hash']);
        $disableSkills = $manager->preview('uni_module_a', []);
        $equal([], $disableSkills['enabled_modules_after'], 'Disabling Skills must leave no optional dependent module enabled.');
        $assert(in_array('Planetary Surveying & Hand Mining', array_column($disableSkills['changes'], 'label'), true), 'Skills disable preview did not include its dependent Mining state.');
        $assert($disableSkills['dependency_adjustments'] !== [], 'Disabling Skills must explain its dependent-module cascade.');
        $manager->apply('uni_module_a', [], $disableSkills['expected_revision'], $disableSkills['preview_hash']);
        $assert(!$manager->isEnabled('uni_module_a', 'core.skills'), 'Skills should be disabled after the reviewed change.');

        $enableMining = $manager->preview('uni_module_a', ['core.mining']);
        $assert(in_array('core.skills', $enableMining['enabled_modules_after'], true), 'Enabling Mining must automatically enable its Skills dependency.');
        $assert($enableMining['dependency_adjustments'] !== [], 'Automatic dependency adjustment must be explained in the preview.');
        $manager->apply('uni_module_a', ['core.mining'], $enableMining['expected_revision'], $enableMining['preview_hash']);
        $assert($manager->isEnabled('uni_module_a', 'core.mining') && $manager->isEnabled('uni_module_a', 'core.skills'), 'Enabling Mining did not restore required dependencies.');

        $second = $manager->getForUniverse('uni_module_b');
        $equal(['core.skills', 'core.mining'], $second['enabled_modules'], 'Another universe must retain its independent default module configuration.');
        $assert(!$manager->isEnabled('uni_module_b', 'core.crafting'), 'A planned, uninstalled module must not be activatable.');
        $after = $storage->read('characters', 'chr_module_a');
        $equal($character, $after, 'Changing module activation must not modify character progression, deposits, resource QL or inventory.');

        try {
            $manager->apply('uni_module_a', [], 0, 'stale-preview');
            throw new RuntimeException('Stale module configuration was accepted.');
        } catch (RuntimeException $e) {
            $assert(str_contains($e->getMessage(), 'revision conflict') || str_contains($e->getMessage(), 'does not match the preview'), 'Unexpected stale module apply error: ' . $e->getMessage());
        }
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('CORE 0.1.233 includes per-universe module settings in checksum-verified universe backups', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-module-backup-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir . '/data');
        $storage->write('universes', 'uni_module_backup', ['id' => 'uni_module_backup', 'seed' => 'module-backup']);
        $moduleConfiguration = [
            'id' => 'uni_module_backup', 'universe_id' => 'uni_module_backup', 'schema_version' => 1,
            'revision' => 4, 'enabled_modules' => ['core.skills'], 'created_at' => '2026-11-27T00:00:00+00:00', 'updated_at' => null,
        ];
        $storage->write('universe_modules', 'uni_module_backup', $moduleConfiguration);
        $backups = new Core\Modules\UniverseBackupService($storage, $dir . '/backups');
        $backup = $backups->create('uni_module_backup');
        $storage->delete('universe_modules', 'uni_module_backup', static function (array $record): void {});
        $assert($storage->read('universe_modules', 'uni_module_backup') === null, 'Test setup did not remove the live module configuration.');
        $restored = $backups->restore($backup['backup_id']);
        $assert(($restored['module_configuration_restored_or_verified'] ?? false) === true, 'Backup did not verify module configuration restoration.');
        $equal($moduleConfiguration, $storage->read('universe_modules', 'uni_module_backup'), 'Backup restore did not recover the saved per-universe module settings.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('CORE 0.1.233 exposes the Modules & Mechanics Workbench and gates optional gameplay APIs by universe', static function () use ($assert): void {
    $html = (string)file_get_contents(CORE_ROOT . '/index.php');
    $script = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $app = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $runtime = (string)file_get_contents(CORE_ROOT . '/app/Modules/Core/CoreRuntimeModule.php');
    $rewrite = (string)file_get_contents(CORE_ROOT . '/.htaccess');
    foreach (['Modules &amp; Mechanics', 'id="panel-modules"', 'moduleManagerList', 'previewModuleChangesButton', 'applyModuleChangesButton', 'moduleManagerPreview'] as $needle) {
        $assert(str_contains($html, $needle), 'Module Manager Workbench is missing ' . $needle);
    }
    foreach (['api/universe-modules.php?universe_id=', 'api/universe-modules-preview.php', 'api/universe-modules-apply.php', 'enabled_modules', 'dependency_adjustments', 'data_preserved'] as $needle) {
        $assert(str_contains($script, $needle) || str_contains($app, $needle), 'Module Manager request or dependency preview is missing ' . $needle);
    }
    foreach (['/api/universe/modules', '/api/universe/modules/preview', '/api/universe/modules/apply', 'isEnabled($activeUniverseId, \'core.skills\')', 'isEnabled($universeId, \'core.mining\')'] as $needle) {
        $assert(str_contains($app, $needle), 'Module configuration endpoint or runtime gameplay gate is missing ' . $needle);
    }
    $assert(str_contains($runtime, "core.module_management"), 'Module management service is not part of the CORE runtime foundation.');
    $assert(str_contains($rewrite, 'modules(?:/(preview|apply))?') && str_contains($rewrite, 'public/index.php'), 'The module management REST endpoints must be rewritten through the application front controller.');
    $assert(str_contains($script, "if (tab.dataset.tab === 'modules') refreshModuleManager()"), 'Opening the Modules tab does not refresh the selected universe configuration.');
});


$test('Universe Workbench listing paginates 50 records server-side and preserves stable ordering and status filters', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-universe-list-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        for ($i = 1; $i <= 123; $i++) {
            $id = sprintf('uni_%03d', $i);
            $storage->write('universes', $id, [
                'id' => $id, 'name' => sprintf('Universe %03d', $i), 'seed' => 'seed-' . $i,
                'lifecycle' => ['enabled' => $i % 3 !== 0, 'locked' => $i % 7 === 0, 'revision' => $i],
                'sharing' => $i % 2 === 0 ? ['enabled' => true, 'code_hash' => hash('sha256', 'hidden-' . $i)] : [],
            ]);
        }
        $service = new Core\Modules\Universe\UniverseListingService($storage);
        $first = $service->page(1);
        $second = $service->page(2);
        $third = $service->page(3);
        $equal(50, count($first['universes']), 'First page size');
        $equal(50, count($second['universes']), 'Second page size');
        $equal(23, count($third['universes']), 'Last page size');
        $equal(123, $first['pagination']['total'], 'Total universe count');
        $equal('uni_001', $first['universes'][0]['id'], 'Stable first record');
        $equal('uni_051', $second['universes'][0]['id'], 'Stable second-page first record');
        $enabled = $service->page(1, '', 'enabled');
        $assert(count($enabled['universes']) <= 50 && array_reduce($enabled['universes'], static fn(bool $ok, array $row): bool => $ok && $row['lifecycle']['enabled'], true), 'Enabled filter returned a disabled universe.');
        $search = $service->page(1, 'seed-123', 'all');
        $equal(1, $search['pagination']['total'], 'Search result count');
        $equal('uni_123', $search['universes'][0]['id'], 'Search matched incorrect record');
        $assert($first['universes'][1]['share_code_available'] === true && !array_key_exists('share_code', $first['universes'][1]), 'Listing must indicate a saved share code without exposing its secret.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('Workbench share-code rotation reveals plaintext once and persists only its hash', static function () use ($assert): void {
    $dir = sys_get_temp_dir() . '/core-universe-share-workbench-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        $storage->write('universes', 'uni_share_workbench', ['id' => 'uni_share_workbench', 'seed' => 'share-workbench']);
        $service = new Core\Modules\Universe\SharedUniverseService($storage);
        $result = $service->createWorkbenchShareCode('uni_share_workbench');
        $assert((bool)preg_match('/^[A-F0-9]{32}$/', $result['share_code']), 'Workbench share code is not a 32-character hexadecimal token.');
        $record = $storage->read('universes', 'uni_share_workbench');
        $assert(($record['sharing']['code_hash'] ?? '') === hash('sha256', $result['share_code']), 'Persisted code hash does not match returned token.');
        $assert(!isset($record['sharing']['share_code']), 'Plaintext share code must not be persisted.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('Universe Workbench requires selection for universe-scoped tabs and exposes server-side pager and row lifecycle actions', static function () use ($assert): void {
    $html = (string)file_get_contents(CORE_ROOT . '/index.php');
    $script = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $app = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    foreach (['id="universeRows"', 'id="universeFirstPage"', 'id="universePreviousPage"', 'id="universeNextPage"', 'id="universeLastPage"', 'id="universeSearch"', 'id="tab-modules"', 'id="tab-characters"', 'id="tab-discoveries"'] as $needle) $assert(str_contains($html, $needle), 'Universe Workbench redesign is missing ' . $needle . '.');
    $assert(str_contains($html, 'disabled aria-disabled="true" title="Select a universe first"'), 'Universe-dependent tabs must begin disabled.');
    $universePanelEnd = strpos($html, '<section class="tab-panel grid" id="panel-modules"');
    $operationsPanelStart = strpos($html, 'id="panel-operations"');
    $stateApiPosition = strpos($html, '<h2>Universe state API (development only)</h2>');
    $assert($universePanelEnd !== false && $operationsPanelStart !== false && $stateApiPosition !== false && $stateApiPosition > $operationsPanelStart, 'Advanced universe state API controls must be kept out of the Universe listing and placed in Operations.');
    $assert(str_contains($script, 'Copy seed for '), 'Universe seed should have a direct copy action in its listing row.');
    foreach (['api/universes.php?', 'api/universe-manage.php?universe_id=', 'api/universe-share-code.php', 'api/universe-lifecycle.php', 'universeRequiredTabs', 'updateUniverseDependentTabs', 'universeListPage', 'universeListTotalPages'] as $needle) $assert(str_contains($script, $needle), 'Universe selection or listing behaviour is missing ' . $needle . '.');
    foreach (["'/api/universes'", "'/api/universe/share-code'", "'/api/universe'"] as $needle) $assert(str_contains($app, $needle), 'Universe Workbench API route is missing ' . $needle . '.');
});


$test('Workbench Manage selection is independent of player lifecycle and read-only', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-workbench-manage-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($dir);
        $disabled = [
            'id' => 'uni_disabled_manage', 'seed' => 'disabled-seed', 'name' => 'Disabled Test Universe',
            'lifecycle' => ['enabled' => false, 'locked' => false, 'revision' => 7],
            'baseline' => ['systems' => [['id' => 'sys_disabled']]], 'state' => ['revision' => 3, 'changes' => []],
        ];
        $locked = [
            'id' => 'uni_locked_manage', 'seed' => 'locked-seed', 'name' => 'Locked Test Universe',
            'lifecycle' => ['enabled' => true, 'locked' => true, 'revision' => 9],
            'baseline' => ['systems' => [['id' => 'sys_locked']]], 'state' => ['revision' => 4, 'changes' => []],
        ];
        $storage->write('universes', $disabled['id'], $disabled);
        $storage->write('universes', $locked['id'], $locked);
        $service = new Core\Modules\Universe\UniverseWorkbenchSelectionService($storage);
        $equal($disabled, $service->get($disabled['id']), 'Disabled universe must remain selectable by administrators without changing player access.');
        $equal($locked, $service->get($locked['id']), 'Locked universe must remain selectable by administrators without changing player access.');
        $equal($disabled, $storage->read('universes', $disabled['id']), 'Managing disabled universe must be read-only.');
        $equal($locked, $storage->read('universes', $locked['id']), 'Managing locked universe must be read-only.');
        try { $service->get('uni_missing_manage'); throw new RuntimeException('Missing universe unexpectedly selected.'); }
        catch (RuntimeException $error) { $assert(str_contains($error->getMessage(), 'does not exist'), 'Missing universe should return a clear not-found error.'); }
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('Universe Workbench provides a dedicated Manage control and enables scoped tabs without changing player state', static function () use ($assert): void {
    $html = (string)file_get_contents(CORE_ROOT . '/index.php');
    $script = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $app = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $module = (string)file_get_contents(CORE_ROOT . '/app/Modules/Universe/UniverseModule.php');
    $assert(str_contains($html, '<th scope="col">Workbench</th>') && str_contains($html, 'Player controls'), 'Universe listing must visually separate Workbench management from player lifecycle controls.');
    $assert(str_contains($script, "manageButton.textContent = universe.id === currentUniverseId ? 'Managing' : 'Manage'"), 'Each universe row must provide an explicit Manage button.');
    $assert(str_contains($script, "api/universe-manage.php?universe_id=") && str_contains($script, 'await applySelectedUniverse(data.universe)'), 'Manage button must load and select the chosen universe for Workbench context.');
    $assert(str_contains($app, "'/api/universe/manage'") && str_contains($app, '$universeWorkbenchSelectionService->get($universeId)'), 'Dedicated read-only Workbench selection route is missing.');
    $assert(str_contains($module, "universe.workbench_selection"), 'Workbench selection service must be registered by the Universe module.');
    $assert(str_contains($script, 'updateUniverseDependentTabs();') && str_contains($script, 'const selected = Boolean(currentUniverseId);'), 'Successful administrative selection must unlock universe-dependent tabs.');
});


$test('Module Manager uses direct PHP wrappers for config, preview, and apply routes', static function () use ($assert): void {
    $scripts = [
        'universe-modules.php' => '/api/universe/modules',
        'universe-modules-preview.php' => '/api/universe/modules/preview',
        'universe-modules-apply.php' => '/api/universe/modules/apply',
    ];
    $admin = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    foreach ($scripts as $file => $route) {
        $path = CORE_ROOT . '/api/' . $file;
        $assert(is_file($path), 'Missing direct module API wrapper: ' . $file);
        $source = (string)file_get_contents($path);
        $assert(str_contains($source, "REQUEST_URI'] = '{$route}'"), 'Wrapper does not dispatch to ' . $route . '.');
        $assert(str_contains($source, "'/public/index.php'"), 'Wrapper must use the standard application front controller.');
    }
    foreach ([
        'api/universe-modules.php?universe_id=',
        'api/universe-modules-preview.php',
        'api/universe-modules-apply.php',
    ] as $needle) {
        $assert(str_contains($admin, $needle), 'Module Manager is not using direct wrapper ' . $needle . '.');
    }
    $assert(str_contains($admin, 'responseText = await response.text()') && str_contains($admin, 'returned non-JSON data'), 'Module API client must report HTML/error responses clearly instead of exposing a JSON parse exception.');
});


$test('Administrative character creation works in a player-disabled and locked universe without changing its lifecycle', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-character-admin-create-' . bin2hex(random_bytes(5));
    try {
        $storage = new JsonStorage($dir);
        $baseline = (new UniverseGenerator())->generate('character-admin-create-seed');
        $universeId = (string)$baseline['id'];
        $storage->write('universes', $universeId, ['id' => $universeId, 'seed' => $baseline['seed'], 'baseline' => $baseline, 'lifecycle' => ['enabled' => false, 'locked' => true, 'revision' => 3]]);
        $service = new CharacterService($storage);
        $created = $service->create($universeId, 'Workbench Created', 'Explorer', 'human', [], null, null, [], null, true);
        $equal($universeId, $created['universe_id'], 'Administrative creation must attach the character to the managed universe.');
        $assert(is_string($created['current_world_id'] ?? null) && $created['current_world_id'] !== '', 'New administrative character should receive a valid starting world.');
        $equal(true, $created['lifecycle']['enabled'], 'New character record should retain its normal character-level enabled default.');
        $savedUniverse = $storage->read('universes', $universeId);
        $assert($savedUniverse['lifecycle']['enabled'] === false && $savedUniverse['lifecycle']['locked'] === true && $savedUniverse['lifecycle']['revision'] === 3, 'Administrative character creation must not modify universe player lifecycle.');
        try { $service->create($universeId, 'Player Create Blocked', 'Explorer', 'human', []); throw new RuntimeException('Normal character creation unexpectedly bypassed the disabled universe guard.'); }
        catch (RuntimeException $error) { $assert(str_contains($error->getMessage(), 'Universe is disabled'), 'Player creation must remain blocked for a disabled universe.'); }
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('Character administration listing is universe-scoped, paginated at 50, and exposes hierarchical location labels', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-character-admin-' . bin2hex(random_bytes(5));
    try {
        $storage = new JsonStorage($dir);
        $baseline = (new UniverseGenerator())->generate('character-admin-pagination-seed');
        $universeId = (string)$baseline['id'];
        $storage->write('universes', $universeId, ['id' => $universeId, 'seed' => $baseline['seed'], 'baseline' => $baseline, 'lifecycle' => ['enabled' => false, 'locked' => true]]);
        $firstSystem = $baseline['systems'][0];
        $world = (new WorldGenerator())->generateForSystem((string)$baseline['seed'], $firstSystem)[0];
        for ($i = 1; $i <= 53; $i++) {
            $id = 'chr_admin_' . str_pad((string)$i, 3, '0', STR_PAD_LEFT);
            $storage->write('characters', $id, [
                'id' => $id, 'universe_id' => $universeId, 'name' => 'Admin Test ' . str_pad((string)$i, 3, '0', STR_PAD_LEFT),
                'role' => 'Explorer', 'revision' => 0,
                'current_constellation_id' => $firstSystem['constellation_id'], 'current_system_id' => $firstSystem['id'], 'current_world_id' => $world['id'],
                'location' => ['constellation_id' => $firstSystem['constellation_id'], 'system_id' => $firstSystem['id'], 'world_id' => $world['id']],
                'lifecycle' => ['enabled' => true, 'locked' => false], 'inventory' => ['resources' => ['iron_ore' => 7]],
            ]);
        }
        $service = new Core\Modules\Characters\CharacterAdministrationService($storage);
        $first = $service->page($universeId, 1);
        $second = $service->page($universeId, 2);
        $equal(50, count($first['characters']), 'First character page must contain 50 rows.');
        $equal(3, count($second['characters']), 'Second character page must contain the remaining three rows.');
        $equal(53, $first['pagination']['total'], 'Character count must be scoped to the managed universe.');
        $equal((string)$firstSystem['name'], $first['characters'][0]['location']['system_name'], 'Character row should resolve system name from the universe baseline.');
        $equal((string)$world['name'], $first['characters'][0]['location']['world_name'], 'Character row should resolve the generated world name.');
        $equal((string)$firstSystem['constellation_id'], $first['characters'][0]['location']['constellation_id'], 'Character row should expose its constellation ID.');
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('Character administration can relocate, soft-delete and restore records without losing character data or obeying player locks', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-character-admin-mutate-' . bin2hex(random_bytes(5));
    try {
        $storage = new JsonStorage($dir);
        $baseline = (new UniverseGenerator())->generate('character-admin-location-seed');
        $universeId = (string)$baseline['id'];
        $storage->write('universes', $universeId, ['id' => $universeId, 'seed' => $baseline['seed'], 'baseline' => $baseline, 'lifecycle' => ['enabled' => false, 'locked' => true]]);
        $systems = $baseline['systems'];
        $targetSystem = $systems[count($systems) - 1];
        $targetConstellation = $targetSystem['constellation_id'];
        $targetWorld = (new WorldGenerator())->generateForSystem((string)$baseline['seed'], $targetSystem)[0];
        $characterId = 'chr_admin_mutate';
        $storage->write('characters', $characterId, [
            'id' => $characterId, 'universe_id' => $universeId, 'name' => 'Relocation Test', 'revision' => 4,
            'current_constellation_id' => $systems[0]['constellation_id'], 'current_system_id' => $systems[0]['id'], 'current_world_id' => null,
            'location' => ['constellation_id' => $systems[0]['constellation_id'], 'system_id' => $systems[0]['id']],
            'route_progress' => ['status' => 'active', 'path_system_ids' => [$systems[0]['id'], $targetSystem['id']]],
            'lifecycle' => ['enabled' => false, 'locked' => true],
            'inventory' => ['resources' => ['iron_ore' => 12]], 'skills' => ['mining' => ['level' => 2, 'experience' => 44]],
        ]);
        $service = new Core\Modules\Characters\CharacterAdministrationService($storage);
        $options = $service->locationOptions($universeId);
        $assert(count($options['constellations']) > 0 && count($options['systems']) > 0 && count($options['worlds']) > 0, 'Editor options should contain the generated hierarchy.');
        $relocated = $service->updateLocation($universeId, $characterId, (string)$targetConstellation, (string)$targetSystem['id'], (string)$targetWorld['id'], 4);
        $equal(5, $relocated['revision'], 'Administrative relocation should increment the revision.');
        $equal((string)$targetWorld['id'], $relocated['current_world_id'], 'Administrative relocation should save world ID.');
        $equal('cancelled', $relocated['route_progress']['status'], 'Administrative relocation should cancel an active route.');
        $equal(12, $relocated['inventory']['resources']['iron_ore'], 'Administrative relocation must preserve inventory.');
        $equal(44, $relocated['skills']['mining']['experience'], 'Administrative relocation must preserve skill progress.');
        $deleted = $service->setDeleted($universeId, $characterId, true, 5);
        $assert($deleted['lifecycle']['admin_deleted'] === true && $deleted['lifecycle']['enabled'] === false, 'Delete should mark a recoverable archive and disable the character.');
        $equal(12, $deleted['inventory']['resources']['iron_ore'], 'Soft delete must preserve inventory.');
        $restored = $service->setDeleted($universeId, $characterId, false, 6);
        $assert(($restored['lifecycle']['admin_deleted'] ?? false) === false && $restored['lifecycle']['enabled'] === false, 'Restore must clear the archive flag but leave the character disabled.');
        $equal(7, $restored['revision'], 'Archive and restore should each use a revision-checked transaction.');
        $enabled = $service->setEnabled($universeId, $characterId, true, 7);
        $assert($enabled['lifecycle']['enabled'] === true && $enabled['lifecycle']['locked'] === true, 'Administrator must be able to enable a character independently of the managed universe and character lock states.');
        $equal(8, $enabled['revision'], 'Administrative enable should increment the character revision.');
        $disabled = $service->setEnabled($universeId, $characterId, false, 8);
        $assert($disabled['lifecycle']['enabled'] === false, 'Administrative disable should update only player access.');
        $equal(9, $disabled['revision'], 'Administrative disable should increment the character revision.');
        $equal(12, $disabled['inventory']['resources']['iron_ore'], 'Enable/disable must preserve inventory.');
        $equal(44, $disabled['skills']['mining']['experience'], 'Enable/disable must preserve skill progress.');
        $archivedAgain = $service->setDeleted($universeId, $characterId, true, 9);
        try { $service->setEnabled($universeId, $characterId, true, 10); throw new RuntimeException('Archived character was unexpectedly enabled.'); }
        catch (RuntimeException $error) { $assert(str_contains($error->getMessage(), 'Restore it before enabling'), 'Archived character must be restored before enabling.'); }
        try { $service->updateLocation($universeId, $characterId, (string)$targetConstellation, (string)$targetSystem['id'], (string)$targetWorld['id'], 4); throw new RuntimeException('Stale character revision unexpectedly accepted.'); }
        catch (RuntimeException $error) { $assert(str_contains($error->getMessage(), 'revision conflict'), 'Stale revision must be rejected.'); }
    } finally {
        if (is_dir($dir)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); rmdir($dir); }
    }
});

$test('Characters Workbench is managed-universe scoped with 50-row pager, location editor and reversible delete controls', static function () use ($assert): void {
    $html = (string)file_get_contents(CORE_ROOT . '/index.php');
    $script = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $module = (string)file_get_contents(CORE_ROOT . '/app/Modules/Characters/CharacterModule.php');
    $assert(str_contains($html, '>Characters</button>') && str_contains($html, 'characterManagedUniverse'), 'Characters tab must be named and scoped to the managed universe.');
    foreach (['characterFirstPage', 'characterPreviousPage', 'characterNextPage', 'characterLastPage', 'characterEditConstellation', 'characterEditSystem', 'characterEditWorld', 'openAddCharacterButton'] as $id) $assert(str_contains($html, 'id="' . $id . '"'), 'Characters management control missing: ' . $id);
    foreach (['api/admin-characters.php?', 'api/admin-character-options.php?', 'api/admin-character-location.php', 'api/admin-character-lifecycle.php', 'api/admin-character-archive.php', 'api/admin-character-create.php'] as $needle) $assert(str_contains($script, $needle), 'Characters Workbench does not use ' . $needle);
    foreach (['/api/admin/characters', '/api/admin/characters/options', '/api/admin/characters/location', '/api/admin/characters/lifecycle', '/api/admin/characters/archive', '/api/admin/characters/create'] as $route) $assert(str_contains($application, "'" . $route . "'"), 'Missing administrative character API route ' . $route);
    $assert(str_contains($module, "character.admin"), 'Character administration service is not registered by CharacterModule.');
    $createHandler = substr($script, strpos($script, "document.getElementById('createButton').addEventListener"));
    $assert(str_contains($createHandler, 'Click its Manage button') && !str_contains($createHandler, 'applySelectedUniverse('), 'Create/load by seed must not implicitly manage a universe or unlock dependent tabs; only the Universe listing Manage action can do that.');

    $assert(str_contains($script, "api/admin-character-lifecycle.php") && !str_contains($script, "await applyCharacterLifecycle(lifecycle.enabled"), 'Row lifecycle actions must use the universe-scoped administrative endpoint rather than player lifecycle context.');
    $assert(str_contains($script, 'per page') || str_contains($script, 'per_page') || str_contains($script, 'characterAdminTotalPages'), 'Character listing must use server-side pagination.');
});

$test('CORE 0.1.238 keeps the Characters Workbench refresh universe-scoped after Manage selection', static function () use ($assert, $equal): void {
    $script = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $refreshDeclarations = [];
    preg_match_all('/async function refreshCharacters\s*\(/', $script, $refreshDeclarations);
    $equal(1, count($refreshDeclarations[0] ?? []), 'There must be exactly one refreshCharacters function declaration.');

    $refreshStart = strpos($script, 'async function refreshCharacters(');
    $refreshEnd = strpos($script, "document.getElementById('refreshCharactersButton')", $refreshStart);
    $assert($refreshStart !== false && $refreshEnd !== false && $refreshEnd > $refreshStart, 'Managed-universe character refresh function boundaries could not be located.');
    $refreshBody = substr($script, $refreshStart, $refreshEnd - $refreshStart);
    $assert(str_contains($refreshBody, 'if (!currentUniverseId)'), 'Character refresh must explicitly require a managed universe.');
    $assert(str_contains($refreshBody, 'api/admin-characters.php?'), 'Character refresh must use the universe-scoped paginated API.');
    $assert(!str_contains($refreshBody, 'api/admin-character-create.php'), 'Character refresh must not load the cross-universe legacy registry.');

    $assert(str_contains($script, "document.getElementById('refreshCharactersButton').addEventListener('click', () => refreshCharacters(true));"), 'Visible Characters Refresh button must invoke the managed-universe loader.');
    $assert(!str_contains($script, "document.getElementById('refreshCharactersButton').addEventListener('click', refreshCharacters);"), 'Visible Refresh button must not have the legacy registry handler attached.');
    $assert(str_contains($script, "document.getElementById('legacyRefreshCharactersButton')?.addEventListener('click', () => refreshCharacters(true));"), 'Legacy hidden refresh control must not override managed-universe listing context.');

    $selectionStart = strpos($script, 'async function applySelectedUniverse(');
    $selectionEnd = strpos($script, 'async function updateUniverseRowLifecycle(', $selectionStart);
    $assert($selectionStart !== false && $selectionEnd !== false && $selectionEnd > $selectionStart, 'Managed-universe selection function boundaries could not be located.');
    $selectionBody = substr($script, $selectionStart, $selectionEnd - $selectionStart);
    $idAssignment = strpos($selectionBody, 'currentUniverseId = universe.id ||');
    $characterRefresh = strpos($selectionBody, 'await refreshCharacters();');
    $assert($idAssignment !== false && $characterRefresh !== false && $idAssignment < $characterRefresh, 'Manage selection must set the universe context before refreshing Characters.');
});

$test('CORE 0.1.240 routes Crafting administration through its explicit PHP wrapper', static function () use ($assert): void {
    $html=(string)file_get_contents(CORE_ROOT.'/index.php'); $js=(string)file_get_contents(CORE_ROOT.'/assets/admin.js'); $app=(string)file_get_contents(CORE_ROOT.'/app/Application.php');
    $assert(str_contains($html,'data-tab="discoveries"') && str_contains($html,'>Crafting</button>'), 'Main menu must label the managed recipe area Crafting.');
    $assert(str_contains($html,'universeRecipeRows') && str_contains($html,'recipeInputRows') && str_contains($html,'recipeOutputRows') && str_contains($html,'universeRecipeJsonPreview'), 'Crafting page must expose recipe listing, structured input/output rows, and generated JSON preview.');
    $assert(str_contains($html,'recipeAddInputButton') && str_contains($html,'recipeAddOutputButton') && str_contains($html,'recipeCopyJsonButton'), 'Recipe editor must support adding rows and copying generated JSON.');
    $assert(!str_contains($html,'<h3>Ship fitting</h3>') && !str_contains($html,'<h2>System scanning &amp; discoveries</h2>'), 'Scanning and Ship Fitting must not be visible in Crafting.');
    $assert(str_contains($js,"api/admin-universe-recipes.php") && !str_contains($js,"api/admin/universe-recipes.php") && str_contains($js,'non-JSON content') && str_contains($js,'deleted_at') && str_contains($js,'loadUniverseRecipes'), 'Recipe administration must load by selected universe and support reversible deletion.');
    $assert(str_contains($js,"api/content-items.php") && str_contains($js,'minimum_ql') && str_contains($js,'normalizeRecipeInputs') && str_contains($js,'normalizeRecipeOutputs'), 'Recipe rows must use the Content Management item catalogue, support optional minimum QL, and migrate legacy recipe structures.');
    $assert(str_contains($js, "cache:'no-store'") && !str_contains($js, 'recipeItemsLoaded') && str_contains($js, "button('Edit',async()=>{try{await loadRecipeItemEntries();"), 'Crafting must refresh the persisted Items catalogue on tab load and before opening existing recipes, rather than reuse a stale item list.');
    $assert(str_contains($app,"/api/admin/universe-recipes"), 'Per-universe recipe API routes must be registered.');
});

$test('Content dependency analysis identifies global, mining, and per-Universe references without searching prose', static function () use ($assert, $equal): void {
    $dir = sys_get_temp_dir() . '/core-content-deps-' . bin2hex(random_bytes(5));
    mkdir($dir . '/content', 0770, true); mkdir($dir . '/universe-recipes', 0770, true); mkdir($dir . '/characters',0770,true);
    try {
        file_put_contents($dir . '/content/recipes.json', json_encode(['entries'=>['craft_test'=>['label'=>'Test recipe','inputs'=>['test_item'=>2],'output'=>['resource'=>'other_item','quantity'=>1]]]]));
        file_put_contents($dir . '/content/discoveries.json', json_encode(['entries'=>['discovery_test'=>['label'=>'Test discovery','reward'=>['resource'=>'test_item']]]]));
        file_put_contents($dir . '/content/ship-modules.json', json_encode(['entries'=>[]]));
        file_put_contents($dir . '/mining.json', json_encode(['resources'=>['ore_test'=>['label'=>'Test ore','item_id'=>'test_item']]]));
        file_put_contents($dir . '/universe-recipes/uni_test.json', json_encode(['entries'=>['universe_recipe'=>['label'=>'Universe recipe','inputs'=>[['item_id'=>'test_item','quantity'=>1]],'outputs'=>[['item_id'=>'other_item','quantity'=>1]],'required_tools'=>[['item_id'=>'test_item','quantity'=>1]]]]]));
        file_put_contents($dir . '/characters/chr_test.json',json_encode(['id'=>'chr_test','name'=>'Test character','inventory'=>['resources'=>['test_item'=>2],'resource_lots'=>[['item_id'=>'test_item','quantity'=>1]],'tools'=>[],'items'=>[['item_id'=>'test_item','quantity'=>1]],'crafting_jobs'=>[['id'=>'job_pending','recipe_label'=>'Pending','status'=>'completed','outputs'=>[['item_id'=>'test_item','quantity'=>1]]]],'equipped_tools'=>[]]]));
        $service = new ContentDependencyService($dir . '/content', $dir . '/universe-recipes', $dir . '/mining.json', $dir . '/characters');
        $result = $service->forItem('test_item');
        $equal(7, $result['count'], 'All structured definition references, character inventory ownership, and uncollected crafting outputs should be found');
        $assert(count(array_filter($result['dependencies'],static fn(array $d):bool=>$d['type']==='character inventory/ownership'))===1,'Character inventory ownership must be included in dependency analysis.');
        $assert(count(array_filter($result['dependencies'],static fn(array $d):bool=>$d['type']==='pending crafting output'))===1,'Uncollected crafting outputs must prevent their item definition from being deleted.');
        $assert(!$result['can_delete'], 'Referenced item must not be deletable');
        $assert(count(array_filter($result['dependencies'], static fn(array $d): bool => $d['type'] === 'Universe crafting tool requirement')) === 1, 'Universe recipe tool requirement should be found');
        $assert($service->forItem('unreferenced_item')['can_delete'], 'Unreferenced item should be eligible for deletion');
    } finally {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        rmdir($dir);
    }
});

$test('Content item save rejects direct deletion while any persisted definition still references it', static function () use ($assert): void {
    $root = sys_get_temp_dir() . '/core-content-delete-' . bin2hex(random_bytes(5));
    $content = $root . '/config/content'; $recipes = $root . '/storage/data/universe-recipes'; $backups = $root . '/storage/backups';
    mkdir($content, 0770, true); mkdir($recipes, 0770, true);
    try {
        foreach (['items.json','recipes.json','discoveries.json','ship-modules.json','mining.json'] as $file) copy(CORE_ROOT . '/config/content/' . $file, $content . '/' . $file);
        foreach (glob(CORE_ROOT . '/storage/data/universe-recipes/*.json') ?: [] as $file) copy($file, $recipes . '/' . basename($file));
        $itemsDoc=json_decode((string)file_get_contents($content.'/items.json'),true);$itemsDoc['entries']['tech_insights']=$itemsDoc['entries']['refined_alloy'];$itemsDoc['entries']['tech_insights']['label']='Fixture Tech Insights';file_put_contents($content.'/items.json',json_encode($itemsDoc));
        $recipeDoc=json_decode((string)file_get_contents($content.'/recipes.json'),true);$recipeDoc['entries']=['analyze_research'=>['label'=>'Analyze Research','description'=>'Fixture dependency','inputs'=>['tech_insights'=>1],'output'=>['resource'=>'refined_alloy','quantity'=>1]]];file_put_contents($content.'/recipes.json',json_encode($recipeDoc));
        $moduleDoc=json_decode((string)file_get_contents($content.'/ship-modules.json'),true);$moduleDoc['entries']=['survey_scanner'=>['label'=>'Survey Scanner','slot'=>'utility','description'=>'Fixture dependency','inputs'=>['tech_insights'=>1]]];file_put_contents($content.'/ship-modules.json',json_encode($moduleDoc));
        file_put_contents($recipes.'/uni_fixture.json',json_encode(['schema_version'=>1,'revision'=>1,'entries'=>['analyze_research'=>['label'=>'Analyze Research','inputs'=>[['item_id'=>'tech_insights','quantity'=>1]],'outputs'=>[['item_id'=>'refined_alloy','quantity'=>1]]]]]));
        $manager = new ContentManagementService($content, $backups);
        $items = json_decode((string)file_get_contents($content . '/items.json'), true, 512, JSON_THROW_ON_ERROR);
        unset($items['entries']['tech_insights']);
        try {
            $manager->save('items', (int)$items['revision'], $items);
            throw new RuntimeException('Direct item deletion unexpectedly succeeded.');
        } catch (RuntimeException $e) {
            $assert(str_contains($e->getMessage(), 'Cannot delete item tech_insights'), 'Server-side deletion guard should identify the item.');
            $assert(str_contains($e->getMessage(), 'analyze_research') && str_contains($e->getMessage(), 'survey_scanner'), 'Server-side deletion guard should enumerate all dependent definitions.');
        }
    } finally {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        rmdir($root);
    }
});

$test('Content item deletion checks dependencies and blocks unsafe deletion in the Workbench', static function () use ($assert): void {
    $js = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $app = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $html=(string)file_get_contents(CORE_ROOT.'/index.php');
    $assert(str_contains($js, "api/content-dependencies.php") && str_contains($js, "api/content-delete.php"), 'Item deletion must analyze dependencies and call the server-side deletion workflow.');
    foreach(['Delete Item Only','Delete Item and All Dependencies','Disable Item Only'] as $choice) $assert(str_contains($html,$choice), 'Dependency popup is missing action: '.$choice);
    $assert(str_contains($app, "'/api/content/dependencies'") && str_contains($app, "'/api/content/delete'"), 'Dependency analysis and deletion endpoints must be registered.');
});

$test('CORE 0.1.245 Content Management uses paginated entries, immediate persistence, status controls, and lazy recipe item loading', static function () use ($assert): void {
    $html=(string)file_get_contents(CORE_ROOT.'/index.php');
    $js=(string)file_get_contents(CORE_ROOT.'/assets/admin.js');
    $css=(string)file_get_contents(CORE_ROOT.'/assets/admin.css');
    $assert(str_contains($html,'id="contentCatalogSelect"') && str_contains($html,'id="contentEntryTableBody"') && str_contains($html,'id="contentPrevPage"') && str_contains($html,'id="contentNextPage"'), 'Content type selection and paginated entry table must be present.');
    $assert(preg_match('/<button[^>]*id="tab-content"[^>]*data-tab="content"(?![^>]*disabled)[^>]*>/', $html) === 1, 'Global Content Management must remain enabled without selecting a universe.');
    $assert(!str_contains($js, "new Set(['modules', 'characters', 'discoveries', 'content'])") && str_contains($js, 'Game content is global, not universe-owned') && str_contains($js, '    loadContentEditor();'), 'Content Management must load the global JSON catalogs independently of universe selection.');
    $loaderStart = strpos($js, 'async function loadContentEditor()');
    $loaderEnd = strpos($js, 'async function validateContentDraft()', $loaderStart === false ? 0 : $loaderStart);
    $loader = $loaderStart !== false && $loaderEnd !== false ? substr($js, $loaderStart, $loaderEnd - $loaderStart) : '';
    $assert($loader !== '' && str_contains($loader, 'refreshContentEntryList();') && !str_contains($loader, 'api/content/material-categories'), 'Primary content catalog loading must render entries without depending on the unavailable optional material-category endpoint.');
    $assert(str_contains($html,'data-content-subtab="characteristics"') && str_contains($html,'data-content-pane="characteristics"'), 'Item Characteristics Manager must be a separate Content Management subtab.');
    $assert(str_contains($html,'data-content-subtab="materials"') && str_contains($html,'data-content-pane="materials"') && str_contains($js,'materialCategorySaveButton'), 'Material Categories must have a dedicated Workbench manager.');
    $assert(str_contains($js,"v.category==='tool'") && str_contains($js,'material_category_id'), 'Crafting must filter required tools to Tool items and support material-category inputs.');
    $assert(str_contains($js,'const contentPageSize = 50') && str_contains($js,'setContentEntryEnabled') && str_contains($js,'deleteContentEntry'), 'Entry table must paginate 50 records and expose enable/disable/delete actions.');
    $assert(str_contains($js,'persistContentCatalog') && str_contains($js,"select.addEventListener('focus',()=>{if(!pointerRefresh)refreshChoices();})"), 'Entry saves must persist immediately and recipe dropdowns must lazy-load on interaction.');
    $assert(str_contains($js,'item.enabled!==false'), 'Disabled items must be excluded from recipe item dropdown choices.');
    $assert(str_contains($css,'.content-entry-table') && str_contains($css,'.content-pagination'), 'Content Management table and pager styling must be present.');
});

$test('Dependency deletion policies preserve or remove dependants with backups', static function () use ($assert): void {
    $root=sys_get_temp_dir().'/core-delete-policy-'.bin2hex(random_bytes(5));
    $copy=function(string $src,string $dst) use (&$copy):void { if(!is_dir($dst))mkdir($dst,0770,true); foreach(scandir($src) as $name){if($name==='.'||$name==='..')continue;$a=$src.'/'.$name;$b=$dst.'/'.$name;if(is_dir($a))$copy($a,$b);else copy($a,$b);} };
    $remove=function(string $path) use (&$remove):void {if(!is_dir($path)){@unlink($path);return;}foreach(scandir($path) as $name){if($name==='.'||$name==='..')continue;$p=$path.'/'.$name;is_dir($p)?$remove($p):unlink($p);}@rmdir($path);};
    try {
        $copy(CORE_ROOT.'/config/content',$root.'/config/content'); $copy(CORE_ROOT.'/storage/data/universe-recipes',$root.'/storage/data/universe-recipes'); mkdir($root.'/storage/backups/content',0770,true);
        $itemsDoc=json_decode((string)file_get_contents($root.'/config/content/items.json'),true);$itemsDoc['entries']['tech_insights']=$itemsDoc['entries']['refined_alloy'];$itemsDoc['entries']['tech_insights']['label']='Fixture Tech Insights';file_put_contents($root.'/config/content/items.json',json_encode($itemsDoc));
        $recipeDoc=json_decode((string)file_get_contents($root.'/config/content/recipes.json'),true);$recipeDoc['entries']=['analyze_research'=>['label'=>'Analyze Research','description'=>'Fixture dependency','inputs'=>['tech_insights'=>1],'output'=>['resource'=>'refined_alloy','quantity'=>1]]];file_put_contents($root.'/config/content/recipes.json',json_encode($recipeDoc));
        $moduleDoc=json_decode((string)file_get_contents($root.'/config/content/ship-modules.json'),true);$moduleDoc['entries']=['survey_scanner'=>['label'=>'Survey Scanner','slot'=>'utility','description'=>'Fixture dependency','inputs'=>['tech_insights'=>1]]];file_put_contents($root.'/config/content/ship-modules.json',json_encode($moduleDoc));
        file_put_contents($root.'/storage/data/universe-recipes/uni_fixture.json',json_encode(['schema_version'=>1,'revision'=>1,'entries'=>['analyze_research'=>['label'=>'Analyze Research','inputs'=>[['item_id'=>'tech_insights','quantity'=>1]],'outputs'=>[['item_id'=>'refined_alloy','quantity'=>1]]]]]));
        $result=(new \Core\Modules\ContentDeletionService($root))->execute('tech_insights','delete_only');
        $assert($result['status']==='deleted' && $result['dependency_count']===3,'Delete Item Only should remove the item and preserve three dependent definitions.');
        $items=json_decode((string)file_get_contents($root.'/config/content/items.json'),true); $recipes=json_decode((string)file_get_contents($root.'/config/content/recipes.json'),true); $modules=json_decode((string)file_get_contents($root.'/config/content/ship-modules.json'),true);
        $assert(!isset($items['entries']['tech_insights']) && ($recipes['entries']['analyze_research']['enabled']??true)===false && !empty($recipes['entries']['analyze_research']['integrity_issues']),'Dependants should be preserved, disabled and explicitly flagged.');
        $docs=[];foreach(['items'=>'items','recipes'=>'recipes','discoveries'=>'discoveries','ship_modules'=>'ship-modules'] as $key=>$file)$docs[$key]=json_decode((string)file_get_contents($root.'/config/content/'.$file.'.json'),true); \Core\Modules\ContentCatalog::validateDocuments($docs);
        $assert(is_dir($root.'/'.$result['backup_directory']),'Deletion must create a recoverable backup.');
    } finally { $remove($root); }
});

$test('Clean delete removes direct dependent definitions and disable-only preserves the item', static function () use ($assert): void {
    $root=sys_get_temp_dir().'/core-delete-actions-'.bin2hex(random_bytes(5));
    $copy=function(string $src,string $dst) use (&$copy):void {if(!is_dir($dst))mkdir($dst,0770,true);foreach(scandir($src) as $n){if($n==='.'||$n==='..')continue;$a=$src.'/'.$n;$b=$dst.'/'.$n;if(is_dir($a))$copy($a,$b);else copy($a,$b);}};
    $remove=function(string $p) use (&$remove):void {if(!is_dir($p)){@unlink($p);return;}foreach(scandir($p) as $n){if($n==='.'||$n==='..')continue;$q=$p.'/'.$n;is_dir($q)?$remove($q):unlink($q);}@rmdir($p);};
    try {
        $copy(CORE_ROOT.'/config/content',$root.'/config/content');$copy(CORE_ROOT.'/storage/data/universe-recipes',$root.'/storage/data/universe-recipes');mkdir($root.'/storage/data/characters',0770,true);mkdir($root.'/storage/backups/content',0770,true);
        $itemsDoc=json_decode((string)file_get_contents($root.'/config/content/items.json'),true);$itemsDoc['entries']['tech_insights']=$itemsDoc['entries']['refined_alloy'];$itemsDoc['entries']['tech_insights']['label']='Fixture Tech Insights';file_put_contents($root.'/config/content/items.json',json_encode($itemsDoc));
        $recipeDoc=json_decode((string)file_get_contents($root.'/config/content/recipes.json'),true);$recipeDoc['entries']=['analyze_research'=>['label'=>'Analyze Research','description'=>'Fixture dependency','inputs'=>['tech_insights'=>1],'output'=>['resource'=>'refined_alloy','quantity'=>1]]];file_put_contents($root.'/config/content/recipes.json',json_encode($recipeDoc));
        $moduleDoc=json_decode((string)file_get_contents($root.'/config/content/ship-modules.json'),true);$moduleDoc['entries']=['survey_scanner'=>['label'=>'Survey Scanner','slot'=>'utility','description'=>'Fixture dependency','inputs'=>['tech_insights'=>1]]];file_put_contents($root.'/config/content/ship-modules.json',json_encode($moduleDoc));
        file_put_contents($root.'/storage/data/universe-recipes/uni_fixture.json',json_encode(['schema_version'=>1,'revision'=>1,'entries'=>['analyze_research'=>['label'=>'Analyze Research','inputs'=>[['item_id'=>'tech_insights','quantity'=>1]],'outputs'=>[['item_id'=>'refined_alloy','quantity'=>1]]]]]));
        file_put_contents($root.'/storage/data/characters/chr_fixture.json',json_encode(['id'=>'chr_fixture','name'=>'Fixture','revision'=>1,'inventory'=>['resources'=>['tech_insights'=>3],'resource_lots'=>[['item_id'=>'tech_insights','quantity'=>2]],'tools'=>[['instance_id'=>'tool_1','item_id'=>'tech_insights']],'items'=>[['id'=>'crafted-tech','item_id'=>'tech_insights','quantity'=>1]],'equipped_tools'=>['utility'=>'tool_1'],'ledger'=>[['resource'=>'tech_insights','quantity'=>1]]]]));
        $disabled=(new \Core\Modules\ContentDeletionService($root))->execute('tech_insights','disable_only');
        $items=json_decode((string)file_get_contents($root.'/config/content/items.json'),true);$assert($disabled['status']==='disabled' && ($items['entries']['tech_insights']['enabled']??true)===false,'Disable Item Only must preserve and disable the item.');
        // Re-enable in the isolated fixture, then exercise clean deletion.
        $items['entries']['tech_insights']['enabled']=true;file_put_contents($root.'/config/content/items.json',json_encode($items));
        $clean=(new \Core\Modules\ContentDeletionService($root))->execute('tech_insights','delete_with_dependencies');
        $items=json_decode((string)file_get_contents($root.'/config/content/items.json'),true);$recipes=json_decode((string)file_get_contents($root.'/config/content/recipes.json'),true);$modules=json_decode((string)file_get_contents($root.'/config/content/ship-modules.json'),true);
        $assert(!isset($items['entries']['tech_insights']) && !isset($recipes['entries']['analyze_research']) && !isset($modules['entries']['survey_scanner']),'Clean delete must remove the item and all direct dependent global definitions.');
        $universeFiles=glob($root.'/storage/data/universe-recipes/*.json')?:[];$found=false;foreach($universeFiles as $f){$d=json_decode((string)file_get_contents($f),true);if(isset($d['entries']['analyze_research']))$found=true;}
        $assert(!$found && $clean['dependency_count']===4,'Clean delete must remove the retained Universe recipe and character inventory dependencies as well.');
        $character=json_decode((string)file_get_contents($root.'/storage/data/characters/chr_fixture.json'),true);$assert(!isset($character['inventory']['resources']['tech_insights']) && $character['inventory']['resource_lots']===[] && $character['inventory']['tools']===[] && $character['inventory']['items']===[] && $character['inventory']['equipped_tools']===[],'Clean delete must remove operational resource, lot, tool, generic item and equipment references.');$assert(($character['inventory']['ledger'][0]['historical_item_reference']??false)===true,'Historical ledger entries must be retained and marked rather than erased.');
    } finally {$remove($root);}
});

$test('Missing-item integrity repair lists and sanitizes the full downstream recipe chain', static function () use ($assert, $equal): void {
    $root=sys_get_temp_dir().'/core-integrity-chain-'.bin2hex(random_bytes(5));
    foreach(['config/content','storage/data/characters','storage/data/universe-recipes','storage/data/universes','storage/data/universe_modules','storage/backups/content'] as $dir)mkdir($root.'/'.$dir,0770,true);
    $write=static function(string $path,array $doc):void{file_put_contents($path,json_encode($doc,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));};
    $remove=function(string $p) use (&$remove):void{if(!is_dir($p)){@unlink($p);return;}foreach(scandir($p) as $n){if($n==='.'||$n==='..')continue;$q=$p.'/'.$n;is_dir($q)?$remove($q):unlink($q);}@rmdir($p);};
    try {
        $write($root.'/config/content/items.json',['schema_version'=>1,'revision'=>1,'entries'=>['iron_ingot'=>['label'=>'Iron Ingot'],'steel_ingot'=>['label'=>'Steel Ingot']]]);
        $write($root.'/config/content/recipes.json',['schema_version'=>1,'revision'=>1,'entries'=>['smelt_ore'=>['label'=>'Smelt Ore','inputs'=>['raw_ore'=>2],'output'=>['resource'=>'iron_ingot']],'forge_steel'=>['label'=>'Forge Steel','inputs'=>['iron_ingot'=>2],'output'=>['resource'=>'steel_ingot']]]]);
        $write($root.'/config/content/discoveries.json',['schema_version'=>1,'revision'=>1,'entries'=>[]]);
        $write($root.'/config/content/ship-modules.json',['schema_version'=>1,'revision'=>1,'entries'=>['steel_drive'=>['label'=>'Steel Drive','inputs'=>['steel_ingot'=>4]]]]);
        $write($root.'/config/content/mining.json',['schema_version'=>1,'revision'=>1,'resources'=>[]]);
        $write($root.'/storage/data/characters/chr_test.json',['id'=>'chr_test','name'=>'Test','revision'=>1,'inventory'=>['resources'=>['raw_ore'=>3],'resource_lots'=>[['item_id'=>'raw_ore','quantity'=>2]],'tools'=>[],'items'=>[['item_id'=>'raw_ore','quantity'=>1]],'crafting_jobs'=>[['id'=>'pending_job','status'=>'running','outputs'=>[['item_id'=>'raw_ore','quantity'=>1]]]],'equipped_tools'=>[],'ledger'=>[['resource'=>'raw_ore','quantity'=>1]]]]);
        $service=new \Core\Modules\ContentIntegrityRepairService($root);$scan=$service->scan();
        $html=(string)file_get_contents(CORE_ROOT.'/index.php');$js=(string)file_get_contents(CORE_ROOT.'/assets/admin.js');$app=(string)file_get_contents(CORE_ROOT.'/app/Application.php');
        $assert(str_contains($html,'scanOrphanedContentButton') && str_contains($html,'orphanedContentList'),'Workbench must expose the missing-item chain scan and results list.');
        $assert(str_contains($js,'api/content-integrity-orphans.php') && str_contains($js,'api/content-integrity-sanitize.php') && str_contains($js,'SANITIZE MISSING-ITEM CHAIN'),'Workbench must require explicit confirmation before sanitation.');
        $assert(str_contains($app,'/api/content/integrity-orphans') && str_contains($app,'/api/content/integrity-sanitize'),'Server-side scan and sanitation routes must be registered.');
        $equal(1,count($scan['missing_items']),'Exactly one missing item group should be reported.');
        $group=$scan['missing_items'][0];$equal('raw_ore',$group['item_id'],'Missing item ID should be identified.');
        $equal(5,$group['dependency_count'],'Direct, downstream and character inventory dependencies should all be listed.');
        $result=$service->sanitize('raw_ore');$equal(3,$result['deleted_definitions'],'All dependent definitions in the chain should be removed.');$equal(2,$result['deleted_item_count'],'All downstream item records in the chain should be removed.');
        $recipes=json_decode((string)file_get_contents($root.'/config/content/recipes.json'),true);$modules=json_decode((string)file_get_contents($root.'/config/content/ship-modules.json'),true);$items=json_decode((string)file_get_contents($root.'/config/content/items.json'),true);
        $assert($recipes['entries']===[] && $modules['entries']===[],'All direct and downstream recipe/module definitions should be removed.');
        $assert(!isset($items['entries']['iron_ingot'],$items['entries']['steel_ingot']),'Downstream item definitions must be deleted with the broken dependency chain.');
        $character=json_decode((string)file_get_contents($root.'/storage/data/characters/chr_test.json'),true);
        $assert(empty($character['inventory']['resources']) && $character['inventory']['resource_lots']===[] && $character['inventory']['items']===[],'Operational resource lots and generic item references to the missing item should be removed.');
        $assert(($character['inventory']['crafting_jobs'][0]['status']??'')==='failed' && ($character['inventory']['crafting_jobs'][0]['outputs']??[])===[],'Integrity repair must fail an uncollected job whose output item definition was removed.');
        $assert(($character['inventory']['ledger'][0]['historical_item_reference']??false)===true,'Historical ledger references should be retained and marked.');
        $assert(is_dir($root.'/'.$result['backup_directory']),'Sanitation must create a recoverable backup.');
    } finally {$remove($root);}
});

$test('Data integrity scan reports dangling references without mutating source data', static function () use ($assert): void {
    $audit=(new \Core\Modules\DataIntegrityService(CORE_ROOT))->run();
    $assert(isset($audit['counts']['error'],$audit['counts']['warning']) && is_array($audit['findings']),'Integrity audit must return severity counts and findings.');
    $assert(isset($audit['checked_files'],$audit['checks'],$audit['generated_at']),'Integrity audit must report its coverage and timestamp.');
});

$test('Daily maintenance service writes timestamped and latest QA reports', static function () use ($assert): void {
    $root=sys_get_temp_dir().'/core-maintenance-'.bin2hex(random_bytes(5)); mkdir($root.'/storage/logs',0770,true);
    try { $service=new \Core\Modules\MaintenanceService($root,['enabled'=>true,'daily_time'=>'03:00','timezone'=>'UTC']); $report=$service->run(true); $assert(is_file($root.'/storage/logs/maintenance/latest.json'),'Latest maintenance report must be persisted.'); $assert(is_file($root.'/storage/logs/maintenance/'.gmdate('Y-m-d').'.json'),'Daily report must be timestamped by date.'); $assert(isset($report['qa']['findings'],$report['repairs_performed']) && $report['repairs_performed']===0,'Initial maintenance run must be read-only and report its findings.');
        $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));$scheduled=new \Core\Modules\MaintenanceService($root,['enabled'=>true,'daily_time'=>$now->format('H:i'),'timezone'=>'UTC']);$scheduledReport=$scheduled->runIfDue();$assert(is_array($scheduledReport),'Scheduled run should execute after the configured time.');$assert($scheduled->runIfDue()===null,'Daily marker must prevent a second scheduled run on the same date.'); }
    finally { $remove=function(string $p) use (&$remove):void {if(!is_dir($p)){@unlink($p);return;}foreach(scandir($p) as $n){if($n==='.'||$n==='..')continue;$q=$p.'/'.$n;is_dir($q)?$remove($q):unlink($q);}@rmdir($p);};$remove($root); }
});

$test('CORE 0.1.252 validates native SVG icons and self-contained GLB item models', static function () use ($assert): void {
    $service=new \Core\Modules\ItemAssetManagementService(CORE_ROOT,new \Core\Modules\ContentManagementService(CORE_ROOT.'/config/content',CORE_ROOT.'/storage/backups'));
    $reflection=new ReflectionClass($service);
    $svgMethod=$reflection->getMethod('validateSvg'); $svgMethod->setAccessible(true);
    $glbMethod=$reflection->getMethod('validateGlb'); $glbMethod->setAccessible(true);
    $svg='<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 128 128"><path d="M10 10 L100 10 L60 100 Z" fill="#b87333" stroke="#222" stroke-width="2"/></svg>';
    $clean=$svgMethod->invoke($service,$svg);
    $assert(str_contains($clean,'<path') && str_contains($clean,'viewBox="0 0 128 128"'),'Valid SVG vector artwork must be preserved as SVG.');
    $rejected=false; try{$svgMethod->invoke($service,'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');}catch(\Throwable){$rejected=true;}
    $assert($rejected,'SVG scripts must be rejected.');
    $rejected=false; try{$svgMethod->invoke($service,'<svg xmlns="http://www.w3.org/2000/svg"><image href="https://example.com/x.png"/></svg>');}catch(\Throwable){$rejected=true;}
    $assert($rejected,'Embedded raster images and external references must be rejected.');
    $json=json_encode(['asset'=>['version'=>'2.0'],'scene'=>0,'scenes'=>[['nodes'=>[]]]],JSON_THROW_ON_ERROR);$json=str_pad($json,(int)(ceil(strlen($json)/4)*4),' ');
    $chunk=pack('V',strlen($json)).pack('V',0x4E4F534A).$json;$glb='glTF'.pack('V',2).pack('V',12+strlen($chunk)).$chunk;
    $assert($glbMethod->invoke($service,$glb)===$glb,'Valid GLB v2 data must be preserved without conversion.');
    $badJson=json_encode(['asset'=>['version'=>'2.0'],'buffers'=>[['uri'=>'https://example.com/data.bin','byteLength'=>4]]],JSON_THROW_ON_ERROR);$badJson=str_pad($badJson,(int)(ceil(strlen($badJson)/4)*4),' ');
    $badChunk=pack('V',strlen($badJson)).pack('V',0x4E4F534A).$badJson;$badGlb='glTF'.pack('V',2).pack('V',12+strlen($badChunk)).$badChunk;
    $rejected=false;try{$glbMethod->invoke($service,$badGlb);}catch(\Throwable){$rejected=true;}
    $assert($rejected,'GLB external resource URIs must be rejected.');
    $app=(string)file_get_contents(CORE_ROOT.'/app/Application.php');$js=(string)file_get_contents(CORE_ROOT.'/assets/admin.js');
    $assert(str_contains($app,"'/api/content/item-asset/upload'")&&str_contains($app,"'/api/content/item-asset/remove'")&&str_contains($app,"'/api/content/item-asset'"),'Upload, removal, and read routes must be registered.');
    $assert(str_contains($js,'itemIconUploadButton')&&str_contains($js,'itemModelUploadButton')&&str_contains($js,'icon_asset')&&str_contains($js,'model_asset'),'Structured item editor must expose separate SVG and GLB controls.');
});

$test('CORE 0.1.259 item catalog is populated and every item has universal metadata', static function () use ($assert, $equal): void {
    $document = json_decode((string)file_get_contents(CORE_ROOT . '/config/content/items.json'), true, 512, JSON_THROW_ON_ERROR);
    $expectedIds = ['refined_alloy','iron_ore','copper_ore','aluminum_ore','silicate_ore','crystalline_gemstone','radioactive_mineral','raw_wood','mineral_scanner','iron_ingot','mortar_pestle','granite','limestone','marble','sandstone','slate','silicate_powder','reduction_furnace'];
    $actualIds = array_keys($document['entries'] ?? []);
    sort($expectedIds); sort($actualIds);
    $equal($expectedIds, $actualIds, 'The correction must contain the ten active baseline items and seven new definitions.');
    $required = ['tl','ql','cost','weight','durability','creator','owner','created_at'];
    foreach ($document['entries'] as $id => $item) {
        foreach ($required as $field) $assert(array_key_exists($field, $item), 'Item ' . $id . ' is missing universal field ' . $field . '.');
        foreach (['tl','ql','cost'] as $field) $assert(is_numeric($item[$field]) && (float)$item[$field] >= 0, 'Item ' . $id . ' has invalid ' . $field . '.');
        foreach (['weight','durability'] as $field) $assert($item[$field] === null || (is_numeric($item[$field]) && (float)$item[$field] >= 0), 'Item ' . $id . ' has invalid ' . $field . '.');
        $assert(is_string($item['creator']) && is_string($item['owner']) && is_string($item['created_at']) && $item['created_at'] !== '', 'Item ' . $id . ' has invalid ownership or creation metadata.');
    }
    $equal('stone', $document['entries']['granite']['material_category_id'] ?? null, 'Stone resources must retain their material grouping.');
    $equal('tool', $document['entries']['reduction_furnace']['category'] ?? null, 'The primitive reduction furnace must remain a Tool.');
});

$test('CORE 0.1.258 merges item definitions additively and preserves the live catalog', static function () use ($assert, $equal): void {
    $root = sys_get_temp_dir() . '/core-item-migration-' . bin2hex(random_bytes(5));
    mkdir($root . '/config/content/migrations', 0770, true);
    mkdir($root . '/storage/backups/content', 0770, true);
    $catalogPath = $root . '/config/content/items.json';
    $migrationPath = $root . '/config/content/migrations/0.1.258-items.json';
    $original = [
        'schema_version' => 1,
        'content_version' => '0.1.256',
        'revision' => 7,
        'entries' => [
            'administrator_item' => ['label' => 'Administrator Item', 'category' => 'resource', 'description' => 'Keep me.', 'stackable' => true],
            'granite' => ['label' => 'Custom Granite', 'category' => 'resource', 'description' => 'Do not overwrite this administrator edit.', 'stackable' => true],
        ],
    ];
    file_put_contents($catalogPath, json_encode($original, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    $originalBytes = (string)file_get_contents($catalogPath);
    file_put_contents($migrationPath, json_encode(['schema_version' => 1, 'entries' => [
        'granite' => ['label' => 'Granite', 'category' => 'resource', 'description' => 'Migration default.', 'stackable' => true],
        'limestone' => ['label' => 'Limestone', 'category' => 'resource', 'description' => 'New additive entry.', 'stackable' => true],
    ]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    try {
        $service = new \Core\Modules\ItemCatalogMigrationService($root . '/config/content', $migrationPath, $root . '/storage/backups/content');
        $result = $service->apply();
        $assert(($result['changed'] ?? false) === true, 'Migration should add the missing definition.');
        $equal(['limestone'], $result['added'], 'Only missing IDs should be added.');
        $equal(['granite'], $result['preserved_existing'], 'Existing ID collisions must be preserved, not overwritten.');
        $merged = json_decode((string)file_get_contents($catalogPath), true, 512, JSON_THROW_ON_ERROR);
        $equal('Administrator Item', $merged['entries']['administrator_item']['label'], 'Unrelated administrator entries must survive.');
        $equal('Custom Granite', $merged['entries']['granite']['label'], 'Existing item definition must not be overwritten.');
        $equal('Limestone', $merged['entries']['limestone']['label'], 'Missing migration item should be added.');
        $equal(8, $merged['revision'], 'Catalog revision must increment once.');
        $backup = $root . '/storage/backups/content/' . $result['backup_file'];
        $assert(is_file($backup), 'Migration must create a backup before changing the catalog.');
        $equal(hash('sha256', $originalBytes), hash_file('sha256', $backup), 'Backup must exactly match the pre-migration catalog.');
        $again = $service->apply();
        $equal(false, $again['changed'], 'Repeated migration must be idempotent.');
        $equal(8, json_decode((string)file_get_contents($catalogPath), true, 512, JSON_THROW_ON_ERROR)['revision'], 'Repeated migration must not increment the revision.');
    } finally {
        $remove = static function (string $path) use (&$remove): void {
            if (!is_dir($path)) { @unlink($path); return; }
            foreach (scandir($path) as $name) if ($name !== '.' && $name !== '..') { $child = $path . '/' . $name; is_dir($child) ? $remove($child) : @unlink($child); }
            @rmdir($path);
        };
        $remove($root);
    }
});

$test('CORE 0.1.258 update package uses an additive item migration, not an items.json replacement', static function () use ($assert): void {
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $migration = json_decode((string)file_get_contents(CORE_ROOT . '/config/content/migrations/0.1.258-items.json'), true, 512, JSON_THROW_ON_ERROR);
    $assert(str_contains($application, 'ItemCatalogMigrationService') && str_contains($application, 'Additive item catalog migration applied'), 'Application startup must invoke the guarded additive migration.');
    $assert(count($migration['entries'] ?? []) === 7, 'The migration must contain only the seven new item definitions, not a replacement catalog.');
});

$test('CORE 0.1.263 exposes material categories through a direct PHP endpoint wrapper', static function () use ($assert): void {
    $wrapper = (string)file_get_contents(CORE_ROOT . '/api/content-material-categories.php');
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $assert(str_contains($wrapper, "/api/content/material-categories") && str_contains($wrapper, "public/index.php"), 'Material category wrapper must dispatch to the registered application route.');
    $assert(str_contains($application, "/api/content/material-categories") && str_contains($application, 'MaterialCategoryManagementService'), 'Material category application route and service must be registered.');
});

$test('CORE 0.1.263 recipe list loading is independent of item and material-category lookups', static function () use ($assert): void {
    $script = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $start = strpos($script, '    async function loadUniverseRecipes() {');
    $end = strpos($script, '    async function saveUniverseRecipeDocument()', $start === false ? 0 : $start);
    $assert($start !== false && $end !== false, 'Could not locate the universe recipe loader.');
    $loader = substr($script, $start, $end - $start);
    $assert(str_contains($loader, "recipeRequest('GET')"), 'Recipe loader must request the selected universe recipe document.');
    $assert(!str_contains($loader, 'loadRecipeItemEntries') && !str_contains($loader, 'loadRecipeMaterialCategories'), 'Optional item/category requests must not block recipe listing.');
    $assert(str_contains($script, "fetch('api/content-material-categories.php'"), 'Material category UI must use the direct PHP endpoint wrapper.');
});

$test('CORE 0.1.264 administrative inventory grants preserve existing state and enforce revisions', static function () use ($assert, $equal): void {
    $root = sys_get_temp_dir() . '/core-admin-inventory-' . bin2hex(random_bytes(6));
    try {
        $storage = new JsonStorage($root . '/storage');
        $storage->write('universes', 'uni-inventory-test', ['id' => 'uni-inventory-test', 'seed' => 'qa-seed', 'baseline' => ['systems' => []]]);
        $original = [
            'id' => 'chr-inventory-test', 'universe_id' => 'uni-inventory-test', 'name' => 'Inventory QA', 'revision' => 4,
            'inventory' => [
                'resources' => ['iron_ore' => 3],
                'tools' => [['instance_id' => 'starter-tool-1', 'item_id' => 'mineral_scanner', 'label' => 'Mineral Scanner', 'source' => 'starter_equipment']],
                'equipped_tools' => ['surveying' => 'starter-tool-1'],
                'ledger' => [['id' => 'prior-event', 'type' => 'recovery', 'quantity' => 3]],
            ],
            'exploration' => ['explored_systems' => [['system_id' => 'sys-keep']]],
            'lifecycle' => ['enabled' => true, 'locked' => false],
        ];
        $storage->write('characters', 'chr-inventory-test', $original);
        $service = new Core\Modules\Characters\CharacterAdministrationService($storage);
        $result = $service->changeInventory('uni-inventory-test', 'chr-inventory-test', 'mortar_pestle', 1, 'grant', 4);
        $equal(5, $result['character']['revision'], 'Grant increments the character revision once.');
        $equal(2, count($result['character']['inventory']['tools']), 'Grant appends a tool instance without replacing the starter tool.');
        $mortar = $result['character']['inventory']['tools'][1];
        $equal('mortar_pestle', $mortar['item_id'], 'Granted tool references the stable catalog item ID.');
        $equal('Stone Mortar & Pestle', $mortar['label'], 'Granted tool copies the catalog label.');
        $equal(1.0, $mortar['tl'], 'Granted tool copies TL metadata.');
        $equal('Inventory QA', $mortar['owner'], 'Granted tool owner is the character.');
        $equal('prior-event', $result['character']['inventory']['ledger'][0]['id'], 'Existing ledger entries remain intact.');
        $equal('admin_grant', $result['character']['inventory']['ledger'][1]['type'], 'Grant is recorded in the inventory ledger.');
        $equal($original['exploration'], $result['character']['exploration'], 'Unrelated character exploration state is preserved.');
        $mortarInstanceId = $mortar['instance_id'];
        $storage->transact('characters', 'chr-inventory-test', static function (array $character) use ($mortarInstanceId): array {
            $character['inventory']['equipped_tools']['processing'] = $mortarInstanceId;
            return $character;
        });
        $removed = $service->changeInventory('uni-inventory-test', 'chr-inventory-test', 'mortar_pestle', 1, 'remove', 5);
        $equal(1, count($removed['character']['inventory']['tools']), 'Removal deletes only the selected tool instance.');
        $equal('mineral_scanner', $removed['character']['inventory']['tools'][0]['item_id'], 'Existing starter tool remains after removing the granted tool.');
        $equal(['surveying' => 'starter-tool-1'], $removed['character']['inventory']['equipped_tools'], 'Removal clears only the equipped slot that referenced the removed instance.');
        $equal(6, $removed['character']['revision'], 'Removal increments revision once.');
        $equal(3, $removed['character']['inventory']['resources']['iron_ore'], 'Resource counts are untouched by tool operations.');
        $conflictRejected = false;
        try { $service->changeInventory('uni-inventory-test', 'chr-inventory-test', 'mortar_pestle', 1, 'grant', 5); }
        catch (RuntimeException $e) { $conflictRejected = str_contains($e->getMessage(), 'revision conflict'); }
        $assert($conflictRejected, 'Stale inventory updates must be rejected.');
        $crossUniverseRejected = false;
        try { $service->inventory('other-universe', 'chr-inventory-test'); }
        catch (RuntimeException $e) { $crossUniverseRejected = str_contains($e->getMessage(), 'does not exist'); }
        $assert($crossUniverseRejected, 'Inventory reads must remain scoped to an existing managed universe.');
    } finally {
        $remove = static function (string $path) use (&$remove): void {
            if (!is_dir($path)) { @unlink($path); return; }
            foreach (scandir($path) as $name) if ($name !== '.' && $name !== '..') { $child = $path . '/' . $name; is_dir($child) ? $remove($child) : @unlink($child); }
            @rmdir($path);
        };
        $remove($root);
    }
});

$test('CORE 0.1.264 exposes inventory inspection and grant/remove controls in the Characters Workbench', static function () use ($assert): void {
    $view = (string)file_get_contents(CORE_ROOT . '/index.php');
    $script = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $wrapper = (string)file_get_contents(CORE_ROOT . '/api/admin-character-inventory.php');
    foreach (['adminInventoryCharacter', 'adminInventoryItem', 'adminInventoryQuantity', 'adminInventoryGrant', 'adminInventoryRemove', 'adminInventoryContents'] as $id) {
        $assert(str_contains($view, 'id="' . $id . '"'), 'Characters Workbench inventory control is missing: ' . $id);
    }
    foreach (['loadAdminCharacterInventory', 'renderAdminCharacterInventory', 'changeAdminCharacterInventory'] as $function) {
        $assert(str_contains($script, 'function ' . $function) || str_contains($script, 'async function ' . $function), 'Inventory UI function is missing: ' . $function);
    }
    $assert(str_contains($application, '/api/admin/characters/inventory'), 'Universe-scoped inventory API routes are not registered.');
    $assert(str_contains($wrapper, '/api/admin/characters/inventory') && str_contains($wrapper, 'public/index.php'), 'Inventory API wrapper does not dispatch to the application router.');
});

$test('CORE 0.1.264 supports 100 MiB GLB uploads with larger PHP multipart limits and readable errors', static function () use ($assert): void {
    $asset = (string)file_get_contents(CORE_ROOT . '/app/Modules/ItemAssetManagementService.php');
    $htaccess = (string)file_get_contents(CORE_ROOT . '/.htaccess');
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $script = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $assert(str_contains($asset, 'MAX_GLB_BYTES = 104857600'), 'GLB application limit must be 100 MiB.');
    $assert(str_contains($asset, "'100 MiB'"), 'GLB size validation must report its 100 MiB limit.');
    $assert(str_contains($htaccess, 'php_value upload_max_filesize 110M') && str_contains($htaccess, 'php_value post_max_size 115M'), 'Apache mod_php upload and multipart limits must exceed the application limit.');
    $assert(str_contains($application, 'upload_post_limit') && str_contains($application, 'post_max_size'), 'Upload endpoint must report a PHP post_max_size rejection clearly.');
    $assert(str_contains($script, 'non-JSON data') && str_contains($script, 'HTTP ${response.status}'), 'Browser upload handler must surface non-JSON and HTTP upload failures.');
});

$test('CORE 0.1.267 routes World Generation Maintenance API requests through Apache and handles non-JSON failures', static function () use ($assert): void {
    $rules = (string)file_get_contents(CORE_ROOT . '/.htaccess');
    $script = (string)file_get_contents(CORE_ROOT . '/assets/admin.js');
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $assert(str_contains($rules, 'RewriteRule ^api/admin/world-generation/?$ public/index.php [QSA,L]'), 'World Generation Maintenance API route is not rewritten to the application front controller.');
    $assert(str_contains($application, '$this->router->get(\'/api/admin/world-generation\'') && str_contains($application, '$this->router->post(\'/api/admin/world-generation\''), 'World Generation Maintenance GET/POST routes are missing.');
    $assert(str_contains($script, 'readWorldMaintenanceResponse') && str_contains($script, 'non-JSON response (HTTP'), 'World Generation Maintenance client must report non-JSON responses clearly.');
});

$test('CORE 0.1.265 Crafting Window filters recipes by skills and persists input, timer, output, and collection transactions', static function () use ($assert, $equal): void {
    $root = sys_get_temp_dir() . '/core-crafting-window-' . bin2hex(random_bytes(6));
    mkdir($root . '/content', 0770, true); mkdir($root . '/recipes', 0770, true);
    try {
        foreach (['items.json', 'item-categories.json', 'item-characteristics.json', 'material-categories.json', 'workbench-recipes.json'] as $file) copy(CORE_ROOT . '/config/content/' . $file, $root . '/content/' . $file);
        $recipeDoc = [
            'schema_version' => 1, 'universe_id' => 'uni_craftingqa', 'revision' => 1,
            'entries' => [
                'stone_mortar_pestle' => ['label'=>'Stone Mortar & Pestle','inputs'=>[['material_category_id'=>'stone','quantity'=>2]],'outputs'=>[['item_id'=>'mortar_pestle','quantity'=>1]],'required_skills'=>[],'required_tools'=>[],'crafting_time'=>['minutes'=>5]],
                'silicate_powder' => ['label'=>'Silicate Powder','inputs'=>[['item_id'=>'silicate_ore','quantity'=>2]],'outputs'=>[['item_id'=>'silicate_powder','quantity'=>1]],'required_skills'=>[['skill_id'=>'geology','minimum_level'=>1]],'required_tools'=>[['item_id'=>'mortar_pestle','quantity'=>1]],'crafting_time'=>['seconds'=>30]],
            ],
        ];
        file_put_contents($root . '/recipes/uni_craftingqa.json', json_encode($recipeDoc, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $storage = new JsonStorage($root . '/storage');
        $storage->write('universes', 'uni_craftingqa', ['id'=>'uni_craftingqa','lifecycle'=>['enabled'=>true,'locked'=>false]]);
        $storage->write('characters', 'chr_craftingqa', [
            'id'=>'chr_craftingqa','universe_id'=>'uni_craftingqa','active_universe_id'=>'uni_craftingqa','name'=>'Crafting QA','revision'=>1,
            'lifecycle'=>['enabled'=>true,'locked'=>false],
            'skills'=>['entries'=>['geology'=>['level'=>0,'experience'=>0]]],
            'inventory'=>[
                'resources'=>['granite'=>2,'limestone'=>1,'silicate_ore'=>2],
                'resource_lots'=>[
                    ['id'=>'lot_granite','item_id'=>'granite','quantity'=>1,'quality_level'=>1],
                    ['id'=>'lot_limestone','item_id'=>'limestone','quantity'=>1,'quality_level'=>1],
                    ['id'=>'lot_silicate','item_id'=>'silicate_ore','quantity'=>2,'quality_level'=>1],
                ], 'tools'=>[], 'items'=>[], 'ledger'=>[],
            ],
        ]);
        ContentCatalog::withContentRoot($root . '/content', static function () use ($storage, $root, $assert, $equal): void {
            $service = new Core\Modules\Characters\CharacterCraftingWindowService($storage, $root . '/recipes', $root . '/content/workbench-recipes.json');
            $filtered = $service->catalog('uni_craftingqa', 'chr_craftingqa', false);
            $equal(['stone_mortar_pestle'], array_column($filtered['recipes'], 'id'), 'Default recipe list must hide recipes above the character skill level.');
            $equal(300,$filtered['recipes'][0]['duration_seconds'],'The Stone Mortar & Pestle recipe must retain its five-minute crafting duration.');
            $all = $service->catalog('uni_craftingqa', 'chr_craftingqa', true);
            $assert(count($all['recipes']) === 2, 'Show All Skills must include recipes the character cannot yet craft.');
            $silicate = array_values(array_filter($all['recipes'], static fn($row)=>$row['id']==='silicate_powder'))[0] ?? null;
            $assert(is_array($silicate) && $silicate['qualified'] === false && ($silicate['missing_skills'][0]['skill_id']??'')==='geology', 'Show All Skills must identify the missing skill requirement.');
            $started = $service->start('uni_craftingqa','chr_craftingqa','stone_mortar_pestle',[
                ['input_index'=>0,'item_id'=>'granite','source_id'=>'resource-lot:lot_granite','quantity'=>1],
                ['input_index'=>0,'item_id'=>'granite','source_id'=>'resource-total:granite','quantity'=>1],
            ],1);
            $equal('running',$started['job']['status'],'The five-minute Stone Mortar & Pestle recipe must persist as a timed job.');
            $equal(2,$started['character']['revision'],'Starting crafting must increment the character revision.');
            $assert(count($started['character']['inventory']['tools'])===0,'Crafted output must not enter inventory before the player collects it.');
            $assert(($started['character']['inventory']['resources']['granite']??-1)===0 && ($started['character']['inventory']['resources']['limestone']??-1)===1,'The selected resource lot and untracked resource stack must be consumed exactly once.');
            $storage->transact('characters','chr_craftingqa',static function(array $record):array{foreach($record['inventory']['crafting_jobs'] as $index=>$job)if(($job['recipe_id']??'')==='stone_mortar_pestle')$record['inventory']['crafting_jobs'][$index]['completes_at_epoch']=time()-1;return $record;});
            $firstStatus=$service->status('uni_craftingqa','chr_craftingqa');
            $equal('completed',$firstStatus['job']['status'],'The five-minute job must become completed after its persisted deadline.');
            $collected = $service->collect('uni_craftingqa','chr_craftingqa',$started['job']['id'],$firstStatus['character_revision']);
            $equal(1,count($collected['character']['inventory']['tools']),'Collecting the output must create one tool instance.');
            $equal('mortar_pestle',$collected['character']['inventory']['tools'][0]['item_id'],'Crafted tool must use the stable item catalogue ID.');
            $equal(4,$collected['character']['revision'],'Collecting output must increment the character revision.');
            $duplicateRejected=false;try{$service->collect('uni_craftingqa','chr_craftingqa',$started['job']['id'],4);}catch(RuntimeException $e){$duplicateRejected=str_contains($e->getMessage(),'already been moved');}
            $assert($duplicateRejected,'A crafting output must not be collected twice.');
            $skillRejected=false;try{$service->start('uni_craftingqa','chr_craftingqa','silicate_powder',[['input_index'=>0,'item_id'=>'silicate_ore','source_id'=>'resource-lot:lot_silicate','quantity'=>2]],4);}catch(RuntimeException $e){$skillRejected=str_contains($e->getMessage(),'Requires Geology level 1');}
            $assert($skillRejected,'Server must enforce recipe skill requirements even if the client submits the request directly.');
            $storage->transact('characters','chr_craftingqa',static function(array $record):array{$record['skills']['entries']['geology']['level']=1;$record['revision']++;return $record;});
            $running = $service->start('uni_craftingqa','chr_craftingqa','silicate_powder',[['input_index'=>0,'item_id'=>'silicate_ore','source_id'=>'resource-lot:lot_silicate','quantity'=>2]],5);
            $equal('running',$running['job']['status'],'A timed recipe must persist as a running job.');
            $storage->transact('characters','chr_craftingqa',static function(array $record):array{foreach($record['inventory']['crafting_jobs'] as $index=>$job)if(($job['status']??'')==='running')$record['inventory']['crafting_jobs'][$index]['completes_at_epoch']=time()-1;return $record;});
            $status=$service->status('uni_craftingqa','chr_craftingqa');
            $equal('completed',$status['job']['status'],'A persisted job must become completed when its timer expires, including after a reload.');
            $completed=$service->collect('uni_craftingqa','chr_craftingqa',$status['job']['id'],$status['character_revision']);
            $assert(count($completed['character']['inventory']['items'])===1 && $completed['character']['inventory']['items'][0]['item_id']==='silicate_powder','Non-tool crafted output must be added to the character item inventory.');
        });
    } finally {
        $remove = static function (string $path) use (&$remove): void { if (!is_dir($path)) { @unlink($path); return; } foreach (scandir($path) as $name) if ($name !== '.' && $name !== '..') { $child=$path.'/'.$name; is_dir($child)?$remove($child):@unlink($child); } @rmdir($path); };
        $remove($root);
    }
});

$test('CORE 0.1.265 connects the Crafting Window to the shared gameplay windows, inventory drag-and-drop, and persistent player APIs', static function () use ($assert): void {
    $world=(string)file_get_contents(CORE_ROOT.'/player/world.js');
    $css=(string)file_get_contents(CORE_ROOT.'/player/world.css');
    $application=(string)file_get_contents(CORE_ROOT.'/app/Application.php');
    $security=(string)file_get_contents(CORE_ROOT.'/app/Http/PlayerApiSecurity.php');
    foreach (["createGameplayWindow('crafting'", "toggleGameplayWindow('crafting', showCrafting)", "key === 'r'", 'data-crafting-show-all', 'data-crafting-input-slot', 'application/x-core-inventory-item', 'application/x-core-crafting-output', 'data-crafting-move-output', 'data-crafting-collect', 'crafting-start.php', 'crafting-status.php', 'crafting-collect.php'] as $needle) $assert(str_contains($world,$needle),'Crafting Window interaction is missing '.$needle.'.');
    $assert(str_contains($world,"key === 'k') toggleGameplayWindow('skills', showSkills)"),'The existing K shortcut must remain assigned to Skills.');
    $assert(str_contains($world,'<dt>R</dt><dd>Toggle Crafting window</dd>') && str_contains($world,'data-menu="crafting"'),'The R shortcut and Game Menu Crafting entry must be discoverable in-game.');
    $assert(str_contains($application,"'/api/characters/crafting-window/start'") && str_contains($application,"'/api/characters/crafting-window/collect'"),'Persistent crafting start and collection routes must be registered.');
    $assert(str_contains($security,"'/api/characters/crafting-window/start'") && str_contains($security,"'/api/characters/crafting-window/collect'"),'Crafting mutation routes must be covered by character ownership and CSRF security.');
    $assert(str_contains($css,'.world-crafting-action-ring') && str_contains($css,'conic-gradient') && str_contains($css,'.world-crafting-output-ready'),'Crafting progress ring and output box must have dedicated styling.');
});

$test('CORE 0.1.265 blocks item deletion while an uncollected crafting job still produces that item', static function () use ($assert): void {
    $root=sys_get_temp_dir().'/core-crafting-delete-guard-'.bin2hex(random_bytes(5));
    $copy=function(string $src,string $dst) use (&$copy):void {if(!is_dir($dst))mkdir($dst,0770,true);foreach(scandir($src) as $name){if($name==='.'||$name==='..')continue;$from=$src.'/'.$name;$to=$dst.'/'.$name;if(is_dir($from))$copy($from,$to);else copy($from,$to);}};
    $remove=function(string $path) use (&$remove):void {if(!is_dir($path)){@unlink($path);return;}foreach(scandir($path) as $name){if($name==='.'||$name==='..')continue;$child=$path.'/'.$name;is_dir($child)?$remove($child):@unlink($child);}@rmdir($path);};
    try {
        $copy(CORE_ROOT.'/config/content',$root.'/config/content');mkdir($root.'/storage/data/characters',0770,true);mkdir($root.'/storage/data/universe-recipes',0770,true);
        $items=json_decode((string)file_get_contents($root.'/config/content/items.json'),true);$items['entries']['pending_output_item']=$items['entries']['refined_alloy'];$items['entries']['pending_output_item']['label']='Pending Output Item';file_put_contents($root.'/config/content/items.json',json_encode($items));
        file_put_contents($root.'/storage/data/characters/chr_pending.json',json_encode(['id'=>'chr_pending','name'=>'Pending QA','inventory'=>['crafting_jobs'=>[['id'=>'job_pending','recipe_label'=>'Pending recipe','status'=>'completed','outputs'=>[['item_id'=>'pending_output_item','quantity'=>1]],'collected_at'=>null]]]]));
        $rejected=false;try{(new Core\Modules\ContentDeletionService($root))->execute('pending_output_item','delete_with_dependencies');}catch(RuntimeException $e){$rejected=str_contains($e->getMessage(),'uncollected crafting job');}
        $assert($rejected,'Content deletion must refuse to orphan a pending crafted output.');
        $after=json_decode((string)file_get_contents($root.'/config/content/items.json'),true);$character=json_decode((string)file_get_contents($root.'/storage/data/characters/chr_pending.json'),true);
        $assert(isset($after['entries']['pending_output_item']) && ($character['inventory']['crafting_jobs'][0]['outputs'][0]['item_id']??'')==='pending_output_item','Rejected deletion must preserve both the item definition and pending output record.');
    } finally {$remove($root);}
});

$test('CORE 0.1.269 initializes server-authoritative development sessions at their selected world spawn', static function () use ($assert): void {
    $room = (string)file_get_contents(CORE_ROOT . '/multiplayer/src/rooms/UniverseRoom.ts');
    $assert(str_contains($room, 'player.authMode !== "php" && player.authMode !== "development"'), 'Verified PHP and explicitly authorized development sessions must both be allowed to initialize their position.');
    $assert(str_contains($room, 'if (player.positionInitialized && candidate.reason !== "flight-landing") return;'), 'Initial position must remain one-time, with only the existing flight-landing exception.');
    $assert(str_contains($room, 'Math.abs(x) > 100000 || Math.abs(z) > 100000'), 'Client position initialization must retain finite coordinate bounds.');
});

$test('CORE 0.1.269 uses one rendered-surface support datum for spawn, movement, multiplayer projection, and altitude', static function () use ($assert): void {
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $assert(str_contains($environment, 'const SURFACE_SUPPORT_OFFSET_KM = 0.025;'), 'The terrain mesh support offset must be centralized.');
    $assert(str_contains($environment, 'surfaceAtNormal(radial).elevation + SURFACE_SUPPORT_OFFSET_KM'), 'Multiplayer transforms must project to the rendered surface datum.');
    $assert(str_contains($environment, 'sampleRenderedGround(analyticPosition)'), 'Local movement must use the rendered mesh surface when available, with an analytic fallback.');
    $assert(str_contains($environment, 'surface.elevation + SURFACE_SUPPORT_OFFSET_KM); },'), 'Initial spawn must use the same rendered-surface datum.');
    $assert(str_contains($environment, 'surfaceAtNormal(normal, true).elevation + SURFACE_SUPPORT_OFFSET_KM'), 'Altitude must measure clearance from the rendered surface datum.');
});

$test('Exotic-atmosphere worlds do not receive ordinary green grass that conflicts with the planetary mineral palette', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'atmosphere >= 10'), 'Exotic atmosphere codes must suppress ordinary terrestrial grass on the close-range surface.');
    $assert(str_contains($world, 'buildWorldMap()') && str_contains($world, 'surface.color'), 'The global map must continue using the shared planetary surface colour sampler.');
});

$test('Local avatar movement samples the rendered terrain mesh for exact ground support', static function () use ($assert): void {
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($environment, 'localPatchScene.pickWithRay'), 'The local terrain must expose a ray-pick path for its actual rendered triangles.');
    $assert(str_contains($environment, 'patch.isPickable = true;'), 'The detailed terrain mesh must be pickable for ground support.');
    $assert(str_contains($world, 'CORE_PLANETARY_ENVIRONMENT.moveOnSurface(groundPosition, direction, (running ? speedRun : speedWalk) * movementDeltaKm, true)'), 'Local avatar movement must request rendered-mesh ground support using metres-per-second converted to kilometres.');
    $assert(str_contains($world, 'getRenderedSurfacePosition(window.CORE_PLANETARY_ENVIRONMENT.fromLocalCoordinates(authoritativeTransform.x, authoritativeTransform.z))'), 'Server-authoritative avatar interpolation must also resolve against the rendered terrain mesh.');
});

$test('CORE 0.1.269 blends procedural landform transitions and bounds generated relief', static function () use ($assert): void {
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $assert(str_contains($environment, 'const hillBlend = smooth(clamp((normalizedLand - hillThreshold) / 0.18, 0, 1));'), 'Plains-to-hills elevation must transition smoothly.');
    $assert(str_contains($environment, 'smooth(clamp((normalizedLand - mountainThreshold) / 0.14, 0, 1)),') && str_contains($environment, 'mountainPotential * 0.82'), 'Hills-to-mountains elevation must transition smoothly.');
    $assert(str_contains($environment, 'clamp(elevation * reliefExaggeration, -0.35, 12.0)'), 'Generated relief must be capped to prevent extreme vertical spikes.');
    $assert(str_contains($environment, "const detailStrength = terrain === 'mountains' ? 3.0 : (terrain === 'hills' ? 2.1 : 1.15);"), 'Fine local relief must remain subordinate to broad landforms instead of creating needle-like peaks.');
    $assert(str_contains($environment, 'elevation += modificationElevation(normal);'), 'Authored terrain modifications must remain applied outside the generated-relief cap.');
});


$test('CORE 0.1.275 exposes universal inventory context actions, organization controls, and revision-checked stacking', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $service = (string)file_get_contents(CORE_ROOT . '/app/Modules/Characters/CharacterInventoryService.php');
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $assert(str_contains($world, 'openInventoryContextMenu(item, event.clientX, event.clientY)') && str_contains($world, 'data-inventory-context-details>Item Info'), 'Every inventory item must open a context menu with Item Info.');
    $assert(str_contains($world, 'data-inventory-stack') && str_contains($world, 'data-inventory-sort') && str_contains($world, 'sortInventoryView'), 'Inventory Stack Items and Sort controls must be wired.');
    $assert(str_contains($world, 'openCraftingForTool(clickedItem)'), 'Clicking a tool must open Crafting with the selected tool context.');
    $assert(str_contains($service, 'Character revision conflict') && str_contains($service, 'UniverseLifecycleGuard::assertCanPerformGameplayAction'), 'Stacking must enforce character revision and universe lifecycle guards.');
    $assert(str_contains($application, '/api/characters/inventory/stack'), 'The inventory stack transaction must be exposed through the player API.');
});

$test('CORE 0.1.274 applies the SVG-thumbnail and GLB-inspection asset priority consistently to every item', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    $assert(str_contains($world, 'function itemModelSource(itemId, definition = {}, item = {})'), 'Item model selection must be resolved from the current Content Management definition.');
    $assert(str_contains($world, "definition?.model_asset") && str_contains($world, "kind: 'uploaded'") && str_contains($world, '/api/content-item-asset.php?item_id='), 'Uploaded GLB assets must be fetched through the stable item asset endpoint.');
    $assert(str_contains($world, "const detailArtwork = detailIcon || genericIcon") && str_contains($world, 'itemIconMarkup(item.item_id'), 'Inventory and item inspection must prefer SVG thumbnails and retain a generic fallback when no SVG exists.');
    $assert(str_contains($world, 'activeItemModelSource = modelSource') && str_contains($world, 'if (modelSource) requestAnimationFrame'), 'GLB inspection previews must be available for any item with a model, not only the Mineral Scanner.');
    $assert(str_contains($world, "if (modelSource.kind === 'uploaded')") && str_contains($world, "'.glb'"), 'Uploaded GLB binary data must be loaded through Babylon with the GLB loader explicitly selected.');
    $assert(str_contains($css, '.world-item-detail-generic-icon'), 'Items without an SVG must retain a styled generic inspection icon.');
});


$test('CORE 0.1.276 exposes revision-checked Skills management and migrates Iron Ingot to Smithing 0', static function () use ($assert): void {
    $root = sys_get_temp_dir() . '/core-skills-' . bin2hex(random_bytes(5));
    $content = $root . '/content'; $recipes = $root . '/recipes'; $characters = $root . '/characters'; $backups = $root . '/backups';
    foreach ([$content,$recipes,$characters,$backups] as $dir) if (!mkdir($dir,0770,true) && !is_dir($dir)) throw new RuntimeException('Could not create test fixture directory.');
    $skills = ['schema_version'=>1,'content_version'=>'0.1.0','experience_per_level'=>100,'entries'=>[
        'geology'=>['label'=>'Geology','description'=>'Study rocks.','category'=>'Science','governing_attribute'=>'intelligence','max_level'=>5]
    ]];
    file_put_contents($content.'/skills.json',json_encode($skills,JSON_PRETTY_PRINT));
    $recipeDoc=['schema_version'=>1,'universe_id'=>'uni_test','revision'=>4,'entries'=>[
        'iron_ingot'=>['label'=>'Iron Ingot','inputs'=>[['item_id'=>'iron_ore','quantity'=>2]],'outputs'=>[['item_id'=>'iron_ingot','quantity'=>1]],'required_skills'=>[['skill_id'=>'geology','minimum_level'=>1]],'required_tools'=>[['item_id'=>'reduction_furnace','quantity'=>1]]],
        'unrelated_recipe'=>['label'=>'Unrelated','required_skills'=>[['skill_id'=>'geology','minimum_level'=>1]]]
    ]];
    file_put_contents($recipes.'/uni_test.json',json_encode($recipeDoc,JSON_PRETTY_PRINT));
    $manager = new \Core\Modules\Skills\SkillCatalogManagementService($content.'/skills.json',$backups,$recipes,$characters);
    $migration = $manager->applyBaselineMigrations();
    $doc=$manager->load();
    $savedRecipe=json_decode((string)file_get_contents($recipes.'/uni_test.json'),true);
    $assert(($migration['smithing_added']??false)===true && isset($doc['entries']['smithing']), 'Smithing must be added without replacing existing skill definitions.');
    $assert(($doc['entries']['smithing']['click_behavior']??'')==='open_window' && ($doc['entries']['smithing']['click_target']??'')==='crafting', 'Smithing must default to opening Crafting through editable skill click behavior.');
    $assert(($doc['entries']['geology']['click_behavior']??'')==='execute_action' && ($doc['entries']['geology']['click_action']??'')==='resources.analysis.open', 'Geology must retain its existing registered resource-analysis action through the configurable skill behavior.');
    $assert(($savedRecipe['entries']['iron_ingot']['required_skills'][0]??[])===['skill_id'=>'smithing','minimum_level'=>0], 'Iron Ingot must require Smithing level 0.');
    $assert(($savedRecipe['entries']['unrelated_recipe']['required_skills'][0]['skill_id']??'')==='geology', 'Unrelated recipes must remain unchanged.');
    $assert((int)$savedRecipe['revision']===5 && count(glob($backups.'/universe-recipes/*.json')?:[])===1, 'Recipe migration must increment revision and preserve a backup.');
    $before=$doc['revision'];
    $doc['entries']['smithing']['description']='Process and shape metals.';
    $saved=$manager->save($before,$doc['entries'],$doc['experience_per_level']);
    $assert($saved['revision']===$before+1 && is_file($backups.'/'.$saved['backup_file']), 'Skill saves must be revision-checked and backed up.');
    $blocked=false;
    try { $manager->save($saved['revision'],array_diff_key($doc['entries'],['smithing'=>true]),$doc['experience_per_level']); }
    catch (RuntimeException $e) { $blocked=str_contains($e->getMessage(),'Cannot delete skill smithing'); }
    $assert($blocked, 'Referenced skills must not be deletable.');
    $crafting=(string)file_get_contents(CORE_ROOT.'/app/Modules/Characters/CharacterCraftingWindowService.php');
    $assert(str_contains($crafting,'max(0, (int)('), 'Crafting must accept a level-zero skill requirement.');
    $html=(string)file_get_contents(CORE_ROOT.'/index.php'); $js=(string)file_get_contents(CORE_ROOT.'/assets/admin.js');
    $assert(str_contains($html,'data-content-subtab="skills"') && str_contains($html,'id="skillManager"'), 'Content Management must expose the Skills tab.');
    $assert(str_contains($js,"api/content-skills.php") && str_contains($js,"target==='skills'"), 'Skills tab must load and save through its API.');
    $assert(str_contains($html,'id="skillClickBehavior"') && str_contains($html,'id="skillClickTarget"') && str_contains($html,'id="skillClickAction"'), 'Skill definitions must expose configurable click behavior, window target, and registered action.');
    $world=(string)file_get_contents(CORE_ROOT.'/player/world.js');
    $assert(str_contains($world,'runSkillClickBehavior(') && str_contains($world,'data-skill-click-behavior=') && str_contains($world,"if (target === 'crafting') { showCrafting(); return; }"), 'Skill icon clicks must dispatch through the configured behavior instead of hardcoded skill IDs.');
    $world=(string)file_get_contents(CORE_ROOT.'/player/world.js');
    $assert(str_contains($world,"row.disabled ? ' (disabled)'"), 'Crafting must explain when a recipe skill is disabled.');
    $remove=function($dir)use(&$remove){foreach(glob($dir.'/*')?:[] as $file){if(is_dir($file))$remove($file);else @unlink($file);}@rmdir($dir);};
    $remove($root);
});

$test('CORE 0.1.277 displays a dedicated Smithing icon in the Character Skills window', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $css = (string)file_get_contents(CORE_ROOT . '/player/world.css');
    $assert(str_contains($world, "if (icon === 'hammer')"), 'Smithing must have a dedicated hammer-and-anvil icon.');
    $assert(str_contains($world, 'normalizedSkillIdentifiers(skill)') && str_contains($world, "identifiers.some(skillId => skillId === 'smithing' || skillId === 'smithing_skill')"), 'Smithing must be identified from its normalized ID or name.');
    $assert(str_contains($world, 'world-skill-passive-icon-smithing') && str_contains($world, 'data-skill-id="${escapeHtml(skillId)}"') && str_contains($world, 'draggable="true"'), 'Smithing must render as an accessible draggable skill icon.');
    $assert(str_contains($css, '.world-skill-passive-icon-smithing{') && str_contains($css, '.world-skill-action-icon svg'), 'Smithing must retain explicit visible icon styling in the Skills window.');
});

$test('CORE 0.1.278 applies Survey and Extraction UI corrections (carried forward in 0.1.279)', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $version = require CORE_ROOT . '/config/version.php';
    $assert(is_string($version) && preg_match('/^0\.1\.\d+$/', $version) === 1, 'Application version must come from the centralized release configuration.');
    $assert(str_contains($world, "createGameplayWindow('mining', 'Survey'") && str_contains($world, 'data-menu="mining">Survey</button>'), 'Survey window and menu title must be simply Survey.');
    $assert(!str_contains($world, 'data-extract-here') && !str_contains($world, '>Extract Here</button>'), 'Survey window must not render the Extract Here button.');
    $assert(str_contains($world, "if (actionId === 'planetary.mining.open') { showExtraction(); return; }") && str_contains($world, "label: 'Open Extraction'"), 'Mining skill action must open the Extraction window.');
    $assert(str_contains($world, "if (actionId === 'planetary.survey.open') { showMining(); return; }") && str_contains($world, 'async function showExtraction()'), 'Surveying must remain separately accessible and Extraction must load its own status when needed.');
    $assert(str_contains($world, "identifiers.some(skillId => skillId === 'smithing' || skillId === 'smithing_skill')") && str_contains($world, "if (icon === 'hammer')"), 'Smithing icon must remain present.');
});


$test('CORE 0.1.282 makes every skill draggable to the persistent Hotbar', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'button[data-skill-id][draggable="true"]'), 'Every skill icon must be a draggable button identified by its stable skill ID.');
    $assert(str_contains($world, "setData('application/x-core-skill', payload)") && str_contains($world, "setData('text/plain', payload)"), 'Skill drag must publish the generic CORE skill payload and plain-text fallback.');
    $assert(str_contains($world, 'data-skill-id="${escapeHtml(skillId)}"') && str_contains($world, 'const actionButton = `<button type="button"'), 'Actionable and passive skills must use the same draggable icon markup.');
    $assert(str_contains($world, "value.startsWith('skill:')") && str_contains($world, 'hotbarSkill(value)'), 'Hotbar must accept and resolve passive skill references as well as actionable skills.');
    $assert(str_contains($world, 'data-hotbar-value="${escapeHtml(value)}"') && str_contains($world, 'entry?.action'), 'Hotbar must persist skill identity while only executing skills that have a real action.');
    $assert(str_contains($world, "getData('application/x-core-skill')") && str_contains($world, 'handleHotbarDrop(Number(slot.dataset.hotbarSlot), skillPayload || legacyAction || fallback)'), 'Drop handling must accept generic skill payloads and retain legacy action compatibility.');
});

$test('CORE 0.1.284 Hotbar skill clicks use the configured skill behavior', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'async function runHotbarSkillClick(skillId)'), 'Hotbar must have a dedicated dispatcher for skill references.');
    $assert(str_contains($world, 'await ensureSkillCatalogLoaded()') && str_contains($world, "playerApiGet('character-skills.php', { character_id: boot.character.id })"), 'Hotbar must load skill definitions when clicked before the Skills window has populated the catalog.');
    $assert(str_contains($world, "runSkillClickBehavior(id, behavior, target, actionId)"), 'Hotbar dispatch must use the same configured click-behavior handler as the Skills window.');
    $assert(str_contains($world, "if (value.startsWith('skill:'))") && str_contains($world, 'runHotbarSkillClick(skill.id)'), 'Clicking a Hotbar skill reference must invoke its configured behavior rather than requiring a registered action.');
    $assert(str_contains($world, 'if (entry?.action) runSkillAction(entry.action.id)'), 'Legacy registered Hotbar action entries must remain supported.');
});

$test('CORE 0.1.279 consolidates compatible inventory item stacks transactionally', static function () use ($assert, $equal): void {
    $root = sys_get_temp_dir() . '/core-inventory-stack-' . bin2hex(random_bytes(5));
    $storage = new JsonStorage($root);
    $storage->write('universes', 'uni_stack_test', ['id' => 'uni_stack_test', 'lifecycle' => ['enabled' => true, 'locked' => false]]);
    $shared = ['item_id' => 'slate', 'quality_level' => 10, 'owner' => 'character', 'creator' => 'survey', 'created_at' => '2026-11-30T00:00:00Z'];
    $character = [
        'id' => 'chr_stack_test', 'universe_id' => 'uni_stack_test', 'revision' => 7,
        'lifecycle' => ['enabled' => true, 'locked' => false],
        'inventory' => [
            'items' => [
                ['id' => 'stack-a', 'instance_id' => 'stack-a', 'quantity' => 95] + $shared,
                ['id' => 'stack-b', 'instance_id' => 'stack-b', 'quantity' => 10] + $shared,
                ['id' => 'stack-c', 'instance_id' => 'stack-c', 'quantity' => 2] + $shared,
                ['id' => 'stack-d', 'instance_id' => 'stack-d', 'quantity' => 3] + $shared,
                ['id' => 'stack-e', 'instance_id' => 'stack-e', 'quantity' => 2] + array_replace($shared, ['quality_level' => 11]),
            ],
            'resources' => ['slate' => 107],
            'resource_lots' => [
                ['id' => 'lot-a', 'item_id' => 'slate', 'quantity' => 4, 'quality_level' => 10, 'quality_discovered' => false, 'spawn_id' => 'spawn-a', 'spawn_cycle_id' => 'cycle-a', 'world_id' => 'world-a', 'characteristics' => ['hardness' => 3], 'recorded_at' => '2026-11-29T10:00:00Z'],
                ['id' => 'lot-b', 'item_id' => 'slate', 'quantity' => 3, 'quality_level' => 10, 'quality_discovered' => false, 'spawn_id' => 'spawn-a', 'spawn_cycle_id' => 'cycle-a', 'world_id' => 'world-a', 'characteristics' => ['hardness' => 3], 'recorded_at' => '2026-11-29T11:00:00Z'],
                ['id' => 'lot-c', 'item_id' => 'slate', 'quantity' => 2, 'quality_level' => 11, 'quality_discovered' => false, 'spawn_id' => 'spawn-a', 'spawn_cycle_id' => 'cycle-a', 'world_id' => 'world-a', 'characteristics' => ['hardness' => 3], 'recorded_at' => '2026-11-29T12:00:00Z'],
            ],
            'tools' => [['instance_id' => 'tool-a', 'item_id' => 'mineral_scanner', 'durability' => 80]],
            'equipped_tools' => ['scanner' => 'tool-a'],
        ],
    ];
    $storage->write('characters', 'chr_stack_test', $character);
    $service = new \Core\Modules\Characters\CharacterInventoryService($storage);
    $result = $service->stack('uni_stack_test', 'chr_stack_test', 7);
    $equal(12, $result['stack']['merged_units'], 'Moved units from item stacks and compatible resource lots should be counted.');
    $equal(3, $result['stack']['merged_stacks'], 'Fully absorbed item and resource source stacks should be counted.');
    $equal(8, $result['character_revision'], 'A successful stack operation must increment character revision once.');
    $rows = $result['character']['inventory']['items'];
    $equal(3, count($rows), 'Compatible stacks should consolidate while a different QL remains separate.');
    $equal(99, $rows[0]['quantity'], 'The destination stack must respect the default maximum stack size.');
    $equal(11, $rows[1]['quantity'], 'Overflow must remain in a second stack instead of being discarded.');
    $equal(11, $rows[2]['quality_level'], 'Different quality lots must not be combined.');
    $equal('stack-a', $rows[0]['id'], 'The destination item identity must be preserved.');
    $equal(2, count($result['character']['inventory']['resource_lots']), 'Matching harvested lots should consolidate while a different QL remains separate.');
    $equal(7, $result['character']['inventory']['resource_lots'][0]['quantity'], 'Compatible harvested lots should combine their quantity.');
    $equal(2, count($result['character']['inventory']['resource_lots'][0]['source_lots']), 'Every original harvested lot must remain in the consolidated lot provenance.');
    $equal('tool-a', $result['character']['inventory']['tools'][0]['instance_id'], 'Individual tool instances must remain untouched.');
    $equal(107, $result['character']['inventory']['resources']['slate'], 'Resource totals must not be altered by display-stack consolidation.');
    $crafting = (new ReflectionClass(\Core\Modules\Characters\CharacterCraftingWindowService::class))->newInstanceWithoutConstructor();
    $consume = new ReflectionMethod(\Core\Modules\Characters\CharacterCraftingWindowService::class, 'consumeInventorySource');
    $inventoryAfterConsume = $result['character']['inventory'];
    $consumeArgs = [&$inventoryAfterConsume, 'resource-lot:lot-a', 'slate', 2];
    $consume->invokeArgs($crafting, $consumeArgs);
    $equal(5, $inventoryAfterConsume['resource_lots'][0]['quantity'], 'Crafting consumption must decrement the consolidated lot quantity.');
    $equal(5, array_sum(array_column($inventoryAfterConsume['resource_lots'][0]['source_lots'], 'quantity')), 'Crafting consumption must also decrement retained source provenance.');

    $noOp = $service->stack('uni_stack_test', 'chr_stack_test', 8);
    $assert($noOp['stack']['changed'] === false, 'A second stack operation with no compatible pairs must report a no-op.');
    $equal(8, $noOp['character_revision'], 'A no-op must not increment character revision.');
    $conflict = false;
    try { $service->stack('uni_stack_test', 'chr_stack_test', 7); }
    catch (RuntimeException $e) { $conflict = str_contains($e->getMessage(), 'revision conflict'); }
    $assert($conflict, 'Stale inventory revisions must be rejected.');

    $remove = static function (string $directory) use (&$remove): void {
        foreach (glob($directory . '/*') ?: [] as $path) { if (is_dir($path)) $remove($path); else @unlink($path); }
        @rmdir($directory);
    };
    $remove($root);
});

$test('CORE 0.1.279 wires the inventory stack API through authenticated routing', static function () use ($assert): void {
    $route = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $security = (string)file_get_contents(CORE_ROOT . '/app/Http/PlayerApiSecurity.php');
    $wrapper = (string)file_get_contents(CORE_ROOT . '/api/character-inventory-stack.php');
    $service = (string)file_get_contents(CORE_ROOT . '/app/Modules/Characters/CharacterInventoryService.php');
    $module = (string)file_get_contents(CORE_ROOT . '/app/Modules/Characters/CharacterModule.php');
    $assert(str_contains($route, "post('/api/characters/inventory/stack'") && str_contains($security, "'/api/characters/inventory/stack'"), 'Inventory stack route must be registered and protected by character ownership checks.');
    $assert(str_contains($module, 'set(\'character.inventory\', new CharacterInventoryService($storage))') && str_contains($route, "get('character.inventory')"), 'The inventory stack service must be registered by the Characters module and resolved by the application.');
    $assert(str_contains($route, "'expected_revision'") && str_contains($route, "'revision_conflict'") && str_contains($route, 'inventoryService->stack('), 'The API must validate the expected revision, call the existing transaction, and expose stale revisions as HTTP 409.');
    $assert(str_contains($security, 'if ($method !== \'GET\')') && str_contains($security, 'hash_equals($expected, $provided)') && str_contains($security, 'self::ownsCharacter($storage, $recordId, $accountId)'), 'Player mutations must require CSRF validation and character ownership.');
    $assert(str_contains($route, "'/api/characters/inventory/stack'") && str_contains($security, "'/api/characters/inventory/stack'"), 'Inventory stack route must be registered and protected by character ownership checks.');
    $assert(str_contains($wrapper, "'/api/characters/inventory/stack'") && str_contains($service, 'function stack('), 'The player API wrapper and server-side stacking service must exist.');
    $crafting = (string)file_get_contents(CORE_ROOT . '/app/Modules/Characters/CharacterCraftingWindowService.php');
    $mining = (string)file_get_contents(CORE_ROOT . '/app/Modules/Mining/MiningService.php');
    $assert(str_contains($crafting, "source_lots") && str_contains($mining, "source_lots"), 'Crafting consumption and field-assay analysis must preserve consolidated source-lot provenance.');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, "playerApiPost('character-inventory-stack.php'") && str_contains($world, 'inventoryStatusMessage'), 'The Stack Items control must call the endpoint and display a result.');
});

$test('CORE 0.1.287 registers resource material_type and validates the raw wood migration definition', static function () use ($assert): void {
    $schema = json_decode((string)file_get_contents(CORE_ROOT . '/config/content/item-characteristics.json'), true, 512, JSON_THROW_ON_ERROR);
    $field = $schema['categories']['resource']['fields']['material_type'] ?? null;
    $assert(is_array($field), 'Resource characteristic schema must define material_type.');
    $assert(($field['type'] ?? null) === 'enum' && ($field['required'] ?? null) === false, 'material_type must be an optional enum so existing resource items remain valid.');
    $assert(isset($field['options']['wood']), 'material_type must include the wood option.');
    $migration = json_decode((string)file_get_contents(CORE_ROOT . '/config/content/migrations/0.1.286-items.json'), true, 512, JSON_THROW_ON_ERROR);
    $rawWood = $migration['entries']['raw_wood'] ?? null;
    $assert(is_array($rawWood) && ($rawWood['category'] ?? null) === 'resource', 'The additive migration must retain the raw_wood resource definition.');
    $assert(($rawWood['characteristics']['material_type'] ?? null) === 'wood', 'raw_wood material_type must match a registered resource enum option.');
    $manager = new Core\Modules\ItemCharacteristicsManagementService(CORE_ROOT . '/config/content', sys_get_temp_dir() . '/core-schema-287-' . bin2hex(random_bytes(5)));
    $result = $manager->validate($schema);
    $assert($result['valid'] === true, 'The updated characteristic schema must validate the existing live item catalog.');
});

$test('CORE 0.1.287 retains additive surface resource migration compatibility', static function () use ($assert): void {
    $migration = json_decode((string)file_get_contents(CORE_ROOT . '/config/content/migrations/0.1.286-items.json'), true, 512, JSON_THROW_ON_ERROR);
    $assert(isset($migration['entries']['raw_wood']), 'The existing 0.1.286 raw_wood migration must remain available.');
    $service = (string)file_get_contents(CORE_ROOT . '/app/Modules/ItemCatalogMigrationService.php');
    $assert(str_contains($service, 'array_key_exists($id, $current[\'entries\'])') && str_contains($service, '$preserved[] = $id'), 'Reapplying the additive migration must preserve an already-present raw_wood definition.');
});

$test('CORE 0.1.297 derives water and vegetation eligibility from the UWP while preserving geology', static function () use ($assert, $equal): void {
    $world = ['id'=>'airless-uwp-test','seed'=>'AIRLESS-UWP-SEED','type'=>'airless','uwp'=>'X8090001','size'=>8,'atmosphere'=>8,'hydrographics'=>9,'population'=>0,'starport'=>'X'];
    $geography = (new \Core\Modules\Universe\PlanetaryGeographyGenerator())->generate($world, 8, 8);
    $equal(0.0, $geography['global_surface']['hydrographics_fraction'], 'Vacuum worlds must have zero exposed liquid-water fraction.');
    $equal(0, $geography['map']['water_hex_count'], 'Vacuum worlds must not generate water hexes.');
    $terrain = (new \Core\Modules\Universe\PlanetaryTerrainGenerator())->generate($world, $geography);
    $equal(0.0, $terrain['generator']['parameters']['hydrographics_fraction'], 'Rendered terrain input must suppress oceans on airless worlds.');
    $climate = (new \Core\Modules\Universe\PlanetaryClimateGenerator())->generate($world, $geography);
    $assert($climate['parameters']['surface_water_allowed'] === false, 'Climate metadata must record that exposed liquid water is prohibited.');
    $client = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $assert(str_contains($client, 'if (atmosphereCode === 0) hydrographics = 0;'), 'Legacy saved terrain must suppress rendered water when the UWP atmosphere is zero.');
    $nodes = \Core\Modules\Mining\SurfaceResourceCatalog::generate($world);
    $assert(count($nodes) > 0, 'Airless worlds must still have geological resource patches.');
    $equal(0, count(array_filter($nodes, static fn(array $node): bool => $node['type'] === 'woodland_patch')), 'Airless worlds must not generate vegetation.');

    $generated = (new WorldGenerator())->generateForSystem('AIRLESS-NORMALIZATION-TEST', ['id'=>'sys_13','seed'=>'SYS-SEED-13','name'=>'Test']);
    $airlessGenerated = array_values(array_filter($generated, static fn(array $candidate): bool => (int)$candidate['atmosphere'] === 0));
    $assert(count($airlessGenerated) > 0, 'The deterministic fixture must include an atmosphere-0 world.');
    foreach ($airlessGenerated as $candidate) {
        $equal(0, (int)$candidate['hydrographics'], 'World generation must normalize hydrographics to 0 when the UWP atmosphere is 0.');
        $equal('0', strtoupper($candidate['uwp'][3]), 'The generated UWP hydrographics digit must agree with its atmosphere-0 profile.');
    }
});

$test('CORE 0.1.286 generates stable surface resource patches and limits woodland to suitable worlds', static function () use ($assert): void {
    $world = ['id'=>'world_surface_test','seed'=>'SURFACE-SEED-286','type'=>'temperate','hydrographics'=>6,'atmosphere'=>6];
    $first = \Core\Modules\Mining\SurfaceResourceCatalog::generate($world);
    $second = \Core\Modules\Mining\SurfaceResourceCatalog::generate($world);
    $assert($first === $second, 'Surface patch IDs, locations, and quantities must be deterministic.');
    $assert(count(array_filter($first, static fn(array $node): bool => $node['type'] === 'woodland_patch')) >= 3, 'Suitable solid worlds must generate woodland patches.');
    $assert(count(array_filter($first, static fn(array $node): bool => $node['type'] === 'stone_outcrop')) === 10, 'Solid worlds must generate distributed stone and mineral-ridge deposits.');
    $barren = \Core\Modules\Mining\SurfaceResourceCatalog::generate(['id'=>'world_barren','seed'=>'BARE','type'=>'desert','hydrographics'=>0,'atmosphere'=>0]);
    $assert(count(array_filter($barren, static fn(array $node): bool => $node['type'] === 'woodland_patch')) === 0, 'Airless dry desert worlds must not receive woodland patches.');
    $assert(count($barren) > 0, 'Dry solid worlds must still receive stone outcrops.');
    $asteroid = \Core\Modules\Mining\SurfaceResourceCatalog::generate(['id'=>'world_asteroid','seed'=>'ASTEROID','type'=>'asteroid','hydrographics'=>8,'atmosphere'=>8]);
    $assert(count(array_filter($asteroid, static fn(array $node): bool => $node['type'] === 'woodland_patch')) === 0, 'Asteroids must not receive woodland patches even when their UWP fields are anomalous.');
});

$test('Universe 1337 World 01-5 applies UWP atmospheric suitability to surface resources', static function () use ($assert, $equal): void {
    $system = [
        'id' => 'sys_7c6a9d2f7d9b50a9',
        'seed' => 'SYS-830B59FB1D8A57BDC294C8D9',
        'constellation_id' => 'con_a6a6cc5189b909c6',
        'constellation_seed' => 'CON-5A47BB6697D4EFE54342A3B6',
        'name' => 'System 01',
    ];
    $worlds = (new WorldGenerator())->generateForSystem('1337', $system);
    $equal(6, count($worlds), 'The required 1337 regression system must retain its six worlds.');
    $worldFive = $worlds[4] ?? null;
    $assert(is_array($worldFive), 'World 01-5 must exist in the required regression system.');
    $equal('World 01-5', $worldFive['name'] ?? '', 'The test must target World 01-5 by its generated display name.');
    $equal('exotic', $worldFive['type'] ?? '', 'World 01-5 must retain its existing exotic classification.');
    $equal(11, (int)($worldFive['atmosphere'] ?? -1), 'World 01-5 UWP atmosphere digit B must remain authoritative.');
    $equal(9, (int)($worldFive['hydrographics'] ?? -1), 'World 01-5 UWP hydrographics digit 9 must remain authoritative.');
    $nodes = \Core\Modules\Mining\SurfaceResourceCatalog::generate($worldFive);
    $woodlands = array_values(array_filter($nodes, static fn(array $node): bool => ($node['type'] ?? '') === 'woodland_patch'));
    $equal(0, count($woodlands), 'World 01-5 UWP atmosphere B is hostile and must not generate ordinary woodland.');
    $assert(count(array_filter($nodes, static fn(array $node): bool => ($node['type'] ?? '') === 'stone_outcrop')) === 10, 'World 01-5 must receive expanded geology-based surface resources.');
    $again = \Core\Modules\Mining\SurfaceResourceCatalog::generate($worldFive);
    $equal($nodes, $again, 'World 01-5 surface nodes must remain deterministic.');
});

$test('Planetary map uses a finer shared surface sample and terrain faces are individually wound outward', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $assert(str_contains($world, 'const columns = 720, rows = 360;'), 'The global map must sample at one-degree intervals so narrow islands and coastlines are not lost in the former 2.5-degree grid.');
    $assert(str_contains($world, 'environment.sampleAtCoordinates(latitude, longitude)'), 'The global map must use the same deterministic planetary surface sampler as local terrain.');
    $assert(str_contains($world, "raster.toDataURL('image/png')"), 'The higher-resolution planetary map must be rasterized into one image rather than creating tens of thousands of SVG nodes.');
    $assert(str_contains($environment, 'const outwardIndices = [];') && str_contains($environment, 'correctedFaceCount++'), 'Every clipped terrain triangle must be checked and corrected independently for outward-facing winding.');
    $assert(str_contains($environment, 'BABYLON.VertexData.ComputeNormals(positions, outwardIndices, normals)'), 'Terrain normals must be recomputed from the corrected triangle topology.');
    $assert(str_contains($environment, 'discardedFaceCount'), 'Degenerate terrain faces must be counted and excluded rather than leaving unstable zero-area geometry.');
});

$test('World 01-5 receives exotic mineral terrain, mountain belts, and distributed persistent geology', static function () use ($assert, $equal): void {
    $system = [
        'id' => 'sys_7c6a9d2f7d9b50a9',
        'seed' => 'SYS-830B59FB1D8A57BDC294C8D9',
        'constellation_id' => 'con_a6a6cc5189b909c6',
        'constellation_seed' => 'CON-5A47BB6697D4EFE54342A3B6',
        'name' => 'System 01',
    ];
    $worlds = (new WorldGenerator())->generateForSystem('1337', $system);
    $world = $worlds[4] ?? [];
    $geography = (new \Core\Modules\Universe\PlanetaryGeographyGenerator())->generate($world);
    $mountains = array_filter($geography['map']['hexes'], static fn(array $hex): bool => ($hex['terrain'] ?? '') === 'mountains');
    $assert(count($mountains) > 0, 'Exotic World 01-5 geography must include mountain regions.');
    $terrain = (new \Core\Modules\Universe\PlanetaryTerrainGenerator())->generate($world, $geography);
    $assert((float)$terrain['generator']['parameters']['mountain_threshold'] < 0.82, 'Exotic World 01-5 must use a lower mountain-belt threshold.');
    $nodes = \Core\Modules\Mining\SurfaceResourceCatalog::generate($world);
    $stone = array_values(array_filter($nodes, static fn(array $node): bool => ($node['type'] ?? '') === 'stone_outcrop'));
    $equal(10, count($stone), 'World 01-5 must have ten deterministic geological extraction patches.');
    $east = array_map(static fn(array $node): float => (float)$node['local_east_km'], $stone);
    $north = array_map(static fn(array $node): float => (float)$node['local_north_km'], $stone);
    $assert(max($east) - min($east) > 0.5 || max($north) - min($north) > 0.5, 'New mineral ridge deposits must be distributed beyond the original spawn cluster.');
    $equal(count($nodes), count(array_unique(array_column($nodes, 'id'))), 'Every generated surface extraction patch must have a stable unique ID.');
    $client = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $assert(str_contains($client, 'surfaceAtmosphereCode >= 10'), 'Exotic atmosphere terrain must use the non-terrestrial mineral palette and stronger mountain relief.');
    $assert(str_contains($client, 'color = [.34, .31, .39]'), 'Exotic plains must not use the ordinary green terrestrial palette.');
});

$test('CORE 0.1.288 initializes surface trees and outcrops automatically on world entry', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'async function refreshSurfaceNodeWorldVisuals()'), 'World entry must have a dedicated surface scenery initializer.');
    $assert(str_contains($world, 'void refreshSurfaceNodeWorldVisuals();'), 'Surface scenery must initialize during world startup, not only after opening Survey.');
    $assert(str_contains($world, 'renderSurfaceNodeVisuals(data.surface_nodes || [])'), 'The startup initializer must render server-generated surface nodes.');
    $assert(str_contains($world, 'CORE surface scenery could not be initialized.'), 'Scenery initialization failures must be logged without blocking world entry.');
});


$test('CORE 0.1.303 continuously reconciles local avatar support with the rendered terrain and exposes terrain diagnostics', static function () use ($assert): void {
    $environment = file_get_contents(__DIR__ . '/../player/planetary-environment.js');
    $world = file_get_contents(__DIR__ . '/../player/world.js');
    $assert(str_contains($environment, 'function getTerrainDiagnostics(position = null)'), 'Terrain diagnostics must report analytic and rendered surface measurements.');
    $assert(str_contains($environment, 'analyticVsRenderedMeters'), 'Terrain diagnostics must quantify analytic/rendered height disagreement.');
    $assert(str_contains($environment, 'renderedMeshColor'), 'Terrain diagnostics must expose rendered vertex color for map comparison.');
    $assert(str_contains($world, 'CORE_TERRAIN_DIAGNOSTICS'), 'A console-callable terrain diagnostic must be available in the world scene.');
    $assert(str_contains($world, 'getRenderedSurfacePosition(groundPosition)'), 'Local avatar support must reconcile against the rendered mesh while stationary.');
    $assert(str_contains($world, '!hasSnappedToRenderedTerrain && !multiplayerRoom && jumpHeight <= 0.001') && str_contains($world, 'isLocalTerrainReady'), 'Rendered support reconciliation must wait for the local mesh and must not override multiplayer authority or airborne motion.');
});

$test('CORE 0.1.302 strengthens playable-island relief and aligns local terrain sampling with mesh resolution', static function () use ($assert): void {
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($environment, 'const mountainPotential = smooth(clamp((normalizedLand - 0.38) / 0.28, 0, 1))'), 'Narrow high-hydrographics starter islands must be eligible for generated mountain belts.');
    $assert(str_contains($environment, 'mountainPotential * (0.45 + ridge * 1.10)'), 'Mountain belts must add bounded, continuous elevation without clipping the entire starter island into a plateau.');
    $assert(str_contains($environment, 'const localPatchSegments = 512;'), 'The local ground mesh must sample relief at one-kilometre grid spacing.');
    $assert(str_contains($environment, 'const SURFACE_SUPPORT_OFFSET_KM = 0.025;'), 'The avatar support datum must include a modest clearance above the rendered triangles.');
    $assert(str_contains($world, 'const columns = 720, rows = 360;'), 'The world map must sample the same deterministic surface field at half-degree resolution.');
});

$test('CORE 0.1.286 exposes finite surface patches and persists harvesting through survey-cycle refreshes', static function () use ($assert): void {
    $mining = (string)file_get_contents(CORE_ROOT . '/app/Modules/Mining/MiningService.php');
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($mining, "'surface_nodes' => \$surfaceNodes"), 'Mining status must expose surface resource nodes.');
    $assert(str_contains($mining, 'function extractSurfaceNode') && str_contains($mining, "'surface_harvest'"), 'Surface harvesting must transact depletion and record inventory provenance.');
    $assert(str_contains($mining, "'surface_nodes' => is_array("), 'Survey-cycle rollover must preserve depleted surface patches.');
    $assert(str_contains($application, '/api/mining/surface-extract'), 'Surface harvesting must have an authenticated API route.');
    $assert(str_contains($world, 'renderSurfaceNodeVisuals') && str_contains($world, 'data-surface-harvest'), 'The world view must render surface clusters and expose harvesting controls.');
});

$test('CORE 0.1.322 exposes live render-pipeline diagnostics and catches scene render failures', static function () use ($assert): void {
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'window.CORE_RENDER_DIAGNOSTICS'), 'A callable render-pipeline diagnostic is not exposed.');
    $assert(str_contains($world, 'onAfterRenderObservable'), 'Completed Babylon frames are not counted.');
    $assert(str_contains($world, 'CORE scene render failed.'), 'Scene render exceptions are not reported.');
    $assert(str_contains($world, 'webglContextLost'), 'WebGL context status is not captured.');
    $assert(str_contains($world, 'engineRenderSize'), 'Engine render dimensions are not captured.');
});

$test('CORE 0.1.326 sizes local terrain from the actual 24 metre camera radius', static function () use ($assert): void {
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($world, 'camera.upperRadiusLimit = 0.024;'), 'The third-person camera maximum radius contract changed; update the terrain sizing input.');
    $assert(str_contains($environment, 'const maximumThirdPersonCameraRadiusKm = 0.024;'), 'The local terrain sizing must use the actual 24 metre maximum camera radius in kilometres.');
    $assert(str_contains($environment, 'Math.pow(planetRadius + maximumThirdPersonCameraRadiusKm, 2) - Math.pow(planetRadius, 2)'), 'The terrain horizon must be derived from planetary radius and camera altitude.');
    $assert(str_contains($environment, 'const terrainEdgeMarginKm = 4;'), 'The local terrain must retain a margin beyond the geometric horizon.');
    $assert(!str_contains($environment, 'const expectedHorizonKm = Math.sqrt(2 * planetRadius * 26)'), 'The obsolete 26 km camera-horizon assumption must be removed.');
    $terrainSystem = (string)file_get_contents(CORE_ROOT . '/player/terrain-system.js');
    $assert(str_contains($terrainSystem, 'new B.SubMesh(0, 0, stats.vertexCount, 0, geometry.indices.length, mesh)'), 'The terrain pipeline must rebuild one full-range submesh after validated geometry upload.');
    $assert(str_contains($environment, 'patch.material.disableLighting = true;') && str_contains($environment, 'patch.material.emissiveColor = BABYLON.Color3.White();'), 'The 0.1.325 lighting-independent terrain material must remain in place.');
    $assert(str_contains($environment, 'sampleRenderedGround(position)'), 'Ground support must continue sampling the rendered terrain rather than a separate height approximation.');
});

if (defined('CORE_QA_API_MODE')) {
    $version = require CORE_ROOT . '/config/version.php';
    echo json_encode([
        'ok' => $failed === 0,
        'application' => 'CORE',
        'version' => $version,
        'passed' => $passed,
        'failed' => $failed,
        'results' => $results,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    return;
}


$test('Route planning rejects missing identifiers without referencing an exception', static function () use ($assert): void {
    $application = (string)file_get_contents(CORE_ROOT . '/app/Application.php');
    $start = strpos($application, "Logger::warning('Route planning validation failed'");
    $assert($start !== false, 'The route-planning validation branch must remain present.');
    $branch = substr($application, $start, 350);
    $assert(str_contains($branch, "'code' => 'invalid_route_request'"), 'Invalid route requests must return a stable validation error code.');
    $assert(str_contains($branch, 'Provide a universe_id, from_system_id, and to_system_id.'), 'Invalid route requests must explain the required identifiers.');
    $assert(!str_contains($branch, '$e->getMessage()'), 'The validation branch must not reference an exception variable outside a catch block.');
});


$test('CORE 0.1.330 centralizes Babylon scene lifecycle, resize, WebGL context state, and cleanup', static function () use ($assert): void {
    $scene = (string)file_get_contents(CORE_ROOT . '/player/core-scene.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $view = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $assert(str_contains($scene, 'class CoreScene') && str_contains($scene, 'webglcontextlost') && str_contains($scene, 'webglcontextrestored'), 'CoreScene must own WebGL context lifecycle.');
    $assert(str_contains($scene, "window.addEventListener('resize'") && str_contains($scene, 'this.engine.resize()') && str_contains($scene, 'ResizeObserver'), 'CoreScene must resize the engine with both viewport and canvas layout changes.');
    $assert(str_contains($scene, 'this.engine.stopRenderLoop()') && str_contains($scene, 'this.scene.dispose()') && str_contains($scene, 'this.engine.dispose()'), 'CoreScene must stop and dispose scene resources exactly once.');
    $assert(str_contains($world, 'window.CORE_SCENE.create(canvas') && str_contains($world, 'sceneLifecycle.dispose()'), 'Gameplay must use the centralized scene lifecycle.');
    $assert(str_contains($view, '/core-scene.js?v='), 'The CoreScene module must load before the gameplay renderer.');
});

$test('CORE 0.1.331 validates and atomically commits planetary terrain geometry', static function () use ($assert): void {
    $terrain = (string)file_get_contents(CORE_ROOT . '/player/terrain-system.js');
    $environment = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $view = (string)file_get_contents(CORE_ROOT . '/player/world.php');
    $assert(str_contains($terrain, 'static validateGeometry') && str_contains($terrain, 'non-finite position'), 'Terrain buffers must be checked for malformed and non-finite position data.');
    $assert(str_contains($terrain, 'index') && str_contains($terrain, 'outside 0..'), 'Terrain indices must be range-checked before GPU upload.');
    $assert(str_contains($terrain, 'mesh.refreshBoundingInfo(true)') && str_contains($terrain, 'mesh.computeWorldMatrix(true)'), 'Committed terrain must refresh world transforms and bounds.');
    $assert(str_contains($environment, 'CORE_TERRAIN_SYSTEM.commit(localPatchMesh') && str_contains($environment, 'CORE_TERRAIN_SYSTEM.commit(localWaterMesh'), 'Both land and local water geometry must use the validated commit pipeline.');
    $assert(str_contains($view, '/terrain-system.js?v=') && strpos($view, '/terrain-system.js?v=') < strpos($view, '/planetary-environment.js?v='), 'Terrain pipeline must load before planetary environment initialization.');
});

$test('CORE 0.1.220 applies kilometre-scaled atmospheric and underwater attenuation', static function () use ($assert): void {
    $astronomy = (string)file_get_contents(CORE_ROOT . '/player/astronomical-environment.js');
    $planet = (string)file_get_contents(CORE_ROOT . '/player/planetary-environment.js');
    $world = (string)file_get_contents(CORE_ROOT . '/player/world.js');
    $assert(str_contains($astronomy, 'const underwaterFog = underwater ? 2.8 + scatter * .35 : 0;'), 'Underwater fog must be scaled for kilometre-based scene coordinates.');
    $assert(str_contains($planet, 'float fogVisibility=exp(-pow(max(fogDensity,0.0)*viewDistance,2.0));'), 'Custom water shader must explicitly apply scene fog.');
    $assert(str_contains($world, 'mesh.material.fogEnabled = true;'), 'Imported avatar materials must explicitly participate in scene fog.');
});




echo "\nCORE QA summary: {$passed} passed, {$failed} failed\n";
if ($failed > 0) {
    foreach ($failures as [$name, $message]) echo " - {$name}: {$message}\n";
    exit(1);
}
exit(0);



