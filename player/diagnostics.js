(() => {
  'use strict';
  if (window.CORE_DIAGNOSTICS) return;
  const MAX_EVENTS = 100;
  const events = [];
  const scenes = new Map();
  const safe = value => {
    try { return JSON.parse(JSON.stringify(value, (key, item) => {
      if (typeof item === 'function') return `[Function ${item.name || 'anonymous'}]`;
      if (item instanceof Error) return {name:item.name,message:item.message,stack:item.stack};
      return item;
    })); } catch (_) { return String(value); }
  };
  const push = (type, detail = {}) => {
    events.push({time:new Date().toISOString(),type,detail:safe(detail)});
    if (events.length > MAX_EVENTS) events.splice(0, events.length - MAX_EVENTS);
  };
  const redact = value => {
    let text = typeof value === 'string' ? value : JSON.stringify(value);
    text = String(text || '').replace(/("?(?:password|token|csrf|secret|cookie|authorization|session_id|api_key)"?\s*[:=]\s*")[^"]*/gi, '$1[REDACTED]')
      .replace(/(Bearer\s+)[A-Za-z0-9._~+\/-]+/gi, '$1[REDACTED]')
      .replace(/((?:password|token|csrf|secret|session_id|api_key)\s*[=:]\s*)[^\s,;]+/gi, '$1[REDACTED]')
      .replace(/([?&](?:token|csrf|key|session)=)[^&\s]+/gi, '$1[REDACTED]');
    return text.length > 12000 ? text.slice(0,12000) + '[truncated]' : text;
  };
  // Instrument same-origin CORE API traffic without consuming the caller's response body.
  if (!window.__CORE_FETCH_DIAGNOSTICS__) {
    window.__CORE_FETCH_DIAGNOSTICS__ = true;
    const nativeFetch = window.fetch.bind(window);
    window.fetch = async (input, init = {}) => {
      let url = ''; try { url = new URL(typeof input === 'string' ? input : input.url, location.href).href; } catch (_) {}
      const isApi = url.startsWith(location.origin) && /\/api\//i.test(new URL(url).pathname);
      if (!isApi) return nativeFetch(input, init);
      const clientRequestId = (crypto.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random()}`);
      const headers = new Headers(init.headers || (input instanceof Request ? input.headers : undefined));
      headers.set('X-CORE-Client-Request-ID', clientRequestId);
      const requestInit = {...init, headers};
      const started = performance.now();
      try {
        const response = await nativeFetch(input, requestInit);
        let body = '';
        try { body = await response.clone().text(); } catch (_) {}
        const serverRequestId = response.headers.get('X-CORE-Request-ID') || null;
        if (!response.ok) push('api_request_failed', {url:new URL(url).pathname,method:requestInit.method || (input instanceof Request ? input.method : 'GET'),status:response.status,statusText:response.statusText,duration_ms:Math.round(performance.now()-started),client_request_id:clientRequestId,server_request_id:serverRequestId,response_body:redact(body)});
        else push('api_request_completed', {url:new URL(url).pathname,status:response.status,duration_ms:Math.round(performance.now()-started),client_request_id:clientRequestId,server_request_id:serverRequestId});
        return response;
      } catch (error) {
        push('api_network_failure', {url:url ? new URL(url).pathname : '[unresolved]',duration_ms:Math.round(performance.now()-started),client_request_id:clientRequestId,error:{name:error?.name,message:error?.message,stack:error?.stack}});
        throw error;
      }
    };
  }
  const vector = v => v && Number.isFinite(v.x) ? {x:v.x,y:v.y,z:v.z} : null;
  const snapshotScene = (scene, label, camera = null) => {
    if (!scene?.isScene) return null;
    const THREE = window.CORE_THREE_RENDERER?.THREE;
    const activeCamera = camera?.isCamera ? camera : scene.userData?.coreActiveCamera;
    const meshes = [];
    let visibleObjects = 0;
    scene.traverse(object => {
      if (!object.visible) return;
      visibleObjects++;
      if (!object.isMesh && !object.isLine && !object.isPoints && !object.isSprite) return;
      object.updateWorldMatrix(true, false);
      const position = new THREE.Vector3();
      object.getWorldPosition(position);
      const geometry = object.geometry;
      const bounds = geometry?.boundingSphere;
      if (geometry && !bounds) geometry.computeBoundingSphere();
      const sphere = geometry?.boundingSphere;
      const worldSphere = sphere ? sphere.clone().applyMatrix4(object.matrixWorld) : null;
      let screenProjection = null;
      let inCameraFrustum = null;
      if (activeCamera && THREE) {
        const projected = position.clone().project(activeCamera);
        screenProjection = {x:projected.x,y:projected.y,z:projected.z,
          insideClip:projected.x>=-1&&projected.x<=1&&projected.y>=-1&&projected.y<=1&&projected.z>=-1&&projected.z<=1};
        const frustum = new THREE.Frustum();
        const matrix = new THREE.Matrix4().multiplyMatrices(activeCamera.projectionMatrix, activeCamera.matrixWorldInverse);
        frustum.setFromProjectionMatrix(matrix);
        inCameraFrustum = worldSphere ? frustum.intersectsSphere(worldSphere) : frustum.containsPoint(position);
      }
      const material = Array.isArray(object.material) ? object.material[0] : object.material;
      meshes.push({
        name:object.name||object.type,id:object.uuid,type:object.type,visible:object.visible,
        position:vector(position),scale:vector(object.getWorldScale(new THREE.Vector3())),
        bounds:worldSphere?{center:vector(worldSphere.center),radius:worldSphere.radius}:null,
        screenProjection,inCameraFrustum,
        geometry:geometry?{type:geometry.type,vertices:geometry.attributes?.position?.count??null,
          triangles:geometry.index?geometry.index.count/3:null}:null,
        material:material?{type:material.type,name:material.name,color:material.color?.getHexString?.()||null,
          opacity:material.opacity,transparent:material.transparent,wireframe:material.wireframe}:null,
        renderOrder:object.renderOrder,frustumCulled:object.frustumCulled
      });
    });
    const renderer = window.CORE_THREE_RENDERER?.getForCanvas?.(document.querySelector('canvas'));
    return {label,ready:true,objectCount:scene.children.length,visibleObjectCount:visibleObjects,
      meshCount:meshes.length,camera:activeCamera?{name:activeCamera.name,type:activeCamera.type,
        position:vector(activeCamera.position),worldPosition:vector(activeCamera.getWorldPosition(new THREE.Vector3())),
        direction:vector(activeCamera.getWorldDirection(new THREE.Vector3())),fov:activeCamera.fov,
        near:activeCamera.near,far:activeCamera.far}:null,meshes};
  };
  const api = window.CORE_DIAGNOSTICS = {
    version:'1',
    captureScene(scene,label='scene',camera=null) { if (scene?.isScene) scenes.set(label,{scene,camera}); },
    event(type,detail={}) { push(type,detail); },
    collect() {
      const canvases = [...document.querySelectorAll('canvas')].map(c => ({id:c.id,width:c.width,height:c.height,clientWidth:c.clientWidth,clientHeight:c.clientHeight,rect:(()=>{const r=c.getBoundingClientRect();return{x:r.x,y:r.y,width:r.width,height:r.height};})()}));
      const gl = (() => { const c=document.querySelector('canvas'); if(!c)return null; try { const g=c.getContext('webgl2')||c.getContext('webgl'); return g?{version:g.getParameter(g.VERSION),renderer:g.getParameter(g.RENDERER),vendor:g.getParameter(g.VENDOR),contextLost:g.isContextLost()}:null; } catch(e){return {error:String(e)};} })();
      return {report_id:crypto.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(16).slice(2)}`,
        created_at:new Date().toISOString(),core_version:document.querySelector('.build-tag')?.textContent?.trim()||'unknown',
        client:{url:location.pathname, userAgent:navigator.userAgent,language:navigator.language,platform:navigator.platform,
          viewport:{width:innerWidth,height:innerHeight,devicePixelRatio},online:navigator.onLine,visibility:document.visibilityState,
          memory:performance.memory?{usedJSHeapSize:performance.memory.usedJSHeapSize,totalJSHeapSize:performance.memory.totalJSHeapSize}:null,
          canvases,webgl:gl},
        character_id:document.body.dataset.characterId||'',
        diagnostics:{events:[...events],scenes:[...scenes.entries()].map(([label,entry])=>snapshotScene(entry.scene,label,entry.camera)),
          page:{view:window.CORE_GAME_STATE?.view||null,notice:document.getElementById('notice')?.textContent||'',
            scripts:[...document.scripts].map(s=>({src:s.src||'inline',loaded:!!s.src&&!!s.sheet})).filter(s=>s.src!=='inline')}}};
    },
    async download() { const report=api.collect(); const blob=new Blob([JSON.stringify(report,null,2)],{type:'application/json'}); const url=URL.createObjectURL(blob); const a=document.createElement('a');a.href=url;a.download=`CORE-diagnostics-${report.report_id}.json`;a.click();setTimeout(()=>URL.revokeObjectURL(url),1500);return report; },
    async selfTest() {
      const response = await fetch(`${document.body.dataset.apiRoot||''}/api/diagnostics-self-test.php`, {method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','X-CORE-CSRF':document.body.dataset.csrfToken||''}});
      const result = await response.json().catch(()=>({ok:false,error:{code:`HTTP ${response.status}`}}));
      if (!response.ok || !result.ok) throw new Error(result.error?.code || `HTTP ${response.status}`);
      push('diagnostics_self_test_passed', result.diagnostics);
      return result;
    },
    async submit() {
      const report=api.collect(); const response=await fetch(`${document.body.dataset.apiRoot||''}/api/diagnostics-report.php`,{
        method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CORE-CSRF':document.body.dataset.csrfToken||''},
        body:JSON.stringify(report),credentials:'same-origin'});
      const result=await response.json().catch(()=>({ok:false,error:{message:`Server returned HTTP ${response.status}`}}));
      if(!response.ok||!result.ok)throw new Error(result.error?.message||result.error?.code||`HTTP ${response.status}`);
      push('report_submitted',{report_id:result.report_id});return result;
    }
  };
  window.addEventListener('error',e=>push('window_error',{message:e.message,filename:e.filename,lineno:e.lineno,colno:e.colno,error:e.error?{name:e.error.name,message:e.error.message,stack:e.error.stack}:null}));
  window.addEventListener('unhandledrejection',e=>push('unhandled_rejection',{reason:e.reason instanceof Error?{name:e.reason.name,message:e.reason.message,stack:e.reason.stack}:String(e.reason)}));
  window.addEventListener('webglcontextlost',e=>push('webgl_context_lost',{canvas:e.target?.id||'',statusMessage:e.statusMessage||''}),true);
  window.addEventListener('webglcontextrestored',e=>push('webgl_context_restored',{canvas:e.target?.id||''}),true);
  window.addEventListener('online',()=>push('network_online'));
  window.addEventListener('offline',()=>push('network_offline'));
  document.addEventListener('visibilitychange',()=>push('visibility_change',{state:document.visibilityState}));
  const originalConsoleError=console.error.bind(console);
  console.error=(...args)=>{push('console_error',{arguments:args.map(safe)});originalConsoleError(...args);};
  push('diagnostics_initialized',{href:location.pathname,core_version:document.querySelector('.build-tag')?.textContent?.trim()||'unknown',world_id:document.body.dataset.worldId||''});
  document.addEventListener('DOMContentLoaded',()=>{
    const status=document.getElementById('diagnosticsStatus');
    document.getElementById('diagnosticsDownload')?.addEventListener('click',async()=>{try{await api.download();if(status)status.textContent='Diagnostic JSON downloaded.';}catch(e){if(status)status.textContent=`Download failed: ${e.message}`;}});
    document.getElementById('diagnosticsSelfTest')?.addEventListener('click',async()=>{try{const result=await api.selfTest();if(status)status.textContent=`Logger self-test ${result.diagnostics.ok?'passed':'failed'} (${result.diagnostics.test_id}).`;}catch(e){if(status)status.textContent=`Logger self-test failed: ${e.message}`;}});
    document.getElementById('diagnosticsSubmit')?.addEventListener('click',async()=>{const button=document.getElementById('diagnosticsSubmit');try{button.disabled=true;if(status)status.textContent='Submitting diagnostic report…';const result=await api.submit();if(status)status.textContent=`Saved. Report ID: ${result.report_id}`;}catch(e){if(status)status.textContent=`Submission failed: ${e.message}. Download the JSON and keep it for review.`;}finally{button.disabled=false;}});
  });
})();
