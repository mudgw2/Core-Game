# CORE 0.1.326 — Local terrain resolution correction

## Root cause identified in source

The 0.1.324 renderer sized the local terrain patch using an assumed 26 km camera altitude and a 260 km margin. The actual third-person camera limit in `player/world.js` is `0.024` km (24 metres). On the mandatory 420 km-radius World 01-5, the old formula produced an approximately 900 km-wide patch. With 512 subdivisions, adjacent terrain vertices were roughly 1.76 km apart. This was severely under-resolved for a character-scale surface.

## Change

- Derive the geometric horizon from the actual 0.024 km maximum third-person camera radius.
- Retain a 4 km margin beyond that horizon.
- Round the resulting patch width up to an even kilometre value, with a 12 km minimum.
- Preserve the 0.1.325 full-range terrain submesh and lighting-independent vertex-colour material.
- Keep the existing 512 subdivisions, face-winding validation, and rendered-mesh ground sampling.
- No world, character, inventory, account, or content JSON is included or modified.

For World 01-5 (radius 420 km), the patch width becomes 18 km rather than approximately 900 km; grid spacing falls from about 1.76 km to about 35 m. This is a source-derived correction, not proof of live visual recovery. The separate GLB avatar rig/animation distortion is not addressed by this patch.

## Verification

Full PHP QA, PHP syntax, and JavaScript syntax checks were run against the uploaded 0.1.324 source with the 0.1.325 terrain changes carried forward. No live browser/WebGL test was available.
