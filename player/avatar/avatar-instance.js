/**
 * Creates an isolated humanoid instance from the shared source GLB.
 *
 * Geometry and source textures stay shared. Skeletons, mixers, actions, and
 * materials are per-instance so one remote player's animation/appearance
 * cannot mutate the local player or another remote player.
 */
import { clone as cloneSkeleton } from '../../assets/vendor/three/0.170.0/examples/jsm/utils/SkeletonUtils.js';
import { normalizeAvatarTransform } from './avatar-transform.js';
import { createAvatarAnimationSet } from './avatar-animation.js';

export function createAvatarInstance(THREE, sourceGltf, options = {}) {
  if (!THREE?.AnimationMixer || !sourceGltf?.scene) {
    throw new TypeError('Avatar instance creation requires Three.js and a loaded source GLB.');
  }

  const visualRoot = new THREE.Group();
  visualRoot.name = options.name || 'core-avatar-instance';
  const model = cloneSkeleton(sourceGltf.scene);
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
