(() => {
  'use strict';

  /** Owns the gameplay engine, scene, resize observers and WebGL lifecycle. */
  class CoreScene {
    static DEFAULT_ENGINE_OPTIONS = Object.freeze({
      preserveDrawingBuffer: true,
      stencil: true,
      antialias: true,
      useReverseDepthBuffer: true,
      powerPreference: 'high-performance',
      adaptToDeviceRatio: true
    });

    constructor(canvas, options = {}) {
      if (!canvas) throw new TypeError('CORE scene requires a canvas element.');
      if (!window.BABYLON?.Engine || !window.BABYLON?.Scene) {
        throw new Error('Babylon.js Engine and Scene must be loaded before CORE scene initialization.');
      }
      const actualVersion = String(BABYLON.Engine.Version || '');
      const expectedVersion = String(window.CORE_BABYLON_EXPECTED_VERSION || '9.40.0');
      if (actualVersion && actualVersion !== expectedVersion) {
        throw new Error(`CORE requires Babylon.js ${expectedVersion}; loaded ${actualVersion}.`);
      }
      console.info('CORE Babylon.js renderer runtime.', { expectedVersion, actualVersion: actualVersion || 'unreported' });
      this.canvas = canvas;
      this.options = options;
      this.disposed = false;
      this.engine = new BABYLON.Engine(canvas, true, {
        ...CoreScene.DEFAULT_ENGINE_OPTIONS,
        ...(options.engine || {})
      });
      try {
        this.scene = new BABYLON.Scene(this.engine);
        this.resize = this.resize.bind(this);
        this.onContextLost = this.onContextLost.bind(this);
        this.onContextRestored = this.onContextRestored.bind(this);
        canvas.addEventListener('webglcontextlost', this.onContextLost, false);
        canvas.addEventListener('webglcontextrestored', this.onContextRestored, false);
        window.addEventListener('resize', this.resize, { passive: true });
        if (typeof ResizeObserver !== 'undefined') {
          this.resizeObserver = new ResizeObserver(() => this.resize());
          this.resizeObserver.observe(canvas);
        }
        this.resize();
      } catch (error) {
        this.engine.dispose();
        throw error;
      }
    }

    resize() {
      if (!this.disposed && !this.engine.isDisposed) this.engine.resize();
    }

    onContextLost(event) {
      event.preventDefault?.();
      this.options.onContextLost?.(event);
    }

    onContextRestored(event) {
      this.resize();
      this.options.onContextRestored?.(event);
    }

    dispose() {
      if (this.disposed) return;
      this.disposed = true;
      window.removeEventListener('resize', this.resize);
      this.resizeObserver?.disconnect();
      this.canvas.removeEventListener('webglcontextlost', this.onContextLost, false);
      this.canvas.removeEventListener('webglcontextrestored', this.onContextRestored, false);
      try { this.engine.stopRenderLoop(); } catch (_) {}
      try { if (!this.scene.isDisposed) this.scene.dispose(); } catch (_) {}
      try { if (!this.engine.isDisposed) this.engine.dispose(); } catch (_) {}
    }
  }

  function create(canvas, options = {}) {
    return new CoreScene(canvas, options);
  }

  window.CORE_SCENE = Object.freeze({
    create,
    CoreScene,
    defaultEngineOptions: CoreScene.DEFAULT_ENGINE_OPTIONS
  });
})();
