# CORE 0.1.233 — Modules & Mechanics

## Installation

Extract the updated-files-only ZIP into the active CORE installation, preserving paths. The expected destination is `/var/www/html/core-game/`. Allow files to overwrite. Confirm `config/version.php` returns `0.1.233`, then reload the Universe Workbench.

## Where to find it

Open Universe Workbench and select **Modules & Mechanics**. Create or load a universe first; module activation is stored independently for each universe.

## First test sequence

1. Load a test universe and open Modules & Mechanics.
2. Confirm Skills and Planetary Surveying & Hand Mining are enabled by default for migrated universes.
3. Uncheck Mining, select Preview changes, inspect the impact and data-preservation text, then apply the reviewed change.
4. Confirm Mining endpoints/actions are blocked for that universe while the saved character and inventory records remain intact.
5. Re-enable Mining and confirm its prior records are still available.
6. Uncheck Skills while Mining is enabled. The preview should explain that Mining is also disabled because it depends on Skills.
7. Create/load a second universe and confirm its module activation is independent.
8. Re-enable Mining from the second universe if desired; the preview should enable Skills as its prerequisite.

## Required versus optional modules

Required infrastructure cannot be disabled: CORE Runtime, Universe Generation, Character Identity, Content Catalog and Saved Data Management. Skills and Mining are installed optional mechanics. Crafting & Manufacturing, Trading & Economy, and Space & Asteroid Mining are listed as planned and cannot yet be enabled.

## Data safety

Disabling an optional module is not uninstallation and is not deletion. Existing skill progression, surveys, deposits, raw-resource lots, hidden QL, inventory and provenance remain saved. Module settings are included in universe backups and atomic deletion recovery.

## Scope note

The first phase enforces per-universe activation at the gameplay API boundary. PHP service classes remain loaded in the request service container. Dynamic module code unloading/installation and per-module tuning panels are future architecture work. Browser QA must confirm the full Workbench workflow on the target Apache installation.
