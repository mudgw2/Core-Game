<?php
declare(strict_types=1);

if (!defined('CORE_REQUEST_ID')) define('CORE_REQUEST_ID', bin2hex(random_bytes(8)));
spl_autoload_register(static function (string $class): void {
    $prefix = 'Core\\';
    if (!str_starts_with($class, $prefix)) return;
    $relative = substr($class, strlen($prefix));
    $file = CORE_ROOT . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) require $file;
});
$configFile = CORE_ROOT . '/config/app.php';
$config = is_file($configFile) ? require $configFile : [];
\Core\Core\Logger::configure((string)($config['logging']['path'] ?? CORE_ROOT . '/storage/logs/core.log'), (string)($config['app']['environment'] ?? 'production'));
if (!headers_sent()) header('X-CORE-Request-ID: ' . CORE_REQUEST_ID);
date_default_timezone_set((string)($config['app']['timezone'] ?? 'UTC'));
if (($config['app']['environment'] ?? 'production') !== 'development') { ini_set('display_errors','0'); ini_set('log_errors','0'); }
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    \Core\Core\Logger::error('PHP runtime error', ['severity'=>$severity,'php_message'=>$message,'file'=>$file,'line'=>$line,'execution_stage'=>$GLOBALS['CORE_EXECUTION_STAGE'] ?? 'runtime']);
    return true;
});
set_exception_handler(static function (\Throwable $exception): void {
    \Core\Core\Logger::exception('Uncaught exception', $exception, ['execution_stage'=>$GLOBALS['CORE_EXECUTION_STAGE'] ?? 'runtime']);
    if (headers_sent()) return;
    http_response_code(500); $accept=strtolower((string)($_SERVER['HTTP_ACCEPT']??''));
    if (str_contains($accept,'application/json') || str_contains((string)($_SERVER['REQUEST_URI']??''),'/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>false,'error'=>['code'=>'internal_error','message'=>'An unexpected server error occurred.','request_id'=>CORE_REQUEST_ID]],JSON_UNESCAPED_SLASHES);
    } else { header('Content-Type: text/plain; charset=utf-8'); echo 'An unexpected server error occurred. Reference: '.CORE_REQUEST_ID; }
});
register_shutdown_function(static function (): void {
    $last=error_get_last();
    if ($last && in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR],true)) {
        \Core\Core\Logger::critical('Fatal PHP error',['severity'=>$last['type'],'php_message'=>$last['message'],'file'=>$last['file'],'line'=>$last['line'],'execution_stage'=>$GLOBALS['CORE_EXECUTION_STAGE']??'shutdown']);
    }
});
