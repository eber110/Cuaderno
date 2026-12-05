/**
 * Diálogo de confirmación asíncrono basado en Promise con accesibilidad ARIA,
 * soporte de teclado (Escape, Tab trap) y variante visual destructiva (`danger`).
 *
 * @function confirmDialog
 * @description Muestra un modal de confirmación accesible que resuelve a `true` (confirmar) o `false` (cancelar) con estilos mockup en `:where(.fme-confirm-*)`.
 *
 * @param {Object} [options={}] Configuración del diálogo.
 * @param {string} [options.title] Título del diálogo (usa `t('confirm_title')` por defecto).
 * @param {string} [options.message] Mensaje descriptivo (usa `t('confirm_message')` por defecto).
 * @param {string} [options.confirmText] Texto del botón de confirmación (usa `t('confirm_action')` por defecto).
 * @param {string} [options.cancelText] Texto del botón de cancelación (usa `t('cancel')` por defecto).
 * @param {boolean} [options.danger=false] Si es `true`, resalta el botón de confirmación como acción destructiva.
 * @param {boolean} [options.closeOnBackdrop=true] Permite cancelar haciendo clic fuera del diálogo.
 * @param {string} [options.overlayClass=''] Clases CSS adicionales para el overlay.
 * @param {string} [options.dialogClass=''] Clases CSS adicionales para el contenedor del diálogo.
 * @param {string} [options.titleClass=''] Clases CSS adicionales para el título.
 * @param {string} [options.messageClass=''] Clases CSS adicionales para el mensaje.
 * @param {string} [options.actionsClass=''] Clases CSS adicionales para el contenedor de acciones.
 * @param {string} [options.confirmClass=''] Clases CSS adicionales para el botón de confirmación.
 * @param {string} [options.cancelClass=''] Clases CSS adicionales para el botón de cancelación.
 *
 * @example
 * // JavaScript - Confirmación estándar o destructiva con async/await
 * const ok = await confirmDialog({
 *   title: 'Eliminar registro',
 *   message: 'Esta acción no se puede deshacer.',
 *   confirmText: 'Eliminar',
 *   cancelText: 'Cancelar',
 *   danger: true
 * });
 * if (ok) {
 *   // Ejecutar eliminación
 * }
 *
 * @css .fme-confirm-overlay - Overlay de fondo del diálogo (estado activo `.is-open`)
 * @css .fme-confirm-dialog - Contenedor principal con `role="alertdialog"`
 * @css .fme-confirm-btn-danger - Estilo destructivo cuando `danger: true`
 * @requires lang - Traducciones opcionales vía `t()` (`confirm_title`, `confirm_message`, `confirm_action`, `cancel`)
 *
 * @returns {Promise<boolean>} Resuelve `true` si se confirma o `false` si se cancela/cierra.
 */

const _cdTransitionFallbackMs = 200;
let _cdLockCount = 0;
let _cdSavedBodyOverflow = '';
let _cdIdCounter = 0;
const _cdOpenStack = [];

function _cdTranslate(key, fallback) {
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

function _cdPrefersReducedMotion() {
  return typeof window !== 'undefined'
    && typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function _cdApplyClasses(el, extraClass) {
  if (!extraClass) return;
  const tokens = typeof extraClass === 'string'
    ? extraClass.trim().split(/\s+/).filter(Boolean)
    : (Array.isArray(extraClass) ? extraClass.map(String).map(s => s.trim()).filter(Boolean) : []);
  if (tokens.length > 0) {
    el.classList.add(...tokens);
  }
}

function _cdAcquireScrollLock() {
  if (!document.body) return;
  if (_cdLockCount === 0) {
    _cdSavedBodyOverflow = document.body.style.overflow || '';
    document.body.style.overflow = 'hidden';
  }
  _cdLockCount += 1;
}

function _cdReleaseScrollLock() {
  if (!document.body || _cdLockCount <= 0) return;
  _cdLockCount -= 1;
  if (_cdLockCount === 0) {
    if (_cdSavedBodyOverflow) {
      document.body.style.overflow = _cdSavedBodyOverflow;
    } else {
      document.body.style.removeProperty('overflow');
    }
    _cdSavedBodyOverflow = '';
  }
}

export function confirmDialog(options = {}) {
  const opts = (options && typeof options === 'object') ? options : {};
  const title = (opts.title !== undefined && opts.title !== null && String(opts.title) !== '')
    ? String(opts.title)
    : _cdTranslate('confirm_title', 'Confirmar acción');
  const message = (opts.message !== undefined && opts.message !== null && String(opts.message) !== '')
    ? String(opts.message)
    : _cdTranslate('confirm_message', '¿Estás seguro de que deseas continuar?');
  const confirmText = (opts.confirmText !== undefined && opts.confirmText !== null && String(opts.confirmText) !== '')
    ? String(opts.confirmText)
    : _cdTranslate('confirm_action', 'Confirmar');
  const cancelText = (opts.cancelText !== undefined && opts.cancelText !== null && String(opts.cancelText) !== '')
    ? String(opts.cancelText)
    : _cdTranslate('cancel', 'Cancelar');
  const isDanger = Boolean(opts.danger);
  const closeOnBackdrop = opts.closeOnBackdrop !== false;

  return new Promise((resolve) => {
    if (typeof document === 'undefined' || !document.body) {
      resolve(false);
      return;
    }

    const activeEl = document.activeElement;
    const previousFocus = (activeEl && typeof activeEl.focus === 'function' && activeEl !== document.body)
      ? activeEl
      : null;

    _cdIdCounter += 1;
    const uid = `fme-confirm-${_cdIdCounter}`;

    const overlay = document.createElement('div');
    overlay.className = 'fme-confirm-overlay';
    _cdApplyClasses(overlay, opts.overlayClass);

    const dialog = document.createElement('div');
    dialog.className = 'fme-confirm-dialog';
    _cdApplyClasses(dialog, opts.dialogClass);
    dialog.setAttribute('role', 'alertdialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-labelledby', `${uid}-title`);
    dialog.setAttribute('aria-describedby', `${uid}-desc`);
    dialog.tabIndex = -1;

    const titleEl = document.createElement('h3');
    titleEl.id = `${uid}-title`;
    titleEl.className = 'fme-confirm-title';
    _cdApplyClasses(titleEl, opts.titleClass);
    titleEl.textContent = title;

    const descEl = document.createElement('p');
    descEl.id = `${uid}-desc`;
    descEl.className = 'fme-confirm-message';
    _cdApplyClasses(descEl, opts.messageClass);
    descEl.textContent = message;

    const actions = document.createElement('div');
    actions.className = 'fme-confirm-actions';
    _cdApplyClasses(actions, opts.actionsClass);

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'fme-confirm-cancel';
    _cdApplyClasses(cancelBtn, opts.cancelClass);
    cancelBtn.textContent = cancelText;

    const confirmBtn = document.createElement('button');
    confirmBtn.type = 'button';
    confirmBtn.className = isDanger ? 'fme-confirm-accept fme-confirm-btn-danger' : 'fme-confirm-accept';
    _cdApplyClasses(confirmBtn, opts.confirmClass);
    confirmBtn.textContent = confirmText;

    actions.appendChild(cancelBtn);
    actions.appendChild(confirmBtn);
    dialog.appendChild(titleEl);
    dialog.appendChild(descEl);
    dialog.appendChild(actions);
    overlay.appendChild(dialog);
    document.body.appendChild(overlay);

    _cdAcquireScrollLock();
    _cdOpenStack.push(uid);

    let settled = false;
    let finalized = false;
    let finalResult = false;
    let openRaf1 = null;
    let openRaf2 = null;
    let closeTimer = null;

    function cancelOpenRafs() {
      if (typeof cancelAnimationFrame === 'function') {
        if (openRaf1 !== null) cancelAnimationFrame(openRaf1);
        if (openRaf2 !== null) cancelAnimationFrame(openRaf2);
      }
      openRaf1 = null;
      openRaf2 = null;
    }

    function onTransitionEnd(e) {
      if (e.target !== overlay || e.propertyName !== 'opacity') return;
      finalize(finalResult);
    }

    function finalize(result) {
      if (finalized) return;
      finalized = true;

      if (closeTimer !== null) {
        clearTimeout(closeTimer);
        closeTimer = null;
      }
      overlay.removeEventListener('transitionend', onTransitionEnd);

      if (overlay.parentNode) {
        overlay.remove();
      }
      _cdReleaseScrollLock();

      if (previousFocus && typeof previousFocus.focus === 'function' && (typeof document.contains !== 'function' || document.contains(previousFocus))) {
        previousFocus.focus();
      }

      resolve(result);
    }

    function cleanup(result) {
      if (settled) return;
      settled = true;
      finalResult = Boolean(result);

      cancelOpenRafs();
      document.removeEventListener('keydown', onKeyDown, true);
      const stackIdx = _cdOpenStack.indexOf(uid);
      if (stackIdx !== -1) {
        _cdOpenStack.splice(stackIdx, 1);
      }

      overlay.classList.remove('is-open');

      if (_cdPrefersReducedMotion()) {
        finalize(finalResult);
        return;
      }

      overlay.addEventListener('transitionend', onTransitionEnd);
      closeTimer = setTimeout(() => finalize(finalResult), _cdTransitionFallbackMs);
    }

    function onKeyDown(e) {
      if (_cdOpenStack[_cdOpenStack.length - 1] !== uid) {
        return;
      }

      if (e.key === 'Escape') {
        e.preventDefault();
        e.stopPropagation();
        cleanup(false);
        return;
      }

      if (e.key === 'Tab') {
        const focusable = [cancelBtn, confirmBtn];
        const idx = focusable.indexOf(document.activeElement);
        e.preventDefault();
        if (e.shiftKey) {
          const prev = idx <= 0 ? focusable[focusable.length - 1] : focusable[idx - 1];
          prev.focus();
        } else {
          const next = idx === -1 || idx >= focusable.length - 1 ? focusable[0] : focusable[idx + 1];
          next.focus();
        }
      }
    }

    cancelBtn.addEventListener('click', () => cleanup(false));
    confirmBtn.addEventListener('click', () => cleanup(true));
    overlay.addEventListener('click', (e) => {
      if (closeOnBackdrop && e.target === overlay) {
        cleanup(false);
      }
    });

    document.addEventListener('keydown', onKeyDown, true);

    const openDialog = () => {
      if (settled) return;
      overlay.classList.add('is-open');
      (isDanger ? cancelBtn : confirmBtn).focus();
    };

    if (_cdPrefersReducedMotion() || typeof requestAnimationFrame !== 'function') {
      openDialog();
    } else {
      openRaf1 = requestAnimationFrame(() => {
        openRaf1 = null;
        if (settled) return;
        openRaf2 = requestAnimationFrame(() => {
          openRaf2 = null;
          openDialog();
        });
      });
    }
  });
}

if (typeof window !== 'undefined') {
  window.confirmDialog = confirmDialog;
}
