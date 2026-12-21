(() => {
  'use strict';

  const DAY_SECONDS = 1200; // One simulated planetary day per 20 real minutes.
  const MOON_ORBIT_PATH_SEGMENTS = 64;
  const SKY_RADIUS = 18000;
  const STARFIELD_COUNT = 720;
  const SYSTEM_PLANET_SCALE = 42000;
  // Developer presentation starts disabled; normal moon rendering remains active.
  const MOON_DEBUG_VISUALS_DEFAULT = false;
  const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
  const fract = value => value - Math.floor(value);

  // UWP atmosphere is the authoritative classification. Rendering strength is
  // deliberately separate from gas composition: A-F remain conservative
  // generic profiles until a world has explicit atmospheric composition data.
  function atmosphereProfile(world) {
    // The Traveller UWP atmosphere digit is hexadecimal (0-F), not decimal.
    // World payloads differ by entry path, so resolve the same authoritative
    // digit from the direct world record or its attached geography record.
    const candidates = [
      world?.atmosphere_code,
      world?.physical?.atmosphere_code,
      world?.atmosphere,
      world?.uwp?.[2],
      world?.geography?.world?.atmosphere_code,
      world?.geography?.world?.physical?.atmosphere_code,
      world?.geography?.world?.atmosphere,
      world?.geography?.world?.uwp?.[2],
      world?.geography?.uwp?.[2]
    ];
    const raw = candidates.find(value => value !== undefined && value !== null && String(value).trim() !== '');
    const text = String(raw ?? '0').trim();
    const numeric = /^[0-9a-f]$/i.test(text) ? parseInt(text, 16) : Number(text);
    const code = Number.isFinite(numeric) ? clamp(Math.trunc(numeric), 0, 15) : 0;
    const profiles = [
      { scattering: 0, fog: 0, horizon: 0, starFade: 0 },       // 0 vacuum
      { scattering: .025, fog: .006, horizon: .02, starFade: .03 }, // 1 trace
      { scattering: .08, fog: .012, horizon: .06, starFade: .08 }, // 2 very thin tainted
      { scattering: .12, fog: .016, horizon: .09, starFade: .12 },  // 3 very thin
      { scattering: .18, fog: .02, horizon: .13, starFade: .18 }, // 4 thin tainted
      { scattering: .24, fog: .024, horizon: .18, starFade: .24 },  // 5 thin
      { scattering: .48, fog: .035, horizon: .38, starFade: .52 }, // 6 standard
      { scattering: .5, fog: .038, horizon: .4, starFade: .54 },   // 7 standard tainted
      { scattering: .72, fog: .052, horizon: .62, starFade: .76 }, // 8 dense
      { scattering: .74, fog: .055, horizon: .64, starFade: .78 },  // 9 dense tainted
      { scattering: .2, fog: .022, horizon: .16, starFade: .2 },   // A exotic: composition unknown
      { scattering: .42, fog: .032, horizon: .34, starFade: .42 }, // B corrosive
      { scattering: .3, fog: .026, horizon: .24, starFade: .3 },   // C insidious
      { scattering: .82, fog: .065, horizon: .72, starFade: .86 }, // D dense high
      { scattering: .16, fog: .018, horizon: .12, starFade: .16 },// E thin low
      { scattering: .22, fog: .022, horizon: .18, starFade: .22 }  // F unusual
    ];
    return { code, ...(profiles[code] || profiles[0]) };
  }

  function hashNumber(value) {
    let h = 2166136261;
    const text = String(value || 'CORE');
    for (let i = 0; i < text.length; i++) h = Math.imul(h ^ text.charCodeAt(i), 16777619);
    return (h >>> 0) / 4294967296;
  }


  function normalizeBodies(system) {
    const stars = Array.isArray(system?.stars) ? system.stars.slice()
      : (system?.star && typeof system.star === 'object' ? [system.star] : []);
    const listed = Array.isArray(system?.celestial_bodies) ? system.celestial_bodies : [];
    const central = system?.central_body && typeof system.central_body === 'object'
      ? system.central_body
      : (listed.find(body => body?.is_central === true) || null);
    const explicitStars = listed.filter(body => String(body?.type || '').toLowerCase() === 'star');
    const allStars = stars.length ? stars : explicitStars;

    // Older CORE system records only flag a binary primary. Materialize a stable
    // companion for presentation without changing the saved universe record.
    if (allStars.length === 1 && allStars[0].is_binary === true) {
      const primary = allStars[0];
      const seed = `${system.seed || system.id || 'CORE'}:binary-companion`;
      const classes = ['A', 'F', 'G', 'K', 'M'];
      allStars.push({
        id: `derived-${primary.id || 'primary'}-companion`,
        name: 'Companion',
        spectral_class: classes[Math.floor(hashNumber(seed) * classes.length)],
        derived_for_legacy_binary: true
      });
    }
    return { central, stars: allStars };
  }

  function makeStarDescriptor(star, index, systemSeed) {
    const spectral = String(star.spectral_class || star.spectral_type || 'G').charAt(0).toUpperCase();
    const color = spectralColor(spectral);
    const seed = `${systemSeed}:${star.id || star.name || index}`;
    const luminosity = clamp(Number(star.luminosity ?? star.luminosity_solar ?? ({
      O: 12, B: 7, A: 3.5, F: 1.8, G: 1, K: .55, M: .22
    })[spectral]) || 1, .05, 30);
    return {
      id: String(star.id || `star-${index + 1}`),
      name: String(star.name || `Star ${index + 1}`),
      color,
      luminosity,
      size: clamp(.72 + Math.log2(luminosity + 1) * .18, .65, 1.8),
      phase: hashNumber(seed + ':phase') * Math.PI * 2,
      orbitRate: .12 + hashNumber(seed + ':rate') * .19,
      vertical: (hashNumber(seed + ':vertical') - .5) * .28,
      light: null,
      mesh: null,
      material: null,
      halo: null,
      isPrimary: index === 0
    };
  }

  const environment = {
    scene: null,
    boot: null,
    bodies: [],
    centralMesh: null,
    centralMaterial: null,
    moonMeshes: [],
    moonMaterials: [],
    systemPlanets: [],
    developerOptions: { orbitPaths: false, positionMarkers: false, worldLabels: false, sizeDiagnostics: false },
    developerMarkers: [],
    orbitForward: null,
    orbitRight: null,
    moonDebugVisuals: MOON_DEBUG_VISUALS_DEFAULT,
    ambient: null,
    starLayer: null,
    starTexture: null,
    elapsed: 0,
    clockSyncTimer: null,
    clockSyncInFlight: false,
    pendingClockAdjustmentHours: 0,
    dayLengthSeconds: DAY_SECONDS,
    rotationPhase: 0,
    skyDay: 0,
    illumination: 0,
    dayPhase: 'day',
    atmosphere: null,
    destroyed: false,

    create(scene, boot, initialCameraDirection) {
      const THREE = window.CORE_THREE_RENDERER?.THREE;
      if (!scene?.isScene || !THREE) throw new Error('Three.js scene and renderer are required for astronomy.');
      return this.createThree(scene, boot, initialCameraDirection);
    },


    async syncClock() {
      if (this.destroyed || this.clockSyncInFlight) return false;
      this.clockSyncInFlight = true;
      const adjustmentHours = this.pendingClockAdjustmentHours;
      this.pendingClockAdjustmentHours = 0;
      let synchronized = false;
      try {
        const response = await fetch(`${this.boot.apiRoot || ''}/api/world-clock.php`, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CORE-CSRF': String(this.boot.csrfToken || '') },
          body: JSON.stringify({
            universe_id: String(this.boot.universeId || this.boot.universe?.id || ''),
            world_id: String(this.boot.world?.id || ''),
            adjust_hours: adjustmentHours
          })
        });
        if (!response.ok) throw new Error(`Clock sync failed (${response.status}).`);
        const payload = await response.json();
        if (!payload.ok || !Number.isFinite(Number(payload.clock?.elapsedSeconds))) {
          throw new Error('Clock sync returned invalid state.');
        }
        this.elapsed = Math.max(0, Number(payload.clock.elapsedSeconds));
        synchronized = true;
        return true;
      } catch (error) {
        console.warn('CORE simulation clock synchronization failed:', error);
        return false;
      } finally {
        if (!synchronized) this.pendingClockAdjustmentHours += adjustmentHours;
        this.clockSyncInFlight = false;
        if (this.pendingClockAdjustmentHours !== 0 && !this.destroyed) {
          window.setTimeout(() => this.syncClock(), 0);
        }
      }
    },

    adjustTimeHours(hours) {
      const adjustment = Number(hours);
      if (!Number.isFinite(adjustment) || adjustment === 0) return;
      this.pendingClockAdjustmentHours += adjustment;
      this.syncClock();
    },

    update(deltaSeconds, playerPosition, cameraPosition, cameraDirection) {
      if (this.destroyed || !this.scene) return;
      return this.updateThree(deltaSeconds, playerPosition, cameraPosition, cameraDirection);
    },


    getDiagnostics() {
      const THREE = window.CORE_THREE_RENDERER?.THREE;
      const camera = window.CORE_THREE_RENDERER?.camera || null;
      const vector = value => value ? {x:Number(value.x.toFixed(2)),y:Number(value.y.toFixed(2)),z:Number(value.z.toFixed(2))} : null;
      return {
        renderer:'three.js', suppliedMoonCount:this.moonMeshes.length, renderedMoonCount:this.moonMeshes.length,
        systemPlanetCount:this.systemPlanets.length,
        systemPlanets:this.systemPlanets.map(entry=>({id:entry.world.id,name:entry.world.name,type:entry.world.type,visible:entry.mesh.visible,position:vector(entry.mesh.position)})),
        developerOptions:{...this.developerOptions}, moonDebugVisuals:this.moonDebugVisuals,
        starfield:{layerPresent:!!this.starLayer,alpha:this.starLayer?.material?.opacity??null},
        orbitPathCount:this.moonMeshes.filter(moon=>moon.orbitMesh?.visible).length,
        moons:this.moonMeshes.map((moon,index)=>({index:index+1,name:moon.mesh.userData?.name,isVisible:moon.mesh.visible,position:vector(moon.mesh.position),orbitPathPresent:!!moon.orbitMesh,orbitPathVisible:!!moon.orbitMesh?.visible,worldAnchored:true,cameraRelative:false})),
        camera:camera&&THREE?{position:vector(camera.position),direction:vector(camera.getWorldDirection(new THREE.Vector3())),fov:camera.fov}:null,
        renderPipeline:{activeCameraIsSceneCamera:!!camera,sceneContainsMoons:this.moonMeshes.every(moon=>this.scene?.children?.includes(moon.mesh))}
      };
    },


    setDeveloperOption(option, enabled) {
      if (!Object.prototype.hasOwnProperty.call(this.developerOptions,option)) return false;
      this.developerOptions[option]=enabled===true;
      const visible=enabled===true;
      if(option==='orbitPaths') this.moonMeshes.forEach(moon=>{if(moon.orbitMesh)moon.orbitMesh.visible=visible||this.moonDebugVisuals;});
      else if(option==='positionMarkers'){
        this.moonMeshes.forEach(moon=>{if(moon.positionMarkerMesh)moon.positionMarkerMesh.visible=visible;});
        this.systemPlanets.forEach(entry=>{if(entry.markerMesh)entry.markerMesh.visible=visible;});
      } else if(option==='worldLabels') this.systemPlanets.forEach(entry=>{if(entry.labelMesh)entry.labelMesh.visible=visible;});
      return true;
    },


    setMoonDebugVisuals(enabled) {
      this.moonDebugVisuals=enabled===true;
      this.moonMeshes.forEach(moon=>{
        if(moon.mesh&&moon.normalMaterial&&moon.debugMaterial)moon.mesh.material=this.moonDebugVisuals?moon.debugMaterial:moon.normalMaterial;
        if(moon.orbitMesh)moon.orbitMesh.visible=this.moonDebugVisuals||this.developerOptions.orbitPaths===true;
      });
      return this.moonDebugVisuals;
    },


    getTimeState() {
      const daySeconds = Math.max(1, this.dayLengthSeconds || DAY_SECONDS);
      const elapsed = Math.max(0, this.elapsed);
      const withinDay = elapsed % daySeconds;
      const totalSeconds = Math.floor((withinDay / daySeconds) * 86400);
      const hours = Math.floor(totalSeconds / 3600);
      const minutes = Math.floor((totalSeconds % 3600) / 60);
      const seconds = totalSeconds % 60;
      return {
        hours, minutes, seconds,
        time: [hours, minutes, seconds].map(value => String(value).padStart(2, '0')).join(':'),
        day: Math.floor(elapsed / daySeconds) + 1,
        phase: this.dayPhase,
        illumination: this.illumination,
        atmosphere: this.atmosphere
      };
    },

    createThree(scene, boot, initialCameraDirection) {
      const THREE = window.CORE_THREE_RENDERER.THREE;
      this.scene = scene;
      this.rendererKind = 'three';
      this.boot = boot || {};
      this.elapsed = Math.max(0, Number(this.boot.clock?.elapsedSeconds) || 0);
      this.clockSyncTimer = null;
      this.clockSyncInFlight = false;
      this.pendingClockAdjustmentHours = 0;
      this.destroyed = false;
      this.atmosphere = atmosphereProfile(this.boot.world || {});
      const world = this.boot.world || {};
      const system = this.boot.system || {};
      const systemSeed = String(system.seed || system.id || 'CORE');
      const worldSeed = String(world.seed || world.id || 'CORE-WORLD');
      const configuredDay = Number(world.physical?.rotation_period_hours ?? world.rotation_period_hours ?? world.day_length_hours);
      const generatedHours = 18 + Math.floor(hashNumber(worldSeed + ':rotation') * 31);
      const dayHours = Number.isFinite(configuredDay) && configuredDay > 0 ? clamp(configuredDay, 4, 200) : generatedHours;
      this.dayLengthSeconds = DAY_SECONDS * (dayHours / 24);
      this.rotationPhase = hashNumber(worldSeed + ':solar-phase') * Math.PI * 2;
      this.illumination = 0;
      this.dayPhase = 'day';
      this.threeObjects = [];
      this.bodies = [];
      this.moonMeshes = [];
      this.moonMaterials = [];
      this.systemPlanets = [];
      this.centralMesh = null;
      const makeDeveloperMarker = name => {
        const marker = new THREE.Mesh(
          new THREE.SphereGeometry(36, 10, 8),
          new THREE.MeshBasicMaterial({ color: 0xff342d, depthTest: false, depthWrite: false })
        );
        marker.name = name;
        marker.renderOrder = 20;
        marker.visible = false;
        scene.add(marker);
        return marker;
      };
      const makeDeveloperLabel = (name, labelText) => {
        const canvas = document.createElement('canvas');
        canvas.width = 512; canvas.height = 128;
        const context = canvas.getContext('2d');
        if (context) {
          context.clearRect(0, 0, canvas.width, canvas.height);
          context.font = 'bold 34px Arial'; context.textAlign = 'center';
          context.fillStyle = '#ffffff'; context.shadowColor = '#07111d'; context.shadowBlur = 8;
          context.fillText(String(labelText || ''), 256, 76);
        }
        const texture = new THREE.CanvasTexture(canvas);
        texture.colorSpace = THREE.SRGBColorSpace;
        const label = new THREE.Sprite(new THREE.SpriteMaterial({
          map: texture, transparent: true, depthTest: false, depthWrite: false
        }));
        label.name = name;
        label.scale.set(900, 225, 1);
        label.renderOrder = 21;
        label.visible = false;
        scene.add(label);
        return label;
      };
      this.ambient = new THREE.HemisphereLight(0xb8c9e8, 0x20232c, .8);
      this.ambient.name = 'core-planetary-ambient';
      scene.add(this.ambient);

      const colorForSpectral = spectral => {
        const colors = { O:0x8caeff, B:0xaec7ff, A:0xd6e0ff, F:0xfff5d1, G:0xffdf9e, K:0xffad6b, M:0xff6240 };
        return new THREE.Color(colors[String(spectral || 'G').charAt(0).toUpperCase()] || 0xffdfb0);
      };
      const resolved = normalizeBodies(system);
      this.bodies = resolved.stars.map((star, index) => {
        const spectral = String(star.spectral_class || star.spectral_type || 'G').charAt(0).toUpperCase();
        const luminosity = clamp(Number(star.luminosity ?? star.luminosity_solar ?? ({O:12,B:7,A:3.5,F:1.8,G:1,K:.55,M:.22})[spectral]) || 1, .05, 30);
        const color = colorForSpectral(spectral);
        const seed = `${systemSeed}:${star.id || star.name || index}`;
        const size = clamp(.72 + Math.log2(luminosity + 1) * .18, .65, 1.8);
        const mesh = new THREE.Mesh(new THREE.SphereGeometry(130 * size, 20, 14),
          new THREE.MeshBasicMaterial({ color, fog:false }));
        mesh.name = `core-celestial-disc-${index}`;
        mesh.userData = { coreCelestial:true, kind:'Star', name:String(star.name || `Star ${index+1}`), detail:`${star.name || 'Star'} · Stellar body` };
        scene.add(mesh);
        let halo = null;
        if (index === 0) {
          halo = new THREE.Mesh(new THREE.SphereGeometry(312 * size, 24, 16),
            new THREE.MeshBasicMaterial({ color, transparent:true, opacity:.13, blending:THREE.AdditiveBlending, depthWrite:false, side:THREE.BackSide, fog:false }));
          halo.name = 'core-primary-star-corona';
          scene.add(halo);
        }
        const light = new THREE.DirectionalLight(color, 0);
        light.name = `core-celestial-light-${index}`;
        scene.add(light);
        return { id:String(star.id || `star-${index+1}`), name:String(star.name || `Star ${index+1}`), color, luminosity, size,
          phase:hashNumber(seed+':phase')*Math.PI*2, orbitRate:.12+hashNumber(seed+':rate')*.19,
          vertical:(hashNumber(seed+':vertical')-.5)*.28, mesh, halo, light, isPrimary:index===0 };
      });
      if (resolved.central) {
        const kind = String(resolved.central.type || resolved.central.classification || '').toLowerCase();
        const color = new THREE.Color(kind.includes('black') ? 0x08060d : kind.includes('neutron') ? 0x8cb8ff : 0x786b5c);
        this.centralMesh = new THREE.Mesh(new THREE.SphereGeometry(180,24,16), new THREE.MeshBasicMaterial({color, fog:false}));
        this.centralMesh.name = 'core-central-astral-body';
        scene.add(this.centralMesh);
      }

      const moons = (Array.isArray(world.moons) ? world.moons :
        (Array.isArray(world.satellites) ? world.satellites.filter(body => String(body?.type || '').toLowerCase()==='moon') : []))
        .filter(body => body && typeof body === 'object');
      this.moonMeshes = moons.map((moon,index) => {
        const diameter = clamp(Number(moon.diameter_km || moon.diameter || 180)/4,96,600);
        const normalMaterial = new THREE.MeshStandardMaterial({ color:0xc7cbd5, roughness:.92, metalness:0, fog:false });
        const debugMaterial = new THREE.MeshBasicMaterial({ color:0xffffff, fog:false, depthTest:false });
        const mesh = new THREE.Mesh(new THREE.SphereGeometry(diameter/2,24,16), normalMaterial);
        mesh.name = `core-natural-satellite-${index+1}`;
        mesh.userData = {coreCelestial:true,kind:'Moon',name:String(moon.name || `Moon ${index+1}`),detail:`${moon.name || `Moon ${index+1}`} · Natural satellite`};
        scene.add(mesh);
        const positionMarkerMesh = makeDeveloperMarker(`core-dev-moon-position-${index+1}`);
        const orbitGeometry = new THREE.BufferGeometry();
        const orbitPositions = new Float32Array((MOON_ORBIT_PATH_SEGMENTS+1)*3);
        orbitGeometry.setAttribute('position',new THREE.BufferAttribute(orbitPositions,3));
        const orbitMaterial = new THREE.LineBasicMaterial({color:0xcbd3e2,transparent:true,opacity:.5,depthWrite:false});
        const orbit = new THREE.LineLoop(orbitGeometry,orbitMaterial);
        orbit.name = `core-moon-orbit-${index+1}`;
        orbit.visible = this.developerOptions.orbitPaths === true;
        scene.add(orbit);
        return {mesh,normalMaterial,debugMaterial,positionMarkerMesh,orbitMesh:orbit,phase:(Number(moon.phase_degrees) || hashNumber(String(moon.id || worldSeed)+':phase')*360)*Math.PI/180,
          periodHours:clamp(Number(moon.orbital_period_hours)||120,4,20000),
          inclination:(Number(moon.inclination_degrees)||0)*Math.PI/180,
          radius:clamp(Number(moon.orbital_radius_planet_radii)||(1.8+index*.45),1.2,30),
          orbitNode:hashNumber(String(moon.id || worldSeed)+':orbit-node')*Math.PI*2,
          orbitPhaseOffset:.62+index*.30+(hashNumber(String(moon.id || worldSeed)+':orbit-start')-.5)*.06};
      });
      const systemWorlds = Array.isArray(this.boot.systemWorlds) ? this.boot.systemWorlds : [];
      this.systemPlanets = systemWorlds.filter(item => item && String(item.id || '') !== String(world.id || '')).map((item,index) => {
        const type=String(item.type || '').toLowerCase();
        const color=type.includes('ocean')?0x4da8ff:type.includes('ice')?0xb4e3ff:type.includes('desert')?0xffad57:type.includes('volcan')?0xff6040:type.includes('gas')?0xffd18c:0x9cdbad;
        const mesh=new THREE.Mesh(new THREE.SphereGeometry(10,16,12),new THREE.MeshBasicMaterial({color,fog:false}));
        mesh.name=`core-system-planet-${item.id || index}`;
        mesh.userData={coreCelestial:true,kind:'Planet',name:String(item.name || item.id || `Planet ${index+1}`),detail:String(item.name || item.id || 'Planet')};
        scene.add(mesh);
        const markerMesh=makeDeveloperMarker(`core-dev-position-${item.id || index}`);
        const labelMesh=makeDeveloperLabel(`core-dev-label-${item.id || index}`,item.name || item.id || `Planet ${index+1}`);
        const slot=Math.max(1,Number(item.orbital_slot)||index+1);
        const seed=`${systemSeed}:${item.id || slot}:system-orbit`;
        return {world:item,mesh,color:new THREE.Color(color),slot,radius:SYSTEM_PLANET_SCALE*slot,
          periodHours:8760*Math.pow(slot,1.5),phase:hashNumber(seed+':phase')*Math.PI*2,
          node:(hashNumber(seed+':node')-.5)*.16,inclination:(hashNumber(seed+':inclination')-.5)*.12,
          physicalRadiusKm:Math.max(1,Number(item.physical?.radius_km ?? item.radius_km ?? item.diameter_km/2)||(type.includes('gas')?55000:6000)),markerMesh,labelMesh};
      });
      // Deterministic GPU point starfield; no texture canvas dependency.
      let state=Math.floor(hashNumber(systemSeed+':starfield')*4294967295)>>>0;
      const random=()=>{state=(Math.imul(state,1664525)+1013904223)>>>0;return state/4294967296;};
      const positions=new Float32Array(STARFIELD_COUNT*3);
      const sizes=new Float32Array(STARFIELD_COUNT);
      for(let i=0;i<STARFIELD_COUNT;i++){
        const y=random()*2-1, angle=random()*Math.PI*2, radius=Math.sqrt(1-y*y);
        positions[i*3]=Math.cos(angle)*radius*SKY_RADIUS;
        positions[i*3+1]=y*SKY_RADIUS;
        positions[i*3+2]=Math.sin(angle)*radius*SKY_RADIUS;
        sizes[i]=1.2+random()*2.4;
      }
      const starGeometry=new THREE.BufferGeometry();
      starGeometry.setAttribute('position',new THREE.BufferAttribute(positions,3));
      starGeometry.setAttribute('size',new THREE.BufferAttribute(sizes,1));
      const starMaterial=new THREE.PointsMaterial({color:0xdfeaff,size:12,sizeAttenuation:false,transparent:true,opacity:0,depthWrite:false,fog:false});
      this.starLayer=new THREE.Points(starGeometry,starMaterial);
      this.starLayer.name='core-night-sky-stars';
      this.starLayer.frustumCulled=false;
      scene.add(this.starLayer);
      this.starTexture=null;
      this.updateThree(0, new THREE.Vector3(), new THREE.Vector3(), initialCameraDirection);
      this.syncClock();
      this.clockSyncTimer=window.setInterval(()=>this.syncClock(),15000);
      return this;
    },

    updateThree(deltaSeconds, playerPosition, cameraPosition, cameraDirection) {
      const THREE=window.CORE_THREE_RENDERER.THREE;
      const vec=value=>value?.isVector3 ? value.clone() : new THREE.Vector3(Number(value?.x)||0,Number(value?.y)||0,Number(value?.z)||0);
      const camera=vec(cameraPosition || playerPosition);
      const player=vec(playerPosition || cameraPosition);
      const normal=vec(window.CORE_PLANETARY_ENVIRONMENT?.getSurfaceNormal?.(player) || {x:0,y:1,z:0}).normalize();
      const radius=Math.max(1,Number(window.CORE_PLANETARY_ENVIRONMENT?.radius)||6400);
      this.elapsed+=Math.max(0,Math.min(.1,Number(deltaSeconds)||0));
      const phase=this.rotationPhase+(this.elapsed/Math.max(1,this.dayLengthSeconds))*Math.PI*2;
      const planetRadius=Math.max(radius+1,camera.length());
      const horizonDot=-Math.sqrt(Math.max(0,1-(radius*radius)/(planetRadius*planetRadius)));
      let illumination=0, maxAltitude=-1;
      this.bodies.forEach(body=>{
        const angle=phase+body.phase+this.elapsed*body.orbitRate*.001;
        const direction=new THREE.Vector3(Math.cos(angle),body.vertical,Math.sin(angle)).normalize();
        body.mesh.position.copy(camera).addScaledVector(direction,SKY_RADIUS);
        if(body.halo) body.halo.position.copy(body.mesh.position);
        body.light.position.copy(body.mesh.position);
        body.light.target.position.copy(camera);
        if(!body.light.target.parent) this.scene.add(body.light.target);
        const altitude=normal.dot(direction);
        maxAltitude=Math.max(maxAltitude,altitude);
        const strength=clamp(body.luminosity/(this.bodies.length||1),0,2.5);
        body.light.intensity=strength*.72;
        illumination+=strength*Math.max(0,altitude);
      });
      const orbitForward=new THREE.Vector3(0,0,1), orbitRight=new THREE.Vector3(1,0,0);
      const axisY=new THREE.Vector3(0,1,0);
      this.moonMeshes.forEach(moon=>{
        const cycles=(this.elapsed/Math.max(1,this.dayLengthSeconds))*
          (Math.max(1,Number(this.boot.world?.physical?.rotation_period_hours)||24)/moon.periodHours);
        const angle=moon.orbitPhaseOffset+cycles*Math.PI*2;
        const node=moon.orbitNode, inc=clamp(moon.inclination,0,Math.PI/3);
        const pole=axisY;
        const u=new THREE.Vector3(Math.cos(node),0,Math.sin(node)).normalize();
        const v=new THREE.Vector3(-Math.sin(node)*Math.cos(inc),Math.sin(inc),Math.cos(node)*Math.cos(inc)).normalize();
        // Keep the orbital basis immutable: the position vector is a
        // per-frame value, while the same basis is reused to draw the full
        // orbit path immediately below.
        const orbitalDirection=u.clone().multiplyScalar(Math.cos(angle))
          .add(v.clone().multiplyScalar(Math.sin(angle))).normalize();
        const orbitalRadius=radius*moon.radius;
        moon.mesh.position.copy(orbitalDirection).multiplyScalar(orbitalRadius);
        if (moon.positionMarkerMesh) {
          moon.positionMarkerMesh.position.copy(moon.mesh.position);
          moon.positionMarkerMesh.visible = this.developerOptions.positionMarkers === true;
        }
        const ray=moon.mesh.position.clone().sub(camera).normalize();
        moon.mesh.visible=ray.dot(normal)>horizonDot+.002;
        const attr=moon.orbitMesh.geometry.getAttribute('position');
        for(let step=0;step<=MOON_ORBIT_PATH_SEGMENTS;step++){
          const a=step/MOON_ORBIT_PATH_SEGMENTS*Math.PI*2;
          const p=u.clone().multiplyScalar(Math.cos(a)).add(v.clone().multiplyScalar(Math.sin(a))).multiplyScalar(orbitalRadius);
          attr.setXYZ(step,p.x,p.y,p.z);
        }
        attr.needsUpdate=true;
        moon.orbitMesh.geometry.computeBoundingSphere();
      });
      const currentSlot=Math.max(1,Number(this.boot.world?.orbital_slot)||1);
      const seed=`${this.boot.system?.seed || this.boot.system?.id || 'CORE'}:${this.boot.world?.id || 'world'}:system-orbit`;
      const currentRadius=SYSTEM_PLANET_SCALE*currentSlot;
      const currentPhase=hashNumber(seed+':phase')*Math.PI*2;
      const simHours=(this.elapsed/Math.max(1,this.dayLengthSeconds))*Math.max(1,Number(this.boot.world?.physical?.rotation_period_hours)||24);
      const orbit=(entry,hours)=>{
        const a=entry.phase+hours/entry.periodHours*Math.PI*2;
        const u=new THREE.Vector3(Math.cos(entry.node),0,Math.sin(entry.node));
        const v=new THREE.Vector3(-Math.sin(entry.node)*Math.cos(entry.inclination),Math.sin(entry.inclination),Math.cos(entry.node)*Math.cos(entry.inclination));
        return u.multiplyScalar(Math.cos(a)*entry.radius).add(v.multiplyScalar(Math.sin(a)*entry.radius));
      };
      const observer=orbit({radius:currentRadius,phase:currentPhase,periodHours:8760*Math.pow(currentSlot,1.5),node:0,inclination:0},simHours);
      this.systemPlanets.forEach(entry=>{
        const target=orbit(entry,simHours), distance=Math.max(1,target.distanceTo(observer)), direction=target.sub(observer).normalize();
        entry.mesh.position.copy(camera).addScaledVector(direction,SKY_RADIUS);
        if (entry.markerMesh) {
          entry.markerMesh.position.copy(entry.mesh.position);
          entry.markerMesh.visible = this.developerOptions.positionMarkers === true;
        }
        if (entry.labelMesh) {
          entry.labelMesh.position.copy(entry.mesh.position).add(new THREE.Vector3(0, 360, 0));
          entry.labelMesh.visible = this.developerOptions.worldLabels === true;
        }
        const localRadius=Math.max(1,Number(this.boot.world?.physical?.radius_km)||6400);
        const physicalScene=entry.physicalRadiusKm/localRadius*6400;
        const apparent=clamp(2*Math.atan(physicalScene/distance),.00001,.08);
        entry.mesh.scale.setScalar(clamp(apparent*SKY_RADIUS/10,1,80));
        entry.mesh.visible=true;
      });
      if(this.centralMesh){
        const d=new THREE.Vector3(-.15,.28,.95).applyAxisAngle(axisY,phase).normalize();
        this.centralMesh.position.copy(camera).addScaledVector(d,SKY_RADIUS*.92);
      }
      this.illumination=clamp(illumination,0,1);
      const daylight=clamp(illumination*.62,0,1);
      const twilight=Math.pow(1-Math.abs(daylight-.5)*2,2);
      this.dayPhase=daylight>=.34?'day':daylight>=.10?'twilight':'night';
      const dayFade=clamp((maxAltitude+.075)/.24,0,1);
      const smooth=dayFade*dayFade*(3-2*dayFade);
      if(this.starLayer?.material) this.starLayer.material.opacity=1-smooth;
      if(this.starLayer) this.starLayer.position.copy(camera);
      const scatter=this.atmosphere?.scattering||0;
      const sky=new THREE.Color().setRGB(.008+daylight*.27+twilight*.12,.012+daylight*.48+twilight*.09,.028+daylight*.68+twilight*.055);
      sky.lerp(new THREE.Color(0x578fce),clamp((scatter*.82+(this.atmosphere?.horizon||0)*.22)*daylight,0,.68));
      this.scene.background=sky;
      const underwater=window.CORE_PLANETARY_ENVIRONMENT?.isUnderwater?.(camera)===true;
      const fogDensity=underwater?2.8+scatter*.35:(this.atmosphere?.fog||0)*.14;
      this.scene.fog=fogDensity>0?new THREE.FogExp2(underwater?0x052b45:sky,fogDensity):null;
      if(this.ambient){
        this.ambient.intensity=underwater?.34:(.20+daylight*.62);
        this.ambient.color.set(underwater?0x336b8f:0x8c9ec7);
        this.ambient.groundColor.set(underwater?0x061722:0x1f242f);
      }
      const reflections=[...this.moonMeshes.filter(m=>m.mesh.visible).map(m=>m.mesh.position),
        ...this.systemPlanets.filter(p=>p.mesh.visible).map(p=>p.mesh.position),
        ...this.bodies.map(b=>b.mesh.position)];
      window.CORE_PLANETARY_ENVIRONMENT?.setWaterReflectionBodies?.(reflections.slice(0,4),1-daylight);
    },

    dispose() {
      this.destroyed=true;
      if(this.clockSyncTimer!==null)window.clearInterval(this.clockSyncTimer);
      this.clockSyncTimer=null;
      const disposeObject=object=>{
        if(!object)return; object.parent?.remove(object); object.geometry?.dispose?.();
        if(Array.isArray(object.material))object.material.forEach(material=>material?.dispose?.()); else object.material?.dispose?.();
      };
      this.bodies.forEach(body=>{disposeObject(body.mesh);disposeObject(body.halo);body.light?.target?.parent?.remove(body.light.target);this.scene?.remove(body.light);});
      this.moonMeshes.forEach(moon=>{disposeObject(moon.mesh);disposeObject(moon.orbitMesh);disposeObject(moon.positionMarkerMesh);moon.normalMaterial?.dispose?.();moon.debugMaterial?.dispose?.();});
      this.systemPlanets.forEach(entry=>{disposeObject(entry.mesh);disposeObject(entry.markerMesh);disposeObject(entry.labelMesh);});
      disposeObject(this.starLayer); this.ambient?.parent?.remove(this.ambient); disposeObject(this.centralMesh);
      this.bodies=[];this.moonMeshes=[];this.systemPlanets=[];this.starLayer=null;this.scene=null;this.rendererKind=null;
    }

  };

  window.CORE_ASTRONOMICAL_ENVIRONMENT = environment;
})();
