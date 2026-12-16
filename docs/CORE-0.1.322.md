# CORE 0.1.322 — Render diagnostics and automatic project snapshots

Base release: `0.1.321`

## Changes

- Adds a callable `window.CORE_RENDER_DIAGNOSTICS()` report for Babylon.js render frames, canvas dimensions, WebGL context state, camera state, and terrain mesh/material state.
- Counts completed scene frames and catches/logs exceptions raised by `scene.render()` without silently terminating the render loop.
- Adds a Workbench update notice while the one-time web installer is present.
- Adds a local-network web installer. It verifies the base release and patch payload hashes, creates a timestamped full-project ZIP in the CORE root before changing code, creates a code rollback copy, stages files, and rolls back on activation failure.

## Full-project snapshot

Snapshot filename: `CORE-full-backup-YYYYMMDD-HHMMSS.zip`

The snapshot includes project source, configuration, tests, documentation, and persistent game data. It excludes runtime logs, caches, sessions, temporary files, staged installer payload, and ZIP archives (including prior full snapshots) to prevent recursive growth. The newest five full snapshots are retained.

The snapshot is created before patch activation so it can restore the exact pre-update project. It is created automatically by the browser installer; no CLI command is required.

## Data safety

This patch does not include or overwrite universe, world, character, inventory, item catalogue, recipe, or account records. The designated regression world is not regenerated.

## QA

- PHP lint: installer, Workbench entry point, test runner, and version file.
- JavaScript syntax check: `player/world.js`.
- CORE automated test suite: run against the release source before installation.
- Browser visual QA has not been performed by this patch builder. The new diagnostic report is intended to identify whether the remaining blank/incorrect surface is caused by canvas sizing, WebGL context loss, camera state, or terrain mesh/material state.
