/**
 * Componentes de Formulario HTML (Color Picker, Checkbox Switch y Textarea Estándar).
 * Soporta eventos táctiles, Bottom-Sheet móvil, tokens CSS (`--ui-*`), modo oscuro
 * `[data-theme="dark"]` y un único observador dinámico compartido.
 *
 * @function formComponents
 * @description Inicializa selectores de color `.color-picker`, interruptores `.checkbox-switch` y áreas `.ui-textarea` con scroll flotante.
 *
 * @example
 * // HTML - Color Picker y Checkbox Switch
 * <input type="color" name="accent" class="color-picker" value="#38bdf8" data-alpha="true" data-live-target=".preview-box" data-live-prop="backgroundColor">
 * <input type="checkbox"
 *        name="notificaciones"
 *        class="checkbox-switch"
 *        data-option="si,no"
 *        data-label-on="Sí"
 *        data-label-off="No"
 *        ui-size="md">
 *
 * @css .color-picker - Activa el selector avanzado de color HSL/Hex/Swatches
 * @css .checkbox-switch - Convierte un checkbox en interruptor visual animado
 * @css .ui-textarea - Aplica scroll flotante integrado en `<textarea>`
 * @attribute data-alpha - Habilita canal alfa en `.color-picker` cuando vale `'true'` (opcional)
 * @attribute data-live-target - Selector CSS destino para previsualización de color en vivo (opcional)
 * @attribute data-live-prop - Propiedad CSS destino para previsualización en vivo (defecto `'backgroundColor'`)
 * @attribute data-swatches - Lista separada por comas de colores predefinidos (opcional)
 * @attribute data-option - Valores on/off separados por coma en `.checkbox-switch` (opcional)
 * @attribute ui-size - Tamaño del switch: `'sm'`, `'md'` o `'lg'` (opcional)
 *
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
