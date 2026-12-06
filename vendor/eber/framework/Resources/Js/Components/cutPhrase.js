/**
 * Truncamiento multilínea adaptativo con `-webkit-line-clamp` sin *layout thrashing*.
 *
 * @function cutPhrase
 * @description Recorta textos largos dentro de contenedores `.cut-phrase` agregando puntos
 *              suspensivos de forma segura y precisa. Separa las lecturas geométricas de las
 *              escrituras DOM en dos fases de `requestAnimationFrame` tras `document.fonts.ready`,
 *              calculando automáticamente el número máximo de líneas disponibles según la altura útil
 *              del contenedor o aplicando un límite fijo mediante el atributo `cant-col`.
 *
 * @note El nodo envolvente `.cut-phrase-wrapper` crea un `<span>` cuando se inserta dentro de
 *       etiquetas tipográficas (`p`, `h1`–`h6`, `span`, `a`, `label`, `button`, etc.) y un `<div>`
 *       en contenedores de bloque; además solo hereda clases de tipografía (`fs-*`, `text-*`,
 *       `color*`, `bold*`) para no duplicar márgenes ni rellenos.
 * @note Aplica `data-cut-phrase-ready="true"` una vez completado el cálculo para evitar parpadeos FOUC.
 *
 * @example
 * // @title Tarjetas con truncado automático por altura de contenedor
 * // @desc Ajusta dinámicamente las líneas visibles en tres tarjetas usando altura CSS sin definir `cant-col`.
 * <div class="grid-3 gap15">
 *   <article class="card p15"><p class="cut-phrase h70">Descripción extensa del primer servicio de consultoría técnica y desarrollo web a medida.</p></article>
 *   <article class="card p15"><p class="cut-phrase h70">Resumen detallado de arquitectura modular sin dependencias externas en el navegador.</p></article>
 *   <article class="card p15"><p class="cut-phrase h70">Guía práctica para optimización de rendimiento y compilación JIT de estilos CSS.</p></article>
 * </div>
 *
 * @example
 * // @title Límite exacto de líneas mediante el atributo cant-col
 * // @desc Fuerza exactamente 2 líneas en títulos y 3 líneas en extractos independientemente del alto del padre.
 * <article class="flex-column gap5">
 *   <h3 class="cut-phrase bold600" cant-col="2">Título muy largo de artículo técnico sobre renderizado progresivo en el framework</h3>
 *   <div class="cut-phrase text-secondary" cant-col="3">
 *     Este bloque siempre mostrará como máximo tres líneas visibles antes de añadir los puntos suspensivos finales al contenido excedente.
 *   </div>
 * </article>
 *
 * @example
 * // @title Registro en jsConfig.json y recálculo manual tras cargar tarjetas
 * // @desc Ejecuta `cutPhrase` en modo diferido y reevalúa nuevos nodos tras inserciones AJAX.
 * // En jsConfig.json -> functions.defer:
 * // "cutPhrase": []
 *
 * import { cutPhrase } from './Components/cutPhrase.js';
 * const clampCtrl = cutPhrase();
 * // Después de renderizar nuevos resultados:
 * clampCtrl.refresh();
 *
 * @css .cut-phrase - Clase obligatoria sobre el elemento contenedor cuyo texto se desea truncar
 * @css .cut-phrase-wrapper - Envoltorio interno generado dinámicamente que aplica `-webkit-line-clamp`
 *
 * @attribute cant-col - Número entero positivo para forzar la cantidad exacta de líneas máximas (opcional)
 * @attribute data-cut-phrase-ready - Atributo interno `'true'` establecido al finalizar la medición inicial
 *
 * @method refresh() - Recalcula todos los nodos `.cut-phrase` visibles en un lote sincronizado de lectura/escritura
 * @method destroy() - Cancela cuadros pendientes, desconecta listeners de ventana y eventos de actualización
 *
 * @event previewUpdated - Escuchado en `document` para recalcular cortes cuando cambia la vista previa
 * @event contentUpdated - Escuchado en `document` al insertar o reemplazar bloques HTML
 * @event remoteContentUpdated - Escuchado en `document` tras renderizar fragmentos remotos
 *
 * @returns {{ refresh: Function, destroy: Function }} Controlador de truncado
 */

const _cutPhrasingTags = new Set([
  'P', 'SPAN', 'A', 'STRONG', 'EM', 'B', 'I', 'LABEL',
  'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'SMALL'
]);

function _cutIsTypographyClass(cls) {
  return /^(?:text-|text[cwbo]$|fs-|lh-|line-h\d+|x\d+$|bold\d*|fw-|font-|italic|uppercase|lowercase|capitalize|center-text|left-text|right-text|justify-text|color\d+)/.test(cls);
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
    } else {
      wrapper.style.webkitLineClamp = 'unset';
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
