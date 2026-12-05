/**
 * Sistema de notificaciones desde parámetros URL.
 * Incluye animaciones GSAP automáticas si está disponible.
 *
 * @function notification
 * @async
 * @description Muestra notificaciones basadas en parámetros de la URL (`error`, `success`, `warning`, `danger`), preservando el resto de query params y `#hash` al cerrarse.
 *
 * @param {string} [optionalClass=''] - Clases CSS adicionales para personalizar el contenedor visual
 *
 * @example
 * // URL
 * http://tudominio.com?success=Operación%20exitosa
 * http://tudominio.com?error=Error%20en%20la%20operación
 *
 * @css #divNotification - Contenedor fijo superior (capa controlada con `--notification-z`)
 * @css #containerNotification - Caja de notificación con clase semántica de estado
 * @css #closeNotification - Botón de cierre accesible
 * @requires aaSvgStore - Función `svg()` para cargar el icono `xmark` bajo demanda
 * @requires lang - Traducción opcional de `close_notification` vía `t()`
 * @requires gsap - GreenSock Animation Platform (opcional)
 *
 * @returns {Promise<{ element: HTMLElement, close: Function }|null>}
 */

const _notifAutoCloseMs = 8000;
const _notifMaxLength = 500;
const _notifParamMap = [
  { param: 'error', bgClass: 'back-danger', role: 'alert' },
  { param: 'success', bgClass: 'back-success', role: 'status' },
  { param: 'warning', bgClass: 'back-caution', role: 'status' },
  { param: 'danger', bgClass: 'back-danger', role: 'alert' }
];

let _notifActiveController = null;
let _notifInFlight = false;
let _notifReducedMotionMql = null;

function _notifGetGsap() {
  if (typeof window !== 'undefined' && typeof window.gsap !== 'undefined') {
    return window.gsap;
  }
  if (typeof gsap !== 'undefined') {
    return gsap;
  }
  return null;
}

function _notifPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_notifReducedMotionMql) {
    _notifReducedMotionMql = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return Boolean(_notifReducedMotionMql && _notifReducedMotionMql.matches);
}

function _notifTranslate(key, fallback) {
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

function _notifGetSvgLoader() {
  if (typeof svg === 'function') {
    return svg;
  }
  if (typeof window !== 'undefined' && typeof window.svg === 'function') {
    return window.svg;
  }
  return null;
}

function _notifParseOptionalClasses(optionalClass) {
  const safeClasses = [];
  const textClasses = [];
  if (typeof optionalClass !== 'string' || optionalClass.trim() === '') {
    return { safeClasses: '', textClasses: '' };
  }

  const tokens = optionalClass.trim().split(/\s+/);
  for (let i = 0; i < tokens.length; i++) {
    const cls = tokens[i];
    if (!cls || !/^[a-zA-Z0-9_-]+$/.test(cls)) continue;
    safeClasses.push(cls);
    if (
      cls.startsWith('text') ||
      cls.startsWith('color') ||
      cls.startsWith('bold') ||
      cls.startsWith('x')
    ) {
      textClasses.push(cls);
    }
  }

  return {
    safeClasses: safeClasses.join(' '),
    textClasses: textClasses.join(' ')
  };
}

function _notifFindActiveEntry() {
  const params = new URLSearchParams(window.location.search || '');
  for (let i = 0; i < _notifParamMap.length; i++) {
    const entry = _notifParamMap[i];
    const val = params.get(entry.param);
    if (typeof val === 'string' && val.length > 0) {
      return { value: val, bgClass: entry.bgClass, role: entry.role };
    }
  }
  return null;
}

function _notifBuildCleanUrl() {
  const params = new URLSearchParams(window.location.search || '');
  for (let i = 0; i < _notifParamMap.length; i++) {
    params.delete(_notifParamMap[i].param);
  }
  const remaining = params.toString();
  const hash = window.location.hash || '';
  return `${window.location.pathname || '/'}${remaining ? `?${remaining}` : ''}${hash}`;
}

export async function notification(optionalClass = '') {
  if (typeof window === 'undefined' || typeof document === 'undefined' || !document.body) {
    return null;
  }

  if (_notifInFlight || document.getElementById('divNotification')) {
    return _notifActiveController;
  }

  const activeEntry = _notifFindActiveEntry();
  if (!activeEntry) {
    return null;
  }

  _notifInFlight = true;
  let closeIconMarkup = '';
  try {
    const svgLoader = _notifGetSvgLoader();
    if (svgLoader) {
      try {
        const loaded = await svgLoader('xmark');
        if (typeof loaded === 'string' && loaded.includes('<svg') && !loaded.includes('svg-error-icon')) {
          closeIconMarkup = loaded;
        }
      } catch (_) {
        closeIconMarkup = '';
      }
    }
  } finally {
    _notifInFlight = false;
  }

  if (document.getElementById('divNotification')) {
    return _notifActiveController;
  }

  const { safeClasses, textClasses } = _notifParseOptionalClasses(optionalClass);

  const divNotification = document.createElement('div');
  divNotification.id = 'divNotification';
  divNotification.className = 'container-xl fixed text-protected pl20 pr20 flex-row gap10 top-center toppx40';
  divNotification.setAttribute('role', activeEntry.role);
  divNotification.setAttribute('aria-live', activeEntry.role === 'alert' ? 'assertive' : 'polite');

  const containerNotification = document.createElement('div');
  containerNotification.id = 'containerNotification';
  containerNotification.className = `${activeEntry.bgClass} p15 pl25 pr45 br15${safeClasses ? ` ${safeClasses}` : ''}`;

  const closeNotification = document.createElement('button');
  closeNotification.type = 'button';
  closeNotification.id = 'closeNotification';
  closeNotification.className = 'absolute top right mt16 mr10 br50 pointer x18 bold200 wpx22 hpx22 ar-square flex-row center-center textw';
  closeNotification.setAttribute('aria-label', _notifTranslate('close_notification', 'Cerrar notificación'));
  if (closeIconMarkup) {
    closeNotification.innerHTML = closeIconMarkup;
    const svgEl = closeNotification.querySelector('svg');
    if (svgEl) {
      svgEl.setAttribute('aria-hidden', 'true');
    }
  } else {
    closeNotification.textContent = '✕';
  }

  const notificationMsg = document.createElement('div');
  notificationMsg.id = 'notificationMsg';
  if (textClasses) {
    notificationMsg.className = textClasses;
  }
  notificationMsg.textContent = activeEntry.value.slice(0, _notifMaxLength);

  containerNotification.appendChild(closeNotification);
  containerNotification.appendChild(notificationMsg);
  divNotification.appendChild(containerNotification);
  document.body.appendChild(divNotification);

  const gsapLib = _notifGetGsap();
  const useAnimation = Boolean(gsapLib) && !_notifPrefersReducedMotion();

  if (useAnimation) {
    if (typeof gsapLib.killTweensOf === 'function') {
      gsapLib.killTweensOf(divNotification);
    }
    gsapLib.fromTo(
      divNotification,
      { y: -50, opacity: 0 },
      { y: 0, opacity: 1, duration: 0.5, ease: 'power3.out' }
    );
  }

  let isClosing = false;
  let autoCloseTimer = null;

  const cleanup = () => {
    if (autoCloseTimer !== null) {
      clearTimeout(autoCloseTimer);
      autoCloseTimer = null;
    }
    closeNotification.removeEventListener('click', onCloseClick);
    if (divNotification.parentNode) {
      divNotification.remove();
    }
    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState({}, '', _notifBuildCleanUrl());
    }
    if (_notifActiveController === controller) {
      _notifActiveController = null;
    }
  };

  function closeAndCleanUrl() {
    if (isClosing) return;
    isClosing = true;

    if (autoCloseTimer !== null) {
      clearTimeout(autoCloseTimer);
      autoCloseTimer = null;
    }

    const currentGsap = _notifGetGsap();
    if (currentGsap && !_notifPrefersReducedMotion()) {
      if (typeof currentGsap.killTweensOf === 'function') {
        currentGsap.killTweensOf(divNotification);
      }
      currentGsap.to(divNotification, {
        y: -30,
        opacity: 0,
        duration: 0.3,
        ease: 'power2.in',
        onComplete: cleanup
      });
    } else {
      cleanup();
    }
  }

  function onCloseClick() {
    closeAndCleanUrl();
  }

  closeNotification.addEventListener('click', onCloseClick);
  autoCloseTimer = setTimeout(closeAndCleanUrl, _notifAutoCloseMs);

  const controller = {
    element: divNotification,
    close: closeAndCleanUrl
  };

  _notifActiveController = controller;
  return controller;
}
