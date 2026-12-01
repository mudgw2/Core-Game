# CORE 0.1.241 — Starter Mineral Scanner & Tool-Aware Surveying

- Added the Mineral Scanner GLB as a shared item asset and granted one reusable scanner to every new character.
- Existing characters receive a duplicate-safe one-time scanner migration when Mining is first opened.
- Added a Surveying equipment slot and explicit Equip/Unequip control in the Mining window.
- Unequipped hand surveying uses a 2×2 heat map, 60 m local range, reduced skill XP, and a one-unit extraction cap.
- Equipped scanner surveying uses the existing 9×9 heat map and normal skill-scaled range/XP. A provisional 1.2 extraction multiplier is included only to help test the tool relationship; the scanner is intended to become survey-only later.
- Added tool category metadata and included tool instances in the character inventory presentation.
- No surface resource spawning, dedicated extraction tools, durability, fuel, or crafting recipes are introduced in this release.

## Verification
- `php tests/run.php`: 227 PASS, 0 FAIL.
- `node --check player/world.js`: PASS.
- PHP syntax checks: PASS.
- Browser/Apache QA: not performed; user verification required.
