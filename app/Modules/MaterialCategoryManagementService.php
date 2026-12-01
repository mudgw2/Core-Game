<?php
declare(strict_types=1);
namespace Core\Modules;

use RuntimeException;

/** Revision-checked editor for reusable material groupings. */
final class MaterialCategoryManagementService
{
    public function __construct(private string $path, private string $backupDir, private ?string $recipeDir = null) {}
    public function load(): array
    {
        $raw=@file_get_contents($this->path); if($raw===false) throw new RuntimeException('Material categories could not be loaded.');
        $doc=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($doc)||($doc['schema_version']??null)!==1||!is_array($doc['entries']??null)) throw new RuntimeException('Material category definitions are invalid.');
        return $doc;
    }
    public function save(int $expectedRevision,array $entries): array
    {
        if($expectedRevision<1||count($entries)>500) throw new RuntimeException('Material category revision or entry count is invalid.');
        foreach($entries as $id=>$entry){if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_]{1,63}$/',$id)||!is_array($entry)||!is_string($entry['label']??null)||trim($entry['label'])===''||strlen($entry['label'])>100||!is_string($entry['description']??'')||strlen((string)($entry['description']??''))>1000)throw new RuntimeException('Each material category needs a valid ID, display name, and description.');}
        $itemsPath=dirname($this->path).'/items.json';
        if(is_file($itemsPath)){ $itemsDoc=json_decode((string)file_get_contents($itemsPath),true,512,JSON_THROW_ON_ERROR); foreach(($itemsDoc['entries']??[]) as $itemId=>$item) if(is_array($item)&&isset($item['material_category_id'])&&!isset($entries[$item['material_category_id']])) throw new RuntimeException('Cannot delete material category ' . $item['material_category_id'] . ': item ' . $itemId . ' is still assigned to it. Reassign that item first.'); }
        if($this->recipeDir!==null&&is_dir($this->recipeDir)){foreach(glob(rtrim($this->recipeDir,'/').'/*.json')?:[] as $recipeFile){$recipeDoc=json_decode((string)file_get_contents($recipeFile),true,512,JSON_THROW_ON_ERROR);foreach(($recipeDoc['entries']??[]) as $recipeId=>$recipe)foreach(($recipe['inputs']??[]) as $row)if(is_array($row)&&isset($row['material_category_id'])&&!isset($entries[$row['material_category_id']]))throw new RuntimeException('Cannot delete material category '.$row['material_category_id'].': recipe '.$recipeId.' still uses it. Update the recipe first.');}}
        $dir=dirname($this->path); if(!is_dir($dir)||!is_writable($dir)) throw new RuntimeException('Material category storage is not writable.');
        $lock=fopen($this->path.'.lock','c+'); if(!$lock)throw new RuntimeException('Could not lock material categories.');
        try{if(!flock($lock,LOCK_EX))throw new RuntimeException('Could not lock material categories.');$current=$this->load();$rev=(int)($current['revision']??1);if($rev!==$expectedRevision)throw new RuntimeException('Material category revision conflict. Reload before saving.');
            if(!is_dir($this->backupDir)&&!mkdir($this->backupDir,0770,true)&&!is_dir($this->backupDir))throw new RuntimeException('Could not create material category backups.');
            $bytes=file_get_contents($this->path);$backup=$this->backupDir.'/material-categories_r'.$rev.'_'.gmdate('Ymd_His').'.json';if(file_put_contents($backup,$bytes,LOCK_EX)===false||hash_file('sha256',$backup)!==hash('sha256',$bytes))throw new RuntimeException('Material category backup verification failed.');
            $doc=['schema_version'=>1,'content_version'=>'0.1.257','revision'=>$rev+1,'updated_at'=>gmdate('c'),'entries'=>$entries];$tmp=$this->path.'.'.bin2hex(random_bytes(6)).'.tmp';file_put_contents($tmp,json_encode($doc,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL,LOCK_EX);if(!rename($tmp,$this->path)){@unlink($tmp);throw new RuntimeException('Could not save material categories.');}return ['revision'=>$doc['revision'],'entry_count'=>count($entries),'backup_file'=>basename($backup)];
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
}
