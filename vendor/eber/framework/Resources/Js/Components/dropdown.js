/**
 * Select mejorado con búsqueda, navegación por teclado, tokens CSS (`--ui-*`),
 * exclusividad entre múltiples dropdowns, cierre automático por cambio de enfoque (`focusin`)
 * y adaptación Bottom-Sheet en móviles/pantallas táctiles.
 *
 * @function dropdown
 * @description Mejora contenedores `.dropdown-select` con búsqueda en tiempo real, teclado, ARIA y sincronización automática con `<input type="hidden">`.
 *
 * @example
 * // HTML - Dropdown con campo hidden sincronizado y altura máxima configurable
 * <div class="dropdown-select" data-name="pais" data-max-height="240" data-required="true">
 *   <div class="dropdown-selected">Selecciona un país</div>
 *   <div class="dropdown-options">
 *     <div class="dropdown-option" data-value="ar">Argentina</div>
 *     <div class="dropdown-option" data-value="es">España</div>
 *     <div class="dropdown-option" data-value="mx">México</div>
 *   </div>
 * </div>
 *
 * @css .dropdown-select - Contenedor principal del selector desplegable
 * @css .dropdown-selected - Disparador que muestra la opción seleccionada
 * @css .dropdown-options - Lista de opciones disponibles
 * @css .dropdown-option - Cada ítem seleccionable (usa `data-value`)
 * @attribute data-name - Nombre del `<input type="hidden">` generado automáticamente (opcional)
 * @attribute data-max-height - Altura máxima del panel en píxeles (opcional)
 * @attribute data-empty-text - Texto mostrado cuando la búsqueda no arroja coincidencias (opcional)
 *
 * @requires gsap - GreenSock Animation Platform (opcional)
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
