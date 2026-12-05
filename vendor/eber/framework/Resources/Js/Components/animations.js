/**
 * Sistema de Animación Híbrido (CSS / GSAP).
 * Provee compatibilidad fluida entre clases de animación CSS del framework y GSAP.
 *
 * @module animations
 * @description Registra efectos GSAP equivalentes a las clases de CSS, expone `window.animate()` con fallback transparente e inicializa animaciones al hacer scroll.
 *
 * @example
 * // HTML - Animación declarativa al entrar en viewport o al hacer hover
 * <div class="fade-in ob-20">Aparece suavemente al hacer scroll</div>
 * <button class="hover-scale">Botón con escala al pasar el cursor</button>
 *
 * @example
 * // JavaScript - Ejecutar animación programática sobre un elemento
 * window.animate(document.querySelector('.card'), 'slideInBottom', { duration: 0.6 });
 *
 * @css .fade-in / .slide-in-bottom / .zoom-in - Clases de animación de entrada
 * @css .hover-scale / .hover-lift / .hover-press - Animaciones interactivas al hacer hover o clic
 * @attribute data-animate - Nombre personalizado del efecto de animación (opcional, ej. `fadeIn`)
 * @attribute data-animate-trigger - Modo de disparo: `scroll` (defecto) o `load` (opcional)
 * @attribute data-animate-duration - Duración en segundos (opcional)
 * @attribute data-animate-delay - Retardo en segundos (opcional)
 * @attribute data-animate-ease - Función de easing GSAP/CSS (opcional)
 * @attribute data-animate-infinite - Repetir indefinidamente si es `"true"` (opcional)
 * @requires gsap - GreenSock Animation Platform (opcional, usa fallback CSS si no está presente)
 *
 * @returns {void}
 */

let _animGsapEffectsRegistered = false;
let _animBooted = false;
let _animSharedDataObserver = null;
const _animDataConfigMap = typeof WeakMap !== 'undefined' ? new WeakMap() : null;

/**
 * Indica si el usuario prefiere movimiento reducido en el sistema operativo.
 *
 * @returns {boolean}
 */
function _animPrefersReducedMotion() {
  return typeof window !== 'undefined'
    && typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * Funciones de verificación dinámica para GSAP y plugins
 */
function _animHasGsap() {
  return typeof window !== 'undefined' && typeof window.gsap !== 'undefined';
}

function _animHasScrollTrigger() {
  return typeof window !== 'undefined' && typeof window.ScrollTrigger !== 'undefined';
}

/**
 * Detecta el ángulo de rotación previo de un elemento por variables CSS o clases.
 *
 * @param {Element} el
 * @returns {number}
 */
function _animGetElementRotation(el) {
  if (!el || typeof window === 'undefined') return 0;
  const cssVarRot = el.style?.getPropertyValue('--text-rotate') || window.getComputedStyle(el).getPropertyValue('--text-rotate');
  if (cssVarRot) {
    const parsed = parseFloat(cssVarRot);
    if (!isNaN(parsed)) return parsed;
  }
  const classAttr = typeof el.getAttribute === 'function' ? (el.getAttribute('class') || '') : '';
  const rotMatch = classAttr.match(/(?:^|\s)text-rotate-(n)?(\d+)/);
  if (rotMatch) {
    return (rotMatch[1] === 'n' ? -1 : 1) * parseFloat(rotMatch[2]);
  }
  if (el.classList?.contains('text-inverted') || el.classList?.contains('text-upside-down')) {
    return 180;
  }
  return 0;
}

/**
 * Mapeo de nombres en camelCase (GSAP) a kebab-case (CSS)
 */
const _animEffectToClassMap = {
  fadeIn: 'fade-in',
  fadeOut: 'fade-out',
  slideInLeft: 'slide-in-left',
  slideInRight: 'slide-in-right',
  slideInTop: 'slide-in-top',
  slideInBottom: 'slide-in-bottom',
  slideOutLeft: 'slide-out-left',
  slideOutRight: 'slide-out-right',
  slideOutTop: 'slide-out-top',
  slideOutBottom: 'slide-out-bottom',
  zoomIn: 'zoom-in',
  zoomOut: 'zoom-out',
  scaleIn: 'scale-in',
  scaleOut: 'scale-out',
  bounceIn: 'bounce-in',
  bounceOut: 'bounce-out',
  spin: 'spin',
  pulse: 'pulse',
  pulseOnce: 'pulse-once'
};

/**
 * Registra efectos personalizados en GSAP para máxima compatibilidad
 */
function _animRegisterGsapEffects() {
  if (!_animHasGsap() || _animGsapEffectsRegistered) return;
  _animGsapEffectsRegistered = true;

  const gsap = window.gsap;
  const defaultDuration = 0.4;
  const defaultEase = 'power2.out';
  const elasticEase = 'back.out(1.5)';
  const inEase = 'power2.in';

  // 1. Fade
  gsap.registerEffect({
    name: 'fadeIn',
    effect: (targets, config) => gsap.fromTo(targets, { opacity: 0 }, { opacity: 1, ...config }),
    defaults: { duration: 0.6, ease: defaultEase }
  });

  gsap.registerEffect({
    name: 'fadeOut',
    effect: (targets, config) => gsap.to(targets, { opacity: 0, ...config }),
    defaults: { duration: defaultDuration, ease: inEase }
  });

  // 2. Slide In
  gsap.registerEffect({
    name: 'slideInLeft',
    effect: (targets, config) => gsap.fromTo(targets, { x: '-100%', opacity: 0 }, { x: 0, opacity: 1, ...config }),
    defaults: { duration: defaultDuration, ease: defaultEase }
  });

  gsap.registerEffect({
    name: 'slideInRight',
    effect: (targets, config) => gsap.fromTo(targets, { x: '100%', opacity: 0 }, { x: 0, opacity: 1, ...config }),
    defaults: { duration: defaultDuration, ease: defaultEase }
  });

  gsap.registerEffect({
    name: 'slideInTop',
    effect: (targets, config) => gsap.fromTo(targets, { y: '-100%', opacity: 0 }, { y: 0, opacity: 1, ...config }),
    defaults: { duration: defaultDuration, ease: defaultEase }
  });

  gsap.registerEffect({
    name: 'slideInBottom',
    effect: (targets, config) => gsap.fromTo(targets, { y: '100%', opacity: 0 }, { y: 0, opacity: 1, ...config }),
    defaults: { duration: defaultDuration, ease: defaultEase }
  });

  // 3. Slide Out
  gsap.registerEffect({
    name: 'slideOutLeft',
    effect: (targets, config) => gsap.to(targets, { x: '-100%', opacity: 0, ...config }),
    defaults: { duration: defaultDuration, ease: inEase }
  });

  gsap.registerEffect({
    name: 'slideOutRight',
    effect: (targets, config) => gsap.to(targets, { x: '100%', opacity: 0, ...config }),
    defaults: { duration: defaultDuration, ease: inEase }
  });

  gsap.registerEffect({
    name: 'slideOutTop',
    effect: (targets, config) => gsap.to(targets, { y: '-100%', opacity: 0, ...config }),
    defaults: { duration: defaultDuration, ease: inEase }
  });

  gsap.registerEffect({
    name: 'slideOutBottom',
    effect: (targets, config) => gsap.to(targets, { y: '100%', opacity: 0, ...config }),
    defaults: { duration: defaultDuration, ease: inEase }
  });

  // 4. Zoom / Scale (alias unificados)
  for (const name of ['zoomIn', 'scaleIn']) {
    gsap.registerEffect({
      name,
      effect: (targets, config) => {
        const rot = config.rotation !== undefined ? config.rotation : 0;
        return gsap.fromTo(targets, { scale: 0.85, opacity: 0, rotation: rot }, { scale: 1, opacity: 1, rotation: rot, ...config });
      },
      defaults: { duration: defaultDuration, ease: defaultEase }
    });
  }

  for (const name of ['zoomOut', 'scaleOut']) {
    gsap.registerEffect({
      name,
      effect: (targets, config) => gsap.to(targets, { scale: 0.85, opacity: 0, ...config }),
      defaults: { duration: defaultDuration, ease: inEase }
    });
  }

  // 5. Bounce
  gsap.registerEffect({
    name: 'bounceIn',
    effect: (targets, config) => gsap.fromTo(targets, { scale: 0.3, opacity: 0 }, { scale: 1, opacity: 1, ...config }),
    defaults: { duration: 0.55, ease: elasticEase }
  });

  gsap.registerEffect({
    name: 'bounceOut',
    effect: (targets, config) => gsap.to(targets, { scale: 0.3, opacity: 0, ...config }),
    defaults: { duration: defaultDuration, ease: inEase }
  });

  // 6. Spin
  gsap.registerEffect({
    name: 'spin',
    effect: (targets, config) => {
      const infinite = config.repeat === -1 || config.infinite;
      const duration = config.duration || 1.5;
      const tweenConfig = { ...config };
      delete tweenConfig.infinite;

      return gsap.to(targets, {
        rotation: 360,
        ease: 'none',
        duration: duration,
        repeat: infinite ? -1 : 0,
        ...tweenConfig
      });
    },
    defaults: { duration: 1.5 }
  });

  // 7. Pulse
  gsap.registerEffect({
    name: 'pulse',
    effect: (targets, config) => gsap.to(targets, {
      scale: 1.05,
      duration: 0.8,
      yoyo: true,
      repeat: -1,
      ease: 'power1.inOut',
      ...config
    })
  });

  // 8. Pulse Once
  gsap.registerEffect({
    name: 'pulseOnce',
    effect: (targets, config) => gsap.to(targets, {
      scale: 1.05,
      duration: 0.35,
      yoyo: true,
      repeat: 1,
      ease: 'power1.inOut',
      ...config
    })
  });
}

/**
 * Helper global para animar elementos con soporte de fallback CSS.
 * Expuesto como `window.animate(element, effect, options)`.
 *
 * @param {Element|string} element - Elemento o selector a animar
 * @param {string} effectName - Nombre de la animación (ej. 'fadeIn', 'slideInLeft')
 * @param {Object} [options={}] - Parámetros de configuración adicionales
 */
export function animate(element, effectName, options = {}) {
  if (typeof document === 'undefined') return;
  const el = typeof element === 'string' ? document.querySelector(element) : element;
  if (!el) return;

  // Respetar preferencia de movimiento reducido del sistema
  if (_animPrefersReducedMotion() && !options.ignoreReducedMotion) {
    el.classList.add('animated');
    if (typeof options.onComplete === 'function') {
      options.onComplete();
    }
    return;
  }

  // 1. ANIMACIÓN MEDIANTE GSAP (Si está disponible)
  if (_animHasGsap() && window.gsap.effects?.[effectName]) {
    const gsap = window.gsap;
    const gsapOptions = { ...options };

    // Si infinite es true, convertir al estándar de GSAP (repeat: -1); siempre eliminar para evitar 'Invalid property infinite'
    if (gsapOptions.infinite) {
      gsapOptions.repeat = -1;
    }
    delete gsapOptions.infinite;

    const initialRot = _animGetElementRotation(el);
    if (initialRot !== 0 && gsapOptions.rotation === undefined) {
      gsapOptions.rotation = initialRot;
    }

    // Limpiar propiedades temporales inline de GSAP al completar para devolver el control al CSS
    const originalComplete = gsapOptions.onComplete;
    const clearList = gsapOptions.clearProps || 'scale,translate,opacity,rotation';
    gsapOptions.onComplete = () => {
      gsap.set(el, { clearProps: clearList });
      if (typeof originalComplete === 'function') originalComplete();
    };

    el.classList.add('animated');
    gsap.effects[effectName](el, gsapOptions);
    return;
  }

  // 2. FALLBACK MEDIANTE CSS TRANSITIONS/KEYFRAMES
  const cssClass = _animEffectToClassMap[effectName] || effectName;

  // Detener animaciones previas
  el.classList.remove('animated', ...Object.values(_animEffectToClassMap));

  // Forzar reflow para reiniciar la animación en el navegador
  void el.offsetWidth;

  // Aplicar configuraciones personalizadas mediante variables CSS locales
  if (options.duration !== undefined && options.duration !== null) {
    const ms = typeof options.duration === 'number' ? `${options.duration * 1000}ms` : options.duration;
    el.style.setProperty('--animate-duration', ms);
  }
  if (options.delay !== undefined && options.delay !== null) {
    const ms = typeof options.delay === 'number' ? `${options.delay * 1000}ms` : options.delay;
    el.style.setProperty('--animate-delay', ms);
  }
  if (options.ease) {
    el.style.setProperty('--animate-ease', options.ease);
  }

  // Escuchar fin de animación para onComplete y limpiezas
  const handleAnimationEnd = (e) => {
    if (e.target !== el) return;
    el.removeEventListener('animationend', handleAnimationEnd);

    // Limpieza si se solicita
    if (options.clearProps) {
      el.style.removeProperty('--animate-duration');
      el.style.removeProperty('--animate-delay');
      el.style.removeProperty('--animate-ease');
      el.classList.remove('animated', cssClass);
    }

    if (typeof options.onComplete === 'function') {
      options.onComplete();
    }
  };

  el.addEventListener('animationend', handleAnimationEnd);

  // Aplicar clases para disparar animación CSS
  el.classList.add('animated', cssClass);
}

// Exponer la función al contexto global de forma segura
if (typeof window !== 'undefined') {
  window.animate = animate;
}

/**
 * Vincula de forma inteligente las animaciones de interacción con el mouse (hover, active) usando GSAP
 * si está disponible, permitiendo una personalización transparente con variables CSS.
 */
function _animHandleHoverIn(el) {
  if (!el || !_animHasGsap() || _animPrefersReducedMotion()) return;
  const gsap = window.gsap;
  const style = getComputedStyle(el);
  const durationIn = parseFloat(style.getPropertyValue('--hover-duration-in')) / 1000 || 0.25;

  if (el.classList.contains('hover-scale')) {
    const scale = parseFloat(style.getPropertyValue('--hover-scale')) || 1.05;
    gsap.to(el, { scale: scale, duration: durationIn, ease: 'back.out(1.5)', overwrite: 'auto' });
  }

  if (el.classList.contains('hover-scale-soft')) {
    const scaleVal = parseFloat(style.getPropertyValue('--hover-scale-soft'));
    const scale = (!isNaN(scaleVal) && scaleVal > 1.005) ? scaleVal : 1.02;
    const shadow = style.getPropertyValue('--hover-shadow-soft').trim() || '0 6px 12px rgba(0, 0, 0, 0.12)';
    const duration = parseFloat(style.getPropertyValue('--hover-duration-soft')) / 1000 || 0.35;
    gsap.to(el, { scale: scale, boxShadow: shadow, duration: duration, ease: 'power2.out', overwrite: 'auto' });
  }

  if (el.classList.contains('hover-shrink')) {
    const scaleShrink = parseFloat(style.getPropertyValue('--hover-scale-shrink')) || 0.95;
    gsap.to(el, { scale: scaleShrink, duration: durationIn, ease: 'power2.out', overwrite: 'auto' });
  }

  if (el.classList.contains('hover-lift')) {
    const yVal = style.getPropertyValue('--hover-y').trim() || '-6px';
    const shadow = style.getPropertyValue('--hover-shadow').trim() || '0 10px 20px rgba(0, 0, 0, 0.15)';
    gsap.to(el, { y: yVal, boxShadow: shadow, duration: durationIn, ease: 'power2.out', overwrite: 'auto' });
  }

  if (el.classList.contains('hover-lift-ns') || el.classList.contains('hover-lift-no-shadow')) {
    const yVal = style.getPropertyValue('--hover-y').trim() || '-6px';
    gsap.to(el, { y: yVal, duration: durationIn, ease: 'power2.out', overwrite: 'auto' });
  }

  if (el.classList.contains('hover-slide-right')) {
    const xVal = style.getPropertyValue('--hover-x').trim() || '6px';
    gsap.to(el, { x: xVal, duration: durationIn, ease: 'power2.out', overwrite: 'auto' });
  }

  if (el.classList.contains('hover-tilt')) {
    const rotateVal = style.getPropertyValue('--hover-rotate-tilt').trim() || '-3deg';
    const scale = parseFloat(style.getPropertyValue('--hover-scale')) || 1.05;
    gsap.to(el, { rotation: rotateVal, scale: scale, duration: durationIn, ease: 'back.out(1.5)', overwrite: 'auto' });
  }

  if (el.classList.contains('hover-spin')) {
    gsap.to(el, { rotation: 360, duration: 0.6, ease: 'power2.out', overwrite: 'auto' });
  }

  if (el.classList.contains('hover-glow')) {
    const glowColor = style.getPropertyValue('--hover-glow-color').trim() || 'rgba(255, 255, 255, 0.4)';
    gsap.to(el, { filter: `drop-shadow(0px 0px 8px ${glowColor})`, duration: durationIn, ease: 'power2.out', overwrite: 'auto' });
  }

  if (el.classList.contains('hover-arrow')) {
    const arrow = el.querySelector('svg, i');
    if (arrow) {
      gsap.to(arrow, { x: 5, duration: durationIn, ease: 'back.out(1.5)', overwrite: 'auto' });
    }
  }
}

function _animHandleHoverOut(el) {
  if (!el || !_animHasGsap()) return;
  const gsap = window.gsap;
  const style = getComputedStyle(el);
  const durationOut = parseFloat(style.getPropertyValue('--hover-duration-out')) / 1000 || 0.35;

  if (el.classList.contains('hover-scale') || el.classList.contains('hover-shrink')) {
    gsap.to(el, { scale: 1, duration: durationOut, ease: 'power2.out', overwrite: 'auto', clearProps: 'scale' });
  }

  if (el.classList.contains('hover-tilt')) {
    gsap.to(el, { scale: 1, rotation: 0, duration: durationOut, ease: 'power2.out', overwrite: 'auto', clearProps: 'scale,rotation' });
  }

  if (el.classList.contains('hover-scale-soft')) {
    const duration = parseFloat(style.getPropertyValue('--hover-duration-soft')) / 1000 || 0.35;
    gsap.to(el, {
      scale: 1,
      boxShadow: '0px 0px 0px rgba(0,0,0,0)',
      duration: duration,
      ease: 'power2.out',
      overwrite: 'auto',
      clearProps: 'boxShadow,scale'
    });
  }

  if (el.classList.contains('hover-lift')) {
    gsap.to(el, {
      y: 0,
      boxShadow: '0px 0px 0px rgba(0,0,0,0)',
      duration: durationOut,
      ease: 'power2.out',
      overwrite: 'auto',
      clearProps: 'boxShadow,y'
    });
  }

  if (el.classList.contains('hover-lift-ns') || el.classList.contains('hover-lift-no-shadow')) {
    gsap.to(el, { y: 0, duration: durationOut, ease: 'power2.out', overwrite: 'auto', clearProps: 'y' });
  }

  if (el.classList.contains('hover-slide-right')) {
    gsap.to(el, { x: 0, duration: durationOut, ease: 'power2.out', overwrite: 'auto', clearProps: 'x' });
  }

  if (el.classList.contains('hover-spin')) {
    gsap.to(el, { rotation: 0, duration: 0.6, ease: 'power2.out', overwrite: 'auto', clearProps: 'rotation' });
  }

  if (el.classList.contains('hover-glow')) {
    gsap.to(el, { filter: 'drop-shadow(0px 0px 0px rgba(0,0,0,0))', duration: durationOut, ease: 'power2.out', overwrite: 'auto', clearProps: 'filter' });
  }

  if (el.classList.contains('hover-arrow')) {
    const arrow = el.querySelector('svg, i');
    if (arrow) {
      gsap.to(arrow, { x: 0, duration: durationOut, ease: 'power2.out', overwrite: 'auto', clearProps: 'x' });
    }
  }
}

function _animHandlePressIn(el) {
  if (!el || !_animHasGsap() || _animPrefersReducedMotion()) return;
  const gsap = window.gsap;
  const style = getComputedStyle(el);
  const config = { scale: 0.97, y: 2, duration: 0.1, ease: 'power2.out', overwrite: 'auto' };
  if (el.classList.contains('hover-lift')) {
    config.boxShadow = style.getPropertyValue('--hover-shadow-active').trim() || '0 4px 8px rgba(0, 0, 0, 0.1)';
  }
  gsap.to(el, config);
}

function _animHandlePressOut(el) {
  if (!el || !_animHasGsap()) return;
  const gsap = window.gsap;
  const style = getComputedStyle(el);
  const durationOut = parseFloat(style.getPropertyValue('--hover-duration-out')) / 1000 || 0.35;

  let isHovered = false;
  if (el.isConnected && typeof el.matches === 'function') {
    try { isHovered = el.matches(':hover'); } catch (_) { isHovered = false; }
  }

  const hasLiftBox = el.classList.contains('hover-lift');
  const hasLiftNoShadow = el.classList.contains('hover-lift-ns') || el.classList.contains('hover-lift-no-shadow');
  const hasLift = hasLiftBox || hasLiftNoShadow;

  let scaleVal = 1;
  if (isHovered) {
    if (el.classList.contains('hover-scale')) {
      scaleVal = parseFloat(style.getPropertyValue('--hover-scale')) || 1.05;
    } else if (el.classList.contains('hover-scale-soft')) {
      const scaleSoft = parseFloat(style.getPropertyValue('--hover-scale-soft'));
      scaleVal = (!isNaN(scaleSoft) && scaleSoft > 1.005) ? scaleSoft : 1.02;
    } else if (el.classList.contains('hover-shrink')) {
      scaleVal = parseFloat(style.getPropertyValue('--hover-scale-shrink')) || 0.95;
    }
  }

  const yVal = (isHovered && hasLift) ? (style.getPropertyValue('--hover-y').trim() || '-6px') : 0;

  const tweenConfig = {
    scale: scaleVal,
    y: yVal,
    duration: durationOut,
    ease: 'power2.out',
    overwrite: 'auto'
  };

  if (hasLiftBox) {
    if (isHovered) {
      tweenConfig.boxShadow = style.getPropertyValue('--hover-shadow').trim() || '0 10px 20px rgba(0, 0, 0, 0.15)';
    } else {
      tweenConfig.boxShadow = '0px 0px 0px rgba(0,0,0,0)';
      tweenConfig.clearProps = 'scale,y,boxShadow';
    }
  } else if (!isHovered || (scaleVal === 1 && yVal === 0)) {
    tweenConfig.clearProps = 'scale,y';
  }

  gsap.to(el, tweenConfig);
}

/**
 * Vincula de forma inteligente las animaciones de interacción con el mouse (hover, active) usando GSAP
 * si está disponible, permitiendo una personalización transparente con variables CSS.
 * Utiliza delegación de eventos en el documento para garantizar soporte reactivo automático tanto
 * para elementos estáticos como dinámicos (cargados por fetch, innerHTML, pestañas o modales).
 */
export function initGsapHoverAnimations() {
  if (!_animHasGsap() || typeof document === 'undefined') return;

  if (typeof window !== 'undefined' && !window.__gsapHoverDelegated) {
    window.__gsapHoverDelegated = true;

    const hoverSelectors = [
      '.hover-scale',
      '.hover-scale-soft',
      '.hover-shrink',
      '.hover-lift',
      '.hover-lift-ns',
      '.hover-lift-no-shadow',
      '.hover-slide-right',
      '.hover-tilt',
      '.hover-spin',
      '.hover-glow',
      '.hover-press',
      '.hover-arrow'
    ];
    const selectorStr = hoverSelectors.join(', ');
    let activePressedEl = null;

    document.addEventListener('mouseover', (e) => {
      const el = e.target?.closest?.(selectorStr);
      if (!el) return;
      if (e.relatedTarget && el.contains(e.relatedTarget)) return;
      _animHandleHoverIn(el);
    }, true);

    document.addEventListener('mouseout', (e) => {
      const el = e.target?.closest?.(selectorStr);
      if (!el) return;
      if (e.relatedTarget && el.contains(e.relatedTarget)) return;
      _animHandleHoverOut(el);
    }, true);

    document.addEventListener('mousedown', (e) => {
      const el = e.target?.closest?.('.hover-press');
      if (!el) return;
      activePressedEl = el;
      _animHandlePressIn(el);
    }, true);

    const releasePressed = () => {
      if (!activePressedEl) return;
      const el = activePressedEl;
      activePressedEl = null;
      _animHandlePressOut(el);
    };

    document.addEventListener('mouseup', releasePressed, true);
    window.addEventListener('blur', releasePressed);
  }
}

/**
 * Obtiene o crea el IntersectionObserver único compartido para el fallback de `[data-animate]`.
 *
 * @returns {IntersectionObserver|null}
 */
function _animGetSharedDataObserver() {
  if (typeof window === 'undefined' || !('IntersectionObserver' in window)) return null;
  if (!_animSharedDataObserver) {
    _animSharedDataObserver = new IntersectionObserver((entries, observer) => {
      entries.forEach(entry => {
        if (!entry.isIntersecting) return;
        const target = entry.target;
        const cfg = _animDataConfigMap?.get(target) || { effect: 'fadeIn', options: {}, infinite: false };
        target.style.removeProperty('opacity');
        animate(target, cfg.effect, cfg.options);
        if (!cfg.infinite) {
          observer.unobserve(target);
          _animDataConfigMap?.delete(target);
        }
      });
    }, { threshold: 0.15 });
  }
  return _animSharedDataObserver;
}

/**
 * Inicializa el sistema reactivo de animaciones con IntersectionObserver.
 * Delega la gestión reactiva del viewport al módulo independiente scrollObserver.js.
 *
 * @function initObserverAnimations
 */
export function initObserverAnimations() {
  if (typeof initScrollObserver === 'function') {
    initScrollObserver();
  } else if (typeof window !== 'undefined' && window.ScrollObserver && typeof window.ScrollObserver.initScrollObserver === 'function') {
    window.ScrollObserver.initScrollObserver();
  }
}

/**
 * Inicializador automático del sistema de animaciones.
 * Escucha elementos con atributos 'data-animate' y contenedores '.observer'.
 */
export function animations() {
  initAnimations();
}

export function initAnimations() {
  if (typeof document === 'undefined') return;
  _animBooted = true;

  // Registrar efectos (idempotente)
  _animRegisterGsapEffects();

  // Activar compatibilidad GSAP para interacciones de mouse si GSAP está presente
  if (_animHasGsap()) {
    document.documentElement.classList.add('gsap-loaded');
    initGsapHoverAnimations();
  }

  // Activar observador reactivo de clases CSS (.observer, ob-N, dl-N)
  initObserverAnimations();

  // Bindeo de elementos con scroll trigger tradicional data-animate
  const animScrollElements = document.querySelectorAll('[data-animate]');
  const reducedMotion = _animPrefersReducedMotion();

  animScrollElements.forEach(el => {
    if (el.dataset.animateInitialized === '1') return;

    // Si ya está dentro de un contenedor .observer o tiene ob-N, ya lo procesó initObserverAnimations
    const classAttr = typeof el.getAttribute === 'function' ? (el.getAttribute('class') || '') : '';
    if (el.closest('.observer') || /(?:^|\s)ob-(?:desk-|mid-|sml-)?\d+(?:\s|$)/.test(classAttr)) {
      return;
    }

    el.dataset.animateInitialized = '1';

    const effect = el.dataset.animate || 'fadeIn';
    const triggerMode = el.dataset.animateTrigger || 'scroll'; // 'scroll', 'load'
    const duration = parseFloat(el.dataset.animateDuration);
    const delay = parseFloat(el.dataset.animateDelay);
    const ease = el.dataset.animateEase;
    const infinite = el.classList.contains('animate-infinite') || el.dataset.animateInfinite === 'true';

    const options = {};
    if (!Number.isNaN(duration)) options.duration = duration;
    if (!Number.isNaN(delay)) options.delay = delay;
    if (ease) options.ease = ease;
    if (infinite) options.infinite = true;

    if (triggerMode === 'load' || reducedMotion) {
      // Animar al cargar la página (o completar inmediatamente con prefers-reduced-motion)
      animate(el, effect, options);
    } else if (triggerMode === 'scroll') {
      // Animar al entrar al viewport (utilizando ScrollTrigger si está cargado)
      if (_animHasGsap() && _animHasScrollTrigger()) {
        const gsap = window.gsap;
        // Opacidad inicial cero para evitar flash
        gsap.set(el, { opacity: 0 });

        window.ScrollTrigger.create({
          trigger: el,
          start: 'top 85%',
          onEnter: () => {
            gsap.set(el, { opacity: 1 }); // Restaurar antes de la animación
            animate(el, effect, options);
          },
          once: !infinite
        });
      } else {
        const observer = _animGetSharedDataObserver();
        if (observer) {
          el.style.opacity = '0';
          _animDataConfigMap?.set(el, { effect, options, infinite });
          observer.observe(el);
        } else {
          // Fallback final: animar inmediatamente
          animate(el, effect, options);
        }
      }
    }
  });
}

// Auto-inicializar solo si no fue inicializado previamente por loader.js / jsConfig.json
if (typeof window !== 'undefined' && typeof document !== 'undefined') {
  const bootIfNeeded = () => {
    if (!_animBooted) initAnimations();
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootIfNeeded, { once: true });
  } else {
    setTimeout(bootIfNeeded, 0);
  }
}

