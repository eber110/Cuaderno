<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<style>
  .sec-card {
    background: var(--ts-surface);
    border: 1px solid var(--ts-border);
    border-radius: 12px;
    padding: 16px 20px;
    display: flex;
    flex-direction: column;
    gap: 12px;
  }
  .sec-grid-2 {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 12px;
  }
  .sec-table-wrap {
    overflow-x: auto;
    border: 1px solid var(--ts-border);
    border-radius: 8px;
    background: var(--ts-bg);
  }
  .sec-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.78rem;
    text-align: left;
  }
  .sec-table th {
    padding: 8px 10px;
    color: var(--ts-muted);
    border-bottom: 1px solid var(--ts-border);
    font-weight: 600;
    white-space: nowrap;
  }
  .sec-table td {
    padding: 8px 10px;
    border-bottom: 1px solid rgba(148, 163, 184, 0.12);
    color: var(--ts-text);
    vertical-align: middle;
  }
  .sec-error-code-btn {
    background: var(--ts-bg);
    border: 1px solid var(--ts-border);
    color: var(--ts-muted);
    border-radius: 7px;
    padding: 5px 11px;
    font-size: 0.76rem;
    font-weight: 700;
    cursor: pointer;
    font-family: monospace;
  }
  .sec-error-code-btn.active {
    background: rgba(56, 189, 248, 0.18);
    border-color: var(--ts-primary);
    color: #fff;
  }
  .sec-error-preview {
    background: #090d16;
    border: 1px solid var(--ts-border);
    border-radius: 10px;
    padding: 20px;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 10px;
  }
</style>

<!-- STAGE: PANEL DE SEGURIDAD (BLOQUEOS, RUTAS Y PÁGINAS DE ERROR) -->
<div id="securitySandboxView" style="display:none; flex-direction:column; flex:1; width:100%; align-self:stretch; min-height:0; overflow-y:auto; padding:22px; gap:16px; background:var(--ts-bg); border-radius:10px; border:1px solid var(--ts-border);">
  <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:16px 20px;">
    <div>
      <h2 style="font-size:1.1rem; font-weight:700; color:#fff; margin-bottom:4px;">🛡️ Centro de Seguridad, Rutas y Páginas de Error</h2>
      <p id="secStageSubtitle" style="font-size:0.8rem; color:var(--ts-muted);">Gestiona bloqueos de IP, mapa de rutas accesibles/bloqueadas, política anti-scraping y textos de páginas de error para Local y Producción.</p>
    </div>
    <span id="secHeaderEnvPill" class="ts-badge" style="font-size:0.76rem; padding:4px 10px;">💻 Dev Local</span>
  </div>

  <!-- 1. Bloqueos de IP e Intrusiones -->
  <section class="sec-card" data-sec-block="blocks">
    <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
      <div>
        <h3 style="font-size:0.96rem; font-weight:700; color:#fff;">🚫 Bloqueo de IPs e Intrusiones Detectadas</h3>
        <p style="font-size:0.75rem; color:var(--ts-muted);">Bloquea o desbloquea IPs manualmente (<code>App/Safety/blocked_ips.json</code>) y revisa intentos sospechosos.</p>
      </div>
      <button type="button" class="ts-btn ts-btn-danger-outline" style="padding:5px 10px; font-size:0.75rem;" onclick="clearSecurityIntrusions()">🧹 Limpiar intrusiones</button>
    </div>

    <div style="display:grid; grid-template-columns:1.2fr 1.5fr 1fr auto; gap:8px; align-items:end; background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:9px; padding:10px;">
      <div>
        <label class="ts-label" style="font-size:0.72rem;">Dirección IP (IPv4 / IPv6)</label>
        <input type="text" id="secBlockIpInput" class="ts-input-text" placeholder="ej. 190.12.34.56" style="font-family:monospace; font-size:0.78rem;">
      </div>
      <div>
        <label class="ts-label" style="font-size:0.72rem;">Motivo</label>
        <input type="text" id="secBlockReasonInput" class="ts-input-text" placeholder="Actividad sospechosa / escaneo" style="font-size:0.78rem;">
      </div>
      <div>
        <label class="ts-label" style="font-size:0.72rem;">Duración</label>
        <select id="secBlockDurationSelect" class="ts-input-text" style="font-size:0.78rem;">
          <option value="3600">1 hora</option>
          <option value="86400" selected>24 horas</option>
          <option value="604800">7 días</option>
          <option value="0">Permanente</option>
        </select>
      </div>
      <button type="button" class="ts-btn ts-btn-danger" style="padding:7px 12px; font-size:0.78rem;" onclick="blockIpFromStudio()">🚫 Bloquear IP</button>
    </div>

    <div class="sec-grid-2">
      <div>
        <div style="font-size:0.78rem; font-weight:700; color:#e2e8f0; margin-bottom:6px;">IPs Bloqueadas Activas (<span id="secBlockedCountLabel">0</span>)</div>
        <div class="sec-table-wrap" style="max-height:240px; overflow-y:auto;">
          <table class="sec-table">
            <thead>
              <tr><th>IP</th><th>Motivo</th><th>Expira</th><th>Acción</th></tr>
            </thead>
            <tbody id="secBlockedTableBody"></tbody>
          </table>
        </div>
      </div>

      <div>
        <div style="font-size:0.78rem; font-weight:700; color:#e2e8f0; margin-bottom:6px;">Intrusiones Recientes (<span id="secIntrusionsCountLabel">0</span>)</div>
        <div class="sec-table-wrap" style="max-height:240px; overflow-y:auto;">
          <table class="sec-table">
            <thead>
              <tr><th>Fecha</th><th>IP / URI</th><th>Motivo</th><th>Acción</th></tr>
            </thead>
            <tbody id="secIntrusionsTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>
  </section>

  <!-- 2. Rutas Accesibles y Bloqueo de Rutas -->
  <section class="sec-card" data-sec-block="routes">
    <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
      <div>
        <h3 style="font-size:0.96rem; font-weight:700; color:#fff;">🗺️ Rutas Accesibles y Control de Acceso</h3>
        <p style="font-size:0.75rem; color:var(--ts-muted);">Inspecciona las rutas registradas en <code>App/Route</code> y bloquea temporalmente cualquier ruta con HTTP 403 sin editar código.</p>
      </div>
      <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
        <input type="text" id="secRoutesSearchInput" class="ts-input-text" placeholder="Filtrar URI o controlador…" style="width:200px; font-size:0.76rem; padding:5px 9px;" oninput="renderSecurityRoutesTable()">
        <select id="secRoutesFilterSelect" class="ts-input-text" style="width:140px; font-size:0.76rem; padding:5px 8px;" onchange="renderSecurityRoutesTable()">
          <option value="all">Todas</option>
          <option value="static">Estáticas</option>
          <option value="dynamic">Dinámicas (:var)</option>
          <option value="blocked">Bloqueadas</option>
        </select>
      </div>
    </div>

    <div class="sec-table-wrap" style="max-height:290px; overflow-y:auto;">
      <table class="sec-table">
        <thead>
          <tr><th>Método</th><th>URI</th><th>Tipo</th><th>Controlador / Acción</th><th>Middlewares</th><th>Estado</th></tr>
        </thead>
        <tbody id="secRoutesTableBody"></tbody>
      </table>
    </div>

    <div>
      <label class="ts-label" style="font-size:0.74rem;">Rutas o prefijos bloqueados manualmente (uno por línea o separados por coma, soporta <code>*</code> ej. <code>/beta*</code>)</label>
      <textarea id="secBlockedRoutesInput" class="ts-input-text" rows="2" style="font-family:monospace; font-size:0.76rem;" placeholder="/mantenimiento, /beta/*" oninput="syncSecurityRoutesFromTextarea()"></textarea>
    </div>
  </section>

  <!-- 3. Páginas de Error Configurables -->
  <section class="sec-card" data-sec-block="errors">
    <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
      <div>
        <h3 style="font-size:0.96rem; font-weight:700; color:#fff;">📄 Páginas de Error HTTP</h3>
        <p style="font-size:0.75rem; color:var(--ts-muted);">Personaliza título, mensaje, botón, icono SVG o vista PHP en <code>App/errorViews/</code> por código HTTP. Vacío usa el valor i18n por defecto.</p>
      </div>
      <div style="display:flex; flex-wrap:wrap; gap:6px;" id="secErrorCodesTabs">
        <button type="button" class="sec-error-code-btn active" data-err-code="404" onclick="selectSecurityErrorCode('404', this)">404</button>
        <button type="button" class="sec-error-code-btn" data-err-code="403" onclick="selectSecurityErrorCode('403', this)">403</button>
        <button type="button" class="sec-error-code-btn" data-err-code="401" onclick="selectSecurityErrorCode('401', this)">401</button>
        <button type="button" class="sec-error-code-btn" data-err-code="405" onclick="selectSecurityErrorCode('405', this)">405</button>
        <button type="button" class="sec-error-code-btn" data-err-code="429" onclick="selectSecurityErrorCode('429', this)">429</button>
        <button type="button" class="sec-error-code-btn" data-err-code="500" onclick="selectSecurityErrorCode('500', this)">500</button>
        <button type="button" class="sec-error-code-btn" data-err-code="503" onclick="selectSecurityErrorCode('503', this)">503</button>
      </div>
    </div>

    <div class="sec-grid-2">
      <div style="display:flex; flex-direction:column; gap:9px;">
        <div>
          <label class="ts-label" style="font-size:0.73rem;">Título HTML / Encabezado (HTTP <span id="secErrActiveCodeLabel">404</span>)</label>
          <input type="text" id="secErrTitleInput" class="ts-input-text" placeholder="Ej: Página no encontrada" oninput="onSecurityErrorFieldChange('title', this.value)">
        </div>
        <div>
          <label class="ts-label" style="font-size:0.73rem;">Mensaje para el usuario</label>
          <textarea id="secErrMessageInput" class="ts-input-text" rows="2" placeholder="Ej: El recurso que buscas fue movido o no existe." oninput="onSecurityErrorFieldChange('message', this.value)"></textarea>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
          <div>
            <label class="ts-label" style="font-size:0.73rem;">Texto del botón</label>
            <input type="text" id="secErrBtnTextInput" class="ts-input-text" placeholder="Volver al inicio" oninput="onSecurityErrorFieldChange('button_text', this.value)">
          </div>
          <div>
            <label class="ts-label" style="font-size:0.73rem;">URL del botón</label>
            <input type="text" id="secErrBtnUrlInput" class="ts-input-text" placeholder="/" style="font-family:monospace;" oninput="onSecurityErrorFieldChange('button_url', this.value)">
          </div>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
          <div>
            <label class="ts-label" style="font-size:0.73rem;">Icono SVG (opcional, ej. <code>shield.color-caution</code>)</label>
            <input type="text" id="secErrIconInput" class="ts-input-text" placeholder="triangle-exclamation-fill.color-caution" style="font-family:monospace;" oninput="onSecurityErrorFieldChange('icon', this.value)">
          </div>
          <div>
            <label class="ts-label" style="font-size:0.73rem;">Vista PHP en App/errorViews</label>
            <select id="secErrCustomViewSelect" class="ts-input-text" onchange="onSecurityErrorFieldChange('custom_view', this.value)">
              <option value="">HandlerError (por defecto)</option>
            </select>
          </div>
        </div>
      </div>

      <div class="sec-error-preview">
        <span id="secErrPreviewCode" class="ts-badge" style="font-size:0.9rem; padding:4px 12px;">HTTP 404</span>
        <div id="secErrPreviewTitle" style="font-size:1.05rem; font-weight:700; color:#fff;">Error 404</div>
        <div id="secErrPreviewMsg" style="font-size:0.82rem; color:var(--ts-muted); max-width:360px; line-height:1.45;">La página que buscas no existe en esta aplicación.</div>
        <span id="secErrPreviewBtn" class="ts-btn ts-btn-primary" style="padding:6px 14px; font-size:0.78rem; pointer-events:none;">Volver al Inicio</span>
        <div id="secErrPreviewMeta" style="font-size:0.7rem; color:var(--ts-muted); font-family:monospace;">Vista: HandlerError.php</div>
      </div>
    </div>
  </section>

  <!-- 4. Políticas Automáticas y Anti-Scraping -->
  <section class="sec-card" data-sec-block="policy">
    <div>
      <h3 style="font-size:0.96rem; font-weight:700; color:#fff;">⚙️ Políticas de Auto-Baneo, Whitelist y Anti-Scraping</h3>
      <p style="font-size:0.75rem; color:var(--ts-muted);">Reglas aplicadas por <code>AccessBlocker</code> y <code>Core\Route</code> (guardadas en <code>App/Safety/security_policy.json</code>).</p>
    </div>

    <div class="sec-grid-2">
      <div style="display:flex; flex-direction:column; gap:10px; background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:9px; padding:12px;">
        <label style="display:flex; align-items:center; gap:8px; font-size:0.82rem; font-weight:600; color:#fff; cursor:pointer;">
          <input type="checkbox" id="secPolAutoBlock" checked>
          <span>Activar auto-baneo por reincidencia</span>
        </label>
        <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:8px;">
          <div>
            <label class="ts-label" style="font-size:0.7rem;">Umbral intentos</label>
            <input type="number" id="secPolThreshold" class="ts-input-text" min="1" max="100" value="5">
          </div>
          <div>
            <label class="ts-label" style="font-size:0.7rem;">Ventana (seg)</label>
            <input type="number" id="secPolWindow" class="ts-input-text" min="60" max="604800" value="3600">
          </div>
          <div>
            <label class="ts-label" style="font-size:0.7rem;">Bloqueo (seg, 0=perm)</label>
            <input type="number" id="secPolDuration" class="ts-input-text" min="0" max="31536000" value="86400">
          </div>
        </div>
      </div>

      <div style="display:flex; flex-direction:column; gap:10px; background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:9px; padding:12px;">
        <label style="display:flex; align-items:center; gap:8px; font-size:0.82rem; font-weight:600; color:#fff; cursor:pointer;">
          <input type="checkbox" id="secPolAntiScraper">
          <span>Activar Rate Limit Anti-Scraping global (HTTP 429)</span>
        </label>
        <div style="display:grid; grid-template-columns:1fr 2fr; gap:8px;">
          <div>
            <label class="ts-label" style="font-size:0.7rem;">Máx. req / min</label>
            <input type="number" id="secPolScraperRpm" class="ts-input-text" min="5" max="5000" value="60">
          </div>
          <div>
            <label class="ts-label" style="font-size:0.7rem;">IPs en Whitelist (separadas por coma)</label>
            <input type="text" id="secPolWhitelist" class="ts-input-text" placeholder="127.0.0.1, ::1" style="font-family:monospace; font-size:0.76rem;">
          </div>
        </div>
      </div>
    </div>
  </section>
</div>

<script>
  (function () {
    const secState = {
      target: 'local',
      loadedOnce: false,
      activeSection: 'all',
      activeErrorCode: '404',
      data: null
    };

    function csrfToken() {
      const m = document.querySelector('meta[name="csrf-token"]');
      return m ? m.content : '';
    }

    function esc(v) {
      return String(v === undefined || v === null ? '' : v)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    }

    window.setSecurityTarget = function (target, opts = {}) {
      const next = target === 'remote' ? 'remote' : 'local';
      if (!opts.fromTopbar && typeof window.setStudioEnvMode === 'function' && typeof window.getStudioEnvMode === 'function') {
        const mappedEnv = next === 'remote' ? 'production' : 'local';
        if (window.getStudioEnvMode() !== mappedEnv) {
          window.setStudioEnvMode(mappedEnv, { fromSecurity: true, skipNetwork: !!opts.skipNetwork });
          return;
        }
      }
      secState.target = next;
      const badge = document.getElementById('secTargetBadge');
      const pill = document.getElementById('secHeaderEnvPill');
      const opsBox = document.getElementById('secRemoteOpsBox');
      if (badge) badge.textContent = next === 'remote' ? 'Producción' : 'Local';
      if (pill) {
        pill.textContent = next === 'remote' ? '🛡️ Producción (Remoto)' : '💻 Dev Local';
        pill.style.color = next === 'remote' ? '#6ee7b7' : 'var(--ts-primary)';
        pill.style.borderColor = next === 'remote' ? 'rgba(16, 185, 129, 0.4)' : 'rgba(56, 189, 248, 0.3)';
        pill.style.background = next === 'remote' ? 'rgba(16, 185, 129, 0.14)' : 'rgba(56, 189, 248, 0.15)';
      }
      if (opsBox) opsBox.style.display = 'none';

      if (opts.skipNetwork) {
        secState.loadedOnce = false;
      } else {
        window.loadSecurityState(true);
      }
    };

    window.setSecuritySectionFilter = function (secId, btnEl) {
      secState.activeSection = secId || 'all';
      document.querySelectorAll('.sec-nav-btn').forEach(btn => {
        const isAct = btn.getAttribute('data-sec-section') === secState.activeSection;
        btn.className = 'ts-btn sec-nav-btn ' + (isAct ? 'ts-btn-primary' : 'ts-btn-secondary');
      });
      document.querySelectorAll('[data-sec-block]').forEach(el => {
        const blk = el.getAttribute('data-sec-block');
        el.style.display = (secState.activeSection === 'all' || secState.activeSection === blk) ? 'flex' : 'none';
      });
    };

    window.loadSecurityState = async function (force = false) {
      if (secState.loadedOnce && !force && secState.data) {
        renderAllSecurity();
        return;
      }
      try {
        const res = await fetch('/_frame/studio/security-state?target=' + encodeURIComponent(secState.target));
        const data = await res.json();
        secState.loadedOnce = true;

        const hintBox = document.getElementById('secRemoteHintBox');
        const hintMsg = document.getElementById('secRemoteHintMsg');
        const opsBox = document.getElementById('secRemoteOpsBox');

        if (hintBox && hintMsg) {
          if (secState.target === 'remote' && !data.success) {
            hintBox.style.display = 'block';
            hintMsg.textContent = data.message || 'No se pudo consultar seguridad en producción.';
          } else {
            hintBox.style.display = 'none';
          }
        }
        if (opsBox) {
          opsBox.style.display = (secState.target === 'remote' && data.needs_receiver_sync) ? 'flex' : 'none';
        }

        if (!data.success) {
          secState.data = null;
          const sum = document.getElementById('secSummaryBox');
          if (sum) sum.innerHTML = `<span style="color:var(--ts-warning);">${esc(data.message || 'Sin datos disponibles')}</span>`;
          return;
        }

        secState.data = data;
        renderAllSecurity();
      } catch (e) {
        if (typeof showToast === 'function') showToast('❌ Error de red cargando seguridad', 'error');
      }
    };

    function renderAllSecurity() {
      if (!secState.data) return;
      const d = secState.data;
      const policy = d.policy || {};
      const blockedIps = d.blocked_ips || {};
      const intrusions = Array.isArray(d.intrusions) ? d.intrusions : [];
      const routesMap = d.routes_security || {};
      const totalRoutes = Number(routesMap.total_routes || ((routesMap.static_routes || []).length + (routesMap.dynamic_routes || []).length));
      const blockedRoutesCount = Array.isArray(policy.blocked_routes) ? policy.blocked_routes.length : 0;

      const sumBox = document.getElementById('secSummaryBox');
      if (sumBox) {
        sumBox.innerHTML = `
          <div><strong>IPs bloqueadas:</strong> ${Object.keys(blockedIps).length}</div>
          <div><strong>Intrusiones recientes:</strong> ${intrusions.length}</div>
          <div><strong>Rutas detectadas:</strong> ${totalRoutes} (${blockedRoutesCount} bloqueadas)</div>
          <div><strong>Auto-baneo:</strong> ${policy.auto_block_enabled ? '🟢 Activo' : '⚪ Inactivo'}</div>
        `;
      }

      const env = d.environment || {};
      const checklist = document.getElementById('secRuntimeChecklist');
      if (checklist) {
        const badgeRow = (ok, label, detail) =>
          `<div style="display:flex; justify-content:space-between; gap:6px;"><span>${ok ? '🟢' : '🟡'} ${esc(label)}</span><span style="color:#cbd5e1;">${esc(detail)}</span></div>`;
        checklist.innerHTML =
          badgeRow(true, 'Entorno', env.env || '—') +
          badgeRow(!!env.csrf_protection, 'CSRF Global', env.csrf_protection ? 'Activo' : 'Desactivado') +
          badgeRow(!!env.session_safe, 'Sesiones HMAC', env.session_safe ? 'Activo' : 'Estándar') +
          badgeRow(!!env.disable_phar, 'Bloqueo phar://', env.disable_phar ? 'Activo' : 'Inactivo') +
          badgeRow(!!env.https, 'HTTPS', env.https ? 'Activo' : 'HTTP local');
      }

      renderBlockedIpsTable();
      renderIntrusionsTable();
      renderPolicyFields();
      window.renderSecurityRoutesTable();
      populateErrorViewOptions();
      loadActiveErrorFields();
    }

    function renderBlockedIpsTable() {
      const tbody = document.getElementById('secBlockedTableBody');
      const cnt = document.getElementById('secBlockedCountLabel');
      const list = Object.values((secState.data && secState.data.blocked_ips) || {});
      if (cnt) cnt.textContent = String(list.length);
      if (!tbody) return;

      if (!list.length) {
        tbody.innerHTML = '<tr><td colspan="4" style="text-align:center; color:var(--ts-muted); padding:16px;">No hay IPs bloqueadas actualmente.</td></tr>';
        return;
      }

      tbody.innerHTML = list.map(item => `
        <tr>
          <td><code>${esc(item.ip)}</code></td>
          <td>${esc(item.reason || '—')}</td>
          <td style="font-size:0.72rem; color:var(--ts-muted);">${esc(item.expires_at || 'permanent')}</td>
          <td><button type="button" class="ts-btn ts-btn-secondary" style="padding:3px 8px; font-size:0.71rem;" onclick="unblockIpFromStudio('${esc(item.ip)}')">🔓 Desbloquear</button></td>
        </tr>
      `).join('');
    }

    function renderIntrusionsTable() {
      const tbody = document.getElementById('secIntrusionsTableBody');
      const cnt = document.getElementById('secIntrusionsCountLabel');
      const list = (secState.data && Array.isArray(secState.data.intrusions)) ? secState.data.intrusions : [];
      if (cnt) cnt.textContent = String(list.length);
      if (!tbody) return;

      if (!list.length) {
        tbody.innerHTML = '<tr><td colspan="4" style="text-align:center; color:var(--ts-muted); padding:16px;">Sin intrusiones registradas.</td></tr>';
        return;
      }

      tbody.innerHTML = list.slice(0, 40).map(item => `
        <tr>
          <td style="font-size:0.71rem; color:var(--ts-muted); white-space:nowrap;">${esc(item.timestamp || '')}</td>
          <td><code>${esc(item.ip || '')}</code><div style="font-size:0.7rem; color:var(--ts-muted);">${esc(item.method || '')} ${esc(item.uri || '')}</div></td>
          <td style="font-size:0.73rem;">${esc(item.reason || '')}</td>
          <td><button type="button" class="ts-btn ts-btn-danger-outline" style="padding:3px 8px; font-size:0.7rem;" onclick="quickBlockIntrusionIp('${esc(item.ip || '')}', '${esc(item.reason || '')}')">🚫 Bloquear</button></td>
        </tr>
      `).join('');
    }

    function renderPolicyFields() {
      const p = (secState.data && secState.data.policy) || {};
      const setChk = (id, val) => { const el = document.getElementById(id); if (el) el.checked = !!val; };
      const setVal = (id, val) => { const el = document.getElementById(id); if (el) el.value = val; };

      setChk('secPolAutoBlock', p.auto_block_enabled !== false);
      setVal('secPolThreshold', p.intrusion_threshold ?? 5);
      setVal('secPolWindow', p.intrusion_window_seconds ?? 3600);
      setVal('secPolDuration', p.block_duration_seconds ?? 86400);
      setChk('secPolAntiScraper', !!p.anti_scraper_enabled);
      setVal('secPolScraperRpm', p.anti_scraper_rpm ?? 60);
      setVal('secPolWhitelist', Array.isArray(p.whitelist_ips) ? p.whitelist_ips.join(', ') : '');
      setVal('secBlockedRoutesInput', Array.isArray(p.blocked_routes) ? p.blocked_routes.join(', ') : '');
    }

    function isUriBlockedInPolicy(uri, blockedList) {
      const norm = '/' + String(uri || '/').replace(/^\/+/, '');
      return (blockedList || []).some(pat => {
        if (!pat) return false;
        if (pat.endsWith('*')) {
          const pref = pat.slice(0, -1);
          return pref !== '' && norm.startsWith(pref);
        }
        return norm === pat;
      });
    }

    window.renderSecurityRoutesTable = function () {
      const tbody = document.getElementById('secRoutesTableBody');
      if (!tbody || !secState.data) return;

      const map = secState.data.routes_security || {};
      const all = []
        .concat((map.static_routes || []).map(r => Object.assign({}, r, { is_dyn: false })))
        .concat((map.dynamic_routes || []).map(r => Object.assign({}, r, { is_dyn: true })));

      const q = (document.getElementById('secRoutesSearchInput')?.value || '').trim().toLowerCase();
      const flt = document.getElementById('secRoutesFilterSelect')?.value || 'all';
      const blockedList = (secState.data.policy && Array.isArray(secState.data.policy.blocked_routes))
        ? secState.data.policy.blocked_routes
        : [];

      const filtered = all.filter(r => {
        const uri = String(r.uri || '');
        const act = String(r.action || '');
        const blk = isUriBlockedInPolicy(uri, blockedList);
        if (q && !uri.toLowerCase().includes(q) && !act.toLowerCase().includes(q)) return false;
        if (flt === 'static' && r.is_dyn) return false;
        if (flt === 'dynamic' && !r.is_dyn) return false;
        if (flt === 'blocked' && !blk) return false;
        return true;
      });

      if (!filtered.length) {
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; color:var(--ts-muted); padding:16px;">No hay rutas que coincidan con el filtro.</td></tr>';
        return;
      }

      tbody.innerHTML = filtered.map(r => {
        const blk = isUriBlockedInPolicy(r.uri, blockedList);
        const mws = Array.isArray(r.middlewares) && r.middlewares.length ? r.middlewares.join(', ') : '—';
        return `
          <tr>
            <td><span class="ts-badge">${esc(r.method || 'GET')}</span></td>
            <td><code>${esc(r.uri || '/')}</code></td>
            <td style="font-size:0.72rem; color:var(--ts-muted);">${r.is_dyn ? 'Dinámica' : 'Estática'}</td>
            <td style="font-family:monospace; font-size:0.73rem;">${esc(r.action || '')}</td>
            <td style="font-size:0.71rem; color:var(--ts-muted);">${esc(mws)}</td>
            <td>
              <button type="button" class="ts-btn ${blk ? 'ts-btn-danger-outline' : 'ts-btn-secondary'}" style="padding:3px 9px; font-size:0.71rem;" onclick="toggleBlockedRouteFromTable('${esc(r.uri || '/')}')">
                ${blk ? '⛔ Bloqueada' : '🟢 Accesible'}
              </button>
            </td>
          </tr>
        `;
      }).join('');
    };

    window.toggleBlockedRouteFromTable = function (uri) {
      if (!secState.data || !secState.data.policy) return;
      const norm = '/' + String(uri || '/').replace(/^\/+/, '');
      const list = Array.isArray(secState.data.policy.blocked_routes) ? secState.data.policy.blocked_routes.slice() : [];
      const idx = list.indexOf(norm);
      if (idx >= 0) {
        list.splice(idx, 1);
      } else {
        list.push(norm);
      }
      secState.data.policy.blocked_routes = list;
      const ta = document.getElementById('secBlockedRoutesInput');
      if (ta) ta.value = list.join(', ');
      window.renderSecurityRoutesTable();
    };

    window.syncSecurityRoutesFromTextarea = function () {
      if (!secState.data || !secState.data.policy) return;
      const raw = document.getElementById('secBlockedRoutesInput')?.value || '';
      secState.data.policy.blocked_routes = raw.split(/[\r\n,]+/).map(s => s.trim()).filter(Boolean).map(s => '/' + s.replace(/^\/+/, ''));
      window.renderSecurityRoutesTable();
    };

    function populateErrorViewOptions() {
      const sel = document.getElementById('secErrCustomViewSelect');
      if (!sel || !secState.data) return;
      const views = Array.isArray(secState.data.error_views) ? secState.data.error_views : ['HandlerError'];
      sel.innerHTML = '<option value="">HandlerError (por defecto)</option>' + views
        .filter(v => v !== 'HandlerError')
        .map(v => `<option value="${esc(v)}">${esc(v)}.php</option>`)
        .join('');
    }

    function loadActiveErrorFields() {
      const code = secState.activeErrorCode;
      const pages = (secState.data && secState.data.policy && secState.data.policy.error_pages) || {};
      const entry = pages[code] || {};
      const lbl = document.getElementById('secErrActiveCodeLabel');
      if (lbl) lbl.textContent = code;

      const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v || ''; };
      setVal('secErrTitleInput', entry.title);
      setVal('secErrMessageInput', entry.message);
      setVal('secErrBtnTextInput', entry.button_text);
      setVal('secErrBtnUrlInput', entry.button_url);
      setVal('secErrIconInput', entry.icon);
      setVal('secErrCustomViewSelect', entry.custom_view);
      renderErrorPreview();
    }

    window.selectSecurityErrorCode = function (code) {
      secState.activeErrorCode = String(code || '404');
      document.querySelectorAll('#secErrorCodesTabs .sec-error-code-btn').forEach(btn => {
        btn.classList.toggle('active', btn.getAttribute('data-err-code') === secState.activeErrorCode);
      });
      loadActiveErrorFields();
    };

    window.onSecurityErrorFieldChange = function (field, value) {
      if (!secState.data || !secState.data.policy) return;
      if (!secState.data.policy.error_pages) secState.data.policy.error_pages = {};
      if (!secState.data.policy.error_pages[secState.activeErrorCode]) {
        secState.data.policy.error_pages[secState.activeErrorCode] = {};
      }
      secState.data.policy.error_pages[secState.activeErrorCode][field] = value;
      renderErrorPreview();
    };

    function renderErrorPreview() {
      const code = secState.activeErrorCode;
      const entry = (secState.data?.policy?.error_pages?.[code]) || {};
      const defaults = {
        '401': ['Error 401 - No Autorizado', 'Debes iniciar sesión para acceder.', 'Iniciar Sesión'],
        '403': ['Error 403 - Acceso Prohibido', 'No tienes permiso para acceder a este recurso.', 'Volver'],
        '404': ['Error 404 - No Encontrado', 'La página que buscas no existe en esta aplicación.', 'Volver al Inicio'],
        '405': ['Error 405 - Método No Permitido', 'El método solicitado no está permitido para esta URI.', 'Volver'],
        '429': ['Error 429 - Demasiadas Solicitudes', 'Has excedido el límite temporal de peticiones.', 'Salir de aquí'],
        '500': ['Error 500 - Error del Servidor', 'Lo sentimos, algo salió mal. Estamos trabajando para solucionarlo.', 'Volver'],
        '503': ['Error 503 - Servicio No Disponible', 'El sitio se encuentra temporalmente en mantenimiento.', 'Reintentar']
      };
      const def = defaults[code] || [`Error ${code}`, 'Error HTTP.', 'Volver'];
      const pCode = document.getElementById('secErrPreviewCode');
      const pTitle = document.getElementById('secErrPreviewTitle');
      const pMsg = document.getElementById('secErrPreviewMsg');
      const pBtn = document.getElementById('secErrPreviewBtn');
      const pMeta = document.getElementById('secErrPreviewMeta');

      if (pCode) pCode.textContent = 'HTTP ' + code;
      if (pTitle) pTitle.textContent = entry.title || def[0];
      if (pMsg) pMsg.textContent = entry.message || def[1];
      if (pBtn) pBtn.textContent = entry.button_text || def[2];
      if (pMeta) pMeta.textContent = 'Vista: ' + (entry.custom_view || 'HandlerError') + '.php' + (entry.icon ? ' · SVG: ' + entry.icon : '');
    }

    function collectPolicyPayload() {
      const base = (secState.data && secState.data.policy) ? JSON.parse(JSON.stringify(secState.data.policy)) : {};
      base.auto_block_enabled = !!document.getElementById('secPolAutoBlock')?.checked;
      base.intrusion_threshold = Number(document.getElementById('secPolThreshold')?.value || 5);
      base.intrusion_window_seconds = Number(document.getElementById('secPolWindow')?.value || 3600);
      base.block_duration_seconds = Number(document.getElementById('secPolDuration')?.value || 86400);
      base.anti_scraper_enabled = !!document.getElementById('secPolAntiScraper')?.checked;
      base.anti_scraper_rpm = Number(document.getElementById('secPolScraperRpm')?.value || 60);
      const wlRaw = document.getElementById('secPolWhitelist')?.value || '';
      base.whitelist_ips = wlRaw.split(/[\r\n,]+/).map(s => s.trim()).filter(Boolean);
      const blkRaw = document.getElementById('secBlockedRoutesInput')?.value || '';
      base.blocked_routes = blkRaw.split(/[\r\n,]+/).map(s => s.trim()).filter(Boolean);
      return base;
    }

    window.saveSecurityPolicy = async function () {
      const policy = collectPolicyPayload();
      try {
        const res = await fetch('/_frame/studio/security-save-policy', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
          body: JSON.stringify({ target: secState.target, policy })
        });
        const data = await res.json();
        if (data.success) {
          if (typeof showToast === 'function') showToast('✅ ' + (data.message || 'Política de seguridad guardada'));
          window.loadSecurityState(true);
        } else {
          if (typeof showToast === 'function') showToast('❌ ' + (data.message || 'Error guardando política'), 'error');
        }
      } catch (e) {
        if (typeof showToast === 'function') showToast('❌ Error de red guardando política', 'error');
      }
    };

    window.scanSecurityRoutes = async function () {
      try {
        const res = await fetch('/_frame/studio/security-scan-routes', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
          body: JSON.stringify({})
        });
        const data = await res.json();
        if (data.success) {
          if (typeof showToast === 'function') showToast('🔍 ' + (data.message || 'Rutas escaneadas'));
          window.loadSecurityState(true);
        } else {
          if (typeof showToast === 'function') showToast('❌ ' + (data.message || 'No se pudieron escanear las rutas'), 'error');
        }
      } catch (e) {
        if (typeof showToast === 'function') showToast('❌ Error de red escaneando rutas', 'error');
      }
    };

    window.blockIpFromStudio = async function () {
      const ip = (document.getElementById('secBlockIpInput')?.value || '').trim();
      const reason = (document.getElementById('secBlockReasonInput')?.value || '').trim();
      const duration_seconds = Number(document.getElementById('secBlockDurationSelect')?.value || 86400);
      if (!ip) {
        if (typeof showToast === 'function') showToast('⚠️ Ingresa una dirección IP', 'error');
        return;
      }
      try {
        const res = await fetch('/_frame/studio/security-block-ip', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
          body: JSON.stringify({ target: secState.target, ip, reason, duration_seconds })
        });
        const data = await res.json();
        if (data.success) {
          if (typeof showToast === 'function') showToast('🚫 ' + (data.message || 'IP bloqueada'));
          const ipEl = document.getElementById('secBlockIpInput');
          if (ipEl) ipEl.value = '';
          window.loadSecurityState(true);
        } else {
          if (typeof showToast === 'function') showToast('❌ ' + (data.message || 'No se pudo bloquear la IP'), 'error');
        }
      } catch (e) {
        if (typeof showToast === 'function') showToast('❌ Error de red bloqueando IP', 'error');
      }
    };

    window.quickBlockIntrusionIp = function (ip, reason) {
      const ipEl = document.getElementById('secBlockIpInput');
      const rEl = document.getElementById('secBlockReasonInput');
      if (ipEl) ipEl.value = ip;
      if (rEl) rEl.value = reason || 'Bloqueado desde registro de intrusiones';
      window.blockIpFromStudio();
    };

    window.unblockIpFromStudio = async function (ip) {
      try {
        const res = await fetch('/_frame/studio/security-unblock-ip', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
          body: JSON.stringify({ target: secState.target, ip })
        });
        const data = await res.json();
        if (data.success) {
          if (typeof showToast === 'function') showToast('🔓 ' + (data.message || 'IP desbloqueada'));
          window.loadSecurityState(true);
        } else {
          if (typeof showToast === 'function') showToast('❌ ' + (data.message || 'No se pudo desbloquear'), 'error');
        }
      } catch (e) {
        if (typeof showToast === 'function') showToast('❌ Error de red desbloqueando IP', 'error');
      }
    };

    window.clearSecurityIntrusions = function () {
      const execClear = async () => {
        try {
          const res = await fetch('/_frame/studio/security-clear-intrusions', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
            body: JSON.stringify({ target: secState.target })
          });
          const data = await res.json();
          if (data.success) {
            if (typeof showToast === 'function') showToast('🧹 ' + (data.message || 'Intrusiones limpiadas'));
            window.loadSecurityState(true);
          } else {
            if (typeof showToast === 'function') showToast('❌ ' + (data.message || 'Error limpiando intrusiones'), 'error');
          }
        } catch (e) {
          if (typeof showToast === 'function') showToast('❌ Error de red limpiando intrusiones', 'error');
        }
      };

      if (typeof openConfirmModal === 'function') {
        openConfirmModal({
          icon: '🧹',
          title: 'Limpiar registro de intrusiones',
          message: 'Se vaciarán intrusions.json e intrusions.log en ' + (secState.target === 'remote' ? 'PRODUCCIÓN' : 'Local') + '.',
          acceptText: 'Limpiar',
          acceptClass: 'ts-btn-danger',
          onAccept: execClear
        });
      } else {
        execClear();
      }
    };
  })();
</script>
