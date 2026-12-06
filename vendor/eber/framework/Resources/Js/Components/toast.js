/**
 * @function toastTrigger
 * @scope hybrid
 * @description Sistema de notificaciones flotantes *toast* con doble modo de uso: declarativo en HTML mediante disparadores `.toast-trigger` y programático desde JavaScript con `toast(message, type, duration, animated)` (expuesto también como `window.toast`).
 *
 * Crea automáticamente el contenedor `#toast-container` en `document.body`, apila múltiples notificaciones con accesibilidad (`role="status"`, `aria-live="polite"`), pausa el temporizador al pasar el cursor (`mouseenter` / `mouseleave`), carga iconos SVG desde `aaSvgStore` (`check`, `xmark`, `triangle-exclamation-fill`, `info` con fallback Unicode) y soporta animación GSAP opcional.
 *
 * Sus estilos base en `Resources/Css/moduleJsStyle.css` están envueltos en `:where(#toast-container)` y `:where(.toast*)` usando variables `--toast-bottom`, `--toast-right` y `--toast-z`, permitiendo sobrescribir posición y aspecto sin `!important`.
 *
 * @note Define `duration = 0` (o `data-duration="0"`) para crear un toast persistente que solo se cierra cuando el usuario pulsa el botón `.toast-close` o llamas a `controller.close()`.
 * @note Si pasas el cursor sobre un toast temporal, el temporizador se pausa; al retirar el cursor, reanuda con al menos `500 ms` (o la mitad de `duration`).
 * @note Respeta `prefers-reduced-motion: reduce` desactivando animaciones GSAP y transiciones CSS.
 *
 * @param {string} message - Texto visible del toast cuando se invoca `toast()` por JavaScript (insertado con `textContent`, seguro contra XSS).
 * @param {string} [type='info'] - Variante semántica de color e icono: `'success'`, `'error'`, `'warning'` o `'info'` (valores desconocidos caen a `'info'`).
 * @param {number} [duration=3000] - Tiempo en milisegundos antes de cerrarse automáticamente. Usa `0` para hacerlo persistente hasta cierre manual.
 * @param {boolean} [animated=false] - Si es `true` y GSAP está cargado, anima la entrada/salida con `back.out(1.4)` / `power2.in`; de lo contrario usa transición CSS `.is-visible`.
 *
 * @attribute data-message="Texto" - (Requerido en `.toast-trigger`) Mensaje mostrado al pulsar el elemento disparador HTML.
 * @attribute data-type="success|error|warning|info" - (Opcional, defecto: "info") Variante visual aplicada al toast disparado desde HTML.
 * @attribute data-duration="3000" - (Opcional, defecto: "3000") Duración en milisegundos; usa `"0"` en disparadores HTML para toasts persistentes.
 *
 * @css #toast-container - Contenedor fijo en esquina inferior derecha (`--toast-bottom`, `--toast-right`, `--toast-z`) donde se apilan las tarjetas.
 * @css .toast - Tarjeta individual de notificación (`role="status"`, estado activo `.is-visible`).
 * @css .toast-success / .toast-error / .toast-warning / .toast-info - Clases semánticas añadidas automáticamente según el tipo de notificación.
 * @css .toast-icon - Contenedor del icono izquierdo (SVG cargado por `aaSvgStore` o símbolo de respaldo).
 * @css .toast-message - Contenedor textual flexible del mensaje.
 * @css .toast-close - Botón `<button type="button">` derecho para cerrar manualmente el toast.
 * @css .toast-trigger - Clase activadora por delegación de clic en botones o enlaces HTML para disparar toasts sin escribir JS.
 * @css .toast-trigger.animated - Activa la animación GSAP al pulsar el disparador `.toast-trigger`.
 *
 * @cssvar --toast-bottom - (Defecto: 20px) Separación inferior de `#toast-container`.
 * @cssvar --toast-right - (Defecto: 20px) Separación derecha de `#toast-container`.
 * @cssvar --toast-z - (Defecto: 999999) Capa `z-index` de la pila de toasts.
 *
 * @method toast(message, type, duration, animated) - Muestra un toast programático y devuelve `{ element, close }` (disponible como `window.toast`).
 * @method toastTrigger() - Activa la delegación de clic para todos los `.toast-trigger` actuales y futuros; devuelve `{ destroy }`.
 * @method instance.close() - Cierra manualmente un toast creado con `toast()` antes de expirar su duración.
 *
 * @requires aaSvgStore - Carga opcional bajo demanda de los iconos `check`, `xmark`, `triangle-exclamation-fill` e `info` vía `svg()` (usa glifos Unicode si falla).
 * @requires lang - Traducción opcional de `close_notification` vía `t()` para el `aria-label` del botón cerrar.
 * @requires gsap - GreenSock Animation Platform (opcional; usado solo cuando `animated: true` o `.animated`).
 *
 * @example
 * <!-- Disparadores declarativos multi-variante incluyendo toast persistente (duration="0") -->
 * <!-- @desc Dispara los cuatro tipos de toast y un aviso persistente sin escribir JavaScript inline. -->
 * <div class="flex-row gap10 wrap">
 *   <button type="button" class="toast-trigger animated p10 br8 back-success textw" data-message="Cambios guardados" data-type="success" data-duration="3000">
 *     Éxito
 *   </button>
 *   <button type="button" class="toast-trigger p10 br8 back-caution" data-message="Quedan pocos registros disponibles" data-type="warning" data-duration="4500">
 *     Advertencia
 *   </button>
 *   <button type="button" class="toast-trigger p10 br8 back-danger textw" data-message="No se pudo conectar con la API" data-type="error" data-duration="5000">
 *     Error
 *   </button>
 *   <button type="button" class="toast-trigger p10 br8 back1 border1" data-message="Actualización disponible. Cierra manualmente cuando estés listo." data-type="info" data-duration="0">
 *     Info persistente
 *   </button>
 * </div>
 *
 * @example
 * // Uso programático en peticiones httpRequest() y cierre manual de toast persistente
 * // @desc Muestra un aviso persistente de carga, ejecuta la petición y lo cierra al recibir respuesta.
 * const loadingToast = window.toast('Sincronizando catálogo...', 'info', 0, true);
 * try {
 *   await httpRequest('/api/sync', { method: 'POST' });
 *   loadingToast?.close();
 *   window.toast('Catálogo sincronizado correctamente', 'success', 3500, true);
 * } catch (err) {
 *   loadingToast?.close();
 *   window.toast(err.message || 'Error al sincronizar', 'error', 5000, true);
 * }
 *
 * @example
 * // Personalizar posición de #toast-container con variables CSS
 * // @desc Eleva los toasts sobre una barra inferior móvil usando --toast-bottom sin !important.
 * @media (max-width: 576px) {
 *   :root {
 *     --toast-bottom: 72px;
 *     --toast-right: 12px;
 *   }
 * }
 *
 * @returns {{ close: Function, element: HTMLElement }|null} Instancia de toast en `toast()` o `{ destroy }` en `toastTrigger()`.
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

function _toastParseBool(value, fallback = false) {
  if (value === undefined || value === null || value === '') return fallback;
  if (typeof value === 'boolean') return value;
  if (typeof value === 'number') return value !== 0;
  const norm = String(value).trim().toLowerCase();
  if (norm === 'false' || norm === '0' || norm === 'no' || norm === 'off') return false;
  if (norm === 'true' || norm === '1' || norm === 'yes' || norm === 'on') return true;
  return fallback;
}

export function toast(message, type = 'info', duration = 3000, animated = false) {
  if (typeof window === 'undefined' || typeof document === 'undefined' || !document.body) {
    return null;
  }

  const gsapLib = _toastGetGsap();
  const reducedMotion = _toastPrefersReducedMotion();
  const useAnimation = Boolean(gsapLib) && _toastParseBool(animated, false) && !reducedMotion;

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
