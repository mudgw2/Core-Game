<?php
declare(strict_types=1);

namespace Core\Modules\Mining;

use Core\Modules\Characters\CharacterLifecycleGuard;
use Core\Modules\Characters\CharacterSkillService;
use Core\Modules\Characters\CharacterUniverseContext;
use Core\Modules\ContentCatalog;
use Core\Modules\Universe\UniverseLifecycleGuard;
use Core\Modules\Universe\WorldGenerator;
use Core\Storage\JsonStorage;
use RuntimeException;

/** Character-persistent planetary hand-sampling, resource spawns, and resource-specific surveying. */
final class MiningService
{
    public function __construct(private readonly JsonStorage $storage, private readonly CharacterSkillService $skills) {}

    public function status(string $universeId, string $characterId, string $worldId): array
    {
        [$character, , $world] = $this->worldContext($universeId, $characterId, $worldId);
        $character = $this->ensureStarterScanner($characterId);
        $skillSheet = $this->skills->sheetForCharacter($character);
        if ((string)($world['type'] ?? '') === 'gas_giant') {
            return [
                'surveyed' => false, 'mineable' => false,
                'unavailable_reason' => 'This gas giant has no accessible solid surface for conventional hand sampling.',
                'world' => ['id' => $worldId, 'name' => (string)($world['name'] ?? $worldId), 'type' => 'gas_giant'],
                'resources' => [], 'deposits' => [], 'surface_nodes' => [], 'last_survey' => null, 'last_surveys' => [],
                'selected_resource_id' => '', 'surveyed_region_count' => 0, 'surveying_level' => 0,
                'spawn_cycle' => MiningCatalog::spawnCycle(), 'character_revision' => (int)($character['revision'] ?? 0),
                'skills' => $skillSheet, 'inventory' => self::publicInventory(is_array($character['inventory'] ?? null) ? $character['inventory'] : []), 'scanner' => self::scannerState($character), 'prototype_scope' => 'resource_specific_spherical_hand_sampling',
            ];
        }
        $cycle = MiningCatalog::spawnCycle();
        $mining = is_array($character['mining'] ?? null) ? $character['mining'] : [];
        $worlds = is_array($mining['worlds'] ?? null) ? $mining['worlds'] : [];
        $worldState = is_array($worlds[$worldId] ?? null) ? $worlds[$worldId] : [];
        $sameCycle = (string)($worldState['spawn_cycle_id'] ?? '') === $cycle['id'];
        $generated = MiningCatalog::generateDeposits($world, $cycle['id']);
        $savedDeposits = $sameCycle && is_array($worldState['deposits'] ?? null) ? $worldState['deposits'] : [];
        $deposits = [];
        foreach ($generated as $deposit) {
            $saved = $savedDeposits[$deposit['id']] ?? null;
            $deposits[] = self::publicDeposit(is_array($saved) ? $saved : $deposit);
        }
        $resources = [];
        foreach (MiningCatalog::resourcesForWorld($world, $cycle['id']) as $resource) {
            $deposit = null;
            foreach ($deposits as $candidate) if (($candidate['resource_type'] ?? '') === $resource['id']) { $deposit = $candidate; break; }
            $resources[] = array_merge($resource, [
                'deposit_id' => $deposit['id'] ?? null,
                'remaining_units' => (int)($deposit['remaining_units'] ?? 0),
            ]);
        }
        // Surface scenery is a deterministic world baseline. Persisted depletion
        // overlays that baseline and is independent of the survey spawn cycle.
        $generatedSurfaceNodes = SurfaceResourceCatalog::generate($world);
        $savedSurfaceNodes = is_array($worldState['surface_nodes'] ?? null) ? $worldState['surface_nodes'] : [];
        $surfaceNodes = [];
        foreach ($generatedSurfaceNodes as $surfaceNode) {
            $savedNode = $savedSurfaceNodes[$surfaceNode['id']] ?? null;
            $surfaceNodes[] = is_array($savedNode)
                ? array_merge($surfaceNode, $savedNode)
                : $surfaceNode;
        }
        $surveys = $sameCycle && is_array($worldState['surveys'] ?? null) ? $worldState['surveys'] : [];
        $lastSurveys = [];
        foreach ($surveys as $resourceId => $entry) {
            if (is_array($entry['map'] ?? null) && (string)($entry['map']['spawn_cycle_id'] ?? '') === $cycle['id']) {
                $lastSurveys[$resourceId] = $entry['map'];
            }
        }
        $lastSurvey = $sameCycle && is_array($worldState['last_survey'] ?? null)
            && (string)($worldState['last_survey']['spawn_cycle_id'] ?? '') === $cycle['id']
            ? $worldState['last_survey'] : null;
        $surveyingLevel = 0;
        foreach ($skillSheet['entries'] as $entry) if (($entry['id'] ?? '') === 'surveying') $surveyingLevel = (int)$entry['level'];
        return [
            'surveyed' => $lastSurvey !== null || $lastSurveys !== [],
            'mineable' => true,
            'world' => ['id' => $worldId, 'name' => (string)($world['name'] ?? $worldId), 'type' => (string)($world['type'] ?? '')],
            'resources' => $resources,
            'deposits' => $deposits,
            'surface_nodes' => $surfaceNodes,
            'last_survey' => $lastSurvey,
            'last_surveys' => $lastSurveys,
            'selected_resource_id' => $sameCycle ? (string)($worldState['selected_resource_id'] ?? '') : '',
            'surveyed_region_count' => $sameCycle && is_array($worldState['surveyed_cells'] ?? null) ? count($worldState['surveyed_cells']) : 0,
            'surveying_level' => $surveyingLevel,
            'scanner' => self::scannerState($character),
            'inventory' => self::publicInventory(is_array($character['inventory'] ?? null) ? $character['inventory'] : []),
            'spawn_cycle' => ['id' => $cycle['id'], 'days' => $cycle['days'], 'starts_at' => $cycle['starts_at'], 'ends_at' => $cycle['ends_at']],
            'character_revision' => (int)($character['revision'] ?? 0),
            'skills' => $skillSheet,
            'prototype_scope' => 'resource_specific_spherical_hand_sampling',
        ];
    }

    public function survey(
        string $universeId,
        string $characterId,
        string $worldId,
        string $resourceId,
        int $expectedRevision,
        float $latitude,
        float $longitude
    ): array {
        $resourceId = trim($resourceId);
        if ($resourceId === '') throw new RuntimeException('Choose a specific resource before surveying.');
        if ($expectedRevision < 0) throw new RuntimeException('Expected character revision must be zero or greater.');
        if (!is_finite($latitude) || !is_finite($longitude) || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            throw new RuntimeException('Survey coordinates must be valid latitude and longitude values.');
        }
        [, , $world] = $this->worldContext($universeId, $characterId, $worldId);
        $cycle = MiningCatalog::spawnCycle();
        $generated = MiningCatalog::generateDeposits($world, $cycle['id']);
        $generatedById = [];
        $resourceDeposit = null;
        foreach ($generated as $deposit) {
            $generatedById[$deposit['id']] = $deposit;
            if (($deposit['resource_type'] ?? '') === $resourceId) $resourceDeposit = $deposit;
        }
        if (!is_array($resourceDeposit)) throw new RuntimeException('The selected resource cannot be hand-sampled on this world.');
        $rules = MiningCatalog::document();
        $status = 'surveyed';
        $skillAwards = [];
        $surveyMap = null;
        $newArea = false;
        $mapWasNew = false;
        $scannerEquipped = false;

        $character = $this->storage->transact('characters', $characterId, function (array $record) use (
            $universeId, $worldId, $world, $resourceId, $cycle, $generatedById, $expectedRevision, $latitude, $longitude,
            $rules, &$status, &$skillAwards, &$surveyMap, &$newArea, &$mapWasNew, &$scannerEquipped
        ): array {
            $this->assertCharacterWorldContext($record, $universeId, (string)($world['system_id'] ?? ''));
            CharacterLifecycleGuard::assertCanPerformGameplayAction($record);
            $actualRevision = (int)($record['revision'] ?? 0);
            if ($actualRevision !== $expectedRevision) throw new RuntimeException('Character revision conflict: expected ' . $expectedRevision . ', current revision is ' . $actualRevision . '.');

            $mining = is_array($record['mining'] ?? null) ? $record['mining'] : ['schema_version' => 3, 'worlds' => []];
            $worlds = is_array($mining['worlds'] ?? null) ? $mining['worlds'] : [];
            $worldState = is_array($worlds[$worldId] ?? null) ? $worlds[$worldId] : [];
            $newSpawnCycle = (string)($worldState['spawn_cycle_id'] ?? '') !== $cycle['id'];
            if ($newSpawnCycle) {
                // Surface patches are part of the persistent world baseline,
                // not the timed mineral spawn cycle. Preserve all depletion.
                $worldState = [
                    'world_id' => $worldId,
                    'system_id' => (string)($world['system_id'] ?? ''),
                    'world_name' => (string)($world['name'] ?? $worldId),
                    'spawn_cycle_id' => $cycle['id'],
                    'spawn_cycle_starts_at' => $cycle['starts_at'],
                    'spawn_cycle_ends_at' => $cycle['ends_at'],
                    'deposits' => $generatedById,
                    'surveyed_cells' => [],
                    'surveys' => [],
                    'surface_nodes' => is_array($worldState['surface_nodes'] ?? null) ? $worldState['surface_nodes'] : [],
                    'surveyed_at' => gmdate('c'),
                ];
            } elseif (!is_array($worldState['deposits'] ?? null)) {
                $worldState['deposits'] = $generatedById;
            }

            $depositId = (string)($generatedById[array_key_first($generatedById)]['id'] ?? '');
            foreach ($generatedById as $id => $generatedDeposit) {
                if (($generatedDeposit['resource_type'] ?? '') === $resourceId) { $depositId = (string)$id; break; }
            }
            if ($depositId === '' || !isset($worldState['deposits'][$depositId])) throw new RuntimeException('The selected resource spawn could not be initialized.');

            $scannerEquipped = self::scannerState($record)['equipped'];
            $skillsSheet = $this->skills->sheetForCharacter($record);
            $surveyingLevel = 0;
            foreach ($skillsSheet['entries'] as $entry) if (($entry['id'] ?? '') === 'surveying') $surveyingLevel = (int)$entry['level'];
            $scanKey = MiningCatalog::surveyLocationKey($latitude, $longitude, $cycle['id']) . ($scannerEquipped ? ':scanner' : ':hand');
            $priorMap = $worldState['surveys'][$resourceId] ?? null;
            if (is_array($priorMap) && ($priorMap['scan_key'] ?? '') === $scanKey && is_array($priorMap['map'] ?? null)) {
                $status = 'already_surveyed';
                $surveyMap = $priorMap['map'];
                $worlds[$worldId] = $worldState;
                $mining['worlds'] = $worlds;
                $record['mining'] = $mining;
                return $record;
            }

            $surveyMap = MiningCatalog::generateSurveyHeatmap($world, $latitude, $longitude, $surveyingLevel, $resourceId, $cycle['id'], $scannerEquipped ? 9 : 2, $scannerEquipped ? 0 : 60);
            $surveyMap['survey_method'] = $scannerEquipped ? 'mineral_scanner' : 'hand_survey';
            $surveyMap['scanner_equipped'] = $scannerEquipped;
            $surveyMap['surveyed_at'] = gmdate('c');
            $surveyedCells = is_array($worldState['surveyed_cells'] ?? null) ? $worldState['surveyed_cells'] : [];
            $newArea = !isset($surveyedCells[$scanKey]);
            $surveyedCells[$scanKey] = [
                'latitude' => round($latitude, 6), 'longitude' => round($longitude, 6),
                'surveyed_at' => $surveyMap['surveyed_at'], 'surveying_level' => $surveyingLevel,
            ];
            if (count($surveyedCells) > 1000) array_shift($surveyedCells);
            $worldState['surveyed_cells'] = $surveyedCells;
            $worldState['surveys'] = is_array($worldState['surveys'] ?? null) ? $worldState['surveys'] : [];
            $worldState['surveys'][$resourceId] = ['scan_key' => $scanKey, 'map' => $surveyMap];
            $worldState['last_survey'] = $surveyMap;
            $worldState['selected_resource_id'] = $resourceId;
            $worldState['last_survey_key'] = $scanKey;
            $worlds[$worldId] = $worldState;
            $mining['schema_version'] = 3;
            $mining['worlds'] = $worlds;
            $record['mining'] = $mining;
            $mapWasNew = true;
            if ($newArea) {
                $status = $newSpawnCycle ? 'new_resource_cycle_surveyed' : 'new_area_surveyed';
                $xpScale = $scannerEquipped ? 1.0 : 0.25;
                $skillAwards[] = $this->skills->awardExperienceInRecord($record, 'surveying', max(1, (int)floor((int)$rules['experience']['surveying'] * $xpScale)), $scannerEquipped ? 'scanner_survey' : 'hand_survey');
                $skillAwards[] = $this->skills->awardExperienceInRecord($record, 'geology', max(1, (int)floor((int)$rules['experience']['geology'] * $xpScale)), $scannerEquipped ? 'scanner_survey' : 'hand_survey');
            } else {
                $status = 'resource_surveyed_in_known_area';
            }
            // The first scan of another resource in an already-known region still
            // persists its independent map, but does not award repeat-scan XP.
            $record['revision'] = $actualRevision + 1;
            return $record;
        });

        $savedWorldState = $character['mining']['worlds'][$worldId] ?? [];
        $savedDeposits = is_array($savedWorldState['deposits'] ?? null) ? $savedWorldState['deposits'] : [];
        return [
            'survey_status' => $status,
            'new_area' => $newArea,
            'map_was_new' => $mapWasNew,
            'survey_map' => $surveyMap ?? null,
            'deposits' => array_values(array_map([self::class, 'publicDeposit'], $savedDeposits)),
            'skills' => $this->skills->sheetForCharacter($character),
            'skill_awards' => $skillAwards,
            'character_revision' => (int)($character['revision'] ?? 0),
            'character' => self::publicCharacter($character),
        ];
    }

    public function extract(
        string $universeId,
        string $characterId,
        string $worldId,
        string $depositId,
        int $requestedUnits,
        int $expectedRevision,
        string $resourceId,
        ?int $surveyRow = null,
        ?int $surveyColumn = null
    ): array {
        $resourceId = trim($resourceId);
        if ($resourceId === '') throw new RuntimeException('Choose the resource you are hand-sampling.');
        if ($expectedRevision < 0) throw new RuntimeException('Expected character revision must be zero or greater.');
        if (($surveyRow === null) !== ($surveyColumn === null) || ($surveyRow !== null && ($surveyRow < 0 || $surveyColumn < 0))) {
            throw new RuntimeException('Survey square coordinates must include a non-negative row and column.');
        }
        $catalog = MiningCatalog::document();
        if ($requestedUnits < 1 || $requestedUnits > (int)$catalog['max_extraction_per_action']) throw new RuntimeException('Extraction quantity must be between 1 and ' . $catalog['max_extraction_per_action'] . ' units.');
        [, , $world] = $this->worldContext($universeId, $characterId, $worldId);
        $cycle = MiningCatalog::spawnCycle();
        $resultDeposit = [];
        $reward = [];
        $skillAward = [];
        $heatPercent = 0;
        $noConcentration = false;

        $character = $this->storage->transact('characters', $characterId, function (array $record) use (
            $universeId, $worldId, $depositId, $resourceId, $requestedUnits, $expectedRevision, $surveyRow, $surveyColumn,
            $world, $catalog, $cycle, &$resultDeposit, &$reward, &$skillAward, &$heatPercent, &$noConcentration
        ): array {
            $this->assertCharacterWorldContext($record, $universeId, (string)($world['system_id'] ?? ''));
            CharacterLifecycleGuard::assertCanPerformGameplayAction($record);
            $actualRevision = (int)($record['revision'] ?? 0);
            if ($actualRevision !== $expectedRevision) throw new RuntimeException('Character revision conflict: expected ' . $expectedRevision . ', current revision is ' . $actualRevision . '.');
            $worldState = $record['mining']['worlds'][$worldId] ?? null;
            if (!is_array($worldState) || (string)($worldState['spawn_cycle_id'] ?? '') !== $cycle['id'] || !is_array($worldState['deposits'] ?? null)) {
                throw new RuntimeException('The resource spawn cycle has changed. Survey the selected resource again.');
            }
            $deposit = $worldState['deposits'][$depositId] ?? null;
            if (!is_array($deposit)) throw new RuntimeException('The selected resource spawn was not found in this survey.');
            if (($deposit['spawn_active'] ?? false) !== true) throw new RuntimeException('This resource is not currently spawned on this world.');
            $map = is_array($worldState['surveys'][$deposit['resource_type']]['map'] ?? null) ? $worldState['surveys'][$deposit['resource_type']]['map'] : null;
            if (!is_array($map) || (string)($map['spawn_cycle_id'] ?? '') !== $cycle['id']) throw new RuntimeException('Survey the selected resource before extracting.');
            if ($resourceId !== (string)$deposit['resource_type']) throw new RuntimeException('The selected resource does not match the surveyed resource field.');
            $remaining = max(0, (int)($deposit['remaining_units'] ?? 0));
            if ($remaining < 1) throw new RuntimeException('This resource spawn has been exhausted.');

            $cells = is_array($map['cells'] ?? null) ? $map['cells'] : [];
            $selectedCell = null;
            foreach ($cells as $cell) {
                if (!is_array($cell)) continue;
                if ($surveyRow === null) {
                    if (($cell['is_player_position'] ?? false) === true) { $selectedCell = $cell; break; }
                } elseif ((int)($cell['row'] ?? -1) === $surveyRow && (int)($cell['column'] ?? -1) === $surveyColumn) {
                    $selectedCell = $cell; break;
                }
            }
            if (!is_array($selectedCell)) throw new RuntimeException('The selected survey square is not part of the saved map for this resource. Survey the area again.');
            $heatPercent = max(0, min(100, (int)($selectedCell['concentration_percent'] ?? 0)));
            $skills = is_array($record['skills'] ?? null) ? $record['skills'] : [];
            $skillEntries = is_array($skills['entries'] ?? null) ? $skills['entries'] : [];
            $skillRecord = is_array($skillEntries['mining'] ?? null) ? $skillEntries['mining'] : [];
            $miningLevel = max(0, min(5, (int)($skillRecord['level'] ?? 0)));
            $heatAdjustedBase = (int)round($requestedUnits * ($heatPercent / 100), 0, PHP_ROUND_HALF_UP);
            if ($heatPercent <= 0 || $heatAdjustedBase < 1) {
                $noConcentration = true;
                $resultDeposit = $deposit;
                $reward = ['resource' => (string)$deposit['resource'], 'resource_type' => (string)$deposit['resource_type'], 'label' => (string)$deposit['resource_label'], 'quantity' => 0, 'deposit_id' => $depositId, 'heat_percent' => $heatPercent, 'base_quantity' => 0, 'skill_bonus' => 0];
                return $record;
            }
            // Skill improves yield after the heat-based base. QL never changes
            // extraction quantity; low-QL lots remain valid future crafting XP stock.
            $scannerEquippedForSurvey = ($map['scanner_equipped'] ?? false) === true;
            $skillBonus = intdiv($heatAdjustedBase * $miningLevel, 10);
            $yield = $heatAdjustedBase + $skillBonus;
            if (!$scannerEquippedForSurvey) $yield = min(1, $yield);
            else $yield = (int)floor($yield * 1.2);
            $yield = min($remaining, max(0, $yield));
            $deposit['remaining_units'] = $remaining - $yield;
            $deposit['extracted_units'] = (int)($deposit['extracted_units'] ?? 0) + $yield;
            $deposit['last_extraction_heat_percent'] = $heatPercent;
            $deposit['last_extraction_survey_cell'] = ['row' => (int)$selectedCell['row'], 'column' => (int)$selectedCell['column']];
            $record['mining']['worlds'][$worldId]['deposits'][$depositId] = $deposit;

            $inventory = is_array($record['inventory'] ?? null) ? $record['inventory'] : [];
            $resources = is_array($inventory['resources'] ?? null) ? $inventory['resources'] : [];
            $resourceItemId = (string)$deposit['resource'];
            $items = ContentCatalog::entries('items');
            if ($resourceItemId === '' || !isset($items[$resourceItemId])) throw new RuntimeException('The selected resource spawn references an unknown inventory item.');
            $resources[$resourceItemId] = (int)($resources[$resourceItemId] ?? 0) + $yield;
            $inventory['resources'] = $resources;
            $lotId = 'lot_' . substr(hash('sha256', (string)$record['id'] . ':' . $worldId . ':' . $depositId . ':' . $actualRevision . ':' . $resourceItemId), 0, 22);
            $lots = is_array($inventory['resource_lots'] ?? null) ? array_values($inventory['resource_lots']) : [];
            $spawnQualityKnown = false;
            $spawnQualityDiscoveredAt = '';
            foreach ($lots as $existingLot) {
                if (is_array($existingLot)
                    && (string)($existingLot['spawn_id'] ?? '') === $depositId
                    && (string)($existingLot['spawn_cycle_id'] ?? '') === $cycle['id']
                    && (string)($existingLot['world_id'] ?? '') === $worldId
                    && ($existingLot['quality_discovered'] ?? false) === true) {
                    $spawnQualityKnown = true;
                    $spawnQualityDiscoveredAt = (string)($existingLot['quality_discovered_at'] ?? '');
                    break;
                }
            }
            $lots[] = [
                'id' => $lotId,
                'item_id' => $resourceItemId,
                'resource_type' => (string)$deposit['resource_type'],
                'quantity' => $yield,
                'quality_level' => (int)($deposit['quality_level'] ?? 1),
                'characteristics' => is_array($deposit['characteristics'] ?? null) ? $deposit['characteristics'] : [],
                'quality_discovered' => $spawnQualityKnown,
                'quality_discovered_at' => $spawnQualityDiscoveredAt,
                'analysis_method' => $spawnQualityKnown ? 'field_assay' : '',
                'world_id' => $worldId,
                'spawn_cycle_id' => $cycle['id'],
                'spawn_id' => $depositId,
                'recorded_at' => gmdate('c'),
            ];
            $inventory['resource_lots'] = $lots;
            $ledger = is_array($inventory['ledger'] ?? null) ? array_values($inventory['ledger']) : [];
            $ledgerId = 'mine_' . substr(hash('sha256', (string)$record['id'] . ':' . $worldId . ':' . $depositId . ':' . $actualRevision), 0, 22);
            $reward = [
                'resource' => $resourceItemId,
                'resource_type' => (string)$deposit['resource_type'],
                'label' => (string)$deposit['resource_label'],
                'quantity' => $yield,
                'deposit_id' => $depositId,
                'heat_percent' => $heatPercent,
                'base_quantity' => $heatAdjustedBase,
                'skill_bonus' => $skillBonus,
                'resource_lot_id' => $lotId,
            ];
            $ledger[] = [
                'id' => $ledgerId, 'type' => 'hand_sampling', 'world_id' => $worldId, 'deposit_id' => $depositId,
                'resource' => $resourceItemId, 'resource_type' => (string)$deposit['resource_type'], 'label' => $reward['label'],
                'quantity' => $yield, 'heat_percent' => $heatPercent,
                'survey_cell' => ['row' => (int)$selectedCell['row'], 'column' => (int)$selectedCell['column']],
                'resource_lot_id' => $lotId, 'spawn_cycle_id' => $cycle['id'], 'recorded_at' => gmdate('c'),
            ];
            $inventory['ledger'] = $ledger;
            $record['inventory'] = $inventory;
            $skillAward = $this->skills->awardExperienceInRecord($record, 'mining', (int)$catalog['experience']['mining'], 'hand_sampling');
            $record['revision'] = $actualRevision + 1;
            $resultDeposit = $deposit;
            return $record;
        });

        return [
            'extraction_status' => $noConcentration ? 'no_concentration' : 'extracted',
            'deposit' => self::publicDeposit($resultDeposit),
            'reward' => $reward,
            'heat_percent' => $heatPercent,
            'skill_award' => $skillAward,
            'skills' => $this->skills->sheetForCharacter($character),
            'character_revision' => (int)($character['revision'] ?? 0),
            'character' => self::publicCharacter($character),
        ];
    }

    /** Harvest a finite deterministic surface patch without tying its depletion to survey-cycle refreshes. */
    public function extractSurfaceNode(string $universeId, string $characterId, string $worldId, string $nodeId, int $quantity, int $expectedRevision): array
    {
        $nodeId = trim($nodeId);
        if ($nodeId === '' || $quantity < 1 || $quantity > 100 || $expectedRevision < 0) {
            throw new RuntimeException('Provide a valid surface node, quantity, and expected revision.');
        }
        [, , $world] = $this->worldContext($universeId, $characterId, $worldId);
        $generated = [];
        foreach (SurfaceResourceCatalog::generate($world) as $node) $generated[$node['id']] = $node;
        if (!isset($generated[$nodeId])) throw new RuntimeException('The selected surface resource node does not exist on this world.');
        $reward = null;
        $savedNode = null;
        $character = $this->storage->transact('characters', $characterId, function (array $record) use (
            $universeId, $worldId, $world, $nodeId, $quantity, $expectedRevision, $generated, &$reward, &$savedNode
        ): array {
            $this->assertCharacterWorldContext($record, $universeId, (string)($world['system_id'] ?? ''));
            CharacterLifecycleGuard::assertCanPerformGameplayAction($record);
            $revision = (int)($record['revision'] ?? 0);
            if ($revision !== $expectedRevision) throw new RuntimeException('Character revision conflict: expected ' . $expectedRevision . ', current revision is ' . $revision . '.');
            $mining = is_array($record['mining'] ?? null) ? $record['mining'] : ['schema_version' => 3, 'worlds' => []];
            $worlds = is_array($mining['worlds'] ?? null) ? $mining['worlds'] : [];
            $worldState = is_array($worlds[$worldId] ?? null) ? $worlds[$worldId] : [];
            $surfaceNodes = is_array($worldState['surface_nodes'] ?? null) ? $worldState['surface_nodes'] : [];
            $node = array_merge($generated[$nodeId], is_array($surfaceNodes[$nodeId] ?? null) ? $surfaceNodes[$nodeId] : []);
            $remaining = max(0, (int)($node['remaining_units'] ?? 0));
            if ($remaining <= 0) throw new RuntimeException('This surface resource patch has been exhausted.');
            $yield = min($remaining, $quantity * max(1, (int)($node['harvest_multiplier'] ?? 1)));
            $itemId = (string)($node['resource_item_id'] ?? '');
            $items = ContentCatalog::entries('items');
            if ($itemId === '' || !isset($items[$itemId])) throw new RuntimeException('The surface patch references an unknown resource item.');
            $node['remaining_units'] = $remaining - $yield;
            $node['extracted_units'] = (int)($node['extracted_units'] ?? 0) + $yield;
            $node['last_harvested_at'] = gmdate('c');
            $surfaceNodes[$nodeId] = $node;
            $worldState['surface_nodes'] = $surfaceNodes;
            $worldState['world_id'] = $worldId;
            $worldState['system_id'] = (string)($world['system_id'] ?? '');
            $worlds[$worldId] = $worldState;
            $mining['schema_version'] = max(3, (int)($mining['schema_version'] ?? 3));
            $mining['worlds'] = $worlds;
            $record['mining'] = $mining;

            $inventory = is_array($record['inventory'] ?? null) ? $record['inventory'] : [];
            $resources = is_array($inventory['resources'] ?? null) ? $inventory['resources'] : [];
            $resources[$itemId] = (int)($resources[$itemId] ?? 0) + $yield;
            $inventory['resources'] = $resources;
            $lots = is_array($inventory['resource_lots'] ?? null) ? array_values($inventory['resource_lots']) : [];
            $lotId = 'lot_' . substr(hash('sha256', (string)$record['id'] . ':' . $worldId . ':' . $nodeId . ':' . $revision), 0, 22);
            $lots[] = [
                'id' => $lotId, 'item_id' => $itemId, 'resource_type' => $itemId,
                'quantity' => $yield, 'quality_level' => 1, 'characteristics' => [],
                'quality_discovered' => false, 'world_id' => $worldId,
                'spawn_cycle_id' => 'surface_baseline', 'spawn_id' => $nodeId,
                'recorded_at' => gmdate('c'),
            ];
            $inventory['resource_lots'] = $lots;
            $ledger = is_array($inventory['ledger'] ?? null) ? array_values($inventory['ledger']) : [];
            $ledger[] = [
                'id' => 'surface_harvest_' . substr(hash('sha256', $nodeId . ':' . $revision . ':' . $record['id']), 0, 20),
                'type' => 'surface_harvest', 'world_id' => $worldId, 'node_id' => $nodeId,
                'resource' => $itemId, 'label' => (string)($node['resource_label'] ?? $itemId),
                'quantity' => $yield, 'resource_lot_id' => $lotId, 'recorded_at' => gmdate('c'),
            ];
            $inventory['ledger'] = $ledger;
            $record['inventory'] = $inventory;
            $record['revision'] = $revision + 1;
            $savedNode = $node;
            $reward = ['resource' => $itemId, 'label' => (string)($node['resource_label'] ?? $itemId), 'quantity' => $yield, 'node_id' => $nodeId, 'resource_lot_id' => $lotId];
            return $record;
        });
        return [
            'harvest_status' => 'harvested', 'surface_node' => $savedNode,
            'reward' => $reward, 'character_revision' => (int)($character['revision'] ?? 0),
            'character' => self::publicCharacter($character),
        ];
    }

    /** One-time starter equipment grant. Existing characters are migrated safely without duplicates. */
    private function ensureStarterScanner(string $characterId): array
    {
        return $this->storage->transact('characters', $characterId, static function (array $record): array {
            $inventory = is_array($record['inventory'] ?? null) ? $record['inventory'] : [];
            $tools = is_array($inventory['tools'] ?? null) ? $inventory['tools'] : [];
            $hasScanner = false;
            foreach ($tools as $tool) if (is_array($tool) && ($tool['item_id'] ?? '') === 'mineral_scanner') { $hasScanner = true; break; }
            if (!$hasScanner) {
                $tools[] = [
                    'instance_id' => 'tool_' . substr(hash('sha256', (string)$record['id'] . ':starter:mineral_scanner'), 0, 20),
                    'item_id' => 'mineral_scanner', 'label' => 'Mineral Scanner', 'category' => 'survey_tool',
                    'model' => 'assets/models/tools/mineral_scanner_tool.glb', 'acquired_at' => gmdate('c'), 'source' => 'starter_equipment'
                ];
                $inventory['tools'] = $tools;
                $inventory['equipped_tools'] = is_array($inventory['equipped_tools'] ?? null) ? $inventory['equipped_tools'] : [];
                $record['inventory'] = $inventory;
                $record['revision'] = (int)($record['revision'] ?? 0) + 1;
            }
            return $record;
        });
    }

    private static function scannerState(array $character): array
    {
        $inventory = is_array($character['inventory'] ?? null) ? $character['inventory'] : [];
        $tools = is_array($inventory['tools'] ?? null) ? $inventory['tools'] : [];
        $scanner = null;
        foreach ($tools as $tool) if (is_array($tool) && ($tool['item_id'] ?? '') === 'mineral_scanner') { $scanner = $tool; break; }
        $equipped = is_array($inventory['equipped_tools'] ?? null) ? $inventory['equipped_tools'] : [];
        return ['owned' => is_array($scanner), 'equipped' => is_array($scanner) && (string)($equipped['surveying'] ?? '') === (string)($scanner['instance_id'] ?? ''), 'item' => $scanner];
    }

    public function setScannerEquipped(string $universeId, string $characterId, int $expectedRevision, bool $equipped): array
    {
        $result = [];
        $character = $this->storage->transact('characters', $characterId, function (array $record) use ($universeId, $expectedRevision, $equipped, &$result): array {
            if (CharacterUniverseContext::activeUniverseId($record) !== $universeId) throw new RuntimeException('Character does not belong to the selected universe.');
            CharacterLifecycleGuard::assertCanPerformGameplayAction($record);
            $revision = (int)($record['revision'] ?? 0);
            if ($revision !== $expectedRevision) throw new RuntimeException('Character revision conflict: expected ' . $expectedRevision . ', current revision is ' . $revision . '.');
            $inventory = is_array($record['inventory'] ?? null) ? $record['inventory'] : [];
            $tools = is_array($inventory['tools'] ?? null) ? $inventory['tools'] : [];
            $scanner = null;
            foreach ($tools as $tool) if (is_array($tool) && ($tool['item_id'] ?? '') === 'mineral_scanner') { $scanner = $tool; break; }
            if (!is_array($scanner)) throw new RuntimeException('This character does not own a Mineral Scanner.');
            $equippedTools = is_array($inventory['equipped_tools'] ?? null) ? $inventory['equipped_tools'] : [];
            if ($equipped) $equippedTools['surveying'] = (string)$scanner['instance_id'];
            elseif ((string)($equippedTools['surveying'] ?? '') === (string)$scanner['instance_id']) unset($equippedTools['surveying']);
            $inventory['equipped_tools'] = $equippedTools;
            $record['inventory'] = $inventory;
            $record['revision'] = $revision + 1;
            $result = self::scannerState($record);
            return $record;
        });
        return ['scanner' => self::scannerState($character), 'character_revision' => (int)($character['revision'] ?? 0), 'character' => self::publicCharacter($character)];
    }

    private static function publicDeposit(array $deposit): array
    {
        unset($deposit['quality_level'], $deposit['characteristics'], $deposit['quality_discovered'], $deposit['spawn_fingerprint']);
        return $deposit;
    }

    /** Analyze one raw sample; the measured QL belongs to its resource spawn, so all lots from that spawn are revealed together. */
    public function analyzeResourceLot(string $universeId, string $characterId, string $lotId, int $expectedRevision): array
    {
        $universeId = trim($universeId);
        $characterId = trim($characterId);
        $lotId = trim($lotId);
        if ($universeId === '' || $characterId === '' || $lotId === '') throw new RuntimeException('universe_id, character_id, and lot_id are required.');
        if ($expectedRevision < 0) throw new RuntimeException('Expected character revision must be zero or greater.');

        $analysis = [];
        $revealedLots = 0;
        $analysisStatus = 'analyzed';
        $character = $this->storage->transact('characters', $characterId, function (array $record) use (
            $universeId, $lotId, $expectedRevision, &$analysis, &$revealedLots, &$analysisStatus
        ): array {
            if (CharacterUniverseContext::activeUniverseId($record) !== $universeId) throw new RuntimeException('Character does not belong to the selected universe.');
            CharacterLifecycleGuard::assertCanPerformGameplayAction($record);
            $actualRevision = (int)($record['revision'] ?? 0);
            if ($actualRevision !== $expectedRevision) throw new RuntimeException('Character revision conflict: expected ' . $expectedRevision . ', current revision is ' . $actualRevision . '.');

            $inventory = is_array($record['inventory'] ?? null) ? $record['inventory'] : [];
            $lots = is_array($inventory['resource_lots'] ?? null) ? array_values($inventory['resource_lots']) : [];
            $targetIndex = null;
            foreach ($lots as $index => $lot) {
                if (is_array($lot) && (string)($lot['id'] ?? '') === $lotId) { $targetIndex = $index; break; }
            }
            if ($targetIndex === null) throw new RuntimeException('The selected raw-resource sample lot was not found in this character inventory.');
            $target = $lots[$targetIndex];
            $quality = filter_var($target['quality_level'] ?? null, FILTER_VALIDATE_INT);
            $characteristics = is_array($target['characteristics'] ?? null) ? $target['characteristics'] : [];
            if ($quality === false || $quality < 1 || $quality > 100 || $characteristics === []) {
                throw new RuntimeException('This sample does not contain analyzable raw-resource quality data.');
            }

            $spawnId = (string)($target['spawn_id'] ?? '');
            $spawnCycleId = (string)($target['spawn_cycle_id'] ?? '');
            $worldId = (string)($target['world_id'] ?? '');
            $resourceType = (string)($target['resource_type'] ?? '');
            $now = gmdate('c');
            foreach ($lots as $index => $lot) {
                if (!is_array($lot)) continue;
                $sameSpawn = $spawnId !== '' && $spawnCycleId !== ''
                    ? ((string)($lot['spawn_id'] ?? '') === $spawnId
                        && (string)($lot['spawn_cycle_id'] ?? '') === $spawnCycleId
                        && (string)($lot['world_id'] ?? '') === $worldId)
                    : ((string)($lot['id'] ?? '') === $lotId);
                if (!$sameSpawn) continue;
                if (($lot['quality_discovered'] ?? false) !== true) $revealedLots++;
                $lots[$index]['quality_discovered'] = true;
                $lots[$index]['quality_discovered_at'] = (string)($lot['quality_discovered_at'] ?? $now);
                $lots[$index]['analysis_method'] = 'field_assay';
            }

            if ($revealedLots === 0) {
                $analysisStatus = 'already_analyzed';
            } else {
                $inventory['resource_lots'] = $lots;
                $record['inventory'] = $inventory;
                $record['revision'] = $actualRevision + 1;
            }
            $analysis = [
                'lot_id' => $lotId,
                'item_id' => (string)($target['item_id'] ?? ''),
                'resource_type' => $resourceType,
                'spawn_id' => $spawnId,
                'spawn_cycle_id' => $spawnCycleId,
                'quality_level' => (int)$quality,
                'characteristics' => $characteristics,
                'method' => 'field_assay',
                'lots_revealed' => $revealedLots,
            ];
            return $record;
        });

        return [
            'analysis_status' => $analysisStatus,
            'analysis' => $analysis,
            'character_revision' => (int)($character['revision'] ?? 0),
            'character' => self::publicCharacter($character),
        ];
    }

    /** Public item-lot identity preserves separate stacks and reveals QL only after an explicit sample assay. */
    public static function publicInventory(array $inventory): array
    {
        $lots = is_array($inventory['resource_lots'] ?? null) ? $inventory['resource_lots'] : [];
        $publicLots = [];
        foreach ($lots as $lot) {
            if (!is_array($lot)) continue;
            $publicLot = [
                'id' => (string)($lot['id'] ?? ''),
                'item_id' => (string)($lot['item_id'] ?? ''),
                'resource_type' => (string)($lot['resource_type'] ?? ''),
                'quantity' => max(0, (int)($lot['quantity'] ?? 0)),
                'world_id' => (string)($lot['world_id'] ?? ''),
                'spawn_cycle_id' => (string)($lot['spawn_cycle_id'] ?? ''),
                'spawn_id' => (string)($lot['spawn_id'] ?? ''),
                'recorded_at' => (string)($lot['recorded_at'] ?? ''),
                'acquisition_method' => (string)($lot['acquisition_method'] ?? 'hand_sampling'),
                'quality_discovered' => ($lot['quality_discovered'] ?? false) === true,
            ];
            if ($publicLot['quality_discovered']) {
                $publicLot['quality_level'] = max(1, min(100, (int)($lot['quality_level'] ?? 1)));
                $publicLot['characteristics'] = is_array($lot['characteristics'] ?? null) ? $lot['characteristics'] : [];
                $publicLot['quality_discovered_at'] = (string)($lot['quality_discovered_at'] ?? '');
                $publicLot['analysis_method'] = (string)($lot['analysis_method'] ?? 'field_assay');
            }
            $publicLots[] = $publicLot;
        }
        $inventory['resource_lots'] = $publicLots;
        return $inventory;
    }

    /** Redact hidden spawn QL and material attributes from general character-record API responses. */
    public static function redactHiddenResourceData(array $character): array
    {
        if (is_array($character['inventory'] ?? null)) $character['inventory'] = self::publicInventory($character['inventory']);
        $worlds = $character['mining']['worlds'] ?? null;
        if (is_array($worlds)) {
            foreach ($worlds as &$worldState) {
                if (!is_array($worldState) || !is_array($worldState['deposits'] ?? null)) continue;
                foreach ($worldState['deposits'] as &$deposit) if (is_array($deposit)) $deposit = self::publicDeposit($deposit);
                unset($deposit);
            }
            unset($worldState);
            $character['mining']['worlds'] = $worlds;
        }
        return $character;
    }

    /** Only non-secret character projections are returned by gameplay mutation endpoints. */
    private static function publicCharacter(array $character): array
    {
        $inventory = self::publicInventory(is_array($character['inventory'] ?? null) ? $character['inventory'] : []);
        return [
            'id' => (string)($character['id'] ?? ''),
            'revision' => (int)($character['revision'] ?? 0),
            'inventory' => $inventory,
            'skills' => is_array($character['skills'] ?? null) ? $character['skills'] : [],
        ];
    }

    private function worldContext(string $universeId, string $characterId, string $worldId): array
    {
        $universeId = trim($universeId); $characterId = trim($characterId); $worldId = trim($worldId);
        if ($universeId === '' || $characterId === '' || $worldId === '') throw new RuntimeException('universe_id, character_id, and world_id are required.');
        $character = $this->storage->read('characters', $characterId);
        if (!is_array($character) || ($character['id'] ?? null) !== $characterId) throw new RuntimeException('The selected character does not exist.');
        if (CharacterUniverseContext::activeUniverseId($character) !== $universeId) throw new RuntimeException('Character does not belong to the selected universe.');
        CharacterLifecycleGuard::assertCanPerformGameplayAction($character);
        $universe = $this->storage->read('universes', $universeId);
        if (!is_array($universe) || ($universe['id'] ?? null) !== $universeId) throw new RuntimeException('The selected universe does not exist.');
        UniverseLifecycleGuard::assertCanPerformGameplayAction($universe);
        $systemId = CharacterUniverseContext::activeSystemId($character);
        if ($systemId === '') throw new RuntimeException('Character has no current star system.');
        $system = null;
        foreach (($universe['baseline']['systems'] ?? []) as $candidate) if (is_array($candidate) && (string)($candidate['id'] ?? '') === $systemId) { $system = $candidate; break; }
        if (!is_array($system)) throw new RuntimeException('Character current system is not valid in the selected universe.');
        $seed = (string)($universe['seed'] ?? $universe['baseline']['seed'] ?? '');
        $worlds = (new WorldGenerator())->generateForSystem($seed, $system);
        foreach ($worlds as $world) if ((string)($world['id'] ?? '') === $worldId) return [$character, $universe, $world];
        throw new RuntimeException('The selected world does not belong to the character current system.');
    }

    private function assertCharacterWorldContext(array $character, string $universeId, string $systemId): void
    {
        if (CharacterUniverseContext::activeUniverseId($character) !== $universeId) throw new RuntimeException('Character does not belong to the selected universe.');
        if (CharacterUniverseContext::activeSystemId($character) !== $systemId) throw new RuntimeException('Travel to the selected system before mining this world.');
    }
}
