<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<!-- STAGE: CONSULTOR DE USUARIOS Y REVOCACIÓN FORZADA DE TOKENS -->
<div id="sessionsSandboxView" style="display:none; flex-direction:column; flex:1; width:100%; align-self:stretch; min-height:0; overflow-y:auto; padding:22px; gap:16px; background:var(--ts-bg); border-radius:10px; border:1px solid var(--ts-border);">
  <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:16px 20px;">
    <div>
      <h2 style="font-size:1.1rem; font-weight:700; color:#fff; margin-bottom:4px;">🔐 Consultor de Sesiones y Revocación de Tokens</h2>
      <p style="font-size:0.8rem; color:var(--ts-muted);">Modo estricto activo: al desactivar o borrar un token, la sesión PHP y la cookie <code>auth_token</code> quedan invalidadas inmediatamente en la próxima petición.</p>
    </div>
  </div>

  <div id="sessEmptyState" style="background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:32px 24px; text-align:center; color:var(--ts-muted);">
    <div style="font-size:2rem; margin-bottom:8px;">🔎</div>
    <div style="font-size:0.95rem; font-weight:600; color:#fff; margin-bottom:6px;">Selecciona o busca un usuario</div>
    <p style="font-size:0.8rem; max-width:520px; margin:0 auto; line-height:1.5;">
      Usa el buscador en el panel izquierdo para localizar un usuario por su <strong>ID</strong>, <strong>email</strong>, <strong>nombre de usuario</strong> o <strong>IP</strong>, ver su historial de conexiones/desconexiones y revocar tokens comprometidos.
    </p>
  </div>

  <div id="sessUserDetailBox" style="display:none; flex-direction:column; gap:16px;">
    <!-- Ficha resumen del usuario -->
    <div style="background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:16px 20px; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:14px;">
      <div style="display:flex; flex-direction:column; gap:4px;">
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
          <h3 id="sessDetailTitle" style="font-size:1.02rem; font-weight:700; color:#fff;">Usuario</h3>
          <span id="sessDetailActiveBadge" class="ts-badge">0 activos</span>
        </div>
        <div id="sessDetailMeta" style="font-size:0.78rem; color:var(--ts-muted);"></div>
      </div>

      <div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
        <input type="text" id="sessRevokeReasonInput" class="ts-input-text" value="Deslogueo forzado desde Frame Studio" placeholder="Motivo de revocación…" style="width:240px; font-size:0.78rem; padding:6px 10px;">
        <button type="button" class="ts-btn ts-btn-secondary" onclick="reloadSelectedUserDetail()">🔄 Actualizar</button>
        <button type="button" class="ts-btn ts-btn-secondary" id="btnSessRevokeAll" style="background:rgba(239,68,68,0.18); color:#fca5a5; border:1px solid rgba(239,68,68,0.45);" onclick="confirmRevokeAllUserSessions()">🚫 Cerrar todas las sesiones</button>
      </div>
    </div>

    <!-- Bloque 1: Tokens / Sesiones Activas -->
    <section style="background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:16px 20px;">
      <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px;">
        <h4 style="font-size:0.94rem; font-weight:700; color:#fff;">🟢 Tokens / Sesiones Activas</h4>
        <span id="sessActiveCountLabel" style="font-size:0.75rem; color:var(--ts-muted);">0</span>
      </div>
      <div id="sessActiveTokensContainer" style="display:flex; flex-direction:column; gap:10px;"></div>
    </section>

    <!-- Bloque 2: Historial completo -->
    <section style="background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:16px 20px;">
      <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px;">
        <h4 style="font-size:0.94rem; font-weight:700; color:#fff;">📜 Historial de Conexiones y Desconexiones</h4>
        <span id="sessHistoryCountLabel" style="font-size:0.75rem; color:var(--ts-muted);">0 registros</span>
      </div>
      <div style="overflow-x:auto;">
        <table style="width:100%; border-collapse:collapse; font-size:0.78rem; text-align:left;">
          <thead>
            <tr style="border-bottom:1px solid var(--ts-border); color:var(--ts-muted);">
              <th style="padding:8px 10px;">Estado</th>
              <th style="padding:8px 10px;">Token</th>
              <th style="padding:8px 10px;">Conexión (Login)</th>
              <th style="padding:8px 10px;">Última Actividad</th>
              <th style="padding:8px 10px;">Desconexión / Revocación</th>
              <th style="padding:8px 10px;">IP / Dispositivo</th>
              <th style="padding:8px 10px;">Acción</th>
            </tr>
          </thead>
          <tbody id="sessHistoryContainer"></tbody>
        </table>
      </div>
    </section>
  </div>
</div>

<script>
  (function () {
    const sessState = {
      target: 'local',
      selectedUserId: null,
      loadedOnce: false
    };

    function csrfToken() {
      const m = document.querySelector('meta[name="csrf-token"]');
      return m ? m.content : '';
    }

    window.setSessionsTarget = function (target, opts = {}) {
      const nextTarget = target === 'remote' ? 'remote' : 'local';
      if (!opts.fromTopbar && typeof window.setStudioEnvMode === 'function' && typeof window.getStudioEnvMode === 'function') {
        const mappedEnv = nextTarget === 'remote' ? 'production' : 'local';
        if (window.getStudioEnvMode() !== mappedEnv) {
          window.setStudioEnvMode(mappedEnv, { fromSessions: true, skipNetwork: !!opts.skipNetwork });
          return;
        }
      }
      sessState.target = nextTarget;
      sessState.selectedUserId = null;

      const driverEl = document.getElementById('sessDriverBadge');
      const opsBox = document.getElementById('sessRemoteOpsBox');
      if (driverEl) driverEl.textContent = sessState.target === 'remote' ? 'Producción' : 'Local';
      if (opsBox) opsBox.style.display = 'none';

      const detailBox = document.getElementById('sessUserDetailBox');
      const emptyBox = document.getElementById('sessEmptyState');
      if (detailBox) detailBox.style.display = 'none';
      if (emptyBox) emptyBox.style.display = 'block';

      if (opts.skipNetwork) {
        sessState.loadedOnce = false;
      } else {
        sessState.loadedOnce = true;
        window.searchUserSessions();
      }
    };

    window.initSessionsViewIfNeeded = function () {
      if (!sessState.loadedOnce) {
        sessState.loadedOnce = true;
        window.searchUserSessions();
      }
    };

    window.searchUserSessions = async function () {
      const qEl = document.getElementById('sessSearchInput');
      const stEl = document.getElementById('sessStatusFilter');
      const listEl = document.getElementById('sessUsersList');
      const countEl = document.getElementById('sessUsersCountBadge');
      const driverEl = document.getElementById('sessDriverBadge');
      const hintBox = document.getElementById('sessRemoteHintBox');
      const hintMsg = document.getElementById('sessRemoteHintMsg');
      const opsBox = document.getElementById('sessRemoteOpsBox');
      if (opsBox) opsBox.style.display = 'none';

      const query = qEl ? qEl.value.trim() : '';
      const status = stEl ? stEl.value : 'all';

      try {
        const res = await fetch('/_frame/studio/sessions-search', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken()
          },
          body: JSON.stringify({
            target: sessState.target,
            query,
            status,
            limit: 50
          })
        });
        const data = await res.json();

        if (driverEl) {
          const drv = data.driver ? String(data.driver).toUpperCase() : '';
          driverEl.textContent = (sessState.target === 'remote' ? 'Producción' : 'Local') + (drv ? ' · ' + drv : '');
        }

        if (hintBox && hintMsg) {
          if (sessState.target === 'remote' && data.remote_status && !data.remote_status.configured) {
            hintBox.style.display = 'block';
            hintMsg.textContent = data.remote_status.message || 'Puente remoto no configurado.';
          } else if (sessState.target === 'remote' && !data.success) {
            hintBox.style.display = 'block';
            hintMsg.textContent = data.message || 'Error consultando producción.';
          } else {
            hintBox.style.display = 'none';
          }
        }
        if (opsBox) {
          const needsSyncOrDeploy = (sessState.target === 'remote' && data.remote_status && data.remote_status.configured && (!data.success || data.table_exists === false));
          opsBox.style.display = needsSyncOrDeploy ? 'flex' : 'none';
        }

        if (!listEl) return;
        listEl.textContent = '';

        if (!data.success) {
          const err = document.createElement('div');
          err.style.cssText = 'color:#fca5a5; font-size:0.76rem;';
          err.textContent = data.message || 'No se pudo consultar usuarios.';
          listEl.appendChild(err);
          if (countEl) countEl.textContent = '0';
          return;
        }

        if (data.table_exists === false) {
          const info = document.createElement('div');
          info.style.cssText = 'color:var(--ts-muted); font-size:0.76rem; line-height:1.45;';
          info.textContent = 'La tabla frame_user_sessions aún no existe en esta BD (se creará automáticamente con el primer inicio de sesión).';
          listEl.appendChild(info);
          if (countEl) countEl.textContent = '0';
          return;
        }

        const users = Array.isArray(data.users) ? data.users : [];
        if (countEl) countEl.textContent = String(users.length);

        if (!users.length) {
          const empty = document.createElement('div');
          empty.style.cssText = 'color:var(--ts-muted); font-size:0.76rem;';
          empty.textContent = 'No se encontraron usuarios con esos criterios.';
          listEl.appendChild(empty);
          return;
        }

        users.forEach((u) => {
          const card = document.createElement('button');
          card.type = 'button';
          const isSel = sessState.selectedUserId === u.user_id;
          card.className = 'ts-btn ' + (isSel ? 'ts-btn-primary' : 'ts-btn-secondary');
          card.style.cssText = 'flex-direction:column; align-items:stretch; gap:4px; padding:8px 10px; text-align:left;';

          const top = document.createElement('div');
          top.style.cssText = 'display:flex; align-items:center; justify-content:space-between; gap:6px;';

          const name = document.createElement('span');
          name.style.cssText = 'font-weight:700; font-size:0.78rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;';
          name.textContent = u.username || u.user_email || ('ID #' + u.user_id);

          const badge = document.createElement('span');
          badge.style.cssText = 'font-size:0.68rem; padding:1px 6px; border-radius:999px; flex-shrink:0; ' + (
            u.active_sessions > 0
              ? 'background:rgba(34,197,94,0.22); color:#86efac;'
              : 'background:rgba(148,163,184,0.2); color:#cbd5e1;'
          );
          badge.textContent = u.active_sessions > 0 ? ('🟢 ' + u.active_sessions + ' act.') : '⚪ 0 act.';

          top.appendChild(name);
          top.appendChild(badge);

          const sub = document.createElement('div');
          sub.style.cssText = 'font-size:0.7rem; opacity:0.85; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;';
          sub.textContent = 'ID: ' + u.user_id + (u.user_email ? (' · ' + u.user_email) : '') + (u.last_ip ? (' · ' + u.last_ip) : '');

          card.appendChild(top);
          card.appendChild(sub);
          card.onclick = () => loadUserSessionDetail(u.user_id);
          listEl.appendChild(card);
        });
      } catch (e) {
        if (listEl) {
          listEl.textContent = 'Error de red consultando usuarios.';
        }
      }
    };

    window.reloadSelectedUserDetail = function () {
      if (sessState.selectedUserId) {
        loadUserSessionDetail(sessState.selectedUserId);
      }
    };

    async function loadUserSessionDetail(userId) {
      sessState.selectedUserId = userId;
      try {
        const res = await fetch('/_frame/studio/sessions-user', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken()
          },
          body: JSON.stringify({
            target: sessState.target,
            user_id: userId,
            limit: 100
          })
        });
        const data = await res.json();
        if (!data.success || !data.user) {
          showToast('❌ ' + (data.message || 'No se pudo cargar el detalle del usuario'));
          return;
        }
        renderUserDetail(data.user, Array.isArray(data.sessions) ? data.sessions : []);
      } catch (e) {
        showToast('❌ Error de red cargando sesiones del usuario');
      }
    }

    function statusBadgeInfo(status) {
      if (status === 'active') return { label: '🟢 Activo', bg: 'rgba(34,197,94,0.18)', color: '#86efac' };
      if (status === 'revoked') return { label: '🚫 Revocado', bg: 'rgba(239,68,68,0.2)', color: '#fca5a5' };
      if (status === 'logged_out') return { label: '⚪ Cerró sesión', bg: 'rgba(148,163,184,0.18)', color: '#cbd5e1' };
      return { label: '⌛ Expirado', bg: 'rgba(245,158,11,0.18)', color: '#fcd34d' };
    }

    function renderUserDetail(user, sessions) {
      const emptyBox = document.getElementById('sessEmptyState');
      const detailBox = document.getElementById('sessUserDetailBox');
      if (emptyBox) emptyBox.style.display = 'none';
      if (detailBox) detailBox.style.display = 'flex';

      const titleEl = document.getElementById('sessDetailTitle');
      const badgeEl = document.getElementById('sessDetailActiveBadge');
      const metaEl = document.getElementById('sessDetailMeta');
      const btnRevokeAll = document.getElementById('btnSessRevokeAll');

      if (titleEl) {
        titleEl.textContent = (user.username || user.user_email || ('Usuario #' + user.user_id)) + ' (ID: ' + user.user_id + ')';
      }
      if (badgeEl) {
        badgeEl.textContent = (user.active_count || 0) + ' token(s) activo(s)';
      }
      if (metaEl) {
        metaEl.textContent = (user.user_email ? ('Email: ' + user.user_email + ' · ') : '')
          + (user.user_role ? ('Rol: ' + user.user_role + ' · ') : '')
          + 'Último login: ' + (user.last_login_at || '—')
          + ' · Último cierre: ' + (user.last_logout_at || '—');
      }
      if (btnRevokeAll) {
        btnRevokeAll.disabled = (user.active_count || 0) === 0;
        btnRevokeAll.style.opacity = (user.active_count || 0) === 0 ? '0.5' : '1';
      }

      const activeContainer = document.getElementById('sessActiveTokensContainer');
      const activeCountLabel = document.getElementById('sessActiveCountLabel');
      const activeSessions = sessions.filter((s) => s.status === 'active');
      if (activeCountLabel) activeCountLabel.textContent = activeSessions.length + ' activo(s)';

      if (activeContainer) {
        activeContainer.textContent = '';
        if (!activeSessions.length) {
          const msg = document.createElement('div');
          msg.style.cssText = 'font-size:0.8rem; color:var(--ts-muted); padding:10px 0;';
          msg.textContent = 'Este usuario no tiene tokens activos en este momento.';
          activeContainer.appendChild(msg);
        } else {
          activeSessions.forEach((s) => {
            const card = document.createElement('div');
            card.style.cssText = 'background:var(--ts-bg); border:1px solid rgba(34,197,94,0.35); border-radius:10px; padding:12px 14px; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px;';

            const info = document.createElement('div');
            info.style.cssText = 'display:flex; flex-direction:column; gap:4px; min-width:240px; flex:1;';

            const line1 = document.createElement('div');
            line1.style.cssText = 'font-size:0.8rem; font-weight:700; color:#fff; display:flex; align-items:center; gap:8px; flex-wrap:wrap;';
            const codeEl = document.createElement('code');
            codeEl.style.color = '#86efac';
            codeEl.textContent = 'SID: ' + s.sid_preview;
            const ipEl = document.createElement('span');
            ipEl.style.cssText = 'font-size:0.74rem; color:var(--ts-muted); font-weight:500;';
            ipEl.textContent = 'IP: ' + (s.ip_address || '—');
            line1.appendChild(codeEl);
            line1.appendChild(ipEl);

            const line2 = document.createElement('div');
            line2.style.cssText = 'font-size:0.74rem; color:var(--ts-muted);';
            line2.textContent = 'Login: ' + (s.logged_in_at || '—') + ' · Últ. actividad: ' + (s.last_activity_at || '—') + ' · Expira: ' + (s.expires_at || '—');

            const line3 = document.createElement('div');
            line3.style.cssText = 'font-size:0.71rem; color:#94a3b8; word-break:break-word;';
            line3.textContent = 'Dispositivo: ' + (s.user_agent || 'Desconocido');

            info.appendChild(line1);
            info.appendChild(line2);
            info.appendChild(line3);

            const actions = document.createElement('div');
            actions.style.cssText = 'display:flex; align-items:center; gap:6px; flex-wrap:wrap;';

            const revokeBtn = document.createElement('button');
            revokeBtn.type = 'button';
            revokeBtn.className = 'ts-btn ts-btn-secondary';
            revokeBtn.style.cssText = 'padding:6px 10px; font-size:0.75rem; background:rgba(245,158,11,0.16); color:#fcd34d; border:1px solid rgba(245,158,11,0.4);';
            revokeBtn.textContent = '🚫 Desactivar token';
            revokeBtn.onclick = () => confirmRevokeSingleSession(s);

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'ts-btn ts-btn-secondary';
            delBtn.style.cssText = 'padding:6px 10px; font-size:0.75rem; background:rgba(239,68,68,0.16); color:#fca5a5; border:1px solid rgba(239,68,68,0.4);';
            delBtn.textContent = '🗑️ Borrar sesión';
            delBtn.onclick = () => confirmDeleteToken(s);

            actions.appendChild(revokeBtn);
            actions.appendChild(delBtn);

            card.appendChild(info);
            card.appendChild(actions);
            activeContainer.appendChild(card);
          });
        }
      }

      const histBody = document.getElementById('sessHistoryContainer');
      const histCount = document.getElementById('sessHistoryCountLabel');
      if (histCount) histCount.textContent = sessions.length + ' registro(s)';

      if (histBody) {
        histBody.textContent = '';
        sessions.forEach((s) => {
          const tr = document.createElement('tr');
          tr.style.borderBottom = '1px solid rgba(51,65,85,0.45)';

          const stInfo = statusBadgeInfo(s.status);
          const tdStatus = document.createElement('td');
          tdStatus.style.padding = '8px 10px';
          const pill = document.createElement('span');
          pill.style.cssText = 'display:inline-block; padding:2px 7px; border-radius:999px; font-size:0.7rem; font-weight:700; white-space:nowrap; background:' + stInfo.bg + '; color:' + stInfo.color + ';';
          pill.textContent = stInfo.label;
          tdStatus.appendChild(pill);

          const tdSid = document.createElement('td');
          tdSid.style.cssText = 'padding:8px 10px; font-family:monospace;';
          tdSid.textContent = s.sid_preview || '—';

          const tdIn = document.createElement('td');
          tdIn.style.cssText = 'padding:8px 10px; white-space:nowrap;';
          tdIn.textContent = s.logged_in_at || '—';

          const tdAct = document.createElement('td');
          tdAct.style.cssText = 'padding:8px 10px; white-space:nowrap;';
          tdAct.textContent = s.last_activity_at || '—';

          const tdOut = document.createElement('td');
          tdOut.style.cssText = 'padding:8px 10px;';
          tdOut.textContent = (s.revoked_at || s.logged_out_at || '—') + (s.revoked_reason ? (' (' + s.revoked_reason + ')') : '');

          const tdIp = document.createElement('td');
          tdIp.style.cssText = 'padding:8px 10px; max-width:220px; word-break:break-word;';
          tdIp.textContent = (s.ip_address || '—') + (s.user_agent ? (' · ' + s.user_agent.slice(0, 60)) : '');

          const tdAction = document.createElement('td');
          tdAction.style.cssText = 'padding:8px 10px; white-space:nowrap;';
          const delBtn = document.createElement('button');
          delBtn.type = 'button';
          delBtn.className = 'ts-btn ts-btn-secondary';
          delBtn.style.cssText = 'padding:4px 8px; font-size:0.7rem; color:#fca5a5;';
          delBtn.textContent = '🗑️ Borrar sesión';
          delBtn.onclick = () => confirmDeleteToken(s);
          tdAction.appendChild(delBtn);

          tr.appendChild(tdStatus);
          tr.appendChild(tdSid);
          tr.appendChild(tdIn);
          tr.appendChild(tdAct);
          tr.appendChild(tdOut);
          tr.appendChild(tdIp);
          tr.appendChild(tdAction);
          histBody.appendChild(tr);
        });
      }
    }

    function getRevokeReason() {
      const inp = document.getElementById('sessRevokeReasonInput');
      return (inp && inp.value.trim() !== '') ? inp.value.trim() : 'Deslogueo forzado desde Frame Studio';
    }

    function confirmRevokeSingleSession(session) {
      openConfirmModal({
        icon: '🚫',
        title: 'Desactivar token / Forzar deslogueo',
        message: 'Se revocará el token ' + session.sid_preview + ' (IP: ' + (session.ip_address || '—') + '). En la próxima petición el usuario/atacante será expulsado inmediatamente.',
        acceptText: 'Desactivar token',
        acceptClass: 'ts-btn-danger',
        onAccept: async () => {
          await executeRevoke({ mode: 'single', sid: session.sid, user_id: session.user_id });
        }
      });
    }

    window.confirmRevokeAllUserSessions = function () {
      if (!sessState.selectedUserId) return;
      openConfirmModal({
        icon: '🚨',
        title: 'Cerrar todas las sesiones del usuario',
        message: 'Se revocarán TODOS los tokens activos del usuario ID "' + sessState.selectedUserId + '" en todos los dispositivos.',
        acceptText: 'Cerrar todas',
        acceptClass: 'ts-btn-danger',
        onAccept: async () => {
          await executeRevoke({ mode: 'all', sid: '', user_id: sessState.selectedUserId });
        }
      });
    };

    async function executeRevoke({ mode, sid, user_id }) {
      try {
        const res = await fetch('/_frame/studio/sessions-revoke', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken()
          },
          body: JSON.stringify({
            target: sessState.target,
            mode,
            sid,
            user_id,
            reason: getRevokeReason()
          })
        });
        const data = await res.json();
        if (!data.success) {
          showToast('❌ ' + (data.message || 'No se pudo revocar la sesión'));
          return;
        }
        showToast('✅ Sesión revocada (' + (data.affected || 0) + ' registro(s))');
        await window.searchUserSessions();
        if (sessState.selectedUserId) {
          await loadUserSessionDetail(sessState.selectedUserId);
        }
      } catch (e) {
        showToast('❌ Error de red revocando sesión');
      }
    }

    function confirmDeleteToken(session) {
      openConfirmModal({
        icon: '🗑️',
        title: 'Borrar sesión',
        message: 'Se eliminará únicamente esta sesión (' + session.sid_preview + ') de frame_user_sessions y su archivo de sesión PHP. No elimina la cuenta del usuario. En modo estricto, fuerza el deslogueo inmediato si estaba activa.',
        acceptText: 'Borrar sesión',
        acceptClass: 'ts-btn-danger',
        onAccept: async () => {
          try {
            const res = await fetch('/_frame/studio/sessions-delete', {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken()
              },
              body: JSON.stringify({
                target: sessState.target,
                sid: session.sid
              })
            });
            const data = await res.json();
            if (!data.success) {
              showToast('❌ ' + (data.message || 'No se pudo borrar el token'));
              return;
            }
            showToast('🗑️ Token eliminado correctamente');
            await window.searchUserSessions();
            if (sessState.selectedUserId) {
              await loadUserSessionDetail(sessState.selectedUserId);
            }
          } catch (e) {
            showToast('❌ Error de red eliminando token');
          }
        }
      });
    }
  })();
</script>
