# CORE 0.1.223 — Coastal surf and first-person pitch

This updated-files-only release focuses on the shoreline and visibility problems reported during 0.1.222 QA. Ordinary coastal land elevation now eases over a broader band. The close-range surf mesh extends over a short portion of that same coast field, uses the visible local terrain elevation, and renders crest-driven wash/foam with a receding wet-sand trace.

First-person camera pitch now retains the vertical component of mouse-look relative to planetary up; avatar movement heading continues to use the horizontal tangent direction. Above-water fog attenuation is reduced for the game's kilometre-scale scene units while underwater attenuation remains unchanged.

## Verification

Automated CLI QA, development API QA and PHP/JavaScript syntax checks are recorded in `qa/QA-RESULTS-0.1.223.txt`. Browser visual QA, shader compilation on the user's graphics stack and frame-rate impact have not been verified.

## Outstanding browser checks

- Confirm that the beach has a gradual visible slope and that wave wash advances/recedes along the shoreline.
- Confirm greater visible terrain distance without losing the atmospheric appearance.
- Confirm first-person look-up/look-down and that movement remains aligned with horizontal camera heading.
- Continue checking avatar-generated ripples, wave-distorted object reflections, and the primary-star halo independently.
