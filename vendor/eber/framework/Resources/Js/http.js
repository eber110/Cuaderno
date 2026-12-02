/**
 * Cliente HTTP vanilla basado en Fetch API con inyección automática de token CSRF,
 * soporte nativo para JSON/FormData, timeout con AbortController y parseo estructurado
 * de errores HTTP (401, 419, 422, etc.).
 *
 * @module http
 * @description Wrapper `fetch` autocontenido para peticiones AJAX/API con CSRF, timeout y errores estructurados.
 *
 * @example
 * // JavaScript - Petición directa con httpRequest()
 * const data = await httpRequest('/api/usuarios', {
 *   method: 'POST',
 *   body: { nombre: 'Ana', email: 'ana@ejemplo.com' }
 * });
 *
 * @example
 * // JavaScript - Cliente reutilizable con httpClient()
 * const api = httpClient({ baseURL: '/api', timeout: 10000 });
 * const perfil = await api.get('/perfil');
 * await api.post('/avatar', new FormData(document.querySelector('form')));
 *
 * @returns {Promise<any>}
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
