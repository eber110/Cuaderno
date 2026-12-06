/**
 * @function adjustSizeHeight
 * @description Calcula y sincroniza en tiempo real la variable CSS `--fme-size-height` sobre todos los elementos `.size-height`, ajustando su alto al viewport (`100dvh` con fallback a `window.innerHeight`) y descontando opcionalmente la altura exacta de un elemento de referencia como una barra de navegación o header.
 *
 * La altura no se escribe directamente sobre `element.style.height`, sino sobre `--fme-size-height` consumida por `:where(.size-height)` en `Resources/Css/moduleJsStyle.css`. Esto permite que utilidades responsive de la vista (por ejemplo `.h-sml-100`, `.h-auto` o `min-height`) ganen siempre en cascada sin `!important`.
 *
 * Utiliza un `ResizeObserver` compartido sobre los menús/headers referenciados y agrupa las mediciones en dos fases (lectura de `offsetHeight` → escritura de variable) dentro de `requestAnimationFrame` para evitar *layout thrashing*.
 *
 * @note Re-calcula automáticamente en `resize`, `load`, `DOMContentLoaded`, `contentUpdated` y `remoteContentUpdated`, además de observar cambios de altura del menú con `ResizeObserver`.
 * @note Si especificas tanto `data-size-subtract` como `.size-height[selector]`, tiene prioridad el atributo `data-size-subtract`.
 * @note En navegadores modernos usa `100dvh` (`calc(100dvh - Xpx)`) para adaptarse automáticamente a la barra de direcciones móvil; en navegadores antiguos calcula píxeles exactos con `window.innerHeight`.
 *
 * @attribute data-size-subtract=".selector|#id" - (Opcional) Selector CSS del elemento (navbar, header, banner) cuya `offsetHeight` se restará a `100dvh`. Recomendado cuando el selector contiene caracteres especiales o prefieres HTML estándar frente a corchetes en clases.
 *
 * @css .size-height - Clase activadora obligatoria (`height: var(--fme-size-height, 100vh); height: var(--fme-size-height, 100dvh);` en `:where(.size-height)`).
 * @css .size-height[clase-o-id] - Sintaxis abreviada por clase para descontar la altura de otro elemento (ej. `.size-height[main-navbar]` busca `.main-navbar`, y `.size-height[#topHeader]` busca `#topHeader`).
 *
 * @cssvar --fme-size-height - (Calculada automáticamente) Variable CSS escrita en cada `.size-height` con `100dvh` o `calc(100dvh - <altura>px)` según corresponda.
 *
 * @method adjustSizeHeight() - Aplica las alturas iniciales, enlaza listeners/ResizeObserver singleton y devuelve `{ refresh, update, destroy }`.
 * @method controller.refresh() - Agenda un recálculo optimizado con `requestAnimationFrame` (útil tras insertar un nuevo header o sección dinámica).
 * @method controller.update() - Ejecuta el cálculo lectura→escritura de forma síncrona e inmediata.
 * @method controller.destroy() - Desconecta el `ResizeObserver`, cancela `rAF` pendientes y remueve todos los listeners globales.
 *
 * @event contentUpdated - [escucha] Recalcula alturas cuando se inyecta contenido nuevo en el DOM.
 * @event remoteContentUpdated - [escucha] Recalcula alturas cuando `remoteContent` reemplaza una sección vía AJAX.
 *
 * @example
 * <!-- Hero a pantalla completa restando navbar y sobreescribible en móvil -->
 * <!-- @desc Ajusta la sección principal al alto restante debajo del header en escritorio y deja altura automática en móvil con utilidad JIT. -->
 * <header id="mainHeader" class="p15 back1">Barra de navegación</header>
 * <section class="size-height h-sml-auto flex-column center-center p20" data-size-subtract="#mainHeader">
 *   <h1>Sección ajustada al viewport</h1>
 *   <p>En móviles .h-sml-auto sobrescribe --fme-size-height sin !important.</p>
 * </section>
 *
 * @example
 * // Sintaxis abreviada .size-height[selector] y activación en jsConfig.json
 * // @desc Descuenta automáticamente la altura de .navbar-top usando la notación de corchetes en la clase HTML.
 * // HTML:
 * // <nav class="navbar-top">...</nav>
 * // <main class="size-height size-height[navbar-top]"></main>
 *
 * // jsConfig.json:
 * {
 *   "functions": {
 *     "defer": {
 *       "adjustSizeHeight": []
 *     }
 *   }
 * }
 *
 * @example
 * // Recálculo manual tras animaciones de cabecera o limpieza en SPA
 * // @desc Llama a refresh() después de expandir un banner superior o destroy() al desmontar la página.
 * const sizeCtrl = adjustSizeHeight();
 * document.getElementById('toggleBannerBtn')?.addEventListener('click', () => {
 *   document.getElementById('promoBanner')?.classList.toggle('hidden');
 *   sizeCtrl?.refresh();
 * });
 *
 * @returns {{ refresh: Function, update: Function, destroy: Function }|null} Controlador singleton o `null` fuera del navegador.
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
