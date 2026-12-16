# CORE 0.1.293 QA Report

## Terrain regression target

Universe **1337** → Constellation **01** → System **01** → World **01-5** (`wld_ba73d5460bd35b120ff7`). The supplied project snapshot identifies this as a size-8 world with hydrographics 9 and a saved terrain definition whose `spawn_land` is null.

## Targeted runtime sampler validation

Loaded the exact saved World 01-5 geography and terrain JSON into the updated `planetary-environment.js` using a Node Babylon-vector test harness. The harness exercised the real client `load()` and `sampleAtCoordinates()` functions; it did not write to storage.

- Deterministic runtime island derived at the primary settlement: latitude **73.125°**, longitude **-153°**, radius **420 km**.
- Sampled a local area of approximately 10 km around spawn: **399 land samples, 0 water samples**.
- Sampled elevation range in that area: **2,150–2,465 m**, approximately **314 m of relief**.
- A broader approximately 60 km sample contained both plains and hills, with approximately **1,688 m** total elevation range.
- The same effective land mask is now used by local terrain clipping and both ocean clipping paths, preventing the ocean mesh from covering the derived island.

This validates the deterministic terrain sampler and land/ocean classification for the exact regression world's saved data. It does **not** constitute live Babylon/WebGL browser rendering on the user's server.

## Automated validation

- `node --check player/planetary-environment.js` — PASS.
- `php -l tests/run.php` — PASS.
- `php -l config/version.php` — PASS.
- Targeted terrain source-contract tests — PASS, including shared land-mask use, high-hydrographics fallback, outward mesh winding, and mesh diagnostics.
- Full reconstructed CORE test suite — **274 PASS, 8 FAIL**.

The eight full-suite failures are inherited from the incomplete reconstructed source snapshot: later inventory stacking and Skills management files are absent; the Smithing icon assertion and resource rarity diagnostics do not match the available snapshot; and two 0.1.287 resource migration checks encounter malformed/missing migration content. They are not represented as passing. The project archive available for reconstruction is older than the user's installed project and does not contain all intervening incremental patches.

## Not performed

- No live Apache/API request against the user's server.
- No live Babylon/WebGL browser render or FPS measurement.
- No writes to World 01-5 or any persistent storage.
- No world regeneration.

The browser console will now report `CORE high-hydrographics starter island derived.` and, after the local mesh finishes building, `CORE planetary terrain mesh built.` with actual mesh counts and elevation range. These logs help distinguish generation/mesh construction from any remaining rendering issue.
