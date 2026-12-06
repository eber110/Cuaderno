/**
 * Limitador y contador dinámico de caracteres o palabras en inputs, textareas y contenteditable.
 * Incluye estados visuales progresivos (`.tl-warning` >= 80%, `.tl-max-reached` >= 100%)
 * y truncado exacto de palabras conservando espacios iniciales y saltos de línea.
 *
 * @function textLimiter
 * @description Limita y muestra el conteo en tiempo real de caracteres o palabras en elementos `.text-limiter`.
 *
 * @example
 * // HTML - Textarea con límite de 200 caracteres y contador enlazado
 * <textarea name="bio"
 *           class="text-limiter"
 *           data-limit-type="chars"
 *           data-limit="200"
 *           data-counter-el="#bioCounter"></textarea>
 * <small id="bioCounter"></small>
 *
 * @css .text-limiter - Clase aplicada al `<input>`, `<textarea>` o elemento `contenteditable`
 * @css .tl-warning - Clase aplicada cuando el texto alcanza el 80% del límite
 * @css .tl-max-reached - Clase aplicada cuando el texto alcanza el 100% del límite
 * @attribute data-limit-type - Tipo de conteo: `'chars'` (defecto) o `'words'` (opcional)
 * @attribute data-limit - Límite numérico máximo (defecto `'100'`, opcional)
 * @attribute data-counter-el - Selector CSS del elemento donde se muestra el contador (opcional)
 *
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
