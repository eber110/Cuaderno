/**
 * Envío automático AJAX/HTTP de formularios con debounce, AbortController, CSRF y UI condicional `data-show-when`.
 *
 * @function autoSubmitForm
 * @description Gestiona formularios `.auto-submit` (envío reactivo ante `change`, `input` de texto con
 *              *debounce* de `600 ms` y `submit`) y `[data-fetch-preview]` (envío AJAX solo al enviar
 *              el formulario). Soporta métodos `POST`, `GET` y `HEAD` (serializando `GET` como query
 *              string sin `File`), adjunta `X-CSRF-TOKEN` desde `<meta name="csrf-token">`, cancela
 *              peticiones en vuelo previas por formulario mediante `AbortController` en `WeakMap`, usa
 *              `window.httpRequest` (con respaldo `fetch`), sanitiza fragmentos HTML recibidos (`204`,
 *              JSON `{ success, html, sidebarStatusHtml, statsHtml, formHtml }`) contra XSS y evalúa
 *              visibilidad condicional `data-show-when="campo=v1,v2"` incluso en pasos multi-paso.
 *
 * @note IMPORTANTE sobre los inputs: la clase `.auto-submit` debe colocarse en el elemento `<form class="auto-submit">`
 *       (no individualmente en cada `<input>`). Todos los `<input>`, `<select>` y `<textarea>` internos quedan
 *       activos automáticamente para auto-envío, salvo los excluidos con `.no-auto-submit` o `data-no-auto-submit="true"`.
 * @note Para evitar colisiones: ignora automáticamente formularios dentro de `.remote-container`, espera
 *       en wizards `data-multi-step="true"` hasta alcanzar el último paso, aguarda `data-is-cropped="true"`
 *       en inputs `.process-auto-submit` y excluye inputs o subárboles marcados con `no-auto-submit` o
 *       `data-no-auto-submit="true"`.
 * @note Controles con sub-inputs propios (`color-picker`, `range-slider`, `date-picker`, `time-picker`,
 *       `tags-input`, `otp-input`) se filtran en `input` para dispararse limpiamente en su evento `change`.
 *
 * @example
 * // @title Panel de filtros automáticos GET con visibilidad condicional data-show-when
 * // @desc Envía filtros vía GET con debounce en búsqueda y oculta el campo fechas hasta elegir "personalizado".
 * <form class="auto-submit flex-column gap10" action="/catalogo/filtrar" method="GET">
 *   <input type="search" name="q" placeholder="Buscar producto...">
 *   <select name="periodo">
 *     <option value="hoy">Hoy</option>
 *     <option value="mes">Último mes</option>
 *     <option value="personalizado">Rango personalizado</option>
 *   </select>
 *   <div data-show-when="periodo=personalizado" class="grid-2 gap10">
 *     <input type="date" name="desde">
 *     <input type="date" name="hasta">
 *   </div>
 *   <input type="text" name="nota_interna" class="no-auto-submit" placeholder="No dispara envío automático">
 * </form>
 *
 * @example
 * // @title Editor POST con vista previa HTML/JSON sanitizada y exclusión de botón
 * // @desc Utiliza `data-fetch-preview` para enviar vía AJAX con botón guardar sin auto-disparo en cada tecla.
 * <form action="/perfil/guardar" method="POST" data-fetch-preview="true">
 *   <input type="text" name="titulo" value="Mi portafolio">
 *   <input type="color" name="tema_color" class="color-picker" data-no-auto-submit="true">
 *   <button type="submit" class="btn btn-primary">Actualizar vista previa</button>
 * </form>
 *
 * @example
 * // @title Registro en jsConfig.json y escucha del evento fme:autoSubmitSuccess
 * // @desc Habilita la delegación global del documento y ejecuta lógica extra al completarse el guardado AJAX.
 * // En jsConfig.json -> functions.defer:
 * // "autoSubmitForm": []
 *
 * import { autoSubmitForm } from './Components/autoSubmitForm.js';
 * const autoCtrl = autoSubmitForm();
 * document.addEventListener('fme:autoSubmitSuccess', (ev) => {
 *   console.log('Respuesta recibida para:', ev.detail.form.action, ev.detail.data);
 * });
 *
 * @css .auto-submit - Activa en `<form>` el envío automático en `change`, `input` (600 ms) y `submit` para todos sus controles internos (no colocar en `<input>` sueltos sin `form.auto-submit`)
 * @css .process-auto-submit - En `<input type="file">`, difiere el envío hasta completarse `cropImage` (`data-is-cropped="true"`)
 * @css .no-auto-submit - Excluye un campo individual o contenedor hijo de disparar envíos automáticos
 * @css .remote-container - Contenedor de `remoteContent` excluido intencionalmente para evitar doble manejo
 * @css .user-profile-preview - Zona opcional actualizada automáticamente cuando la respuesta incluye `data.html`
 * @css .sidebar-profile-status - Zona opcional actualizada cuando la respuesta JSON incluye `data.sidebarStatusHtml`
 * @css #statistics-remote - Zona opcional actualizada cuando la respuesta JSON incluye `data.statsHtml`
 * @css .remote-content - Bloque destino rehidratado selectivamente si la respuesta incluye `data.formHtml`
 *
 * @attribute data-fetch-preview - Captura solo `submit` en AJAX sin enviar automáticamente en `change`/`input` (opcional)
 * @attribute data-show-when - Expresión `'campo=val1,val2'` que muestra u oculta el bloque según el valor activo (opcional)
 * @attribute data-no-auto-submit - Si vale `'true'` en el input o un ancestro, ignora cambios automáticos (alias: `no-auto-submit`)
 * @attribute action - URL endpoint destino de la petición AJAX (default: URL actual)
 * @attribute method - Verbo HTTP utilizado: `'POST'` (FormData) o `'GET'`/`'HEAD'` (query params) (default: `'POST'`)
 * @attribute data-is-cropped - Bandera `'true'` colocada por `cropImage` tras recortar en inputs `.process-auto-submit`
 * @attribute data-studio-preview - Si vale `'true'`, simula el envío en Frame Studio emitiendo `studio:autoSubmitSimulated`
 *
 * @method refresh() - Reevalúa todas las condiciones `[data-show-when]` presentes en el DOM
 * @method destroy() - Remueve todos los listeners globales y limpia el controlador
 *
 * @event fme:autoSubmitSuccess - Disparado en `document` tras respuesta exitosa `{ form, data }`
 * @event previewUpdated - Disparado en `document` después de actualizar vistas y escuchado para reevaluar condiciones
 * @event ui:stepChanged - Escuchado en `document` al cambiar de paso para sincronizar `data-show-when`
 * @event studio:autoSubmitSimulated - Emitido cuando `data-studio-preview="true"` intercepta el envío en Studio
 *
 * @requires httpRequest - Cliente HTTP recomendado con manejo de CSRF y errores (respaldo integrado con `fetch`)
 * @returns {{ refresh: Function, destroy: Function }} Controlador de auto-envío
 */

const _asfDebounceTimers = typeof WeakMap !== 'undefined' ? new WeakMap() : null;
const _asfAbortControllers = typeof WeakMap !== 'undefined' ? new WeakMap() : null;

function _asfEscapeAttr(val) {
  if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
    return CSS.escape(val);
  }
  return String(val).replace(/([^\w-])/g, '\\$1');
}

function _asfSanitizeHtmlFragment(rawHtml) {
  const doc = new DOMParser().parseFromString(String(rawHtml ?? ''), 'text/html');
  doc.querySelectorAll('script, iframe, object, embed, base, meta').forEach((node) => node.remove());
  doc.querySelectorAll('*').forEach((el) => {
    Array.from(el.attributes).forEach((attr) => {
      const name = attr.name.toLowerCase();
      const val = attr.value.trim().toLowerCase();
      if (
        name.startsWith('on') ||
        ((name === 'href' || name === 'src' || name === 'action') &&
          (val.startsWith('javascript:') || val.startsWith('data:text/html')))
      ) {
        el.removeAttribute(attr.name);
      }
    });
  });
  return doc.body;
}

function _asfMatchesAllowedValue(control, allowed) {
  if (!control) return false;
  if (control.type === 'checkbox') {
    if (control.checked) {
      const val = String(control.value ?? 'on');
      return allowed.includes(val) || allowed.includes('1') || allowed.includes('true') || allowed.includes('on');
    }
    return allowed.includes('0') || allowed.includes('false') || allowed.includes('');
  }
  return allowed.includes(String(control.value ?? ''));
}

function _asfSyncShowWhenElement(el, scope) {
  if (!el || !el.hasAttribute('data-show-when')) return;
  const expr = el.getAttribute('data-show-when') || '';
  const eqIdx = expr.indexOf('=');
  if (eqIdx === -1) return;

  const fieldName = expr.slice(0, eqIdx).trim();
  if (!fieldName) return;
  const allowed = expr.slice(eqIdx + 1).split(',').map((s) => s.trim());

  const formScope = scope || el.closest('form') || document;
  let controls = [];
  try {
    controls = Array.from(formScope.querySelectorAll(`[name="${_asfEscapeAttr(fieldName)}"]`));
  } catch {
    return;
  }
  if (controls.length === 0) return;

  let visible = false;
  const radios = controls.filter((c) => c.type === 'radio');
  if (radios.length > 0) {
    const checkedRadio = radios.find((r) => r.checked);
    visible = checkedRadio ? allowed.includes(String(checkedRadio.value ?? '')) : allowed.includes('');
  } else {
    visible = controls.some((ctrl) => _asfMatchesAllowedValue(ctrl, allowed));
  }

  el.style.display = visible ? '' : 'none';
}

function _asfInitShowWhen(root = document, onlyFieldName = null) {
  const scopeRoot = root && typeof root.querySelectorAll === 'function' ? root : document;
  if (typeof Element !== 'undefined' && scopeRoot instanceof Element && scopeRoot.hasAttribute('data-show-when')) {
    if (!onlyFieldName || (scopeRoot.getAttribute('data-show-when') || '').split('=')[0].trim() === onlyFieldName) {
      _asfSyncShowWhenElement(scopeRoot);
    }
  }
  scopeRoot.querySelectorAll('[data-show-when]').forEach((el) => {
    if (onlyFieldName) {
      const expr = el.getAttribute('data-show-when') || '';
      const eqIdx = expr.indexOf('=');
      if (eqIdx === -1 || expr.slice(0, eqIdx).trim() !== onlyFieldName) return;
    }
    _asfSyncShowWhenElement(el, scopeRoot);
  });
}

function _asfToggleLegacyElement(id, visible) {
  const el = document.getElementById(id);
  if (!el) return;
  el.style.display = visible ? '' : 'none';
}

function _asfSyncConditionalUI(target) {
  if (!target) return;

  if (target.name === 'style_back') {
    const val = target.value;
    _asfToggleLegacyElement('gradient-direction-wrapper', val === 'gradientUp' || val === 'gradientDown');
    _asfToggleLegacyElement('video-controls-wrapper', val === 'video');
  } else if (target.name === 'shadow') {
    const isShadow3 = target.value === 'shadow-3';
    _asfToggleLegacyElement('shadow3-color-row', isShadow3);
    _asfToggleLegacyElement('color-shadow3-color-row', isShadow3);
  } else if (target.name === 'header') {
    _asfToggleLegacyElement('void-space-container', target.value === 'voidHero');
  }

  if (target.name) {
    const parentForm = target.closest('form');
    _asfInitShowWhen(parentForm || document, target.name);
  }
}

function _asfIsIgnored(target, form) {
  if (!target) return false;
  if (
    target.hasAttribute('no-auto-submit') ||
    target.getAttribute('data-no-auto-submit') === 'true' ||
    target.classList.contains('no-auto-submit')
  ) {
    return true;
  }
  const ancestor = target.closest('[data-no-auto-submit="true"], [no-auto-submit], .no-auto-submit');
  return Boolean(ancestor && ancestor !== form && (!form || form.contains(ancestor)));
}

function _asfIsBlockedByMultiStep(form) {
  if (!form || typeof form.matches !== 'function' || !form.matches('form[data-multi-step="true"]')) return false;
  const steps = Array.from(form.querySelectorAll('.ui-form-step'));
  if (steps.length <= 1) return false;
  const activeStep = form.querySelector('.ui-form-step.is-active') || steps.find((s) => !s.hasAttribute('hidden'));
  if (!activeStep) return false;
  const activeIdx = steps.indexOf(activeStep);
  return activeIdx !== -1 && activeIdx < steps.length - 1;
}

function _asfSubmitFormElement(form) {
  if (!form) return;
  if (typeof form.requestSubmit === 'function') {
    form.requestSubmit();
  } else {
    const submitEvent = new Event('submit', { bubbles: true, cancelable: true });
    form.dispatchEvent(submitEvent);
    if (!submitEvent.defaultPrevented && typeof HTMLFormElement !== 'undefined') {
      HTMLFormElement.prototype.submit.call(form);
    }
  }
}

export function autoSubmitForm() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeAutoSubmitBound && window.__fmeAutoSubmitController) {
    window.__fmeAutoSubmitController.refresh();
    return window.__fmeAutoSubmitController;
  }

  const onRefresh = () => _asfInitShowWhen(document);

  if (typeof window.FmeUi === 'object' && window.FmeUi && typeof window.FmeUi.observeDynamic === 'function') {
    window.FmeUi.observeDynamic(onRefresh);
  }

  const onChange = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;
    if (target.closest('.remote-container')) return;

    _asfSyncConditionalUI(target);

    const form = target.closest('form.auto-submit');
    if (!form) return;
    if (_asfIsBlockedByMultiStep(form)) return;
    if (_asfIsIgnored(target, form)) return;

    const isDeferred = target.classList.contains('process-auto-submit') || target.classList.contains('proccess-auto-submit');
    if (isDeferred && target.type === 'file' && target.files && target.files.length > 0) {
      if (target.dataset.isCropped !== 'true') return;
    }

    _asfSubmitFormElement(form);
  };

  const onInput = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;
    if (target.closest('.remote-container')) return;
    if (target.tagName !== 'INPUT' && target.tagName !== 'TEXTAREA') return;
    if (
      target.type === 'file' ||
      target.type === 'checkbox' ||
      target.type === 'radio' ||
      target.type === 'color' ||
      target.type === 'range' ||
      target.classList.contains('color-picker') ||
      target.classList.contains('range-slider') ||
      target.classList.contains('date-picker') ||
      target.classList.contains('time-picker') ||
      target.classList.contains('tags-input') ||
      target.classList.contains('otp-input') ||
      target.closest('.custom-color-picker-popover') ||
      target.closest('.ui-dp-popover')
    ) {
      return;
    }

    _asfSyncConditionalUI(target);

    const form = target.closest('form.auto-submit');
    if (!form) return;
    if (_asfIsBlockedByMultiStep(form) || _asfIsIgnored(target, form)) return;

    if (_asfDebounceTimers) {
      const prevTimer = _asfDebounceTimers.get(form);
      if (prevTimer) clearTimeout(prevTimer);
      const timerId = setTimeout(() => {
        _asfDebounceTimers.delete(form);
        if (_asfIsBlockedByMultiStep(form)) return;
        _asfSubmitFormElement(form);
      }, 600);
      _asfDebounceTimers.set(form, timerId);
    }
  };

  const onSubmit = async (e) => {
    const form = e.target;
    if (!form || typeof form.matches !== 'function') return;
    if (!form.matches('form.auto-submit, form[data-fetch-preview]')) return;
    if (form.closest('.remote-container')) return;

    e.preventDefault();

    if (form.dataset && form.dataset.studioPreview === 'true') {
      document.dispatchEvent(new CustomEvent('studio:autoSubmitSimulated', { detail: { form } }));
      return;
    }

    // Cerrar modales activos limpiamente sin dejar overflow bloqueado en body/html
    if (window.__fmeModalController && typeof window.__fmeModalController.closeAll === 'function') {
      window.__fmeModalController.closeAll();
    } else {
      document.querySelectorAll('.modal-overlay').forEach((m) => m.remove());
      document.body.style.removeProperty('overflow');
      document.documentElement.style.removeProperty('overflow');
    }

    // Cancelar petición anterior en vuelo para el mismo formulario
    if (_asfAbortControllers) {
      const prevCtrl = _asfAbortControllers.get(form);
      if (prevCtrl && typeof prevCtrl.abort === 'function') {
        prevCtrl.abort();
      }
    }

    const abortController = typeof AbortController !== 'undefined' ? new AbortController() : null;
    if (_asfAbortControllers && abortController) {
      _asfAbortControllers.set(form, abortController);
    }

    try {
      const submitter = e.submitter || null;
      const formData = submitter ? new FormData(form, submitter) : new FormData(form);
      if (submitter && submitter.name && !formData.has(submitter.name)) {
        formData.append(submitter.name, submitter.value || 'true');
      }

      const method = String(form.getAttribute('method') || form.method || 'POST').toUpperCase();
      let action = form.getAttribute('action') || form.action || window.location.href;
      let requestBody = formData;

      if (method === 'GET' || method === 'HEAD') {
        const params = new URLSearchParams();
        for (const [k, v] of formData.entries()) {
          if (typeof File === 'undefined' || !(v instanceof File)) {
            params.append(k, String(v));
          }
        }
        const qs = params.toString();
        if (qs) {
          action += (action.includes('?') ? '&' : '?') + qs;
        }
        requestBody = undefined;
      }

      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
      const requestHeaders = { 'X-Requested-With': 'XMLHttpRequest' };
      if (csrfToken) requestHeaders['X-CSRF-TOKEN'] = csrfToken;

      let data = null;
      if (typeof window.httpRequest === 'function') {
        data = await window.httpRequest(action, {
          method,
          body: requestBody,
          headers: requestHeaders,
          signal: abortController ? abortController.signal : undefined
        });
      } else {
        const response = await fetch(action, {
          method,
          body: requestBody,
          headers: requestHeaders,
          signal: abortController ? abortController.signal : undefined
        });

        if (!response.ok) return;
        if (response.status !== 204) {
          const ct = (response.headers && response.headers.get && response.headers.get('content-type')) || '';
          if (ct.includes('application/json')) {
            data = await response.json();
          } else {
            const rawText = await response.text();
            if (rawText) {
              try {
                data = JSON.parse(rawText);
              } catch {
                data = { success: true, html: rawText };
              }
            }
          }
        }
      }

      if (data && data.success) {
        if (data.sidebarStatusHtml) {
          const cleanBody = _asfSanitizeHtmlFragment(data.sidebarStatusHtml);
          document.querySelectorAll('.sidebar-profile-status').forEach((el) => {
            el.replaceChildren(...Array.from(cleanBody.cloneNode(true).childNodes));
          });
        }

        if (data.statsHtml) {
          const statsRemote = document.getElementById('statistics-remote');
          if (statsRemote) {
            const cleanBody = _asfSanitizeHtmlFragment(data.statsHtml);
            statsRemote.replaceChildren(...Array.from(cleanBody.childNodes));
          }
        }

        if (data.html) {
          const cleanBody = _asfSanitizeHtmlFragment(String(data.html).trim());
          document.querySelectorAll('.user-profile-preview').forEach((container) => {
            const clone = cleanBody.cloneNode(true);
            const targetPreview = clone.querySelector('.user-profile-preview') || clone.firstElementChild;
            if (targetPreview && container.parentNode) {
              container.parentNode.replaceChild(targetPreview, container);
            } else {
              container.replaceChildren(...Array.from(clone.childNodes));
            }
          });
        }

        if (data.formHtml) {
          const activeEl = document.activeElement;
          const isTypingInForm = activeEl && (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA') && form.contains(activeEl);
          if (!isTypingInForm) {
            const activeRemoteContent = form.closest('.remote-content') || document.querySelector('.remote-content.active');
            if (activeRemoteContent && activeRemoteContent.id) {
              const cleanBody = _asfSanitizeHtmlFragment(String(data.formHtml).trim());
              const matchingNewContent = cleanBody.querySelector(`#${_asfEscapeAttr(activeRemoteContent.id)}`);
              if (matchingNewContent) {
                activeRemoteContent.replaceChildren(...Array.from(matchingNewContent.cloneNode(true).childNodes));
              }
            }
          }
        }

        document.dispatchEvent(new CustomEvent('fme:autoSubmitSuccess', { detail: { form, data } }));
        document.dispatchEvent(new CustomEvent('previewUpdated', { detail: data }));
      }
    } catch (error) {
      if (error && (error.name === 'AbortError' || error.code === 'ABORTED')) return;
      if (typeof console !== 'undefined' && console.error) {
        console.error('Error al procesar el formulario:', error);
      }
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', onRefresh);
  }
  document.addEventListener('previewUpdated', onRefresh);
  document.addEventListener('ui:stepChanged', onRefresh);
  document.addEventListener('change', onChange);
  document.addEventListener('input', onInput);
  document.addEventListener('submit', onSubmit);

  const controller = {
    refresh: onRefresh,
    destroy: () => {
      document.removeEventListener('DOMContentLoaded', onRefresh);
      document.removeEventListener('previewUpdated', onRefresh);
      document.removeEventListener('ui:stepChanged', onRefresh);
      document.removeEventListener('change', onChange);
      document.removeEventListener('input', onInput);
      document.removeEventListener('submit', onSubmit);
      window.__fmeAutoSubmitBound = false;
      delete window.__fmeAutoSubmitController;
    }
  };

  window.__fmeAutoSubmitBound = true;
  window.__fmeAutoSubmitController = controller;

  onRefresh();

  return controller;
}
