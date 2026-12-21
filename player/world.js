(() => {
  'use strict';

  const canvas = document.getElementById('worldCanvas');
  const loading = document.getElementById('worldLoading');
  const errorNode = document.getElementById('worldError');
  const coordinatesNode = document.getElementById('worldCoordinates');
  const localTimeNode = document.getElementById('worldLocalTime');
  const dayIconNode = document.getElementById('worldDayIcon');
  const dayCountNode = document.getElementById('worldDayCount');
  const motionNode = document.getElementById('worldMotionStatus');
  const overlay = document.getElementById('worldOverlay');
  const overlayTitle = document.getElementById('worldOverlayTitle');
  const overlayContent = document.getElementById('worldOverlayContent');
  const mapOverlay = document.getElementById('worldMapOverlay');
  const mapCanvas = document.getElementById('worldMapCanvas');
  const mapLocation = document.getElementById('worldMapLocation');
  const boot = window.CORE_WORLD_BOOT || {};
  if (!canvas) return;

  const showError = (message) => {
    if (loading) loading.classList.add('hidden');
    if (errorNode) {
      errorNode.textContent = message;
      errorNode.classList.remove('hidden');
    }
  };

  if (!boot.character || !boot.world || !boot.system) {
    showError('The selected character or world data is incomplete. Return to System Overview and select a world again.');
    return;
  }

  let engine;
  let scene;
  let sceneLifecycle = null;
  let coreRenderedFrameCount = 0;
  let coreRenderFailureCount = 0;
  let coreLastRenderAt = null;
  let playerRoot;
  let playerVisualRoot = null;
  let avatarMixer = null;
  let avatarThreeActions = new Map();
  let cameraMode = 'thirdPerson';
  let groundPosition = null;
  let lastReconciledPatchRevision = -1;
  let jumpHeight = 0;
  let jumpVelocity = 0;
  // Movement physics are expressed in km because planetary coordinates are km.
  // Convert 7.2 m/s and 18 m/s² to km-based units.
  const jumpImpulse = 0.0072;
  const gravityAcceleration = 0.018;
  let walkingAnimation = null;
  let runningAnimation = null;
  let idleAnimation = null;
  let swimmingAnimation = null;
  let swimmingIdleAnimation = null;
  let surveyActionAnimation = null;
  let miningActionAnimation = null;
  let actionAnimationBusy = false;
  let avatarHeadBone = null;
  let isUnderwater = false;
  let activeAnimation = null;
  let jumpStartAnimation = null;
  let jumpAirAnimation = null;
  let jumpLandAnimation = null;
  let jumpAnimationPhase = 'grounded';
  let disposed = false;
  let lastFrame = performance.now();
  let multiplayerClient = null;
  let multiplayerRoom = null;
  let lastInputSent = 0;
  let inputSequence = 0;
  let authoritativeTransform = null;
  const remotePlayers = new Map();
  const multiplayerUrl = String(boot.multiplayerUrl || '').trim();
  const multiplayerStatus = document.getElementById('worldMultiplayerStatus');
  const pressed = new Set();
  const movementKeys = new Set(['w', 'a', 's', 'd', 'arrowup', 'arrowdown', 'arrowleft', 'arrowright', 'shift', ' ', 'pageup', 'pagedown']);
  const characterAppearance = window.CORE_APPEARANCE
    ? window.CORE_APPEARANCE.normalize(boot.character.appearance)
    : { tint: /^#[0-9a-f]{6}$/i.test(String(boot.character.appearance?.tint || '')) ? String(boot.character.appearance.tint) : '#61d8e8' };
  const speedWalk = 3.2;
  const speedRun = 6.0;
  let currentHex = null;
  let mapSvg = null;
  let mapPlayerMarker = null;
  let activePanel = null;
  let menuContextActive = false;
  let menuSuspendedUiState = null;
  let currentCharacterRevision = Math.max(0, Number(boot.character?.revision || 0));
  let miningBusy = false;
  let miningStatusMessage = '';
  let latestMiningStatus = null;
  let selectedMiningCell = null;
  let selectedMiningResourceId = null;
  const surfaceNodeVisuals = new Map();
  let surfaceNodeThreeResources = null;
  let surfaceNodeVisualAnchor = null;
  let grassVisualMesh = null;
  let grassVisualAnchor = null;
  let grassLastRefreshAt = 0;
  let itemDetailsWindow = null;
  let resourceIconViewerWindow = null;
  let modelViewerWindow = null;
  let activeItemModelSource = null;
  let activeItemModelLabel = 'Item';
  let extractionWindow = null;
  let inventoryContextMenu = null;
  let inventoryStatusMessage = '';
  const itemModelEngines = new Map();
  let resourceAnalysisBusy = false;
  let inventoryStacksCache = new Map();
  let itemCatalogCache = null;
  let craftingCatalog = null;
  let craftingSelectedRecipeId = '';
  let activeCraftingToolId = '';
  let inventorySortMode = 'category-name';
  let craftingInputSelections = {};
  let craftingJob = null;
  let craftingPollTimer = null;
  let craftingShowAllSkills = false;
  let craftingStatusMessage = '';
  let craftingBusy = false;
  let windowPointerAction = null;
  const gameplayWindows = Object.create(null);
  const windowLayoutStorageKey = `core.gameplay-window-layout.v1:${String(boot.character?.id || 'anonymous')}`;
  const hotbarStorageKey = `core.gameplay-hotbar.v1:${String(boot.character?.id || 'anonymous')}`;
  let windowLayouts = {};
  let hotbarActions = Array(6).fill(null);
  const skillCatalogById = new Map();
  let skillCatalogLoadPromise = null;
  let suppressSkillActionClickUntil = 0;
  const hotbar = document.getElementById('coreHotbar');
  const hotbarSlots = document.getElementById('coreHotbarSlots');
  const diagnosticsPanel = document.getElementById('coreWorldDiagnostics');
  let developerFlyMode = false;
  let flySpeed = 45;

  try {
    const savedLayouts = window.localStorage.getItem(windowLayoutStorageKey);
    if (savedLayouts) {
      const parsedLayouts = JSON.parse(savedLayouts);
      if (parsedLayouts && typeof parsedLayouts === 'object' && !Array.isArray(parsedLayouts)) windowLayouts = parsedLayouts;
    }
  } catch (_) { windowLayouts = {}; }
  try {
    const savedHotbar = window.localStorage.getItem(hotbarStorageKey);
    if (savedHotbar) {
      const parsedHotbar = JSON.parse(savedHotbar);
      if (Array.isArray(parsedHotbar)) hotbarActions = Array.from({ length: 6 }, (_, index) => typeof parsedHotbar[index] === 'string' ? parsedHotbar[index] : null);
    }
  } catch (_) { hotbarActions = Array(6).fill(null); }

  const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
  const resourceIconMarkup = (iconPath, className = 'core-resource-icon') => {
    const path = String(iconPath || '');
    if (!/^assets\/items\/resources\/[a-z0-9/_-]+\.svg$/i.test(path)) return '';
    const root = String(boot.apiRoot || '').replace(/\/+$/, '');
    if (!root) return '';
    const urlPath = path.split('/').map(segment => encodeURIComponent(segment)).join('/');
    const version = encodeURIComponent(String(boot.version || '0.1.273'));
    const safeClass = /^[a-z0-9 _-]+$/i.test(className) ? className : 'core-resource-icon';
    return `<img class="${safeClass}" src="${escapeHtml(`${root}/${urlPath}?v=${version}`)}" alt="" aria-hidden="true" draggable="false" loading="lazy">`;
  };
  const itemIconMarkup = (itemId, definition = {}, className = 'core-resource-icon') => {
    const legacy = resourceIconMarkup(definition?.icon, className);
    if (legacy) return legacy;
    const asset = String(definition?.icon_asset || '');
    const id = String(itemId || '');
    if (!/^[a-z][a-z0-9_]{1,63}$/.test(id) || !/^items\/[a-z][a-z0-9_]{1,63}\/icon-[a-f0-9]{20}-[a-f0-9]{8}\.svg$/i.test(asset)) return '';
    const root = String(boot.apiRoot || '').replace(/\/+$/, '');
    if (!root) return '';
    const query = `item_id=${encodeURIComponent(id)}&kind=icon&v=${encodeURIComponent(asset)}`;
    const safeClass = /^[a-z0-9 _-]+$/i.test(className) ? className : 'core-resource-icon';
    return `<img class="${safeClass}" src="${escapeHtml(`${root}/api/content-item-asset.php?${query}`)}" alt="" aria-hidden="true" draggable="false" loading="lazy">`;
  };
  function alignUpToSurface(normal) {
    if (normal?.isVector3 && window.CORE_THREE_RENDERER?.THREE) {
      const THREE = window.CORE_THREE_RENDERER.THREE;
      return new THREE.Quaternion().setFromUnitVectors(new THREE.Vector3(0, 1, 0), normal.clone().normalize());
    }
    const target = normal.clone().normalize();
    const up = BABYLON.Axis.Y;
    const dot = Math.max(-1, Math.min(1, BABYLON.Vector3.Dot(up, target)));
    if (dot > 0.999999) return BABYLON.Quaternion.Identity();
    if (dot < -0.999999) return BABYLON.Quaternion.RotationAxis(BABYLON.Axis.X, Math.PI);
    const axis = BABYLON.Vector3.Cross(up, target).normalize();
    return BABYLON.Quaternion.RotationAxis(axis, Math.acos(dot));
  }
  function orientCharacterToSurface(normal, heading) {
    if (normal?.isVector3 && heading?.isVector3 && window.CORE_THREE_RENDERER?.THREE) {
      const THREE = window.CORE_THREE_RENDERER.THREE;
      const up = normal.clone().normalize();
      const forward = heading.clone().addScaledVector(up, -heading.dot(up));
      if (forward.lengthSq() < 0.000001) forward.set(0, 0, 1).addScaledVector(up, -up.z);
      forward.normalize();
      const right = new THREE.Vector3().crossVectors(up, forward).normalize();
      const correctedForward = new THREE.Vector3().crossVectors(right, up).normalize();
      const basis = new THREE.Matrix4().makeBasis(right, up, correctedForward);
      return new THREE.Quaternion().setFromRotationMatrix(basis);
    }
    const up = normal.clone().normalize();
    const forward = heading.clone().subtract(up.scale(BABYLON.Vector3.Dot(heading, up)));
    if (forward.lengthSquared() < 0.000001) {
      forward.copyFrom(BABYLON.Axis.Z).subtractInPlace(up.scale(BABYLON.Vector3.Dot(BABYLON.Axis.Z, up)));
    }
    forward.normalize();
    const right = BABYLON.Vector3.Cross(up, forward).normalize();
    const correctedForward = BABYLON.Vector3.Cross(right, up).normalize();
    const basis = BABYLON.Matrix.FromValues(
      right.x, right.y, right.z, 0,
      up.x, up.y, up.z, 0,
      correctedForward.x, correctedForward.y, correctedForward.z, 0,
      0, 0, 0, 1
    );
    return BABYLON.Quaternion.FromRotationMatrix(basis);
  }
  function rotateVectorBetweenNormals(vector, fromNormal, toNormal) {
    if (vector?.isVector3 && fromNormal?.isVector3 && toNormal?.isVector3 && window.CORE_THREE_RENDERER?.THREE) {
      const THREE = window.CORE_THREE_RENDERER.THREE;
      const from = fromNormal.clone().normalize();
      const to = toNormal.clone().normalize();
      const dot = Math.max(-1, Math.min(1, from.dot(to)));
      if (dot > 0.999999) return vector.clone();
      let axis = new THREE.Vector3().crossVectors(from, to);
      if (axis.lengthSq() < 0.000001) axis.crossVectors(from, Math.abs(from.x) < .8 ? new THREE.Vector3(1, 0, 0) : new THREE.Vector3(0, 0, 1));
      axis.normalize();
      return vector.clone().applyAxisAngle(axis, Math.acos(dot));
    }
    const from = fromNormal.clone().normalize();
    const to = toNormal.clone().normalize();
    const dot = Math.max(-1, Math.min(1, BABYLON.Vector3.Dot(from, to)));
    if (dot > 0.999999) return vector.clone();
    let axis = BABYLON.Vector3.Cross(from, to);
    if (axis.lengthSquared() < 0.000001) {
      axis = BABYLON.Vector3.Cross(from, Math.abs(from.x) < 0.8 ? BABYLON.Axis.X : BABYLON.Axis.Z);
    }
    axis.normalize();
    const rotation = BABYLON.Matrix.RotationAxis(axis, Math.acos(dot));
    return BABYLON.Vector3.TransformNormal(vector, rotation);
  }

  function positionCameraAboveSurface(camera, target, normal, previousNormal = null) {
    if (target?.isVector3 && normal?.isVector3 && window.CORE_THREE_RENDERER?.THREE) {
      const THREE = window.CORE_THREE_RENDERER.THREE;
      const surfaceUp = normal.clone().normalize();
      let offset;
      if (previousNormal?.isVector3) {
        const previousTarget = camera._coreTarget?.clone?.() || target.clone();
        const currentOffset = camera.position.clone().sub(previousTarget);
        offset = rotateVectorBetweenNormals(currentOffset, previousNormal, surfaceUp);
      } else {
        let forward = playerRoot?.quaternion
          ? rotateVectorByQuaternion(new THREE.Vector3(0, 0, 1), playerRoot.quaternion)
          : new THREE.Vector3(0, 0, 1);
        forward.addScaledVector(surfaceUp, -forward.dot(surfaceUp));
        if (forward.lengthSq() < 0.0001) {
          forward = window.CORE_PLANETARY_ENVIRONMENT?.getEastTangent?.(target) || new THREE.Vector3(0, 0, 1);
          forward.addScaledVector(surfaceUp, -forward.dot(surfaceUp));
        }
        forward.normalize();
        offset = surfaceUp.clone().multiplyScalar(0.0032).addScaledVector(forward, -0.0068);
      }
      camera.up.copy(surfaceUp);
      if (cameraMode === 'firstPerson' || camera._coreFirstPersonMode === true) {
        const facingDirection = playerRoot?.quaternion
          ? rotateVectorByQuaternion(new THREE.Vector3(0, 0, 1), playerRoot.quaternion).normalize()
          : new THREE.Vector3(0, 0, 1);
        const cameraLook = target.clone().sub(camera.position).normalize();
        const verticalLook = Math.max(-0.985, Math.min(0.985, cameraLook.dot(surfaceUp)));
        const pitch = Math.asin(verticalLook);
        const lookDirection = facingDirection.multiplyScalar(Math.cos(pitch))
          .addScaledVector(surfaceUp, Math.sin(pitch)).normalize();
        const eye = groundPosition.clone().addScaledVector(surfaceUp, 0.00162);
        camera.position.copy(eye).addScaledVector(lookDirection, -0.00025);
        camera._coreTarget = eye.clone().add(lookDirection);
        camera.lookAt(camera._coreTarget);
        camera.updateMatrixWorld();
        return;
      }
      const radialOffset = offset.dot(surfaceUp);
      if (radialOffset < 0.0025) offset.addScaledVector(surfaceUp, 0.0025 - radialOffset);
      const cameraPosition = target.clone().add(offset);
      const cameraNormal = window.CORE_PLANETARY_ENVIRONMENT.getSurfaceNormal(cameraPosition);
      const cameraCoordinates = window.CORE_PLANETARY_ENVIRONMENT.getCoordinates(cameraPosition);
      const cameraTerrain = window.CORE_PLANETARY_ENVIRONMENT.sampleAtCoordinates(cameraCoordinates.latitude, cameraCoordinates.longitude);
      const minimumCameraRadius = window.CORE_PLANETARY_ENVIRONMENT.radius + cameraTerrain.elevation + 0.002;
      if (cameraPosition.dot(cameraNormal) < minimumCameraRadius) cameraPosition.copy(cameraNormal).multiplyScalar(minimumCameraRadius);
      camera.position.copy(cameraPosition);
      camera._coreTarget = target.clone();
      camera.lookAt(camera._coreTarget);
      camera.updateMatrixWorld();
      return;
    }
    const surfaceUp = normal.clone().normalize();
    let offset;
    if (previousNormal) {
      const previousTarget = camera.getTarget().clone();
      const currentOffset = camera.position.subtract(previousTarget);
      offset = rotateVectorBetweenNormals(currentOffset, previousNormal, surfaceUp);
    } else {
      let forward = playerRoot?.rotationQuaternion
        ? rotateVectorByQuaternion(BABYLON.Axis.Z, playerRoot.rotationQuaternion)
        : BABYLON.Axis.Z.clone();
      forward.subtractInPlace(surfaceUp.scale(BABYLON.Vector3.Dot(forward, surfaceUp)));
      if (forward.lengthSquared() < 0.0001) {
        forward = window.CORE_PLANETARY_ENVIRONMENT?.getEastTangent?.(target) || BABYLON.Axis.Z.clone();
        forward.subtractInPlace(surfaceUp.scale(BABYLON.Vector3.Dot(forward, surfaceUp)));
      }
      forward.normalize();
      offset = surfaceUp.scale(0.0032).subtract(forward.scale(0.0068));
    }
    if (cameraMode === 'firstPerson' || camera._coreFirstPersonMode === true) {
      const surfaceNormal = surfaceUp.clone();
      camera.upVector = surfaceNormal.clone();
      const facingDirection = playerRoot?.rotationQuaternion
        ? rotateVectorByQuaternion(BABYLON.Axis.Z, playerRoot.rotationQuaternion).normalize()
        : BABYLON.Axis.Z.clone();
      const cameraLook = camera.getTarget().subtract(camera.position).normalize();
      const verticalLook = Math.max(-0.985, Math.min(0.985, BABYLON.Vector3.Dot(cameraLook, surfaceNormal)));
      const pitch = Math.asin(verticalLook);
      const lookDirection = facingDirection.scale(Math.cos(pitch)).add(surfaceNormal.scale(Math.sin(pitch))).normalize();
      const eye = groundPosition.add(surfaceNormal.scale(0.00162));
      camera.setTarget(eye.add(lookDirection));
      camera.setPosition(eye.subtract(lookDirection.scale(0.00025)));
      return;
    }
    const radialOffset = BABYLON.Vector3.Dot(offset, surfaceUp);
    if (radialOffset < 0.0025) offset.addInPlace(surfaceUp.scale(0.0025 - radialOffset));
    camera.upVector = surfaceUp.clone();
    camera.setTarget(target);
    const cameraPosition = target.add(offset);
    const cameraNormal = window.CORE_PLANETARY_ENVIRONMENT.getSurfaceNormal(cameraPosition);
    const cameraCoordinates = window.CORE_PLANETARY_ENVIRONMENT.getCoordinates(cameraPosition);
    const cameraTerrain = window.CORE_PLANETARY_ENVIRONMENT.sampleAtCoordinates(cameraCoordinates.latitude, cameraCoordinates.longitude);
    const minimumCameraRadius = window.CORE_PLANETARY_ENVIRONMENT.radius + cameraTerrain.elevation + 0.002;
    if (BABYLON.Vector3.Dot(cameraPosition, cameraNormal) < minimumCameraRadius) {
      cameraPosition.copyFrom(cameraNormal.scale(minimumCameraRadius));
    }
    camera.setPosition(cameraPosition);
  }

  function keepCameraAboveTerrain(camera) {
    if (!camera || camera._coreFirstPersonMode === true || !window.CORE_PLANETARY_ENVIRONMENT) return;
    const position = camera.position;
    const normal = window.CORE_PLANETARY_ENVIRONMENT.getSurfaceNormal(position);
    const coordinates = window.CORE_PLANETARY_ENVIRONMENT.getCoordinates(position);
    const terrain = window.CORE_PLANETARY_ENVIRONMENT.sampleAtCoordinates(coordinates.latitude, coordinates.longitude);
    const minimumRadius = window.CORE_PLANETARY_ENVIRONMENT.radius + terrain.elevation + 0.002;
    if (position?.isVector3) {
      if (position.dot(normal) < minimumRadius) {
        camera.position.copy(normal).multiplyScalar(minimumRadius);
        camera.lookAt(camera._coreTarget || new window.CORE_THREE_RENDERER.THREE.Vector3());
        camera.updateMatrixWorld();
      }
      return;
    }
    const radialDistance = BABYLON.Vector3.Dot(position, normal);
    if (radialDistance < minimumRadius) camera.setPosition(normal.scale(minimumRadius));
  }

  function getGameplayPanelElement() {
    return overlay?.querySelector('.world-overlay-panel') || null;
  }
  function saveWindowLayout(panelKey, panel) {
    if (!panelKey || !panel) return;
    const rect = panel.getBoundingClientRect();
    const previous = windowLayouts[panelKey] && typeof windowLayouts[panelKey] === 'object' ? windowLayouts[panelKey] : {};
    windowLayouts[panelKey] = {
      left: Math.round(rect.left), top: Math.round(rect.top), width: Math.round(rect.width),
      height: panel.style.height ? Math.round(rect.height) : (Number(previous.height) || null)
    };
    try { window.localStorage.setItem(windowLayoutStorageKey, JSON.stringify(windowLayouts)); } catch (_) {}
  }
  function ensureWindowChrome(panel) {
    if (!panel || panel.querySelector('.world-window-resize-handle')) return;
    const handle = document.createElement('button');
    handle.type = 'button';
    handle.className = 'world-window-resize-handle';
    handle.setAttribute('aria-label', 'Resize gameplay window');
    handle.title = 'Drag to resize';
    handle.textContent = '◢';
    panel.append(handle);
  }
  function applyWindowLayout(panelKey) {
    const panel = getGameplayPanelElement();
    if (!panel || !overlay?.classList.contains('world-overlay-docked')) return;
    ensureWindowChrome(panel);
    panel.dataset.windowKey = panelKey;
    const defaults = { skills: 326, mining: 356, inventory: 404 };
    const maxWidth = Math.max(260, window.innerWidth - 24);
    const width = Math.max(260, Math.min(maxWidth, Number(defaults[panelKey]) || 326));
    panel.style.width = `${width}px`; panel.style.height = ''; panel.style.left = ''; panel.style.top = ''; panel.style.right = '';
    const saved = windowLayouts[panelKey];
    if (!saved || typeof saved !== 'object') return;
    const savedWidth = Number(saved.width), savedHeight = Number(saved.height), storedLeft = Number(saved.left), storedTop = Number(saved.top);
    if (Number.isFinite(savedWidth)) panel.style.width = `${Math.max(260, Math.min(maxWidth, savedWidth))}px`;
    if (Number.isFinite(savedHeight) && savedHeight >= 170) panel.style.height = `${Math.min(window.innerHeight - 24, savedHeight)}px`;
    if (Number.isFinite(storedLeft) && Number.isFinite(storedTop)) {
      const actualWidth = panel.getBoundingClientRect().width || width;
      const actualHeight = panel.getBoundingClientRect().height || 260;
      panel.style.left = `${Math.max(8, Math.min(window.innerWidth - actualWidth - 8, storedLeft))}px`;
      panel.style.top = `${Math.max(58, Math.min(window.innerHeight - actualHeight - 8, storedTop))}px`;
      panel.style.right = 'auto';
    }
  }
  function applyFloatingWindowLayout(panelKey, panel, defaults = {}) {
    if (!panel) return;
    ensureWindowChrome(panel);
    panel.dataset.windowKey = panelKey;
    const width = Math.max(280, Math.min(window.innerWidth - 24, Number(defaults.width) || 350));
    panel.style.width = `${width}px`;
    panel.style.height = '';
    panel.style.left = Number.isFinite(Number(defaults.left)) ? `${Math.max(8, Math.min(window.innerWidth - width - 8, Number(defaults.left)))}px` : '';
    panel.style.top = `${Number(defaults.top) || 104}px`;
    panel.style.right = Number.isFinite(Number(defaults.left)) ? 'auto' : `${Number(defaults.right) || 370}px`;
    const defaultHeight = Number(defaults.height);
    if (Number.isFinite(defaultHeight) && defaultHeight >= 150) panel.style.height = `${Math.min(window.innerHeight - 24, defaultHeight)}px`;
    const saved = windowLayouts[panelKey];
    if (!saved || typeof saved !== 'object') return;
    const savedWidth = Number(saved.width), savedHeight = Number(saved.height), storedLeft = Number(saved.left), storedTop = Number(saved.top);
    if (Number.isFinite(savedWidth)) panel.style.width = `${Math.max(280, Math.min(window.innerWidth - 24, savedWidth))}px`;
    if (Number.isFinite(savedHeight) && savedHeight >= 150) panel.style.height = `${Math.min(window.innerHeight - 24, savedHeight)}px`;
    if (Number.isFinite(storedLeft) && Number.isFinite(storedTop)) {
      const rectWidth = panel.getBoundingClientRect().width || width;
      const rectHeight = panel.getBoundingClientRect().height || 240;
      panel.style.left = `${Math.max(8, Math.min(window.innerWidth - rectWidth - 8, storedLeft))}px`;
      panel.style.top = `${Math.max(58, Math.min(window.innerHeight - rectHeight - 8, storedTop))}px`;
      panel.style.right = 'auto';
    }
  }
  function installWindowPointerHandlers() {
    if (document.documentElement.dataset.coreWindowHandlersInstalled === 'true') return;
    document.documentElement.dataset.coreWindowHandlersInstalled = 'true';
    document.addEventListener('pointerdown', event => {
      const panel = event.target.closest?.('.world-overlay-docked .world-overlay-panel, .world-floating-window');
      if (!panel) return;
      const resizeHandle = event.target.closest('.world-window-resize-handle');
      const dragHandle = event.target.closest('.world-overlay-heading, .world-floating-window-heading');
      if (!resizeHandle && !dragHandle) return;
      if (dragHandle && event.target.closest('button, a, input, select, textarea')) return;
      const rect = panel.getBoundingClientRect();
      windowPointerAction = {
        mode: resizeHandle ? 'resize' : 'move', pointerId: event.pointerId,
        startX: event.clientX, startY: event.clientY, left: rect.left, top: rect.top,
        width: rect.width, height: rect.height, panel, key: panel.dataset.windowKey || activePanel || 'floating-window'
      };
      panel.classList.add(resizeHandle ? 'is-resizing' : 'is-moving');
      try { event.target.setPointerCapture(event.pointerId); } catch (_) {}
      event.preventDefault();
    }, true);
    window.addEventListener('pointermove', event => {
      const action = windowPointerAction;
      if (!action || event.pointerId !== action.pointerId) return;
      const dx = event.clientX - action.startX, dy = event.clientY - action.startY;
      if (action.mode === 'move') {
        const width = action.panel.getBoundingClientRect().width, height = action.panel.getBoundingClientRect().height;
        action.panel.style.left = `${Math.max(8, Math.min(window.innerWidth - width - 8, action.left + dx))}px`;
        action.panel.style.top = `${Math.max(58, Math.min(window.innerHeight - height - 8, action.top + dy))}px`;
        action.panel.style.right = 'auto';
      } else {
        action.panel.style.width = `${Math.max(260, Math.min(window.innerWidth - action.left - 8, action.width + dx))}px`;
        action.panel.style.height = `${Math.max(150, Math.min(window.innerHeight - action.top - 8, action.height + dy))}px`;
      }
    });
    const finishGesture = event => {
      const action = windowPointerAction;
      if (!action || (event && event.pointerId !== action.pointerId)) return;
      action.panel.classList.remove('is-moving', 'is-resizing');
      saveWindowLayout(action.key, action.panel);
      windowPointerAction = null;
    };
    window.addEventListener('pointerup', finishGesture);
    window.addEventListener('pointercancel', finishGesture);
    window.addEventListener('resize', () => {
      document.querySelectorAll('.world-overlay-docked .world-overlay-panel, .world-floating-window:not(.hidden)').forEach(panel => {
        const rect = panel.getBoundingClientRect();
        if (rect.right > window.innerWidth - 8) panel.style.left = `${Math.max(8, window.innerWidth - rect.width - 8)}px`;
        if (rect.bottom > window.innerHeight - 8) panel.style.top = `${Math.max(58, window.innerHeight - rect.height - 8)}px`;
        if (panel.style.left) saveWindowLayout(panel.dataset.windowKey || activePanel || 'floating-window', panel);
      });
    });
  }
  function ensureItemDetailsWindow() {
    if (itemDetailsWindow?.isConnected) return itemDetailsWindow;
    const panel = document.createElement('section');
    panel.id = 'worldItemDetailsWindow';
    panel.className = 'world-floating-window hidden';
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'false');
    panel.setAttribute('aria-label', 'Inventory item details');
    panel.setAttribute('tabindex', '-1');
    panel.innerHTML = `<div class="world-floating-window-heading"><div><span class="eyebrow">CORE · INVENTORY</span><h2 id="worldItemDetailsTitle">Item Details</h2></div><button type="button" class="world-overlay-close" data-item-window-close aria-label="Close item details">×</button></div><div class="world-floating-window-content" id="worldItemDetailsBody"></div>`;
    document.body.append(panel);
    panel.dataset.windowKey = 'inventory-item-details';
    panel.addEventListener('pointerdown', () => { panel.style.zIndex = '1205'; }, true);
    panel.addEventListener('click', event => {
      if (event.target.closest('[data-item-window-close]')) { disposeItemModelCanvas('worldInventoryItemModelPreview'); panel.classList.add('hidden'); return; }
      const analyzeButton = event.target.closest('[data-resource-analyze]');
      if (analyzeButton) runResourceAnalysis(analyzeButton.dataset.resourceAnalyze || '');
      if (event.target.closest('[data-item-model-open]')) openInventoryItemModelViewer();
    });
    itemDetailsWindow = panel;
    installWindowPointerHandlers();
    applyFloatingWindowLayout('inventory-item-details', panel, { width: 360, top: 108, right: 380 });
    return panel;
  }
  function ensureResourceIconViewerWindow() {
    if (resourceIconViewerWindow?.isConnected) return resourceIconViewerWindow;
    const panel = document.createElement('section');
    panel.id = 'worldResourceIconViewerWindow';
    panel.className = 'world-floating-window world-resource-icon-viewer-window hidden';
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'false');
    panel.setAttribute('aria-label', 'Resource icon viewer');
    panel.setAttribute('tabindex', '-1');
    panel.innerHTML = `<div class="world-floating-window-heading"><div><span class="eyebrow">CORE · RESOURCE ART</span><h2 id="worldResourceIconViewerTitle">Resource Icon</h2></div><button type="button" class="world-overlay-close" data-resource-icon-close aria-label="Close resource icon viewer">×</button></div><div class="world-floating-window-content world-resource-icon-viewer-stage" id="worldResourceIconViewerStage"></div>`;
    document.body.append(panel);
    panel.dataset.windowKey = 'resource-icon-viewer';
    panel.addEventListener('pointerdown', () => raiseGameplayWindow(panel), true);
    panel.addEventListener('click', event => {
      if (event.target.closest('[data-resource-icon-close]')) panel.classList.add('hidden');
    });
    resourceIconViewerWindow = panel;
    installWindowPointerHandlers();
    applyFloatingWindowLayout('resource-icon-viewer', panel, { width: 420, height: 430, top: 120, right: 430 });
    return panel;
  }
  function openResourceIconViewer(itemId) {
    const item = inventoryStacksCache.get(itemId);
    if (!item?.icon_path && !item?.icon_asset) return;
    const panel = ensureResourceIconViewerWindow();
    const stage = panel.querySelector('#worldResourceIconViewerStage');
    const title = panel.querySelector('#worldResourceIconViewerTitle');
    const markup = itemIconMarkup(item.item_id, item.definition || { icon: item.icon_path, icon_asset: item.icon_asset }, 'world-resource-icon-viewer-image');
    if (!markup || !stage || !title) return;
    title.textContent = item.label || 'Resource Icon';
    stage.innerHTML = markup;
    const image = stage.querySelector('img');
    if (image) {
      image.alt = item.label || 'Resource icon';
      image.removeAttribute('aria-hidden');
      image.loading = 'eager';
      image.draggable = false;
    }
    panel.classList.remove('hidden');
    raiseGameplayWindow(panel);
  }
  function ensureModelViewerWindow() {
    if (modelViewerWindow?.isConnected) return modelViewerWindow;
    const panel = document.createElement('section');
    panel.id = 'worldItemModelViewerWindow';
    panel.className = 'world-floating-window world-item-model-viewer hidden';
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'false');
    panel.setAttribute('aria-label', '3D item viewer');
    panel.innerHTML = `<div class="world-floating-window-heading"><div><span class="eyebrow">CORE · 3D ITEM VIEWER</span><h2 id="worldItemModelViewerTitle">Item</h2></div><button type="button" class="world-overlay-close" data-model-viewer-close aria-label="Close 3D viewer">×</button></div><div class="world-floating-window-content world-item-model-stage"><canvas id="worldItemModelViewerCanvas" aria-label="Interactive 3D model. Drag to rotate and scroll to zoom."></canvas><p>Drag to rotate · Scroll to zoom</p></div>`;
    document.body.append(panel);
    panel.dataset.windowKey = 'inventory-item-model-viewer';
    panel.addEventListener('pointerdown', () => raiseGameplayWindow(panel), true);
    panel.addEventListener('click', event => {
      if (event.target.closest('[data-model-viewer-close]')) { disposeItemModelCanvas('worldItemModelViewerCanvas'); panel.classList.add('hidden'); }
    });
    modelViewerWindow = panel;
    installWindowPointerHandlers();
    applyFloatingWindowLayout('inventory-item-model-viewer', panel, { width: 560, height: 520, top: 90, right: 90 });
    return panel;
  }
  function disposeItemModelCanvas(canvasId) {
    const entry = itemModelEngines.get(canvasId);
    if (!entry) return;
    entry.disposed = true;
    if (entry.frame) cancelAnimationFrame(entry.frame);
    entry.resizeObserver?.disconnect();
    entry.canvas?.removeEventListener('pointerdown', entry.onPointerDown);
    entry.canvas?.removeEventListener('pointermove', entry.onPointerMove);
    entry.canvas?.removeEventListener('pointerup', entry.onPointerUp);
    entry.canvas?.removeEventListener('pointercancel', entry.onPointerUp);
    entry.canvas?.removeEventListener('wheel', entry.onWheel);
    try {
      entry.scene?.traverse(object => {
        object.geometry?.dispose?.();
        const materials = Array.isArray(object.material) ? object.material : (object.material ? [object.material] : []);
        materials.forEach(material => {
          for (const value of Object.values(material)) if (value?.isTexture) value.dispose();
          material.dispose?.();
        });
      });
      entry.renderer?.dispose();
    } catch (_) {}
    itemModelEngines.delete(canvasId);
  }
  async function renderInventoryItemModel(canvasId, modelSource, large = false) {
    disposeItemModelCanvas(canvasId);
    const canvas = document.getElementById(canvasId);
    if (!canvas || !modelSource) return;
    const stage = canvas.parentElement;
    try {
      const [{ Scene, Color, PerspectiveCamera, WebGLRenderer, HemisphereLight, DirectionalLight, Box3, Vector3, Group, MathUtils }, { GLTFLoader }] = await Promise.all([
        import('../assets/vendor/three/0.170.0/three.module.js'),
        import('../assets/vendor/three/0.170.0/examples/jsm/loaders/GLTFLoader.js')
      ]);
      if (!canvas.isConnected) return;
      const scene = new Scene();
      scene.background = new Color(0x07101a);
      const camera = new PerspectiveCamera(38, 1, 0.001, 10000);
      const renderer = new WebGLRenderer({ canvas, antialias: true, alpha: false, powerPreference: 'high-performance' });
      renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
      renderer.outputColorSpace = 'srgb';
      scene.add(new HemisphereLight(0xc9e2ff, 0x26303a, 1.55));
      const key = new DirectionalLight(0xffffff, 2.1);
      key.position.set(3, 5, 4);
      scene.add(key);
      const fill = new DirectionalLight(0x8eafd8, 0.65);
      fill.position.set(-4, 1, -3);
      scene.add(fill);
      const root = new Group();
      scene.add(root);
      const entry = { canvas, scene, camera, renderer, root, disposed: false, frame: 0, radius: 3, theta: -Math.PI / 2, phi: Math.PI / 2.35, target: new Vector3() };
      itemModelEngines.set(canvasId, entry);
      const loader = new GLTFLoader();
      let modelUrl = '';
      if (modelSource.kind === 'uploaded') modelUrl = String(modelSource.url || '');
      else if (modelSource.kind === 'legacy') modelUrl = `${String(boot.apiRoot || '').replace(/\/$/, '')}/${String(modelSource.path || '').replace(/^\/+/, '')}`;
      if (!modelUrl) throw new Error('The model URL is invalid.');
      const gltf = await loader.loadAsync(modelUrl);
      if (entry.disposed || itemModelEngines.get(canvasId) !== entry) {
        gltf.scene.traverse(object => { object.geometry?.dispose?.(); });
        return;
      }
      root.add(gltf.scene);
      root.updateMatrixWorld(true);
      const bounds = new Box3().setFromObject(root);
      if (bounds.isEmpty()) throw new Error('The 3D model contains no visible mesh.');
      const center = bounds.getCenter(new Vector3());
      const sizeVector = bounds.getSize(new Vector3());
      const size = Math.max(sizeVector.x, sizeVector.y, sizeVector.z, 0.1);
      root.position.sub(center);
      entry.radius = Math.max(1.2, size * (large ? 2.4 : 2.8));
      const minRadius = size * 0.65;
      const maxRadius = size * 12;
      const updateCamera = () => {
        entry.radius = MathUtils.clamp(entry.radius, minRadius, maxRadius);
        entry.phi = MathUtils.clamp(entry.phi, 0.12, Math.PI - 0.12);
        const sinPhi = Math.sin(entry.phi);
        camera.position.set(
          entry.target.x + entry.radius * sinPhi * Math.cos(entry.theta),
          entry.target.y + entry.radius * Math.cos(entry.phi),
          entry.target.z + entry.radius * sinPhi * Math.sin(entry.theta)
        );
        camera.lookAt(entry.target);
      };
      updateCamera();
      let pointer = null;
      entry.onPointerDown = event => {
        if (event.button !== 0) return;
        pointer = { x: event.clientX, y: event.clientY };
        canvas.setPointerCapture?.(event.pointerId);
      };
      entry.onPointerMove = event => {
        if (!pointer) return;
        entry.theta -= (event.clientX - pointer.x) * 0.008;
        entry.phi -= (event.clientY - pointer.y) * 0.008;
        pointer = { x: event.clientX, y: event.clientY };
        updateCamera();
      };
      entry.onPointerUp = () => { pointer = null; };
      entry.onWheel = event => {
        event.preventDefault();
        entry.radius *= Math.exp(Math.sign(event.deltaY) * Math.min(Math.abs(event.deltaY), 240) * 0.0015);
        updateCamera();
      };
      canvas.addEventListener('pointerdown', entry.onPointerDown);
      canvas.addEventListener('pointermove', entry.onPointerMove);
      canvas.addEventListener('pointerup', entry.onPointerUp);
      canvas.addEventListener('pointercancel', entry.onPointerUp);
      canvas.addEventListener('wheel', entry.onWheel, { passive: false });
      const resize = () => {
        if (entry.disposed || !canvas.isConnected) return;
        const rect = canvas.getBoundingClientRect();
        const width = Math.max(1, Math.floor(rect.width || canvas.clientWidth || 1));
        const height = Math.max(1, Math.floor(rect.height || canvas.clientHeight || 1));
        renderer.setSize(width, height, false);
        camera.aspect = width / height;
        camera.updateProjectionMatrix();
      };
      entry.resizeObserver = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(resize) : null;
      entry.resizeObserver?.observe(canvas);
      resize();
      const render = () => {
        if (entry.disposed) return;
        entry.frame = requestAnimationFrame(render);
        renderer.render(scene, camera);
      };
      render();
    } catch (error) {
      const entry = itemModelEngines.get(canvasId);
      if (entry) disposeItemModelCanvas(canvasId);
      if (stage) {
        let message = stage.querySelector('.world-item-model-error');
        if (!message) { message = document.createElement('p'); message.className = 'world-item-model-error'; stage.append(message); }
        message.textContent = `3D model could not be loaded: ${String(error?.message || error)}`;
      }
      console.error('CORE Three.js inventory model preview failed.', error);
    }
  }
  function openInventoryItemModelViewer() {
    if (!activeItemModelSource) return;
    const panel = ensureModelViewerWindow();
    panel.querySelector('#worldItemModelViewerTitle').textContent = activeItemModelLabel;
    panel.classList.remove('hidden');
    raiseGameplayWindow(panel);
    renderInventoryItemModel('worldItemModelViewerCanvas', activeItemModelSource, true);
  }
  function itemModelSource(itemId, definition = {}, item = {}) {
    const uploaded = String(definition?.model_asset || '');
    if (/^items\/[a-z][a-z0-9_]{1,63}\/model-[a-f0-9]{20}-[a-f0-9]{8}\.glb$/i.test(uploaded) && /^[a-z][a-z0-9_]{1,63}$/.test(String(itemId || ''))) {
      const root = String(boot.apiRoot || '').replace(/\/+$/, '');
      return { kind: 'uploaded', url: `${root}/api/content-item-asset.php?item_id=${encodeURIComponent(itemId)}&kind=model&v=${encodeURIComponent(uploaded)}` };
    }
    const legacy = String(item?.model || definition?.model || '');
    if (/^(assets\/[a-z0-9/_-]+\.glb)$/i.test(legacy)) return { kind: 'legacy', path: legacy };
    return null;
  }

  function toggleGameplayWindow(key, openWindow) {
    const panel = gameplayWindows[key]?.panel;
    if (panel?.isConnected && !panel.classList.contains('hidden')) {
      panel.classList.add('hidden');
      return;
    }
    openWindow();
  }

  function setHotbarVisible(visible) {
    if (!hotbar) return;
    hotbar.classList.toggle('is-hidden', !visible);
    hotbar.setAttribute('aria-hidden', visible ? 'false' : 'true');
  }
  function hideGameplayWindows() {
    Object.values(gameplayWindows).forEach(entry => entry?.panel?.classList.add('hidden'));
    itemDetailsWindow?.classList.add('hidden');
    resourceIconViewerWindow?.classList.add('hidden');
    extractionWindow?.classList.add('hidden');
    modelViewerWindow?.classList.add('hidden');
    disposeItemModelCanvas('worldInventoryItemModelPreview');
    disposeItemModelCanvas('worldItemModelViewerCanvas');
    closeInventoryContextMenu();
  }
  function raiseGameplayWindow(panel) {
    if (!panel || overlay?.classList.contains('world-overlay-game-menu')) return;
    const visible = [...document.querySelectorAll('.world-floating-window:not(.hidden)')];
    const highest = visible.reduce((max, node) => Math.max(max, Number(node.style.zIndex) || 1200), 1200);
    panel.style.zIndex = String(Math.min(1990, highest + 1));
  }
  function createGameplayWindow(key, title, defaults = {}) {
    if (gameplayWindows[key]?.panel?.isConnected) return gameplayWindows[key];
    const panel = document.createElement('section');
    panel.className = 'world-floating-window world-gameplay-floating-window hidden';
    panel.dataset.windowKey = key;
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'false');
    panel.setAttribute('aria-label', title);
    panel.setAttribute('tabindex', '-1');
    const safeKey = String(key).replace(/[^a-z0-9_-]/gi, '-');
    panel.innerHTML = `<div class="world-floating-window-heading"><div><span class="eyebrow">CORE · GAMEPLAY</span><h2 id="worldWindowTitle-${safeKey}">${escapeHtml(title)}</h2></div><button type="button" class="world-overlay-close" data-gameplay-window-close aria-label="Close ${escapeHtml(title)}">×</button></div><div class="world-floating-window-content" data-gameplay-window-content></div>`;
    document.body.append(panel);
    const entry = { panel, content: panel.querySelector('[data-gameplay-window-content]'), title, defaults };
    gameplayWindows[key] = entry;
    panel.addEventListener('pointerdown', () => raiseGameplayWindow(panel), true);
    panel.addEventListener('click', event => {
      if (event.target.closest('[data-gameplay-window-close]')) { panel.classList.add('hidden'); return; }
      if (key === 'character' && event.target.closest('[data-character-view-skills]')) {
        showSkills();
        return;
      }
      if (key === 'skills') {
        const skillButton = event.target.closest('button[data-skill-id]');
        if (skillButton) {
          if (Date.now() < suppressSkillActionClickUntil) return;
          runSkillClickBehavior(skillButton.dataset.skillId || '', skillButton.dataset.skillClickBehavior || 'open_skill_details', skillButton.dataset.skillClickTarget || '', skillButton.dataset.skillClickAction || '');
        }
      }
      if (key === 'inventory') {
        if (event.target.closest('[data-inventory-stack]')) { runInventoryStack(); return; }
        if (event.target.closest('[data-inventory-sort]')) { sortInventoryView(); return; }
        const inventoryCell = event.target.closest('[data-inventory-item]');
        if (inventoryCell) {
          inventorySelectedItemId = inventoryCell.dataset.inventoryItem || null;
          const clickedItem = inventoryStacksCache.get(inventorySelectedItemId);
          if (clickedItem && String(clickedItem.definition?.category || clickedItem.instance?.category || '').toLowerCase() === 'tool') { openCraftingForTool(clickedItem); return; }
          if (event.detail >= 2 && inventorySelectedItemId) {
            event.preventDefault();
            event.stopPropagation();
            if (event.target.closest('.world-inventory-resource-icon')) openResourceIconViewer(inventorySelectedItemId);
            else openInventoryItemDetails(inventorySelectedItemId);
            return;
          }
          entry.content.querySelectorAll('[data-inventory-item]').forEach(node => {
            const selected = node === inventoryCell;
            node.classList.toggle('is-selected', selected);
            node.setAttribute('aria-pressed', selected ? 'true' : 'false');
          });
          const selectedItem = inventoryStacksCache.get(inventorySelectedItemId);
          const selectionNode = entry.content.querySelector('#worldInventorySelection');
          if (selectionNode && selectedItem) selectionNode.innerHTML = `Selected: <strong>${escapeHtml(selectedItem.label)}</strong> × ${selectedItem.quantity}<button type="button" class="world-mining-action" data-inventory-show-details>Details</button>`;
          return;
        }
        if (event.target.closest('[data-inventory-show-details]') && inventorySelectedItemId) {
          openInventoryItemDetails(inventorySelectedItemId);
          return;
        }
      }
      if (key === 'crafting') {
        if (event.target.closest('[data-crafting-retry]')) { loadCraftingCatalog(); return; }
        if (event.target.closest('[data-crafting-start]')) { startCraftingJob(); return; }
        if (event.target.closest('[data-crafting-collect]') || event.target.closest('[data-crafting-move-output]')) { collectCraftingOutput(); return; }
        const removeInput = event.target.closest('[data-crafting-remove-input]');
        if (removeInput) {
          const inputIndex = Number(removeInput.dataset.craftingRemoveInput);
          const selectionIndex = Number(removeInput.dataset.selectionIndex);
          if (Array.isArray(craftingInputSelections[inputIndex])) craftingInputSelections[inputIndex].splice(selectionIndex, 1);
          renderCraftingWindow();
          return;
        }
      }
      if (key === 'mining') {
        const resourceChoice = event.target.closest('[data-mining-resource-choice]');
        if (resourceChoice && latestMiningStatus) {
          selectedMiningResourceId = String(resourceChoice.dataset.miningResourceChoice || '');
          selectedMiningCell = null;
          miningStatusMessage = '';
          entry.content.innerHTML = miningMarkup(latestMiningStatus);
          return;
        }
        const surveyButton = event.target.closest('[data-mining-survey]');
        if (surveyButton) { runMiningSurvey(); return; }
        const surfaceHarvest = event.target.closest('[data-surface-harvest]');
        if (surfaceHarvest) { runSurfaceHarvest(surfaceHarvest.dataset.surfaceHarvest || ''); return; }
        const surveyCell = event.target.closest('[data-survey-cell]');
        if (surveyCell && latestMiningStatus) {
          const [row, column] = surveyCell.dataset.surveyCell.split(':').map(Number);
          if (Number.isInteger(row) && Number.isInteger(column)) { selectedMiningCell = { row, column }; entry.content.innerHTML = miningMarkup(latestMiningStatus); }
          return;
        }
      }
    });
    if (key === 'inventory') {
      panel.addEventListener('contextmenu', event => {
        const cell = event.target.closest('[data-inventory-item]');
        if (!cell) return;
        const itemId = cell.dataset.inventoryItem || '';
        const item = inventoryStacksCache.get(itemId);
        if (!item) return;
        event.preventDefault();
        event.stopPropagation();
        openInventoryContextMenu(item, event.clientX, event.clientY);
      });
      panel.addEventListener('dragstart', event => {
        const cell = event.target.closest('[data-inventory-item]');
        if (!cell) return;
        const item = inventoryStacksCache.get(cell.dataset.inventoryItem || '');
        if (!item || !event.dataTransfer) return;
        const payload = { source_id: item.id, item_id: item.item_id, label: item.label, quantity: Math.max(1, Number(item.quantity) || 1) };
        event.dataTransfer.setData('application/x-core-inventory-item', JSON.stringify(payload));
        event.dataTransfer.setData('text/plain', JSON.stringify(payload));
        event.dataTransfer.effectAllowed = 'copy';
      });
      panel.addEventListener('dragover', event => {
        if (Array.from(event.dataTransfer?.types || []).includes('application/x-core-crafting-output')) event.preventDefault();
      });
      panel.addEventListener('drop', event => {
        if (!Array.from(event.dataTransfer?.types || []).includes('application/x-core-crafting-output')) return;
        event.preventDefault();
        collectCraftingOutput();
      });
    }
    if (key === 'crafting') {
      panel.addEventListener('change', event => {
        if (event.target.matches('[data-crafting-show-all]')) {
          craftingShowAllSkills = event.target.checked === true;
          loadCraftingCatalog();
        } else if (event.target.matches('[data-crafting-recipe-select]')) {
          craftingSelectedRecipeId = String(event.target.value || '');
          craftingInputSelections = {};
          craftingStatusMessage = '';
          renderCraftingWindow();
        }
      });
      panel.addEventListener('dragover', event => {
        if (event.target.closest('[data-crafting-input-slot]')) { event.preventDefault(); event.dataTransfer.dropEffect = 'copy'; }
      });
      panel.addEventListener('drop', event => {
        const slot = event.target.closest('[data-crafting-input-slot]');
        if (!slot) return;
        event.preventDefault();
        let payload = null;
        try { payload = JSON.parse(event.dataTransfer?.getData('application/x-core-inventory-item') || event.dataTransfer?.getData('text/plain') || ''); } catch (_) {}
        if (!payload || typeof payload.source_id !== 'string' || typeof payload.item_id !== 'string') return;
        const inputIndex = Number(slot.dataset.craftingInputSlot);
        const recipe = currentCraftingRecipe();
        const input = recipe?.inputs?.[inputIndex];
        if (!input) return;
        const allowed = (input.options || []).some(option => option.item_id === payload.item_id);
        if (!allowed) { craftingStatusMessage = `${payload.label || payload.item_id} does not match this recipe input.`; renderCraftingWindow(); return; }
        const selections = craftingInputSelections[inputIndex] || [];
        const alreadyAllocated = Object.values(craftingInputSelections).flat().filter(row => row.source_id === payload.source_id).reduce((sum, row) => sum + Number(row.quantity || 0), 0);
        const available = Math.max(0, Number(payload.quantity || 0) - alreadyAllocated);
        const selected = selections.reduce((sum, row) => sum + Number(row.quantity || 0), 0);
        const remaining = Math.max(0, Number(input.quantity || 0) - selected);
        const add = Math.min(available, remaining);
        if (add < 1) { craftingStatusMessage = available < 1 ? 'That inventory stack has already been allocated.' : 'This input box already has its required quantity.'; renderCraftingWindow(); return; }
        selections.push({ source_id: payload.source_id, item_id: payload.item_id, quantity: add, label: payload.label || payload.item_id });
        craftingInputSelections[inputIndex] = selections;
        craftingStatusMessage = '';
        renderCraftingWindow();
      });
      panel.addEventListener('dragstart', event => {
        const output = event.target.closest('[data-crafting-output-item]');
        if (!output || !craftingJob || craftingJob.status !== 'completed' || craftingJob.collected_at || !event.dataTransfer) return;
        event.dataTransfer.setData('application/x-core-crafting-output', String(craftingJob.id));
        event.dataTransfer.setData('text/plain', `CORE crafting output ${craftingJob.id}`);
        event.dataTransfer.effectAllowed = 'move';
      });
      panel.addEventListener('contextmenu', event => {
        const output = event.target.closest('[data-crafting-output-item]');
        if (!output || !craftingJob || craftingJob.status !== 'completed' || craftingJob.collected_at) return;
        event.preventDefault();
        panel.querySelector('[data-crafting-context-menu]')?.remove();
        const menu = document.createElement('div');
        menu.className = 'world-crafting-context-menu';
        menu.dataset.craftingContextMenu = '1';
        menu.style.left = `${Math.max(8, Math.min(window.innerWidth - 170, event.clientX))}px`;
        menu.style.top = `${Math.max(8, Math.min(window.innerHeight - 52, event.clientY))}px`;
        menu.innerHTML = '<button type="button" data-crafting-move-output>Move to Inventory</button>';
        menu.querySelector('button')?.addEventListener('click', () => { menu.remove(); collectCraftingOutput(); });
        document.body.append(menu);
        const closeMenu = clickEvent => { if (!clickEvent.target.closest('[data-crafting-context-menu]')) menu.remove(); document.removeEventListener('pointerdown', closeMenu, true); };
        document.addEventListener('pointerdown', closeMenu, true);
      });
    }
    if (key === 'skills') {
      panel.addEventListener('dragstart', event => {
        const skillButton = event.target.closest('button[data-skill-id][draggable="true"]');
        if (!skillButton || !panel.contains(skillButton)) return;
        const skillId = String(skillButton.dataset.skillId || '');
        if (!skillId || !event.dataTransfer) { event.preventDefault(); return; }
        const payload = `skill:${encodeURIComponent(skillId)}`;
        event.dataTransfer.setData('application/x-core-skill', payload);
        event.dataTransfer.setData('text/plain', payload);
        event.dataTransfer.effectAllowed = 'copy';
        suppressSkillActionClickUntil = Date.now() + 700;
      });
      panel.addEventListener('dragend', () => { suppressSkillActionClickUntil = Date.now() + 400; });
    }
    ensureWindowChrome(panel);
    installWindowPointerHandlers();
    applyFloatingWindowLayout(key, panel, defaults);
    return entry;
  }
  function closePanels() {
    overlay?.classList.add('hidden');
    overlay?.classList.remove('world-overlay-docked', 'world-overlay-game-menu');
    activePanel = null;
    const restore = menuContextActive ? menuSuspendedUiState : null;
    menuContextActive = false;
    menuSuspendedUiState = null;
    if (restore) {
      Object.entries(gameplayWindows).forEach(([key, entry]) => {
        entry?.panel?.classList.toggle('hidden', !restore.windows.includes(key));
      });
      itemDetailsWindow?.classList.toggle('hidden', !restore.itemDetails);
      resourceIconViewerWindow?.classList.toggle('hidden', !restore.resourceIconViewer);
      mapOverlay?.classList.toggle('hidden', !restore.map);
    }
    setHotbarVisible(true);
  }
  function showPanel(panelKey, title, content) {
    if (!overlay || !overlayTitle || !overlayContent) return;
    activePanel = panelKey;
    const docked = ['skills', 'mining', 'inventory'].includes(panelKey);
    overlay.classList.toggle('world-overlay-docked', docked);
    overlay.classList.toggle('world-overlay-game-menu', menuContextActive);
    const panelElement = getGameplayPanelElement();
    if (!docked && panelElement) {
      panelElement.style.left = '';
      panelElement.style.top = '';
      panelElement.style.right = '';
      panelElement.style.width = '';
      panelElement.style.height = '';
      delete panelElement.dataset.windowKey;
    }
    overlayTitle.textContent = title;
    overlayContent.innerHTML = content;
    overlay.classList.remove('hidden');
    setHotbarVisible(!menuContextActive);
    if (docked) {
      installWindowPointerHandlers();
      applyWindowLayout(panelKey);
    }
  }
  function showMainMenu() {
    if (!menuContextActive) {
      menuSuspendedUiState = {
        windows: Object.entries(gameplayWindows).filter(([, entry]) => entry?.panel && !entry.panel.classList.contains('hidden')).map(([key]) => key),
        itemDetails: !!itemDetailsWindow && !itemDetailsWindow.classList.contains('hidden'),
        resourceIconViewer: !!resourceIconViewerWindow && !resourceIconViewerWindow.classList.contains('hidden'),
        map: !!mapOverlay && !mapOverlay.classList.contains('hidden')
      };
    }
    menuContextActive = true;
    overlay?.classList.add('hidden');
    overlay?.classList.remove('world-overlay-docked', 'world-overlay-game-menu');
    activePanel = null;
    mapOverlay?.classList.add('hidden');
    hideGameplayWindows();
    setHotbarVisible(false);
    const exitUrl = `${String(boot.apiRoot || '').replace(/\/$/, '')}/player/game.php?character_id=${encodeURIComponent(boot.character.id)}&system_id=${encodeURIComponent(boot.system.id)}`;
    showPanel('menu', 'Game Menu', `
      <div class="world-menu-grid">
        <button type="button" class="world-menu-primary" data-resume>Resume</button>
        <button type="button" data-menu="settings">UI Options</button>
        <button type="button" data-menu="keybindings">Keybindings</button>
        <button type="button" data-menu="movement">Movement</button>
        <button type="button" data-menu="skills">Skills</button>
        <button type="button" data-menu="crafting">Crafting</button>
        <button type="button" data-menu="mining">Survey</button>
        <button type="button" data-menu="diagnostics">Diagnostics</button>
        ${boot.developerMode === true ? '<button type="button" data-menu="developer-options">Developer Options</button><button type="button" data-menu="world-information">World Information</button>' : ''}
        <a class="world-menu-exit" href="${escapeHtml(exitUrl)}">Exit Test World</a>
      </div>`);
    overlay?.classList.add('world-overlay-game-menu');
    setHotbarVisible(false);
  }
  function showEnvironmentalBriefing() {
    const world = boot.world || {};
    const physical = world.physical || {};
    const rows = [
      ['World', world.name || 'Unnamed world'],
      ['World type', world.world_type || world.type || world.classification || 'Not specified'],
      ['Gravity', physical.gravity_g ?? world.gravity ?? world.surface_gravity ?? 'Unknown'],
      ['Radius', physical.radius_km ?? world.radius_km ?? world.radius ?? 'Unknown'],
      ['Rotation period', physical.rotation_period_hours ?? world.rotation_period_hours ?? world.day_length_hours ?? 'Unknown'],
      ['Axial tilt', physical.axial_tilt_degrees ?? world.axial_tilt_degrees ?? 'Unknown'],
      ['Atmosphere', world.atmosphere_description || world.atmosphere || world.atmosphere_code || 'Not yet characterized'],
      ['Hydrographics', world.hydrographics_percent ?? world.hydrographics ?? 'Unknown'],
      ['Climate', world.climate?.summary || world.climate_description || 'Not yet characterized'],
      ['Known geography', world.geography?.summary || 'Not yet surveyed']
    ];
    const html = `<p class="world-panel-note">Current world profile. Unknown or uncharacterized values have not yet been established by the generated world data.</p><dl class="world-environment-briefing">${rows.map(([label, value]) => `<div><dt>${escapeHtml(label)}</dt><dd>${escapeHtml(value)}</dd></div>`).join('')}</dl>`;
    const entry = createGameplayWindow('environment', 'World Environment', { width: 390, height: 430, top: 130, right: 410 });
    entry.content.innerHTML = html;
    entry.panel.classList.remove('hidden');
    raiseGameplayWindow(entry.panel);
  }

  function showWorldInformation() {
    if (boot.developerMode !== true) return;
    const world = boot.world || {};
    const environment = window.CORE_PLANETARY_ENVIRONMENT || {};
    const astronomy = window.CORE_ASTRONOMICAL_ENVIRONMENT || {};
    const radius = Number(environment.radius || 0);
    const dimensionRows = [
      ['Radius (km)', radius || world.radius_km || world.radius || null],
      ['Diameter (km)', radius ? radius * 2 : (world.diameter_km || world.diameter || null)],
      ['Surface area (km²)', radius ? (4 * Math.PI * radius * radius).toFixed(0) : null],
      ['Gravity', world.gravity ?? world.surface_gravity ?? null],
      ['Atmosphere', world.atmosphere ?? world.atmosphere_code ?? null],
      ['Hydrographics', world.hydrographics ?? world.hydrographics_percent ?? null],
      ['Technology Level', world.technology_level ?? world.tech_level ?? null],
      ['Rotation period (hours)', world.rotation_period_hours ?? world.day_length_hours ?? null]
    ];
    const valueText = value => value === null || value === undefined || value === '' ? 'Not defined in supplied data' : String(value);
    const geography = environment.geography ?? world.geography ?? null;
    const sections = [
      ['World identity', { id: world.id, name: world.name, seed: world.seed, uwp: world.uwp, generation_fingerprint: world.generation_fingerprint }],
      ['Planetary dimensions & properties', Object.fromEntries(dimensionRows.map(([label, value]) => [label, valueText(value)]))],
      ['Geography data', geography],
      ['Full world record (backend payload)', world],
      ['System context', boot.system || {}],
      ['Runtime environment', {
        renderer_radius: environment.radius ?? null,
        geography_available: !!environment.geography,
        astronomy_phase: astronomy.dayPhase ?? null,
        local_time: astronomy.getTimeState?.() ?? null
      }],
      ['Moon renderer diagnostics', astronomy.getDiagnostics?.() ?? {
        error: 'Moon diagnostic API is not available in the loaded astronomy script.'
      }]
    ];
    const html = sections.map(([title, data], index) => `<details class="world-debug-section" ${index < 3 ? 'open' : ''}><summary>${escapeHtml(title)}</summary><pre>${escapeHtml(JSON.stringify(data, null, 2))}</pre></details>`).join('');
    showPanel('world-information', 'World Information · Developer', `<p class="world-panel-note">Read-only inspection of the world payload and current runtime presentation. Missing values are shown as undefined; no data is generated by this panel.</p>${html}`);
  }
  function showDeveloperOptions() {
    if (boot.developerMode !== true) return;
    const astronomy = window.CORE_ASTRONOMICAL_ENVIRONMENT;
    const saved = (() => { try { return JSON.parse(localStorage.getItem('core.celestialDeveloperOptions') || '{}'); } catch (_) { return {}; } })();
    const options = [
      ['orbitPaths', 'Show lunar orbital paths'],
      ['positionMarkers', 'Show celestial position markers'],
      ['worldLabels', 'Show system-world labels'],
      ['sizeDiagnostics', 'Show physical/apparent size diagnostics']
    ];
    const rows = options.map(([key, label]) => `<label class="world-dev-option"><input type="checkbox" data-celestial-option="${key}" ${saved[key] === true ? 'checked' : ''}><span>${label}</span></label>`).join('');
    showPanel('developer-options', 'Developer Options', `<p class="world-panel-note">Read-only visual diagnostics. These controls do not modify generated worlds, physical data, orbital simulation, or saved universe state. All options default OFF.</p><div class="world-dev-options">${rows}</div><pre id="celestialSizeDiagnostics" class="world-dev-readout"></pre><button type="button" class="world-menu-back" data-menu-back>Back to Menu</button>`);
    options.forEach(([key]) => astronomy?.setDeveloperOption?.(key, saved[key] === true));
    const updateReadout = () => {
      const node = document.getElementById('celestialSizeDiagnostics');
      if (!node) return;
      const data = astronomy?.getDiagnostics?.();
      node.textContent = astronomy?.developerOptions?.sizeDiagnostics
        ? JSON.stringify({ options: data?.developerOptions, worlds: (data?.systemPlanets || []).map(world => ({ name: world.name, type: world.type, physicalRadiusKm: world.physicalRadiusKm, apparentDiameterSceneUnits: world.apparentDiameterSceneUnits })) }, null, 2)
        : 'Size diagnostics are off.';
    };
    overlayContent.querySelectorAll('[data-celestial-option]').forEach(input => input.addEventListener('change', () => {
      const key = input.dataset.celestialOption;
      const current = (() => { try { return JSON.parse(localStorage.getItem('core.celestialDeveloperOptions') || '{}'); } catch (_) { return {}; } })();
      current[key] = input.checked;
      try { localStorage.setItem('core.celestialDeveloperOptions', JSON.stringify(current)); } catch (_) {}
      astronomy?.setDeveloperOption?.(key, input.checked);
      updateReadout();
    }));
    updateReadout();
  }

  async function playerApiGet(file, query = {}) {
    const root = String(boot.apiRoot || '').replace(/\/$/, '');
    const params = new URLSearchParams(query);
    const response = await fetch(`${root}/api/${file}?${params.toString()}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const data = await response.json();
    if (!response.ok || !data.ok) throw new Error(data.error?.message || `Request failed (${response.status}).`);
    return data;
  }
  async function playerApiPost(file, payload) {
    const root = String(boot.apiRoot || '').replace(/\/$/, '');
    const response = await fetch(`${root}/api/${file}`, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CORE-CSRF': document.body.dataset.csrfToken || '' },
      body: JSON.stringify(payload)
    });
    const data = await response.json();
    if (!response.ok || !data.ok) throw new Error(data.error?.message || `Request failed (${response.status}).`);
    return data;
  }
  function acceptCharacterMutation(data) {
    if (Number.isInteger(data?.character_revision)) currentCharacterRevision = data.character_revision;
    if (Number.isInteger(data?.character?.revision)) currentCharacterRevision = data.character.revision;
    if (data?.character?.inventory && typeof data.character.inventory === 'object') boot.character.inventory = data.character.inventory;
    if (data?.character?.skills && typeof data.character.skills === 'object') boot.character.skills = data.character.skills;
  }
  function actionIconSvg(icon) {
    const common = 'fill="none" stroke="#FFFFFF" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"';
    if (icon === 'radar') return `<svg viewBox="0 0 64 64" aria-hidden="true" ${common}><circle cx="32" cy="32" r="23"/><circle cx="32" cy="32" r="14"/><circle cx="32" cy="32" r="5"/><path d="M32 32 49 15"/><path d="M32 9v5M55 32h-5M32 55v-5M9 32h5"/><path d="M32 32 32 9A23 23 0 0 1 55 32" opacity=".75"/></svg>`;
    if (icon === 'pickaxe') return `<svg viewBox="0 0 64 64" aria-hidden="true" ${common}><path d="M19 55 39 25"/><path d="m13 20 9-8c7-6 18-7 26-1l5 4-8 9-5-4c-4-3-9-2-12 1l-6 6"/><path d="m13 20 10 11"/></svg>`;
    if (icon === 'microscope') return `<svg viewBox="0 0 64 64" aria-hidden="true" ${common}><path d="m23 11 10-6 10 16-10 6z"/><path d="m36 28 7 11"/><path d="M43 39a12 12 0 0 1-12 12H20"/><path d="M14 56h38M19 56v-6h13M43 39h7v-7"/><path d="m17 20 8-5"/></svg>`;
    if (icon === 'hammer') return `<svg viewBox="0 0 64 64" aria-hidden="true" ${common}><path d="m15 18 11-9 15 15-9 11z"/><path d="m31 32 22 22"/><path d="M10 48h44l-5 8H15z"/><path d="M23 48v-6h18v6"/></svg>`;
    return `<svg viewBox="0 0 64 64" aria-hidden="true" ${common}><path d="M32 12v40M12 32h40"/></svg>`;
  }
  function normalizedSkillIdentifiers(skill) {
    return [skill?.id, skill?.label, skill?.name]
      .map(candidate => String(candidate || '').trim().toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, ''))
      .filter(Boolean);
  }
  const skillActionDefinitions = {
    surveying: { id: 'planetary.survey.open', label: 'Open Survey', shortLabel: 'Survey', icon: 'radar' },
    mining: { id: 'planetary.mining.open', label: 'Open Extraction', shortLabel: 'Mining', icon: 'pickaxe' },
    geology: { id: 'resources.analysis.open', label: 'Open Inventory for Resource Analysis', shortLabel: 'Analysis', icon: 'microscope' }
  };
  function skillStableId(skill) {
    const raw = skill?.id ?? skill?.skill_id ?? skill?.key ?? normalizedSkillIdentifiers(skill)[0] ?? '';
    return String(raw).trim();
  }
function skillIconFor(skill) {
    const identifiers = normalizedSkillIdentifiers(skill);
    const action = identifiers.map(skillId => skillActionDefinitions[skillId]).find(Boolean);
    if (action) return action.icon;
    if (identifiers.some(skillId => skillId === 'smithing' || skillId === 'smithing_skill')) return 'hammer';
    return 'generic';
  }
  function skillListMarkup(sheet) {
    const entries = Array.isArray(sheet?.entries) ? sheet.entries : [];
    if (!entries.length) return '<div class="world-empty-state"><strong>No skill definitions are available.</strong></div>';
    skillCatalogById.clear();
    entries.forEach(skill => { const id = skillStableId(skill); if (id) skillCatalogById.set(id, skill); });
    renderHotbar();
    return `<div class="world-skill-list">${entries.map(skill => {
      const identifiers = normalizedSkillIdentifiers(skill);
      const action = identifiers.map(skillId => skillActionDefinitions[skillId]).find(Boolean) || null;
      const skillId = skillStableId(skill);
      const icon = skillIconFor(skill);
      const smithingClass = identifiers.some(skillId => skillId === 'smithing' || skillId === 'smithing_skill') ? ' world-skill-passive-icon-smithing' : '';
      const clickBehavior = String(skill.click_behavior || (action ? 'execute_action' : 'open_skill_details'));
      const clickTarget = String(skill.click_target || '');
      const clickAction = String(skill.click_action || action?.id || '');
      const actionButton = `<button type="button" class="world-skill-action-icon${action ? '' : ' world-skill-passive-icon'}${smithingClass}" draggable="true" data-skill-id="${escapeHtml(skillId)}" data-skill-click-behavior="${escapeHtml(clickBehavior)}" data-skill-click-target="${escapeHtml(clickTarget)}" data-skill-click-action="${escapeHtml(clickAction)}"${action ? ` data-skill-action="${escapeHtml(action.id)}" data-hotbar-action="${escapeHtml(action.id)}"` : ''} title="${escapeHtml(String(skill.label || skill.name || skillId))}" aria-label="${escapeHtml(String(skill.label || skill.name || skillId))}">${actionIconSvg(icon)}</button>`;
      return `<article class="world-skill-card"><div class="world-skill-action-column">${actionButton}</div><div class="world-skill-card-main"><div class="world-skill-heading"><div><strong>${escapeHtml(skill.label)}</strong><span>${escapeHtml(skill.category || '')}</span></div><b>Lv ${Number(skill.level) || 0}</b></div><div class="world-skill-progress"><span style="width:${Math.max(0, Math.min(100, Number(skill.progress_percent) || 0))}%"></span></div><small>${skill.is_max_level ? 'MAX' : `${Number(skill.experience) || 0}/${Number(skill.experience_for_next_level) || 0} XP`} · ${Number(skill.total_experience) || 0} total</small><p>${escapeHtml(skill.description || '')}</p></div></article>`;
    }).join('')}</div><p class="world-panel-note world-hotbar-help">Drag any skill icon to the Hotbar. Clicking a skill runs the click behavior configured in Content Management.</p>`;
  }
  async function showSkills() {
    const entry = createGameplayWindow('skills', 'Skills', { width: 370, top: 92, right: 18 });
    entry.panel.classList.remove('hidden');
    raiseGameplayWindow(entry.panel);
    entry.content.innerHTML = '<p class="world-panel-note">Loading skills…</p>';
    try {
      const data = await playerApiGet('character-skills.php', { character_id: boot.character.id });
      if (!entry.content.isConnected) return;
      entry.content.innerHTML = '<p class="world-panel-note">Character progression · saved automatically</p>' + skillListMarkup(data.skills);
    } catch (error) {
      if (entry.content.isConnected) entry.content.innerHTML = `<div class="world-empty-state"><strong>Skills unavailable</strong><p>${escapeHtml(error.message)}</p></div>`;
    }
  }
  function surveyHeatmapMarkup(surveyMap, selectedResource = null) {
    if (!surveyMap || !Array.isArray(surveyMap.cells) || !surveyMap.cells.length) {
      return '<div class="world-survey-empty">Choose a resource, then survey this area to reveal that resource’s local concentration field.</div>';
    }
    let selected = selectedMiningCell
      ? surveyMap.cells.find(cell => Number(cell.row) === selectedMiningCell.row && Number(cell.column) === selectedMiningCell.column)
      : null;
    selected ||= surveyMap.cells.find(cell => cell.is_player_position) || surveyMap.cells[Math.floor(surveyMap.cells.length / 2)];
    if (selected) selectedMiningCell = { row: Number(selected.row) || 0, column: Number(selected.column) || 0 };
    const cells = surveyMap.cells.map(cell => {
      const concentration = Math.max(0, Math.min(100, Number(cell.concentration_percent) || 0));
      const isSelected = !!selected && Number(cell.row) === Number(selected.row) && Number(cell.column) === Number(selected.column);
      return `<button type="button" class="world-survey-cell zone-${escapeHtml(cell.zone || 'cold')} ${cell.is_player_position ? 'is-player' : ''} ${isSelected ? 'is-selected' : ''}" data-survey-cell="${Number(cell.row)}:${Number(cell.column)}" title="${concentration}% ${escapeHtml(surveyMap.resource_label || 'resource')} concentration · select this square" aria-label="Select survey square row ${Number(cell.row) + 1}, column ${Number(cell.column) + 1}, ${concentration}% concentration" aria-pressed="${isSelected ? 'true' : 'false'}">${concentration}</button>`;
    }).join('');
    const center = surveyMap.center || {};
    const heat = Math.max(0, Math.min(100, Number(selected?.concentration_percent) || 0));
    const spawnNote = surveyMap.spawn_active ? 'Resource spawn active' : 'No active spawn for this resource in the current cycle';
    const resourceIcon = selectedResource ? itemIconMarkup(selectedResource.item_id, selectedResource, 'world-survey-resource-icon') : '';
    return `<div class="world-survey-resource">${resourceIcon}<span>${escapeHtml(surveyMap.resource_label || 'Selected resource')} · ${spawnNote}</span></div><div class="world-survey-meta"><span>SCAN RANGE</span><strong>${Math.round(Number(surveyMap.range_meters) || 0)} m</strong></div><div class="world-survey-grid" style="--survey-cols:${Number(surveyMap.grid_size) || 9}">${cells}</div><div class="world-survey-legend"><span><i class="zone-cold"></i>Cold</span><span><i class="zone-warm"></i>Moderate</span><span><i class="zone-hot"></i>Hot</span></div><div class="world-survey-coordinate">${Number(center.latitude || 0).toFixed(3)}° · ${Number(center.longitude || 0).toFixed(3)}° · Surveying Lv ${Number(surveyMap.surveying_level) || 0}</div><div class="world-survey-selected">Selected square: <strong>${heat}% concentration</strong> · ${heat === 0 ? 'No recoverable yield' : 'Extraction yield scales with concentration'}</div>`;
  }
  function surfaceNodeMarkup(nodes) {
    if (!Array.isArray(nodes) || !nodes.length) return '';
    return `<section class="world-surface-resource-section"><div class="world-resource-select-label">SURFACE RESOURCE PATCHES</div><p class="world-panel-note">Concentrated woodland and stone outcrops yield several times more than scattered hand collection. Each patch is finite and stays depleted.</p>${nodes.map(node => {
      const remaining = Math.max(0, Number(node.remaining_units) || 0);
      const initial = Math.max(1, Number(node.initial_units) || 1);
      const depleted = remaining <= 0;
      const percent = Math.max(0, Math.min(100, remaining / initial * 100));
      return `<div class="world-surface-node ${depleted ? 'is-depleted' : ''}"><div><strong>${escapeHtml(node.label || 'Surface patch')}</strong><span>${escapeHtml(node.resource_label || '')} · ${remaining.toLocaleString()} / ${initial.toLocaleString()} units</span><div class="world-surface-node-bar"><i style="width:${percent.toFixed(1)}%"></i></div></div><button type="button" data-surface-harvest="${escapeHtml(node.id)}" ${depleted ? 'disabled' : ''}>${depleted ? 'Cleared' : `Harvest ×${Number(node.harvest_multiplier) || 1}`}</button></div>`;
    }).join('')}</section>`;
  }

  function renderSurfaceNodeVisuals(nodes) {
    if (!scene || !groundPosition || !window.CORE_PLANETARY_ENVIRONMENT || !Array.isArray(nodes)) return;
    const THREE = window.CORE_THREE_RENDERER?.THREE;
    if (scene?.isScene && THREE) {
      if (!surfaceNodeVisualAnchor) surfaceNodeVisualAnchor = groundPosition.clone();
      const env = window.CORE_PLANETARY_ENVIRONMENT;
      const east = new THREE.Vector3(env.getEastTangent(surfaceNodeVisualAnchor).x, env.getEastTangent(surfaceNodeVisualAnchor).y, env.getEastTangent(surfaceNodeVisualAnchor).z);
      const northValue = env.getNorthTangent(surfaceNodeVisualAnchor);
      const north = new THREE.Vector3(northValue.x, northValue.y, northValue.z);
      nodes.forEach((node, index) => {
        let root = surfaceNodeVisuals.get(node.id);
        if (root) { root.visible = Number(node.remaining_units) > 0; return; }
        const offset = east.clone().multiplyScalar(Number(node.local_east_km) || 0)
          .add(north.clone().multiplyScalar(Number(node.local_north_km) || 0));
        const distance = offset.length();
        const direction = distance > .0001 ? offset.normalize() : east.clone();
        const positionValue = env.moveOnSurface(surfaceNodeVisualAnchor, direction, distance);
        const position = new THREE.Vector3(positionValue.x, positionValue.y, positionValue.z);
        const normalValue = env.getSurfaceNormal(positionValue);
        const normal = new THREE.Vector3(normalValue.x, normalValue.y, normalValue.z).normalize();
        root = new THREE.Group();
        root.name = `surface-node-${node.id}`;
        root.position.copy(position);
        root.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), normal);
        const wood = node.type === 'woodland_patch';
        const count = wood ? 9 : 5;
        if (!surfaceNodeThreeResources) {
          surfaceNodeThreeResources = {
            bark: new THREE.MeshStandardMaterial({ color: 0x704526, roughness: 1 }),
            leaves: new THREE.MeshStandardMaterial({ color: 0x376d3c, roughness: .95 }),
            stone: new THREE.MeshStandardMaterial({ color: 0x777b80, roughness: .92 }),
            trunkGeometry: new THREE.CylinderGeometry(.00012, .00018, .0018, 6),
            crownGeometry: new THREE.ConeGeometry(.00075, .003, 6),
            rockGeometry: new THREE.DodecahedronGeometry(.0014, 0)
          };
        }
        const shared = surfaceNodeThreeResources;
        for (let i = 0; i < count; i++) {
          const angle = (i / count) * Math.PI * 2 + index * .7;
          const radius = wood ? .012 + (i % 3) * .006 : .008 + (i % 2) * .008;
          const x = Math.cos(angle) * radius, z = Math.sin(angle) * radius;
          if (wood) {
            const trunk = new THREE.Mesh(shared.trunkGeometry, shared.bark);
            trunk.position.set(x, .0009, z);
            const crown = new THREE.Mesh(shared.crownGeometry, shared.leaves);
            crown.position.set(x, .003, z);
            root.add(trunk, crown);
          } else {
            const rock = new THREE.Mesh(shared.rockGeometry, shared.stone);
            const scale = (.0008 + (i % 3) * .0003) / .0014;
            rock.position.set(x, .0005, z);
            rock.scale.set(scale, scale * (.65 + (i % 2) * .35), scale);
            root.add(rock);
          }
        }
        root.traverse(object => { if (object.isMesh) { object.castShadow = true; object.receiveShadow = true; } });
        root.visible = Number(node.remaining_units) > 0;
        scene.add(root);
        surfaceNodeVisuals.set(node.id, root);
      });
      return;
    }
    if (!surfaceNodeVisualAnchor) surfaceNodeVisualAnchor = groundPosition.clone();
    const env = window.CORE_PLANETARY_ENVIRONMENT;
    const east = env.getEastTangent(surfaceNodeVisualAnchor);
    const north = env.getNorthTangent(surfaceNodeVisualAnchor);
    nodes.forEach((node, index) => {
      if (surfaceNodeVisuals.has(node.id)) {
        if (Number(node.remaining_units) <= 0) surfaceNodeVisuals.get(node.id)?.setEnabled(false);
        return;
      }
      const offset = east.scale(Number(node.local_east_km) || 0).add(north.scale(Number(node.local_north_km) || 0));
      const distance = offset.length();
      const direction = distance > .0001 ? offset.normalize() : east;
      const position = env.moveOnSurface(surfaceNodeVisualAnchor, direction, distance);
      const normal = env.getSurfaceNormal(position);
      const root = new BABYLON.TransformNode(`surface-node-${node.id}`, scene);
      root.position.copyFrom(position);
      root.setEnabled(true);
      root.isVisible = true;
      const alignAxis = BABYLON.Vector3.Cross(BABYLON.Axis.Y, normal);
      const alignDot = Math.max(-1, Math.min(1, BABYLON.Vector3.Dot(BABYLON.Axis.Y, normal)));
      root.rotationQuaternion = alignAxis.lengthSquared() < .000001 ? BABYLON.Quaternion.Identity() : BABYLON.Quaternion.RotationAxis(alignAxis.normalize(), Math.acos(alignDot));
      const wood = node.type === 'woodland_patch';
      const count = wood ? 9 : 5;
      for (let i = 0; i < count; i++) {
        const angle = (i / count) * Math.PI * 2 + index * .7;
        const radius = wood ? .012 + (i % 3) * .006 : .008 + (i % 2) * .008;
        const x = Math.cos(angle) * radius;
        const z = Math.sin(angle) * radius;
        if (wood) {
          const trunk = BABYLON.MeshBuilder.CreateCylinder(`wood-trunk-${node.id}-${i}`, { height: .0018, diameter: .00035, tessellation: 5 }, scene);
          trunk.parent = root; trunk.position.set(x, .0009, z); trunk.isPickable = false; trunk.alwaysSelectAsActiveMesh = true;
          const crown = BABYLON.MeshBuilder.CreateCylinder(`wood-crown-${node.id}-${i}`, { height: .003, diameterTop: 0, diameterBottom: .0015, tessellation: 5 }, scene);
          crown.parent = root; crown.position.set(x, .003, z); crown.isPickable = false; crown.alwaysSelectAsActiveMesh = true;
          const bark = new BABYLON.StandardMaterial(`wood-bark-${node.id}-${i}`, scene); bark.diffuseColor = new BABYLON.Color3(.28, .17, .09); trunk.material = bark;
          const leaves = new BABYLON.StandardMaterial(`wood-leaves-${node.id}-${i}`, scene); leaves.diffuseColor = new BABYLON.Color3(.16, .34, .19); crown.material = leaves;
        } else {
          const rock = BABYLON.MeshBuilder.CreatePolyhedron(`stone-outcrop-${node.id}-${i}`, { type: 1, size: .0008 + (i % 3) * .0003 }, scene);
          rock.parent = root; rock.position.set(x, .0005, z); rock.scaling.y = .65 + (i % 2) * .35; rock.isPickable = false; rock.alwaysSelectAsActiveMesh = true;
          const stone = new BABYLON.StandardMaterial(`stone-material-${node.id}-${i}`, scene); stone.diffuseColor = new BABYLON.Color3(.38, .39, .40); rock.material = stone;
        }
      }
      surfaceNodeVisuals.set(node.id, root);
    });
  }

  function worldEnvironmentCode(value, uwp, index) {
    if (Number.isFinite(Number(value)) && String(value).trim() !== '') return Number(value);
    const text = String(value ?? '').trim();
    if (/^[0-9a-f]$/i.test(text)) return parseInt(text, 16);
    const code = String(uwp || '').replace(/[^0-9a-f]/gi, '');
    return index >= 0 && code.length > index ? parseInt(code[index], 16) : 0;
  }

  function grassEnvironmentProfile(world = {}) {
    const type = String(world.type || world.world_type || world.classification || '').toLowerCase().replace(/[\s-]+/g, '_');
    const uwp = String(world.uwp || world.profile || '');
    const atmosphere = worldEnvironmentCode(world.atmosphere ?? world.atmosphere_code, uwp, 1);
    const hydrographics = worldEnvironmentCode(world.hydrographics ?? world.hydrographics_code, uwp, 2);
    const excluded = ['asteroid', 'gas_giant', 'ice_giant', 'barren', 'airless', 'vacuum', 'lava'];
    if (excluded.includes(type) || atmosphere < 2 || atmosphere >= 10 || hydrographics < 2) return null;
    const density = Math.max(0.35, Math.min(1, hydrographics / 8));
    const color = type === 'desert'
      ? [0.48, 0.43, 0.20]
      : (type === 'exotic' ? [0.25, 0.43, 0.31] : [0.20, 0.43, 0.17]);
    return { density, color };
  }

  function createGrassBladeMesh(material) {
    const positions = [];
    const indices = [];
    const width = 0.000075;
    const height = 0.00034;
    for (let blade = 0; blade < 4; blade++) {
      const angle = blade * Math.PI / 4;
      const cosine = Math.cos(angle), sine = Math.sin(angle);
      const base = positions.length / 3;
      const points = [
        [-width, 0, 0], [width, 0, 0], [0, height, 0]
      ];
      points.forEach(([x, y, z]) => {
        positions.push(x * cosine - z * sine, y, x * sine + z * cosine);
      });
      indices.push(base, base + 1, base + 2);
    }
    const mesh = new BABYLON.Mesh('core-grass-thin-instance-source', scene);
    const vertexData = new BABYLON.VertexData();
    vertexData.positions = positions;
    vertexData.indices = indices;
    const normals = [];
    BABYLON.VertexData.ComputeNormals(positions, indices, normals);
    vertexData.normals = normals;
    vertexData.applyToMesh(mesh, false);
    mesh.material = material;
    mesh.isPickable = false;
    mesh.alwaysSelectAsActiveMesh = true;
    return mesh;
  }

  function renderProceduralGrass() {
    if (!scene || !groundPosition || !window.CORE_PLANETARY_ENVIRONMENT) return;
    const THREE = window.CORE_THREE_RENDERER?.THREE;
    if (scene?.isScene && THREE) {
      const now = Date.now();
      if (grassVisualMesh && grassVisualAnchor
        && Math.hypot(grassVisualAnchor.x-groundPosition.x, grassVisualAnchor.y-groundPosition.y, grassVisualAnchor.z-groundPosition.z) < .03) return;
      if (now - grassLastRefreshAt < 5000) return;
      grassLastRefreshAt = now;
      if (grassVisualMesh) {
        scene.remove(grassVisualMesh);
        grassVisualMesh.geometry?.dispose();
        grassVisualMesh.material?.dispose();
        grassVisualMesh = null;
      }
      grassVisualAnchor = groundPosition.clone();
      const profile = grassEnvironmentProfile(boot.world || {});
      if (!profile) return;
      const env = window.CORE_PLANETARY_ENVIRONMENT;
      const anchor = groundPosition.clone();
      const eastValue = env.getEastTangent(anchor), northValue = env.getNorthTangent(anchor);
      const east = new THREE.Vector3(eastValue.x, eastValue.y, eastValue.z);
      const north = new THREE.Vector3(northValue.x, northValue.y, northValue.z);
      const seedText = String(boot.world?.terrain_seed || boot.world?.seed || boot.world?.id || 'CORE-GRASS');
      let seed = 2166136261;
      for (let i = 0; i < seedText.length; i++) { seed ^= seedText.charCodeAt(i); seed = Math.imul(seed, 16777619); }
      const random = () => {
        seed += 0x6D2B79F5;
        let value = seed;
        value = Math.imul(value ^ (value >>> 15), value | 1);
        value ^= value + Math.imul(value ^ (value >>> 7), value | 61);
        return ((value ^ (value >>> 14)) >>> 0) / 4294967296;
      };
      const positions = [];
      const width = .000075, height = .00034;
      for (let blade = 0; blade < 4; blade++) {
        const angle = blade * Math.PI / 4, cosine = Math.cos(angle), sine = Math.sin(angle);
        const base = positions.length / 3;
        [[-width,0,0],[width,0,0],[0,height,0]].forEach(([x,y,z]) =>
          positions.push(x*cosine-z*sine,y,x*sine+z*cosine));
        // Four crossed triangular blades share one compact source geometry.
      }
      const geometry = new THREE.BufferGeometry();
      geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
      const indices = [];
      for (let blade = 0; blade < 4; blade++) indices.push(blade*3, blade*3+1, blade*3+2);
      geometry.setIndex(indices);
      geometry.computeVertexNormals();
      // Instance colors carry the biome tint. Keep the base material white so
      // Three.js does not multiply the biome color a second time.
      const material = new THREE.MeshStandardMaterial({
        color: 0xffffff,
        roughness: 1, side: THREE.DoubleSide
      });
      const targetCount = Math.round(1800 * profile.density);
      const mesh = new THREE.InstancedMesh(geometry, material, targetCount);
      mesh.name = 'core-procedural-grass';
      mesh.frustumCulled = false;
      const up = new THREE.Vector3(0, 1, 0);
      const dummy = new THREE.Object3D();
      const alignment = new THREE.Quaternion();
      let accepted = 0;
      const patchRadiusKm = .06;
      for (let attempt = 0; attempt < targetCount * 2.4 && accepted < targetCount; attempt++) {
        const angle = random() * Math.PI * 2, distance = Math.sqrt(random()) * patchRadiusKm;
        const direction = east.clone().multiplyScalar(Math.cos(angle)).add(north.clone().multiplyScalar(Math.sin(angle))).normalize();
        const positionValue = env.moveOnSurface(anchor, direction, distance);
        const coordinates = env.getCoordinates(positionValue);
        const surface = env.sampleAtCoordinates(coordinates.latitude, coordinates.longitude);
        if (!surface || surface.water) continue;
        const normalValue = env.getSurfaceNormal(positionValue);
        const normal = new THREE.Vector3(normalValue.x, normalValue.y, normalValue.z).normalize();
        alignment.setFromUnitVectors(up, normal);
        const yaw = new THREE.Quaternion().setFromAxisAngle(normal, random() * Math.PI * 2);
        dummy.position.set(positionValue.x-anchor.x, positionValue.y-anchor.y, positionValue.z-anchor.z);
        dummy.quaternion.copy(alignment).premultiply(yaw);
        const scale = .72 + random() * .78;
        dummy.scale.setScalar(scale);
        dummy.updateMatrix();
        mesh.setMatrixAt(accepted, dummy.matrix);
        const variation = .78 + random() * .34;
        mesh.setColorAt(accepted, new THREE.Color(
          Math.min(1, profile.color[0]*variation),
          Math.min(1, profile.color[1]*variation),
          Math.min(1, profile.color[2]*variation)
        ));
        accepted++;
      }
      if (!accepted) { geometry.dispose(); material.dispose(); return; }
      mesh.count = accepted;
      mesh.instanceMatrix.needsUpdate = true;
      if (mesh.instanceColor) mesh.instanceColor.needsUpdate = true;
      mesh.computeBoundingSphere();
      mesh.position.copy(anchor);
      scene.add(mesh);
      grassVisualMesh = mesh;
      return;
    }
    const now = Date.now();
    if (grassVisualMesh && grassVisualAnchor && BABYLON.Vector3.Distance(grassVisualAnchor, groundPosition) < .03) return;
    if (now - grassLastRefreshAt < 5000) return;
    grassLastRefreshAt = now;
    if (grassVisualMesh) { grassVisualMesh.dispose(false, true); grassVisualMesh = null; }
    grassVisualAnchor = groundPosition.clone();
    const profile = grassEnvironmentProfile(boot.world || {});
    if (!profile) return;
    const env = window.CORE_PLANETARY_ENVIRONMENT;
    const anchor = groundPosition.clone();
    const east = env.getEastTangent(anchor);
    const north = env.getNorthTangent(anchor);
    const seedText = String(boot.world?.terrain_seed || boot.world?.seed || boot.world?.id || 'CORE-GRASS');
    let seed = 2166136261;
    for (let i = 0; i < seedText.length; i++) {
      seed ^= seedText.charCodeAt(i);
      seed = Math.imul(seed, 16777619);
    }
    const random = () => {
      seed += 0x6D2B79F5;
      let value = seed;
      value = Math.imul(value ^ (value >>> 15), value | 1);
      value ^= value + Math.imul(value ^ (value >>> 7), value | 61);
      return ((value ^ (value >>> 14)) >>> 0) / 4294967296;
    };
    const material = new BABYLON.StandardMaterial('core-grass-material', scene);
    material.diffuseColor = new BABYLON.Color3(profile.color[0], profile.color[1], profile.color[2]);
    material.specularColor = new BABYLON.Color3(0.015, 0.02, 0.01);
    material.backFaceCulling = false;
    material.useVertexColors = true;
    const mesh = createGrassBladeMesh(material);
    const matrices = [];
    const colors = [];
    const targetCount = Math.round(9000 * profile.density);
    const patchRadiusKm = 0.06;
    mesh.position.copyFrom(anchor);
    let accepted = 0;
    for (let attempt = 0; attempt < targetCount * 2.4 && accepted < targetCount; attempt++) {
      const angle = random() * Math.PI * 2;
      const distance = Math.sqrt(random()) * patchRadiusKm;
      const direction = east.scale(Math.cos(angle)).add(north.scale(Math.sin(angle))).normalize();
      const position = env.moveOnSurface(anchor, direction, distance);
      const coordinates = env.getCoordinates(position);
      const surface = env.sampleAtCoordinates(coordinates.latitude, coordinates.longitude);
      if (!surface || surface.water) continue;
      const normal = env.getSurfaceNormal(position);
      const alignAxis = BABYLON.Vector3.Cross(BABYLON.Axis.Y, normal);
      const alignDot = Math.max(-1, Math.min(1, BABYLON.Vector3.Dot(BABYLON.Axis.Y, normal)));
      const surfaceRotation = alignAxis.lengthSquared() < 0.000001
        ? BABYLON.Quaternion.Identity()
        : BABYLON.Quaternion.RotationAxis(alignAxis.normalize(), Math.acos(alignDot));
      const yaw = BABYLON.Quaternion.RotationAxis(normal, random() * Math.PI * 2);
      const rotation = surfaceRotation.multiply(yaw);
      const scale = 0.72 + random() * 0.78;
      const localPosition = position.subtract(anchor);
      const matrix = BABYLON.Matrix.Compose(
        new BABYLON.Vector3(scale, scale, scale), rotation, localPosition
      );
      matrices.push(...matrix.toArray());
      const variation = 0.78 + random() * 0.34;
      colors.push(
        Math.min(1, profile.color[0] * variation),
        Math.min(1, profile.color[1] * variation),
        Math.min(1, profile.color[2] * variation), 1
      );
      accepted++;
    }
    if (!accepted) {
      mesh.dispose(false, true);
      return;
    }
    mesh.thinInstanceSetBuffer('matrix', new Float32Array(matrices), 16, true);
    mesh.thinInstanceSetBuffer('color', new Float32Array(colors), 4, true);
    mesh.thinInstanceCount = accepted;
    mesh.thinInstanceRefreshBoundingInfo(true);
    grassVisualMesh = mesh;
  }

  function miningMarkup(status) {
    if (status.mineable === false) return `<div class="world-empty-state"><strong>Survey unavailable</strong><p>${escapeHtml(status.unavailable_reason || 'This world has no accessible solid surface.')}</p></div>`;
    const resources = Array.isArray(status.resources) ? status.resources : [];
    if (!resources.length) return '<div class="world-empty-state"><strong>No hand-sample resources</strong><p>No resource definitions are available for this world type.</p></div>';
    if (!resources.some(resource => resource.id === selectedMiningResourceId)) {
      const savedSelection = status.selected_resource_id || status.last_survey?.resource_id || '';
      selectedMiningResourceId = resources.some(resource => resource.id === savedSelection) ? savedSelection : null;
    }
    const selectedResource = resources.find(resource => resource.id === selectedMiningResourceId) || null;
    const surveys = status.last_surveys && typeof status.last_surveys === 'object' ? status.last_surveys : {};
    const map = selectedResource ? (surveys[selectedResource.id] || (status.last_survey?.resource_id === selectedResource.id ? status.last_survey : null)) : null;
    const resourceChoices = `<div class="world-mining-resource-picker" role="group" aria-label="Choose resource to survey and collect">${resources.map(resource => {
      const icon = itemIconMarkup(resource.item_id, resource, 'world-mining-choice-icon');
      const active = selectedResource && resource.id === selectedResource.id;
      return `<button type="button" class="world-mining-resource-choice ${active ? 'is-selected' : ''}" data-mining-resource-choice="${escapeHtml(resource.id)}" aria-pressed="${active ? 'true' : 'false'}" title="${escapeHtml(resource.label)}${resource.spawn_active ? '' : ' · no current spawn'}">${icon || '<span class="world-mining-choice-fallback">R</span>'}<span>${escapeHtml(resource.label)}</span>${resource.spawn_active ? '' : '<small>No current spawn</small>'}</button>`;
    }).join('')}</div>`;
    const selectedCell = map?.cells?.find(cell => selectedMiningCell && Number(cell.row) === selectedMiningCell.row && Number(cell.column) === selectedMiningCell.column)
      || map?.cells?.find(cell => cell.is_player_position) || null;
    const selectedHeat = selectedCell ? Math.max(0, Math.min(100, Number(selectedCell.concentration_percent) || 0)) : null;
    const cycle = status.spawn_cycle || {};
    const scanner = status.scanner || {};
    const scannerEquipped = scanner.equipped === true;
    const scanControl = selectedResource ? `<button type="button" class="world-mining-action world-survey-button" data-mining-survey>${actionIconSvg('radar')}<span>${scannerEquipped ? 'Scan' : 'Hand Survey'} ${escapeHtml(selectedResource.label)}</span></button>` : '<div class="world-survey-empty">Choose the specific raw resource you want to find. A separate spherical heat field exists for every resource.</div>';
    return `<p class="world-panel-note">Choose a raw resource and survey the area. ${scannerEquipped ? 'Mineral Scanner equipped · detailed tool-assisted survey active.' : 'No survey tool equipped · basic hand surveying active.'} Concentration controls extraction quantity; hidden QL is a separate property.</p><div class="world-resource-select-label">RESOURCE TO SURVEY</div>${resourceChoices}<div class="world-resource-cycle">Resource cycle: ${escapeHtml(cycle.days || 14)} days · current spawn refresh: ${escapeHtml(cycle.ends_at || 'not available')}</div>${selectedResource ? surveyHeatmapMarkup(map, selectedResource) : '<div class="world-survey-empty">No resource selected. Select one above to display its heat map.</div>'}${scanControl}<div class="world-mining-status">${Number(status.surveyed_region_count) || 0} unique area(s) surveyed · Surveying Lv ${Number(status.surveying_level) || 0}</div>${surfaceNodeMarkup(status.surface_nodes)}${miningStatusMessage ? `<div class="world-mining-result" role="status">${escapeHtml(miningStatusMessage)}</div>` : ''}`;
  }
  async function refreshSurfaceNodeWorldVisuals() {
    try {
      const data = await playerApiGet('mining-deposits.php', {
        universe_id: boot.universeId, character_id: boot.character.id, world_id: boot.world.id
      });
      latestMiningStatus = data;
      const surfaceNodes = Array.isArray(data.surface_nodes) ? data.surface_nodes : [];
      renderSurfaceNodeVisuals(surfaceNodes);
    } catch (error) {
      console.warn('CORE surface scenery could not be initialized.', error);
    }
  }
  async function refreshMiningPanel() {
    const miningView = gameplayWindows.mining?.content;
    if (!miningView) return;
    try {
      const data = await playerApiGet('mining-deposits.php', {
        universe_id: boot.universeId, character_id: boot.character.id, world_id: boot.world.id
      });
      latestMiningStatus = data;
      renderSurfaceNodeVisuals(data.surface_nodes || []);
      if (data.inventory && typeof data.inventory === 'object') boot.character.inventory = data.inventory;
      if (data.selected_resource_id) selectedMiningResourceId = data.selected_resource_id;
      miningView.innerHTML = miningMarkup(data);
      currentCharacterRevision = Number(data.character_revision ?? currentCharacterRevision);
    } catch (error) {
      if (miningView.isConnected) miningView.innerHTML = `<div class="world-empty-state"><strong>Survey unavailable</strong><p>${escapeHtml(error.message)}</p></div>`;
    }
  }
  async function showMining() {
    const entry = createGameplayWindow('mining', 'Survey', { width: 390, top: 116, right: 408 });
    entry.panel.classList.remove('hidden');
    raiseGameplayWindow(entry.panel);
    entry.content.innerHTML = '<p class="world-panel-note">Loading resource spawns…</p>';
    await refreshMiningPanel();
  }
  function currentSurveyCoordinates() {
    const position = groundPosition || playerRoot?.position;
    if (!position || !window.CORE_PLANETARY_ENVIRONMENT?.getCoordinates) return { latitude: 0, longitude: 0 };
    const coordinates = window.CORE_PLANETARY_ENVIRONMENT.getCoordinates(position);
    return { latitude: Number(coordinates.latitude) || 0, longitude: Number(coordinates.longitude) || 0 };
  }
  function closeInventoryContextMenu() {
    if (inventoryContextMenu?.isConnected) inventoryContextMenu.remove();
    inventoryContextMenu = null;
  }
  function openInventoryContextMenu(item, x, y) {
    closeInventoryContextMenu();
    const menu = document.createElement('div');
    menu.className = 'world-inventory-context-menu';
    menu.setAttribute('role', 'menu');
    const category = String(item.definition?.category || item.instance?.category || '').toLowerCase();
    const isTool = category === 'tool' || String(item.id).startsWith('tool:');
    const actions = ['<button type="button" role="menuitem" data-inventory-context-details>Item Info</button>'];
    if (item.item_id === 'mineral_scanner' && isTool) actions.push(`<button type="button" role="menuitem" data-inventory-context-equip>${item.is_equipped ? 'Unequip' : 'Equip'}</button>`);
    if (isTool) actions.push('<button type="button" role="menuitem" data-inventory-context-use>Use · Open Crafting</button>');
    menu.innerHTML = `<div class="world-inventory-context-title">${escapeHtml(item.label)}</div>${actions.join('')}`;
    document.body.append(menu);
    const rect = menu.getBoundingClientRect();
    menu.style.left = `${Math.max(8, Math.min(x, window.innerWidth - rect.width - 8))}px`;
    menu.style.top = `${Math.max(8, Math.min(y, window.innerHeight - rect.height - 8))}px`;
    menu.addEventListener('click', event => {
      if (event.target.closest('[data-inventory-context-equip]')) { closeInventoryContextMenu(); if (item.item_id === 'mineral_scanner') runInventoryScannerEquip(item); }
      else if (event.target.closest('[data-inventory-context-details]')) { closeInventoryContextMenu(); openInventoryItemDetails(item.id); }
      else if (event.target.closest('[data-inventory-context-use]')) { closeInventoryContextMenu(); openCraftingForTool(item); }
    });
    inventoryContextMenu = menu;
    const dismiss = event => { if (!menu.contains(event.target)) { closeInventoryContextMenu(); document.removeEventListener('pointerdown', dismiss, true); } };
    const escape = event => { if (event.key === 'Escape') { closeInventoryContextMenu(); document.removeEventListener('keydown', escape, true); } };
    setTimeout(() => document.addEventListener('pointerdown', dismiss, true), 0);
    document.addEventListener('keydown', escape, true);
  }
  async function runInventoryStack() {
    if (miningBusy) return;
    miningBusy = true;
    try {
      const data = await playerApiPost('character-inventory-stack.php', { universe_id: boot.universeId, character_id: boot.character.id, expected_revision: currentCharacterRevision });
      acceptCharacterMutation(data);
      const stacks = inventoryStacksFromCharacter();
      inventoryStacksCache = new Map(stacks.map(item => [item.id, item]));
      const entry = gameplayWindows.inventory;
      const mergedUnits = Number(data.stack?.merged_units || 0);
      inventoryStatusMessage = mergedUnits > 0
        ? `Stacked ${mergedUnits} item unit(s) into ${Number(data.stack?.merged_stacks || 0)} fewer stack(s). Harvested lots and individual tools were preserved.`
        : 'No compatible item stacks could be combined. Harvested lots and individual tools are kept separate to preserve their identity and provenance.';
      if (entry?.content) renderInventory(inventoryStacksFromCharacter(), entry.content);
    } catch (error) {
      inventoryStatusMessage = `Stacking failed: ${error.message}`;
      const entry = gameplayWindows.inventory;
      if (entry?.content) renderInventory(Array.from(inventoryStacksCache.values()), entry.content);
    }
    finally { miningBusy = false; }
  }
  function sortInventoryView() {
    const categoryOrder = ['resource', 'material', 'component', 'tool', 'equipment', 'consumable'];
    const stacks = Array.from(inventoryStacksCache.values());
    stacks.sort((a, b) => {
      const ac = String(a.definition?.category || a.instance?.category || 'other').toLowerCase();
      const bc = String(b.definition?.category || b.instance?.category || 'other').toLowerCase();
      const ai = categoryOrder.indexOf(ac), bi = categoryOrder.indexOf(bc);
      return (ai < 0 ? 99 : ai) - (bi < 0 ? 99 : bi) || a.label.localeCompare(b.label) || a.item_id.localeCompare(b.item_id);
    });
    const entry = gameplayWindows.inventory;
    if (entry?.content) renderInventory(stacks, entry.content);
  }
  function openCraftingForTool(item) {
    activeCraftingToolId = String(item?.item_id || '');
    craftingSelectedRecipeId = '';
    craftingStatusMessage = activeCraftingToolId ? `Selected tool: ${item.label}. Recipes requiring this tool will be prioritized.` : '';
    showCrafting();
    if (craftingCatalog?.recipes?.length) {
      const match = craftingCatalog.recipes.find(recipe => (recipe.required_tools || []).some(tool => String(tool.item_id || tool.id || '') === activeCraftingToolId));
      if (match) { craftingSelectedRecipeId = match.id; renderCraftingWindow(); }
    }
  }
  async function runInventoryScannerEquip(item) {
    if (miningBusy || !item) return;
    miningBusy = true;
    try {
      const data = await playerApiPost('mining-equip-scanner.php', {
        universe_id: boot.universeId, character_id: boot.character.id,
        expected_revision: currentCharacterRevision, equipped: item.is_equipped !== true
      });
      acceptCharacterMutation(data);
      miningStatusMessage = data.scanner?.equipped ? 'Mineral Scanner equipped. Detailed surveying is active.' : 'Mineral Scanner unequipped. Hand surveying is active.';
      const inventoryEntry = gameplayWindows.inventory;
      if (inventoryEntry?.content) {
        const stacks = inventoryStacksFromCharacter();
        inventoryStacksCache = new Map(stacks.map(entry => [entry.id, entry]));
        renderInventory(stacks, inventoryEntry.content);
      }
      if (gameplayWindows.mining?.content) await refreshMiningPanel();
    } catch (error) {
      miningStatusMessage = `Equipment change failed: ${error.message}`;
      if (gameplayWindows.mining?.content) await refreshMiningPanel();
    } finally { miningBusy = false; }
  }
  function ensureExtractionWindow() {
    if (extractionWindow?.isConnected) return extractionWindow;
    const panel = document.createElement('section');
    panel.id = 'worldExtractionWindow';
    panel.className = 'world-floating-window hidden';
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'false');
    panel.setAttribute('aria-label', 'Extraction');
    panel.innerHTML = `<div class="world-floating-window-heading"><div><span class="eyebrow">CORE · PLANETARY RESOURCES</span><h2>Extraction</h2></div><button type="button" class="world-overlay-close" data-extraction-close aria-label="Close extraction">×</button></div><div class="world-floating-window-content" id="worldExtractionBody"></div>`;
    document.body.append(panel);
    panel.dataset.windowKey = 'planetary-extraction';
    panel.addEventListener('pointerdown', () => raiseGameplayWindow(panel), true);
    panel.addEventListener('click', event => {
      if (event.target.closest('[data-extraction-close]')) panel.classList.add('hidden');
      const extract = event.target.closest('[data-extract-confirm]');
      if (extract) runMiningExtraction(extract.dataset.depositId || '', extract.dataset.resourceId || '');
    });
    extractionWindow = panel;
    installWindowPointerHandlers();
    applyFloatingWindowLayout('planetary-extraction', panel, { width: 390, height: 360, top: 145, right: 430 });
    return panel;
  }
  function openExtractionWindow() {
    const status = latestMiningStatus;
    const resources = Array.isArray(status?.resources) ? status.resources : [];
    const selectedResource = resources.find(resource => resource.id === selectedMiningResourceId);
    const surveys = status?.last_surveys && typeof status.last_surveys === 'object' ? status.last_surveys : {};
    const map = selectedResource ? (surveys[selectedResource.id] || (status?.last_survey?.resource_id === selectedResource.id ? status.last_survey : null)) : null;
    const deposit = selectedResource ? (status?.deposits || []).find(entry => entry.resource_type === selectedResource.id) : null;
    const selectedCell = map?.cells?.find(cell => selectedMiningCell && Number(cell.row) === selectedMiningCell.row && Number(cell.column) === selectedMiningCell.column) || map?.cells?.find(cell => cell.is_player_position) || null;
    const heat = selectedCell ? Math.max(0, Math.min(100, Number(selectedCell.concentration_percent) || 0)) : 0;
    const baseYield = Math.floor((10 * heat / 100) + 0.5);
    const scannerEquipped = status?.scanner?.equipped === true;
    const body = ensureExtractionWindow().querySelector('#worldExtractionBody');
    if (!selectedResource || !map || !deposit) {
      body.innerHTML = '<p class="world-panel-note">Select a resource and complete a survey before extracting here.</p>';
    } else {
      body.innerHTML = `<div class="world-extraction-resource"><strong>${escapeHtml(selectedResource.label)}</strong><span>${escapeHtml(status.world?.name || boot.world?.name || 'Current world')}</span></div><dl class="world-inventory-detail-list"><div><dt>Selected square</dt><dd>${selectedMiningCell ? `Row ${selectedMiningCell.row + 1}, Column ${selectedMiningCell.column + 1}` : 'Player position'}</dd></div><div><dt>Concentration</dt><dd>${heat}%</dd></div><div><dt>Remaining deposit</dt><dd>${Number(deposit.remaining_units) || 0} units</dd></div><div><dt>Survey method</dt><dd>${scannerEquipped ? 'Mineral Scanner' : 'Hand survey'}</dd></div><div><dt>Heat-based baseline</dt><dd>${baseYield} units per 10-unit action</dd></div></dl><p class="world-panel-note">Extraction uses the concentration revealed by your survey. The scanner improves survey information; it does not create or increase the underlying deposit.</p><button type="button" class="world-mining-action world-extract-confirm" data-extract-confirm data-deposit-id="${escapeHtml(deposit.id)}" data-resource-id="${escapeHtml(selectedResource.id)}" ${heat <= 0 || Number(deposit.remaining_units) <= 0 ? 'disabled' : ''}>Extract</button>`;
    }
    const panel = extractionWindow;
    panel.classList.remove('hidden');
    raiseGameplayWindow(panel);
  }

  async function runSurfaceHarvest(nodeId) {
    if (miningBusy || !nodeId) return;
    miningBusy = true;
    try {
      const data = await playerApiPost('mining-surface-extract.php', {
        universe_id: boot.universeId, character_id: boot.character.id, world_id: boot.world.id,
        node_id: nodeId, quantity: 1, expected_revision: currentCharacterRevision
      });
      acceptCharacterMutation(data);
      await refreshInventoryAfterGameplayMutation();
      miningStatusMessage = `Harvested ${Number(data.reward?.quantity) || 0} ${escapeHtml(data.reward?.label || 'resource')} from the surface patch.`;
      await refreshMiningPanel();
    } catch (error) {
      miningStatusMessage = `Harvest failed: ${error.message}`;
      await refreshMiningPanel();
    } finally { miningBusy = false; }
  }

  async function runMiningSurvey() {
    if (miningBusy || !selectedMiningResourceId) return;
    miningBusy = true;
    playAvatarAction('survey');
    const miningView = gameplayWindows.mining?.content;
    const button = miningView?.querySelector('[data-mining-survey]');
    if (button) { button.disabled = true; button.textContent = 'Scanning…'; }
    try {
      const coordinates = currentSurveyCoordinates();
      const data = await playerApiPost('mining-survey.php', {
        universe_id: boot.universeId, character_id: boot.character.id, world_id: boot.world.id,
        resource_id: selectedMiningResourceId, latitude: coordinates.latitude, longitude: coordinates.longitude,
        expected_revision: currentCharacterRevision
      });
      acceptCharacterMutation(data);
      selectedMiningCell = null;
      miningStatusMessage = data.survey_map?.spawn_active ? `${data.survey_map.resource_label} field surveyed.` : `No active ${data.survey_map?.resource_label || 'resource'} spawn on this world this cycle.`;
      if (data.survey_map && miningView?.isConnected) {
        const existing = await playerApiGet('mining-deposits.php', {
          universe_id: boot.universeId, character_id: boot.character.id, world_id: boot.world.id
        });
        if (miningView?.isConnected) {
          latestMiningStatus = existing;
          miningView.innerHTML = miningMarkup(existing);
        }
      }
} catch (error) {
      if (miningView?.isConnected) miningView.innerHTML = `<div class="world-empty-state"><strong>Survey failed</strong><p>${escapeHtml(error.message)}</p></div>`;
    } finally { miningBusy = false; }
  }
  async function runMiningExtraction(depositId, resourceId) {
    if (miningBusy || !depositId || !resourceId) return;
    miningBusy = true;
    const miningView = gameplayWindows.mining?.content;
    const button = miningView?.querySelector(`[data-mine-deposit="${CSS.escape(depositId)}"]`);
    if (button) { button.disabled = true; button.textContent = 'Working…'; }
    const selectedRow = Number.isInteger(selectedMiningCell?.row) ? Number(selectedMiningCell.row) : null;
    const selectedColumn = Number.isInteger(selectedMiningCell?.column) ? Number(selectedMiningCell.column) : null;
    try {
      const data = await playerApiPost('mining-extract.php', {
        universe_id: boot.universeId, character_id: boot.character.id, world_id: boot.world.id,
        deposit_id: depositId, resource_id: resourceId, quantity: 10, survey_row: selectedRow, survey_column: selectedColumn,
        expected_revision: currentCharacterRevision
      });
      if (data.extraction_status === 'extracted') {
        playAvatarAction('mining');
        acceptCharacterMutation(data);
        await refreshInventoryAfterGameplayMutation();
        const awardedQuantity = Math.max(0, Number(data.reward?.quantity) || 0);
        miningStatusMessage = `Extracted ${awardedQuantity} ${escapeHtml(data.reward?.label || 'resource')} at ${Number(data.heat_percent) || 0}% concentration. ${awardedQuantity > 0 ? 'Inventory updated.' : 'No units were awarded.'}`;
      } else {
        miningStatusMessage = `No resources recovered: the selected square has ${Number(data.heat_percent) || 0}% concentration.`;
      }
      await refreshMiningPanel();
      if (extractionWindow && !extractionWindow.classList.contains('hidden')) openExtractionWindow();
    } catch (error) {
      if (miningView?.isConnected) {
        miningStatusMessage = `Extraction failed: ${error.message}`;
        await refreshMiningPanel();
      }
    } finally { miningBusy = false; }
  }
  async function showExtraction() {
    if (!latestMiningStatus) {
      try {
        latestMiningStatus = await playerApiGet('mining-deposits.php', {
          universe_id: boot.universeId, character_id: boot.character.id, world_id: boot.world.id
        });
        if (latestMiningStatus.selected_resource_id) selectedMiningResourceId = latestMiningStatus.selected_resource_id;
      } catch (error) {
        const panel = ensureExtractionWindow();
        panel.querySelector('#worldExtractionBody').innerHTML = `<div class="world-empty-state"><strong>Extraction unavailable</strong><p>${escapeHtml(error.message)}</p></div>`;
        panel.classList.remove('hidden');
        raiseGameplayWindow(panel);
        return;
      }
    }
    openExtractionWindow();
  }
  function runSkillAction(actionId) {
    if (actionId === 'planetary.survey.open') { showMining(); return; }
    if (actionId === 'planetary.mining.open') { showExtraction(); return; }
    if (actionId === 'resources.analysis.open') { showInventory(); return; }
  }
  function runSkillClickBehavior(skillId, behavior, target, actionId) {
    const skill = skillCatalogById.get(String(skillId));
    if (behavior === 'no_action') return;
    if (behavior === 'execute_action') { if (actionId) runSkillAction(actionId); return; }
    if (behavior === 'open_skill_details') { showSkillDetails(skill); return; }
    if (behavior !== 'open_window') return;
    if (target === 'survey') { showMining(); return; }
    if (target === 'extraction') { showExtraction(); return; }
    if (target === 'crafting') { showCrafting(); return; }
    if (target === 'inventory') { showInventory(); return; }
    if (target === 'skills') { showSkills(); return; }
    if (target === 'character') { showCharacterInfo(); return; }
  }
  function showSkillDetails(skill) {
    if (!skill) return;
    const entry = createGameplayWindow('skill-details', String(skill.label || skill.name || 'Skill Details'), { width: 340, top: 140, right: 430 });
    entry.content.innerHTML = `<div class="world-empty-state"><strong>${escapeHtml(String(skill.label || skill.name || 'Skill'))} · Level ${Number(skill.level) || 0}</strong><p>${escapeHtml(String(skill.description || 'No description available.'))}</p><p>${escapeHtml(String(skill.category || ''))} · Governing attribute: ${escapeHtml(String(skill.governing_attribute || '—'))}</p></div>`;
    entry.panel.classList.remove('hidden'); raiseGameplayWindow(entry.panel);
  }
  async function ensureSkillCatalogLoaded() {
    if (skillCatalogById.size) return;
    if (!skillCatalogLoadPromise) {
      skillCatalogLoadPromise = playerApiGet('character-skills.php', { character_id: boot.character.id })
        .then(data => {
          const entries = Array.isArray(data.skills?.entries) ? data.skills.entries : [];
          entries.forEach(skill => { const id = skillStableId(skill); if (id) skillCatalogById.set(id, skill); });
        })
        .finally(() => { skillCatalogLoadPromise = null; });
    }
    await skillCatalogLoadPromise;
  }
  async function runHotbarSkillClick(skillId) {
    const id = String(skillId || '');
    if (!id) return;
    try {
      await ensureSkillCatalogLoaded();
      const skill = skillCatalogById.get(id);
      if (!skill) return;
      const identifiers = normalizedSkillIdentifiers(skill);
      const action = identifiers.map(identifier => skillActionDefinitions[identifier]).find(Boolean) || null;
      const behavior = String(skill.click_behavior || (action ? 'execute_action' : 'open_skill_details'));
      const target = String(skill.click_target || '');
      const actionId = String(skill.click_action || action?.id || '');
      runSkillClickBehavior(id, behavior, target, actionId);
    } catch (error) {
      console.error('Unable to load skill click behavior for Hotbar entry.', error);
    }
  }
  function hotbarDefinition(actionId) {
    for (const [skillId, action] of Object.entries(skillActionDefinitions)) if (action.id === actionId) return { ...action, skillId };
    return null;
  }
  function hotbarSkill(value) {
    if (!String(value || '').startsWith('skill:')) return null;
    let id = ''; try { id = decodeURIComponent(String(value).slice(6)); } catch (_) { return null; }
    const skill = skillCatalogById.get(id);
    if (!skill) return { id, label: id, icon: 'generic', action: null };
    const identifiers = normalizedSkillIdentifiers(skill);
    const action = identifiers.map(skillId => skillActionDefinitions[skillId]).find(Boolean) || null;
    return { id, label: String(skill.label || skill.name || id), icon: skillIconFor(skill), action };
  }
  function hotbarEntry(value) {
    const action = hotbarDefinition(value);
    if (action) return { id: value, label: action.shortLabel, icon: action.icon, action };
    return hotbarSkill(value);
  }
  function saveHotbar() {
    try { window.localStorage.setItem(hotbarStorageKey, JSON.stringify(hotbarActions)); } catch (_) {}
  }
  function renderHotbar() {
    if (!hotbarSlots) return;
    hotbarSlots.innerHTML = hotbarActions.map((value, index) => {
      const entry = value ? hotbarEntry(value) : null;
      if (!entry) return `<button type="button" class="core-hotbar-slot is-empty" data-hotbar-slot="${index}" aria-label="Empty Hotbar slot ${index + 1}" title="Drag any skill here"><span class="core-hotbar-number">${index + 1}</span><span class="core-hotbar-plus" aria-hidden="true">+</span></button>`;
      return `<div class="core-hotbar-entry" data-hotbar-entry="${index}"><button type="button" class="core-hotbar-slot is-filled" data-hotbar-slot="${index}" data-hotbar-value="${escapeHtml(value)}" draggable="true" aria-label="${escapeHtml(entry.label)} in Hotbar slot ${index + 1}" title="${escapeHtml(entry.label)} · click to run its configured behavior or drag to rearrange"><span class="core-hotbar-number">${index + 1}</span>${actionIconSvg(entry.icon)}</button><button type="button" class="core-hotbar-remove" data-hotbar-remove="${index}" aria-label="Remove ${escapeHtml(entry.label)} from Hotbar">×</button></div>`;
    }).join('');
  }
  function handleHotbarDrop(targetIndex, draggedValue) {
    const value = String(draggedValue || '');
    if (value.startsWith('slot:')) {
      const sourceIndex = Number(value.slice(5));
      if (!Number.isInteger(sourceIndex) || sourceIndex < 0 || sourceIndex >= hotbarActions.length || sourceIndex === targetIndex) return;
      const sourceValue = hotbarActions[sourceIndex];
      hotbarActions[sourceIndex] = hotbarActions[targetIndex];
      hotbarActions[targetIndex] = sourceValue;
    } else if ((value.startsWith('skill:') && hotbarSkill(value)) || hotbarDefinition(value)) {
      hotbarActions[targetIndex] = value;
    } else return;
    saveHotbar();
    renderHotbar();
  }
  if (hotbar) {
    renderHotbar();
    hotbar.addEventListener('click', event => {
      const remove = event.target.closest('[data-hotbar-remove]');
      if (remove) {
        const index = Number(remove.dataset.hotbarRemove);
        if (Number.isInteger(index) && index >= 0 && index < hotbarActions.length) {
          hotbarActions[index] = null; saveHotbar(); renderHotbar();
        }
        return;
      }
      const slot = event.target.closest('[data-hotbar-slot]');
      if (!slot) return;
      const value = slot.dataset.hotbarValue || '';
      if (value.startsWith('skill:')) {
        const skill = hotbarSkill(value);
        if (skill) { runHotbarSkillClick(skill.id); return; }
      }
      const entry = hotbarEntry(value);
      if (entry?.action) runSkillAction(entry.action.id);
    });
    hotbar.addEventListener('dragstart', event => {
      const slot = event.target.closest('[data-hotbar-slot][data-hotbar-value]');
      if (!slot) return;
      event.dataTransfer?.setData('text/plain', `slot:${slot.dataset.hotbarSlot}`);
      if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
    });
    hotbar.addEventListener('dragover', event => {
      const slot = event.target.closest('[data-hotbar-slot]');
      if (!slot) return;
      const types = Array.from(event.dataTransfer?.types || []);
      if (types.includes('application/x-core-skill') || types.includes('application/x-core-skill-action') || types.includes('text/plain')) {
        event.preventDefault();
        slot.classList.add('is-drop-target');
        if (event.dataTransfer) event.dataTransfer.dropEffect = (types.includes('application/x-core-skill') || types.includes('application/x-core-skill-action')) ? 'copy' : 'move';
      }
    });
    hotbar.addEventListener('dragleave', event => {
      const slot = event.target.closest('[data-hotbar-slot]');
      if (slot && !slot.contains(event.relatedTarget)) slot.classList.remove('is-drop-target');
    });
    hotbar.addEventListener('drop', event => {
      const slot = event.target.closest('[data-hotbar-slot]');
      if (!slot) return;
      event.preventDefault();
      hotbar.querySelectorAll('.is-drop-target').forEach(node => node.classList.remove('is-drop-target'));
      const transfer = event.dataTransfer;
      const skillPayload = transfer?.getData('application/x-core-skill') || '';
      const legacyAction = transfer?.getData('application/x-core-skill-action') || '';
      const fallback = transfer?.getData('text/plain') || '';
      handleHotbarDrop(Number(slot.dataset.hotbarSlot), skillPayload || legacyAction || fallback);
    });
  }

  function showMenuSection(section) {
    const sections = {
      settings: ['UI Options', '<p>Interface scaling, text size, icon size and transparency controls will be added here. CORE will retain per-character window and Hotbar layouts.</p>'],
      keybindings: ['Keybindings', '<dl class="world-key-list"><div><dt>W / S or Up / Down</dt><dd>Move forward / backward</dd></div><div><dt>A / D or Left / Right</dt><dd>Turn left / right</dd></div><div><dt>Mouse drag</dt><dd>Orbit and look up/down</dd></div><div><dt>Mouse wheel</dt><dd>Zoom camera</dd></div><div><dt>F</dt><dd>Toggle close / third-person camera</dd></div><div><dt>F6</dt><dd>Toggle developer fly mode</dd></div><div><dt>Esc</dt><dd>Open Game Menu and clear gameplay windows</dd></div><div><dt>M</dt><dd>Toggle Planetary Map</dd></div><div><dt>V</dt><dd>Toggle World Environment window</dd></div><div><dt>C</dt><dd>Toggle Character Information window</dd></div><div><dt>I</dt><dd>Toggle Inventory window</dd></div><div><dt>K</dt><dd>Toggle Skills window</dd></div><div><dt>R</dt><dd>Toggle Crafting window</dd></div><div><dt>Shift</dt><dd>Run</dd></div><div><dt>Spacebar</dt><dd>Jump</dd></div></dl>'],
      movement: ['Movement', '<p><strong>W / S</strong> move forward and backward. <strong>A / D</strong> turn your character left and right; the arrow keys provide the same controls. Hold <strong>Shift</strong> to run. Press <strong>Spacebar</strong> to jump. Drag with the mouse to orbit and look up or down. Use the mouse wheel to zoom into first-person, and press <strong>F</strong> to cycle third-person, close, and first-person views.</p>']
    };
    if (section === 'skills' || section === 'mining' || section === 'crafting') {
      closePanels();
      if (section === 'skills') showSkills(); else if (section === 'mining') showMining(); else showCrafting();
      return;
    }
    if (section === 'developer-options') { showDeveloperOptions(); return; }
    if (section === 'world-information') { showWorldInformation(); return; }
    if (section === 'diagnostics') {
      showPanel('menu-diagnostics', 'Diagnostics', '<p class="world-panel-note">Browser, renderer and gameplay diagnostics. Reports may be downloaded or submitted for troubleshooting.</p><div id="coreDiagnosticsMount"></div><button type="button" class="world-menu-back" data-menu-back>Back to Game Menu</button>');
      if (diagnosticsPanel) {
        diagnosticsPanel.hidden = false;
        diagnosticsPanel.classList.add('core-world-diagnostics-menu');
        document.getElementById('coreDiagnosticsMount')?.append(diagnosticsPanel);
      }
      return;
    }
    const selected = sections[section];
    if (!selected) return;
    showPanel(`menu-${section}`, selected[0], `${selected[1]}<button type="button" class="world-menu-back" data-menu-back>Back to Menu</button>`);
  }
  function showCharacterInfo() {
    const character = boot.character || {};
    const rows = [['Name', character.name], ['Species', character.species], ['Role', character.role], ['Age', character.age], ['Level', character.level]]
      .filter(([, value]) => value !== undefined && value !== null && value !== '');
    const entry = createGameplayWindow('character', 'Character Information', { width: 360, height: 330, top: 112, right: 410 });
    entry.content.innerHTML = `<div class="world-info-grid">${rows.map(([label, value]) => `<div><span>${escapeHtml(label)}</span><strong>${escapeHtml(value)}</strong></div>`).join('')}</div><p class="world-panel-note">Character details are read from the current character record.</p><button type="button" class="world-mining-action" data-character-view-skills>View Skills</button>`;
    entry.panel.classList.remove('hidden');
    raiseGameplayWindow(entry.panel);
  }
  function inventoryStacksFromCharacter() {
    const inventory = boot.character?.inventory && typeof boot.character.inventory === 'object' ? boot.character.inventory : {};
    const stacks = [];
    const lotTotals = new Map();
    const equippedTools = inventory.equipped_tools && typeof inventory.equipped_tools === 'object' ? inventory.equipped_tools : {};
    const equippedIds = new Set(Object.values(equippedTools).map(value => String(value || '')).filter(Boolean));
    (Array.isArray(inventory.resource_lots) ? inventory.resource_lots : []).forEach((lot, index) => {
      const itemId = String(lot?.item_id || '');
      const quantity = Math.max(0, Number(lot?.quantity) || 0);
      const lotId = String(lot?.id || `legacy-lot-${index + 1}`);
      if (!itemId || quantity <= 0) return;
      const fallbackLabel = itemId.replaceAll('_', ' ');
      lotTotals.set(itemId, (lotTotals.get(itemId) || 0) + quantity);
      stacks.push({
        id: `resource-lot:${lotId}`, item_id: itemId, lot_id: lotId,
        label: itemCatalogCache?.[itemId]?.label || fallbackLabel, quantity,
        icon: fallbackLabel.split(/\s+/).map(word => word[0] || '').join('').slice(0, 2).toUpperCase() || 'IT',
        icon_path: itemCatalogCache?.[itemId]?.icon || '', icon_asset: itemCatalogCache?.[itemId]?.icon_asset || '', definition: itemCatalogCache?.[itemId] || {},
        instance: { ...lot, item_id: itemId }
      });
    });
    (Array.isArray(inventory.tools) ? inventory.tools : []).forEach((tool, index) => {
      if (!tool || typeof tool !== 'object') return;
      const itemId = String(tool.item_id || '');
      const instanceId = String(tool.instance_id || `tool-${index + 1}`);
      const definition = itemCatalogCache?.[itemId] || {};
      stacks.push({ id: `tool:${instanceId}`, item_id: itemId, label: String(definition.label || tool.label || itemId), quantity: 1, icon: 'TL', icon_path: definition.icon || '', icon_asset: definition.icon_asset || '', definition, instance: tool, model: String(tool.model || definition.model || ''), is_equipped: equippedIds.has(instanceId) });
    });
    Object.entries(inventory.resources || {}).forEach(([id, quantity]) => {
      const count = Math.max(0, Number(quantity) || 0);
      const untracked = Math.max(0, count - (lotTotals.get(id) || 0));
      if (untracked > 0) {
        const fallbackLabel = id.replaceAll('_', ' ');
        stacks.push({ id: `resource-total:${id}`, item_id: id, label: itemCatalogCache?.[id]?.label || fallbackLabel, quantity: untracked, icon: fallbackLabel.split(/\s+/).map(word => word[0] || '').join('').slice(0, 2).toUpperCase() || 'IT', icon_path: itemCatalogCache?.[id]?.icon || '', icon_asset: itemCatalogCache?.[id]?.icon_asset || '', definition: itemCatalogCache?.[id] || {} });
      }
    });
    if (Array.isArray(inventory.items)) inventory.items.forEach((item, index) => {
      const label = typeof item === 'string' ? item : (item?.name || item?.label || item?.item_id || `Item ${index + 1}`);
      const quantity = typeof item === 'object' && item ? Math.max(1, Number(item.quantity) || 1) : 1;
      const itemId = String(item?.item_id || item?.id || label);
      const id = `inventory-item:${String(item?.id || item?.instance_id || index + 1)}`;
      const instanceId = String(item?.instance_id || item?.id || '');
      stacks.push({ id, item_id: itemId, label: String(itemCatalogCache?.[itemId]?.label || label), quantity, icon: String(label).split(/\s+/).map(word => word[0] || '').join('').slice(0, 2).toUpperCase() || 'IT', icon_path: itemCatalogCache?.[itemId]?.icon || '', icon_asset: itemCatalogCache?.[itemId]?.icon_asset || '', definition: itemCatalogCache?.[itemId] || {}, instance: item, is_equipped: !!instanceId && equippedIds.has(instanceId) });
    });
    if (Array.isArray(inventory)) inventory.forEach((item, index) => {
      const label = typeof item === 'string' ? item : (item?.name || item?.label || item?.item_id || `Item ${index + 1}`);
      const quantity = typeof item === 'object' && item ? Math.max(1, Number(item.quantity) || 1) : 1;
      const itemId = String(item?.item_id || item?.id || label);
      const id = `inventory-item:${String(item?.id || item?.instance_id || index + 1)}`;
      const instanceId = String(item?.instance_id || item?.id || '');
      stacks.push({ id, item_id: itemId, label: String(itemCatalogCache?.[itemId]?.label || label), quantity, icon: String(label).split(/\s+/).map(word => word[0] || '').join('').slice(0, 2).toUpperCase() || 'IT', icon_path: itemCatalogCache?.[itemId]?.icon || '', icon_asset: itemCatalogCache?.[itemId]?.icon_asset || '', definition: itemCatalogCache?.[itemId] || {}, instance: item, is_equipped: !!instanceId && equippedIds.has(instanceId) });
    });
    return stacks;
  }
  function renderInventory(stacks, target = overlayContent) {
    const capacity = 60;
    const cells = Array.from({ length: capacity }, (_, index) => {
      const item = stacks[index];
      return item
        ? `<button type="button" class="world-inventory-cell has-item ${item.is_equipped ? 'is-equipped' : ''}" draggable="true" data-inventory-item="${escapeHtml(item.id)}" aria-label="${escapeHtml(item.label)}, quantity ${item.quantity}" aria-pressed="false" title="${escapeHtml(item.label)} · ${item.quantity}"><span class="world-inventory-icon">${itemIconMarkup(item.item_id, item.definition || { icon: item.icon_path, icon_asset: item.icon_asset }, 'world-inventory-resource-icon') || `<span class="world-inventory-icon-fallback">${escapeHtml(item.icon)}</span>`}</span><span class="world-inventory-name">${escapeHtml(item.label)}</span><b>${item.quantity}</b></button>`
        : `<div class="world-inventory-cell" aria-label="Empty inventory cell ${index + 1}"><span>${index + 1}</span></div>`;
    }).join('');
    const overflow = stacks.length > capacity ? `<p class="world-inventory-overflow">${stacks.length - capacity} additional item stack(s) exceed the displayed 60-cell view.</p>` : '';
    const selected = stacks.find(item => item.id === inventorySelectedItemId);
    target.innerHTML = `<div class="world-inventory-toolbar"><div class="world-inventory-summary">${Math.min(stacks.length, capacity)} / 60 cells occupied</div><div class="world-inventory-tools"><button type="button" data-inventory-stack title="Consolidate compatible stacks">▦ Stack Items</button><button type="button" data-inventory-sort title="Sort by category and name">⇅ Sort</button></div></div><div class="world-inventory-grid" aria-label="60-cell inventory grid">${cells}</div>${overflow}${inventoryStatusMessage ? `<div class="world-mining-result" role="status">${escapeHtml(inventoryStatusMessage)}</div>` : ''}<div class="world-inventory-selection" id="worldInventorySelection">${selected ? `Selected: <strong>${escapeHtml(selected.label)}</strong> × ${selected.quantity}` : 'Select an item. Double-click or right-click for Item Info and available actions.'}<button type="button" class="world-mining-action" data-inventory-show-details ${selected ? '' : 'disabled'}>Details</button></div><p class="world-panel-note">60 starting cells. Containers may expand capacity later.</p>`;
    if (selected) {
      const selectedButton = target.querySelector(`[data-inventory-item="${CSS.escape(selected.id)}"]`);
      selectedButton?.classList.add('is-selected');
      selectedButton?.setAttribute('aria-pressed', 'true');
    }
  }
  async function ensureItemCatalog() {
    if (itemCatalogCache) return itemCatalogCache;
    const data = await playerApiGet('content-items.php');
    itemCatalogCache = data.document?.entries && typeof data.document.entries === 'object' ? data.document.entries : {};
    return itemCatalogCache;
  }
  function showInventoryItemDetails(itemId) {
    const item = inventoryStacksCache.get(itemId);
    if (!item) return;
    const panel = ensureItemDetailsWindow();
    const body = panel.querySelector('#worldItemDetailsBody');
    const title = panel.querySelector('#worldItemDetailsTitle');
    const definitionId = String(item.item_id || item.instance?.item_id || itemId);
    const definition = itemCatalogCache?.[definitionId] || {};
    const lotSource = item.instance || {};
    const qualityDiscovered = item.lot_id && lotSource.quality_discovered === true && Number.isInteger(Number(lotSource.quality_level));
    const characteristics = qualityDiscovered
      ? (lotSource.characteristics || {})
      : (definition.characteristics || {});
    const characteristicRows = Object.entries(characteristics).map(([key, value]) => `<div><dt>${escapeHtml(key.replaceAll('_', ' '))}</dt><dd>${escapeHtml(typeof value === 'object' ? JSON.stringify(value) : String(value))}</dd></div>`).join('');
    const ledger = Array.isArray(boot.character?.inventory?.ledger) ? boot.character.inventory.ledger : [];
    const sources = ledger.filter(entry => String(entry.resource || entry.item_id || '') === definitionId);
    const latestSource = sources[sources.length - 1];
    const sourceWorld = lotSource.world_id || latestSource?.world_id || '';
    const lotRows = item.lot_id || lotSource.id ? `<div><dt>Sample lot</dt><dd>${escapeHtml(item.lot_id || lotSource.id)}</dd></div>` : '';
    const spawnRows = lotSource.spawn_cycle_id ? `<div><dt>Spawn cycle</dt><dd>${escapeHtml(lotSource.spawn_cycle_id)}</dd></div>` : '';
    const methodRows = lotSource.acquisition_method ? `<div><dt>Acquisition method</dt><dd>${escapeHtml(lotSource.acquisition_method.replaceAll('_', ' '))}</dd></div>` : '';
    const sourceLabel = latestSource ? `${String(latestSource.type || 'Recorded acquisition').replaceAll('_', ' ')}${sourceWorld ? ` · ${sourceWorld}` : ''}` : (sourceWorld ? `Hand sampling · ${sourceWorld}` : 'No acquisition record available');
    const qualityRows = qualityDiscovered
      ? `<div><dt>Quality Level (QL)</dt><dd><strong>${Math.max(1, Math.min(100, Number(lotSource.quality_level)))}</strong> / 100 · discovered by field assay</dd></div><div><dt>Analysis date</dt><dd>${escapeHtml(lotSource.quality_discovered_at || 'Recorded')}</dd></div>${characteristicRows}`
      : `<div><dt>Quality Level (QL)</dt><dd>${item.lot_id ? 'Undiscovered — analyze this sample' : 'Not available for this aggregate stack'}</dd></div>${characteristicRows}`;
    const analysisAction = item.lot_id && !qualityDiscovered
      ? `<div class="world-inventory-analysis-action"><button type="button" class="world-mining-action" data-resource-analyze="${escapeHtml(item.lot_id)}">Analyze sample</button><small>Basic field assay · reveals the quality and material characteristics of this resource spawn. Tool requirements are not implemented yet.</small></div>`
      : (qualityDiscovered ? '<p class="world-inventory-analysis-complete">Spawn quality has been discovered. Other samples from this same spawn are identified as well.</p>' : '');
    title.textContent = definition.label || item.label;
    const detailIcon = itemIconMarkup(definitionId, definition.icon || definition.icon_asset ? definition : { icon: item.icon_path, icon_asset: item.icon_asset }, 'world-item-detail-resource-icon');
    const genericIcon = `<span class="world-item-detail-generic-icon" aria-hidden="true">${escapeHtml(item.icon || 'IT')}</span>`;
    const detailArtwork = detailIcon || genericIcon;
    const isScanner = definitionId === 'mineral_scanner';
    const detailHero = `<div class="world-item-detail-hero">${detailArtwork}<div><strong>${escapeHtml(definition.label || item.label)}</strong><span>${isScanner ? (item.is_equipped ? 'Equipped survey tool' : 'Survey tool · not equipped') : (item.is_equipped ? 'Equipped item' : 'Inventory item')}</span></div></div>`;
    const modelSource = itemModelSource(definitionId, definition, item.instance || item);
    const modelPreview = modelSource ? `<button type="button" class="world-item-model-preview" data-item-model-open aria-label="Open larger 3D view of ${escapeHtml(definition.label || item.label)}"><canvas id="worldInventoryItemModelPreview" aria-label="3D ${escapeHtml(definition.label || item.label)} preview. Click to enlarge, drag to rotate, scroll to zoom."></canvas><span>3D model · click to enlarge · drag to rotate · scroll to zoom</span></button>` : '';
    activeItemModelSource = modelSource;
    activeItemModelLabel = String(definition.label || item.label || 'Item');
    body.innerHTML = `${detailHero}${modelPreview}<dl class="world-inventory-detail-list"><div><dt>Category</dt><dd>${escapeHtml(definition.category || item.instance?.category || 'Unclassified')}</dd></div><div><dt>Item ID</dt><dd>${escapeHtml(definitionId)}</dd></div><div><dt>Quantity</dt><dd>${item.quantity}</dd></div><div><dt>Equipment</dt><dd>${isScanner ? (item.is_equipped ? 'Equipped · yellow inventory border' : 'Not equipped') : (item.is_equipped ? 'Equipped' : 'Not equipped')}</dd></div><div><dt>Description</dt><dd>${escapeHtml(definition.description || item.instance?.description || 'No description has been defined.')}</dd></div>${lotRows}${spawnRows}${methodRows}${qualityRows}${modelSource ? '<div><dt>3D model</dt><dd>Available · shown in item inspection</dd></div>' : ''}<div><dt>Latest source</dt><dd>${escapeHtml(sourceLabel)}</dd></div><div><dt>Value</dt><dd>Not yet defined</dd></div></dl>${analysisAction}`;
    panel.classList.remove('hidden');
    panel.style.zIndex = '1205';
    if (modelSource) requestAnimationFrame(() => renderInventoryItemModel('worldInventoryItemModelPreview', modelSource, false));
  }
  async function openInventoryItemDetails(itemId) {
    try {
      await ensureItemCatalog();
      showInventoryItemDetails(itemId);
    } catch (error) {
      const panel = ensureItemDetailsWindow();
      panel.querySelector('#worldItemDetailsBody').innerHTML = `<p class="world-panel-note">Item definitions could not be loaded: ${escapeHtml(error.message)}</p>`;
      panel.classList.remove('hidden');
    }
  }
  async function runResourceAnalysis(lotId) {
    if (resourceAnalysisBusy || !lotId) return;
    const item = Array.from(inventoryStacksCache.values()).find(entry => entry.lot_id === lotId);
    if (!item) return;
    resourceAnalysisBusy = true;
    const panel = ensureItemDetailsWindow();
    const button = panel.querySelector('[data-resource-analyze]');
    if (button) { button.disabled = true; button.textContent = 'Analyzing…'; }
    try {
      const data = await playerApiPost('mining-analyze.php', {
        universe_id: boot.universeId,
        character_id: boot.character.id,
        lot_id: lotId,
        expected_revision: currentCharacterRevision
      });
      acceptCharacterMutation(data);
      const refreshedStacks = inventoryStacksFromCharacter();
      inventoryStacksCache = new Map(refreshedStacks.map(entry => [entry.id, entry]));
      const refreshedItem = refreshedStacks.find(entry => entry.lot_id === lotId);
      if (refreshedItem) {
        showInventoryItemDetails(refreshedItem.id);
        if (data.analysis_status === 'analyzed') {
          const result = panel.querySelector('#worldItemDetailsBody');
          if (result) result.insertAdjacentHTML('beforeend', `<p class="world-inventory-analysis-complete" role="status">Analysis complete: QL ${Math.max(1, Math.min(100, Number(data.analysis?.quality_level) || 1))}/100. ${Number(data.analysis?.lots_revealed) || 1} sample lot(s) from this spawn identified.</p>`);
        }
      }
    } catch (error) {
      const body = panel.querySelector('#worldItemDetailsBody');
      if (body) body.insertAdjacentHTML('beforeend', `<p class="world-inventory-analysis-error" role="alert">Analysis failed: ${escapeHtml(error.message)}</p>`);
      const currentButton = panel.querySelector('[data-resource-analyze]');
      if (currentButton) { currentButton.disabled = false; currentButton.textContent = 'Retry analysis'; }
    } finally {
      resourceAnalysisBusy = false;
    }
  }
  let inventorySelectedItemId = null;
  async function refreshInventoryAfterGameplayMutation() {
    try { await ensureItemCatalog(); } catch (_) {}
    const stacks = inventoryStacksFromCharacter();
    inventoryStacksCache = new Map(stacks.map(item => [item.id, item]));
    if (inventorySelectedItemId && !inventoryStacksCache.has(inventorySelectedItemId)) inventorySelectedItemId = null;
    const entry = gameplayWindows.inventory;
    if (entry?.content) renderInventory(stacks, entry.content);
    return stacks;
  }
  async function showInventory() {
    const entry = createGameplayWindow('inventory', 'Inventory', { width: 430, left: 18, top: 152 });
    entry.panel.classList.remove('hidden');
    raiseGameplayWindow(entry.panel);
    entry.content.innerHTML = '<p class="world-panel-note">Loading inventory…</p>';
    inventoryStacksCache = new Map();
    const stacks = inventoryStacksFromCharacter();
    stacks.forEach(item => inventoryStacksCache.set(item.id, item));
    renderInventory(stacks, entry.content);
    try {
      await ensureItemCatalog();
      if (!entry.content.isConnected) return;
      const refreshedStacks = inventoryStacksFromCharacter();
      inventoryStacksCache = new Map(refreshedStacks.map(item => [item.id, item]));
      renderInventory(refreshedStacks, entry.content);
    } catch (_) {}
  }

  function currentCraftingRecipe() {
    return (craftingCatalog?.recipes || []).find(recipe => recipe.id === craftingSelectedRecipeId) || null;
  }
  function craftingIconMarkup(iconPath, label, ghost = false) {
    const path = String(iconPath || '');
    const root = String(boot.apiRoot || '').replace(/\/+$/, '');
    if (/^assets\/[a-z0-9/_-]+\.svg$/i.test(path) && root) {
      const urlPath = path.split('/').map(segment => encodeURIComponent(segment)).join('/');
      return `<img class="world-crafting-icon${ghost ? ' is-ghost' : ''}" src="${escapeHtml(`${root}/${urlPath}?v=${encodeURIComponent(String(boot.version || '0.1.265'))}`)}" alt="" aria-hidden="true" draggable="false">`;
    }
    const initials = String(label || 'Item').split(/\s+/).map(word => word[0] || '').join('').slice(0, 2).toUpperCase();
    return `<span class="world-crafting-icon-fallback${ghost ? ' is-ghost' : ''}">${escapeHtml(initials || 'IT')}</span>`;
  }
  async function loadCraftingCatalog() {
    const entry = gameplayWindows.crafting;
    if (!entry) return;
    entry.content.innerHTML = '<p class="world-panel-note">Loading available recipes…</p>';
    try {
      await ensureItemCatalog();
      const data = await playerApiGet('character-crafting-window.php', { universe_id: boot.universeId, character_id: boot.character.id, show_all_skills: craftingShowAllSkills ? '1' : '0' });
      craftingCatalog = data;
      if (craftingSelectedRecipeId && !(data.recipes || []).some(recipe => recipe.id === craftingSelectedRecipeId)) craftingSelectedRecipeId = '';
      acceptCharacterMutation(data);
      const status = await playerApiGet('character-crafting-status.php', { universe_id: boot.universeId, character_id: boot.character.id });
      acceptCharacterMutation(status);
      craftingJob = status.job || null;
      if (activeCraftingToolId) {
        const toolRecipe = (data.recipes || []).find(recipe => (recipe.required_tools || []).some(tool => String(tool.item_id || '') === activeCraftingToolId));
        if (toolRecipe) craftingSelectedRecipeId = toolRecipe.id;
      }
      if (craftingJob?.recipe_id && !craftingSelectedRecipeId) craftingSelectedRecipeId = craftingJob.recipe_id;
      if (!craftingSelectedRecipeId && data.recipes?.length) craftingSelectedRecipeId = data.recipes[0].id;
      const stacks = inventoryStacksFromCharacter();
      inventoryStacksCache = new Map(stacks.map(item => [item.id, item]));
      renderCraftingWindow();
      startCraftingPolling();
    } catch (error) {
      entry.content.innerHTML = `<p class="world-inventory-analysis-error" role="alert">Crafting recipes could not be loaded: ${escapeHtml(error.message)}</p><button type="button" class="world-mining-action" data-crafting-retry>Retry</button>`;
    }
  }
  function showCrafting() {
    const entry = createGameplayWindow('crafting', 'Crafting', { width: 960, height: 590, top: 78, right: 32 });
    entry.panel.classList.remove('hidden');
    raiseGameplayWindow(entry.panel);
    if (!craftingCatalog) loadCraftingCatalog();
    else { renderCraftingWindow(); pollCraftingStatus(); }
  }
  function renderCraftingWindow() {
    const entry = gameplayWindows.crafting;
    if (!entry?.content) return;
    const recipes = craftingCatalog?.recipes || [];
    const recipe = currentCraftingRecipe();
    const selectedOptions = recipes.map(row => `<option value="${escapeHtml(row.id)}" ${row.id === craftingSelectedRecipeId ? 'selected' : ''}>${escapeHtml(row.label)}${row.qualified ? '' : ' · Skill required'}</option>`).join('');
    const inputsMarkup = recipe ? recipe.inputs.map(input => {
      const selected = craftingInputSelections[input.index] || [];
      const selectedTotal = selected.reduce((sum, row) => sum + Number(row.quantity || 0), 0);
      const remaining = Math.max(0, Number(input.quantity || 0) - selectedTotal);
      const ghostOption = input.options.find(option => option.item_id === input.item_id) || input.options[0] || null;
      const ghost = ghostOption ? craftingIconMarkup(ghostOption.icon, input.label, true) : `<span class="world-crafting-icon-fallback is-ghost">${escapeHtml(String(input.label || '??').slice(0, 2).toUpperCase())}</span>`;
      const picked = selected.map((row, index) => `<div class="world-crafting-picked">${craftingIconMarkup(itemCatalogCache?.[row.item_id]?.icon, row.label)}<span>${escapeHtml(row.label)} × ${row.quantity}</span><button type="button" data-crafting-remove-input="${input.index}" data-selection-index="${index}" aria-label="Remove ${escapeHtml(row.label)}">×</button></div>`).join('');
      return `<div class="world-crafting-input-slot" data-crafting-input-slot="${input.index}"><div class="world-crafting-slot-heading"><strong>Input ${input.index + 1}</strong><span>${selectedTotal}/${input.quantity}</span></div><div class="world-crafting-slot-body">${picked}${remaining > 0 ? `<div class="world-crafting-ghost">${ghost}<span>${escapeHtml(input.label)}<small>${remaining} more required · drag item here</small></span></div>` : '<div class="world-crafting-slot-filled">Input ready</div>'}</div></div>`;
    }).join('') : '<div class="world-crafting-empty">Select a recipe to see its required inputs.</div>';
    const outputs = recipe?.outputs || craftingJob?.outputs || [];
    const outputGhost = outputs.map(output => `<div class="world-crafting-output-line">${craftingIconMarkup(output.icon || itemCatalogCache?.[output.item_id]?.icon, output.label, true)}<span>${escapeHtml(output.label)} × ${output.quantity}</span></div>`).join('') || '<span class="world-crafting-muted">Recipe output</span>';
    const jobRunning = !!craftingJob && craftingJob.status === 'running' && !craftingJob.collected_at;
    const jobComplete = !!craftingJob && craftingJob.status === 'completed' && !craftingJob.collected_at;
    let progress = 0, remainingSeconds = 0;
    if (jobRunning) { const duration = Math.max(1, Number(craftingJob.duration_seconds) || 1); const elapsed = Math.min(duration, Math.max(0, Math.floor(Date.now() / 1000 - Number(craftingJob.started_at_epoch || 0)))); progress = Math.max(0, Math.min(100, elapsed / duration * 100)); remainingSeconds = Math.max(0, duration - elapsed); }
    const timeLabel = seconds => { const s = Math.max(0, Math.floor(seconds)); const d = Math.floor(s / 86400); const h = Math.floor((s % 86400) / 3600); const m = Math.floor((s % 3600) / 60); const sec = s % 60; return d ? `${d}d ${h}h` : h ? `${h}h ${m}m` : `${m}m ${sec}s`; };
const skillNote = recipe && !recipe.qualified ? `<p class="world-crafting-warning">Requires ${recipe.missing_skills.map(row => `${escapeHtml(row.label)}${row.disabled ? ' (disabled)' : ` Lv ${row.minimum_level} (current ${row.current_level})`}`).join(', ')}.</p>` : '';
    const toolNote = recipe?.required_tools?.length ? `<div class="world-crafting-tools"><strong>Required tools</strong>${recipe.required_tools.map(tool => `<span class="${tool.available >= tool.quantity ? 'is-ready' : 'is-missing'}">${craftingIconMarkup(tool.icon, tool.label, true)} ${escapeHtml(tool.label)} × ${tool.quantity} (${tool.available} available)</span>`).join('')}</div>` : '';
    const startReady = !!recipe && recipe.qualified && !jobRunning && !jobComplete && recipe.inputs.every(input => (craftingInputSelections[input.index] || []).reduce((sum, row) => sum + Number(row.quantity || 0), 0) === Number(input.quantity)) && recipe.required_tools.every(tool => tool.available >= tool.quantity) && !craftingBusy;
    let outputMarkup = `<div class="world-crafting-output-shadow">${outputGhost}</div><p class="world-crafting-muted">Expected output</p>`;
    if (jobRunning) outputMarkup = `<div class="world-crafting-output-shadow">${(craftingJob.outputs || []).map(output => `<div class="world-crafting-output-line">${craftingIconMarkup(itemCatalogCache?.[output.item_id]?.icon, output.label, true)}<span>${escapeHtml(output.label)} × ${output.quantity}</span></div>`).join('')}</div><p class="world-crafting-muted">Output will be available when crafting completes.</p>`;
    if (jobComplete) outputMarkup = `<div class="world-crafting-output-ready" data-crafting-output-item draggable="true">${(craftingJob.outputs || []).map(output => `<div class="world-crafting-output-line">${craftingIconMarkup(itemCatalogCache?.[output.item_id]?.icon, output.label)}<strong>${escapeHtml(output.label)} × ${output.quantity}</strong></div>`).join('')}<small>Drag to Inventory or right-click for options</small></div><button type="button" class="world-crafting-collect" data-crafting-collect>Move to Inventory</button>`;
    entry.content.innerHTML = `${activeCraftingToolId ? `<p class="world-crafting-description">Active tool: ${escapeHtml(itemCatalogCache?.[activeCraftingToolId]?.label || activeCraftingToolId)} · matching recipes prioritized when available.</p>` : ''}<div class="world-crafting-toolbar"><label>Recipe<select data-crafting-recipe-select ${jobRunning || jobComplete ? 'disabled' : ''}><option value="">Select a recipe</option>${selectedOptions}</select></label><label class="world-crafting-all-skills"><input type="checkbox" data-crafting-show-all ${craftingShowAllSkills ? 'checked' : ''}> Show All Skills</label></div>${recipe?.description ? `<p class="world-crafting-description">${escapeHtml(recipe.description)}</p>` : ''}${skillNote}<div class="world-crafting-flow"><section class="world-crafting-inputs"><h3>Required Inputs</h3>${inputsMarkup}${toolNote}</section><section class="world-crafting-action"><div class="world-crafting-flow-caption">INPUTS</div><div class="world-crafting-action-ring" style="--craft-progress:${progress}%"><button type="button" class="world-crafting-start" data-crafting-start ${startReady ? '' : 'disabled'}>${jobRunning ? `<strong>${Math.round(progress)}%</strong><small>${timeLabel(remainingSeconds)} left</small>` : jobComplete ? '<strong>Complete</strong><small>Collect output</small>' : '<strong>Craft Item</strong><small>Begin crafting</small>'}</button></div><div class="world-crafting-time">${jobRunning ? `Elapsed ${timeLabel(craftingJob.elapsed_seconds ?? 0)} · Remaining ${timeLabel(remainingSeconds)}` : recipe ? `Crafting time · ${timeLabel(recipe.duration_seconds)}` : 'Select a recipe'}</div><div class="world-crafting-flow-caption">OUTPUT</div></section><section class="world-crafting-output"><h3>Output</h3>${outputMarkup}</section></div>${craftingStatusMessage ? `<p class="world-crafting-status" role="status">${escapeHtml(craftingStatusMessage)}</p>` : ''}${jobRunning ? `<p class="world-crafting-muted">${escapeHtml(craftingJob.recipe_label || 'Crafting')} is in progress. You can close this window; the job continues.</p>` : ''}`;
    const startButton = entry.content.querySelector('[data-crafting-start]');
    if (jobRunning) startButton?.setAttribute('aria-label', `Crafting in progress, ${Math.round(progress)} percent complete`);
  }
  async function startCraftingJob() {
    if (craftingBusy) return;
    const recipe = currentCraftingRecipe();
    if (!recipe) return;
    const inputs = Object.entries(craftingInputSelections).flatMap(([inputIndex, rows]) => (rows || []).map(row => ({ input_index: Number(inputIndex), item_id: row.item_id, source_id: row.source_id, quantity: Number(row.quantity) })));
    craftingBusy = true; craftingStatusMessage = 'Starting crafting…'; renderCraftingWindow();
    try {
      const data = await playerApiPost('character-crafting-start.php', { universe_id: boot.universeId, character_id: boot.character.id, recipe_id: recipe.id, inputs, expected_revision: currentCharacterRevision });
      acceptCharacterMutation(data); craftingJob = data.job || null; craftingInputSelections = {}; craftingStatusMessage = craftingJob?.status === 'completed' ? 'Crafting completed. Collect your output.' : 'Crafting started. Ingredients have been committed.';
      const stacks = inventoryStacksFromCharacter(); inventoryStacksCache = new Map(stacks.map(item => [item.id, item]));
      renderCraftingWindow(); startCraftingPolling();
      if (gameplayWindows.inventory?.content && !gameplayWindows.inventory.panel.classList.contains('hidden')) renderInventory(stacks, gameplayWindows.inventory.content);
    } catch (error) { craftingStatusMessage = error.message; renderCraftingWindow(); }
    finally { craftingBusy = false; renderCraftingWindow(); }
  }
  function startCraftingPolling() {
    if (craftingPollTimer) { clearInterval(craftingPollTimer); craftingPollTimer = null; }
    if (!craftingJob || craftingJob.status !== 'running') return;
    craftingPollTimer = setInterval(() => { if (gameplayWindows.crafting?.panel && !gameplayWindows.crafting.panel.classList.contains('hidden')) pollCraftingStatus(); }, 2000);
  }
  async function pollCraftingStatus() {
    try {
      const data = await playerApiGet('character-crafting-status.php', { universe_id: boot.universeId, character_id: boot.character.id });
      acceptCharacterMutation(data); craftingJob = data.job || null;
      if (craftingJob?.status === 'completed') { craftingStatusMessage = 'Crafting complete. Your output is ready to collect.'; if (craftingPollTimer) { clearInterval(craftingPollTimer); craftingPollTimer = null; } }
      renderCraftingWindow();
    } catch (error) { craftingStatusMessage = error.message; renderCraftingWindow(); }
  }
  async function collectCraftingOutput() {
    if (!craftingJob || craftingJob.status !== 'completed' || craftingJob.collected_at || craftingBusy) return;
    craftingBusy = true;
    try {
      const data = await playerApiPost('character-crafting-collect.php', { universe_id: boot.universeId, character_id: boot.character.id, job_id: craftingJob.id, expected_revision: currentCharacterRevision });
      acceptCharacterMutation(data); craftingJob = null; craftingStatusMessage = 'Crafted item moved to inventory.';
      const stacks = inventoryStacksFromCharacter(); inventoryStacksCache = new Map(stacks.map(item => [item.id, item]));
      if (gameplayWindows.inventory?.content) renderInventory(stacks, gameplayWindows.inventory.content);
      renderCraftingWindow();
    } catch (error) { craftingStatusMessage = error.message; renderCraftingWindow(); }
    finally { craftingBusy = false; }
  }

  function buildWorldMap() {
    const environment = window.CORE_PLANETARY_ENVIRONMENT;
    if (!mapCanvas || !environment?.geography) return;
    const columns = 720, rows = 360;
    const raster = document.createElement('canvas');
    raster.width = columns;
    raster.height = rows;
    const context = raster.getContext('2d', { alpha: false });
    if (!context) return;
    const image = context.createImageData(columns, rows);
    for (let row = 0; row < rows; row++) {
      const latitude = 90 - ((row + .5) / rows) * 180;
      for (let column = 0; column < columns; column++) {
        const longitude = -180 + ((column + .5) / columns) * 360;
        const surface = environment.sampleAtCoordinates(latitude, longitude);
        const offset = (row * columns + column) * 4;
        image.data[offset] = Math.round(surface.color[0] * 255);
        image.data[offset + 1] = Math.round(surface.color[1] * 255);
        image.data[offset + 2] = Math.round(surface.color[2] * 255);
        image.data[offset + 3] = 255;
      }
    }
    context.putImageData(image, 0, 0);
    const texture = raster.toDataURL('image/png');
    mapCanvas.innerHTML = `<svg class="planetary-map-svg" viewBox="0 0 720 360" role="img" aria-label="Global planetary map, sampled at half-degree intervals"><image href="${texture}" x="0" y="0" width="720" height="360" preserveAspectRatio="none"/><circle id="worldMapPlayerMarker" class="map-player-marker" cx="360" cy="180" r="5"><title>Character location</title></circle></svg>`;
    mapSvg = mapCanvas.querySelector('svg');
    mapPlayerMarker = mapCanvas.querySelector('#worldMapPlayerMarker');
    updateWorldMapMarker();
  }
  function updateWorldMapMarker() {
    if (!mapPlayerMarker || !playerRoot) return;
    const coordinates = window.CORE_PLANETARY_ENVIRONMENT.getCoordinates(groundPosition);
    const x = 360 + (coordinates.longitude * 2);
    const y = 180 - (coordinates.latitude * 2);
    mapPlayerMarker.setAttribute('cx', String(x));
    mapPlayerMarker.setAttribute('cy', String(y));
    const altitudeKm = window.CORE_PLANETARY_ENVIRONMENT.getAltitude(groundPosition);
    const altitudeMeters = Math.round(altitudeKm * 1000);
    const altitudeLabel = `${altitudeMeters >= 0 ? '+' : ''}${altitudeMeters.toLocaleString()} m (${altitudeKm >= 0 ? '+' : ''}${altitudeKm.toFixed(3)} km)`;
    if (mapLocation) mapLocation.textContent = `Current location: ${coordinates.latitude.toFixed(3)}° latitude, ${coordinates.longitude.toFixed(3)}° longitude · Altitude: ${altitudeLabel}`;
  }
  function openWorldMap() {
    if (!mapOverlay) return;
    if (!mapOverlay.classList.contains('hidden')) {
      mapOverlay.classList.add('hidden');
      return;
    }
    mapOverlay.classList.remove('hidden');
    if (!mapSvg) buildWorldMap();
    updateWorldMapMarker();
  }

  function createProceduralIdleAnimation(skeletons = []) {
    const group = new BABYLON.AnimationGroup('CORE-Standing-Idle', scene);
    const targets = [];
    skeletons.forEach(skeleton => {
      (skeleton.bones || []).forEach(bone => {
        const name = String(bone.name || '').toLowerCase();
        if (!/(spine1|spine2|^mixamorig:spine$|mixamorig:head$)/i.test(name)) return;
        const base = bone.getRotationQuaternion(BABYLON.Space.LOCAL) || BABYLON.Quaternion.Identity();
        const axis = name.includes('head') ? BABYLON.Axis.X : BABYLON.Axis.X;
        const amplitude = name.includes('head') ? .012 : (name.includes('spine2') ? .018 : .009);
        const delta = BABYLON.Quaternion.RotationAxis(axis, amplitude);
        const forward = base.multiply(delta);
        const backward = base.multiply(BABYLON.Quaternion.RotationAxis(axis, -amplitude * .45));
        const animation = new BABYLON.Animation(
          `CORE-idle-${bone.name}`, 'rotationQuaternion', 30,
          BABYLON.Animation.ANIMATIONTYPE_QUATERNION,
          BABYLON.Animation.ANIMATIONLOOPMODE_CYCLE
        );
        animation.setKeys([
          { frame: 0, value: base.clone() },
          { frame: 45, value: forward },
          { frame: 90, value: backward },
          { frame: 120, value: base.clone() }
        ]);
        group.addTargetedAnimation(animation, bone);
        targets.push(bone);
      });
    });
    if (!targets.length && playerRoot) {
      const animation = new BABYLON.Animation(
        'CORE-idle-breathing', 'position.y', 30,
        BABYLON.Animation.ANIMATIONTYPE_FLOAT,
        BABYLON.Animation.ANIMATIONLOOPMODE_CYCLE
      );
      animation.setKeys([
        { frame: 0, value: playerRoot.position.y },
        { frame: 45, value: playerRoot.position.y + .012 },
        { frame: 90, value: playerRoot.position.y - .006 },
        { frame: 120, value: playerRoot.position.y }
      ]);
      group.addTargetedAnimation(animation, playerRoot);
    }
    group.normalize(0, 120);
    return group;
  }

  function setAnimation(group) {
    if (actionAnimationBusy || !group || activeAnimation === group) return;
    if (activeAnimation) activeAnimation.stop();
    activeAnimation = group;
    if (group.isThreeAction) {
      group.action.reset().setLoop(window.CORE_THREE_RENDERER.THREE.LoopRepeat, Infinity).play();
      group.action.timeScale = group === runningAnimation ? 1.35 : group === walkingAnimation ? .85 : 1;
      return;
    }
    activeAnimation.start(true, 1, activeAnimation.from, activeAnimation.to, false);
    activeAnimation.speedRatio = activeAnimation === runningAnimation ? 1.35
      : activeAnimation === walkingAnimation ? .85 : 1;
  }

  function playAvatarAction(actionType) {
    const group = actionType === 'survey' ? surveyActionAnimation : miningActionAnimation;
    if (!group) return false;
    if (activeAnimation && activeAnimation !== group) activeAnimation.stop();
    actionAnimationBusy = true;
    activeAnimation = group;
    const finish = () => {
      if (activeAnimation !== group) return;
      activeAnimation = null;
      actionAnimationBusy = false;
      setAnimation(isUnderwater ? (swimmingIdleAnimation || idleAnimation) : idleAnimation);
    };
    if (group.isThreeAction) {
      const action = group.action;
      action.reset().setLoop(window.CORE_THREE_RENDERER.THREE.LoopOnce, 1);
      action.clampWhenFinished = true;
      action.timeScale = actionType === 'mining' ? 1 : .92;
      const onFinished = event => {
        if (event.action !== action) return;
        avatarMixer.removeEventListener('finished', onFinished);
        finish();
      };
      avatarMixer.addEventListener('finished', onFinished);
      action.play();
    } else {
      group.onAnimationGroupEndObservable.addOnce(finish);
      group.start(false, 1, group.from, group.to, false);
      group.speedRatio = actionType === 'mining' ? 1.0 : 0.92;
    }
    return true;
  }

  function playJumpClip(group, onEnd) {
    if (!group) { onEnd?.(); return false; }
    if (activeAnimation && activeAnimation !== group) activeAnimation.stop();
    activeAnimation = group;
    if (group.isThreeAction) {
      const action = group.action;
      action.reset().setLoop(window.CORE_THREE_RENDERER.THREE.LoopOnce, 1);
      action.clampWhenFinished = true;
      const onFinished = event => {
        if (event.action !== action) return;
        avatarMixer.removeEventListener('finished', onFinished);
        if (activeAnimation === group) activeAnimation = null;
        onEnd?.();
      };
      avatarMixer.addEventListener('finished', onFinished);
      action.play();
    } else {
      group.onAnimationGroupEndObservable.addOnce(() => {
        if (activeAnimation === group) activeAnimation = null;
        onEnd?.();
      });
      group.start(false, 1, group.from, group.to, false);
    }
    return true;
  }

  function restoreGroundedIdle() { if (jumpAnimationPhase === 'grounded') setAnimation(idleAnimation); }

  function beginJumpAnimation() {
    jumpAnimationPhase = 'takeoff';
    playJumpClip(jumpStartAnimation, () => {
      if (jumpAnimationPhase !== 'takeoff') return;
      jumpAnimationPhase = 'airborne';
      if (jumpAirAnimation) setAnimation(jumpAirAnimation);
    });
    if (!jumpStartAnimation) {
      jumpAnimationPhase = 'airborne';
      if (jumpAirAnimation) setAnimation(jumpAirAnimation);
    }
  }

  function beginLandingAnimation() {
    jumpAnimationPhase = 'landing';
    playJumpClip(jumpLandAnimation, () => { jumpAnimationPhase = 'grounded'; });
    if (!jumpLandAnimation) jumpAnimationPhase = 'grounded';
  }

  function makeCharacterMaterial() {
    const material = new BABYLON.StandardMaterial('core-player-tint', scene);
    if (window.CORE_APPEARANCE) window.CORE_APPEARANCE.applyToMaterial(material, characterAppearance);
    else material.diffuseColor = BABYLON.Color3.FromHexString(characterAppearance.tint);
    material.specularColor = new BABYLON.Color3(.18, .2, .22);
    material.specularPower = 24;
    material.emissiveColor = material.diffuseColor.scale(.18);
    material.ambientColor = new BABYLON.Color3(.24, .27, .31);
    return material;
  }

  function createFallbackCharacter(material) {
    const root = new BABYLON.TransformNode('test-player-root', scene);
    const body = BABYLON.MeshBuilder.CreateCapsule('test-player-body', { height: 0.00145, radius: 0.0003, tessellation: 12 }, scene);
    body.position.y = .0009;
    body.material = material;
    body.parent = root;
    const head = BABYLON.MeshBuilder.CreateSphere('test-player-head', { diameter: 0.00042, segments: 16 }, scene);
    head.position.y = 0.00182;
    head.material = material;
    head.parent = root;
    root.setEnabled(true);
    [body, head].forEach(mesh => {
      mesh.setEnabled(true);
      mesh.isVisible = true;
      mesh.visibility = 1;
    });
    playerRoot = root;
  }

  async function loadThreeCharacter() {
    const THREE = window.CORE_THREE_RENDERER.THREE;
    const { GLTFLoader } = await import('../assets/vendor/three/0.170.0/examples/jsm/loaders/GLTFLoader.js');
    const loader = new GLTFLoader();
    const modelUrl = new URL('../assets/models/characters/core-humanoid.glb', window.location.href).href;
    const gltf = await new Promise((resolve, reject) => loader.load(modelUrl, resolve, undefined, reject));
    if (!gltf.scene) throw new Error('The humanoid GLB did not contain a scene root.');
    playerRoot = new THREE.Group();
    playerRoot.name = 'test-player-root';
    playerVisualRoot = new THREE.Group();
    playerVisualRoot.name = 'test-player-visual-root';
    playerRoot.add(playerVisualRoot);
    playerVisualRoot.add(gltf.scene);
    scene.add(playerRoot);

    const material = new THREE.MeshStandardMaterial({
      color: characterAppearance.tint,
      roughness: .78,
      metalness: .02,
      emissive: new THREE.Color(characterAppearance.tint).multiplyScalar(.18)
    });
    if (window.CORE_APPEARANCE?.applyToMaterial) {
      // Appearance adapters may target the renderer-specific material API.
      try { window.CORE_APPEARANCE.applyToMaterial(material, characterAppearance); } catch (error) {
        console.warn('Three.js appearance adapter was unavailable; using normalized tint.', error);
      }
    }
    gltf.scene.traverse(object => {
      if (!object.isMesh) return;
      object.visible = true;
      object.frustumCulled = true;
      object.castShadow = true;
      object.receiveShadow = true;
      object.material = material;
    });
    playerVisualRoot.updateMatrixWorld(true);
    let bounds = new THREE.Box3().setFromObject(playerVisualRoot);
    if (!bounds.isEmpty()) {
      const size = new THREE.Vector3();
      const center = new THREE.Vector3();
      bounds.getSize(size);
      bounds.getCenter(center);
      const height = Math.max(.001, size.y);
      const scale = .0018 / height;
      playerVisualRoot.scale.setScalar(scale);
      playerVisualRoot.position.set(-center.x * scale, -bounds.min.y * scale, -center.z * scale);
      playerVisualRoot.updateMatrixWorld(true);
    }

    avatarMixer = new THREE.AnimationMixer(gltf.scene);
    avatarThreeActions.clear();
    const actions = new Map();
    for (const clip of gltf.animations || []) {
      const action = avatarMixer.clipAction(clip);
      const wrapper = {
        name: clip.name,
        isThreeAction: true,
        action,
        stop() { action.stop(); }
      };
      actions.set(String(clip.name || '').toLowerCase(), wrapper);
      avatarThreeActions.set(clip.name, wrapper);
    }
    const findClip = (...names) => {
      for (const name of names) {
        const found = actions.get(name.toLowerCase());
        if (found) return found;
      }
      return null;
    };
    walkingAnimation = findClip('Walk');
    runningAnimation = findClip('Run_Anime', 'Jog', 'Sprint', 'Run_Female') || walkingAnimation;
    idleAnimation = findClip('Idle_A', 'Idle_Subtle', 'Rest_Pose', 'Idle_Listening');
    jumpStartAnimation = findClip('Jump_Start');
    jumpAirAnimation = findClip('Jump_air', 'Jump_2');
    jumpLandAnimation = findClip('Jump_Land');
    swimmingAnimation = findClip('Swim_Fwd', 'Swim_Forward', 'Swim_Loop', 'Swim', 'Swimming')
      || [...actions.values()].find(group => /^(swim|swimming)(_|forward|fwd|loop|$)/i.test(group.name.trim())) || null;
    swimmingIdleAnimation = findClip('Swim_Idle', 'Swimming_Idle', 'Treading_Water') || swimmingAnimation;
    surveyActionAnimation = findClip('Interact', 'Idle_Listening');
    miningActionAnimation = findClip('PickUp_Table', 'Interact');
    avatarHeadBone = gltf.scene.getObjectByName('Head')
      || gltf.scene.getObjectByName('mixamorig:Head')
      || gltf.scene.getObjectByName('mixamorigHead')
      || null;
    window.CORE_ANIMATION_CATALOG = (gltf.animations || []).map(clip => ({
      name: clip.name,
      duration: clip.duration,
      tracks: clip.tracks.length
    }));
    window.CORE_PLAY_ANIMATION = (name, loop = false) => {
      const group = actions.get(String(name || '').toLowerCase());
      if (!group) return false;
      if (activeAnimation) activeAnimation.stop();
      activeAnimation = group;
      group.action.reset().setLoop(loop ? THREE.LoopRepeat : THREE.LoopOnce, loop ? Infinity : 1);
      group.action.clampWhenFinished = !loop;
      group.action.play();
      return true;
    };
    if (!idleAnimation) idleAnimation = actions.values().next().value || null;
    setAnimation(idleAnimation);
    if (motionNode) motionNode.textContent = 'Standing by · server controlled';
  }

  async function loadCharacter() {
    if (scene?.isScene && window.CORE_THREE_RENDERER?.THREE) {
      await loadThreeCharacter();
      return;
    }
    const modelDirectory = new URL('../assets/models/characters/', window.location.href).href;
    const result = await BABYLON.SceneLoader.ImportMeshAsync(null, modelDirectory, 'core-humanoid.glb', scene);
    const importedNodes = [...(result.transformNodes || []), ...(result.meshes || [])];
    const importedRoots = [...new Set(importedNodes)].filter(node => !node.parent);
    if (!importedRoots.length) throw new Error('The humanoid model did not contain a usable root node.');

    playerRoot = new BABYLON.TransformNode('test-player-root', scene);
    playerVisualRoot = new BABYLON.TransformNode('test-player-visual-root', scene);
    playerVisualRoot.parent = playerRoot;
    importedRoots.forEach(node => { node.parent = playerVisualRoot; });
    const material = makeCharacterMaterial();
    playerRoot.setEnabled(true);
    playerVisualRoot.setEnabled(true);
    importedNodes.forEach(node => node.setEnabled?.(true));
    result.meshes.forEach(mesh => {
      if (mesh.material) {
        if (mesh.material.subMaterials) mesh.material.subMaterials.forEach(material => { if (material) material.fogEnabled = true; });
        else mesh.material.fogEnabled = true;
      }
      if (mesh.geometry && mesh.getTotalVertices() > 0) {
        mesh.setEnabled(true);
        mesh.isVisible = true;
        mesh.visibility = 1;
        mesh.alwaysSelectAsActiveMesh = true;
        mesh.layerMask = 0x0FFFFFFF;
        mesh.material = material;
        mesh.isPickable = false;
      }
    });
    if (!playerRoot.position) playerRoot.position = BABYLON.Vector3.Zero();
    if (!playerVisualRoot.position) playerVisualRoot.position = BABYLON.Vector3.Zero();
    if (!playerVisualRoot.scaling) playerVisualRoot.scaling = BABYLON.Vector3.One();
    playerRoot.computeWorldMatrix(true);
    playerVisualRoot.computeWorldMatrix(true);
    let bounds = playerVisualRoot.getHierarchyBoundingVectors(true);
    const validBounds = bounds?.min && bounds?.max
      && [bounds.min.x, bounds.min.y, bounds.min.z, bounds.max.x, bounds.max.y, bounds.max.z].every(Number.isFinite);
    if (validBounds) {
      const height = Math.max(.001, bounds.max.y - bounds.min.y);
      // CORE world positions are kilometres; character assets are metre-scale.
      const scale = 0.0018 / height;
      playerVisualRoot.scaling = playerVisualRoot.scaling.multiplyByFloats(scale, scale, scale);
      playerVisualRoot.computeWorldMatrix(true);
      bounds = playerVisualRoot.getHierarchyBoundingVectors(true);
      if (bounds?.min && bounds?.max) {
        playerVisualRoot.position.y -= Number.isFinite(bounds.min.y) ? bounds.min.y : 0;
        playerVisualRoot.position.x -= Number.isFinite(bounds.min.x + bounds.max.x)
          ? (bounds.min.x + bounds.max.x) / 2 : 0;
        playerVisualRoot.position.z -= Number.isFinite(bounds.min.z + bounds.max.z)
          ? (bounds.min.z + bounds.max.z) / 2 : 0;
      }
    } else {
      console.warn('CORE humanoid model has no finite aggregate bounds; retaining its imported transform.');
    }
    playerRoot.computeWorldMatrix(true);
    playerVisualRoot.computeWorldMatrix(true);

    const animationGroups = result.animationGroups || [];
    const byName = new Map(animationGroups.map(group => [String(group.name || '').toLowerCase(), group]));
    const findClip = (...names) => {
      for (const name of names) {
        const match = byName.get(name.toLowerCase());
        if (match) return match;
      }
      return null;
    };
    walkingAnimation = findClip('Walk');
    runningAnimation = findClip('Run_Anime', 'Jog', 'Sprint', 'Run_Female') || walkingAnimation;
    idleAnimation = findClip('Idle_A', 'Idle_Subtle', 'Rest_Pose', 'Idle_Listening');
    jumpStartAnimation = findClip('Jump_Start');
    jumpAirAnimation = findClip('Jump_air', 'Jump_2');
    jumpLandAnimation = findClip('Jump_Land');
    swimmingAnimation = findClip('Swim_Fwd', 'Swim_Forward', 'Swim_Loop', 'Swim', 'Swimming')
      || animationGroups.find(group => /^(swim|swimming)(_|forward|fwd|loop|$)/i.test(String(group.name || '').trim()))
      || null;
    swimmingIdleAnimation = findClip('Swim_Idle', 'Swimming_Idle', 'Treading_Water') || swimmingAnimation;
    surveyActionAnimation = findClip('Interact', 'Idle_Listening');
    miningActionAnimation = findClip('PickUp_Table', 'Interact');
    const headBoneNames = ['head', 'mixamorig:head', 'mixamorighead'];
    const bones = (result.skeletons || []).flatMap(skeleton => skeleton.bones || []);
    avatarHeadBone = bones.find(bone => headBoneNames.includes(String(bone.name || '').toLowerCase()))
      || bones.find(bone => /(^|:)head(\.|$)/i.test(String(bone.name || '')))
      || null;
    if (!swimmingAnimation) console.warn('CORE humanoid GLB has no recognizable swimming animation; underwater movement will retain the current locomotion clip.');

    window.CORE_ANIMATION_CATALOG = animationGroups.map(group => ({
      name: group.name,
      from: group.from,
      to: group.to,
      targetedAnimations: (group.targetedAnimations || []).length
    }));
    window.CORE_PLAY_ANIMATION = (name, loop = false) => {
      const group = byName.get(String(name || '').toLowerCase());
      if (!group) return false;
      if (activeAnimation && activeAnimation !== group) activeAnimation.stop();
      activeAnimation = group;
      group.start(loop, 1, group.from, group.to, false);
      return true;
    };

    const hasStandingIdle = !!idleAnimation && !/walk|run|jog|sprint|jump|swim/i.test(idleAnimation.name);
    if (!hasStandingIdle) idleAnimation = createProceduralIdleAnimation(result.skeletons || []);
    if (!idleAnimation && animationGroups.length) idleAnimation = animationGroups[0];
    setAnimation(idleAnimation);
    if (motionNode) motionNode.textContent = 'Standing by · server controlled';
    if (window.CORE_PLAY_ANIMATION) {
      window.addEventListener('keydown', event => {
        if (!event.altKey || !event.ctrlKey) return;
        const map = { digit1: 'Idle_A', digit2: 'Walk', digit3: 'Run_Anime', digit4: 'Jump_Start', digit5: 'Jump_air', digit6: 'Jump_Land', digit7: 'Swim_Fwd', digit8: 'Interact', digit9: 'PickUp_Table' };
        const clip = map[event.code.toLowerCase()];
        if (clip && window.CORE_PLAY_ANIMATION(clip, false)) { event.preventDefault(); event.stopPropagation(); }
      }, true);
    }
  }

  function updateUnderwaterAnimation(moving = false) {
    const environment = window.CORE_PLANETARY_ENVIRONMENT;
    const headPosition = avatarHeadBone?.getAbsolutePosition?.()
      || (playerRoot ? playerRoot.position.clone().add(environment.getSurfaceNormal(playerRoot.position).scale(1.65)) : null);
    let nextUnderwater = isUnderwater;
    if (headPosition && environment?.getWaterSurfaceRadius) {
      const waterRadius = environment.getWaterSurfaceRadius(headPosition);
      if (typeof waterRadius === 'number') {
        const headRadius = headPosition?.isVector3 ? headPosition.length() : BABYLON.Vector3.Distance(headPosition, BABYLON.Vector3.Zero());
        if (isUnderwater && headRadius > waterRadius + 0.16) nextUnderwater = false;
        else if (!isUnderwater && headRadius < waterRadius - 0.10) nextUnderwater = true;
      } else {
        nextUnderwater = false;
      }
    } else {
      nextUnderwater = false;
    }
    if (nextUnderwater !== isUnderwater) {
      isUnderwater = nextUnderwater;
      if (isUnderwater) {
        jumpHeight = 0;
        jumpVelocity = 0;
        jumpAnimationPhase = 'grounded';
      }
      if (!actionAnimationBusy) setAnimation(isUnderwater ? (moving ? (swimmingAnimation || swimmingIdleAnimation || idleAnimation) : (swimmingIdleAnimation || idleAnimation)) : idleAnimation);
    } else if (isUnderwater && !actionAnimationBusy) {
      if (isUnderwater) setAnimation(moving ? swimmingAnimation : swimmingIdleAnimation);
      // Keep the imported swim clip latched until the head clears the waterline hysteresis band.
    }
  }

  function sendMultiplayerMove(moving) {
    if (!multiplayerRoom || !groundPosition) return;
    const now = performance.now();
    if (now - lastInputSent < 50) return;
    lastInputSent = now;
    const heading = scene?.isScene && window.CORE_THREE_RENDERER?.THREE
      ? rotateVectorByQuaternion(new window.CORE_THREE_RENDERER.THREE.Vector3(0, 0, 1), playerRoot.quaternion)
      : rotateVectorByQuaternion(BABYLON.Axis.Z, playerRoot.rotationQuaternion || BABYLON.Quaternion.Identity());
    const moveDirection = heading.clone();
    if (moveDirection.isVector3) moveDirection.multiplyScalar(moveInputForNetwork());
    else moveDirection.scaleInPlace(moveInputForNetwork());
    const localMovement = window.CORE_PLANETARY_ENVIRONMENT.getLocalMovementComponents(
      groundPosition,
      scene?.isScene ? asPlanetDirection(moveDirection) : moveDirection
    );
    const inputStrafe = Math.max(-1, Math.min(1, Math.round(localMovement.east))); // server-authoritative bounded strafe input
    const inputForward = Math.max(-1, Math.min(1, Math.round(localMovement.north))); // server-authoritative bounded forward input
    multiplayerRoom.send('move', {
      sequence: ++inputSequence,
      forward: inputForward,
      strafe: inputStrafe,
      running: pressed.has('shift')
    });
  }

  function moveInputForNetwork() {
    return (pressed.has('w') || pressed.has('arrowup') ? 1 : 0)
      - (pressed.has('s') || pressed.has('arrowdown') ? 1 : 0);
  }

  function createRemoteNameplate(sessionId, displayName) {
    if (scene?.isScene && window.CORE_THREE_RENDERER?.THREE) {
      const THREE = window.CORE_THREE_RENDERER.THREE;
      const canvas = document.createElement('canvas');
      canvas.width = 512;
      canvas.height = 80;
      const context = canvas.getContext('2d');
      context.clearRect(0, 0, canvas.width, canvas.height);
      context.font = 'bold 42px Arial';
      context.textAlign = 'center';
      context.textBaseline = 'middle';
      context.shadowColor = 'rgba(0,0,0,.9)';
      context.shadowBlur = 8;
      context.fillStyle = '#ffffff';
      context.fillText(String(displayName || 'Explorer').slice(0, 32), 256, 40, 480);
      const texture = new THREE.CanvasTexture(canvas);
      texture.colorSpace = THREE.SRGBColorSpace;
      const material = new THREE.MeshBasicMaterial({ map: texture, transparent: true, depthWrite: false, side: THREE.DoubleSide });
      const plane = new THREE.Mesh(new THREE.PlaneGeometry(0.0022, 0.00034), material);
      plane.name = `remote-name-${sessionId}`;
      plane.position.y = 0.00205;
      plane.userData.coreBillboard = true;
      plane.onBeforeRender = (_renderer, _scene, camera) => plane.quaternion.copy(camera.quaternion);
      return plane;
    }
    const plane = BABYLON.MeshBuilder.CreatePlane(`remote-name-${sessionId}`, { width: 0.0022, height: 0.00034 }, scene);
    plane.billboardMode = BABYLON.Mesh.BILLBOARDMODE_ALL;
    plane.position.y = 0.00205;
    const texture = new BABYLON.DynamicTexture(`remote-name-texture-${sessionId}`, { width: 512, height: 80 }, scene, true);
    texture.hasAlpha = true;
    texture.drawText(String(displayName || 'Explorer').slice(0, 32), 12, 58, 'bold 42px Arial', '#ffffff', 'transparent', true);
    const material = new BABYLON.StandardMaterial(`remote-name-material-${sessionId}`, scene);
    material.diffuseTexture = texture;
    material.emissiveColor = new BABYLON.Color3(1, 1, 1);
    material.disableLighting = true;
    material.backFaceCulling = false;
    plane.material = material;
    return plane;
  }

  function createRemoteAvatar(sessionId, snapshot) {
    if (scene?.isScene && window.CORE_THREE_RENDERER?.THREE) {
      const THREE = window.CORE_THREE_RENDERER.THREE;
      const root = new THREE.Group();
      root.name = `remote-player-${sessionId}`;
      const tint = /^#[0-9a-f]{6}$/i.test(String(snapshot.appearanceTint || '')) ? String(snapshot.appearanceTint) : '#e29d52';
      const saturation = Math.max(0, Math.min(200, Number(snapshot.appearanceSaturation) || 100)) / 100;
      const color = new THREE.Color(tint);
      const gray = new THREE.Color(0x808080);
      color.lerp(gray, 1 - saturation);
      const material = new THREE.MeshStandardMaterial({ color, emissive: color.clone().multiplyScalar(.14), roughness: .78, metalness: .02 });
      const body = new THREE.Mesh(new THREE.CapsuleGeometry(.0003, .00085, 4, 10), material);
      body.name = `remote-body-${sessionId}`;
      body.position.y = .0009;
      root.add(body);
      const nameplate = createRemoteNameplate(sessionId, snapshot.displayName);
      root.add(nameplate);
      scene.add(root);
      return { root, body, nameplate, target: null, targetYaw: 0, running: false, appearanceSaturation: saturation, isThree: true };
    }
    const root = new BABYLON.TransformNode(`remote-player-${sessionId}`, scene);
    const body = BABYLON.MeshBuilder.CreateCapsule(`remote-body-${sessionId}`, { height: 0.00145, radius: 0.0003, tessellation: 10 }, scene);
    body.position.y = .0009;
    const material = new BABYLON.StandardMaterial(`remote-mat-${sessionId}`, scene);
    const tint = /^#[0-9a-f]{6}$/i.test(String(snapshot.appearanceTint || '')) ? String(snapshot.appearanceTint) : '#e29d52';
    material.diffuseColor = BABYLON.Color3.FromHexString(tint);
    material.emissiveColor = material.diffuseColor.scale(.14);
    const saturation = Math.max(0, Math.min(200, Number(snapshot.appearanceSaturation) || 100)) / 100;
    material.diffuseColor = BABYLON.Color3.Lerp(new BABYLON.Color3(.5, .5, .5), material.diffuseColor, saturation);
    body.material = material;
    body.parent = root;
    const nameplate = createRemoteNameplate(sessionId, snapshot.displayName);
    nameplate.parent = root;
    return { root, body, nameplate, target: null, targetYaw: 0, running: false, appearanceSaturation: saturation };
  }

  function updateRemotePlayers(deltaSeconds = 0.05) {
    remotePlayers.forEach(entry => {
      if (!entry.target) return;
      const blend = Math.min(1, Math.max(.05, deltaSeconds * 10));
      if (entry.isThree) {
        entry.root.position.lerp(entry.target, blend);
      } else {
        entry.root.position = BABYLON.Vector3.Lerp(entry.root.position, entry.target, blend);
      }
      if (Number.isFinite(entry.targetYaw)) entry.root.rotation.y += shortestAngle(entry.root.rotation.y, entry.targetYaw) * blend;
      const remote = entry;
      if (remote.isThree) remote.body.scale.y = remote.running ? 1.015 : 1;
      else remote.body.scaling.y = remote.running ? 1.015 : 1;
    });
  }

  function shortestAngle(from, to) {
    return Math.atan2(Math.sin(to - from), Math.cos(to - from));
  }

  function applyRemoteState(sessionId, snapshot) {
    if (!snapshot || !scene) return;
    let entry = remotePlayers.get(sessionId);
    if (!entry) {
      entry = createRemoteAvatar(sessionId, snapshot);
      remotePlayers.set(sessionId, entry);
    }
    const transform = snapshot.transform || snapshot;
    const renderedPosition = window.CORE_PLANETARY_ENVIRONMENT.getRenderedSurfacePosition(
      window.CORE_PLANETARY_ENVIRONMENT.fromLocalCoordinates(Number(transform.x) || 0, Number(transform.z) || 0)
    );
    entry.target = entry.isThree
      ? new window.CORE_THREE_RENDERER.THREE.Vector3(renderedPosition.x, renderedPosition.y, renderedPosition.z)
      : renderedPosition;
    entry.targetYaw = Number(transform.rotationY) || 0;
    entry.running = snapshot.running === true;
    const brightness = Math.max(50, Math.min(150, Number(snapshot.appearanceBrightness) || 100)) / 100;
    if (entry.body?.material) {
      if (entry.isThree) entry.body.material.emissive.copy(entry.body.material.color).multiplyScalar(.14 * brightness);
      else entry.body.material.emissiveColor = entry.body.material.diffuseColor.scale(.14 * brightness);
    }
    if (entry.isThree) entry.body.scale.y = entry.running ? 1.015 : 1;
    else entry.body.scaling.y = entry.running ? 1.015 : 1;
  }

  function removeRemotePlayer(sessionId) {
    const entry = remotePlayers.get(sessionId);
    if (!entry) return;
    if (entry.isThree) {
      entry.root.removeFromParent();
      entry.root.traverse(object => {
        object.geometry?.dispose?.();
        const materials = Array.isArray(object.material) ? object.material : [object.material];
        materials.filter(Boolean).forEach(material => {
          material.map?.dispose?.();
          material.dispose?.();
        });
      });
    } else {
      entry.root.dispose();
    }
    remotePlayers.delete(sessionId);
  }

  function setMultiplayerStatus(text) {
    if (multiplayerStatus) multiplayerStatus.textContent = text;
  }

  async function connectMultiplayer() {
    if (!multiplayerUrl || !window.Colyseus?.Client) return;
    setMultiplayerStatus('Multiplayer: connecting…');
    try {
      const apiRoot = String(boot.apiRoot || '').replace(/\/$/, '');
      const grantResponse = await fetch(`${apiRoot}/api/multiplayer-token.php`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CORE-CSRF': String(boot.csrfToken || document.body.dataset.csrfToken || '')
        },
        body: JSON.stringify({ character_id: boot.character.id, world_id: boot.world.id })
      });
      const grant = await grantResponse.json().catch(() => null);
      if (!grantResponse.ok || !grant?.ok || !grant.token) {
        throw new Error(grant?.error?.message || `Multiplayer authorization failed (${grantResponse.status}).`);
      }
      multiplayerClient = new window.Colyseus.Client(multiplayerUrl);
      multiplayerClient.auth.token = grant.token;
      multiplayerRoom = await multiplayerClient.joinOrCreate('universe', {
        universeId: boot.universeId,
        systemId: boot.system.id,
        locationId: boot.world.id,
        world_id: boot.world.id,
        displayName: boot.character.name || 'Explorer'
      });
      setMultiplayerStatus(`Multiplayer: connected (${multiplayerRoom.sessionId.slice(0, 6)})`);
      const spawnLocal = window.CORE_PLANETARY_ENVIRONMENT.toLocalCoordinates(groundPosition);
      multiplayerRoom.send('set-position', { x: spawnLocal.x, z: spawnLocal.z, reason: 'initial-spawn' });
      multiplayerRoom.onMessage('player-transforms', payload => {
        (payload?.players || []).forEach(playerState => {
          if (playerState.sessionId === multiplayerRoom.sessionId) {
            const transform = playerState.transform || {};
            authoritativeTransform = { x: Number(transform.x) || 0, z: Number(transform.z) || 0, rotationY: Number(transform.rotationY) || 0 };
          } else {
            applyRemoteState(playerState.sessionId, playerState);
          }
        });
      });
      multiplayerRoom.onMessage('world-state', payload => {
        (payload?.players || []).forEach(playerState => {
          if (playerState.sessionId !== multiplayerRoom.sessionId) applyRemoteState(playerState.sessionId, playerState);
        });
      });
      multiplayerRoom.onMessage('player-joined', playerState => applyRemoteState(playerState.sessionId, playerState));
      multiplayerRoom.onMessage('player-left', payload => removeRemotePlayer(payload?.sessionId));
      multiplayerRoom.onLeave(() => {
        multiplayerRoom = null;
        setMultiplayerStatus('Multiplayer: disconnected (local movement active)');
      });
      multiplayerRoom.onError(() => {
        setMultiplayerStatus('Multiplayer: connection error (local movement active)');
      });
    } catch (_) {
      setMultiplayerStatus('Multiplayer: server unavailable (local movement active)');
    }
  }

  function setCameraMode(mode) {
    if (scene?.isScene && window.CORE_THREE_RENDERER?.THREE) {
      cameraMode = mode === 'firstPerson' ? 'firstPerson' : (mode === 'close' ? 'close' : 'thirdPerson');
      if (playerRoot) playerRoot.visible = cameraMode !== 'firstPerson';
      sceneLifecycle?.setCameraDistance?.(cameraMode === 'firstPerson' ? 0.00025 : (cameraMode === 'close' ? 0.0012 : 0.0072));
      return;
    }
    const camera = scene?.activeCamera;
    if (!camera || !playerRoot) return;
    cameraMode = mode === 'firstPerson' ? 'firstPerson' : (mode === 'close' ? 'close' : 'thirdPerson');
    camera._coreFirstPersonMode = mode === 'firstPerson';
    if (cameraMode === 'firstPerson') {
      camera.lowerRadiusLimit = 0.00025;
      camera.upperRadiusLimit = 0.00025;
      camera.wheelDeltaPercentage = 0;
      camera.radius = 0.00025;
      playerRoot.setEnabled(mode !== 'firstPerson');
    } else {
      camera.lowerRadiusLimit = cameraMode === 'close' ? 0.00028 : 0.0008;
      camera.upperRadiusLimit = 0.024;
      camera.radius = Math.max(camera.radius, camera.lowerRadiusLimit);
      playerRoot.setEnabled(true);
    }
  }

  function onCameraWheel(event) {
    if (!scene?.activeCamera || !playerRoot) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    const camera = scene.activeCamera;
    if (event.deltaY < 0) {
      if (cameraMode === 'firstPerson') return;
      if (camera.radius <= 0.000285) setCameraMode('firstPerson');
      else {
        camera.lowerRadiusLimit = 0.00028;
        camera.radius = Math.max(0.00028, camera.radius * .82);
      }
    } else {
      if (cameraMode === 'firstPerson') setCameraMode('close');
      else camera.radius = Math.min(0.024, camera.radius * 1.22);
    }
  }

  function initializeScene() {
    if (window.CORE_RENDERER?.create) {
      sceneLifecycle = window.CORE_RENDERER.create(canvas, {
        onContextLost: () => recordCoreRenderEvent('webgl-context-lost', 'WebGL context lost; browser restoration may be attempted.'),
        onContextRestored: () => recordCoreRenderEvent('webgl-context-restored', 'WebGL context restored.')
      });
      engine = sceneLifecycle.engine;
      scene = sceneLifecycle.scene;
    } else {
      // Compatibility fallback for cached pages where the new lifecycle module is unavailable.
      engine = new BABYLON.Engine(canvas, true, { preserveDrawingBuffer: true, stencil: true, antialias: true, useReverseDepthBuffer: true });
      scene = new BABYLON.Scene(engine);
    }
    coreRenderedFrameCount = 0;
    coreRenderFailureCount = 0;
    coreLastRenderAt = null;
    scene.onAfterRenderObservable.add(() => {
      coreRenderedFrameCount++;
      coreLastRenderAt = performance.now();
    });
    const coreRenderDiagnosticEvents = [];
    const recordCoreRenderEvent = (type, detail = {}) => {
      const entry = { type, at: new Date().toISOString(), detail: String(detail?.message || detail?.reason || detail || '').slice(0, 1200) };
      coreRenderDiagnosticEvents.push(entry);
      if (coreRenderDiagnosticEvents.length > 80) coreRenderDiagnosticEvents.shift();
      console.error('CORE render diagnostic event.', entry);
    };
    const coreErrorListener = event => recordCoreRenderEvent('window-error', {
      message: event?.message || 'Unknown window error',
      filename: event?.filename || '', line: event?.lineno || 0, column: event?.colno || 0
    });
    const coreRejectionListener = event => recordCoreRenderEvent('unhandled-rejection', event?.reason || 'Unknown rejection');
    const coreContextLostListener = event => {
      event?.preventDefault?.();
      recordCoreRenderEvent('webgl-context-lost', 'WebGL context lost; browser restoration may be attempted.');
    };
    const coreContextRestoredListener = () => recordCoreRenderEvent('webgl-context-restored', 'WebGL context restored.');
    window.addEventListener('error', coreErrorListener);
    window.addEventListener('unhandledrejection', coreRejectionListener);
    if (!sceneLifecycle) {
      canvas.addEventListener('webglcontextlost', coreContextLostListener, false);
      canvas.addEventListener('webglcontextrestored', coreContextRestoredListener, false);
    }
    window.CORE_RENDER_DIAGNOSTICS = () => {
      const activeCamera = scene?.activeCamera || null;
      const rect = canvas?.getBoundingClientRect?.();
      const gl = engine?._gl || null;
      const localTerrain = scene?.getMeshByName('core-local-terrain-relief') || null;
      const planetTerrain = scene?.getMeshByName('core-planetary-terrain') || null;
      const meshState = mesh => {
        if (!mesh) return null;
        mesh.computeWorldMatrix(true);
        const bounds = mesh.getBoundingInfo?.()?.boundingBox;
        return {
          enabled: mesh.isEnabled(), visible: mesh.isVisible, visibility: mesh.visibility,
          vertices: mesh.getTotalVertices(), indices: mesh.getIndices()?.length || 0,
          buffers: {
            positions: mesh.getVerticesData?.(BABYLON.VertexBuffer.PositionKind)?.length || 0,
            normals: mesh.getVerticesData?.(BABYLON.VertexBuffer.NormalKind)?.length || 0,
            colors: mesh.getVerticesData?.(BABYLON.VertexBuffer.ColorKind)?.length || 0,
            positionsFinite: (() => { const values = mesh.getVerticesData?.(BABYLON.VertexBuffer.PositionKind); return values ? Array.from(values).every(Number.isFinite) : false; })()
          },
          materialReady: Boolean(mesh.material?.isReady?.(mesh)),
          position: mesh.getAbsolutePosition?.().asArray?.() || null,
          boundsMin: bounds?.minimumWorld?.asArray?.() || null,
          boundsMax: bounds?.maximumWorld?.asArray?.() || null,
          layerMask: mesh.layerMask, renderingGroupId: mesh.renderingGroupId,
          material: mesh.material ? {
            name: mesh.material.name, alpha: mesh.material.alpha,
            alphaMode: mesh.material.alphaMode, backFaceCulling: mesh.material.backFaceCulling,
            useVertexColors: mesh.material.useVertexColors, vertexColor: mesh.material.vertexColor,
            diffuseColor: mesh.material.diffuseColor?.asArray?.() || null,
            emissiveColor: mesh.material.emissiveColor?.asArray?.() || null
          } : null
        };
      };
      const report = {
        renderFrames: coreRenderedFrameCount, renderFailures: coreRenderFailureCount,
        lastRenderAt: coreLastRenderAt, sceneDisposed: Boolean(scene?.isDisposed),
        canvas: {
          clientWidth: canvas?.clientWidth || 0, clientHeight: canvas?.clientHeight || 0,
          backingWidth: canvas?.width || 0, backingHeight: canvas?.height || 0,
          rect: rect ? { x: rect.x, y: rect.y, width: rect.width, height: rect.height } : null,
          connected: Boolean(canvas?.isConnected)
        },
        engine: {
          renderWidth: engine?.getRenderWidth?.() || 0, renderHeight: engine?.getRenderHeight?.() || 0,
          hardwareScalingLevel: engine?.getHardwareScalingLevel?.() ?? null,
          webglContextLost: Boolean(gl?.isContextLost?.()),
          maxTextureSize: engine?.getCaps?.()?.maxTextureSize || null
        },
        camera: activeCamera ? {
          name: activeCamera.name, position: activeCamera.globalPosition?.asArray?.() || null,
          target: activeCamera.getTarget?.()?.asArray?.() || null,
          minZ: activeCamera.minZ, maxZ: activeCamera.maxZ, layerMask: activeCamera.layerMask
        } : null,
        activeMeshes: (() => {
          const active = scene?.getActiveMeshes?.();
          if (!active?.data) return [];
          return Array.from({ length: Math.min(active.length, 100) }, (_, index) => active.data[index]?.name).filter(Boolean);
        })(),
        localTerrain: meshState(localTerrain), planetTerrain: meshState(planetTerrain),
        recentErrors: coreRenderDiagnosticEvents.slice()
      };
      console.info('CORE render pipeline diagnostics v2', report);
      return report;
    };
    window.CORE_RENDER_DIAGNOSTICS_EXPORT = () => {
      const report = window.CORE_RENDER_DIAGNOSTICS?.();
      const payload = { generatedAt: new Date().toISOString(), version: boot.version || null, report };
      const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = `core-render-diagnostics-${new Date().toISOString().replace(/[:.]/g, '-')}.json`;
      document.body.appendChild(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
      return payload;
    };
    window.CORE_DIAGNOSTICS?.captureScene(scene, 'planetary-world');
    scene.clearColor = new BABYLON.Color4(.015, .02, .045, 1);
    scene.fogMode = BABYLON.Scene.FOGMODE_EXP2;
    scene.fogDensity = .0022;
    scene.fogColor = new BABYLON.Color3(.015, .02, .045);

    const camera = new BABYLON.ArcRotateCamera('playerCamera', -Math.PI / 2, Math.PI / 2.6, 0.0072, BABYLON.Vector3.Zero(), scene);
    camera.attachControl(canvas, true);
    // CORE renders a 6,400 km-radius world and distant orbital bodies in the
    // same scene. Reverse depth keeps the near-surface avatar/terrain from
    // collapsing into the depth buffer at this scale.
    camera.minZ = 0.00005;
    camera.maxZ = Math.max(250000, 50000);
    camera.fov = Math.max(camera.fov, 1.3);
    camera.layerMask = 0x0FFFFFFF;
    scene.activeCamera = camera;
    camera.lowerRadiusLimit = 0.0008;
    camera.upperRadiusLimit = 0.024;
    camera.lowerBetaLimit = .08;
    camera.upperBetaLimit = Math.PI - .08;
    camera.wheelPrecision = 36;
    canvas.addEventListener('wheel', onCameraWheel, { capture: true, passive: false });
    camera.panningSensibility = 0;

    const hemi = new BABYLON.HemisphericLight('hemiLight', new BABYLON.Vector3(0, 1, 0), scene);
    hemi.intensity = 1.05;
    hemi.groundColor = new BABYLON.Color3(.18, .2, .26);
    const sun = new BABYLON.DirectionalLight('sunLight', new BABYLON.Vector3(-.45, -.85, -.35), scene);
    sun.intensity = 1.65;

    const environment = window.CORE_PLANETARY_ENVIRONMENT.create(scene);
    currentHex = environment.centerHex;

    let astronomy = null;
    if (window.CORE_ASTRONOMICAL_ENVIRONMENT) {
      try {
        // The astronomy module accepts the Babylon Scene as its first
        // positional argument. Passing an options object breaks its internal
        // scene lifecycle and can abort world startup.
        const initialCameraDirection = camera.getDirection(BABYLON.Axis.Z);
        const entryCameraHeading = camera.getTarget().subtract(camera.position).normalize() || initialCameraDirection;
        astronomy = window.CORE_ASTRONOMICAL_ENVIRONMENT.create(
          scene,
          boot,
          entryCameraHeading
        );
      } catch (error) {
        console.error('CORE astronomy initialization failed; continuing with planetary rendering.', error);
        astronomy = null;
      }
    }

    return { camera, astronomy };
  }

  function rotateVectorByQuaternion(vector, quaternion) {
    if (vector?.isVector3 && quaternion?.isQuaternion) return vector.clone().applyQuaternion(quaternion);
    // Quaternion-vector rotation without Matrix.FromQuaternion, which is not
    // part of the Babylon.js 9.x Matrix API.
    const qv = new BABYLON.Vector3(quaternion.x, quaternion.y, quaternion.z);
    const twiceCross = BABYLON.Vector3.Cross(qv, vector).scale(2);
    return vector.add(twiceCross.scale(quaternion.w))
      .add(BABYLON.Vector3.Cross(qv, twiceCross));
  }

  function asPlanetDirection(value) {
    const THREE = window.CORE_THREE_RENDERER?.THREE;
    if (!THREE) throw new Error('Three.js vector support is not ready.');
    const vector = new THREE.Vector3(Number(value?.x) || 0, Number(value?.y) || 0, Number(value?.z) || 0);
    vector.clone = () => asPlanetDirection(vector);
    vector.subtract = other => vector.sub(other);
    vector.lengthSquared = () => vector.lengthSq();
    vector.scale = amount => vector.multiplyScalar(amount);
    return vector;
  }

  function updateHud(astronomy, moving) {
    const coordinates = window.CORE_PLANETARY_ENVIRONMENT.getCoordinates(groundPosition);
    if (coordinatesNode) {
      coordinatesNode.textContent = `${coordinates.latitude.toFixed(3)}°, ${coordinates.longitude.toFixed(3)}°`;
    }
    const timeState = astronomy?.getTimeState?.();
    if (timeState) {
      if (localTimeNode) {
        const hours = String(Math.floor(timeState.localHour)).padStart(2, '0');
        const minutes = String(Math.floor((timeState.localHour % 1) * 60)).padStart(2, '0');
        localTimeNode.textContent = `${hours}:${minutes}`;
      }
      if (dayCountNode) dayCountNode.textContent = `Day ${timeState.dayIndex}`;
      if (dayIconNode) {
        dayIconNode.textContent = timeState.phase === 'day' ? '☀' : (timeState.phase === 'night' ? '☾' : '◐');
        dayIconNode.setAttribute('aria-label', timeState.phase);
      }
    }
    if (motionNode) {
      motionNode.textContent = developerFlyMode
        ? (moving ? `Flying (${flySpeed} km/s)` : 'Flying (hover)')
        : (isUnderwater ? (moving ? 'Swimming' : 'Treading water') : (jumpHeight > .00002 ? 'Airborne' : (moving ? (pressed.has('shift') ? 'Running' : 'Walking') : 'Standing')));
    }
    if (mapOverlay && !mapOverlay.classList.contains('hidden')) updateWorldMapMarker();
  }

  async function startThreeWorld() {
    const THREE = window.CORE_THREE_RENDERER?.THREE;
    const env = window.CORE_PLANETARY_ENVIRONMENT;
    const toThreeVector = value => value?.isVector3
      ? value.clone()
      : new THREE.Vector3(Number(value?.x) || 0, Number(value?.y) || 0, Number(value?.z) || 0);
    if (!THREE || !window.CORE_THREE_WORLD_RUNTIME || !env) {
      throw new Error('The Three.js world runtime, renderer, and planetary environment must all be loaded.');
    }

    await env.load(boot);
    const runtime = window.CORE_THREE_WORLD_RUNTIME.create(canvas, { boot, autoStart: false, getPlayerPosition: () => groundPosition || env.spawnPosition });
    sceneLifecycle = runtime;
    scene = runtime.scene;
    const camera = runtime.camera;
    await env.waitForLocalTerrainReady(30000);

    window.CORE_TERRAIN_DIAGNOSTICS = (position = groundPosition) => {
      const diagnostics = env.getTerrainDiagnostics(position || env.spawnPosition);
      console.info('CORE terrain diagnostics', diagnostics);
      return diagnostics;
    };
    window.CORE_RENDER_DIAGNOSTICS = () => {
      const terrain = scene.getObjectByName('core-local-terrain-relief');
      const planet = scene.getObjectByName('core-planetary-terrain');
      const report = {
        renderer: 'three.js', frames: runtime.lifecycle.frameCount,
        canvas: { width: canvas.width, height: canvas.height },
        camera: { position: camera.position.toArray(), near: camera.near, far: camera.far },
        planet: planet ? { vertices: planet.geometry?.getAttribute('position')?.count || 0 } : null,
        localTerrain: terrain ? { vertices: terrain.geometry?.getAttribute('position')?.count || 0 } : null,
        remotePlayers: remotePlayers.size, player: playerRoot?.position?.toArray?.() || null
      };
      console.info('CORE Three.js render diagnostics', report);
      return report;
    };

    try { await loadCharacter(); }
    catch (error) { console.error('CORE humanoid GLB failed; using Three.js fallback.', error); }
    if (!playerRoot) {
      playerRoot = new THREE.Group();
      playerRoot.name = 'test-player-root';
      const material = new THREE.MeshStandardMaterial({
        color: characterAppearance.tint, roughness: .8,
        emissive: new THREE.Color(characterAppearance.tint).multiplyScalar(.12)
      });
      const body = new THREE.Mesh(new THREE.CapsuleGeometry(.0003, .00085, 4, 12), material);
      body.position.y = .0009;
      const head = new THREE.Mesh(new THREE.SphereGeometry(.00021, 16, 12), material);
      head.position.y = .00182;
      playerRoot.add(body, head);
      scene.add(playerRoot);
    }

    groundPosition = env.spawnPosition.clone();
    lastReconciledPatchRevision = env.localPatchRevision;
    let previousNormal = toThreeVector(env.getSurfaceNormal(groundPosition)).normalize();
    let facingDirection = toThreeVector(env.getNorthTangent(groundPosition)).normalize();
    playerRoot.position.set(groundPosition.x, groundPosition.y, groundPosition.z);
    playerRoot.quaternion.copy(orientCharacterToSurface(previousNormal, facingDirection));
    runtime.setCameraTarget(playerRoot.position);
    runtime.setCameraDistance(0.0072);
    positionCameraAboveSurface(
      camera,
      playerRoot.position.clone().addScaledVector(previousNormal, 0.0012),
      previousNormal
    );
    if (loading) loading.classList.add('hidden');
    currentHex = env.spawnHex || currentHex;
    renderProceduralGrass();
    void refreshSurfaceNodeWorldVisuals();
    connectMultiplayer();

    let lastTime = performance.now();
    let frameId = 0;
    let active = true;
    const tick = time => {
      frameId = 0;
      if (!active || disposed) return;
      const delta = Math.min(.05, Math.max(.001, (time - lastTime) / 1000));
      lastTime = time;
      try {
        avatarMixer?.update(delta);
        const turnInput = actionAnimationBusy ? 0
          : ((pressed.has('d') || pressed.has('arrowright') ? 1 : 0)
            - (pressed.has('a') || pressed.has('arrowleft') ? 1 : 0));
        const moveInput = actionAnimationBusy ? 0
          : ((pressed.has('w') || pressed.has('arrowup') ? 1 : 0)
            - (pressed.has('s') || pressed.has('arrowdown') ? 1 : 0));
        const moving = turnInput !== 0 || moveInput !== 0;
        const normal = toThreeVector(env.getSurfaceNormal(groundPosition));
        facingDirection = rotateVectorBetweenNormals(facingDirection, previousNormal, normal);
        if (turnInput) facingDirection.applyAxisAngle(normal, -turnInput * 2.4 * delta).normalize();
        if (moveInput) {
          const distance = ((pressed.has('shift') ? speedRun : speedWalk) * delta) / 1000;
          groundPosition = env.moveOnSurface(groundPosition, asPlanetDirection(facingDirection.clone().multiplyScalar(moveInput)), distance, true);
          env.updateLocalPatch(groundPosition, false);
        }
        if (jumpHeight > 0 || jumpVelocity !== 0) {
          jumpHeight += jumpVelocity * delta;
          jumpVelocity -= gravityAcceleration * delta;
          if (jumpHeight <= 0) {
            jumpHeight = 0;
            jumpVelocity = 0;
            jumpAnimationPhase = 'grounded';
            restoreGroundedIdle();
          }
        }
        const movedNormal = toThreeVector(env.getSurfaceNormal(groundPosition));
        playerRoot.position.set(
          groundPosition.x + movedNormal.x * jumpHeight,
          groundPosition.y + movedNormal.y * jumpHeight,
          groundPosition.z + movedNormal.z * jumpHeight
        );
        playerRoot.quaternion.copy(orientCharacterToSurface(movedNormal, facingDirection));
        runtime.setCameraTarget(playerRoot.position);
        previousNormal = movedNormal;

        if (!actionAnimationBusy && jumpAnimationPhase === 'grounded') {
          if (moveInput) setAnimation(pressed.has('shift') ? runningAnimation : walkingAnimation);
          else restoreGroundedIdle();
        }
        updateUnderwaterAnimation(moving);
        renderProceduralGrass();
        // The composed Three.js runtime owns water and astronomy updates.
        if (multiplayerRoom) {
          sendMultiplayerMove(moving);
          if (authoritativeTransform && jumpHeight === 0) {
            const target = env.getRenderedSurfacePosition(env.fromLocalCoordinates(authoritativeTransform.x, authoritativeTransform.z));
            const current = new THREE.Vector3(groundPosition.x, groundPosition.y, groundPosition.z);
            current.lerp(new THREE.Vector3(target.x, target.y, target.z), Math.min(1, delta * (moving ? 3.5 : 12)));
            groundPosition = current;
          }
          updateRemotePlayers(delta);
        }
        updateHud(runtime.astronomy, moving);
      } catch (error) { console.error('CORE Three.js world update failed.', error); }
      runtime.render(time);
      if (active && !disposed) frameId = window.requestAnimationFrame(tick);
    };

    const onKeyDown = event => {
      const target = event.target;
      if (event.ctrlKey || event.metaKey || event.altKey || target?.isContentEditable
        || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target?.tagName)) return;
      if (!overlay?.classList.contains('hidden') && !overlay.classList.contains('world-overlay-docked')) return;
      const key = String(event.key || '').toLowerCase();
      if (movementKeys.has(key)) {
        pressed.add(key);
        // Prevent page scrolling while the canvas owns movement input.
        event.preventDefault();
        if (key === ' ' && jumpHeight === 0 && !isUnderwater && !actionAnimationBusy) {
          jumpVelocity = jumpImpulse; jumpHeight = .00001; beginJumpAnimation();
        }
      }
      if (key === 'f') { setCameraMode(cameraMode === 'firstPerson' ? 'thirdPerson' : 'firstPerson'); event.preventDefault(); }
      if (key === 'm') { openWorldMap(); event.preventDefault(); }
      if (key === 'v') { toggleGameplayWindow('environment', showEnvironmentalBriefing); event.preventDefault(); }
      if (key === 'c') { toggleGameplayWindow('character', showCharacterInfo); event.preventDefault(); }
      if (key === 'i') { toggleGameplayWindow('inventory', showInventory); event.preventDefault(); }
      if (key === 'k') { toggleGameplayWindow('skills', showSkills); event.preventDefault(); }
      if (key === 'r') { toggleGameplayWindow('crafting', showCrafting); event.preventDefault(); }
      if (key === 'escape') { if (menuContextActive) closePanels(); else showMainMenu(); event.preventDefault(); }
    };
    const onKeyUp = event => pressed.delete(String(event.key || '').toLowerCase());
    // A tab switch or lost window focus must never leave movement keys latched.
    const onBlur = () => pressed.clear();
    window.addEventListener('keydown', onKeyDown, true);
    window.addEventListener('keyup', onKeyUp, true);
    window.addEventListener('blur', onBlur);
    overlay?.addEventListener('click', event => {
      if (event.target.closest('[data-overlay-close], [data-resume]')) { closePanels(); return; }
      if (event.target.closest('[data-menu-back]')) { showMainMenu(); return; }
      const trigger = event.target.closest('[data-menu]');
      if (trigger) showMenuSection(trigger.dataset.menu || '');
    });
    document.getElementById('worldMapClose')?.addEventListener('click', () => mapOverlay?.classList.add('hidden'));
    window.addEventListener('beforeunload', () => {
      active = false;
      if (frameId) window.cancelAnimationFrame(frameId);
      window.removeEventListener('keydown', onKeyDown, true);
      window.removeEventListener('keyup', onKeyUp, true);
      window.removeEventListener('blur', onBlur);
    }, { once: true });
    frameId = window.requestAnimationFrame(tick);
    window.CORE_THREE_WORLD = Object.freeze({
      runtime,
      get player() { return playerRoot; },
      get position() { return groundPosition?.clone?.() || null; },
      get isRunning() { return active && !disposed; },
      dispose() { active = false; if (frameId) window.cancelAnimationFrame(frameId); runtime.dispose(); }
    });
  }

  async function start() {
    try {
      const deadline = performance.now() + 10000;
      while (!window.CORE_THREE_WORLD_RUNTIME || !window.CORE_THREE_RENDERER) {
        if (performance.now() > deadline) throw new Error('Three.js world modules did not finish loading.');
        await new Promise(resolve => setTimeout(resolve, 25));
      }
      await startThreeWorld();
      return;
    } catch (error) {
      showError(error?.message || 'Unable to initialize the Three.js planetary world.');
      console.error('CORE Three.js world startup failed.', error);
      return;
    }
    try {
      await window.CORE_PLANETARY_ENVIRONMENT.load(boot);
      const { camera, astronomy } = initializeScene();
      // The distant globe is only a fallback. Do not declare the world ready
      // until the high-resolution player terrain has finished building;
      // otherwise the user can enter a sky-only scene while the local mesh is
      // still being generated.
      await window.CORE_PLANETARY_ENVIRONMENT.waitForLocalTerrainReady(30000);
      window.CORE_TERRAIN_DIAGNOSTICS = (position = groundPosition) => {
        const diagnostics = window.CORE_PLANETARY_ENVIRONMENT.getTerrainDiagnostics(position || window.CORE_PLANETARY_ENVIRONMENT.spawnPosition);
        console.info('CORE terrain diagnostics', diagnostics);
        return diagnostics;
      };
      try {
        await loadCharacter();
      } catch (characterError) {
        // A missing or malformed avatar asset must not prevent the planetary
        // scene from becoming playable. Keep the asset failure visible in the
        // console and use the built-in capsule avatar for this session.
        console.error('CORE humanoid asset failed to load; using fallback avatar.', characterError);
      }
      if (!playerRoot) createFallbackCharacter(makeCharacterMaterial());

      groundPosition = window.CORE_PLANETARY_ENVIRONMENT.spawnPosition.clone();
      lastReconciledPatchRevision = window.CORE_PLANETARY_ENVIRONMENT.localPatchRevision;
      let previousNormal = window.CORE_PLANETARY_ENVIRONMENT.getSurfaceNormal(groundPosition);
      playerRoot.position.copyFrom(groundPosition);
      playerRoot.rotationQuaternion = orientCharacterToSurface(previousNormal, window.CORE_PLANETARY_ENVIRONMENT.getEastTangent(playerRoot.position));
      positionCameraAboveSurface(camera, playerRoot.position.add(previousNormal.scale(0.0012)), previousNormal);
      renderProceduralGrass();
      void refreshSurfaceNodeWorldVisuals();

      if (loading) loading.classList.add('hidden');
      connectMultiplayer();

      // Capture the camera/frustum/draw-list state after several completed frames.
      // Vertex counts alone cannot distinguish an invisible mesh from one that
      // is outside the camera frustum or rejected before the active-mesh list.
      window.setTimeout(() => {
        if (disposed || !scene || scene.isDisposed) return;
        const camera = scene.activeCamera;
        const terrain = scene.getMeshByName('core-local-terrain-relief');
        const planet = scene.getMeshByName('core-planetary-terrain');
        const avatarMeshes = playerRoot?.getChildMeshes?.(false) || [];
        const summarizeMesh = mesh => {
          if (!mesh) return null;
          mesh.computeWorldMatrix(true);
          const info = mesh.getBoundingInfo?.();
          const box = info?.boundingBox;
          let inFrustum = null;
          try { inFrustum = Boolean(mesh.isInFrustum(scene.frustumPlanes)); } catch (_) {}
          return {
            name: mesh.name,
            enabled: mesh.isEnabled(), visible: mesh.isVisible, visibility: mesh.visibility,
            vertices: mesh.getTotalVertices(), triangles: (mesh.getIndices()?.length || 0) / 3,
            position: mesh.getAbsolutePosition?.().asArray?.() || null,
            boundsMin: box?.minimumWorld?.asArray?.() || null,
            boundsMax: box?.maximumWorld?.asArray?.() || null,
            boundingSphere: info?.boundingSphere?.centerWorld?.asArray?.() || null,
            boundingRadius: info?.boundingSphere?.radiusWorld ?? null,
            inFrustum,
            layerMask: mesh.layerMask,
            renderingGroupId: mesh.renderingGroupId,
            subMeshCount: mesh.subMeshes?.length || 0,
            material: mesh.material ? {
              name: mesh.material.name, alpha: mesh.material.alpha,
              backFaceCulling: mesh.material.backFaceCulling,
              wireframe: mesh.material.wireframe,
              alphaMode: mesh.material.alphaMode
            } : null
          };
        };
        const active = scene.getActiveMeshes?.();
        const activeMeshNames = active?.data
          ? Array.from({ length: active.length }, (_, index) => active.data[index]?.name).filter(Boolean)
          : [];
        const cameraTarget = camera?.getTarget?.();
        const cameraDirection = camera?.getDirection?.(BABYLON.Axis.Z);
        console.info('CORE render visibility audit v2', {
          activeCamera: camera?.name || null,
          cameraPosition: camera?.globalPosition?.asArray?.() || null,
          cameraTarget: cameraTarget?.asArray?.() || null,
          cameraDirection: cameraDirection?.asArray?.() || null,
          cameraRadius: camera?.radius ?? null,
          cameraMinZ: camera?.minZ, cameraMaxZ: camera?.maxZ,
          reverseDepthBuffer: Boolean(engine.useReverseDepthBuffer),
          frustumPlaneCount: scene.frustumPlanes?.length || 0,
          activeMeshCount: active?.length ?? null,
          renderPipeline: {
            framesCompleted: typeof coreRenderedFrameCount === 'number' ? coreRenderedFrameCount : null,
            canvasClientSize: { width: canvas?.clientWidth || 0, height: canvas?.clientHeight || 0 },
            canvasBackingSize: { width: canvas?.width || 0, height: canvas?.height || 0 },
            engineRenderSize: { width: engine.getRenderWidth(), height: engine.getRenderHeight() },
            webglContextLost: Boolean(engine._gl?.isContextLost?.())
          },
          terrainInActiveMeshList: activeMeshNames.includes('core-local-terrain-relief'),
          planetInActiveMeshList: activeMeshNames.includes('core-planetary-terrain'),
          avatarInActiveMeshList: avatarMeshes.filter(mesh => activeMeshNames.includes(mesh.name)).map(mesh => mesh.name),
          activeMeshNames: activeMeshNames.slice(0, 40),
          planet: summarizeMesh(planet),
          localTerrain: summarizeMesh(terrain),
          avatar: {
            rootEnabled: Boolean(playerRoot?.isEnabled?.()),
            rootPosition: playerRoot?.getAbsolutePosition?.()?.asArray?.() || null,
            meshCount: avatarMeshes.length,
            meshes: avatarMeshes.map(summarizeMesh)
          }
        });
        window.CORE_RENDER_DIAGNOSTICS?.();
      }, 2000);

      let hasSnappedToRenderedTerrain = false;
      engine.runRenderLoop(() => {
        if (disposed) return;
        try {
        const now = performance.now();
        const delta = Math.min(.05, Math.max(.001, (now - lastFrame) / 1000));
        lastFrame = now;
        avatarMixer?.update(delta);

        const env = window.CORE_PLANETARY_ENVIRONMENT;
        if (!hasSnappedToRenderedTerrain && !multiplayerRoom && jumpHeight <= 0.001 && !developerFlyMode && env.isLocalTerrainReady) {
          groundPosition = env.getRenderedSurfacePosition(groundPosition);
          lastReconciledPatchRevision = env.localPatchRevision;
          hasSnappedToRenderedTerrain = true;
        } else if (
          env.isLocalTerrainReady
          && env.localPatchRevision !== lastReconciledPatchRevision
          && !developerFlyMode
          && jumpHeight <= 0.001
          && !multiplayerRoom
          && !(pressed.has('w') || pressed.has('s') || pressed.has('arrowup') || pressed.has('arrowdown'))
        ) {
          groundPosition = env.getRenderedSurfacePosition(groundPosition);
          lastReconciledPatchRevision = env.localPatchRevision;
        }

        const turnAmount = actionAnimationBusy ? 0 : ((pressed.has('d') || pressed.has('arrowright') ? 1 : 0)
          - (pressed.has('a') || pressed.has('arrowleft') ? 1 : 0));
        const turnInput = turnAmount;
        const moveInput = actionAnimationBusy ? 0 : ((pressed.has('w') || pressed.has('arrowup') ? 1 : 0)
          - (pressed.has('s') || pressed.has('arrowdown') ? 1 : 0));
        const moving = moveInput !== 0 || turnInput !== 0;

        const surfaceNormal = env.getSurfaceNormal(groundPosition);
        let currentQuat = playerRoot.rotationQuaternion || orientCharacterToSurface(previousNormal, BABYLON.Axis.Z);
        let facingDirection = rotateVectorByQuaternion(BABYLON.Axis.Z, currentQuat);
        facingDirection = rotateVectorBetweenNormals(facingDirection, previousNormal, surfaceNormal);
        currentQuat = orientCharacterToSurface(surfaceNormal, facingDirection);

        if (turnInput !== 0) {
          const radial = surfaceNormal;
          const turnRotation = BABYLON.Matrix.RotationAxis(radial, turnAmount * 2.4 * delta);
          facingDirection = BABYLON.Vector3.TransformNormal(facingDirection, turnRotation).normalize();
          currentQuat = orientCharacterToSurface(surfaceNormal, facingDirection);
        }

        if (moveInput !== 0) {
          const forwardAmount = moveInput;
          const direction = facingDirection.clone().scaleInPlace(forwardAmount).normalize();
          const stepDirection = direction;
          if (developerFlyMode) {
            const stepDistance = flySpeed * (pressed.has('shift') ? 2.5 : 1) * delta;
            groundPosition = groundPosition.add(stepDirection.scale(stepDistance));
          } else {
            const speed = pressed.has('shift') ? speedRun : speedWalk;
            const stepDistance = (speed * delta) / 1000;
            const direction = stepDirection;
            const running = pressed.has('shift');
            const movementDeltaKm = delta / 1000;
            groundPosition = CORE_PLANETARY_ENVIRONMENT.moveOnSurface(groundPosition, direction, (running ? speedRun : speedWalk) * movementDeltaKm, true);
          }
          env.updateLocalPatch(groundPosition, false);
        } else if (developerFlyMode || jumpHeight > 0 || multiplayerRoom) {
          env.updateLocalPatch(groundPosition, false);
        }

        if (developerFlyMode) {
          const verticalInput = (pressed.has('pageup') ? 1 : 0) - (pressed.has('pagedown') ? 1 : 0);
          if (verticalInput !== 0) {
            groundPosition = groundPosition.add(env.getSurfaceNormal(groundPosition).scale(flySpeed * delta * verticalInput));
            env.updateLocalPatch(groundPosition, false);
          }
        }

        const movedNormal = env.getSurfaceNormal(groundPosition);
        if (turnInput !== 0 || moveInput !== 0 || BABYLON.Vector3.Dot(previousNormal, movedNormal) < .999999) {
          facingDirection = rotateVectorBetweenNormals(facingDirection, surfaceNormal, movedNormal);
          currentQuat = orientCharacterToSurface(movedNormal, facingDirection);
        }
        playerRoot.rotationQuaternion = currentQuat;

        if (!developerFlyMode && (jumpHeight > 0 || jumpVelocity !== 0)) {
          jumpHeight += jumpVelocity * delta;
          jumpVelocity -= gravityAcceleration * delta;
          if (jumpAnimationPhase === 'takeoff' && jumpVelocity <= 0) {
            jumpAnimationPhase = 'airborne';
            if (jumpAirAnimation) setAnimation(jumpAirAnimation);
          }
          if (jumpHeight <= 0) {
            jumpHeight = 0;
            jumpVelocity = 0;
            groundPosition = env.getRenderedSurfacePosition(groundPosition);
            beginLandingAnimation();
          }
        }

        playerRoot.position.copyFrom(groundPosition.add(movedNormal.scale(jumpHeight)));
        positionCameraAboveSurface(camera, playerRoot.position.add(movedNormal.scale(0.0012)), movedNormal, previousNormal);
        previousNormal = movedNormal;

        if (!actionAnimationBusy && jumpAnimationPhase === 'grounded') {
          if (moveInput !== 0) {
            setAnimation(pressed.has('shift') ? runningAnimation : walkingAnimation);
          } else {
            restoreGroundedIdle();
          }
        }

        updateUnderwaterAnimation(moving);
        renderProceduralGrass();
        env.updateWater(delta);
        if (astronomy && window.CORE_ASTRONOMICAL_ENVIRONMENT) {
          window.CORE_ASTRONOMICAL_ENVIRONMENT.update(delta, groundPosition, camera.position, camera.getTarget().subtract(camera.position).normalize());
        }

        if (multiplayerRoom) {
          sendMultiplayerMove(moving);
          if (!developerFlyMode && multiplayerRoom && authoritativeTransform && jumpHeight === 0) {
            const target = window.CORE_PLANETARY_ENVIRONMENT.getRenderedSurfacePosition(window.CORE_PLANETARY_ENVIRONMENT.fromLocalCoordinates(authoritativeTransform.x, authoritativeTransform.z));
            groundPosition = BABYLON.Vector3.Lerp(groundPosition, target, Math.min(1, delta * (moving ? 3.5 : 12)));
          }
          updateRemotePlayers(delta);
        }

        updateHud(astronomy, moving);
        } catch (frameError) {
          recordCoreRenderEvent('world-update-frame-failed', frameError);
          console.error('CORE world update frame failed.', frameError);
        } finally {
          // Render failures must not silently terminate the loop. Keep the
          // world interactive and expose a precise diagnostic if Babylon or
          // the WebGL context rejects a frame.
          if (scene && !scene.isDisposed) {
            try {
              scene.render();
            } catch (renderError) {
              coreRenderFailureCount++;
              recordCoreRenderEvent('scene-render-failed', renderError);
              console.error('CORE scene render failed.', {
                failures: coreRenderFailureCount,
                framesCompleted: coreRenderedFrameCount,
                canvasWidth: canvas?.width || 0, canvasHeight: canvas?.height || 0,
                webglContextLost: Boolean(engine?._gl?.isContextLost?.()),
                error: renderError
              });
            }
          }
        }
      });

      if (!sceneLifecycle) {
        window.addEventListener('resize', () => {
          if (!disposed && engine) engine.resize();
        });
      }

      window.addEventListener('keydown', event => {
        const target = event.target;
        if (event.ctrlKey || event.metaKey || event.altKey) return;
        if (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) return;
        // Compact Skills, Mining, and Inventory panels leave the world visible; the map is a non-blocking HUD.
        if (!overlay?.classList.contains('hidden') && !overlay.classList.contains('world-overlay-docked')) return;
        const key = String(event.key || '').toLowerCase();
        if (event.code === 'BracketLeft' || event.code === 'BracketRight') {
          const timeBackward = event.code === 'BracketLeft';
          astronomy?.adjustTimeHours?.(timeBackward ? -1 : 1);
          event.preventDefault();
          return;
        }
        if (movementKeys.has(key)) {
          pressed.add(key);
          if (key === ' ' && !developerFlyMode && jumpHeight === 0 && !isUnderwater && !actionAnimationBusy) {
            jumpVelocity = jumpImpulse;
            jumpHeight = .00001;
            beginJumpAnimation();
            event.preventDefault();
          }
        }
        if (event.code === 'F6' || key === 'f6') {
          developerFlyMode = !developerFlyMode;
          jumpHeight = 0;
          jumpVelocity = 0;
          if (developerFlyMode) {
            CORE_PLANETARY_ENVIRONMENT.updateLocalPatch(groundPosition, false);
          } else {
            groundPosition = CORE_PLANETARY_ENVIRONMENT.getSurfacePosition(camera.position);
            if (multiplayerRoom) {
              const local = CORE_PLANETARY_ENVIRONMENT.toLocalCoordinates(groundPosition);
              multiplayerRoom.send('set-position', { x: local.x, z: local.z });
            }
          }
          event.preventDefault();
        }
        if (key === 'f') {
          const nextCameraMode = cameraMode === 'firstPerson' ? 'thirdPerson' : 'firstPerson';
          setCameraMode(nextCameraMode);
          event.preventDefault();
        }
        if (key === 'm') openWorldMap();
        if (key === 'm') event.preventDefault();
        if (key === 'v') toggleGameplayWindow('environment', showEnvironmentalBriefing);
        if (key === 'v') event.preventDefault();
        if (key === 'c') { toggleGameplayWindow('character', showCharacterInfo); event.preventDefault(); }
        if (key === 'i') { toggleGameplayWindow('inventory', showInventory); event.preventDefault(); }
        if (key === 'k') toggleGameplayWindow('skills', showSkills);
        if (key === 'k') event.preventDefault();
        if (key === 'r') { toggleGameplayWindow('crafting', showCrafting); event.preventDefault(); }
        if (key === 'escape') {
          if (menuContextActive) closePanels();
          else showMainMenu();
          event.preventDefault();
        }
      }, true);

      window.addEventListener('keyup', event => {
        pressed.delete(String(event.key || '').toLowerCase());
      }, true);

      overlay?.addEventListener('click', event => {
        if (event.target.closest('[data-overlay-close], [data-resume]')) { closePanels(); return; }
        if (event.target.closest('[data-menu-back]')) { showMainMenu(); return; }
        const menuTrigger = event.target.closest('[data-menu]');
        if (menuTrigger) { showMenuSection(menuTrigger.dataset.menu || ''); }
      });

      document.getElementById('worldMapClose')?.addEventListener('click', () => {
        mapOverlay?.classList.add('hidden');
      });
    } catch (error) {
      showError(error?.message || 'Unable to initialize the planetary world.');
    }
  }

  window.addEventListener('beforeunload', () => {
    disposed = true;
    if (craftingPollTimer) clearInterval(craftingPollTimer);
    disposeItemModelCanvas('worldInventoryItemModelPreview');
    disposeItemModelCanvas('worldItemModelViewerCanvas');
    canvas.removeEventListener('wheel', onCameraWheel, true);
    try { multiplayerRoom?.leave?.(); } catch (_) {}
    try {
      for (const root of surfaceNodeVisuals.values()) {
        if (root?.parent) root.parent.remove(root);
      }
      surfaceNodeVisuals.clear();
      if (surfaceNodeThreeResources) {
        Object.values(surfaceNodeThreeResources).forEach(resource => resource?.dispose?.());
        surfaceNodeThreeResources = null;
      }
      if (sceneLifecycle) sceneLifecycle.dispose();
      else { engine?.stopRenderLoop?.(); engine?.dispose?.(); }
    } catch (_) {}
  });

  start();
})();
