/**
 * @module aaSvgStore
 * @description Gestor asíncrono del núcleo que carga iconos SVG desde `/App/Rsc/Ico/`, los cachea en memoria compartida mediante `Map` y devuelve el marcado `<svg>` saneado listo para insertar en el DOM.
 *
 * Evita solicitudes de red duplicadas cuando varios componentes (toasts, notificaciones, botones de copiar o bloques de código) solicitan el mismo icono simultáneamente, ya que almacena la promesa en curso y elimina la entrada automáticamente si el archivo no existe o es inválido.
 *
 * El elemento `<svg>` generado usa `fill="currentColor"` y tamaño `1em`, por lo que hereda automáticamente el color de texto (`color`) y escala con la tipografía o utilidades JIT de la vista (`.color2`, `.x25`, `.text-danger`, etc.) sin requerir `!important`.
 *
 * @note Solo acepta nombres seguros con caracteres alfanuméricos, `_`, `-` y subcarpetas `/`; rechaza rutas absolutas o secuencias `..` para prevenir *path traversal*.
 * @note Extrae el `viewBox` raíz y el primer `<path d="...">` del archivo `.svg`. Si el archivo no existe, falla la red o no tiene `<svg>` válido, retorna un icono circular de error (`.svg-error-icon`) para no romper el layout.
 * @note Si tu vista usa iconos SVG complejos con múltiples `<path>`, `<circle>` o gradientes, renderízalos directamente en PHP con el helper global `svg('nombre', 'clases')` de `Base/Helpers/Svg.php`.
 *
 * @param {string} name_icon - Nombre del archivo SVG ubicado en `/App/Rsc/Ico/` sin extensión `.svg` (acepta subcarpetas relativas como `'ui/heart-fill'`).
 * @param {string} [classNames=''] - Lista de clases CSS separadas por espacios que se añaden junto a `.svg-style` en el elemento `<svg>` resultante (solo tokens seguros `[a-zA-Z0-9_-]`). Úsalo para aplicar utilidades JIT de color y tamaño.
 * @param {string} [transform=''] - Valor opcional para el atributo SVG `transform` aplicado directamente sobre el primer `<path>` (ej. `'rotate(90 12 12)'` o `'scale(-1, 1)'`), útil para reutilizar flechas en varias direcciones.
 *
 * @css .svg-style - Clase base aplicada automáticamente a cada `<svg>` cargado correctamente. Úsala como selector en CSS para ajustar alineación o transiciones globales de iconos dinámicos.
 * @css .svg-error-icon - Clase aplicada al `<svg>` rojo de respaldo cuando el icono solicitado no existe o falla al descargarse. Útil para ocultarlo o estilizar estados de fallback en desarrollo.
 *
 * @method svg(name_icon, classNames, transform) - Función asíncrona exportada (disponible globalmente en el bundle) que retorna `Promise<string>` con el HTML del `<svg>` listo para asignar a `innerHTML` o `insertAdjacentHTML`.
 *
 * @example
 * <!-- Contenedor destino en la vista para icono dinámico -->
 * <!-- @desc Prepara un nodo HTML donde JavaScript inyectará un icono SVG heredando el color y tamaño de las utilidades JIT. -->
 * <button type="button" id="likeBtn" class="flex-row center-center gap8 p10 br8 back2">
 *   <span id="iconSlot" class="color2 x20" aria-hidden="true"></span>
 *   <span>Me gusta</span>
 * </button>
 *
 * @example
 * // Renderizado y transformación de iconos con svg()
 * // @desc Carga el icono desde /App/Rsc/Ico/, aplica clases JIT y rota una flecha reutilizando el mismo archivo SVG.
 * const heartHtml = await svg('heart-fill', 'color2 x24');
 * document.getElementById('iconSlot').innerHTML = heartHtml;
 *
 * const arrowDownHtml = await svg('arrow-up', 'text-muted x18', 'rotate(180 12 12)');
 * document.querySelector('.dropdown-arrow').innerHTML = arrowDownHtml;
 *
 * @example
 * // Carga paralela en múltiples componentes aprovechando la caché en memoria
 * // @desc Aunque varios botones soliciten el mismo icono a la vez, aaSvgStore realiza una única petición HTTP fetch.
 * const slots = document.querySelectorAll('[data-icon-name]');
 * await Promise.all(Array.from(slots).map(async (el) => {
 *   const iconName = el.getAttribute('data-icon-name');
 *   el.innerHTML = await svg(iconName, el.dataset.iconClass || 'x18');
 * }));
 *
 * @returns {Promise<string>} HTML del elemento `<svg>` generado o del icono de error de respaldo.
 */

const svgCache = new Map();

function escapeSvgAttr(val) {
  return String(val ?? '')
    .replace(/&/g, '&amp;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
}

function sanitizeSvgClasses(classNames) {
  return String(classNames ?? '')
    .split(/\s+/)
    .filter(c => /^[a-zA-Z0-9_-]+$/.test(c))
    .join(' ');
}

function isSafeIconName(name) {
  if (typeof name !== 'string' || name.length === 0 || name.length > 120) {
    return false;
  }
  if (name.includes('..') || name.startsWith('/') || name.includes('\\')) {
    return false;
  }
  return /^[a-zA-Z0-9_/-]+$/.test(name);
}

/**
 * Construye el HTML de icono de error SVG de respaldo.
 *
 * @param {string} classNames Clases CSS adicionales
 * @returns {string} HTML del SVG de error
 */
function buildErrorSvg(classNames = '') {
  const safeClasses = sanitizeSvgClasses(classNames);
  return `
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="svg-error-icon ${safeClasses}" style="width: 1em;height: 1em;vertical-align: middle;display: inline-block;flex-shrink: 0;">
      <circle cx="12" cy="12" r="10" stroke="red" stroke-width="2" fill="none"></circle>
      <line x1="15" y1="9" x2="9" y2="15" stroke="red" stroke-width="2"></line>
      <line x1="9" y1="9" x2="15" y2="15" stroke="red" stroke-width="2"></line>
    </svg>
  `;
}

/**
 * Obtiene y cachea en memoria los metadatos de un archivo SVG (`viewBox` y `pathData`).
 *
 * @param {string} name_icon Nombre del icono sin extensión
 * @returns {Promise<{viewBox: string, pathData: string}|null>}
 */
async function loadSvgData(name_icon) {
  if (!isSafeIconName(name_icon)) {
    return null;
  }
  if (svgCache.has(name_icon)) {
    return svgCache.get(name_icon);
  }

  const ROUTE_ICON_BASE = '/App/Rsc/Ico/';
  const route_svg = `${ROUTE_ICON_BASE}${name_icon}.svg`;

  const loadPromise = (async () => {
    const response = await fetch(route_svg);
    if (!response.ok) {
      console.warn(`SVG '${name_icon}' no encontrado o error al cargar en: ${route_svg}`);
      return null;
    }

    const content_svg = await response.text();
    const parser = new DOMParser();
    const doc = parser.parseFromString(content_svg, 'image/svg+xml');
    const svgElement = doc.querySelector('svg');

    if (!svgElement) {
      console.error(`Contenido SVG inválido para '${name_icon}': no se encontró el elemento <svg> raíz.`);
      return null;
    }

    const viewBox = svgElement.getAttribute('viewBox') || '0 0 24 24';
    const pathElement = svgElement.querySelector('path');
    let pathData = '';

    if (pathElement && pathElement.hasAttribute('d')) {
      pathData = pathElement.getAttribute('d');
    } else {
      console.warn(`No se encontró el atributo 'd' en el primer path del SVG '${name_icon}'.`);
    }

    return { viewBox, pathData };
  })();

  svgCache.set(name_icon, loadPromise);

  try {
    const result = await loadPromise;
    if (!result) {
      svgCache.delete(name_icon);
    }
    return result;
  } catch (error) {
    svgCache.delete(name_icon);
    throw error;
  }
}

/**
 * Carga el contenido de un archivo SVG (con caché en memoria), extrae su viewBox y el primer path,
 * y devuelve un nuevo elemento SVG con personalizaciones.
 * Asume que los archivos SVG están en '/App/Rsc/Ico/' y tienen la extensión '.svg'.
 *
 * @param {string} name_icon El nombre del archivo SVG (sin extensión).
 * @param {string} [classNames=''] Clases personalizadas a añadir al SVG.
 * @param {string} [transform=''] Valor para el atributo 'transform' del primer path del SVG.
 * @returns {Promise<string>} HTML del SVG como string, o un SVG de icono de error si falla.
 */
export async function svg(name_icon, classNames = '', transform = '') {
  try {
    const data = await loadSvgData(name_icon);
    if (!data) {
      return buildErrorSvg(classNames);
    }

    const safeClasses = sanitizeSvgClasses(classNames);
    const safeViewBox = escapeSvgAttr(data.viewBox);
    const safePath = escapeSvgAttr(data.pathData);
    const safeTransform = transform ? escapeSvgAttr(transform) : '';

    return `
      <svg xmlns="http://www.w3.org/2000/svg"
           viewBox="${safeViewBox}" fill="currentColor" class="svg-style ${safeClasses}" style="width: 1em;height: 1em;vertical-align: middle;display: inline-block;flex-shrink: 0;">
        <path ${safeTransform ? `transform="${safeTransform}"` : ''} d="${safePath}" />
      </svg>`;
  } catch (error) {
    console.error(`Error procesando SVG '${name_icon}':`, error);
    return buildErrorSvg(classNames);
  }
}
