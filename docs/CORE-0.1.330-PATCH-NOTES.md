# CORE 0.1.330 — Babylon.js scene lifecycle extraction

## Included
- Adds `player/core-scene.js`, a dedicated owner for the primary gameplay Babylon engine/scene lifecycle.
- Moves primary gameplay engine/scene construction, viewport resize ownership, WebGL context event ownership, and disposal into the lifecycle module.
- Integrates the module into `player/world.php` and `player/world.js`.
- Retains a compatibility fallback in `world.js` if the lifecycle module is unavailable.
- Adds a regression test for module loading, lifecycle use, listener ownership, and disposal.

## Scope and limitations
This is a focused architectural foundation patch, **not** the complete planetary renderer rebuild previously requested. It does not replace the existing terrain generation, atmosphere/water, surface population, avatar movement/collision, camera behavior, or astronomical rendering. No obsolete renderer modules are removed. Those systems still require a source-level audit and a separately completed implementation before a comprehensive rebuild can honestly be claimed.

## Data safety
This patch changes renderer source, the world view script list, version metadata, tests, and documentation only. It does not modify persistent JSON data, generated worlds, character records, inventory, or account data.

## Verification
Run `php tests/run.php` in the target CORE installation. Browser/WebGL visual verification has not been performed as part of this patch. The patch does not claim that terrain visibility, avatar grounding, or movement jitter are fixed.
