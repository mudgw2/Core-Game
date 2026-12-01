# CORE 0.1.238 — Characters Workbench refresh fix

## User-visible correction
After selecting a universe with **Manage** in Universe Management, the Characters tab now refreshes its list from that managed universe. The managed-universe heading is updated as part of the same selection flow.

## What changed
- Removed a duplicate JavaScript function declaration that caused the old global character-registry loader to override the new managed-universe loader.
- Removed the old global-registry listener from the visible Characters Refresh button.
- Preserved the explicit selection guard: without Manage selection, the Characters tab remains unavailable and no global fallback is used.
- Added a regression test for the duplicate declaration, API scope, button binding, and selection ordering.

## Data safety
This is a client-side Workbench wiring correction plus a release/test update. It does not migrate or modify saved universe or character data. It does not change character lifecycle, module configuration, or player access.

## Verification
- `php tests/run.php`: **225 PASS, 0 FAIL**
- PHP lint: **135 files PASS**
- `node --check assets/admin.js`: **PASS**
- Project JSON validation: **67 files PASS**
- Live Apache/browser verification: pending user QA.
