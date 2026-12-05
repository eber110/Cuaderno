/**
 * Panel lateral deslizante (Drawer) accesible con overlay, bloqueo de scroll,
 * trampa de foco por teclado, soporte Escape y posiciones configurables.
 *
 * @function drawer
 * @description Controla paneles `.fme-drawer` / `[data-drawer]` abiertos mediante `[data-drawer-open="id"]` con estilos base en `:where(.fme-drawer, [data-drawer])`.
 *
 * @example
 * // HTML - Botón disparador y panel drawer derecho
 * <button type="button" data-drawer-open="filtros-drawer">Abrir filtros</button>
 * <aside id="filtros-drawer" class="fme-drawer hidden" data-drawer data-position="right">
 *   <button type="button" data-drawer-close>Cerrar</button>
 *   <p>Contenido del drawer</p>
 * </aside>
 *
 * @css .fme-drawer - Contenedor del panel lateral (`role="dialog"`, estado activo `.is-open`)
 * @css .fme-drawer-backdrop - Overlay de fondo (generado, estado activo `.is-open`)
 * @attribute data-drawer - Marca un elemento como panel drawer
 * @attribute data-drawer-open - ID o selector CSS del drawer a abrir al hacer clic
 * @attribute data-drawer-close - Cierra el drawer al hacer clic
 * @attribute data-position - Posición: `"right"` (default), `"left"`, `"top"`, `"bottom"`
 *
 * @returns {{ open: Function, close: Function, prepare: Function, destroy: Function }|null}
 */

const _drwPanelCloseFallbackMs = 260;
const _drwBackdropCloseFallbackMs = 220;
let _drwActiveController = null;

function _drwPrefersReducedMotion() {
  return typeof window !== 'undefined'
    && typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function _drwGetFocusable(container) {
  return Array.from(container.querySelectorAll(
    'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
  )).filter((el) => el.offsetParent !== null && !el.hasAttribute('hidden') && !el.classList?.contains('hidden'));
}

export function drawer() {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }

  if (window.__fmeDrawerBound) {
    if (_drwActiveController) {
      _drwActiveController.prepare();
    }
    return _drwActiveController;
  }
  window.__fmeDrawerBound = true;

  let activeDrawer = null;
  let activeBackdrop = null;
  let previousFocus = null;
  let previousOverflow = '';
  let hasScrollLock = false;
  let openRaf1 = null;
  let openRaf2 = null;
  let destroyed = false;

  const panelCloseTimers = new WeakMap();
  const panelCloseListeners = new WeakMap();
  const backdropTimers = new WeakMap();
  const backdropListeners = new WeakMap();

  function cancelOpenRafs() {
    if (typeof cancelAnimationFrame === 'function') {
      if (openRaf1 !== null) cancelAnimationFrame(openRaf1);
      if (openRaf2 !== null) cancelAnimationFrame(openRaf2);
    }
    openRaf1 = null;
    openRaf2 = null;
  }

  function cancelPanelClose(panel) {
    const timer = panelCloseTimers.get(panel);
    if (timer !== undefined) {
      clearTimeout(timer);
      panelCloseTimers.delete(panel);
    }
    const listener = panelCloseListeners.get(panel);
    if (listener) {
      panel.removeEventListener('transitionend', listener);
      panelCloseListeners.delete(panel);
    }
  }

  function removeBackdrop(backdrop, immediate = false) {
    if (!backdrop) return;

    const existingTimer = backdropTimers.get(backdrop);
    if (existingTimer !== undefined) {
      clearTimeout(existingTimer);
      backdropTimers.delete(backdrop);
    }
    const existingListener = backdropListeners.get(backdrop);
    if (existingListener) {
      backdrop.removeEventListener('transitionend', existingListener);
      backdropListeners.delete(backdrop);
    }

    backdrop.classList.remove('is-open');

    const finalizeBackdrop = () => {
      const t = backdropTimers.get(backdrop);
      if (t !== undefined) {
        clearTimeout(t);
        backdropTimers.delete(backdrop);
      }
      const l = backdropListeners.get(backdrop);
      if (l) {
        backdrop.removeEventListener('transitionend', l);
        backdropListeners.delete(backdrop);
      }
      if (backdrop.parentNode) {
        backdrop.remove();
      }
    };

    if (immediate || _drwPrefersReducedMotion()) {
      finalizeBackdrop();
      return;
    }

    const onEnd = (e) => {
      if (e.target !== backdrop || e.propertyName !== 'opacity') return;
      finalizeBackdrop();
    };
    backdropListeners.set(backdrop, onEnd);
    backdrop.addEventListener('transitionend', onEnd);
    backdropTimers.set(backdrop, setTimeout(finalizeBackdrop, _drwBackdropCloseFallbackMs));
  }

  function acquireScrollLock() {
    if (!document.body || hasScrollLock) return;
    previousOverflow = document.body.style.overflow || '';
    document.body.style.overflow = 'hidden';
    hasScrollLock = true;
  }

  function releaseScrollLock() {
    if (!document.body || !hasScrollLock) return;
    hasScrollLock = false;
    if (previousOverflow) {
      document.body.style.overflow = previousOverflow;
    } else {
      document.body.style.removeProperty('overflow');
    }
    previousOverflow = '';
  }

  function preparePanel(el) {
    if (!el || el.dataset.drawerInitialized === 'true') return;
    el.dataset.drawerInitialized = 'true';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    if (activeDrawer !== el) {
      el.setAttribute('aria-hidden', 'true');
    }
    if (!el.hasAttribute('tabindex')) {
      el.tabIndex = -1;
    }
  }

  function prepareDrawers() {
    document.querySelectorAll('.fme-drawer, [data-drawer]').forEach(preparePanel);
  }

  function closeDrawer(opts = {}) {
    if (!activeDrawer) return;

    const { restoreFocus = true, preserveScrollLock = false, immediate = false } = opts;
    const panel = activeDrawer;
    const backdrop = activeBackdrop;

    cancelOpenRafs();
    cancelPanelClose(panel);

    activeDrawer = null;
    activeBackdrop = null;

    panel.setAttribute('aria-hidden', 'true');
    panel.classList.remove('is-open');

    if (backdrop) {
      backdrop.removeEventListener('click', onBackdropClick);
      removeBackdrop(backdrop, immediate);
    }

    const finalizePanelHide = () => {
      cancelPanelClose(panel);
      if (activeDrawer !== panel) {
        panel.classList.add('hidden');
      }
    };

    if (immediate || _drwPrefersReducedMotion()) {
      finalizePanelHide();
    } else {
      const onEnd = (e) => {
        if (e.target !== panel || e.propertyName !== 'transform') return;
        finalizePanelHide();
      };
      panelCloseListeners.set(panel, onEnd);
      panel.addEventListener('transitionend', onEnd);
      panelCloseTimers.set(panel, setTimeout(finalizePanelHide, _drwPanelCloseFallbackMs));
    }

    if (!preserveScrollLock) {
      releaseScrollLock();
    }

    if (restoreFocus) {
      const targetFocus = previousFocus;
      previousFocus = null;
      if (targetFocus && typeof targetFocus.focus === 'function' && (typeof document.contains !== 'function' || document.contains(targetFocus))) {
        targetFocus.focus();
      }
    }
  }

  function onBackdropClick() {
    closeDrawer();
  }

  function openDrawer(panel) {
    if (destroyed || !panel || !document.body) return;

    // Evitar recrear backdrop huérfano si el mismo drawer ya está activo
    if (activeDrawer === panel) {
      return;
    }

    const switchingDrawer = Boolean(activeDrawer && activeDrawer !== panel);
    if (switchingDrawer) {
      closeDrawer({ restoreFocus: false, preserveScrollLock: true, immediate: true });
    }

    preparePanel(panel);
    cancelPanelClose(panel);

    if (!switchingDrawer) {
      const activeEl = document.activeElement;
      previousFocus = (activeEl && typeof activeEl.focus === 'function' && activeEl !== document.body)
        ? activeEl
        : null;
    }

    const backdrop = document.createElement('div');
    backdrop.className = 'fme-drawer-backdrop';
    backdrop.addEventListener('click', onBackdropClick);
    document.body.appendChild(backdrop);

    panel.classList.remove('hidden');
    panel.setAttribute('aria-hidden', 'false');

    activeDrawer = panel;
    activeBackdrop = backdrop;
    acquireScrollLock();

    const activate = () => {
      if (destroyed || activeDrawer !== panel) return;
      backdrop.classList.add('is-open');
      panel.classList.add('is-open');
      const focusable = _drwGetFocusable(panel);
      (focusable[0] || panel).focus();
    };

    if (_drwPrefersReducedMotion() || typeof requestAnimationFrame !== 'function') {
      activate();
    } else {
      cancelOpenRafs();
      openRaf1 = requestAnimationFrame(() => {
        openRaf1 = null;
        if (destroyed || activeDrawer !== panel) return;
        openRaf2 = requestAnimationFrame(() => {
          openRaf2 = null;
          activate();
        });
      });
    }
  }

  const onDocumentClick = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;

    const openTrigger = target.closest('[data-drawer-open]');
    if (openTrigger) {
      const targetId = openTrigger.getAttribute('data-drawer-open');
      if (targetId) {
        let panel = document.getElementById(targetId);
        if (!panel) {
          try {
            panel = document.querySelector(targetId);
          } catch (_) {
            panel = null;
          }
        }
        if (panel) {
          e.preventDefault();
          openDrawer(panel);
        }
      }
      return;
    }

    const closeTrigger = target.closest('[data-drawer-close]');
    if (closeTrigger && activeDrawer && activeDrawer.contains(closeTrigger)) {
      e.preventDefault();
      closeDrawer();
    }
  };

  const onDocumentKeyDown = (e) => {
    if (!activeDrawer) return;
    if (e.key === 'Escape') {
      e.preventDefault();
      closeDrawer();
      return;
    }
    if (e.key === 'Tab') {
      const focusable = _drwGetFocusable(activeDrawer);
      if (focusable.length === 0) {
        e.preventDefault();
        activeDrawer.focus();
        return;
      }
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
      }
    }
  };

  document.addEventListener('click', onDocumentClick);
  document.addEventListener('keydown', onDocumentKeyDown);
  document.addEventListener('contentUpdated', prepareDrawers);
  document.addEventListener('remoteContentUpdated', prepareDrawers);
  document.addEventListener('previewUpdated', prepareDrawers);

  prepareDrawers();

  const destroy = () => {
    if (destroyed) return;
    destroyed = true;
    closeDrawer({ restoreFocus: false, immediate: true });
    cancelOpenRafs();
    document.removeEventListener('click', onDocumentClick);
    document.removeEventListener('keydown', onDocumentKeyDown);
    document.removeEventListener('contentUpdated', prepareDrawers);
    document.removeEventListener('remoteContentUpdated', prepareDrawers);
    document.removeEventListener('previewUpdated', prepareDrawers);
    delete window.__fmeDrawerBound;
    if (_drwActiveController === controller) {
      _drwActiveController = null;
    }
  };

  const controller = {
    open: openDrawer,
    close: () => closeDrawer(),
    prepare: prepareDrawers,
    destroy
  };

  _drwActiveController = controller;
  return controller;
}
