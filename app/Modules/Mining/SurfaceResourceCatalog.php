<?php
declare(strict_types=1);
namespace Core\Modules\Mining;

/** Deterministic, world-seed-bound surface resource patches. */
final class SurfaceResourceCatalog
{
    public static function generate(array $world): array
    {
        if ((string)($world['type'] ?? '') === 'gas_giant') return [];
        $seed = (string)($world['seed'] ?? $world['id'] ?? '');
        $worldId = (string)($world['id'] ?? '');
        if ($seed === '' || $worldId === '') return [];
        $type = (string)($world['type'] ?? '');
        $hydro = max(0, min(10, (int)($world['hydrographics'] ?? 0)));
        $atmo = max(0, min(15, (int)($world['atmosphere'] ?? 0)));
        // Determine vegetation suitability from the actual surface conditions, not
        // the broad UWP presentation type. Exotic worlds can have dense
        // atmospheres and abundant liquid coverage; World 01-5 in the 1337
        // regression system is one such viable woodland world.
        $woodSuitable = $type !== 'asteroid' && $hydro >= 2 && $atmo >= 2;
        $nodes = [];
        $stoneItems = ['granite','limestone','marble','sandstone','slate'];
        $stoneCount = 5;
        $woodCount = $woodSuitable ? 3 + (($hydro + $atmo) % 2) : 0;
        for ($i = 0; $i < $stoneCount + $woodCount; $i++) {
            $wood = $i >= $stoneCount;
            $index = $wood ? $i - $stoneCount : $i;
            $kind = $wood ? 'woodland_patch' : 'stone_outcrop';
            $itemId = $wood ? 'raw_wood' : $stoneItems[$index % count($stoneItems)];
            $hash = hash('sha256', "CORE-SURFACE-NODE-V1\n{$seed}\n{$worldId}\n{$kind}\n{$index}");
            $initial = $wood ? 260 + (hexdec(substr($hash, 0, 6)) % 241) : 180 + (hexdec(substr($hash, 0, 6)) % 221);
            $nodes[] = [
                'id' => 'surface_' . substr($hash, 0, 20), 'type' => $kind,
                'resource_item_id' => $itemId, 'resource_label' => $wood ? 'Wood' : ucfirst(str_replace('_', ' ', $itemId)),
                'label' => $wood ? 'Woodland Patch' : 'Stone Outcrop',
                'initial_units' => $initial, 'remaining_units' => $initial, 'extracted_units' => 0,
                'radius_m' => $wood ? 24 + (hexdec(substr($hash, 6, 4)) % 28) : 8 + (hexdec(substr($hash, 6, 4)) % 18),
                'local_east_km' => round(((hexdec(substr($hash, 10, 4)) / 65535) - .5) * 0.16, 4),
                'local_north_km' => round(((hexdec(substr($hash, 14, 4)) / 65535) - .5) * 0.16, 4),
                'harvest_multiplier' => $wood ? 5 : 4,
                'regeneration' => 'none', 'generator_version' => 1,
            ];
        }
        return $nodes;
    }
}
