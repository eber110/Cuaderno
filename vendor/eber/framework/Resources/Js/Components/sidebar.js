/**
 * Sidebar sticky bidireccional.
 *
 * @function sidebar
 * @description Implementa un sidebar que se mantiene visible mientras el usuario
 *              hace scroll, ajustándose automáticamente según la dirección sin
 *              destruir estilos inline ni activar sticky en modo móvil.
 *
 * @example
 * // HTML
 * <aside data-sticky="true" data-top-gap="20" data-bottom-gap="20" data-mobile-width="768">
 *   Contenido del sidebar...
 * </aside>
 *
 * @attribute data-sticky="true" - Activa el comportamiento sticky
 * @attribute data-top-gap - Espacio superior en px (o "auto")
 * @attribute data-bottom-gap - Espacio inferior en px
 * @attribute data-mobile-width - Ancho máximo de viewport para desactivar sticky
 *
 * @license MIT - Krzysztof Antosik (adaptado a Frame)
 * @version 1.7.1
 * @link https://github.com/Krzysztof-Antosik/Two-direction-Sticky-Sidebar/
 *
 * @returns {{ refresh: Function, destroy: Function }} Controlador del sidebar sticky
 */

const _sbBoundElements = typeof WeakSet !== 'undefined' ? new WeakSet() : null;
const _sbCleanups = [];

function _sbParseInt(value, fallback = 0) {
  const parsed = Number.parseInt(value, 10);
  return Number.isNaN(parsed) ? fallback : parsed;
}

function _sbIsDesktop(mobileWidth) {
  if (typeof window === 'undefined') return true;
  if (mobileWidth <= 0) return true;
  if (typeof window.matchMedia === 'function') {
    return window.matchMedia(`(min-width: ${mobileWidth + 1}px)`).matches;
  }
  return window.innerWidth > mobileWidth;
}

function _sbClearStickyStyles(el) {
  el.style.removeProperty('position');
  el.style.removeProperty('top');
  el.style.removeProperty('height');
}

function _sbSetupElement(stickyElement) {
  if (_sbBoundElements && _sbBoundElements.has(stickyElement)) {
    return null;
  }
  if (_sbBoundElements) {
    _sbBoundElements.add(stickyElement);
  }

  let topGap = 0;
  let bottomGap = 0;
  let mobileWidth = 0;

  if (stickyElement.hasAttribute('data-top-gap')) {
    const dataTopGap = stickyElement.dataset.topGap;
    if (String(dataTopGap) === 'auto') {
      topGap = Math.max(0, Math.round(stickyElement.getBoundingClientRect().top));
    } else {
      topGap = _sbParseInt(dataTopGap, 0);
    }
  }

  if (stickyElement.hasAttribute('data-bottom-gap')) {
    bottomGap = _sbParseInt(stickyElement.dataset.bottomGap, 0);
  }

  if (stickyElement.hasAttribute('data-mobile-width')) {
    mobileWidth = Math.max(0, _sbParseInt(stickyElement.dataset.mobileWidth, 0));
  }

  let currPos = window.scrollY;
  let currentTop = topGap;
  let activeDesktop = _sbIsDesktop(mobileWidth);
  let rafId = null;

  function applyDesktopMode() {
    activeDesktop = _sbIsDesktop(mobileWidth);
    if (activeDesktop) {
      stickyElement.style.position = 'sticky';
      stickyElement.style.height = 'fit-content';
      updateStickyPosition();
    } else {
      _sbClearStickyStyles(stickyElement);
      currentTop = topGap;
    }
  }

  function updateStickyPosition() {
    if (!activeDesktop) return;

    const scrollY = window.scrollY;
    const screenHeight = window.innerHeight;
    const elementHeight = stickyElement.offsetHeight;
    const endScroll = screenHeight - elementHeight - bottomGap;

    let nextTop = currentTop;

    if (elementHeight + topGap + bottomGap > screenHeight) {
      const delta = currPos - scrollY;
      if (scrollY < currPos) {
        // Scroll hacia arriba
        nextTop = Math.min(topGap, currentTop + delta);
      } else if (scrollY > currPos) {
        // Scroll hacia abajo
        nextTop = Math.max(endScroll, currentTop + delta);
      } else {
        // Mismo scroll (ej. resize): asegurar rango válido
        nextTop = Math.max(endScroll, Math.min(topGap, currentTop));
      }
    } else {
      nextTop = topGap;
    }

    if (nextTop !== currentTop || stickyElement.style.top !== `${nextTop}px`) {
      currentTop = nextTop;
      stickyElement.style.top = `${nextTop}px`;
    }

    currPos = scrollY;
  }

  const onScroll = () => {
    if (!activeDesktop) {
      currPos = window.scrollY;
      return;
    }
    if (rafId !== null) return;
    rafId = window.requestAnimationFrame(() => {
      rafId = null;
      updateStickyPosition();
    });
  };

  const onResize = () => {
    if (rafId !== null) {
      window.cancelAnimationFrame(rafId);
      rafId = null;
    }
    currPos = window.scrollY;
    applyDesktopMode();
  };

  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onResize, { passive: true });

  applyDesktopMode();

  const cleanup = () => {
    if (rafId !== null) {
      window.cancelAnimationFrame(rafId);
      rafId = null;
    }
    window.removeEventListener('scroll', onScroll);
    window.removeEventListener('resize', onResize);
    _sbClearStickyStyles(stickyElement);
    if (_sbBoundElements) {
      _sbBoundElements.delete(stickyElement);
    }
  };

  _sbCleanups.push(cleanup);
  return cleanup;
}

function _sbInitAll() {
  document.querySelectorAll('[data-sticky="true"]').forEach((el) => {
    _sbSetupElement(el);
  });
}

export function sidebar() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeSidebarBound && window.__fmeSidebarController) {
    window.__fmeSidebarController.refresh();
    return window.__fmeSidebarController;
  }

  const onDynamicContent = () => {
    _sbInitAll();
  };

  document.addEventListener('contentUpdated', onDynamicContent);
  document.addEventListener('remoteContentUpdated', onDynamicContent);
  document.addEventListener('previewUpdated', onDynamicContent);

  const controller = {
    refresh: _sbInitAll,
    destroy: () => {
      document.removeEventListener('contentUpdated', onDynamicContent);
      document.removeEventListener('remoteContentUpdated', onDynamicContent);
      document.removeEventListener('previewUpdated', onDynamicContent);
      while (_sbCleanups.length) {
        const fn = _sbCleanups.pop();
        if (typeof fn === 'function') fn();
      }
      window.__fmeSidebarBound = false;
      delete window.__fmeSidebarController;
    }
  };

  window.__fmeSidebarBound = true;
  window.__fmeSidebarController = controller;

  _sbInitAll();

  return controller;
}
