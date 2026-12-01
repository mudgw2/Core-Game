# CORE 0.1.288 — Surface Scenery Initialization

## Fix
- Surface woodland and stone-outcrop visuals now initialize automatically during world entry.
- Previously, the client only requested surface-node status and created the tree/rock meshes when the player opened the Survey/Mining window. This made generated vegetation appear absent during normal world exploration.
- The startup request uses the existing authenticated mining status API and the existing deterministic surface-node catalog. It does not regenerate worlds or modify persistent world/character data.
- A scenery API failure is logged to the browser console and does not prevent world entry. Opening Survey still refreshes status and reconciles depleted node visuals.

## Test target
- Required live regression target: World 5 — Universe 1337 → Constellation 01 → System 01.
- Automated tests verify that world startup invokes the scenery initializer. They cannot inspect the live World 5 profile or confirm browser rendering; that requires live QA after installation.

## Installation
- Apply only the files in this updated-files ZIP, preserving all existing storage and content data.
- No world regeneration or data migration is required.
