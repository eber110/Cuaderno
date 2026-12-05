/**
 * Librería universal de animaciones para texto y contadores numéricos en Vanilla JS.
 * Descubre e inicializa automáticamente todos los elementos con la clase `.text-animation`.
 *
 * @module textAnimator
 * @description Anima textos y contadores numéricos mediante clases `.text-animation` (scramble, typewriter, fade-blur, slide-up, split-chars y counter).
 *
 * @example
 * // HTML - Efectos de texto y contador numérico
 * <h1 class="text-animation text-fade-blur">Título animado</h1>
 * <p class="text-animation text-typewriter">Texto escrito carácter a carácter</p>
 * <span class="text-animation text-counter" data-end="1250" data-prefix="$">0</span>
 *
 * @example
 * // HTML - Efectos continuos en bucle
 * <span class="text-animation text-loop-shimmer">Brillo continuo</span>
 *
 * @css .text-animation - Clase base requerida para inicializar cualquier animación de texto
 * @css .text-scramble / .text-typewriter / .text-fade-blur - Variantes de efecto de entrada
 * @css .text-slide-up / .text-split-chars / .text-counter - Variantes de desplazamiento y contador
 * @css .text-loop-pulse / .text-loop-shimmer / .text-loop-breathing - Animaciones continuas en bucle
 * @attribute data-end - Valor numérico final para `.text-counter` (opcional, alias de `data-target`)
 * @attribute data-target - Valor numérico final para `.text-counter` (opcional)
 * @attribute data-prefix - Prefijo de texto para `.text-counter` (opcional)
 * @attribute data-suffix - Sufijo de texto para `.text-counter` (opcional)
 *
 * @returns {void}
 */

const _taScrambleGlyphs = "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";
const _taObClassRegex = /(?:^|\s)ob-(?:desk-|mid-|sml-)?\d+(?:\s|$)/;
const _taCleanupTextClasses = [
  "is-exiting",
  "text-exit-fade-blur",
  "text-exit-slide-down",
  "text-exit-collapse",
  "anim-scramble-active"
];

const _taActiveAnimations = typeof WeakMap !== "undefined" ? new WeakMap() : null;
let _taBooted = false;

/**
 * Indica si el usuario prefiere movimiento reducido.
 *
 * @returns {boolean}
 */
function _taPrefersReducedMotion() {
  return typeof window !== "undefined"
    && typeof window.matchMedia === "function"
    && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
}

/**
 * Lee de forma segura el atributo class (compatible con HTML y SVG).
 *
 * @param {Element} el
 * @returns {string}
 */
function _taGetElementClassAttr(el) {
  if (!el || typeof el.getAttribute !== "function") return "";
  return el.getAttribute("class") || "";
}

/**
 * Cancela cualquier animación/temporizador pendiente asociado a un elemento.
 *
 * @param {Element} el
 */
function _taCancelActiveAnimation(el) {
  const active = _taActiveAnimations?.get(el);
  if (active && typeof active.cancel === "function") {
    active.cancel();
  }
  _taActiveAnimations?.delete(el);
}

/**
 * Detecta la variante de efecto configurada en el elemento o su memoria `dataset.textEffect`.
 *
 * @param {Element} el
 * @returns {string|null}
 */
function _taDetectEffect(el) {
  if (!el) return null;
  if (el.classList.contains("text-counter") || el.dataset?.animCounter !== undefined) return "counter";
  if (el.classList.contains("text-scramble")) return "scramble";
  if (el.classList.contains("text-typewriter")) return "typewriter";
  if (el.classList.contains("text-split-chars")) return "split-chars";
  if (el.classList.contains("text-slide-up")) return "slide-up";
  if (el.classList.contains("text-fade-blur")) return "fade-blur";
  return el.dataset?.textEffect || null;
}

/**
 * Funciones de Easing matemáticas
 */
export const EASING = {
  easeOutExpo: (t) => (t === 1 ? 1 : 1 - Math.pow(2, -10 * t)),
  easeOutCubic: (t) => 1 - Math.pow(1 - t, 3),
  easeInOutQuad: (t) => (t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2),
  linear: (t) => t
};

/**
 * Formatea un número agregando separadores de miles y decimales
 *
 * @param {number} value Valor numérico.
 * @param {number} decimals Cantidad de decimales.
 * @returns {string} Número formateado.
 */
export function formatNumber(value, decimals = 0) {
  const parts = Number(value).toFixed(decimals).split(".");
  parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ",");
  return parts.join(".");
}

/**
 * Anima un contador numérico con suavidad matemática (LERP / Easing).
 *
 * @param {HTMLElement} el Elemento DOM objetivo.
 * @param {Object} options Opciones de configuración.
 * @returns {Object} Controlador con método cancel().
 */
export function animateCounter(el, options = {}) {
  if (!el) return null;

  if (el._counterController && typeof el._counterController.cancel === "function") {
    el._counterController.cancel();
  }

  const start = options.start !== undefined ? Number(options.start) : 0;
  const end = options.end !== undefined ? Number(options.end) : 100;
  const duration = options.duration || 1200;
  const decimals = options.decimals !== undefined ? options.decimals : 0;
  const prefix = options.prefix || "";
  const suffix = options.suffix || "";
  const easeFn = options.easing || EASING.easeOutExpo;
  const onUpdate = options.onUpdate || null;
  const onComplete = options.onComplete || null;

  if (_taPrefersReducedMotion()) {
    const finalText = `${prefix}${formatNumber(end, decimals)}${suffix}`;
    el.textContent = finalText;
    if (onUpdate) onUpdate(finalText, end, 1);
    if (onComplete) onComplete();
    return { cancel: () => {} };
  }

  let startTime = null;
  let rafId = null;
  let isCancelled = false;

  function step(timestamp) {
    if (isCancelled || !el.isConnected) {
      el._counterController = null;
      return;
    }
    if (!startTime) startTime = timestamp;

    const elapsed = timestamp - startTime;
    const progress = Math.min(elapsed / duration, 1);
    const easedProgress = easeFn(progress);

    const currentVal = start + (end - start) * easedProgress;
    const formatted = `${prefix}${formatNumber(currentVal, decimals)}${suffix}`;

    el.textContent = formatted;

    if (onUpdate) {
      onUpdate(formatted, currentVal, progress);
    }

    if (progress < 1) {
      rafId = requestAnimationFrame(step);
    } else {
      el.textContent = `${prefix}${formatNumber(end, decimals)}${suffix}`;
      el._counterController = null;
      if (onComplete) onComplete();
    }
  }

  rafId = requestAnimationFrame(step);

  const controller = {
    cancel: () => {
      isCancelled = true;
      if (rafId) cancelAnimationFrame(rafId);
      el._counterController = null;
    }
  };

  el._counterController = controller;
  return controller;
}

/**
 * Anima un elemento de texto según su efecto (scramble, typewriter, fade-blur, slide-up, split-chars).
 *
 * @param {HTMLElement} el Elemento DOM objetivo.
 * @param {string} effect Tipo de efecto.
 * @param {Object} options Opciones adicionales.
 * @returns {Promise<void>}
 */
export function animateText(el, effect = "fade-blur", options = {}) {
  if (!el) return Promise.resolve();

  // Cancelar animaciones, intervalos y timeouts activos previos en este elemento
  _taCancelActiveAnimation(el);

  // Preservar efecto original para poder re-reproducir tras salidas
  if (el.dataset && effect) {
    el.dataset.textEffect = effect;
  }

  // Eliminar cursor previo de typewriter si existe (dentro o como hermano adyacente)
  const prevCursor = el.querySelector?.(".anim-typewriter-cursor");
  if (prevCursor) prevCursor.remove();
  const next = el.nextElementSibling;
  if (next && next.classList.contains("anim-typewriter-cursor")) {
    next.remove();
  }

  const hadFadeBlur = el.classList.contains("text-fade-blur");
  const hadSlideUp = el.classList.contains("text-slide-up");

  // Limpiar clases de animación y salida previas
  el.classList.remove("text-fade-blur", "text-slide-up", ..._taCleanupTextClasses);

  const text = options.text !== undefined
    ? options.text
    : (el.dataset.originalText || el.textContent.trim());

  if (!el.dataset.originalText && text) {
    el.dataset.originalText = text;
  }

  if (_taPrefersReducedMotion()) {
    el.textContent = text;
    return Promise.resolve();
  }

  return new Promise((resolve) => {
    let intervalId = null;
    const timeoutIds = [];
    let settled = false;
    let restoreScrambleSize = null;

    const finish = () => {
      if (settled) return;
      settled = true;
      if (intervalId) {
        clearInterval(intervalId);
        intervalId = null;
      }
      timeoutIds.forEach(id => clearTimeout(id));
      timeoutIds.length = 0;
      if (restoreScrambleSize) {
        restoreScrambleSize();
        restoreScrambleSize = null;
      }
      if (_taActiveAnimations?.get(el)?.cancel === cancel) {
        _taActiveAnimations.delete(el);
      }
      resolve();
    };

    const cancel = () => {
      el.classList.remove("anim-scramble-active");
      finish();
    };

    _taActiveAnimations?.set(el, { cancel });

    const scheduleTimeout = (fn, ms) => {
      const id = setTimeout(() => {
        if (settled || !el.isConnected) {
          finish();
          return;
        }
        fn();
      }, ms);
      timeoutIds.push(id);
      return id;
    };

    switch (effect) {
      case "scramble":
      case "decoder": {
        const duration = options.duration || 1100;
        const totalFrames = Math.max(18, Math.floor(duration / 30));
        let frame = 0;

        // Usar medición previa si viene en batch o medir dimensiones antes de mutar
        const layoutWidth = options._measuredWidth !== undefined ? options._measuredWidth : el.offsetWidth;
        const layoutHeight = options._measuredHeight !== undefined ? options._measuredHeight : el.offsetHeight;
        const originalMinWidth = el.style.minWidth;
        const originalMinHeight = el.style.minHeight;

        if (layoutWidth > 0 && !originalMinWidth) {
          el.style.minWidth = `${Math.ceil(layoutWidth)}px`;
        }
        if (layoutHeight > 0 && !originalMinHeight) {
          el.style.minHeight = `${Math.ceil(layoutHeight)}px`;
        }

        restoreScrambleSize = () => {
          if (originalMinWidth) {
            el.style.minWidth = originalMinWidth;
          } else {
            el.style.removeProperty("min-width");
          }
          if (originalMinHeight) {
            el.style.minHeight = originalMinHeight;
          } else {
            el.style.removeProperty("min-height");
          }
        };

        el.classList.add("anim-scramble-active");

        intervalId = setInterval(() => {
          if (settled || !el.isConnected) {
            el.classList.remove("anim-scramble-active");
            finish();
            return;
          }
          frame++;
          const progress = frame / totalFrames;
          const revealedCharsCount = Math.floor(progress * text.length);

          let output = "";
          for (let i = 0; i < text.length; i++) {
            const char = text[i];
            if (char === " " || char === "•" || char === "-" || char === ":" || char === "%") {
              output += char;
            } else if (i < revealedCharsCount) {
              output += char;
            } else {
              output += _taScrambleGlyphs[Math.floor(Math.random() * _taScrambleGlyphs.length)];
            }
          }

          el.textContent = output;

          if (frame >= totalFrames) {
            el.textContent = text;
            el.classList.remove("anim-scramble-active");
            finish();
          }
        }, 30);
        break;
      }

      case "typewriter": {
        const speed = options.speed || 40;
        const showCursor = options.showCursor !== false;
        el.textContent = "";

        const textSpan = document.createElement("span");
        textSpan.className = "anim-typewriter-text";
        el.appendChild(textSpan);

        let cursor = null;
        if (showCursor) {
          cursor = document.createElement("span");
          cursor.className = "anim-typewriter-cursor";
          el.appendChild(cursor);
        }

        let charIndex = 0;
        intervalId = setInterval(() => {
          if (settled || !el.isConnected) {
            finish();
            return;
          }
          if (charIndex < text.length) {
            textSpan.textContent += text[charIndex];
            charIndex++;
          } else {
            clearInterval(intervalId);
            intervalId = null;
            if (cursor && options.keepCursor !== true) {
              scheduleTimeout(() => {
                if (cursor.parentNode) cursor.remove();
              }, 1200);
            }
            // Resolver inmediatamente tras terminar escritura (cursor cleanup queda en background)
            settled = true;
            if (_taActiveAnimations?.get(el)?.cancel === cancel) {
              _taActiveAnimations.delete(el);
            }
            resolve();
          }
        }, speed);
        break;
      }

      case "split-chars": {
        el.textContent = "";
        const charDelay = options.delay || 30;
        const fragment = document.createDocumentFragment();

        [...text].forEach((char, index) => {
          const span = document.createElement("span");
          span.className = "anim-char-item";
          span.textContent = char === " " ? "\u00A0" : char;
          span.style.animationDelay = `${index * charDelay}ms`;
          fragment.appendChild(span);
        });

        el.appendChild(fragment);
        scheduleTimeout(finish, text.length * charDelay + 500);
        break;
      }

      case "slide-up": {
        el.textContent = text;
        if (hadSlideUp && !options._skipReflow) void el.offsetWidth;
        el.classList.add("text-slide-up");
        scheduleTimeout(finish, 700);
        break;
      }

      case "fade-blur":
      default: {
        el.textContent = text;
        if (hadFadeBlur && !options._skipReflow) void el.offsetWidth;
        el.classList.add("text-fade-blur");
        scheduleTimeout(finish, 800);
        break;
      }
    }
  });
}

/**
 * Anima la salida de un elemento individual
 *
 * @param {HTMLElement} el Elemento DOM.
 * @param {Object} options Opciones de salida.
 * @returns {Promise<void>}
 */
export function animateExit(el, options = {}) {
  if (!el) return Promise.resolve();

  _taCancelActiveAnimation(el);

  const detectedEffect = _taDetectEffect(el);
  if (el.dataset && detectedEffect && !el.dataset.textEffect) {
    el.dataset.textEffect = detectedEffect;
  }

  // Caso especial: Contadores numéricos que bajan a 0
  if (detectedEffect === "counter") {
    const rawVal = parseFloat(el.textContent.replace(/[^0-9.-]/g, "")) || 0;
    const prefix = el.dataset.prefix || "";
    const suffix = el.dataset.suffix || "";
    const decimals = parseInt(el.dataset.decimals || "0", 10);
    const duration = options.duration || 650;

    if (_taPrefersReducedMotion()) {
      el.textContent = `${prefix}${formatNumber(0, decimals)}${suffix}`;
      el.classList.add("is-exiting");
      return Promise.resolve();
    }

    return new Promise((resolve) => {
      let exitTimer = null;
      let settled = false;
      const finish = () => {
        if (settled) return;
        settled = true;
        if (exitTimer) clearTimeout(exitTimer);
        if (_taActiveAnimations?.get(el)?.cancel === cancel) {
          _taActiveAnimations.delete(el);
        }
        resolve();
      };
      const cancel = () => {
        if (el._counterController?.cancel) el._counterController.cancel();
        finish();
      };
      _taActiveAnimations?.set(el, { cancel });

      animateCounter(el, {
        start: rawVal,
        end: 0,
        duration,
        prefix,
        suffix,
        decimals,
        onComplete: () => {
          if (settled || !el.isConnected) {
            finish();
            return;
          }
          el.classList.add("is-exiting");
          exitTimer = setTimeout(finish, 350);
        }
      });
    });
  }

  if (_taPrefersReducedMotion()) {
    el.classList.remove("text-fade-blur", "text-slide-up");
    el.classList.add("is-exiting");
    return Promise.resolve();
  }

  // Textos estándar (detectado antes de remover clases de entrada)
  const isSlideExit = detectedEffect === "typewriter" || detectedEffect === "slide-up";
  const isCollapseExit = detectedEffect === "split-chars";

  return new Promise((resolve) => {
    let settled = false;
    let timerId = null;
    const finish = () => {
      if (settled) return;
      settled = true;
      if (timerId) clearTimeout(timerId);
      if (_taActiveAnimations?.get(el)?.cancel === cancel) {
        _taActiveAnimations.delete(el);
      }
      resolve();
    };
    const cancel = finish;
    _taActiveAnimations?.set(el, { cancel });

    const hadInputAnim = el.classList.contains("text-fade-blur") || el.classList.contains("text-slide-up");
    el.classList.remove("text-fade-blur", "text-slide-up");
    if (hadInputAnim) void el.offsetWidth;

    if (isSlideExit) {
      el.classList.add("text-exit-slide-down");
    } else if (isCollapseExit) {
      el.classList.add("text-exit-collapse");
    } else {
      el.classList.add("is-exiting");
    }

    timerId = setTimeout(() => {
      if (!el.isConnected) {
        finish();
        return;
      }
      finish();
    }, options.duration || 500);
  });
}

/**
 * Anima un elemento individual con .text-animation según sus clases y atributos.
 *
 * @param {HTMLElement} el
 * @param {Object} [options={}]
 */
export function playTextAnimation(el, options = {}) {
  if (!el) return;

  el.classList.remove(..._taCleanupTextClasses);

  const effect = _taDetectEffect(el);
  if (el.dataset && effect) {
    el.dataset.textEffect = effect;
  }

  // 1. Contadores Numéricos
  if (effect === "counter") {
    const rawTarget = el.dataset.target ?? el.dataset.end;
    if (rawTarget !== undefined && rawTarget !== "") {
      el.dataset.target = String(rawTarget);
    } else {
      const textVal = el.textContent.trim();
      const numericVal = parseFloat(textVal.replace(/[^0-9.-]/g, "")) || 0;
      el.dataset.target = numericVal.toString();
      if (textVal.endsWith("%") && !el.dataset.suffix) el.dataset.suffix = "%";
      if (textVal.startsWith("$") && !el.dataset.prefix) el.dataset.prefix = "$";
    }

    const parsedTarget = parseFloat(el.dataset.target);
    const target = Number.isFinite(parsedTarget) ? parsedTarget : 100;
    const duration = parseInt(el.dataset.duration || "1200", 10);
    const decimals = parseInt(el.dataset.decimals || "0", 10);
    const prefix = el.dataset.prefix || "";
    const suffix = el.dataset.suffix || "";

    animateCounter(el, {
      start: 0,
      end: target,
      duration,
      decimals,
      prefix,
      suffix
    });
    return;
  }

  // 2. Efectos de texto (incluyendo re-reproducción desde dataset.textEffect)
  if (effect) {
    animateText(el, effect, options);
  }
}

/**
 * Descubre y ejecuta todas las animaciones de texto y números dentro de un contenedor mediante querySelectorAll.
 * Omite los elementos que están configurados para scroll (ob-*) salvo que se indique lo contrario.
 *
 * @param {HTMLElement|Document} container Contenedor base de búsqueda.
 * @param {boolean} [includeObserved=false] Si true, también anima los elementos marcados para scroll.
 */
export function playAllTextAnimations(container = document, includeObserved = false) {
  if (!container || typeof container.querySelectorAll !== "function") return;
  const elements = Array.from(container.querySelectorAll(".text-animation"));
  if (elements.length === 0) return;

  const targets = [];
  for (const el of elements) {
    // Si tiene ob-* o está dentro de .observer y no se fuerza includeObserved, esperar a que el ScrollObserver lo active
    if (!includeObserved && (_taObClassRegex.test(_taGetElementClassAttr(el)) || el.closest(".observer"))) {
      continue;
    }
    targets.push(el);
  }

  // Fase de lectura agrupada para evitar layout thrashing en elementos .text-scramble
  const measuredSizes = new Map();
  for (const el of targets) {
    if (_taDetectEffect(el) === "scramble") {
      measuredSizes.set(el, {
        _measuredWidth: el.offsetWidth,
        _measuredHeight: el.offsetHeight,
        _skipReflow: true
      });
    }
  }

  // Fase de escritura y ejecución
  for (const el of targets) {
    playTextAnimation(el, measuredSizes.get(el) || { _skipReflow: true });
  }
}

/**
 * Ejecuta la animación de salida en todos los textos y contadores encontrados mediante querySelectorAll.
 *
 * @param {HTMLElement|Document} container Contenedor base de búsqueda.
 */
export function playAllTextExits(container = document) {
  if (!container || typeof container.querySelectorAll !== "function") return;
  const elements = container.querySelectorAll(".text-animation");
  elements.forEach((el) => {
    animateExit(el);
  });
}

/**
 * Alterna o activa/desactiva los bucles continuos (pulse, shimmer, breathing).
 *
 * @param {HTMLElement|Document} container Contenedor base de búsqueda.
 * @param {boolean|null} forceState Estado forzado true/false o null para toggle.
 */
export function toggleAllLoops(container = document, forceState = null) {
  if (!container || typeof container.querySelectorAll !== "function") return;
  const elements = container.querySelectorAll(".text-animation");

  elements.forEach((el) => {
    const isPulse = el.classList.contains("text-loop-pulse") || el.classList.contains("text-pulse");
    const isShimmer = el.classList.contains("text-loop-shimmer") || el.classList.contains("text-shimmer");
    const isBreathing = el.classList.contains("text-loop-breathing") || el.classList.contains("text-breathing");

    if (!isPulse && !isShimmer && !isBreathing) return;

    if (forceState === false || (forceState === null && !el.dataset.loopPaused)) {
      el.style.animationPlayState = "paused";
      el.dataset.loopPaused = "true";
    } else {
      el.style.removeProperty("animation-play-state");
      delete el.dataset.loopPaused;
    }
  });
}

/**
 * Función principal para inicio automático con el framework Eber
 */
export function textAnimator() {
  if (typeof document === "undefined") return;
  _taBooted = true;
  playAllTextAnimations(document, false);
}

// Exposición global en window para accesibilidad universal
if (typeof window !== "undefined" && typeof document !== "undefined") {
  window.TextAnimator = {
    animateCounter,
    animateText,
    animateExit,
    playTextAnimation,
    playAllTextAnimations,
    playAllTextExits,
    toggleAllLoops,
    textAnimator,
    formatNumber,
    EASING
  };

  // Helpers directos globales
  window.animateText = animateText;
  window.animateCounter = animateCounter;
  window.playTextAnimation = playTextAnimation;

  const bootIfNeeded = () => {
    if (!_taBooted) textAnimator();
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bootIfNeeded, { once: true });
  } else {
    setTimeout(bootIfNeeded, 0);
  }
}
