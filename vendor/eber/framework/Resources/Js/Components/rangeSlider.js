/**
 * Slider Táctil Simple y de Doble Rango (`.range-slider`).
 * Soporta Pointer Events sin *layout thrashing*, valor numérico `0` en `min`/`max`/`value`,
 * reenvío de clases, `disabled`/`readOnly`, WAI-ARIA y control completo por teclado.
 *
 * @function rangeSlider
 * @description Reemplaza inputs `.range-slider` por deslizadores táctiles de valor único o rango doble (`data-mode="range"`).
 *
 * @example
 * // HTML - Slider de doble rango para filtro de precios
 * <input type="text"
 *        name="precio"
 *        class="range-slider"
 *        min="0"
 *        max="1000"
 *        step="10"
 *        value="150,700"
 *        data-mode="range"
 *        data-suffix=" USD">
 *
 * @css .range-slider - Clase requerida en el `<input>` para inicializar el slider
 * @attribute data-mode - Usa `'range'` para habilitar dos controles deslizantes (opcional)
 * @attribute data-suffix - Sufijo mostrado en la burbuja del valor (opcional)
 * @attribute data-tooltip - Oculta la burbuja de valor cuando vale `'false'` (opcional)
 *
 * @returns {{ refresh: Function, destroy: Function }} Controlador del slider
 */

function _rsParseFinite(raw, fallback) {
  if (raw === null || raw === undefined || String(raw).trim() === '') return fallback;
  const n = Number.parseFloat(raw);
  return Number.isFinite(n) ? n : fallback;
}

export function rangeSlider() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeRangeSliderBound && window.__fmeRangeSliderController) {
    window.__fmeRangeSliderController.refresh();
    return window.__fmeRangeSliderController;
  }

  const ui = window.FmeUi || null;

  function initRangeSliders() {
    document.querySelectorAll('.range-slider:not([data-rs-initialized])').forEach((input) => {
      if (!input.parentNode) return;
      input.dataset.rsInitialized = 'true';

      const isDual = (input.getAttribute('data-mode') || '').toLowerCase() === 'range';
      const min = _rsParseFinite(input.getAttribute('min'), 0);
      const maxRaw = _rsParseFinite(input.getAttribute('max'), 100);
      const max = maxRaw >= min ? maxRaw : min;
      const stepRaw = _rsParseFinite(input.getAttribute('step'), 1);
      const step = stepRaw > 0 ? stepRaw : 1;
      const suffix = input.getAttribute('data-suffix') || '';
      const showTooltip = input.getAttribute('data-tooltip') !== 'false';
      const isDisabled = input.disabled || input.readOnly;
      const inputLabel = input.getAttribute('aria-label') || input.getAttribute('name') || '';

      const snapVal = (v) => {
        const clamped = Math.max(min, Math.min(max, v));
        const steps = Math.round((clamped - min) / step);
        return Math.max(min, Math.min(max, Number((min + steps * step).toFixed(4))));
      };

      let lowVal = min;
      let highVal = max;

      if (isDual) {
        const parts = String(input.value !== '' ? input.value : `${min},${max}`)
          .split(',')
          .map((s) => Number.parseFloat(s.trim()));
        lowVal = snapVal(Number.isFinite(parts[0]) ? parts[0] : min);
        highVal = snapVal(Number.isFinite(parts[1]) ? parts[1] : max);
        if (lowVal > highVal) [lowVal, highVal] = [highVal, lowVal];
      } else {
        const rawVal = _rsParseFinite(input.value, (min + max) / 2);
        highVal = snapVal(rawVal);
      }

      const wrap = document.createElement('div');
      wrap.className = isDisabled ? 'ui-range-wrap is-disabled' : 'ui-range-wrap';
      if (ui && typeof ui.forwardInputClasses === 'function') {
        ui.forwardInputClasses(input, wrap);
      }
      if (ui) ui.copyUiVars(input, wrap);

      const track = document.createElement('div');
      track.className = 'ui-range-track';

      const fill = document.createElement('div');
      fill.className = 'ui-range-fill';
      track.appendChild(fill);

      const createThumb = (handleKind) => {
        const th = document.createElement('div');
        th.className = 'ui-range-thumb';
        th.setAttribute('role', 'slider');
        th.setAttribute('tabindex', isDisabled ? '-1' : '0');
        th.setAttribute('aria-valuemin', String(min));
        th.setAttribute('aria-valuemax', String(max));
        if (inputLabel) {
          th.setAttribute('aria-label', isDual ? `${inputLabel} (${handleKind})` : inputLabel);
        }
        if (isDisabled) th.setAttribute('aria-disabled', 'true');
        th.dataset.handle = handleKind;

        let tip = null;
        if (showTooltip) {
          tip = document.createElement('div');
          tip.className = 'ui-range-tooltip';
          th.appendChild(tip);
        }
        return { th, tip };
      };

      const thumbHigh = createThumb('high');
      const thumbLow = isDual ? createThumb('low') : null;

      if (thumbLow) track.appendChild(thumbLow.th);
      track.appendChild(thumbHigh.th);

      const valsRow = document.createElement('div');
      valsRow.className = 'ui-range-values ui-slider-limits';
      const minSpan = document.createElement('span');
      const maxSpan = document.createElement('span');
      valsRow.appendChild(minSpan);
      valsRow.appendChild(maxSpan);

      wrap.appendChild(track);
      wrap.appendChild(valsRow);
      input.insertAdjacentElement('beforebegin', wrap);

      const toPct = (v) => (max === min ? 0 : ((v - min) / (max - min)) * 100);

      const render = (emitInput = false) => {
        const highPct = toPct(highVal);
        if (isDual && thumbLow) {
          const lowPct = toPct(lowVal);
          fill.style.left = `${lowPct}%`;
          fill.style.width = `${Math.max(0, highPct - lowPct)}%`;
          thumbLow.th.style.left = `${lowPct}%`;
          thumbHigh.th.style.left = `${highPct}%`;
          thumbLow.th.setAttribute('aria-valuenow', String(lowVal));
          thumbHigh.th.setAttribute('aria-valuenow', String(highVal));
          if (thumbLow.tip) thumbLow.tip.textContent = `${lowVal}${suffix}`;
          if (thumbHigh.tip) thumbHigh.tip.textContent = `${highVal}${suffix}`;
          minSpan.textContent = `${lowVal}${suffix}`;
          maxSpan.textContent = `${highVal}${suffix}`;
          input.value = `${lowVal},${highVal}`;
        } else {
          fill.style.left = '0%';
          fill.style.width = `${highPct}%`;
          thumbHigh.th.style.left = `${highPct}%`;
          thumbHigh.th.setAttribute('aria-valuenow', String(highVal));
          if (thumbHigh.tip) thumbHigh.tip.textContent = `${highVal}${suffix}`;
          minSpan.textContent = `${min}${suffix}`;
          maxSpan.textContent = `${highVal}${suffix}`;
          input.value = String(highVal);
        }
        if (emitInput) {
          input.dispatchEvent(new Event('input', { bubbles: true }));
        }
      };

      let activeHandle = 'high';
      let isDragging = false;
      let cachedRect = null;

      const handleRatio = (r) => {
        const val = snapVal(min + r * (max - min));
        const prevLow = lowVal;
        const prevHigh = highVal;
        if (isDual) {
          if (activeHandle === 'low') {
            lowVal = Math.min(val, highVal);
          } else {
            highVal = Math.max(val, lowVal);
          }
        } else {
          highVal = val;
        }
        if (lowVal !== prevLow || highVal !== prevHigh) {
          render(true);
        }
      };

      const onPointerDown = (e) => {
        if (isDisabled) return;
        if (e.pointerType === 'mouse' && e.button !== 0) return;
        e.preventDefault();
        isDragging = true;
        cachedRect = track.getBoundingClientRect();
        const ratio = Math.max(0, Math.min(1, (e.clientX - cachedRect.left) / (cachedRect.width || 1)));
        const clickVal = min + ratio * (max - min);
        if (isDual) {
          activeHandle = Math.abs(clickVal - lowVal) <= Math.abs(clickVal - highVal) ? 'low' : 'high';
        } else {
          activeHandle = 'high';
        }
        if (typeof track.setPointerCapture === 'function' && e.pointerId !== undefined) {
          try {
            track.setPointerCapture(e.pointerId);
          } catch {}
        }
        handleRatio(ratio);
      };

      const onPointerMove = (e) => {
        if (!isDragging || isDisabled) return;
        if (e.buttons === 0 && e.pointerType === 'mouse') return;
        const rect = cachedRect || track.getBoundingClientRect();
        const ratio = Math.max(0, Math.min(1, (e.clientX - rect.left) / (rect.width || 1)));
        handleRatio(ratio);
      };

      const onPointerUp = (e) => {
        if (!isDragging) return;
        isDragging = false;
        cachedRect = null;
        if (track.hasPointerCapture && e.pointerId !== undefined && track.hasPointerCapture(e.pointerId)) {
          try {
            track.releasePointerCapture(e.pointerId);
          } catch {}
        }
        input.dispatchEvent(new Event('change', { bubbles: true }));
      };

      const bindThumbKeyboard = (thumbObj, handleKind) => {
        thumbObj.th.addEventListener('keydown', (e) => {
          if (isDisabled) return;
          const jump = step * 10;
          const current = handleKind === 'low' ? lowVal : highVal;
          let next = null;

          if (e.key === 'ArrowRight' || e.key === 'ArrowUp') next = current + step;
          else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') next = current - step;
          else if (e.key === 'PageUp') next = current + jump;
          else if (e.key === 'PageDown') next = current - jump;
          else if (e.key === 'Home') next = min;
          else if (e.key === 'End') next = max;

          if (next === null) return;
          e.preventDefault();
          const snapped = snapVal(next);
          const prevLow = lowVal;
          const prevHigh = highVal;
          if (isDual) {
            if (handleKind === 'low') lowVal = Math.min(snapped, highVal);
            else highVal = Math.max(snapped, lowVal);
          } else {
            highVal = snapped;
          }
          if (lowVal !== prevLow || highVal !== prevHigh) {
            render(true);
            input.dispatchEvent(new Event('change', { bubbles: true }));
          }
        });
      };

      bindThumbKeyboard(thumbHigh, 'high');
      if (thumbLow) bindThumbKeyboard(thumbLow, 'low');

      track.addEventListener('pointerdown', onPointerDown);
      track.addEventListener('pointermove', onPointerMove);
      track.addEventListener('pointerup', onPointerUp);
      track.addEventListener('pointercancel', onPointerUp);

      render(false);
    });
  }

  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(initRangeSliders);
  } else {
    initRangeSliders();
    document.addEventListener('previewUpdated', initRangeSliders);
  }

  const controller = {
    refresh: initRangeSliders,
    destroy: () => {
      window.__fmeRangeSliderBound = false;
      delete window.__fmeRangeSliderController;
    }
  };

  window.__fmeRangeSliderBound = true;
  window.__fmeRangeSliderController = controller;

  return controller;
}
