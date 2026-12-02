<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<!-- STAGE: GESTOR VISUAL DE CONFIGURACIÓN Y VAULT -->
<div id="configSandboxView" style="display:none; flex-direction:column; flex:1; width:100%; align-self:stretch; min-height:0; overflow-y:auto; padding:22px; gap:18px; background:var(--ts-bg); border-radius:10px; border:1px solid var(--ts-border);">
  <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:16px 20px;">
    <div>
      <h2 style="font-size:1.1rem; font-weight:700; color:var(--ts-text); margin-bottom:4px;">⚙️ Configuración de Entorno y Vault Cifrado</h2>
      <p id="cfgStageSubtitle" style="font-size:0.82rem; color:var(--ts-muted);">Editando perfil Local (.env). Las constantes críticas del núcleo y URLs dinámicas están protegidas automáticamente.</p>
    </div>
    <span id="cfgHeaderProfilePill" class="ts-badge" style="font-size:0.76rem; padding:4px 10px;">💻 Local (.env)</span>
  </div>

  <!-- Barra de sincronización en vivo con Producción (solo perfil Producción) -->
  <section id="cfgRemoteSyncBar" style="display:none; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:12px 16px;">
    <div style="display:flex; flex-direction:column; gap:3px; min-width:220px; flex:1;">
      <div id="cfgRemoteSyncTitle" style="font-size:0.84rem; font-weight:700; color:var(--ts-text);">☁️ Estado en Producción</div>
      <div id="cfgRemoteSyncDetail" style="font-size:0.75rem; color:var(--ts-muted); line-height:1.4;">Consultando configuración activa en el servidor…</div>
    </div>
    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
      <button type="button" class="ts-btn ts-btn-secondary" id="cfgBtnApplyRemote" style="display:none; padding:6px 10px; font-size:0.76rem;" onclick="applyRemoteValuesToProductionForm()">📥 Cargar valores de Producción</button>
      <button type="button" class="ts-btn ts-btn-secondary" id="cfgBtnPullRemote" style="padding:6px 10px; font-size:0.76rem;" onclick="pullRemoteProductionConfig(true)">☁️ Leer de Producción</button>
    </div>
  </section>

  <!-- Backups locales automáticos de configuración (solo PC local, 30 días) -->
  <section id="cfgBackupsSection" style="display:none; flex-direction:column; gap:10px; background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:14px 18px;">
    <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px;">
      <div>
        <h3 style="font-size:0.92rem; font-weight:700; color:var(--ts-text);">🕒 Backups Locales de Configuración (30 días · Solo PC local)</h3>
        <p style="font-size:0.74rem; color:var(--ts-muted);">Se crean automáticamente antes de desplegar cambios de configuración. Nunca se suben al servidor y expiran a los 30 días.</p>
      </div>
      <button type="button" class="ts-btn ts-btn-secondary" style="padding:5px 10px; font-size:0.74rem;" onclick="loadConfigBackups()">🔄 Actualizar</button>
    </div>
    <div id="cfgBackupsList" style="display:flex; flex-direction:column; gap:8px; font-size:0.77rem; color:var(--ts-muted);">
      Cargando backups locales…
    </div>
  </section>

  <div id="cfgSectionsContainer" style="display:flex; flex-direction:column; gap:16px;"></div>
</div>

<script>
  let __cfgState = null;
  let __cfgActiveProfile = 'local';
  let __cfgActiveSection = 'all';
  let __cfgRemotePullState = null;
  let __cfgLastRemotePullAt = 0;
  let __cfgRemotePulling = false;
  let __cfgBackupsList = [];
  window.__cfgHasPendingProdChanges = false;

  async function loadConfigState(forceRefresh = false) {
    if (__cfgState && !forceRefresh) {
      renderConfigStage();
      if (__cfgActiveProfile === 'production') {
        pullRemoteProductionConfig(false);
        loadConfigBackups();
      }
      return;
    }
    try {
      const res = await fetch('/_frame/studio/config-state');
      const data = await res.json();
      if (!data.success) {
        showToast('❌ ' + (data.message || 'No se pudo cargar la configuración'));
        return;
      }
      __cfgState = data;
      renderConfigStage();
      if (__cfgActiveProfile === 'production') {
        pullRemoteProductionConfig(false);
        loadConfigBackups();
      }
    } catch (e) {
      showToast('❌ Error de red cargando configuración');
    }
  }

  function setConfigProfile(profile, opts = {}) {
    __cfgActiveProfile = (profile === 'production') ? 'production' : 'local';
    if (!opts.fromTopbar && typeof window.setStudioEnvMode === 'function' && typeof window.getStudioEnvMode === 'function' && window.getStudioEnvMode() !== __cfgActiveProfile) {
      window.setStudioEnvMode(__cfgActiveProfile, { fromConfig: true, skipNetwork: !!opts.skipNetwork });
      return;
    }
    const badge = document.getElementById('cfgProfileBadge');
    const headerPill = document.getElementById('cfgHeaderProfilePill');
    const btnClone = document.getElementById('btnCfgCloneLocal');
    const subtitle = document.getElementById('cfgStageSubtitle');
    const syncBar = document.getElementById('cfgRemoteSyncBar');
    const backupsSec = document.getElementById('cfgBackupsSection');

    if (badge) {
      badge.textContent = __cfgActiveProfile === 'production' ? 'Producción (Vault)' : 'Local (.env)';
    }
    if (headerPill) {
      headerPill.textContent = __cfgActiveProfile === 'production' ? '🛡️ Producción (Vault)' : '💻 Dev Local (.env)';
      headerPill.style.color = __cfgActiveProfile === 'production' ? '#6ee7b7' : 'var(--ts-primary)';
      headerPill.style.borderColor = __cfgActiveProfile === 'production' ? 'rgba(16, 185, 129, 0.4)' : 'rgba(56, 189, 248, 0.3)';
      headerPill.style.background = __cfgActiveProfile === 'production' ? 'rgba(16, 185, 129, 0.14)' : 'rgba(56, 189, 248, 0.15)';
    }
    if (btnClone) {
      btnClone.style.display = __cfgActiveProfile === 'production' ? 'flex' : 'none';
    }
    if (syncBar) {
      syncBar.style.display = __cfgActiveProfile === 'production' ? 'flex' : 'none';
    }
    if (backupsSec) {
      backupsSec.style.display = __cfgActiveProfile === 'production' ? 'flex' : 'none';
    }
    if (subtitle) {
      subtitle.textContent = __cfgActiveProfile === 'production'
        ? 'Editando perfil de Producción (sincronizado con el servidor al abrir y guardado localmente antes de cifrar al Vault).'
        : 'Editando perfil Local (.env). Las constantes críticas del núcleo y URLs dinámicas están protegidas automáticamente.';
    }
    if (__cfgState) {
      renderConfigStage();
    }
    if (__cfgActiveProfile === 'production' && !opts.skipNetwork) {
      pullRemoteProductionConfig(false);
      loadConfigBackups();
    }
  }

  function setConfigSectionFilter(secId) {
    __cfgActiveSection = secId || 'all';
    renderConfigStage();
  }

  function cloneNonSecretsFromLocal() {
    if (!__cfgState) return;
    const localVals = __cfgState.profiles.local || {};
    const prodVals = __cfgState.profiles.production || {};
    (__cfgState.fields || []).forEach(f => {
      if (f.storage === 'compiled' && f.key !== 'APP_ENV') {
        prodVals[f.key] = localVals[f.key];
      }
    });
    prodVals.APP_ENV = 'production';
    __cfgState.profiles.production = prodVals;
    renderConfigStage();
    showToast('📋 Valores no-secretos copiados al perfil de Producción.');
  }

  function onCfgFieldChange(key, value) {
    if (!__cfgState) return;
    if (!__cfgState.profiles[__cfgActiveProfile]) {
      __cfgState.profiles[__cfgActiveProfile] = {};
    }
    __cfgState.profiles[__cfgActiveProfile][key] = value;
    if (__cfgActiveProfile === 'production') {
      recomputePendingProdChanges();
    }
  }

  function recomputePendingProdChanges() {
    if (!__cfgState || !__cfgRemotePullState || !__cfgRemotePullState.success || !__cfgRemotePullState.values) {
      return;
    }
    const localProd = __cfgState.profiles.production || {};
    const remoteVals = __cfgRemotePullState.values || {};
    const diffs = [];
    (__cfgState.fields || []).forEach(f => {
      if (f.storage === 'local_only' || f.key === 'DEPLOY_URL') return;
      const a = localProd[f.key];
      const b = remoteVals[f.key];
      const normA = Array.isArray(a) ? a.join(',') : String(a ?? '');
      const normB = Array.isArray(b) ? b.join(',') : String(b ?? '');
      if (normA !== normB) diffs.push(f.key);
    });
    window.__cfgHasPendingProdChanges = diffs.length > 0;
    renderRemoteSyncBar(diffs);
  }

  function renderRemoteSyncBar(localDiffKeys = null) {
    const titleEl = document.getElementById('cfgRemoteSyncTitle');
    const detailEl = document.getElementById('cfgRemoteSyncDetail');
    const applyBtn = document.getElementById('cfgBtnApplyRemote');
    if (!titleEl || !detailEl) return;

    if (__cfgRemotePulling) {
      titleEl.textContent = '⏳ Consultando producción…';
      detailEl.textContent = 'Leyendo configuración y estado del Vault desde tu servidor sin afectar el tráfico.';
      if (applyBtn) applyBtn.style.display = 'none';
      return;
    }

    const st = __cfgRemotePullState;
    if (!st) {
      titleEl.textContent = '☁️ Estado en Producción';
      detailEl.textContent = 'Pulsa "Leer de Producción" para consultar la configuración activa en el servidor.';
      if (applyBtn) applyBtn.style.display = 'none';
      return;
    }

    if (!st.success) {
      if (st.needs_receiver_sync) {
        titleEl.textContent = '⚠️ Receptor remoto desactualizado';
        detailEl.textContent = st.message || 'Ejecuta Sync deploy.php (--push) una vez para habilitar la lectura en vivo.';
      } else if (st.not_configured) {
        titleEl.textContent = '⚪ Puente remoto no configurado';
        detailEl.textContent = st.message || 'Configura DEPLOY_URL, DEPLOY_TOKEN y SEED para consultar producción.';
      } else {
        titleEl.textContent = '⚠️ No se pudo consultar producción';
        detailEl.textContent = st.message || 'Verifica conexión HTTPS con el servidor.';
      }
      if (applyBtn) applyBtn.style.display = 'none';
      return;
    }

    const diffs = Array.isArray(localDiffKeys) ? localDiffKeys : (Array.isArray(st.diff_keys) ? st.diff_keys : []);
    window.__cfgHasPendingProdChanges = diffs.length > 0;

    const srcLabel = st.source === 'vault'
      ? `Vault AEAD (${st.cipher || 'cifrado'})`
      : (st.source === 'compiled_only' ? 'compiled.config.php' : (st.source === 'env' ? '.env remoto' : 'sin compilar'));
    const genInfo = st.generated_at ? ` · Compilado: ${st.generated_at}` : '';
    const keyInfo = st.key_matches === false ? ' · ⚠️ La clave maestra remota difiere de la local' : '';

    if (diffs.length === 0) {
      titleEl.textContent = '🟢 Sincronizado con Producción';
      detailEl.textContent = `Origen remoto: ${srcLabel}${genInfo}${keyInfo}`;
      if (applyBtn) applyBtn.style.display = 'none';
    } else {
      titleEl.textContent = `🟡 ${diffs.length} diferencia(s) respecto a Producción`;
      detailEl.textContent = `Claves distintas (${srcLabel}): ${diffs.slice(0, 8).join(', ')}${diffs.length > 8 ? '…' : ''}${keyInfo}`;
      if (applyBtn) applyBtn.style.display = 'inline-flex';
    }
  }

  async function pullRemoteProductionConfig(force = false) {
    const now = Date.now();
    if (!force && __cfgLastRemotePullAt > 0 && (now - __cfgLastRemotePullAt) < 30000 && __cfgRemotePullState) {
      renderRemoteSyncBar();
      return;
    }
    if (__cfgRemotePulling) return;

    __cfgRemotePulling = true;
    renderRemoteSyncBar();
    const pullBtn = document.getElementById('cfgBtnPullRemote');
    if (pullBtn) pullBtn.disabled = true;

    try {
      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const res = await fetch('/_frame/studio/config-pull-remote', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
        },
        body: JSON.stringify({})
      });
      const data = await res.json();
      __cfgRemotePullState = data;
      __cfgLastRemotePullAt = Date.now();

      if (data.success && data.values && __cfgState && !data.draft_exists) {
        __cfgState.profiles.production = Object.assign({}, __cfgState.profiles.production || {}, data.values);
        renderConfigStage();
      }
      if (force && data.success) {
        showToast(data.in_sync ? '🟢 Producción sincronizada con tu perfil local.' : `🟡 Producción leída: ${data.diff_keys.length} diferencia(s).`);
      }
    } catch (e) {
      __cfgRemotePullState = { success: false, message: 'Error de red consultando producción.' };
    } finally {
      __cfgRemotePulling = false;
      if (pullBtn) pullBtn.disabled = false;
      renderRemoteSyncBar();
    }
  }

  function applyRemoteValuesToProductionForm() {
    if (!__cfgState || !__cfgRemotePullState || !__cfgRemotePullState.values) return;
    __cfgState.profiles.production = Object.assign({}, __cfgState.profiles.production || {}, __cfgRemotePullState.values);
    window.__cfgHasPendingProdChanges = false;
    renderConfigStage();
    renderRemoteSyncBar([]);
    showToast('📥 Valores reales de producción cargados en el editor. Pulsa Guardar/Compilar si deseas conservarlos en local.');
  }

  async function loadConfigBackups() {
    const listEl = document.getElementById('cfgBackupsList');
    try {
      const res = await fetch('/_frame/studio/config-backups');
      const data = await res.json();
      if (data && data.success) {
        __cfgBackupsList = Array.isArray(data.backups) ? data.backups : [];
        renderConfigBackupsList();
      }
    } catch (e) {
      if (listEl) listEl.textContent = 'No se pudieron cargar los backups locales.';
    }
  }

  function renderConfigBackupsList() {
    const listEl = document.getElementById('cfgBackupsList');
    if (!listEl) return;
    if (!Array.isArray(__cfgBackupsList) || __cfgBackupsList.length === 0) {
      listEl.innerHTML = '<div style="padding:8px 10px; background:var(--ts-bg); border:1px dashed var(--ts-border); border-radius:8px;">Aún no hay backups locales. Se generará uno automáticamente cada vez que despliegues cambios de configuración.</div>';
      return;
    }

    const busy = window.studioWorkflow && typeof window.studioWorkflow.isBusy === 'function' && window.studioWorkflow.isBusy();
    const sourceLabels = {
      'remote_pre_deploy': 'Pre-Deploy (desde Producción)',
      'local_pre_deploy': 'Pre-Deploy (desde Local)',
      'pre_rollback': 'Pre-Rollback',
      'manual': 'Manual'
    };

    listEl.innerHTML = __cfgBackupsList.map(b => {
      const idEsc = escapeHtmlStudio(b.id || '');
      const dateStr = escapeHtmlStudio((b.created_at || '').replace('T', ' ').slice(0, 19));
      const daysLeft = Number(b.days_left ?? 0);
      const srcLabel = escapeHtmlStudio(sourceLabels[b.source] || b.source || 'Backup');
      const keys = Array.isArray(b.changed_keys) ? b.changed_keys : [];
      const keysHtml = keys.length > 0
        ? `Claves modificadas: <code>${escapeHtmlStudio(keys.slice(0, 6).join(', '))}${keys.length > 6 ? '…' : ''}</code>`
        : 'Snapshot completo';
      const compatWarn = b.key_compatible === false
        ? ' <span style="color:#f87171;">⚠️ Clave rotada</span>'
        : '';

      return `
        <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:9px 12px;">
          <div style="display:flex; flex-direction:column; gap:2px; min-width:220px; flex:1;">
            <div style="font-size:0.8rem; font-weight:700; color:var(--ts-text);">📦 ${dateStr} <span style="font-weight:500; font-size:0.71rem; color:var(--ts-primary);">· ${srcLabel}</span>${compatWarn}</div>
            <div style="font-size:0.71rem; color:var(--ts-muted);">${keysHtml} · Expira en <strong>${daysLeft} día(s)</strong></div>
          </div>
          <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <button type="button" class="ts-btn ts-btn-secondary" style="padding:4px 9px; font-size:0.73rem;" onclick="loadBackupIntoEditor('${idEsc}')">👁️ Cargar</button>
            <button type="button" class="ts-btn ts-btn-primary cfg-backup-rollback-btn ${busy ? 'wf-btn-locked' : ''}" ${busy ? 'disabled' : ''} style="padding:4px 9px; font-size:0.73rem;" onclick="confirmRollbackBackup('${idEsc}')">⏪ Rollback</button>
            <button type="button" class="ts-btn ts-btn-secondary" style="padding:4px 8px; font-size:0.73rem;" title="Eliminar backup local" onclick="deleteConfigBackup('${idEsc}')">🗑️</button>
          </div>
        </div>
      `;
    }).join('');
  }

  async function loadBackupIntoEditor(backupId) {
    try {
      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const res = await fetch('/_frame/studio/config-backups/load', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
        },
        body: JSON.stringify({ id: backupId })
      });
      const data = await res.json();
      if (!data.success || !data.values) {
        showToast('❌ ' + (data.message || 'No se pudo cargar el backup'), 'error');
        return;
      }
      if (__cfgState) {
        __cfgState.profiles.production = data.values;
        setConfigProfile('production');
        recomputePendingProdChanges();
      }
      showToast('👁️ Backup cargado en el editor (aún no guardado ni desplegado).');
    } catch (e) {
      showToast('❌ Error de red cargando backup');
    }
  }

  function confirmRollbackBackup(backupId) {
    if (window.studioWorkflow && window.studioWorkflow.isBusy()) {
      showToast('⏳ Ya hay un proceso en ejecución. Espera a que termine.', 'error');
      return;
    }
    openConfirmModal({
      icon: '⏪',
      title: 'Rollback de Configuración',
      message: `Se restaurará el snapshot ${backupId} en tu perfil de Producción y se recompilará el Vault. Antes se guardará un respaldo de seguridad del estado actual.`,
      acceptText: 'Ejecutar Rollback',
      acceptClass: 'ts-btn-primary',
      checkboxes: [
        {
          id: 'chkRollbackDeployNow',
          label: 'Desplegar inmediatamente a Producción (--config)',
          hint: 'Sube el Vault restaurado al servidor remoto automáticamente.',
          checked: true
        }
      ],
      onAccept: async (checkedMap) => {
        const deployNow = !!(checkedMap && checkedMap.chkRollbackDeployNow);
        if (window.studioWorkflow) window.studioWorkflow.setGlobalBusy('config-rollback');
        try {
          const csrfMeta = document.querySelector('meta[name="csrf-token"]');
          const res = await fetch('/_frame/studio/config-backups/rollback', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
            },
            body: JSON.stringify({ id: backupId, deploy: deployNow })
          });
          const data = await res.json();
          if (data.status && __cfgState) {
            __cfgState.status = data.status;
            renderConfigStatusBox();
          }
          if (Array.isArray(data.backups)) {
            __cfgBackupsList = data.backups;
            renderConfigBackupsList();
          }
          if (window.studioWorkflow) {
            window.studioWorkflow.refreshAll();
          }
          if (data.success) {
            showToast('⏪ ' + (data.message || 'Rollback completado'));
            await loadConfigState(true);
            if (deployNow) {
              __cfgLastRemotePullAt = 0;
              await pullRemoteProductionConfig(true);
            }
          } else {
            showToast('❌ ' + (data.message || 'Error ejecutando rollback'), 'error');
          }
        } catch (e) {
          showToast('❌ Error de red ejecutando rollback', 'error');
        } finally {
          if (window.studioWorkflow) window.studioWorkflow.setGlobalBusy(null);
        }
      }
    });
  }

  function deleteConfigBackup(backupId) {
    openConfirmModal({
      icon: '🗑️',
      title: 'Eliminar Backup Local',
      message: `¿Deseas eliminar el backup local ${backupId}? Esta acción no afecta al servidor remoto.`,
      acceptText: 'Eliminar',
      acceptClass: 'ts-btn-danger',
      onAccept: async () => {
        try {
          const csrfMeta = document.querySelector('meta[name="csrf-token"]');
          const res = await fetch('/_frame/studio/config-backups/delete', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
            },
            body: JSON.stringify({ id: backupId })
          });
          const data = await res.json();
          if (data.success) {
            __cfgBackupsList = Array.isArray(data.backups) ? data.backups : [];
            renderConfigBackupsList();
            showToast('🗑️ ' + (data.message || 'Backup eliminado'));
          } else {
            showToast('❌ ' + (data.message || 'No se pudo eliminar el backup'), 'error');
          }
        } catch (e) {
          showToast('❌ Error de red eliminando backup');
        }
      }
    });
  }

  window.onStudioDeployCompleted = function (data, includedConfig) {
    if (Array.isArray(data?.backups)) {
      __cfgBackupsList = data.backups;
      renderConfigBackupsList();
    } else if (includedConfig) {
      loadConfigBackups();
    }
    if (includedConfig && __cfgActiveProfile === 'production') {
      __cfgLastRemotePullAt = 0;
      pullRemoteProductionConfig(false);
    }
  };

  function toggleSecretInputVisibility(key) {
    const inp = document.getElementById('cfgInput_' + key);
    if (!inp) return;
    inp.type = (inp.type === 'password') ? 'text' : 'password';
  }

  async function generateCfgKey(key, type) {
    try {
      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const res = await fetch('/_frame/studio/config-generate-key', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
        },
        body: JSON.stringify({ type })
      });
      const data = await res.json();
      if (data.success && data.key) {
        onCfgFieldChange(key, data.key);
        const inp = document.getElementById('cfgInput_' + key);
        if (inp) {
          inp.value = data.key;
          inp.type = 'text';
        }
        showToast(`🔑 Nueva clave generada para ${key}`);
      }
    } catch (e) {
      showToast('❌ Error generando clave');
    }
  }

  function renderConfigStatusBox() {
    const box = document.getElementById('cfgVaultStatusBox');
    if (!box || !__cfgState) return;
    const st = __cfgState.status || {};
    box.innerHTML = `
      <div><strong>Algoritmo AEAD:</strong> <span style="color:var(--ts-primary);">${escapeHtmlStudio(st.cipher || 'N/A')}</span></div>
      <div><strong>compiled.config.php:</strong> ${st.compiledExists ? '✅ ' + formatBytesKb(st.compiledBytes) : '⚪ Sin compilar'}</div>
      <div><strong>secrets.vault.php:</strong> ${st.vaultExists ? '🔒 ' + formatBytesKb(st.vaultBytes) : '⚪ Sin compilar'}</div>
      <div><strong>vault.key.php:</strong> ${st.keyExists ? '🔑 Presente en App/Safety/' : '⚪ Se generará al compilar'}</div>
    `;
  }

  function renderConfigStage() {
    if (!__cfgState) return;
    renderConfigStatusBox();

    const nav = document.getElementById('cfgSectionsNav');
    if (nav) {
      const allBtn = `<button type="button" class="ts-btn ${__cfgActiveSection === 'all' ? 'ts-btn-primary' : 'ts-btn-secondary'}" style="justify-content:flex-start; padding:6px 10px; font-size:0.78rem;" onclick="setConfigSectionFilter('all')">📑 Todas las secciones</button>`;
      const secBtns = (__cfgState.sections || []).map(sec => `
        <button type="button" class="ts-btn ${__cfgActiveSection === sec.id ? 'ts-btn-primary' : 'ts-btn-secondary'}" style="justify-content:flex-start; padding:6px 10px; font-size:0.78rem;" onclick="setConfigSectionFilter('${sec.id}')">${sec.icon} ${escapeHtmlStudio(sec.label)}</button>
      `).join('');
      nav.innerHTML = allBtn + secBtns;
    }

    const container = document.getElementById('cfgSectionsContainer');
    if (!container) return;

    const values = __cfgState.profiles[__cfgActiveProfile] || {};
    const fields = __cfgState.fields || [];
    const sections = (__cfgState.sections || []).filter(s => __cfgActiveSection === 'all' || s.id === __cfgActiveSection);

    container.innerHTML = sections.map(sec => {
      const secFields = fields.filter(f => f.section === sec.id);
      const inputsHtml = secFields.map(f => {
        const val = values[f.key] !== undefined ? values[f.key] : f.default;
        const badgeColor = f.storage === 'vault'
          ? 'background:rgba(245,158,11,0.16); color:#fbbf24;'
          : (f.storage === 'local_only'
            ? 'background:rgba(148,163,184,0.16); color:var(--ts-muted);'
            : 'background:rgba(34,197,94,0.16); color:#4ade80;');
        const badgeLabel = f.storage === 'vault' ? '🔒 Vault AEAD' : (f.storage === 'local_only' ? '💻 Solo Local' : '⚡ OPcache');
        const isLockedProdEnv = (__cfgActiveProfile === 'production' && f.key === 'APP_ENV');

        let controlHtml = '';
        if (f.type === 'bool') {
          controlHtml = `
            <label style="display:flex; align-items:center; gap:8px; cursor:pointer; padding:6px 0;">
              <input type="checkbox" id="cfgInput_${f.key}" ${val ? 'checked' : ''} onchange="onCfgFieldChange('${f.key}', this.checked)">
              <span style="font-size:0.82rem; color:#fff;">${val ? 'Activado (true)' : 'Desactivado (false)'}</span>
            </label>
          `;
        } else if (f.type === 'enum') {
          const opts = (f.options || []).map(opt => `<option value="${escapeHtmlStudio(opt)}" ${String(val) === String(opt) ? 'selected' : ''}>${escapeHtmlStudio(opt)}</option>`).join('');
          controlHtml = `<select id="cfgInput_${f.key}" class="ts-input-text" ${isLockedProdEnv ? 'disabled' : ''} onchange="onCfgFieldChange('${f.key}', this.value)">${opts}</select>`;
        } else if (f.type === 'int') {
          controlHtml = `<input type="number" id="cfgInput_${f.key}" class="ts-input-text" value="${escapeHtmlStudio(val)}" ${f.min !== undefined ? 'min="' + f.min + '"' : ''} ${f.max !== undefined ? 'max="' + f.max + '"' : ''} oninput="onCfgFieldChange('${f.key}', this.value)">`;
        } else if (f.type === 'list') {
          const listStr = Array.isArray(val) ? val.join(', ') : String(val || '');
          controlHtml = `<input type="text" id="cfgInput_${f.key}" class="ts-input-text" style="font-family:monospace;" value="${escapeHtmlStudio(listStr)}" oninput="onCfgFieldChange('${f.key}', this.value)">`;
        } else if (f.type === 'secret') {
          const genBtn = f.generatable
            ? `<button type="button" class="ts-btn ts-btn-secondary" style="padding:4px 8px; font-size:0.74rem;" onclick="generateCfgKey('${f.key}', '${f.generatable}')">🔑 Generar</button>`
            : '';
          controlHtml = `
            <div style="display:flex; gap:6px;">
              <input type="password" id="cfgInput_${f.key}" class="ts-input-text" style="font-family:monospace;" value="${escapeHtmlStudio(val)}" oninput="onCfgFieldChange('${f.key}', this.value)">
              <button type="button" class="ts-btn ts-btn-secondary" style="padding:4px 8px; font-size:0.74rem;" onclick="toggleSecretInputVisibility('${f.key}')">👁️</button>
              ${genBtn}
            </div>
          `;
        } else {
          controlHtml = `<input type="text" id="cfgInput_${f.key}" class="ts-input-text" value="${escapeHtmlStudio(val)}" oninput="onCfgFieldChange('${f.key}', this.value)">`;
        }

        return `
          <div style="background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:11px; display:flex; flex-direction:column; gap:6px;">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:6px;">
              <label for="cfgInput_${f.key}" style="font-size:0.82rem; font-weight:600; color:#fff;">${escapeHtmlStudio(f.label)} <code style="color:var(--ts-muted); font-size:0.7rem;">${f.key}</code></label>
              <span style="font-size:0.66rem; padding:2px 6px; border-radius:999px; ${badgeColor}">${badgeLabel}</span>
            </div>
            ${controlHtml}
            <div style="font-size:0.72rem; color:var(--ts-muted);">${escapeHtmlStudio(f.help)}</div>
          </div>
        `;
      }).join('');

      return `
        <section style="background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:16px 20px;">
          <div style="margin-bottom:12px;">
            <h3 style="font-size:0.96rem; font-weight:700; color:#fff;">${sec.icon} ${escapeHtmlStudio(sec.label)}</h3>
            <p style="font-size:0.76rem; color:var(--ts-muted);">${escapeHtmlStudio(sec.desc)}</p>
          </div>
          <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(320px, 1fr)); gap:12px;">
            ${inputsHtml}
          </div>
        </section>
      `;
    }).join('');
    if (typeof syncStudioFloatingScrolls === 'function') {
      requestAnimationFrame(syncStudioFloatingScrolls);
    }
  }

  async function saveConfigProfile(compileAfter = false) {
    if (!__cfgState) return;
    try {
      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const res = await fetch('/_frame/studio/config-save', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
        },
        body: JSON.stringify({
          profile: __cfgActiveProfile,
          values: __cfgState.profiles[__cfgActiveProfile] || {},
          compile: !!compileAfter
        })
      });
      const data = await res.json();
      if (data.success) {
        if (data.status) __cfgState.status = data.status;
        renderConfigStatusBox();
        if (window.studioWorkflow) window.studioWorkflow.refreshAll();
        showToast('✅ ' + data.message);
      } else {
        const firstErr = data.errors ? Object.entries(data.errors).map(([k, v]) => `${k}: ${v}`).join(' | ') : '';
        showToast('❌ ' + (firstErr || data.message || 'Error al guardar'));
      }
    } catch (e) {
      showToast('❌ Error de red al guardar perfil');
    }
  }

  async function compileProductionVault() {
    if (!__cfgState) return;
    if (window.studioWorkflow && window.studioWorkflow.isBusy()) {
      showToast('⏳ Ya hay un proceso en ejecución. Espera a que termine.', 'error');
      return;
    }
    if (window.studioWorkflow) window.studioWorkflow.setGlobalBusy('config-build');
    try {
      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const res = await fetch('/_frame/studio/api/actions/config-build', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
        },
        body: JSON.stringify({
          values: __cfgState.profiles.production || {}
        })
      });
      const data = await res.json();
      if (data.readiness && window.studioWorkflow) {
        window.studioWorkflow.refreshStatus();
      }
      if (res.status === 422 && data.blocked) {
        if (window.studioWorkflow) {
          window.studioWorkflow.openPrerequisiteModal('config-build', data.missingSteps || [], data.message);
          window.studioWorkflow.appendConsoleEntry({
            action: 'config-build',
            title: data.message || 'Compilación de Vault bloqueada',
            ok: false,
            output: Array.isArray(data.missingSteps) ? data.missingSteps.map(s => `• ${s.label}: ${s.detail || ''}`).join('\n') : ''
          });
        }
        showToast('⚠️ ' + (data.message || 'Completa los pasos previos antes de compilar el Vault'), 'error');
        return;
      }
      if (data.success) {
        if (data.status) __cfgState.status = data.status;
        renderConfigStatusBox();
        const cfgOpsBox = document.getElementById('cfgRemoteOpsBox');
        if (cfgOpsBox) cfgOpsBox.style.display = 'flex';
        if (window.studioWorkflow) {
          window.studioWorkflow.refreshAll();
          window.studioWorkflow.appendConsoleEntry({
            action: 'config-build',
            title: `Vault compilado (${data.cipher}): ${data.envCount} vars + ${data.secretsCount} secretos`,
            ok: true,
            output: data.output || ''
          });
        }
        recomputePendingProdChanges();
        showToast(`🔐 Compilado (${data.cipher}): ${data.envCount} vars + ${data.secretsCount} secretos cifrados.`);
      } else {
        if (window.studioWorkflow) {
          window.studioWorkflow.appendConsoleEntry({
            action: 'config-build',
            title: data.message || 'No se pudo compilar el Vault',
            ok: false,
            output: data.output || ''
          });
        }
        showToast('❌ ' + (data.message || 'No se pudo compilar el Vault'));
      }
    } catch (e) {
      if (window.studioWorkflow) {
        window.studioWorkflow.appendConsoleEntry({
          action: 'config-build',
          title: 'Error de red al compilar producción',
          ok: false,
          output: String(e && e.message ? e.message : '')
        });
      }
      showToast('❌ Error de red al compilar producción');
    } finally {
      if (window.studioWorkflow) window.studioWorkflow.setGlobalBusy(null);
    }
  }

  async function testConfigDatabase() {
    if (!__cfgState) return;
    const vals = __cfgState.profiles[__cfgActiveProfile] || {};
    try {
      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const res = await fetch('/_frame/studio/config-test-db', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
        },
        body: JSON.stringify({
          DB_CONNECTION: vals.DB_CONNECTION,
          DB_HOST: vals.DB_HOST,
          DB_PORT: vals.DB_PORT,
          DB_DATABASE: vals.DB_DATABASE,
          DB_USERNAME: vals.DB_USERNAME,
          DB_PASSWORD: vals.DB_PASSWORD,
          DB_CHARSET: vals.DB_CHARSET
        })
      });
      const data = await res.json();
      if (window.studioWorkflow) window.studioWorkflow.refreshProfiler();
      showToast((data.success ? '✅ ' : '❌ ') + data.message);
    } catch (e) {
      showToast('❌ Error probando conexión BD');
    }
  }

  function renderStudioDeployResult(ctx, res) {
    const box = document.getElementById(ctx + 'DeployResultBox');
    if (!box) return;
    box.style.display = 'block';
    box.textContent = '';

    if (res && res.success) {
      box.style.background = 'rgba(34,197,94,0.12)';
      box.style.borderColor = 'rgba(34,197,94,0.35)';
      box.style.color = '#86efac';
    } else if (res && res.needs_manual_first_upload) {
      box.style.background = 'rgba(245,158,11,0.12)';
      box.style.borderColor = 'rgba(245,158,11,0.4)';
      box.style.color = '#fcd34d';
    } else {
      box.style.background = 'rgba(239,68,68,0.12)';
      box.style.borderColor = 'rgba(239,68,68,0.35)';
      box.style.color = '#fca5a5';
    }

    const msgEl = document.createElement('div');
    msgEl.style.fontWeight = '600';
    msgEl.textContent = (res && res.message) ? res.message : 'Operación finalizada.';
    box.appendChild(msgEl);

    if (res && res.output) {
      const det = document.createElement('details');
      det.style.marginTop = '6px';
      const sum = document.createElement('summary');
      sum.style.cssText = 'cursor:pointer; font-size:0.7rem; opacity:0.9;';
      sum.textContent = 'Ver salida de consola';
      const pre = document.createElement('pre');
      pre.style.cssText = 'margin-top:5px; white-space:pre-wrap; word-break:break-word; font-family:monospace; font-size:0.68rem; color:#e2e8f0; background:#090d16; padding:6px; border-radius:5px; max-height:180px; overflow:auto;';
      pre.textContent = res.output;
      det.appendChild(sum);
      det.appendChild(pre);
      box.appendChild(det);
    }
  }

  window.studioTriggerSyncReceiver = function (ctx) {
    if (window.studioWorkflow && window.studioWorkflow.isBusy()) {
      showToast('⏳ Ya hay un proceso en ejecución. Espera a que termine.', 'error');
      return;
    }
    openConfirmModal({
      icon: '🔄',
      title: 'Sincronizar deploy.php (--push)',
      message: 'Se regenerará el deploy.php local conservando DEPLOY_TOKEN y se intentará actualizar automáticamente el deploy.php en producción mediante firma HMAC-SHA256.',
      acceptText: 'Sincronizar y subir',
      acceptClass: 'ts-btn-primary',
      onAccept: async () => {
        if (window.studioWorkflow) window.studioWorkflow.setGlobalBusy('sync-receiver');
        const btn = document.getElementById(ctx + 'BtnSyncReceiver');
        const prevTxt = btn ? btn.textContent : '';
        if (btn) {
          btn.disabled = true;
          btn.textContent = '⏳ Sincronizando…';
        }
        try {
          const csrfMeta = document.querySelector('meta[name="csrf-token"]');
          const res = await fetch('/_frame/studio/deploy-sync-receiver', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
            },
            body: JSON.stringify({ push: true })
          });
          const data = await res.json();
          renderStudioDeployResult(ctx, data);
          if (window.studioWorkflow) {
            window.studioWorkflow.refreshStatus();
            window.studioWorkflow.appendConsoleEntry({
              action: 'sync-receiver',
              title: data.message || (data.success ? 'deploy.php sincronizado' : 'Error en sync-receiver'),
              ok: !!data.success,
              output: data.output || ''
            });
          }
          if (data.success) {
            showToast('✅ deploy.php actualizado en producción');
            if (__cfgActiveProfile === 'production') {
              __cfgLastRemotePullAt = 0;
              pullRemoteProductionConfig(false);
            }
            if (ctx === 'logs' && typeof loadLogsCatalog === 'function') loadLogsCatalog(true);
            if (ctx === 'sessions' && typeof searchUserSessions === 'function') searchUserSessions();
            if (ctx === 'sec' && typeof loadSecurityState === 'function') loadSecurityState(true);
            if (ctx === 'seo' && typeof loadSeoState === 'function') loadSeoState(true);
          } else if (data.needs_manual_first_upload) {
            showToast('⚠️ deploy.php local listo; súbelo 1 vez por cPanel/FTP');
          } else {
            showToast('❌ ' + (data.message || 'Error en sync-receiver'));
          }
        } catch (e) {
          showToast('❌ Error de red ejecutando sync-receiver');
        } finally {
          if (window.studioWorkflow) window.studioWorkflow.setGlobalBusy(null);
          if (btn) {
            btn.disabled = false;
            btn.textContent = prevTxt || '🔄 1. Sync deploy.php (--push)';
          }
        }
      }
    });
  };

  window.studioTriggerDeploy = function (ctx) {
    if (window.studioWorkflow && window.studioWorkflow.isBusy()) {
      showToast('⏳ Ya hay un proceso en ejecución. Espera a que termine.', 'error');
      return;
    }
    const chk = document.getElementById(ctx + 'DeployIncludeConfig');
    const includeConfig = chk ? !!chk.checked : false;
    openConfirmModal({
      icon: '🚀',
      title: 'Ejecutar frame deploy',
      message: 'Se compilarán los assets locales y se desplegará el código actualizado hacia producción' + (includeConfig ? ' (incluyendo Config/Vault + backup local previo)' : '') + '.',
      acceptText: 'Desplegar ahora',
      acceptClass: 'ts-btn-primary',
      onAccept: async () => {
        if (window.studioWorkflow) window.studioWorkflow.setGlobalBusy('deploy');
        const btn = document.getElementById(ctx + 'BtnRunDeploy');
        const prevTxt = btn ? btn.textContent : '';
        if (btn) {
          btn.disabled = true;
          btn.textContent = '⏳ Desplegar…';
        }
        try {
          const csrfMeta = document.querySelector('meta[name="csrf-token"]');
          const res = await fetch('/_frame/studio/deploy-run', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
            },
            body: JSON.stringify({ include_config: includeConfig })
          });
          const data = await res.json();
          renderStudioDeployResult(ctx, data);
          if (window.studioWorkflow) {
            window.studioWorkflow.refreshStatus();
            window.studioWorkflow.appendConsoleEntry({
              action: 'deploy',
              title: data.message || (data.success ? 'Despliegue completado con éxito' : 'Error ejecutando deploy'),
              ok: !!data.success,
              output: data.output || ''
            });
          }
          if (res.status === 422 && data.blocked) {
            if (window.studioWorkflow) {
              window.studioWorkflow.openPrerequisiteModal('deploy', data.missingSteps || [], data.message);
            }
            showToast('⚠️ ' + (data.message || 'Completa los pasos previos antes de desplegar'), 'error');
            return;
          }
          if (data.success) {
            showToast('🚀 Despliegue completado con éxito');
            if (typeof window.onStudioDeployCompleted === 'function') {
              window.onStudioDeployCompleted(data, includeConfig);
            }
            if (ctx === 'logs' && typeof loadLogsCatalog === 'function') loadLogsCatalog(true);
            if (ctx === 'sessions' && typeof searchUserSessions === 'function') searchUserSessions();
            if (ctx === 'sec' && typeof loadSecurityState === 'function') loadSecurityState(true);
            if (ctx === 'seo' && typeof loadSeoState === 'function') loadSeoState(true);
          } else {
            showToast('❌ ' + (data.message || 'Error ejecutando deploy'));
          }
        } catch (e) {
          showToast('❌ Error de red ejecutando deploy');
        } finally {
          if (window.studioWorkflow) window.studioWorkflow.setGlobalBusy(null);
          if (btn) {
            btn.disabled = false;
            btn.textContent = prevTxt || '🚀 2. Ejecutar frame deploy';
          }
        }
      }
    });
  };
</script>
