# CORE 0.1.226 — Mining Heat, Window Management & Inventory Details

## Installation

This is an updated-files-only patch. Extract the archive directly into the existing `core-game` project directory and allow overwrites. The archive preserves CORE-relative paths and has no wrapper directory.

## Mining extraction follows survey concentration

The heat-map squares are selectable. Choose a square, open **Prototype extraction actions**, and select **Extract 10**. The selected row and column are sent to CORE; the server looks up the concentration from the character's latest saved survey map.

The base yield is `round(requested quantity × heat percentage / 100)`. Mining skill adds a proportional bonus to a non-zero heat-adjusted base yield. A 0% square returns zero resources and does not deplete the vein, add inventory/ledger entries, award Mining XP, or advance the character revision.

The server does not trust a concentration percentage supplied by the browser. It uses the saved heat-map cell. Older clients that omit a cell selection use the player-position cell from the latest saved map.

The **Prototype extraction actions** disclosure now remembers its current open/closed state when the panel refreshes after extraction. Close it explicitly to collapse it.

## Gameplay window management

The Skills, Mining and Inventory panels support title-bar dragging and bottom-right resizing. Each panel's position and dimensions are stored in browser local storage under the current character's layout key. Layout is restored when that panel is reopened. The default placement remains on the right side of the world view.

## Inventory item details

The 60-cell inventory remains a presentation grid. Occupied cells now show a larger, readable item name. Single-click selects an item; double-click opens its details. The **Details** button provides the same action without double-clicking. The details view reads the existing item JSON catalogue and displays category, item ID, quantity, description, characteristics, latest available acquisition source, and a not-yet-defined value field.

## Water effects

The broken avatar-generated swimming rings and avatar-centred shader ripple disturbances have been removed. Normal ocean waves, shore surf, foam, and environmental reflections are preserved.

## Automated verification

- `php tests/run.php`: **201 PASS, 0 FAIL**.
- JavaScript syntax checks: PASS.
- PHP syntax checks: PASS (118 project PHP files).
- Project JSON parsing: PASS (66 project JSON files).
- Browser rendering, window dragging/resizing, inventory detail interaction, and end-to-end API behavior have not been verified in the user's browser.

## Deferred

First-person horizontal mouse panning remains unresolved. Physical resource nodes, proximity mining, tools/equipment, shared depletion, resource values, containers, refining and crafting integration remain future work.
