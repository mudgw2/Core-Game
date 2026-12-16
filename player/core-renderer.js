(() => {
  'use strict';

  /**
   * CORE Babylon renderer rebuild — stage 1.
   * New CORE renderer lifecycle boundary.
   *
   * This module deliberately owns only Babylon engine/scene lifecycle.
   * Gameplay and simulation state remain outside the renderer.
   * The planetary drawing implementation is migrated in subsequent rebuild
   * stages; this boundary prevents world.js from owning engine construction.
   */
  class CoreRenderer {
    static ENGINE_OPTIONS = Object.freeze({
      preserveDrawingBuffer: false,
      stencil: true,
      antialias: true,
      powerPreference: 'high-performance',
      adaptToDeviceRatio: true
    });

    constructor(canvas, options = {}) {
      if (!(canvas instanceof HTMLCanvasElement)) {
        throw new TypeError('CORE renderer requires an HTML canvas.');
      }
      const Babylon = window.BABYLON;
      if (!Babylon?.Engine || !Babylon?.Scene) {
        throw new Error('Babylon.js Engine and Scene must be loaded before CORE renderer initialization.');
      }
      const expected = String(window.CORE_BABYLON_EXPECTED_VERSION || '');
      const actual = String(Babylon.Engine.Version || '');
      if (expected && actual && expected !== actual) {
        throw new Error(`CORE renderer requires Babylon.js ${expected}; loaded ${actual}.`);
      }

      this.canvas = canvas;
      this.options = options;
      this.disposed = false;
      this.engine = new Babylon.Engine(canvas, true, {
        ...CoreRenderer.ENGINE_OPTIONS,
        ...(options.engine || {})
      });
      try {
        this.scene = new Babylon.Scene(this.engine);
        this.handleResize = this.handleResize.bind(this);
        this.handleContextLost = this.handleContextLost.bind(this);
        this.handleContextRestored = this.handleContextRestored.bind(this);
        canvas.addEventListener('webglcontextlost', this.handleContextLost, false);
        canvas.addEventListener('webglcontextrestored', this.handleContextRestored, false);
        window.addEventListener('resize', this.handleResize, { passive: true });
        if (typeof ResizeObserver !== 'undefined') {
          this.resizeObserver = new ResizeObserver(this.handleResize);
          this.resizeObserver.observe(canvas);
        }
        this.handleResize();
      } catch (error) {
        this.engine.dispose();
        throw error;
      }
    }

    handleResize() {
      if (!this.disposed && !this.engine.isDisposed) this.engine.resize();
    }

    handleContextLost(event) {
      event.preventDefault?.();
      this.options.onContextLost?.(event);
    }

    handleContextRestored(event) {
      this.handleResize();
      this.options.onContextRestored?.(event);
    }

    dispose() {
      if (this.disposed) return;
      this.disposed = true;
      window.removeEventListener('resize', this.handleResize);
      this.resizeObserver?.disconnect();
      this.canvas.removeEventListener('webglcontextlost', this.handleContextLost, false);
      this.canvas.removeEventListener('webglcontextrestored', this.handleContextRestored, false);
      try { this.engine.stopRenderLoop(); } catch (_) {}
      try { if (!this.scene.isDisposed) this.scene.dispose(); } catch (_) {}
      try { if (!this.engine.isDisposed) this.engine.dispose(); } catch (_) {}
    }
  }

  window.CORE_RENDERER = Object.freeze({
    create: (canvas, options = {}) => new CoreRenderer(canvas, options),
    CoreRenderer,
    engineOptions: CoreRenderer.ENGINE_OPTIONS
  });
})();
