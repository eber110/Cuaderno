/**
 * Combobox autocompletable accesible (ARIA `role="combobox"` / `role="listbox"`)
 * con filtrado en vivo, navegación por teclado y sincronización con `<input type="hidden">`.
 *
 * @function combobox
 * @description Convierte contenedores `.fme-combobox` o `[data-combobox]` en selectores buscables con soporte completo de teclado y ARIA.
 *
 * @example
 * // HTML - Combobox con lista declarativa y campo oculto sincronizado
 * <div class="fme-combobox" data-combobox data-name="country">
 *   <input type="text" class="fme-combobox-input" placeholder="Buscar país...">
 *   <ul class="fme-combobox-list hidden">
 *     <li data-value="cl">Chile</li>
 *     <li data-value="ar">Argentina</li>
 *     <li data-value="es">España</li>
 *   </ul>
 * </div>
 *
 * @css .fme-combobox - Contenedor principal del combobox
 * @css .fme-combobox-input - Input de texto de búsqueda/selección
 * @css .fme-combobox-list - Contenedor de opciones (`role="listbox"`)
 * @attribute data-combobox - Activa el componente en el contenedor
 * @attribute data-name - Nombre del `<input type="hidden">` sincronizado con el valor seleccionado (opcional)
 * @attribute data-value - Valor de cada opción dentro de la lista
 * @attribute data-empty-text - Texto mostrado cuando no hay coincidencias (opcional)
 *
 * @returns {void}
 */
export function combobox() {
  if (typeof document === 'undefined') return;

  function initCombobox(root) {
    if (root.dataset.comboboxInitialized === 'true') return;
    const input = root.querySelector('.fme-combobox-input, input[type="text"], input:not([type="hidden"])');
    const list = root.querySelector('.fme-combobox-list, [data-combobox-list], ul');
    if (!input || !list) return;

    root.dataset.comboboxInitialized = 'true';
    root.style.position = root.style.position || 'relative';

    const listId = list.id || ('fme-cb-list-' + Math.random().toString(36).slice(2, 8));
    list.id = listId;
    list.setAttribute('role', 'listbox');
    list.classList.add('hidden');
    list.style.cssText = (list.style.cssText ? list.style.cssText + ';' : '') +
      'position:absolute;left:0;right:0;top:100%;z-index:1000;max-height:220px;overflow-y:auto;margin:4px 0 0 0;padding:4px;list-style:none;border-radius:10px;border:1px solid rgba(128,128,128,0.28);background:var(--body, #ffffff);box-shadow:0 10px 25px rgba(0,0,0,0.14);';

    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', listId);
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('autocomplete', 'off');

    const dataName = root.getAttribute('data-name');
    let hiddenInput = root.querySelector('input[type="hidden"]');
    if (dataName && !hiddenInput) {
      hiddenInput = document.createElement('input');
      hiddenInput.type = 'hidden';
      hiddenInput.name = dataName;
      root.appendChild(hiddenInput);
    }

    const items = Array.from(list.querySelectorAll('[data-value], li'));
    items.forEach((item, idx) => {
      if (!item.id) item.id = listId + '-opt-' + idx;
      item.setAttribute('role', 'option');
      item.setAttribute('aria-selected', item.classList.contains('selected') ? 'true' : 'false');
      item.style.padding = item.style.padding || '8px 10px';
      item.style.borderRadius = item.style.borderRadius || '6px';
      item.style.cursor = 'pointer';
    });

    const emptyText = root.getAttribute('data-empty-text') || 'Sin coincidencias';
    const emptyEl = document.createElement('li');
    emptyEl.className = 'fme-combobox-empty hidden';
    emptyEl.textContent = emptyText;
    emptyEl.style.cssText = 'padding:8px 10px;opacity:0.7;pointer-events:none;';
    list.appendChild(emptyEl);

    let activeIndex = -1;
    let isOpen = false;

    function getVisibleItems() {
      return items.filter((item) => !item.classList.contains('hidden'));
    }

    function setActive(index) {
      const visible = getVisibleItems();
      items.forEach((item) => {
        item.classList.remove('is-active');
        item.style.background = '';
      });
      if (index >= 0 && index < visible.length) {
        activeIndex = index;
        const target = visible[index];
        target.classList.add('is-active');
        target.style.background = 'rgba(128,128,128,0.16)';
        input.setAttribute('aria-activedescendant', target.id);
        target.scrollIntoView({ block: 'nearest' });
      } else {
        activeIndex = -1;
        input.removeAttribute('aria-activedescendant');
      }
    }

    function openList() {
      if (isOpen) return;
      isOpen = true;
      list.classList.remove('hidden');
      list.style.display = 'block';
      input.setAttribute('aria-expanded', 'true');
    }

    function closeList() {
      if (!isOpen) return;
      isOpen = false;
      list.classList.add('hidden');
      list.style.display = 'none';
      input.setAttribute('aria-expanded', 'false');
      setActive(-1);
    }

    function filterItems() {
      const q = String(input.value || '').trim().toLocaleLowerCase();
      let matches = 0;
      items.forEach((item) => {
        const text = (item.textContent || '').toLocaleLowerCase();
        const val = (item.getAttribute('data-value') || '').toLocaleLowerCase();
        const hit = !q || text.includes(q) || val.includes(q);
        if (hit) {
          item.classList.remove('hidden');
          item.style.display = '';
          matches++;
        } else {
          item.classList.add('hidden');
          item.style.display = 'none';
        }
      });

      if (matches === 0) {
        emptyEl.classList.remove('hidden');
        emptyEl.style.display = '';
      } else {
        emptyEl.classList.add('hidden');
        emptyEl.style.display = 'none';
      }
      setActive(matches > 0 ? 0 : -1);
    }

    function selectItem(item) {
      if (!item) return;
      const val = item.getAttribute('data-value') ?? item.textContent.trim();
      const label = item.textContent.trim();

      items.forEach((opt) => {
        opt.classList.remove('selected');
        opt.setAttribute('aria-selected', 'false');
      });
      item.classList.add('selected');
      item.setAttribute('aria-selected', 'true');

      input.value = label;
      if (hiddenInput) {
        hiddenInput.value = val;
        hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
      }
      root.dispatchEvent(new CustomEvent('combobox:select', {
        bubbles: true,
        detail: { value: val, label }
      }));
      closeList();
    }

    input.addEventListener('focus', () => {
      filterItems();
      openList();
    });

    input.addEventListener('input', () => {
      if (hiddenInput) hiddenInput.value = '';
      filterItems();
      openList();
    });

    input.addEventListener('keydown', (e) => {
      const visible = getVisibleItems();
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        openList();
        const next = activeIndex + 1 >= visible.length ? 0 : activeIndex + 1;
        setActive(next);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        openList();
        const prev = activeIndex - 1 < 0 ? visible.length - 1 : activeIndex - 1;
        setActive(prev);
      } else if (e.key === 'Enter' && isOpen && activeIndex >= 0 && visible[activeIndex]) {
        e.preventDefault();
        selectItem(visible[activeIndex]);
      } else if (e.key === 'Escape') {
        closeList();
      }
    });

    list.addEventListener('mousedown', (e) => {
      const item = e.target.closest('[role="option"]');
      if (!item) return;
      e.preventDefault();
      selectItem(item);
    });

    document.addEventListener('click', (e) => {
      if (!root.contains(e.target)) {
        closeList();
      }
    });

    // Sincronizar valor preseleccionado
    const initial = items.find((i) => i.classList.contains('selected'));
    if (initial) {
      input.value = initial.textContent.trim();
      if (hiddenInput) hiddenInput.value = initial.getAttribute('data-value') ?? initial.textContent.trim();
    }
  }

  function scanAndInit() {
    document.querySelectorAll('.fme-combobox, [data-combobox]').forEach(initCombobox);
  }

  scanAndInit();

  if (!window.__fmeComboboxBound) {
    window.__fmeComboboxBound = true;
    document.addEventListener('contentUpdated', scanAndInit);
  }
}
