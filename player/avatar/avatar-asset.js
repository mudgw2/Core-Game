/**
 * Loads the supplied CORE humanoid GLB with the locally vendored Three.js loader.
 * The imported GLB scene, materials, skeleton, and embedded clips are preserved.
 */
export async function loadAvatarAsset(THREE) {
  if (!THREE) throw new Error('Three.js is required to load the CORE avatar asset.');

  const { GLTFLoader } = await import('../../assets/vendor/three/0.170.0/examples/jsm/loaders/GLTFLoader.js');
  const modelUrl = new URL('../../assets/models/characters/core-humanoid.glb', import.meta.url).href;
  const loader = new GLTFLoader();

  const gltf = await new Promise((resolve, reject) => {
    loader.load(
      modelUrl,
      resolve,
      undefined,
      error => reject(new Error(`Failed to load humanoid GLB at ${modelUrl}: ${error?.message || error || 'unknown loader error'}`))
    );
  });

  if (!gltf?.scene) throw new Error(`The humanoid GLB contains no scene: ${modelUrl}`);
  return { gltf, modelUrl };
}
