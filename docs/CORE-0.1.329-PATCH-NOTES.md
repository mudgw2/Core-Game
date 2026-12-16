# CORE 0.1.329 — Consolidated Audit Corrections

## Corrections

- Fixed `/api/navigation/route` malformed-request handling. Missing `universe_id`, `from_system_id`, or `to_system_id` now returns HTTP 400 with `invalid_route_request` and a deterministic explanation instead of referencing an undefined exception variable.
- Moved the valid atmospheric attenuation regression test into the active QA sequence.
- Removed an unreachable historical camera-mode test whose assertions no longer matched current camera behavior and which failed when executed.
- Added an active regression test for route-planning validation.
- Added the codebase audit report under `/docs/`.

## Verification

- CORE: 296 passed, 0 failed.
- Multiplayer: build passed; 22 passed, 0 failed.
- PHP syntax: 199 files passed.
- JavaScript syntax: 26 files passed.

## Scope

Updated files only. No persistent game data or mutable content catalogs are included. Planetary ground visibility remains an explicitly unresolved browser/WebGL issue; this patch does not claim to fix it.
