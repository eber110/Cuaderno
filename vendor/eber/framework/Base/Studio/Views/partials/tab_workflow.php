<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<!-- TAB: ASISTENTE DE FLUJO DEV / PIPELINE 1-CLICK -->
<div id="tab-workflow" class="ts-tab-content">
  <div class="ts-section">
    <div class="ts-section-title">
      <span>Estado del Repositorio</span>
      <button type="button" class="ts-icon-btn" style="padding:2px 6px; font-size:0.7rem;" onclick="window.studioWorkflow && window.studioWorkflow.refreshAll()" title="Re-evaluar checks y profiler">🔄</button>
    </div>

    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:9px 10px; margin-bottom:8px;">
      <span id="wfSidebarOverallBadge" class="wf-pill">Evaluando…</span>
      <span id="wfSidebarCounts" style="font-size:0.72rem; color:var(--ts-muted);">—</span>
    </div>
    <p style="font-size:0.72rem; color:var(--ts-muted); line-height:1.4;">
      Completa las 4 etapas en orden antes de empaquetar o desplegar a producción.
    </p>
  </div>

  <div class="ts-section">
    <div class="ts-section-title">
      <span>Acciones 1-Click</span>
    </div>
    <div style="display:flex; flex-direction:column; gap:6px;">
      <button type="button" class="ts-btn ts-btn-info" data-wf-action="min" style="width:100%; justify-content:center; padding:7px 10px; font-size:0.76rem;" title="Compila theme.json, JIT CSS, minifica CSS/JS y genera Cache/assets-manifest.php" onclick="window.studioWorkflow && window.studioWorkflow.runAction('min')">⚡ Compilar Assets (frame min)</button>
      <button type="button" class="ts-btn ts-btn-secondary" data-wf-action="theme-build" style="width:100%; justify-content:center; padding:7px 10px; font-size:0.76rem;" title="Compila App/Config/theme.json hacia _configTheme.css" onclick="window.studioWorkflow && window.studioWorkflow.runAction('theme-build')">🎨 Compilar Tema</button>
      <button type="button" class="ts-btn ts-btn-secondary" data-wf-action="config-build" style="width:100%; justify-content:center; padding:7px 10px; font-size:0.76rem;" title="Compila configuración de producción y cifra secretos en Vault AEAD" onclick="window.studioWorkflow && window.studioWorkflow.runAction('config-build')">🔐 Compilar Vault (config:build)</button>
      <button type="button" class="ts-btn ts-btn-secondary" data-wf-action="routes-scan" style="width:100%; justify-content:center; padding:7px 10px; font-size:0.76rem;" title="Escanea App/Route y genera App/Safety/routes_security.json" onclick="window.studioWorkflow && window.studioWorkflow.runAction('routes-scan')">🔍 Escanear Rutas</button>
      <button type="button" class="ts-btn ts-btn-secondary" data-wf-action="cache-clear" style="width:100%; justify-content:center; padding:7px 10px; font-size:0.76rem;" title="Limpia Cache/Views/* e invalida OPcache local" onclick="window.studioWorkflow && window.studioWorkflow.runAction('cache-clear')">🧹 Limpiar Caché</button>
      <button type="button" class="ts-btn ts-btn-secondary" data-wf-action="package" style="width:100%; justify-content:center; padding:7px 10px; font-size:0.76rem;" title="Genera el paquete ZIP inicial ligero en dist/" onclick="window.studioWorkflow && window.studioWorkflow.runAction('package')">📦 Empaquetar ZIP</button>
      <button type="button" class="ts-btn ts-btn-success" data-wf-action="deploy" style="width:100%; justify-content:center; padding:7px 10px; font-size:0.76rem;" title="Despliega el proyecto compilado hacia producción vía deploy.php" onclick="window.studioWorkflow && window.studioWorkflow.runAction('deploy')">🚀 Desplegar a Producción</button>
    </div>
  </div>

  <div class="ts-section">
    <div class="ts-section-title">
      <span>📊 Profiler de Entorno Local</span>
      <button type="button" class="ts-icon-btn" style="padding:2px 6px; font-size:0.7rem;" onclick="window.studioWorkflow && window.studioWorkflow.refreshProfiler()" title="Refrescar Profiler">🔄</button>
    </div>
    <div id="wfProfilerMetrics" class="wf-profiler-metrics">
      <div class="wf-metric"><span class="wf-metric-k">Estado</span><span class="wf-metric-v">Cargando…</span></div>
    </div>
  </div>
</div>
