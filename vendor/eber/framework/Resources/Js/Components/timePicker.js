/**
 * Selector horario táctil por columnas independientes de hora, minutos configurables y AM/PM.
 *
 * @function timePicker
 * @description Convierte `<input class="time-picker">` en selectores flotantes de hora y minuto
 *              en formato `24h` (`00:00`–`23:59`, con soporte seguro para medianoche `00:xx`) o `12h`
 *              con columna `AM`/`PM`. Envuelve el campo en `.ui-dp-trigger-wrap` con input de solo
 *              lectura formateado y botón de reloj, adjunta `FloatingScroll` a cada columna, respeta
 *              `disabled`/`readonly`, aplica `data-max-height` opcional y garantiza cierre automático
 *              ante `Escape`, `focusin` o apertura de otro selector (`fme:floatingOpen`).
 *
 * @note El `<input>` original almacena siempre el valor canónico en 24 horas (`HH:MM`), incluso cuando
 *       `data-format="12h"` muestra `hh:mm AM/PM` en el visor `.ui-dp-input-display`.
 * @note `data-step` acepta saltos entre `1` y `30` minutos (predeterminado `15`), generando dinámicamente
 *       los botones de la columna de minutos (`00`, `15`, `30`, `45`, etc.).
 *
 * @example
 * // @title Turno en formato 12h AM/PM con intervalos de 10 minutos
 * // @desc Muestra tres columnas (`hh`, `mm`, `AM/PM`) guardando `"14:30"` en el input real y `"02:30 PM"` en pantalla.
 * <input type="text"
 *        name="hora_reserva"
 *        class="time-picker"
 *        value="14:30"
 *        placeholder="Elegir horario"
 *        data-format="12h"
 *        data-step="10"
 *        data-max-height="180">
 *
 * @example
 * // @title Horario 24h con medianoche, estado solo lectura y clases ui-*
 * // @desc Configura salto de 5 minutos, altura máxima de columnas y estilos propios en disparador y botones.
 * <div class="flex-column gap10">
 *   <input type="time"
 *          name="apertura"
 *          class="time-picker"
 *          value="00:15"
 *          data-format="24h"
 *          data-step="5"
 *          ui-trigger="br8"
 *          ui-surface="shadow-lg"
 *          ui-btn-primary="bold600"
 *          ui-btn-secondary="text-muted">
 *   <input type="text" name="cierre_fijo" class="time-picker" value="22:00" readonly>
 * </div>
 *
 * @example
 * // @title Registro en jsConfig.json y escucha de cambios horarios
 * // @desc Activa `timePicker` globalmente y escucha el evento `change` emitido al pulsar Aceptar o Limpiar.
 * // En jsConfig.json -> functions.defer:
 * // "timePicker": []
 *
 * import { timePicker } from './Components/timePicker.js';
 * const tpCtrl = timePicker();
 * document.querySelector('[name="hora_reserva"]')?.addEventListener('change', (ev) => {
 *   console.log('Hora ISO 24h:', ev.target.value);
 * });
 *
 * @css .time-picker - Clase activadora en el `<input>` origen (pasa de `type="time"` a `text`)
 * @css .ui-dp-trigger-wrap - Contenedor flex del input visible y el botón de reloj
 * @css .ui-dp-input-display - Campo visual de solo lectura que refleja la hora en formato `12h` o `24h`
 * @css .ui-dp-trigger-btn - Botón disparador con icono de reloj SVG
 * @css .ui-dp-popover - Base compartida del popover flotante (o Bottom-Sheet en móvil)
 * @css .ui-tp-popover - Especialización del popover para disposición de columnas horarias
 * @css .is-inline-preview - Modificador aplicado cuando se previsualiza dentro de Frame Studio
 * @css .ui-tp-columns - Contenedor grid/flex para columnas de hora y minutos
 * @css .has-ampm - Modificador añadido a `.ui-tp-columns` cuando `data-format="12h"` activa la 3.ª columna
 * @css .ui-tp-col - Columna scrolleable individual con `FloatingScroll` (`hour`, `minute` o `ampm`)
 * @css .ui-tp-item - Cada botón seleccionable dentro de una columna horaria
 * @css .active - Señala la hora, minuto o periodo AM/PM actualmente seleccionado
 * @css .ui-dp-footer - Pie con botones Limpiar y Aceptar
 * @css .ui-btn-secondary - Clase base del botón Limpiar
 * @css .ui-btn-primary - Clase base del botón Aceptar
 *
 * @attribute data-format - Formato horario de visualización: `'24h'` o `'12h'` (default: `'24h'`)
 * @attribute data-step - Intervalo en minutos entre botones (`1` a `30`, default: `'15'`)
 * @attribute data-max-height - Altura máxima en px (`>= 80`) de cada columna `.ui-tp-col` (opcional)
 * @attribute placeholder - Texto mostrado cuando no existe valor inicial en el campo (opcional)
 * @attribute disabled - Bloquea interacción sobre el visor y botón de reloj (opcional)
 * @attribute readonly - Bloquea apertura del selector manteniendo el valor legible (opcional)
 * @attribute ui-trigger - Clases CSS aplicadas a `.ui-dp-input-display` (opcional)
 * @attribute ui-surface - Clases CSS aplicadas al popover `.ui-tp-popover` (opcional)
 * @attribute ui-btn-primary - Clases CSS extra añadidas al botón Aceptar (opcional)
 * @attribute ui-btn-secondary - Clases CSS extra añadidas al botón Limpiar (opcional)
 * @attribute data-tp-initialized - Atributo interno `'true'` que evita doble inicialización
 * @attribute data-tp-col - Identificador interno de columna (`hour`, `minute` o `ampm`)
 * @attribute data-val - Valor numérico o AM/PM almacenado internamente en cada `.ui-tp-item`
 *
 * @method close() - Cierra el selector de hora actualmente abierto
 * @method refresh() - Inicializa campos `.time-picker` insertados dinámicamente
 * @method destroy() - Cierra popovers, desmonta listeners globales y limpia el controlador
 *
 * @event fme:floatingOpen - Evento coordinador para cerrar otros dropdowns o pickers abiertos
 * @event fme:renderInlinePreview - Escuchado sobre `.time-picker` para renderizar vista previa en Studio
 *
 * @requires uiFormUtils - Posicionamiento flotante, `FloatingScroll` por columna y reenvío de clases (opcional)
 * @returns {{ close: Function, refresh: Function, destroy: Function }} Controlador del selector de hora
 */

const _tpClockSvgFallback =
  '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
  '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';

function _tpTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') return ui.t(key, params, fallback);
  if (typeof window !== 'undefined' && typeof window.t === 'function') return window.t(key, params, fallback);
  return fallback;
}

function _tpPad2(n) {
  return String(n).padStart(2, '0');
}

function _tpParseTime(rawValue) {
  const parts = String(rawValue || '09:00').trim().split(':');
  const rawHour = Number.parseInt(parts[0], 10);
  const rawMin = Number.parseInt(parts[1], 10);

  const hour24 = Number.isFinite(rawHour) ? Math.max(0, Math.min(23, rawHour)) : 9;
  const min = Number.isFinite(rawMin) ? Math.max(0, Math.min(59, rawMin)) : 0;
  return { hour24, min };
}

function _tpFormatDisplay(rawValue, is12h) {
  if (!rawValue || !String(rawValue).trim()) return '';
  const { hour24, min } = _tpParseTime(rawValue);
  if (!is12h) {
    return `${_tpPad2(hour24)}:${_tpPad2(min)}`;
  }
  const ampm = hour24 >= 12 ? 'PM' : 'AM';
  const h12 = hour24 % 12 === 0 ? 12 : hour24 % 12;
  return `${_tpPad2(h12)}:${_tpPad2(min)} ${ampm}`;
}

export function timePicker() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { close: () => {}, refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeTimePickerBound && window.__fmeTimePickerController) {
    window.__fmeTimePickerController.refresh();
    return window.__fmeTimePickerController;
  }

  const ui = window.FmeUi || null;
  const clockIcon = () => (ui && ui.ICONS && ui.ICONS.clock ? ui.ICONS.clock : _tpClockSvgFallback);

  let activePopover = null;
  let activeBackdrop = null;
  let activeInput = null;
  let activeWrap = null;

  function closePopover() {
    if (!activePopover) return;
    if (ui && typeof ui.detachFloatingScroll === 'function') {
      activePopover.querySelectorAll('.ui-tp-col').forEach((col) => ui.detachFloatingScroll(col));
      ui.detachFloatingScroll(activePopover);
    }
    if (activePopover.parentNode) activePopover.parentNode.removeChild(activePopover);
    if (activeBackdrop && activeBackdrop.parentNode) activeBackdrop.parentNode.removeChild(activeBackdrop);
    activePopover = null;
    activeBackdrop = null;
    activeInput = null;
    activeWrap = null;
  }

  function openPopover(input, displayInput, options = {}) {
    if (input.disabled || input.readOnly) return;

    const inlineHost = options.inlineHost || null;
    const isInline = Boolean(inlineHost);

    if (!isInline && activePopover && activeInput === input) {
      closePopover();
      return;
    }
    if (!isInline) {
      closePopover();
      document.dispatchEvent(new CustomEvent('fme:floatingOpen', { detail: { owner: 'timePicker', input } }));
      activeInput = input;
      activeWrap = displayInput.closest('.ui-dp-trigger-wrap');
    }

    const is12h = (input.getAttribute('data-format') || '24h').toLowerCase() === '12h';
    const step = Math.max(1, Math.min(30, Number.parseInt(input.getAttribute('data-step') || '15', 10) || 15));

    const parsed = _tpParseTime(input.value || '09:00');
    let selHour24 = parsed.hour24;
    let selMin = parsed.min;
    let selAmPm = selHour24 >= 12 ? 'PM' : 'AM';

    const popover = document.createElement('div');
    popover.className = isInline
      ? 'ui-dp-popover ui-tp-popover ui-popover is-inline-preview'
      : 'ui-dp-popover ui-tp-popover ui-popover';
    popover.setAttribute('role', 'dialog');
    popover.setAttribute('aria-label', _tpTr('select_time', {}, 'Seleccionar hora'));
    if (ui) ui.copyUiVars(input, popover);
    const uiSurface = input.getAttribute('ui-surface') || '';
    if (uiSurface && ui) ui.applyClasses(popover, uiSurface);

    popover.addEventListener('click', (e) => e.stopPropagation());
    popover.addEventListener('pointerdown', (e) => e.stopPropagation());
    if (ui) popover.appendChild(ui.createSheetHandle());

    const colsWrap = document.createElement('div');
    colsWrap.className = `ui-tp-columns ${is12h ? 'has-ampm' : ''}`;

    const maxColHeight = Number.parseInt(input.getAttribute('data-max-height') || '', 10);
    const hrCol = document.createElement('div');
    hrCol.className = 'ui-tp-col';
    hrCol.dataset.tpCol = 'hour';
    const minCol = document.createElement('div');
    minCol.className = 'ui-tp-col';
    minCol.dataset.tpCol = 'minute';
    const ampmCol = is12h ? document.createElement('div') : null;
    if (ampmCol) {
      ampmCol.className = 'ui-tp-col';
      ampmCol.dataset.tpCol = 'ampm';
    }

    if (Number.isFinite(maxColHeight) && maxColHeight >= 80) {
      hrCol.style.maxHeight = `${maxColHeight}px`;
      minCol.style.maxHeight = `${maxColHeight}px`;
      if (ampmCol) ampmCol.style.maxHeight = `${maxColHeight}px`;
    }

    const syncButtons = () => {
      const displayHour12 = selHour24 % 12 === 0 ? 12 : selHour24 % 12;
      hrCol.querySelectorAll('.ui-tp-item').forEach((btn) => {
        const val = Number.parseInt(btn.dataset.val, 10);
        btn.classList.toggle('active', is12h ? val === displayHour12 : val === selHour24);
      });
      minCol.querySelectorAll('.ui-tp-item').forEach((btn) => {
        btn.classList.toggle('active', Number.parseInt(btn.dataset.val, 10) === selMin);
      });
      if (ampmCol) {
        ampmCol.querySelectorAll('.ui-tp-item').forEach((btn) => {
          btn.classList.toggle('active', btn.dataset.val === selAmPm);
        });
      }
    };

    const hours = is12h ? Array.from({ length: 12 }, (_, i) => i + 1) : Array.from({ length: 24 }, (_, i) => i);
    hours.forEach((h) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ui-tp-item';
      btn.dataset.val = String(h);
      btn.textContent = _tpPad2(h);
      hrCol.appendChild(btn);
    });

    for (let m = 0; m < 60; m += step) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ui-tp-item';
      btn.dataset.val = String(m);
      btn.textContent = _tpPad2(m);
      minCol.appendChild(btn);
    }

    colsWrap.appendChild(hrCol);
    colsWrap.appendChild(minCol);

    if (ampmCol) {
      ['AM', 'PM'].forEach((ap) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ui-tp-item';
        btn.dataset.val = ap;
        btn.textContent = ap;
        ampmCol.appendChild(btn);
      });
      colsWrap.appendChild(ampmCol);
    }

    // Delegación única sobre las columnas de hora/minuto/AM-PM
    colsWrap.addEventListener('click', (e) => {
      const target = e.target;
      if (!target || typeof target.closest !== 'function') return;
      const btn = target.closest('.ui-tp-item');
      const col = target.closest('.ui-tp-col');
      if (!btn || !col) return;

      const kind = col.dataset.tpCol;
      if (kind === 'hour') {
        const h = Number.parseInt(btn.dataset.val, 10);
        if (!Number.isFinite(h)) return;
        if (is12h) {
          selHour24 = selAmPm === 'PM' ? (h === 12 ? 12 : h + 12) : (h === 12 ? 0 : h);
        } else {
          selHour24 = h;
        }
        syncButtons();
      } else if (kind === 'minute') {
        const m = Number.parseInt(btn.dataset.val, 10);
        if (!Number.isFinite(m)) return;
        selMin = m;
        syncButtons();
      } else if (kind === 'ampm') {
        const ap = btn.dataset.val;
        selAmPm = ap;
        if (ap === 'PM' && selHour24 < 12) selHour24 += 12;
        if (ap === 'AM' && selHour24 >= 12) selHour24 -= 12;
        syncButtons();
      }
    });

    popover.appendChild(colsWrap);

    const footer = document.createElement('div');
    footer.className = 'ui-dp-footer';

    const clearBtn = document.createElement('button');
    clearBtn.type = 'button';
    clearBtn.className = 'ui-btn ui-btn-secondary';
    clearBtn.textContent = _tpTr('clear', {}, 'Limpiar');
    const customSec = input.getAttribute('ui-btn-secondary') || '';
    if (customSec && ui) ui.applyClasses(clearBtn, customSec);
    clearBtn.addEventListener('click', () => {
      input.value = '';
      displayInput.value = '';
      input.dispatchEvent(new Event('change', { bubbles: true }));
      if (!isInline) closePopover();
    });

    const acceptBtn = document.createElement('button');
    acceptBtn.type = 'button';
    acceptBtn.className = 'ui-btn ui-btn-primary';
    acceptBtn.textContent = _tpTr('accept', {}, 'Aceptar');
    const customPrim = input.getAttribute('ui-btn-primary') || '';
    if (customPrim && ui) ui.applyClasses(acceptBtn, customPrim);
    acceptBtn.addEventListener('click', () => {
      const isoTime = `${_tpPad2(selHour24)}:${_tpPad2(selMin)}`;
      const disp = _tpFormatDisplay(isoTime, is12h);
      input.value = isoTime;
      displayInput.value = disp;
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
      if (!isInline) closePopover();
    });

    footer.appendChild(clearBtn);
    footer.appendChild(acceptBtn);
    popover.appendChild(footer);

    syncButtons();

    const attachColsScroll = () => {
      if (ui && typeof ui.attachFloatingScroll === 'function') {
        ui.attachFloatingScroll(hrCol, input);
        ui.attachFloatingScroll(minCol, input);
        if (ampmCol) ui.attachFloatingScroll(ampmCol, input);
      }
    };

    if (isInline) {
      if (ui && typeof ui.detachFloatingScroll === 'function') {
        const prevInline = inlineHost.querySelector('.ui-dp-popover.is-inline-preview');
        if (prevInline) {
          prevInline.querySelectorAll('.ui-tp-col').forEach((c) => ui.detachFloatingScroll(c));
          ui.detachFloatingScroll(prevInline);
        }
      }
      inlineHost.innerHTML = '';
      inlineHost.appendChild(popover);
      attachColsScroll();
      return;
    }

    document.body.appendChild(popover);

    if (ui && typeof ui.positionFloating === 'function') {
      const pos = ui.positionFloating(popover, displayInput, {
        sourceEl: input,
        fallbackWidth: 248,
        fallbackHeight: 280,
        onBackdropClick: closePopover
      });
      activeBackdrop = pos.backdrop;
    } else {
      const rect = displayInput.getBoundingClientRect();
      popover.style.top = `${rect.bottom + 8}px`;
      popover.style.left = `${rect.left}px`;
    }

    activePopover = popover;
    attachColsScroll();
  }

  function initTimePickers() {
    document.querySelectorAll('.time-picker:not([data-tp-initialized])').forEach((input) => {
      if (!input.parentNode) return;
      input.dataset.tpInitialized = 'true';
      if (input.type === 'time') input.type = 'text';

      const is12h = (input.getAttribute('data-format') || '24h').toLowerCase() === '12h';

      const wrap = document.createElement('div');
      wrap.className = 'ui-dp-trigger-wrap';
      if (ui) ui.copyUiVars(input, wrap);

      const displayInput = document.createElement('input');
      displayInput.type = 'text';
      displayInput.readOnly = true;
      displayInput.disabled = input.disabled;
      displayInput.className = 'ui-dp-input-display';
      displayInput.placeholder = input.getAttribute('placeholder') || _tpTr('select_time', {}, 'Seleccionar hora');
      displayInput.value = input.value ? _tpFormatDisplay(input.value, is12h) : '';

      if (ui && typeof ui.forwardInputClasses === 'function') {
        ui.forwardInputClasses(input, displayInput);
      }
      if (ui) ui.copyUiVars(input, displayInput);

      const uiTrigger = input.getAttribute('ui-trigger') || '';
      if (uiTrigger && ui) ui.applyClasses(displayInput, uiTrigger);

      const clockBtn = document.createElement('button');
      clockBtn.type = 'button';
      clockBtn.disabled = input.disabled || input.readOnly;
      clockBtn.className = 'ui-dp-trigger-btn';
      clockBtn.setAttribute('aria-label', _tpTr('select_time', {}, 'Seleccionar hora'));
      clockBtn.innerHTML = clockIcon();

      input.insertAdjacentElement('beforebegin', wrap);
      wrap.appendChild(displayInput);
      wrap.appendChild(clockBtn);

      const triggerOpen = (e) => {
        if (input.disabled || input.readOnly) return;
        e.preventDefault();
        e.stopPropagation();
        openPopover(input, displayInput);
      };
      displayInput.addEventListener('click', triggerOpen);
      clockBtn.addEventListener('click', triggerOpen);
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
    if (e.detail && e.detail.owner !== 'timePicker' && activePopover) {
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
    ui.observeDynamic(initTimePickers);
  } else {
    initTimePickers();
    document.addEventListener('previewUpdated', initTimePickers);
  }

  const controller = {
    close: closePopover,
    refresh: initTimePickers,
    destroy: () => {
      closePopover();
      document.removeEventListener('click', onClick);
      document.removeEventListener('focusin', onFocusIn);
      document.removeEventListener('fme:floatingOpen', onFloatingOpen);
      document.removeEventListener('keydown', onKeyDown);
      window.__fmeTimePickerBound = false;
      delete window.__fmeTimePickerController;
    }
  };

  window.__fmeTimePickerBound = true;
  window.__fmeTimePickerController = controller;

  return controller;
}
