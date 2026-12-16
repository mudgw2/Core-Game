# CORE Codebase Re-evaluation — 0.1.327 Source Baseline

**Audit date:** 2026-12-07  
**Source:** `admin(20261207-190507).zip`, extracted and inspected locally.  
**Resulting corrective release:** 0.1.328.

## Executive summary

The source archive is structurally intact and the core automated suites pass. This audit did find one concrete player-account authorization defect: surface harvesting was not covered by the central character ownership/CSRF policy. That defect is corrected in 0.1.328 and has a regression test.

The unresolved planetary ground/avatar presentation problem is **not** declared fixed. The 0.1.327 diagnostics and source review establish that terrain geometry can be generated and admitted to Babylon's active mesh list, but they do not establish that the ground is actually visible in the rendered pixels. No live browser/WebGL acceptance test was available during this audit. Changing camera, depth, or terrain code without that evidence would repeat the speculative patch cycle this audit was intended to stop.

The codebase does not need a wholesale rewrite. The best reset is to close the confirmed authorization gap, improve route-level regression coverage, and make the outstanding visual/operational verification gaps explicit before resuming feature work.

## Scope and method

Reviewed the uploaded source archive rather than GitHub or inferred project state. The archive contains approximately 4,668 entries and expands to approximately 155 MB. The review covered:

- PHP application, HTTP routing/security, storage, account, character, content, universe, mining, and maintenance services.
- Browser gameplay, planetary environment, astronomical environment, and player-facing pages.
- Multiplayer TypeScript source, runtime configuration, package manifest, and tests.
- Project state/design/roadmap documents, release notes, QA reports, and test harnesses.
- Storage/configuration layout and direct persistence write paths.

Bundled `multiplayer/node_modules`, compiled third-party code, and binary art/model assets were not treated as first-party source for static marker scanning. No live production data was changed.

## Verification results

| Check | Result | What it proves |
|---|---:|---|
| PHP syntax | 170 files, 0 failures | First-party PHP files parse successfully. |
| JavaScript syntax | 13 files, 0 failures | Scanned first-party JS/MJS files parse successfully. |
| PHP regression suite after correction | 294 PASS, 0 FAIL | Current PHP behavior and source-contract tests pass, including the new surface-harvest security case. |
| Multiplayer build and tests | 22 PASS, 0 FAIL | TypeScript build and the multiplayer unit tests pass. |
| ZIP integrity | PASS | Uploaded archive is readable and not corrupt. |
| Browser/WebGL visual acceptance | NOT RUN | No claim about actual rendered pixels or player-visible correctness. |

The PHP suite contains a mixture of behavioral service/storage tests and source-contract assertions. A passing source-contract assertion is not equivalent to a browser integration test.

## Findings

### F-01 — Surface harvesting lacked central character ownership enforcement

**Severity:** High  
**Status:** Fixed in 0.1.328.

`POST /api/mining/surface-extract` was registered in `Application.php` and accepted any signed-in account through `gameplayRequestAllowed()`, but the route was missing from `PlayerApiSecurity::policyFor()`'s character mutation list. `MiningService::worldContext()` validates that the character is in the supplied universe/system, but it does not validate `owner_account_id`. Consequently, a signed-in account that knew another character's identifiers could potentially invoke surface harvesting against that character. The service's revision check does not substitute for ownership authorization.

**Correction:** Added `/api/mining/surface-extract` to the central character policy. It now receives the same authentication, write-CSRF, and character-owner checks as the other mining mutation routes. Added a regression test for missing CSRF (403), cross-account character access (404), and owner access (allowed).

### F-02 — Planetary terrain rendering is still unresolved at the pixel/output stage

**Severity:** Critical gameplay blocker  
**Status:** Open; no speculative rendering change made.

Source review confirms that the local terrain path creates `core-local-terrain-relief`, uploads position/color/normal buffers, builds a full-range submesh, refreshes bounds, enables the mesh, and makes it pickable. The existing diagnostic report from the target run also showed finite terrain buffers, an enabled/visible mesh, active-mesh participation, and completed render frames without captured scene-render exceptions.

That narrows the failure beyond “the terrain generator returned no geometry,” but it does not distinguish among final GPU draw visibility, depth interactions, camera projection/frustum, visual contrast, or a scene-composition issue. The current diagnostic export is primarily structural; it does not capture a screenshot or pixel-level visibility evidence. Therefore, no source-only adjustment to depth functions, camera offsets, mesh scale, or terrain material can currently be justified as the root-cause fix.

**Required acceptance target:** Universe seed `1337` / Constellation `01` / System `01` / World `01-5`. Preserve its existing world and player data. Do not regenerate it.

**Next engineering action:** Perform one controlled browser capture in that exact world that records the canvas screenshot together with camera projection/frustum, local and global terrain depth/material state, render-group state, and a small set of known world-space probe points. The capture must let us compare the visible pixel region against the expected projected terrain. This is a targeted acceptance step, not another general diagnostic-only patch.

### F-03 — Automated route security coverage allowed a policy omission to escape

**Severity:** High process risk  
**Status:** Partially corrected in 0.1.328.

The route guard policy is maintained as a manually curated path list, separate from route registration in `Application.php`. The surface-harvest endpoint existed and had a test asserting that the endpoint was registered, but no test asserted that its mutation path was included in the central character ownership policy. This allowed F-01 to pass the existing suite.

**Correction:** Added the missing route to the policy and an explicit regression case exercising the actual guard.  
**Further improvement:** Add a route inventory test that compares every player-facing mutation route against an explicit security classification (character-owned, universe-owned/access, private Workbench-only, or intentionally public). This is a broader test-harness improvement and should be done before adding more player mutation endpoints.

### F-04 — Documentation and QA instructions were stale

**Severity:** Medium  
**Status:** Partially corrected in 0.1.328.

`tests/README.md` still identified the QA system as version 0.1.9 and did not describe the current separate multiplayer test suite or the distinction between automated tests and browser/WebGL acceptance.

**Correction:** Updated the test README and project state to the 0.1.328 baseline and recorded the rendering limitation.  
**Remaining:** `CORE-ROADMAP.md` and portions of `CORE-DESIGN-PRINCIPLES.md` still contain long historical progress logs and older baseline language. They should be reconciled into a concise current-state roadmap, preserving durable design decisions and historical QA evidence rather than deleting it.

### F-05 — Persistence code has multiple atomic-write implementations

**Severity:** Medium data-integrity/maintenance risk  
**Status:** Review recommended; no broad refactor made.

`JsonStorage` provides locking, atomic replacement, revision-aware transactions, and guarded deletion. Several other services also implement their own file locking, backup, temporary-file, and rename sequences (including content catalog/schema management, integrity repair, material categories, recipe management, maintenance reports, and simulation clock persistence). These implementations are not necessarily defective, but they create multiple subtly different durability and rollback contracts.

**Recommended fix:** Inventory each direct persistence writer and classify it as immutable/generated data, administrator-managed content, or player-persistent state. Consolidate only where semantics match. Preserve per-catalog revision checks and backup verification; do not replace mutable JSON snapshots wholesale. Add failure-injection tests for write, rename, lock, and rollback boundaries before refactoring.

### F-06 — Deployment logging still depends on filesystem ownership

**Severity:** Medium operational risk  
**Status:** Deployment-dependent; not safely solvable by a generic source patch alone.

`Logger` attempts to create directories and normalize permissions with `chmod`, and falls back to PHP's configured `error_log` when the primary log cannot be written. `chmod` cannot change ownership of a file created by a different OS user. If a CLI/root operation creates a root-owned log and Apache runs as another user, the web process may still be unable to append to the primary or categorized logs. The fallback preserves some error visibility but does not restore the expected CORE log files.

**Recommended fix:** Standardize the Apache/CLI group and setgid permissions for `storage/logs`, or run maintenance under the same service account. Validate the actual mod_php identity and log-directory owner/group on the deployed host. This cannot be reliably inferred from the source archive.

### F-07 — Development-mode configuration requires explicit deployment hardening

**Severity:** Medium deployment risk  
**Status:** Configuration review required.

The checked-in `config/app.php` currently sets `environment` to `development` and enables the development QA option. The application additionally restricts Workbench/admin behavior to requests whose server-side remote address is loopback/private, and player APIs require account sessions and CSRF. This is intentional for the trusted-LAN Workbench, but it should not be mistaken for a production deployment profile.

**Recommended fix:** Before treating the public hostname as a production deployment, verify that the deployed config uses `environment=production` and disables development QA. Keep the private Workbench workflow on the LAN only if that is an explicit operational choice.

### F-08 — Full-project backup is not the same as the existing universe backup

**Severity:** Medium operational gap  
**Status:** Open.

The codebase includes universe-level backup/restore services. Those do not constitute a complete timestamped project backup containing code, configuration, content definitions, player/universe persistence, and required assets. No verified automatic full-project backup/retention workflow is established by this source archive.

**Recommended fix:** Treat project backup as a separate deployment/patch-delivery operation. It must exclude its own prior archives and transient caches, preserve the persistent data/config directories, verify archive integrity, and retain the latest five. Do not imply that universe backup satisfies this requirement.

### F-09 — Large browser files increase regression and diagnosis cost

**Severity:** Medium maintainability risk  
**Status:** Improvement opportunity, not a release blocker.

The primary world, planetary environment, and astronomical environment logic are concentrated in large browser-side files. This increases the cost of isolating rendering, input, UI, and simulation regressions. A future refactor should split by responsibility behind existing public contracts and preserve load order; it should not be mixed into a visual bug fix.

## Recommended repair order

1. **Already in 0.1.328:** Close F-01 and lock it with a behavioral regression test.
2. **Next blocker:** Resolve F-02 with a single controlled browser/WebGL acceptance capture in World 01-5, then make one root-cause correction and test it in that same world.
3. **Before new player mutations:** Complete the route inventory/security classification test from F-03.
4. **Operational reset:** Confirm deployed production/development configuration and Apache/CLI log ownership (F-06/F-07).
5. **Data safety:** Design a full-project backup workflow (F-08) and persistence-writer inventory (F-05) without changing live mutable JSON.
6. **After stability:** Reconcile roadmap/design docs and modularize browser files incrementally (F-04/F-09).

## Release boundary

0.1.328 intentionally changes no world, character, inventory, universe, account, item-catalog, recipe, terrain, climate, or multiplayer persistent data. It corrects the confirmed surface-harvest authorization gap and adds regression coverage. It does **not** claim to fix the missing-ground/avatar rendering problem.
