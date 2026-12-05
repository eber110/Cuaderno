/**
 * Ajuste dinámico de altura respecto al viewport o restando un elemento (ej. menú/navbar).
 *
 * @function adjustSizeHeight
 * @description Calcula y sincroniza en tiempo real la variable `--fme-size-height` en los elementos `.size-height`,
 *              descontando opcionalmente la altura de un elemento vía `.size-height[clase-menu]`
 *              o `data-size-subtract=".selector"` con `100dvh`, `ResizeObserver` compartido y prioridad CSS de vista.
 *
 * @example
 * // HTML - Altura completa o descontando cabecera
 * <div class="size-height">Contenido a altura completa</div>
 * <div class="size-height size-height[menu-principal]">Contenido restando altura del menú</div>
 * <div class="size-height h-sml-100" data-size-subtract="#header">En móvil gana .h-sml-100</div>
 *
 * @css .size-height - Contenedor con altura dinámica (`:where(.size-height)` en CSS base)
 * @css .size-height[selector] - Descuenta automáticamente la altura del selector indicado
 * @attribute data-size-subtract - Selector CSS del elemento cuya altura se restará al viewport
 *
 * @returns {{ refresh: Function, update: Function, destroy: Function }|null}
 */

let _ashObservedMenus = typeof WeakSet !== 'undefined' ? new WeakSet() : null;
let _ashMenuObserver = null;
let _ashRafId = null;
let _ashActiveController = null;
let _ashDvhSupported = null;

function _ashSupportsDvh() {
  if (_ashDvhSupported !== null) {
    return _ashDvhSupported;
  }
  _ashDvhSupported = typeof CSS !== 'undefined'
    && typeof CSS.supports === 'function'
    && CSS.supports('height', '100dvh');
  return _ashDvhSupported;
}

function _ashResolveMenuSelector(element) {
  const dataTarget = element.getAttribute('data-size-subtract');
  if (dataTarget && dataTarget.trim() !== '') {
    return dataTarget.trim();
  }

  const classAttr = element.getAttribute('class') || '';
  const match = classAttr.match(/size-height\[([^\]]+)\]/);
  if (match && match[1]) {
    const raw = match[1].trim();
    return raw.startsWith('.') || raw.startsWith('#') ? raw : `.${raw}`;
  }

  return null;
}

function _ashQueryMenu(menuSelector) {
  if (!menuSelector) return null;
  try {
    return document.querySelector(menuSelector);
  } catch (_) {
    return null;
  }
}

function _ashObserveMenu(menuElement) {
  if (!menuElement || typeof ResizeObserver === 'undefined') return;
  if (_ashObservedMenus && _ashObservedMenus.has(menuElement)) return;

  if (!_ashMenuObserver) {
    _ashMenuObserver = new ResizeObserver((entries) => {
      for (let i = 0; i < entries.length; i++) {
        const target = entries[i]?.target;
        if (target && !target.isConnected && _ashMenuObserver) {
          _ashMenuObserver.unobserve(target);
        }
      }
      _ashScheduleApply();
    });
  }

  _ashMenuObserver.observe(menuElement);
  if (_ashObservedMenus) {
    _ashObservedMenus.add(menuElement);
  }
}

function _ashApplyHeights() {
  if (typeof document === 'undefined') return;
  const elements = document.querySelectorAll('.size-height');
  if (elements.length === 0) return;

  const supportsDvh = _ashSupportsDvh();
  const viewportHeight = typeof window !== 'undefined' ? (window.innerHeight || 0) : 0;

  // Fase 1: Lectura agrupada (evita reflows intercalados)
  const menuHeightCache = new Map();
  const measurements = [];

  for (let i = 0; i < elements.length; i++) {
    const element = elements[i];
    const menuSelector = _ashResolveMenuSelector(element);
    let menuHeight = 0;

    if (menuSelector) {
      if (menuHeightCache.has(menuSelector)) {
        menuHeight = menuHeightCache.get(menuSelector);
      } else {
        const menuElement = _ashQueryMenu(menuSelector);
        menuHeight = menuElement ? Math.round(menuElement.offsetHeight || 0) : 0;
        menuHeightCache.set(menuSelector, menuHeight);
        _ashObserveMenu(menuElement);
      }
    }

    const targetHeight = menuSelector
      ? (supportsDvh
          ? `calc(100dvh - ${menuHeight}px)`
          : `${Math.max(0, viewportHeight - menuHeight)}px`)
      : (supportsDvh ? '100dvh' : `${viewportHeight}px`);

    measurements.push({ element, targetHeight });
  }

  // Fase 2: Escritura agrupada solo cuando cambia el valor
  for (let i = 0; i < measurements.length; i++) {
    const { element, targetHeight } = measurements[i];
    if (element.style.getPropertyValue('--fme-size-height') !== targetHeight) {
      element.style.setProperty('--fme-size-height', targetHeight);
    }
  }
}

function _ashScheduleApply() {
  if (typeof requestAnimationFrame !== 'function') {
    _ashApplyHeights();
    return;
  }
  if (_ashRafId !== null) {
    return;
  }
  _ashRafId = requestAnimationFrame(() => {
    _ashRafId = null;
    _ashApplyHeights();
  });
}

export function adjustSizeHeight() {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }

  _ashApplyHeights();

  if (_ashActiveController) {
    return _ashActiveController;
  }

  let destroyed = false;

  const onSchedule = () => {
    if (!destroyed) {
      _ashScheduleApply();
    }
  };

  window.__fmeAdjustSizeHeightBound = true;
  window.addEventListener('resize', onSchedule, { passive: true });
  window.addEventListener('load', onSchedule, { once: true });
  document.addEventListener('contentUpdated', onSchedule);
  document.addEventListener('remoteContentUpdated', onSchedule);

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', onSchedule, { once: true });
  }

  const destroy = () => {
    if (destroyed) return;
    destroyed = true;

    if (_ashRafId !== null && typeof cancelAnimationFrame === 'function') {
      cancelAnimationFrame(_ashRafId);
      _ashRafId = null;
    }

    if (_ashMenuObserver) {
      _ashMenuObserver.disconnect();
      _ashMenuObserver = null;
    }
    _ashObservedMenus = typeof WeakSet !== 'undefined' ? new WeakSet() : null;

    window.removeEventListener('resize', onSchedule);
    window.removeEventListener('load', onSchedule);
    document.removeEventListener('contentUpdated', onSchedule);
    document.removeEventListener('remoteContentUpdated', onSchedule);
    document.removeEventListener('DOMContentLoaded', onSchedule);
    delete window.__fmeAdjustSizeHeightBound;

    if (_ashActiveController === controller) {
      _ashActiveController = null;
    }
  };

  const controller = {
    refresh: _ashScheduleApply,
    update: _ashApplyHeights,
    destroy
  };

  _ashActiveController = controller;
  return controller;
}
