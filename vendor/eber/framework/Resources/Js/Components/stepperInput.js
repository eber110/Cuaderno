/**
 * Control numérico incremental (- valor +) con pulsación mantenida y precisión decimal exacta.
 *
 * @function stepperInput
 * @description Reemplaza `<input class="stepper-input">` por grupos táctiles `role="group"`
 *              (`.ui-stepper`) con botones `-` y `+` y campo numérico central `.ui-stepper-field`.
 *              Soporta incrementos enteros o decimales calculando automáticamente los decimales sin
 *              errores de punto flotante ni notación científica, repetición acelerada segura al
 *              mantener pulsado (con cancelación limpia en `pointerup`, `pointercancel`, `pointerleave`
 *              y `window.blur`), soporte de teclado (`ArrowUp`/`ArrowDown` sin bloqueos de foco),
 *              desactivación automática de botones al alcanzar `min`/`max` y etiquetas i18n `t()`.
 *
 * @note Los atributos `aria-label` de decremento e incremento se traducen mediante `t('decrease')` y
 *       `t('increase')`. Si `step`, `min` o `value` tienen decimales (ej. `0.25`), `inputmode` cambia
 *       automáticamente de `'numeric'` a `'decimal'`.
 *
 * @example
 * // @title Selector entero de cantidad entre 1 y 20 para carrito
 * // @desc Desactiva `-` al llegar a 1 y `+` al llegar a 20; emite `input` en vivo y `change` al soltar.
 * <input type="number"
 *        name="cantidad"
 *        class="stepper-input"
 *        value="1"
 *        min="1"
 *        max="20"
 *        step="1"
 *        aria-label="Cantidad de unidades"
 *        ui-trigger="br8">
 *
 * @example
 * // @title Ajuste decimal de precisión (0.25 kg) con estilos de botones ui-track
 * // @desc Conserva formato fijo de 2 decimales (`1.50`) sin errores binarios de punto flotante (`0.30000000004`).
 * <div class="flex-column gap10">
 *   <input type="number"
 *          name="peso_kg"
 *          class="stepper-input"
 *          value="1.50"
 *          min="0.25"
 *          max="15.00"
 *          step="0.25"
 *          ui-track="back-light">
 *   <input type="number" name="cupo_bloqueado" class="stepper-input" value="5" readonly>
 * </div>
 *
 * @example
 * // @title Registro en jsConfig.json y cálculo de subtotal en tiempo real
 * // @desc Registra `stepperInput` globalmente y escucha `input` para recalcular importes sin recargar.
 * // En jsConfig.json -> functions.defer:
 * // "stepperInput": []
 *
 * import { stepperInput } from './Components/stepperInput.js';
 * const stepCtrl = stepperInput();
 * document.querySelector('[name="cantidad"]')?.addEventListener('input', (ev) => {
 *   console.log('Nuevo valor:', ev.target.value);
 * });
 *
 * @css .stepper-input - Selector requerido en el `<input>` origen que mantiene sincronizado el valor
 * @css .ui-stepper - Contenedor `role="group"` generado inmediatamente después del campo origen
 * @css .ui-stepper-btn - Clase común para ambos botones decrementar e incrementar
 * @css .ui-stepper-dec - Botón de resta situado a la izquierda
 * @css .ui-stepper-inc - Botón de suma situado a la derecha
 * @css .ui-stepper-field - `<input type="number">` editable en el centro del stepper
 *
 * @attribute min - Cota numérica inferior opcional que restringe el valor y deshabilita `-` al alcanzarse
 * @attribute max - Cota numérica superior opcional que restringe el valor y deshabilita `+` al alcanzarse
 * @attribute step - Tamaño de salto por pulsación o tecla (entero o decimal, default: `'1'`)
 * @attribute value - Valor inicial; si falta o es vacío usa `min` o `0`
 * @attribute disabled - Deshabilita botones y edición manual manteniendo el valor visible (opcional)
 * @attribute readonly - Modo solo lectura para impedir alteración por usuario o puntero (opcional)
 * @attribute aria-label - Etiqueta accesible propagada al campo central `.ui-stepper-field` (opcional)
 * @attribute ui-trigger - Clases CSS aplicadas al wrapper `.ui-stepper` (opcional)
 * @attribute ui-track - Clases CSS aplicadas a los botones `.ui-stepper-dec` y `.ui-stepper-inc` (opcional)
 * @attribute data-stepper-initialized - Atributo interno `'true'` para evitar enlaces repetidos
 *
 * @method refresh() - Inicializa controles `.stepper-input` añadidos tras renderizado AJAX
 * @method destroy() - Libera las banderas y referencias globales del controlador
 *
 * @requires uiFormUtils - Copia de tokens `--ui-*`, `forwardInputClasses` y traducción `t()` (opcional)
 * @returns {{ refresh: Function, destroy: Function }} Controlador del stepper
 */

const _stpMinusSvgFallback =
  '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">' +
  '<line x1="5" y1="12" x2="19" y2="12"/></svg>';

const _stpPlusSvgFallback =
  '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">' +
  '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';

function _stpTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') return ui.t(key, params, fallback);
  if (typeof window !== 'undefined' && typeof window.t === 'function') return window.t(key, params, fallback);
  return fallback;
}

function _stpGetDecimals(num) {
  if (!Number.isFinite(num)) return 0;
  const match = String(num).match(/(?:\.(\d+))?(?:[eE]([+-]?\d+))?$/);
  if (!match) return 0;
  const fracLen = match[1] ? match[1].length : 0;
  const exp = match[2] ? Number.parseInt(match[2], 10) : 0;
  return Math.max(0, fracLen - exp);
}

export function stepperInput() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeStepperBound && window.__fmeStepperController) {
    window.__fmeStepperController.refresh();
    return window.__fmeStepperController;
  }

  const ui = window.FmeUi || null;
  const iconMinus = ui && ui.ICONS && ui.ICONS.minus ? ui.ICONS.minus : _stpMinusSvgFallback;
  const iconPlus = ui && ui.ICONS && ui.ICONS.plus ? ui.ICONS.plus : _stpPlusSvgFallback;

  function initSteppers() {
    document.querySelectorAll('.stepper-input:not([data-stepper-initialized])').forEach((input) => {
      if (!input.parentNode) return;
      input.dataset.stepperInitialized = 'true';

      const minAttr = input.getAttribute('min');
      const maxAttr = input.getAttribute('max');
      const minParsed = Number.parseFloat(minAttr);
      const maxParsed = Number.parseFloat(maxAttr);
      const hasMin = minAttr !== null && minAttr !== '' && Number.isFinite(minParsed);
      const hasMax = maxAttr !== null && maxAttr !== '' && Number.isFinite(maxParsed);
      const min = hasMin ? minParsed : -Infinity;
      const max = hasMax ? maxParsed : Infinity;
      const stepRaw = Number.parseFloat(input.getAttribute('step') || '1');
      const step = Number.isFinite(stepRaw) && stepRaw > 0 ? stepRaw : 1;
      const initValParsed = Number.parseFloat(input.value);
      const decimals = Math.max(
        _stpGetDecimals(step),
        hasMin ? _stpGetDecimals(min) : 0,
        hasMax ? _stpGetDecimals(max) : 0,
        Number.isFinite(initValParsed) ? _stpGetDecimals(initValParsed) : 0
      );
      const isDisabled = input.disabled || input.readOnly;
      const uiTrigger = input.getAttribute('ui-trigger') || '';
      const uiTrack = input.getAttribute('ui-track') || '';

      const wrap = document.createElement('div');
      wrap.className = 'ui-stepper';
      wrap.setAttribute('role', 'group');
      if (ui && typeof ui.forwardInputClasses === 'function') {
        ui.forwardInputClasses(input, wrap);
      }
      if (ui) {
        ui.copyUiVars(input, wrap);
        if (uiTrigger) ui.applyClasses(wrap, uiTrigger);
      }

      const btnDec = document.createElement('button');
      btnDec.type = 'button';
      btnDec.className = 'ui-stepper-btn ui-stepper-dec';
      btnDec.innerHTML = iconMinus;
      btnDec.setAttribute('aria-label', _stpTr('decrease', {}, 'Disminuir'));
      if (uiTrack && ui) ui.applyClasses(btnDec, uiTrack);

      const field = document.createElement('input');
      field.type = 'number';
      field.className = 'ui-stepper-field';
      field.setAttribute('inputmode', decimals > 0 ? 'decimal' : 'numeric');
      if (hasMin) field.min = String(min);
      if (hasMax) field.max = String(max);
      field.step = String(step);
      field.disabled = isDisabled;
      if (input.getAttribute('aria-label')) {
        field.setAttribute('aria-label', input.getAttribute('aria-label'));
      }

      const btnInc = document.createElement('button');
      btnInc.type = 'button';
      btnInc.className = 'ui-stepper-btn ui-stepper-inc';
      btnInc.innerHTML = iconPlus;
      btnInc.setAttribute('aria-label', _stpTr('increase', {}, 'Incrementar'));
      if (uiTrack && ui) ui.applyClasses(btnInc, uiTrack);

      wrap.appendChild(btnDec);
      wrap.appendChild(field);
      wrap.appendChild(btnInc);
      input.insertAdjacentElement('afterend', wrap);

      const clampValue = (val) => {
        let num = Number.isFinite(val) ? val : (hasMin ? min : 0);
        if (hasMin && num < min) num = min;
        if (hasMax && num > max) num = max;
        return decimals > 0 ? Number(num.toFixed(decimals)) : Math.round(num * 1e9) / 1e9;
      };

      const formatNum = (val) => (decimals > 0 ? val.toFixed(decimals) : String(val));

      const updateButtonsState = (val) => {
        btnDec.disabled = isDisabled || (hasMin && val <= min);
        btnInc.disabled = isDisabled || (hasMax && val >= max);
      };

      const setValue = (nextVal, emitChange = true) => {
        const clamped = clampValue(nextVal);
        const formatted = formatNum(clamped);
        field.value = formatted;
        input.value = formatted;
        updateButtonsState(clamped);
        input.dispatchEvent(new Event('input', { bubbles: true }));
        if (emitChange) {
          input.dispatchEvent(new Event('change', { bubbles: true }));
        }
      };

      const stepBy = (delta, emitChange = true) => {
        if (isDisabled) return;
        const current = Number.parseFloat(field.value);
        const base = Number.isFinite(current) ? current : (hasMin ? min : 0);
        setValue(base + delta, emitChange);
      };

      const initVal = clampValue(input.value !== '' ? initValParsed : (hasMin ? min : 0));
      field.value = formatNum(initVal);
      input.value = field.value;
      updateButtonsState(initVal);

      const bindHoldButton = (btn, delta) => {
        let delayTimer = null;
        let repeatTimer = null;
        let suppressNextPointerClick = false;

        const clearTimers = () => {
          if (delayTimer) {
            clearTimeout(delayTimer);
            delayTimer = null;
          }
          if (repeatTimer) {
            clearInterval(repeatTimer);
            repeatTimer = null;
          }
        };

        const stopHold = (emit) => {
          const hadTimers = Boolean(delayTimer || repeatTimer);
          clearTimers();
          if (!emit) {
            suppressNextPointerClick = false;
          }
          if (emit && hadTimers) {
            input.dispatchEvent(new Event('change', { bubbles: true }));
          }
        };

        btn.addEventListener('pointerdown', (e) => {
          if (btn.disabled) return;
          if (e.pointerType === 'mouse' && e.button !== 0) return;
          e.preventDefault();
          suppressNextPointerClick = true;
          stepBy(delta, false);
          clearTimers();
          delayTimer = setTimeout(() => {
            repeatTimer = setInterval(() => {
              if (!btn.isConnected || btn.disabled) {
                clearTimers();
                return;
              }
              stepBy(delta, false);
            }, 85);
          }, 360);
        });

        btn.addEventListener('pointerup', () => stopHold(true));
        btn.addEventListener('pointercancel', () => stopHold(false));
        btn.addEventListener('pointerleave', () => stopHold(false));
        window.addEventListener('blur', () => stopHold(false));

        // Clic de teclado (e.detail === 0) nunca se bloquea
        btn.addEventListener('click', (e) => {
          if (e.detail !== 0 && suppressNextPointerClick) {
            suppressNextPointerClick = false;
            return;
          }
          suppressNextPointerClick = false;
          if (btn.disabled) return;
          stepBy(delta, true);
        });
      };

      bindHoldButton(btnDec, -step);
      bindHoldButton(btnInc, step);

      field.addEventListener('input', () => {
        const parsed = Number.parseFloat(field.value);
        if (Number.isFinite(parsed)) {
          const clamped = clampValue(parsed);
          input.value = formatNum(clamped);
          updateButtonsState(clamped);
          input.dispatchEvent(new Event('input', { bubbles: true }));
        }
      });

      field.addEventListener('blur', () => {
        const parsed = Number.parseFloat(field.value);
        setValue(parsed, true);
      });

      field.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowUp') {
          e.preventDefault();
          stepBy(step, true);
        } else if (e.key === 'ArrowDown') {
          e.preventDefault();
          stepBy(-step, true);
        }
      });
    });
  }

  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(initSteppers);
  } else {
    initSteppers();
    document.addEventListener('previewUpdated', initSteppers);
  }

  const controller = {
    refresh: initSteppers,
    destroy: () => {
      window.__fmeStepperBound = false;
      delete window.__fmeStepperController;
    }
  };

  window.__fmeStepperBound = true;
  window.__fmeStepperController = controller;

  return controller;
}
