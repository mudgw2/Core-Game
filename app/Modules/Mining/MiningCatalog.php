<?php
declare(strict_types=1);

namespace Core\Modules\Mining;

use Core\Modules\ContentCatalog;
use RuntimeException;

/** Data-driven planetary hand-sampling resources and their deterministic spawn fields. */
final class MiningCatalog
{
    private const WORLD_TYPES = ['asteroid', 'airless', 'desert', 'exotic', 'gas_giant', 'large_terrestrial', 'ocean', 'temperate'];
    private const SOLID_WORLD_TYPES = ['asteroid', 'airless', 'desert', 'exotic', 'large_terrestrial', 'ocean', 'temperate'];

    public static function document(): array
    {
        $path = CORE_ROOT . '/config/content/mining.json';
        $raw = @file_get_contents($path);
        if ($raw === false) throw new RuntimeException('Mining definitions are unavailable.');
        try { $document = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new RuntimeException('Mining definitions contain invalid JSON.', 0, $e); }
        if (!is_array($document) || ($document['schema_version'] ?? null) !== 1
            || !is_int($document['max_extraction_per_action'] ?? null) || $document['max_extraction_per_action'] < 1 || $document['max_extraction_per_action'] > 1000
            || !is_array($document['experience'] ?? null) || !is_array($document['entries'] ?? null) || $document['entries'] === []
            || !is_array($document['resources'] ?? null) || $document['resources'] === []) {
            throw new RuntimeException('Mining definitions have an invalid structure.');
        }
        foreach (['surveying', 'geology', 'mining'] as $skillId) {
            if (!is_int($document['experience'][$skillId] ?? null) || $document['experience'][$skillId] < 1 || $document['experience'][$skillId] > 10000) {
                throw new RuntimeException('Mining experience configuration is invalid for skill: ' . $skillId);
            }
        }
        $cycleDays = $document['spawn_cycle_days'] ?? 14;
        if (!is_int($cycleDays) || $cycleDays < 1 || $cycleDays > 90) throw new RuntimeException('Resource spawn cycle must be between 1 and 90 days.');
        $items = ContentCatalog::entries('items');
        $configuredItemIds = [];
        foreach ($document['resources'] as $id => $resource) {
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', $id) || !is_array($resource)) {
                throw new RuntimeException('Invalid planetary resource definition: ' . (string)$id);
            }
            $itemId = is_string($resource['item_id'] ?? null) ? $resource['item_id'] : '';
            if ($itemId === '' || !isset($items[$itemId])) {
                throw new RuntimeException("Planetary resource '{$id}' references missing item '{$itemId}' in config/content/items.json.");
            }
            if (($items[$itemId]['category'] ?? '') !== 'resource') {
                throw new RuntimeException("Planetary resource '{$id}' must reference an item in the 'resource' category: {$itemId}.");
            }
            $configuredItemIds[$itemId] = true;
            if (!is_string($resource['label'] ?? null) || trim($resource['label']) === ''
                || !is_string($resource['description'] ?? null) || trim($resource['description']) === ''
                || !is_string($resource['category'] ?? null) || trim($resource['category']) === ''
                || !is_string($resource['acquisition_method'] ?? null) || $resource['acquisition_method'] !== 'hand_sampling'
                || !is_int($resource['minimum_units'] ?? null) || !is_int($resource['maximum_units'] ?? null)
                || $resource['minimum_units'] < 1 || $resource['maximum_units'] < $resource['minimum_units'] || $resource['maximum_units'] > 1000000
                || !is_int($resource['ql_min'] ?? null) || !is_int($resource['ql_max'] ?? null)
                || $resource['ql_min'] < 1 || $resource['ql_max'] > 100 || $resource['ql_max'] < $resource['ql_min']
                || !is_int($resource['spawn_chance'] ?? null) || $resource['spawn_chance'] < 0 || $resource['spawn_chance'] > 100
                || !is_array($resource['world_types'] ?? null) || $resource['world_types'] === []) {
                throw new RuntimeException('Invalid planetary resource definition: ' . (string)$id);
            }
            foreach ($resource['world_types'] as $worldType) {
                if (!is_string($worldType) || !in_array($worldType, self::WORLD_TYPES, true) || $worldType === 'gas_giant') {
                    throw new RuntimeException('Invalid world type in planetary resource definition: ' . $id);
                }
            }
            $scales = $resource['field_feature_scales_km'] ?? null;
            if (!is_array($scales) || count($scales) < 4) throw new RuntimeException('Resource field scales are missing for ' . $id . '.');
            foreach (array_slice($scales, 0, 4) as $scale) if (!is_numeric($scale) || (float)$scale < 0.02 || (float)$scale > 1000) throw new RuntimeException('Invalid field scale for ' . $id . '.');
        }

        // Content Items are the source of truth for surveyable resources. Keep
        // explicit mining definitions as overrides, but automatically provide
        // deterministic default mining rules for every other Resource item.
        // This means an administrator only has to create the Content Item; no
        // duplicate registration in mining.json is required.
        $defaultWorldTypes = array_values(array_filter(self::WORLD_TYPES, static fn(string $type): bool => $type !== 'gas_giant'));
        foreach ($items as $itemId => $item) {
            if (($item['category'] ?? '') !== 'resource' || isset($configuredItemIds[$itemId])) continue;
            $label = trim((string)($item['label'] ?? ''));
            if ($label === '') continue;
            $description = trim((string)($item['description'] ?? ''));
            $materialCategory = trim((string)($item['material_category_id'] ?? ''));
            $document['resources'][$itemId] = [
                'label' => $label,
                'description' => $description !== '' ? $description : ($label . ' raw resource.'),
                'category' => $materialCategory !== '' ? $materialCategory : 'unclassified_resource',
                'item_id' => (string)$itemId,
                'acquisition_method' => 'hand_sampling',
                'minimum_units' => 20,
                'maximum_units' => 80,
                'ql_min' => 1,
                'ql_max' => 100,
                'spawn_chance' => 70,
                'world_types' => $defaultWorldTypes,
                'field_feature_scales_km' => [4.0, 1.4, 0.42, 0.11],
                'definition_source' => 'content_item_default',
            ];
        }
        $document['catalog'] = 'mining';
        $document['spawn_cycle_days'] = $cycleDays;
        return $document;
    }

    /** World-wide fixed spawn cadence. Fourteen days is a provisional, JSON-configurable prototype value. */
    public static function spawnCycle(?int $timestamp = null): array
    {
        $days = (int)(self::document()['spawn_cycle_days'] ?? 14);
        $seconds = $days * 86400;
        $now = $timestamp ?? time();
        $index = intdiv(max(0, $now), $seconds);
        $start = $index * $seconds;
        $end = $start + $seconds;
        return [
            'id' => 'cycle_' . $index,
            'days' => $days,
            'starts_at' => gmdate('c', $start),
            'ends_at' => gmdate('c', $end),
            'ends_timestamp' => $end,
        ];
    }

    /** Resource options available to hand-sample on this world; hidden QL/stat rolls are deliberately omitted. */
    public static function resourcesForWorld(array $world, ?string $cycleId = null): array
    {
        $deposits = self::generateDeposits($world, $cycleId);
        $byResource = [];
        foreach ($deposits as $deposit) $byResource[(string)$deposit['resource_type']] = $deposit;
        $options = [];
        $itemDefinitions = ContentCatalog::entries('items');
        foreach (self::document()['resources'] as $id => $definition) {
            if (!in_array((string)($world['type'] ?? ''), self::SOLID_WORLD_TYPES, true)) continue;
            $spawn = $byResource[$id] ?? null;
            $options[] = [
                'id' => $id,
                'item_id' => (string)$definition['item_id'],
                // Legacy bundled icons remain supported. Content Management uploads
                // are stored as icon_asset references and must be resolved by the
                // client through the item-asset endpoint (never copied into mining.json).
                'icon' => (string)($itemDefinitions[(string)$definition['item_id']]['icon'] ?? ''),
                'icon_asset' => (string)($itemDefinitions[(string)$definition['item_id']]['icon_asset'] ?? ''),
                'label' => (string)($itemDefinitions[(string)$definition['item_id']]['label'] ?? $definition['label']),
                'category' => (string)($itemDefinitions[(string)$definition['item_id']]['material_category_id'] ?? $definition['category']),
                'description' => (string)($itemDefinitions[(string)$definition['item_id']]['description'] ?? $definition['description']),
                'acquisition_method' => (string)$definition['acquisition_method'],
                'spawn_active' => is_array($spawn) && ($spawn['spawn_active'] ?? false) === true,
                'deposit_id' => is_array($spawn) ? (string)$spawn['id'] : null,
                'remaining_units' => is_array($spawn) ? (int)$spawn['remaining_units'] : 0,
            ];
        }
        return $options;
    }

    /** Generate one persistent spawn instance per eligible resource and world cycle. */
    public static function generateDeposits(array $world, ?string $cycleId = null): array
    {
        $worldType = (string)($world['type'] ?? '');
        if ($worldType === 'gas_giant') throw new RuntimeException('This gas giant has no accessible solid surface for conventional hand sampling.');
        $worldSeed = (string)($world['seed'] ?? $world['id'] ?? '');
        $worldId = (string)($world['id'] ?? '');
        if ($worldSeed === '' || $worldId === '') throw new RuntimeException('The selected world has no stable generation identity.');
        $cycle = self::spawnCycle();
        $cycleId ??= $cycle['id'];
        $cycleEnd = self::cycleEndForId($cycleId, $cycle);
        $definitions = self::document()['resources'];
        $itemDefinitions = ContentCatalog::entries('items');
        $deposits = [];
        foreach ($definitions as $resourceType => $definition) {
            if (!in_array($worldType, self::SOLID_WORLD_TYPES, true)) continue;
            $spawnSeed = hash('sha256', "CORE-RESOURCE-SPAWN-V2\n{$worldSeed}\n{$worldId}\n{$resourceType}\n{$cycleId}");
            $item = $itemDefinitions[(string)$definition['item_id']] ?? [];
            $rarity = self::resourceRarity($item);
            $rarityFactors = ['common' => 1.0, 'uncommon' => 0.82, 'rare' => 0.62, 'exceptional' => 0.42];
            $rarityFactor = $rarityFactors[$rarity] ?? 1.0;
            $environmentFactor = self::worldSuitabilityFactor($world, (string)$resourceType, $item);
            $effectiveChance = (int)max(1, min(100, round((int)$definition['spawn_chance'] * $rarityFactor * $environmentFactor)));
            $spawnActive = (hexdec(substr($spawnSeed, 0, 8)) % 100) < $effectiveChance;
            $range = (int)$definition['maximum_units'] - (int)$definition['minimum_units'] + 1;
            $baseUnits = $spawnActive
                ? (int)$definition['minimum_units'] + (hexdec(substr($spawnSeed, 8, 8)) % max(1, $range))
                : 0;
            $initialUnits = $spawnActive ? max(1, (int)round($baseUnits * $environmentFactor * $rarityFactor)) : 0;
            $qlRange = (int)$definition['ql_max'] - (int)$definition['ql_min'] + 1;
            $qualityLevel = (int)$definition['ql_min'] + (hexdec(substr($spawnSeed, 16, 8)) % max(1, $qlRange));
            $characteristics = [
                'overall_quality' => $qualityLevel,
                'conductivity' => 1 + (hexdec(substr($spawnSeed, 24, 8)) % 100),
                'shock_resistance' => 1 + (hexdec(substr($spawnSeed, 32, 8)) % 100),
                'unit_toughness' => 1 + (hexdec(substr($spawnSeed, 40, 8)) % 100),
            ];
            $itemLabel = (string)($item['label'] ?? $definition['label']);
            $itemDescription = (string)($item['description'] ?? $definition['description']);
            $deposits[] = [
                'id' => 'dep_' . substr(hash('sha256', $worldId . ':' . $resourceType . ':' . $cycleId), 0, 20),
                'type' => (string)$resourceType,
                'resource_type' => (string)$resourceType,
                'label' => $itemLabel . ' field sample',
                'description' => $itemDescription,
                'resource' => (string)$definition['item_id'],
                'resource_label' => $itemLabel,
                'category' => (string)($item['material_category_id'] ?? $definition['category']),
                'acquisition_method' => (string)$definition['acquisition_method'],
                'difficulty' => 1,
                'spawn_active' => $spawnActive,
                'resource_rarity' => $rarity,
                'effective_spawn_chance' => $effectiveChance,
                'world_suitability' => round($environmentFactor, 3),
                'spawn_cycle_id' => $cycleId,
                'cycle_ends_at' => $cycleEnd,
                'initial_units' => $initialUnits,
                'remaining_units' => $initialUnits,
                'extracted_units' => 0,
                // The next fields are server-side only. Never expose them in status/API view models.
                'quality_level' => $qualityLevel,
                'characteristics' => $characteristics,
                'quality_discovered' => false,
                'spawn_fingerprint' => $spawnSeed,
            ];
        }
        if ($deposits === []) throw new RuntimeException('No hand-sample resources are configured for this world type.');
        return $deposits;
    }

    /** Read descriptive resource rarity from the canonical Content Item definition. */
    private static function resourceRarity(array $item): string
    {
        $rarity = strtolower(trim((string)($item['characteristics']['rarity'] ?? 'common')));
        return in_array($rarity, ['common', 'uncommon', 'rare', 'exceptional'], true) ? $rarity : 'common';
    }

    /**
     * Broad environmental suitability: most resources remain possible on every
     * solid world, while UWP and physical world traits gently shift deposit odds
     * and quantity. This is intentionally not a hard resource-exclusion filter.
     */
    private static function worldSuitabilityFactor(array $world, string $resourceId, array $item): float
    {
        $uwp = strtoupper((string)($world['uwp'] ?? ''));
        $hex = static function (string $value, int $index, int $fallback): int {
            $char = $value[$index] ?? '';
            return ctype_xdigit($char) ? hexdec($char) : $fallback;
        };
        $size = max(0, min(10, (int)($world['size'] ?? $hex($uwp, 1, 5))));
        $atmosphere = max(0, min(15, (int)($world['atmosphere'] ?? $hex($uwp, 2, 5))));
        $hydro = max(0, min(10, (int)($world['hydrographics'] ?? $hex($uwp, 3, 5))));
        $type = (string)($world['type'] ?? 'temperate');
        $material = strtolower((string)($item['material_category_id'] ?? ''));
        $factor = 0.88 + ($size * 0.012) + ($hydro * 0.009);
        if (in_array($material, ['ferrous_metal', 'non_ferrous_metal', 'radioactive'], true)) {
            $factor += ($type === 'asteroid' ? 0.10 : 0.0) + ($atmosphere === 0 ? 0.025 : 0.0);
        }
        if (str_contains($resourceId, 'silicate') || str_contains($material, 'silicate') || str_contains($material, 'stone')) {
            $factor += 0.035;
        }
        if ($type === 'ocean') $factor += 0.025;
        if ($type === 'desert') $factor += 0.015;
        return max(0.65, min(1.25, $factor));
    }

    /** End timestamp for a fixed global cycle, including explicitly requested historical cycles in QA/tools. */
    private static function cycleEndForId(string $cycleId, array $currentCycle): string
    {
        if (preg_match('/^cycle_(\d+)$/', $cycleId, $match)) {
            $seconds = (int)$currentCycle['days'] * 86400;
            return gmdate('c', ((int)$match[1] + 1) * $seconds);
        }
        return (string)$currentCycle['ends_at'];
    }

    /** Resource-specific, cycle-specific spherical field. The selected resource changes the field seed. */
    public static function generateSurveyHeatmap(
        array $world,
        float $latitude,
        float $longitude,
        int $surveyingLevel,
        string $resourceId,
        ?string $cycleId = null,
        int $gridSizeOverride = 0,
        int $rangeOverrideMeters = 0
    ): array {
        if ((string)($world['type'] ?? '') === 'gas_giant') throw new RuntimeException('A gas giant has no accessible solid surface to survey.');
        if (!is_finite($latitude) || !is_finite($longitude) || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            throw new RuntimeException('Survey coordinates must be valid latitude and longitude values.');
        }
        $rules = self::document();
        $resourceId = trim($resourceId);
        if ($resourceId === '') throw new RuntimeException('Choose a specific resource before generating a survey field.');
        $definition = $rules['resources'][$resourceId] ?? null;
        if (!is_array($definition) || !in_array((string)($world['type'] ?? ''), self::SOLID_WORLD_TYPES, true)) {
            throw new RuntimeException('The selected resource is not available for hand sampling on this world type.');
        }
        $cycle = self::spawnCycle();
        $cycleId ??= $cycle['id'];
        $spawn = null;
        foreach (self::generateDeposits($world, $cycleId) as $candidate) if (($candidate['resource_type'] ?? '') === $resourceId) { $spawn = $candidate; break; }
        if (!is_array($spawn)) throw new RuntimeException('The selected resource has no valid spawn record for this world.');

        $level = max(0, min(5, $surveyingLevel));
        $surveyRules = $rules['survey'] ?? [];
        $ranges = $surveyRules['range_meters_by_level'] ?? [180, 260, 370, 510, 690, 920];
        $rangeMeters = $rangeOverrideMeters > 0 ? max(10, min(100000, $rangeOverrideMeters)) : (int)($ranges[$level] ?? 180);
        $gridSize = $gridSizeOverride > 0 ? $gridSizeOverride : (int)($surveyRules['grid_size'] ?? 9);
        if ($gridSizeOverride > 0) {
            if (!in_array($gridSize, [2, 4, 9, 11, 13, 15], true)) $gridSize = 9;
        } elseif ($gridSize < 7 || $gridSize > 15 || $gridSize % 2 === 0) $gridSize = 9;

        $worldSeed = (string)($world['seed'] ?? $world['id'] ?? '');
        $worldId = (string)($world['id'] ?? '');
        if ($worldSeed === '' || $worldId === '') throw new RuntimeException('The selected world has no stable survey identity.');
        $fieldSeed = hash('sha256', "CORE-RESOURCE-HEAT-FIELD-V2\n{$worldSeed}\n{$worldId}\n{$resourceId}\n{$cycleId}");
        $physical = is_array($world['physical'] ?? null) ? $world['physical'] : [];
        $radiusKm = (float)($physical['radius_km'] ?? $world['radius_km'] ?? 6371);
        if (!is_finite($radiusKm) || $radiusKm < 1) $radiusKm = 6371;
        $radiusKm = max(1.0, min(1000000.0, $radiusKm));
        $features = $definition['field_feature_scales_km'];
        $featureScales = array_slice(array_map(static fn($value): float => max(0.02, (float)$value), $features), 0, 4);
        $featureWeights = [0.16, 0.22, 0.27, 0.35];
        $lat1 = deg2rad($latitude);
        $lon1 = deg2rad($longitude);
        $cells = [];
        $middle = intdiv($gridSize, 2);
        for ($row = 0; $row < $gridSize; $row++) {
            for ($column = 0; $column < $gridSize; $column++) {
                $northKm = (($middle - $row) / max(1, $middle)) * ($rangeMeters / 1000);
                $eastKm = (($column - $middle) / max(1, $middle)) * ($rangeMeters / 1000);
                $distanceKm = hypot($northKm, $eastKm);
                $bearing = atan2($eastKm, $northKm);
                $angular = $distanceKm / $radiusKm;
                $sinLat2 = sin($lat1) * cos($angular) + cos($lat1) * sin($angular) * cos($bearing);
                $lat2 = asin(max(-1.0, min(1.0, $sinLat2)));
                $lon2 = $lon1 + atan2(sin($bearing) * sin($angular) * cos($lat1), cos($angular) - sin($lat1) * sin($lat2));
                $normalX = cos($lat2) * cos($lon2);
                $normalY = sin($lat2);
                $normalZ = cos($lat2) * sin($lon2);
                $noise = 0.0;
                foreach ($featureScales as $index => $featureScaleKm) {
                    $frequency = $radiusKm / $featureScaleKm;
                    $noise += self::surfaceValueNoise($normalX * $frequency, $normalY * $frequency, $normalZ * $frequency, $fieldSeed . ':' . $index) * $featureWeights[$index];
                }
                $noise = max(0.0, min(1.0, $noise));
                // Spread the natural noise field across cold/moderate/hot instead of
                // saturating nearly every square near 100%, as the previous contrast
                // formula did. A zero remains a true barren square.
                $normalized = max(0.0, min(1.0, ($noise - 0.35) / 0.24));
                $concentration = $spawn['spawn_active'] ? (int)round(pow($normalized, 1.12) * 100) : 0;
                $zone = $concentration >= 70 ? 'hot' : ($concentration >= 32 ? 'warm' : 'cold');
                $cellLatitude = rad2deg($lat2);
                $cellLongitude = fmod((rad2deg($lon2) + 540.0), 360.0) - 180.0;
                $cells[] = [
                    'row' => $row,
                    'column' => $column,
                    'concentration_percent' => $concentration,
                    'zone' => $zone,
                    'is_player_position' => $row === $middle && $column === $middle,
                    'latitude' => round($cellLatitude, 6),
                    'longitude' => round($cellLongitude, 6),
                ];
            }
        }
        return [
            'schema_version' => 2,
            'generator' => 'CORE-RESOURCE-HEAT-FIELD-V2',
            'resource_id' => $resourceId,
            'resource_label' => (string)$definition['label'],
            'spawn_active' => (bool)$spawn['spawn_active'],
            'spawn_cycle_id' => $cycleId,
            'cycle_ends_at' => self::cycleEndForId($cycleId, $cycle),
            'grid_size' => $gridSize,
            'range_meters' => $rangeMeters,
            'surveying_level' => $level,
            'center' => ['latitude' => round($latitude, 6), 'longitude' => round($longitude, 6)],
            'cells' => $cells,
            'generated_at' => gmdate('c'),
        ];
    }

    /** Stable 3D value noise sampled on the unit sphere; no polar or dateline seams. */
    private static function surfaceValueNoise(float $x, float $y, float $z, string $seed): float
    {
        $x0 = (int)floor($x); $y0 = (int)floor($y); $z0 = (int)floor($z);
        $fx = $x - $x0; $fy = $y - $y0; $fz = $z - $z0;
        $fx = $fx * $fx * (3 - 2 * $fx);
        $fy = $fy * $fy * (3 - 2 * $fy);
        $fz = $fz * $fz * (3 - 2 * $fz);
        $values = [];
        for ($dz = 0; $dz <= 1; $dz++) for ($dy = 0; $dy <= 1; $dy++) for ($dx = 0; $dx <= 1; $dx++) {
            $key = $seed . ':' . ($x0 + $dx) . ':' . ($y0 + $dy) . ':' . ($z0 + $dz);
            $values[$dz][$dy][$dx] = hexdec(hash('crc32b', $key)) / 4294967295;
        }
        $z0v = self::lerp(self::lerp($values[0][0][0], $values[0][0][1], $fx), self::lerp($values[0][1][0], $values[0][1][1], $fx), $fy);
        $z1v = self::lerp(self::lerp($values[1][0][0], $values[1][0][1], $fx), self::lerp($values[1][1][0], $values[1][1][1], $fx), $fy);
        return self::lerp($z0v, $z1v, $fz);
    }

    private static function lerp(float $a, float $b, float $t): float { return $a + (($b - $a) * $t); }

    /** Quantize repeated scans into a stable region; cycle is included so a new spawn can be surveyed again. */
    public static function surveyLocationKey(float $latitude, float $longitude, ?string $cycleId = null): string
    {
        $step = 0.005;
        $latIndex = (int)floor(($latitude + 90.0) / $step);
        $longitudeStep = $step / max(0.12, abs(cos(deg2rad($latitude))));
        $lonIndex = (int)floor(($longitude + 180.0) / $longitudeStep);
        $cyclePart = $cycleId === null ? '' : '_' . preg_replace('/[^a-zA-Z0-9_]/', '', $cycleId);
        return 'scan_' . $latIndex . '_' . $lonIndex . $cyclePart;
    }
}
