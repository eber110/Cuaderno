/**
 * @function notification
 * @async
 * @description Sistema de notificaciones del núcleo activado automáticamente mediante parámetros de URL (`?success=...`, `?danger=...`, `?warning=...`, `?caution=...`, `?error=...`) tras redirecciones del servidor. Evalúa el contraste real WCAG del fondo (incluyendo `::before` y filtros CSS) para elegir automáticamente texto claro u oscuro mediante `--notif-contrast-color`.
 *
 * Se autoejecuta en `DOMContentLoaded` (o microtask si el DOM ya cargó) cuando no está registrado manualmente en `jsConfig.functions`, exponiendo también `window.notification`. Tras cerrarse manual o automáticamente (8 segundos), limpia únicamente el parámetro de notificación en el historial (`history.replaceState`) conservando intactos el resto de query params y el `#hash`.
 *
 * Sus reglas en `Resources/Css/moduleJsStyle.css` están envueltas en `:where(#divNotification)`, `:where(#containerNotification)` y `:where(#closeNotification)`, por lo que cualquier utilidad JIT o clase pasada por `optionalClass` sobrescribe el aspecto sin usar `!important`.
 *
 * @note El mensaje se inserta con `textContent` (protegido contra XSS) y se recorta a un máximo de `500` caracteres.
 * @note Usa `role="alert"` (`aria-live="assertive"`) para `error`/`danger` y `role="status"` (`aria-live="polite"`) para `success`/`warning`/`caution`.
 * @note Reacciona automáticamente a cambios de tema `html[data-theme]` recalculando el contraste WCAG en vivo y respeta `prefers-reduced-motion` omitiendo la animación GSAP.
 *
 * @param {string} [optionalClass=''] - Clases CSS adicionales aplicadas al recuadro `#containerNotification` (el arranque automático usa `'shadow border2'`). Las clases que comienzan por `text`, `color`, `bold` o `x` también se propagan a `#notificationMsg`. Úsalo al invocar `notification()` manualmente desde `jsConfig.json` o JS.
 *
 * @attribute data-notif-contrast="light|dark" - (Automático, generado en runtime) Indica el modo de contraste WCAG calculado sobre `#containerNotification` según la luminancia efectiva de su fondo.
 *
 * @css #divNotification - Contenedor fijo superior centrado que posiciona la alerta en la parte alta de la pantalla y gestiona su capa con `--notification-z`.
 * @css #containerNotification - Caja visual de la notificación que recibe `.back-success`, `.back-danger` o `.back-caution` más las clases de `optionalClass`; hereda el contraste desde `--notif-contrast-color`.
 * @css #notificationMsg - Nodo interno donde se renderiza el texto saneado del mensaje y al que se propagan utilidades tipográficas (`text*`, `color*`, `bold*`, `x*`).
 * @css #closeNotification - Botón `<button type="button">` accesible en la esquina superior derecha con el icono `svg('xmark')` (o `✕` de respaldo) para cerrar manualmente la alerta.
 *
 * @cssvar --notification-z - (Defecto: 900000000) Nivel `z-index` del contenedor `#divNotification`. Sobrescríbelo si necesitas que la alerta quede debajo o encima de un modal específico.
 * @cssvar --notif-contrast-color - (Calculada automáticamente) Color de texto resuelto dinámicamente para garantizar contraste WCAG sobre el fondo de `#containerNotification`.
 * @cssvar --notif-text-light - (Defecto: #ffffff) Color claro candidato que evalúa el algoritmo WCAG cuando el fondo es oscuro. Defínelo sobre `#containerNotification` para personalizar el texto claro.
 * @cssvar --notif-text-dark - (Defecto: #111827) Color oscuro candidato que evalúa el algoritmo WCAG cuando el fondo es claro. Defínelo sobre `#containerNotification` para personalizar el texto oscuro.
 *
 * @method notification(optionalClass) - Inspecciona `window.location.search`, muestra la notificación si existe un parámetro compatible y retorna `Promise<{ element: HTMLElement, close: Function }|null>`.
 * @method controller.close() - Método del controlador retornado por `notification()` para cerrar la alerta programáticamente con animación y limpiar la URL.
 *
 * @requires aaSvgStore - Función `svg('xmark')` para cargar el icono de cierre bajo demanda (opcional; usa `✕` si falla).
 * @requires lang - Traducción opcional de la etiqueta accesible `close_notification` vía `t()`.
 * @requires gsap - GreenSock Animation Platform (opcional) para animar la entrada y salida cuando no está activo `prefers-reduced-motion`.
 *
 * @example
 * // Redirección desde PHP o enlaces con parámetros de notificación
 * // @desc Muestra alertas de éxito, advertencia o error tras redirigir conservando otros parámetros de búsqueda y el hash.
 * // Éxito (fondo .back-success, role="status")
 * // https://tusitio.com/perfil?tab=seguridad&success=Perfil%20actualizado%20correctamente#datos
 *
 * // Advertencia o precaución (fondo .back-caution, role="status")
 * // https://tusitio.com/pedidos?caution=Tu%20sesi%C3%B3n%20expira%20pronto
 *
 * // Error / peligro (fondo .back-danger, role="alert")
 * // https://tusitio.com/login?danger=Credenciales%20inv%C3%A1lidas
 *
 * @example
 * // Invocación manual con clases JIT personalizadas y cierre programático
 * // @desc Permite personalizar bordes, sombras o tipografía y cerrar la notificación tras una acción del usuario.
 * const notif = await notification('br20 p20 shadow-lg x16 bold600');
 * if (notif) {
 *   console.log('Notificación activa:', notif.element.id);
 *   // Cerrar manualmente antes de los 8 segundos:
 *   // notif.close();
 * }
 *
 * @example
 * // Personalización CSS de z-index y colores de contraste WCAG
 * // @desc Ajusta la capa superior y la paleta de contraste claro/oscuro sin usar !important gracias a :where().
 * :root {
 *   --notification-z: 10000;
 * }
 * #containerNotification {
 *   --notif-text-light: #f8fafc;
 *   --notif-text-dark: #0f172a;
 *   border-radius: 18px;
 * }
 *
 * @returns {Promise<{ element: HTMLElement, close: Function }|null>} Controlador con el nodo DOM y `close()`, o `null` si no hay parámetro activo en la URL.
 */

const _notifAutoCloseMs = 8000;
const _notifMaxLength = 500;
const _notifDefaultLightText = '#ffffff';
const _notifDefaultDarkText = '#111827';
const _notifParamMap = [
  { param: 'error', bgClass: 'back-danger', role: 'alert' },
  { param: 'success', bgClass: 'back-success', role: 'status' },
  { param: 'warning', bgClass: 'back-caution', role: 'status' },
  { param: 'caution', bgClass: 'back-caution', role: 'status' },
  { param: 'danger', bgClass: 'back-danger', role: 'alert' }
];

let _notifActiveController = null;
let _notifInFlight = false;
let _notifReducedMotionMql = null;
let _notifAutoBootDone = false;

function _notifGetGsap() {
  if (typeof window !== 'undefined' && typeof window.gsap !== 'undefined') {
    return window.gsap;
  }
  if (typeof gsap !== 'undefined') {
    return gsap;
  }
  return null;
}

function _notifPrefersReducedMotion() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  if (!_notifReducedMotionMql) {
    _notifReducedMotionMql = window.matchMedia('(prefers-reduced-motion: reduce)');
  }
  return Boolean(_notifReducedMotionMql && _notifReducedMotionMql.matches);
}

function _notifTranslate(key, fallback) {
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

function _notifGetSvgLoader() {
  if (typeof svg === 'function') {
    return svg;
  }
  if (typeof window !== 'undefined' && typeof window.svg === 'function') {
    return window.svg;
  }
  return null;
}

function _notifClamp(value, min, max) {
  return Math.max(min, Math.min(max, value));
}

function _notifParseFilterRatio(raw) {
  const token = String(raw || '').trim();
  if (!token) return null;
  if (token.endsWith('%')) {
    const num = Number.parseFloat(token.slice(0, -1));
    return Number.isFinite(num) ? num / 100 : null;
  }
  const num = Number.parseFloat(token);
  return Number.isFinite(num) ? num : null;
}

function _notifParseColor(value) {
  if (typeof value !== 'string') return null;
  const raw = value.trim().toLowerCase();
  if (!raw || raw === 'none') return null;
  if (raw === 'transparent') {
    return { r: 0, g: 0, b: 0, a: 0 };
  }

  if (raw.startsWith('#')) {
    const hex = raw.slice(1);
    if (hex.length === 3 || hex.length === 4) {
      const r = Number.parseInt(hex[0] + hex[0], 16);
      const g = Number.parseInt(hex[1] + hex[1], 16);
      const b = Number.parseInt(hex[2] + hex[2], 16);
      const a = hex.length === 4 ? Number.parseInt(hex[3] + hex[3], 16) / 255 : 1;
      if ([r, g, b, a].every(Number.isFinite)) {
        return { r, g, b, a };
      }
      return null;
    }
    if (hex.length === 6 || hex.length === 8) {
      const r = Number.parseInt(hex.slice(0, 2), 16);
      const g = Number.parseInt(hex.slice(2, 4), 16);
      const b = Number.parseInt(hex.slice(4, 6), 16);
      const a = hex.length === 8 ? Number.parseInt(hex.slice(6, 8), 16) / 255 : 1;
      if ([r, g, b, a].every(Number.isFinite)) {
        return { r, g, b, a };
      }
      return null;
    }
    return null;
  }

  const rgbMatch = raw.match(/^rgba?\(([^)]+)\)$/);
  if (rgbMatch) {
    const body = rgbMatch[1].trim();
    let channelsPart = body;
    let alphaPart = null;

    if (body.includes('/')) {
      const slashParts = body.split('/');
      channelsPart = slashParts[0].trim();
      alphaPart = (slashParts[1] || '').trim();
    }

    const parts = channelsPart.includes(',')
      ? channelsPart.split(',').map((p) => p.trim())
      : channelsPart.split(/\s+/).filter(Boolean);

    if (parts.length < 3) return null;

    const parseChannel = (token) => {
      if (token.endsWith('%')) {
        const pct = Number.parseFloat(token.slice(0, -1));
        return Number.isFinite(pct) ? _notifClamp((pct / 100) * 255, 0, 255) : NaN;
      }
      const num = Number.parseFloat(token);
      return Number.isFinite(num) ? _notifClamp(num, 0, 255) : NaN;
    };

    const r = parseChannel(parts[0]);
    const g = parseChannel(parts[1]);
    const b = parseChannel(parts[2]);

    const rawAlpha = alphaPart !== null ? alphaPart : (parts[3] !== undefined ? parts[3] : '1');
    let a = 1;
    if (rawAlpha !== '') {
      if (rawAlpha.endsWith('%')) {
        const pct = Number.parseFloat(rawAlpha.slice(0, -1));
        a = Number.isFinite(pct) ? _notifClamp(pct / 100, 0, 1) : 1;
      } else {
        const num = Number.parseFloat(rawAlpha);
        a = Number.isFinite(num) ? _notifClamp(num, 0, 1) : 1;
      }
    }

    if ([r, g, b, a].every(Number.isFinite)) {
      return { r, g, b, a };
    }
    return null;
  }

  const srgbMatch = raw.match(/^color\(\s*srgb\s+([^)]+)\)$/);
  if (srgbMatch) {
    const body = srgbMatch[1].trim();
    const [channelsPart, alphaPart] = body.includes('/')
      ? body.split('/').map((s) => s.trim())
      : [body, null];
    const parts = channelsPart.split(/\s+/).filter(Boolean);
    if (parts.length >= 3) {
      const r = _notifClamp(Number.parseFloat(parts[0]) * 255, 0, 255);
      const g = _notifClamp(Number.parseFloat(parts[1]) * 255, 0, 255);
      const b = _notifClamp(Number.parseFloat(parts[2]) * 255, 0, 255);
      let a = 1;
      if (alphaPart) {
        a = alphaPart.endsWith('%')
          ? _notifClamp(Number.parseFloat(alphaPart.slice(0, -1)) / 100, 0, 1)
          : _notifClamp(Number.parseFloat(alphaPart), 0, 1);
      }
      if ([r, g, b, a].every(Number.isFinite)) {
        return { r, g, b, a };
      }
    }
  }

  return null;
}

function _notifApplyCssFilters(rgba, filterStr) {
  if (!rgba || typeof filterStr !== 'string') return rgba;
  const trimmed = filterStr.trim();
  if (!trimmed || trimmed === 'none') return rgba;

  let { r, g, b, a } = rgba;
  const fnRegex = /([a-z-]+)\(([^)]*)\)/gi;
  let match;

  while ((match = fnRegex.exec(trimmed)) !== null) {
    const fn = match[1].toLowerCase();
    const val = _notifParseFilterRatio(match[2]);
    if (val === null) continue;

    if (fn === 'sepia') {
      const s = _notifClamp(val, 0, 1);
      const inv = 1 - s;
      const nr = r * (0.393 + 0.607 * inv) + g * (0.769 - 0.769 * inv) + b * (0.189 - 0.189 * inv);
      const ng = r * (0.349 - 0.349 * inv) + g * (0.686 + 0.314 * inv) + b * (0.168 - 0.168 * inv);
      const nb = r * (0.272 - 0.272 * inv) + g * (0.534 - 0.534 * inv) + b * (0.131 + 0.869 * inv);
      r = _notifClamp(nr, 0, 255);
      g = _notifClamp(ng, 0, 255);
      b = _notifClamp(nb, 0, 255);
    } else if (fn === 'grayscale') {
      const s = _notifClamp(val, 0, 1);
      const inv = 1 - s;
      const nr = r * (0.2126 + 0.7874 * inv) + g * (0.7152 - 0.7152 * inv) + b * (0.0722 - 0.0722 * inv);
      const ng = r * (0.2126 - 0.2126 * inv) + g * (0.7152 + 0.2848 * inv) + b * (0.0722 - 0.0722 * inv);
      const nb = r * (0.2126 - 0.2126 * inv) + g * (0.7152 - 0.7152 * inv) + b * (0.0722 + 0.9278 * inv);
      r = _notifClamp(nr, 0, 255);
      g = _notifClamp(ng, 0, 255);
      b = _notifClamp(nb, 0, 255);
    } else if (fn === 'brightness') {
      const k = Math.max(0, val);
      r = _notifClamp(r * k, 0, 255);
      g = _notifClamp(g * k, 0, 255);
      b = _notifClamp(b * k, 0, 255);
    } else if (fn === 'invert') {
      const p = _notifClamp(val, 0, 1);
      r = _notifClamp(r * (1 - p) + (255 - r) * p, 0, 255);
      g = _notifClamp(g * (1 - p) + (255 - g) * p, 0, 255);
      b = _notifClamp(b * (1 - p) + (255 - b) * p, 0, 255);
    } else if (fn === 'opacity') {
      a = _notifClamp(a * _notifClamp(val, 0, 1), 0, 1);
    }
  }

  return { r, g, b, a };
}

function _notifBlendOver(fg, bg) {
  if (!fg) return bg;
  if (!bg) return fg;
  const af = _notifClamp(fg.a, 0, 1);
  if (af <= 0) return bg;
  if (af >= 1) return { r: fg.r, g: fg.g, b: fg.b, a: 1 };

  const ab = _notifClamp(bg.a, 0, 1);
  const outA = af + ab * (1 - af);
  if (outA <= 0) {
    return { r: 255, g: 255, b: 255, a: 0 };
  }

  return {
    r: (fg.r * af + bg.r * ab * (1 - af)) / outA,
    g: (fg.g * af + bg.g * ab * (1 - af)) / outA,
    b: (fg.b * af + bg.b * ab * (1 - af)) / outA,
    a: outA
  };
}

function _notifRelativeLuminance(rgb) {
  const toLinear = (c) => {
    const srgb = _notifClamp(c, 0, 255) / 255;
    return srgb <= 0.04045 ? srgb / 12.92 : Math.pow((srgb + 0.055) / 1.055, 2.4);
  };
  return (0.2126 * toLinear(rgb.r)) + (0.7152 * toLinear(rgb.g)) + (0.0722 * toLinear(rgb.b));
}

function _notifContrastRatio(l1, l2) {
  const brightest = Math.max(l1, l2);
  const darkest = Math.min(l1, l2);
  return (brightest + 0.05) / (darkest + 0.05);
}

function _notifGetSafeComputedStyle(el, pseudo) {
  if (typeof window === 'undefined' || typeof window.getComputedStyle !== 'function' || !el) {
    return null;
  }
  try {
    return pseudo ? window.getComputedStyle(el, pseudo) : window.getComputedStyle(el);
  } catch (_) {
    return null;
  }
}

function _notifResolvePageBackdrop() {
  const isDarkTheme = typeof document !== 'undefined' &&
    document.documentElement &&
    document.documentElement.getAttribute('data-theme') === 'dark';

  let backdrop = isDarkTheme
    ? { r: 9, g: 39, b: 67, a: 1 }
    : { r: 255, g: 255, b: 255, a: 1 };

  if (typeof document === 'undefined') {
    return backdrop;
  }

  const rootStyle = _notifGetSafeComputedStyle(document.documentElement);
  if (rootStyle) {
    const rootBg = _notifParseColor(rootStyle.backgroundColor);
    if (rootBg && rootBg.a > 0) {
      backdrop = _notifBlendOver(rootBg, backdrop);
    }
  }

  const bodyStyle = document.body ? _notifGetSafeComputedStyle(document.body) : null;
  if (bodyStyle) {
    const bodyBg = _notifParseColor(bodyStyle.backgroundColor);
    if (bodyBg && bodyBg.a > 0) {
      backdrop = _notifBlendOver(bodyBg, backdrop);
    }
  }

  return backdrop;
}

function _notifResolveEffectiveBackground(containerEl) {
  let effectiveBg = _notifResolvePageBackdrop();
  const containerStyle = _notifGetSafeComputedStyle(containerEl);

  if (containerStyle) {
    let ownBg = _notifParseColor(containerStyle.backgroundColor);
    if (ownBg && ownBg.a > 0) {
      ownBg = _notifApplyCssFilters(ownBg, containerStyle.filter);
      const ownOpacity = Number.parseFloat(containerStyle.opacity);
      if (Number.isFinite(ownOpacity)) {
        ownBg.a = _notifClamp(ownBg.a * ownOpacity, 0, 1);
      }
      effectiveBg = _notifBlendOver(ownBg, effectiveBg);
    }
  }

  // Las utilidades semánticas (.back-success, .back-danger, .back-caution) pintan color y filtro en ::before
  const beforeStyle = _notifGetSafeComputedStyle(containerEl, '::before');
  if (
    beforeStyle &&
    beforeStyle.content !== 'none' &&
    beforeStyle.display !== 'none' &&
    beforeStyle.visibility !== 'hidden'
  ) {
    let beforeBg = _notifParseColor(beforeStyle.backgroundColor);
    if (beforeBg && beforeBg.a > 0) {
      beforeBg = _notifApplyCssFilters(beforeBg, beforeStyle.filter);
      const beforeOpacity = Number.parseFloat(beforeStyle.opacity);
      if (Number.isFinite(beforeOpacity)) {
        beforeBg.a = _notifClamp(beforeBg.a * beforeOpacity, 0, 1);
      }
      effectiveBg = _notifBlendOver(beforeBg, effectiveBg);
    }
  }

  return effectiveBg;
}

function _notifApplyContrastColor(containerEl) {
  if (!containerEl) return null;

  const containerStyle = _notifGetSafeComputedStyle(containerEl);
  const customLight = containerStyle && typeof containerStyle.getPropertyValue === 'function'
    ? containerStyle.getPropertyValue('--notif-text-light').trim()
    : '';
  const customDark = containerStyle && typeof containerStyle.getPropertyValue === 'function'
    ? containerStyle.getPropertyValue('--notif-text-dark').trim()
    : '';

  const lightColor = customLight || _notifDefaultLightText;
  const darkColor = customDark || _notifDefaultDarkText;

  const lightRgb = _notifParseColor(lightColor) || { r: 255, g: 255, b: 255, a: 1 };
  const darkRgb = _notifParseColor(darkColor) || { r: 17, g: 24, b: 39, a: 1 };

  const effectiveBg = _notifResolveEffectiveBackground(containerEl);
  const bgLum = _notifRelativeLuminance(effectiveBg);

  const lightContrast = _notifContrastRatio(bgLum, _notifRelativeLuminance(lightRgb));
  const darkContrast = _notifContrastRatio(bgLum, _notifRelativeLuminance(darkRgb));

  const useLight = lightContrast >= darkContrast;
  const chosenColor = useLight ? lightColor : darkColor;

  if (containerEl.style && typeof containerEl.style.setProperty === 'function') {
    containerEl.style.setProperty('--notif-contrast-color', chosenColor);
  }
  if (containerEl.dataset) {
    containerEl.dataset.notifContrast = useLight ? 'light' : 'dark';
  }

  return chosenColor;
}

function _notifParseOptionalClasses(optionalClass) {
  const safeClasses = [];
  const textClasses = [];
  if (typeof optionalClass !== 'string' || optionalClass.trim() === '') {
    return { safeClasses: '', textClasses: '' };
  }

  const tokens = optionalClass.trim().split(/\s+/);
  for (let i = 0; i < tokens.length; i++) {
    const cls = tokens[i];
    if (!cls || !/^[a-zA-Z0-9_-]+$/.test(cls)) continue;
    safeClasses.push(cls);
    if (
      cls.startsWith('text') ||
      cls.startsWith('color') ||
      cls.startsWith('bold') ||
      cls.startsWith('x')
    ) {
      textClasses.push(cls);
    }
  }

  return {
    safeClasses: safeClasses.join(' '),
    textClasses: textClasses.join(' ')
  };
}

function _notifFindActiveEntry() {
  const params = new URLSearchParams(window.location.search || '');
  for (let i = 0; i < _notifParamMap.length; i++) {
    const entry = _notifParamMap[i];
    const val = params.get(entry.param);
    if (typeof val === 'string' && val.length > 0) {
      return { value: val, bgClass: entry.bgClass, role: entry.role };
    }
  }
  return null;
}

function _notifBuildCleanUrl() {
  const params = new URLSearchParams(window.location.search || '');
  for (let i = 0; i < _notifParamMap.length; i++) {
    params.delete(_notifParamMap[i].param);
  }
  const remaining = params.toString();
  const hash = window.location.hash || '';
  return `${window.location.pathname || '/'}${remaining ? `?${remaining}` : ''}${hash}`;
}

export async function notification(optionalClass = '') {
  if (typeof window === 'undefined' || typeof document === 'undefined' || !document.body) {
    return null;
  }

  if (_notifInFlight || document.getElementById('divNotification')) {
    return _notifActiveController;
  }

  const activeEntry = _notifFindActiveEntry();
  if (!activeEntry) {
    return null;
  }

  _notifInFlight = true;
  let closeIconMarkup = '';
  try {
    const svgLoader = _notifGetSvgLoader();
    if (svgLoader) {
      try {
        const loaded = await svgLoader('xmark');
        if (typeof loaded === 'string' && loaded.includes('<svg') && !loaded.includes('svg-error-icon')) {
          closeIconMarkup = loaded;
        }
      } catch (_) {
        closeIconMarkup = '';
      }
    }
  } finally {
    _notifInFlight = false;
  }

  if (document.getElementById('divNotification')) {
    return _notifActiveController;
  }

  const { safeClasses, textClasses } = _notifParseOptionalClasses(optionalClass);

  const divNotification = document.createElement('div');
  divNotification.id = 'divNotification';
  divNotification.className = 'container-xl fixed text-protected pl20 pr20 flex-row gap10 top-center toppx40';
  divNotification.setAttribute('role', activeEntry.role);
  divNotification.setAttribute('aria-live', activeEntry.role === 'alert' ? 'assertive' : 'polite');

  const containerNotification = document.createElement('div');
  containerNotification.id = 'containerNotification';
  containerNotification.className = `${activeEntry.bgClass} p15 pl25 pr45 br15${safeClasses ? ` ${safeClasses}` : ''}`;

  const closeNotification = document.createElement('button');
  closeNotification.type = 'button';
  closeNotification.id = 'closeNotification';
  closeNotification.className = 'absolute top right mt16 mr10 br50 pointer x18 bold200 wpx22 hpx22 ar-square flex-row center-center';
  closeNotification.setAttribute('aria-label', _notifTranslate('close_notification', 'Cerrar notificación'));
  if (closeIconMarkup) {
    closeNotification.innerHTML = closeIconMarkup;
    const svgEl = closeNotification.querySelector('svg');
    if (svgEl) {
      svgEl.setAttribute('aria-hidden', 'true');
    }
  } else {
    closeNotification.textContent = '✕';
  }

  const notificationMsg = document.createElement('div');
  notificationMsg.id = 'notificationMsg';
  if (textClasses) {
    notificationMsg.className = textClasses;
  }
  notificationMsg.textContent = activeEntry.value.slice(0, _notifMaxLength);

  containerNotification.appendChild(closeNotification);
  containerNotification.appendChild(notificationMsg);
  divNotification.appendChild(containerNotification);
  document.body.appendChild(divNotification);

  _notifApplyContrastColor(containerNotification);

  let themeObserver = null;
  if (typeof MutationObserver === 'function' && document.documentElement) {
    themeObserver = new MutationObserver(() => {
      _notifApplyContrastColor(containerNotification);
    });
    themeObserver.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ['data-theme']
    });
  }

  const gsapLib = _notifGetGsap();
  const useAnimation = Boolean(gsapLib) && !_notifPrefersReducedMotion();

  if (useAnimation) {
    if (typeof gsapLib.killTweensOf === 'function') {
      gsapLib.killTweensOf(divNotification);
    }
    gsapLib.fromTo(
      divNotification,
      { y: -50, opacity: 0 },
      { y: 0, opacity: 1, duration: 0.5, ease: 'power3.out' }
    );
  }

  let isClosing = false;
  let autoCloseTimer = null;

  const cleanup = () => {
    if (autoCloseTimer !== null) {
      clearTimeout(autoCloseTimer);
      autoCloseTimer = null;
    }
    if (themeObserver) {
      themeObserver.disconnect();
      themeObserver = null;
    }
    closeNotification.removeEventListener('click', onCloseClick);
    if (divNotification.parentNode) {
      divNotification.remove();
    }
    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState({}, '', _notifBuildCleanUrl());
    }
    if (_notifActiveController === controller) {
      _notifActiveController = null;
    }
  };

  function closeAndCleanUrl() {
    if (isClosing) return;
    isClosing = true;

    if (autoCloseTimer !== null) {
      clearTimeout(autoCloseTimer);
      autoCloseTimer = null;
    }

    const currentGsap = _notifGetGsap();
    if (currentGsap && !_notifPrefersReducedMotion()) {
      if (typeof currentGsap.killTweensOf === 'function') {
        currentGsap.killTweensOf(divNotification);
      }
      currentGsap.to(divNotification, {
        y: -30,
        opacity: 0,
        duration: 0.3,
        ease: 'power2.in',
        onComplete: cleanup
      });
    } else {
      cleanup();
    }
  }

  function onCloseClick() {
    closeAndCleanUrl();
  }

  closeNotification.addEventListener('click', onCloseClick);
  autoCloseTimer = setTimeout(closeAndCleanUrl, _notifAutoCloseMs);

  const controller = {
    element: divNotification,
    close: closeAndCleanUrl
  };

  _notifActiveController = controller;
  return controller;
}

function _notifIsScheduledInConfig() {
  if (typeof window === 'undefined') return false;
  const fns = window.jsConfig && window.jsConfig.functions;
  if (!fns || typeof fns !== 'object') return false;
  return Boolean(
    (fns.defer && Object.prototype.hasOwnProperty.call(fns.defer, 'notification')) ||
    (fns.async && Object.prototype.hasOwnProperty.call(fns.async, 'notification'))
  );
}

function _notifAutoBoot() {
  if (typeof window === 'undefined' || typeof document === 'undefined') return;
  if (_notifAutoBootDone || _notifIsScheduledInConfig()) return;
  _notifAutoBootDone = true;
  notification('shadow border2');
}

// Autoejecución garantizada si el proyecto no invoca notification desde jsConfig.functions
if (typeof window !== 'undefined' && typeof document !== 'undefined') {
  window.notification = notification;
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', _notifAutoBoot, { once: true });
  } else {
    queueMicrotask(_notifAutoBoot);
  }
}
