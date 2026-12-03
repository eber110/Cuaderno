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
      <span>Perfil Activo</span>
      <span id="cfgProfileBadge" style="font-size:0.72rem; color:var(--ts-primary);">Local (.env)</span>
    </div>
    <p style="font-size:0.72rem; color:var(--ts-muted); line-height:1.4; margin-bottom:8px;">
      Cambia entre <strong>Dev (Local)</strong> y <strong>Producción</strong> desde la barra superior. Las acciones principales están arriba a la derecha.
    </p>
    <button type="button" class="ts-btn ts-btn-secondary" id="btnCfgCloneLocal" style="width:100%; justify-content:center; display:none;" onclick="cloneNonSecretsFromLocal()">
      📋 Copiar no-secretos desde Local
    </button>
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

  <style>
    #cfgBackupsDetails > summary { list-style: none; transition: background 0.15s ease; }
    #cfgBackupsDetails > summary::-webkit-details-marker { display: none; }
    #cfgBackupsDetails > summary:hover { background: var(--ts-surface-hover); }
    #cfgBackupsDetails[open] .cfg-backups-chevron { transform: rotate(90deg); }
  </style>
  <div id="cfgBackupsSection" class="ts-section" style="display:none;">
    <details id="cfgBackupsDetails" ontoggle="if (typeof syncStudioFloatingScrolls === 'function') requestAnimationFrame(syncStudioFloatingScrolls);" style="background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; overflow:hidden;">
      <summary style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding:9px 10px; cursor:pointer; user-select:none; font-size:0.78rem; font-weight:700; color:var(--ts-text);">
        <span style="display:inline-flex; align-items:center; gap:6px; min-width:0;">
          <span class="cfg-backups-chevron" style="display:inline-block; font-size:0.7rem; color:var(--ts-muted); transition:transform 0.15s ease;">▸</span>
          <span>🕒 Backups Locales</span>
        </span>
        <span id="cfgBackupsCount" class="ts-badge" style="font-size:0.68rem; padding:2px 7px;">0</span>
      </summary>
      <div style="padding:8px 10px 10px; border-top:1px solid var(--ts-border); display:flex; flex-direction:column; gap:8px;">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:6px;">
          <span style="font-size:0.7rem; color:var(--ts-muted); line-height:1.3;">30 días · Solo PC local</span>
          <button type="button" class="ts-btn ts-btn-secondary" style="padding:3px 8px; font-size:0.7rem;" onclick="loadConfigBackups()">🔄 Actualizar</button>
        </div>
        <div id="cfgBackupsList" style="display:flex; flex-direction:column; gap:7px; max-height:320px; overflow-y:auto; font-size:0.73rem; color:var(--ts-muted);">
          Cargando backups locales…
        </div>
      </div>
    </details>
  </div>
</div>
