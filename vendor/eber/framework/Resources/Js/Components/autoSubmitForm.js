/**
 * Componente AutoSubmitForm.
 *
 * Permite que los formularios con `.auto-submit` o `[data-fetch-preview]` se envíen
 * automáticamente de forma declarativa vía HTTP/AJAX, soporta `[data-show-when]`
 * condicional por formulario, métodos `GET`/`POST`, `AbortController` y timers
 * independientes por formulario (`WeakMap`), y respuestas 204/JSON/HTML.
 *
 * @function autoSubmitForm
 * @description Escucha eventos `change`, `input` y `submit` en formularios `.auto-submit` / `[data-fetch-preview]`.
 *
 * @example
 * <form class="auto-submit" action="/filtrar" method="POST">
 *   <input type="color" name="color_tema">
 *   <select name="ordenar">
 *     <option value="reciente">Reciente</option>
 *   </select>
 * </form>
 *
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
