/**
 * Generador de grupos repetibles multi-instancia para `<input>`, `<select>` y `<textarea>`.
 *
 * @function repeat_camp
 * @description Transforma campos plantilla `.repeat-camp` alojados dentro de contenedores independientes
 *              `.repeat-group` (o `#create-repeat` por retrocompatibilidad) en bloques dinámicos que
 *              permiten añadir y eliminar filas con límite máximo configurable y contador restante
 *              actualizado en vivo. Clona el campo plantilla preservando únicamente el `id` original en
 *              la primera fila, quita `required` de copias secundarias, renumera placeholders de nuevas
 *              filas (`Opción N`), soporta `FloatingScroll` en `.repeat-rows-wrap`, aplica estilos
 *              diferenciados a los botones (`data-add-variant` / `ui-btn-*`) y delega el borrado de filas.
 *
 * @note Pueden convivir múltiples `.repeat-group` independientes en el mismo formulario, cada uno con
 *       su propio `data-max` y botón de alta, deshabilitándose automáticamente al agotar el cupo.
 * @note Las claves i18n usadas por defecto son `add_option` (con `:remaining`), `option_n` (`:n`) y
 *       `remove_item` para los botones `.repeat-btn-remove`.
 *
 * @param {number|string} [limit=10] - Tope máximo de filas por grupo cuando el campo plantilla no especifica `data-max`
 *
 * @example
 * // @title Múltiples grupos repetibles independientes con select, input y textarea
 * // @desc Combina un listado de teléfonos (`max=4`) y un selector de idiomas repetible en el mismo formulario.
 * <form class="flex-column gap20">
 *   <div class="repeat-group">
 *     <input type="tel"
 *            id="telPrincipal"
 *            name="telefonos[]"
 *            class="repeat-camp"
 *            placeholder="Teléfono principal"
 *            required
 *            data-max="4"
 *            data-add-label="+ Añadir teléfono"
 *            data-add-variant="secondary"
 *            ui-trigger="br8">
 *   </div>
 *
 *   <div class="repeat-group">
 *     <select name="idiomas[]" class="repeat-camp" data-max="3" data-add-label="+ Idioma">
 *       <option value="es">Español</option>
 *       <option value="en">Inglés</option>
 *       <option value="pt">Portugués</option>
 *     </select>
 *   </div>
 * </form>
 *
 * @example
 * // @title Personalización estética completa mediante atributos ui-* y evento change
 * // @desc Estiliza el contenedor, los campos clonados y el botón de borrado `.repeat-btn-remove`.
 * <div class="repeat-group">
 *   <textarea name="notas[]"
 *             class="repeat-camp"
 *             rows="2"
 *             placeholder="Nota inicial..."
 *             data-max="6"
 *             ui-surface="p15 card br12"
 *             ui-trigger="w100"
 *             ui-btn-primary="bold600"
 *             ui-btn-remove="text-danger"></textarea>
 * </div>
 *
 * @example
 * // @title Registro en jsConfig.json con límite global personalizado
 * // @desc Configura un límite predeterminado de 8 filas desde `jsConfig.json` o refresca tras cargar AJAX.
 * // En jsConfig.json -> functions.defer:
 * // "repeat_camp": [8]
 *
 * import { repeat_camp } from './Components/repeat_camp.js';
 * const repeatCtrl = repeat_camp(8);
 * repeatCtrl.refresh();
 *
 * @css .repeat-group - Contenedor independiente de cada conjunto repetible (recomendado en lugar de `#create-repeat`)
 * @css .repeat-camp - Campo plantilla inicial (`<input>`, `<select>` o `<textarea>`) dentro del grupo
 * @css .repeat-container - Contenedor generado internamente con el botón alta y el bloque de filas
 * @css .repeat-btn-add - Botón que clona una nueva fila mientras queden plazas disponibles
 * @css .ui-btn - Clase base del botón alta junto a `.ui-btn-primary` o `.ui-btn-secondary`
 * @css .ui-btn-primary - Variante visual primaria por defecto del botón alta
 * @css .ui-btn-secondary - Variante visual secundaria activada con `data-add-variant="secondary"` o `ui-btn-secondary`
 * @css .repeat-rows-wrap - Envoltorio scrolleable que contiene todas las filas `.repeat-row`
 * @css .repeat-row - Cada fila individual con el campo clonado y su botón de borrado (desde la 2.ª fila)
 * @css .repeat-camp-input - Clase aplicada a cada campo dentro de `.repeat-row` sustituyendo a `.repeat-camp`
 * @css .repeat-btn-remove - Botón SVG de eliminación generado automáticamente en filas adicionales
 *
 * @attribute data-max - Límite numérico máximo de filas permitido específicamente para ese grupo (opcional)
 * @attribute data-add-label - Texto personalizado prefijado al contador ` (N)` del botón añadir (opcional)
 * @attribute data-add-variant - Fuerza variante visual del botón añadir: `'primary'` o `'secondary'` (opcional)
 * @attribute ui-surface - Clases CSS aplicadas al contenedor `.repeat-container` (opcional)
 * @attribute ui-trigger - Clases CSS reenviadas a cada campo `.repeat-camp-input` clonado (opcional)
 * @attribute ui-btn-primary - Clases CSS extra para `.repeat-btn-add` en variante primaria (alias: `ui-btn-add`)
 * @attribute ui-btn-secondary - Activa variante secundaria y añade sus clases al botón añadir (opcional)
 * @attribute ui-btn-remove - Clases CSS aplicadas al botón `.repeat-btn-remove` de cada fila eliminable (opcional)
 * @attribute data-repeat-initialized - Atributo interno `'true'` que evita reconstruir el grupo
 *
 * @method refresh() - Inicializa nuevos grupos `.repeat-group` insertados dinámicamente en el DOM
 * @method destroy() - Limpia el controlador global registrado en `window`
 *
 * @requires uiFormUtils - Copia de tokens `--ui-*`, utilidades de clases, `FloatingScroll` e iconos (opcional)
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
