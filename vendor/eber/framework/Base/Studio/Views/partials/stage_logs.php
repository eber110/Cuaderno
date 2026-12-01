<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<!-- STAGE: PANEL DE LOGS EN VIVO -->
<div id="logsSandboxView" style="display:none; flex-direction:column; flex:1; width:100%; align-self:stretch; min-height:0; overflow-y:auto; padding:20px; gap:14px; background:var(--ts-bg); border-radius:10px; border:1px solid var(--ts-border);">
  <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:14px 18px;">
    <div style="min-width:0;">
      <h2 id="logsActiveTitle" style="font-size:1.05rem; font-weight:700; color:#fff; margin-bottom:4px; word-break:break-all;">📜 Panel de Logs en Vivo</h2>
      <p id="logsActiveMeta" style="font-size:0.78rem; color:var(--ts-muted);">Selecciona un archivo desde el panel lateral (/Logs o /error_log).</p>
    </div>

    <div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
      <select id="logsInitialLinesSelect" class="ts-route-select" onchange="reloadSelectedLogFromStart()" title="Líneas iniciales a cargar">
        <option value="100">Últimas 100 líneas</option>
        <option value="250" selected>Últimas 250 líneas</option>
        <option value="500">Últimas 500 líneas</option>
      </select>

      <label style="display:inline-flex; align-items:center; gap:5px; font-size:0.78rem; color:var(--ts-text); background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:7px; padding:5px 9px; cursor:pointer;">
        <input type="checkbox" id="logsAutoScrollToggle" checked>
        <span>Auto-scroll</span>
      </label>

      <button type="button" class="ts-btn ts-btn-secondary" style="padding:6px 11px; font-size:0.78rem;" onclick="copyVisibleLogs()">📋 Copiar</button>
      <button type="button" class="ts-btn ts-btn-secondary" id="btnLogsClearFile" style="padding:6px 11px; font-size:0.78rem; color:#fca5a5; border:1px solid rgba(239,68,68,0.35);" onclick="confirmClearActiveLog()">🧹 Vaciar log</button>
    </div>
  </div>

  <!-- Barra de filtros rápidos -->
  <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:10px; padding:10px 14px;">
    <div style="display:flex; flex-wrap:wrap; align-items:center; gap:6px;">
      <button type="button" class="ts-btn ts-btn-primary logs-filter-btn" data-filter="all" style="padding:5px 10px; font-size:0.74rem;" onclick="setLogsQuickFilter('all', this)">Todos</button>
      <button type="button" class="ts-btn ts-btn-secondary logs-filter-btn" data-filter="fatal" style="padding:5px 10px; font-size:0.74rem;" onclick="setLogsQuickFilter('fatal', this)">🔥 Fatales / 500</button>
      <button type="button" class="ts-btn ts-btn-secondary logs-filter-btn" data-filter="db" style="padding:5px 10px; font-size:0.74rem;" onclick="setLogsQuickFilter('db', this)">🗄️ BD / Builder</button>
      <button type="button" class="ts-btn ts-btn-secondary logs-filter-btn" data-filter="security" style="padding:5px 10px; font-size:0.74rem;" onclick="setLogsQuickFilter('security', this)">🛡️ Seguridad / 403 / 405</button>
      <button type="button" class="ts-btn ts-btn-secondary logs-filter-btn" data-filter="hide404" style="padding:5px 10px; font-size:0.74rem;" onclick="setLogsQuickFilter('hide404', this)">🚫 Ocultar 404 bots</button>
    </div>

    <div style="display:flex; align-items:center; gap:8px; flex:1; min-width:220px; max-width:400px;">
      <input type="text" id="logsSearchFilter" class="ts-input-text" placeholder="Filtrar por IP, URL, texto…" style="font-size:0.78rem; padding:6px 10px;" oninput="renderLogsConsole()">
      <span id="logsVisibleCount" style="font-size:0.72rem; color:var(--ts-muted); white-space:nowrap;">0 líneas</span>
    </div>
  </div>

  <!-- Consola segura -->
  <div id="logsConsoleBox" style="flex:1; min-height:360px; background:#090d16; border:1px solid var(--ts-border); border-radius:10px; padding:12px 14px; overflow-y:auto; font-family:ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size:0.77rem; line-height:1.5; color:#e2e8f0;">
    <div style="color:var(--ts-muted); padding:24px; text-align:center;">Selecciona un archivo de log en el panel izquierdo para comenzar el monitoreo en vivo.</div>
  </div>
</div>

<script>
  (function () {
    const state = {
      target: 'local',
      liveEnabled: true,
      pollTimer: null,
      abortCtrl: null,
      backoffMs: 5000,
      extraPaths: ['error_log'],
      selected: null, // { scope, file, label, format }
      lastServerFiles: [],
      lastFolders: [],
      offset: null,
      mtimeTs: 0,
      rawLines: [],
      quickFilter: 'all',
      catalogLoaded: false
    };

    const MAX_CLIENT_LINES = 1500;

    function csrfToken() {
      const m = document.querySelector('meta[name="csrf-token"]');
      return m ? m.content : '';
    }

    function fmtBytes(bytes) {
      const b = Number(bytes || 0);
      if (b < 1024) return b + ' B';
      if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
      return (b / 1048576).toFixed(2) + ' MB';
    }

    function updateTickStatus(text, isError) {
      const el = document.getElementById('logsTickStatus');
      if (!el) return;
      el.textContent = text;
      el.style.color = isError ? '#fca5a5' : 'var(--ts-muted)';
    }

    function clearPollTimer() {
      if (state.pollTimer !== null) {
        clearTimeout(state.pollTimer);
        state.pollTimer = null;
      }
      if (state.abortCtrl) {
        try { state.abortCtrl.abort(); } catch (e) {}
        state.abortCtrl = null;
      }
    }

    function isLogsStageVisible() {
      return typeof currentStageMode !== 'undefined' && currentStageMode === 'logs' && document.visibilityState !== 'hidden';
    }

    function scheduleNextPoll() {
      clearPollTimer();
      if (!state.liveEnabled || !state.selected || !isLogsStageVisible()) {
        return;
      }
      state.pollTimer = setTimeout(() => {
        pollSelectedLog(true);
      }, state.backoffMs);
    }

    window.pauseLogsPolling = function () {
      clearPollTimer();
    };

    window.resumeLogsPollingIfNeeded = function () {
      if (state.liveEnabled && state.selected && isLogsStageVisible()) {
        pollSelectedLog(true);
      }
    };

    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'hidden') {
        clearPollTimer();
      } else if (typeof currentStageMode !== 'undefined' && currentStageMode === 'logs' && state.liveEnabled && state.selected) {
        pollSelectedLog(true);
      }
    });

    window.setLogsTarget = function (target) {
      state.target = target === 'remote' ? 'remote' : 'local';
      state.selected = null;
      state.offset = null;
      state.mtimeTs = 0;
      state.rawLines = [];
      clearPollTimer();

      const btnLocal = document.getElementById('btnLogsTargetLocal');
      const btnRemote = document.getElementById('btnLogsTargetRemote');
      const badge = document.getElementById('logsTargetBadge');
      const opsBox = document.getElementById('logsRemoteOpsBox');
      if (btnLocal) btnLocal.className = 'ts-btn ' + (state.target === 'local' ? 'ts-btn-primary' : 'ts-btn-secondary');
      if (btnRemote) btnRemote.className = 'ts-btn ' + (state.target === 'remote' ? 'ts-btn-primary' : 'ts-btn-secondary');
      if (badge) badge.textContent = state.target === 'remote' ? 'Producción' : 'Local';
      if (opsBox) opsBox.style.display = 'none';

      resetConsolePlaceholder('Cargando catálogo de logs (' + (state.target === 'remote' ? 'Producción' : 'Local') + ')…');
      window.loadLogsCatalog(true);
    };

    window.onLogsLiveToggleChange = function (checked) {
      state.liveEnabled = !!checked;
      if (state.liveEnabled) {
        state.backoffMs = 5000;
        if (state.selected && isLogsStageVisible()) {
          pollSelectedLog(true);
        }
      } else {
        clearPollTimer();
        updateTickStatus('⏸️ Monitoreo en vivo pausado manualmente.', false);
      }
    };

    window.refreshLogsCatalogAndTail = function () {
      window.loadLogsCatalog(true).then(() => {
        if (state.selected) {
          pollSelectedLog(true);
        }
      });
    };

    function resetConsolePlaceholder(msg) {
      const box = document.getElementById('logsConsoleBox');
      if (!box) return;
      box.textContent = '';
      const empty = document.createElement('div');
      empty.style.cssText = 'color:var(--ts-muted); padding:24px; text-align:center;';
      empty.textContent = msg;
      box.appendChild(empty);
      const cnt = document.getElementById('logsVisibleCount');
      if (cnt) cnt.textContent = '0 líneas';
    }

    window.loadLogsCatalog = async function (force) {
      if (state.catalogLoaded && !force) {
        if (state.liveEnabled && state.selected && isLogsStageVisible()) {
          pollSelectedLog(true);
        }
        return;
      }
      try {
        const res = await fetch('/_frame/studio/logs-list?target=' + encodeURIComponent(state.target));
        const data = await res.json();
        state.catalogLoaded = true;

        if (Array.isArray(data.extra_paths)) {
          state.extraPaths = data.extra_paths;
          renderExtraPathsList();
        }

        const hintBox = document.getElementById('logsRemoteHintBox');
        const hintMsg = document.getElementById('logsRemoteHintMsg');
        const opsBox = document.getElementById('logsRemoteOpsBox');
        const needsSyncOrDeploy = (state.target === 'remote' && data.remote_status && data.remote_status.configured && !data.success);
        if (opsBox) {
          opsBox.style.display = needsSyncOrDeploy ? 'flex' : 'none';
        }
        if (hintBox && hintMsg) {
          if (state.target === 'remote' && data.remote_status && !data.remote_status.configured) {
            hintBox.style.display = 'block';
            hintMsg.textContent = data.remote_status.message || 'Puente remoto no configurado.';
          } else if (state.target === 'remote' && !data.success) {
            hintBox.style.display = 'block';
            hintMsg.textContent = data.message || 'No se pudo conectar con producción.';
          } else {
            hintBox.style.display = 'none';
          }
        }

        state.lastServerFiles = Array.isArray(data.server_files) ? data.server_files : [];
        state.lastFolders = Array.isArray(data.folders) ? data.folders : [];
        renderServerFilesList(state.lastServerFiles);
        renderFoldersTree(state.lastFolders);

        if (!data.success) {
          updateTickStatus('⚠️ ' + (data.message || 'Error listando logs'), true);
          return;
        }

        if (!state.selected) {
          const srv = Array.isArray(data.server_files) ? data.server_files : [];
          const fls = Array.isArray(data.files) ? data.files : [];
          if (srv.length > 0) {
            selectLogFile(srv[0].scope, srv[0].file, srv[0].label || srv[0].file, srv[0].format || 'text');
          } else if (fls.length > 0) {
            selectLogFile('logs', fls[0].file, '/Logs/' + fls[0].file, fls[0].format || 'text');
          } else {
            resetConsolePlaceholder('No se encontraron archivos de log en este origen.');
            updateTickStatus('Sin archivos disponibles.', false);
          }
        }
      } catch (e) {
        updateTickStatus('❌ Error de red listando logs.', true);
      }
    };

    function createFileButton(item, scope, labelText) {
      const btn = document.createElement('button');
      btn.type = 'button';
      const isSelected = state.selected && state.selected.scope === scope && state.selected.file === item.file;
      btn.className = 'ts-btn ' + (isSelected ? 'ts-btn-primary' : 'ts-btn-secondary');
      btn.style.cssText = 'justify-content:space-between; width:100%; padding:6px 9px; font-size:0.74rem; text-align:left;';

      const nameSpan = document.createElement('span');
      nameSpan.style.cssText = 'overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-family:monospace;';
      nameSpan.textContent = labelText;

      const sizeSpan = document.createElement('span');
      sizeSpan.style.cssText = 'font-size:0.68rem; opacity:0.85; flex-shrink:0;';
      sizeSpan.textContent = fmtBytes(item.size_bytes);

      btn.appendChild(nameSpan);
      btn.appendChild(sizeSpan);
      btn.onclick = () => selectLogFile(scope, item.file, labelText, item.format || 'text');
      return btn;
    }

    function renderServerFilesList(serverFiles) {
      const box = document.getElementById('logsServerFilesList');
      if (!box) return;
      box.textContent = '';

      if (!serverFiles.length) {
        const empty = document.createElement('div');
        empty.style.cssText = 'font-size:0.74rem; color:var(--ts-muted);';
        empty.textContent = 'No se detectaron archivos como /error_log en este origen.';
        box.appendChild(empty);
        return;
      }

      serverFiles.forEach((item) => {
        box.appendChild(createFileButton(item, item.scope || 'server', item.label || ('/' + item.file)));
      });
    }

    function renderFoldersTree(folders) {
      const box = document.getElementById('logsFoldersTree');
      const badge = document.getElementById('logsFolderCountBadge');
      if (!box) return;
      box.textContent = '';
      if (badge) badge.textContent = String(folders.length);

      if (!folders.length) {
        const empty = document.createElement('div');
        empty.style.cssText = 'font-size:0.74rem; color:var(--ts-muted);';
        empty.textContent = 'La carpeta /Logs no contiene archivos aún.';
        box.appendChild(empty);
        return;
      }

      folders.forEach((grp) => {
        const details = document.createElement('details');
        details.open = true;
        details.style.cssText = 'background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:6px 8px;';

        const summary = document.createElement('summary');
        summary.style.cssText = 'cursor:pointer; font-size:0.76rem; font-weight:700; color:#e2e8f0; display:flex; align-items:center; justify-content:space-between; list-style:none;';
        const left = document.createElement('span');
        left.textContent = '📂 ' + (grp.name || '(raíz)');
        const right = document.createElement('span');
        right.style.cssText = 'font-size:0.68rem; color:var(--ts-muted); font-weight:500;';
        right.textContent = (grp.count || 0) + ' · ' + fmtBytes(grp.total_bytes);
        summary.appendChild(left);
        summary.appendChild(right);
        details.appendChild(summary);

        const list = document.createElement('div');
        list.style.cssText = 'display:flex; flex-direction:column; gap:4px; margin-top:7px;';
        (grp.files || []).forEach((f) => {
          const shortName = grp.name === '(raíz)' ? f.file : f.file.slice(grp.name.length + 1);
          list.appendChild(createFileButton(f, 'logs', shortName || f.file));
        });
        details.appendChild(list);
        box.appendChild(details);
      });
    }

    function renderExtraPathsList() {
      const box = document.getElementById('logsExtraPathsList');
      if (!box) return;
      box.textContent = '';
      state.extraPaths.forEach((p, idx) => {
        const row = document.createElement('div');
        row.style.cssText = 'display:flex; align-items:center; justify-content:space-between; gap:6px; background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:6px; padding:4px 8px;';

        const lbl = document.createElement('code');
        lbl.style.cssText = 'font-size:0.73rem; color:var(--ts-text); overflow:hidden; text-overflow:ellipsis; white-space:nowrap;';
        lbl.textContent = '/' + p;

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'ts-icon-btn';
        delBtn.style.cssText = 'padding:2px 6px; font-size:0.7rem; color:#fca5a5;';
        delBtn.textContent = '✕';
        delBtn.title = 'Quitar ruta';
        delBtn.onclick = () => removeServerLogExtraPath(idx);

        row.appendChild(lbl);
        row.appendChild(delBtn);
        box.appendChild(row);
      });
    }

    async function persistExtraPaths(nextPaths) {
      try {
        const res = await fetch('/_frame/studio/logs-extra-paths', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken()
          },
          body: JSON.stringify({ paths: nextPaths })
        });
        const data = await res.json();
        if (!data.success) {
          showToast('❌ ' + (data.message || 'Ruta rechazada por seguridad'));
          return;
        }
        state.extraPaths = Array.isArray(data.extra_paths) ? data.extra_paths : nextPaths;
        renderExtraPathsList();
        showToast('✅ ' + (data.message || 'Rutas actualizadas'));
        window.loadLogsCatalog(true);
      } catch (e) {
        showToast('❌ Error guardando rutas de logs');
      }
    }

    window.addServerLogExtraPath = function () {
      const inp = document.getElementById('logsExtraPathInput');
      if (!inp) return;
      const val = inp.value.trim();
      if (!val) return;
      const next = state.extraPaths.slice();
      next.push(val);
      inp.value = '';
      persistExtraPaths(next);
    };

    function removeServerLogExtraPath(idx) {
      const next = state.extraPaths.filter((_, i) => i !== idx);
      persistExtraPaths(next);
    }

    function selectLogFile(scope, file, label, format) {
      state.selected = { scope, file, label, format };
      state.offset = null;
      state.mtimeTs = 0;
      state.rawLines = [];
      state.backoffMs = 5000;
      clearPollTimer();

      const titleEl = document.getElementById('logsActiveTitle');
      if (titleEl) titleEl.textContent = '📜 ' + (label || file);

      renderServerFilesList(state.lastServerFiles);
      renderFoldersTree(state.lastFolders);
      pollSelectedLog(false);
    }

    window.reloadSelectedLogFromStart = function () {
      if (!state.selected) return;
      state.offset = null;
      state.mtimeTs = 0;
      state.rawLines = [];
      pollSelectedLog(false);
    };

    async function pollSelectedLog(isIncremental) {
      if (!state.selected) return;
      if (state.abortCtrl) {
        try { state.abortCtrl.abort(); } catch (e) {}
      }
      const ctrl = new AbortController();
      state.abortCtrl = ctrl;

      const linesSel = document.getElementById('logsInitialLinesSelect');
      const initialLines = linesSel ? parseInt(linesSel.value, 10) || 250 : 250;
      const body = {
        target: state.target,
        scope: state.selected.scope,
        file: state.selected.file,
        lines: initialLines,
        mtime_ts: state.mtimeTs
      };
      if (isIncremental && state.offset !== null) {
        body.offset = state.offset;
      }

      try {
        const res = await fetch('/_frame/studio/logs-tail', {
          method: 'POST',
          signal: ctrl.signal,
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken()
          },
          body: JSON.stringify(body)
        });
        const data = await res.json();
        if (!data.success) {
          state.backoffMs = Math.min(30000, state.backoffMs === 5000 ? 15000 : 30000);
          updateTickStatus('⚠️ ' + (data.message || 'Error consultando log') + ' (reintento en ' + (state.backoffMs / 1000) + 's)', true);
          scheduleNextPoll();
          return;
        }

        state.backoffMs = 5000;
        const prevOffset = state.offset;
        state.offset = typeof data.next_offset === 'number' ? data.next_offset : (data.size_bytes || 0);
        state.mtimeTs = typeof data.mtime_ts === 'number' ? data.mtime_ts : 0;

        const metaEl = document.getElementById('logsActiveMeta');
        if (metaEl) {
          metaEl.textContent = (state.target === 'remote' ? 'Producción' : 'Local')
            + ' · Alcance: ' + (data.scope || state.selected.scope)
            + ' · Tamaño: ' + fmtBytes(data.size_bytes || 0)
            + (data.mtime ? (' · Modificado: ' + data.mtime) : '');
        }

        if (prevOffset === null || data.truncated) {
          state.rawLines = Array.isArray(data.lines) ? data.lines.slice(-MAX_CLIENT_LINES) : [];
          renderLogsConsole();
        } else if (data.changed && Array.isArray(data.lines) && data.lines.length > 0) {
          state.rawLines = state.rawLines.concat(data.lines).slice(-MAX_CLIENT_LINES);
          renderLogsConsole();
        }

        const nowLabel = new Date().toLocaleTimeString();
        updateTickStatus((state.liveEnabled ? '🟢 En vivo · ' : '⏸️ Pausado · ') + 'Último chequeo: ' + nowLabel + (data.changed ? ' (+cambios)' : ' (sin cambios)'), false);
        scheduleNextPoll();
      } catch (e) {
        if (e && e.name === 'AbortError') {
          return;
        }
        state.backoffMs = Math.min(30000, state.backoffMs === 5000 ? 15000 : 30000);
        updateTickStatus('⚠️ Error de red (reintento en ' + (state.backoffMs / 1000) + 's)', true);
        scheduleNextPoll();
      }
    }

    function classifyLine(raw) {
      const lower = raw.toLowerCase();
      const isFatal = lower.includes('php fatal error') || lower.includes('uncaught error') || lower.includes('"code":500') || lower.includes('stack trace:') || /^\s*#\d+\s/.test(raw) || /^\s*thrown in\s/.test(raw);
      const isDb = lower.includes('[builder exception') || lower.includes('[db_error') || lower.includes('sqlstate[');
      const isSec = lower.includes('intrusion detected') || lower.includes('logmodule [security]') || lower.includes('"code":403') || lower.includes('"code":405') || lower.includes('csrf');
      const is404 = lower.includes('[errorhandler]') && lower.includes('"code":404');
      return { isFatal, isDb, isSec, is404 };
    }

    function parseStructuredLine(raw) {
      const trimmed = raw.trim();
      if (trimmed.startsWith('{') && trimmed.endsWith('}')) {
        try {
          const obj = JSON.parse(trimmed);
          if (obj && typeof obj === 'object') {
            return { kind: 'jsonl', data: obj };
          }
        } catch (e) {}
      }
      const errMatch = raw.match(/^\[([^\]]+)\]\s+\[ErrorHandler\]\s+(\{.+\})$/);
      if (errMatch) {
        try {
          const obj = JSON.parse(errMatch[2]);
          return { kind: 'errorhandler', time: errMatch[1], data: obj };
        } catch (e) {}
      }
      return { kind: 'plain', raw };
    }

    window.setLogsQuickFilter = function (filterId, btnEl) {
      state.quickFilter = filterId || 'all';
      document.querySelectorAll('.logs-filter-btn').forEach((b) => {
        b.className = 'ts-btn ' + (b === btnEl ? 'ts-btn-primary' : 'ts-btn-secondary') + ' logs-filter-btn';
      });
      renderLogsConsole();
    };

    window.renderLogsConsole = function () {
      const box = document.getElementById('logsConsoleBox');
      const cntEl = document.getElementById('logsVisibleCount');
      const searchEl = document.getElementById('logsSearchFilter');
      if (!box) return;

      const query = searchEl ? searchEl.value.trim().toLowerCase() : '';
      const filtered = state.rawLines.filter((raw) => {
        const cls = classifyLine(raw);
        if (state.quickFilter === 'fatal' && !cls.isFatal) return false;
        if (state.quickFilter === 'db' && !cls.isDb) return false;
        if (state.quickFilter === 'security' && !cls.isSec) return false;
        if (state.quickFilter === 'hide404' && cls.is404) return false;
        if (query !== '' && !raw.toLowerCase().includes(query)) return false;
        return true;
      });

      if (cntEl) cntEl.textContent = filtered.length + ' / ' + state.rawLines.length + ' líneas';
      box.textContent = '';

      if (!filtered.length) {
        const empty = document.createElement('div');
        empty.style.cssText = 'color:var(--ts-muted); padding:20px; text-align:center;';
        empty.textContent = state.rawLines.length ? 'Ninguna línea coincide con los filtros actuales.' : 'El archivo de log está vacío.';
        box.appendChild(empty);
        return;
      }

      const frag = document.createDocumentFragment();
      filtered.forEach((raw) => {
        const cls = classifyLine(raw);
        const parsed = parseStructuredLine(raw);

        const row = document.createElement('div');
        row.style.cssText = 'padding:4px 6px; border-bottom:1px solid rgba(51,65,85,0.4); white-space:pre-wrap; word-break:break-word; border-radius:4px;';
        if (cls.isFatal) {
          row.style.background = 'rgba(239,68,68,0.12)';
          row.style.color = '#fecaca';
        } else if (cls.isDb) {
          row.style.background = 'rgba(245,158,11,0.10)';
          row.style.color = '#fde68a';
        } else if (cls.isSec) {
          row.style.background = 'rgba(56,189,248,0.08)';
          row.style.color = '#bae6fd';
        }

        if (parsed.kind === 'errorhandler' && parsed.data) {
          const d = parsed.data;
          const badge = document.createElement('span');
          const code = Number(d.code || 0);
          badge.style.cssText = 'display:inline-block; padding:1px 6px; border-radius:4px; font-size:0.68rem; font-weight:700; margin-right:6px; ' + (
            code >= 500 ? 'background:#7f1d1d; color:#fecaca;' : (code === 403 || code === 405 ? 'background:#78350f; color:#fde68a;' : 'background:#1e293b; color:#94a3b8;')
          );
          badge.textContent = 'HTTP ' + (d.code || '?');

          const meta = document.createElement('span');
          meta.style.color = '#94a3b8';
          meta.textContent = '[' + (parsed.time || d.time || '') + '] ' + (d.method || '') + ' ' + (d.url || '') + ' · IP ' + (d.ip || '?') + ' — ';

          const msg = document.createElement('span');
          msg.style.color = '#e2e8f0';
          msg.textContent = String(d.msg || '');

          row.appendChild(badge);
          row.appendChild(meta);
          row.appendChild(msg);
        } else if (parsed.kind === 'jsonl' && parsed.data) {
          const badge = document.createElement('span');
          badge.style.cssText = 'display:inline-block; padding:1px 6px; border-radius:4px; font-size:0.68rem; font-weight:700; margin-right:6px; background:rgba(34,197,94,0.18); color:#86efac;';
          badge.textContent = 'JSON';
          const txt = document.createElement('span');
          txt.textContent = JSON.stringify(parsed.data);
          row.appendChild(badge);
          row.appendChild(txt);
        } else {
          row.textContent = raw;
        }

        frag.appendChild(row);
      });

      box.appendChild(frag);
      const autoScroll = document.getElementById('logsAutoScrollToggle');
      if (autoScroll && autoScroll.checked) {
        box.scrollTop = box.scrollHeight;
      }
    };

    window.copyVisibleLogs = function () {
      const box = document.getElementById('logsConsoleBox');
      if (!box) return;
      navigator.clipboard.writeText(box.innerText || '').then(() => {
        showToast('📋 Logs visibles copiados al portapapeles');
      });
    };

    window.confirmClearActiveLog = function () {
      if (!state.selected) {
        showToast('⚠️ Selecciona primero un archivo de log');
        return;
      }
      openConfirmModal({
        icon: '🧹',
        title: 'Vaciar archivo de log',
        message: 'Se vaciará a 0 bytes el archivo "' + state.selected.label + '" en ' + (state.target === 'remote' ? 'PRODUCCIÓN' : 'Local') + '. Esta acción no se puede deshacer.',
        acceptText: 'Vaciar log',
        acceptClass: 'ts-btn-danger',
        onAccept: async () => {
          try {
            const res = await fetch('/_frame/studio/logs-clear', {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken()
              },
              body: JSON.stringify({
                target: state.target,
                scope: state.selected.scope,
                file: state.selected.file
              })
            });
            const data = await res.json();
            if (!data.success) {
              showToast('❌ ' + (data.message || 'No se pudo vaciar el log'));
              return;
            }
            state.offset = 0;
            state.rawLines = [];
            renderLogsConsole();
            showToast('✅ Archivo vaciado correctamente');
            window.loadLogsCatalog(true);
          } catch (e) {
            showToast('❌ Error de red al vaciar el log');
          }
        }
      });
    };
  })();
</script>
