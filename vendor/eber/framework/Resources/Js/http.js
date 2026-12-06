/**
 * @module http
 * @description Cliente HTTP vanilla del núcleo basado en `fetch` con inyección automática del token CSRF (`<meta name="csrf-token">`), serialización inteligente JSON / `FormData`, manejo de timeout mediante `AbortController` y normalización de errores HTTP estructurados (`HttpError`).
 *
 * Expone globalmente `window.httpRequest` y `window.httpClient` para que tanto módulos del framework (`autoSubmitForm`, `multiStepForm`) como scripts propios de la aplicación realicen peticiones AJAX/API consistentes sin repetir cabeceras ni lógica de errores.
 *
 * Si la respuesta no es `2xx`, lanza un `Error` enriquecido (`err.name === 'HttpError'`) con `status`, `code` (`UNAUTHORIZED`, `CSRF_MISMATCH`, `VALIDATION_ERROR`, `FORBIDDEN`, `NOT_FOUND`, `TIMEOUT`, `SERVER_ERROR`), `errors` (errores de validación por campo) y `data`.
 *
 * @note En métodos mutadores (`POST`, `PUT`, `PATCH`, `DELETE`), lee automáticamente `<meta name="csrf-token">` y envía la cabecera `X-CSRF-TOKEN` salvo que ya esté definida o pases `options.csrfToken`.
 * @note Si `options.body` es un objeto plano, lo serializa con `JSON.stringify` y añade `Content-Type: application/json; charset=UTF-8`. Si envías `FormData`, `Blob`, `URLSearchParams`, `ArrayBuffer` o `string`, lo envía intacto sin forzar `Content-Type` (fundamental para subir archivos con *boundary* multipart automático).
 * @note El timeout por defecto es de `15000` ms; al expirar aborta la petición y lanza un `HttpError` con `status: 408` y `code: 'TIMEOUT'`. Si el usuario aborta vía `options.signal` externo, lanza `AbortError` con `status: 0` y `code: 'ABORTED'`.
 *
 * @param {string} url - Ruta relativa o URL absoluta de destino (ej. `'/api/usuarios'` o `'perfil'`).
 * @param {Object} [options={}] - Opciones de configuración de la petición HTTP.
 * @param {string} [options.method='GET'] - Verbo HTTP (`'GET'`, `'POST'`, `'PUT'`, `'PATCH'`, `'DELETE'`). En `GET`/`HEAD` cualquier `body` se omite automáticamente.
 * @param {Object|FormData|string|Blob|URLSearchParams|null} [options.body] - Carga útil de la petición. Objetos planos se serializan como JSON; `FormData` y binarios pasan sin modificar.
 * @param {Object|Headers} [options.headers] - Cabeceras adicionales. Por defecto incluye `Accept: application/json, text/plain` (con fallback general) y `X-Requested-With: XMLHttpRequest`.
 * @param {Record<string, any>|null} [options.params=null] - Mapa de parámetros query string que se anexan automáticamente a la URL (omitiendo valores `null` o `undefined`).
 * @param {number} [options.timeout=15000] - Tiempo máximo de espera en milisegundos. Usa `0` para desactivar el timeout automático en subidas largas.
 * @param {string} [options.baseURL=''] - Prefijo base para rutas relativas cuando usas `httpRequest` o una instancia `httpClient`.
 * @param {string} [options.credentials='same-origin'] - Política de cookies de `fetch` (`'same-origin'`, `'include'`, `'omit'`).
 * @param {string} [options.csrfToken] - Token CSRF manual que sobrescribe el valor leído desde `<meta name="csrf-token">`.
 * @param {boolean} [options.rawResponse=false] - Si es `true`, devuelve el objeto `Response` nativo de `fetch` sin leer ni parsear el cuerpo (útil para descargar blobs o streams).
 * @param {AbortSignal|null} [options.signal=null] - Señal externa de `AbortController` para cancelar peticiones anteriores (ej. búsqueda incremental o autoguardado).
 *
 * @method httpRequest(url, options) - Ejecuta una petición HTTP única y devuelve `Promise<any>` con el JSON/texto parseado (o `null` en respuestas `204 No Content`).
 * @method httpClient(defaults) - Crea una instancia reutilizable preconfigurada con `.request(url, opts)`, `.get(url, opts)`, `.post(url, body, opts)`, `.put(url, body, opts)`, `.patch(url, body, opts)` y `.delete(url, opts)`.
 *
 * @example
 * // Petición POST con JSON y manejo de errores estructurados (422 / 419 / 408)
 * // @desc Envía datos JSON con CSRF automático y captura errores de validación por campo desde err.errors.
 * try {
 *   const res = await httpRequest('/api/clientes', {
 *     method: 'POST',
 *     body: { nombre: 'Lucía Pérez', email: 'lucia@empresa.com' },
 *     timeout: 8000
 *   });
 *   console.log('Creado:', res);
 * } catch (err) {
 *   if (err.code === 'VALIDATION_ERROR') {
 *     console.warn('Errores por campo (422):', err.errors);
 *   } else if (err.code === 'CSRF_MISMATCH') {
 *     location.reload();
 *   } else if (err.code === 'TIMEOUT') {
 *     alert('El servidor tardó demasiado en responder.');
 *   }
 * }
 *
 * @example
 * // Cliente reutilizable con baseURL, query params y subida FormData
 * // @desc Configura una instancia de API compartida para consultar listados paginados y subir archivos sin establecer Content-Type manual.
 * const api = httpClient({
 *   baseURL: '/api/v1',
 *   timeout: 12000,
 *   headers: { 'X-App-Client': 'web-admin' }
 * });
 *
 * const listado = await api.get('/productos', { params: { page: 2, categoria: 'laptops' } });
 * const formData = new FormData(document.querySelector('#formProducto'));
 * await api.post('/productos/imagen', formData, { timeout: 0 });
 *
 * @example
 * // Cancelación de peticiones concurrentes con AbortController y descarga binaria
 * // @desc Usa options.signal para cancelar búsquedas obsoletas y rawResponse: true para descargar un PDF como Blob.
 * let currentCtrl = null;
 * async function buscarRapido(q) {
 *   if (currentCtrl) currentCtrl.abort();
 *   currentCtrl = new AbortController();
 *   return httpRequest('/api/buscar', { params: { q }, signal: currentCtrl.signal });
 * }
 *
 * const pdfRes = await httpRequest('/reportes/factura.pdf', { rawResponse: true });
 * const blob = await pdfRes.blob();
 *
 * @returns {Promise<any>} Datos JSON o texto plano parseados, `null` en HTTP `204`, o `Response` si `rawResponse: true`.
 */

/**
 * Obtiene el token CSRF desde `<meta name="csrf-token">` en el documento actual.
 *
 * @returns {string} Token CSRF o cadena vacía si no existe.
 */
function readCsrfTokenFromMeta() {
  if (typeof document === 'undefined') {
    return '';
  }
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta ? String(meta.getAttribute('content') || '').trim() : '';
}

/**
 * Construye la URL final combinando baseURL y query params opcionales.
 *
 * @param {string} url Ruta o URL destino.
 * @param {string} baseURL Prefijo base opcional.
 * @param {Record<string, any>|null} params Parámetros de consulta.
 * @returns {string}
 */
function buildRequestUrl(url, baseURL = '', params = null) {
  let finalUrl = String(url || '');
  if (baseURL && !/^https?:\/\//i.test(finalUrl)) {
    finalUrl = String(baseURL).replace(/\/+$/, '') + '/' + finalUrl.replace(/^\/+/, '');
  }

  if (params && typeof params === 'object') {
    const search = new URLSearchParams();
    Object.keys(params).forEach((key) => {
      const value = params[key];
      if (value !== undefined && value !== null) {
        search.append(key, String(value));
      }
    });
    const qs = search.toString();
    if (qs) {
      finalUrl += (finalUrl.includes('?') ? '&' : '?') + qs;
    }
  }

  return finalUrl;
}

/**
 * Determina si el cuerpo debe enviarse directamente sin serializar como JSON.
 *
 * @param {any} body Cuerpo de la petición.
 * @returns {boolean}
 */
function isPassthroughBody(body) {
  if (body === null || body === undefined || typeof body === 'string') {
    return true;
  }
  if (typeof FormData !== 'undefined' && body instanceof FormData) return true;
  if (typeof Blob !== 'undefined' && body instanceof Blob) return true;
  if (typeof URLSearchParams !== 'undefined' && body instanceof URLSearchParams) return true;
  if (typeof ArrayBuffer !== 'undefined' && body instanceof ArrayBuffer) return true;
  return false;
}

/**
 * Construye un objeto Error enriquecido con metadatos HTTP estructurados (401, 419, 422, etc.).
 *
 * @param {number} status Código HTTP de respuesta.
 * @param {any} payload Cuerpo parseado de la respuesta.
 * @param {Response|null} response Objeto Response original.
 * @returns {Error}
 */
function createStructuredHttpError(status, payload, response) {
  const dataObj = payload && typeof payload === 'object' ? payload : {};
  let code = 'HTTP_ERROR';
  let defaultMsg = `Error HTTP ${status}`;

  if (status === 401) {
    code = 'UNAUTHORIZED';
    defaultMsg = 'No autorizado. Inicia sesión nuevamente.';
  } else if (status === 419) {
    code = 'CSRF_MISMATCH';
    defaultMsg = 'La sesión o token CSRF expiró. Recarga la página.';
  } else if (status === 422) {
    code = 'VALIDATION_ERROR';
    defaultMsg = 'Los datos enviados contienen errores de validación.';
  } else if (status === 403) {
    code = 'FORBIDDEN';
    defaultMsg = 'No tienes permisos para realizar esta acción.';
  } else if (status === 404) {
    code = 'NOT_FOUND';
    defaultMsg = 'Recurso no encontrado.';
  } else if (status === 408) {
    code = 'TIMEOUT';
    defaultMsg = 'La solicitud excedió el tiempo máximo de espera.';
  } else if (status >= 500) {
    code = 'SERVER_ERROR';
    defaultMsg = 'Error interno del servidor.';
  }

  const message = typeof dataObj.message === 'string' && dataObj.message.trim() !== ''
    ? dataObj.message.trim()
    : (typeof dataObj.error === 'string' && dataObj.error.trim() !== '' ? dataObj.error.trim() : defaultMsg);

  const err = new Error(message);
  err.name = 'HttpError';
  err.status = status;
  err.code = code;
  err.errors = (dataObj.errors && typeof dataObj.errors === 'object') ? dataObj.errors : {};
  err.data = payload;
  err.response = response;
  return err;
}

/**
 * Ejecuta una petición HTTP con `fetch`, inyectando `X-CSRF-TOKEN`,
 * serialización automática JSON/FormData, timeout con `AbortController`
 * y parseo estructurado de errores 401/419/422.
 *
 * @function httpRequest
 * @param {string} url URL o ruta relativa de destino.
 * @param {Object} [options={}] Opciones de la petición (`method`, `body`, `headers`, `params`, `timeout`, `baseURL`, `rawResponse`, `signal`).
 * @returns {Promise<any>} Datos JSON/texto parseados o `Response` si `rawResponse: true`.
 */
export async function httpRequest(url, options = {}) {
  const method = String(options.method || 'GET').toUpperCase();
  const timeoutMs = Number.isFinite(Number(options.timeout)) ? Math.max(0, Number(options.timeout)) : 15000;
  const fullUrl = buildRequestUrl(url, options.baseURL || '', options.params || null);

  const headers = new Headers(options.headers || {});
  if (!headers.has('Accept')) {
    headers.set('Accept', 'application/json, text/plain, */*');
  }
  if (!headers.has('X-Requested-With')) {
    headers.set('X-Requested-With', 'XMLHttpRequest');
  }

  // Inyectar CSRF token en métodos mutadores si está disponible en <meta name="csrf-token">
  if (!['GET', 'HEAD', 'OPTIONS'].includes(method) && !headers.has('X-CSRF-TOKEN')) {
    const csrfToken = options.csrfToken !== undefined ? String(options.csrfToken) : readCsrfTokenFromMeta();
    if (csrfToken) {
      headers.set('X-CSRF-TOKEN', csrfToken);
    }
  }

  let bodyToSend = options.body;
  if (bodyToSend !== undefined && bodyToSend !== null && !['GET', 'HEAD'].includes(method)) {
    if (!isPassthroughBody(bodyToSend)) {
      bodyToSend = JSON.stringify(bodyToSend);
      if (!headers.has('Content-Type')) {
        headers.set('Content-Type', 'application/json; charset=UTF-8');
      }
    }
  } else if (['GET', 'HEAD'].includes(method)) {
    bodyToSend = undefined;
  }

  const controller = new AbortController();
  const externalSignal = options.signal || null;
  let timedOut = false;

  const abortFromExternal = () => controller.abort();
  if (externalSignal) {
    if (externalSignal.aborted) {
      controller.abort();
    } else {
      externalSignal.addEventListener('abort', abortFromExternal, { once: true });
    }
  }

  const timerId = timeoutMs > 0
    ? setTimeout(() => {
        timedOut = true;
        controller.abort();
      }, timeoutMs)
    : null;

  try {
    const fetchInit = {
      method,
      headers,
      credentials: options.credentials || 'same-origin',
      signal: controller.signal,
    };

    if (bodyToSend !== undefined) {
      fetchInit.body = bodyToSend;
    }

    const response = await fetch(fullUrl, fetchInit);
    if (options.rawResponse === true) {
      if (!response.ok) {
        throw createStructuredHttpError(response.status, null, response);
      }
      return response;
    }

    const contentType = String(response.headers.get('content-type') || '').toLowerCase();
    let payload = null;

    if (response.status !== 204) {
      const rawText = await response.text();
      if (rawText !== '') {
        if (contentType.includes('application/json') || /^[\s]*[\{\[]/.test(rawText)) {
          try {
            payload = JSON.parse(rawText);
          } catch (_) {
            payload = rawText;
          }
        } else {
          payload = rawText;
        }
      }
    }

    if (!response.ok) {
      throw createStructuredHttpError(response.status, payload, response);
    }

    return payload;
  } catch (error) {
    if (error && error.name === 'AbortError') {
      if (timedOut) {
        throw createStructuredHttpError(408, { message: 'La solicitud excedió el tiempo de espera.' }, null);
      }
      const abortedErr = new Error('Solicitud cancelada.');
      abortedErr.name = 'AbortError';
      abortedErr.status = 0;
      abortedErr.code = 'ABORTED';
      throw abortedErr;
    }
    throw error;
  } finally {
    if (timerId !== null) {
      clearTimeout(timerId);
    }
    if (externalSignal) {
      externalSignal.removeEventListener('abort', abortFromExternal);
    }
  }
}

/**
 * Crea una instancia de cliente HTTP preconfigurada con métodos `.get()`, `.post()`, `.put()`, `.patch()` y `.delete()`.
 *
 * @function httpClient
 * @param {Object} [defaults={}] Configuración por defecto (`baseURL`, `headers`, `timeout`, `credentials`).
 * @returns {{ request: Function, get: Function, post: Function, put: Function, patch: Function, delete: Function }}
 */
export function httpClient(defaults = {}) {
  const mergeOptions = (opts = {}) => {
    const mergedHeaders = new Headers(defaults.headers || {});
    if (opts.headers) {
      const extra = new Headers(opts.headers);
      extra.forEach((val, key) => mergedHeaders.set(key, val));
    }
    return Object.assign({}, defaults, opts, { headers: mergedHeaders });
  };

  return {
    request: (url, opts = {}) => httpRequest(url, mergeOptions(opts)),
    get: (url, opts = {}) => httpRequest(url, mergeOptions(Object.assign({}, opts, { method: 'GET' }))),
    post: (url, body = null, opts = {}) => httpRequest(url, mergeOptions(Object.assign({}, opts, { method: 'POST', body }))),
    put: (url, body = null, opts = {}) => httpRequest(url, mergeOptions(Object.assign({}, opts, { method: 'PUT', body }))),
    patch: (url, body = null, opts = {}) => httpRequest(url, mergeOptions(Object.assign({}, opts, { method: 'PATCH', body }))),
    delete: (url, opts = {}) => httpRequest(url, mergeOptions(Object.assign({}, opts, { method: 'DELETE' }))),
  };
}

if (typeof window !== 'undefined') {
  window.httpRequest = httpRequest;
  window.httpClient = httpClient;
}
