/**
 * @function protectedMenuImage
 * @scope global
 * @description Protege todas las etiquetas `<img>` del documento contra la apertura del menú contextual del navegador (`contextmenu` / clic derecho) y, de forma configurable, bloquea también el arrastre de imágenes (`dragstart`) hacia el escritorio o nuevas pestañas.
 *
 * Utiliza delegación única en fase de captura sobre `document` (`window.__fmeProtectedMenuImageBound`), por lo que protege automáticamente tanto imágenes iniciales como imágenes cargadas dinámicamente por AJAX, galerías o `loadImgModern`, con impacto de memoria nulo por elemento.
 *
 * Incluye métodos `setAllowDrag(boolean)` y `destroy()` para ajustar dinámicamente el bloqueo de arrastre (por ejemplo en páginas con editores o *drag & drop*) sin duplicar listeners.
 *
 * @note Solo actúa sobre nodos `<img>` (`tagName === 'IMG'`); no bloquea el menú contextual sobre texto, enlaces ni otros elementos del sitio.
 * @note Si se vuelve a llamar a `protectedMenuImage(allowDrag)` cuando ya está activo, actualiza la política `allowDrag` en caliente y devuelve el mismo controlador sin registrar listeners duplicados.
 * @note Esta protección es disuasoria de interfaz para mejorar la experiencia en portafolios y galerías; no impide la descarga directa desde herramientas de red del navegador.
 *
 * @param {boolean|string} [allowDrag=true] - Controla si las imágenes pueden arrastrarse (`true` por defecto). Pasa `false` o `'false'` (por ejemplo desde `jsConfig.json`) para bloquear también el evento `dragstart` en todas las `<img>`.
 *
 * @method protectedMenuImage(allowDrag) - Activa la protección global sobre `<img>` y devuelve `{ setAllowDrag, destroy }`.
 * @method controller.setAllowDrag(nextAllowDrag) - Activa o desactiva en caliente el bloqueo de `dragstart` (`true` permite arrastrar, `false` o `'false'` lo bloquea).
 * @method controller.destroy() - Remueve los listeners `contextmenu` y `dragstart` de `document` y limpia `window.__fmeProtectedMenuImageBound`.
 *
 * @example
 * <!-- Imágenes protegidas automáticamente en galería o portafolio -->
 * <!-- @desc Cualquier etiqueta <img> estática o inyectada después queda protegida contra clic derecho (y arrastre si allowDrag es false). -->
 * <div class="grid col-3 gap15">
 *   <img src="/assets/galeria/obra-1.webp" alt="Ilustración digital 1" class="br12 w100">
 *   <img src="/assets/galeria/obra-2.webp" alt="Ilustración digital 2" class="br12 w100">
 *   <img src="/assets/galeria/obra-3.webp" alt="Ilustración digital 3" class="br12 w100">
 * </div>
 *
 * @example
 * // Configuración en jsConfig.json bloqueando clic derecho y arrastre
 * // @desc Pasa false como primer argumento en jsConfig.json para impedir tanto el menú contextual como arrastrar imágenes.
 * {
 *   "functions": {
 *     "defer": {
 *       "protectedMenuImage": [false]
 *     }
 *   }
 * }
 *
 * @example
 * // Alternar bloqueo de arrastre temporalmente (ej. al entrar en modo sortable)
 * // @desc Permite desactivar o reactivar el dragstart dinámicamente o desmontar la protección en vistas de administración.
 * const imgGuard = protectedMenuImage(false);
 * // Habilitar arrastre temporalmente en una pantalla de edición:
 * imgGuard?.setAllowDrag(true);
 * // O remover por completo:
 * // imgGuard?.destroy();
 *
 * @returns {{ setAllowDrag: Function, destroy: Function }|null} Controlador activo o `null` fuera del navegador.
 */

let _pmiActiveController = null;

function _pmiNormalizeAllowDrag(allowDrag) {
  if (allowDrag === false) return false;
  if (typeof allowDrag === 'string' && allowDrag.trim().toLowerCase() === 'false') return false;
  return true;
}

function _pmiIsImageTarget(target) {
  return Boolean(target && typeof target.tagName === 'string' && target.tagName.toUpperCase() === 'IMG');
}

export function protectedMenuImage(allowDrag = true) {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }

  const normalizedAllowDrag = _pmiNormalizeAllowDrag(allowDrag);

  if (window.__fmeProtectedMenuImageBound) {
    if (_pmiActiveController) {
      _pmiActiveController.setAllowDrag(normalizedAllowDrag);
    }
    return _pmiActiveController;
  }

  let currentAllowDrag = normalizedAllowDrag;
  let dragBound = false;
  let destroyed = false;

  // Evitar menú contextual en todas las imágenes mediante delegación en document
  const onContextMenu = (e) => {
    if (_pmiIsImageTarget(e.target)) {
      e.preventDefault();
    }
  };

  const onDragStart = (e) => {
    if (!currentAllowDrag && _pmiIsImageTarget(e.target)) {
      e.preventDefault();
    }
  };

  const syncDragListener = () => {
    if (!currentAllowDrag && !dragBound) {
      document.addEventListener('dragstart', onDragStart, true);
      dragBound = true;
    } else if (currentAllowDrag && dragBound) {
      document.removeEventListener('dragstart', onDragStart, true);
      dragBound = false;
    }
  };

  window.__fmeProtectedMenuImageBound = true;
  document.addEventListener('contextmenu', onContextMenu, true);
  syncDragListener();

  const setAllowDrag = (nextAllowDrag) => {
    if (destroyed) return;
    currentAllowDrag = _pmiNormalizeAllowDrag(nextAllowDrag);
    syncDragListener();
  };

  const destroy = () => {
    if (destroyed) return;
    destroyed = true;
    document.removeEventListener('contextmenu', onContextMenu, true);
    if (dragBound) {
      document.removeEventListener('dragstart', onDragStart, true);
      dragBound = false;
    }
    delete window.__fmeProtectedMenuImageBound;
    if (_pmiActiveController === controller) {
      _pmiActiveController = null;
    }
  };

  const controller = {
    setAllowDrag,
    destroy
  };

  _pmiActiveController = controller;
  return controller;
}
