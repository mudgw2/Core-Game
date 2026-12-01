# CORE 0.1.233 — Module Management Foundation

- Added the **Modules & Mechanics** tab to the Universe Workbench.
- Added a JSON-backed, revisioned module activation record for each universe.
- Existing universes default to Skills and Planetary Surveying & Hand Mining enabled, preserving the behaviour already in use.
- Added module metadata for required infrastructure, installed optional mechanics, and planned future mechanics.
- Added dependency-aware preview and confirmation-based apply. Mining depends on Skills; disabling Skills cascades Mining off, while enabling Mining activates its Skills prerequisite.
- Added per-universe runtime API gates for Skills and Mining. Disabled mechanics reject gameplay API requests with a controlled `module_disabled` response.
- Module disable/re-enable does not delete character progression, inventory, survey data, deposits, raw-resource lots, hidden QL or provenance.
- Included module configuration in universe backups, checksum validation, restore verification, deletion previews, atomic universe deletion and recovery verification.
- Preserved compatibility with legacy schema-v1 universe backups that do not contain module configuration.
- Added `.htaccess` rewrites for `/api/universe/modules`, `/preview` and `/apply` so the Workbench endpoints reach the application router.

## Scope boundaries

This is the first module-activation phase. Skills and Mining service classes are still registered at PHP application boot; their gameplay APIs are gated by the active universe configuration. Dynamic class unloading, code installation, optional gameplay UI hiding, and per-module balance/tuning editors are not included. Crafting, Trading and Space Mining are displayed as planned modules only.
