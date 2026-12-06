/**
 * @function dataTable
 * @description Convierte tablas HTML estáticas marcadas con `.fme-datatable` o `[data-datatable]` en tablas interactivas con ordenación por columna (`text`, `number`, `date`), búsqueda instantánea indexada en memoria (con debounce automático en tablas > 50 filas) y paginación en cliente sin reconstruir botones en cada render.
 *
 * Permite usar un buscador generado automáticamente (`data-searchable="true"`) o vincular un input externo personalizado (`data-table-search` / `data-table-target="#id"`). En columnas ordenables, soporta valores crudos mediante `data-sort-value` (útil cuando la celda muestra moneda formateada o fechas legibles como `"06 Dic 2026"`).
 *
 * Todos sus estilos base en `Resources/Css/moduleJsStyle.css` usan `:where(.fme-datatable*)` con especificidad `(0,0,0)` y consumen `--body`, permitiendo estilizar bordes, cabeceras, paginación y filas desde las utilidades JIT de la vista sin `!important`.
 *
 * @note Las columnas ordenables reciben automáticamente `tabindex="0"` y `aria-sort` (`none`, `ascending`, `descending`) para operar con `Enter` o `Espacio`.
 * @note Al ordenar números, normaliza automáticamente separadores decimales y de miles tanto en formato anglo (`1,250.50`) como europeo/latino (`1.250,50`) e ignora símbolos de moneda (`$`, `€`).
 * @note Usa `data-page-size="0"` si quieres conservar búsqueda y ordenación pero mostrar todas las filas sin barra de paginación.
 *
 * @attribute data-datatable - (Requerido si no usas `.fme-datatable`) Activa el componente sobre un contenedor envolvente o directamente sobre `<table>`.
 * @attribute data-page-size="10" - (Opcional, defecto: "10") Cantidad de filas visibles por página. Define `"0"` para desactivar la paginación conservando búsqueda y ordenamiento.
 * @attribute data-searchable="true|false" - (Opcional, defecto: "false") Si es `"true"` y no existe un input `[data-table-search]` asociado, genera automáticamente la barra `.fme-datatable-toolbar` encima de la tabla.
 * @attribute data-sort="text|number|date" - (Opcional en `<th>`) Habilita ordenamiento al hacer clic o pulsar `Enter`/`Espacio` en la columna indicando el algoritmo (`"text"` con `localeCompare`, `"number"` o `"date"` con `Date.parse`).
 * @attribute data-sortable - (Opcional en `<th>`) Alternativa equivalente a `data-sort="text"` para habilitar ordenación alfabética simple.
 * @attribute data-sort-value="valor" - (Opcional en `<td>`) Valor crudo usado para ordenar la celda (por ejemplo un timestamp ISO `"2026-12-06"` o número limpio `"1490.50"`) distinto al texto formateado visible.
 * @attribute data-table-search - (Opcional en `<input>`) Marca un campo de búsqueda propio dentro del contenedor (o fuera de él junto a `data-table-target`) en lugar del buscador autogenerado.
 * @attribute data-table-target="#idTabla" - (Opcional junto a `data-table-search`) Vincula un buscador ubicado fuera del contenedor `.fme-datatable` hacia el `id` de la tabla destino.
 * @attribute data-empty-text="Texto" - (Opcional, defecto: `t('table_empty')`) Mensaje mostrado en `.fme-datatable-empty` cuando la búsqueda no coincide con ninguna fila.
 *
 * @css .fme-datatable - Contenedor principal de la tabla (o la propia `<table>` si se aplica directo).
 * @css .fme-datatable-toolbar - Barra superior flex generada para alojar el buscador cuando `data-searchable="true"`.
 * @css .fme-datatable-search - Input `<input type="search">` generado automáticamente dentro de la barra de herramientas.
 * @css .fme-datatable-pagination - Contenedor flex inferior con el resumen de registros y botones de navegación.
 * @css .fme-datatable-info - Texto informativo con el rango visible (ej. `"Mostrando 1-5 de 24"`).
 * @css .fme-datatable-nav - Grupo de botones Anterior / Indicador de página / Siguiente.
 * @css .fme-datatable-prev - Botón `<button type="button">` para retroceder de página (deshabilitado en página 1).
 * @css .fme-datatable-next - Botón `<button type="button">` para avanzar de página (deshabilitado en la última página).
 * @css .fme-datatable-page - Indicador textual `página / total` entre los botones de navegación.
 * @css .fme-datatable-empty - Fila `<tr>` automática mostrada cuando el filtro deja `0` resultados (contiene `.fme-datatable-empty-cell`).
 *
 * @cssvar --body - (Defecto: #ffffff) Color de fondo base aplicado a `.fme-datatable-search`.
 *
 * @method dataTable() - Inicializa todas las tablas `.fme-datatable` / `[data-datatable]` del DOM y retorna `{ refresh, destroy }`.
 * @method controller.refresh() - Re-escanea el DOM para mejorar tablas nuevas agregadas dinámicamente.
 * @method controller.destroy() - Limpia listeners de búsqueda/cabeceras y timers en todas las tablas activas.
 *
 * @event contentUpdated - [escucha] Escanea e inicializa tablas nuevas tras inserciones dinámicas en el DOM.
 * @event remoteContentUpdated - [escucha] Escanea tablas cargadas vía `remoteContent`.
 * @event previewUpdated - [escucha] Re-inicializa tablas al actualizar vistas parciales.
 *
 * @requires lang - Traducciones opcionales vía `t()` (`table_empty`, `search`, `table_search_label`, `table_showing`, `prev`, `next`).
 *
 * @example
 * <!-- Tabla completa con 6 filas, ordenación mixta (texto/número/fecha), búsqueda y paginación -->
 * <!-- @desc Muestra ordenamiento por data-sort y data-sort-value con buscador automático y 3 filas por página. -->
 * <div class="fme-datatable back1 p15 br12 border1" data-datatable data-page-size="3" data-searchable="true" data-empty-text="No se encontraron pedidos">
 *   <table class="w100">
 *     <thead>
 *       <tr>
 *         <th data-sort="text">Cliente</th>
 *         <th data-sort="number">Total</th>
 *         <th data-sort="date">Fecha</th>
 *         <th>Estado</th>
 *       </tr>
 *     </thead>
 *     <tbody>
 *       <tr><td>Ana Morales</td><td data-sort-value="1250.50">$1,250.50</td><td data-sort-value="2026-11-12">12 Nov 2026</td><td>Pagado</td></tr>
 *       <tr><td>Luis Herrera</td><td data-sort-value="480.00">$480.00</td><td data-sort-value="2026-12-01">01 Dic 2026</td><td>Pendiente</td></tr>
 *       <tr><td>Carla Méndez</td><td data-sort-value="3190.75">$3,190.75</td><td data-sort-value="2026-10-20">20 Oct 2026</td><td>Pagado</td></tr>
 *       <tr><td>Jorge Silva</td><td data-sort-value="890.20">$890.20</td><td data-sort-value="2026-12-04">04 Dic 2026</td><td>Enviado</td></tr>
 *       <tr><td>Sofía Castro</td><td data-sort-value="150.00">$150.00</td><td data-sort-value="2026-09-15">15 Sep 2026</td><td>Pagado</td></tr>
 *       <tr><td>Diego Navarro</td><td data-sort-value="2400.00">$2,400.00</td><td data-sort-value="2026-11-28">28 Nov 2026</td><td>Pendiente</td></tr>
 *     </tbody>
 *   </table>
 * </div>
 *
 * @example
 * <!-- Buscador externo personalizado vinculado por data-table-target sin paginación -->
 * <!-- @desc Conecta un input diseñado libremente en la barra superior de la vista hacia una tabla con data-page-size="0". -->
 * <div class="flex-row space-between mb15">
 *   <h3>Inventario</h3>
 *   <input type="search" class="p8 br8 border1" data-table-search data-table-target="#tablaInventario" placeholder="Filtrar SKU o producto...">
 * </div>
 * <div id="tablaInventario" class="fme-datatable" data-page-size="0">
 *   <table class="w100">
 *     <thead><tr><th data-sort="text">SKU</th><th data-sort="text">Producto</th><th data-sort="number">Stock</th></tr></thead>
 *     <tbody>
 *       <tr><td>SKU-101</td><td>Teclado Mecánico</td><td>42</td></tr>
 *       <tr><td>SKU-102</td><td>Monitor 27"</td><td>15</td></tr>
 *       <tr><td>SKU-103</td><td>Mouse Inalámbrico</td><td>89</td></tr>
 *     </tbody>
 *   </table>
 * </div>
 *
 * @example
 * // Inicialización manual tras cargar filas vía AJAX/Fetch
 * // @desc Llama a dtCtrl.refresh() después de inyectar una tabla nueva o usa dispatchEvent('contentUpdated').
 * const dtCtrl = dataTable();
 * async function cargarReporte() {
 *   const html = await httpRequest('/api/reportes/tabla');
 *   document.getElementById('slotReporte').innerHTML = html;
 *   dtCtrl?.refresh();
 * }
 *
 * @returns {{ refresh: Function, destroy: Function }|null} Controlador singleton o `null` fuera del navegador.
 */

const _dtSearchDebounceThreshold = 50;
const _dtSearchDebounceMs = 100;
const _dtInstances = new Set();
let _dtActiveController = null;

function _dtTranslate(key, params = {}, fallback = '') {
  if (typeof t === 'function') {
    const val = t(key, params, fallback);
    return val === key ? fallback : val;
  }
  if (typeof window !== 'undefined' && typeof window.t === 'function') {
    const val = window.t(key, params, fallback);
    return val === key ? fallback : val;
  }
  let text = fallback;
  if (params && typeof params === 'object' && text.includes(':')) {
    const keys = Object.keys(params).sort((a, b) => b.length - a.length);
    for (let i = 0; i < keys.length; i++) {
      const k = keys[i];
      text = text.split(`:${k}`).join(String(params[k]));
    }
  }
  return text;
}

function _dtEscapeId(id) {
  if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
    return CSS.escape(id);
  }
  return String(id).replace(/([^\w-])/g, '\\$1');
}

function _dtParseNumber(raw) {
  const stripped = String(raw || '').trim().replace(/\s+/g, '').replace(/[^0-9.,-]/g, '');
  if (!stripped) return 0;

  const lastDot = stripped.lastIndexOf('.');
  const lastComma = stripped.lastIndexOf(',');
  let normalized = stripped;

  if (lastDot !== -1 && lastComma !== -1) {
    normalized = lastComma > lastDot
      ? stripped.replace(/\./g, '').replace(',', '.')
      : stripped.replace(/,/g, '');
  } else if (lastComma !== -1) {
    const parts = stripped.split(',');
    if (parts.length > 2) {
      normalized = stripped.replace(/,/g, '');
    } else if (parts.length === 2) {
      normalized = parts[1].length === 3 ? stripped.replace(',', '') : stripped.replace(',', '.');
    }
  } else if (lastDot !== -1) {
    const parts = stripped.split('.');
    if (parts.length > 2) {
      normalized = stripped.replace(/\./g, '');
    }
  }

  const num = parseFloat(normalized);
  return Number.isFinite(num) ? num : 0;
}

function _dtParseCellValue(cell, type) {
  if (!cell) return type === 'number' || type === 'date' ? 0 : '';
  const raw = (cell.getAttribute('data-sort-value') ?? cell.textContent ?? '').trim();
  if (type === 'number') {
    return _dtParseNumber(raw);
  }
  if (type === 'date') {
    const ts = Date.parse(raw);
    return Number.isFinite(ts) ? ts : 0;
  }
  return raw;
}

function _dtCreateNavButton(className, label, onClick) {
  const btn = document.createElement('button');
  btn.type = 'button';
  btn.className = className;
  btn.textContent = label;
  btn.addEventListener('click', onClick);
  return btn;
}

export function dataTable() {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }

  function enhanceContainer(container) {
    if (!container || container.dataset.datatableInitialized === 'true') return;
    const table = container.tagName === 'TABLE' ? container : container.querySelector('table');
    if (!table || !table.tBodies || !table.tBodies[0]) return;

    container.dataset.datatableInitialized = 'true';

    const tbody = table.tBodies[0];
    let allRows = Array.from(tbody.querySelectorAll('tr')).filter((r) => !r.classList.contains('fme-datatable-empty'));
    const headers = Array.from(table.querySelectorAll('thead th'));
    const rawPageSize = parseInt(container.getAttribute('data-page-size') || table.getAttribute('data-page-size') || '10', 10);
    const pageSize = Number.isFinite(rawPageSize) && rawPageSize >= 0 ? rawPageSize : 10;
    const emptyText = container.getAttribute('data-empty-text') || _dtTranslate('table_empty', {}, 'Sin resultados para mostrar.');

    const rowTextIndex = new WeakMap();
    const indexRows = (rows) => {
      for (let i = 0; i < rows.length; i++) {
        rowTextIndex.set(rows[i], (rows[i].textContent || '').toLocaleLowerCase());
      }
    };
    indexRows(allRows);

    const state = {
      query: '',
      sortCol: -1,
      sortDir: 'asc',
      page: 1,
      lastOrderKey: '-1:asc'
    };

    // Buscar input externo o generar barra de búsqueda si data-searchable="true"
    let searchInput = container.querySelector('[data-table-search]');
    if (!searchInput && container.id) {
      try {
        searchInput = document.querySelector(`[data-table-search][data-table-target="#${_dtEscapeId(container.id)}"]`);
      } catch (_) {
        searchInput = null;
      }
    }
    if (!searchInput && container.getAttribute('data-searchable') === 'true' && table.parentNode) {
      const toolbar = document.createElement('div');
      toolbar.className = 'fme-datatable-toolbar flex flex-row between-center gap10 mb10';
      searchInput = document.createElement('input');
      searchInput.type = 'search';
      searchInput.className = 'fme-datatable-search';
      searchInput.placeholder = _dtTranslate('search', {}, 'Buscar...');
      searchInput.setAttribute('aria-label', _dtTranslate('table_search_label', {}, 'Buscar en tabla'));
      toolbar.appendChild(searchInput);
      table.parentNode.insertBefore(toolbar, table);
    }

    // Fila de estado vacío
    const emptyRow = document.createElement('tr');
    emptyRow.className = 'fme-datatable-empty hidden';
    const emptyCell = document.createElement('td');
    emptyCell.className = 'fme-datatable-empty-cell';
    emptyCell.colSpan = Math.max(1, headers.length);
    emptyCell.textContent = emptyText;
    emptyRow.appendChild(emptyCell);
    tbody.appendChild(emptyRow);

    // Controles de paginación reutilizables (sin reconstruir en cada render)
    let paginationEl = null;
    let infoEl = null;
    let prevBtn = null;
    let pageLabel = null;
    let nextBtn = null;

    if (pageSize > 0) {
      paginationEl = document.createElement('div');
      paginationEl.className = 'fme-datatable-pagination flex flex-row between-center gap10 mt10';

      infoEl = document.createElement('span');
      infoEl.className = 'fme-datatable-info';

      const nav = document.createElement('div');
      nav.className = 'fme-datatable-nav';

      prevBtn = _dtCreateNavButton('fme-datatable-prev', _dtTranslate('prev', {}, 'Anterior'), () => {
        if (state.page > 1) {
          state.page -= 1;
          render();
        }
      });

      pageLabel = document.createElement('span');
      pageLabel.className = 'fme-datatable-page';

      nextBtn = _dtCreateNavButton('fme-datatable-next', _dtTranslate('next', {}, 'Siguiente'), () => {
        const totalPages = Math.max(1, Math.ceil(lastFilteredCount / pageSize));
        if (state.page < totalPages) {
          state.page += 1;
          render();
        }
      });

      nav.appendChild(prevBtn);
      nav.appendChild(pageLabel);
      nav.appendChild(nextBtn);
      paginationEl.appendChild(infoEl);
      paginationEl.appendChild(nav);

      if (typeof table.insertAdjacentElement === 'function') {
        table.insertAdjacentElement('afterend', paginationEl);
      } else if (table.parentNode) {
        table.parentNode.appendChild(paginationEl);
      }
    }

    let lastFilteredCount = allRows.length;
    let searchTimer = null;

    function applySortIfNeeded() {
      const orderKey = `${state.sortCol}:${state.sortDir}`;
      if (state.sortCol < 0 || !headers[state.sortCol] || orderKey === state.lastOrderKey) {
        return;
      }

      state.lastOrderKey = orderKey;
      const type = headers[state.sortCol].getAttribute('data-sort') || 'text';
      const dir = state.sortDir === 'desc' ? -1 : 1;

      allRows = allRows.slice().sort((a, b) => {
        const cellA = a.cells ? a.cells[state.sortCol] : a.querySelectorAll('td, th')[state.sortCol];
        const cellB = b.cells ? b.cells[state.sortCol] : b.querySelectorAll('td, th')[state.sortCol];
        const va = _dtParseCellValue(cellA, type);
        const vb = _dtParseCellValue(cellB, type);

        if (type === 'number' || type === 'date') {
          return (va - vb) * dir;
        }
        return String(va).localeCompare(String(vb), undefined, { sensitivity: 'base', numeric: true }) * dir;
      });

      const fragment = typeof document.createDocumentFragment === 'function'
        ? document.createDocumentFragment()
        : tbody;
      for (let i = 0; i < allRows.length; i++) {
        fragment.appendChild(allRows[i]);
      }
      fragment.appendChild(emptyRow);
      if (fragment !== tbody) {
        tbody.appendChild(fragment);
      }
    }

    function render() {
      applySortIfNeeded();

      const filtered = [];
      for (let i = 0; i < allRows.length; i++) {
        const row = allRows[i];
        if (!state.query) {
          filtered.push(row);
        } else {
          const cached = rowTextIndex.get(row) ?? (row.textContent || '').toLocaleLowerCase();
          if (cached.includes(state.query)) {
            filtered.push(row);
          }
        }
      }

      const total = filtered.length;
      lastFilteredCount = total;
      const totalPages = pageSize > 0 ? Math.max(1, Math.ceil(total / pageSize)) : 1;
      if (state.page > totalPages) state.page = totalPages;
      if (state.page < 1) state.page = 1;

      const start = pageSize > 0 ? (state.page - 1) * pageSize : 0;
      const visibleSlice = pageSize > 0 ? filtered.slice(start, start + pageSize) : filtered;
      const visibleSet = new Set(visibleSlice);

      for (let i = 0; i < allRows.length; i++) {
        const row = allRows[i];
        row.classList.toggle('hidden', !visibleSet.has(row));
      }

      emptyRow.classList.toggle('hidden', total !== 0);

      if (paginationEl) {
        const from = total === 0 ? 0 : start + 1;
        const to = Math.min(start + visibleSlice.length, total);
        infoEl.textContent = _dtTranslate(
          'table_showing',
          { from, to, total },
          `Mostrando ${from}-${to} de ${total}`
        );
        pageLabel.textContent = `${state.page} / ${totalPages}`;
        prevBtn.disabled = state.page <= 1;
        nextBtn.disabled = state.page >= totalPages;
      }
    }

    // Configurar ordenación en encabezados
    const headerListeners = [];
    headers.forEach((th, index) => {
      if (!th.hasAttribute('data-sort') && !th.hasAttribute('data-sortable')) return;
      if (!th.hasAttribute('tabindex')) {
        th.tabIndex = 0;
      }
      th.setAttribute('aria-sort', 'none');

      const toggleSort = () => {
        if (state.sortCol === index) {
          state.sortDir = state.sortDir === 'asc' ? 'desc' : 'asc';
        } else {
          state.sortCol = index;
          state.sortDir = 'asc';
        }
        for (let idx = 0; idx < headers.length; idx++) {
          const h = headers[idx];
          if (h.hasAttribute('data-sort') || h.hasAttribute('data-sortable')) {
            h.setAttribute('aria-sort', idx === index ? (state.sortDir === 'asc' ? 'ascending' : 'descending') : 'none');
          }
        }
        state.page = 1;
        render();
      };

      const onThKeyDown = (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          toggleSort();
        }
      };

      th.addEventListener('click', toggleSort);
      th.addEventListener('keydown', onThKeyDown);
      headerListeners.push({ th, toggleSort, onThKeyDown });
    });

    const applySearch = () => {
      state.query = String(searchInput.value || '').trim().toLocaleLowerCase();
      state.page = 1;
      render();
    };

    const onSearchInput = () => {
      if (searchTimer !== null) {
        clearTimeout(searchTimer);
        searchTimer = null;
      }
      if (allRows.length <= _dtSearchDebounceThreshold) {
        applySearch();
        return;
      }
      searchTimer = setTimeout(() => {
        searchTimer = null;
        applySearch();
      }, _dtSearchDebounceMs);
    };

    if (searchInput) {
      searchInput.addEventListener('input', onSearchInput);
    }

    render();

    const instance = {
      container,
      render,
      destroy: () => {
        if (searchTimer !== null) {
          clearTimeout(searchTimer);
          searchTimer = null;
        }
        if (searchInput) {
          searchInput.removeEventListener('input', onSearchInput);
        }
        for (let i = 0; i < headerListeners.length; i++) {
          const { th, toggleSort, onThKeyDown } = headerListeners[i];
          th.removeEventListener('click', toggleSort);
          th.removeEventListener('keydown', onThKeyDown);
        }
        delete container.dataset.datatableInitialized;
        _dtInstances.delete(instance);
      }
    };

    _dtInstances.add(instance);
  }

  function scanAndInit() {
    document.querySelectorAll('.fme-datatable, [data-datatable]').forEach(enhanceContainer);
  }

  scanAndInit();

  if (window.__fmeDataTableBound) {
    return _dtActiveController;
  }
  window.__fmeDataTableBound = true;

  document.addEventListener('contentUpdated', scanAndInit);
  document.addEventListener('remoteContentUpdated', scanAndInit);
  document.addEventListener('previewUpdated', scanAndInit);

  const destroy = () => {
    document.removeEventListener('contentUpdated', scanAndInit);
    document.removeEventListener('remoteContentUpdated', scanAndInit);
    document.removeEventListener('previewUpdated', scanAndInit);
    delete window.__fmeDataTableBound;
    for (const inst of [..._dtInstances]) {
      inst.destroy();
    }
    if (_dtActiveController === controller) {
      _dtActiveController = null;
    }
  };

  const controller = {
    refresh: scanAndInit,
    destroy
  };

  _dtActiveController = controller;
  return controller;
}
