# CORE 0.1.284 — Hotbar Uses Configured Skill Click Behavior

## Fix
- Clicking a skill assigned to the Hotbar now dispatches the skill's configured click behavior, matching the Character Skills window.
- Skill metadata is loaded on demand when a Hotbar skill is clicked before the Skills window has been opened.
- Supports Open a UI Window, Open Skill Details, Execute a Registered Gameplay Action, and No Action using the existing skill catalog settings.
- Existing legacy Hotbar action entries continue to use their registered gameplay action.
- Skill identity, drag-and-drop, rearranging, and per-character Hotbar persistence are unchanged.

## QA
- Automated test suite and PHP/JavaScript syntax checks are run for this patch; results are recorded in the accompanying delivery summary.
- Live-browser verification remains pending.
