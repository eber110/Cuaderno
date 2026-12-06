/**
 * Formateador visual de bloques de código dentro de contenido editorial `.post-content`.
 *
 * @function codeBlock
 * @description Mejora automáticamente elementos `<code>` de bloque contenidos en `.post-content`
 *              (excluyendo código en línea dentro de `p`, `li`, `td`, `th`, `span` o `a`),
 *              resolviendo el nombre del lenguaje desde `data-lang`, clases `language-*`/`lang-*`
 *              o texto traducido de respaldo. Formatea JSON válido con indentación de 2 espacios,
 *              normaliza el sangrado común conservando la estructura en lenguajes sensibles a la
 *              indentación (`python`, `yaml`, `makefile`, `pug`, `sass`, `nim`, `haskell`) o con
 *              `data-preserve-indent`, y envuelve el bloque en `.code-block` con cabecera, icono SVG
 *              dinámico y botón `.code-copy-btn` que muestra `.copied` durante 2 segundos.
 *
 * @note Los bloques ya procesados dentro de `.code-block` no se vuelven a envolver al llamar `refresh()`.
 * @note El icono del botón copiar utiliza `svg('copy')` y `svg('check')` si `aaSvgStore` está activo,
 *       con respaldo SVG en línea automático si el store aún no se ha inicializado.
 *
 * @example
 * // @title Artículo con múltiples bloques PHP, TypeScript y JSON autoformateado
 * // @desc Demuestra detección por `data-lang`, clase `language-*` y formateo automático de JSON en línea.
 * <article class="post-content flex-column gap15">
 *   <code data-lang="php">&lt;?php
 *     $user = AuthModule::user();
 *     return $this-&gt;json(['ok' =&gt; true, 'user' =&gt; $user]);</code>
 *   <code class="language-typescript">export interface ApiResult { ok: boolean; total: number; }</code>
 *   <code data-lang="json">{"status":"ok","items":["core","studio","cli"]}</code>
 * </article>
 *
 * @example
 * // @title Bloque Python / YAML preservando indentación estructural
 * // @desc Emplea `lang-*` o `data-preserve-indent` para mantener intacta la jerarquía de espacios.
 * <div class="post-content">
 *   <code class="lang-yaml" data-preserve-indent="true">
 *     services:
 *       app:
 *         php: "8.3"
 *         env: production
 *   </code>
 * </div>
 *
 * @example
 * // @title Registro en jsConfig.json y reevaluación en vistas dinámicas
 * // @desc Activa `codeBlock` al finalizar la carga y actualiza contenido inyectado vía AJAX con `.refresh()`.
 * // En jsConfig.json -> functions.defer:
 * // "codeBlock": []
 *
 * import { codeBlock } from './Components/codeBlock.js';
 * const codeCtrl = codeBlock();
 * document.addEventListener('remoteContentUpdated', () => codeCtrl.refresh());
 *
 * @css .post-content - Contenedor editorial obligatorio dentro del cual se escanean los `<code>` de bloque
 * @css .code-block - Wrapper principal generado alrededor de la cabecera y la etiqueta `<pre>`
 * @css .code-block-header - Barra superior con el indicador del lenguaje y el botón para copiar
 * @css .code-block-lang - Etiqueta que muestra el lenguaje detectado (en mayúsculas/estilo compacto)
 * @css .code-copy-btn - Botón de acción para copiar el código del bloque al portapapeles
 * @css .copy-btn - Clase compartida asignada al botón de copia (excluida de `copyToClipboard.js`)
 * @css .code-copy-icon - Contenedor SVG del icono copiar / verificación dentro del botón
 * @css .code-copy-label - Texto descriptivo del botón copiar que cambia temporalmente al copiar
 * @css .copied - Clase aplicada durante 2 segundos a `.code-copy-btn` tras copiar con éxito
 * @css .language-* - Prefijo estándar CSS para indicar el lenguaje (ej. `language-javascript`)
 * @css .lang-* - Prefijo corto alternativo para indicar el lenguaje (ej. `lang-php`)
 *
 * @attribute data-lang - Lenguaje explícito del bloque con máxima prioridad sobre las clases CSS (opcional)
 * @attribute data-preserve-indent - Mantiene sin recortar las líneas y sangrías cuando vale `'true'` (opcional)
 *
 * @method refresh() - Escanea nuevamente `.post-content code` para formatear bloques añadidos al DOM
 * @method destroy() - Remueve el listener delegado de copia del documento y reinicia la bandera activa
 *
 * @requires aaSvgStore - Resolución opcional de iconos `'copy'` y `'check'` mediante `svg()`
 * @returns {{ refresh: Function, destroy: Function }} Controlador de bloques de código
 */

const _cbkIndentSensitiveLangs = new Set([
  'python', 'py', 'yaml', 'yml', 'makefile', 'mk', 'pug', 'jade', 'sass', 'nim', 'haskell', 'hs'
]);

const _cbkCopyFallbackSvg =
  '<svg viewBox="0 0 24 24" aria-hidden="true">' +
  '<rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>' +
  '<path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>' +
  '</svg>';

const _cbkCheckFallbackSvg =
  '<svg viewBox="0 0 24 24" aria-hidden="true">' +
  '<polyline points="20 6 9 17 4 12"></polyline>' +
  '</svg>';

function _cbkT(key, fallback) {
  if (typeof window !== 'undefined' && typeof window.t === 'function') {
    const val = window.t(key);
    if (val && val !== key) return val;
  }
  return fallback;
}

function _cbkMountIcon(slotEl, iconName, fallbackSvg) {
  slotEl.innerHTML = fallbackSvg;
  if (typeof window !== 'undefined' && typeof window.svg === 'function') {
    window.svg(iconName).then((markup) => {
      if (markup && !markup.includes('data-svg-error')) {
        slotEl.innerHTML = markup;
      }
    }).catch(() => {});
  }
}

function _cbkDetectLanguage(code) {
  if (code.dataset && code.dataset.lang) {
    return { lang: code.dataset.lang.trim(), explicit: true };
  }

  for (const cls of Array.from(code.classList)) {
    const match = cls.match(/^(?:language|lang)-(.+)$/i);
    if (match) return { lang: match[1], explicit: true };
  }

  return { lang: _cbkT('code', 'código'), explicit: false };
}

function _cbkWrapInPre(code) {
  if (code.parentElement && code.parentElement.tagName === 'PRE') {
    return code.parentElement;
  }

  const pre = document.createElement('pre');
  code.replaceWith(pre);
  pre.appendChild(code);
  return pre;
}

function _cbkDedent(code, lang) {
  const raw = code.textContent || '';
  let lines = raw.split('\n');

  const minIndent = lines.reduce((min, line) => {
    if (!line.trim()) return min;
    const match = line.match(/^(\s*)/);
    const indent = match ? match[1].length : 0;
    return Math.min(min, indent);
  }, Infinity);

  if (Number.isFinite(minIndent) && minIndent > 0) {
    lines = lines.map((line) => line.slice(minIndent));
  }

  const lowerLang = (lang || '').toLowerCase();
  const preserveIndent = _cbkIndentSensitiveLangs.has(lowerLang) || code.hasAttribute('data-preserve-indent');

  const finalLines = preserveIndent
    ? lines
    : lines.map((line) =>
        line.replace(/^(\s+)/, (match) => match.replace(/\t/g, '  ').replace(/ {4}/g, '  '))
      );

  code.textContent = finalLines
    .join('\n')
    .replace(/^\n/, '')
    .replace(/\n$/, '');
}

function _cbkBuildHeader(lang, code) {
  const header = document.createElement('div');
  header.className = 'code-block-header';

  const langLabel = document.createElement('span');
  langLabel.className = 'code-block-lang';
  langLabel.textContent = lang;

  const copyLabel = _cbkT('copy', 'Copiar');
  const copyCodeAria = _cbkT('copy_code', 'Copiar código');
  const copyBtn = document.createElement('button');
  copyBtn.type = 'button';
  copyBtn.className = 'code-copy-btn copy-btn';
  copyBtn.setAttribute('aria-label', copyCodeAria);

  const iconSlot = document.createElement('span');
  iconSlot.className = 'code-copy-icon';
  _cbkMountIcon(iconSlot, 'copy', _cbkCopyFallbackSvg);

  const labelSpan = document.createElement('span');
  labelSpan.className = 'code-copy-label';
  labelSpan.textContent = copyLabel;

  copyBtn.appendChild(iconSlot);
  copyBtn.appendChild(labelSpan);
  copyBtn._codeRef = code;

  header.appendChild(langLabel);
  header.appendChild(copyBtn);
  return header;
}

function _cbkCopyFallback(text) {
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

async function _cbkCopyText(text) {
  if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
    try {
      await navigator.clipboard.writeText(text);
      return;
    } catch {
      // Continuar con fallback
    }
  }
  _cbkCopyFallback(text);
}

function _cbkShowCopied(btn) {
  if (btn._cbkOrigHtml === undefined) {
    btn._cbkOrigHtml = btn.innerHTML;
  }
  if (btn._cbkCopyTimer) {
    clearTimeout(btn._cbkCopyTimer);
    btn._cbkCopyTimer = null;
  }

  const copiedLabel = _cbkT('copied', 'Copiado');
  btn.innerHTML = '';
  const checkSlot = document.createElement('span');
  checkSlot.className = 'code-copy-icon';
  _cbkMountIcon(checkSlot, 'check', _cbkCheckFallbackSvg);
  const labelSpan = document.createElement('span');
  labelSpan.className = 'code-copy-label';
  labelSpan.textContent = copiedLabel;

  btn.appendChild(checkSlot);
  btn.appendChild(labelSpan);
  btn.classList.add('copied');

  btn._cbkCopyTimer = setTimeout(() => {
    btn._cbkCopyTimer = null;
    if (btn._cbkOrigHtml !== undefined) {
      btn.innerHTML = btn._cbkOrigHtml;
    }
    btn.classList.remove('copied');
  }, 2000);
}

function _cbkProcessAll() {
  const codeElements = document.querySelectorAll('.post-content code');
  if (!codeElements.length) return;

  const inlineParents = new Set(['P', 'LI', 'TD', 'TH', 'SPAN', 'A']);

  codeElements.forEach((code) => {
    if (code.closest('.code-block')) return;

    const parent = code.parentElement;
    if (parent && inlineParents.has(parent.tagName)) return;

    const { lang, explicit } = _cbkDetectLanguage(code);
    const trimmedText = (code.textContent || '').trim();

    if (
      lang.toLowerCase() === 'json' ||
      (!explicit && (trimmedText.startsWith('{') || trimmedText.startsWith('[')))
    ) {
      try {
        const parsed = JSON.parse(trimmedText);
        code.textContent = JSON.stringify(parsed, null, 2);
      } catch {
        // No es JSON completamente válido
      }
    }

    const pre = _cbkWrapInPre(code);
    _cbkDedent(code, lang);

    const wrapper = document.createElement('div');
    wrapper.className = 'code-block';

    const header = _cbkBuildHeader(lang, code);

    if (pre.parentNode) {
      pre.parentNode.insertBefore(wrapper, pre);
      wrapper.appendChild(header);
      wrapper.appendChild(pre);
    }
  });
}

export function codeBlock() {
  if (typeof document === 'undefined' || typeof window === 'undefined') {
    return { refresh: () => {}, destroy: () => {} };
  }

  if (window.__fmeCodeBlockBound && window.__fmeCodeBlockController) {
    window.__fmeCodeBlockController.refresh();
    return window.__fmeCodeBlockController;
  }

  const onClick = async (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;

    const btn = target.closest('.code-copy-btn');
    if (!btn) return;

    let textToCopy = '';
    if (btn._codeRef) {
      textToCopy = btn._codeRef.textContent || '';
    } else {
      const block = btn.closest('.code-block');
      const codeEl = block ? block.querySelector('code') : null;
      textToCopy = codeEl ? codeEl.textContent || '' : '';
    }

    if (!textToCopy.trim()) return;

    await _cbkCopyText(textToCopy.trim());
    _cbkShowCopied(btn);
  };

  const onDynamicContent = () => _cbkProcessAll();

  document.addEventListener('click', onClick);
  document.addEventListener('contentUpdated', onDynamicContent);
  document.addEventListener('remoteContentUpdated', onDynamicContent);
  document.addEventListener('previewUpdated', onDynamicContent);

  const controller = {
    refresh: _cbkProcessAll,
    destroy: () => {
      document.removeEventListener('click', onClick);
      document.removeEventListener('contentUpdated', onDynamicContent);
      document.removeEventListener('remoteContentUpdated', onDynamicContent);
      document.removeEventListener('previewUpdated', onDynamicContent);
      window.__fmeCodeBlockBound = false;
      delete window.__fmeCodeBlockController;
    }
  };

  window.__fmeCodeBlockBound = true;
  window.__fmeCodeBlockController = controller;

  _cbkProcessAll();

  return controller;
}
