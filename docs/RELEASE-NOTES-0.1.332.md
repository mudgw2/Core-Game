# CORE 0.1.332 — Near-field planetary terrain LOD

## Changes
- Added a moving 2 km near-field terrain tile with 512 subdivisions (about 3.9 m vertex spacing) around the active character.
- Retained the existing fixed planetary local patch as the mid/far-field terrain surface.
- Near-field geometry is generated in animation-frame batches from the same deterministic terrain sampler, hydrographics rules, terrain modifications, and support datum as the existing surface.
- Corrected triangle winding against each triangle's planetary radial direction before atomic geometry commit.
- Near-field tile recentres after the character moves 350 m; the previous valid tile remains visible while a replacement is built.
- Surface ray-picking now considers both terrain LOD meshes, so grounded movement samples the nearer rendered surface rather than only the coarse fixed patch.
- Startup waits for both terrain meshes to contain valid geometry before marking local terrain ready.

## Preserved
- No changes to PHP APIs, world IDs, universe/system/world generation, UWP rules, persistent JSON state, characters, inventory, or multiplayer services.
- No mutable storage/data files are included in this patch.

## Validation
- JavaScript syntax checks and patch ZIP integrity check are run against this release archive.
- This patch has not been visually validated in a live browser/WebGL session. Browser verification remains necessary for terrain appearance, avatar grounding, rocks/vegetation placement, and horizon transitions.
