# CORE Avatar Renderer — Source Evaluation and Refactor Plan

- **Reviewed branch:** `feature/threejs-renderer-rebuild-2026-12-20`
- **Reviewed commit:** `4be5bc1dd49d2dec6c034b5e0ca1eefff2d2b46e`
- **Scope:** gameplay avatar loading, transforms, skinning, animation, appearance, previews, and multiplayer presentation.
- **Status:** evaluation and implementation plan only. No production avatar behavior or character data was changed in this review.

## Executive assessment

The avatar is currently a high-risk part of a renderer migration that has moved too much responsibility into `player/world.js`. The active gameplay avatar is loaded from the local `assets/models/characters/core-humanoid.glb`, but the loader, transform normalization, animation catalog, animation selection, underwater behavior, and render diagnostics are embedded in the large gameplay script.

The source asset is not the first thing to replace. An earlier structural inspection of this GLB reported one skinned mesh, a 66-bone skeleton, valid normalized skin weights, and animation tracks that resolved against the imported hierarchy. Those checks do not prove that the live scene transforms and rendered pose are correct, but they make an immediate asset/rig replacement unjustified.

**Primary recommendation:** refactor the avatar runtime around one canonical avatar instance and one shared GLB/appearance/animation pipeline. Keep the existing GLB and gameplay/network contracts. First make the transform chain deterministic and measurable; only change the asset if a controlled test demonstrates an asset-level defect.

## What the current source is doing

### Active gameplay path

1. `player/world.php` loads the local Three.js renderer/runtime and the planetary and astronomy modules.
2. `player/world.js` starts the Three.js world and creates the gameplay scene.
3. The same `world.js` file dynamically imports Three.js `GLTFLoader` and loads `../assets/models/characters/core-humanoid.glb`.
4. It creates `playerRoot` and `playerVisualRoot`, parents the imported GLB below them, rotates the GLB scene by 180 degrees around Y, then scales and offsets the visual root to a nominal 0.0018 km (1.8 m) height.
5. It creates an `AnimationMixer`, maps a small set of hard-coded clip names to gameplay roles, and advances the mixer from the main gameplay tick.
6. The gameplay root is positioned on the planetary surface and aligned to the surface normal/heading. Movement, jump, water state, camera behavior, and multiplayer remain in the same large script.

### Preview paths

The character creation preview and roster portrait each load the same GLB independently, but implement their own orientation, bounds, scale, camera, material, and animation choices:

- `player/character-preview.js`: target height approximately 2.05 scene units; applies a 180-degree Y rotation; replaces mesh colors for appearance preview; chooses one idle clip.
- `player/character-roster-preview.js`: target height approximately 1.95 scene units; independently centers the model; replaces imported materials; may choose a walk clip before an idle clip.
- `player/world.js`: target height 0.0018 km; preserves imported materials; uses a separate hard-coded gameplay clip map.

These three implementations are not a single source of truth. A character can therefore look different in the creator, roster, and actual world even when all three load the same GLB.

### Multiplayer path

The local player uses the imported humanoid GLB. Remote players are currently rendered as primitive capsules plus nameplates in `createRemoteAvatar()`. Remote transforms are interpolated, but remote avatar orientation is a simple world-Y rotation rather than the same surface-aligned orientation used by the local player. This is a visible consistency defect and means local and remote characters do not share the same presentation implementation.

## Findings and risks

### Critical — gameplay responsibilities are coupled to the avatar

`player/world.js` is approximately 194 KB and combines world startup, planetary movement, camera, UI, networking, avatar loading, animation state, and diagnostics. The avatar cannot be independently tested or replaced without touching a fragile gameplay script. Avatar failures are also difficult to distinguish from world/camera/coordinate failures.

### Critical — transform normalization is duplicated and inconsistent

There are three separate GLB normalization implementations and three target heights. Gameplay applies orientation to the imported scene and scaling/ground offset to a parent visual root; the previews apply their own root transforms. The gameplay player root is also independently rotated to align the character with the planetary surface.

That hierarchy can work, but the current code does not define a single explicit model-space contract (authored up axis, authored forward axis, units, pivot, ground contact, and canonical height). Repeatedly changing yaw or scale without measuring each transform layer risks masking the actual fault.

### Critical — no single appearance pipeline

Gameplay computes `characterAppearance`, but the imported GLB's materials are intentionally preserved and the appearance object is not applied to those materials in the gameplay loader. Its tint is only used by the primitive fallback. Conversely, both preview implementations replace imported materials with simple materials. This makes appearance behavior inconsistent and discards GLB material/texture detail in previews.

### High — animation behavior is implicit and fragile

Gameplay selects clips through hard-coded names and aliases. If no expected idle clip is found, it silently selects the first animation in the GLB, which may be an unrelated action. Walking/running/swimming/jump/action behavior is managed through several mutable variables and callbacks in the world script rather than a defined state machine. Action and jump completion listeners, underwater transitions, and locomotion changes can compete for the same mixer/action state.

The GLB contains many clips; the runtime needs a semantic clip manifest and an explicit state controller, not a growing list of name guesses.

### High — model bounds are not a sufficient skinning test

The loader uses `Box3.setFromObject()` to determine the model's height before playback. Static geometry bounds do not prove the actual skinned pose is within those bounds. The diagnostics added to gameplay correctly go further by sampling `SkinnedMesh.getVertexPosition()` for the current pose, but that measurement is currently diagnostic-only and does not drive normalization or validation.

The normalization step should use a known neutral/rest pose and validate the deformed mesh bounds after skeleton updates. It must not blindly fit a model while it is in an arbitrary animation pose.

### High — failure fallback does not detect a visually broken successful load

The primitive fallback is only created when GLB loading throws or the scene root is missing. If the GLB loads but is tiny, inverted, off-camera, hidden, incorrectly bound, or severely deformed, the loader considers it successful and never activates the fallback. The application therefore needs explicit post-load validation, not only a network/load catch.

### High — remote characters are a separate renderer

Remote clients see capsules while the local player sees a GLB. Remote surface alignment and appearance do not match the local path. This should be unified after the local avatar is stable, while keeping the Colyseus payloads and server authority unchanged.

### Medium — asset loading and resource ownership are not centralized

Each preview and the gameplay page independently loads the same GLB. A shared asset service should own loading/caching and define clone/disposal rules. Skinned avatars must use a skeleton-safe clone strategy (such as Three.js `SkeletonUtils.clone`) rather than reusing one live skinned scene across multiple players. Shared immutable geometry/material assets and per-instance skeleton/mixer state need explicit ownership.

### Medium — diagnostics exist but are not yet an acceptance gate

The source exposes `CORE_AVATAR_DIAGNOSTICS()` and `CORE_RENDER_DIAGNOSTICS()`, including structural, transform, mesh, bone, and deformed-vertex information. This is useful and should be retained during the refactor. However, source inspection cannot establish what the user's browser actually displays, and the current branch has no recorded successful in-browser avatar acceptance test.

## Target architecture

Keep the public gameplay and network contracts stable. Move avatar presentation into small modules with clear inputs and outputs:

| Module | Responsibility |
|---|---|
| `player/avatar/avatar-asset.js` | Load/cache the canonical GLB and expose safe per-instance clones. |
| `player/avatar/avatar-profile.js` | One explicit model profile: source up/forward axes, units, canonical height, pivot/ground offset, and clip manifest. |
| `player/avatar/avatar-transform.js` | Convert the normalized model into the world avatar frame; own all scale, axis correction, and ground alignment. |
| `player/avatar/avatar-appearance.js` | Apply tint/saturation/brightness non-destructively to approved material channels while preserving authored PBR maps and material distinctions. |
| `player/avatar/avatar-animation.js` | Resolve semantic animation roles and run a priority-aware state machine with cross-fades and safe completion handling. |
| `player/avatar/avatar-instance.js` | Compose the world anchor, visual offset, GLB clone, mixer, and diagnostics for one character. |
| `player/avatar/avatar-renderer.js` | Create/update/destroy local and remote avatar instances from plain character presentation data. |
| `player/avatar/avatar-preview.js` | Shared preview setup used by character creation, roster cards, and gameplay validation. |

The exact file split can be adjusted during implementation, but these responsibilities must remain separate. Do not create empty placeholder modules.

### Canonical transform hierarchy

Use one documented hierarchy:

```
avatarWorldRoot        // position in planetary km; surface-aligned orientation
└── avatarModelRoot    // canonical scale and ground-contact correction
    └── gltfScene      // authored GLB hierarchy; no ad-hoc per-screen transforms
```

Only `avatarWorldRoot` follows gameplay movement and planetary orientation. Only `avatarModelRoot` applies the model profile's fixed unit conversion, forward-axis correction, and ground pivot. The imported GLB hierarchy is left intact so its skin and animation bindings remain predictable.

The model profile must explicitly define the authored forward/up convention and canonical target height. The implementation must not infer a new yaw correction separately in each screen.

### Canonical animation contract

Map GLB clips to semantic roles once, for example:

- `idle`
- `walk`
- `run`
- `jumpStart`
- `jumpAir`
- `jumpLand`
- `swimIdle`
- `swimMove`
- `survey`
- `mine`

Missing clips must produce a visible diagnostic and a safe fallback to a known neutral pose. Never choose the first arbitrary clip as idle. The controller must define state priorities (actions/jump/swim/locomotion), transition/cross-fade rules, interruption behavior, and cleanup of mixer event listeners.

## Implementation plan

### Phase 0 — Capture a reproducible baseline

Before changing transforms or assets:

1. Pull the latest branch and confirm the avatar asset URL returns HTTP 200.
2. Capture `CORE_AVATAR_DIAGNOSTICS()` and `CORE_RENDER_DIAGNOSTICS().avatar` from the actual broken gameplay page.
3. Record the GLB source bounds, static and deformed bounds, model/visual/world-root transforms, important bone world positions, active clip, camera position/direction, and browser load errors.
4. Capture the character creation preview and roster preview at their default camera positions for comparison.
5. Keep the existing GLB unchanged.

**Exit condition:** a baseline report identifies whether the failure is asset loading, skeleton deformation, axis/orientation, model scale/pivot, camera/frustum, material/lighting, or animation state.

### Phase 1 — Extract the loader without changing behavior

Move GLTF loading and structural inspection out of `world.js` into the asset/instance modules. Keep the same GLB, current transforms, current clip mapping, and same gameplay API. Add explicit load state and structured failure reasons.

**Exit condition:** the extracted loader produces the same measured transform/bounds as the baseline and the rest of gameplay still runs.

### Phase 2 — Establish and test the canonical transform

Define the GLB model profile once. Normalize from a neutral pose, validate deformed bounds, verify the feet/ground pivot, and separate model-space correction from planetary surface orientation. Test at multiple surface normals so a model that only looks upright at one world location cannot pass accidentally.

**Exit condition:** a complete, upright humanoid at the intended 1.8 m height is visible at the spawn point, with feet at the surface and no unexplained scale/rotation offsets. First-person and third-person cameras must both be valid.

### Phase 3 — Unify appearance and previews

Use the same asset instance and appearance code in creator, roster, and gameplay. Preserve authored textures and PBR materials; apply character appearance through a deliberate tint strategy that does not flatten every material or overwrite skin/clothing distinctions. Ensure preview and gameplay use the same canonical model profile and neutral pose.

**Exit condition:** the same character appearance and proportions match across all three screens.

### Phase 4 — Replace animation variables with a state controller

Create a semantic clip manifest, inspect all available clips once, and implement explicit locomotion, jump, swim, survey, and mining states. Add cross-fades and safe interruption/completion behavior. Log missing semantic clips rather than silently selecting arbitrary animations.

**Exit condition:** idle, walk, run, jump, swim, survey, and mining transitions can be exercised repeatedly without a stuck action, frozen pose, or conflicting mixer listener.

### Phase 5 — Use the same renderer for remote players

Render remote players with skeleton-safe GLB instances from the same avatar service. Apply remote appearance and surface-aligned transforms. Keep network messages plain JSON and preserve the existing Colyseus room, message names, payloads, sequencing, and server-authoritative movement.

**Exit condition:** two clients see the same humanoid representation, correct surface orientation, and smooth remote movement; join/leave/reconnect cleanup does not leak mixers, skeletons, materials, or textures.

### Phase 6 — Remove the old embedded implementation and lock acceptance

Remove duplicated preview loaders, primitive-only remote avatar creation, old gameplay avatar globals, and obsolete fallback paths only after the shared implementation passes. Keep a deliberate diagnostic fallback for genuine load failures, but do not treat it as a successful avatar.

Run syntax checks and actual browser tests. Record exactly which checks passed; source-level checks alone do not pass the avatar gate.

## Acceptance checklist

The avatar refactor is not complete until all of these are verified in the browser:

- [ ] GLB loads from the local asset path with no network or loader errors.
- [ ] One complete humanoid is visible; no missing, inverted, tiny, stretched, or edge-on body parts.
- [ ] Neutral pose bounds are finite and match the canonical height.
- [ ] Deformed skinned-vertex bounds remain plausible during every tested animation.
- [ ] Feet meet the terrain; the root remains correctly aligned to the local planetary normal.
- [ ] Turning and movement rotate the avatar around its surface-relative up axis.
- [ ] Idle, walk, run, jump, swim, survey, and mining transitions work repeatedly.
- [ ] Character tint/saturation/brightness are visible and do not destroy authored materials.
- [ ] Character creator, roster, and gameplay previews match.
- [ ] Remote clients render the same humanoid and orient correctly on the planet.
- [ ] Two-client Colyseus regression passes without changing the wire contract.
- [ ] Repeated entry/exit and player join/leave dispose resources without leaks.
- [ ] No new console errors or unhandled promise rejections occur.

## Explicit non-goals and protections

- Do not replace or regenerate `core-humanoid.glb` as the first step.
- Do not alter saved character records, appearance data, world IDs, world generation, planetary coordinates, or movement rules to compensate for a renderer defect.
- Do not change the Colyseus server, room names, authentication, message names, payloads, sequencing, or authority.
- Do not reintroduce Babylon.js or add remote JavaScript libraries.
- Do not claim the avatar is fixed until the browser acceptance checklist is actually exercised.

## Review conclusion

The avatar is not blocked by a proven bad GLB. It is blocked by an unverified and duplicated presentation pipeline: model loading, coordinate conversion, orientation, scaling, appearance, animation, and local/remote rendering are implemented in different places with different assumptions. The safest route is to retain the known asset, establish a measured baseline, then consolidate the runtime around one canonical avatar instance and one transform/appearance/animation contract.
