# CORE 0.1.287 QA Report

- Version: 0.1.287
- Corrective scope: register the missing optional `resource.material_type` characteristic required by `raw_wood`.
- Existing 0.1.286 item migration retained unchanged; existing item IDs are preserved by the migration service.
- Existing item catalog and character/world persistence files are not modified by this patch.
- Automated tests validate the schema and migration contract. Live Apache module boot and browser world initialization require user-side verification.
- Apache log write failure is a separate filesystem-permission issue and is not changed by this patch.
