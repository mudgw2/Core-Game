<?php
declare(strict_types=1);

namespace Core\Modules\Management;

use Core\Storage\JsonStorage;
use RuntimeException;

/** Persists per-universe gameplay-module activation without deleting module data. */
final class ModuleManagementService
{
    private const DEFAULT_ENABLED = ['core.skills', 'core.mining'];

    /** @var array<string,array<string,mixed>> */
    private const MODULES = [
        'core.runtime' => [
            'label' => 'CORE Runtime & Persistence', 'version' => '1.0.0', 'installed' => true, 'required' => true,
            'dependencies' => [], 'description' => 'Configuration, JSON storage, logging and shared application services.',
            'features' => ['Application bootstrap', 'Persistent records', 'Shared service container'],
        ],
        'core.universe' => [
            'label' => 'Universe Generation & Navigation', 'version' => '1.0.0', 'installed' => true, 'required' => true,
            'dependencies' => ['core.runtime'], 'description' => 'Universe identity, procedural generation, system navigation and lifecycle.',
            'features' => ['Universe generation', 'Constellations and systems', 'Navigation and travel'],
        ],
        'core.characters' => [
            'label' => 'Character Identity & Persistence', 'version' => '1.0.0', 'installed' => true, 'required' => true,
            'dependencies' => ['core.runtime', 'core.universe'], 'description' => 'Character identity, ownership, location and saved progression records.',
            'features' => ['Character identity', 'Character records', 'Location and lifecycle'],
        ],
        'core.content' => [
            'label' => 'Content Catalog & Definitions', 'version' => '1.0.0', 'installed' => true, 'required' => true,
            'dependencies' => ['core.runtime', 'core.universe'], 'description' => 'Shared JSON item, recipe, discovery, ship-module and characteristic definitions.',
            'features' => ['Content catalogs', 'Item characteristics', 'Content validation and revision history'],
        ],
        'core.data-management' => [
            'label' => 'Saved Data Management', 'version' => '1.0.0', 'installed' => true, 'required' => true,
            'dependencies' => ['core.runtime'], 'description' => 'Read-only data inventory, guarded cleanup previews and preservation workflows.',
            'features' => ['Universe and character inventory', 'Cleanup previews', 'Retention safeguards'],
        ],
        'core.skills' => [
            'label' => 'Skills & Progression', 'version' => '0.1.0', 'installed' => true, 'required' => false,
            'dependencies' => ['core.characters'], 'description' => 'Character skill sheets, levels and experience progression.',
            'features' => ['Skills window', 'Skill levels and experience', 'Skill progression API'],
        ],
        'core.mining' => [
            'label' => 'Planetary Surveying & Hand Mining', 'version' => '0.1.0', 'installed' => true, 'required' => false,
            'dependencies' => ['core.skills', 'core.characters', 'core.universe'], 'description' => 'Resource selection, planetary surveys, concentration maps, hand extraction and sample assays.',
            'features' => ['Resource-specific surveys', 'Heat maps and extraction', 'Raw-resource lots and hidden QL'],
        ],
        'core.crafting' => [
            'label' => 'Crafting & Manufacturing', 'version' => null, 'installed' => false, 'required' => false,
            'dependencies' => ['core.skills'], 'description' => 'Multi-stage processing and manufacturing with resource quality propagation.',
            'features' => ['Planned: processing chains', 'Planned: component manufacturing', 'Planned: finished-product quality'],
        ],
        'core.trading' => [
            'label' => 'Trading & Economy', 'version' => null, 'installed' => false, 'required' => false,
            'dependencies' => ['core.characters'], 'description' => 'Player trade, markets and economic systems.',
            'features' => ['Planned: player trading', 'Planned: market services'],
        ],
        'core.space_mining' => [
            'label' => 'Space & Asteroid Mining', 'version' => null, 'installed' => false, 'required' => false,
            'dependencies' => ['core.skills', 'core.characters'], 'description' => 'Ship-based mining of location-specific asteroid resources.',
            'features' => ['Planned: asteroid resource fields', 'Planned: ship mining equipment'],
        ],
    ];

    public function __construct(private readonly JsonStorage $storage) {}

    /** Returns installed and planned module metadata plus this universe's saved activation state. */
    public function getForUniverse(string $universeId): array
    {
        $universeId = $this->validateUniverse($universeId);
        $record = $this->loadOrCreateSettings($universeId);
        $enabled = array_fill_keys($this->normalizeStoredEnabled($record['enabled_modules'] ?? self::DEFAULT_ENABLED), true);
        $modules = [];
        foreach (self::MODULES as $id => $definition) {
            $required = (bool)$definition['required'];
            $installed = (bool)$definition['installed'];
            $modules[] = [
                'id' => $id,
                'label' => (string)$definition['label'],
                'version' => $definition['version'],
                'installed' => $installed,
                'required' => $required,
                'toggleable' => $installed && !$required,
                'enabled' => $required || ($installed && isset($enabled[$id])),
                'status' => !$installed ? 'planned' : ($required ? 'required' : (isset($enabled[$id]) ? 'enabled' : 'disabled')),
                'dependencies' => array_values($definition['dependencies']),
                'description' => (string)$definition['description'],
                'features' => array_values($definition['features']),
            ];
        }
        return [
            'universe_id' => $universeId,
            'revision' => (int)($record['revision'] ?? 0),
            'enabled_modules' => array_values($this->normalizeStoredEnabled($record['enabled_modules'] ?? self::DEFAULT_ENABLED)),
            'modules' => $modules,
            'updated_at' => $record['updated_at'] ?? null,
            'data_policy' => 'Disabling a module blocks its gameplay API for this universe. Existing records, progression, inventory, survey results, deposits and resource lots are retained.',
        ];
    }

    public function isEnabled(string $universeId, string $moduleId): bool
    {
        if (!isset(self::MODULES[$moduleId]) || !(bool)self::MODULES[$moduleId]['installed']) return false;
        if ((bool)self::MODULES[$moduleId]['required']) return true;
        $config = $this->getForUniverse($universeId);
        return in_array($moduleId, $config['enabled_modules'], true);
    }

    /** Builds a dependency-aware, non-mutating activation preview. */
    public function preview(string $universeId, array $requestedEnabled): array
    {
        $current = $this->getForUniverse($universeId);
        $normalized = $this->normalizeRequestedEnabled($requestedEnabled);
        $adjustments = [];

        // Mining requires Skills. In the Workbench, disabling the currently-enabled
        // Skills checkbox takes precedence and cascades Mining off even if its box was
        // left checked. If Skills is already off and Mining is explicitly requested,
        // enable Skills as the prerequisite and explain that dependency in the preview.
        $skillsCurrentlyEnabled = in_array('core.skills', $current['enabled_modules'], true);
        $skillsRequested = in_array('core.skills', $normalized, true);
        $miningRequested = in_array('core.mining', $normalized, true);
        $miningCurrentlyEnabled = in_array('core.mining', $current['enabled_modules'], true);
        if (!$skillsRequested && $skillsCurrentlyEnabled && ($miningRequested || $miningCurrentlyEnabled)) {
            $normalized = array_values(array_diff($normalized, ['core.mining']));
            $adjustments[] = 'Planetary Surveying & Hand Mining will also be disabled because it depends on Skills.';
        } elseif ($miningRequested && !$skillsRequested) {
            $normalized[] = 'core.skills';
            $adjustments[] = 'Skills will also be enabled because Planetary Surveying & Hand Mining depends on Skills.';
        }
        $normalized = $this->normalizeStoredEnabled($normalized);

        $before = $current['enabled_modules'];
        $changes = [];
        foreach (['core.skills', 'core.mining'] as $moduleId) {
            $was = in_array($moduleId, $before, true);
            $will = in_array($moduleId, $normalized, true);
            if ($was !== $will) {
                $changes[] = [
                    'id' => $moduleId,
                    'label' => self::MODULES[$moduleId]['label'],
                    'from' => $was ? 'enabled' : 'disabled',
                    'to' => $will ? 'enabled' : 'disabled',
                ];
            }
        }

        $impact = [];
        foreach ($changes as $change) {
            if ($change['id'] === 'core.mining' && $change['to'] === 'disabled') {
                $impact[] = 'Mining, planetary surveying, extraction and sample-analysis endpoints will be unavailable in this universe.';
                $impact[] = 'Saved resource surveys, deposits, extracted lots, hidden QL and inventory records will remain stored.';
            }
            if ($change['id'] === 'core.skills' && $change['to'] === 'disabled') {
                $impact[] = 'The Skills interface and skill progression API will be unavailable in this universe.';
                $impact[] = 'Existing skill levels and experience remain stored and will be accessible again if Skills is re-enabled.';
            }
            if ($change['id'] === 'core.skills' && $change['to'] === 'enabled') {
                $impact[] = 'Skills and existing character skill progression will become available in this universe.';
            }
            if ($change['id'] === 'core.mining' && $change['to'] === 'enabled') {
                $impact[] = 'Planetary resource surveying, hand extraction and sample analysis will become available in this universe.';
                $impact[] = 'Existing mining records and resource lots will be reused; no deposits or inventory will be regenerated by this change.';
            }
        }
        if ($changes === []) $impact[] = 'No activation changes are required. No data will be modified.';

        $previewHash = hash('sha256', $current['universe_id'] . '|' . $current['revision'] . '|' . implode(',', $normalized));
        return [
            'universe_id' => $current['universe_id'],
            'expected_revision' => $current['revision'],
            'enabled_modules_before' => $before,
            'enabled_modules_after' => $normalized,
            'changes' => $changes,
            'dependency_adjustments' => $adjustments,
            'impact' => array_values(array_unique($impact)),
            'data_preserved' => true,
            'preview_hash' => $previewHash,
            'executable' => $changes !== [],
        ];
    }

    /** Applies only the exact previewed change, using a revision-checked storage transaction. */
    public function apply(string $universeId, array $requestedEnabled, int $expectedRevision, string $previewHash): array
    {
        $universeId = $this->validateUniverse($universeId);
        $preview = $this->preview($universeId, $requestedEnabled);
        if ($expectedRevision !== $preview['expected_revision']) {
            throw new RuntimeException('Module configuration revision conflict. Refresh the module list and generate a new preview.');
        }
        if (!hash_equals((string)$preview['preview_hash'], $previewHash)) {
            throw new RuntimeException('Module change does not match the preview. Generate a new preview before applying.');
        }
        if (!$preview['executable']) return ['configuration' => $this->getForUniverse($universeId), 'changed' => false, 'changes' => []];

        $updated = $this->storage->transact('universe_modules', $universeId, function (array $record) use ($expectedRevision, $preview): array {
            $revision = (int)($record['revision'] ?? 0);
            if ($revision !== $expectedRevision) throw new RuntimeException('Module configuration revision conflict. Another change was saved; refresh and preview again.');
            $record['enabled_modules'] = $preview['enabled_modules_after'];
            $record['revision'] = $revision + 1;
            $record['updated_at'] = gmdate('c');
            $record['last_change'] = [
                'revision' => $record['revision'],
                'changed_at' => $record['updated_at'],
                'changes' => $preview['changes'],
            ];
            return $record;
        });

        return [
            'configuration' => $this->getForUniverse($universeId),
            'changed' => true,
            'changes' => $preview['changes'],
            'revision' => (int)$updated['revision'],
        ];
    }

    private function validateUniverse(string $universeId): string
    {
        $universeId = trim($universeId);
        if ($universeId === '') throw new RuntimeException('Universe ID is required.');
        if (!preg_match('/^[A-Za-z0-9_-]{3,100}$/', $universeId)) throw new RuntimeException('Universe ID has an invalid format.');
        $universe = $this->storage->read('universes', $universeId);
        if (!is_array($universe) || (string)($universe['id'] ?? '') !== $universeId) throw new RuntimeException('The selected universe does not exist.');
        return $universeId;
    }

    private function loadOrCreateSettings(string $universeId): array
    {
        $default = [
            'id' => $universeId,
            'universe_id' => $universeId,
            'schema_version' => 1,
            'revision' => 0,
            // Migration default intentionally preserves the mechanics that are already in use.
            'enabled_modules' => self::DEFAULT_ENABLED,
            'created_at' => gmdate('c'),
            'updated_at' => null,
        ];
        return $this->storage->createIfAbsent('universe_modules', $universeId, $default);
    }

    private function normalizeRequestedEnabled(array $requestedEnabled): array
    {
        if (!array_is_list($requestedEnabled)) throw new RuntimeException('Enabled modules must be supplied as a list.');
        $result = [];
        foreach ($requestedEnabled as $moduleId) {
            if (!is_string($moduleId) || !isset(self::MODULES[$moduleId])) throw new RuntimeException('An unknown module was included in the activation request.');
            $definition = self::MODULES[$moduleId];
            if (!$definition['installed'] || $definition['required']) {
                if (!$definition['installed']) throw new RuntimeException('A planned module cannot be enabled before it is installed: ' . $moduleId);
                continue;
            }
            $result[] = $moduleId;
        }
        return array_values(array_unique($result));
    }

    private function normalizeStoredEnabled(mixed $enabled): array
    {
        if (!is_array($enabled)) $enabled = self::DEFAULT_ENABLED;
        $valid = [];
        foreach ($enabled as $moduleId) {
            if (is_string($moduleId) && isset(self::MODULES[$moduleId]) && self::MODULES[$moduleId]['installed'] && !self::MODULES[$moduleId]['required']) $valid[] = $moduleId;
        }
        $valid = array_values(array_unique($valid));
        // Old/partially written settings are normalized to satisfy the dependency graph.
        if (in_array('core.mining', $valid, true) && !in_array('core.skills', $valid, true)) $valid[] = 'core.skills';
        $ordered = [];
        foreach (['core.skills', 'core.mining'] as $knownId) if (in_array($knownId, $valid, true)) $ordered[] = $knownId;
        return $ordered;
    }
}
