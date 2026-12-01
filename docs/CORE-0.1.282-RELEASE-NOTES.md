# CORE 0.1.282 — All Skill Icons Draggable

## Fixed
- Every skill entry now renders its icon as a native draggable button, including passive skills such as Smithing.
- Skill drag payloads use the skill's stable catalog ID, not only an executable Hotbar action ID.
- Hotbar accepts and persists passive skill references as well as actionable skills.
- Hotbar entries retain their skill identity through rearrangement and removal; existing action-ID entries remain readable for backward compatibility.
- Clicking a Hotbar entry only invokes a real registered gameplay action. Passive skills can be assigned and rearranged without inventing an action.
- Smithing retains its dedicated hammer icon and visible metallic styling while sharing the same drag behavior as every other skill.

## Validation
- JavaScript syntax: PASS.
- PHP syntax: PASS.
- Automated suite: 272 PASS, 1 FAIL.
- Remaining failure: the supplied source tree lacks `Core\\Modules\\Skills\\SkillCatalogManagementService`, referenced by an existing Skills management test. This is unrelated to the Hotbar drag-and-drop change.
- Live browser verification: pending.

## Installation
Extract the updated-files archive over the CORE project root. The patch does not replace character data, Hotbar local storage, inventory records, or content catalogs.
