<?php
declare(strict_types=1);
$_SERVER['REQUEST_URI'] = '/api/content/item-asset' . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
require dirname(__DIR__) . '/public/index.php';
