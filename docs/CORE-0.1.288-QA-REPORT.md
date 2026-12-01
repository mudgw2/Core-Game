# CORE 0.1.288 QA Report

## Change under test
Surface scenery initialization was moved into normal world entry. The client now calls the existing authenticated `mining-deposits.php` status endpoint after the player spawn and passes returned `surface_nodes` to the existing Babylon.js renderer. Opening Survey continues to refresh the same status and visual state.

## Automated results
- PHP test suite: **280 PASS, 0 FAIL**
- JavaScript syntax (`node --check player/world.js`): PASS
- PHP syntax (`php -l config/version.php`, `php -l tests/run.php`): PASS
- Updated-files ZIP integrity: PASS

## Scope and limitations
- No universe, world, character, inventory, mining, or content JSON data was modified.
- No world regeneration or migration is required.
- Tests verify that surface scenery initialization is invoked during world startup and that the existing deterministic surface-node generation and persistence tests still pass.
- Automated tests do not execute a live Babylon.js browser scene and do not verify the current live profile of World 5 in Universe 1337 / Constellation 01 / System 01. That exact world remains the required live regression target after installation.
