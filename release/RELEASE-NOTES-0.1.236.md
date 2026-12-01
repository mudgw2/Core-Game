# CORE 0.1.236 — Module Manager API Routing Hotfix

## Problem
The Module Manager requested nested routes such as `/api/universe/modules`, `/preview`, and `/apply`. If Apache did not apply the expected root `.htaccess` rewrite, it served an HTML error page. The Workbench then attempted to parse `<!DOCTYPE html>` as JSON.

## Fix
Three explicit PHP wrappers now route these requests through the normal CORE front controller:

- `api/universe-modules.php` — read the selected universe's module configuration.
- `api/universe-modules-preview.php` — calculate dependency adjustments and impact.
- `api/universe-modules-apply.php` — apply a previously previewed configuration.

The Workbench uses these direct PHP files, avoiding dependence on nested-path rewrite rules. The normal application router, development-network checks, module service validation, and player-access separation remain in effect.

The client now detects non-JSON responses and reports their HTTP status and content type rather than surfacing a raw JSON parse exception.

## Installation
Extract the updated files into the active CORE installation root, preserving the directory structure. Set `config/version.php` to `0.1.236` (included in this patch), then reload the Workbench with Ctrl+F5.

## Data safety
Installing this patch does not change saved universe module configurations, player lifecycle settings, or gameplay records.

## Verification
PHP syntax checks, JavaScript syntax check, the CORE CLI suite, and local HTTP smoke tests for all three wrapper endpoints were run. The endpoints returned JSON responses through the PHP front controller. This does not replace testing on the target Apache installation.
