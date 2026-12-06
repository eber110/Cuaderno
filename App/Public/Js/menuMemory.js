/**
 * @module menuMemory
 * @function menuMemory
 * @description Administrador unificado de memoria de navegación con expiración (*TTL* de 1 hora = `3.600.000 ms`)
 *              para el dashboard en escritorio, tablet y móvil. Escucha clics en `.remote-btn` y `.vertical-menu-link`,
 *              guarda el identificador `data-remote` junto con su `timestamp` en `localStorage` bajo la clave
 *              `vertical_menu_active_<ruta>` y limpia automáticamente el estado cuando caduca el TTL.
 *
 * @note Este módulo opera como servicio auxiliar compartido para `verticalMenu`, `bottomNavPhone`, `remoteContent`
 *       y `saveButtonController` a través de `window.__menuMemory`: no requiere añadir atributos propios en la vista
 *       más allá de los `data-remote` existentes en tus botones de menú.
 * @note Conviene mantenerlo cargado en `priority` dentro de `jsConfig.json` para que `bottomNavPhone` y `verticalMenu`
 *       encuentren el estado persistido inmediatamente al arrancar.
 *
 * @example
 * // @title Enlaces y botones capturados automáticamente por menuMemory
 * // @desc Cualquier elemento .remote-btn o .vertical-menu-link con data-remote persiste la pestaña por 1 hora.
 * <aside>
 *   <button type="button" class="vertical-menu-link remote-btn" data-remote="header-remote">Cabecera</button>
 *   <button type="button" class="vertical-menu-link remote-btn" data-remote="statistics-remote">Estadísticas</button>
 * </aside>
 *
 * @example
 * // @title Lectura y escritura programática usando window.__menuMemory
 * // @desc Consulta o fuerza el panel recordado desde scripts del dashboard sin romper el formato con TTL.
 * const lastRemote = window.__menuMemory?.get();
 * if (!lastRemote) {
 *   window.__menuMemory?.set('header-remote');
 * }
 *
 * @example
 * // @title Limpieza explícita al cerrar sesión o reiniciar vista
 * // @desc Importa clearMenuMemory() o llama window.__menuMemory.clear() para resetear al menú por defecto.
 * import { clearMenuMemory } from './menuMemory.js';
 * clearMenuMemory();
 *
 * @css .remote-btn - Botones de navegación remota observados por delegación de clics
 * @css .vertical-menu-link - Enlaces de menú vertical sincronizados en `localStorage` con TTL de 1 hora
 *
 * @attribute data-remote - ID del panel remoto almacenado en `localStorage` junto al `timestamp` actual
 *
 * @method getMenuMemoryKey() - Devuelve la clave de `localStorage` (`vertical_menu_active_${pathname}`)
 * @method getMenuMemory() - Retorna el `remoteId` vigente si han pasado menos de `MENU_MEMORY_TTL`, o `null` si expiró
 * @method setMenuMemory(remoteId) - Guarda `{ remote, timestamp }` en `localStorage` (disponible en `window.__menuMemory.set`)
 * @method clearMenuMemory() - Elimina la memoria persistida para la ruta actual (`window.__menuMemory.clear`)
 *
 * @returns {void}
 */

export const MENU_MEMORY_TTL = 60 * 60 * 1000; // 1 hora en ms

/**
 * Obtiene la clave de almacenamiento base para la ruta actual.
 * @returns {string}
 */
export function getMenuMemoryKey() {
  return `vertical_menu_active_${window.location.pathname}`;
}

/**
 * Obtiene el panel remoto guardado si no ha expirado.
 * 
 * @returns {string|null} ID del panel remoto activo o null si expiró/no existe.
 */
export function getMenuMemory() {
  const baseKey = getMenuMemoryKey();
  const saved = localStorage.getItem(baseKey) || localStorage.getItem(baseKey + "_default");
  if (!saved) return null;

  try {
    const data = JSON.parse(saved);
    if (!data || !data.remote) {
      clearMenuMemory();
      return null;
    }

    const now = Date.now();
    if (typeof data.timestamp === "number" && (now - data.timestamp < MENU_MEMORY_TTL)) {
      return data.remote;
    } else {
      clearMenuMemory();
      return null;
    }
  } catch (_) {
    clearMenuMemory();
    return null;
  }
}

/**
 * Guarda el menú seleccionado en localStorage con timestamp actual.
 * Aplica para desktop, tablet y móvil.
 * 
 * @param {string} remoteId ID del panel remoto (ej: "header-remote", "statistics-remote").
 * @returns {void}
 */
export function setMenuMemory(remoteId) {
  if (!remoteId) return;
  const baseKey = getMenuMemoryKey();
  const payload = JSON.stringify({
    remote: remoteId,
    timestamp: Date.now()
  });

  try {
    localStorage.setItem(baseKey, payload);
    localStorage.setItem(baseKey + "_default", payload);
  } catch (_) {}
}

/**
 * Limpia la memoria del menú en localStorage.
 * @returns {void}
 */
export function clearMenuMemory() {
  const baseKey = getMenuMemoryKey();
  try {
    localStorage.removeItem(baseKey);
    localStorage.removeItem(baseKey + "_default");
  } catch (_) {}
}

// Exponer en window para interoperabilidad en el bundle unificado
if (typeof window !== "undefined") {
  window.__menuMemory = {
    get: getMenuMemory,
    set: setMenuMemory,
    clear: clearMenuMemory,
    key: getMenuMemoryKey,
    TTL: MENU_MEMORY_TTL
  };
}

/**
 * Inicializador del componente menuMemory.
 * Registra listeners de clics para capturar cualquier cambio de menú en Desktop, Tablet y Móvil.
 */
export function menuMemory() {
  // Delegación global: cada clic en un botón remoto o enlace de menú actualiza la memoria con nuevo timestamp
  document.addEventListener("click", (e) => {
    const btn = e.target.closest(".remote-btn, .vertical-menu-link");
    if (!btn) return;

    const remoteId = btn.dataset.remote;
    if (remoteId) {
      setMenuMemory(remoteId);
      // Asegurar que prevalezca { remote, timestamp } incluso si verticalMenu.js escribe después sin timestamp
      setTimeout(() => setMenuMemory(remoteId), 0);
    }
  });

  // Validar al iniciar si la memoria está vencida para limpiarla
  const activeRemote = getMenuMemory();
  if (!activeRemote) {
    clearMenuMemory();
  }
}
