/**
 * Botón flotante para volver al inicio de la página.
 *
 * @function toUp
 * @description Crea un botón accesible "scroll to top" (`<button type="button" id="toUp">`) que aparece al superar una pantalla de scroll y se oculta tras inactividad (respetando hover y foco).
 *
 * @param {string} [class_style=''] - Clases CSS adicionales para personalizar el botón
 *
 * @example
 * // En jsConfig.json
 * "toUp": ["color2 flex flex-row center-center shine-hover"]
 *
 * @css #toUp - Botón flotante estilizado con `:where(#toUp)` (100% sobrescribible desde la vista)
 * @requires aaSvgStore - Carga asíncrona opcional del icono `arrow-up` con fallback SVG integrado
 * @requires lang - Traducción opcional de `scroll_to_top` vía `t()`
 *
 * @returns {{ element: HTMLButtonElement, show: Function, hide: Function, destroy: Function }|null}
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
