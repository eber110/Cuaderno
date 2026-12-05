/**
 * Sistema de notificaciones toast programáticas y declarativas (`.toast-trigger`).
 * Incluye animaciones GSAP opcionales y estilos mockup en `:where(#toast-container, .toast)`.
 *
 * @function toastTrigger
 * @description Muestra notificaciones temporales en la esquina de la pantalla mediante `toast()` o botones `.toast-trigger` en HTML.
 *
 * @param {string} message - Mensaje a mostrar (cuando se invoca `toast()` programáticamente)
 * @param {string} [type='info'] - Tipo: `'success'`, `'error'`, `'warning'`, `'info'`
 * @param {number} [duration=3000] - Duración en milisegundos (`0` para toast persistente)
 * @param {boolean} [animated=false] - Usar animaciones GSAP
 *
 * @example
 * // HTML - Disparador declarativo sin JavaScript inline
 * <button type="button"
 *         class="toast-trigger animated"
 *         data-message="Guardado correctamente"
 *         data-type="success"
 *         data-duration="3000">
 *   Guardar
 * </button>
 *
 * @example
 * // JavaScript - Llamada programática
 * toast('Guardado correctamente', 'success', 3000, true);
 *
 * @css #toast-container - Contenedor fijo de notificaciones
 * @css .toast - Tarjeta de notificación (`role="status"`, estado `.is-visible`)
 * @css .toast-trigger - Botón o elemento HTML que dispara el toast al hacer clic
 * @css .toast-trigger.animated - Activa animaciones GSAP en la notificación
 * @attribute data-message - Mensaje a mostrar en la notificación
 * @attribute data-type - Tipo visual: `'success'`, `'error'`, `'warning'` o `'info'` (opcional)
 * @attribute data-duration - Duración en milisegundos (`0` = persistente, opcional)
 *
 * @requires aaSvgStore - Carga opcional de iconos SVG (`check`, `xmark`, `triangle-exclamation-fill`, `info`)
 * @requires lang - Traducción opcional de `close_notification` vía `t()`
 * @requires gsap - GreenSock Animation Platform (opcional)
 * @returns {{ close: Function, element: HTMLElement }|null}
 */

const _toastCloseFallbackMs = 320;
const _toastTypeClasses = {
  success: ['back-success', 'color7'],
  error: ['back-danger', 'color2'],
  warning: ['back-caution', 'color1'],
  info: ['back1', 'color2']
};
const _toastIconNames = {
  success: 'check',
  error: 'xmark',
  warning: 'triangle-exclamation-fill',
  info: 'info'
};
const _toastIconFallbacks = {
  success: '✓',
  error: '✕',
  warning: '⚠',
  info: 'ℹ'
};

let _toastActiveController = null;
let _toastReducedMotionMql = null;

function _toastGetGsap() {
  if (typeof window !== 'undefined' && typeof window.gsap !== 'undefined') {
    return window.gsap;
  }
  if (typeof gsap !== 'undefined') {
    return gsap;
  }
  return null;
}

function _toastPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_toastReducedMotionMql) {
    _toastReducedMotionMql = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return Boolean(_toastReducedMotionMql && _toastReducedMotionMql.matches);
}

function _toastTranslate(key, fallback) {
  if (typeof t === 'function') {
    const val = t(key, {}, fallback);
    return val === key ? fallback : val;
  }
  if (typeof window !== 'undefined' && typeof window.t === 'function') {
    const val = window.t(key, {}, fallback);
    return val === key ? fallback : val;
  }
  return fallback;
}

function _toastGetSvgLoader() {
  if (typeof svg === 'function') {
    return svg;
  }
  if (typeof window !== 'undefined' && typeof window.svg === 'function') {
    return window.svg;
  }
  return null;
}

function _toastMountSvg(targetEl, iconName) {
  const loader = _toastGetSvgLoader();
  if (!loader || !targetEl) return;

  Promise.resolve()
    .then(() => loader(iconName, 'svg-style'))
    .then((markup) => {
      if (!targetEl.isConnected || typeof markup !== 'string') return;
      if (!markup.includes('<svg') || markup.includes('svg-error-icon')) return;
      targetEl.innerHTML = markup;
      const svgEl = targetEl.querySelector('svg');
      if (svgEl) {
        svgEl.setAttribute('aria-hidden', 'true');
      }
    })
    .catch(() => {
      // Conservar icono de respaldo
    });
}

export function toast(message, type = 'info', duration = 3000, animated = false) {
  if (typeof window === 'undefined' || typeof document === 'undefined' || !document.body) {
    return null;
  }

  const gsapLib = _toastGetGsap();
  const reducedMotion = _toastPrefersReducedMotion();
  const useAnimation = Boolean(gsapLib) && Boolean(animated) && !reducedMotion;

  let container = document.getElementById('toast-container');
  if (!container) {
    container = document.createElement('div');
    container.id = 'toast-container';
    container.className = 'fixed flex flex-column gap10';
    document.body.appendChild(container);
  }

  const safeType = Object.prototype.hasOwnProperty.call(_toastTypeClasses, type) ? type : 'info';
  const numericDuration = Number(duration);
  const safeDuration = Number.isFinite(numericDuration) && numericDuration >= 0 ? numericDuration : 3000;

  const toastEl = document.createElement('div');
  toastEl.className = `toast toast-${safeType} p15 br10 flex flex-row center-left gap10`;
  toastEl.classList.add(..._toastTypeClasses[safeType]);
  toastEl.setAttribute('role', 'status');
  toastEl.setAttribute('aria-live', 'polite');

  const iconSpan = document.createElement('span');
  iconSpan.className = 'toast-icon x18 bold700';
  iconSpan.setAttribute('aria-hidden', 'true');
  iconSpan.textContent = _toastIconFallbacks[safeType];

  const messageSpan = document.createElement('span');
  messageSpan.className = 'toast-message';
  messageSpan.textContent = String(message ?? '');

  const closeBtn = document.createElement('button');
  closeBtn.type = 'button';
  closeBtn.className = 'toast-close ml10 pointer x16 bold700';
  closeBtn.setAttribute('aria-label', _toastTranslate('close_notification', 'Cerrar notificación'));
  closeBtn.textContent = '✕';

  toastEl.appendChild(iconSpan);
  toastEl.appendChild(messageSpan);
  toastEl.appendChild(closeBtn);
  container.appendChild(toastEl);

  _toastMountSvg(iconSpan, _toastIconNames[safeType]);
  _toastMountSvg(closeBtn, 'xmark');

  let removeTimer = null;
  let closeFallbackTimer = null;
  let openRaf1 = null;
  let openRaf2 = null;
  let isRemoving = false;
  let finalized = false;

  const clearOpenRafs = () => {
    if (typeof cancelAnimationFrame === 'function') {
      if (openRaf1 !== null) cancelAnimationFrame(openRaf1);
      if (openRaf2 !== null) cancelAnimationFrame(openRaf2);
    }
    openRaf1 = null;
    openRaf2 = null;
  };

  const clearRemoveTimer = () => {
    if (removeTimer !== null) {
      clearTimeout(removeTimer);
      removeTimer = null;
    }
  };

  const finalizeRemove = () => {
    if (finalized) return;
    finalized = true;
    if (closeFallbackTimer !== null) {
      clearTimeout(closeFallbackTimer);
      closeFallbackTimer = null;
    }
    toastEl.removeEventListener('transitionend', onTransitionEnd);
    if (toastEl.parentNode) {
      toastEl.remove();
    }
  };

  const onTransitionEnd = (e) => {
    if (e.target !== toastEl || (e.propertyName !== 'opacity' && e.propertyName !== 'transform')) {
      return;
    }
    finalizeRemove();
  };

  const removeToast = () => {
    if (isRemoving) return;
    isRemoving = true;

    clearOpenRafs();
    clearRemoveTimer();
    closeBtn.removeEventListener('click', removeToast);
    toastEl.removeEventListener('mouseenter', onMouseEnter);
    toastEl.removeEventListener('mouseleave', onMouseLeave);

    if (useAnimation) {
      if (typeof gsapLib.killTweensOf === 'function') {
        gsapLib.killTweensOf(toastEl);
      }
      gsapLib.to(toastEl, {
        x: '100%',
        opacity: 0,
        scale: 0.9,
        duration: 0.3,
        ease: 'power2.in',
        onComplete: finalizeRemove
      });
      return;
    }

    toastEl.classList.remove('is-visible');
    if (reducedMotion) {
      finalizeRemove();
      return;
    }

    toastEl.addEventListener('transitionend', onTransitionEnd);
    closeFallbackTimer = setTimeout(finalizeRemove, _toastCloseFallbackMs);
  };

  const scheduleAutoClose = (ms) => {
    clearRemoveTimer();
    if (ms > 0 && !isRemoving) {
      removeTimer = setTimeout(removeToast, ms);
    }
  };

  const onMouseEnter = () => {
    clearRemoveTimer();
  };

  const onMouseLeave = () => {
    if (safeDuration > 0 && !isRemoving) {
      scheduleAutoClose(Math.max(500, Math.round(safeDuration / 2)));
    }
  };

  if (useAnimation) {
    if (typeof gsapLib.killTweensOf === 'function') {
      gsapLib.killTweensOf(toastEl);
    }
    gsapLib.fromTo(
      toastEl,
      { x: '100%', opacity: 0, scale: 0.9 },
      {
        x: 0,
        opacity: 1,
        scale: 1,
        duration: 0.4,
        ease: 'back.out(1.4)'
      }
    );
  } else if (reducedMotion || typeof requestAnimationFrame !== 'function') {
    toastEl.classList.add('is-visible');
  } else {
    openRaf1 = requestAnimationFrame(() => {
      openRaf1 = null;
      if (isRemoving) return;
      openRaf2 = requestAnimationFrame(() => {
        openRaf2 = null;
        if (!isRemoving) {
          toastEl.classList.add('is-visible');
        }
      });
    });
  }

  closeBtn.addEventListener('click', removeToast);
  if (safeDuration > 0) {
    toastEl.addEventListener('mouseenter', onMouseEnter);
    toastEl.addEventListener('mouseleave', onMouseLeave);
    scheduleAutoClose(safeDuration);
  }

  return {
    element: toastEl,
    close: removeToast
  };
}

if (typeof window !== 'undefined') {
  window.toast = toast;
}

/**
 * Inicializador de disparadores de toast vía HTML (`.toast-trigger`).
 *
 * @function toastTrigger
 * @description Permite disparar notificaciones `toast()` desde botones HTML `.toast-trigger` con atributos `data-message`, `data-type` y `data-duration`.
 *
 * @returns {{ destroy: Function }|null}
 */
export function toastTrigger() {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }

  if (window.__fmeToastTriggerBound) {
    return _toastActiveController;
  }
  window.__fmeToastTriggerBound = true;

  const onDocumentClick = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;
    const trigger = target.closest('.toast-trigger');
    if (!trigger) return;

    const message = trigger.dataset?.message ?? trigger.getAttribute('data-message');
    if (!message) return;

    const type = trigger.dataset?.type ?? trigger.getAttribute('data-type') ?? 'info';
    const rawDuration = trigger.getAttribute('data-duration');
    const parsedDuration = rawDuration !== null && rawDuration !== '' ? Number.parseInt(rawDuration, 10) : 3000;
    const duration = Number.isFinite(parsedDuration) && parsedDuration >= 0 ? parsedDuration : 3000;
    const animated = trigger.classList.contains('animated');

    toast(message, type, duration, animated);
  };

  document.addEventListener('click', onDocumentClick);

  const destroy = () => {
    document.removeEventListener('click', onDocumentClick);
    delete window.__fmeToastTriggerBound;
    if (_toastActiveController === controller) {
      _toastActiveController = null;
    }
  };

  const controller = { destroy };
  _toastActiveController = controller;
  return controller;
}
