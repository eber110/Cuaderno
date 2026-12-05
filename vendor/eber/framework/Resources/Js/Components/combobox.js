/**
 * Combobox autocompletable accesible (ARIA `role="combobox"` / `role="listbox"`)
 * con filtrado en vivo, navegación por teclado y sincronización con `<input type="hidden">`.
 *
 * @function combobox
 * @description Convierte contenedores `.fme-combobox` o `[data-combobox]` en selectores buscables con soporte completo de teclado, ARIA y estilos mockup en `:where(.fme-combobox*)`.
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
 * @css .fme-combobox-item - Opción individual (`role="option"`, estado `.is-active` y `.selected`)
 * @css .fme-combobox-empty - Mensaje cuando no hay coincidencias
 * @attribute data-combobox - Activa el componente en el contenedor
 * @attribute data-name - Nombre del `<input type="hidden">` sincronizado con el valor seleccionado (opcional)
 * @attribute data-value - Valor de cada opción dentro de la lista
 * @attribute data-empty-text - Texto mostrado cuando no hay coincidencias (opcional)
 * @requires lang - Traducción opcional de `no_results` vía `t()`
 *
 * @returns {{ refresh: Function, destroy: Function }|null}
 */

const _cbInstances = new Set();
let _cbUidCounter = 0;
let _cbActiveController = null;

function _cbTranslate(key, fallback) {
  if (typeof t === 'function') {
    const val = t(key, {}, fallback);
    return val === key ? fallback : val;
  }
  if (typeof window !== 'undefined' && typeof window.t === 'function') {
    const val = window.t(key, {}, fallback);
    return val === key ? fallback : val;
  }
  return fallback;
}

export function combobox() {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }

  function initCombobox(root) {
    if (!root || root.dataset.comboboxInitialized === 'true') return;
    const input = root.querySelector('.fme-combobox-input, input[type="text"], input:not([type="hidden"])');
    const list = root.querySelector('.fme-combobox-list, [data-combobox-list], ul');
    if (!input || !list) return;

    root.dataset.comboboxInitialized = 'true';

    _cbUidCounter += 1;
    const listId = list.id || `fme-cb-list-${_cbUidCounter}`;
    list.id = listId;
    list.classList.add('fme-combobox-list', 'hidden');
    list.setAttribute('role', 'listbox');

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

    const emptyText = root.getAttribute('data-empty-text') || _cbTranslate('no_results', 'Sin coincidencias');
    const emptyEl = document.createElement('li');
    emptyEl.className = 'fme-combobox-empty hidden';
    emptyEl.textContent = emptyText;

    let items = [];
    let itemSeq = 0;
    let activeIndex = -1;
    let isOpen = false;

    function getDirectOptionElements() {
      const collected = [];
      if (typeof list.querySelectorAll === 'function') {
        try {
          const scoped = list.querySelectorAll(':scope > [data-value], :scope > li');
          for (let i = 0; i < scoped.length; i++) {
            const el = scoped[i];
            if (!el.classList.contains('fme-combobox-empty')) {
              collected.push(el);
            }
          }
          return collected;
        } catch (_) {
          // Fallback cuando :scope no está soportado en un mock
        }
      }

      const children = list.children || [];
      for (let i = 0; i < children.length; i++) {
        const child = children[i];
        if (child.classList?.contains('fme-combobox-empty')) continue;
        if (child.tagName === 'LI' || child.hasAttribute?.('data-value')) {
          collected.push(child);
        }
      }
      return collected;
    }

    function prepareItems() {
      items = getDirectOptionElements();
      for (let i = 0; i < items.length; i++) {
        const item = items[i];
        if (item.dataset?.cbOptionPrepared === 'true') continue;
        if (item.dataset) {
          item.dataset.cbOptionPrepared = 'true';
        }
        if (!item.id) {
          itemSeq += 1;
          item.id = `${listId}-opt-${itemSeq}`;
        }
        item.classList.add('fme-combobox-item');
        item.setAttribute('role', 'option');
        item.setAttribute('aria-selected', item.classList.contains('selected') ? 'true' : 'false');
      }

      if (emptyEl.parentNode !== list || list.lastElementChild !== emptyEl) {
        list.appendChild(emptyEl);
      }
    }

    function getVisibleItems() {
      return items.filter((item) => !item.classList.contains('hidden'));
    }

    function setActive(index, shouldScroll = true) {
      const visible = getVisibleItems();
      for (let i = 0; i < items.length; i++) {
        items[i].classList.remove('is-active');
      }

      if (index >= 0 && index < visible.length) {
        activeIndex = index;
        const target = visible[index];
        target.classList.add('is-active');
        input.setAttribute('aria-activedescendant', target.id);
        if (shouldScroll && typeof target.scrollIntoView === 'function') {
          target.scrollIntoView({ block: 'nearest' });
        }
      } else {
        activeIndex = -1;
        input.removeAttribute('aria-activedescendant');
      }
    }

    function openList() {
      if (isOpen) return;
      isOpen = true;
      list.classList.remove('hidden');
      input.setAttribute('aria-expanded', 'true');
    }

    function closeList() {
      if (!isOpen) return;
      isOpen = false;
      list.classList.add('hidden');
      input.setAttribute('aria-expanded', 'false');
      setActive(-1, false);
    }

    function filterItems() {
      prepareItems();
      const q = String(input.value || '').trim().toLocaleLowerCase();
      let matches = 0;

      for (let i = 0; i < items.length; i++) {
        const item = items[i];
        const text = (item.textContent || '').toLocaleLowerCase();
        const val = (item.getAttribute('data-value') || '').toLocaleLowerCase();
        const hit = !q || text.includes(q) || val.includes(q);
        item.classList.toggle('hidden', !hit);
        if (hit) matches += 1;
      }

      emptyEl.classList.toggle('hidden', matches > 0);
      setActive(matches > 0 ? 0 : -1, false);
    }

    function selectItem(item) {
      if (!item) return;
      const val = item.getAttribute('data-value') ?? item.textContent.trim();
      const label = item.textContent.trim();

      for (let i = 0; i < items.length; i++) {
        const opt = items[i];
        opt.classList.remove('selected');
        opt.setAttribute('aria-selected', 'false');
      }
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

    const onInputFocus = () => {
      filterItems();
      openList();
    };

    const onInputChange = () => {
      if (hiddenInput) hiddenInput.value = '';
      filterItems();
      openList();
    };

    const onInputKeyDown = (e) => {
      const visible = getVisibleItems();
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (!isOpen) {
          filterItems();
          openList();
        } else if (visible.length > 0) {
          const next = activeIndex + 1 >= visible.length ? 0 : activeIndex + 1;
          setActive(next, true);
        }
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (!isOpen) {
          filterItems();
          openList();
        } else if (visible.length > 0) {
          const prev = activeIndex - 1 < 0 ? visible.length - 1 : activeIndex - 1;
          setActive(prev, true);
        }
      } else if (e.key === 'Enter' && isOpen && activeIndex >= 0 && visible[activeIndex]) {
        e.preventDefault();
        selectItem(visible[activeIndex]);
      } else if (e.key === 'Escape' || e.key === 'Tab') {
        closeList();
      }
    };

    const onRootFocusOut = (e) => {
      if (!e.relatedTarget || !root.contains(e.relatedTarget)) {
        closeList();
      }
    };

    const onListMouseDown = (e) => {
      const target = e.target;
      const item = target && typeof target.closest === 'function'
        ? target.closest('[role="option"]')
        : null;
      if (!item || item.classList.contains('fme-combobox-empty')) return;
      e.preventDefault();
      selectItem(item);
    };

    const onListMouseOver = (e) => {
      const target = e.target;
      const item = target && typeof target.closest === 'function'
        ? target.closest('[role="option"]')
        : null;
      if (!item || item.classList.contains('hidden')) return;
      const visible = getVisibleItems();
      const idx = visible.indexOf(item);
      if (idx !== -1 && idx !== activeIndex) {
        setActive(idx, false);
      }
    };

    input.addEventListener('focus', onInputFocus);
    input.addEventListener('input', onInputChange);
    input.addEventListener('keydown', onInputKeyDown);
    root.addEventListener('focusout', onRootFocusOut);
    list.addEventListener('mousedown', onListMouseDown);
    list.addEventListener('mouseover', onListMouseOver);

    prepareItems();

    // Sincronizar valor preseleccionado
    const initial = items.find((i) => i.classList.contains('selected'));
    if (initial) {
      input.value = initial.textContent.trim();
      if (hiddenInput) {
        hiddenInput.value = initial.getAttribute('data-value') ?? initial.textContent.trim();
      }
    }

    const instance = {
      root,
      close: closeList,
      destroy: () => {
        closeList();
        input.removeEventListener('focus', onInputFocus);
        input.removeEventListener('input', onInputChange);
        input.removeEventListener('keydown', onInputKeyDown);
        root.removeEventListener('focusout', onRootFocusOut);
        list.removeEventListener('mousedown', onListMouseDown);
        list.removeEventListener('mouseover', onListMouseOver);
        delete root.dataset.comboboxInitialized;
        _cbInstances.delete(instance);
      }
    };

    _cbInstances.add(instance);
  }

  function scanAndInit() {
    document.querySelectorAll('.fme-combobox, [data-combobox]').forEach(initCombobox);
  }

  scanAndInit();

  if (window.__fmeComboboxBound) {
    return _cbActiveController;
  }
  window.__fmeComboboxBound = true;

  const onDocumentClick = (e) => {
    const target = e.target;
    _cbInstances.forEach((inst) => {
      if (inst.root && inst.root.isConnected === false) {
        inst.destroy();
        return;
      }
      if (inst.root && (!target || !inst.root.contains(target))) {
        inst.close();
      }
    });
  };

  document.addEventListener('click', onDocumentClick);
  document.addEventListener('contentUpdated', scanAndInit);
  document.addEventListener('remoteContentUpdated', scanAndInit);

  const destroy = () => {
    document.removeEventListener('click', onDocumentClick);
    document.removeEventListener('contentUpdated', scanAndInit);
    document.removeEventListener('remoteContentUpdated', scanAndInit);
    delete window.__fmeComboboxBound;
    for (const inst of [..._cbInstances]) {
      inst.destroy();
    }
    if (_cbActiveController === controller) {
      _cbActiveController = null;
    }
  };

  const controller = {
    refresh: scanAndInit,
    destroy
  };

  _cbActiveController = controller;
  return controller;
}
