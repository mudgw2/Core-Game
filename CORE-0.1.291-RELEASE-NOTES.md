# CORE 0.1.291 — Surface Vegetation Rendering Correction

## Changes
- Reworks cosmetic grass placement into a dense, deterministic 30 m local patch (up to 9,000 four-blade tufts for highly suitable worlds).
- Stores thin-instance translations relative to a local patch root instead of writing planet-scale absolute coordinates into every Float32 instance matrix. This preserves sub-metre grass geometry on Earth-sized worlds.
- Adds explicit source vertex colours for Babylon's vertex-colour/instance-colour material path.
- Rebuilds the grass patch around the player as they explore, with overlap and a refresh throttle; retries after an unsuccessful placement.
- Allows sparse hardy grass on mountain samples rather than rejecting all mountain candidates.
- Adds browser-console diagnostics reporting grass instance counts and surface-resource API node counts/errors.
- Explicitly enables surface resource cluster roots and marks tree/rock meshes non-pickable and active for rendering.

## Regression target
- Universe 1337 / Constellation 01 / System 01 / World 5 (World 01-5).
- The existing regression fixture still asserts World 01-5 is exotic, atmosphere 11, hydrographics 9, and produces deterministic woodland patches.
- No world regeneration or persistent world/character data changes are included.

## Files
- `player/world.js`
- `tests/run.php`
- `config/version.php`

## Validation
- `node --check player/world.js`: PASS.
- `php -l tests/run.php`: PASS.
- `php -l config/version.php`: PASS.
- Targeted source-contract checks: PASS.
- Full project PHP suite and live Babylon/WebGL browser rendering were not run in this environment. Console diagnostics are included to distinguish API node-generation failures from scene-rendering failures during World 01-5 browser QA.
