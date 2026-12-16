<?php
declare(strict_types=1);

namespace Core;

use Core\Core\Logger;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\Router;
use Core\Modules\ContentCatalog;
use Core\Modules\ModuleContext;
use Core\Modules\ModuleInterface;
use Core\Modules\ModuleRegistry;
use Core\Modules\ServiceContainer;
use Core\Modules\Core\CoreRuntimeModule;
use Core\Modules\Core\CoreContentModule;
use Core\Modules\Core\CoreDataManagementModule;
use Core\Modules\Characters\CharacterModule;
use Core\Modules\Skills\SkillsModule;
use Core\Modules\Mining\MiningModule;
use Core\Modules\Mining\MiningService;
use Core\Modules\Universe\UniverseModule;
use Throwable;

final class Application
{
    private Router $router;
    private ServiceContainer $services;
    private ModuleRegistry $modules;
    private bool $defaultModulesBooted = false;

    public function __construct()
    {
        $this->router = new Router();
        $this->services = new ServiceContainer();
        $this->modules = new ModuleRegistry(new ModuleContext($this->services));
    }

    /** Register a gameplay or infrastructure module before module boot. */
    public function registerModule(ModuleInterface $module): void
    {
        $this->modules->register($module);
    }

    /** Boot registered modules and return their resolved boot order. */
    public function bootModules(): array
    {
        return $this->modules->bootAll();
    }

    public function moduleRegistry(): ModuleRegistry
    {
        return $this->modules;
    }

    public function services(): ServiceContainer
    {
        return $this->services;
    }

    public function router(): Router
    {
        return $this->router;
    }

    /** Boot the standard application modules without requiring HTTP route registration. */
    public function bootDefaultModules(?array $config = null): array
    {
        if ($this->defaultModulesBooted) {
            return $this->modules->bootAll();
        }

        $config ??= require CORE_ROOT . '/config/app.php';
        $this->registerModule(new CoreRuntimeModule($config));
        $this->registerModule(new UniverseModule());
        $this->registerModule(new CharacterModule());
        $this->registerModule(new SkillsModule());
        $this->registerModule(new MiningModule());
        $this->registerModule(new CoreDataManagementModule());
        $this->registerModule(new CoreContentModule());
        $order = $this->bootModules();
        $this->defaultModulesBooted = true;
        return $order;
    }

    public function registerDefaultRoutes(): void
    {
        $this->bootDefaultModules();
        $config = $this->services->get('core.config');

        // Apply bundled item additions as a guarded merge. Never ship or copy a full
        // items.json snapshot over the live, administrator-managed catalog.
        try {
            $itemMigration = new \Core\Modules\ItemCatalogMigrationService(
                CORE_ROOT . '/config/content',
                CORE_ROOT . '/config/content/migrations/0.1.258-items.json',
                CORE_ROOT . '/storage/backups/content'
            );
            $migrationResult = $itemMigration->apply();
            if ($migrationResult['changed'] ?? false) {
                Logger::info('Additive item catalog migration applied', $migrationResult);
            }
        } catch (Throwable $migrationError) {
            Logger::error('Additive item catalog migration did not complete', ['message' => $migrationError->getMessage()]);
        }

        $storage = $this->services->get('core.storage');
        $this->router->setBeforeDispatch(static fn(Request $request): ?Response => \Core\Http\PlayerApiSecurity::guard($request, $storage, $config));
        $universeService = $this->services->get('universe.service');
        $universeListingService = $this->services->get('universe.listing');
        $universeWorkbenchSelectionService = $this->services->get('universe.workbench_selection');
        $universeLifecycleService = $this->services->get('universe.lifecycle');
        $characterService = $this->services->get('character.service');
        $characterAdministrationService = $this->services->get('character.admin');
        $skillService = $this->services->get('character.skills');
        $miningService = $this->services->get('mining.service');
        $moduleManagementService = $this->services->get('core.module_management');
        $travelService = $this->services->get('character.travel');
        $scanService = $this->services->get('character.scan');
        $discoveryService = $this->services->get('character.discovery');
        $craftingService = $this->services->get('character.crafting');
        $inventoryService = $this->services->get('character.inventory');
        $craftingWindowService = new \Core\Modules\Characters\CharacterCraftingWindowService($storage, CORE_ROOT . '/storage/data/universe-recipes', CORE_ROOT . '/config/content/workbench-recipes.json');
        $fittingService = $this->services->get('character.fitting');
        $lifecycleService = $this->services->get('character.lifecycle');
        $routeService = $this->services->get('navigation.routes');
        $dataManagementService = $this->services->get('data.management');
        $backupService = $this->services->get('universe.backups');
        $universeDeletionService = $this->services->get('universe.deletion');
        $universeRecipeManager = new \Core\Modules\UniverseRecipeManagementService(CORE_ROOT . '/storage/data/universe-recipes', CORE_ROOT . '/config/content/workbench-recipes.json');

        $sharedUniverseService = new \Core\Modules\Universe\SharedUniverseService($storage);
        $this->router->get('/api/universes', static function (Request $request) use ($universeListingService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'universe_listing_disabled', 'message' => 'Universe administration is available only from the local/private development Workbench.']], 403);
            $rawPage = $request->query('page', '1');
            $page = filter_var($rawPage, FILTER_VALIDATE_INT);
            if ($page === false || $page < 1) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_page', 'message' => 'Page must be a positive integer.']], 400);
            $search = $request->query('q', '');
            $filter = $request->query('filter', 'all');
            if (!is_string($search) || !is_string($filter)) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_universe_query', 'message' => 'Search and filter values must be strings.']], 400);
            try { return Response::json(['ok' => true] + $universeListingService->page($page, $search, $filter)); }
            catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'limited to') || str_contains($message, 'filter must') || str_contains($message, 'Page must')) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_universe_query', 'message' => $message]], 400);
                Logger::error('Universe Workbench listing failed', ['exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'universe_listing_failed', 'message' => 'Universe listing could not be loaded. Check CORE logs.']], 500);
            }
        });
        $this->router->get('/api/universe/manage', static function (Request $request) use ($universeWorkbenchSelectionService, $config): Response {
            if (!self::developmentRequestAllowed($config)) {
                return Response::json(['ok' => false, 'error' => ['code' => 'workbench_universe_selection_disabled', 'message' => 'Universe administration is available only from the local/private development Workbench.']], 403);
            }
            $universeId = $request->query('universe_id', '');
            if (!is_string($universeId) || trim($universeId) === '') {
                return Response::json(['ok' => false, 'error' => ['code' => 'missing_universe_id', 'message' => 'Provide a universe_id to manage.']], 400);
            }
            try {
                $universe = $universeWorkbenchSelectionService->get($universeId);
                $lifecycle = is_array($universe['lifecycle'] ?? null) ? $universe['lifecycle'] : [];
                return Response::json([
                    'ok' => true,
                    'universe' => $universe,
                    'administrative_selection' => true,
                    'player_access' => [
                        'enabled' => ($lifecycle['enabled'] ?? true) !== false,
                        'locked' => ($lifecycle['locked'] ?? false) === true,
                    ],
                    'data_changed' => false,
                ]);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                $status = str_contains($message, 'does not exist') ? 404 : 400;
                return Response::json(['ok' => false, 'error' => ['code' => 'workbench_universe_selection_failed', 'message' => $message]], $status);
            }
        });
        $this->router->get('/api/universe', static function (Request $request) use ($storage, $universeService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'universe_read_disabled', 'message' => 'Workbench universe selection is available only from the local/private development network.']], 403);
            $universeId = $request->query('universe_id', '');
            if (!is_string($universeId) || trim($universeId) === '') return Response::json(['ok' => false, 'error' => ['code' => 'missing_universe_id', 'message' => 'Provide a universe_id.']], 400);
            try {
                $record = $storage->read('universes', trim($universeId));
                if (!is_array($record) || (string)($record['id'] ?? '') !== trim($universeId)) return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => 'Universe does not exist.']], 404);
                $record = $universeService->ensureCurrentHierarchy(trim($universeId));
                return Response::json(['ok' => true, 'universe' => $record]);
            } catch (Throwable $e) {
                Logger::error('Workbench universe selection failed', ['universe_id' => $universeId, 'exception' => $e::class, 'message' => $e->getMessage()]);
                return Response::json(['ok' => false, 'error' => ['code' => 'universe_selection_failed', 'message' => 'The selected universe could not be loaded. Check CORE logs.']], 500);
            }
        });
        $this->router->post('/api/universe/share-code', static function (Request $request) use ($sharedUniverseService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'share_code_management_disabled', 'message' => 'Share-code administration is available only from the local/private development Workbench.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            if ($universeId === '') return Response::json(['ok' => false, 'error' => ['code' => 'missing_universe_id', 'message' => 'Provide a universe_id.']], 400);
            try { return Response::json(['ok' => true] + $sharedUniverseService->createWorkbenchShareCode($universeId)); }
            catch (Throwable $e) {
                $status = str_contains($e->getMessage(), 'does not exist') ? 404 : 400;
                return Response::json(['ok' => false, 'error' => ['code' => 'share_code_generation_failed', 'message' => $e->getMessage()]], $status);
            }
        });
        $this->router->get('/api/universe/modules', static function (Request $request) use ($moduleManagementService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'module_management_disabled', 'message' => 'Module management is available only from the local/private development Workbench.']], 403);
            $universeId = $request->query('universe_id', '');
            if (!is_string($universeId) || trim($universeId) === '') return Response::json(['ok' => false, 'error' => ['code' => 'missing_universe_id', 'message' => 'Provide a universe_id.']], 400);
            try { return Response::json(['ok' => true, 'configuration' => $moduleManagementService->getForUniverse($universeId)]); }
            catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $message]], 404);
                Logger::error('Universe module configuration read failed', ['universe_id' => $universeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'module_configuration_read_failed', 'message' => 'Module configuration could not be loaded. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/universe/modules/preview', static function (Request $request) use ($moduleManagementService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'module_management_disabled', 'message' => 'Module management is available only from the local/private development Workbench.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $enabled = $body['enabled_modules'] ?? null;
            if ($universeId === '' || !is_array($enabled) || !array_is_list($enabled)) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_module_preview', 'message' => 'Provide universe_id and enabled_modules as a list.']], 400);
            try { return Response::json(['ok' => true, 'preview' => $moduleManagementService->preview($universeId, $enabled)]); }
            catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'required') || str_contains($message, 'invalid') || str_contains($message, 'unknown module') || str_contains($message, 'planned module')) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_module_preview', 'message' => $message]], 400);
                Logger::error('Universe module preview failed', ['universe_id' => $universeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'module_preview_failed', 'message' => 'Module impact preview failed. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/universe/modules/apply', static function (Request $request) use ($moduleManagementService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'module_management_disabled', 'message' => 'Module management is available only from the local/private development Workbench.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $enabled = $body['enabled_modules'] ?? null;
            $revision = $body['expected_revision'] ?? null;
            $previewHash = is_string($body['preview_hash'] ?? null) ? trim($body['preview_hash']) : '';
            if ($universeId === '' || !is_array($enabled) || !array_is_list($enabled) || !is_int($revision) || $previewHash === '') return Response::json(['ok' => false, 'error' => ['code' => 'invalid_module_apply', 'message' => 'Provide universe_id, enabled_modules, expected_revision and preview_hash from a current impact preview.']], 400);
            try {
                $result = $moduleManagementService->apply($universeId, $enabled, $revision, $previewHash);
                Logger::info('Universe gameplay modules updated', ['universe_id' => $universeId, 'revision' => $result['configuration']['revision'], 'changes' => $result['changes'], 'changed' => $result['changed']]);
                return Response::json(['ok' => true, 'result' => $result]);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'revision conflict') || str_contains($message, 'does not match the preview')) return Response::json(['ok' => false, 'error' => ['code' => 'module_configuration_conflict', 'message' => $message]], 409);
                if (str_contains($message, 'required') || str_contains($message, 'invalid') || str_contains($message, 'unknown module') || str_contains($message, 'planned module')) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_module_apply', 'message' => $message]], 400);
                Logger::error('Universe module configuration apply failed', ['universe_id' => $universeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'module_apply_failed', 'message' => 'Module configuration could not be saved. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/universe/share', static function (Request $request) use ($sharedUniverseService): Response {
            \Core\Http\PlayerApiSecurity::startSession();
            $accountId = \Core\Http\PlayerApiSecurity::currentUserId();
            if ($accountId === null) return Response::json(['ok' => false, 'error' => ['code' => 'authentication_required']], 401);
            try {
                $body = $request->jsonBody();
                $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
                return Response::json(['ok' => true] + $sharedUniverseService->createShareCode($universeId, $accountId));
            } catch (Throwable $e) { return Response::json(['ok' => false, 'error' => ['code' => 'share_creation_failed', 'message' => $e->getMessage()]], 400); }
        });
        $this->router->post('/api/universe/visit', static function (Request $request) use ($sharedUniverseService): Response {
            \Core\Http\PlayerApiSecurity::startSession();
            $accountId = \Core\Http\PlayerApiSecurity::currentUserId();
            if ($accountId === null) return Response::json(['ok' => false, 'error' => ['code' => 'authentication_required']], 401);
            try {
                $body = $request->jsonBody();
                $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
                $shareCode = is_string($body['share_code'] ?? null) ? trim($body['share_code']) : '';
                $character = $sharedUniverseService->visit($characterId, $accountId, $shareCode);
                return Response::json(['ok' => true, 'character' => $character, 'active_universe_id' => (string)($character['active_universe_id'] ?? '')]);
            } catch (Throwable $e) { return Response::json(['ok' => false, 'error' => ['code' => 'universe_visit_failed', 'message' => $e->getMessage()]], 400); }
        });
        $this->router->post('/api/universe/leave', static function (Request $request) use ($sharedUniverseService): Response {
            \Core\Http\PlayerApiSecurity::startSession();
            $accountId = \Core\Http\PlayerApiSecurity::currentUserId();
            if ($accountId === null) return Response::json(['ok' => false, 'error' => ['code' => 'authentication_required']], 401);
            try {
                $body = $request->jsonBody();
                $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
                $character = $sharedUniverseService->leave($characterId, $accountId);
                return Response::json(['ok' => true, 'character' => $character, 'active_universe_id' => (string)($character['universe_id'] ?? '')]);
            } catch (Throwable $e) { return Response::json(['ok' => false, 'error' => ['code' => 'universe_leave_failed', 'message' => $e->getMessage()]], 400); }
        });

        $this->router->post('/api/multiplayer/token', static function (Request $request) use ($storage): Response {
            \Core\Http\PlayerApiSecurity::startSession();
            $accountId = \Core\Http\PlayerApiSecurity::currentUserId();
            if ($accountId === null) return Response::json(['ok' => false, 'error' => ['code' => 'authentication_required']], 401);
            $expectedCsrf = (string)($_SESSION['core_csrf'] ?? '');
            $providedCsrf = (string)($request->header('X-CORE-CSRF') ?? '');
            if ($expectedCsrf === '' || $providedCsrf === '' || !hash_equals($expectedCsrf, $providedCsrf)) {
                return Response::json(['ok' => false, 'error' => ['code' => 'csrf_validation_failed']], 403);
            }
            $body = $request->jsonBody();
            $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
            $requestedWorldId = is_string($body['world_id'] ?? null) ? trim($body['world_id']) : '';
            if ($characterId === '' || !\Core\Http\PlayerApiSecurity::ownsCharacter($storage, $characterId, $accountId)) {
                return Response::json(['ok' => false, 'error' => ['code' => 'record_not_found']], 404);
            }
            $character = $storage->read('characters', $characterId);
            $universeId = \Core\Modules\Characters\CharacterUniverseContext::activeUniverseId($character);
            if ($universeId !== (string)($character['universe_id'] ?? '') && !\Core\Http\PlayerApiSecurity::canAccessUniverse($storage, $universeId, $accountId)) {
                return Response::json(['ok' => false, 'error' => ['code' => 'shared_universe_access_denied']], 403);
            }
            $systemId = (string)($character['current_system_id'] ?? $character['location']['system_id'] ?? '');
            if ($universeId === '' || $systemId === '' || ($character['lifecycle']['enabled'] ?? true) !== true || ($character['lifecycle']['locked'] ?? false) === true) {
                return Response::json(['ok' => false, 'error' => ['code' => 'character_not_playable']], 409);
            }
            $universe = $storage->read('universes', $universeId);
            if (!is_array($universe) || ($universe['id'] ?? null) !== $universeId
                || ($universe['lifecycle']['enabled'] ?? true) !== true || ($universe['lifecycle']['locked'] ?? false) === true) {
                return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_playable']], 409);
            }
            $locationId = '';
            if ($requestedWorldId !== '') {
                $system = null;
                foreach (($universe['baseline']['systems'] ?? []) as $candidateSystem) {
                    if (is_array($candidateSystem) && (string)($candidateSystem['id'] ?? '') === $systemId) {
                        $system = $candidateSystem;
                        break;
                    }
                }
                if (!is_array($system)) return Response::json(['ok' => false, 'error' => ['code' => 'world_not_found']], 404);
                $generatedWorlds = (new \Core\Modules\Universe\WorldGenerator())->generateForSystem((string)($universe['seed'] ?? $universe['baseline']['seed'] ?? ''), $system);
                foreach ($generatedWorlds as $generatedWorld) {
                    if ((string)($generatedWorld['id'] ?? '') === $requestedWorldId) {
                        $locationId = $requestedWorldId;
                        break;
                    }
                }
                if ($locationId === '') return Response::json(['ok' => false, 'error' => ['code' => 'world_not_found']], 404);
            }
            $secret = (string)(getenv('CORE_MULTIPLAYER_HMAC_SECRET') ?: '');
            if (strlen($secret) < 32) return Response::json(['ok' => false, 'error' => ['code' => 'multiplayer_not_configured']], 503);
            $currentConstellationId = trim((string)($character['current_constellation_id'] ?? $character['location']['constellation_id'] ?? ''));
            if ($currentConstellationId === '') {
                foreach (($universe['baseline']['systems'] ?? []) as $candidateSystem) {
                    if (is_array($candidateSystem) && (string)($candidateSystem['id'] ?? '') === $systemId) {
                        $currentConstellationId = (string)($candidateSystem['constellation_id'] ?? '');
                        break;
                    }
                }
            }
            $characterAppearance = is_array($character['appearance'] ?? null) ? $character['appearance'] : [];
            $appearanceTint = strtolower(trim((string)($characterAppearance['tint'] ?? '#61d8e8')));
            if (!preg_match('/^#[0-9a-f]{6}$/', $appearanceTint)) $appearanceTint = '#61d8e8';
            $appearanceSaturation = filter_var($characterAppearance['saturation'] ?? 100, FILTER_VALIDATE_INT);
            if ($appearanceSaturation === false || $appearanceSaturation < 0 || $appearanceSaturation > 200) $appearanceSaturation = 100;
            $appearanceBrightness = filter_var($characterAppearance['brightness'] ?? 100, FILTER_VALIDATE_INT);
            if ($appearanceBrightness === false || $appearanceBrightness < 50 || $appearanceBrightness > 150) $appearanceBrightness = 100;
            $now = time();
            $claims = [
                'issuer' => 'core-php', 'audience' => 'core-colyseus',
                'subject' => $characterId, 'accountId' => $accountId,
                'characterId' => $characterId, 'universeId' => $universeId,
                'appearanceTint' => $appearanceTint,
                'appearanceSaturation' => $appearanceSaturation,
                'appearanceBrightness' => $appearanceBrightness,
                'universeSeed' => (string)($universe['seed'] ?? ''),
                'constellationId' => $currentConstellationId,
                'systemId' => $systemId, 'locationId' => $locationId, 'issuedAt' => $now,
                'expiresAt' => $now + 300, 'tokenId' => bin2hex(random_bytes(16)),
            ];
            $encode = static fn(string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
            $header = $encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
            $payload = $encode(json_encode($claims, JSON_THROW_ON_ERROR));
            $unsigned = $header . '.' . $payload;
            $signature = $encode(hash_hmac('sha256', $unsigned, $secret, true));
            return Response::json(['ok' => true, 'token' => $unsigned . '.' . $signature, 'expires_at' => $claims['expiresAt'], 'identity' => ['characterId' => $characterId, 'universeId' => $universeId, 'constellationId' => $currentConstellationId, 'systemId' => $systemId, 'locationId' => $locationId, 'appearanceTint' => $appearanceTint, 'appearanceSaturation' => $appearanceSaturation, 'appearanceBrightness' => $appearanceBrightness]]);
        });

        $this->router->get('/api/data-management', static function () use ($dataManagementService, $config): Response {
            if (!self::developmentRequestAllowed($config)) {
                Logger::warning('Data management inventory access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'data_management_disabled', 'message' => 'Data management is available only in development mode from a local/private network.']], 403);
            }
            try { return Response::json(['ok' => true, 'inventory' => $dataManagementService->inventory()]); }
            catch (Throwable $e) {
                Logger::error('Data management inventory failed', ['exception' => $e::class, 'message' => $e->getMessage()]);
                return Response::json(['ok' => false, 'error' => ['code' => 'inventory_failed', 'message' => 'Saved-data inventory could not be loaded. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/data-management/preview', static function (Request $request) use ($dataManagementService, $config): Response {
            if (!self::developmentRequestAllowed($config)) {
                Logger::warning('Data management preview access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'data_management_disabled', 'message' => 'Data management is available only in development mode from a local/private network.']], 403);
            }
            $body = $request->jsonBody();
            $scope = isset($body['scope']) && is_string($body['scope']) ? trim($body['scope']) : '';
            $id = isset($body['id']) && is_string($body['id']) ? trim($body['id']) : '';
            if (!in_array($scope, ['character', 'universe'], true) || $id === '') {
                Logger::warning('Data management preview validation failed', ['scope' => $scope, 'error_code' => 'invalid_cleanup_preview']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_cleanup_preview', 'message' => 'Provide scope (character or universe) and record ID.']], 400);
            }
            try {
                $preview = $dataManagementService->preview($scope, $id);
                Logger::info('Data management cleanup preview generated', ['scope' => $scope, 'record_id' => $id, 'executable' => $preview['executable']]);
                return Response::json(['ok' => true, 'preview' => $preview]);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'record_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'required') || str_contains($message, 'Scope must')) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_cleanup_preview', 'message' => $message]], 400);
                Logger::error('Data management cleanup preview failed', ['scope' => $scope, 'record_id' => $id, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'cleanup_preview_failed', 'message' => 'Cleanup preview failed. Check CORE logs.']], 500);
            }
        });

        $this->router->get('/api/data-management/backups', static function () use ($backupService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'data_management_disabled', 'message' => 'Backup management is available only in development mode from a local/private network.']], 403);
            try { return Response::json(['ok' => true, 'backups' => $backupService->list()]); }
            catch (Throwable $e) { Logger::error('Backup listing failed', ['exception' => $e::class, 'message' => $e->getMessage()]); return Response::json(['ok' => false, 'error' => ['code' => 'backup_list_failed', 'message' => 'Backups could not be listed. Check CORE logs.']], 500); }
        });

        $this->router->post('/api/data-management/backups', static function (Request $request) use ($backupService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'data_management_disabled', 'message' => 'Backup management is available only in development mode from a local/private network.']], 403);
            $body = $request->jsonBody(); $id = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            if ($id === '') return Response::json(['ok' => false, 'error' => ['code' => 'universe_id_required', 'message' => 'Provide a universe ID.']], 400);
            try { return Response::json(['ok' => true, 'backup' => $backupService->create($id)], 201); }
            catch (Throwable $e) { $message = $e->getMessage(); if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $message]], 404); Logger::error('Universe backup request failed', ['universe_id' => $id, 'exception' => $e::class, 'message' => $message]); return Response::json(['ok' => false, 'error' => ['code' => 'backup_failed', 'message' => 'Universe backup failed. Check CORE logs.']], 500); }
        });

        $this->router->post('/api/data-management/backups/restore', static function (Request $request) use ($backupService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'data_management_disabled', 'message' => 'Backup management is available only in development mode from a local/private network.']], 403);
            $body = $request->jsonBody(); $id = isset($body['backup_id']) && is_string($body['backup_id']) ? trim($body['backup_id']) : ''; $confirmation = isset($body['confirmation']) && is_string($body['confirmation']) ? trim($body['confirmation']) : '';
            if ($id === '' || $confirmation !== 'RESTORE') return Response::json(['ok' => false, 'error' => ['code' => 'restore_confirmation_required', 'message' => 'Provide a backup ID and confirmation phrase RESTORE.']], 400);
            try { return Response::json(['ok' => true, 'restore' => $backupService->restore($id)]); }
            catch (Throwable $e) { $message = $e->getMessage(); if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'backup_not_found', 'message' => $message]], 404); if (str_contains($message, 'conflict') || str_contains($message, 'checksum') || str_contains($message, 'invalid') || str_contains($message, 'unsupported')) return Response::json(['ok' => false, 'error' => ['code' => 'restore_rejected', 'message' => $message]], 409); Logger::error('Universe backup restore failed', ['backup_id' => $id, 'exception' => $e::class, 'message' => $message]); return Response::json(['ok' => false, 'error' => ['code' => 'restore_failed', 'message' => 'Backup restore failed. Check CORE logs.']], 500); }
        });

        $this->router->post('/api/data-management/universe-delete', static function (Request $request) use ($universeDeletionService, $config): Response {
            if (!self::developmentRequestAllowed($config)) {
                Logger::warning('Universe deletion access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'data_management_disabled', 'message' => 'Universe deletion is available only in development mode from a local/private network.']], 403);
            }
            $body = $request->jsonBody();
            $id = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            $confirmation = isset($body['confirmation']) && is_string($body['confirmation']) ? $body['confirmation'] : '';
            $stateRevision = filter_var($body['expected_state_revision'] ?? null, FILTER_VALIDATE_INT);
            $lifecycleRevision = filter_var($body['expected_lifecycle_revision'] ?? null, FILTER_VALIDATE_INT);
            $characterIds = $body['expected_character_ids'] ?? null;
            if ($id === '' || $stateRevision === false || $lifecycleRevision === false || !is_array($characterIds)) {
                Logger::warning('Universe deletion validation failed', ['universe_id' => $id, 'error_code' => 'invalid_universe_deletion_request']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_universe_deletion_request', 'message' => 'Provide universe_id, both expected revisions, expected_character_ids, and the exact confirmation phrase.']], 400);
            }
            try {
                $result = $universeDeletionService->delete($id, $confirmation, (int)$stateRevision, (int)$lifecycleRevision, $characterIds);
                return Response::json(['ok' => true, 'deletion' => $result]);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'does not exist')) { Logger::warning('Universe deletion target not found', ['universe_id' => $id, 'message' => $message]); return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $message]], 404); }
                if (str_contains($message, 'Confirmation must') || str_contains($message, 'required') || str_contains($message, 'invalid')) { Logger::warning('Universe deletion rejected by confirmation or validation', ['universe_id' => $id, 'message' => $message]); return Response::json(['ok' => false, 'error' => ['code' => 'confirmation_or_validation_failed', 'message' => $message]], 400); }
                if (str_contains($message, 'stale') || str_contains($message, 'changed') || str_contains($message, 'conflict')) { Logger::warning('Universe deletion rejected due to stale preview or concurrent change', ['universe_id' => $id, 'message' => $message]); return Response::json(['ok' => false, 'error' => ['code' => 'universe_deletion_conflict', 'message' => $message]], 409); }
                Logger::error('Universe deletion failed', ['universe_id' => $id, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'universe_deletion_failed', 'message' => $message]], 500);
            }
        });

        $this->router->get('/api/health', static fn(): Response => Response::json([
            'ok' => true,
            'application' => 'CORE',
            'version' => require CORE_ROOT . '/config/version.php',
        ]));

        // Universe-owned recipe definitions are independent of the global starter catalogue.
        $this->router->get('/api/admin/universe-recipes', static function (Request $request) use ($universeRecipeManager, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['message'=>'Recipe administration is development-only.']],403);
            $id=$request->query('universe_id',''); if (!is_string($id)||$id==='') return Response::json(['ok'=>false,'error'=>['message'=>'Select a managed universe.']],400);
            try { return Response::json(['ok'=>true,'document'=>$universeRecipeManager->load($id)]); } catch (Throwable $e) { return Response::json(['ok'=>false,'error'=>['message'=>$e->getMessage()]],400); }
        });
        $this->router->post('/api/admin/universe-recipes', static function (Request $request) use ($universeRecipeManager, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['message'=>'Recipe administration is development-only.']],403);
            $body=$request->jsonBody(); $id=$body['universe_id']??''; $revision=$body['expected_revision']??null; $entries=$body['entries']??null;
            if (!is_string($id)||!is_int($revision)||!is_array($entries)) return Response::json(['ok'=>false,'error'=>['message'=>'Provide universe_id, expected_revision, and recipe entries.']],400);
            try { return Response::json(['ok'=>true,'document'=>$universeRecipeManager->save($id,$revision,$entries)]); } catch (Throwable $e) { $code=str_contains($e->getMessage(),'conflict')?409:400; return Response::json(['ok'=>false,'error'=>['message'=>$e->getMessage()]],$code); }
        });

        // Read-only game definitions are externalized to config/content/*.json and exposed through the API.
        $this->router->get('/api/content', static function () use ($config): Response {
            try { $content=self::developmentRequestAllowed($config)?ContentCatalog::allDocuments():ContentCatalog::clientDocuments(); return Response::json(['ok' => true, 'content' => $content]); }
            catch (Throwable $e) { Logger::error('Game content catalog request failed', ['exception' => $e::class, 'message' => $e->getMessage()]); return Response::json(['ok' => false, 'error' => ['code' => 'content_catalog_failed', 'message' => 'Game content definitions could not be loaded. Check CORE logs.']], 500); }
        });
        foreach (['items' => 'items', 'recipes' => 'recipes', 'discoveries' => 'discoveries', 'ship-modules' => 'ship_modules'] as $pathName => $catalogName) {
            $this->router->get('/api/content/' . $pathName, static function () use ($catalogName, $config): Response {
                try { $document=self::developmentRequestAllowed($config)?ContentCatalog::document($catalogName):ContentCatalog::clientDocument($catalogName); return Response::json(['ok' => true, 'catalog' => $catalogName, 'document' => $document]); }
                catch (Throwable $e) { Logger::error('Game content catalog request failed', ['catalog' => $catalogName, 'exception' => $e::class, 'message' => $e->getMessage()]); return Response::json(['ok' => false, 'error' => ['code' => 'content_catalog_failed', 'message' => 'Game content definitions could not be loaded. Check CORE logs.']], 500); }
            });
        }
        $this->router->get('/api/content/item-categories', static function (): Response {
            try { return Response::json(['ok' => true, 'catalog' => 'item_categories', 'document' => ContentCatalog::itemCategoriesDocument()]); }
            catch (Throwable $e) { Logger::error('Item category catalog request failed', ['exception' => $e::class, 'message' => $e->getMessage()]); return Response::json(['ok' => false, 'error' => ['code' => 'content_catalog_failed', 'message' => 'Item category definitions could not be loaded. Check CORE logs.']], 500); }
        });
        $this->router->get('/api/content/item-characteristics', static function (): Response {
            try { return Response::json(['ok' => true, 'catalog' => 'item_characteristics', 'document' => ContentCatalog::itemCharacteristicsDocument()]); }
            catch (Throwable $e) { Logger::error('Item characteristic schema request failed', ['exception' => $e::class, 'message' => $e->getMessage()]); return Response::json(['ok' => false, 'error' => ['code' => 'content_characteristics_failed', 'message' => 'Item characteristic definitions could not be loaded. Check CORE logs.']], 500); }
        });

        $characteristicManager = $this->services->get('content.characteristics');
        $this->router->post('/api/content/item-characteristics/validate', static function (Request $request) use ($characteristicManager, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['code'=>'content_management_disabled','message'=>'Content editing is available only in development mode from a local/private network.']],403);
            $body=$request->jsonBody(); $document=$body['document']??null;
            if (!is_array($document)) return Response::json(['ok'=>false,'error'=>['code'=>'invalid_content_request','message'=>'Provide a characteristic schema document.']],400);
            try { return Response::json(['ok'=>true,'validation'=>$characteristicManager->validate($document)]); }
            catch (Throwable $e) { Logger::warning('Characteristic schema validation failed',['message'=>$e->getMessage()]); return Response::json(['ok'=>false,'error'=>['code'=>'content_validation_failed','message'=>$e->getMessage()]],400); }
        });
        $this->router->post('/api/content/item-characteristics/save', static function (Request $request) use ($characteristicManager, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['code'=>'content_management_disabled','message'=>'Content editing is available only in development mode from a local/private network.']],403);
            $body=$request->jsonBody(); $revision=$body['expected_revision']??null; $document=$body['document']??null;
            if (!is_int($revision)||!is_array($document)) return Response::json(['ok'=>false,'error'=>['code'=>'invalid_content_request','message'=>'Provide expected_revision and a schema document.']],400);
            try { return Response::json(['ok'=>true,'saved'=>$characteristicManager->save($revision,$document)]); }
            catch (Throwable $e) { $message=$e->getMessage(); if (str_contains($message,'revision conflict')) return Response::json(['ok'=>false,'error'=>['code'=>'content_revision_conflict','message'=>$message]],409); Logger::warning('Characteristic schema save failed',['expected_revision'=>$revision,'message'=>$message]); return Response::json(['ok'=>false,'error'=>['code'=>'content_save_rejected','message'=>$message]],400); }
        });

        $materialCategoryManager = new \Core\Modules\MaterialCategoryManagementService(CORE_ROOT . '/config/content/material-categories.json', CORE_ROOT . '/storage/backups/content', CORE_ROOT . '/storage/data/universe-recipes');
        $this->router->get('/api/content/material-categories', static function () use ($materialCategoryManager, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['message'=>'Material category management is available only in development mode from a local/private network.']],403);
            try { return Response::json(['ok'=>true,'document'=>$materialCategoryManager->load()]); }
            catch (Throwable $e) { return Response::json(['ok'=>false,'error'=>['message'=>$e->getMessage()]],500); }
        });
        $this->router->post('/api/content/material-categories', static function (Request $request) use ($materialCategoryManager, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['message'=>'Material category management is available only in development mode from a local/private network.']],403);
            $body=$request->jsonBody(); $revision=$body['expected_revision']??null; $entries=$body['entries']??null;
            if (!is_int($revision)||!is_array($entries)) return Response::json(['ok'=>false,'error'=>['message'=>'Provide the current revision and material category definitions.']],400);
            try { return Response::json(['ok'=>true,'saved'=>$materialCategoryManager->save($revision,$entries)]); }
            catch (Throwable $e) { $message=$e->getMessage(); return Response::json(['ok'=>false,'error'=>['message'=>$message]],str_contains($message,'conflict')?409:400); }
        });

        $contentManager = $this->services->get('content.management');
        $itemAssetManager = new \Core\Modules\ItemAssetManagementService(CORE_ROOT, $contentManager);
        $this->router->post('/api/content/item-asset/upload', static function (Request $request) use ($itemAssetManager, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['code'=>'content_management_disabled','message'=>'Item asset uploads are available only from the local/private development Workbench.']],403);
            $itemId = is_string($_POST['item_id'] ?? null) ? trim($_POST['item_id']) : '';
            $kind = is_string($_POST['kind'] ?? null) ? trim($_POST['kind']) : '';
            try {
                $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
                $postLimit = trim((string)ini_get('post_max_size'));
                $postLimitBytes = self::iniSizeToBytes($postLimit);
                if ($contentLength > 0 && $postLimitBytes > 0 && $contentLength > $postLimitBytes && empty($_FILES)) {
                    return Response::json(['ok'=>false,'error'=>['code'=>'upload_post_limit','message'=>'The request exceeds PHP post_max_size (' . $postLimit . '). Set post_max_size above 105M and upload_max_filesize to at least 100M, then retry the upload. If the limit remains unchanged, verify that Apache allows PHP overrides in .htaccess.']],413);
                }
                if (!isset($_FILES['asset']) || !is_array($_FILES['asset'])) throw new \RuntimeException('Choose an SVG or GLB file first. If the request is large, check PHP post_max_size and upload_max_filesize.');
                $asset = $itemAssetManager->upload($itemId, $kind, $_FILES['asset']);
                return Response::json(['ok'=>true,'asset'=>$asset]);
            } catch (Throwable $e) {
                Logger::warning('Item asset upload rejected',['item_id'=>$itemId,'kind'=>$kind,'message'=>$e->getMessage()]);
                return Response::json(['ok'=>false,'error'=>['code'=>'item_asset_upload_rejected','message'=>$e->getMessage()]],400);
            }
        });
        $this->router->post('/api/content/item-asset/remove', static function (Request $request) use ($itemAssetManager, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['code'=>'content_management_disabled','message'=>'Item asset changes are available only from the local/private development Workbench.']],403);
            $body=$request->jsonBody(); $itemId=is_string($body['item_id']??null)?trim($body['item_id']):''; $kind=is_string($body['kind']??null)?trim($body['kind']):'';
            try { return Response::json(['ok'=>true,'asset'=>$itemAssetManager->remove($itemId,$kind)]); }
            catch(Throwable $e) { Logger::warning('Item asset removal rejected',['item_id'=>$itemId,'kind'=>$kind,'message'=>$e->getMessage()]); return Response::json(['ok'=>false,'error'=>['code'=>'item_asset_remove_rejected','message'=>$e->getMessage()]],400); }
        });
        $this->router->get('/api/content/item-asset', static function (Request $request) use ($itemAssetManager, $config): Response {
            $itemId=is_string($request->query('item_id'))?(string)$request->query('item_id'):''; $kind=is_string($request->query('kind'))?(string)$request->query('kind'):'';
            try {
                $asset=$itemAssetManager->read($itemId,$kind,self::developmentRequestAllowed($config));
                return new Response($asset['body'],200,['Content-Type'=>$asset['content_type'],'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'public, max-age=300','Content-Security-Policy'=>"default-src 'none'; sandbox"]);
            } catch(Throwable $e) { return Response::json(['ok'=>false,'error'=>['code'=>'item_asset_not_found','message'=>$e->getMessage()]],404); }
        });
        $this->router->post('/api/content/validate', static function (Request $request) use ($contentManager, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'content_management_disabled', 'message' => 'Content editing is available only in development mode from a local/private network.']], 403);
            $body = $request->jsonBody();
            $catalog = isset($body['catalog']) && is_string($body['catalog']) ? trim($body['catalog']) : '';
            $document = $body['document'] ?? null;
            if ($catalog === '' || !is_array($document)) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_content_request', 'message' => 'Provide an allow-listed catalog name and a JSON document object.']], 400);
            try { return Response::json(['ok' => true, 'validation' => $contentManager->validate($catalog, $document)]); }
            catch (Throwable $e) { Logger::warning('Game content draft validation failed', ['catalog' => $catalog, 'message' => $e->getMessage()]); return Response::json(['ok' => false, 'error' => ['code' => 'content_validation_failed', 'message' => $e->getMessage()]], 400); }
        });
        $this->router->post('/api/content/dependencies', static function (Request $request) use ($config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'content_management_disabled', 'message' => 'Content editing is available only in development mode from a local/private network.']], 403);
            $body = $request->jsonBody();
            $itemId = isset($body['item_id']) && is_string($body['item_id']) ? trim($body['item_id']) : '';
            if ($itemId === '') return Response::json(['ok' => false, 'error' => ['code' => 'invalid_content_request', 'message' => 'Provide an item_id for dependency analysis.']], 400);
            try {
                $dependencies = new \Core\Modules\ContentDependencyService(CORE_ROOT . '/config/content', CORE_ROOT . '/storage/data/universe-recipes', CORE_ROOT . '/config/content/mining.json', CORE_ROOT . '/storage/data/characters');
                return Response::json(['ok' => true, 'analysis' => $dependencies->forItem($itemId)]);
            } catch (Throwable $e) {
                Logger::warning('Content dependency analysis failed', ['item_id' => $itemId, 'message' => $e->getMessage()]);
                return Response::json(['ok' => false, 'error' => ['code' => 'content_dependency_analysis_failed', 'message' => 'Could not safely inspect all known content dependencies: ' . $e->getMessage()]], 400);
            }
        });

        $this->router->post('/api/content/save', static function (Request $request) use ($contentManager, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'content_management_disabled', 'message' => 'Content editing is available only in development mode from a local/private network.']], 403);
            $body = $request->jsonBody();
            $catalog = isset($body['catalog']) && is_string($body['catalog']) ? trim($body['catalog']) : '';
            $revision = $body['expected_revision'] ?? null;
            $document = $body['document'] ?? null;
            if ($catalog === '' || !is_int($revision) || !is_array($document)) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_content_request', 'message' => 'Provide catalog, integer expected_revision, and a JSON document object.']], 400);
            try { return Response::json(['ok' => true, 'saved' => $contentManager->save($catalog, $revision, $document)]); }
            catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) return Response::json(['ok' => false, 'error' => ['code' => 'content_revision_conflict', 'message' => $message]], 409);
                Logger::warning('Game content save failed', ['catalog' => $catalog, 'expected_revision' => $revision, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'content_save_rejected', 'message' => $message]], 400);
            }
        });


        $this->router->post('/api/world/clock', static function (Request $request) use ($config): Response {
            $body = $request->jsonBody();
            $universeId = trim((string)($body['universe_id'] ?? ''));
            $worldId = trim((string)($body['world_id'] ?? ''));
            $adjustHours = $body['adjust_hours'] ?? 0;
            if ($universeId === '' || $worldId === '' || !is_numeric($adjustHours)
                || !is_finite((float)$adjustHours) || abs((float)$adjustHours) > 24 * 365) {
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_clock_request']], 400);
            }
            try {
                $clock = \Core\Simulation\SimulationClock::update(
                    (string)$config['storage']['path'],
                    $universeId,
                    $worldId,
                    (float)$adjustHours * 3600
                );
                return Response::json(['ok' => true, 'clock' => $clock]);
            } catch (\Throwable $e) {
                \Core\Core\Logger::error('Simulation clock update failed', ['message' => $e->getMessage()]);
                return Response::json(['ok' => false, 'error' => ['code' => 'simulation_clock_unavailable', 'message' => 'Simulation time is temporarily unavailable. No time adjustment was applied.', 'request_id' => defined('CORE_REQUEST_ID') ? CORE_REQUEST_ID : null]], 503);
            }
        });

        $worldMaintenance = new \Core\Modules\Universe\WorldGenerationMaintenanceService($storage);
        $this->router->get('/api/admin/world-generation', static function (Request $request) use ($worldMaintenance, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['code'=>'world_maintenance_disabled','message'=>'World generation maintenance is available only from the local/private development Workbench.']],403);
            try {
                $universeId=trim((string)$request->query('universe_id',''));
                $systemId=trim((string)$request->query('system_id',''));
                $worldId=trim((string)$request->query('world_id',''));
                if ($worldId==='') return Response::json(['ok'=>true,'worlds'=>$worldMaintenance->listWorlds($universeId,$systemId)]);
                return Response::json(['ok'=>true,'inspection'=>$worldMaintenance->inspect($universeId,$systemId,$worldId)]);
            } catch (Throwable $e) {
                return Response::json(['ok'=>false,'error'=>['code'=>'world_inspection_failed','message'=>$e->getMessage()]],400);
            }
        });
        $this->router->post('/api/admin/world-generation', static function (Request $request) use ($worldMaintenance, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['code'=>'world_maintenance_disabled','message'=>'World generation maintenance is available only from the local/private development Workbench.']],403);
            $body=$request->jsonBody();
            try {
                $result=$worldMaintenance->run((string)($body['mode']??''),(string)($body['universe_id']??''),(string)($body['system_id']??''),(string)($body['world_id']??''),(int)($body['expected_revision']??0),'workbench');
                return Response::json(['ok'=>true,'result'=>$result]);
            } catch (Throwable $e) {
                $message=$e->getMessage();
                $status=str_contains($message,'revision changed')?409:400;
                Logger::warning('World generation maintenance rejected', ['message'=>$message]);
                return Response::json(['ok'=>false,'error'=>['code'=>'world_generation_maintenance_failed','message'=>$message]],$status);
            }
        });

        $this->router->get('/api/world/terrain', static function (Request $request) use ($storage): Response {
            $universeId = trim((string)$request->query('universe_id', ''));
            $systemId = trim((string)$request->query('system_id', ''));
            $worldId = trim((string)$request->query('world_id', ''));
            if ($universeId === '' || $systemId === '' || $worldId === '') {
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_terrain_request', 'message' => 'Provide universe_id, system_id, and world_id.']], 400);
            }
            \Core\Http\PlayerApiSecurity::startSession();
            $accountId = \Core\Http\PlayerApiSecurity::currentUserId();
            if ($accountId === null || !\Core\Http\PlayerApiSecurity::canAccessUniverse($storage, $universeId, $accountId)) {
                return Response::json(['ok' => false, 'error' => ['code' => 'universe_access_denied']], 403);
            }
            $universe = $storage->read('universes', $universeId);
            if (!is_array($universe) || (string)($universe['id'] ?? '') !== $universeId) {
                return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found']], 404);
            }
            $system = null;
            foreach (($universe['baseline']['systems'] ?? []) as $candidate) {
                if (is_array($candidate) && (string)($candidate['id'] ?? '') === $systemId) { $system = $candidate; break; }
            }
            if (!is_array($system)) return Response::json(['ok' => false, 'error' => ['code' => 'system_not_found']], 404);
            $worlds = (new \Core\Modules\Universe\WorldGenerator())->generateForSystem((string)($universe['seed'] ?? ''), $system);
            $world = null;
            foreach ($worlds as $candidate) {
                if ((string)($candidate['id'] ?? '') === $worldId) { $world = $candidate; break; }
            }
            if (!is_array($world)) return Response::json(['ok' => false, 'error' => ['code' => 'world_not_found']], 404);
            try {
                // Geography is the established physical reference; terrain and climate
                // are independent persistent world assets and never rewrite it.
                $geographyRecord = $storage->read('world_geography', $worldId);
                if (!is_array($geographyRecord) || !is_array($geographyRecord['geography'] ?? null)) {
                    $geography = (new \Core\Modules\Universe\PlanetaryGeographyGenerator())->generate($world);
                    $geographyRecord = $storage->createIfAbsent('world_geography', $worldId, [
                        'id' => $worldId, 'universe_id' => $universeId, 'system_id' => $systemId,
                        'world_id' => $worldId, 'created_at' => gmdate('c'), 'geography' => $geography,
                    ]);
                }
                $storedGeography = $geographyRecord['geography'] ?? null;
                $storedGeographyWorld = is_array($storedGeography) && is_array($storedGeography['world'] ?? null)
                    ? $storedGeography['world'] : [];
                if ((string)($geographyRecord['universe_id'] ?? '') !== $universeId
                    || (string)($geographyRecord['system_id'] ?? '') !== $systemId
                    || !is_array($storedGeography)
                    || ((string)($storedGeographyWorld['id'] ?? '') !== '' && (string)$storedGeographyWorld['id'] !== $worldId)
                    || ((string)($storedGeographyWorld['seed'] ?? '') !== '' && (string)$storedGeographyWorld['seed'] !== (string)($world['seed'] ?? ''))) {
                    return Response::json(['ok' => false, 'error' => ['code' => 'geography_record_conflict', 'message' => 'Saved geography identity does not match the selected world. No saved data was changed.']], 409);
                }
                $terrain = $storage->read('world_terrain', $worldId);
                if ($terrain === null) {
                    $definition = (new \Core\Modules\Universe\PlanetaryTerrainGenerator())->generate($world, $geographyRecord['geography']);
                    $terrain = $storage->createIfAbsent('world_terrain', $worldId, [
                        'id' => $worldId, 'universe_id' => $universeId, 'system_id' => $systemId,
                        'world_id' => $worldId, 'created_at' => gmdate('c'), 'terrain' => $definition,
                    ]);
                }
                $climate = $storage->read('world_climate', $worldId);
                if ($climate === null) {
                    $definition = (new \Core\Modules\Universe\PlanetaryClimateGenerator())->generate($world, $geographyRecord['geography']);
                    $climate = $storage->createIfAbsent('world_climate', $worldId, [
                        'id' => $worldId, 'universe_id' => $universeId, 'system_id' => $systemId,
                        'world_id' => $worldId, 'created_at' => gmdate('c'), 'climate' => $definition,
                    ]);
                }
                foreach ([['record' => $terrain, 'key' => 'terrain'], ['record' => $climate, 'key' => 'climate']] as $entry) {
                    $definition = $entry['record'][$entry['key']] ?? null;
                    $definitionWorld = is_array($definition) && is_array($definition['world'] ?? null)
                        ? $definition['world'] : [];
                    if ((string)($entry['record']['universe_id'] ?? '') !== $universeId
                        || (string)($entry['record']['system_id'] ?? '') !== $systemId
                        || !is_array($definition)
                        || ((string)($definitionWorld['id'] ?? '') !== '' && (string)$definitionWorld['id'] !== $worldId)
                        || ((string)($definitionWorld['seed'] ?? '') !== '' && (string)$definitionWorld['seed'] !== (string)($world['seed'] ?? ''))) {
                        return Response::json(['ok' => false, 'error' => ['code' => $entry['key'] . '_record_conflict', 'message' => 'Saved ' . $entry['key'] . ' identity does not match the selected world. No saved data was changed.']], 409);
                    }
                }
                return Response::json([
                    'ok' => true,
                    'terrain' => $terrain['terrain'],
                    'climate' => $climate['climate'],
                    'terrain_asset' => 'storage/data/world_terrain/' . $worldId . '.json',
                    'climate_asset' => 'storage/data/world_climate/' . $worldId . '.json',
                ]);
            } catch (\Throwable $e) {
                \Core\Core\Logger::error('Planetary terrain assets could not be loaded', ['world_id' => $worldId, 'message' => $e->getMessage()]);
                return Response::json(['ok' => false, 'error' => ['code' => 'terrain_generation_failed', 'message' => 'Planetary terrain data could not be generated or loaded.']], 500);
            }
        });

        $this->router->get('/api/world/geography', static function (Request $request) use ($storage): Response {
            $universeId = trim((string)$request->query('universe_id', ''));
            $systemId = trim((string)$request->query('system_id', ''));
            $worldId = trim((string)$request->query('world_id', ''));
            if ($universeId === '' || $systemId === '' || $worldId === '') {
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_geography_request', 'message' => 'Provide universe_id, system_id, and world_id.']], 400);
            }
            \Core\Http\PlayerApiSecurity::startSession();
            $accountId = \Core\Http\PlayerApiSecurity::currentUserId();
            if ($accountId === null || !\Core\Http\PlayerApiSecurity::canAccessUniverse($storage, $universeId, $accountId)) {
                return Response::json(['ok' => false, 'error' => ['code' => 'universe_access_denied']], 403);
            }
            $universe = $storage->read('universes', $universeId);
            if (!is_array($universe) || (string)($universe['id'] ?? '') !== $universeId) {
                return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found']], 404);
            }
            $system = null;
            foreach (($universe['baseline']['systems'] ?? []) as $candidate) {
                if (is_array($candidate) && (string)($candidate['id'] ?? '') === $systemId) { $system = $candidate; break; }
            }
            if (!is_array($system)) return Response::json(['ok' => false, 'error' => ['code' => 'system_not_found']], 404);
            $worlds = (new \Core\Modules\Universe\WorldGenerator())->generateForSystem((string)($universe['seed'] ?? ''), $system);
            $world = null;
            foreach ($worlds as $candidate) {
                if ((string)($candidate['id'] ?? '') === $worldId) { $world = $candidate; break; }
            }
            if (!is_array($world)) return Response::json(['ok' => false, 'error' => ['code' => 'world_not_found']], 404);
            try {
                // Return an established baseline before invoking the current generator.
                // This keeps saved worlds stable even after future generator changes.
                $record = $storage->read('world_geography', $worldId);
                if ($record === null) {
                    $generated = (new \Core\Modules\Universe\PlanetaryGeographyGenerator())->generate($world);
                    $record = $storage->createIfAbsent('world_geography', $worldId, [
                        'id' => $worldId,
                        'universe_id' => $universeId,
                        'system_id' => $systemId,
                        'world_id' => $worldId,
                        'created_at' => gmdate('c'),
                        'geography' => $generated,
                    ]);
                }

                $storedGeography = $record['geography'] ?? null;
                $storedWorld = is_array($storedGeography) && is_array($storedGeography['world'] ?? null)
                    ? $storedGeography['world'] : [];
                if ((string)($record['universe_id'] ?? '') !== $universeId
                    || (string)($record['system_id'] ?? '') !== $systemId
                    || (string)($record['world_id'] ?? '') !== $worldId
                    || !is_array($storedGeography)
                    || ((string)($storedWorld['id'] ?? '') !== '' && (string)$storedWorld['id'] !== $worldId)
                    || ((string)($storedWorld['seed'] ?? '') !== '' && (string)$storedWorld['seed'] !== (string)($world['seed'] ?? ''))) {
                    return Response::json(['ok' => false, 'error' => ['code' => 'geography_record_conflict', 'message' => 'Saved geography identity does not match the selected world. No saved data was changed.']], 409);
                }

                return Response::json(['ok' => true, 'geography' => $storedGeography]);
            } catch (Throwable $e) {
                return Response::json(['ok' => false, 'error' => ['code' => 'geography_generation_failed', 'message' => $e->getMessage()]], 400);
            }
        });

        $this->router->get('/api/universe/preview', static function (Request $request) use ($universeService): Response {
            $seed = trim((string)$request->query('seed', ''));
            if ($seed === '') {
                Logger::warning('Request validation failed', [
                    'method' => $request->method(),
                    'path' => $request->path(),
                    'error_code' => 'missing_seed',
                    'message' => 'Required query parameter seed was missing or empty.',
                ]);
                return Response::json([
                    'ok' => false,
                    'error' => ['code' => 'missing_seed', 'message' => 'Provide a seed query parameter.'],
                ], 400);
            }

            $settings = [];
            $rawSettings = $request->query('settings', '');
            if (is_string($rawSettings) && $rawSettings !== '') { try { $decoded = json_decode($rawSettings, true, 512, JSON_THROW_ON_ERROR); if (!is_array($decoded)) throw new \RuntimeException('Settings must be a JSON object.'); $settings = $decoded; } catch (\Throwable $e) { return Response::json(['ok' => false, 'error' => ['code' => 'invalid_universe_settings', 'message' => 'Universe settings must be a valid JSON object.']], 400); } }
            try { return Response::json(['ok' => true, 'universe' => $universeService->preview($seed, $settings)]); } catch (\Throwable $e) { return Response::json(['ok' => false, 'error' => ['code' => 'invalid_universe_settings', 'message' => $e->getMessage()]], 400); }
        });

        $this->router->post('/api/universe', static function (Request $request) use ($universeService): Response {
            $body = $request->jsonBody();
            $seed = isset($body['seed']) && is_string($body['seed']) ? trim($body['seed']) : '';
            $settings = is_array($body['settings'] ?? null) ? $body['settings'] : [];

            if ($seed === '') {
                Logger::warning('Request validation failed', [
                    'method' => $request->method(),
                    'path' => $request->path(),
                    'error_code' => 'missing_seed',
                    'message' => 'JSON body must contain a non-empty string seed.',
                ]);
                return Response::json([
                    'ok' => false,
                    'error' => ['code' => 'missing_seed', 'message' => 'JSON body must contain a non-empty string "seed".'],
                ], 400);
            }

            try {
                return Response::json(['ok' => true, 'universe' => $universeService->createOrLoad($seed, $settings)], 201);
            } catch (Throwable $e) {
                Logger::error('Universe create/load failed', ['exception' => $e::class, 'message' => $e->getMessage()]);
                return Response::json([
                    'ok' => false,
                    'error' => ['code' => 'internal_error', 'message' => 'The universe could not be saved. Check the application log.'],
                ], 500);
            }
        });

        $this->router->post('/api/universe/lifecycle', static function (Request $request) use ($universeLifecycleService): Response {
            $body = $request->jsonBody();
            $universeId = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            $action = isset($body['action']) && is_string($body['action']) ? trim($body['action']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $action === '' || !is_int($expectedRevision)) {
                Logger::warning('Universe lifecycle request validation failed', ['error_code' => 'invalid_universe_lifecycle_request']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_universe_lifecycle_request', 'message' => 'Provide universe_id, action, and integer expected_revision.']], 400);
            }
            try {
                $result = $universeLifecycleService->apply($universeId, $action, $expectedRevision);
                Logger::info('Universe lifecycle changed', ['universe_id' => $universeId, 'action' => $action, 'status' => $result['lifecycle_status'], 'revision' => $result['universe']['lifecycle']['revision'] ?? 0]);
                return Response::json(['ok' => true] + $result);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) {
                    Logger::warning('Universe lifecycle revision conflict', ['universe_id' => $universeId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                }
                if (str_contains($message, 'required') || str_contains($message, 'Action must') || str_contains($message, 'Expected universe lifecycle revision')) {
                    Logger::warning('Universe lifecycle action rejected', ['universe_id' => $universeId, 'action' => $action, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'invalid_universe_lifecycle_action', 'message' => $message]], 400);
                }
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $message]], 404);
                Logger::error('Universe lifecycle update failed', ['universe_id' => $universeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'universe_lifecycle_failed', 'message' => 'The universe lifecycle could not be updated. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/universe/state', static function (Request $request) use ($universeService, $config): Response {
            $environment = (string)($config['app']['environment'] ?? 'production');
            $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            $isPrivate = $remote === '127.0.0.1' || $remote === '::1'
                || preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)/', $remote) === 1
                || preg_match('/^(fc|fd)[0-9a-f:]*$/i', $remote) === 1;
            if ($environment !== 'development' || !$isPrivate) {
                Logger::warning('Development state API access denied', ['remote_addr' => $remote, 'environment' => $environment]);
                return Response::json(['ok' => false, 'error' => ['code' => 'state_api_disabled', 'message' => 'State updates are available only in development mode from a local/private network.']], 403);
            }

            $body = $request->jsonBody();
            $universeId = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            $change = $body['change'] ?? null;
            if ($universeId === '' || !is_int($expectedRevision) || !is_array($change)) {
                Logger::warning('Request validation failed', ['method' => $request->method(), 'path' => $request->path(), 'error_code' => 'invalid_state_request']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_state_request', 'message' => 'Provide universe_id, integer expected_revision, and a change object.']], 400);
            }
            try {
                $universe = $universeService->updateState($universeId, $expectedRevision, $change);
                return Response::json(['ok' => true, 'universe_id' => $universe['id'], 'state' => $universe['state']]);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_starts_with($message, 'Revision conflict:')) {
                    Logger::warning('Universe state revision conflict', ['universe_id' => $universeId, 'expected_revision' => $expectedRevision, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                }
                if (str_contains($message, 'must ') || str_contains($message, 'cannot be empty') || str_contains($message, 'exceeds') || str_contains($message, 'Universe is disabled') || str_contains($message, 'Universe is locked')) {
                    Logger::warning('Universe state change rejected', ['universe_id' => $universeId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'invalid_change', 'message' => $message]], 400);
                }
                Logger::error('Universe state update failed', ['universe_id' => $universeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'state_update_failed', 'message' => 'The universe state could not be updated. Check CORE logs.']], 500);
            }
        });

        $this->router->get('/api/navigation', static function (Request $request) use ($characterService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) {
                Logger::warning('Navigation API access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'navigation_api_disabled', 'message' => 'Navigation data is available only in development mode from a local/private network.']], 403);
            }
            $universeId = $request->query('universe_id', '');
            if (!is_string($universeId) || trim($universeId) === '') return Response::json(['ok' => false, 'error' => ['code' => 'missing_universe_id', 'message' => 'Provide a universe_id query parameter.']], 400);
            try {
                return Response::json(['ok' => true, 'universe_id' => trim($universeId), 'navigation' => $characterService->navigationForUniverse($universeId)]);
            } catch (Throwable $e) {
                if (str_contains($e->getMessage(), 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $e->getMessage()]], 404);
                Logger::error('Navigation graph generation failed', ['universe_id' => $universeId, 'exception' => $e::class, 'message' => $e->getMessage()]);
                return Response::json(['ok' => false, 'error' => ['code' => 'navigation_failed', 'message' => 'Navigation data could not be generated. Check CORE logs.']], 500);
            }
        });

        $this->router->get('/api/navigation/route', static function (Request $request) use ($routeService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) {
                Logger::warning('Route planning API access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'route_api_disabled', 'message' => 'Route planning is available only in development mode from a local/private network.']], 403);
            }
            $universeId = $request->query('universe_id', '');
            $fromSystemId = $request->query('from_system_id', '');
            $toSystemId = $request->query('to_system_id', '');
            if (!is_string($universeId) || trim($universeId) === '' || !is_string($fromSystemId) || trim($fromSystemId) === '' || !is_string($toSystemId) || trim($toSystemId) === '') {
                Logger::warning('Route planning validation failed', ['error_code' => 'invalid_route_request']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_route_request', 'message' => 'Provide a universe_id, from_system_id, and to_system_id.']], 400);
            }
            try {
                return Response::json($routeService->plan($universeId, $fromSystemId, $toSystemId));
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'does not exist')) {
                    Logger::warning('Route planning rejected: universe not found', ['universe_id' => trim($universeId), 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $message]], 404);
                }
                if (str_contains($message, 'endpoints') || str_contains($message, 'No route')) {
                    Logger::warning('Route planning rejected', ['universe_id' => trim($universeId), 'from_system_id' => trim($fromSystemId), 'to_system_id' => trim($toSystemId), 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'invalid_route', 'message' => $message]], 400);
                }
                Logger::error('Route planning failed', ['universe_id' => trim($universeId), 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'route_planning_failed', 'message' => 'Route could not be planned. Check CORE logs.']], 500);
            }
        });

        // Universe-scoped administrative character management. These endpoints are
        // development Workbench operations and deliberately do not apply player
        // universe enable/lock gates; every mutation remains revision checked.
        $this->router->get('/api/admin/characters', static function (Request $request) use ($characterAdministrationService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'character_admin_disabled', 'message' => 'Character administration is available only from the local/private development Workbench.']], 403);
            $universeId = $request->query('universe_id', '');
            $pageValue = $request->query('page', '1');
            $search = $request->query('q', '');
            $filter = $request->query('filter', 'all');
            if (!is_string($universeId) || !is_string($search) || !is_string($filter)) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_character_admin_query', 'message' => 'Provide string universe_id, q and filter values.']], 400);
            $page = filter_var($pageValue, FILTER_VALIDATE_INT);
            if ($page === false || $page < 1) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_page', 'message' => 'Page must be a positive integer.']], 400);
            try { return Response::json(['ok' => true] + $characterAdministrationService->page($universeId, (int)$page, $search, $filter)); }
            catch (Throwable $e) {
                $message = $e->getMessage();
                $status = str_contains($message, 'does not exist') ? 404 : 400;
                Logger::warning('Workbench character listing rejected', ['universe_id' => $universeId, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_admin_list_failed', 'message' => $message]], $status);
            }
        });

        $this->router->get('/api/admin/characters/options', static function (Request $request) use ($characterAdministrationService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'character_admin_disabled', 'message' => 'Character administration is available only from the local/private development Workbench.']], 403);
            $universeId = $request->query('universe_id', '');
            if (!is_string($universeId) || trim($universeId) === '') return Response::json(['ok' => false, 'error' => ['code' => 'missing_universe_id', 'message' => 'A managed universe is required.']], 400);
            try { return Response::json(['ok' => true] + $characterAdministrationService->locationOptions($universeId)); }
            catch (Throwable $e) { $message = $e->getMessage(); return Response::json(['ok' => false, 'error' => ['code' => 'character_location_options_failed', 'message' => $message]], str_contains($message, 'does not exist') ? 404 : 400); }
        });

        $this->router->get('/api/admin/characters/inventory', static function (Request $request) use ($characterAdministrationService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'character_admin_disabled', 'message' => 'Character administration is available only from the local/private development Workbench.']], 403);
            $universeId = $request->query('universe_id', '');
            $characterId = $request->query('character_id', '');
            if (!is_string($universeId) || !is_string($characterId) || trim($universeId) === '' || trim($characterId) === '') return Response::json(['ok' => false, 'error' => ['code' => 'invalid_inventory_query', 'message' => 'Provide universe_id and character_id.']], 400);
            try { return Response::json(['ok' => true] + $characterAdministrationService->inventory($universeId, $characterId)); }
            catch (Throwable $e) { $message = $e->getMessage(); return Response::json(['ok' => false, 'error' => ['code' => 'character_inventory_read_failed', 'message' => $message]], str_contains($message, 'does not exist') ? 404 : 400); }
        });

        $this->router->post('/api/admin/characters/inventory', static function (Request $request) use ($characterAdministrationService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'character_admin_disabled', 'message' => 'Character administration is available only from the local/private development Workbench.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
            $itemId = is_string($body['item_id'] ?? null) ? trim($body['item_id']) : '';
            $action = is_string($body['action'] ?? null) ? trim($body['action']) : '';
            $quantity = $body['quantity'] ?? null;
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || $itemId === '' || !is_int($quantity) || !is_int($expectedRevision) || !in_array($action, ['grant', 'remove'], true)) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_inventory_change', 'message' => 'Provide universe_id, character_id, item_id, action, integer quantity and integer expected_revision.']], 400);
            try { return Response::json(['ok' => true] + $characterAdministrationService->changeInventory($universeId, $characterId, $itemId, $quantity, $action, $expectedRevision)); }
            catch (Throwable $e) { $message = $e->getMessage(); $status = str_contains($message, 'revision conflict') ? 409 : (str_contains($message, 'does not exist') ? 404 : 400); return Response::json(['ok' => false, 'error' => ['code' => 'character_inventory_change_rejected', 'message' => $message]], $status); }
        });

        $this->router->post('/api/admin/characters/location', static function (Request $request) use ($characterAdministrationService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'character_admin_disabled', 'message' => 'Character administration is available only from the local/private development Workbench.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
            $constellationId = is_string($body['constellation_id'] ?? null) ? trim($body['constellation_id']) : '';
            $systemId = is_string($body['system_id'] ?? null) ? trim($body['system_id']) : '';
            $worldId = is_string($body['world_id'] ?? null) ? trim($body['world_id']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || $constellationId === '' || $systemId === '' || $worldId === '' || !is_int($expectedRevision)) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_admin_character_location', 'message' => 'Provide universe_id, character_id, constellation_id, system_id, world_id and integer expected_revision.']], 400);
            try {
                $character = $characterAdministrationService->updateLocation($universeId, $characterId, $constellationId, $systemId, $worldId, $expectedRevision);
                Logger::info('Workbench character location changed', ['universe_id' => $universeId, 'character_id' => $characterId, 'constellation_id' => $constellationId, 'system_id' => $systemId, 'world_id' => $worldId, 'revision' => $character['revision'] ?? null]);
                return Response::json(['ok' => true, 'character' => $character]);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'character_or_universe_not_found', 'message' => $message]], 404);
                return Response::json(['ok' => false, 'error' => ['code' => 'admin_character_location_rejected', 'message' => $message]], 400);
            }
        });

        $this->router->post('/api/admin/characters/lifecycle', static function (Request $request) use ($characterAdministrationService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'character_admin_disabled', 'message' => 'Character administration is available only from the local/private development Workbench.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
            $action = is_string($body['action'] ?? null) ? trim($body['action']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || !in_array($action, ['enable', 'disable'], true) || !is_int($expectedRevision)) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_admin_character_lifecycle', 'message' => 'Provide universe_id, character_id, action enable or disable, and integer expected_revision.']], 400);
            try {
                $character = $characterAdministrationService->setEnabled($universeId, $characterId, $action === 'enable', $expectedRevision);
                Logger::info('Workbench character player access changed', ['universe_id' => $universeId, 'character_id' => $characterId, 'action' => $action, 'revision' => $character['revision'] ?? null]);
                return Response::json(['ok' => true, 'action' => $action, 'character' => $character, 'record_preserved' => true]);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'character_or_universe_not_found', 'message' => $message]], 404);
                return Response::json(['ok' => false, 'error' => ['code' => 'admin_character_lifecycle_rejected', 'message' => $message]], 400);
            }
        });

        $this->router->post('/api/admin/characters/archive', static function (Request $request) use ($characterAdministrationService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'character_admin_disabled', 'message' => 'Character administration is available only from the local/private development Workbench.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
            $action = is_string($body['action'] ?? null) ? trim($body['action']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || !in_array($action, ['delete', 'restore'], true) || !is_int($expectedRevision)) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_admin_character_archive', 'message' => 'Provide universe_id, character_id, action delete or restore, and integer expected_revision.']], 400);
            try {
                $character = $characterAdministrationService->setDeleted($universeId, $characterId, $action === 'delete', $expectedRevision);
                Logger::warning('Workbench character soft-delete state changed', ['universe_id' => $universeId, 'character_id' => $characterId, 'action' => $action, 'revision' => $character['revision'] ?? null]);
                return Response::json(['ok' => true, 'action' => $action, 'character' => $character, 'record_preserved' => true]);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'character_or_universe_not_found', 'message' => $message]], 404);
                return Response::json(['ok' => false, 'error' => ['code' => 'admin_character_archive_rejected', 'message' => $message]], 400);
            }
        });

        $this->router->post('/api/admin/characters/create', static function (Request $request) use ($characterService, $config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'character_admin_disabled', 'message' => 'Character administration is available only from the local/private development Workbench.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $name = is_string($body['name'] ?? null) ? trim($body['name']) : '';
            $role = is_string($body['role'] ?? null) ? trim($body['role']) : 'Explorer';
            if ($universeId === '' || $name === '') return Response::json(['ok' => false, 'error' => ['code' => 'invalid_admin_character_create', 'message' => 'A managed universe and character name are required.']], 400);
            try {
                // This is an administrative create, so player disable/lock state does not block it.
                $character = $characterService->create($universeId, $name, $role, 'human', [], null, null, [], null, true);
                Logger::info('Character created by Workbench administrator', ['universe_id' => $universeId, 'character_id' => $character['id'] ?? null]);
                return Response::json(['ok' => true, 'character' => $character], 201);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $message]], 404);
                Logger::warning('Workbench character creation rejected', ['universe_id' => $universeId, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'admin_character_create_rejected', 'message' => $message]], 400);
            }
        });

        $this->router->post('/api/characters/inventory/stack', static function (Request $request) use ($inventoryService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) {
                return Response::json(['ok' => false, 'error' => ['code' => 'inventory_api_disabled', 'message' => 'Inventory management requires an authenticated player session.']], 403);
            }

            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || !is_int($expectedRevision) || $expectedRevision < 0) {
                return Response::json(['ok' => false, 'error' => [
                    'code' => 'invalid_inventory_stack_request',
                    'message' => 'Provide universe_id, character_id, and a non-negative integer expected_revision.',
                ]], 400);
            }

            try {
                $result = $inventoryService->stack($universeId, $characterId, $expectedRevision);
                return Response::json(['ok' => true] + $result);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) {
                    return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                }
                if (str_contains($message, 'does not exist') || str_contains($message, 'not found')) {
                    return Response::json(['ok' => false, 'error' => ['code' => 'inventory_target_not_found', 'message' => $message]], 404);
                }
                if (str_contains($message, 'required') || str_contains($message, 'must be') || str_contains($message, 'does not belong')
                    || str_contains($message, 'disabled') || str_contains($message, 'locked') || str_contains($message, 'not playable')) {
                    return Response::json(['ok' => false, 'error' => ['code' => 'inventory_stack_rejected', 'message' => $message]], 409);
                }
                Logger::error('Character inventory stack failed', [
                    'universe_id' => $universeId, 'character_id' => $characterId,
                    'exception' => $e::class, 'message' => $message,
                ]);
                return Response::json(['ok' => false, 'error' => [
                    'code' => 'inventory_stack_failed',
                    'message' => 'Inventory stacks could not be consolidated. Check CORE logs.',
                ]], 500);
            }
        });

        $this->router->get('/api/characters/skills', static function (Request $request) use ($skillService, $characterService, $moduleManagementService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'skills_api_disabled', 'message' => 'Character skills are available only in development mode from a local/private network.']], 403);
            $characterId = $request->query('character_id', '');
            if (!is_string($characterId) || trim($characterId) === '') return Response::json(['ok' => false, 'error' => ['code' => 'missing_character_id', 'message' => 'Provide a character_id query parameter.']], 400);
            try {
                $characterRecord = $characterService->getById(trim($characterId));
                $activeUniverseId = \Core\Modules\Characters\CharacterUniverseContext::activeUniverseId($characterRecord);
                if (!$moduleManagementService->isEnabled($activeUniverseId, 'core.skills')) return Response::json(['ok' => false, 'error' => ['code' => 'module_disabled', 'message' => 'Skills are disabled for this universe. Existing skill progression is preserved.']], 409);
                return Response::json(['ok' => true, 'character_id' => trim($characterId), 'skills' => $skillService->getSheet($characterId)]);
            }
            catch (Throwable $e) {
                if (str_contains($e->getMessage(), 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'character_not_found', 'message' => $e->getMessage()]], 404);
                Logger::error('Character skills read failed', ['character_id' => $characterId, 'exception' => $e::class, 'message' => $e->getMessage()]);
                return Response::json(['ok' => false, 'error' => ['code' => 'skills_read_failed', 'message' => 'Character skills could not be loaded. Check CORE logs.']], 500);
            }
        });

        $this->router->get('/api/mining/deposits', static function (Request $request) use ($miningService, $moduleManagementService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'mining_api_disabled', 'message' => 'Mining is available only in development mode from a local/private network.']], 403);
            $universeId = $request->query('universe_id', '');
            $characterId = $request->query('character_id', '');
            $worldId = $request->query('world_id', '');
            if (!is_string($universeId) || !is_string($characterId) || !is_string($worldId) || trim($universeId) === '' || trim($characterId) === '' || trim($worldId) === '') {
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_mining_request', 'message' => 'Provide universe_id, character_id, and world_id.']], 400);
            }
            try {
                if (!$moduleManagementService->isEnabled(trim($universeId), 'core.mining')) return Response::json(['ok' => false, 'error' => ['code' => 'module_disabled', 'message' => 'Planetary Surveying & Hand Mining are disabled for this universe. Existing mining records and inventory are preserved.']], 409);
                return Response::json(['ok' => true] + $miningService->status($universeId, $characterId, $worldId));
            }
            catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'mining_target_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'required') || str_contains($message, 'not belong') || str_contains($message, 'not valid') || str_contains($message, 'no current') || str_contains($message, 'gas giant') || str_contains($message, 'No mining deposits') || str_contains($message, 'resource') || str_contains($message, 'hand-sampled') || str_contains($message, 'disabled') || str_contains($message, 'locked')) return Response::json(['ok' => false, 'error' => ['code' => 'mining_unavailable', 'message' => $message]], 409);
                Logger::error('Mining deposit read failed', ['character_id' => $characterId, 'world_id' => $worldId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'mining_read_failed', 'message' => 'Mining deposits could not be loaded. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/mining/surface-extract', static function (Request $request) use ($miningService, $moduleManagementService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'mining_api_disabled', 'message' => 'Surface harvesting is available only in development mode from a local/private network.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
            $worldId = is_string($body['world_id'] ?? null) ? trim($body['world_id']) : '';
            $nodeId = is_string($body['node_id'] ?? null) ? trim($body['node_id']) : '';
            $quantity = $body['quantity'] ?? 1;
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || $worldId === '' || $nodeId === '' || !is_int($quantity) || !is_int($expectedRevision)) {
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_surface_harvest', 'message' => 'Provide universe_id, character_id, world_id, node_id, integer quantity, and expected_revision.']], 400);
            }
            try {
                if (!$moduleManagementService->isEnabled($universeId, 'core.mining')) return Response::json(['ok' => false, 'error' => ['code' => 'module_disabled', 'message' => 'Surface harvesting is disabled for this universe. Existing surface patches and inventory are preserved.']], 409);
                return Response::json(['ok' => true] + $miningService->extractSurfaceNode($universeId, $characterId, $worldId, $nodeId, $quantity, $expectedRevision));
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                if (str_contains($message, 'does not exist') || str_contains($message, 'not found')) return Response::json(['ok' => false, 'error' => ['code' => 'surface_node_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'required') || str_contains($message, 'must be') || str_contains($message, 'exhausted') || str_contains($message, 'not belong') || str_contains($message, 'disabled') || str_contains($message, 'locked')) return Response::json(['ok' => false, 'error' => ['code' => 'surface_harvest_rejected', 'message' => $message]], 409);
                Logger::error('Surface resource harvest failed', ['character_id' => $characterId, 'world_id' => $worldId, 'node_id' => $nodeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'surface_harvest_failed', 'message' => 'Surface resource harvesting could not be saved. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/mining/survey', static function (Request $request) use ($miningService, $moduleManagementService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'mining_api_disabled', 'message' => 'Mining is available only in development mode from a local/private network.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
            $worldId = is_string($body['world_id'] ?? null) ? trim($body['world_id']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            $latitude = $body['latitude'] ?? 0;
            $longitude = $body['longitude'] ?? 0;
            $resourceId = is_string($body['resource_id'] ?? null) ? trim($body['resource_id']) : '';
            if ($universeId === '' || $characterId === '' || $worldId === '' || $resourceId === '' || !is_int($expectedRevision)
                || !is_numeric($latitude) || !is_numeric($longitude)
                || !is_finite((float)$latitude) || !is_finite((float)$longitude)
                || (float)$latitude < -90 || (float)$latitude > 90 || (float)$longitude < -180 || (float)$longitude > 180) {
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_mining_survey', 'message' => 'Provide universe_id, character_id, world_id, resource_id, integer expected_revision, and valid latitude/longitude coordinates.']], 400);
            }
            try {
                if (!$moduleManagementService->isEnabled($universeId, 'core.mining')) return Response::json(['ok' => false, 'error' => ['code' => 'module_disabled', 'message' => 'Planetary Surveying & Hand Mining are disabled for this universe. Existing surveys and resource records are preserved.']], 409);
                $result = $miningService->survey($universeId, $characterId, $worldId, $resourceId, $expectedRevision, (float)$latitude, (float)$longitude);
                Logger::info('Planetary resource survey completed', ['character_id' => $characterId, 'world_id' => $worldId, 'resource_id' => $resourceId, 'survey_status' => $result['survey_status'], 'deposits' => count($result['deposits']), 'new_area' => $result['new_area'], 'revision' => $result['character_revision']]);
                return Response::json(['ok' => true] + $result);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'mining_target_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'required') || str_contains($message, 'not belong') || str_contains($message, 'not valid') || str_contains($message, 'gas giant') || str_contains($message, 'No mining deposits') || str_contains($message, 'resource') || str_contains($message, 'hand-sampled') || str_contains($message, 'disabled') || str_contains($message, 'locked')) return Response::json(['ok' => false, 'error' => ['code' => 'mining_survey_rejected', 'message' => $message]], 409);
                Logger::error('Planetary resource survey failed', ['character_id' => $characterId, 'world_id' => $worldId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'mining_survey_failed', 'message' => 'The planetary survey could not be saved. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/mining/equip-scanner', static function (Request $request) use ($miningService, $moduleManagementService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'mining_api_disabled', 'message' => 'Mining is available only in development mode from a local/private network.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            $equipped = $body['equipped'] ?? null;
            if ($universeId === '' || $characterId === '' || !is_int($expectedRevision) || !is_bool($equipped)) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_scanner_equipment', 'message' => 'Provide universe_id, character_id, expected_revision, and equipped boolean.']], 400);
            try {
                if (!$moduleManagementService->isEnabled($universeId, 'core.mining')) return Response::json(['ok' => false, 'error' => ['code' => 'module_disabled', 'message' => 'Planetary surveying is disabled for this universe.']], 409);
                return Response::json(['ok' => true] + $miningService->setScannerEquipped($universeId, $characterId, $expectedRevision, $equipped));
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict') || str_contains($message, 'does not own') || str_contains($message, 'not belong') || str_contains($message, 'disabled') || str_contains($message, 'locked')) return Response::json(['ok' => false, 'error' => ['code' => 'scanner_equipment_rejected', 'message' => $message]], 409);
                Logger::error('Scanner equipment update failed', ['character_id' => $characterId, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'scanner_equipment_failed', 'message' => 'Scanner equipment could not be updated.']], 500);
            }
        });

        $this->router->post('/api/mining/extract', static function (Request $request) use ($miningService, $moduleManagementService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'mining_api_disabled', 'message' => 'Mining is available only in development mode from a local/private network.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
            $worldId = is_string($body['world_id'] ?? null) ? trim($body['world_id']) : '';
            $depositId = is_string($body['deposit_id'] ?? null) ? trim($body['deposit_id']) : '';
            $resourceId = is_string($body['resource_id'] ?? null) ? trim($body['resource_id']) : '';
            $quantity = $body['quantity'] ?? 10;
            $expectedRevision = $body['expected_revision'] ?? null;
            $surveyRow = $body['survey_row'] ?? null;
            $surveyColumn = $body['survey_column'] ?? null;
            $validSurveySquare = ($surveyRow === null && $surveyColumn === null)
                || (is_int($surveyRow) && $surveyRow >= 0 && is_int($surveyColumn) && $surveyColumn >= 0);
            if ($universeId === '' || $characterId === '' || $worldId === '' || $depositId === '' || $resourceId === '' || !is_int($quantity) || !is_int($expectedRevision) || !$validSurveySquare) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_mining_extraction', 'message' => 'Provide universe_id, character_id, world_id, deposit_id, resource_id, integer quantity, integer expected_revision, and an optional valid survey_row/survey_column pair.']], 400);
            try {
                if (!$moduleManagementService->isEnabled($universeId, 'core.mining')) return Response::json(['ok' => false, 'error' => ['code' => 'module_disabled', 'message' => 'Planetary Surveying & Hand Mining are disabled for this universe. Existing deposits and inventory are preserved.']], 409);
                $result = $miningService->extract($universeId, $characterId, $worldId, $depositId, $quantity, $expectedRevision, $resourceId, $surveyRow, $surveyColumn);
                Logger::info('Planetary resource extraction completed', ['character_id' => $characterId, 'world_id' => $worldId, 'deposit_id' => $depositId, 'resource_id' => $resourceId, 'quantity' => $result['reward']['quantity'] ?? 0, 'revision' => $result['character_revision']]);
                return Response::json(['ok' => true] + $result);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                if (str_contains($message, 'does not exist') || str_contains($message, 'not found')) return Response::json(['ok' => false, 'error' => ['code' => 'mining_target_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'required') || str_contains($message, 'must be') || str_contains($message, 'Survey this world') || str_contains($message, 'survey square') || str_contains($message, 'resource') || str_contains($message, 'spawn cycle') || str_contains($message, 'exhausted') || str_contains($message, 'not belong') || str_contains($message, 'Travel to') || str_contains($message, 'not valid') || str_contains($message, 'disabled') || str_contains($message, 'locked')) return Response::json(['ok' => false, 'error' => ['code' => 'mining_extraction_rejected', 'message' => $message]], 409);
                Logger::error('Planetary resource extraction failed', ['character_id' => $characterId, 'world_id' => $worldId, 'deposit_id' => $depositId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'mining_extraction_failed', 'message' => 'Resource extraction could not be saved. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/mining/analyze', static function (Request $request) use ($miningService, $moduleManagementService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'mining_api_disabled', 'message' => 'Mining analysis is available only in development mode from a local/private network.']], 403);
            $body = $request->jsonBody();
            $universeId = is_string($body['universe_id'] ?? null) ? trim($body['universe_id']) : '';
            $characterId = is_string($body['character_id'] ?? null) ? trim($body['character_id']) : '';
            $lotId = is_string($body['lot_id'] ?? null) ? trim($body['lot_id']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || $lotId === '' || !is_int($expectedRevision)) {
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_mining_analysis', 'message' => 'Provide universe_id, character_id, lot_id, and integer expected_revision.']], 400);
            }
            try {
                if (!$moduleManagementService->isEnabled($universeId, 'core.mining')) return Response::json(['ok' => false, 'error' => ['code' => 'module_disabled', 'message' => 'Resource sample analysis is disabled because Mining is disabled for this universe. Existing sample data is preserved.']], 409);
                $result = $miningService->analyzeResourceLot($universeId, $characterId, $lotId, $expectedRevision);
                Logger::info('Raw resource sample analyzed', ['character_id' => $characterId, 'lot_id' => $lotId, 'resource_type' => $result['analysis']['resource_type'] ?? '', 'quality_level' => $result['analysis']['quality_level'] ?? null, 'lots_revealed' => $result['analysis']['lots_revealed'] ?? 0, 'revision' => $result['character_revision']]);
                return Response::json(['ok' => true] + $result);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                if (str_contains($message, 'does not exist') || str_contains($message, 'not found')) return Response::json(['ok' => false, 'error' => ['code' => 'mining_sample_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'required') || str_contains($message, 'does not belong') || str_contains($message, 'disabled') || str_contains($message, 'locked') || str_contains($message, 'analyzable')) return Response::json(['ok' => false, 'error' => ['code' => 'mining_analysis_rejected', 'message' => $message]], 409);
                Logger::error('Raw resource sample analysis failed', ['character_id' => $characterId, 'lot_id' => $lotId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'mining_analysis_failed', 'message' => 'The raw resource sample could not be analyzed. Check CORE logs.']], 500);
            }
        });

        $this->router->get('/api/characters/record', static function (Request $request) use ($characterService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'character_api_disabled', 'message' => 'Character records are available only in development mode from a local/private network.']], 403);
            $characterId = $request->query('character_id', '');
            if (!is_string($characterId) || trim($characterId) === '') return Response::json(['ok' => false, 'error' => ['code' => 'missing_character_id', 'message' => 'Provide a character_id query parameter.']], 400);
            try { return Response::json(['ok' => true, 'character' => MiningService::redactHiddenResourceData($characterService->getById($characterId))]); }
            catch (Throwable $e) {
                if (str_contains($e->getMessage(), 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'character_not_found', 'message' => $e->getMessage()]], 404);
                Logger::error('Character record read failed', ['character_id' => $characterId, 'exception' => $e::class, 'message' => $e->getMessage()]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_read_failed', 'message' => 'Character record could not be read. Check CORE logs.']], 500);
            }
        });

        $this->router->get('/api/character-options', static function (): Response {
            $path = CORE_ROOT . '/storage/data/content/character-options.json';
            if (!is_file($path)) return Response::json(['ok' => false, 'error' => ['code' => 'character_options_missing', 'message' => 'Character creation definitions are missing.']], 500);
            try { $options = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR); }
            catch (Throwable $e) { Logger::error('Character option definitions are invalid', ['message' => $e->getMessage()]); return Response::json(['ok' => false, 'error' => ['code' => 'character_options_invalid', 'message' => 'Character creation definitions are invalid. Check CORE logs.']], 500); }
            if (!is_array($options) || !is_array($options['roles'] ?? null) || !is_array($options['species'] ?? null) || !is_array($options['attributes'] ?? null)) return Response::json(['ok' => false, 'error' => ['code' => 'character_options_invalid', 'message' => 'Character creation definitions have an invalid structure.']], 500);
            return Response::json(['ok' => true, 'options' => $options]);
        });

        $this->router->get('/api/characters', static function (Request $request) use ($characterService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) {
                Logger::warning('Character API access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_api_disabled', 'message' => 'Character API is available only in development mode from a local/private network.']], 403);
            }
            $universeId = $request->query('universe_id', '');
            if (!is_string($universeId)) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_universe_id', 'message' => 'universe_id must be a string.']], 400);
            try {
                if (trim($universeId) === '') {
                    $all = $storage->all('characters');
                } else {
                    $all = $characterService->listForUniverse($universeId);
                }
                if (!self::developmentRequestAllowed($config)) {
                    $accountId = \Core\Http\PlayerApiSecurity::currentUserId() ?? '';
                    $all = array_values(array_filter($all, static fn(mixed $character): bool => is_array($character) && (string)($character['owner_account_id'] ?? '') === $accountId));
                }
                return Response::json(['ok' => true] + (trim($universeId) !== '' ? ['universe_id' => trim($universeId)] : []) + ['characters' => $all]);
            } catch (Throwable $e) {
                if (str_contains($e->getMessage(), 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $e->getMessage()]], 404);
                Logger::error('Character list failed', ['universe_id' => $universeId, 'exception' => $e::class, 'message' => $e->getMessage()]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_list_failed', 'message' => 'Characters could not be loaded. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/characters/scan', static function (Request $request) use ($scanService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) {
                Logger::warning('Character scan API access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'scan_api_disabled', 'message' => 'Character scanning is available only in development mode from a local/private network.']], 403);
            }
            $body = $request->jsonBody();
            $universeId = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            $characterId = isset($body['character_id']) && is_string($body['character_id']) ? trim($body['character_id']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || !is_int($expectedRevision)) {
                Logger::warning('Character scan request validation failed', ['error_code' => 'invalid_character_scan_request']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_character_scan_request', 'message' => 'Provide universe_id, character_id, and integer expected_revision.']], 400);
            }
            try {
                $result = $scanService->scanCurrentSystem($universeId, $characterId, $expectedRevision);
                Logger::info('Character system scan completed', ['scan_status' => $result['scan_status'], 'character_id' => $characterId, 'universe_id' => $universeId, 'system_id' => $result['scan']['system_id'] ?? null, 'discoveries' => count($result['scan']['discoveries'] ?? []), 'revision' => $result['character']['revision'] ?? null]);
                return Response::json(['ok' => true] + $result);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) {
                    Logger::warning('Character scan revision conflict', ['character_id' => $characterId, 'expected_revision' => $expectedRevision, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                }
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'do not belong') || str_contains($message, 'not valid') || str_contains($message, 'required') || str_contains($message, 'Expected character revision') || str_contains($message, 'Character is disabled') || str_contains($message, 'Character is locked') || str_contains($message, 'Universe is disabled') || str_contains($message, 'Universe is locked')) {
                    Logger::warning('Character scan rejected', ['character_id' => $characterId, 'universe_id' => $universeId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'invalid_scan_request', 'message' => $message]], 400);
                }
                Logger::error('Character system scan failed', ['character_id' => $characterId, 'universe_id' => $universeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_scan_failed', 'message' => 'System scan could not be saved. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/characters/craft', static function (Request $request) use ($craftingService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) {
                Logger::warning('Character crafting API access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'crafting_api_disabled', 'message' => 'Crafting is available only in development mode from a local/private network.']], 403);
            }
            $body = $request->jsonBody();
            $universeId = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            $characterId = isset($body['character_id']) && is_string($body['character_id']) ? trim($body['character_id']) : '';
            $recipeId = isset($body['recipe_id']) && is_string($body['recipe_id']) ? trim($body['recipe_id']) : '';
            $quantity = $body['quantity'] ?? 1;
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || $recipeId === '' || !is_int($quantity) || !is_int($expectedRevision)) {
                Logger::warning('Character crafting request validation failed', ['error_code' => 'invalid_crafting_request']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_crafting_request', 'message' => 'Provide universe_id, character_id, recipe_id, integer quantity, and integer expected_revision.']], 400);
            }
            try {
                $result = $craftingService->craft($universeId, $characterId, $recipeId, $quantity, $expectedRevision);
                Logger::info('Character crafting completed', ['character_id' => $characterId, 'universe_id' => $universeId, 'recipe_id' => $recipeId, 'quantity' => $quantity, 'revision' => $result['character']['revision'] ?? null]);
                return Response::json(['ok' => true] + $result);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) {
                    Logger::warning('Character crafting revision conflict', ['character_id' => $characterId, 'expected_revision' => $expectedRevision, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                }
                if (str_contains($message, 'does not exist')) {
                    Logger::warning('Character crafting target not found', ['character_id' => $characterId, 'universe_id' => $universeId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'crafting_target_not_found', 'message' => $message]], 404);
                }
                if (str_contains($message, 'required') || str_contains($message, 'must be') || str_contains($message, 'Unknown crafting') || str_contains($message, 'Insufficient') || str_contains($message, 'do not belong') || str_contains($message, 'Expected character revision') || str_contains($message, 'Character is disabled') || str_contains($message, 'Character is locked') || str_contains($message, 'Universe is disabled') || str_contains($message, 'Universe is locked')) {
                    Logger::warning('Character crafting rejected', ['character_id' => $characterId, 'recipe_id' => $recipeId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'crafting_rejected', 'message' => $message]], 409);
                }
                Logger::error('Character crafting failed', ['character_id' => $characterId, 'universe_id' => $universeId, 'recipe_id' => $recipeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'crafting_failed', 'message' => 'Crafting could not be saved. Check CORE logs.']], 500);
            }
        });

        $this->router->get('/api/characters/crafting-window', static function (Request $request) use ($craftingWindowService, $moduleManagementService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'crafting_api_disabled', 'message' => 'Sign in to access character crafting.']], 403);
            $universeId = $request->query('universe_id', '');
            $characterId = $request->query('character_id', '');
            $showAll = $request->query('show_all_skills', '0') === '1';
            if (!is_string($universeId) || !is_string($characterId) || trim($universeId) === '' || trim($characterId) === '') return Response::json(['ok' => false, 'error' => ['code' => 'invalid_crafting_catalog_request', 'message' => 'Provide universe_id and character_id.']], 400);
            try {
                if (!$moduleManagementService->isEnabled($universeId, 'core.skills')) return Response::json(['ok' => false, 'error' => ['code' => 'module_disabled', 'message' => 'Skills are disabled for this universe. Enable the Skills module to use skill-filtered crafting.']], 409);
                return Response::json(['ok' => true] + $craftingWindowService->catalog(trim($universeId), trim($characterId), $showAll));
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'crafting_target_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'do not belong') || str_contains($message, 'required')) return Response::json(['ok' => false, 'error' => ['code' => 'invalid_crafting_catalog_request', 'message' => $message]], 400);
                Logger::error('Crafting window catalogue failed', ['character_id' => $characterId, 'universe_id' => $universeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'crafting_catalog_failed', 'message' => 'Crafting recipes could not be loaded. Check CORE logs.']], 500);
            }
        });

        $this->router->get('/api/characters/crafting-window/status', static function (Request $request) use ($craftingWindowService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'crafting_api_disabled', 'message' => 'Sign in to access character crafting.']], 403);
            $universeId = $request->query('universe_id', ''); $characterId = $request->query('character_id', '');
            if (!is_string($universeId) || !is_string($characterId) || trim($universeId) === '' || trim($characterId) === '') return Response::json(['ok' => false, 'error' => ['code' => 'invalid_crafting_status_request', 'message' => 'Provide universe_id and character_id.']], 400);
            try { return Response::json(['ok' => true] + $craftingWindowService->status(trim($universeId), trim($characterId))); }
            catch (Throwable $e) { $message=$e->getMessage(); if(str_contains($message,'does not exist'))return Response::json(['ok'=>false,'error'=>['code'=>'crafting_target_not_found','message'=>$message]],404); if(str_contains($message,'do not belong'))return Response::json(['ok'=>false,'error'=>['code'=>'invalid_crafting_status_request','message'=>$message]],400); Logger::error('Crafting status read failed',['character_id'=>$characterId,'exception'=>$e::class,'message'=>$message]);return Response::json(['ok'=>false,'error'=>['code'=>'crafting_status_failed','message'=>'Crafting status could not be loaded. Check CORE logs.']],500); }
        });

        $this->router->post('/api/characters/crafting-window/start', static function (Request $request) use ($craftingWindowService, $moduleManagementService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'crafting_api_disabled', 'message' => 'Sign in to access character crafting.']], 403);
            $body=$request->jsonBody();$universeId=is_string($body['universe_id']??null)?trim($body['universe_id']):'';$characterId=is_string($body['character_id']??null)?trim($body['character_id']):'';$recipeId=is_string($body['recipe_id']??null)?trim($body['recipe_id']):'';$inputs=$body['inputs']??null;$expectedRevision=$body['expected_revision']??null;
            if($universeId===''||$characterId===''||$recipeId===''||!is_array($inputs)||!is_int($expectedRevision))return Response::json(['ok'=>false,'error'=>['code'=>'invalid_crafting_start_request','message'=>'Provide universe_id, character_id, recipe_id, input selections, and integer expected_revision.']],400);
            try { if(!$moduleManagementService->isEnabled($universeId,'core.skills'))return Response::json(['ok'=>false,'error'=>['code'=>'module_disabled','message'=>'Skills are disabled for this universe.']],409);$result=$craftingWindowService->start($universeId,$characterId,$recipeId,$inputs,$expectedRevision);Logger::info('Persistent crafting job started',['character_id'=>$characterId,'universe_id'=>$universeId,'recipe_id'=>$recipeId,'job_id'=>$result['job']['id']??null]);return Response::json(['ok'=>true]+$result); }
            catch(Throwable $e){$message=$e->getMessage();if(str_contains($message,'revision conflict'))return Response::json(['ok'=>false,'error'=>['code'=>'revision_conflict','message'=>$message]],409);if(str_contains($message,'does not exist'))return Response::json(['ok'=>false,'error'=>['code'=>'crafting_target_not_found','message'=>$message]],404);if(str_contains($message,'required')||str_contains($message,'must')||str_contains($message,'missing')||str_contains($message,'unavailable')||str_contains($message,'not match')||str_contains($message,'not in the required')||str_contains($message,'no longer')||str_contains($message,'already')||str_contains($message,'wait for')||str_contains($message,'belong')||str_contains($message,'Requires')||str_contains($message,'insufficient')||str_contains($message,'exactly'))return Response::json(['ok'=>false,'error'=>['code'=>'crafting_rejected','message'=>$message]],409);Logger::error('Persistent crafting start failed',['character_id'=>$characterId,'universe_id'=>$universeId,'exception'=>$e::class,'message'=>$message]);return Response::json(['ok'=>false,'error'=>['code'=>'crafting_start_failed','message'=>'Crafting could not be started. Check CORE logs.']],500);}
        });

        $this->router->post('/api/characters/crafting-window/collect', static function (Request $request) use ($craftingWindowService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) return Response::json(['ok' => false, 'error' => ['code' => 'crafting_api_disabled', 'message' => 'Sign in to access character crafting.']], 403);
            $body=$request->jsonBody();$universeId=is_string($body['universe_id']??null)?trim($body['universe_id']):'';$characterId=is_string($body['character_id']??null)?trim($body['character_id']):'';$jobId=is_string($body['job_id']??null)?trim($body['job_id']):'';$expectedRevision=$body['expected_revision']??null;
            if($universeId===''||$characterId===''||$jobId===''||!is_int($expectedRevision))return Response::json(['ok'=>false,'error'=>['code'=>'invalid_crafting_collect_request','message'=>'Provide universe_id, character_id, job_id, and integer expected_revision.']],400);
            try{$result=$craftingWindowService->collect($universeId,$characterId,$jobId,$expectedRevision);return Response::json(['ok'=>true]+$result);}
            catch(Throwable $e){$message=$e->getMessage();if(str_contains($message,'revision conflict')||str_contains($message,'already')||str_contains($message,'not complete')||str_contains($message,'could not be found')||str_contains($message,'no longer available')||str_contains($message,'belong'))return Response::json(['ok'=>false,'error'=>['code'=>'crafting_collect_rejected','message'=>$message]],409);Logger::error('Crafting output collection failed',['character_id'=>$characterId,'job_id'=>$jobId,'exception'=>$e::class,'message'=>$message]);return Response::json(['ok'=>false,'error'=>['code'=>'crafting_collect_failed','message'=>'Crafted output could not be moved to inventory. Check CORE logs.']],500);}
        });

        $this->router->post('/api/characters/fit', static function (Request $request) use ($fittingService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) {
                Logger::warning('Ship fitting API access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'fitting_api_disabled', 'message' => 'Ship fitting is available only in development mode from a local/private network.']], 403);
            }
            $body = $request->jsonBody();
            $universeId = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            $characterId = isset($body['character_id']) && is_string($body['character_id']) ? trim($body['character_id']) : '';
            $moduleId = isset($body['module_id']) && is_string($body['module_id']) ? trim($body['module_id']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || $moduleId === '' || !is_int($expectedRevision)) {
                Logger::warning('Ship fitting request validation failed', ['error_code' => 'invalid_fitting_request']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_fitting_request', 'message' => 'Provide universe_id, character_id, module_id, and integer expected_revision.']], 400);
            }
            try {
                $result = $fittingService->install($universeId, $characterId, $moduleId, $expectedRevision);
                Logger::info('Ship module installed', ['character_id' => $characterId, 'universe_id' => $universeId, 'module_id' => $moduleId, 'revision' => $result['character']['revision'] ?? null]);
                return Response::json(['ok' => true] + $result);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'fitting_target_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'required') || str_contains($message, 'must be') || str_contains($message, 'Unknown ship module') || str_contains($message, 'Insufficient') || str_contains($message, 'already occupied') || str_contains($message, 'do not belong')) return Response::json(['ok' => false, 'error' => ['code' => 'fitting_rejected', 'message' => $message]], 409);
                Logger::error('Ship fitting failed', ['character_id' => $characterId, 'universe_id' => $universeId, 'module_id' => $moduleId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'fitting_failed', 'message' => 'Ship module could not be installed. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/characters/discoveries/investigate', static function (Request $request) use ($discoveryService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) {
                Logger::warning('Discovery investigation API access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'discovery_api_disabled', 'message' => 'Discovery investigation is available only in development mode from a local/private network.']], 403);
            }
            $body = $request->jsonBody();
            $universeId = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            $characterId = isset($body['character_id']) && is_string($body['character_id']) ? trim($body['character_id']) : '';
            $discoveryId = isset($body['discovery_id']) && is_string($body['discovery_id']) ? trim($body['discovery_id']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || $discoveryId === '' || !is_int($expectedRevision)) {
                Logger::warning('Discovery investigation request validation failed', ['error_code' => 'invalid_discovery_request']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_discovery_request', 'message' => 'Provide universe_id, character_id, discovery_id, and integer expected_revision.']], 400);
            }
            try {
                $result = $discoveryService->investigate($universeId, $characterId, $discoveryId, $expectedRevision);
                Logger::info('Discovery investigation completed', ['investigation_status' => $result['investigation_status'], 'character_id' => $characterId, 'universe_id' => $universeId, 'discovery_id' => $discoveryId, 'revision' => $result['character']['revision'] ?? null]);
                return Response::json(['ok' => true] + $result);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) {
                    Logger::warning('Discovery investigation revision conflict', ['character_id' => $characterId, 'expected_revision' => $expectedRevision, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                }
                if (str_contains($message, 'does not exist')) {
                    Logger::warning('Discovery investigation target not found', ['character_id' => $characterId, 'discovery_id' => $discoveryId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'discovery_not_found', 'message' => $message]], 404);
                }
                if (str_contains($message, 'do not belong') || str_contains($message, 'Travel to') || str_contains($message, 'required') || str_contains($message, 'Expected character revision') || str_contains($message, 'Character is disabled') || str_contains($message, 'Character is locked') || str_contains($message, 'Universe is disabled') || str_contains($message, 'Universe is locked')) {
                    Logger::warning('Discovery investigation rejected', ['character_id' => $characterId, 'discovery_id' => $discoveryId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'investigation_rejected', 'message' => $message]], 409);
                }
                Logger::error('Discovery investigation failed', ['character_id' => $characterId, 'universe_id' => $universeId, 'discovery_id' => $discoveryId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'investigation_failed', 'message' => 'Discovery could not be investigated. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/characters/location', static function (Request $request) use ($characterService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) {
                Logger::warning('Character location API access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_api_disabled', 'message' => 'Character location updates are available only in development mode from a local/private network.']], 403);
            }
            $body = $request->jsonBody();
            $universeId = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            $characterId = isset($body['character_id']) && is_string($body['character_id']) ? trim($body['character_id']) : '';
            $systemId = isset($body['system_id']) && is_string($body['system_id']) ? trim($body['system_id']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || $systemId === '' || !is_int($expectedRevision)) {
                Logger::warning('Character location validation failed', ['error_code' => 'invalid_character_location_request']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_character_location_request', 'message' => 'Provide universe_id, character_id, system_id, and integer expected_revision.']], 400);
            }
            try {
                $character = $characterService->move($universeId, $characterId, $systemId, $expectedRevision);
                $movementStatus = (string)($character['_movement_status'] ?? 'moved');
                unset($character['_movement_status']);
                if ($movementStatus === 'already_at_destination') {
                    Logger::info('Character already at destination', ['character_id' => $characterId, 'universe_id' => $universeId, 'system_id' => $systemId, 'revision' => $character['revision']]);
                } else {
                    Logger::info('Character location updated', ['character_id' => $characterId, 'universe_id' => $universeId, 'system_id' => $systemId, 'revision' => $character['revision']]);
                }
                return Response::json(['ok' => true, 'movement_status' => $movementStatus, 'character' => $character]);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) {
                    Logger::warning('Character location revision conflict', ['character_id' => $characterId, 'expected_revision' => $expectedRevision, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                }
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'do not belong') || str_contains($message, 'does not belong') || str_contains($message, 'not directly reachable') || str_contains($message, 'Character is disabled') || str_contains($message, 'Character is locked') || str_contains($message, 'Universe is disabled') || str_contains($message, 'Universe is locked')) {
                    Logger::warning('Character location target rejected', ['character_id' => $characterId, 'universe_id' => $universeId, 'system_id' => $systemId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'invalid_location', 'message' => $message]], 400);
                }
                if (str_contains($message, 'required') || str_contains($message, 'Expected character revision') || str_contains($message, 'valid system list') || str_contains($message, 'Character is disabled') || str_contains($message, 'Character is locked') || str_contains($message, 'Universe is disabled') || str_contains($message, 'Universe is locked')) {
                    Logger::warning('Character location request rejected', ['character_id' => $characterId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'invalid_location', 'message' => $message]], 400);
                }
                Logger::error('Character location update failed', ['character_id' => $characterId, 'universe_id' => $universeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_location_failed', 'message' => 'Character location could not be updated. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/characters/travel', static function (Request $request) use ($travelService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) {
                Logger::warning('Character travel API access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'travel_api_disabled', 'message' => 'Route execution is available only in development mode from a local/private network.']], 403);
            }
            $body = $request->jsonBody();
            $action = isset($body['action']) && is_string($body['action']) ? trim($body['action']) : '';
            $universeId = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            $characterId = isset($body['character_id']) && is_string($body['character_id']) ? trim($body['character_id']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if (!in_array($action, ['start', 'advance'], true) || $universeId === '' || $characterId === '' || !is_int($expectedRevision)) {
                Logger::warning('Character travel request validation failed', ['error_code' => 'invalid_travel_request', 'action' => $action]);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_travel_request', 'message' => 'Provide action (start or advance), universe_id, character_id, and integer expected_revision.']], 400);
            }
            try {
                if ($action === 'start') {
                    $destinationId = isset($body['destination_system_id']) && is_string($body['destination_system_id']) ? trim($body['destination_system_id']) : '';
                    if ($destinationId === '') return Response::json(['ok' => false, 'error' => ['code' => 'invalid_travel_request', 'message' => 'Provide destination_system_id when starting a route.']], 400);
                    $result = $travelService->start($universeId, $characterId, $destinationId, $expectedRevision);
                } else {
                    $result = $travelService->advance($universeId, $characterId, $expectedRevision);
                }
                Logger::info('Character travel action completed', ['action' => $action, 'travel_status' => $result['travel_status'], 'character_id' => $characterId, 'universe_id' => $universeId, 'revision' => $result['character']['revision'], 'current_system_id' => $result['character']['current_system_id'] ?? null]);
                return Response::json(['ok' => true] + $result);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) {
                    Logger::warning('Character travel revision conflict', ['action' => $action, 'character_id' => $characterId, 'expected_revision' => $expectedRevision, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                }
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'travel_target_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'does not belong') || str_contains($message, 'invalid path') || str_contains($message, 'not active') || str_contains($message, 'No travel route') || str_contains($message, 'route') || str_contains($message, 'location changed') || str_contains($message, 'Character is disabled') || str_contains($message, 'Character is locked') || str_contains($message, 'Universe is disabled') || str_contains($message, 'Universe is locked')) {
                    Logger::warning('Character travel action rejected', ['action' => $action, 'character_id' => $characterId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'travel_rejected', 'message' => $message]], 409);
                }
                if (str_contains($message, 'required') || str_contains($message, 'Expected character revision') || str_contains($message, 'valid system list') || str_contains($message, 'Character is disabled') || str_contains($message, 'Character is locked') || str_contains($message, 'Universe is disabled') || str_contains($message, 'Universe is locked')) {
                    Logger::warning('Character travel request rejected', ['action' => $action, 'character_id' => $characterId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'invalid_travel_request', 'message' => $message]], 400);
                }
                Logger::error('Character travel failed', ['action' => $action, 'character_id' => $characterId, 'universe_id' => $universeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_travel_failed', 'message' => 'Character travel could not be updated. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/characters/lifecycle', static function (Request $request) use ($lifecycleService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) {
                Logger::warning('Character lifecycle API access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_lifecycle_api_disabled', 'message' => 'Character lifecycle management is available only in development mode from a local/private network.']], 403);
            }
            $body = $request->jsonBody();
            $universeId = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            $characterId = isset($body['character_id']) && is_string($body['character_id']) ? trim($body['character_id']) : '';
            $action = isset($body['action']) && is_string($body['action']) ? trim($body['action']) : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($universeId === '' || $characterId === '' || $action === '' || !is_int($expectedRevision)) {
                Logger::warning('Character lifecycle request validation failed', ['error_code' => 'invalid_character_lifecycle_request']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_character_lifecycle_request', 'message' => 'Provide universe_id, character_id, action, and integer expected_revision.']], 400);
            }
            try {
                $result = $lifecycleService->apply($universeId, $characterId, $action, $expectedRevision);
                Logger::info('Character lifecycle action completed', ['action' => $action, 'lifecycle_status' => $result['lifecycle_status'], 'character_id' => $characterId, 'universe_id' => $universeId, 'revision' => $result['character']['revision'] ?? null]);
                return Response::json(['ok' => true] + $result);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) {
                    Logger::warning('Character lifecycle revision conflict', ['action' => $action, 'character_id' => $characterId, 'expected_revision' => $expectedRevision]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                }
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'character_or_universe_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'does not belong')) return Response::json(['ok' => false, 'error' => ['code' => 'character_universe_mismatch', 'message' => $message]], 400);
                if (str_contains($message, 'required') || str_contains($message, 'must be zero') || str_contains($message, 'Action must')) {
                    Logger::warning('Character lifecycle action rejected', ['action' => $action, 'character_id' => $characterId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'invalid_character_lifecycle_action', 'message' => $message]], 400);
                }
                Logger::error('Character lifecycle action failed', ['action' => $action, 'character_id' => $characterId, 'universe_id' => $universeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_lifecycle_failed', 'message' => 'Character lifecycle could not be updated. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/characters/delete', static function (Request $request) use ($characterService, $config): Response {
            if (!self::developmentRequestAllowed($config)) {
                Logger::warning('Character deletion API access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_delete_api_disabled', 'message' => 'Character deletion is available only in development mode from a local/private network.']], 403);
            }
            $body = $request->jsonBody();
            $universeId = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            $characterId = isset($body['character_id']) && is_string($body['character_id']) ? trim($body['character_id']) : '';
            $confirmationName = isset($body['confirmation_name']) && is_string($body['confirmation_name']) ? $body['confirmation_name'] : '';
            $expectedRevision = $body['expected_revision'] ?? null;
            if ($characterId === '' || trim($confirmationName) === '' || !is_int($expectedRevision)) {
                Logger::warning('Character deletion request validation failed', ['error_code' => 'invalid_character_delete_request']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_character_delete_request', 'message' => 'Provide character_id, confirmation_name, integer expected_revision, and universe_id when the character is assigned.']], 400);
            }
            try {
                $result = $characterService->deleteCharacter($universeId, $characterId, $confirmationName, $expectedRevision);
                Logger::warning('Character permanently deleted', ['character_id' => $characterId, 'universe_id' => $universeId, 'character_name' => $result['name'], 'last_revision' => $result['revision']]);
                return Response::json(['ok' => true, 'deletion' => $result]);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'revision conflict')) {
                    Logger::warning('Character deletion revision conflict', ['character_id' => $characterId, 'expected_revision' => $expectedRevision, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'revision_conflict', 'message' => $message]], 409);
                }
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'character_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'required') || str_contains($message, 'must be zero') || str_contains($message, 'Confirmation name') || str_contains($message, 'leave universe_id empty')) {
                    Logger::warning('Character deletion rejected', ['character_id' => $characterId, 'universe_id' => $universeId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'invalid_character_delete', 'message' => $message]], 400);
                }
                if (str_contains($message, 'does not belong')) {
                    Logger::warning('Cross-universe character deletion rejected', ['character_id' => $characterId, 'universe_id' => $universeId]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'character_universe_mismatch', 'message' => $message]], 400);
                }
                Logger::error('Character deletion failed', ['character_id' => $characterId, 'universe_id' => $universeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_delete_failed', 'message' => 'Character could not be deleted. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/characters', static function (Request $request) use ($characterService, $config): Response {
            if (!self::gameplayRequestAllowed($config)) {
                Logger::warning('Character API access denied', ['remote_addr' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'environment' => (string)($config['app']['environment'] ?? 'production')]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_api_disabled', 'message' => 'Character API is available only in development mode from a local/private network.']], 403);
            }
            $body = $request->jsonBody();
            $universeId = isset($body['universe_id']) && is_string($body['universe_id']) ? trim($body['universe_id']) : '';
            $name = isset($body['name']) && is_string($body['name']) ? $body['name'] : '';
            $role = isset($body['role_id']) && is_string($body['role_id']) ? $body['role_id'] : (isset($body['role']) && is_string($body['role']) ? $body['role'] : 'Explorer');
            $speciesId = isset($body['species_id']) && is_string($body['species_id']) ? $body['species_id'] : 'human';
            $attributes = is_array($body['attributes'] ?? null) ? $body['attributes'] : [];
            if (trim($name) === '') {
                Logger::warning('Character creation validation failed', ['error_code' => 'invalid_character_request']);
                return Response::json(['ok' => false, 'error' => ['code' => 'invalid_character_request', 'message' => 'Provide a non-empty character name.']], 400);
            }
            try {
                $ownerAccountId = self::developmentRequestAllowed($config) ? null : (\Core\Http\PlayerApiSecurity::currentUserId() ?? null);
                $character = $characterService->create($universeId, $name, $role, $speciesId, $attributes, $ownerAccountId);
                Logger::info('Character created', ['character_id' => $character['id'], 'universe_id' => $universeId !== '' ? $universeId : null]);
                return Response::json(['ok' => true, 'character' => $character], 201);
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if (str_contains($message, 'does not exist')) return Response::json(['ok' => false, 'error' => ['code' => 'universe_not_found', 'message' => $message]], 404);
                if (str_contains($message, 'required') || str_contains($message, 'cannot be empty') || str_contains($message, 'must be between') || str_contains($message, 'must be a non-empty') || str_contains($message, 'valid character role') || str_contains($message, 'valid character species') || str_contains($message, 'must be between') || str_contains($message, 'must be a whole number') || str_contains($message, 'Unknown character attribute') || str_contains($message, 'Universe is disabled') || str_contains($message, 'Universe is locked')) {
                    Logger::warning('Character creation rejected', ['universe_id' => $universeId, 'message' => $message]);
                    return Response::json(['ok' => false, 'error' => ['code' => 'invalid_character', 'message' => $message]], 400);
                }
                Logger::error('Character creation failed', ['universe_id' => $universeId, 'exception' => $e::class, 'message' => $message]);
                return Response::json(['ok' => false, 'error' => ['code' => 'character_create_failed', 'message' => 'Character could not be saved. Check CORE logs.']], 500);
            }
        });

        $this->router->post('/api/content/delete', static function (Request $request) use ($config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['code'=>'content_management_disabled','message'=>'Content editing is available only in development mode from a local/private network.']],403);
            $body=$request->jsonBody(); $itemId=is_string($body['item_id']??null)?trim($body['item_id']):''; $action=is_string($body['action']??null)?$body['action']:'';
            try { $result=(new \Core\Modules\ContentDeletionService(CORE_ROOT))->execute($itemId,$action); return Response::json(['ok'=>true,'result'=>$result]); }
            catch(Throwable $e) { Logger::warning('Content deletion operation failed',['item_id'=>$itemId,'action'=>$action,'message'=>$e->getMessage()]); return Response::json(['ok'=>false,'error'=>['code'=>'content_deletion_failed','message'=>$e->getMessage()]],400); }
        });
        $this->router->post('/api/content/integrity-orphans', static function (Request $request) use ($config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['code'=>'content_management_disabled','message'=>'Integrity repair is available only from the local/private development Workbench.']],403);
            try { return Response::json(['ok'=>true,'scan'=>(new \Core\Modules\ContentIntegrityRepairService(CORE_ROOT))->scan()]); }
            catch (Throwable $e) { Logger::warning('Content integrity scan failed',['message'=>$e->getMessage()]); return Response::json(['ok'=>false,'error'=>['code'=>'content_integrity_scan_failed','message'=>$e->getMessage()]],400); }
        });
        $this->router->post('/api/content/integrity-sanitize', static function (Request $request) use ($config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['code'=>'content_management_disabled','message'=>'Integrity repair is available only from the local/private development Workbench.']],403);
            $body=$request->jsonBody(); $itemId=is_string($body['item_id']??null)?trim($body['item_id']):'';
            try { return Response::json(['ok'=>true,'result'=>(new \Core\Modules\ContentIntegrityRepairService(CORE_ROOT))->sanitize($itemId)]); }
            catch (Throwable $e) { Logger::warning('Content integrity sanitation failed',['item_id'=>$itemId,'message'=>$e->getMessage()]); return Response::json(['ok'=>false,'error'=>['code'=>'content_integrity_sanitize_failed','message'=>$e->getMessage()]],400); }
        });

        $this->router->get('/api/maintenance/report', static function (Request $request) use ($config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['code'=>'maintenance_access_denied','message'=>'Maintenance reports are available only from the local/private development Workbench.']],403);
            $service=new \Core\Modules\MaintenanceService(CORE_ROOT,$config['maintenance']??[]); return Response::json(['ok'=>true,'report'=>$service->latest()]);
        });
        $this->router->post('/api/maintenance/run', static function (Request $request) use ($config): Response {
            if (!self::developmentRequestAllowed($config)) return Response::json(['ok'=>false,'error'=>['code'=>'maintenance_access_denied','message'=>'Maintenance QA is available only from the local/private development Workbench.']],403);
            try { $report=(new \Core\Modules\MaintenanceService(CORE_ROOT,$config['maintenance']??[]))->run(true); return Response::json(['ok'=>true,'report'=>$report]); }
            catch(Throwable $e) { Logger::warning('Manual maintenance run failed',['message'=>$e->getMessage()]); return Response::json(['ok'=>false,'error'=>['code'=>'maintenance_run_failed','message'=>$e->getMessage()]],500); }
        });

        $this->router->get('/', static fn(): Response => Response::json([
            'name' => 'CORE',
            'message' => 'CORE foundation is running.',
            'endpoints' => [
                'GET /api/health',
                'GET /api/content (items, recipes, discoveries, and ship modules from JSON definitions)',
                'GET /api/content/items',
                'GET /api/content/recipes',
                'GET /api/content/discoveries',
                'GET /api/content/ship-modules',
                'GET /api/characters/record?character_id=... (account-owned character or trusted Workbench)',
                'GET /api/characters/skills?character_id=... (account-owned character or trusted Workbench)',
                'GET /api/mining/deposits?universe_id=...&character_id=...&world_id=... (account-owned character or trusted Workbench)',
                'POST /api/mining/survey with universe_id, character_id, world_id, and expected_revision',
                'POST /api/mining/extract with universe_id, character_id, world_id, deposit_id, quantity, and expected_revision',
                'GET /api/universe/preview?seed=your-seed',
                'POST /api/universe with JSON {"seed":"your-seed"}',
                'GET /api/characters?universe_id=... (signed-in account session or trusted development Workbench)',
                'GET /api/navigation?universe_id=... (signed-in account session or trusted development Workbench)',
                'GET /api/navigation/route?universe_id=...&from_system_id=...&to_system_id=... (signed-in account session or trusted development Workbench)',
                'POST /api/characters/travel with action start or advance (signed-in account session or trusted development Workbench)',
                'POST /api/characters/discoveries/investigate with universe_id, character_id, discovery_id, and expected_revision (signed-in account session or trusted development Workbench)',
                'POST /api/characters/craft with universe_id, character_id, recipe_id, quantity, and expected_revision (signed-in account session or trusted development Workbench)',
                'POST /api/characters/fit with universe_id, character_id, module_id, and expected_revision (signed-in account session or trusted development Workbench)',
                'POST /api/characters/lifecycle with universe_id, character_id, action, and expected_revision (signed-in account session or trusted development Workbench)',
                'POST /api/characters/delete with universe_id, character_id, confirmation_name, and expected_revision (trusted development Workbench only)',
                'POST /api/characters with JSON {"universe_id":"...","name":"...","role":"Explorer"} (signed-in account session or trusted development Workbench)',
                'POST /api/universe/state with JSON {"universe_id":"...","expected_revision":0,"change":{"type":"..."}} (development/private network only)',
            ],
        ]));
    }

    private static function gameplayRequestAllowed(array $config): bool
    {
        return self::developmentRequestAllowed($config) || \Core\Http\PlayerApiSecurity::currentUserId() !== null;
    }

    private static function iniSizeToBytes(string $value): int
    {
        if ($value === '') return 0;
        $unit = strtolower(substr($value, -1));
        $number = (float)$value;
        return (int)match ($unit) { 'g' => $number * 1024 * 1024 * 1024, 'm' => $number * 1024 * 1024, 'k' => $number * 1024, default => $number };
    }

    private static function developmentRequestAllowed(array $config): bool
    {
        $environment = (string)($config['app']['environment'] ?? 'production');
        $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $isPrivate = $remote === '127.0.0.1' || $remote === '::1'
            || preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)/', $remote) === 1
            || preg_match('/^(fc|fd)[0-9a-f:]*$/i', $remote) === 1;
        return $environment === 'development' && $isPrivate;
    }
}
