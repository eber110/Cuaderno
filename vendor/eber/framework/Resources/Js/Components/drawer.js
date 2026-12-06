/**
 * @function drawer
 * @description Panel lateral o vertical deslizante accesible (`role="dialog"`, `aria-modal="true"`) con backdrop translúcido, bloqueo automático del scroll en `body`, trampa de foco por teclado (`Tab`/`Shift+Tab`), cierre con `Escape` y soporte de apertura desde cualquier borde (`right`, `left`, `top`, `bottom`).
 *
 * Funciona de forma declarativa mediante `[data-drawer-open="id-o-selector"]` y `[data-drawer-close]`, manteniendo un único panel activo a la vez: si se abre un segundo drawer mientras otro está abierto, realiza una transición limpia sin dejar backdrops huérfanos ni perder el bloqueo de scroll.
 *
 * Todos los estilos base en `Resources/Css/moduleJsStyle.css` están envueltos en `:where(.fme-drawer, [data-drawer])` y `:where(.fme-drawer-backdrop)` con especificidad `(0,0,0)`, permitiendo cambiar ancho (`width`), alto (`max-height`), padding o fondo con utilidades JIT sin `!important`.
 *
 * @note Marca el panel inicialmente con la clase `.hidden` para evitar destellos (FOUC) antes de abrirse; `drawer()` prepara atributos ARIA automáticamente al cargar y tras eventos `contentUpdated`, `remoteContentUpdated` y `previewUpdated`.
 * @note Respeta `prefers-reduced-motion: reduce` eliminando retardos de transición y devolviendo siempre el foco al disparador original al cerrarse.
 * @note El atributo `data-drawer-open` acepta tanto un `id` plano (`"filtros-drawer"`) como cualquier selector CSS válido (`"#miDrawer"`, `".drawer-carrito"`).
 *
 * @attribute data-drawer - (Requerido si no usas `.fme-drawer`) Marca un elemento `<aside>` o `<div>` como panel deslizante gestionado por `drawer()`.
 * @attribute data-drawer-open="id|#selector" - (Requerido en disparador) Se coloca en botones o enlaces para abrir el drawer cuyo `id` o selector CSS coincida al hacer clic.
 * @attribute data-drawer-close - (Opcional) Colócalo en cualquier botón "X", "Cancelar" o enlace dentro del drawer activo para cerrarlo con restauración de foco.
 * @attribute data-position="right|left|top|bottom" - (Opcional, defecto: "right") Define desde qué borde de la pantalla se desliza el panel. Usa `"right"` para filtros/carritos, `"left"` para navegación lateral, `"bottom"` para hojas móviles (*bottom-sheet*) y `"top"` para buscadores o avisos globales.
 * @attribute data-drawer-initialized="true" - (Automático, generado en runtime) Indica que el panel ya recibió `role="dialog"`, `aria-modal="true"` y `tabindex="-1"`.
 *
 * @css .fme-drawer - Clase base del panel deslizante (`position: fixed`, ancho por defecto `min(380px, 92vw)` en laterales o `max-height: 85vh` en `top`/`bottom`).
 * @css .fme-drawer-backdrop - Overlay de fondo oscuro con desenfoque creado automáticamente en `document.body` al abrir un drawer (estado visible `.is-open`).
 * @css .is-open - Clase añadida al panel y al backdrop cuando están activos y desplegados.
 * @css .hidden - Clase inicial recomendada en HTML para mantener oculto el panel cerrado (restaurada automáticamente al finalizar la transición de cierre).
 *
 * @cssvar --body - (Defecto: #ffffff) Color de fondo base del panel `.fme-drawer`.
 * @cssvar --text-primary - (Defecto: #111827) Color de texto base dentro del drawer.
 *
 * @method drawer() - Inicializa los listeners delegados globales, prepara paneles existentes y retorna `{ open, close, prepare, destroy }`.
 * @method controller.open(panelEl) - Abre programáticamente un nodo DOM de drawer específico (cerrando cualquier otro abierto si aplica).
 * @method controller.close() - Cierra el drawer activo con animación y devuelve el foco al elemento previo.
 * @method controller.prepare() - Re-escanea el DOM para asignar atributos ARIA a paneles `.fme-drawer` / `[data-drawer]` recién agregados.
 * @method controller.destroy() - Cierra el panel activo inmediatamente, limpia listeners globales y libera `window.__fmeDrawerBound`.
 *
 * @event contentUpdated - [escucha] Prepara automáticamente nuevos paneles `[data-drawer]` inyectados en el DOM.
 * @event remoteContentUpdated - [escucha] Prepara paneles `[data-drawer]` cargados mediante `remoteContent`.
 * @event previewUpdated - [escucha] Re-prepara paneles al actualizar vistas parciales o Studio.
 *
 * @example
 * <!-- Drawers laterales (filtros derecho y menú izquierdo) con cabecera y botones de cierre -->
 * <!-- @desc Estructura multi-panel completa mostrando disparadores, cierre interno con data-drawer-close y posiciones izquierda/derecha. -->
 * <div class="flex-row gap10">
 *   <button type="button" class="p10 br8 back2" data-drawer-open="navDrawer">Menú lateral</button>
 *   <button type="button" class="p10 br8 back6 textw" data-drawer-open="filtrosDrawer">Filtros (3)</button>
 * </div>
 *
 * <aside id="navDrawer" class="fme-drawer hidden flex-column gap15" data-drawer data-position="left">
 *   <div class="flex-row space-between center-v">
 *     <strong>Navegación</strong>
 *     <button type="button" data-drawer-close aria-label="Cerrar menú">✕</button>
 *   </div>
 *   <nav class="flex-column gap10">
 *     <a href="/productos">Productos</a>
 *     <a href="/ofertas">Ofertas</a>
 *     <a href="/cuenta">Mi cuenta</a>
 *   </nav>
 * </aside>
 *
 * <aside id="filtrosDrawer" class="fme-drawer hidden flex-column gap15" data-drawer data-position="right">
 *   <div class="flex-row space-between center-v">
 *     <strong>Filtrar catálogo</strong>
 *     <button type="button" data-drawer-close aria-label="Cerrar filtros">✕</button>
 *   </div>
 *   <p>Opciones de filtrado...</p>
 *   <button type="button" class="back6 textw p10 br8" data-drawer-close>Aplicar filtros</button>
 * </aside>
 *
 * @example
 * <!-- Hoja inferior móvil (bottom-sheet) y panel superior con utilidades JIT -->
 * <!-- @desc Usa data-position="bottom" o "top" y sobrescribe ancho/fondo mediante clases JIT sin !important. -->
 * <button type="button" data-drawer-open="#sheetOpciones">Opciones rápidas</button>
 * <aside id="sheetOpciones" class="fme-drawer hidden back1 br15 p25" data-drawer data-position="bottom">
 *   <div class="flex-row space-between mb15">
 *     <span class="bold700 x18">Compartir documento</span>
 *     <button type="button" data-drawer-close>Cerrar</button>
 *   </div>
 *   <div class="flex-row gap15">
 *     <button type="button" class="p10 br8 border1">Copiar enlace</button>
 *     <button type="button" class="p10 br8 border1">Exportar PDF</button>
 *   </div>
 * </aside>
 *
 * @example
 * // Apertura y cierre programático con la API del controlador
 * // @desc Abre un drawer dinámicamente tras una validación o evento JS y ciérralo al completar el guardado.
 * const drawerCtrl = drawer();
 * const cartPanel = document.getElementById('carritoDrawer');
 *
 * document.getElementById('btnAgregarCarrito')?.addEventListener('click', () => {
 *   drawerCtrl?.open(cartPanel);
 * });
 *
 * @returns {{ open: Function, close: Function, prepare: Function, destroy: Function }|null} Controlador singleton o `null` fuera del navegador.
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
    hasScrollLock = true;
    if (window.FmeUi && typeof window.FmeUi.acquireScrollLock === 'function') {
      window.FmeUi.acquireScrollLock('fme-drawer');
      return;
    }
    previousOverflow = document.body.style.overflow || '';
    document.body.style.overflow = 'hidden';
  }

  function releaseScrollLock() {
    if (!document.body || !hasScrollLock) return;
    hasScrollLock = false;
    if (window.FmeUi && typeof window.FmeUi.releaseScrollLock === 'function') {
      window.FmeUi.releaseScrollLock('fme-drawer');
      return;
    }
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
