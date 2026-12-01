# CORE 0.1.240 — Crafting API routing hotfix

- Corrected the Crafting Workbench client endpoint to call the existing explicit wrapper `api/admin-universe-recipes.php`, matching the wrapper pattern used by other Workbench APIs.
- Kept the application router path `/api/admin/universe-recipes` unchanged; the wrapper forwards requests to that route through `public/index.php`.
- Added a clear diagnostic when the recipe API responds with HTML or other non-JSON content, including HTTP status and response content type.
- No recipe records or gameplay data are changed by this hotfix.
