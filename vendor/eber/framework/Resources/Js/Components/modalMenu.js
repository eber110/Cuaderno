/**
 * Sistema de menús dropdown y contextuales con soporte para hover y click.
 * Incluye animaciones GSAP opcionales con clase `animated`, ajuste al viewport
 * y estilos base sobrescribibles en `:where(.content-modal-menu)`.
 *
 * @function modalMenu
 * @description Maneja menús contextuales que se posicionan automáticamente
 *              según el espacio disponible y el elemento activador.
 *              Soporta animaciones GSAP de apertura/cierre, cierre por pérdida de enfoque, Escape y contenido dinámico.
 *
 * @example
 * // HTML - Activación por click (por defecto)
 * <button class="open-modal-menu left">Abrir</button>
 * <div class="content-modal-menu hidden">Contenido...</div>
 *
 * @example
 * // HTML - Activación por hover con animación GSAP
 * <button class="open-modal-menu on-mouse animated">Hover</button>
 * <div class="content-modal-menu hidden">Contenido...</div>
 *
 * @css .open-modal-menu - Botón activador del menú
 * @css .open-modal-menu.active - Estado activo del botón (para animación hamburguesa)
 * @css .open-modal-menu.animated - Activa animaciones GSAP en apertura y cierre
 * @css .content-modal-menu - Contenedor del menú (`--modal-menu-z`)
 * @css .hidden - Clase para ocultar el menú
 * @css .left/.right/.bottom - Modificadores de posición respecto al disparador
 * @css .on-mouse - Activa el modo hover en dispositivos con puntero fino
 *
 * @requires gsap - GreenSock Animation Platform (opcional)
 * @returns {{ closeAll: Function, destroy: Function }|null}
 */

const _mmAnimConfig = {
  duration: 0.15,
  ease: 'power2.out',
  openFromY: -15,
  openFromOpacity: 0,
  closeToY: -10,
  closeToOpacity: 0
};

let _mmActiveController = null;
let _mmHoverNoneMql = null;
let _mmHoverFineMql = null;
let _mmReducedMotionMql = null;

const _mmMenuToButton = new WeakMap();
const _mmHoverTimers = new WeakMap();

function _mmGetGsap() {
  if (typeof window !== 'undefined' && typeof window.gsap !== 'undefined') {
    return window.gsap;
  }
  if (typeof gsap !== 'undefined') {
    return gsap;
  }
  return null;
}

function _mmIsTouchOnly() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_mmHoverNoneMql) {
    _mmHoverNoneMql = window.matchMedia('(hover: none)');
  }
  return Boolean(_mmHoverNoneMql && _mmHoverNoneMql.matches);
}

function _mmSupportsHover() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return true;
  }
  if (!_mmHoverFineMql) {
    _mmHoverFineMql = window.matchMedia('(hover: hover) and (pointer: fine)');
  }
  return Boolean(_mmHoverFineMql && _mmHoverFineMql.matches);
}

function _mmPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_mmReducedMotionMql) {
    _mmReducedMotionMql = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return Boolean(_mmReducedMotionMql && _mmReducedMotionMql.matches);
}

function _mmCancelMenuHoverTimer(menu) {
  if (!menu) return;
  const timerId = _mmHoverTimers.get(menu);
  if (timerId !== undefined) {
    clearTimeout(timerId);
    _mmHoverTimers.delete(menu);
  }
}

function _mmResolveButton(menu) {
  if (!menu) return null;
  const tracked = _mmMenuToButton.get(menu);
  if (tracked && tracked.isConnected) {
    return tracked;
  }
  const prev = menu.previousElementSibling;
  if (prev && prev.classList && prev.classList.contains('open-modal-menu')) {
    return prev;
  }
  return null;
}

export function modalMenu() {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }
  if (window.__fmeModalMenuBound) {
    return _mmActiveController;
  }
  window.__fmeModalMenuBound = true;

  let destroyed = false;

  /**
   * Anima la apertura del menú usando GSAP si el botón tiene clase 'animated'.
   * @param {HTMLElement} menu - Menú a animar
   * @param {HTMLElement|null} button - Botón activador
   */
  function animateMenuOpen(menu, button) {
    const gsapInstance = _mmGetGsap();
    const shouldAnimate = Boolean(
      gsapInstance &&
      button &&
      button.classList.contains('animated') &&
      !_mmPrefersReducedMotion()
    );

    delete menu.dataset.mmClosing;
    if (gsapInstance) {
      gsapInstance.killTweensOf(menu);
    }

    if (button) {
      button.classList.add('active');
      button.setAttribute('aria-expanded', 'true');
    }

    if (!shouldAnimate) {
      if (gsapInstance) {
        gsapInstance.set(menu, { clearProps: 'opacity,y,scale' });
      }
      return;
    }

    gsapInstance.fromTo(
      menu,
      {
        opacity: _mmAnimConfig.openFromOpacity,
        y: _mmAnimConfig.openFromY,
        scale: 0.95
      },
      {
        opacity: 1,
        y: 0,
        scale: 1,
        duration: _mmAnimConfig.duration,
        ease: _mmAnimConfig.ease,
        onComplete: () => {
          gsapInstance.set(menu, { clearProps: 'opacity,y,scale' });
        }
      }
    );
  }

  /**
   * Anima el cierre del menú usando GSAP si el botón tiene clase 'animated'.
   * @param {HTMLElement} menu - Menú a animar
   * @param {HTMLElement|null} button - Botón activador (opcional)
   */
  function animateMenuClose(menu, button = null) {
    if (!menu) return;
    _mmCancelMenuHoverTimer(menu);

    const gsapInstance = _mmGetGsap();
    const resolvedButton = button || _mmResolveButton(menu);
    const shouldAnimate = Boolean(
      gsapInstance &&
      resolvedButton &&
      resolvedButton.classList.contains('animated') &&
      !_mmPrefersReducedMotion()
    );

    if (shouldAnimate && menu.dataset.mmClosing === 'true') {
      return;
    }

    if (gsapInstance) {
      gsapInstance.killTweensOf(menu);
    }

    if (resolvedButton) {
      resolvedButton.classList.remove('active');
      resolvedButton.setAttribute('aria-expanded', 'false');
    }

    if (!shouldAnimate) {
      delete menu.dataset.mmClosing;
      menu.classList.add('hidden');
      if (gsapInstance) {
        gsapInstance.set(menu, { clearProps: 'opacity,y,scale' });
      }
      return;
    }

    menu.dataset.mmClosing = 'true';

    gsapInstance.to(menu, {
      opacity: _mmAnimConfig.closeToOpacity,
      y: _mmAnimConfig.closeToY,
      scale: 0.95,
      duration: _mmAnimConfig.duration * 0.7,
      ease: 'power2.in',
      onComplete: () => {
        delete menu.dataset.mmClosing;
        menu.classList.add('hidden');
        gsapInstance.set(menu, { clearProps: 'opacity,y,scale' });
      }
    });
  }

  /**
   * Posiciona y muestra el menú relativo al botón activador, ajustando al viewport.
   * @param {HTMLElement} openButton - Botón que activa el menú
   * @param {HTMLElement} contentMenuModal - Contenedor del menú
   */
  function showMenu(openButton, contentMenuModal) {
    _mmCancelMenuHoverTimer(contentMenuModal);
    _mmMenuToButton.set(contentMenuModal, openButton);

    const gsapInstance = _mmGetGsap();
    if (gsapInstance) {
      gsapInstance.killTweensOf(contentMenuModal);
      gsapInstance.set(contentMenuModal, { clearProps: 'opacity,y,scale' });
    }
    delete contentMenuModal.dataset.mmClosing;

    const classLocationLeft = openButton.classList.contains('left');
    const classLocationRight = openButton.classList.contains('right') && !classLocationLeft;
    const classLocationBottom = openButton.classList.contains('bottom');
    const location = openButton.getBoundingClientRect();

    const docEl = document.documentElement;
    const vw = docEl && docEl.clientWidth > 0
      ? Math.min(window.innerWidth, docEl.clientWidth)
      : window.innerWidth;
    const vh = docEl && docEl.clientHeight > 0
      ? Math.min(window.innerHeight, docEl.clientHeight)
      : window.innerHeight;

    if (classLocationRight) {
      contentMenuModal.setAttribute('data-modal-align', 'right');
    } else {
      contentMenuModal.removeAttribute('data-modal-align');
    }

    contentMenuModal.style.position = 'fixed';
    contentMenuModal.style.top = 'auto';
    contentMenuModal.style.bottom = 'auto';
    contentMenuModal.style.left = 'auto';
    contentMenuModal.style.right = 'auto';

    contentMenuModal.classList.remove('hidden');

    const menuRect = contentMenuModal.getBoundingClientRect();
    const menuWidth = menuRect.width || contentMenuModal.offsetWidth || 0;
    const menuHeight = menuRect.height || contentMenuModal.offsetHeight || 0;

    if (classLocationBottom) {
      const buttonTop = Math.floor(location.top);
      let bottomPos = vh - buttonTop;

      if (menuHeight > 0 && vh > 0) {
        const topEdge = buttonTop - menuHeight;
        if (topEdge < 0) {
          const spaceBelow = vh - Math.floor(location.bottom);
          if (spaceBelow >= menuHeight) {
            contentMenuModal.style.top = `${Math.floor(location.bottom)}px`;
          } else {
            bottomPos = Math.max(0, vh - menuHeight);
            contentMenuModal.style.bottom = `${bottomPos}px`;
          }
        } else {
          contentMenuModal.style.bottom = `${Math.max(0, bottomPos)}px`;
        }
      } else {
        contentMenuModal.style.bottom = `${bottomPos}px`;
      }
    } else {
      let topPos = Math.floor(location.bottom);

      if (menuHeight > 0 && vh > 0) {
        if (topPos + menuHeight > vh) {
          const spaceAbove = Math.floor(location.top);
          if (spaceAbove >= menuHeight) {
            contentMenuModal.style.bottom = `${vh - spaceAbove}px`;
          } else {
            topPos = Math.max(0, vh - menuHeight);
            contentMenuModal.style.top = `${topPos}px`;
          }
        } else {
          contentMenuModal.style.top = `${Math.max(0, topPos)}px`;
        }
      } else {
        contentMenuModal.style.top = `${topPos}px`;
      }
    }

    const buttonRight = Math.floor(vw - location.right);
    const buttonLeft = Math.floor(location.left);

    if (classLocationRight) {
      let rightPos = buttonRight;
      if (menuWidth > 0 && vw > 0) {
        if (rightPos < 0) rightPos = 0;
        const leftEdge = vw - rightPos - menuWidth;
        if (leftEdge < 0) {
          rightPos = Math.max(0, vw - menuWidth);
        }
      }
      contentMenuModal.style.right = `${rightPos}px`;
    } else {
      let leftPos = buttonLeft;
      if (menuWidth > 0 && vw > 0) {
        if (leftPos + menuWidth > vw) {
          leftPos = Math.max(0, vw - menuWidth);
        }
        if (leftPos < 0) leftPos = 0;
      }
      contentMenuModal.style.left = `${leftPos}px`;
    }

    animateMenuOpen(contentMenuModal, openButton);
  }

  /**
   * Cierra todos los menús abiertos excepto el especificado.
   * @param {HTMLElement|null} exceptMenu - Menú a mantener abierto (opcional)
   * @param {boolean} animate - Si debe animar el cierre (default: true)
   */
  function closeAllMenusExcept(exceptMenu = null, animate = true) {
    document.querySelectorAll('.content-modal-menu:not(.hidden)').forEach((menu) => {
      if (menu === exceptMenu) return;
      const button = _mmResolveButton(menu);
      if (animate) {
        animateMenuClose(menu, button);
      } else {
        _mmCancelMenuHoverTimer(menu);
        const gsapInstance = _mmGetGsap();
        if (gsapInstance) {
          gsapInstance.killTweensOf(menu);
          gsapInstance.set(menu, { clearProps: 'opacity,y,scale' });
        }
        delete menu.dataset.mmClosing;
        menu.classList.add('hidden');
        if (button) {
          button.classList.remove('active');
          button.setAttribute('aria-expanded', 'false');
        }
      }
    });
  }

  function scheduleMenuClose(menuModal) {
    _mmCancelMenuHoverTimer(menuModal);
    const timerId = setTimeout(() => {
      _mmHoverTimers.delete(menuModal);
      if (destroyed) return;
      animateMenuClose(menuModal, _mmResolveButton(menuModal));
    }, 150);
    _mmHoverTimers.set(menuModal, timerId);
  }

  function handleMouseEnter(e) {
    if (!e.target || !e.target.closest) return;
    if (_mmIsTouchOnly()) return;

    const openButton = e.target.closest('.open-modal-menu.on-mouse');
    if (openButton) {
      const contentMenuModal = openButton.nextElementSibling;
      if (!contentMenuModal || !contentMenuModal.classList.contains('content-modal-menu')) {
        return;
      }
      _mmCancelMenuHoverTimer(contentMenuModal);
      if (!contentMenuModal.classList.contains('hidden') && !contentMenuModal.dataset.mmClosing) {
        return;
      }
      closeAllMenusExcept(contentMenuModal);
      showMenu(openButton, contentMenuModal);
      return;
    }

    const menuModal = e.target.closest('.content-modal-menu');
    if (menuModal) {
      const prevButton = _mmResolveButton(menuModal);
      if (prevButton && prevButton.classList.contains('on-mouse')) {
        _mmCancelMenuHoverTimer(menuModal);
      }
    }
  }

  function handleMouseLeave(e) {
    if (!e.target || !e.target.closest) return;

    const openButton = e.target.closest('.open-modal-menu.on-mouse');
    if (openButton) {
      const contentMenuModal = openButton.nextElementSibling;
      if (!contentMenuModal || !contentMenuModal.classList.contains('content-modal-menu')) {
        return;
      }
      const relatedTarget = e.relatedTarget;
      if (
        relatedTarget &&
        (openButton.contains(relatedTarget) ||
          contentMenuModal.contains(relatedTarget) ||
          contentMenuModal === relatedTarget)
      ) {
        return;
      }
      scheduleMenuClose(contentMenuModal);
      return;
    }

    const menuModal = e.target.closest('.content-modal-menu');
    if (menuModal) {
      const prevButton = _mmResolveButton(menuModal);
      if (!prevButton || !prevButton.classList.contains('on-mouse')) return;
      const relatedTarget = e.relatedTarget;
      if (
        relatedTarget &&
        (menuModal.contains(relatedTarget) ||
          prevButton.contains(relatedTarget) ||
          prevButton === relatedTarget)
      ) {
        return;
      }
      scheduleMenuClose(menuModal);
    }
  }

  function handleClick(e) {
    const target = e.target;
    if (!target || !target.closest) return;

    const openButton = target.closest('.open-modal-menu');
    if (openButton) {
      e.preventDefault();
      if (openButton.classList.contains('on-mouse') && e.detail !== 0 && _mmSupportsHover()) {
        return;
      }
      e.stopPropagation();

      const contentMenuModal = openButton.nextElementSibling;
      if (!contentMenuModal || !contentMenuModal.classList.contains('content-modal-menu')) {
        closeAllMenusExcept();
        return;
      }

      const isCurrentlyClosed =
        contentMenuModal.classList.contains('hidden') ||
        Boolean(contentMenuModal.dataset.mmClosing);

      closeAllMenusExcept(contentMenuModal);

      if (isCurrentlyClosed) {
        showMenu(openButton, contentMenuModal);
      } else {
        animateMenuClose(contentMenuModal, openButton);
      }
      return;
    }

    if (!target.closest('.content-modal-menu:not(.hidden)')) {
      closeAllMenusExcept(null, true);
    }
  }

  function handleFocusIn(e) {
    const target = e.target;
    if (!target || target === document || target === window) return;

    document.querySelectorAll('.content-modal-menu:not(.hidden)').forEach((menu) => {
      if (menu.dataset.mmClosing === 'true') return;
      const button = _mmResolveButton(menu);
      if (menu.contains(target)) return;
      if (button && (button === target || button.contains(target))) return;
      animateMenuClose(menu, button);
    });
  }

  function handleKeyDown(e) {
    if (e.key !== 'Escape') return;
    const openMenus = document.querySelectorAll('.content-modal-menu:not(.hidden)');
    if (openMenus.length === 0) return;

    const activeEl = document.activeElement;
    let triggerToRestore = null;
    if (activeEl) {
      for (const menu of openMenus) {
        if (menu.contains(activeEl)) {
          triggerToRestore = _mmResolveButton(menu);
          break;
        }
      }
    }

    closeAllMenusExcept(null, true);

    if (triggerToRestore && typeof triggerToRestore.focus === 'function') {
      try {
        triggerToRestore.focus({ preventScroll: true });
      } catch (_) {
        triggerToRestore.focus();
      }
    }
  }

  function handleScroll(e) {
    const target = e.target;
    if (
      target &&
      (target.classList?.contains('content-modal-menu') ||
        (target.closest && target.closest('.content-modal-menu')))
    ) {
      return;
    }
    closeAllMenusExcept(null, false);
  }

  function handleResize() {
    closeAllMenusExcept(null, false);
  }

  document.addEventListener('mouseenter', handleMouseEnter, true);
  document.addEventListener('mouseleave', handleMouseLeave, true);
  document.addEventListener('click', handleClick);
  document.addEventListener('focusin', handleFocusIn);
  document.addEventListener('keydown', handleKeyDown);
  window.addEventListener('scroll', handleScroll, { passive: true, capture: true });
  window.addEventListener('resize', handleResize, { passive: true });

  _mmActiveController = {
    closeAll(animate = false) {
      closeAllMenusExcept(null, animate);
    },
    destroy() {
      if (destroyed) return;
      destroyed = true;
      closeAllMenusExcept(null, false);
      document.removeEventListener('mouseenter', handleMouseEnter, true);
      document.removeEventListener('mouseleave', handleMouseLeave, true);
      document.removeEventListener('click', handleClick);
      document.removeEventListener('focusin', handleFocusIn);
      document.removeEventListener('keydown', handleKeyDown);
      window.removeEventListener('scroll', handleScroll, true);
      window.removeEventListener('resize', handleResize);
      window.__fmeModalMenuBound = false;
      _mmActiveController = null;
    }
  };

  return _mmActiveController;
}
