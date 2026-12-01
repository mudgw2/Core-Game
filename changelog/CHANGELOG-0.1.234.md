# CORE 0.1.234 — Universe Workbench Listing & Selection

- Reworked Universe Management into a clean, paginated saved-universe browser.
- Added 50-per-page server pagination with First / Previous / Next / Last navigation, search and lifecycle filters.
- Added right-aligned enable/disable and lock/unlock icon controls on each universe row.
- Added explicit row selection, seed copy actions, selected-universe context display and gated universe-dependent tabs.
- Moved the advanced Universe State API editor into Operations & QA, keeping the Universe Management view focused on listing and creation.
- Preserved multi-universe operation: each universe's enabled/disabled and locked/unlocked states remain independent.
- Added safe share-code status and development Workbench generate/rotate flow. Plaintext codes are displayed once; hashes only are persisted.
- Existing universe, seed, character, module, lifecycle and gameplay data are not migrated or deleted by this UI update.

QA: 217 CLI tests PASS; 173 API QA checks PASS. Browser QA pending.
