import './three-renderer.js';

/**
 * Three.js world-scene composition boundary.
 *
 * Owns the Three presentation lifecycle and composes planetary and astronomy
 * renderers. Simulation state and Colyseus remain outside this module.
 */
(() => {
  'use strict';

  function requireDependencies() {
    const missing = [];
    if (!window.CORE_THREE_RENDERER) missing.push('CORE_THREE_RENDERER');
    if (!window.CORE_PLANETARY_ENVIRONMENT) missing.push('CORE_PLANETARY_ENVIRONMENT');
    if (missing.length) {
      throw new Error(`Three.js world runtime dependencies are not ready: ${missing.join(', ')}.`);
    }
  }

  function create(canvas, options = {}) {
    requireDependencies();
    if (!(canvas instanceof HTMLCanvasElement)) {
      throw new TypeError('Three.js world runtime requires a canvas element.');
    }

    const THREE = window.CORE_THREE_RENDERER.THREE;
    const planetary = window.CORE_PLANETARY_ENVIRONMENT;
    const astronomyEnvironment = window.CORE_ASTRONOMICAL_ENVIRONMENT;
    const boot = options.boot || window.CORE_WORLD_BOOT || {};
    const lifecycle = window.CORE_THREE_RENDERER.create(canvas, {
      background: options.background ?? 0x050914,
      autoRender: false,
      onContextLost: options.onContextLost,
      onContextRestored: options.onContextRestored
    });

    window.CORE_DIAGNOSTICS?.captureScene?.(lifecycle.scene, 'planetary-world', lifecycle.camera);

    let disposed = false;
    let frameHandle = 0;
    let previousFrameTime = 0;
    let planet = null;
    let astronomy = null;
    let spawn = null;
    let cameraTarget = null;
    let cameraDistance = Number(options.cameraClearance) || 0.018;
    let pointer = null;

    const asThreeVector = value => new THREE.Vector3(
      Number(value?.x) || 0,
      Number(value?.y) || 0,
      Number(value?.z) || 0
    );

    const onWheel = event => {
      if (disposed) return;
      event.preventDefault();
      cameraDistance = THREE.MathUtils.clamp(
        cameraDistance * Math.exp(Math.sign(event.deltaY) * 0.12),
        0.00035,
        0.12
      );
      placeCamera();
    };

    const onPointerDown = event => {
      if (disposed || event.button !== 0 || pointer) return;
      pointer = { id: event.pointerId, x: event.clientX, y: event.clientY };
      canvas.setPointerCapture?.(event.pointerId);
    };

    const onPointerMove = event => {
      if (!pointer || pointer.id !== event.pointerId || disposed) return;
      const dx = event.clientX - pointer.x;
      const dy = event.clientY - pointer.y;
      pointer.x = event.clientX;
      pointer.y = event.clientY;
      const offset = lifecycle.camera.position.clone().sub(cameraTarget);
      const up = cameraTarget.clone().normalize();
      const right = new THREE.Vector3().crossVectors(offset, up).normalize();
      const yaw = new THREE.Quaternion().setFromAxisAngle(up, -dx * 0.004);
      const pitch = new THREE.Quaternion().setFromAxisAngle(right, -dy * 0.004);
      offset.applyQuaternion(yaw).applyQuaternion(pitch);
      const minimumUpDot = 0.035;
      if (offset.clone().normalize().dot(up) < minimumUpDot) {
        offset.copy(lifecycle.camera.position).sub(cameraTarget).applyQuaternion(yaw);
      }
      lifecycle.camera.position.copy(cameraTarget).add(offset);
      // Three.js lookAt derives its orientation from camera.up, so set the
      // planetary radial up-vector before calculating the camera quaternion.
      lifecycle.camera.up.copy(up);
      lifecycle.camera.lookAt(cameraTarget);
      lifecycle.camera.updateMatrixWorld(true);
    };

    const onPointerUp = event => {
      if (pointer?.id !== event.pointerId) return;
      pointer = null;
      if (canvas.hasPointerCapture?.(event.pointerId)) canvas.releasePointerCapture(event.pointerId);
    };

    const placeCamera = () => {
      if (!cameraTarget || disposed) return;
      const direction = lifecycle.camera.position.clone().sub(cameraTarget).normalize();
      if (direction.lengthSq() < 1e-8) direction.copy(cameraTarget).normalize();
      lifecycle.camera.position.copy(cameraTarget).addScaledVector(direction, cameraDistance);
      lifecycle.camera.up.copy(cameraTarget).normalize();
      lifecycle.camera.lookAt(cameraTarget);
      lifecycle.camera.updateMatrixWorld(true);
    };

    const update = (deltaSeconds, time = performance.now()) => {
      if (disposed) return;
      const delta = THREE.MathUtils.clamp(Number(deltaSeconds) || 0, 0, 0.1);
      const camera = lifecycle.camera;
      const direction = camera.getWorldDirection(new THREE.Vector3());
      planetary.updateWater?.(delta);
      const observerPosition = options.getPlayerPosition?.() || spawn;
      astronomy?.updateThree?.(delta, observerPosition, camera.position, direction);
      options.onUpdate?.({
        deltaSeconds: delta,
        time,
        spawn: spawn.clone(),
        camera,
        scene: lifecycle.scene
      });
    };

    const render = (time = performance.now()) => {
      if (disposed) return false;
      const delta = previousFrameTime
        ? THREE.MathUtils.clamp((time - previousFrameTime) / 1000, 0, 0.1)
        : 0;
      previousFrameTime = time;
      update(delta, time);
      return lifecycle.render(time);
    };

    const frame = time => {
      frameHandle = 0;
      if (disposed) return;
      render(time);
      if (!disposed) frameHandle = window.requestAnimationFrame(frame);
    };

    try {
      planet = planetary.create(lifecycle.scene);
      if (!planet?.mesh || !planet?.localPatch) {
        throw new Error('Planetary environment did not provide its Three.js terrain meshes.');
      }

      spawn = asThreeVector(planetary.spawnPosition);
      cameraTarget = spawn.clone();
      // Planet coordinates are expressed in kilometres; a conventional 0.05
      // near plane would clip the close-range terrain when the camera is only
      // metres above the surface.
      lifecycle.camera.near = 0.000005;
      lifecycle.camera.far = 250000;
      lifecycle.camera.updateProjectionMatrix();
      const normal = spawn.clone().normalize();
      cameraDistance = THREE.MathUtils.clamp(cameraDistance, 0.00035, 0.12);
      lifecycle.camera.up.copy(normal);
      lifecycle.camera.position.copy(spawn).addScaledVector(normal, cameraDistance);
      const forward = asThreeVector(planetary.getNorthTangent(spawn));
      lifecycle.camera.lookAt(lifecycle.camera.position.clone().add(forward));
      lifecycle.camera.updateMatrixWorld(true);

      const ambient = new THREE.HemisphereLight(0xc8dcff, 0x202633, 0.75);
      ambient.name = 'core-three-world-ambient';
      lifecycle.scene.add(ambient);

      const key = new THREE.DirectionalLight(0xffedcf, 1.8);
      key.name = 'core-three-world-key';
      key.position.copy(normal).multiplyScalar(Math.max(planet.radius * 2, 100));
      lifecycle.scene.add(key);

      if (astronomyEnvironment && boot && Object.keys(boot).length) {
        astronomy = astronomyEnvironment.create(
          lifecycle.scene,
          boot,
          lifecycle.camera.getWorldDirection(new THREE.Vector3())
        );
      }

      const runtime = {
        THREE,
        scene: lifecycle.scene,
        camera: lifecycle.camera,
        renderer: lifecycle.renderer,
        lifecycle,
        planet,
        astronomy,
        get isDisposed() { return disposed; },
        get isRunning() { return Boolean(frameHandle); },
        get spawnPosition() { return spawn?.clone() || null; },
        resize() {
          if (!disposed) lifecycle.resize();
        },
        update,
        render,
        start() {
          if (disposed || frameHandle) return;
          previousFrameTime = 0;
          frameHandle = window.requestAnimationFrame(frame);
        },
        stop() {
          if (frameHandle) window.cancelAnimationFrame(frameHandle);
          frameHandle = 0;
          previousFrameTime = 0;
        },
        setCameraDistance(distance) {
          cameraDistance = THREE.MathUtils.clamp(Number(distance) || cameraDistance, 0.00035, 0.12);
          placeCamera();
        },
        setCameraTarget(position) {
          if (disposed || !position) return;
          const nextTarget = asThreeVector(position);
          const shift = nextTarget.clone().sub(cameraTarget);
          cameraTarget.copy(nextTarget);
          lifecycle.camera.position.add(shift);
          lifecycle.camera.up.copy(cameraTarget).normalize();
          lifecycle.camera.lookAt(cameraTarget);
          lifecycle.camera.updateMatrixWorld(true);
        },
        dispose() {
          if (disposed) return;
          disposed = true;
          runtime.stop();
          canvas.removeEventListener('wheel', onWheel);
          canvas.removeEventListener('pointerdown', onPointerDown);
          canvas.removeEventListener('pointermove', onPointerMove);
          canvas.removeEventListener('pointerup', onPointerUp);
          canvas.removeEventListener('pointercancel', onPointerUp);
          astronomy?.dispose?.();
          lifecycle.dispose();
          astronomy = null;
          planet = null;
          spawn = null;
          cameraTarget = null;
        }
      };

      canvas.addEventListener('wheel', onWheel, { passive: false });
      canvas.addEventListener('pointerdown', onPointerDown);
      canvas.addEventListener('pointermove', onPointerMove);
      canvas.addEventListener('pointerup', onPointerUp);
      canvas.addEventListener('pointercancel', onPointerUp);

      if (options.autoStart === true) runtime.start();
      return runtime;
    } catch (error) {
      astronomy?.dispose?.();
      lifecycle.dispose();
      throw error;
    }
  }

  window.CORE_THREE_WORLD_RUNTIME = Object.freeze({ create });
})();
