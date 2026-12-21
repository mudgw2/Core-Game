# ADR-0001: Replace the CORE Babylon.js presentation layer with Three.js

- **Status:** Accepted for implementation
- **Date:** 2026-12-20
- **Decision:** Three.js is the target 3D presentation library for the CORE renderer rebuild.
- **Scope:** Browser-side rendering only. This decision does not replace CORE's simulation, persistence, APIs, procedural world generation, or multiplayer transport.

## Context

The current world client is not a clean renderer boundary. `player/world.js` owns gameplay, movement, camera behavior, avatar animation, inventory previews, multiplayer presentation, and Babylon.js scene operations. `player/core-renderer.js` currently wraps Babylon engine/scene lifecycle but does not replace the existing rendering implementation. `player/world.php` still loads Babylon.js and the existing Babylon-dependent environment modules.

The current multiplayer implementation uses the Colyseus JavaScript client. It connects to the configured multiplayer endpoint, joins the shared `universe` room, sends sequenced movement input, receives authoritative transforms and room state, and manages remote-player lifecycle. Colyseus is not a Babylon.js feature and must remain available after the renderer migration.

## Decision

Use Three.js as the browser 3D presentation layer. Keep multiplayer networking and authoritative state independent of Three.js and Babylon.js.

Three.js is responsible for:
- WebGL/WebGPU rendering and scene presentation.
- Cameras, lights, materials, meshes, terrain tile rendering and LOD.
- GLB/glTF loading, avatar visuals and animation playback.
- Instancing and other presentation-side performance techniques.
- Rendering local and remote player representations from application state.

CORE-owned modules remain responsible for:
- Deterministic procedural surface sampling and terrain rules.
- Planet/world coordinate conversions and movement rules.
- Gameplay state, input interpretation, collision/support decisions and interaction rules.
- Authentication, APIs, persistence and world hierarchy.
- Multiplayer connection lifecycle, room membership, message contracts, authoritative state and reconciliation.

Colyseus remains the multiplayer transport and room-state layer. Its existing server, room name, authentication flow, message names, payload shapes, input sequencing and authoritative movement behavior must not be changed as part of the renderer migration unless a separately reviewed compatibility defect requires it.

## Required boundaries

1. **No engine objects in multiplayer state.** Colyseus messages and application state use plain serializable values. They must not contain Babylon or Three.js vectors, quaternions, meshes, nodes, scenes or cameras.
2. **Renderer consumes state.** The renderer receives normalized player/world state and displays it. It does not own room connections or decide authoritative gameplay outcomes.
3. **World math is engine-independent.** Deterministic terrain sampling, planetary coordinates, surface normals, movement frames and gameplay-facing surface queries must be extracted from Babylon mesh construction. The pure data/math layer must not require either rendering library.
4. **Stable data contracts.** Preserve universe/constellation/system/world identifiers, seeds, UWP inputs, generated baseline versus persistent modifications, revisions, and API payloads.
5. **No parallel legacy renderer.** Once the Three.js world path is validated and activated, remove Babylon imports, Babylon fallbacks, Babylon-only environment renderers and Babylon inventory-preview engines from the active client. Do not leave a hidden fallback that silently starts the old renderer.
6. **Local production dependencies.** Bundle/pin Three.js and required addons locally in the repository. Do not add a runtime CDN dependency.

## Migration sequence

The migration is deliberately staged so that the application remains understandable and multiplayer is not put at risk.

1. **Baseline and contracts:** record the existing Colyseus room/message/authentication contracts and gameplay-facing environment API. Add regression checks for deterministic terrain and barren-world rules.
2. **Engine-independent world surface:** separate procedural surface math and coordinate operations from Babylon mesh/shader construction without changing generated data or gameplay semantics.
3. **Three.js renderer foundation:** implement a new renderer lifecycle, local-coordinate camera, lighting, asset loading and disposal. Keep the existing client path active until the new path can pass its smoke tests.
4. **World presentation migration:** implement terrain tiles/LOD, water and atmosphere presentation, avatar rendering/animation, and local/remote player visuals.
5. **Gameplay integration:** migrate camera, movement presentation, interactions, resource/vegetation visuals, map and inventory model previews to the new interfaces.
6. **Cutover and removal:** switch the world page to Three.js, remove Babylon scripts and legacy renderer code, and verify no active Babylon references remain.
7. **Regression and performance:** validate multiplayer with at least two clients, deterministic world generation, saved world modifications, barren worlds, GLB animation, movement and target frame/draw-call budgets.

## Acceptance criteria

The migration is not complete until all of the following pass:

- Two or more clients can join the same Colyseus universe room and see each other join, move and leave.
- Existing authentication, room selection, message contracts and server-authoritative movement remain compatible.
- Remote-player interpolation and local authoritative reconciliation behave correctly without engine objects crossing the network boundary.
- The same universe/world seed produces the same surface samples and terrain classification before and after migration.
- World 01-5, universe seed 1337, constellation 01, system 01, world ID `wld_ba73d5460bd35b120ff7` remains barren: no atmosphere means no water and no vegetation.
- Existing world hierarchy, stable IDs, UWP values, persisted modifications, revisions and player data are preserved.
- GLB models and animation load through the local Three.js asset pipeline.
- No Babylon.js runtime script, Babylon-specific renderer fallback, or Babylon-only inventory preview remains in the active world client.
- PHP/JavaScript syntax checks pass, and the rebuilt world is exercised in an actual browser. A syntax-only check is not visual QA.

## Explicit non-goals

- Replacing Colyseus.
- Rewriting the multiplayer server or room schema.
- Replacing PHP APIs, JSON storage, authentication, or persistence.
- Regenerating or resetting existing universe/world/player data.
- Changing procedural generation rules merely to make rendering easier.
- Treating an engine swap as a line-by-line Babylon-to-Three.js API translation.

## Current implementation warning

This ADR records the target architecture; it does not claim that the runtime has already been migrated. The current branch still loads Babylon.js, and `player/world.js` still depends extensively on Babylon types and APIs. The migration must be delivered in working, testable stages rather than changing the script tag and leaving the existing client broken.
