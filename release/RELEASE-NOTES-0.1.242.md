# CORE 0.1.242 — Inventory Equipment, Scanner 3D Viewer & Extraction Window

## Inventory equipment
- Right-click the Mineral Scanner in Inventory to choose Equip or Unequip.
- Removed the separate Mineral Scanner Equip/Unequip control from Planetary Survey.
- Equipped inventory instances are highlighted with a yellow outline. The presentation is driven by the character's `inventory.equipped_tools` mapping so additional equipped items can use the same visual state.

## Mineral Scanner presentation
- Mineral Scanner Item Details now loads the actual shared `assets/models/tools/mineral_scanner_tool.glb` asset into an interactive Babylon.js preview.
- Click the preview to open a larger movable/resizable viewer. Drag to rotate and use the wheel to zoom.
- Equipment state remains attached to the inventory item instance. Surveying reads the server-side equipped state: hand survey when unequipped, scanner attributes when equipped.

## Extraction
- Replaced the Prototype extraction actions disclosure with an **Extract Here** button.
- Extract Here opens a separate movable/resizable Extraction window with the selected resource, survey square, concentration, remaining deposit, survey method, and Extract action.
- Existing server-side validation and extraction mechanics remain authoritative.

## Verification
- `php tests/run.php`: 228 PASS, 0 FAIL.
- `node --check player/world.js`: PASS.
- PHP syntax checks across project files: PASS.
- ZIP integrity: PASS.
- Browser/Apache visual and interaction QA: not performed in this environment; user verification is still required.
