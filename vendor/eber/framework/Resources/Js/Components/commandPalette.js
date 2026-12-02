/**
 * Paleta de comandos rápida (Command Palette) activada por `Ctrl+K` / `Cmd+K`
 * o disparadores `[data-command-open]`, con búsqueda en vivo y navegación por teclado.
 *
 * @function commandPalette
 * @description Inicializa la paleta de comandos `.fme-command-palette` / `[data-command-palette]` con atajo `Ctrl+K`/`Cmd+K`.
 *
 * @example
 * // HTML - Paleta declarativa con botón disparador y comandos
 * <button type="button" data-command-open>Buscar comando (Ctrl+K)</button>
 * <div class="fme-command-palette hidden" data-command-palette>
 *   <div data-command-item data-href="/dashboard" data-keywords="inicio panel">Ir al Panel</div>
 *   <div data-command-item data-action="toggle-theme" data-keywords="oscuro claro">Cambiar Tema</div>
 * </div>
 *
 * @css .fme-command-palette - Contenedor fuente de comandos
 * @css .fme-command-overlay - Modal overlay de la paleta (generado)
 * @attribute data-command-palette - Activa la paleta de comandos
 * @attribute data-command-open - Abre la paleta al hacer clic
 * @attribute data-command-item - Define cada acción disponible (`data-href`, `data-action`, `data-keywords`, `data-group`)
 *
 * @returns {void}
 */
export function commandPalette() {
  if (typeof document === 'undefined') return;
  if (window.__fmeCommandPaletteBound) return;
  window.__fmeCommandPaletteBound = true;

  let overlayEl = null;
  let previousFocus = null;
  let previousOverflow = '';

  function collectCommands(root) {
    const commands = [];
    if (!root) return commands;

    const jsonScript = root.querySelector('script[type="application/json"][data-command-items]');
    if (jsonScript && jsonScript.textContent) {
      try {
        const parsed = JSON.parse(jsonScript.textContent);
        if (Array.isArray(parsed)) {
          parsed.forEach((entry) => {
            if (entry && entry.label) {
              commands.push({
                label: String(entry.label),
                description: entry.description ? String(entry.description) : '',
                href: entry.href ? String(entry.href) : '',
                action: entry.action ? String(entry.action) : '',
                group: entry.group ? String(entry.group) : '',
                keywords: entry.keywords ? String(entry.keywords) : '',
              });
            }
          });
        }
      } catch (_) {
        // Ignorar JSON malformado en bloque declarativo
      }
    }

    root.querySelectorAll('[data-command-item]').forEach((item) => {
      commands.push({
        label: (item.getAttribute('data-label') || item.textContent || '').trim(),
        description: (item.getAttribute('data-description') || '').trim(),
        href: (item.getAttribute('data-href') || '').trim(),
        action: (item.getAttribute('data-action') || '').trim(),
        group: (item.getAttribute('data-group') || '').trim(),
        keywords: (item.getAttribute('data-keywords') || '').trim(),
      });
    });

    return commands;
  }

  function isSafeHref(href) {
    if (!href) return false;
    const clean = href.trim();
    return clean.startsWith('/') || /^https?:\/\//i.test(clean);
  }

  function closePalette() {
    if (!overlayEl) return;
    const target = overlayEl;
    overlayEl = null;
    target.remove();
    document.body.style.overflow = previousOverflow;
    if (previousFocus && typeof previousFocus.focus === 'function' && document.contains(previousFocus)) {
      previousFocus.focus();
    }
    previousFocus = null;
  }

  function executeCommand(cmd) {
    closePalette();
    if (!cmd) return;
    if (cmd.href && isSafeHref(cmd.href)) {
      window.location.assign(cmd.href);
      return;
    }
    document.dispatchEvent(new CustomEvent('fme:command', {
      bubbles: true,
      detail: cmd
    }));
  }

  function openPalette(rootSelector = null) {
    if (overlayEl) {
      closePalette();
      return;
    }

    const root = rootSelector
      ? (typeof rootSelector === 'string' ? document.querySelector(rootSelector) : rootSelector)
      : document.querySelector('.fme-command-palette, [data-command-palette]');

    if (!root) return;

    const commands = collectCommands(root);
    previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    overlayEl = document.createElement('div');
    overlayEl.className = 'fme-command-overlay';
    overlayEl.style.cssText = 'position:fixed;inset:0;z-index:999999;display:flex;align-items:flex-start;justify-content:center;padding:12vh 16px 16px;background:rgba(0,0,0,0.52);backdrop-filter:blur(4px);';

    const dialog = document.createElement('div');
    dialog.className = 'fme-command-dialog';
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-label', 'Paleta de comandos');
    dialog.style.cssText = 'width:100%;max-width:560px;background:var(--body, #ffffff);color:var(--text-primary, #111827);border:1px solid rgba(128,128,128,0.25);border-radius:14px;overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,0.3);';

    const input = document.createElement('input');
    input.type = 'search';
    input.className = 'fme-command-input';
    input.placeholder = root.getAttribute('data-placeholder') || 'Escribe un comando o búsqueda...';
    input.setAttribute('aria-label', 'Buscar comando');
    input.style.cssText = 'width:100%;padding:14px 16px;border:none;border-bottom:1px solid rgba(128,128,128,0.2);background:transparent;color:inherit;font:inherit;font-size:1rem;outline:none;box-sizing:border-box;';

    const list = document.createElement('div');
    list.className = 'fme-command-list';
    list.setAttribute('role', 'listbox');
    list.style.cssText = 'max-height:320px;overflow-y:auto;padding:8px;';

    let filtered = commands.slice();
    let activeIdx = filtered.length > 0 ? 0 : -1;

    function renderList() {
      list.innerHTML = '';
      if (filtered.length === 0) {
        const empty = document.createElement('div');
        empty.textContent = 'Sin comandos coincidentes.';
        empty.style.cssText = 'padding:14px;text-align:center;opacity:0.7;font-size:0.9rem;';
        list.appendChild(empty);
        return;
      }

      filtered.forEach((cmd, idx) => {
        const row = document.createElement('button');
        row.type = 'button';
        row.setAttribute('role', 'option');
        row.setAttribute('aria-selected', idx === activeIdx ? 'true' : 'false');
        row.style.cssText = [
          'width:100%',
          'display:flex',
          'align-items:center',
          'justify-content:space-between',
          'gap:10px',
          'text-align:left',
          'padding:10px 12px',
          'border:none',
          'border-radius:8px',
          `background:${idx === activeIdx ? 'rgba(128,128,128,0.16)' : 'transparent'}`,
          'color:inherit',
          'font:inherit',
          'cursor:pointer'
        ].join(';');

        const left = document.createElement('span');
        left.style.cssText = 'display:flex;flex-direction:column;gap:2px;';

        const titleSpan = document.createElement('span');
        titleSpan.textContent = cmd.label;
        titleSpan.style.fontWeight = '600';
        left.appendChild(titleSpan);

        if (cmd.description) {
          const descSpan = document.createElement('span');
          descSpan.textContent = cmd.description;
          descSpan.style.cssText = 'font-size:0.8rem;opacity:0.72;';
          left.appendChild(descSpan);
        }

        row.appendChild(left);

        if (cmd.group) {
          const groupSpan = document.createElement('span');
          groupSpan.textContent = cmd.group;
          groupSpan.style.cssText = 'font-size:0.75rem;padding:2px 8px;border-radius:999px;border:1px solid rgba(128,128,128,0.3);opacity:0.8;';
          row.appendChild(groupSpan);
        }

        row.addEventListener('mouseenter', () => {
          activeIdx = idx;
          renderList();
        });
        row.addEventListener('click', () => executeCommand(cmd));
        list.appendChild(row);
      });
    }

    input.addEventListener('input', () => {
      const q = String(input.value || '').trim().toLocaleLowerCase();
      filtered = commands.filter((c) => {
        if (!q) return true;
        const haystack = `${c.label} ${c.description} ${c.group} ${c.keywords}`.toLocaleLowerCase();
        return haystack.includes(q);
      });
      activeIdx = filtered.length > 0 ? 0 : -1;
      renderList();
    });

    input.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (filtered.length > 0) {
          activeIdx = (activeIdx + 1) % filtered.length;
          renderList();
        }
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (filtered.length > 0) {
          activeIdx = (activeIdx - 1 + filtered.length) % filtered.length;
          renderList();
        }
      } else if (e.key === 'Enter' && activeIdx >= 0 && filtered[activeIdx]) {
        e.preventDefault();
        executeCommand(filtered[activeIdx]);
      } else if (e.key === 'Escape') {
        e.preventDefault();
        closePalette();
      }
    });

    overlayEl.addEventListener('click', (e) => {
      if (e.target === overlayEl) {
        closePalette();
      }
    });

    dialog.appendChild(input);
    dialog.appendChild(list);
    overlayEl.appendChild(dialog);
    document.body.appendChild(overlayEl);

    renderList();
    input.focus();
  }

  document.addEventListener('click', (e) => {
    const trigger = e.target.closest('[data-command-open]');
    if (!trigger) return;
    e.preventDefault();
    const target = trigger.getAttribute('data-command-open') || null;
    openPalette(target);
  });

  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      const root = document.querySelector('.fme-command-palette, [data-command-palette]');
      if (!root) return;
      e.preventDefault();
      openPalette(root);
      return;
    }

    if (e.key === 'Escape' && overlayEl) {
      e.preventDefault();
      closePalette();
    }
  });

  if (typeof window !== 'undefined') {
    window.openCommandPalette = openPalette;
    window.closeCommandPalette = closePalette;
  }
}
