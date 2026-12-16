<?php
declare(strict_types=1);

$coreReleaseVersion = require __DIR__ . '/config/version.php';

/**
 * CORE browser landing page.
 * API requests are routed to public/index.php by the root .htaccess file.
 */
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CORE — Universe Workbench</title>
    <link rel="stylesheet" href="assets/admin.css?v=<?= htmlspecialchars($coreReleaseVersion, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="assets/borderless.css?v=<?= rawurlencode($coreReleaseVersion) ?>">
</head>
<body>
<main>
    <header class="app-header">
        <div class="eyebrow">Procedural sci-fi sandbox · Foundation <?= htmlspecialchars($coreReleaseVersion, ENT_QUOTES, 'UTF-8') ?></div>
        <h1>CORE</h1>
        <p class="lead">A single workbench for universe setup, character operations, exploration, and development tools.</p>
        <?php if (is_file(__DIR__ . '/update/install-0.1.322.php')): ?>
            <p class="update-notice" style="margin:14px 0 0;padding:12px 16px;border:1px solid #3c7180;background:#102a35;color:#d7f5fa;border-radius:8px">
                CORE 0.1.322 is ready to install. <a href="update/install-0.1.322.php" style="color:#7fe5f1;font-weight:700">Review update and create automatic full-project backup →</a>
            </p>
        <?php endif; ?>
    </header>
    <div id="selectedUniverseContext" class="selected-universe-context" aria-live="polite">No universe selected · Select one in Universe Management to unlock universe-dependent work areas.</div>
    <nav class="global-menu" aria-label="CORE main menu" role="tablist">
        <button type="button" role="tab" id="tab-overview" aria-controls="panel-overview" aria-selected="true" tabindex="0" data-tab="overview">Overview</button>
        <button type="button" role="tab" id="tab-universe" aria-controls="panel-universe" aria-selected="false" tabindex="-1" data-tab="universe">Universe</button>
        <button type="button" role="tab" id="tab-modules" aria-controls="panel-modules" aria-selected="false" tabindex="-1" data-tab="modules" disabled aria-disabled="true" title="Select a universe first">Modules &amp; Mechanics</button>
        <button type="button" role="tab" id="tab-characters" aria-controls="panel-characters" aria-selected="false" tabindex="-1" data-tab="characters" disabled aria-disabled="true" title="Select a universe first">Characters</button>
        <button type="button" role="tab" id="tab-discoveries" aria-controls="panel-discoveries" aria-selected="false" tabindex="-1" data-tab="discoveries" disabled aria-disabled="true" title="Select a universe first">Crafting</button>
        <button type="button" role="tab" id="tab-content" aria-controls="panel-content" aria-selected="false" tabindex="-1" data-tab="content">Content Management</button>
        <button type="button" role="tab" id="tab-data" aria-controls="panel-data" aria-selected="false" tabindex="-1" data-tab="data">Data Management</button>
        <button type="button" role="tab" id="tab-accounts" aria-controls="panel-accounts" aria-selected="false" tabindex="-1" data-tab="accounts">Player Accounts</button>
        <button type="button" role="tab" id="tab-operations" aria-controls="panel-operations" aria-selected="false" tabindex="-1" data-tab="operations">Operations &amp; QA</button>
    </nav>
    <div class="tab-summary" aria-live="polite"><span class="menu-indicator"></span><span id="activeSectionLabel">Overview</span><span class="tab-summary-hint">Use the main menu to switch work areas.</span></div>
    <section class="tab-panel grid" id="panel-overview" role="tabpanel" aria-labelledby="tab-overview" data-panel="overview">
        <section>
            <h2>Workbench overview</h2>
            <p>Choose a work area from the global menu. Your loaded universe and character stay selected while you move between tabs.</p>
            <div class="dashboard-grid">
                <div class="dashboard-tile"><span class="dashboard-label">Selected universe</span><strong id="overviewUniverse">None loaded</strong><span class="dashboard-detail">Seed-driven universe context</span></div>
                <div class="dashboard-tile"><span class="dashboard-label">Selected character</span><strong id="overviewCharacter">None selected</strong><span class="dashboard-detail" id="overviewRole">Choose a character in Characters.</span></div>
                <div class="dashboard-tile"><span class="dashboard-label">Current system</span><strong id="overviewSystem">—</strong><span class="dashboard-detail" id="overviewTravel">No travel route loaded.</span></div>
            </div>
        </section>
        <section>
            <h2>Server status</h2>
            <p>Check that the PHP application and API are responding.</p>
            <div class="actions"><button id="healthButton" type="button">Check server</button></div>
            <p id="healthStatus" class="status" aria-live="polite">Not checked yet.</p>
        </section>
    </section>
    <section class="tab-panel grid" id="panel-universe" role="tabpanel" aria-labelledby="tab-universe" data-panel="universe" hidden>
        <section class="universe-browser" style="grid-column:1/-1">
            <div class="universe-browser-heading">
                <div><h2>Universe Management</h2><p>Use the dedicated Manage button to select a universe for administration. This is separate from player Enable/Disable and Lock/Unlock controls; multiple universes can remain enabled at the same time.</p></div>
                <button id="refreshUniversesButton" type="button" class="secondary">Refresh listing</button>
            </div>
            <div class="universe-list-toolbar">
                <div class="universe-search"><label for="universeSearch">Search by name, seed or ID</label><input id="universeSearch" type="search" maxlength="120" placeholder="Find a universe…" autocomplete="off"></div>
                <div class="universe-filter"><label for="universeFilter">Show</label><select id="universeFilter"><option value="all">All universes</option><option value="enabled">Enabled</option><option value="disabled">Disabled</option><option value="locked">Locked</option></select></div>
                <button id="searchUniversesButton" type="button">Search</button>
            </div>
            <p id="universeListStatus" class="status" role="status" aria-live="polite">Loading saved universes…</p>
            <div class="universe-table-wrap">
                <table class="universe-table">
                    <thead><tr><th scope="col">Universe</th><th scope="col">Seed</th><th scope="col">Share code</th><th scope="col">Player status</th><th scope="col">Workbench</th><th scope="col" class="universe-actions-heading">Player controls</th></tr></thead>
                    <tbody id="universeRows"><tr><td colspan="6">Universe listing has not loaded yet.</td></tr></tbody>
                </table>
            </div>
            <div class="universe-pagination" aria-label="Universe listing pages">
                <span id="universePageInfo">—</span>
                <div class="actions">
                    <button id="universeFirstPage" class="secondary" type="button" disabled>First</button>
                    <button id="universePreviousPage" class="secondary" type="button" disabled>Previous</button>
                    <button id="universeNextPage" class="secondary" type="button" disabled>Next</button>
                    <button id="universeLastPage" class="secondary" type="button" disabled>Last</button>
                </div>
            </div>
            <p class="field-help universe-management-help"><strong>Important:</strong> Manage selects the universe for administrator tools only. Enable/Disable controls whether players can enter; Lock/Unlock controls gameplay mutations. Administrators can manage a universe in any player-access state. Share codes are stored as secure hashes and cannot be recovered after their initial display. Existing codes show as hidden; use Generate / rotate to issue a new code. A newly generated code is shown once so you can copy it.</p>
            <div class="universe-selected-summary">
                <div><h3>Current selection</h3><p id="universeLifecycleStatus" class="status" aria-live="polite">No universe selected. Choose a row above.</p></div>
                <input id="universeLifecycleRevision" type="hidden" value="0">
            </div>
        </section>
        <section style="grid-column:1/-1" id="worldGenerationMaintenance">
            <h2>World Generation Maintenance</h2>
            <p>Repair missing procedural assets or regenerate a world's procedural baseline. Player and character records are not modified. Regeneration creates a snapshot and an auditable generation revision.</p>
            <div class="form-grid">
                <div><label for="worldMaintenanceSystem">System</label><select id="worldMaintenanceSystem"><option value="">Select a system</option></select></div>
                <div><label for="worldMaintenanceWorld">World</label><select id="worldMaintenanceWorld"><option value="">Select a world</option></select></div>
            </div>
            <div class="actions"><button id="inspectWorldGenerationButton" type="button" class="secondary">Inspect world</button><button id="repairWorldGenerationButton" type="button">Repair missing generation</button><button id="regenerateWorldButton" type="button" class="danger">Regenerate world</button></div>
            <p id="worldGenerationMaintenanceStatus" class="status" role="status" aria-live="polite">Select a universe with Manage, then select a system and world.</p>
            <pre id="worldGenerationMaintenanceReport" class="json-preview" aria-live="polite"></pre>
        </section>
        <section>
            <h2>Create a universe</h2>
            <p>Create a new universe from a seed phrase, or load an existing universe by entering its original seed.</p>
            <label for="seed">Seed phrase</label>
            <input id="seed" name="seed" value="first-universe" maxlength="120" autocomplete="off">
            <div class="actions"><button id="previewButton" type="button">Preview universe</button><button id="createButton" class="secondary" type="button">Create / load by seed</button></div>
            <p id="universeStatus" class="status" aria-live="polite">Preview does not save. Create / load writes a JSON record.</p>
        </section>
    </section>
    <section class="tab-panel grid" id="panel-modules" role="tabpanel" aria-labelledby="tab-modules" data-panel="modules" hidden>
        <section style="grid-column:1/-1">
            <h2>Modules &amp; Mechanics</h2>
            <p>Control optional gameplay mechanics independently for the selected universe. Module activation is universe-specific. Disabling a module blocks its gameplay APIs in that universe; it does not uninstall code or delete saved character progression, surveys, deposits, resource lots or inventory.</p>
            <div class="module-manager-toolbar">
                <div><strong id="moduleManagerUniverse">No universe selected</strong><span id="moduleManagerRevision">Load a universe to view its module configuration.</span></div>
                <div class="actions"><button id="refreshModuleManagerButton" type="button" class="secondary">Refresh modules</button></div>
            </div>
            <p id="moduleManagerStatus" class="status" role="status" aria-live="polite">Create or load a universe before managing its gameplay modules.</p>
            <div id="moduleManagerList" class="module-manager-grid" aria-label="Installed and planned CORE modules"><p class="module-manager-empty">No module configuration loaded.</p></div>
            <div class="module-manager-preview">
                <h3>Change preview</h3>
                <p>Stage one or more module changes, preview their dependency effects, then explicitly apply the reviewed configuration.</p>
                <div class="actions"><button id="previewModuleChangesButton" type="button" disabled>Preview changes</button><button id="applyModuleChangesButton" type="button" disabled>Apply reviewed changes</button><button id="discardModuleChangesButton" type="button" class="secondary" disabled>Discard staged changes</button></div>
                <div id="moduleManagerPreview" class="module-manager-preview-output" aria-live="polite">No changes previewed.</div>
            </div>
            <p class="field-help"><strong>Protection:</strong> CORE Runtime, Universe Generation, Character Identity, Content Catalog and Saved Data Management are essential infrastructure and cannot be disabled. Mining depends on Skills. If Skills is disabled, Mining is automatically included in the impact preview and disabled too. Future modules are listed as planned and cannot be activated until installed.</p>
        </section>
    </section>
    <section class="tab-panel grid" id="panel-characters" role="tabpanel" aria-labelledby="tab-characters" data-panel="characters" hidden>
        <section class="character-workbench" style="grid-column:1/-1">
            <div class="character-page-heading">
                <div>
                    <h2>Characters</h2>
                    <p>Manage characters belonging to the universe currently selected with <strong>Manage</strong> in Universe Management. Location edits are administrative relocations and are not constrained by player travel routes or universe lock state.</p>
                    <div id="characterManagedUniverse" class="character-managed-context">No universe selected.</div>
                </div>
                <button id="openAddCharacterButton" type="button">+ Add Character</button>
            </div>
            <div id="characterAddForm" class="character-add-form" hidden>
                <div class="character-form-heading"><h3>Add Character</h3><button id="cancelAddCharacterButton" type="button" class="secondary">Cancel</button></div>
                <div class="character-add-fields">
                    <div><label for="characterName">Character name</label><input id="characterName" maxlength="40" autocomplete="off" placeholder="e.g. Mira Voss"></div>
                    <div><label for="characterRole">Role / starting concept</label><input id="characterRole" maxlength="40" value="Explorer" autocomplete="off"></div>
                    <button id="createCharacterButton" type="button">Create character</button>
                </div>
                <p id="characterStatus" class="status" aria-live="polite">A new character will be created in the managed universe.</p>
            </div>
            <div class="character-list-toolbar">
                <div><strong id="characterRosterCount">Characters not loaded</strong><span>Characters in the managed universe · 50 per page</span></div>
                <div class="character-search-controls">
                    <label class="sr-only" for="characterSearch">Search characters</label>
                    <input id="characterSearch" type="search" maxlength="120" placeholder="Search character name or ID" autocomplete="off">
                    <label class="sr-only" for="characterFilter">Character status</label>
                    <select id="characterFilter"><option value="all">All characters</option><option value="enabled">Enabled</option><option value="disabled">Disabled</option><option value="deleted">Deleted / archived</option></select>
                    <button id="searchCharactersButton" type="button" class="secondary">Search</button>
                    <button id="refreshCharactersButton" type="button" class="secondary">Refresh</button>
                </div>
            </div>
            <p id="characterAdminStatus" class="status" role="status" aria-live="polite">Select a universe using Manage to load its characters.</p>
            <div id="characterAdminList" class="character-admin-list" aria-label="Characters in managed universe"><p class="character-admin-empty">No universe selected.</p></div>
            <div class="character-pagination" aria-label="Character listing pages">
                <span id="characterPageInfo">—</span>
                <div class="actions">
                    <button id="characterFirstPage" type="button" class="secondary" disabled>First</button>
                    <button id="characterPreviousPage" type="button" class="secondary" disabled>Previous</button>
                    <button id="characterNextPage" type="button" class="secondary" disabled>Next</button>
                    <button id="characterLastPage" type="button" class="secondary" disabled>Last</button>
                </div>
            </div>
            <section class="character-inventory-admin" aria-labelledby="characterInventoryAdminHeading">
                <h3 id="characterInventoryAdminHeading">Character Inventory</h3>
                <p class="field-help">Inspect and administer the selected character's saved inventory. Grants and removals are revision-checked and recorded in the inventory ledger.</p>
                <div class="character-inventory-controls">
                    <div><label for="adminInventoryCharacter">Character</label><select id="adminInventoryCharacter"><option value="">Load characters first</option></select></div>
                    <div><label for="adminInventoryItem">Catalog item</label><select id="adminInventoryItem"><option value="">Select a character first</option></select></div>
                    <div><label for="adminInventoryQuantity">Quantity</label><input id="adminInventoryQuantity" type="number" min="1" max="100" value="1" step="1"></div>
                    <div class="actions"><button id="adminInventoryGrant" type="button">Grant item</button><button id="adminInventoryRemove" type="button" class="secondary">Remove item</button><button id="adminInventoryRefresh" type="button" class="secondary">Refresh inventory</button></div>
                </div>
                <p id="adminInventoryStatus" class="status" role="status" aria-live="polite">Select a character to inspect its inventory.</p>
                <div id="adminInventoryContents" class="character-inventory-contents"><p class="character-admin-empty">No character inventory loaded.</p></div>
            </section>
            <p class="field-help character-admin-note"><strong>Delete policy:</strong> Delete archives the character reversibly. The complete character record, inventory, skills and progression remain stored. Restoring a deleted character leaves it disabled until an administrator explicitly enables it.</p>
            <input id="characterUniverseId" type="hidden" value="">
        </section>
        <div id="characterLocationDialog" class="character-dialog-backdrop" role="dialog" aria-modal="true" aria-labelledby="characterLocationDialogTitle" hidden>
            <div class="character-dialog-window">
                <div class="character-dialog-heading"><div><h3 id="characterLocationDialogTitle">Edit Character Location</h3><p id="characterEditNameDisplay" class="field-help"></p></div><button id="closeCharacterLocationDialog" type="button" class="secondary" aria-label="Close character editor">×</button></div>
                <div class="character-location-fields">
                    <div><label for="characterEditConstellation">Constellation</label><select id="characterEditConstellation"></select></div>
                    <div><label for="characterEditSystem">System</label><select id="characterEditSystem"></select></div>
                    <div><label for="characterEditWorld">World</label><select id="characterEditWorld"></select></div>
                </div>
                <p id="characterEditStatus" class="status" role="status" aria-live="polite">Choose a new character location.</p>
                <div class="actions"><button id="saveCharacterLocationButton" type="button">Save location</button><button id="cancelCharacterLocationButton" type="button" class="secondary">Cancel</button></div>
            </div>
        </div>
            <div id="legacyCharacterControls" hidden aria-hidden="true">
        <section style="grid-column:1/-1">
            <h2>Character management</h2>
            <p>Backend registry for every saved character, across all universes. Select a record to inspect its status and travel state. Character records are permanent: disable to archive and restore to reactivate. This is separate from the player-facing character roster.</p>
            <div class="character-admin-toolbar"><div><strong id="legacyCharacterRosterCount">Characters not loaded</strong><span>Saved records · all universes · IDs are never recycled</span></div><div class="actions"><button id="characterViewActiveButton" type="button" aria-pressed="true">Active</button><button id="characterViewArchiveButton" type="button" class="secondary" aria-pressed="false">Archive</button><button id="legacyRefreshCharactersButton" type="button">Refresh registry</button></div></div>
            <div id="legacyCharacterAdminList" class="character-admin-list" aria-label="Saved characters"><p class="character-admin-empty">Select Refresh registry to load saved characters.</p></div>
            <p id="characterArchiveStatus" class="status" role="status" aria-live="polite">Disable a character to archive it. Archived records retain their IDs and complete progress and can be restored.</p>
            <label for="legacyCharacterUniverseId">Universe ID</label>
            <input id="legacyCharacterUniverseId" autocomplete="off" placeholder="Filled after Create / Load">
            <label for="legacyCharacterName">Character name</label>
            <input id="legacyCharacterName" maxlength="40" autocomplete="off" placeholder="e.g. Mira Voss">
            <label for="legacyCharacterRole">Role / starting concept</label>
            <input id="legacyCharacterRole" maxlength="40" value="Explorer" autocomplete="off">
            <div class="actions"><button id="legacyCreateCharacterButton" type="button">Create character in selected universe</button></div>
            <p id="legacyCharacterStatus" class="status" aria-live="polite">Select a universe before creating a character.</p>
            <h3>Selected character details &amp; travel operations</h3>
            <div class="dashboard-grid" aria-live="polite" aria-atomic="true">
                <div class="dashboard-tile"><span class="dashboard-label">Selected character</span><strong id="dashboardCharacter">None selected</strong><span id="dashboardRole" class="dashboard-detail">Choose a character below.</span></div>
                <div class="dashboard-tile"><span class="dashboard-label">Current system</span><strong id="dashboardLocation">—</strong><span id="dashboardRevision" class="dashboard-detail">Revision: —</span></div>
                <div class="dashboard-tile"><span class="dashboard-label">Travel status</span><strong id="dashboardTravelStatus">No route</strong><span id="dashboardTravelDetail" class="dashboard-detail">No travel route loaded.</span></div>
                <div class="dashboard-tile"><span class="dashboard-label">Exploration</span><strong id="dashboardExploration">0 character / 0 universe</strong><span class="dashboard-detail">Visited by character / explored globally</span></div>
            </div>
            <div class="dashboard-lists">
                <div><h4>Character-visited systems</h4><p id="dashboardVisitedList" class="dashboard-list">Select a character to see visited systems.</p></div>
                <div><h4>Universe-wide explored systems</h4><p id="dashboardGlobalList" class="dashboard-list">Load a universe to see global discoveries.</p></div>
            </div>
            <h3>Character location</h3>
            <label for="characterSelect">Character</label>
            <select id="characterSelect" style="width:100%;padding:9px 12px;min-height:44px;border-radius:8px;color:var(--text);background:#0b1325"><option value="">Load characters first</option></select>
            <label for="characterSystemSelect">Move destination — one jump only</label>
            <select id="characterSystemSelect" aria-describedby="movementChoicesHelp"><option value="">Create / load a universe first</option></select>
            <p id="movementChoicesHelp" class="field-help" role="status" aria-live="polite"><strong>How movement works:</strong> This list contains only your current system and systems reachable in one jump. Distant systems are not selectable here. Use Plan a route below to find a path to any system; route planning does not move the character.</p>
            <h3>Plan a route</h3>
            <p>Choose any system in this universe to preview the shortest route. This list includes distant systems too. Planning does not move the character.</p>
            <label for="routeDestinationSelect">Route destination</label>
            <select id="routeDestinationSelect" style="width:100%;padding:9px 12px;min-height:44px;border-radius:8px;color:var(--text);background:#0b1325"><option value="">Create / load a universe first</option></select>
            <div class="actions"><button id="planRouteButton" type="button">Plan route</button><button id="startTravelButton" type="button" disabled>Start travel along route</button><button id="advanceTravelButton" type="button" class="secondary" disabled>Travel next jump</button></div>
            <p id="routeStatus" class="status" aria-live="polite">Choose a character and destination to preview a route.</p>
            <p id="travelProgressStatus" class="status" role="status" aria-live="polite">No travel route is active for the selected character.</p>
            <pre id="routeOutput" aria-live="polite">No route planned.</pre>
            <label for="characterRevision">Expected character revision</label>
            <input id="characterRevision" type="number" min="0" step="1" value="0">
            <div class="actions"><button id="moveCharacterButton" type="button">Move character</button></div>
            <section style="margin-top:16px;background:#111f35">
                <h3 style="margin-top:0">Character controls: disable or lock</h3>
                <p><strong>Disable</strong> temporarily takes a character out of use while preserving all progress. <strong>Lock</strong> freezes gameplay changes while leaving the record visible. Both are reversible; neither deletes data. You can disable and lock independently.</p>
                <p id="characterLifecycleStatus" class="status" role="status" aria-live="polite">Select a character to view its enabled/locked state.</p>
                <div class="actions">
                    <button id="disableCharacterButton" type="button" class="secondary" disabled>Disable character</button>
                    <button id="enableCharacterButton" type="button" class="secondary" disabled>Enable character</button>
                    <button id="lockCharacterButton" type="button" class="secondary" disabled>Lock character</button>
                    <button id="unlockCharacterButton" type="button" class="secondary" disabled>Unlock character</button>
                </div>
            </section>
            <p id="characterLocationStatus" class="status" aria-live="polite">New characters start in the universe's first system. Only directly connected systems are valid destinations. Repeating a move to the current system will not increment the revision.</p>
            <p id="characterExplorationStatus" class="status" aria-live="polite">Select a character to view its location and exploration history.</p>
            <pre id="characterOutput" aria-live="polite">No characters loaded.</pre>
        </section>
    </div>
    </section>
    <section class="tab-panel grid" id="panel-discoveries" role="tabpanel" aria-labelledby="tab-discoveries" data-panel="discoveries" hidden>
        <section style="grid-column:1/-1">
            <h2>Crafting</h2>
            <p>Manage the recipes available in the selected universe. Recipe changes are universe-specific; disabling a recipe preserves it, and deleting moves it to the recoverable deleted state.</p>
            <div class="actions"><button id="recipeReloadButton" type="button" class="secondary">Reload recipes</button><button id="recipeNewButton" type="button">+ New recipe</button></div>
            <p id="recipeManagerStatus" class="status" role="status" aria-live="polite">Select a universe in Universe Management to manage its recipes.</p>
            <div class="universe-table-wrap"><table class="universe-table"><thead><tr><th>Recipe</th><th>ID</th><th>Status</th><th>Actions</th></tr></thead><tbody id="universeRecipeRows"><tr><td colspan="4">No universe selected.</td></tr></tbody></table></div>
            <div hidden aria-hidden="true">
                <button id="scanSystemButton" type="button"></button><p id="characterScanStatus"></p><div id="characterScanResults"></div><div id="characterInventory"></div>
                <select id="craftRecipe"></select><input id="craftQuantity" value="1"><button id="craftButton" type="button"></button><p id="craftStatus"></p>
                <select id="fitModule"></select><button id="fitModuleButton" type="button"></button><p id="fitModuleStatus"></p><div id="shipFittingPanel"></div>
            </div>
            <section class="content-entry-editor" style="margin-top:18px">
                <h3 id="universeRecipeEditorTitle">Recipe Editor</h3>
                <div class="form-row"><label for="universeRecipeId">Recipe ID</label><input id="universeRecipeId" maxlength="64" pattern="[A-Za-z0-9_-]+" placeholder="e.g. refine_ore"><label for="universeRecipeLabel">Name</label><input id="universeRecipeLabel" maxlength="120" placeholder="Recipe name"></div>
                <label for="universeRecipeDescription">Description</label><textarea id="universeRecipeDescription" rows="2" style="width:100%"></textarea>
                <section class="recipe-components" aria-labelledby="recipeInputsHeading">
                    <div class="recipe-components-heading"><div><h4 id="recipeInputsHeading">Inputs</h4><p>Items and quantities required to craft this recipe.</p></div><button id="recipeAddInputButton" type="button" class="secondary">+ Add Input Row</button></div>
                    <div id="recipeInputRows" class="recipe-component-rows" aria-live="polite"></div>
                </section>
                <section class="recipe-components" aria-labelledby="recipeOutputsHeading">
                    <div class="recipe-components-heading"><div><h4 id="recipeOutputsHeading">Outputs</h4><p>Items and quantities produced by this recipe.</p></div><button id="recipeAddOutputButton" type="button" class="secondary">+ Add Output Row</button></div>
                    <div id="recipeOutputRows" class="recipe-component-rows" aria-live="polite"></div>
                </section>
                <section class="recipe-components" aria-labelledby="recipeRequirementsHeading">
                    <div class="recipe-components-heading"><div><h4 id="recipeRequirementsHeading">Required Skills</h4><p>Every listed skill must meet its minimum level.</p></div><button id="recipeAddSkillButton" type="button" class="secondary">+ Add Skill</button></div>
                    <div id="recipeSkillRows" class="recipe-component-rows"></div>
                </section>
                <section class="recipe-components" aria-labelledby="recipeToolsHeading">
                    <div class="recipe-components-heading"><div><h4 id="recipeToolsHeading">Required Tools</h4><p>Required tools remain in inventory and are not consumed.</p></div><button id="recipeAddToolButton" type="button" class="secondary">+ Add Tool</button></div>
                    <div id="recipeToolRows" class="recipe-component-rows"></div>
                </section>
                <section class="recipe-components" aria-labelledby="recipeTimeHeading">
                    <h4 id="recipeTimeHeading">Crafting Time</h4>
                    <div class="form-row" id="recipeDurationFields">
                        <label>Years<input type="number" min="0" max="999" step="1" id="recipeYears" value="0"></label>
                        <label>Months<input type="number" min="0" max="11" step="1" id="recipeMonths" value="0"></label>
                        <label>Days<input type="number" min="0" max="30" step="1" id="recipeDays" value="0"></label>
                        <label>Hours<input type="number" min="0" max="23" step="1" id="recipeHours" value="0"></label>
                        <label>Minutes<input type="number" min="0" max="59" step="1" id="recipeMinutes" value="0"></label>
                        <label>Seconds<input type="number" min="0" max="59" step="1" id="recipeSeconds" value="0"></label>
                    </div>
                </section>
                <section class="recipe-components"><h4>Crafting Cost</h4><label for="recipeCost">Cost (optional)</label><input id="recipeCost" type="number" min="0" step="0.01" placeholder="Leave blank until currency is defined"></section>
                <details class="recipe-json-preview"><summary>View generated recipe JSON</summary><p class="field-help">This JSON is generated automatically from the form. You do not need to write or edit it.</p><pre id="universeRecipeJsonPreview">{}</pre><button id="recipeCopyJsonButton" type="button" class="secondary">Copy JSON</button></details>
                <div class="actions"><button id="recipeSaveButton" type="button">Save Recipe</button><button id="recipeCancelButton" type="button" class="secondary">Clear editor</button></div>
            </section>
        </section>
    </section>
    <section class="tab-panel grid" id="panel-content" role="tabpanel" aria-labelledby="tab-content" data-panel="content" hidden>
        <section style="grid-column:1/-1">
            <h2>Content Studio</h2>
            <p>Edit game definitions through structured forms. CORE stores the definitions as JSON, but routine content changes no longer require editing JSON files. Every catalog is validated against related catalogs before it can be saved.</p>
            <p class="status info">Global development-only management; content catalogs are shared across universes. Existing content IDs are stable and cannot be renamed in the form editor because saved inventories, discoveries, recipes, and installed modules may reference them. Use a new ID to add content.</p>
            <div class="form-row">
                <label for="contentCatalogSelect">Content type</label>
                <select id="contentCatalogSelect">
                    <option value="items">Items &amp; resources</option>
                    <option value="recipes">Crafting recipes</option>
                    <option value="discoveries">Discoveries &amp; rewards</option>
                    <option value="ship_modules">Ship modules</option>
                </select>
                <div class="actions">
                    <button id="contentLoadButton" type="button" class="secondary">Reload from server</button>
                    <button id="contentValidateButton" type="button" class="secondary">Validate changes</button>
                    <button id="contentSaveButton" type="button">Save catalog</button>
                </div>
            </div>
            <div class="content-subtabs" role="tablist" aria-label="Content Management tools">
                <button type="button" role="tab" aria-selected="true" data-content-subtab="entries">Content Entries</button>
                <button type="button" role="tab" aria-selected="false" data-content-subtab="characteristics">Item Characteristics Manager</button>
                <button type="button" role="tab" aria-selected="false" data-content-subtab="materials">Material Categories</button>
                <button type="button" role="tab" aria-selected="false" data-content-subtab="skills">Skills</button>
            </div>
            <section id="contentEntriesPane" data-content-pane="entries">
                <div class="content-entry-toolbar"><div><h3>Entries</h3><p id="contentEntryHelp" class="dashboard-list">Select a content type to list entries.</p></div><div class="actions"><input id="contentEntrySearch" type="search" placeholder="Search entries…" aria-label="Search entries"><button id="contentAddEntryButton" type="button">+ Add Entry</button></div></div>
                <div class="table-wrap"><table class="data-table content-entry-table"><thead><tr><th>Entry</th><th>Stable ID</th><th>Status</th><th>Actions</th></tr></thead><tbody id="contentEntryTableBody"><tr><td colspan="4">Load a catalog to list entries.</td></tr></tbody></table></div>
                <div class="content-pagination"><span id="contentPageSummary">Page 1</span><div class="actions"><button id="contentPrevPage" type="button" class="secondary">Previous</button><button id="contentNextPage" type="button" class="secondary">Next</button></div></div>
                <select id="contentEntrySelect" hidden aria-hidden="true"><option value="">Load a catalog first</option></select>
                <div class="content-entry-editor"><h3 id="contentEntryHeading">Entry editor</h3><div id="contentEntryForm"><p>Select an entry or choose Add Entry.</p></div><div class="actions"><button id="contentApplyEntryButton" type="button">Save entry</button><button id="contentUpdateEntryButton" type="button" class="secondary">Update entry</button><button id="contentDeleteEntryButton" type="button" class="secondary">Delete entry</button></div></div>
            </section>
            <details id="contentAdvancedDetails">
                <summary>Advanced: inspect or edit raw JSON</summary>
                <p id="contentEditorHelp" class="dashboard-list">Use this only for catalog-level fields or advanced edits. Structured editing is the normal workflow. JSON edits are validated before saving.</p>
                <label for="contentJsonEditor">Catalog JSON</label>
                <textarea id="contentJsonEditor" rows="22" spellcheck="false" autocomplete="off" style="width:100%;min-height:360px;font-family:ui-monospace,SFMono-Regular,Consolas,monospace;tab-size:2" aria-describedby="contentEditorHelp"></textarea>
                <div class="actions"><button id="contentUseJsonButton" type="button" class="secondary">Use JSON draft in editor</button><button id="contentRefreshJsonButton" type="button" class="secondary">Refresh JSON from structured draft</button></div>
            </details>
            <hr style="margin:24px 0">
            <section id="materialCategoryManager" data-content-pane="materials" aria-labelledby="materialCategoryManagerTitle" hidden>
                <h3 id="materialCategoryManagerTitle">Material Categories</h3>
                <p>Group related resources and materials independently of their Item Category. Crafting recipes can request a quantity from a material category, such as two items from Stone, instead of requiring a specific stone variety.</p>
                <div class="content-studio-grid">
                    <section><label for="materialCategorySelect">Material category</label><select id="materialCategorySelect"><option value="">Loading categories…</option></select><div class="actions"><button id="materialCategoryNewButton" type="button" class="secondary">+ New category</button><button id="materialCategoryRemoveButton" type="button" class="secondary">Delete category</button></div></section>
                    <section><div class="content-field"><label for="materialCategoryId">Stable ID</label><input id="materialCategoryId" maxlength="64" placeholder="e.g. stone"></div><div class="content-field"><label for="materialCategoryLabel">Display name</label><input id="materialCategoryLabel" maxlength="100" placeholder="e.g. Stone"></div><div class="content-field"><label for="materialCategoryDescription">Description</label><textarea id="materialCategoryDescription" rows="3" maxlength="1000"></textarea></div><div class="actions"><button id="materialCategoryApplyButton" type="button">Apply category</button><button id="materialCategorySaveButton" type="button" class="secondary">Save categories</button><button id="materialCategoryReloadButton" type="button" class="secondary">Reload</button></div><p id="materialCategoryStatus" class="status" role="status" aria-live="polite">Load material categories to begin.</p><pre id="materialCategoryOutput" class="content-output"></pre></section>
                </div>
            </section>
            <section id="skillManager" data-content-pane="skills" aria-labelledby="skillManagerTitle" hidden>
                <h3 id="skillManagerTitle">Skills</h3>
                <p>Manage the global skill definitions used by character progression and crafting recipes. Skill IDs are stable references; referenced skills cannot be deleted, but can be disabled.</p>
                <div class="content-studio-grid">
                    <section>
                        <label for="skillSelect">Skill</label>
                        <select id="skillSelect"><option value="">Loading skills…</option></select>
                        <div class="actions"><button id="skillNewButton" type="button" class="secondary">+ New skill</button><button id="skillDisableButton" type="button" class="secondary">Disable skill</button></div>
                        <p class="field-help">Disabling a skill preserves character progress and recipe references. Existing recipes that require a disabled skill will not be craftable until the skill is re-enabled.</p>
                    </section>
                    <section>
                        <div class="content-field-grid">
                            <div class="content-field"><label for="skillId">Stable ID</label><input id="skillId" pattern="[a-z][a-z0-9_]{1,63}" maxlength="64" placeholder="e.g. smithing" required></div>
                            <div class="content-field"><label for="skillLabel">Display name</label><input id="skillLabel" maxlength="100" placeholder="e.g. Smithing" required></div>
                            <div class="content-field"><label for="skillCategory">Category</label><input id="skillCategory" maxlength="80" placeholder="e.g. Industry" required></div>
                            <div class="content-field"><label for="skillAttribute">Governing attribute</label><input id="skillAttribute" maxlength="64" placeholder="e.g. strength" required></div>
                            <div class="content-field"><label for="skillMaxLevel">Maximum level</label><input id="skillMaxLevel" type="number" min="1" max="100" step="1" value="5" required></div>
                            <div class="content-field"><label for="skillExperiencePerLevel">Experience per level</label><input id="skillExperiencePerLevel" type="number" min="1" max="100000" step="1" value="100" required></div>
                        </div>
                        <div class="content-field"><label for="skillDescription">Description</label><textarea id="skillDescription" rows="3" maxlength="1000"></textarea></div>
                        <hr style="margin:16px 0"><h4>Skill icon click behavior</h4><p class="field-help">Choose what happens when a player clicks this skill in the Character Skills window. This setting does not create or imply a gameplay action.</p>
                        <div class="content-field"><label for="skillClickBehavior">When clicked</label><select id="skillClickBehavior"><option value="open_window">Open a UI window</option><option value="open_skill_details">Open skill details</option><option value="execute_action">Execute a registered gameplay action</option><option value="no_action">No action</option></select></div>
                        <div class="content-field" id="skillClickTargetWrap"><label for="skillClickTarget">Window to open</label><select id="skillClickTarget"><option value="survey">Survey</option><option value="extraction">Extraction</option><option value="crafting">Crafting</option><option value="inventory">Inventory</option><option value="skills">Skills</option><option value="character">Character</option></select></div>
                        <div class="content-field" id="skillClickActionWrap"><label for="skillClickAction">Registered gameplay action</label><select id="skillClickAction"><option value="planetary.survey.open">Survey</option><option value="planetary.mining.open">Extraction</option><option value="resources.analysis.open">Inventory analysis</option></select></div>
                        <div class="actions"><button id="skillApplyButton" type="button">Apply skill</button><button id="skillSaveButton" type="button" class="secondary">Save skills</button><button id="skillReloadButton" type="button" class="secondary">Reload</button></div>
                        <p id="skillStatus" class="status" role="status" aria-live="polite">Load skill definitions to begin.</p>
                        <pre id="skillOutput" class="content-output"></pre>
                    </section>
                </div>
            </section>
            <section id="characteristicManager" data-content-pane="characteristics" aria-labelledby="characteristicManagerTitle" hidden>
                <h3 id="characteristicManagerTitle">Item Characteristics Manager</h3>
                <p>Define typed fields for each item category without editing JSON. Existing item values are checked before a schema can be saved. Schema changes are backed up and revision-checked.</p>
                <div class="content-studio-grid">
                    <section>
                        <label for="schemaCategorySelect">Item category</label>
                        <select id="schemaCategorySelect"><option value="">Load definitions first</option></select>
                        <label for="schemaFieldSelect" style="margin-top:12px">Characteristic field</label>
                        <select id="schemaFieldSelect"><option value="">Choose a field</option></select>
                        <div class="actions"><button id="schemaNewFieldButton" type="button" class="secondary">+ New field</button><button id="schemaRemoveFieldButton" type="button" class="secondary">Remove field</button></div>
                        <p class="field-help">Field IDs are stable after creation. Removing or changing a field is blocked if it would invalidate saved item values.</p>
                    </section>
                    <section>
                        <div class="content-field-grid">
                            <div class="content-field"><label for="schemaFieldId">Field ID</label><input id="schemaFieldId" pattern="[a-z][a-z0-9_]{1,63}" maxlength="64" placeholder="e.g. durability" required></div>
                            <div class="content-field"><label for="schemaFieldLabel">Display label</label><input id="schemaFieldLabel" maxlength="100" placeholder="e.g. Durability" required></div>
                            <div class="content-field"><label for="schemaFieldType">Data type</label><select id="schemaFieldType"><option value="text">Text</option><option value="number">Number (decimal allowed)</option><option value="integer">Integer (whole number)</option><option value="boolean">Boolean (yes/no)</option><option value="enum">Enumerated choices</option></select></div>
                            <div class="content-field"><label for="schemaFieldRequired"><input id="schemaFieldRequired" type="checkbox" style="width:auto;min-height:0"> Required value</label></div>
                            <div class="content-field"><label for="schemaFieldDefault">Default value (optional)</label><input id="schemaFieldDefault" maxlength="500" placeholder="Leave blank for no default"></div>
                            <div class="content-field"><label for="schemaFieldMin">Minimum (number/integer)</label><input id="schemaFieldMin" type="number" step="any" placeholder="No minimum"></div>
                            <div class="content-field"><label for="schemaFieldMax">Maximum (number/integer)</label><input id="schemaFieldMax" type="number" step="any" placeholder="No maximum"></div>
                        </div>
                        <div class="content-field"><label for="schemaFieldOptions">Enumerated options (one per line: <code>id=Display label</code>)</label><textarea id="schemaFieldOptions" rows="5" placeholder="common=Common&#10;rare=Rare"></textarea><p class="field-help">Only used for Enumerated choices. Option IDs use lowercase letters, numbers, and underscores.</p></div>
                        <div class="content-field"><label for="schemaFieldDescription">Description / authoring hint</label><textarea id="schemaFieldDescription" rows="3" maxlength="500"></textarea></div>
                        <div class="actions"><button id="schemaApplyFieldButton" type="button">Apply field draft</button></div>
                    </section>
                </div>
                <div class="actions"><button id="schemaReloadButton" type="button" class="secondary">Reload schema</button><button id="schemaValidateButton" type="button" class="secondary">Validate schema &amp; existing items</button><button id="schemaSaveButton" type="button">Save characteristic definitions</button></div>
                <p id="schemaManagerStatus" class="status" role="status" aria-live="polite">Load definitions to begin.</p>
                <pre id="schemaManagerOutput" aria-live="polite">Schema validation and save results appear here.</pre>
            </section>
            <dialog id="contentDependencyDialog" class="core-dialog">
                <h2 id="contentDependencyTitle">Item dependencies</h2>
                <p id="contentDependencyMessage">The selected item is referenced by other definitions.</p>
                <div id="contentDependencyList" class="dependency-list"></div>
                <div class="actions dialog-actions">
                    <button type="button" id="dependencyDeleteOnlyButton" class="secondary">Delete Item Only</button>
                    <button type="button" id="dependencyDeleteAllButton">Delete Item and All Dependencies</button>
                    <button type="button" id="dependencyDisableButton" class="secondary">Disable Item Only</button>
                    <button type="button" id="dependencyCancelButton" class="secondary">Cancel</button>
                </div>
                <p class="fine-print">Delete Item Only preserves dependent definitions but disables them and records unresolved references. Clean Delete removes the listed dependent definitions after a second confirmation. All affected files are backed up.</p>
            </dialog>
            <p id="contentManagementStatus" class="status" role="status" aria-live="polite">Load a catalog to begin.</p>
            <pre id="contentManagementOutput" aria-live="polite">Content API results and validation details appear here.</pre>
        </section>
    </section>
    <section class="tab-panel grid" id="panel-data" role="tabpanel" aria-labelledby="tab-data" data-panel="data" hidden>
        <section style="grid-column:1/-1">
            <h2>Saved-data inventory</h2>
            <p>Inspect saved universes and characters without changing them. Player inventory, scan discoveries, exploration history, crafting ledger, and installed ship modules are stored in each character JSON record. Read a complete saved character through <code>api/character-record.php?character_id=...</code> or list complete records through <code>api/characters.php?universe_id=...</code>. This tool only reads the JSON collections; it never lists or touches operational logs.</p>
            <div class="actions"><button id="refreshDataInventoryButton" type="button">Refresh inventory</button></div>
            <p id="dataInventoryStatus" class="status" aria-live="polite">Inventory not loaded yet.</p>
            <div class="dashboard-grid" aria-live="polite">
                <div class="dashboard-tile"><span class="dashboard-label">Universes</span><strong id="dataUniverseCount">—</strong></div>
                <div class="dashboard-tile"><span class="dashboard-label">Characters</span><strong id="dataCharacterCount">—</strong></div>
                <div class="dashboard-tile"><span class="dashboard-label">Generated systems</span><strong id="dataSystemCount">—</strong></div>
                <div class="dashboard-tile"><span class="dashboard-label">Universe events</span><strong id="dataEventCount">—</strong></div>
            </div>
            <div class="dashboard-lists">
                <div><h4>Saved universes</h4><div id="dataUniverseList" class="dashboard-list">Refresh inventory to list saved universes.</div></div>
                <div><h4>Saved characters</h4><div id="dataCharacterList" class="dashboard-list">Refresh inventory to list saved characters.</div></div>
            </div>
        </section>
        <section>
            <h2>Cleanup impact preview</h2>
            <p>Preview the records and embedded gameplay data affected by a cleanup. Previewing never deletes or modifies data.</p>
            <label for="cleanupScope">Record type</label>
            <select id="cleanupScope"><option value="character">Character</option><option value="universe">Universe</option></select>
            <label for="cleanupRecordSearch">Find record by name or ID</label>
            <input id="cleanupRecordSearch" type="search" autocomplete="off" placeholder="Search names or IDs (useful with large inventories)">
            <label for="cleanupRecordId">Record <span id="cleanupRecordCount" class="dashboard-detail">Refresh inventory first</span></label>
            <select id="cleanupRecordId"><option value="">Load inventory first</option></select>
            <div class="actions"><button id="previewCleanupButton" type="button">Preview impact</button></div>
            <p id="cleanupPreviewStatus" class="status" aria-live="polite">No preview generated.</p>
            <pre id="cleanupPreviewOutput" aria-live="polite">Choose a record and preview its cleanup impact.</pre>
        </section>
        <section style="grid-column:1/-1">
            <h2>Universe backups &amp; recovery</h2>
            <p>Create a verified snapshot of one universe and its characters before cleanup. Backups are stored separately under <code>storage/backups/</code>; operational logs are never included. Restore never overwrites a conflicting live record.</p>
            <label for="backupUniverseId">Universe to back up</label>
            <select id="backupUniverseId"><option value="">Refresh inventory first</option></select>
            <div class="actions"><button id="createUniverseBackupButton" type="button">Create universe backup</button><button id="refreshBackupsButton" type="button" class="secondary">Refresh backups</button></div>
            <p id="backupStatus" class="status" aria-live="polite">No backup action performed.</p>
            <label for="backupRecordId">Saved backup</label>
            <select id="backupRecordId"><option value="">Refresh backups first</option></select>
            <label for="backupRestoreConfirmation">Type RESTORE to confirm recovery</label>
            <input id="backupRestoreConfirmation" maxlength="7" autocomplete="off" placeholder="RESTORE">
            <div class="actions"><button id="restoreUniverseBackupButton" type="button" disabled>Restore selected backup</button></div>
            <div id="backupList" class="dashboard-list">No backup inventory loaded.</div>
            <p class="status">Restore is additive and conflict-safe: it restores missing records and accepts already-identical records, but refuses to overwrite different live records. Keep external/off-host backups too; an on-disk backup does not protect against disk loss.</p>
        </section>
        <section hidden aria-hidden="true">
            <h2>Character retention policy</h2>
            <input id="cleanupConfirmationName"><button id="deleteManagedCharacterButton" type="button" disabled>Permanent character deletion retired</button>
            <p id="cleanupDeleteStatus">Permanent character deletion is disabled.</p>
        </section>
        <section>
            <h2>Permanent universe removal</h2>
            <p>Universe removal must never delete character records. Universes with associated characters cannot be permanently removed; disable or lock the universe instead. Use backups for disaster recovery.</p>
            <label for="managedUniverseSearch">Find universe by name or ID</label>
            <input id="managedUniverseSearch" type="search" autocomplete="off" placeholder="Search universes by name or ID">
            <label for="managedUniverseTarget">Universe to remove</label>
            <select id="managedUniverseTarget"><option value="">Refresh inventory first</option></select>
            <div class="actions"><button id="previewUniverseDeletionButton" type="button" class="secondary">Preview selected universe deletion</button></div>
            <label for="universeConfirmationPhrase">Required confirmation phrase (select/copy this exact text)</label>
            <div class="actions"><input id="universeConfirmationPhrase" readonly value="Generate a fresh preview to show the phrase" aria-label="Required universe deletion confirmation phrase"></div>
            <label for="cleanupUniverseConfirmation">Type the exact phrase shown above</label>
            <input id="cleanupUniverseConfirmation" maxlength="220" autocomplete="off" placeholder="DELETE UNIVERSE &lt;universe-id&gt;" aria-describedby="cleanupUniverseDeleteStatus">
            <div class="actions"><button id="deleteManagedUniverseButton" type="button" disabled>Back up and delete universe</button></div>
            <p id="cleanupUniverseDeleteStatus" class="status" role="status" aria-live="assertive">Select a universe above and preview it. The deletion button stays disabled until the exact phrase matches.</p>
        </section>
    </section>
    <section class="tab-panel grid" id="panel-accounts" role="tabpanel" aria-labelledby="tab-accounts" data-panel="accounts" hidden>
        <section style="grid-column:1/-1">
            <h2>Player accounts</h2>
            <p>Find an account by email, then open its dedicated detail screen to edit account information or change its access state.</p>
            <div class="actions"><button id="ensureTestAccountButton" type="button">Create / reset test account</button><button id="refreshPlayerAccountsButton" type="button" class="secondary">Refresh</button></div>
            <p class="fine-print">Development-only account administration. Listing and searching are read-only. Creating or resetting the development test account is an explicit action. Do not expose this Workbench or its account API publicly.</p>
            <div class="account-search-row" style="display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;align-items:end;margin:16px 0">
              <div><label for="playerAccountSearch">Search accounts by email</label><input id="playerAccountSearch" type="search" autocomplete="off" placeholder="Enter all or part of an email address"></div>
              <button id="searchPlayerAccountsButton" type="button">Search</button>
            </div>
            <p id="playerAccountsStatus" class="status" role="status" aria-live="polite">Load accounts to begin.</p>
            <div class="table-wrap"><table><thead><tr><th>Email</th><th>Type</th><th>Status</th><th>Created</th></tr></thead><tbody id="playerAccountsRows"><tr><td colspan="4">Account list not loaded.</td></tr></tbody></table></div>
            <div class="actions" style="justify-content:space-between;align-items:center;margin-top:12px"><span id="playerAccountsPageInfo" class="status">—</span><div class="actions"><button id="playerAccountsPrevious" class="secondary" type="button" disabled>Previous</button><button id="playerAccountsNext" class="secondary" type="button" disabled>Next</button></div></div>
        </section>
    </section>
    <section class="tab-panel grid" id="panel-operations" role="tabpanel" aria-labelledby="tab-operations" data-panel="operations" hidden>
        <section style="grid-column:1/-1">
            <h2>Universe state API (development only)</h2>
            <p>Append a versioned change event to the selected saved universe. Stale revisions are rejected. This endpoint is restricted to development mode and local/private-network clients.</p>
            <label for="stateUniverseId">Selected universe ID</label><input id="stateUniverseId" autocomplete="off" placeholder="Select a universe first" readonly>
            <label for="stateRevision">Expected revision</label><input id="stateRevision" type="number" min="0" step="1" value="0">
            <label for="stateChange">Change JSON (must include a non-empty string type)</label>
            <textarea id="stateChange" spellcheck="false">{
  "type": "note_added",
  "value": "Workbench test event"
}</textarea>
            <div class="actions"><button id="stateUpdateButton" type="button" disabled>Append state change</button><button id="explorationExampleButton" type="button" class="secondary" disabled>Use first system as exploration event</button></div>
            <p id="stateStatus" class="status" aria-live="polite">Select a universe before using the development state API.</p>
        </section>
        <section style="grid-column:1/-1">
            <h2>Response</h2>
            <pre id="output" aria-live="polite">Ready. Choose an action above.</pre>
        </section>
        <section style="grid-column:1/-1">
            <h2>Workbench activity log</h2>
            <p>Browser-side actions and failures appear here. For universe deletion failures, inspect <code>storage/logs/universe-deletion.log</code> and <code>storage/logs/backups.log</code>.</p>
            <pre id="activityLog" aria-live="polite">Workbench initialized.</pre>
            <div class="actions"><button id="clearLogButton" class="secondary" type="button">Clear activity log</button></div>
        </section>
        <section style="grid-column:1/-1">
            <h2>Data Integrity &amp; Daily Maintenance</h2>
            <p>Run a read-only integrity scan across content catalogs, Universe recipes, characters, Universes and module data. The missing-item scan lists orphaned definitions and downstream recipe chains; sanitation is always an explicit, backed-up administrator action. Daily maintenance runs from the server CLI at the configured time and writes timestamped reports under <code>storage/logs/maintenance/</code>.</p>
            <div class="actions"><button id="runIntegrityButton" type="button">Run Integrity Scan Now</button><button id="loadMaintenanceReportButton" type="button" class="secondary">Load Latest Report</button><button id="scanOrphanedContentButton" type="button" class="secondary">Find Missing-Item Dependency Chains</button></div>
            <p id="maintenanceStatus" class="status" role="status" aria-live="polite">No maintenance report loaded.</p>
            <pre id="maintenanceOutput" aria-live="polite">Integrity findings and maintenance summaries appear here.</pre>
            <div id="orphanedContentList" class="dependency-list" aria-live="polite">Run the missing-item dependency scan to list orphaned definitions and downstream chains.</div>
        </section>
        <section style="grid-column:1/-1">
            <h2>Automated QA</h2>
            <p>Run safe, isolated tests from the browser. Persistence tests use temporary data and do not modify your saved universes.</p>
            <div class="actions"><button id="qaButton" type="button">Run automated tests</button></div>
            <p id="qaStatus" class="status" aria-live="polite">Not run yet.</p>
            <pre id="qaOutput" aria-live="polite">Ready to run QA.</pre>
        </section>
        <section style="grid-column:1/-1">
            <h2>Current foundation</h2>
            <ul>
                <li>PHP request routing and JSON responses</li>
                <li>Deterministic seed-based universe preview</li>
                <li>JSON file persistence for created universes</li>
                <li>Character route execution with one connected jump per action</li>
                <li>Structured application logging</li>
            </ul>
            <p class="status">This is an early development scaffold, not a finished game. Accounts, character ownership, gameplay progression, and access control are not implemented yet.</p>
        </section>
    </section>
    <footer>CORE · Local development workbench · Do not expose publicly until authentication and access controls are implemented.</footer>
</main>
<script src="assets/admin.js?v=<?= htmlspecialchars($coreReleaseVersion, ENT_QUOTES, 'UTF-8') ?>"></script>
</body>
</html>
