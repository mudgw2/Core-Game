(() => {
  'use strict';

  /** Validates and commits generated planetary geometry as one atomic mesh update. */
  class CoreTerrainSystem {
    static validateGeometry({ positions, indices, colors = null, normals = null }) {
      const vertexCount = Math.floor((positions?.length || 0) / 3);
      if (!positions || positions.length < 9 || positions.length % 3 !== 0) {
        throw new Error('Terrain geometry rejected: positions must contain at least three complete vertices.');
      }
      if (!indices || indices.length < 3 || indices.length % 3 !== 0) {
        throw new Error('Terrain geometry rejected: triangle indices are missing or incomplete.');
      }
      // Three.js accepts both RGB and RGBA vertex-colour attributes. The
      // legacy Babylon path emits RGBA, while renderer-neutral producers may
      // legitimately provide RGB; validate either layout without silently
      // guessing a malformed buffer's stride.
      const colorItemSize = colors
        ? (colors.length === vertexCount * 4 ? 4 : (colors.length === vertexCount * 3 ? 3 : 0))
        : 0;
      if (colors && colorItemSize === 0) {
        throw new Error(`Terrain geometry rejected: expected ${vertexCount * 3} (RGB) or ${vertexCount * 4} (RGBA) color values, received ${colors.length}.`);
      }
      if (normals && normals.length !== positions.length) {
        throw new Error(`Terrain geometry rejected: expected ${positions.length} normal values, received ${normals.length}.`);
      }
      for (let i = 0; i < positions.length; i++) {
        if (!Number.isFinite(Number(positions[i]))) throw new Error(`Terrain geometry rejected: non-finite position at component ${i}.`);
      }
      for (let i = 0; i < indices.length; i++) {
        const index = Number(indices[i]);
        if (!Number.isInteger(index) || index < 0 || index >= vertexCount) {
          throw new Error(`Terrain geometry rejected: index ${i} references vertex ${indices[i]} outside 0..${vertexCount - 1}.`);
        }
      }
      if (colors) for (let i = 0; i < colors.length; i++) {
        if (!Number.isFinite(Number(colors[i]))) throw new Error(`Terrain geometry rejected: non-finite color at component ${i}.`);
      }
      if (normals) for (let i = 0; i < normals.length; i++) {
        if (!Number.isFinite(Number(normals[i]))) throw new Error(`Terrain geometry rejected: non-finite normal at component ${i}.`);
      }
      return { vertexCount, triangleCount: indices.length / 3, colorItemSize };
    }

    /** Computes indexed vertex normals without depending on either renderer. */
    static computeNormals(positions, indices) {
      const normals = new Float32Array(positions.length);
      for (let index = 0; index < indices.length; index += 3) {
        const a = indices[index] * 3;
        const b = indices[index + 1] * 3;
        const c = indices[index + 2] * 3;
        const abx = positions[b] - positions[a];
        const aby = positions[b + 1] - positions[a + 1];
        const abz = positions[b + 2] - positions[a + 2];
        const acx = positions[c] - positions[a];
        const acy = positions[c + 1] - positions[a + 1];
        const acz = positions[c + 2] - positions[a + 2];
        const nx = aby * acz - abz * acy;
        const ny = abz * acx - abx * acz;
        const nz = abx * acy - aby * acx;
        for (const vertex of [a, b, c]) {
          normals[vertex] += nx;
          normals[vertex + 1] += ny;
          normals[vertex + 2] += nz;
        }
      }
      for (let offset = 0; offset < normals.length; offset += 3) {
        const length = Math.hypot(normals[offset], normals[offset + 1], normals[offset + 2]);
        if (length > 1e-12) {
          normals[offset] /= length;
          normals[offset + 1] /= length;
          normals[offset + 2] /= length;
        } else {
          normals[offset] = 0;
          normals[offset + 1] = 1;
          normals[offset + 2] = 0;
        }
      }
      return normals;
    }

    /**
     * Builds a Three.js BufferGeometry from renderer-neutral terrain buffers.
     * THREE is injected by the caller so this file remains a classic script
     * and the deterministic terrain pipeline does not depend on module loading.
     */
    static createThreeGeometry(THREE, geometry) {
      if (!THREE?.BufferGeometry || !THREE?.Float32BufferAttribute) {
        throw new TypeError('Three.js must be supplied to create terrain geometry.');
      }
      const stats = this.validateGeometry(geometry);
      const result = new THREE.BufferGeometry();
      result.setAttribute('position', new THREE.Float32BufferAttribute(geometry.positions, 3));
      if (geometry.colors) {
        result.setAttribute('color', new THREE.Float32BufferAttribute(geometry.colors, stats.colorItemSize));
      }
      if (geometry.normals) {
        result.setAttribute('normal', new THREE.Float32BufferAttribute(geometry.normals, 3));
      }
      result.setIndex(geometry.indices);
      if (!geometry.normals) {
        result.setAttribute('normal', new THREE.Float32BufferAttribute(this.computeNormals(geometry.positions, geometry.indices), 3));
      }
      result.computeBoundingBox();
      result.computeBoundingSphere();
      result.userData.coreTerrainGeometry = {
        vertices: stats.vertexCount,
        triangles: stats.triangleCount,
        positionValues: geometry.positions.length,
        colorValues: geometry.colors?.length || 0,
        normalValues: result.getAttribute('normal')?.count * 3 || 0,
        indexValues: geometry.indices.length
      };
      return result;
    }

    /** Atomically replaces a Three.js mesh geometry after buffer validation. */
    static commitThree(mesh, THREE, geometry, options = {}) {
      if (!mesh?.isMesh || !mesh.parent) {
        throw new Error('Three.js terrain geometry requires an attached mesh.');
      }
      const nextGeometry = this.createThreeGeometry(THREE, geometry);
      const previousGeometry = mesh.geometry;
      mesh.geometry = nextGeometry;
      if (options.material) mesh.material = options.material;
      if (options.visible !== undefined) mesh.visible = Boolean(options.visible);
      if (options.frustumCulled !== undefined) mesh.frustumCulled = Boolean(options.frustumCulled);
      previousGeometry?.dispose?.();
      return { ...nextGeometry.userData.coreTerrainGeometry, bounds: {
        minimum: nextGeometry.boundingBox.min.toArray(),
        maximum: nextGeometry.boundingBox.max.toArray()
      } };
    }

    static commit(mesh, geometry, options = {}) {
      if (!mesh || mesh.isDisposed?.()) throw new Error('Terrain geometry cannot be committed to a missing or disposed mesh.');
      const stats = this.validateGeometry(geometry);
      const B = window.BABYLON;
      const normals = geometry.normals || this.computeNormals(geometry.positions, geometry.indices);
      // Upload only after all CPU-side buffers have passed validation.
      mesh.setVerticesData(B.VertexBuffer.PositionKind, geometry.positions, true);
      if (geometry.colors) mesh.setVerticesData(B.VertexBuffer.ColorKind, geometry.colors, true);
      mesh.setIndices(geometry.indices);
      mesh.setVerticesData(B.VertexBuffer.NormalKind, normals, true);
      mesh.subMeshes = [];
      new B.SubMesh(0, 0, stats.vertexCount, 0, geometry.indices.length, mesh);
      if (options.material) mesh.material = options.material;
      if (options.layerMask !== undefined) mesh.layerMask = options.layerMask;
      mesh.isPickable = options.isPickable ?? mesh.isPickable;
      mesh.isVisible = true;
      mesh.visibility = 1;
      mesh.setEnabled(true);
      mesh.alwaysSelectAsActiveMesh = true;
      mesh.computeWorldMatrix(true);
      mesh.refreshBoundingInfo(true);
      const bounds = mesh.getBoundingInfo().boundingBox;
      const result = {
        vertices: stats.vertexCount,
        triangles: stats.triangleCount,
        positionValues: geometry.positions.length,
        colorValues: geometry.colors?.length || 0,
        normalValues: normals.length,
        indexValues: geometry.indices.length,
        enabled: mesh.isEnabled(),
        visible: mesh.isVisible,
        bounds: {
          minimum: bounds.minimumWorld.asArray(),
          maximum: bounds.maximumWorld.asArray()
        }
      };
      mesh.metadata = { ...(mesh.metadata || {}), coreTerrainGeometry: result };
      return result;
    }
  }

  window.CORE_TERRAIN_SYSTEM = CoreTerrainSystem;
})();
