/**
 * Campo de contraseña accesible con botón mostrar/ocultar SVG y medidor visual de fortaleza por niveles.
 *
 * @function passwordInput
 * @description Transforma `<input class="password-input">` en controles seguros envueltos en
 *              `.ui-password-wrap`, agregando un botón toggle `.ui-password-toggle` con estado
 *              accesible `aria-pressed` e iconos dinámicos (`eye`/`eyeOff`). Cuando incluye
 *              `data-strength="true"`, inserta una barra segmentada de 4 niveles que evalúa
 *              automáticamente longitud (`>= 6` y `>= 10`), mezcla de mayúsculas/minúsculas y
 *              presencia de números o símbolos, exponiendo `[data-strength-level="0..4"]`, `.is-active`
 *              y una etiqueta traducible con `aria-live="polite"`.
 *
 * @note Los colores por nivel (`0` vacío, `1` Débil, `2` Regular, `3` Buena, `4` Fuerte) residen
 *       íntegramente en `Resources/Css/formComponents.css` bajo `[data-strength-level="0..4"]` y
 *       `.is-active`, permitiendo personalizar la paleta sin reglas inline ni `!important`.
 * @note Los textos del medidor y accesibilidad se traducen mediante `t()` usando las claves
 *       `show_password`, `hide_password`, `strength_weak`, `strength_fair`, `strength_good` y `strength_strong`.
 *
 * @example
 * // @title Contraseña nueva con medidor de fortaleza y estilos personalizados
 * // @desc Evalúa en vivo 4 criterios de seguridad mostrando barras animadas y etiqueta accesible en tiempo real.
 * <div class="flex-column gap5">
 *   <label for="newPwd">Nueva contraseña</label>
 *   <input id="newPwd"
 *          type="password"
 *          name="password"
 *          class="password-input"
 *          autocomplete="new-password"
 *          placeholder="Mínimo 10 caracteres, letras y símbolos"
 *          data-strength="true"
 *          ui-trigger="br8 p10">
 * </div>
 *
 * @example
 * // @title Campo de inicio de sesión sin barra de fortaleza (solo botón visibilidad)
 * // @desc Omite `data-strength` cuando únicamente se requiere alternar entre texto oculto y visible.
 * <form class="flex-column gap10">
 *   <input type="email" name="email" placeholder="correo@ejemplo.com" required>
 *   <input type="password"
 *          name="login_password"
 *          class="password-input"
 *          autocomplete="current-password"
 *          placeholder="Tu contraseña">
 * </form>
 *
 * @example
 * // @title Registro en jsConfig.json e inicialización dinámica en modales
 * // @desc Activa `passwordInput` globalmente o llama `.refresh()` al insertar formularios por AJAX.
 * // En jsConfig.json -> functions.defer:
 * // "passwordInput": []
 *
 * import { passwordInput } from './Components/passwordInput.js';
 * const pwdCtrl = passwordInput();
 * pwdCtrl.refresh();
 *
 * @css .password-input - Selector requerido en el `<input>` origen para inicializar el componente
 * @css .ui-password-field - Clase añadida al propio `<input>` para ajustar relleno derecho y estilos
 * @css .ui-password-wrap - Contenedor principal generado alrededor de la fila de entrada y el medidor
 * @css .ui-password-input-row - Fila flexible que alinea el `<input>` junto al botón `.ui-password-toggle`
 * @css .ui-password-toggle - Botón SVG con `aria-pressed` que alterna `type="password"` y `type="text"`
 * @css .ui-password-strength - Contenedor del medidor insertado cuando `data-strength="true"`
 * @css .ui-strength-bars - Fila que agrupa los 4 segmentos de progreso de seguridad
 * @css .ui-strength-bar - Cada segmento indicador individual del nivel alcanzado
 * @css .is-active - Clase asignada a los primeros `N` segmentos según la puntuación evaluada (`0`–`4`)
 * @css .ui-strength-label - Etiqueta de texto con `aria-live="polite"` para anunciar el nivel de seguridad
 * @css .ui-pwd-strength-label - Clase complementaria tipográfica sobre la etiqueta de fortaleza
 *
 * @attribute data-strength - Renderiza y actualiza en vivo la barra de 4 niveles cuando vale `'true'` (opcional)
 * @attribute ui-trigger - Clases CSS aplicadas directamente sobre el `<input>` (opcional)
 * @attribute data-strength-level - Nivel calculado `'0'` a `'4'` aplicado internamente a `.ui-password-strength`
 * @attribute data-pw-initialized - Atributo interno `'true'` que evita envolver el input más de una vez
 *
 * @method refresh() - Inicializa campos `.password-input` añadidos tras renderizados dinámicos
 * @method destroy() - Restablece las referencias y banderas globales del módulo
 *
 * @requires uiFormUtils - Copia de variables `--ui-*`, iconos SVG compartidos y utilidades de clases (opcional)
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
