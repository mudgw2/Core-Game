<?php
declare(strict_types=1);

namespace Core\Modules\Universe;

/**
 * Creates the persistent, editable procedural terrain definition for one world.
 * The JSON stores generator inputs and authored features, not a baked heightmap.
 */
final class PlanetaryTerrainGenerator
{
    public const GENERATOR_VERSION = 3;

    public function generate(array $world, array $geography): array
    {
        $worldId = trim((string)($world['id'] ?? ''));
        $worldSeed = trim((string)($world['seed'] ?? ''));
        if ($worldId === '' || $worldSeed === '') {
            throw new \InvalidArgumentException('World ID and world seed are required for terrain generation.');
        }
        $radius = PlanetaryGeographyGenerator::physicalRadiusKm($world, $geography);
        if (!is_finite($radius) || $radius <= 0) {
            throw new \InvalidArgumentException('A valid planetary radius is required for terrain generation.');
        }
        $environment = WorldEnvironmentProfile::fromWorld($world);
        $surfaceHydrographics = (float)$environment['surface_hydrographics_fraction'];
        $seed = hash('sha256', "CORE-PLANETARY-TERRAIN-V1\n" . $worldSeed . "\n" . $worldId);
        // Worlds with 90% or more surface water need an authored, persistent
        // landing island. Derive its centre from the primary settlement when
        // one exists so the legacy map, spawn and 3D surface agree exactly.
        // Fully oceanic worlds receive a larger island; hydrographics-9 worlds
        // receive a 420 km island instead of a tiny, accidental coastline.
        $spawnLand = null;
        if ($surfaceHydrographics >= 0.9) {
            $latitude = null;
            $longitude = null;
            $primarySite = $geography['locations']['population_centers'][0] ?? null;
            $primaryHexId = is_array($primarySite) ? (string)($primarySite['hex_id'] ?? '') : '';
            foreach (($geography['map']['hexes'] ?? []) as $hex) {
                if (is_array($hex) && (string)($hex['id'] ?? '') === $primaryHexId) {
                    $columns = max(1, (int)($geography['map']['columns'] ?? 20));
                    $rows = max(1, (int)($geography['map']['rows'] ?? 16));
                    $latitude = 90.0 - (((float)($hex['r'] ?? 0) + 0.5) / $rows) * 180.0;
                    $longitude = (((float)($hex['q'] ?? 0) + 0.5) / $columns) * 360.0 - 180.0;
                    break;
                }
            }
            if ($latitude === null || $longitude === null) {
                $latitude = (hexdec(substr(hash('sha256', $seed . ':spawn-lat'), 0, 4)) / 65535.0) * 50.0 - 25.0;
                $longitude = (hexdec(substr(hash('sha256', $seed . ':spawn-lon'), 0, 4)) / 65535.0) * 360.0 - 180.0;
            }
            $radiusKm = $surfaceHydrographics >= 1.0
                ? max(500.0, min(1200.0, $radius * 0.12))
                : max(320.0, min(520.0, $radius * 0.065625));
            $spawnLand = [
                'model' => 'generated_starter_island',
                'latitude' => round($latitude, 4),
                'longitude' => round($longitude, 4),
                'radius_km' => round($radiusKm, 2),
            ];
        }

        // Large-scale authored-looking landforms are deterministic generator
        // outputs, separate from player/developer-authored modifications.
        // They give the playable island a recognizable ridge, volcanic highland
        // and impact basin instead of a featureless low-relief patch.
        $generatedFeatures = [];
        if (is_array($spawnLand)) {
            $lat = (float)$spawnLand['latitude'];
            $lon = (float)$spawnLand['longitude'];
            $wrapLongitude = static fn(float $value): float => fmod(fmod($value + 180.0, 360.0) + 360.0, 360.0) - 180.0;
            $generatedFeatures = [
                ['id'=>'generated_ridge_01','type'=>'mountain','latitude'=>round(min(88.0,$lat + 0.48),4),'longitude'=>round($wrapLongitude($lon - 0.72),4),'radius_km'=>185.0,'height_km'=>2.25],
                ['id'=>'generated_ridge_02','type'=>'mountain','latitude'=>round(max(-88.0,$lat - 0.42),4),'longitude'=>round($wrapLongitude($lon + 0.68),4),'radius_km'=>145.0,'height_km'=>1.85],
                ['id'=>'generated_volcano_01','type'=>'volcano','latitude'=>round(min(88.0,$lat + 0.10),4),'longitude'=>round($wrapLongitude($lon + 0.95),4),'radius_km'=>68.0,'height_km'=>1.35,'depth_km'=>0.28],
                ['id'=>'generated_impact_basin_01','type'=>'meteor_crater','latitude'=>round(max(-88.0,$lat - 0.62),4),'longitude'=>round($wrapLongitude($lon - 0.30),4),'radius_km'=>46.0,'height_km'=>0.32,'depth_km'=>0.48],
            ];
        }

        return [
            'schema_version' => 1,
            'world' => [
                'id' => $worldId,
                'seed' => $worldSeed,
                'terrain_seed' => $seed,
                'radius_km' => $radius,
            ],
            'generator' => [
                'name' => 'CORE Spherical Fractal Terrain',
                'version' => self::GENERATOR_VERSION,
                'model' => 'spherical_domain_warped_fractal_noise',
                'parameters' => [
                    'hydrographics_fraction' => $surfaceHydrographics,
                    'surface_water_allowed' => (bool)$environment['surface_water_allowed'],
                    'atmosphere_code' => (int)$environment['atmosphere_code'],
                    'elevation_scale_km' => max(0.8, min(48.0, $radius * 0.0075)),
                    'relief_exaggeration' => 2.5,
                    'ocean_depth_scale_km' => max(0.25, min(18.0, $radius * 0.0028)),
                    'continental_frequency' => 1.6,
                    'regional_frequency' => 3.0,
                    'mountain_frequency' => (int)$environment['atmosphere_code'] >= 10 ? 5.0 : 11.0,
                    'detail_frequency' => 24.0,
                    'domain_warp_strength' => 0.22,
                    'mountain_threshold' => (int)$environment['atmosphere_code'] >= 10 ? 0.66 : 0.82,
                    'hill_threshold' => (int)$environment['atmosphere_code'] >= 10 ? 0.52 : 0.58,
                    'spawn_land' => $spawnLand,
                ],
            ],
            // Authored changes are deliberately separate from generated geography.
            // Supported feature records are documented by feature_schema below.
            'generated_features' => $generatedFeatures,
            'modifications' => [],
            'feature_schema' => [
                'supported_types' => ['mountain', 'volcano', 'meteor_crater', 'elevation_stamp'],
                'coordinates' => 'latitude_longitude_degrees',
                'distance_unit' => 'kilometers',
                'height_unit' => 'kilometers',
                'fields' => [
                    'id' => 'stable developer-assigned identifier',
                    'type' => 'one of supported_types',
                    'latitude' => 'center latitude from -90 to 90',
                    'longitude' => 'center longitude from -180 to 180',
                    'radius_km' => 'feature influence radius',
                    'height_km' => 'positive relief or crater rim height',
                    'depth_km' => 'optional crater depression depth',
                ],
            ],
        ];
    }
}
