<?php
declare(strict_types=1);
/** Explicit player API wrapper to start a persistent crafting job. */
$_SERVER['REQUEST_URI'] = '/api/characters/crafting-window/start';
require dirname(__DIR__) . '/public/index.php';
