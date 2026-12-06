/**
 * Input de Contraseña con botón táctil mostrar/ocultar SVG y medidor de fortaleza opcional.
 * El estilo visual del medidor de seguridad opera mediante `[data-strength-level="0..4"]` y
 * `.is-active` en CSS `:where(...)` sin colores inline bloqueantes.
 *
 * @function passwordInput
 * @description Mejora inputs `.password-input` añadiendo botón de visibilidad y barra opcional de fortaleza de contraseña.
 *
 * @example
 * // HTML - Campo de contraseña con medidor de fortaleza
 * <input type="password"
 *        name="password"
 *        class="password-input"
 *        placeholder="Ingresa tu contraseña"
 *        data-strength="true">
 *
 * @css .password-input - Clase requerida en el `<input type="password">`
 * @attribute data-strength - Muestra el indicador de seguridad cuando vale `'true'` (opcional)
 * @attribute ui-trigger - Clases utilitarias aplicadas al campo de entrada (opcional)
 *
 * @returns {{ refresh: Function, destroy: Function }} Controlador del input de contraseña
 */

const _pwEyeFallback =
  '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
  '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';

const _pwEyeOffFallback =
  '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
  '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';

function _pwTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') return ui.t(key, params, fallback);
  if (typeof window !== 'undefined' && typeof window.t === 'function') return window.t(key, params, fallback);
  return fallback;
}

function _pwIcon(name, fb) {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  return ui && ui.ICONS && ui.ICONS[name] ? ui.ICONS[name] : fb;
}

function _pwEvaluateStrength(pw) {
  if (!pw) return { score: 0, label: '' };
  let score = 0;
  if (pw.length >= 6) score++;
  if (pw.length >= 10) score++;
  if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) score++;
  if (/\d/.test(pw) || /[^A-Za-z0-9]/.test(pw)) score++;

  if (score <= 1) return { score: 1, label: _pwTr('strength_weak', {}, 'Débil') };
  if (score === 2) return { score: 2, label: _pwTr('strength_fair', {}, 'Regular') };
  if (score === 3) return { score: 3, label: _pwTr('strength_good', {}, 'Buena') };
  return { score: 4, label: _pwTr('strength_strong', {}, 'Fuerte') };
}

export function passwordInput() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmePasswordBound && window.__fmePasswordController) {
    window.__fmePasswordController.refresh();
    return window.__fmePasswordController;
  }

  const ui = window.FmeUi || null;

  function initPasswordInputs() {
    document.querySelectorAll('.password-input:not([data-pw-initialized])').forEach((input) => {
      if (!input.parentNode) return;
      input.dataset.pwInitialized = 'true';
      input.classList.add('ui-password-field');

      const uiTrigger = input.getAttribute('ui-trigger') || '';
      if (uiTrigger && ui) ui.applyClasses(input, uiTrigger);

      const wrap = document.createElement('div');
      wrap.className = 'ui-password-wrap';
      if (ui) ui.copyUiVars(input, wrap);

      const row = document.createElement('div');
      row.className = 'ui-password-input-row';

      const toggleBtn = document.createElement('button');
      toggleBtn.type = 'button';
      toggleBtn.className = 'ui-password-toggle';
      toggleBtn.setAttribute('aria-pressed', 'false');
      toggleBtn.setAttribute('aria-label', _pwTr('show_password', {}, 'Mostrar contraseña'));
      toggleBtn.innerHTML = _pwIcon('eye', _pwEyeFallback);

      input.parentNode.insertBefore(wrap, input);
      row.appendChild(input);
      row.appendChild(toggleBtn);
      wrap.appendChild(row);

      toggleBtn.addEventListener('click', () => {
        const isHidden = input.type === 'password';
        input.type = isHidden ? 'text' : 'password';
        toggleBtn.innerHTML = isHidden ? _pwIcon('eyeOff', _pwEyeOffFallback) : _pwIcon('eye', _pwEyeFallback);
        toggleBtn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
        toggleBtn.setAttribute(
          'aria-label',
          isHidden ? _pwTr('hide_password', {}, 'Ocultar contraseña') : _pwTr('show_password', {}, 'Mostrar contraseña')
        );
      });

      if (input.getAttribute('data-strength') === 'true') {
        const strengthWrap = document.createElement('div');
        strengthWrap.className = 'ui-password-strength';
        strengthWrap.dataset.strengthLevel = '0';

        const barsWrap = document.createElement('div');
        barsWrap.className = 'ui-strength-bars';
        const bars = [];
        for (let i = 0; i < 4; i++) {
          const bar = document.createElement('div');
          bar.className = 'ui-strength-bar';
          bars.push(bar);
          barsWrap.appendChild(bar);
        }

        const labelEl = document.createElement('div');
        labelEl.className = 'ui-strength-label ui-pwd-strength-label';
        labelEl.setAttribute('aria-live', 'polite');

        strengthWrap.appendChild(barsWrap);
        strengthWrap.appendChild(labelEl);
        wrap.appendChild(strengthWrap);

        const updateMeter = () => {
          const res = _pwEvaluateStrength(input.value);
          strengthWrap.dataset.strengthLevel = String(res.score);
          bars.forEach((b, idx) => {
            b.classList.toggle('is-active', idx < res.score);
          });
          labelEl.textContent = res.label;
        };

        input.addEventListener('input', updateMeter);
        updateMeter();
      }
    });
  }

  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(initPasswordInputs);
  } else {
    initPasswordInputs();
    document.addEventListener('previewUpdated', initPasswordInputs);
  }

  const controller = {
    refresh: initPasswordInputs,
    destroy: () => {
      window.__fmePasswordBound = false;
      delete window.__fmePasswordController;
    }
  };

  window.__fmePasswordBound = true;
  window.__fmePasswordController = controller;

  return controller;
}
