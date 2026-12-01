# CORE 0.1.230 — Gameplay Hotbar and ESC UI Refinement

## Gameplay Hotbar
- Added six bottom-centre action slots.
- Skill action buttons use simple white monochrome SVG line icons: radar/sweep for Surveying, pickaxe for Mining, and microscope for Geology.
- Drag an action from the Skills window onto a Hotbar slot. Clicking a populated slot opens its registered tool. Slots support reordering and removal.
- Assignments are saved per character in browser-local storage.

## Independent gameplay windows
- Skills, Planetary Survey/Mining, Inventory and Item Details use separate floating windows and can remain open together.
- Inventory is now an independent movable/resizable window. Item Details continues to open as its own sibling window.
- Position and size persistence uses the existing per-character window layout store.

## ESC Game Menu
- ESC temporarily hides open gameplay windows, Item Details, the map and Hotbar, then opens the Game Menu above all other interface elements.
- Resume restores the previous open gameplay windows, Item Details and map state.
- Game Menu subpages retain the Game Menu's high-priority layer.
- Diagnostics is hidden during ordinary gameplay and is mounted within the Game Menu's Diagnostics section.
- M toggles the planetary map without clearing other gameplay windows.

## Appearance
- New action icons are white only and contain no resource colours.
- New gameplay windows share CORE's translucent dark-glass presentation and 5px corners.
- The existing central borderless stylesheet continues to own border resets.

## Action routing
- `planetary.survey.open` opens Planetary Survey.
- `planetary.mining.open` opens the current hand-sampling/Mining panel.
- `resources.analysis.open` opens Inventory, the current entry point to raw-resource sample analysis.

## Verification
- CLI regression suite: 209 PASS, 0 FAIL.
- PHP syntax: 119 files PASS.
- Player JavaScript syntax: 13 files PASS.
- Project JSON: 67 files PASS (third-party node_modules TypeScript JSONC files excluded).
- Browser rendering, pointer drag/drop, layout persistence and ESC/resume interactions have not been browser-tested in the user's environment.

## Deferred
- Full UI Options controls for UI/text/icon scale and transparency.
- Additional action registrations, tool/equipment actions and keyboard Hotbar triggers.
- First-person horizontal mouse panning remains a separate deferred camera issue.
