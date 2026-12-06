/**
 * @module uiFormUtils
 * @description Biblioteca compartida del núcleo (`window.FmeUi`) que centraliza la infraestructura visual e interactiva de todos los componentes de formulario (`formComponents`, `dropdown`, `datePicker`, `timePicker`, `rangeSlider`, `passwordInput`, `otpCodeInput`, `tagsInput`, `stepperInput`, `ratingInput`, `fileDropzone`, `loadImgModern`, `cropImage`).
 *
 * Resuelve y propaga variables CSS `--ui-*` hacia portales flotantes en `document.body`, reenvía clases utilitarias JIT desde el `<input>` oculto hacia su contenedor visual (`forwardInputClasses`), posiciona popovers evitando salir del viewport o convirtiéndolos en *bottom-sheet* en móviles (`positionFloating`), gestiona arrastres táctiles (`bindDragValue`, `bindSwipeHorizontal`) e integra `FloatingScroll` en listas largas.
 *
 * También unifica el ciclo de vida dinámico (`observeDynamic`) re-inicializando componentes ante mutaciones del DOM o eventos del framework (`contentUpdated`, `remoteContentUpdated`, `previewUpdated`, `functionalityReconnect`).
 *
 * @note Se ejecuta en `priority` dentro de `jsConfig.json` y expone `window.FmeUi`; debe cargarse antes que los componentes individuales de formulario.
 * @note Para garantizar prioridad CSS de la vista, `forwardInputClasses` copia todas las clases personalizadas del `<input>` original (`.w100`, `.back2`, `.br12`, etc.) al wrapper visual filtrando únicamente las clases activadoras internas (`BUILTIN_INPUT_CLASSES`).
 * @note El modo *bottom-sheet* móvil se activa cuando `window.innerWidth <= 576` o existe `.is-touch-simulated`, salvo que el campo tenga `ui-mobile-sheet="false"`.
 *
 * @attribute ui-accent="color" - (Opcional) Acepta utilidades del tema (`color2`, `back6`, `back-success`), variables CSS (`--mi-color`) o colores CSS válidos (`#2563eb`, `rgb(...)`); define `--ui-accent` en el componente y su popover.
 * @attribute ui-track="color" - (Opcional) Color de fondo para pistas de sliders, barras de fuerza o switches; se resuelve y asigna a `--ui-track-bg`.
 * @attribute ui-radius="numero" - (Opcional) Radio de borde entero en píxeles (ej. `ui-radius="14"`) aplicado a `--ui-radius`.
 * @attribute ui-touch="numero" - (Opcional) Tamaño mínimo táctil en píxeles (ej. `ui-touch="44"`) aplicado a `--ui-touch-size`.
 * @attribute ui-font-size="numero" - (Opcional) Tamaño de fuente entero en píxeles aplicado a `--ui-font-size`.
 * @attribute ui-mobile-sheet="true|false" - (Opcional, defecto: "true" en <=576px) Define `"false"` en el campo para forzar popover flotante clásico incluso en pantallas móviles o simuladores táctiles.
 * @attribute data-hide-scrollbar="true|false" - (Opcional, defecto: "false") Oculta visualmente el thumb de `FloatingScroll` dentro de popovers y listas desplegables sin perder el desplazamiento.
 *
 * @css .ui-field-card - Contenedor tarjeta padre usado por los componentes UI desde donde también se heredan atributos `ui-*` y variables `--ui-*`.
 * @css .ui-floating-backdrop - Overlay semitransparente creado en `document.body` cuando un popover se muestra como *bottom-sheet* móvil (estado visible `.active`).
 * @css .ui-sheet-handle - Barra superior de agarre visual generada para *bottom-sheets* móviles.
 * @css .is-mobile-sheet - Clase aplicada al popover flotante cuando entra en modo *bottom-sheet* en dispositivos táctiles o `<= 576px`.
 * @css .has-floating-scroll-box - Marca los contenedores y `<textarea>` con `FloatingScroll` adjunto para sincronizarlos en lote con `syncAllFloatingScrolls()`.
 * @css .is-touch-simulated - Clase auxiliar en `<body>` o un contenedor (ej. preview de Theme Studio) para simular comportamiento táctil y *bottom-sheet*.
 *
 * @cssvar --ui-accent - Color principal de énfasis (días activos, estrellas, barra de progreso y botones primarios).
 * @cssvar --ui-surface-bg - Color de fondo de tarjetas, popovers y paneles flotantes heredado hacia portales en `document.body`.
 * @cssvar --ui-surface-text - Color de texto principal dentro de popovers y superficies flotantes.
 * @cssvar --ui-surface-border - Color de borde en popovers, triggers e inputs generados.
 * @cssvar --ui-trigger-bg - Fondo del botón o caja disparadora en selectores (`dropdown`, `datePicker`, `timePicker`).
 * @cssvar --ui-scrollbar-color - Color del thumb de `FloatingScroll` dentro de listas y calendarios (por defecto hereda `--ui-accent` o `color2`).
 * @cssvar --ui-scrollbar-width - Grosor en píxeles (rango `2` a `16`, defecto `6`) de la barra `FloatingScroll` en contenedores de formulario.
 * @cssvar --ui-radius - Radio de esquina base propagado a popovers y controles generados.
 *
 * @method FmeUi.positionFloating(popover, trigger, options) - Posiciona un popover `position: fixed` respetando bordes del viewport o lo convierte en *bottom-sheet* en móvil.
 * @method FmeUi.copyUiVars(sourceEl, targetEl) - Copia las 49 variables `--ui-*` y atributos `ui-*` desde el campo original hacia un portal o backdrop en `document.body`.
 * @method FmeUi.forwardInputClasses(sourceEl, targetEl, excludeClasses) - Reenvía las clases utilitarias JIT del usuario al wrapper generado sin copiar clases activadoras internas.
 * @method FmeUi.resolveColorValue(raw) - Convierte tokens del tema (`back6`, `color2`, `texto`, `back-danger`, `--var`, `#hex`) en valores CSS seguros.
 * @method FmeUi.bindDragValue(trackEl, onRatioChange, options) - Vincula arrastre unificado con Pointer Events (mouse/touch/stylus) retornando un ratio `0..1` y la función de limpieza.
 * @method FmeUi.bindSwipeHorizontal(el, onPrev, onNext, threshold) - Detecta gestos de deslizamiento horizontal táctil (ej. cambio de mes) y devuelve función de limpieza.
 * @method FmeUi.observeDynamic(initFn) - Ejecuta `initFn()` inmediatamente y la re-ejecuta ante `MutationObserver` y eventos `contentUpdated` / `remoteContentUpdated` / `previewUpdated`.
 * @method FmeUi.attachFloatingScroll(scrollEl, sourceInput, extraOptions) - Adjunta o actualiza `FloatingScroll` sobre listas, popovers o `<textarea>` respetando tokens `--ui-scrollbar-*`.
 * @method FmeUi.syncAllFloatingScrolls(root) - Re-sincroniza colores, grosores y visibilidad de todas las instancias `FloatingScroll` activas tras cambios de tema o estilos.
 *
 * @event previewUpdated - [escucha] Re-inicializa los formularios registrados vía `observeDynamic()` tras actualizar vistas parciales.
 * @event remoteContentUpdated - [escucha] Re-inicializa controles de formulario cuando `remoteContent` inyecta nuevo HTML por AJAX.
 * @event contentUpdated - [escucha] Evento genérico para notificar a `FmeUi` que se insertó contenido nuevo en el DOM.
 * @event functionalityReconnect - [escucha] Re-inicializa controles restaurados por `querie.js` tras un cambio de breakpoint.
 *
 * @example
 * <!-- Personalización declarativa con tokens ui-* heredados en un grupo o campo -->
 * <!-- @desc Aplica color de acento, radio y tamaño táctil mediante atributos ui-* que FmeUi propaga incluso al popover flotante. -->
 * <div class="ui-field-card p15 br12 back1" ui-accent="color2" ui-radius="12" ui-touch="44">
 *   <label for="fechaCita" class="ui-field-label">Fecha de cita</label>
 *   <input id="fechaCita" type="text" class="date-picker w100 p10 br8" placeholder="Selecciona fecha">
 * </div>
 *
 * @example
 * // Uso programático de posicionamiento flotante y arrastre Pointer Events
 * // @desc Construye un popover personalizado con posición segura en viewport y barra de valor arrastrable.
 * const trigger = document.getElementById('btnFiltro');
 * const popover = document.getElementById('miPopover');
 * window.FmeUi.copyUiVars(trigger, popover);
 * window.FmeUi.positionFloating(popover, trigger, { alignRight: true, gap: 8, matchTriggerWidth: false });
 *
 * const unbindDrag = window.FmeUi.bindDragValue(document.getElementById('barraCustom'), (ratio) => {
 *   console.log('Porcentaje seleccionado:', Math.round(ratio * 100));
 * });
 *
 * @example
 * // Integración de componentes propios con el ciclo dinámico y FloatingScroll
 * // @desc Registra un widget propio para que se re-inicialice tras cargas AJAX y actualice su scrollbar tras cambiar el tema.
 * window.FmeUi.observeDynamic(() => {
 *   document.querySelectorAll('.mi-lista-scroll:not([data-ready])').forEach((lista) => {
 *     lista.dataset.ready = '1';
 *     window.FmeUi.attachFloatingScroll(lista, null, { width: 6 });
 *   });
 * });
 *
 * // Al cambiar tema o variables CSS dinámicamente:
 * window.FmeUi.syncAllFloatingScrolls();
 *
 * @returns {void}
 */

(function () {
  if (typeof window === 'undefined') return;

  const UI_CSS_VARS = [
    '--ui-trigger-bg',
    '--ui-trigger-text',
    '--ui-trigger-border',
    '--ui-placeholder-color',
    '--ui-placeholder-size',
    '--ui-surface-bg',
    '--ui-surface-text',
    '--ui-surface-muted',
    '--ui-surface-border',
    '--ui-surface-shadow',
    '--ui-secondary-text',
    '--ui-secondary-font-size',
    '--ui-btn-primary-bg',
    '--ui-btn-primary-text',
    '--ui-btn-primary-border',
    '--ui-btn-secondary-bg',
    '--ui-btn-secondary-text',
    '--ui-btn-secondary-border',
    '--ui-accent',
    '--ui-accent-text',
    '--ui-track-bg',
    '--ui-thumb-bg',
    '--ui-border-width',
    '--ui-focus-ring',
    '--ui-focus-outline',
    '--ui-radius',
    '--ui-touch-size',
    '--ui-font-size',
    '--ui-width',
    '--ui-gap',
    '--ui-field-gap',
    '--ui-box-padding',
    '--ui-thumb-size',
    '--ui-overlay-blur',
    '--ui-transition',
    '--ui-scrollbar-display',
    '--ui-scrollbar-color',
    '--ui-scrollbar-width',
    '--ui-chip-radius',
    '--ui-star-size',
    '--ui-remove-bg',
    '--ui-remove-color',
    '--ui-remove-border',
    '--ui-dropzone-min-height',
    '--ui-dropzone-border-style',
    '--ui-slider-track-height',
    '--ui-slider-thumb-size',
    '--ui-otp-cell-size'
  ];

  const ICONS = {
    close: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
    plus: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>',
    minus: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="5" y1="12" x2="19" y2="12"/></svg>',
    zoomIn: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>',
    zoomOut: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="8" y1="11" x2="14" y2="11"/></svg>',
    rotateLeft: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>',
    rotateRight: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>',
    calendar: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
    clock: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
    eye: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
    eyeOff: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>',
    chevronLeft: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>',
    chevronRight: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>',
    chevronDown: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>',
    upload: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>',
    star: '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><path d="M12 2.5l2.93 5.94 6.56.95-4.74 4.62 1.12 6.53L12 17.46l-5.87 3.08 1.12-6.53L2.51 9.39l6.56-.95L12 2.5z"/></svg>',
    heart: '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>',
    check: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>'
  };

  function tr(key, params = {}, fallback = '') {
    if (typeof window.t === 'function') {
      return window.t(key, params, fallback);
    }
    let text = String(fallback || key);
    if (params && typeof params === 'object') {
      Object.keys(params).forEach((k) => {
        text = text.split(':' + k).join(String(params[k]));
      });
    }
    return text;
  }

  function sanitizeClassList(raw) {
    return String(raw || '')
      .split(/\s+/)
      .map((c) => c.trim())
      .filter((c) => c !== '' && /^[a-zA-Z0-9_:\[\].-]+$/.test(c));
  }

  function applyClasses(el, raw) {
    if (!el || !raw) return;
    sanitizeClassList(raw).forEach((cls) => el.classList.add(cls));
  }

  const BUILTIN_INPUT_CLASSES = new Set([
    'color-picker',
    'checkbox-switch',
    'date-picker',
    'time-picker',
    'range-slider',
    'password-input',
    'otp-input',
    'tags-input',
    'stepper-input',
    'rating-input',
    'file-dropzone',
    'loadImgModern',
    'selectAndCropImage',
    'ui-textarea',
    'text-limiter',
    'no-preview',
    'process-auto-submit',
    'proccess-auto-submit'
  ]);

  function forwardInputClasses(sourceEl, targetEl, excludeClasses = []) {
    if (!sourceEl || !targetEl || !sourceEl.classList) return;
    const extraExcluded = new Set(excludeClasses);
    Array.from(sourceEl.classList).forEach((cls) => {
      if (BUILTIN_INPUT_CLASSES.has(cls) || extraExcluded.has(cls)) return;
      if (/^[a-zA-Z0-9_:\[\].-]+$/.test(cls)) {
        targetEl.classList.add(cls);
      }
    });
  }

  function resolveColorValue(raw) {
    const token = String(raw || '').replace(/^\./, '').trim();
    if (!token) return null;

    if (/[\x00-\x1F\x7F{};<>]|javascript:|expression\(|@import|url\(/i.test(token)) {
      return null;
    }

    const matchNum = token.match(/^(?:back|color|border)(\d+)(-hover)?$/i);
    if (matchNum) {
      const idx = parseInt(matchNum[1], 10);
      const base = idx <= 1 ? '--back-color' : `--back-color${idx}`;
      return matchNum[2] ? `var(${base}-hover, #bfbfbf)` : `var(${base}, #d3d3d3)`;
    }

    const semantic = {
      body: 'var(--body, #ffffff)',
      'body-back': 'var(--body, #ffffff)',
      texto: 'var(--text-primary, #111827)',
      textc: 'var(--text-secondary, #f8fafc)',
      textw: '#ffffff',
      textb: '#000000',
      'text-inactive': 'var(--text-inactive, #9ca3af)',
      inactive: 'var(--text-inactive, #9ca3af)',
      'back-success': 'var(--success, #00b900)',
      'color-success': 'var(--success, #00b900)',
      'back-caution': 'var(--caution, #ff8c00)',
      'color-caution': 'var(--caution, #ff8c00)',
      'back-danger': 'var(--danger, #ff0000)',
      'color-danger': 'var(--danger, #ff0000)',
      'none': 'transparent',
      'border-none': 'transparent',
      'back-none': 'transparent',
      'outline-none': 'transparent'
    };

    const lower = token.toLowerCase();
    if (semantic[lower]) return semantic[lower];
    if (token.startsWith('--')) return `var(${token})`;
    if (/^(var\(|#|rgb\(|rgba\(|hsl\(|hsla\(|oklch\(|transparent$|currentcolor$)/i.test(token)) {
      return token;
    }
    return null;
  }

  /**
   * Copia variables CSS `--ui-*` heredadas o inline desde un input fuente hacia un portal/modal flotante.
   */
  function copyUiVars(sourceEl, targetEl) {
    if (!sourceEl || !targetEl || !targetEl.style) return;

    const parentHost = sourceEl.parentElement && sourceEl.parentElement.closest
      ? sourceEl.parentElement.closest('[style*="--ui-"]')
      : null;
    const fieldCard = sourceEl.closest ? sourceEl.closest('.ui-field-card') : null;

    UI_CSS_VARS.forEach((varName) => {
      const selfVal = sourceEl.style ? sourceEl.style.getPropertyValue(varName) : '';
      const hostVal = parentHost ? parentHost.style.getPropertyValue(varName) : '';
      const cardVal = (fieldCard && fieldCard !== sourceEl) ? fieldCard.style.getPropertyValue(varName) : '';
      const val = (selfVal && selfVal.trim() !== '')
        ? selfVal.trim()
        : ((hostVal && hostVal.trim() !== '')
          ? hostVal.trim()
          : ((cardVal && cardVal.trim() !== '') ? cardVal.trim() : ''));
      if (val !== '') {
        targetEl.style.setProperty(varName, val);
        if (fieldCard && fieldCard !== targetEl && (!fieldCard.style.getPropertyValue(varName) || fieldCard.style.getPropertyValue(varName).trim() === '')) {
          fieldCard.style.setProperty(varName, val);
        }
      }
    });

    const hideAttr = sourceEl.getAttribute('data-hide-scrollbar')
      || (parentHost ? parentHost.getAttribute('data-hide-scrollbar') : '')
      || (fieldCard ? fieldCard.getAttribute('data-hide-scrollbar') : '')
      || '';
    if (hideAttr === 'true' || hideAttr === 'false') {
      targetEl.setAttribute('data-hide-scrollbar', hideAttr);
    }

    const attrSrc = (attr) => sourceEl.getAttribute(attr)
      || (parentHost ? parentHost.getAttribute(attr) : '')
      || (fieldCard ? fieldCard.getAttribute(attr) : '');
    const accentAttr = attrSrc('ui-accent');
    const trackAttr = attrSrc('ui-track');
    const radiusAttr = attrSrc('ui-radius');
    const touchAttr = attrSrc('ui-touch');
    const fontAttr = attrSrc('ui-font-size');

    if (accentAttr) {
      const resolved = resolveColorValue(accentAttr);
      if (resolved) targetEl.style.setProperty('--ui-accent', resolved);
    }
    if (trackAttr) {
      const resolved = resolveColorValue(trackAttr);
      if (resolved) targetEl.style.setProperty('--ui-track-bg', resolved);
    }
    if (radiusAttr && /^\d+$/.test(radiusAttr.trim())) {
      targetEl.style.setProperty('--ui-radius', `${radiusAttr.trim()}px`);
    }
    if (touchAttr && /^\d+$/.test(touchAttr.trim())) {
      targetEl.style.setProperty('--ui-touch-size', `${touchAttr.trim()}px`);
    }
    if (fontAttr && /^\d+$/.test(fontAttr.trim())) {
      targetEl.style.setProperty('--ui-font-size', `${fontAttr.trim()}px`);
    }
  }

  function isMobileTouchMode(sourceEl) {
    if (sourceEl && sourceEl.getAttribute('ui-mobile-sheet') === 'false') {
      return false;
    }
    if (document.body.classList.contains('is-touch-simulated') || (sourceEl && sourceEl.closest('.is-touch-simulated'))) {
      return true;
    }
    return window.innerWidth <= 576;
  }

  /**
   * Posiciona un popover flotante sin sumar window.scrollY en `position: fixed`,
   * o lo convierte en Bottom-Sheet en móviles/touch si corresponde.
   */
  function positionFloating(popover, trigger, options = {}) {
    if (!popover || !trigger) return { isSheet: false, backdrop: null };

    const sourceEl = options.sourceEl || trigger;
    const allowSheet = options.allowSheet !== false;
    const useSheet = allowSheet && isMobileTouchMode(sourceEl);
    let backdrop = null;

    if (useSheet) {
      popover.classList.add('is-mobile-sheet');
      popover.style.top = '';
      popover.style.left = '';
      popover.style.right = '';
      popover.style.bottom = '';
      popover.style.width = '';

      if (options.withBackdrop !== false) {
        backdrop = document.createElement('div');
        backdrop.className = 'ui-floating-backdrop';
        copyUiVars(sourceEl, backdrop);
        document.body.appendChild(backdrop);
        requestAnimationFrame(() => backdrop.classList.add('active'));
        if (typeof options.onBackdropClick === 'function') {
          backdrop.addEventListener('click', options.onBackdropClick);
        }
      }
      return { isSheet: true, backdrop };
    }

    popover.classList.remove('is-mobile-sheet');
    const rect = trigger.getBoundingClientRect();
    const popRect = popover.getBoundingClientRect();
    const popW = popRect.width || options.fallbackWidth || 272;
    const popH = popRect.height || options.fallbackHeight || 320;
    const gap = options.gap ?? 8;

    let top = rect.bottom + gap;
    let left = options.alignRight ? (rect.right - popW) : rect.left;

    if (left + popW > window.innerWidth - 10) {
      left = Math.max(10, window.innerWidth - popW - 10);
    }
    if (left < 10) left = 10;

    if (top + popH > window.innerHeight - 10 && rect.top - popH - gap >= 10) {
      top = rect.top - popH - gap;
    } else if (top + popH > window.innerHeight - 10) {
      top = Math.max(10, window.innerHeight - popH - 10);
    }

    popover.style.top = `${Math.round(top)}px`;
    popover.style.left = `${Math.round(left)}px`;

    if (options.matchTriggerWidth) {
      popover.style.width = `${Math.round(rect.width)}px`;
    }

    return { isSheet: false, backdrop: null };
  }

  /**
   * Arrastre continuo unificado (Mouse + Touch + Stylus) vía Pointer Events.
   */
  function bindDragValue(trackEl, onRatioChange, options = {}) {
    if (!trackEl || typeof onRatioChange !== 'function') return () => {};

    let dragging = false;

    const emitRatio = (clientX, clientY) => {
      const rect = trackEl.getBoundingClientRect();
      if (rect.width <= 0 || rect.height <= 0) return;
      const ratio = options.vertical
        ? (clientY - rect.top) / rect.height
        : (clientX - rect.left) / rect.width;
      const clamped = Math.max(0, Math.min(1, ratio));
      onRatioChange(clamped);
    };

    const onPointerDown = (e) => {
      if (e.button !== undefined && e.button !== 0 && e.pointerType === 'mouse') return;
      e.preventDefault();
      dragging = true;
      if (typeof trackEl.setPointerCapture === 'function' && e.pointerId !== undefined) {
        try { trackEl.setPointerCapture(e.pointerId); } catch (_) {}
      }
      emitRatio(e.clientX, e.clientY);
      if (typeof options.onStart === 'function') options.onStart();
    };

    const onPointerMove = (e) => {
      if (!dragging) return;
      emitRatio(e.clientX, e.clientY);
    };

    const onPointerUp = (e) => {
      if (!dragging) return;
      dragging = false;
      if (typeof trackEl.releasePointerCapture === 'function' && e.pointerId !== undefined) {
        try { trackEl.releasePointerCapture(e.pointerId); } catch (_) {}
      }
      if (typeof options.onEnd === 'function') options.onEnd();
    };

    trackEl.addEventListener('pointerdown', onPointerDown);
    trackEl.addEventListener('pointermove', onPointerMove);
    trackEl.addEventListener('pointerup', onPointerUp);
    trackEl.addEventListener('pointercancel', onPointerUp);

    return () => {
      trackEl.removeEventListener('pointerdown', onPointerDown);
      trackEl.removeEventListener('pointermove', onPointerMove);
      trackEl.removeEventListener('pointerup', onPointerUp);
      trackEl.removeEventListener('pointercancel', onPointerUp);
    };
  }

  /**
   * Swipe horizontal táctil (ej. cambiar de mes en calendario).
   */
  function bindSwipeHorizontal(el, onPrev, onNext, threshold = 48) {
    if (!el) return () => {};
    let startX = 0;
    let startY = 0;
    let tracking = false;

    const onTouchStart = (e) => {
      if (!e.touches || e.touches.length !== 1) return;
      tracking = true;
      startX = e.touches[0].clientX;
      startY = e.touches[0].clientY;
    };

    const onTouchEnd = (e) => {
      if (!tracking || !e.changedTouches || !e.changedTouches.length) return;
      tracking = false;
      const dx = e.changedTouches[0].clientX - startX;
      const dy = e.changedTouches[0].clientY - startY;
      if (Math.abs(dx) >= threshold && Math.abs(dx) > Math.abs(dy) * 1.4) {
        if (dx > 0 && typeof onPrev === 'function') onPrev();
        else if (dx < 0 && typeof onNext === 'function') onNext();
      }
    };

    el.addEventListener('touchstart', onTouchStart, { passive: true });
    el.addEventListener('touchend', onTouchEnd, { passive: true });

    return () => {
      el.removeEventListener('touchstart', onTouchStart);
      el.removeEventListener('touchend', onTouchEnd);
    };
  }

  /**
   * Observador unificado para inicializar componentes agregados por AJAX/Fetch o MutationObserver.
   */
  function observeDynamic(initFn) {
    if (typeof initFn !== 'function') return;

    const run = () => {
      try { initFn(); } catch (err) { console.warn('FmeUi init error:', err); }
    };

    run();

    ['previewUpdated', 'remoteContentUpdated', 'contentUpdated', 'functionalityReconnect'].forEach((evtName) => {
      document.addEventListener(evtName, run);
    });

    if (typeof MutationObserver !== 'undefined' && document.body) {
      let scheduled = false;
      const observer = new MutationObserver((mutations) => {
        if (scheduled) return;
        for (const m of mutations) {
          if (m.addedNodes && m.addedNodes.length > 0) {
            scheduled = true;
            requestAnimationFrame(() => {
              scheduled = false;
              run();
            });
            break;
          }
        }
      });
      observer.observe(document.body, { childList: true, subtree: true });
    }
  }

  function createSheetHandle() {
    const handle = document.createElement('div');
    handle.className = 'ui-sheet-handle';
    return handle;
  }

  function readUiTokenFromElements(varName, scrollEl, sourceInput) {
    const inlineSrc = sourceInput && sourceInput.style ? sourceInput.style.getPropertyValue(varName).trim() : '';
    if (inlineSrc) return inlineSrc;
    const inlineEl = scrollEl && scrollEl.style ? scrollEl.style.getPropertyValue(varName).trim() : '';
    if (inlineEl) return inlineEl;
    try {
      const compEl = scrollEl ? getComputedStyle(scrollEl).getPropertyValue(varName).trim() : '';
      if (compEl) return compEl;
    } catch (_) {}
    try {
      const compSrc = sourceInput ? getComputedStyle(sourceInput).getPropertyValue(varName).trim() : '';
      if (compSrc) return compSrc;
    } catch (_) {}
    return '';
  }

  function resolveComputedCssColor(rawColor, refEl, depth = 0) {
    const val = String(rawColor || '').trim();
    if (!val || depth > 5) return val;
    if (!val.includes('var(')) return val;

    const varMatch = val.match(/^var\(\s*(--[a-zA-Z0-9_-]+)\s*(?:,\s*([\s\S]+))?\)$/);
    if (!varMatch) return val;

    const varName = varMatch[1];
    const fallback = varMatch[2] ? varMatch[2].trim() : '';
    let resolved = '';
    try {
      resolved = refEl ? getComputedStyle(refEl).getPropertyValue(varName).trim() : '';
    } catch (_) {}
    if (!resolved) resolved = fallback;
    if (!resolved) return val;
    return resolveComputedCssColor(resolved, refEl, depth + 1);
  }

  /**
   * Adjunta o sincroniza la barra flotante `FloatingScroll` sobre un contenedor HTML o `<textarea>`.
   * Mantiene oculta permanentemente la scrollbar nativa del navegador.
   */
  function attachFloatingScroll(scrollEl, sourceInput = null, extraOptions = {}) {
    if (!scrollEl || !(scrollEl instanceof HTMLElement)) return null;

    scrollEl.classList.add('has-floating-scroll-box');
    const refEl = sourceInput || scrollEl;
    scrollEl._fmeScrollSource = refEl;

    if (!window.FloatingScroll || typeof window.FloatingScroll.attach !== 'function') {
      return null;
    }

    const displayToken = readUiTokenFromElements('--ui-scrollbar-display', scrollEl, sourceInput).toLowerCase();
    const hideAttrEl = scrollEl.getAttribute('data-hide-scrollbar')
      || (sourceInput ? sourceInput.getAttribute('data-hide-scrollbar') : '')
      || (sourceInput && sourceInput.closest ? (sourceInput.closest('[data-hide-scrollbar]')?.getAttribute('data-hide-scrollbar') || '') : '');

    let isHidden = false;
    if (extraOptions.hidden !== undefined) {
      isHidden = Boolean(extraOptions.hidden);
    } else if (hideAttrEl === 'true') {
      isHidden = true;
    } else if (hideAttrEl === 'false') {
      isHidden = false;
    } else if (displayToken === 'none') {
      isHidden = true;
    }

    const rawColor = extraOptions.color
      || readUiTokenFromElements('--ui-scrollbar-color', scrollEl, sourceInput)
      || readUiTokenFromElements('--ui-accent', scrollEl, sourceInput)
      || 'color2';
    const resolvedColor = resolveComputedCssColor(rawColor, refEl) || rawColor;

    const rawWidth = extraOptions.width !== undefined
      ? extraOptions.width
      : readUiTokenFromElements('--ui-scrollbar-width', scrollEl, sourceInput);
    const parsedWidth = parseFloat(rawWidth);
    const width = Number.isFinite(parsedWidth) && parsedWidth >= 2 ? Math.min(16, parsedWidth) : 6;

    const instance = window.FloatingScroll.attach(scrollEl, Object.assign({}, extraOptions, {
      width,
      color: resolvedColor,
      hidden: isHidden
    }));

    if (instance && instance.track) {
      copyUiVars(refEl, instance.track);
    }
    return instance;
  }

  /**
   * Desvincula `FloatingScroll` de un contenedor HTML al cerrarse o desmontarse.
   */
  function detachFloatingScroll(scrollEl) {
    if (!scrollEl) return;
    if (window.FloatingScroll && typeof window.FloatingScroll.detach === 'function') {
      window.FloatingScroll.detach(scrollEl);
    }
  }

  /**
   * Re-sincroniza colores, grosores y visibilidad de todas las instancias activas de FloatingScroll en contenedores.
   */
  function syncAllFloatingScrolls(root = document) {
    const scope = root && typeof root.querySelectorAll === 'function' ? root : document;
    scope.querySelectorAll('.has-floating-scroll-box').forEach((el) => {
      if (el.__floatingScrollInstance && !el.__floatingScrollInstance.isDestroyed) {
        attachFloatingScroll(el, el._fmeScrollSource || el);
      }
    });
    if (scope === document) {
      document.querySelectorAll('.dropdown-options, .ui-dp-popover, .custom-color-picker-popover, .crop-modal-card, .ui-tp-col').forEach((el) => {
        if (el.__floatingScrollInstance && !el.__floatingScrollInstance.isDestroyed) {
          attachFloatingScroll(el, el._fmeScrollSource || el);
        }
      });
    }
  }

  const _scrollLockOwners = new Set();
  let _savedScrollLockOverflow = null;

  /**
   * Bloquea el scroll del documento de forma segura mediante conteo de referencias.
   * Evita que múltiples overlays apilados desbloqueen el scroll prematuramente.
   *
   * @param {string} [ownerId='default'] Identificador único del overlay solicitante.
   * @returns {number} Cantidad de bloqueos activos.
   */
  function acquireScrollLock(ownerId = 'default') {
    if (typeof document === 'undefined') return 0;
    const id = String(ownerId || 'default');
    const wasEmpty = _scrollLockOwners.size === 0;
    _scrollLockOwners.add(id);
    if (wasEmpty) {
      const docEl = document.documentElement;
      const body = document.body;
      _savedScrollLockOverflow = {
        html: docEl ? docEl.style.overflow : '',
        body: body ? body.style.overflow : ''
      };
      if (docEl) docEl.style.overflow = 'hidden';
      if (body) body.style.overflow = 'hidden';
      try {
        document.dispatchEvent(new CustomEvent('fme:scroll-lock', { detail: { owner: id, count: _scrollLockOwners.size } }));
      } catch (_) {}
    }
    return _scrollLockOwners.size;
  }

  /**
   * Libera el bloqueo de scroll de un overlay específico y restaura `overflow` solo al quedar en 0.
   *
   * @param {string} [ownerId='default'] Identificador del overlay a liberar.
   * @returns {number} Cantidad restante de bloqueos activos.
   */
  function releaseScrollLock(ownerId = 'default') {
    if (typeof document === 'undefined') return 0;
    const id = String(ownerId || 'default');
    _scrollLockOwners.delete(id);
    if (_scrollLockOwners.size === 0 && _savedScrollLockOverflow !== null) {
      const docEl = document.documentElement;
      const body = document.body;
      if (docEl) docEl.style.overflow = _savedScrollLockOverflow.html;
      if (body) body.style.overflow = _savedScrollLockOverflow.body;
      _savedScrollLockOverflow = null;
      try {
        document.dispatchEvent(new CustomEvent('fme:scroll-unlock', { detail: { owner: id, count: 0 } }));
      } catch (_) {}
    }
    return _scrollLockOwners.size;
  }

  window.FmeUi = {
    UI_CSS_VARS,
    ICONS,
    t: tr,
    sanitizeClassList,
    applyClasses,
    forwardInputClasses,
    resolveColorValue,
    copyUiVars,
    isMobileTouchMode,
    positionFloating,
    bindDragValue,
    bindSwipeHorizontal,
    observeDynamic,
    createSheetHandle,
    attachFloatingScroll,
    detachFloatingScroll,
    syncAllFloatingScrolls,
    acquireScrollLock,
    releaseScrollLock
  };
})();
