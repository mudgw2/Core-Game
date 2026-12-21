/**
 * CORE humanoid GLB asset loader and structural diagnostics.
 *
 * This module owns loading and source-asset inspection only. It does not
 * normalize transforms, create gameplay roots, assign animations, or mutate
 * character/network state.
 */

export async function loadAvatarAsset(THREE) {
  if (!THREE) throw new Error('Three.js is required to load the CORE avatar asset.');

  const { GLTFLoader } = await import('../../assets/vendor/three/0.170.0/examples/jsm/loaders/GLTFLoader.js');
  const loader = new GLTFLoader();
  let avatarStructureDiagnostics = null;
      const modelUrl = new URL('../../assets/models/characters/core-humanoid.glb', window.location.href).href;
      const gltf = await new Promise((resolve, reject) => loader.load(modelUrl, resolve, undefined, reject));
      if (!gltf.scene) throw new Error('The humanoid GLB did not contain a scene root.');
  
      // Inspect the source GLB before any gameplay scaling or orientation changes.
      // This distinguishes malformed source geometry/rigging from renderer transforms.
      gltf.scene.updateMatrixWorld(true);
      const sourceBounds = new THREE.Box3().setFromObject(gltf.scene);
      const sourceSize = sourceBounds.isEmpty() ? new THREE.Vector3() : sourceBounds.getSize(new THREE.Vector3());
      const meshReports = [];
      const skeletonReports = [];
      const sceneNodeNames = new Set();
      gltf.scene.traverse(object => {
        if (object.name) sceneNodeNames.add(object.name);
        if (object.isSkinnedMesh && object.skeleton) {
          const bones = object.skeleton.bones || [];
          skeletonReports.push({
            mesh: object.name || '(unnamed)',
            boneCount: bones.length,
            rootBone: bones[0]?.name || null,
            boneNames: bones.slice(0, 80).map(bone => bone.name || '(unnamed)'),
            bindMode: object.bindMode || null,
            bindMatrixDeterminant: Number(object.bindMatrix?.determinant?.().toFixed(6)) || null
          });
        }
        if (!object.isMesh) return;
        const geometry = object.geometry;
        const position = geometry?.getAttribute?.('position');
        const skinIndex = geometry?.getAttribute?.('skinIndex');
        const skinWeight = geometry?.getAttribute?.('skinWeight');
        let weightReport = null;
        if (skinWeight) {
          let invalidComponents = 0;
          let zeroWeightVertices = 0;
          let minSum = Infinity;
          let maxSum = -Infinity;
          for (let i = 0; i < skinWeight.count; i++) {
            let sum = 0;
            for (let j = 0; j < skinWeight.itemSize; j++) {
              const value = skinWeight.getComponent(i, j);
              if (!Number.isFinite(value)) invalidComponents++;
              else sum += value;
            }
            minSum = Math.min(minSum, sum);
            maxSum = Math.max(maxSum, sum);
            if (sum < 0.0001) zeroWeightVertices++;
          }
          weightReport = {
            itemSize: skinWeight.itemSize,
            vertexCount: skinWeight.count,
            invalidComponents,
            zeroWeightVertices,
            minimumWeightSum: Number.isFinite(minSum) ? Number(minSum.toFixed(5)) : null,
            maximumWeightSum: Number.isFinite(maxSum) ? Number(maxSum.toFixed(5)) : null
          };
        }
        if (geometry && !geometry.boundingBox) geometry.computeBoundingBox();
        const geometrySize = geometry?.boundingBox
          ? geometry.boundingBox.getSize(new THREE.Vector3())
          : new THREE.Vector3();
        const materials = (Array.isArray(object.material) ? object.material : [object.material]).filter(Boolean);
        meshReports.push({
          name: object.name || '(unnamed)',
          type: object.type,
          isSkinnedMesh: Boolean(object.isSkinnedMesh),
          vertexCount: position?.count || 0,
          indexCount: geometry?.index?.count || 0,
          geometrySize: geometrySize.toArray().map(value => Number(value.toFixed(6))),
          attributes: geometry ? Object.keys(geometry.attributes) : [],
          hasSkinIndex: Boolean(skinIndex),
          hasSkinWeight: Boolean(skinWeight),
          skeletonBoneCount: object.skeleton?.bones?.length || 0,
          weightData: weightReport,
          materials: materials.map(material => ({
            name: material.name || '',
            type: material.type,
            color: material.color?.getHexString?.() || null,
            hasMap: Boolean(material.map),
            hasNormalMap: Boolean(material.normalMap),
            hasEmissiveMap: Boolean(material.emissiveMap),
            transparent: Boolean(material.transparent),
            side: material.side
          }))
        });
      });
  
      const animationReports = (gltf.animations || []).map(clip => {
        let matchedTracks = 0;
        let unmatchedTracks = 0;
        const unresolved = [];
        for (const track of clip.tracks || []) {
          let parsed = null;
          try { parsed = THREE.PropertyBinding.parseTrackName(track.name); } catch (_) {}
          const nodeName = parsed?.nodeName || String(track.name).split('.')[0];
          const isBoneBinding = parsed?.objectName === 'bones';
          const resolved = isBoneBinding
            ? skeletonReports.some(report => report.boneNames.includes(parsed.objectIndex))
            : sceneNodeNames.has(nodeName);
          if (resolved) matchedTracks++;
          else {
            unmatchedTracks++;
            if (unresolved.length < 8) unresolved.push(track.name);
          }
        }
        return {
          name: clip.name || '(unnamed)',
          duration: Number(clip.duration.toFixed(4)),
          trackCount: clip.tracks?.length || 0,
          matchedTracks,
          unmatchedTracks,
          unresolvedSamples: unresolved
        };
      });
      avatarStructureDiagnostics = {
        source: modelUrl,
        sceneNodeCount: sceneNodeNames.size,
        sourceBoundsUnits: sourceSize.toArray().map(value => Number(value.toFixed(6))),
        meshCount: meshReports.length,
        meshes: meshReports,
        skeletonCount: skeletonReports.length,
        skeletons: skeletonReports,
        animationCount: animationReports.length,
        animationTrackTotals: animationReports.reduce((totals, clip) => ({
          matched: totals.matched + clip.matchedTracks,
          unmatched: totals.unmatched + clip.unmatchedTracks
        }), { matched: 0, unmatched: 0 }),
        animations: animationReports.slice(0, 24)
      };
      window.CORE_AVATAR_DIAGNOSTICS = () => {
        console.info('CORE avatar GLB structural diagnostics', avatarStructureDiagnostics);
        return avatarStructureDiagnostics;
      };

  return { gltf, modelUrl, diagnostics: avatarStructureDiagnostics };
}
