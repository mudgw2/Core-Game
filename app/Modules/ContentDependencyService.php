<?php
declare(strict_types=1);

namespace Core\Modules;

use RuntimeException;

/**
 * Finds persisted definitions that refer to a content item before an administrator
 * removes it. References are intentionally discovered by schema-aware fields,
 * never by searching arbitrary prose for matching strings.
 */
final class ContentDependencyService
{
    public function __construct(
        private string $contentDir,
        private string $universeRecipeDir,
        private string $miningFile,
        private string $characterDir = ''
    ) {
        $this->contentDir = rtrim($this->contentDir, '/');
        $this->universeRecipeDir = rtrim($this->universeRecipeDir, '/');
    }

    public function forItem(string $itemId): array
    {
        if (!preg_match('/^[a-z][a-z0-9_]{1,63}$/', $itemId)) {
            throw new RuntimeException('A valid item ID is required for dependency analysis.');
        }

        $dependencies = [];
        $scanErrors = [];
        $add = static function (string $type, string $id, array $entry, string $field, string $file) use (&$dependencies): void {
            $dependencies[] = [
                'type' => $type,
                'id' => $id,
                'label' => (string)($entry['label'] ?? $entry['name'] ?? $id),
                'field' => $field,
                'file' => $file,
                'enabled' => ($entry['enabled'] ?? true) !== false,
                'deleted' => !empty($entry['deleted_at']),
            ];
        };

        $read = static function (string $path, string $label) use (&$scanErrors): ?array {
            if (!is_file($path)) { $scanErrors[] = $label . ': source file is missing.'; return null; }
            try {
                $doc = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($doc)) throw new RuntimeException('Document root is not an object.');
                return $doc;
            } catch (\Throwable $e) {
                $scanErrors[] = $label . ': ' . $e->getMessage();
                return null;
            }
        };

        $schemas = [
            'recipes' => ['inputs' => 'item input', 'output.resource' => 'item output'],
            'discoveries' => ['reward.resource' => 'discovery reward'],
            'ship-modules' => ['inputs' => 'ship module input'],
        ];
        foreach ($schemas as $file => $fields) {
            $doc = $read($this->contentDir . '/' . $file . '.json', 'config/content/' . $file . '.json');
            if (is_array($doc) && !is_array($doc['entries'] ?? null)) { $scanErrors[]='config/content/'.$file.'.json: entries must be an object.'; continue; }
            foreach (($doc['entries'] ?? []) as $id => $entry) {
                if (!is_array($entry)) continue;
                foreach ($fields as $field => $kind) {
                    if ($field === 'inputs' && is_array($entry['inputs'] ?? null)) {
                        foreach ($entry['inputs'] as $refId => $quantityOrRow) {
                            $referencedId = is_array($quantityOrRow) ? ($quantityOrRow['item_id'] ?? $quantityOrRow['resource'] ?? null) : (string)$refId;
                            if ($referencedId === $itemId) $add($kind, (string)$id, $entry, $field . '.' . $itemId, 'config/content/' . $file . '.json');
                        }
                    } elseif ($field === 'output.resource' && ($entry['output']['resource'] ?? $entry['output']['item_id'] ?? null) === $itemId) {
                        $add($kind, (string)$id, $entry, $field, 'config/content/' . $file . '.json');
                    } elseif ($field === 'reward.resource' && ($entry['reward']['resource'] ?? null) === $itemId) {
                        $add($kind, (string)$id, $entry, $field, 'config/content/' . $file . '.json');
                    }
                }
            }
        }

        $mining = $read($this->miningFile, 'config/content/mining.json');
        if (is_array($mining) && !is_array($mining['resources'] ?? null)) $scanErrors[]='config/content/mining.json: resources must be an object.';
        foreach (($mining['resources'] ?? []) as $id => $entry) {
            if (is_array($entry) && ($entry['item_id'] ?? null) === $itemId) $add('planetary resource', (string)$id, $entry, 'item_id', 'config/content/mining.json');
        }

        if (is_dir($this->universeRecipeDir)) {
            foreach (glob($this->universeRecipeDir . '/*.json') ?: [] as $path) {
                if (str_ends_with($path, '.lock')) continue;
                $doc = $read($path, 'universe recipe ' . basename($path));
                if (is_array($doc) && !is_array($doc['entries'] ?? null)) { $scanErrors[]='universe recipe '.basename($path).': entries must be an object.'; continue; }
                foreach (($doc['entries'] ?? []) as $id => $entry) {
                    if (!is_array($entry)) continue;
                    $label = (string)($entry['label'] ?? $id);
                    $record = $entry;
                    foreach (($entry['inputs'] ?? []) as $key => $row) {
                        $ref = is_array($row) ? ($row['item_id'] ?? $row['resource'] ?? null) : (string)$key;
                        if ($ref === $itemId) $add('Universe crafting recipe input', (string)$id, $record, 'inputs.' . $itemId, 'universe-recipes/' . basename($path));
                    }
                    $outputs = $entry['outputs'] ?? [];
                    if (is_array($outputs)) foreach ($outputs as $index => $row) {
                        if (is_array($row) && ($row['item_id'] ?? $row['resource'] ?? null) === $itemId) $add('Universe crafting recipe output', (string)$id, $record, 'outputs.' . $index, 'universe-recipes/' . basename($path));
                    }
                    if (($entry['output']['resource'] ?? null) === $itemId) $add('Universe crafting recipe output', (string)$id, $record, 'output.resource', 'universe-recipes/' . basename($path));
                    foreach (($entry['required_tools'] ?? []) as $index => $tool) {
                        if (is_array($tool) && ($tool['item_id'] ?? null) === $itemId) $add('Universe crafting tool requirement', (string)$id, $record, 'required_tools.' . $index, 'universe-recipes/' . basename($path));
                    }
                }
            }
        }

        if ($this->characterDir !== '' && is_dir($this->characterDir)) {
            foreach (glob($this->characterDir . '/*.json') ?: [] as $path) {
                $doc=$read($path,'character '.basename($path)); if(!is_array($doc))continue;
                $inventory=$doc['inventory']??[]; if(!is_array($inventory))continue;
                $fields=[]; $occurrences=0;
                if(isset($inventory['resources'][$itemId])){$fields[]='inventory.resources.'.$itemId;$occurrences++;}
                foreach(($inventory['resource_lots']??[]) as $lot) if(is_array($lot)&&(($lot['item_id']??$lot['resource_type']??null)===$itemId)){$fields[]='inventory.resource_lots';$occurrences++;}
                foreach(($inventory['tools']??[]) as $tool) if(is_array($tool)&&($tool['item_id']??null)===$itemId){$fields[]='inventory.tools';$occurrences++;}
                foreach(($inventory['items']??[]) as $item) if((is_array($item)&&(($item['item_id']??null)===$itemId))||$item===$itemId){$fields[]='inventory.items';$occurrences++;}
                foreach(($inventory['equipped_tools']??[]) as $slot=>$tool) if((is_array($tool)&&($tool['item_id']??null)===$itemId)||$tool===$itemId){$fields[]='inventory.equipped_tools.'.$slot;$occurrences++;}
                if($fields!==[]){$characterId=(string)($doc['id']??pathinfo($path,PATHINFO_FILENAME));$add('character inventory/ownership',$characterId,['label'=>(string)($doc['name']??$characterId),'enabled'=>true],implode(', ',array_unique($fields)),'characters/'.basename($path));$dependencies[count($dependencies)-1]['occurrences']=$occurrences;}
                foreach(($inventory['crafting_jobs']??[]) as $job) if(is_array($job)&&empty($job['collected_at'])&&($job['status']??'')!=='failed') foreach(($job['outputs']??[]) as $output) if(is_array($output)&&($output['item_id']??null)===$itemId) $add('pending crafting output',(string)($job['id']??'crafting-job'),['label'=>(string)($job['recipe_label']??$job['id']??'Crafting job'),'enabled'=>true],'inventory.crafting_jobs.outputs','characters/'.basename($path));
            }
        }

        usort($dependencies, static fn(array $a, array $b): int => [$a['type'], $a['id'], $a['field']] <=> [$b['type'], $b['id'], $b['field']]);
        return [
            'item_id' => $itemId,
            'count' => count($dependencies),
            'can_delete' => $dependencies === [] && $scanErrors === [],
            'dependencies' => $dependencies,
            'scan_errors' => $scanErrors,
        ];
    }
}
