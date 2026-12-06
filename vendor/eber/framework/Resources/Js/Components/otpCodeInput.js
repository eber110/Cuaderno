/**
 * Input de Código OTP / Verificación 2FA (`.otp-input`).
 * Genera casillas conectadas con auto-avance, autocompletado SMS multi-dígito,
 * propagación de `disabled`/`readOnly`, reenvío de clases y delegación en grupo.
 *
 * @function otpCodeInput
 * @description Transforma un input `.otp-input` en un grupo de casillas individuales para códigos de verificación 2FA/OTP.
 *
 * @example
 * // HTML - Campo OTP numérico de 6 dígitos
 * <input type="text"
 *        name="codigo_otp"
 *        class="otp-input"
 *        data-length="6"
 *        inputmode="numeric">
 *
 * @css .otp-input - Clase requerida en el `<input>` para generar las casillas OTP
 * @attribute data-length - Cantidad de casillas entre `4` y `8` (defecto `'6'`, opcional)
 * @attribute data-mask - Usa `'password'` para ocultar los dígitos introducidos (opcional)
 * @attribute ui-trigger - Clases utilitarias aplicadas a cada casilla (opcional)
 *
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
