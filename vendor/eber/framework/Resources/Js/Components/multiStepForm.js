/**
 * Asistente de formularios multi-paso con navegación por puntos, progreso, validación por paso y AJAX.
 *
 * @function multiStepForm
 * @description Transforma `<form data-multi-step="true">` con secciones `.ui-form-step` en un
 *              asistente completo paso a paso. Sincroniza indicadores `.ui-step-dot` (`.is-active`,
 *              `.is-done`, `.is-error`) y barras `.ui-step-progress-fill`, enfoca automáticamente
 *              controles ocultos/personalizados inválidos (`.dropdown-selected`, `.ui-dp-input-display`,
 *              `.ui-tags-entry`, `.ui-stepper-field`, `.ui-range-thumb`, switches), ignora secciones
 *              condicionales ocultas con `data-show-when`, valida grupos radio y `.ui-otp-group`, y
 *              ejecuta validación remota POST vía `window.httpRequest` (o `fetch` con `X-CSRF-TOKEN`)
 *              en cada `.ui-form-step[data-validate-url]`, incluido el último paso justo antes del envío.
 *
 * @note El endpoint remoto indicado en `data-validate-url` recibe únicamente los campos visibles
 *       y habilitados del paso activo (incluyendo archivos `File` y el token CSRF), esperando `{ ok: true }`
 *       o errores de campo en `{ errors: { campo: "mensaje" }, message: "Resumen" }`.
 * @note Pulsar `Enter` en inputs (excepto `<textarea>`, `<button>`, `submit` y `.ui-tags-entry`)
 *       avanza y valida el paso actual sin enviar prematuramente el formulario antes del paso final.
 *
 * @example
 * // @title Asistente completo de 3 pasos con validación remota y progreso
 * // @desc Valida cuenta en el servidor en el paso 1, datos opcionales en el paso 2 y envía en el paso 3.
 * <form class="ui-form" data-multi-step="true" action="/registro/completar" method="POST">
 *   <div class="ui-steps-nav flex-row gap10">
 *     <button type="button" class="ui-step-dot is-active" data-step-target="0">1. Cuenta</button>
 *     <button type="button" class="ui-step-dot" data-step-target="1">2. Perfil</button>
 *     <button type="button" class="ui-step-dot" data-step-target="2">3. Confirmar</button>
 *   </div>
 *   <div class="ui-step-progress-bar"><div class="ui-step-progress-fill"></div></div>
 *
 *   <section class="ui-form-step is-active" data-step-index="0" data-validate-url="/api/registro/validar-paso-1">
 *     <div class="ui-field-group">
 *       <label>Correo electrónico</label>
 *       <input type="email" name="email" required>
 *     </div>
 *     <div class="ui-step-actions">
 *       <button type="button" class="ui-btn ui-btn-primary js-step-next">Siguiente</button>
 *     </div>
 *   </section>
 *
 *   <section class="ui-form-step" data-step-index="1" hidden>
 *     <div class="ui-field-group" data-show-when="empresa" hidden>
 *       <input type="text" name="razon_social" required>
 *     </div>
 *     <div class="ui-step-actions">
 *       <button type="button" class="ui-btn js-step-prev">Anterior</button>
 *       <button type="button" class="ui-btn ui-btn-primary js-step-next">Siguiente</button>
 *     </div>
 *   </section>
 *
 *   <section class="ui-form-step" data-step-index="2" hidden>
 *     <div class="ui-field-group">
 *       <input type="text" name="otp" class="otp-input" data-length="6" required>
 *     </div>
 *     <div class="ui-step-actions">
 *       <button type="button" class="ui-btn js-step-prev">Anterior</button>
 *       <button type="submit" class="ui-btn ui-btn-primary">Finalizar registro</button>
 *     </div>
 *   </section>
 * </form>
 *
 * @example
 * // @title Validación final AJAX en el último paso antes de enviar el formulario
 * // @desc Coloca `data-validate-url` en el último `.ui-form-step` para verificar cupón/OTP antes del submit nativo.
 * <form class="ui-form" data-multi-step="true" action="/checkout/confirmar" method="POST">
 *   <section class="ui-form-step is-active" data-step-index="0" data-validate-url="/api/checkout/verificar-otp">
 *     <div class="ui-field-card">
 *       <input type="text" name="codigo" class="otp-input" data-length="4" required>
 *     </div>
 *     <div class="ui-step-actions">
 *       <button type="submit" class="ui-btn ui-btn-primary">Pagar ahora</button>
 *     </div>
 *   </section>
 * </form>
 *
 * @example
 * // @title Registro en jsConfig.json y escucha del evento ui:stepChanged
 * // @desc Habilita los wizards automáticamente y reacciona al cambiar de paso para analítica o scroll.
 * // En jsConfig.json -> functions.defer:
 * // "multiStepForm": []
 *
 * import { multiStepForm } from './Components/multiStepForm.js';
 * multiStepForm();
 * document.addEventListener('ui:stepChanged', (ev) => {
 *   console.log(`Paso ${ev.detail.index + 1} de ${ev.detail.total}`);
 * });
 *
 * @css .ui-form - Clase base recomendada para estilizar formularios multi-paso
 * @css .ui-steps-nav - Barra superior que agrupa los botones indicadores de pasos
 * @css .ui-step-dot - Botón indicador de cada paso (`aria-current="step"` cuando está activo)
 * @css .is-active - Marca tanto la sección `.ui-form-step` visible como el indicador `.ui-step-dot` actual
 * @css .is-done - Marca indicadores completados habilitando retroceso y salto directo hacia ellos
 * @css .is-error - Estado visual de error añadido temporalmente al `.ui-step-dot` del paso inválido
 * @css .ui-step-progress-bar - Contenedor externo de la barra de progreso lineal
 * @css .ui-step-progress-fill - Relleno porcentual cuyo ancho se actualiza en cada transición de paso
 * @css .ui-form-step - Contenedor de cada paso individual (los inactivos llevan atributo `hidden`)
 * @css .ui-field-group - Contenedor de campo donde se inyecta `.ui-field-error` bajo el control inválido
 * @css .ui-field-card - Alternativa tipo tarjeta para alojar mensajes de error por campo
 * @css .ui-field-error - Elemento `<small>` con el mensaje de error específico debajo del campo
 * @css .ui-step-error-banner - Alerta `role="alert"` insertada sobre `.ui-step-actions` ante fallos remotos
 * @css .ui-step-actions - Barra inferior que alinea botones de retroceso, avance y envío final
 * @css .js-step-next - Botón disparador que valida el paso actual y avanza al siguiente
 * @css .js-step-prev - Botón disparador para retroceder al paso anterior sin bloquear validación
 * @css .is-loading - Clase aplicada al botón activo mientras cursa una validación remota AJAX
 * @css .hidden - Clase reconocida dentro de bloques condicionales `data-show-when` ocultos
 * @css .ui-dropdown-wrap - Contenedor reconocido para enfocar `.dropdown-selected` en inputs ocultos obligatorios
 * @css .ui-otp-group - Grupo de casillas OTP validado íntegramente según longitud requerida
 * @css .ui-otp-cell - Casilla individual dentro de `.ui-otp-group` enfocada si faltan dígitos
 * @css .ui-tags-entry - Input interno de `tagsInput` excluido de la validación directa de campo
 *
 * @attribute data-multi-step - Activa el asistente paso a paso en el `<form>` cuando vale `'true'`
 * @attribute data-step-index - Índice visual opcional del panel `.ui-form-step` (`0`, `1`, `2`...)
 * @attribute data-step-target - Índice explícito de destino asignado a cada botón `.ui-step-dot` (opcional)
 * @attribute data-validate-url - Ruta AJAX POST para validar el paso en servidor antes de avanzar o enviar (opcional)
 * @attribute data-show-when - Marca bloques condicionales cuya validación se omite mientras permanecen ocultos (opcional)
 * @attribute data-ui-required - Exige selección obligatoria `'true'` en controles ocultos o grupos radio personalizados (opcional)
 * @attribute data-length - Longitud del campo `.otp-input` integrado evaluado en validación cliente por el asistente (ver `otpCodeInput`)
 * @attribute required - Validación nativa HTML5 soportada en campos visibles y grupos OTP/radio (opcional)
 * @attribute hidden - Oculta los pasos inactivos o secciones condicionales omitidas (gestionado automáticamente)
 * @attribute data-studio-preview - Modo `'true'` que simula la validación remota disparando `studio:stepValidated`
 * @attribute data-current-step - Índice numérico del paso activo reflejado automáticamente en el `<form>`
 * @attribute data-step-error-msg - Marca interna `'1'` de los mensajes `.ui-field-error` generados
 * @attribute data-fme-multi-step-bound - Bandera interna `'1'` que evita doble enlace sobre el mismo `<form>`
 * @attribute data-fme-step-validated-submit - Bandera interna `'1'` que libera el `submit` nativo tras validar por AJAX
 * @attribute data-fme-multi-step-observed - Bandera interna en `<html>` cuando el observador dinámico está activo
 *
 * @method multiStepForm() - Punto de entrada principal que enlaza todos los `<form data-multi-step="true">`
 * @method initMultiStepForms() - Escanea el documento o registra el observador dinámico en `window.FmeUi`
 *
 * @event ui:stepChanged - Disparado en el `<form>` al cambiar de paso con `{ form, index, previousIndex, total, stepEl }`
 * @event studio:stepValidated - Disparado en `document` al simular `data-validate-url` dentro de Frame Studio
 *
 * @requires httpRequest - Módulo opcional recomendado para validación remota CSRF (respaldo integrado con `fetch`)
 * @requires uiFormUtils - Observación dinámica, `FloatingScroll` sync y utilidades i18n (opcional)
 * @returns {void}
 */

function _msfTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') return ui.t(key, params, fallback);
  if (typeof window !== 'undefined' && typeof window.t === 'function') return window.t(key, params, fallback);
  let text = String(fallback || key);
  if (params && typeof params === 'object') {
    Object.keys(params).forEach((k) => {
      text = text.split(`:${k}`).join(String(params[k]));
    });
  }
  return text;
}

function _msfEscapeAttr(val) {
  if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
    return CSS.escape(val);
  }
  return String(val).replace(/([^\w-])/g, '\\$1');
}

function _msfFocusTarget(ctrl) {
  if (!ctrl) return;
  if (ctrl.classList && ctrl.classList.contains('checkbox-switch')) {
    const sw = ctrl.closest('.checkbox-switch-container');
    if (sw && typeof sw.focus === 'function') {
      sw.focus({ preventScroll: true });
      return;
    }
  }
  if (ctrl.type === 'hidden' || (ctrl.style && ctrl.style.display === 'none') || ctrl.classList?.contains('tags-input') || ctrl.classList?.contains('date-picker') || ctrl.classList?.contains('time-picker')) {
    const wrap = ctrl.closest('.ui-field-group, .ui-field-card') || ctrl.parentElement;
    const visible = wrap
      ? wrap.querySelector('.dropdown-selected, .ui-dp-input-display, .ui-tags-entry, .ui-stepper-field, .ui-range-thumb')
      : null;
    if (visible && typeof visible.focus === 'function') {
      visible.focus({ preventScroll: true });
      return;
    }
  }
  if (typeof ctrl.focus === 'function') {
    ctrl.focus({ preventScroll: true });
  }
}

export function multiStepForm() {
  initMultiStepForms();
}

export function initMultiStepForms() {
  const scanAll = () => {
    document.querySelectorAll('form[data-multi-step="true"]').forEach((form) => {
      _msfBindMultiStepForm(form);
    });
  };

  if (typeof window !== 'undefined' && window.FmeUi && typeof window.FmeUi.observeDynamic === 'function') {
    if (!document.documentElement.dataset.fmeMultiStepObserved) {
      document.documentElement.dataset.fmeMultiStepObserved = '1';
      window.FmeUi.observeDynamic(scanAll);
      return;
    }
  }
  scanAll();
}

function _msfBindMultiStepForm(form) {
  if (!form || form.dataset.fmeMultiStepBound === '1') return;
  const steps = Array.from(form.querySelectorAll('.ui-form-step'));
  if (steps.length === 0) return;

  form.dataset.fmeMultiStepBound = '1';

  const dots = Array.from(form.querySelectorAll('.ui-step-dot'));
  const progressFill = form.querySelector('.ui-step-progress-fill');

  let currentIndex = steps.findIndex((s) => s.classList.contains('is-active') && !s.hasAttribute('hidden'));
  if (currentIndex < 0) currentIndex = 0;

  let isValidating = false;

  function isHiddenByCondition(el) {
    let cursor = el;
    while (cursor && cursor !== form) {
      if (
        cursor.hasAttribute &&
        cursor.hasAttribute('data-show-when') &&
        (cursor.hidden || cursor.hasAttribute('hidden') || cursor.classList.contains('hidden') || cursor.style.display === 'none')
      ) {
        return true;
      }
      cursor = cursor.parentElement;
    }
    return false;
  }

  function renderFieldError(stepEl, control, message) {
    const container =
      (control && (control.closest('.ui-field-group') || control.closest('.ui-field-card') || control.parentElement)) ||
      stepEl;
    if (!container) return;

    const existing = container.querySelector('.ui-field-error[data-step-error-msg="1"]');
    if (existing) {
      existing.textContent = message;
      return;
    }

    const msgEl = document.createElement('small');
    msgEl.className = 'ui-field-error';
    msgEl.dataset.stepErrorMsg = '1';
    msgEl.textContent = message;
    container.appendChild(msgEl);
  }

  function renderStepBanner(stepEl, message) {
    if (!stepEl || !message) return;
    let banner = stepEl.querySelector('.ui-step-error-banner');
    if (!banner) {
      banner = document.createElement('div');
      banner.className = 'ui-step-error-banner';
      banner.setAttribute('role', 'alert');
      const actions = stepEl.querySelector('.ui-step-actions');
      if (actions && actions.parentNode === stepEl) {
        stepEl.insertBefore(banner, actions);
      } else {
        stepEl.appendChild(banner);
      }
    }
    banner.textContent = message;
  }

  function clearStepErrors(stepEl) {
    if (!stepEl) return;
    stepEl.querySelectorAll('.ui-field-error[data-step-error-msg="1"]').forEach((el) => el.remove());
    stepEl.querySelectorAll('.ui-step-error-banner').forEach((el) => el.remove());
    if (dots[currentIndex]) {
      dots[currentIndex].classList.remove('is-error');
    }
  }

  function validateStepClient(stepEl) {
    clearStepErrors(stepEl);
    let firstInvalid = null;
    const checkedRadioGroups = new Set();

    stepEl.querySelectorAll('.ui-otp-group').forEach((group) => {
      if (isHiddenByCondition(group)) return;
      const hidden = group.querySelector('input[type="hidden"]');
      const cells = Array.from(group.querySelectorAll('.ui-otp-cell'));
      const required = Boolean(
        (hidden && (hidden.hasAttribute('required') || hidden.getAttribute('data-ui-required') === 'true')) ||
        cells.some((c) => c.hasAttribute('required'))
      );
      if (!required) return;

      const val = hidden ? String(hidden.value || '') : cells.map((c) => c.value).join('');
      if (val.length < cells.length) {
        renderFieldError(
          stepEl,
          hidden || group,
          _msfTr('otp_digits_required', { count: cells.length }, `Completa los ${cells.length} dígitos requeridos.`)
        );
        if (!firstInvalid) firstInvalid = cells[0] || group;
      }
    });

    const controls = Array.from(stepEl.querySelectorAll('input, select, textarea'));
    for (const ctrl of controls) {
      if (ctrl.disabled || isHiddenByCondition(ctrl)) continue;
      if (ctrl.classList.contains('ui-otp-cell') || ctrl.closest('.ui-otp-group')) continue;
      if (ctrl.classList.contains('ui-tags-entry')) continue;

      if (ctrl.type === 'hidden') {
        const isRequiredCustom = ctrl.getAttribute('data-ui-required') === 'true' || ctrl.hasAttribute('required');
        if (isRequiredCustom && String(ctrl.value || '').trim() === '') {
          const trigger = ctrl.closest('.ui-dropdown-wrap')?.querySelector('.dropdown-selected') || ctrl;
          renderFieldError(stepEl, ctrl, _msfTr('select_required', {}, 'Selecciona una opción obligatoria.'));
          if (!firstInvalid) firstInvalid = trigger;
        }
        continue;
      }

      if (ctrl.type === 'radio') {
        const rName = ctrl.name || '';
        if (!rName || checkedRadioGroups.has(rName)) continue;
        const groupRadios = Array.from(
          stepEl.querySelectorAll(`input[type="radio"][name="${_msfEscapeAttr(rName)}"]`)
        ).filter((r) => !r.disabled && !isHiddenByCondition(r));
        const needsOne = groupRadios.some((r) => r.hasAttribute('required') || r.getAttribute('data-ui-required') === 'true');
        checkedRadioGroups.add(rName);
        if (needsOne && !groupRadios.some((r) => r.checked)) {
          renderFieldError(stepEl, groupRadios[0], _msfTr('select_option', {}, 'Selecciona una opción.'));
          if (!firstInvalid) firstInvalid = groupRadios[0];
        }
        continue;
      }

      if (typeof ctrl.checkValidity === 'function' && !ctrl.checkValidity()) {
        renderFieldError(stepEl, ctrl, ctrl.validationMessage || _msfTr('check_field', {}, 'Revisa este campo.'));
        if (!firstInvalid) firstInvalid = ctrl;
      }
    }

    if (firstInvalid) {
      if (dots[currentIndex]) {
        dots[currentIndex].classList.add('is-error');
      }
      _msfFocusTarget(firstInvalid);
      return false;
    }

    return true;
  }

  async function validateStepRemote(stepEl, actionBtn) {
    const url = (stepEl.getAttribute('data-validate-url') || '').trim();
    if (!url) return true;

    if (form.dataset.studioPreview === 'true') {
      document.dispatchEvent(
        new CustomEvent('studio:stepValidated', {
          detail: { form, stepIndex: currentIndex, validateUrl: url, simulated: true }
        })
      );
      return true;
    }

    const fd = new FormData();
    stepEl.querySelectorAll('input, select, textarea').forEach((ctrl) => {
      if (!ctrl.name || ctrl.disabled || isHiddenByCondition(ctrl)) return;
      if (ctrl.type === 'checkbox' || ctrl.type === 'radio') {
        if (ctrl.checked) fd.append(ctrl.name, ctrl.value || '1');
        return;
      }
      if (ctrl.type === 'file') {
        if (ctrl.files) {
          Array.from(ctrl.files).forEach((f) => fd.append(ctrl.name, f));
        }
        return;
      }
      fd.append(ctrl.name, ctrl.value ?? '');
    });

    const csrfInput = form.querySelector('input[name="csrf_token"], input[name="_token"]');
    if (csrfInput && csrfInput.name && !fd.has(csrfInput.name)) {
      fd.append(csrfInput.name, csrfInput.value);
    }

    if (actionBtn) {
      actionBtn.classList.add('is-loading');
      actionBtn.disabled = true;
    }

    const applyRemoteErrors = (payload) => {
      if (payload && payload.errors && typeof payload.errors === 'object') {
        Object.entries(payload.errors).forEach(([fieldName, errMsg]) => {
          const targetCtrl = stepEl.querySelector(`[name="${_msfEscapeAttr(fieldName)}"]`);
          renderFieldError(stepEl, targetCtrl, String(errMsg || _msfTr('invalid_value', {}, 'Valor inválido')));
        });
      }
      const fallbackMsg =
        (payload && (payload.message || payload.error)) ||
        _msfTr('step_validation_failed', {}, 'No se pudo validar este paso. Revisa los datos.');
      renderStepBanner(stepEl, String(fallbackMsg));
      if (dots[currentIndex]) dots[currentIndex].classList.add('is-error');
    };

    try {
      let payload = null;

      if (typeof window !== 'undefined' && typeof window.httpRequest === 'function') {
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = (csrfInput && csrfInput.value) || (csrfMeta && csrfMeta.getAttribute('content')) || '';
        const extraHeaders = csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {};

        try {
          payload = await window.httpRequest(url, { method: 'POST', body: fd, headers: extraHeaders });
        } catch (httpErr) {
          if (httpErr && httpErr.status > 0) {
            applyRemoteErrors(httpErr.data || null);
            return false;
          }
          throw httpErr;
        }
      } else {
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = (csrfInput && csrfInput.value) || (csrfMeta && csrfMeta.getAttribute('content')) || '';
        const headers = { 'X-Requested-With': 'XMLHttpRequest' };
        if (csrfToken) headers['X-CSRF-TOKEN'] = csrfToken;

        const res = await fetch(url, { method: 'POST', headers, body: fd });
        const contentType = res.headers.get('content-type') || '';
        if (contentType.includes('application/json')) {
          payload = await res.json();
        }
        if (!res.ok) {
          applyRemoteErrors(payload);
          return false;
        }
      }

      const isValid = !payload || (payload.valid !== false && payload.ok !== false && payload.success !== false);
      if (isValid) return true;

      applyRemoteErrors(payload);
      return false;
    } catch (err) {
      if (typeof console !== 'undefined' && console.error) {
        console.error('Error al validar paso vía AJAX:', err);
      }
      renderStepBanner(
        stepEl,
        _msfTr('step_connection_error', {}, 'Error de conexión al validar el paso. Intenta nuevamente.')
      );
      if (dots[currentIndex]) dots[currentIndex].classList.add('is-error');
      return false;
    } finally {
      if (actionBtn) {
        actionBtn.classList.remove('is-loading');
        actionBtn.disabled = false;
      }
    }
  }

  function goToStep(nextIndex, emitEvent = true) {
    const bounded = Math.max(0, Math.min(steps.length - 1, nextIndex));
    const prevIndex = currentIndex;
    currentIndex = bounded;

    steps.forEach((stepEl, idx) => {
      const active = idx === bounded;
      stepEl.classList.toggle('is-active', active);
      if (active) {
        stepEl.removeAttribute('hidden');
      } else {
        stepEl.setAttribute('hidden', 'hidden');
      }
    });

    dots.forEach((dot, idx) => {
      dot.classList.toggle('is-active', idx === bounded);
      if (idx < bounded) {
        dot.classList.add('is-done');
        dot.classList.remove('is-error');
      }
      dot.setAttribute('aria-current', idx === bounded ? 'step' : 'false');
    });

    if (progressFill) {
      const pct = Math.round(((bounded + 1) / steps.length) * 100);
      progressFill.style.width = `${pct}%`;
    }

    form.dataset.currentStep = String(bounded);

    if (typeof window !== 'undefined' && window.FmeUi && typeof window.FmeUi.syncAllFloatingScrolls === 'function') {
      requestAnimationFrame(() => window.FmeUi.syncAllFloatingScrolls());
    }

    if (emitEvent) {
      form.dispatchEvent(
        new CustomEvent('ui:stepChanged', {
          bubbles: true,
          detail: {
            form,
            index: bounded,
            previousIndex: prevIndex,
            total: steps.length,
            stepEl: steps[bounded]
          }
        })
      );
    }
  }

  async function handleNext(triggerBtn = null) {
    if (isValidating) return;
    const activeStep = steps[currentIndex];
    if (!activeStep) return;

    if (!validateStepClient(activeStep)) return;

    isValidating = true;
    try {
      const remoteOk = await validateStepRemote(activeStep, triggerBtn);
      if (!remoteOk) return;

      if (dots[currentIndex]) {
        dots[currentIndex].classList.add('is-done');
        dots[currentIndex].classList.remove('is-error');
      }

      if (currentIndex < steps.length - 1) {
        goToStep(currentIndex + 1, true);
      }
    } finally {
      isValidating = false;
    }
  }

  goToStep(currentIndex, false);

  const clearControlError = (e) => {
    const ctrl = e.target;
    if (!ctrl || !form.contains(ctrl)) return;
    const container = ctrl.closest('.ui-field-group') || ctrl.closest('.ui-field-card') || ctrl.parentElement;
    if (!container) return;
    container.querySelectorAll('.ui-field-error[data-step-error-msg="1"]').forEach((msg) => msg.remove());
  };
  form.addEventListener('input', clearControlError);
  form.addEventListener('change', clearControlError);

  form.addEventListener('click', async (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;

    const nextBtn = target.closest('.js-step-next');
    if (nextBtn && form.contains(nextBtn)) {
      e.preventDefault();
      await handleNext(nextBtn);
      return;
    }

    const prevBtn = target.closest('.js-step-prev');
    if (prevBtn && form.contains(prevBtn)) {
      e.preventDefault();
      if (!isValidating && currentIndex > 0) {
        goToStep(currentIndex - 1, true);
      }
      return;
    }

    const dotBtn = target.closest('.ui-step-dot');
    if (dotBtn && form.contains(dotBtn)) {
      e.preventDefault();
      if (isValidating) return;
      const targetAttr = dotBtn.getAttribute('data-step-target');
      const targetIdx = targetAttr !== null ? Number.parseInt(targetAttr, 10) : dots.indexOf(dotBtn);
      if (Number.isNaN(targetIdx) || targetIdx === currentIndex) return;

      const canJump =
        targetIdx < currentIndex ||
        dotBtn.classList.contains('is-done') ||
        form.dataset.studioPreview === 'true';

      if (canJump) {
        goToStep(targetIdx, true);
      } else if (targetIdx === currentIndex + 1) {
        await handleNext(null);
      }
    }
  });

  form.addEventListener('keydown', (e) => {
    if (e.key !== 'Enter') return;
    const target = e.target;
    if (!target) return;
    if (target.tagName === 'TEXTAREA' || target.tagName === 'BUTTON') return;
    if (target.type === 'submit' || (target.classList && target.classList.contains('ui-tags-entry'))) return;

    if (currentIndex < steps.length - 1) {
      e.preventDefault();
      const nextBtn = steps[currentIndex]?.querySelector('.js-step-next') || null;
      handleNext(nextBtn);
    }
  });

  form.addEventListener(
    'submit',
    async (e) => {
      if (form.dataset.fmeStepValidatedSubmit === '1') {
        delete form.dataset.fmeStepValidatedSubmit;
        return;
      }

      const activeStep = steps[currentIndex];
      if (!activeStep) return;

      if (currentIndex < steps.length - 1) {
        e.preventDefault();
        e.stopImmediatePropagation();
        const nextBtn = activeStep.querySelector('.js-step-next') || null;
        await handleNext(nextBtn);
        return;
      }

      if (isValidating) {
        e.preventDefault();
        e.stopImmediatePropagation();
        return;
      }

      if (!validateStepClient(activeStep)) {
        e.preventDefault();
        e.stopImmediatePropagation();
        return;
      }

      const validateUrl = (activeStep.getAttribute('data-validate-url') || '').trim();
      if (validateUrl) {
        e.preventDefault();
        e.stopImmediatePropagation();

        isValidating = true;
        const submitBtn = form.querySelector('[type="submit"]');
        try {
          const remoteOk = await validateStepRemote(activeStep, submitBtn);
          if (!remoteOk) return;

          form.dataset.fmeStepValidatedSubmit = '1';
          if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
          } else {
            const evt = new Event('submit', { bubbles: true, cancelable: true });
            if (form.dispatchEvent(evt)) {
              HTMLFormElement.prototype.submit.call(form);
            }
          }
        } finally {
          isValidating = false;
        }
      }
    },
    true
  );
}
