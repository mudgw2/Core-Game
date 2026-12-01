# CORE 0.1.229 — Raw-resource quality discovery

CORE 0.1.229 adds the first player-facing way to discover the hidden Quality Level (QL) of extracted raw materials.

## How to use it
1. Open Inventory and double-click a separately tracked raw-resource lot.
2. In its independent Item Details window, select **Analyze sample**.
3. The assay reveals the spawn's QL and its stored material characteristics.
4. Other lots from that same world/resource spawn/cycle are identified as well. Further extraction from that already analyzed spawn also produces identified lots.

## Rules
- Heat/concentration controls extraction quantity.
- QL is independent of heat and does not increase extraction yield.
- Before analysis, QL and material characteristics remain hidden from the character's normal inventory/API projection.
- After analysis, QL and characteristics become visible to that character.
- Separate raw-material lots remain separate; analysis reveals spawn-level properties rather than merging lots.
- Analyzing an already-known spawn is idempotent and does not create extra revision changes.

## Not yet implemented
The current field assay is a basic prototype: no analyzer item is required, and no XP is awarded. Tool requirements, analyzer tiers, Geology skill effects, crafting XP from low-QL materials, refining, manufacturing stages, and the propagation of material quality into finished-product durability/features remain future work.

## Installation
Extract the updated files into the active `/var/www/html/core-game/` directory, preserving the archive's relative paths and allowing overwrites. Confirm `config/version.php` returns `0.1.229`, then reload the game with Ctrl+F5.

## Verification
- 208 CLI regression tests passed, 0 failed.
- 170 API QA harness checks passed, 0 failed.
- PHP, JavaScript and JSON syntax/validation checks passed.
- Browser interaction and live Apache verification remain outstanding.
