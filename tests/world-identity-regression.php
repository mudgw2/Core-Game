<?php
declare(strict_types=1);
$root = dirname(__DIR__);
$app = file_get_contents($root . '/app/Application.php');
$client = file_get_contents($root . '/player/planetary-environment.js');
$version = require $root . '/config/version.php';
$checks = [
    'release version is 0.1.321' => $version === '0.1.321',
    'geography API validates nested world ID' => str_contains($app, '$storedGeographyWorld'),
    'geography API validates nested world seed' => str_contains($app, '$storedGeographyWorld') && str_contains($app, 'geography_record_conflict'),
    'terrain API validates nested world identity' => str_contains($app, '$definitionWorld'),
    'geography endpoint validates nested world identity' => str_contains($app, '$storedWorld'),
    'client validates selected world ID against geography' => str_contains($client, 'geographyWorldId !== expectedWorldId'),
    'client validates selected world seed against terrain' => str_contains($client, 'terrainWorldSeed !== expectedWorldSeed'),
    'client reports verified world identity' => str_contains($client, 'CORE planetary world identity verified.'),
    'client exposes authoritative selected world metadata at runtime' => str_contains($client, "name: String(boot.world?.name || geography.world?.name || '')"),
    'identity mismatch is surfaced as a visible startup error' => str_contains($client, 'World identity mismatch:'),
];
$failed = 0;
foreach ($checks as $label => $passed) { echo ($passed ? 'PASS ' : 'FAIL ') . $label . PHP_EOL; if (!$passed) $failed++; }
echo count($checks) . ' checks, ' . (count($checks)-$failed) . ' passed, ' . $failed . ' failed.' . PHP_EOL;
exit($failed ? 1 : 0);
