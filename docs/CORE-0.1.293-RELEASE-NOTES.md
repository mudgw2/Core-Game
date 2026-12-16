# CORE 0.1.293 — High-Hydrographics Terrain Landmass Fix

## Problem addressed

Universe 1337 / Constellation 01 / System 01 / World 01-5 has hydrographics 9 (90% water). Its saved terrain definition has no starter-land feature. The prior client could find a marginal dry spawn from the analytic sampler, but the local Babylon terrain patch and ocean clipping still used the unmodified hydrographics field. That left the playable area as a very small coastal fragment with little visible landform relief.

## Changes

- Derives a deterministic 420 km starter island at the primary settlement coordinates for hydrographics-9 worlds that have no saved starter-land feature.
- Keeps this derived feature in runtime memory only; it does not write or migrate world, geography, terrain, character, inventory, or other persistent records.
- Uses one effective land/ocean field for analytic terrain sampling, player grounding, the local terrain mesh, the planet-scale ocean mesh, and near-shore water clipping.
- Gives the island a gradual sea-level beach transition and rolling interior terrain, with a reduced elevation scale to avoid turning the starter area into extreme mountains.
- Corrects local terrain triangle winding when necessary so Babylon back-face culling cannot hide an inward-facing terrain patch.
- Explicitly enables the completed local terrain mesh and logs its actual land vertex count, triangle count, and elevation range.

## Scope

Updated files only. No world regeneration, persistent data migration, or persistent-state changes are included. Vegetation and surface-resource behavior are unchanged.
