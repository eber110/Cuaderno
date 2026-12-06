/**
 * @function sidebar
 * @description Implementa un sidebar `position: sticky` bidireccional para elementos marcados con `data-sticky="true"`. A diferencia del sticky CSS estándar, cuando la barra lateral es más alta que la ventana (`elementHeight + topGap + bottomGap > innerHeight`), se desplaza suavemente en sincronía con la dirección del scroll para que el usuario pueda ver tanto la parte superior como el final del sidebar sin quedar cortado.
 *
 * En dispositivos móviles (cuando el ancho es menor o igual a `data-mobile-width`), desactiva el modo sticky usando `removeProperty('position'|'top'|'height')` sin destruir otros estilos inline del usuario ni generar cálculos `NaN` en el scroll.
 *
 * Utiliza `requestAnimationFrame` en el evento `scroll` y `matchMedia` en `resize`, además de limpiar automáticamente sus listeners al llamar a `destroy()`.
 *
 * @note El contenedor padre directo (por ejemplo un layout `grid` o `flex` con `align-items: start` o columna lateral) debe permitir que el sidebar tenga espacio vertical para desplazarse; si el padre tiene `overflow: hidden`, `position: sticky` no funcionará en el navegador.
 * @note Usa `data-top-gap="auto"` para calcular dinámicamente la distancia superior inicial desde `getBoundingClientRect().top` (ideal debajo de una cabecera fija o relativa).
 * @note Escucha `contentUpdated`, `remoteContentUpdated` y `previewUpdated` para enlazar nuevos elementos `[data-sticky="true"]` cargados dinámicamente.
 *
 * @attribute data-sticky="true" - (Requerido) Activa el comportamiento sticky bidireccional sobre el elemento `<aside>` o contenedor lateral.
 * @attribute data-top-gap="20|auto" - (Opcional, defecto: "0") Margen superior en píxeles respecto al borde superior de la ventana mientras está fijo, o `"auto"` para usar la posición vertical inicial del elemento.
 * @attribute data-bottom-gap="20" - (Opcional, defecto: "0") Margen inferior en píxeles respecto al borde inferior del viewport cuando el sidebar es más alto que la pantalla y llega al fondo.
 * @attribute data-mobile-width="768" - (Opcional, defecto: "0") Ancho máximo del viewport en píxeles por debajo o igual al cual se desactiva el sticky (`<= 768px` vuelve al flujo normal). Con `"0"` permanece activo en cualquier ancho.
 *
 * @method sidebar() - Inicializa todos los elementos `[data-sticky="true"]` del documento y retorna `{ refresh, destroy }`.
 * @method controller.refresh() - Re-escanea el DOM para inicializar sidebars añadidos dinámicamente.
 * @method controller.destroy() - Desconecta listeners de `scroll`/`resize`/eventos dinámicos y limpia los estilos `position`, `top` y `height` aplicados.
 *
 * @event contentUpdated - [escucha] Ejecuta `refresh()` tras insertar contenido dinámico en el DOM.
 * @event remoteContentUpdated - [escucha] Ejecuta `refresh()` cuando `remoteContent` cambia de sección.
 * @event previewUpdated - [escucha] Ejecuta `refresh()` al actualizar vistas parciales.
 *
 * @example
 * <!-- Layout completo de 2 columnas con sidebar sticky bidireccional y contenido largo -->
 * <!-- @desc El aside permanece fijo con 20px de margen superior/inferior y vuelve al flujo normal en <= 768px. -->
 * <div class="grid col-12 gap20 p20">
 *   <aside class="col-span-4 back1 p20 br12 border1"
 *          data-sticky="true"
 *          data-top-gap="20"
 *          data-bottom-gap="20"
 *          data-mobile-width="768">
 *     <h3 class="bold700 mb10">Filtros y Categorías</h3>
 *     <ul class="flex-column gap8">
 *       <li><a href="#electronica">Electrónica</a></li>
 *       <li><a href="#hogar">Hogar y Oficina</a></li>
 *       <li><a href="#accesorios">Accesorios</a></li>
 *     </ul>
 *   </aside>
 *   <main class="col-span-8 flex-column gap20">
 *     <article class="p25 back1 br12 border1">Sección principal 1 (contenido extenso)...</article>
 *     <article class="p25 back1 br12 border1">Sección principal 2 (contenido extenso)...</article>
 *     <article class="p25 back1 br12 border1">Sección principal 3 (contenido extenso)...</article>
 *   </main>
 * </div>
 *
 * @example
 * <!-- Sidebar debajo de una cabecera fija usando data-top-gap="auto" -->
 * <!-- @desc Calcula automáticamente la distancia inicial respecto al tope del viewport y desactiva sticky en tablets/móviles <= 992px. -->
 * <aside class="p15 back1 br10" data-sticky="true" data-top-gap="auto" data-bottom-gap="24" data-mobile-width="992">
 *   <nav class="flex-column gap10">
 *     <a href="#intro">1. Introducción</a>
 *     <a href="#instalacion">2. Instalación</a>
 *     <a href="#api">3. Referencia API</a>
 *   </nav>
 * </aside>
 *
 * @example
 * // Inicialización en jsConfig.json y limpieza manual en SPA
 * // @desc Activa sidebar() en defer sin argumentos o gestiona su ciclo de vida con refresh() y destroy().
 * // jsConfig.json: { "functions": { "defer": { "sidebar": [] } } }
 *
 * const sbCtrl = sidebar();
 * // Tras inyectar una vista nueva con otro sidebar:
 * // sbCtrl.refresh();
 * // Al desmontar la vista:
 * // sbCtrl.destroy();
 *
 * @returns {{ refresh: Function, destroy: Function }} Controlador singleton del sidebar sticky.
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
