# CORE 0.1.245 — Content Management redesign

Content Management now keeps the Content Type selector and presents entries in a searchable Workbench-style table with 50 entries per page. Entries can be added, edited, enabled/disabled, and deleted. Save and Update persist the affected catalogue immediately through the existing validation, revision-check, backup, and atomic-save pipeline.

The Item Characteristics Manager is now a separate subtab within Content Management. Recipe Input and Output item selectors refresh the current Items catalogue when the user interacts with the dropdown. Disabled items are not offered for new recipe selections.

Install as an updated-files-only patch over CORE 0.1.244. Preserve the existing directory structure. Hard-refresh the Workbench after installation.
