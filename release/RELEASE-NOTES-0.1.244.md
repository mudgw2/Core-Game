# CORE 0.1.244 — Crafting Item Catalogue Refresh

The recipe editor now refreshes its item choices from the persisted Content Management Items catalogue instead of holding a stale one-time copy.

- Opening the Crafting tab reloads item definitions.
- Opening a new recipe reloads item definitions.
- Opening an existing recipe reloads item definitions before building its rows.
- Both Input and Output dropdowns use the same current item catalogue.
- Recipe JSON format and existing recipe data remain unchanged.

**Note:** Content Management changes must be saved before they become available to Crafting.

Browser/Apache QA is not included in this patch; please verify in the live Workbench.
