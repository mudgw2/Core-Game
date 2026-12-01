# CORE 0.1.280 — Skills UI and QA Corrections

## Smithing icon
- Detects Smithing using normalized skill ID, display label, or name, including `smithing` and `smithing_skill` identifiers.
- Renders an accessible hammer-and-anvil SVG in the Smithing skill card even though Smithing has no direct gameplay action button.
- Ships the gameplay stylesheet with explicit visible sizing, contrast, outline, warm Smithing accent, and SVG rendering rules. This makes the UI correction self-contained rather than relying on a previously installed stylesheet patch.
- Existing Surveying, Geology, and Mining actions remain mapped to their existing windows and Hotbar actions.

## QA corrections
- Removes the brittle exact skill-count assertion. The catalogue is intentionally extensible; tests now require the three baseline skills without rejecting additive skills such as Smithing.
- Material Categories revision test now checks that the saved revision increments exactly once from the actual starting revision instead of assuming the starter file is revision 1.
- No content catalog, player character, inventory, or progression data is replaced.

## Files
- `player/world.js`
- `player/world.css`
- `tests/run.php`
- `config/version.php`
- `CORE-0.1.280-RELEASE-NOTES.md`
