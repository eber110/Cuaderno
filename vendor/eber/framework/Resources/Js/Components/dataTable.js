/**
 * Tabla interactiva vanilla con ordenación por columna, búsqueda en tiempo real y paginación cliente.
 *
 * @function dataTable
 * @description Mejora tablas HTML marcadas con `.fme-datatable` o `[data-datatable]` sin dependencias externas y con estilos mockup en `:where(.fme-datatable*)`.
 *
 * @example
 * // HTML - Tabla con ordenación, buscador automático y paginación de 10 filas
 * <div class="fme-datatable" data-datatable data-page-size="10" data-searchable="true">
 *   <table>
 *     <thead>
 *       <tr>
 *         <th data-sort="text">Nombre</th>
 *         <th data-sort="number">Edad</th>
 *         <th>Acciones</th>
 *       </tr>
 *     </thead>
 *     <tbody>
 *       <tr><td>Ana</td><td>28</td><td>Editar</td></tr>
 *       <tr><td>Luis</td><td>34</td><td>Editar</td></tr>
 *     </tbody>
 *   </table>
 * </div>
 *
 * @css .fme-datatable - Contenedor principal de la tabla interactiva
 * @css .fme-datatable-toolbar - Barra superior de búsqueda (generada o vinculada)
 * @css .fme-datatable-search - Input de búsqueda
 * @css .fme-datatable-pagination - Controles de paginación (generados)
 * @css .fme-datatable-info - Resumen de registros visibles
 * @css .fme-datatable-nav - Grupo de botones de navegación
 * @css .fme-datatable-prev - Botón página anterior
 * @css .fme-datatable-next - Botón página siguiente
 * @css .fme-datatable-page - Indicador de página actual / total
 * @css .fme-datatable-empty - Fila de estado vacío
 * @attribute data-datatable - Activa el componente sobre un contenedor o `<table>`
 * @attribute data-page-size - Filas por página (opcional, `0` desactiva paginación; default: `10`)
 * @attribute data-searchable - Si es `"true"`, genera buscador automático (opcional)
 * @attribute data-sort - En `<th>`: `"text"`, `"number"` o `"date"` para habilitar ordenación
 * @attribute data-empty-text - Mensaje mostrado cuando no hay coincidencias (opcional)
 * @requires lang - Traducciones opcionales vía `t()` (`table_empty`, `search`, `table_search_label`, `table_showing`, `prev`, `next`)
 *
 * @returns {{ refresh: Function, destroy: Function }|null}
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
