/**
 * Módulo de modo oscuro para el Framework.
 * Aplica `data-theme="dark"` en `<html>`, persiste la preferencia en `localStorage` y detecta la preferencia del sistema.
 *
 * @function initDarkMode
 * @description Gestiona el cambio entre tema claro y oscuro con persistencia en `localStorage` y soporte automático para botones `.dark-mode-toggle`.
 *
 * @param {Object} [config={}] - Opciones de configuración
 * @param {string} [config.storageKey='fme-theme'] - Clave utilizada en `localStorage`
 * @param {string} [config.toggleSelector='.dark-mode-toggle'] - Selector CSS de los botones para alternar tema
 * @param {boolean} [config.autoDetect=true] - Detecta automáticamente `prefers-color-scheme: dark` si no hay preferencia guardada
 * @param {string} [config.forceTheme] - Fuerza un tema específico (`"dark"` o `"light"`) ignorando `localStorage`
 *
 * @example
 * // HTML - Botón selector de modo oscuro/claro
 * <button type="button" class="dark-mode-toggle" aria-label="Cambiar tema">
 *   <span class="dm-icon-light">☀️</span>
 *   <span class="dm-icon-dark">🌙</span>
 * </button>
 *
 * @css .dark-mode-toggle - Selector por defecto para botones que alternan el tema
 * @css .dm-icon-light - Icono visible en modo claro
 * @css .dm-icon-dark - Icono visible en modo oscuro
 * @attribute data-theme - Atributo aplicado en `<html>` (`"dark"` cuando está activo)
 *
 * @returns {{ toggle: Function, setTheme: Function, getTheme: Function, destroy: Function }}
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

