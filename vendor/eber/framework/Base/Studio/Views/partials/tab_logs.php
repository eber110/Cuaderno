<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<!-- TAB: LOGS EN VIVO (/Logs y logs del servidor) -->
<div id="tab-logs" class="ts-tab-content">
  <div class="ts-section">
    <div class="ts-section-title">
      <span>Origen de Logs</span>
      <span id="logsTargetBadge" style="font-size:0.72rem; color:var(--ts-primary);">Local</span>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px; margin-bottom:10px;">
      <button type="button" class="ts-btn ts-btn-primary" id="btnLogsTargetLocal" onclick="setLogsTarget('local')" style="justify-content:center; padding:7px;">💻 Local</button>
      <button type="button" class="ts-btn ts-btn-secondary" id="btnLogsTargetRemote" onclick="setLogsTarget('remote')" style="justify-content:center; padding:7px;">🌐 Producción</button>
    </div>

    <div id="logsRemoteHintBox" style="display:none; background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.35); border-radius:8px; padding:8px 10px; font-size:0.74rem; color:#fcd34d; margin-bottom:10px; line-height:1.45;">
      <div id="logsRemoteHintMsg">Configura DEPLOY_URL, DEPLOY_TOKEN y SEED para consultar producción.</div>
      <button type="button" class="ts-btn ts-btn-secondary" style="margin-top:6px; padding:4px 8px; font-size:0.72rem;" onclick="switchTab('config')">⚙️ Ir a Config</button>
    </div>

    <div id="logsRemoteOpsBox" style="display:none; background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:9px 10px; margin-bottom:10px; flex-direction:column; gap:7px;">
      <div style="font-size:0.72rem; font-weight:700; color:#cbd5e1;">🚀 Despliegue y Receptor Remoto</div>
      <label style="display:flex; align-items:center; gap:6px; font-size:0.73rem; color:var(--ts-muted); cursor:pointer;">
        <input type="checkbox" id="logsDeployIncludeConfig">
        <span>Incluir Config / Vault (--config)</span>
      </label>
      <div style="display:flex; flex-direction:column; gap:6px;">
        <button type="button" class="ts-btn ts-btn-secondary" id="logsBtnSyncReceiver" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="studioTriggerSyncReceiver('logs')">🔄 1. Sync deploy.php (--push)</button>
        <button type="button" class="ts-btn ts-btn-primary" id="logsBtnRunDeploy" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="studioTriggerDeploy('logs')">🚀 2. Ejecutar frame deploy</button>
      </div>
      <div id="logsDeployResultBox" style="display:none; font-size:0.72rem; line-height:1.45; border-radius:6px; padding:7px 8px; border:1px solid var(--ts-border);"></div>
    </div>

    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:8px 10px; margin-bottom:8px;">
      <label style="display:flex; align-items:center; gap:7px; cursor:pointer; font-size:0.8rem; font-weight:600; color:#fff;">
        <input type="checkbox" id="logsLiveToggle" checked onchange="onLogsLiveToggleChange(this.checked)">
        <span>🔴 En vivo (5s)</span>
      </label>
      <button type="button" class="ts-btn ts-btn-secondary" style="padding:5px 9px; font-size:0.74rem;" onclick="refreshLogsCatalogAndTail()">🔄 Refrescar</button>
    </div>
    <div id="logsTickStatus" style="font-size:0.72rem; color:var(--ts-muted);">Esperando selección de archivo…</div>
  </div>

  <div class="ts-section">
    <div class="ts-section-title">
      <span>🖥️ Logs del Servidor</span>
    </div>
    <div id="logsServerFilesList" style="display:flex; flex-direction:column; gap:5px; font-size:0.78rem; color:var(--ts-muted);">
      Cargando fuentes…
    </div>
  </div>

  <div class="ts-section">
    <div class="ts-section-title">
      <span>📁 Carpetas en /Logs</span>
      <span id="logsFolderCountBadge" style="font-size:0.72rem; color:var(--ts-muted);">0</span>
    </div>
    <div id="logsFoldersTree" style="display:flex; flex-direction:column; gap:8px; font-size:0.78rem; color:var(--ts-muted);">
      Cargando archivos…
    </div>
  </div>

  <div class="ts-section">
    <div class="ts-section-title">
      <span>➕ Rutas de Logs del Servidor</span>
    </div>
    <p style="font-size:0.72rem; color:var(--ts-muted); margin-bottom:8px; line-height:1.4;">
      Agrega rutas relativas en la raíz del proyecto (ej. <code>/error_log</code> o <code>/error_log.txt</code>). Por seguridad, el servidor bloquea archivos PHP, <code>.env</code>, claves y bases de datos.
    </p>
    <div style="display:flex; gap:6px; margin-bottom:8px;">
      <input type="text" id="logsExtraPathInput" class="ts-input-text" placeholder="/error_log" style="font-family:monospace; font-size:0.78rem;" onkeydown="if(event.key==='Enter'){ event.preventDefault(); addServerLogExtraPath(); }">
      <button type="button" class="ts-btn ts-btn-primary" style="padding:6px 10px; font-size:0.76rem;" onclick="addServerLogExtraPath()">Añadir</button>
    </div>
    <div id="logsExtraPathsList" style="display:flex; flex-direction:column; gap:4px;"></div>
  </div>
</div>
