# CORE 0.1.275 QA report

- PHP syntax: PASS — `Application.php`, `CharacterInventoryService.php`, `character-inventory-stack.php`, and `tests/run.php`.
- JavaScript syntax: PASS — `player/world.js` (`node --check`).
- Automated suite: **266 PASS, 1 FAIL**.
- The sole failure is the existing material-category revision test: expected revision `2`, got `6`. It is unrelated to the 0.1.275 inventory files and was already present in the supplied source baseline (the previous 0.1.274 run also reported this failure).
- New static regression test: PASS — verifies universal context-menu Item Info, inventory controls, tool-to-Crafting interaction, revision/lifecycle guards, and API route.
- Live-browser testing: NOT PERFORMED. Install and test in the user's Apache/browser environment.

## Scope note
The persistent Stack Items transaction merges compatible, non-instance records in `inventory.items` when item ID and all remaining metadata match, respecting each row's `max_stack` (default 99). It intentionally leaves resource lots, tools, and resource counters unchanged. Harvested resource lots retain separate spawn/quality provenance; merging those safely requires a compatible lot-segment representation across crafting consumption, analysis, and ledger references, which is not introduced in this patch.
