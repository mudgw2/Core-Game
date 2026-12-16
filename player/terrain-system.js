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
      if (colors && colors.length !== vertexCount * 4) {
        throw new Error(`Terrain geometry rejected: expected ${vertexCount * 4} color values, received ${colors.length}.`);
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
      return { vertexCount, triangleCount: indices.length / 3 };
    }

    static commit(mesh, geometry, options = {}) {
      if (!mesh || mesh.isDisposed?.()) throw new Error('Terrain geometry cannot be committed to a missing or disposed mesh.');
      const stats = this.validateGeometry(geometry);
      const B = window.BABYLON;
      let normals = geometry.normals;
      if (!normals) {
        normals = [];
        B.VertexData.ComputeNormals(geometry.positions, geometry.indices, normals);
        if (normals.length !== geometry.positions.length) throw new Error('Terrain geometry rejected: Babylon produced an incomplete normal buffer.');
      }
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
