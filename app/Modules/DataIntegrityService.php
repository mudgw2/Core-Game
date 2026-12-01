<?php
declare(strict_types=1);

namespace Core\Modules;

use RuntimeException;

/** Read-only, cross-module integrity audit. Findings never mutate game data. */
final class DataIntegrityService
{
    public function __construct(private string $root) { $this->root = rtrim($root, '/'); }

    public function run(): array
    {
        $findings = []; $checks = 0;
        $add = static function(string $severity,string $code,string $message,string $file,?string $record=null) use (&$findings): void {
            $findings[]=['severity'=>$severity,'code'=>$code,'message'=>$message,'file'=>$file,'record'=>$record];
        };
        $jsonFiles = [];
        foreach (['config/content','storage/data/universes','storage/data/characters','storage/data/universe-recipes','storage/data/universe_modules'] as $dir) {
            $path=$this->root.'/'.$dir;
            if (!is_dir($path)) { $add('warning','directory_missing','Expected data directory is missing.',$dir); continue; }
            $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path,\FilesystemIterator::SKIP_DOTS));
            foreach($it as $file) if($file->isFile() && str_ends_with(strtolower($file->getFilename()),'.json')) $jsonFiles[]=$file->getPathname();
        }
        $documents=[];
        foreach(array_unique($jsonFiles) as $path) {
            $checks++; $relative=ltrim(substr($path,strlen($this->root)),'/');
            try { $raw=file_get_contents($path); if($raw===false) throw new RuntimeException('File cannot be read.'); $doc=json_decode($raw,true,512,JSON_THROW_ON_ERROR); if(!is_array($doc)) throw new RuntimeException('JSON root must be an object.'); $documents[$relative]=$doc; }
            catch(\Throwable $e) { $add('error','invalid_json',$e->getMessage(),$relative); }
        }
        $items=$documents['config/content/items.json']['entries']??[];
        foreach(['recipes.json'=>'recipes','discoveries.json'=>'discoveries','ship-modules.json'=>'ship_modules'] as $file=>$kind) {
            $relative='config/content/'.$file; $entries=$documents[$relative]['entries']??[];
            if(!is_array($entries)) { $add('error','invalid_entries','Catalog entries must be an object.',$relative); continue; }
            foreach($entries as $id=>$entry) {
                if(!is_array($entry)) continue; $refs=[];
                if($kind==='recipes') { foreach(($entry['inputs']??[]) as $itemId=>$qty) $refs[]=is_array($qty)?(string)($qty['item_id']??$qty['resource']??''):(string)$itemId; $out=$entry['output']['resource']??$entry['output']['item_id']??null; if(is_string($out))$refs[]=$out; }
                if($kind==='discoveries' && is_string($entry['reward']['resource']??null))$refs[]=$entry['reward']['resource'];
                if($kind==='ship_modules') foreach(($entry['inputs']??[]) as $itemId=>$qty)$refs[]=is_array($qty)?(string)($qty['item_id']??$qty['resource']??''):(string)$itemId;
                foreach(array_unique($refs) as $ref) if(!isset($items[$ref])) { $checks++; $add(($entry['enabled']??true)===false?'warning':'error','dangling_item_reference',"{$kind} definition '{$id}' references missing item '{$ref}'.",$relative,(string)$id); }
            }
        }
        foreach($documents as $file=>$doc) {
            if(str_starts_with($file,'storage/data/universe-recipes/')) {
                foreach(($doc['entries']??[]) as $id=>$entry) if(is_array($entry)) {
                    $refs=[]; foreach(($entry['inputs']??[]) as $key=>$row)$refs[]=is_array($row)?($row['item_id']??$row['resource']??''):(string)$key;
                    foreach(($entry['outputs']??[]) as $row)if(is_array($row))$refs[]=$row['item_id']??$row['resource']??'';
                    if(is_string($entry['output']['resource']??null))$refs[]=$entry['output']['resource'];
                    foreach(($entry['required_tools']??[]) as $row)if(is_array($row))$refs[]=$row['item_id']??'';
                    foreach(array_filter(array_unique($refs)) as $ref) if(!isset($items[$ref])) { $checks++; $add(($entry['enabled']??true)===false?'warning':'error','dangling_item_reference',"Universe recipe '{$id}' references missing item '{$ref}'.",$file,(string)$id); }
                }
            }
        }
        foreach($documents as $file=>$character) if(str_starts_with($file,'storage/data/characters/')) {
            $inventory=$character['inventory']??[]; if(!is_array($inventory))continue;
            $knownIssues=is_array($character['integrity_issues']??null)&&$character['integrity_issues']!==[];
            foreach(array_keys($inventory['resources']??[]) as $itemId) if(!isset($items[$itemId])) { $checks++; $add($knownIssues?'warning':'error','orphaned_character_inventory',"Character inventory contains unknown item '{$itemId}'.",$file,(string)($character['id']??'')); }
            foreach(($inventory['resource_lots']??[]) as $lot) if(is_array($lot)) { $itemId=$lot['item_id']??$lot['resource_type']??null; if(is_string($itemId)&&!isset($items[$itemId])) { $checks++; $add($knownIssues?'warning':'error','orphaned_resource_lot',"Character resource lot references unknown item '{$itemId}'.",$file,(string)($character['id']??'')); } }
            foreach(($inventory['tools']??[]) as $tool) if(is_array($tool)&&is_string($tool['item_id']??null)&&!isset($items[$tool['item_id']])) { $checks++; $add($knownIssues?'warning':'error','orphaned_character_tool',"Character tool instance references unknown item '{$tool['item_id']}'.",$file,(string)($character['id']??'')); }
            foreach(($inventory['items']??[]) as $item) { $itemId=is_array($item)?($item['item_id']??null):(is_string($item)?$item:null); if(is_string($itemId)&&!isset($items[$itemId])) { $checks++; $add($knownIssues?'warning':'error','orphaned_character_item',"Character item instance references unknown item '{$itemId}'.",$file,(string)($character['id']??'')); } }
            foreach(($inventory['crafting_jobs']??[]) as $job) if(is_array($job)&&empty($job['collected_at'])&&($job['status']??'')!=='failed') foreach(($job['outputs']??[]) as $output) if(is_array($output)&&is_string($output['item_id']??null)&&!isset($items[$output['item_id']])) { $checks++; $add($knownIssues?'warning':'error','orphaned_crafting_output',"Uncollected crafting output references unknown item '{$output['item_id']}'.",$file,(string)($job['id']??$character['id']??'')); }
            foreach(($inventory['equipped_tools']??[]) as $slot=>$tool) { $itemId=is_array($tool)?($tool['item_id']??null):(is_string($tool)?$tool:null); if(is_string($itemId)&&!isset($items[$itemId])) { $checks++; $add($knownIssues?'warning':'error','orphaned_equipped_tool',"Equipped tool slot '{$slot}' references unknown item '{$itemId}'.",$file,(string)($character['id']??'')); } }
            $skills=$documents['config/content/skills.json']['entries']??[];
            foreach(array_keys($character['skills']['entries']??[]) as $skillId) if(!isset($skills[$skillId])) { $checks++; $add('warning','unknown_character_skill',"Character has progress for unknown skill '{$skillId}'.",$file,(string)($character['id']??'')); }
        }
        $miningFile='config/content/mining.json'; $mining=$documents[$miningFile]??[];
        foreach(($mining['resources']??[]) as $id=>$resource) if(is_array($resource)&&is_string($resource['item_id']??null)&&!isset($items[$resource['item_id']])) { $checks++; $add('error','dangling_mining_item',"Mining resource '{$id}' references missing item '{$resource['item_id']}'.",$miningFile,(string)$id); }
        $counts=['error'=>0,'warning'=>0,'info'=>0]; foreach($findings as $f)$counts[$f['severity']]++;
        return ['status'=>$counts['error']>0?'failed':($counts['warning']>0?'warning':'passed'),'checked_files'=>count($jsonFiles),'checks'=>$checks,'finding_count'=>count($findings),'counts'=>$counts,'findings'=>$findings,'generated_at'=>gmdate('c')];
    }
}
