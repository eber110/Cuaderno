/**
 * loader.js
 * Cargador unificado de funciones JS (fallback externo cuando JS_INLINE_LOADER=false).
 * Lee la configuración desde window.jsConfig (incrustado por PHP)
 * y ejecuta las funciones registradas en `async` y `defer`.
 */
import * as functionModule from "/App/Public/Min/Js/js.min.js";

/**
 * Ejecuta las funciones configuradas para un grupo (`async` o `defer`).
 *
 * @param {Object} config Configuración de funciones.
 */
async function executeFunctions(config) {
  if (!config || typeof config !== "object") {
    return;
  }

  for (const functionName in config) {
    if (!Object.prototype.hasOwnProperty.call(config, functionName)) continue;
    const args = Array.isArray(config[functionName]) ? config[functionName] : [];

    if (typeof functionModule[functionName] === "function") {
      try {
        await functionModule[functionName](...args);
      } catch (error) {
        console.error(`Error ejecutando "${functionName}":`, error);
      }
    } else {
      console.warn(`ADVERTENCIA: La función "${functionName}" no existe en el módulo.`);
    }
  }
}

/**
 * Inicializa el loader ejecutando los bloques `async` y `defer` declarados en `window.jsConfig`.
 */
async function initLoader() {
  if (!window.jsConfig) {
    console.error("Error: window.jsConfig no está definido. Verifica que inlineJsConfig() se ejecute antes de este script.");
    return;
  }

  const functions = window.jsConfig.functions || {};
  const tasks = [];

  if (functions.async && Object.keys(functions.async).length > 0) {
    tasks.push(executeFunctions(functions.async));
  }
  if (functions.defer && Object.keys(functions.defer).length > 0) {
    tasks.push(executeFunctions(functions.defer));
  }

  if (tasks.length > 0) {
    await Promise.all(tasks);
  }

  // Remover la clase de carga una vez finalizada la inicialización de todos los módulos (Anti-FOUC)
  document.documentElement.classList.remove("js-loading");
}

// Ejecutar el loader
initLoader();
