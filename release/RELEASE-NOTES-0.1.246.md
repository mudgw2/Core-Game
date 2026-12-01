# CORE 0.1.246 — Recipe structured-row persistence hotfix

The Crafting recipe form now saves successfully using its structured row format. The administrative recipe service validates `inputs` and `outputs` row arrays rather than requiring the obsolete single-output object format.

Legacy recipes remain readable and savable: input item-quantity maps and the original single `output` object are still accepted. New structured recipes preserve multiple inputs, multiple outputs, quantities, and optional minimum input QL requirements.

This update fixes recipe administration persistence. It does not yet connect the new multi-output recipe schema to player-side crafting execution.

## Installation

Updated-files-only patch for CORE 0.1.245. Extract into the existing CORE project root, preserving directory structure, then hard-refresh the Workbench.
