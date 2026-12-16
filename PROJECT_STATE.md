# CORE Project State — 0.1.328

## Current baseline

The uploaded source archive was re-audited as a whole before this release. PHP syntax checks pass for 170 first-party PHP files; JavaScript syntax checks pass for the scanned first-party browser/server JavaScript files. The PHP regression suite now includes the surface-harvesting account-ownership regression, and the separate multiplayer test suite passes. See `docs/CORE-CODEBASE-AUDIT-0.1.327.md` for scope, findings, and remaining verification gaps.

## 0.1.328 correction

The `/api/mining/surface-extract` mutation was missing from the central `PlayerApiSecurity` character-route policy. Its route handler accepted any signed-in account, while the mining service validated character/universe context but did not independently validate account ownership. The route now receives the same session, CSRF, and character-owner checks as the other mining mutations. A regression test covers missing CSRF, cross-account denial, and owner access.

## Planetary rendering status — unresolved

Regression target: **Universe seed 1337 / Constellation 01 / System 01 / World 01-5**. Preserve the existing world and all player data; do not regenerate it for diagnosis.

The 0.1.327 diagnostics established that the local terrain mesh can be built with finite vertex/index buffers and can participate in the scene's active-mesh list. This does not establish that terrain pixels are visible or that the camera/avatar relationship is correct. No live browser/WebGL visual acceptance test has been performed. The missing-ground/avatar presentation issue is therefore still open and is not claimed fixed by 0.1.328.

## QA boundary

Automated syntax and service tests are not browser acceptance. Future visual fixes must be tied to a reproducible browser observation and verified in World 01-5 before being marked complete.
