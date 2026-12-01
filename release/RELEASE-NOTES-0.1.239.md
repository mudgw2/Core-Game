# CORE 0.1.239 — Crafting Workbench Foundation

- Renamed the universe-dependent `Scanning & Discoveries` Workbench tab to `Crafting`.
- Replaced the tab's scan, inventory, crafting-bench, and ship-fitting presentation with a dedicated per-universe recipe administration workspace.
- Added recipe listing, create, edit, enable/disable, and reversible delete/restore controls.
- Added revision-checked per-universe JSON recipe storage under `storage/data/universe-recipes/`; first access seeds that universe's catalogue from the existing global recipe definitions.
- Added verified-path API wrapper and development-only GET/POST endpoints.
- Existing global content catalog and player scan/fitting/crafting services remain intact; this release establishes universe-scoped administrative recipe records. Gameplay consumption of per-universe recipe settings is a subsequent integration step.

## Validation

- `php tests/run.php`: 226 PASS, 0 FAIL.
- `node --check assets/admin.js`: PASS.
- PHP syntax checks for changed PHP files: PASS.
- Browser QA remains pending user confirmation.
