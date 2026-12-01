# CORE 0.1.276 — QA Report

## Results
- `php -l` on changed PHP files: PASS.
- `node --check assets/admin.js`: PASS.
- `php tests/run.php`: **267 passed, 1 failed**.

## Remaining failure
`material categories are revision-checked and can be assigned to resource items` fails because the supplied source fixture has a Material Categories revision of 6 while the test expects the initial revision 2. This mismatch existed in the supplied 0.1.275 source state and is unrelated to Skills management or the Iron Ingot migration.

## New coverage
- Skills catalog load, additive Smithing migration, revision-checked save, and verified backup.
- Iron Ingot migration to Smithing level 0, including recipe revision increment and backup.
- Unrelated recipe requirements remain unchanged.
- Referenced skill deletion is blocked.
- Skills tab and API wiring are present.
- Crafting accepts a minimum skill level of 0.

## Not verified
- Live Apache route execution and browser interaction.
- Live Crafting window display for the user's Primitive Reduction Furnace.
