/**
 * Tabla interactiva vanilla con ordenación por columna, búsqueda en tiempo real y paginación cliente.
 *
 * @function dataTable
 * @description Mejora tablas HTML marcadas con `.fme-datatable` o `[data-datatable]` sin dependencias externas.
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
 * @css .fme-datatable-pagination - Controles de paginación (generados)
 * @attribute data-datatable - Activa el componente sobre un contenedor o `<table>`
 * @attribute data-page-size - Filas por página (opcional, `0` desactiva paginación; default: `10`)
 * @attribute data-searchable - Si es `"true"`, genera buscador automático (opcional)
 * @attribute data-sort - En `<th>`: `"text"`, `"number"` o `"date"` para habilitar ordenación
 * @attribute data-empty-text - Mensaje mostrado cuando no hay coincidencias (opcional)
 *
 * @returns {void}
 */
export function dataTable() {
  if (typeof document === 'undefined') return;

  function parseCellValue(cell, type) {
    if (!cell) return '';
    const raw = (cell.getAttribute('data-sort-value') ?? cell.textContent ?? '').trim();
    if (type === 'number') {
      const cleaned = raw.replace(/[^0-9.-]/g, '');
      const num = parseFloat(cleaned);
      return Number.isFinite(num) ? num : 0;
    }
    if (type === 'date') {
      const ts = Date.parse(raw);
      return Number.isFinite(ts) ? ts : 0;
    }
    return raw.toLocaleLowerCase();
  }

  function enhanceContainer(container) {
    if (container.dataset.datatableInitialized === 'true') return;
    const table = container.tagName === 'TABLE' ? container : container.querySelector('table');
    if (!table || !table.tBodies || !table.tBodies[0]) return;

    container.dataset.datatableInitialized = 'true';

    const tbody = table.tBodies[0];
    const allRows = Array.from(tbody.querySelectorAll('tr'));
    const headers = Array.from(table.querySelectorAll('thead th'));
    const rawPageSize = parseInt(container.getAttribute('data-page-size') || table.getAttribute('data-page-size') || '10', 10);
    const pageSize = Number.isFinite(rawPageSize) && rawPageSize >= 0 ? rawPageSize : 10;
    const emptyText = container.getAttribute('data-empty-text') || 'Sin resultados para mostrar.';

    const state = {
      query: '',
      sortCol: -1,
      sortDir: 'asc',
      page: 1,
    };

    // Buscar input externo o generar barra de búsqueda si data-searchable="true"
    let searchInput = container.querySelector('[data-table-search]');
    if (!searchInput && container.id) {
      searchInput = document.querySelector(`[data-table-search][data-table-target="#${container.id}"]`);
    }
    if (!searchInput && container.getAttribute('data-searchable') === 'true') {
      const toolbar = document.createElement('div');
      toolbar.className = 'fme-datatable-toolbar flex row-direction between-center gap10 mb10';
      searchInput = document.createElement('input');
      searchInput.type = 'search';
      searchInput.className = 'fme-datatable-search';
      searchInput.placeholder = 'Buscar...';
      searchInput.setAttribute('aria-label', 'Buscar en tabla');
      searchInput.style.cssText = 'padding:8px 12px;border-radius:8px;border:1px solid rgba(128,128,128,0.3);background:var(--body, #fff);color:inherit;max-width:280px;width:100%;';
      toolbar.appendChild(searchInput);
      table.parentNode.insertBefore(toolbar, table);
    }

    // Fila de estado vacío
    const emptyRow = document.createElement('tr');
    emptyRow.className = 'fme-datatable-empty hidden';
    const emptyCell = document.createElement('td');
    emptyCell.colSpan = Math.max(1, headers.length);
    emptyCell.textContent = emptyText;
    emptyCell.style.cssText = 'text-align:center;padding:20px;opacity:0.75;';
    emptyRow.appendChild(emptyCell);

    // Contenedor de paginación
    let paginationEl = null;
    if (pageSize > 0) {
      paginationEl = document.createElement('div');
      paginationEl.className = 'fme-datatable-pagination flex row-direction between-center gap10 mt10';
      paginationEl.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:12px;font-size:0.875rem;';
      table.insertAdjacentElement('afterend', paginationEl);
    }

    function render() {
      let filtered = allRows.filter((row) => {
        if (!state.query) return true;
        return row.textContent.toLocaleLowerCase().includes(state.query);
      });

      if (state.sortCol >= 0 && headers[state.sortCol]) {
        const type = headers[state.sortCol].getAttribute('data-sort') || 'text';
        const dir = state.sortDir === 'desc' ? -1 : 1;
        filtered = filtered.slice().sort((a, b) => {
          const va = parseCellValue(a.cells[state.sortCol], type);
          const vb = parseCellValue(b.cells[state.sortCol], type);
          if (va < vb) return -1 * dir;
          if (va > vb) return 1 * dir;
          return 0;
        });
      }

      const total = filtered.length;
      const totalPages = pageSize > 0 ? Math.max(1, Math.ceil(total / pageSize)) : 1;
      if (state.page > totalPages) state.page = totalPages;
      if (state.page < 1) state.page = 1;

      const start = pageSize > 0 ? (state.page - 1) * pageSize : 0;
      const visibleSlice = pageSize > 0 ? filtered.slice(start, start + pageSize) : filtered;
      const visibleSet = new Set(visibleSlice);

      // Reordenar nodos según filtered y aplicar visibilidad
      filtered.forEach((row) => tbody.appendChild(row));
      allRows.forEach((row) => {
        if (visibleSet.has(row)) {
          row.style.display = '';
        } else {
          row.style.display = 'none';
        }
      });

      if (total === 0) {
        emptyRow.classList.remove('hidden');
        emptyRow.style.display = '';
        tbody.appendChild(emptyRow);
      } else {
        emptyRow.classList.add('hidden');
        emptyRow.style.display = 'none';
      }

      if (paginationEl) {
        paginationEl.innerHTML = '';
        const info = document.createElement('span');
        const from = total === 0 ? 0 : start + 1;
        const to = Math.min(start + visibleSlice.length, total);
        info.textContent = `Mostrando ${from}-${to} de ${total}`;

        const nav = document.createElement('div');
        nav.style.cssText = 'display:flex;align-items:center;gap:6px;';

        const prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.textContent = 'Anterior';
        prevBtn.disabled = state.page <= 1;
        prevBtn.style.cssText = 'padding:5px 10px;border-radius:6px;border:1px solid rgba(128,128,128,0.3);background:transparent;color:inherit;cursor:pointer;';
        prevBtn.addEventListener('click', () => {
          if (state.page > 1) {
            state.page -= 1;
            render();
          }
        });

        const pageLabel = document.createElement('span');
        pageLabel.textContent = `${state.page} / ${totalPages}`;
        pageLabel.style.cssText = 'padding:0 6px;font-weight:600;';

        const nextBtn = document.createElement('button');
        nextBtn.type = 'button';
        nextBtn.textContent = 'Siguiente';
        nextBtn.disabled = state.page >= totalPages;
        nextBtn.style.cssText = 'padding:5px 10px;border-radius:6px;border:1px solid rgba(128,128,128,0.3);background:transparent;color:inherit;cursor:pointer;';
        nextBtn.addEventListener('click', () => {
          if (state.page < totalPages) {
            state.page += 1;
            render();
          }
        });

        nav.appendChild(prevBtn);
        nav.appendChild(pageLabel);
        nav.appendChild(nextBtn);
        paginationEl.appendChild(info);
        paginationEl.appendChild(nav);
      }
    }

    // Configurar ordenación en encabezados
    headers.forEach((th, index) => {
      if (!th.hasAttribute('data-sort') && !th.hasAttribute('data-sortable')) return;
      th.style.cursor = 'pointer';
      th.tabIndex = 0;
      th.setAttribute('aria-sort', 'none');

      const toggleSort = () => {
        if (state.sortCol === index) {
          state.sortDir = state.sortDir === 'asc' ? 'desc' : 'asc';
        } else {
          state.sortCol = index;
          state.sortDir = 'asc';
        }
        headers.forEach((h, idx) => {
          if (h.hasAttribute('data-sort') || h.hasAttribute('data-sortable')) {
            h.setAttribute('aria-sort', idx === index ? (state.sortDir === 'asc' ? 'ascending' : 'descending') : 'none');
          }
        });
        state.page = 1;
        render();
      };

      th.addEventListener('click', toggleSort);
      th.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          toggleSort();
        }
      });
    });

    if (searchInput) {
      searchInput.addEventListener('input', () => {
        state.query = String(searchInput.value || '').trim().toLocaleLowerCase();
        state.page = 1;
        render();
      });
    }

    render();
  }

  function scanAndInit() {
    document.querySelectorAll('.fme-datatable, [data-datatable]').forEach(enhanceContainer);
  }

  scanAndInit();

  if (!window.__fmeDataTableBound) {
    window.__fmeDataTableBound = true;
    document.addEventListener('contentUpdated', scanAndInit);
  }
}
