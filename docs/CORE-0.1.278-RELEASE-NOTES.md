# CORE 0.1.278 — Survey and Extraction UI corrections

## Changes

- Renamed the Planetary Survey gameplay window to **Survey**.
- Renamed the Game Menu entry to **Survey**.
- Removed the **Extract Here** button from the bottom of the Survey window. Surveying and extraction remain separate activities.
- Updated the Mining skill action to open the dedicated **Extraction** window instead of opening Survey.
- Extraction now loads the current mining/deposit status when opened directly from the Skills window, so it can explain that a survey is needed without requiring the Survey window to be opened first.
- Kept the Surveying skill action connected to the Survey window.
- Preserved the Smithing hammer-and-anvil icon from 0.1.277.

## Files

- `player/world.js`
- `config/version.php`
- `tests/run.php`

## QA

- JavaScript syntax: PASS (`node --check`).
- PHP syntax: PASS (`php -l` on changed PHP files).
- Automated suite: 268 PASS, 2 FAIL in the supplied source tree.
- The remaining failures are pre-existing: Material Categories revision mismatch (expected 2, got 6), and the 0.1.275 inventory-stack test references `CharacterInventoryService.php`, which is absent from the supplied source tree. No inventory-stack implementation was changed in this release.
- Live browser QA has not been performed.
