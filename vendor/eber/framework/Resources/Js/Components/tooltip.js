/**
 * Sistema de tooltips.
 * Incluye animaciones GSAP opcionales con clase `animated` y estilos base en `:where(.tooltip-popup)`.
 *
 * @function tooltip
 * @description Muestra información adicional al hacer hover, enfoque por teclado o toque sobre elementos `.tooltip[data-tooltip]`, ajustando su posición al viewport.
 *
 * @example
 * // HTML - Sin animación
 * <button class="tooltip" data-tooltip="Texto del tooltip">Hover me</button>
 *
 * // HTML - Con animación GSAP
 * <button class="tooltip animated" data-tooltip="Texto del tooltip">Hover me</button>
 *
 * // HTML - Con clases de estilo personalizadas
 * <div class="tooltip" data-tooltip="Información" style-tooltip="back-danger textw p20">Hover me</div>
 *
 * @css .tooltip - Elemento disparador con tooltip
 * @css .tooltip.animated - Activa animaciones GSAP
 * @css .tooltip-popup - Contenedor flotante del tooltip (estado visible `.is-visible`)
 * @css .top/.bottom/.left/.right - Posición del tooltip
 * @attribute data-tooltip - Texto a mostrar
 * @attribute style-tooltip - Clases CSS adicionales para dar estilo al tooltip
 *
 * @requires gsap - GreenSock Animation Platform (opcional)
 * @returns {{ show: Function, hide: Function, destroy: Function }|null}
 */

let _ttActiveController = null;
let _ttUidCounter = 0;
let _ttHoverNoneMql = null;
let _ttReducedMotionMql = null;

function _ttGetGsap() {
  if (typeof window !== 'undefined' && typeof window.gsap !== 'undefined') {
    return window.gsap;
  }
  if (typeof gsap !== 'undefined') {
    return gsap;
  }
  return null;
}

function _ttIsTouchOnly() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_ttHoverNoneMql) {
    _ttHoverNoneMql = window.matchMedia('(hover: none)');
  }
  return Boolean(_ttHoverNoneMql && _ttHoverNoneMql.matches);
}

function _ttPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_ttReducedMotionMql) {
    _ttReducedMotionMql = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return Boolean(_ttReducedMotionMql && _ttReducedMotionMql.matches);
}

export function tooltip() {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }
  if (window.__fmeTooltipBound) {
    return _ttActiveController;
  }
  window.__fmeTooltipBound = true;

  let activeTooltip = null;
  let activeElement = null;
  let prevDescribedBy = null;
  let showRaf = null;
  let lastTouchPointerAt = 0;
  let destroyed = false;

  function cancelShowRaf() {
    if (showRaf !== null && typeof cancelAnimationFrame === 'function') {
      cancelAnimationFrame(showRaf);
    }
    showRaf = null;
  }

  function restoreAriaDescribedBy(el) {
    if (!el) return;
    if (prevDescribedBy !== null) {
      el.setAttribute('aria-describedby', prevDescribedBy);
    } else {
      el.removeAttribute('aria-describedby');
    }
    prevDescribedBy = null;
  }

  function hideTooltip(immediate = false) {
    cancelShowRaf();
    if (!activeTooltip) {
      restoreAriaDescribedBy(activeElement);
      activeElement = null;
      return;
    }

    const gsapLib = _ttGetGsap();
    const triggerEl = activeElement;
    const useAnimation = !immediate
      && Boolean(gsapLib)
      && Boolean(triggerEl?.classList?.contains('animated'))
      && !_ttPrefersReducedMotion();

    const tooltipToRemove = activeTooltip;
    activeTooltip = null;
    activeElement = null;
    restoreAriaDescribedBy(triggerEl);

    if (useAnimation) {
      if (typeof gsapLib.killTweensOf === 'function') {
        gsapLib.killTweensOf(tooltipToRemove);
      }
      gsapLib.to(tooltipToRemove, {
        opacity: 0,
        scale: 0.9,
        duration: 0.15,
        ease: 'power1.in',
        onComplete: () => {
          if (tooltipToRemove.parentNode) {
            tooltipToRemove.remove();
          }
        }
      });
    } else if (tooltipToRemove.parentNode) {
      tooltipToRemove.remove();
    }
  }

  function showTooltip(element) {
    if (destroyed || !element || !document.body) return;
    const text = element.dataset?.tooltip ?? element.getAttribute('data-tooltip');
    if (!text) return;

    const gsapLib = _ttGetGsap();
    const useAnimation = Boolean(gsapLib) && element.classList.contains('animated') && !_ttPrefersReducedMotion();

    if (activeTooltip) {
      if (gsapLib && typeof gsapLib.killTweensOf === 'function') {
        gsapLib.killTweensOf(activeTooltip);
      }
      if (activeTooltip.parentNode) {
        activeTooltip.remove();
      }
      activeTooltip = null;
    }
    restoreAriaDescribedBy(activeElement);
    cancelShowRaf();

    activeElement = element;
    prevDescribedBy = element.hasAttribute('aria-describedby') ? element.getAttribute('aria-describedby') : null;

    _ttUidCounter += 1;
    const popup = document.createElement('div');
    popup.id = `fme-tooltip-${_ttUidCounter}`;
    popup.setAttribute('role', 'tooltip');
    popup.className = 'tooltip-popup';

    const styleTooltip = element.getAttribute('style-tooltip') || element.dataset?.styleTooltip || '';
    if (styleTooltip) {
      const tokens = String(styleTooltip).trim().split(/\s+/).filter(Boolean);
      if (tokens.length > 0) {
        popup.classList.add(...tokens);
      }
    }

    popup.textContent = text;
    document.body.appendChild(popup);
    element.setAttribute('aria-describedby', popup.id);
    activeTooltip = popup;

    // Posicionamiento dinámico según el viewport
    const rect = element.getBoundingClientRect();
    const tooltipRect = popup.getBoundingClientRect();
    const gap = 8;
    let top;
    let left;

    if (element.classList.contains('bottom')) {
      top = rect.bottom + gap;
      left = rect.left + (rect.width - tooltipRect.width) / 2;
    } else if (element.classList.contains('left')) {
      top = rect.top + (rect.height - tooltipRect.height) / 2;
      left = rect.left - tooltipRect.width - gap;
    } else if (element.classList.contains('right')) {
      top = rect.top + (rect.height - tooltipRect.height) / 2;
      left = rect.right + gap;
    } else {
      top = rect.top - tooltipRect.height - gap;
      left = rect.left + (rect.width - tooltipRect.width) / 2;
    }

    left = Math.max(10, Math.min(left, (window.innerWidth || 0) - tooltipRect.width - 10));
    top = Math.max(10, Math.min(top, (window.innerHeight || 0) - tooltipRect.height - 10));

    popup.style.top = `${top}px`;
    popup.style.left = `${left}px`;

    if (useAnimation) {
      if (typeof gsapLib.killTweensOf === 'function') {
        gsapLib.killTweensOf(popup);
      }
      gsapLib.fromTo(
        popup,
        { opacity: 0, scale: 0.9 },
        { opacity: 1, scale: 1, duration: 0.2, ease: 'power2.out' }
      );
    } else if (_ttPrefersReducedMotion() || typeof requestAnimationFrame !== 'function') {
      popup.classList.add('is-visible');
    } else {
      showRaf = requestAnimationFrame(() => {
        showRaf = null;
        if (!destroyed && activeTooltip === popup) {
          popup.classList.add('is-visible');
        }
      });
    }
  }

  const onMouseOver = (e) => {
    if (activeElement && activeElement.isConnected === false) {
      hideTooltip(true);
    }
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;
    if (_ttIsTouchOnly()) return;
    const tooltipEl = target.closest('.tooltip[data-tooltip]');
    if (!tooltipEl || activeElement === tooltipEl) return;
    showTooltip(tooltipEl);
  };

  const onMouseOut = (e) => {
    if (!activeElement) return;
    if (activeElement.isConnected === false) {
      hideTooltip(true);
      return;
    }
    if (_ttIsTouchOnly()) return;
    const related = e.relatedTarget;
    if (related) {
      if (activeElement.contains(related)) return;
    } else {
      const rect = activeElement.getBoundingClientRect();
      if (e.clientX >= rect.left && e.clientX <= rect.right && e.clientY >= rect.top && e.clientY <= rect.bottom) {
        return;
      }
    }
    hideTooltip();
  };

  const onPointerDown = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;
    if (e.pointerType !== 'touch') return;
    lastTouchPointerAt = Date.now();
    const tooltipEl = target.closest('.tooltip[data-tooltip]');
    if (!tooltipEl) {
      hideTooltip();
      return;
    }
    if (activeElement === tooltipEl) {
      hideTooltip();
    } else {
      showTooltip(tooltipEl);
    }
  };

  const onFocusIn = (e) => {
    if (Date.now() - lastTouchPointerAt < 400) return;
    const tooltipEl = e.target?.closest?.('.tooltip[data-tooltip]');
    if (tooltipEl) {
      showTooltip(tooltipEl);
    }
  };

  const onFocusOut = () => {
    if (activeElement && Date.now() - lastTouchPointerAt > 400) {
      hideTooltip();
    }
  };

  const onViewportChange = () => {
    if (activeTooltip) {
      hideTooltip(true);
    }
  };

  const onKeyDown = (e) => {
    if (e.key === 'Escape' && activeTooltip) {
      hideTooltip(true);
    }
  };

  const onContentUpdated = () => {
    if (activeElement && activeElement.isConnected === false) {
      hideTooltip(true);
    }
  };

  document.addEventListener('mouseover', onMouseOver);
  document.addEventListener('mouseout', onMouseOut);
  document.addEventListener('pointerdown', onPointerDown);
  document.addEventListener('focusin', onFocusIn);
  document.addEventListener('focusout', onFocusOut);
  document.addEventListener('scroll', onViewportChange, { capture: true, passive: true });
  document.addEventListener('keydown', onKeyDown);
  document.addEventListener('contentUpdated', onContentUpdated);
  document.addEventListener('remoteContentUpdated', onContentUpdated);
  window.addEventListener('resize', onViewportChange, { passive: true });

  const destroy = () => {
    if (destroyed) return;
    destroyed = true;
    hideTooltip(true);
    document.removeEventListener('mouseover', onMouseOver);
    document.removeEventListener('mouseout', onMouseOut);
    document.removeEventListener('pointerdown', onPointerDown);
    document.removeEventListener('focusin', onFocusIn);
    document.removeEventListener('focusout', onFocusOut);
    document.removeEventListener('scroll', onViewportChange, true);
    document.removeEventListener('keydown', onKeyDown);
    document.removeEventListener('contentUpdated', onContentUpdated);
    document.removeEventListener('remoteContentUpdated', onContentUpdated);
    window.removeEventListener('resize', onViewportChange);
    delete window.__fmeTooltipBound;
    if (_ttActiveController === controller) {
      _ttActiveController = null;
    }
  };

  const controller = {
    show: showTooltip,
    hide: () => hideTooltip(true),
    destroy
  };

  _ttActiveController = controller;
  return controller;
}
