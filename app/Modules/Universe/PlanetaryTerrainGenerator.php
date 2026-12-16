<?php
declare(strict_types=1);

namespace Core\Modules\Universe;

/**
 * Creates the persistent, editable procedural terrain definition for one world.
 * The JSON stores generator inputs and authored features, not a baked heightmap.
 */
final class PlanetaryTerrainGenerator
{
    public const GENERATOR_VERSION = 2;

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
        // A 100%-hydrographic world with an atmosphere has no natural dry
        // surface. CORE's character test still needs a deterministic landing
        // area; airless worlds never receive a water body or starter island.
        $spawnLand = null;
        if ($surfaceHydrographics >= 1.0) {
            $radiusKm = max(500.0, min(1200.0, $radius * 0.12));
            $latitude = (hexdec(substr(hash('sha256', $seed . ':spawn-lat'), 0, 4)) / 65535.0) * 50.0 - 25.0;
            $longitude = (hexdec(substr(hash('sha256', $seed . ':spawn-lon'), 0, 4)) / 65535.0) * 360.0 - 180.0;
            $spawnLand = ['model'=>'generated_starter_island','latitude'=>round($latitude,4),'longitude'=>round($longitude,4),'radius_km'=>round($radiusKm,2)];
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
