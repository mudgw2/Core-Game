# CORE automated QA

Current source baseline: **0.1.328**.

Run the dependency-free PHP regression suite from the project root:

```sh
php tests/run.php
```

The PHP suite exercises deterministic generation, JSON storage and transactions, account ownership/CSRF guards, gameplay services, data-management safeguards, and source-contract regressions. It also includes targeted checks for the security policy applied to player-facing mutation routes.

The multiplayer service has a separate TypeScript build and Node test suite:

```sh
cd multiplayer
npm test
```

Passing automated tests do **not** establish browser/WebGL rendering correctness. Visual gameplay acceptance still requires running CORE in a browser and checking the relevant world, camera, terrain, avatar, UI, and interaction flows. The current unresolved planetary rendering issue must not be marked fixed from syntax checks or source-level assertions alone.
