<?php
declare(strict_types=1);
$root = dirname(__DIR__);
define('CORE_ROOT', $root);
$GLOBALS['CORE_EXECUTION_STAGE'] = 'diagnostics_self_test_bootstrap';
require $root . '/bootstrap.php';
use Core\Core\Logger;
use Core\Http\PlayerApiSecurity;
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); header('Allow: POST'); echo json_encode(['ok'=>false,'error'=>['code'=>'method_not_allowed']]); exit; }
$GLOBALS['CORE_EXECUTION_STAGE'] = 'diagnostics_self_test_auth';
PlayerApiSecurity::startSession();
if (PlayerApiSecurity::currentUserId() === null) { http_response_code(401); echo json_encode(['ok'=>false,'error'=>['code'=>'authentication_required']]); exit; }
$expected=(string)($_SESSION['core_csrf']??''); $provided=(string)($_SERVER['HTTP_X_CORE_CSRF']??'');
if ($expected==='' || $provided==='' || !hash_equals($expected,$provided)) { http_response_code(403); echo json_encode(['ok'=>false,'error'=>['code'=>'csrf_validation_failed']]); exit; }
$GLOBALS['CORE_EXECUTION_STAGE'] = 'diagnostics_self_test';
$result=Logger::selfTest();
Logger::warning('Diagnostic self-test completed',['self_test_id'=>$result['test_id'],'passed'=>$result['ok'],'channels'=>$result['channels']]);
http_response_code($result['ok']?200:503);
echo json_encode(['ok'=>$result['ok'],'diagnostics'=>$result,'request_id'=>CORE_REQUEST_ID],JSON_UNESCAPED_SLASHES);
