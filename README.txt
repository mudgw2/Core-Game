CORE Babylon.js 9.40.0 load correction

Target: player/world.php

Replace the two Babylon.js script elements in the <head> with the contents of:
  player/BABYLON-LOAD-FIX.php-snippet

Important:
- Keep both Babylon script elements as ordinary (non-defer, non-async) scripts.
- Keep them before diagnostics.js, appearance.js, planetary-environment.js, astronomical-environment.js and world.js.
- The pinned 9.40.0 CDN paths must include the literal /v9.40.0/ segment.
- If the pinned CDN request fails, the onerror handler retries the official unversioned CDN URL. This is a fallback only; successful pinned loading remains 9.40.0.
- Do not add defer or async to Babylon core; dependent gameplay scripts must not run before window.BABYLON exists.

This is a surgical load fix, not the full renderer overhaul. It does not change terrain generation or persistent game data.
