# CORE Codebase Audit — 0.1.329

**Audit basis:** the uploaded `admin(20261207-190507).zip` archive, whose original `config/version.php` identifies it as CORE 0.1.327. The audit workspace also contained a prior 0.1.328 overlay; the original uploaded archive was used as the baseline when determining the starting version and comparing files.

**Purpose:** identify confirmed defects and engineering risks across the supplied source, correct defects that can be fixed safely from source, and separate those from issues requiring a live browser/server reproduction.

## Executive result

This review produced two concrete QA/application corrections:

1. Fixed a route-planning validation branch that referenced `$e->getMessage()` when no exception variable existed. A request missing one or more route identifiers could therefore trigger an undefined-variable error instead of returning the intended HTTP 400 validation response.
2. Repaired the QA runner's end-of-file test placement. Two test definitions were located after the unconditional `exit(0)`, so they were never executed. The still-valid atmospheric attenuation test is now executed. The other orphaned camera test encoded an obsolete expectation and failed when temporarily enabled; it was removed rather than preserving a known-failing historical assertion.

The resulting CORE suite reports **296 passed, 0 failed**. Multiplayer build and tests report **22 passed, 0 failed**. Syntax checks passed for **199 PHP files** and **26 JavaScript files** (excluding dependency directories).

This is a source audit and automated test pass, not a claim that every gameplay feature has been browser-tested. In particular, the planetary ground visibility issue remains unresolved pending an actual browser/WebGL reproduction.

## Confirmed findings and disposition

### F-01 — Route planning validation references an undefined exception variable

- **Location:** `app/Application.php`, `/api/navigation/route` handler.
- **Evidence:** the missing-identifier branch returned `$e->getMessage()` before entering the `try` block and without defining `$e`.
- **Impact:** malformed route requests could emit an undefined-variable warning and return an incorrect error response rather than a deterministic client validation response.
- **Disposition:** fixed in 0.1.329. The handler now returns code `invalid_route_request` and a stable message naming the three required identifiers.
- **Regression coverage:** active CORE test checks the branch's error code/message and ensures it does not reference `$e`.

### F-02 — Two QA test definitions were unreachable

- **Location:** `tests/run.php`, after the final `exit(0)`.
- **Evidence:** temporarily removing the exit allowed the two definitions to execute. The atmospheric attenuation test passed. The camera test failed because it asserted an old camera-mode contract no longer present in current source.
- **Impact:** the suite contained test code that could not contribute to reported pass/fail totals. This made the test file misleading and hid a stale assertion.
- **Disposition:** moved the valid atmospheric attenuation test into the active test sequence; removed the obsolete camera test. The suite now terminates only after all active tests have been registered and run.

## Areas reviewed and remaining risks

The following areas were inspected at source level. “No confirmed defect” means this pass did not establish a defect; it is not a certification that the subsystem is bug-free.

| Area | Audit result | Remaining work |
|---|---|---|
| Application routing and API handlers | Confirmed route validation defect fixed. | Exercise all routes with authenticated, unauthenticated, malformed, and cross-owner requests in a live HTTP harness. |
| Session, CSRF, and player ownership policy | Central guard and route policy inspected. | Build a route-to-policy coverage test that fails whenever a new player mutation route lacks an explicit policy or documented public/development exception. |
| JSON persistence and transactions | Storage and account persistence paths inspected; existing atomic-write, lock, revision, and rollback mechanisms are present. | Run fault-injection tests against a copy of real-shaped data for interrupted writes, lock contention, corrupt JSON, rollback failure, and concurrent updates. Do not run destructive tests against live storage. |
| Universe backup/restore | Existing service is universe-scoped. | It is not a full-project backup. A separate full-project backup workflow remains unimplemented and should be designed with exclusions, retention, integrity verification, and restore testing. |
| Content catalogs and migrations | Additive item migration and revision-aware content writes are present. | Exercise migration against representative older catalogs and conflicting administrator edits; confirm no mutable live catalog is overwritten. |
| Planet generation and UWP rules | Existing source tests cover UWP water/vegetation eligibility, resource patches, and the mandatory World 01-5 fixture. | These tests validate data/logic contracts, not rendered pixels or actual player movement. |
| Planetary browser rendering | Diagnostic code and terrain construction paths inspected. | **Unresolved.** Mesh existence, vertex buffers, active-mesh membership, and successful render frames do not prove visible pixels. Needs browser capture plus scene/camera/depth/material/frustum inspection while the target world is loaded. No rendering change was made without that proof. |
| Multiplayer | TypeScript build and Node test suite executed. | No live two-client session or reconnect/latency test was performed. |
| Logging and deployment permissions | Application logging paths inspected. | The known log write failures caused by filesystem ownership cannot be corrected reliably by application code alone. Verify Apache/service-user ownership and directory permissions on the deployed host. |
| Configuration and production hardening | Configuration and entry-point patterns inspected. | Requires deployment-specific verification of Apache rules, PHP limits, TLS/proxy headers, and production environment values. No server configuration was changed. |

## QA evidence

Commands executed in the extracted audit workspace:

- `php -l` across 199 PHP files — all passed.
- `node --check` across 26 JavaScript files outside dependency directories — all passed.
- `php tests/run.php` — **296 passed, 0 failed**.
- `cd multiplayer && npm test` — TypeScript build passed; **22 tests passed, 0 failed**.

The CORE suite includes source-contract tests and isolated service/storage tests. It is not a browser automation suite. The multiplayer suite is a unit/integration test suite and does not establish live network behavior.

## Patch contents

The 0.1.329 patch changes only:

- `app/Application.php`
- `tests/run.php`
- `config/version.php`
- `docs/CORE-CODEBASE-AUDIT-0.1.329.md`
- `docs/CORE-0.1.329-PATCH-NOTES.md`

No universe, character, account, inventory, item catalog, or other persistent game data is included or replaced by this patch.

## Honest completion boundary

This audit found and corrected real defects, but it does not prove that every issue in a 615-entry project archive has been discovered. A complete functional audit requires repeatable browser tests and safe test fixtures for live application flows. The planetary rendering failure is the most important outstanding blocker to returning confidently to feature work.
