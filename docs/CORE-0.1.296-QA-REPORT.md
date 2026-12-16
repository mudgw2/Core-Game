# CORE 0.1.296 QA report

## Checks performed

- `node --check player/world.js` — PASS
- `node --check player/planetary-environment.js` — PASS
- `php -l config/version.php` — PASS
- Multiplayer `npm test` — 22 PASS, 0 FAIL
- Multiplayer `npm run typecheck` — PASS
- CORE automated suite against the supplied baseline — 279 PASS, 3 FAIL

## Existing CORE test failures

The same three unrelated baseline failures remain:

1. Item catalog assertion expects 17 definitions while the supplied catalog contains 18 including `raw_wood`.
2. Inventory stack transaction API is not exposed through the player API in the supplied baseline.
3. Inventory stack API route/ownership assertion is not satisfied in the supplied baseline.

The test runner's centralized-release assertions were updated from `0.1.294` to `0.1.296` for this release, then the suite was run with the actual `0.1.296` configuration.

## Regression-specific source checks

- The separate near-field overlay and its update hook are absent — PASS.
- The fixed local terrain patch remains the sole detailed terrain surface — PASS.
- Ordinary movement no longer triggers terrain overlay rebuilds — PASS.
- The 0.1.295 metre-to-kilometre conversion block is absent from the restored player controller — PASS.
- Grass placement retains world-axis local offsets and surface-normal yaw — PASS.
- Client and multiplayer server movement speed constants are restored consistently — PASS.
- Patch contains no World 01-5 persistent data files — PASS.

## Persistent-state reference hashes

These source-snapshot files were inspected and are not included in the patch:

- `storage/data/world_geography/wld_ba73d5460bd35b120ff7.json` — `cdada043c61157906d81a92446f5b84b3a2282c078972f23523454b2bec58454`
- `storage/data/world_terrain/wld_ba73d5460bd35b120ff7.json` — `80a0f70c4b828f301c7806f0af3fc997733c6ca62a3c549bf6b1029ec422925d`
- `storage/data/world_generation_state/wld_ba73d5460bd35b120ff7.json` — `5b999921b4e407fa2a3590db161d69432e1bfbf3679967a45f42f47417ddce90`

## Not performed

No live browser session was available. Ground contact, avatar proportions, animation, grass placement, camera stability, and frame rate have not been visually verified in World 01-5.
