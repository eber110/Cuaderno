/**
 * Diálogo de confirmación asíncrono basado en Promise con accesibilidad ARIA,
 * soporte de teclado (Escape, Tab trap) y variante visual destructiva (`danger`).
 *
 * @function confirmDialog
 * @description Muestra un modal de confirmación accesible que resuelve a `true` (confirmar) o `false` (cancelar).
 *
 * @param {Object} [options={}] Configuración del diálogo.
 * @param {string} [options.title='Confirmar acción'] Título del diálogo.
 * @param {string} [options.message='¿Estás seguro de que deseas continuar?'] Mensaje descriptivo.
 * @param {string} [options.confirmText='Confirmar'] Texto del botón de confirmación.
 * @param {string} [options.cancelText='Cancelar'] Texto del botón de cancelación.
 * @param {boolean} [options.danger=false] Si es `true`, resalta el botón de confirmación como acción destructiva.
 * @param {boolean} [options.closeOnBackdrop=true] Permite cancelar haciendo clic fuera del diálogo.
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
 * @css .fme-confirm-overlay - Overlay de fondo del diálogo (generado)
 * @css .fme-confirm-dialog - Contenedor principal con `role="alertdialog"` (generado)
 * @css .fme-confirm-btn-danger - Estilo destructivo cuando `danger: true` (generado)
 *
 * @returns {Promise<boolean>} Resuelve `true` si se confirma o `false` si se cancela/cierra.
 */
export function confirmDialog(options = {}) {
  const opts = (options && typeof options === 'object') ? options : {};
  const title = String(opts.title || 'Confirmar acción');
  const message = String(opts.message || '¿Estás seguro de que deseas continuar?');
  const confirmText = String(opts.confirmText || 'Confirmar');
  const cancelText = String(opts.cancelText || 'Cancelar');
  const isDanger = Boolean(opts.danger);
  const closeOnBackdrop = opts.closeOnBackdrop !== false;

  return new Promise((resolve) => {
    if (typeof document === 'undefined') {
      resolve(false);
      return;
    }

    const previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    const previousOverflow = document.body.style.overflow;
    const uid = 'fme-confirm-' + Math.random().toString(36).slice(2, 9);

    const overlay = document.createElement('div');
    overlay.className = 'fme-confirm-overlay';
    overlay.style.cssText = [
      'position:fixed',
      'inset:0',
      'z-index:999999',
      'display:flex',
      'align-items:center',
      'justify-content:center',
      'padding:16px',
      'background:rgba(0,0,0,0.52)',
      'backdrop-filter:blur(4px)',
      'opacity:0',
      'transition:opacity 0.18s ease'
    ].join(';');

    const dialog = document.createElement('div');
    dialog.className = 'fme-confirm-dialog';
    dialog.setAttribute('role', 'alertdialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-labelledby', uid + '-title');
    dialog.setAttribute('aria-describedby', uid + '-desc');
    dialog.tabIndex = -1;
    dialog.style.cssText = [
      'width:100%',
      'max-width:440px',
      'background:var(--body, #ffffff)',
      'color:var(--text-primary, #111827)',
      'border:1px solid rgba(128,128,128,0.22)',
      'border-radius:14px',
      'padding:22px',
      'box-shadow:0 20px 45px rgba(0,0,0,0.24)',
      'transform:translateY(8px) scale(0.98)',
      'transition:transform 0.18s ease'
    ].join(';');

    const titleEl = document.createElement('h3');
    titleEl.id = uid + '-title';
    titleEl.className = 'fme-confirm-title';
    titleEl.textContent = title;
    titleEl.style.cssText = 'margin:0 0 8px 0;font-size:1.125rem;font-weight:700;line-height:1.3;';

    const descEl = document.createElement('p');
    descEl.id = uid + '-desc';
    descEl.className = 'fme-confirm-message';
    descEl.textContent = message;
    descEl.style.cssText = 'margin:0 0 20px 0;font-size:0.95rem;line-height:1.5;opacity:0.86;';

    const actions = document.createElement('div');
    actions.className = 'fme-confirm-actions';
    actions.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;';

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'fme-confirm-cancel';
    cancelBtn.textContent = cancelText;
    cancelBtn.style.cssText = [
      'padding:9px 16px',
      'border-radius:8px',
      'border:1px solid rgba(128,128,128,0.35)',
      'background:transparent',
      'color:inherit',
      'font:inherit',
      'font-size:0.9rem',
      'font-weight:600',
      'cursor:pointer'
    ].join(';');

    const confirmBtn = document.createElement('button');
    confirmBtn.type = 'button';
    confirmBtn.className = isDanger ? 'fme-confirm-accept fme-confirm-btn-danger' : 'fme-confirm-accept';
    confirmBtn.textContent = confirmText;
    confirmBtn.style.cssText = [
      'padding:9px 16px',
      'border-radius:8px',
      'border:none',
      `background:${isDanger ? 'var(--danger, #dc2626)' : 'var(--back-color6, #2563eb)'}`,
      'color:#ffffff',
      'font:inherit',
      'font-size:0.9rem',
      'font-weight:600',
      'cursor:pointer'
    ].join(';');

    actions.appendChild(cancelBtn);
    actions.appendChild(confirmBtn);
    dialog.appendChild(titleEl);
    dialog.appendChild(descEl);
    dialog.appendChild(actions);
    overlay.appendChild(dialog);
    document.body.appendChild(overlay);
    document.body.style.overflow = 'hidden';

    let settled = false;
    function cleanup(result) {
      if (settled) return;
      settled = true;
      document.removeEventListener('keydown', onKeyDown, true);
      overlay.style.opacity = '0';
      dialog.style.transform = 'translateY(8px) scale(0.98)';
      document.body.style.overflow = previousOverflow;
      setTimeout(() => {
        overlay.remove();
        if (previousFocus && typeof previousFocus.focus === 'function' && document.contains(previousFocus)) {
          previousFocus.focus();
        }
      }, 150);
      resolve(result);
    }

    function onKeyDown(e) {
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

    requestAnimationFrame(() => {
      overlay.style.opacity = '1';
      dialog.style.transform = 'translateY(0) scale(1)';
      (isDanger ? cancelBtn : confirmBtn).focus();
    });
  });
}

if (typeof window !== 'undefined') {
  window.confirmDialog = confirmDialog;
}
