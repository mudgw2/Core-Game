import { GLTFLoader } from '../assets/vendor/three/0.170.0/examples/jsm/loaders/GLTFLoader.js';

(() => {
  'use strict';
  const THREE = window.CORE_THREE_RENDERER?.THREE;
  if (!THREE || !window.CORE_THREE_RENDERER?.create) {
    console.warn('CORE roster previews require the local Three.js renderer.');
    return;
  }
  const modelUrl = new URL('../assets/models/characters/core-humanoid.glb', import.meta.url);
  const dispose = [];
  const makeMaterial = color => new THREE.MeshStandardMaterial({ color, roughness: .72, metalness: .08 });
  const createView = (canvas, background, distance) => {
    const view = window.CORE_THREE_RENDERER.create(canvas, { background, autoRender: false });
    view.camera.position.set(0, 1.1, distance);
    view.camera.lookAt(0, 1, 0);
    view.camera.fov = 38;
    view.camera.updateProjectionMatrix();
    view.scene.add(new THREE.HemisphereLight(0xdceaff, 0x28303d, 1.5));
    const key = new THREE.DirectionalLight(0xffe4c2, 2.0);
    key.position.set(3, 5, 4); view.scene.add(key);
    const fill = new THREE.DirectionalLight(0x8ab8ff, .7);
    fill.position.set(-4, 2, -3); view.scene.add(fill);
    let dragging = false, lastX = 0, lastY = 0, theta = 0, phi = Math.PI / 2.05, radius = distance;
    const updateCamera = () => {
      view.camera.position.set(radius * Math.sin(phi) * Math.sin(theta), 1 + radius * Math.cos(phi), radius * Math.sin(phi) * Math.cos(theta));
      view.camera.lookAt(0, 1, 0);
    };
    canvas.addEventListener('pointerdown', e => { dragging = true; lastX = e.clientX; lastY = e.clientY; canvas.setPointerCapture?.(e.pointerId); });
    canvas.addEventListener('pointermove', e => { if (!dragging) return; theta -= (e.clientX-lastX)*.008; phi = THREE.MathUtils.clamp(phi+(e.clientY-lastY)*.006,.35,Math.PI-.35); lastX=e.clientX;lastY=e.clientY;updateCamera(); });
    canvas.addEventListener('pointerup', () => { dragging=false; });
    canvas.addEventListener('pointercancel', () => { dragging=false; });
    canvas.addEventListener('wheel', e => { e.preventDefault(); radius=THREE.MathUtils.clamp(radius+e.deltaY*.006,2.1,9);updateCamera(); }, {passive:false});
    updateCamera();
    return view;
  };
  const loadHumanoid = async (view, tint, index) => {
    const loader = new GLTFLoader();
    try {
      const gltf = await loader.loadAsync(modelUrl.href);
      const root = gltf.scene;
      root.updateMatrixWorld(true);
      let bounds = new THREE.Box3().setFromObject(root);
      const size = new THREE.Vector3(); bounds.getSize(size);
      const scale = 1.95 / Math.max(.001, size.y);
      root.scale.setScalar(scale);
      root.updateMatrixWorld(true);
      bounds.setFromObject(root);
      const center = new THREE.Vector3(); bounds.getCenter(center);
      root.position.sub(center); root.position.y += size.y * scale / 2;
      root.traverse(object => {
        if (!object.isMesh) return;
        object.castShadow = false; object.receiveShadow = false;
        const appearance = window.CORE_APPEARANCE?.normalize({tint}) || {tint};
        const [r,g,b] = window.CORE_APPEARANCE?.colorComponents(appearance) || [0.38,.85,.9];
        const material = makeMaterial(new THREE.Color().setRGB(r,g,b,THREE.SRGBColorSpace));
        object.material = material;
      });
      view.scene.add(root);
      if (gltf.animations?.length) {
        const clip = gltf.animations.find(a => /^idle_a$/i.test(a.name))
          || gltf.animations.find(a => /^idle_subtle$/i.test(a.name))
          || gltf.animations.find(a => /^rest_pose$/i.test(a.name));
        if (clip) { const mixer = new THREE.AnimationMixer(root); mixer.clipAction(clip).play(); view.render(); const clock = new THREE.Clock(); const tick = () => { if(view.isDisposed)return; mixer.update(Math.min(.05,clock.getDelta())); view.render(); requestAnimationFrame(tick); }; tick(); }
      }
      view.render();
    } catch (error) {
      console.warn('CORE roster humanoid preview failed; using primitive fallback.', error);
      const material = makeMaterial(tint || '#61d8e8');
      const body = new THREE.Mesh(new THREE.CapsuleGeometry(.28,.9,5,10),material); body.position.y=.88; view.scene.add(body);
      const head = new THREE.Mesh(new THREE.SphereGeometry(.22,16,12),material); head.position.y=1.55; view.scene.add(head); view.render();
    }
  };
  document.querySelectorAll('.character-portrait-canvas').forEach((canvas,index) => {
    try {
      const view=createView(canvas,0x070d17,3.8); dispose.push(view);
      const tint=canvas.dataset.tint || '#61d8e8';
      loadHumanoid(view,tint,index);
    } catch(error) { console.warn('CORE character portrait preview failed',error); }
  });
  document.querySelectorAll('.character-universe-canvas').forEach((canvas,index) => {
    let systems=[]; try { systems=JSON.parse(canvas.dataset.systems||'[]'); } catch(_) {}
    const system=systems[0]; if(!system) return;
    try {
      const view=createView(canvas,0x050a13,15); dispose.push(view);
      const star=new THREE.Mesh(new THREE.SphereGeometry(.85,24,16),new THREE.MeshBasicMaterial({color:0xffa63d})); view.scene.add(star);
      const worlds=Array.isArray(system.worlds)?system.worlds:[];
      const layout=window.CORE_ORBITS?window.CORE_ORBITS.layout(worlds,3,10.5):[];
      layout.forEach((entry,i)=>{
        const points=[]; for(let p=0;p<=128;p++){const a=p/128*Math.PI*2;points.push(new THREE.Vector3(Math.cos(a)*entry.radius,0,Math.sin(a)*entry.radius));}
        const orbit=new THREE.LineLoop(new THREE.BufferGeometry().setFromPoints(points),new THREE.LineBasicMaterial({color:0x35516a,transparent:true,opacity:.65}));view.scene.add(orbit);
        const world=entry.world, size=THREE.MathUtils.clamp((Number(world.size)||3)*.055,.22,.72);
        const mesh=new THREE.Mesh(new THREE.SphereGeometry(size,18,12),makeMaterial(world.type==='gas_giant'?0xb87b48:0x409fbd));
        mesh.position.set(Math.cos(entry.phase)*entry.radius,0,Math.sin(entry.phase)*entry.radius);view.scene.add(mesh);
        mesh.userData.orbit={radius:entry.radius,phase:entry.phase,speed:entry.angularSpeed};
      });
      const clock=new THREE.Clock();
      const animate=()=>{if(view.isDisposed)return;const t=clock.getElapsedTime();view.scene.traverse(o=>{if(o.userData.orbit){const q=o.userData.orbit,a=q.phase+t*q.speed;o.position.x=Math.cos(a)*q.radius;o.position.z=Math.sin(a)*q.radius;}});view.render();requestAnimationFrame(animate);};animate();
    } catch(error) { console.warn('CORE character location preview failed',error); }
  });
  window.addEventListener('pagehide',()=>dispose.forEach(view=>view.dispose()),{once:true});
})();
