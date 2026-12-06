/**
 * @module formComponents
 * @function formComponents
 * @description Inicializa controles enriquecidos de formulario propios de la aplicación: reemplaza `input[type="color"].color-picker`
 *              por un popover interactivo (`.custom-color-picker-popover`) con paleta de colores, selector HSL y entrada hexadecimal,
 *              sincroniza switches personalizados (`.checkbox-switch-container`), vincula deslizadores de rango (`input[type="range"]`)
 *              con propiedades de vista previa en vivo (`.user-profile-preview`) y coordina animaciones `.input-note.animate`.
 *
 * @note Sobrescribe el módulo homónimo base del framework (`App/Public/Js/formComponents.js`) para integrar reglas
 *       específicas de vista previa del perfil y rehidratación con `designDraftManager` mediante `window.__formComponents`.
 * @note Se re-ejecuta automáticamente al dispararse `previewUpdated`, `remoteContentUpdated`, `designDraftDiscarded` y `pageshow`.
 *
 * @example
 * // @title Selector de color personalizado con trigger dedicado
 * // @desc Al hacer clic en el label o en `[data-trigger-color]` abre el popover custom sobre `input.color-picker`.
 * <div class="flex-row center-between gap10">
 *   <button type="button" data-trigger-color="theme_bg_color">Elegir color</button>
 *   <input type="color" id="theme_bg_color" name="color_back" class="color-picker" value="#0f172a">
 * </div>
 *
 * @example
 * // @title Input con nota animada al recibir o perder el foco
 * // @desc Coordina `.input-note-opening` en focusin y `.input-note-closing` en focusout.
 * <label class="flex-column gap5">
 *   <span>Nombre público</span>
 *   <input type="text" name="title" placeholder="Tu marca">
 *   <small class="input-note animate">Visible en la cabecera de tu perfil.</small>
 * </label>
 *
 * @example
 * // @title Rehidratación manual tras actualizar formularios vía AJAX
 * // @desc Usa window.__formComponents para reinicializar switches, pickers y rangos en contenido recién inyectado.
 * if (window.__formComponents) {
 *   window.__formComponents.initCheckboxSwitches();
 *   window.__formComponents.styleColorPickers();
 *   window.__formComponents.initCustomRangeSliders();
 * }
 *
 * @css .color-picker - En `input[type="color"]`, intercepta el selector nativo para abrir `.custom-color-picker-popover`
 * @css .custom-color-picker-popover - Popover flotante inyectado por el módulo con swatches, slider de matiz y campo HEX
 * @css .checkbox-switch-container - Contenedor de switch visual sincronizado con el checkbox interno
 * @css .input-note - Nota informativa debajo de inputs que soporta animación cuando combina `.animate` o `.animated`
 * @css .user-profile-preview - Vista previa vinculada en tiempo real a los ajustes de sliders y colores
 *
 * @attribute data-trigger-color - ID del `input[type="color"].color-picker` que abrirá el popover al hacer clic en un disparador externo (opcional)
 * @attribute data-switch-initialized - Marca interna agregada a switches ya inicializados para evitar duplicación de listeners
 * @attribute data-slider-touch-bound - Bandera interna en `input[type="range"]` para gestionar arrastre táctil fluido
 * @attribute data-option - Define la regla visual o propiedad aplicada por un control en vista previa (opcional)
 *
 * @method window.__formComponents.initCheckboxSwitches() - Re-escanea e inicializa el estado visual de `.checkbox-switch-container`
 * @method window.__formComponents.styleColorPickers() - Normaliza y enlaza los controles `input[type="color"].color-picker`
 * @method window.__formComponents.initCustomRangeSliders() - Vincula `input[type="range"]` con vista previa en vivo y eventos táctiles
 *
 * @event previewUpdated - Escuchado en `document` para rehidratar componentes tras actualizaciones de vista previa
 * @event remoteContentUpdated - Escuchado en `document` para inicializar controles en paneles remotos recién cargados
 * @event designDraftDiscarded - Escuchado en `document` para resincronizar estado visual de switches y pickers al descartar
 *
 * @returns {void}
 */
export function formComponents() {
  
  // 1. Inyectar estilos CSS para normalizar input[type="color"] y para el Custom Color Picker
  if (!document.getElementById('default-color-picker-styles')) {
    const style = document.createElement('style');
    style.id = 'default-color-picker-styles';
    style.textContent = `
      input[type="color"].color-picker {
        -webkit-appearance: none;
        -moz-appearance: none;
        appearance: none;
        background: none;
        border: none;
        padding: 0;
        cursor: pointer;
        outline: none;
      }
      input[type="color"].color-picker::-webkit-color-swatch-wrapper {
        padding: 0;
      }
      input[type="color"].color-picker::-webkit-color-swatch {
        border: none;
        border-radius: inherit;
        box-shadow: inherit;
      }
      input[type="color"].color-picker::-moz-color-swatch {
        border: none;
        border-radius: inherit;
        box-shadow: inherit;
      }

      /* Estilos para el Selector de Color Personalizado (Popover) */
      .custom-color-picker-popover {
        position: fixed;
        z-index: 1000300;
        display: flex;
        flex-direction: column;
        gap: 12px;
        animation: pickerFadeIn 0.2s ease-out;
        font-family: inherit;
      }
      
      /* Estilos base con especificidad 0 para facilitar la sobreescritura */
      :where(.custom-color-picker-popover) {
        width: 240px;
        background: #ffffff;
        border: 1px solid #dcdcdc;
        padding: 15px;
        border-radius: 15px;
      }
      :where(.dark-mode) :where(.custom-color-picker-popover) {
        background: #1e1e1e;
        border-color: #333333;
      }
      @keyframes pickerFadeIn {
        from { opacity: 0; transform: translateY(-5px); }
        to { opacity: 1; transform: translateY(0); }
      }
      .custom-picker-swatch {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        cursor: pointer;
        border: 2px solid transparent;
        transition: transform 0.1s ease, border-color 0.1s ease;
      }
      .custom-picker-swatch:hover {
        transform: scale(1.1);
      }
      .custom-picker-swatch.active {
        border-color: #007bff;
        transform: scale(1.05);
      }
      .custom-hue-slider {
        -webkit-appearance: none;
        appearance: none;
        width: 100%;
        height: 12px;
        border-radius: 6px;
        background: linear-gradient(to right, #ff0000, #ffff00, #00ff00, #00ffff, #0000ff, #ff00ff, #ff0000);
        cursor: pointer;
        outline: none;
        border: none;
      }
      .custom-hue-slider::-webkit-slider-thumb {
        -webkit-appearance: none;
        appearance: none;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: #ffffff;
        border: 2px solid #555;
        cursor: pointer;
        box-shadow: 0 2px 4px rgba(0,0,0,0.2);
      }
      .custom-lightness-slider {
        -webkit-appearance: none;
        appearance: none;
        width: 100%;
        height: 12px;
        border-radius: 6px;
        background: linear-gradient(to right, #000000, #808080, #ffffff);
        cursor: pointer;
        outline: none;
        border: none;
      }
      .custom-lightness-slider::-webkit-slider-thumb {
        -webkit-appearance: none;
        appearance: none;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: #ffffff;
        border: 2px solid #555;
        cursor: pointer;
        box-shadow: 0 2px 4px rgba(0,0,0,0.2);
      }
      .custom-saturation-slider {
        -webkit-appearance: none;
        appearance: none;
        width: 100%;
        height: 12px;
        border-radius: 6px;
        background: linear-gradient(to right, #808080, #ff0000);
        cursor: pointer;
        outline: none;
        border: none;
      }
      .custom-saturation-slider::-webkit-slider-thumb {
        -webkit-appearance: none;
        appearance: none;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: #ffffff;
        border: 2px solid #555;
        cursor: pointer;
        box-shadow: 0 2px 4px rgba(0,0,0,0.2);
      }

      /* Estilos para el Checkbox Switch */
      input[type="checkbox"].checkbox-switch {
        display: none !important;
      }
      .checkbox-switch-container {
        display: inline-flex;
        align-items: center;
        cursor: pointer;
        user-select: none;
        vertical-align: middle;
      }
      .checkbox-switch-track {
        position: relative;
        display: inline-block;
        width: 44px;
        height: 24px;
        background-color: #e0e0e0;
        border-radius: 12px;
        transition: background-color 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        border: 1px solid #dcdcdc;
      }
      .checkbox-switch-thumb {
        position: absolute;
        top: 2px;
        left: 2px;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background-color: #ffffff;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        transition: transform 0.2s cubic-bezier(0.4, 0, 0.2, 1), background-color 0.2s ease;
      }
      input[type="checkbox"].checkbox-switch:checked + .checkbox-switch-track {
        background-color: #4cd964;
        border-color: #4cd964;
      }
      input[type="checkbox"].checkbox-switch:checked + .checkbox-switch-track .checkbox-switch-thumb {
        transform: translateX(20px);
      }
      .dark-mode .checkbox-switch-track {
        background-color: #333333;
        border-color: #444444;
      }
      .dark-mode input[type="checkbox"].checkbox-switch:checked + .checkbox-switch-track {
        background-color: #30d158;
        border-color: #30d158;
      }
    `;
    document.head.appendChild(style);
  }

  // 2. Procesar atributos style-color en inputs de tipo color
  function styleColorPickers() {
    const colorPickers = document.querySelectorAll('input[type="color"].color-picker');
    colorPickers.forEach(input => {
      // Clases para el propio input (círculo de color)
      const styleClasses = input.getAttribute('style-color') || input.dataset.styleColor || '';
      if (styleClasses) {
        styleClasses.split(' ').forEach(cls => {
          if (cls.trim() && !input.classList.contains(cls.trim())) {
            input.classList.add(cls.trim());
          }
        });
      }
    });
  }

  // 2b. Inicializar switches de tipo checkbox
  function initCheckboxSwitches() {
    const checkboxes = document.querySelectorAll('input[type="checkbox"].checkbox-switch');
    checkboxes.forEach(input => {
      // Si ya está correctamente envuelto en su contenedor visual, no re-procesar
      if (input.parentElement && input.parentElement.classList.contains('checkbox-switch-container')) {
        return;
      }

      input.removeAttribute('data-switch-initialized');
      input.setAttribute('data-switch-initialized', 'true');
      
      // Ocultar el checkbox original
      input.style.display = 'none';
      
      // Parsear opciones (data-option="true,false")
      const optionsAttr = input.getAttribute('data-option') || 'true,false';
      const options = optionsAttr.split(',').map(opt => opt.trim());
      const valActive = options[0] || 'true';    // ON (Checked, active="1")
      const valInactive = options[1] || 'false'; // OFF (Unchecked, active="2")
      
      // Leer active actual
      let active = input.getAttribute('active') || (input.checked ? '1' : '2');
      
      // Configurar estado inicial
      if (active === '1') {
        input.checked = true;
        input.value = valActive;
      } else {
        input.checked = false;
        input.value = valActive; // El valor del input cuando está marcado
      }
      
      // Crear input oculto previo para enviar el valor inactivo si está unchecked
      let hiddenInput = null;
      if (input.name) {
        // Buscar si ya existe el input oculto (para evitar duplicados en actualizaciones)
        let existingHidden = input.previousElementSibling;
        if (existingHidden && existingHidden.tagName === 'INPUT' && existingHidden.type === 'hidden' && existingHidden.name === input.name) {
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
      
      // Crear la estructura visual del switch
      const wrapper = document.createElement('label');
      wrapper.className = 'checkbox-switch-container';
      
      const track = document.createElement('span');
      track.className = 'checkbox-switch-track';
      
      const thumb = document.createElement('span');
      thumb.className = 'checkbox-switch-thumb';
      
      track.appendChild(thumb);
      
      // Insertar wrapper en lugar del input, e introducir el input y track dentro del wrapper
      input.parentNode.insertBefore(wrapper, input);
      wrapper.appendChild(input);
      wrapper.appendChild(track);
      
      // Evento de cambio
      input.addEventListener('change', () => {
        if (input.checked) {
          input.setAttribute('active', '1');
          if (hiddenInput) {
            hiddenInput.disabled = true;
          }
        } else {
          input.setAttribute('active', '2');
          if (hiddenInput) {
            hiddenInput.disabled = false;
          }
        }
      });
    });
  }

  // 2c. Inicializar controles deslizables con diseño de switch y soporte táctil total
  function initCustomRangeSliders() {
    const sliders = document.querySelectorAll('input[type="range"].custom-range-slider');
    sliders.forEach(slider => {
      // Sincronizar estilo inicial de progreso visual
      const minVal = parseFloat(slider.min) !== undefined && !isNaN(parseFloat(slider.min)) ? parseFloat(slider.min) : 0;
      const maxVal = parseFloat(slider.max) !== undefined && !isNaN(parseFloat(slider.max)) ? parseFloat(slider.max) : 100;
      const curVal = parseFloat(slider.value) !== undefined && !isNaN(parseFloat(slider.value)) ? parseFloat(slider.value) : minVal;
      const initialPct = maxVal > minVal ? Math.max(0, Math.min(100, ((curVal - minVal) / (maxVal - minVal)) * 100)) : 0;
      slider.style.setProperty('--range-progress', `${initialPct}%`);

      if (slider.dataset.sliderTouchBound) return;
      slider.dataset.sliderTouchBound = 'true';

      let isDragging = false;

      const updateValueFromClientX = (clientX) => {
        const rect = slider.getBoundingClientRect();
        if (rect.width <= 0) return;
        const min = parseFloat(slider.min) !== undefined && !isNaN(parseFloat(slider.min)) ? parseFloat(slider.min) : 0;
        const max = parseFloat(slider.max) !== undefined && !isNaN(parseFloat(slider.max)) ? parseFloat(slider.max) : 100;
        const step = parseFloat(slider.step) || 1;

        // El thumb mide 18px (radio de 9px)
        const thumbRadius = 9;
        const usableWidth = Math.max(1, rect.width - (thumbRadius * 2));
        const relativeX = clientX - rect.left - thumbRadius;
        const ratio = Math.max(0, Math.min(1, relativeX / usableWidth));

        let computed = min + ratio * (max - min);
        if (step > 0) {
          computed = Math.round((computed - min) / step) * step + min;
        }
        computed = Math.max(min, Math.min(max, computed));

        slider.value = computed;

        const progressPercent = max > min ? Math.max(0, Math.min(100, ((computed - min) / (max - min)) * 100)) : 0;
        slider.style.setProperty('--range-progress', `${progressPercent}%`);

        // Disparar evento de input inmediato (actualiza preview en vivo)
        slider.dispatchEvent(new Event('input', { bubbles: true }));
      };

      // Eventos Pointer para soporte unificado (touch, stylus, mouse)
      slider.addEventListener('pointerdown', (e) => {
        isDragging = true;
        try {
          slider.setPointerCapture(e.pointerId);
        } catch (_) {}
        updateValueFromClientX(e.clientX);
      });

      slider.addEventListener('pointermove', (e) => {
        if (!isDragging) return;
        updateValueFromClientX(e.clientX);
      });

      const onPointerRelease = (e) => {
        if (!isDragging) return;
        isDragging = false;
        try {
          slider.releasePointerCapture(e.pointerId);
        } catch (_) {}
        slider.dispatchEvent(new Event('change', { bubbles: true }));
      };

      slider.addEventListener('pointerup', onPointerRelease);
      slider.addEventListener('pointercancel', onPointerRelease);

      // Eventos Touch directos para asegurar respuesta táctil fluida en smartphones y tablets
      slider.addEventListener('touchstart', (e) => {
        if (e.cancelable) e.preventDefault();
        isDragging = true;
        if (e.touches && e.touches[0]) {
          updateValueFromClientX(e.touches[0].clientX);
        }
      }, { passive: false });

      slider.addEventListener('touchmove', (e) => {
        if (e.cancelable) e.preventDefault();
        if (!isDragging) return;
        if (e.touches && e.touches[0]) {
          updateValueFromClientX(e.touches[0].clientX);
        }
      }, { passive: false });

      slider.addEventListener('touchend', (e) => {
        if (!isDragging) return;
        isDragging = false;
        slider.dispatchEvent(new Event('change', { bubbles: true }));
      }, { passive: true });

      // Sincronizar --range-progress en cambios por teclado o interacción nativa
      slider.addEventListener('input', () => {
        const curMin = parseFloat(slider.min) !== undefined && !isNaN(parseFloat(slider.min)) ? parseFloat(slider.min) : 0;
        const curMax = parseFloat(slider.max) !== undefined && !isNaN(parseFloat(slider.max)) ? parseFloat(slider.max) : 100;
        const val = parseFloat(slider.value) !== undefined && !isNaN(parseFloat(slider.value)) ? parseFloat(slider.value) : curMin;
        const pct = curMax > curMin ? Math.max(0, Math.min(100, ((val - curMin) / (curMax - curMin)) * 100)) : 0;
        slider.style.setProperty('--range-progress', `${pct}%`);
      });
    });
  }

  // Exponer API global para llamadas inmediatas desde otros scripts (p.ej. designDraftManager)
  window.__formComponents = {
    initCheckboxSwitches,
    styleColorPickers,
    initCustomRangeSliders
  };

  // Inicializar componentes existentes
  styleColorPickers();
  initCheckboxSwitches();
  initCustomRangeSliders();

  // Escuchar eventos de actualización reactiva
  document.addEventListener('previewUpdated', () => {
    styleColorPickers();
    initCheckboxSwitches();
    initCustomRangeSliders();
  });

  document.addEventListener('remoteContentUpdated', () => {
    styleColorPickers();
    initCheckboxSwitches();
    initCustomRangeSliders();
  });

  document.addEventListener('designDraftDiscarded', () => {
    styleColorPickers();
    initCheckboxSwitches();
    initCustomRangeSliders();
  });

  window.addEventListener('pageshow', () => {
    styleColorPickers();
    initCheckboxSwitches();
    initCustomRangeSliders();
  });

  // MutationObserver para capturar cualquier nuevo switch, slider o selector de color inyectado dinámicamente
  if (typeof MutationObserver !== 'undefined') {
    const switchObserver = new MutationObserver((mutations) => {
      let hasNewComponent = false;
      for (const m of mutations) {
        if (m.addedNodes && m.addedNodes.length > 0) {
          for (const node of m.addedNodes) {
            if (node.nodeType === Node.ELEMENT_NODE) {
              if (node.matches && (
                node.matches('input[type="checkbox"].checkbox-switch:not([data-switch-initialized])') ||
                node.matches('input[type="color"].color-picker') ||
                node.matches('input[type="range"].custom-range-slider:not([data-slider-touch-bound])')
              )) {
                hasNewComponent = true;
                break;
              }
              if (node.querySelector && (
                node.querySelector('input[type="checkbox"].checkbox-switch:not([data-switch-initialized])') ||
                node.querySelector('input[type="color"].color-picker') ||
                node.querySelector('input[type="range"].custom-range-slider:not([data-slider-touch-bound])')
              )) {
                hasNewComponent = true;
                break;
              }
            }
          }
        }
        if (hasNewComponent) break;
      }
      if (hasNewComponent) {
        styleColorPickers();
        initCheckboxSwitches();
        initCustomRangeSliders();
      }
    });

    if (document.body) {
      switchObserver.observe(document.body, { childList: true, subtree: true });
    } else {
      document.addEventListener('DOMContentLoaded', () => {
        switchObserver.observe(document.body, { childList: true, subtree: true });
      });
    }
  }

  // 3. Funciones Helper para conversión HSL y HEX
  function hslToHex(h, s, l) {
    l /= 100;
    const a = s * Math.min(l, 1 - l) / 100;
    const f = n => {
      const k = (n + h / 30) % 12;
      const color = l - a * Math.max(Math.min(k - 3, 9 - k, 1), -1);
      return Math.round(255 * color).toString(16).padStart(2, '0');
    };
    return `#${f(0)}${f(8)}${f(4)}`;
  }

  function hexToHsl(hex) {
    let r = parseInt(hex.slice(1, 3), 16) / 255;
    let g = parseInt(hex.slice(3, 5), 16) / 255;
    let b = parseInt(hex.slice(5, 7), 16) / 255;
    let max = Math.max(r, g, b), min = Math.min(r, g, b);
    let h, s, l = (max + min) / 2;
    if (max === min) {
      h = s = 0;
    } else {
      let d = max - min;
      s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
      switch (max) {
        case r: h = (g - b) / d + (g < b ? 6 : 0); break;
        case g: h = (b - r) / d + 2; break;
        case b: h = (r - g) / d + 4; break;
      }
      h /= 6;
    }
    return { h: Math.round(h * 360), s: Math.round(s * 100), l: Math.round(l * 100) };
  }

  // Actualizar la vista previa en vivo en el cliente con alta especificidad
  function updateLivePreviewColor(name, hex, inputElement = null) {
    if (!name || !hex) return;
    const previews = document.querySelectorAll('.user-profile-preview');
    if (!previews.length) return;

    previews.forEach((preview) => {
      if (name === 'back_perfil') {
        preview.style.setProperty('--preview-back-perfil', hex);
        preview.querySelectorAll('.back-card').forEach(el => {
          el.style.setProperty('background', hex, 'important');
          el.style.setProperty('background-color', hex, 'important');
        });
        preview.querySelectorAll('.back-card-container').forEach(el => {
          el.style.setProperty('background', hex, 'important');
          el.style.setProperty('background-color', hex, 'important');
        });
      } else if (name === 'colorText') {
        preview.querySelectorAll('.color-text-card').forEach(el => {
          el.style.setProperty('color', hex, 'important');
        });
        preview.querySelectorAll('.desc-hero-regular, .desc-hero-big, .desc-hero-mini').forEach(el => {
          el.style.setProperty('color', hex, 'important');
        });
        preview.querySelectorAll('.color-text-card p, .color-text-card span').forEach(el => {
          if (!el.closest('.theme-button') && !el.closest('.title-color') && !el.closest('h1, h2, h3, h4')) {
            el.style.setProperty('color', hex, 'important');
          }
        });
      } else if (name === 'titleColor') {
        preview.querySelectorAll('.title-color, .title-hero-regular, .title-hero-big, .title-hero-mini, h1, h2, h3').forEach(el => {
          el.style.setProperty('color', hex, 'important');
        });
      } else if (name === 'back') {
        preview.style.setProperty('--preview-btn-back', hex);
        preview.querySelectorAll('.theme-button').forEach(el => {
          el.style.removeProperty('background-color');
        });
      } else if (name === 'color') {
        preview.style.setProperty('--preview-btn-color', hex);
        preview.querySelectorAll('.theme-button, .theme-button *, .theme-icon').forEach(el => {
          el.style.removeProperty('color');
        });
      } else if (name === 'colorShadow3') {
        preview.style.setProperty('--preview-shadow-color', hex);
        preview.querySelectorAll('.shadow-3').forEach(el => {
          el.style.removeProperty('border-color');
          el.style.removeProperty('box-shadow');
        });
        preview.querySelectorAll('.shadow-3 img').forEach(el => {
          el.style.removeProperty('border-color');
        });
      } else if (name.startsWith('content[')) {
        const itemBlock = inputElement?.closest('.sortable-item');
        const blkId = itemBlock?.getAttribute('data-block-id');
        const blkIdx = itemBlock?.getAttribute('data-index') ?? inputElement?.dataset?.index;
        let targetWrapper = blkId ? preview.querySelector(`[data-block-id="${blkId}"]`) : null;
        if (!targetWrapper && blkIdx !== undefined && blkIdx !== null) {
          targetWrapper = preview.querySelector(`[data-content-index="${blkIdx}"]`);
        }
        if (!targetWrapper) return;

        if (name.includes('bg_color')) {
          targetWrapper.style.backgroundColor = hex;
        } else if (name.includes('title_color')) {
          targetWrapper.querySelectorAll('.campaign-title').forEach(el => { el.style.color = hex; });
        } else if (name.includes('desc_color')) {
          targetWrapper.querySelectorAll('.campaign-desc').forEach(el => { el.style.color = hex; });
        } else if (name.includes('btn_bg_color')) {
          targetWrapper.querySelectorAll('.campaign-button, .campaign-content .modal-btn').forEach(el => { el.style.backgroundColor = hex; });
        } else if (name.includes('btn_text_color')) {
          targetWrapper.querySelectorAll('.campaign-button, .campaign-content .modal-btn').forEach(el => { el.style.color = hex; });
        } else if (name.includes('countdown_bg_color')) {
          targetWrapper.querySelectorAll('.campaign-countdown-box, [data-countdown]').forEach(el => { el.style.backgroundColor = hex; });
        } else if (name.includes('countdown_text_color')) {
          targetWrapper.querySelectorAll('.campaign-countdown-box, .campaign-countdown-box *, [data-countdown], [data-countdown] *').forEach(el => { el.style.color = hex; });
        }
      }
    });
  }

  // Paleta de colores predefinida premium (pasteles, primarios y neutros)
  const presetColors = [
    '#FF4B4B', '#FF8E53', '#FFD369', '#4E9F3D', '#17B978',
    '#3F72AF', '#3D84B8', '#3F51B5', '#8A39E1', '#D1345B',
    '#111111', '#555555', '#888888', '#CCCCCC', '#FFFFFF'
  ];

  let activePopover = null;
  let activeInput = null;

  // Cerrar selector de color y confirmar cambios
  function closeActivePopover(confirm = false) {
    if (!activePopover) return;
    
    const inputRef = activeInput;
    const popoverRef = activePopover;

    activePopover = null;
    activeInput = null;

    if (popoverRef && popoverRef.parentNode) {
      popoverRef.parentNode.removeChild(popoverRef);
    }

    if (confirm && inputRef) {
      const currentInput = inputRef.id ? (document.getElementById(inputRef.id) || inputRef) : inputRef;
      const labelText = currentInput.closest('label')?.querySelector('p, span');
      if (labelText && currentInput.value) {
        labelText.textContent = currentInput.value;
      }
      // Disparar evento de cambio definitivo (indispensable para auto-submit)
      const changeEvent = new Event('change', { bubbles: true });
      currentInput.dispatchEvent(changeEvent);
    }
  }

  // Abrir selector de color personalizado
  function openCustomColorPicker(input, trigger) {
    if (activePopover && activeInput === input) {
      closeActivePopover(true);
      return;
    }

    closeActivePopover(true);

    activeInput = input;
    const inputId = input.id;

    function getLiveInput() {
      if (activeInput && activeInput.isConnected) {
        return activeInput;
      }
      if (inputId) {
        if (trigger && trigger.closest) {
          const container = trigger.closest('.remote-content, .remote-container, form');
          if (container) {
            const scoped = container.querySelector('#' + CSS.escape(inputId));
            if (scoped) return scoped;
          }
        }
        const live = document.getElementById(inputId);
        if (live) return live;
      }
      return activeInput || input;
    }

    // Crear contenedor del popover
    const popover = document.createElement('div');
    popover.className = 'custom-color-picker-popover';
    
    // Obtener clases personalizadas de style-box y aplicarlas al popover
    const boxClasses = input.getAttribute('style-box') || input.dataset.styleBox || '';
    if (boxClasses) {
      boxClasses.split(' ').forEach(cls => {
        if (cls.trim()) {
          popover.classList.add(cls.trim());
        }
      });
    }
    
    // Evitar burbujeo al hacer clic dentro del popover
    popover.addEventListener('click', (e) => e.stopPropagation());

    // 1. Grid de colores predefinidos (swatches)
    const grid = document.createElement('div');
    grid.style.cssText = 'display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin-bottom: 5px;';
    
    let currentValue = (input.value || '#000000').toUpperCase();
    if (!currentValue.startsWith('#') || currentValue.length !== 7) {
      currentValue = '#000000';
    }

    presetColors.forEach(color => {
      const swatch = document.createElement('div');
      swatch.className = 'custom-picker-swatch';
      swatch.style.backgroundColor = color;
      if (color === currentValue) {
        swatch.classList.add('active');
      }

      swatch.addEventListener('click', () => {
        popover.querySelectorAll('.custom-picker-swatch').forEach(s => s.classList.remove('active'));
        swatch.classList.add('active');
        
        const liveInput = getLiveInput();

        // Actualizar inputs y sliders
        liveInput.value = color;
        hexInput.value = color;
        preview.style.backgroundColor = color;

        const labelText = liveInput.closest('label')?.querySelector('p, span');
        if (labelText) {
          labelText.textContent = color;
        }

        const hsl = hexToHsl(color);
        hueSlider.value = hsl.h;
        satSlider.value = hsl.s;
        lightSlider.value = hsl.l;
        satSlider.style.backgroundImage = `linear-gradient(to right, ${hslToHex(hsl.h, 0, hsl.l)}, ${hslToHex(hsl.h, 100, hsl.l)})`;
        lightSlider.style.backgroundImage = `linear-gradient(to right, ${hslToHex(hsl.h, hsl.s, 0)}, ${hslToHex(hsl.h, hsl.s, 50)}, ${hslToHex(hsl.h, hsl.s, 100)})`;

        updateLivePreviewColor(liveInput.name, color, liveInput);

        // Disparar evento input para cambios en tiempo real
        const inputEvent = new Event('input', { bubbles: true });
        liveInput.dispatchEvent(inputEvent);
      });

      grid.appendChild(swatch);
    });

    popover.appendChild(grid);

    // 2. Sliders de espectro cromático HSL
    const slidersContainer = document.createElement('div');
    slidersContainer.style.cssText = 'display: flex; flex-direction: column; gap: 8px;';

    const hslStart = hexToHsl(currentValue);

    // Tono (Hue)
    const hueLabel = document.createElement('div');
    hueLabel.className = 'x12 bold500 textb';
    hueLabel.textContent = 'Tono';
    slidersContainer.appendChild(hueLabel);

    const hueSlider = document.createElement('input');
    hueSlider.type = 'range';
    hueSlider.className = 'custom-hue-slider';
    hueSlider.min = '0';
    hueSlider.max = '360';
    hueSlider.value = hslStart.h;
    slidersContainer.appendChild(hueSlider);

    // Saturación (Saturation)
    const satLabel = document.createElement('div');
    satLabel.className = 'x12 bold500 textb';
    satLabel.textContent = 'Saturación';
    slidersContainer.appendChild(satLabel);

    const satSlider = document.createElement('input');
    satSlider.type = 'range';
    satSlider.className = 'custom-saturation-slider';
    satSlider.min = '0';
    satSlider.max = '100';
    satSlider.value = hslStart.s;
    satSlider.style.backgroundImage = `linear-gradient(to right, ${hslToHex(hslStart.h, 0, hslStart.l)}, ${hslToHex(hslStart.h, 100, hslStart.l)})`;
    slidersContainer.appendChild(satSlider);

    // Luminosidad (Lightness)
    const lightLabel = document.createElement('div');
    lightLabel.className = 'x12 bold500 textb';
    lightLabel.textContent = 'Brillo';
    slidersContainer.appendChild(lightLabel);
    
    const lightSlider = document.createElement('input');
    lightSlider.type = 'range';
    lightSlider.className = 'custom-lightness-slider';
    lightSlider.min = '5';
    lightSlider.max = '95';
    lightSlider.value = hslStart.l;
    lightSlider.style.backgroundImage = `linear-gradient(to right, ${hslToHex(hslStart.h, hslStart.s, 0)}, ${hslToHex(hslStart.h, hslStart.s, 50)}, ${hslToHex(hslStart.h, hslStart.s, 100)})`;
    slidersContainer.appendChild(lightSlider);

    // 3. Footer con Preview y Campo Hexadecimal
    const footer = document.createElement('div');
    footer.style.cssText = 'display: flex; gap: 8px; align-items: center; justify-content: space-between; margin-top: 8px;';

    const preview = document.createElement('div');
    preview.style.cssText = 'width: 32px; height: 32px; border-radius: 50%; border: 1px solid #ccc; flex-shrink: 0;';
    preview.style.backgroundColor = currentValue;

    const hexInput = document.createElement('input');
    hexInput.type = 'text';
    hexInput.className = 'textb p5 br5 border text-center x14 w100';
    hexInput.style.cssText = 'text-transform: uppercase; max-width: 90px;';
    hexInput.value = currentValue;

    function updateColorFromSliders() {
      const liveInput = getLiveInput();
      const h = parseInt(hueSlider.value);
      const s = parseInt(satSlider.value);
      const l = parseInt(lightSlider.value);

      // Actualizar degradados de saturación y brillo basados en la selección
      satSlider.style.backgroundImage = `linear-gradient(to right, ${hslToHex(h, 0, l)}, ${hslToHex(h, 100, l)})`;
      lightSlider.style.backgroundImage = `linear-gradient(to right, ${hslToHex(h, s, 0)}, ${hslToHex(h, s, 50)}, ${hslToHex(h, s, 100)})`;

      const hex = hslToHex(h, s, l).toUpperCase();
      liveInput.value = hex;
      hexInput.value = hex;
      preview.style.backgroundColor = hex;

      const labelText = liveInput.closest('label')?.querySelector('p, span');
      if (labelText) {
        labelText.textContent = hex;
      }

      // Quitar marcador activo de la paleta
      popover.querySelectorAll('.custom-picker-swatch').forEach(s => s.classList.remove('active'));

      updateLivePreviewColor(liveInput.name, hex, liveInput);

      // Disparar evento input para cambios en tiempo real
      const inputEvent = new Event('input', { bubbles: true });
      liveInput.dispatchEvent(inputEvent);
    }

    hueSlider.addEventListener('input', updateColorFromSliders);
    satSlider.addEventListener('input', updateColorFromSliders);
    lightSlider.addEventListener('input', updateColorFromSliders);

    // Input manual por texto
    hexInput.addEventListener('input', () => {
      let hex = hexInput.value;
      if (!hex.startsWith('#')) hex = '#' + hex;
      if (/^#[0-9A-F]{6}$/i.test(hex)) {
        const liveInput = getLiveInput();
        liveInput.value = hex;
        preview.style.backgroundColor = hex;

        const labelText = liveInput.closest('label')?.querySelector('p, span');
        if (labelText) {
          labelText.textContent = hex;
        }

        const hsl = hexToHsl(hex);
        hueSlider.value = hsl.h;
        satSlider.value = hsl.s;
        lightSlider.value = hsl.l;
        satSlider.style.backgroundImage = `linear-gradient(to right, ${hslToHex(hsl.h, 0, hsl.l)}, ${hslToHex(hsl.h, 100, hsl.l)})`;
        lightSlider.style.backgroundImage = `linear-gradient(to right, ${hslToHex(hsl.h, hsl.s, 0)}, ${hslToHex(hsl.h, hsl.s, 50)}, ${hslToHex(hsl.h, hsl.s, 100)})`;

        updateLivePreviewColor(liveInput.name, hex, liveInput);

        const inputEvent = new Event('input', { bubbles: true });
        liveInput.dispatchEvent(inputEvent);
      }
    });

    popover.appendChild(slidersContainer);
    footer.appendChild(preview);
    footer.appendChild(hexInput);

    // Botón Aceptar
    const acceptBtn = document.createElement('button');
    acceptBtn.className = 'btn-success p5 br5 x14 textw pointer';
    acceptBtn.style.cssText = 'padding: 6px 12px; border: none; font-weight: 500;';
    acceptBtn.textContent = 'Aceptar';
    acceptBtn.addEventListener('click', () => closeActivePopover(true));
    footer.appendChild(acceptBtn);

    popover.appendChild(footer);

    // Añadir al DOM
    document.body.appendChild(popover);

    // Posicionar el popover relativo al trigger
    const rect = trigger.getBoundingClientRect();
    let top = rect.bottom + window.scrollY + 8;
    let left = rect.left + window.scrollX;

    // Ajustes por si se desborda de la pantalla
    if (left + 240 > window.innerWidth) {
      left = window.innerWidth - 250;
    }
    if (top + 340 > window.innerHeight + window.scrollY) {
      top = rect.top + window.scrollY - 360; // Colocar arriba si no cabe abajo
    }

    popover.style.top = `${top}px`;
    popover.style.left = `${left}px`;

    activePopover = popover;
  }

  // 4. Interceptar clics globales en disparadores y labels
  document.addEventListener('click', (e) => {
    // Si hace clic dentro del popover activo, ignorar
    if (e.target.closest('.custom-color-picker-popover')) {
      return;
    }

    // Si hace clic en un label o disparador de color picker
    const trigger = e.target.closest('label, [data-trigger-color], input[type="color"].color-picker');
    
    // Si no hizo clic en el picker o en su disparador, y hay un popover abierto, cerrarlo
    if (!trigger) {
      if (activePopover) {
        closeActivePopover(true);
      }
      return;
    }

    let colorInput = null;
    let targetElement = trigger;

    if (trigger.tagName === 'INPUT' && trigger.type === 'color') {
      colorInput = trigger;
    } else if (trigger.tagName === 'LABEL') {
      colorInput = trigger.querySelector('input[type="color"]') || (trigger.getAttribute('for') ? document.getElementById(trigger.getAttribute('for')) : null);
    } else {
      const inputId = trigger.getAttribute('data-trigger-color');
      colorInput = (trigger.querySelector && trigger.querySelector('input[type="color"]')) || (inputId ? document.getElementById(inputId) : null);
    }

    // Si encontramos un input de color elegible que use nuestra clase color-picker
    if (colorInput && colorInput.classList.contains('color-picker')) {
      e.preventDefault(); // Cancelar el selector nativo del navegador
      openCustomColorPicker(colorInput, targetElement);
    } else {
      if (activePopover) {
        closeActivePopover(true);
      }
    }
  });

  // 2. Control de animaciones de entrada y salida para .input-note.animate
  initInputNoteAnimations();
}

/**
 * Inicializa la gestión de animación de entrada y salida para notas de input (.input-note.animate).
 * 
 * @function initInputNoteAnimations
 * @description Escucha eventos delegados de foco (focusin y focusout) en inputs/textareas para coordinar
 *              las clases de animación de apertura y cierre (.input-note-opening y .input-note-closing).
 */
function initInputNoteAnimations() {
  document.addEventListener('focusin', (e) => {
    const input = e.target;
    if (!input || !input.matches('input, textarea, select')) return;

    const parent = input.closest('label, .form-group') || input.parentElement;
    if (!parent) return;

    const notes = parent.querySelectorAll('.input-note.animate, .input-note.animated');
    notes.forEach(note => {
      note.classList.remove('input-note-closing');
      note.classList.add('input-note-opening');
    });
  });

  document.addEventListener('focusout', (e) => {
    const input = e.target;
    if (!input || !input.matches('input, textarea, select')) return;

    const parent = input.closest('label, .form-group') || input.parentElement;
    if (!parent) return;

    const notes = parent.querySelectorAll('.input-note.animate, .input-note.animated');
    notes.forEach(note => {
      if (!note.classList.contains('input-note-opening')) return;
      note.classList.remove('input-note-opening');
      note.classList.add('input-note-closing');

      const handleEnd = (evt) => {
        if (evt.target !== note) return;
        note.classList.remove('input-note-closing');
        note.removeEventListener('animationend', handleEnd);
      };
      note.addEventListener('animationend', handleEnd);
    });
  });
}

