<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<style>
  .wf-panel {
    width: 100%;
    background: var(--ts-surface);
    border: 1px solid var(--ts-border);
    border-radius: 10px;
    margin-bottom: 8px;
    flex-shrink: 0;
    overflow: hidden;
  }
  .wf-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 7px 12px;
    background: var(--ts-surface);
    cursor: pointer;
    user-select: none;
    flex-wrap: wrap;
  }
  .wf-header-left {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    min-width: 0;
  }
  .wf-title {
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--ts-text);
    display: inline-flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
  }
  .wf-pills-row {
    display: flex;
    align-items: center;
    gap: 5px;
    flex-wrap: wrap;
  }
  .wf-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 0.71rem;
    font-weight: 600;
    padding: 2px 8px;
    border-radius: 999px;
    border: 1px solid var(--ts-border);
    background: var(--ts-bg);
    color: var(--ts-muted);
    white-space: nowrap;
  }
  .wf-pill.is-ready {
    background: rgba(34, 197, 94, 0.14);
    border-color: rgba(34, 197, 94, 0.4);
    color: var(--ts-success);
  }
  .wf-pill.is-warning {
    background: rgba(245, 158, 11, 0.14);
    border-color: rgba(245, 158, 11, 0.45);
    color: var(--ts-warning);
  }
  .wf-pill.is-blocked {
    background: rgba(239, 68, 68, 0.14);
    border-color: rgba(239, 68, 68, 0.4);
    color: var(--ts-danger);
  }
  .wf-header-right {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
  }
  .wf-profiler-mini {
    font-size: 0.71rem;
    color: var(--ts-muted);
    background: var(--ts-bg);
    border: 1px solid var(--ts-border);
    border-radius: 6px;
    padding: 3px 8px;
    white-space: nowrap;
  }
  .wf-body {
    border-top: 1px solid var(--ts-border);
    padding: 10px 12px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    background: var(--ts-bg);
    max-height: 46vh;
    overflow-y: auto;
  }
  .wf-panel.collapsed .wf-body {
    display: none;
  }
  .wf-stages-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(170px, 1fr));
    gap: 8px;
  }
  @media (max-width: 1180px) {
    .wf-stages-grid {
      grid-template-columns: repeat(2, minmax(170px, 1fr));
    }
  }
  @media (max-width: 680px) {
    .wf-stages-grid {
      grid-template-columns: 1fr;
    }
  }
  .wf-stage-card {
    background: var(--ts-surface);
    border: 1px solid var(--ts-border);
    border-radius: 8px;
    padding: 9px 10px;
    display: flex;
    flex-direction: column;
    gap: 6px;
  }
  .wf-stage-card.is-ready { border-left: 3px solid var(--ts-success); }
  .wf-stage-card.is-warning { border-left: 3px solid var(--ts-warning); }
  .wf-stage-card.is-blocked { border-left: 3px solid var(--ts-danger); }
  .wf-stage-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
  }
  .wf-stage-name {
    font-size: 0.76rem;
    font-weight: 700;
    color: var(--ts-text);
  }
  .wf-stage-summary {
    font-size: 0.71rem;
    color: var(--ts-muted);
    line-height: 1.35;
  }
  .wf-checks-list {
    display: flex;
    flex-direction: column;
    gap: 3px;
    margin-top: 2px;
  }
  .wf-check-item {
    display: flex;
    align-items: flex-start;
    gap: 5px;
    font-size: 0.7rem;
    color: var(--ts-muted);
    line-height: 1.3;
  }
  .wf-actions-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
  }
  .wf-action-btn {
    border: 1px solid var(--ts-border);
    background: var(--ts-surface);
    color: var(--ts-text);
    border-radius: 7px;
    padding: 6px 10px;
    font-size: 0.75rem;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: all 0.15s ease;
    font-family: inherit;
  }
  .wf-action-btn:hover:not(:disabled) {
    background: var(--ts-surface-hover);
    border-color: var(--ts-primary);
  }
  .wf-action-btn.wf-btn-primary {
    background: rgba(56, 189, 248, 0.16);
    border-color: rgba(56, 189, 248, 0.45);
    color: var(--ts-primary);
  }
  .wf-action-btn.wf-btn-deploy {
    background: rgba(34, 197, 94, 0.16);
    border-color: rgba(34, 197, 94, 0.45);
    color: var(--ts-success);
  }
  .wf-action-btn.wf-btn-blocked {
    opacity: 0.78;
    border-style: dashed;
    border-color: rgba(245, 158, 11, 0.5);
  }
  .wf-action-btn:disabled {
    opacity: 0.6;
    cursor: wait;
  }
  .wf-spinner {
    width: 12px;
    height: 12px;
    border: 2px solid rgba(255, 255, 255, 0.25);
    border-top-color: var(--ts-primary);
    border-radius: 50%;
    display: inline-block;
    animation: wfSpin 0.7s linear infinite;
  }
  @keyframes wfSpin {
    to { transform: rotate(360deg); }
  }
  .wf-bottom-grid {
    display: grid;
    grid-template-columns: 1.2fr 1fr;
    gap: 8px;
  }
  @media (max-width: 960px) {
    .wf-bottom-grid {
      grid-template-columns: 1fr;
    }
  }
  .wf-card {
    background: var(--ts-surface);
    border: 1px solid var(--ts-border);
    border-radius: 8px;
    padding: 9px 11px;
    display: flex;
    flex-direction: column;
    gap: 6px;
  }
  .wf-profiler-metrics {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(135px, 1fr));
    gap: 6px;
  }
  .wf-metric {
    background: var(--ts-bg);
    border: 1px solid var(--ts-border);
    border-radius: 6px;
    padding: 5px 8px;
    display: flex;
    flex-direction: column;
    gap: 2px;
  }
  .wf-metric-k {
    font-size: 0.66rem;
    color: var(--ts-muted);
    text-transform: uppercase;
    letter-spacing: 0.04em;
  }
  .wf-metric-v {
    font-size: 0.75rem;
    font-weight: 700;
    color: var(--ts-text);
    word-break: break-word;
  }
  .wf-output-pre {
    background: var(--ts-bg);
    border: 1px solid var(--ts-border);
    border-radius: 6px;
    padding: 7px 9px;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.71rem;
    color: var(--ts-text);
    white-space: pre-wrap;
    word-break: break-word;
    max-height: 120px;
    overflow-y: auto;
  }
  .wf-prereq-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin: 12px 0 16px 0;
  }
  .wf-prereq-item {
    background: var(--ts-bg);
    border: 1px solid rgba(245, 158, 11, 0.4);
    border-left: 3px solid var(--ts-warning);
    border-radius: 8px;
    padding: 9px 11px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
  }
</style>

<!-- Asistente de Flujo Dev (Pipeline 1-Click) -->
<section id="wfPipelinePanel" class="wf-panel collapsed" aria-label="Asistente de Flujo Dev">
  <div class="wf-header" onclick="window.studioWorkflow && window.studioWorkflow.togglePanel()">
    <div class="wf-header-left">
      <span class="wf-title">⚡ Asistente de Flujo Dev (Pipeline 1-Click)</span>
      <div id="wfHeaderPills" class="wf-pills-row">
        <span class="wf-pill">Cargando estado…</span>
      </div>
    </div>
    <div class="wf-header-right" onclick="event.stopPropagation()">
      <span id="wfHeaderProfilerMini" class="wf-profiler-mini">Profiler: …</span>
      <button type="button" class="ts-icon-btn" title="Actualizar estado del pipeline y profiler" onclick="window.studioWorkflow && window.studioWorkflow.refreshAll()">🔄</button>
      <button type="button" class="ts-sidebar-toggle-btn" id="btnToggleWfPanel" onclick="window.studioWorkflow && window.studioWorkflow.togglePanel()">▾ Pipeline</button>
    </div>
  </div>

  <div class="wf-body" id="wfPipelineBody">
    <div id="wfStagesGrid" class="wf-stages-grid"></div>

    <div class="wf-actions-toolbar" id="wfActionsToolbar">
      <button type="button" class="wf-action-btn wf-btn-primary" data-wf-action="min" title="Compila theme.json, JIT CSS, minifica CSS/JS y genera Cache/assets-manifest.php" onclick="window.studioWorkflow.runAction('min')">
        <span>⚡ Compilar Assets (frame min)</span>
      </button>
      <button type="button" class="wf-action-btn" data-wf-action="theme-build" title="Compila App/Config/theme.json hacia _configTheme.css" onclick="window.studioWorkflow.runAction('theme-build')">
        <span>🎨 Compilar Tema</span>
      </button>
      <button type="button" class="wf-action-btn wf-btn-primary" data-wf-action="config-build" title="Compila configuración de producción y cifra secretos en Vault AEAD" onclick="window.studioWorkflow.runAction('config-build')">
        <span>🔐 Compilar Vault (config:build)</span>
      </button>
      <button type="button" class="wf-action-btn" data-wf-action="routes-scan" title="Escanea App/Route y genera App/Safety/routes_security.json" onclick="window.studioWorkflow.runAction('routes-scan')">
        <span>🔍 Escanear Rutas</span>
      </button>
      <button type="button" class="wf-action-btn" data-wf-action="cache-clear" title="Limpia Cache/Views/* e invalida OPcache local" onclick="window.studioWorkflow.runAction('cache-clear')">
        <span>🧹 Limpiar Caché</span>
      </button>
      <button type="button" class="wf-action-btn" data-wf-action="package" title="Genera el paquete ZIP inicial ligero en dist/" onclick="window.studioWorkflow.runAction('package')">
        <span>📦 Empaquetar ZIP</span>
      </button>
      <button type="button" class="wf-action-btn wf-btn-deploy" data-wf-action="deploy" title="Despliega el proyecto compilado hacia producción vía deploy.php" onclick="window.studioWorkflow.runAction('deploy')">
        <span>🚀 Desplegar a Producción</span>
      </button>
    </div>

    <div class="wf-bottom-grid">
      <div class="wf-card">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
          <strong style="font-size:0.77rem; color:var(--ts-text);">📊 Profiler de Entorno Local</strong>
          <button type="button" class="ts-icon-btn" style="padding:2px 6px; font-size:0.7rem;" onclick="window.studioWorkflow.refreshProfiler()" title="Refrescar Profiler">🔄</button>
        </div>
        <div id="wfProfilerMetrics" class="wf-profiler-metrics">
          <div class="wf-metric"><span class="wf-metric-k">Estado</span><span class="wf-metric-v">Cargando…</span></div>
        </div>
      </div>

      <div class="wf-card">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
          <strong style="font-size:0.77rem; color:var(--ts-text);">🧾 Resultado Última Acción</strong>
          <span id="wfOutputBadge" class="wf-pill">En espera</span>
        </div>
        <div id="wfOutputSummary" style="font-size:0.73rem; color:var(--ts-muted);">Ejecuta una acción 1-Click para ver su salida y estado.</div>
        <pre id="wfOutputPre" class="wf-output-pre" style="display:none;"></pre>
      </div>
    </div>
  </div>
</section>

<!-- Modal Guiado de Pasos Previos Faltantes -->
<div id="modalWorkflowPrerequisites" class="ts-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="wfPrereqTitle">
  <div class="ts-modal-box" style="max-width:560px;">
    <div class="ts-modal-title">
      <span id="wfPrereqTitle">⚠️ Acción bloqueada por requisitos previos</span>
      <button type="button" class="ts-icon-btn" onclick="window.studioWorkflow.closePrerequisiteModal()">✕</button>
    </div>
    <p id="wfPrereqIntro" style="font-size:0.83rem; color:var(--ts-text); font-weight:600; line-height:1.4;">
      No puedes ejecutar esta etapa antes de completar:
    </p>
    <div id="wfPrereqList" class="wf-prereq-list"></div>
    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
      <button type="button" class="ts-btn ts-btn-secondary" onclick="window.studioWorkflow.closePrerequisiteModal()">Cerrar</button>
      <button type="button" class="ts-btn ts-btn-primary" id="wfPrereqRetryBtn" onclick="window.studioWorkflow.retryBlockedAction()">🔄 Reintentar acción</button>
    </div>
  </div>
</div>

<script>
  (function () {
    const STORAGE_KEY = 'frame_studio_wf_collapsed';
    let lastReadiness = null;
    let lastProfiler = null;
    let pendingRetryAction = null;
    let runningActions = new Set();

    function esc(v) {
      return String(v === undefined || v === null ? '' : v)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    }

    function csrfToken() {
      const m = document.querySelector('meta[name="csrf-token"]');
      return m ? m.content : '';
    }

    function statusMeta(st) {
      if (st === 'ready') return { label: 'Listo', cls: 'is-ready', icon: '✅' };
      if (st === 'warning') return { label: 'Pendiente', cls: 'is-warning', icon: '⚠️' };
      return { label: 'Bloqueado', cls: 'is-blocked', icon: '⛔' };
    }

    function getActionLabel(action) {
      const map = {
        'min': 'Compilar Assets (frame min)',
        'theme-build': 'Compilar Tema',
        'config-build': 'Compilar Vault (config:build)',
        'routes-scan': 'Escanear Rutas',
        'cache-clear': 'Limpiar Caché',
        'package': 'Empaquetar ZIP',
        'deploy': 'Desplegar a Producción',
        'sync-receiver': 'Sincronizar deploy.php'
      };
      return map[action] || action;
    }

    function getFixButtonLabel(step) {
      if (step.fix_action === 'min') return '⚡ Ejecutar frame min ahora';
      if (step.fix_action === 'config-build') return '🔐 Compilar Vault ahora';
      if (step.fix_action === 'theme-build') return '🎨 Compilar Tema ahora';
      if (step.fix_action === 'sync-receiver') return '🔄 Sincronizar deploy.php ahora';
      if (step.target_tab === 'config') return '⚙️ Ir a Config (.env)';
      if (step.target_tab === 'themes') return '🎨 Ir a Temas';
      return '🔧 Ir a ' + (step.target_tab || 'Config');
    }

    function setCollapsed(collapsed) {
      const panel = document.getElementById('wfPipelinePanel');
      const btn = document.getElementById('btnToggleWfPanel');
      if (!panel) return;
      panel.classList.toggle('collapsed', !!collapsed);
      if (btn) {
        btn.textContent = collapsed ? '▾ Pipeline' : '▴ Ocultar';
      }
      try {
        localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
      } catch (e) {}
    }

    function renderReadiness(data) {
      lastReadiness = data;
      const stages = Array.isArray(data?.stages) ? data.stages : [];
      const actions = data?.actions || {};

      // 1. Header pills
      const headerPills = document.getElementById('wfHeaderPills');
      if (headerPills) {
        headerPills.innerHTML = stages.map(s => {
          const m = statusMeta(s.status);
          return `<span class="wf-pill ${m.cls}" title="${esc(s.summary || '')}">${m.icon} ${s.order}. ${esc(s.label.split(' ')[0])} · ${m.label}</span>`;
        }).join('');
      }

      // 2. Stages Grid
      const grid = document.getElementById('wfStagesGrid');
      if (grid) {
        grid.innerHTML = stages.map(s => {
          const m = statusMeta(s.status);
          const checksHtml = (s.checks || []).map(c => {
            const cm = statusMeta(c.status);
            return `<div class="wf-check-item" title="${esc(c.detail || '')}"><span>${cm.icon}</span><span>${esc(c.label)}</span></div>`;
          }).join('');
          return `
            <div class="wf-stage-card ${m.cls}" title="${esc(s.summary || '')}">
              <div class="wf-stage-head">
                <span class="wf-stage-name">${s.order}. ${esc(s.label)}</span>
                <span class="wf-pill ${m.cls}">${m.icon} ${m.label}</span>
              </div>
              <div class="wf-stage-summary">${esc(s.summary || '')}</div>
              <div class="wf-checks-list">${checksHtml}</div>
            </div>
          `;
        }).join('');
      }

      // 3. Action buttons state (visual hint, keep clickable so blocked clicks show guided modal!)
      document.querySelectorAll('[data-wf-action]').forEach(btn => {
        const act = btn.getAttribute('data-wf-action');
        const info = actions[act];
        if (!info) return;
        const isBlocked = info.ready === false;
        btn.classList.toggle('wf-btn-blocked', isBlocked);
        if (isBlocked && Array.isArray(info.blocked_by) && info.blocked_by.length > 0) {
          btn.title = 'Bloqueado: ' + info.blocked_by.map(b => b.label).join(' | ');
        }
      });

      // 4. Mirror inside Config Stage / Config Tab if present
      const cfgMirror = document.getElementById('cfgWorkflowMirrorStages');
      if (cfgMirror) {
        cfgMirror.innerHTML = stages.map(s => {
          const m = statusMeta(s.status);
          return `
            <div class="wf-stage-card ${m.cls}" title="${esc(s.summary || '')}">
              <div class="wf-stage-head">
                <span class="wf-stage-name">${s.order}. ${esc(s.label)}</span>
                <span class="wf-pill ${m.cls}">${m.icon} ${m.label}</span>
              </div>
              <div class="wf-stage-summary">${esc(s.summary || '')}</div>
            </div>
          `;
        }).join('');
      }
    }

    function renderProfiler(data) {
      lastProfiler = data;
      if (!data || !data.success) return;

      const op = data.opcache || {};
      const rt = data.routes || {};
      const db = data.database || {};
      const st = data.storage || {};

      const mini = document.getElementById('wfHeaderProfilerMini');
      if (mini) {
        const dbBadge = db.connected ? 'BD OK' : (db.database ? 'BD Error' : 'Sin BD');
        mini.textContent = `PHP ${data.php_version} · ${op.enabled ? 'OPcache ON' : 'OPcache OFF'} · ${rt.app_routes_count ?? 0} rutas · ${dbBadge}`;
      }

      const metricsHtml = `
        <div class="wf-metric">
          <span class="wf-metric-k">PHP Runtime</span>
          <span class="wf-metric-v">${esc(data.php_version)} (${esc(data.php_sapi || '')})</span>
        </div>
        <div class="wf-metric">
          <span class="wf-metric-k">OPcache</span>
          <span class="wf-metric-v">${op.enabled ? `Activo (${op.hit_rate}% hit, ${op.cached_scripts} scripts)` : 'Inactivo en este SAPI'}</span>
        </div>
        <div class="wf-metric">
          <span class="wf-metric-k">Rutas App/Route</span>
          <span class="wf-metric-v">${Number(rt.app_routes_count || 0)} ruta(s) (${Number(rt.route_files_count || 0)} arch.)</span>
        </div>
        <div class="wf-metric">
          <span class="wf-metric-k">Base de Datos</span>
          <span class="wf-metric-v" title="${esc(db.error || db.status || '')}" style="color:${db.connected ? 'var(--ts-success)' : (db.database ? 'var(--ts-danger)' : 'var(--ts-muted)')};">${esc(db.status || 'Sin configurar')}</span>
        </div>
        <div class="wf-metric">
          <span class="wf-metric-k">Cache/</span>
          <span class="wf-metric-v">${esc(st.cache?.human || '0 B')} (${Number(st.cache?.files || 0)} arch.)</span>
        </div>
        <div class="wf-metric">
          <span class="wf-metric-k">Logs/</span>
          <span class="wf-metric-v">${esc(st.logs?.human || '0 B')} (${Number(st.logs?.files || 0)} arch.)</span>
        </div>
      `;

      const container = document.getElementById('wfProfilerMetrics');
      if (container) container.innerHTML = metricsHtml;

      const cfgMirrorProf = document.getElementById('cfgProfilerMirrorMetrics');
      if (cfgMirrorProf) cfgMirrorProf.innerHTML = metricsHtml;
    }

    function setActionOutput(ok, title, outputText) {
      const badge = document.getElementById('wfOutputBadge');
      const summary = document.getElementById('wfOutputSummary');
      const pre = document.getElementById('wfOutputPre');
      if (badge) {
        badge.className = 'wf-pill ' + (ok ? 'is-ready' : 'is-blocked');
        badge.textContent = ok ? '✅ Completado' : '❌ Error / Bloqueado';
      }
      if (summary) summary.textContent = title || '';
      if (pre) {
        if (outputText && String(outputText).trim() !== '') {
          pre.style.display = 'block';
          pre.textContent = String(outputText).trim();
        } else {
          pre.style.display = 'none';
          pre.textContent = '';
        }
      }
    }

    function openPrerequisiteModal(action, missingSteps, message) {
      pendingRetryAction = action;
      const modal = document.getElementById('modalWorkflowPrerequisites');
      const title = document.getElementById('wfPrereqTitle');
      const intro = document.getElementById('wfPrereqIntro');
      const list = document.getElementById('wfPrereqList');
      const retryBtn = document.getElementById('wfPrereqRetryBtn');

      if (title) title.textContent = '⚠️ Requisitos previos para: ' + getActionLabel(action);
      if (intro) intro.textContent = 'No puedes ejecutar esta etapa antes de completar:';
      if (retryBtn) {
        retryBtn.style.display = action ? 'inline-flex' : 'none';
      }

      if (list) {
        const items = Array.isArray(missingSteps) && missingSteps.length > 0
          ? missingSteps
          : [{ step: 'unknown', label: 'Requisitos pendientes', detail: message || 'Revisa la configuración del proyecto.', target_tab: 'config', fix_action: null }];

        list.innerHTML = items.map((step, idx) => `
          <div class="wf-prereq-item">
            <div style="flex:1; min-width:200px;">
              <div style="font-size:0.82rem; font-weight:700; color:var(--ts-text); margin-bottom:2px;">${idx + 1}. ${esc(step.label)}</div>
              <div style="font-size:0.74rem; color:var(--ts-muted); line-height:1.35;">${esc(step.detail || '')}</div>
            </div>
            <button type="button" class="ts-btn ts-btn-primary" style="padding:5px 10px; font-size:0.75rem;" data-wf-fix-idx="${idx}">
              ${esc(getFixButtonLabel(step))}
            </button>
          </div>
        `).join('');

        list.querySelectorAll('[data-wf-fix-idx]').forEach(btn => {
          const idx = Number(btn.getAttribute('data-wf-fix-idx'));
          const step = items[idx];
          btn.addEventListener('click', async () => {
            if (!step) return;
            if (step.fix_action) {
              btn.disabled = true;
              const prev = btn.textContent;
              btn.textContent = '⏳ Ejecutando…';
              const ok = await resolveFixAction(step.fix_action);
              btn.disabled = false;
              btn.textContent = ok ? '✅ Listo' : prev;
              if (ok) {
                await refreshStatus();
                await refreshModalReadinessIfOpen();
              }
            } else {
              closePrerequisiteModal();
              if (typeof switchTab === 'function') {
                switchTab(step.target_tab || 'config');
              }
            }
          });
        });
      }

      if (modal) modal.classList.add('open');
    }

    function closePrerequisiteModal() {
      const modal = document.getElementById('modalWorkflowPrerequisites');
      if (modal) modal.classList.remove('open');
    }

    async function refreshModalReadinessIfOpen() {
      if (!pendingRetryAction || !lastReadiness || !lastReadiness.actions) return;
      const actInfo = lastReadiness.actions[pendingRetryAction];
      if (actInfo && actInfo.ready) {
        if (typeof showToast === 'function') {
          showToast('✅ Requisitos completados. Ya puedes reintentar ' + getActionLabel(pendingRetryAction));
        }
      } else if (actInfo && Array.isArray(actInfo.blocked_by)) {
        openPrerequisiteModal(pendingRetryAction, actInfo.blocked_by);
      }
    }

    async function resolveFixAction(fixAction) {
      if (fixAction === 'sync-receiver') {
        return await runSyncReceiverQuick();
      }
      return await runAction(fixAction, { skipLocalPrecheck: false, fromModal: true });
    }

    async function runSyncReceiverQuick() {
      try {
        const res = await fetch('/_frame/studio/deploy-sync-receiver', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken()
          },
          body: JSON.stringify({ push: false })
        });
        const data = await res.json();
        if (data.readiness) renderReadiness(data.readiness);
        if (data.success || data.local_synced) {
          if (typeof showToast === 'function') showToast('✅ deploy.php sincronizado localmente');
          setActionOutput(true, data.message || 'deploy.php sincronizado', data.output || '');
          return true;
        }
        if (typeof showToast === 'function') showToast('❌ ' + (data.message || 'Error sincronizando deploy.php'), 'error');
        setActionOutput(false, data.message || 'Error sincronizando deploy.php', data.output || '');
        return false;
      } catch (e) {
        if (typeof showToast === 'function') showToast('❌ Error de red sincronizando deploy.php', 'error');
        return false;
      }
    }

    async function retryBlockedAction() {
      const act = pendingRetryAction;
      if (!act) return;
      await refreshStatus();
      const info = lastReadiness?.actions?.[act];
      if (info && info.ready === false) {
        openPrerequisiteModal(act, info.blocked_by || []);
        return;
      }
      closePrerequisiteModal();
      await runAction(act);
    }

    function setButtonsBusy(action, busy) {
      document.querySelectorAll(`[data-wf-action="${action}"]`).forEach(btn => {
        if (busy) {
          if (!btn.dataset.wfOriginalHtml) {
            btn.dataset.wfOriginalHtml = btn.innerHTML;
          }
          btn.disabled = true;
          btn.innerHTML = '<span class="wf-spinner"></span> <span>Ejecutando…</span>';
        } else {
          btn.disabled = false;
          if (btn.dataset.wfOriginalHtml) {
            btn.innerHTML = btn.dataset.wfOriginalHtml;
          }
        }
      });
    }

    async function runAction(action, opts = {}) {
      if (runningActions.has(action)) return false;

      // Pre-check en UI usando estado más reciente si está disponible
      if (!opts.skipLocalPrecheck && lastReadiness?.actions?.[action]?.ready === false) {
        openPrerequisiteModal(action, lastReadiness.actions[action].blocked_by || []);
        return false;
      }

      const executeNow = async () => {
        runningActions.add(action);
        setButtonsBusy(action, true);
        try {
          const payload = Object.assign({}, opts.payload || {});
          const res = await fetch('/_frame/studio/api/actions/' + encodeURIComponent(action), {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-TOKEN': csrfToken()
            },
            body: JSON.stringify(payload)
          });
          const data = await res.json();

          if (data.readiness) {
            renderReadiness(data.readiness);
          } else {
            refreshStatus();
          }

          if (res.status === 422 && data.blocked) {
            setActionOutput(false, data.message || 'Acción bloqueada por prerrequisitos', '');
            openPrerequisiteModal(action, data.missingSteps || [], data.message);
            if (typeof showToast === 'function') {
              showToast('⚠️ ' + (data.message || 'Completa los pasos previos'), 'error');
            }
            return false;
          }

          if (data.success) {
            setActionOutput(true, data.message || 'Acción completada', data.output || '');
            if (typeof showToast === 'function') {
              showToast('✅ ' + (data.message || 'Acción completada'));
            }
            if (action === 'config-build' && typeof loadConfigState === 'function') {
              loadConfigState(true);
            }
            refreshProfiler();
            return true;
          } else {
            setActionOutput(false, data.message || 'Error ejecutando acción', data.output || '');
            if (typeof showToast === 'function') {
              showToast('❌ ' + (data.message || 'Error en ' + action), 'error');
            }
            return false;
          }
        } catch (e) {
          setActionOutput(false, 'Error de red ejecutando ' + action, '');
          if (typeof showToast === 'function') {
            showToast('❌ Error de red ejecutando ' + action, 'error');
          }
          return false;
        } finally {
          runningActions.delete(action);
          setButtonsBusy(action, false);
        }
      };

      if (action === 'deploy' && !opts.skipConfirm && typeof openConfirmModal === 'function') {
        return new Promise((resolve) => {
          openConfirmModal({
            icon: '🚀',
            title: 'Desplegar a Producción',
            message: 'Todos los requisitos previos están listos. ¿Confirmas ejecutar frame deploy hacia producción?',
            acceptText: 'Desplegar ahora',
            acceptClass: 'ts-btn-primary',
            onAccept: async () => {
              resolve(await executeNow());
            }
          });
        });
      }

      return await executeNow();
    }

    async function refreshStatus() {
      try {
        const res = await fetch('/_frame/studio/api/workflow/status');
        const data = await res.json();
        if (data && data.success) {
          renderReadiness(data);
        }
        return data;
      } catch (e) {
        return null;
      }
    }

    async function refreshProfiler() {
      try {
        const res = await fetch('/_frame/studio/api/profiler/summary');
        const data = await res.json();
        if (data && data.success) {
          renderProfiler(data);
        }
        return data;
      } catch (e) {
        return null;
      }
    }

    async function refreshAll() {
      await Promise.all([refreshStatus(), refreshProfiler()]);
    }

    window.studioWorkflow = {
      togglePanel() {
        const panel = document.getElementById('wfPipelinePanel');
        if (!panel) return;
        setCollapsed(!panel.classList.contains('collapsed'));
      },
      setCollapsed,
      refreshStatus,
      refreshProfiler,
      refreshAll,
      runAction,
      openPrerequisiteModal,
      closePrerequisiteModal,
      retryBlockedAction,
      getReadiness() { return lastReadiness; },
      getProfiler() { return lastProfiler; }
    };

    document.addEventListener('DOMContentLoaded', () => {
      let collapsed = true;
      try {
        const saved = localStorage.getItem(STORAGE_KEY);
        if (saved === '0') collapsed = false;
      } catch (e) {}
      setCollapsed(collapsed);
      refreshAll();
    });
  })();
</script>
