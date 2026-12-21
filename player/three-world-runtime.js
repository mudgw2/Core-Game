import './three-renderer.js';

/**
 * Three.js world-scene composition boundary.
 *
 * This module intentionally composes the already-migrated planetary surface
 * with the shared Three renderer without taking ownership of player simulation
 * or Colyseus. The legacy world controller remains active until its camera,
 * player, and interaction contracts are migrated as a coordinated cutover.
 */
(() => {
  'use strict';

  const REQUIRED = [
    ['CORE_THREE_RENDERER', window.CORE_THREE_RENDERER],
    ['CORE_PLANETARY_ENVIRONMENT', window.CORE_PLANETARY_ENVIRONMENT]
  ];

  function assertDependencies() {
    const missing = REQUIRED.filter(([, value]) => !value);
    if (missing.length) {
      throw new Error(`Three.js world runtime dependencies are not ready: ${missing.map(([name]) => name).join(', ')}.`);
    }
  }

  function create(canvas, options = {}) {
    assertDependencies();

    if (!canvas) throw new TypeError('Three.js world runtime requires a canvas.');
    const planetary = window.CORE_PLANETARY_ENVIRONMENT;
    const lifecycle = window.CORE_THREE_RENDERER.create(canvas, {
      background: options.background ?? 0x050914,
      autoRender: false,
      onContextLost: options.onContextLost,
      onContextRestored: options.onContextRestored
    });

    let disposed = false;
    let planet;
    try {
      planet = planetary.create(lifecycle.scene);
      if (!planet?.mesh || !planet?.localPatch) {
        throw new Error('Planetary environment did not provide its Three.js terrain meshes.');
      }

      const spawn = planetary.spawnPosition;
      const normal = spawn.clone().normalize();
      const THREE = lifecycle.THREE;

      // The camera begins just above the deterministic spawn point. Its up
      // vector follows the local radial normal, keeping the horizon upright
      // relative to the spherical world rather than global Y.
      lifecycle.camera.up.copy(normal);
      lifecycle.camera.position.copy(spawn).addScaledVector(normal, options.cameraClearance ?? 0.018);
      const forward = planetary.getNorthTangent(spawn);
      const target = lifecycle.camera.position.clone().add(forward);
      lifecycle.camera.lookAt(target);
      lifecycle.camera.updateMatrixWorld(true);

      const ambient = new THREE.HemisphereLight(0xc8dcff, 0x202633, 0.75);
      ambient.name = 'core-three-world-ambient';
      lifecycle.scene.add(ambient);

      const key = new THREE.DirectionalLight(0xffedcf, 1.8);
      key.name = 'core-three-world-key';
      key.position.copy(normal).multiplyScalar(Math.max(planet.radius * 2, 100));
      lifecycle.scene.add(key);

      const runtime = {
        THREE,
        scene: lifecycle.scene,
        camera: lifecycle.camera,
        renderer: lifecycle.renderer,
        lifecycle,
        planet,
        get isDisposed() { return disposed; },
        resize() {
          if (!disposed) lifecycle.resize();
        },
        render(time) {
          if (disposed) return false;
          return lifecycle.render(time);
        },
        update(deltaSeconds) {
          if (disposed) return;
          planetary.updateWater?.(Math.max(0, Math.min(0.1, Number(deltaSeconds) || 0)));
        },
        dispose() {
          if (disposed) return;
          disposed = true;
          lifecycle.dispose();
        }
      };

      return runtime;
    } catch (error) {
      lifecycle.dispose();
      throw error;
    }
  }

  window.CORE_THREE_WORLD_RUNTIME = Object.freeze({ create });
})();
