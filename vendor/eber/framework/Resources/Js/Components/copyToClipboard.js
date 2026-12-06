/**
 * Copiado rápido al portapapeles mediante delegación global sobre `.copy-btn`.
 *
 * @function copyToClipboard
 * @description Permite copiar texto literal o el contenido en vivo de otros elementos mediante
 *              un clic en botones `.copy-btn`. Lee prioritariamente `data-copy` o busca el nodo
 *              indicado por `data-copy-target` (extrayendo `.value` en `<input>`/`<textarea>` o
 *              `.textContent` en el resto). Utiliza `navigator.clipboard.writeText` con respaldo
 *              automático vía `<textarea readonly>` oculto en entornos sin contexto seguro, protege
 *              el HTML original ante clics rápidos consecutivos y aplica `.copied` junto al texto
 *              localizado `'✓ Copiado'` durante 2 segundos.
 *
 * @note Los botones con la clase `.code-copy-btn` son ignorados de forma intencional porque
 *       `codeBlock.js` gestiona su propio icono SVG y etiqueta independiente.
 *
 * @example
 * // @title Botones con texto literal directo en data-copy
 * // @desc Copia credenciales, comandos CLI o códigos promocionales sin nodos auxiliares.
 * <div class="flex-row gap10">
 *   <button type="button" class="copy-btn btn" data-copy="composer frame serve">Copiar comando</button>
 *   <button type="button" class="copy-btn btn" data-copy="PROMO-2026-VIP">Copiar cupón</button>
 * </div>
 *
 * @example
 * // @title Copiar contenido vivo desde input editable o bloque destino con data-copy-target
 * // @desc Lee `.value` actualizado en un campo de entrada o `.textContent` de un contenedor identificado por selector CSS.
 * <div class="flex-column gap10">
 *   <div class="flex-row gap8">
 *     <input id="shareLink" type="text" value="https://framework.local/invitacion/94a2" readonly>
 *     <button type="button" class="copy-btn btn" data-copy-target="#shareLink">Copiar enlace</button>
 *   </div>
 *   <pre id="jsonPayload">{"app":"Frame","version":2}</pre>
 *   <button type="button" class="copy-btn btn" data-copy-target="#jsonPayload">Copiar JSON</button>
 * </div>
 *
 * @example
 * // @title Registro en jsConfig.json y limpieza con destroy()
 * // @desc Habilita el listener delegado una única vez y permite liberarlo en pruebas o desmontaje.
 * // En jsConfig.json -> functions.defer:
 * // "copyToClipboard": []
 *
 * import { copyToClipboard } from './Components/copyToClipboard.js';
 * const clipboardCtrl = copyToClipboard();
 * // Para desmontar la delegación:
 * clipboardCtrl.destroy();
 *
 * @css .copy-btn - Botón disparador escuchado por el manejador delegado global
 * @css .copied - Clase añadida temporalmente durante 2 segundos tras completar la copia
 * @css .code-copy-btn - Botón perteneciente a `codeBlock.js` que este módulo excluye automáticamente
 *
 * @attribute data-copy - Cadena de texto literal que se copiará directamente al portapapeles (opcional)
 * @attribute data-copy-target - Selector CSS del elemento origen (`.value` en campos o `.textContent`) (opcional)
 *
 * @method destroy() - Remueve el evento delegado `click` del documento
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
