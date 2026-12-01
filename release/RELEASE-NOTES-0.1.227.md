# CORE 0.1.227 — Resource-Specific Surveying & Raw-Material Quality

## Installation

This is an updated-files-only patch. Extract the archive directly into the active `/var/www/html/core-game` project directory and allow overwrites. The archive preserves CORE-relative paths and contains no wrapper folder. Confirm `config/version.php` returns `0.1.227` after installation; the player's HTML uses that value for cache-busting.

## Resource selection and independent heat maps

Choose a specific resource before surveying. The initial planetary hand-sampling catalogue contains Iron Ore, Copper Ore, Aluminum Ore, Silicate Ore, Crystalline Gemstone, and Radioactive Mineral. Each resource has its own deterministic spherical concentration field. The field is keyed by the generated world's stable seed/identity, the selected resource ID, and the current spawn-cycle ID. It stays stable during the current cycle and changes after the cycle rotates.

The configured spawn cadence is currently 14 days. This is a provisional, editable prototype value in `config/content/mining.json`, not a final design/balance decision. The catalogue supports a 1–90 day setting.

## Concentration and hidden QL are different

Concentration/heat controls extraction quantity. The server reads the selected row and column from the character's latest saved survey map and scales the requested quantity by that cell's percentage. A 0% cell yields nothing and does not deplete a spawn, alter inventory/ledger, award Mining XP, or advance the character revision. A Mining-skill bonus is only applied after a positive heat-derived base quantity.

Each resource spawn also stores a hidden Quality Level (QL) and material characteristics. The initial characteristics are overall quality, conductivity, shock resistance, and unit toughness. These values are generated for the resource spawn, carried into separate extracted raw-resource lots, and withheld from the ordinary player-facing status, inventory and character API projections. QL is not used to increase or decrease extraction quantity. A future resource-analysis feature will reveal it.

The inventory preserves separate resource lots so their spawn provenance and eventual QL/stat differences are not lost. Low-QL material is intended to remain useful for future crafting practice/XP progression. High-QL material will be more desirable for higher-quality finished goods. Crafting XP rules, material-mixing rules, processing stages and product QL/durability formulas are not part of this release.

## Collection method and future manufacturing

The current acquisition method is planetary hand sampling/panning. This release does not introduce pickaxe tools, dedicated panning equipment, physical 3D veins, proximity requirements, or a purpose-built sampling animation. The current avatar action uses a generic hand-interaction fallback rather than a pickaxe/chopping clip.

Raw resources are intended to feed a multi-stage manufacturing chain: extraction, processing/refining, intermediate materials, components, then finished products. Later stages must preserve or explicitly transform raw material quality and provenance. Other acquisition methods—chemical/gas/water/energy harvesting, space asteroid mining, hunting, and flora gathering—remain separate future activities.

## Interface and camera

Double-clicking an inventory cell opens a dedicated movable/resizable Item Details window; it does not resize Inventory. The existing flexible gameplay window system and extraction disclosure behavior are preserved. The third-person camera now allows closer zoom before wheel-driven entry into first-person. First-person horizontal mouse panning remains deferred.

## Verification

- `php tests/run.php`: **205 PASS, 0 FAIL**.
- Browser/API QA (`api/qa.php`): **168 PASS, 0 FAIL**.
- PHP syntax: **118 files PASS**.
- JavaScript syntax: **13 files PASS**.
- Project JSON validation: **66 files PASS**.
- ZIP integrity: PASS.

The assistant has not run the user's Babylon.js browser session. Browser visual verification, camera behavior, item-details interaction, survey map progression, cycle rollover, and Apache/session/CSRF behavior still require user QA.
