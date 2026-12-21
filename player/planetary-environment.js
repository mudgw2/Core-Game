(() => {
  'use strict';

  // Renderer-independent vector math. Terrain sampling and movement must not
  // depend on Babylon or Three.js so the same deterministic surface data can
  // drive either renderer during the migration.
  class PlanetVector3 {
    constructor(x = 0, y = 0, z = 0) { this.x = x; this.y = y; this.z = z; }
    clone() { return new PlanetVector3(this.x, this.y, this.z); }
    lengthSquared() { return this.x * this.x + this.y * this.y + this.z * this.z; }
    length() { return Math.sqrt(this.lengthSquared()); }
    normalize() {
      const length = this.length();
      if (length > 0) { this.x /= length; this.y /= length; this.z /= length; }
      return this;
    }
    scale(value) { return new PlanetVector3(this.x * value, this.y * value, this.z * value); }
    add(other) { return new PlanetVector3(this.x + other.x, this.y + other.y, this.z + other.z); }
    subtract(other) { return new PlanetVector3(this.x - other.x, this.y - other.y, this.z - other.z); }
    static Dot(a, b) { return a.x * b.x + a.y * b.y + a.z * b.z; }
    static Cross(a, b) {
      return new PlanetVector3(a.y * b.z - a.z * b.y, a.z * b.x - a.x * b.z, a.x * b.y - a.y * b.x);
    }
    static Lerp(a, b, amount) {
      return new PlanetVector3(a.x + (b.x - a.x) * amount, a.y + (b.y - a.y) * amount, a.z + (b.z - a.z) * amount);
    }
    static Zero() { return new PlanetVector3(0, 0, 0); }
  }
  const PLANET_AXIS_Y = new PlanetVector3(0, 1, 0);
  const PLANET_AXIS_Z = new PlanetVector3(0, 0, 1);

  let planetaryGeography = null;
  let planetaryTerrain = null;
  let planetaryClimate = null;
  let spawnHex = null;
  let planetRadius = 6400;
  let surfaceMesh = null;
  let planetaryThree = null;
  let waterMesh = null;
  let waterBaseNormals = null;
  let waterWaveWeights = null;
  let localWaterMesh = null;
  let localWaterBaseNormals = null;
  let localWaterWaveWeights = null;
  let localWaterFoamWeights = null;
  let localWaterBaseColors = null;
  let localWaterUpdateToggle = false;
  let waterSkyTexture = null;
  let waterReflectionPositions = [];
  let waterNightFactor = 0;
  let waterPhase = 0;
  let waterUpdateAccumulator = 0;
  let spawnNormal = new PlanetVector3(1, 0, 0);
  let spawnEast = new PlanetVector3(0, 0, 1);
  let spawnNorth = new PlanetVector3(0, 1, 0);
  let localPatchMesh = null;
  let localPatchScene = null;
  let localPatchOffsets = null;
  let localPatchTriangleIndices = null;
  let localPatchCenter = null;
  let localPatchBuild = null;
  let localPatchBuildScheduled = false;
  let localPatchRequestCenter = null;
  const localPatchBatchSize = 4096;
  let localPatchSizeKm = 512;
  const localPatchSegments = 512;
  let surfaceSeed = 'CORE';
  let hydrographics = 0.5;
  let surfaceAtmosphereCode = 0;
  let terrainSeedNumber = 0;
  let terrainParameters = {};
  let terrainModifications = [];
  // The rendered local terrain patch and character support share a 60 m
  // radial clearance above the coarse planetary shell. The slightly larger
  // clearance accommodates interpolation/quantization at terrain triangles.
  // Match the local terrain mesh's +0.025 km radial datum; 0.060 km caused a 35 m hover gap.
  const SURFACE_SUPPORT_OFFSET_KM = 0.025;
  const clamp = (value, min, max) => Math.max(min, Math.min(max, value));

  function hashLattice(x, y, z) {
    let value = Math.imul(x | 0, 374761393) + Math.imul(y | 0, 668265263) + Math.imul(z | 0, 2246822519) + terrainSeedNumber;
    value = Math.imul(value ^ (value >>> 13), 1274126177);
    value = Math.imul(value ^ (value >>> 16), 2246822519);
    value ^= value >>> 13;
    return (value >>> 0) / 4294967295;
  }

  function smooth(value) { return value * value * (3 - 2 * value); }

  function valueNoise3D(x, y, z) {
    const ix = Math.floor(x), iy = Math.floor(y), iz = Math.floor(z);
    const fx = smooth(x - ix), fy = smooth(y - iy), fz = smooth(z - iz);
    const x00 = hashLattice(ix, iy, iz) * (1 - fx) + hashLattice(ix + 1, iy, iz) * fx;
    const x10 = hashLattice(ix, iy + 1, iz) * (1 - fx) + hashLattice(ix + 1, iy + 1, iz) * fx;
    const x01 = hashLattice(ix, iy, iz + 1) * (1 - fx) + hashLattice(ix + 1, iy, iz + 1) * fx;
    const x11 = hashLattice(ix, iy + 1, iz + 1) * (1 - fx) + hashLattice(ix + 1, iy + 1, iz + 1) * fx;
    const y0 = x00 * (1 - fy) + x10 * fy;
    const y1 = x01 * (1 - fy) + x11 * fy;
    return y0 * (1 - fz) + y1 * fz;
  }

  function fractalNoise(normal, frequency, octaves, lacunarity = 2, gain = 0.5, offsets = [0, 0, 0]) {
    let amplitude = 1, total = 0, weight = 0, scale = frequency;
    for (let octave = 0; octave < octaves; octave++) {
      const sample = valueNoise3D(
        normal.x * scale + offsets[0] + octave * 17.13,
        normal.y * scale + offsets[1] + octave * 31.71,
        normal.z * scale + offsets[2] + octave * 11.37
      );
      total += sample * amplitude;
      weight += amplitude;
      amplitude *= gain;
      scale *= lacunarity;
    }
    return weight > 0 ? total / weight : 0.5;
  }

  function hashTerrainSeed(seed) {
    // World seeds commonly begin with labels such as WLD- or SYS-. Parsing
    // their first eight characters as hexadecimal collapses every such seed
    // to zero, making separate worlds share identical terrain. Hash the full
    // seed string so every persisted world gets a stable, distinct field.
    let hash = 2166136261;
    for (let index = 0; index < seed.length; index++) {
      hash ^= seed.charCodeAt(index);
      hash = Math.imul(hash, 16777619);
    }
    return hash >>> 0;
  }

  function initializeTerrain() {
    const seed = String(planetaryTerrain?.world?.terrain_seed || planetaryTerrain?.world?.seed || surfaceSeed);
    terrainSeedNumber = hashTerrainSeed(seed);
    terrainParameters = planetaryTerrain?.generator?.parameters || {};
    terrainModifications = Array.isArray(planetaryTerrain?.modifications) ? planetaryTerrain.modifications : [];
  }

  function surfaceField(normal) {
    const continentalFrequency = Math.min(Number(terrainParameters.continental_frequency) || 1.6, 1.8);
    const regionalFrequency = Math.min(Number(terrainParameters.regional_frequency) || 3.0, 3.2);
    const mountainFrequency = Math.min(Number(terrainParameters.mountain_frequency) || 5.5, 6.0);
    const detailFrequency = Math.min(Number(terrainParameters.detail_frequency) || 12, 13);
    const warpStrength = clamp(Number(terrainParameters.domain_warp_strength) || 0.22, 0, 0.8);
    // One smooth lattice sample per warp axis is sufficient here; the later
    // continental/regional fields provide the multi-octave structure.
    const warpX = valueNoise3D(normal.x * 1.65 + 13.1, normal.y * 1.65 + 2.7, normal.z * 1.65 + 9.4) - 0.5;
    const warpY = valueNoise3D(normal.x * 1.65 + 4.2, normal.y * 1.65 + 17.8, normal.z * 1.65 + 6.3) - 0.5;
    const warpZ = valueNoise3D(normal.x * 1.65 + 8.8, normal.y * 1.65 + 5.4, normal.z * 1.65 + 21.6) - 0.5;
    const warped = new PlanetVector3(
      normal.x + warpX * warpStrength,
      normal.y + warpY * warpStrength,
      normal.z + warpZ * warpStrength
    ).normalize();
    const continental = fractalNoise(warped, continentalFrequency, 4, 2.05, 0.52, [2.3, 7.1, 11.9]);
    const regional = fractalNoise(warped, regionalFrequency, 4, 2.0, 0.5, [19.2, 3.8, 14.1]);
    const detail = fractalNoise(warped, detailFrequency, 3, 2.1, 0.48, [5.7, 23.4, 1.6]);
    const ridgeNoise = fractalNoise(warped, mountainFrequency, 4, 2.0, 0.52, [31.1, 12.4, 4.8]);
    const ridged = 1 - Math.abs(ridgeNoise * 2 - 1);
    const combined = continental * 0.68 + regional * 0.19 + detail * 0.055 + ridged * 0.075;
    // The blended value-noise field clusters near its midpoint. Expand that
    // distribution so hydrographics thresholds produce coherent land/ocean
    // proportions and enough upper-tail range for hills and mountain belts.
    return { field: clamp(0.5 + (combined - 0.5) * 3.0, 0, 1), regional, ridge: ridged };
  }

  function modificationElevation(normal) {
    if (!terrainModifications.length) return 0;
    const latitude = Math.asin(clamp(normal.y, -1, 1));
    const longitude = Math.atan2(normal.z, normal.x);
    let elevation = 0;
    for (const feature of terrainModifications) {
      if (!feature || typeof feature !== 'object') continue;
      const featureLat = Number(feature.latitude) * Math.PI / 180;
      const featureLon = Number(feature.longitude) * Math.PI / 180;
      const radiusKm = Number(feature.radius_km);
      if (!Number.isFinite(featureLat) || !Number.isFinite(featureLon) || !Number.isFinite(radiusKm) || radiusKm <= 0) continue;
      const cosine = clamp(Math.sin(latitude) * Math.sin(featureLat) + Math.cos(latitude) * Math.cos(featureLat) * Math.cos(longitude - featureLon), -1, 1);
      const distanceKm = Math.acos(cosine) * planetRadius;
      const normalized = distanceKm / radiusKm;
      if (normalized > 2.5) continue;
      const gaussian = Math.exp(-0.5 * normalized * normalized);
      const type = String(feature.type || 'elevation_stamp').toLowerCase();
      const height = Number(feature.height_km) || 0;
      const depth = Number(feature.depth_km) || 0;
      if (type === 'meteor_crater') {
        const craterBowl = -Math.abs(depth || Math.abs(height) * 0.55) * Math.exp(-4.5 * normalized * normalized);
        const rim = Math.abs(height) * Math.exp(-Math.pow((normalized - 0.82) / 0.16, 2));
        elevation += craterBowl + rim;
      } else if (type === 'volcano') {
        const cone = Math.abs(height || 2) * gaussian;
        const crater = depth > 0 ? -depth * Math.exp(-Math.pow(normalized / 0.2, 2)) : 0;
        elevation += cone + crater;
      } else {
        elevation += height * gaussian;
      }
    }
    return elevation;
  }

  function spawnIslandProgressAtNormal(normal) {
    const spawnLand = terrainParameters.spawn_land;
    if (!spawnLand || !Number.isFinite(Number(spawnLand.latitude)) || !Number.isFinite(Number(spawnLand.longitude)) || !Number.isFinite(Number(spawnLand.radius_km)) || Number(spawnLand.radius_km) <= 0) return 0;
    const center = normalFromCoordinates(Number(spawnLand.latitude), Number(spawnLand.longitude));
    const angularDistance = Math.acos(clamp(PlanetVector3.Dot(normal, center), -1, 1));
    return clamp(1 - (angularDistance * planetRadius) / Number(spawnLand.radius_km), 0, 1);
  }

  // Use one shared land mask for analytic collision and clipped Babylon mesh
  // geometry. Previously a hydrographics-9 world could select a tiny coastal
  // spawn using the analytic sampler while the rendered patch still clipped
  // every triangle against the unmodified ocean field. The result was a flat
  // or missing playable land surface even though a dry spawn had been found.
  function effectiveSurfaceField(normal, rawField) {
    const hydrographicsFraction = clamp(Number(terrainParameters.hydrographics_fraction ?? hydrographics), 0, 1);
    if (hydrographicsFraction < 0.9) return rawField;
    const progress = spawnIslandProgressAtNormal(normal);
    if (progress <= 0) return rawField;
    if (hydrographicsFraction >= 1) return 1;
    const normalizedLandFloor = 0.04 + 0.58 * progress;
    return Math.max(rawField, hydrographicsFraction + (1 - hydrographicsFraction) * normalizedLandFloor);
  }

  function surfaceAtNormal(normal, includeLocalRelief = true, localReliefWeight = 1) {
    const fieldData = surfaceField(normal);
    const hydrographicsFraction = clamp(Number(terrainParameters.hydrographics_fraction ?? hydrographics), 0, 1);
    const spawnIslandProgress = spawnIslandProgressAtNormal(normal);
    const field = effectiveSurfaceField(normal, fieldData.field);
    const water = hydrographicsFraction >= 1 ? spawnIslandProgress <= 0 : (hydrographicsFraction <= 0 ? false : field < hydrographicsFraction);
    let normalizedLand = clamp((field - hydrographicsFraction) / Math.max(0.001, 1 - hydrographicsFraction), 0, 1);
    if (spawnIslandProgress > 0) {
      const spawnLandFloor = hydrographicsFraction >= 1 ? spawnIslandProgress : (0.04 + 0.58 * spawnIslandProgress);
      normalizedLand = Math.max(normalizedLand, spawnLandFloor);
    }
    // Keep generated relief in plausible, traversable ranges. Older generator
    // parameters could produce tens of kilometres of relief and sharp class
    // boundaries, which the coarse local mesh rendered as near-vertical spikes.
    const elevationScale = clamp(Number(terrainParameters.elevation_scale_km) || 12, 4, 18) * (hydrographicsFraction >= 0.9 && spawnIslandProgress > 0 ? 0.75 : 1);
    const oceanDepthScale = clamp(Number(terrainParameters.ocean_depth_scale_km) || 8, 1, 20);
    const mountainThreshold = clamp(Number(terrainParameters.mountain_threshold) || 0.82, 0.58, 0.90);
    const regional = fieldData.regional;
    const ridge = fieldData.ridge;
    // High-hydrographics starter islands often have a deliberately narrow
    // normalized land range. A strict 0.82 mountain threshold therefore made
    // their entire playable surface classify as plains/hills. Let strong ridge
    // systems form mountain belts on substantial dry land without changing
    // the shoreline or the planet-wide water fraction.
    const mountainPotential = smooth(clamp((normalizedLand - 0.38) / 0.28, 0, 1))
      * smooth(clamp((ridge - 0.30) / 0.55, 0, 1));
    const hillThreshold = Math.max(Number(terrainParameters.hill_threshold) || 0.58, 0.56);
    let terrain = water ? 'water' : ((normalizedLand > mountainThreshold && ridge > (surfaceAtmosphereCode >= 10 ? 0.38 : 0.52)) || mountainPotential > 0.34 ? 'mountains' : (normalizedLand > hillThreshold ? 'hills' : 'plains'));
    // Elevation transitions are blended rather than switching abruptly at
    // the hill/mountain classification thresholds. This prevents adjacent
    // samples from becoming vertical walls when the rendered mesh interpolates
    // between its fixed grid vertices.
    const plainsElevation = elevationScale * (0.0015 + regional * 0.010);
    const hillElevation = elevationScale * (0.025 + regional * 0.105);
    // Do not let the high-hydrographics starter-island floor push every
    // nearby sample into the global elevation ceiling. The previous formula
    // combined a 48 km authored scale, a 2.5x authored exaggeration and a
    // large additive mountain term; after runtime clamps this produced a
    // broad 12 km mesa (the exact same elevation at every local vertex).
    // Keep the mountain field continuous and reserve the upper range for
    // actual ridge peaks instead of clipping an entire landmass to 12 km.
    const mountainElevation = elevationScale * (0.10 + normalizedLand * 0.24) * (0.68 + ridge * 0.32)
      + mountainPotential * (0.45 + ridge * 1.10);
    const hillBlend = smooth(clamp((normalizedLand - hillThreshold) / 0.18, 0, 1));
    const mountainBlend = Math.max(
      smooth(clamp((normalizedLand - mountainThreshold) / 0.14, 0, 1)),
      mountainPotential * 0.82
    );
    const oceanDepthFraction = clamp((hydrographicsFraction - field) / Math.max(0.001, hydrographicsFraction), 0, 1);
    let elevation = water
      ? -oceanDepthScale * smooth(oceanDepthFraction)
      : (plainsElevation * (1 - hillBlend) + hillElevation * hillBlend);
    if (!water) elevation = elevation * (1 - mountainBlend) + mountainElevation * mountainBlend;
    // Coastal blending begins at sea level and broadens the beach/lowland
    // transition without changing the deterministic shoreline field.
    const coastalProgress = clamp(normalizedLand / 0.42, 0, 1);
    const coastalFade = water ? 0 : smooth(coastalProgress);
    elevation = water ? elevation : elevation * coastalFade;

    // Planet-scale sphere vertices are too widely spaced for first-person
    // terrain detail. Add deterministic kilometer-scale relief to sampled
    // surface positions; the close-range patch below renders these samples.
    if (includeLocalRelief && !water) {
      // Four deterministic scales put visible relief inside the camera-sized
      // local patch. The patch width is derived from the planetary horizon and
      // is normally tens of kilometres, not hundreds; these frequencies keep
      // relief continuous at the same samples used by collision and placement.
      const broadDetail = valueNoise3D(normal.x * 150 + 41.7, normal.y * 150 + 8.2, normal.z * 150 + 17.9) - 0.5;
      const regionalDetail = valueNoise3D(normal.x * 330 + 7.4, normal.y * 330 + 53.1, normal.z * 330 + 29.6) - 0.5;
      const fineDetail = valueNoise3D(normal.x * 700 + 18.6, normal.y * 700 + 4.7, normal.z * 700 + 61.2) - 0.5;
      const microDetail = valueNoise3D(normal.x * 1250 + 32.8, normal.y * 1250 + 16.4, normal.z * 1250 + 73.5) - 0.5;
      // Plains retain gentle undulation; hills receive clearly visible rolling
      // rises and shallow valleys; mountain belts gain stronger but still
      // continuous ridges. Centering the field around zero is important: the
      // previous positive-only landform lifted every sample and produced a
      // plateau rather than alternating rises and depressions.
      const detailStrength = terrain === 'mountains' ? 3.0 : (terrain === 'hills' ? 2.1 : 1.15);
      const atmosphereReliefMultiplier = surfaceAtmosphereCode >= 10 && terrain === 'mountains' ? 1.25 : 1.0;
      const coastalDetailDamping = smooth(clamp(normalizedLand / 0.50, 0, 1)) * atmosphereReliefMultiplier;
      const landform = broadDetail * 3.2 + regionalDetail * 2.1 + fineDetail * 0.85 + microDetail * 0.30;
      elevation += landform * detailStrength * clamp(localReliefWeight, 0, 1) * coastalFade * coastalDetailDamping;
    }
    // Elevation and close-range landforms share the same bounded kilometre
    // datum. Mountain belts are intentionally more pronounced on the narrow
    // starter island so the playable area is not a featureless low plateau.
    const reliefExaggeration = clamp(Number(terrainParameters.relief_exaggeration) || 1.5, 1.0, 2.0);
    // Relief exaggeration is a landform presentation control, not a bathymetry
    // control. Bound generated elevation before adding authored modifications;
    // player-created terrain features retain their stored dimensions.
    if (!water) elevation = clamp(elevation * reliefExaggeration, -0.35, 12.0);
    elevation += modificationElevation(normal);
    let color;
    if (water) {
      const depth = clamp((hydrographicsFraction - field) / Math.max(0.001, hydrographicsFraction), 0, 1);
      const shallow = [0.035, 0.42, 0.43];
      const deep = [0.012, 0.055, 0.19];
      color = shallow.map((value, index) => value * (1 - depth) + deep[index] * depth);
    } else if (surfaceAtmosphereCode >= 10) {
      // Exotic-atmosphere worlds use mineral/volcanic surface coloration rather
      // than Earth-like greens. Water remains controlled independently by UWP.
      if (terrain === 'mountains') color = [.39, .27, .34];
      else if (terrain === 'hills') color = [.43, .34, .31];
      else if (normalizedLand < .13) color = [.57, .43, .32];
      else color = [.34, .31, .39];
    } else if (terrain === 'mountains') {
      color = [.48, .46, .42];
    } else if (terrain === 'hills') {
      color = [.31, .39, .25];
    } else if (normalizedLand < .13) {
      color = [.66, .56, .37];
    } else {
      color = [.38, .49, .30];
    }
    // Stable, world-space surface breakup adds visual texture without extra
    // geometry or image assets. The same coordinates always produce the same
    // coloration, including after a terrain patch is rebuilt.
    const textureNoise = valueNoise3D(normal.x * 360 + 71.3, normal.y * 360 + 19.7, normal.z * 360 + 43.1) - 0.5;
    const facetNoise = valueNoise3D(normal.x * 920 + 11.9, normal.y * 920 + 83.2, normal.z * 920 + 5.6) - 0.5;
    const textureStrength = water ? 0.055 : (terrain === 'mountains' ? 0.105 : 0.075);
    color = color.map((channel, index) => clamp(channel + textureNoise * textureStrength + facetNoise * textureStrength * 0.45, 0, 1));
    return { elevation, water, terrain, color, field };
  }

  async function load(boot) {
    const params = new URLSearchParams({
      universe_id: String(boot.universeId || ''),
      system_id: String(boot.system?.id || ''),
      world_id: String(boot.world?.id || '')
    });
    const apiRoot = String(boot.apiRoot || '').replace(/\/$/, '');
    const geographyEndpoint = `${apiRoot}/api/world-geography.php?${params.toString()}`;
    const terrainEndpoint = `${apiRoot}/api/world-terrain.php?${params.toString()}`;
    async function readPayload(endpoint, label) {
      const response = await fetch(endpoint, { credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(20000) });
      const raw = await response.text();
      let payload;
      try { payload = JSON.parse(raw); } catch { throw new Error(`${label} API returned invalid JSON (HTTP ${response.status}).`); }
      if (!response.ok || payload.ok !== true) throw new Error(payload.error?.message || payload.error?.code || `${label} could not be loaded (HTTP ${response.status}).`);
      return payload;
    }
    const expectedWorldId = String(boot.world?.id || '');
    const expectedWorldSeed = String(boot.world?.seed || '');
    if (!expectedWorldId || !expectedWorldSeed) throw new Error('Selected world identity is incomplete; terrain loading was stopped before rendering.');
    const geographyPayload = await readPayload(geographyEndpoint, 'Planetary geography');
    const geography = geographyPayload.geography;
    const geographyWorldId = String(geography?.world?.id || '');
    const geographyWorldSeed = String(geography?.world?.seed || '');
    if (geographyWorldId && geographyWorldId !== expectedWorldId) {
      throw new Error(`World identity mismatch: page selected ${expectedWorldId}, but saved geography belongs to ${geographyWorldId}. No world data was changed.`);
    }
    if (geographyWorldSeed && geographyWorldSeed !== expectedWorldSeed) {
      throw new Error(`World seed mismatch for ${expectedWorldId}: saved geography does not belong to the selected world. No world data was changed.`);
    }
    if (!geography?.map?.hexes?.length) throw new Error('The saved planetary geography contains no usable legacy reference hexes.');
    const terrainPayload = await readPayload(terrainEndpoint, 'Planetary terrain');
    const terrainDefinition = terrainPayload.terrain;
    const terrainWorldId = String(terrainDefinition?.world?.id || '');
    const terrainWorldSeed = String(terrainDefinition?.world?.seed || '');
    if (terrainWorldId && terrainWorldId !== expectedWorldId) {
      throw new Error(`World identity mismatch: page selected ${expectedWorldId}, but saved terrain belongs to ${terrainWorldId}. No world data was changed.`);
    }
    if (terrainWorldSeed && terrainWorldSeed !== expectedWorldSeed) {
      throw new Error(`World seed mismatch for ${expectedWorldId}: saved terrain does not belong to the selected world. No world data was changed.`);
    }
    if (!terrainDefinition?.generator?.parameters || !Array.isArray(terrainDefinition.modifications)) {
      throw new Error('The saved planetary terrain definition is incomplete or unsupported.');
    }
    console.info('CORE planetary world identity verified.', {
      universeId: String(boot.universeId || ''),
      systemId: String(boot.system?.id || ''),
      selectedWorldId: expectedWorldId,
      selectedWorldName: String(boot.world?.name || ''),
      geographyWorldId: geographyWorldId || expectedWorldId,
      terrainWorldId: terrainWorldId || expectedWorldId,
      worldSeedFingerprint: expectedWorldSeed.slice(0, 12)
    });
    const hexes = geography.map.hexes.filter(hex => Number.isFinite(Number(hex.q)) && Number.isFinite(Number(hex.r)));
    if (!hexes.length) throw new Error('The saved planetary geography contains no usable legacy reference hexes.');
    const byId = new Map(hexes.map(hex => [String(hex.id), hex]));
    const preferredId = geography.locations?.population_centers?.find(site => site.type === 'primary')?.hex_id
      || geography.locations?.spaceports?.[0]?.hex_id;
    spawnHex = byId.get(String(preferredId || '')) || hexes[0];
    planetaryGeography = {
      ...geography,
      world: { ...(geography.world || {}), id: expectedWorldId, name: String(boot.world?.name || geography.world?.name || ''), seed: expectedWorldSeed },
      map: { ...geography.map, hexes },
      hexById: byId
    };
    planetaryTerrain = terrainDefinition;
    planetaryClimate = terrainPayload.climate || null;
    surfaceSeed = String(geography.world?.seed || boot.world?.seed || boot.world?.id || 'CORE');
    const uwp = String(geography.world?.uwp || boot.world?.uwp || '').toUpperCase();
    const uwpAtmosphere = /^[0-9A-F]$/.test(uwp[2] || '') ? parseInt(uwp[2], 16) : null;
    const uwpHydrographics = /^[0-9A-F]$/.test(uwp[3] || '') ? parseInt(uwp[3], 16) : null;
    const atmosphereCode = Number(uwpAtmosphere ?? geography.world?.atmosphere_code ?? geography.world?.atmosphere ?? boot.world?.atmosphere ?? 0);
    surfaceAtmosphereCode = Number.isFinite(atmosphereCode) ? atmosphereCode : 0;
    hydrographics = clamp(Number(uwpHydrographics ?? geography.world?.hydrographics ?? boot.world?.hydrographics ?? 0), 0, 10) / 10;
    // Vacuum cannot support exposed liquid water. Enforce the UWP rule at
    // runtime too, so legacy saved geography/terrain cannot render oceans.
    if (atmosphereCode === 0) hydrographics = 0;
    const storedRadius = Number(geography.planet?.radius_km);
    const size = Number(geography.world?.size ?? boot.world?.size ?? 8);
    planetRadius = Number.isFinite(storedRadius) && storedRadius > 0 ? storedRadius : Math.max(80, size * 800);
    // Camera distances in world.js are expressed in kilometres. The maximum
    // third-person camera radius is 0.024 km (24 metres), not 24 km. The old
    // horizon assumption therefore made a 420 km world build a roughly
    // 900 km-wide local patch: 512 segments across that area meant terrain
    // vertices about 1.76 km apart. That is far too coarse for metre-scale
    // character movement, ground contact, rocks, and vegetation placement.
    // Size the patch from the actual camera radius and retain a 4 km margin
    // beyond the geometric horizon so the patch edge remains outside view.
    const maximumThirdPersonCameraRadiusKm = 0.024;
    const expectedHorizonKm = Math.sqrt(
      Math.pow(planetRadius + maximumThirdPersonCameraRadiusKm, 2) - Math.pow(planetRadius, 2)
    );
    const terrainEdgeMarginKm = 4;
    localPatchSizeKm = Math.max(12,
      Math.ceil((2 * (expectedHorizonKm + terrainEdgeMarginKm)) / 2) * 2
    );
    initializeTerrain();
    if (atmosphereCode === 0) {
      terrainParameters = { ...terrainParameters, hydrographics_fraction: 0, surface_water_allowed: false, spawn_land: null };
      planetaryTerrain = {
        ...planetaryTerrain,
        generator: { ...planetaryTerrain.generator, parameters: terrainParameters }
      };
    }
    const primarySite = geography.locations?.population_centers?.find(site => site.type === 'primary')
      || geography.locations?.spaceports?.[0] || null;
    const primaryHex = primarySite?.hex_id ? byId.get(String(primarySite.hex_id)) : null;
    const columns = Number(geography.map.columns || 20);
    const rows = Number(geography.map.rows || 16);
    const generatedSpawnLand = terrainParameters.spawn_land;
    const preferredLatitude = Number.isFinite(Number(generatedSpawnLand?.latitude))
      ? Number(generatedSpawnLand.latitude)
      : (primaryHex ? 90 - ((Number(primaryHex.r) + 0.5) / rows) * 180 : 0);
    const preferredLongitude = Number.isFinite(Number(generatedSpawnLand?.longitude))
      ? Number(generatedSpawnLand.longitude)
      : (primaryHex ? ((Number(primaryHex.q) + 0.5) / columns) * 360 - 180 : 0);
    // High-hydrographics worlds still need a meaningful playable landmass.
    // The old code only created a starter island at 100% hydrographics; at 90%
    // the spawn search could settle on a few metres of marginal coastline,
    // while the rendered mesh clipped that area back into the ocean. Derive a
    // deterministic 420 km starter island from the primary settlement for
    // hydrographics 9, without writing or migrating any persistent world data.
    const hydrographicsFraction = clamp(Number(terrainParameters.hydrographics_fraction ?? hydrographics), 0, 1);
    if (hydrographicsFraction >= 0.9 && !terrainParameters.spawn_land) {
      terrainParameters = {
        ...terrainParameters,
        spawn_land: {
          model: 'derived_high_hydrographics_starter_island',
          latitude: Number(preferredLatitude.toFixed(4)),
          longitude: Number(preferredLongitude.toFixed(4)),
          radius_km: 420
        }
      };
      // Keep the in-memory diagnostic view aligned with the derived runtime
      // parameters. This is not persisted and does not alter world records.
      planetaryTerrain = {
        ...planetaryTerrain,
        generator: { ...planetaryTerrain.generator, parameters: terrainParameters }
      };
      console.info('CORE high-hydrographics starter island derived.', {
        worldId: String(planetaryGeography?.world?.id || planetaryTerrain?.world?.id || ''),
        latitude: terrainParameters.spawn_land.latitude,
        longitude: terrainParameters.spawn_land.longitude,
        radiusKm: terrainParameters.spawn_land.radius_km
      });
    }
    spawnNormal = findDrySpawnNormal(preferredLatitude, preferredLongitude);
    // Multiplayer coordinates are a local map chart centered on this world's
    // deterministic spawn, not on the planet's arbitrary +X axis. Every client
    // loading the same world derives the same east/north basis.
    spawnEast = getEastTangent(spawnNormal);
    spawnNorth = getNorthTangent(spawnNormal);
    return planetaryGeography;
  }

  function normalFromCoordinates(latitude, longitude) {
    const lat = Number(latitude) * Math.PI / 180;
    const lon = Number(longitude) * Math.PI / 180;
    return new PlanetVector3(Math.cos(lat) * Math.cos(lon), Math.sin(lat), Math.cos(lat) * Math.sin(lon)).normalize();
  }

  function findDrySpawnNormal(latitude, longitude) {
    const isDry = normal => {
      const sample = surfaceAtNormal(normal, true);
      return !sample.water && sample.elevation > 0;
    };
    const preferred = normalFromCoordinates(latitude, longitude);
    if (isDry(preferred)) return preferred;
    // Search outward from the primary settlement/spaceport rather than using
    // the old fixed equatorial point. A candidate is accepted only when the
    // actual deterministic terrain field reports positive dry-land elevation.
    for (let radius = 2; radius <= 180; radius += 2) {
      for (let bearing = 0; bearing < 360; bearing += 15) {
        const angle = bearing * Math.PI / 180;
        const lat = clamp(latitude + Math.cos(angle) * radius, -89.5, 89.5);
        const lon = ((longitude + Math.sin(angle) * radius / Math.max(0.15, Math.cos(latitude * Math.PI / 180)) + 540) % 360) - 180;
        const candidate = normalFromCoordinates(lat, lon);
        if (isDry(candidate)) return candidate;
      }
    }
    // Final deterministic global scan handles geography/terrain fields whose
    // legacy settlement locations do not align with the current terrain seed.
    for (let lat = -85; lat <= 85; lat += 5) {
      for (let lon = -180; lon < 180; lon += 5) {
        const candidate = normalFromCoordinates(lat, lon);
        if (isDry(candidate)) return candidate;
      }
    }
    throw new Error('This world has no generated dry-land location for a surface character spawn.');
  }

  function normalFromPosition(position) {
    const normal = new PlanetVector3(position.x, position.y, position.z);
    if (normal.lengthSquared() < .000001) return PLANET_AXIS_Y.clone();
    return normal.normalize();
  }

  function sampleHeight(x, z) {
    const y = Math.sqrt(Math.max(0, planetRadius * planetRadius - x * x - z * z));
    const normal = new PlanetVector3(x, y, z).normalize();
    return planetRadius + surfaceAtNormal(normal).elevation + SURFACE_SUPPORT_OFFSET_KM;
  }

  function fromLocalCoordinates(x, z) {
    const eastKm = Number(x) || 0;
    const northKm = Number(z) || 0;
    const distance = Math.hypot(eastKm, northKm);
    const angle = distance / planetRadius;
    const tangent = distance > .000001
      ? spawnEast.scale(eastKm / distance).add(spawnNorth.scale(northKm / distance))
      : PlanetVector3.Zero();
    const radial = spawnNormal.scale(Math.cos(angle)).add(tangent.scale(Math.sin(angle))).normalize();
    return radial.scale(planetRadius + surfaceAtNormal(radial).elevation + SURFACE_SUPPORT_OFFSET_KM);
  }

  // Resolve the player against the actual triangulated local land mesh.
  // The analytic field is continuous, while the visible terrain is a fixed
  // triangle mesh; sample that mesh so movement and diagnostics agree with
  // what the Three.js renderer actually draws.
  function sampleRenderedGround(position) {
    if (!position || !localPatchScene || !localPatchMesh) return null;
    const normal = normalFromPosition(position);
    if (planetaryThree) {
      const geometry = localPatchMesh.geometry;
      if (!localPatchMesh.visible || !geometry?.getAttribute?.('position')?.count) return null;
      const THREE = planetaryThree;
      localPatchMesh.updateMatrixWorld(true);
      const origin = new THREE.Vector3(normal.x, normal.y, normal.z).multiplyScalar(planetRadius + 30);
      const direction = new THREE.Vector3(-normal.x, -normal.y, -normal.z);
      const raycaster = new THREE.Raycaster(origin, direction, 0, 60);
      const hit = raycaster.intersectObject(localPatchMesh, false)[0];
      return hit?.point?.clone?.() || null;
    }
    if (!localPatchMesh.isVisible || !localPatchMesh.isEnabled() || !localPatchMesh.isPickable) return null;
    const ray = new BABYLON.Ray(
      new BABYLON.Vector3(normal.x * (planetRadius + 30), normal.y * (planetRadius + 30), normal.z * (planetRadius + 30)),
      new BABYLON.Vector3(-normal.x, -normal.y, -normal.z), 60
    );
    const hit = localPatchScene.pickWithRay(ray, mesh => mesh === localPatchMesh, false);
    return hit?.hit && hit.pickedPoint ? hit.pickedPoint.clone() : null;
  }

  function getTerrainDiagnostics(position = null) {
    const probePosition = position || spawnNormal.scale(planetRadius + surfaceAtNormal(spawnNormal, true).elevation + SURFACE_SUPPORT_OFFSET_KM);
    const normal = normalFromPosition(probePosition);
    const analytic = surfaceAtNormal(normal, true);
    const renderedHit = sampleRenderedGround(probePosition);
    const analyticRadius = planetRadius + analytic.elevation + 0.025;
    const renderedRadius = renderedHit ? renderedHit.length() : null;
    let renderedFaceId = null;
    let localMeshVertices = 0;
    let localMeshTriangles = 0;
    let localMeshBounds = null;
    let localMeshReady = false;
    if (planetaryThree && localPatchMesh) {
      const geometry = localPatchMesh.geometry;
      const positions = geometry?.getAttribute?.('position');
      const indices = geometry?.index;
      localMeshVertices = positions?.count || 0;
      localMeshTriangles = (indices?.count || 0) / 3;
      localMeshReady = Boolean(localPatchCenter && localPatchMesh.visible && localMeshVertices > 0 && localMeshTriangles > 0);
      if (geometry && !geometry.boundingBox) geometry.computeBoundingBox();
      const bounds = geometry?.boundingBox;
      if (bounds) localMeshBounds = { minimum: bounds.min.toArray(), maximum: bounds.max.toArray() };
      if (renderedHit) {
        const THREE = planetaryThree;
        const origin = new THREE.Vector3(normal.x, normal.y, normal.z).multiplyScalar(planetRadius + 30);
        const raycaster = new THREE.Raycaster(origin, new THREE.Vector3(-normal.x, -normal.y, -normal.z), 0, 60);
        const hit = raycaster.intersectObject(localPatchMesh, false)[0];
        renderedFaceId = Number.isInteger(hit?.faceIndex) ? hit.faceIndex : null;
      }
    } else if (localPatchMesh) {
      const bounds = localPatchMesh.getBoundingInfo?.()?.boundingBox || null;
      localMeshReady = Boolean(localPatchCenter && localPatchMesh.isEnabled() && localPatchMesh.isVisible);
      localMeshVertices = localPatchMesh.getTotalVertices?.() || 0;
      localMeshTriangles = (localPatchMesh.getIndices?.()?.length || 0) / 3;
      localMeshBounds = bounds ? { minimum: bounds.minimumWorld.asArray(), maximum: bounds.maximumWorld.asArray() } : null;
    }
    return {
      worldId: String(planetaryGeography?.world?.id || planetaryTerrain?.world?.id || ''),
      renderer: planetaryThree ? 'three.js' : 'babylon.js',
      localMeshReady,
      localMeshPickable: planetaryThree ? Boolean(localPatchMesh?.visible) : Boolean(localPatchMesh?.isPickable),
      localMeshVertices,
      localMeshTriangles,
      localMeshBounds,
      terrainClass: analytic.terrain,
      water: analytic.water,
      analyticElevationMeters: Math.round(analytic.elevation * 1000),
      analyticSupportRadiusKm: analyticRadius,
      renderedSurfaceRadiusKm: renderedRadius,
      analyticVsRenderedMeters: renderedRadius === null ? null : Math.round((renderedRadius - analyticRadius) * 1000),
      avatarRadialRadiusKm: probePosition.length(),
      avatarClearanceAboveRenderedMeters: renderedRadius === null ? null : Math.round((probePosition.length() - renderedRadius) * 1000),
      mapSamplerColor: analytic.color.map(value => Number(value.toFixed(4))),
      renderedMeshColor: null,
      renderedFaceId
    };
  }

  function getRenderedSurfacePosition(position) {
    const rendered = sampleRenderedGround(position);
    if (rendered) return rendered;
    const normal = normalFromPosition(position);
    const sample = surfaceAtNormal(normal, true);
    return normal.scale(planetRadius + sample.elevation + SURFACE_SUPPORT_OFFSET_KM);
  }

  function toLocalCoordinates(position) {
    const normal = normalFromPosition(position);
    const cosine = clamp(PlanetVector3.Dot(spawnNormal, normal), -1, 1);
    const angle = Math.acos(cosine);
    const tangent = normal.subtract(spawnNormal.scale(cosine));
    const tangentLength = tangent.length();
    if (tangentLength < 0.000001) return { x: 0, z: 0 };
    const distance = angle * planetRadius;
    const scale = distance / tangentLength;
    return {
      x: PlanetVector3.Dot(tangent, spawnEast) * scale,
      z: PlanetVector3.Dot(tangent, spawnNorth) * scale
    };
  }

  function getSurfacePosition(position) {
    const normal = normalFromPosition(position);
    const coordinates = getCoordinates(normal);
    const dryNormal = findDrySpawnNormal(coordinates.latitude, coordinates.longitude);
    const dryPosition = dryNormal.scale(planetRadius + surfaceAtNormal(dryNormal, true).elevation + SURFACE_SUPPORT_OFFSET_KM);
    return sampleRenderedGround(dryPosition) || dryPosition;
  }

  function moveOnSurface(position, direction, distance, matchRenderedMesh = false) {
    const radial = normalFromPosition(position);
    const tangent = direction.clone().subtract(radial.scale(PlanetVector3.Dot(direction, radial)));
    if (tangent.lengthSquared() < .000001 || distance <= 0) return position.clone();
    tangent.normalize();
    const angle = distance / planetRadius;
    const moved = radial.scale(Math.cos(angle)).add(tangent.scale(Math.sin(angle))).normalize();
    // Collision support is sampled from the same continuous height field on
    // both land and ocean. In water this is the procedural seabed, not the flat
    // water plane, so the avatar cannot travel beneath the coastal ground.
    // The small matching offset keeps the player root aligned with the visible
    // local land patch, whose vertices use the same 0.025 km support datum.
    const ground = surfaceAtNormal(moved, true);
    const analyticPosition = moved.scale(planetRadius + ground.elevation + SURFACE_SUPPORT_OFFSET_KM);
    return matchRenderedMesh ? (sampleRenderedGround(analyticPosition) || analyticPosition) : analyticPosition;
  }

  function getSurfaceNormal(position) { return normalFromPosition(position); }

  // Positive east is the derivative of the spherical coordinate frame with
  // respect to longitude. This avoids relying on an implicit cross-product
  // convention at spawn and keeps travel aligned with the displayed longitude.
  function getEastTangent(position) {
    const normal = normalFromPosition(position);
    let east = new PlanetVector3(-normal.z, 0, normal.x);
    if (east.lengthSquared() < .000001) east = PLANET_AXIS_Z.clone();
    return east.normalize();
  }

  // North is the increasing-latitude tangent. Together these two unit vectors
  // convert a world-space tangent into the server's local map axes: X=east, Z=north.
  function getNorthTangent(position) {
    const normal = normalFromPosition(position);
    const east = getEastTangent(position);
    return PlanetVector3.Cross(east, normal).normalize();
  }

  function getLocalMovementComponents(position, direction) {
    // The server integrates movement in the fixed spawn-centered map chart.
    // Projecting onto the character's current east/north tangents is incorrect
    // away from the chart origin: those values are not derivatives of the
    // chart's X/Z coordinates and can send the avatar to a different region.
    // Estimate the chart derivative from a short, deterministic surface step.
    const origin = toLocalCoordinates(position);
    const probe = moveOnSurface(position, direction, 1);
    const next = toLocalCoordinates(probe);
    return { east: next.x - origin.x, north: next.z - origin.z };
  }

  function sampleAtCoordinates(latitude, longitude) {
    const lat = Number(latitude) * Math.PI / 180;
    const lon = Number(longitude) * Math.PI / 180;
    const normal = new PlanetVector3(Math.cos(lat) * Math.cos(lon), Math.sin(lat), Math.cos(lat) * Math.sin(lon));
    return surfaceAtNormal(normal);
  }

  function getCoordinates(position) {
    const normal = normalFromPosition(position);
    const latitude = Math.asin(clamp(normal.y, -1, 1)) * 180 / Math.PI;
    const longitude = Math.atan2(normal.z, normal.x) * 180 / Math.PI;
    return { latitude, longitude };
  }

  function getHexAt(x, z, position = null) {
    if (!planetaryGeography?.map?.hexes?.length) return spawnHex;
    // Legacy hexes remain useful as a temporary local reference overlay only.
    const coordinates = position ? getCoordinates(position) : { latitude: 90 - (z / planetRadius) * 180, longitude: (x / planetRadius) * 180 };
    const q = clamp(Math.floor((coordinates.longitude + 180) / 360 * Number(planetaryGeography.map.columns || 20)), 0, Number(planetaryGeography.map.columns || 20) - 1);
    const r = clamp(Math.floor((90 - coordinates.latitude) / 180 * Number(planetaryGeography.map.rows || 16)), 0, Number(planetaryGeography.map.rows || 16) - 1);
    return planetaryGeography.map.hexes.find(hex => Number(hex.q) === q && Number(hex.r) === r) || spawnHex;
  }

  function updateLocalPatch(position, force = false) {
    // The high-resolution terrain patch is a fixed planetary surface region,
    // anchored once at the validated spawn location. Re-centering this tangent
    // grid on the moving player changes its sampled vertices and makes hills
    // and the coastline appear to slide while moving.
    // Build it only once; movement must never alter its planetary coordinates.
    if (!localPatchMesh || !localPatchOffsets || !localPatchTriangleIndices || !position) return;
    if (localPatchCenter || localPatchBuild || localPatchBuildScheduled) return;
    const center = normalFromPosition(position);
    localPatchRequestCenter = center;
    if (localPatchBuild || localPatchBuildScheduled) return;
    localPatchBuildScheduled = true;
    requestAnimationFrame(() => {
      localPatchBuildScheduled = false;
      if (!localPatchRequestCenter || !localPatchMesh || !localPatchOffsets) return;
      const buildCenter = localPatchRequestCenter.clone();
      localPatchRequestCenter = null;
      const east = getEastTangent(buildCenter);
      const north = getNorthTangent(buildCenter);
      const vertexCount = localPatchOffsets.length / 2;
      const vertexNormals = new Float32Array(vertexCount * 3);
      const fields = new Float32Array(vertexCount);
      localPatchBuild = { center: buildCenter, east, north, vertexNormals, fields, cursor: 0 };
      const processBatch = () => {
        const build = localPatchBuild;
        if (!build || !localPatchMesh) { localPatchBuild = null; return; }
        const end = Math.min(vertexCount, build.cursor + localPatchBatchSize);
        for (let vertex = build.cursor; vertex < end; vertex++) {
          const offsetIndex = vertex * 2;
          const x = localPatchOffsets[offsetIndex], z = localPatchOffsets[offsetIndex + 1];
          const distance = Math.hypot(x, z), angle = distance / planetRadius;
          let direction = build.center;
          if (distance > 0.000001) {
            const tangent = build.east.scale(x / distance).add(build.north.scale(z / distance));
            direction = build.center.scale(Math.cos(angle)).add(tangent.scale(Math.sin(angle))).normalize();
          }
          const normalOffset = vertex * 3;
          build.vertexNormals[normalOffset] = direction.x;
          build.vertexNormals[normalOffset + 1] = direction.y;
          build.vertexNormals[normalOffset + 2] = direction.z;
          build.fields[vertex] = effectiveSurfaceField(direction, surfaceField(direction).field);
        }
        build.cursor = end;
        if (end < vertexCount) { requestAnimationFrame(processBatch); return; }

        const positions = [], colors = [];
        const waterPositions = [], waterColors = [], waterIndices = [], waterNormals = [], waterWeights = [], waterFoamWeights = [];
        let minimumLandElevationKm = Infinity;
        let maximumLandElevationKm = -Infinity;
        const waterVertexCache = new Map();
        const hydrographicsFraction = clamp(Number(terrainParameters.hydrographics_fraction ?? hydrographics), 0, 1);
        // Extend only the local water presentation a short distance over the
        // coastal land slope. This creates room for a wave-driven wash/foam
        // front to advance and recede. The collision field and land mesh still
        // use the original hydrographics boundary and are not changed.
        const shoreWashFieldBand = hydrographicsFraction > 0 && hydrographicsFraction < 1
          ? Math.min(0.065, (1 - hydrographicsFraction) * 0.22)
          : 0;
        const waterClipThreshold = Math.min(1, hydrographicsFraction + shoreWashFieldBand);
        const appendLandVertex = (normal, shoreline = false) => {
          const distance = Math.acos(clamp(PlanetVector3.Dot(build.center, normal), -1, 1)) * planetRadius;
          const edgeFade = 1 - smooth(clamp(distance / (localPatchSizeKm / 2), 0, 1));
          const surface = surfaceAtNormal(normal, true, edgeFade);
          minimumLandElevationKm = Math.min(minimumLandElevationKm, surface.elevation);
          maximumLandElevationKm = Math.max(maximumLandElevationKm, surface.elevation);
          // Do not re-classify a bisection shoreline sample to decide its
          // height: floating-point rounding can put that sample infinitesimally
          // on the water side, producing a multi-kilometre vertical land face.
          // The clipped land and water polygons must meet at this exact datum.
          const radius = planetRadius + (shoreline ? 0.025 : surface.elevation + 0.025);
          positions.push(normal.x * radius, normal.y * radius, normal.z * radius);
          colors.push(surface.color[0], surface.color[1], surface.color[2], 1);
          return positions.length / 3 - 1;
        };
        const appendWaterVertex = (normal, shoreline = false) => {
          const cacheKey = `${normal.x.toFixed(7)},${normal.y.toFixed(7)},${normal.z.toFixed(7)}`;
          const cached = waterVertexCache.get(cacheKey);
          if (cached !== undefined) return cached;
          // Match the same local-relief weight used by appendLandVertex().
          // Sampling only the coarse planetary elevation here placed the surf
          // overlay below the detailed beach mesh, where it could be hidden or
          // z-fight instead of visibly running up and down the shore.
          const distance = Math.acos(clamp(PlanetVector3.Dot(build.center, normal), -1, 1)) * planetRadius;
          const edgeFade = 1 - smooth(clamp(distance / (localPatchSizeKm / 2), 0, 1));
          const surface = surfaceAtNormal(normal, true, edgeFade);
          const landward = shoreWashFieldBand > 0 && surface.field >= hydrographicsFraction;
          const landWash = landward
            ? clamp((surface.field - hydrographicsFraction) / shoreWashFieldBand, 0, 1)
            : 0;
          const depthFraction = clamp((hydrographicsFraction - surface.field) / 0.075, 0, 1);
          const normalizedDepth = smooth(depthFraction);
          // Vertex alpha encodes signed shoreline distance: 0.5 is the coast,
          // values below it are the landward wash band, and values above it
          // are progressively deeper water. Both sides are sampled from the
          // exact same field as terrain/collision.
          const shoreCoordinate = landward
            ? 0.5 - 0.5 * landWash
            : 0.5 + 0.5 * normalizedDepth;
          // The inland part of the surf mesh drapes just above the visible
          // terrain. Its fragment alpha is driven by the incoming wave crest,
          // so it disappears on the backwash rather than leaving a blue sheet
          // permanently covering the beach.
          const radius = landward
            ? planetRadius + surface.elevation + 0.04
            : planetRadius + 0.04;
          waterPositions.push(normal.x * radius, normal.y * radius, normal.z * radius);
          waterColors.push(surface.color[0], surface.color[1], surface.color[2], shoreCoordinate);
          waterNormals.push(normal.x, normal.y, normal.z);
          waterWeights.push(normalizedDepth);
          waterFoamWeights.push(landWash);
          const vertexIndex = waterPositions.length / 3 - 1;
          waterVertexCache.set(cacheKey, vertexIndex);
          return vertexIndex;
        };
        // Keep the local ground as one uninterrupted height-displaced grid.
        // Earlier versions clipped every source triangle at the coastline and
        // rebuilt land polygons independently. That produced thousands of
        // tiny polygon boundaries and could leave visible cracks/overlaps as
        // the relief and shoreline crossed the same triangles. The seabed is
        // part of this same continuous mesh; the water surface naturally
        // covers it offshore.
        for (let vertex = 0; vertex < vertexCount; vertex++) {
          const offset = vertex * 3;
          const normal = new PlanetVector3(
            build.vertexNormals[offset],
            build.vertexNormals[offset + 1],
            build.vertexNormals[offset + 2]
          );
          const distance = Math.acos(clamp(PlanetVector3.Dot(build.center, normal), -1, 1)) * planetRadius;
          const edgeFade = 1 - smooth(clamp(distance / (localPatchSizeKm / 2), 0, 1));
          appendLandVertex(normal, false);
        }
        for (let triangleIndex = 0; triangleIndex < localPatchTriangleIndices.length; triangleIndex += 3) {
          const triangle = [];
          for (let corner = 0; corner < 3; corner++) {
            const vertex = localPatchTriangleIndices[triangleIndex + corner], offset = vertex * 3;
            triangle.push({ normal: new PlanetVector3(build.vertexNormals[offset], build.vertexNormals[offset + 1], build.vertexNormals[offset + 2]), field: build.fields[vertex] });
          }
          // Both the dry terrain and near-field surf are clipped from the same
          // fixed source triangles and deterministic field. The terrain keeps
          // the exact hydrographics boundary; the water overlay extends only
          // to waterClipThreshold, producing a small moving wash band inland.
          const clipTriangle = (keepDry, threshold = hydrographicsFraction) => {
            const polygon = [];
            for (let edge = 0; edge < 3; edge++) {
              const current = triangle[edge], next = triangle[(edge + 1) % 3];
              const currentInside = keepDry
                ? current.field >= threshold
                : current.field < threshold;
              const nextInside = keepDry
                ? next.field >= threshold
                : next.field < threshold;
              if (currentInside && nextInside) polygon.push({ normal: next.normal, shoreline: false });
              else if (currentInside && !nextInside) {
                polygon.push({ normal: waterBoundaryNormal(current.normal, next.normal, current.field, next.field, threshold), shoreline: true });
              } else if (!currentInside && nextInside) {
                polygon.push({ normal: waterBoundaryNormal(current.normal, next.normal, current.field, next.field, threshold), shoreline: true });
                polygon.push({ normal: next.normal, shoreline: false });
              }
            }
            return polygon;
          };
          // Land topology is intentionally not clipped at the shoreline:
          // all original grid vertices and triangles remain connected.
          // Water is independently clipped for its coastal wash effect.
          const waterPolygon = clipTriangle(false, waterClipThreshold);
          if (waterPolygon.length >= 3) {
            const polygonIndices = waterPolygon.map(vertex => appendWaterVertex(vertex.normal, vertex.shoreline));
            for (let corner = 1; corner < polygonIndices.length - 1; corner++) waterIndices.push(polygonIndices[0], polygonIndices[corner], polygonIndices[corner + 1]);
          }
        }
        // Validate every continuous-grid face against its own radial
        // direction. This is robust across the curved planetary patch and
        // prevents inward-facing faces from exposing the terrain interior.
        // Validate each triangle against its own radial direction and discard
        // only genuinely degenerate triangles.
        // Do not spread this large typed/ordinary index array into push().
        // A full terrain grid contains hundreds of thousands of indices, and
        // JavaScript engines throw RangeError when spread arguments exceed the
        // call argument limit. Iterate the source array directly instead.
        // Keep the local terrain as one continuous mesh and one full-range
        // submesh. The 0.1.324 row-band bounds added a second layer of index
        // and vertex-range bookkeeping to this planet-centred surface. That
        // optimization is removed; face winding is still validated for every
        // triangle before Babylon back-face culling and rendered-ground picking.
        const sourceIndices = localPatchTriangleIndices;
        const outwardIndices = [];
        let correctedFaceCount = 0;
        let discardedFaceCount = 0;
        for (let index = 0; index + 2 < sourceIndices.length; index += 3) {
          const ia = sourceIndices[index], ib = sourceIndices[index + 1], ic = sourceIndices[index + 2];
          const aOffset = ia * 3, bOffset = ib * 3, cOffset = ic * 3;
          const ax = positions[aOffset], ay = positions[aOffset + 1], az = positions[aOffset + 2];
          const bx = positions[bOffset], by = positions[bOffset + 1], bz = positions[bOffset + 2];
          const cx = positions[cOffset], cy = positions[cOffset + 1], cz = positions[cOffset + 2];
          const abx = bx - ax, aby = by - ay, abz = bz - az;
          const acx = cx - ax, acy = cy - ay, acz = cz - az;
          const faceX = aby * acz - abz * acy;
          const faceY = abz * acx - abx * acz;
          const faceZ = abx * acy - aby * acx;
          const areaSquared = faceX * faceX + faceY * faceY + faceZ * faceZ;
          if (!Number.isFinite(areaSquared) || areaSquared < 1e-16) {
            discardedFaceCount++;
            continue;
          }
          const radialX = ax + bx + cx;
          const radialY = ay + by + cy;
          const radialZ = az + bz + cz;
          if (faceX * radialX + faceY * radialY + faceZ * radialZ < 0) {
            outwardIndices.push(ia, ic, ib);
            correctedFaceCount++;
          } else {
            outwardIndices.push(ia, ib, ic);
          }
        }
        // Commit the complete land buffer through the shared terrain pipeline.
        // It validates all attributes and index bounds before touching GPU buffers,
        // then refreshes the world matrix and world-space bounds as one operation.
        const normals = computeGeometryNormals(positions, outwardIndices);
        const terrainGeometryStats = planetaryThree
          ? window.CORE_TERRAIN_SYSTEM.commitThree(localPatchMesh, planetaryThree, {
            positions, indices: outwardIndices, colors, normals
          }, { visible: true, frustumCulled: false })
          : window.CORE_TERRAIN_SYSTEM.commit(localPatchMesh, {
            positions, indices: outwardIndices, colors, normals
          }, { isPickable: true, layerMask: 0x0FFFFFFF });
        // The low-poly terrain uses vertex colours as its primary surface
        // language. Add a deterministic radial-slope contrast pass so broad
        // mineral plains do not collapse into a visually featureless colour
        // sheet under the extreme camera near/far range used by planetary play.
        for (let vertex = 0; vertex < positions.length / 3; vertex++) {
          const offset = vertex * 3;
          const radialLength = Math.hypot(positions[offset], positions[offset + 1], positions[offset + 2]) || 1;
          const radialDot = Math.max(0, Math.min(1,
            (normals[offset] * positions[offset] + normals[offset + 1] * positions[offset + 1] + normals[offset + 2] * positions[offset + 2]) / radialLength
          ));
          const slopeShade = 0.62 + radialDot * 0.38;
          const colorOffset = vertex * 4;
          colors[colorOffset] *= slopeShade;
          colors[colorOffset + 1] *= slopeShade;
          colors[colorOffset + 2] *= slopeShade;
        }
        if (planetaryThree) {
          const colorAttribute = localPatchMesh.geometry.getAttribute('color');
          colorAttribute.array.set(colors);
          colorAttribute.needsUpdate = true;
          localPatchMesh.geometry.computeBoundingSphere();
        } else {
          localPatchMesh.setVerticesData(BABYLON.VertexBuffer.ColorKind, colors, true);
          localPatchMesh.setVerticesData(BABYLON.VertexBuffer.NormalKind, normals, true);
          localPatchMesh.refreshBoundingInfo(true);
        }

        if (localWaterMesh) {
          // A dry local patch (or a patch with no clipped water triangles) is
          // valid. Babylon rejects an empty position buffer, so do not upload
          // empty geometry or attempt to compute normals from it.
          const hasWaterGeometry = waterPositions.length >= 9 && waterIndices.length >= 3;
          if (hasWaterGeometry) {
            try {
              const localWaterNormals = computeGeometryNormals(waterPositions, waterIndices);
              if (planetaryThree) {
                window.CORE_TERRAIN_SYSTEM.commitThree(localWaterMesh, planetaryThree, {
                  positions: waterPositions, indices: waterIndices, colors: waterColors, normals: localWaterNormals
                }, { visible: true, frustumCulled: false });
              } else {
                window.CORE_TERRAIN_SYSTEM.commit(localWaterMesh, {
                  positions: waterPositions, indices: waterIndices, colors: waterColors, normals: localWaterNormals
                }, { isPickable: false, layerMask: 0x0FFFFFFF });
              }
            } catch (geometryError) {
              if (planetaryThree) localWaterMesh.visible = false;
              else localWaterMesh.setEnabled(false);
              console.error('CORE local water geometry rejected before GPU commit.', geometryError);
            }
          } else {
            if (planetaryThree) localWaterMesh.visible = false;
            else localWaterMesh.setEnabled(false);
            console.info('CORE local water mesh skipped: no water polygons in this terrain patch.', {
              positionCount: waterPositions.length, indexCount: waterIndices.length,
              hydrographicsFraction, waterClipThreshold
            });
          }
          localWaterBaseNormals = new Float32Array(waterNormals);
          localWaterWaveWeights = new Float32Array(waterWeights);
          localWaterFoamWeights = new Float32Array(waterFoamWeights);
          localWaterBaseColors = new Float32Array(waterColors);
        }
        localPatchCenter = build.center;
        localPatchBuild = null;
        localPatchRequestCenter = null;
        console.info('CORE planetary terrain mesh built.', {
          worldId: String(planetaryGeography?.world?.id || planetaryTerrain?.world?.id || ''),
          landVertexCount: positions.length / 3,
          landPositionValueCount: positions.length,
          landColorValueCount: colors.length,
          landNormalValueCount: normals.length,
          triangleCount: outwardIndices.length / 3,
          waterVertexCount: waterPositions.length / 3,
          waterIndexCount: waterIndices.length,
          waterMeshEnabled: Boolean(localWaterMesh?.isEnabled?.()),
          terrainSubmeshCount: localPatchMesh.subMeshes?.length || 0,
          terrainGeometry: terrainGeometryStats,
          correctedFaceCount,
          discardedFaceCount,
          landElevationRangeMeters: Number.isFinite(minimumLandElevationKm) && Number.isFinite(maximumLandElevationKm)
            ? { minimum: Math.round(minimumLandElevationKm * 1000), maximum: Math.round(maximumLandElevationKm * 1000) }
            : null,
          derivedStarterIsland: terrainParameters.spawn_land?.model === 'derived_high_hydrographics_starter_island'
        });
      };
      requestAnimationFrame(processBatch);
    });
  }

  function createLocalPatch(scene, centerPosition) {
    // Build the fixed tangent-grid topology as plain typed arrays. The old
    // implementation created a temporary Babylon ground mesh just to read
    // back its vertex offsets and triangle indices. Terrain sampling and
    // topology are renderer-independent; only the final mesh upload belongs
    // to a renderer adapter.
    const segments = Math.max(1, Math.floor(Number(localPatchSegments) || 1));
    const side = segments + 1;
    const halfSize = Number(localPatchSizeKm) / 2;
    const step = Number(localPatchSizeKm) / segments;
    const vertexCount = side * side;
    localPatchOffsets = new Float32Array(vertexCount * 2);
    for (let row = 0; row < side; row++) {
      const z = -halfSize + row * step;
      for (let column = 0; column < side; column++) {
        const vertex = row * side + column;
        localPatchOffsets[vertex * 2] = -halfSize + column * step;
        localPatchOffsets[vertex * 2 + 1] = z;
      }
    }
    // Two triangles per cell. Face winding is corrected later against each
    // sampled radial direction, so this deterministic grid order is safe for
    // both Babylon and Three.js consumers.
    localPatchTriangleIndices = new Uint32Array(segments * segments * 6);
    let indexCursor = 0;
    for (let row = 0; row < segments; row++) {
      for (let column = 0; column < segments; column++) {
        const a = row * side + column;
        const b = a + 1;
        const c = a + side;
        const d = c + 1;
        localPatchTriangleIndices[indexCursor++] = a;
        localPatchTriangleIndices[indexCursor++] = c;
        localPatchTriangleIndices[indexCursor++] = b;
        localPatchTriangleIndices[indexCursor++] = b;
        localPatchTriangleIndices[indexCursor++] = c;
        localPatchTriangleIndices[indexCursor++] = d;
      }
    }
    const THREE = window.CORE_THREE_RENDERER?.THREE;
    if (scene?.isScene && THREE?.BufferGeometry) {
      planetaryThree = THREE;
      const patch = new THREE.Mesh(new THREE.BufferGeometry(), new THREE.MeshStandardMaterial({
        color: 0xffffff, vertexColors: true, roughness: 0.94, metalness: 0.02, side: THREE.DoubleSide
      }));
      patch.name = 'core-local-terrain-relief';
      patch.frustumCulled = false;
      scene.add(patch);
      localPatchScene = scene;
      localPatchMesh = patch;
      const localWater = new THREE.Mesh(new THREE.BufferGeometry(), new THREE.MeshStandardMaterial({
        color: 0x2b91ad, vertexColors: true, roughness: 0.22, transparent: true, opacity: 0.78,
        side: THREE.DoubleSide, depthWrite: false
      }));
      localWater.name = 'core-local-water-surface';
      localWater.frustumCulled = false;
      scene.add(localWater);
      localWaterMesh = localWater;
      return;
    }
    const patch = new BABYLON.Mesh('core-local-terrain-relief', scene);
    // Give the near-field terrain its own robust two-sided vertex-colour
    // material. Sharing a material with the distant globe made visibility
    // depend on global material state and made diagnosis ambiguous.
    patch.material = surfaceMesh.material?.clone
      ? surfaceMesh.material.clone('core-local-terrain-material')
      : surfaceMesh.material;
    if (patch.material) {
      patch.material.useVertexColors = true;
      patch.material.vertexColor = true;
      patch.material.diffuseColor = BABYLON.Color3.White();
      patch.material.emissiveColor = BABYLON.Color3.White();
      patch.material.specularColor = BABYLON.Color3.Black();
      patch.material.disableLighting = true;
      patch.material.backFaceCulling = false;
      patch.material.disableDepthWrite = false;
    }
    patch.isPickable = true;
    patch.isVisible = true;
    patch.visibility = 1;
    patch.setEnabled(true);
    localPatchScene = scene;
    patch.alwaysSelectAsActiveMesh = true;
    patch.layerMask = 0x0FFFFFFF;
    localPatchMesh = patch;

    // Close-range water uses the same fixed tangent grid as the land patch,
    // rather than the much coarser planet-wide ocean triangulation. This
    // makes both sides of the coastline share identical boundary samples.
    const localWater = new BABYLON.Mesh('core-local-water-surface', scene);
    // Procedural ocean shader: layered directional wave bands, fine moving
    // highlights, depth tint, Fresnel rim and broken surf foam. Animation is
    // a single time uniform; no per-frame CPU colour/normal rebuild is needed.
    // Adapted from Amank12721/Babylonjs water-shader-complete.html:
    // Water_WaveShape + Water_GetWaves are retained as the layered/choppy
    // wave basis. CORE maps them onto a spherical surface and attenuates waves
    // gradually near shore while the terrain-following band carries the surf.
    BABYLON.Effect.ShadersStore.coreOceanVertexShader = `
      precision highp float;
      attribute vec3 position;
      attribute vec3 normal;
      attribute vec4 color;
      uniform mat4 world;
      uniform mat4 worldViewProjection;
      uniform float time;
      varying vec3 vWorldPosition;
      varying vec3 vWorldNormal;
      varying vec4 vWaterColor;
      varying float vWaveHeight;
      vec2 smoothNoise22(vec2 p) {
        vec2 i = floor(p); vec2 f = fract(p); f = f*f*(3.0-2.0*f);
        float a=fract(sin(dot(i,vec2(127.1,311.7)))*43758.5453);
        float b=fract(sin(dot(i+vec2(1.0,0.0),vec2(127.1,311.7)))*43758.5453);
        float c=fract(sin(dot(i+vec2(0.0,1.0),vec2(127.1,311.7)))*43758.5453);
        float d=fract(sin(dot(i+vec2(1.0,1.0),vec2(127.1,311.7)))*43758.5453);
        return vec2(mix(mix(a,b,f.x),mix(c,d,f.x),f.y));
      }
      float waterWaveShape(vec2 uv, float chop) {
        uv += smoothNoise22(uv*0.6)*2.0;
        vec2 w=sin(uv*2.0)*0.5+0.5;
        w=1.0-pow(1.0-w,vec2(chop));
        return (w.x+w.y)*0.5;
      }
      float waterGetWaves(vec2 mapPos,float waveTime) {
        float amplitude=1.0; float height=0.0; float total=0.0;
        float rotation=2.5;
        mat2 rotateMatrix=mat2(cos(rotation),-sin(rotation),sin(rotation),cos(rotation))*2.1;
        vec2 samplePos=mapPos;
        for(int octave=0;octave<5;octave++) {
          float chop=mix(0.72,1.12,float(octave)/4.0);
          height+=waterWaveShape(samplePos+vec2(waveTime,-waveTime*0.73),chop)*amplitude;
          total+=amplitude; samplePos=samplePos*rotateMatrix;
          amplitude*=0.34; waveTime*=1.55;
        }
        return height/max(total,0.0001);
      }
      float waterHeightAt(vec3 radial,float waveTime,float shoreFade) {
        vec2 uvA=radial.xz*210.0;
        vec2 uvB=radial.xy*210.0;
        vec2 uvC=radial.zy*210.0;
        float layered=(waterGetWaves(uvA,waveTime*0.92)*0.48+
                       waterGetWaves(uvB,waveTime*0.71)*0.30+
                       waterGetWaves(uvC,waveTime*0.57)*0.22);
        // Broad, traveling swell gives the surface recognizable rolling crests
        // rather than the tiny vertical shimmer of the previous release.
        float swellA=sin(dot(radial.xz,vec2(1.0,0.37))*34.0-waveTime*1.18);
        float swellB=sin(dot(radial.zy,vec2(-0.28,1.0))*23.0-waveTime*0.82+1.7);
        float swellC=sin(dot(radial.xy,vec2(0.62,-1.0))*15.0+waveTime*0.56+2.4);
        float swell=swellA*0.48+swellB*0.34+swellC*0.18;
        float choppy=max(0.0,layered-0.53);
        return ((layered-0.5)*2.35+swell*1.05+choppy*0.75)*shoreFade;
      }
      float waterTotalHeight(vec3 radial,float baseRadius,float shoreFade) {
        return waterHeightAt(radial,time,shoreFade);
      }
      void main(void) {
        vec3 radial=normalize(position);
        float shoreCoordinate=clamp(color.a,0.0,1.0);
        float waterDepth=clamp((shoreCoordinate-0.5)*2.0,0.0,1.0);
        // Keep a meaningful portion of the swell at the waterline; the mesh
        // has a short terrain-following wash band for the horizontal run-up.
        float shoreFade=mix(0.42,1.0,smoothstep(0.0,0.72,waterDepth));
        float baseRadius=length(position);
        float displacement=waterTotalHeight(radial,baseRadius,shoreFade);
        vec3 displaced=radial*(baseRadius+displacement);
        // Estimate the displaced height-field normal in two local tangent
        // directions. Reflections now follow actual wave slopes instead of a
        // permanently radial (flat) normal.
        vec3 reference=abs(radial.y)<0.88?vec3(0.0,1.0,0.0):vec3(1.0,0.0,0.0);
        vec3 tangentA=normalize(cross(radial,reference));
        vec3 tangentB=normalize(cross(radial,tangentA));
        float epsilon=0.00042;
        vec3 raP=normalize(radial+tangentA*epsilon);
        vec3 raM=normalize(radial-tangentA*epsilon);
        vec3 rbP=normalize(radial+tangentB*epsilon);
        vec3 rbM=normalize(radial-tangentB*epsilon);
        vec3 paP=raP*(baseRadius+waterTotalHeight(raP,baseRadius,shoreFade));
        vec3 paM=raM*(baseRadius+waterTotalHeight(raM,baseRadius,shoreFade));
        vec3 pbP=rbP*(baseRadius+waterTotalHeight(rbP,baseRadius,shoreFade));
        vec3 pbM=rbM*(baseRadius+waterTotalHeight(rbM,baseRadius,shoreFade));
        vec3 localNormal=normalize(cross(paP-paM,pbP-pbM));
        if(dot(localNormal,radial)<0.0) localNormal=-localNormal;
        vec4 worldPosition=world*vec4(displaced,1.0);
        vWorldPosition=worldPosition.xyz;
        vWorldNormal=normalize(mat3(world)*localNormal);
        vWaterColor=color;
        vWaveHeight=clamp(0.5+displacement/5.0,0.0,1.0);
        gl_Position=worldViewProjection*vec4(displaced,1.0);
      }`;
    BABYLON.Effect.ShadersStore.coreOceanFragmentShader = `
      precision highp float;
      varying vec3 vWorldPosition;
      varying vec3 vWorldNormal;
      varying vec4 vWaterColor;
      varying float vWaveHeight;
      uniform float time;
      uniform float planetRadius;
      uniform float nightFactor;
      uniform vec3 cameraPosition;
      uniform vec3 fogColor;
      uniform float fogDensity;
      uniform vec3 moonPosition0;
      uniform vec3 moonPosition1;
      uniform vec3 moonPosition2;
      uniform vec3 moonPosition3;
      uniform float moonIntensity0;
      uniform float moonIntensity1;
      uniform float moonIntensity2;
      uniform float moonIntensity3;
      uniform sampler2D skyTexture;
      float hash3(vec3 p) { return fract(sin(dot(p,vec3(127.1,311.7,74.7)))*43758.5453); }
      float noise3(vec3 p) {
        vec3 i=floor(p), f=fract(p); f=f*f*(3.0-2.0*f);
        return mix(mix(mix(hash3(i),hash3(i+vec3(1,0,0)),f.x),mix(hash3(i+vec3(0,1,0)),hash3(i+vec3(1,1,0)),f.x),f.y),
                   mix(mix(hash3(i+vec3(0,0,1)),hash3(i+vec3(1,0,1)),f.x),mix(hash3(i+vec3(0,1,1)),hash3(i+vec3(1,1,1)),f.x),f.y),f.z);
      }
      void main(void) {
        vec3 radial=normalize(vWorldPosition);
        vec3 viewDir=normalize(cameraPosition-vWorldPosition);
        float shoreCoordinate=clamp(vWaterColor.a,0.0,1.0);
        float waterDepth=clamp((shoreCoordinate-0.5)*2.0,0.0,1.0);
        float landWash=clamp((0.5-shoreCoordinate)*2.0,0.0,1.0);
        float detail=noise3(radial*620.0+vec3(time*0.07,time*0.04,-time*0.06));
        float ripple=noise3(radial*1450.0+vec3(-time*0.11,time*0.08,time*0.09));
        float waveLine=smoothstep(0.62,0.88,vWaveHeight+detail*0.10);
        float broken=smoothstep(0.28,0.72,detail*0.72+ripple*0.28);
        float nearshore=1.0-smoothstep(0.03,0.68,waterDepth);
        float foam=waveLine*broken*nearshore*0.72;
        float surge=smoothstep(0.44,0.68,vWaveHeight);
        float recede=1.0-smoothstep(0.34,0.56,vWaveHeight);
        vec3 deep=vec3(0.006,0.075,0.15);
        vec3 shallow=vec3(0.025,0.34,0.39);
        vec3 water=mix(shallow,deep,smoothstep(0.05,0.95,waterDepth));
        vec3 wetSand=clamp(vWaterColor.rgb*0.54,vec3(0.006),vec3(0.30));
        vec3 shoreWashColor=mix(wetSand,shallow,surge*0.78);
        water=mix(water,shoreWashColor,landWash);
        float fresnel=pow(1.0-max(dot(normalize(vWorldNormal),viewDir),0.0),4.0);
        float crest=pow(max(0.0,vWaveHeight-0.55),2.0);
        float glint=pow(max(0.0,detail*0.65+ripple*0.35),7.0)*0.24;
        water+=vec3(0.30,0.55,0.63)*(fresnel*0.24+crest*0.18+glint);
        float beachFoam=landWash*smoothstep(0.50,0.69,vWaveHeight)*broken*0.92;
        water+=vec3(0.83,0.94,0.92)*(foam+beachFoam);
        // Receding water leaves a broader darkened wet-sand trace instead of
        // a permanent blue strip at the land/water boundary.
        water=mix(water,wetSand,landWash*recede*0.30);
        // Reflect the generated night-sky star texture using the view
        // reflection vector. This is an inexpensive environment reflection,
        // not a second scene render or a screen-space reflection pass.
        vec3 reflectionDirection=reflect(-viewDir,normalize(vWorldNormal));
        vec2 skyUv=vec2(atan(reflectionDirection.z,reflectionDirection.x)/6.2831853+0.5,
                        asin(clamp(reflectionDirection.y,-1.0,1.0))/3.14159265+0.5);
        vec4 reflectedSky=texture2D(skyTexture,skyUv);
        water+=reflectedSky.rgb*reflectedSky.a*nightFactor*(0.16+fresnel*0.9);
        // Actual moon positions are supplied by the astronomical simulation.
        // Their specular highlights stretch naturally with the animated waves.
        vec3 reflectedRay=reflect(-viewDir,normalize(vWorldNormal));
        float moonGlint0=pow(max(dot(reflectedRay,normalize(moonPosition0-vWorldPosition)),0.0),62.0)*moonIntensity0;
        float moonGlint1=pow(max(dot(reflectedRay,normalize(moonPosition1-vWorldPosition)),0.0),62.0)*moonIntensity1;
        float moonGlint2=pow(max(dot(reflectedRay,normalize(moonPosition2-vWorldPosition)),0.0),62.0)*moonIntensity2;
        float moonGlint3=pow(max(dot(reflectedRay,normalize(moonPosition3-vWorldPosition)),0.0),62.0)*moonIntensity3;
        water+=vec3(0.72,0.83,1.0)*(moonGlint0+moonGlint1+moonGlint2+moonGlint3)*nightFactor;
        float viewDistance=length(cameraPosition-vWorldPosition);
        float fogVisibility=exp(-pow(max(fogDensity,0.0)*viewDistance,2.0));
        water=mix(fogColor,water,clamp(fogVisibility,0.0,1.0));
        float underwater=1.0-step(planetRadius+0.015,length(cameraPosition));
        float waterAlpha=mix(0.66,0.76,smoothstep(0.0,1.0,waterDepth));
        float washAlpha=landWash*(0.012+surge*0.48+beachFoam*0.25);
        float shoreBlend=smoothstep(0.005,0.08,landWash);
        float surfaceAlpha=mix(waterAlpha,washAlpha,shoreBlend);
        surfaceAlpha*=mix(1.0,0.30,underwater);
        gl_FragColor=vec4(water,surfaceAlpha);
      }`;
    const waterMaterial = new BABYLON.ShaderMaterial('core-local-water-material', scene,
      { vertex: 'coreOcean', fragment: 'coreOcean' },
      { attributes: ['position', 'normal', 'color'],
        uniforms: ['world', 'worldViewProjection', 'time', 'cameraPosition', 'planetRadius', 'nightFactor', 'fogColor', 'fogDensity',
          'moonPosition0', 'moonPosition1', 'moonPosition2', 'moonPosition3',
          'moonIntensity0', 'moonIntensity1', 'moonIntensity2', 'moonIntensity3'],
        samplers: ['skyTexture'] });
    waterMaterial.backFaceCulling = false;
    waterMaterial.alpha = 0.58;
    waterMaterial.transparencyMode = BABYLON.Material.MATERIAL_ALPHABLEND;
    waterMaterial.setFloat('time', 0);
    waterMaterial.setFloat('planetRadius', planetRadius);
    waterMaterial.setFloat('nightFactor', 0);
    waterMaterial.setVector3('fogColor', new BABYLON.Vector3(.018, .105, .17));
    waterMaterial.setFloat('fogDensity', 0);
    for (let moonIndex = 0; moonIndex < 4; moonIndex++) {
      waterMaterial.setVector3(`moonPosition${moonIndex}`, BABYLON.Vector3.Zero());
      waterMaterial.setFloat(`moonIntensity${moonIndex}`, 0);
    }
    localWater.material = waterMaterial;
    localWater.isPickable = false;
    localWater.alwaysSelectAsActiveMesh = true;
    localWaterMesh = localWater;
    updateLocalPatch(centerPosition, true);
  }

  // Renderer-neutral indexed triangle normal generation. The same typed
  // buffers can be uploaded to Three.js or the remaining legacy renderer.
  function computeGeometryNormals(positions, indices) {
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

  function waterBoundaryNormal(a, b, fieldA, fieldB, threshold) {
    let low = 0;
    let high = 1;
    const aIsWater = fieldA < threshold;
    for (let iteration = 0; iteration < 14; iteration++) {
      const middle = (low + high) * 0.5;
      const normal = PlanetVector3.Lerp(a, b, middle).normalize();
      const isWater = effectiveSurfaceField(normal, surfaceField(normal).field) < threshold;
      if (isWater === aIsWater) low = middle;
      else high = middle;
    }
    return PlanetVector3.Lerp(a, b, (low + high) * 0.5).normalize();
  }

  function createWaterSurface(scene) {
    // Build an ocean-only surface by clipping each planet-sphere triangle to
    // the exact same deterministic hydrographics field used by terrain.
    // This prevents a full water sphere from being visible over dry land.
    // Generate the clipping sphere as plain typed-array topology. This is
    // deterministic renderer-neutral input: no temporary Babylon mesh, GPU
    // allocation, or scene dependency is needed to calculate the ocean mask.
    const segments = 192;
    const rings = segments;
    const columns = segments;
    const sourcePositions = new Float32Array((rings + 1) * (columns + 1) * 3);
    const sourceIndices = new Uint32Array((rings - 1) * columns * 6);
    let positionOffset = 0;
    let indexOffset = 0;
    for (let row = 0; row <= rings; row++) {
      const theta = Math.PI * row / rings;
      const sinTheta = Math.sin(theta);
      const cosTheta = Math.cos(theta);
      for (let column = 0; column <= columns; column++) {
        const phi = Math.PI * 2 * column / columns;
        sourcePositions[positionOffset++] = planetRadius * sinTheta * Math.cos(phi);
        sourcePositions[positionOffset++] = planetRadius * cosTheta;
        sourcePositions[positionOffset++] = planetRadius * sinTheta * Math.sin(phi);
      }
    }
    for (let row = 0; row < rings; row++) {
      for (let column = 0; column < columns; column++) {
        const a = row * (columns + 1) + column + 1;
        const b = row * (columns + 1) + column;
        const c = (row + 1) * (columns + 1) + column;
        const d = (row + 1) * (columns + 1) + column + 1;
        if (row !== 0) {
          sourceIndices[indexOffset++] = a;
          sourceIndices[indexOffset++] = d;
          sourceIndices[indexOffset++] = b;
        }
        if (row !== rings - 1) {
          sourceIndices[indexOffset++] = b;
          sourceIndices[indexOffset++] = d;
          sourceIndices[indexOffset++] = c;
        }
      }
    }
    const sourceNormals = new Array(sourcePositions.length / 3);
    const sourceFields = new Float32Array(sourcePositions.length / 3);
    const hydrographicsFraction = clamp(Number(terrainParameters.hydrographics_fraction ?? hydrographics), 0, 1);

    for (let vertex = 0; vertex < sourcePositions.length / 3; vertex++) {
      const offset = vertex * 3;
      const normal = new PlanetVector3(sourcePositions[offset], sourcePositions[offset + 1], sourcePositions[offset + 2]).normalize();
      sourceNormals[vertex] = normal;
      sourceFields[vertex] = effectiveSurfaceField(normal, surfaceField(normal).field);
    }

    const positions = [];
    const colors = [];
    const indices = [];
    const baseNormals = [];
    const waveWeights = [];
    const appendVertex = (normal) => {
      const field = effectiveSurfaceField(normal, surfaceField(normal).field);
      const depthFraction = clamp((hydrographicsFraction - field) / 0.075, 0, 1);
      const waveWeight = smooth(depthFraction);
      const radius = planetRadius + 0.025;
      positions.push(normal.x * radius, normal.y * radius, normal.z * radius);
      const sample = surfaceAtNormal(normal, false);
      colors.push(sample.color[0], sample.color[1], sample.color[2], 1);
      baseNormals.push(normal.x, normal.y, normal.z);
      waveWeights.push(waveWeight);
      return positions.length / 3 - 1;
    };

    const hydroClip = (triangle) => {
      const polygon = [];
      for (let edge = 0; edge < 3; edge++) {
        const current = triangle[edge];
        const next = triangle[(edge + 1) % 3];
        const currentInside = current.field < hydrographicsFraction;
        const nextInside = next.field < hydrographicsFraction;
        if (currentInside && nextInside) {
          polygon.push(next.normal);
        } else if (currentInside && !nextInside) {
          polygon.push(waterBoundaryNormal(current.normal, next.normal, current.field, next.field, hydrographicsFraction));
        } else if (!currentInside && nextInside) {
          polygon.push(waterBoundaryNormal(current.normal, next.normal, current.field, next.field, hydrographicsFraction));
          polygon.push(next.normal);
        }
      }
      return polygon;
    };

    for (let index = 0; index < sourceIndices.length; index += 3) {
      const triangle = [];
      for (let corner = 0; corner < 3; corner++) {
        const vertex = sourceIndices[index + corner];
        triangle.push({ normal: sourceNormals[vertex], field: sourceFields[vertex] });
      }
      const polygon = hydroClip(triangle);
      if (polygon.length < 3) continue;
      const polygonIndices = polygon.map(appendVertex);
      for (let corner = 1; corner < polygonIndices.length - 1; corner++) {
        indices.push(polygonIndices[0], polygonIndices[corner], polygonIndices[corner + 1]);
      }
    }

    if (!indices.length) {
      waterMesh = null;
      waterBaseNormals = null;
      waterWaveWeights = null;
      return;
    }

    if (planetaryThree) {
      const THREE = planetaryThree;
      const geometry = new THREE.BufferGeometry();
      geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
      geometry.setAttribute('color', new THREE.Float32BufferAttribute(colors, 4));
      geometry.setIndex(indices);
      geometry.setAttribute('normal', new THREE.Float32BufferAttribute(computeGeometryNormals(positions, indices), 3));
      geometry.computeBoundingSphere();
      const material = new THREE.MeshStandardMaterial({ color: 0xffffff, vertexColors: true, roughness: 0.24, metalness: 0.08, transparent: true, opacity: 0.82, side: THREE.DoubleSide });
      const water = new THREE.Mesh(geometry, material);
      water.name = 'core-low-poly-ocean';
      water.frustumCulled = false;
      scene.add(water);
      waterBaseNormals = new Float32Array(baseNormals);
      waterWaveWeights = new Float32Array(waveWeights);
      waterMesh = water;
      return;
    }
    const water = new BABYLON.Mesh('core-low-poly-ocean', scene);
    const vertexData = new BABYLON.VertexData();
    vertexData.positions = positions;
    vertexData.indices = indices;
    vertexData.colors = colors;
    const normals = computeGeometryNormals(positions, indices);
    vertexData.normals = Array.from(normals);
    vertexData.applyToMesh(water, false);

    const material = new BABYLON.StandardMaterial('core-low-poly-ocean-material', scene);
    material.diffuseColor = BABYLON.Color3.White();
    material.specularColor = new BABYLON.Color3(0.38, 0.52, 0.68);
    material.specularPower = 72;
    material.emissiveColor = new BABYLON.Color3(0.018, 0.075, 0.10);
    material.alpha = 0.72;
    material.transparencyMode = BABYLON.Material.MATERIAL_ALPHABLEND;
    material.useVertexColors = true;
    material.vertexColor = true;
    material.backFaceCulling = false;
    material.freeze();
    water.material = material;
    water.isPickable = false;
    water.alwaysSelectAsActiveMesh = true;
    water.refreshBoundingInfo(true);
    waterBaseNormals = new Float32Array(baseNormals);
    waterWaveWeights = new Float32Array(waveWeights);
    waterMesh = water;
  }

  function updateWater(delta) {
    if (!waterMesh || !waterBaseNormals || !waterWaveWeights) return;
    const frameDelta = Math.max(0, Math.min(0.05, Number(delta) || 0));
    waterPhase += frameDelta;
    waterUpdateAccumulator += frameDelta;
    // The close-range shader is time-uniform driven and must update every
    // rendered frame. Only the distant CPU-deformed ocean needs throttling.
    if (planetaryThree) {
      if (waterUpdateAccumulator < 0.18) return;
      waterUpdateAccumulator = 0;
      const geometry = waterMesh.geometry;
      const attribute = geometry.getAttribute('position');
      const positions = attribute.array;
      for (let index = 0; index < waterBaseNormals.length; index += 3) {
        const nx = waterBaseNormals[index], ny = waterBaseNormals[index + 1], nz = waterBaseNormals[index + 2];
        const broad = Math.sin(nx * 9 + nz * 7 + waterPhase * 0.8) * Math.sin(ny * 8 - nz * 5 + waterPhase * 0.55);
        const cross = Math.sin(nx * 17 - ny * 11 + nz * 13 + waterPhase * 1.15);
        const long = Math.sin(ny * 4.5 + nz * 3.5 - waterPhase * 0.32);
        const wave = (broad * 0.052 + cross * 0.026 + long * 0.014) * waterWaveWeights[index / 3];
        const radius = planetRadius + 0.025 + wave;
        positions[index] = nx * radius;
        positions[index + 1] = ny * radius;
        positions[index + 2] = nz * radius;
      }
      attribute.needsUpdate = true;
      geometry.computeVertexNormals();
      geometry.computeBoundingSphere();
      return;
    }
    if (localWaterMesh && localWaterMesh.material && localWaterMesh.material.setFloat) {
      const material = localWaterMesh.material;
      material.setFloat('time', waterPhase * 1.65);
      material.setFloat('planetRadius', planetRadius);
      material.setFloat('nightFactor', waterNightFactor);
      const activeScene = localWaterMesh.getScene();
      const fog = activeScene.fogColor || new BABYLON.Color3(.018, .105, .17);
      material.setVector3('fogColor', new BABYLON.Vector3(fog.r, fog.g, fog.b));
      material.setFloat('fogDensity', Number(activeScene.fogDensity) || 0);
      const activeCamera = localWaterMesh.getScene().activeCamera;
      if (activeCamera) material.setVector3('cameraPosition', activeCamera.globalPosition);
      for (let moonIndex = 0; moonIndex < 4; moonIndex++) {
        const moonPosition = waterReflectionPositions[moonIndex];
        material.setVector3(`moonPosition${moonIndex}`, moonPosition || BABYLON.Vector3.Zero());
        material.setFloat(`moonIntensity${moonIndex}`, moonPosition ? 1 : 0);
      }
      if (waterSkyTexture) material.setTexture('skyTexture', waterSkyTexture);
    }
    // Keep distant ocean geometry at a lower update rate; the local surface
    // now carries the visible traveling swell and avatar interaction.
    if (waterUpdateAccumulator < 0.18) return;
    waterUpdateAccumulator = 0;
    const positions = new Float32Array(waterBaseNormals.length);
    for (let index = 0; index < waterBaseNormals.length; index += 3) {
      const nx = waterBaseNormals[index];
      const ny = waterBaseNormals[index + 1];
      const nz = waterBaseNormals[index + 2];
      const broad = Math.sin(nx * 9.0 + nz * 7.0 + waterPhase * 0.8)
        * Math.sin(ny * 8.0 - nz * 5.0 + waterPhase * 0.55);
      const cross = Math.sin(nx * 17.0 - ny * 11.0 + nz * 13.0 + waterPhase * 1.15);
      const long = Math.sin(ny * 4.5 + nz * 3.5 - waterPhase * 0.32);
      const wave = (broad * 0.052 + cross * 0.026 + long * 0.014) * waterWaveWeights[index / 3];
      const radius = planetRadius + 0.025 + wave;
      positions[index] = nx * radius;
      positions[index + 1] = ny * radius;
      positions[index + 2] = nz * radius;
    }
    waterMesh.updateVerticesData(BABYLON.VertexBuffer.PositionKind, positions, false, false);
    const normals = computeGeometryNormals(positions, waterMesh.getIndices());
    waterMesh.updateVerticesData(BABYLON.VertexBuffer.NormalKind, normals, false, false);
    waterMesh.refreshBoundingInfo(true);

    localWaterUpdateToggle = !localWaterUpdateToggle;
    // Close-range water displacement is now performed by the adapted vertex
    // shader. Do not also deform its vertices on the CPU: doing both caused
    // competing wave motion and unnecessary normal recomputation.
  }

  function create(scene) {
    if (!planetaryGeography) throw new Error('Planetary geography must be loaded before terrain construction.');
    // A higher tessellation is required for the generated elevation field to
    // become visible as geometry rather than only as vertex coloration.
    // The planet-wide mesh is a distant fallback; the high-resolution local
    // patch supplies close terrain. Avoid a needlessly dense 512-segment sphere.
    const segments = 128;
    const THREE = window.CORE_THREE_RENDERER?.THREE;
    if (scene?.isScene && THREE?.SphereGeometry) {
      planetaryThree = THREE;
      const sphere = new THREE.SphereGeometry(planetRadius, segments, segments);
      const positionAttribute = sphere.getAttribute('position');
      const positions = positionAttribute.array;
      const colors = new Float32Array(positionAttribute.count * 4);
      for (let vertex = 0; vertex < positionAttribute.count; vertex++) {
        const offset = vertex * 3;
        const normal = new PlanetVector3(positions[offset], positions[offset + 1], positions[offset + 2]).normalize();
        const surface = surfaceAtNormal(normal, false);
        const radius = planetRadius + surface.elevation;
        positions[offset] = normal.x * radius;
        positions[offset + 1] = normal.y * radius;
        positions[offset + 2] = normal.z * radius;
        const colorOffset = vertex * 4;
        colors[colorOffset] = surface.color[0];
        colors[colorOffset + 1] = surface.color[1];
        colors[colorOffset + 2] = surface.color[2];
        colors[colorOffset + 3] = 1;
      }
      positionAttribute.needsUpdate = true;
      sphere.setAttribute('color', new THREE.Float32BufferAttribute(colors, 4));
      sphere.computeVertexNormals();
      sphere.computeBoundingSphere();
      const mesh = new THREE.Mesh(sphere, new THREE.MeshStandardMaterial({
        color: 0xffffff, vertexColors: true, roughness: 0.96, metalness: 0.01, side: THREE.DoubleSide
      }));
      mesh.name = 'core-planetary-terrain';
      mesh.frustumCulled = false;
      scene.add(mesh);
      surfaceMesh = mesh;
      createWaterSurface(scene);
      const spawnSurface = surfaceAtNormal(spawnNormal, true);
      if (spawnSurface.water) throw new Error('The selected character spawn is classified as water; refusing to place the character underwater.');
      const spawnRadius = planetRadius + spawnSurface.elevation;
      if (!Number.isFinite(spawnRadius) || spawnRadius <= 0) throw new Error('The selected character spawn produced an invalid planetary radius.');
      const spawn = spawnNormal.scale(spawnRadius);
      createLocalPatch(scene, spawn);
      updateLocalPatch(spawn, true);
      return { mesh, localPatch: localPatchMesh, spawnHeight: spawn.y, centerHex: spawnHex, radius: planetRadius, bounds: null };
    }
    const mesh = BABYLON.MeshBuilder.CreateSphere('core-planetary-terrain', {
      diameter: planetRadius * 2, segments, updatable: true
    }, scene);
    const positions = mesh.getVerticesData(BABYLON.VertexBuffer.PositionKind);
    const colors = [];
    for (let i = 0; i < positions.length; i += 3) {
      const normal = new PlanetVector3(positions[i], positions[i + 1], positions[i + 2]).normalize();
      const surface = surfaceAtNormal(normal, false);
      const radius = planetRadius + surface.elevation;
      positions[i] = normal.x * radius;
      positions[i + 1] = normal.y * radius;
      positions[i + 2] = normal.z * radius;
      colors.push(surface.color[0], surface.color[1], surface.color[2], 1);
    }
    mesh.updateVerticesData(BABYLON.VertexBuffer.PositionKind, positions);
    // Refresh bounds after CPU-side vertex displacement so Babylon culling and
    // camera/frustum calculations use the actual elevated terrain envelope.
    mesh.refreshBoundingInfo(true);
    mesh.setVerticesData(BABYLON.VertexBuffer.ColorKind, colors);
    const normals = computeGeometryNormals(positions, mesh.getIndices());
    mesh.setVerticesData(BABYLON.VertexBuffer.NormalKind, normals);
    const material = new BABYLON.StandardMaterial('core-planetary-terrain-material', scene);
    material.diffuseColor = BABYLON.Color3.White();
    material.specularColor = new BABYLON.Color3(.025, .035, .045);
    material.specularPower = 24;
    material.vertexColor = true;
    material.useVertexColors = true;
    material.backFaceCulling = false;
    material.disableDepthWrite = false;
    mesh.material = material;
    mesh.isPickable = false;
    mesh.isVisible = true;
    mesh.visibility = 1;
    mesh.setEnabled(true);
    mesh.alwaysSelectAsActiveMesh = true;
    mesh.freezeWorldMatrix();
    surfaceMesh = mesh;
    createWaterSurface(scene);

    const spawnSurface = surfaceAtNormal(spawnNormal, true);
    // Dry land is determined by the world water mask, not by elevation above
    // the planet datum. Airless worlds have no liquid-water mask, and valid
    // exposed terrain can sit below datum (negative elevation). Rejecting all
    // non-positive elevations incorrectly aborts terrain construction and
    // leaves the player looking at the skybox with no surface mesh.
    if (spawnSurface.water) {
      throw new Error('The selected character spawn is classified as water; refusing to place the character underwater.');
    }
    const spawnRadius = planetRadius + spawnSurface.elevation;
    if (!Number.isFinite(spawnRadius) || spawnRadius <= 0) {
      throw new Error('The selected character spawn produced an invalid planetary radius.');
    }
    const spawn = spawnNormal.scale(spawnRadius);
    createLocalPatch(scene, spawn);
    // Start the fixed local terrain build as part of scene construction.
    // world.js waits for this mesh before starting the main render loop, so
    // relying on the render-loop movement update to request the first build
    // deadlocks startup and leaves the canvas showing only its sky clear color.
    updateLocalPatch(spawn, true);
    return { mesh, localPatch: localPatchMesh, spawnHeight: spawn.y, centerHex: spawnHex, radius: planetRadius, bounds: null };
  }

  window.CORE_PLANETARY_ENVIRONMENT = {
    load, create, updateLocalPatch, updateWater, sampleHeight, moveOnSurface, fromLocalCoordinates, toLocalCoordinates, getSurfacePosition, getRenderedSurfacePosition, getTerrainDiagnostics, getSurfaceNormal, getEastTangent, getNorthTangent, getLocalMovementComponents, getCoordinates, sampleAtCoordinates, getHexAt,
    setWaterSkyTexture(texture) {
      waterSkyTexture = texture || null;
      if (localWaterMesh?.material && waterSkyTexture) localWaterMesh.material.setTexture('skyTexture', waterSkyTexture);
    },
    setWaterReflectionBodies(positions, nightFactor) {
      waterReflectionPositions = Array.isArray(positions) ? positions.slice(0, 4).map(position => position?.clone?.() || null) : [];
      waterNightFactor = clamp(Number(nightFactor) || 0, 0, 1);
    },
    isUnderwater(position) {
      if (!position) return false;
      const normal = normalFromPosition(position);
      if (!surfaceAtNormal(normal, false).water) return false;
      const radialDistance = Math.sqrt(position.x * position.x + position.y * position.y + position.z * position.z);
      return radialDistance < planetRadius - 0.02;
    },
    getGroundSurfaceRadius(position) {
      const normal = normalFromPosition(position);
      const rendered = sampleRenderedGround(position);
      return rendered ? rendered.length() : planetRadius + surfaceAtNormal(normal, true).elevation + SURFACE_SUPPORT_OFFSET_KM;
    },
    getWaterSurfaceRadius(position) {
      const normal = normalFromPosition(position);
      // The procedural ocean is clipped to the same deterministic water mask
      // and sits on the planet datum. Return null on land so elevation alone
      // cannot incorrectly classify a mountain or valley as underwater.
      return surfaceAtNormal(normal, false).water ? planetRadius : null;
    },
    getAltitude(position) {
      // Report the character's actual radial clearance above the sampled
      // terrain, not the terrain's elevation above the planet datum.
      const normal = normalFromPosition(position);
      const rendered = sampleRenderedGround(position);
      const terrainRadius = rendered ? rendered.length() : planetRadius + surfaceAtNormal(normal, true).elevation + SURFACE_SUPPORT_OFFSET_KM;
      const radialDistance = Math.sqrt(position.x * position.x + position.y * position.y + position.z * position.z);
      return radialDistance - terrainRadius;
    },
    get radius() { return planetRadius; },
    get localPatchRevision() { return localPatchCenter ? 1 : 0; },
    async waitForLocalTerrainReady(timeoutMs = 30000) {
      const startedAt = performance.now();
      return new Promise((resolve, reject) => {
        const check = () => {
          const ready = planetaryThree
            ? Boolean(localPatchCenter && localPatchMesh?.visible && (localPatchMesh.geometry?.getAttribute('position')?.count || 0) > 0 && (localPatchMesh.geometry?.index?.count || 0) >= 3)
            : Boolean(localPatchCenter && localPatchMesh?.isEnabled() && localPatchMesh?.isVisible
              && (localPatchMesh.getTotalVertices?.() || 0) > 0 && (localPatchMesh.getIndices?.()?.length || 0) >= 3);
          if (ready) {
            const vertices = planetaryThree ? localPatchMesh.geometry.getAttribute('position').count : localPatchMesh.getTotalVertices();
            const indices = planetaryThree ? localPatchMesh.geometry.index.count : localPatchMesh.getIndices().length;
            resolve({ vertices, triangles: indices / 3 });
            return;
          }
          if (performance.now() - startedAt >= timeoutMs) {
            reject(new Error('Detailed planetary terrain did not become render-ready before the startup timeout.'));
            return;
          }
          requestAnimationFrame(check);
        };
        check();
      });
    },
    get isLocalTerrainReady() { return planetaryThree
      ? Boolean(localPatchCenter && localPatchMesh?.visible && (localPatchMesh.geometry?.getAttribute('position')?.count || 0) > 0 && (localPatchMesh.geometry?.index?.count || 0) >= 3)
      : Boolean(localPatchCenter && localPatchMesh?.isEnabled() && localPatchMesh?.isVisible
        && (localPatchMesh.getTotalVertices?.() || 0) > 0 && (localPatchMesh.getIndices?.()?.length || 0) >= 3); },
    get spawnPosition() { const surface = surfaceAtNormal(spawnNormal, true); return spawnNormal.scale(planetRadius + surface.elevation + SURFACE_SUPPORT_OFFSET_KM); },
    get spawnHex() { return spawnHex; },
    get geography() { return planetaryGeography; },
    get terrain() { return planetaryTerrain; },
    get climate() { return planetaryClimate; }
  };
})();