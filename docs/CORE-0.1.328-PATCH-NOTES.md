# CORE 0.1.328 — Full-Codebase Audit Correction

## Baseline

Requires CORE 0.1.327. Built from the uploaded `admin(20261207-190507).zip` source archive.

## Confirmed correction

- Added `POST /api/mining/surface-extract` to the central player character-security policy.
- Surface harvesting now receives authentication, CSRF, and character-owner validation before the mutation handler executes.
- Added a regression test covering missing CSRF, cross-account denial, and owner access.
- Updated the QA README and project-state record.
- Added the full source-audit report at `docs/CORE-CODEBASE-AUDIT-0.1.327.md`.

## Data safety

No persistent world, universe, character, inventory, account, item catalog, recipe, terrain, climate, or multiplayer data is modified by this patch.

## Verification

- PHP regression suite: 294 PASS, 0 FAIL.
- PHP syntax: 170 files, 0 failures.
- First-party JavaScript syntax: 13 files, 0 failures.
- Multiplayer TypeScript build and Node tests: 22 PASS, 0 FAIL.
- No live browser/WebGL visual acceptance was performed.

## Explicit unresolved blocker

The missing-ground/avatar rendering problem remains open. The audit found no defensible source-only root-cause correction because the available evidence establishes geometry and active-mesh participation, not final pixel visibility. The exact regression target remains Universe 1337 / Constellation 01 / System 01 / World 01-5. Preserve it; do not regenerate it.

## Delivery

Updated files only. No installer route, CLI installer, or automatic installation behavior is included. Preserve all existing persistent data.
