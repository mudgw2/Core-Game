# Patch manifest — CORE 0.1.332

This is an updated-files patch. Preserve the directory structure when applying.

- `config/version.php` — release version 0.1.332.
- `player/core-scene.js` — centralized Babylon engine/scene lifecycle and resize/context handling.
- `player/planetary-environment.js` — bounded mountain relief curve and terrain-patch comments.
- `player/world.php` — pinned Babylon 9.40.0 runtime and expected-version marker.
- `player/character-create.php` — pinned Babylon 9.40.0 runtime.
- `player/game.php` — pinned Babylon 9.40.0 runtime.
- `player/universe-create.php` — pinned Babylon 9.40.0 runtime.
- `tests/run.php` — update renderer assertions to match the current implementation and new elevation curve.
- `docs/CORE-0.1.332-RENDERER-PATCH.md` — change summary and validation.
