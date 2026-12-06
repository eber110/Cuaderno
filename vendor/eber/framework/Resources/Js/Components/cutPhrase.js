/**
 * Componente para encajar dinámicamente un texto dentro de un contenedor con altura fija o máxima.
 * Utiliza CSS -webkit-line-clamp en un contenedor de envoltura interno (.cut-phrase-wrapper)
 * evaluando `cant-col` antes de realizar lecturas de layout y separando lectura/escritura
 * para eliminar *layout thrashing*.
 *
 * @function cutPhrase
 * @description Trunca automáticamente textos largos añadiendo puntos suspensivos según la altura
 *              del contenedor o mediante un número fijo de líneas definido por atributo.
 *
 * @example
 * // HTML - Truncamiento automático por altura fija o máxima del contenedor
 * <div class="cut-phrase" style="height: 60px;">
 *   Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore et dolore magna aliqua.
 * </div>
 *
 * @example
 * // HTML - Truncamiento con clases de utilidad de altura del framework
 * <p class="cut-phrase h50 max-w300">
 *   Texto extenso que se truncará dinámicamente según el espacio vertical disponible.
 * </p>
 *
 * @example
 * // HTML - Forzar un número específico de líneas con el atributo 'cant-col'
 * <div class="cut-phrase" cant-col="3">
 *   Este texto siempre se limitará a un máximo de 3 líneas con puntos suspensivos.
 * </div>
 *
 * @css .cut-phrase - Clase requerida en el contenedor principal a truncar
 * @css .cut-phrase-wrapper - Contenedor interno generado dinámicamente que aplica -webkit-line-clamp
 * @attribute cant-col - (Opcional) Número entero de líneas máximas a forzar en lugar del cálculo por altura
 * @attribute data-cut-phrase-ready - Atributo aplicado automáticamente cuando el cálculo está listo (controla opacidad/FOUC)
 *
 * @returns {{ refresh: Function, destroy: Function }} Controlador de truncado
 */

const _cutPhrasingTags = new Set([
  'P', 'SPAN', 'A', 'STRONG', 'EM', 'B', 'I', 'LABEL',
  'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'SMALL'
]);

function _cutIsTypographyClass(cls) {
  return /^(?:text-|fs-|lh-|bold\d*|fw-|font-|italic|uppercase|lowercase|capitalize|center-text|left-text|right-text|justify-text|color\d+)/.test(cls);
}

function _cutFindDirectWrapper(el) {
  for (const child of el.children) {
    if (child.classList && child.classList.contains('cut-phrase-wrapper')) {
      return child;
    }
  }
  return null;
}

function _cutEnsureWrapper(el) {
  let wrapper = _cutFindDirectWrapper(el);
  if (!wrapper) {
    wrapper = document.createElement(_cutPhrasingTags.has(el.tagName) ? 'span' : 'div');
    while (el.firstChild) {
      wrapper.appendChild(el.firstChild);
    }
    el.appendChild(wrapper);
  }

  // Heredar solo clases tipográficas seguras (nunca clases box-model como p10/m10/back2/border1/h50)
  const typoClasses = Array.from(el.classList).filter(_cutIsTypographyClass);
  wrapper.className = ['cut-phrase-wrapper', ...typoClasses].join(' ');
  return wrapper;
}

function _cutGetLineHeight(el) {
  const computed = window.getComputedStyle(el);
  const lh = Number.parseFloat(computed.lineHeight);
  if (!Number.isNaN(lh) && lh > 0) {
    return lh;
  }

  const fontSize = Number.parseFloat(computed.fontSize);
  if (!Number.isNaN(fontSize) && fontSize > 0) {
    return Math.round(fontSize * 1.25);
  }
  return 18;
}

function _cutAdjustAll() {
  const elements = Array.from(document.querySelectorAll('.cut-phrase'));
  if (!elements.length) return;

  // Fase 1: preparar wrappers (sin mezclar lecturas repetidas)
  const items = elements.map((el) => {
    const wrapper = _cutEnsureWrapper(el);
    const forceAttr = el.getAttribute('cant-col');
    let forcedLines = null;
    if (forceAttr !== null && forceAttr !== '') {
      const parsed = Number.parseInt(forceAttr, 10);
      if (!Number.isNaN(parsed) && parsed > 0) {
        forcedLines = parsed;
      }
    }
    return { el, wrapper, forcedLines, maxLines: forcedLines };
  });

  // Fase 2 (lectura): solo medir altura/line-height cuando NO existe cant-col
  items.forEach((entry) => {
    if (entry.forcedLines !== null) return;
    const computed = window.getComputedStyle(entry.el);
    const paddingTop = Number.parseFloat(computed.paddingTop) || 0;
    const paddingBottom = Number.parseFloat(computed.paddingBottom) || 0;
    const innerHeight = entry.el.clientHeight - paddingTop - paddingBottom;
    const lineHeight = _cutGetLineHeight(entry.wrapper);

    if (innerHeight > 0 && lineHeight > 0) {
      entry.maxLines = Math.floor(innerHeight / lineHeight);
    } else {
      entry.maxLines = null;
    }
  });

  // Fase 3 (escritura): aplicar clamp sin !important y marcar ready
  items.forEach(({ el, wrapper, maxLines }) => {
    if (maxLines !== null) {
      if (maxLines > 0) {
        wrapper.style.webkitLineClamp = String(maxLines);
      } else {
        wrapper.style.removeProperty('-webkit-line-clamp');
      }
    }
    el.setAttribute('data-cut-phrase-ready', 'true');
    wrapper.setAttribute('data-cut-phrase-ready', 'true');
  });
}

export function cutPhrase() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeCutPhraseBound && window.__fmeCutPhraseController) {
    window.__fmeCutPhraseController.refresh();
    return window.__fmeCutPhraseController;
  }

  let resizeRaf = null;
  let active = true;

  const onRefresh = () => _cutAdjustAll();
  const onResize = () => {
    if (resizeRaf !== null) {
      window.cancelAnimationFrame(resizeRaf);
    }
    resizeRaf = window.requestAnimationFrame(() => {
      resizeRaf = null;
      _cutAdjustAll();
    });
  };

  document.addEventListener('previewUpdated', onRefresh);
  document.addEventListener('contentUpdated', onRefresh);
  document.addEventListener('remoteContentUpdated', onRefresh);
  window.addEventListener('resize', onResize, { passive: true });

  if (document.fonts && document.fonts.ready && typeof document.fonts.ready.then === 'function') {
    document.fonts.ready.then(() => {
      if (active) _cutAdjustAll();
    });
  }

  const controller = {
    refresh: _cutAdjustAll,
    destroy: () => {
      active = false;
      if (resizeRaf !== null) {
        window.cancelAnimationFrame(resizeRaf);
        resizeRaf = null;
      }
      document.removeEventListener('previewUpdated', onRefresh);
      document.removeEventListener('contentUpdated', onRefresh);
      document.removeEventListener('remoteContentUpdated', onRefresh);
      window.removeEventListener('resize', onResize);
      window.__fmeCutPhraseBound = false;
      delete window.__fmeCutPhraseController;
    }
  };

  window.__fmeCutPhraseBound = true;
  window.__fmeCutPhraseController = controller;

  _cutAdjustAll();

  return controller;
}
