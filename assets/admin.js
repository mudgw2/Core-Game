(() => {
    const tabs = Array.from(document.querySelectorAll('[role="tab"][data-tab]'));
    const panels = Array.from(document.querySelectorAll('[data-panel]'));
    const sectionLabel = document.getElementById('activeSectionLabel');
    const sectionNames = { overview: 'Overview', universe: 'Universe', modules: 'Modules & Mechanics', characters: 'Characters', discoveries: 'Crafting', content: 'Content Management', data: 'Data Management', accounts: 'Player Accounts', operations: 'Operations & QA' };
    const universeRequiredTabs = new Set(['modules', 'characters', 'discoveries']);
    let currentUniverseId = '';
    let universeRecipeDocument = null;
    let editingRecipeId = '';
    let recipeItemEntries = {};
    let recipeSkillEntries = {};
    let recipeMaterialCategories = {};
    let materialCategoryDocument = null;
    async function loadRecipeMaterialCategories(){const r=await fetch('api/content-material-categories.php',{headers:{'Accept':'application/json'},cache:'no-store'});const contentType=r.headers.get('content-type')||'unknown content type';let d;try{d=await r.json();}catch(_){throw new Error(`Material Categories API returned non-JSON content (HTTP ${r.status}, ${contentType}).`);}if(!r.ok||!d.ok)throw new Error(d.error?.message||'Could not load material categories.');recipeMaterialCategories=d.document?.entries||{};return recipeMaterialCategories;}
    async function loadRecipeSkillEntries(){const r=await fetch('config/content/skills.json',{cache:'no-store'});if(!r.ok)throw new Error('Could not load skill definitions.');const d=await r.json();recipeSkillEntries=d.entries||{};return recipeSkillEntries;}
    const recipeStatus = document.getElementById('recipeManagerStatus');
    function recipeMessage(kind, message) { recipeStatus.className = 'status ' + kind; recipeStatus.textContent = message; }
    async function recipeRequest(method, body = null) {
        const url = 'api/admin-universe-recipes.php' + (method === 'GET' ? '?universe_id=' + encodeURIComponent(currentUniverseId) : '');
        const response = await fetch(url, { method, headers: { 'Accept':'application/json', ...(body ? {'Content-Type':'application/json'} : {}) }, body: body ? JSON.stringify(body) : undefined, cache:'no-store' });
        const contentType = response.headers.get('content-type') || 'unknown content type';
        let data;
        try { data = await response.json(); }
        catch (_) { throw new Error(`Recipe API returned non-JSON content (HTTP ${response.status}, ${contentType}). Check the endpoint path and Apache/PHP response.`); }
        if (!response.ok || !data.ok) throw new Error(data.error?.message || `Recipe request failed (HTTP ${response.status}).`);
        return data;
    }
    async function loadRecipeItemEntries() {
        // Always fetch the persisted Items catalogue when entering Crafting or opening
        // the editor. Content Management may have changed since the last visit.
        const response = await fetch('api/content-items.php', {headers:{'Accept':'application/json'},cache:'no-store'});
        const contentType = response.headers.get('content-type') || 'unknown content type';
        let data;
        try { data = await response.json(); }
        catch (_) { throw new Error(`Content Items API returned non-JSON content (HTTP ${response.status}, ${contentType}).`); }
        if (!response.ok || !data.ok || !data.document?.entries || typeof data.document.entries !== 'object') throw new Error(data.error?.message || 'Could not load Content Management Items.');
        recipeItemEntries = data.document.entries;
        return recipeItemEntries;
    }
    function recipeItemLabel(id) { return recipeItemEntries[id]?.label || id; }
    function normalizeRecipeInputs(inputs) {
        if (Array.isArray(inputs)) return inputs.map(row => ({item_id:row.item_id || row.item || '', material_category_id:row.material_category_id || '', quantity:Number(row.quantity ?? row.qty ?? 1), minimum_ql:row.requirements?.minimum_ql ?? row.minimum_ql ?? ''}));
        return Object.entries(inputs || {}).map(([item_id, quantity]) => ({item_id, quantity:Number(quantity), minimum_ql:''}));
    }
    function normalizeRecipeOutputs(recipe) {
        if (Array.isArray(recipe.outputs)) return recipe.outputs.map(row => ({item_id:row.item_id || row.item || '', quantity:Number(row.quantity ?? row.qty ?? 1)}));
        const output=recipe.output || {};
        return output.resource ? [{item_id:output.resource,quantity:Number(output.quantity || 1)}] : [];
    }
    function addRecipeRequirementRow(containerId, kind, value={}) {
        const row=document.createElement('div');row.className='recipe-component-row';
        const wrap=document.createElement('label');wrap.textContent=kind==='skill'?'Skill':'Tool';
        const select=document.createElement('select');select.dataset.field='requirement';select.add(new Option(kind==='skill'?'Select a skill…':'Select a tool…',''));
        const entries=kind==='skill'?recipeSkillEntries:recipeItemEntries;
        Object.entries(entries).filter(([id,v])=>v.enabled!==false&&(kind==='skill'||v.category==='tool')).sort((a,b)=>(a[1].label||a[0]).localeCompare(b[1].label||b[0])).forEach(([id,v])=>select.add(new Option(`${v.label||id} (${id})`,id)));
        select.value=value.id||value.skill_id||value.item_id||'';wrap.append(select);row.append(wrap);
        if(kind==='skill'){const l=document.createElement('label');l.textContent='Minimum Level';const n=document.createElement('input');n.type='number';n.min='1';n.max='100';n.step='1';n.value=String(value.minimum_level||1);n.dataset.field='level';l.append(n);row.append(l);}
        else {const l=document.createElement('label');l.textContent='QTY';const n=document.createElement('input');n.type='number';n.min='1';n.step='1';n.value=String(value.quantity||1);n.dataset.field='quantity';l.append(n);row.append(l);}
        const b=document.createElement('button');b.type='button';b.className='secondary recipe-remove-row';b.textContent='Remove';b.addEventListener('click',()=>{row.remove();updateRecipeJsonPreview();});row.append(b);
        row.querySelectorAll('input,select').forEach(el=>el.addEventListener('input',updateRecipeJsonPreview));document.getElementById(containerId).append(row);updateRecipeJsonPreview();
    }
    function currentRecipeFormData() {
        const readRows = (containerId, includeQuality) => Array.from(document.getElementById(containerId).querySelectorAll('.recipe-component-row')).map(row => {
            const selected=row.querySelector('[data-field="item"]').value;
            const quantity=Number(row.querySelector('[data-field="quantity"]').value);
            const result=selected.startsWith('@material:')?{material_category_id:selected.slice(10),quantity}:{item_id:selected,quantity};
            if (includeQuality) { const ql=row.querySelector('[data-field="minimum-ql"]').value; if (ql !== '') result.requirements={minimum_ql:Number(ql)}; }
            return result;
        });
        const requirements=(id,kind)=>Array.from(document.getElementById(id).querySelectorAll('.recipe-component-row')).map(row=>kind==='skill'?{skill_id:row.querySelector('[data-field="requirement"]').value,minimum_level:Number(row.querySelector('[data-field="level"]').value)}:{item_id:row.querySelector('[data-field="requirement"]').value,quantity:Number(row.querySelector('[data-field="quantity"]').value)});
        const duration={};['Years','Months','Days','Hours','Minutes','Seconds'].forEach(k=>duration[k.toLowerCase()]=Number(document.getElementById('recipe'+k).value||0));
        const cost=document.getElementById('recipeCost').value;
        return {inputs:readRows('recipeInputRows',true),outputs:readRows('recipeOutputRows',false),required_skills:requirements('recipeSkillRows','skill'),required_tools:requirements('recipeToolRows','tool'),crafting_time:duration,crafting_cost:cost===''?null:Number(cost)};
    }
    function updateRecipeJsonPreview() {
        const form=currentRecipeFormData();
        const id=document.getElementById('universeRecipeId').value.trim();
        const recipe={id,label:document.getElementById('universeRecipeLabel').value.trim(),description:document.getElementById('universeRecipeDescription').value.trim(),...form};
        document.getElementById('universeRecipeJsonPreview').textContent=JSON.stringify(recipe,null,2);
    }
    function addRecipeComponentRow(containerId, type, value={}) {
        const container=document.getElementById(containerId);
        const row=document.createElement('div'); row.className='recipe-component-row';
        const itemWrap=document.createElement('label'); itemWrap.className='recipe-component-item'; itemWrap.textContent='Item';
        const select=document.createElement('select'); select.dataset.field='item'; select.add(new Option('Select an item…',''));
        if(type==='input'&&Object.keys(recipeMaterialCategories).length){const group=document.createElement('optgroup');group.label='Any item in material category';Object.entries(recipeMaterialCategories).forEach(([id,c])=>group.append(new Option(`${c.label||id} (material category)`,`@material:${id}`)));select.append(group);}
        Object.entries(recipeItemEntries).filter(([,item])=>item.enabled!==false).sort((a,b)=>(a[1].label||a[0]).localeCompare(b[1].label||b[0])).forEach(([id,item])=>select.add(new Option(`${item.label || id} (${id})`,id)));
        if (value.item_id && !recipeItemEntries[value.item_id]) select.add(new Option(`${value.item_id} (not in Content Management)`,value.item_id));
        select.value=value.material_category_id?'@material:'+value.material_category_id:(value.item_id || '');
        const refreshChoices=async()=>{const keep=select.value;try{await loadRecipeItemEntries();select.replaceChildren(new Option('Select an item…',''));if(type==='input'&&Object.keys(recipeMaterialCategories).length){const group=document.createElement('optgroup');group.label='Any item in material category';Object.entries(recipeMaterialCategories).forEach(([id,c])=>group.append(new Option(`${c.label||id} (material category)`,`@material:${id}`)));select.append(group);}Object.entries(recipeItemEntries).filter(([,it])=>it.enabled!==false).sort((a,b)=>(a[1].label||a[0]).localeCompare(b[1].label||b[0])).forEach(([id,it])=>select.add(new Option(`${it.label||id} (${id})`,id)));if(keep.startsWith('@material:')||recipeItemEntries[keep])select.value=keep;}catch(e){recipeMessage('error','Could not refresh item choices: '+e.message);}};
        let pointerRefresh=false; select.addEventListener('focus',()=>{if(!pointerRefresh)refreshChoices();}); select.addEventListener('pointerdown',async event=>{event.preventDefault();pointerRefresh=true;await refreshChoices();select.focus();if(typeof select.showPicker==='function'){try{select.showPicker();}catch(_){}}pointerRefresh=false;}); itemWrap.append(select);
        const qtyWrap=document.createElement('label'); qtyWrap.className='recipe-component-quantity'; qtyWrap.textContent='QTY';
        const qty=document.createElement('input'); qty.type='number'; qty.min='1'; qty.max='1000000'; qty.step='1'; qty.value=String(value.quantity || 1); qty.dataset.field='quantity'; qtyWrap.append(qty);
        row.append(itemWrap,qtyWrap);
        if (type==='input') {
            const qlWrap=document.createElement('label'); qlWrap.className='recipe-component-ql'; qlWrap.textContent='Minimum QL (optional)';
            const ql=document.createElement('input'); ql.type='number'; ql.min='1'; ql.max='100'; ql.step='1'; ql.placeholder='Any QL'; ql.value=value.minimum_ql ?? ''; ql.dataset.field='minimum-ql'; qlWrap.append(ql); row.append(qlWrap);
        }
        const remove=document.createElement('button'); remove.type='button'; remove.className='secondary recipe-remove-row'; remove.textContent='Remove'; remove.setAttribute('aria-label',`Remove ${type} row`); remove.addEventListener('click',()=>{row.remove();updateRecipeJsonPreview();}); row.append(remove);
        row.querySelectorAll('input,select').forEach(field=>field.addEventListener('input',updateRecipeJsonPreview));
        container.append(row); updateRecipeJsonPreview();
    }
    function renderUniverseRecipes() {
        const rows = document.getElementById('universeRecipeRows'); rows.replaceChildren();
        const entries = universeRecipeDocument?.entries || {};
        const ids = Object.keys(entries).sort((a,b)=>(entries[a].label||a).localeCompare(entries[b].label||b));
        if (!ids.length) { const tr=document.createElement('tr'), td=document.createElement('td'); td.colSpan=4; td.textContent='No recipes yet. Create the first recipe for this universe.'; tr.append(td); rows.append(tr); return; }
        ids.forEach(id => { const recipe=entries[id], tr=document.createElement('tr'), name=document.createElement('td'), key=document.createElement('td'), state=document.createElement('td'), actions=document.createElement('td');
            name.textContent=recipe.label||id; key.textContent=id; state.textContent=recipe.deleted_at?'Deleted (recoverable)':(recipe.enabled===false?'Disabled':'Enabled');
            const button=(label,fn)=>{const b=document.createElement('button');b.type='button';b.className='secondary';b.textContent=label;b.addEventListener('click',fn);actions.append(b);};
            button('Edit',async()=>{try{await loadRecipeItemEntries();await loadRecipeSkillEntries();await loadRecipeMaterialCategories();editUniverseRecipe(id);}catch(e){recipeMessage('error','Could not open recipe editor: '+e.message);}});
            if (recipe.deleted_at) button('Restore',()=>mutateUniverseRecipe(id,r=>{r.deleted_at=null;r.enabled=true;}));
            else { button(recipe.enabled===false?'Enable':'Disable',()=>mutateUniverseRecipe(id,r=>{r.enabled=r.enabled===false;})); button('Delete',()=>{if(confirm(`Move recipe “${recipe.label||id}” to Deleted? It can be restored later.`))mutateUniverseRecipe(id,r=>{r.deleted_at=new Date().toISOString();r.enabled=false;});}); }
            tr.append(name,key,state,actions); rows.append(tr);
        });
    }
    async function loadUniverseRecipes() {
        if (!currentUniverseId) { recipeMessage('info','Select a universe in Universe Management to manage its recipes.'); return; }
        // Recipe records are the primary data for this screen. Never make their
        // visibility depend on optional item, skill, or material-category lookups.
        recipeMessage('', 'Loading recipes…');
        try { const data=await recipeRequest('GET'); universeRecipeDocument=data.document; renderUniverseRecipes(); recipeMessage('success',`${Object.keys(universeRecipeDocument.entries||{}).length} recipe(s) loaded for ${currentUniverseName||currentUniverseId}.`); }
        catch(e) { universeRecipeDocument=null; document.getElementById('universeRecipeRows').replaceChildren(); recipeMessage('error','Could not load recipes: '+e.message); }
    }
    async function saveUniverseRecipeDocument() {
        const data=await recipeRequest('POST',{universe_id:currentUniverseId,expected_revision:universeRecipeDocument.revision,entries:universeRecipeDocument.entries});
        universeRecipeDocument=data.document; renderUniverseRecipes(); return data.document;
    }
    function populateRecipeEditor(recipe) {
        document.getElementById('recipeInputRows').replaceChildren(); document.getElementById('recipeOutputRows').replaceChildren();
        normalizeRecipeInputs(recipe.inputs).forEach(row=>addRecipeComponentRow('recipeInputRows','input',row));
        normalizeRecipeOutputs(recipe).forEach(row=>addRecipeComponentRow('recipeOutputRows','output',row));
        document.getElementById('recipeSkillRows').replaceChildren();document.getElementById('recipeToolRows').replaceChildren();
        (recipe.required_skills||[]).forEach(v=>addRecipeRequirementRow('recipeSkillRows','skill',v));(recipe.required_tools||[]).forEach(v=>addRecipeRequirementRow('recipeToolRows','tool',v));
        const duration=recipe.crafting_time||{};['Years','Months','Days','Hours','Minutes','Seconds'].forEach(k=>document.getElementById('recipe'+k).value=duration[k.toLowerCase()]||0);document.getElementById('recipeCost').value=recipe.crafting_cost??'';
        if (!document.getElementById('recipeInputRows').children.length) addRecipeComponentRow('recipeInputRows','input');
        if (!document.getElementById('recipeOutputRows').children.length) addRecipeComponentRow('recipeOutputRows','output');
        updateRecipeJsonPreview();
    }
    function editUniverseRecipe(id) {
        const r=universeRecipeDocument.entries[id]; editingRecipeId=id;
        document.getElementById('universeRecipeId').value=id; document.getElementById('universeRecipeId').disabled=true;
        document.getElementById('universeRecipeLabel').value=r.label||''; document.getElementById('universeRecipeDescription').value=r.description||'';
        document.getElementById('universeRecipeEditorTitle').textContent='Edit recipe: '+id;
        populateRecipeEditor(r);
    }
    function clearUniverseRecipeEditor() {
        editingRecipeId=''; ['universeRecipeId','universeRecipeLabel','universeRecipeDescription'].forEach(id=>document.getElementById(id).value='');
        document.getElementById('universeRecipeId').disabled=false; document.getElementById('universeRecipeEditorTitle').textContent='Recipe editor';
        populateRecipeEditor({inputs:[],outputs:[]});
    }
    async function mutateUniverseRecipe(id, mutate) { try { mutate(universeRecipeDocument.entries[id]); await saveUniverseRecipeDocument(); recipeMessage('success','Recipe state saved.'); } catch(e) { recipeMessage('error','Recipe change failed: '+e.message); await loadUniverseRecipes(); } }
    document.getElementById('recipeReloadButton').addEventListener('click',loadUniverseRecipes);
    document.getElementById('recipeNewButton').addEventListener('click',async()=>{try{await loadRecipeItemEntries();await loadRecipeSkillEntries();await loadRecipeMaterialCategories();clearUniverseRecipeEditor();}catch(e){recipeMessage('error','Could not open recipe editor: '+e.message);}});
    document.getElementById('recipeCancelButton').addEventListener('click',clearUniverseRecipeEditor);
    document.getElementById('recipeAddInputButton').addEventListener('click',()=>addRecipeComponentRow('recipeInputRows','input'));
    document.getElementById('recipeAddOutputButton').addEventListener('click',()=>addRecipeComponentRow('recipeOutputRows','output'));
    document.getElementById('recipeAddSkillButton').addEventListener('click',async()=>{try{await loadRecipeSkillEntries();addRecipeRequirementRow('recipeSkillRows','skill');}catch(e){recipeMessage('error',e.message);}});
    document.getElementById('recipeAddToolButton').addEventListener('click',async()=>{try{await loadRecipeItemEntries();addRecipeRequirementRow('recipeToolRows','tool');}catch(e){recipeMessage('error',e.message);}});
    ['recipeYears','recipeMonths','recipeDays','recipeHours','recipeMinutes','recipeSeconds','recipeCost'].forEach(id=>document.getElementById(id).addEventListener('input',updateRecipeJsonPreview));
    ['universeRecipeId','universeRecipeLabel','universeRecipeDescription'].forEach(id=>document.getElementById(id).addEventListener('input',updateRecipeJsonPreview));
    document.getElementById('recipeCopyJsonButton').addEventListener('click',async()=>{
        try { await navigator.clipboard.writeText(document.getElementById('universeRecipeJsonPreview').textContent); recipeMessage('success','Generated recipe JSON copied to clipboard.'); }
        catch (_) { recipeMessage('error','Clipboard access is unavailable. You can still select and copy the JSON preview.'); }
    });
    document.getElementById('recipeSaveButton').addEventListener('click',async()=>{
        try {
            if(!currentUniverseId||!universeRecipeDocument) throw new Error('Select and load a managed universe first.');
            const id=document.getElementById('universeRecipeId').value.trim();
            if(!/^[A-Za-z0-9_-]{2,64}$/.test(id)) throw new Error('Recipe ID must be 2–64 letters, numbers, underscores or hyphens.');
            const form=currentRecipeFormData();
            if(!form.inputs.length || !form.outputs.length) throw new Error('Add at least one input row and one output row.');
            for(const [index,row] of form.inputs.entries()) {
                if(row.material_category_id ? !recipeMaterialCategories[row.material_category_id] : (!row.item_id || !recipeItemEntries[row.item_id])) throw new Error(`Input row ${index+1}: Select an existing item or material category for this ingredient. Technical code: invalid_recipe_input_reference (inputs[${index}]).`);
                if(!Number.isInteger(row.quantity)||row.quantity<1||row.quantity>1000000) throw new Error(`Input row ${index+1} must have a whole-number quantity greater than zero.`);
                if(row.requirements && (!Number.isInteger(row.requirements.minimum_ql)||row.requirements.minimum_ql<1||row.requirements.minimum_ql>100)) throw new Error(`Input row ${index+1} Minimum QL must be a whole number from 1 to 100.`);
            }
            for(const [index,row] of form.outputs.entries()) {
                if(!row.item_id || !recipeItemEntries[row.item_id]) throw new Error(`Output row ${index+1}: Select an existing item for this recipe output. Technical code: invalid_recipe_output_reference (outputs[${index}].item_id).`);
                if(!Number.isInteger(row.quantity)||row.quantity<1||row.quantity>1000000) throw new Error(`Output row ${index+1} must have a whole-number quantity greater than zero.`);
            }
            const old=universeRecipeDocument.entries[id]||{};
            const updatedRecipe={...old,required_skills:form.required_skills,required_tools:form.required_tools,crafting_time:form.crafting_time,crafting_cost:form.crafting_cost,label:document.getElementById('universeRecipeLabel').value.trim(),description:document.getElementById('universeRecipeDescription').value.trim(),inputs:form.inputs,outputs:form.outputs,enabled:old.enabled!==false,deleted_at:old.deleted_at||null};
            delete updatedRecipe.output;
            universeRecipeDocument.entries[id]=updatedRecipe;
            if(!universeRecipeDocument.entries[id].label) throw new Error('Recipe name is required.');
            for(const [i,r] of form.required_skills.entries()){if(!r.skill_id||!recipeSkillEntries[r.skill_id]||!Number.isInteger(r.minimum_level)||r.minimum_level<1||r.minimum_level>100)throw new Error(`Required Skill row ${i+1} is invalid.`);}
            for(const [i,r] of form.required_tools.entries()){if(!r.item_id||!recipeItemEntries[r.item_id]||recipeItemEntries[r.item_id].category!=='tool'||!Number.isInteger(r.quantity)||r.quantity<1)throw new Error(`Required Tool row ${i+1} must reference an existing item classified as a Tool.`);}
            if(form.crafting_cost!==null&&(!Number.isFinite(form.crafting_cost)||form.crafting_cost<0))throw new Error('Crafting Cost must be zero or greater.');
            await saveUniverseRecipeDocument(); clearUniverseRecipeEditor(); recipeMessage('success','Recipe saved to the managed universe.');
        } catch(e) { recipeMessage('error','Recipe was not saved: '+e.message); }
    });
    function updateUniverseDependentTabs() {
        const selected = Boolean(currentUniverseId);
        tabs.forEach(tab => {
            if (!universeRequiredTabs.has(tab.dataset.tab)) return;
            tab.disabled = !selected;
            tab.setAttribute('aria-disabled', selected ? 'false' : 'true');
            tab.title = selected ? '' : 'Select a universe in Universe Management first';
        });
        if (!selected) {
            const activeTab = tabs.find(tab => tab.getAttribute('aria-selected') === 'true');
            if (activeTab && universeRequiredTabs.has(activeTab.dataset.tab)) activateTab('overview');
        }
    }
    function activateTab(name, moveFocus = false) {
        const tab = tabs.find(item => item.dataset.tab === name);
        if (!tab || tab.disabled) return;
        tabs.forEach(item => {
            const active = item === tab;
            item.setAttribute('aria-selected', active ? 'true' : 'false');
            item.tabIndex = active ? 0 : -1;
        });
        panels.forEach(panel => { panel.hidden = panel.dataset.panel !== name; });
        if (sectionLabel) sectionLabel.textContent = sectionNames[name] || name;
        if (moveFocus) tab.focus();
    }
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => { if (tab.disabled) return; activateTab(tab.dataset.tab); if (tab.dataset.tab === 'modules') refreshModuleManager(); if (tab.dataset.tab === 'universe') refreshUniverseListing(); if (tab.dataset.tab === 'characters') refreshCharacters(true); if (tab.dataset.tab === 'discoveries') loadUniverseRecipes(); });
        tab.addEventListener('keydown', event => {
            const available = tabs.filter(item => !item.disabled);
            const currentIndex = available.indexOf(tab);
            if (currentIndex < 0) return;
            let next = null;
            if (event.key === 'ArrowRight' || event.key === 'ArrowDown') next = (currentIndex + 1) % available.length;
            else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') next = (currentIndex - 1 + available.length) % available.length;
            else if (event.key === 'Home') next = 0;
            else if (event.key === 'End') next = available.length - 1;
            if (next !== null) { event.preventDefault(); activateTab(available[next].dataset.tab, true); }
        });
    });
    const playerAccountsRows = document.getElementById('playerAccountsRows');
    const playerAccountsStatus = document.getElementById('playerAccountsStatus');
    const playerAccountSearch = document.getElementById('playerAccountSearch');
    let playerAccountPage = 1, playerAccountTotalPages = 1;
    async function playerAccountsRequest(action, extra = {}) {
        const response = await fetch('api/player-accounts-admin.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ action, ...extra }), cache: 'no-store' });
        const data = await response.json();
        if (!response.ok || !data.ok) throw new Error(data.error?.message || 'Account management request failed.');
        return data;
    }
    async function refreshPlayerAccounts(resetPage = false) {
        if (resetPage) playerAccountPage = 1;
        playerAccountsStatus.className = 'status'; playerAccountsStatus.textContent = 'Loading accounts…';
        try {
            const data = await playerAccountsRequest('list', { search: playerAccountSearch.value.trim(), page: playerAccountPage, per_page: 50 });
            playerAccountsRows.replaceChildren();
            if (!data.accounts.length) { const tr=document.createElement('tr'); const td=document.createElement('td'); td.colSpan=4; td.textContent='No matching accounts found. Account listing does not create records.'; tr.append(td); playerAccountsRows.append(tr); }
            data.accounts.forEach(account => {
                const tr=document.createElement('tr'), emailCell=document.createElement('td'), typeCell=document.createElement('td'), statusCell=document.createElement('td'), createdCell=document.createElement('td'), link=document.createElement('a');
                link.href='admin/player-account.php?id='+encodeURIComponent(account.id); link.textContent=account.email || '(no email)'; link.style.fontWeight='700';
                emailCell.append(link); typeCell.textContent=account.account_type || 'player'; statusCell.textContent=account.status || 'active'; statusCell.className='account-status account-status-'+(account.status || 'active');
                const parsedDate=account.created_at ? new Date(account.created_at) : null; createdCell.textContent=parsedDate && !Number.isNaN(parsedDate.getTime()) ? parsedDate.toLocaleString() : '—'; tr.append(emailCell,typeCell,statusCell,createdCell); playerAccountsRows.append(tr);
            });
            playerAccountTotalPages = data.pagination.total_pages || 1;
            document.getElementById('playerAccountsPageInfo').textContent = `${data.pagination.total} account(s) · Page ${data.pagination.page} of ${data.pagination.total_pages}`;
            document.getElementById('playerAccountsPrevious').disabled = data.pagination.page <= 1;
            document.getElementById('playerAccountsNext').disabled = data.pagination.page >= data.pagination.total_pages;
            playerAccountsStatus.className = 'status success'; playerAccountsStatus.textContent = data.pagination.total === 0 ? 'No accounts found. Listing did not modify account storage.' : `Showing ${data.accounts.length} account(s)${playerAccountSearch.value.trim() ? ' matching your search' : ''}. Select an email to manage that account.`;
        } catch (e) { playerAccountsStatus.className = 'status error'; playerAccountsStatus.textContent = e.message; }
    }
    document.getElementById('refreshPlayerAccountsButton')?.addEventListener('click', () => refreshPlayerAccounts());
    document.getElementById('searchPlayerAccountsButton')?.addEventListener('click', () => refreshPlayerAccounts(true));
    playerAccountSearch?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); refreshPlayerAccounts(true); } });
    document.getElementById('playerAccountsPrevious')?.addEventListener('click', () => { if (playerAccountPage > 1) { playerAccountPage--; refreshPlayerAccounts(); } });
    document.getElementById('playerAccountsNext')?.addEventListener('click', () => { if (playerAccountPage < playerAccountTotalPages) { playerAccountPage++; refreshPlayerAccounts(); } });
    document.getElementById('ensureTestAccountButton')?.addEventListener('click', async () => {
        if (!confirm('Create the CORE test account or reset its password to the displayed development credential?')) return;
        playerAccountsStatus.className='status'; playerAccountsStatus.textContent='Preparing test account…';
        try { const data=await playerAccountsRequest('ensure-test-account'); playerAccountsStatus.className='status success'; playerAccountsStatus.textContent=data.message; playerAccountSearch.value=''; await refreshPlayerAccounts(true); }
        catch(e) { playerAccountsStatus.className='status error'; playerAccountsStatus.textContent=e.message; }
    });
    activateTab('overview');
    const output = document.getElementById('output');
    const healthStatus = document.getElementById('healthStatus');
    const universeStatus = document.getElementById('universeStatus');
    const seedInput = document.getElementById('seed');
    let currentUniverseBaseline = null;
    let currentUniverseState = null;
    let currentUniverseName = '';
    let currentUniverseLifecycle = { enabled: true, locked: false, revision: 0 };
    let universeListPage = 1;
    let universeListTotalPages = 1;
    let universeListTotal = 0;
    const revealedUniverseShareCodes = new Map();
    updateUniverseDependentTabs();
    let currentModuleConfiguration = null;
    let currentModulePreview = null;
    let stagedEnabledModules = [];
    let currentNavigation = null;
    const activityLog = document.getElementById('activityLog');
    let loadedCharacters = [];
    let characterAdminPage = 1;
    let characterAdminTotalPages = 1;
    let characterAdminTotal = 0;
    let characterAdminLocationOptions = null;
    let characterAdminEditing = null;
    let adminInventoryCatalog = [];
    let adminInventoryRecord = null;
    let gameContent = { items: {}, recipes: {}, discoveries: {}, ship_modules: {} };
    async function loadGameContent() {
        const craftSelect = document.getElementById('craftRecipe');
        const moduleSelect = document.getElementById('fitModule');
        try {
            const response = await fetch('api/content.php', { headers: { 'Accept': 'application/json' } });
            const data = await response.json();
            if (!response.ok || !data.ok || !data.content) throw new Error(data.error?.message || 'Content catalog request failed.');
            for (const name of ['items', 'recipes', 'discoveries', 'ship_modules']) gameContent[name] = data.content[name]?.entries || {};
            const fill = (select, entries, describe) => {
                const previous = select.value; select.replaceChildren();
                for (const [id, definition] of Object.entries(entries)) select.add(new Option(describe(id, definition), id));
                if (previous && entries[previous]) select.value = previous;
                if (!select.options.length) select.add(new Option('No definitions configured', ''));
            };
            const itemLabel = id => gameContent.items[id]?.label || id.replaceAll('_', ' ');
            const requirements = inputs => Object.entries(inputs || {}).map(([id, amount]) => `${amount} ${itemLabel(id)}`).join(' + ');
            fill(craftSelect, gameContent.recipes, (id, recipe) => `${recipe.label || id} — ${requirements(recipe.inputs)} → ${(recipe.output?.quantity ?? 0)} ${itemLabel(recipe.output?.resource || '')}`);
            fill(moduleSelect, gameContent.ship_modules, (id, module) => `${module.label || id} — ${requirements(module.inputs)}`);
            document.getElementById('craftButton').disabled = !craftSelect.value || !document.getElementById('characterSelect').value;
            document.getElementById('fitModuleButton').disabled = !moduleSelect.value || !document.getElementById('characterSelect').value;
            logActivity('info', 'Game content loaded', `${Object.keys(gameContent.items).length} items, ${Object.keys(gameContent.recipes).length} recipes, ${Object.keys(gameContent.discoveries).length} discovery types, ${Object.keys(gameContent.ship_modules).length} ship modules from JSON.`);
        } catch (error) {
            craftSelect.replaceChildren(new Option('Content catalog unavailable', ''));
            moduleSelect.replaceChildren(new Option('Content catalog unavailable', ''));
            document.getElementById('craftButton').disabled = true; document.getElementById('fitModuleButton').disabled = true;
            document.getElementById('craftStatus').textContent = 'Game content JSON could not be loaded: ' + error.message;
            document.getElementById('fitModuleStatus').textContent = 'Game content JSON could not be loaded: ' + error.message;
            logActivity('error', 'Game content loading failed', error.stack || error.message);
        }
    }
    loadGameContent();

    const contentCatalogSelect = document.getElementById('contentCatalogSelect');
    const contentJsonEditor = document.getElementById('contentJsonEditor');
    const contentManagementStatus = document.getElementById('contentManagementStatus');
    const contentManagementOutput = document.getElementById('contentManagementOutput');
    const contentEntrySelect = document.getElementById('contentEntrySelect');
    const contentEntryForm = document.getElementById('contentEntryForm');
    let contentRevisions = { items: 1, recipes: 1, discoveries: 1, ship_modules: 1 };
    let loadedContentDocuments = {};
    let contentDraftDocuments = {};
    let contentDraftDirty = { items:false, recipes:false, discoveries:false, ship_modules:false };
    let editingNewContentEntry = false;
    let contentPage = 1;
    const contentPageSize = 50;
    const contentCatalogLabels = { items: 'Items & resources', recipes: 'Crafting recipes', discoveries: 'Discoveries & rewards', ship_modules: 'Ship modules' };
    const contentEntryLabels = { items: 'item', recipes: 'recipe', discoveries: 'discovery', ship_modules: 'ship module' };
    function cloneContent(value) { return JSON.parse(JSON.stringify(value)); }
    function escContent(value) { return String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch])); }

    function setModuleManagerStatus(message, kind = '') {
        const status = document.getElementById('moduleManagerStatus');
        if (!status) return;
        status.className = 'status' + (kind ? ' ' + kind : '');
        status.textContent = message;
    }
    async function moduleManagerRequest(url, options = {}) {
        const response = await fetch(url, {
            cache: 'no-store',
            ...options,
            headers: { 'Accept': 'application/json', ...(options.headers || {}) }
        });
        const responseText = await response.text();
        let data;
        try {
            data = JSON.parse(responseText);
        } catch (parseError) {
            const contentType = response.headers.get('content-type') || 'unknown content type';
            const preview = responseText.replace(/\s+/g, ' ').slice(0, 140);
            throw new Error(`Module endpoint returned non-JSON data (HTTP ${response.status}, ${contentType}). ${preview}`);
        }
        if (!response.ok || !data.ok) throw new Error(data.error?.message || `Module management request failed (HTTP ${response.status}).`);
        return data;
    }
    function moduleStageFromConfiguration(configuration) {
        stagedEnabledModules = Array.isArray(configuration?.enabled_modules) ? [...configuration.enabled_modules] : [];
    }
    function moduleDependencyLabels(ids) {
        return (ids || []).map(id => ({
            'core.runtime':'CORE Runtime', 'core.universe':'Universe Generation', 'core.characters':'Character Identity',
            'core.content':'Content Catalog & Definitions', 'core.data-management':'Saved Data Management',
            'core.skills':'Skills', 'core.mining':'Planetary Surveying & Hand Mining', 'core.crafting':'Crafting & Manufacturing',
            'core.trading':'Trading & Economy', 'core.space_mining':'Space & Asteroid Mining'
        }[id] || id)).join(', ') || 'None';
    }
    function renderModuleManager(configuration) {
        currentModuleConfiguration = configuration;
        moduleStageFromConfiguration(configuration);
        currentModulePreview = null;
        document.getElementById('moduleManagerUniverse').textContent = 'Universe: ' + configuration.universe_id;
        document.getElementById('moduleManagerRevision').textContent = 'Module configuration revision ' + configuration.revision + ' · activation settings are saved separately for each universe.';
        const host = document.getElementById('moduleManagerList');
        host.innerHTML = (configuration.modules || []).map(module => {
            const stateLabel = module.status === 'planned' ? 'Planned' : (module.required ? 'Essential' : (module.enabled ? 'Enabled' : 'Disabled'));
            const control = module.toggleable
                ? `<label class="module-manager-toggle"><input type="checkbox" data-module-toggle="${escContent(module.id)}" ${module.enabled ? 'checked' : ''}><span>${module.enabled ? 'Enabled' : 'Disabled'}</span></label>`
                : `<span class="module-manager-state ${escContent(module.status)}">${escContent(stateLabel)}</span>`;
            const features = (module.features || []).map(feature => `<li>${escContent(feature)}</li>`).join('');
            const version = module.installed ? `Version ${escContent(module.version || '—')}` : 'Not installed';
            return `<article class="module-manager-card ${module.enabled ? 'is-enabled' : ''} ${module.installed ? '' : 'is-planned'}">
                <div class="module-manager-card-heading"><div><h3>${escContent(module.label)}</h3><span class="module-manager-id">${escContent(module.id)} · ${version}</span></div>${control}</div>
                <p>${escContent(module.description)}</p>
                <div class="module-manager-meta"><strong>Dependencies:</strong> ${escContent(moduleDependencyLabels(module.dependencies))}</div>
                <ul>${features}</ul>
            </article>`;
        }).join('');
        host.querySelectorAll('[data-module-toggle]').forEach(input => input.addEventListener('change', () => {
            stagedEnabledModules = Array.from(host.querySelectorAll('[data-module-toggle]:checked')).map(control => control.dataset.moduleToggle);
            currentModulePreview = null;
            document.getElementById('moduleManagerPreview').textContent = 'Staged changes have not been previewed. Preview before applying.';
            document.getElementById('applyModuleChangesButton').disabled = true;
            document.getElementById('discardModuleChangesButton').disabled = false;
            document.getElementById('previewModuleChangesButton').disabled = false;
            const card = input.closest('.module-manager-card');
            const label = card?.querySelector('.module-manager-toggle span');
            if (label) label.textContent = input.checked ? 'Enabled' : 'Disabled';
            setModuleManagerStatus('Module selections changed. Review their dependency effects before applying.', 'info');
        }));
        document.getElementById('previewModuleChangesButton').disabled = !currentUniverseId;
        document.getElementById('applyModuleChangesButton').disabled = true;
        document.getElementById('discardModuleChangesButton').disabled = true;
        document.getElementById('moduleManagerPreview').textContent = 'No changes previewed.';
    }
    async function refreshModuleManager() {
        if (!currentUniverseId) {
            currentModuleConfiguration = null; currentModulePreview = null; stagedEnabledModules = [];
            document.getElementById('moduleManagerUniverse').textContent = 'No universe selected';
            document.getElementById('moduleManagerRevision').textContent = 'Load a universe to view its module configuration.';
            document.getElementById('moduleManagerList').innerHTML = '<p class="module-manager-empty">Create or load a universe first. Module settings are stored independently for each universe.</p>';
            document.getElementById('previewModuleChangesButton').disabled = true;
            document.getElementById('applyModuleChangesButton').disabled = true;
            document.getElementById('discardModuleChangesButton').disabled = true;
            setModuleManagerStatus('Create or load a universe before managing its gameplay modules.');
            return;
        }
        setModuleManagerStatus('Loading module configuration…');
        try {
            const data = await moduleManagerRequest('api/universe-modules.php?universe_id=' + encodeURIComponent(currentUniverseId));
            renderModuleManager(data.configuration);
            setModuleManagerStatus('Loaded installed and planned modules. Current gameplay data is preserved.', 'success');
        } catch (error) {
            setModuleManagerStatus('Module configuration could not be loaded: ' + error.message, 'error');
            logActivity('error', 'Module configuration load failed', error.stack || error.message);
        }
    }
    async function previewModuleManagerChanges() {
        if (!currentUniverseId || !currentModuleConfiguration) return;
        const button = document.getElementById('previewModuleChangesButton');
        button.disabled = true; setModuleManagerStatus('Calculating dependencies and impact…');
        try {
            const data = await moduleManagerRequest('api/universe-modules-preview.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ universe_id: currentUniverseId, enabled_modules: stagedEnabledModules })
            });
            currentModulePreview = data.preview;
            const preview = currentModulePreview;
            const changes = preview.changes.length
                ? preview.changes.map(change => `<li><strong>${escContent(change.label)}</strong>: ${escContent(change.from)} → <strong>${escContent(change.to)}</strong></li>`).join('')
                : '<li>No activation changes are required.</li>';
            const adjustments = preview.dependency_adjustments.length
                ? `<h4>Dependency adjustments</h4><ul>${preview.dependency_adjustments.map(item => `<li>${escContent(item)}</li>`).join('')}</ul>` : '';
            const impact = preview.impact.map(item => `<li>${escContent(item)}</li>`).join('');
            document.getElementById('moduleManagerPreview').innerHTML = `<div class="module-preview-summary"><strong>${preview.executable ? 'Review these changes before applying' : 'No changes to apply'}</strong><span>Universe ${escContent(preview.universe_id)} · current revision ${preview.expected_revision}</span></div><h4>Activation changes</h4><ul>${changes}</ul>${adjustments}<h4>Gameplay impact</h4><ul>${impact}</ul><p class="field-help">Data preservation: ${preview.data_preserved ? 'confirmed — no saved module data will be deleted.' : 'not confirmed.'}</p>`;
            document.getElementById('applyModuleChangesButton').disabled = !preview.executable;
            document.getElementById('discardModuleChangesButton').disabled = false;
            setModuleManagerStatus(preview.executable ? 'Impact preview ready. Applying requires a separate confirmation.' : 'Configuration already matches the requested state.', preview.executable ? 'success' : 'info');
        } catch (error) {
            currentModulePreview = null;
            document.getElementById('moduleManagerPreview').textContent = 'Preview failed: ' + error.message;
            document.getElementById('applyModuleChangesButton').disabled = true;
            setModuleManagerStatus('Module impact preview failed: ' + error.message, 'error');
        } finally { button.disabled = !currentUniverseId; }
    }
    async function applyModuleManagerChanges() {
        const preview = currentModulePreview;
        if (!preview?.executable || !currentUniverseId) return;
        const summary = preview.changes.map(change => `${change.label}: ${change.from} to ${change.to}`).join('\n');
        if (!window.confirm('Apply these gameplay module changes to this universe?\n\n' + summary + '\n\nExisting character and gameplay data will be retained.')) return;
        const button = document.getElementById('applyModuleChangesButton'); button.disabled = true;
        setModuleManagerStatus('Saving universe module configuration…');
        try {
            const data = await moduleManagerRequest('api/universe-modules-apply.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ universe_id: currentUniverseId, enabled_modules: preview.enabled_modules_after, expected_revision: preview.expected_revision, preview_hash: preview.preview_hash })
            });
            currentModulePreview = null;
            renderModuleManager(data.result.configuration);
            setModuleManagerStatus(data.result.changed ? 'Module configuration saved. ' + data.result.configuration.enabled_modules.length + ' optional gameplay module(s) enabled for this universe.' : 'No changes were necessary.', 'success');
            logActivity('warning', 'Universe gameplay modules updated', currentUniverseId + ': ' + JSON.stringify(data.result.changes));
        } catch (error) {
            currentModulePreview = null;
            setModuleManagerStatus('Module configuration was not applied: ' + error.message + '. Refresh and preview again before retrying.', 'error');
            document.getElementById('moduleManagerPreview').textContent = 'The previous preview is no longer valid. Refresh the module configuration and generate a new preview.';
            logActivity('error', 'Module configuration apply failed', error.stack || error.message);
            await refreshModuleManager();
        } finally { button.disabled = !currentModulePreview?.executable; }
    }
    function discardModuleManagerChanges() {
        if (currentModuleConfiguration) renderModuleManager(currentModuleConfiguration);
        else refreshModuleManager();
        setModuleManagerStatus('Staged module changes discarded. Saved configuration is unchanged.', 'info');
    }
    document.getElementById('refreshModuleManagerButton')?.addEventListener('click', refreshModuleManager);
    document.getElementById('previewModuleChangesButton')?.addEventListener('click', previewModuleManagerChanges);
    document.getElementById('applyModuleChangesButton')?.addEventListener('click', applyModuleManagerChanges);
    document.getElementById('discardModuleChangesButton')?.addEventListener('click', discardModuleManagerChanges);
    function currentContentDocument() { return contentDraftDocuments[contentCatalogSelect.value]; }
    function selectedContentDocument() {
        if (document.getElementById('contentAdvancedDetails').open) {
            try { const parsed = JSON.parse(contentJsonEditor.value); if (!parsed || Array.isArray(parsed) || typeof parsed !== 'object') throw new Error('The catalog must be a JSON object.'); return parsed; }
            catch (error) { throw new Error('JSON parse error: ' + error.message); }
        }
        const doc = currentContentDocument();
        if (!doc) throw new Error('Load a content catalog first.');
        return cloneContent(doc);
    }
    async function contentApiRequest(endpoint, body) {
        const response = await fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(body) });
        const data = await response.json();
        contentManagementOutput.textContent = JSON.stringify(data, null, 2);
        if (!response.ok || !data.ok) throw new Error(data.error?.message || 'Content API request failed.');
        return data;
    }
    function contentInput(label, name, value, type='text', attrs='') {
        return `<div class="content-field"><label for="entryField_${name}">${escContent(label)}</label><input id="entryField_${name}" data-field="${escContent(name)}" type="${type}" value="${escContent(value)}" ${attrs}></div>`;
    }
    function contentTextarea(label, name, value) {
        return `<div class="content-field"><label for="entryField_${name}">${escContent(label)}</label><textarea id="entryField_${name}" data-field="${escContent(name)}">${escContent(value)}</textarea></div>`;
    }
    function itemOptions(selected='') {
        const items = contentDraftDocuments.items?.entries || {};
        const options = Object.entries(items).map(([id, item]) => `<option value="${escContent(id)}" ${id===selected?'selected':''}>${escContent(item.label || id)} (${escContent(id)})</option>`).join('');
        return `<option value="">Choose item…</option>${options}`;
    }
    function materialCategoryOptions(selected='') { const categories=materialCategoryDocument?.entries||{}; return '<option value="">No material category</option>'+Object.entries(categories).map(([id,c])=>`<option value="${escContent(id)}" ${id===selected?'selected':''}>${escContent(c.label||id)}</option>`).join(''); }
    function itemCategoryOptions(selected='') {
        const categories = contentDraftDocuments.item_categories?.entries || {};
        return `<option value="">Choose category…</option>` + Object.entries(categories).map(([id, category]) => `<option value="${escContent(id)}" ${id===selected?'selected':''}>${escContent(category.label || id)} (${escContent(id)})</option>`).join('');
    }
    function quantityRows(inputs={}) {
        const rows = Object.entries(inputs);
        return `<div class="content-field"><label>Required items and quantities</label><div id="contentQuantityRows">${rows.map(([id,qty]) => quantityRow(id,qty)).join('')}</div><button type="button" class="secondary" id="contentAddQuantityButton">+ Add required item</button></div>`;
    }
    function quantityRow(id='', qty=1) {
        return `<div class="content-input-row"><div><label>Item</label><select data-quantity-item>${itemOptions(id)}</select></div><div><label>Quantity</label><input data-quantity-value type="number" min="1" max="1000000" step="1" value="${escContent(qty)}"></div><button type="button" class="secondary" data-remove-quantity aria-label="Remove required item">Remove</button></div>`;
    }
    function bindQuantityRows() {
        document.getElementById('contentAddQuantityButton')?.addEventListener('click', () => {
            document.getElementById('contentQuantityRows').insertAdjacentHTML('beforeend', quantityRow('',1));
            bindRemoveQuantityButtons();
        });
        bindRemoveQuantityButtons();
    }
    function bindRemoveQuantityButtons() {
        document.querySelectorAll('[data-remove-quantity]').forEach(button => { if (button.dataset.bound) return; button.dataset.bound='1'; button.addEventListener('click', () => button.closest('.content-input-row')?.remove()); });
    }
    function renderCharacteristicFields(categoryId, currentValues={}) {
        if (!categoryId) return '<section class="content-characteristics"><h4>Characteristics</h4><p class="field-help">Choose an item category to see its defined characteristics.</p></section>';
        const schema = contentDraftDocuments.item_characteristics?.categories?.[categoryId]?.fields || {};
        const fields = Object.entries(schema);
        if (!fields.length) return '<section class="content-characteristics"><h4>Characteristics</h4><p class="field-help">No characteristics are defined for this category yet. Definitions live in config/content/item-characteristics.json.</p></section>';
        let html = '<section class="content-characteristics"><h4>Characteristics</h4><p class="field-help">These values are descriptive metadata only; they do not alter gameplay mechanics yet.</p><div class="content-field-grid">';
        for (const [fieldId, field] of fields) {
            const value = Object.prototype.hasOwnProperty.call(currentValues, fieldId) ? currentValues[fieldId] : field.default;
            const required = field.required ? 'required' : '';
            const label = `${field.label || fieldId}${field.unit ? ' ('+field.unit+')' : ''}`;
            if (field.type === 'enum') {
                const options = Object.entries(field.options || {}).map(([optionId, optionLabel]) => `<option value="${escContent(optionId)}" ${optionId===value?'selected':''}>${escContent(optionLabel)}</option>`).join('');
                html += `<div class="content-field"><label for="entryCharacteristic_${escContent(fieldId)}">${escContent(label)}</label><select id="entryCharacteristic_${escContent(fieldId)}" data-characteristic="${escContent(fieldId)}" data-characteristic-type="enum" ${required}><option value="">Choose…</option>${options}</select>${field.description?`<p class="field-help">${escContent(field.description)}</p>`:''}</div>`;
            } else if (field.type === 'boolean') {
                html += `<div class="content-field"><label><input type="checkbox" data-characteristic="${escContent(fieldId)}" data-characteristic-type="boolean" ${value?'checked':''} style="width:auto;min-height:0"> ${escContent(label)}</label>${field.description?`<p class="field-help">${escContent(field.description)}</p>`:''}</div>`;
            } else {
                const type = field.type === 'integer' || field.type === 'number' ? 'number' : 'text';
                const step = field.type === 'integer' ? '1' : (field.type === 'number' ? 'any' : '');
                const attrs = `${required} ${field.min !== undefined ? `min="${escContent(field.min)}"` : ''} ${field.max !== undefined ? `max="${escContent(field.max)}"` : ''} ${field.max_length !== undefined ? `maxlength="${escContent(field.max_length)}"` : ''} ${field.min_length !== undefined ? `minlength="${escContent(field.min_length)}"` : ''} ${step ? `step="${step}"` : ''}`;
                html += `<div class="content-field"><label for="entryCharacteristic_${escContent(fieldId)}">${escContent(label)}</label><input id="entryCharacteristic_${escContent(fieldId)}" type="${type}" data-characteristic="${escContent(fieldId)}" data-characteristic-type="${escContent(field.type)}" value="${escContent(value ?? '')}" ${attrs}>${field.description?`<p class="field-help">${escContent(field.description)}</p>`:''}</div>`;
            }
        }
        return html + '</div></section>';
    }
    function readCharacteristicValues() {
        const values = {};
        document.querySelectorAll('[data-characteristic]').forEach(control => {
            const key = control.dataset.characteristic;
            const type = control.dataset.characteristicType;
            if (type === 'boolean') { values[key] = !!control.checked; return; }
            const raw = control.value;
            if (raw === '') {
                if (control.required) throw new Error(`Characteristic ${key} is required.`);
                return;
            }
            if (type === 'text') {
                const minLength = Number(control.getAttribute('minlength') || 0);
                const maxLength = Number(control.getAttribute('maxlength') || 500);
                if (raw.trim() === '' && control.required) throw new Error(`Characteristic ${key} is required.`);
                if (raw.length < minLength || raw.length > maxLength) throw new Error(`Characteristic ${key} must contain ${minLength}–${maxLength} characters.`);
                values[key] = raw;
            } else if (type === 'integer') {
                if (!Number.isSafeInteger(Number(raw))) throw new Error(`Characteristic ${key} must be a whole number.`);
                values[key] = Number(raw);
            } else if (type === 'number') {
                if (!Number.isFinite(Number(raw))) throw new Error(`Characteristic ${key} must be a number.`);
                values[key] = Number(raw);
            } else values[key] = raw;
        });
        return values;
    }
    function renderContentEntry(id) {
        const catalog = contentCatalogSelect.value;
        const doc = currentContentDocument();
        if (!doc) return;
        editingNewContentEntry = id === '__new__';
        const entry = editingNewContentEntry ? {} : cloneContent(doc.entries?.[id] || {});
        document.getElementById('contentEntryHeading').textContent = editingNewContentEntry ? `Add ${contentEntryLabels[catalog]} · ${currentUniverseName || 'No managed universe'}` : `Edit Content Item · ${entry.label || id} (${id})`;
        let html = '';
        if (editingNewContentEntry) html += contentInput('Stable ID (lowercase letters, numbers, underscores)', 'id', '', 'text', 'pattern="[a-z][a-z0-9_]{1,63}" maxlength="64" required');
        else html += `<p class="field-help">Stable ID: <code>${escContent(id)}</code>. Existing IDs cannot be renamed here.</p>`;
        html += `<div class="content-field-grid">${contentInput('Display name', 'label', entry.label || '')}`;
        if (catalog === 'items') {
            html += `<div class="content-field"><label for="entryField_category">Item Category</label><select id="entryField_category" data-field="category" required>${itemCategoryOptions(entry.category || '')}</select><p class="field-help">Classifies the item as a resource, material, component, or tool.</p></div><div class="content-field"><label for="entryField_material_category_id">Material Category</label><select id="entryField_material_category_id" data-field="material_category_id">${materialCategoryOptions(entry.material_category_id || '')}</select><p class="field-help">Optional grouping used by recipes, such as Stone. Manage these groupings in the Material Categories tab.</p></div>`;
            html += `</div>${contentTextarea('Description', 'description', entry.description || '')}<div class="content-field"><label><input data-field="stackable" type="checkbox" ${entry.stackable ? 'checked':''} style="width:auto;min-height:0"> Stackable inventory item</label></div><h4>Universal Item Properties</h4><p class="field-help">Shared properties for every item. Creation Date is assigned automatically when first saved.</p><div class="content-field-grid">${contentInput('Tech Level (TL)','tl',entry.tl ?? '')}${contentInput('Quality Level (QL)','ql',entry.ql ?? '')}${contentInput('Cost','cost',entry.cost ?? '')}${contentInput('Weight','weight',entry.weight ?? '')}${contentInput('Durability','durability',entry.durability ?? '')}${contentInput('Creator','creator',entry.creator ?? '')}${contentInput('Owner','owner',entry.owner ?? '')}${contentInput('Creation Date','created_at',entry.created_at || 'Assigned automatically','text','readonly')}</div><h4>Images &amp; Models</h4><p class="field-help">Optional assets are attached to this stable item ID. SVG remains vector; GLB remains a binary 3D model.</p><div class="item-asset-grid"><section class="item-asset-card"><h5>SVG Icon</h5><div class="item-asset-preview">${entry.icon_asset ? `<img src="api/content-item-asset.php?item_id=${encodeURIComponent(id)}&amp;kind=icon&amp;v=${encodeURIComponent(entry.icon_asset)}" alt="${escContent(entry.label||id)} icon preview">` : '<span>No icon uploaded</span>'}</div><p class="field-help">${entry.icon_asset ? escContent(entry.icon_asset.split('/').pop()) : 'PNG and embedded raster images are not accepted.'}</p><input type="file" id="itemIconUpload" accept="image/svg+xml,.svg" ${editingNewContentEntry?'disabled':''}><div class="actions"><button type="button" class="secondary" id="itemIconUploadButton" ${editingNewContentEntry?'disabled':''}>Upload / Replace SVG</button><button type="button" class="secondary" id="itemIconRemoveButton" ${!entry.icon_asset?'disabled':''}>Remove</button></div></section><section class="item-asset-card"><h5>GLB 3D Model</h5><div class="item-asset-preview item-model-preview">${entry.model_asset ? '<span>3D model attached</span>' : '<span>No model uploaded</span>'}</div><p class="field-help">${entry.model_asset ? escContent(entry.model_asset.split('/').pop()) : 'Self-contained glTF 2.0 binary model; external resources are rejected.'}</p><input type="file" id="itemModelUpload" accept="model/gltf-binary,.glb" ${editingNewContentEntry?'disabled':''}><div class="actions"><button type="button" class="secondary" id="itemModelUploadButton" ${editingNewContentEntry?'disabled':''}>Upload / Replace GLB</button><button type="button" class="secondary" id="itemModelRemoveButton" ${!entry.model_asset?'disabled':''}>Remove</button></div></section></div>${renderCharacteristicFields(entry.category || Object.keys(contentDraftDocuments.item_categories?.entries || {})[0] || '', entry.characteristics || {})}`;
        } else if (catalog === 'recipes') {
            html += `</div>${contentTextarea('Description', 'description', entry.description || '')}${quantityRows(entry.inputs || {})}<div class="content-field-grid"><div class="content-field"><label for="entryField_output_resource">Output item</label><select id="entryField_output_resource" data-field="output_resource">${itemOptions(entry.output?.resource || '')}</select></div>${contentInput('Output quantity', 'output_quantity', entry.output?.quantity ?? 1, 'number', 'min="1" max="1000000" step="1"')}</div>`;
        } else if (catalog === 'discoveries') {
            html += `</div>${contentTextarea('Signal description', 'description', entry.description || '')}${contentTextarea('Investigation outcome text', 'outcome', entry.outcome || '')}<div class="content-reward-grid"><div class="content-field"><label for="entryField_reward_resource">Reward item</label><select id="entryField_reward_resource" data-field="reward_resource">${itemOptions(entry.reward?.resource || '')}</select></div>${contentInput('Minimum reward', 'reward_minimum', entry.reward?.minimum ?? 1, 'number', 'min="1" max="1000000" step="1"')}${contentInput('Maximum reward', 'reward_maximum', entry.reward?.maximum ?? 1, 'number', 'min="1" max="1000000" step="1"')}</div>`;
        } else {
            html += contentInput('Fitting slot', 'slot', entry.slot || 'utility');
            html += `</div>${contentTextarea('Description', 'description', entry.description || '')}${quantityRows(entry.inputs || {})}`;
        }
        contentEntryForm.innerHTML = html;
        if (catalog === 'items') {
            document.getElementById('entryField_category')?.addEventListener('change', event => {
                const currentValues = readCharacteristicValues();
                const host = document.querySelector('.content-characteristics');
                if (host) host.outerHTML = renderCharacteristicFields(event.target.value, currentValues);
            });
        }
        bindQuantityRows();
        if (catalog === 'items' && !editingNewContentEntry) {
            document.getElementById('itemIconUploadButton')?.addEventListener('click',()=>uploadItemAsset(id,'icon'));
            document.getElementById('itemModelUploadButton')?.addEventListener('click',()=>uploadItemAsset(id,'model'));
            document.getElementById('itemIconRemoveButton')?.addEventListener('click',()=>removeItemAsset(id,'icon'));
            document.getElementById('itemModelRemoveButton')?.addEventListener('click',()=>removeItemAsset(id,'model'));
        }
        document.getElementById('contentApplyEntryButton').disabled = false;
        document.getElementById('contentDeleteEntryButton').disabled = editingNewContentEntry;
    }
    async function uploadItemAsset(itemId, kind) {
        try {
            if (contentDraftDirty.items) throw new Error('Save the item changes before uploading an asset.');
            const input=document.getElementById(kind==='icon'?'itemIconUpload':'itemModelUpload');
            const file=input?.files?.[0]; if(!file) throw new Error(`Choose an ${kind==='icon'?'SVG':'GLB'} file first.`);
            const form=new FormData(); form.append('item_id',itemId); form.append('kind',kind); form.append('asset',file);
            contentManagementStatus.className='status info'; contentManagementStatus.textContent=`Validating and uploading ${kind==='icon'?'SVG icon':'GLB model'}…`;
            const response=await fetch('api/content-item-asset-upload.php',{method:'POST',body:form,cache:'no-store'}); const raw=await response.text(); let data; try{data=JSON.parse(raw);}catch{throw new Error(response.status===413?'The server rejected this upload as too large. Check Apache request limits and PHP post_max_size/upload_max_filesize.':`Upload endpoint returned non-JSON data (HTTP ${response.status}). Check PHP/Apache upload limits and server logs.`);}
            if(!response.ok||!data.ok) throw new Error(data.error?.message||`Asset upload failed (HTTP ${response.status}).`);
            await loadContentEditor(); contentEntrySelect.value=itemId; renderContentEntry(itemId);
            contentManagementStatus.className='status success'; contentManagementStatus.textContent=`${kind==='icon'?'SVG icon':'GLB model'} uploaded and attached to ${itemId}. Item catalog revision ${data.asset.revision}.`;
            logActivity('info','Item asset uploaded',`${itemId}: ${data.asset.asset}`);
        } catch(error) {contentManagementStatus.className='status error';contentManagementStatus.textContent='Asset upload failed: '+error.message;logActivity('error','Item asset upload failed',`${itemId}/${kind}: ${error.message}`);}
    }
    async function removeItemAsset(itemId, kind) {
        if(!confirm(`Remove the ${kind==='icon'?'SVG icon':'GLB model'} from ${itemId}?`)) return;
        try {
            if(contentDraftDirty.items) throw new Error('Save the item changes before removing an asset.');
            const data=await contentApiRequest('api/content-item-asset-remove.php',{item_id:itemId,kind});
            await loadContentEditor(); contentEntrySelect.value=itemId; renderContentEntry(itemId);
            contentManagementStatus.className='status success'; contentManagementStatus.textContent=`${kind==='icon'?'SVG icon':'GLB model'} removed from ${itemId}.`;
            logActivity('info','Item asset removed',`${itemId}/${kind}`);
        } catch(error) {contentManagementStatus.className='status error';contentManagementStatus.textContent='Asset removal failed: '+error.message;logActivity('error','Item asset removal failed',`${itemId}/${kind}: ${error.message}`);}
    }
    function refreshContentEntryList(preferredId='') {
        const doc = currentContentDocument();
        const entries = doc?.entries || {};
        const search = (document.getElementById('contentEntrySearch')?.value || '').trim().toLowerCase();
        const all = Object.entries(entries).sort((a,b) => String(a[1]?.label || a[0]).localeCompare(String(b[1]?.label || b[0])));
        const filtered = all.filter(([id,e]) => !search || `${e.label||id} ${id}`.toLowerCase().includes(search));
        const pages = Math.max(1, Math.ceil(filtered.length / contentPageSize)); contentPage = Math.min(contentPage,pages);
        const slice = filtered.slice((contentPage-1)*contentPageSize,contentPage*contentPageSize);
        const tbody = document.getElementById('contentEntryTableBody');
        tbody.replaceChildren();
        if (!slice.length) { const tr=document.createElement('tr'); const td=document.createElement('td'); td.colSpan=4; td.textContent='No matching entries.'; tr.append(td); tbody.append(tr); }
        slice.forEach(([id,e]) => {
            const tr=document.createElement('tr');
            const label=document.createElement('td'); label.textContent=e.label||id;
            const stable=document.createElement('td'); stable.textContent=id;
            const status=document.createElement('td'); status.textContent=e.enabled===false?'Disabled':'Enabled'; status.className=e.enabled===false?'status-disabled':'status-enabled';
            const actions=document.createElement('td'); actions.className='content-row-actions';
            const edit=document.createElement('button'); edit.type='button'; edit.className='secondary'; edit.textContent='Edit'; edit.addEventListener('click',()=>{contentEntrySelect.value=id;renderContentEntry(id);document.getElementById('contentEntryHeading').scrollIntoView({behavior:'smooth',block:'start'});});
            const toggle=document.createElement('button'); toggle.type='button'; toggle.className='secondary'; toggle.textContent=e.enabled===false?'Enable':'Disable'; toggle.addEventListener('click',()=>setContentEntryEnabled(id,e.enabled===false));
            const del=document.createElement('button'); del.type='button'; del.className='secondary'; del.textContent='Delete'; del.addEventListener('click',()=>deleteContentEntry(id));
            actions.append(edit,toggle,del); tr.append(label,stable,status,actions); tbody.append(tr);
        });
        document.getElementById('contentPageSummary').textContent=`Page ${contentPage} of ${pages} · ${filtered.length} entries`;
        document.getElementById('contentPrevPage').disabled=contentPage<=1; document.getElementById('contentNextPage').disabled=contentPage>=pages;
        contentEntrySelect.replaceChildren(); all.forEach(([id,e])=>contentEntrySelect.add(new Option(`${e.label||id} — ${id}`,id)));
        if (preferredId==='__new__') contentEntrySelect.value=''; else if(preferredId&&entries[preferredId]) contentEntrySelect.value=preferredId;
        document.getElementById('contentEntryHelp').textContent=`${all.length} entries in ${contentCatalogLabels[contentCatalogSelect.value]}. Showing ${contentPageSize} per page.`;
    }
    async function persistContentCatalog(message='Entry saved') {
        const catalog=contentCatalogSelect.value;
        const valid=await contentApiRequest('api/content-validate.php',{catalog,document:cloneContent(currentContentDocument())});
        const data=await contentApiRequest('api/content-save.php',{catalog,expected_revision:contentRevisions[catalog],document:cloneContent(currentContentDocument())});
        const saved=cloneContent(currentContentDocument()); saved.revision=data.saved.revision; if(data.saved.updated_at)saved.updated_at=data.saved.updated_at;
        contentRevisions[catalog]=data.saved.revision; contentDraftDocuments[catalog]=saved; contentDraftDirty[catalog]=false;
        contentJsonEditor.value=JSON.stringify(saved,null,2); refreshContentEntryList(contentEntrySelect.value);
        await loadGameContent();
        contentManagementStatus.className='status success'; contentManagementStatus.textContent=`${message}: ${data.saved.entry_count} entries saved (revision ${data.saved.revision}).`;
        return data;
    }
    async function setContentEntryEnabled(id,enabled) {
        const doc=currentContentDocument(); if(!doc?.entries?.[id])return;
        doc.entries[id].enabled=enabled; contentDraftDocuments[contentCatalogSelect.value]=doc;
        try { await persistContentCatalog(`${doc.entries[id].label||id} ${enabled?'enabled':'disabled'}`); }
        catch(e){doc.entries[id].enabled=!enabled;contentManagementStatus.className='status error';contentManagementStatus.textContent='Status change failed: '+e.message;}
    }
    async function executeContentDeletion(id, action) {
        const result=await contentApiRequest('api/content-delete.php',{item_id:id,action});
        logActivity('warning','Content deletion operation',JSON.stringify(result.result));
        contentManagementStatus.className='status success';
        contentManagementStatus.textContent=action==='disable_only'?`Item ${id} disabled.`:`Item ${id} deleted. ${result.result.dependency_count} dependent definitions processed. Backup: ${result.result.backup_directory}`;
        await loadContentEditor();
        contentEntryForm.innerHTML='<p>Choose an entry to edit.</p>';
    }
    async function deleteContentEntry(id) {
        const catalog=contentCatalogSelect.value;
        const doc=currentContentDocument(), entry=doc?.entries?.[id]; if(!entry)return;
        if(catalog!=='items') {
            if(!confirm(`Delete “${entry.label||id}” (${id})?`))return;
            const backup=cloneContent(doc); delete doc.entries[id];
            try { await persistContentCatalog(`${entry.label||id} deleted`); }
            catch(e){contentDraftDocuments[catalog]=backup;refreshContentEntryList(id);contentManagementStatus.className='status error';contentManagementStatus.textContent='Delete failed; no changes were committed: '+e.message;}
            return;
        }
        try {
            contentManagementStatus.className='status info'; contentManagementStatus.textContent='Checking dependencies across CORE…';
            const analysis=await contentApiRequest('api/content-dependencies.php',{item_id:id});
            if(analysis.analysis.scan_errors?.length)throw new Error('Dependency scan incomplete: '+analysis.analysis.scan_errors.join(' | '));
            const refs=analysis.analysis.dependencies||[];
            if(!refs.length) {
                if(!confirm(`Delete “${entry.label||id}” (${id})? No dependencies were found. A backup will be created.`))return;
                await executeContentDeletion(id,'delete_with_dependencies'); return;
            }
            const dialog=document.getElementById('contentDependencyDialog');
            document.getElementById('contentDependencyTitle').textContent=`Dependencies for ${entry.label||id}`;
            document.getElementById('contentDependencyMessage').textContent=`${refs.length} definition(s) reference ${entry.label||id} (${id}). Choose how CORE should handle them.`;
            const list=document.getElementById('contentDependencyList'); list.replaceChildren();
            refs.forEach(ref=>{const article=document.createElement('article');const strong=document.createElement('strong');strong.textContent=`${ref.label||ref.id} (${ref.id})`;const meta=document.createElement('div');meta.textContent=`${ref.type} · ${ref.file} · ${ref.field}${ref.deleted?' · deleted/retained':''}${!ref.enabled?' · disabled':''}`;article.append(strong,meta);list.append(article);});
            const close=()=>{if(dialog.open)dialog.close();};
            document.getElementById('dependencyCancelButton').onclick=close;
            document.getElementById('dependencyDeleteOnlyButton').onclick=async()=>{close();try{await executeContentDeletion(id,'delete_only');}catch(e){contentManagementStatus.className='status error';contentManagementStatus.textContent='Delete Item Only failed: '+e.message;}};
            document.getElementById('dependencyDeleteAllButton').onclick=async()=>{close();if(!confirm(`CLEAN DELETE\n\nDelete ${entry.label||id} and all ${refs.length} directly dependent definitions?\n\nCORE will back up every affected file. This cannot be undone from the Workbench.`))return;try{await executeContentDeletion(id,'delete_with_dependencies');}catch(e){contentManagementStatus.className='status error';contentManagementStatus.textContent='Clean delete failed: '+e.message;}};
            document.getElementById('dependencyDisableButton').onclick=async()=>{close();try{await executeContentDeletion(id,'disable_only');}catch(e){contentManagementStatus.className='status error';contentManagementStatus.textContent='Disable failed: '+e.message;}};
            dialog.showModal();
        } catch(e) {contentManagementStatus.className='status error';contentManagementStatus.textContent='Deletion could not proceed: '+e.message;logActivity('error','Content dependency analysis failed',`${id}: ${e.message}`);}
    }
    function applyContentEntry() {
        const catalog = contentCatalogSelect.value;
        const doc = currentContentDocument();
        if (!doc) throw new Error('Load a content catalog first.');
        const read = name => document.querySelector(`[data-field="${name}"]`);
        const value = name => read(name)?.value ?? '';
        const integer = (name,label) => { const raw=value(name); if (raw.trim()==='' || !Number.isSafeInteger(Number(raw)) || Number(raw)<1 || Number(raw)>1000000) throw new Error(`${label} must be a whole number from 1 to 1,000,000.`); return Number(raw); };
        const idField = read('id');
        const id = editingNewContentEntry ? String(idField?.value || '').trim() : contentEntrySelect.value;
        if (!/^[a-z][a-z0-9_]{1,63}$/.test(id)) throw new Error('Entry ID must start with a lowercase letter and contain 2–64 lowercase letters, numbers, or underscores.');
        if (editingNewContentEntry && Object.prototype.hasOwnProperty.call(doc.entries,id)) throw new Error(`ID “${id}” already exists. Choose a unique ID.`);
        const previousEntry = editingNewContentEntry ? {} : (doc.entries[id] || {});
        const entry = { ...previousEntry, label: String(value('label')).trim(), enabled: previousEntry.enabled !== false };
        if (!entry.label) throw new Error('Display name is required.');
        if (catalog === 'items') {
            entry.category=String(value('category')).trim(); entry.material_category_id=String(value('material_category_id')).trim(); if(!entry.material_category_id)delete entry.material_category_id; entry.description=value('description'); entry.stackable=!!read('stackable')?.checked; entry.characteristics=readCharacteristicValues();
            const numeric = (field,label) => { const raw=value(field).trim(); if(raw==='') return null; const n=Number(raw); if(!Number.isFinite(n)||n<0) throw new Error(`${label} must be a non-negative number.`); return n; };
            entry.tl=numeric('tl','Tech Level'); entry.ql=numeric('ql','Quality Level'); entry.cost=numeric('cost','Cost'); entry.weight=numeric('weight','Weight'); entry.durability=numeric('durability','Durability'); entry.creator=String(value('creator')).trim(); entry.owner=String(value('owner')).trim();
        } else if (catalog === 'recipes') {
            entry.description=value('description'); entry.inputs=collectQuantityRows(); entry.output={resource:value('output_resource'),quantity:integer('output_quantity','Output quantity')};
        } else if (catalog === 'discoveries') {
            entry.description=value('description'); entry.outcome=value('outcome'); entry.reward={resource:value('reward_resource'),minimum:integer('reward_minimum','Minimum reward'),maximum:integer('reward_maximum','Maximum reward')};
        } else {
            entry.slot=String(value('slot')).trim(); entry.description=value('description'); entry.inputs=collectQuantityRows();
        }
        doc.entries[id]=entry;
        contentDraftDocuments[catalog]=doc;
        contentDraftDirty[catalog]=true;
        contentJsonEditor.value=JSON.stringify(doc,null,2);
        refreshContentEntryList(id);
        contentManagementStatus.className='status info';
        contentManagementStatus.textContent=`Entry updated in editor: ${entry.label} (${id}). Save entry to commit it to disk.`;
        logActivity('info','Content entry draft updated',`${catalog}/${id}`);
    }
    function collectQuantityRows() {
        const inputs={};
        document.querySelectorAll('#contentQuantityRows .content-input-row').forEach(row => {
            const id=row.querySelector('[data-quantity-item]')?.value || '';
            const raw=row.querySelector('[data-quantity-value]')?.value || '';
            if (!id) throw new Error('Choose an item for every ingredient row, or remove the empty row.');
            if (!Number.isSafeInteger(Number(raw)) || Number(raw)<1 || Number(raw)>1000000) throw new Error('Ingredient quantities must be whole numbers from 1 to 1,000,000.');
            if (Object.prototype.hasOwnProperty.call(inputs,id)) throw new Error(`Item “${id}” appears more than once. Combine its quantities into one row.`);
            inputs[id]=Number(raw);
        });
        if (!Object.keys(inputs).length) throw new Error('At least one required item is needed.');
        return inputs;
    }
    async function loadContentEditor() {
        const catalog=contentCatalogSelect.value;
        contentManagementStatus.className='status'; contentManagementStatus.textContent=`Loading ${contentCatalogLabels[catalog]}…`;
        try {
            const response=await fetch('api/content.php',{headers:{'Accept':'application/json'},cache:'no-store'});
            const data=await response.json();
            if (!response.ok || !data.ok || !data.content?.[catalog]) throw new Error(data.error?.message || 'Could not load content catalogs.');
            loadedContentDocuments=data.content; contentDraftDocuments=cloneContent(data.content);
            // The primary content catalogs must never depend on optional material-category
            // administration. This endpoint is not part of the current server API; a failed
            // optional lookup previously aborted this routine before the item list rendered.
            // Keep the item editor usable and let the separate category manager report its
            // own availability without blocking the catalog.
            materialCategoryDocument = materialCategoryDocument || {schema_version:1, revision:1, entries:{}};
            contentDraftDirty={ items:false, recipes:false, discoveries:false, ship_modules:false };
            for (const key of Object.keys(contentRevisions)) contentRevisions[key]=Number.isInteger(data.content[key]?.revision)?data.content[key].revision:1;
            for (const key of Object.keys(contentDraftDocuments)) delete contentDraftDocuments[key].catalog;
            contentJsonEditor.value=JSON.stringify(contentDraftDocuments[catalog],null,2);
            refreshContentEntryList();
            contentManagementStatus.className='status success'; contentManagementStatus.textContent=`Loaded ${contentCatalogLabels[catalog]} · revision ${contentRevisions[catalog]} · ${Object.keys(contentDraftDocuments[catalog].entries||{}).length} entries.`;
            logActivity('info','Content catalog loaded',catalog+' revision '+contentRevisions[catalog]);
        } catch(error) { contentManagementStatus.className='status error'; contentManagementStatus.textContent='Load failed: '+error.message; logActivity('error','Content catalog load failed',error.message); }
    }
    async function validateContentDraft() {
        try {
            const catalog=contentCatalogSelect.value;
            if (!document.getElementById('contentAdvancedDetails').open) {
                if (!editingNewContentEntry && contentEntrySelect.value && contentEntrySelect.value !== '__new__') applyContentEntry();
                else if (editingNewContentEntry) applyContentEntry();
            } else {
                const parsed=selectedContentDocument(); contentDraftDocuments[catalog]=parsed; contentDraftDirty[catalog]=true;
            }
            contentManagementStatus.className='status'; contentManagementStatus.textContent='Validating all content references…';
            const data=await contentApiRequest('api/content-validate.php',{catalog,document:selectedContentDocument()});
            contentManagementStatus.className='status success'; contentManagementStatus.textContent=`VALID — ${data.validation.entry_count} entries; all cross-catalog references passed.`;
            logActivity('info','Content draft validated',catalog+': '+data.validation.entry_count+' entries');
            return true;
        } catch(error) { contentManagementStatus.className='status error'; contentManagementStatus.textContent='Validation failed: '+error.message; logActivity('error','Content draft validation failed',error.message); return false; }
    }
    document.getElementById('contentLoadButton').addEventListener('click',()=>{
        if (Object.values(contentDraftDirty).some(Boolean) && !confirm('Reload all catalogs from the server? This will discard unsaved content drafts.')) return;
        // Game content is global, not universe-owned. Load it independently of universe selection.
    loadContentEditor();
    });
    // Category-specific characteristic schema manager (forms only; raw JSON is not required).
    const schemaCategorySelect=document.getElementById('schemaCategorySelect'), schemaFieldSelect=document.getElementById('schemaFieldSelect');
    const schemaStatus=document.getElementById('schemaManagerStatus'), schemaOutput=document.getElementById('schemaManagerOutput');
    let schemaDoc=null, schemaRevision=1, schemaNewField=false;
    const schemaVal=id=>document.getElementById(id).value;
    function schemaMsg(kind,msg,detail=''){schemaStatus.className='status '+kind;schemaStatus.textContent=msg;schemaOutput.textContent=detail;}
    function schemaCurrentCategory(){return schemaDoc?.categories?.[schemaCategorySelect.value];}
    function refreshSchemaFields(preferred=''){
        schemaFieldSelect.replaceChildren(); const fields=schemaCurrentCategory()?.fields||{};
        Object.entries(fields).sort((a,b)=>String(a[1].label||a[0]).localeCompare(String(b[1].label||b[0]))).forEach(([id,f])=>schemaFieldSelect.add(new Option(`${f.label||id} — ${id}`,id)));
        if(preferred && fields[preferred]) schemaFieldSelect.value=preferred; else if(schemaFieldSelect.options.length) schemaFieldSelect.selectedIndex=0;
        if(schemaFieldSelect.value) loadSchemaField(schemaFieldSelect.value); else clearSchemaField();
        document.getElementById('schemaRemoveFieldButton').disabled=!schemaFieldSelect.value;
    }
    function clearSchemaField(){schemaNewField=true;document.getElementById('schemaFieldId').value='';document.getElementById('schemaFieldId').disabled=false;document.getElementById('schemaFieldLabel').value='';document.getElementById('schemaFieldType').value='text';document.getElementById('schemaFieldRequired').checked=false;document.getElementById('schemaFieldDefault').value='';document.getElementById('schemaFieldMin').value='';document.getElementById('schemaFieldMax').value='';document.getElementById('schemaFieldOptions').value='';document.getElementById('schemaFieldDescription').value='';document.getElementById('schemaRemoveFieldButton').disabled=true;}
    function loadSchemaField(id){const f=schemaCurrentCategory()?.fields?.[id];if(!f)return clearSchemaField();schemaNewField=false;document.getElementById('schemaFieldId').value=id;document.getElementById('schemaFieldId').disabled=true;document.getElementById('schemaFieldLabel').value=f.label||'';document.getElementById('schemaFieldType').value=f.type||'text';document.getElementById('schemaFieldRequired').checked=!!f.required;document.getElementById('schemaFieldDefault').value=f.default===undefined?'':(typeof f.default==='boolean'?String(f.default):String(f.default));document.getElementById('schemaFieldMin').value=f.min??'';document.getElementById('schemaFieldMax').value=f.max??'';document.getElementById('schemaFieldOptions').value=Object.entries(f.options||{}).map(([id,label])=>`${id}=${label}`).join('\n');document.getElementById('schemaFieldDescription').value=f.description||'';document.getElementById('schemaRemoveFieldButton').disabled=false;syncSchemaTypeFields();}
    function syncSchemaTypeFields(){const type=schemaVal('schemaFieldType');document.getElementById('schemaFieldOptions').disabled=type!=='enum';document.getElementById('schemaFieldMin').disabled=!['number','integer'].includes(type);document.getElementById('schemaFieldMax').disabled=!['number','integer'].includes(type);}
    function parseSchemaOptions(raw){const options={};for(const line of raw.split(/\r?\n/)){if(!line.trim())continue;const ix=line.indexOf('=');if(ix<1)throw new Error('Each enum option must use id=Display label.');const id=line.slice(0,ix).trim(),label=line.slice(ix+1).trim();if(!/^[a-z][a-z0-9_]{0,63}$/.test(id)||!label)throw new Error(`Invalid enum option: ${line}`);if(options[id])throw new Error(`Duplicate enum option ID: ${id}`);options[id]=label;}if(!Object.keys(options).length)throw new Error('Add at least one enum option.');return options;}
    function applySchemaField(){if(!schemaDoc)throw new Error('Load the schema first.');const category=schemaCategorySelect.value,fields=schemaCurrentCategory()?.fields;if(!fields)throw new Error('Choose a category.');const id=schemaNewField?schemaVal('schemaFieldId').trim():schemaFieldSelect.value;const label=schemaVal('schemaFieldLabel').trim(),type=schemaVal('schemaFieldType');if(!/^[a-z][a-z0-9_]{1,63}$/.test(id))throw new Error('Field ID must start with a lowercase letter and contain 2–64 lowercase letters, numbers, or underscores.');if(schemaNewField&&Object.hasOwn(fields,id))throw new Error('That field ID already exists in this category.');if(!label)throw new Error('Display label is required.');const field={label,type,required:document.getElementById('schemaFieldRequired').checked};const desc=schemaVal('schemaFieldDescription').trim();if(desc)field.description=desc;const min=schemaVal('schemaFieldMin').trim(),max=schemaVal('schemaFieldMax').trim();if(['number','integer'].includes(type)){if(min!==''){field.min=Number(min);if(!Number.isFinite(field.min))throw new Error('Minimum must be numeric.');}if(max!==''){field.max=Number(max);if(!Number.isFinite(field.max))throw new Error('Maximum must be numeric.');}if(min!==''&&max!==''&&field.min>field.max)throw new Error('Minimum cannot exceed maximum.');}
        const rawDefault=schemaVal('schemaFieldDefault').trim();if(rawDefault!==''){if(type==='boolean'){if(!['true','false'].includes(rawDefault))throw new Error('Boolean default must be true or false.');field.default=rawDefault==='true';}else if(type==='number'||type==='integer'){field.default=Number(rawDefault);if(!Number.isFinite(field.default)||(type==='integer'&&!Number.isInteger(field.default)))throw new Error('Default must match the selected numeric type.');if(field.min!==undefined&&field.default<field.min||field.max!==undefined&&field.default>field.max)throw new Error('Default must be within the configured limits.');}else if(type==='enum'){field.options=parseSchemaOptions(schemaVal('schemaFieldOptions'));if(!Object.hasOwn(field.options,rawDefault))throw new Error('Default must match one of the option IDs.');field.default=rawDefault;}else field.default=rawDefault;}
        if(type==='enum'){field.options=parseSchemaOptions(schemaVal('schemaFieldOptions'));if(field.default!==undefined&&!Object.hasOwn(field.options,field.default))throw new Error('Default must match one of the option IDs.');}
        if(schemaNewField)fields[id]=field;else fields[id]=field;schemaDoc.content_version='0.1.56';schemaDoc.categories[category].fields=fields;schemaDoc.dirty=true;refreshSchemaFields(id);schemaMsg('info',`Draft updated: ${category}/${id}. Validate before saving.`);logActivity('info','Characteristic definition draft updated',`${category}/${id}`);}
    async function schemaRequest(path,body){const response=await fetch(path,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify(body),cache:'no-store'});const data=await response.json();if(!response.ok||!data.ok)throw new Error(data.error?.message||'Schema request failed.');return data;}
    async function loadSchemaManager(){try{schemaMsg('info','Loading characteristic definitions…');const r=await fetch('api/content/item-characteristics.php',{headers:{'Accept':'application/json'},cache:'no-store'});const data=await r.json();if(!r.ok||!data.ok)throw new Error(data.error?.message||'Could not load schema.');schemaDoc=cloneContent(data.document);schemaRevision=Number.isInteger(schemaDoc.revision)?schemaDoc.revision:1;delete schemaDoc.catalog;delete schemaDoc.entries;schemaCategorySelect.replaceChildren();const categories=contentDraftDocuments.item_categories?.entries||{};Object.entries(schemaDoc.categories).forEach(([id])=>schemaCategorySelect.add(new Option(categories[id]?.label||id,id)));if(!schemaCategorySelect.options.length)throw new Error('No item categories are configured.');refreshSchemaFields();schemaMsg('success',`Loaded ${schemaCategorySelect.options.length} category schemas · revision ${schemaRevision}.`);}
        catch(e){schemaMsg('error','Load failed: '+e.message);logActivity('error','Characteristic schema load failed',e.message);}}
    async function validateSchemaManager(){try{if(!schemaDoc)throw new Error('Load definitions first.');applySchemaFieldIfDirty();schemaMsg('info','Validating definitions and checking existing item values…');const data=await schemaRequest('api/content/item-characteristics/validate.php',{document:schemaDoc});schemaMsg('success',`VALID — ${data.validation.category_count} categories, ${data.validation.field_count} fields; ${data.validation.existing_items_checked} existing items checked.`,JSON.stringify(data.validation,null,2));logActivity('info','Characteristic schema validated',`${data.validation.field_count} fields`);}catch(e){schemaMsg('error','Validation failed: '+e.message);logActivity('error','Characteristic schema validation failed',e.message);}}
    function applySchemaFieldIfDirty(){if(schemaNewField&&schemaVal('schemaFieldId').trim())applySchemaField();else if(schemaFieldSelect.value){const id=schemaFieldSelect.value;const f=schemaCurrentCategory()?.fields?.[id];if(f && (schemaVal('schemaFieldLabel')!==f.label||schemaVal('schemaFieldType')!==f.type||schemaVal('schemaFieldDescription')!==(f.description||'')||schemaVal('schemaFieldDefault')!==String(f.default??'')||schemaVal('schemaFieldMin')!==String(f.min??'')||schemaVal('schemaFieldMax')!==String(f.max??'')||document.getElementById('schemaFieldRequired').checked!==!!f.required||schemaVal('schemaFieldOptions')!==Object.entries(f.options||{}).map(([k,v])=>`${k}=${v}`).join('\n')))applySchemaField();}}
    async function saveSchemaManager(){try{if(!schemaDoc)throw new Error('Load definitions first.');applySchemaFieldIfDirty();schemaMsg('info','Validating schema and existing items before saving…');const check=await schemaRequest('api/content/item-characteristics/validate.php',{document:schemaDoc});const data=await schemaRequest('api/content/item-characteristics/save.php',{expected_revision:schemaRevision,document:schemaDoc});schemaRevision=data.saved.revision;schemaDoc.revision=schemaRevision;delete schemaDoc.dirty;schemaMsg('success',`Saved schema revision ${schemaRevision}. Backup: ${data.saved.backup_file}`,JSON.stringify({validation:check.validation,saved:data.saved},null,2));logActivity('info','Characteristic schema saved',`revision ${schemaRevision}`);await loadGameContent();await loadSchemaManager();}
        catch(e){schemaMsg('error','Save failed: '+e.message);logActivity('error','Characteristic schema save failed',e.message);}}
    schemaCategorySelect.addEventListener('change',()=>refreshSchemaFields());schemaFieldSelect.addEventListener('change',()=>loadSchemaField(schemaFieldSelect.value));document.getElementById('schemaFieldType').addEventListener('change',syncSchemaTypeFields);document.getElementById('schemaNewFieldButton').addEventListener('click',()=>{clearSchemaField();document.getElementById('schemaFieldId').focus();});document.getElementById('schemaApplyFieldButton').addEventListener('click',()=>{try{applySchemaField();}catch(e){schemaMsg('error',e.message);}});document.getElementById('schemaRemoveFieldButton').addEventListener('click',()=>{const id=schemaFieldSelect.value;if(!id||!confirm(`Remove characteristic “${id}” from category ${schemaCategorySelect.value}? Existing item values are checked before saving.`))return;delete schemaCurrentCategory().fields[id];schemaDoc.dirty=true;refreshSchemaFields();schemaMsg('info',`Removed ${id} from draft. Save validation will check existing items.`);});document.getElementById('schemaReloadButton').addEventListener('click',loadSchemaManager);document.getElementById('schemaValidateButton').addEventListener('click',validateSchemaManager);document.getElementById('schemaSaveButton').addEventListener('click',saveSchemaManager);
    loadSchemaManager();

    // Material category management is separate from the broad Item Category taxonomy.
    const materialCategorySelect=document.getElementById('materialCategorySelect');
    const materialCategoryStatus=document.getElementById('materialCategoryStatus');
    const materialCategoryOutput=document.getElementById('materialCategoryOutput');
    let materialCategoryRevision=1, materialCategoryDraft={}, materialCategoryNew=false;
    function materialCategoryMsg(kind,msg,detail=''){materialCategoryStatus.className='status '+kind;materialCategoryStatus.textContent=msg;materialCategoryOutput.textContent=detail;}
    function renderMaterialCategoryChoices(preferred=''){materialCategorySelect.replaceChildren(new Option('Choose a material category…',''));Object.entries(materialCategoryDraft).sort((a,b)=>(a[1].label||a[0]).localeCompare(b[1].label||b[0])).forEach(([id,c])=>materialCategorySelect.add(new Option(`${c.label||id} (${id})`,id)));if(preferred&&materialCategoryDraft[preferred])materialCategorySelect.value=preferred;else if(materialCategorySelect.options.length>1)materialCategorySelect.selectedIndex=1;loadMaterialCategoryFields();}
    function loadMaterialCategoryFields(){const id=materialCategorySelect.value,c=materialCategoryDraft[id];materialCategoryNew=!c;document.getElementById('materialCategoryId').value=id||'';document.getElementById('materialCategoryId').disabled=!!c;document.getElementById('materialCategoryLabel').value=c?.label||'';document.getElementById('materialCategoryDescription').value=c?.description||'';document.getElementById('materialCategoryRemoveButton').disabled=!c;}
    async function loadMaterialCategories(){try{materialCategoryMsg('info','Loading material categories…');const r=await fetch('api/content-material-categories.php',{headers:{'Accept':'application/json'},cache:'no-store'});const d=await r.json();if(!r.ok||!d.ok)throw new Error(d.error?.message||'Could not load material categories.');materialCategoryDocument=d.document;materialCategoryRevision=d.document.revision||1;materialCategoryDraft=cloneContent(d.document.entries||{});renderMaterialCategoryChoices();materialCategoryMsg('success',`Loaded ${Object.keys(materialCategoryDraft).length} material categories · revision ${materialCategoryRevision}.`);}catch(e){materialCategoryMsg('error','Material categories could not be loaded: '+e.message);}}
    document.getElementById('materialCategoryNewButton').addEventListener('click',()=>{materialCategorySelect.value='';materialCategoryNew=true;document.getElementById('materialCategoryId').disabled=false;document.getElementById('materialCategoryId').value='';document.getElementById('materialCategoryLabel').value='';document.getElementById('materialCategoryDescription').value='';document.getElementById('materialCategoryRemoveButton').disabled=true;});
    materialCategorySelect.addEventListener('change',loadMaterialCategoryFields);
    document.getElementById('materialCategoryApplyButton').addEventListener('click',()=>{const id=document.getElementById('materialCategoryId').value.trim(),label=document.getElementById('materialCategoryLabel').value.trim(),description=document.getElementById('materialCategoryDescription').value.trim();if(!/^[a-z][a-z0-9_]{1,63}$/.test(id))return materialCategoryMsg('error','Use a stable ID with lowercase letters, numbers, and underscores.');if(!label)return materialCategoryMsg('error','Enter a display name for this material category.');if(materialCategoryNew&&materialCategoryDraft[id])return materialCategoryMsg('error','That category ID already exists.');materialCategoryDraft[id]={...(materialCategoryDraft[id]||{}),label,description};renderMaterialCategoryChoices(id);materialCategoryMsg('info',`Draft updated: ${label}. Save categories to commit the change.`);});
    document.getElementById('materialCategoryRemoveButton').addEventListener('click',()=>{const id=materialCategorySelect.value;if(!id)return;if(Object.values(contentDraftDocuments.items?.entries||{}).some(item=>item.material_category_id===id)){materialCategoryMsg('error','This category is assigned to one or more items. Reassign those items before deleting it.');return;}if(!confirm(`Delete material category ${id}?`))return;delete materialCategoryDraft[id];renderMaterialCategoryChoices();materialCategoryMsg('info','Category removed from the draft. Save categories to commit.');});
    document.getElementById('materialCategorySaveButton').addEventListener('click',async()=>{try{const r=await fetch('api/content-material-categories.php',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({expected_revision:materialCategoryRevision,entries:materialCategoryDraft}),cache:'no-store'});const d=await r.json();if(!r.ok||!d.ok)throw new Error(d.error?.message||'Could not save material categories.');materialCategoryRevision=d.saved.revision;materialCategoryMsg('success',`Saved ${d.saved.entry_count} material categories (revision ${materialCategoryRevision}). Backup: ${d.saved.backup_file}`);await loadContentEditor();await loadMaterialCategories();}catch(e){materialCategoryMsg('error','Material categories were not saved: '+e.message);}});
    document.getElementById('materialCategoryReloadButton').addEventListener('click',loadMaterialCategories);


    // Global skill definitions are edited independently from item/recipe catalogs.
    const skillSelect=document.getElementById('skillSelect');
    const skillStatus=document.getElementById('skillStatus');
    const skillOutput=document.getElementById('skillOutput');
    let skillRevision=1, skillExperiencePerLevel=100, skillDraft={}, skillIsNew=false, skillLoaded=false;
    function skillMsg(kind,message,detail=''){skillStatus.className='status '+kind;skillStatus.textContent=message;skillOutput.textContent=detail;}
    function renderSkillChoices(preferred=''){
        skillSelect.replaceChildren(new Option('Choose a skill…',''));
        Object.entries(skillDraft).sort((a,b)=>(a[1].label||a[0]).localeCompare(b[1].label||b[0])).forEach(([id,skill])=>skillSelect.add(new Option(`${skill.label||id} (${id})${skill.enabled===false?' — disabled':''}`,id)));
        if(preferred&&skillDraft[preferred])skillSelect.value=preferred;else if(skillSelect.options.length>1)skillSelect.selectedIndex=1;
        loadSkillFields();
    }
    function loadSkillFields(){
        const id=skillSelect.value,skill=skillDraft[id];skillIsNew=!skill;
        document.getElementById('skillId').value=id||'';document.getElementById('skillId').disabled=!!skill;
        document.getElementById('skillLabel').value=skill?.label||'';
        document.getElementById('skillCategory').value=skill?.category||'';
        document.getElementById('skillAttribute').value=skill?.governing_attribute||'';
        document.getElementById('skillMaxLevel').value=skill?.max_level??5;
        document.getElementById('skillDescription').value=skill?.description||'';
        document.getElementById('skillExperiencePerLevel').value=skillExperiencePerLevel;
        document.getElementById('skillClickBehavior').value=skill?.click_behavior||'open_skill_details';
        document.getElementById('skillClickTarget').value=skill?.click_target||'crafting';
        document.getElementById('skillClickAction').value=skill?.click_action||'planetary.survey.open';
        syncSkillClickFields();
        const toggle=document.getElementById('skillDisableButton');toggle.disabled=!skill;toggle.textContent=skill?.enabled===false?'Enable skill':'Disable skill';
    }
    async function loadSkills(){
        try{
            skillMsg('info','Loading skill definitions…');
            const r=await fetch('api/content-skills.php',{headers:{'Accept':'application/json'},cache:'no-store'}),d=await r.json();
            if(!r.ok||!d.ok||!d.document?.entries)throw new Error(d.error?.message||'Could not load skill definitions.');
            skillRevision=d.document.revision||1;skillExperiencePerLevel=d.document.experience_per_level||100;
            skillDraft=cloneContent(d.document.entries);skillLoaded=true;renderSkillChoices();
            skillMsg('success',`Loaded ${Object.keys(skillDraft).length} skills · revision ${skillRevision}.`);
        }catch(e){skillLoaded=false;skillMsg('error','Skills could not be loaded: '+e.message);}
    }
    document.getElementById('skillNewButton').addEventListener('click',()=>{
        skillSelect.value='';skillIsNew=true;document.getElementById('skillId').disabled=false;
        ['skillId','skillLabel','skillCategory','skillAttribute','skillDescription'].forEach(id=>document.getElementById(id).value='');
        document.getElementById('skillMaxLevel').value=5;document.getElementById('skillExperiencePerLevel').value=skillExperiencePerLevel;
        document.getElementById('skillClickBehavior').value='open_skill_details';document.getElementById('skillClickTarget').value='crafting';document.getElementById('skillClickAction').value='planetary.survey.open';syncSkillClickFields();
        document.getElementById('skillDisableButton').disabled=true;
    });
    skillSelect.addEventListener('change',loadSkillFields);
    function syncSkillClickFields(){const behavior=document.getElementById('skillClickBehavior').value;document.getElementById('skillClickTargetWrap').hidden=behavior!=='open_window';document.getElementById('skillClickActionWrap').hidden=behavior!=='execute_action';}
    document.getElementById('skillClickBehavior').addEventListener('change',syncSkillClickFields);
    document.getElementById('skillApplyButton').addEventListener('click',()=>{
        const id=document.getElementById('skillId').value.trim(),label=document.getElementById('skillLabel').value.trim(),
            category=document.getElementById('skillCategory').value.trim(),attribute=document.getElementById('skillAttribute').value.trim(),
            description=document.getElementById('skillDescription').value.trim(),maxLevel=Number(document.getElementById('skillMaxLevel').value);
        if(!/^[a-z][a-z0-9_]{1,63}$/.test(id))return skillMsg('error','Use a stable ID with lowercase letters, numbers, and underscores.');
        if(!label||!category||!attribute)return skillMsg('error','Enter a display name, category, and governing attribute.');
        if(!Number.isInteger(maxLevel)||maxLevel<1||maxLevel>100)return skillMsg('error','Maximum level must be an integer from 1 to 100.');
        if(skillIsNew&&skillDraft[id])return skillMsg('error','That skill ID already exists.');
        const experience=Number(document.getElementById('skillExperiencePerLevel').value);
        if(!Number.isInteger(experience)||experience<1||experience>100000)return skillMsg('error','Experience per level must be an integer from 1 to 100,000.');
        skillExperiencePerLevel=experience;
        const clickBehavior=document.getElementById('skillClickBehavior').value;
        const definition={...(skillDraft[id]||{}),label,description,category,governing_attribute:attribute,max_level:maxLevel,enabled:skillDraft[id]?.enabled!==false,click_behavior:clickBehavior};
        if(clickBehavior==='open_window')definition.click_target=document.getElementById('skillClickTarget').value;else delete definition.click_target;
        if(clickBehavior==='execute_action')definition.click_action=document.getElementById('skillClickAction').value;else delete definition.click_action;
        skillDraft[id]=definition;
        renderSkillChoices(id);skillMsg('info',`Draft updated: ${label}. Save skills to commit the change.`);
    });
    document.getElementById('skillDisableButton').addEventListener('click',()=>{
        const id=skillSelect.value,skill=skillDraft[id];if(!skill)return;
        skill.enabled=skill.enabled===false;
        renderSkillChoices(id);
        skillMsg('info',`${skill.enabled===false?'Disabled':'Enabled'} ${skill.label}. Save skills to commit the change.`);
    });
    document.getElementById('skillSaveButton').addEventListener('click',async()=>{
        try{
            const r=await fetch('api/content-skills.php',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({expected_revision:skillRevision,experience_per_level:skillExperiencePerLevel,entries:skillDraft}),cache:'no-store'});
            const d=await r.json();if(!r.ok||!d.ok)throw new Error(d.error?.message||'Could not save skills.');
            skillRevision=d.saved.revision;skillMsg('success',`Saved ${d.saved.entry_count} skills (revision ${skillRevision}). Backup: ${d.saved.backup_file}`);await loadSkills();
        }catch(e){skillMsg('error','Skills were not saved: '+e.message);}
    });
    document.getElementById('skillReloadButton').addEventListener('click',loadSkills);

    contentCatalogSelect.addEventListener('change',()=>{
        const catalog=contentCatalogSelect.value; contentPage=1;
        if (contentDraftDocuments[catalog]) { contentJsonEditor.value=JSON.stringify(contentDraftDocuments[catalog],null,2); refreshContentEntryList(); contentManagementStatus.className='status info'; contentManagementStatus.textContent=`Switched to ${contentCatalogLabels[catalog]}. Unsaved drafts in other catalogs remain in memory.`; }
        else loadContentEditor();
    });
    contentEntrySelect.addEventListener('change',()=>renderContentEntry(contentEntrySelect.value));
    document.getElementById('contentEntrySearch').addEventListener('input',()=>{contentPage=1;refreshContentEntryList(contentEntrySelect.value);});
    document.getElementById('contentPrevPage').addEventListener('click',()=>{contentPage=Math.max(1,contentPage-1);refreshContentEntryList();});
    document.getElementById('contentNextPage').addEventListener('click',()=>{contentPage++;refreshContentEntryList();});
    document.querySelectorAll('[data-content-subtab]').forEach(btn=>btn.addEventListener('click',()=>{const target=btn.dataset.contentSubtab;document.querySelectorAll('[data-content-subtab]').forEach(b=>b.setAttribute('aria-selected',String(b===btn)));document.querySelectorAll('[data-content-pane]').forEach(p=>p.hidden=p.dataset.contentPane!==target);if(target==='characteristics')loadSchemaManager();if(target==='materials')loadMaterialCategories();if(target==='skills')loadSkills();}));
    document.getElementById('contentAddEntryButton').addEventListener('click',()=>{ renderContentEntry('__new__'); document.getElementById('entryField_id')?.focus(); });
    document.getElementById('contentApplyEntryButton').addEventListener('click',async()=>{ try { applyContentEntry(); await persistContentCatalog(editingNewContentEntry?'New entry created':'Entry saved'); } catch(error) { contentManagementStatus.className='status error'; contentManagementStatus.textContent='Entry not saved: '+error.message; logActivity('error','Content entry save failed',error.message); } });
    document.getElementById('contentUpdateEntryButton').addEventListener('click',async()=>{ try { applyContentEntry(); await persistContentCatalog('Entry updated'); } catch(error) { contentManagementStatus.className='status error'; contentManagementStatus.textContent='Entry update failed: '+error.message; } });
    document.getElementById('contentDeleteEntryButton').addEventListener('click',()=>{const id=contentEntrySelect.value;if(id)deleteContentEntry(id);});
    document.getElementById('contentValidateButton').addEventListener('click',validateContentDraft);
    document.getElementById('contentSaveButton').addEventListener('click',async()=>{try{await persistContentCatalog('Catalog saved');}catch(error){contentManagementStatus.className='status error';contentManagementStatus.textContent='Save failed: '+error.message;}});
    document.getElementById('contentUseJsonButton').addEventListener('click',()=>{
        try { const catalog=contentCatalogSelect.value, parsed=JSON.parse(contentJsonEditor.value); if(!parsed || Array.isArray(parsed) || typeof parsed!=='object') throw new Error('Catalog must be a JSON object.'); contentDraftDocuments[catalog]=parsed; contentDraftDirty[catalog]=true; refreshContentEntryList(); contentManagementStatus.className='status info'; contentManagementStatus.textContent='Advanced JSON draft loaded into the structured editor. Review entries and validate before saving.'; document.getElementById('contentAdvancedDetails').open=false; }
        catch(error) { contentManagementStatus.className='status error'; contentManagementStatus.textContent='Could not use JSON draft: '+error.message; }
    });
    document.getElementById('contentRefreshJsonButton').addEventListener('click',()=>{ contentJsonEditor.value=JSON.stringify(currentContentDocument(),null,2); contentManagementStatus.className='status info'; contentManagementStatus.textContent='Raw JSON refreshed from the current structured draft.'; });
    // Game content is global, not universe-owned. Load it independently of universe selection.
    loadContentEditor();

    function populateSystemChoices() {
        const select = document.getElementById('characterSystemSelect');
        const help = document.getElementById('movementChoicesHelp');
        const systems = currentUniverseBaseline?.systems || [];
        const routeSelect = document.getElementById('routeDestinationSelect');
        const previousDestination = select.value;
        const previousRouteDestination = routeSelect.value;
        select.replaceChildren();
        routeSelect.replaceChildren();

        if (!systems.length) {
            const option = document.createElement('option'); option.value = ''; option.textContent = 'Create / load a universe first'; select.append(option);
            const routeOption = document.createElement('option'); routeOption.value = ''; routeOption.textContent = 'Create / load a universe first'; routeSelect.append(routeOption);
            help.textContent = 'Create or load a universe, then select a character. Movement destinations will show only the current system and directly connected systems.';
            return;
        }

        for (const system of systems) {
            const routeOption = document.createElement('option');
            routeOption.value = system.id;
            routeOption.textContent = system.name + ' — ' + system.id + ' (' + system.classification + ')';
            routeSelect.append(routeOption);
        }

        const characterId = document.getElementById('characterSelect').value;
        const character = loadedCharacters.find(item => item.id === characterId);
        if (!character) {
            const option = document.createElement('option'); option.value = ''; option.textContent = 'Select a character first'; select.append(option);
            help.textContent = 'Select a character first. The movement list will then show only the current system and directly connected systems. Use Plan a route below to choose any system in the universe.';
            if (previousRouteDestination && systems.some(system => system.id === previousRouteDestination)) routeSelect.value = previousRouteDestination;
            return;
        }

        const currentId = character.current_system_id || character.location?.system_id || '';
        const reachableIds = currentNavigation?.neighbors?.[currentId] || [];
        const reachable = new Set(reachableIds);
        const allowedSystems = systems.filter(system => system.id === currentId || reachable.has(system.id));
        for (const system of allowedSystems) {
            const option = document.createElement('option');
            option.value = system.id;
            const isCurrent = system.id === currentId;
            option.textContent = system.name + ' — ' + system.id + (isCurrent ? ' [CURRENT SYSTEM]' : ' [ONE-JUMP DESTINATION]');
            select.append(option);
        }

        if (previousDestination && allowedSystems.some(system => system.id === previousDestination)) select.value = previousDestination;
        else select.value = currentId;
        if (previousRouteDestination && systems.some(system => system.id === previousRouteDestination)) routeSelect.value = previousRouteDestination;
        else routeSelect.value = currentId;

        help.innerHTML = '<strong>Showing ' + allowedSystems.length + ' selectable system(s):</strong> current system plus directly connected one-jump destinations. No greyed-out choices are shown. For a farther destination, select it in <strong>Route destination</strong> below and click <strong>Plan route</strong>. Planning a route does not move the character.';
        if (!currentNavigation) {
            help.textContent = 'Navigation data has not loaded. Refresh or create/load the universe again before moving. Route planning is separate and does not move the character.';
            select.replaceChildren();
            const option = document.createElement('option'); option.value = ''; option.textContent = 'Navigation data unavailable'; select.append(option);
        }
    }
    function renderCharacterDashboard(character = null) {
        const systems = currentUniverseBaseline?.systems || [];
        const names = new Map(systems.map(system => [system.id, system.name]));
        const globallyExplored = currentUniverseState?.projections?.explored_systems || [];
        const visited = character?.exploration?.explored_systems || [];
        const route = character?.route_progress || null;
        const currentId = character ? (character.current_system_id || character.location?.system_id || '') : '';
        const set = (id, value) => { const node = document.getElementById(id); if (node) node.textContent = value; };
        set('dashboardCharacter', character?.name || 'None selected');
        set('overviewUniverse', currentUniverseBaseline ? (currentUniverseBaseline.name || document.getElementById('seed').value.trim() || 'Loaded universe') : 'None loaded');
        set('overviewCharacter', character?.name || 'None selected');
        set('overviewRole', character ? ((character.role || 'Role not set') + ' · ' + character.id) : 'Choose a character in Characters.');
        set('overviewSystem', character ? (names.get(currentId) || currentId || 'Unknown') : '—');
        set('dashboardRole', character ? (character.role || 'Role not set') + ' · ' + character.id : 'Choose a character below.');
        set('dashboardLocation', character ? (names.get(currentId) || currentId || 'Unknown') : '—');
        set('dashboardRevision', character ? 'Character revision: ' + (character.revision ?? 0) : 'Revision: —');
        const total = route ? Number(route.total_hops ?? Math.max(0, (route.path_system_ids || []).length - 1)) : 0;
        const done = route ? Number(route.current_step_index || 0) : 0;
        const nextId = route?.status === 'active' ? (route.path_system_ids || [])[done + 1] : '';
        const statusLabel = !route ? 'No route' : ({active:'In transit',completed:'Route completed',cancelled:'Route cancelled'}[route.status] || 'Route status: ' + route.status);
        set('dashboardTravelStatus', statusLabel);
        set('dashboardTravelDetail', !character ? 'Select a character.' : route?.status === 'active' ? `${done} of ${total} jumps complete · Next: ${names.get(nextId) || nextId || 'Unavailable'}` : route?.status === 'completed' ? `${done} of ${total} jumps complete · Arrived at ${names.get(currentId) || currentId}` : route?.status === 'cancelled' ? 'Previous route was cancelled.' : 'Plan a route to begin multi-hop travel.');
        set('overviewTravel', !character ? 'No travel route loaded.' : route?.status === 'active' ? `${done}/${total} jumps complete · Next: ${names.get(nextId) || nextId || 'Unavailable'}` : route?.status === 'completed' ? 'Travel completed.' : route?.status === 'cancelled' ? 'Route cancelled.' : 'No active route.');
        set('dashboardExploration', `${visited.length} character / ${globallyExplored.length} universe`);
        set('dashboardVisitedList', character ? (visited.length ? visited.map(entry => entry.name || names.get(entry.system_id) || entry.system_id).join(' · ') : 'No systems recorded yet.') : 'Select a character to see visited systems.');
        set('dashboardGlobalList', currentUniverseBaseline ? (globallyExplored.length ? globallyExplored.map(entry => entry.name || names.get(entry.system_id) || entry.system_id).join(' · ') : 'No universe-wide exploration events recorded yet.') : 'Load a universe to see global discoveries.');
    }

    function updateCharacterDetails() {
        const systems = currentUniverseBaseline?.systems || [];
        const routeSelect = document.getElementById('routeDestinationSelect');
        routeSelect.replaceChildren();
        for (const system of systems) {
            const routeOption = document.createElement('option');
            routeOption.value = system.id;
            routeOption.textContent = system.name + ' — ' + system.id;
            routeSelect.append(routeOption);
        }
        const characterId = document.getElementById('characterSelect').value;
        const character = loadedCharacters.find(item => item.id === characterId);
        const status = document.getElementById('characterExplorationStatus');
        if (!character) {
            renderCharacterDashboard(null);
            document.getElementById('characterLifecycleStatus').textContent = 'Select a character to view its enabled/locked state.';
            for (const id of ['disableCharacterButton','enableCharacterButton','lockCharacterButton','unlockCharacterButton']) document.getElementById(id).disabled = true;
            document.getElementById('moveCharacterButton').disabled = true;
            document.getElementById('planRouteButton').disabled = true;
            document.getElementById('scanSystemButton').disabled = true;
            document.getElementById('craftButton').disabled = true;
            document.getElementById('fitModuleButton').disabled = true;
            document.getElementById('characterScanStatus').textContent = 'Select a character to scan its current system.';
            document.getElementById('characterScanResults').innerHTML = '<div><h4>Current-system scan</h4><p class="dashboard-list">No scan loaded.</p></div>';
            document.getElementById('characterInventory').innerHTML = '<div><h4>Inventory</h4><p class="dashboard-list">Select a character to view recovered resources.</p></div>';
            document.getElementById('craftStatus').textContent = 'Select a character and collect materials to use the crafting bench.';
            document.getElementById('fitModuleStatus').textContent = 'Collect materials and select a character to install ship modules.';
            document.getElementById('shipFittingPanel').innerHTML = '<div><h4>Installed modules</h4><p class="dashboard-list">Select a character to view ship fittings.</p></div>';
            status.textContent = 'Select a character to view its location and exploration history.';
            document.getElementById('travelProgressStatus').textContent = 'Select a character before starting or continuing travel.';
            document.getElementById('startTravelButton').disabled = true;
            document.getElementById('advanceTravelButton').disabled = true;
            return;
        }
        const names = new Map(systems.map(system => [system.id, system.name]));
        renderCharacterDashboard(character);
        const lifecycle = character.lifecycle || { enabled: true, locked: false };
        const isEnabled = lifecycle.enabled !== false;
        const isLocked = lifecycle.locked === true;
        const universeEnabled = currentUniverseLifecycle.enabled !== false;
        const universeLocked = currentUniverseLifecycle.locked === true;
        const canPlay = isEnabled && !isLocked && universeEnabled && !universeLocked;
        document.getElementById('characterLifecycleStatus').textContent = 'State: ' + (isEnabled ? 'enabled' : 'DISABLED') + ' · ' + (isLocked ? 'LOCKED' : 'unlocked') + (canPlay ? ' — gameplay actions available.' : ' — gameplay mutations are blocked until both character and universe are enabled and unlocked.');
        document.getElementById('disableCharacterButton').disabled = !isEnabled;
        document.getElementById('enableCharacterButton').disabled = isEnabled;
        document.getElementById('lockCharacterButton').disabled = isLocked;
        document.getElementById('unlockCharacterButton').disabled = !isLocked;
        document.getElementById('moveCharacterButton').disabled = !canPlay;
        document.getElementById('startTravelButton').disabled = !canPlay;
        document.getElementById('advanceTravelButton').disabled = !canPlay;
        document.getElementById('planRouteButton').disabled = !canPlay;
        document.getElementById('scanSystemButton').disabled = !canPlay;
        document.getElementById('craftButton').disabled = !canPlay;
        document.getElementById('fitModuleButton').disabled = !canPlay;
        const currentId = character.current_system_id || character.location?.system_id || '';
        const scanRecords = character.scans?.systems || {};
        const currentScan = scanRecords[currentId] || null;
        const inventoryHost = document.getElementById('characterInventory');
        inventoryHost.replaceChildren();
        const inventory = character.inventory || {};
        const resources = inventory.resources || {};
        const inventoryPanel = document.createElement('div');
        const inventoryHeading = document.createElement('h4'); inventoryHeading.textContent = 'Recovered resources'; inventoryPanel.append(inventoryHeading);
        const resourceEntries = Object.entries(resources).filter(([, quantity]) => Number(quantity) > 0).sort(([a], [b]) => a.localeCompare(b));
        if (resourceEntries.length) {
            const resourceList = document.createElement('ul'); resourceList.className = 'dashboard-list';
            for (const [key, quantity] of resourceEntries) { const item = document.createElement('li'); item.textContent = (gameContent.items[key]?.label || key.replaceAll('_', ' ')) + ': ' + quantity; resourceList.append(item); }
            inventoryPanel.append(resourceList);
        } else { const empty = document.createElement('p'); empty.className = 'dashboard-list'; empty.textContent = 'No resources recovered yet. Investigate a discovery to collect its reward.'; inventoryPanel.append(empty); }
        const ledgerCount = Array.isArray(inventory.ledger) ? inventory.ledger.length : 0;
        const ledgerNote = document.createElement('p'); ledgerNote.className = 'dashboard-list'; ledgerNote.textContent = 'Recorded recovery events: ' + ledgerCount; inventoryPanel.append(ledgerNote);
        inventoryHost.append(inventoryPanel);
        const fittingHost = document.getElementById('shipFittingPanel'); fittingHost.replaceChildren();
        const fittingPanel = document.createElement('div'); const fittingHeading = document.createElement('h4'); fittingHeading.textContent = 'Installed modules'; fittingPanel.append(fittingHeading);
        const fittedModules = character.ship?.modules || {};
        const slotSet = new Set(Object.values(gameContent.ship_modules).map(module => module.slot).filter(Boolean));
        for (const slot of Object.keys(fittedModules)) slotSet.add(slot);
        const fittingList = document.createElement('ul'); fittingList.className = 'dashboard-list';
        for (const slot of Array.from(slotSet).sort()) { const item = document.createElement('li'); const installed = fittedModules[slot]; const slotLabel = slot.replaceAll('_', ' ').replace(/\b\w/g, char => char.toUpperCase()); item.textContent = slotLabel + ': ' + (installed ? installed.label + ' — ' + installed.description : 'Empty'); fittingList.append(item); }
        fittingPanel.append(fittingList); fittingHost.append(fittingPanel);
        document.getElementById('fitModuleButton').disabled = !canPlay;
        document.getElementById('scanSystemButton').disabled = !canPlay;
        document.getElementById('craftButton').disabled = !canPlay;
        document.getElementById('characterScanStatus').textContent = currentScan
            ? 'Current system already scanned on ' + new Date(currentScan.scanned_at).toLocaleString() + '. ' + (currentScan.discoveries || []).length + ' discovery signal(s) recorded.'
            : 'Current system has not been scanned by this character yet.';
        const scanResults = document.getElementById('characterScanResults');
        scanResults.replaceChildren();
        const scanPanel = document.createElement('div');
        const scanHeading = document.createElement('h4');
        scanHeading.textContent = currentScan ? 'Scan: ' + (currentScan.system_name || currentId) : 'Current-system scan';
        scanPanel.append(scanHeading);
        if (currentScan && Array.isArray(currentScan.discoveries) && currentScan.discoveries.length) {
            const list = document.createElement('ul'); list.className = 'dashboard-list';
            for (const discovery of currentScan.discoveries) {
                const item = document.createElement('li');
                const title = document.createElement('strong'); title.textContent = discovery.label || discovery.type || 'Unknown signal';
                const details = document.createElement('p'); details.className = 'dashboard-list';
                details.textContent = (discovery.description || 'No additional data.') + (discovery.status === 'investigated' ? ' Status: Investigated.' : ' Status: Uninvestigated.');
                item.append(title, details);
                if (discovery.status === 'investigated') {
                    const outcome = document.createElement('p'); outcome.className = 'dashboard-list'; outcome.textContent = 'Investigation result: ' + (discovery.outcome || 'No result recorded.'); item.append(outcome);
                    if (discovery.reward) { const reward = document.createElement('p'); reward.className = 'dashboard-list'; reward.textContent = 'Reward: +' + discovery.reward.quantity + ' ' + discovery.reward.label; item.append(reward); }
                } else {
                    const investigate = document.createElement('button'); investigate.type = 'button'; investigate.className = 'secondary investigate-discovery'; investigate.dataset.discoveryId = discovery.id || ''; investigate.textContent = 'Investigate signal'; investigate.disabled = !canPlay; item.append(investigate);
                }
                list.append(item);
            }
            scanPanel.append(list);
        } else {
            const message = document.createElement('p'); message.className = 'dashboard-list'; message.textContent = 'No saved scan results for the current system.'; scanPanel.append(message);
        }
        scanResults.append(scanPanel);
        const historyPanel = document.createElement('div');
        const historyHeading = document.createElement('h4'); historyHeading.textContent = 'Character scan history'; historyPanel.append(historyHeading);
        const scanEntries = Object.values(scanRecords).filter(entry => entry && typeof entry === 'object');
        if (scanEntries.length) {
            const historyList = document.createElement('ul'); historyList.className = 'dashboard-list';
            for (const entry of scanEntries) {
                const item = document.createElement('li');
                item.textContent = (entry.system_name || entry.system_id || 'Unknown system') + ' — ' + (entry.discoveries || []).length + ' signal(s)';
                historyList.append(item);
            }
            historyPanel.append(historyList);
        } else {
            const emptyHistory = document.createElement('p'); emptyHistory.className = 'dashboard-list'; emptyHistory.textContent = 'No systems scanned yet.'; historyPanel.append(emptyHistory);
        }
        scanResults.append(historyPanel);
        const visited = character.exploration?.explored_systems || [];
        const visitedNames = visited.map(entry => entry.name || names.get(entry.system_id) || entry.system_id).filter(Boolean);
        status.textContent = 'Current system: ' + (names.get(currentId) || currentId || 'Unknown') + ' (' + currentId + '). Explored systems (' + visited.length + '): ' + (visitedNames.length ? visitedNames.join(', ') : 'none recorded');
        const progressStatus = document.getElementById('travelProgressStatus');
        const advanceButton = document.getElementById('advanceTravelButton');
        const routeProgress = character.route_progress;
        if (routeProgress && routeProgress.status === 'active') {
            const path = Array.isArray(routeProgress.path_system_ids) ? routeProgress.path_system_ids : [];
            const index = Number(routeProgress.current_step_index || 0);
            const completedHops = index;
            const totalHops = Number(routeProgress.total_hops || Math.max(0, path.length - 1));
            const nextId = path[index + 1] || '';
            progressStatus.textContent = 'Travel active: ' + completedHops + ' of ' + totalHops + ' jump(s) complete. Current: ' + (names.get(currentId) || currentId) + (nextId ? '. Next jump: ' + (names.get(nextId) || nextId) + ' (' + nextId + ').' : '.');
            // Keep the control actionable while a character is selected. If route state is
            // stale or malformed, clicking still produces a visible explanation instead of
            // looking like a dead control.
            advanceButton.disabled = !canPlay;
        } else if (routeProgress && routeProgress.status === 'completed') {
            progressStatus.textContent = 'Last travel route completed at ' + (names.get(currentId) || currentId) + '. Choose a destination and start a new route to travel again.';
            advanceButton.disabled = !canPlay;
        } else if (routeProgress && routeProgress.status === 'cancelled') {
            progressStatus.textContent = 'Previous route was cancelled. Plan and start a new route to continue travelling.';
            advanceButton.disabled = !canPlay;
        } else {
            progressStatus.textContent = 'No travel route is active for this character. Plan a route, then click Start travel along route.';
            advanceButton.disabled = !canPlay;
        }
        document.getElementById('startTravelButton').disabled = !canPlay;
    }
    function populateCharacterChoices() {
        const select = document.getElementById('characterSelect');
        const prior = select.value;
        const list = document.getElementById('characterAdminList');
        const count = document.getElementById('characterRosterCount');
        select.replaceChildren();
        list.replaceChildren();
        const current = loadedCharacters;
        const inventoryCharacterSelect = document.getElementById('adminInventoryCharacter');
        if (inventoryCharacterSelect) {
            const priorInventoryCharacter = inventoryCharacterSelect.value;
            inventoryCharacterSelect.replaceChildren();
            for (const character of current) inventoryCharacterSelect.add(new Option(`${character.name || 'Unnamed'} — ${character.id}`, character.id));
            if (!current.length) inventoryCharacterSelect.add(new Option('No characters loaded', ''));
            if (current.some(character => character.id === priorInventoryCharacter)) inventoryCharacterSelect.value = priorInventoryCharacter;
        }
        count.textContent = `${characterAdminTotal.toLocaleString()} character${characterAdminTotal === 1 ? '' : 's'} in this universe`;
        if (!current.length) {
            const option = document.createElement('option'); option.value = ''; option.textContent = 'No characters on this page'; select.append(option);
            const empty = document.createElement('p'); empty.className = 'character-admin-empty';
            empty.textContent = characterAdminTotal ? 'No characters match the current search or filter.' : 'This universe does not have any characters yet. Use Add Character to create the first one.';
            list.append(empty);
            document.getElementById('characterRevision').value = '0';
            document.getElementById('adminInventoryContents').innerHTML = '<p class="character-admin-empty">No character inventory loaded.</p>';
            document.getElementById('adminInventoryStatus').textContent = 'Select a character to inspect its inventory.';
            document.getElementById('adminInventoryItem').replaceChildren(new Option('No catalog loaded', ''));
            updateCharacterDetails(); populateSystemChoices();
            return;
        }

        const table = document.createElement('table'); table.className = 'character-admin-table';
        const head = document.createElement('thead'); const headingRow = document.createElement('tr');
        ['Character', 'Constellation', 'System', 'World', 'Status', 'Actions'].forEach(label => { const th=document.createElement('th'); th.scope='col'; th.textContent=label; headingRow.append(th); });
        head.append(headingRow); table.append(head);
        const body = document.createElement('tbody');
        for (const character of current) {
            const option = document.createElement('option'); option.value = character.id;
            option.textContent = `${character.name} — ${character.id}`;
            option.dataset.revision = String(character.revision ?? 0); select.append(option);

            const row = document.createElement('tr'); row.dataset.characterId = character.id;
            const nameCell = document.createElement('td');
            const nameStrong = document.createElement('strong'); nameStrong.textContent = character.name || 'Unnamed character';
            const meta = document.createElement('small'); meta.className = 'character-row-meta'; meta.textContent = `${character.role || 'Explorer'} · ${character.id}`;
            nameCell.append(nameStrong, meta);
            const location = character.location || {};
            const constellationCell = document.createElement('td'); constellationCell.textContent = location.constellation_name || 'Not assigned';
            const systemCell = document.createElement('td'); systemCell.textContent = location.system_name || 'Not assigned';
            const worldCell = document.createElement('td'); worldCell.textContent = location.world_name || 'Not recorded';
            const lifecycle = character.lifecycle || {};
            const statusCell = document.createElement('td');
            const badge = document.createElement('span'); badge.className = 'character-status-badge';
            if (lifecycle.admin_deleted) { badge.classList.add('deleted'); badge.textContent = 'Deleted · retained'; }
            else if (lifecycle.enabled === false) { badge.classList.add('disabled'); badge.textContent = 'Disabled'; }
            else { badge.classList.add('enabled'); badge.textContent = 'Enabled'; }
            if (lifecycle.locked) badge.textContent += ' · Locked';
            statusCell.append(badge);
            const actionsCell = document.createElement('td'); const actions = document.createElement('div'); actions.className = 'character-admin-actions';
            const editButton = document.createElement('button'); editButton.type='button'; editButton.textContent='Edit'; editButton.addEventListener('click', () => openCharacterLocationEditor(character));
            actions.append(editButton);
            if (!lifecycle.admin_deleted) {
                const toggleButton = document.createElement('button'); toggleButton.type='button'; toggleButton.className='secondary';
                toggleButton.textContent = lifecycle.enabled === false ? 'Enable' : 'Disable';
                toggleButton.addEventListener('click', () => updateCharacterEnabledState(character, lifecycle.enabled === false ? 'enable' : 'disable'));
                const deleteButton = document.createElement('button'); deleteButton.type='button'; deleteButton.className='secondary row-delete'; deleteButton.textContent='Delete';
                deleteButton.addEventListener('click', () => updateCharacterArchiveState(character, 'delete'));
                actions.append(toggleButton, deleteButton);
            } else {
                const restoreButton = document.createElement('button'); restoreButton.type='button'; restoreButton.className='secondary'; restoreButton.textContent='Restore';
                restoreButton.addEventListener('click', () => updateCharacterArchiveState(character, 'restore'));
                actions.append(restoreButton);
            }
            actionsCell.append(actions);
            row.append(nameCell, constellationCell, systemCell, worldCell, statusCell, actionsCell);
            body.append(row);
        }
        table.append(body); list.append(table);
        if (current.some(character => character.id === prior)) select.value = prior;
        else select.selectedIndex = 0;
        document.getElementById('characterRevision').value = select.selectedOptions[0]?.dataset.revision ?? '0';
        syncCharacterAdminSelection();
        updateCharacterDetails(); populateSystemChoices();
        const allRows = table.querySelectorAll('tbody tr');
        allRows.forEach(row => row.addEventListener('click', event => {
            if (event.target.closest('button')) return;
            select.value = row.dataset.characterId;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }));
        loadAdminCharacterInventory();
    }

    async function loadAdminCharacterInventory() {
        const characterId = document.getElementById('adminInventoryCharacter')?.value || '';
        const status = document.getElementById('adminInventoryStatus');
        const host = document.getElementById('adminInventoryContents');
        const itemSelect = document.getElementById('adminInventoryItem');
        if (!currentUniverseId || !characterId) {
            adminInventoryRecord = null;
            host.innerHTML = '<p class="character-admin-empty">Select a character to inspect its inventory.</p>';
            itemSelect.replaceChildren(new Option('Select a character first', ''));
            status.textContent = 'Select a character to inspect its inventory.';
            return;
        }
        status.className = 'status info'; status.textContent = 'Loading saved inventory…';
        try {
            const params = new URLSearchParams({universe_id: currentUniverseId, character_id: characterId});
            const response = await fetch('api/admin-character-inventory.php?' + params.toString(), {headers:{'Accept':'application/json'}, cache:'no-store'});
            const raw = await response.text(); let data;
            try { data = JSON.parse(raw); } catch { throw new Error(`Inventory request returned non-JSON data (HTTP ${response.status}).`); }
            if (!response.ok || !data.ok) throw new Error(data.error?.message || 'Could not load character inventory.');
            adminInventoryRecord = data;
            adminInventoryCatalog = Array.isArray(data.catalog) ? data.catalog : [];
            const priorItem = itemSelect.value;
            itemSelect.replaceChildren();
            for (const item of adminInventoryCatalog) itemSelect.add(new Option(`${item.label} · ${item.category}`, item.id));
            if (adminInventoryCatalog.some(item => item.id === priorItem)) itemSelect.value = priorItem;
            if (!adminInventoryCatalog.length) itemSelect.add(new Option('No enabled catalog items', ''));
            renderAdminCharacterInventory(data);
            status.className = 'status success';
            status.textContent = `${data.character_name} · revision ${data.revision} · inventory loaded.`;
        } catch (error) {
            adminInventoryRecord = null;
            host.replaceChildren(); const message = document.createElement('p'); message.className = 'character-admin-empty'; message.textContent = error.message; host.append(message);
            status.className = 'status error'; status.textContent = 'Inventory load failed: ' + error.message;
            logActivity('error', 'Character inventory load failed', error.message);
        }
    }

    function renderAdminCharacterInventory(data) {
        const host = document.getElementById('adminInventoryContents'); host.replaceChildren();
        const inventory = data.inventory || {};
        const addCard = (title, rows, emptyText) => {
            const card = document.createElement('section'); card.className = 'character-inventory-card';
            const heading = document.createElement('h4'); heading.textContent = title; card.append(heading);
            if (!rows.length) { const empty = document.createElement('p'); empty.className = 'character-admin-empty'; empty.textContent = emptyText; card.append(empty); }
            else { const list = document.createElement('ul'); for (const row of rows) { const li = document.createElement('li'); const label = document.createElement('strong'); label.textContent = row.label; li.append(label); const detail = document.createElement('span'); detail.className = 'character-inventory-meta'; detail.textContent = row.detail || ''; li.append(detail); list.append(li); } card.append(list); }
            host.append(card);
        };
        const catalogById = new Map(adminInventoryCatalog.map(item => [item.id, item]));
        const resources = Object.entries(inventory.resources || {}).filter(([, quantity]) => Number(quantity) > 0).map(([id, quantity]) => ({label: catalogById.get(id)?.label || id, detail: `Resource · quantity ${quantity} · ${id}`}));
        const tools = (Array.isArray(inventory.tools) ? inventory.tools : []).map(tool => ({label: tool.label || tool.item_id || 'Unnamed tool', detail: `${tool.item_id || ''} · instance ${tool.instance_id || 'legacy'} · TL ${tool.tl ?? '—'} · QL ${tool.ql ?? '—'} · durability ${tool.durability ?? '—'}`}));
        const items = (Array.isArray(inventory.items) ? inventory.items : []).map(item => ({label: item.label || item.item_id || 'Unnamed item', detail: `${item.item_id || ''} · quantity ${Math.max(1, Number(item.quantity || 1))} · TL ${item.tl ?? '—'} · QL ${item.ql ?? '—'} · durability ${item.durability ?? '—'}`}));
        const ledger = (Array.isArray(inventory.ledger) ? inventory.ledger : []).slice(-12).reverse().map(entry => ({label: entry.label || entry.item_id || entry.resource || entry.type || 'Inventory event', detail: `${entry.type || 'event'} · ${entry.quantity ?? ''} · ${entry.recorded_at || ''}`}));
        addCard('Resources', resources, 'No resources stored.');
        addCard('Tools', tools, 'No tools stored.');
        addCard('Other items', items, 'No other item instances stored.');
        addCard('Recent inventory ledger', ledger, 'No inventory events recorded.');
    }

    async function changeAdminCharacterInventory(action) {
        const characterId = document.getElementById('adminInventoryCharacter').value;
        const itemId = document.getElementById('adminInventoryItem').value;
        const quantity = Number(document.getElementById('adminInventoryQuantity').value);
        const status = document.getElementById('adminInventoryStatus');
        if (!currentUniverseId || !characterId || !itemId) { status.className='status error'; status.textContent='Select a character and catalog item first.'; return; }
        if (!Number.isInteger(quantity) || quantity < 1 || quantity > 100) { status.className='status error'; status.textContent='Quantity must be a whole number from 1 to 100.'; return; }
        if (!adminInventoryRecord) { await loadAdminCharacterInventory(); if (!adminInventoryRecord) return; }
        const item = adminInventoryCatalog.find(entry => entry.id === itemId);
        if (action === 'remove' && !confirm(`Remove ${quantity} × ${item?.label || itemId} from this character?`)) return;
        status.className='status info'; status.textContent = action === 'grant' ? 'Granting item…' : 'Removing item…';
        try {
            const response = await fetch('api/admin-character-inventory.php', {method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json'}, body:JSON.stringify({universe_id:currentUniverseId,character_id:characterId,item_id:itemId,quantity,action,expected_revision:adminInventoryRecord.revision}), cache:'no-store'});
            const raw = await response.text(); let data;
            try { data = JSON.parse(raw); } catch { throw new Error(`Inventory update returned non-JSON data (HTTP ${response.status}).`); }
            if (!response.ok || !data.ok) throw new Error(data.error?.message || `Inventory update failed (HTTP ${response.status}).`);
            adminInventoryRecord = data.inventory;
            const character = loadedCharacters.find(entry => entry.id === characterId);
            if (character) character.revision = data.character.revision;
            const playerOption = document.querySelector(`#characterSelect option[value="${CSS.escape(characterId)}"]`);
            if (playerOption) playerOption.dataset.revision = String(data.character.revision);
            renderAdminCharacterInventory(data.inventory);
            status.className='status success'; status.textContent = `${action === 'grant' ? 'Granted' : 'Removed'} ${quantity} × ${item?.label || itemId} from ${data.character.name}. Revision ${data.character.revision}.`;
            logActivity('info', 'Character inventory updated', `${data.character.name}: ${action} ${quantity} × ${itemId}`);
        } catch (error) {
            status.className='status error'; status.textContent = 'Inventory update failed: ' + error.message;
            logActivity('error', 'Character inventory update failed', error.message);
            if (error.message.includes('revision conflict')) await loadAdminCharacterInventory();
        }
    }

    function syncCharacterAdminSelection() {
        const selectedId = document.getElementById('characterSelect').value;
        document.querySelectorAll('#characterAdminList .character-admin-table tbody tr').forEach(row => row.setAttribute('aria-selected', String(row.dataset.characterId === selectedId)));
    }

    async function updateCharacterEnabledState(character, action) {
        const verb = action === 'enable' ? 'Enable' : 'Disable';
        if (action === 'disable' && !window.confirm(`Disable ${character.name}? Player access will be blocked, but all character data and progression will be preserved.`)) return;
        const status = document.getElementById('characterAdminStatus');
        status.className = 'status'; status.textContent = `${verb}ing ${character.name}…`;
        try {
            const response = await fetch('api/admin-character-lifecycle.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ universe_id: currentUniverseId, character_id: character.id, action, expected_revision: Number(character.revision ?? 0) }), cache: 'no-store'
            });
            const raw = await response.text(); let data;
            try { data = JSON.parse(raw); } catch { throw new Error(`Character lifecycle returned non-JSON data (HTTP ${response.status}).`); }
            if (!response.ok || !data.ok) throw new Error(data.error?.message || `Unable to ${action} character.`);
            status.className = 'status success'; status.textContent = `${character.name} is now ${action === 'enable' ? 'enabled' : 'disabled'}. Character data was preserved.`;
            logActivity('info', 'Administrative character lifecycle changed', `${character.name}: ${action}`);
            await refreshCharacters(false);
        } catch (error) {
            status.className = 'status error'; status.textContent = `Could not ${action} ${character.name}: ${error.message}`;
            logActivity('error', 'Administrative character lifecycle failed', error.stack || error.message);
            if (String(error.message).includes('revision conflict')) await refreshCharacters(false);
        }
    }

    async function updateCharacterArchiveState(character, action) {
        const verb = action === 'delete' ? 'Delete' : 'Restore';
        const explanation = action === 'delete'
            ? `Delete ${character.name}? This is a recoverable archive operation. The complete character record and all progression will be preserved, and the character will be disabled.`
            : `Restore ${character.name}? Its record will be recovered but remain disabled until you explicitly enable it.`;
        if (!window.confirm(explanation)) return;
        const status = document.getElementById('characterAdminStatus');
        status.className = 'status'; status.textContent = `${verb}ing ${character.name}…`;
        try {
            const response = await fetch('api/admin-character-archive.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ universe_id: currentUniverseId, character_id: character.id, action, expected_revision: Number(character.revision ?? 0) }), cache: 'no-store'
            });
            const raw = await response.text(); let data;
            try { data = JSON.parse(raw); } catch { throw new Error(`Character archive endpoint returned non-JSON data (HTTP ${response.status}).`); }
            if (!response.ok || !data.ok) throw new Error(data.error?.message || `${verb} failed.`);
            status.className = 'status success';
            status.textContent = action === 'delete' ? `${character.name} was archived. Its complete record is preserved and can be restored.` : `${character.name} was restored and remains disabled.`;
            await refreshCharacters(false);
            logActivity('info', 'Character administrative archive state changed', `${character.name}: ${action}`);
        } catch (error) {
            status.className = 'status error'; status.textContent = `${verb} failed: ${error.message}`;
            logActivity('error', 'Character archive action failed', error.stack || error.message);
            if (String(error.message).includes('revision conflict')) await refreshCharacters(false);
        }
    }

    function setCharacterSelectOptions(select, items, label) {
        const previous = select.value; select.replaceChildren();
        for (const item of items) {
            const option = document.createElement('option'); option.value = item.id; option.textContent = item.name; select.append(option);
        }
        if (items.some(item => item.id === previous)) select.value = previous;
        else if (items.length) select.selectedIndex = 0;
        if (!items.length) { const option=document.createElement('option'); option.value=''; option.textContent=label; select.append(option); }
    }

    function refreshCharacterLocationSelects(preserveWorld = true) {
        if (!characterAdminLocationOptions) return;
        const constellationSelect = document.getElementById('characterEditConstellation');
        const systemSelect = document.getElementById('characterEditSystem');
        const worldSelect = document.getElementById('characterEditWorld');
        const constellationId = constellationSelect.value;
        const priorSystem = systemSelect.value;
        const priorWorld = preserveWorld ? worldSelect.value : '';
        const systems = characterAdminLocationOptions.systems.filter(item => item.constellation_id === constellationId);
        setCharacterSelectOptions(systemSelect, systems, 'No systems in this constellation');
        if (systems.some(item => item.id === priorSystem)) systemSelect.value = priorSystem;
        const worlds = characterAdminLocationOptions.worlds.filter(item => item.system_id === systemSelect.value);
        setCharacterSelectOptions(worldSelect, worlds, 'No worlds in this system');
        if (worlds.some(item => item.id === priorWorld)) worldSelect.value = priorWorld;
    }

    async function openCharacterLocationEditor(character) {
        const status = document.getElementById('characterEditStatus');
        status.className = 'status'; status.textContent = 'Loading valid locations for this universe…';
        try {
            if (!characterAdminLocationOptions || characterAdminLocationOptions.universe_id !== currentUniverseId) {
                const response = await fetch('api/admin-character-options.php?universe_id=' + encodeURIComponent(currentUniverseId), { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
                const raw = await response.text(); let data;
                try { data = JSON.parse(raw); } catch { throw new Error(`Location options returned non-JSON data (HTTP ${response.status}).`); }
                if (!response.ok || !data.ok) throw new Error(data.error?.message || 'Could not load valid universe locations.');
                characterAdminLocationOptions = data;
            }
            characterAdminEditing = character;
            document.getElementById('characterLocationDialogTitle').textContent = 'Edit Character Location';
            document.getElementById('characterEditNameDisplay').textContent = `${character.name} · ${character.id} · Revision ${character.revision}`;
            const location = character.location || {};
            const constellationSelect = document.getElementById('characterEditConstellation');
            setCharacterSelectOptions(constellationSelect, characterAdminLocationOptions.constellations, 'No constellations available');
            if (characterAdminLocationOptions.constellations.some(item => item.id === location.constellation_id)) constellationSelect.value = location.constellation_id;
            refreshCharacterLocationSelects(false);
            const systemSelect = document.getElementById('characterEditSystem');
            if (characterAdminLocationOptions.systems.some(item => item.id === location.system_id)) systemSelect.value = location.system_id;
            refreshCharacterLocationSelects(false);
            const worldSelect = document.getElementById('characterEditWorld');
            if (characterAdminLocationOptions.worlds.some(item => item.id === location.world_id)) worldSelect.value = location.world_id;
            status.className = 'status info'; status.textContent = 'Select a Constellation, System and World. Saving performs an administrative relocation and cancels any active travel route.';
            document.getElementById('characterLocationDialog').hidden = false;
        } catch (error) {
            status.className = 'status error'; status.textContent = 'Could not open location editor: ' + error.message;
        }
    }

    async function saveCharacterLocation() {
        const character = characterAdminEditing;
        const status = document.getElementById('characterEditStatus');
        if (!character || !currentUniverseId) return;
        const payload = {
            universe_id: currentUniverseId,
            character_id: character.id,
            constellation_id: document.getElementById('characterEditConstellation').value,
            system_id: document.getElementById('characterEditSystem').value,
            world_id: document.getElementById('characterEditWorld').value,
            expected_revision: Number(character.revision ?? 0)
        };
        if (!payload.constellation_id || !payload.system_id || !payload.world_id) { status.className='status error'; status.textContent='Select a valid Constellation, System and World.'; return; }
        const button = document.getElementById('saveCharacterLocationButton'); button.disabled = true;
        status.className='status'; status.textContent='Saving character location…';
        try {
            const response = await fetch('api/admin-character-location.php', { method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json'}, body:JSON.stringify(payload), cache:'no-store' });
            const raw = await response.text(); let data;
            try { data = JSON.parse(raw); } catch { throw new Error(`Location update returned non-JSON data (HTTP ${response.status}).`); }
            if (!response.ok || !data.ok) throw new Error(data.error?.message || 'Character location could not be saved.');
            status.className='status success'; status.textContent='Location updated successfully.';
            await refreshCharacters(false);
            logActivity('info', 'Character relocated by administrator', `${character.name}: ${payload.constellation_id} / ${payload.system_id} / ${payload.world_id}`);
            document.getElementById('characterLocationDialog').hidden = true;
            characterAdminEditing = null;
        } catch (error) {
            status.className='status error'; status.textContent='Location update failed: ' + error.message;
            logActivity('error', 'Administrative character location update failed', error.stack || error.message);
            if (String(error.message).includes('revision conflict')) await refreshCharacters(false);
        } finally { button.disabled = false; }
    }

    async function refreshCharacters(resetPage = false) {
        const status = document.getElementById('characterAdminStatus');
        const legacyStatus = document.getElementById('characterStatus');
        if (resetPage) characterAdminPage = 1;
        if (!currentUniverseId) {
            loadedCharacters = []; characterAdminTotal = 0; characterAdminTotalPages = 1;
            document.getElementById('characterManagedUniverse').textContent = 'No universe selected.';
            status.className='status info'; status.textContent='Select a universe using Manage in the Universe tab before managing its characters.';
            document.getElementById('characterPageInfo').textContent='No universe selected';
            ['characterFirstPage','characterPreviousPage','characterNextPage','characterLastPage'].forEach(id => document.getElementById(id).disabled = true);
            populateCharacterChoices(); return;
        }
        const universeLabel = currentUniverseName || currentUniverseId;
        document.getElementById('characterManagedUniverse').textContent = `Managed universe: ${universeLabel} · ${currentUniverseId}`;
        status.className='status'; status.textContent='Loading characters for the managed universe…';
        try {
            const params = new URLSearchParams({ universe_id: currentUniverseId, page: String(characterAdminPage), q: document.getElementById('characterSearch').value.trim(), filter: document.getElementById('characterFilter').value });
            const response = await fetch('api/admin-characters.php?' + params.toString(), { headers:{'Accept':'application/json'}, cache:'no-store' });
            const raw = await response.text(); let data;
            try { data = JSON.parse(raw); } catch { throw new Error(`Character listing returned non-JSON data (HTTP ${response.status}).`); }
            if (!response.ok || !data.ok || !Array.isArray(data.characters) || !data.pagination) throw new Error(data.error?.message || 'Character listing failed.');
            loadedCharacters = data.characters;
            characterAdminPage = data.pagination.page;
            characterAdminTotalPages = data.pagination.total_pages;
            characterAdminTotal = data.pagination.total;
            populateCharacterChoices();
            const start = characterAdminTotal ? ((characterAdminPage - 1) * 50 + 1) : 0;
            const end = Math.min(characterAdminTotal, characterAdminPage * 50);
            document.getElementById('characterPageInfo').textContent = `Showing ${start}–${end} of ${characterAdminTotal.toLocaleString()} · Page ${characterAdminPage} of ${characterAdminTotalPages}`;
            document.getElementById('characterFirstPage').disabled = characterAdminPage <= 1;
            document.getElementById('characterPreviousPage').disabled = characterAdminPage <= 1;
            document.getElementById('characterNextPage').disabled = characterAdminPage >= characterAdminTotalPages;
            document.getElementById('characterLastPage').disabled = characterAdminPage >= characterAdminTotalPages;
            status.className='status success'; status.textContent = characterAdminTotal ? `Loaded ${data.characters.length} character(s) for ${universeLabel}.` : 'No characters found in this universe.';
            if (legacyStatus) legacyStatus.textContent = status.textContent;
            logActivity('info', 'Universe-scoped character listing refreshed', `${currentUniverseId} · ${characterAdminTotal} total · page ${characterAdminPage}/${characterAdminTotalPages}`);
        } catch (error) {
            status.className='status error'; status.textContent='Character listing failed: ' + error.message;
            if (legacyStatus) legacyStatus.textContent = status.textContent;
            logActivity('error', 'Universe-scoped character listing failed', error.stack || error.message);
        }
    }

    document.getElementById('refreshCharactersButton').addEventListener('click', () => refreshCharacters(true));
    document.getElementById('adminInventoryCharacter').addEventListener('change', loadAdminCharacterInventory);
    document.getElementById('adminInventoryRefresh').addEventListener('click', loadAdminCharacterInventory);
    document.getElementById('adminInventoryGrant').addEventListener('click', () => changeAdminCharacterInventory('grant'));
    document.getElementById('adminInventoryRemove').addEventListener('click', () => changeAdminCharacterInventory('remove'));
    document.getElementById('searchCharactersButton').addEventListener('click', () => refreshCharacters(true));
    document.getElementById('characterSearch').addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); refreshCharacters(true); } });
    document.getElementById('characterFilter').addEventListener('change', () => refreshCharacters(true));
    document.getElementById('characterFirstPage').addEventListener('click', () => { characterAdminPage=1; refreshCharacters(); });
    document.getElementById('characterPreviousPage').addEventListener('click', () => { if (characterAdminPage>1) { characterAdminPage--; refreshCharacters(); } });
    document.getElementById('characterNextPage').addEventListener('click', () => { if (characterAdminPage<characterAdminTotalPages) { characterAdminPage++; refreshCharacters(); } });
    document.getElementById('characterLastPage').addEventListener('click', () => { characterAdminPage=characterAdminTotalPages; refreshCharacters(); });
    document.getElementById('openAddCharacterButton').addEventListener('click', () => { document.getElementById('characterAddForm').hidden = false; document.getElementById('characterName').focus(); });
    document.getElementById('cancelAddCharacterButton').addEventListener('click', () => { document.getElementById('characterAddForm').hidden = true; });
    document.getElementById('characterEditConstellation').addEventListener('change', () => refreshCharacterLocationSelects(false));
    document.getElementById('characterEditSystem').addEventListener('change', () => refreshCharacterLocationSelects(false));
    document.getElementById('saveCharacterLocationButton').addEventListener('click', saveCharacterLocation);
    document.getElementById('closeCharacterLocationDialog').addEventListener('click', () => { document.getElementById('characterLocationDialog').hidden=true; characterAdminEditing=null; });
    document.getElementById('cancelCharacterLocationButton').addEventListener('click', () => { document.getElementById('characterLocationDialog').hidden=true; characterAdminEditing=null; });

    function logActivity(level, message, details = '') {
        const stamp = new Date().toLocaleTimeString();
        const line = '[' + stamp + '] ' + level.toUpperCase() + ' — ' + message + (details ? ' — ' + details : '');
        activityLog.textContent += '\n' + line;
        activityLog.scrollTop = activityLog.scrollHeight;
        if (level === 'error') console.error(line); else console.info(line);
    }
    document.getElementById('clearLogButton').addEventListener('click', () => { activityLog.textContent = 'Activity log cleared.'; });
    window.addEventListener('error', event => logActivity('error', 'Browser error', event.message + ' (' + event.filename + ':' + event.lineno + ')'));
    window.addEventListener('unhandledrejection', event => logActivity('error', 'Unhandled browser promise rejection', String(event.reason)));
    logActivity('info', 'Workbench ready');

    async function showResponse(response) {
        const text = await response.text();
        logActivity(response.ok ? 'info' : 'error', 'HTTP ' + response.status + ' ' + response.url, response.ok ? 'request completed' : 'request returned an error');
        let data;
        try { data = JSON.parse(text); } catch { data = { raw_response: text }; }
        output.textContent = JSON.stringify(data, null, 2);
        return { response, data };
    }

    document.getElementById('healthButton').addEventListener('click', async () => {
        healthStatus.textContent = 'Checking…';
        try {
            const result = await showResponse(await fetch('api/health.php', { headers: { 'Accept': 'application/json' } }));
            healthStatus.textContent = result.response.ok && result.data.ok ? 'Online — API responded successfully.' : 'The server responded, but reported a problem.';
            if (!result.response.ok || !result.data.ok) logActivity('error', 'Health check failed', JSON.stringify(result.data));
        } catch (error) {
            healthStatus.textContent = 'Request failed. Check Apache/PHP and the browser console.';
            output.textContent = String(error);
            logActivity('error', 'Create/load request threw an exception', String(error));
            logActivity('error', 'Preview request threw an exception', String(error));
            logActivity('error', 'Health request threw an exception', String(error));
        }
    });

    document.getElementById('previewButton').addEventListener('click', async () => {
        const seed = seedInput.value.trim();
        if (!seed) { universeStatus.textContent = 'Enter a seed first.'; return; }
        universeStatus.textContent = 'Generating preview…';
        try {
            const result = await showResponse(await fetch('api/universe-preview.php?seed=' + encodeURIComponent(seed)));
            universeStatus.textContent = result.response.ok ? 'Preview generated. Nothing was saved.' : 'Preview request failed.';
            if (!result.response.ok || !result.data.ok) logActivity('error', 'Universe preview failed', JSON.stringify(result.data));
        } catch (error) {
            universeStatus.textContent = 'Request failed. Check Apache/PHP and the browser console.';
            output.textContent = String(error);
        }
    });

    document.getElementById('qaButton').addEventListener('click', async () => {
        const button = document.getElementById('qaButton');
        const status = document.getElementById('qaStatus');
        const qaOutput = document.getElementById('qaOutput');
        button.disabled = true;
        status.textContent = 'Running isolated tests…';
        qaOutput.textContent = 'Please wait…';
        try {
            const response = await fetch('api/qa.php', { method: 'POST', headers: { 'Accept': 'application/json' } });
            const text = await response.text();
            let data;
            try { data = JSON.parse(text); } catch { data = { ok: false, error: { message: text || 'Invalid server response' } }; }
            logActivity(response.ok && data.ok ? 'info' : 'error', 'Automated QA', (data.passed ?? 0) + ' passed, ' + (data.failed ?? 0) + ' failed');
            qaOutput.textContent = JSON.stringify(data, null, 2);
            status.textContent = data.ok ? 'PASS — ' + data.passed + ' tests passed.' : 'FAIL — ' + (data.passed ?? 0) + ' passed, ' + (data.failed ?? 0) + ' failed. See results below.';
        } catch (error) {
            status.textContent = 'QA request failed.';
            qaOutput.textContent = String(error);
            logActivity('error', 'Automated QA request failed', String(error));
        } finally {
            button.disabled = false;
        }
    });

    async function loadMaintenanceReport(){const status=document.getElementById('maintenanceStatus'),output=document.getElementById('maintenanceOutput');status.textContent='Loading latest maintenance report…';try{const r=await fetch('api/maintenance-report.php',{headers:{'Accept':'application/json'},cache:'no-store'});const d=await r.json();if(!r.ok||!d.ok)throw new Error(d.error?.message||'Could not load report.');output.textContent=d.report?JSON.stringify(d.report,null,2):'No report exists yet. Run an integrity scan or wait for scheduled maintenance.';status.textContent=d.report?`Latest report: ${d.report.overall_status} · ${d.report.completed_at}`:'No report available.';}catch(e){status.textContent='Report load failed: '+e.message;}}
    document.getElementById('loadMaintenanceReportButton').addEventListener('click',loadMaintenanceReport);
    async function scanOrphanedContent() {
        const button=document.getElementById('scanOrphanedContentButton'), list=document.getElementById('orphanedContentList'), status=document.getElementById('maintenanceStatus');
        button.disabled=true; status.textContent='Scanning missing-item references and downstream recipe chains…'; list.replaceChildren();
        try {
            const data=await contentApiRequest('api/content-integrity-orphans.php',{}), scan=data.scan;
            if(scan.scan_errors?.length) throw new Error('Scan incomplete: '+scan.scan_errors.join(' | '));
            if(!scan.missing_items.length){list.textContent='No missing-item dependency chains were found.';status.textContent='Integrity dependency scan complete · 0 orphaned item groups.';return;}
            scan.missing_items.forEach(group=>{
                const article=document.createElement('article'), heading=document.createElement('strong'), detail=document.createElement('p'), chain=document.createElement('div'), action=document.createElement('button');
                heading.textContent=`Missing item: ${group.item_id}`;
                detail.textContent=`${group.dependency_count} dependent definition(s) across ${group.chain_item_ids.length} item(s) in the affected chain. Dependent item records to remove: ${group.chain_item_ids.filter(id=>id!==group.item_id).join(', ')||'none'}.`;
                group.definitions.forEach(dep=>{const row=document.createElement('div');row.textContent=`${'  '.repeat(dep.depth)}${dep.label||dep.id} (${dep.id}) · ${dep.type} · ${dep.file} · ${dep.field}`;chain.append(row);});
                action.type='button';action.textContent='Delete dependent definitions and sanitize chain';
                action.addEventListener('click',async()=>{
                    const summary=group.definitions.map(dep=>`${dep.label||dep.id} (${dep.id}) — ${dep.file}`).join('\n');
                    if(!confirm(`SANITIZE MISSING-ITEM CHAIN\n\nMissing item: ${group.item_id}\n\nThe listed dependent definitions AND downstream item records in this chain will be deleted. Character inventory references to any deleted chain item are removed; historical ledger entries are retained and marked. A backup is created.\n\n${summary}\n\nProceed?`))return;
                    action.disabled=true;status.textContent=`Sanitizing dependency chain for ${group.item_id}…`;
                    try {const result=await contentApiRequest('api/content-integrity-sanitize.php',{item_id:group.item_id});status.textContent=`Sanitized ${group.item_id}: ${result.result.deleted_definitions} dependent definitions and ${result.result.deleted_item_count} downstream item records deleted. Backup: ${result.result.backup_directory}`;logActivity('warning','Missing-item dependency chain sanitized',JSON.stringify(result.result));await scanOrphanedContent();}
                    catch(error){status.textContent='Sanitation failed: '+error.message;action.disabled=false;}
                });
                article.append(heading,detail,chain,action);list.append(article);
            });
            status.textContent=`Integrity dependency scan complete · ${scan.missing_items.length} missing-item group(s) found.`;
        } catch(error){status.textContent='Missing-item scan failed: '+error.message;list.textContent='No sanitation was performed.';}
        finally{button.disabled=false;}
    }
    document.getElementById('scanOrphanedContentButton').addEventListener('click',scanOrphanedContent);

    document.getElementById('runIntegrityButton').addEventListener('click',async()=>{const button=document.getElementById('runIntegrityButton'),status=document.getElementById('maintenanceStatus'),output=document.getElementById('maintenanceOutput');button.disabled=true;status.textContent='Running read-only integrity scan…';try{const r=await fetch('api/maintenance-run.php',{method:'POST',headers:{'Accept':'application/json'}});const d=await r.json();if(!r.ok||!d.ok)throw new Error(d.error?.message||'Integrity scan failed.');output.textContent=JSON.stringify(d.report,null,2);status.textContent=`${d.report.overall_status.toUpperCase()} · ${d.report.qa.finding_count} findings · report saved to storage/logs/maintenance/`;logActivity(d.report.overall_status==='failed'?'error':'info','Data integrity scan',`${d.report.qa.counts.error} errors, ${d.report.qa.counts.warning} warnings`);}catch(e){status.textContent='Integrity scan failed: '+e.message;logActivity('error','Data integrity scan failed',e.message);}finally{button.disabled=false;}});

    document.getElementById('explorationExampleButton').addEventListener('click', () => {
        const firstSystem = currentUniverseBaseline?.systems?.[0];
        if (!firstSystem || !firstSystem.id) {
            document.getElementById('stateStatus').textContent = 'Create / load a universe first so CORE knows its generated systems.';
            logActivity('error', 'Could not prepare exploration event', 'No loaded universe baseline is available');
            return;
        }
        document.getElementById('stateChange').value = JSON.stringify({ type: 'system_explored', system_id: firstSystem.id }, null, 2);
        document.getElementById('stateStatus').textContent = 'Prepared exploration event for ' + firstSystem.name + '. Confirm revision and append when ready.';
        logActivity('info', 'Exploration event prepared', firstSystem.name + ' (' + firstSystem.id + ')');
    });

    document.getElementById('stateUpdateButton').addEventListener('click', async () => {
        const status = document.getElementById('stateStatus');
        const universeId = document.getElementById('stateUniverseId').value.trim();
        const expectedRevision = Number(document.getElementById('stateRevision').value);
        let change;
        if (!universeId) { status.textContent = 'Create / load a universe or enter its ID first.'; return; }
        if (!Number.isSafeInteger(expectedRevision) || expectedRevision < 0) { status.textContent = 'Expected revision must be a non-negative integer.'; return; }
        try { change = JSON.parse(document.getElementById('stateChange').value); }
        catch (error) { status.textContent = 'Change JSON is invalid: ' + error.message; logActivity('error', 'State change JSON parse failed', String(error)); return; }
        if (!change || Array.isArray(change) || typeof change !== 'object') { status.textContent = 'Change must be a JSON object.'; return; }
        const button = document.getElementById('stateUpdateButton');
        button.disabled = true;
        status.textContent = 'Submitting revision-checked change…';
        try {
            const response = await fetch('api/universe-state.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ universe_id: universeId, expected_revision: expectedRevision, change })
            });
            const text = await response.text();
            let data;
            try { data = JSON.parse(text); } catch { data = { ok: false, error: { message: text || 'Invalid server response' } }; }
            output.textContent = JSON.stringify(data, null, 2);
            if (response.ok && data.ok) {
                document.getElementById('stateRevision').value = data.state.revision;
                currentUniverseState = { ...(currentUniverseState || {}), ...data.state };
                renderCharacterDashboard(loadedCharacters.find(item => item.id === document.getElementById('characterSelect').value) || null);
                status.textContent = 'Change saved. Current revision: ' + data.state.revision + '.';
                logActivity('info', 'Universe state updated', universeId + ' → revision ' + data.state.revision);
            } else {
                status.textContent = (data.error?.code || 'request_failed') + ': ' + (data.error?.message || 'State update failed.');
                logActivity('error', 'Universe state update failed', JSON.stringify(data));
            }
        } catch (error) {
            status.textContent = 'Request failed. Check the server and activity log.';
            logActivity('error', 'Universe state request failed', String(error));
        } finally { button.disabled = false; }
    });

    // The old all-universe character registry loader shared this function name and
    // overrode the managed-universe loader above through function-declaration hoisting.
    // The Characters Workbench is intentionally scoped to the universe selected with
    // Manage; all refresh paths must therefore use the single universe-scoped loader.
    document.getElementById('legacyRefreshCharactersButton')?.addEventListener('click', () => refreshCharacters(true));
    document.getElementById('characterViewActiveButton').addEventListener('click', () => { document.getElementById('characterFilter').value = 'enabled'; refreshCharacters(true); });
    document.getElementById('characterViewArchiveButton').addEventListener('click', () => { document.getElementById('characterFilter').value = 'deleted'; refreshCharacters(true); });
    document.getElementById('characterSelect').addEventListener('change', async () => {
        syncCharacterAdminSelection();
        const selected = loadedCharacters.find(item => item.id === document.getElementById('characterSelect').value);
        if (selected?.universe_id && selected.universe_id !== document.getElementById('characterUniverseId').value.trim()) {
            document.getElementById('characterUniverseId').value = selected.universe_id || '';
            document.getElementById('characterStatus').textContent = 'Selected character belongs to universe ' + selected.universe_id + '. Refresh its universe-scoped character list before using movement and lifecycle tools.';
            // Global inventory rows are intentionally sufficient for selecting and deleting; reload scoped records when possible.
            if (selected.revision !== undefined && selected.name) {
                document.getElementById('characterRevision').value = String(selected.revision ?? 0);
                updateCharacterDetails();
                return;
            }
            await refreshCharacters();
        }
        document.getElementById('characterRevision').value = document.getElementById('characterSelect').selectedOptions[0]?.dataset.revision ?? '0';
        updateCharacterDetails();
        populateSystemChoices();
    });
    document.getElementById('planRouteButton').addEventListener('click', async () => {
        const universeId = document.getElementById('characterUniverseId').value.trim();
        const characterId = document.getElementById('characterSelect').value;
        const destinationId = document.getElementById('routeDestinationSelect').value;
        const character = loadedCharacters.find(item => item.id === characterId);
        const status = document.getElementById('routeStatus');
        const routeOutput = document.getElementById('routeOutput');
        const fromId = character?.current_system_id || character?.location?.system_id || '';
        if (!universeId || !character || !fromId || !destinationId) { status.textContent = 'Create or load a universe, select a character, and choose a destination.'; return; }
        const button = document.getElementById('planRouteButton'); button.disabled = true; status.textContent = 'Planning shortest route…';
        try {
            const params = new URLSearchParams({ universe_id: universeId, from_system_id: fromId, to_system_id: destinationId });
            const response = await fetch('api/navigation-route.php?' + params.toString(), { headers: { 'Accept': 'application/json' } });
            const text = await response.text(); let data;
            try { data = JSON.parse(text); } catch { data = { ok: false, error: { message: text || 'Invalid server response' } }; }
            routeOutput.textContent = JSON.stringify(data, null, 2);
            if (response.ok && data.ok) {
                const labels = (data.path || []).map(step => step.name + ' (' + step.system_id + ')');
                status.textContent = data.hops === 0 ? 'Already at destination — 0 hops.' : 'Route planned: ' + data.hops + ' hop(s). ' + labels.join(' → ');
                logActivity('info', 'Route planned', data.hops + ' hop(s) from ' + fromId + ' to ' + destinationId);
            } else {
                status.textContent = (data.error?.code || 'route_failed') + ': ' + (data.error?.message || 'Route planning failed.');
                logActivity('error', 'Route planning failed', JSON.stringify(data));
            }
        } catch (error) { status.textContent = 'Route planning request failed.'; routeOutput.textContent = String(error); logActivity('error', 'Route planning request failed', String(error)); }
        finally { button.disabled = false; }
    });
    async function submitTravelAction(action) {
        const universeId = document.getElementById('characterUniverseId').value.trim();
        const characterId = document.getElementById('characterSelect').value;
        const destinationId = document.getElementById('routeDestinationSelect').value;
        const revision = Number(document.getElementById('characterRevision').value);
        const status = document.getElementById('travelProgressStatus');
        if (!universeId || !characterId) { status.textContent = 'Create or load a universe and select a character first.'; return; }
        if (!Number.isSafeInteger(revision) || revision < 0) { status.textContent = 'Expected character revision must be a non-negative integer.'; return; }
        if (action === 'start' && !destinationId) { status.textContent = 'Choose a route destination first.'; return; }
        const button = document.getElementById(action === 'start' ? 'startTravelButton' : 'advanceTravelButton');
        button.disabled = true;
        status.textContent = action === 'start' ? 'Starting travel route…' : 'Executing next jump…';
        try {
            const payload = { action, universe_id: universeId, character_id: characterId, expected_revision: revision };
            if (action === 'start') payload.destination_system_id = destinationId;
            const response = await fetch('api/character-travel.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(payload) });
            const text = await response.text(); let data;
            try { data = JSON.parse(text); } catch { data = { ok: false, error: { message: text || 'Invalid server response' } }; }
            document.getElementById('characterOutput').textContent = JSON.stringify(data, null, 2);
            if (!response.ok || !data.ok) {
                const failureMessage = (data.error?.code || 'travel_failed') + ': ' + (data.error?.message || 'Travel action failed.');
                logActivity('error', 'Character travel failed', JSON.stringify(data));
                // Refresh server state after conflicts/rejections so the revision and route
                // status shown in the Workbench cannot remain stale.
                await refreshCharacters();
                document.getElementById('characterSelect').value = characterId;
                const latestCharacter = loadedCharacters.find(item => item.id === characterId);
                if (latestCharacter) document.getElementById('characterRevision').value = String(latestCharacter.revision ?? 0);
                updateCharacterDetails();
                populateSystemChoices();
                status.textContent = failureMessage;
                return;
            }
            const character = data.character;
            await refreshCharacters();
            document.getElementById('characterSelect').value = characterId;
            document.getElementById('characterRevision').value = String(character.revision);
            updateCharacterDetails();
            populateSystemChoices();
            const progress = character.route_progress || {};
            const path = progress.path_system_ids || [];
            const names = new Map((currentUniverseBaseline?.systems || []).map(system => [system.id, system.name]));
            const routeText = path.map(id => (names.get(id) || id) + ' (' + id + ')').join(' → ');
            document.getElementById('routeOutput').textContent = JSON.stringify({ ok: true, travel_status: data.travel_status, character_id: characterId, current_system_id: character.current_system_id, revision: character.revision, route_progress: progress, route: routeText }, null, 2);
            status.textContent = data.travel_status === 'already_at_destination'
                ? 'Already at the selected destination. No jumps required.'
                : data.travel_status === 'route_completed'
                    ? 'Travel complete. Character reached ' + (names.get(character.current_system_id) || character.current_system_id) + '.'
                    : data.travel_status === 'route_started'
                        ? 'Travel started: ' + Math.max(0, path.length - 1) + ' jump(s). Click Travel next jump to execute one jump at a time.'
                        : 'Jump completed. ' + (progress.current_step_index || 0) + ' of ' + (progress.total_hops || 0) + ' jump(s) complete.';
            logActivity('info', 'Character travel ' + action, characterId + ' → ' + character.current_system_id + ' (' + data.travel_status + ', revision ' + character.revision + ')');
        } catch (error) {
            status.textContent = 'Travel request failed: ' + String(error);
            logActivity('error', 'Character travel request failed', String(error));
        } finally {
            if (action === 'start') {
                button.disabled = !document.getElementById('characterSelect').value;
            } else {
                const selectedCharacter = loadedCharacters.find(item => item.id === document.getElementById('characterSelect').value);
                // Do not leave a selected character with an apparently dead button. If no
                // route is active, the next click will return a visible explanation.
                button.disabled = !selectedCharacter;
            }
        }
    }
    document.getElementById('startTravelButton').addEventListener('click', () => submitTravelAction('start'));
    document.getElementById('advanceTravelButton').addEventListener('click', () => submitTravelAction('advance'));

    document.getElementById('moveCharacterButton').addEventListener('click', async () => {
        const universeId = document.getElementById('characterUniverseId').value.trim();
        const characterId = document.getElementById('characterSelect').value;
        const systemId = document.getElementById('characterSystemSelect').value;
        const revision = Number(document.getElementById('characterRevision').value);
        const status = document.getElementById('characterLocationStatus');
        if (!universeId || !characterId || !systemId) { status.textContent = 'Select a universe, character, and destination system first.'; return; }
        if (!Number.isSafeInteger(revision) || revision < 0) { status.textContent = 'Expected character revision must be a non-negative integer.'; return; }
        const button = document.getElementById('moveCharacterButton'); button.disabled = true; status.textContent = 'Updating character location…';
        try {
            const response = await fetch('api/character-location.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ universe_id: universeId, character_id: characterId, system_id: systemId, expected_revision: revision }) });
            const text = await response.text(); let data;
            try { data = JSON.parse(text); } catch { data = { ok: false, error: { message: text || 'Invalid server response' } }; }
            document.getElementById('characterOutput').textContent = JSON.stringify(data, null, 2);
            if (response.ok && data.ok) {
                status.textContent = data.movement_status === 'already_at_destination'
                    ? 'Character is already at this destination. Revision unchanged: ' + data.character.revision + '.'
                    : 'Character moved to ' + systemId + '. Revision: ' + data.character.revision + '.';
                await refreshCharacters();
                document.getElementById('characterSelect').value = characterId;
                document.getElementById('characterRevision').value = String(data.character.revision);
                logActivity('info', data.movement_status === 'already_at_destination' ? 'Character already at destination' : 'Character moved', characterId + ' → ' + systemId + ' (revision ' + data.character.revision + ')');
            } else {
                status.textContent = (data.error?.code || 'request_failed') + ': ' + (data.error?.message || 'Character move failed.');
                logActivity('error', 'Character move failed', JSON.stringify(data));
            }
        } catch (error) { status.textContent = 'Character move request failed.'; logActivity('error', 'Character move request failed', String(error)); }
        finally { button.disabled = false; }
    });
    document.getElementById('scanSystemButton').addEventListener('click', async () => {
        const universeId = document.getElementById('characterUniverseId').value.trim();
        const characterId = document.getElementById('characterSelect').value;
        const revision = Number(document.getElementById('characterRevision').value);
        const status = document.getElementById('characterScanStatus');
        if (!universeId || !characterId) { status.textContent = 'Create or load a universe and select a character first.'; return; }
        if (!Number.isSafeInteger(revision) || revision < 0) { status.textContent = 'Expected character revision must be a non-negative integer.'; return; }
        const button = document.getElementById('scanSystemButton'); button.disabled = true; status.textContent = 'Scanning current system and saving discoveries…';
        try {
            const response = await fetch('api/character-scan.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ universe_id: universeId, character_id: characterId, expected_revision: revision }) });
            const text = await response.text(); let data;
            try { data = JSON.parse(text); } catch { data = { ok: false, error: { message: text || 'Invalid server response' } }; }
            document.getElementById('characterOutput').textContent = JSON.stringify(data, null, 2);
            if (response.ok && data.ok) {
                const discoveries = data.scan?.discoveries || [];
                status.textContent = data.scan_status === 'already_scanned'
                    ? 'This system was already scanned. Returning ' + discoveries.length + ' saved discovery signal(s); revision unchanged at ' + data.character.revision + '.'
                    : 'Scan complete in ' + (data.scan?.system_name || data.scan?.system_id) + ': ' + discoveries.length + ' discovery signal(s). Character revision: ' + data.character.revision + '.';
                await refreshCharacters();
                document.getElementById('characterSelect').value = characterId;
                document.getElementById('characterRevision').value = String(data.character.revision);
                updateCharacterDetails();
                logActivity('info', 'System scan ' + data.scan_status, (data.scan?.system_name || data.scan?.system_id || '') + ' — ' + discoveries.length + ' discovery signal(s)');
            } else {
                status.textContent = (data.error?.code || 'request_failed') + ': ' + (data.error?.message || 'System scan failed.');
                logActivity('error', 'System scan failed', JSON.stringify(data));
            }
        } catch (error) { status.textContent = 'System scan request failed. Check the server and activity log.'; logActivity('error', 'System scan request failed', String(error)); }
        finally { button.disabled = !document.getElementById('characterSelect').value; }
    });

    document.getElementById('craftButton').addEventListener('click', async () => {
        const universeId = document.getElementById('characterUniverseId').value.trim();
        const characterId = document.getElementById('characterSelect').value;
        const recipeId = document.getElementById('craftRecipe').value;
        const quantity = Number(document.getElementById('craftQuantity').value);
        const revision = Number(document.getElementById('characterRevision').value);
        const status = document.getElementById('craftStatus');
        if (!universeId || !characterId) { status.textContent = 'Load a universe and select a character before crafting.'; return; }
        if (!Number.isSafeInteger(quantity) || quantity < 1 || quantity > 10) { status.textContent = 'Craft batches must be a whole number from 1 to 10.'; return; }
        if (!Number.isSafeInteger(revision) || revision < 0) { status.textContent = 'Expected character revision must be a non-negative integer.'; return; }
        const button = document.getElementById('craftButton'); button.disabled = true; status.textContent = 'Crafting…';
        try {
            const response = await fetch('api/character-craft.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ universe_id: universeId, character_id: characterId, recipe_id: recipeId, quantity, expected_revision: revision }) });
            const text = await response.text(); let data;
            try { data = JSON.parse(text); } catch { data = { ok: false, error: { message: text || 'Invalid server response' } }; }
            document.getElementById('characterOutput').textContent = JSON.stringify(data, null, 2);
            if (response.ok && data.ok) {
                const recipe = data.recipe;
                status.textContent = 'Crafted ' + recipe.output.quantity + ' ' + recipe.output.label + ' using ' + recipe.label + '. Character revision: ' + data.character.revision + '.';
                logActivity('info', 'Crafting completed', recipe.label + ' × ' + recipe.quantity + '; output ' + recipe.output.quantity + ' ' + recipe.output.label);
                await refreshCharacters(); document.getElementById('characterSelect').value = characterId;
                document.getElementById('characterRevision').value = String(data.character.revision); updateCharacterDetails();
            } else {
                status.textContent = (data.error?.code || 'crafting_failed') + ': ' + (data.error?.message || 'Crafting failed.');
                logActivity('error', 'Crafting rejected', JSON.stringify(data));
                if (response.status === 409) { await refreshCharacters(); document.getElementById('characterSelect').value = characterId; const latest = loadedCharacters.find(item => item.id === characterId); if (latest) document.getElementById('characterRevision').value = String(latest.revision ?? 0); updateCharacterDetails(); }
            }
        } catch (error) { status.textContent = 'Crafting request failed: ' + error.message; logActivity('error', 'Crafting request failed', error.stack || error.message); }
        finally { button.disabled = !document.getElementById('characterSelect').value; }
    });

    document.getElementById('fitModuleButton').addEventListener('click', async () => {
        const universeId = document.getElementById('characterUniverseId').value.trim();
        const characterId = document.getElementById('characterSelect').value;
        const moduleId = document.getElementById('fitModule').value;
        const revision = Number(document.getElementById('characterRevision').value);
        const status = document.getElementById('fitModuleStatus');
        if (!universeId || !characterId) { status.textContent = 'Load a universe and select a character before fitting a module.'; return; }
        if (!Number.isSafeInteger(revision) || revision < 0) { status.textContent = 'Expected character revision must be a non-negative integer.'; return; }
        const button = document.getElementById('fitModuleButton'); button.disabled = true; status.textContent = 'Installing ship module…';
        try {
            const response = await fetch('api/character-fit.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ universe_id: universeId, character_id: characterId, module_id: moduleId, expected_revision: revision }) });
            const text = await response.text(); let data;
            try { data = JSON.parse(text); } catch { data = { ok: false, error: { message: text || 'Invalid server response' } }; }
            document.getElementById('characterOutput').textContent = JSON.stringify(data, null, 2);
            if (response.ok && data.ok) {
                status.textContent = 'Installed ' + data.module.label + ' in the ' + data.module.slot + ' slot. Character revision: ' + data.character.revision + '.';
                logActivity('info', 'Ship module installed', data.module.label + ' (' + data.module.slot + ')');
                await refreshCharacters(); document.getElementById('characterSelect').value = characterId;
                document.getElementById('characterRevision').value = String(data.character.revision); updateCharacterDetails();
            } else {
                status.textContent = (data.error?.code || 'fitting_failed') + ': ' + (data.error?.message || 'Module installation failed.');
                logActivity('error', 'Ship fitting rejected', JSON.stringify(data));
                if (response.status === 409) { await refreshCharacters(); document.getElementById('characterSelect').value = characterId; const latest = loadedCharacters.find(item => item.id === characterId); if (latest) document.getElementById('characterRevision').value = String(latest.revision ?? 0); updateCharacterDetails(); }
            }
        } catch (error) { status.textContent = 'Ship fitting request failed: ' + error.message; logActivity('error', 'Ship fitting request failed', error.stack || error.message); }
        finally { button.disabled = !document.getElementById('characterSelect').value; }
    });

    document.getElementById('characterScanResults').addEventListener('click', async event => {
        const button = event.target.closest('button.investigate-discovery');
        if (!button) return;
        const universeId = document.getElementById('characterUniverseId').value.trim();
        const characterId = document.getElementById('characterSelect').value;
        const revision = Number(document.getElementById('characterRevision').value);
        const status = document.getElementById('characterScanStatus');
        const discoveryId = button.dataset.discoveryId || '';
        if (!universeId || !characterId || !discoveryId) { status.textContent = 'Load a universe, select a character, and choose a saved discovery.'; return; }
        if (!Number.isSafeInteger(revision) || revision < 0) { status.textContent = 'Expected character revision must be a non-negative integer.'; return; }
        button.disabled = true;
        status.textContent = 'Investigating discovery…';
        try {
            const response = await fetch('api/character-discovery-investigate.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ universe_id: universeId, character_id: characterId, discovery_id: discoveryId, expected_revision: revision }) });
            const text = await response.text(); let data;
            try { data = JSON.parse(text); } catch { data = { ok: false, error: { message: text || 'Invalid server response' } }; }
            document.getElementById('characterOutput').textContent = JSON.stringify(data, null, 2);
            if (response.ok && data.ok) {
                status.textContent = data.investigation_status === 'already_investigated' ? 'This discovery was already investigated. Saved result returned; inventory unchanged; revision unchanged at ' + data.character.revision + '.' : 'Investigation complete: ' + (data.discovery.label || data.discovery.id) + '. Recovered +' + (data.reward?.quantity ?? 0) + ' ' + (data.reward?.label || 'resource') + '. Character revision: ' + data.character.revision + '.';
                logActivity('info', 'Discovery ' + data.investigation_status, (data.discovery.label || discoveryId) + ' — ' + (data.discovery.outcome || 'saved') + (data.reward ? '; reward +' + data.reward.quantity + ' ' + data.reward.label : ''));
                await refreshCharacters();
                document.getElementById('characterSelect').value = characterId;
                document.getElementById('characterRevision').value = String(data.character.revision);
                updateCharacterDetails();
            } else {
                status.textContent = (data.error?.code || 'investigation_failed') + ': ' + (data.error?.message || 'Discovery investigation failed.');
                logActivity('error', 'Discovery investigation failed', JSON.stringify(data));
                if (response.status === 409) {
                    await refreshCharacters();
                    document.getElementById('characterSelect').value = characterId;
                    const latest = loadedCharacters.find(item => item.id === characterId);
                    if (latest) document.getElementById('characterRevision').value = String(latest.revision ?? 0);
                    updateCharacterDetails();
                }
            }
        } catch (error) {
            status.textContent = 'Discovery investigation request failed. Check the server and activity log.';
            logActivity('error', 'Discovery investigation request failed', String(error));
        } finally {
            const selected = loadedCharacters.find(item => item.id === document.getElementById('characterSelect').value);
            button.disabled = !selected;
        }
    });

    async function applyCharacterLifecycle(action) {
        const universeId = document.getElementById('characterUniverseId').value.trim();
        const characterId = document.getElementById('characterSelect').value;
        const character = loadedCharacters.find(item => item.id === characterId);
        const status = document.getElementById('characterLifecycleStatus');
        const revision = Number(document.getElementById('characterRevision').value);
        if (!character) { status.textContent = 'Select a character first.'; return; }
        const assignedUniverseId = String(character.universe_id || '');
        if (universeId && assignedUniverseId && universeId !== assignedUniverseId) { status.textContent = 'The selected character belongs to a different universe. Refresh the registry and select it again.'; return; }
        if (!Number.isSafeInteger(revision) || revision < 0) { status.textContent = 'Expected character revision must be a non-negative integer.'; return; }
        const labels = {disable:'Disable', enable:'Enable', lock:'Lock', unlock:'Unlock'};
        if (!window.confirm(labels[action] + ' character ' + character.name + '? This preserves all character data and can be reversed.')) return;
        const buttons = ['disableCharacterButton','enableCharacterButton','lockCharacterButton','unlockCharacterButton'].map(id => document.getElementById(id));
        buttons.forEach(button => button.disabled = true);
        status.textContent = labels[action] + 'ing character…';
        try {
            const response = await fetch('api/character-lifecycle.php', {method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json'}, body:JSON.stringify({universe_id:universeId, character_id:characterId, action, expected_revision:revision})});
            const text = await response.text(); let data;
            try { data = JSON.parse(text); } catch { data = {ok:false,error:{message:text || 'Invalid server response'}}; }
            if (response.ok && data.ok) {
                await refreshCharacters(); selectCharacterIfPresent(characterId);
                const updated = loadedCharacters.find(item => item.id === characterId);
                status.textContent = labels[action] + ' complete. ' + (updated?.lifecycle?.enabled === false ? 'Character disabled' : 'Character enabled') + '; ' + (updated?.lifecycle?.locked === true ? 'locked.' : 'unlocked.');
                logActivity('info', 'Character lifecycle changed', character.name + ': ' + action + ' (' + data.lifecycle_status + ')');
            } else {
                status.textContent = (data.error?.code || 'character_lifecycle_failed') + ': ' + (data.error?.message || 'Lifecycle update failed.');
                logActivity('error', 'Character lifecycle action rejected', JSON.stringify(data));
                if (response.status === 409) { await refreshCharacters(); selectCharacterIfPresent(characterId); }
            }
        } catch (error) {
            status.textContent = 'Character lifecycle request failed. Check the server and activity log.';
            logActivity('error', 'Character lifecycle request failed', error.stack || error.message);
        } finally { updateCharacterDetails(); }
    }
    document.getElementById('disableCharacterButton').addEventListener('click', () => applyCharacterLifecycle('disable'));
    document.getElementById('enableCharacterButton').addEventListener('click', () => applyCharacterLifecycle('enable'));
    document.getElementById('lockCharacterButton').addEventListener('click', () => applyCharacterLifecycle('lock'));
    document.getElementById('unlockCharacterButton').addEventListener('click', () => applyCharacterLifecycle('unlock'));

    function selectCharacterIfPresent(characterId) {
        const select = document.getElementById('characterSelect');
        if (loadedCharacters.some(item => item.id === characterId)) select.value = characterId;
        document.getElementById('characterRevision').value = select.selectedOptions[0]?.dataset.revision ?? '0';
        updateCharacterDetails(); populateSystemChoices();
    }

    document.getElementById('createCharacterButton').addEventListener('click', async () => {
        const universeId = document.getElementById('characterUniverseId').value.trim();
        const name = document.getElementById('characterName').value.trim();
        const role = document.getElementById('characterRole').value.trim() || 'Explorer';
        const status = document.getElementById('characterStatus');
        if (!universeId) { status.textContent = 'Manage a universe first.'; return; }
        if (!name) { status.textContent = 'Enter a character name.'; return; }
        const button = document.getElementById('createCharacterButton');
        button.disabled = true;
        status.textContent = 'Creating character…';
        try {
            const response = await fetch('api/admin-character-create.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ universe_id: currentUniverseId, name, role })
            });
            const text = await response.text();
            let data;
            try { data = JSON.parse(text); } catch { data = { ok: false, error: { message: text || 'Invalid server response' } }; }
            document.getElementById('characterOutput').textContent = JSON.stringify(data, null, 2);
            status.textContent = response.ok && data.ok ? 'Character created: ' + data.character.name + ' (' + data.character.id + ').' : (data.error?.message || 'Character creation failed.');
            logActivity(response.ok && data.ok ? 'info' : 'error', 'Character creation', status.textContent);
            if (response.ok && data.ok) {
                await refreshCharacters(true);
                document.getElementById('characterAddForm').hidden = true;
                document.getElementById('characterName').value = '';
                document.getElementById('characterSelect').value = data.character.id;
                document.getElementById('characterRevision').value = String(data.character.revision ?? 0);
                updateCharacterDetails();
                populateSystemChoices();
            }
        } catch (error) {
            status.textContent = 'Character request failed.';
            document.getElementById('characterOutput').textContent = String(error);
            logActivity('error', 'Character creation request failed', String(error));
        } finally { button.disabled = false; }
    });

    function updateUniverseLifecycleControls() {
        const hasUniverse = Boolean(currentUniverseId);
        const enabled = currentUniverseLifecycle.enabled !== false;
        const locked = currentUniverseLifecycle.locked === true;
        const revision = Number(currentUniverseLifecycle.revision || 0);
        const revisionInput = document.getElementById('universeLifecycleRevision');
        if (revisionInput) revisionInput.value = String(revision);
        const status = document.getElementById('universeLifecycleStatus');
        if (status) status.textContent = hasUniverse
            ? `${currentUniverseName || currentUniverseId} (${currentUniverseId}) · ${enabled ? 'Enabled' : 'DISABLED'} · ${locked ? 'LOCKED' : 'Unlocked'}. Other universes remain independently configurable.`
            : 'No universe selected. Choose a row above. Universe-dependent tabs remain disabled until selection.';
        const context = document.getElementById('selectedUniverseContext');
        if (context) context.textContent = hasUniverse
            ? `Selected universe: ${currentUniverseName || currentUniverseId} · ${currentUniverseId} · ${enabled ? 'Enabled' : 'Disabled'} · ${locked ? 'Locked' : 'Unlocked'}`
            : 'No universe selected · Select one in Universe Management to unlock universe-dependent work areas.';
        const stateId = document.getElementById('stateUniverseId');
        const characterId = document.getElementById('characterUniverseId');
        if (stateId) stateId.value = currentUniverseId;
        if (characterId) characterId.value = currentUniverseId;
        const stateUpdate = document.getElementById('stateUpdateButton');
        const explorationButton = document.getElementById('explorationExampleButton');
        if (stateUpdate) stateUpdate.disabled = !hasUniverse;
        if (explorationButton) explorationButton.disabled = !hasUniverse || !currentUniverseBaseline?.systems?.length;
        updateUniverseDependentTabs();
        renderCharacterDashboard(null);
    }

    async function refreshUniverseListing(resetPage = false) {
        if (resetPage) universeListPage = 1;
        const rows = document.getElementById('universeRows');
        const status = document.getElementById('universeListStatus');
        const search = document.getElementById('universeSearch')?.value.trim() || '';
        const filter = document.getElementById('universeFilter')?.value || 'all';
        status.className = 'status';
        status.textContent = 'Loading saved universes…';
        try {
            const params = new URLSearchParams({ page: String(universeListPage), q: search, filter });
            const response = await fetch('api/universes.php?' + params.toString(), { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.error?.message || `Universe listing failed (HTTP ${response.status}).`);
            rows.replaceChildren();
            if (!data.universes.length) {
                const tr = document.createElement('tr'), td = document.createElement('td');
                td.colSpan = 6; td.className = 'universe-empty';
                td.textContent = data.pagination.total === 0 && !search && filter === 'all' ? 'No saved universes yet. Create one below.' : 'No universes match this search or filter.';
                tr.append(td); rows.append(tr);
            }
            data.universes.forEach(universe => rows.append(createUniverseRow(universe)));
            universeListPage = data.pagination.page;
            universeListTotalPages = data.pagination.total_pages;
            universeListTotal = data.pagination.total;
            const start = universeListTotal === 0 ? 0 : ((universeListPage - 1) * data.pagination.per_page) + 1;
            const finish = Math.min(universeListTotal, universeListPage * data.pagination.per_page);
            document.getElementById('universePageInfo').textContent = `Showing ${start}–${finish} of ${universeListTotal} universes · Page ${universeListPage} of ${universeListTotalPages}`;
            document.getElementById('universeFirstPage').disabled = universeListPage <= 1;
            document.getElementById('universePreviousPage').disabled = universeListPage <= 1;
            document.getElementById('universeNextPage').disabled = universeListPage >= universeListTotalPages;
            document.getElementById('universeLastPage').disabled = universeListPage >= universeListTotalPages;
            status.className = 'status success';
            status.textContent = `Loaded ${data.universes.length} universe(s) on this page. Multiple universes can be enabled independently.`;
        } catch (error) {
            rows.replaceChildren();
            const tr = document.createElement('tr'), td = document.createElement('td'); td.colSpan = 6; td.textContent = 'Universe listing could not be loaded: ' + error.message; tr.append(td); rows.append(tr);
            status.className = 'status error'; status.textContent = 'Universe listing failed: ' + error.message;
            logActivity('error', 'Universe listing failed', error.stack || error.message);
        }
    }

    function createUniverseRow(universe) {
        const tr = document.createElement('tr');
        tr.className = 'universe-row' + (universe.id === currentUniverseId ? ' is-selected' : '');
        tr.dataset.universeId = universe.id;
        const nameCell = document.createElement('td');
        const select = document.createElement('button'); select.type = 'button'; select.className = 'universe-select-button';
        select.textContent = universe.name || universe.id; select.title = 'Select ' + (universe.name || universe.id);
        select.addEventListener('click', event => { event.preventDefault(); selectWorkbenchUniverse(universe.id); });
        const id = document.createElement('span'); id.className = 'universe-id'; id.textContent = universe.id;
        nameCell.append(select, id);

        const seedCell = document.createElement('td'); seedCell.className = 'universe-seed-cell';
        const seed = document.createElement('code'); seed.className = 'universe-seed'; seed.textContent = universe.seed || '—'; seed.title = universe.seed || ''; seedCell.append(seed);
        if (universe.seed) {
            const copySeed = document.createElement('button'); copySeed.type = 'button'; copySeed.className = 'universe-inline-action'; copySeed.textContent = 'Copy'; copySeed.setAttribute('aria-label', 'Copy seed for ' + (universe.name || universe.id));
            copySeed.addEventListener('click', async () => {
                try { await navigator.clipboard.writeText(universe.seed); copySeed.textContent = 'Copied'; }
                catch { seed.classList.add('is-copyable'); const range = document.createRange(); range.selectNodeContents(seed); const selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range); copySeed.textContent = 'Select seed'; }
            });
            seedCell.append(copySeed);
        }
        const shareCell = document.createElement('td'); shareCell.className = 'universe-share-cell';
        const revealed = revealedUniverseShareCodes.get(universe.id);
        if (revealed) {
            const code = document.createElement('code'); code.className = 'universe-share-code'; code.textContent = revealed;
            const copy = document.createElement('button'); copy.type = 'button'; copy.className = 'universe-inline-action'; copy.textContent = 'Copy';
            copy.addEventListener('click', async () => {
                try { await navigator.clipboard.writeText(revealed); copy.textContent = 'Copied'; }
                catch { code.classList.add('is-copyable'); const range = document.createRange(); range.selectNodeContents(code); const selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range); copy.textContent = 'Select code'; }
            });
            shareCell.append(code, copy);
        } else {
            const label = document.createElement('span'); label.className = 'universe-share-state';
            label.textContent = universe.share_code_available ? 'Generated · hidden' : 'Not generated';
            shareCell.append(label);
        }
        const shareButton = document.createElement('button'); shareButton.type = 'button'; shareButton.className = 'universe-inline-action';
        shareButton.textContent = revealed ? 'Rotate' : (universe.share_code_available ? 'Rotate / reveal' : 'Generate');
        shareButton.addEventListener('click', () => generateUniverseShareCode(universe.id, shareButton));
        shareCell.append(shareButton);

        const statusCell = document.createElement('td'); statusCell.className = 'universe-status-cell';
        const enabled = universe.lifecycle?.enabled !== false; const locked = universe.lifecycle?.locked === true;
        const enabledBadge = document.createElement('span'); enabledBadge.className = 'universe-state-badge ' + (enabled ? 'is-enabled' : 'is-disabled'); enabledBadge.textContent = enabled ? 'Enabled' : 'Disabled';
        const lockBadge = document.createElement('span'); lockBadge.className = 'universe-state-badge ' + (locked ? 'is-locked' : 'is-unlocked'); lockBadge.textContent = locked ? 'Locked' : 'Unlocked';
        statusCell.append(enabledBadge, lockBadge);

        const manageCell = document.createElement('td'); manageCell.className = 'universe-manage-cell';
        const manageButton = document.createElement('button'); manageButton.type = 'button';
        manageButton.className = 'universe-manage-button' + (universe.id === currentUniverseId ? ' is-current' : '');
        manageButton.textContent = universe.id === currentUniverseId ? 'Managing' : 'Manage';
        manageButton.setAttribute('aria-pressed', universe.id === currentUniverseId ? 'true' : 'false');
        manageButton.title = 'Select ' + (universe.name || universe.id) + ' for Workbench administration. This does not change player access.';
        manageButton.addEventListener('click', event => { event.preventDefault(); event.stopPropagation(); selectWorkbenchUniverse(universe.id, manageButton); });
        manageCell.append(manageButton);

        const actionsCell = document.createElement('td'); actionsCell.className = 'universe-actions-cell';
        const lifecycleAction = enabled ? 'disable' : 'enable';
        const lockAction = locked ? 'unlock' : 'lock';
        const stateButton = document.createElement('button'); stateButton.type = 'button'; stateButton.className = 'universe-icon-action'; stateButton.title = enabled ? 'Disable universe' : 'Enable universe'; stateButton.setAttribute('aria-label', stateButton.title);
        stateButton.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        stateButton.innerHTML = enabled
            ? '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2.5" y="6" width="19" height="12" rx="6"/><circle cx="15" cy="12" r="3.6"/></svg>'
            : '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2.5" y="6" width="19" height="12" rx="6"/><circle cx="9" cy="12" r="3.6"/></svg>';
        stateButton.addEventListener('click', () => updateUniverseRowLifecycle(universe, lifecycleAction));
        const lockButton = document.createElement('button'); lockButton.type = 'button'; lockButton.className = 'universe-icon-action'; lockButton.title = locked ? 'Unlock universe' : 'Lock universe'; lockButton.setAttribute('aria-label', lockButton.title);
        lockButton.setAttribute('aria-pressed', locked ? 'true' : 'false');
        lockButton.innerHTML = locked ? '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="1.5"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>' : '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="1.5"/><path d="M8 10V7a4 4 0 0 1 7.7-1.5"/></svg>';
        lockButton.addEventListener('click', () => updateUniverseRowLifecycle(universe, lockAction));
        actionsCell.append(stateButton, lockButton);

        tr.append(nameCell, seedCell, shareCell, statusCell, manageCell, actionsCell);
        return tr;
    }

    async function selectWorkbenchUniverse(universeId, triggerButton = null) {
        const status = document.getElementById('universeListStatus');
        const previousLabel = triggerButton?.textContent || '';
        if (triggerButton) { triggerButton.disabled = true; triggerButton.textContent = 'Loading…'; }
        status.className = 'status'; status.textContent = 'Loading universe for Workbench administration…';
        try {
            const response = await fetch('api/universe-manage.php?universe_id=' + encodeURIComponent(universeId), {
                headers: { 'Accept': 'application/json' }, cache: 'no-store'
            });
            const raw = await response.text();
            let data;
            try { data = JSON.parse(raw); }
            catch { throw new Error('The Workbench selection endpoint returned non-JSON data (HTTP ' + response.status + ').'); }
            if (!response.ok || !data.ok || !data.universe || data.universe.id !== universeId) {
                throw new Error(data.error?.message || 'The selected universe could not be loaded for administration.');
            }
            // Administrative selection is deliberately independent from player enable/lock state.
            await applySelectedUniverse(data.universe);
            const playerAccess = data.player_access || {};
            status.className = 'status success';
            status.textContent = 'Managing ' + (currentUniverseName || currentUniverseId) + '. Admin tools are available; player access is ' +
                (playerAccess.enabled === false ? 'disabled' : 'enabled') + ' and ' +
                (playerAccess.locked === true ? 'locked' : 'unlocked') + '. No player-access setting was changed.';
            await refreshUniverseListing();
            logActivity('info', 'Workbench universe selected for administration', currentUniverseId + ' (player access unchanged)');
        } catch (error) {
            status.className = 'status error'; status.textContent = 'Universe could not be selected for Workbench management: ' + error.message;
            logActivity('error', 'Workbench universe selection failed', error.stack || error.message);
        } finally {
            if (triggerButton?.isConnected) {
                triggerButton.disabled = false;
                triggerButton.textContent = previousLabel;
            }
        }
    }

    let worldGenerationInspection = null;
    async function readWorldMaintenanceResponse(response) {
        const raw = await response.text();
        let data;
        try { data = JSON.parse(raw); }
        catch (_) {
            const preview = raw.replace(/\s+/g, ' ').slice(0, 180);
            throw new Error(`World maintenance API returned a non-JSON response (HTTP ${response.status}). Check the Apache rewrite rule for /api/admin/world-generation. Response: ${preview || '(empty response)'}`);
        }
        if (!response.ok || !data.ok) throw new Error(data.error?.message || `World maintenance request failed (HTTP ${response.status}).`);
        return data;
    }
    function worldMaintenanceStatus(message, kind='') {
        const el=document.getElementById('worldGenerationMaintenanceStatus'); if(!el)return;
        el.className='status'+(kind?' '+kind:''); el.textContent=message;
    }
    function populateWorldMaintenanceSystems() {
        const select=document.getElementById('worldMaintenanceSystem'); if(!select)return;
        select.replaceChildren(new Option('Select a system',''));
        for(const system of (currentUniverseBaseline?.systems||[])) select.add(new Option(`${system.name||system.id} (${system.id})`,system.id));
        document.getElementById('worldMaintenanceWorld')?.replaceChildren(new Option('Select a world',''));
        worldGenerationInspection=null;
        worldMaintenanceStatus(currentUniverseId?'Select a system and world, then inspect.':'Select a universe with Manage first.');
        document.getElementById('worldGenerationMaintenanceReport').textContent='';
    }
    async function loadWorldMaintenanceWorlds() {
        const systemId=document.getElementById('worldMaintenanceSystem').value;
        const worldSelect=document.getElementById('worldMaintenanceWorld'); worldSelect.replaceChildren(new Option('Loading…',''));
        if(!currentUniverseId||!systemId){worldSelect.replaceChildren(new Option('Select a world',''));return;}
        const url=`api/admin/world-generation?universe_id=${encodeURIComponent(currentUniverseId)}&system_id=${encodeURIComponent(systemId)}`;
        const response=await fetch(url,{cache:'no-store',headers:{Accept:'application/json'}}); const data=await readWorldMaintenanceResponse(response);
        worldSelect.replaceChildren(new Option('Select a world',''));
        for(const world of data.worlds||[])worldSelect.add(new Option(`${world.name} (${world.id})`,world.id));
    }
    async function inspectWorldGeneration() {
        if(!currentUniverseId)throw new Error('Select a universe first.');
        const systemId=document.getElementById('worldMaintenanceSystem').value, worldId=document.getElementById('worldMaintenanceWorld').value;
        if(!systemId||!worldId)throw new Error('Select both a system and a world.');
        const url=`api/admin/world-generation?universe_id=${encodeURIComponent(currentUniverseId)}&system_id=${encodeURIComponent(systemId)}&world_id=${encodeURIComponent(worldId)}`;
        const response=await fetch(url,{cache:'no-store',headers:{Accept:'application/json'}});const data=await readWorldMaintenanceResponse(response);
        worldGenerationInspection={...data.inspection,universe_id:currentUniverseId,system_id:systemId,world_id:worldId};
        document.getElementById('worldGenerationMaintenanceReport').textContent=JSON.stringify(worldGenerationInspection,null,2);
        worldMaintenanceStatus(`Inspected ${worldId}. Generation revision ${worldGenerationInspection.generation_revision}. Repair scope: selected world only.`, 'success');
        return worldGenerationInspection;
    }
    async function runWorldGenerationMaintenance(mode) {
        let inspection=worldGenerationInspection;
        if(!inspection||inspection.world_id!==document.getElementById('worldMaintenanceWorld').value)inspection=await inspectWorldGeneration();
        const action=mode==='repair_missing'?'repair missing generated assets':'regenerate the procedural baseline';
        const warning=mode==='regenerate'?' Existing generated terrain/geography/climate will be replaced, but authored terrain modifications will be retained.':' Only missing or invalid generated assets will be created; valid assets remain unchanged.';
        if(!confirm(`Confirm ${action} for ${inspection.world.name} (${inspection.world_id})? ONLY THIS SELECTED WORLD will be modified; sibling worlds in the system will not be touched. A snapshot and history record will be created when changes are needed.${warning} Character and player records will not be modified.`))return;
        const response=await fetch('api/admin/world-generation',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({mode,universe_id:currentUniverseId,system_id:inspection.system_id,world_id:inspection.world_id,expected_revision:inspection.generation_revision})});
        const data=await readWorldMaintenanceResponse(response);
        worldGenerationInspection=null;
        await inspectWorldGeneration();
        document.getElementById('worldGenerationMaintenanceReport').textContent=JSON.stringify({result:data.result,inspection:worldGenerationInspection},null,2);
        const repaired=(data.result.repaired_assets||[]).join(', ') || 'none';
        const summary=data.result.changed===false
          ? `No changes were necessary for ${inspection.world.name}: ${data.result.message}`
          : `Completed ${mode==='repair_missing'?'repair':'regeneration'} for ${inspection.world.name}. Repaired: ${repaired}. New revision ${data.result.revision}. Snapshot ${data.result.snapshot_id}. Only this world was targeted.`;
        worldMaintenanceStatus(summary,'success');
    }
    document.getElementById('worldMaintenanceSystem')?.addEventListener('change',()=>{worldGenerationInspection=null;loadWorldMaintenanceWorlds().catch(e=>worldMaintenanceStatus(e.message,'error'));});
    document.getElementById('worldMaintenanceWorld')?.addEventListener('change',()=>{worldGenerationInspection=null;});
    document.getElementById('inspectWorldGenerationButton')?.addEventListener('click',()=>inspectWorldGeneration().catch(e=>worldMaintenanceStatus(e.message,'error')));
    document.getElementById('repairWorldGenerationButton')?.addEventListener('click',()=>runWorldGenerationMaintenance('repair_missing').catch(e=>worldMaintenanceStatus(e.message,'error')));
    document.getElementById('regenerateWorldButton')?.addEventListener('click',()=>runWorldGenerationMaintenance('regenerate').catch(e=>worldMaintenanceStatus(e.message,'error')));

    async function applySelectedUniverse(universe) {
        currentUniverseBaseline = universe.baseline || null;
        currentUniverseState = universe.state || null;
        currentUniverseId = universe.id || '';
        currentUniverseName = universe.name || universe.seed || currentUniverseId;
        currentUniverseLifecycle = universe.lifecycle || { enabled: true, locked: false, revision: 0 };
        currentUniverseLifecycle.enabled = currentUniverseLifecycle.enabled !== false;
        currentUniverseLifecycle.locked = currentUniverseLifecycle.locked === true;
        currentUniverseLifecycle.revision = Number(currentUniverseLifecycle.revision || 0);
        populateWorldMaintenanceSystems();
        seedInput.value = universe.seed || '';
        document.getElementById('stateRevision').value = universe.state?.revision ?? 0;
        document.getElementById('stateStatus').textContent = 'Selected universe loaded. Confirm the ID and expected revision before updating.';
        document.getElementById('characterStatus').textContent = 'Universe selected. You can create or list its characters.';
        renderCharacterDashboard(null);
        currentNavigation = null;
        updateUniverseLifecycleControls();
        loadUniverseRecipes();
        try {
            const navResponse = await fetch('api/navigation.php?universe_id=' + encodeURIComponent(universe.id), { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
            const navData = await navResponse.json();
            if (navResponse.ok && navData.ok) currentNavigation = navData.navigation;
            else logActivity('error', 'Navigation graph', JSON.stringify(navData));
        } catch (navError) { logActivity('error', 'Navigation graph request failed', String(navError)); }
        populateSystemChoices();
        await refreshCharacters();
        await refreshModuleManager();
        renderCharacterDashboard(null);
    }

    async function updateUniverseRowLifecycle(universe, action) {
        const labels = { disable: 'disable', enable: 'enable', lock: 'lock', unlock: 'unlock' };
        if (['disable', 'lock'].includes(action) && !window.confirm(`Are you sure you want to ${labels[action]} ${universe.name || universe.id}? Existing data will be preserved.`)) return;
        const status = document.getElementById('universeListStatus');
        status.className = 'status'; status.textContent = `${action.charAt(0).toUpperCase() + action.slice(1)}ing ${universe.name || universe.id}…`;
        try {
            const response = await fetch('api/universe-lifecycle.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ universe_id: universe.id, action, expected_revision: Number(universe.lifecycle?.revision || 0) }), cache: 'no-store' });
            const data = await response.json();
            if (!response.ok || !data.ok || !data.universe) throw new Error(data.error?.message || `Unable to ${action} universe.`);
            if (currentUniverseId === universe.id) {
                currentUniverseLifecycle = data.universe.lifecycle || { enabled: true, locked: false, revision: 0 };
                updateUniverseLifecycleControls(); updateCharacterDetails();
            }
            status.className = 'status success'; status.textContent = `${universe.name || universe.id} is now ${data.universe.lifecycle?.enabled === false ? 'disabled' : 'enabled'} and ${data.universe.lifecycle?.locked ? 'locked' : 'unlocked'}. Saved data was preserved.`;
            logActivity('info', 'Universe lifecycle changed', universe.id + ': ' + action);
            await refreshUniverseListing();
        } catch (error) {
            status.className = 'status error'; status.textContent = `Could not ${action} ${universe.name || universe.id}: ` + error.message;
            logActivity('error', 'Universe lifecycle action failed', error.stack || error.message);
            await refreshUniverseListing();
        }
    }

    async function generateUniverseShareCode(universeId, button) {
        button.disabled = true;
        try {
            const response = await fetch('api/universe-share-code.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ universe_id: universeId }), cache: 'no-store' });
            const data = await response.json();
            if (!response.ok || !data.ok || !data.share_code) throw new Error(data.error?.message || 'Share code could not be generated.');
            revealedUniverseShareCodes.set(universeId, data.share_code);
            const status = document.getElementById('universeListStatus'); status.className = 'status success';
            status.textContent = 'New share code generated. It is shown in this row now; copy and store it because CORE stores only its hash and cannot reveal it again.';
            await refreshUniverseListing();
            logActivity('info', 'Universe share code generated/rotated', universeId);
        } catch (error) {
            document.getElementById('universeListStatus').className = 'status error';
            document.getElementById('universeListStatus').textContent = 'Share-code generation failed: ' + error.message;
            logActivity('error', 'Universe share-code generation failed', error.stack || error.message);
        } finally { button.disabled = false; }
    }

    document.getElementById('refreshUniversesButton')?.addEventListener('click', () => refreshUniverseListing());
    document.getElementById('searchUniversesButton')?.addEventListener('click', () => refreshUniverseListing(true));
    document.getElementById('universeSearch')?.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); refreshUniverseListing(true); } });
    document.getElementById('universeFilter')?.addEventListener('change', () => refreshUniverseListing(true));
    document.getElementById('universeFirstPage')?.addEventListener('click', () => { universeListPage = 1; refreshUniverseListing(); });
    document.getElementById('universePreviousPage')?.addEventListener('click', () => { if (universeListPage > 1) { universeListPage--; refreshUniverseListing(); } });
    document.getElementById('universeNextPage')?.addEventListener('click', () => { if (universeListPage < universeListTotalPages) { universeListPage++; refreshUniverseListing(); } });
    document.getElementById('universeLastPage')?.addEventListener('click', () => { universeListPage = universeListTotalPages; refreshUniverseListing(); });

    let dataInventoryCache = null;
    let lastCleanupPreview = null;
    function setVisibleStatus(element, message, kind = 'info') {
        element.textContent = message;
        element.classList.remove('error', 'success', 'info');
        element.classList.add(kind);
    }
    function currentCleanupRecords() {
        const scope = document.getElementById('cleanupScope').value;
        return scope === 'character' ? (dataInventoryCache?.characters || []) : (dataInventoryCache?.universes || []);
    }
    function populateCleanupRecords() {
        const scope = document.getElementById('cleanupScope').value;
        const select = document.getElementById('cleanupRecordId');
        const prior = select.value;
        const query = document.getElementById('cleanupRecordSearch').value.trim().toLocaleLowerCase();
        select.replaceChildren();
        const allRecords = currentCleanupRecords();
        const records = allRecords.filter(record => !query || String(record.name || '').toLocaleLowerCase().includes(query) || String(record.id || '').toLocaleLowerCase().includes(query));
        const count = document.getElementById('cleanupRecordCount');
        count.textContent = records.length + ' of ' + allRecords.length + ' matching';
        if (!records.length) {
            select.add(new Option(allRecords.length ? 'No matching records' : 'No ' + (scope === 'character' ? 'characters' : 'universes') + ' found', ''));
        } else {
            select.add(new Option('Choose a record…', ''));
            for (const record of records) select.add(new Option((record.name || record.id) + ' — ' + record.id, record.id));
            if (records.some(record => record.id === prior)) select.value = prior;
            else if (records.length === 1) select.value = records[0].id;
        }
        lastCleanupPreview = null;
        document.getElementById('deleteManagedCharacterButton').disabled = true;
        document.getElementById('deleteManagedUniverseButton').disabled = true;
        document.getElementById('cleanupConfirmationName').value = '';
        document.getElementById('cleanupUniverseConfirmation').value = '';
        document.getElementById('universeConfirmationPhrase').value = 'Generate a fresh preview to show the phrase';
        document.getElementById('cleanupPreviewOutput').textContent = 'Choose a record and preview its cleanup impact.';
        document.getElementById('cleanupPreviewStatus').textContent = 'No preview generated.';
        setVisibleStatus(document.getElementById('cleanupUniverseDeleteStatus'), 'Select a universe above and preview it. The deletion button stays disabled until the exact phrase matches.', 'info');
    }
    function populateManagedUniverseTargets() {
        const select = document.getElementById('managedUniverseTarget');
        const prior = select.value;
        const query = document.getElementById('managedUniverseSearch').value.trim().toLocaleLowerCase();
        const all = dataInventoryCache?.universes || [];
        const matches = all.filter(universe => !query || String(universe.name || '').toLocaleLowerCase().includes(query) || String(universe.id || '').toLocaleLowerCase().includes(query));
        select.replaceChildren();
        select.add(new Option(matches.length ? 'Choose a universe… (' + matches.length + ' matches)' : (all.length ? 'No matching universes' : 'No saved universes'), ''));
        for (const universe of matches) select.add(new Option((universe.name || universe.id) + ' — ' + universe.id, universe.id));
        if (matches.some(universe => universe.id === prior)) select.value = prior;
        else if (matches.length === 1) select.value = matches[0].id;
    }
    async function refreshDataInventory() {
        const status = document.getElementById('dataInventoryStatus');
        const button = document.getElementById('refreshDataInventoryButton');
        button.disabled = true; status.textContent = 'Reading saved JSON records…';
        try {
            const response = await fetch('api/data-management.php', { headers: { 'Accept': 'application/json' } });
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.error?.message || 'Inventory request failed.');
            dataInventoryCache = data.inventory;
            const summary = data.inventory.summary || {};
            document.getElementById('dataUniverseCount').textContent = String(summary.universes ?? 0);
            document.getElementById('dataCharacterCount').textContent = String(summary.characters ?? 0);
            document.getElementById('dataSystemCount').textContent = String(summary.systems ?? 0);
            document.getElementById('dataEventCount').textContent = String(summary.events ?? 0);
            const universeList = document.getElementById('dataUniverseList'); universeList.replaceChildren();
            if (!(data.inventory.universes || []).length) universeList.textContent = 'No saved universes.';
            for (const universe of (data.inventory.universes || [])) {
                const item = document.createElement('p'); item.className = 'dashboard-list';
                item.textContent = universe.name + ' (' + universe.id + ') — ' + universe.systems + ' systems, ' + universe.events + ' events, ' + universe.characters + ' character(s) · ' + ((universe.lifecycle?.enabled ?? true) ? 'enabled' : 'disabled') + (universe.lifecycle?.locked ? ' / locked' : '');
                universeList.append(item);
            }
            const characterList = document.getElementById('dataCharacterList'); characterList.replaceChildren();
            if (!(data.inventory.characters || []).length) characterList.textContent = 'No saved characters.';
            for (const character of (data.inventory.characters || [])) {
                const item = document.createElement('p'); item.className = 'dashboard-list';
                item.textContent = character.name + ' (' + character.id + ') — universe ' + character.universe_id + ', revision ' + character.revision + ', ' + character.discoveries + ' discoveries, ' + character.inventory_stacks + ' resource type(s) · ' + ((character.lifecycle?.enabled ?? true) ? 'enabled' : 'disabled') + (character.lifecycle?.locked ? ' / locked' : '');
                characterList.append(item);
            }
            const backupUniverse = document.getElementById('backupUniverseId'); const selectedBackupUniverse = backupUniverse.value; backupUniverse.replaceChildren();
            if (!(data.inventory.universes || []).length) backupUniverse.add(new Option('No saved universes', ''));
            for (const universe of (data.inventory.universes || [])) backupUniverse.add(new Option((universe.name || universe.id) + ' — ' + universe.id, universe.id));
            if (selectedBackupUniverse) backupUniverse.value = selectedBackupUniverse;
            populateCleanupRecords();
            populateManagedUniverseTargets();
            setVisibleStatus(status, 'Inventory refreshed at ' + new Date(data.inventory.generated_at).toLocaleString() + '. No data was changed.', 'success');
            logActivity('info', 'Saved-data inventory refreshed', summary.universes + ' universe(s), ' + summary.characters + ' character(s).');
        } catch (error) {
            setVisibleStatus(status, 'Could not load inventory: ' + error.message, 'error');
            logActivity('error', 'Saved-data inventory failed', error.stack || error.message);
        } finally { button.disabled = false; }
    }
    document.getElementById('refreshDataInventoryButton').addEventListener('click', refreshDataInventory);
    document.getElementById('cleanupScope').addEventListener('change', populateCleanupRecords);
    document.getElementById('cleanupRecordSearch').addEventListener('input', populateCleanupRecords);
    document.getElementById('cleanupRecordId').addEventListener('change', () => {
        if (lastCleanupPreview && lastCleanupPreview.id !== document.getElementById('cleanupRecordId').value) {
            lastCleanupPreview = null;
            document.getElementById('deleteManagedCharacterButton').disabled = true;
            document.getElementById('deleteManagedUniverseButton').disabled = true;
            document.getElementById('cleanupUniverseConfirmation').value = '';
            document.getElementById('universeConfirmationPhrase').value = 'Generate a fresh preview to show the phrase';
                setVisibleStatus(document.getElementById('cleanupUniverseDeleteStatus'), 'Selected record changed. Generate a fresh preview before deleting anything.', 'info');
        }
    });
    document.getElementById('managedUniverseSearch').addEventListener('input', populateManagedUniverseTargets);
    document.getElementById('managedUniverseTarget').addEventListener('change', () => {
        const id = document.getElementById('managedUniverseTarget').value;
        const confirmation = document.getElementById('cleanupUniverseConfirmation');
        confirmation.value = '';
        document.getElementById('deleteManagedUniverseButton').disabled = true;
        lastCleanupPreview = null;
        document.getElementById('universeConfirmationPhrase').value = id ? 'Preview universe ' + id + ' to generate the required phrase' : 'Generate a fresh preview to show the phrase';
        setVisibleStatus(document.getElementById('cleanupUniverseDeleteStatus'), id ? 'Selected universe ' + id + '. Preview its deletion to enable the confirmation workflow.' : 'Select a universe above and preview it.', 'info');
    });
    document.getElementById('previewUniverseDeletionButton').addEventListener('click', () => {
        const id = document.getElementById('managedUniverseTarget').value;
        if (!id) {
            setVisibleStatus(document.getElementById('cleanupUniverseDeleteStatus'), 'No universe selected. Refresh inventory, then select a universe by name or ID.', 'error');
            logActivity('warning', 'Universe deletion preview blocked', 'No universe selected.');
            return;
        }
        document.getElementById('cleanupScope').value = 'universe';
        document.getElementById('cleanupRecordSearch').value = '';
        populateCleanupRecords();
        document.getElementById('cleanupRecordId').value = id;
        document.getElementById('previewCleanupButton').click();
    });
    document.getElementById('previewCleanupButton').addEventListener('click', async () => {
        const scope = document.getElementById('cleanupScope').value;
        const id = document.getElementById('cleanupRecordId').value;
        const status = document.getElementById('cleanupPreviewStatus');
        if (!id) { setVisibleStatus(status, 'Choose a saved record first. Use the search field to find it by name or ID.', 'error'); return; }
        const button = document.getElementById('previewCleanupButton'); button.disabled = true; status.textContent = 'Calculating impact…';
        try {
            const response = await fetch('api/data-management-preview.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ scope, id }) });
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.error?.message || 'Preview failed.');
            lastCleanupPreview = data.preview;
            document.getElementById('cleanupPreviewOutput').textContent = JSON.stringify(data.preview, null, 2);
            status.textContent = data.preview.executable ? (scope === 'character' ? 'Preview ready. Character deletion is available after exact-name confirmation.' : 'Preview ready. Universe deletion will create a verified backup first and remove the universe plus its associated characters.') : 'Preview ready — execution is intentionally disabled for this scope.';
            status.classList.remove('error');
            document.getElementById('deleteManagedCharacterButton').disabled = !(scope === 'character' && data.preview.executable);
            document.getElementById('deleteManagedUniverseButton').disabled = true;
            document.getElementById('cleanupConfirmationName').value = '';
            document.getElementById('cleanupUniverseConfirmation').value = '';
            document.getElementById('universeConfirmationPhrase').value = scope === 'universe' ? 'DELETE UNIVERSE ' + data.preview.id : 'Generate a fresh preview to show the phrase';
            document.getElementById('cleanupUniverseDeleteStatus').classList.remove('error', 'success');
            if (scope === 'universe' && data.preview.executable) {
                setVisibleStatus(document.getElementById('cleanupUniverseDeleteStatus'), 'Preview ready for ' + data.preview.name + ' (' + data.preview.id + '). Review the impact, copy the phrase if useful, then type it exactly below.', 'info');
                document.getElementById('deleteManagedUniverseButton').disabled = true;
            } else setVisibleStatus(document.getElementById('cleanupUniverseDeleteStatus'), 'Select a universe and generate its deletion preview first.', 'info');
            logActivity('info', 'Cleanup impact preview', scope + ' ' + id + '; executable=' + data.preview.executable);
        } catch (error) {
            lastCleanupPreview = null; document.getElementById('deleteManagedCharacterButton').disabled = true; document.getElementById('deleteManagedUniverseButton').disabled = true;
            setVisibleStatus(status, 'Preview failed: ' + error.message, 'error'); logActivity('error', 'Cleanup preview failed', error.stack || error.message);
            setVisibleStatus(document.getElementById('cleanupUniverseDeleteStatus'), 'Preview failed: ' + error.message, 'error');
        } finally { button.disabled = false; }
    });
    function updateUniverseDeleteConfirmationState() {
        const input = document.getElementById('cleanupUniverseConfirmation');
        const status = document.getElementById('cleanupUniverseDeleteStatus');
        const button = document.getElementById('deleteManagedUniverseButton');
        const preview = lastCleanupPreview;
        const currentId = document.getElementById('cleanupRecordId').value;
        const validPreview = Boolean(preview && preview.scope === 'universe' && preview.executable && preview.id === currentId && document.getElementById('cleanupScope').value === 'universe');
        const expected = validPreview ? 'DELETE UNIVERSE ' + preview.id : '';
        const matches = validPreview && input.value === expected;
        button.disabled = !matches;
        if (!validPreview) {
            setVisibleStatus(status, 'No fresh universe preview is active. Select a universe and preview it before deletion.', 'error');
        } else if (!input.value) {
            setVisibleStatus(status, 'Required phrase: ' + expected + '. Type it exactly to enable deletion.', 'info');
        } else if (!matches) {
            setVisibleStatus(status, 'Confirmation does not match. Required phrase: ' + expected + '. No data has been deleted.', 'error');
        } else {
            setVisibleStatus(status, 'Confirmation matches. Clicking the enabled button will create a verified backup before deletion.', 'success');
        }
    }
    document.getElementById('cleanupUniverseConfirmation').addEventListener('input', updateUniverseDeleteConfirmationState);
    document.getElementById('deleteManagedCharacterButton').addEventListener('click', () => { document.getElementById('cleanupDeleteStatus').textContent = 'Permanent character deletion is disabled by CORE retention policy. Use Disable to archive the character.'; });

    document.getElementById('deleteManagedUniverseButton').addEventListener('click', async () => {
        const preview = lastCleanupPreview;
        const confirmation = document.getElementById('cleanupUniverseConfirmation').value;
        const status = document.getElementById('cleanupUniverseDeleteStatus');
        const button = document.getElementById('deleteManagedUniverseButton');
        const expectedPhrase = preview && preview.scope === 'universe' ? 'DELETE UNIVERSE ' + preview.id : '';
        if (!preview || preview.scope !== 'universe' || !preview.executable || preview.id !== document.getElementById('cleanupRecordId').value) {
            setVisibleStatus(status, 'Deletion blocked: generate a fresh preview for the selected universe first.', 'error');
            logActivity('warning', 'Universe deletion blocked', 'Missing or stale universe preview.');
            return;
        }
        if (confirmation !== expectedPhrase) {
            setVisibleStatus(status, 'Deletion blocked: confirmation does not match. Required phrase: ' + expectedPhrase + '. No data has been deleted.', 'error');
            logActivity('warning', 'Universe deletion blocked by confirmation mismatch', preview.id);
            return;
        }
        const impact = preview.impact || {};
        if (!window.confirm('PERMANENTLY delete universe "' + preview.name + '" and ' + (impact.related_character_records || 0) + ' associated character(s)? CORE will create a verified backup first. This removes the live records; the backup is retained for recovery.')) {
            setVisibleStatus(status, 'Deletion cancelled. No data was changed.', 'info');
            return;
        }
        button.disabled = true; setVisibleStatus(status, 'Step 1 of 3: creating and verifying the pre-deletion backup…', 'info');
        logActivity('warning', 'Universe deletion started', preview.id + '; waiting for backup and deletion API.');
        try {
            const response = await fetch('api/data-management-universe-delete.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ universe_id: preview.id, confirmation, expected_state_revision: preview.expected_state_revision, expected_lifecycle_revision: preview.expected_lifecycle_revision, expected_character_ids: preview.expected_character_ids }) });
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error((data.error?.code ? data.error.code + ': ' : '') + (data.error?.message || ('HTTP ' + response.status + ' — universe deletion failed.')));
            const result = data.deletion;
            setVisibleStatus(status, 'Deleted and verified. ' + result.deleted_characters + ' associated character(s) removed. Recovery backup retained: ' + result.backup.backup_id, 'success');
            document.getElementById('cleanupPreviewOutput').textContent = JSON.stringify(data, null, 2);
            document.getElementById('cleanupUniverseConfirmation').value = ''; document.getElementById('universeConfirmationPhrase').value = 'Deletion completed; refresh inventory to continue'; lastCleanupPreview = null;
                logActivity('warning', 'Universe and associated characters permanently deleted', result.universe_id + '; backup=' + result.backup.backup_id + '; characters=' + result.deleted_characters);
            if (currentUniverseId === result.universe_id) { currentUniverseId = ''; currentUniverseName = ''; currentUniverseBaseline = null; currentUniverseState = null; currentUniverseLifecycle = { enabled: true, locked: false, revision: 0 }; updateUniverseLifecycleControls(); }
            loadedCharacters = loadedCharacters.filter(item => item.universe_id !== result.universe_id); populateCharacterChoices();
            await refreshDataInventory(); await refreshBackups();
            setVisibleStatus(status, 'Deleted and verified. ' + result.deleted_characters + ' associated character(s) removed. Recovery backup retained: ' + result.backup.backup_id, 'success');
        } catch (error) {
            lastCleanupPreview = null;
            document.getElementById('deleteManagedUniverseButton').disabled = true;
            setVisibleStatus(status, 'Deletion failed: ' + error.message + ' No further attempt is enabled until you refresh inventory and generate a new preview. Check Operations & QA → Activity Log for details.', 'error');
            document.getElementById('cleanupPreviewOutput').textContent = 'UNIVERSE DELETION FAILED\n' + error.message + '\n\nNo success was reported. Review the retained backup list and server log before retrying.';
            logActivity('error', 'Universe deletion failed', error.stack || error.message);
            await refreshDataInventory(); await refreshBackups();
            setVisibleStatus(status, 'Deletion failed: ' + error.message + ' Generate a fresh preview before retrying. Check Operations & QA → Activity Log, storage/logs/universe-deletion.log, and storage/logs/backups.log for details.', 'error');
        } finally {
            // The confirmation is bound to one exact preview; never leave a stale destructive action enabled.
            button.disabled = true;
        }
    });

    async function refreshBackups() {
        const status = document.getElementById('backupStatus');
        const button = document.getElementById('refreshBackupsButton'); button.disabled = true; status.textContent = 'Reading backup inventory…';
        try {
            const response = await fetch('api/data-management-backups.php', { headers: { 'Accept': 'application/json' } }); const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.error?.message || 'Backup listing failed.');
            const select = document.getElementById('backupRecordId'); select.replaceChildren(); const list = document.getElementById('backupList'); list.replaceChildren();
            if (!data.backups.length) { select.add(new Option('No backups available', '')); list.textContent = 'No backups found.'; }
            for (const backup of data.backups) {
                select.add(new Option(backup.universe_name + ' · ' + backup.created_at + ' · ' + backup.backup_id, backup.backup_id));
                const item = document.createElement('p'); item.className = 'dashboard-list'; item.textContent = backup.universe_name + ' (' + backup.universe_id + ') — ' + backup.character_count + ' character(s), ' + backup.created_at + ', SHA-256 ' + backup.checksum_sha256; list.append(item);
            }
            document.getElementById('restoreUniverseBackupButton').disabled = data.backups.length === 0;
            status.textContent = 'Loaded ' + data.backups.length + ' verified backup record(s).';
        } catch (error) { status.textContent = 'Backup listing failed: ' + error.message; logActivity('error', 'Backup listing failed', error.stack || error.message); }
        finally { button.disabled = false; }
    }
    document.getElementById('createUniverseBackupButton').addEventListener('click', async () => {
        const universeId = document.getElementById('backupUniverseId').value; const status = document.getElementById('backupStatus');
        if (!universeId) { status.textContent = 'Choose a universe first.'; return; }
        const button = document.getElementById('createUniverseBackupButton'); button.disabled = true; status.textContent = 'Creating snapshot…';
        try { const response = await fetch('api/data-management-backups.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ universe_id: universeId }) }); const data = await response.json(); if (!response.ok || !data.ok) throw new Error(data.error?.message || 'Backup failed.'); status.textContent = 'Backup created and checksummed: ' + data.backup.backup_id; logActivity('info', 'Universe backup created', data.backup.backup_id + ' for ' + universeId); await refreshBackups(); }
        catch (error) { status.textContent = 'Backup failed: ' + error.message; logActivity('error', 'Universe backup failed', error.stack || error.message); }
        finally { button.disabled = false; }
    });
    document.getElementById('refreshBackupsButton').addEventListener('click', refreshBackups);
    document.getElementById('restoreUniverseBackupButton').addEventListener('click', async () => {
        const backupId = document.getElementById('backupRecordId').value; const confirmation = document.getElementById('backupRestoreConfirmation').value; const status = document.getElementById('backupStatus');
        if (!backupId) { status.textContent = 'Choose a backup first.'; return; }
        if (confirmation !== 'RESTORE') { status.textContent = 'Type RESTORE exactly to confirm.'; return; }
        if (!window.confirm('Restore this universe snapshot? Existing different records will not be overwritten.')) return;
        const button = document.getElementById('restoreUniverseBackupButton'); button.disabled = true; status.textContent = 'Validating and restoring snapshot…';
        try { const response = await fetch('api/data-management-backups-restore.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ backup_id: backupId, confirmation }) }); const data = await response.json(); if (!response.ok || !data.ok) throw new Error(data.error?.message || 'Restore failed.'); status.textContent = 'Restore verified for ' + data.restore.universe_name + '; ' + data.restore.characters_restored_or_verified + ' character(s) restored or verified.'; document.getElementById('backupRestoreConfirmation').value = ''; logActivity('warning', 'Universe backup restored', backupId); await refreshDataInventory(); }
        catch (error) { status.textContent = 'Restore rejected or failed: ' + error.message; logActivity('error', 'Universe backup restore failed', error.stack || error.message); }
        finally { button.disabled = false; }
    });

    document.getElementById('createButton').addEventListener('click', async () => {
        const seed = seedInput.value.trim();
        if (!seed) { universeStatus.textContent = 'Enter a seed first.'; return; }
        universeStatus.textContent = 'Creating or loading universe…';
        try {
            const result = await showResponse(await fetch('api/universe.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ seed })
            }));
            universeStatus.textContent = result.response.ok ? 'Universe created or loaded.' : 'Create/load request failed.';
            if (result.response.ok && result.data.universe) {
                await refreshUniverseListing(true);
                document.getElementById('universeListStatus').className = 'status success';
                document.getElementById('universeListStatus').textContent = 'Universe ' + (result.data.universe.name || result.data.universe.id) + ' is available in the listing. Click its Manage button to select it for Workbench administration and unlock universe-dependent tabs.';
            }
            if (!result.response.ok || !result.data.ok) logActivity('error', 'Create/load failed', JSON.stringify(result.data));
        } catch (error) {
            universeStatus.textContent = 'Request failed. Check Apache/PHP and the browser console.';
            output.textContent = String(error);
        }
    });
    refreshUniverseListing();
    updateUniverseDependentTabs();
})();
