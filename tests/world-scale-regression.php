<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$world = file_get_contents($root . '/player/world.js');
$environment = file_get_contents($root . '/player/planetary-environment.js');
$checks = [
    'local avatar is 1.8 m in kilometre world units' => str_contains($world, 'const scale = 0.0018 / height;'),
    'fallback avatar capsule uses kilometre dimensions' => str_contains($world, "height: 0.00145, radius: 0.0003"),
    'fallback avatar head uses kilometre dimensions' => str_contains($world, 'diameter: 0.00042'),
    'remote avatar uses kilometre dimensions' => str_contains($world, "height: 0.00145, radius: 0.0003, tessellation: 10"),
    'camera follow offset is metre-scale' => str_contains($world, 'surfaceUp.scale(0.0032).add(backward.scale(0.0068))'),
    'camera target offset is metre-scale' => str_contains($world, 'previousNormal.scale(0.0012)') && str_contains($world, 'movedNormal.scale(0.0012)'),
    'first-person eye and camera offsets are metre-scale' => str_contains($world, 'surfaceNormal.scale(0.00162)') && str_contains($world, 'lookDirection.scale(0.00025)'),
    'camera orbit limits are metre-scale' => str_contains($world, 'camera.upperRadiusLimit = 0.024;') && str_contains($world, 'camera.lowerRadiusLimit = cameraMode === \'close\' ? 0.00028 : 0.0008;'),
    'near clip plane supports close camera' => str_contains($world, 'camera.minZ = 0.00005;'),
    'camera terrain clearance is metre-scale' => str_contains($world, 'cameraTerrain.elevation + 0.002') && str_contains($world, 'terrain.elevation + 0.002'),
    'jump physics are kilometre-based' => str_contains($world, 'const jumpImpulse = 0.0072;') && str_contains($world, 'const gravityAcceleration = 0.018;'),
    'jump state threshold is metre-scale' => str_contains($world, 'jumpHeight > .00002') && str_contains($world, 'jumpHeight = .00001;'),
    'avatar active-list diagnostic uses actual mesh identities by name' => str_contains($world, 'avatarMeshes.filter(mesh => activeMeshNames.includes(mesh.name))'),
    'support offset matches rendered terrain datum' => str_contains($environment, 'SURFACE_SUPPORT_OFFSET_KM = 0.025;'),
    'version is 0.1.319' => (require $root . '/config/version.php') === '0.1.319',
];
$failed = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS: " : "FAIL: ") . $label . PHP_EOL;
    if (!$passed) $failed++;
}
echo count($checks) . " checks, " . (count($checks) - $failed) . " passed, {$failed} failed." . PHP_EOL;
exit($failed === 0 ? 0 : 1);
