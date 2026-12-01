# CORE 0.1.228 — Mining catalog boot hotfix

This updated-files-only hotfix repairs the startup failure introduced by the 0.1.227 resource-specific mining catalogue.

## Root cause

MiningCatalog validates each configured resource's `item_id` against `ContentCatalog::entries('items')`. The six new 0.1.227 resource IDs were not present in `config/content/items.json`. Mining module boot therefore failed, causing API requests that initialize the application to return HTTP 500.

## Fix

The six planetary raw resources are now registered as valid, stackable entries in the existing `resource` category. MiningCatalog also reports a clearer validation error if a resource points to a missing item in the future. A regression test covers every configured resource-to-item relationship.

## Data safety

The patch changes content definitions and application/test documentation only. It does not rewrite existing character inventories, extracted resource lots, survey maps, world baselines, or universe records.

## Verification

- CLI regression tests: **206 PASS, 0 FAIL**
- PHP syntax: **118 files PASS**
- Project JSON parsing: **66 files PASS**
- Direct MiningCatalog document validation: **PASS**
- Existing application module composition and player workflow boot tests: **PASS**
- Live Apache/browser test-world initialization: **not yet verified**
