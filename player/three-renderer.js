import * as THREE from '../assets/vendor/three/0.170.0/three.module.js';

/**
 * CORE Three.js renderer foundation.
 *
 * This module deliberately owns presentation objects only. It does not own
 * planetary coordinates, terrain generation, gameplay state, or networking.
 * Those systems must pass plain data into this renderer.
 */
(() => {
  'use strict';

  const instances = new WeakMap();

  function create(canvas, options = {}) {
    if (!(canvas instanceof HTMLCanvasElement)) {
      throw new TypeError('CORE Three.js renderer requires a canvas element.');
    }
    const previous = instances.get(canvas);
    if (previous) previous.dispose();

    const scene = new THREE.Scene();
    scene.background = new THREE.Color(options.background ?? 0x070b12);

    const camera = new THREE.PerspectiveCamera(
      62,
      Math.max(1, canvas.clientWidth) / Math.max(1, canvas.clientHeight),
      0.00001,
      100000
    );
    camera.position.set(0, 4, 10);
    camera.lookAt(0, 0, 0);

    const renderer = new THREE.WebGLRenderer({
      canvas,
      antialias: true,
      alpha: false,
      powerPreference: 'high-performance',
      logarithmicDepthBuffer: true
    });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.setSize(Math.max(1, canvas.clientWidth), Math.max(1, canvas.clientHeight), false);
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1;

    scene.add(new THREE.HemisphereLight(0xc8dcff, 0x202633, 1.35));
    const keyLight = new THREE.DirectionalLight(0xffedcf, 2.1);
    keyLight.position.set(8, 12, 6);
    scene.add(keyLight);

    let disposed = false;
    let frameHandle = 0;
    let lastFrameTime = 0;
    let frameCount = 0;
    let contextLost = false;

    const resize = () => {
      if (disposed) return;
      const width = Math.max(1, canvas.clientWidth);
      const height = Math.max(1, canvas.clientHeight);
      camera.aspect = width / height;
      camera.updateProjectionMatrix();
      renderer.setSize(width, height, false);
    };

    const onContextLost = event => {
      event.preventDefault();
      contextLost = true;
      options.onContextLost?.(event);
    };
    const onContextRestored = event => {
      contextLost = false;
      resize();
      options.onContextRestored?.(event);
    };

    canvas.addEventListener('webglcontextlost', onContextLost, false);
    canvas.addEventListener('webglcontextrestored', onContextRestored, false);
    const resizeObserver = typeof ResizeObserver !== 'undefined'
      ? new ResizeObserver(resize)
      : null;
    resizeObserver?.observe(canvas);
    if (!resizeObserver) window.addEventListener('resize', resize);

    const renderFrame = (time = performance.now()) => {
      if (disposed || contextLost) return false;
      const deltaSeconds = lastFrameTime
        ? Math.min(0.1, Math.max(0, (time - lastFrameTime) / 1000))
        : 0;
      lastFrameTime = time;
      const frame = { time, deltaSeconds, frameCount: frameCount + 1 };
      // Simulation, camera and animation updates must run before drawing.
      // This hook also lets the gameplay loop share one authoritative frame
      // clock without introducing a second requestAnimationFrame chain.
      options.beforeRender?.(frame);
      renderer.render(scene, camera);
      frameCount++;
      options.onFrame?.({ ...frame, frameCount });
      return true;
    };

    const render = (time = performance.now()) => {
      if (disposed || contextLost || !autoRender) return;
      frameHandle = 0;
      renderFrame(time);
      if (!disposed && autoRender) frameHandle = window.requestAnimationFrame(render);
    };
    let autoRender = options.autoRender !== false;

    const lifecycle = {
      THREE,
      scene,
      camera,
      renderer,
      resize,
      get frameCount() { return frameCount; },
      get isDisposed() { return disposed; },
      get isRunning() { return Boolean(frameHandle); },
      render: renderFrame,
      start() {
        if (disposed) return;
        autoRender = true;
        if (!frameHandle) frameHandle = window.requestAnimationFrame(render);
      },
      stop() {
        autoRender = false;
        if (frameHandle) window.cancelAnimationFrame(frameHandle);
        frameHandle = 0;
        lastFrameTime = 0;
      },
      dispose() {
        if (disposed) return;
        disposed = true;
        this.stop();
        resizeObserver?.disconnect();
        if (!resizeObserver) window.removeEventListener('resize', resize);
        canvas.removeEventListener('webglcontextlost', onContextLost);
        canvas.removeEventListener('webglcontextrestored', onContextRestored);
        scene.traverse(object => {
          object.geometry?.dispose?.();
          const materials = Array.isArray(object.material) ? object.material : [object.material];
          materials.filter(Boolean).forEach(material => {
            for (const value of Object.values(material)) {
              if (value?.isTexture) value.dispose();
            }
            material.dispose?.();
          });
        });
        renderer.dispose();
        instances.delete(canvas);
      }
    };

    instances.set(canvas, lifecycle);
    if (autoRender) lifecycle.start();
    return lifecycle;
  }

  window.CORE_THREE_RENDERER = Object.freeze({ create, THREE });
})();
