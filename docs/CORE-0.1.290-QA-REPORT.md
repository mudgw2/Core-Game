# CORE 0.1.290 QA Report

## Automated checks
- PHP test suite: **284 PASS, 0 FAIL**.
- JavaScript syntax (`node --check player/world.js`): PASS.
- PHP syntax (`php -l tests/run.php`, `php -l config/version.php`): PASS.
- Release version centralized at `0.1.290`.
- ZIP integrity: verified after packaging.

## Regression target
- Universe 1337 / Constellation 01 / System 01 / World 01-5.
- World generator fixture asserts the exact display name, `exotic` classification, atmosphere 11, and hydrographics 9.
- Existing deterministic woodland-patch tests remain in the suite.
- Grass eligibility and renderer contracts are covered by focused tests.

## Implementation checks
- Grass is rendered with Babylon thin instances, one shared tuft mesh, matrix buffer, and per-instance color buffer.
- Candidate placement is world-seed deterministic and uses the planetary environment's surface projection and terrain sampling.
- Water and mountain samples are rejected.
- Sterile/non-solid world classes and worlds below atmosphere/hydrographics thresholds are excluded.
- The grass renderer contains no API calls or persistence writes; it does not affect harvesting or depletion.
- Existing tree/rock renderer and surface resource API are preserved.

## Scope limitations
- Automated tests and syntax checks do not execute a live Babylon WebGL scene.
- The supplied Babylon Playground is used as a reference for an instanced grass approach; the live CORE browser rendering, visual density, and frame-time impact still require browser QA on World 01-5.
- No live server test was performed in this environment.
