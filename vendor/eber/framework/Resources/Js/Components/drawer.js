/**
 * Panel lateral deslizante (Drawer) accesible con overlay, bloqueo de scroll,
 * trampa de foco por teclado, soporte Escape y posiciones configurables.
 *
 * @function drawer
 * @description Controla paneles `.fme-drawer` / `[data-drawer]` abiertos mediante `[data-drawer-open="id"]`.
 *
 * @example
 * // HTML - Botón disparador y panel drawer derecho
 * <button type="button" data-drawer-open="filtros-drawer">Abrir filtros</button>
 * <aside id="filtros-drawer" class="fme-drawer hidden" data-drawer data-position="right">
 *   <button type="button" data-drawer-close>Cerrar</button>
 *   <p>Contenido del drawer</p>
 * </aside>
 *
 * @css .fme-drawer - Contenedor del panel lateral (`role="dialog"`)
 * @css .fme-drawer-backdrop - Overlay de fondo (generado)
 * @attribute data-drawer - Marca un elemento como panel drawer
 * @attribute data-drawer-open - ID del drawer a abrir al hacer clic
 * @attribute data-drawer-close - Cierra el drawer al hacer clic
 * @attribute data-position - Posición: `"right"` (default), `"left"`, `"top"`, `"bottom"`
 *
 * @returns {void}
 */
export function drawer() {
  if (typeof document === 'undefined') return;
  if (window.__fmeDrawerBound) return;
  window.__fmeDrawerBound = true;

  let activeDrawer = null;
  let activeBackdrop = null;
  let previousFocus = null;
  let previousOverflow = '';

  function getPanelStyles(position, isOpen) {
    const base = [
      'position:fixed',
      'z-index:99998',
      'background:var(--body, #ffffff)',
      'color:var(--text-primary, #111827)',
      'box-shadow:0 20px 50px rgba(0,0,0,0.28)',
      'overflow-y:auto',
      'padding:20px',
      'transition:transform 0.25s ease, opacity 0.2s ease'
    ];

    if (position === 'left') {
      base.push('top:0', 'bottom:0', 'left:0', 'width:min(380px, 92vw)', `transform:${isOpen ? 'translateX(0)' : 'translateX(-100%)'}`);
    } else if (position === 'top') {
      base.push('top:0', 'left:0', 'right:0', 'max-height:85vh', `transform:${isOpen ? 'translateY(0)' : 'translateY(-100%)'}`);
    } else if (position === 'bottom') {
      base.push('bottom:0', 'left:0', 'right:0', 'max-height:85vh', `transform:${isOpen ? 'translateY(0)' : 'translateY(100%)'}`);
    } else {
      base.push('top:0', 'bottom:0', 'right:0', 'width:min(380px, 92vw)', `transform:${isOpen ? 'translateX(0)' : 'translateX(100%)'}`);
    }

    return base.join(';');
  }

  function getFocusable(container) {
    return Array.from(container.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
      .filter((el) => el.offsetParent !== null);
  }

  function prepareDrawers() {
    document.querySelectorAll('.fme-drawer, [data-drawer]').forEach((el) => {
      if (el.dataset.drawerInitialized === 'true') return;
      el.dataset.drawerInitialized = 'true';
      const pos = (el.getAttribute('data-position') || 'right').toLowerCase();
      el.setAttribute('role', 'dialog');
      el.setAttribute('aria-modal', 'true');
      el.setAttribute('aria-hidden', 'true');
      el.tabIndex = -1;
      el.style.cssText = (el.style.cssText ? el.style.cssText + ';' : '') + getPanelStyles(pos, false);
    });
  }

  function closeDrawer() {
    if (!activeDrawer) return;
    const panel = activeDrawer;
    const backdrop = activeBackdrop;
    const pos = (panel.getAttribute('data-position') || 'right').toLowerCase();

    activeDrawer = null;
    activeBackdrop = null;

    panel.style.cssText = getPanelStyles(pos, false);
    panel.setAttribute('aria-hidden', 'true');
    panel.classList.remove('is-open');

    if (backdrop) {
      backdrop.style.opacity = '0';
      setTimeout(() => backdrop.remove(), 220);
    }

    setTimeout(() => {
      if (activeDrawer !== panel) {
        panel.classList.add('hidden');
      }
    }, 240);

    document.body.style.overflow = previousOverflow;
    if (previousFocus && typeof previousFocus.focus === 'function' && document.contains(previousFocus)) {
      previousFocus.focus();
    }
    previousFocus = null;
  }

  function openDrawer(panel) {
    if (!panel) return;
    if (activeDrawer && activeDrawer !== panel) {
      closeDrawer();
    }

    prepareDrawers();
    previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    previousOverflow = document.body.style.overflow;

    const pos = (panel.getAttribute('data-position') || 'right').toLowerCase();
    const backdrop = document.createElement('div');
    backdrop.className = 'fme-drawer-backdrop';
    backdrop.style.cssText = 'position:fixed;inset:0;z-index:99997;background:rgba(0,0,0,0.48);backdrop-filter:blur(2px);opacity:0;transition:opacity 0.2s ease;';
    backdrop.addEventListener('click', closeDrawer);
    document.body.appendChild(backdrop);

    panel.classList.remove('hidden');
    panel.classList.add('is-open');
    panel.setAttribute('aria-hidden', 'false');
    panel.style.cssText = getPanelStyles(pos, false);

    activeDrawer = panel;
    activeBackdrop = backdrop;
    document.body.style.overflow = 'hidden';

    requestAnimationFrame(() => {
      backdrop.style.opacity = '1';
      panel.style.cssText = getPanelStyles(pos, true);
      const focusable = getFocusable(panel);
      (focusable[0] || panel).focus();
    });
  }

  document.addEventListener('click', (e) => {
    const openTrigger = e.target.closest('[data-drawer-open]');
    if (openTrigger) {
      const targetId = openTrigger.getAttribute('data-drawer-open');
      if (targetId) {
        const panel = document.getElementById(targetId) || document.querySelector(targetId);
        if (panel) {
          e.preventDefault();
          openDrawer(panel);
        }
      }
      return;
    }

    const closeTrigger = e.target.closest('[data-drawer-close]');
    if (closeTrigger && activeDrawer && activeDrawer.contains(closeTrigger)) {
      e.preventDefault();
      closeDrawer();
    }
  });

  document.addEventListener('keydown', (e) => {
    if (!activeDrawer) return;
    if (e.key === 'Escape') {
      e.preventDefault();
      closeDrawer();
      return;
    }
    if (e.key === 'Tab') {
      const focusable = getFocusable(activeDrawer);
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
  });

  prepareDrawers();
  document.addEventListener('contentUpdated', prepareDrawers);
}
