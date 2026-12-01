# CORE 0.1.279 — Inventory Stack Operation Fix

## Fixed
- Implemented the missing `CharacterInventoryService::stack()` backend operation.
- Added the `api/character-inventory-stack.php` player API wrapper and included the endpoint in authenticated character-ownership routing.
- Stack Items now performs a revision-checked `JsonStorage::transact()` operation and returns the updated character record.
- Consolidates compatible stackable records in `inventory.items` and compatible harvested `inventory.resource_lots`.
- Respects catalog `max_stack_size`, `max_stack`, or `stack_limit` values; defaults to 99 when no explicit limit exists. Overflow remains in another stack; no units are discarded.
- Only combines lots with matching gameplay metadata, including item, QL, spawn/world origin, characteristics and discovery state. Original lot records and timestamps are retained in `source_lots` provenance.
- Crafting consumption updates retained lot provenance, and field-assay analysis propagates to the original source-lot records.
- Individual tools, equipped instances, resource totals, incompatible QL/origin lots, ownership and custom metadata are preserved.
- The inventory window now displays success, no-op and error feedback after Stack Items is used.
- A no-op does not increment character revision.

## QA
- PHP syntax checks: PASS.
- JavaScript syntax check: PASS.
- Automated suite: 271 PASS, 1 FAIL. The remaining failure is the pre-existing Material Categories revision expectation (`expected 2, got 6`); it is unrelated to this patch.
- Targeted inventory stacking tests cover item-stack consolidation, maximum stack overflow, QL separation, resource-lot provenance, crafting consumption, tools/resource-total preservation, no-op behavior and stale revision rejection.
- Live browser QA remains pending.

## Patch scope
Updated files only. No user content catalogs, character records or inventory files are included or replaced.
