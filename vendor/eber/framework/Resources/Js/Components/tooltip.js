/**
 * @function tooltip
 * @description Sistema de popups informativos flotantes (`role="tooltip"`, enlace automático vía `aria-describedby`) para elementos `.tooltip[data-tooltip]`. Se activa con `mouseover`, enfoque por teclado (`focusin`/`focusout`) y toque en pantallas táctiles (`pointerType === 'touch'`), ajustando sus coordenadas automáticamente para no salirse del viewport.
 *
 * Se cierra automáticamente al hacer scroll (fase capture), redimensionar la ventana o pulsar `Escape`, y protege la accesibilidad restaurando cualquier `aria-describedby` previo del disparador al ocultarse.
 *
 * Sus estilos base en `Resources/Css/moduleJsStyle.css` están envueltos en `:where(.tooltip-popup)` con especificidad `(0,0,0)` (sin inyectar `<style>` en `<head>`), por lo que puedes sobrescribir colores, fuente o bordes mediante el atributo `style-tooltip` con utilidades JIT o CSS propio sin usar `!important`.
 *
 * @note En dispositivos exclusivamente táctiles `(hover: none)`, desactiva `mouseover`/`mouseout` y permite alternar el tooltip tocando el elemento (tocando fuera se oculta).
 * @note El texto de `data-tooltip` se asigna mediante `textContent` para prevenir XSS y respeta `prefers-reduced-motion: reduce` desactivando animaciones GSAP y transiciones.
 * @note Si el elemento disparador es eliminado del DOM mientras el tooltip está visible (ej. tras `contentUpdated` o `remoteContentUpdated`), el popup se limpia automáticamente.
 *
 * @attribute data-tooltip="Texto" - (Requerido) Contenido textual que se mostrará dentro del popup flotante al pasar el cursor, enfocar o tocar el elemento.
 * @attribute style-tooltip="clases" - (Opcional) Lista de clases CSS o utilidades JIT aplicadas directamente sobre `.tooltip-popup` (ej. `"back-danger textw p15 br10"`). También se lee desde `data-style-tooltip`.
 *
 * @css .tooltip - Clase activadora obligatoria en el elemento disparador junto con `data-tooltip`.
 * @css .tooltip.animated - Activa animación GSAP de escala/opacidad al mostrar y ocultar el popup (requiere GSAP cargado).
 * @css .tooltip.top / .tooltip.bottom / .tooltip.left / .tooltip.right - Clases de dirección colocadas en el disparador para elegir en qué lado aparece el tooltip (por defecto arriba `.top`).
 * @css .tooltip-popup - Elemento flotante generado en `document.body` (`position: fixed`, `pointer-events: none`, estado visible `.is-visible`).
 * @css .is-visible - Estado aplicado al popup para iniciar la transición CSS de opacidad cuando no usa GSAP.
 *
 * @method tooltip() - Enlaza los listeners delegados globales en `document`/`window` y retorna `{ show, hide, destroy }`.
 * @method controller.show(element) - Muestra programáticamente el tooltip de un nodo `.tooltip[data-tooltip]` concreto.
 * @method controller.hide() - Oculta inmediatamente cualquier tooltip activo y restaura `aria-describedby`.
 * @method controller.destroy() - Oculta el popup activo, limpia todos los listeners y libera `window.__fmeTooltipBound`.
 *
 * @event contentUpdated - [escucha] Verifica si el elemento disparador activo fue removido del DOM para cerrar su tooltip huérfano.
 * @event remoteContentUpdated - [escucha] Limpia el tooltip activo si una recarga AJAX reemplazó su elemento origen.
 *
 * @requires gsap - GreenSock Animation Platform (opcional; solo se usa cuando el disparador incluye `.animated` y no hay `prefers-reduced-motion`).
 *
 * @example
 * <!-- Botones e iconos con direcciones variadas y utilidades JIT en style-tooltip -->
 * <!-- @desc Muestra tooltips arriba (defecto), abajo, izquierda y derecha con estilos personalizados sin !important. -->
 * <div class="flex-row gap15 wrap p20">
 *   <button type="button" class="tooltip p10 br8 back2" data-tooltip="Guardar cambios en el borrador actual">
 *     Guardar
 *   </button>
 *   <button type="button" class="tooltip bottom animated p10 br8 back6 textw" data-tooltip="Se abre hacia abajo con animación GSAP">
 *     Abajo animado
 *   </button>
 *   <span tabindex="0" class="tooltip right p8 br50 border1" data-tooltip="Ayuda contextual accesible por teclado" style-tooltip="back1 color2 border1 p12 br8">
 *     ?
 *   </span>
 *   <button type="button" class="tooltip left p10 br8 back-danger textw" data-tooltip="Esta acción eliminará el registro" style-tooltip="back-danger textw bold600 br8">
 *     Eliminar
 *   </button>
 * </div>
 *
 * @example
 * // Control programático con show(), hide() y destroy()
 * // @desc Muestra un tooltip de ayuda manualmente tras validar un campo o límpialo al cerrar una vista.
 * const ttCtrl = tooltip();
 * const helpIcon = document.getElementById('campoRfcAyuda');
 *
 * if (helpIcon) {
 *   ttCtrl?.show(helpIcon);
 *   setTimeout(() => ttCtrl?.hide(), 2500);
 * }
 *
 * @example
 * // Personalización CSS global de .tooltip-popup sin !important
 * // @desc Gracias a :where(.tooltip-popup), cualquier regla del proyecto sobrescribe el fondo, tipografía y radio fácilmente.
 * .tooltip-popup {
 *   background: var(--back-color, #1e293b);
 *   color: var(--text-primary, #f8fafc);
 *   border: 1px solid rgba(148, 163, 184, 0.3);
 *   border-radius: 8px;
 *   font-size: 13px;
 *   box-shadow: 0 10px 24px rgba(0, 0, 0, 0.25);
 * }
 *
 * @returns {{ show: Function, hide: Function, destroy: Function }|null} Controlador singleton o `null` fuera del navegador.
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
