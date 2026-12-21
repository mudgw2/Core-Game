(() => {
  'use strict';
  window.CORE_PLAYER_SCRIPT_LOADED = true;
  const $ = id => document.getElementById(id);
  window.addEventListener('error', event => {
    const el = $('notice');
    if (el) { el.textContent = `Gameplay JavaScript error: ${event.message || 'unknown error'}`; el.className = 'notice error'; }
  });
  window.addEventListener('unhandledrejection', event => {
    const el = $('notice');
    if (el) { const reason = event.reason; el.textContent = `Gameplay request failed: ${reason?.message || String(reason || 'unknown error')}`; el.className = 'notice error'; }
  });
  const apiRoot = document.body.dataset.apiRoot || '';
  const api = path => `${apiRoot}/api/${path}`;
  const boot = window.CORE_BOOT || {};
  const state = { universe: boot.universe || null, character: boot.character || null, engine: null, scene: null, nodes: new Map(), navigation: null, view: 'universe', universeCamera: null, selectedConstellationId: boot.currentConstellationId || '', selectedSystem: null, selectedWorld: null, selectedWorldId: null, resizeObserver: null, lastCanvasSize: null, dragStart: null, dragged: false, multiplayerClient: null, multiplayerRoom: null, multiplayerConnecting: false };
  window.CORE_GAME_STATE = state;
  const notice = (message, type='') => { const el=$('notice'); if(el){el.textContent=message;el.className=`notice ${type}`.trim();} };
  async function request(url, options={}) {
    const method = String(options.method || 'GET').toUpperCase();
    const headers = {Accept:'application/json', ...(options.body?{'Content-Type':'application/json'}:{}), ...(options.headers || {})};
    if (method !== 'GET') headers['X-CORE-CSRF'] = document.body.dataset.csrfToken || '';
    const response = await fetch(url, {signal: AbortSignal.timeout(12000), ...options, method, headers});
    const raw = await response.text(); let data;
    try { data = JSON.parse(raw); } catch { throw new Error(`API ${url} returned non-JSON data (HTTP ${response.status}). ${raw.slice(0,180)}`); }
    if (!response.ok || data.ok === false) throw new Error(data.error?.message || `Request failed (HTTP ${response.status}).`);
    return data;
  }
  const systems = () => state.universe?.baseline?.systems || [];
  const constellations = () => state.universe?.baseline?.constellations || [];
  const systemName = id => systems().find(s=>s.id===id)?.name || id || 'Unknown';
  const constellationName = id => constellations().find(c=>c.id===id)?.name || id || 'Unknown';
  const visibleSystems = () => systems().filter(system => !state.selectedConstellationId || system.constellation_id === state.selectedConstellationId);
  const normalizeEntityId = value => String(value ?? '').trim();
  function createMapLabel(name, subtitle, position, width, height, scene, meshName) {
 const T=window.CORE_THREE_RENDERER.THREE,c=document.createElement('canvas');c.width=512;c.height=128;const x=c.getContext('2d');x.font='bold 36px Arial';x.textAlign='center';x.fillStyle='#f1f8ff';x.shadowColor='#07111d';x.shadowBlur=9;x.fillText(String(name||''),256,52);if(subtitle){x.font='24px Arial';x.fillStyle='#a9c4d7';x.fillText(String(subtitle),256,94);}const tex=new T.CanvasTexture(c);tex.colorSpace=T.SRGBColorSpace;const label=new T.Sprite(new T.SpriteMaterial({map:tex,transparent:true,depthWrite:false,depthTest:false}));label.name=meshName;label.position.copy(position);label.scale.set(width,height,1);label.renderOrder=10;scene.add(label);return label;
}
  const currentSystemId = () => {
    // Prefer the character's canonical location, but do not let a blank, whitespace,
    // or stale legacy field mask a valid location stored in the nested location object.
    const candidates = [
      state.character?.current_system_id,
      state.character?.location?.system_id,
      boot.initialSystemId
    ].map(normalizeEntityId).filter(Boolean);
    const known = candidates.find(id => systems().some(system => normalizeEntityId(system.id) === id));
    return known || candidates[0] || '';
  };
  const currentSystemRecord = () => systems().find(system => normalizeEntityId(system.id) === currentSystemId()) || null;
  function selectedWorldEntryContext() {
    const currentSystem = currentSystemRecord();
    const activeSystemId = normalizeEntityId(
      state.view === 'system' ? (window.CORE_SYSTEM_VIEW?.activeSystemId || state.selectedSystem) : state.selectedSystem
    );
    const selectedSystem = systems().find(system => normalizeEntityId(system.id) === activeSystemId) || null;
    if (!currentSystem) return { ok: false, reason: 'The character current star system could not be resolved.' };
    if (!selectedSystem) return { ok: false, reason: 'Open a star system before selecting a world.' };
    if (normalizeEntityId(selectedSystem.id) !== normalizeEntityId(currentSystem.id)) {
      return { ok: false, reason: 'Enter Test World is available only in the character current star system.' };
    }
    const selectedWorldId = normalizeEntityId(state.selectedWorld?.id);
    if (!selectedWorldId) return { ok: false, reason: 'Select a generated world in this system.' };
    const world = (Array.isArray(selectedSystem.worlds) ? selectedSystem.worlds : [])
      .find(candidate => normalizeEntityId(candidate?.id) === selectedWorldId);
    if (!world || (normalizeEntityId(world.system_id) && normalizeEntityId(world.system_id) !== normalizeEntityId(selectedSystem.id))) {
      return { ok: false, reason: 'The selected world does not belong to this star system.' };
    }
    return { ok: true, system: selectedSystem, world };
  }
  function canEnterSelectedWorld() {
    return selectedWorldEntryContext().ok;
  }
  function updateWorldEntryControl() {
    const context = selectedWorldEntryContext();
    const button = $('enterWorldButton');
    const status = $('worldEntryStatus');
    if (button) button.disabled = !context.ok;
    if (status) status.textContent = context.ok
      ? 'Ready to enter this generated World. This is a temporary test environment; world coordinates are not saved yet.'
      : context.reason;
  }
  const currentConstellationId = () => {
    const candidates = [state.character?.current_constellation_id, state.character?.location?.constellation_id]
      .map(normalizeEntityId).filter(Boolean);
    const known = candidates.find(id => constellations().some(item => normalizeEntityId(item.id) === id));
    return known || normalizeEntityId(currentSystemRecord()?.constellation_id) || candidates[0] || '';
  };
  function updateConstellationViewHeading() {
    const selected = constellations().find(item => item.id === state.selectedConstellationId);
    const label = selected?.name || 'Unknown Constellation';
    const heading = $('mapConstellationName');
    if (heading) heading.textContent = label;
    const selector = $('constellationSelect');
    if (selector && selector.value !== state.selectedConstellationId) selector.value = state.selectedConstellationId;
  }
  function selectConstellation(id) {
    const constellation = constellations().find(item => normalizeEntityId(item.id) === normalizeEntityId(id));
    if (!constellation) return;
    state.selectedConstellationId = normalizeEntityId(constellation.id);
    state.selectedSystem = null;
    state.selectedWorld = null;
    state.selectedWorldId = null;
    const relatedSystems = systems().filter(system => normalizeEntityId(system.constellation_id) === state.selectedConstellationId);
    const worldCount = relatedSystems.reduce((total, system) => total + (Array.isArray(system.worlds) ? system.worlds.length : 0), 0);
    const name = constellation.name || constellation.id;
    $('selectedEntityEyebrow').textContent = 'SELECTED CONSTELLATION';
    $('selectedName').textContent = name;
    $('selectedDescription').textContent = `${relatedSystems.length} star systems and ${worldCount} generated worlds. Open this Constellation to inspect its systems and navigation links.`;
    $('selectedStatOneLabel').textContent = 'Star systems';
    $('selectedClassification').textContent = String(relatedSystems.length);
    $('selectedCoordinates').textContent = `${constellation.x ?? '—'}, ${constellation.y ?? '—'}`;
    $('selectedStatThreeLabel').textContent = 'Total worlds';
    $('selectedWorlds').textContent = String(worldCount);
    $('selectedId').textContent = String(constellation.id || '—');
    const button = $('viewSystemButton');
    if (button) { button.disabled = false; button.hidden = false; button.textContent = 'View Selected Constellation'; }
    renderConstellationList();
    state.nodes.forEach((mesh, key) => { if (mesh.material && mesh.userData?.entityType === 'constellation') mesh.material.emissive?.setHex(key === state.selectedConstellationId ? 0x6b4f16 : 0x104563); });
    updateConstellationViewHeading();
  }
  function renderConstellationList() {
    const list = $('constellationSystemList');
    if (!list) return;
    list.replaceChildren();
    const entries = state.view === 'universe' ? constellations() : visibleSystems();
    entries.forEach(entry => {
      const item = document.createElement('li');
      if (state.view === 'universe') {
        item.dataset.constellationId = entry.id;
        item.setAttribute('aria-pressed', entry.id === state.selectedConstellationId ? 'true' : 'false');
        if (entry.id === state.selectedConstellationId) item.classList.add('is-selected');
        const count = systems().filter(system => system.constellation_id === entry.id).length;
        const title = document.createElement('strong'); title.textContent = entry.name || entry.id;
        const detail = document.createElement('span'); detail.textContent = `${count} star systems`;
        item.append(title, detail);
      } else {
        item.dataset.systemId = entry.id;
        item.setAttribute('aria-pressed', entry.id === state.selectedSystem ? 'true' : 'false');
        if (entry.id === state.selectedSystem) item.classList.add('is-selected');
        const title = document.createElement('strong'); title.textContent = entry.name || entry.id;
        const detail = document.createElement('span'); detail.textContent = `${entry.classification || 'Unclassified'} · ${Array.isArray(entry.worlds) ? entry.worlds.length : 0} worlds`;
        item.append(title, detail);
      }
      item.tabIndex = 0; item.setAttribute('role', 'button'); list.append(item);
    });
  }
  function setStatus(message) { $('mapStatus').textContent=message; }
  const multiplayerUrl = String(boot.multiplayerUrl || document.body.dataset.multiplayerUrl || '').trim();
  function setMultiplayerStatus(message, connected=false) {
    const status = $('multiplayerStatus');
    const button = $('multiplayerConnectButton');
    if (status) status.textContent = message;
    if (button) {
      button.disabled = !multiplayerUrl || state.multiplayerConnecting || (!connected && !window.Colyseus?.Client);
      button.textContent = connected ? 'Disconnect' : (state.multiplayerConnecting ? 'Connecting…' : 'Connect');
    }
  }
  async function disconnectMultiplayer(updateStatus=true) {
    const room = state.multiplayerRoom;
    state.multiplayerRoom = null;
    if (room) {
      try { await room.leave(); } catch (_) { /* The transport may already be closed. */ }
    }
    if (updateStatus) setMultiplayerStatus('Disconnected. Presence only; gameplay synchronization is not active yet.');
  }
  async function connectMultiplayer() {
    if (state.multiplayerConnecting) return;
    if (state.multiplayerRoom) { await disconnectMultiplayer(); return; }
    if (!multiplayerUrl) throw new Error('Multiplayer is not configured for browser access. Set CORE_MULTIPLAYER_PUBLIC_URL in the PHP web-server environment.');
    if (!window.Colyseus?.Client) throw new Error('The Colyseus browser SDK did not load. Check access to the pinned SDK CDN.');
    const systemId = currentSystemId();
    if (!systemId) throw new Error('The character has no current star system and cannot join a universe room.');
    state.multiplayerConnecting = true;
    setMultiplayerStatus('Requesting a short-lived PHP authorization grant…');
    try {
      const grantRequest = { method: 'POST', body: JSON.stringify({ character_id: state.character.id }) };
      let grant;
      try { grant = await request(api('multiplayer/token'), grantRequest); }
      catch (routeError) {
        // Keep a direct PHP fallback for Apache deployments without API rewrites.
        if (!/HTTP 404|HTTP 405|non-JSON data/i.test(routeError.message || '')) throw routeError;
        grant = await request(`${apiRoot}/api/multiplayer-token.php`, grantRequest);
      }
      const identity = grant.identity || {};
      if (identity.characterId !== state.character.id || identity.universeId !== state.universe.id || identity.constellationId !== currentConstellationId() || identity.systemId !== systemId) {
        throw new Error('PHP returned a multiplayer grant for a different character, universe, Constellation, or star system.');
      }
      const client = new window.Colyseus.Client(multiplayerUrl);
      client.auth.token = grant.token;
      const room = await client.joinOrCreate('universe', {
        universeId: state.universe.id,
        systemId,
        locationId: '',
        displayName: state.character.name || 'Explorer'
      });
      state.multiplayerClient = client;
      state.multiplayerRoom = room;
      room.onLeave(() => {
        if (state.multiplayerRoom === room) {
          state.multiplayerRoom = null;
          setMultiplayerStatus('Multiplayer session ended. Reconnect when ready.');
        }
      });
      room.onError((code, message) => setMultiplayerStatus(`Multiplayer server error ${code}: ${message || 'connection error'}`));
      setMultiplayerStatus('Connected to universe session · presence only; gameplay synchronization is not active yet.', true);
    } finally {
      state.multiplayerConnecting = false;
      if (state.multiplayerRoom) setMultiplayerStatus('Connected to universe session · presence only; gameplay synchronization is not active yet.', true);
      else setMultiplayerStatus($('multiplayerStatus')?.textContent || 'Not connected.');
    }
  }
  async function refreshMultiplayerSystemRoom() {
    if (!state.multiplayerRoom) return;
    await disconnectMultiplayer(false);
    await connectMultiplayer();
  }
  $('multiplayerConnectButton')?.addEventListener('click', async () => {
    try { await connectMultiplayer(); }
    catch (error) { setMultiplayerStatus(error.message || 'Could not connect to multiplayer.'); }
  });
  $('multiplayerCopyKeyButton')?.addEventListener('click', async event => {
    const button = event.currentTarget;
    const output = $('multiplayerKeyStatus');
    if (!boot.canShareUniverse || !state.universe?.id) {
      if (output) output.textContent = 'Only the owner of this universe can create a sharing key.';
      return;
    }
    button.disabled = true;
    if (output) output.textContent = 'Generating a new universe sharing key…';
    try {
      const result = await request(api('universe-share.php'), {
        method: 'POST',
        body: JSON.stringify({ universe_id: state.universe.id })
      });
      const key = String(result.share_code || '');
      if (!/^[A-F0-9]{32}$/.test(key)) throw new Error('The sharing service returned an invalid key.');
      try {
        await navigator.clipboard.writeText(key);
        if (output) output.textContent = 'New universe key copied. This rotates the key, so any previous key is now invalid.';
      } catch (_) {
        if (output) output.textContent = `New universe key: ${key} — clipboard access was unavailable. This replaces the previous key.`;
      }
    } catch (error) {
      if (output) output.textContent = error.message || 'Could not create a universe sharing key.';
    } finally {
      button.disabled = false;
    }
  });
  window.addEventListener('pagehide', () => {
    if (state.multiplayerRoom) state.multiplayerRoom.leave();
  });
  if (!multiplayerUrl) setMultiplayerStatus('Not configured for browser access. Set CORE_MULTIPLAYER_PUBLIC_URL on the PHP web server.');
  else setMultiplayerStatus(window.Colyseus?.Client ? 'Ready to connect. Presence only; gameplay synchronization is not active yet.' : (window.CORE_COLYSEUS_SDK_ERROR ? 'Colyseus browser SDK could not load. Check CDN access.' : 'Loading Colyseus browser SDK…'));
  function updateCharacterPanel() {
    $('characterLocation').textContent = state.character ? systemName(currentSystemId()) : 'No character loaded';
    $('characterConstellation').textContent = state.character ? constellationName(currentConstellationId()) : 'No character loaded';
    $('constellationCount').textContent = String(constellations().length);
    $('universeName').textContent = state.universe?.name || `Universe seed: ${state.universe?.seed || state.universe?.baseline?.seed || 'Unavailable'}`;
    $('systemCount').textContent = String(systems().length);
    $('seedFingerprint').textContent = state.universe?.seed_fingerprint || state.universe?.baseline?.seed_fingerprint || '—';
  }
  async function loadNavigation() {
    const result = await request(api(`navigation.php?universe_id=${encodeURIComponent(state.universe.id)}`));
    state.navigation = result.navigation || result;
  }
  function populateTravelDestinations() {
    const select = $('travelDestination');
    if (!select) return;
    const current = currentSystemId();
    select.replaceChildren(new Option('Select a destination star system', ''));
    systems().forEach(system => {
      if (system.id === current) return;
      select.add(new Option(system.name || system.id, system.id));
    });
    const route = state.character?.route_progress;
    const active = route?.status === 'active';
    select.disabled = systems().length < 2 || active;
    $('travelButton').disabled = !active && select.options.length <= 1;
    $('travelButton').textContent = active ? 'Advance one jump' : 'Plan route';
    if (active) $('travelStatus').textContent = `Route to star system ${route.destination_name || systemName(route.destination_system_id)} · ${route.total_hops || 0} jumps planned.`;
  }
  async function previewTravelRoute() {
    const destination = $('travelDestination')?.value || '';
    if (!destination) { $('travelStatus').textContent = 'Select a destination star system first.'; return null; }
    const from = currentSystemId();
    const result = await request(api(`navigation-route.php?universe_id=${encodeURIComponent(state.universe.id)}&from_system_id=${encodeURIComponent(from)}&to_system_id=${encodeURIComponent(destination)}`));
    const path = Array.isArray(result.path) ? result.path : [];
    $('travelStatus').textContent = path.length > 1
      ? `Star system route available · ${path.length - 1} jumps · ${path.map(step => step.name || step.system_id).join(' → ')}`
      : 'You are already at that destination.';
    return result;
  }
  async function executeTravel() {
    const button = $('travelButton');
    const route = state.character?.route_progress;
    button.disabled = true;
    try {
      if (route?.status === 'active') {
        const result = await request(api('character-travel.php'), {
          method: 'POST',
          body: JSON.stringify({
            action: 'advance',
            universe_id: state.universe.id,
            character_id: state.character.id,
            expected_revision: Number(state.character.revision || 0)
          })
        });
        const previousSystemId = currentSystemId();
        state.character = result.character;
        updateCharacterPanel();
        state.selectedConstellationId = currentConstellationId();
        if (currentSystemId() !== previousSystemId && state.multiplayerRoom) {
          try { await refreshMultiplayerSystemRoom(); } catch (error) { setMultiplayerStatus(`Travel completed, but multiplayer room migration failed: ${error.message || error}`); }
        }
        renderMap();
        const progress = state.character.route_progress;
        $('travelStatus').textContent = result.travel_status === 'route_completed'
          ? `Arrived in ${systemName(currentSystemId())}. Star system route complete.`
          : `Jump completed · now in ${systemName(currentSystemId())}.`;
        populateTravelDestinations();
        return;
      }
      const destination = $('travelDestination').value;
      if (!destination) throw new Error('Select a destination star system first.');
      const routePreview = await previewTravelRoute();
      if (!routePreview || !Array.isArray(routePreview.path) || routePreview.path.length < 2) return;
      const result = await request(api('character-travel.php'), {
        method: 'POST',
        body: JSON.stringify({
          action: 'start',
          universe_id: state.universe.id,
          character_id: state.character.id,
          destination_system_id: destination,
          expected_revision: Number(state.character.revision || 0)
        })
      });
      state.character = result.character;
      $('travelStatus').textContent = `Star system route started to ${systemName(destination)} · ${result.character.route_progress.total_hops} jumps. Advance one jump at a time.`;
      populateTravelDestinations();
    } catch (error) {
      $('travelStatus').textContent = error.message || 'Travel request failed.';
    } finally {
      button.disabled = false;
      if (state.character?.route_progress?.status === 'active') button.textContent = 'Advance one jump';
    }
  }
  function selectSystemEntry(entryId) {
    const system=systems().find(s=>s.id===state.selectedSystem);
    const entries=Array.isArray(system?.worlds)?system.worlds:[];
    const world=entries.find((item,index)=>String(item.id||index)===String(entryId));
    if(!world)return;
    state.selectedWorldId=String(world.id||entryId);
    state.selectedWorld=world;
    $('selectedDescription').textContent=`${world.name || 'World'} · ${String(world.type || 'unknown').replaceAll('_',' ')} · UWP ${world.uwp || '—'} · Open the System View to inspect its orbital layout.`;
    const list=$('selectedWorldList');
    list?.querySelectorAll('[data-world-id]').forEach(item=>{
      const active=item.dataset.worldId===state.selectedWorldId;
      item.classList.toggle('is-selected',active);
      item.setAttribute('aria-pressed',active?'true':'false');
    });
    window.dispatchEvent(new CustomEvent('core:world-selected',{detail:{world}}));
    if (window.CORE_SYSTEM_VIEW?.activeSystemId === state.selectedSystem) window.CORE_SYSTEM_VIEW.select?.(world);
  }
  function renderConstellationSystemList() {
    const list = $('constellationSystemList');
    if (!list) return;
    list.replaceChildren();
    visibleSystems().forEach(system => {
      const item = document.createElement('li');
      item.dataset.systemId = system.id;
      item.tabIndex = 0;
      item.setAttribute('role', 'button');
      item.setAttribute('aria-pressed', system.id === state.selectedSystem ? 'true' : 'false');
      if (system.id === state.selectedSystem) item.classList.add('is-selected');
      const title = document.createElement('strong');
      title.textContent = system.name || system.id;
      const detail = document.createElement('span');
      detail.textContent = `${system.classification || 'Unclassified'} · ${Array.isArray(system.worlds) ? system.worlds.length : 0} worlds`;
      item.append(title, detail);
      list.append(item);
    });
  }
  function selectSystem(id) {
    const system=systems().find(s=>s.id===id); if(!system)return;
    if (system.constellation_id && system.constellation_id !== state.selectedConstellationId) state.selectedConstellationId = system.constellation_id;
    state.selectedSystem=id;
    state.selectedWorld=null;
    state.selectedWorldId=null;
    if ($('enterWorldButton')) $('enterWorldButton').disabled=true;
    if ($('worldEntryStatus')) $('worldEntryStatus').textContent='Select a world in the character current star system to enter the test environment.';
    $('selectedName').textContent=system.name||id;
    $('selectedDescription').textContent=`${system.classification||'Unclassified'} star system in ${constellationName(system.constellation_id)}. Select a world below or open the system view.`;
    $('selectedId').textContent=id;
    $('selectedClassification').textContent=system.classification||'Unclassified';
    $('selectedCoordinates').textContent=`${system.x}, ${system.y}`;
    const worlds=Array.isArray(system.worlds)?system.worlds:[];
    $('selectedWorlds').textContent=String(worlds.length);
    const worldList=$('selectedWorldList');
    if(worldList){
      worldList.replaceChildren();
      state.selectedWorldId=null;
      if(!worlds.length){
        const empty=document.createElement('li');empty.textContent='No worlds are currently generated in this system.';worldList.append(empty);
        $('selectedName').textContent=system.name||id;
        $('selectedDescription').textContent=`${system.classification||'Unclassified'} star system. No worlds are currently generated.`;
      } else {
        worlds.forEach((entry,index)=>{
          const item=document.createElement('li');
          item.dataset.worldId=String(entry.id||index);
          item.tabIndex=0;
          item.setAttribute('role','button');
          item.setAttribute('aria-pressed','false');
          const title=document.createElement('strong');title.textContent=entry.name||entry.id||'Unnamed world';
          const detail=document.createElement('span');detail.textContent=`${String(entry.type||'unknown').replaceAll('_',' ')} · UWP ${entry.uwp||'—'} · TL ${entry.tech_level??'—'}`;
          item.append(title,detail);worldList.append(item);
        });
        selectSystemEntry(worlds[0].id||'0');
      }
    }
    renderConstellationSystemList();
    updateConstellationViewHeading();
    state.nodes.forEach((mesh,key)=>{if(mesh.material && mesh.userData?.entityType === 'system'){mesh.material.emissive?.setHex(key===id?0x68430b:0x0a2e3d);}});
    const viewButton=$('viewSystemButton'); if(viewButton){viewButton.disabled=false;viewButton.hidden=state.view==='system';viewButton.textContent='View Selected System';}
    updateWorldEntryControl();
  }
  $('constellationSystemList')?.addEventListener('click',event=>{
    const item=event.target.closest('[data-constellation-id],[data-system-id]');
    if(!item)return;
    if(item.dataset.constellationId)selectConstellation(item.dataset.constellationId);else if(item.dataset.systemId)selectSystem(item.dataset.systemId);
  });
  $('constellationSystemList')?.addEventListener('keydown',event=>{
    if(event.key!=='Enter'&&event.key!==' ')return;
    const item=event.target.closest('[data-constellation-id],[data-system-id]');
    if(item){event.preventDefault();if(item.dataset.constellationId)selectConstellation(item.dataset.constellationId);else if(item.dataset.systemId)selectSystem(item.dataset.systemId);}
  });
  $('selectedWorldList')?.addEventListener('click',event=>{
    const item=event.target.closest('[data-world-id]');
    if(item)selectSystemEntry(item.dataset.worldId);
  });
  $('selectedWorldList')?.addEventListener('keydown',event=>{
    if(event.key!=='Enter'&&event.key!==' ')return;
    const item=event.target.closest('[data-world-id]');
    if(item){event.preventDefault();selectSystemEntry(item.dataset.worldId);}
  });
  function renderConstellationMap(){
 setEntityListMode('constellation');$('universeViewToolbar')?.classList.add('hidden');$('constellationViewToolbar')?.classList.remove('hidden');const list=visibleSystems();updateConstellationViewHeading();if(!list.length){$('canvasFallback').classList.remove('hidden');$('canvasFallback').textContent='This Constellation contains no generated star systems.';setStatus('No star systems are available in this Constellation.');return;}
 try{const T=window.CORE_THREE_RENDERER.THREE,canvas=$('renderCanvas');ensureMapRenderer(canvas,0x070d17);$('canvasFallback').classList.add('hidden');state.engine.resize();clearMapGroup();const n=v=>Number.isFinite(Number(v))?Number(v):0,xs=list.map(s=>n(s.x)),ys=list.map(s=>n(s.y)),minX=Math.min(...xs),maxX=Math.max(...xs),minY=Math.min(...ys),maxY=Math.max(...ys),span=Math.max(maxX-minX,maxY-minY,1),scale=38/span,coords=new Map(list.map(s=>[s.id,new T.Vector3((n(s.x)-(minX+maxX)/2)*scale,0,(n(s.y)-(minY+maxY)/2)*scale)])),ids=new Set(list.map(s=>s.id)),routes=state.navigation?.routes||state.navigation?.edges||[];
 routes.filter(r=>ids.has(r.from)&&ids.has(r.to)).forEach((r,i)=>mapLine(coords.get(r.from),coords.get(r.to),0x2e617d,'route-'+i));
 list.forEach((s,i)=>{const p=coords.get(s.id),m=new T.Mesh(new T.SphereGeometry(.72,20,16),new T.MeshStandardMaterial({color:0x2eaccd,emissive:0x176b88,emissiveIntensity:.8}));m.position.copy(p);m.userData={entityId:s.id,entityType:'system'};state.mapGroup.add(m);state.nodes.set(s.id,m);const a=i/Math.max(1,list.length)*Math.PI*2;createMapLabel(s.name||s.id,(s.worlds?.length||0)+' worlds',p.clone().add(new T.Vector3(Math.cos(a)*2.5,2.1,Math.sin(a)*2.5)),5.4,1.35,state.mapGroup,'system-label-'+i);});
 const focus=ids.has(currentSystemId())?currentSystemId():(ids.has(state.selectedSystem)?state.selectedSystem:list[0].id);mapCamera(coords.get(focus),Math.max(22,Math.min(78,span*1.65)));state.engine.render();setStatus(list.length+' star systems in '+constellationName(state.selectedConstellationId)+' · '+routes.filter(r=>ids.has(r.from)&&ids.has(r.to)).length+' navigation links · drag to orbit · right-drag to pan · wheel to zoom');selectSystem(ids.has(state.selectedSystem)?state.selectedSystem:focus);
 }catch(e){$('canvasFallback').classList.remove('hidden');$('canvasFallback').textContent='Three.js map initialization failed: '+(e.message||e);setStatus('Map initialization failed.');}
}
  function renderUniverseMap(){
 state.view='universe';$('universeViewToolbar')?.classList.remove('hidden');$('constellationViewToolbar')?.classList.add('hidden');$('systemViewPanel')?.classList.add('hidden');$('renderCanvas')?.parentElement?.classList.remove('hidden');$('selectedPanel')?.classList.remove('hidden');$('systemWorldInspector')?.classList.add('hidden');$('viewSystemButton')?.removeAttribute('hidden');setEntityListMode('constellation');const list=constellations();if(!list.length){$('canvasFallback').classList.remove('hidden');$('canvasFallback').textContent='No constellations are available in this Universe.';setStatus('No constellations are available.');return;}
 try{const T=window.CORE_THREE_RENDERER.THREE,canvas=$('renderCanvas');ensureMapRenderer(canvas,0x050a13);$('canvasFallback').classList.add('hidden');state.engine.resize();clearMapGroup();const n=v=>Number.isFinite(Number(v))?Number(v):0,raw=list.map(item=>{const related=systems().filter(s=>s.constellation_id===item.id);return{item,x:Number.isFinite(Number(item.x))?Number(item.x):(related.length?related.reduce((a,s)=>a+n(s.x),0)/related.length:0),y:Number.isFinite(Number(item.y))?Number(item.y):(related.length?related.reduce((a,s)=>a+n(s.y),0)/related.length:0)};}),xs=raw.map(v=>v.x),ys=raw.map(v=>v.y),span=Math.max(Math.max(...xs)-Math.min(...xs),Math.max(...ys)-Math.min(...ys),1),scale=48/span,cx=(Math.min(...xs)+Math.max(...xs))/2,cy=(Math.min(...ys)+Math.max(...ys))/2,coords=new Map(raw.map(v=>[v.item.id,new T.Vector3((v.x-cx)*scale,0,(v.y-cy)*scale)]));
 const routes=state.navigation?.routes||state.navigation?.edges||[],links=new Set();routes.forEach(r=>{const a=systems().find(s=>s.id===r.from),b=systems().find(s=>s.id===r.to);if(a&&b&&a.constellation_id!==b.constellation_id)links.add([a.constellation_id,b.constellation_id].sort().join('|'));});[...links].forEach((pair,i)=>{const ids=pair.split('|');if(coords.has(ids[0])&&coords.has(ids[1]))mapLine(coords.get(ids[0]),coords.get(ids[1]),0x347b9c,'universe-route-'+i);});
 raw.forEach((v,i)=>{const item=v.item,p=coords.get(item.id),count=systems().filter(s=>s.constellation_id===item.id).length,r=1.2+Math.min(.55,Math.sqrt(count)*.11),m=new T.Mesh(new T.SphereGeometry(r,24,18),new T.MeshStandardMaterial({color:0x248eae,emissive:item.id===state.selectedConstellationId?0x6b4f16:0x104563,emissiveIntensity:1.05}));m.position.copy(p);m.userData={entityId:item.id,entityType:'constellation'};state.mapGroup.add(m);state.nodes.set(item.id,m);const a=i/Math.max(1,raw.length)*Math.PI*2;createMapLabel(item.name||item.id,count+' star systems',p.clone().add(new T.Vector3(Math.cos(a)*3.2,3,Math.sin(a)*3.2)),7.2,1.8,state.mapGroup,'constellation-label-'+i);});
 mapCamera(new T.Vector3(),Math.max(34,Math.min(92,span*scale*1.42)));state.engine.render();selectConstellation(list.some(v=>v.id===state.selectedConstellationId)?state.selectedConstellationId:list[0].id);setStatus(list.length+' constellations · '+systems().length+' star systems · select a constellation · drag to orbit · right-drag to pan · wheel to zoom');
 }catch(e){$('canvasFallback').classList.remove('hidden');$('canvasFallback').textContent='Universe map initialization failed: '+(e.message||e);setStatus('Map initialization failed.');}
}
  function clearMapGroup(){if(!state.mapGroup)return;state.nodes.clear();while(state.mapGroup.children.length){const o=state.mapGroup.children[0];state.mapGroup.remove(o);o.traverse?.(c=>{c.geometry?.dispose?.();const ms=Array.isArray(c.material)?c.material:[c.material];ms.filter(Boolean).forEach(m=>{m.map?.dispose?.();m.dispose?.();});});}}
  function mapLine(a,b,color,name){const T=window.CORE_THREE_RENDERER.THREE,l=new T.Line(new T.BufferGeometry().setFromPoints([a,b]),new T.LineBasicMaterial({color,transparent:true,opacity:.72}));l.name=name;state.mapGroup.add(l);}
  function mapCamera(target,radius){const t=state.mapTarget=target.clone(),r=state.mapRadius=radius;state.mapTheta??=-Math.PI/2;state.mapPhi??=Math.PI/3;state.mapCamera.position.set(t.x+r*Math.sin(state.mapPhi)*Math.cos(state.mapTheta),t.y+r*Math.cos(state.mapPhi),t.z+r*Math.sin(state.mapPhi)*Math.sin(state.mapTheta));state.mapCamera.lookAt(t);state.mapCamera.updateMatrixWorld(true);state.mapCamera.updateProjectionMatrix();}
  function mapControls(canvas){const T=window.CORE_THREE_RENDERER.THREE;state.mapRaycaster=new T.Raycaster();state.mapPointer=new T.Vector2();canvas.addEventListener('contextmenu',e=>e.preventDefault());canvas.addEventListener('pointerdown',e=>{state.mapDrag={id:e.pointerId,x:e.clientX,y:e.clientY,button:e.button,moved:false};canvas.setPointerCapture?.(e.pointerId);});canvas.addEventListener('pointermove',e=>{const p=state.mapDrag;if(!p||p.id!==e.pointerId)return;const dx=e.clientX-p.x,dy=e.clientY-p.y;if(Math.hypot(dx,dy)>5)p.moved=true;p.x=e.clientX;p.y=e.clientY;if(p.button===2){state.mapCamera.updateMatrixWorld(true);const right=new T.Vector3().setFromMatrixColumn(state.mapCamera.matrixWorld,0),up=new T.Vector3().setFromMatrixColumn(state.mapCamera.matrixWorld,1);state.mapTarget.addScaledVector(right,-dx*state.mapRadius*.0018).addScaledVector(up,dy*state.mapRadius*.0018);}else{state.mapTheta-=dx*.006;state.mapPhi=Math.max(.16,Math.min(Math.PI-.16,state.mapPhi-dy*.006));}mapCamera(state.mapTarget,state.mapRadius);state.engine.render();});const finish=e=>{const p=state.mapDrag;if(!p||p.id!==e.pointerId)return;state.mapDrag=null;if(!p.moved&&e.type==='pointerup'){const r=canvas.getBoundingClientRect();state.mapPointer.set((e.clientX-r.left)/r.width*2-1,-(e.clientY-r.top)/r.height*2+1);state.mapRaycaster.setFromCamera(state.mapPointer,state.mapCamera);const hit=state.mapRaycaster.intersectObjects([...state.nodes.values()],false)[0]?.object,d=hit?.userData;if(d?.entityId){if(d.entityType==='constellation')selectConstellation(d.entityId);else selectSystem(d.entityId);}}};canvas.addEventListener('pointerup',finish);canvas.addEventListener('pointercancel',finish);canvas.addEventListener('wheel',e=>{e.preventDefault();mapCamera(state.mapTarget,Math.max(4,Math.min(220,state.mapRadius*Math.exp(e.deltaY*.001))));state.engine.render();},{passive:false});}
  function ensureMapRenderer(canvas,bg){if(state.engine)return;const T=window.CORE_THREE_RENDERER?.THREE;if(!T||!window.CORE_THREE_RENDERER?.create)throw Error('Local Three.js renderer is unavailable.');state.engine=window.CORE_THREE_RENDERER.create(canvas,{background:bg,autoRender:false});state.scene=state.engine.scene;state.mapCamera=state.engine.camera;state.mapGroup=new T.Group();state.scene.add(state.mapGroup);state.mapCamera.position.set(0,35,55);state.mapCamera.lookAt(0,0,0);window.CORE_DIAGNOSTICS?.captureScene?.(state.scene,'universe-constellation-map',state.mapCamera);mapControls(canvas);window.addEventListener('resize',()=>state.engine?.resize());if('ResizeObserver'in window){state.resizeObserver=new ResizeObserver(()=>state.engine?.resize());state.resizeObserver.observe(canvas.parentElement);}}

  function renderMap() { if (state.view === 'universe') renderUniverseMap(); else if (state.view === 'constellation') renderConstellationMap(); }

  function setEntityListMode(mode) {
    const systemsList = $('constellationSystemList');
    const worldsList = $('selectedWorldList');
    const heading = $('entityListHeading');
    const showingWorlds = mode === 'system';
    systemsList?.classList.toggle('hidden', showingWorlds);
    worldsList?.classList.toggle('hidden', !showingWorlds);
    if (heading) heading.textContent = showingWorlds ? 'WORLDS IN THIS SYSTEM' : (state.view === 'universe' ? 'CONSTELLATIONS IN THIS UNIVERSE' : 'STAR SYSTEMS IN THIS CONSTELLATION');
  }
  function drawSystemView(systemId) {
    const system=systems().find(item=>item.id===systemId);
    if(!system) return;
    if(typeof window.CORE_SYSTEM_VIEW?.open !== 'function') {
      $('systemViewFallback').classList.remove('hidden');
      $('systemViewFallback').textContent='The star system detail viewer could not be loaded. Refresh the page and check system-view.js.';
      return;
    }
    state.selectedSystem = normalizeEntityId(system.id);
    const selectedWorld = state.selectedWorld;
    state.universeCamera = state.mapCamera ? { position:state.mapCamera.position.clone(),target:state.mapTarget.clone(),radius:state.mapRadius,theta:state.mapTheta,phi:state.mapPhi } : null;
    state.view = 'system';
    $('selectedPanel')?.classList.add('hidden');
    $('systemWorldInspector')?.classList.remove('hidden');
    const viewButton=$('viewSystemButton'); if(viewButton) viewButton.hidden=true;
    setEntityListMode('system');
    state.selectedConstellationId = system.constellation_id || state.selectedConstellationId;
    updateConstellationViewHeading();
    window.CORE_SYSTEM_VIEW.open(system);
    if (selectedWorld && Array.isArray(system.worlds) && system.worlds.some(world => world.id === selectedWorld.id)) {
      window.CORE_SYSTEM_VIEW.select?.(selectedWorld);
    }
    $('systemViewTitle').textContent='System View';
    $('systemViewName').textContent=system.name||system.id;
    $('systemViewPanel').classList.remove('hidden');
    $('constellationViewToolbar')?.classList.add('hidden');
    $('renderCanvas').parentElement.classList.add('hidden');
  }
  $('viewSystemButton')?.addEventListener('click',()=>{if(state.view==='universe'){if(!state.selectedConstellationId)return;state.view='constellation';setEntityListMode('constellation');renderMap();return;}if(state.view==='constellation'&&state.selectedSystem)drawSystemView(state.selectedSystem);});
  window.addEventListener('core:world-selected', event => {
    state.selectedWorld = event.detail?.world || null;
    state.selectedWorldId = state.selectedWorld ? normalizeEntityId(state.selectedWorld.id) : null;
    $('selectedWorldList')?.querySelectorAll('[data-world-id]').forEach(item => {
      const active = item.dataset.worldId === state.selectedWorldId;
      item.classList.toggle('is-selected', active);
      item.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    updateWorldEntryControl();
  });
  $('enterWorldButton')?.addEventListener('click', () => {
    const context = selectedWorldEntryContext();
    if (!context.ok || !state.character?.id) {
      updateWorldEntryControl();
      return;
    }
    const target = new URL('world.php', window.location.href);
    target.searchParams.set('character_id', state.character.id);
    target.searchParams.set('system_id', context.system.id);
    target.searchParams.set('world_id', context.world.id);
    window.location.href = target.toString();
  });
  $('travelDestination')?.addEventListener('change', async () => {
    if (state.character?.route_progress?.status === 'active') return;
    try { await previewTravelRoute(); }
    catch (error) { $('travelStatus').textContent = error.message || 'Route preview failed.'; }
  });
  $('travelButton')?.addEventListener('click', executeTravel);
  $('backToUniverseButton')?.addEventListener('click',()=>{
    const system=systems().find(item=>item.id===state.selectedSystem);
    if(system?.constellation_id) state.selectedConstellationId=system.constellation_id;
    state.view='constellation';
    const viewButton=$('viewSystemButton'); if(viewButton) viewButton.hidden=false;
    setEntityListMode('constellation');
    $('systemViewPanel').classList.add('hidden');
    $('selectedPanel')?.classList.remove('hidden');
    $('systemWorldInspector')?.classList.add('hidden');
    $('viewSystemButton')?.removeAttribute('hidden');
    $('constellationViewToolbar')?.classList.remove('hidden');
    $('renderCanvas').parentElement.classList.remove('hidden');
    window.CORE_SYSTEM_VIEW?.close();
    updateConstellationViewHeading();
    renderMap();
    if(state.universeCamera&&state.mapCamera){state.mapCamera.position.copy(state.universeCamera.position);state.mapTarget.copy(state.universeCamera.target);state.mapRadius=state.universeCamera.radius;state.mapTheta=state.universeCamera.theta;state.mapPhi=state.universeCamera.phi;state.mapCamera.lookAt(state.mapTarget);state.engine?.render();}
    state.universeCamera = null;
  });
  $('constellationSelect')?.addEventListener('change',event=>{
    const nextId=String(event.target.value||'');
    if(!constellations().some(item=>item.id===nextId)) return;
    state.selectedConstellationId=nextId;
    state.selectedSystem=null;
    state.selectedWorld=null;
    state.selectedWorldId=null;
    state.view='constellation';
    const viewButton=$('viewSystemButton'); if(viewButton) viewButton.hidden=false;
    setEntityListMode('constellation');
    state.universeCamera=null;
    $('systemViewPanel').classList.add('hidden');
    $('selectedPanel')?.classList.remove('hidden');
    $('systemWorldInspector')?.classList.add('hidden');
    $('viewSystemButton')?.removeAttribute('hidden');
    $('constellationViewToolbar')?.classList.remove('hidden');
    $('renderCanvas').parentElement.classList.remove('hidden');
    window.CORE_SYSTEM_VIEW?.close();
    renderMap();
  });
  async function start() {
    if(!state.universe||!state.character){throw new Error('The selected character or assigned universe was not embedded in the gameplay page. Return to Character Selection and choose Play again.');}
    if(!state.universe.id||!Array.isArray(state.universe.baseline?.systems))throw new Error('The assigned universe record is missing its ID or generated star-system data.');
    const activeUniverseId = String(state.character.active_universe_id || state.character.universe_id || '');
    if(activeUniverseId!==state.universe.id)throw new Error('The selected character is not currently in the universe loaded by this page.');
    if(state.character.lifecycle?.enabled===false)throw new Error('This character is disabled. Enable it in the Workbench before playing.');
    if(state.character.lifecycle?.locked===true)throw new Error('This character is locked. Unlock it in the Workbench before playing.');
    $('gameLayout').classList.remove('hidden');
    state.selectedConstellationId = currentConstellationId() || constellations()[0]?.id || '';
    state.view = 'universe';
    setEntityListMode('constellation');
    updateCharacterPanel();
    if (multiplayerUrl) setMultiplayerStatus(window.Colyseus?.Client ? 'Ready to connect. Presence only; gameplay synchronization is not active yet.' : 'Colyseus browser SDK unavailable.');
    let navigationWarning = '';
    try { await loadNavigation(); } catch (error) { state.navigation = null; navigationWarning = ` Navigation links could not be loaded: ${error.message}`; }
    selectConstellation(state.selectedConstellationId || constellations()[0]?.id);
    renderMap();
    populateTravelDestinations();
    notice(`Loaded ${state.character.name} into ${state.universe.name||'the assigned universe'} · ${constellationName(state.selectedConstellationId)}.${navigationWarning}`, navigationWarning ? 'error' : 'success');
  }
  start().catch(error=>{notice(`Could not enter gameplay: ${error.message}`,'error');setStatus('Gameplay initialization failed.');});
})();
