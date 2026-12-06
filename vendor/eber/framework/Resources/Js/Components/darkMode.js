/**
 * @function initDarkMode
 * @scope hybrid
 * @description Gestor del tema claro/oscuro para el framework (exportado también como `darkMode`). Aplica o remueve `data-theme="dark"` en el elemento raíz `<html>`, persiste la elección en `localStorage` de forma segura (tolerante a modo privado o iframes restringidos) y sincroniza automáticamente todos los botones `.dark-mode-toggle` de la página.
 *
 * Si el usuario aún no guardó preferencia, evalúa `window.fmeDefaultTheme` (`'dark'`, `'light'` o `'system'`) y la media query del sistema `prefers-color-scheme: dark` (cuando `autoDetect` está activo), reaccionando en vivo si el sistema operativo cambia de tema.
 *
 * La visibilidad de los iconos `.dm-icon-light` y `.dm-icon-dark` se controla mediante reglas `:where()` en `Resources/Css/moduleJsStyle.css` y la clase `.hidden` (sin inyectar `style.display` inline), permitiendo usar `display: flex` o `inline-flex` en la vista.
 *
 * @note Re-invocar `initDarkMode()` destruye automáticamente el controlador previo para evitar fugas de listeners en `document` y `matchMedia`.
 * @note Re-sincroniza los iconos automáticamente cuando se inyecta HTML dinámico mediante los eventos `contentUpdated` y `remoteContentUpdated`.
 * @note Si defines `forceTheme` (`"dark"` o `"light"`), ignora `localStorage` y la preferencia del sistema al iniciar.
 *
 * @param {Object} [config={}] - Opciones de configuración para el gestor de tema.
 * @param {string} [config.storageKey='fme-theme'] - Clave utilizada en `localStorage` para recordar la preferencia del usuario. Úsala para aislar temas entre distintas aplicaciones bajo el mismo dominio.
 * @param {string} [config.toggleSelector='.dark-mode-toggle'] - Selector CSS delegado para detectar clics en botones o switches que alternan el tema.
 * @param {boolean} [config.autoDetect=true] - Si es `true` y no hay preferencia guardada ni `fmeDefaultTheme` fijo, detecta `prefers-color-scheme: dark` del sistema y escucha cambios en tiempo real.
 * @param {string} [config.forceTheme] - Tema fijo opcional (`"dark"` o `"light"`) que prevalece sobre `localStorage` y el sistema operativo en el arranque.
 *
 * @attribute data-theme="dark" - (Automático, aplicado en `<html>`) Presente en `document.documentElement` cuando el modo oscuro está activo; se elimina en modo claro para activar las variables CSS de `:root`.
 *
 * @css .dark-mode-toggle - Selector por defecto en `<button>` o elementos interactivos que alternan el tema al hacer clic.
 * @css .dm-icon-light - Elemento/icono mostrado únicamente en modo claro (oculta con `.hidden` y CSS `:where(html[data-theme="dark"]) :where(.dm-icon-light)` cuando está en oscuro).
 * @css .dm-icon-dark - Elemento/icono mostrado únicamente en modo oscuro (visible cuando `html[data-theme="dark"]` está activo).
 *
 * @method initDarkMode(config) - Inicializa el gestor de tema y devuelve el controlador `{ toggle, setTheme, getTheme, destroy }`.
 * @method controller.toggle() - Alterna entre `'dark'` y `'light'`, guarda en `localStorage` y actualiza todos los botones toggle.
 * @method controller.setTheme(theme) - Establece `'dark'` o `'light'` explícitamente, persiste la preferencia y sincroniza iconos.
 * @method controller.getTheme() - Retorna el tema activo actual (`'dark'` o `'light'`).
 * @method controller.destroy() - Remueve los listeners globales (`click`, `touchstart`, `contentUpdated`, `remoteContentUpdated`, `matchMedia`) para limpieza en SPA o tests.
 *
 * @event contentUpdated - [escucha] Re-sincroniza los iconos `.dm-icon-light` / `.dm-icon-dark` en botones recién añadidos al DOM.
 * @event remoteContentUpdated - [escucha] Re-sincroniza botones toggle cargados dinámicamente mediante `remoteContent`.
 *
 * @example
 * <!-- Botones de cambio de tema con iconos light/dark y utilidades JIT -->
 * <!-- @desc El componente oculta y muestra automáticamente el icono correspondiente según el tema activo sin perder flex/alineación. -->
 * <button type="button" class="dark-mode-toggle flex-row center-center gap8 p8 br10 border1" aria-label="Cambiar tema">
 *   <span class="dm-icon-light flex-row center-center">☀️ Modo claro</span>
 *   <span class="dm-icon-dark flex-row center-center">🌙 Modo oscuro</span>
 * </button>
 *
 * @example
 * // Configuración en jsConfig.json con clave personalizada
 * // @desc Pasa el objeto de configuración como primer argumento de initDarkMode dentro de jsConfig.json.
 * {
 *   "functions": {
 *     "defer": {
 *       "initDarkMode": [
 *         {
 *           "storageKey": "miapp-theme",
 *           "toggleSelector": ".dark-mode-toggle",
 *           "autoDetect": true
 *         }
 *       ]
 *     }
 *   }
 * }
 *
 * @example
 * // Control programático con setTheme(), getTheme() y destroy()
 * // @desc Permite cambiar el tema desde un panel de preferencias de usuario o limpiar listeners al desmontar.
 * const themeCtrl = initDarkMode({ storageKey: 'preferencia-tema', autoDetect: true });
 * console.log('Tema inicial:', themeCtrl.getTheme());
 *
 * document.getElementById('selectTema').addEventListener('change', (e) => {
 *   themeCtrl.setTheme(e.target.value); // 'dark' | 'light'
 * });
 *
 * @returns {{ toggle: Function, setTheme: Function, getTheme: Function, destroy: Function }} Controlador activo del tema.
 */

const _dmDark = 'dark';
const _dmLight = 'light';
let _dmActiveController = null;

function _dmStorageGet(key) {
  try {
    return typeof localStorage !== 'undefined' ? localStorage.getItem(key) : null;
  } catch (_) {
    return null;
  }
}

function _dmStorageSet(key, value) {
  try {
    if (typeof localStorage !== 'undefined') {
      localStorage.setItem(key, value);
    }
  } catch (_) {
    // Ignorar errores de almacenamiento (modo privado, iframe restringido, cuota)
  }
}

export function initDarkMode(config = {}) {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return {
      toggle: () => {},
      setTheme: () => {},
      getTheme: () => _dmLight,
      destroy: () => {}
    };
  }

  // Evitar fugas de listeners al re-invocar initDarkMode()
  if (_dmActiveController && typeof _dmActiveController.destroy === 'function') {
    _dmActiveController.destroy();
  }

  const options = {
    storageKey: 'fme-theme',
    toggleSelector: '.dark-mode-toggle',
    autoDetect: true,
    ...config
  };

  const mediaQuery = typeof window.matchMedia === 'function'
    ? window.matchMedia('(prefers-color-scheme: dark)')
    : null;

  let destroyed = false;

  // Obtiene el tema guardado o detecta preferencia del sistema
  const getSavedTheme = () => {
    if (options.forceTheme) return options.forceTheme;

    const saved = _dmStorageGet(options.storageKey);
    if (saved) return saved;

    const defaultTheme = window.fmeDefaultTheme || 'system';
    if (defaultTheme === _dmDark) return _dmDark;
    if (defaultTheme === _dmLight) return _dmLight;

    if (options.autoDetect !== false && mediaQuery && mediaQuery.matches) {
      return _dmDark;
    }
    return _dmLight;
  };

  // Aplica el tema al <html>
  const applyTheme = (theme) => {
    const html = document.documentElement;
    if (theme === _dmDark) {
      html.setAttribute('data-theme', _dmDark);
    } else {
      html.removeAttribute('data-theme');
    }
  };

  // Sincroniza clase .hidden en botones toggle (sin style.display inline bloqueante)
  const updateToggleIcons = (theme) => {
    const isDark = (theme || (document.documentElement.getAttribute('data-theme') === _dmDark ? _dmDark : _dmLight)) === _dmDark;
    let buttons;
    try {
      buttons = document.querySelectorAll(options.toggleSelector);
    } catch (_) {
      return;
    }

    buttons.forEach(btn => {
      const iconLight = btn.querySelector('.dm-icon-light');
      const iconDark = btn.querySelector('.dm-icon-dark');

      if (iconLight) iconLight.classList.toggle('hidden', isDark);
      if (iconDark) iconDark.classList.toggle('hidden', !isDark);
    });
  };

  const setTheme = (theme) => {
    applyTheme(theme);
    _dmStorageSet(options.storageKey, theme);
    updateToggleIcons(theme);
  };

  const toggleTheme = () => {
    const current = document.documentElement.getAttribute('data-theme');
    const next = current === _dmDark ? _dmLight : _dmDark;
    setTheme(next);
  };

  const onClick = (e) => {
    const btn = e.target?.closest?.(options.toggleSelector);
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    toggleTheme();
  };

  const onTouchStart = (e) => {
    const btn = e.target?.closest?.(options.toggleSelector);
    if (!btn) return;
    e.stopPropagation();
  };

  const onDomReady = () => updateToggleIcons();

  const onMediaChange = (e) => {
    if (!_dmStorageGet(options.storageKey)) {
      const systemTheme = e.matches ? _dmDark : _dmLight;
      applyTheme(systemTheme);
      updateToggleIcons(systemTheme);
    }
  };

  const listenMedia = options.autoDetect !== false
    && (window.fmeDefaultTheme || 'system') === 'system'
    && Boolean(mediaQuery);

  // Inicialización
  const initialTheme = getSavedTheme();
  applyTheme(initialTheme);
  updateToggleIcons(initialTheme);

  document.addEventListener('click', onClick);
  document.addEventListener('touchstart', onTouchStart, { passive: true });
  document.addEventListener('contentUpdated', onDomReady);
  document.addEventListener('remoteContentUpdated', onDomReady);
  document._hasDarkModeDelegate = true;
  window.toggleTheme = toggleTheme;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', onDomReady, { once: true });
  }

  if (listenMedia) {
    if (typeof mediaQuery.addEventListener === 'function') {
      mediaQuery.addEventListener('change', onMediaChange);
    } else if (typeof mediaQuery.addListener === 'function') {
      mediaQuery.addListener(onMediaChange);
    }
  }

  const destroy = () => {
    if (destroyed) return;
    destroyed = true;
    document.removeEventListener('click', onClick);
    document.removeEventListener('touchstart', onTouchStart);
    document.removeEventListener('contentUpdated', onDomReady);
    document.removeEventListener('remoteContentUpdated', onDomReady);
    document.removeEventListener('DOMContentLoaded', onDomReady);
    delete document._hasDarkModeDelegate;

    if (listenMedia) {
      if (typeof mediaQuery.removeEventListener === 'function') {
        mediaQuery.removeEventListener('change', onMediaChange);
      } else if (typeof mediaQuery.removeListener === 'function') {
        mediaQuery.removeListener(onMediaChange);
      }
    }
    if (_dmActiveController === controller) {
      _dmActiveController = null;
    }
    if (window.toggleTheme === toggleTheme) {
      delete window.toggleTheme;
    }
  };

  const controller = {
    toggle: toggleTheme,
    setTheme,
    getTheme: () => document.documentElement.getAttribute('data-theme') || _dmLight,
    destroy
  };

  _dmActiveController = controller;
  return controller;
}

export const darkMode = initDarkMode;

