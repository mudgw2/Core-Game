/**
 * Builds the gameplay animation map for the shared humanoid asset.
 * Clip selection is explicit: unknown clips are never played as a fallback.
 */
export function createAvatarAnimationSet(THREE, gltf, mixer) {
  if (!THREE?.LoopRepeat || !gltf?.scene || !mixer?.clipAction) {
    throw new TypeError('Avatar animation setup requires Three.js, a loaded GLTF, and an AnimationMixer.');
  }

  const actions = new Map();
  for (const clip of gltf.animations || []) {
    if (!clip?.name) continue;
    const action = mixer.clipAction(clip);
    actions.set(String(clip.name).trim().toLowerCase(), {
      name: clip.name,
      isThreeAction: true,
      action,
      stop() { action.stop(); }
    });
  }

  const find = (...names) => {
    for (const name of names) {
      const match = actions.get(String(name).trim().toLowerCase());
      if (match) return match;
    }
    return null;
  };
  const findMatching = pattern => [...actions.values()].find(entry => pattern.test(entry.name.trim()));

  const set = {
    actions,
    walk: find('Walk'),
    run: find('Run_Anime', 'Jog', 'Sprint', 'Run_Female'),
    idle: find('Idle_A', 'Idle_Subtle', 'Rest_Pose', 'Idle_Listening'),
    jumpStart: find('Jump_Start'),
    jumpAir: find('Jump_air', 'Jump_2'),
    jumpLand: find('Jump_Land'),
    swim: find('Swim_Fwd', 'Swim_Forward', 'Swim_Loop', 'Swim', 'Swimming')
      || findMatching(/^(swim|swimming)(_|forward|fwd|loop|$)/i),
    swimIdle: find('Swim_Idle', 'Swimming_Idle', 'Treading_Water'),
    survey: find('Interact', 'Idle_Listening'),
    mine: find('PickUp_Table', 'Interact')
  };
  set.headBone = gltf.scene.getObjectByName('head')
    || gltf.scene.getObjectByName('Head')
    || gltf.scene.getObjectByName('mixamorig:Head')
    || gltf.scene.getObjectByName('mixamorigHead')
    || null;

  const required = ['idle', 'walk'];
  const missingRequired = required.filter(key => !set[key]);
  const missingOptional = ['run', 'jumpStart', 'jumpAir', 'jumpLand', 'swim', 'survey', 'mine']
    .filter(key => !set[key]);
  set.catalog = (gltf.animations || []).map(clip => ({
    name: clip.name,
    duration: clip.duration,
    tracks: clip.tracks?.length || 0
  }));
  set.diagnostics = Object.freeze({
    totalClips: set.catalog.length,
    registeredActions: actions.size,
    missingRequired: Object.freeze(missingRequired),
    missingOptional: Object.freeze(missingOptional),
    hasHeadBone: Boolean(set.headBone)
  });
  return set;
}
