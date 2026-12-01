# CORE 0.1.286 — Surface Resource Patches

## Added
- Deterministic, world-seed-bound surface resource patches, separate from cycle-based geological hand-sampling deposits.
- Woodland patches on suitable temperate, ocean, and large terrestrial worlds with sufficient atmosphere and hydrographics.
- Five concentrated stone outcrops on solid worlds, including barren and dry worlds.
- Visible low-poly woodland clusters and stone-outcrop clusters placed around the local surface anchor when the Survey window is opened.
- Surface patch listing in the Survey window, with remaining quantity, depletion progress, and Harvest controls.
- Additive `raw_wood` resource item migration. Existing item definitions are preserved.
- Revision-checked server-side harvesting, inventory resource totals, resource-lot provenance, and inventory ledger records.

## Gameplay rules
- Woodland patches contain 260–500 units and yield 5 units per harvest action.
- Stone outcrops contain 180–400 units and yield 4 units per harvest action.
- Patches are finite and become cleared at zero remaining quantity.
- Surface patch IDs and initial quantities are deterministic from world seed and world ID.
- Surface depletion is stored in character mining state independently of the geological spawn cycle. Survey-cycle rollover preserves surface depletion.
- Procedural world regeneration does not reset character-persisted surface harvesting state.
- Woodland generation is environmentally restricted; stone outcrops remain available on solid worlds.

## Updated files
- `app/Modules/Mining/SurfaceResourceCatalog.php`
- `app/Modules/Mining/MiningService.php`
- `app/Application.php`
- `api/mining-surface-extract.php`
- `config/content/migrations/0.1.286-items.json`
- `config/version.php`
- `player/world.js`
- `player/world.css`
- `tests/run.php`

## QA
- Automated QA: 277 passed, 0 failed.
- PHP syntax validation: passed through the complete application PHP syntax test suite; changed PHP files also linted individually.
- JavaScript syntax validation (`node --check player/world.js`): passed.
- Live-browser visual and harvesting QA: not yet performed.
