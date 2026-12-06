/**
 * @function toUp
 * @scope global
 * @description Genera automáticamente un botón flotante accesible `<button type="button" id="toUp">` para regresar suavemente al inicio de la página (`window.scrollTo`). Permanece oculto mientras el usuario está en la parte superior, aparece al superar una altura de pantalla (`window.scrollY > window.innerHeight`) y se oculta tras 1 segundo de inactividad del ratón manteniendo visibilidad mientras tenga hover o foco de teclado.
 *
 * Sus estilos base en `Resources/Css/moduleJsStyle.css` están envueltos en `:where(#toUp)` con especificidad `(0,0,0)`, de modo que cualquier clase utilitaria pasada en `class_style` (ej. `'back6 textw shadow br50'`) o regla CSS propia de la vista sobrescribe colores, tamaño y posición sin `!important`.
 *
 * @note Protegido contra doble inicialización verificando si `#toUp` ya existe en el DOM; si se invoca antes de que exista `document.body`, espera automáticamente a `DOMContentLoaded`.
 * @note Carga el icono `arrow-up` asíncronamente mediante `svg('arrow-up', 'svg-style')` con un SVG inline de respaldo inmediato para evitar parpadeos sin icono.
 * @note Respeta `prefers-reduced-motion: reduce`: realiza el scroll instantáneamente (`behavior: 'auto'`) y omite la transición de opacidad.
 *
 * @param {string|Array<string>} [class_style=''] - Clases CSS o utilidades JIT aplicadas directamente al botón `#toUp` (p. ej. `'back6 textw shadow x18'`). Se configura habitualmente como primer argumento en `jsConfig.json`.
 *
 * @css #toUp - Botón flotante circular (`45px`, `border-radius: 50%`, `position: fixed`) con estilos de baja especificidad `:where(#toUp)`.
 * @css #toUp.is-visible - Estado activo visible aplicado al superar una pantalla de scroll o mover el ratón tras haber bajado.
 * @css #toUp.hidden - Estado oculto por completo (`display: none`) cuando el usuario está arriba o finalizó la transición de salida por inactividad.
 *
 * @cssvar --to-up-bottom - (Defecto: 20px) Distancia desde el borde inferior de la ventana donde se fija `#toUp`.
 * @cssvar --to-up-right - (Defecto: 10px) Distancia desde el borde derecho de la ventana donde se fija `#toUp`.
 * @cssvar --to-up-z - (Defecto: 1000) Nivel `z-index` del botón flotante; súbelo si queda debajo de barras fijas o footers pegajosos.
 * @cssvar --transition-slow - (Defecto: 0.25s ease-in-out) Duración de transición de opacidad, visibilidad y transformación al aparecer/ocultarse.
 *
 * @method toUp(class_style) - Crea y monta `#toUp` en `document.body` y retorna `{ element, show, hide, destroy }`.
 * @method controller.show() - Muestra el botón programáticamente activando `.is-visible` y `aria-hidden="false"`.
 * @method controller.hide() - Oculta el botón manualmente iniciando la transición de salida.
 * @method controller.destroy() - Cancela timers/rAF, elimina listeners de `window` y botón, y remueve `#toUp` del DOM.
 *
 * @requires aaSvgStore - Carga asíncrona opcional del icono `arrow-up` vía `svg()` (usa icono integrado si no está disponible).
 * @requires lang - Traducción opcional de la etiqueta accesible `scroll_to_top` vía `t()` (defecto `'Volver arriba'`).
 *
 * @example
 * // Activación en jsConfig.json con utilidades JIT de tema
 * // @desc Configura el botón flotante para iniciarse en defer con colores, sombra y efecto hover del framework.
 * {
 *   "functions": {
 *     "defer": {
 *       "toUp": ["back6 textw shadow hover-scale border-none"]
 *     }
 *   }
 * }
 *
 * @example
 * // Personalización de posición y z-index con variables CSS
 * // @desc Desplaza el botón encima de un chat flotante o barra inferior móvil sin usar !important.
 * :root {
 *   --to-up-bottom: 76px;
 *   --to-up-right: 20px;
 *   --to-up-z: 1500;
 * }
 * #toUp {
 *   width: 52px;
 * }
 *
 * @example
 * // Control programático en JavaScript y limpieza con destroy()
 * // @desc Instancia manualmente el botón, fuerza su visualización o destrúyelo al desmontar una vista SPA.
 * const scrollBtn = toUp('back2 color1 p10');
 * // scrollBtn.show();
 * // scrollBtn.destroy();
 *
 * @returns {{ element: HTMLButtonElement, show: Function, hide: Function, destroy: Function }|null} Controlador del botón creado o `null` fuera del navegador.
 */

const _toUpHideDelayMs = 320;
const _toUpInactivityMs = 1000;
const _toUpFallbackSvg = '<svg xmlns="http://www.w3.org/2000/svg" class="svg-style" viewBox="0 0 384 512" fill="currentColor" aria-hidden="true"><path d="M214.6 41.4c-12.5-12.5-32.8-12.5-45.3 0l-160 160c-12.5 12.5-12.5 32.8 0 45.3s32.8 12.5 45.3 0L160 141.2 160 448c0 17.7 14.3 32 32 32s32-14.3 32-32l0-306.7L329.4 246.6c12.5 12.5 32.8 12.5 45.3 0s12.5-32.8 0-45.3l-160-160z"/></svg>';

let _toUpActiveController = null;
let _toUpPendingDomReady = false;

function _toUpLabel() {
  if (typeof t === 'function') {
    return t('scroll_to_top', {}, 'Volver arriba');
  }
  if (typeof window !== 'undefined' && typeof window.t === 'function') {
    return window.t('scroll_to_top', {}, 'Volver arriba');
  }
  return 'Volver arriba';
}

function _toUpPrefersReducedMotion() {
  return typeof window !== 'undefined'
    && typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function _toUpGetSvgLoader() {
  if (typeof svg === 'function') {
    return svg;
  }
  if (typeof window !== 'undefined' && typeof window.svg === 'function') {
    return window.svg;
  }
  return null;
}

function _toUpMountIcon(btn) {
  btn.innerHTML = _toUpFallbackSvg;

  const svgLoader = _toUpGetSvgLoader();
  if (!svgLoader) return;

  Promise.resolve()
    .then(() => svgLoader('arrow-up', 'svg-style'))
    .then((markup) => {
      if (!btn.isConnected || typeof markup !== 'string') return;
      if (!markup.includes('<svg') || markup.includes('svg-error-icon')) return;
      btn.innerHTML = markup;
      const svgEl = btn.querySelector('svg');
      if (svgEl) {
        svgEl.setAttribute('aria-hidden', 'true');
      }
    })
    .catch(() => {
      // Conservar el icono SVG de respaldo ya montado
    });
}

function _toUpApplyClasses(btn, classStyle) {
  const tokens = typeof classStyle === 'string'
    ? classStyle.trim().split(/\s+/).filter(Boolean)
    : (Array.isArray(classStyle) ? classStyle.map(String).map(s => s.trim()).filter(Boolean) : []);

  if (tokens.length > 0) {
    btn.classList.add(...tokens);
  }
}

export function toUp(class_style = '') {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }

  // Guardia contra doble inicialización
  if (document.getElementById('toUp')) {
    return _toUpActiveController;
  }

  if (!document.body) {
    if (!_toUpPendingDomReady) {
      _toUpPendingDomReady = true;
      document.addEventListener('DOMContentLoaded', () => {
        _toUpPendingDomReady = false;
        toUp(class_style);
      }, { once: true });
    }
    return null;
  }

  const btn = document.createElement('button');
  btn.type = 'button';
  btn.id = 'toUp';
  btn.classList.add('hidden');
  btn.setAttribute('aria-label', _toUpLabel());
  btn.setAttribute('aria-hidden', 'true');
  _toUpApplyClasses(btn, class_style);
  _toUpMountIcon(btn);

  document.body.appendChild(btn);

  let isVisible = false;
  let isHovered = false;
  let isFocused = false;
  let destroyed = false;
  let showRaf = null;
  let hideTimer = null;
  let mouseTimeout = null;
  let scrollRaf = null;
  let mouseRaf = null;

  const clearShowRaf = () => {
    if (showRaf !== null) {
      cancelAnimationFrame(showRaf);
      showRaf = null;
    }
  };

  const clearHideTimer = () => {
    if (hideTimer !== null) {
      clearTimeout(hideTimer);
      hideTimer = null;
    }
  };

  const clearMouseTimeout = () => {
    if (mouseTimeout !== null) {
      clearTimeout(mouseTimeout);
      mouseTimeout = null;
    }
  };

  const isPastThreshold = () => {
    const scrollY = window.scrollY || window.pageYOffset || 0;
    const windowHeight = window.innerHeight || 0;
    return scrollY > windowHeight;
  };

  const isPointerOrFocusActive = () => isHovered || isFocused || document.activeElement === btn;

  const finishHide = () => {
    clearHideTimer();
    if (destroyed || isVisible) return;
    btn.classList.add('hidden');
  };

  const show = () => {
    if (destroyed) return;
    clearHideTimer();

    if (isVisible && btn.classList.contains('is-visible') && !btn.classList.contains('hidden')) {
      return;
    }

    isVisible = true;
    btn.classList.remove('hidden');
    btn.setAttribute('aria-hidden', 'false');

    if (_toUpPrefersReducedMotion()) {
      clearShowRaf();
      btn.classList.add('is-visible');
      return;
    }

    clearShowRaf();
    showRaf = requestAnimationFrame(() => {
      showRaf = null;
      if (destroyed || !isVisible) return;
      btn.classList.add('is-visible');
    });
  };

  const hide = (fromInactivity = false) => {
    if (destroyed) return;
    if (fromInactivity && isPointerOrFocusActive()) {
      return;
    }

    clearShowRaf();
    clearHideTimer();

    if (!isVisible && btn.classList.contains('hidden')) {
      return;
    }

    isVisible = false;
    btn.classList.remove('is-visible');
    btn.setAttribute('aria-hidden', 'true');

    if (_toUpPrefersReducedMotion()) {
      btn.classList.add('hidden');
      return;
    }

    hideTimer = setTimeout(finishHide, _toUpHideDelayMs);
  };

  const scheduleInactivityHide = () => {
    clearMouseTimeout();
    mouseTimeout = setTimeout(() => {
      mouseTimeout = null;
      hide(true);
    }, _toUpInactivityMs);
  };

  const onClick = () => {
    if (destroyed) return;
    window.scrollTo({
      top: 0,
      behavior: _toUpPrefersReducedMotion() ? 'auto' : 'smooth'
    });
  };

  const onMouseEnter = () => {
    isHovered = true;
    clearMouseTimeout();
  };

  const onMouseLeave = () => {
    isHovered = false;
    if (isPastThreshold()) {
      scheduleInactivityHide();
    }
  };

  const onFocus = () => {
    isFocused = true;
    clearMouseTimeout();
  };

  const onBlur = () => {
    isFocused = false;
    if (isPastThreshold()) {
      scheduleInactivityHide();
    }
  };

  const onTransitionEnd = (e) => {
    if (e.target !== btn || e.propertyName !== 'opacity') return;
    if (!isVisible) {
      finishHide();
    }
  };

  const onScroll = () => {
    if (destroyed || scrollRaf !== null) return;
    scrollRaf = requestAnimationFrame(() => {
      scrollRaf = null;
      if (destroyed) return;
      if (isPastThreshold()) {
        show();
        scheduleInactivityHide();
      } else {
        clearMouseTimeout();
        hide(false);
      }
    });
  };

  const onMouseMove = () => {
    if (destroyed || mouseRaf !== null) return;
    mouseRaf = requestAnimationFrame(() => {
      mouseRaf = null;
      if (destroyed) return;
      if (isPastThreshold()) {
        show();
        scheduleInactivityHide();
      }
    });
  };

  btn.addEventListener('click', onClick);
  btn.addEventListener('mouseenter', onMouseEnter);
  btn.addEventListener('mouseleave', onMouseLeave);
  btn.addEventListener('focus', onFocus);
  btn.addEventListener('blur', onBlur);
  btn.addEventListener('transitionend', onTransitionEnd);
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('mousemove', onMouseMove, { passive: true });

  if (isPastThreshold()) {
    show();
  }

  const destroy = () => {
    if (destroyed) return;
    destroyed = true;

    clearShowRaf();
    clearHideTimer();
    clearMouseTimeout();
    if (scrollRaf !== null) {
      cancelAnimationFrame(scrollRaf);
      scrollRaf = null;
    }
    if (mouseRaf !== null) {
      cancelAnimationFrame(mouseRaf);
      mouseRaf = null;
    }

    btn.removeEventListener('click', onClick);
    btn.removeEventListener('mouseenter', onMouseEnter);
    btn.removeEventListener('mouseleave', onMouseLeave);
    btn.removeEventListener('focus', onFocus);
    btn.removeEventListener('blur', onBlur);
    btn.removeEventListener('transitionend', onTransitionEnd);
    window.removeEventListener('scroll', onScroll);
    window.removeEventListener('mousemove', onMouseMove);

    if (btn.parentNode) {
      btn.parentNode.removeChild(btn);
    }
    if (_toUpActiveController === controller) {
      _toUpActiveController = null;
    }
  };

  const controller = {
    element: btn,
    show,
    hide: () => hide(false),
    destroy
  };

  _toUpActiveController = controller;
  return controller;
}
