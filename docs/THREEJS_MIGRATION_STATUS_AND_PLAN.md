# Three.js Migration: Current State and Replacement Plan

**Repository:** `mudgw2/Core-Game`  
**Working branch:** `feature/threejs-renderer-rebuild-2026-12-20`  
**Status reviewed:** 2026-12-20  
**Decision:** Treat the existing work as a partial migration prototype. Do not remove Babylon.js or switch the live runtime until the replacement passes the acceptance gates below.

## Update — 2026-12-21: planetary world runtime cutover

The active planetary world page has now been switched to the Three.js runtime on the working branch.

Verified source changes:
- `player/world.php` no longer loads Babylon.js, Babylon loaders, or the Babylon `core-renderer.js` wrapper. It loads the local Three.js renderer and world-runtime modules instead.
- `player/world.js` now enters a Three.js startup path before the legacy Babylon startup path. The active path loads the existing deterministic planetary data, builds the Three.js planet/local terrain/water/astronomy scene, loads the Three.js humanoid GLB/AnimationMixer, creates a Three.js fallback avatar if the GLB fails, and runs a Three.js frame loop.
- The active path handles surface movement, turning, jumping, camera follow/orbit/zoom, HUD updates, and the existing Colyseus room/message contract with Three.js remote avatars.
- `player/three-world-runtime.js` now tracks the player for astronomy updates and exposes camera target/distance controls.
- `player/three-renderer.js` enables logarithmic depth buffering for the planetary scale.
- Application version is `0.1.350`.

Static verification performed: JavaScript parse checks passed for `world.js`, `three-world-runtime.js`, and `three-renderer.js`; source checks confirm the active world page has no Babylon CDN or Babylon renderer-wrapper script and the Three.js startup branch is selected. No browser execution or visual gameplay test has been performed in this environment.

This is a real source-level cutover of the planetary world page, but it is **not the complete Babylon removal**. The old Babylon implementation remains as unreachable legacy code in `world.js`; Babylon-specific branches remain in planetary/astronomy modules; gameplay interactions/vegetation/picking need integration testing and migration; and the universe/constellation/system navigation pages still use Babylon. Do not describe the overall migration as complete.

## Update — 2026-12-21: star system viewer migrated

- `player/system-view.js` now builds its star, planets, orbit paths, moons, gas-giant bands, labels, lighting, camera, and picking with Three.js.
- It uses the local shared `CORE_THREE_RENDERER` module and no longer references Babylon APIs.
- Planet selection still publishes the existing `core:world-selected` event and fills the same UWP inspector fields.
- Orbit layout continues to use the existing `CORE_ORBITS.layout` data, preserving generated system records and orbital ordering.
- Camera interaction retains drag-to-orbit, right-drag-to-pan, and wheel-to-zoom.
- `player/game.php` loads the local Three.js renderer module. Babylon's script is deliberately retained because the Universe/Constellation navigation renderer in `player/player.js` still requires it.
- Application version: `0.1.351`.

Static verification: `system-view.js` parses successfully and contains zero Babylon references. This is source verification only; browser rendering and pointer interaction have not yet been tested.

## Executive assessment

The branch contains useful Three.js groundwork, but it does **not** contain a playable Three.js game runtime. The active world and universe-navigation experiences still initialize and use Babylon.js. Three.js code is currently an alternate path in selected subsystems, not the engine that owns the game.

The central mistake in the previous migration sequence was migrating leaf systems while leaving the Babylon-owned runtime, camera, player transform, and render loop in place. That creates two partially implemented rendering paths and makes each small patch dependent on the other engine's object types.

The replacement will therefore be managed as one coordinated runtime migration with explicit subsystem boundaries and integration gates. Existing simulation, persistence, world-generation, and Colyseus contracts remain authoritative and are not to be rewritten as part of the renderer change.

## 1. Repository status verified on the working branch

### Existing Three.js groundwork

| Area | Current implementation | Assessment |
|---|---|---|
| Three.js runtime | `assets/vendor/three/0.170.0/three.module.js` and `player/three-renderer.js` | Local Three.js r170 and a small renderer lifecycle wrapper exist. The wrapper is not yet the active game renderer. |
| GLTF support | Local Three.js GLTFLoader and import map | Available for the migrated character path. |
| Inventory preview | Three.js path in `player/world.js` | A migrated preview, not proof that the world runtime is migrated. |
| Terrain geometry | Three geometry commit path in `player/terrain-system.js` | Renderer-neutral validation/commit support exists. |
| Planet surface | Three sphere, vertex colors, local patch and water paths in `player/planetary-environment.js` | Partial Three implementation; Babylon picking, mesh and compatibility paths remain. |
| Astronomy | Three scene creation path in `player/astronomical-environment.js` | Partial implementation; the file still contains extensive Babylon types and rendering code. |
| Local avatar | Three GLTFLoader and AnimationMixer path in `player/world.js` | Partial. The surrounding player movement, camera, and gameplay code still uses Babylon objects. |
| Remote avatars | Three rendering path added to multiplayer avatar handling | Partial. Must be integrated and tested against the final Three scene and frame loop. |
| Orientation math | Some planetary/player math decoupled from Babylon vectors | Useful groundwork, but not a complete renderer-neutral simulation boundary. |

### Active Babylon.js runtime still present

| File | Verified state |
|---|---|
| `player/world.php` | Loads Babylon.js 9.40 and Babylon loaders from the CDN. It also loads the Three renderer module, so both engines are currently present. |
| `player/world.js` | 3,543 lines. Startup explicitly requires `window.BABYLON` and `BABYLON.SceneLoader`. Scene creation, ArcRotateCamera, lighting, many vector/quaternion/matrix operations, diagnostics, and the render loop remain Babylon-dependent. |
| `player/core-renderer.js` | The current CORE renderer wrapper explicitly creates a Babylon Engine and Scene. Its name is generic, but its implementation is not. |
| `player/planetary-environment.js` | Contains both Three and Babylon rendering paths, including Babylon ray/mesh operations. |
| `player/astronomical-environment.js` | Contains a Three path but still uses Babylon colors, vectors, lights, meshes, materials, fog, and engine constants elsewhere. |
| `player/game.php` | Universe/constellation navigation page still loads Babylon.js and presents Babylon-specific failure messaging. |
| `player/player.js` | 742 lines; creates Babylon Engine/Scene/ArcRotateCamera, labels, meshes, pointer picking, and Babylon render loops. No Three renderer integration is present in this file. |

A static source scan of the current versions found Babylon-related references in all of the above except `player/three-renderer.js`. In particular, the scan found 121 matching lines in `player/world.js`, 50 in `player/planetary-environment.js`, 127 in `player/astronomical-environment.js`, and 35 in `player/player.js`. These are source-line matches (including comments), not a count of unique API calls.

### What this means

- The current live world cannot run without Babylon.js.
- Loading Three.js alongside Babylon does not make Three.js the active renderer.
- The existence of Three terrain/avatar/astronomy functions does not mean those paths are fully connected to gameplay.
- Removing the Babylon script tags now would break startup and multiple subsystems.
- Colyseus is a separate networking dependency. Its SDK, room protocol, message names, payloads, sequencing, and server behavior must remain unchanged.

## 2. Target architecture

The end state has one presentation engine: Three.js. Simulation and game rules must not depend on either renderer.

### Ownership boundaries

1. **Simulation/domain layer**
   - Owns world coordinates, deterministic seeds, terrain sampling, movement rules, collision decisions, time, celestial state, and authoritative gameplay state.
   - Uses plain data and renderer-neutral vector/quaternion helpers.
   - Does not construct Three or Babylon objects.

2. **Three.js presentation layer**
   - Owns WebGLRenderer, Scene, Camera, lights, renderables, materials, GPU resources, picking adapters, and disposal.
   - Converts domain data into Three.js objects at the presentation boundary.
   - Exposes a small documented API to gameplay code; gameplay must not reach into renderer internals.

3. **Gameplay/input layer**
   - Owns input interpretation, player intent, camera mode state, interaction requests, UI, and animation selection.
   - Sends domain values to simulation and presentation APIs rather than constructing engine-specific objects.

4. **Networking layer**
   - Keeps the existing Colyseus connection and wire contract.
   - Converts received plain transform/state payloads into domain state; the Three renderer consumes that state.
   - No renderer migration is allowed to rename or reshape server messages.

5. **Page entry points**
   - World page and universe-navigation page each initialize the same local Three.js runtime package with page-specific scene modules.
   - No page loads Babylon or has a Babylon fallback after cutover.

### Proposed module boundaries

- `player/three-renderer.js`: renderer lifecycle, resize, frame scheduling, scene/camera ownership, disposal.
- `player/world-scene-three.js`: world-specific scene composition (planet, sky, lights, water, local terrain).
- `player/player-controller.js`: renderer-neutral movement/input state and camera intent.
- `player/three-player-view.js`: local avatar model, animation mixer, visual orientation, and attachments.
- `player/three-remote-players.js`: remote avatar presentation/interpolation only.
- `player/three-interactions.js`: raycasting/picking adapter and hit-to-domain interaction conversion.
- `player/three-effects.js`: vegetation, particles, labels, and transient presentation effects.
- `player/three-navigation-scene.js`: universe/constellation map scene and labels.
- Existing `planetary-environment.js`, `astronomical-environment.js`, and `terrain-system.js` should expose renderer-neutral data APIs plus Three-specific adapters, rather than mixing Babylon and Three branches indefinitely.

These are target boundaries, not a requirement to create empty files immediately. Extract code when the owning subsystem is migrated and integrated.

## 3. Replacement plan and integration gates

The work is ordered by dependency. Each gate is a complete integration checkpoint, not an invitation to deliver another isolated helper patch.

### Gate 0 — Freeze contracts and establish a migration baseline

- Record current page entry points, script order, boot payload shape, DOM IDs, API endpoints, persisted JSON formats, world/terrain identifiers, and Colyseus messages.
- Identify every Babylon reference in executable code across the repository, not just the world page.
- Separate true simulation logic from rendering operations in the world, planetary, astronomy, and navigation scripts.
- Record current browser console/network errors and a baseline of terrain, spawn, movement, camera, multiplayer, and navigation behavior.

**Pass condition:** a dependency inventory exists and all preserved contracts are documented. No behavior is changed in this gate.

### Gate 1 — Make Three.js the sole world runtime owner

- Replace the Babylon implementation in `player/core-renderer.js` with the Three.js lifecycle or retire that wrapper in favor of `three-renderer.js`.
- Initialize a Three Scene, WebGLRenderer, PerspectiveCamera, resize handling, clear/fog settings, lights, and one controlled animation loop.
- Remove Babylon startup guards from `world.js`.
- Establish a strict frame order: input/state update, simulation update, visual update, render.
- Keep the world page boot data and all API/network contracts unchanged.

**Pass condition:** the world page starts with Three.js only, draws a diagnostic scene, resizes correctly, disposes cleanly, and has no Babylon global/script requirement. Do not yet claim gameplay migration complete.

### Gate 2 — Integrate planet, terrain, water, and astronomy

- Connect the existing Three planetary shell, local terrain patch, and water path to the new world scene.
- Move picking/collision queries to renderer-neutral surface sampling and Three Raycaster only where a visual hit test is actually required.
- Complete Three astronomy for starfield, sun, moons, orbit visuals, sky/fog, lighting, and update timing.
- Remove Babylon types from these modules; replace Babylon colors/vectors/constants with plain data or Three objects created only inside Three adapters.
- Verify deterministic seed, geography, terrain, spawn location, surface height, normals, and local-patch revision behavior are unchanged.

**Pass condition:** a generated world displays the expected planet, land, water, sky, sun/moons, and local terrain; spawn and terrain diagnostics agree with simulation data.

### Gate 3 — Complete local player, movement, and camera

- Replace player position/orientation state with renderer-neutral values.
- Convert movement, surface alignment, jumping, gravity/surface-following, heading, and camera positioning to domain math.
- Complete Three avatar loading, scaling, tint/appearance, AnimationMixer, idle/walk/run/jump/action selection, and cleanup.
- Implement camera modes, orbit/third-person behavior, zoom limits, pointer lock/drag, and input handling using the Three camera.
- Remove Babylon vector, quaternion, matrix, mesh, animation, and camera assumptions from the player runtime.

**Pass condition:** the player spawns, moves over the spherical surface, turns, jumps, animates, and camera controls work without Babylon objects.

### Gate 4 — Complete gameplay visuals and interactions

- Migrate vegetation/grass, surface details, labels, particles, and other procedural visuals.
- Replace Babylon picking and mesh metadata lookups with Three Raycaster plus stable domain identifiers.
- Preserve interaction targets, inventory actions, world map overlays, UI behavior, and object visibility rules.
- Ensure all generated geometries/materials/textures are disposed when patches or scenes are replaced.

**Pass condition:** all existing world interactions and presentation features work in the Three world; no feature silently falls back to Babylon.

### Gate 5 — Integrate multiplayer without changing the protocol

- Connect the existing Colyseus state and message handlers to renderer-neutral remote-player state.
- Finish remote avatar/nameplate creation, interpolation, orientation, animation/visibility, disconnect cleanup, and scene disposal in Three.
- Preserve authentication, room names, message names, payload fields, send cadence, sequencing, and server authority.

**Pass condition:** two clients can see and track each other, movement interpolation works, reconnect/leave cleanup works, and server/network code has no protocol changes.

### Gate 6 — Migrate universe and constellation navigation

- Replace Babylon engine/scene/camera, node meshes, labels, pointer picking, and render loops in `player/player.js`.
- Use the shared Three renderer lifecycle and a dedicated navigation scene.
- Preserve universe/constellation data, selection, navigation actions, labels, zoom/pan/drag, and links into world gameplay.
- Update `player/game.php` to load only local Three.js modules and remove Babylon-specific fallback text/diagnostics.

**Pass condition:** universe and constellation navigation works using Three.js only and launches the correct world.

### Gate 7 — Remove Babylon and enforce the boundary

- Remove Babylon CDN scripts, loader scripts, version globals, Babylon renderer wrapper code, Babylon-only fallback branches, and stale Babylon diagnostics/messages.
- Search the entire repository for executable Babylon references, including PHP templates, JS modules, tests, and documentation. Documentation may mention Babylon when describing the migration, but production code must not depend on it.
- Keep the local Three.js dependency and Colyseus SDK behavior intact.
- Add a lightweight static check or documented release check that fails if production entry points reintroduce Babylon globals/scripts.

**Pass condition:** no production page loads Babylon; no production JavaScript requires `window.BABYLON`; the full game works with Babylon unavailable or blocked.

### Gate 8 — Regression and release verification

Test at minimum:
- World boot, saved world identity, deterministic seed/geography/terrain, spawn coordinates, and terrain revisions.
- Planet surface, local terrain patch, water, sky, sun/moons, and lighting.
- Movement in all directions over the sphere, surface alignment, jumping, and camera modes.
- Character GLB load, appearance, animation transitions, and disposal.
- Interactions, picking, inventory preview, map overlay, and navigation.
- Multiplayer join, movement updates, remote interpolation, leave/reconnect, and server authority.
- Universe/constellation navigation and world entry.
- Resize, device pixel ratio, context loss/error handling, repeated scene entry/exit, and browser console/network errors.

**Release condition:** all gates pass on the actual application pages. Static source scans alone are not sufficient to declare the migration complete.

## 4. Non-negotiable preservation rules

- Do not change Colyseus room/message/payload contracts or server authority as a side effect of renderer work.
- Do not change saved JSON formats, world IDs, deterministic seeds, hierarchy, coordinates, UWP, geography, terrain-generation rules, or revision/event/lock semantics.
- Keep Three.js and its modules local and version-pinned. Do not add remote JavaScript libraries.
- Keep PHP MVC/OOP, JSON flat-file storage, and existing API routes intact.
- Do not delete Babylon scripts until the corresponding replacement is integrated and its gate passes.
- Do not retain a hidden Babylon fallback after final cutover.
- Do not call a subsystem migrated merely because it has a Three.js helper or alternate branch.

## 5. Delivery and verification policy

- Work by integration gate and combine related changes into substantial commits. Avoid one-line or isolated helper commits unless required to unblock a verified integration.
- Every delivery must identify the gate completed, files changed, preserved contracts, and tests actually run.
- A commit is not considered complete until the branch head and changed files are verified on GitHub.
- Distinguish static checks from browser testing. Never claim browser validation when it has not been performed.
- Do not ask for approval between gates. Continue through the plan unless a genuine product decision or missing external requirement blocks implementation.
- The final migration announcement is permitted only after Gate 8 passes and the production code no longer depends on Babylon.js.

## Current overall status

**Migration completion: not complete.**  
**Active planetary world page: Three.js source-level cutover completed; browser verification pending.**  
**Active universe/constellation navigation: Babylon.js. Active star system viewer: Three.js.**  
**Three.js: active world scene, terrain, water, astronomy, local avatar, movement, camera, and remote-avatar path are connected in source; gameplay interactions and visuals still require migration and browser regression testing.**  
**Next implementation target: complete Three.js world interactions/effects, migrate universe/constellation navigation, then remove all remaining Babylon production code and run Gate 8 browser regression tests.**


## Update — 2026-12-20: Three.js moon orbit basis correction

- Corrected the Three.js moon update so the per-frame orbital position is computed from cloned basis vectors.
- The previous update mutated the shared orbital basis before rebuilding the orbit-line vertices, distorting the visible orbit path as the moon advanced.
- This is a focused astronomy correctness fix; it does not remove the still-present Babylon compatibility implementation.
- Application version: `0.1.355`.
- Browser visual verification remains outstanding.


## Update — 2026-12-20: Three.js astronomy developer controls

- Implemented the Three.js developer presentation options for moon/system-planet position markers and system-world labels.
- Added a Three.js moon debug material path and made moon orbit visibility respond to both the debug toggle and the orbit-path developer option.
- Added explicit disposal for the new marker, label, and moon debug resources.
- This advances the astronomy presentation parity gate; Babylon compatibility code is still present and is not claimed as removed.
- Application version: `0.1.356`.
- Browser visual verification remains outstanding.


## Update — 2026-12-20: Three.js surface scenery and vegetation

- Added Three.js surface-resource scenery for woodland and stone deposits, including depleted-node visibility.
- Added deterministic, instanced Three.js grass placement using the same planetary surface, water mask, and world seed inputs as the existing scenery generator.
- Connected vegetation refresh and surface-node loading to the active Three.js startup/frame path.
- Kept the existing Babylon scenery implementation as a legacy compatibility path; this patch does not claim complete Babylon removal.
- Application version: `0.1.357`.
- Static/browser verification remains outstanding.


## Update — 2026-12-20: Three.js scenery integration correction

- Kept water and astronomy updates under the composed Three.js runtime, avoiding duplicate per-frame updates from the gameplay loop.
- Made the Three.js grass refresh-distance check renderer-neutral because planetary positions are simulation vectors, not Three.js vectors.
- Application version: `0.1.358`.


## Update — 2026-12-20: Three.js vegetation color correction

- Corrected the instanced grass material so biome tint is applied once through per-instance colors rather than being multiplied by the base material a second time.
- Preserved deterministic placement, instance variation, surface sampling, and the existing Babylon compatibility path.
- Application version: `0.1.359`.
- JavaScript syntax validation passed; browser visual verification remains outstanding.


## Update — 2026-12-20: Three.js navigation camera basis correction

- Updated the Universe/Constellation map camera to refresh its world matrix immediately after orbit/zoom changes.
- Right-drag panning now derives screen-right and screen-up from the current camera world matrix, avoiding stale camera-basis vectors between pointer events.
- This does not change map coordinates, route data, entity IDs, selection behavior, or multiplayer contracts.
- Application version: `0.1.360`.
- JavaScript syntax validation passed; browser pointer-interaction testing remains outstanding.


## Update — 2026-12-20: Three.js surface scenery resource lifecycle

- Reused shared Three.js geometry and materials for woodland and stone surface patches instead of allocating duplicate GPU resources for every node.
- Preserved per-node placement, visible/depleted state, patch composition, and resource identifiers; rock size variation is now expressed through mesh scale.
- Added explicit cleanup for surface-node scene objects and shared geometry/material resources during page teardown.
- This is a Three.js presentation/resource-lifecycle improvement only; it does not alter mining APIs, saved data, world generation, or Babylon compatibility code.
- Application version: `0.1.361`.
- Static JavaScript syntax and browser rendering verification remain to be run in the application environment.


## Update — 2026-12-20: remove unreachable Babylon world startup

- Removed the obsolete, unreachable Babylon startup and render-loop implementation that followed the active Three.js startup path's unconditional return.
- The world entry point now has one explicit startup route: wait for the local Three.js modules, then initialize `startThreeWorld()`; failures are reported rather than silently selecting a legacy engine.
- Preserved the Three.js gameplay loop, terrain/world boot data, character loading, APIs, Colyseus messages, and multiplayer behavior.
- This removes a dormant duplicate world implementation, not all Babylon compatibility code. Babylon-specific helper and fallback branches elsewhere in shared files still require a separate dependency audit before removal.
- Application version: `0.1.362`.
- JavaScript syntax validation passed; browser startup and gameplay regression testing remain outstanding.


## Update — 2026-12-20: remove dormant Babylon scene and foliage paths

- Removed the unreferenced Babylon scene initializer and its legacy renderer/diagnostics implementation; the active world runtime is exclusively the Three.js runtime.
- Removed Babylon-only surface-resource and procedural-grass renderers. Surface resource patches and instanced grass now have one Three.js implementation each.
- Preserved the active Three.js terrain, grass placement, resource-node placement/depletion state, avatar, gameplay, and multiplayer paths.
- Remaining Babylon references are still present in shared planetary/astronomy compatibility code and legacy character/remote-avatar helpers; Babylon is not yet fully removed.
- Application version: `0.1.363`.
- Static JavaScript syntax validation and browser startup/gameplay testing remain outstanding.


## Update — 2026-12-20: Three.js-only avatar and multiplayer helpers

- Local character loading and animation playback are now Three.js-only; removed dormant Babylon procedural-idle and fallback character/material constructors.
- Underwater head-radius checks, movement packet construction, remote nameplates, remote avatar creation/interpolation, state updates, and disposal now use Three.js exclusively.
- Colyseus room names, message names, payload fields, sequencing, and server-authoritative movement reconciliation are unchanged.
- Babylon compatibility remains in planetary terrain and astronomy modules; full removal is not yet complete.
- Application version: `0.1.364`. Browser startup and gameplay testing remain outstanding.


## Update — 2026-12-20: remove Babylon vector compatibility from gameplay camera helpers

- Converted the remaining surface-alignment, character-orientation, surface-normal rotation, camera placement, terrain-clearance, and quaternion-vector helpers in the active gameplay controller to Three.js-only implementations.
- Removed the legacy Babylon vector/matrix fallbacks from `player/world.js`; the file now contains no Babylon engine or API references.
- Added explicit Three.js input validation at the shared vector-helper boundary so a renderer-type mismatch fails with a clear error instead of invoking an undefined legacy global.
- Preserved the Three.js camera offsets, first-person behavior, terrain-clearance calculations, and surface-orientation math.
- Application version: `0.1.365`.
- Classic-script JavaScript syntax validation passed. Browser startup, camera interaction, and gameplay visual regression testing remain outstanding.


## Update — 2026-12-20: make the shared terrain geometry pipeline Three.js-only

- Removed the legacy Babylon mesh-commit implementation from the shared terrain geometry system. Geometry validation, deterministic normal generation, and atomic Three.js BufferGeometry commits remain renderer-independent at the input boundary and Three.js-native at the rendering boundary.
- Updated planetary land and water mesh commits to use the validated Three.js geometry path directly; removed the Babylon fallback from those active mesh update sites.
- Preserved the generated vertex/index buffers, outward-facing triangle correction, color shading, water clipping, visibility handling, and terrain statistics.
- Application version: `0.1.366`.
- Both changed JavaScript files passed classic-script syntax parsing. Full planetary runtime and browser visual regression testing remain outstanding; Babylon compatibility code elsewhere in the planetary and astronomy modules has not yet been removed.

## Update — 2026-12-20: remove Babylon planetary rendering fallback

- Removed the Babylon ray-picking, local terrain mesh, local ocean shader, distant water mesh, water animation, and planetary sphere construction fallbacks from the planetary environment module.
- Planetary terrain readiness and diagnostics now use the Three.js scene and BufferGeometry directly; missing Three.js scene dependencies fail explicitly rather than attempting to call a legacy global.
- Preserved deterministic terrain sampling, world/terrain loading, spawn selection, land/water masks, typed-array terrain topology, Three.js local and planetary meshes, water deformation, surface movement, and public gameplay APIs.
- player/planetary-environment.js now contains no Babylon references. Astronomy compatibility remains, so Babylon is not yet fully removed from the repository.
- Application version: 0.1.367.
- Classic-script syntax validation passed; browser startup, planetary rendering, water animation, and gameplay regression testing remain outstanding.

## Update — 2026-12-20: make astronomy Three.js-only

- Removed the legacy Babylon astronomy constructor, celestial-body and moon renderers, orbit tubes, star-layer implementation, lighting/fog updates, debug geometry, projection diagnostics, and disposal path.
- Astronomy creation now requires the active Three.js scene and delegates directly to createThree; frame updates delegate to updateThree.
- Replaced mixed-engine diagnostics and developer toggles with Three.js-only implementations. Clock synchronization, time adjustment, day/night state, deterministic star/moon/system-planet placement, atmosphere profile, water reflections, and public API names remain intact.
- player/astronomical-environment.js now contains zero Babylon references. The universe/constellation navigation renderer and other remaining production paths still need migration/audit; Babylon removal is not complete.
- Application version: 0.1.368.
- Classic-script syntax validation passed. Browser runtime, orbital visual regression, and clock/network integration tests remain outstanding.

## Update — 2026-12-20: migrate character creation and roster previews to Three.js

- Replaced the character roster portrait and star-system preview renderers with Three.js, using the local r170 renderer and locally vendored GLTFLoader.
- Replaced the character creation humanoid preview with Three.js, retaining the neutral idle/rest-pose preference, GLB loading, primitive fallback, appearance controls, orbit/zoom interaction, and status messaging.
- Removed Babylon CDN script dependencies from Character Selection and Character Creation pages.
- Updated appearance material application to support Three.js material colors.
- The universe/constellation navigation, active world, system viewer, planetary environment, astronomy, character creation preview, and roster previews now have Three.js implementations. Remaining repository-wide references and any non-preview production pages still require a complete audit; this is not a claim that Babylon has been removed from every production path.
- Application version: 0.1.369.
- Classic/module syntax checks and browser visual regression testing remain to be run in the deployed environment.

## Update — 2026-12-20: remove obsolete Babylon wrappers and migrate diagnostics

- Deleted the obsolete Babylon-only renderer wrappers `player/core-renderer.js` and `player/core-scene.js`; repository search found no production imports or callers for either global.
- Deleted the obsolete Babylon CDN troubleshooting snippet `player/BABYLON-LOAD-FIX.php-snippet`.
- Replaced Babylon scene/mesh diagnostics with Three.js scene traversal, geometry/material summaries, world-space bounds, camera projection, and frustum visibility information.
- Connected diagnostic scene capture to the active Three.js planetary world and universe/constellation map.
- Removed the final Babylon-specific comment from the terrain geometry validator and corrected the public development-status copy.
- No changes to deterministic generation, saved data, gameplay APIs, navigation identity, or Colyseus protocol.
- Application version: 0.1.370.
- Static source checks were performed during patch preparation. Browser visual testing and full gameplay regression remain outstanding.
