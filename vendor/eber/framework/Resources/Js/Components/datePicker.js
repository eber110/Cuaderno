/**
 * Selector de Fechas Interactivo (fecha única, rango de fechas, hora opcional y presets rápidos).
 * Soporta swipe táctil entre meses, Bottom-Sheet en móvil, delegación de eventos,
 * validación de `min`/`max`, `disabled`/`readOnly`, exclusividad entre pickers y tokens CSS `:where(...)`.
 *
 * @function datePicker
 * @description Transforma inputs `.date-picker` en selectores interactivos de fecha única o rango con soporte táctil y presets.
 *
 * @example
 * // HTML - Selector de fecha única con hora y presets
 * <input type="text"
 *        name="fecha_inicio"
 *        class="date-picker"
 *        placeholder="Seleccionar fecha"
 *        data-mode="single"
 *        data-format="DD/MM/YYYY"
 *        data-time="true"
 *        data-presets="true">
 *
 * @example
 * // HTML - Selector de rango de fechas con límites min/max
 * <input type="text"
 *        name="periodo"
 *        class="date-picker"
 *        data-mode="range"
 *        min="2025-01-01"
 *        max="2026-12-31">
 *
 * @css .date-picker - Clase requerida en el `<input>` para activar el selector de fechas
 * @attribute data-mode - Modo de selección: `'single'` (defecto) o `'range'` (opcional)
 * @attribute data-format - Formato visual: `'YYYY-MM-DD'`, `'DD/MM/YYYY'` o `'MM-DD'` (opcional)
 * @attribute data-time - Muestra selector de hora cuando vale `'true'` en modo único (opcional)
 * @attribute data-presets - Muestra botones rápidos (Hoy, Ayer, Últimos 7 días) si vale `'true'` (opcional)
 *
 * @returns {{ close: Function, refresh: Function, destroy: Function }} Controlador del selector de fechas
 */

function _dpTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') return ui.t(key, params, fallback);
  if (typeof window !== 'undefined' && typeof window.t === 'function') return window.t(key, params, fallback);
  return fallback;
}

function _dpIcon(name, fb) {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  return ui && ui.ICONS && ui.ICONS[name] ? ui.ICONS[name] : fb;
}

function _dpPad2(n) {
  return String(n).padStart(2, '0');
}

function _dpToIsoDate(d) {
  return `${d.getFullYear()}-${_dpPad2(d.getMonth() + 1)}-${_dpPad2(d.getDate())}`;
}

function _dpParseIsoDate(str) {
  const m = String(str || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (!m) return null;
  return new Date(Number.parseInt(m[1], 10), Number.parseInt(m[2], 10) - 1, Number.parseInt(m[3], 10));
}

function _dpFormatDisplay(isoStr, format, timeStr = '') {
  if (!isoStr) return '';
  const d = _dpParseIsoDate(isoStr);
  if (!d) return isoStr;
  const yyyy = d.getFullYear();
  const mm = _dpPad2(d.getMonth() + 1);
  const dd = _dpPad2(d.getDate());
  let base = `${yyyy}-${mm}-${dd}`;
  if (format === 'DD/MM/YYYY') base = `${dd}/${mm}/${yyyy}`;
  else if (format === 'MM-DD') base = `${mm}-${dd}`;
  return timeStr ? `${base} ${timeStr}` : base;
}

function _dpIsInBounds(iso, minStr, maxStr) {
  if (!iso) return false;
  if (minStr && iso < minStr) return false;
  if (maxStr && iso > maxStr) return false;
  return true;
}

export function datePicker() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { close: () => {}, refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeDatePickerBound && window.__fmeDatePickerController) {
    window.__fmeDatePickerController.refresh();
    return window.__fmeDatePickerController;
  }

  const ui = window.FmeUi || null;
  const monthsList = () =>
    _dpTr('months', {}, 'Enero,Febrero,Marzo,Abril,Mayo,Junio,Julio,Agosto,Septiembre,Octubre,Noviembre,Diciembre').split(',');
  const weekdaysList = () => _dpTr('weekdays_short', {}, 'Lu,Ma,Mi,Ju,Vi,Sá,Do').split(',');

  let activePopover = null;
  let activeBackdrop = null;
  let activeInput = null;
  let activeWrap = null;

  function closePopover() {
    if (!activePopover) return;
    const pop = activePopover;
    const bd = activeBackdrop;
    activePopover = null;
    activeBackdrop = null;
    activeInput = null;
    activeWrap = null;

    if (ui && typeof ui.detachFloatingScroll === 'function') {
      ui.detachFloatingScroll(pop);
    }
    if (pop.parentNode) pop.parentNode.removeChild(pop);
    if (bd && bd.parentNode) bd.parentNode.removeChild(bd);
  }

  function openPopover(input, displayEl, options = {}) {
    if (input.disabled || input.readOnly) return;

    const inlineHost = options.inlineHost || null;
    const isInline = Boolean(inlineHost);

    if (!isInline && activePopover && activeInput === input) {
      closePopover();
      return;
    }
    if (!isInline) {
      closePopover();
      document.dispatchEvent(new CustomEvent('fme:floatingOpen', { detail: { owner: 'datePicker', input } }));
      activeInput = input;
      activeWrap = displayEl.closest('.ui-dp-trigger-wrap');
    }

    const mode = (input.getAttribute('data-mode') || 'single').toLowerCase();
    const format = input.getAttribute('data-format') || 'YYYY-MM-DD';
    const showTime = input.getAttribute('data-time') === 'true' && mode !== 'range';
    const showPresets = input.getAttribute('data-presets') === 'true';
    const minStr = input.getAttribute('min') || '';
    const maxStr = input.getAttribute('max') || '';

    let startIso = '';
    let endIso = '';
    let timePart = '12:00';

    const rawVal = (input.value || '').trim();
    if (mode === 'range' && rawVal.includes(' - ')) {
      const parts = rawVal.split(' - ');
      startIso = parts[0].trim().slice(0, 10);
      endIso = parts[1].trim().slice(0, 10);
    } else if (rawVal) {
      startIso = rawVal.slice(0, 10);
      if (showTime && rawVal.includes(' ')) {
        timePart = rawVal.split(' ')[1].slice(0, 5) || '12:00';
      }
    }

    const baseDate = _dpParseIsoDate(startIso) || new Date();
    let viewYear = baseDate.getFullYear();
    let viewMonth = baseDate.getMonth();
    let pickingEnd = false;
    let monthSelectView = false;

    const popover = document.createElement('div');
    popover.className = isInline ? 'ui-dp-popover ui-popover is-inline-preview' : 'ui-dp-popover ui-popover';
    popover.setAttribute('role', 'dialog');
    popover.setAttribute('aria-label', _dpTr('select_date', {}, 'Seleccionar fecha'));
    if (ui) ui.copyUiVars(input, popover);

    const uiSurface = input.getAttribute('ui-surface') || '';
    if (uiSurface && ui) ui.applyClasses(popover, uiSurface);

    popover.addEventListener('click', (e) => e.stopPropagation());
    popover.addEventListener('pointerdown', (e) => e.stopPropagation());
    if (ui) popover.appendChild(ui.createSheetHandle());

    const commitValue = (shouldClose = true) => {
      let outVal = '';
      let dispVal = '';
      if (mode === 'range') {
        if (startIso && endIso) {
          if (startIso > endIso) [startIso, endIso] = [endIso, startIso];
          outVal = `${startIso} - ${endIso}`;
          dispVal = `${_dpFormatDisplay(startIso, format)} - ${_dpFormatDisplay(endIso, format)}`;
        } else if (startIso) {
          outVal = startIso;
          dispVal = _dpFormatDisplay(startIso, format);
        }
      } else if (startIso) {
        outVal = showTime ? `${startIso} ${timePart}` : startIso;
        dispVal = _dpFormatDisplay(startIso, format, showTime ? timePart : '');
      }

      input.value = outVal;
      displayEl.value = dispVal;
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
      if (isInline && typeof renderBody === 'function') renderBody();
      if (shouldClose && !isInline) closePopover();
    };

    const header = document.createElement('div');
    header.className = 'ui-dp-header';

    const prevBtn = document.createElement('button');
    prevBtn.type = 'button';
    prevBtn.className = 'ui-dp-nav-btn';
    prevBtn.setAttribute('aria-label', _dpTr('prev', {}, 'Anterior'));
    prevBtn.innerHTML = _dpIcon('chevronLeft', '‹');

    const titleBtn = document.createElement('button');
    titleBtn.type = 'button';
    titleBtn.className = 'ui-dp-title-btn';

    const nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.className = 'ui-dp-nav-btn';
    nextBtn.setAttribute('aria-label', _dpTr('next', {}, 'Siguiente'));
    nextBtn.innerHTML = _dpIcon('chevronRight', '›');

    header.appendChild(prevBtn);
    header.appendChild(titleBtn);
    header.appendChild(nextBtn);
    popover.appendChild(header);

    if (showPresets) {
      const presetsWrap = document.createElement('div');
      presetsWrap.className = 'ui-dp-presets';
      const today = new Date();
      const yesterday = new Date(today);
      yesterday.setDate(today.getDate() - 1);
      const last7 = new Date(today);
      last7.setDate(today.getDate() - 6);
      const monthStart = new Date(today.getFullYear(), today.getMonth(), 1);

      const presetItems = [
        { label: _dpTr('preset_today', {}, 'Hoy'), s: _dpToIsoDate(today), e: _dpToIsoDate(today) },
        { label: _dpTr('preset_yesterday', {}, 'Ayer'), s: _dpToIsoDate(yesterday), e: _dpToIsoDate(yesterday) },
        ...(mode === 'range'
          ? [
              { label: _dpTr('preset_last_7', {}, 'Últimos 7 días'), s: _dpToIsoDate(last7), e: _dpToIsoDate(today) },
              { label: _dpTr('preset_this_month', {}, 'Este mes'), s: _dpToIsoDate(monthStart), e: _dpToIsoDate(today) }
            ]
          : [])
      ];

      presetItems.forEach((p) => {
        const chip = document.createElement('button');
        chip.type = 'button';
        chip.className = 'ui-dp-chip';
        chip.textContent = p.label;

        const isValid =
          _dpIsInBounds(p.s, minStr, maxStr) &&
          (mode !== 'range' || _dpIsInBounds(p.e, minStr, maxStr));

        if (!isValid) {
          chip.disabled = true;
        } else {
          chip.addEventListener('click', () => {
            startIso = p.s;
            endIso = mode === 'range' ? p.e : '';
            commitValue(true);
          });
        }
        presetsWrap.appendChild(chip);
      });
      popover.appendChild(presetsWrap);
    }

    const bodyContainer = document.createElement('div');
    popover.appendChild(bodyContainer);

    // Delegación única para días y meses dentro de bodyContainer
    bodyContainer.addEventListener('click', (e) => {
      const target = e.target;
      if (!target || typeof target.closest !== 'function') return;

      const monthBtn = target.closest('[data-dp-month]');
      if (monthBtn) {
        viewMonth = Number.parseInt(monthBtn.dataset.dpMonth, 10);
        monthSelectView = false;
        renderBody();
        return;
      }

      const dayBtn = target.closest('.ui-dp-day[data-dp-iso]');
      if (!dayBtn || dayBtn.disabled) return;
      const iso = dayBtn.dataset.dpIso;

      if (mode === 'range') {
        if (!pickingEnd || !startIso) {
          startIso = iso;
          endIso = '';
          pickingEnd = true;
          renderBody();
        } else {
          endIso = iso;
          if (startIso > endIso) [startIso, endIso] = [endIso, startIso];
          pickingEnd = false;
          renderBody();
          commitValue(true);
        }
      } else {
        startIso = iso;
        renderBody();
        if (!showTime) commitValue(true);
      }
    });

    if (showTime) {
      const timeRow = document.createElement('div');
      timeRow.className = 'ui-dp-time-row';

      const timeLbl = document.createElement('span');
      timeLbl.className = 'ui-dp-time-label';
      timeLbl.textContent = _dpTr('select_time', {}, 'Hora');

      const timeInput = document.createElement('input');
      timeInput.type = 'time';
      timeInput.value = timePart;
      timeInput.className = 'ui-dp-time-input';
      timeInput.addEventListener('input', () => {
        timePart = timeInput.value || '12:00';
      });

      timeRow.appendChild(timeLbl);
      timeRow.appendChild(timeInput);
      popover.appendChild(timeRow);
    }

    const footer = document.createElement('div');
    footer.className = 'ui-dp-footer';

    const clearBtn = document.createElement('button');
    clearBtn.type = 'button';
    clearBtn.className = 'ui-btn ui-btn-secondary';
    clearBtn.textContent = _dpTr('clear', {}, 'Limpiar');
    const customSec = input.getAttribute('ui-btn-secondary') || '';
    if (customSec && ui) ui.applyClasses(clearBtn, customSec);
    clearBtn.addEventListener('click', () => {
      startIso = '';
      endIso = '';
      commitValue(true);
    });

    const todayBtn = document.createElement('button');
    todayBtn.type = 'button';
    todayBtn.className = 'ui-btn ui-btn-primary';
    todayBtn.textContent = showTime || mode === 'range' ? _dpTr('accept', {}, 'Aceptar') : _dpTr('today', {}, 'Hoy');
    const customPrim = input.getAttribute('ui-btn-primary') || '';
    if (customPrim && ui) ui.applyClasses(todayBtn, customPrim);

    const todayDefaultIso = _dpToIsoDate(new Date());
    if (!showTime && mode !== 'range' && !_dpIsInBounds(todayDefaultIso, minStr, maxStr)) {
      todayBtn.disabled = true;
    }

    todayBtn.addEventListener('click', () => {
      if (todayBtn.disabled) return;
      if (showTime || mode === 'range') {
        if (!startIso && _dpIsInBounds(todayDefaultIso, minStr, maxStr)) {
          startIso = todayDefaultIso;
        }
        commitValue(true);
      } else {
        startIso = todayDefaultIso;
        commitValue(true);
      }
    });

    footer.appendChild(clearBtn);
    footer.appendChild(todayBtn);
    popover.appendChild(footer);

    function renderBody() {
      const mNames = monthsList();
      titleBtn.textContent = monthSelectView ? `${viewYear}` : `${mNames[viewMonth] || ''} ${viewYear}`;
      bodyContainer.innerHTML = '';

      if (monthSelectView) {
        const mGrid = document.createElement('div');
        mGrid.className = 'ui-dp-months-grid';
        mNames.forEach((mLabel, mIdx) => {
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = `ui-dp-day ${mIdx === viewMonth ? 'selected' : ''}`;
          btn.dataset.dpMonth = String(mIdx);
          btn.textContent = mLabel.slice(0, 3);
          mGrid.appendChild(btn);
        });
        bodyContainer.appendChild(mGrid);
        return;
      }

      const wdRow = document.createElement('div');
      wdRow.className = 'ui-dp-weekdays';
      weekdaysList().forEach((wd) => {
        const sp = document.createElement('span');
        sp.className = 'ui-dp-weekday';
        sp.textContent = wd.trim();
        wdRow.appendChild(sp);
      });
      bodyContainer.appendChild(wdRow);

      const daysGrid = document.createElement('div');
      daysGrid.className = 'ui-dp-days';

      const firstDay = new Date(viewYear, viewMonth, 1).getDay();
      const offset = firstDay === 0 ? 6 : firstDay - 1;
      const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
      const todayIso = _dpToIsoDate(new Date());

      for (let i = 0; i < offset; i++) {
        const empty = document.createElement('div');
        empty.className = 'ui-dp-day empty';
        daysGrid.appendChild(empty);
      }

      for (let d = 1; d <= daysInMonth; d++) {
        const iso = `${viewYear}-${_dpPad2(viewMonth + 1)}-${_dpPad2(d)}`;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ui-dp-day';
        btn.dataset.dpIso = iso;
        btn.textContent = String(d);

        if (iso === todayIso) btn.classList.add('today');
        if (iso === startIso || (mode === 'range' && iso === endIso)) {
          btn.classList.add('selected');
        } else if (mode === 'range' && startIso && endIso && iso > startIso && iso < endIso) {
          btn.classList.add('in-range');
        }

        if (!_dpIsInBounds(iso, minStr, maxStr)) {
          btn.disabled = true;
        }

        daysGrid.appendChild(btn);
      }

      bodyContainer.appendChild(daysGrid);
      if (popover.__floatingScrollInstance) {
        popover.__floatingScrollInstance.refresh();
      }
    }

    const goPrev = () => {
      if (monthSelectView) {
        viewYear--;
      } else {
        viewMonth--;
        if (viewMonth < 0) {
          viewMonth = 11;
          viewYear--;
        }
      }
      renderBody();
    };

    const goNext = () => {
      if (monthSelectView) {
        viewYear++;
      } else {
        viewMonth++;
        if (viewMonth > 11) {
          viewMonth = 0;
          viewYear++;
        }
      }
      renderBody();
    };

    prevBtn.addEventListener('click', goPrev);
    nextBtn.addEventListener('click', goNext);
    titleBtn.addEventListener('click', () => {
      monthSelectView = !monthSelectView;
      renderBody();
    });

    if (ui && typeof ui.bindSwipeHorizontal === 'function') {
      ui.bindSwipeHorizontal(bodyContainer, goPrev, goNext);
    }

    renderBody();
    if (isInline) {
      if (ui && typeof ui.detachFloatingScroll === 'function') {
        const prevInline = inlineHost.querySelector('.ui-dp-popover.is-inline-preview');
        if (prevInline) ui.detachFloatingScroll(prevInline);
      }
      inlineHost.innerHTML = '';
      inlineHost.appendChild(popover);
      if (ui && typeof ui.attachFloatingScroll === 'function') {
        ui.attachFloatingScroll(popover, input);
      }
      return;
    }

    document.body.appendChild(popover);

    if (ui && typeof ui.positionFloating === 'function') {
      const pos = ui.positionFloating(popover, displayEl, {
        sourceEl: input,
        fallbackWidth: 304,
        fallbackHeight: 340,
        onBackdropClick: closePopover
      });
      activeBackdrop = pos.backdrop;
    } else {
      const rect = displayEl.getBoundingClientRect();
      popover.style.top = `${rect.bottom + 8}px`;
      popover.style.left = `${rect.left}px`;
    }

    activePopover = popover;
    if (ui && typeof ui.attachFloatingScroll === 'function') {
      ui.attachFloatingScroll(popover, input);
    }
  }

  function initDatePickers() {
    document.querySelectorAll('.date-picker:not([data-dp-initialized])').forEach((input) => {
      if (!input.parentNode) return;
      input.dataset.dpInitialized = 'true';
      if (input.type === 'date') input.type = 'text';

      const format = input.getAttribute('data-format') || 'YYYY-MM-DD';
      const showTime = input.getAttribute('data-time') === 'true';

      const wrap = document.createElement('div');
      wrap.className = 'ui-dp-trigger-wrap';
      if (ui) ui.copyUiVars(input, wrap);

      const displayInput = document.createElement('input');
      displayInput.type = 'text';
      displayInput.readOnly = true;
      displayInput.disabled = input.disabled;
      displayInput.className = 'ui-dp-input-display';
      displayInput.placeholder = input.getAttribute('placeholder') || _dpTr('select_date', {}, 'Seleccionar fecha');

      if (ui && typeof ui.forwardInputClasses === 'function') {
        ui.forwardInputClasses(input, displayInput);
      }
      if (ui) ui.copyUiVars(input, displayInput);

      const uiTrigger = input.getAttribute('ui-trigger') || '';
      if (uiTrigger && ui) ui.applyClasses(displayInput, uiTrigger);

      if (input.value) {
        if (input.value.includes(' - ')) {
          const [s, e] = input.value.split(' - ');
          displayInput.value = `${_dpFormatDisplay(s, format)} - ${_dpFormatDisplay(e, format)}`;
        } else {
          displayInput.value = _dpFormatDisplay(input.value.slice(0, 10), format, showTime ? input.value.slice(11, 16) : '');
        }
      }

      const calBtn = document.createElement('button');
      calBtn.type = 'button';
      calBtn.disabled = input.disabled || input.readOnly;
      calBtn.className = 'ui-dp-trigger-btn';
      calBtn.setAttribute('aria-label', _dpTr('select_date', {}, 'Seleccionar fecha'));
      calBtn.innerHTML = _dpIcon('calendar', 'Cal');

      input.insertAdjacentElement('beforebegin', wrap);
      wrap.appendChild(displayInput);
      wrap.appendChild(calBtn);

      const triggerOpen = (e) => {
        if (input.disabled || input.readOnly) return;
        e.preventDefault();
        e.stopPropagation();
        openPopover(input, displayInput);
      };

      displayInput.addEventListener('click', triggerOpen);
      calBtn.addEventListener('click', triggerOpen);
      input.addEventListener('fme:renderInlinePreview', (ev) => {
        if (ev.detail && ev.detail.host) {
          openPopover(input, displayInput, { inlineHost: ev.detail.host });
        }
      });
    });
  }

  const onClick = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;
    if (activePopover && !target.closest('.ui-dp-popover') && !target.closest('.ui-dp-trigger-wrap')) {
      closePopover();
    }
  };

  const onFocusIn = (e) => {
    if (!activePopover) return;
    const target = e.target;
    if (activePopover.contains(target) || (activeWrap && activeWrap.contains(target))) return;
    closePopover();
  };

  const onFloatingOpen = (e) => {
    if (e.detail && e.detail.owner !== 'datePicker' && activePopover) {
      closePopover();
    }
  };

  const onKeyDown = (e) => {
    if (e.key === 'Escape' && activePopover) closePopover();
  };

  document.addEventListener('click', onClick);
  document.addEventListener('focusin', onFocusIn);
  document.addEventListener('fme:floatingOpen', onFloatingOpen);
  document.addEventListener('keydown', onKeyDown);

  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(initDatePickers);
  } else {
    initDatePickers();
    document.addEventListener('previewUpdated', initDatePickers);
  }

  const controller = {
    close: closePopover,
    refresh: initDatePickers,
    destroy: () => {
      closePopover();
      document.removeEventListener('click', onClick);
      document.removeEventListener('focusin', onFocusIn);
      document.removeEventListener('fme:floatingOpen', onFloatingOpen);
      document.removeEventListener('keydown', onKeyDown);
      window.__fmeDatePickerBound = false;
      delete window.__fmeDatePickerController;
    }
  };

  window.__fmeDatePickerBound = true;
  window.__fmeDatePickerController = controller;

  return controller;
}
