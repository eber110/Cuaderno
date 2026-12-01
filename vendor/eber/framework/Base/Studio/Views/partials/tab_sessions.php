<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<!-- TAB: BUSCADOR DE USUARIOS Y CONTROL DE SESIONES -->
<div id="tab-sessions" class="ts-tab-content">
  <div class="ts-section">
    <div class="ts-section-title">
      <span>Entorno de Consulta</span>
      <span id="sessDriverBadge" style="font-size:0.72rem; color:var(--ts-primary);">Local</span>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px; margin-bottom:10px;">
      <button type="button" class="ts-btn ts-btn-primary" id="btnSessTargetLocal" onclick="setSessionsTarget('local')" style="justify-content:center; padding:7px;">💻 Local</button>
      <button type="button" class="ts-btn ts-btn-secondary" id="btnSessTargetRemote" onclick="setSessionsTarget('remote')" style="justify-content:center; padding:7px;">🌐 Producción</button>
    </div>

    <div id="sessRemoteHintBox" style="display:none; background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.35); border-radius:8px; padding:8px 10px; font-size:0.74rem; color:#fcd34d; margin-bottom:10px; line-height:1.45;">
      <div id="sessRemoteHintMsg">Configura DEPLOY_URL, DEPLOY_TOKEN y SEED para consultar producción.</div>
      <button type="button" class="ts-btn ts-btn-secondary" style="margin-top:6px; padding:4px 8px; font-size:0.72rem;" onclick="switchTab('config')">⚙️ Ir a Config</button>
    </div>

    <div id="sessRemoteOpsBox" style="display:none; background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:9px 10px; margin-bottom:10px; flex-direction:column; gap:7px;">
      <div style="font-size:0.72rem; font-weight:700; color:#cbd5e1;">🚀 Despliegue y Receptor Remoto</div>
      <label style="display:flex; align-items:center; gap:6px; font-size:0.73rem; color:var(--ts-muted); cursor:pointer;">
        <input type="checkbox" id="sessDeployIncludeConfig">
        <span>Incluir Config / Vault (--config)</span>
      </label>
      <div style="display:flex; flex-direction:column; gap:6px;">
        <button type="button" class="ts-btn ts-btn-secondary" id="sessBtnSyncReceiver" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="studioTriggerSyncReceiver('sessions')">🔄 1. Sync deploy.php (--push)</button>
        <button type="button" class="ts-btn ts-btn-primary" id="sessBtnRunDeploy" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="studioTriggerDeploy('sessions')">🚀 2. Ejecutar frame deploy</button>
      </div>
      <div id="sessDeployResultBox" style="display:none; font-size:0.72rem; line-height:1.45; border-radius:6px; padding:7px 8px; border:1px solid var(--ts-border);"></div>
    </div>
  </div>

  <div class="ts-section">
    <div class="ts-section-title">
      <span>🔍 Buscador de Usuarios</span>
    </div>

    <div style="display:flex; flex-direction:column; gap:8px;">
      <input type="text" id="sessSearchInput" class="ts-input-text" placeholder="ID, email, usuario o IP…" onkeydown="if(event.key==='Enter'){ event.preventDefault(); searchUserSessions(); }">

      <select id="sessStatusFilter" class="ts-route-select" style="max-width:none; width:100%;" onchange="searchUserSessions()">
        <option value="all">Todos los registros</option>
        <option value="active">🟢 Con token activo</option>
        <option value="revoked">🚫 Con sesiones revocadas</option>
        <option value="logged_out">⚪ Cerraron sesión</option>
        <option value="expired">⌛ Expirados</option>
      </select>

      <button type="button" class="ts-btn ts-btn-primary" style="width:100%; justify-content:center;" onclick="searchUserSessions()">🔍 Buscar Usuarios</button>
    </div>
  </div>

  <div class="ts-section">
    <div class="ts-section-title">
      <span>Resultados</span>
      <span id="sessUsersCountBadge" style="font-size:0.72rem; color:var(--ts-muted);">0</span>
    </div>
    <div id="sessUsersList" style="display:flex; flex-direction:column; gap:6px; font-size:0.78rem; color:var(--ts-muted);">
      Presiona "Buscar Usuarios" para consultar registros.
    </div>
  </div>
</div>
