/**
 * Selector desplegable accesible con búsqueda en tiempo real, teclado, FloatingScroll y adaptación Bottom-Sheet.
 *
 * @function dropdown
 * @description Convierte bloques `.dropdown-select` en selectores enriquecidos con sincronización
 *              automática hacia `<input type="hidden">`, filtrado instantáneo mediante `.dropdown-search`,
 *              navegación completa por teclado (`ArrowUp`/`ArrowDown`/`Enter`/`Escape`), exclusividad
 *              automática entre múltiples dropdowns/pickers, cierre por pérdida de enfoque (`focusin`),
 *              soporte de iconos dentro de `.dropdown-selected` preservados sin destruir nodos hijos y
 *              posicionamiento inteligente en `document.body` (o hoja inferior táctil en móviles).
 *
 * @note Las opciones pueden marcarse inicialmente con `.selected` y se puede incluir un `<input class="dropdown-search">`
 *       dentro de `.dropdown-options` para activar el buscador instantáneo automático.
 * @note Si se define `data-name`, se creará un `<input type="hidden" name="...">` automáticamente salvo que
 *       ya exista uno dentro de `.dropdown-select`. El atributo `required` o `data-required="true"` añade
 *       `data-ui-required="true"` al campo oculto para validación personalizada.
 *
 * @example
 * // @title Dropdown con buscador interno, 6 opciones e iconos preservados
 * // @desc Selector de país con campo de filtrado `.dropdown-search`, mensaje vacío personalizado y valor inicial.
 * <div class="dropdown-select animated"
 *      data-name="pais"
 *      data-max-height="240"
 *      data-required="true"
 *      data-empty-text="No se encontró ningún país">
 *   <div class="dropdown-selected">Selecciona tu país</div>
 *   <div class="dropdown-options">
 *     <input type="text" class="dropdown-search" placeholder="Buscar país...">
 *     <div class="dropdown-option" data-value="ar">Argentina</div>
 *     <div class="dropdown-option" data-value="cl">Chile</div>
 *     <div class="dropdown-option" data-value="co">Colombia</div>
 *     <div class="dropdown-option selected" data-value="es">España</div>
 *     <div class="dropdown-option" data-value="mx">México</div>
 *     <div class="dropdown-option" data-value="pe">Perú</div>
 *   </div>
 * </div>
 *
 * @example
 * // @title Múltiples selectores con exclusividad y clases ui-trigger / ui-surface
 * // @desc Al abrir un segundo selector se cierra automáticamente el anterior; admite escucha del evento `dropdownChange`.
 * <div class="grid-2 gap15">
 *   <div id="ddRol" class="dropdown-select" data-name="rol" ui-trigger="br8 p10" ui-surface="shadow-lg">
 *     <div class="dropdown-selected">Rol del usuario</div>
 *     <div class="dropdown-options">
 *       <div class="dropdown-option" data-value="admin">Administrador</div>
 *       <div class="dropdown-option" data-value="editor">Editor</div>
 *       <div class="dropdown-option" data-value="viewer">Lector</div>
 *     </div>
 *   </div>
 *   <div id="ddPlan" class="dropdown-select" data-name="plan" required>
 *     <div class="dropdown-selected">Plan contratado</div>
 *     <div class="dropdown-options">
 *       <div class="dropdown-option" data-value="free">Gratuito</div>
 *       <div class="dropdown-option" data-value="pro">Profesional</div>
 *       <div class="dropdown-option" data-value="ent">Empresarial</div>
 *     </div>
 *   </div>
 * </div>
 *
 * @example
 * // @title Registro en jsConfig.json y escucha del evento dropdownChange
 * // @desc Configura el módulo en `functions.defer` y reacciona en JS ante cambios o cierres manuales.
 * // En jsConfig.json -> functions.defer:
 * // "dropdown": []
 *
 * import { dropdown } from './Components/dropdown.js';
 * const ddCtrl = dropdown();
 * document.getElementById('ddRol')?.addEventListener('dropdownChange', (ev) => {
 *   console.log('Seleccionado:', ev.detail.value, ev.detail.label);
 * });
 *
 * @css .dropdown-select - Contenedor raíz del selector personalizado
 * @css .dropdown-selected - Caja disparadora visible que muestra la etiqueta elegida y `.dropdown-chevron`
 * @css .dropdown-selected-label - Elemento `<span>` interno creado para preservar iconos y actualizar solo el texto
 * @css .dropdown-chevron - Contenedor del icono flecha inyectado automáticamente al final del disparador
 * @css .is-placeholder - Estado asignado a `.dropdown-selected` cuando no existe valor seleccionado
 * @css .dropdown-options - Panel flotante desplegable (movido a `document.body` mientras está abierto)
 * @css .dropdown-search - Input de filtrado opcional colocado dentro de `.dropdown-options`
 * @css .dropdown-option - Cada opción seleccionable con atributo `data-value`
 * @css .selected - Marca la opción actualmente seleccionada
 * @css .is-filtered-out - Oculta opciones que no coinciden con la búsqueda activa
 * @css .is-focused - Resalta la opción recorrida activamente mediante flechas de teclado
 * @css .dropdown-empty - Mensaje inyectado dinámicamente cuando el buscador arroja 0 coincidencias
 * @css .animated - Habilita transición GSAP suave al abrir y cerrar el menú si `gsap` está disponible
 * @css .hidden - Oculta la lista desplegable cuando el selector está cerrado
 * @css .is-mobile-sheet - Clase asignada por `uiFormUtils` en vista hoja inferior táctil
 * @css .is-inline-preview - Modificador usado en renderizado incrustado dentro de Theme Studio
 *
 * @attribute data-name - Nombre del `<input type="hidden">` generado para enviar el valor en formularios (opcional)
 * @attribute data-max-height - Altura máxima en píxeles (`>= 80`) aplicada al panel de opciones (opcional)
 * @attribute data-required - Marca el input oculto con `data-ui-required="true"` cuando vale `'true'` (opcional)
 * @attribute required - Alternativa booleana estándar HTML para marcar el dropdown como obligatorio (opcional)
 * @attribute data-empty-text - Texto personalizado cuando no hay resultados en `.dropdown-search` (opcional)
 * @attribute data-value - Valor real asociado a cada `.dropdown-option` y reflejado en `.dropdown-selected`
 * @attribute ui-trigger - Clases CSS reenviadas directamente a `.dropdown-selected` (opcional)
 * @attribute ui-surface - Clases CSS reenviadas directamente al contenedor flotante `.dropdown-options` (opcional)
 * @attribute data-dropdown-initialized - Atributo interno `'true'` para evitar enlaces repetidos
 *
 * @method close(restoreFocus) - Cierra el dropdown activo; opcionalmente devuelve el foco al disparador
 * @method refresh() - Inicializa selectores `.dropdown-select` añadidos dinámicamente al DOM
 * @method destroy() - Cierra menús, cancela `requestAnimationFrame` pendientes y libera listeners globales
 *
 * @event dropdownChange - Disparado sobre `.dropdown-select` al elegir una opción (`detail: { value, label }`)
 * @event fme:floatingOpen - Notificación coordinadora para cerrar otros controles flotantes abiertos
 * @event fme:renderInlinePreview - Escuchado sobre `.dropdown-select` para vista previa incrustada
 *
 * @requires gsap - GreenSock Animation Platform (opcional cuando el contenedor usa `.animated`)
 * @requires uiFormUtils - Utilidades `window.FmeUi` para posicionamiento, tokens `--ui-*` y `FloatingScroll` (opcional)
 * @returns {{ close: Function, refresh: Function, destroy: Function }} Controlador del dropdown
 */

let _ddReducedMotionQuery = null;

function _ddGetGsap() {
  return typeof gsap !== 'undefined' ? gsap : null;
}

function _ddPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_ddReducedMotionQuery) {
    _ddReducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return _ddReducedMotionQuery.matches;
}

function _ddTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') return ui.t(key, params, fallback);
  if (typeof window !== 'undefined' && typeof window.t === 'function') return window.t(key, params, fallback);
  return fallback;
}

function _ddSetSelectedDisplay(selectedEl, label, value) {
  if (!selectedEl) return;

  // Preservar iconos existentes (ej. SVG/<i> iniciales y .dropdown-chevron)
  let labelSpan = selectedEl.querySelector('.dropdown-selected-label');
  if (!labelSpan) {
    const chev = selectedEl.querySelector('.dropdown-chevron');
    Array.from(selectedEl.childNodes).forEach((node) => {
      if (node.nodeType === 3) {
        node.remove();
      }
    });
    labelSpan = document.createElement('span');
    labelSpan.className = 'dropdown-selected-label';
    if (chev && chev.parentNode === selectedEl) {
      selectedEl.insertBefore(labelSpan, chev);
    } else {
      selectedEl.appendChild(labelSpan);
    }
  }

  labelSpan.textContent = label;
  selectedEl.dataset.value = value;
  selectedEl.classList.toggle('is-placeholder', !value);
}

export function dropdown() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { close: () => {}, refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeDropdownBound && window.__fmeDropdownController) {
    window.__fmeDropdownController.refresh();
    return window.__fmeDropdownController;
  }

  const ui = window.FmeUi || null;

  let activeDropdown = null;
  let activeSelectedEl = null;
  let activeOptionsEl = null;
  let activeBackdrop = null;
  let activeOriginalParent = null;
  let activePlaceholderNode = null;
  let repositionRaf = null;
  let searchFocusTimer = null;

  function initDropdownElements() {
    document.querySelectorAll('.dropdown-select:not([data-dropdown-initialized])').forEach((el) => {
      el.dataset.dropdownInitialized = 'true';

      const selectedEl = el.querySelector('.dropdown-selected');
      const optionsEl = el.querySelector('.dropdown-options');
      if (!selectedEl || !optionsEl) return;

      const uiTrigger = el.getAttribute('ui-trigger') || '';
      const uiSurface = el.getAttribute('ui-surface') || '';
      if (ui) {
        ui.copyUiVars(el, selectedEl);
        if (uiTrigger) ui.applyClasses(selectedEl, uiTrigger);
        if (uiSurface) ui.applyClasses(optionsEl, uiSurface);
      }

      if (!selectedEl.hasAttribute('tabindex')) selectedEl.setAttribute('tabindex', '0');
      if (!selectedEl.hasAttribute('role')) selectedEl.setAttribute('role', 'combobox');
      selectedEl.setAttribute('aria-haspopup', 'listbox');
      selectedEl.setAttribute('aria-expanded', 'false');
      if (!optionsEl.hasAttribute('role')) optionsEl.setAttribute('role', 'listbox');
      optionsEl.classList.add('hidden');

      optionsEl.querySelectorAll('.dropdown-option').forEach((opt) => {
        if (!opt.hasAttribute('role')) opt.setAttribute('role', 'option');
        opt.setAttribute('aria-selected', opt.classList.contains('selected') ? 'true' : 'false');
      });

      const maxHeightAttr = Number.parseInt(el.getAttribute('data-max-height') || '', 10);
      if (Number.isFinite(maxHeightAttr) && maxHeightAttr >= 80) {
        optionsEl.style.maxHeight = `${maxHeightAttr}px`;
      }

      if (!selectedEl.querySelector('.dropdown-chevron') && ui && ui.ICONS && ui.ICONS.chevronDown) {
        const chev = document.createElement('span');
        chev.className = 'dropdown-chevron';
        chev.innerHTML = ui.ICONS.chevronDown;
        selectedEl.appendChild(chev);
      }

      const dataName = el.getAttribute('data-name');
      let hiddenInput = el.querySelector('input[type="hidden"]');
      if (dataName && !hiddenInput) {
        hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = dataName;
        el.appendChild(hiddenInput);
      }
      if (hiddenInput && (el.getAttribute('data-required') === 'true' || el.hasAttribute('required'))) {
        hiddenInput.dataset.uiRequired = 'true';
      }

      const preSelected = el.querySelector('.dropdown-option.selected');
      if (preSelected) {
        _ddSetSelectedDisplay(selectedEl, preSelected.textContent.trim(), preSelected.dataset.value || '');
        if (hiddenInput) hiddenInput.value = preSelected.dataset.value || '';
      } else {
        selectedEl.classList.add('is-placeholder');
      }

      el.addEventListener('fme:renderInlinePreview', (ev) => {
        const host = ev.detail && ev.detail.host;
        if (!host) return;
        const sourceOpts = el.querySelector('.dropdown-options') || (activeDropdown === el ? activeOptionsEl : null);
        if (!sourceOpts) return;

        // Desvincular cualquier FloatingScroll previo del preview host
        if (ui && typeof ui.detachFloatingScroll === 'function') {
          const prevClone = host.querySelector('.dropdown-options.is-inline-preview');
          if (prevClone) ui.detachFloatingScroll(prevClone);
        }

        const clone = sourceOpts.cloneNode(true);
        clone.classList.remove('hidden', 'is-mobile-sheet');
        clone.classList.add('is-inline-preview');
        clone.style.removeProperty('top');
        clone.style.removeProperty('left');
        clone.style.removeProperty('width');
        if (Number.isFinite(maxHeightAttr) && maxHeightAttr >= 80) {
          clone.style.maxHeight = `${maxHeightAttr}px`;
        }
        if (ui) {
          ui.copyUiVars(el, clone);
          if (!clone.querySelector('.ui-sheet-handle')) {
            clone.prepend(ui.createSheetHandle());
          }
        }
        const cloneOpts = clone.querySelectorAll('.dropdown-option');
        if (cloneOpts.length && !clone.querySelector('.dropdown-option.selected')) {
          cloneOpts[0].classList.add('selected');
        }
        clone.addEventListener('click', (clickEv) => {
          const opt = clickEv.target && typeof clickEv.target.closest === 'function' ? clickEv.target.closest('.dropdown-option') : null;
          if (!opt) return;
          clickEv.stopPropagation();
          clone.querySelectorAll('.dropdown-option').forEach((o) => {
            o.classList.remove('selected', 'is-focused');
            o.setAttribute('aria-selected', 'false');
          });
          opt.classList.add('selected');
          opt.setAttribute('aria-selected', 'true');
          const val = opt.dataset.value ?? '';
          const txt = opt.textContent.trim();
          _ddSetSelectedDisplay(selectedEl, txt, val);
          if (hiddenInput) {
            hiddenInput.value = val;
            hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
          }
        });
        host.innerHTML = '';
        host.appendChild(clone);
        if (ui && typeof ui.attachFloatingScroll === 'function') {
          ui.attachFloatingScroll(clone, el);
        }
      });
    });
  }

  function flushPendingClose(opts) {
    if (opts && typeof opts._ddPendingFinalize === 'function') {
      const fn = opts._ddPendingFinalize;
      opts._ddPendingFinalize = null;
      const gsapRef = _ddGetGsap();
      if (gsapRef) gsapRef.killTweensOf(opts);
      fn();
    }
  }

  function closeActiveDropdown(restoreFocus = false) {
    if (!activeOptionsEl) return;

    if (searchFocusTimer !== null) {
      clearTimeout(searchFocusTimer);
      searchFocusTimer = null;
    }

    const opts = activeOptionsEl;
    const bd = activeBackdrop;
    const origParent = activeOriginalParent;
    const ph = activePlaceholderNode;
    const dd = activeDropdown;
    const selEl = activeSelectedEl;

    activeDropdown = null;
    activeSelectedEl = null;
    activeOptionsEl = null;
    activeBackdrop = null;
    activeOriginalParent = null;
    activePlaceholderNode = null;

    if (selEl) selEl.setAttribute('aria-expanded', 'false');

    if (ui && typeof ui.detachFloatingScroll === 'function') {
      ui.detachFloatingScroll(opts);
    }

    const finalize = () => {
      opts._ddPendingFinalize = null;
      opts.classList.add('hidden');
      opts.classList.remove('is-mobile-sheet');
      opts.style.removeProperty('top');
      opts.style.removeProperty('left');
      opts.style.removeProperty('width');
      opts.style.removeProperty('opacity');
      opts.style.removeProperty('transform');
      if (origParent) {
        if (ph && ph.parentNode === origParent) {
          origParent.replaceChild(opts, ph);
        } else if (opts.parentNode !== origParent) {
          origParent.appendChild(opts);
        }
      }
      if (bd && bd.parentNode) bd.parentNode.removeChild(bd);
    };

    opts._ddPendingFinalize = finalize;

    const gsapRef = _ddPrefersReducedMotion() ? null : _ddGetGsap();
    const useAnim = Boolean(gsapRef && dd && dd.classList.contains('animated'));
    if (useAnim) {
      gsapRef.killTweensOf(opts);
      gsapRef.to(opts, {
        opacity: 0,
        y: -8,
        duration: 0.16,
        ease: 'power2.in',
        onComplete: () => {
          gsapRef.set(opts, { clearProps: 'opacity,y' });
          if (opts._ddPendingFinalize) finalize();
        }
      });
    } else {
      finalize();
    }

    if (restoreFocus && selEl && typeof selEl.focus === 'function') {
      selEl.focus();
    }
  }

  function positionActiveDropdown() {
    if (!activeOptionsEl || !activeSelectedEl || !activeDropdown) return;

    if (ui && typeof ui.positionFloating === 'function') {
      const pos = ui.positionFloating(activeOptionsEl, activeSelectedEl, {
        sourceEl: activeDropdown,
        matchTriggerWidth: true,
        fallbackWidth: activeSelectedEl.getBoundingClientRect().width || 240,
        fallbackHeight: 260,
        onBackdropClick: () => closeActiveDropdown(false)
      });
      if (!activeBackdrop && pos.backdrop) {
        activeBackdrop = pos.backdrop;
      }
    } else {
      const rect = activeSelectedEl.getBoundingClientRect();
      activeOptionsEl.style.top = `${rect.bottom + 4}px`;
      activeOptionsEl.style.left = `${rect.left}px`;
      activeOptionsEl.style.width = `${rect.width}px`;
    }
  }

  function openDropdown(dropdownEl, selectedEl, optionsEl) {
    if (activeOptionsEl === optionsEl) {
      closeActiveDropdown(false);
      return;
    }

    // Cerrar cualquier otro dropdown o picker abierto inmediatamente
    closeActiveDropdown(false);
    document.dispatchEvent(new CustomEvent('fme:floatingOpen', { detail: { owner: 'dropdown', element: dropdownEl } }));

    // Finalizar cualquier animación de cierre pendiente en optionsEl antes de reabrir
    flushPendingClose(optionsEl);

    activeDropdown = dropdownEl;
    activeSelectedEl = selectedEl;
    activeOptionsEl = optionsEl;
    activeOriginalParent = optionsEl.parentNode;
    activePlaceholderNode = document.createComment('dropdown-options-anchor');
    if (activeOriginalParent) {
      activeOriginalParent.replaceChild(activePlaceholderNode, optionsEl);
    }

    selectedEl.setAttribute('aria-expanded', 'true');

    if (ui) ui.copyUiVars(dropdownEl, optionsEl);

    if (ui && !optionsEl.querySelector('.ui-sheet-handle')) {
      optionsEl.prepend(ui.createSheetHandle());
    }

    optionsEl.classList.remove('hidden');
    document.body.appendChild(optionsEl);

    positionActiveDropdown();

    const gsapRef = _ddPrefersReducedMotion() ? null : _ddGetGsap();
    if (gsapRef && dropdownEl.classList.contains('animated')) {
      gsapRef.killTweensOf(optionsEl);
      gsapRef.fromTo(
        optionsEl,
        { opacity: 0, y: -8 },
        {
          opacity: 1,
          y: 0,
          duration: 0.2,
          ease: 'power2.out',
          onComplete: () => gsapRef.set(optionsEl, { clearProps: 'opacity,y' })
        }
      );
    }

    if (ui && typeof ui.attachFloatingScroll === 'function') {
      ui.attachFloatingScroll(optionsEl, dropdownEl);
    }

    const search = optionsEl.querySelector('.dropdown-search');
    if (search) {
      search.value = '';
      optionsEl.querySelectorAll('.dropdown-option').forEach((o) => {
        o.classList.remove('is-filtered-out', 'is-focused');
      });
      const emptyEl = optionsEl.querySelector('.dropdown-empty');
      if (emptyEl) emptyEl.remove();
      if (optionsEl.__floatingScrollInstance) optionsEl.__floatingScrollInstance.refresh();
      searchFocusTimer = setTimeout(() => {
        searchFocusTimer = null;
        search.focus({ preventScroll: true });
      }, 20);
    }
  }

  function selectOption(dropdownEl, optionEl) {
    const selectedDisplay = dropdownEl.querySelector('.dropdown-selected');
    const hiddenInput = dropdownEl.querySelector('input[type="hidden"]');
    const val = optionEl.dataset ? (optionEl.dataset.value ?? '') : '';
    const txt = optionEl.textContent.trim();

    if (selectedDisplay) {
      _ddSetSelectedDisplay(selectedDisplay, txt, val);
    }
    if (hiddenInput) {
      hiddenInput.value = val;
      hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
    }

    const sourceList = activeOptionsEl || dropdownEl;
    sourceList.querySelectorAll('.dropdown-option').forEach((opt) => {
      opt.classList.remove('selected', 'is-focused');
      opt.setAttribute('aria-selected', 'false');
    });
    optionEl.classList.add('selected');
    optionEl.setAttribute('aria-selected', 'true');

    dropdownEl.dispatchEvent(new CustomEvent('dropdownChange', { bubbles: true, detail: { value: val, label: txt } }));
    closeActiveDropdown(true);
  }

  const onClick = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;

    const selectedEl = target.closest('.dropdown-selected');
    if (selectedEl) {
      const dd = selectedEl.closest('.dropdown-select');
      const opts = (dd && dd.querySelector('.dropdown-options')) || (activeDropdown === dd ? activeOptionsEl : null);
      if (dd && opts) {
        e.stopPropagation();
        openDropdown(dd, selectedEl, opts);
      }
      return;
    }

    const optionEl = target.closest('.dropdown-option');
    if (optionEl && activeDropdown && activeOptionsEl && activeOptionsEl.contains(optionEl)) {
      e.stopPropagation();
      selectOption(activeDropdown, optionEl);
      return;
    }

    if (target.closest('.dropdown-options')) {
      return;
    }

    if (activeOptionsEl) {
      closeActiveDropdown(false);
    }
  };

  const onInput = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;

    const search = target.closest('.dropdown-search');
    if (!search) return;

    const optsRoot = search.closest('.dropdown-options');
    if (!optsRoot) return;

    const query = search.value.trim().toLowerCase();
    let visibleCount = 0;

    optsRoot.querySelectorAll('.dropdown-option').forEach((option) => {
      const text = option.textContent.toLowerCase();
      const match = text.includes(query);
      option.classList.toggle('is-filtered-out', !match);
      option.classList.remove('is-focused');
      if (match) visibleCount++;
    });

    let emptyEl = optsRoot.querySelector('.dropdown-empty');
    if (visibleCount === 0) {
      if (!emptyEl) {
        emptyEl = document.createElement('div');
        emptyEl.className = 'dropdown-empty';
        const customEmpty = activeDropdown ? activeDropdown.getAttribute('data-empty-text') : '';
        emptyEl.textContent = customEmpty || _ddTr('no_results', {}, 'Sin resultados');
        optsRoot.appendChild(emptyEl);
      }
    } else if (emptyEl) {
      emptyEl.remove();
    }

    if (optsRoot.__floatingScrollInstance) {
      optsRoot.__floatingScrollInstance.refresh();
    }
  };

  const onKeyDown = (e) => {
    const target = e.target;
    const focusedSelected = target && typeof target.closest === 'function' ? target.closest('.dropdown-selected') : null;
    if (!activeOptionsEl && focusedSelected && (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown')) {
      const dd = focusedSelected.closest('.dropdown-select');
      const opts = dd && dd.querySelector('.dropdown-options');
      if (dd && opts) {
        e.preventDefault();
        openDropdown(dd, focusedSelected, opts);
      }
      return;
    }

    if (!activeOptionsEl || !activeDropdown) return;

    if (e.key === 'Escape') {
      e.preventDefault();
      closeActiveDropdown(true);
      return;
    }

    const visibleOptions = Array.from(activeOptionsEl.querySelectorAll('.dropdown-option')).filter(
      (o) => !o.classList.contains('is-filtered-out') && o.style.display !== 'none'
    );
    if (!visibleOptions.length) return;

    let idx = visibleOptions.findIndex((o) => o.classList.contains('is-focused'));

    if (e.key === 'ArrowDown') {
      e.preventDefault();
      if (idx >= 0) visibleOptions[idx].classList.remove('is-focused');
      idx = (idx + 1) % visibleOptions.length;
      visibleOptions[idx].classList.add('is-focused');
      if (typeof visibleOptions[idx].scrollIntoView === 'function') {
        visibleOptions[idx].scrollIntoView({ block: 'nearest' });
      }
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      if (idx >= 0) visibleOptions[idx].classList.remove('is-focused');
      idx = (idx - 1 + visibleOptions.length) % visibleOptions.length;
      visibleOptions[idx].classList.add('is-focused');
      if (typeof visibleOptions[idx].scrollIntoView === 'function') {
        visibleOptions[idx].scrollIntoView({ block: 'nearest' });
      }
    } else if (e.key === 'Enter' && idx >= 0) {
      e.preventDefault();
      selectOption(activeDropdown, visibleOptions[idx]);
    }
  };

  const onFocusIn = (e) => {
    if (!activeOptionsEl || !activeDropdown) return;
    const target = e.target;
    if (activeDropdown.contains(target) || activeOptionsEl.contains(target)) return;
    closeActiveDropdown(false);
  };

  const onFloatingOpen = (e) => {
    if (e.detail && e.detail.owner !== 'dropdown' && activeOptionsEl) {
      closeActiveDropdown(false);
    }
  };

  const onViewportChange = () => {
    if (!activeOptionsEl) return;
    if (repositionRaf !== null) return;
    repositionRaf = window.requestAnimationFrame(() => {
      repositionRaf = null;
      positionActiveDropdown();
    });
  };

  document.addEventListener('click', onClick);
  document.addEventListener('input', onInput);
  document.addEventListener('keydown', onKeyDown);
  document.addEventListener('focusin', onFocusIn);
  document.addEventListener('fme:floatingOpen', onFloatingOpen);
  window.addEventListener('scroll', onViewportChange, { passive: true, capture: true });
  window.addEventListener('resize', onViewportChange, { passive: true });

  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(initDropdownElements);
  } else {
    initDropdownElements();
    document.addEventListener('previewUpdated', initDropdownElements);
  }

  const controller = {
    close: (restoreFocus = false) => closeActiveDropdown(restoreFocus),
    refresh: initDropdownElements,
    destroy: () => {
      closeActiveDropdown(false);
      if (repositionRaf !== null) {
        window.cancelAnimationFrame(repositionRaf);
        repositionRaf = null;
      }
      document.removeEventListener('click', onClick);
      document.removeEventListener('input', onInput);
      document.removeEventListener('keydown', onKeyDown);
      document.removeEventListener('focusin', onFocusIn);
      document.removeEventListener('fme:floatingOpen', onFloatingOpen);
      window.removeEventListener('scroll', onViewportChange, { capture: true });
      window.removeEventListener('resize', onViewportChange);
      window.__fmeDropdownBound = false;
      delete window.__fmeDropdownController;
    }
  };

  window.__fmeDropdownBound = true;
  window.__fmeDropdownController = controller;

  return controller;
}
