/**
 * Input de Calificación Interactiva con Estrellas / Corazones (.rating-input).
 * Soporta calificaciones enteras o medias (data-half="true"), arrastre táctil fluido
 * con Pointer Events sin *layout thrashing*, limpieza dinámica de `ui-accent`,
 * reenvío de clases y estilos base en `:where(...)` `(0,0,0)`.
 *
 * @function ratingInput
 * @description Transforma un input `.rating-input` en un selector visual de puntuación.
 *
 * @example
 * <input type="hidden" name="rating" class="rating-input" value="4" data-max="5" data-half="true" data-icon="star">
 *
 * @css .ui-rating, .ui-rating-item, .is-filled, .is-half
 * @requires window.FmeUi (opcional, con respaldo integrado)
 * @returns {{ refresh: Function, destroy: Function }} Controlador del selector de calificación
 */

const _rtFallbackIcons = {
  star: '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><path d="M12 2.5l2.93 5.94 6.56.95-4.74 4.62 1.12 6.53L12 17.46l-5.87 3.08 1.12-6.53L2.51 9.39l6.56-.95L12 2.5z"/></svg>',
  heart: '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>'
};

export function ratingInput() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeRatingBound && window.__fmeRatingController) {
    window.__fmeRatingController.refresh();
    return window.__fmeRatingController;
  }

  const ui = window.FmeUi || null;

  function initRatings() {
    document.querySelectorAll('.rating-input:not([data-rating-initialized])').forEach((input) => {
      if (!input.parentNode) return;
      input.dataset.ratingInitialized = 'true';

      const max = Math.max(3, Math.min(10, Number.parseInt(input.getAttribute('data-max') || '5', 10) || 5));
      const allowHalf = input.getAttribute('data-half') === 'true';
      const clearable = input.getAttribute('data-clearable') === 'true';
      const iconType = (input.getAttribute('data-icon') || 'star').toLowerCase() === 'heart' ? 'heart' : 'star';
      const showValue = input.getAttribute('data-show-value') === 'true';
      const isReadonly = input.disabled || input.readOnly || input.getAttribute('data-readonly') === 'true';
      const svgMarkup = (ui && ui.ICONS && ui.ICONS[iconType]) ? ui.ICONS[iconType] : _rtFallbackIcons[iconType];
      const uiAccentRaw = input.getAttribute('ui-accent') || '';
      const uiAccentClasses = ui && typeof ui.sanitizeClassList === 'function'
        ? ui.sanitizeClassList(uiAccentRaw)
        : uiAccentRaw.split(/\s+/).filter(Boolean);
      const uiTrack = input.getAttribute('ui-track') || '';

      input.type = 'hidden';

      const container = document.createElement('div');
      container.className = 'ui-rating';
      container.setAttribute('role', 'slider');
      container.setAttribute('aria-valuemin', '0');
      container.setAttribute('aria-valuemax', String(max));
      container.setAttribute('tabindex', isReadonly ? '-1' : '0');
      if (isReadonly) container.setAttribute('aria-readonly', 'true');
      if (input.getAttribute('aria-label')) container.setAttribute('aria-label', input.getAttribute('aria-label'));
      if (input.getAttribute('aria-labelledby')) container.setAttribute('aria-labelledby', input.getAttribute('aria-labelledby'));

      if (ui && typeof ui.forwardInputClasses === 'function') {
        ui.forwardInputClasses(input, container);
      }
      if (ui) ui.copyUiVars(input, container);

      const items = [];
      for (let i = 1; i <= max; i++) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ui-rating-item';
        btn.tabIndex = -1;
        btn.dataset.index = String(i);
        btn.setAttribute('aria-label', `${i} / ${max}`);
        if (uiTrack && ui) ui.applyClasses(btn, uiTrack);

        const wrapper = document.createElement('span');
        wrapper.className = 'ui-rating-icon-box';

        const baseIcon = document.createElement('span');
        baseIcon.className = 'ui-rating-icon-base';
        baseIcon.innerHTML = svgMarkup;

        const halfOverlay = document.createElement('span');
        halfOverlay.className = 'ui-rating-half';
        halfOverlay.innerHTML = svgMarkup;
        if (uiAccentClasses.length) {
          halfOverlay.classList.add(...uiAccentClasses);
        }

        wrapper.appendChild(baseIcon);
        wrapper.appendChild(halfOverlay);
        btn.appendChild(wrapper);
        container.appendChild(btn);
        items.push({ btn, halfOverlay, index: i });
      }

      let valBadge = null;
      if (showValue) {
        valBadge = document.createElement('span');
        valBadge.className = 'ui-rating-value';
        container.appendChild(valBadge);
      }

      input.insertAdjacentElement('afterend', container);

      let currentValue = Math.max(0, Math.min(max, Number.parseFloat(input.value || '0') || 0));
      let hoverValue = null;

      const applyVisual = (displayVal) => {
        items.forEach(({ btn, index }) => {
          btn.classList.remove('is-filled', 'is-half');
          if (uiAccentClasses.length) {
            btn.classList.remove(...uiAccentClasses);
          }

          if (displayVal >= index) {
            btn.classList.add('is-filled');
            if (uiAccentClasses.length) {
              btn.classList.add(...uiAccentClasses);
            }
          } else if (allowHalf && displayVal >= index - 0.5) {
            btn.classList.add('is-half');
          }
        });
        if (valBadge) {
          valBadge.textContent = `${displayVal} / ${max}`;
        }
      };

      const commitValue = (val, emit = true) => {
        const step = allowHalf ? 0.5 : 1;
        const snapped = Math.max(0, Math.min(max, Math.round(val / step) * step));
        currentValue = snapped;
        input.value = String(snapped);
        container.setAttribute('aria-valuenow', String(snapped));
        applyVisual(currentValue);
        if (emit) {
          input.dispatchEvent(new Event('input', { bubbles: true }));
          input.dispatchEvent(new Event('change', { bubbles: true }));
        }
      };

      let cachedBounds = null;
      const snapshotBounds = () => {
        cachedBounds = items.map(({ btn, index }) => ({
          index,
          rect: btn.getBoundingClientRect()
        }));
        return cachedBounds;
      };

      const computeValueFromX = (clientX) => {
        const bounds = cachedBounds || snapshotBounds();
        if (!bounds.length) return currentValue;
        if (clientX < bounds[0].rect.left) return 0;

        for (let i = 0; i < bounds.length; i++) {
          const { index, rect } = bounds[i];
          if (clientX <= rect.right || i === bounds.length - 1) {
            if (allowHalf && clientX < rect.left + rect.width / 2) {
              return Math.max(0.5, index - 0.5);
            }
            return index;
          }
        }
        return currentValue;
      };

      commitValue(currentValue, false);

      if (!isReadonly) {
        let isDragging = false;
        let pointerStartVal = currentValue;

        container.addEventListener('pointerenter', () => {
          snapshotBounds();
        });

        container.addEventListener('pointerdown', (e) => {
          if (e.pointerType === 'mouse' && e.button !== 0) return;
          isDragging = true;
          pointerStartVal = currentValue;
          snapshotBounds();
          if (container.setPointerCapture && e.pointerId !== undefined) {
            try {
              container.setPointerCapture(e.pointerId);
            } catch {}
          }
          const nextVal = computeValueFromX(e.clientX);
          if (nextVal !== hoverValue) {
            hoverValue = nextVal;
            applyVisual(nextVal);
          }
        });

        container.addEventListener('pointermove', (e) => {
          if (!isDragging && e.pointerType !== 'mouse') return;
          const nextVal = computeValueFromX(e.clientX);
          if (nextVal !== hoverValue) {
            hoverValue = nextVal;
            applyVisual(nextVal);
          }
        });

        const endPointer = (e) => {
          if (!isDragging) return;
          isDragging = false;
          if (container.hasPointerCapture && e.pointerId !== undefined && container.hasPointerCapture(e.pointerId)) {
            try {
              container.releasePointerCapture(e.pointerId);
            } catch {}
          }
          let finalVal = hoverValue !== null ? hoverValue : computeValueFromX(e.clientX);
          cachedBounds = null;
          if (clearable && finalVal === pointerStartVal) {
            finalVal = 0;
          }
          hoverValue = null;
          commitValue(finalVal, true);
        };

        container.addEventListener('pointerup', endPointer);
        container.addEventListener('pointercancel', () => {
          isDragging = false;
          cachedBounds = null;
          hoverValue = null;
          applyVisual(currentValue);
        });

        container.addEventListener('pointerleave', () => {
          if (!isDragging) {
            cachedBounds = null;
            hoverValue = null;
            applyVisual(currentValue);
          }
        });

        container.addEventListener('keydown', (e) => {
          const step = allowHalf ? 0.5 : 1;
          if (e.key === 'ArrowRight' || e.key === 'ArrowUp') {
            e.preventDefault();
            commitValue(currentValue + step, true);
          } else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') {
            e.preventDefault();
            commitValue(currentValue - step, true);
          } else if (e.key === 'Home') {
            e.preventDefault();
            commitValue(0, true);
          } else if (e.key === 'End') {
            e.preventDefault();
            commitValue(max, true);
          }
        });
      }
    });
  }

  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(initRatings);
  } else {
    initRatings();
    document.addEventListener('previewUpdated', initRatings);
  }

  const controller = {
    refresh: initRatings,
    destroy: () => {
      window.__fmeRatingBound = false;
      delete window.__fmeRatingController;
    }
  };

  window.__fmeRatingBound = true;
  window.__fmeRatingController = controller;

  return controller;
}
