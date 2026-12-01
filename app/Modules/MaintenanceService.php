<?php
declare(strict_types=1);

namespace Core\Modules;

use RuntimeException;

/** Runs read-only integrity QA and persists timestamped maintenance reports. */
final class MaintenanceService
{
    public function __construct(private string $root, private array $config=[]) { $this->root=rtrim($root,'/'); }

    public function run(bool $manual=false): array
    {
        $logDir=$this->root.'/storage/logs/maintenance';
        if(!is_dir($logDir)&&!@mkdir($logDir,0770,true)&&!is_dir($logDir))throw new RuntimeException('Cannot create maintenance log directory.');
        $lock=fopen($logDir.'/.maintenance.lock','c+'); if(!$lock)throw new RuntimeException('Cannot open maintenance lock.');
        try {
            if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Maintenance is already running.');
            $startedAt=microtime(true); $started=gmdate('c'); $audit=(new DataIntegrityService($this->root))->run();
            $report=['service'=>'CORE Daily Maintenance','manual'=>$manual,'started_at'=>$started,'completed_at'=>gmdate('c'),'duration_seconds'=>round(microtime(true)-$startedAt,3),'overall_status'=>$audit['status'],'qa'=>$audit,'repairs_performed'=>0,'repair_policy'=>'read_only'];
            $date=gmdate('Y-m-d'); $json=json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
            $daily=$logDir.'/'.$date.'.json'; $latest=$logDir.'/latest.json';
            foreach([$daily,$latest] as $path) { $tmp=$path.'.'.bin2hex(random_bytes(4)).'.tmp'; if(file_put_contents($tmp,$json,LOCK_EX)===false||!rename($tmp,$path)){@unlink($tmp);throw new RuntimeException('Could not persist maintenance report.');} }
            $summary=sprintf("%s | %s | files=%d checks=%d errors=%d warnings=%d\n",$report['completed_at'],$report['overall_status'],$audit['checked_files'],$audit['checks'],$audit['counts']['error'],$audit['counts']['warning']);
            file_put_contents($logDir.'/maintenance.log',$summary,FILE_APPEND|LOCK_EX);
            return $report;
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }

    public function latest(): ?array { $path=$this->root.'/storage/logs/maintenance/latest.json'; if(!is_file($path))return null; $data=json_decode((string)file_get_contents($path),true); return is_array($data)?$data:null; }

    /** Daily gate for a cron invocation. Returns null when not due or already run today. */
    public function runIfDue(): ?array
    {
        if(($this->config['enabled']??true)!==true)return null;
        $timezone=(string)($this->config['timezone']??'UTC'); try{$tz=new \DateTimeZone($timezone);}catch(\Throwable){$tz=new \DateTimeZone('UTC');}
        $now=new \DateTimeImmutable('now',$tz); $target=(string)($this->config['daily_time']??'03:00');
        if(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$target))$target='03:00';
        if($now->format('H:i')<$target)return null;
        $date=$now->format('Y-m-d'); $marker=$this->root.'/storage/logs/maintenance/last-run-date.txt';
        if(is_file($marker)&&trim((string)file_get_contents($marker))===$date)return null;
        $report=$this->run(false); file_put_contents($marker,$date,LOCK_EX); return $report;
    }
}
