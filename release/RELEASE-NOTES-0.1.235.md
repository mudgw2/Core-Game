# CORE 0.1.235 — Universe Workbench Selection Repair

## What changed

Each saved universe row now has an explicit **Manage** button in its own Workbench column. The far-right **Player controls** column retains the existing Enable/Disable and Lock/Unlock icons.

Manage performs administrative selection only. It does not enable a disabled universe, unlock a locked universe, or modify any saved records.

## How to test

1. Open Universe in the Workbench.
2. Find a universe that is disabled, locked, or both.
3. Click **Manage** in that row.
4. Confirm the row becomes selected and the selected-universe context updates.
5. Confirm Modules & Mechanics, Characters & Travel, and Scanning & Discoveries become available.
6. Confirm the player status still shows the original enabled/disabled and locked/unlocked values.
7. Navigate between tabs and confirm the selected universe remains the Workbench context.

## Important distinction

- **Manage** selects a universe for administrator tools.
- **Enable / Disable** controls whether players may enter the universe.
- **Lock / Unlock** controls gameplay mutations.

These controls are independent. Administrators can manage disabled and locked universes.

## Installation

Extract the updated-files-only ZIP into `/var/www/html/core-game/`, preserving the directory structure and allowing overwrites. Confirm `config/version.php` returns `0.1.235`, then use Ctrl+F5.

## Verification limitations

The new focused selection tests and HTTP integration check passed. The full legacy test suite still reports 14 source-string assertion failures that are also present on the 0.1.234 baseline; these are documented in `qa/QA-RESULTS-0.1.235.txt`. Browser testing has not been performed.
