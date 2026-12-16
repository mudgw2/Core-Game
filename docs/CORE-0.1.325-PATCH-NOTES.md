# CORE 0.1.325 — Planetary terrain render recovery

## Source baseline

- Required source version: `0.1.324`
- Target version: `0.1.325`
- Scope: local planetary terrain rendering and its regression test.

## Changes

1. Removed the 0.1.324 16-row terrain submesh partition and its submesh octree.
2. Replaced the segmented ranges with one explicit Babylon submesh covering the complete vertex and validated-index buffers.
3. Kept per-triangle outward-winding correction, degenerate-face rejection, recalculated normals, refreshed mesh bounds, and rendered-mesh ground sampling.
4. Made the local vertex-colour terrain material lighting-independent (`disableLighting`) with white diffuse/emissive multipliers, black specular, two-sided rendering, and depth writes retained.
5. Updated the release version and the regression assertion.

## Data safety

This patch changes source, tests, and documentation only. It contains no world, universe, character, inventory, account, catalogue, or other persistent game records. It does not regenerate World 01-5 or alter its identity.

## Verification performed against the supplied 0.1.324 archive

- `php tests/run.php`: **293 passed, 0 failed**.
- PHP syntax: **199/199 files passed**.
- JavaScript syntax: **26/26 project-owned files passed**.
- The test suite includes deterministic World 01-5 terrain/geology checks and the new full-range terrain/material regression assertion.

## Not verified

No live Apache/browser session or Babylon WebGL visual test was available in this build environment. These results do not prove that the terrain now looks correct in the browser. This patch does not change the humanoid GLB rig, animation clips, or avatar transforms; avatar distortion remains a separate unresolved fault domain.

## Updated files

- `config/version.php`
- `player/planetary-environment.js`
- `tests/run.php`
- `PROJECT_STATE.md`
- `docs/CORE-0.1.325-PATCH-NOTES.md`
