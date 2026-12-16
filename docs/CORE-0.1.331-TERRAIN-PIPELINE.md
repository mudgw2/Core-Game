# CORE 0.1.331 — Planetary terrain geometry pipeline

## Purpose

This patch moves the final GPU-geometry commit for the near-field land and water meshes into a dedicated `CoreTerrainSystem`. It is a substantive terrain-pipeline hardening step following the 0.1.330 scene-lifecycle foundation. It is not yet the complete Babylon.js environment rebuild.

## Changes

- Adds `player/terrain-system.js` and exposes `window.CORE_TERRAIN_SYSTEM`.
- Validates position, color, normal, and index buffer lengths and finite values before GPU upload.
- Rejects out-of-range triangle indices before mutating a mesh.
- Commits positions, colors, indices, and normals through one shared path.
- Rebuilds the mesh submesh, forces a world-matrix update, refreshes world-space bounds, and records committed geometry diagnostics in mesh metadata.
- Routes both near-field land and local water geometry through the shared commit path.
- Logs terrain vertex/triangle counts and world-space bounds as part of the existing terrain-build report.
- Adds regression coverage for the validation and integration contracts.

## Preserved behavior and data

- No PHP gameplay APIs, account data, character data, universe/world generation, or persistent JSON data are modified.
- Existing terrain generation, UWP interpretation, surface sampling, water clipping, material/shader behavior, and character support calculations remain in place.
- The existing GLB assets are untouched.

## Test procedure

1. Install the updated files and hard-refresh the browser.
2. Enter the mandatory regression target: Universe seed 1337 → Constellation 01 → System 01 → World 01-5.
3. Open the browser console and inspect `CORE_RENDER_DIAGNOSTICS()`.
4. Wait for `CORE planetary terrain mesh built.`. The report now includes `terrainGeometry` with vertex/triangle counts and world-space bounds.
5. Confirm there are no `Terrain geometry rejected` errors and that the terrain mesh is enabled, visible, and has non-zero bounds.
6. Walk, turn, jump, and orbit/zoom the camera; observe terrain continuity and avatar grounding.
7. Run `php tests/run.php`.

## Verification limits

Static source checks and the PHP regression suite can be run in this environment. A live browser/WebGL session, the target world, GPU rendering, visual terrain visibility, and avatar collision cannot be verified here. This patch improves validation and observability of the actual terrain commit path; it does not claim to solve the previously reported visual or movement defects.
