import { GLTFLoader } from '../assets/vendor/three/0.170.0/examples/jsm/loaders/GLTFLoader.js';

(() => {
  'use strict';
  const canvas=document.getElementById('characterPreviewCanvas');
  const status=document.getElementById('characterPreviewStatus');
  const colorInput=document.getElementById('previewColor');
  const saturationInput=document.getElementById('previewSaturation');
  const brightnessInput=document.getElementById('previewBrightness');
  if(!canvas||!status)return;
  const THREE=window.CORE_THREE_RENDERER?.THREE;
  if(!THREE||!window.CORE_THREE_RENDERER?.create){status.textContent='Three.js preview unavailable. The character form still works.';return;}
  let view, mixer, frameId=0, disposed=false;
  const setStatus=value=>{if(!disposed)status.textContent=value;};
  const readAppearance=()=>({tint:colorInput?.value||'#61d8e8',saturation:Number(saturationInput?.value??100),brightness:Number(brightnessInput?.value??100)});
  const updateAppearance=()=>{
    const [r,g,b]=window.CORE_APPEARANCE?.colorComponents(readAppearance())||[.38,.85,.9];
    view?.scene.traverse(object=>{if(object.isMesh&&object.material?.color){object.material.color.setRGB(r,g,b,THREE.SRGBColorSpace);object.material.needsUpdate=true;}});
  };
  try{
    view=window.CORE_THREE_RENDERER.create(canvas,{background:0x070d17,autoRender:false});
    view.camera.position.set(0,1.05,3.5);view.camera.lookAt(0,1,0);view.camera.fov=36;view.camera.updateProjectionMatrix();
    const floor=new THREE.Mesh(new THREE.CircleGeometry(2.2,64),new THREE.MeshStandardMaterial({color:0x101d2c,roughness:.9}));
    floor.rotation.x=-Math.PI/2;floor.position.y=-.02;view.scene.add(floor);
    const marker=new THREE.Mesh(new THREE.TorusGeometry(1.1,.012,8,96),new THREE.MeshBasicMaterial({color:0x287f91,transparent:true,opacity:.8}));
    marker.rotation.x=Math.PI/2;marker.position.y=.005;view.scene.add(marker);
    const loader=new GLTFLoader();
    setStatus('Loading neutral standing humanoid…');
    const modelUrl=new URL('../assets/models/characters/core-humanoid.glb',import.meta.url);
    loader.load(modelUrl.href,gltf=>{
      if(disposed)return;
      const root=gltf.scene;root.rotation.y=Math.PI;root.updateMatrixWorld(true);
      const bounds=new THREE.Box3().setFromObject(root),size=new THREE.Vector3();bounds.getSize(size);
      const scale=2.05/Math.max(.001,size.y);root.scale.setScalar(scale);root.updateMatrixWorld(true);
      bounds.setFromObject(root);const center=new THREE.Vector3();bounds.getCenter(center);
      root.position.x-=center.x;root.position.z-=center.z;root.position.y-=bounds.min.y;root.updateMatrixWorld(true);
      view.scene.add(root);
      updateAppearance();
      const idle=gltf.animations.find(clip=>/^idle_a$/i.test(clip.name))||gltf.animations.find(clip=>/^idle_subtle$/i.test(clip.name))||gltf.animations.find(clip=>/^rest_pose$/i.test(clip.name));
      gltf.animations.forEach(clip=>{if(!idle)return;});
      if(idle){mixer=new THREE.AnimationMixer(root);mixer.clipAction(idle).play();setStatus('Humanoid ready · Neutral standing idle');}
      else setStatus('Humanoid ready · Neutral rest pose');
      view.render();
    },undefined,error=>{
      console.warn('CORE humanoid GLB load failed',error);
      const material=new THREE.MeshStandardMaterial({color:readAppearance().tint,roughness:.7});
      const body=new THREE.Mesh(new THREE.CapsuleGeometry(.28,.92,6,12),material);body.position.y=.88;view.scene.add(body);
      const head=new THREE.Mesh(new THREE.SphereGeometry(.23,20,16),material);head.position.y=1.55;view.scene.add(head);
      const arms=new THREE.Group();[-1,1].forEach(side=>{const arm=new THREE.Mesh(new THREE.CapsuleGeometry(.075,.55,4,8),material);arm.position.set(side*.38,1.05,0);arm.rotation.z=side*.13;arms.add(arm);});view.scene.add(arms);
      updateAppearance();setStatus('Humanoid model unavailable · using primitive preview');view.render();
    });
    const controls=new AbortController();
    let dragging=false,lastX=0,lastY=0,theta=0,phi=Math.PI/2.05,radius=3.5;
    const updateCamera=()=>{view.camera.position.set(radius*Math.sin(phi)*Math.sin(theta),1+radius*Math.cos(phi),radius*Math.sin(phi)*Math.cos(theta));view.camera.lookAt(0,1,0);};
    canvas.addEventListener('pointerdown',e=>{dragging=true;lastX=e.clientX;lastY=e.clientY;canvas.setPointerCapture?.(e.pointerId);},{signal:controls.signal});
    canvas.addEventListener('pointermove',e=>{if(!dragging)return;theta-=(e.clientX-lastX)*.008;phi=THREE.MathUtils.clamp(phi+(e.clientY-lastY)*.006,.35,Math.PI-.35);lastX=e.clientX;lastY=e.clientY;updateCamera();},{signal:controls.signal});
    canvas.addEventListener('pointerup',()=>dragging=false,{signal:controls.signal});
    canvas.addEventListener('pointercancel',()=>dragging=false,{signal:controls.signal});
    canvas.addEventListener('wheel',e=>{e.preventDefault();radius=THREE.MathUtils.clamp(radius+e.deltaY*.006,2.2,8);updateCamera();},{passive:false,signal:controls.signal});
    [colorInput,saturationInput,brightnessInput].filter(Boolean).forEach(input=>input.addEventListener('input',updateAppearance,{signal:controls.signal}));
    const clock=new THREE.Clock();
    const animate=()=>{if(disposed)return;const delta=Math.min(.05,clock.getDelta());mixer?.update(delta);view.render();frameId=requestAnimationFrame(animate);};animate();
    window.addEventListener('pagehide',()=>{disposed=true;cancelAnimationFrame(frameId);controls.abort();view?.dispose();},{once:true});
  }catch(error){console.error('CORE Three.js character preview failed',error);view?.dispose();setStatus('3D preview failed to initialize. The character form still works.');}
})();
