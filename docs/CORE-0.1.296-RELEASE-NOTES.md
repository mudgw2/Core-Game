# CORE 0.1.296 — Surface and avatar stability restoration

## Purpose

This is a corrective stability release after the 0.1.295 browser regression. It removes the two independent near-field terrain surfaces and restores the 0.1.294 player/camera transform and movement implementation. It retains only the 0.1.295 grass-placement correction so grass instances use world-axis offsets relative to their local patch anchor and rotate around the sampled surface normal.

## Changes

- Restores the single fixed local terrain patch as the only detailed land surface. Removes the separate 8 km / 96-segment overlay that could cover the detailed ground with a much coarser surface and was sampled differently from the vegetation placement field.
- Removes per-frame near-field terrain recenter/rebuild calls. The fixed terrain patch is not regenerated during ordinary movement.
- Restores the pre-0.1.295 avatar hierarchy scaling, camera distances, movement/jump units, and local movement transform path. This avoids applying the 0.1.295 metre-to-kilometre conversion throughout the imported GLB rig and camera hierarchy.
- Restores the pre-0.1.295 multiplayer movement speed constants and world-coordinate limit in both TypeScript source and the checked-in JavaScript runtime bundle, keeping client/server movement units consistent with the restored client.
- Retains the corrected grass thin-instance placement: instance offsets are world-axis deltas from the patch anchor, and blade yaw is applied around the local surface normal.
- Retains existing surface resource scenery, including trees and rocks.
- Does not modify or regenerate world geography, terrain, generation state, character, inventory, or resource persistence.

## Required regression world

Universe 1337 / Constellation 01 / System 01 / World 5  
World ID: `wld_ba73d5460bd35b120ff7`

## Installation

Extract into the CORE project root, preserving relative paths and overwriting the listed files. Restart the multiplayer service so the restored movement constants are loaded:

```bash
sudo systemctl restart core-multiplayer
sudo systemctl status core-multiplayer --no-pager
```

## Important scope note

This release restores the pre-0.1.295 stable transform and terrain-rendering path. It is a regression rollback with the grass placement correction retained; it is not a claim that the longer-term metre-scale avatar/floating-origin problem has been fully solved. Live browser verification is required before treating avatar grounding and visual quality as accepted.
