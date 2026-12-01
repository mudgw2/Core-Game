#!/usr/bin/env php
<?php
declare(strict_types=1);
$root=dirname(__DIR__); define('CORE_ROOT',$root); require $root.'/bootstrap.php';
$config=require $root.'/config/app.php';
$service=new \Core\Modules\MaintenanceService($root,$config['maintenance']??[]);
try {
    $force=in_array('--force', $argv, true);
    $report=$force?$service->run(true):$service->runIfDue();
    if($report===null){fwrite(STDOUT,"CORE maintenance: not due or already completed today.\n");exit(0);}
    fwrite(STDOUT,json_encode(['status'=>$report['overall_status'],'report'=>$root.'/storage/logs/maintenance/latest.json','findings'=>$report['qa']['finding_count']],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");
    exit($report['overall_status']==='failed'?2:0);
} catch(Throwable $e){fwrite(STDERR,'CORE maintenance failed: '.$e->getMessage()."\n");exit(1);}
