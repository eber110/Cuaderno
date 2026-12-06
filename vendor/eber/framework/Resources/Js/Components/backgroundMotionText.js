/**
 * Generador de fondos dinámicos en patrón Canvas (texto, símbolos o iconos SVG) acelerado por hardware.
 *
 * @function backgroundMotionText
 * @scope hybrid
 * @description Renderiza fondos en patrón repetitivo sobre `document.body` o sobre contenedores
 *              declarativos (`.background-motion-text` o `[data-bmt]`) mediante un único Tile Canvas
 *              offscreen y `CanvasPattern` O(1) por cuadro. Soporta rotación continua de 360°,
 *              desplazamiento diagonal configurable (`tl`, `tr`, `bl`, `br`), patrón alterno en rombo
 *              o tresbolillo (`stagger`), lectura automática de variables CSS `--bmt-*`, reactividad
 *              ante cambios de tema claro/oscuro (`data-theme` / `data-theme-name`), pausa automática
 *              fuera del viewport (`IntersectionObserver`) o en pestaña oculta y respeto por
 *              `prefers-reduced-motion: reduce`.
 *
 * @note Acepta tres vías de uso combinables: argumentos posicionales desde `jsConfig.json`, atributos
 *       declarativos `data-bmt-*` en cualquier bloque HTML o instanciación imperativa directa con
 *       `new BackgroundMotionText(...)`.
 * @note En contenedores que no sean `<body>` y tengan `position: static`, añade temporalmente
 *       `position: relative` e `isolation: isolate`, restaurándolos íntegramente al llamar `.destroy()`.
 *
 * @param {string|HTMLElement|Object} [content='•'] - Texto, símbolo, nombre de icono SVG en `App/Rsc/Ico/`, markup `<svg>`, ruta `.svg` o elemento/configuración destino
 * @param {boolean} [rotate=false] - Si es `true`, rota continuamente cada unidad del patrón 360°
 * @param {boolean} [moveBg=false] - Si es `true`, desplaza el mosaico en diagonal según `options.direction`
 * @param {Object} [options={}] - Opciones adicionales de diseño y rendimiento del lienzo:
 * @param {string|HTMLElement} [options.target=document.body] - Selector CSS o nodo contenedor donde montar el lienzo `.bmt-canvas`
 * @param {number} [options.gap] - Separación entre elementos en px (predeterminado: 28 para puntos, 36 para iconos/texto)
 * @param {number} [options.size] - Tamaño de fuente o icono en px (predeterminado: 6 para puntos, 16 para iconos/texto)
 * @param {number} [options.opacity=0.15] - Opacidad del patrón (`0.01` a `1`); si se omite lee `--bmt-opacity` del tema
 * @param {string} [options.color] - Color CSS del patrón (soporta `var(...)` y `currentColor`)
 * @param {number} [options.rotateSpeed=35] - Velocidad angular en grados por segundo cuando `rotate` es `true`
 * @param {number} [options.moveSpeed=18] - Velocidad de desplazamiento diagonal en píxeles por segundo
 * @param {string} [options.direction='tl'] - Dirección del desplazamiento: `'tl'`, `'tr'`, `'bl'`, `'br'` (o alias largos)
 * @param {number} [options.angle=0] - Ángulo inicial fijo en grados cuando la rotación continua está desactivada
 * @param {boolean} [options.stagger=false] - Activa el desfase del 50% en el eje X formando patrón romboidal
 * @param {string} [options.type='auto'] - Fuerza la interpretación del origen: `'auto' | 'text' | 'svg' | 'icon' | 'image'`
 * @param {string} [options.fontFamily] - Familia tipográfica utilizada cuando el patrón se dibuja como texto
 * @param {string} [options.fontWeight='600'] - Peso tipográfico para el modo texto
 * @param {number|null} [options.zIndex=null] - Nivel `z-index` personalizado para el elemento `<canvas>` generado
 *
 * @example
 * // @title Configuración global en jsConfig.json con puntos o icono SVG rotando
 * // @desc Activa el patrón sobre `document.body` desde `functions.defer` en `jsConfig.json`.
 * // Opción minimalista en puntos:
 * "backgroundMotionText": ["•", false, true]
 *
 * // Opción con icono SVG, patrón romboidal (stagger) y movimiento hacia arriba-derecha:
 * "backgroundMotionText": ["asterisk", true, true, { "gap": 40, "size": 18, "opacity": 0.12, "stagger": true, "direction": "tr" }]
 *
 * @example
 * // @title Secciones declarativas HTML con atributos data-bmt-* y variables CSS
 * // @desc Configura un contenedor específico sin escribir JS adicional y personaliza colores desde CSS.
 * <style>
 *   .hero-pattern {
 *     --bmt-color: var(--primary);
 *     --bmt-opacity: 0.14;
 *     --bmt-direction: tr;
 *     --bmt-stagger: true;
 *   }
 * </style>
 * <section class="hero-pattern flex-column p40 background-motion-text"
 *          data-bmt="asterisk"
 *          data-bmt-content="asterisk"
 *          data-bmt-rotate="true"
 *          data-bmt-move="true"
 *          data-bmt-direction="tr"
 *          data-bmt-move-speed="20"
 *          data-bmt-rotate-speed="35"
 *          data-bmt-gap="36"
 *          data-bmt-size="16"
 *          data-bmt-opacity="0.14"
 *          data-bmt-stagger="true"
 *          data-bmt-font="Inter, sans-serif"
 *          data-bmt-font-weight="600"
 *          data-bmt-z-index="0">
 *   <h2>Sección con fondo dinámico Hardware-Accelerated</h2>
 *   <p>El contenido permanece nítido sobre el lienzo Canvas.</p>
 * </section>
 *
 * @example
 * // @title Control imperativo en vivo con la clase BackgroundMotionText
 * // @desc Instancia un lienzo sobre un contenedor y ajusta dirección, pausa y destrucción en tiempo real.
 * import { BackgroundMotionText } from './Components/backgroundMotionText.js';
 * const bg = new BackgroundMotionText('+', true, true, {
 *   target: '#panelHero',
 *   gap: 32,
 *   size: 14,
 *   stagger: true,
 *   direction: 'br'
 * });
 * bg.setDirection('tl').setStagger(false);
 * bg.pause();
 * // Al desmontar vista: bg.destroy();
 *
 * @css .background-motion-text - Selector declarativo reconocido automáticamente para montar el patrón
 * @css .bmt-canvas - Clase aplicada al elemento `<canvas aria-hidden="true">` inyectado
 * @css .is-body - Modificador añadido a `.bmt-canvas` cuando el destino es `document.body`
 *
 * @cssvar --bmt-color - Color del patrón (admite variables CSS heredadas; default: `currentColor`)
 * @cssvar --bmt-opacity - Opacidad base del patrón entre `0.01` y `1` (default: `0.15`)
 * @cssvar --bmt-gap - Separación entre unidades del mosaico en píxeles
 * @cssvar --bmt-size - Tamaño del símbolo, texto o icono en píxeles
 * @cssvar --bmt-rotate-speed - Velocidad de giro continuo en grados/segundo (default: `35`)
 * @cssvar --bmt-move-speed - Velocidad de desplazamiento diagonal en píxeles/segundo (default: `18`)
 * @cssvar --bmt-direction - Dirección del movimiento (`tl` | `tr` | `bl` | `br`, default: `tl`)
 * @cssvar --bmt-angle - Ángulo inicial fijo cuando `rotate` es falso (default: `0`)
 * @cssvar --bmt-stagger - Activa filas alternas al 50% (`true` | `1`, default: `false`)
 * @cssvar --bmt-font - Familia tipográfica en modo texto
 * @cssvar --bmt-z-index - Nivel de apilamiento CSS para `.bmt-canvas`
 *
 * @attribute data-bmt - Activa el patrón declarativamente sin añadir `.background-motion-text`; admite también contenido inicial (opcional)
 * @attribute data-bmt-content - Texto, símbolo, nombre de icono SVG o ruta de imagen del patrón (default: `•`)
 * @attribute data-bmt-rotate - Activa la rotación continua 360° (`true` | `false`, default: `false`)
 * @attribute data-bmt-move - Activa el desplazamiento diagonal (`true` | `false`, default: `false`)
 * @attribute data-bmt-direction - Dirección del desplazamiento (`tl` | `tr` | `bl` | `br`, default: `tl`)
 * @attribute data-bmt-stagger - Desfasa 50% las filas alternas formando patrón de rombo (`true` | `false`, default: `false`)
 * @attribute data-bmt-gap - Separación entre elementos del patrón en píxeles (opcional)
 * @attribute data-bmt-size - Tamaño del icono o fuente en píxeles (opcional)
 * @attribute data-bmt-opacity - Opacidad explícita (`0.01` a `1`) por encima del tema (opcional)
 * @attribute data-bmt-color - Color CSS explícito del patrón (opcional)
 * @attribute data-bmt-rotate-speed - Velocidad angular en grados por segundo (default: `35`)
 * @attribute data-bmt-move-speed - Velocidad de desplazamiento en píxeles por segundo (default: `18`)
 * @attribute data-bmt-angle - Ángulo estático en grados cuando no hay rotación continua (default: `0`)
 * @attribute data-bmt-type - Fuerza tipo de recurso (`auto` | `text` | `svg` | `icon` | `image`, default: `auto`)
 * @attribute data-bmt-font - Familia tipográfica explícita en modo texto (opcional)
 * @attribute data-bmt-font-weight - Peso tipográfico en modo texto (default: `600`)
 * @attribute data-bmt-z-index - Valor `z-index` asignado al lienzo `<canvas>` (opcional)
 * @attribute data-bmt-ready - Atributo interno `'true'` establecido al asociar la instancia al contenedor
 *
 * @method setContent(content, type) - Actualiza dinámicamente el texto o icono del patrón y regenera el tile
 * @method setRotate(rotate) - Activa o detiene la rotación continua en tiempo real
 * @method setMoveBg(moveBg) - Activa o detiene el desplazamiento diagonal del mosaico
 * @method setDirection(direction) - Cambia la dirección del desplazamiento (`tl`, `tr`, `bl`, `br`)
 * @method setStagger(stagger) - Activa o desactiva el patrón intercalado en rombo
 * @method setOptions(newOptions) - Aplica un objeto parcial de opciones y regenera el sprite y el mosaico
 * @method pause() - Pausa temporalmente el bucle `requestAnimationFrame`
 * @method resume() - Reanuda el bucle de animación si el contenedor está visible y la pestaña activa
 * @method destroy() - Cancela animaciones, desconecta observers, libera memoria Canvas y restaura estilos
 *
 * @event contentUpdated - Escuchado en `document` para inicializar nuevos nodos `.background-motion-text` o `[data-bmt]`
 * @event remoteContentUpdated - Escuchado en `document` tras inyecciones AJAX para inicializar nodos declarativos
 *
 * @returns {BackgroundMotionText|BackgroundMotionText[]|null} Instancia(s) inicializada(s)
 */

const _bmtRouteIconBase = '/App/Rsc/Ico/';
const _bmtDotChars = new Set(['•', '·', '.', '∙', '⋅', '●', '○']);

const _bmtDirectionVectors = {
  tl: { x: -1, y: -1 },
  tr: { x: 1, y: -1 },
  bl: { x: -1, y: 1 },
  br: { x: 1, y: 1 }
};

const _bmtDirectionAliases = {
  tl: 'tl',
  'top-left': 'tl',
  tr: 'tr',
  'top-right': 'tr',
  bl: 'bl',
  'bottom-left': 'bl',
  br: 'br',
  'bottom-right': 'br'
};

const _bmtThemeSubscribers = new Set();
let _bmtThemeObserver = null;
let _bmtReducedMotionQuery = null;

function _bmtPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_bmtReducedMotionQuery) {
    _bmtReducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return _bmtReducedMotionQuery.matches;
}

function _bmtRegisterThemeSubscriber(instance) {
  _bmtThemeSubscribers.add(instance);
  if (!_bmtThemeObserver && typeof MutationObserver !== 'undefined' && document.documentElement) {
    _bmtThemeObserver = new MutationObserver(() => {
      _bmtThemeSubscribers.forEach((inst) => {
        if (!inst.isDestroyed) {
          inst._onThemeMutation();
        }
      });
    });
    _bmtThemeObserver.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ['data-theme', 'data-theme-name']
    });
  }
}

function _bmtUnregisterThemeSubscriber(instance) {
  _bmtThemeSubscribers.delete(instance);
  if (_bmtThemeSubscribers.size === 0 && _bmtThemeObserver) {
    _bmtThemeObserver.disconnect();
    _bmtThemeObserver = null;
  }
}

function _bmtParseBool(val, fallback = false) {
  if (typeof val === 'boolean') return val;
  if (val === undefined || val === null || val === '') return fallback;
  if (typeof val === 'number') return val !== 0;
  const norm = String(val).trim().toLowerCase();
  if (norm === 'true' || norm === '1' || norm === 'yes' || norm === 'si') return true;
  if (norm === 'false' || norm === '0' || norm === 'no') return false;
  return fallback;
}

function _bmtParseNum(val, fallback) {
  if (val === undefined || val === null || val === '') return fallback;
  const n = Number.parseFloat(val);
  return Number.isFinite(n) ? n : fallback;
}

function _bmtParseDirection(val, fallback = 'tl') {
  if (val === undefined || val === null || val === '') return fallback;
  const norm = String(val).trim().toLowerCase().replace(/^["']|["']$/g, '');
  return _bmtDirectionAliases[norm] || fallback;
}

function _bmtSanitizeIconSegment(name) {
  const cleaned = String(name || '').replace(/\\/g, '/').trim();
  if (!cleaned || cleaned.includes('..') || cleaned.startsWith('//')) {
    return '';
  }
  return cleaned.replace(/^\/+/, '');
}

function _bmtResolveVarString(rawColor, compStyle, depth = 0) {
  if (!rawColor || !rawColor.includes('var(') || depth > 4) return rawColor;
  const match = rawColor.match(/var\(\s*(--[^,\s)]+)\s*(?:,\s*([^)]+))?\)/);
  if (!match) return rawColor;

  const propVal = compStyle.getPropertyValue(match[1]).trim();
  if (propVal) {
    return propVal.includes('var(') ? _bmtResolveVarString(propVal, compStyle, depth + 1) : propVal;
  }
  if (match[2]) {
    const fb = match[2].trim();
    return fb.includes('var(') ? _bmtResolveVarString(fb, compStyle, depth + 1) : fb;
  }
  return '';
}

export class BackgroundMotionText {
  /** Caché estático de archivos SVG descargados para evitar peticiones repetidas */
  static _svgCache = new Map();

  constructor(targetOrContent = null, rotate = false, moveBg = false, options = {}) {
    if (typeof document === 'undefined' || typeof window === 'undefined') {
      this.isDestroyed = true;
      return;
    }

    let container = null;
    let rawContent;
    let rawRotate;
    let rawMoveBg;
    let rawOptions = options || {};

    if (typeof Element !== 'undefined' && targetOrContent instanceof Element) {
      container = targetOrContent;
    } else if (typeof targetOrContent === 'object' && targetOrContent !== null && targetOrContent.target) {
      container =
        typeof targetOrContent.target === 'string'
          ? document.querySelector(targetOrContent.target)
          : targetOrContent.target;
      rawContent = targetOrContent.content;
      rawRotate = targetOrContent.rotate;
      rawMoveBg = targetOrContent.moveBg ?? targetOrContent.move;
      rawOptions = { ...targetOrContent };
    } else {
      rawContent = targetOrContent;
      rawRotate = rotate;
      rawMoveBg = moveBg;
      if (rawOptions.target) {
        container =
          typeof rawOptions.target === 'string'
            ? document.querySelector(rawOptions.target)
            : rawOptions.target;
      } else {
        container = document.body;
      }
    }

    if (!container) {
      this.isDestroyed = true;
      return;
    }

    if (container.__bmt_instance && typeof container.__bmt_instance.destroy === 'function') {
      container.__bmt_instance.destroy();
    }

    this.container = container;
    this.isBody = container === document.body || container === document.documentElement;

    const ds = container.dataset || {};
    const computed = window.getComputedStyle(container);

    const cssGap = computed.getPropertyValue('--bmt-gap').trim();
    const cssSize = computed.getPropertyValue('--bmt-size').trim();
    const cssOpacity = computed.getPropertyValue('--bmt-opacity').trim();
    const cssRotateSpeed = computed.getPropertyValue('--bmt-rotate-speed').trim();
    const cssMoveSpeed = computed.getPropertyValue('--bmt-move-speed').trim();
    const cssDirection = computed.getPropertyValue('--bmt-direction').trim();
    const cssAngle = computed.getPropertyValue('--bmt-angle').trim();
    const cssStagger = computed.getPropertyValue('--bmt-stagger').trim();

    this.content = String(
      rawContent !== undefined && rawContent !== null && rawContent !== ''
        ? rawContent
        : (ds.bmtContent ?? ds.content ?? ds.bmt ?? '•')
    );

    this.rotate = _bmtParseBool(
      rawRotate !== undefined ? rawRotate : (ds.bmtRotate ?? ds.rotate),
      false
    );

    this.moveBg = _bmtParseBool(
      rawMoveBg !== undefined ? rawMoveBg : (ds.bmtMove ?? ds.move),
      false
    );

    const isDot = _bmtDotChars.has(this.content.trim());
    const defaultSize = isDot ? 6 : 16;
    const defaultGap = isDot ? 28 : 36;

    this._explicitOpacity = rawOptions.opacity ?? ds.bmtOpacity ?? ds.opacity ?? null;

    this.options = {
      type: rawOptions.type || ds.bmtType || ds.type || 'auto',
      size: Math.max(2, _bmtParseNum(rawOptions.size ?? ds.bmtSize ?? ds.size ?? cssSize, defaultSize)),
      gap: Math.max(4, _bmtParseNum(rawOptions.gap ?? ds.bmtGap ?? ds.gap ?? cssGap, defaultGap)),
      opacity: Math.min(1, Math.max(0.01, _bmtParseNum(this._explicitOpacity ?? cssOpacity, 0.15))),
      color: rawOptions.color || ds.bmtColor || ds.color || '',
      rotateSpeed: _bmtParseNum(rawOptions.rotateSpeed ?? ds.bmtRotateSpeed ?? ds.rotateSpeed ?? cssRotateSpeed, 35),
      moveSpeed: _bmtParseNum(rawOptions.moveSpeed ?? ds.bmtMoveSpeed ?? ds.moveSpeed ?? cssMoveSpeed, 18),
      direction: _bmtParseDirection(
        rawOptions.direction ?? ds.bmtDirection ?? ds.direction ?? cssDirection,
        'tl'
      ),
      angle: _bmtParseNum(rawOptions.angle ?? ds.bmtAngle ?? ds.angle ?? cssAngle, 0),
      stagger: _bmtParseBool(
        rawOptions.stagger ?? ds.bmtStagger ?? ds.stagger ?? cssStagger,
        false
      ),
      fontFamily: rawOptions.fontFamily || ds.bmtFont || '',
      fontWeight: rawOptions.fontWeight || ds.bmtFontWeight || '600',
      zIndex: rawOptions.zIndex ?? (ds.bmtZIndex !== undefined ? Number.parseInt(ds.bmtZIndex, 10) : null)
    };

    this.dpr = Math.min(window.devicePixelRatio || 1, 2);
    this.viewWidth = 0;
    this.viewHeight = 0;
    this.tileWidth = 32;
    this.tileHeight = 32;
    this.cellWidth = 32;
    this.cellHeight = 32;
    this.angle = this.options.angle;
    this.offsetX = 0;
    this.offsetY = 0;
    this.lastTime = 0;
    this.rafId = null;
    this.isPaused = false;
    this.isVisible = true;
    this.isDestroyed = false;
    this.pattern = null;
    this.patternMatrix = typeof DOMMatrix !== 'undefined' ? new DOMMatrix() : null;
    this.loadedImage = null;
    this.resolvedKind = 'text';
    this._renderGeneration = 0;
    this._lastThemeKey = '';
    this._boundTick = (ts) => this._tick(ts);

    this.spriteCanvas = document.createElement('canvas');
    this.spriteCtx = this.spriteCanvas.getContext('2d');
    this.tileCanvas = document.createElement('canvas');
    this.tileCtx = this.tileCanvas.getContext('2d');

    this.container.__bmt_instance = this;
    this.container.setAttribute('data-bmt-ready', 'true');

    this._initDOM(computed);
    this._initObservers();
    this._loadAndRender();
  }

  _initDOM(initialCompStyle = null) {
    this.canvas = document.createElement('canvas');
    this.canvas.className = this.isBody ? 'bmt-canvas is-body' : 'bmt-canvas';
    this.canvas.setAttribute('aria-hidden', 'true');

    if (this.options.zIndex !== null && !Number.isNaN(this.options.zIndex)) {
      this.canvas.style.zIndex = String(this.options.zIndex);
    }

    this._mutatedPosition = false;
    this._mutatedIsolation = false;

    if (!this.isBody) {
      const comp = initialCompStyle || window.getComputedStyle(this.container);
      if (comp.position === 'static') {
        this._prevPosition = this.container.style.position;
        this.container.style.position = 'relative';
        this._mutatedPosition = true;
      }
      if (!comp.isolation || comp.isolation === 'auto') {
        this._prevIsolation = this.container.style.isolation;
        this.container.style.isolation = 'isolate';
        this._mutatedIsolation = true;
      }
    }

    if (this.container.firstChild) {
      this.container.insertBefore(this.canvas, this.container.firstChild);
    } else {
      this.container.appendChild(this.canvas);
    }

    this.ctx = this.canvas.getContext('2d', { alpha: true });
    this._updateCanvasSize();
  }

  _initObservers() {
    this._onResize = () => {
      if (this.isDestroyed) return;
      this.dpr = Math.min(window.devicePixelRatio || 1, 2);
      this._updateCanvasSize();
      this._rebuildSpriteAndTile();
      this._drawFrame();
    };

    if (typeof ResizeObserver !== 'undefined' && !this.isBody) {
      this._resizeObserver = new ResizeObserver(this._onResize);
      this._resizeObserver.observe(this.container);
    } else {
      window.addEventListener('resize', this._onResize, { passive: true });
    }

    if (typeof IntersectionObserver !== 'undefined' && !this.isBody) {
      this._intersectionObserver = new IntersectionObserver(
        (entries) => {
          for (const entry of entries) {
            this.isVisible = entry.isIntersecting;
          }
          this._syncAnimationState();
        },
        { threshold: 0 }
      );
      this._intersectionObserver.observe(this.container);
    }

    this._onVisibilityChange = () => {
      this._syncAnimationState();
    };
    document.addEventListener('visibilitychange', this._onVisibilityChange);

    _bmtRegisterThemeSubscriber(this);
  }

  _onThemeMutation() {
    if (this.isDestroyed) return;
    const comp = window.getComputedStyle(this.container);
    const themeSig = `${this._getResolvedColor(comp)}|${this._getResolvedOpacity(comp)}|${document.documentElement.getAttribute('data-theme') || ''}`;
    if (themeSig === this._lastThemeKey) return;
    this._loadAndRender();
  }

  _updateCanvasSize() {
    if (!this.canvas) return;
    const width = this.isBody ? window.innerWidth : this.container.clientWidth;
    const height = this.isBody ? window.innerHeight : this.container.clientHeight;

    this.viewWidth = Math.max(1, width);
    this.viewHeight = Math.max(1, height);

    const targetW = Math.round(this.viewWidth * this.dpr);
    const targetH = Math.round(this.viewHeight * this.dpr);

    if (this.canvas.width !== targetW || this.canvas.height !== targetH) {
      this.canvas.width = targetW;
      this.canvas.height = targetH;
    }
  }

  _getResolvedColor(compStyle = null) {
    const comp = compStyle || window.getComputedStyle(this.container);
    const rawColor = this.options.color || comp.getPropertyValue('--bmt-color').trim();

    if (rawColor && !rawColor.includes('var(') && rawColor !== 'currentColor') {
      return rawColor;
    }

    if (rawColor && rawColor.includes('var(')) {
      const resolved = _bmtResolveVarString(rawColor, comp);
      if (resolved) return resolved;
    }

    return comp.color || '#8899aa';
  }

  _getResolvedOpacity(compStyle = null) {
    if (this._explicitOpacity !== null && this._explicitOpacity !== undefined && this._explicitOpacity !== '') {
      return Math.min(1, Math.max(0.01, _bmtParseNum(this.options.opacity, 0.15)));
    }
    const comp = compStyle || window.getComputedStyle(this.container);
    const cssOpacity = comp.getPropertyValue('--bmt-opacity').trim();
    return Math.min(1, Math.max(0.01, _bmtParseNum(cssOpacity, 0.15)));
  }

  _getResolvedFontFamily(compStyle = null) {
    if (this.options.fontFamily) return this.options.fontFamily;
    const comp = compStyle || window.getComputedStyle(this.container);
    return comp.fontFamily || 'system-ui, -apple-system, sans-serif';
  }

  _classifyContent() {
    const raw = this.content.trim();
    const forced = String(this.options.type || 'auto').toLowerCase();

    if (forced !== 'text' && (raw.startsWith('<svg') || raw.startsWith('<?xml'))) {
      return { mode: 'svg-inline', value: raw };
    }

    if (/^(?:ico|svg|icon):/i.test(raw)) {
      const iconName = raw.replace(/^(?:ico|svg|icon):/i, '').trim();
      const safeName = _bmtSanitizeIconSegment(iconName);
      if (!safeName) return { mode: 'text', value: raw };

      const url = iconName.startsWith('/') || iconName.startsWith('http')
        ? iconName
        : `${_bmtRouteIconBase}${safeName.replace(/\.svg$/i, '')}.svg`;
      return { mode: 'svg-url', value: url };
    }

    if (/\.svg(?:\?.*)?$/i.test(raw)) {
      const isRemoteOrAbs = raw.startsWith('/') || raw.startsWith('http') || raw.startsWith('./');
      const safeName = isRemoteOrAbs ? raw : _bmtSanitizeIconSegment(raw);
      if (!safeName) return { mode: 'text', value: raw };
      const url = isRemoteOrAbs ? safeName : `${_bmtRouteIconBase}${safeName}`;
      return { mode: 'svg-url', value: url };
    }

    if (/\.(?:png|webp|jpe?g|gif|avif)(?:\?.*)?$/i.test(raw) || /^data:image\//i.test(raw)) {
      return { mode: 'image-url', value: raw };
    }

    if (forced === 'svg' || forced === 'icon') {
      const clean = _bmtSanitizeIconSegment(raw.replace(/\.svg$/i, ''));
      if (!clean) return { mode: 'text', value: raw };
      return { mode: 'svg-url', value: `${_bmtRouteIconBase}${clean}.svg` };
    }

    if (forced === 'image') {
      return { mode: 'image-url', value: raw };
    }

    if (
      raw.length >= 2 &&
      !/\s/.test(raw) &&
      !raw.includes('..') &&
      /^(?:[a-z0-9]+(?:-[a-z0-9]+)*|(?:Custom|Separator)\/[a-zA-Z0-9_-]+)$/.test(raw)
    ) {
      return {
        mode: 'svg-url',
        value: `${_bmtRouteIconBase}${raw}.svg`
      };
    }

    return { mode: 'text', value: raw };
  }

  async _fetchSvgText(url) {
    if (BackgroundMotionText._svgCache.has(url)) {
      return BackgroundMotionText._svgCache.get(url);
    }
    try {
      const resp = await fetch(url, { credentials: 'same-origin' });
      if (!resp.ok) return null;
      const text = await resp.text();
      if (!text.includes('<svg')) return null;
      BackgroundMotionText._svgCache.set(url, text);
      return text;
    } catch {
      return null;
    }
  }

  _svgToImage(svgText, color) {
    return new Promise((resolve) => {
      try {
        const parser = new DOMParser();
        const doc = parser.parseFromString(svgText, 'image/svg+xml');
        const svgEl = doc.documentElement;
        if (!svgEl || svgEl.nodeName.toLowerCase() !== 'svg') {
          resolve(null);
          return;
        }

        const size = this.options.size;
        if (!svgEl.getAttribute('width')) svgEl.setAttribute('width', String(size));
        if (!svgEl.getAttribute('height')) svgEl.setAttribute('height', String(size));

        svgEl.style.color = color;
        svgEl.setAttribute('color', color);
        svgEl.querySelectorAll('[fill]').forEach((node) => {
          const fill = node.getAttribute('fill');
          if (fill && fill !== 'none' && fill !== 'transparent') {
            node.setAttribute('fill', color);
          }
        });
        svgEl.querySelectorAll('[stroke]').forEach((node) => {
          const stroke = node.getAttribute('stroke');
          if (stroke && stroke !== 'none' && stroke !== 'transparent') {
            node.setAttribute('stroke', color);
          }
        });
        if (!svgEl.getAttribute('fill') && svgEl.getAttribute('fill') !== 'none') {
          svgEl.setAttribute('fill', color);
        }

        const serialized = new XMLSerializer().serializeToString(svgEl);
        const dataUrl = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(serialized)}`;

        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = dataUrl;
      } catch {
        resolve(null);
      }
    });
  }

  _loadUrlImage(url) {
    return new Promise((resolve) => {
      const img = new Image();
      img.crossOrigin = 'anonymous';
      img.onload = () => resolve(img);
      img.onerror = () => resolve(null);
      img.src = url;
    });
  }

  async _loadAndRender() {
    if (this.isDestroyed) return;
    const generation = ++this._renderGeneration;

    const comp = window.getComputedStyle(this.container);
    const classification = this._classifyContent();
    const color = this._getResolvedColor(comp);
    const opacity = this._getResolvedOpacity(comp);
    this._lastThemeKey = `${color}|${opacity}|${document.documentElement.getAttribute('data-theme') || ''}`;

    let nextImage = null;
    let nextKind = 'text';

    if (classification.mode === 'svg-inline') {
      const img = await this._svgToImage(classification.value, color);
      if (this.isDestroyed || generation !== this._renderGeneration) return;
      if (img) {
        nextImage = img;
        nextKind = 'image';
      }
    } else if (classification.mode === 'svg-url') {
      const svgText = await this._fetchSvgText(classification.value);
      if (this.isDestroyed || generation !== this._renderGeneration) return;
      if (svgText) {
        const img = await this._svgToImage(svgText, color);
        if (this.isDestroyed || generation !== this._renderGeneration) return;
        if (img) {
          nextImage = img;
          nextKind = 'image';
        }
      }
    } else if (classification.mode === 'image-url') {
      const img = await this._loadUrlImage(classification.value);
      if (this.isDestroyed || generation !== this._renderGeneration) return;
      if (img) {
        nextImage = img;
        nextKind = 'image';
      }
    }

    this.loadedImage = nextImage;
    this.resolvedKind = nextKind;

    this._rebuildSpriteAndTile(comp, color, opacity);
    this._drawFrame();
    this._syncAnimationState();
  }

  _rebuildSpriteAndTile(compStyle = null, preResolvedColor = null, preResolvedOpacity = null) {
    if (!this.spriteCtx || !this.tileCtx) return;

    const comp = compStyle || window.getComputedStyle(this.container);
    const dpr = this.dpr;
    const size = this.options.size;
    const gap = this.options.gap;
    const color = preResolvedColor || this._getResolvedColor(comp);
    const opacity = preResolvedOpacity ?? this._getResolvedOpacity(comp);
    const fontFamily = this._getResolvedFontFamily(comp);

    let itemW = size;
    let itemH = size;

    if (this.resolvedKind === 'text') {
      const font = `${this.options.fontWeight} ${Math.round(size * dpr)}px ${fontFamily}`;
      this.spriteCtx.font = font;
      const metrics = this.spriteCtx.measureText(this.content);
      const measuredW = Math.ceil((metrics.width || size * dpr) / dpr);
      itemW = Math.max(size, measuredW + 2);
      itemH = Math.ceil(size * 1.25);
    }

    this.itemWidth = itemW;
    this.itemHeight = itemH;

    const spritePhysW = Math.max(4, Math.ceil(itemW * dpr));
    const spritePhysH = Math.max(4, Math.ceil(itemH * dpr));
    this.spriteCanvas.width = spritePhysW;
    this.spriteCanvas.height = spritePhysH;

    const sCtx = this.spriteCtx;
    sCtx.clearRect(0, 0, spritePhysW, spritePhysH);
    sCtx.save();
    sCtx.globalAlpha = opacity;

    if (this.resolvedKind === 'image' && this.loadedImage) {
      const natW = this.loadedImage.naturalWidth || size;
      const natH = this.loadedImage.naturalHeight || size;
      const scale = Math.min(spritePhysW / natW, spritePhysH / natH);
      const drawW = natW * scale;
      const drawH = natH * scale;
      const dx = (spritePhysW - drawW) * 0.5;
      const dy = (spritePhysH - drawH) * 0.5;
      sCtx.drawImage(this.loadedImage, dx, dy, drawW, drawH);
    } else {
      const trimmed = this.content.trim();
      if (_bmtDotChars.has(trimmed)) {
        sCtx.fillStyle = color;
        sCtx.beginPath();
        const radius = Math.max(1, (size * dpr) * 0.35);
        sCtx.arc(spritePhysW * 0.5, spritePhysH * 0.5, radius, 0, Math.PI * 2);
        sCtx.fill();
      } else {
        sCtx.font = `${this.options.fontWeight} ${Math.round(size * dpr)}px ${fontFamily}`;
        sCtx.fillStyle = color;
        sCtx.textAlign = 'center';
        sCtx.textBaseline = 'middle';
        sCtx.fillText(this.content, spritePhysW * 0.5, spritePhysH * 0.5);
      }
    }
    sCtx.restore();

    let cellW;
    let cellH;
    if (this.rotate) {
      const diag = Math.ceil(Math.hypot(itemW, itemH));
      cellW = Math.max(diag + 4, itemW + gap);
      cellH = Math.max(diag + 4, itemH + gap);
    } else {
      cellW = itemW + gap;
      cellH = itemH + gap;
    }

    this.cellWidth = cellW;
    this.cellHeight = cellH;

    const cellPhysW = Math.max(4, Math.round(cellW * dpr));
    const cellPhysH = Math.max(4, Math.round(cellH * dpr));

    if (this.options.stagger) {
      this.tileWidth = cellW;
      this.tileHeight = cellH * 2;
      this.tileCanvas.width = cellPhysW;
      this.tileCanvas.height = cellPhysH * 2;
    } else {
      this.tileWidth = cellW;
      this.tileHeight = cellH;
      this.tileCanvas.width = cellPhysW;
      this.tileCanvas.height = cellPhysH;
    }

    if (this.tileWidth > 0) this.offsetX = ((this.offsetX % this.tileWidth) + this.tileWidth) % this.tileWidth;
    if (this.tileHeight > 0) this.offsetY = ((this.offsetY % this.tileHeight) + this.tileHeight) % this.tileHeight;

    this._renderTileCanvas((this.angle * Math.PI) / 180);

    // Crear CanvasPattern únicamente cuando se reconstruye el sprite/tile (nunca cada frame en _tick)
    if (this.ctx) {
      this.pattern = this.ctx.createPattern(this.tileCanvas, 'repeat');
    }
  }

  _renderTileCanvas(angleRad) {
    const tW = this.tileCanvas.width;
    const tH = this.tileCanvas.height;
    const tCtx = this.tileCtx;
    const sW = this.spriteCanvas.width;
    const sH = this.spriteCanvas.height;

    const drawAt = (cx, cy) => {
      tCtx.save();
      tCtx.translate(cx, cy);
      if (angleRad !== 0) {
        tCtx.rotate(angleRad);
      }
      tCtx.drawImage(this.spriteCanvas, -sW * 0.5, -sH * 0.5, sW, sH);
      tCtx.restore();
    };

    tCtx.clearRect(0, 0, tW, tH);

    if (this.options.stagger) {
      drawAt(tW * 0.5, tH * 0.25);
      drawAt(0, tH * 0.75);
      drawAt(tW, tH * 0.75);
    } else {
      drawAt(tW * 0.5, tH * 0.5);
    }
  }

  _drawFrame() {
    if (!this.ctx || !this.canvas) return;

    const cW = this.canvas.width;
    const cH = this.canvas.height;
    const ctx = this.ctx;

    ctx.clearRect(0, 0, cW, cH);

    const shiftX = this.offsetX * this.dpr;
    const shiftY = this.offsetY * this.dpr;

    // En modo rotación continua, dibujar directamente desde el spriteCanvas cacheado evitando ctx.createPattern a 60fps
    if (this.rotate) {
      const tilePhysW = Math.max(4, this.tileWidth * this.dpr);
      const tilePhysH = Math.max(4, this.tileHeight * this.dpr);
      const sW = this.spriteCanvas.width;
      const sH = this.spriteCanvas.height;
      const angleRad = (this.angle * Math.PI) / 180;

      const drawSpriteAt = (cx, cy) => {
        ctx.save();
        ctx.translate(cx, cy);
        if (angleRad !== 0) ctx.rotate(angleRad);
        ctx.drawImage(this.spriteCanvas, -sW * 0.5, -sH * 0.5, sW, sH);
        ctx.restore();
      };

      const startX = shiftX - tilePhysW;
      const startY = shiftY - tilePhysH;
      const endX = cW + tilePhysW;
      const endY = cH + tilePhysH;

      for (let ty = startY; ty <= endY; ty += tilePhysH) {
        for (let tx = startX; tx <= endX; tx += tilePhysW) {
          if (this.options.stagger) {
            drawSpriteAt(tx + tilePhysW * 0.5, ty + tilePhysH * 0.25);
            drawSpriteAt(tx, ty + tilePhysH * 0.75);
          } else {
            drawSpriteAt(tx + tilePhysW * 0.5, ty + tilePhysH * 0.5);
          }
        }
      }
      return;
    }

    if (!this.pattern) return;

    if (this.pattern.setTransform && this.patternMatrix) {
      this.patternMatrix.a = 1;
      this.patternMatrix.b = 0;
      this.patternMatrix.c = 0;
      this.patternMatrix.d = 1;
      this.patternMatrix.e = shiftX;
      this.patternMatrix.f = shiftY;
      this.pattern.setTransform(this.patternMatrix);
      ctx.fillStyle = this.pattern;
      ctx.fillRect(0, 0, cW, cH);
    } else {
      ctx.save();
      ctx.translate(shiftX, shiftY);
      ctx.fillStyle = this.pattern;
      ctx.fillRect(-shiftX, -shiftY, cW, cH);
      ctx.restore();
    }
  }

  _syncAnimationState() {
    const reduced = _bmtPrefersReducedMotion();
    const shouldAnimate =
      !this.isDestroyed &&
      !this.isPaused &&
      this.isVisible &&
      !document.hidden &&
      !reduced &&
      (this.rotate || this.moveBg);

    if (shouldAnimate && !this.rafId) {
      this.lastTime = performance.now();
      this.rafId = requestAnimationFrame(this._boundTick);
    } else if (!shouldAnimate && this.rafId) {
      cancelAnimationFrame(this.rafId);
      this.rafId = null;
    }
  }

  _tick(timestamp) {
    this.rafId = null;
    if (this.isDestroyed || this.isPaused || !this.isVisible || document.hidden || _bmtPrefersReducedMotion()) {
      return;
    }

    const dt = Math.min((timestamp - this.lastTime) / 1000, 0.1);
    this.lastTime = timestamp;

    if (this.rotate) {
      this.angle = (this.angle + this.options.rotateSpeed * dt) % 360;
    }

    if (this.moveBg) {
      const dir = _bmtDirectionVectors[this.options.direction] || _bmtDirectionVectors.tl;
      const step = this.options.moveSpeed * dt;
      this.offsetX = (((this.offsetX + dir.x * step) % this.tileWidth) + this.tileWidth) % this.tileWidth;
      this.offsetY = (((this.offsetY + dir.y * step) % this.tileHeight) + this.tileHeight) % this.tileHeight;
    }

    this._drawFrame();
    this.rafId = requestAnimationFrame(this._boundTick);
  }

  setContent(content, type = 'auto') {
    this.content = String(content ?? '•');
    this.options.type = type;
    this._loadAndRender();
    return this;
  }

  setRotate(rotate) {
    const next = _bmtParseBool(rotate, false);
    if (this.rotate !== next) {
      this.rotate = next;
      this._rebuildSpriteAndTile();
      this._drawFrame();
      this._syncAnimationState();
    }
    return this;
  }

  setMoveBg(moveBg) {
    this.moveBg = _bmtParseBool(moveBg, true);
    this._syncAnimationState();
    return this;
  }

  setDirection(direction) {
    this.options.direction = _bmtParseDirection(direction, this.options.direction || 'tl');
    return this;
  }

  setStagger(stagger) {
    const next = _bmtParseBool(stagger, false);
    if (this.options.stagger !== next) {
      this.options.stagger = next;
      this._rebuildSpriteAndTile();
      this._drawFrame();
    }
    return this;
  }

  setOptions(newOptions = {}) {
    if (!newOptions || typeof newOptions !== 'object') return this;
    const normalized = { ...newOptions };
    if ('opacity' in normalized) {
      this._explicitOpacity = normalized.opacity;
    }
    if ('direction' in normalized) {
      normalized.direction = _bmtParseDirection(normalized.direction, this.options.direction || 'tl');
    }
    if ('stagger' in normalized) {
      normalized.stagger = _bmtParseBool(normalized.stagger, false);
    }
    Object.assign(this.options, normalized);
    this._loadAndRender();
    return this;
  }

  pause() {
    this.isPaused = true;
    this._syncAnimationState();
    return this;
  }

  resume() {
    this.isPaused = false;
    this._syncAnimationState();
    return this;
  }

  destroy() {
    this.isDestroyed = true;
    this._renderGeneration++;

    if (this.rafId) {
      cancelAnimationFrame(this.rafId);
      this.rafId = null;
    }
    if (this._resizeObserver) {
      this._resizeObserver.disconnect();
      this._resizeObserver = null;
    }
    window.removeEventListener('resize', this._onResize);

    if (this._intersectionObserver) {
      this._intersectionObserver.disconnect();
      this._intersectionObserver = null;
    }
    _bmtUnregisterThemeSubscriber(this);
    document.removeEventListener('visibilitychange', this._onVisibilityChange);

    // Liberar memoria GPU de los tres lienzos
    if (this.canvas) {
      this.canvas.width = 0;
      this.canvas.height = 0;
      if (this.canvas.parentNode) {
        this.canvas.parentNode.removeChild(this.canvas);
      }
    }
    if (this.spriteCanvas) {
      this.spriteCanvas.width = 0;
      this.spriteCanvas.height = 0;
    }
    if (this.tileCanvas) {
      this.tileCanvas.width = 0;
      this.tileCanvas.height = 0;
    }
    this.pattern = null;

    if (this.container) {
      if (this._mutatedPosition) {
        if (this._prevPosition) this.container.style.position = this._prevPosition;
        else this.container.style.removeProperty('position');
      }
      if (this._mutatedIsolation) {
        if (this._prevIsolation) this.container.style.isolation = this._prevIsolation;
        else this.container.style.removeProperty('isolation');
      }
      if (this.container.__bmt_instance === this) {
        delete this.container.__bmt_instance;
        this.container.removeAttribute('data-bmt-ready');
      }
    }
  }
}

export function backgroundMotionText(content, rotate = false, moveBg = false, options = {}) {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return null;
  }

  const instances = [];

  if (content !== undefined && content !== null && content !== '') {
    const globalInstance = new BackgroundMotionText(content, rotate, moveBg, options);
    if (!globalInstance.isDestroyed) {
      instances.push(globalInstance);
    }
  }

  const initDeclarativeElements = (collect = false) => {
    document.querySelectorAll('.background-motion-text, [data-bmt]').forEach((el) => {
      if (!el.__bmt_instance) {
        const inst = new BackgroundMotionText(el);
        if (collect && !inst.isDestroyed) {
          instances.push(inst);
        }
      }
    });
  };

  initDeclarativeElements(true);

  if (!window.__bmt_listeners_bound) {
    window.__bmt_listeners_bound = true;
    const onDynamicUpdate = () => initDeclarativeElements(false);
    document.addEventListener('contentUpdated', onDynamicUpdate);
    document.addEventListener('remoteContentUpdated', onDynamicUpdate);
  }

  return instances.length === 1 ? instances[0] : instances;
}

if (typeof window !== 'undefined') {
  window.BackgroundMotionText = BackgroundMotionText;
  window.backgroundMotionText = backgroundMotionText;
}
