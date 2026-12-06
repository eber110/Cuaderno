/**
 * @module lang
 * @description Sistema de internacionalización (i18n) en el navegador para el framework. Lee de forma perezosa el diccionario JSON inyectado en `<script type="application/json" id="i18n">` por `LangModule::renderJsTranslations()` y expone la función `t()` (también como `window.t`).
 *
 * Permite que tanto los componentes integrados (`confirmDialog`, `dataTable`, `datePicker`, `multiStepForm`, `toast`, etc.) como el código JavaScript propio de la aplicación muestren etiquetas y mensajes en el idioma activo del usuario, con soporte de claves anidadas mediante punto e interpolación de parámetros `:param`.
 *
 * Si la clave no existe en el diccionario o el bloque `#i18n` no está presente en la página, devuelve `defaultText` (si se proporcionó) o la propia clave sin lanzar excepciones.
 *
 * @note El diccionario se parsea una sola vez por carga de página y queda cacheado en memoria (`cachedDictionary`); asegúrate de que `<script id="i18n">` exista en el layout antes de ejecutar componentes que llamen a `t()`.
 * @note Si una clave empieza por `'js.'` (por ejemplo `'js.copy'`), `t()` elimina automáticamente el prefijo `'js.'` antes de buscar en `messages`, unificando las claves planas y las con prefijo.
 * @note Al interpolar múltiples parámetros, las claves se ordenan de mayor a menor longitud para evitar colisiones entre prefijos (ej. `:user_id` no se rompe por `:user`).
 *
 * @param {string} key - Clave de traducción plana o anidada con notación de puntos (ej. `'copy'`, `'js.cancel'` o `'validation.min_length'`).
 * @param {Record<string, string|number>} [params={}] - Objeto con variables dinámicas a interpolar en los marcadores `:nombre` del texto traducido (ej. `{ count: 4, max: 10 }`).
 * @param {string|null} [defaultText=null] - Texto de respaldo que se retorna cuando la clave no existe en el diccionario `#i18n` o el JSON es inválido.
 *
 * @attribute id="i18n" - (Opcional) Atributo en `<script type="application/json" id="i18n">` que contiene `{ locale, fallback, messages }` generado por PHP (`LangModule::renderJsTranslations()`).
 *
 * @method t(key, params, defaultText) - Traduce una clave del diccionario activo, interpola `:param` y retorna la cadena final o `defaultText`. Disponible también en `window.t`.
 *
 * @example
 * <!-- Inyección del diccionario JSON en el layout PHP -->
 * <!-- @desc Estructura JSON generada por LangModule::renderJsTranslations() en el HTML para alimentar a window.t(). -->
 * <script type="application/json" id="i18n">
 *   {
 *     "locale": "es",
 *     "fallback": "en",
 *     "messages": {
 *       "copy": "Copiar",
 *       "files_many": ":count archivos seleccionados (máx. :max)",
 *       "validation": {
 *         "required": "El campo :field es obligatorio."
 *       }
 *     }
 *   }
 * </script>
 *
 * @example
 * // Traducción simple, claves anidadas y respaldo (fallback)
 * // @desc Traduce botones de interfaz, resuelve rutas con punto y define un texto seguro cuando la clave no está cargada.
 * const btnText = t('js.copy', {}, 'Copiar');
 * const errText = t('validation.required', { field: 'Correo' }, 'Campo obligatorio');
 * const custom = t('modulo.no_existente', {}, 'Valor por defecto');
 *
 * @example
 * // Interpolación de parámetros con prefijos similares y uso en componentes
 * // @desc Usa marcadores :param para contadores dinámicos en vistas AJAX o plantillas creadas desde JS.
 * const statusLabel = t('files_many', { count: 3, max: 10 }, '3 archivos seleccionados');
 * document.getElementById('uploadSummary').textContent = statusLabel;
 *
 * @returns {string} Cadena traducida e interpolada lista para insertar en el DOM.
 */

let cachedDictionary = null;

/**
 * Carga y parsea de forma perezosa el diccionario JSON desde el DOM.
 *
 * @returns {{ locale: string, fallback: string, messages: Record<string, any> }}
 */
function loadI18nDictionary() {
  if (cachedDictionary !== null) {
    return cachedDictionary;
  }

  const fallbackState = {
    locale: document.documentElement?.lang || 'es',
    fallback: 'es',
    messages: {}
  };

  const scriptEl = document.getElementById('i18n');
  if (!scriptEl || !scriptEl.textContent) {
    cachedDictionary = fallbackState;
    return cachedDictionary;
  }

  try {
    const parsed = JSON.parse(scriptEl.textContent);
    if (parsed && typeof parsed === 'object') {
      cachedDictionary = {
        locale: parsed.locale || fallbackState.locale,
        fallback: parsed.fallback || fallbackState.fallback,
        messages: parsed.messages && typeof parsed.messages === 'object' ? parsed.messages : {}
      };
      return cachedDictionary;
    }
  } catch (err) {
    console.warn('i18n: No se pudo parsear el bloque JSON #i18n', err);
  }

  cachedDictionary = fallbackState;
  return cachedDictionary;
}

/**
 * Traduce una clave del diccionario JS e interpola parámetros ':param'.
 *
 * Si la clave comienza con 'js.', se omite el prefijo automáticamente para buscar en messages.
 *
 * @function t
 * @description Obtiene un texto traducido en el cliente con soporte de interpolación y fallback.
 * @param {string} key - Clave de traducción (ej: 'copy' o 'js.copy')
 * @param {Record<string, string|number>} [params={}] - Parámetros a interpolar (ej: { count: 3 })
 * @param {string|null} [defaultText=null] - Texto de respaldo si la clave no existe
 * @returns {string} Texto traducido e interpolado
 *
 * @example
 * t('copy'); // "Copiar" o "Copy"
 * t('files_many', { count: 5 }, '5 archivos');
 */
export function t(key, params = {}, defaultText = null) {
  if (!key || typeof key !== 'string') {
    return defaultText ?? '';
  }

  const dict = loadI18nDictionary();
  const cleanKey = key.startsWith('js.') ? key.slice(3) : key;

  let value = dict.messages[cleanKey];

  if (value === undefined && cleanKey.includes('.')) {
    const parts = cleanKey.split('.');
    let cursor = dict.messages;
    for (const part of parts) {
      if (cursor && typeof cursor === 'object' && part in cursor) {
        cursor = cursor[part];
      } else {
        cursor = undefined;
        break;
      }
    }
    value = cursor;
  }

  let text = typeof value === 'string' || typeof value === 'number'
    ? String(value)
    : (defaultText !== null ? String(defaultText) : key);

  if (params && typeof params === 'object' && text.includes(':')) {
    const sortedKeys = Object.keys(params).sort((a, b) => b.length - a.length);
    for (const k of sortedKeys) {
      const token = ':' + k.replace(/^:/, '');
      text = text.split(token).join(String(params[k]));
    }
  }

  return text;
}

// Exponer globalmente en window para componentes o scripts inline
if (typeof window !== 'undefined' && typeof window.t !== 'function') {
  window.t = t;
}
