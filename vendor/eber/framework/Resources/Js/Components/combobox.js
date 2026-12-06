/**
 * @function combobox
 * @description Selector autocompletable accesible (`role="combobox"`, `role="listbox"`, `aria-activedescendant`) que transforma contenedores `.fme-combobox` o `[data-combobox]` en inputs buscables con filtrado en tiempo real por etiqueta y `data-value`, navegación completa por teclado (`ArrowUp`/`ArrowDown`/`Enter`/`Escape`/`Tab`) y sincronización con `<input type="hidden">`.
 *
 * Cuando el usuario escribe en el campo, filtra al instante las opciones directas, borra el valor oculto previo hasta confirmar una nueva selección y muestra `.fme-combobox-empty` si no hay coincidencias. Mantiene exclusividad automática: al hacer clic fuera o perder el foco hacia otro elemento (`focusout` / `Tab`), cierra la lista desplegable.
 *
 * Sus estilos base en `Resources/Css/moduleJsStyle.css` usan `:where(.fme-combobox*)` con especificidad `(0,0,0)` y consumen `--body` para adaptarse al tema claro/oscuro y permitir cualquier personalización JIT sin `!important`.
 *
 * @note Si una opción `<li data-value="...">` ya tiene la clase `.selected` en el HTML inicial, el combobox pre-llena automáticamente tanto el `<input>` visible como el `<input type="hidden">` al inicializar.
 * @note Al escribir en el input de búsqueda, el `<input type="hidden">` se limpia a `""` para evitar enviar un ID obsoleto si el usuario editó el texto sin confirmar una opción válida.
 * @note Escucha `contentUpdated` y `remoteContentUpdated` para inicializar automáticamente comboboxes inyectados vía AJAX.
 *
 * @attribute data-combobox - (Requerido si no usas `.fme-combobox`) Marca el contenedor raíz del selector autocompletable.
 * @attribute data-combobox-list - (Opcional) Marca manualmente el contenedor de opciones si no usas `.fme-combobox-list` ni `<ul>`.
 * @attribute data-name="campo" - (Opcional) Crea y sincroniza automáticamente un `<input type="hidden" name="campo">` si no existe uno ya en el contenedor.
 * @attribute data-value="valor" - (Recomendado en cada opción) Valor interno enviado en el formulario y en `event.detail.value`; si se omite, usa el `textContent` de la opción.
 * @attribute data-empty-text="Texto" - (Opcional, defecto: `t('no_results')`) Mensaje mostrado dentro de `.fme-combobox-empty` cuando el filtro no encuentra opciones.
 * @attribute data-combobox-initialized="true" - (Automático, generado en runtime) Evita doble inicialización del mismo contenedor.
 *
 * @css .fme-combobox - Contenedor principal con `position: relative` para posicionar la lista desplegable.
 * @css .fme-combobox-input - Campo `<input type="text">` de búsqueda/selección (si se omite la clase, toma el primer `<input>` no hidden).
 * @css .fme-combobox-list - Lista desplegable posicionada debajo del input (`max-height: 220px`, `role="listbox"`).
 * @css .fme-combobox-item - Clase asignada automáticamente a cada opción hija (`role="option"`).
 * @css .fme-combobox-item.is-active - Opción resaltada actualmente durante la navegación por teclado o hover.
 * @css .fme-combobox-item.selected - Opción confirmada/preseleccionada en el formulario (destacada con `font-weight: 600`).
 * @css .fme-combobox-empty - Fila informativa mostrada cuando la búsqueda no coincide con ninguna opción.
 *
 * @cssvar --body - (Defecto: #ffffff) Color de fondo base de la lista desplegable `.fme-combobox-list`.
 *
 * @method combobox() - Escanea el DOM, enlaza los eventos globales de exclusividad y retorna `{ refresh, destroy }`.
 * @method controller.refresh() - Re-escanea el DOM para inicializar comboboxes recién agregados dinámicamente.
 * @method controller.destroy() - Cierra todas las listas, destruye todas las instancias activas y remueve listeners globales.
 *
 * @event combobox:select - [emite] Disparado sobre el contenedor `.fme-combobox` al elegir una opción; `event.detail` contiene `{ value, label }`.
 * @event contentUpdated - [escucha] Ejecuta `scanAndInit()` cuando se inyecta HTML nuevo en el documento.
 * @event remoteContentUpdated - [escucha] Ejecuta `scanAndInit()` tras actualizar contenido con `remoteContent`.
 *
 * @requires lang - Traducción opcional de `no_results` vía `t()`.
 *
 * @example
 * <!-- Combobox completo con 6 opciones reales, preselección y campo oculto -->
 * <!-- @desc Configura un selector buscable de países con valor inicial seleccionado y mensaje personalizado sin resultados. -->
 * <div class="fme-combobox w100" data-combobox data-name="country_code" data-empty-text="No encontramos ese país">
 *   <input type="text" class="fme-combobox-input w100 p10 br8 border1" placeholder="Buscar país o código...">
 *   <ul class="fme-combobox-list hidden">
 *     <li data-value="cl" class="selected">Chile</li>
 *     <li data-value="ar">Argentina</li>
 *     <li data-value="mx">México</li>
 *     <li data-value="co">Colombia</li>
 *     <li data-value="pe">Perú</li>
 *     <li data-value="es">España</li>
 *   </ul>
 * </div>
 *
 * @example
 * <!-- Múltiples comboboxes en un mismo formulario (exclusividad automática) -->
 * <!-- @desc Al abrir o tabular hacia el segundo combobox, el primero se cierra automáticamente gracias a focusout y delegación global. -->
 * <form class="grid col-2 gap15">
 *   <div class="fme-combobox" data-name="departamento">
 *     <input type="text" class="fme-combobox-input w100 p10 br8" placeholder="Departamento...">
 *     <ul class="fme-combobox-list hidden">
 *       <li data-value="eng">Ingeniería</li>
 *       <li data-value="design">Diseño UI/UX</li>
 *       <li data-value="sales">Ventas</li>
 *       <li data-value="hr">Talento Humano</li>
 *       <li data-value="ops">Operaciones</li>
 *     </ul>
 *   </div>
 *   <div class="fme-combobox" data-name="rol">
 *     <input type="text" class="fme-combobox-input w100 p10 br8" placeholder="Rol asignado...">
 *     <ul class="fme-combobox-list hidden">
 *       <li data-value="admin">Administrador</li>
 *       <li data-value="editor">Editor</li>
 *       <li data-value="viewer">Lectura</li>
 *       <li data-value="support">Soporte</li>
 *       <li data-value="audit">Auditor</li>
 *     </ul>
 *   </div>
 * </form>
 *
 * @example
 * // Escuchar el evento combobox:select y refrescar opciones cargadas por API
 * // @desc Reacciona cuando el usuario selecciona una opción e inicializa comboboxes añadidos dinámicamente.
 * const cbCtrl = combobox();
 * document.querySelector('[data-name="country_code"]')?.addEventListener('combobox:select', (e) => {
 *   console.log('Seleccionado:', e.detail.value, 'Etiqueta:', e.detail.label);
 * });
 * // Tras insertar un nuevo combobox por AJAX:
 * // cbCtrl?.refresh();
 *
 * @returns {{ refresh: Function, destroy: Function }|null} Controlador singleton o `null` fuera del navegador.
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
