# CORE 0.1.275 — Inventory interaction update

## Included
- Every inventory item now opens a right-click context menu; **Item Info** is always present.
- Mineral Scanner equip/unequip remains available through its context menu.
- Tool items can be clicked or chosen from the context menu to open Crafting. A recipe requiring the selected tool is prioritized when one is available.
- Inventory now has Stack Items and Sort controls.
- Stack Items uses a revision-checked server transaction and consolidates compatible ordinary `inventory.items` records only when their item ID and complete per-item metadata match. Stack limits are respected; instance/equipped records are not merged.
- Sort arranges the current inventory view by category and display name without changing stored item records.

## Important data-integrity boundary
Harvested `resource_lots` and their aggregate `resources` counters are deliberately not merged by this release. Those lots carry spawn identity, cycle, world, quality and characteristics data, and the crafting subsystem addresses them by lot ID. Combining them without first extending all lot-consuming and ledger-reference paths would risk losing provenance. This release preserves those lots unchanged. Split, Drop, and general-purpose Equip/Use actions are not exposed as active operations where no authoritative backend operation exists.

## Verification status
Automated syntax and regression checks are recorded separately in the accompanying QA report. Live-browser behavior still requires installation and browser QA.
