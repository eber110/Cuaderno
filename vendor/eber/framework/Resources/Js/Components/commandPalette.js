/**
 * @function commandPalette
 * @scope hybrid
 * @description Paleta de comandos rápida (`Ctrl+K` / `Cmd+K` o clic en `[data-command-open]`) con búsqueda instantánea multi-campo (`label`, `description`, `group`, `keywords`), navegación por teclado (`ArrowUp`/`ArrowDown`/`Enter`/`Escape`/`Tab` trap) y accesibilidad ARIA (`role="dialog"`, `role="combobox"`, `role="listbox"`).
 *
 * Permite declarar comandos tanto mediante nodos HTML `[data-command-item]` como mediante un bloque JSON embebido `<script type="application/json" data-command-items>`. Al seleccionar un comando con `data-href` seguro (rutas relativas `/` o `http(s)://`), navega automáticamente; si usa `data-action`, dispara el evento `fme:command` en `document`.
 *
 * Sus estilos en `Resources/Css/moduleJsStyle.css` están envueltos en `:where(.fme-command-*)` para mantener especificidad `(0,0,0)` y heredan `--body` y `--text-primary` del tema activo.
 *
 * @note Por seguridad, `_cpIsSafeHref` bloquea URLs peligrosas (`javascript:`, `//`, `/\`) permitiendo solo rutas internas `/` o `http(s)://`.
 * @note El overlay se crea dinámicamente en `document.body`, bloquea el scroll del `body` mientras está abierto y devuelve el foco al elemento disparador al cerrarse.
 * @note Admite múltiples paletas en una misma aplicación indicando el selector objetivo en `data-command-open="#otraPaleta"` o llamando a `window.openCommandPalette('#otraPaleta')`.
 *
 * @attribute data-command-palette - (Requerido si no usas `.fme-command-palette`) Marca el contenedor fuente oculto donde residen los comandos de la aplicación.
 * @attribute data-command-open="selector" - (Opcional) Colócalo en cualquier botón de cabecera o búsqueda para abrir la paleta al hacer clic; si lleva un selector (ej. `"#adminPalette"`), abre esa paleta específica.
 * @attribute data-placeholder="Texto..." - (Opcional) Sobrescribe el placeholder del `<input type="search">` interno de la paleta (defecto vía `t('command_placeholder')`).
 * @attribute data-command-items - (Opcional) Atributo en `<script type="application/json" data-command-items>` dentro de la paleta para definir un arreglo JSON `[{ label, description, href, action, group, keywords }]`.
 * @attribute data-command-item - (Requerido en ítems HTML) Define cada fila de comando dentro de `.fme-command-palette`.
 * @attribute data-label="Texto" - (Opcional) Título visible del comando cuando prefieres separarlo del `textContent` del nodo.
 * @attribute data-description="Detalle" - (Opcional) Subtítulo descriptivo mostrado debajo del título en la lista de comandos.
 * @attribute data-href="/ruta" - (Opcional) Ruta segura a la que navegará `window.location.assign()` al seleccionar el comando.
 * @attribute data-action="nombre-accion" - (Opcional) Identificador de acción enviado en `event.detail.action` del evento `fme:command` cuando el comando no navega por URL.
 * @attribute data-group="Sección" - (Opcional) Etiqueta tipo badge alineada a la derecha (ej. `"Navegación"`, `"Sistema"`, `"Cuenta"`).
 * @attribute data-keywords="sinonimos" - (Opcional) Palabras clave adicionales ocultas para mejorar coincidencias al buscar.
 *
 * @css .fme-command-palette - Contenedor fuente declarativo (recoméndase añadir `.hidden` para ocultarlo en la vista).
 * @css .fme-command-overlay - Overlay modal centrado en la parte superior con fondo desenfocado.
 * @css .fme-command-dialog - Caja de diálogo de la paleta (`max-width: 560px`, `role="dialog"`).
 * @css .fme-command-input - Campo de búsqueda superior (`role="combobox"`).
 * @css .fme-command-list - Lista scrolleable de resultados (`max-height: 320px`, `role="listbox"`).
 * @css .fme-command-item - Botón de fila de comando (contiene `.fme-command-item-content`, `.fme-command-item-title`, `.fme-command-item-desc`, `.fme-command-item-group`).
 * @css .fme-command-item.is-active - Estado resaltado del comando actualmente seleccionado por teclado o cursor.
 * @css .fme-command-empty - Mensaje centrado mostrado cuando la búsqueda no arroja resultados.
 *
 * @cssvar --body - (Defecto: #ffffff) Color de fondo del diálogo `.fme-command-dialog`.
 * @cssvar --text-primary - (Defecto: #111827) Color de texto principal en input e ítems.
 *
 * @method commandPalette() - Registra el atajo `Ctrl+K`/`Cmd+K`, listeners de apertura y devuelve `{ open, close, destroy }`.
 * @method openCommandPalette(rootSelector) - Abre (o cierra si ya está abierta) la paleta indicada por selector o nodo DOM. Disponible en `window.openCommandPalette`.
 * @method closeCommandPalette() - Cierra la paleta activa y restaura el foco. Disponible en `window.closeCommandPalette`.
 * @method controller.destroy() - Cierra la paleta y elimina todos los listeners globales y referencias en `window`.
 *
 * @event fme:command - [emite] Disparado en `document` al ejecutar un comando sin `data-href`; `event.detail` contiene `{ label, description, href, action, group, keywords }`.
 *
 * @requires lang - Traducciones opcionales vía `t()` (`command_palette`, `command_placeholder`, `command_search`, `no_commands`).
 *
 * @example
 * <!-- Paleta multi-grupo con enlaces data-href y acciones data-action -->
 * <!-- @desc Define múltiples grupos de comandos buscables por título, descripción y keywords ocultas con atajo Ctrl+K. -->
 * <button type="button" class="p8 pl15 pr15 br8 border1" data-command-open>
 *   Buscar comando (Ctrl+K)
 * </button>
 *
 * <div class="fme-command-palette hidden" data-command-palette data-placeholder="Ir a módulo o ejecutar acción...">
 *   <div data-command-item data-href="/dashboard" data-group="Navegación" data-description="Resumen de métricas generales" data-keywords="inicio home metricas">Panel principal</div>
 *   <div data-command-item data-href="/usuarios" data-group="Navegación" data-description="Administrar cuentas y roles" data-keywords="users clientes">Gestión de usuarios</div>
 *   <div data-command-item data-action="toggle-theme" data-group="Sistema" data-description="Alternar entre modo claro y oscuro" data-keywords="dark light tema">Cambiar tema visual</div>
 *   <div data-command-item data-action="clear-cache" data-group="Sistema" data-description="Purgar caché de vistas compiladas" data-keywords="limpiar cache">Limpiar caché</div>
 * </div>
 *
 * @example
 * <!-- Paleta alimentada por JSON embebido y apertura dedicada -->
 * <!-- @desc Ideal cuando los comandos provienen de PHP/API y se serializan en JSON sin generar múltiples divs ocultos. -->
 * <button type="button" data-command-open="#paletteProyectos">Cambiar de proyecto</button>
 * <div id="paletteProyectos" class="fme-command-palette hidden" data-placeholder="Filtrar proyectos...">
 *   <script type="application/json" data-command-items>
 *     [
 *       { "label": "E-commerce Principal", "description": "Producción · v2.4", "href": "/proyectos/1", "group": "Activos", "keywords": "tienda ventas" },
 *       { "label": "Portal Clientes", "description": "Staging · v1.9", "href": "/proyectos/2", "group": "Activos", "keywords": "soporte tickets" },
 *       { "label": "Nuevo Proyecto", "description": "Abrir asistente de creación", "action": "create-project", "group": "Acciones", "keywords": "crear nuevo" }
 *     ]
 *   </script>
 * </div>
 *
 * @example
 * // Escuchar el evento fme:command para ejecutar acciones JS personalizadas
 * // @desc Conecta los comandos data-action con funciones del framework o lógica de negocio de la vista.
 * document.addEventListener('fme:command', async (e) => {
 *   const { action, label } = e.detail;
 *   if (action === 'toggle-theme') {
 *     document.querySelector('.dark-mode-toggle')?.click();
 *   } else if (action === 'clear-cache') {
 *     await httpRequest('/api/cache/clear', { method: 'POST' });
 *     console.log(`Ejecutado: ${label}`);
 *   }
 * });
 *
 * @returns {{ open: Function, close: Function, destroy: Function }|null} Controlador singleton o `null` fuera del navegador.
 */

let _cpActiveController = null;
let _cpUidCounter = 0;

function _cpTranslate(key, fallback) {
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

function _cpCollectCommands(root) {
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
              keywords: entry.keywords ? String(entry.keywords) : ''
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
      keywords: (item.getAttribute('data-keywords') || '').trim()
    });
  });

  return commands;
}

function _cpIsSafeHref(href) {
  if (!href || typeof href !== 'string') return false;
  const clean = href.trim();
  if (!clean || clean.startsWith('//') || clean.startsWith('/\\')) return false;
  return clean.startsWith('/') || /^https?:\/\//i.test(clean);
}

export function commandPalette() {
  if (typeof window === 'undefined' || typeof document === 'undefined') {
    return null;
  }
  if (window.__fmeCommandPaletteBound) {
    return _cpActiveController;
  }
  window.__fmeCommandPaletteBound = true;

  let overlayEl = null;
  let dialogEl = null;
  let inputEl = null;
  let activeRenderedRows = [];
  let previousFocus = null;
  let previousOverflow = '';
  let hasScrollLock = false;
  let destroyed = false;

  function acquireScrollLock() {
    if (!document.body || hasScrollLock) return;
    hasScrollLock = true;
    if (window.FmeUi && typeof window.FmeUi.acquireScrollLock === 'function') {
      window.FmeUi.acquireScrollLock('fme-command-palette');
      return;
    }
    previousOverflow = document.body.style.overflow || '';
    document.body.style.overflow = 'hidden';
  }

  function releaseScrollLock() {
    if (!document.body || !hasScrollLock) return;
    hasScrollLock = false;
    if (window.FmeUi && typeof window.FmeUi.releaseScrollLock === 'function') {
      window.FmeUi.releaseScrollLock('fme-command-palette');
      return;
    }
    if (previousOverflow) {
      document.body.style.overflow = previousOverflow;
    } else {
      document.body.style.removeProperty('overflow');
    }
    previousOverflow = '';
  }

  function closePalette() {
    if (!overlayEl) return;
    const target = overlayEl;
    const targetFocus = previousFocus;
    overlayEl = null;
    dialogEl = null;
    inputEl = null;
    activeRenderedRows = [];
    previousFocus = null;

    if (target.parentNode) {
      target.remove();
    }
    releaseScrollLock();

    if (targetFocus && typeof targetFocus.focus === 'function' && (typeof document.contains !== 'function' || document.contains(targetFocus))) {
      targetFocus.focus();
    }
  }

  function executeCommand(cmd) {
    closePalette();
    if (!cmd) return;
    if (cmd.href && _cpIsSafeHref(cmd.href)) {
      window.location.assign(cmd.href);
      return;
    }
    document.dispatchEvent(new CustomEvent('fme:command', {
      bubbles: true,
      detail: cmd
    }));
  }

  function openPalette(rootSelector = null) {
    if (destroyed || !document.body) return;
    if (overlayEl) {
      closePalette();
      return;
    }

    let root = null;
    if (rootSelector) {
      if (typeof rootSelector === 'string') {
        try {
          root = document.querySelector(rootSelector);
        } catch (_) {
          root = null;
        }
      } else {
        root = rootSelector;
      }
    } else {
      root = document.querySelector('.fme-command-palette, [data-command-palette]');
    }

    if (!root) return;

    _cpUidCounter += 1;
    const uid = `fme-cmd-${_cpUidCounter}`;
    const listId = `${uid}-list`;

    const commands = _cpCollectCommands(root);
    const activeEl = document.activeElement;
    previousFocus = (activeEl && typeof activeEl.focus === 'function' && activeEl !== document.body)
      ? activeEl
      : null;
    acquireScrollLock();

    overlayEl = document.createElement('div');
    overlayEl.className = 'fme-command-overlay';

    const dialog = document.createElement('div');
    dialog.className = 'fme-command-dialog';
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-label', _cpTranslate('command_palette', 'Paleta de comandos'));

    const input = document.createElement('input');
    input.type = 'search';
    input.className = 'fme-command-input';
    input.placeholder = root.getAttribute('data-placeholder') || _cpTranslate('command_placeholder', 'Escribe un comando o búsqueda...');
    input.setAttribute('aria-label', _cpTranslate('command_search', 'Buscar comando'));
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'true');
    input.setAttribute('aria-controls', listId);

    const list = document.createElement('div');
    list.id = listId;
    list.className = 'fme-command-list';
    list.setAttribute('role', 'listbox');

    let filtered = commands.slice();
    let activeIdx = filtered.length > 0 ? 0 : -1;

    dialogEl = dialog;
    inputEl = input;

    function updateActiveItem(shouldScroll = true) {
      let activeRow = null;
      for (let i = 0; i < activeRenderedRows.length; i++) {
        const row = activeRenderedRows[i];
        const isActive = i === activeIdx;
        row.classList.toggle('is-active', isActive);
        row.setAttribute('aria-selected', isActive ? 'true' : 'false');
        if (isActive) {
          activeRow = row;
        }
      }

      if (activeRow) {
        input.setAttribute('aria-activedescendant', activeRow.id);
        if (shouldScroll && typeof activeRow.scrollIntoView === 'function') {
          activeRow.scrollIntoView({ block: 'nearest' });
        }
      } else {
        input.removeAttribute('aria-activedescendant');
      }
    }

    function renderList() {
      list.innerHTML = '';
      activeRenderedRows = [];

      if (filtered.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'fme-command-empty';
        empty.textContent = _cpTranslate('no_commands', 'Sin comandos coincidentes.');
        list.appendChild(empty);
        input.removeAttribute('aria-activedescendant');
        return;
      }

      const fragment = typeof document.createDocumentFragment === 'function'
        ? document.createDocumentFragment()
        : list;

      for (let idx = 0; idx < filtered.length; idx++) {
        const cmd = filtered[idx];
        const row = document.createElement('button');
        row.type = 'button';
        row.id = `${uid}-opt-${idx}`;
        row.className = 'fme-command-item';
        row.setAttribute('role', 'option');
        row.setAttribute('data-command-index', String(idx));

        const left = document.createElement('span');
        left.className = 'fme-command-item-content';

        const titleSpan = document.createElement('span');
        titleSpan.className = 'fme-command-item-title';
        titleSpan.textContent = cmd.label;
        left.appendChild(titleSpan);

        if (cmd.description) {
          const descSpan = document.createElement('span');
          descSpan.className = 'fme-command-item-desc';
          descSpan.textContent = cmd.description;
          left.appendChild(descSpan);
        }

        row.appendChild(left);

        if (cmd.group) {
          const groupSpan = document.createElement('span');
          groupSpan.className = 'fme-command-item-group';
          groupSpan.textContent = cmd.group;
          row.appendChild(groupSpan);
        }

        activeRenderedRows.push(row);
        fragment.appendChild(row);
      }

      if (fragment !== list) {
        list.appendChild(fragment);
      }
      updateActiveItem(false);
    }

    list.addEventListener('mouseover', (e) => {
      const target = e.target;
      const row = target && typeof target.closest === 'function'
        ? target.closest('[data-command-index]')
        : null;
      if (!row) return;
      const idx = Number(row.getAttribute('data-command-index'));
      if (Number.isInteger(idx) && idx >= 0 && idx < filtered.length && idx !== activeIdx) {
        activeIdx = idx;
        updateActiveItem(false);
      }
    });

    list.addEventListener('click', (e) => {
      const target = e.target;
      const row = target && typeof target.closest === 'function'
        ? target.closest('[data-command-index]')
        : null;
      if (!row) return;
      const idx = Number(row.getAttribute('data-command-index'));
      if (Number.isInteger(idx) && idx >= 0 && idx < filtered.length && filtered[idx]) {
        executeCommand(filtered[idx]);
      }
    });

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
          updateActiveItem(true);
        }
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (filtered.length > 0) {
          activeIdx = (activeIdx - 1 + filtered.length) % filtered.length;
          updateActiveItem(true);
        }
      } else if (e.key === 'Enter' && activeIdx >= 0 && filtered[activeIdx]) {
        e.preventDefault();
        executeCommand(filtered[activeIdx]);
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

  const onDocumentClick = (e) => {
    const target = e.target;
    if (!target || typeof target.closest !== 'function') return;
    const trigger = target.closest('[data-command-open]');
    if (!trigger) return;
    e.preventDefault();
    const targetSel = trigger.getAttribute('data-command-open') || null;
    openPalette(targetSel);
  };

  const onDocumentKeyDown = (e) => {
    if ((e.ctrlKey || e.metaKey) && typeof e.key === 'string' && e.key.toLowerCase() === 'k') {
      const root = document.querySelector('.fme-command-palette, [data-command-palette]');
      if (!root) return;
      e.preventDefault();
      openPalette(root);
      return;
    }

    if (!overlayEl) return;

    if (e.key === 'Escape') {
      e.preventDefault();
      e.stopPropagation();
      closePalette();
      return;
    }

    if (e.key === 'Tab' && dialogEl) {
      const focusables = [inputEl, ...activeRenderedRows.filter(el => !el.disabled)].filter(Boolean);
      if (focusables.length === 0) return;
      const idx = focusables.indexOf(document.activeElement);
      e.preventDefault();
      if (e.shiftKey) {
        const prev = idx <= 0 ? focusables[focusables.length - 1] : focusables[idx - 1];
        prev.focus();
      } else {
        const next = idx === -1 || idx >= focusables.length - 1 ? focusables[0] : focusables[idx + 1];
        next.focus();
      }
    }
  };

  document.addEventListener('click', onDocumentClick);
  document.addEventListener('keydown', onDocumentKeyDown);

  window.openCommandPalette = openPalette;
  window.closeCommandPalette = closePalette;

  const destroy = () => {
    if (destroyed) return;
    destroyed = true;
    closePalette();
    document.removeEventListener('click', onDocumentClick);
    document.removeEventListener('keydown', onDocumentKeyDown);
    delete window.__fmeCommandPaletteBound;
    if (window.openCommandPalette === openPalette) delete window.openCommandPalette;
    if (window.closeCommandPalette === closePalette) delete window.closeCommandPalette;
    if (_cpActiveController === controller) {
      _cpActiveController = null;
    }
  };

  const controller = {
    open: openPalette,
    close: closePalette,
    destroy
  };

  _cpActiveController = controller;
  return controller;
}
