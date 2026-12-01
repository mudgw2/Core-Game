# CORE 0.1.287 — Content Validation Recovery

## Fix
- Registered the optional `material_type` characteristic for resource items.
- Added the `wood` enum value required by the existing `raw_wood` item introduced in 0.1.286.
- Kept the field optional so existing resource definitions remain valid without modification.
- Preserved the existing additive 0.1.286 item migration. Its stable-ID behavior means an already-migrated `raw_wood` entry is not overwritten.

## Data safety
- No item catalog migration is performed by this patch.
- No live item definitions, inventories, resource nodes, worlds, or character records are rewritten.
- The existing `raw_wood` entry and its migration backup remain intact.

## QA scope
- Added regression coverage for the resource characteristic schema and raw wood migration definition.
- Added a compatibility check for additive migration behavior.
- These tests do not replace live-browser QA.

## Separate server logging notice
The reported `[CORE LOGGER FAILURE]` messages indicate that Apache/PHP cannot append to `storage/logs`. This patch does not change filesystem ownership or permissions. Diagnose the server's actual Apache user and directory permissions before applying any ownership change.
