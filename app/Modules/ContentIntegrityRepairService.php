<?php
declare(strict_types=1);
namespace Core\Modules;

use RuntimeException;

/** Finds missing-item dependency chains and offers an explicit, backed-up sanitation operation. */
final class ContentIntegrityRepairService
{
    public function __construct(private string $root) { $this->root = rtrim($root, '/'); }

    private function dependencyService(): ContentDependencyService
    {
        return new ContentDependencyService($this->root.'/config/content', $this->root.'/storage/data/universe-recipes', $this->root.'/config/content/mining.json', $this->root.'/storage/data/characters');
    }

    /** @return array{missing_items:array,scan_errors:array} */
    public function scan(): array
    {
        $audit = (new DataIntegrityService($this->root))->run();
        $ids = []; $errors = [];
        foreach ($audit['findings'] as $finding) {
            if (preg_match("/(?:missing|unknown) item '([a-z][a-z0-9_]{1,63})'/", (string)$finding['message'], $match)) $ids[$match[1]] = true;
            if (($finding['code'] ?? '') === 'invalid_json' || ($finding['code'] ?? '') === 'invalid_entries') {
                $file=(string)($finding['file']??'');
                if ($file==='config/content/items.json' || $file==='config/content/recipes.json' || $file==='config/content/discoveries.json' || $file==='config/content/ship-modules.json' || $file==='config/content/mining.json' || str_starts_with($file,'storage/data/universe-recipes/') || str_starts_with($file,'storage/data/characters/')) $errors[]=$file.': '.(string)($finding['message']??'Integrity source is invalid.');
            }
        }
        $groups = [];
        foreach (array_keys($ids) as $missingId) {
            $groups[] = $this->buildChain($missingId, $errors);
        }
        return ['missing_items'=>$groups, 'scan_errors'=>array_values(array_unique($errors)), 'generated_at'=>gmdate('c')];
    }

    private function buildChain(string $missingId, array &$errors): array
    {
        $queue = [[$missingId, 0]]; $seenItems = []; $definitions = []; $service = $this->dependencyService();
        while ($queue !== []) {
            [$itemId, $depth] = array_shift($queue);
            if (isset($seenItems[$itemId])) continue;
            $seenItems[$itemId] = true;
            $analysis = $service->forItem($itemId);
            foreach ($analysis['scan_errors'] as $error) $errors[] = $error;
            foreach ($analysis['dependencies'] as $dep) {
                $key = $dep['file'].'|'.$dep['id'];
                if (!isset($definitions[$key])) $definitions[$key] = $dep + ['depth'=>$depth, 'trigger_item_id'=>$itemId];
                // A recipe made unusable by this missing input also invalidates recipes that
                // consume its output. Follow only recipe outputs, not arbitrary text or rewards.
                foreach ($this->recipeOutputs($dep) as $outputId) {
                    if ($outputId !== $itemId && !isset($seenItems[$outputId])) $queue[] = [$outputId, $depth + 1];
                }
            }
        }
        $rows = array_values($definitions);
        usort($rows, static fn(array $a,array $b):int => [$a['depth'],$a['file'],$a['id']] <=> [$b['depth'],$b['file'],$b['id']]);
        return ['item_id'=>$missingId, 'dependency_count'=>count($rows), 'definitions'=>$rows, 'chain_item_ids'=>array_keys($seenItems)];
    }

    private function recipeOutputs(array $dep): array
    {
        if (!in_array($dep['file'], ['config/content/recipes.json'], true) && !str_starts_with($dep['file'], 'universe-recipes/')) return [];
        $relative = str_starts_with($dep['file'],'universe-recipes/') ? 'storage/data/'.$dep['file'] : $dep['file'];
        $path = $this->root.'/'.$relative; $doc = json_decode((string)@file_get_contents($path), true);
        $entry = $doc['entries'][$dep['id']] ?? null; if (!is_array($entry)) return [];
        $outputs = [];
        foreach (['output.resource','output.item_id'] as $pathKey) {
            $value = $entry['output'][substr($pathKey,7)] ?? null; if (is_string($value) && $value !== '') $outputs[] = $value;
        }
        foreach (($entry['outputs'] ?? []) as $row) if (is_array($row)) { $value=$row['item_id']??$row['resource']??null; if(is_string($value)&&$value!=='')$outputs[]=$value; }
        return array_values(array_unique($outputs));
    }

    /** Delete the selected missing item's dependent definitions and downstream item/recipe chain. */
    public function sanitize(string $missingItemId): array
    {
        if (!preg_match('/^[a-z][a-z0-9_]{1,63}$/',$missingItemId)) throw new RuntimeException('Invalid missing item ID.');
        $catalogDir=$this->root.'/config/content'; $dataDir=$this->root.'/storage/data';
        $catalogLock=\Core\Storage\LockFile::open($catalogDir.'/.content-management.lock'); if(!$catalogLock)throw new RuntimeException('Cannot open content catalog lock.');
        if(!is_dir($dataDir))@mkdir($dataDir,0770,true);
        $lock=@fopen($dataDir.'/.content-integrity-repair.lock','c+'); if(!$lock){fclose($catalogLock);throw new RuntimeException('Cannot open integrity repair lock.');}
        $recordLocks=[];
        try {
            if(!flock($catalogLock,LOCK_EX)||!flock($lock,LOCK_EX))throw new RuntimeException('Cannot acquire integrity repair locks.');
            $lockTargets=array_merge(glob($dataDir.'/universe-recipes/*.json')?:[],glob($dataDir.'/characters/*.json')?:[]); sort($lockTargets);
            foreach($lockTargets as $target){$handle=@fopen($target.'.lock','c+');if(!$handle)throw new RuntimeException('Cannot open record lock for integrity repair: '.basename($target));if(!flock($handle,LOCK_EX)){fclose($handle);throw new RuntimeException('Cannot acquire record lock for integrity repair: '.basename($target));}$recordLocks[]=$handle;}
            $errors=[]; $chain=$this->buildChain($missingItemId,$errors); if($errors)throw new RuntimeException('Sanitation cancelled because dependency analysis was incomplete: '.implode(' | ',$errors));
            $files=[$this->root.'/config/content/items.json'=>'config/content/items.json'];
            foreach($chain['definitions'] as $dep){
                $rel=$dep['file'];
                if(!preg_match('#^(config/content/(?:recipes|discoveries|ship-modules)\.json|config/content/mining\.json|universe-recipes/[a-zA-Z0-9_.-]+\.json|characters/[a-zA-Z0-9_.-]+\.json)$#',$rel))throw new RuntimeException('Unsupported dependency source: '.$rel);
                $disk=(str_starts_with($rel,'universe-recipes/')||str_starts_with($rel,'characters/'))?'storage/data/'.$rel:$rel;
                $files[$this->root.'/'.$disk]=$disk;
            }
            $files=array_keys($files); sort($files); $docs=[];
            foreach($files as $path){$raw=@file_get_contents($path);if($raw===false)throw new RuntimeException('Cannot read affected file: '.$path);$doc=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(!is_array($doc))throw new RuntimeException('Invalid JSON document: '.$path);$docs[$path]=$doc;}
            if(isset($docs[$this->root.'/config/content/items.json']['entries'][$missingItemId])) throw new RuntimeException('The item now exists. Reload the integrity scan; normal Content Management deletion must be used for existing items.');
            $deleteCounts=[];
            $chainIds=array_fill_keys($chain['chain_item_ids'],true);
            $itemPath=$this->root.'/config/content/items.json';
            foreach(array_keys($chainIds) as $chainItemId) if(isset($docs[$itemPath]['entries'][$chainItemId])) { unset($docs[$itemPath]['entries'][$chainItemId]); $deleteCounts['config/content/items.json']=($deleteCounts['config/content/items.json']??0)+1; }
            if(isset($deleteCounts['config/content/items.json'])) { $docs[$itemPath]['revision']=max(1,(int)($docs[$itemPath]['revision']??1))+1; $docs[$itemPath]['updated_at']=gmdate('c'); }
            foreach($chain['definitions'] as $dep){
                if (str_starts_with($dep['file'],'characters/')) continue;
                $disk=(str_starts_with($dep['file'],'universe-recipes/'))?'storage/data/'.$dep['file']:$dep['file'];$path=$this->root.'/'.$disk;if(!isset($docs[$path]))continue;
                $bucket=str_ends_with($dep['file'],'mining.json')?'resources':'entries';
                if(isset($docs[$path][$bucket][$dep['id']])){unset($docs[$path][$bucket][$dep['id']]);$deleteCounts[$dep['file']]=($deleteCounts[$dep['file']]??0)+1;$docs[$path]['revision']=max(1,(int)($docs[$path]['revision']??1))+1;$docs[$path]['updated_at']=gmdate('c');}
            }
            foreach($files as $path){if(!str_contains($path,'/characters/'))continue;$doc=&$docs[$path];$inv=&$doc['inventory'];if(!is_array($inv??null)){unset($inv,$doc);continue;}
                foreach(array_keys($inv['resources']??[]) as $id)if(isset($chainIds[$id]))unset($inv['resources'][$id]);
                $removedInstances=[];foreach(($inv['tools']??[]) as $tool)if(is_array($tool)&&isset($chainIds[$tool['item_id']??''])&&isset($tool['instance_id']))$removedInstances[]=$tool['instance_id'];
                $inv['resource_lots']=array_values(array_filter($inv['resource_lots']??[],static fn($row)=>!is_array($row)||!isset($chainIds[$row['item_id']??$row['resource_type']??''])));
                $inv['tools']=array_values(array_filter($inv['tools']??[],static fn($row)=>!is_array($row)||!isset($chainIds[$row['item_id']??''])));
                $inv['items']=array_values(array_filter($inv['items']??[],static fn($row)=>is_array($row)?!isset($chainIds[$row['item_id']??'']):(is_string($row)?!isset($chainIds[$row]):true)));
                foreach(($inv['crafting_jobs']??[]) as $jobIndex=>$job)if(is_array($job)&&empty($job['collected_at'])){$removedOutputs=array_filter($job['outputs']??[],static fn($output)=>is_array($output)&&isset($chainIds[$output['item_id']??'']));if($removedOutputs!==[]){$inv['crafting_jobs'][$jobIndex]['status']='failed';$inv['crafting_jobs'][$jobIndex]['failed_at']=gmdate('c');$inv['crafting_jobs'][$jobIndex]['failure_reason']='An output item definition was removed during integrity repair.';$inv['crafting_jobs'][$jobIndex]['outputs']=array_values(array_filter($job['outputs']??[],static fn($output)=>!is_array($output)||!isset($chainIds[$output['item_id']??''])));}}
                foreach(($inv['equipped_tools']??[]) as $slot=>$tool)if((is_string($tool)&&in_array($tool,$removedInstances,true))||(is_array($tool)&&isset($chainIds[$tool['item_id']??'']))||(is_string($tool)&&isset($chainIds[$tool])))unset($inv['equipped_tools'][$slot]);
                if(is_array($inv['ledger']??null))foreach($inv['ledger'] as &$row)if(is_array($row)&&isset($chainIds[$row['resource']??'']))$row['historical_item_reference']=true;unset($row);
                $doc['revision']=max(1,(int)($doc['revision']??1))+1;$doc['updated_at']=gmdate('c');unset($inv,$doc);
            }
            $backup=$this->root.'/storage/backups/content/integrity-repairs/'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(3));if(!mkdir($backup,0770,true)&&!is_dir($backup))throw new RuntimeException('Cannot create repair backup directory.');
            foreach($files as $path){$dest=$backup.'/'.str_replace(['/','\\'],'__',substr($path,strlen($this->root)+1));if(file_put_contents($dest,file_get_contents($path),LOCK_EX)===false)throw new RuntimeException('Could not back up '.$path);}
            try{foreach($files as $path){$json=json_encode($docs[$path],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;$tmp=$path.'.'.bin2hex(random_bytes(5)).'.tmp';if(file_put_contents($tmp,$json,LOCK_EX)===false||!rename($tmp,$path)){@unlink($tmp);throw new RuntimeException('Could not commit '.$path);}}}
            catch(\Throwable $e){foreach($files as $path){$copy=$backup.'/'.str_replace(['/','\\'],'__',substr($path,strlen($this->root)+1));if(is_file($copy))@copy($copy,$path);}throw new RuntimeException('Repair failed; original files were restored. '.$e->getMessage(),0,$e);}
            $deletedItemCount=$deleteCounts['config/content/items.json']??0; unset($deleteCounts['config/content/items.json']);
            return ['missing_item_id'=>$missingItemId,'deleted_definitions'=>array_sum($deleteCounts),'deleted_item_count'=>$deletedItemCount,'deleted_items'=>array_values(array_filter($chain['chain_item_ids'],static fn($id)=>$id!==$missingItemId)),'deleted_by_file'=>$deleteCounts,'chain_item_ids'=>$chain['chain_item_ids'],'backup_directory'=>str_replace($this->root.'/','',$backup)];
        } finally {foreach(array_reverse($recordLocks) as $handle){flock($handle,LOCK_UN);fclose($handle);}flock($lock,LOCK_UN);fclose($lock);flock($catalogLock,LOCK_UN);fclose($catalogLock);}
    }
}
