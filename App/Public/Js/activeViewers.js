/**
 * @module activeViewers
 * @function activeViewers
 * @description Envía señales periódicas de presencia (*heartbeat* cada 45 segundos vía `POST /op/active-viewers`)
 *              para el perfil visualizado en la página actual y actualiza en tiempo real los badges de visitantes
 *              concurrentes exclusivos de ese perfil (métrica aislada por usuario, nunca global del sitio).
 *
 *              Resuelve automáticamente el usuario objetivo desde `data-profile-user`, `data-user` o el primer
 *              segmento no reservado de la URL, guarda un token aislado por perfil en `localStorage` (`viewer_session_token_<user>`)
 *              y pausa las peticiones cuando la pestaña pasa a segundo plano (`visibilitychange`).
 *
 * @note Se activa automáticamente si existe un badge `.active-viewers-badge` / `#active-viewers-badge` o un
 *       contenedor `[data-profile-user]`, `.track-link-click[data-user]` o `.back-card-container` en el DOM;
 *       el primer envío usa `requestIdleCallback` (o espera `2000 ms`) para no competir con el LCP inicial.
 * @note Cuando el conteo devuelto es `0` añade automáticamente la clase `.hidden` al badge; cuando es `> 0`
 *       muestra `"1 en línea"` o `"<N> en línea"` en `.active-viewers-text`.
 *
 * @example
 * // @title Badge de visitantes en línea en un perfil público
 * // @desc Estructura estándar detectada automáticamente para mostrar el conteo en vivo del perfil indicado.
 * <div id="active-viewers-badge" class="active-viewers-badge hidden" data-profile-user="eber">
 *   <span class="active-viewers-count" id="active-viewers-count">0</span>
 *   <span class="active-viewers-text" id="active-viewers-text">0 en línea</span>
 * </div>
 *
 * @example
 * // @title Contenedor padre con respaldo por URL o data-user
 * // @desc Si hay múltiples widgets o enlaces rastreados, el módulo resuelve el perfil desde `.back-card-container`.
 * <section class="back-card-container" data-user="estudio">
 *   <div class="active-viewers-badge" data-user="estudio">
 *     <strong class="active-viewers-count">1</strong>
 *     <span class="active-viewers-text">1 en línea</span>
 *   </div>
 * </section>
 *
 * @example
 * // @title Activación diferida en jsConfig.json
 * // @desc No requiere parámetros ni llamadas manuales; basta incluirlo en defer dentro de jsConfig.json.
 * import { activeViewers } from './activeViewers.js';
 * activeViewers();
 *
 * @css .active-viewers-badge - Contenedor del indicador de presencia que muestra u oculta el módulo con `.hidden`
 * @css .active-viewers-count - Elemento interno donde se inyecta el número entero de visitantes activos
 * @css .active-viewers-text - Etiqueta textual actualizada a `"1 en línea"` o `"N en línea"`
 * @css .back-card-container - Contenedor alternativo del perfil usado como respaldo para resolver `data-profile-user`
 *
 * @attribute data-profile-user - Nombre de usuario del perfil propietario del conteo de visitantes (opcional si se infiere por URL)
 * @attribute data-user - Atributo alternativo equivalente a `data-profile-user` (opcional)
 *
 * @event visibilitychange - Escuchado en `document` para pausar el intervalo de 45s en segundo plano y reanudarlo al volver
 *
 * @returns {void}
 */
export function activeViewers() {
  const badgeEls = document.querySelectorAll('.active-viewers-badge, #active-viewers-badge');
  const container = document.querySelector('[data-profile-user], .track-link-click[data-user], .back-card-container');
  if (badgeEls.length === 0 && !container) return;

  // Rutas reservadas del sistema que no corresponden a ningún perfil de usuario
  const reservedPaths = [
    'panel', 'ingresar', 'registrar', 'recuperar', 'salir', 
    'suscripcion', 'planes', 'lemon-squeezy', 'proxy', 'op', 
    'robots.txt', 'sitemap.xml', 'llms.txt'
  ];

  const pathSegments = window.location.pathname.split('/').filter(Boolean);
  let urlUser = '';

  if (pathSegments[0] === 'panel' && pathSegments[1]) {
    urlUser = pathSegments[1];
  } else if (pathSegments[0] && !reservedPaths.includes(pathSegments[0].toLowerCase())) {
    urlUser = pathSegments[0];
  }

  // Determinar el perfil objetivo (targetUser) con prioridad en los atributos de datos
  let targetUser = '';
  for (const badge of badgeEls) {
    const candidate = badge.dataset.profileUser || badge.dataset.user;
    if (candidate) {
      targetUser = candidate;
      break;
    }
  }

  if (!targetUser) {
    targetUser = container?.dataset.profileUser || 
                 container?.dataset.user || 
                 urlUser || '';
  }

  targetUser = targetUser.trim().toLowerCase();

  // Si no se identifica un perfil de usuario válido o es una ruta reservada, no ejecutar
  if (!targetUser || reservedPaths.includes(targetUser)) return;

  // Token de sesión aislado y específico por perfil en localStorage
  const tokenKey = 'viewer_session_token_' + targetUser;
  let activeToken = localStorage.getItem(tokenKey);
  if (!activeToken) {
    activeToken = 'vt_' + targetUser + '_' + Math.random().toString(36).substring(2, 11) + Date.now().toString(36);
    localStorage.setItem(tokenKey, activeToken);
  }

  let intervalId = null;

  /**
   * Envía el latido de presencia para el perfil del usuario actual.
   * La respuesta contiene únicamente la cantidad de visitantes activos en este perfil.
   */
  async function sendHeartbeat() {
    try {
      const response = await fetch('/op/active-viewers', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ user: targetUser, token: activeToken })
      });

      if (!response.ok) return;
      const data = await response.json();

      if (data && data.success) {
        if (data.token) {
          activeToken = data.token;
          localStorage.setItem(tokenKey, activeToken);
        }

        const count = (typeof data.count === 'number') ? data.count : 0;
        updateBadgeUI(count);
      }
    } catch (e) {}
  }

  /**
   * Actualiza la interfaz de los badges de usuarios en línea vinculados a este perfil.
   * 
   * @param {number} count Cantidad de usuarios en línea viendo este perfil específico.
   */
  function updateBadgeUI(count) {
    const badges = document.querySelectorAll('.active-viewers-badge, #active-viewers-badge');
    const countEls = document.querySelectorAll('.active-viewers-count, #active-viewers-count');
    const textEls = document.querySelectorAll('.active-viewers-text, #active-viewers-text');

    badges.forEach(badge => {
      const badgeUser = (badge.dataset.profileUser || badge.dataset.user || '').toLowerCase();
      if (badgeUser && badgeUser !== targetUser) return;

      if (count <= 0) {
        badge.classList.add('hidden');
      } else {
        badge.classList.remove('hidden');
      }
    });

    if (count > 0) {
      countEls.forEach(el => {
        const parentBadge = el.closest('.active-viewers-badge, #active-viewers-badge');
        const badgeUser = (parentBadge?.dataset.profileUser || parentBadge?.dataset.user || '').toLowerCase();
        if (badgeUser && badgeUser !== targetUser) return;
        el.textContent = count;
      });

      textEls.forEach(el => {
        const parentBadge = el.closest('.active-viewers-badge, #active-viewers-badge');
        const badgeUser = (parentBadge?.dataset.profileUser || parentBadge?.dataset.user || '').toLowerCase();
        if (badgeUser && badgeUser !== targetUser) return;
        el.textContent = count === 1 ? '1 en línea' : `${count} en línea`;
      });
    }
  }

  const HEARTBEAT_INTERVAL_MS = 45000;

  // Iniciar timer recurrente solo después de ejecutar el primer heartbeat
  const startInterval = () => {
    if (!intervalId) {
      intervalId = setInterval(sendHeartbeat, HEARTBEAT_INTERVAL_MS);
    }
  };

  // Primer envío diferido para no competir con la carga crítica inicial (FCP/LCP)
  if ('requestIdleCallback' in window) {
    requestIdleCallback(() => {
      sendHeartbeat();
      startInterval();
    }, { timeout: 3000 });
  } else {
    setTimeout(() => {
      sendHeartbeat();
      startInterval();
    }, 2000);
  }

  // Pausar/Reanudar cuando la pestaña cambia de visibilidad para optimizar recursos del cliente y servidor
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      if (intervalId) {
        clearInterval(intervalId);
        intervalId = null;
      }
    } else {
      sendHeartbeat();
      if (!intervalId) {
        intervalId = setInterval(sendHeartbeat, HEARTBEAT_INTERVAL_MS);
      }
    }
  });
}
