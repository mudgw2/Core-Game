# CORE 0.1.222

## Focus

This release addresses the remaining 0.1.221 feedback around first-person camera entry, primary-star identity, daytime background stars, and insufficiently dynamic water.

## Changes

- Scroll inward now transitions the camera into first-person. Scroll outward returns through close view to third-person. The wheel handler runs in capture phase so Babylon's ArcRotateCamera wheel processing cannot override CORE's mode transition. The F key remains available as an explicit toggle.
- The primary star has a larger photosphere, stronger emissive output, and a soft additive corona. Other stars retain their own bodies and colours.
- Background stars fade according to the highest actual stellar altitude above the local horizon, rather than depending only on a weak aggregate illumination value. The transition includes twilight.
- Close-range ocean vertices now use larger overlapping traveling swell and choppy wave displacement. The local shader clock advances every rendered frame.
- Water normals are estimated from displaced surface positions. Environment reflections and celestial specular highlights therefore respond to wave slopes.
- Swimming movement supplies a local circular displacement to the water shader and emits expanding surface rings.

## Preserved

- Existing world, terrain, climate, and universe JSON data are unchanged.
- 0.1.218 third-person seabed movement and land/water collision support are retained.
- 0.1.221 celestial mouseover labels and atmosphere presentation are retained.

## Verification

- Automated tests: 190 PASS, 0 FAIL.
- JavaScript syntax checks: PASS.
- PHP syntax checks: PASS.
- Babylon shader compilation and in-browser visual/performance QA: pending.

This release does not claim that the shoreline is repaired, that underwater avatar visibility is confirmed, or that the water is a physically simulated fluid. Browser QA is required to confirm camera operation, wave scale, reflections, ripples, and performance.
