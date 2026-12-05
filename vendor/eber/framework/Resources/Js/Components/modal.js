/**
 * Sistema de modales con overlay.
 * Incluye animaciones GSAP opcionales con clase 'animated' y cierre accesible.
 *
 * @function modal
 * @description Abre modales dinámicos moviendo de forma segura el contenido del elemento
 *              hermano siguiente al disparador `.modal-btn` (evitando duplicación de IDs)
 *              y restaurándolo en el DOM original al cerrarse.
 *
 * @example
 * // HTML - Sin animación
 * <button class="modal-btn">Abrir Modal</button>
 * <div class="hidden">
 *   <div class="wpx450 back1 p20 br15">Contenido del Modal</div>
 * </div>
 *
 * @example
 * // HTML - Con animación GSAP y overlay oscuro
 * <button class="modal-btn animated darken">Abrir Modal</button>
 * <div class="hidden">
 *   <div class="wpx450 back1 p20 br15">Contenido del Modal</div>
 * </div>
 *
 * @css .modal-btn - Botón o elemento disparador que abre el modal
 * @css .modal-btn.animated - Activa animaciones GSAP de entrada y salida
 * @css .modal-btn.darken - Aplica fondo oscuro sin desenfoque al overlay
 * @css .modal-overlay - Overlay fijo de fondo (`--modal-overlay-bg`, `--modal-overlay-blur`, `--modal-z`)
 * @css .modal-content-area - Contenedor de centrado de contenido (`pointer-events: none` para delegar clicks laterales al overlay)
 * @css .modal-close-button - Botón o elemento interno que cierra el modal al hacer click
 *
 * @requires gsap - GreenSock Animation Platform (opcional)
 * @returns {{ close: Function, closeAll: Function }|void}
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
