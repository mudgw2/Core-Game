<?php
declare(strict_types=1);
namespace Core\Modules;
use RuntimeException;

/** Executes an administrator-selected item deletion policy with backups and bounded file targets. */
final class ContentDeletionService
{
    public function __construct(private string $root) { $this->root=rtrim($root,'/'); }
    public function execute(string $itemId,string $action): array
    {
        if(!preg_match('/^[a-z][a-z0-9_]{1,63}$/',$itemId))throw new RuntimeException('Invalid item ID.');
        if(!in_array($action,['delete_only','delete_with_dependencies','disable_only'],true))throw new RuntimeException('Unsupported deletion action.');
        $service=new ContentDependencyService($this->root.'/config/content',$this->root.'/storage/data/universe-recipes',$this->root.'/config/content/mining.json',$this->root.'/storage/data/characters');
        $itemPath=$this->root.'/config/content/items.json';
        $catalogLock=\Core\Storage\LockFile::open($this->root.'/config/content/.content-management.lock'); if(!$catalogLock)throw new RuntimeException('Cannot open content catalog lock.');
        $lock=fopen($this->root.'/storage/data/.content-deletion.lock','c+'); if(!$lock){fclose($catalogLock);throw new RuntimeException('Cannot open content deletion lock.');}
        try {
            if(!flock($catalogLock,LOCK_EX))throw new RuntimeException('Cannot acquire content catalog lock.');
            if(!flock($lock,LOCK_EX))throw new RuntimeException('Cannot acquire content deletion lock.');
            // Re-scan while holding the content lock so a newly-added reference cannot slip between preview and commit.
            $analysis=$service->forItem($itemId); if($analysis['scan_errors'])throw new RuntimeException('Deletion cancelled because dependency analysis was incomplete: '.implode(' | ',$analysis['scan_errors']));
            if($action==='delete_with_dependencies' && array_filter($analysis['dependencies'],static fn($dep)=>($dep['type']??'')==='pending crafting output')!==[]) throw new RuntimeException('This item is the output of an uncollected crafting job. Collect that output before deleting the item.');
            $files=[$itemPath];
            foreach($analysis['dependencies'] as $dep) {
                $relative=$dep['file'];
                if(!preg_match('#^(config/content/(?:recipes|discoveries|ship-modules)\.json|universe-recipes/[a-zA-Z0-9_.-]+\.json|config/content/mining\.json|characters/[a-zA-Z0-9_.-]+\.json)$#',$relative))throw new RuntimeException('Unsupported dependency source: '.$relative);
                $diskRelative=(str_starts_with($relative,'universe-recipes/')||str_starts_with($relative,'characters/'))?'storage/data/'.$relative:$relative;
                $files[]=$this->root.'/'.$diskRelative;
            }
            $files=array_values(array_unique($files)); sort($files);
            $docs=[]; foreach($files as $path){$raw=@file_get_contents($path);if($raw===false)throw new RuntimeException('Cannot read dependency source: '.basename($path));$doc=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(!is_array($doc))throw new RuntimeException('Invalid JSON document: '.basename($path));$docs[$path]=$doc;}
            if(!isset($docs[$itemPath]['entries'][$itemId]))throw new RuntimeException('Item no longer exists. Reload Content Management and try again.');
            if($action==='disable_only') { $docs[$itemPath]['entries'][$itemId]['enabled']=false; }
            else {
                foreach($analysis['dependencies'] as $dep) {
                    $relative=$dep['file']; $diskRelative=(str_starts_with($relative,'universe-recipes/')||str_starts_with($relative,'characters/'))?'storage/data/'.$relative:$relative; $path=$this->root.'/'.$diskRelative; $id=$dep['id'];
                    if(str_starts_with($relative,'characters/')) {
                        $character=&$docs[$path]; $inventory=&$character['inventory'];
                        if($action==='delete_with_dependencies') {
                            unset($inventory['resources'][$itemId]);
                            $inventory['resource_lots']=array_values(array_filter($inventory['resource_lots']??[],static fn($lot)=>!is_array($lot)||(($lot['item_id']??$lot['resource_type']??null)!==$itemId)));
                            $inventory['items']=array_values(array_filter($inventory['items']??[],static fn($item)=>is_array($item)?(($item['item_id']??null)!==$itemId):($item!==$itemId)));
                            $removedInstances=[]; $inventory['tools']=array_values(array_filter($inventory['tools']??[],static function($tool) use($itemId,&$removedInstances){if(!is_array($tool)||($tool['item_id']??null)!==$itemId)return true;if(isset($tool['instance_id']))$removedInstances[]=$tool['instance_id'];return false;}));
                            if(is_array($inventory['equipped_tools']??null))foreach($inventory['equipped_tools'] as $slot=>$tool)if($tool===$itemId||(is_array($tool)&&($tool['item_id']??null)===$itemId)||in_array($tool,$removedInstances,true))unset($inventory['equipped_tools'][$slot]);
                            if(is_array($inventory['ledger']??null)){foreach($inventory['ledger'] as &$ledger)if(is_array($ledger)&&($ledger['resource']??null)===$itemId)$ledger['historical_item_reference']=true;unset($ledger);}
                        } else { $character['integrity_issues'][]=['code'=>'missing_item','item_id'=>$itemId,'field'=>$dep['field'],'detected_at'=>gmdate('c')]; }
                        unset($inventory,$character); $docs[$path]['revision']=max(1,(int)($docs[$path]['revision']??1))+1; $docs[$path]['updated_at']=gmdate('c');
                        continue;
                    }
                    $bucket=str_ends_with($dep['file'],'mining.json')?'resources':'entries';
                    if(!isset($docs[$path][$bucket][$id]))continue;
                    if($action==='delete_with_dependencies') unset($docs[$path][$bucket][$id]);
                    else { $docs[$path][$bucket][$id]['enabled']=false; $issues=$docs[$path][$bucket][$id]['integrity_issues']??[]; $issues[]=['code'=>'missing_item','item_id'=>$itemId,'field'=>$dep['field'],'detected_at'=>gmdate('c')]; $docs[$path][$bucket][$id]['integrity_issues']=$issues; }
                    if(isset($docs[$path]['revision'])&&is_int($docs[$path]['revision']))$docs[$path]['revision']++; $docs[$path]['updated_at']=gmdate('c');
                }
                unset($docs[$itemPath]['entries'][$itemId]);
            }
            if(isset($docs[$itemPath]['revision'])&&is_int($docs[$itemPath]['revision']))$docs[$itemPath]['revision']++;
            $docs[$itemPath]['updated_at']=gmdate('c');
            $backupDir=$this->root.'/storage/backups/content/deletions/'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(3));
            if(!mkdir($backupDir,0770,true)&&!is_dir($backupDir))throw new RuntimeException('Cannot create deletion backup directory.');
            foreach($files as $path){$raw=file_get_contents($path);$dest=$backupDir.'/'.str_replace(['/','\\'], '__',substr($path,strlen($this->root)+1));if(file_put_contents($dest,$raw,LOCK_EX)===false)throw new RuntimeException('Failed to back up '.basename($path));}
            $written=[];
            try {
                foreach($files as $path){$json=json_encode($docs[$path],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;$tmp=$path.'.'.bin2hex(random_bytes(5)).'.tmp';if(file_put_contents($tmp,$json,LOCK_EX)===false)throw new RuntimeException('Could not write '.basename($path));if(!rename($tmp,$path)){@unlink($tmp);throw new RuntimeException('Could not replace '.basename($path));}$written[]=$path;}
            } catch(\Throwable $e) {
                foreach($files as $path){$backup=$backupDir.'/'.str_replace(['/','\\'], '__',substr($path,strlen($this->root)+1));if(is_file($backup))@copy($backup,$path);} throw new RuntimeException('Deletion transaction failed; original files were restored. '.$e->getMessage(),0,$e);
            }
            return ['item_id'=>$itemId,'action'=>$action,'dependency_count'=>count($analysis['dependencies']),'affected_files'=>count($files),'backup_directory'=>str_replace($this->root.'/','',$backupDir),'status'=>$action==='disable_only'?'disabled':'deleted'];
        } finally {flock($lock,LOCK_UN);fclose($lock);flock($catalogLock,LOCK_UN);fclose($catalogLock);}
    }
}
