/**
 * Grupo de casillas conectadas para verificación 2FA / códigos OTP con pegado completo y autocompletado SMS.
 *
 * @function otpCodeInput
 * @description Convierte un único `<input class="otp-input">` en un grupo accesible `role="group"`
 *              de `4` a `8` casillas sincronizadas. La primera celda incluye automáticamente
 *              `autocomplete="one-time-code"` para recibir códigos SMS en iOS y Android, admite
 *              pegado directo o relleno multi-dígito en cualquier casilla, avance automático tras
 *              escribir, retroceso inteligente con `Backspace`, navegación lateral (`ArrowLeft`/`ArrowRight`),
 *              propagación de estados `disabled`/`readonly`, máscara `password` opcional para PINs y
 *              emisión de eventos `input`/`change` en el input origen con el código completo unido.
 *
 * @note Cuando `inputmode="numeric"` está activo (predeterminado), cualquier carácter no numérico se filtra
 *       automáticamente tanto al teclear como al pegar desde el portapapeles; usa `inputmode="text"` para
 *       códigos alfanuméricos.
 * @note Los atributos `aria-label` de cada casilla usan la clave de traducción `digit_n` (ej. `"Dígito 1"`).
 *
 * @example
 * // @title Verificación 2FA estándar de 6 dígitos con autocompletado SMS
 * // @desc Genera 6 casillas numéricas; pegar `"482910"` distribuye todos los dígitos automáticamente.
 * <input type="text"
 *        name="codigo_otp"
 *        class="otp-input"
 *        aria-label="Código de verificación de 6 dígitos"
 *        data-length="6"
 *        inputmode="numeric"
 *        ui-trigger="bold600">
 *
 * @example
 * // @title PIN oculto de 4 dígitos y código alfanumérico de 8 caracteres
 * // @desc Combina `data-mask="password"` para PIN confidencial y `inputmode="text"` para cupones/tokens largos.
 * <div class="flex-column gap15">
 *   <input type="text"
 *          name="pin_seguridad"
 *          class="otp-input"
 *          aria-label="PIN de seguridad"
 *          data-length="4"
 *          data-mask="password"
 *          inputmode="numeric">
 *   <input type="text"
 *          name="codigo_alfanum"
 *          class="otp-input"
 *          aria-label="Código de activación"
 *          data-length="8"
 *          inputmode="text">
 * </div>
 *
 * @example
 * // @title Registro en jsConfig.json y envío automático al completar dígitos
 * // @desc Activa `otpCodeInput` globalmente y detecta cuando el campo reúne la longitud requerida.
 * // En jsConfig.json -> functions.defer:
 * // "otpCodeInput": []
 *
 * import { otpCodeInput } from './Components/otpCodeInput.js';
 * const otpCtrl = otpCodeInput();
 * document.querySelector('[name="codigo_otp"]')?.addEventListener('change', (ev) => {
 *   if (ev.target.value.length === 6) console.log('OTP completo:', ev.target.value);
 * });
 *
 * @css .otp-input - Clase requerida sobre el `<input>` origen que almacena el valor combinado final
 * @css .ui-otp-group - Contenedor `role="group"` insertado delante del input con las casillas individuales
 * @css .ui-otp-cell - Cada `<input>` individual de un único carácter generado dentro del grupo
 *
 * @attribute data-length - Cantidad de casillas generadas entre `4` y `8` (default: `'6'`)
 * @attribute data-mask - Tipo de cada casilla: `'text'` visible o `'password'` oculto (default: `'text'`)
 * @attribute inputmode - Teclado móvil y filtro de caracteres: `'numeric'` solo dígitos o `'text'` libre (default: `'numeric'`)
 * @attribute ui-trigger - Clases CSS aplicadas a cada casilla `.ui-otp-cell` (opcional)
 * @attribute aria-label - Etiqueta accesible propagada al grupo `role="group"` contenedor (opcional)
 * @attribute disabled - Deshabilita todas las casillas `.ui-otp-cell` generadas (opcional)
 * @attribute readonly - Permite ver el código sin editar ninguna casilla (opcional)
 * @attribute data-otp-initialized - Atributo interno `'true'` que evita regenerar las casillas
 * @attribute data-otp-index - Índice entero (`0`..`N-1`) guardado internamente en cada `.ui-otp-cell`
 *
 * @method refresh() - Inicializa nuevos `.otp-input` añadidos dinámicamente al DOM
 * @method destroy() - Limpia las banderas globales de inicialización del controlador
 *
 * @requires uiFormUtils - Copia de tokens `--ui-*`, `forwardInputClasses` y traducción `t()` (opcional)
 * @returns {{ refresh: Function, destroy: Function }} Controlador del OTP input
 */

function _otpTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') return ui.t(key, params, fallback);
  if (typeof window !== 'undefined' && typeof window.t === 'function') return window.t(key, params, fallback);
  return fallback;
}

export function otpCodeInput() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeOtpBound && window.__fmeOtpController) {
    window.__fmeOtpController.refresh();
    return window.__fmeOtpController;
  }

  const ui = window.FmeUi || null;

  function initOtpInputs() {
    document.querySelectorAll('.otp-input:not([data-otp-initialized])').forEach((input) => {
      if (!input.parentNode) return;
      input.dataset.otpInitialized = 'true';

      const length = Math.max(4, Math.min(8, Number.parseInt(input.getAttribute('data-length') || '6', 10) || 6));
      const inputMode = input.getAttribute('inputmode') || 'numeric';
      const cellMask = (input.getAttribute('data-mask') || 'text').toLowerCase() === 'password' ? 'password' : 'text';
      const uiTrigger = input.getAttribute('ui-trigger') || '';
      const isDisabled = input.disabled;
      const isReadOnly = input.readOnly;

      const group = document.createElement('div');
      group.className = 'ui-otp-group';
      group.setAttribute('role', 'group');
      if (input.getAttribute('aria-label')) {
        group.setAttribute('aria-label', input.getAttribute('aria-label'));
      }
      if (ui && typeof ui.forwardInputClasses === 'function') {
        ui.forwardInputClasses(input, group);
      }
      if (ui) ui.copyUiVars(input, group);

      const cells = [];
      const syncValue = (emitChange = true) => {
        const val = cells.map((c) => c.value).join('');
        input.value = val;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        if (emitChange) {
          input.dispatchEvent(new Event('change', { bubbles: true }));
        }
      };

      const initialChars = (input.value || '').slice(0, length).split('');

      for (let i = 0; i < length; i++) {
        const cell = document.createElement('input');
        cell.type = cellMask;
        cell.className = 'ui-otp-cell';
        cell.dataset.otpIndex = String(i);
        cell.disabled = isDisabled;
        cell.readOnly = isReadOnly;
        if (uiTrigger && ui) ui.applyClasses(cell, uiTrigger);
        cell.setAttribute('inputmode', inputMode);
        cell.setAttribute('autocomplete', i === 0 ? 'one-time-code' : 'off');
        cell.setAttribute('aria-label', _otpTr('digit_n', { n: i + 1 }, `Dígito ${i + 1}`));
        cell.value = initialChars[i] || '';

        cells.push(cell);
        group.appendChild(cell);
      }

      // Delegación única en group para las celdas OTP
      group.addEventListener('focusin', (e) => {
        const cell = e.target && e.target.classList && e.target.classList.contains('ui-otp-cell') ? e.target : null;
        if (cell && typeof cell.select === 'function') {
          cell.select();
        }
      });

      group.addEventListener('input', (e) => {
        const cell = e.target && e.target.classList && e.target.classList.contains('ui-otp-cell') ? e.target : null;
        if (!cell || isDisabled || isReadOnly) return;

        const idx = Number.parseInt(cell.dataset.otpIndex || '0', 10);
        let char = (cell.value || '').trim();
        if (inputMode === 'numeric') {
          char = char.replace(/\D/g, '');
        }

        if (char.length > 1) {
          // Autocompletado SMS o pegado multi-dígito en una celda
          const chars = char.slice(0, length - idx).split('');
          chars.forEach((ch, offset) => {
            if (cells[idx + offset]) cells[idx + offset].value = ch;
          });
          const nextIdx = Math.min(length - 1, idx + chars.length);
          cells[nextIdx].focus();
          syncValue(true);
          return;
        }

        cell.value = char;
        if (char && cells[idx + 1]) {
          cells[idx + 1].focus();
        }
        syncValue(true);
      });

      group.addEventListener('keydown', (e) => {
        const cell = e.target && e.target.classList && e.target.classList.contains('ui-otp-cell') ? e.target : null;
        if (!cell) return;
        const idx = Number.parseInt(cell.dataset.otpIndex || '0', 10);

        if (e.key === 'Backspace' && !cell.value && cells[idx - 1] && !isDisabled && !isReadOnly) {
          e.preventDefault();
          cells[idx - 1].value = '';
          cells[idx - 1].focus();
          syncValue(true);
        } else if (e.key === 'ArrowLeft' && cells[idx - 1]) {
          e.preventDefault();
          cells[idx - 1].focus();
        } else if (e.key === 'ArrowRight' && cells[idx + 1]) {
          e.preventDefault();
          cells[idx + 1].focus();
        }
      });

      group.addEventListener('paste', (e) => {
        if (isDisabled || isReadOnly) return;
        e.preventDefault();
        const pasted = (e.clipboardData && typeof e.clipboardData.getData === 'function')
          ? e.clipboardData.getData('text')
          : '';
        const clean = inputMode === 'numeric' ? pasted.replace(/\D/g, '') : pasted.trim();
        if (!clean) return;
        const chars = clean.slice(0, length).split('');
        cells.forEach((c, idx) => {
          c.value = chars[idx] || '';
        });
        const focusIdx = Math.min(length - 1, chars.length - 1);
        if (cells[focusIdx]) cells[focusIdx].focus();
        syncValue(true);
      });

      input.insertAdjacentElement('beforebegin', group);
    });
  }

  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(initOtpInputs);
  } else {
    initOtpInputs();
    document.addEventListener('previewUpdated', initOtpInputs);
  }

  const controller = {
    refresh: initOtpInputs,
    destroy: () => {
      window.__fmeOtpBound = false;
      delete window.__fmeOtpController;
    }
  };

  window.__fmeOtpBound = true;
  window.__fmeOtpController = controller;

  return controller;
}
