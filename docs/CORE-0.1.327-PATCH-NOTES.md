# CORE 0.1.327 — Planetary Render Diagnostics and Empty-Water Guard

## Baseline
Requires CORE 0.1.326. This patch is built from the uploaded 0.1.324 source archive plus the exact 0.1.326 updated files supplied in the conversation. It is not compatible with 0.1.323 or earlier.

## Changes

- Prevents Babylon.js from receiving an empty local-water position buffer when a local terrain patch contains no water polygons. The water mesh is disabled for that patch instead.
- Checks that generated local-water normals match the position buffer before enabling the water mesh.
- Adds terrain build counts for land positions, colours, normals, triangles, water vertices/indices and water enabled state.
- Adds bounded runtime capture for uncaught window errors, unhandled promise rejections, WebGL context loss/restoration, world-update frame failures and scene-render failures.
- Extends `window.CORE_RENDER_DIAGNOSTICS()` with terrain buffer counts, finite-position validation, material readiness, active mesh names and recent captured errors.
- Adds `window.CORE_RENDER_DIAGNOSTICS_EXPORT()` to download a single JSON diagnostic report from the browser.

## How to collect diagnostics

1. Apply the three updated files, preserving the directory paths.
2. Refresh CORE and open the existing regression target: Universe seed 1337 / Constellation 01 / System 01 / World 01-5. Do not regenerate it.
3. Wait until the terrain build and visibility audit messages have appeared, then reproduce the missing-ground problem.
4. Open the browser developer console and run:

   `CORE_RENDER_DIAGNOSTICS_EXPORT()`

5. Attach the downloaded `core-render-diagnostics-*.json` file. Also copy any new `CORE render diagnostic event.` and `BJS -` error messages if present.

The export includes current scene/camera/mesh state and the most recent 80 captured runtime errors. It does not upload data or write to CORE storage.

## Scope and safety

- Updated files only: `config/version.php`, `player/planetary-environment.js`, `player/world.js`.
- No world generation, terrain seed, player position, character, inventory, catalogue, account, or multiplayer persistence changes.
- No automatic install mechanism or CLI installer is included. Place the three files at their matching paths using the existing file-update workflow, then refresh the browser.

## Verification performed

- CORE automated QA: **293 PASS, 0 FAIL**. The 0.1.326 test runner was executed against the uploaded 0.1.324 source archive with the 0.1.326 files applied and the 0.1.327 changes overlaid.
- JavaScript syntax checks: `player/planetary-environment.js`, `player/world.js`.
- PHP syntax check: `config/version.php`.
- ZIP integrity and source-baseline SHA-256 checks.
- No live browser/WebGL verification was performed. This is a diagnostic patch, not a claim that the terrain visibility defect is fixed.
