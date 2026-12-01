# CORE 0.1.283 — Configurable Skill Click Behavior

## Changes
- Skill definitions now include a configurable click behavior in Content Management → Skills.
- Supported behaviors: Open a UI Window, Open Skill Details, Execute a Registered Gameplay Action, and No Action.
- Window targets are selected from registered CORE windows: Survey, Extraction, Crafting, Inventory, Skills, and Character.
- Gameplay actions are selected from the registered action list; arbitrary JavaScript or unregistered actions cannot be entered.
- Character Skills icon clicks dispatch through the skill definition rather than relying on skill IDs being hardcoded in the UI.
- Smithing defaults to opening Crafting. Surveying defaults to Survey. Mining defaults to Extraction. Geology retains its existing registered resource-analysis action.
- Existing skill IDs, levels, XP, enabled/disabled state, recipes, and Hotbar drag behavior are preserved.
- The additive startup migration backs up the skill catalog before adding missing click settings. Existing administrator-configured click settings are preserved.

## Validation
- Automated suite: 273 PASS, 0 FAIL.
- JavaScript syntax: PASS (`assets/admin.js`, `player/world.js`).
- PHP syntax: PASS (application PHP syntax scan and targeted changed files).
- Live-browser verification: pending.

## Installation
Extract the updated-files archive over the CORE project root. The archive contains only changed files and this release note. No character records, recipe catalogs, skill catalog, inventory records, or Hotbar storage are replaced by the patch. On application startup, missing baseline click settings are added through a backed-up, additive migration.
