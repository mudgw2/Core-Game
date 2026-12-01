# CORE 0.1.237 — Characters Workbench Management

## Overview

The Workbench's **Characters & Travel** area is now **Characters**. It manages the characters belonging to the universe currently selected through **Manage** in the Universe tab.

## What's included

- Characters is disabled until a universe has been explicitly selected through Universe → Manage.
- Creating/loading a universe by seed only creates or loads the record. It does not silently change the managed universe or unlock universe-dependent tabs.
- A server-side paginated listing shows up to 50 characters per page, with First / Previous / Next / Last controls, name/ID search and status filters.
- Each row shows the character name, Constellation, System, World and player status.
- Each row offers Edit, Enable/Disable and Delete actions. Delete is a reversible archive, not a permanent removal; Restore leaves the character disabled until the administrator enables it.
- The Add Character button opens a basic name/role form, creating the character in the managed universe.
- Edit currently changes only the character's Constellation, System and World. The server validates that the system belongs to the chosen constellation and the world belongs to the chosen system.
- Administrative enable/disable, relocation, creation and archive operations work independently of the managed universe's player enabled/locked state. Revision checks remain enforced.

## Data safety

The character Delete action sets a reversible administrative archive flag and disables player access. It does not remove the saved character record. Inventory, skills, resources, surveys, hidden QL, appearance and progression are retained. Restore clears the archive flag but keeps the character disabled until explicitly enabled.

Administrative location changes increment the character revision and cancel an active travel route with an administrative relocation reason. No player travel route or adjacency rule is used for administrator relocation.

## Installation

Extract the updated files into the active CORE installation root, preserving the directory structure:

`/var/www/html/core-game/`

Allow files to overwrite. Verify `config/version.php` returns `0.1.237`, then reload the Workbench with Ctrl+F5.

## Verification

- `php tests/run.php`: 224 PASS, 0 FAIL.
- PHP syntax: 135 files PASS.
- `node --check assets/admin.js`: PASS.
- Project JSON validation: 67 files PASS (excluding third-party `multiplayer/node_modules`).
- Duplicate HTML IDs in `index.php`: none detected.
- Local PHP built-in server smoke tests for all six administrative character API wrappers returned JSON validation responses (HTTP 400), confirming routing through the CORE front controller.
- Browser/Apache interaction QA remains outstanding.

## Suggested browser QA

1. Create or load a universe by seed. Confirm Characters remains disabled until its row's Manage button is clicked.
2. Manage a disabled or locked universe. Confirm Characters still becomes available without changing player access state.
3. Verify the listing, search/status filters and paging using a universe with more than 50 characters.
4. Add a character and confirm it appears in the managed universe.
5. Edit a character across Constellation → System → World and confirm invalid hierarchy combinations are rejected.
6. Disable and re-enable a character. Confirm inventory, skills and other saved data remain unchanged.
7. Delete/archive and restore a character. Confirm the record remains preserved and restored character stays disabled until explicitly enabled.
