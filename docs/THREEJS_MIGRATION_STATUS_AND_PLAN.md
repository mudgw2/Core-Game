# Three.js Migration: Current State and Completion Plan

**Repository:** `mudgw2/Core-Game`  
**Branch:** `feature/threejs-renderer-rebuild-2026-12-20`  
**Reviewed against:** `4731e01404c33736ecc1a20a3a9171aaf6cce352`  
**Application version:** `0.1.370`  
**Status:** Three.js is the active renderer across the migrated game surfaces. The source migration is substantially advanced, but browser/gameplay acceptance and the final repository-wide dependency audit are not complete.

> This document replaces the stale migration narrative that described the pre-cutover Babylon runtime as still active. Historical notes below describe completed source changes, not the current architecture.

## 1. Current architecture and verified source state

### Rendering entry points

| Area | Current state |
|---|---|
| Planetary gameplay page | `player/world.php` loads the local Three.js renderer/runtime modules and does not load Babylon. |
| Gameplay controller | `player/world.js` has a single Three.js startup route. The old unreachable Babylon startup/render loop and Babylon vector/camera compatibility helpers have been removed. |
| Three.js renderer | `player/three-renderer.js` owns the local Three.js r170 renderer lifecycle, resize/context handling, and render scheduling. |
| World composition | `player/three-world-runtime.js` composes the Three.js scene, camera, planetary environment, astronomy, and frame updates. Water and astronomy updates are owned by this runtime; do not duplicate them in the gameplay tick. |
| Terrain | `player/terrain-system.js` commits validated Three.js BufferGeometry; the former Babylon mesh-commit path is removed. |
| Planetary environment | `player/planetary-environment.js` uses Three.js for planetary/local terrain and water rendering. The Babylon rendering fallback was removed. |
| Astronomy | `player/astronomical-environment.js` is Three.js-only for scene creation, celestial visuals, updates, diagnostics, developer controls, and disposal. |
| Local and remote avatars | Gameplay character loading, animation, remote avatar presentation/interpolation, nameplates, and cleanup use Three.js. |
| Universe/constellation map | `player/player.js` is migrated to Three.js, including labels, map objects, route lines, picking, camera orbit/pan/zoom, and selection. |
| Star-system viewer | `player/system-view.js` is migrated to Three.js for stars, planets, moons, orbital paths, labels, selection, and UWP inspection. |
| Character creation and roster previews | `player/character-preview.js` and `player/character-roster-preview.js` use the local Three.js renderer and GLTFLoader. |

### Removed obsolete Babylon implementation

The following obsolete code has been removed from the active branch:

- The unreachable Babylon world startup and render loop.
- Babylon-only avatar, animation, camera/vector, terrain-commit, planetary-rendering, and astronomy fallback implementations described in the migration commits.
- Unreferenced Babylon renderer wrappers `player/core-renderer.js` and `player/core-scene.js`.
- The obsolete Babylon CDN troubleshooting snippet `player/BABYLON-LOAD-FIX.php-snippet`.
- Babylon script dependencies from migrated world, map, system-viewer, character-creation, and roster-preview entry points.

The current active rendering design is Three.js. This does **not** mean that every tracked file has been audited and every textual Babylon reference has been removed. A complete repository-wide search and classification remains an explicit release task.

## 2. Dependencies and multiplayer boundary

### Three.js

- Pinned local dependency: `assets/vendor/three/0.170.0/`.
- The page import map resolves the `three` module locally.
- GLTF loading uses the locally vendored Three.js loader.
- Do not add remote JavaScript dependencies.

### Colyseus

- The existing Colyseus multiplayer service and wire contract are preserved.
- Room names, authentication flow, message names, payload fields, sequencing, send cadence, and server-authoritative movement behavior must not be changed as a side effect of renderer work.
- `player/world.php` currently loads the browser SDK from the pinned CDN URL `https://unpkg.com/colyseus.js@0.16.22/dist/colyseus.js`.
- The repository inventory did not find a vendored browser SDK matching that client build. The multiplayer server's npm dependencies are not a substitute for the browser client bundle.
- Localizing the browser SDK remains desirable, but it must be done by obtaining and verifying the exact compatible 0.16.22 browser distribution, checking its license/package provenance, and exercising connection/authentication/room behavior before changing the page. Do not silently swap to a different SDK version.

## 3. Preserved game and data contracts

Renderer migration must not change:

- Universe → constellation → system → world hierarchy or ownership.
- Stable IDs, coordinates, deterministic seeds, generated system/world records, UWP, geography, terrain rules, spawn selection, or terrain revisions.
- JSON persistence formats, revision/event/lock semantics, API routes, or PHP MVC/OOP boundaries.
- Simulation clock behavior and the existing clock/network interfaces.
- Colyseus authentication, rooms, messages, payloads, sequencing, or server authority.

Simulation and persisted game data remain authoritative. Three.js objects are presentation objects and must not become the source of truth for domain state.

## 4. Remaining work — ordered completion gates

The following gates distinguish source migration from an accepted playable release. Continue implementation without reopening already completed migration work unless testing identifies a regression.

### Gate A — Repository-wide Babylon dependency audit

1. Search all tracked production files, including PHP templates, JavaScript, CSS, build/deployment files, and tests.
2. Classify each match as executable dependency, stale comment/documentation, historical backup, test fixture, or unrelated text.
3. For every production entry point, verify that no Babylon CDN script, loader, global, or fallback is required.
4. Remove only confirmed dead production dependencies; preserve historical records where removal would destroy useful migration history.
5. Add a repeatable static release check for Babylon script/global usage in production entry points.

**Acceptance:** a documented inventory with no unexplained production dependency on Babylon. Documentation may discuss Babylon historically.

### Gate B — Runtime integration and defect correction

Validate the current Three.js paths in the actual application:

- World boot and correct saved universe/system/world identity.
- Planet shell, terrain patch, terrain normals/colors, water, sky, sun, moons, and lighting.
- Spawn placement, surface sampling, movement, turning, jumping, gravity/surface following, and camera behavior.
- Character GLB loading, fallback behavior, appearance, animation transitions, and resource disposal.
- Resource nodes, vegetation, picking/interactions, inventory previews, HUD, and world overlays.
- Universe/constellation map navigation and star-system selection.
- Resize, device pixel ratio, WebGL context loss/error handling, repeated entry/exit, and cleanup.

Record browser console/network failures and correct actual defects. Static syntax checks alone do not pass this gate.

**Acceptance:** the application renders the expected 3D environment and the migrated gameplay/navigation features operate without Babylon.

### Gate C — Multiplayer regression

- Test two authenticated clients in the same supported room.
- Verify join, initial state, movement updates, remote interpolation/orientation, leave, reconnect, and cleanup.
- Confirm the browser SDK version and server compatibility.
- Verify that no protocol or server-authority changes were introduced.

**Acceptance:** multiplayer behavior remains compatible with the existing server and wire protocol.

### Gate D — Dependency and release cleanup

- Decide and implement the verified local Colyseus browser SDK distribution, or explicitly document why the pinned CDN dependency remains.
- Verify all production JavaScript dependencies are local except documented, approved external services.
- Run PHP and JavaScript syntax checks, static dependency checks, and the available automated tests.
- Update this document with exact test results and any remaining limitations.

**Acceptance:** no unexplained external runtime dependency, no production Babylon requirement, and a reproducible release verification record.

## 5. Verification status (do not overstate)

| Check | Status |
|---|---|
| Three.js active world startup path in source | Verified in source |
| Babylon world startup/render-loop removal | Verified in source |
| Three.js terrain and planetary rendering paths | Verified in source |
| Three.js astronomy path | Verified in source |
| Three.js gameplay avatar and multiplayer presentation paths | Verified in source |
| Three.js universe/constellation map and system viewer | Verified in source |
| Three.js character creation and roster previews | Verified in source |
| Obsolete Babylon wrapper removal | Verified in source |
| Full 1,132-file repository Babylon classification | Not completed |
| Browser visual verification of the generated 3D world | Not performed |
| End-to-end movement/camera/interactions regression | Not performed |
| Two-client Colyseus regression | Not performed |
| Exact browser SDK local-vendoring compatibility test | Not performed |
| Full release acceptance | Not passed |

**Important:** source-level migration is not proof that the deployed browser currently displays a correct playable world. No browser visual test has been performed in this workstream; do not claim otherwise.

## 6. Implementation and delivery rules

- Continue with substantial, coordinated code changes rather than isolated cosmetic patches.
- Do not create empty placeholder modules merely to match a proposed architecture.
- Preserve the existing PHP MVC/OOP and JSON flat-file design.
- Keep CSS separate from PHP/JS where the existing structure does so.
- Keep Three.js local and version-pinned.
- Do not change Colyseus contracts.
- Do not claim Babylon is fully removed until Gate A is complete and all production entry points have been verified.
- Do not claim the game is playable or visually validated until Gates B and C have actually been tested.
- Every patch must report the commit, changed files, checks actually run, and the next concrete acceptance gate.

## 7. Migration history (source milestones)

| Version / milestone | Completed source change |
|---|---|
| 0.1.350 | Three.js planetary world page cutover; initial active Three.js world runtime. |
| 0.1.351 | Three.js star-system viewer. |
| 0.1.352 | Three.js universe/constellation map foundation. |
| 0.1.355–0.1.361 | Astronomy orbit/developer-control fixes, Three.js scenery/vegetation, camera basis correction, and scenery resource lifecycle improvements. |
| 0.1.362 | Removed unreachable Babylon world startup and render loop. |
| 0.1.363 | Removed dormant Babylon scene and foliage renderers. |
| 0.1.364–0.1.365 | Three.js-only avatar/multiplayer helpers and gameplay camera/vector helpers. |
| 0.1.366 | Removed Babylon terrain mesh-commit compatibility. |
| 0.1.367 | Removed Babylon planetary rendering fallback. |
| 0.1.368 | Removed Babylon astronomy implementation. |
| 0.1.369 | Migrated character creation and roster previews to Three.js. |
| 0.1.370 | Removed obsolete Babylon wrappers and migrated diagnostics to Three.js. |

## Current overall status

**Active renderer:** Three.js across the migrated gameplay, navigation, system-viewer, and character-preview entry points.  
**Babylon removal:** substantial source removal completed; repository-wide production dependency audit remains.  
**3D environment:** active Three.js implementation is present in source; deployed browser rendering and playable behavior have not yet been verified.  
**Multiplayer:** existing Colyseus contract is preserved in source; end-to-end regression remains.  
**Next implementation target:** finish the repository-wide Babylon audit and add a repeatable static dependency check, then run browser world/gameplay and multiplayer regression rather than adding another unverified renderer subsystem.
