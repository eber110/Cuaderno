/**
 * Limitador y contador en tiempo real por caracteres o palabras para inputs, textareas y contenteditable.
 *
 * @function textLimiter
 * @description Supervisa campos marcados con `.text-limiter` o `[data-limit-type]` para restringir
 *              su extensión por caracteres (`chars`, agregando `maxlength` nativo en inputs/textareas)
 *              o por palabras (`words`), truncando excesos con seguridad durante escritura, pegado y
 *              composición IME (`compositionend`) mientras preserva espacios iniciales, saltos de línea
 *              y posición del cursor. Actualiza automáticamente el elemento indicado en `data-counter-el`
 *              (directamente como `actual / límite` o rellenando `.tl-current` y `.tl-limit`) y aplica
 *              las clases de alerta `.tl-warning` (`>= 80%`) y `.tl-max-reached` (`>= 100%`).
 *
 * @note Cuando el elemento destino del contador contiene `.tl-current` (y opcionalmente `.tl-limit`),
 *       solo actualiza esos nodos internos respetando el resto de la maquetación; si no existen, escribe
 *       la cadena `"actual / límite"`.
 * @note En elementos `<textarea>`, enlaza automáticamente `FloatingScroll` si `window.FmeUi` está activo
 *       y refresca el scroll interno al cambiar la longitud del texto.
 *
 * @example
 * // @title Bio limitada a 200 caracteres con contador formateado .tl-current / .tl-limit
 * // @desc Usa estructura interna `.tl-current` y `.tl-limit` dentro de `#bioCounter`, aplicando `.tl-warning` al 80%.
 * <div class="flex-column gap5">
 *   <textarea name="biografia"
 *             class="text-limiter ui-textarea"
 *             rows="3"
 *             placeholder="Cuéntanos brevemente sobre ti..."
 *             data-limit-type="chars"
 *             data-limit="200"
 *             data-counter-el="#bioCounter"></textarea>
 *   <small id="bioCounter" class="text-right">
 *     Caracteres: <strong class="tl-current">0</strong> / <span class="tl-limit">200</span>
 *   </small>
 * </div>
 *
 * @example
 * // @title Límite por palabras sobre contenido editable (contenteditable) y título corto
 * // @desc Activa modo `'words'` (50 palabras máx.) directamente sobre `contenteditable="true"` preservando párrafos.
 * <div class="flex-column gap10">
 *   <input type="text"
 *          name="resumen_seo"
 *          class="text-limiter"
 *          data-limit-type="chars"
 *          data-limit="70"
 *          data-counter-el="#seoCount">
 *   <span id="seoCount"></span>
 *
 *   <div contenteditable="true"
 *        class="text-limiter card p15"
 *        data-limit-type="words"
 *        data-limit="50"
 *        data-counter-el="#wordsCount">Escribe aquí un extracto de hasta 50 palabras...</div>
 *   <small id="wordsCount"></small>
 * </div>
 *
 * @example
 * // @title Registro en jsConfig.json y desmontaje limpio con destroy()
 * // @desc Inicia el observador de limitadores en carga diferida y permite liberar sus listeners e instancias.
 * // En jsConfig.json -> functions.defer:
 * // "textLimiter": []
 *
 * import { textLimiter } from './Components/textLimiter.js';
 * const limiterCtrl = textLimiter();
 * // Tras inyectar formularios con AJAX:
 * limiterCtrl.refresh();
 *
 * @css .text-limiter - Clase activadora en `<input>`, `<textarea>` o bloque `contenteditable="true"`
 * @css .tl-current - Elemento interno opcional dentro de `data-counter-el` donde se escribe el conteo actual
 * @css .tl-limit - Elemento interno opcional dentro de `data-counter-el` donde se escribe el tope máximo
 * @css .tl-warning - Clase añadida al contador cuando se alcanza o supera el 80% del límite
 * @css .tl-max-reached - Clase añadida al contador al llegar exactamente al 100% del límite
 *
 * @attribute data-limit-type - Criterio de conteo (también activa el módulo sin `.text-limiter`): `'chars'` o `'words'` (default: `'chars'`)
 * @attribute data-limit - Tope numérico positivo máximo de caracteres o palabras (default: `'100'`)
 * @attribute data-counter-el - Selector CSS del elemento visual donde se muestra el progreso (opcional)
 *
 * @method refresh() - Escanea e inicializa nuevos campos `.text-limiter` o `[data-limit-type]`
 * @method destroy() - Desconecta `MutationObserver`, listeners de documento y todas las instancias activas
 *
 * @event contentUpdated - Escuchado en `document` para detectar nuevos campos dinámicos cuando falta `FmeUi`
 * @event previewUpdated - Escuchado en `document` en modo de respaldo al actualizar vistas previas
 *
 * @requires uiFormUtils - Observador dinámico `observeDynamic` y `FloatingScroll` en `<textarea>` (opcional)
 * @returns {{ refresh: Function, destroy: Function }} Controlador del limitador
 */

function _tlSafeQueryCounter(element, selector) {
  if (!selector) return null;
  try {
    return (element.parentElement && element.parentElement.querySelector(selector)) || document.querySelector(selector);
  } catch {
    return null;
  }
}

class _TlTextLimiter {
  constructor(element) {
    this.element = element;
    this.limitType = (this.element.dataset.limitType || 'chars').toLowerCase();
    const parsedLimit = Number.parseInt(this.element.dataset.limit || '100', 10);
    this.limit = Number.isFinite(parsedLimit) && parsedLimit > 0 ? parsedLimit : 100;
    this.counterEl = _tlSafeQueryCounter(this.element, this.element.dataset.counterEl);

    this.init();
  }

  init() {
    if (this.limitType === 'chars' && (this.element.tagName === 'INPUT' || this.element.tagName === 'TEXTAREA')) {
      this.element.setAttribute('maxlength', String(this.limit));
    }

    const inputHandler = (e) => {
      if (e && e.isComposing) return;
      this.handleInput();
    };
    const compHandler = () => this.handleInput();

    this.element.addEventListener('input', inputHandler);
    this.element.addEventListener('compositionend', compHandler);
    this._cleanup = () => {
      this.element.removeEventListener('input', inputHandler);
      this.element.removeEventListener('compositionend', compHandler);
      delete this.element.__tl_instance;
    };

    if (this.element.tagName === 'TEXTAREA' && window.FmeUi && typeof window.FmeUi.attachFloatingScroll === 'function') {
      window.FmeUi.attachFloatingScroll(this.element, this.element);
    }
    this.handleInput();
  }

  getText() {
    if (this.element.tagName === 'TEXTAREA' || this.element.tagName === 'INPUT') {
      return this.element.value || '';
    }
    return this.element.innerText || '';
  }

  setText(newText) {
    if (this.element.tagName === 'TEXTAREA' || this.element.tagName === 'INPUT') {
      const start = this.element.selectionStart;
      const end = this.element.selectionEnd;
      this.element.value = newText;
      if (typeof this.element.setSelectionRange === 'function' && start !== null) {
        try {
          this.element.setSelectionRange(Math.min(start, newText.length), Math.min(end, newText.length));
        } catch {}
      }
      return;
    }

    const selection = typeof window.getSelection === 'function' ? window.getSelection() : null;
    const prevOffset = selection && selection.rangeCount > 0 ? selection.anchorOffset : null;
    this.element.innerText = newText;

    if (selection && this.element.firstChild) {
      try {
        const range = document.createRange();
        const textNode = this.element.firstChild;
        const maxOff = (textNode.textContent || '').length;
        const offset = prevOffset !== null ? Math.min(prevOffset, maxOff) : maxOff;
        range.setStart(textNode, offset);
        range.collapse(true);
        selection.removeAllRanges();
        selection.addRange(range);
      } catch {
        // Fallback silencioso si la estructura interna difiere
      }
    }
  }

  calculateCount(text) {
    if (this.limitType === 'words') {
      const trimmed = text.trim();
      return trimmed === '' ? 0 : trimmed.split(/\s+/).length;
    }
    return text.length;
  }

  truncateText(text) {
    if (this.limitType === 'words') {
      const matches = Array.from(text.matchAll(/\S+/g));
      if (matches.length <= this.limit) return text;
      const lastAllowed = matches[this.limit - 1];
      return text.slice(0, lastAllowed.index + lastAllowed[0].length);
    }
    return text.slice(0, this.limit);
  }

  handleInput() {
    let text = this.getText();
    let currentCount = this.calculateCount(text);

    if (currentCount > this.limit) {
      text = this.truncateText(text);
      currentCount = this.calculateCount(text);
      this.setText(text);
    }

    if (this.counterEl) {
      const currentEl = this.counterEl.querySelector('.tl-current');
      const limitEl = this.counterEl.querySelector('.tl-limit');

      if (currentEl) {
        currentEl.textContent = String(currentCount);
        if (limitEl) limitEl.textContent = String(this.limit);
      } else {
        this.counterEl.textContent = `${currentCount} / ${this.limit}`;
      }

      const ratio = this.limit > 0 ? currentCount / this.limit : 0;
      this.counterEl.classList.toggle('tl-warning', ratio >= 0.8 && currentCount < this.limit);
      this.counterEl.classList.toggle('tl-max-reached', currentCount >= this.limit);
    }

    if (this.element.__floatingScrollInstance) {
      this.element.__floatingScrollInstance.refresh();
    }
  }

  destroy() {
    if (this._cleanup) this._cleanup();
  }
}

export function textLimiter() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeTextLimiterBound && window.__fmeTextLimiterController) {
    window.__fmeTextLimiterController.refresh();
    return window.__fmeTextLimiterController;
  }

  const instances = new Set();

  const initAll = () => {
    document.querySelectorAll('.text-limiter, [data-limit-type]').forEach((el) => {
      if (!el.__tl_instance) {
        const inst = new _TlTextLimiter(el);
        el.__tl_instance = inst;
        instances.add(inst);
      }
    });
  };

  let observer = null;
  let observerRaf = null;

  if (window.FmeUi && typeof window.FmeUi.observeDynamic === 'function') {
    window.FmeUi.observeDynamic(initAll);
  } else {
    initAll();
    document.addEventListener('contentUpdated', initAll);
    document.addEventListener('previewUpdated', initAll);
    if (typeof MutationObserver !== 'undefined' && document.body) {
      observer = new MutationObserver((mutations) => {
        const hasAdded = mutations.some((m) => m.addedNodes && m.addedNodes.length > 0);
        if (hasAdded && observerRaf === null) {
          observerRaf = window.requestAnimationFrame(() => {
            observerRaf = null;
            initAll();
          });
        }
      });
      observer.observe(document.body, { childList: true, subtree: true });
    }
  }

  const controller = {
    refresh: initAll,
    destroy: () => {
      if (observer) observer.disconnect();
      if (observerRaf !== null) {
        window.cancelAnimationFrame(observerRaf);
        observerRaf = null;
      }
      document.removeEventListener('contentUpdated', initAll);
      document.removeEventListener('previewUpdated', initAll);
      instances.forEach((inst) => inst.destroy());
      instances.clear();
      window.__fmeTextLimiterBound = false;
      delete window.__fmeTextLimiterController;
    }
  };

  window.__fmeTextLimiterBound = true;
  window.__fmeTextLimiterController = controller;

  return controller;
}
