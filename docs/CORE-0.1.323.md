# CORE 0.1.323 — Disable unreliable hover interactions

## Changes
- Disabled pointer-move picking and hover highlighting in System View.
- Retained click-to-select for planets and moons in System View.
- Removed the astronomical-scene celestial hover tooltip and removes any stale tooltip element when the scene initializes.
- Updated regression tests to require hover to remain disabled while preserving click selection.

## Scope and safety
- No terrain generation, terrain materials, avatar movement, camera, world records, universe records, characters, inventories, item catalogs, recipes, or account data are changed.
- This is an interaction-stability patch. It does not claim to improve the 3D terrain's appearance.
- A full-project timestamped ZIP snapshot and a code rollback copy are created automatically by the installer before live files are changed.

## Verification
- `php tests/run.php`: 292 passed, 0 failed (against the combined 0.1.322 baseline plus this patch).
- `php tests/hover-disabled-regression.php`: 5 checks passed.
- JavaScript syntax checks passed for both changed browser files.
- Browser visual verification remains outstanding.
