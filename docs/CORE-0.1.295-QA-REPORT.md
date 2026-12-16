# CORE 0.1.295 QA report

## Passed

- `node --check player/world.js` — PASS
- `node --check player/planetary-environment.js` — PASS
- `php -l config/version.php` — PASS
- `php -l tests/run.php` — PASS
- `php tests/run.php` — 282 PASS, 3 FAIL
- `npm run typecheck` in `multiplayer/` — PASS
- `npm test` in `multiplayer/` — 22 PASS, 0 FAIL
- New CORE regression assertions for kilometre/metre conversion, local/remote avatar scale, grass transforms, multiplayer surface projection, near-field terrain support, and World 01-5 persistent records — PASS

## Three remaining CORE test failures

These failures are outside the files and behaviors changed by 0.1.295 and are present in the supplied source baseline:

1. Item catalog assertion expects 17 definitions, while the supplied catalog contains 18 including `raw_wood`.
2. Inventory stack transaction API is not exposed through the player API in the supplied source baseline.
3. Inventory stack API route/ownership assertion is not satisfied by the supplied source baseline.

They are reported rather than hidden or represented as terrain failures.

## Not performed

No live browser session was available in this run. Visual terrain/vegetation appearance, real avatar foot contact, camera feel, and live multiplayer behavior still require browser QA on World 01-5 after installation.

## Persistent-state verification

The following World 01-5 files were not modified and their hashes matched the uploaded source archive after QA:

- `storage/data/world_geography/wld_ba73d5460bd35b120ff7.json`
- `storage/data/world_terrain/wld_ba73d5460bd35b120ff7.json`
- `storage/data/world_generation_state/wld_ba73d5460bd35b120ff7.json`
