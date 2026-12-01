# CORE 0.1.224 — Skills & Mining

## Installation

This is an updated-files-only patch. Extract the ZIP into the existing `core-game` directory, preserving the included relative directory paths and allowing the listed files to overwrite. The archive has no extra wrapper directory.

No storage migration is required. Existing character and universe JSON records are preserved. Skill progress is added to a character record only when that character earns skill experience.

## Skills

The initial data-driven skill catalogue contains:

- **Surveying** — locating and classifying resources.
- **Geology** — interpreting mineral-bearing planetary formations.
- **Mining** — extracting mineral resources.

Characters begin at level 0. Levels range from 0 through 5. XP required for the next level increases by 100 × (current level + 1). Definitions are stored in `config/content/skills.json`.

## Planetary Mining prototype

Resource deposit definitions are stored in `config/content/mining.json`. Deposit identity and initial quantity are generated deterministically from the world's stable seed and ID. Gas giants do not support conventional surface mining.

The player can open **Mining** from the Esc menu, survey the current world, inspect its generated regional deposits, and extract a fixed 10-unit request from a selected deposit. Mining skill level adds up to five bonus units to the yield. Surveying grants Surveying and Geology XP; extraction grants Mining XP. Extraction reward, inventory ledger entry, deposit depletion, skill XP, and character revision are committed in one character-record transaction.

## Known prototype limits

Deposits are currently displayed as world-region records rather than physical 3D features. Mining is not proximity-gated, does not require a tool or ship, and is not connected to the existing scan/discovery workflow yet. Depletion is stored per character, not globally for a shared universe. Those are deliberate next steps rather than functionality this release claims to implement.

The 0.1.223 planetary environment baseline is preserved. First-person horizontal mouse panning remains a known deferred issue.

## Verification

Assistant-run regression suite: **195 PASS, 0 FAIL**. PHP lint, JSON parsing, and JavaScript syntax checks passed. Browser gameplay, live API authentication, and visual interaction have not been verified by the assistant; user runtime QA is required.
