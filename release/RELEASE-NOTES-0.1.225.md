# CORE 0.1.225 — Surveying & Inventory Presentation

## Installation

This is an updated-files-only patch. Extract the ZIP into the existing CORE installation root (the folder containing `app/`, `config/`, `player/`, and `tests/`) and allow the listed files to overwrite. The archive preserves each file's CORE-relative directory path and does not add a wrapper directory.

After extraction, force-refresh the browser with Ctrl+F5.

## What changed

### Compact gameplay panels

Skills, Planetary Survey/Mining and Inventory now use a narrow right-side dock. The dock does not put a dimming backdrop over the planetary scene, and character movement remains enabled while one of these panels is open. The avatar and world should remain visible to the left of the panel.

### 60-cell inventory view

Inventory is presented as a 60-cell grid (6 columns by 10 rows). Existing resource totals and supported legacy item entries populate the cells. The 60 cells establish the initial presentation target; they do not yet define container items, slot-expansion rules, authoritative capacity enforcement or final stack-merging behaviour.

### Spherical resource survey field

Surveying samples a deterministic resource-concentration field derived from the selected world's seed and stable world ID. The field is evaluated on a sphere, so it is defined around the entire world, including across the poles and longitude seam. Each survey returns a 9x9 local heat map centered on the avatar's current latitude and longitude.

The heat map shows cold, moderate and hot concentration zones and marks the player's scan center. Configured scan range increases with Surveying level: 180 m at level 0, 260 m at level 1, 370 m at level 2, 510 m at level 3, 690 m at level 4 and 920 m at level 5.

Newly surveyed regions and the latest heat map are persisted on the character record. Repeating a scan in the same quantized region is read-only and does not award duplicate XP. A newly recorded region awards the existing configured Surveying and Geology XP.

### Avatar actions

Surveying uses the bundled humanoid `Interact` animation (with `Idle_Listening` fallback). The retained prototype extraction action uses `Chop_Tree`, with `Farm_Harvest`, `PickUp_Table` and `Interact` fallbacks. These are body animations only; no surveying scanner or mining tool prop is attached yet.

## Deliberately deferred

- No physical ore deposits or visible deposit meshes are placed in the world by this release; the heat map is a deterministic concentration signal.
- Existing prototype extraction remains available only in a collapsed compatibility section. Its deposit/economy design is not finalized.
- No mining or surveying tools, tool stats, equipment requirements or tool attachment are implemented.
- No final resource catalogue, extraction-yield model, refining/crafting progression, container system, multiplayer sharing or globally shared resource depletion is implemented.
- The heat map shows the last scanned local region. A new scan is required after moving to another area; it is not a continuously moving minimap.
- First-person horizontal mouse panning remains a previously deferred issue and is not addressed here.

## Verification

- CORE CLI regression suite: 198 passed, 0 failed.
- PHP syntax: 118 PHP files passed `php -l`.
- JavaScript syntax: `node --check player/world.js` passed.
- Project JSON: 66 JSON files validated, excluding third-party `multiplayer/node_modules` TypeScript configuration files that use JSON-with-comments/trailing-comma syntax.
- Survey generation smoke benchmark: 81 cells generated in approximately 2.34 ms in the local PHP CLI environment.
- Babylon.js shader rendering, browser input, avatar animation playback and actual visual layout have not been browser-tested. Browser QA remains required.
