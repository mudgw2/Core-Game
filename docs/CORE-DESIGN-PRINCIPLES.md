# CORE — Design Principles

**Status:** Active project decisions  
**Last updated:** 2026-11-27  
**Latest user-reported environment baseline:** 0.1.223 planetary environment accepted provisionally (PASS — 165 tests); first-person horizontal mouse panning remains deferred. CORE 0.1.227 adds resource-specific timed planetary spawns, independent spherical concentration fields, hidden raw-material QL, and provenance-preserving resource lots. The flexible UI is user-confirmed working in 0.1.226; browser QA of the 0.1.227 resource flow remains pending.

This document records durable design decisions. It is intended to guide implementation without forcing premature implementation of future systems.

## 1. Balanced incremental development

Develop all major game systems in small, coordinated increments. Avoid allowing one subsystem to become highly advanced while other foundational systems become difficult to integrate or recover. Prefer small, testable changes that keep the whole game progressively playable. Not every release must touch every area, but the roadmap should rotate attention across world, environment, character, gameplay, multiplayer, and interface.

## 2. Procedural generation and persistence

- Prefer deterministic, seed/formula-based generation for repeatable environmental content rather than storing large collections of generated assets.
- Use stable identities and explicit generator/schema versions.
- Separate generated baseline from player-authored or gameplay-persistent changes.
- Persist seeds, parameters, generator versions, and meaningful exceptions/changes; reconstruct deterministic baseline where possible.
- Do not regenerate over established persistent player changes.

## 3. World hierarchy and world detail

- Preserve the hierarchy Universe → Constellation → Star System → World.
- World profiles are derived deterministically from universe/system/world identity and should evolve toward richer physical, geographic, atmospheric, climatic, geological, hydrological, ecological, settlement, and resource layers. Current physical values are explicitly labelled deterministic estimates, not authoritative astrophysical measurements.
- Keep these layers conceptually distinct but geographically consistent and interoperable.
- Distinguish generated world facts from what a character has discovered; scanning and exploration should reveal knowledge progressively.
- Traveller/UWP concepts are useful references, not a required external data format.

### Persistent planetary terrain layers (0.1.193)
- Each world has a separate, persistent terrain JSON asset containing a stable terrain seed, generator/schema version, fractal parameters, and authored modifications; do not store a giant generated heightmap as the default source of truth.
- Generate the terrain asset atomically only when missing. Never overwrite an existing valid terrain definition when generator code changes.
- Keep generated terrain, developer-authored modifications, and later gameplay/simulation changes logically distinct.
- Keep climate as a separate persistent layer. Elevation may influence temperature and other climate calculations, but climate maps must not be used as the primary elevation generator.
- A visual elevation preview/editor should edit the same authoritative JSON asset rather than creating a competing terrain data source.

## 4. Astronomical and planetary simulation

- The visible sky should be driven by the actual generated star-system data, not merely decorative background elements.
- Natural satellites are represented by deterministic world data including stable identity, approximate diameter, orbital radius, period, inclination, and phase. The renderer should support multiple moons and derive their positions from the authoritative simulation clock. Orbital distances may be visually compressed for readability, but their data-driven period/phase relationships should remain coherent.
- Planetary time is server-authoritative and persistent per universe/world; clients interpolate and synchronize rather than owning simulation time.
- Surface movement and orientation must respect spherical geometry and local tangent directions.
- Future jumping must follow local surface-normal/gravity behavior rather than a flat-world vertical axis.

## 5. Character and gameplay systems

- Character data, skills, equipment, world resources, and gameplay modules should interact through clear contracts rather than tightly embedding one feature inside another.
- Skills are data-driven and stored on the character record. Skill definitions live in editable JSON; legacy characters receive a read-only default sheet until a gameplay award first persists progress.
- Skill progression is server-authoritative. XP awards and the associated gameplay reward must commit in the same character-record transaction with revision checks.
- Mining is the first skill/module vertical slice: deterministic resource spawn instances are derived from stable world identity and time-cycle identity; surveys progress Surveying/Geology; hand-sampling progresses Mining and updates inventory/ledger/depletion atomically.
- Resource choice is explicit. Every resource has its own persistent-within-cycle spherical concentration field; changing the selected resource changes the heat map. The same field is stable within a spawn cycle and regenerates for a new cycle. The current 14-day cycle is a configurable prototype default only, not a finalized design choice.
- Concentration and material quality are separate. Concentration controls recoverable quantity; 0% yields nothing. A spawn has a separately generated hidden QL and resource characteristics, persisted with each extracted raw lot but omitted from ordinary player-facing API projections until an analysis mechanic is designed. QL never changes extraction quantity.
- Keep raw lots and their spawn provenance separate. Never merge lots of differing QL/characteristics into an indistinguishable stack. Low-QL resources must remain useful for future crafting practice/XP progression; high-QL materials are pursued for stronger finished products. Exact XP formulas, mixing rules and final-item QL/durability formulas remain undecided.
- Treat raw resources as the beginning of multi-stage production: extraction → processing/refining → intermediate materials → components → finished products. Each stage should preserve or explicitly transform material provenance and quality contributions. Do not collapse the production chain into one-step recipes by default.
- Current planetary collection is hand sampling/panning. Do not present it as pickaxe mining or require mining equipment that does not yet exist. A purpose-built sampling animation/tool prop is future work. Space asteroid mining, chemical/gas/water/energy harvesting, hunting, and flora gathering are distinct acquisition methods and should not be conflated with current planetary hand sampling.
- The initial mining prototype still uses world-level resource spawn records and per-character depletion. It does not yet claim physical 3D resource nodes, per-cell physical stock/depletion, proximity checks, tool requirements, resource analysis, crafting, or universe-global depletion.
- Keep the active resource catalogue small and JSON-driven while its contracts support later resource families, acquisition methods, exceptional spawns, and material-specific characteristics.

## 6. Modules and fallback behavior

- CORE Base provides essential runtime behavior and simple fallback representations.
- Optional modules may provide richer definitions, algorithms, content, or presentation (for example geology, vegetation, hydrology, structures, and mining).
- Missing or disabled optional modules must not make core worlds unplayable; use safe base behavior or fallback content.
- Module dependencies and registration should remain explicit and validated.

## 7. Technology Level

Technology Level is a cross-cutting concept that will eventually influence worlds, infrastructure, equipment, capabilities, services, species, classes/roles, and other relevant entities. Universe TL establishes a starting context, with initial child-level caps that are not necessarily permanent. TL advancement is deliberately deferred; do not implement it prematurely, but avoid architecture that makes future TL integration difficult.

## 8. Multiplayer and authority

- Shared-world state that must agree across clients is server-authoritative.
- Client movement is expressed in a well-defined local planetary coordinate frame and validated/bounded by the server.
- Test tools must be developer-only and must not bypass normal account ownership, authorization, or persistence safeguards.
- Multiplayer testing should cover synchronization, reconnection, movement, time, and state consistency.

## 9. Presentation and interface

- Babylon.js is the intended 3D engine; do not introduce Three.js.
- Initial world art direction is low-poly, using simple geometry, faceted silhouettes, restrained colors, and minimal textures.
- Keep gameplay systems and data contracts ahead of presentation polish, but iterate UI alongside the rest of the game to prevent it becoming disconnected from actual functionality.
- Penpot designs supplied by the user should guide a later deliberate UI implementation pass.

## 10. Compatibility and delivery

- Preserve existing player data, universes, accounts, secrets, and storage during code updates.
- Use focused incremental patches and real regression tests.
- Keep project Markdown continuity documents current as implementation, test results, architecture decisions, and priorities change.
- Repository documentation is the durable source of truth; chat memory is supplementary.


## Visible presentation is part of feature completion

A generated property or scene object is not considered delivered gameplay merely because it exists in data or source code. Player-facing features must be visually legible and runtime-verifiable. Character animation remains separate from movement physics; procedural environmental detail must remain deterministic from world seeds.


## Rendering reliability — 0.1.157

- Background phenomena that should be independent of world geometry, camera distance, and terrain occlusion should use a screen-space/background rendering path rather than distant world-space meshes when that materially improves reliability.
- Environmental presentation must remain deterministic from the universe/system seed, and visual layers must be disposed with their owning scene/environment.
- Character animation transitions should blend from the currently displayed pose where supported, while gameplay physics remains authoritative and independent of animation clip timing.


## Animation playback reliability — 0.1.158

- Keep imported GLB AnimationGroup playback on the established Babylon.js start/stop path unless a transition method is verified in the running game.
- Do not enable per-group blending solely on the basis of static API assumptions; test all locomotion and jump clips in-browser before adopting a new transition mechanism.
- Jump physics remains independent of animation playback and must continue to work if an animation clip is absent or fails.


## Celestial presentation reliability — 0.1.159

- Surface-view celestial objects must be positioned relative to a stable local sky frame and the player's planetary surface orientation, not assumed global axes that may place them behind terrain or outside the initial camera view.
- Preserve deterministic orbital data while allowing a presentation-scale sky arc that remains discoverable from the playable camera framing. Clearly distinguish compressed visual presentation from physical orbital simulation.
- Test fixtures may add deterministic content only when tightly scoped to a named seed and stable entity ID; normal generation for all other universes and systems must remain unchanged.
- Generated celestial data is not considered delivered until the corresponding object is visible and testable in the running game.


## Jump and planetary camera reliability — 0.1.160

- Animation phase changes must follow gameplay state (takeoff, apex/airborne, landing, grounded), not depend solely on authored clip duration. Movement physics remains authoritative and animation playback must not be overwritten by idle locomotion while airborne.
- Camera pitch and zoom are player controls. Planetary surface safety constraints must prevent terrain penetration without making the sky inaccessible or preventing a useful close-view mode.
- Celestial objects must be framed at altitudes that can be discovered from the normal playable camera; an object technically above the geometric horizon but hidden below the default view is not a successful player-facing feature.


## First-person camera and sky framing — 0.1.161

- The planetary camera supports distinct third-person, close, and first-person modes. First-person is centered at character eye height, hides the local character model to avoid head/body clipping, and must not be forced back outside the terrain by third-person clearance constraints.
- Wheel zoom is allowed to transition into first-person; zooming outward restores a safe third-person camera. Explicit mode cycling remains available through the `F` key.
- Astronomical objects must be framed for the actual default camera view, not merely placed above the local horizon in abstract world coordinates. Moon presentation must remain legible at night while preserving deterministic, clock-driven phase/orbital data.


## Runtime diagnosis before visual guesswork
When a rendered object is persistently absent, inspect the live scene state (data count, mesh creation, enabled/visible state, material, world position, camera distance, and projected screen position) before changing visual scale, brightness, or placement. Prefer measurable diagnostics over speculative rendering adjustments.


## Browser shortcut compatibility — 0.1.164

- Gameplay keybindings must only handle unmodified keys. Ignore Ctrl, Command/Meta, and Alt modified key events so browser, operating-system, and standard copy/paste shortcuts retain their native behavior.
- Continue to exclude editable controls and contenteditable targets from gameplay shortcuts.


## Camera-relative moon presentation — 0.1.165

- Derive the moon presentation tangent frame from the active camera direction on every update, projected onto the local planetary tangent plane.
- Do not freeze the presentation frame from the initial camera heading: subsequent camera reorientation can otherwise place the moon behind the viewer.
- Keep this as a rendering/presentation transform. Preserve generated moon records, deterministic orbital parameters, and simulation-clock authority.


## Astronomical presentation clarification (0.1.166)

The current surface-game moon display is a camera-relative presentation arc designed to keep generated moons discoverable in the active viewport. Generated phase, period, inclination, and radius remain data-driven, but the displayed path is not a physically accurate orbit. A future astronomy pass may replace this compromise with a world-fixed orbital frame and camera-independent celestial geometry once the full planetary/camera coordinate model is validated.

### Astronomical presentation constraint (0.1.167)
Moon presentation coordinates must respect the local planetary surface normal. Camera orientation may determine the azimuthal heading, but must not cause moon positions to point through the planet. Runtime visibility diagnostics should distinguish viewport projection from being above the local horizon.


## Astronomical render verification (0.1.168)
The visible horizon is the geometric tangent to the planetary sphere from the camera position, not simply the local tangent plane. Moon diagnostics must separately verify geometric horizon clearance, Babylon scene membership, active-mesh selection, material readiness, and camera layer compatibility. Moon presentation materials must remain visible independently of local terrain lighting.


## Moon visibility acceptance rule (0.1.169)
Moon presentation positions must clear the geometric planetary horizon and remain outside the planetary surface. When those conditions are met, rendering must not allow terrain depth-buffer artifacts to suppress the moon discs. Moon materials are opaque, self-lit, and rendered after terrain; visual runtime confirmation remains mandatory.


## Astronomical rendering diagnostics

Temporary moon diagnostics may render conspicuous markers and apparent sky-path guides without modifying authoritative generated moon records or orbital parameters. Diagnostic presentation must be independently switchable from normal moon appearance. Apparent sky paths must not be described as physical orbital trajectories.


## Diagnostic celestial visibility proof — 0.1.181
When a celestial mesh remains invisible despite being present and active in the Babylon scene, provide a temporary screen-space proof representation projected from the live mesh position. Use unmistakable high-contrast markers, labels, and orbital traces that are independent of scene depth and mesh occlusion. Report the number of objects projected into the active viewport. This is a diagnostic aid, not a substitute for correcting the underlying 3D render path or delivering the final naturalistic appearance.


## Planet-fixed planetary moons — 0.1.182

- Planetary moons are actual 3D celestial bodies anchored to the parent planet's world-space origin. Their orbital frame is fixed in planet coordinates and must never be rebuilt from the live camera direction or camera position.
- Camera rotation changes only the camera projection of moon positions; it must not move the moons in world space.
- Moon meshes and their complete orbital tubes share the same planet-fixed orbital basis, radius, inclination, and simulation-clock-driven phase.
- Bright white, emissive, depth-independent development rendering remains enabled until the user confirms that the actual 3D moons and their orbits are visible and behave correctly. Screen-space moon substitutes are not acceptable as proof of 3D behavior.
- Development depth bypass may reveal far-side moons through the planet. This is a deliberate temporary visibility aid and must be distinguished from final naturalistic occlusion.


## Terrain patch/base-surface agreement

- A high-resolution player-centered terrain patch must never be hidden below the coarse planet fallback mesh while movement samples the patch's lower elevation. Local relief therefore uses a positive datum that fades to zero at the patch boundary, keeping the two surfaces visually and mathematically consistent.
- The local patch is the close-range relief source; the planet-wide sphere is a lightweight distant fallback. Avoid excessive global sphere tessellation when it does not contribute visible close-range detail.
- Expensive CPU terrain resampling and static orbital guide geometry updates must not run at render-frame frequency unless their source state actually changes.


## Coastal terrain continuity — 0.1.212

- The shoreline is derived from the same deterministic planetary field used by terrain and ocean clipping; it must remain spatially stable while the player moves.
- Ordinary terrain elevation and close-range relief must transition gradually inland from sea level. Avoid narrow elevation ramps that read as artificial coastal walls.
- Reduce fine local relief near the waterline while retaining broad inland landforms. Explicit authored geological features may remain locally steep when intentionally defined.
- Do not increase mesh tessellation or per-frame terrain cost merely to soften coastlines; prefer deterministic height-field shaping.


## Shared shoreline topology — 0.1.213

- Close-range land and water must be clipped from the same fixed source triangles and deterministic hydrographics boundary samples. Independently tessellated coastlines create visible serration, gaps, and mismatched edges.
- The local water surface must share the land patch's fixed planetary coordinate frame; it must not recenter with player movement.
- Keep the shoreline wave displacement at zero and increase it gradually offshore so animated water does not pull away from the coast.
- Keep the planet-wide ocean as a distant fallback, but use the higher-resolution local water patch for near-field presentation. Avoid increasing the existing terrain or water source tessellation.
- Preserve the accepted inland terrain field and character-grounding implementation while iterating on shoreline topology.


## Shoreline seam and surf treatment — 0.1.214

- A clipped shoreline vertex must carry explicit boundary metadata. Never infer its land elevation by reclassifying the interpolated normal: floating-point threshold rounding can turn a sea-level boundary into an ocean-depth vertex and create enormous triangular walls.
- Land and water boundary vertices must use the exact same radial sea-level datum. Keep the one-millimetre visual water offset only for non-boundary water vertices; do not allow wave displacement at the shoreline.
- Shallow-water foam may be layered using deterministic world-space vertex-colour animation at a throttled update cadence. Foam should form irregular advancing surf crests in a narrow coastal band, not a uniform white outline.
- Prefer this lightweight wave/foam treatment over fluid simulation. Preserve the fixed shoreline topology, current mesh resolution, inland terrain, and frame-time budget.
- Water effects must follow the real shoreline and must never be used to hide broken terrain geometry.


### Procedural planetary water presentation (0.1.215)
- Close-range ocean presentation uses a Babylon.js shader with layered world-space wave patterns, fine surface variation, depth tint, view-angle highlights, and broken shallow-water foam.
- Foam is constrained by the deterministic shallow-water mask derived from the existing hydrographics field; it must not be used to disguise shoreline topology defects.
- Prefer shader-time animation over per-frame CPU colour/normal reconstruction. Do not add fluid simulation or increase terrain/water tessellation without measured need.
- Wet-sand rendering remains a separate future land-material task; 0.1.215 does not implement it.


### Water shader reference adaptation (0.1.216)
CORE's close-range spherical ocean should reuse the layered `Water_WaveShape` and `Water_GetWaves` approach from the Babylon.js Beach Viewer reference, adapted through overlapping spherical projections. The existing deterministic shoreline mask controls wave attenuation; the coast itself remains fixed. Do not substitute colour-only sine bands for actual vertex displacement. Authored Blender vertex groups and morph targets are not assumed to exist on CORE's procedural mesh.


## CORE 0.1.217 — Head-submersion swimming animation

- The local avatar resolves a dedicated swimming clip from the imported GLB animation groups and locates the humanoid head bone.
- Each gameplay frame compares the head's world-space radial distance with the procedural ocean datum at the head's location. Land locations are explicitly excluded.
- A small enter/exit hysteresis band prevents wave motion and floating-point noise from repeatedly switching the animation at the waterline.
- The swim animation takes priority while submerged; existing walking, running, idle, and jump animation selection resumes after the head clears the water. Movement physics and controls are unchanged in this animation-only update.
- If the GLB has no recognizable swimming clip, CORE logs a warning and preserves existing locomotion animations rather than failing avatar loading. Browser verification of the actual GLB clip name and transition remains pending.

## Continuous coastal bathymetry and collision

- The procedural ground/collision field continues beneath ocean regions. The seabed meets the land shoreline at the shared sea-level datum and deepens smoothly offshore; never introduce a fixed-depth step at the first water sample.
- Land relief exaggeration must not amplify ocean depth. Local player movement samples the same analytic terrain field over land and underwater, while the water surface remains a separate visual plane.
- Shoreline collision fixes must not alter water shader presentation or accepted inland terrain relief unless explicitly required and separately tested.


## Environmental rendering integration — 0.1.219

- The close-range ocean may use inexpensive environment reflections from the existing astronomical star texture and actual simulated moon positions. Do not render a second full scene or introduce a fluid simulation solely for reflections.
- Water must be alpha blended and must not hide the avatar or seabed when the camera is submerged. Underwater appearance is driven by camera position relative to the planetary water datum, not by the avatar's animation state.
- Underwater optics should combine blue-green absorption, distance fog, and altered ambient fill while preserving the existing seabed movement/collision field.
- The UWP hexadecimal atmosphere digit remains authoritative. Atmospheric scattering and fog must be visible at gameplay distances, while vacuum worlds remain optically clear. Do not invent gas composition for atmosphere codes A-F without explicit composition data.
- First-person camera placement must be aligned with the avatar's current tangent heading and local planetary up direction. Preserve third-person camera behavior and mouse-look controls.
- Surface wave displacement must fade to zero at the shared shoreline. Foam should be limited to the shallow coastal band; neither foam nor transparency may conceal broken shoreline topology.
- Keep shoreline topology, broad terrain geology, wet-sand blending, and full underwater caustics as separately testable tasks. Do not claim they are solved by this rendering foundation.


## Coastal surf presentation (0.1.223)

The terrain hydrographics field remains the authoritative land/water and collision boundary. Close-range surf may extend visually over a small coastal presentation band, but that band must be derived from the same field, drape against the same detailed terrain elevations, and fade with wave crest/backwash. It must not modify saved geography, persistent terrain definitions, or gameplay collision.


### Survey field and inventory presentation (0.1.225)
- The resource-concentration field is deterministic from the stable world seed and spherical surface coordinates; sample it locally around the character instead of persisting a giant global texture/heightmap.
- A survey scan records the character's explored scan region and latest local heatmap. Repeated scans within the same quantized region are read-only and must not award repeat XP.
- Survey range is governed by Surveying skill. Keep concentration distribution world-wide and seam-safe across longitude wrap and poles.
- Skills, Mining/Surveying, and Inventory are compact right-docked overlays; they must leave the avatar and world visible and must not force a modal pause while gameplay panels are open.
- Initial inventory presentation is 60 cells. Container extensions and final stack/slot rules are deliberately deferred; do not imply the current resource dictionary is a finalized item-container model.
- Use the bundled humanoid GLB's existing Interact and harvesting/chopping clips for action feedback. Tool props and tool requirements are a separate subsequent design/implementation step.


## Heat-weighted mining and flexible gameplay windows (0.1.226)

- Survey heat is a deterministic concentration signal sampled on the sphere. Extraction uses the player's selected survey square, not a client-supplied heat percentage. The server resolves row/column against the latest persisted survey map.
- Base extraction quantity is rounded from requested quantity × concentration percentage. A 0% square yields zero and must not alter vein depletion, inventory/ledger, Mining XP, or character revision. Mining skill bonuses apply only to a positive heat-adjusted base yield and must never turn a cold square into a resource source.
- Keep the extraction-actions disclosure open across API refreshes if the player left it open. Only explicit user closure or leaving the Mining panel should collapse it.
- Skills, Mining, Inventory and future gameplay windows should use the shared window interaction model: drag by title bar, resize by a visible corner grip, clamp to viewport bounds, and persist per-character layout locally. Default placement remains compact on the right side; panel movement/resizing must not disable world movement unnecessarily.
- Inventory begins as a 60-cell presentation grid, not a finalized container/slot model. Full item labels must remain legible. Selecting an item is distinct from opening its details; double-click opens details, with an explicit Details action as an alternate input method. Item details read the existing JSON catalogue and must not invent value or equipment data that is not defined.
- Avatar-generated swimming ripple rings and avatar-centred ripple shader effects were removed in 0.1.226 at the user's request because their presentation was broken. Preserve ordinary ocean waves, shoreline surf, foam, and environment reflections. Do not reintroduce avatar ripples without explicit design approval.

## Raw-resource quality discovery (0.1.229)
- Resource concentration/heat and Quality Level (QL) are independent. Heat controls the amount recovered; QL describes intrinsic raw-material quality and never changes the extraction-yield calculation.
- Spawn QL and characteristics are hidden until the player explicitly analyzes an extracted sample. Normal inventory and character API views must redact undiscovered QL and material statistics.
- Analyzed quality belongs to a resource spawn (world + spawn ID + spawn cycle). Discovering one representative sample identifies all of that character's lots from the same spawn; later lots from that spawn inherit the discovered state. Separate lots must still retain their own identity and quantity/provenance.
- Low-QL raw materials must remain useful for future crafting practice and XP progression. High-QL materials will support premium production and product quality/durability/features; do not make high QL universally preferable for every purpose.
- The 0.1.229 field assay is a temporary basic discovery interaction with no equipment requirement and no XP award. Analyzer tools, tool tiers, Geology influence, and assay precision must be designed separately before they are implemented.
- Keep final-product QL, durability, and characteristic propagation unresolved until multi-stage processing/refining/manufacturing is designed. Preserve material provenance across each intermediate stage.


## Gameplay action bar and persistent interface windows (0.1.230)
- Skill actions are registered by stable action identifiers, not bound to individual window filenames. Initial registered actions are `planetary.survey.open`, `planetary.mining.open`, and `resources.analysis.open`.
- Skill action controls are square, monochrome white SVG line icons: Surveying uses a radar/sweep symbol, Mining a pickaxe, and Geology a microscope. Do not add coloured icon artwork; interactive focus/hover may change the neutral button surface only.
- The bottom-centre Hotbar has six initial slots. Players drag Skill action icons onto slots, click filled slots to invoke actions, and can reorder/remove slots. Hotbar assignments persist per character in browser-local storage.
- Skills, Mining/Surveying, Inventory, and Item Details are separate gameplay windows and may remain open together. Opening another gameplay window does not close the existing ones. Positions/sizes persist per character through the shared window-layout mechanism.
- ESC is the sole global keybind that temporarily clears gameplay windows and opens the Game Menu. It hides the Hotbar and raises the menu above all windows. Resume restores the previously open gameplay windows, Item Details and map state. Explicit window close controls remain the way to permanently close a gameplay window.
- Diagnostics is not a persistent lower-left gameplay overlay. It is hidden during normal gameplay and mounted within the Game Menu's Diagnostics section.


## Resource icon art standard (0.1.231)

CORE resource inventory art uses user-approved native SVG assets on a transparent 128x128 canvas. Maintain the established low-poly mineral style, facet density, three-quarter composition, lighting and material-specific palette. Resource artwork may be colored; gameplay action icons in Skills and the Hotbar remain simple white monochrome SVGs. Keep all icon references data-driven in `config/content/items.json` and assets beneath `assets/items/resources/`.


## Resource Icon Viewer and keyboard-toggle windows (0.1.232)
- Double-clicking a resource SVG in Inventory opens a dedicated Resource Icon Viewer sibling window. The content area shows only the artwork; it does not embed Item Details or alter Inventory dimensions.
- SVG artwork is displayed with proportional containment and scales with the viewer window while preserving its aspect ratio. The viewer is independently movable/resizable and its geometry is saved per character.
- Double-clicking the non-icon portion of an item cell continues to open Item Details. The explicit Details control remains.
- Character Information (`C`) is a standard floating gameplay window, independently movable/resizable and explicitly closable. World Environment (`V`) follows the same framework.
- Assigned window keys toggle only their associated window: `C` Character Information, `I` Inventory, `K` Skills, `V` World Environment. `M` toggles the planetary map. Other open gameplay windows remain untouched.
- ESC remains the sole global UI-clear key. It hides gameplay windows, Item Details, Resource Icon Viewer, map and Hotbar, displays the Game Menu above all interface layers, and Resume restores the previous visibility state.


## Modular gameplay activation (0.1.233)

- Separate essential CORE infrastructure from optional gameplay mechanics. Runtime, universe identity/generation, character identity, content definitions and data management are required infrastructure and cannot be disabled through the gameplay module manager.
- Optional gameplay mechanics are independently enabled per universe. The same account/character platform may therefore use different module configurations in different universes.
- Every optional module declares dependencies. A module cannot remain active when a required dependency is disabled; previews must show dependency cascades or prerequisite activation before apply.
- Module changes are previewed and revision-checked before persistence. Stale previews must be rejected.
- Disabling a module blocks its gameplay API for the affected universe but never removes the module installation or deletes saved character/module data. Re-enabling restores access to existing data.
- Universe backups must preserve module configuration and checksums. Universe deletion must include the module configuration in the same atomic stage, rollback and verification process as its universe record.
- Current 0.1.233 scope is per-universe runtime gating of Skills and Planetary Surveying & Hand Mining. Service classes remain registered at application boot; future architecture work may conditionally compose module services where the lifecycle permits. Per-module balance/tuning editors and dynamic code installation are not yet implemented.


## Universe Workbench selection and lifecycle (0.1.234)
- Universe selection is separate from lifecycle. A universe can be enabled or disabled and independently locked or unlocked; Workbench selection only determines the context for universe-scoped tools.
- Multiple universes may be enabled at the same time. Do not impose a single-active-universe restriction at the administrative Workbench level.
- Universe-scoped tabs remain disabled until one saved universe has been selected. Global Workbench areas remain available without a selection.
- The saved-universe listing is paginated at 50 rows server-side and must not require the browser to load every record. Seeds and stable IDs are displayed. Lifecycle controls stay on each row.
- Share codes are secrets: persist only a strong hash. The Workbench can show whether a code exists and can rotate it, but a plaintext code is shown only once at generation. Do not add plaintext token recovery to listing APIs.

## Workbench selection and player lifecycle separation

Administrative selection is never the same operation as player access control. A disabled or locked universe must remain manageable by administrators. Manage is read-only; Enable/Disable controls player entry; Lock/Unlock controls gameplay mutations. Selecting a universe must not change saved game data.

## Application-router API access from subdirectory installs (0.1.236)
For Workbench calls that require application-router routes, prefer explicit PHP API wrapper files under `/api/` when Apache rewrite behavior may differ across installations. A wrapper should set the intended internal `REQUEST_URI` and require `public/index.php`, leaving the normal router, security guard, development-network restriction and service validation in effect. Client code should detect non-JSON responses and report status/content type rather than assuming every server error is JSON.

## Administrative Character Management (0.1.237)
- The Characters Workbench is scoped only to the universe explicitly selected through the Universe listing's Manage action. Creating/loading a universe by seed does not implicitly select it for administration or unlock universe-dependent tabs.
- Character administration is distinct from player gameplay lifecycle and travel. Administrative location changes may relocate a character directly to any valid Constellation/System/World in the managed universe and are guarded by ownership, hierarchy validation, and optimistic revision checks.
- Administrative enable/disable controls player access only and must not change character lock state or saved progress. Admin actions are allowed even when the managed universe itself is disabled or locked for players.
- The Workbench Delete action is a reversible archive, not a hard delete. All character data must be preserved; restored characters remain disabled until explicitly enabled.
- Character listings are scoped to the managed universe and must be paginated on the server at 50 records per page.


## Character tools and baseline activities (0.1.241)
- Tools improve or specialize activities; they should not be universal gates that prevent basic participation. Characters can perform low-yield, low-proficiency baseline actions without specialized equipment where the activity reasonably permits it.
- Skills represent character proficiency; tools represent owned/equipped capabilities; recipes represent production requirements. These concerns must remain separate and composable.
- Tool ownership and equipment are distinct. Inventory instances are reusable; an explicit equipment slot controls whether an activity receives the tool's benefits. Equipment state is server-authoritative and revision-checked.
- The Mineral Scanner is a surveying instrument, not fundamentally an extraction tool. The current small extraction bonus is provisional for testing only and must be removed when dedicated extraction equipment is implemented.
- Hand surveying is a basic surface-level activity (2×2, 60 m range, minimal XP, extraction capped at one unit/action). Scanner surveying uses the larger skill-scaled field. Both methods operate on the same underlying resource distribution and must not create or alter deposits.
- Future surface resources (e.g. exposed rocks, trees, gas pockets) may support basic hand gathering; specialized extraction equipment should provide materially greater productivity.

## Inventory-driven equipment and extraction UI (0.1.242)
- Inventory is the player-facing source of truth for equipment actions. Equip/Unequip belongs in the item's right-click context menu, not duplicated in activity windows.
- Every equipped inventory instance must have a clear yellow outline. This state is derived from the server-authoritative equipped-item mapping; it is not a client-only flag.
- Activity windows inspect equipped inventory state and automatically select the applicable method/capabilities. They do not expose duplicate equipment toggles or maintain a second equipment state.
- Item Details may present the actual item GLB in an interactive Babylon.js preview. A larger viewer should support orbit and zoom while remaining a separate movable/resizable gameplay window.
- Surveying and extraction are distinct interactions. `Extract Here` opens a dedicated Extraction window with selected location/resource context and the Extract action; it replaces inline prototype extraction disclosures.

## Structured recipe definitions and authoring (0.1.243)
- Recipe authors create recipes through repeatable form rows populated from stable item IDs in Content Management > Items; routine editing must not require hand-written JSON.
- A recipe may contain multiple input rows and multiple output rows. Each row identifies an item and quantity. Input rows may carry additional structured requirements such as minimum QL; future requirements should extend the row's `requirements` object without changing the row editor's basic interaction model.
- The application may expose the generated JSON for inspection, copying, export, and APIs, but the form remains the primary authoring interface.
- Legacy recipe definitions should remain readable and be normalized when edited/saved. Managed-universe recipe administration remains distinct from player crafting execution until an explicit integration step connects them.

### Content catalogue authoring (0.1.245)
- Content Management is a searchable, 50-entry paginated table driven by the retained Content Type selector.
- Entry Save/Update persists immediately through the authoritative catalogue validation and revision-checked atomic-save service. Stable IDs remain immutable.
- Entries support enabled/disabled state; absent `enabled` is treated as enabled for backward compatibility. Disabled items are not offered for new recipe component selections.
- Recipe Input/Output selectors refresh their Items data at interaction time so newly saved content becomes available without restarting the Workbench.
- Item Characteristics Manager is a separate subtab within Content Management.


## Dependency management and automated data integrity (0.1.250)
- Destructive content operations must first analyze registered dependency sources and show administrators the exact dependent definitions, stable IDs, fields, storage locations and lifecycle states.
- Item deletion offers three explicit policies: Delete Item Only (preserve dependants, disable them and record unresolved references), Delete Item and All Dependencies (remove the item and the directly identified dependent definitions after confirmation), and Disable Item Only (retain the item and its definitions while disabling the item). All file changes must be backed up and server-enforced. Player-owned inventory, resource lots, tool instances and equipment references must be included in dependency analysis; historical ledger entries are retained and marked when their item definition is removed. Disabled definitions and any definitions requiring disabled items are withheld from client-facing catalog projections and new gameplay operations.
- When an item has already been removed and dangling references remain, the Integrity Workbench must group findings by missing item ID and show every dependent definition with its source file, stable ID, field, status and chain depth. For recipe chains, follow outputs into downstream recipes/modules and include the resulting dependent item records in the proposed cleanup. Sanitation is an explicit administrator decision, never automatic: show the complete chain, back up every affected file, remove the dependent definitions and downstream item records selected by the chain policy, clean operational inventory/equipment references, and retain historical ledger rows with a marker. Existing unrelated content and player data must remain unchanged.
- A shared dependency registry/service is the long-term direction; modules should declare their references so future content types do not require bespoke deletion logic.
- Data-integrity QA is read-only by default. It audits JSON readability/structure and known cross-module references, reports errors and warnings with file/record locations, and never silently rewrites or deletes player/game data. A separate, explicitly confirmed sanitation action may resolve a listed missing-item dependency chain after creating recoverable backups.
- Daily maintenance runs from the server CLI at an administrator-configured time and timezone, uses a lock and once-per-day marker, and writes timestamped plus latest reports. Repairs remain a separate, explicitly authorized policy; ambiguous or destructive repairs require administrator approval.
- Modules should be able to register QA checks as the game expands. The Workbench presents findings and supports manual scans; scheduled scans operate independently of player logins.


### Item artwork and model assets (0.1.252)
- Every content item may independently have an optional native SVG icon (`icon_asset`) and optional GLB 3D model (`model_asset`). Either, both, or neither are valid.
- Asset references belong to stable item IDs, never display names. Renaming an item must not break attached artwork or models.
- SVG remains vector and is sanitized with a conservative allow-list; do not rasterize icons or permit scripts, event handlers, embedded raster images, or external references.
- GLB remains binary glTF 2.0. Require self-contained resources and reject external URIs. Preserve the original model bytes.
- Store item assets outside the public web root and expose them through controlled application endpoints.

### QA suite parity and isolated content fixtures (0.1.254)
- The Workbench browser-triggered QA endpoint and the CLI test runner must execute the same canonical test suite. They must not maintain separate test inventories that drift or report contradictory release status.
- Tests for gameplay definitions must use isolated temporary content catalogues. An intentionally empty live recipe, discovery, or ship-module catalogue is valid user data and must never be populated or mutated merely to satisfy QA.
- Positive-path tests must still exercise discovery, investigation rewards, crafting, and ship fitting with explicit fixtures; empty-catalogue tests must verify safe, non-mutating behavior separately.
- Any temporary content-root override is scoped to a callback and restored in a `finally` block. QA must not alter live content catalogues, revisions, assets, or player records.

### PHP QA source boundaries (0.1.255)
- PHP syntax QA scans explicit CORE PHP application roots and top-level PHP entry points. It does not recurse through the separate Node.js multiplayer service, its scripts, or `node_modules`.
- Expected PHP source roots must be readable; unreadable application roots are a test failure, not silently skipped. PHP syntax failures within scanned roots remain failures.


### PHP CLI discovery for syntax QA (0.1.256)
- The canonical QA runner must not assume `PHP_BINARY` identifies a CLI executable; under Apache mod_php it may identify a server binary or another non-CLI executable.
- Resolve an executable candidate and verify it by probing `PHP_SAPI` before running PHP syntax checks. Support `CORE_PHP_CLI` as an explicit environment override.
- If no CLI binary is available, fail with one actionable diagnostic. Do not turn executable-discovery failures into misleading per-source-file syntax errors.


## Material Categories
- Material Categories are independent of Item Categories. Item Category describes the broad functional class (Resource, Material, Component, Tool); Material Category groups items by shared material identity (for example Stone).
- Recipes may request a specific item or a quantity from a Material Category. Item definitions may belong to one Material Category through `material_category_id`.
- Required Tools must reference enabled items whose Item Category is `tool`; the editor filters them and the server validates them.
- Material Categories must not silently replace or overload Item Categories.

## Mutable catalog update safety
- Administrator-managed JSON catalogs are live user data. Release archives must not wholesale-replace them from a development snapshot.
- Content additions/changes must use revision-checked application services or additive migrations. Migrations must preserve unknown and administrator-edited entries, acquire the catalog editor lock, create and verify a pre-change backup, validate the merged document, and write atomically.
- Existing IDs are not overwritten by additive migrations. If an ID collision occurs, preserve the live definition and report it for administrator review.
- Automated tests must prove that unrelated custom entries and colliding definitions survive, the backup is byte-identical to the pre-change catalog, and repeated migration runs are idempotent.

## Item catalog metadata completeness
- Every item definition must include universal metadata fields: TL, QL, Cost, Weight, Durability, Creator, Owner, and Creation Date. Unknown Weight and Durability may be `null`; other numeric fields must be non-negative.
- Release packages must never replace administrator-managed catalogs with a stale development snapshot unless the user explicitly requests a populated catalog restoration and the source boundary is clearly stated.

## Crafting transaction and output lifecycle
- Crafting uses the active Universe's recipe definitions and the character's authoritative saved skills, inventory and reusable tool instances.
- Ingredient consumption is one revision-checked character transaction at job start. A client-side drag/drop selection is only a proposal; the server validates the exact source stack, item/category, quantity, skill and required tool before committing.
- A crafting job is persistent character state. Closing a UI window or leaving the page must not cancel a job or release its committed ingredients.
- Crafted output remains attached to the job until the player explicitly collects it. Collection is revision-checked and idempotent; a second request must never duplicate output.
- Pending outputs are dependencies on their item definitions. Normal item deletion must not orphan an uncollected job. Integrity repair must preserve an auditable failed-job record rather than leave a dangling output reference.


## Procedural World Regeneration and Persistent State

Procedural generation is a replaceable baseline; player-created and other persistent world state is authoritative. World repair/regeneration must never delete character identities, inventories, skills, experience, ownership, player progression, or historical records. Regeneration is world-revisioned and records the stable seed, generator versions, parameters, timestamp, actor, and snapshot reference. It creates an immutable snapshot before changing generated assets. Repair Missing Generation fills missing/invalid generated assets while retaining valid assets. Regenerate World creates a new procedural baseline while preserving authored modifications. Persistent placed objects must eventually be reconciled against the new terrain; conflicts are retained in explicit conflict/suspended states rather than deleted. Administrators must inspect and confirm operations. Initial implementation scope is world-level; system/constellation regeneration is deferred.
