/**
 * @function hamburgerMenu
 * @description Menú hamburguesa responsive para navegación móvil con activadores universales `.hamburger-toggle` (soporta `<button>`, `<a>`, `<div>`, `<span>`) y paneles `.hamburger-menu`. Gestiona el cierre automático al pasar a vista escritorio (`onMediaQuery('desk')` o `min-width: 993px`), bloqueo de scroll del `body` por referencia múltiple, cierre con `Escape` restaurando el foco y sincronización de `aria-expanded`/`.active` en todos los disparadores vinculados al mismo menú.
 *
 * Localiza el menú destino en orden de prioridad: `data-target` / `data-menu` → `aria-controls` → `href="#id"` → hermano siguiente → hermano del padre → contenedor `<header>`/`<nav>`. Al hacer clic en cualquier `<a>` dentro de `.hamburger-menu`, cierra el menú automáticamente; y dentro de `.closed-hamburger`, ignora clics en controles interactivos hijos (`.dark-mode-toggle`, `button:not(.closed-hamburger)`, `input`, `select`).
 *
 * Sus estilos base en `Resources/Css/styles.css` están envueltos en `:where(.hamburger-*)` con variables `--hamburger-z` y `--hamburger-overlay-bg`, permitiendo personalizar ancho, colores o dirección sin `!important`.
 *
 * @note Añade `.hidden` al `<nav class="hamburger-menu hidden">` para ocultarlo inicialmente; en `.hamburger-menu.animated` usa GSAP (si está disponible y no hay `prefers-reduced-motion`).
 * @note Si el usuario cambia el tamaño de ventana hacia escritorio (`desk`), todos los menús hamburguesa abiertos se cierran automáticamente y liberan el scroll del `body`.
 * @note En disparadores que no son `<button>` ni `<a>`, asigna automáticamente `role="button"`, `tabindex="0"` y soporte de teclado `Enter`/`Espacio`.
 *
 * @attribute data-target="#idMenu" - (Opcional en `.hamburger-toggle`) Selector CSS del `.hamburger-menu` que abrirá este disparador (alias de `data-menu`). Útil cuando el botón y el `<nav>` están en distintos contenedores.
 * @attribute data-menu="#idMenu" - (Opcional en `.hamburger-toggle`) Alias alternativo de `data-target` para enlazar el activador con un menú específico por selector.
 * @attribute aria-controls="idMenu" - (Opcional en `.hamburger-toggle`) ID del menú controlado (sin `#`) utilizado para vincular accesibilidad y localizar el menú destino.
 *
 * @css .hamburger-toggle - Clase activadora obligatoria en el botón o icono que abre/cierra el menú móvil.
 * @css .hamburger-toggle.active - Estado activo añadido automáticamente a todos los activadores del menú abierto (anima las `.hamburger-line` en cruz `X`).
 * @css .hamburger-line - Cada una de las 3 líneas decorativas dentro de `.hamburger-toggle`.
 * @css .hamburger-menu - Contenedor del panel móvil deslizable (fijo, derecha por defecto; usar `.hidden` cuando está cerrado).
 * @css .hamburger-menu.from-left - Modificador para deslizar el menú desde el borde izquierdo en lugar del derecho.
 * @css .hamburger-menu.with-overlay - Crea automáticamente un fondo `.hamburger-overlay` (`.is-open`) que cierra el menú al hacer clic fuera.
 * @css .hamburger-menu.animated - Activa animación de deslizamiento GSAP al abrir y cerrar (respeta `prefers-reduced-motion`).
 * @css .hamburger-overlay - Fondo clicable generado dentro de `.hamburger-menu.with-overlay` cuando está abierto.
 * @css .closed-hamburger - Clase para botones o zonas internas encargadas de cerrar el menú (respeta botones hijos interactivos como `.dark-mode-toggle`).
 * @css .hidden - Estado cerrado/oculto del `.hamburger-menu`.
 *
 * @cssvar --hamburger-z - (Defecto: 1000100) Nivel `z-index` del panel `.hamburger-menu` en `styles.css`.
 * @cssvar --hamburger-overlay-bg - (Defecto: transparent) Color de fondo del `.hamburger-overlay` cuando se usa `.with-overlay`.
 *
 * @method hamburgerMenu() - Enlaza la delegación global, prepara accesibilidad y devuelve `{ open, close, closeAll, refresh, destroy }`.
 * @method controller.open(menuEl) - Abre programáticamente un elemento `.hamburger-menu`.
 * @method controller.close(menuEl, immediate) - Cierra un menú específico (`immediate = true` omite animación GSAP).
 * @method controller.closeAll(immediate) - Cierra todos los menús hamburguesa abiertos y restablece sus `.hamburger-toggle`.
 * @method controller.refresh() - Re-prepara atributos ARIA y overlays tras insertar menús dinámicos en el DOM.
 * @method controller.destroy() - Cierra menús, remueve listeners globales/media query y libera `window.__fmeHamburgerMenuBound`.
 *
 * @event contentUpdated - [escucha] Ejecuta `refresh()` para preparar nuevos menús agregados dinámicamente.
 * @event remoteContentUpdated - [escucha] Ejecuta `refresh()` tras cargar contenido remoto.
 * @event previewUpdated - [escucha] Ejecuta `refresh()` al actualizar vistas parciales.
 *
 * @requires gsap - GreenSock Animation Platform (opcional; usado únicamente cuando `.hamburger-menu` tiene `.animated`).
 * @requires querie - Integración opcional con `window.onMediaQuery('desk')` para cerrar automáticamente en escritorio (usa `matchMedia` si no está presente).
 *
 * @example
 * <!-- Navbar completa móvil con toggle de 3 líneas, overlay, cierre y enlaces -->
 * <!-- @desc Estructura real en cabecera usando data-target, .with-overlay, .from-left y .closed-hamburger. -->
 * <header class="flex-row space-between center-v p15 back1 border-b-1">
 *   <a href="/" class="bold700 x18">MiMarca</a>
 *   <button type="button" class="hamburger-toggle p8 br8" data-target="#mobileNav" aria-label="Abrir menú">
 *     <span class="hamburger-line"></span>
 *     <span class="hamburger-line"></span>
 *     <span class="hamburger-line"></span>
 *   </button>
 * </header>
 *
 * <nav id="mobileNav" class="hamburger-menu from-left animated with-overlay hidden back1 p25">
 *   <div class="flex-column gap15">
 *     <div class="flex-row space-between center-v mb10">
 *       <span class="bold700 x18">Menú</span>
 *       <button type="button" class="closed-hamburger p8 br8 border1" aria-label="Cerrar menú">✕</button>
 *     </div>
 *     <a href="/inicio" class="p8">Inicio</a>
 *     <a href="/servicios" class="p8">Servicios</a>
 *     <a href="/contacto" class="p8">Contacto</a>
 *     <button type="button" class="dark-mode-toggle p8 br8 border1">Cambiar tema</button>
 *   </div>
 * </nav>
 *
 * @example
 * <!-- Activador simple por proximidad DOM (hermano inmediato) sin animación -->
 * <!-- @desc Cuando el <nav class="hamburger-menu"> sigue directamente al botón, no necesitas data-target ni aria-controls. -->
 * <div class="no-desk">
 *   <button type="button" class="hamburger-toggle" aria-label="Navegación">
 *     <span class="hamburger-line"></span>
 *     <span class="hamburger-line"></span>
 *     <span class="hamburger-line"></span>
 *   </button>
 *   <nav class="hamburger-menu hidden back1 p20 flex-column gap10">
 *     <button type="button" class="closed-hamburger self-end">Cerrar</button>
 *     <a href="/blog">Blog</a>
 *     <a href="/precios">Precios</a>
 *   </nav>
 * </div>
 *
 * @example
 * // Personalizar overlay con CSS y controlar el menú desde JavaScript
 * // @desc Oscurece el fondo del overlay con --hamburger-overlay-bg y cierra el menú al completar una acción JS.
 * // CSS:
 * // :root { --hamburger-overlay-bg: rgba(15, 23, 42, 0.55); --hamburger-z: 9990; }
 *
 * const hmCtrl = hamburgerMenu();
 * document.getElementById('btnIrCarrito')?.addEventListener('click', () => {
 *   hmCtrl?.closeAll(false);
 * });
 *
 * @returns {{ open: Function, close: Function, closeAll: Function, refresh: Function, destroy: Function }|null} Controlador singleton o `null` fuera del navegador.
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
    if (typeof window !== 'undefined' && window.FmeUi && typeof window.FmeUi.acquireScrollLock === 'function') {
      window.FmeUi.acquireScrollLock('fme-hamburger-menu');
    } else {
      _hmPrevBodyOverflow = document.body.style.overflow;
      document.body.style.overflow = 'hidden';
    }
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
  if (_hmLockedMenus.size === 0) {
    if (typeof window !== 'undefined' && window.FmeUi && typeof window.FmeUi.releaseScrollLock === 'function') {
      window.FmeUi.releaseScrollLock('fme-hamburger-menu');
      _hmPrevBodyOverflow = null;
    } else if (_hmPrevBodyOverflow !== null) {
      document.body.style.overflow = _hmPrevBodyOverflow;
      _hmPrevBodyOverflow = null;
    }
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
