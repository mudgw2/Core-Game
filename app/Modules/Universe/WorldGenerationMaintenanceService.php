<?php
declare(strict_types=1);

namespace Core\Modules\Universe;

use Core\Storage\JsonStorage;
use RuntimeException;

/** Safe, revisioned repair/regeneration of a world's procedural baseline. Persistent player data is never rewritten. */
final class WorldGenerationMaintenanceService
{
    public function __construct(private JsonStorage $storage) {}

    public function listWorlds(string $universeId, string $systemId): array
    {
        $universe = $this->storage->read('universes', $universeId);
        if (!is_array($universe)) throw new RuntimeException('Universe does not exist.');
        foreach (($universe['baseline']['systems'] ?? []) as $system) {
            if (is_array($system) && (string)($system['id'] ?? '') === $systemId) {
                return array_map(static fn(array $world): array => ['id'=>(string)($world['id']??''),'name'=>(string)($world['name']??$world['id']??''),'seed'=>(string)($world['seed']??'')], (new WorldGenerator())->generateForSystem((string)($universe['seed']??''), $system));
            }
        }
        throw new RuntimeException('The selected system does not belong to the specified universe.');
    }

    public function inspect(string $universeId, string $systemId, string $worldId): array
    {
        [$universe, $world] = $this->resolve($universeId, $systemId, $worldId);
        $records = [];
        foreach (['world_geography' => 'geography', 'world_terrain' => 'terrain', 'world_climate' => 'climate'] as $collection => $key) {
            $record = $this->storage->read($collection, $worldId);
            $records[$collection] = [
                'exists' => is_array($record),
                'valid' => is_array($record) && is_array($record[$key] ?? null)
                    && (string)($record['universe_id'] ?? '') === $universeId
                    && (string)($record['system_id'] ?? '') === $systemId
                    && ($collection !== 'world_geography' || (int)($record['geography']['generator']['version'] ?? 0) >= PlanetaryGeographyGenerator::GENERATOR_VERSION)
                    && ($collection !== 'world_terrain' || ((int)($record['terrain']['generator']['version'] ?? 0) >= PlanetaryTerrainGenerator::GENERATOR_VERSION && $this->terrainSupportsSpawn($world, $record))),
                'revision' => (int)($record['generation_revision'] ?? 1),
            ];
        }
        $history = $this->storage->read('world_generation_state', $worldId);
        return [
            'world' => ['id' => $worldId, 'name' => (string)($world['name'] ?? $worldId), 'seed' => (string)($world['seed'] ?? ''), 'uwp' => (string)($world['uwp'] ?? '')],
            'generation_revision' => (int)($history['generation_revision'] ?? 1),
            'records' => $records,
            'history_count' => count(array_filter($this->storage->all('world_generation_history'), static fn(array $event): bool => (string)($event['world_id'] ?? '') === $worldId)),
            'repair_scope' => 'selected_world_only',
            'spawn_suitable' => $this->terrainSupportsSpawn($world, $this->storage->read('world_terrain', $worldId) ?? []),
            'persistent_player_data_touched' => false,
        ];
    }

    public function run(string $mode, string $universeId, string $systemId, string $worldId, int $expectedRevision, string $actor = 'workbench'): array
    {
        if (!in_array($mode, ['repair_missing', 'regenerate'], true)) throw new RuntimeException('Choose Repair Missing Generation or Regenerate World.');
        $inspection = $this->inspect($universeId, $systemId, $worldId);
        if ($expectedRevision !== (int)$inspection['generation_revision']) throw new RuntimeException('World generation revision changed. Refresh the inspection and try again.');
        [, $world] = $this->resolve($universeId, $systemId, $worldId);
        $old = [];
        foreach (['world_geography', 'world_terrain', 'world_climate'] as $collection) {
            $old[$collection] = $this->storage->read($collection, $worldId);
            if (is_array($old[$collection])
                && ((isset($old[$collection]['universe_id']) && (string)$old[$collection]['universe_id'] !== $universeId)
                    || (isset($old[$collection]['system_id']) && (string)$old[$collection]['system_id'] !== $systemId))) {
                throw new RuntimeException('A generated asset with this world ID belongs to a different universe or system. No data was changed.');
            }
        }
        if ($mode === 'repair_missing' && $inspection['records']['world_geography']['valid']
            && $inspection['records']['world_terrain']['valid'] && $inspection['records']['world_climate']['valid']) {
            return ['revision'=>$expectedRevision,'mode'=>$mode,'changed'=>false,'target_world_id'=>$worldId,'repair_scope'=>'selected_world_only','repaired_assets'=>[],'unchanged_assets'=>['world_geography','world_terrain','world_climate'],'message'=>'The selected world already has all required generated assets and a usable surface spawn. No snapshot or revision change was necessary.','persistent_player_data_modified'=>false];
        }
        $revision = $expectedRevision + 1;

        $geography = $old['world_geography'];
        if ($mode === 'regenerate' || !is_array($geography['geography'] ?? null) || !($inspection['records']['world_geography']['valid'] ?? false)) {
            $definition = (new PlanetaryGeographyGenerator())->generate($world);
            if (is_array($geography['geography']['modifications'] ?? null)) $definition['modifications'] = $geography['geography']['modifications'];
            $geography = ['id'=>$worldId,'universe_id'=>$universeId,'system_id'=>$systemId,'world_id'=>$worldId,'created_at'=>$old['world_geography']['created_at'] ?? gmdate('c'),'geography'=>$definition,'generation_revision'=>$revision];
        }
        $terrain = $old['world_terrain'];
        if ($mode === 'regenerate' || !is_array($terrain['terrain'] ?? null) || !($inspection['records']['world_terrain']['valid'] ?? false) || !$this->terrainSupportsSpawn($world, $terrain)) {
            $previousMods = is_array($terrain['terrain']['modifications'] ?? null) ? $terrain['terrain']['modifications'] : [];
            $definition = (new PlanetaryTerrainGenerator())->generate($world, $geography['geography']);
            // Authored terrain features are persistent world edits, not generated baseline.
            $definition['modifications'] = $previousMods;
            $terrain = ['id'=>$worldId,'universe_id'=>$universeId,'system_id'=>$systemId,'world_id'=>$worldId,'created_at'=>$old['world_terrain']['created_at'] ?? gmdate('c'),'terrain'=>$definition,'generation_revision'=>$revision];
        }
        $climate = $old['world_climate'];
        if ($mode === 'regenerate' || !is_array($climate['climate'] ?? null)) {
            $definition = (new PlanetaryClimateGenerator())->generate($world, $geography['geography']);
            if (is_array($climate['climate']['modifications'] ?? null)) $definition['modifications'] = $climate['climate']['modifications'];
            $climate = ['id'=>$worldId,'universe_id'=>$universeId,'system_id'=>$systemId,'world_id'=>$worldId,'created_at'=>$old['world_climate']['created_at'] ?? gmdate('c'),'climate'=>$definition,'generation_revision'=>$revision];
        }

        // Durable snapshot first. Existing generated records are retained verbatim for audit/recovery.
        $snapshotId = $worldId . '_r' . $expectedRevision . '_' . gmdate('YmdHis') . '_' . bin2hex(random_bytes(3));
        $this->storage->write('world_generation_snapshots', $snapshotId, [
            'id'=>$snapshotId,'world_id'=>$worldId,'universe_id'=>$universeId,'system_id'=>$systemId,
            'source_revision'=>$expectedRevision,'created_at'=>gmdate('c'),'mode'=>$mode,
            'generated_records'=>$old,'persistent_player_data_modified'=>false,
        ]);
        $historyId = $worldId . '_r' . $revision . '_' . bin2hex(random_bytes(4));
        $history = ['id'=>$historyId,'world_id'=>$worldId,'universe_id'=>$universeId,'system_id'=>$systemId,'revision'=>$revision,'previous_revision'=>$expectedRevision,'mode'=>$mode,'seed'=>(string)($world['seed']??''),'generator_versions'=>['geography'=>PlanetaryGeographyGenerator::GENERATOR_VERSION,'terrain'=>PlanetaryTerrainGenerator::GENERATOR_VERSION,'climate'=>1],'snapshot_id'=>$snapshotId,'actor'=>$actor,'created_at'=>gmdate('c'),'result'=>'generated_baseline_committed','reconciliation'=>['status'=>'not_required_no_registered_player_world_objects','restored'=>0,'relocated'=>0,'conflicts'=>0],'persistent_player_data_modified'=>false];
        // Commit generated assets only after the immutable snapshot is durable.
        foreach (['world_geography'=>$geography,'world_terrain'=>$terrain,'world_climate'=>$climate] as $collection=>$record) $this->storage->write($collection,$worldId,$record);
        $this->storage->write('world_generation_history', $historyId, $history);
        $this->storage->write('world_generation_state',$worldId,['id'=>$worldId,'universe_id'=>$universeId,'system_id'=>$systemId,'generation_revision'=>$revision,'last_history_id'=>$historyId,'updated_at'=>gmdate('c')]);
        $repairedAssets = [];
        foreach (['world_geography'=>$geography,'world_terrain'=>$terrain,'world_climate'=>$climate] as $collection=>$record) {
            if ($mode === 'regenerate' || !is_array($old[$collection]) || !($inspection['records'][$collection]['valid'] ?? false)) $repairedAssets[] = $collection;
        }
        return ['revision'=>$revision,'snapshot_id'=>$snapshotId,'history_id'=>$historyId,'mode'=>$mode,'changed'=>true,'target_world_id'=>$worldId,'repair_scope'=>'selected_world_only','repaired_assets'=>$repairedAssets,'unchanged_assets'=>array_values(array_diff(['world_geography','world_terrain','world_climate'],$repairedAssets)),'records'=>['geography'=>true,'terrain'=>true,'climate'=>true],'spawn_suitable'=>$this->terrainSupportsSpawn($world,$terrain),'persistent_player_data_modified'=>false,'note'=>'This initial release preserves authored terrain modifications and does not rewrite character or player records. World-object reconciliation will activate when persistent placed-object collections are introduced.'];
    }

    private function terrainSupportsSpawn(array $world, array $record): bool
    {
        $hydrographics = filter_var($world['hydrographics'] ?? null, FILTER_VALIDATE_INT);
        if ($hydrographics === false || $hydrographics < 9) return is_array($record['terrain'] ?? null);
        $parameters = $record['terrain']['generator']['parameters'] ?? null;
        $spawnLand = is_array($parameters) ? ($parameters['spawn_land'] ?? null) : null;
        return is_array($spawnLand)
            && (string)($spawnLand['model'] ?? '') === 'generated_starter_island'
            && is_numeric($spawnLand['latitude'] ?? null)
            && is_numeric($spawnLand['longitude'] ?? null)
            && is_numeric($spawnLand['radius_km'] ?? null)
            && (float)$spawnLand['radius_km'] > 0;
    }

    private function resolve(string $universeId, string $systemId, string $worldId): array
    {
        if ($universeId===''||$systemId===''||$worldId==='') throw new RuntimeException('Universe, system, and world IDs are required.');
        $universe=$this->storage->read('universes',$universeId);
        if (!is_array($universe)) throw new RuntimeException('Universe does not exist.');
        foreach (($universe['baseline']['systems']??[]) as $system) {
            if (!is_array($system)||(string)($system['id']??'')!==$systemId) continue;
            foreach ((new WorldGenerator())->generateForSystem((string)($universe['seed']??''),$system) as $world) if ((string)($world['id']??'')===$worldId) return [$universe,$world];
        }
        throw new RuntimeException('The selected world does not belong to the specified system and universe.');
    }
}
