<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<!-- TAB: CONFIGURACIÓN (.env, config.php y Vault) -->
<div id="tab-config" class="ts-tab-content">
  <div class="ts-section">
    <div class="ts-section-title">
      <span>Perfil de Configuración</span>
      <span id="cfgProfileBadge" style="font-size:0.72rem; color:var(--ts-primary);">Local (.env)</span>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px; margin-bottom:12px;">
      <button type="button" class="ts-btn ts-btn-primary" id="btnCfgProfileLocal" onclick="setConfigProfile('local')" style="justify-content:center; padding:7px;">💻 Local (.env)</button>
      <button type="button" class="ts-btn ts-btn-secondary" id="btnCfgProfileProd" onclick="setConfigProfile('production')" style="justify-content:center; padding:7px;">🛡️ Producción</button>
    </div>

    <div style="display:flex; flex-direction:column; gap:8px;">
      <button type="button" class="ts-btn ts-btn-success" style="width:100%; justify-content:center;" onclick="saveConfigProfile(false)">
        💾 Guardar Perfil Activo
      </button>
      <button type="button" class="ts-btn ts-btn-primary" id="btnCfgCompileVault" style="width:100%; justify-content:center;" onclick="compileProductionVault()">
        🔐 Compilar Producción + Vault
      </button>
      <button type="button" class="ts-btn ts-btn-secondary" id="btnCfgCloneLocal" style="width:100%; justify-content:center; display:none;" onclick="cloneNonSecretsFromLocal()">
        📋 Copiar no-secretos desde Local
      </button>
    </div>
  </div>

  <div class="ts-section">
    <div class="ts-section-title"><span>Secciones</span></div>
    <div id="cfgSectionsNav" style="display:flex; flex-direction:column; gap:4px;"></div>
  </div>

  <div class="ts-section">
    <div class="ts-section-title"><span>Estado del Vault en Producción</span></div>
    <div id="cfgVaultStatusBox" style="background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:10px; font-size:0.76rem; color:var(--ts-muted); line-height:1.5;">
      Cargando estado...
    </div>

    <div id="cfgRemoteOpsBox" style="display:none; flex-direction:column; gap:7px; margin-top:10px; background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:9px 10px;">
      <div style="font-size:0.72rem; font-weight:700; color:var(--ts-text);">🚀 Despliegue y Receptor Remoto</div>
      <label style="display:flex; align-items:center; gap:6px; font-size:0.73rem; color:var(--ts-muted); cursor:pointer;">
        <input type="checkbox" id="cfgDeployIncludeConfig" checked>
        <span>Incluir Config / Vault (--config)</span>
      </label>
      <button type="button" class="ts-btn ts-btn-secondary" id="cfgBtnSyncReceiver" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="studioTriggerSyncReceiver('config')">🔄 1. Sync deploy.php (--push)</button>
      <button type="button" class="ts-btn ts-btn-primary" id="cfgBtnRunDeploy" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="studioTriggerDeploy('config')">🚀 2. Ejecutar frame deploy</button>
      <div id="cfgDeployResultBox" style="display:none; font-size:0.72rem; line-height:1.45; border-radius:6px; padding:7px 8px; border:1px solid var(--ts-border);"></div>
    </div>
  </div>

  <div class="ts-section">
    <div class="ts-section-title">
      <span>Pipeline 1-Click</span>
      <button type="button" class="ts-icon-btn" style="padding:2px 6px; font-size:0.7rem;" onclick="window.studioWorkflow && window.studioWorkflow.refreshAll()" title="Actualizar estado del pipeline">🔄</button>
    </div>
    <div style="display:flex; flex-direction:column; gap:6px;">
      <button type="button" class="ts-btn ts-btn-secondary" data-wf-action="min" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="window.studioWorkflow && window.studioWorkflow.runAction('min')">⚡ Compilar Assets (frame min)</button>
      <button type="button" class="ts-btn ts-btn-secondary" data-wf-action="theme-build" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="window.studioWorkflow && window.studioWorkflow.runAction('theme-build')">🎨 Compilar Tema</button>
      <button type="button" class="ts-btn ts-btn-secondary" data-wf-action="routes-scan" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="window.studioWorkflow && window.studioWorkflow.runAction('routes-scan')">🔍 Escanear Rutas</button>
      <button type="button" class="ts-btn ts-btn-secondary" data-wf-action="cache-clear" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="window.studioWorkflow && window.studioWorkflow.runAction('cache-clear')">🧹 Limpiar Caché</button>
      <button type="button" class="ts-btn ts-btn-secondary" data-wf-action="package" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="window.studioWorkflow && window.studioWorkflow.runAction('package')">📦 Empaquetar ZIP</button>
      <button type="button" class="ts-btn ts-btn-primary" data-wf-action="deploy" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="window.studioWorkflow && window.studioWorkflow.runAction('deploy')">🚀 Desplegar a Producción</button>
    </div>
  </div>
</div>
