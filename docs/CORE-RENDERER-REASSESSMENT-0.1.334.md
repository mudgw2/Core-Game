# CORE renderer re-evaluation — 0.1.334 baseline

**Audit ref:** `core-renderer-overhaul-0.1.333`  
**Audited commit:** `34945fdee5008b648d552d989ad89418f11aeb4e`  
**Application version:** `0.1.334`  
**Scope:** gameplay scene, camera, planetary terrain, surface sampling, water, avatar, astronomy, diagnostics and deployment delta.

## Executive finding

The current implementation is not a renderer that needs more tuning. It is several rendering and gameplay responsibilities coupled together in one planetary coordinate space, with a single coarse near-field mesh standing in for terrain LOD. The previous 0.1.334 patch did not replace that architecture.

The renderer overhaul branch is nine commits ahead of `main`, but its net change is only four files: `config/version.php`, `player/planetary-environment.js`, `player/world.js`, and `player/world.php`. The net diff is 54 changed lines. That is not a renderer rebuild. The 0.1.334 patch should therefore be treated as an unsuccessful experiment, not as a completed overhaul.

## Current ownership map

| Area | Current owner | Responsibility and coupling |
|---|---|---|
| Engine and scene lifecycle | `player/core-scene.js` | Creates one Babylon engine/scene, resize and WebGL context handlers. |
| Gameplay orchestration | `player/world.js` | Camera, avatar import/scale, movement, surface grounding, input, astronomy updates and render loop. |
| Planetary environment | `player/planetary-environment.js` | Procedural field, globe mesh, local land mesh, two water meshes, sampling, movement and surface classification. |
| Geometry commit | `player/terrain-system.js` | Buffer validation and mesh upload; it does not own terrain LOD, spatial coordinates or surface truth. |
| Celestial presentation | `player/astronomical-environment.js` | Stars, moons, orbital/system bodies, atmosphere/fog and sky presentation in the same scene. |
| Diagnostics | `player/diagnostics.js`, inline code in `world.js`, PHP report endpoints | Multiple overlapping event collectors; browser errors are primarily retained client-side or printed to console. |

The PHP world selection, world identity, deterministic seed and persistent terrain data are upstream of this renderer and do not need to be rewritten to replace it.

## Confirmed architectural defects

### 1. The local terrain patch is permanently anchored to its first build centre

In `planetary-environment.js:updateLocalPatch()`, the function exits when `localPatchCenter` is already set:

```js
if (localPatchCenter || localPatchBuild || localPatchBuildScheduled) return;
```

The `force` argument is not used to override that guard. Once the initial patch has been built, later movement calls cannot recenter or rebuild it. The world loop calls this function during movement, but the terrain remains at its original centre. This is a real lifecycle defect, not a visual-quality opinion.

### 2. One 512-subdivision grid is being used to cover the entire camera horizon

The patch width is calculated from the camera horizon plus a margin, then divided into 512 cells. For a 6,400 km-radius world and a 24 m maximum camera radius, the calculated horizon is about 17.5 km and the patch width is about 44 km. That produces grid spacing of roughly 86 m. On the minimum 12 km patch used for smaller worlds, spacing is about 23 m.

The avatar is scaled to 1.8 m and moves at walking speeds measured in metres per second. A 23–86 m terrain cell cannot provide convincing first-person relief, metre-scale ground contact or useful near-field detail. Reducing noise frequencies or changing the patch from 64 km to another single width cannot solve the resolution-versus-coverage conflict.

### 3. Planet-scale coordinates are also being used for metre-scale geometry

The local terrain vertices are written as planet-centred positions with a radius around 6,400 km. The same large coordinates are used by the camera, player and other scene objects. Those positions are uploaded through Float32 vertex buffers. At planetary magnitudes, Float32 spacing is already on the order of sub-metre values; this leaves little precision headroom for character-scale movement, fine relief, offsets and collision.

The fix is not another near/far tweak alone. Rendering coordinates must be local to a moving origin, while persistent/geographic coordinates remain deterministic and planet-relative.

### 4. There is no single authoritative rendered surface

The scene contains a low-resolution `core-planetary-terrain` globe and a separate `core-local-terrain-relief` patch. Water likewise has a distant `core-low-poly-ocean` mesh and a separate `core-local-water-surface` mesh. Surface queries ray-pick the local patch when possible, then fall back to the analytic field. Other systems also call the analytic sampler directly.

This creates multiple representations of the same surface with different resolutions, offsets and lifecycle. The new renderer must define one canonical surface query and make visual terrain, collision, avatar grounding, resource placement and water classification consume the same tile/height data.

### 5. The global and local terrain meshes use different radial datums

The distant globe uses `planetRadius + elevation`. The local patch uses `planetRadius + elevation + 0.025 km`. That is a 25 m separation before considering interpolation and relief. The local patch edge is intended to sit outside the visible horizon, but the two surfaces still have no explicit geometric hand-off or shared seam contract.

### 6. Camera scale is coupled to the entire planetary and system scene

The gameplay camera has a 5 cm near plane, a 250,000 km far plane, and a normal orbit radius of roughly 0.8–24 m. Reverse depth is requested, but the camera is still asked to resolve the player, detailed terrain, planetary shell, stars and system-scale objects in one scene. The astronomical module also changes rendering-group depth-clear behaviour and uses depth overrides for some celestial objects.

This needs to be separated by rendering purpose: a local high-precision gameplay scene for terrain and the avatar, plus a controlled sky/celestial presentation that does not force the ground camera to retain a system-wide far plane.

### 7. Existing diagnostics do not automatically persist the failures that matter

The inline renderer collector in `world.js` writes errors to `console.error` and exposes a manual diagnostic export. `diagnostics.js` has a separate in-memory event queue and a manual submit action. The PHP endpoint stores a report only after an authenticated user submits it. The diagnostics panel in `world.php` is initially hidden.

Therefore, a rendering exception can occur and remain only in browser memory/console unless the user manually submits a report. This does not meet the requirement for dependable CORE-side error capture. The new path must automatically persist a bounded startup record and critical renderer failures, with world ID, character ID, release, stage, stack, mesh/tile identity and geometry metrics. It must retain authentication, CSRF protection, rate limiting and bounded storage.

## Additional findings requiring controlled replacement

- `CoreTerrainSystem` validates finite buffers and index bounds, but it is a geometry upload helper, not a terrain architecture. The distant globe still uploads buffers through a separate code path.
- `world.js` replaces imported GLB mesh materials with one generated material. That discards the source glTF material setup and should be changed to preserve PBR materials unless an explicit appearance override is required.
- Avatar sizing is inferred from aggregate bounds and scaled to 1.8 m at runtime. This should become a tested asset contract with explicit feet/pivot alignment rather than an implicit correction.
- Water shaders, planetary water geometry, celestial meshes and gameplay all share the same scene and camera. They need explicit ownership, render layers and disposal rules.
- The renderer has accumulated comments describing previous fixes and historical values. Those comments are not proof of current behaviour; the implementation and measured runtime state must be authoritative.

## Replacement architecture

1. **Keep the PHP/MVC and simulation boundary.** Do not change account, character, universe, world generation, UWP, JSON persistence, IDs, multiplayer contracts or gameplay APIs as part of the renderer replacement.
2. **Create a renderer boundary.** A new gameplay renderer owns engine/scene, camera, lighting, terrain tiles, water, sky presentation, avatar scene attachment, resize, context loss and disposal. `world.js` becomes an adapter for controls and gameplay state rather than the owner of Babylon scene internals.
3. **Use a floating local origin.** Store player location as deterministic planet-relative coordinates; convert nearby objects to local metre-scale coordinates for GPU rendering. Rebase the render origin as the player moves without changing saved coordinates or multiplayer chart coordinates.
4. **Use terrain tiles with LOD rings.** Replace the one 512-grid patch with deterministic tiles: dense near-field geometry around the player, progressively coarser rings toward the horizon, and a low-resolution planetary shell only beyond the tile coverage. Tile boundaries must share samples and normals; tiles must stream/rebuild as the player moves.
5. **Make one surface service authoritative.** A single query returns terrain class, elevation, normal, water classification and the relevant rendered/tile sample. Grounding, movement, collision, resources, vegetation and water all consume that contract.
6. **Separate near-field and sky rendering.** Keep metre-scale gameplay clipping local. Render stars and distant celestial presentation through a direction-based sky layer or a separate controlled pass, not by stretching the gameplay depth range to system distances.
7. **Preserve GLTF materials and define an avatar contract.** Validate model bounds, scale, feet origin, skeleton and animation groups before attaching the avatar. Appearance changes should modify supported material properties rather than replace every imported material indiscriminately.
8. **Persist critical diagnostics automatically.** Record initialization stages and upload bounded, throttled failure reports to the existing authenticated diagnostics endpoint. Include explicit world ID and renderer build identity. Do not rely on a user opening DevTools or manually pressing Submit to capture fatal errors.
9. **Make teardown deterministic.** Every tile, material, shader, texture, observer, render callback, imported model and event listener must have one owner and an idempotent disposal path.

## Required acceptance checks

- A renderer-only test scene with a metre-scale grid, known-height terrain, calibrated camera and avatar capsule must pass before procedural world data is introduced.
- World 01-5 / Universe seed 1337 / Constellation 01 / System 01 / world ID `wld_ba73d5460bd35b120ff7` must remain barren: no atmosphere, no liquid water and no vegetation. Existing IDs and player data remain untouched.
- A habitable high-hydrographics world must show continuous land, water and shoreline transitions without mesh overlap, cracks or z-fighting.
- Walk, run, turn, jump and travel far enough to force terrain tile streaming/rebasing. Verify the avatar remains grounded and terrain does not slide or disappear.
- Camera orbit, zoom and first-person modes must retain stable depth and must not enter the terrain.
- GLB materials, texture appearance, skeleton and animation must be visibly correct.
- Force representative initialization, geometry, shader, tile-streaming and WebGL failures; verify the corresponding reports arrive in `storage/diagnostics` and the CORE logger.
- Run the existing PHP/JS test suites, but do not treat test counts as visual acceptance. Browser/WebGL visual QA is mandatory.

## Audit boundary

This is a source-level re-evaluation of the GitHub branch at the audited commit. It is not a claim that the replacement has been implemented or visually verified. The live production browser and GPU output were not available during this audit. No persistent world or player data was changed.
