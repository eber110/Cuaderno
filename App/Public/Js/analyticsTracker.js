/**
 * @module analyticsTracker
 * @function analyticsTracker
 * @description Inicializa el rastreo orgánico de visitas a perfiles (`/op/track-view`) y clics en enlaces
 *              (`/op/track-click`) aplicando defensas anti-bot del lado cliente: descarta navegadores automatizados
 *              (`navigator.webdriver`), difiere el registro de visita 2 segundos o hasta interacción humana real
 *              (`scroll`, `pointerdown`, `touchstart`, `keydown`), ignora clics sintéticos (`e.isTrusted === false`)
 *              y bloquea enlaces trampa honeypot (`.hp-trap-link` / `data-trap="true"`).
 *
 * @note No registra visitas cuando la ruta comienza por `/panel/` ni cuando la pestaña está oculta (`document.hidden`).
 *       Usa `navigator.sendBeacon` con respaldo `fetch(..., { keepalive: true })`.
 * @note Solo necesitas agregar la clase `.track-link-click` y `data-link-id` a tus enlaces; el rastreo de visita
 *       al perfil funciona de manera automática sin clases extra si existe `[data-profile-user]` o ruta pública válida.
 *
 * @example
 * // @title Enlace rastreable orgánico con identificador
 * // @desc Registra automáticamente el clic humano verificado hacia `/op/track-click`.
 * <a href="https://mi-sitio.com" class="theme-button track-link-click" data-user="eber" data-link-id="btn_0">
 *   Visitar tienda
 * </a>
 *
 * @example
 * // @title Enlace trampa (honeypot) invisible para bots
 * // @desc Cancela la navegación y omite estadísticas si un crawler hace clic sobre `.hp-trap-link`.
 * <a href="/trap" class="track-link-click hp-trap-link" data-trap="true" aria-hidden="true" tabindex="-1">
 *   Bot trap
 * </a>
 *
 * @example
 * // @title Invocación manual o alias de compatibilidad
 * // @desc Expone trackClick() como alias heredado si se agregan enlaces dinámicamente.
 * import { analyticsTracker, trackClick } from './analyticsTracker.js';
 * analyticsTracker();
 * trackClick();
 *
 * @css .track-link-click - Marca cualquier enlace o botón rastreable por delegación global de clics
 * @css .hp-trap-link - Identifica enlaces trampa honeypot cuyo evento `click` es cancelado sin enviarse al servidor
 * @css .back-card-container - Contenedor usado como respaldo junto con `[data-profile-user]` para resolver el perfil
 *
 * @attribute data-profile-user - Usuario propietario del perfil visitado (opcional si se resuelve desde la URL pública)
 * @attribute data-user - Usuario asociado al enlace rastreado (opcional si hereda el perfil actual)
 * @attribute data-link-id - Identificador único del enlace o botón enviado en `/op/track-click` (requerido para medir clics)
 * @attribute data-trap - Si vale `'true'`, marca el elemento como honeypot anti-bots (opcional)
 *
 * @method trackClick() - Alias heredado exportado para inicializar el listener delegado de clics en enlaces
 *
 * @event visibilitychange - Escuchado en `document` para disparar la visita pendiente cuando la pestaña pasa a primer plano
 *
 * @returns {void}
 */
export function analyticsTracker() {
  // Evitar navegadores headless/automatizados evidentes
  if (navigator.webdriver) {
    return;
  }

  initProfileViewTracker();
  initLinkClickTracker();
}

/**
 * Alias de compatibilidad hacia atrás por si algún script antiguo invoca trackClick.
 */
export function trackClick() {
  initLinkClickTracker();
}

/**
 * Resuelve el usuario del perfil actual en base al DOM o a la URL.
 * 
 * @returns {string} Nombre de usuario limpio o cadena vacía.
 */
function resolveProfileUser() {
  const container = document.querySelector('[data-profile-user], .track-link-click[data-user], .back-card-container');
  
  const reservedPaths = [
    'panel', 'ingresar', 'registrar', 'recuperar', 'salir',
    'suscripcion', 'planes', 'lemon-squeezy', 'proxy', 'op',
    'robots.txt', 'sitemap.xml', 'llms.txt', 'uploads', 'app', 'cache'
  ];

  const pathSegments = window.location.pathname.split('/').filter(Boolean);
  let urlUser = '';

  if (pathSegments[0] === 'panel' && pathSegments[1]) {
    urlUser = pathSegments[1];
  } else if (pathSegments[0] && !reservedPaths.includes(pathSegments[0].toLowerCase())) {
    urlUser = pathSegments[0];
  }

  const targetUser = container?.dataset.profileUser ||
                     container?.dataset.user ||
                     urlUser || '';

  const clean = targetUser.trim().toLowerCase();
  return reservedPaths.includes(clean) ? '' : clean;
}

/**
 * Rastrea la visita al perfil únicamente tras confirmar interacción o permanencia humana.
 */
function initProfileViewTracker() {
  const user = resolveProfileUser();
  if (!user) return;

  // No registrar visitas si se navega dentro del panel de administración
  if (window.location.pathname.startsWith('/panel/')) {
    return;
  }

  let viewSent = false;
  let timerId = null;

  const sendView = () => {
    if (viewSent) return;
    if (document.hidden) return; // Esperar a que la pestaña esté visible para confirmar presencia humana

    viewSent = true;

    if (timerId) {
      clearTimeout(timerId);
      timerId = null;
    }

    // Limpiar listeners de interacción tras el primer disparo
    window.removeEventListener('scroll', sendView);
    window.removeEventListener('pointerdown', sendView);
    window.removeEventListener('touchstart', sendView);
    window.removeEventListener('keydown', sendView);

    const payload = JSON.stringify({
      user: user,
      referrer: document.referrer || ''
    });

    if (navigator.sendBeacon) {
      navigator.sendBeacon('/op/track-view', payload);
    } else {
      fetch('/op/track-view', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: payload,
        keepalive: true
      }).catch(function() {});
    }
  };

  // 1. Envío si el usuario permanece más de 2 segundos en el perfil
  timerId = setTimeout(sendView, 2000);

  // 2. Envío anticipado si el usuario interactúa activamente (scroll, toque, clic, teclado)
  window.addEventListener('scroll', sendView, { once: true, passive: true });
  window.addEventListener('pointerdown', sendView, { once: true, passive: true });
  window.addEventListener('touchstart', sendView, { once: true, passive: true });
  window.addEventListener('keydown', sendView, { once: true, passive: true });

  // 3. Manejo de cambio de visibilidad de la pestaña
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden && !viewSent) {
      sendView();
    }
  });
}

/**
 * Rastrea los clics en enlaces con validación anti-bot.
 */
function initLinkClickTracker() {
  if (window.__cuaderno_click_tracker_initialized) return;
  window.__cuaderno_click_tracker_initialized = true;

  document.addEventListener('click', function(e) {
    // 1. Descartar eventos artificiales no originados físicamente por un humano
    if (e.isTrusted === false) {
      return;
    }

    const link = e.target.closest('.track-link-click');
    if (!link) return;

    // 2. Comprobación de enlace trampa honeypot
    const isTrap = link.classList.contains('hp-trap-link') || link.dataset.trap === 'true';
    if (isTrap) {
      e.preventDefault();
      return;
    }

    const user = link.dataset.user || resolveProfileUser();
    const linkId = link.dataset.linkId;

    if (user && linkId) {
      const payload = JSON.stringify({
        user: user,
        linkId: linkId,
        isTrusted: true
      });

      if (navigator.sendBeacon) {
        navigator.sendBeacon('/op/track-click', payload);
      } else {
        fetch('/op/track-click', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: payload,
          keepalive: true
        }).catch(function() {});
      }
    }
  });
}
