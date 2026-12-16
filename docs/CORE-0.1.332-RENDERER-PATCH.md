# CORE 0.1.332 — Babylon.js 9.40.0 and planetary terrain correction

## Included changes

- Pin gameplay, character creation, game overview, and universe preview pages to the matching Babylon.js 9.40.0 UMD core and loader builds.
- Add a gameplay runtime version check so a mismatched Babylon core cannot silently run against the 9.40.0 renderer code.
- Upgrade `CoreScene` to own engine/scene creation, WebGL context events, viewport and element resize handling, and idempotent cleanup.
- Correct the generated mountain elevation curve. The previous combination of large authored elevation scale, relief exaggeration, and additive mountain peaks could saturate the 12 km clamp across an entire high-hydrographics starter island, producing the flat 12,000 m terrain reported in diagnostics. The revised curve preserves actual mountain relief while reserving the upper elevation range for ridge peaks.
- Keep the existing UWP runtime rule intact: atmosphere code 0 forces hydrographics to 0 and removes the starter-water mask; this patch does not add water or vegetation to airless worlds.
- Bump the application release to 0.1.332.

## Validation

- `node --check` passed for `player/core-scene.js`, `player/planetary-environment.js`, and `player/world.js`.
- PHP syntax checks passed for all four changed PHP views and `config/version.php`.
- `php tests/run.php`: 298 passed, 0 failed. The QA assertions that had drifted from the actual source paths and current scene lifecycle were updated to test the implementation now present.

## Important limitation

This patch corrects the confirmed flat-elevation failure and establishes a pinned Babylon runtime plus a stronger scene lifecycle. It is **not** a complete replacement of the legacy planetary rendering implementation, and it has not had browser/WebGL visual QA. A real visual pass still needs to be performed in the deployed browser; passing automated tests does not establish that the 3D world looks correct.
