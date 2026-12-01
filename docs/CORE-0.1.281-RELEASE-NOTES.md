# CORE 0.1.281 — Skill Hotbar Drag-and-Drop Repair

## Changes
- Restores robust drag payload handling for skill action buttons in the Skills window.
- Publishes a dedicated `application/x-core-skill-action` payload and a `text/plain` compatibility fallback.
- Hotbar slots now accept the dedicated payload first and fall back to plain text, while retaining existing slot-to-slot rearrangement.
- Dragging is restricted to registered skill actions; passive skills without an executable action are not given fake Hotbar behavior.
- Adds a regression test for draggable skill markup and both sides of the cross-browser payload contract.
- Carries forward the supplied 0.1.280 source files unchanged except for the targeted gameplay script, test suite, and release version.

## Validation
- PHP syntax: PASS.
- JavaScript syntax: PASS (`node --check player/world.js`).
- Automated suite against the supplied source archive: 272 PASS, 1 FAIL.
- Remaining failure: the supplied source archive does not contain `Core\\Modules\\Skills\\SkillCatalogManagementService`, required by the pre-existing 0.1.276 Skills management test. This is unrelated to the Hotbar change and was not modified in this patch.
- Live browser drag-and-drop verification: pending.

## Installation
Extract the ZIP into the CORE project root, preserving the included relative paths. No JSON catalogs, character records, inventory records, or Hotbar storage are replaced.
