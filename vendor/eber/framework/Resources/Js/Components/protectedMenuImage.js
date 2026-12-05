/**
 * Protege las imágenes contra el menú contextual del navegador (clic derecho)
 * y opcionalmente evita que sean arrastradas (drag).
 *
 * @function protectedMenuImage
 * @description Bloquea el menú contextual sobre etiquetas `<img>` y permite deshabilitar el arrastre de imágenes mediante parámetro.
 *
 * @param {boolean|string} [allowDrag=true] - Si es `true` (por defecto), permite arrastrar imágenes; si es `false` o `'false'`, bloquea el evento `dragstart`.
 *
 * @example
 * // HTML - Todas las imágenes del documento quedan protegidas automáticamente
 * <img src="/assets/galeria/obra.webp" alt="Obra protegida">
 *
 * @example
 * // Configuración en jsConfig.json (bloquear también arrastre)
 * "protectedMenuImage": [false]
 *
 * @returns {{ setAllowDrag: Function, destroy: Function }|null}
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
