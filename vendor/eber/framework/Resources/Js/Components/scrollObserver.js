/**
 * Módulo Universal de Intersection Observer.
 * Gestiona de forma desacoplada y reactiva la detección de scroll en el viewport para animaciones, textos y callbacks.
 *
 * @module scrollObserver
 * @description Observa contenedores `.observer` y elementos autónomos `ob-*` para activar animaciones y callbacks al entrar en el viewport.
 *
 * @example
 * // HTML - Contenedor observado con retardo y animación al entrar en pantalla
 * <section class="observer">
 *   <div class="slide-in-bottom ob-20 dl-150">Elemento animado al hacer scroll</div>
 * </section>
 *
 * @example
 * // JavaScript - Callback personalizado al entrar un selector en el viewport
 * window.observe('.mi-tarjeta', (el) => {
 *   el.classList.add('is-visible');
 * }, { threshold: 0.25, once: true });
 *
 * @css .observer - Contenedor cuyos hijos animables se activan al entrar en pantalla
 * @css .ob-0 .. .ob-100 - Porcentaje de visibilidad requerido (ej. `.ob-25`)
 * @css .dl-100 .. .dl-1000 - Retardo de activación en milisegundos (ej. `.dl-200`)
 * @attribute data-ob-threshold - Umbral numérico personalizado entre `0` y `1` (opcional)
 * @attribute data-ob-delay - Retardo personalizado en milisegundos (opcional)
 * @attribute data-animate-delay - Retardo personalizado en segundos (opcional)
 * @attribute data-animate-duration - Duración personalizada en segundos (opcional)
 *
 * @returns {void}
 */

const OB_CLASS_REGEX = /(?:^|\s)ob-(?:desk-|mid-|sml-)?(\d+)(?:\s|$)/;
const DL_CLASS_REGEX = /(?:^|\s)dl-(?:desk-|mid-|sml-)?(\d+)(ms|s)?(?:\s|$)/;
const DUR_CLASS_REGEX = /(?:^|\s)(?:dur|duration)-(?:desk-|mid-|sml-)?(\d+)(ms|s)?(?:\s|$)/;

const CLASS_TO_EFFECT_MAP = Object.freeze({
  'fade-in': 'fadeIn',
  'fade-out': 'fadeOut',
  'slide-in-left': 'slideInLeft',
  'slide-in-right': 'slideInRight',
  'slide-in-top': 'slideInTop',
  'slide-in-bottom': 'slideInBottom',
  'slide-out-left': 'slideOutLeft',
  'slide-out-right': 'slideOutRight',
  'slide-out-top': 'slideOutTop',
  'slide-out-bottom': 'slideOutBottom',
  'zoom-in': 'zoomIn',
  'zoom-out': 'zoomOut',
  'scale-in': 'scaleIn',
  'scale-out': 'scaleOut',
  'bounce-in': 'bounceIn',
  'bounce-out': 'bounceOut',
  'spin': 'spin',
  'pulse': 'pulse',
  'pulse-once': 'pulseOnce'
});

const EFFECT_AND_TEXT_CLASSES = new Set([
  ...Object.keys(CLASS_TO_EFFECT_MAP),
  'text-animation'
]);

const SHARED_POOLS = typeof WeakMap !== 'undefined' ? new WeakMap() : null;
const OBSERVED_ELEMENT_META = typeof WeakMap !== 'undefined' ? new WeakMap() : null;
let fineThresholdsCache = null;
let scrollObserverBooted = false;

/**
 * Obtiene el mapa de observadores activos (para compatibilidad con API pública).
 *
 * @returns {Map<Element, IntersectionObserver>}
 */
function getActiveObservers() {
  if (typeof window !== 'undefined') {
    if (!window._activeScrollObservers) {
      window._activeScrollObservers = new Map();
    }
    return window._activeScrollObservers;
  }
  return new Map();
}

/**
 * Obtiene la lista de umbrales finos (0.00 a 1.00 de 2% en 2%) cacheada.
 *
 * @returns {Array<number>}
 */
function getFineThresholds() {
  if (fineThresholdsCache) return fineThresholdsCache;
  if (typeof window !== 'undefined' && window._fineThresholds) {
    fineThresholdsCache = window._fineThresholds;
    return fineThresholdsCache;
  }
  const thresholds = [];
  for (let i = 0; i <= 100; i += 2) {
    thresholds.push(i / 100);
  }
  fineThresholdsCache = thresholds;
  if (typeof window !== 'undefined') {
    window._fineThresholds = thresholds;
  }
  return thresholds;
}

/**
 * Lee de forma segura el atributo class de elementos HTML y SVG.
 *
 * @param {Element} el
 * @returns {string}
 */
function getElementClassAttr(el) {
  if (!el || typeof el.getAttribute !== 'function') return '';
  return el.getAttribute('class') || '';
}

/**
 * Calcula el ratio de intersección efectivo respecto al viewport/elemento.
 *
 * @param {IntersectionObserverEntry} entry
 * @returns {number}
 */
function computeScrollRatio(entry) {
  const rect = entry.boundingClientRect;
  const vh = (typeof window !== 'undefined' && window.innerHeight) || document.documentElement.clientHeight || 0;
  const enteredDistance = vh - rect.top;
  const scrollRatio = rect.height > 0 ? (enteredDistance / rect.height) : 0;
  return Math.min(1, Math.max(entry.intersectionRatio || 0, scrollRatio));
}

/**
 * Extrae el umbral numérico (0.0 a 1.0) desde las clases ob-N o atributos del elemento.
 *
 * @param {Element} el Elemento DOM a inspeccionar.
 * @returns {number} Umbral entre 0.0 y 1.0 (por defecto 0.15).
 */
export function extractThreshold(el) {
  if (!el) return 0.15;
  const classAttr = getElementClassAttr(el);
  const match = classAttr.match(OB_CLASS_REGEX);
  if (match) {
    const pct = parseInt(match[1], 10);
    return Math.min(1, Math.max(0, pct / 100));
  }
  if (el.dataset && el.dataset.obThreshold !== undefined && el.dataset.obThreshold !== '') {
    const val = parseFloat(el.dataset.obThreshold);
    if (!Number.isNaN(val)) return Math.min(1, Math.max(0, val));
  }
  return 0.15;
}

/**
 * Extrae el retardo en segundos desde las clases dl-N (ej: dl-200 -> 0.2s) o atributos data-animate-delay / data-ob-delay.
 *
 * @param {Element} el Elemento DOM a inspeccionar.
 * @returns {number|null} Retardo en segundos o null si no existe.
 */
export function extractDelay(el) {
  if (!el) return null;
  const classAttr = getElementClassAttr(el);
  const match = classAttr.match(DL_CLASS_REGEX);
  if (match) {
    const num = parseFloat(match[1]);
    const unit = match[2] || 'ms';
    return unit === 's' ? num : num / 1000;
  }
  if (el.dataset) {
    if (el.dataset.animateDelay !== undefined && el.dataset.animateDelay !== '') {
      const val = parseFloat(el.dataset.animateDelay);
      if (!Number.isNaN(val)) return val;
    }
    if (el.dataset.obDelay !== undefined && el.dataset.obDelay !== '') {
      const raw = String(el.dataset.obDelay).trim();
      const val = parseFloat(raw);
      if (!Number.isNaN(val)) {
        return raw.endsWith('s') && !raw.endsWith('ms') ? val : val / 1000;
      }
    }
  }
  return null;
}

/**
 * Extrae la duración en segundos desde las clases dur-N (ej: dur-400 -> 0.4s) o atributos del elemento.
 *
 * @param {Element} el Elemento DOM a inspeccionar.
 * @returns {number|null} Duración en segundos o null si no existe.
 */
export function extractDuration(el) {
  if (!el) return null;
  const classAttr = getElementClassAttr(el);
  const match = classAttr.match(DUR_CLASS_REGEX);
  if (match) {
    const num = parseFloat(match[1]);
    const unit = match[2] || 'ms';
    return unit === 's' ? num : num / 1000;
  }
  if (el.classList) {
    if (el.classList.contains('animate-slower')) return 1.2;
    if (el.classList.contains('animate-slow')) return 0.8;
    if (el.classList.contains('animate-fast')) return 0.25;
  }
  if (el.dataset && el.dataset.animateDuration !== undefined && el.dataset.animateDuration !== '') {
    const val = parseFloat(el.dataset.animateDuration);
    if (!Number.isNaN(val)) return val;
  }
  return null;
}

/**
 * Detecta el nombre del efecto de animación configurado en las clases o atributos del elemento.
 *
 * @param {Element} el
 * @returns {string|null}
 */
export function extractEffect(el) {
  if (!el) return null;
  if (el.dataset && el.dataset.animate !== undefined) {
    return el.dataset.animate || 'fadeIn';
  }
  if (el.classList) {
    for (const cls of el.classList) {
      if (CLASS_TO_EFFECT_MAP[cls]) {
        return CLASS_TO_EFFECT_MAP[cls];
      }
    }
  }
  return OB_CLASS_REGEX.test(getElementClassAttr(el)) ? 'fadeIn' : null;
}

/**
 * Ejecuta la acción correspondiente al entrar en pantalla:
 * - Si es .text-animation, activa el motor de textos (window.TextAnimator).
 * - Si tiene animaciones CSS/GSAP clásicas, llama a window.animate.
 * - Añade la clase .animated y marca data-ob-animated="true" para hacer visible el elemento.
 *
 * @param {Element} el
 * @param {Object} [options={}]
 */
export function triggerElementAction(el, options = {}) {
  if (!el) return;
  if (el.dataset?.obAnimated === 'true' && !options.infinite) return;
  if (el.dataset) {
    el.dataset.obAnimated = 'true';
  }
  el.classList?.add('animated');

  // Disparar evento personalizado una única vez por activación
  if (!options._skipInviewDispatch) {
    const detail = options._inviewDetail || { element: el, options };
    el.dispatchEvent(new CustomEvent('inview', {
      bubbles: true,
      detail
    }));
  }

  // 1. Textos animados (.text-animation)
  if (el.classList?.contains('text-animation')) {
    const runText = () => {
      if (!el.isConnected) return;
      if (typeof window !== 'undefined' && window.TextAnimator?.playTextAnimation) {
        window.TextAnimator.playTextAnimation(el);
      }
    };

    if (typeof window !== 'undefined' && window.TextAnimator) {
      runText();
    } else {
      setTimeout(runText, 60);
    }
    return;
  }

  // 2. Animaciones clásicas CSS / GSAP del framework mediante window.animate
  const detectedEffect = options.effect || extractEffect(el);
  const effect = detectedEffect || (!options._skipDefaultEffect ? 'fadeIn' : null);

  if (effect && typeof window !== 'undefined' && typeof window.animate === 'function') {
    const animOptions = {
      infinite: Boolean(options.infinite || el.classList?.contains('animate-infinite') || el.dataset?.animateInfinite === 'true')
    };
    const delay = options.delay !== undefined ? options.delay : extractDelay(el);
    const duration = options.duration !== undefined ? options.duration : extractDuration(el);
    if (delay !== null && delay !== undefined) animOptions.delay = delay;
    if (duration !== null && duration !== undefined) animOptions.duration = duration;

    window.animate(el, effect, animOptions);
  }
}

/**
 * Obtiene o crea un IntersectionObserver compartido por `(root, rootMargin)`.
 *
 * @param {Element|null} root
 * @param {string} rootMargin
 * @returns {{ observer: IntersectionObserver, entries: Map<Element, Function>, release: Function }}
 */
function getSharedPool(root, rootMargin) {
  const rootKey = root || (typeof document !== 'undefined' ? document : null);
  let marginMap = SHARED_POOLS?.get(rootKey);
  if (!marginMap) {
    marginMap = new Map();
    SHARED_POOLS?.set(rootKey, marginMap);
  }

  const normalizedMargin = rootMargin || '0px';
  let pool = marginMap.get(normalizedMargin);
  if (pool) return pool;

  const entriesMap = new Map();
  const observer = new IntersectionObserver((ioEntries) => {
    ioEntries.forEach(entry => {
      const handler = entriesMap.get(entry.target);
      if (handler) handler(entry);
    });
  }, {
    root: root || null,
    rootMargin: normalizedMargin,
    threshold: getFineThresholds()
  });

  pool = {
    observer,
    entries: entriesMap,
    release(target) {
      observer.unobserve(target);
      entriesMap.delete(target);
      if (entriesMap.size === 0) {
        observer.disconnect();
        marginMap.delete(normalizedMargin);
      }
    }
  };

  marginMap.set(normalizedMargin, pool);
  return pool;
}

/**
 * Registra un elemento en un pool compartido y guarda su meta para limpieza sin fugas.
 *
 * @param {Element} el
 * @param {Element|null} root
 * @param {string} rootMargin
 * @param {Function} handler
 * @returns {IntersectionObserver}
 */
function registerInSharedPool(el, root, rootMargin, handler) {
  const prevMeta = OBSERVED_ELEMENT_META?.get(el);
  if (prevMeta) {
    prevMeta.pool.release(el);
  }
  const pool = getSharedPool(root, rootMargin);
  pool.entries.set(el, handler);
  OBSERVED_ELEMENT_META?.set(el, { pool });
  pool.observer.observe(el);
  return pool.observer;
}

/**
 * Observa cualquier elemento o lista de elementos del DOM con IntersectionObserver universal.
 *
 * @param {string|Element|NodeList|Array} target Selector CSS o elemento(s) a observar.
 * @param {Function} [onEnter=null] Callback ejecutado cuando el elemento entra al umbral (recibe: el, entry).
 * @param {Object} [options={}] Opciones de configuración.
 * @param {number|Array} [options.threshold] Umbral específico (ej: 0.25). Si se omite, se extrae de ob-* o 0.15.
 * @param {string} [options.rootMargin="0px"] Margen del viewport.
 * @param {Element|null} [options.root=null] Elemento raíz contenedor (null = viewport).
 * @param {boolean} [options.once=true] Si true, deja de observar tras el primer disparo.
 * @param {Function} [options.onLeave=null] Callback ejecutado cuando el elemento sale del viewport.
 * @returns {Map<Element, IntersectionObserver>} Mapa de observadores activos.
 */
export function observe(target, onEnter = null, options = {}) {
  const elements = resolveElements(target);
  const activeObservers = getActiveObservers();
  if (elements.length === 0) return activeObservers;

  const hasCallback = typeof onEnter === 'function';
  const actionOptions = hasCallback ? { ...options, _skipDefaultEffect: true } : options;

  if (typeof window === 'undefined' || !('IntersectionObserver' in window)) {
    elements.forEach(el => {
      if (hasCallback) onEnter(el, null);
      triggerElementAction(el, actionOptions);
    });
    return activeObservers;
  }

  const once = options.once !== false && !options.infinite;
  const rootMargin = options.rootMargin || '0px';
  const root = options.root || null;

  elements.forEach(el => {
    // Evitar fugas si el mismo elemento ya estaba observado
    if (activeObservers.has(el) || OBSERVED_ELEMENT_META?.has(el)) {
      unobserve(el);
    }

    const threshold = options.threshold !== undefined
      ? options.threshold
      : extractThreshold(el);
    const requiredRatio = typeof threshold === 'number' ? threshold : (threshold[0] ?? 0.15);
    let entered = false;

    const observer = registerInSharedPool(el, root, rootMargin, (entry) => {
      if (!entry.isIntersecting && entry.intersectionRatio <= 0) {
        if (entered) {
          entered = false;
          if (typeof options.onLeave === 'function') {
            options.onLeave(el, entry);
          }
        }
        return;
      }

      const currentRatio = computeScrollRatio(entry);

      if (currentRatio >= requiredRatio) {
        if (entered && !once) return;
        entered = true;

        if (hasCallback) {
          onEnter(el, entry);
        }

        triggerElementAction(el, {
          ...actionOptions,
          _inviewDetail: { element: el, entry, ratio: currentRatio, options }
        });

        if (once) {
          unobserve(el);
        }
      } else if (entered && !entry.isIntersecting) {
        entered = false;
        if (typeof options.onLeave === 'function') {
          options.onLeave(el, entry);
        }
      }
    });

    activeObservers.set(el, observer);
  });

  return activeObservers;
}

/**
 * Deja de observar un elemento o selector específico.
 *
 * @param {string|Element|NodeList|Array} target Selector o elemento a desvincular.
 */
export function unobserve(target) {
  const elements = resolveElements(target);
  const activeObservers = getActiveObservers();
  elements.forEach(el => {
    const meta = OBSERVED_ELEMENT_META?.get(el);
    if (meta) {
      meta.pool.release(el);
      OBSERVED_ELEMENT_META.delete(el);
    } else {
      const obs = activeObservers.get(el);
      if (obs) obs.unobserve(el);
    }
    activeObservers.delete(el);
  });
}

/**
 * Resuelve selectores, NodeLists, Arrays o elementos individuales en un array plano de Elements.
 *
 * @param {any} target
 * @returns {Array<Element>}
 */
function resolveElements(target) {
  if (!target || typeof document === 'undefined') return [];
  if (typeof target === 'string') {
    try {
      return Array.from(document.querySelectorAll(target));
    } catch (_) {
      return [];
    }
  }
  if (typeof Element !== 'undefined' && target instanceof Element) {
    return [target];
  }
  if (target && target.nodeType === 1) {
    return [target];
  }
  if (typeof target[Symbol.iterator] === 'function') {
    return Array.from(target).filter(item => item && item.nodeType === 1);
  }
  return [];
}

/**
 * Verifica si un elemento pertenece al sistema ob-* o animación declarativa.
 *
 * @param {Element} el
 * @returns {boolean}
 */
function isValidObservedTarget(el) {
  if (!el) return false;
  if (el.hasAttribute?.('data-observe') || el.hasAttribute?.('data-animate')) return true;
  const classAttr = getElementClassAttr(el);
  if (OB_CLASS_REGEX.test(classAttr)) return true;
  if (el.classList) {
    for (const cls of el.classList) {
      if (EFFECT_AND_TEXT_CLASSES.has(cls)) return true;
    }
  }
  return false;
}

/**
 * Inicializa el escaneo y monitoreo automático reactivo para contenedores '.observer' y elementos 'ob-*'.
 *
 * @function initScrollObserver
 */
export function initScrollObserver() {
  if (typeof window === 'undefined' || typeof document === 'undefined') return;
  scrollObserverBooted = true;

  if (!('IntersectionObserver' in window)) {
    document.querySelectorAll('.observer [class*="ob-"], .observer [data-animate], [class*="ob-"], [data-observe]').forEach(el => {
      if (isValidObservedTarget(el)) {
        triggerElementAction(el);
      }
    });
    return;
  }

  // 1. Manejo de Contenedores .observer (compartiendo el pool root=null, rootMargin='0px')
  const childSelector = [
    '[class*="ob-"]',
    '.text-animation',
    '[data-animate]',
    ...Object.keys(CLASS_TO_EFFECT_MAP).map(c => `.${c}`)
  ].join(', ');

  const observerContainers = document.querySelectorAll('.observer');

  observerContainers.forEach(container => {
    if (container.dataset.obContainerBound === 'true') return;
    container.dataset.obContainerBound = 'true';

    const allDescendants = Array.from(container.querySelectorAll(childSelector));
    const animChildren = allDescendants.filter(el => el.closest('.observer') === container && isValidObservedTarget(el));

    if (animChildren.length === 0) return;

    const items = animChildren.map(el => ({
      element: el,
      threshold: extractThreshold(el),
      delay: extractDelay(el),
      duration: extractDuration(el),
      effect: extractEffect(el),
      infinite: el.classList.contains('animate-infinite') || el.dataset.animateInfinite === 'true',
      animated: false
    }));

    const hasInfinite = items.some(it => it.infinite);

    registerInSharedPool(container, null, '0px', (entry) => {
      if (!entry.isIntersecting && entry.intersectionRatio <= 0) return;

      const currentRatio = computeScrollRatio(entry);
      let allDone = true;

      items.forEach(item => {
        if (item.animated && !item.infinite) return;

        if (currentRatio >= item.threshold) {
          item.animated = true;
          triggerElementAction(item.element, {
            delay: item.delay,
            duration: item.duration,
            infinite: item.infinite,
            effect: item.effect
          });
        } else {
          allDone = false;
        }
      });

      if (allDone && !hasInfinite) {
        unobserve(container);
      }
    });
  });

  // 2. Manejo de Elementos Autónomos (fuera de cualquier contenedor .observer)
  const autonomousElements = document.querySelectorAll('[class*="ob-"], [data-observe]');
  autonomousElements.forEach(el => {
    if (el.closest('.observer')) return;
    if (el.dataset.obElementBound === 'true') return;
    if (!el.hasAttribute('data-observe') && !OB_CLASS_REGEX.test(getElementClassAttr(el))) return;

    el.dataset.obElementBound = 'true';

    const threshold = extractThreshold(el);
    const delay = extractDelay(el);
    const duration = extractDuration(el);
    const effect = extractEffect(el);
    const infinite = el.classList.contains('animate-infinite') || el.dataset.animateInfinite === 'true';

    registerInSharedPool(el, null, '0px', (entry) => {
      if (!entry.isIntersecting && entry.intersectionRatio <= 0) return;

      const currentRatio = computeScrollRatio(entry);

      if (currentRatio >= threshold) {
        triggerElementAction(el, {
          delay,
          duration,
          infinite,
          effect
        });
        if (!infinite) {
          unobserve(el);
        }
      }
    });
  });
}

/**
 * Función exportada estándar para el framework
 */
export function scrollObserver() {
  initScrollObserver();
}

// Auto-inicialización y exposición global segura
if (typeof window !== 'undefined' && typeof document !== 'undefined') {
  window.ScrollObserver = {
    observe,
    unobserve,
    extractThreshold,
    extractDelay,
    extractDuration,
    extractEffect,
    triggerElementAction,
    initScrollObserver,
    scrollObserver
  };

  // Helper directo global
  window.observe = observe;

  const bootIfNeeded = () => {
    if (!scrollObserverBooted) initScrollObserver();
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootIfNeeded, { once: true });
  } else {
    setTimeout(bootIfNeeded, 0);
  }
}
