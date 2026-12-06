/**
 * Conjunto base de controles de formulario HTML: selector de color HSL/Hex, interruptor switch y área con scroll flotante.
 *
 * @function formComponents
 * @description Inicializa de manera unificada mediante un único observador dinámico compartido los
 *              tres controles esenciales de formulario: `colorPicker()` sobre `input[type="color"].color-picker`
 *              (con paleta de muestras personalizables, deslizador HSL, canal alfa `0–100%`, entrada
 *              hexadecimal y previsualización CSS en vivo), `switchInput()` sobre `input[type="checkbox"].checkbox-switch`
 *              (con soporte de `checked` nativo, `<input type="hidden">` espejo para valores desactivados,
 *              tamaños `sm`/`md`/`lg`, gestos táctiles y teclado `Space`/`Enter`) y `standardTextareas()`
 *              sobre `textarea.ui-textarea` con barra de desplazamiento flotante reactiva.
 *
 * @note Tanto `formComponents()` (recomendado en `jsConfig.json`) como las exportaciones individuales
 *       `colorPicker()`, `switchInput()` y `standardTextareas()` comparten el registro dinámico único y
 *       heredan variables `--ui-*` mediante `uiFormUtils.js`, adaptándose a Bottom-Sheet en móvil.
 * @note En `.checkbox-switch`, si el HTML incluye el atributo heredado `active="1"` este prevalece; si se
 *       omite, se respeta íntegramente el atributo booleano nativo `checked` de HTML5.
 *
 * @example
 * // @title Formulario completo de preferencias con Color Picker Alfa, Switches y Textarea
 * // @desc Combina un selector de color con vista previa en vivo (`.preview-card`), dos interruptores de estado y notas largas.
 * <form class="flex-column gap15 p20 card">
 *   <div class="preview-card p15 br8" style="background: #3B82F6; color: #fff;">Vista previa de acento</div>
 *
 *   <label class="flex-row gap10 align-center">
 *     <input type="color" name="brand_color" class="color-picker" value="#3B82F6"
 *            data-alpha="true" data-alpha-value="90"
 *            data-swatches="#3B82F6,#10B981,#F59E0B,#EF4444,#8B5CF6,#111827"
 *            data-live-target=".preview-card" data-live-prop="backgroundColor">
 *     <span>#3B82F6</span>
 *   </label>
 *
 *   <label class="flex-row gap10 align-center">
 *     <input type="checkbox" name="notificaciones" class="checkbox-switch"
 *            checked data-option="si,no" data-label-on="Activadas" data-label-off="Silenciadas" ui-size="md">
 *     <span>Notificaciones por correo</span>
 *   </label>
 *
 *   <label class="flex-row gap10 align-center">
 *     <input type="checkbox" name="mantenimiento" class="checkbox-switch" ui-size="lg">
 *     <span>Modo mantenimiento</span>
 *   </label>
 *
 *   <textarea name="observaciones" class="ui-textarea" rows="4" placeholder="Escribe detalles adicionales..."></textarea>
 * </form>
 *
 * @example
 * // @title Personalización de botones y superficie del Color Picker
 * // @desc Aplica clases del framework al botón principal, disparador y popover flotante mediante `ui-*`.
 * <input type="color" name="theme_accent" class="color-picker" value="#17B978"
 *        ui-trigger="br8 p5"
 *        ui-surface="shadow-lg br12"
 *        ui-btn-primary="btn-success bold600">
 *
 * @example
 * // @title Registro en jsConfig.json e importación modular selectiva
 * // @desc Activa todos los componentes con `formComponents` o importa únicamente `switchInput` y escucha `fme:colorPreview`.
 * // En jsConfig.json -> functions.defer:
 * // "formComponents": []
 *
 * import { formComponents } from './Components/formComponents.js';
 * formComponents();
 * document.addEventListener('fme:colorPreview', (ev) => {
 *   console.log('Color en vivo:', ev.detail.name, ev.detail.hex);
 * });
 *
 * @css .color-picker - Activador sobre `<input type="color">` para abrir el selector HSL/Hex
 * @css .checkbox-switch - Activador sobre `<input type="checkbox">` para convertirlo en interruptor
 * @css .ui-textarea - Enlaza `FloatingScroll` dinámico a `<textarea>` multilínea
 * @css .custom-color-picker-popover - Popover flotante del selector de color (o Bottom-Sheet en móvil)
 * @css .ui-popover - Base visual flotante compartida adaptada a tokens `--ui-*`
 * @css .is-inline-preview - Modificador aplicado al renderizarse incrustado en Frame Studio
 * @css .ui-color-grid - Rejilla de botones de muestras predefinidas
 * @css .custom-picker-swatch - Cada botón circular de color predefinido
 * @css .active - Señala la muestra activa seleccionada dentro de `.ui-color-grid`
 * @css .ui-color-slider-group - Contenedor de las barras HSL y alfa
 * @css .ui-color-label - Etiqueta de cada deslizador (`Tono`, `Saturación`, `Brillo`, `Opacidad`)
 * @css .ui-color-track - Pista con gradiente lineal interactiva arrastrable
 * @css .ui-color-track-thumb - Tirador móvil de posición sobre cada pista
 * @css .ui-color-alpha-checker - Fondo ajedrezado para visualizar transparencia en canal alfa
 * @css .ui-color-footer - Fila inferior con previsualización, input hexadecimal y botón confirmar
 * @css .ui-color-preview-dot - Muestra circular con el color compuesto resultante
 * @css .ui-hex-input - Campo editable hexadecimal `#RRGGBB`
 * @css .ui-btn - Clase base del botón de confirmación del selector
 * @css .ui-btn-primary - Estilo primario aplicado al botón de aceptar
 * @css .checkbox-switch-container - Wrapper `<label role="switch">` generado alrededor del checkbox
 * @css .switch-sm - Variante compacta aplicada cuando `ui-size="sm"`
 * @css .switch-lg - Variante amplia aplicada cuando `ui-size="lg"`
 * @css .checkbox-switch-track - Carril animado del interruptor
 * @css .checkbox-switch-thumb - Indicador deslizante interno del interruptor
 * @css .checkbox-switch-label - Texto dinámico renderizado con `data-label-on` / `data-label-off`
 *
 * @attribute data-alpha - Habilita el deslizador de opacidad cuando vale `'true'` en `.color-picker` (opcional)
 * @attribute data-alpha-value - Porcentaje de opacidad (`0`–`100`) leído/escrito sobre el dataset del color picker (default: `'100'`)
 * @attribute data-swatches - Lista separada por comas de hexadecimales `#RRGGBB` personalizados para la paleta (opcional)
 * @attribute data-live-target - Selector CSS cuyos nodos actualizarán su estilo en tiempo real al mover los sliders (opcional)
 * @attribute data-live-prop - Propiedad DOM CSS modificada en `data-live-target` (default: `'backgroundColor'`)
 * @attribute ui-surface - Clases CSS aplicadas al popover `.custom-color-picker-popover` (alias: `style-box`, `data-style-box`)
 * @attribute ui-trigger - Clases CSS aplicadas al `<input type="color">` disparador (alias: `style-color`, `data-style-color`)
 * @attribute ui-btn-primary - Clases extra aplicadas al botón confirmar del popover (alias: `ui-btn-save`)
 * @attribute data-option - Par de valores `'activo,inactivo'` enviados al marcar o desmarcar `.checkbox-switch` (default: `'true,false'`)
 * @attribute active - Atributo heredado opcional (`'1'` activado / `'2'` desactivado); si no existe se respeta `checked`
 * @attribute ui-size - Escala visual del interruptor: `'sm'`, `'md'` o `'lg'` (default: `'md'`)
 * @attribute data-label-on - Texto de estado visible cuando el interruptor está activado (opcional)
 * @attribute data-label-off - Texto de estado visible cuando el interruptor está desactivado (opcional)
 * @attribute data-cp-styled - Atributo interno `'true'` para evitar estilizado duplicado en color pickers
 * @attribute data-switch-initialized - Atributo interno `'true'` para evitar envolver switches dos veces
 * @attribute data-ta-scroll-initialized - Atributo interno `'true'` para evitar enlazar múltiples `FloatingScroll` al textarea
 *
 * @method formComponents() - Inicializa en conjunto `colorPicker`, `switchInput` y `standardTextareas`
 * @method colorPicker() - Activa exclusivamente el selector avanzado sobre `input[type="color"].color-picker`
 * @method switchInput() - Activa exclusivamente los interruptores sobre `input[type="checkbox"].checkbox-switch`
 * @method standardTextareas() - Activa exclusivamente el scroll flotante sobre `textarea.ui-textarea`
 *
 * @event fme:colorPreview - Disparado en el input al arrastrar sliders o swatches con `{ name, hex, input }`
 * @event fme:floatingOpen - Evento coordinador para cerrar popovers abiertos de otros controles flotantes
 * @event fme:renderInlinePreview - Escuchado en `.color-picker` para renderizar previsualización embebida en Studio
 *
 * @requires uiFormUtils - Utilidades `window.FmeUi` para posicionamiento flotante, arrastre y reenvío de clases (opcional)
 * @returns {void}
 */

const _fcDynamicCallbacks = new Set();
let _fcObserverAttached = false;

const _fcDefaultPresets = [
  '#FF4B4B', '#FF8E53', '#FFD369', '#4E9F3D', '#17B978',
  '#3F72AF', '#3D84B8', '#3F51B5', '#8A39E1', '#D1345B',
  '#111111', '#555555', '#888888', '#CCCCCC', '#FFFFFF'
];

const _fcLegacyPreviewTargets = {
  back_perfil: { selector: '.back-card, .back-card-container', prop: 'backgroundColor' },
  colorText: { selector: '.desc-hero-regular, .desc-hero-big, .desc-hero-mini, p, .color-text', prop: 'color', excludeClosest: '.theme-button' },
  titleColor: { selector: '.title-hero-regular, .title-hero-big, .title-hero-mini, h1, h2, h3', prop: 'color' },
  back: { selector: '.theme-button', prop: 'backgroundColor' },
  color: { selector: '.theme-button', prop: 'color' }
};

function _fcTr(key, params = {}, fallback = '') {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.t === 'function') {
    return ui.t(key, params, fallback);
  }
  if (typeof window !== 'undefined' && typeof window.t === 'function') {
    return window.t(key, params, fallback);
  }
  return fallback;
}

function _fcSanitizeClasses(raw) {
  const ui = typeof window !== 'undefined' ? window.FmeUi : null;
  if (ui && typeof ui.sanitizeClassList === 'function') {
    return ui.sanitizeClassList(raw);
  }
  return String(raw || '')
    .split(/\s+/)
    .map((c) => c.trim())
    .filter((c) => c !== '' && /^[a-zA-Z0-9_:\[\].-]+$/.test(c));
}

function _fcRegisterDynamic(fn) {
  _fcDynamicCallbacks.add(fn);
  fn();

  if (_fcObserverAttached || typeof document === 'undefined' || typeof window === 'undefined') {
    return;
  }
  _fcObserverAttached = true;

  const runAll = () => {
    _fcDynamicCallbacks.forEach((cb) => {
      try {
        cb();
      } catch (err) {
        if (typeof console !== 'undefined' && console.warn) {
          console.warn('FormComponents init error:', err);
        }
      }
    });
  };

  const ui = window.FmeUi || null;
  if (ui && typeof ui.observeDynamic === 'function') {
    ui.observeDynamic(runAll);
  } else {
    ['previewUpdated', 'remoteContentUpdated', 'contentUpdated', 'functionalityReconnect'].forEach((ev) => {
      document.addEventListener(ev, runAll);
    });
  }
}

function _fcHslToHex(h, s, l) {
  const ln = l / 100;
  const a = (s * Math.min(ln, 1 - ln)) / 100;
  const f = (n) => {
    const k = (n + h / 30) % 12;
    const color = ln - a * Math.max(Math.min(k - 3, 9 - k, 1), -1);
    return Math.round(255 * color).toString(16).padStart(2, '0');
  };
  return `#${f(0)}${f(8)}${f(4)}`.toUpperCase();
}

function _fcHexToHsl(hex) {
  const clean = String(hex || '#3B82F6').replace('#', '').slice(0, 6);
  const r = Number.parseInt(clean.slice(0, 2), 16) / 255;
  const g = Number.parseInt(clean.slice(2, 4), 16) / 255;
  const b = Number.parseInt(clean.slice(4, 6), 16) / 255;
  const max = Math.max(r, g, b);
  const min = Math.min(r, g, b);
  let h = 0;
  let s = 0;
  const l = (max + min) / 2;

  if (max !== min) {
    const d = max - min;
    s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
    switch (max) {
      case r:
        h = (g - b) / d + (g < b ? 6 : 0);
        break;
      case g:
        h = (b - r) / d + 2;
        break;
      case b:
        h = (r - g) / d + 4;
        break;
    }
    h /= 6;
  }
  return { h: Math.round(h * 360), s: Math.round(s * 100), l: Math.round(l * 100) };
}

function _fcUpdateLivePreviewColor(name, hex, inputElement = null) {
  if (!hex) return;

  if (inputElement) {
    inputElement.dispatchEvent(
      new CustomEvent('fme:colorPreview', {
        bubbles: true,
        detail: { name: name || '', hex, input: inputElement }
      })
    );

    const liveTargetSel = inputElement.getAttribute('data-live-target');
    if (liveTargetSel) {
      const prop = inputElement.getAttribute('data-live-prop') || 'backgroundColor';
      try {
        document.querySelectorAll(liveTargetSel).forEach((el) => {
          el.style[prop] = hex;
        });
      } catch {
        // Selector inválido en atributo del usuario
      }
    }
  }

  if (!name) return;
  const legacyCfg = _fcLegacyPreviewTargets[name];
  if (!legacyCfg) return;

  const preview = document.querySelector('.user-profile-preview');
  if (!preview) return;

  preview.querySelectorAll(legacyCfg.selector).forEach((el) => {
    if (legacyCfg.excludeClosest && el.closest(legacyCfg.excludeClosest)) return;
    el.style[legacyCfg.prop] = hex;
  });
}

export function colorPicker() {
  if (typeof document === 'undefined' || typeof window === 'undefined') return;
  if (window.__fmeColorPickerBound) return;
  window.__fmeColorPickerBound = true;

  const ui = window.FmeUi || null;

  let activePopover = null;
  let activeBackdrop = null;
  let activeInput = null;

  function closeActivePopover(confirm = false) {
    if (!activePopover) return;
    const inputRef = activeInput;
    const popoverRef = activePopover;
    const backdropRef = activeBackdrop;

    activePopover = null;
    activeInput = null;
    activeBackdrop = null;

    if (ui && typeof ui.detachFloatingScroll === 'function') {
      ui.detachFloatingScroll(popoverRef);
    }
    if (popoverRef && popoverRef.parentNode) popoverRef.parentNode.removeChild(popoverRef);
    if (backdropRef && backdropRef.parentNode) backdropRef.parentNode.removeChild(backdropRef);

    if (confirm && inputRef) {
      const currentInput = inputRef.id ? (document.getElementById(inputRef.id) || inputRef) : inputRef;
      const labelText = currentInput.closest('label')?.querySelector('p, span');
      if (labelText && currentInput.value) labelText.textContent = currentInput.value;
      currentInput.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }

  function createColorTrack(initialPct, gradientCss, onRatio) {
    const track = document.createElement('div');
    track.className = 'ui-color-track';
    track.style.background = gradientCss;

    const thumb = document.createElement('div');
    thumb.className = 'ui-color-track-thumb';
    thumb.style.left = `${Math.max(0, Math.min(100, initialPct))}%`;
    track.appendChild(thumb);

    const setRatio = (r) => {
      thumb.style.left = `${Math.round(r * 1000) / 10}%`;
      onRatio(r);
    };

    if (ui && typeof ui.bindDragValue === 'function') {
      ui.bindDragValue(track, setRatio);
    } else {
      track.addEventListener('pointerdown', (e) => {
        const rect = track.getBoundingClientRect();
        if (rect.width <= 0) return;
        const r = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
        setRatio(r);
      });
    }

    return { track, thumb };
  }

  function openCustomColorPicker(input, trigger, options = {}) {
    const inlineHost = options.inlineHost || null;
    const isInline = Boolean(inlineHost);

    if (!isInline && activePopover && activeInput === input) {
      closeActivePopover(true);
      return;
    }

    if (!isInline) {
      closeActivePopover(true);
      document.dispatchEvent(new CustomEvent('fme:floatingOpen', { detail: { owner: 'colorPicker', input } }));
      activeInput = input;
    }

    const inputId = input.id;
    const showAlpha = input.getAttribute('data-alpha') === 'true';
    const customSwatchesRaw = input.getAttribute('data-swatches') || '';
    const palette = customSwatchesRaw
      ? customSwatchesRaw.split(',').map((c) => c.trim()).filter((c) => /^#[0-9a-f]{3,8}$/i.test(c))
      : _fcDefaultPresets;

    function getLiveInput() {
      if (inputId) {
        const live = document.getElementById(inputId);
        if (live) return live;
      }
      return input;
    }

    const popover = document.createElement('div');
    popover.className = isInline
      ? 'custom-color-picker-popover ui-popover is-inline-preview'
      : 'custom-color-picker-popover ui-popover';
    popover.setAttribute('role', 'dialog');
    popover.setAttribute('aria-label', _fcTr('select_color', {}, 'Color'));
    if (ui) ui.copyUiVars(input, popover);

    const boxClasses = input.getAttribute('ui-surface') || input.getAttribute('style-box') || input.dataset.styleBox || '';
    if (boxClasses) {
      _fcSanitizeClasses(boxClasses).forEach((cls) => popover.classList.add(cls));
    }

    popover.addEventListener('click', (e) => e.stopPropagation());
    popover.addEventListener('pointerdown', (e) => e.stopPropagation());
    if (ui) popover.appendChild(ui.createSheetHandle());

    let currentValue = (input.value || '#3B82F6').toUpperCase();
    if (!/^#[0-9A-F]{6}$/i.test(currentValue)) currentValue = '#3B82F6';
    const hslState = _fcHexToHsl(currentValue);

    const parsedAlpha = Number.parseInt(input.dataset ? input.dataset.alphaValue : '', 10);
    let alphaVal = Number.isFinite(parsedAlpha) ? Math.max(0, Math.min(100, parsedAlpha)) : 100;

    const grid = document.createElement('div');
    grid.className = 'ui-color-grid';
    const swatchEls = [];

    const clearActiveSwatches = () => {
      swatchEls.forEach((s) => s.classList.remove('active'));
    };

    const syncUiState = (hex, emitLive = true) => {
      const liveInput = getLiveInput();
      const baseHex = hex.slice(0, 7).toUpperCase();
      liveInput.value = baseHex;
      liveInput.style.backgroundColor = baseHex;
      if (showAlpha) {
        liveInput.dataset.alphaValue = String(alphaVal);
      }

      const displayColor = showAlpha && alphaVal < 100
        ? `color-mix(in srgb, ${baseHex} ${alphaVal}%, transparent)`
        : baseHex;

      hexInput.value = baseHex;
      preview.style.background = displayColor;

      const labelText = liveInput.closest('label')?.querySelector('p, span');
      if (labelText) labelText.textContent = baseHex;

      satTrackObj.track.style.background = `linear-gradient(to right, ${_fcHslToHex(hslState.h, 0, hslState.l)}, ${_fcHslToHex(hslState.h, 100, hslState.l)})`;
      lightTrackObj.track.style.background = `linear-gradient(to right, ${_fcHslToHex(hslState.h, hslState.s, 0)}, ${_fcHslToHex(hslState.h, hslState.s, 50)}, ${_fcHslToHex(hslState.h, hslState.s, 100)})`;
      if (alphaTrackObj) {
        alphaTrackObj.track.style.background = `linear-gradient(to right, transparent, ${baseHex})`;
      }

      _fcUpdateLivePreviewColor(liveInput.name, baseHex, liveInput);
      if (emitLive) liveInput.dispatchEvent(new Event('input', { bubbles: true }));
    };

    (palette.length ? palette : _fcDefaultPresets).forEach((color) => {
      const swatch = document.createElement('button');
      swatch.type = 'button';
      swatch.className = 'custom-picker-swatch';
      swatch.style.backgroundColor = color;
      swatch.setAttribute('aria-label', color);
      if (color.toUpperCase() === currentValue) swatch.classList.add('active');

      swatch.addEventListener('click', () => {
        clearActiveSwatches();
        swatch.classList.add('active');
        const parsed = _fcHexToHsl(color);
        hslState.h = parsed.h;
        hslState.s = parsed.s;
        hslState.l = parsed.l;
        hueTrackObj.thumb.style.left = `${(hslState.h / 360) * 100}%`;
        satTrackObj.thumb.style.left = `${hslState.s}%`;
        lightTrackObj.thumb.style.left = `${hslState.l}%`;
        syncUiState(color, true);
      });
      swatchEls.push(swatch);
      grid.appendChild(swatch);
    });
    popover.appendChild(grid);

    const slidersContainer = document.createElement('div');
    slidersContainer.className = 'ui-color-slider-group';

    const hueLabel = document.createElement('div');
    hueLabel.className = 'ui-color-label';
    hueLabel.textContent = _fcTr('hue', {}, 'Tono');
    slidersContainer.appendChild(hueLabel);

    const hueTrackObj = createColorTrack(
      (hslState.h / 360) * 100,
      'linear-gradient(to right, #ff0000 0%, #ffff00 17%, #00ff00 33%, #00ffff 50%, #0000ff 67%, #ff00ff 83%, #ff0000 100%)',
      (r) => {
        hslState.h = Math.round(r * 360);
        clearActiveSwatches();
        syncUiState(_fcHslToHex(hslState.h, hslState.s, hslState.l), true);
      }
    );
    slidersContainer.appendChild(hueTrackObj.track);

    const satLabel = document.createElement('div');
    satLabel.className = 'ui-color-label';
    satLabel.textContent = _fcTr('saturation', {}, 'Saturación');
    slidersContainer.appendChild(satLabel);

    const satTrackObj = createColorTrack(
      hslState.s,
      `linear-gradient(to right, ${_fcHslToHex(hslState.h, 0, hslState.l)}, ${_fcHslToHex(hslState.h, 100, hslState.l)})`,
      (r) => {
        hslState.s = Math.round(r * 100);
        clearActiveSwatches();
        syncUiState(_fcHslToHex(hslState.h, hslState.s, hslState.l), true);
      }
    );
    slidersContainer.appendChild(satTrackObj.track);

    const lightLabel = document.createElement('div');
    lightLabel.className = 'ui-color-label';
    lightLabel.textContent = _fcTr('lightness', {}, 'Brillo');
    slidersContainer.appendChild(lightLabel);

    const lightTrackObj = createColorTrack(
      hslState.l,
      `linear-gradient(to right, ${_fcHslToHex(hslState.h, hslState.s, 0)}, ${_fcHslToHex(hslState.h, hslState.s, 50)}, ${_fcHslToHex(hslState.h, hslState.s, 100)})`,
      (r) => {
        hslState.l = Math.round(r * 100);
        clearActiveSwatches();
        syncUiState(_fcHslToHex(hslState.h, hslState.s, hslState.l), true);
      }
    );
    slidersContainer.appendChild(lightTrackObj.track);

    let alphaTrackObj = null;
    if (showAlpha) {
      const alphaLabel = document.createElement('div');
      alphaLabel.className = 'ui-color-label';
      alphaLabel.textContent = _fcTr('opacity', {}, 'Opacidad');
      slidersContainer.appendChild(alphaLabel);

      const alphaChecker = document.createElement('div');
      alphaChecker.className = 'ui-color-alpha-checker';
      alphaTrackObj = createColorTrack(
        alphaVal,
        `linear-gradient(to right, transparent, ${currentValue})`,
        (r) => {
          alphaVal = Math.round(r * 100);
          syncUiState(_fcHslToHex(hslState.h, hslState.s, hslState.l), true);
        }
      );
      alphaChecker.appendChild(alphaTrackObj.track);
      slidersContainer.appendChild(alphaChecker);
    }

    popover.appendChild(slidersContainer);

    const footer = document.createElement('div');
    footer.className = 'ui-color-footer';

    const preview = document.createElement('div');
    preview.className = 'ui-color-preview-dot';
    preview.style.backgroundColor = currentValue;

    const hexInput = document.createElement('input');
    hexInput.type = 'text';
    hexInput.className = 'ui-hex-input';
    hexInput.value = currentValue;
    hexInput.maxLength = 7;

    hexInput.addEventListener('input', () => {
      let hex = hexInput.value.trim();
      if (!hex.startsWith('#')) hex = '#' + hex;
      if (/^#[0-9A-F]{6}$/i.test(hex)) {
        const parsed = _fcHexToHsl(hex);
        hslState.h = parsed.h;
        hslState.s = parsed.s;
        hslState.l = parsed.l;
        hueTrackObj.thumb.style.left = `${(hslState.h / 360) * 100}%`;
        satTrackObj.thumb.style.left = `${hslState.s}%`;
        lightTrackObj.thumb.style.left = `${hslState.l}%`;
        syncUiState(hex.toUpperCase(), true);
      }
    });

    const btnClasses = ['ui-btn', 'ui-btn-primary'];
    const customBtnCls = input.getAttribute('ui-btn-primary') || input.getAttribute('ui-btn-save') || '';
    if (customBtnCls) btnClasses.push(..._fcSanitizeClasses(customBtnCls));

    const acceptBtn = document.createElement('button');
    acceptBtn.type = 'button';
    acceptBtn.className = btnClasses.join(' ');
    acceptBtn.textContent = _fcTr('accept', {}, 'Aceptar');
    acceptBtn.addEventListener('click', () => {
      if (isInline) {
        getLiveInput().dispatchEvent(new Event('change', { bubbles: true }));
        return;
      }
      closeActivePopover(true);
    });

    footer.appendChild(preview);
    footer.appendChild(hexInput);
    footer.appendChild(acceptBtn);
    popover.appendChild(footer);

    if (isInline) {
      inlineHost.innerHTML = '';
      inlineHost.appendChild(popover);
      return;
    }

    document.body.appendChild(popover);
    activePopover = popover;

    if (ui && typeof ui.positionFloating === 'function') {
      const pos = ui.positionFloating(popover, trigger, {
        sourceEl: input,
        fallbackWidth: 272,
        fallbackHeight: 350,
        onBackdropClick: () => closeActivePopover(true)
      });
      activeBackdrop = pos.backdrop;
    } else {
      const rect = trigger.getBoundingClientRect();
      popover.style.top = `${Math.round(rect.bottom + 8)}px`;
      popover.style.left = `${Math.max(10, Math.round(rect.left))}px`;
    }

    if (ui && typeof ui.attachFloatingScroll === 'function') {
      ui.attachFloatingScroll(popover, input);
    }
  }

  function styleColorPickers() {
    document.querySelectorAll('input[type="color"].color-picker:not([data-cp-styled])').forEach((input) => {
      input.dataset.cpStyled = 'true';
      const styleClasses = input.getAttribute('style-color') || input.getAttribute('ui-trigger') || input.dataset.styleColor || '';
      if (styleClasses) {
        _fcSanitizeClasses(styleClasses).forEach((cls) => input.classList.add(cls));
      }
      if (/^#[0-9a-f]{3,8}$/i.test(input.value || '')) {
        input.style.backgroundColor = input.value;
      }
      input.addEventListener('fme:renderInlinePreview', (ev) => {
        if (ev.detail && ev.detail.host) {
          openCustomColorPicker(input, input, { inlineHost: ev.detail.host });
        }
      });
    });
  }

  document.addEventListener('click', (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;

    const cpInput = target.closest('input[type="color"].color-picker');
    if (cpInput) {
      e.preventDefault();
      e.stopPropagation();
      openCustomColorPicker(cpInput, cpInput);
      return;
    }

    const colorLabel = target.closest('label');
    if (colorLabel) {
      const innerInput = colorLabel.querySelector('input[type="color"].color-picker');
      if (innerInput && target !== innerInput) {
        e.preventDefault();
        e.stopPropagation();
        openCustomColorPicker(innerInput, innerInput);
        return;
      }
    }

    if (activePopover && !activePopover.contains(target)) {
      closeActivePopover(true);
    }
  });

  document.addEventListener('focusin', (e) => {
    if (!activePopover) return;
    const target = e.target;
    if (activePopover.contains(target) || (activeInput && target === activeInput)) return;
    closeActivePopover(true);
  });

  document.addEventListener('fme:floatingOpen', (e) => {
    if (e.detail && e.detail.owner !== 'colorPicker' && activePopover) {
      closeActivePopover(true);
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && activePopover) {
      closeActivePopover(false);
    }
  });

  _fcRegisterDynamic(styleColorPickers);
}

export function switchInput() {
  if (typeof document === 'undefined' || typeof window === 'undefined') return;
  if (window.__fmeSwitchInputBound) return;
  window.__fmeSwitchInputBound = true;

  const ui = window.FmeUi || null;

  function initCheckboxSwitches() {
    const checkboxes = document.querySelectorAll('input[type="checkbox"].checkbox-switch:not([data-switch-initialized])');
    checkboxes.forEach((input) => {
      if (!input.parentNode) return;
      input.setAttribute('data-switch-initialized', 'true');

      const optionsAttr = input.getAttribute('data-option') || 'true,false';
      const options = optionsAttr.split(',').map((opt) => opt.trim());
      const valActive = options[0] || 'true';
      const valInactive = options[1] || 'false';

      // Respetar el atributo HTML nativo `checked` cuando NO existe `active` explícito
      if (input.hasAttribute('active')) {
        input.checked = input.getAttribute('active') === '1';
      }
      input.value = valActive;

      let hiddenInput = null;
      if (input.name) {
        const existingHidden = input.previousElementSibling;
        if (
          existingHidden &&
          existingHidden.tagName === 'INPUT' &&
          existingHidden.type === 'hidden' &&
          existingHidden.name === input.name
        ) {
          hiddenInput = existingHidden;
        } else {
          hiddenInput = document.createElement('input');
          hiddenInput.type = 'hidden';
          hiddenInput.name = input.name;
          input.parentNode.insertBefore(hiddenInput, input);
        }
        hiddenInput.value = valInactive;
        hiddenInput.disabled = input.checked;
      }

      const sizeAttr = (input.getAttribute('ui-size') || 'md').toLowerCase();
      const sizeClass = sizeAttr === 'sm' ? 'switch-sm' : (sizeAttr === 'lg' ? 'switch-lg' : '');

      const wrapper = document.createElement('label');
      wrapper.className = `checkbox-switch-container ${sizeClass}`.trim();
      wrapper.setAttribute('role', 'switch');
      wrapper.setAttribute('aria-checked', input.checked ? 'true' : 'false');
      wrapper.setAttribute('tabindex', input.disabled ? '-1' : '0');
      if (input.disabled) wrapper.setAttribute('aria-disabled', 'true');

      if (ui && typeof ui.copyUiVars === 'function') ui.copyUiVars(input, wrapper);
      if (ui && typeof ui.forwardInputClasses === 'function') {
        ui.forwardInputClasses(input, wrapper);
      }

      const track = document.createElement('span');
      track.className = 'checkbox-switch-track';
      const thumb = document.createElement('span');
      thumb.className = 'checkbox-switch-thumb';
      track.appendChild(thumb);

      const labelOn = input.getAttribute('data-label-on') || '';
      const labelOff = input.getAttribute('data-label-off') || '';
      let stateLabel = null;
      if (labelOn || labelOff) {
        stateLabel = document.createElement('span');
        stateLabel.className = 'checkbox-switch-label';
        stateLabel.textContent = input.checked ? (labelOn || labelOff) : (labelOff || labelOn);
      }

      input.parentNode.insertBefore(wrapper, input);
      wrapper.appendChild(input);
      wrapper.appendChild(track);
      if (stateLabel) wrapper.appendChild(stateLabel);

      const syncState = () => {
        if (input.hasAttribute('active')) {
          input.setAttribute('active', input.checked ? '1' : '2');
        }
        wrapper.setAttribute('aria-checked', input.checked ? 'true' : 'false');
        if (hiddenInput) hiddenInput.disabled = input.checked;
        if (stateLabel) stateLabel.textContent = input.checked ? (labelOn || labelOff) : (labelOff || labelOn);
      };

      input.addEventListener('change', syncState);

      wrapper.addEventListener('keydown', (e) => {
        if (input.disabled) return;
        if (e.key === ' ' || e.key === 'Enter') {
          e.preventDefault();
          input.checked = !input.checked;
          input.dispatchEvent(new Event('change', { bubbles: true }));
        }
      });

      let swipeStartX = null;
      wrapper.addEventListener(
        'touchstart',
        (e) => {
          if (!input.disabled && e.touches && e.touches.length === 1) {
            swipeStartX = e.touches[0].clientX;
          }
        },
        { passive: true }
      );
      wrapper.addEventListener(
        'touchend',
        (e) => {
          if (swipeStartX === null || !e.changedTouches || !e.changedTouches.length) return;
          const dx = e.changedTouches[0].clientX - swipeStartX;
          swipeStartX = null;
          if (!input.disabled && Math.abs(dx) > 16) {
            const wantChecked = dx > 0;
            if (input.checked !== wantChecked) {
              input.checked = wantChecked;
              input.dispatchEvent(new Event('change', { bubbles: true }));
            }
          }
        },
        { passive: true }
      );
    });
  }

  _fcRegisterDynamic(initCheckboxSwitches);
}

export function standardTextareas() {
  if (typeof document === 'undefined' || typeof window === 'undefined') return;
  if (window.__fmeStandardTextareaBound) {
    _fcDynamicCallbacks.forEach((cb) => cb());
    return;
  }
  window.__fmeStandardTextareaBound = true;

  const ui = window.FmeUi || null;

  function initStandardTextareas() {
    document.querySelectorAll('textarea.ui-textarea:not([data-ta-scroll-initialized])').forEach((ta) => {
      ta.dataset.taScrollInitialized = 'true';
      if (ui && typeof ui.attachFloatingScroll === 'function') {
        ui.attachFloatingScroll(ta, ta);
      }
      ta.addEventListener('input', () => {
        if (ta.__floatingScrollInstance) {
          ta.__floatingScrollInstance.refresh();
        }
      });
    });
  }

  _fcRegisterDynamic(initStandardTextareas);
}

export function formComponents() {
  colorPicker();
  switchInput();
  standardTextareas();
}
