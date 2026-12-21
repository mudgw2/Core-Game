/**
 * Canonical gameplay-space transform for the authored humanoid GLB.
 *
 * The imported scene hierarchy is kept intact. Only its parent visual root is
 * scaled and translated, while the known authored forward-axis correction is
 * applied to the scene root. Coordinates in gameplay are kilometres.
 */
export function normalizeAvatarTransform(THREE, visualRoot, modelScene, targetHeightKm = 0.0018) {
  if (!THREE?.Box3 || !visualRoot?.isObject3D || !modelScene?.isObject3D) {
    throw new TypeError('Avatar transform requires Three.js and valid visual/model roots.');
  }
  if (!Number.isFinite(targetHeightKm) || targetHeightKm <= 0) {
    throw new RangeError('Avatar target height must be a positive finite value.');
  }

  // The authored GLB faces opposite the gameplay controller's +Z forward axis.
  modelScene.rotation.y = Math.PI;
  modelScene.updateMatrixWorld(true);
  visualRoot.updateMatrixWorld(true);

  const sourceBounds = new THREE.Box3().setFromObject(visualRoot);
  if (sourceBounds.isEmpty()) {
    throw new Error('The humanoid GLB has no measurable visible geometry.');
  }

  const sourceSize = sourceBounds.getSize(new THREE.Vector3());
  const sourceCenter = sourceBounds.getCenter(new THREE.Vector3());
  if (![sourceSize.x, sourceSize.y, sourceSize.z].every(value => Number.isFinite(value) && value >= 0)
    || !Number.isFinite(sourceSize.y) || sourceSize.y <= 0.001) {
    throw new Error('The humanoid GLB has invalid or near-zero source bounds.');
  }

  const scale = targetHeightKm / sourceSize.y;
  if (!Number.isFinite(scale) || scale <= 0) {
    throw new Error('The humanoid GLB produced an invalid gameplay scale.');
  }

  visualRoot.scale.setScalar(scale);
  visualRoot.position.set(
    -sourceCenter.x * scale,
    -sourceBounds.min.y * scale,
    -sourceCenter.z * scale
  );
  visualRoot.updateMatrixWorld(true);

  const normalizedBounds = new THREE.Box3().setFromObject(visualRoot);
  const normalizedSize = normalizedBounds.getSize(new THREE.Vector3());
  const report = Object.freeze({
    targetHeightKm,
    sourceBoundsUnits: Object.freeze(sourceSize.toArray()),
    sourceCenterUnits: Object.freeze(sourceCenter.toArray()),
    appliedScale: scale,
    normalizedBoundsKm: Object.freeze(normalizedSize.toArray()),
    groundOffsetKm: visualRoot.position.y,
    forwardCorrectionRadians: Math.PI
  });

  if (!normalizedSize.toArray().every(Number.isFinite)
    || Math.abs(normalizedSize.y - targetHeightKm) > targetHeightKm * 0.01) {
    throw new Error('The humanoid GLB failed canonical height normalization.');
  }
  return report;
}
