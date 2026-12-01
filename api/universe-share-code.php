<?php
declare(strict_types=1);
/** Development-only Workbench share-code generation endpoint. */
$_SERVER['REQUEST_URI'] = '/api/universe/share-code';
require dirname(__DIR__) . '/public/index.php';
