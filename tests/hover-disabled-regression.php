<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$systemView = (string)file_get_contents($root . '/player/system-view.js');
$astronomical = (string)file_get_contents($root . '/player/astronomical-environment.js');
$checks = [
    'System view no longer performs pointer-move picking' => !str_contains($systemView, 'PointerEventTypes.POINTERMOVE'),
    'System view retains click-to-select world picking' => str_contains($systemView, 'PointerEventTypes.POINTERPICK') && str_contains($systemView, 'selectWorld(world)'),
    'System view hover label is hidden by default' => str_contains($systemView, "hoverLabel?.classList.add('hidden')"),
    'Astronomical scene no longer performs pointer-move picking' => !str_contains($astronomical, 'PointerEventTypes.POINTERMOVE'),
    'Stale celestial hover tooltip is removed' => str_contains($astronomical, "staleCelestialTooltip?.remove()"),
];
$failed = 0;
foreach ($checks as $name => $passed) {
    echo ($passed ? 'PASS' : 'FAIL') . ' — ' . $name . PHP_EOL;
    if (!$passed) $failed++;
}
echo count($checks) . ' checks, ' . $failed . ' failures.' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
