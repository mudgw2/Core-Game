<?php
declare(strict_types=1);
/** Explicit Workbench module-configuration read endpoint. */
$_SERVER['REQUEST_URI'] = '/api/universe/modules';
require dirname(__DIR__) . '/public/index.php';
