/**
 * Copiar texto al portapapeles.
 * Soporta botones `.copy-btn` con `data-copy` o `data-copy-target`, lectura correcta
 * del valor vivo en `<input>`/`<textarea>` y protección ante múltiples clics rápidos.
 *
 * @function copyToClipboard
 * @description Permite copiar texto al portapapeles con un click.
 *              Muestra feedback visual al copiar.
 *
 * @example
 * // HTML - Copiar texto del atributo
 * <button class="copy-btn" data-copy="Texto a copiar">Copiar</button>
 *
 * // HTML - Copiar contenido de otro elemento
 * <code id="code-block">const x = 1;</code>
 * <button class="copy-btn" data-copy-target="#code-block">Copiar código</button>
 *
 * @css .copy-btn - Botón de copiar
 * @attribute data-copy - Texto a copiar directamente
 * @attribute data-copy-target - Selector del elemento cuyo texto copiar
 *
 * @returns {{ destroy: Function }} Controlador del módulo
 */

function _ctcCopyFallback(text) {
  const textarea = document.createElement('textarea');
  textarea.value = text;
  textarea.setAttribute('readonly', '');
  textarea.style.position = 'fixed';
  textarea.style.left = '-9999px';
  textarea.style.top = '0';
  textarea.style.opacity = '0';
  document.body.appendChild(textarea);
  textarea.select();
  document.execCommand('copy');
  textarea.remove();
}

function _ctcGetTargetText(selector) {
  if (!selector) return '';
  try {
    const targetEl = document.querySelector(selector);
    if (!targetEl) return '';
    return 'value' in targetEl ? String(targetEl.value ?? '') : (targetEl.textContent || '');
  } catch {
    return '';
  }
}

function _ctcShowFeedback(copyBtn) {
  if (copyBtn._ctcOrigHtml === undefined) {
    copyBtn._ctcOrigHtml = copyBtn.innerHTML;
  }
  if (copyBtn._ctcTimer) {
    clearTimeout(copyBtn._ctcTimer);
    copyBtn._ctcTimer = null;
  }

  const label =
    typeof window !== 'undefined' && typeof window.t === 'function'
      ? window.t('copied_check', {}, '✓ Copiado')
      : '✓ Copiado';

  copyBtn.innerHTML = label;
  copyBtn.classList.add('copied');

  copyBtn._ctcTimer = setTimeout(() => {
    copyBtn._ctcTimer = null;
    if (copyBtn._ctcOrigHtml !== undefined) {
      copyBtn.innerHTML = copyBtn._ctcOrigHtml;
    }
    copyBtn.classList.remove('copied');
  }, 2000);
}

export function copyToClipboard() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { destroy: () => {} };
  }

  if (window.__fmeCopyToClipboardBound && window.__fmeCopyToClipboardController) {
    return window.__fmeCopyToClipboardController;
  }

  const onClick = async (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;

    const copyBtn = target.closest('.copy-btn');
    if (!copyBtn || copyBtn.classList.contains('code-copy-btn')) return;

    let textToCopy = copyBtn.dataset ? copyBtn.dataset.copy : '';

    if (copyBtn.dataset && copyBtn.dataset.copyTarget) {
      textToCopy = _ctcGetTargetText(copyBtn.dataset.copyTarget);
    }

    if (!textToCopy) return;

    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
      try {
        await navigator.clipboard.writeText(textToCopy);
        _ctcShowFeedback(copyBtn);
        return;
      } catch {
        // Fallback si Clipboard API falla o carece de permisos
      }
    }

    _ctcCopyFallback(textToCopy);
    _ctcShowFeedback(copyBtn);
  };

  document.addEventListener('click', onClick);

  const controller = {
    destroy: () => {
      document.removeEventListener('click', onClick);
      window.__fmeCopyToClipboardBound = false;
      delete window.__fmeCopyToClipboardController;
    }
  };

  window.__fmeCopyToClipboardBound = true;
  window.__fmeCopyToClipboardController = controller;

  return controller;
}
