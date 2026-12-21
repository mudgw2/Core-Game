(() => {
  'use strict';
  const byId = id => document.getElementById(id);
  const view = {
    lifecycle: null, scene: null, camera: null, canvas: null,
    activeSystemId: null, planetMeshes: new Map(), moonEntries: [],
    resizeHandler: null, observer: null, frame: 0, startTime: 0,
    pointer: null, dragged: false, target: null, radius: 24,
    theta: -Math.PI / 2.25, phi: Math.PI / 2.75, raycaster: null,
    disposed: false
  };
  const palettes = {
    gas_giant: 0xc27b45, asteroid: 0x7d8078, airless: 0x92979e,
    exotic: 0x8c63c7, ocean: 0x2e78c7, desert: 0xc29252,
    large_terrestrial: 0x599f6b, temperate: 0x40a688
  };
  const display = value => value === undefined || value === null || value === '' ? '—' : String(value);
  const three = () => window.CORE_THREE_RENDERER?.THREE;
  function selectWorld(world) {
    if (!world) return;
    window.CORE_SELECTED_WORLD = world;
    window.dispatchEvent(new CustomEvent('core:world-selected', { detail: { world } }));
    byId('systemWorldName').textContent = world.name || world.id || 'Unnamed world';
    byId('systemWorldDescription').textContent = `${String(world.type || 'unknown').replaceAll('_', ' ')} world · Generated from the universe seed.`;
    byId('systemWorldType').textContent = String(world.type || 'unknown').replaceAll('_', ' ');
    byId('systemWorldSystemSeed').textContent = display(world.system_seed);
    byId('systemWorldSeed').textContent = display(world.seed);
    byId('systemWorldUwp').textContent = display(world.uwp);
    byId('systemWorldStarport').textContent = display(world.starport);
    byId('systemWorldSize').textContent = display(world.size);
    byId('systemWorldAtmosphere').textContent = display(world.atmosphere);
    byId('systemWorldHydrographics').textContent = display(world.hydrographics);
    byId('systemWorldPopulation').textContent = display(world.population);
    byId('systemWorldTech').textContent = display(world.tech_level);
    view.planetMeshes.forEach((mesh, id) => {
      const material = mesh.material;
      if (material?.emissive) material.emissive.setHex(id === world.id ? 0x4b3d12 : 0x080b10);
    });
  }
  function makeLabel(name, subtitle, parent, width = 3.5) {
    const THREE = three();
    const canvas = document.createElement('canvas');
    canvas.width = 512; canvas.height = 128;
    const ctx = canvas.getContext('2d');
    ctx.clearRect(0, 0, 512, 128);
    ctx.textAlign = 'center'; ctx.font = 'bold 38px Arial';
    ctx.fillStyle = '#f3f8ff'; ctx.shadowColor = '#07111d'; ctx.shadowBlur = 10;
    ctx.fillText(String(name || ''), 256, 53);
    ctx.font = '24px Arial'; ctx.fillStyle = '#b7d0e2';
    ctx.fillText(String(subtitle || ''), 256, 96);
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    const material = new THREE.SpriteMaterial({ map: texture, transparent: true, depthWrite: false, depthTest: false });
    const sprite = new THREE.Sprite(material);
    sprite.scale.set(width, width * .28, 1);
    sprite.position.y = Math.max(.7, parent.userData.bodyRadius * 1.65);
    parent.add(sprite);
    return sprite;
  }
  function clear() {
    if (view.frame) cancelAnimationFrame(view.frame);
    view.frame = 0;
    view.observer?.disconnect(); view.observer = null;
    if (view.resizeHandler) window.removeEventListener('resize', view.resizeHandler);
    if (view.canvas) {
      view.canvas.removeEventListener('pointerdown', onPointerDown);
      view.canvas.removeEventListener('pointermove', onPointerMove);
      view.canvas.removeEventListener('pointerup', onPointerUp);
      view.canvas.removeEventListener('pointercancel', onPointerUp);
      view.canvas.removeEventListener('wheel', onWheel);
    }
    view.lifecycle?.dispose();
    view.lifecycle = null; view.scene = null; view.camera = null; view.canvas = null;
    view.planetMeshes.clear(); view.moonEntries = []; view.activeSystemId = null;
    view.pointer = null; view.raycaster = null;
    byId('systemViewHoverLabel')?.classList.add('hidden');
  }
  function updateCamera() {
    if (!view.camera || !view.target) return;
    const sinPhi = Math.sin(view.phi);
    view.camera.position.set(
      view.target.x + view.radius * sinPhi * Math.cos(view.theta),
      view.target.y + view.radius * Math.cos(view.phi),
      view.target.z + view.radius * sinPhi * Math.sin(view.theta)
    );
    view.camera.lookAt(view.target);
  }
  function onPointerDown(event) {
    if (event.button !== 0 && event.button !== 2) return;
    view.pointer = { x: event.clientX, y: event.clientY, button: event.button };
    view.dragged = false;
    view.canvas.setPointerCapture?.(event.pointerId);
  }
  function onPointerMove(event) {
    if (!view.pointer) return;
    const dx = event.clientX - view.pointer.x, dy = event.clientY - view.pointer.y;
    if (Math.hypot(dx, dy) > 4) view.dragged = true;
    if (view.dragged) {
      if (view.pointer.button === 2) {
        const right = new (three().Vector3)().setFromMatrixColumn(view.camera.matrix, 0);
        const up = new (three().Vector3)().setFromMatrixColumn(view.camera.matrix, 1);
        const factor = view.radius * .0018;
        view.target.addScaledVector(right, -dx * factor).addScaledVector(up, dy * factor);
      } else {
        view.theta -= dx * .006;
        view.phi = Math.max(.12, Math.min(Math.PI - .12, view.phi + dy * .006));
      }
      updateCamera();
    }
    view.pointer.x = event.clientX; view.pointer.y = event.clientY;
  }
  function onPointerUp(event) {
    if (!view.pointer) return;
    const wasDragged = view.dragged;
    view.pointer = null;
    if (!wasDragged && event.type === 'pointerup') {
      const rect = view.canvas.getBoundingClientRect();
      const pointer = new (three().Vector2)(
        ((event.clientX - rect.left) / rect.width) * 2 - 1,
        -((event.clientY - rect.top) / rect.height) * 2 + 1
      );
      view.raycaster.setFromCamera(pointer, view.camera);
      const hits = view.raycaster.intersectObjects([...view.planetMeshes.values(), ...view.moonEntries.map(entry => entry.mesh)], false);
      const world = hits[0]?.object?.userData.world || hits[0]?.object?.userData.parentWorld;
      if (world) selectWorld(world);
    }
    setTimeout(() => { view.dragged = false; }, 0);
  }
  function onWheel(event) {
    event.preventDefault();
    view.radius = Math.max(7, Math.min(75, view.radius * Math.exp(event.deltaY * .001)));
    updateCamera();
  }
  function open(system) {
    const THREE = three();
    if (!THREE || !window.CORE_THREE_RENDERER?.create) {
      const fallback = byId('systemViewFallback');
      fallback?.classList.remove('hidden');
      if (fallback) fallback.textContent = 'Three.js renderer is still loading. Please try opening the System View again.';
      return;
    }
    const canvas = byId('systemViewCanvas');
    if (!canvas) return;
    const worlds = Array.isArray(system.worlds) ? system.worlds : [];
    clear();
    view.canvas = canvas;
    view.activeSystemId = system.id || system.name || 'system';
    byId('systemViewSeed').textContent = display(system.seed || worlds[0]?.system_seed);
    byId('systemViewFallback').classList.add('hidden');
    try {
      const lifecycle = window.CORE_THREE_RENDERER.create(canvas, { background: 0x050a13, autoRender: false });
      view.lifecycle = lifecycle; view.scene = lifecycle.scene; view.camera = lifecycle.camera;
      view.scene.background = new THREE.Color(0x050a13);
      view.camera.fov = 52; view.camera.near = .01; view.camera.far = 500;
      view.camera.updateProjectionMatrix();
      view.target = new THREE.Vector3(0, 0, 0);
      view.radius = 24; view.theta = -Math.PI / 2.25; view.phi = Math.PI / 2.75;
      view.raycaster = new THREE.Raycaster();
      const ambient = new THREE.HemisphereLight(0xc8dcff, 0x202633, .72);
      view.scene.add(ambient);
      const starLight = new THREE.PointLight(0xffd09a, 220, 160, 1.6);
      starLight.position.set(0, 0, 0); view.scene.add(starLight);
      const star = new THREE.Mesh(
        new THREE.SphereGeometry(1.125, 32, 24),
        new THREE.MeshBasicMaterial({ color: 0xffa34b })
      );
      star.name = 'system-primary-star'; view.scene.add(star);
      const glow = new THREE.Mesh(
        new THREE.SphereGeometry(1.42, 24, 16),
        new THREE.MeshBasicMaterial({ color: 0xff7028, transparent: true, opacity: .12, side: THREE.BackSide, depthWrite: false })
      );
      star.add(glow);
      const orbitalLayout = window.CORE_ORBITS ? window.CORE_ORBITS.layout(worlds, 4.0, 23.0) : [];
      const planetEntries = [];
      orbitalLayout.forEach((entry, index) => {
        const world = entry.world, orbitRadius = entry.radius;
        const orbitPoints = [];
        for (let point = 0; point <= 256; point++) {
          const angle = point / 256 * Math.PI * 2;
          orbitPoints.push(new THREE.Vector3(Math.cos(angle) * orbitRadius, 0, Math.sin(angle) * orbitRadius));
        }
        const orbit = new THREE.LineLoop(new THREE.BufferGeometry().setFromPoints(orbitPoints),
          new THREE.LineBasicMaterial({ color: 0x263b4d, transparent: true, opacity: .8 }));
        orbit.name = `orbit-${index}`; view.scene.add(orbit);
        const sizeValue = Math.max(0, Math.min(10, Number(world.size) || 3));
        const bodyRadius = world.type === 'gas_giant' ? .55 + sizeValue * .055 : .2 + sizeValue * .045;
        const material = new THREE.MeshStandardMaterial({
          color: palettes[world.type] || palettes.temperate, roughness: .88, metalness: .02,
          emissive: 0x080b10, emissiveIntensity: 1
        });
        const planet = new THREE.Mesh(new THREE.SphereGeometry(bodyRadius, 28, 20), material);
        planet.position.set(Math.cos(entry.phase) * orbitRadius, 0, Math.sin(entry.phase) * orbitRadius);
        planet.userData = { world, bodyRadius }; planet.name = `world-${world.id || index}`;
        view.scene.add(planet); view.planetMeshes.set(world.id, planet);
        makeLabel(world.name || `World ${String(index + 1).padStart(2, '0')}`, `UWP ${world.uwp || '—'}`, planet, 4.2);
        planetEntries.push({ mesh: planet, phase: entry.phase, radius: orbitRadius, speed: entry.angularSpeed });
        const moons = Array.isArray(world.moons) ? world.moons : [];
        moons.forEach((moon, moonIndex) => {
          if (!moon || typeof moon !== 'object') return;
          const satelliteOrbitRadius = bodyRadius * Math.max(1.8, Math.min(4.5,
            (Number(moon.orbital_radius_planet_radii) || (2.2 + moonIndex * .7)) * .12));
          const satellitePhase = (Number(moon.phase_degrees) || 0) * Math.PI / 180;
          const orbitPoints = [];
          for (let point = 0; point <= 64; point++) {
            const angle = point / 64 * Math.PI * 2;
            orbitPoints.push(new THREE.Vector3(Math.cos(angle) * satelliteOrbitRadius, 0, Math.sin(angle) * satelliteOrbitRadius));
          }
          const satelliteOrbit = new THREE.LineLoop(new THREE.BufferGeometry().setFromPoints(orbitPoints),
            new THREE.LineBasicMaterial({ color: 0x344654, transparent: true, opacity: .72 }));
          satelliteOrbit.position.copy(planet.position); view.scene.add(satelliteOrbit);
          const satelliteDiameter = Math.max(.16, Math.min(.27,
            bodyRadius * (.12 + Math.sqrt(Math.max(0, Number(moon.diameter_km) || 500)) / 500)));
          const satellite = new THREE.Mesh(new THREE.SphereGeometry(satelliteDiameter / 2, 16, 12),
            new THREE.MeshStandardMaterial({ color: 0xb8c2cf, emissive: 0x202b3b, roughness: .92 }));
          satellite.userData = { moon, parentWorld: world };
          view.scene.add(satellite);
          makeLabel(moon.name || `Moon ${moonIndex + 1}`, `of ${world.name || world.id}`, satellite, 2.8);
          view.moonEntries.push({
            mesh: satellite, parent: planet, orbitRadius: satelliteOrbitRadius, orbit: satelliteOrbit,
            phase: satellitePhase,
            speed: (Math.PI * 2) / Math.max(30, Number(moon.orbital_period_hours) || 120) * 2.5,
            inclination: (Number(moon.inclination_degrees) || 0) * Math.PI / 180
          });
        });
        if (world.type === 'gas_giant') {
          const band = new THREE.Mesh(new THREE.TorusGeometry(bodyRadius * 1.08, Math.max(.035, bodyRadius * .06), 8, 48),
            new THREE.MeshStandardMaterial({ color: 0xd6a878, roughness: .95 }));
          band.rotation.x = .45; planet.add(band);
        }
      });
      const hoverLabel = byId('systemViewHoverLabel');
      hoverLabel?.classList.add('hidden');
      canvas.addEventListener('pointerdown', onPointerDown);
      canvas.addEventListener('pointermove', onPointerMove);
      canvas.addEventListener('pointerup', onPointerUp);
      canvas.addEventListener('pointercancel', onPointerUp);
      canvas.addEventListener('wheel', onWheel, { passive: false });
      view.resizeHandler = () => lifecycle.resize();
      window.addEventListener('resize', view.resizeHandler);
      if ('ResizeObserver' in window) {
        view.observer = new ResizeObserver(() => lifecycle.resize());
        view.observer.observe(canvas.parentElement);
      }
      updateCamera();
      const started = performance.now();
      const animate = time => {
        if (!view.lifecycle || view.lifecycle.isDisposed) return;
        const elapsed = (time - started) / 1000;
        planetEntries.forEach(entry => {
          const angle = entry.phase + elapsed * entry.speed;
          entry.mesh.position.x = Math.cos(angle) * entry.radius;
          entry.mesh.position.z = Math.sin(angle) * entry.radius;
          entry.mesh.rotation.y += .0025;
        });
        view.moonEntries.forEach(entry => {
          const angle = entry.phase + elapsed * entry.speed;
          entry.mesh.position.set(
            entry.parent.position.x + Math.cos(angle) * entry.orbitRadius,
            entry.parent.position.y + Math.sin(angle) * Math.sin(entry.inclination) * entry.orbitRadius,
            entry.parent.position.z + Math.sin(angle) * Math.cos(entry.inclination) * entry.orbitRadius
          );
          entry.orbit.position.copy(entry.parent.position);
        });
        star.rotation.y += .0008;
        lifecycle.render(time);
        view.frame = requestAnimationFrame(animate);
      };
      view.frame = requestAnimationFrame(animate);
      lifecycle.resize();
      byId('systemViewLegend').textContent = worlds.length
        ? `${worlds.length} generated worlds · Shared coplanar orbital layout · Select a planet for its UWP profile · Drag to orbit · Right-drag to pan · Scroll to zoom.`
        : 'No generated worlds are recorded for this system.';
      if (worlds.length) selectWorld(worlds[0]);
      else {
        byId('systemWorldName').textContent = 'No worlds generated';
        byId('systemWorldDescription').textContent = 'This system has no generated planetary bodies.';
        ['systemWorldType','systemWorldSystemSeed','systemWorldSeed','systemWorldUwp','systemWorldStarport','systemWorldSize','systemWorldAtmosphere','systemWorldHydrographics','systemWorldPopulation','systemWorldTech']
          .forEach(id => { byId(id).textContent = '—'; });
      }
    } catch (error) {
      clear();
      byId('systemViewFallback').classList.remove('hidden');
      byId('systemViewFallback').textContent = `3D system view could not initialize: ${error.message || error}`;
    }
  }
  window.CORE_SYSTEM_VIEW = { open, close: clear, select: selectWorld, get activeSystemId() { return view.activeSystemId; } };
  window.addEventListener('pagehide', clear, { once: true });
})();