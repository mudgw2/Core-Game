<?php
declare(strict_types=1);
/** Explicit Workbench module-configuration impact-preview endpoint. */
$_SERVER['REQUEST_URI'] = '/api/universe/modules/preview';
require dirname(__DIR__) . '/public/index.php';
