/**
 * Creates an isolated humanoid instance from the shared source GLB.
 *
 * Geometry and source textures stay shared. Skeletons, mixers, actions, and
 * materials are per-instance so one remote player's animation/appearance
 * cannot mutate the local player or another remote player.
 */
import { normalizeAvatarTransform } from './avatar-transform.js';
import { createAvatarAnimationSet } from './avatar-animation.js';

export function createAvatarInstance(THREE, sourceGltf, options = {}) {
  if (!THREE?.AnimationMixer || !sourceGltf?.scene) {
    throw new TypeError('Avatar instance creation requires Three.js and a loaded source GLB.');
  }

  const visualRoot = new THREE.Group();
  visualRoot.name = options.name || 'core-avatar-instance';
  // Clone the authored hierarchy without importing Three.js example modules.
  // This keeps the game independent of bare-specifier/import-map resolution.
  const model = sourceGltf.scene.clone(true);
  const sourceToClone = new Map();
  const pairHierarchy = (source, cloned) => {
    sourceToClone.set(source, cloned);
    const count = Math.min(source.children.length, cloned.children.length);
    for (let index = 0; index < count; index++) {
      pairHierarchy(source.children[index], cloned.children[index]);
    }
  };
  pairHierarchy(sourceGltf.scene, model);

  // Object3D.clone() duplicates the hierarchy but SkinnedMesh.copy() retains
  // its source skeleton. Rebind each cloned skinned mesh to cloned bones.
  model.traverse(object => {
    if (!object.isSkinnedMesh || !object.skeleton) return;
    const sourceSkeleton = object.skeleton;
    const clonedBones = sourceSkeleton.bones.map(bone => sourceToClone.get(bone));
    if (clonedBones.some(bone => !bone?.isBone)) {
      throw new Error(`Avatar skeleton for "${object.name || 'unnamed mesh'}" contains a bone outside the cloned hierarchy.`);
    }
    const clonedSkeleton = new THREE.Skeleton(clonedBones, sourceSkeleton.boneInverses);
    object.bind(clonedSkeleton, object.bindMatrix);
  });

  model.name = options.name ? `${options.name}-model` : 'core-avatar-model';
  visualRoot.add(model);

  const tint = /^#[0-9a-f]{6}$/i.test(String(options.tint || '')) ? new THREE.Color(options.tint) : null;
  const saturation = Math.max(0, Math.min(2, Number(options.saturation) || 1));
  const brightness = Math.max(.5, Math.min(1.5, Number(options.brightness) || 1));
  const ownedMaterials = new Set();

  model.traverse(object => {
    if (!object.isMesh) return;
    object.visible = true;
    object.frustumCulled = true;
    object.castShadow = true;
    object.receiveShadow = true;
    if (!object.material) return;
    const cloneMaterial = material => {
      const cloned = material.clone();
      ownedMaterials.add(cloned);
      if (cloned.color) {
        const hsl = {};
        cloned.color.getHSL(hsl);
        cloned.color.setHSL(hsl.h, Math.max(0, Math.min(1, hsl.s * saturation)), hsl.l * brightness);
        if (tint) cloned.color.lerp(tint, .22);
      }
      if (cloned.emissive) cloned.emissive.multiplyScalar(brightness);
      return cloned;
    };
    object.material = Array.isArray(object.material)
      ? object.material.map(cloneMaterial)
      : cloneMaterial(object.material);
  });

  const transform = normalizeAvatarTransform(THREE, visualRoot, model, Number(options.targetHeightKm) || .0018);
  const mixer = new THREE.AnimationMixer(model);
  const animations = createAvatarAnimationSet(THREE, sourceGltf, mixer);
  const instance = {
    visualRoot,
    model,
    mixer,
    animations,
    transform,
    dispose() {
      mixer.stopAllAction();
      mixer.uncacheRoot(model);
      model.traverse(object => {
        if (object.isSkinnedMesh && object.skeleton?.boneTexture) {
          object.skeleton.boneTexture.dispose();
          object.skeleton.boneTexture = null;
        }
      });
      ownedMaterials.forEach(material => material.dispose());
      ownedMaterials.clear();
      visualRoot.removeFromParent();
    }
  };
  return instance;
}
