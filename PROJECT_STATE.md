# CORE — Project State

**Document purpose:** Authoritative continuity record for CORE Game 1.0.  
**Last updated:** 2026-11-28  
**Current release:** `0.1.253` (missing-item dependency-chain discovery and explicit sanitation)
**Latest user-reported QA:** `0.1.232` — 170 tests PASS. Flexible UI, resource icon viewer, floating Character Information and keyboard window toggles were accepted. CORE 0.1.237 Character Workbench universe-selection issue was reported by the user and is addressed in 0.1.238; browser confirmation remains pending.
**Latest assistant-run automated QA:** `0.1.253` — `php tests/run.php`: 239 PASS, 0 FAIL; PHP syntax checks PASS; `node --check assets/admin.js` PASS. These are local checks, not live Apache/browser verification.
**Latest implementation source:** CORE 0.1.253, based on the uploaded 0.1.252 source archive. The 0.1.238 managed-universe character refresh fix, 0.1.239/0.1.240 Crafting Workbench changes, and subsequent mining/content-management changes are retained.
**Repository:** `mudgw2/Core-Game`



### 0.1.227 — Resource-specific planetary spawns, heat fields, and hidden raw-material quality
- Replaced the generic planetary deposit list as the active surveying model with a small JSON-defined catalogue of hand-sample resources: iron ore, copper ore, aluminum ore, silicate ore, crystalline gemstone, and radioactive mineral.
- Players must explicitly select a resource before surveying or hand-sampling. Every resource has an independent deterministic spherical heat field keyed by world seed, world identity, resource identity, and spawn-cycle identity. The map remains stable during a cycle and changes when the next cycle begins.
- Spawn cadence is a provisional, JSON-configurable 14 days (currently permitted 1–90 days); this is not a final balance decision. Spawn quantities, active-spawn chance, QL range, and field scales are configured per resource.
- Concentration controls hand-sampling quantity. The server uses the selected row/column from the character's saved map; zero concentration yields zero and performs no inventory, depletion, ledger, XP, or revision mutation. Mining skill adds its existing bonus only after a positive concentration-derived base.
- Each resource spawn stores a hidden Quality Level (QL) plus initial material characteristics (overall quality, conductivity, shock resistance, unit toughness). QL and characteristics are persisted in the spawn and separate raw-resource lots but are removed from public deposits, inventory lot projections, and general character API responses. Resource QL does not alter extraction quantity. Resource analysis/discovery is a later feature.
- Resource lots remain separate so spawn provenance and future QL/statistics can be preserved; the current inventory display still reports QL as undiscovered. No crafting formulas, XP economy, resource analysis, refining stages, manufacturing recipes, or final-product QL propagation are implemented yet.
- Low-QL materials remain intentionally useful for future crafting practice/XP progression; higher-QL resources will be sought for superior manufactured quality, durability, and selected product characteristics. XP rules and output-quality formulas are not decided.
- Current collection is hand-sampling/panning, not pickaxe mining. The avatar action uses a generic hand-interaction/pick-up clip fallback; a bespoke kneeling, sampling, or panning animation and physical tool props remain future work.
- Item double-click opens a separate movable/resizable Item Details window; the inventory window remains separate. The camera now permits a much closer third-person zoom stop before wheel input switches to first-person. First-person horizontal panning remains deferred.
- Assistant-run QA: 205 CLI tests PASS, 0 FAIL; 168 browser/API QA checks PASS, 0 FAIL; PHP/JS syntax and project JSON validation PASS. Browser runtime QA remains outstanding.

### 0.1.226 — Heat-weighted extraction, movable UI, and item details
- Mining heat-map cells are selectable. The extraction request submits the selected row and column; the service reads the actual concentration from the character's latest persisted survey map.
- Requested yield is scaled by selected-square concentration. The existing Mining-skill bonus is applied proportionally only after a non-zero heat-adjusted base yield. A 0% square returns `no_concentration`, yields zero units, and does not deplete a vein, modify inventory/ledger, award Mining XP, or advance the character revision.
- The Prototype extraction actions disclosure preserves its user-controlled open/closed state after extraction refreshes.
- Removed avatar-generated swimming ripple rings and avatar-centred shader disturbances. Ordinary water waves, shoreline surf/foam, and environmental reflections remain.
- Skills, Mining and Inventory windows support title-bar dragging and bottom-right resizing. Their positions and dimensions are saved in browser local storage per character.
- Inventory remains a 60-cell presentation grid, now with more readable item labels. Occupied items can be selected and double-clicked to open details; a Details button provides an alternate path. Details read the existing item catalogue and show category, ID, quantity, description, characteristics, latest available acquisition source, and a not-yet-defined value.
- No container model, final stack rules, resource values/economy, physical deposit placement, equipment requirements, or persistent world data migration is introduced.
- Assistant-run QA: 201 PASS, 0 FAIL. Browser behavior and Apache/session/API interaction remain pending user QA.
- First-person horizontal mouse panning remains deferred and unresolved.

### 0.1.225 — Surveying and inventory presentation
- Added compact right-side Skills, Mining/Surveying and Inventory panels, a 60-cell grid, deterministic spherical heat-map sampling, skill-scaled survey range, persisted scan regions, and avatar survey/extraction action clips.
- Assistant-run QA: 198 PASS, 0 FAIL. User described this as a good start and requested the 0.1.226 interaction refinements.
- Physical resource deposits, equipment/tool models, tool requirements, container capacity, extraction economics, and browser QA remain outstanding.


### 0.1.224 — Initial Skills & Mining vertical slice
- Added editable skill definitions for Surveying, Geology, and Mining (`config/content/skills.json`). Character progress is lazy/defaulted for legacy characters and is stored only when gameplay awards XP; reading a skill sheet does not migrate or rewrite a character record.
- Added levels 0–5 with a rising XP threshold of 100 × (current level + 1). Skill XP awards are applied inside the caller's existing character transaction.
- Added deterministic resource deposits derived from each generated world's stable seed and identity (`config/content/mining.json`). Gas giants are excluded from conventional surface mining.
- Added character-bound survey and extraction services. Surveys award Surveying and Geology XP; extraction awards Mining XP, adds resources to the character inventory and ledger, and updates deposit depletion in the same revision-checked character-record transaction.
- Added Skills and Planetary Mining panels to the test-world menu, plus account/CSRF-guarded player API routes.
- Prototype limits are explicit: deposits are displayed as world-region records rather than physical 3D nodes; extraction is not proximity-gated; and depletion is per character, not globally shared by all players. Equipment requirements, active skill checks, scan integration, and physical mining interactions remain future work.
- Preserved the 0.1.223 planetary environment baseline. The 0.1.223 `clamp` startup hotfix is carried forward. First-person horizontal mouse panning remains deferred and is not claimed fixed.
- Assistant-run QA: 195 PASS, 0 FAIL. Browser QA of the skills/mining panels and live API flow remains outstanding.

### 0.1.216 — Beach Viewer wave shader adaptation
- Replaced the prior colour-only sine-band approximation with the actual `Water_WaveShape` / `Water_GetWaves` multi-octave wave construction from `Amank12721/Babylonjs` (`water-shader-complete.html`), adapted to three overlapping spherical projections to avoid a longitude seam.
- Moved close-range wave displacement into the vertex shader and attenuated it using the existing shallow-water/shoreline vertex mask so displacement falls to zero at the coast. Removed the competing close-range CPU vertex deformation and normal rebuild; the distant-ocean path remains unchanged.
- Retained procedural broken foam, depth tint and view-angle highlights in the fragment shader. The demo's authored Blender vertex groups/morph targets are not present in CORE's procedural mesh, so their controls are represented by CORE's existing computed shoreline mask rather than pretending the authored weights exist.
- This update targets water rendering only. It does not claim to fix the separate jagged shoreline/coastal elevation defect. Browser shader compilation, appearance, seam behaviour, grounding and FPS require user verification.

### 0.1.215 — Procedural local ocean rendering
- Replaced the close-range local-water `StandardMaterial` and CPU-updated foam vertex colours with a dedicated Babylon.js `ShaderMaterial`.
- Added layered directional wave bands, finer procedural surface variation, moving specular-like highlights, shallow/deep water tinting, a view-angle Fresnel contribution, and broken irregular foam crests restricted by the existing shallow-water vertex mask.
- Water animation is driven by a time uniform; the local-water vertex colours carry the existing shallow-water mask in alpha. This removes the previous per-frame CPU foam-colour loop and avoids adding geometry or tessellation.
- Existing shoreline clipping, sea-level boundary vertices, terrain field, land mesh, grounding calculations, and distant-ocean implementation remain unchanged.
- Browser shader compilation, visual quality, shoreline appearance, grounding, and FPS require runtime verification. This update does not claim to solve the outstanding jagged shoreline/coastal-elevation QA failure.

### 0.1.214 — Explicit shoreline datum and shallow-water surf
- Fixed the remaining shoreline seam risk: a bisection-derived boundary normal is no longer reclassified to determine the land vertex height. Floating-point rounding could classify a nominal shoreline vertex as ocean and apply ocean-depth elevation to the land mesh, creating large exposed triangular faces.
- Land and water clipping now carry explicit shoreline-vertex metadata. Both sides place those vertices on the same exact sea-level radial datum; non-boundary terrain vertices retain their normal sampled elevation.
- Added lightweight, throttled, world-space animated foam crests in the shallow-water band. Foam is vertex-colour driven and layered over the existing wave deformation; it does not use fluid simulation, new meshes, or increased tessellation.
- Preserved the 0.1.213 water material/presentation, fixed planetary patch, terrain field, inland relief, and character-grounding logic.
- Browser shoreline, surf appearance, grounding, and FPS still require user verification.

### 0.1.213 — Shared local shoreline topology and visible water
- Rebuilt the close-range water surface from the same fixed tangent-grid triangles used by the close-range land patch. Land and water now clip the same source triangles using the same deterministic hydrographics boundary calculation, replacing the mismatched coarse global-ocean boundary as the visible near-field shoreline.
- Matched the local land and water coastline datum to avoid a geometric gap at the boundary; the local water surface receives a minimal 1 m rendering offset above the distant ocean surface to avoid depth fighting.
- Added the same modest-cadence procedural wave deformation to the local water surface, with zero wave displacement at the coastline and increasing displacement offshore.
- Increased water emissive contribution so the water remains perceptible in dark planetary lighting.
- Preserved the deterministic hydrographics field, terrain generator/persistent data, inland relief formulas, local patch dimensions/resolution, character grounding calculations, and existing global ocean as the distant fallback.
- JavaScript syntax validation passed. Automated QA, browser visual QA, grounding, and frame-rate verification remain pending. This is a candidate fix, not a user-confirmed resolution.

### 0.1.212 — Failed coastal-transition candidate
- Widened the deterministic land-elevation transition and damped close-range relief near the shoreline.
- User QA: 164 PASS, 1 FAIL. The ordinary-coastline gradual-elevation test failed; runtime screenshot also showed jagged geometry, dark wedges, and no convincing visible water.
- Retain as a failed experiment, not an accepted terrain baseline.

## 1. Project overview

CORE is a personal, single-player-first science-fiction sandbox inspired by EVE, Astrox Imperium, Starfinder 1E, and Traveller. It prioritizes stable, extensible backend/data architecture while progressively building a playable game. It is not intended to be an MMO.

Core goals include deterministic universe generation, character/universe assignment, star-by-star travel, detailed worlds, exploration/scanning, settlements, ships/crew, industry, piracy, bounty work, and persistent discoveries and changes.

## 2. Current verified baseline

CORE `0.1.154` is the latest user-confirmed stable baseline before the 0.1.155 candidate.

- User reports: **PASS — 162 tests passed**.
- User runtime confirmation: planetary clock works; multiplayer surface movement now changes longitude as well as latitude; user reports the movement issue is resolved.
- Assistant local regression run against the assembled 0.1.152 source: **145 passed, 0 failed**. This is a separate local result and must not replace the user's 162-test result.
- Assistant ran `php tests/run.php`; browser visual QA was not performed by the assistant. User did confirm runtime behavior for the clock and movement.

## 3. Latest release milestones

### 0.1.151 — Server-authoritative simulation clock and spherical movement
- Server-owned persistent simulation clock associated with universe/world.
- Authenticated clock synchronization and time adjustment API.
- Client synchronization/interpolation rather than browser-owned elapsed time.
- User subsequently confirmed the time behavior works.

### 0.1.153 — Development continuity and systems audit
- Added/updated `PROJECT_STATE.md`, `CORE-DESIGN-PRINCIPLES.md`, and `CORE-ROADMAP.md` as durable project continuity documents.
- Audited current world generation, astronomical presentation, character/gameplay, module infrastructure, and multiplayer foundations.

### 0.1.152 — Multiplayer planetary movement axis fix
- Client projects world-space movement onto local planetary east/north tangent directions.
- East/west maps to server strafe/X; north/south maps to server forward/Z.
- User confirmed longitude now changes correctly in the shared world and reports the full game test PASS — 162 tests.

### 0.1.155 — Visible world interaction improvements (candidate)
- Added spacebar jumping with a local spherical-surface normal arc and gravity-driven return. In shared worlds this is a client-side visual jump; server-authoritative jump replication is not yet implemented.
- Added a player-accessible World Environment briefing on `V`, displaying available world properties and clearly labelling missing/uncharacterized data.
- Strengthened starfield visibility with explicit alpha blending, a dedicated rendering group, night visibility control, and reduced night ambient fill. Runtime visibility still requires user browser verification.

### 0.1.154 — Deterministic physical world estimates and multi-moon orbits
- World profiles now include deterministic estimated physical properties: radius, mass, surface gravity, rotation period, and axial tilt. These are explicitly estimates, not measured astrophysical values.
- World profiles generate zero to three deterministic moon records (gas giants receive at least one), with stable IDs, approximate diameters, orbital radii, periods, inclinations, and phases.
- Astronomical presentation creates all supplied moons and advances their orbital positions from the server-authoritative simulation elapsed time. Visual orbital radii are compressed for readability.

### 0.1.166 — Camera-view-aligned lunar presentation arc
- Runtime diagnostics showed generated moon meshes and materials were healthy, but the active camera was pitched approximately 44 degrees below the local surface tangent. A horizon-anchored moon arc therefore fell outside the camera's vertical field of view.
- The visual lunar arc now uses the active camera's forward and screen-up axes, and constrains orbital-phase presentation to a compact forward-facing arc so moons remain in the current view.
- Generated moon records, orbital period, phase, inclination, radius, and authoritative simulation-clock progression remain unchanged. This is explicitly a camera-relative presentation model, not a physically accurate orbital path.
- Assistant local regression suite: 156 passed, 0 failed. JavaScript syntax and PHP syntax passed. Browser visual verification remains pending.

### 0.1.169 — Moon depth-test and render-order safeguard
- Keeps the existing geometric-horizon placement model.
- Forces opaque moon materials to bypass depth testing and render after terrain, because 0.1.168 diagnostics showed active, in-frustum moon meshes but no visible pixels.
- Adds diagnostics for material depth state, geometry presence, and active-camera identity.
- Browser visual verification remains pending.

### 0.1.168 — Geometric horizon and moon render-path visibility
- Moon altitude is checked against the actual tangent horizon of the planetary sphere at the camera altitude, rather than assuming the local tangent plane is the visible horizon.
- Moon materials are self-lit, independent of local terrain/night-side lighting, and render in a dedicated group after terrain.
- Diagnostics now report scene membership, active-mesh participation, material readiness, rendering group, layer-mask compatibility, and geometric-horizon clearance.
- Browser pixel-level visibility remains unverified; the new diagnostics are intended to identify whether Babylon actually submits the moons for rendering.

## 4. Current architecture inventory

### Universe and worlds
- PHP OOP/MVC with JSON/flat-file persistence.
- Deterministic `WorldGenerator` derives 1–9 UWP-style world profiles from universe/system seeds and stable system identity.
- `PlanetaryGeographyGenerator` creates deterministic world geography from world seed and UWP, including physical radius/diameter/circumference, a spherical-surface model descriptor, and a legacy axial-hex demonstration map.
- Geography includes water, plains, hills, mountains, deterministic population centers, and spaceport locations.
- Geography API persists the first generated baseline without overwriting established geography.
- This is an initial geography foundation, not yet a detailed multi-layer planetary simulation. Climate, geology, hydrology, biomes, resource deposits, and detailed global terrain remain future work.

### Astronomical environment
- `player/astronomical-environment.js` consumes star/system data and renders star descriptors, a deterministic background starfield, central-body presentation, and a planetary light/sky cycle.
- Legacy binary systems may receive a deterministic presentation companion without modifying saved universe records.
- World profiles now contain deterministic estimated physical properties and up to three generated moon records with orbital parameters. The renderer supports multiple moons and advances their positions using the authoritative simulation clock. This is a presentation-scale orbital model; it is not yet a full N-body or gravitational simulation.
- Persistent planetary time is server-authoritative through `api/world-clock.php` and `app/Simulation/SimulationClock.php`.
- Further work: coherent multi-star positioning/orbits and physical moon orbital behavior tied to generated system/world data.

### Planetary movement
- Babylon.js spherical surface environment in `player/planetary-environment.js`.
- Local/offline movement uses spherical tangent movement.
- Shared-world movement is server-authoritative through Colyseus and now converts client movement into local east/north components before transmission.
- User confirms longitude and latitude movement work after 0.1.152.
- Spacebar jumping is implemented as a client-side visual arc along the local surface normal. The authoritative multiplayer position remains on the surface; remote jump-state replication and collision-aware jump physics remain future work.

### Character and gameplay
- Character creation, data-driven attributes/species/roles, lifepath, inventory, crafting, fitting, scanning, discovery/investigation, and travel services exist.
- Initial general skill progression (Surveying, Geology, Mining) is implemented in 0.1.224 with JSON definitions and character-persisted XP/levels; broader skill checks and requirements remain future work.
- The 0.1.224 Mining module provides deterministic world-region deposits, survey/extraction, inventory/ledger rewards, and per-character depletion. Physical resource nodes, proximity, tools/equipment, scan integration, and universe-global depletion remain future work.

### Modules
- PHP module registration/dependency framework exists (`ModuleInterface`, `ModuleRegistry`, `ModuleContext`, `ServiceContainer`).
- Existing default modules include runtime, universe, characters, skills, mining, data management, and content modules.
- The module framework is infrastructure; a player-facing optional Planet-Tech/gameplay module ecosystem with CORE Base fallbacks remains future design/implementation work.

### Multiplayer
- Colyseus 0.16 server foundation, authenticated universe rooms, token grant, remote player snapshots, and movement synchronization exist.
- Basic player connect/disconnect and copy-key controls exist in gameplay UI.
- More systematic developer-only multiplayer test controls are still needed.

## 5. Development priorities

Development follows the balanced incremental approach recorded in `CORE-DESIGN-PRINCIPLES.md` and `CORE-ROADMAP.md`.

Near-term priorities:
1. Validate and extend the new Skills & Mining vertical slice: test saved progress, survey/extraction, inventory, revision safety, and character lifecycle behavior in the browser.
2. Extend mining from world-region records toward spatially located deposits and proximity-based surface/asteroid interactions.
3. Add equipment/tool requirements and meaningful skill checks; connect survey/mining with existing scan/discovery systems.
4. Continue richer world-level geology and natural resource distribution without changing generated baselines or persistent world data unexpectedly.
5. Add developer-only multiplayer test controls and conduct more systematic multi-client testing.
6. Continue character/environment iteration, then use the user's Penpot files for a serious UI pass when supplied.
7. Return to the deferred first-person horizontal mouse-look issue in a separate camera-focused correction.

Technology Level advancement remains deliberately deferred, but TL is a cross-cutting future design constraint for worlds, species/roles, equipment, infrastructure, services, and capabilities.

## 6. Development and delivery rules

- Do not modify the live installation or push GitHub unless explicitly requested.
- Work from the latest verified source plus sequential patches; avoid repeated full-project uploads when the source is already available and synchronized.
- Deliver focused ZIP patches with project-relative paths.
- Exclude storage/player data, accounts, secrets, logs, backups, and generated universe/character state.
- Preserve backward compatibility and existing player data.
- Run real regression tests and syntax checks; report exact results and distinguish assistant-run checks from user-reported QA.
- Keep `PROJECT_STATE.md`, `CORE-DESIGN-PRINCIPLES.md`, and `CORE-ROADMAP.md` current as part of development releases.
- Do not implement changes merely because a bug or idea is discussed; wait for explicit authorization. The current user authorization is for this next incremental development update.

## 7. Environment and workflow

User develops locally on a Proxmox-hosted Apache environment with a Samba development share and VS Code. GitHub repository `mudgw2/Core-Game` is primarily backup/source control. Prefer local/server-side development and free/open-source/self-hosted tooling.


## CORE 0.1.156 — Visible Character and Planetary Presentation

- Stable release candidate: 0.1.156 (pending user runtime verification).
- Connected the humanoid GLB `Jump_Start`, `Jump_air`, and `Jump_Land` clips to the existing spherical-gravity jump arc. Physics and animation are separate states; missing clips fall back without disabling jump physics.
- Reworked the night starfield into 720 larger camera-facing emissive sprites with explicit additive blending and night visibility.
- Increased deterministic terrain elevation/depth relief and separated terrain colors to make planetary surface variation more legible.
- User runtime confirmation is pending. Automated QA result is recorded in `qa/QA-RESULTS-0.1.156.txt`.


## CORE 0.1.157 — Animation Blending and Screen-Space Night Sky

- Character animation groups now enable Babylon.js pose blending (`enableBlending`, `blendingSpeed`) for locomotion and jump transitions. The existing takeoff, airborne, and landing clips remain connected to spherical-gravity jump physics.
- Replaced the unverified 3D star sprites with a deterministic transparent `DynamicTexture` rendered by a dedicated background `BABYLON.Layer`. This removes dependence on world-space star placement, camera clipping, billboard orientation, and scene depth ordering.
- Star layer opacity follows the existing calculated night visibility; the layer and texture are disposed with the astronomical environment.
- Added regression assertions for the screen-space star layer, deterministic texture population/disposal, and animation blending.
- Automated checks are recorded in `qa/QA-RESULTS-0.1.157.txt`. Browser/runtime visual verification is still required; do not treat the stars or animation quality as user-confirmed until tested in-game.


## CORE 0.1.158 — Jump Animation Playback Regression Correction

- Removed the per-AnimationGroup blending settings introduced in 0.1.157 after user runtime testing showed that locomotion and jump animations were broken.
- Restored the previously established Babylon.js AnimationGroup stop/start playback path for locomotion and one-shot jump clips.
- Preserved the 0.1.157 screen-space deterministic night-sky implementation.
- Jump physics, takeoff/airborne/landing clip selection, and the existing completion callbacks remain separate and unchanged.
- This is a corrective playback restoration, not a claim that transitions now crossfade smoothly. Browser verification is required; specifically test idle, walk, run, takeoff, airborne, landing, and return to locomotion.
- User-reported 0.1.157 automated QA: 162 passed. Assistant-run 0.1.158 QA is recorded separately in `qa/QA-RESULTS-0.1.158.txt`.


## 0.1.158 — Jump animation playback correction

- Removed the per-AnimationGroup blending settings introduced in 0.1.157 after user runtime testing reported broken locomotion and jump animations.
- Restored the established Babylon.js AnimationGroup stop/start playback path while preserving jump physics and takeoff/airborne/landing clip selection.
- Assistant-run tests: 152 passed, 0 failed. User runtime confirmation is not present in the current project record.

## 0.1.159 — Moon visibility and 1337 System 01 test coverage

- Fixed an undefined `moonAngle` reference in the per-frame moon update; this could throw and abort astronomical rendering on worlds with moons. Moon mesh rotation now uses the defined `phaseAngle`.
- Reframed moon positions into a stable local sky coordinate frame derived from the entry camera heading and local surface normal. This addresses the previous global X/Z orbit plane, which could place moons behind terrain or outside the default view.
- Increased moon visual size/readability and widened the planetary camera field of view for a near-horizon moon arc. The sky frame remains fixed after initialization so camera panning can move away from and back toward the moons.
- Universe 1337 / Constellation 01 / System 01 retains its original moon data for Worlds 01-1, 01-2, 01-4, and 01-5. Deterministic test moons are added only to previously moonless Worlds 01-3 and 01-6. The override is scoped to the exact universe seed and system ID and does not alter saved universe records.
- Assistant-run tests: 153 passed, 0 failed. JavaScript/PHP syntax checks pass. Browser visual/runtime QA was not performed; user verification is required.
- The user-reported 162-test PASS applies to 0.1.157 and must remain distinct from assistant-run test totals for later patches.


## 0.1.160 — Jump phase reliability and planetary camera inspection

- Fixed multiplayer idle animation selection so stationary server-controlled movement no longer replaces an active takeoff/airborne/landing animation every frame.
- Changed the takeoff-to-airborne handoff to occur at the physical jump apex. This prevents a long authored takeoff clip from delaying or suppressing the airborne clip; jump physics remains authoritative.
- Expanded planetary ArcRotateCamera pitch limits so mouse drag can look above the horizon and toward the ground.
- Added an `F` camera toggle between the normal third-person framing and a close over-the-shoulder view. Mouse-wheel zoom remains available. Terrain clearance remains enforced with a lower safe camera-height threshold for close viewing.
- Raised the deterministic moon presentation arc from a very low near-horizon band to a more discoverable altitude while retaining each moon's phase, period, and inclination-driven variation. This is a presentation adjustment, not a change to physical orbital data.
- Preserved the 1337 / Constellation 01 / System 01 deterministic test moons and the 0.1.157 screen-space star layer.
- Automated tests and syntax checks are recorded in `qa/QA-RESULTS-0.1.160.txt`. Browser visual/runtime QA has not been performed; user verification is required for animation quality, camera feel, moon visibility, and Constellation view stability.


## 0.1.161 — first-person camera and moon visibility correction

- Add a distinct first-person camera mode. Mouse-wheel zoom can enter first-person automatically; `F` cycles third-person → close → first-person → third-person. The player model is hidden while the camera is at eye height, and terrain-clearance clamping is bypassed only in this mode.
- Restore the close/third-person terrain safety behavior when leaving first-person. Scrolling outward exits first-person before the camera can pass through the surface.
- Reframe moon presentation to a low local-horizon arc because the previous 0.1.160 altitude placed moons above the default downward-looking camera frustum. Increase visual diameter/emissive readability, explicitly keep moon meshes active/visible, and extend the camera far plane. Orbital phase and period remain data-driven.
- Automated assistant QA: `php tests/run.php` — **154 passed, 0 failed**; JavaScript syntax checks passed for both changed player scripts; PHP syntax checks passed.
- Browser visual/runtime QA has not been performed. User verification is required for first-person entry/exit, mouse look, moon visibility on World 01-1 at night, and continued jump behavior.


## CORE 0.1.164 — browser shortcut preservation

- Corrected the gameplay `keydown` handler so Ctrl-, Command/Meta-, and Alt-modified key events are ignored by game shortcuts. This prevents Ctrl+C from being treated as the unmodified `C` character-information shortcut, and protects other browser/OS shortcuts from gameplay keybindings.
- Existing editable-target exclusions remain in place for contenteditable elements, inputs, textareas, and selects.
- This release does not change moon rendering or diagnostic content; it fixes the keyboard conflict encountered while trying to copy diagnostic information.
- Assistant-run regression and syntax results are recorded in `qa/QA-RESULTS-0.1.164.txt`. Browser runtime verification is pending.


## CORE 0.1.165 — active-camera moon presentation frame

- Replaced the one-time frozen moon sky basis with a local tangent frame rebuilt from the active camera direction on each astronomical-environment update.
- The prior basis was initialized from the first post-spawn camera heading and then remained fixed. The supplied runtime diagnostics showed the camera looking almost directly along negative Z while the moon sat almost directly along positive Z, behind the camera.
- Moon orbit phase, period, inclination, radius, generated world data, mesh/material properties, and simulation clock remain unchanged. This is a presentation-coordinate correction only.
- Added CLI and browser QA source-regression checks ensuring moon placement uses the current camera-forward tangent and does not retain a frozen `this.moonSkyBasis`.
- Assistant verification is recorded in `qa/QA-RESULTS-0.1.165.txt`. Browser visual runtime verification remains pending; user must confirm whether the moon is now visible.
## Documentation layout

- All `INSTALL-*.txt` instructions are stored in `install/`.
- Update manifests, patch notes, and deletion manifests are stored in `update/`.
- Hotfix notes are stored in `hotfix/`.
- QA reports remain in `qa/`; release notes remain in `release/`; historical changelog entries remain in `changelog/`.
- Keep the project root free of release/QA/update/hotfix instruction files.

### 0.1.167 — Planetary-horizon constrained lunar presentation
- Replaced the camera screen-plane moon frame with a local planetary sky frame.
- Camera heading is projected onto the local surface tangent plane; moon elevation is measured along the outward surface normal.
- Lunar presentation now maintains a positive local-horizon altitude, avoiding placement through the planet when the camera pitches downward.
- Added per-moon `aboveLocalHorizon` runtime diagnostic.
- Generated moon records and simulation-clock-driven phase progression remain unchanged. Visual path remains a presentation arc, not a physically accurate orbit.
- Automated and browser/runtime verification are pending user testing.


## 0.1.170 — Moon diagnostic visualization

Diagnostic moon markers (cyan/orange) and apparent orbital-path tubes are enabled by default. `setMoonDebugVisuals(false)` disables the diagnostic presentation and restores normal moon materials for a future settings control. This release is for visual diagnosis; actual browser visibility remains unverified.


## 0.1.178 — Persistent diagnostics subsystem
- Added opt-in browser diagnostic collection and JSON export/submission from both gameplay navigation and the full-screen Planetary Test World.
- Browser capture includes JS errors/rejections/console errors, WebGL context events, connectivity/visibility changes, browser/canvas/WebGL details, and snapshots of the primary Babylon scenes and cameras.
- Added authenticated, CSRF-protected report intake at `api/diagnostics-report.php`; reports are size-limited, throttled, stored under protected `storage/diagnostics/`, and retained to 100 files.
- Existing PHP warning/exception/fatal capture remains; persistent log files now rotate at 5 MB with three generations retained. Log entries include CORE version, request ID, request method/path, and a non-reversible session fingerprint.
- Automated source checks and PHP/JS syntax checks are required before packaging. Actual Apache write permissions and browser-to-server report submission remain runtime checks for the user.


## CORE 0.1.179 — Universe navigation and celestial visibility

- Reworked the player map hierarchy so the initial Universe View displays all Constellations, with labeled 3D constellation markers, system counts, and inter-constellation links where navigation data supports them. Selecting a constellation opens its Constellation View; the Back to Universe View control is visible only in that child view.
- Added a contextual Universe View action and a Constellation list; the main action changes to View Selected System in Constellation View.
- Enlarged planetary moon meshes, separated apparent sky lanes, brightened debug materials, and increased orbit-tube thickness so both moons and their paths are intentionally conspicuous. These are visual presentation adjustments; generated orbital records and authoritative simulation timing are unchanged.
- Kept a faint screen-space starfield visible outside full night conditions; terrain continues to occlude sky objects below the planetary horizon. Diagnostics now include star-layer state, moon scale, and screen-space moon separation.
- Repositioned the planetary diagnostics control to a collapsed bottom-left panel, away from the existing bottom-right connection/status HUD.
- Added hover identification for System View planets and moons, including the parent world name/ID for moons.
- Retained the 0.1.178 persistent server/browser diagnostics subsystem and the permanent Constellation-grid removal.
- Assistant-run QA: `php tests/run.php` — 169 passed, 0 failed. PHP syntax checks passed for changed PHP files; Node syntax checks passed for changed JavaScript files. Browser rendering/visual QA has not been performed and remains user-verifiable.


## 0.1.180 — Hierarchy labels and planetary visibility correction
- Map billboard textures now explicitly flip their V scale so Universe and Constellation labels render upright.
- Constellation View now displays each star system name and world count, with larger markers and expanded framing.
- Universe constellation labels use separated offsets and a wider coordinate scale; the redundant Back to Universe View button and handler are removed.
- System View displays persistent labels above planets (name + UWP) and moons (name + parent world), in addition to hover identification.
- Planetary moons are presented closer to the camera with larger apparent scale; moon orbit paths are thicker and brighter, and the visible lanes are separated. This is still a camera-relative presentation model.
- Browser/runtime visual verification remains pending. The dark sky obstruction reported by the user is not declared fixed without runtime evidence.


### 0.1.181 — White moon visibility proof
- Changed the planetary moon debug material to pure white, strongly emissive, unlit surfaces.
- Placed 3D moon meshes and orbit tubes in the final rendering group.
- Added a screen-space overlay above `worldCanvas`, projected from each live moon mesh through the active camera. It draws large white circles, dark outlines, `MOON 1` / `MOON 2` labels, and white orbital traces. This overlay is independent of Babylon scene depth and mesh occlusion.
- Added `moonProofOverlay.visibleMoonCount` diagnostics. A zero count means the moon positions are not projecting into the active viewport; a positive count with no visible overlay would indicate a DOM/CSS layering issue.
- The overlay is disposed with the astronomical environment. Generated moon data and simulation-clock progression are unchanged.
- Assistant QA: 170 passed, 0 failed; PHP and JavaScript syntax checks passed. Browser visual confirmation remains pending. The white proof overlay is intentionally temporary and is not the final moon art.


## CORE 0.1.182 — Planet-fixed 3D moon correction
- Replaced camera-relative moon placement with a fixed planet-space orbital frame defined by the planet's fixed world axes. The live camera no longer participates in calculating moon world positions.
- Actual moon meshes are positioned around the planet origin using generated orbital radius and inclination; full 3D orbit tubes use the same basis and radius.
- Moon orbital phase continues to advance from simulation elapsed time and each moon's orbital period.
- Removed the screen-space SVG proof overlay. Bright white emissive 3D moon meshes and depth-independent 3D orbit tubes remain enabled for development visibility.
- Diagnostics expose `worldAnchored`, `cameraRelative`, `orbitalRadiusWorld`, `orbitCenter`, and `orbitPlaneNormal`.
- Browser acceptance is pending. User must verify that camera turns move the moons naturally across the view, and simulation time advances the moons along their visible 3D paths. Depth bypass may show far-side moons through the planet during this temporary development phase.


## CORE 0.1.193 — Persistent Fractal Planetary Terrain

- Each world now has a persistent editable terrain definition in `storage/data/world_terrain/<world-id>.json`. It is created atomically when missing and never regenerated over an existing valid definition.
- Terrain definitions store a deterministic terrain seed, generator version, hydrographics target, elevation scale, continental/regional/mountain/detail frequencies, domain-warp strength, and authored modifications rather than a giant baked heightmap.
- The planetary renderer consumes the persisted parameters and uses spherical domain-warped fractal noise for continental shapes, regional hills, ridged mountains, and fine detail.
- The modification schema supports mountain features, volcanoes, meteor craters, and elevation stamps. A meteor shower can be represented as multiple crater records.
- Climate is persisted independently in `storage/data/world_climate/<world-id>.json`; temperature/moisture parameters are not conflated with elevation. Elevation lapse rate is represented as a climate input.
- Existing geography and spherical movement interfaces remain in place. Terrain sampling continues to feed player ground positioning and camera clearance. Browser verification remains pending.
- A graphical elevation preview/editor is explicitly deferred to the next terrain-development stage; JSON remains the authoritative asset and can be edited directly in the meantime.


## CORE 0.1.200 — Horizon-spanning terrain and multi-scale landforms

- Made player-centered terrain patch coverage scale with planet radius and the maximum third-person camera height (24 km), with an additional 100 km margin; typical worlds receive roughly 600–1,500 km of square terrain coverage. This addresses the straight, nearby terrain boundary seen in the 0.1.199 runtime screenshot.
- Set patch resolution to 256 subdivisions; world-size-dependent spacing remains suitable for the broad landform scales.
- Replaced the overly subdued two-scale local relief with three smooth scales: broad regional rises, rolling mid-scale terrain, and restrained fine breakup. Plains retain lower amplitude; hills and mountains receive progressively stronger relief.
- Kept the persisted global elevation exaggeration bounded at 2.75×; close-range landform readability comes from the multi-scale relief field rather than globally amplifying every elevation category.
- Extended Babylon's camera far plane dynamically beyond the planet radius. The patch boundary, not the old camera far plane, was the likely cause of the visible straight horizon; browser confirmation remains pending.
- Updated terrain QA assertions and the centralized release version.
- Local automated test suite and syntax checks must be recorded separately from user browser verification.


## CORE 0.1.201 — terrain relief, patch visibility, and frame pacing

- Current release candidate: 0.1.201. Built by applying the supplied incremental 0.1.197–0.1.200 patches to the complete `admin(6).zip` source tree.
- Terrain seed initialization now hashes the full persisted seed string; labeled `WLD-`/`SYS-` seeds no longer collapse to zero via hexadecimal-prefix parsing.
- Terrain local relief uses broader deterministic spatial scales and stronger class-based amplitudes; the near patch is 320 subdivisions and the coarse planet sphere is 128 segments.
- Important patch/sphere correction: local relief receives a small positive offset that fades to zero at the patch edge. This prevents negative local patch elevations from being hidden behind the coarse sphere while movement still samples them.
- Terrain noise work was reduced by using single-octave lattice samples for the local landform/warp fields, sharing regional/ridge samples, and recentering the patch only after 6 km of movement.
- Static planetary moon orbit tubes are updated once after their orbital plane/radius are available, not rebuilt each frame. Celestial positioning and the accepted 0.1.190 fog-isolation behavior remain unchanged.
- The 0.1.200 user QA reported 162 PASS / 3 FAIL. Two failures were stale source assertions (entity metadata marker and finite-safe foot offset); the moon failure expected an obsolete camera-relative sky basis even though the current source uses fixed planet-space orbital axes. QA checks were updated to match the actual current architecture.
- Assistant-run verification for 0.1.201 must be recorded in `qa/QA-RESULTS-0.1.201.txt`. Browser visual/performance confirmation remains pending and must come from the user runtime test.


## CORE 0.1.217 — Head-submersion swimming animation

- The local avatar resolves a dedicated swimming clip from the imported GLB animation groups and locates the humanoid head bone.
- Each gameplay frame compares the head's world-space radial distance with the procedural ocean datum at the head's location. Land locations are explicitly excluded.
- A small enter/exit hysteresis band prevents wave motion and floating-point noise from repeatedly switching the animation at the waterline.
- The swim animation takes priority while submerged; existing walking, running, idle, and jump animation selection resumes after the head clears the water. Movement physics and controls are unchanged in this animation-only update.
- If the GLB has no recognizable swimming clip, CORE logs a warning and preserves existing locomotion animations rather than failing avatar loading. Browser verification of the actual GLB clip name and transition remains pending.

## CORE 0.1.218 — Continuous submerged terrain collision

- Extended the deterministic terrain collision surface beneath ocean regions using a continuous bathymetry profile. Ocean-floor elevation now starts at the shared sea-level datum at the shoreline and deepens smoothly offshore instead of beginning with an immediate fixed-depth step.
- Applied global relief exaggeration to land only; it no longer multiplies underwater depth.
- Local surface movement now resolves its support radius from the same procedural terrain field on land and underwater, with the same small support offset used by the visible local land patch. The avatar therefore follows the submerged seabed instead of dropping below the coast when entering water.
- Water meshes, shader, foam, wave appearance, and waterline presentation are unchanged. Browser QA for shallow-water transition, seabed collision, and existing land grounding remains pending.

## CORE 0.1.219 — Water transparency, celestial reflections, underwater optics, and first-person alignment

- Corrected first-person entry so the ArcRotateCamera is placed just behind the avatar's eye point along the current facing direction rather than retaining stale third-person orbit angles. Existing mouse-look/orbit controls and the third-person camera remain in place.
- Made both the close-range shader water and distant ocean fallback alpha blended. The close-range surface becomes substantially more transparent when the camera is below the sea-level datum, allowing the avatar and seabed to remain visible through it.
- Increased close-range wave displacement and narrowed the foam contribution to the immediate shallow-water band. The shoreline itself remains fixed; no water displacement is introduced at the shared coastline.
- Connected the close-range water shader to the astronomical star texture and the live positions of up to four visible moons. Night-sky stars and moon-aligned specular highlights can now appear in the water without rendering a second scene or running a fluid simulation.
- Added camera-submersion detection to the planetary environment. Underwater camera state now drives blue-green fog, stronger distance attenuation, and underwater ambient lighting. Swimming movement and seabed collision logic are unchanged.
- Increased the visible influence of the existing hexadecimal UWP atmosphere profile: profile scattering/horizon values now influence sky tint more strongly, and atmospheric fog is scaled for the kilometre-based scene units. Vacuum worlds remain free of atmospheric fog.
- This release does not repair the underlying jagged shoreline topology, add wet-sand geometry, create a full caustics system, or redesign large-scale terrain geology. Those remain separate outstanding objectives. No persistent terrain/world definitions were changed.
- Automated verification: 187 PASS, 0 FAIL; JavaScript syntax checks and PHP syntax checks passed. Browser shader compilation, first-person usability, water transparency/reflections, underwater appearance, atmospheric visibility, and frame-rate impact require user QA.


## 0.1.220 rendering follow-up (2026-11-26)
- First-person camera radius is now locked while the mode is active; removed automatic mode transitions based on camera radius, which caused wheel/inertia oscillation between first-person and close view.
- Increased close-range water vertex displacement amplitude while retaining the existing layered wave function and shoreline fade. Browser visibility remains unverified.
- Explicitly enabled scene fog on imported avatar materials and added a manual fog attenuation path to the custom water ShaderMaterial.
- Recalibrated UWP atmospheric fog profiles for kilometre-based scene coordinates and strengthened underwater attenuation. This is not a physically based atmospheric scattering implementation.
- Outstanding: shoreline topology, wet-sand/foam, complete atmosphere/SkyMaterial, underwater caustics, celestial mouseover labels, primary-star visual treatment.


## CORE 0.1.221 update (2026-11-26)
- First-person now toggles directly with F and uses an eye-position camera that follows the avatar while preserving camera look direction.
- Background starfield fades through daylight; system stellar meshes remain visible.
- Actual celestial star/moon/system-planet meshes are pickable and display hover labels.
- Local wave displacement/speed and distant ocean displacement increased.
- Added lightweight expanding surface ripple rings while the avatar swims and moves over water.
- Reduced water opacity to improve underwater visibility. Browser QA is still required; no claim of complete underwater visibility or physical fluid interaction.

## CORE 0.1.222 — camera wheel recovery, primary star identity, and dynamic ocean follow-through

- Restored scroll-driven camera mode transitions with a capture-phase wheel handler. Scrolling inward crosses into first-person; scrolling outward returns through close view to third-person. Babylon's competing wheel handler is prevented from overriding the transition. F remains an explicit first-/third-person toggle.
- The primary stellar body now receives a larger photosphere, stronger emissive output, and a soft additive corona. Its companion stars remain separately rendered.
- Background starfield visibility now follows the maximum actual stellar altitude above the local planetary horizon, with a short twilight ramp. This is independent of the summed illumination used for the environmental day/night state; actual stellar meshes remain visible.
- Reworked the close-range water vertex displacement into overlapping traveling swell and choppy crest components with a substantially larger displacement envelope. The close-range shader time uniform now advances every rendered frame; only the distant CPU ocean remains throttled.
- The close-range water shader estimates normals from the displaced surface. Reflected sky and celestial highlights therefore respond to wave slopes instead of using a permanently radial normal. Up to four visible moons, system planets, and stars are supplied to the reflection-highlight path.
- Avatar movement in water now drives a localized circular displacement in the water vertex shader and a visible expanding surface ring. The disturbance decays outward; this remains a lightweight procedural interaction, not a fluid simulation.
- No persistent terrain, geography, climate, universe, or character data was changed. The 0.1.218 seabed collision and land/water transition path was retained.
- Automated QA: 190 PASS, 0 FAIL. JavaScript and PHP syntax checks pass. Babylon shader compilation, installed-browser camera behaviour, actual wave scale, reflected-object appearance, ripple visibility, underwater avatar visibility, and performance remain unverified until user browser QA.


## CORE 0.1.223 — Coastal surf integration, first-person pitch, and view distance

- Expanded the procedural ordinary-coast elevation transition to a broader normalized-land band while preserving the existing inland landform field and persistent terrain definitions.
- Added a narrow presentation-only surf run-up band derived from the same hydrographics field as the land/water boundary. The collision datum and saved geography/terrain data remain unchanged.
- The near-field surf overlay now samples the same local-relief elevation and edge fade as the visible land mesh, preventing the beach overlay from sitting below detailed terrain. Crest-driven wash/foam fades during receding phases and leaves a wet-sand tint.
- First-person camera pitch is now retained relative to local planetary up; horizontal heading remains projected to the tangent plane for movement.
- Above-water atmospheric fog is scaled to 0.14 of the UWP profile for kilometre-scale scene visibility. Vacuum worlds remain clear and underwater attenuation is unchanged.
- Automated static/CLI QA and PHP/JavaScript syntax checks were run for this patch. Babylon shader compilation and in-browser shoreline, camera, visibility, and frame-rate QA remain unverified.


## CORE 0.1.225 — Survey heat field, compact panels, inventory grid and avatar actions

- Reworked Skills, Mining/Surveying and Inventory into narrow right-docked gameplay panels; these do not dim or cover the planetary center and allow movement while open.
- Inventory now presents 60 starting cells (6 columns × 10 rows) populated from the existing character resource totals and legacy item entries. Container expansion and final item stack rules remain deferred; the UI is a 60-cell view, with overflow disclosed.
- Added a deterministic seeded spherical resource-concentration field, evaluated at local scan coordinates across the whole world surface. The client requests a 9×9 local heatmap centered on the avatar's current latitude/longitude; scan range grows from 180 m at Surveying 0 to 920 m at Surveying 5.
- New survey regions persist as compact character discovery records with the latest heatmap. Repeating a scan in the same quantized region is read-only and does not award duplicate XP. New areas award configured Surveying and Geology XP atomically with the character revision.
- The bundled GLB's Interact clip is used for surveying and Chop_Tree (with Farm_Harvest/PickUp_Table fallbacks) for the current mining extraction action. These are avatar body animations; no visible handheld surveying/mining tools have been modeled yet.
- Existing 0.1.224 deposit/extraction records and endpoints are retained as a collapsed prototype section for compatibility; resource catalogue, tool mechanics, containers, physical deposits and yield rules remain for a later design pass.
- The deterministic field is generated analytically from the world seed and spherical coordinates; no persistent terrain or world baseline is modified.
- 0.1.223 first-person horizontal panning remains deferred and unchanged.


### 0.1.228 — Mining resource catalog boot hotfix
- Added item catalog definitions for iron ore, copper ore, aluminum ore, silicate ore, crystalline gemstone, and radioactive mineral. All use the existing `resource` item category and remain stackable.
- Clarified MiningCatalog validation errors so a future missing item reference reports the resource ID, item ID, and catalog path rather than a generic invalid-definition error.
- Added a regression test asserting every configured mining resource references a valid stackable inventory resource item before module boot. This also restores the existing application module-composition and player-workflow boot tests.
- Automated QA: 206 CLI tests PASS, 0 FAIL; 118 PHP files lint PASS; 66 project JSON files parse PASS; direct MiningCatalog document validation PASS. Live Apache/browser initialization remains to be confirmed after installation.

### 0.1.229 — Explicit raw-resource quality discovery
- Added a protected `POST /api/mining/analyze` endpoint. It requires the owning character context, an expected character revision, and a raw-resource lot ID; lifecycle and CSRF/character API protections remain active.
- Inventory Item Details now offers **Analyze sample** for an extracted raw-resource lot whose QL has not been discovered. This is a provisional basic field assay; it does not require an item/tool yet, and no Geology or crafting XP is awarded.
- An assay reveals the resource spawn's QL and its current stored characteristics (Overall Quality, Conductivity, Shock Resistance, Unit Toughness). QL remains hidden in normal inventory/character projections until this explicit analysis succeeds.
- QL belongs to a resource spawn, not to an individual extraction action. Analyzing one sample therefore identifies all inventory lots from the same world, spawn ID, and spawn cycle. Future lots extracted from an already analyzed spawn inherit the discovered state.
- Repeat analysis is idempotent; it does not advance the character revision or award duplicate progress. Hidden QL remains separate from survey concentration and does not change extraction yield.
- Low-QL material remains valid inventory and is intentionally preserved for future crafting practice/XP use. Crafting XP formulas, tool requirements, analyzer equipment, refining/manufacturing stages, and final-product QL/durability formulas remain unimplemented.
- Automated QA: 208 CLI tests PASS, 0 FAIL; 170 API QA harness checks PASS, 0 FAIL; syntax and JSON checks PASS. Live Apache/browser QA remains pending.


## CORE 0.1.230 — Gameplay Hotbar and ESC UI refinement
- Added a six-slot bottom-centre Gameplay Hotbar with per-character browser-local persistence. Drag action icons from the Skills window to assign; click a populated slot to invoke its registered action; populated slots can be reordered or cleared.
- Added square white monochrome SVG action icons beside Surveying (radar/sweep), Mining (pickaxe), and Geology (microscope). Icons use white strokes; no resource-colour artwork is used in this action bar.
- Registered stable action IDs `planetary.survey.open`, `planetary.mining.open`, and `resources.analysis.open`. Survey opens Planetary Survey; Mining opens the current hand-sampling panel; Geology opens Inventory as the current entry point to sample analysis.
- Skills, Mining and Inventory now use independent floating windows; Item Details remains a separate floating window. These windows can coexist and use the shared per-character position/size persistence.
- ESC now snapshots open gameplay windows, Item Details and map visibility, temporarily hides the gameplay interface and Hotbar, and raises the Game Menu above all other UI. Resume restores the snapshot. Menu subpages retain topmost Game Menu layering.
- M once again toggles the map without clearing other gameplay windows. Diagnostics is hidden during ordinary play and is mounted from the Game Menu Diagnostics option rather than displayed in the lower-left corner.
- The central borderless stylesheet remains responsible for resetting borders; the new component CSS does not reintroduce component border declarations. New gameplay windows use the shared translucent dark-glass appearance and 5px corner treatment.
- Automated QA: `php tests/run.php` — 209 PASS, 0 FAIL. PHP syntax: 119 files PASS. Player JavaScript syntax: 13 files PASS. Project JSON: 67 files PASS (excluding third-party node_modules TypeScript JSONC files). Browser interaction/rendering QA remains outstanding.
- Deferred: full UI Options controls for overall scale/text/icon size/transparency; first-person horizontal mouse panning; further action registrations and tool/equipment shortcuts.


## CORE 0.1.231 — Approved resource icon integration

- Integrated the six user-approved 128x128 native SVG assets for Iron Ore, Copper Ore, Aluminum Ore, Silicate Ore, Crystalline Gemstone and Radioactive Mineral.
- Catalog item definitions reference icons under `assets/items/resources/`; planetary mining resource options inherit those icon paths.
- Resource artwork is displayed in the 60-cell Inventory, independent Item Details window, and Planetary Survey resource selector.
- Three gameplay skill/Hotbar icons (radar, pickaxe, microscope) remain separate white monochrome line icons.
- No resource spawn, concentration, yield, hidden QL, analysis, inventory persistence, terrain, water or camera mechanics changed in this release.


## CORE 0.1.232 — Resource Icon Viewer and floating Character Information

- Current implementation baseline: 0.1.232.
- Resource SVG double-click opens a dedicated resizable/movable Icon Viewer window containing only the proportional SVG artwork. Double-clicking elsewhere on an inventory cell continues to open Item Details.
- Character Information (`C`) is now a full floating gameplay window with persistent geometry. World Environment (`V`) also uses a floating window.
- Keyboard window toggles: `C` Character Information, `I` Inventory, `K` Skills, `V` World Environment; `M` toggles Planetary Map. Each key closes only its own window if already open.
- ESC snapshots and hides all gameplay windows, item details, icon viewer, map and Hotbar, then places Game Menu on top. Resume restores the saved visibility state.
- Automated regression QA: 211 PASS, 0 FAIL. Browser QA for icon scaling, item hit testing, character window dragging/resizing and keyboard/menu interactions is pending.


## CORE 0.1.233 — Per-universe Module Management foundation

- Added a Modules & Mechanics tab to the Universe Workbench. The selected universe has its own revisioned `universe_modules/<universe-id>.json` activation record. Existing universes migrate with Skills and Planetary Surveying & Hand Mining enabled so current gameplay is preserved.
- The module catalog distinguishes installed/required infrastructure, installed/optional mechanics, and planned/uninstalled future modules. Essential modules cannot be disabled; planned modules cannot be enabled. Current optional mechanics are `core.skills` and `core.mining`; Mining depends on Skills.
- Module changes are staged, dependency-resolved, previewed for impact, and applied only after explicit confirmation with expected revision and preview hash. Disabling Mining/Skills does not delete character skill progression, mining surveys, deposits, extracted lots, QL, inventory or provenance.
- The `core.module_management` service is registered by CORE Runtime. Optional gameplay endpoints for Skills and Mining check the active universe's saved module configuration and return a controlled `module_disabled` response when disabled.
- Module configuration is included in checksum-verified universe backups and restored with the universe. Guarded universe deletion includes the module configuration in its atomic staged set and recovery verification. Existing schema-v1 backups without module configuration remain readable.
- Scope note: this first phase provides per-universe runtime gating; PHP service classes for Skills and Mining remain registered/booted in the request-level service container. It does not yet dynamically unload PHP classes or provide per-module gameplay tuning editors. The Workbench management endpoints are restricted to development mode and local/private-network requests.
- Automated QA: `php tests/run.php` — 214 PASS, 0 FAIL. PHP lint: 120 files PASS. Admin JavaScript syntax: PASS. Config JSON parse: 8 files PASS. Browser Workbench interactions and live Apache permission/backup/deletion checks remain for user QA.


## CORE 0.1.234 — Universe Workbench listing and selection redesign

- Replaced the crowded Universe panel with a dedicated listing of saved universes. Each row shows the universe name/ID, original seed, share-code availability, enabled/disabled status, locked/unlocked status, and row-level lifecycle icon controls aligned at the right.
- Universe listing is paginated by the server at 50 records per page, with First, Previous, Next and Last controls, plus server-side search and lifecycle filtering. Pagination metadata is calculated from the full saved-universe collection; the browser only receives the requested page.
- Row selection loads the existing saved universe by its stable ID and seed without creating a new record. The current selection remains active while moving between Workbench tabs and is shown in the Workbench context banner.
- Universe-dependent tabs (Modules & Mechanics, Characters & Travel, Scanning & Discoveries) are disabled until a universe is selected. Global Workbench areas such as Overview, Universe Management, Content Management, Data Management, Player Accounts and Operations remain available without a selection.
- Multiple universes may be enabled simultaneously. Enabled/disabled and locked/unlocked are independent lifecycle states; selected is a separate Workbench context and does not change a universe's lifecycle.
- Existing share codes are represented as generated/hidden because CORE persists only a SHA-256 hash and cannot recover an old plaintext token. A trusted development Workbench action can generate/rotate a new code; it is displayed once in the listing and only its hash is persisted. Existing authenticated player share-code routes remain unchanged.
- Added development-only GET listing/record endpoints and a development-only Workbench share-code rotation endpoint. The listing returns safe metadata only and does not expose hashes or plaintext tokens.
- Automated QA: `php tests/run.php` — 217 PASS, 0 FAIL. API QA harness — 173 PASS, 0 FAIL. All project PHP files lint; Workbench JavaScript syntax passes. Live Apache/browser selection, lifecycle icons, pagination beyond 50 saved universes, and share-code interactions remain for user QA.

## CORE 0.1.235 — Universe Workbench selection repair

The Universe Workbench now has a distinct Manage action and read-only administrative selection endpoint. Manage is separate from player Enable/Disable and Lock/Unlock; disabled and locked universes remain selectable for administration. Selecting a universe enables its scoped Workbench tabs without changing its lifecycle state or saved data.

## CORE 0.1.236 — Module Manager API routing hotfix
- The Module Manager now calls three explicit PHP wrapper endpoints: `api/universe-modules.php`, `api/universe-modules-preview.php`, and `api/universe-modules-apply.php`.
- Each wrapper sets the matching application-router path and delegates to `public/index.php`, preserving the normal route handlers, development-network restriction, module validation, and revision/preview-hash checks. This avoids depending on nested API path rewriting by Apache.
- The Workbench client now rejects non-JSON responses with a clear HTTP status/content-type diagnostic instead of showing a raw `Unexpected token '<'` JSON parse failure.
- No saved module activation, universe lifecycle, or gameplay records are changed by this patch.
- Automated QA: `php tests/run.php` — 220 PASS, 0 FAIL. All 128 PHP files lint; the changed Workbench JavaScript passes `node --check`. Local PHP HTTP smoke tests confirmed all three wrappers return `application/json` with structured validation responses. Target Apache/browser confirmation remains pending.

## CORE 0.1.237 — Universe-scoped Character Management
- Replaced the visible Characters & Travel Workbench area with a Characters administration screen. The tab is available only after an administrator explicitly selects a universe with Manage in Universe Management; creating/loading a universe by seed does not implicitly manage it.
- Character listing is scoped to the managed universe and paginated server-side at 50 rows. It shows name, Constellation, System, World, status, and per-character actions.
- Administrators can add a basic character, relocate an existing character through validated Constellation → System → World choices, and enable/disable player access.
- The Delete action is a reversible soft archive under CORE's retention policy. It retains the full character record and progression; restore leaves the character disabled until explicitly enabled.
- Added dedicated local/private Workbench API wrappers and a separate administrative character lifecycle operation. Administrative location/lifecycle/archive operations use the character's home-universe assignment and are not blocked by the universe's player enabled/locked state. Every mutation validates the character revision.
- Administrative relocation verifies that the selected system belongs to the selected constellation and the selected world belongs to that system. Active travel routes are cancelled with an explicit administrative-location-change reason.
- Automated QA: `php tests/run.php` — 224 PASS, 0 FAIL. PHP syntax: 135 files PASS. `node --check assets/admin.js` PASS. Project JSON validation: 67 files PASS (excluding third-party `multiplayer/node_modules`). Browser/Apache interaction QA remains pending.

## CORE 0.1.238 — Managed-universe Characters refresh fix
- Removed the duplicate legacy `refreshCharacters()` function declaration that overrode the new managed-universe character loader through JavaScript function-declaration hoisting.
- Removed the legacy all-universe registry handler from the visible Characters Refresh button. The visible Refresh button, tab activation, successful Manage selection and post-mutation refreshes now all use the single universe-scoped `api/admin-characters.php` loader.
- Kept the no-managed-universe guard: without an explicit Manage selection, Characters displays the no-selection state and does not fall back to a global cross-universe listing.
- The hidden legacy refresh control now delegates to the managed-universe refresh path; it cannot replace `loadedCharacters` with records from other universes.
- Added a regression test verifying one `refreshCharacters()` declaration, scoped API use, refresh button wiring, and that `applySelectedUniverse()` sets the selected universe ID before loading characters.
- Local QA: `php tests/run.php` — 225 PASS, 0 FAIL; PHP lint 135 files PASS; Admin JavaScript syntax PASS; project JSON 67 files PASS. Browser/Apache confirmation remains pending.

## 0.1.239 — Crafting Workbench foundation
- Replaced the Workbench `Scanning & Discoveries` tab with `Crafting`.
- Crafting tab now manages recipes for the explicitly managed Universe: list, create, edit, enable/disable, and reversible delete/restore.
- Added revision-checked per-Universe recipe JSON records in `storage/data/universe-recipes/`; first access seeds from the global starter recipes.
- Removed visible system scan, inventory, crafting-bench, and Ship Fitting controls from this admin tab. Player scan/fitting endpoints and global content catalogue remain untouched.
- Per-Universe recipe records are currently an administrative layer; wiring gameplay crafting to these records is a later integration step.


## 0.1.240 — Crafting API routing hotfix
- Corrected the Crafting Workbench JavaScript to call `api/admin-universe-recipes.php`, the explicit wrapper shipped with 0.1.239, instead of the nonexistent nested path `api/admin/universe-recipes.php`. The wrapper continues routing internally to `/api/admin/universe-recipes`.
- Added non-JSON response diagnostics that report HTTP status and content type rather than surfacing a raw JSON parser exception.
- No recipe data or gameplay records are modified.


## CORE 0.1.241 — Starter Mineral Scanner and tool-aware surveying

- New characters receive one reusable Mineral Scanner in `inventory.tools`; it is not equipped automatically. The shared GLB is stored at `assets/models/tools/mineral_scanner_tool.glb` and referenced by the item instance, rather than duplicated per character.
- Existing characters receive the scanner through a one-time, duplicate-safe migration when their Mining status is first loaded. The grant advances character revision once; repeated reads do not duplicate the item.
- Added a `tool` item category and typed `tool_type` characteristic schema; the scanner is defined in the JSON item catalogue.
- Added a Surveying equipment slot (`inventory.equipped_tools.surveying`) and protected equip/unequip API. The Mining window exposes an Equip/Unequip control and reports the current mode.
- Unequipped hand surveying remains available without equipment: 2×2 heat map, 60 m local range, reduced Surveying/Geology XP (25% of configured award, minimum 1), and extraction capped at 1 unit per action.
- Equipped Mineral Scanner surveying uses the existing 9×9 map and skill-scaled survey range, normal configured Surveying/Geology XP, and a provisional 1.2 extraction-yield multiplier. This yield bonus is explicitly temporary because the scanner is intended to become survey/data-only when dedicated extraction tools arrive.
- Survey records identify the method and whether the scanner was equipped. Hand and scanner scans at the same coordinates are treated as distinct survey operations. Resource spawn concentrations themselves are unchanged.
- Inventory display now includes reusable tool instances. The scanner GLB is a shared item asset; each character has an individual inventory instance.
- Automated QA: `php tests/run.php` — 227 PASS, 0 FAIL; `node --check player/world.js` PASS; PHP syntax checks PASS. Live Apache/browser QA has not been performed.


## CORE 0.1.242 — Inventory equipment, Mineral Scanner 3D viewer, and Extract Here
- Mineral Scanner equip/unequip is now performed through the Inventory right-click context menu; the Planetary Survey window no longer exposes a separate equipment toggle.
- Equipped item instances are highlighted with a yellow outline using the character's `inventory.equipped_tools` state.
- Mineral Scanner Item Details displays the actual shared GLB model in an interactive Babylon.js preview. Clicking the preview opens a larger movable/resizable 3D viewer with orbit and zoom controls.
- Surveying mode is derived from the server-side equipped inventory state: hand survey without the scanner, scanner attributes with it equipped.
- Replaced the Prototype extraction disclosure with an Extract Here button and a separate movable/resizable Extraction window.
- Local QA: `php tests/run.php` — 228 PASS, 0 FAIL; `node --check player/world.js` PASS; PHP syntax checks PASS. Browser/Apache QA remains pending.

## CORE 0.1.243 — Structured per-universe Recipe Editor
- Replaced raw JSON inputs/output textareas in the managed-universe Crafting editor with repeatable form rows.
- Every row selects an item from the Content Management Items catalogue, sets a positive quantity, and can be individually removed. Input rows additionally support an optional Minimum QL requirement (1–100).
- Multiple outputs are supported as item/quantity rows, not only a single output item.
- The editor stores normalized structured recipe data as JSON arrays (`inputs` and `outputs`) and exposes a generated JSON preview plus Copy JSON action. Routine recipe creation no longer requires users to write JSON.
- Existing legacy per-universe recipes using `inputs` as an item-to-quantity map and `output` as a single `{resource, quantity}` object are converted to editable form rows when opened. They are normalized to the new row schema when saved.
- This is recipe-authoring functionality only. Player-side crafting execution still uses the existing global recipe catalogue and has not yet been connected to managed-universe recipe documents.
- Automated QA: `php tests/run.php` — 228 PASS, 0 FAIL; PHP lint and `node --check assets/admin.js` pass. Browser/Apache interaction QA remains for user confirmation.

## CORE 0.1.245 — Content Management redesign
- Content Management retains the Content Type selector and now lists entries in a searchable 50-row paginated Workbench table.
- Entries support Add, Edit, Save/Update, Enable/Disable, and Delete. Each save validates and persists the complete affected catalogue immediately using the existing revision-checked, backed-up atomic save service.
- Item Characteristics Manager is a separate internal Content Management subtab.
- Item enabled state is stored as `enabled` (missing means enabled for legacy records). Disabled items are excluded from new recipe input/output choices.
- Recipe item dropdowns fetch the current Items catalogue when focused or opened; they no longer depend only on the initial Crafting load.

## CORE 0.1.249 — Dependency-aware content item deletion
- Added a schema-aware content dependency service that reports persisted references to an item across global crafting recipes, discovery rewards, ship-module inputs, planetary mining resource mappings, and per-Universe crafting recipes (including inputs, outputs, and required tools).
- The dependency scan inspects structured reference fields rather than searching arbitrary prose. It reports the source file, definition type/ID/label, field, enabled state, and whether the definition is retained as deleted.
- Content Management now runs dependency analysis before attempting to delete an item. If references remain, deletion is blocked and the administrator receives a readable list of definitions to resolve first. If any known source cannot be inspected, deletion is also blocked rather than assuming the item is safe to remove.
- The same integrity check runs inside `ContentManagementService::save()` on the server, so direct API requests cannot bypass the browser check. Existing revision checks, verified backups, and atomic catalogue replacement remain in force.
- A dependency-analysis API wrapper is available at `api/content-dependencies.php` for the Workbench.
- The current uploaded data identifies three references to `tech_insights`: global recipe `analyze_research`, ship module `survey_scanner`, and the retained/deleted per-Universe recipe `analyze_research`. The per-Universe recipe is disabled and soft-deleted, but remains a dependency because it can be restored.
- Automated QA: `php tests/run.php` — 232 PASS, 0 FAIL. Updated the item-characteristics round-trip test to use the current catalogue revision rather than assuming revision 1. PHP syntax checks for changed files PASS; `node --check assets/admin.js` PASS. Live Apache/browser QA not performed.
- Scope note: this release establishes a dependency-aware deletion foundation for the currently known item-reference schemas. New modules/content types must register their reference fields with this service (or a future central reference registry) to participate in dependency analysis.


## CORE 0.1.250 — Dependency deletion choices and daily integrity maintenance
- Added item deletion popup with three policies: Delete Item Only (deletes the item, retains and disables dependent definitions while recording unresolved references), Delete Item and All Dependencies (removes the item and directly dependent definitions), and Disable Item Only.
- Deletion is executed server-side under a lock. Every affected JSON file is backed up before replacement; a failed multi-file write attempts restoration from those backups. Character resource stacks, raw lots, tool instances and equipped-tool references are included; clean deletion removes operational instances but retains historical ledger rows with a marker. Client-facing content projections and gameplay catalog lookups exclude disabled definitions and disabled-item-dependent definitions. Existing direct item removal through the generic catalog save remains blocked.
- `ContentCatalog` permits unresolved cross-catalog references only for definitions that are explicitly disabled and carry non-empty `integrity_issues`; this lets preserved legacy definitions remain inspectable without becoming usable.
- Added `DataIntegrityService` read-only scan for JSON parse/root problems and known dangling item references across global recipes, discoveries, ship modules, Universe recipes and mining resource mappings. Findings include severity, code, message, file and record.
- Added `MaintenanceService`, timestamped `storage/logs/maintenance/YYYY-MM-DD.json`, `latest.json`, append-only summary log, non-overlap lock, and once-per-day marker. Initial maintenance is strictly read-only; repairs performed remain zero.
- Added `bin/core-maintenance.php` for cron invocation and Workbench manual scan/latest-report controls under Operations & QA. Configuration: `config/app.php` → `maintenance.enabled`, `daily_time`, `timezone`.
- Server cron installation is intentionally an administrator deployment step; see `docs/DAILY-MAINTENANCE.md`. No cron entry was installed by this patch.
- Local automated QA: 236 PASS, 0 FAIL. PHP syntax and JavaScript syntax PASS. Browser/Apache QA not performed.
- Known scope limitation: the initial dependency action handles the currently registered direct item references; recursive graph expansion and broader character/inventory/player-data audits remain future work. The initial integrity scanner is read-only and schema coverage will expand module by module.


## CORE 0.1.251 — Content catalog numeric round-trip verification hotfix
- Fixed `Temporary content catalog verification failed` during Content Management saves. Item numeric properties are normalized to floats, but default JSON encoding converted whole-valued floats (e.g. 1.0) to integers; strict temporary-file round-trip comparison then rejected the save.
- Added `JSON_PRESERVE_ZERO_FRACTION` to temporary catalog serialization and a regression test for saving/reloading TL and QL values.
- Verification: 237 PASS, 0 FAIL; changed PHP syntax PASS; live browser QA not performed.


## CORE 0.1.252 — Item SVG and GLB asset management
- Content Management item editor now supports optional SVG icon and GLB 3D model attachments, separately or together. Stable item IDs own the references; item renames do not change asset paths.
- Item metadata uses `icon_asset` and `model_asset`. Assets are stored outside the web root at `storage/assets/items/<item_id>/` and are served through a controlled endpoint; raw storage remains denied by `.htaccess`.
- SVG uploads are retained as native vector files and pass a conservative element/attribute allow-list. Scripts, event handlers, external references, embedded raster images, SVG text, entities and unsupported markup are rejected. SVG maximum is 1 MB.
- GLB uploads must be valid glTF 2.0 binary containers with valid header/length/JSON chunk and no external resource URIs. Original GLB bytes are retained. GLB maximum is 25 MB.
- Upload and removal update the item catalog through the existing revision-checked save/backup workflow. Replacements use generated unique names and clean up the previous asset after the new metadata is saved.
- Editor includes SVG preview and GLB attachment status plus upload/replace/remove controls. New items must be saved before assets can be attached.
- QA: SVG/GLB validator fixtures, malicious SVG rejection, external GLB URI rejection, route/editor wiring; PHP and JS syntax checks. Live Apache/browser QA not performed. Check PHP `upload_max_filesize` and `post_max_size` for GLB upload support.


## CORE 0.1.253 — Missing-item dependency-chain discovery and sanitation
- Added a dedicated missing-item integrity scan in Operations & QA. Findings are grouped by missing item ID and show dependent definitions with type, stable ID, source file, field and chain depth.
- The scan follows recipe outputs into downstream recipes, so an orphaned raw input can reveal and list the rest of the production chain, including downstream item records and other dependent definitions.
- Added an explicit sanitation action per missing item. After a fresh locked re-scan, it backs up affected JSON files, removes dependent definitions and downstream item records, cleans operational inventory/resource-lot/tool/equipment references for the deleted chain, and retains historical ledger entries with a marker. It refuses to run if the dependency scan is incomplete or the missing item has been restored.
- The scan remains read-only; no content is automatically deleted. Existing unrelated items and records are preserved.
- Empty recipe/discovery catalogues remain valid empty catalogues. Gameplay scan/crafting operations report that no definitions are configured rather than fabricating content.
- Automated QA: `php tests/run.php` — 239 PASS, 0 FAIL. PHP syntax and Admin JavaScript syntax checks PASS. Uploaded 0.1.252 content catalogue files were preserved byte-for-byte during patching and tests.
- Current uploaded source scan: 0 missing-item dependency groups, 0 scan errors. This means the uploaded snapshot contains no currently detectable dangling item references; browser QA with a deliberately orphaned test chain remains pending.

## CORE 0.1.254 — Browser QA suite synchronization and fixture isolation
- Root cause of the reported 0.1.253 browser QA result: `api/qa.php` contained a stale, independent 173-test suite. It still expected legacy live definitions (`raw_ore`, `refine_ore`, `mineral_signature`, `propulsion_array`) and treated intentionally empty catalogues as missing application functionality. The canonical CLI suite had already evolved to accept empty catalogues, but the Workbench endpoint was not using it.
- Browser QA now delegates to `tests/run.php` and serializes the same canonical test results as JSON. This removes the duplicate 173-test inventory and prevents browser/CLI QA drift.
- `ContentCatalog::withContentRoot()` provides a scoped test-only content-root override restored in `finally`. A positive-path regression fixture now tests system scan, investigation reward, crafting, and ship fitting using temporary JSON catalogues; it does not add definitions to live content.
- Corrected the content-save backup regression fixture so it persists its original recipe before testing that the backup contains the previous definition.
- Version: 0.1.254. Local CLI suite: 241 PASS, 0 FAIL. Simulated local POST to `api/qa.php`: valid JSON, 241 PASS, 0 FAIL. PHP syntax checks passed. Live Apache/browser verification remains pending.
- Live `config/content/*.json`, player data, Universe data and storage assets are not changed by this update.

## CORE 0.1.255 — PHP QA permission-scope correction
- The 0.1.254 Workbench QA report returned 240 PASS / 1 FAIL. The sole failure was PHP syntax discovery attempting to recurse into `multiplayer/scripts`, which Apache could not read. The multiplayer service is a separate Node.js application and contains no PHP source files.
- Updated the canonical syntax test to scan explicit PHP application roots and top-level PHP entry points, excluding the Node.js multiplayer tree and `node_modules`. Expected application PHP roots must remain readable; syntax errors in discovered PHP files still fail the test.
- Version: 0.1.255. Canonical CLI suite: 241 PASS / 0 FAIL. Simulated POST to `api/qa.php`: valid JSON, 241 PASS / 0 FAIL, with no PHP warning contaminating the response. The Workbench QA source-inspection assertion was also corrected to treat `$results` as a literal rather than interpolate an undefined variable. Live Apache/browser QA remains pending.
- Live content catalogues, player data, Universe data and storage assets were not modified by this patch.


## CORE 0.1.256 — PHP CLI discovery for Workbench syntax QA
- The 0.1.255 browser report returned 240 PASS / 1 FAIL. The sole failure occurred because the syntax test attempted to execute `PHP_BINARY` directly; under Apache mod_php this constant is not guaranteed to point to the PHP CLI executable.
- The syntax test now resolves candidates from the optional `CORE_PHP_CLI` environment override, a CLI-shaped `PHP_BINARY`, `PHP_BINDIR/php`, and executable PHP binaries on `PATH`. It probes each candidate and accepts only one reporting `PHP_SAPI === 'cli'`.
- If no CLI executable is available, the test reports a single actionable diagnostic. Existing explicit application PHP roots remain unchanged; the Node.js multiplayer service remains excluded.
- Version: 0.1.256. Canonical CLI suite: 241 PASS / 0 FAIL. The suite also passes with `CORE_PHP_CLI` deliberately set to an invalid executable, proving fallback discovery. Simulated POST to `api/qa.php` returns valid JSON with 241 PASS / 0 FAIL. Changed PHP files pass `php -l`. Live Apache/browser QA remains pending.
- No live content catalogues, player data, Universe data or storage assets are changed by this patch.


## CORE 0.1.257 — Material Categories and Crafting Authoring
- Added a revision-checked Material Categories Workbench manager and initial `stone` category.
- Added Granite, Limestone, Marble, Sandstone, and Slate resources tagged `material_category_id: stone`, plus Silicate Powder and a Primitive Reduction Furnace. Existing Mortar Pestle stable ID retained; display label is now Stone Mortar & Pestle.
- Item editor supports optional Material Category assignment. Universe recipe input editor supports category-based inputs. Starter Workbench recipes now include two Stone-category inputs -> Stone Mortar & Pestle and Silicate Ore -> Silicate Powder using the Mortar & Pestle. Existing universe recipe records receive missing starter recipes without overwriting existing definitions. Required Tools dropdown and server validation restrict choices to enabled Tool items.
- Recipe reference validation now explains the problem in plain English before technical detail.
- Important limitation: category-based recipe consumption and required-tool enforcement are authoring-only in 0.1.257; live CharacterCraftingService still uses the separate global legacy recipe schema.
- Local 0.1.257 validation: 243 PASS / 0 FAIL; changed JavaScript/PHP syntax checks passed. Live Apache/browser QA remains pending.

## 0.1.258 item catalog preservation correction (2026-11-28)
- 0.1.257 incorrectly included a complete `config/content/items.json` snapshot in its update ZIP. This could overwrite administrator-managed item definitions. This was a release packaging defect and is not acceptable.
- 0.1.258 removes `items.json` from the update payload entirely. It adds only the seven new definitions in `config/content/migrations/0.1.258-items.json`.
- `ItemCatalogMigrationService` merges missing IDs into the live catalog while preserving every existing entry and existing definition. It uses the same `.content-management.lock` as `ContentManagementService`, creates and verifies an exact pre-change backup, increments the catalog revision, verifies the merged temporary JSON, and atomically renames it into place. It is idempotent.
- Existing item IDs are never overwritten, even if their definitions differ from migration defaults. New migration IDs are inserted only when absent.
- The application invokes the migration during default route registration and logs failures without preventing startup. If backup creation/verification fails, the catalog remains unchanged.
- The fix cannot recreate custom item definitions already lost through installation of 0.1.257 unless their definitions exist in a recoverable backup or source file. Do not claim otherwise.
- QA in this correction must explicitly verify catalog preservation, conflicting-ID preservation, backup byte integrity, idempotency, and that the release ZIP contains no `config/content/items.json`.

## 0.1.259 populated item catalog correction (2026-11-29)
- Rebuilt `config/content/items.json` from the latest supplied pre-0.1.257 catalog revision 13 (10 active definitions) plus the seven intended 0.1.257 additions.
- Every item now includes TL, QL, Cost, Weight, Durability, Creator, Owner, and Creation Date fields.
- Earlier entries shown in Content Management deletion backups were intentionally not resurrected.
- This catalog snapshot cannot include administrator-created items added after the supplied source archive unless separately recoverable.

## CORE 0.1.265 — In-game Crafting Window
- Added a floating/resizable Crafting window using the existing gameplay-window manager. R opens/closes Crafting; K remains Skills. Crafting is also accessible from the Game Menu and listed under Keybindings.
- Recipe dropdown uses the active Universe recipe catalogue and the character's saved skill levels. Show All Skills is unchecked by default and reveals recipes with unmet skill requirements.
- Ingredient boxes display ghost icons, labels and quantities. Inventory stacks can be dragged into slots; material-category inputs can be assembled from multiple stacks. Required reusable tools are displayed and checked separately.
- Added central circular Craft Item action with a conic progress ring, elapsed/remaining time, and output box with a ghost output before completion. Completed output can be dragged to Inventory or collected with Move to Inventory (including right-click context action).
- Crafting jobs persist in character inventory. Ingredients are consumed atomically at job start; output remains held by the job until collection. Revision checks, skill/tool validation, ledger entries and idempotent output collection prevent duplicate consumption or duplicate rewards.
- Crafting duration fields are elapsed real seconds (365 days/year; 30 days/month). The five-minute Stone Mortar & Pestle recipe therefore takes five minutes after the job starts.
- Dependency/integrity handling now includes generic item instances and uncollected crafting outputs. Item deletion is blocked while an uncollected job still produces the item; integrity sanitation marks affected jobs failed and removes dangling outputs.
- No live item/recipe catalogues, character records, Universe records or storage data are included in the update package.
- Canonical QA: 254 PASS, 0 FAIL. PHP syntax and `node --check player/world.js` pass. Live Apache/browser interaction remains pending.


## 0.1.266 — World Generation Maintenance
World-level Workbench maintenance now distinguishes Repair Missing Generation from Regenerate World. The service snapshots prior geography/terrain/climate records, generates missing or replacement procedural baselines, preserves authored terrain/geography/climate modifications, and records generation revisions/history with seed and generator versions. Character/player records are not read or rewritten by this service. Current storage contains no general persistent placed-world-object registry, so automatic structure/object reconciliation is explicitly deferred; future object modules must register persistent objects before full reconciliation can be considered complete.
