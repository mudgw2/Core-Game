# CORE 0.1.276 — Skills Content Management and Smithing

## Included
- Added a **Skills** subtab to Content Management.
- Administrators can create and edit skill definitions, set category, governing attribute, maximum level, description, and the global experience-per-level threshold.
- Existing skill IDs remain stable. Referenced skills cannot be deleted; disabling a skill preserves its character progress and recipe references.
- Added the Smithing skill through a guarded additive migration. Existing skill definitions are preserved.
- Updated matching Iron Ingot recipes to require **Smithing level 0** and the existing Primitive Reduction Furnace. The migration only touches an `iron_ingot` recipe that consumes `iron_ore` and requires `reduction_furnace`.
- The recipe migration creates a verified backup, increments each affected universe recipe revision, and preserves unrelated recipes.
- Corrected crafting skill requirement handling so a minimum skill level of **0** is treated as a valid requirement rather than being coerced to level 1.
- Disabled skills are shown as unavailable to crafting and cannot receive skill experience.

## Data integrity
- Skill catalog saves use revision checks, a lock, atomic replacement, and a verified pre-save backup.
- Skill deletion is blocked while recipes or character progression records still reference the skill.
- Smithing is added only when absent; administrator-managed skills are not replaced.
- Iron Ingot recipe changes are idempotent and preserve each universe's existing recipe document and revision history.

## Verification
- PHP syntax checks: PASS.
- JavaScript syntax check: PASS.
- Automated regression suite: **267 PASS, 1 FAIL**.
- The remaining failure is the pre-existing Material Categories revision fixture mismatch (expected revision 2, got 6); it is unrelated to this update.
- Live Apache/browser verification remains pending.
