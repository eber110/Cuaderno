<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<style>
  .jsm-card {
    background: var(--ts-bg);
    border: 1px solid var(--ts-border);
    border-radius: 10px;
    padding: 13px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 10px;
    transition: border-color 0.15s ease, transform 0.15s ease;
  }
  .jsm-card.is-active {
    border-color: rgba(56, 189, 248, 0.45);
  }
  .jsm-card:hover {
    border-color: rgba(56, 189, 248, 0.65);
  }
  .jsm-desc {
    font-size: 0.77rem;
    color: var(--ts-muted);
    line-height: 1.35;
    min-height: 3.9em;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .jsm-card-footer {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-top: auto;
  }
  .jsm-docs-btn {
    width: 100%;
    display: inline-flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    background: rgba(56, 189, 248, 0.08);
    border: 1px solid rgba(56, 189, 248, 0.25);
    color: var(--ts-primary);
    border-radius: 7px;
    padding: 6px 10px;
    font-size: 0.75rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s ease, border-color 0.15s ease;
  }
  .jsm-docs-btn:hover {
    background: rgba(56, 189, 248, 0.16);
    border-color: var(--ts-primary);
  }
  .jsm-docs-count {
    font-size: 0.68rem;
    background: rgba(15, 23, 42, 0.7);
    color: var(--ts-text);
    padding: 1px 7px;
    border-radius: 999px;
    border: 1px solid rgba(148, 163, 184, 0.22);
  }

  /* Modal de Documentación de Módulos JS */
  .jsm-modal-box {
    width: min(1060px, 95vw);
    max-width: 1060px;
    max-height: 90vh;
    display: flex;
    flex-direction: column;
    padding: 0;
    overflow: hidden;
    background: #0f172a;
    border: 1px solid var(--ts-border);
    border-radius: 14px;
    box-shadow: 0 24px 56px rgba(0, 0, 0, 0.65);
  }
  .jsm-modal-header {
    padding: 16px 22px 12px;
    border-bottom: 1px solid var(--ts-border);
    background: var(--ts-surface);
    display: flex;
    flex-direction: column;
    gap: 10px;
    flex-shrink: 0;
  }
  .jsm-modal-header-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
  }
  .jsm-anchor-nav {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding-top: 2px;
  }
  .jsm-anchor-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: rgba(15, 23, 42, 0.72);
    border: 1px solid rgba(148, 163, 184, 0.22);
    color: #cbd5e1;
    border-radius: 999px;
    padding: 4px 10px;
    font-size: 0.72rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
  }
  .jsm-anchor-chip:hover,
  .jsm-anchor-chip.is-active {
    background: rgba(56, 189, 248, 0.16);
    border-color: rgba(56, 189, 248, 0.55);
    color: #7dd3fc;
  }
  .jsm-modal-close {
    background: rgba(148, 163, 184, 0.12);
    border: 1px solid var(--ts-border);
    color: var(--ts-text);
    width: 32px;
    height: 32px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 1rem;
    line-height: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }
  .jsm-modal-close:hover {
    background: rgba(239, 68, 68, 0.2);
    border-color: rgba(239, 68, 68, 0.45);
    color: #fca5a5;
  }
  .jsm-modal-body {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    scroll-behavior: smooth;
    scrollbar-width: thin;
    scrollbar-color: rgba(56, 189, 248, 0.45) rgba(15, 23, 42, 0.5);
    padding: 20px 22px 26px;
    display: flex;
    flex-direction: column;
    gap: 22px;
  }
  .jsm-modal-body::-webkit-scrollbar {
    width: 8px;
  }
  .jsm-modal-body::-webkit-scrollbar-track {
    background: rgba(15, 23, 42, 0.5);
    border-radius: 999px;
  }
  .jsm-modal-body::-webkit-scrollbar-thumb {
    background: rgba(56, 189, 248, 0.42);
    border-radius: 999px;
    border: 2px solid rgba(15, 23, 42, 0.5);
  }
  .jsm-modal-body::-webkit-scrollbar-thumb:hover {
    background: rgba(56, 189, 248, 0.7);
  }
  .jsm-modal-section {
    scroll-margin-top: 12px;
  }
  .jsm-section-title {
    font-size: 0.94rem;
    font-weight: 700;
    color: #fff;
    margin: 0 0 10px;
    display: flex;
    align-items: center;
    gap: 8px;
  }
  .jsm-summary-card {
    background: rgba(15, 23, 42, 0.72);
    border: 1px solid var(--ts-border);
    border-radius: 10px;
    padding: 14px 16px;
    font-size: 0.84rem;
    color: #cbd5e1;
    line-height: 1.6;
  }
  .jsm-rich-p {
    margin: 0 0 10px;
  }
  .jsm-rich-p:last-child {
    margin-bottom: 0;
  }
  .jsm-rich-list {
    margin: 4px 0 10px 18px;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 4px;
  }
  .jsm-rich-list:last-child {
    margin-bottom: 0;
  }
  .jsm-inline-code {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 0.76rem;
    background: rgba(56, 189, 248, 0.13);
    color: #7dd3fc;
    padding: 1px 5px;
    border-radius: 4px;
    border: 1px solid rgba(56, 189, 248, 0.18);
  }
  .jsm-notes-box {
    margin-top: 12px;
    background: rgba(245, 158, 11, 0.08);
    border: 1px solid rgba(245, 158, 11, 0.3);
    border-radius: 10px;
    padding: 12px 15px;
  }
  .jsm-notes-title {
    font-size: 0.8rem;
    font-weight: 700;
    color: #fcd34d;
    margin-bottom: 6px;
    display: flex;
    align-items: center;
    gap: 6px;
  }
  .jsm-notes-list {
    margin: 0 0 0 16px;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 5px;
    font-size: 0.8rem;
    color: #fde68a;
    line-height: 1.5;
  }
  .jsm-code-card {
    background: #020617;
    border: 1px solid var(--ts-border);
    border-radius: 10px;
    overflow: hidden;
    margin-bottom: 12px;
  }
  .jsm-code-card:last-child {
    margin-bottom: 0;
  }
  .jsm-code-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 8px 12px;
    background: rgba(30, 41, 59, 0.85);
    border-bottom: 1px solid var(--ts-border);
  }
  .jsm-code-desc {
    padding: 8px 14px;
    font-size: 0.78rem;
    color: #cbd5e1;
    line-height: 1.45;
    background: rgba(15, 23, 42, 0.72);
    border-bottom: 1px solid rgba(51, 65, 85, 0.5);
  }
  .jsm-code-title {
    font-size: 0.78rem;
    font-weight: 600;
    color: #e2e8f0;
    display: flex;
    align-items: center;
    gap: 8px;
  }
  .jsm-lang-badge {
    font-size: 0.65rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    padding: 2px 6px;
    border-radius: 5px;
    background: rgba(56, 189, 248, 0.14);
    color: var(--ts-primary);
  }
  .jsm-lang-badge.is-html { background: rgba(249, 115, 22, 0.16); color: #fdba74; }
  .jsm-lang-badge.is-js { background: rgba(234, 179, 8, 0.16); color: #fde047; }
  .jsm-lang-badge.is-css { background: rgba(168, 85, 247, 0.18); color: #d8b4fe; }
  .jsm-lang-badge.is-json { background: rgba(34, 197, 94, 0.16); color: #86efac; }
  .jsm-copy-btn {
    background: rgba(56, 189, 248, 0.12);
    border: 1px solid rgba(56, 189, 248, 0.3);
    color: var(--ts-primary);
    border-radius: 6px;
    padding: 4px 10px;
    font-size: 0.72rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
  }
  .jsm-copy-btn:hover {
    background: rgba(56, 189, 248, 0.24);
  }
  .jsm-copy-btn.is-copied {
    background: rgba(34, 197, 94, 0.2);
    border-color: rgba(34, 197, 94, 0.5);
    color: #4ade80;
  }
  .jsm-code-pre {
    margin: 0;
    padding: 13px 14px;
    overflow-x: auto;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
    font-size: 0.78rem;
    line-height: 1.55;
    color: #e2e8f0;
    tab-size: 2;
    white-space: pre;
  }
  .hl-comment { color: #64748b; font-style: italic; }
  .hl-tag { color: #38bdf8; }
  .hl-attr { color: #a5f3fc; }
  .hl-str { color: #86efac; }
  .hl-kw { color: #c084fc; font-weight: 600; }
  .hl-num { color: #fbbf24; }
  .hl-prop { color: #93c5fd; }

  .jsm-props-filter-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 12px;
    flex-wrap: wrap;
  }
  .jsm-props-filter-input {
    flex: 1;
    min-width: 220px;
    background: rgba(2, 6, 23, 0.75);
    border: 1px solid var(--ts-border);
    color: #e2e8f0;
    border-radius: 8px;
    padding: 7px 11px;
    font-size: 0.78rem;
  }
  .jsm-props-filter-input:focus {
    outline: none;
    border-color: var(--ts-primary);
  }
  .jsm-table-wrap {
    border: 1px solid var(--ts-border);
    border-radius: 10px;
    overflow-x: auto;
    background: rgba(2, 6, 23, 0.55);
    margin-bottom: 14px;
    scroll-margin-top: 12px;
  }
  .jsm-table-wrap:last-child {
    margin-bottom: 0;
  }
  .jsm-table-subtitle {
    padding: 9px 13px;
    font-size: 0.78rem;
    font-weight: 700;
    color: #e2e8f0;
    background: rgba(30, 41, 59, 0.68);
    border-bottom: 1px solid var(--ts-border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
  }
  .jsm-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.78rem;
  }
  .jsm-table th {
    text-align: left;
    padding: 8px 12px;
    color: var(--ts-muted);
    font-weight: 600;
    border-bottom: 1px solid var(--ts-border);
    background: rgba(15, 23, 42, 0.8);
    white-space: nowrap;
  }
  .jsm-table td {
    padding: 9px 12px;
    color: #e2e8f0;
    border-bottom: 1px solid rgba(51, 65, 85, 0.55);
    vertical-align: top;
    line-height: 1.5;
  }
  .jsm-table td:last-child {
    min-width: 260px;
  }
  .jsm-table tr:last-child td {
    border-bottom: none;
  }
  .jsm-mono-pill {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 0.73rem;
    background: rgba(56, 189, 248, 0.12);
    color: #7dd3fc;
    padding: 2px 6px;
    border-radius: 5px;
    white-space: nowrap;
    display: inline-block;
  }
  .jsm-attr-meta {
    margin-top: 4px;
    font-size: 0.7rem;
    color: #94a3b8;
    line-height: 1.35;
  }
  .jsm-opt-badge {
    display: inline-block;
    font-size: 0.68rem;
    padding: 1px 6px;
    border-radius: 999px;
    background: rgba(245, 158, 11, 0.14);
    color: #fbbf24;
  }
  .jsm-req-badge {
    display: inline-block;
    font-size: 0.68rem;
    padding: 1px 6px;
    border-radius: 999px;
    background: rgba(56, 189, 248, 0.14);
    color: var(--ts-primary);
  }
  .jsm-emit-badge {
    display: inline-block;
    font-size: 0.68rem;
    padding: 1px 6px;
    border-radius: 999px;
    background: rgba(34, 197, 94, 0.15);
    color: #4ade80;
  }
  .jsm-listen-badge {
    display: inline-block;
    font-size: 0.68rem;
    padding: 1px 6px;
    border-radius: 999px;
    background: rgba(168, 85, 247, 0.18);
    color: #d8b4fe;
  }
</style>

<!-- STAGE: GESTOR VISUAL DE MÓDULOS JS Y LIBRERÍAS -->
<div id="jsModulesSandboxView" style="display:none; flex-direction:column; flex:1; width:100%; align-self:stretch; min-height:0; overflow-y:auto; padding:22px; gap:18px; background:var(--ts-bg); border-radius:10px; border:1px solid var(--ts-border);">
  <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:16px 20px;">
    <div>
      <h2 style="font-size:1.1rem; font-weight:700; color:#fff; margin-bottom:4px;">📦 Módulos JavaScript y Librerías de Producción</h2>
      <p style="font-size:0.82rem; color:var(--ts-muted);">Activa únicamente lo que tu aplicación necesita. Las librerías desactivadas no se incluirán en el paquete de producción.</p>
    </div>
  </div>

  <!-- Librerías en App/Rsc/Library -->
  <div style="background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:16px 20px;">
    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px;">
      <h3 style="font-size:0.95rem; font-weight:700; color:#fff;">📚 Librerías Externas (<code style="color:var(--ts-primary);">loadLibraryJsConfiguration.php</code>)</h3>
      <span id="jsLibsBadge" style="font-size:0.78rem; color:var(--ts-muted);"></span>
    </div>
    <div id="jsLibrariesGrid" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); gap:12px;"></div>
  </div>

  <!-- Componentes JS -->
  <div style="background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:16px 20px;">
    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px;">
      <h3 style="font-size:0.95rem; font-weight:700; color:#fff;">🧩 Componentes Vanilla ES (<code style="color:var(--ts-primary);">jsConfig.json</code>)</h3>
      <span id="jsComponentsBadge" style="font-size:0.78rem; color:var(--ts-muted);"></span>
    </div>
    <div id="jsComponentsGrid" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(310px, 1fr)); gap:12px;"></div>
  </div>
</div>

<!-- MODAL DE DOCUMENTACIÓN Y EJEMPLOS FORMATEADOS -->
<div id="modalJsModuleDocs" class="ts-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="jsmModalTitle" onclick="if (event.target === this) closeJsModuleDocsModal();">
  <div class="jsm-modal-box">
    <div id="jsmModalHeader" class="jsm-modal-header"></div>
    <div id="jsmModalBody" class="jsm-modal-body"></div>
  </div>
</div>

<script>
  let __jsCatalogState = null;
  let __jsUsageState = null;
  let __jsDocsCodeBlocks = {};

  function formatBytesKb(bytes) {
    const b = Number(bytes || 0);
    if (b < 1024) return b + ' B';
    return (b / 1024).toFixed(2) + ' KB';
  }

  function escapeHtmlStudio(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function formatStudioInline(text) {
    const escaped = escapeHtmlStudio(text);
    return escaped
      .replace(/`([^`]+)`/g, '<code class="jsm-inline-code">$1</code>')
      .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
  }

  function formatStudioRichText(text) {
    const raw = String(text ?? '').trim();
    if (!raw) return '';
    const blocks = raw.split(/\n{2,}/);
    return blocks.map(block => {
      const lines = block.split(/\r?\n/).map(l => l.trim()).filter(Boolean);
      const isList = lines.length > 0 && lines.every(l => /^[-*•]\s+/.test(l));
      if (isList) {
        return `<ul class="jsm-rich-list">${lines.map(l => `<li>${formatStudioInline(l.replace(/^[-*•]\s+/, ''))}</li>`).join('')}</ul>`;
      }
      const listStartIdx = lines.findIndex(l => /^[-*•]\s+/.test(l));
      if (listStartIdx > 0) {
        const intro = lines.slice(0, listStartIdx).join(' ');
        const items = lines.slice(listStartIdx);
        return `<p class="jsm-rich-p">${formatStudioInline(intro)}</p><ul class="jsm-rich-list">${items.map(l => `<li>${formatStudioInline(l.replace(/^[-*•]\s+/, ''))}</li>`).join('')}</ul>`;
      }
      return `<p class="jsm-rich-p">${lines.map(formatStudioInline).join('<br>')}</p>`;
    }).join('');
  }

  function highlightCodeStudio(rawCode, lang) {
    const escaped = escapeHtmlStudio(rawCode);
    const kind = String(lang || 'js').toLowerCase();

    if (kind === 'html') {
      return escaped.replace(/(&lt;!--[\s\S]*?--&gt;)|(&lt;\/?[a-zA-Z0-9:-]+(?:\s+[\s\S]*?)?\/?&gt;)/g, (match, comment, tag) => {
        if (comment) {
          return `<span class="hl-comment">${comment}</span>`;
        }
        return tag.replace(/^(&lt;\/?[a-zA-Z0-9:-]+)([\s\S]*?)(\/?&gt;)$/, (_, open, attrs, close) => {
          const coloredAttrs = attrs.replace(/(\s+)([a-zA-Z0-9_:-]+)(\s*=\s*)(&quot;[^&]*?&quot;|'[^']*?')/g, '$1<span class="hl-attr">$2</span>$3<span class="hl-str">$4</span>');
          return `<span class="hl-tag">${open}</span>${coloredAttrs}<span class="hl-tag">${close}</span>`;
        });
      });
    }

    if (kind === 'css') {
      return escaped.replace(/(\/\*[\s\S]*?\*\/)|(&quot;(?:\\.|[^&])*?&quot;|'(?:\\.|[^'])*')|(--[a-zA-Z0-9_-]+)|([a-zA-Z-]+)(\s*:)|(\b\d+(?:\.\d+)?(?:px|rem|em|%|vh|vw|s|ms|deg)?\b|#[0-9a-fA-F]{3,8}\b)/g, (match, comment, str, cssVar, prop, colon, num) => {
        if (comment) return `<span class="hl-comment">${comment}</span>`;
        if (str) return `<span class="hl-str">${str}</span>`;
        if (cssVar) return `<span class="hl-attr">${cssVar}</span>`;
        if (prop) return `<span class="hl-prop">${prop}</span>${colon}`;
        if (num) return `<span class="hl-num">${num}</span>`;
        return match;
      });
    }

    if (kind === 'json') {
      return escaped.replace(/(&quot;(?:\\.|[^&])*?&quot;)(\s*:)?|\b(true|false|null)\b|(-?\d+(?:\.\d+)?)/g, (match, str, colon, boolVal, numVal) => {
        if (str) {
          return colon
            ? `<span class="hl-attr">${str}</span>${colon}`
            : `<span class="hl-str">${str}</span>`;
        }
        if (boolVal) return `<span class="hl-kw">${boolVal}</span>`;
        if (numVal) return `<span class="hl-num">${numVal}</span>`;
        return match;
      });
    }

    return escaped.replace(/(\/\/[^\n]*|\/\*[\s\S]*?\*\/)|(&quot;(?:\\.|[^&])*?&quot;|'(?:\\.|[^'])*'|`(?:\\.|[^`])*`)|\b(const|let|var|function|async|await|return|if|else|for|of|in|new|true|false|null|undefined|document|window|try|catch|throw|export|import|from)\b|\b(\d+(?:\.\d+)?)\b/g, (match, comment, str, kw, num) => {
      if (comment) return `<span class="hl-comment">${comment}</span>`;
      if (str) return `<span class="hl-str">${str}</span>`;
      if (kw) return `<span class="hl-kw">${kw}</span>`;
      if (num) return `<span class="hl-num">${num}</span>`;
      return match;
    });
  }

  function copyJsModuleCode(blockId, btnEl) {
    const rawText = __jsDocsCodeBlocks[blockId];
    if (typeof rawText !== 'string') return;

    const onCopied = () => {
      if (btnEl) {
        if (btnEl.__copyTimer) clearTimeout(btnEl.__copyTimer);
        btnEl.textContent = '✓ Copiado';
        btnEl.classList.add('is-copied');
        btnEl.__copyTimer = setTimeout(() => {
          btnEl.textContent = '📋 Copiar';
          btnEl.classList.remove('is-copied');
        }, 1500);
      }
      if (typeof showToast === 'function') {
        showToast('📋 Código copiado al portapapeles');
      }
    };

    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
      navigator.clipboard.writeText(rawText).then(onCopied).catch(() => fallbackCopyText(rawText, onCopied));
      return;
    }
    fallbackCopyText(rawText, onCopied);
  }

  function scrollJsModalToSection(sectionId, chipEl) {
    const bodyEl = document.getElementById('jsmModalBody');
    const target = document.getElementById(sectionId);
    if (!bodyEl || !target) return;

    document.querySelectorAll('#jsmAnchorNav .jsm-anchor-chip').forEach(ch => ch.classList.remove('is-active'));
    if (chipEl) chipEl.classList.add('is-active');

    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function filterJsModalProperties(query) {
    const q = String(query || '').toLowerCase().trim();
    const wraps = document.querySelectorAll('#jsmModalBody .jsm-table-wrap');
    let totalVisible = 0;

    wraps.forEach(wrap => {
      const rows = wrap.querySelectorAll('tbody tr');
      let wrapVisible = 0;
      rows.forEach(row => {
        const text = (row.dataset.filterText || row.textContent || '').toLowerCase();
        const match = !q || text.includes(q);
        row.style.display = match ? '' : 'none';
        if (match) {
          wrapVisible++;
          totalVisible++;
        }
      });
      wrap.style.display = (rows.length > 0 && wrapVisible === 0) ? 'none' : '';
    });

    const emptyNotice = document.getElementById('jsmPropsFilterEmpty');
    if (emptyNotice) {
      emptyNotice.style.display = (q && totalVisible === 0) ? 'block' : 'none';
    }
  }

  function fallbackCopyText(text, callback) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try {
      document.execCommand('copy');
      if (typeof callback === 'function') callback();
    } finally {
      document.body.removeChild(ta);
    }
  }

  function openJsModuleDocsModal(idx) {
    if (!__jsCatalogState || !__jsCatalogState.modules || !__jsCatalogState.modules[idx]) return;
    const mod = __jsCatalogState.modules[idx];
    const docs = mod.docs || {};
    const overlay = document.getElementById('modalJsModuleDocs');
    const headerEl = document.getElementById('jsmModalHeader');
    const bodyEl = document.getElementById('jsmModalBody');
    if (!overlay || !headerEl || !bodyEl) return;

    __jsDocsCodeBlocks = {};

    const isCore = mod.category === 'core';
    const statusLabel = mod.active
      ? `Activo (${mod.mode})`
      : (mod.mode === 'excluded' ? 'Excluido' : 'Inactivo');
    const statusStyle = mod.active
      ? 'background:rgba(34,197,94,0.16); color:#4ade80;'
      : 'background:rgba(148,163,184,0.15); color:var(--ts-muted);';

    const overrideBadge = mod.overridesFramework
      ? '<span style="font-size:0.7rem; background:rgba(245,158,11,0.18); color:#fcd34d; padding:2px 8px; border-radius:999px;" title="Este archivo en App/Public/Js/ reemplaza al módulo homónimo del framework">⚠ Sobrescribe módulo del framework</span>'
      : '';

    const requiresBadges = (docs.requires || mod.requires || []).map(req => (
      `<span style="font-size:0.7rem; background:rgba(192,132,252,0.16); color:#d8b4fe; padding:2px 8px; border-radius:999px;">Requiere: ${escapeHtmlStudio(req)}</span>`
    )).join('');

    const fullDesc = docs.fullDescription || mod.shortDescription || mod.description || 'Módulo JavaScript del framework.';
    const notes = Array.isArray(docs.notes) ? docs.notes : [];
    const examples = Array.isArray(docs.examples) ? docs.examples : [];
    const params = Array.isArray(docs.params) ? docs.params : [];
    const attrs = Array.isArray(docs.attributes) ? docs.attributes : [];
    const cssClasses = Array.isArray(docs.cssClasses) ? docs.cssClasses : [];
    const cssVars = Array.isArray(docs.cssVars) ? docs.cssVars : [];
    const methods = Array.isArray(docs.methods) ? docs.methods : [];
    const events = Array.isArray(docs.events) ? docs.events : [];

    const anchors = [
      { id: 'jsmSecSummary', label: 'Resumen', active: true },
    ];
    if (examples.length > 0 || docs.jsConfigSnippet) {
      anchors.push({ id: 'jsmSecExamples', label: `Ejemplos (${examples.length})` });
    }
    if (attrs.length > 0) anchors.push({ id: 'jsmTblAttrs', label: `Atributos (${attrs.length})` });
    if (cssClasses.length > 0) anchors.push({ id: 'jsmTblCss', label: `Clases CSS (${cssClasses.length})` });
    if (cssVars.length > 0) anchors.push({ id: 'jsmTblCssVars', label: `Variables CSS (${cssVars.length})` });
    if (params.length > 0) anchors.push({ id: 'jsmTblParams', label: `Parámetros (${params.length})` });
    if (methods.length > 0) anchors.push({ id: 'jsmTblMethods', label: `API JS (${methods.length})` });
    if (events.length > 0) anchors.push({ id: 'jsmTblEvents', label: `Eventos (${events.length})` });

    const anchorsHtml = anchors.map(a => (
      `<button type="button" class="jsm-anchor-chip ${a.active ? 'is-active' : ''}" onclick="scrollJsModalToSection('${a.id}', this)">${escapeHtmlStudio(a.label)}</button>`
    )).join('');

    headerEl.innerHTML = `
      <div class="jsm-modal-header-top">
        <div>
          <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <h3 id="jsmModalTitle" style="margin:0; font-size:1.12rem; font-weight:700; color:#fff;">${escapeHtmlStudio(mod.module)}</h3>
            <span style="font-size:0.72rem; font-family:monospace; color:var(--ts-muted);">${escapeHtmlStudio(mod.file)} · ${formatBytesKb(mod.sizeBytes)}</span>
          </div>
          <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:7px;">
            <span style="font-size:0.7rem; background:rgba(56,189,248,0.14); color:var(--ts-primary); padding:2px 8px; border-radius:999px;">${isCore ? 'Core' : escapeHtmlStudio(mod.source)}</span>
            <span style="font-size:0.7rem; ${statusStyle} padding:2px 8px; border-radius:999px;">${escapeHtmlStudio(statusLabel)}</span>
            ${overrideBadge}
            ${requiresBadges}
          </div>
        </div>
        <button type="button" class="jsm-modal-close" aria-label="Cerrar documentación" onclick="closeJsModuleDocsModal()">✕</button>
      </div>
      <nav id="jsmAnchorNav" class="jsm-anchor-nav" aria-label="Navegación rápida de documentación">
        ${anchorsHtml}
      </nav>
    `;

    const renderCodeCard = (blockId, title, lang, rawCode, desc = '') => {
      __jsDocsCodeBlocks[blockId] = String(rawCode ?? '');
      const kind = String(lang || 'js').toLowerCase();
      const highlighted = highlightCodeStudio(rawCode, kind);
      const descHtml = desc ? `<div class="jsm-code-desc">${formatStudioInline(desc)}</div>` : '';
      return `
        <div class="jsm-code-card">
          <div class="jsm-code-head">
            <div class="jsm-code-title">
              <span class="jsm-lang-badge is-${escapeHtmlStudio(kind)}">${escapeHtmlStudio(kind)}</span>
              <span>${escapeHtmlStudio(title)}</span>
            </div>
            <button type="button" class="jsm-copy-btn" onclick="copyJsModuleCode('${escapeHtmlStudio(blockId)}', this)">📋 Copiar</button>
          </div>
          ${descHtml}
          <pre class="jsm-code-pre"><code>${highlighted}</code></pre>
        </div>
      `;
    };

    let examplesHtml = examples.map((ex, exIdx) => (
      renderCodeCard(`ex_${idx}_${exIdx}`, ex.title || `Ejemplo ${exIdx + 1}`, ex.lang || 'html', ex.code || '', ex.description || '')
    )).join('');

    if (examples.length === 0) {
      examplesHtml += `
        <div style="background:rgba(56,189,248,0.08); border:1px solid rgba(56,189,248,0.22); border-radius:10px; padding:11px 14px; font-size:0.8rem; color:#cbd5e1; line-height:1.5; margin-bottom:10px;">
          ⚙️ <strong>Activación automática por configuración:</strong> este módulo no requiere un bloque HTML especial de ejemplo; al mantenerlo activo en <code class="jsm-inline-code">jsConfig.json</code> se ejecuta automáticamente según el comportamiento descrito en el resumen.
        </div>
      `;
    }

    if (docs.jsConfigSnippet) {
      examplesHtml += renderCodeCard(`cfg_${idx}`, 'Configuración en jsConfig.json', 'json', docs.jsConfigSnippet);
    }

    if (!examplesHtml) {
      examplesHtml = '<div style="font-size:0.82rem; color:var(--ts-muted);">Este módulo funciona automáticamente sin ejemplos adicionales requeridos.</div>';
    }

    let propsHtml = '';
    const totalProps = attrs.length + cssClasses.length + cssVars.length + params.length + methods.length + events.length;

    if (totalProps >= 8) {
      propsHtml += `
        <div class="jsm-props-filter-bar">
          <input type="search" id="jsmPropsFilterInput" class="jsm-props-filter-input" placeholder="Filtrar atributos, clases, variables CSS, métodos o eventos..." oninput="filterJsModalProperties(this.value)">
          <span style="font-size:0.74rem; color:var(--ts-muted);">${totalProps} propiedades documentadas</span>
        </div>
      `;
    }

    if (attrs.length > 0) {
      propsHtml += `
        <div id="jsmTblAttrs" class="jsm-table-wrap">
          <div class="jsm-table-subtitle"><span>🏷️ Atributos HTML (data-* y nativos)</span><span style="font-size:0.7rem; color:var(--ts-muted);">${attrs.length}</span></div>
          <table class="jsm-table">
            <thead>
              <tr>
                <th>Atributo</th>
                <th>Uso</th>
                <th>Descripción</th>
              </tr>
            </thead>
            <tbody>
              ${attrs.map(a => {
                const metaParts = [];
                if (a.values) metaParts.push(`Valores: <code class="jsm-inline-code">${escapeHtmlStudio(a.values)}</code>`);
                if (a.default) metaParts.push(`Defecto: <code class="jsm-inline-code">${escapeHtmlStudio(a.default)}</code>`);
                const metaHtml = metaParts.length > 0 ? `<div class="jsm-attr-meta">${metaParts.join(' · ')}</div>` : '';
                return `
                  <tr>
                    <td><span class="jsm-mono-pill">${escapeHtmlStudio(a.name)}</span>${metaHtml}</td>
                    <td>${a.optional ? '<span class="jsm-opt-badge">Opcional</span>' : '<span class="jsm-req-badge">Configurable</span>'}</td>
                    <td>${formatStudioInline(a.description || 'Atributo HTML soportado por el componente.')}</td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    if (cssClasses.length > 0) {
      propsHtml += `
        <div id="jsmTblCss" class="jsm-table-wrap">
          <div class="jsm-table-subtitle"><span>🎨 Clases CSS activadoras y modificadoras</span><span style="font-size:0.7rem; color:var(--ts-muted);">${cssClasses.length}</span></div>
          <table class="jsm-table">
            <thead>
              <tr>
                <th>Selector</th>
                <th>Descripción</th>
              </tr>
            </thead>
            <tbody>
              ${cssClasses.map(c => `
                <tr>
                  <td><span class="jsm-mono-pill">${escapeHtmlStudio(c.selector)}</span></td>
                  <td>${formatStudioInline(c.description || '—')}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    if (cssVars.length > 0) {
      propsHtml += `
        <div id="jsmTblCssVars" class="jsm-table-wrap">
          <div class="jsm-table-subtitle"><span>🎛️ Variables CSS sobrescribibles (--*)</span><span style="font-size:0.7rem; color:var(--ts-muted);">${cssVars.length}</span></div>
          <table class="jsm-table">
            <thead>
              <tr>
                <th>Variable</th>
                <th>Defecto</th>
                <th>Descripción</th>
              </tr>
            </thead>
            <tbody>
              ${cssVars.map(v => `
                <tr>
                  <td><span class="jsm-mono-pill">${escapeHtmlStudio(v.name)}</span></td>
                  <td>${v.default ? `<code style="color:#fde68a;">${escapeHtmlStudio(v.default)}</code>` : '<span style="color:var(--ts-muted);">—</span>'}</td>
                  <td>${formatStudioInline(v.description || '—')}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    if (params.length > 0) {
      propsHtml += `
        <div id="jsmTblParams" class="jsm-table-wrap">
          <div class="jsm-table-subtitle"><span>⚙️ Parámetros de inicialización (jsConfig.json / JS)</span><span style="font-size:0.7rem; color:var(--ts-muted);">${params.length}</span></div>
          <table class="jsm-table">
            <thead>
              <tr>
                <th>Parámetro</th>
                <th>Tipo</th>
                <th>Defecto</th>
                <th>Requisito</th>
                <th>Descripción</th>
              </tr>
            </thead>
            <tbody>
              ${params.map(p => `
                <tr>
                  <td><span class="jsm-mono-pill">${escapeHtmlStudio(p.name)}</span></td>
                  <td><code style="color:#c4b5fd;">${escapeHtmlStudio(p.type || 'any')}</code></td>
                  <td>${p.default ? `<code style="color:#fde68a;">${escapeHtmlStudio(p.default)}</code>` : '<span style="color:var(--ts-muted);">—</span>'}</td>
                  <td>${p.optional ? '<span class="jsm-opt-badge">Opcional</span>' : '<span class="jsm-req-badge">Requerido</span>'}</td>
                  <td>${formatStudioInline(p.description || '—')}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    if (methods.length > 0) {
      propsHtml += `
        <div id="jsmTblMethods" class="jsm-table-wrap">
          <div class="jsm-table-subtitle"><span>🔧 API y Métodos JavaScript</span><span style="font-size:0.7rem; color:var(--ts-muted);">${methods.length}</span></div>
          <table class="jsm-table">
            <thead>
              <tr>
                <th>Firma / Método</th>
                <th>Descripción</th>
              </tr>
            </thead>
            <tbody>
              ${methods.map(m => `
                <tr>
                  <td><span class="jsm-mono-pill">${escapeHtmlStudio(m.signature)}</span></td>
                  <td>${formatStudioInline(m.description || '—')}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    if (events.length > 0) {
      propsHtml += `
        <div id="jsmTblEvents" class="jsm-table-wrap">
          <div class="jsm-table-subtitle"><span>⚡ Eventos (CustomEvent emitidos y escuchados)</span><span style="font-size:0.7rem; color:var(--ts-muted);">${events.length}</span></div>
          <table class="jsm-table">
            <thead>
              <tr>
                <th>Evento</th>
                <th>Dirección</th>
                <th>Descripción</th>
              </tr>
            </thead>
            <tbody>
              ${events.map(ev => `
                <tr>
                  <td><span class="jsm-mono-pill">${escapeHtmlStudio(ev.name)}</span></td>
                  <td>${ev.direction === 'escucha' ? '<span class="jsm-listen-badge">Escucha</span>' : '<span class="jsm-emit-badge">Emite</span>'}</td>
                  <td>${formatStudioInline(ev.description || '—')}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    if (totalProps >= 8) {
      propsHtml += `<div id="jsmPropsFilterEmpty" style="display:none; padding:12px 14px; border:1px dashed var(--ts-border); border-radius:8px; font-size:0.8rem; color:var(--ts-muted);">Ninguna propiedad coincide con el filtro ingresado.</div>`;
    }

    if (!propsHtml) {
      const reqList = Array.isArray(docs.requires || mod.requires) ? (docs.requires || mod.requires) : [];
      const reqText = reqList.length > 0
        ? ` Trabaja en coordinación con <strong>${reqList.map(escapeHtmlStudio).join(', ')}</strong>.`
        : '';
      propsHtml = `
        <div style="background:rgba(30,41,59,0.55); border:1px dashed var(--ts-border); border-radius:10px; padding:14px 16px; font-size:0.82rem; color:#cbd5e1; line-height:1.55;">
          ⚙️ <strong>Activación automática · Sin atributos ni clases CSS requeridas:</strong> no es necesario configurar atributos HTML ni parámetros extra para que este módulo funcione; basta con mantenerlo activo en <code class="jsm-inline-code">jsConfig.json</code>.${reqText} Consulta <strong>Qué hace y cómo funciona</strong> para ver su flujo interno.
        </div>
      `;
    }

    const overrideAlertHtml = mod.overridesFramework
      ? `
        <div style="background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.35); border-radius:10px; padding:10px 13px; font-size:0.79rem; color:#fde68a; line-height:1.5; margin-bottom:10px;">
          ⚠️ <strong>Módulo sobrescrito por la aplicación:</strong> existe un archivo con el mismo nombre en <code class="jsm-inline-code">App/Public/Js/${escapeHtmlStudio(mod.file)}</code> que reemplaza al módulo estándar del framework en este proyecto.
        </div>
      `
      : '';

    const notesHtml = notes.length > 0
      ? `
        <div class="jsm-notes-box">
          <div class="jsm-notes-title">💡 Notas clave y prioridad CSS</div>
          <ul class="jsm-notes-list">
            ${notes.map(n => `<li>${formatStudioInline(n)}</li>`).join('')}
          </ul>
        </div>
      `
      : '';

    bodyEl.innerHTML = `
      <section id="jsmSecSummary" class="jsm-modal-section">
        <h4 class="jsm-section-title">📖 Qué hace y cómo funciona</h4>
        <div class="jsm-summary-card">
          ${overrideAlertHtml}
          ${formatStudioRichText(fullDesc)}
          ${notesHtml}
        </div>
      </section>
      <section id="jsmSecExamples" class="jsm-modal-section">
        <h4 class="jsm-section-title">🧩 Cómo aplicar en la vista</h4>
        ${examplesHtml}
      </section>
      <section id="jsmSecProps" class="jsm-modal-section">
        <h4 class="jsm-section-title">📋 Propiedades, Atributos, API y Eventos</h4>
        ${propsHtml}
      </section>
    `;

    if (typeof window.FloatingScroll !== 'undefined' && typeof window.FloatingScroll.detach === 'function') {
      window.FloatingScroll.detach(bodyEl);
    }
    bodyEl.scrollTop = 0;
    overlay.classList.add('open');
  }

  function closeJsModuleDocsModal() {
    const overlay = document.getElementById('modalJsModuleDocs');
    const bodyEl = document.getElementById('jsmModalBody');
    if (bodyEl && typeof window.FloatingScroll !== 'undefined' && typeof window.FloatingScroll.detach === 'function') {
      window.FloatingScroll.detach(bodyEl);
    }
    if (overlay) {
      overlay.classList.remove('open');
    }
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      const overlay = document.getElementById('modalJsModuleDocs');
      if (overlay && overlay.classList.contains('open')) {
        closeJsModuleDocsModal();
      }
    }
  });

  async function loadJsModulesCatalog(forceRefresh = false) {
    if (__jsCatalogState && !forceRefresh) {
      renderJsModulesStage();
      return;
    }
    try {
      const res = await fetch('/_frame/studio/js-catalog');
      const data = await res.json();
      if (!data.success) {
        showToast('❌ ' + (data.message || 'No se pudo cargar el catálogo JS'));
        return;
      }
      __jsCatalogState = data.catalog;
      __jsUsageState = data.usage;
      const priInput = document.getElementById('jsModPriorityInput');
      const excInput = document.getElementById('jsModExcludeInput');
      if (priInput) priInput.value = (__jsCatalogState.jsConfig.priority || []).join(', ');
      if (excInput) excInput.value = (__jsCatalogState.jsConfig.exclude || []).join(', ');
      renderJsModulesStage();
    } catch (e) {
      showToast('❌ Error de red cargando módulos JS');
    }
  }

  async function detectJsUsage(notify = true) {
    try {
      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const res = await fetch('/_frame/studio/js-detect', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
        },
        body: JSON.stringify({})
      });
      const data = await res.json();
      if (data.success) {
        __jsUsageState = data.usage;
        renderJsModulesStage();
        if (notify) {
          showToast(`🔍 Escaneados ${data.usage.scannedFiles} archivo(s). Ahorro potencial: ${formatBytesKb(data.usage.estimatedSavingsBytes)}`);
        }
      }
    } catch (e) {
      showToast('❌ Error al escanear el proyecto');
    }
  }

  function applyRecommendedJsModules() {
    if (!__jsCatalogState || !__jsUsageState) {
      loadJsModulesCatalog(true);
      return;
    }
    const compUsage = __jsUsageState.components || {};
    const libUsage = __jsUsageState.libraries || {};

    (__jsCatalogState.modules || []).forEach(mod => {
      if (mod.category === 'core') {
        mod.active = true;
        mod.mode = 'priority';
        return;
      }
      const u = compUsage[mod.module] || {};
      const scope = u.scope || mod.scope || 'local';
      const isGlobalOrHybrid = (scope === 'global' || scope === 'hybrid');
      const keepGlobal = isGlobalOrHybrid && (!!u.activeGlobal || (!!mod.active && mod.module !== 'floatingScroll'));
      const used = !!u.used || keepGlobal;

      mod.active = used;
      if (used && (mod.mode === 'inactive' || mod.mode === 'excluded')) {
        mod.mode = 'defer';
      } else if (!used) {
        mod.mode = 'inactive';
      }
    });

    (__jsCatalogState.libraries || []).forEach(lib => {
      const u = libUsage[lib.name];
      if (u) {
        lib.active = !!u.used;
      }
    });

    renderJsModulesStage();
    showToast('⚡ Recomendación aplicada (módulos globales y dependencias preservados). Revisa y presiona Guardar.');
  }

  function toggleJsLib(idx, checked) {
    if (__jsCatalogState && __jsCatalogState.libraries[idx]) {
      __jsCatalogState.libraries[idx].active = !!checked;
      renderJsModulesSummary();
    }
  }

  function toggleJsModActive(idx, checked) {
    if (!__jsCatalogState || !__jsCatalogState.modules[idx]) return;
    const mod = __jsCatalogState.modules[idx];
    mod.active = !!checked;
    if (checked) {
      if (mod.mode === 'inactive' || mod.mode === 'excluded') {
        mod.mode = mod.category === 'core' ? 'priority' : 'defer';
      }
    } else {
      mod.mode = 'inactive';
    }
    renderJsModulesStage();
  }

  function changeJsModMode(idx, mode) {
    if (!__jsCatalogState || !__jsCatalogState.modules[idx]) return;
    const mod = __jsCatalogState.modules[idx];
    mod.mode = mode;
    mod.active = (mode === 'defer' || mode === 'async' || mode === 'priority');
    renderJsModulesSummary();
  }

  function formatJsModArgsInput(args) {
    if (!Array.isArray(args) || args.length === 0) return '';
    return args.map(val => {
      if (val === null) return 'null';
      if (typeof val === 'boolean' || typeof val === 'number') return String(val);
      if (typeof val === 'object') return JSON.stringify(val);
      const s = String(val);
      if (s === '' || /^(true|false|null|-?\d+(?:\.\d+)?)$/.test(s) || /[,{}\[\]"']/.test(s)) {
        return JSON.stringify(s);
      }
      return s;
    }).join(', ');
  }

  function parseJsModArgsToken(rawToken) {
    const tok = String(rawToken || '').trim();
    if (!tok) return undefined;
    if (tok === 'true') return true;
    if (tok === 'false') return false;
    if (tok === 'null') return null;
    if (/^-?\d+(?:\.\d+)?$/.test(tok)) return Number(tok);
    if ((tok.startsWith('{') && tok.endsWith('}')) || (tok.startsWith('[') && tok.endsWith(']')) || (tok.startsWith('"') && tok.endsWith('"'))) {
      try {
        return JSON.parse(tok);
      } catch (_) {}
    }
    if (tok.startsWith("'") && tok.endsWith("'") && tok.length >= 2) {
      return tok.slice(1, -1);
    }
    return tok;
  }

  function parseJsModArgsInput(rawArgs) {
    const text = String(rawArgs || '').trim();
    if (!text) return [];
    if (text.startsWith('[') && text.endsWith(']')) {
      try {
        const parsedArr = JSON.parse(text);
        if (Array.isArray(parsedArr)) return parsedArr;
      } catch (_) {}
    }
    const tokens = [];
    let current = '';
    let depthBrace = 0;
    let depthBracket = 0;
    let quote = null;
    let escaped = false;
    for (let i = 0; i < text.length; i++) {
      const ch = text[i];
      if (escaped) {
        current += ch;
        escaped = false;
        continue;
      }
      if (ch === '\\' && quote) {
        current += ch;
        escaped = true;
        continue;
      }
      if (quote) {
        current += ch;
        if (ch === quote) quote = null;
        continue;
      }
      if (ch === '"' || ch === "'") {
        quote = ch;
        current += ch;
        continue;
      }
      if (ch === '{') depthBrace++;
      else if (ch === '}' && depthBrace > 0) depthBrace--;
      else if (ch === '[') depthBracket++;
      else if (ch === ']' && depthBracket > 0) depthBracket--;
      if (ch === ',' && depthBrace === 0 && depthBracket === 0) {
        const val = parseJsModArgsToken(current);
        if (val !== undefined) tokens.push(val);
        current = '';
        continue;
      }
      current += ch;
    }
    const lastVal = parseJsModArgsToken(current);
    if (lastVal !== undefined) tokens.push(lastVal);
    return tokens;
  }

  function changeJsModArgs(idx, rawArgs) {
    if (!__jsCatalogState || !__jsCatalogState.modules[idx]) return;
    __jsCatalogState.modules[idx].args = parseJsModArgsInput(rawArgs);
  }

  function renderJsModulesSummary() {
    if (!__jsCatalogState) return;
    const mods = __jsCatalogState.modules || [];
    const activeMods = mods.filter(m => m.active);
    const activeBytes = activeMods.reduce((acc, m) => acc + Number(m.sizeBytes || 0), 0);
    const totalBytes = mods.reduce((acc, m) => acc + Number(m.sizeBytes || 0), 0);
    const savings = __jsUsageState ? Number(__jsUsageState.estimatedSavingsBytes || 0) : 0;

    const badge = document.getElementById('jsModulesCountBadge');
    if (badge) badge.textContent = `${activeMods.length}/${mods.length} activos`;

    const topBadge = document.getElementById('jsTopSummaryBadge');
    if (topBadge) topBadge.textContent = `${activeMods.length}/${mods.length} activos · ${formatBytesKb(activeBytes)}`;

    const box = document.getElementById('jsModulesSummaryBox');
    if (box) {
      box.innerHTML = `
        <div><strong>Módulos activos:</strong> ${activeMods.length} de ${mods.length}</div>
        <div><strong>Fuente activa:</strong> ${formatBytesKb(activeBytes)} / ${formatBytesKb(totalBytes)}</div>
        <div><strong>Bundle actual (js.min.js):</strong> ${formatBytesKb(__jsCatalogState.stats?.minifiedBytes || 0)}</div>
        <div><strong>Ahorro sugerido:</strong> <span style="color:var(--ts-success);">${formatBytesKb(savings)}</span></div>
      `;
    }
  }

  function renderJsModulesStage() {
    if (!__jsCatalogState) return;
    renderJsModulesSummary();

    const libsGrid = document.getElementById('jsLibrariesGrid');
    const libs = __jsCatalogState.libraries || [];
    const libUsage = __jsUsageState?.libraries || {};
    if (libsGrid) {
      libsGrid.innerHTML = libs.map((lib, idx) => {
        const u = libUsage[lib.name] || { used: false, matches: 0 };
        const badgeHtml = u.used
          ? `<span style="font-size:0.7rem; background:rgba(34,197,94,0.16); color:#4ade80; padding:2px 7px; border-radius:999px;">Detectada (${u.matches})</span>`
          : `<span style="font-size:0.7rem; background:rgba(148,163,184,0.15); color:var(--ts-muted); padding:2px 7px; border-radius:999px;">Sin uso detectado</span>`;
        return `
          <div style="background:var(--ts-bg); border:1px solid ${lib.active ? 'var(--ts-primary)' : 'var(--ts-border)'}; border-radius:10px; padding:12px; display:flex; flex-direction:column; gap:8px;">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
              <strong style="color:#fff; font-size:0.92rem;">${escapeHtmlStudio(lib.name)}</strong>
              <label style="display:flex; align-items:center; gap:6px; font-size:0.8rem; cursor:pointer;">
                <input type="checkbox" ${lib.active ? 'checked' : ''} onchange="toggleJsLib(${idx}, this.checked)">
                <span>${lib.active ? 'Activa' : 'Inactiva'}</span>
              </label>
            </div>
            <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
              ${badgeHtml}
              <span style="font-size:0.72rem; color:var(--ts-muted);">${lib.filesCount} archivos · ${formatBytesKb(lib.sizeBytes)}</span>
            </div>
          </div>
        `;
      }).join('');
    }
    const libsBadge = document.getElementById('jsLibsBadge');
    if (libsBadge) libsBadge.textContent = `${libs.filter(l => l.active).length}/${libs.length} activas`;

    const search = (document.getElementById('jsModSearchInput')?.value || '').toLowerCase().trim();
    const filter = document.getElementById('jsModFilterSelect')?.value || 'all';
    const compUsage = __jsUsageState?.components || {};
    const modsGrid = document.getElementById('jsComponentsGrid');
    const compBadge = document.getElementById('jsComponentsBadge');

    if (modsGrid) {
      let visibleCount = 0;
      const cards = (__jsCatalogState.modules || []).map((mod, idx) => {
        const u = compUsage[mod.module] || { used: false, reason: '' };
        const docs = mod.docs || {};
        const shortDesc = mod.shortDescription || mod.description || '';
        const searchHaystack = [
          mod.module,
          mod.file,
          shortDesc,
          docs.fullDescription || '',
          ...(docs.attributes || []).map(a => a.name || ''),
          ...(docs.cssClasses || []).map(c => c.selector || ''),
          ...(docs.cssVars || []).map(v => v.name || ''),
          ...(docs.methods || []).map(m => m.signature || ''),
          ...(docs.events || []).map(e => e.name || ''),
          ...(docs.params || []).map(p => p.name || '')
        ].join(' ').toLowerCase();

        if (search && !searchHaystack.includes(search)) {
          return '';
        }
        if (filter === 'active' && !mod.active) return '';
        if (filter === 'used' && !u.used) return '';
        if (filter === 'unused' && u.used) return '';
        visibleCount++;

        const isCore = mod.category === 'core';
        const exCount = Array.isArray(docs.examples) ? docs.examples.length : 0;
        const propsCount = (Array.isArray(docs.params) ? docs.params.length : 0)
          + (Array.isArray(docs.attributes) ? docs.attributes.length : 0)
          + (Array.isArray(docs.cssClasses) ? docs.cssClasses.length : 0)
          + (Array.isArray(docs.cssVars) ? docs.cssVars.length : 0)
          + (Array.isArray(docs.methods) ? docs.methods.length : 0)
          + (Array.isArray(docs.events) ? docs.events.length : 0);
        const docsBadge = (exCount > 0 || propsCount > 0)
          ? `<span class="jsm-docs-count">${exCount} ej · ${propsCount} props</span>`
          : `<span class="jsm-docs-count" style="opacity:0.78;">Uso automático</span>`;

        const usageKind = u.usageKind || (u.used ? 'local_detected' : 'unused');
        const scope = u.scope || mod.scope || (isCore ? 'core' : 'local');
        const filesTip = Array.isArray(u.files) && u.files.length
          ? `${u.reason || ''}\nArchivos: ${u.files.join(', ')}`
          : (u.reason || '');

        let usagePill = '';
        if (usageKind === 'core') {
          usagePill = `<span style="font-size:0.68rem; background:rgba(34,197,94,0.16); color:#4ade80; padding:2px 6px; border-radius:999px;" title="${escapeHtmlStudio(filesTip)}">Requerido</span>`;
        } else if (usageKind === 'global_and_local') {
          usagePill = `<span style="font-size:0.68rem; background:rgba(16,185,129,0.18); color:#34d399; padding:2px 6px; border-radius:999px;" title="${escapeHtmlStudio(filesTip)}">Global + Local (${u.localMatches || 0})</span>`;
        } else if (usageKind === 'global_active') {
          usagePill = `<span style="font-size:0.68rem; background:rgba(56,189,248,0.16); color:#38bdf8; padding:2px 6px; border-radius:999px;" title="${escapeHtmlStudio(filesTip)}">Global activo</span>`;
        } else if (usageKind === 'dependency') {
          usagePill = `<span style="font-size:0.68rem; background:rgba(168,85,247,0.18); color:#c084fc; padding:2px 6px; border-radius:999px;" title="${escapeHtmlStudio(filesTip)}">Dependencia (${(u.requiredBy || []).length})</span>`;
        } else if (u.used) {
          usagePill = `<span style="font-size:0.68rem; background:rgba(34,197,94,0.16); color:#4ade80; padding:2px 6px; border-radius:999px;" title="${escapeHtmlStudio(filesTip)}">En uso (${u.localMatches || 0})</span>`;
        } else if (scope === 'global') {
          usagePill = `<span style="font-size:0.68rem; background:rgba(148,163,184,0.15); color:var(--ts-muted); padding:2px 6px; border-radius:999px;" title="${escapeHtmlStudio(filesTip)}">Global disponible</span>`;
        } else {
          usagePill = `<span style="font-size:0.68rem; background:rgba(245,158,11,0.15); color:#fbbf24; padding:2px 6px; border-radius:999px;" title="${escapeHtmlStudio(filesTip)}">Sin uso</span>`;
        }
        const sourcePill = `<span style="font-size:0.68rem; background:rgba(56,189,248,0.12); color:var(--ts-primary); padding:2px 6px; border-radius:999px;">${isCore ? 'Core' : escapeHtmlStudio(mod.source)}</span>`;
        const overrideCardPill = mod.overridesFramework
          ? `<span style="font-size:0.68rem; background:rgba(245,158,11,0.16); color:#fcd34d; padding:2px 6px; border-radius:999px;" title="Reemplaza al módulo homónimo del framework">Sobrescribe base</span>`
          : '';

        return `
          <div class="jsm-card ${mod.active ? 'is-active' : ''}">
            <div style="display:flex; flex-direction:column; gap:8px;">
              <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                <div>
                  <div style="font-weight:700; color:#fff; font-size:0.9rem;">${escapeHtmlStudio(mod.module)}</div>
                  <div style="font-size:0.72rem; color:var(--ts-muted); font-family:monospace;">${escapeHtmlStudio(mod.file)} · ${formatBytesKb(mod.sizeBytes)}</div>
                </div>
                <input type="checkbox" ${mod.active ? 'checked' : ''} ${isCore ? 'disabled title="Requerido por el núcleo"' : ''} onchange="toggleJsModActive(${idx}, this.checked)">
              </div>
              <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                ${sourcePill}
                ${usagePill}
                ${overrideCardPill}
              </div>
              <div class="jsm-desc" title="${escapeHtmlStudio(shortDesc)}">
                ${escapeHtmlStudio(shortDesc || u.reason || 'Módulo JavaScript del proyecto')}
              </div>
            </div>
            <div class="jsm-card-footer">
              ${isCore ? '' : `
              <div style="display:grid; grid-template-columns:100px 1fr; gap:6px; align-items:center;">
                <select class="ts-input-text" style="padding:4px 6px; font-size:0.74rem;" onchange="changeJsModMode(${idx}, this.value)">
                  <option value="defer" ${mod.mode === 'defer' ? 'selected' : ''}>defer</option>
                  <option value="async" ${mod.mode === 'async' ? 'selected' : ''}>async</option>
                  <option value="inactive" ${mod.mode === 'inactive' ? 'selected' : ''}>inactivo</option>
                </select>
                <input type="text" class="ts-input-text" style="padding:4px 8px; font-size:0.74rem; font-family:monospace;" placeholder="args (ej: 8, color2, {&quot;autoHide&quot;:true})" value="${escapeHtmlStudio(formatJsModArgsInput(mod.args || []))}" oninput="changeJsModArgs(${idx}, this.value)">
              </div>`}
              <button type="button" class="jsm-docs-btn" onclick="openJsModuleDocsModal(${idx})">
                <span>📖 Ejemplos y Props</span>
                ${docsBadge}
              </button>
            </div>
          </div>
        `;
      }).join('');
      modsGrid.innerHTML = cards || '<div style="color:var(--ts-muted); font-size:0.85rem;">No hay módulos que coincidan con el filtro.</div>';
      if (compBadge) compBadge.textContent = `${visibleCount} mostrados`;
    }
    if (typeof syncStudioFloatingScrolls === 'function') {
      requestAnimationFrame(syncStudioFloatingScrolls);
    }
  }

  async function saveJsModulesConfig() {
    if (!__jsCatalogState) return;
    const priRaw = document.getElementById('jsModPriorityInput')?.value || '';
    const excRaw = document.getElementById('jsModExcludeInput')?.value || '';

    const priority = priRaw.split(',').map(s => s.trim()).filter(Boolean);
    const exclude = excRaw.split(',').map(s => s.trim()).filter(Boolean);
    const defer = {};
    const asyncMods = {};

    (__jsCatalogState.modules || []).forEach(mod => {
      if (!mod.active || mod.category === 'core') return;
      if (mod.mode === 'async') {
        asyncMods[mod.module] = mod.args || [];
      } else {
        defer[mod.module] = mod.args || [];
      }
    });

    const libraries = (__jsCatalogState.libraries || []).filter(l => l.active).map(l => l.name);

    try {
      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const res = await fetch('/_frame/studio/js-save', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
        },
        body: JSON.stringify({ priority, exclude, defer, async: asyncMods, libraries })
      });
      const data = await res.json();
      if (data.success) {
        showToast(`✅ ${data.message} (${formatBytesKb(data.minifiedBytes || 0)})`);
        loadJsModulesCatalog(true);
      } else {
        showToast('❌ ' + (data.message || 'No se pudo guardar'));
      }
    } catch (e) {
      showToast('❌ Error de red al guardar módulos JS');
    }
  }
</script>
