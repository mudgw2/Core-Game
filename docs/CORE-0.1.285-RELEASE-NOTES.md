# CORE 0.1.285 — Planetary Resource Distribution Foundation

## Changes
- Resource deposits can now occur on every supported solid-surface world type; gas giants remain excluded from conventional surface hand-sampling.
- Existing item `characteristics.rarity` now influences deposit spawn probability and initial deposit quantity. Supported values are `common`, `uncommon`, `rare`, and `exceptional`; missing/invalid legacy values safely default to `common`.
- Planetary suitability weighting uses world type and UWP-derived size, atmosphere, and hydrographics values. These are soft modifiers, not hard exclusions, so most resources remain possible across the universe while their odds and quantities vary.
- Deposit generation remains deterministic for a stable world identity, resource, and spawn cycle.
- Existing item catalogs, mining definitions, character inventories, surveys, and persisted mining records are not migrated or overwritten.

## Scope note
This is the first resource-distribution foundation. It does not yet implement separate surface/subsurface/oceanic deposit layers, persistent world-profile materialization, or region-specific geological provinces. Existing mining spawn-cycle persistence and survey/extraction workflows remain in place.

## Validation
- PHP syntax: application and test sources checked.
- JavaScript syntax: unchanged client bundle checked.
- Automated suite: 275 passed, 0 failed.
- Live-browser QA: pending.
