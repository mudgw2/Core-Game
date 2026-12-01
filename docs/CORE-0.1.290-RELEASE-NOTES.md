# CORE 0.1.290 — Procedural Surface Grass

## Added
- Added cosmetic procedural grass for environmentally suitable solid worlds.
- Grass uses Babylon.js thin instances: one shared three-blade tuft mesh with per-instance transforms and color variation, rather than thousands of independent meshes.
- Placement is deterministic from the world terrain seed (falling back to the stable world seed/ID).
- Grass candidates are projected through the planetary environment's surface movement function and sampled against the same terrain field used by movement.
- Water and mountain samples are rejected; grass is placed only on plains and hills.
- Atmosphere and hydrographics determine eligibility and density. Suitable exotic worlds are supported; asteroids, gas/ice giants, barren, airless, vacuum, and lava classifications are excluded.
- Grass rendering is cosmetic and does not alter world data, character data, resource nodes, or harvesting persistence.

## Compatibility
- No database/catalog migration.
- No changes to generated woodland patches, trees, stone outcrops, harvesting, or depletion persistence.
- No world regeneration required.
- Existing persistent world and character state is untouched.

## Required regression target
- Universe 1337 / Constellation 01 / System 01 / World 01-5.
- The fixture remains `exotic`, atmosphere 11, hydrographics 9 and must qualify for grass.
