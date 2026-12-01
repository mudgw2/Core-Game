(() => {
  'use strict';

  let planetaryGeography = null;
  let planetaryTerrain = null;
  let planetaryClimate = null;
  let spawnHex = null;
  let planetRadius = 6400;
  let surfaceMesh = null;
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
  let spawnNormal = new BABYLON.Vector3(1, 0, 0);
  let spawnEast = new BABYLON.Vector3(0, 0, 1);
  let spawnNorth = new BABYLON.Vector3(0, 1, 0);
  let localPatchMesh = null;
  let localPatchOffsets = null;
  let localPatchTriangleIndices = null;
  let localPatchCenter = null;
  let localPatchBuild = null;
  let localPatchBuildScheduled = false;
  let localPatchRequestCenter = null;
  const localPatchBatchSize = 4096;
  let localPatchSizeKm = 512;
  const localPatchSegments = 320;
  let surfaceSeed = 'CORE';
  let hydrographics = 0.5;
  let terrainSeedNumber = 0;
  let terrainParameters = {};
  let terrainModifications = [];
  // The rendered local terrain patch is lifted 25 m above its sampled radial
  // surface to prevent z-fighting with the coarse planetary shell. Every
  // character placement and altitude calculation must use the same datum.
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
    const warped = new BABYLON.Vector3(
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
    const angularDistance = Math.acos(clamp(BABYLON.Vector3.Dot(normal, center), -1, 1));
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
    const mountainThreshold = Math.max(Number(terrainParameters.mountain_threshold) || 0.82, 0.80);
    const hillThreshold = Math.max(Number(terrainParameters.hill_threshold) || 0.58, 0.56);
    const regional = fieldData.regional;
    const ridge = fieldData.ridge;
    let terrain = water ? 'water' : (normalizedLand > mountainThreshold && ridge > 0.52 ? 'mountains' : (normalizedLand > hillThreshold ? 'hills' : 'plains'));
    // Elevation transitions are blended rather than switching abruptly at
    // the hill/mountain classification thresholds. This prevents adjacent
    // samples from becoming vertical walls when the rendered mesh interpolates
    // between its fixed grid vertices.
    const plainsElevation = elevationScale * (0.0015 + regional * 0.010);
    const hillElevation = elevationScale * (0.025 + regional * 0.105);
    const mountainElevation = elevationScale * (0.16 + normalizedLand * 0.30) * (0.72 + ridge * 0.28);
    const hillBlend = smooth(clamp((normalizedLand - hillThreshold) / 0.18, 0, 1));
    const mountainBlend = smooth(clamp((normalizedLand - mountainThreshold) / 0.14, 0, 1));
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
      // Three smooth, geographically broad scales create actual relief on the
      // player-centered mesh. These are single-octave value-noise fields (not
      // fractal stacks), keeping patch rebuilds affordable while avoiding the
      // needle-like peaks caused by high-frequency ridged noise.
      // Frequencies correspond to roughly 500 km, 200 km, and 85 km features
      // on an Earth-sized world: broad plains, rolling regions, and restrained
      // surface breakup respectively.
      const broadDetail = valueNoise3D(normal.x * 80 + 41.7, normal.y * 80 + 8.2, normal.z * 80 + 17.9) - 0.5;
      const regionalDetail = valueNoise3D(normal.x * 200 + 7.4, normal.y * 200 + 53.1, normal.z * 200 + 29.6) - 0.5;
      const fineDetail = valueNoise3D(normal.x * 470 + 18.6, normal.y * 470 + 4.7, normal.z * 470 + 61.2) - 0.5;
      const detailStrength = terrain === 'mountains' ? 1.8 : (terrain === 'hills' ? 1.2 : 0.7);
      const coastalDetailDamping = smooth(clamp(normalizedLand / 0.50, 0, 1));
      // Keep the detailed patch on or above the coarse planet mesh. Without
      // this small positive datum, negative local relief falls behind the
      // underlying sphere; the sphere then visually covers the patch while
      // movement still samples the lower height, making the avatar sink. The
      // edge fade returns this lift smoothly to zero at the patch boundary.
      const landform = 0.8 + broadDetail * 0.85 + regionalDetail * 0.5 + fineDetail * 0.2;
      elevation += landform * detailStrength * clamp(localReliefWeight, 0, 1) * coastalFade * coastalDetailDamping;
    }
    // The persisted elevation remains in kilometers. The relief multiplier is
    // deliberately kept moderate; visible close-range relief comes from the
    // multi-scale landform field above, not from amplifying every planetary
    // elevation category into extreme mountain walls.
    const reliefExaggeration = clamp(Number(terrainParameters.relief_exaggeration) || 1.5, 1.0, 1.75);
    // Relief exaggeration is a landform presentation control, not a bathymetry
    // control. Bound generated elevation before adding authored modifications;
    // player-created terrain features retain their stored dimensions.
    if (!water) elevation = Math.min(elevation * reliefExaggeration, 8.0);
    elevation += modificationElevation(normal);
    let color;
    if (water) {
      const depth = clamp((hydrographicsFraction - field) / Math.max(0.001, hydrographicsFraction), 0, 1);
      const shallow = [0.035, 0.42, 0.43];
      const deep = [0.012, 0.055, 0.19];
      color = shallow.map((value, index) => value * (1 - depth) + deep[index] * depth);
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
    const geographyPayload = await readPayload(geographyEndpoint, 'Planetary geography');
    const geography = geographyPayload.geography;
    if (!geography?.map?.hexes?.length) throw new Error('The saved planetary geography contains no usable legacy reference hexes.');
    const terrainPayload = await readPayload(terrainEndpoint, 'Planetary terrain');
    if (!terrainPayload.terrain?.generator?.parameters || !Array.isArray(terrainPayload.terrain.modifications)) {
      throw new Error('The saved planetary terrain definition is incomplete or unsupported.');
    }
    const hexes = geography.map.hexes.filter(hex => Number.isFinite(Number(hex.q)) && Number.isFinite(Number(hex.r)));
    if (!hexes.length) throw new Error('The saved planetary geography contains no usable legacy reference hexes.');
    const byId = new Map(hexes.map(hex => [String(hex.id), hex]));
    const preferredId = geography.locations?.population_centers?.find(site => site.type === 'primary')?.hex_id
      || geography.locations?.spaceports?.[0]?.hex_id;
    spawnHex = byId.get(String(preferredId || '')) || hexes[0];
    planetaryGeography = { ...geography, map: { ...geography.map, hexes }, hexById: byId };
    planetaryTerrain = terrainPayload.terrain;
    planetaryClimate = terrainPayload.climate || null;
    surfaceSeed = String(geography.world?.seed || boot.world?.seed || boot.world?.id || 'CORE');
    hydrographics = clamp(Number(geography.world?.hydrographics ?? boot.world?.hydrographics ?? 5), 0, 10) / 10;
    const storedRadius = Number(geography.planet?.radius_km);
    const size = Number(geography.world?.size ?? boot.world?.size ?? 8);
    planetRadius = Number.isFinite(storedRadius) && storedRadius > 0 ? storedRadius : Math.max(80, size * 800);
    // Size the local surface mesh to extend beyond the geometric horizon at
    // the camera's maximum third-person zoom (24 km), with a 100 km margin.
    // This prevents the player-centered patch edge from appearing as a nearby
    // straight horizon when the camera is pulled back.
    const expectedHorizonKm = Math.sqrt(2 * planetRadius * 26);
    // Extend the detailed surface well beyond the maximum third-person horizon.
    // The added margin keeps the square patch edge outside the visible skyline.
    localPatchSizeKm = Math.max(512, Math.ceil((2 * (expectedHorizonKm + 260)) / 100) * 100);
    initializeTerrain();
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
    return new BABYLON.Vector3(Math.cos(lat) * Math.cos(lon), Math.sin(lat), Math.cos(lat) * Math.sin(lon)).normalize();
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
    const normal = position.clone ? position.clone() : new BABYLON.Vector3(position.x, position.y, position.z);
    if (normal.lengthSquared() < .000001) return BABYLON.Axis.Y.clone();
    return normal.normalize();
  }

  function sampleHeight(x, z) {
    const y = Math.sqrt(Math.max(0, planetRadius * planetRadius - x * x - z * z));
    const normal = new BABYLON.Vector3(x, y, z).normalize();
    return planetRadius + surfaceAtNormal(normal).elevation + SURFACE_SUPPORT_OFFSET_KM;
  }

  function fromLocalCoordinates(x, z) {
    const eastKm = Number(x) || 0;
    const northKm = Number(z) || 0;
    const distance = Math.hypot(eastKm, northKm);
    const angle = distance / planetRadius;
    const tangent = distance > .000001
      ? spawnEast.scale(eastKm / distance).add(spawnNorth.scale(northKm / distance))
      : BABYLON.Vector3.Zero();
    const radial = spawnNormal.scale(Math.cos(angle)).add(tangent.scale(Math.sin(angle))).normalize();
    return radial.scale(planetRadius + surfaceAtNormal(radial).elevation + SURFACE_SUPPORT_OFFSET_KM);
  }

  function toLocalCoordinates(position) {
    const normal = normalFromPosition(position);
    const cosine = clamp(BABYLON.Vector3.Dot(spawnNormal, normal), -1, 1);
    const angle = Math.acos(cosine);
    const tangent = normal.subtract(spawnNormal.scale(cosine));
    const tangentLength = tangent.length();
    if (tangentLength < 0.000001) return { x: 0, z: 0 };
    const distance = angle * planetRadius;
    const scale = distance / tangentLength;
    return {
      x: BABYLON.Vector3.Dot(tangent, spawnEast) * scale,
      z: BABYLON.Vector3.Dot(tangent, spawnNorth) * scale
    };
  }

  function getSurfacePosition(position) {
    const normal = normalFromPosition(position);
    const coordinates = getCoordinates(normal);
    const dryNormal = findDrySpawnNormal(coordinates.latitude, coordinates.longitude);
    const sample = surfaceAtNormal(dryNormal, true);
    return dryNormal.scale(planetRadius + sample.elevation + SURFACE_SUPPORT_OFFSET_KM);
  }

  function moveOnSurface(position, direction, distance) {
    const radial = normalFromPosition(position);
    const tangent = direction.clone().subtract(radial.scale(BABYLON.Vector3.Dot(direction, radial)));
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
    return moved.scale(planetRadius + ground.elevation + SURFACE_SUPPORT_OFFSET_KM);
  }

  function getSurfaceNormal(position) { return normalFromPosition(position); }

  // Positive east is the derivative of the spherical coordinate frame with
  // respect to longitude. This avoids relying on an implicit cross-product
  // convention at spawn and keeps travel aligned with the displayed longitude.
  function getEastTangent(position) {
    const normal = normalFromPosition(position);
    let east = new BABYLON.Vector3(-normal.z, 0, normal.x);
    if (east.lengthSquared() < .000001) east = BABYLON.Axis.Z.clone();
    return east.normalize();
  }

  // North is the increasing-latitude tangent. Together these two unit vectors
  // convert a world-space tangent into the server's local map axes: X=east, Z=north.
  function getNorthTangent(position) {
    const normal = normalFromPosition(position);
    const east = getEastTangent(position);
    return BABYLON.Vector3.Cross(east, normal).normalize();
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
    const normal = new BABYLON.Vector3(Math.cos(lat) * Math.cos(lon), Math.sin(lat), Math.cos(lat) * Math.sin(lon));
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

        const positions = [], colors = [], indices = [];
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
          const distance = Math.acos(clamp(BABYLON.Vector3.Dot(build.center, normal), -1, 1)) * planetRadius;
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
          const distance = Math.acos(clamp(BABYLON.Vector3.Dot(build.center, normal), -1, 1)) * planetRadius;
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
        for (let triangleIndex = 0; triangleIndex < localPatchTriangleIndices.length; triangleIndex += 3) {
          const triangle = [];
          for (let corner = 0; corner < 3; corner++) {
            const vertex = localPatchTriangleIndices[triangleIndex + corner], offset = vertex * 3;
            triangle.push({ normal: new BABYLON.Vector3(build.vertexNormals[offset], build.vertexNormals[offset + 1], build.vertexNormals[offset + 2]), field: build.fields[vertex] });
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
          const landPolygon = clipTriangle(true);
          if (landPolygon.length >= 3) {
            const polygonIndices = landPolygon.map(vertex => appendLandVertex(vertex.normal, vertex.shoreline));
            for (let corner = 1; corner < polygonIndices.length - 1; corner++) indices.push(polygonIndices[0], polygonIndices[corner], polygonIndices[corner + 1]);
          }
          const waterPolygon = clipTriangle(false, waterClipThreshold);
          if (waterPolygon.length >= 3) {
            const polygonIndices = waterPolygon.map(vertex => appendWaterVertex(vertex.normal, vertex.shoreline));
            for (let corner = 1; corner < polygonIndices.length - 1; corner++) waterIndices.push(polygonIndices[0], polygonIndices[corner], polygonIndices[corner + 1]);
          }
        }
        // Tangent-frame orientation can differ from the source ground's
        // world-up orientation. Guarantee outward-facing triangles so the
        // default Babylon back-face culling cannot hide the entire land patch.
        if (indices.length >= 3) {
          const aIndex = indices[0] * 3, bIndex = indices[1] * 3, cIndex = indices[2] * 3;
          const a = new BABYLON.Vector3(positions[aIndex], positions[aIndex + 1], positions[aIndex + 2]);
          const b = new BABYLON.Vector3(positions[bIndex], positions[bIndex + 1], positions[bIndex + 2]);
          const c = new BABYLON.Vector3(positions[cIndex], positions[cIndex + 1], positions[cIndex + 2]);
          const face = BABYLON.Vector3.Cross(b.subtract(a), c.subtract(a));
          const radial = a.add(b).add(c).normalize();
          if (BABYLON.Vector3.Dot(face, radial) < 0) {
            for (let index = 0; index < indices.length; index += 3) {
              const swap = indices[index + 1];
              indices[index + 1] = indices[index + 2];
              indices[index + 2] = swap;
            }
          }
        }
        localPatchMesh.setVerticesData(BABYLON.VertexBuffer.PositionKind, positions, true);
        localPatchMesh.setVerticesData(BABYLON.VertexBuffer.ColorKind, colors, true);
        localPatchMesh.setIndices(indices);
        localPatchMesh.isVisible = true;
        localPatchMesh.visibility = 1;
        localPatchMesh.setEnabled(true);
        const normals = [];
        BABYLON.VertexData.ComputeNormals(positions, indices, normals);
        localPatchMesh.setVerticesData(BABYLON.VertexBuffer.NormalKind, normals, true);
        localPatchMesh.refreshBoundingInfo(true);

        if (localWaterMesh) {
          localWaterMesh.setVerticesData(BABYLON.VertexBuffer.PositionKind, waterPositions, true);
          localWaterMesh.setVerticesData(BABYLON.VertexBuffer.ColorKind, waterColors, true);
          localWaterMesh.setIndices(waterIndices);
          const localWaterNormals = [];
          BABYLON.VertexData.ComputeNormals(waterPositions, waterIndices, localWaterNormals);
          localWaterMesh.setVerticesData(BABYLON.VertexBuffer.NormalKind, localWaterNormals, true);
          localWaterMesh.refreshBoundingInfo(true);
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
          triangleCount: indices.length / 3,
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
    const source = BABYLON.MeshBuilder.CreateGround('core-local-terrain-topology-source', { width: localPatchSizeKm, height: localPatchSizeKm, subdivisions: localPatchSegments }, scene);
    const positions = source.getVerticesData(BABYLON.VertexBuffer.PositionKind);
    localPatchOffsets = new Float32Array((positions.length / 3) * 2);
    for (let i = 0, j = 0; i < positions.length; i += 3, j += 2) { localPatchOffsets[j] = positions[i]; localPatchOffsets[j + 1] = positions[i + 2]; }
    localPatchTriangleIndices = source.getIndices().slice();
    source.dispose();
    const patch = new BABYLON.Mesh('core-local-terrain-relief', scene);
    patch.material = surfaceMesh.material;
    patch.isPickable = false;
    patch.alwaysSelectAsActiveMesh = true;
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

  function waterBoundaryNormal(a, b, fieldA, fieldB, threshold) {
    let low = 0;
    let high = 1;
    const aIsWater = fieldA < threshold;
    for (let iteration = 0; iteration < 14; iteration++) {
      const middle = (low + high) * 0.5;
      const normal = BABYLON.Vector3.Lerp(a, b, middle).normalize();
      const isWater = effectiveSurfaceField(normal, surfaceField(normal).field) < threshold;
      if (isWater === aIsWater) low = middle;
      else high = middle;
    }
    return BABYLON.Vector3.Lerp(a, b, (low + high) * 0.5).normalize();
  }

  function createWaterSurface(scene) {
    // Build an ocean-only surface by clipping each planet-sphere triangle to
    // the exact same deterministic hydrographics field used by terrain.
    // This prevents a full water sphere from being visible over dry land.
    const segments = 192;
    const source = BABYLON.MeshBuilder.CreateSphere('core-ocean-topology-source', {
      diameter: planetRadius * 2, segments
    }, scene);
    const sourcePositions = source.getVerticesData(BABYLON.VertexBuffer.PositionKind);
    const sourceIndices = source.getIndices();
    const sourceNormals = new Array(sourcePositions.length / 3);
    const sourceFields = new Float32Array(sourcePositions.length / 3);
    const hydrographicsFraction = clamp(Number(terrainParameters.hydrographics_fraction ?? hydrographics), 0, 1);

    for (let vertex = 0; vertex < sourcePositions.length / 3; vertex++) {
      const offset = vertex * 3;
      const normal = new BABYLON.Vector3(sourcePositions[offset], sourcePositions[offset + 1], sourcePositions[offset + 2]).normalize();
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

    source.dispose();
    if (!indices.length) {
      waterMesh = null;
      waterBaseNormals = null;
      waterWaveWeights = null;
      return;
    }

    const water = new BABYLON.Mesh('core-low-poly-ocean', scene);
    const vertexData = new BABYLON.VertexData();
    vertexData.positions = positions;
    vertexData.indices = indices;
    vertexData.colors = colors;
    const normals = [];
    BABYLON.VertexData.ComputeNormals(positions, indices, normals);
    vertexData.normals = normals;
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
    const normals = [];
    BABYLON.VertexData.ComputeNormals(positions, waterMesh.getIndices(), normals);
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
    const mesh = BABYLON.MeshBuilder.CreateSphere('core-planetary-terrain', {
      diameter: planetRadius * 2, segments, updatable: true
    }, scene);
    const positions = mesh.getVerticesData(BABYLON.VertexBuffer.PositionKind);
    const colors = [];
    const normals = [];
    for (let i = 0; i < positions.length; i += 3) {
      const normal = new BABYLON.Vector3(positions[i], positions[i + 1], positions[i + 2]).normalize();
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
    BABYLON.VertexData.ComputeNormals(positions, mesh.getIndices(), normals);
    mesh.setVerticesData(BABYLON.VertexBuffer.NormalKind, normals);
    const material = new BABYLON.StandardMaterial('core-planetary-terrain-material', scene);
    material.diffuseColor = BABYLON.Color3.White();
    material.specularColor = new BABYLON.Color3(.025, .035, .045);
    material.specularPower = 24;
    material.vertexColor = true;
    material.useVertexColors = true;
    mesh.material = material;
    mesh.isPickable = false;
    mesh.freezeWorldMatrix();
    surfaceMesh = mesh;
    createWaterSurface(scene);

    const spawnSurface = surfaceAtNormal(spawnNormal, true);
    if (spawnSurface.water || spawnSurface.elevation <= 0) throw new Error('The selected character spawn is not on dry land.');
    const spawn = spawnNormal.scale(planetRadius + spawnSurface.elevation);
    createLocalPatch(scene, spawn);
    return { mesh, localPatch: localPatchMesh, spawnHeight: spawn.y, centerHex: spawnHex, radius: planetRadius, bounds: null };
  }

  window.CORE_PLANETARY_ENVIRONMENT = {
    load, create, updateLocalPatch, updateWater, sampleHeight, moveOnSurface, fromLocalCoordinates, toLocalCoordinates, getSurfacePosition, getSurfaceNormal, getEastTangent, getNorthTangent, getLocalMovementComponents, getCoordinates, sampleAtCoordinates, getHexAt,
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
      return planetRadius + surfaceAtNormal(normal, true).elevation + SURFACE_SUPPORT_OFFSET_KM;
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
      const terrainRadius = planetRadius + surfaceAtNormal(normal, true).elevation + SURFACE_SUPPORT_OFFSET_KM;
      const radialDistance = Math.sqrt(position.x * position.x + position.y * position.y + position.z * position.z);
      return radialDistance - terrainRadius;
    },
    get radius() { return planetRadius; },
    get spawnPosition() { const surface = surfaceAtNormal(spawnNormal, true); return spawnNormal.scale(planetRadius + surface.elevation + SURFACE_SUPPORT_OFFSET_KM); },
    get spawnHex() { return spawnHex; },
    get geography() { return planetaryGeography; },
    get terrain() { return planetaryTerrain; },
    get climate() { return planetaryClimate; }
  };
})();
