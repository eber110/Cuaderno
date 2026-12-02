<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<!-- TAB: SEGURIDAD (Bloqueos, Rutas, Páginas de Error y Políticas) -->
<div id="tab-security" class="ts-tab-content">
  <div class="ts-section">
    <div class="ts-section-title">
      <span>Entorno de Seguridad</span>
      <span id="secTargetBadge" style="font-size:0.72rem; color:var(--ts-primary);">Local</span>
    </div>

    <div id="secRemoteHintBox" style="display:none; background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.35); border-radius:8px; padding:8px 10px; font-size:0.74rem; color:#fcd34d; margin-bottom:10px; line-height:1.45;">
      <div id="secRemoteHintMsg">Configura DEPLOY_URL, DEPLOY_TOKEN y SEED para consultar producción.</div>
      <button type="button" class="ts-btn ts-btn-secondary" style="margin-top:6px; padding:4px 8px; font-size:0.72rem;" onclick="switchTab('config')">⚙️ Ir a Config</button>
    </div>

    <div id="secRemoteOpsBox" style="display:none; background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:9px 10px; margin-bottom:10px; flex-direction:column; gap:7px;">
      <div style="font-size:0.72rem; font-weight:700; color:#cbd5e1;">🚀 Despliegue y Receptor Remoto</div>
      <label style="display:flex; align-items:center; gap:6px; font-size:0.73rem; color:var(--ts-muted); cursor:pointer;">
        <input type="checkbox" id="secDeployIncludeConfig">
        <span>Incluir Config / Vault (--config)</span>
      </label>
      <div style="display:flex; flex-direction:column; gap:6px;">
        <button type="button" class="ts-btn ts-btn-secondary" id="secBtnSyncReceiver" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="studioTriggerSyncReceiver('sec')">🔄 1. Sync deploy.php (--push)</button>
        <button type="button" class="ts-btn ts-btn-primary" id="secBtnRunDeploy" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="studioTriggerDeploy('sec')">🚀 2. Ejecutar frame deploy</button>
      </div>
      <div id="secDeployResultBox" style="display:none; font-size:0.72rem; line-height:1.45; border-radius:6px; padding:7px 8px; border:1px solid var(--ts-border);"></div>
    </div>

    <div id="secSummaryBox" style="background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:10px; font-size:0.76rem; color:var(--ts-muted); line-height:1.5;">
      Cargando estado de seguridad...
    </div>
  </div>

  <div class="ts-section">
    <div class="ts-section-title"><span>Secciones</span></div>
    <div id="secSectionsNav" style="display:flex; flex-direction:column; gap:4px;">
      <button type="button" class="ts-btn ts-btn-primary sec-nav-btn" data-sec-section="all" style="justify-content:flex-start; padding:7px 10px; font-size:0.78rem;" onclick="setSecuritySectionFilter('all', this)">🧭 Todas las secciones</button>
      <button type="button" class="ts-btn ts-btn-secondary sec-nav-btn" data-sec-section="blocks" style="justify-content:flex-start; padding:7px 10px; font-size:0.78rem;" onclick="setSecuritySectionFilter('blocks', this)">🚫 Bloqueos e Intrusiones</button>
      <button type="button" class="ts-btn ts-btn-secondary sec-nav-btn" data-sec-section="routes" style="justify-content:flex-start; padding:7px 10px; font-size:0.78rem;" onclick="setSecuritySectionFilter('routes', this)">🗺️ Rutas Accesibles</button>
      <button type="button" class="ts-btn ts-btn-secondary sec-nav-btn" data-sec-section="errors" style="justify-content:flex-start; padding:7px 10px; font-size:0.78rem;" onclick="setSecuritySectionFilter('errors', this)">📄 Páginas de Error</button>
      <button type="button" class="ts-btn ts-btn-secondary sec-nav-btn" data-sec-section="policy" style="justify-content:flex-start; padding:7px 10px; font-size:0.78rem;" onclick="setSecuritySectionFilter('policy', this)">⚙️ Políticas y Anti-Scraping</button>
    </div>
  </div>

  <div class="ts-section">
    <div class="ts-section-title"><span>Estado del Runtime</span></div>
    <div id="secRuntimeChecklist" style="background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:10px; font-size:0.75rem; color:var(--ts-muted); display:flex; flex-direction:column; gap:5px;">
      Cargando verificaciones...
    </div>
  </div>
</div>
