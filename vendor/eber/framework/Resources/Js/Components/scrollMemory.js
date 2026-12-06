/**
 * Persistencia y restauración instantánea en `sessionStorage` de la posición de scroll en contenedores por ruta.
 *
 * @function scrollMemory
 * @scope hybrid
 * @description Guarda y restaura la posición `scrollTop` de contenedores marcados con `.scroll-memory` o
 *              `[data-scroll-memory]` usando claves únicas por elemento y `window.location.pathname`.
 *              Evita saltos visuales mediante restauración instantánea (`scroll-behavior: auto`),
 *              estabilización en `requestAnimationFrame` durante cargas lentas mientras el usuario no
 *              interactúe (`_smUserInteractedSet`), soporte completo para BFCache (`pageshow`) y ajuste
 *              seguro de `history.scrollRestoration = 'manual'`. Además, si existe un par fondo/destino
 *              (`[data-scroll-forward-container]` → `[data-scroll-forward-target]`), redirige suavemente
 *              rueda, teclado y gestos táctiles desde áreas exteriores hacia el panel interior scrolleable.
 *
 * @note Guarda automáticamente en navegación interna de enlaces `<a>` (omitiendo anclas `#`, descargas
 *       `download`, `target` distinto de `_self` o clics con modificadores) así como en `beforeunload`
 *       y `pagehide`.
 * @note Expone su API completa en `window.ScrollMemory` permitiendo guardar o restaurar nodos concretos
 *       de forma imperativa tras renderizados asíncronos.
 *
 * @example
 * // @title Panel lateral y feed central independientes con memoria de scroll por ruta
 * // @desc Conserva por separado la posición del menú lateral y del listado principal al ir y volver de un detalle.
 * <div class="grid-2 gap20">
 *   <aside class="scroll-memory overflow-y-scroll h400" data-scroll-memory="sidebar-nav">
 *     <nav class="flex-column gap5"><a href="/docs/ruta-1">Introducción</a><a href="/docs/ruta-2">Seguridad</a></nav>
 *   </aside>
 *   <main id="docsBody" class="scroll-memory overflow-y-scroll h400" data-scroll-memory="docs-article">
 *     <article><p>Contenido técnico extenso...</p></article>
 *   </main>
 * </div>
 *
 * @example
 * // @title Redirección suave de scroll desde fondo hacia contenedor interno
 * // @desc Permite desplazar el cuerpo central con rueda o teclado incluso con el cursor sobre el fondo exterior.
 * <section class="back-card-container p30" data-scroll-forward-container="true">
 *   <div class="overflow-y-scroll h500" data-scroll-forward-target="true" data-scroll-memory="user-profile">
 *     <h2>Perfil del usuario</h2>
 *     <p>Tarjetas, enlaces y contenido extenso...</p>
 *   </div>
 * </section>
 *
 * @example
 * // @title Registro en jsConfig.json y API imperativa window.ScrollMemory
 * // @desc Habilita el rastreo automático y permite restaurar o limpiar instancias tras inyecciones AJAX.
 * // En jsConfig.json -> functions.defer:
 * // "scrollMemory": []
 *
 * import { scrollMemory } from './Components/scrollMemory.js';
 * const mem = scrollMemory();
 * mem?.saveAll();
 * mem?.restoreElement(document.getElementById('docsBody'));
 *
 * @css .scroll-memory - Clase declarativa para recordar y restaurar automáticamente el `scrollTop` del nodo
 * @css .overflow-y-scroll - Respaldo reconocido dentro de contenedores de perfil/vista previa heredados
 * @css .back-card-container - Contenedor de fondo heredado compatible con redirección de scroll
 * @css .user-profile-preview - Ámbito heredado que identifica la memoria `'user-preview'` si no hay ID explícito
 * @css .preview-profile - Ámbito heredado que identifica la memoria `'user-profile'`
 * @css .back-card - Contenedor heredado alternativo reconocido como `'user-profile'`
 *
 * @attribute data-scroll-memory - Marca el contenedor y define su clave única en `sessionStorage` por ruta (opcional)
 * @attribute data-scroll-forward-container - Señala el contenedor exterior desde el que se reenvía rueda/teclado/táctil (opcional)
 * @attribute data-scroll-forward-target - Señala el contenedor scrolleable destino de la redirección de fondo (opcional)
 *
 * @method refresh() - Vuelve a detectar contenedores rastreables y reengancha redirección de fondo
 * @method saveAll() - Persiste de inmediato el `scrollTop` de todos los contenedores rastreados
 * @method restoreAll() - Restaura de inmediato las posiciones guardadas de todos los contenedores
 * @method saveElement(el) - Guarda inmediatamente la posición de un contenedor HTML concreto
 * @method restoreElement(el) - Restaura con estabilización rAF la posición de un contenedor concreto
 * @method destroy() - Desconecta listeners globales/de elementos, cancela timers/rAF y restaura `history.scrollRestoration`
 *
 * @event previewUpdated - Escuchado en `document` para reenlazar y restaurar tras recargas de vista previa
 * @event remoteContentUpdated - Escuchado en `document` al insertar fragmentos remotos
 *
 * @returns {{ refresh: Function, destroy: Function, saveAll: Function, restoreAll: Function, saveElement: Function, restoreElement: Function }|undefined} Controlador o `undefined` sin `sessionStorage`
 */

const _smDebounceMap = new WeakMap();
const _smUserInteractedSet = new WeakSet();
const _smProgrammaticSet = new WeakSet();
const _smStabilizeRafMap = new WeakMap();
const _smBoundElements = new Set();

let _smForwardingState = null;
let _smGlobalState = null;

/**
 * Comprueba si `sessionStorage` está disponible y permite escritura.
 *
 * @returns {boolean}
 */
function _smIsStorageAvailable() {
  try {
    if (typeof sessionStorage === "undefined") return false;
    const testKey = "__sm_test__";
    sessionStorage.setItem(testKey, testKey);
    sessionStorage.removeItem(testKey);
    return true;
  } catch (_) {
    return false;
  }
}

/**
 * Localiza el par contenedor de fondo y contenedor scrolleable para forwarding,
 * priorizando atributos declarativos y conservando respaldo por clases heredadas.
 *
 * @returns {{ container: HTMLElement, target: HTMLElement }|null}
 */
function _smFindScrollForwardPair() {
  if (typeof document === "undefined") return null;
  const container = document.querySelector("[data-scroll-forward-container], .back-card-container");
  if (!container) return null;
  const target = container.querySelector(
    '[data-scroll-forward-target], [data-scroll-memory="user-profile"], .overflow-y-scroll'
  );
  if (!target) return null;
  return { container, target };
}

/**
 * Genera la clave de almacenamiento en `sessionStorage` para un elemento rastreado.
 *
 * @param {HTMLElement} el Contenedor con scroll.
 * @returns {string}
 */
function _smGetStorageKey(el) {
  const memoryId =
    el.getAttribute("data-scroll-memory") ||
    el.getAttribute("id") ||
    (el.closest && el.closest(".user-profile-preview")
      ? "user-preview"
      : el.closest && (el.closest(".preview-profile") || el.closest(".back-card"))
        ? "user-profile"
        : "content");
  const pathname = typeof window !== "undefined" && window.location ? window.location.pathname : "";
  return `fme_scroll_${memoryId}_${pathname}`;
}

/**
 * Obtiene todos los contenedores que deben recordar su posición de scroll.
 *
 * @returns {HTMLElement[]}
 */
function _smGetTrackedElements() {
  if (typeof document === "undefined") return [];
  const elements = [];

  document.querySelectorAll("[data-scroll-memory], .scroll-memory").forEach((el) => {
    elements.push(el);
  });

  if (!elements.some((el) => el.getAttribute("data-scroll-memory") === "user-profile")) {
    const profileScroll = document.querySelector(
      "[data-scroll-forward-target], .back-card-container .overflow-y-scroll, .preview-profile .overflow-y-scroll"
    );
    if (profileScroll && !elements.includes(profileScroll)) {
      elements.push(profileScroll);
    }
  }

  if (!elements.some((el) => el.getAttribute("data-scroll-memory") === "user-preview")) {
    const previewScroll = document.querySelector(".user-profile-preview .overflow-y-scroll");
    if (previewScroll && !elements.includes(previewScroll)) {
      elements.push(previewScroll);
    }
  }

  return elements;
}

/**
 * Guarda inmediatamente la posición de scroll de un elemento en `sessionStorage`.
 *
 * @param {HTMLElement} el Contenedor con scroll.
 */
function _smSaveScrollImmediate(el) {
  if (!el || typeof sessionStorage === "undefined") return;
  const key = _smGetStorageKey(el);
  const top = el.scrollTop;
  try {
    sessionStorage.setItem(key, String(top));
  } catch (_) {}
}

/**
 * Guarda inmediatamente la posición de todos los contenedores rastreados.
 */
function _smSaveAllTracked() {
  const elements = _smGetTrackedElements();
  elements.forEach(_smSaveScrollImmediate);
}

/**
 * Restaura la posición de scroll de un elemento sin animaciones visuales ni alterar
 * permanentemente su propiedad inline `scroll-behavior`.
 *
 * @param {HTMLElement} el Contenedor con scroll.
 */
function _smRestoreScrollForElement(el) {
  if (!el || typeof sessionStorage === "undefined") return;
  if (_smUserInteractedSet.has(el)) return;

  const key = _smGetStorageKey(el);
  const savedStr = sessionStorage.getItem(key);
  if (savedStr === null || savedStr === "") return;

  const targetTop = parseInt(savedStr, 10);
  if (Number.isNaN(targetTop) || targetTop < 0) return;

  if (Math.abs(el.scrollTop - targetTop) <= 2) return;

  const prevRaf = _smStabilizeRafMap.get(el);
  if (prevRaf) {
    cancelAnimationFrame(prevRaf);
    _smStabilizeRafMap.delete(el);
  }

  const prevBehaviorVal = el.style ? el.style.getPropertyValue("scroll-behavior") : "";
  const prevBehaviorPriority = el.style ? el.style.getPropertyPriority("scroll-behavior") : "";

  if (el.style && typeof el.style.setProperty === "function") {
    el.style.setProperty("scroll-behavior", "auto", "important");
  }
  _smProgrammaticSet.add(el);
  el.scrollTop = targetTop;

  let finished = false;
  const restoreBehaviorStyle = () => {
    if (el.style && typeof el.style.removeProperty === "function") {
      if (prevBehaviorVal) {
        el.style.setProperty("scroll-behavior", prevBehaviorVal, prevBehaviorPriority);
      } else {
        el.style.removeProperty("scroll-behavior");
      }
    }
  };
  const finalizeRestore = () => {
    if (finished) return;
    finished = true;
    _smStabilizeRafMap.delete(el);
    _smProgrammaticSet.delete(el);
    restoreBehaviorStyle();
  };

  if (Math.abs(el.scrollTop - targetTop) > 2 && typeof requestAnimationFrame === "function") {
    let attempts = 0;
    const stabilize = () => {
      attempts += 1;
      if (_smUserInteractedSet.has(el) || !el.isConnected) {
        finalizeRestore();
        return;
      }
      el.scrollTop = targetTop;
      if (Math.abs(el.scrollTop - targetTop) > 2 && attempts < 8) {
        const nextId = requestAnimationFrame(stabilize);
        _smStabilizeRafMap.set(el, nextId);
      } else {
        finalizeRestore();
      }
    };
    const initialId = requestAnimationFrame(stabilize);
    _smStabilizeRafMap.set(el, initialId);
  } else {
    restoreBehaviorStyle();
    if (typeof requestAnimationFrame === "function") {
      const doneId = requestAnimationFrame(finalizeRestore);
      _smStabilizeRafMap.set(el, doneId);
    } else {
      finalizeRestore();
    }
  }
}

/**
 * Restaura la posición de scroll de todos los elementos rastreados.
 */
function _smRestoreAllTracked() {
  const elements = _smGetTrackedElements();
  elements.forEach(_smRestoreScrollForElement);
}

/**
 * Actualiza `history.scrollRestoration` a `manual` solo cuando existen contenedores
 * rastreados en la vista actual.
 */
function _smSyncHistoryRestoration(elements) {
  if (typeof history === "undefined" || !("scrollRestoration" in history)) return;
  if (elements.length > 0 && _smGlobalState && _smGlobalState.prevScrollRestoration === undefined) {
    _smGlobalState.prevScrollRestoration = history.scrollRestoration;
    history.scrollRestoration = "manual";
  }
}

/**
 * Vincula los escuchadores de eventos a los contenedores rastreados detectados.
 */
function _smBindScrollListeners() {
  const elements = _smGetTrackedElements();
  _smSyncHistoryRestoration(elements);

  elements.forEach((el) => {
    if (el.__scrollMemoryBound) return;
    el.__scrollMemoryBound = true;

    const onUserAction = () => {
      _smUserInteractedSet.add(el);
    };

    const onScroll = () => {
      if (_smProgrammaticSet.has(el)) return;

      const timer = _smDebounceMap.get(el);
      if (timer) clearTimeout(timer);

      _smDebounceMap.set(
        el,
        setTimeout(() => {
          _smSaveScrollImmediate(el);
        }, 60)
      );
    };

    el.addEventListener("wheel", onUserAction, { passive: true });
    el.addEventListener("touchstart", onUserAction, { passive: true });
    el.addEventListener("pointerdown", onUserAction, { passive: true });
    el.addEventListener("keydown", onUserAction, { passive: true });
    el.addEventListener("scroll", onScroll, { passive: true });

    el.__smHandlers = { onUserAction, onScroll };
    _smBoundElements.add(el);

    _smRestoreScrollForElement(el);
  });
}

/**
 * Inicializa la redirección de scroll desde el fondo hacia el contenedor interno
 * únicamente cuando existe un par activo (`_smFindScrollForwardPair()`).
 */
function _smEnsureBackgroundScrollForwarding() {
  if (_smForwardingState || typeof window === "undefined") return;
  if (!_smFindScrollForwardPair()) return;

  let targetScrollTop = null;
  let currentScrollTop = null;
  let animFrameId = null;
  let isAnimating = false;
  let lastAnimTime = 0;
  let touchLastY = 0;
  let isForwardingTouch = false;

  const stopSmoothScroll = () => {
    if (animFrameId) {
      cancelAnimationFrame(animFrameId);
      animFrameId = null;
    }
    isAnimating = false;
    targetScrollTop = null;
  };

  const animateToTarget = (profileScroll) => {
    if (isAnimating) return;
    isAnimating = true;
    lastAnimTime = typeof performance !== "undefined" ? performance.now() : Date.now();

    const step = (now) => {
      if (!profileScroll.isConnected) {
        stopSmoothScroll();
        return;
      }

      const maxScroll = profileScroll.scrollHeight - profileScroll.clientHeight;
      if (maxScroll <= 0) {
        stopSmoothScroll();
        return;
      }

      targetScrollTop = Math.max(0, Math.min(maxScroll, targetScrollTop));

      const dt = Math.min((now - lastAnimTime) / 1000, 0.1);
      lastAnimTime = now;

      const alpha = 1 - Math.exp(-15 * dt);
      const diff = targetScrollTop - currentScrollTop;

      if (Math.abs(diff) < 0.6) {
        currentScrollTop = targetScrollTop;
        profileScroll.scrollTop = targetScrollTop;
        stopSmoothScroll();
        return;
      }

      currentScrollTop += diff * alpha;
      profileScroll.scrollTop = Math.round(currentScrollTop * 10) / 10;

      animFrameId = requestAnimationFrame(step);
    };

    animFrameId = requestAnimationFrame(step);
  };

  const onWheel = (e) => {
    const pair = _smFindScrollForwardPair();
    if (!pair) return;
    const profileScroll = pair.target;

    if (profileScroll.contains(e.target)) {
      stopSmoothScroll();
      return;
    }

    if (e.target.closest && e.target.closest('.modal-overlay, .modal-content, [role="dialog"]')) {
      return;
    }

    let delta = e.deltaY;
    if (delta === 0) return;

    if (e.deltaMode === 1) {
      delta *= 33;
    } else if (e.deltaMode === 2) {
      delta *= profileScroll.clientHeight;
    }

    if (e.cancelable) {
      e.preventDefault();
    }

    _smUserInteractedSet.add(profileScroll);

    const maxScroll = profileScroll.scrollHeight - profileScroll.clientHeight;
    if (maxScroll <= 0) return;

    const isTrackpad = !Number.isInteger(delta) || (Math.abs(delta) < 35 && e.deltaMode === 0);

    if (isTrackpad) {
      stopSmoothScroll();
      profileScroll.scrollTop += delta;
      currentScrollTop = profileScroll.scrollTop;
      targetScrollTop = currentScrollTop;
    } else {
      if (!isAnimating || targetScrollTop === null) {
        currentScrollTop = profileScroll.scrollTop;
        targetScrollTop = currentScrollTop;
      }
      targetScrollTop = Math.max(0, Math.min(maxScroll, targetScrollTop + delta));
      animateToTarget(profileScroll);
    }
  };

  const onTouchStart = (e) => {
    const pair = _smFindScrollForwardPair();
    if (!pair) return;
    const profileScroll = pair.target;

    if (profileScroll.contains(e.target) || (e.target.closest && e.target.closest('.modal-overlay, .modal-content, [role="dialog"]'))) {
      isForwardingTouch = false;
      stopSmoothScroll();
      return;
    }

    if (e.touches && e.touches.length === 1) {
      stopSmoothScroll();
      isForwardingTouch = true;
      touchLastY = e.touches[0].clientY;
    }
  };

  const onTouchMove = (e) => {
    if (!isForwardingTouch) return;
    const pair = _smFindScrollForwardPair();
    if (!pair) return;
    const profileScroll = pair.target;

    if (e.touches && e.touches.length === 1) {
      const currentY = e.touches[0].clientY;
      const deltaY = touchLastY - currentY;
      touchLastY = currentY;

      if (e.cancelable) {
        e.preventDefault();
      }
      _smUserInteractedSet.add(profileScroll);
      profileScroll.scrollTop += deltaY;
      currentScrollTop = profileScroll.scrollTop;
      targetScrollTop = currentScrollTop;
    }
  };

  const onTouchEnd = () => {
    isForwardingTouch = false;
  };

  const onKeyDown = (e) => {
    const pair = _smFindScrollForwardPair();
    if (!pair) return;
    const profileScroll = pair.target;

    const active = document.activeElement;
    if (
      active &&
      (active.tagName === "INPUT" ||
        active.tagName === "TEXTAREA" ||
        active.tagName === "SELECT" ||
        active.isContentEditable ||
        (active.closest && active.closest('.modal-overlay, [role="dialog"]')))
    ) {
      return;
    }

    if (active && profileScroll.contains(active) && active !== profileScroll) {
      if (active.scrollHeight > active.clientHeight) return;
    }

    const keyMap = {
      ArrowDown: 100,
      ArrowUp: -100,
      PageDown: profileScroll.clientHeight * 0.85,
      PageUp: -profileScroll.clientHeight * 0.85,
      Space: e.shiftKey ? -profileScroll.clientHeight * 0.85 : profileScroll.clientHeight * 0.85,
      Home: -profileScroll.scrollHeight,
      End: profileScroll.scrollHeight
    };

    const delta = keyMap[e.key] || keyMap[e.code];
    if (delta !== undefined) {
      if (e.cancelable) {
        e.preventDefault();
      }
      _smUserInteractedSet.add(profileScroll);

      const maxScroll = profileScroll.scrollHeight - profileScroll.clientHeight;
      if (maxScroll <= 0) return;

      if (!isAnimating || targetScrollTop === null) {
        currentScrollTop = profileScroll.scrollTop;
        targetScrollTop = currentScrollTop;
      }
      targetScrollTop = Math.max(0, Math.min(maxScroll, targetScrollTop + delta));
      animateToTarget(profileScroll);
    }
  };

  window.addEventListener("wheel", onWheel, { passive: false });
  window.addEventListener("touchstart", onTouchStart, { passive: true });
  window.addEventListener("touchmove", onTouchMove, { passive: false });
  window.addEventListener("touchend", onTouchEnd, { passive: true });
  window.addEventListener("touchcancel", onTouchEnd, { passive: true });
  window.addEventListener("keydown", onKeyDown);

  _smForwardingState = {
    destroy() {
      stopSmoothScroll();
      window.removeEventListener("wheel", onWheel);
      window.removeEventListener("touchstart", onTouchStart);
      window.removeEventListener("touchmove", onTouchMove);
      window.removeEventListener("touchend", onTouchEnd);
      window.removeEventListener("touchcancel", onTouchEnd);
      window.removeEventListener("keydown", onKeyDown);
      _smForwardingState = null;
    }
  };
}

/**
 * Inicializa o actualiza la persistencia y redirección de scroll en contenedores rastreados.
 *
 * @returns {{ refresh: Function, destroy: Function, saveAll: Function, restoreAll: Function, saveElement: Function, restoreElement: Function }|undefined}
 */
export function scrollMemory() {
  if (!_smIsStorageAvailable()) return undefined;
  if (typeof window === "undefined" || typeof document === "undefined") return undefined;

  const refresh = () => {
    _smBindScrollListeners();
    _smEnsureBackgroundScrollForwarding();
  };

  const destroy = () => {
    if (_smForwardingState) {
      _smForwardingState.destroy();
    }

    _smBoundElements.forEach((el) => {
      const h = el.__smHandlers;
      if (h) {
        el.removeEventListener("wheel", h.onUserAction);
        el.removeEventListener("touchstart", h.onUserAction);
        el.removeEventListener("pointerdown", h.onUserAction);
        el.removeEventListener("keydown", h.onUserAction);
        el.removeEventListener("scroll", h.onScroll);
      }
      const debounceTimer = _smDebounceMap.get(el);
      if (debounceTimer) clearTimeout(debounceTimer);
      const rafId = _smStabilizeRafMap.get(el);
      if (rafId) cancelAnimationFrame(rafId);
      delete el.__scrollMemoryBound;
      delete el.__smHandlers;
    });
    _smBoundElements.clear();

    if (_smGlobalState) {
      document.removeEventListener("DOMContentLoaded", _smGlobalState.onDomReady);
      window.removeEventListener("load", _smGlobalState.onLoad);
      window.removeEventListener("pageshow", _smGlobalState.onPageShow);
      document.removeEventListener("previewUpdated", _smGlobalState.onAsyncUpdate);
      document.removeEventListener("remoteContentUpdated", _smGlobalState.onAsyncUpdate);
      window.removeEventListener("beforeunload", _smSaveAllTracked);
      window.removeEventListener("pagehide", _smSaveAllTracked);
      document.removeEventListener("click", _smGlobalState.onDocumentClick);

      if (_smGlobalState.prevScrollRestoration !== undefined && typeof history !== "undefined" && "scrollRestoration" in history) {
        history.scrollRestoration = _smGlobalState.prevScrollRestoration;
      }
      _smGlobalState = null;
    }

    window.__fmeScrollMemoryBound = false;
  };

  if (!window.__fmeScrollMemoryBound) {
    window.__fmeScrollMemoryBound = true;

    const onDomReady = () => refresh();
    const onLoad = () => refresh();
    const onPageShow = () => {
      refresh();
      _smRestoreAllTracked();
    };
    const onAsyncUpdate = () => refresh();
    const onDocumentClick = (e) => {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      const link = e.target && typeof e.target.closest === "function" ? e.target.closest("a") : null;
      if (!link) return;
      const href = (link.getAttribute("href") || "").trim();
      const target = (link.getAttribute("target") || "").trim().toLowerCase();
      if (!href || href.startsWith("#") || (target && target !== "_self") || link.hasAttribute("download")) return;
      _smSaveAllTracked();
    };

    document.addEventListener("DOMContentLoaded", onDomReady);
    window.addEventListener("load", onLoad);
    window.addEventListener("pageshow", onPageShow);
    document.addEventListener("previewUpdated", onAsyncUpdate);
    document.addEventListener("remoteContentUpdated", onAsyncUpdate);
    window.addEventListener("beforeunload", _smSaveAllTracked);
    window.addEventListener("pagehide", _smSaveAllTracked);
    document.addEventListener("click", onDocumentClick);

    _smGlobalState = {
      onDomReady,
      onLoad,
      onPageShow,
      onAsyncUpdate,
      onDocumentClick,
      prevScrollRestoration: undefined
    };
  }

  refresh();

  const api = {
    saveAll: _smSaveAllTracked,
    restoreAll: _smRestoreAllTracked,
    saveElement: _smSaveScrollImmediate,
    restoreElement: _smRestoreScrollForElement,
    init: scrollMemory,
    refresh,
    destroy
  };

  window.ScrollMemory = api;
  return api;
}
