# CORE 0.1.295 — Surface grounding and player-scale correction

## Fixed

- Corrected the scene-unit mismatch: planetary coordinates and terrain elevations are kilometres, while avatar dimensions, camera offsets, jump physics, and player speeds are authored in metres. Character and camera values are now converted to kilometres at the scene boundary.
- Applied the same walk/run speeds to local movement and the authoritative multiplayer simulation (3.2 m/s walking; 6.0 m/s running).
- Replaced Cartesian interpolation of the local multiplayer avatar with interpolation in the server's local map coordinates followed by projection through the shared terrain sampler. This prevents chord interpolation from placing the avatar below the spherical surface between server updates.
- Added an 8 km near-field terrain overlay with 96 subdivisions. Its vertices are stored relative to a local anchor to preserve close-range precision; the character collision sampler uses the same elevation field and support datum.
- The near-field terrain overlay recentres as the character travels, without regenerating or changing persistent world terrain.
- Corrected grass instance placement: offsets now remain in actual world axes, and blade yaw is applied around the local surface normal.
- Expanded the grass patch to a 60 m radius and reduced refresh frequency to avoid repeatedly rebuilding thousands of instances during ordinary walking.
- Corrected local and remote avatar dimensions, fallback avatars, nameplates, first-person eye position, third-person camera distances, jump physics, underwater head checks, and developer flight speed to the same kilometre coordinate scale.

## World 01-5 regression target

- Universe 1337 / Constellation 01 / System 01 / World 5.
- World ID: `wld_ba73d5460bd35b120ff7`.
- The patch does not include or modify world geography, terrain, climate, generation-state, character, or resource persistence files.
- Existing target-world geography, terrain, and generation-state SHA-256 hashes were unchanged during patch preparation and QA.

## Installation

Extract the ZIP into the CORE project root, preserving relative paths and overwriting the listed files. Because the patch updates the multiplayer runtime bundle, restart the `core-multiplayer` service after installation:

```bash
sudo systemctl restart core-multiplayer
sudo systemctl status core-multiplayer --no-pager
```
