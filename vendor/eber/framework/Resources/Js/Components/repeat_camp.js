/**
 * Campos de formulario repetibles multi-instancia.
 * Soporta múltiples grupos en la misma página (`.repeat-group` o `#create-repeat`), `<input>`/`<select>`/`<textarea>`,
 * límite configurable, delegación en botones eliminar y reajuste eficiente de `FloatingScroll`.
 *
 * @function repeat_camp
 * @description Permite duplicar y eliminar dinámicamente campos `.repeat-camp` dentro de un grupo `.repeat-group`.
 *
 * @param {number|string} [limit=10] - Límite máximo de filas por defecto si no se define `data-max`
 *
 * @example
 * // HTML - Grupo de campos repetibles con límite y etiqueta personalizada
 * <div class="repeat-group">
 *   <input type="text"
 *          name="telefonos[]"
 *          class="repeat-camp"
 *          placeholder="Teléfono"
 *          data-max="5"
 *          data-add-label="+ Agregar teléfono">
 * </div>
 *
 * @css .repeat-group - Contenedor de cada grupo independiente de campos repetibles
 * @css .repeat-camp - Campo plantilla que se clonará en cada fila nueva
 * @attribute data-max - Límite máximo de elementos para este grupo (opcional)
 * @attribute data-add-label - Texto personalizado del botón para agregar filas (opcional)
 * @attribute data-add-variant - Estilo del botón agregar: `'primary'` o `'secondary'` (opcional)
 *
 * @returns {{ refresh: Function, destroy: Function }} Controlador de campos repetibles
 */

const _rcpCloseFallback =
  '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">' +
  '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

function _rcpTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') return ui.t(key, params, fallback);
  if (typeof window !== 'undefined' && typeof window.t === 'function') return window.t(key, params, fallback);
  return fallback;
}

export function repeat_camp(limit = 10) {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeRepeatCampBound && window.__fmeRepeatCampController) {
    window.__fmeRepeatCampController.refresh();
    return window.__fmeRepeatCampController;
  }

  const ui = window.FmeUi || null;
  const closeIcon = ui && ui.ICONS && ui.ICONS.close ? ui.ICONS.close : _rcpCloseFallback;
  const defaultLimit = typeof limit === 'string' ? (Number.parseInt(limit, 10) || 10) : (limit || 10);

  function initRepeatGroups() {
    const legacyRoots = Array.from(document.querySelectorAll('#create-repeat'));
    const modernRoots = Array.from(document.querySelectorAll('.repeat-group'));
    const allRoots = Array.from(new Set([...legacyRoots, ...modernRoots]));

    allRoots.forEach((rootEl) => {
      if (rootEl.dataset.repeatInitialized === 'true') return;
      const firstInput = rootEl.querySelector('.repeat-camp');
      if (!firstInput) return;

      rootEl.dataset.repeatInitialized = 'true';
      const maxLimit = Number.parseInt(firstInput.getAttribute('data-max') || '', 10) || defaultLimit;
      const customAddLabel = firstInput.getAttribute('data-add-label') || '';
      const addVariant = (firstInput.getAttribute('data-add-variant') || '').toLowerCase();
      const uiRemoveCls = firstInput.getAttribute('ui-btn-remove') || '';

      const container = document.createElement('div');
      container.className = 'repeat-container';
      if (ui) {
        ui.copyUiVars(rootEl, container);
        ui.copyUiVars(firstInput, container);
      }

      const uiSurface = firstInput.getAttribute('ui-surface') || '';
      if (uiSurface && ui) ui.applyClasses(container, uiSurface);

      const addBtn = document.createElement('button');
      addBtn.type = 'button';
      const uiSecBtn = firstInput.getAttribute('ui-btn-secondary') || '';
      const uiAdd = firstInput.getAttribute('ui-btn-primary') || firstInput.getAttribute('ui-btn-add') || '';
      let useSecondaryAdd = uiSecBtn && !uiAdd;
      if (addVariant === 'secondary') useSecondaryAdd = true;
      else if (addVariant === 'primary') useSecondaryAdd = false;

      addBtn.className = useSecondaryAdd
        ? 'repeat-btn-add ui-btn ui-btn-secondary'
        : 'repeat-btn-add ui-btn ui-btn-primary';
      if (useSecondaryAdd && uiSecBtn && ui) ui.applyClasses(addBtn, uiSecBtn);
      else if (!useSecondaryAdd && uiAdd && ui) ui.applyClasses(addBtn, uiAdd);

      const rowsWrap = document.createElement('div');
      rowsWrap.className = 'repeat-rows-wrap';

      const originalId = firstInput.getAttribute('id') || '';
      const templateInput = firstInput.cloneNode(true);
      templateInput.removeAttribute('id');
      templateInput.classList.remove('repeat-camp');
      templateInput.classList.add('repeat-camp-input');
      const uiTrigger = firstInput.getAttribute('ui-trigger') || '';
      if (uiTrigger && ui) ui.applyClasses(templateInput, uiTrigger);

      firstInput.remove();

      const updateCounterText = () => {
        const currentCount = rowsWrap.querySelectorAll('.repeat-row').length;
        const remaining = Math.max(0, maxLimit - currentCount);
        addBtn.disabled = remaining === 0;
        addBtn.textContent = customAddLabel
          ? `${customAddLabel} (${remaining})`
          : _rcpTr('add_option', { remaining }, `+ Agrega otra opción (${remaining})`);
      };

      const createRow = (isFirst = false, initialVal = '') => {
        const row = document.createElement('div');
        row.className = 'repeat-row';

        const inp = templateInput.cloneNode(true);
        const idx = rowsWrap.querySelectorAll('.repeat-row').length + 1;
        if (!isFirst) {
          inp.removeAttribute('required');
          if ('value' in inp) inp.value = '';
          if (inp.tagName === 'SELECT') inp.selectedIndex = 0;
          if ('placeholder' in inp) {
            inp.placeholder = _rcpTr('option_n', { n: idx }, `Opción ${idx}`);
          }
        } else {
          if (originalId) inp.id = originalId;
          if (initialVal) inp.value = initialVal;
        }

        row.appendChild(inp);

        if (!isFirst) {
          const remBtn = document.createElement('button');
          remBtn.type = 'button';
          remBtn.className = 'repeat-btn-remove';
          if (uiRemoveCls && ui) ui.applyClasses(remBtn, uiRemoveCls);
          remBtn.setAttribute('aria-label', _rcpTr('remove_item', {}, 'Eliminar'));
          remBtn.innerHTML = closeIcon;
          row.appendChild(remBtn);
        }

        return row;
      };

      rowsWrap.appendChild(createRow(true, templateInput.value || ''));
      container.appendChild(addBtn);
      container.appendChild(rowsWrap);
      rootEl.appendChild(container);
      updateCounterText();

      if (ui && typeof ui.attachFloatingScroll === 'function') {
        ui.attachFloatingScroll(rowsWrap, container);
      }

      // Delegación única para eliminar filas dentro de rowsWrap
      rowsWrap.addEventListener('click', (e) => {
        const target = e.target;
        const remBtn = target && typeof target.closest === 'function' ? target.closest('.repeat-btn-remove') : null;
        if (!remBtn) return;
        const row = remBtn.closest('.repeat-row');
        if (!row) return;

        row.remove();
        updateCounterText();
        if (rowsWrap.__floatingScrollInstance) rowsWrap.__floatingScrollInstance.refresh();
        rowsWrap.dispatchEvent(new Event('change', { bubbles: true }));
      });

      addBtn.addEventListener('click', () => {
        const currentCount = rowsWrap.querySelectorAll('.repeat-row').length;
        if (currentCount >= maxLimit) return;
        const newRow = createRow(false);
        rowsWrap.appendChild(newRow);
        updateCounterText();
        if (rowsWrap.__floatingScrollInstance) {
          rowsWrap.__floatingScrollInstance.refresh();
        }
        const focusInp = newRow.querySelector('.repeat-camp-input, input, select, textarea');
        if (focusInp && typeof focusInp.focus === 'function') {
          focusInp.focus();
        }
      });
    });
  }

  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(initRepeatGroups);
  } else {
    initRepeatGroups();
    document.addEventListener('previewUpdated', initRepeatGroups);
  }

  const controller = {
    refresh: initRepeatGroups,
    destroy: () => {
      window.__fmeRepeatCampBound = false;
      delete window.__fmeRepeatCampController;
    }
  };

  window.__fmeRepeatCampBound = true;
  window.__fmeRepeatCampController = controller;

  return controller;
}
