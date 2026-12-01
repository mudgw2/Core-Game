<?php
declare(strict_types=1);

namespace Core\Modules\Characters;

use Core\Modules\ContentCatalog;
use Core\Modules\UniverseRecipeManagementService;
use Core\Modules\Skills\SkillsCatalog;
use Core\Storage\JsonStorage;
use RuntimeException;

/** Server-authoritative, persistent crafting jobs for the in-game Crafting window. */
final class CharacterCraftingWindowService
{
    public function __construct(
        private readonly JsonStorage $storage,
        private readonly string $recipeDirectory,
        private readonly string $globalRecipeFile
    ) {}

    public function catalog(string $universeId, string $characterId, bool $showAllSkills = false): array
    {
        $character = $this->loadCharacterForUniverse($universeId, $characterId);
        $items = ContentCatalog::entries('items');
        $categories = ContentCatalog::materialCategoriesDocument()['entries'] ?? [];
        $skillDocument = SkillsCatalog::document();
        $skillDefinitions = $skillDocument['entries'] ?? [];
        $savedSkills = is_array($character['skills']['entries'] ?? null) ? $character['skills']['entries'] : [];
        $skillLevels = [];
        foreach ($skillDefinitions as $id => $definition) {
            $skillLevels[$id] = max(0, (int)($savedSkills[$id]['level'] ?? 0));
        }
        $inventory = is_array($character['inventory'] ?? null) ? $character['inventory'] : [];
        $counts = $this->availableItemCounts($inventory);
        $manager = new UniverseRecipeManagementService($this->recipeDirectory, $this->globalRecipeFile);
        $document = $manager->load($universeId);
        $recipes = [];
        foreach (($document['entries'] ?? []) as $id => $recipe) {
            if (!is_array($recipe) || ($recipe['enabled'] ?? true) === false || !empty($recipe['deleted_at'])) continue;
            $requirements = is_array($recipe['required_skills'] ?? null) ? $recipe['required_skills'] : [];
            $missingSkills = [];
            foreach ($requirements as $requirement) {
                $skillId = (string)($requirement['skill_id'] ?? '');
                $minimum = max(0, (int)($requirement['minimum_level'] ?? 0));
                if ($skillId === '' || !isset($skillDefinitions[$skillId]) || ($skillDefinitions[$skillId]['enabled'] ?? true) === false || ($skillLevels[$skillId] ?? 0) < $minimum) {
                    $missingSkills[] = [
                        'skill_id' => $skillId,
                        'label' => (string)($skillDefinitions[$skillId]['label'] ?? str_replace('_', ' ', $skillId)),
                        'minimum_level' => $minimum,
                        'current_level' => (int)($skillLevels[$skillId] ?? 0),
                        'disabled' => isset($skillDefinitions[$skillId]) && ($skillDefinitions[$skillId]['enabled'] ?? true) === false,
                    ];
                }
            }
            $qualified = $missingSkills === [];
            if (!$showAllSkills && !$qualified) continue;
            $inputRows = $this->normalizeInputs($recipe['inputs'] ?? []);
            $inputs = [];
            foreach ($inputRows as $index => $row) {
                $options = [];
                foreach ($items as $itemId => $item) {
                    if (!is_array($item) || ($item['enabled'] ?? true) === false) continue;
                    $matches = isset($row['item_id'])
                        ? $itemId === $row['item_id']
                        : (($item['material_category_id'] ?? '') === ($row['material_category_id'] ?? ''));
                    if (!$matches) continue;
                    $options[] = [
                        'item_id' => (string)$itemId,
                        'label' => (string)($item['label'] ?? $itemId),
                        'category' => (string)($item['category'] ?? ''),
                        'icon' => (string)($item['icon'] ?? ''),
                        'available' => (int)($counts[$itemId] ?? 0),
                    ];
                }
                $inputs[] = [
                    'index' => $index,
                    'item_id' => $row['item_id'] ?? null,
                    'material_category_id' => $row['material_category_id'] ?? null,
                    'label' => isset($row['item_id']) ? (string)($items[$row['item_id']]['label'] ?? $row['item_id']) : (string)($categories[$row['material_category_id']]['label'] ?? 'Material'),
                    'quantity' => (int)$row['quantity'],
                    'options' => $options,
                ];
            }
            $outputs = $this->normalizeOutputs($recipe);
            $publicOutputs = [];
            foreach ($outputs as $output) {
                $itemId = $output['item_id'];
                if (!isset($items[$itemId])) continue;
                $publicOutputs[] = ['item_id' => $itemId, 'label' => (string)($items[$itemId]['label'] ?? $itemId), 'quantity' => $output['quantity'], 'icon' => (string)($items[$itemId]['icon'] ?? ''), 'category' => (string)($items[$itemId]['category'] ?? '')];
            }
            if ($publicOutputs === []) continue;
            $toolRequirements = [];
            foreach (($recipe['required_tools'] ?? []) as $tool) {
                $toolId = (string)($tool['item_id'] ?? '');
                $toolRequirements[] = ['item_id' => $toolId, 'label' => (string)($items[$toolId]['label'] ?? $toolId), 'quantity' => max(1, (int)($tool['quantity'] ?? 1)), 'available' => $this->countToolInstances($inventory, $toolId), 'icon' => (string)($items[$toolId]['icon'] ?? '')];
            }
            $recipes[] = [
                'id' => (string)$id,
                'label' => (string)($recipe['label'] ?? $id),
                'description' => (string)($recipe['description'] ?? ''),
                'qualified' => $qualified,
                'missing_skills' => $missingSkills,
                'required_skills' => $requirements,
                'required_tools' => $toolRequirements,
                'inputs' => $inputs,
                'outputs' => $publicOutputs,
                'duration_seconds' => $this->durationSeconds($recipe['crafting_time'] ?? []),
            ];
        }
        usort($recipes, static fn(array $a, array $b): int => strcasecmp($a['label'], $b['label']));
        return ['recipes' => $recipes, 'character_revision' => (int)($character['revision'] ?? 0), 'character' => $character, 'recipe_revision' => (int)($document['revision'] ?? 0)];
    }

    public function start(string $universeId, string $characterId, string $recipeId, array $selections, int $expectedRevision): array
    {
        $universeId = trim($universeId); $characterId = trim($characterId); $recipeId = trim($recipeId);
        if ($universeId === '' || $characterId === '' || $recipeId === '') throw new RuntimeException('Universe, character, and recipe are required.');
        if ($expectedRevision < 0) throw new RuntimeException('Expected character revision must be zero or greater.');
        $universe = $this->storage->read('universes', $universeId);
        if (!is_array($universe) || ($universe['id'] ?? '') !== $universeId) throw new RuntimeException('The selected universe does not exist.');
        \Core\Modules\Universe\UniverseLifecycleGuard::assertCanPerformGameplayAction($universe);
        $manager = new UniverseRecipeManagementService($this->recipeDirectory, $this->globalRecipeFile);
        $document = $manager->load($universeId);
        $recipe = $document['entries'][$recipeId] ?? null;
        if (!is_array($recipe) || ($recipe['enabled'] ?? true) === false || !empty($recipe['deleted_at'])) throw new RuntimeException('This crafting recipe is unavailable.');
        $items = ContentCatalog::entries('items');
        $inputRows = $this->normalizeInputs($recipe['inputs'] ?? []);
        $outputs = $this->normalizeOutputs($recipe);
        if ($inputRows === [] || $outputs === []) throw new RuntimeException('The selected recipe has incomplete input or output definitions.');
        if ($selections === []) throw new RuntimeException('Place inventory items into every required input box.');
        $selectionByIndex = [];
        foreach ($selections as $selection) {
            if (!is_array($selection) || !is_int($selection['input_index'] ?? null) || !is_string($selection['item_id'] ?? null) || !is_string($selection['source_id'] ?? null) || !is_int($selection['quantity'] ?? null) || $selection['quantity'] < 1) throw new RuntimeException('A crafting input selection is invalid.');
            $index = $selection['input_index'];
            if (!isset($inputRows[$index])) throw new RuntimeException('A crafting input selection refers to an unknown input box.');
            $selectionByIndex[$index] ??= [];
            $selectionByIndex[$index][] = $selection;
        }
        if (count($selectionByIndex) !== count($inputRows)) throw new RuntimeException('Every required input box must be filled.');
        $jobResult = [];
        $character = $this->storage->transact('characters', $characterId, function (array $record) use ($universeId, $expectedRevision, $recipeId, $recipe, $inputRows, $outputs, $selectionByIndex, $items, &$jobResult): array {
            if (CharacterUniverseContext::activeUniverseId($record) !== $universeId) throw new RuntimeException('Character does not belong to the selected universe.');
            CharacterLifecycleGuard::assertCanPerformGameplayAction($record);
            $revision = (int)($record['revision'] ?? 0);
            if ($revision !== $expectedRevision) throw new RuntimeException('Character revision conflict: expected ' . $expectedRevision . ', current revision is ' . $revision . '.');
            $inventory = is_array($record['inventory'] ?? null) ? $record['inventory'] : [];
            $jobs = is_array($inventory['crafting_jobs'] ?? null) ? array_values($inventory['crafting_jobs']) : [];
            foreach ($jobs as $existing) if (is_array($existing) && empty($existing['collected_at']) && in_array(($existing['status'] ?? ''), ['running', 'completed'], true)) throw new RuntimeException('Collect the completed output or wait for the current crafting job before starting another.');
            $this->assertSkillRequirements($record, $recipe);
            $this->assertToolRequirements($inventory, $recipe['required_tools'] ?? []);
            $normalizedSelections = [];
            foreach ($inputRows as $index => $row) {
                $rowSelections = $selectionByIndex[$index] ?? [];
                if (!is_array($rowSelections) || $rowSelections === []) throw new RuntimeException('Every required input box must be filled.');
                $selectedTotal = 0;
                foreach ($rowSelections as $selection) {
                    $itemId = (string)$selection['item_id'];
                    $item = $items[$itemId] ?? null;
                    if (!is_array($item) || ($item['enabled'] ?? true) === false) throw new RuntimeException('A selected input item is unavailable.');
                    if (isset($row['item_id']) && $itemId !== $row['item_id']) throw new RuntimeException('The selected input does not match the recipe requirement.');
                    if (isset($row['material_category_id']) && (string)($item['material_category_id'] ?? '') !== $row['material_category_id']) throw new RuntimeException('The selected input is not in the required material category.');
                    $selectedQuantity = (int)$selection['quantity'];
                    $selectedTotal += $selectedQuantity;
                    $this->consumeInventorySource($inventory, (string)$selection['source_id'], $itemId, $selectedQuantity);
                    $normalizedSelections[] = ['input_index' => $index, 'item_id' => $itemId, 'label' => (string)($item['label'] ?? $itemId), 'quantity' => $selectedQuantity, 'source_id' => (string)$selection['source_id']];
                }
                if ($selectedTotal !== (int)$row['quantity']) throw new RuntimeException('Input ' . ($index + 1) . ' requires exactly ' . (int)$row['quantity'] . ' item(s); ' . $selectedTotal . ' selected.');
            }
            $now = time();
            $duration = $this->durationSeconds($recipe['crafting_time'] ?? []);
            $jobId = 'craft_' . bin2hex(random_bytes(10));
            $outputSnapshots = [];
            foreach ($outputs as $output) {
                $item = $items[$output['item_id']] ?? null;
                if (!is_array($item)) throw new RuntimeException('The recipe output references an unavailable item.');
                $outputSnapshots[] = ['item_id' => $output['item_id'], 'label' => (string)($item['label'] ?? $output['item_id']), 'quantity' => (int)$output['quantity'], 'category' => (string)($item['category'] ?? ''), 'item_metadata' => $this->itemMetadata($item)];
            }
            $job = [
                'id' => $jobId, 'recipe_id' => $recipeId, 'recipe_label' => (string)($recipe['label'] ?? $recipeId),
                'status' => $duration > 0 ? 'running' : 'completed', 'started_at' => gmdate('c', $now),
                'started_at_epoch' => $now, 'duration_seconds' => $duration, 'completes_at_epoch' => $now + $duration,
                'completed_at' => $duration > 0 ? null : gmdate('c', $now), 'inputs' => $normalizedSelections,
                'outputs' => $outputSnapshots, 'collected_at' => null,
            ];
            $jobs[] = $job;
            $inventory['crafting_jobs'] = $jobs;
            $ledger = is_array($inventory['ledger'] ?? null) ? array_values($inventory['ledger']) : [];
            foreach ($normalizedSelections as $input) $ledger[] = ['id' => 'craft_in_' . substr(hash('sha256', $jobId . ':' . $input['input_index']), 0, 20), 'type' => 'craft_input', 'job_id' => $jobId, 'recipe_id' => $recipeId, 'item_id' => $input['item_id'], 'label' => $input['label'], 'quantity' => -$input['quantity'], 'recorded_at' => gmdate('c', $now)];
            $inventory['ledger'] = $ledger;
            $record['inventory'] = $inventory;
            $record['revision'] = $revision + 1;
            $jobResult = $job;
            return $record;
        });
        return ['job' => $jobResult, 'character' => $character, 'character_revision' => (int)($character['revision'] ?? 0)];
    }

    public function status(string $universeId, string $characterId): array
    {
        $character = $this->loadCharacterForUniverse($universeId, $characterId);
        $inventory = is_array($character['inventory'] ?? null) ? $character['inventory'] : [];
        $jobs = is_array($inventory['crafting_jobs'] ?? null) ? array_values($inventory['crafting_jobs']) : [];
        $activeIndex = null; $active = null;
        foreach ($jobs as $index => $job) if (is_array($job) && empty($job['collected_at']) && in_array(($job['status'] ?? ''), ['running', 'completed'], true)) { $activeIndex = $index; $active = $job; }
        if (is_array($active) && ($active['status'] ?? '') === 'running' && (int)($active['completes_at_epoch'] ?? PHP_INT_MAX) <= time()) {
            $character = $this->storage->transact('characters', $characterId, static function (array $record) use ($universeId, $active): array {
                if (CharacterUniverseContext::activeUniverseId($record) !== $universeId) throw new RuntimeException('Character does not belong to the selected universe.');
                $inv = is_array($record['inventory'] ?? null) ? $record['inventory'] : [];
                $rows = is_array($inv['crafting_jobs'] ?? null) ? array_values($inv['crafting_jobs']) : [];
                foreach ($rows as $i => $row) if (is_array($row) && ($row['id'] ?? '') === ($active['id'] ?? '')) {
                    if (($row['status'] ?? '') === 'running' && (int)($row['completes_at_epoch'] ?? PHP_INT_MAX) <= time()) {
                        $rows[$i]['status'] = 'completed'; $rows[$i]['completed_at'] = gmdate('c');
                        $inv['crafting_jobs'] = $rows; $record['inventory'] = $inv;
                        $record['revision'] = (int)($record['revision'] ?? 0) + 1;
                    }
                    break;
                }
                return $record;
            });
            $inventory = is_array($character['inventory'] ?? null) ? $character['inventory'] : [];
            $jobs = is_array($inventory['crafting_jobs'] ?? null) ? array_values($inventory['crafting_jobs']) : [];
            $active = null;
            foreach ($jobs as $job) if (is_array($job) && empty($job['collected_at']) && in_array(($job['status'] ?? ''), ['running', 'completed'], true)) $active = $job;
        }
        $job = is_array($active) ? $active : null;
        if ($job !== null) $job['elapsed_seconds'] = min((int)($job['duration_seconds'] ?? 0), max(0, time() - (int)($job['started_at_epoch'] ?? time())));
        return ['job' => $job, 'character' => $character, 'character_revision' => (int)($character['revision'] ?? 0)];
    }

    public function collect(string $universeId, string $characterId, string $jobId, int $expectedRevision): array
    {
        if (trim($jobId) === '') throw new RuntimeException('A crafting job ID is required.');
        $universe = $this->storage->read('universes', $universeId);
        if (!is_array($universe) || ($universe['id'] ?? '') !== $universeId) throw new RuntimeException('The selected universe does not exist.');
        \Core\Modules\Universe\UniverseLifecycleGuard::assertCanPerformGameplayAction($universe);
        $items = ContentCatalog::entries('items');
        $collectedJob = [];
        $character = $this->storage->transact('characters', $characterId, function (array $record) use ($universeId, $jobId, $expectedRevision, $items, &$collectedJob): array {
            if (CharacterUniverseContext::activeUniverseId($record) !== $universeId) throw new RuntimeException('Character does not belong to the selected universe.');
            CharacterLifecycleGuard::assertCanPerformGameplayAction($record);
            $revision = (int)($record['revision'] ?? 0);
            if ($revision !== $expectedRevision) throw new RuntimeException('Character revision conflict: expected ' . $expectedRevision . ', current revision is ' . $revision . '.');
            $inventory = is_array($record['inventory'] ?? null) ? $record['inventory'] : [];
            $jobs = is_array($inventory['crafting_jobs'] ?? null) ? array_values($inventory['crafting_jobs']) : [];
            $jobIndex = null;
            foreach ($jobs as $index => $job) if (is_array($job) && ($job['id'] ?? '') === $jobId) { $jobIndex = $index; break; }
            if ($jobIndex === null) throw new RuntimeException('The crafting output could not be found.');
            $job = $jobs[$jobIndex];
            if (!empty($job['collected_at'])) throw new RuntimeException('This crafting output has already been moved to inventory.');
            if (($job['status'] ?? '') === 'failed') throw new RuntimeException('This crafting job failed and has no collectible output.');
            if (($job['status'] ?? '') === 'running' && (int)($job['completes_at_epoch'] ?? PHP_INT_MAX) > time()) throw new RuntimeException('Crafting is not complete yet.');
            if (!is_array($job['outputs'] ?? null) || $job['outputs'] === []) throw new RuntimeException('This crafting job has no collectible output.');
            foreach (($job['outputs'] ?? []) as $output) {
                $itemId = (string)($output['item_id'] ?? ''); $quantity = (int)($output['quantity'] ?? 0); $item = $items[$itemId] ?? null;
                if (!is_array($item) && is_array($output['item_metadata'] ?? null)) $item = ['label'=>(string)($output['label']??$itemId),'category'=>(string)($output['category']??'material')] + $output['item_metadata'];
                if ($itemId === '' || $quantity < 1 || !is_array($item)) throw new RuntimeException('A crafted output item snapshot is invalid.');
                $item['creator'] = (string)($record['name'] ?? '');
                $item['owner'] = (string)($record['name'] ?? '');
                $this->addCraftedOutput($inventory, $itemId, $quantity, $item, $jobId, (string)($job['recipe_id'] ?? ''));
            }
            $now = gmdate('c');
            $jobs[$jobIndex]['status'] = 'completed'; $jobs[$jobIndex]['completed_at'] = (string)($jobs[$jobIndex]['completed_at'] ?? $now); $jobs[$jobIndex]['collected_at'] = $now;
            $inventory['crafting_jobs'] = $jobs;
            $ledger = is_array($inventory['ledger'] ?? null) ? array_values($inventory['ledger']) : [];
            foreach (($job['outputs'] ?? []) as $output) $ledger[] = ['id' => 'craft_out_' . substr(hash('sha256', $jobId . ':' . (string)$output['item_id']), 0, 20), 'type' => 'craft_output_collected', 'job_id' => $jobId, 'recipe_id' => (string)($job['recipe_id'] ?? ''), 'item_id' => (string)$output['item_id'], 'label' => (string)($output['label'] ?? $output['item_id']), 'quantity' => (int)$output['quantity'], 'recorded_at' => $now];
            $inventory['ledger'] = $ledger;
            $record['inventory'] = $inventory; $record['revision'] = $revision + 1; $collectedJob = $jobs[$jobIndex];
            return $record;
        });
        return ['job' => $collectedJob, 'character' => $character, 'character_revision' => (int)($character['revision'] ?? 0)];
    }

    private function loadCharacterForUniverse(string $universeId, string $characterId): array
    {
        $universeId = trim($universeId); $characterId = trim($characterId);
        if ($universeId === '' || $characterId === '') throw new RuntimeException('Universe and character are required.');
        $character = $this->storage->read('characters', $characterId);
        if (!is_array($character) || ($character['id'] ?? '') !== $characterId) throw new RuntimeException('The selected character does not exist.');
        if (CharacterUniverseContext::activeUniverseId($character) !== $universeId) throw new RuntimeException('Character does not belong to the selected universe.');
        return $character;
    }

    private function normalizeInputs(array $inputs): array
    {
        if (!array_is_list($inputs)) { $rows=[]; foreach ($inputs as $itemId=>$quantity) $rows[]=['item_id'=>(string)$itemId,'quantity'=>(int)$quantity]; return $rows; }
        return array_values(array_filter($inputs, static fn($row): bool => is_array($row) && (isset($row['item_id']) || isset($row['material_category_id'])) && (int)($row['quantity'] ?? 0) > 0));
    }

    private function normalizeOutputs(array $recipe): array
    {
        if (is_array($recipe['outputs'] ?? null) && array_is_list($recipe['outputs'])) return array_values(array_filter(array_map(static fn($row) => is_array($row) ? ['item_id'=>(string)($row['item_id'] ?? ''),'quantity'=>(int)($row['quantity'] ?? 0)] : null, $recipe['outputs']), static fn($row): bool => is_array($row) && $row['item_id'] !== '' && $row['quantity'] > 0));
        if (is_array($recipe['output'] ?? null)) return [['item_id'=>(string)($recipe['output']['resource'] ?? ''),'quantity'=>(int)($recipe['output']['quantity'] ?? 0)]];
        return [];
    }

    private function availableItemCounts(array $inventory): array
    {
        $counts = [];
        foreach (($inventory['resources'] ?? []) as $id => $quantity) $counts[(string)$id] = max(0, (int)$quantity);
        $lotTotals = [];
        foreach (($inventory['resource_lots'] ?? []) as $lot) if (is_array($lot)) { $id=(string)($lot['item_id']??''); if($id!=='') $lotTotals[$id]=($lotTotals[$id]??0)+max(0,(int)($lot['quantity']??0)); }
        foreach ($lotTotals as $id => $quantity) $counts[$id]=max((int)($counts[$id]??0),$quantity);
        foreach (($inventory['items'] ?? []) as $item) if (is_array($item)) { $id=(string)($item['item_id'] ?? $item['id'] ?? ''); if ($id!=='') $counts[$id]=($counts[$id]??0)+max(1,(int)($item['quantity']??1)); }
        foreach (($inventory['tools'] ?? []) as $tool) if (is_array($tool)) { $id=(string)($tool['item_id']??''); if ($id!=='') $counts[$id]=($counts[$id]??0)+1; }
        return $counts;
    }

    private function countToolInstances(array $inventory, string $itemId): int
    {
        $count=0; foreach (($inventory['tools'] ?? []) as $tool) if (is_array($tool) && (string)($tool['item_id']??'')===$itemId) $count++; return $count;
    }

    private function assertSkillRequirements(array $character, array $recipe): void
    {
        $skills = is_array($character['skills']['entries'] ?? null) ? $character['skills']['entries'] : [];
        $definitions = SkillsCatalog::document()['entries'] ?? [];
        foreach (($recipe['required_skills'] ?? []) as $requirement) {
            $id=(string)($requirement['skill_id']??''); $minimum=max(0,(int)($requirement['minimum_level']??0)); $level=max(0,(int)($skills[$id]['level']??0));
            if ($id==='' || !isset($definitions[$id]) || ($definitions[$id]['enabled'] ?? true) === false || $level<$minimum) throw new RuntimeException('Requires ' . (string)($definitions[$id]['label']??str_replace('_',' ',$id)) . ' level ' . $minimum . '; current level is ' . $level . '.');
        }
    }

    private function assertToolRequirements(array $inventory, array $requirements): void
    {
        foreach ($requirements as $tool) { $id=(string)($tool['item_id']??''); $needed=max(1,(int)($tool['quantity']??1)); $have=$this->countToolInstances($inventory,$id); if($id===''||$have<$needed) throw new RuntimeException('Required tool missing: ' . $id . ' (need ' . $needed . ', have ' . $have . ').'); }
    }

    private function consumeInventorySource(array &$inventory, string $sourceId, string $itemId, int $quantity): void
    {
        if (str_starts_with($sourceId, 'resource-lot:')) {
            $lotId=substr($sourceId,13); $lots=is_array($inventory['resource_lots']??null)?array_values($inventory['resource_lots']):[]; $found=false;
            foreach($lots as $index=>$lot) if(is_array($lot)&&((string)($lot['id']??'')===$lotId||(!isset($lot['id'])&&$lotId==='legacy-lot-'.($index+1)))&&(string)($lot['item_id']??'')===$itemId){$have=max(0,(int)($lot['quantity']??0));if($have<$quantity)throw new RuntimeException('The selected resource lot no longer contains enough material.');$lots[$index]['quantity']=$have-$quantity;if(is_array($lots[$index]['source_lots']??null)){$remaining=$quantity;foreach($lots[$index]['source_lots'] as $sourceIndex=>$sourceLot){if($remaining<1)break;if(!is_array($sourceLot))continue;$sourceHave=max(0,(int)($sourceLot['quantity']??0));$take=min($sourceHave,$remaining);$lots[$index]['source_lots'][$sourceIndex]['quantity']=$sourceHave-$take;$remaining-=$take;}$lots[$index]['source_lots']=array_values(array_filter($lots[$index]['source_lots'],static fn($sourceLot)=>is_array($sourceLot)&&(int)($sourceLot['quantity']??0)>0));}$found=true;break;}
            if(!$found)throw new RuntimeException('The selected resource lot is no longer in inventory.');
            $inventory['resource_lots']=array_values(array_filter($lots,static fn($lot)=>!is_array($lot)||(int)($lot['quantity']??0)>0));
            $resources=is_array($inventory['resources']??null)?$inventory['resources']:[];$total=(int)($resources[$itemId]??0);if($total<$quantity)throw new RuntimeException('The selected resource quantity is no longer available.');$resources[$itemId]=$total-$quantity;$inventory['resources']=$resources;return;
        }
        if (str_starts_with($sourceId, 'resource-total:')) {
            $id=substr($sourceId,15);if($id!==$itemId)throw new RuntimeException('The selected resource stack does not match the recipe.');
            $resources=is_array($inventory['resources']??null)?$inventory['resources']:[];$total=(int)($resources[$id]??0);$lotTotal=0;foreach(($inventory['resource_lots']??[]) as $lot)if(is_array($lot)&&($lot['item_id']??'')===$id)$lotTotal+=(int)($lot['quantity']??0);$available=max(0,$total-$lotTotal);if($available<$quantity)throw new RuntimeException('The selected untracked resource stack no longer contains enough material.');$resources[$id]=$total-$quantity;$inventory['resources']=$resources;return;
        }
        if (str_starts_with($sourceId, 'inventory-item:')) {
            $instanceId=substr($sourceId,15);$rows=is_array($inventory['items']??null)?array_values($inventory['items']):[];$found=false;
            foreach($rows as $index=>$row){
                if(is_string($row) && (string)($index+1)===$instanceId && $row===$itemId){if($quantity!==1)throw new RuntimeException('This inventory item is not a stack.');unset($rows[$index]);$found=true;break;}
                if(is_array($row)&&(string)($row['id']??$row['instance_id']??'')===$instanceId&&(string)($row['item_id']??$row['id']??'')===$itemId){$have=max(1,(int)($row['quantity']??1));if($have<$quantity)throw new RuntimeException('The selected inventory stack no longer contains enough items.');$rows[$index]['quantity']=$have-$quantity;if($rows[$index]['quantity']<1)unset($rows[$index]);$found=true;break;}
            }
            if(!$found)throw new RuntimeException('The selected inventory stack is no longer available.');$inventory['items']=array_values($rows);return;
        }
        if (str_starts_with($sourceId, 'tool:')) {
            $instanceId=substr($sourceId,5);if($quantity!==1)throw new RuntimeException('Tool instances must be consumed one at a time.');$tools=is_array($inventory['tools']??null)?array_values($inventory['tools']):[];$found=false;
            foreach($tools as $index=>$tool)if(is_array($tool)&&((string)($tool['instance_id']??'')===$instanceId||(!isset($tool['instance_id'])&&$instanceId==='tool-'.($index+1)))&&(string)($tool['item_id']??'')===$itemId){unset($tools[$index]);$found=true;break;}
            if(!$found)throw new RuntimeException('The selected tool instance is no longer available.');$inventory['tools']=array_values($tools);$equipped=is_array($inventory['equipped_tools']??null)?$inventory['equipped_tools']:[];foreach($equipped as $slot=>$id)if((string)$id===$instanceId)unset($equipped[$slot]);$inventory['equipped_tools']=$equipped;return;
        }
        throw new RuntimeException('The selected inventory source is not supported for crafting.');
    }

    private function addCraftedOutput(array &$inventory, string $itemId, int $quantity, array $definition, string $jobId, string $recipeId): void
    {
        $now=gmdate('c');$category=(string)($definition['category']??'material');$metadata=$this->itemMetadata($definition);$metadata['created_at']=$now;
        if($category==='resource'){
            $resources=is_array($inventory['resources']??null)?$inventory['resources']:[];$resources[$itemId]=(int)($resources[$itemId]??0)+$quantity;$inventory['resources']=$resources;
            $lots=is_array($inventory['resource_lots']??null)?array_values($inventory['resource_lots']):[];$lots[]=['id'=>'craft_lot_'.substr(hash('sha256',$jobId.':'.$itemId),0,20),'item_id'=>$itemId,'quantity'=>$quantity,'quality_level'=>max(1,min(100,(int)($definition['ql']??1))),'quality_discovered'=>false,'crafted_from_recipe'=>$recipeId,'crafted_job_id'=>$jobId,'recorded_at'=>$now,'created_at'=>$metadata['created_at']];$inventory['resource_lots']=$lots;return;
        }
        if($category==='tool'){
            $tools=is_array($inventory['tools']??null)?array_values($inventory['tools']):[];for($i=0;$i<$quantity;$i++)$tools[]=['instance_id'=>'crafted_tool_'.substr(hash('sha256',$jobId.':'.$itemId.':'.$i),0,20),'item_id'=>$itemId,'label'=>(string)($definition['label']??$itemId),'category'=>'tool','acquired_at'=>$now,'created_at'=>$metadata['created_at'],'source'=>'crafting','recipe_id'=>$recipeId,'crafted_job_id'=>$jobId]+$metadata;$inventory['tools']=$tools;return;
        }
        $rows=is_array($inventory['items']??null)?array_values($inventory['items']):[];$rows[]=['id'=>'crafted_item_'.substr(hash('sha256',$jobId.':'.$itemId),0,20),'instance_id'=>'crafted_item_'.substr(hash('sha256',$jobId.':'.$itemId),0,20),'item_id'=>$itemId,'label'=>(string)($definition['label']??$itemId),'quantity'=>$quantity,'category'=>$category,'created_at'=>$metadata['created_at'],'source'=>'crafting','recipe_id'=>$recipeId,'crafted_job_id'=>$jobId]+$metadata;$inventory['items']=$rows;
    }

    private function itemMetadata(array $item): array
    {
        return ['tl'=>$item['tl']??0,'ql'=>$item['ql']??1,'cost'=>$item['cost']??0,'weight'=>$item['weight']??null,'durability'=>$item['durability']??null,'creator'=>$item['creator']??'','owner'=>$item['owner']??'','created_at'=>$item['created_at']??gmdate('c')];
    }

    private function durationSeconds(mixed $time): int
    {
        if(!is_array($time))return 0;
        return max(0,(int)($time['years']??0))*31536000+max(0,(int)($time['months']??0))*2592000+max(0,(int)($time['days']??0))*86400+max(0,(int)($time['hours']??0))*3600+max(0,(int)($time['minutes']??0))*60+max(0,(int)($time['seconds']??0));
    }
}
