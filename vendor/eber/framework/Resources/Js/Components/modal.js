/**
 * @function modal
 * @description Sistema de ventanas modales accesibles (`role="dialog"`, `aria-modal="true"`) activado declarativamente mediante `.modal-btn`. Al hacer clic en un disparador `.modal-btn`, toma su elemento hermano siguiente (`nextElementSibling`), mueve sus nodos hijos al overlay sin clonar ni duplicar `id`s y los restaura exactamente a su origen al cerrarse.
 *
 * Gestiona bloqueo de scroll en `<html>` y `<body>`, trampa de foco por teclado (`Tab`/`Shift+Tab`), cierre con `Escape` sobre la capa superior (soporta modales apilados), clic en el fondo lateral y limpieza automática si un overlay se elimina externamente del DOM. Tras abrirse, dispara `contentUpdated` para activar componentes anidados dentro del modal.
 *
 * Sus estilos base en `Resources/Css/moduleJsStyle.css` están envueltos en `:where(.modal-overlay)` y `:where(.modal-content-area)` con variables `--modal-*`, preservando todas las clases JIT de superficie (`.back1`, `.p25`, `.br15`, `.wpx500`) del contenedor oculto original.
 *
 * @note El nodo oculto del contenido DEBE ser el hermano inmediatamente siguiente (`nextElementSibling`) del botón `.modal-btn` y llevar `.hidden` (o `.d-none` / `.hide` / `.is-hidden`) para permanecer oculto en la vista.
 * @note Como mueve los nodos reales en lugar de clonar HTML, los formularios, eventos JS e `id`s dentro del modal conservan su estado y no se duplican en el documento.
 * @note `.modal-content-area` usa `pointer-events: none` mientras sus hijos usan `pointer-events: auto` para que los clics fuera de la tarjeta cierren el modal (salvo que uses `.modal-static` o `data-close-backdrop="false"`).
 *
 * @attribute data-close-backdrop="true|false" - (Opcional en `.modal-btn`, defecto: "true") Define `"false"` para impedir cerrar el modal al hacer clic fuera de la tarjeta (útil en formularios críticos; también soporta el alias `data-close-on-backdrop="false"` o la clase `.modal-static`).
 * @attribute data-animated="true|false" - (Automático en `.modal-overlay`) Indica si la instancia del overlay está utilizando animación GSAP de entrada/salida.
 *
 * @css .modal-btn - Clase activadora en el botón o elemento que abre el modal contenido en su hermano HTML inmediato.
 * @css .modal-btn.animated - Activa animación GSAP de escala, desplazamiento y opacidad al abrir y cerrar (respeta `prefers-reduced-motion`).
 * @css .modal-btn.darken - Oscurece el fondo del overlay sin aplicar `backdrop-filter: blur(...)` (añade `.darken` a `.modal-overlay`).
 * @css .modal-btn.modal-static - Impide el cierre al hacer clic sobre el overlay (equivale a `data-close-backdrop="false"`).
 * @css .modal-close-button - Colócala en cualquier botón "Cancelar", enlace o icono "X" dentro del contenido del modal para cerrarlo al hacer clic respetando la animación GSAP y devolviendo el foco al disparador.
 * @css .modal-overlay - Overlay fijo de pantalla completa (`role="dialog"`) generado en `document.body`.
 * @css .modal-content-area - Contenedor flex de centrado dentro del overlay que delega clics laterales hacia el backdrop.
 * @css .modal-source-surface - Envoltorio interno creado automáticamente cuando el nodo origen tiene clases de superficie (`.back1`, `.br15`, `.p20`, etc.) para preservar su diseño exacto.
 * @css .modal-title - Selector reconocido junto a `h1`..`h3` para asignar automáticamente `aria-label` accesible al diálogo.
 *
 * @cssvar --modal-padding - (Defecto: 0) Espaciado interior alrededor del contenido dentro de `.modal-overlay` (útil en móvil, ej. `16px`).
 * @cssvar --modal-overlay-bg - (Defecto: rgba(14, 33, 60, 0.2)) Color de fondo translúcido del overlay estándar.
 * @cssvar --modal-overlay-blur - (Defecto: blur(5px)) Desenfoque de fondo aplicado al overlay estándar cuando no lleva `.darken`.
 * @cssvar --modal-overlay-darken-bg - (Defecto: rgba(0, 0, 0, 0.5)) Color de fondo del overlay cuando se usa la variante `.darken`.
 * @cssvar --modal-z - (Defecto: 99999) Nivel `z-index` del overlay modal.
 *
 * @method modal() - Registra la delegación global de apertura/cierre/teclado y retorna `{ closeAll }` para cerrar todos los modales abiertos.
 * @method controller.closeAll() - Cierra programáticamente todos los `.modal-overlay` actualmente abiertos en la página.
 *
 * @event contentUpdated - [emite] Disparado en `document` tras insertar el contenido en `.modal-overlay` para inicializar componentes internos (sliders, tabs, inputs, etc.).
 *
 * @requires gsap - GreenSock Animation Platform (opcional; solo requerida cuando `.modal-btn` lleva la clase `.animated`).
 *
 * @example
 * <!-- Modal completo con cabecera, cuerpo, formulario y botón de cierre -->
 * <!-- @desc Estructura real con .modal-btn, nodo hermano .hidden, utilidades JIT de superficie y .modal-close-button. -->
 * <button type="button" class="modal-btn animated back6 textw p10 pl20 pr20 br10">
 *   Nuevo cliente
 * </button>
 * <div class="hidden wpx500 back1 p25 br15 shadow">
 *   <div class="flex-row space-between center-v mb15">
 *     <h2 class="modal-title x20 bold700">Registrar cliente</h2>
 *     <button type="button" class="modal-close-button p5 br50 border1" aria-label="Cerrar">✕</button>
 *   </div>
 *   <form method="POST" action="/clientes" class="flex-column gap12">
 *     <input type="text" name="nombre" class="w100 p10 br8 border1" placeholder="Nombre completo" required>
 *     <input type="email" name="email" class="w100 p10 br8 border1" placeholder="correo@empresa.com" required>
 *     <div class="flex-row end gap10 mt10">
 *       <button type="button" class="modal-close-button p10 br8 border1">Cancelar</button>
 *       <button type="submit" class="back6 textw p10 pl20 pr20 br8">Guardar cliente</button>
 *     </div>
 *   </form>
 * </div>
 *
 * @example
 * <!-- Modal estático oscuro (sin cierre por clic lateral) y cierre programático -->
 * <!-- @desc Usa .darken y .modal-static para flujos obligatorios y closeAll() tras finalizar una petición AJAX. -->
 * <button type="button" class="modal-btn animated darken modal-static" data-close-backdrop="false">
 *   Confirmar suscripción
 * </button>
 * <div class="hidden wpx420 back1 p20 br12">
 *   <h3 class="mb10">Pago requerido</h3>
 *   <p class="mb15">Completa los datos para continuar.</p>
 *   <button type="button" id="btnConfirmarModal" class="back6 textw p10 br8">Finalizar</button>
 *   <button type="button" class="modal-close-button p10 br8">Cancelar</button>
 * </div>
 *
 * @example
 * // Personalización CSS de variables del overlay y cierre global desde JS
 * // @desc Ajusta el desenfoque, padding responsive y cierra todos los modales abiertos después de un guardado remoto.
 * :root {
 *   --modal-padding: 16px;
 *   --modal-overlay-bg: rgba(15, 23, 42, 0.45);
 *   --modal-overlay-blur: blur(8px);
 *   --modal-z: 100000;
 * }
 *
 * // En JavaScript:
 * const modalCtrl = modal();
 * // Al completar una operación asíncrona:
 * // modalCtrl?.closeAll();
 *
 * @returns {{ closeAll: Function }|void} Controlador con método `closeAll()` o `undefined` fuera del navegador.
 */

const _modalAnimConfig = {
  duration: 0.35,
  ease: 'power2.out',
  easeClose: 'power2.in'
};

const _modalHiddenClasses = new Set(['hidden', 'd-none', 'hide', 'is-hidden']);
const _modalLayoutOnlyClasses = new Set([
  'w100', 'flex', 'flex-row', 'flex-column', 'column-direction', 'row-direction',
  'center-center', 'center-start', 'center-end', 'center-between', 'wrap'
]);
const _modalFocusableSelector = [
  'a[href]',
  'area[href]',
  'button:not([disabled]):not([tabindex="-1"])',
  'input:not([disabled]):not([type="hidden"]):not([tabindex="-1"])',
  'select:not([disabled]):not([tabindex="-1"])',
  'textarea:not([disabled]):not([tabindex="-1"])',
  'summary',
  '[tabindex]:not([tabindex="-1"])',
  '[contenteditable="true"]'
].join(', ');

const _modalOverlayState = new WeakMap();
const _modalSourceToOverlay = new WeakMap();
const _modalTrackedOverlays = new Set();

let _modalPrevBodyOverflow = null;
let _modalPrevHtmlOverflow = null;
let _modalScrollLocked = false;
let _modalReducedMotionMql = null;
let _modalDomObserver = null;

function _modalGetGsap() {
  if (typeof window !== 'undefined' && typeof window.gsap !== 'undefined') {
    return window.gsap;
  }
  if (typeof gsap !== 'undefined') {
    return gsap;
  }
  return null;
}

function _modalPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_modalReducedMotionMql) {
    _modalReducedMotionMql = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return Boolean(_modalReducedMotionMql && _modalReducedMotionMql.matches);
}

function _modalLockBodyScroll() {
  if (typeof document === 'undefined' || !document.body || _modalScrollLocked) {
    return;
  }
  const htmlEl = document.documentElement;
  if (htmlEl && htmlEl.style) {
    _modalPrevHtmlOverflow = htmlEl.style.overflow;
    htmlEl.style.overflow = 'hidden';
  }
  _modalPrevBodyOverflow = document.body.style.overflow;
  document.body.style.overflow = 'hidden';
  _modalScrollLocked = true;
}

function _modalUnlockBodyScrollIfIdle() {
  if (typeof document === 'undefined' || !document.body || !_modalScrollLocked) {
    return;
  }
  if (document.querySelector('.modal-overlay')) {
    return;
  }
  const htmlEl = document.documentElement;
  if (htmlEl && htmlEl.style) {
    htmlEl.style.overflow = _modalPrevHtmlOverflow !== null ? _modalPrevHtmlOverflow : '';
  }
  document.body.style.overflow = _modalPrevBodyOverflow !== null ? _modalPrevBodyOverflow : '';
  _modalPrevHtmlOverflow = null;
  _modalPrevBodyOverflow = null;
  _modalScrollLocked = false;
}

function _modalStartRemovalObserver() {
  if (
    _modalDomObserver ||
    typeof MutationObserver !== 'function' ||
    typeof document === 'undefined' ||
    !document.body
  ) {
    return;
  }

  _modalDomObserver = new MutationObserver(() => {
    for (const overlay of Array.from(_modalTrackedOverlays)) {
      if (!overlay.isConnected) {
        _modalFinalizeCleanup(overlay, false);
      }
    }
    if (_modalTrackedOverlays.size === 0 && _modalDomObserver) {
      _modalDomObserver.disconnect();
      _modalDomObserver = null;
      _modalUnlockBodyScrollIfIdle();
    }
  });

  _modalDomObserver.observe(document.body, { childList: true });
}

function _modalRestoreSourceContent(state) {
  if (!state || state.restored) return;
  state.restored = true;

  const { sourceElement, hostElement } = state;
  if (sourceElement && hostElement) {
    while (hostElement.firstChild) {
      sourceElement.appendChild(hostElement.firstChild);
    }
  }
  if (sourceElement) {
    _modalSourceToOverlay.delete(sourceElement);
  }
}

function _modalFinalizeCleanup(overlay, removeNode = true) {
  if (!overlay) return;
  const state = _modalOverlayState.get(overlay);

  _modalTrackedOverlays.delete(overlay);

  if (state) {
    _modalRestoreSourceContent(state);
    _modalOverlayState.delete(overlay);
  }

  if (removeNode && overlay.parentNode) {
    overlay.remove();
  }

  if (_modalTrackedOverlays.size === 0 && _modalDomObserver) {
    _modalDomObserver.disconnect();
    _modalDomObserver = null;
  }

  _modalUnlockBodyScrollIfIdle();

  if (state && state.previousFocus && state.previousFocus.isConnected && typeof state.previousFocus.focus === 'function') {
    try {
      state.previousFocus.focus({ preventScroll: true });
    } catch (_) {
      state.previousFocus.focus();
    }
  }
}

function _modalPrepareOpeningAnimation(overlay, content) {
  const gsapLib = _modalGetGsap();
  if (!gsapLib || _modalPrefersReducedMotion()) return false;

  overlay.dataset.animating = 'true';
  if (typeof gsapLib.set === 'function') {
    gsapLib.set(overlay, { opacity: 0 });
    if (content) {
      gsapLib.set(content, { opacity: 0, scale: 0.9, y: 20 });
    }
  }
  return true;
}

function _modalAnimateOpen(overlay, content) {
  const gsapLib = _modalGetGsap();
  if (!gsapLib || _modalPrefersReducedMotion()) {
    delete overlay.dataset.animating;
    return;
  }

  overlay.dataset.animating = 'true';
  if (typeof gsapLib.killTweensOf === 'function') {
    gsapLib.killTweensOf([overlay, content]);
  }

  gsapLib.fromTo(
    overlay,
    { opacity: 0 },
    {
      opacity: 1,
      duration: _modalAnimConfig.duration,
      ease: _modalAnimConfig.ease,
      onComplete: () => {
        if (!content) {
          delete overlay.dataset.animating;
        }
      }
    }
  );

  if (content) {
    gsapLib.fromTo(
      content,
      { opacity: 0, scale: 0.9, y: 20 },
      {
        opacity: 1,
        scale: 1,
        y: 0,
        duration: _modalAnimConfig.duration,
        ease: 'back.out(1.2)',
        delay: 0.05,
        clearProps: 'transform,opacity',
        onComplete: () => {
          delete overlay.dataset.animating;
        }
      }
    );
  }
}

function _modalCloseOverlay(overlay) {
  if (!overlay || overlay.dataset.closing === 'true') return;
  overlay.dataset.closing = 'true';

  const content = overlay.querySelector('.modal-content-area');
  const gsapLib = _modalGetGsap();
  const useAnimation = Boolean(gsapLib) && !_modalPrefersReducedMotion() && overlay.dataset.animated === 'true';

  if (useAnimation && content) {
    overlay.dataset.animating = 'true';
    if (typeof gsapLib.killTweensOf === 'function') {
      gsapLib.killTweensOf([overlay, content]);
    }
    gsapLib.to(content, {
      opacity: 0,
      scale: 0.9,
      y: 20,
      duration: _modalAnimConfig.duration * 0.6,
      ease: _modalAnimConfig.easeClose
    });
    gsapLib.to(overlay, {
      opacity: 0,
      duration: _modalAnimConfig.duration * 0.7,
      ease: _modalAnimConfig.easeClose,
      onComplete: () => _modalFinalizeCleanup(overlay, true)
    });
  } else {
    _modalFinalizeCleanup(overlay, true);
  }
}

function _modalClassifySourceClasses(sourceEl) {
  if (!sourceEl || !sourceEl.classList) {
    return { surfaceClasses: [], layoutClasses: [] };
  }
  const tokens = Array.from(sourceEl.classList).filter((cls) => cls && !_modalHiddenClasses.has(cls));
  if (tokens.length === 0) {
    return { surfaceClasses: [], layoutClasses: [] };
  }

  const hasSurfaceClass = tokens.some(
    (cls) => !_modalLayoutOnlyClasses.has(cls) && !/^gap(?:\d+|px\d+)?$/.test(cls)
  );

  if (hasSurfaceClass) {
    return { surfaceClasses: tokens, layoutClasses: [] };
  }
  return {
    surfaceClasses: [],
    layoutClasses: tokens.filter((cls) => cls !== 'w100')
  };
}

function _modalFocusInitialElement(overlay, hostElement) {
  if (!overlay) return;
  const searchRoot = hostElement || overlay;
  const focusables = searchRoot.querySelectorAll(_modalFocusableSelector);
  const firstFocusable = focusables.length > 0 ? focusables[0] : overlay;
  if (typeof firstFocusable.focus === 'function') {
    try {
      firstFocusable.focus({ preventScroll: true });
    } catch (_) {
      firstFocusable.focus();
    }
  }
}

function _modalHandleTabKey(e, overlay) {
  const focusables = Array.from(overlay.querySelectorAll(_modalFocusableSelector)).filter((el) => {
    return el.offsetParent !== null || el === document.activeElement;
  });

  if (focusables.length === 0) {
    e.preventDefault();
    overlay.focus();
    return;
  }

  const first = focusables[0];
  const last = focusables[focusables.length - 1];
  const active = document.activeElement;

  if (e.shiftKey) {
    if (active === first || !overlay.contains(active)) {
      e.preventDefault();
      last.focus();
    }
  } else if (active === last || !overlay.contains(active)) {
    e.preventDefault();
    first.focus();
  }
}

function _modalIsTransparentWrapperClick(target, contentArea, event) {
  if (!target || !contentArea || target === contentArea) return true;
  if (target.parentElement !== contentArea || contentArea.children.length !== 1) {
    return false;
  }
  if (!target.children || target.children.length === 0) {
    return false;
  }
  for (let i = 0; i < target.childNodes.length; i++) {
    const node = target.childNodes[i];
    if (node.nodeType === 3 && node.textContent && node.textContent.trim() !== '') {
      return false;
    }
  }
  if (typeof window === 'undefined' || typeof window.getComputedStyle !== 'function') {
    return false;
  }
  try {
    const cs = window.getComputedStyle(target);
    const isTransparentBg = cs.backgroundColor === 'transparent' || cs.backgroundColor === 'rgba(0, 0, 0, 0)';
    const noBgImage = !cs.backgroundImage || cs.backgroundImage === 'none';
    const noShadow = !cs.boxShadow || cs.boxShadow === 'none';
    const noBorder = (Number.parseFloat(cs.borderTopWidth) || 0) === 0 &&
      (Number.parseFloat(cs.borderRightWidth) || 0) === 0 &&
      (Number.parseFloat(cs.borderBottomWidth) || 0) === 0 &&
      (Number.parseFloat(cs.borderLeftWidth) || 0) === 0;
    if (!isTransparentBg || !noBgImage || !noShadow || !noBorder) {
      return false;
    }

    // Confirmar que el punto del click cayó fuera de todos los rectángulos hijos visibles
    const clickX = typeof event.clientX === 'number' ? event.clientX : null;
    const clickY = typeof event.clientY === 'number' ? event.clientY : null;
    if (clickX === null || clickY === null) return false;

    for (let i = 0; i < target.children.length; i++) {
      const child = target.children[i];
      if (typeof child.getBoundingClientRect !== 'function') continue;
      const rect = child.getBoundingClientRect();
      if (rect.width === 0 && rect.height === 0) continue;
      if (clickX >= rect.left && clickX <= rect.right && clickY >= rect.top && clickY <= rect.bottom) {
        return false;
      }
    }
    return true;
  } catch (_) {
    return false;
  }
}

export function modal() {
  if (typeof window === 'undefined' || typeof document === 'undefined' || !document.body) {
    return;
  }

  const closeAllModals = () => {
    document.querySelectorAll('.modal-overlay').forEach((overlay) => _modalCloseOverlay(overlay));
  };

  if (window.__fmeModalBound) {
    return { closeAll: closeAllModals };
  }
  window.__fmeModalBound = true;

  document.addEventListener('click', (e) => {
    const clickedElement = e.target;
    if (!clickedElement || typeof clickedElement.closest !== 'function') return;

    // --- ABRIR MODAL ---
    const btnModal = clickedElement.closest('.modal-btn');
    if (btnModal) {
      e.preventDefault();
      e.stopPropagation();

      const originalModalContentSource = btnModal.nextElementSibling;
      if (!originalModalContentSource) return;

      const existingOverlay = _modalSourceToOverlay.get(originalModalContentSource);
      if (existingOverlay) {
        if (existingOverlay.dataset.closing === 'true') {
          _modalFinalizeCleanup(existingOverlay, true);
        } else {
          return;
        }
      }

      const useAnimation = Boolean(_modalGetGsap()) && btnModal.classList.contains('animated');
      const hasDarken = btnModal.classList.contains('darken');
      const allowBackdropClose =
        btnModal.dataset.closeBackdrop !== 'false' &&
        btnModal.dataset.closeOnBackdrop !== 'false' &&
        !btnModal.classList.contains('modal-static');

      const background = document.createElement('section');
      background.className = hasDarken ? 'modal-overlay darken' : 'modal-overlay';
      background.dataset.animated = useAnimation ? 'true' : 'false';
      background.dataset.closeBackdrop = allowBackdropClose ? 'true' : 'false';
      background.setAttribute('role', 'dialog');
      background.setAttribute('aria-modal', 'true');
      background.setAttribute('tabindex', '-1');

      const heading = originalModalContentSource.querySelector('h1, h2, h3, .modal-title');
      if (heading && heading.textContent && heading.textContent.trim() !== '') {
        background.setAttribute('aria-label', heading.textContent.trim());
      }

      const { surfaceClasses, layoutClasses } = _modalClassifySourceClasses(originalModalContentSource);
      const modalContentContainer = document.createElement('div');
      modalContentContainer.className = [
        'w100',
        'modal-content-area',
        'flex',
        'flex-column',
        'center-center',
        ...layoutClasses
      ].join(' ');

      let targetHost = modalContentContainer;
      if (surfaceClasses.length > 0) {
        const surface = document.createElement('div');
        surface.className = ['modal-source-surface', ...surfaceClasses].join(' ');
        modalContentContainer.appendChild(surface);
        targetHost = surface;
      }

      while (originalModalContentSource.firstChild) {
        targetHost.appendChild(originalModalContentSource.firstChild);
      }

      background.appendChild(modalContentContainer);

      const previousFocus = document.activeElement;
      _modalOverlayState.set(background, {
        sourceElement: originalModalContentSource,
        hostElement: targetHost,
        previousFocus,
        restored: false
      });
      _modalSourceToOverlay.set(originalModalContentSource, background);
      _modalTrackedOverlays.add(background);

      if (useAnimation) {
        _modalPrepareOpeningAnimation(background, modalContentContainer);
      }

      _modalStartRemovalObserver();
      _modalLockBodyScroll();
      document.body.appendChild(background);

      modalContentContainer.querySelectorAll('[data-gsap-hover-bound]').forEach((el) => {
        el.removeAttribute('data-gsap-hover-bound');
      });

      if (typeof initGsapHoverAnimations === 'function') {
        initGsapHoverAnimations();
      }

      document.dispatchEvent(new CustomEvent('contentUpdated'));

      if (useAnimation) {
        _modalAnimateOpen(background, modalContentContainer);
      }

      _modalFocusInitialElement(background, targetHost);
      return;
    }

    // --- CERRAR MODAL ---
    const btnClose = clickedElement.closest('.modal-close-button');
    const modalToClose = clickedElement.closest('.modal-overlay');
    if (!modalToClose) return;

    if (btnClose) {
      e.preventDefault();
      _modalCloseOverlay(modalToClose);
      return;
    }

    if (modalToClose.dataset.closeBackdrop === 'false') return;

    const contentArea = modalToClose.querySelector('.modal-content-area');
    const isBackdropClick =
      clickedElement === modalToClose ||
      clickedElement === contentArea ||
      _modalIsTransparentWrapperClick(clickedElement, contentArea, e);

    if (isBackdropClick) {
      _modalCloseOverlay(modalToClose);
    }
  });

  document.addEventListener('keydown', (e) => {
    const overlays = document.querySelectorAll('.modal-overlay');
    const lastOverlay = overlays[overlays.length - 1];
    if (!lastOverlay) return;

    if (e.key === 'Escape') {
      _modalCloseOverlay(lastOverlay);
    } else if (e.key === 'Tab') {
      _modalHandleTabKey(e, lastOverlay);
    }
  });

  return { closeAll: closeAllModals };
}
