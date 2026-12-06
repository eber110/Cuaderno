/**
 * Componente para seleccionar y recortar una imagen antes de subirla.
 * Construcción DOM 100% libre de XSS, uso eficiente de `ObjectURL` (sin DataURL base64),
 * throttle con `requestAnimationFrame`, recálculo de `minScale` y pan acotado tras rotación,
 * ARIA dialog + focus trap y estilos base en `:where(...)` `(0,0,0)`.
 *
 * @function cropImage
 * @description Convierte inputs de tipo file con la clase `.selectAndCropImage` en un cargador
 *              interactivo con visor modal de recorte antes del envío.
 *
 * @example
 * <input type="file"
 *        name="avatar"
 *        accept="image/*"
 *        class="selectAndCropImage btn-style-classes no-preview process-auto-submit"
 *        placeholder="Elige una imagen"
 *        cropping-size="500x500"
 *        crop-shape="circle"
 *        ui-surface="back1 texto br15 p20"
 *        ui-btn-save="back6 textw br15 p10"
 *        ui-btn-cancel="back2 texto br15 p10">
 *
 * @returns {{ refresh: Function, destroy: Function }} Controlador de recorte de imágenes
 */

function _ciTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') return ui.t(key, params, fallback);
  if (typeof window !== 'undefined' && typeof window.t === 'function') return window.t(key, params, fallback);
  return fallback;
}

function _ciIcon(name, fb) {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  return ui && ui.ICONS && ui.ICONS[name] ? ui.ICONS[name] : fb;
}

function _ciSanitizeClasses(raw) {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.sanitizeClassList === 'function') return ui.sanitizeClassList(raw);
  return String(raw || '')
    .split(/\s+/)
    .map((c) => c.trim())
    .filter((c) => c !== '' && /^[a-zA-Z0-9_:\[\].-]+$/.test(c));
}

function _ciBuildMaskSvg(containerW, containerH, boxLeft, boxTop, boxW, boxH, isCircle, maskId) {
  const svgNS = 'http://www.w3.org/2000/svg';
  const svgEl = document.createElementNS(svgNS, 'svg');
  svgEl.setAttribute('class', 'crop-mask');
  svgEl.setAttribute('width', String(containerW));
  svgEl.setAttribute('height', String(containerH));

  const defs = document.createElementNS(svgNS, 'defs');
  const mask = document.createElementNS(svgNS, 'mask');
  mask.setAttribute('id', maskId);

  const bgWhite = document.createElementNS(svgNS, 'rect');
  bgWhite.setAttribute('width', String(containerW));
  bgWhite.setAttribute('height', String(containerH));
  bgWhite.setAttribute('fill', 'white');
  mask.appendChild(bgWhite);

  if (isCircle) {
    const hole = document.createElementNS(svgNS, 'circle');
    hole.setAttribute('cx', String(containerW / 2));
    hole.setAttribute('cy', String(containerH / 2));
    hole.setAttribute('r', String(Math.min(boxW, boxH) / 2));
    hole.setAttribute('fill', 'black');
    mask.appendChild(hole);
  } else {
    const hole = document.createElementNS(svgNS, 'rect');
    hole.setAttribute('x', String(boxLeft));
    hole.setAttribute('y', String(boxTop));
    hole.setAttribute('width', String(boxW));
    hole.setAttribute('height', String(boxH));
    hole.setAttribute('rx', '4');
    hole.setAttribute('fill', 'black');
    mask.appendChild(hole);
  }

  defs.appendChild(mask);
  svgEl.appendChild(defs);

  const backdrop = document.createElementNS(svgNS, 'rect');
  backdrop.setAttribute('width', String(containerW));
  backdrop.setAttribute('height', String(containerH));
  backdrop.setAttribute('class', 'crop-mask-overlay');
  backdrop.setAttribute('mask', `url(#${maskId})`);
  svgEl.appendChild(backdrop);

  return svgEl;
}

export function cropImage() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeCropImageBound && window.__fmeCropImageController) {
    window.__fmeCropImageController.refresh();
    return window.__fmeCropImageController;
  }

  const ui = window.FmeUi || null;

  function renderPreviews(input, previewArea, maskEl = null) {
    previewArea.innerHTML = '';

    if (previewArea._objectUrl) {
      try {
        URL.revokeObjectURL(previewArea._objectUrl);
      } catch {}
      previewArea._objectUrl = null;
    }

    const targetMask = maskEl || input._cropMaskEl || null;
    if (input.classList.contains('no-preview')) {
      previewArea.classList.add('is-empty');
      if (targetMask) targetMask.classList.toggle('is-placeholder', !(input.files && input.files.length > 0));
      return;
    }

    if (input.files && input.files.length > 0) {
      previewArea.classList.remove('is-empty');
      if (targetMask) targetMask.classList.remove('is-placeholder');

      const file = input.files[0];
      const imgUrl = URL.createObjectURL(file);
      previewArea._objectUrl = imgUrl;

      const isCircle = (input.getAttribute('crop-shape') || '').toLowerCase() === 'circle';
      const item = document.createElement('div');
      item.className = `crop-img-preview-item relative overflow-hidden${isCircle ? ' is-circle' : ''}`;

      const img = document.createElement('img');
      img.src = imgUrl;
      img.className = 'w100 h100 cover';
      img.style.pointerEvents = 'none';
      item.appendChild(img);

      const deleteBtn = document.createElement('button');
      deleteBtn.type = 'button';
      deleteBtn.className = 'ui-img-delete-btn';
      deleteBtn.setAttribute('aria-label', _ciTr('remove_item', {}, 'Eliminar'));
      deleteBtn.innerHTML = _ciIcon('close', '✕');

      deleteBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        input.value = '';
        renderPreviews(input, previewArea, targetMask);
        input.dispatchEvent(new Event('change', { bubbles: true }));
      });

      item.appendChild(deleteBtn);
      previewArea.appendChild(item);

      if (ui && typeof ui.attachFloatingScroll === 'function') {
        ui.attachFloatingScroll(previewArea, input);
      }
    } else {
      previewArea.classList.add('is-empty');
      if (targetMask) targetMask.classList.add('is-placeholder');
      if (ui && typeof ui.detachFloatingScroll === 'function') {
        ui.detachFloatingScroll(previewArea);
      }
    }
  }

  function openCropModal(input, previewArea, imgUrl, originalFile, options = {}) {
    const inlineHost = options.inlineHost || null;
    const isInline = Boolean(inlineHost);
    const revokeUrlOnClose = Boolean(options.revokeUrlOnClose);
    const croppingSize = input.getAttribute('cropping-size') || '400x400';
    const [targetW, targetH] = croppingSize.split('x').map((num) => Number.parseInt(num, 10) || 400);
    const aspectRatio = targetW / targetH;
    const isCircle = (input.getAttribute('crop-shape') || '').toLowerCase() === 'circle';
    const allowRotate = input.getAttribute('data-rotate') === 'true';

    const containerSize = Math.min(320, Math.max(220, window.innerWidth - 76));
    const containerW = containerSize;
    const containerH = containerSize;
    const maxBox = Math.round(containerSize * 0.875);
    let boxW = maxBox;
    let boxH = maxBox;

    if (aspectRatio >= 1) {
      boxH = maxBox / aspectRatio;
    } else {
      boxW = maxBox * aspectRatio;
    }

    const boxLeft = (containerW - boxW) / 2;
    const boxTop = (containerH - boxH) / 2;

    const uiSurface = input.getAttribute('ui-surface') || input.getAttribute('box-image') || '';
    const uiSave = input.getAttribute('ui-btn-save') || input.getAttribute('ui-btn-primary') || '';
    const uiCancel = input.getAttribute('ui-btn-cancel') || input.getAttribute('ui-btn-secondary') || '';
    const legacyBtn = input.getAttribute('box-btn-image') || '';

    const saveClasses = ['crop-btn', 'crop-btn-save', 'ui-btn', 'ui-btn-primary'];
    const cancelClasses = ['crop-btn', 'crop-btn-cancel', 'ui-btn', 'ui-btn-secondary'];

    if (uiSave) saveClasses.push(..._ciSanitizeClasses(uiSave));
    else if (legacyBtn) saveClasses.push(..._ciSanitizeClasses(legacyBtn));

    if (uiCancel) cancelClasses.push(..._ciSanitizeClasses(uiCancel));
    else if (legacyBtn) {
      cancelClasses.push(..._ciSanitizeClasses(legacyBtn).filter((c) => !c.startsWith('back')));
    }

    const modalOverlay = document.createElement('div');
    modalOverlay.className = 'crop-modal-overlay';
    if (ui) ui.copyUiVars(input, modalOverlay);

    const cardEl = document.createElement('div');
    cardEl.className = isInline ? 'crop-modal-card is-inline-preview' : 'crop-modal-card';
    cardEl.setAttribute('role', 'dialog');
    cardEl.setAttribute('aria-modal', isInline ? 'false' : 'true');
    if (isInline && ui) ui.copyUiVars(input, cardEl);
    if (uiSurface) {
      _ciSanitizeClasses(uiSurface).forEach((c) => cardEl.classList.add(c));
    }

    const maskId = `crop-mask-hole-${Date.now()}-${Math.floor(Math.random() * 1000)}`;
    const cropTitle = input.getAttribute('data-title') || _ciTr('crop_title', {}, 'Recortar Imagen');
    const cropAlt = _ciTr('crop_alt', {}, 'A recortar');
    const cancelLabel = input.getAttribute('data-cancel-label') || _ciTr('cancel', {}, 'Cancelar');
    const saveLabel = input.getAttribute('data-save-label') || _ciTr('crop_save', {}, 'Recortar y Guardar');

    // Construcción segura DOM (0 interpolación HTML para evitar XSS)
    const titleId = `${maskId}-title`;
    const titleEl = document.createElement('div');
    titleEl.id = titleId;
    titleEl.className = 'crop-modal-title';
    titleEl.textContent = cropTitle;
    cardEl.setAttribute('aria-labelledby', titleId);

    const cropContainer = document.createElement('div');
    cropContainer.className = 'crop-container';
    cropContainer.style.width = `${containerW}px`;
    cropContainer.style.height = `${containerH}px`;

    const img = document.createElement('img');
    img.src = imgUrl;
    img.className = 'crop-image';
    img.alt = cropAlt;

    const svgMask = _ciBuildMaskSvg(containerW, containerH, boxLeft, boxTop, boxW, boxH, isCircle, maskId);

    const outlineBox = document.createElement('div');
    outlineBox.className = `crop-box-outline ${isCircle ? 'is-circle' : ''}`.trim();
    outlineBox.style.left = `${boxLeft}px`;
    outlineBox.style.top = `${boxTop}px`;
    outlineBox.style.width = `${boxW}px`;
    outlineBox.style.height = `${boxH}px`;

    cropContainer.appendChild(img);
    cropContainer.appendChild(svgMask);
    cropContainer.appendChild(outlineBox);

    const controls = document.createElement('div');
    controls.className = 'crop-controls';

    const zoomRow = document.createElement('div');
    zoomRow.className = 'crop-zoom-container';

    const btnZoomMinus = document.createElement('button');
    btnZoomMinus.type = 'button';
    btnZoomMinus.className = 'crop-zoom-btn crop-zoom-minus';
    btnZoomMinus.title = _ciTr('zoom_out', {}, 'Alejar');
    btnZoomMinus.setAttribute('aria-label', _ciTr('zoom_out', {}, 'Alejar'));
    btnZoomMinus.innerHTML = _ciIcon('zoomOut', '-');

    const zoomSlider = document.createElement('input');
    zoomSlider.type = 'range';
    zoomSlider.className = 'crop-zoom-slider';
    zoomSlider.min = '1';
    zoomSlider.max = '3';
    zoomSlider.step = '0.01';
    zoomSlider.value = '1';
    zoomSlider.setAttribute('aria-label', _ciTr('zoom_label', {}, 'Zoom'));

    const btnZoomPlus = document.createElement('button');
    btnZoomPlus.type = 'button';
    btnZoomPlus.className = 'crop-zoom-btn crop-zoom-plus';
    btnZoomPlus.title = _ciTr('zoom_in', {}, 'Acercar');
    btnZoomPlus.setAttribute('aria-label', _ciTr('zoom_in', {}, 'Acercar'));
    btnZoomPlus.innerHTML = _ciIcon('zoomIn', '+');

    zoomRow.appendChild(btnZoomMinus);
    zoomRow.appendChild(zoomSlider);
    zoomRow.appendChild(btnZoomPlus);
    controls.appendChild(zoomRow);

    let btnRotLeft = null;
    let btnRotRight = null;
    if (allowRotate) {
      const rotRow = document.createElement('div');
      rotRow.className = 'crop-rotate-row';

      btnRotLeft = document.createElement('button');
      btnRotLeft.type = 'button';
      btnRotLeft.className = 'crop-zoom-btn crop-rot-left';
      btnRotLeft.title = _ciTr('rotate_left', {}, 'Rotar izquierda');
      btnRotLeft.setAttribute('aria-label', _ciTr('rotate_left', {}, 'Rotar izquierda'));
      btnRotLeft.innerHTML = _ciIcon('rotateLeft', '↺');

      btnRotRight = document.createElement('button');
      btnRotRight.type = 'button';
      btnRotRight.className = 'crop-zoom-btn crop-rot-right';
      btnRotRight.title = _ciTr('rotate_right', {}, 'Rotar derecha');
      btnRotRight.setAttribute('aria-label', _ciTr('rotate_right', {}, 'Rotar derecha'));
      btnRotRight.innerHTML = _ciIcon('rotateRight', '↻');

      rotRow.appendChild(btnRotLeft);
      rotRow.appendChild(btnRotRight);
      controls.appendChild(rotRow);
    }

    const buttonsRow = document.createElement('div');
    buttonsRow.className = 'crop-buttons';

    const btnCancel = document.createElement('button');
    btnCancel.type = 'button';
    btnCancel.className = cancelClasses.join(' ');
    btnCancel.textContent = cancelLabel;

    const btnSave = document.createElement('button');
    btnSave.type = 'button';
    btnSave.className = saveClasses.join(' ');
    btnSave.textContent = saveLabel;

    buttonsRow.appendChild(btnCancel);
    buttonsRow.appendChild(btnSave);

    cardEl.appendChild(titleEl);
    cardEl.appendChild(cropContainer);
    cardEl.appendChild(controls);
    cardEl.appendChild(buttonsRow);

    if (isInline) {
      if (ui && typeof ui.detachFloatingScroll === 'function') {
        const prevCard = inlineHost.querySelector('.crop-modal-card.is-inline-preview');
        if (prevCard) ui.detachFloatingScroll(prevCard);
      }
      inlineHost.innerHTML = '';
      inlineHost.appendChild(cardEl);
      if (ui && typeof ui.attachFloatingScroll === 'function') {
        ui.attachFloatingScroll(cardEl, input);
      }
    } else {
      modalOverlay.appendChild(cardEl);
      document.body.appendChild(modalOverlay);
      if (ui && typeof ui.attachFloatingScroll === 'function') {
        ui.attachFloatingScroll(cardEl, input);
      }
      setTimeout(() => modalOverlay.classList.add('active'), 20);
    }

    let zoom = 1;
    let rotation = 0;
    let dragX = 0;
    let dragY = 0;
    let isDragging = false;
    let startX = 0;
    let startY = 0;
    let minScale = 1;
    let imgW = 0;
    let imgH = 0;
    let baseW = 0;
    let baseH = 0;
    let transformRaf = null;
    let pinchStartDist = 0;
    let pinchStartZoom = 1;

    function recalcBaseMetrics() {
      if (!imgW || !imgH) return;
      const isSwapped = Math.abs(rotation % 180) === 90;
      const effBoxW = isSwapped ? boxH : boxW;
      const effBoxH = isSwapped ? boxW : boxH;
      minScale = Math.max(effBoxW / imgW, effBoxH / imgH);
      baseW = imgW * minScale;
      baseH = imgH * minScale;
      img.style.width = `${baseW}px`;
      img.style.height = `${baseH}px`;
    }

    function clampPan() {
      if (!baseW || !baseH) return;
      const isSwapped = Math.abs(rotation % 180) === 90;
      const visW = (isSwapped ? baseH : baseW) * zoom;
      const visH = (isSwapped ? baseW : baseH) * zoom;

      const boxCenterX = boxLeft + boxW / 2;
      const boxCenterY = boxTop + boxH / 2;

      const minCenterX = boxCenterX - Math.max(0, visW - boxW) / 2;
      const maxCenterX = boxCenterX + Math.max(0, visW - boxW) / 2;
      const minCenterY = boxCenterY - Math.max(0, visH - boxH) / 2;
      const maxCenterY = boxCenterY + Math.max(0, visH - boxH) / 2;

      const clampedCenterX = Math.max(minCenterX, Math.min(maxCenterX, dragX + baseW / 2));
      const clampedCenterY = Math.max(minCenterY, Math.min(maxCenterY, dragY + baseH / 2));

      dragX = clampedCenterX - baseW / 2;
      dragY = clampedCenterY - baseH / 2;
    }

    function applyTransformImmediate() {
      transformRaf = null;
      clampPan();
      img.style.transform = `translate(${dragX}px, ${dragY}px) rotate(${rotation}deg) scale(${zoom})`;
    }

    function scheduleTransformUpdate() {
      if (transformRaf !== null) return;
      transformRaf = window.requestAnimationFrame(applyTransformImmediate);
    }

    function setZoom(nextZoom) {
      zoom = Math.max(1, Math.min(3, nextZoom));
      zoomSlider.value = String(zoom);
      scheduleTransformUpdate();
    }

    const centerCropImage = () => {
      if (!img.naturalWidth || !img.naturalHeight) return;
      imgW = img.naturalWidth;
      imgH = img.naturalHeight;
      recalcBaseMetrics();
      dragX = (containerW - baseW) / 2;
      dragY = (containerH - baseH) / 2;
      applyTransformImmediate();
      img.classList.add('is-ready');
    };

    img.addEventListener('load', centerCropImage);
    if (img.complete && img.naturalWidth > 0) {
      centerCropImage();
    }

    const startDrag = (clientX, clientY) => {
      isDragging = true;
      startX = clientX - dragX;
      startY = clientY - dragY;
    };

    const moveDrag = (clientX, clientY) => {
      if (!isDragging) return;
      dragX = clientX - startX;
      dragY = clientY - startY;
      scheduleTransformUpdate();
    };

    const stopDrag = () => {
      isDragging = false;
    };

    cropContainer.addEventListener('mousedown', (e) => {
      e.preventDefault();
      startDrag(e.clientX, e.clientY);
    });
    const onMouseMove = (e) => {
      if (!cardEl.isConnected) {
        cleanupModalListeners();
        return;
      }
      moveDrag(e.clientX, e.clientY);
    };
    const onMouseUp = () => {
      if (!cardEl.isConnected) {
        cleanupModalListeners();
        return;
      }
      stopDrag();
    };
    window.addEventListener('mousemove', onMouseMove);
    window.addEventListener('mouseup', onMouseUp);

    const getTouchDist = (t1, t2) => Math.hypot(t2.clientX - t1.clientX, t2.clientY - t1.clientY);

    cropContainer.addEventListener(
      'touchstart',
      (e) => {
        if (e.touches.length === 1) {
          pinchStartDist = 0;
          startDrag(e.touches[0].clientX, e.touches[0].clientY);
        } else if (e.touches.length === 2) {
          isDragging = false;
          pinchStartDist = getTouchDist(e.touches[0], e.touches[1]);
          pinchStartZoom = zoom;
        }
      },
      { passive: true }
    );

    cropContainer.addEventListener(
      'touchmove',
      (e) => {
        if (e.touches.length === 1 && isDragging) {
          if (e.cancelable) e.preventDefault();
          moveDrag(e.touches[0].clientX, e.touches[0].clientY);
        } else if (e.touches.length === 2 && pinchStartDist > 0) {
          if (e.cancelable) e.preventDefault();
          const dist = getTouchDist(e.touches[0], e.touches[1]);
          setZoom(pinchStartZoom * (dist / pinchStartDist));
        }
      },
      { passive: false }
    );

    cropContainer.addEventListener('touchend', (e) => {
      if (e.touches.length === 0) {
        stopDrag();
        pinchStartDist = 0;
      } else if (e.touches.length === 1) {
        pinchStartDist = 0;
        startDrag(e.touches[0].clientX, e.touches[0].clientY);
      }
    });

    zoomSlider.addEventListener('input', (e) => {
      setZoom(Number.parseFloat(e.target.value) || 1);
    });

    btnZoomMinus.addEventListener('click', () => setZoom(zoom - 0.15));
    btnZoomPlus.addEventListener('click', () => setZoom(zoom + 0.15));

    const rotateBy = (deltaDeg) => {
      rotation = (rotation + deltaDeg) % 360;
      recalcBaseMetrics();
      scheduleTransformUpdate();
    };

    if (btnRotLeft) btnRotLeft.addEventListener('click', () => rotateBy(-90));
    if (btnRotRight) btnRotRight.addEventListener('click', () => rotateBy(90));

    cropContainer.addEventListener(
      'wheel',
      (e) => {
        e.preventDefault();
        const step = e.deltaY < 0 ? 0.08 : -0.08;
        setZoom(zoom + step);
      },
      { passive: false }
    );

    function cleanupModalListeners() {
      if (transformRaf !== null) {
        window.cancelAnimationFrame(transformRaf);
        transformRaf = null;
      }
      window.removeEventListener('mousemove', onMouseMove);
      window.removeEventListener('mouseup', onMouseUp);
      window.removeEventListener('keydown', onKeyDown);
    }

    const closeModal = () => {
      if (isInline) return;
      if (ui && typeof ui.detachFloatingScroll === 'function') {
        ui.detachFloatingScroll(cardEl);
      }
      modalOverlay.classList.remove('active');
      cleanupModalListeners();
      if (revokeUrlOnClose && imgUrl) {
        try {
          URL.revokeObjectURL(imgUrl);
        } catch {}
      }
      setTimeout(() => {
        modalOverlay.remove();
        if (input._cropMaskEl && typeof input._cropMaskEl.focus === 'function') {
          input._cropMaskEl.focus({ preventScroll: true });
        }
      }, 250);
    };

    const getFocusable = () =>
      Array.from(cardEl.querySelectorAll('button, input, [tabindex]:not([tabindex="-1"])')).filter(
        (el) => !el.disabled
      );

    const onKeyDown = (e) => {
      if (isInline) return;

      if (e.key === 'Tab') {
        const focusables = getFocusable();
        if (focusables.length) {
          const first = focusables[0];
          const last = focusables[focusables.length - 1];
          if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
          } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
          }
        }
        return;
      }

      if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA')) return;
      if (e.key === '+' || e.key === '=' || e.code === 'NumpadAdd') {
        e.preventDefault();
        setZoom(zoom + 0.1);
      } else if (e.key === '-' || e.code === 'NumpadSubtract') {
        e.preventDefault();
        setZoom(zoom - 0.1);
      } else if (e.key === 'Escape') {
        e.preventDefault();
        closeModal();
        if (!input._demoMode) {
          input.value = '';
          renderPreviews(input, previewArea);
        }
      }
    };

    if (!isInline) {
      window.addEventListener('keydown', onKeyDown);
      setTimeout(() => btnCancel.focus({ preventScroll: true }), 30);
    }

    btnCancel.addEventListener('click', () => {
      if (isInline) {
        rotation = 0;
        setZoom(1);
        centerCropImage();
        return;
      }
      closeModal();
      if (!input._demoMode) {
        input.value = '';
        renderPreviews(input, previewArea);
      }
    });

    btnSave.addEventListener('click', () => {
      if (isInline) {
        centerCropImage();
        return;
      }
      if (input._demoMode) {
        closeModal();
        return;
      }

      applyTransformImmediate();
      const boxRect = outlineBox.getBoundingClientRect();
      const canvas = document.createElement('canvas');
      canvas.width = targetW;
      canvas.height = targetH;
      const ctx = canvas.getContext('2d');

      if (isCircle) {
        ctx.beginPath();
        ctx.arc(targetW / 2, targetH / 2, Math.min(targetW, targetH) / 2, 0, Math.PI * 2);
        ctx.closePath();
        ctx.clip();
      }

      const containerRect = cropContainer.getBoundingClientRect();
      const scaleFactorX = targetW / (boxRect.width || boxW);
      const scaleFactorY = targetH / (boxRect.height || boxH);
      const boxOffsetX = boxRect.left - containerRect.left;
      const boxOffsetY = boxRect.top - containerRect.top;

      const centerX = dragX + baseW / 2;
      const centerY = dragY + baseH / 2;

      ctx.save();
      ctx.scale(scaleFactorX, scaleFactorY);
      ctx.translate(centerX - boxOffsetX, centerY - boxOffsetY);
      ctx.rotate((rotation * Math.PI) / 180);
      ctx.scale(zoom, zoom);
      ctx.drawImage(img, -baseW / 2, -baseH / 2, baseW, baseH);
      ctx.restore();

      const outMime = isCircle ? 'image/png' : (originalFile && originalFile.type ? originalFile.type : 'image/jpeg');
      const outName =
        isCircle && originalFile && originalFile.name
          ? originalFile.name.replace(/\.[^.]+$/, '') + '.png'
          : (originalFile && originalFile.name ? originalFile.name : 'cropped-image.jpg');

      canvas.toBlob(
        (blob) => {
          if (!blob) return;

          const croppedFile = new File([blob], outName, {
            type: outMime,
            lastModified: Date.now()
          });

          input._isUpdatingCrop = true;
          input.dataset.isCropped = 'true';

          try {
            const dataTransfer = new DataTransfer();
            dataTransfer.items.add(croppedFile);
            input.files = dataTransfer.files;
          } catch {}
          input._isUpdatingCrop = false;

          input.dispatchEvent(new Event('change', { bubbles: true }));
          closeModal();
        },
        outMime,
        0.94
      );
    });
  }

  function initCropElements() {
    document.querySelectorAll('.selectAndCropImage:not([data-crop-initialized])').forEach((input) => {
      if (!input.parentNode) return;
      input.dataset.cropInitialized = 'true';

      const containCropImg = document.createElement('div');
      containCropImg.className = 'ui-crop-wrap flex wrap';
      if (ui) ui.copyUiVars(input, containCropImg);

      const uiTrigger = _ciSanitizeClasses(input.getAttribute('ui-trigger') || '');

      const maskCropImg = document.createElement('button');
      maskCropImg.type = 'button';
      maskCropImg.className = 'js-crop-img-mask is-placeholder cursor-pointer';
      if (ui && typeof ui.forwardInputClasses === 'function') {
        ui.forwardInputClasses(input, maskCropImg, ['hidden', 'ui-input-component']);
      }
      if (uiTrigger.length) maskCropImg.classList.add(...uiTrigger);
      if (ui) ui.copyUiVars(input, maskCropImg);
      input._cropMaskEl = maskCropImg;

      const placeholderText = input.getAttribute('placeholder') || _ciTr('select_image', {}, 'Seleccionar imagen');
      maskCropImg.textContent = placeholderText;

      const previewArea = document.createElement('div');
      previewArea.className = 'js-crop-img-preview-area flex wrap w100 is-empty';
      if (ui) ui.copyUiVars(input, previewArea);

      input.insertAdjacentElement('beforebegin', containCropImg);
      containCropImg.appendChild(maskCropImg);
      containCropImg.appendChild(previewArea);

      maskCropImg.addEventListener('click', () => {
        if (input.disabled) return;
        if (input.dataset.sandboxDemo === 'true') {
          input.dispatchEvent(new CustomEvent('fme:openCropDemo', { bubbles: true }));
          return;
        }
        input.click();
      });

      input.addEventListener('fme:openCropDemo', (ev) => {
        const demoUrl = ev.detail && ev.detail.imgUrl;
        if (!demoUrl) return;
        input._demoMode = true;
        openCropModal(input, previewArea, demoUrl, { name: 'demo.png', type: 'image/png' }, { revokeUrlOnClose: false });
      });

      input.addEventListener('fme:renderInlinePreview', (ev) => {
        const host = ev.detail && ev.detail.host;
        const demoUrl = ev.detail && ev.detail.imgUrl;
        if (!host || !demoUrl) return;
        openCropModal(input, previewArea, demoUrl, { name: 'demo.png', type: 'image/png' }, { inlineHost: host });
      });

      renderPreviews(input, previewArea);

      input.addEventListener('change', () => {
        if (input._isUpdatingCrop) return;
        if (input.dataset.isCropped === 'true') {
          renderPreviews(input, previewArea);
          setTimeout(() => {
            input.dataset.isCropped = 'false';
          }, 0);
          return;
        }

        const file = input.files && input.files[0];
        if (!file || !file.type.startsWith('image/')) {
          renderPreviews(input, previewArea);
          return;
        }

        const fileObjUrl = URL.createObjectURL(file);
        input._demoMode = false;
        openCropModal(input, previewArea, fileObjUrl, file, { revokeUrlOnClose: true });
      });
    });
  }

  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(initCropElements);
  } else {
    initCropElements();
    document.addEventListener('previewUpdated', initCropElements);
  }

  const controller = {
    refresh: initCropElements,
    destroy: () => {
      window.__fmeCropImageBound = false;
      delete window.__fmeCropImageController;
    }
  };

  window.__fmeCropImageBound = true;
  window.__fmeCropImageController = controller;

  return controller;
}
