<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<style>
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
    border-color: rgba(239, 68, 68, 0.45);
    color: var(--ts-danger);
  }
  .wf-pill.is-running {
    background: rgba(56, 189, 248, 0.16);
    border-color: rgba(56, 189, 248, 0.45);
    color: var(--ts-primary);
  }
  .wf-stages-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(190px, 1fr));
    gap: 10px;
  }
  @media (max-width: 1200px) {
    .wf-stages-grid {
      grid-template-columns: repeat(2, minmax(180px, 1fr));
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
    border-radius: 10px;
    padding: 11px 12px;
    display: flex;
    flex-direction: column;
    gap: 7px;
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
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--ts-text);
  }
  .wf-stage-summary {
    font-size: 0.72rem;
    color: var(--ts-muted);
    line-height: 1.38;
  }
  .wf-checks-list {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin-top: 2px;
  }
  .wf-check-item {
    display: flex;
    align-items: flex-start;
    gap: 6px;
    font-size: 0.72rem;
    color: var(--ts-muted);
    line-height: 1.35;
  }
  .wf-check-item.is-actionable {
    color: var(--ts-text);
    cursor: pointer;
    border-radius: 5px;
    padding: 2px 4px;
    margin: -2px -4px;
    transition: background 0.12s ease;
  }
  .wf-check-item.is-actionable:hover {
    background: rgba(255, 255, 255, 0.05);
  }

  /* Bloque de pendientes y cómo solucionarlos */
  .wf-pending-box {
    background: var(--ts-surface);
    border: 1px solid var(--ts-border);
    border-radius: 12px;
    padding: 14px 16px;
    display: flex;
    flex-direction: column;
    gap: 10px;
  }
  .wf-pending-box.is-blocked {
    border-color: rgba(239, 68, 68, 0.45);
    border-left: 4px solid var(--ts-danger);
    background: linear-gradient(180deg, rgba(239, 68, 68, 0.06), var(--ts-surface) 70px);
  }
  .wf-pending-box.is-warning {
    border-color: rgba(245, 158, 11, 0.45);
    border-left: 4px solid var(--ts-warning);
    background: linear-gradient(180deg, rgba(245, 158, 11, 0.06), var(--ts-surface) 70px);
  }
  .wf-pending-box.is-ready {
    border-color: rgba(34, 197, 94, 0.35);
    border-left: 4px solid var(--ts-success);
    padding: 11px 16px;
  }
  .wf-pending-items {
    display: flex;
    flex-direction: column;
    gap: 8px;
  }
  .wf-pending-item {
    background: var(--ts-bg);
    border: 1px solid var(--ts-border);
    border-radius: 9px;
    padding: 10px 12px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
  }
  .wf-pending-item.is-blocked {
    border-left: 3px solid var(--ts-danger);
  }
  .wf-pending-item.is-warning {
    border-left: 3px solid var(--ts-warning);
  }

  .wf-action-btn.wf-btn-blocked,
  [data-wf-action].wf-btn-blocked {
    opacity: 0.78;
    border-style: dashed;
    border-color: rgba(245, 158, 11, 0.55);
  }
  .wf-btn-locked {
    opacity: 0.48 !important;
    cursor: not-allowed !important;
    pointer-events: none !important;
  }
  .wf-spinner {
    width: 12px;
    height: 12px;
    border: 2px solid rgba(255, 255, 255, 0.25);
    border-top-color: currentColor;
    border-radius: 50%;
    display: inline-block;
    animation: wfSpin 0.7s linear infinite;
    flex-shrink: 0;
  }
  @keyframes wfSpin {
    to { transform: rotate(360deg); }
  }
  .wf-profiler-metrics {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 6px;
  }
  .wf-metric {
    background: var(--ts-bg);
    border: 1px solid var(--ts-border);
    border-radius: 6px;
    padding: 6px 8px;
    display: flex;
    flex-direction: column;
    gap: 2px;
  }
  .wf-metric-k {
    font-size: 0.64rem;
    color: var(--ts-muted);
    text-transform: uppercase;
    letter-spacing: 0.04em;
  }
  .wf-metric-v {
    font-size: 0.73rem;
    font-weight: 700;
    color: var(--ts-text);
    word-break: break-word;
  }

  /* Consola grande de procesos y errores */
  .wf-console-card {
    flex: 1;
    min-height: 320px;
    background: var(--ts-surface);
    border: 1px solid var(--ts-border);
    border-radius: 12px;
    padding: 14px 16px;
    display: flex;
    flex-direction: column;
    gap: 10px;
  }
  #workflowSandboxView.wf-console-expanded .wf-pending-box,
  #workflowSandboxView.wf-console-expanded .wf-stages-grid {
    display: none !important;
  }
  .wf-console-body {
    flex: 1;
    min-height: 270px;
    background: #090d16;
    border: 1px solid var(--ts-border);
    border-radius: 10px;
    padding: 12px 14px;
    overflow-y: auto;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 0.78rem;
    line-height: 1.5;
    color: #e2e8f0;
    display: flex;
    flex-direction: column;
    gap: 10px;
  }
  .wf-console-entry {
    background: rgba(15, 23, 42, 0.85);
    border: 1px solid var(--ts-border);
    border-radius: 8px;
    padding: 10px 12px;
    display: flex;
    flex-direction: column;
    gap: 6px;
  }
  .wf-console-entry.is-ok {
    border-left: 3px solid var(--ts-success);
  }
  .wf-console-entry.is-error {
    border-left: 3px solid var(--ts-danger);
    background: rgba(127, 29, 29, 0.14);
  }
  .wf-console-entry.is-pending {
    border-left: 3px solid var(--ts-primary);
  }
  .wf-console-entry-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
    font-size: 0.74rem;
  }
  .wf-console-entry-pre {
    margin: 0;
    padding: 8px 10px;
    border-radius: 6px;
    background: rgba(2, 6, 23, 0.72);
    border: 1px solid rgba(148, 163, 184, 0.14);
    color: #e2e8f0;
    white-space: pre-wrap;
    word-break: break-word;
    font-family: inherit;
    font-size: 0.74rem;
    line-height: 1.48;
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

<!-- STAGE: ASISTENTE DE FLUJO DEV (PIPELINE 1-CLICK Y CONSOLA) -->
<div id="workflowSandboxView" style="display:none; flex-direction:column; flex:1; width:100%; align-self:stretch; min-height:0; overflow-y:auto; padding:20px; gap:16px; background:var(--ts-bg); border-radius:10px; border:1px solid var(--ts-border);">
  <!-- Bloque 1: Pendientes por resolver y guía de solución -->
  <section id="wfPendingSection" class="wf-pending-box is-ready">
    <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
      <div style="display:flex; flex-direction:column; gap:2px;">
        <h2 id="wfPendingTitle" style="font-size:0.98rem; font-weight:700; color:#fff; margin:0;">⚡ Evaluando preparación del repositorio…</h2>
        <p id="wfPendingSubtitle" style="font-size:0.78rem; color:var(--ts-muted); margin:0;">Verificando configuración, assets compilados, Vault y puente de despliegue.</p>
      </div>
      <div id="wfPendingHeaderPills" class="wf-pills-row"></div>
    </div>
    <div id="wfPendingItems" class="wf-pending-items" style="display:none;"></div>
  </section>

  <!-- Bloque 2: Etapas del Pipeline -->
  <div id="wfStagesGrid" class="wf-stages-grid"></div>

  <!-- Bloque 3: Consola de Procesos y Errores -->
  <section id="wfConsoleSection" class="wf-console-card">
    <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
      <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
        <h3 style="font-size:0.95rem; font-weight:700; color:#fff; margin:0;">🖥️ Consola de Procesos y Errores</h3>
        <span id="wfOutputBadge" class="wf-pill">En espera</span>
        <span id="wfConsoleCount" style="font-size:0.73rem; color:var(--ts-muted);">0 ejecuciones</span>
      </div>
      <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
        <div class="ts-mode-segmented" style="padding:2px;">
          <button type="button" class="ts-mode-btn active" id="wfConsoleFilterAll" style="padding:3px 9px; font-size:0.72rem;" onclick="window.studioWorkflow && window.studioWorkflow.setConsoleFilter('all')">Todos</button>
          <button type="button" class="ts-mode-btn" id="wfConsoleFilterErrors" style="padding:3px 9px; font-size:0.72rem;" onclick="window.studioWorkflow && window.studioWorkflow.setConsoleFilter('errors')">Solo errores</button>
        </div>
        <button type="button" class="ts-btn ts-btn-secondary" style="padding:5px 10px; font-size:0.75rem;" onclick="window.studioWorkflow && window.studioWorkflow.copyConsole()">📋 Copiar</button>
        <button type="button" class="ts-btn ts-btn-secondary" style="padding:5px 10px; font-size:0.75rem;" onclick="window.studioWorkflow && window.studioWorkflow.clearConsole()">🧹 Limpiar</button>
        <button type="button" class="ts-btn ts-btn-secondary" id="wfConsoleExpandBtn" style="padding:5px 10px; font-size:0.75rem;" onclick="window.studioWorkflow && window.studioWorkflow.toggleConsoleExpand()">⤢ Expandir</button>
      </div>
    </div>

    <div id="wfOutputSummary" style="font-size:0.76rem; color:var(--ts-muted);">
      Ejecuta cualquier acción del pipeline (`frame min`, `config:build`, `package`, `deploy`, etc.) para inspeccionar su salida y errores completos aquí.
    </div>

    <div id="wfConsoleBody" class="wf-console-body">
      <div id="wfConsoleEmpty" style="color:var(--ts-muted); padding:28px 16px; text-align:center;">
        Sin ejecuciones en esta sesión. Usa las acciones del panel izquierdo o la barra superior para iniciar un proceso.
      </div>
    </div>
  </section>
</div>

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
    let lastReadiness = null;
    let lastProfiler = null;
    let pendingRetryAction = null;
    let activePipelineAction = null;
    let consoleEntries = [];
    let consoleFilter = 'all';
    let consoleSeq = 0;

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
        'sync-receiver': 'Sincronizar deploy.php',
        'config-rollback': 'Rollback de Configuración'
      };
      return map[action] || action;
    }

    function getFixButtonLabel(step) {
      if (step.fix_action === 'min') return '⚡ Ejecutar frame min ahora';
      if (step.fix_action === 'config-build') return '🔐 Compilar Vault ahora';
      if (step.fix_action === 'theme-build') return '🎨 Compilar Tema ahora';
      if (step.fix_action === 'sync-receiver') return '🔄 Sincronizar deploy.php ahora';
      if (step.target_tab === 'config') return '⚙️ Ir a Config';
      if (step.target_tab === 'themes') return '🎨 Ir a Temas';
      if (step.target_tab === 'jsmodules') return '📦 Ir a Módulos JS';
      return '🔧 Ir a ' + (step.target_tab || 'Config');
    }

    function getCheckSolutionHint(check) {
      if (check.fix_action === 'min') {
        return 'Solución: Ejecuta `frame min` (botón directo a la derecha) para regenerar CSS/JS minificados y el manifiesto.';
      }
      if (check.fix_action === 'theme-build') {
        return 'Solución: Compila `theme.json` hacia `_configTheme.css` con el botón directo a la derecha.';
      }
      if (check.fix_action === 'config-build') {
        return 'Solución: Compila el perfil de Producción y cifra los secretos en el Vault AEAD (`config:build`).';
      }
      if (check.fix_action === 'sync-receiver') {
        return 'Solución: Regenera el receptor `deploy.php` conservando tu `DEPLOY_TOKEN` actual.';
      }
      if (check.target_tab === 'config') {
        return 'Solución: Abre Config, completa/genera el valor faltante y guarda el perfil (o cambia entre Dev/Producción arriba).';
      }
      if (check.target_tab === 'jsmodules') {
        return 'Solución: Revisa la configuración en Módulos JS y ejecuta "Guardar y Minificar" o `frame min`.';
      }
      if (check.target_tab === 'themes') {
        return 'Solución: Revisa o guarda la paleta en Temas y ejecuta la compilación del tema.';
      }
      return 'Solución: Revisa el detalle indicado y corrige la configuración pendiente.';
    }

    function collectPendingChecks(readiness) {
      const stages = Array.isArray(readiness?.stages) ? readiness.stages : [];
      const blocked = [];
      const warnings = [];
      stages.forEach(s => {
        (s.checks || []).forEach(c => {
          if (c.status === 'blocked') {
            blocked.push(Object.assign({}, c, { stageOrder: s.order, stageLabel: s.label }));
          } else if (c.status === 'warning') {
            warnings.push(Object.assign({}, c, { stageOrder: s.order, stageLabel: s.label }));
          }
        });
      });
      return { blocked, warnings, all: blocked.concat(warnings) };
    }

    function updateTopbarWorkflowAlert() {
      const alertBtn = document.getElementById('btnTopWorkflowAlert');
      const divider = document.getElementById('tsTopAlertDivider');
      const tabPill = document.getElementById('tabWfStatusPill');
      const topOverall = document.getElementById('wfTopOverallBadge');
      const sideOverall = document.getElementById('wfSidebarOverallBadge');
      const sideCounts = document.getElementById('wfSidebarCounts');

      const pending = collectPendingChecks(lastReadiness);
      const blockedCount = pending.blocked.length;
      const warnCount = pending.warnings.length;
      const totalPending = pending.all.length;
      const overall = lastReadiness?.overall_status || (totalPending === 0 ? 'ready' : (blockedCount > 0 ? 'blocked' : 'warning'));

      if (tabPill) {
        if (activePipelineAction !== null) {
          tabPill.className = 'wf-pill is-running';
          tabPill.textContent = '⏳ …';
        } else if (overall === 'blocked') {
          tabPill.className = 'wf-pill is-blocked';
          tabPill.textContent = `⛔ ${blockedCount}`;
        } else if (overall === 'warning') {
          tabPill.className = 'wf-pill is-warning';
          tabPill.textContent = `⚠️ ${warnCount}`;
        } else {
          tabPill.className = 'wf-pill is-ready';
          tabPill.textContent = '✅ OK';
        }
      }

      if (sideOverall) {
        const m = statusMeta(overall);
        sideOverall.className = 'wf-pill ' + m.cls;
        sideOverall.textContent = activePipelineAction !== null ? '⏳ Ejecutando…' : `${m.icon} ${overall === 'ready' ? 'Repo listo' : (overall === 'blocked' ? 'Repo no listo' : 'Con pendientes')}`;
      }
      if (sideCounts) {
        sideCounts.textContent = totalPending === 0
          ? '0 pendientes'
          : `${blockedCount} bloq · ${warnCount} adv`;
      }
      if (topOverall) {
        const m = statusMeta(overall);
        topOverall.className = 'wf-pill ' + m.cls;
        topOverall.textContent = `${m.icon} ${overall === 'ready' ? 'Repositorio listo' : (overall === 'blocked' ? `${blockedCount} bloqueo(s)` : `${warnCount} pendiente(s)`)}`;
      }

      if (!alertBtn) return;

      if (activePipelineAction !== null) {
        alertBtn.className = 'ts-btn ts-wf-alert-btn is-running';
        alertBtn.innerHTML = `<span class="wf-spinner"></span> <span>Ejecutando ${esc(activePipelineAction)}…</span>`;
        alertBtn.title = 'Proceso en ejecución. Haz clic para ver la consola en vivo.';
        alertBtn.style.display = 'inline-flex';
        if (divider) divider.style.display = 'inline-block';
        return;
      }

      if (!lastReadiness) {
        alertBtn.style.display = 'none';
        if (divider) divider.style.display = 'none';
        return;
      }

      if (overall === 'blocked') {
        alertBtn.className = 'ts-btn ts-wf-alert-btn is-blocked';
        alertBtn.innerHTML = `<span>🔴</span> <span>Repo no listo (${totalPending})</span>`;
        alertBtn.title = `${blockedCount} bloqueo(s) y ${warnCount} advertencia(s). Haz clic para ver cómo solucionarlo.`;
        alertBtn.style.display = 'inline-flex';
        if (divider) divider.style.display = 'inline-block';
      } else if (overall === 'warning') {
        alertBtn.className = 'ts-btn ts-wf-alert-btn is-warning';
        alertBtn.innerHTML = `<span>⚠️</span> <span>${warnCount} pendiente${warnCount === 1 ? '' : 's'}</span>`;
        alertBtn.title = 'Hay tareas recomendadas pendientes antes de desplegar. Haz clic para revisarlas.';
        alertBtn.style.display = 'inline-flex';
        if (divider) divider.style.display = 'inline-block';
      } else {
        alertBtn.style.display = 'none';
        if (divider) divider.style.display = 'none';
      }
    }

    function renderPendingSection(data) {
      const box = document.getElementById('wfPendingSection');
      const titleEl = document.getElementById('wfPendingTitle');
      const subEl = document.getElementById('wfPendingSubtitle');
      const pillsEl = document.getElementById('wfPendingHeaderPills');
      const itemsEl = document.getElementById('wfPendingItems');
      const stages = Array.isArray(data?.stages) ? data.stages : [];
      const pending = collectPendingChecks(data);
      const overall = data?.overall_status || 'ready';

      if (pillsEl) {
        pillsEl.innerHTML = stages.map(s => {
          const m = statusMeta(s.status);
          return `<span class="wf-pill ${m.cls}" title="${esc(s.summary || '')}">${m.icon} ${s.order}. ${esc(s.label.split(' ')[0])} · ${m.label}</span>`;
        }).join('');
      }

      if (!box || !titleEl || !subEl || !itemsEl) return;

      box.classList.remove('is-ready', 'is-warning', 'is-blocked');
      box.classList.add('is-' + overall);

      if (pending.all.length === 0) {
        titleEl.textContent = '✅ Repositorio listo para empaquetar y desplegar';
        subEl.textContent = 'Todas las verificaciones de configuración, assets compilados, Vault y receptor remoto están al día.';
        itemsEl.style.display = 'none';
        itemsEl.innerHTML = '';
        return;
      }

      const bCount = pending.blocked.length;
      const wCount = pending.warnings.length;
      titleEl.textContent = bCount > 0
        ? `⛔ Repositorio no listo (${bCount} bloqueo${bCount === 1 ? '' : 's'}${wCount > 0 ? ` · ${wCount} advertencia${wCount === 1 ? '' : 's'}` : ''})`
        : `⚠️ ${wCount} pendiente${wCount === 1 ? '' : 's'} recomendado${wCount === 1 ? '' : 's'} antes de desplegar`;
      subEl.textContent = 'Revisa cada punto y usa el botón de la derecha para resolverlo automáticamente o ir directo a la sección.';

      itemsEl.style.display = 'flex';
      itemsEl.innerHTML = pending.all.map((chk, idx) => {
        const cm = statusMeta(chk.status);
        const btnCls = chk.fix_action ? 'ts-btn ts-btn-info' : 'ts-btn ts-btn-secondary';
        return `
          <div class="wf-pending-item ${cm.cls}">
            <div style="flex:1; min-width:240px; display:flex; flex-direction:column; gap:3px;">
              <div style="display:flex; align-items:center; gap:7px; flex-wrap:wrap;">
                <span class="wf-pill ${cm.cls}">${cm.icon} ${cm.label}</span>
                <span style="font-size:0.71rem; color:var(--ts-muted);">Etapa ${esc(chk.stageOrder)}: ${esc(chk.stageLabel)}</span>
              </div>
              <div style="font-size:0.84rem; font-weight:700; color:#fff;">${esc(chk.label)}</div>
              <div style="font-size:0.75rem; color:#cbd5e1; line-height:1.4;">${esc(chk.detail || '')}</div>
              <div style="font-size:0.72rem; color:var(--ts-muted); line-height:1.35;">${esc(getCheckSolutionHint(chk))}</div>
            </div>
            <button type="button" class="${btnCls}" style="padding:7px 12px; font-size:0.76rem;" data-wf-pending-idx="${idx}">
              ${esc(getFixButtonLabel(chk))}
            </button>
          </div>
        `;
      }).join('');

      itemsEl.querySelectorAll('[data-wf-pending-idx]').forEach(btn => {
        const idx = Number(btn.getAttribute('data-wf-pending-idx'));
        const chk = pending.all[idx];
        btn.addEventListener('click', () => {
          if (!chk) return;
          if (chk.fix_action) {
            resolveCheckFix(chk.fix_action);
          } else if (typeof switchTab === 'function') {
            switchTab(chk.target_tab || 'config');
          }
        });
      });
    }

    function renderReadiness(data) {
      lastReadiness = data;
      const stages = Array.isArray(data?.stages) ? data.stages : [];
      const actions = data?.actions || {};

      renderPendingSection(data);

      const grid = document.getElementById('wfStagesGrid');
      if (grid) {
        grid.innerHTML = stages.map(s => {
          const m = statusMeta(s.status);
          const checksHtml = (s.checks || []).map(c => {
            const cm = statusMeta(c.status);
            const actionable = c.status !== 'ready';
            const attr = actionable
              ? `class="wf-check-item is-actionable" data-wf-check-fix="${esc(c.fix_action || '')}" data-wf-check-tab="${esc(c.target_tab || 'config')}"`
              : `class="wf-check-item"`;
            return `<div ${attr} title="${esc(c.detail || '')}"><span>${cm.icon}</span><span>${esc(c.label)}</span></div>`;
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

        grid.querySelectorAll('.wf-check-item.is-actionable').forEach(el => {
          el.addEventListener('click', () => {
            const fix = el.getAttribute('data-wf-check-fix');
            const tab = el.getAttribute('data-wf-check-tab');
            if (fix) {
              resolveCheckFix(fix);
            } else if (tab && typeof switchTab === 'function') {
              switchTab(tab);
            }
          });
        });
      }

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

      updateTopbarWorkflowAlert();
    }

    function renderProfiler(data) {
      lastProfiler = data;
      if (!data || !data.success) return;

      const op = data.opcache || {};
      const rt = data.routes || {};
      const db = data.database || {};
      const st = data.storage || {};

      const dbBadge = db.connected ? 'BD OK' : (db.database ? 'BD Error' : 'Sin BD');
      const miniText = `PHP ${data.php_version} · ${op.enabled ? 'OPcache ON' : 'OPcache OFF'} · ${rt.app_routes_count ?? 0} rutas · ${dbBadge}`;

      const topMini = document.getElementById('wfTopProfilerMini');
      if (topMini) topMini.textContent = miniText;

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
    }

    function formatTimeNow() {
      const d = new Date();
      return [d.getHours(), d.getMinutes(), d.getSeconds()]
        .map(n => String(n).padStart(2, '0'))
        .join(':');
    }

    function renderConsole() {
      const body = document.getElementById('wfConsoleBody');
      const countEl = document.getElementById('wfConsoleCount');
      const allBtn = document.getElementById('wfConsoleFilterAll');
      const errBtn = document.getElementById('wfConsoleFilterErrors');
      if (allBtn) allBtn.classList.toggle('active', consoleFilter === 'all');
      if (errBtn) errBtn.classList.toggle('active', consoleFilter === 'errors');
      if (countEl) {
        countEl.textContent = `${consoleEntries.length} ${consoleEntries.length === 1 ? 'ejecución' : 'ejecuciones'}`;
      }
      if (!body) return;

      const list = consoleFilter === 'errors'
        ? consoleEntries.filter(e => !e.pending && !e.ok)
        : consoleEntries;

      if (list.length === 0) {
        body.innerHTML = `<div style="color:var(--ts-muted); padding:28px 16px; text-align:center;">${
          consoleEntries.length === 0
            ? 'Sin ejecuciones en esta sesión. Usa las acciones del panel izquierdo o la barra superior para iniciar un proceso.'
            : 'No hay errores registrados en esta sesión.'
        }</div>`;
        return;
      }

      body.innerHTML = list.map(entry => {
        const cls = entry.pending ? 'is-pending' : (entry.ok ? 'is-ok' : 'is-error');
        const pillCls = entry.pending ? 'is-running' : (entry.ok ? 'is-ready' : 'is-blocked');
        const pillText = entry.pending ? '⏳ Ejecutando…' : (entry.ok ? '✅ Completado' : '❌ Error / Bloqueado');
        const hasOutput = entry.output && String(entry.output).trim() !== '';
        return `
          <div class="wf-console-entry ${cls}">
            <div class="wf-console-entry-head">
              <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <span style="color:var(--ts-muted);">[${esc(entry.time)}]</span>
                <strong style="color:#fff;">${esc(getActionLabel(entry.action || 'proceso'))}</strong>
                <span class="wf-pill ${pillCls}">${pillText}</span>
              </div>
              <span style="color:var(--ts-muted); font-size:0.71rem;">${esc(entry.title || '')}</span>
            </div>
            ${hasOutput ? `<pre class="wf-console-entry-pre">${esc(String(entry.output).trim())}</pre>` : ''}
          </div>
        `;
      }).join('');

      body.scrollTop = 0;
      if (typeof syncStudioFloatingScrolls === 'function') {
        requestAnimationFrame(syncStudioFloatingScrolls);
      }
    }

    function appendConsoleEntry(entryData) {
      const entry = {
        id: ++consoleSeq,
        time: formatTimeNow(),
        action: entryData?.action || 'proceso',
        title: entryData?.title || '',
        ok: !!entryData?.ok,
        pending: !!entryData?.pending,
        output: entryData?.output || ''
      };
      consoleEntries.unshift(entry);
      if (consoleEntries.length > 40) {
        consoleEntries = consoleEntries.slice(0, 40);
      }
      if (!entry.pending) {
        updateOutputHeader(entry.ok, entry.title);
      } else {
        updateOutputHeader(null, entry.title || 'Ejecutando ' + getActionLabel(entry.action) + '…');
      }
      renderConsole();
      return entry.id;
    }

    function updateConsoleEntry(entryId, patch) {
      const found = consoleEntries.find(e => e.id === entryId);
      if (!found) {
        appendConsoleEntry(patch);
        return;
      }
      Object.assign(found, patch || {});
      if (!found.pending) {
        updateOutputHeader(found.ok, found.title);
      }
      renderConsole();
    }

    function updateOutputHeader(okOrNull, title) {
      const badge = document.getElementById('wfOutputBadge');
      const summary = document.getElementById('wfOutputSummary');
      if (badge) {
        if (okOrNull === null) {
          badge.className = 'wf-pill is-running';
          badge.textContent = '⏳ Ejecutando…';
        } else {
          badge.className = 'wf-pill ' + (okOrNull ? 'is-ready' : 'is-blocked');
          badge.textContent = okOrNull ? '✅ Completado' : '❌ Error / Bloqueado';
        }
      }
      if (summary && title !== undefined) {
        summary.textContent = title || '';
      }
    }

    function setActionOutput(ok, title, outputText, actionName = 'proceso') {
      updateOutputHeader(ok, title);
      appendConsoleEntry({
        action: actionName,
        title: title,
        ok: ok,
        pending: false,
        output: outputText || ''
      });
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

    async function resolveCheckFix(fixAction) {
      if (!fixAction) return false;
      const ok = await resolveFixAction(fixAction);
      await refreshStatus();
      return ok;
    }

    async function runSyncReceiverQuick() {
      const entryId = appendConsoleEntry({
        action: 'sync-receiver',
        title: 'Sincronizando deploy.php local…',
        pending: true,
        output: ''
      });
      setGlobalPipelineBusy('sync-receiver');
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
          updateConsoleEntry(entryId, {
            ok: true,
            pending: false,
            title: data.message || 'deploy.php sincronizado',
            output: data.output || ''
          });
          return true;
        }
        if (typeof showToast === 'function') showToast('❌ ' + (data.message || 'Error sincronizando deploy.php'), 'error');
        updateConsoleEntry(entryId, {
          ok: false,
          pending: false,
          title: data.message || 'Error sincronizando deploy.php',
          output: data.output || ''
        });
        return false;
      } catch (e) {
        if (typeof showToast === 'function') showToast('❌ Error de red sincronizando deploy.php', 'error');
        updateConsoleEntry(entryId, {
          ok: false,
          pending: false,
          title: 'Error de red sincronizando deploy.php',
          output: ''
        });
        return false;
      } finally {
        setGlobalPipelineBusy(null);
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

    function getPipelineControls() {
      const set = new Set();
      document.querySelectorAll('[data-wf-action], #cfgBtnSyncReceiver, #cfgBtnRunDeploy, #btnTopCfgCompileVault, .cfg-backup-rollback-btn').forEach(el => set.add(el));
      return Array.from(set);
    }

    function isControlMatchingAction(btn, action) {
      if (!btn || !action) return false;
      if (btn.getAttribute('data-wf-action') === action) return true;
      if (action === 'sync-receiver' && btn.id === 'cfgBtnSyncReceiver') return true;
      if (action === 'deploy' && btn.id === 'cfgBtnRunDeploy') return true;
      if (action === 'config-build' && btn.id === 'btnTopCfgCompileVault') return true;
      return false;
    }

    function setGlobalPipelineBusy(actionOrNull) {
      activePipelineAction = actionOrNull || null;
      const controls = getPipelineControls();

      if (activePipelineAction !== null) {
        controls.forEach(btn => {
          if (!btn.dataset.wfOriginalHtml) {
            btn.dataset.wfOriginalHtml = btn.innerHTML;
          }
          btn.disabled = true;
          if (isControlMatchingAction(btn, activePipelineAction)) {
            btn.classList.remove('wf-btn-locked');
            btn.innerHTML = '<span class="wf-spinner"></span> <span>Ejecutando…</span>';
          } else {
            btn.classList.add('wf-btn-locked');
          }
        });
      } else {
        controls.forEach(btn => {
          btn.disabled = false;
          btn.classList.remove('wf-btn-locked');
          if (btn.dataset.wfOriginalHtml) {
            btn.innerHTML = btn.dataset.wfOriginalHtml;
          }
        });
      }
      updateTopbarWorkflowAlert();
    }

    async function runAction(action, opts = {}) {
      if (activePipelineAction !== null) {
        if (typeof showToast === 'function') {
          showToast('⏳ Ya hay un proceso en ejecución (' + getActionLabel(activePipelineAction) + '). Espera a que termine.', 'error');
        }
        return false;
      }

      if (!opts.skipLocalPrecheck && lastReadiness?.actions?.[action]?.ready === false) {
        openPrerequisiteModal(action, lastReadiness.actions[action].blocked_by || []);
        return false;
      }

      const executeNow = async (extraPayload = {}) => {
        const entryId = appendConsoleEntry({
          action: action,
          title: 'Ejecutando ' + getActionLabel(action) + '…',
          pending: true,
          output: ''
        });
        setGlobalPipelineBusy(action);
        try {
          const payload = Object.assign({}, opts.payload || {}, extraPayload || {});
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
            const missText = Array.isArray(data.missingSteps)
              ? data.missingSteps.map(s => `• ${s.label}: ${s.detail || ''}`).join('\n')
              : '';
            updateConsoleEntry(entryId, {
              ok: false,
              pending: false,
              title: data.message || 'Acción bloqueada por prerrequisitos',
              output: missText
            });
            openPrerequisiteModal(action, data.missingSteps || [], data.message);
            if (typeof showToast === 'function') {
              showToast('⚠️ ' + (data.message || 'Completa los pasos previos'), 'error');
            }
            return false;
          }

          if (data.success) {
            updateConsoleEntry(entryId, {
              ok: true,
              pending: false,
              title: data.message || 'Acción completada',
              output: data.output || ''
            });
            if (typeof showToast === 'function') {
              showToast('✅ ' + (data.message || 'Acción completada'));
            }
            if (action === 'config-build' && typeof loadConfigState === 'function') {
              loadConfigState(true);
            }
            if (action === 'deploy' && typeof window.onStudioDeployCompleted === 'function') {
              window.onStudioDeployCompleted(data, !!payload.include_config);
            }
            refreshProfiler();
            return true;
          } else {
            updateConsoleEntry(entryId, {
              ok: false,
              pending: false,
              title: data.message || 'Error ejecutando acción',
              output: data.output || ''
            });
            if (typeof showToast === 'function') {
              showToast('❌ ' + (data.message || 'Error en ' + action), 'error');
            }
            return false;
          }
        } catch (e) {
          updateConsoleEntry(entryId, {
            ok: false,
            pending: false,
            title: 'Error de red ejecutando ' + action,
            output: String(e && e.message ? e.message : '')
          });
          if (typeof showToast === 'function') {
            showToast('❌ Error de red ejecutando ' + action, 'error');
          }
          return false;
        } finally {
          setGlobalPipelineBusy(null);
        }
      };

      if (action === 'deploy' && !opts.skipConfirm && typeof openConfirmModal === 'function') {
        const defaultIncludeConfig = Boolean(window.__cfgHasPendingProdChanges);
        return new Promise((resolve) => {
          openConfirmModal({
            icon: '🚀',
            title: 'Desplegar a Producción',
            message: 'Todos los requisitos previos están listos. ¿Confirmas ejecutar frame deploy hacia producción?',
            acceptText: 'Desplegar ahora',
            acceptClass: 'ts-btn-primary',
            checkboxes: [
              {
                id: 'wfDeployIncludeConfig',
                label: 'Incluir Configuración y Vault de Producción (--config)',
                hint: 'Guarda automáticamente un backup local fechado (vigencia 30 días, nunca se sube al servidor) antes de actualizar producción.',
                checked: defaultIncludeConfig
              }
            ],
            onAccept: async (checkedMap) => {
              resolve(await executeNow({ include_config: !!(checkedMap && checkedMap.wfDeployIncludeConfig) }));
            },
            onCancel: () => {
              resolve(false);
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

    function openPanel(focusTarget = 'pending') {
      if (typeof switchTab === 'function') {
        switchTab('workflow');
      } else if (typeof setStageMode === 'function') {
        setStageMode('workflow');
      }
      requestAnimationFrame(() => {
        const id = focusTarget === 'console' ? 'wfConsoleSection' : 'wfPendingSection';
        const el = document.getElementById(id);
        if (el && typeof el.scrollIntoView === 'function') {
          el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      });
    }

    function clearConsole() {
      consoleEntries = [];
      updateOutputHeader(true, 'Consola limpia. Lista para nuevas ejecuciones.');
      const badge = document.getElementById('wfOutputBadge');
      if (badge) {
        badge.className = 'wf-pill';
        badge.textContent = 'En espera';
      }
      renderConsole();
    }

    function copyConsole() {
      if (consoleEntries.length === 0) {
        if (typeof showToast === 'function') showToast('ℹ️ No hay salidas en la consola para copiar');
        return;
      }
      const txt = consoleEntries.map(e => {
        const st = e.pending ? 'EJECUTANDO' : (e.ok ? 'OK' : 'ERROR');
        return `[${e.time}] [${st}] ${getActionLabel(e.action)} — ${e.title}\n${e.output || ''}`.trim();
      }).join('\n\n----------------------------------------\n\n');
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(txt).then(() => {
          if (typeof showToast === 'function') showToast('📋 Consola de procesos copiada');
        });
      }
    }

    function setConsoleFilter(mode) {
      consoleFilter = mode === 'errors' ? 'errors' : 'all';
      renderConsole();
    }

    function toggleConsoleExpand() {
      const stage = document.getElementById('workflowSandboxView');
      const btn = document.getElementById('wfConsoleExpandBtn');
      if (!stage) return;
      const expanded = stage.classList.toggle('wf-console-expanded');
      if (btn) btn.textContent = expanded ? '⤡ Ver todo' : '⤢ Expandir';
    }

    window.studioWorkflow = {
      openPanel,
      refreshStatus,
      refreshProfiler,
      refreshAll,
      runAction,
      resolveCheckFix,
      appendConsoleEntry,
      clearConsole,
      copyConsole,
      setConsoleFilter,
      toggleConsoleExpand,
      setGlobalBusy: setGlobalPipelineBusy,
      isBusy() { return activePipelineAction !== null; },
      getActiveAction() { return activePipelineAction; },
      openPrerequisiteModal,
      closePrerequisiteModal,
      retryBlockedAction,
      getReadiness() { return lastReadiness; },
      getProfiler() { return lastProfiler; }
    };

    document.addEventListener('DOMContentLoaded', () => {
      renderConsole();
      refreshAll();
    });
  })();
</script>
