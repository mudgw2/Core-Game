# CORE 0.1.232 — Resource Icon Viewer & Floating Character Information

This updated-files-only patch builds on CORE 0.1.231.

## Resource SVG viewer
- Double-click a resource icon inside an Inventory item cell to open a dedicated Resource Icon window.
- The window contains only the SVG artwork in its viewing area; it does not replace or expand Inventory and does not show item statistics.
- The viewer is independently movable and resizable. The SVG uses proportional containment, so it grows and shrinks with the window without distortion.
- The window remembers its position and size using the existing per-character window-layout storage.
- Double-clicking the non-icon area of an item cell still opens Item Details; the Details button remains available.

## Character Information and window shortcuts
- Character Information (`C`) is an independent movable/resizable gameplay window with an explicit close control and saved layout.
- World Environment (`V`) now uses the same floating-window system.
- `C`, `I`, `K`, and `V` toggle their respective windows. Pressing the assigned key again closes only that window; other gameplay windows remain open.
- `M` continues to toggle the planetary map.
- Shortcuts remain ignored while an editable text field has focus, and modified browser/OS shortcuts are not intercepted.

## ESC behavior
ESC remains the sole global shortcut that clears gameplay UI. It hides gameplay windows, Item Details, Resource Icon Viewer, the map and Hotbar, then raises the Game Menu above all other interface elements. Resume restores the previous open-window state.

## Preserved
The six approved resource SVG assets, their catalogue references, white monochrome skill/Hotbar icons, mining and resource rules, character data, and planetary environment are unchanged.

## QA
`php tests/run.php`: 211 PASS, 0 FAIL. PHP syntax: 119 files PASS; JavaScript syntax: 22 files PASS; JSON validation: 67 files PASS. Browser rendering, image scaling, drag/resize interactions and keyboard toggling still require in-browser QA.
