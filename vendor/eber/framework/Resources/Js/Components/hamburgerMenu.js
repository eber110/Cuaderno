/**
 * Menú hamburguesa para navegación móvil.
 * Incluye animaciones GSAP opcionales con clase `animated`, overlay en `:where(.hamburger-overlay)`
 * y soporte de delegación global para contenido dinámico.
 *
 * @function hamburgerMenu
 * @description Implementa un menú de navegación móvil que se activa mediante
 *              cualquier elemento con la clase .hamburger-toggle (button, div, span, p, a, etc.).
 *              El activador funciona mediante clases CSS y atributos opcionales
 *              (data-target, data-menu, aria-controls, href o proximidad DOM).
 *              Incluye animaciones GSAP opcionales, cierre con overlay o Escape, bloqueo de scroll
 *              del body con conteo de referencia y sincronización de todos los activadores asociados.
 *
 * @example
 * // HTML - Activador como botón
 * <button class="hamburger-toggle" aria-label="Menú">
 *   <span class="hamburger-line"></span>
 *   <span class="hamburger-line"></span>
 *   <span class="hamburger-line"></span>
 * </button>
 * <nav class="hamburger-menu hidden">
 *   <a href="#">Inicio</a>
 *   <a href="#">Servicios</a>
 *   <a href="#">Contacto</a>
 * </nav>
 *
 * @example
 * // HTML - Activador con data-target, overlay y botón de cierre
 * <div class="hamburger-toggle" data-target="#miMenu" aria-label="Abrir Menú">
 *   <span class="hamburger-line"></span>
 *   <span class="hamburger-line"></span>
 *   <span class="hamburger-line"></span>
 * </div>
 * <nav id="miMenu" class="hamburger-menu animated with-overlay hidden">
 *   <div class="hamburger-content">
 *     <button type="button" class="closed-hamburger" aria-label="Cerrar">✕</button>
 *     <a href="#">Enlace 1</a>
 *     <a href="#">Enlace 2</a>
 *   </div>
 * </nav>
 *
 * @css .hamburger-toggle - Elemento activador del menú hamburguesa (cualquier etiqueta)
 * @css .hamburger-toggle.active - Estado activo (menú abierto)
 * @css .hamburger-line - Líneas del ícono hamburguesa
 * @css .hamburger-menu - Contenedor del menú de navegación (`--hamburger-z`)
 * @css .hamburger-menu.with-overlay - Añade overlay de fondo (`.hamburger-overlay`)
 * @css .hamburger-menu.from-left - Menú desliza desde la izquierda
 * @css .hidden - Clase para ocultar el menú
 * @css .hamburger-menu.animated - Habilita animaciones GSAP de deslizamiento
 * @css .closed-hamburger - Elemento interno para cerrar el menú (cualquier etiqueta)
 *
 * @requires gsap - GreenSock Animation Platform (opcional)
 * @returns {{ open: Function, close: Function, closeAll: Function, refresh: Function, destroy: Function }|null}
 */

const _hmAnimConfig = {
  duration: 0.35,
  ease: 'power2.out'
};

let _hmActiveController = null;
let _hmReducedMotionMql = null;
let _hmPrevBodyOverflow = null;

const _hmOpenTimers = new WeakMap();
const _hmLockedMenus = new Set();

function _hmGetGsap() {
  if (typeof window !== 'undefined' && typeof window.gsap !== 'undefined') {
    return window.gsap;
  }
  if (typeof gsap !== 'undefined') {
    return gsap;
  }
  return null;
}

function _hmPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_hmReducedMotionMql) {
    _hmReducedMotionMql = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return Boolean(_hmReducedMotionMql && _hmReducedMotionMql.matches);
}

function _hmCancelOpenTimer(menu) {
  if (!menu) return;
  const timerId = _hmOpenTimers.get(menu);
  if (timerId !== undefined) {
    clearTimeout(timerId);
    _hmOpenTimers.delete(menu);
  }
}

function _hmAcquireScrollLock(menu) {
  if (typeof document === 'undefined' || !document.body || !menu) return;
  if (_hmLockedMenus.size === 0) {
    _hmPrevBodyOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
  }
  _hmLockedMenus.add(menu);
}

function _hmReleaseScrollLock(menu) {
  if (typeof document === 'undefined' || !document.body || !menu) return;
  _hmLockedMenus.delete(menu);
  for (const locked of Array.from(_hmLockedMenus)) {
    if (!locked.isConnected || locked.classList.contains('hidden')) {
      _hmLockedMenus.delete(locked);
    }
  }
  if (_hmLockedMenus.size === 0 && _hmPrevBodyOverflow !== null) {
    document.body.style.overflow = _hmPrevBodyOverflow;
    _hmPrevBodyOverflow = null;
  }
}

function _hmSafeQuerySelector(selector) {
  if (!selector || typeof selector !== 'string') return null;
  try {
    return document.querySelector(selector);
  } catch (_) {
    return null;
  }
}

export function hamburgerMenu() {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }
  if (window.__fmeHamburgerMenuBound) {
    return _hmActiveController;
  }
  window.__fmeHamburgerMenuBound = true;

  let destroyed = false;

  /**
   * Encuentra el menú correspondiente a un elemento activador.
   * @param {HTMLElement} toggle - Elemento activador
   * @returns {HTMLElement|null} - Elemento menú encontrado o null
   */
  function findMenuForToggle(toggle) {
    if (!toggle) return null;

    const targetSelector = toggle.getAttribute('data-target') || toggle.getAttribute('data-menu');
    if (targetSelector) {
      const targetEl = _hmSafeQuerySelector(targetSelector);
      if (targetEl) return targetEl;
    }

    const ariaControls = toggle.getAttribute('aria-controls');
    if (ariaControls) {
      const controlledEl = document.getElementById(ariaControls);
      if (controlledEl) return controlledEl;
    }

    const href = toggle.getAttribute('href');
    if (href && href.startsWith('#') && href.length > 1) {
      const hrefEl = _hmSafeQuerySelector(href);
      if (hrefEl) return hrefEl;
    }

    if (toggle.nextElementSibling && toggle.nextElementSibling.classList.contains('hamburger-menu')) {
      return toggle.nextElementSibling;
    }

    if (
      toggle.parentElement &&
      toggle.parentElement.nextElementSibling &&
      toggle.parentElement.nextElementSibling.classList.contains('hamburger-menu')
    ) {
      return toggle.parentElement.nextElementSibling;
    }

    const container = toggle.closest('header, nav, .header, .nav, .navbar, .nav-panel, [class*="nav"], body');
    if (container) {
      const menuInContainer = container.querySelector('.hamburger-menu');
      if (menuInContainer) return menuInContainer;
    }

    return document.querySelector('.hamburger-menu');
  }

  /**
   * Obtiene todos los activadores asociados a un menú específico.
   * @param {HTMLElement} menu - Menú de navegación
   * @returns {HTMLElement[]} - Lista de elementos activadores
   */
  function getTogglesForMenu(menu) {
    if (!menu) return [];
    const allToggles = Array.from(document.querySelectorAll('.hamburger-toggle'));
    const menuId = menu.id ? `#${menu.id}` : null;
    const result = [];

    allToggles.forEach((toggle) => {
      const target = toggle.getAttribute('data-target') || toggle.getAttribute('data-menu');
      const aria = toggle.getAttribute('aria-controls');
      const href = toggle.getAttribute('href');

      if (menuId && (target === menuId || aria === menu.id || href === menuId)) {
        result.push(toggle);
      } else if (findMenuForToggle(toggle) === menu) {
        result.push(toggle);
      }
    });

    return result;
  }

  function syncMenuToggles(menu, isOpen) {
    const relatedToggles = getTogglesForMenu(menu);
    relatedToggles.forEach((toggle) => {
      toggle.classList.toggle('active', isOpen);
      toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });
  }

  /**
   * Crea el overlay de fondo si el menú tiene la clase with-overlay.
   * @param {HTMLElement} menu - Menú que requiere overlay
   * @returns {HTMLElement|null} - Elemento overlay creado o null
   */
  function createOverlay(menu) {
    if (!menu || !menu.classList.contains('with-overlay')) return null;

    let overlay = menu.querySelector('.hamburger-overlay');
    if (!overlay) {
      overlay = document.createElement('div');
      overlay.className = 'hamburger-overlay';
      menu.insertBefore(overlay, menu.firstChild);
    }
    return overlay;
  }

  function prepareElements() {
    document.querySelectorAll('.hamburger-toggle').forEach((toggle) => {
      if (toggle.tagName !== 'BUTTON' && toggle.tagName !== 'A') {
        if (!toggle.hasAttribute('role')) {
          toggle.setAttribute('role', 'button');
        }
        if (!toggle.hasAttribute('tabindex')) {
          toggle.setAttribute('tabindex', '0');
        }
      }

      const menu = findMenuForToggle(toggle);
      if (menu) {
        const isOpen = !menu.classList.contains('hidden') && menu.dataset.menuClosing !== 'true';
        toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        toggle.classList.toggle('active', isOpen);
        createOverlay(menu);
      }
    });

    document.querySelectorAll('.hamburger-menu .closed-hamburger').forEach((closeEl) => {
      if (closeEl.tagName !== 'BUTTON' && closeEl.tagName !== 'A') {
        if (!closeEl.hasAttribute('role')) {
          closeEl.setAttribute('role', 'button');
        }
        if (!closeEl.hasAttribute('tabindex')) {
          closeEl.setAttribute('tabindex', '0');
        }
      }
    });
  }

  /**
   * Anima la apertura del menú usando GSAP o transiciones CSS.
   * @param {HTMLElement} menu - Menú a animar
   */
  function animateMenuOpen(menu) {
    if (!menu) return;
    _hmCancelOpenTimer(menu);

    const gsapInstance = _hmGetGsap();
    const isFromLeft = menu.classList.contains('from-left');
    const overlay = createOverlay(menu);

    if (gsapInstance) {
      gsapInstance.killTweensOf(menu);
      if (overlay) gsapInstance.killTweensOf(overlay);
    }

    delete menu.dataset.menuClosing;
    menu.dataset.menuOpening = 'true';
    menu.style.pointerEvents = 'none';
    menu.classList.remove('hidden');

    syncMenuToggles(menu, true);
    _hmAcquireScrollLock(menu);

    const enablePointerEvents = () => {
      _hmOpenTimers.delete(menu);
      if (destroyed) return;
      menu.dataset.menuOpening = 'false';
      menu.style.removeProperty('pointer-events');
    };

    const reducedMotion = _hmPrefersReducedMotion();
    const shouldAnimateGsap = Boolean(gsapInstance && menu.classList.contains('animated') && !reducedMotion);

    if (!shouldAnimateGsap) {
      if (gsapInstance) {
        gsapInstance.set(menu, { clearProps: 'x,visibility' });
        if (overlay) gsapInstance.set(overlay, { clearProps: 'opacity' });
      }
      if (overlay) {
        overlay.classList.add('is-open');
      }
      if (!gsapInstance && menu.classList.contains('animated') && !reducedMotion) {
        const timerId = setTimeout(enablePointerEvents, 350);
        _hmOpenTimers.set(menu, timerId);
      } else {
        enablePointerEvents();
      }
      return;
    }

    const translateFrom = isFromLeft ? '-100%' : '100%';

    gsapInstance.set(menu, {
      x: translateFrom,
      visibility: 'visible'
    });

    gsapInstance.to(menu, {
      x: 0,
      duration: _hmAnimConfig.duration,
      ease: _hmAnimConfig.ease,
      onComplete: () => {
        gsapInstance.set(menu, { clearProps: 'x,visibility' });
        enablePointerEvents();
      }
    });

    if (overlay) {
      overlay.classList.remove('is-open');
      gsapInstance.fromTo(
        overlay,
        { opacity: 0 },
        {
          opacity: 1,
          duration: _hmAnimConfig.duration,
          onComplete: () => {
            overlay.classList.add('is-open');
            gsapInstance.set(overlay, { clearProps: 'opacity' });
          }
        }
      );
    }
  }

  /**
   * Anima el cierre del menú usando GSAP o cierre inmediato.
   * @param {HTMLElement} menu - Menú a animar
   * @param {boolean} [immediate=false] - Si true cierra sin animación
   */
  function animateMenuClose(menu, immediate = false) {
    if (!menu) return;
    _hmCancelOpenTimer(menu);

    const gsapInstance = _hmGetGsap();
    const isFromLeft = menu.classList.contains('from-left');
    const overlay = menu.querySelector('.hamburger-overlay');
    const shouldAnimateGsap = Boolean(
      !immediate &&
      gsapInstance &&
      menu.classList.contains('animated') &&
      !_hmPrefersReducedMotion()
    );

    if (shouldAnimateGsap && menu.dataset.menuClosing === 'true') {
      return;
    }

    if (gsapInstance) {
      gsapInstance.killTweensOf(menu);
      if (overlay) gsapInstance.killTweensOf(overlay);
    }

    menu.dataset.menuOpening = 'false';
    syncMenuToggles(menu, false);

    if (!shouldAnimateGsap) {
      delete menu.dataset.menuClosing;
      menu.style.removeProperty('pointer-events');
      menu.classList.add('hidden');
      if (overlay) {
        overlay.classList.remove('is-open');
      }
      if (gsapInstance) {
        gsapInstance.set(menu, { clearProps: 'x,visibility' });
        if (overlay) gsapInstance.set(overlay, { clearProps: 'opacity' });
      }
      _hmReleaseScrollLock(menu);
      return;
    }

    menu.dataset.menuClosing = 'true';
    menu.style.pointerEvents = 'none';

    const translateTo = isFromLeft ? '-100%' : '100%';

    if (overlay) {
      overlay.classList.remove('is-open');
      gsapInstance.to(overlay, {
        opacity: 0,
        duration: _hmAnimConfig.duration * 0.7,
        onComplete: () => {
          gsapInstance.set(overlay, { clearProps: 'opacity' });
        }
      });
    }

    gsapInstance.to(menu, {
      x: translateTo,
      duration: _hmAnimConfig.duration * 0.8,
      ease: 'power2.in',
      onComplete: () => {
        delete menu.dataset.menuClosing;
        menu.style.removeProperty('pointer-events');
        menu.classList.add('hidden');
        gsapInstance.set(menu, { clearProps: 'x,visibility' });
        _hmReleaseScrollLock(menu);
      }
    });
  }

  /**
   * Alterna el estado del menú (abrir/cerrar).
   * @param {HTMLElement} menu - Menú a alternar
   */
  function toggleMenu(menu) {
    if (!menu) return;
    const isClosed = menu.classList.contains('hidden') || menu.dataset.menuClosing === 'true';
    if (isClosed) {
      animateMenuOpen(menu);
    } else {
      animateMenuClose(menu);
    }
  }

  /**
   * Cierra todos los menús hamburguesa abiertos.
   * @param {boolean} [immediate=false] - Si true cierra sin animación
   */
  function closeAllMenus(immediate = false) {
    document.querySelectorAll('.hamburger-menu:not(.hidden)').forEach((menu) => {
      animateMenuClose(menu, immediate);
    });

    document.querySelectorAll('.hamburger-toggle').forEach((toggle) => {
      toggle.classList.remove('active');
      toggle.setAttribute('aria-expanded', 'false');
    });
  }

  function handleClick(e) {
    const target = e.target;
    if (!target || !target.closest) return;

    const toggle = target.closest('.hamburger-toggle');
    if (toggle) {
      const href = toggle.getAttribute('href');
      if (href && href.startsWith('#')) {
        e.preventDefault();
      }
      e.stopPropagation();
      const menu = findMenuForToggle(toggle);
      if (menu) {
        toggleMenu(menu);
      }
      return;
    }

    const closeEl = target.closest('.hamburger-menu .closed-hamburger');
    if (closeEl) {
      const interactive = target.closest(
        '.dark-mode-toggle, button:not(.closed-hamburger), a:not(.closed-hamburger), input, select, textarea'
      );
      if (interactive) {
        return;
      }
      const href = closeEl.getAttribute('href');
      if (href && href.startsWith('#')) {
        e.preventDefault();
      }
      e.stopPropagation();
      const menu = closeEl.closest('.hamburger-menu');
      if (menu) {
        animateMenuClose(menu);
      }
      return;
    }

    const overlay = target.closest('.hamburger-menu .hamburger-overlay');
    if (overlay) {
      const menu = overlay.closest('.hamburger-menu');
      if (menu && !menu.classList.contains('hidden')) {
        animateMenuClose(menu);
      }
      return;
    }

    const link = target.closest('.hamburger-menu a');
    if (link) {
      const menu = link.closest('.hamburger-menu');
      if (!menu) return;
      if (menu.dataset.menuOpening === 'true') {
        e.preventDefault();
        e.stopPropagation();
        return;
      }
      animateMenuClose(menu);
    }
  }

  function handleKeyDown(e) {
    if (e.key === 'Escape') {
      const openMenus = document.querySelectorAll('.hamburger-menu:not(.hidden)');
      if (!openMenus.length) return;

      const activeEl = document.activeElement;
      let toggleToFocus = null;
      if (activeEl) {
        for (const menu of openMenus) {
          if (menu.contains(activeEl)) {
            const toggles = getTogglesForMenu(menu);
            if (toggles.length > 0) {
              toggleToFocus = toggles[0];
            }
            break;
          }
        }
      }

      closeAllMenus(false);

      if (toggleToFocus && typeof toggleToFocus.focus === 'function') {
        try {
          toggleToFocus.focus({ preventScroll: true });
        } catch (_) {
          toggleToFocus.focus();
        }
      }
      return;
    }

    if (e.key !== 'Enter' && e.key !== ' ') return;
    const target = e.target;
    if (!target || !target.closest) return;

    const toggle = target.closest('.hamburger-toggle');
    if (toggle && toggle.tagName !== 'BUTTON') {
      if (toggle.tagName === 'A' && e.key === 'Enter') return;
      e.preventDefault();
      e.stopPropagation();
      const menu = findMenuForToggle(toggle);
      if (menu) {
        toggleMenu(menu);
      }
      return;
    }

    const closeEl = target.closest('.hamburger-menu .closed-hamburger');
    if (closeEl && closeEl.tagName !== 'BUTTON') {
      if (closeEl.tagName === 'A' && e.key === 'Enter') return;
      e.preventDefault();
      e.stopPropagation();
      const menu = closeEl.closest('.hamburger-menu');
      if (menu) {
        animateMenuClose(menu);
      }
    }
  }

  function handleContentUpdated() {
    prepareElements();
  }

  prepareElements();

  document.addEventListener('click', handleClick);
  document.addEventListener('keydown', handleKeyDown);
  document.addEventListener('contentUpdated', handleContentUpdated);
  document.addEventListener('remoteContentUpdated', handleContentUpdated);
  document.addEventListener('previewUpdated', handleContentUpdated);

  let unsubscribeDeskQuery = null;
  if (typeof window.onMediaQuery === 'function') {
    unsubscribeDeskQuery = window.onMediaQuery('desk', () => {
      closeAllMenus(true);
    });
  } else if (typeof window.matchMedia === 'function') {
    const desktopQuery = window.matchMedia('(min-width: 993px)');
    const handleDesktopChange = (e) => {
      if (e.matches) {
        closeAllMenus(true);
      }
    };
    if (desktopQuery.matches) {
      closeAllMenus(true);
    }
    if (desktopQuery.addEventListener) {
      desktopQuery.addEventListener('change', handleDesktopChange);
      unsubscribeDeskQuery = () => desktopQuery.removeEventListener('change', handleDesktopChange);
    } else if (desktopQuery.addListener) {
      desktopQuery.addListener(handleDesktopChange);
      unsubscribeDeskQuery = () => desktopQuery.removeListener(handleDesktopChange);
    }
  }

  _hmActiveController = {
    open(menu) {
      animateMenuOpen(menu);
    },
    close(menu, immediate = false) {
      animateMenuClose(menu, immediate);
    },
    closeAll(immediate = false) {
      closeAllMenus(immediate);
    },
    refresh() {
      prepareElements();
    },
    destroy() {
      if (destroyed) return;
      destroyed = true;
      closeAllMenus(true);
      document.removeEventListener('click', handleClick);
      document.removeEventListener('keydown', handleKeyDown);
      document.removeEventListener('contentUpdated', handleContentUpdated);
      document.removeEventListener('remoteContentUpdated', handleContentUpdated);
      document.removeEventListener('previewUpdated', handleContentUpdated);
      if (typeof unsubscribeDeskQuery === 'function') {
        unsubscribeDeskQuery();
      }
      window.__fmeHamburgerMenuBound = false;
      _hmActiveController = null;
    }
  };

  return _hmActiveController;
}
