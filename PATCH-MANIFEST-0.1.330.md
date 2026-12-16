# CORE 0.1.330 updated-files patch

Replace/add these files at the CORE installation root:

- `config/version.php` — version metadata (`0.1.330`)
- `player/core-scene.js` — new primary Babylon scene lifecycle module
- `player/world.js` — uses and disposes the centralized scene lifecycle
- `player/world.php` — loads the new module before the renderer
- `tests/run.php` — lifecycle regression test
- `docs/CORE-0.1.330-PATCH-NOTES.md` — scope, safety, and verification notes

No persistent game data or content catalog files are included.
