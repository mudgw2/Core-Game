# CORE — Balanced Development Roadmap

**Last updated:** 2026-11-28  
**Last user-confirmed environment baseline:** 0.1.223 — PASS, 165 tests; first-person horizontal panning deferred.
**Current implementation candidate:** 0.1.253 — missing-item dependency-chain discovery and explicit sanitation, building on dependency-aware deletion and read-only integrity QA; CLI QA 239 PASS, PHP/JS syntax PASS, browser/Apache verification pending.

## Guiding approach

Move all major aspects of the game forward in small, coordinated amounts. Do not let one subsystem get so far ahead that integrating or recovering the others becomes difficult. Keep the game increasingly playable throughout development. Priorities below are a rolling plan, not fixed release promises.

## Active development tracks

1. **Universe and World:** richer world-level physical data and procedural detail; geography, atmosphere, climate, geology, hydrology, biomes, settlements, and resources.
2. **Astronomical and Surface Environment:** stars tied to system data; physical moons/satellites and orbital behavior; planetary lighting and persistent simulation time; terrain and environmental presentation.
3. **Character:** character details, attributes, skills, progression, equipment, and inventory integration.
4. **Gameplay:** movement, spherical jumping, scanning, exploration, resource discovery, and mining.
5. **Multiplayer:** developer-only test controls and repeatable tests for connected players, movement, coordinates, time, disconnect/reconnect, and persistence.
6. **Interface:** keep existing UI usable while systems evolve; later conduct a deliberate redesign using the user's Penpot files.

## Near-term sequence

### First coordinated pass — world, sky, movement
- Audit existing world profile and geography generation before expanding it.
- Extend world-level information incrementally, preserving deterministic seeds and separation between generated baseline and persistent discoveries/changes.
- Extend physical world profiles with deterministic, clearly labelled estimates; add deterministic multi-moon orbital records and clock-driven multi-moon presentation. (0.1.154)
- Continue the astronomical environment with better stellar configuration and lighting tied to actual system data.
- Add jumping with local spherical gravity/surface-normal behavior, not a flat-world vertical impulse.
- Keep character controls, planetary clock, lighting, map coordinates, and multiplayer movement consistent.

### Current coordinated slice — movement and world interaction (0.1.155)
- Spacebar jump now applies a gravity-driven visual arc along the local surface normal. In shared worlds, jump state is currently local presentation only; server replication and collision-aware physics remain open.
- `V` opens a player-facing World Environment briefing with currently available physical/environmental properties. Missing data is identified rather than fabricated.
- Night-sky star visibility has been strengthened; verify in browser runtime across daylight and night phases.
- Continue improving stellar positioning, moon visibility/orbits, and actual world environmental data/presentation.

### Second coordinated pass — character, skills, resources
- Initial skill framework is implemented in 0.1.224: Surveying, Geology, and Mining are JSON-defined, with character-persisted level/XP progression.
- Initial planetary mining prototype is implemented in 0.1.224: deterministic seed-based world deposits, revision-checked survey/extraction APIs, inventory/ledger rewards, and per-character depletion.
- Browser QA the full flow before expanding it; verify skill XP, persistence after reload, stale-revision rejection, and inventory display.
- Next mining stage: locate deposits spatially in world/asteroid data, render resource features, and gate extraction by proximity and suitable tools.
- Integrate existing scanning/discovery and add skill checks/equipment requirements only after the initial vertical slice is validated.

### Third coordinated pass — multiplayer testability
- Add developer-only tools for spawning/connecting test participants, inspecting connected players and authoritative coordinates, teleporting/resetting test positions, setting simulation time, and simulating disconnect/reconnect where safe.
- Ensure controls are unavailable to ordinary players and do not bypass server authorization or production persistence protections.
- Use the tools for systematic multi-client testing.

### Ongoing — UI and integration
- Keep UI changes small and tied to real capabilities as they arrive.
- When Penpot design files are supplied, use them for a deliberate visual/interaction pass across HUD, character, skills, inventory, mining, world information, navigation, and menus.
- Continue iterating on character and environment after the first mining/multiplayer milestones.

## Explicitly deferred

- Full Technology Level advancement and simulation: retain TL as a cross-cutting future design constraint, but do not implement it yet.
- Large-scale skill catalogues before the initial skill framework and mining proof of concept are validated.
- Large asset-heavy world generation before deterministic data layers and fallback behavior are dependable.

## Completion philosophy

A milestone is not complete merely because code exists. It should have focused regression coverage, preserve existing player data, and be exercised in the running game where practical. Keep user-reported QA separate from assistant-run checks.


## 0.1.156 progress

- Character: connect existing GLB takeoff, airborne, and landing animations to spherical jump physics.
- Astronomy: replace sub-pixel star geometry with visible emissive sky sprites and explicit night visibility.
- Environment: increase deterministic terrain relief and terrain palette differentiation.
- Still requiring player runtime verification: jump animation quality, actual night-star visibility, and terrain appearance across different worlds.
- Continue balanced progress across world/environment, character/gameplay, multiplayer tooling, and UI rather than allowing one subsystem to dominate.


## 0.1.157 progress

- Replaced world-space night star meshes with a deterministic screen-space background layer to avoid clipping, depth, and camera-orientation failure modes. Confirm star visibility and day/night fading in the running browser.
- Enabled Babylon.js animation blending for locomotion and jump clips. Verify takeoff, airborne, landing, idle, walking, and running transitions in the running game.
- Continue the balanced world/environment, character/skills, mining, multiplayer testability, and UI tracks. Do not advance Technology Level simulation yet.


## 0.1.158 corrective focus

- Restore reliable imported GLB clip playback by removing the 0.1.157 per-group blending change.
- Validate the full standing/walking/running and takeoff/airborne/landing cycle in the browser. If abrupt transitions remain, investigate clip timing, target tracks, and explicit crossfade behavior separately rather than re-enabling unverified group blending.
- Preserve the screen-space night-sky implementation from 0.1.157 while jump animation is corrected.


## 0.1.159 progress — moon visibility and test coverage

- Moon presentation now uses a stable local sky frame initialized from the entry camera heading and planetary surface normal, rather than a global X/Z plane that could put moons behind terrain or outside the initial view.
- Increased moon visual scale/readability and widened the surface camera field of view to support the near-horizon sky arc.
- Added deterministic test-only satellites to the previously moonless World 01-3 (desert) and World 01-6 (asteroid) in Universe 1337 → Constellation 01 → System 01. Existing moons on the other four worlds are retained.
- User browser verification is still required; the release is not considered runtime-confirmed until the moons are visible in the running game.


## 0.1.160 progress — jump phases, camera inspection, and moon framing

- Correct multiplayer idle-state interference with jump clips and transition from takeoff to airborne at the physical apex.
- Add vertical camera orbit and an `F` close-view / third-person toggle; retain wheel zoom and terrain clearance.
- Raise the moon's deterministic visual sky arc to improve discoverability. Validate World 01-1 and the two 1337 test-moon worlds in-browser.
- Browser validation remains outstanding for jump transitions, camera controls, moon visibility, and Constellation 3D rendering. Continue to treat automated checks and user runtime confirmation as separate QA records.


## 0.1.161 corrective pass — first-person and lunar visibility

- Add a real eye-height first-person camera state, wheel-zoom entry/exit, and `F` mode cycling while retaining the established jump behavior.
- Reframe and strengthen moon meshes for the default surface-camera frustum; keep their generated orbital period/phase data intact.
- Runtime verification remains pending. If moons are still absent, inspect live scene mesh counts, boot-world moon records, and camera/frustum state rather than continuing blind visual tuning.


## 0.1.163 diagnostic focus — moon visibility
- Add live Babylon moon-mesh and camera-projection diagnostics to the developer World Information panel.
- Use actual runtime evidence to determine whether the remaining failure is missing world data, mesh creation/state, camera/frustum placement, or another rendering issue before changing moon presentation again.


## 0.1.164 corrective focus — keyboard shortcut compatibility

- Preserve native Ctrl+C / Cmd+C and other browser/OS modified shortcuts by ensuring gameplay keybindings ignore modifier-key combinations.
- Re-test copying diagnostic text from World Information; then use the report to continue the moon-rendering investigation.


## 0.1.165 corrective focus — camera-relative moon placement

- Rebuild the moon presentation tangent frame from the active camera direction each update so a stale initial heading cannot leave the moon behind the camera.
- Preserve deterministic generated moon data and simulation-clock-driven orbital parameters.
- User runtime verification is still required to confirm the moon is visible in the active world.


## 0.1.166 corrective focus — camera-view-aligned moon presentation

- Runtime evidence showed the camera looking approximately 44 degrees below the local planetary tangent while the previous moon arc remained near the horizon; both moons therefore projected outside the viewport.
- Use the active camera's forward and screen-up axes for the visual moon arc, with orbital phase mapped into a bounded forward-facing sweep.
- Preserve generated orbital data and simulation-clock progression; this is a presentation compromise pending a future physically grounded orbital/celestial coordinate model.
- User must confirm actual in-game visibility; automated tests do not establish visual success.

### 0.1.167 verification
- Implemented local-horizon constrained moon presentation and an above-horizon diagnostic.
- Pending installed-environment regression and visual confirmation; do not mark moon visibility resolved until confirmed in gameplay.


### 0.1.168 corrective focus — moon render path
- Calculate moon clearance against the camera-height-dependent geometric planetary horizon.
- Make moon discs independent of local lighting and render after terrain.
- Expose Babylon scene membership, active-mesh participation, material readiness, and camera-layer compatibility in diagnostics.
- Do not mark moon visibility complete until confirmed in the running browser.


## Moon visibility follow-through (0.1.169)
- Preserve the geometric horizon placement from 0.1.168.
- Bypass terrain depth testing for moon presentation meshes after the horizon-clearance constraint is applied.
- Confirm visible moon pixels in the installed browser before treating astronomical presentation as complete.


## Current diagnostic task — moon visibility

- [x] Add unmistakable per-moon diagnostic markers.
- [x] Show each moon's current apparent sky path.
- [x] Provide a programmatic switch to restore normal moon presentation.
- [ ] Confirm markers and paths visibly render in the user's browser.
- [ ] Use observed positions to correct the demonstrated placement/rendering failure.
- [ ] Add a player-facing option to toggle diagnostic paths/markers when the rendering issue is resolved.


## 0.1.193 — Persistent fractal terrain foundation

- Added per-world persistent terrain JSON assets with deterministic spherical fractal parameters and authored feature records.
- Added a separate persistent climate baseline.
- Integrated the saved terrain definition with the existing spherical surface sampler, mesh, movement, and camera-clearance paths.
- Next terrain stage: add a visual global elevation preview and developer editing tools that write to the same JSON definition.
- Later stages: climate-driven surface classification, moisture/temperature maps, erosion, rivers, and gameplay-driven geological events.
- Browser verification is required before treating terrain appearance and high-relief traversal as confirmed.


## 0.1.200 terrain follow-through

- Scale local terrain coverage to planet radius and maximum camera height so the patch extends beyond the expected planetary surface horizon.
- Use smooth multi-scale landforms with distinct amplitude bands for plains, hills, and mountain regions.
- Keep local terrain samples shared by rendered vertices, player movement, spawn placement, and altitude reporting.
- Validate the visible horizon and terrain silhouette in the installed browser; automated source assertions do not prove visual quality.


## 0.1.201 terrain relief and frame-time correction

- Corrected terrain seed hashing to hash the full WLD-/SYS-prefixed seed string; the previous hexadecimal-prefix parse collapsed these labeled seeds to zero and could make unrelated worlds share the same terrain.
- Reworked the player-centered relief field into three deterministic, smooth single-octave spatial scales (approximately 500 km, 200 km, and 85 km feature scales on an Earth-sized world) with stronger but bounded plains, hill, and mountain amplitudes. This is intended to restore visible elevation without returning to dense jagged peaks.
- The detailed local patch now has a small positive elevation datum and fades that datum to zero at its boundary. This keeps local valleys from falling behind the coarse planet sphere, which previously could hide the rendered patch while movement continued to sample the lower local elevation.
- Increased local patch resolution to 320 subdivisions while reducing the distant fallback sphere to 128 segments. Reduced repeated domain-warp work and reused regional/ridge samples during terrain classification.
- Terrain patch recentering now waits for 6 km of travel rather than resampling on very small movements, reducing avoidable synchronous CPU work.
- Moon orbital guide geometry is initialized once after orbital parameters are known rather than rebuilding its tube vertices on every render frame. Moon world positions, orbital phase, fixed planet-space axes, materials, and visibility rules are unchanged.
- Corrected stale QA expectations for the existing entity metadata, finite-safe local visual-root foot offset, and planet-fixed moon orbital frame. No celestial rendering baseline was changed.
- Browser/runtime verification is pending. In particular, confirm visible landform amplitude, that the player no longer sinks below the visible patch, and frame pacing during movement/animation.


## Environmental presentation follow-through (after 0.1.219)

1. **Shoreline topology and coastal profile:** eliminate overlapping land/water surfaces, remove triangular gaps/flicker, and establish a continuous natural beach slope. Preserve 0.1.218 seabed support.
2. **Water interaction:** refine breaking-wave fronts, advancing/receding foam, wet-sand blending, and reflection stability. Validate the existing star/moon environment reflection on multiple camera angles and at night.
3. **Underwater presentation:** add visible light shafts/caustic-like patterns and tune depth visibility without obscuring the avatar or seabed.
4. **Atmosphere:** validate all UWP codes 0-F in-browser; improve the horizon scattering presentation beyond scene fog while keeping vacuum worlds clear.
5. **Terrain geology:** add recognizable broad-scale landforms and geological variation without indiscriminate high-frequency noise or regression to steep jagged terrain.
6. **Performance:** measure frame time on representative low/high hydrographics worlds and ensure water reflection uniforms and atmospheric effects remain inexpensive.


## Rendering follow-up — after 0.1.220
1. Browser QA first-person stability, visible wave displacement, and underwater fog without regressing 0.1.218 seabed support.
2. Audit and implement a coherent day/night sky and atmospheric scattering path (evaluate Babylon SkyMaterial / Atmosphere addon compatibility with the existing renderer).
3. Add hover labels for visible orbiting bodies using their stable celestial IDs and data records; improve primary star into an obvious emissive/coronal sun.
4. Return to shoreline topology and coastal surf after rendering behaviour is verified.


## 0.1.221 QA follow-up
- Validate first-person movement, mouse-look, and explicit F toggle in browser.
- Validate daylight starfield fade while retaining system stars.
- Validate hover labels against celestial objects in both camera modes.
- Validate stronger wave displacement and local avatar ripple rings; assess performance.
- Underwater avatar visibility and full water-body interaction remain browser-QA risks.

## 0.1.222 browser QA follow-up
- Confirm wheel-in enters first-person reliably and wheel-out returns to third-person without mode oscillation; verify mouse-look and avatar heading remain stable.
- Confirm the primary star is visually distinct from companions and non-stellar bodies.
- Confirm background stars disappear in daylight and return at night/twilight while real system stars remain visible.
- Assess traveling swell height, wave speed, displaced-surface reflections, and localized avatar-generated wave rings from beach, surface, and underwater viewpoints.
- Measure frame rate on representative worlds; finite-difference wave normals and ripple displacement must not cause unacceptable frame-time regressions.
- Underwater avatar visibility and the unresolved natural shoreline/coastal profile remain open items; do not mark them fixed without browser QA.


## 0.1.223 verification notes

- [x] Widen ordinary coastal elevation easing without changing the persisted terrain or collision field.
- [x] Extend the close-range surf presentation over a small band of coastal land using the same deterministic shoreline field.
- [x] Match surf-overlay elevation to the detailed land mesh and animate visible run-up/backwash with the traveling wave envelope.
- [x] Preserve vertical first-person pitch while keeping movement heading tangent to the planetary surface.
- [x] Reduce above-water fog attenuation while leaving the underwater fog model intact.
- [ ] Browser QA: verify natural beach slope and wave-driven shoreline motion from several camera distances.
- [ ] Browser QA: verify horizon/terrain distance in day and night and monitor frame rate.
- [ ] Browser QA: verify first-person look-up/look-down and movement heading on a slope.


## 0.1.224 — Skills & Mining initial vertical slice
- Add three small data-driven skill definitions (Surveying, Geology, Mining), character XP/levels, and an in-game Skills panel.
- Add deterministic world-seed resource deposits, a survey action, extraction, inventory/ledger rewards, and persistent per-character depletion.
- Keep the first mining implementation explicitly world-wide and non-spatial; 3D deposit placement, proximity, tools/equipment, scan integration, global depletion, and multiplayer mining are future steps.
- Preserve the 0.1.223 planetary environment baseline and defer first-person horizontal mouse panning rather than mixing camera changes into this gameplay feature.
- Assistant-run regression suite: 195 PASS, 0 FAIL. Browser QA remains required.


## 0.1.225 — Surveying & Inventory presentation
- [x] Compact right-docked Skills, Mining and Inventory panels.
- [x] 60-cell inventory grid presentation.
- [x] Seed-derived spherical resource concentration field sampled locally around player position.
- [x] Skill-scaled survey range, persistent newly surveyed scan regions, no duplicate XP for repeat scans in same region.
- [x] Avatar Interact animation for surveying and extraction action animation fallback chain.
- [ ] Browser QA: confirm panels are narrow and avatar remains fully visible while each panel is open.
- [ ] Browser QA: confirm heat map updates as the avatar moves to new regions and hot/cold concentrations vary visibly.
- [ ] Browser QA: confirm Surveying level increases scan range and skill XP persists after reload.
- [ ] Browser QA: confirm survey and extraction animations play correctly and return to idle.
- [ ] Browser QA: confirm 60 inventory cells render and extracted resource stacks appear in cells.



## 0.1.227 — Resource-specific surveying and raw-material quality foundation
- [x] Require explicit resource selection before a survey or extraction request.
- [x] Add independent deterministic spherical concentration fields for each selected resource and each spawn cycle.
- [x] Add configurable spawn-cycle length; use 14 days as a provisional default only.
- [x] Store a per-spawn hidden QL and material characteristics; carry them into separate raw-resource inventory lots while redacting them from normal player-facing projections.
- [x] Keep concentration separate from QL: concentration controls extracted quantity; QL does not affect quantity.
- [x] Preserve hand-sampling as the current acquisition method and keep the inventory Item Details view in its own movable/resizable window.
- [x] Allow a closer third-person zoom stop before wheel-driven entry into first-person; first-person horizontal mouse panning remains deferred.
- [ ] Browser QA: choose several resource types and confirm their heat patterns differ.
- [ ] Browser QA: confirm heat changes only after a cycle boundary; validate the provisional 14-day clock.
- [ ] Browser QA: test 0%, low, medium and high heat cells, and verify extraction quantities and persistence.
- [ ] Browser QA: verify the item details window opens separately from Inventory and can be moved/resized independently.
- [ ] Browser QA: confirm the avatar action reads as generic hand sampling rather than pickaxe mining; dedicated panning animation remains future work.

### Next stages — resource discovery and manufacturing foundation
1. [x] Add an explicit raw-resource sample assay that reveals spawn QL and material characteristics without exposing undiscovered quality.
2. Introduce hand-sampling tools/equipment and skill hooks, then add physical surface resource features and proximity constraints.
3. Expand raw resource families and acquisition methods through data-driven catalogues; keep space asteroid mining separate from planetary sampling.
4. Design processing/refining, intermediate materials, components and finished goods as multiple manufacturing stages.
5. Define how input QL and characteristics propagate into product QL, durability and selected product features. Preserve distinct raw lots and allow low-QL materials to support crafting practice/XP while high-QL materials serve premium production.
6. Defer exact spawn interval, QL balance, crafting XP curves, material mixing formulas and final product formulas until playtesting and crafting design.

## 0.1.226 — Heat-based extraction and flexible gameplay UI
- [x] Select an individual heat-map square before extraction.
- [x] Scale server-side extraction from the persisted square concentration; a 0% square yields nothing and performs no gameplay mutation.
- [x] Keep Prototype extraction actions open across result refreshes until the user closes it.
- [x] Remove broken avatar-generated swimming ripple rings and shader disturbances while preserving normal wave/reflection rendering.
- [x] Add reusable draggable/resizable Skills, Mining and Inventory windows with per-character browser-local layout persistence.
- [x] Improve inventory labels and add double-click item details plus an accessible Details action.
- [ ] Browser QA: confirm selected heat squares affect yields as expected, especially the 0% no-yield case.
- [ ] Browser QA: confirm extraction disclosure state remains open through repeated actions.
- [ ] Browser QA: confirm ripple effects are gone while ordinary waves and reflections remain intact.
- [ ] Browser QA: test window drag/resize, persisted layout after reload, and mobile bounds.
- [ ] Browser QA: verify readable 60-cell inventory labels and double-click/details behavior.
- Assistant-run regression suite: 201 PASS, 0 FAIL; browser QA remains outstanding.


## Deferred environment/UI work
- First-person horizontal mouse panning remains unresolved. Preserve the accepted 0.1.223 planetary environment and the working flexible window UI while advancing resource gameplay.

## 0.1.229 — Raw-resource quality discovery
- [x] Add a protected, revision-checked sample-analysis endpoint.
- [x] Add an Analyze Sample action to the independent Item Details window.
- [x] Reveal QL and the stored material characteristics only after a successful assay.
- [x] Reveal spawn-level quality across all current/future lots from the same spawn cycle, while preserving separate inventory lots.
- [x] Keep repeat analysis idempotent and prevent hidden QL from affecting heat-based yield.
- [ ] Browser QA: analyze a lot, verify QL/statistics appear, close/reopen Inventory, and confirm discovered data persists.
- [ ] Browser QA: extract more from the same spawn after analysis and confirm new lots inherit discovered QL.
- [ ] Browser QA: verify another character still sees the same public spawn but cannot see this character's discovered inventory quality.
- [ ] Later design: decide analysis tools, Geology skill influence, and whether assay precision has tiers.
- Automated QA: 208 CLI PASS, 0 FAIL; 170 API QA harness PASS, 0 FAIL.


## CORE 0.1.230 — Gameplay Hotbar and independent windows
- [x] Add initial six-slot bottom-centre Gameplay Hotbar.
- [x] Add monochrome white radar, pickaxe and microscope action icons to matching Skills rows.
- [x] Allow drag/drop from Skills into Hotbar, reordering filled slots, and removing assigned actions.
- [x] Persist Hotbar assignments per character.
- [x] Keep Skills, Mining and Inventory as separate movable/resizable windows so they can coexist.
- [x] Keep Item Details as its own window and preserve window positions/sizes.
- [x] ESC hides gameplay windows while the Game Menu is active, remains topmost, and Resume restores the previous open-window state.
- [x] Move Diagnostics into the Game Menu and remove its always-visible lower-left placement.
- [ ] Browser QA: drag Surveying, Mining and Geology actions onto Hotbar slots; confirm icons remain white and clicking each slot opens the expected panel.
- [ ] Browser QA: verify Hotbar layout and assignments persist across reloads and remain scoped to the selected character.
- [ ] Browser QA: open Skills, Mining, Inventory and Item Details together; press ESC; confirm the Game Menu covers all UI and Resume restores the previous windows.
- [ ] Browser QA: confirm Diagnostics is accessible from ESC and absent from the lower-left gameplay view.


## CORE 0.1.231 — Resource icon integration complete

The first six approved raw-resource SVGs are integrated into Inventory, Item Details and Planetary Survey resource selection. Remaining resource families can follow the same asset standard as their catalog definitions are added. The current icon update does not add new resource types or alter mining/crafting rules.


## CORE 0.1.232 — UI window refinement delivered
- [x] Dedicated resizable resource SVG viewer opened by double-clicking an inventory icon.
- [x] Convert Character Information to an independent floating/resizable window.
- [x] Convert World Environment to the shared floating-window framework.
- [x] Make C, I, K and V toggle their own windows; M continues to toggle the planetary map.
- [x] Preserve ESC as the only global gameplay UI clear, keeping Game Menu topmost and restoring the previous open windows on Resume.
- [ ] Browser QA: test icon-only double-click opens the SVG viewer, and non-icon double-click opens Item Details.
- [ ] Browser QA: resize the icon viewer and confirm the SVG scales without distortion; reload and confirm its geometry persists.
- [ ] Browser QA: test Character Information dragging/resizing and all C/I/K/V/M toggles while several windows are open.
- [ ] Browser QA: press ESC with multiple windows open and confirm Resume restores them.


## CORE 0.1.233 — Module Management Foundation delivered

- [x] Add Modules & Mechanics to the Universe Workbench.
- [x] Persist revisioned module activation independently per universe.
- [x] Classify required infrastructure, installed optional mechanics, and planned modules.
- [x] Add dependency-aware, non-mutating impact preview and confirmation-based apply.
- [x] Default migrated universes to existing Skills and Mining enabled.
- [x] Gate Skills and Mining gameplay APIs by the active universe's module configuration.
- [x] Preserve all character/resource data when modules are disabled or re-enabled.
- [x] Include module configuration in universe backups, restore and atomic deletion recovery.
- [ ] Browser QA: load two universes and confirm each has independent module settings.
- [ ] Browser QA: disable Mining, verify its gameplay requests are blocked while Inventory/character records remain intact, then re-enable.
- [ ] Browser QA: disable Skills and confirm the preview cascades Mining off; re-enable Mining and confirm Skills is restored as a prerequisite.
- [ ] Extend per-universe gating to each new gameplay module as it is introduced.
- [ ] Design per-module configuration/tuning panels separately from activation.
- [ ] Consider conditional module composition/boot lifecycle once per-universe runtime context is available throughout the request pipeline.


## 0.1.234 — Universe Workbench management
- [x] Replace the confusing Universe panel with a paginated listing of all saved universes, including seed/share-code status and enabled/locked state.
- [x] Add server-side 50-row pagination with First / Previous / Next / Last navigation, search, and lifecycle filters.
- [x] Put reversible enable/disable and lock/unlock icon actions on the right side of each row.
- [x] Make universe selection explicit and keep universe-dependent tabs disabled until selection.
- [x] Keep selected universe context while navigating Workbench tabs; allow multiple universes to remain enabled independently.
- [x] Preserve one-time plaintext share-code semantics while providing Workbench rotate/reveal controls.
- [ ] Browser QA: test listing with more than 50 records and confirm page boundaries/counts.
- [ ] Browser QA: select different universes and verify Modules, Characters and Discoveries are correctly scoped.
- [ ] Browser QA: toggle each universe's enabled and locked state independently and verify other universes are unaffected.
- [ ] Browser QA: generate/rotate a share code, copy it, reload, and verify the old plaintext is not shown again.

## 0.1.235 Workbench selection repair

Completed: explicit per-row Manage action, read-only selection API, and separate administration versus player lifecycle controls. Browser QA remains outstanding.

## CORE 0.1.236 — Module Manager route reliability
- [x] Replace nested `/api/universe/modules...` browser calls with direct PHP wrappers that delegate to the application router.
- [x] Provide separate direct wrappers for module configuration read, impact preview, and apply.
- [x] Improve client-side handling of HTML/non-JSON server responses.
- [ ] Browser QA on the Apache installation: load Modules & Mechanics for a selected universe and verify configuration JSON loads.
- [ ] Browser QA: run a dependency preview and apply a reversible module change, confirming player lifecycle state and saved gameplay records remain unchanged.

## CORE 0.1.237 — Characters Workbench management
- [x] Rename Characters & Travel to Characters and scope it to the universe explicitly selected with Manage.
- [x] Keep Characters and other universe-dependent tabs disabled until Manage is used; Create / Load by seed only adds/loads the universe and does not silently unlock tabs.
- [x] Provide a managed-universe character table with name, Constellation, System, World, player status, and row actions.
- [x] Paginate character records server-side at 50 per page with First / Previous / Next / Last, search, and status filters.
- [x] Add a basic administrator character creation action.
- [x] Add revision-checked administrative location editing with hierarchical Constellation → System → World validation.
- [x] Provide row-level Enable / Disable and reversible Delete / Restore actions. Administrative lifecycle routes are distinct from player gameplay lifecycle routes.
- [x] Preserve all character data when archived; restored records remain disabled until explicitly enabled.
- [ ] Browser QA: verify the Characters tab remains disabled after creating/loading a universe by seed, then unlocks only after clicking Manage in its Universe listing row.
- [ ] Browser QA: check 50-row pagination, search, and status filters using a universe with more than 50 characters.
- [ ] Browser QA: add a character and relocate it between Constellations, Systems, and Worlds.
- [ ] Browser QA: disable, enable, delete/archive and restore a character; verify inventory, skills, raw resources, and QL remain intact.

### CORE 0.1.238 — Characters Workbench selection refresh correction
- [x] Remove the colliding legacy global `refreshCharacters()` declaration so Manage-selected universe context reaches the Characters listing.
- [x] Keep all visible Characters refresh paths scoped to the currently managed universe.
- [x] Add regression coverage for selection-before-refresh ordering and prohibit cross-universe registry fallback.
- [ ] Browser QA: select a universe using Manage and confirm the Characters tab heading and listing show that selected universe.
- [ ] Browser QA: switch between two managed universes and confirm each character listing remains correctly scoped.


## CORE 0.1.250 — Dependency management and daily maintenance
- [x] Add administrator choices for Delete Item Only, Delete Item and All Dependencies, and Disable Item Only when item dependencies exist.
- [x] Preserve dependent definitions as disabled records with explicit integrity issues when the item alone is deleted.
- [x] Remove directly dependent definitions for confirmed clean deletion and back up every affected JSON file.
- [x] Add a read-only integrity audit for JSON files and known item references across global content, Universe recipes and mining definitions.
- [x] Add timestamped daily maintenance reports, latest report, a CLI runner, lock and once-per-day schedule gate.
- [x] Add Workbench controls for manual integrity scans and latest-report review.
- [ ] Configure the server cron entry using the installed CLI PHP binary; see docs/DAILY-MAINTENANCE.md.
- [ ] Browser QA: exercise all three item deletion choices against a disposable item with global and Universe dependants.
- [ ] Browser QA: run the integrity scan from Operations & QA and review its findings.
- [ ] Extend dependency registration and QA checks to all future modules and persisted player references.
- [ ] Add admin-approved repair workflows after audit findings and repair safety classes are defined.


### Item asset management (0.1.252 foundation)
- [x] Attach optional native SVG icons and GLB models to stable item IDs in Content Management.
- [x] Validate SVG markup and self-contained GLB structure before storage; store assets outside the web root.
- [x] Provide upload, replace, remove, SVG preview, and controlled asset reads.
- [ ] Add an in-editor Babylon.js GLB preview for item models.
- [ ] Reuse item asset references consistently in inventory, Item Details, crafting, equipment and world presentation.
- [ ] Browser QA: upload representative resource SVGs and GLB item models, replace each, remove each, and verify the files remain associated after item edits/renames.


## CORE 0.1.253 — Missing-item dependency-chain sanitation
- [x] Detect missing item IDs from structured integrity findings and group dependent definitions by missing item.
- [x] Follow recipe outputs into downstream recipe chains and list affected item records as well as dependent definitions.
- [x] Provide an explicit Workbench sanitation action; create backups, lock affected records, remove dependent definitions and downstream item records, clean operational inventory/equipment references, and retain marked historical ledger entries.
- [x] Keep scans read-only and block sanitation when dependency analysis is incomplete or the item has been restored.
- [ ] Browser QA: verify the Workbench lists a deliberately orphaned fixture chain, then sanitize it and confirm backups and unaffected records.

## CORE 0.1.254 — Browser and CLI QA parity
- [x] Replace the stale browser QA inventory with the canonical `tests/run.php` suite so browser and CLI QA report the same test set and outcomes.
- [x] Keep structured JSON test results for the Workbench QA panel, including per-test status and failure details.
- [x] Add isolated content-root fixtures to test successful discovery/investigation, crafting and ship fitting without restoring deleted live definitions.
- [x] Verify empty live content catalogues remain valid and untouched; test fixtures and content saves operate only in temporary directories.
- [ ] Browser QA on Apache: run Operations & QA → Run automated tests and confirm the same test count/result as the CLI runner.
- [ ] Browser QA: confirm the intentionally empty live recipe/discovery/ship-module catalogues remain empty after the test run.

## CORE 0.1.255 — PHP QA permission-scope correction
- [x] Scope PHP syntax QA to CORE's explicit PHP application source roots and top-level PHP entry points.
- [x] Exclude the independent Node.js multiplayer service tree from PHP lint discovery.
- [x] Fail clearly when an expected PHP source root is unreadable and verify the expected source population was discovered.
- [ ] Live Apache Workbench QA: rerun automated tests and confirm the permission-denied failure is gone.


## CORE 0.1.256 — PHP CLI discovery for syntax QA
- [x] Resolve a usable PHP CLI executable independently of the active SAPI.
- [x] Verify candidate executables report the CLI SAPI before using them for `php -l`.
- [x] Support an explicit `CORE_PHP_CLI` override and report a clear error if no CLI binary is available.
- [ ] Live Apache Workbench QA: rerun automated tests and confirm the PHP syntax test passes under mod_php.


## 0.1.257 follow-up
- Extend live character crafting to consume category-based inputs from inventory and enforce required tools/skills for recipe execution. Preserve legacy recipe compatibility.
- Add browser QA for Material Categories CRUD, item assignment, category recipe input round-trip, Tool-only required-tool filtering, and English-first validation copy.

## Data-safe release packaging (0.1.258 correction)
- Never ship mutable administrator-managed catalog files as replacement snapshots when the change is additive.
- Use application-managed migrations with locking, revision increments, verified backups, collision preservation, and idempotency.
- Add release-package checks that reject accidental inclusion of mutable catalogs such as `config/content/items.json` unless the update is explicitly a user-approved full restore/migration with a data-preservation plan.

## 0.1.259 populated item catalog correction
- Restore the populated item catalog using the latest supplied baseline plus the seven new 0.1.257 definitions.
- Add regression coverage requiring universal metadata on every item.
- Continue treating live administrator-created catalog entries as authoritative; source snapshots cannot recover records absent from the supplied archive.

## CORE 0.1.265 — In-game Crafting Window
- [x] Add a floating Crafting window using shared gameplay window controls, persistent geometry, ESC restoration and Game Menu access.
- [x] Bind Crafting to R while preserving K for Skills; document both shortcuts in Keybindings.
- [x] Filter recipes by character skill level by default and add an unchecked Show All Skills option.
- [x] Add drag/drop ingredient slots with ghost icons, labels, quantity validation and Material Category support across multiple stacks.
- [x] Display reusable required tools without consuming them as ingredients.
- [x] Add a large central Craft Item button with circular elapsed/remaining progress ring and connected input/output flow.
- [x] Persist crafting jobs; atomically consume ingredients at start and retain output until explicit collection.
- [x] Support output drag/drop to Inventory and right-click Move to Inventory; enforce one-time collection.
- [x] Extend inventory dependency/integrity handling for generic item instances and uncollected crafting outputs.
- [x] Add transaction, skill, tool, timer, collection, duplicate-prevention and integrity regression tests (254 PASS / 0 FAIL).
- [ ] Live browser QA: test R/K shortcuts, window drag/resize, inventory ingredient drag/drop, category inputs, required tools, timer ring, closing/reopening during a job, output drag/drop, and right-click collection.
- [ ] Review the first live crafting session for usability and then refine ingredient slot feedback and output presentation.


## World Maintenance
- [x] Add world-level Repair Missing Generation and Regenerate World Workbench actions with snapshots and generation history.
- [ ] Add registered persistent-world-object manifests and deterministic reconciliation (valid, relocated, conflict, suspended, resolved).
- [ ] Add spatial conflict preview and administrator resolution tools for structures, storage, vehicles, and other placed objects.
- [ ] Consider system- and constellation-level orchestration after world-level reconciliation is proven.
