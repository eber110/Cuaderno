<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<style>
  .seo-card {
    background: var(--ts-surface);
    border: 1px solid var(--ts-border);
    border-radius: 12px;
    padding: 16px 20px;
    display: flex;
    flex-direction: column;
    gap: 12px;
  }
  .seo-grid-2 {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 12px;
  }
  .seo-serp-preview {
    background: #fff;
    color: #202124;
    border-radius: 10px;
    padding: 14px 16px;
    border: 1px solid #dadce0;
    font-family: Arial, sans-serif;
  }
  .seo-code-box {
    background: #090d16;
    border: 1px solid var(--ts-border);
    border-radius: 9px;
    padding: 12px 14px;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.75rem;
    line-height: 1.5;
    color: #e2e8f0;
    white-space: pre-wrap;
    word-break: break-word;
    margin: 0;
    max-height: 280px;
    overflow-y: auto;
  }
</style>

<!-- STAGE: PANEL DE SEO GLOBAL, ROBOTS.TXT, SITEMAP.XML Y CONTROLADORES -->
<div id="seoSandboxView" style="display:none; flex-direction:column; flex:1; width:100%; align-self:stretch; min-height:0; overflow-y:auto; padding:22px; gap:16px; background:var(--ts-bg); border-radius:10px; border:1px solid var(--ts-border);">
  <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; background:var(--ts-surface); border:1px solid var(--ts-border); border-radius:12px; padding:16px 20px;">
    <div>
      <h2 style="font-size:1.1rem; font-weight:700; color:#fff; margin-bottom:4px;">🔎 Centro SEO Global y Dinámico</h2>
      <p id="seoStageSubtitle" style="font-size:0.8rem; color:var(--ts-muted);">Configura nombre de aplicación, dominio web, keywords, Open Graph, <code>robots.txt</code> y <code>sitemap.xml</code>. Los controladores heredan este SEO salvo que usen <code>$this->seo([...])</code>.</p>
    </div>
    <span id="seoHeaderEnvPill" class="ts-badge" style="font-size:0.76rem; padding:4px 10px;">💻 Dev Local</span>
  </div>

  <!-- 1. Identidad, Dirección Web y Keywords -->
  <section class="seo-card" data-seo-block="identity">
    <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px;">
      <div>
        <h3 style="font-size:0.96rem; font-weight:700; color:#fff;">🌐 Identidad, Dirección Web y Keywords</h3>
        <p style="font-size:0.75rem; color:var(--ts-muted);">Metadatos globales aplicados automáticamente por <code>Control::confView()</code> y <code>SeoModule</code>.</p>
      </div>
      <label id="seoSyncEnvWrap" style="display:inline-flex; align-items:center; gap:6px; font-size:0.76rem; color:var(--ts-text); cursor:pointer;">
        <input type="checkbox" id="seoSyncEnvCheck" checked>
        <span>Sincronizar también con .env local</span>
      </label>
    </div>

    <div class="seo-grid-2">
      <div>
        <label class="ts-label" style="font-size:0.73rem;">Nombre de la Aplicación (<code>site_name</code> / <code>APP_NAME</code>)</label>
        <input type="text" id="seoSiteName" class="ts-input-text" placeholder="Ej: Mi Aplicación" oninput="updateSeoLiveSerp()">
      </div>
      <div>
        <label class="ts-label" style="font-size:0.73rem;">Dirección Web Canónica (<code>site_url</code>)</label>
        <input type="text" id="seoSiteUrl" class="ts-input-text" placeholder="https://www.tudominio.com" style="font-family:monospace;" oninput="updateSeoLiveSerp()">
      </div>
      <div>
        <label class="ts-label" style="font-size:0.73rem;">Plantilla de Título (<code>{title} | {site_name}</code>)</label>
        <input type="text" id="seoTitleTemplate" class="ts-input-text" placeholder="{title} | {site_name}" style="font-family:monospace;">
      </div>
      <div>
        <label class="ts-label" style="font-size:0.73rem;">Autor por defecto (<code>&lt;meta name="author"&gt;</code>)</label>
        <input type="text" id="seoAuthor" class="ts-input-text" placeholder="Nombre de empresa o autor">
      </div>
    </div>

    <div>
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
        <label class="ts-label" style="font-size:0.73rem; margin:0;">Descripción Global (<code>meta description</code>)</label>
        <span id="seoDescCount" style="font-size:0.71rem; color:var(--ts-muted);">0 / 160 chars</span>
      </div>
      <textarea id="seoDescription" class="ts-input-text" rows="2" placeholder="Descripción breve y clara para buscadores (ideal 120-160 caracteres)…" oninput="updateSeoLiveSerp()"></textarea>
    </div>

    <div class="seo-grid-2">
      <div>
        <label class="ts-label" style="font-size:0.73rem;">Keywords Globales (separadas por coma)</label>
        <input type="text" id="seoKeywords" class="ts-input-text" placeholder="php, framework, desarrollo web, software">
      </div>
      <div>
        <label class="ts-label" style="font-size:0.73rem;">Directiva Robots por defecto</label>
        <select id="seoDefaultRobots" class="ts-input-text">
          <option value="index, follow">index, follow (Indexar sitio)</option>
          <option value="noindex, follow">noindex, follow</option>
          <option value="index, nofollow">index, nofollow</option>
          <option value="noindex, nofollow">noindex, nofollow (Ocultar de buscadores)</option>
        </select>
      </div>
      <div>
        <label class="ts-label" style="font-size:0.73rem;">Subdominios / Hosts no indexables (coma)</label>
        <input type="text" id="seoNoIndexHosts" class="ts-input-text" placeholder="staging.tudominio.com, dev.tudominio.com" style="font-family:monospace; font-size:0.76rem;">
      </div>
      <div>
        <label class="ts-label" style="font-size:0.73rem;">Rutas con <code>noindex</code> / <code>X-Robots-Tag</code> (coma)</label>
        <input type="text" id="seoNoIndexRoutes" class="ts-input-text" placeholder="/admin*, /login, /terminar-sesion" style="font-family:monospace; font-size:0.76rem;">
      </div>
    </div>

    <!-- Vista previa SERP Google -->
    <div>
      <div style="font-size:0.73rem; font-weight:700; color:var(--ts-muted); margin-bottom:6px;">Vista Previa en Buscadores (Google SERP)</div>
      <div class="seo-serp-preview">
        <div id="seoSerpUrl" style="font-size:12px; color:#202124; margin-bottom:2px;">https://www.tudominio.com</div>
        <div id="seoSerpTitle" style="font-size:18px; color:#1a0dab; font-weight:400; margin-bottom:3px;">Mi Sitio</div>
        <div id="seoSerpDesc" style="font-size:13px; color:#4d5156; line-height:1.4;">Descripción global del sitio en resultados de búsqueda.</div>
      </div>
    </div>
  </section>

  <!-- 2. Open Graph, Twitter Cards y Person Schema -->
  <section class="seo-card" data-seo-block="opengraph">
    <div>
      <h3 style="font-size:0.96rem; font-weight:700; color:#fff;">📱 Open Graph, Twitter Cards y JSON-LD</h3>
      <p style="font-size:0.75rem; color:var(--ts-muted);">Controla cómo se previsualiza tu sitio al compartirse y los datos estructurados <code>Person</code>.</p>
    </div>

    <div class="seo-grid-2">
      <div>
        <label class="ts-label" style="font-size:0.73rem;">OG Locale</label>
        <input type="text" id="seoOgLocale" class="ts-input-text" placeholder="es_CL">
      </div>
      <div>
        <label class="ts-label" style="font-size:0.73rem;">OG Type</label>
        <select id="seoOgType" class="ts-input-text">
          <option value="website">website</option>
          <option value="article">article</option>
          <option value="product">product</option>
          <option value="profile">profile</option>
        </select>
      </div>
      <div>
        <label class="ts-label" style="font-size:0.73rem;">Imagen Open Graph por defecto (ruta o URL)</label>
        <input type="text" id="seoOgImage" class="ts-input-text" placeholder="/App/Public/Img/Custom/img-og.webp" style="font-family:monospace; font-size:0.76rem;">
      </div>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
        <div>
          <label class="ts-label" style="font-size:0.73rem;">Twitter Card</label>
          <select id="seoTwitterCard" class="ts-input-text">
            <option value="summary_large_image">summary_large_image</option>
            <option value="summary">summary</option>
          </select>
        </div>
        <div>
          <label class="ts-label" style="font-size:0.73rem;">Twitter @usuario</label>
          <input type="text" id="seoTwitterSite" class="ts-input-text" placeholder="@miusuario">
        </div>
      </div>
    </div>

    <div style="background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:9px; padding:12px; display:flex; flex-direction:column; gap:10px;">
      <label style="display:flex; align-items:center; gap:8px; font-size:0.82rem; font-weight:600; color:#fff; cursor:pointer;">
        <input type="checkbox" id="seoPersonEnabled">
        <span>Incluir Schema JSON-LD de Persona / Autor (<code>personSchema()</code>)</span>
      </label>
      <div class="seo-grid-2">
        <div>
          <label class="ts-label" style="font-size:0.72rem;">Nombre</label>
          <input type="text" id="seoPersonName" class="ts-input-text" placeholder="Ej: Eber...">
        </div>
        <div>
          <label class="ts-label" style="font-size:0.72rem;">URL Canónica</label>
          <input type="text" id="seoPersonUrl" class="ts-input-text" placeholder="https://..." style="font-family:monospace;">
        </div>
        <div>
          <label class="ts-label" style="font-size:0.72rem;">Cargo / Especialidad (jobTitle)</label>
          <input type="text" id="seoPersonJob" class="ts-input-text" placeholder="Software Architect">
        </div>
        <div>
          <label class="ts-label" style="font-size:0.72rem;">Temas (knowsAbout, coma)</label>
          <input type="text" id="seoPersonKnows" class="ts-input-text" placeholder="PHP, SEO, Arquitectura Web">
        </div>
      </div>
    </div>
  </section>

  <!-- 3. robots.txt -->
  <section class="seo-card" data-seo-block="robots">
    <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
      <div>
        <h3 style="font-size:0.96rem; font-weight:700; color:#fff;">🤖 Generación de <code>robots.txt</code></h3>
        <p style="font-size:0.75rem; color:var(--ts-muted);">Servido automáticamente en <code>GET /robots.txt</code> cuando las rutas automáticas están activas.</p>
      </div>
      <label style="display:inline-flex; align-items:center; gap:7px; font-size:0.8rem; font-weight:600; color:#fff; cursor:pointer;">
        <input type="checkbox" id="seoAutoRoutesEnabled" checked>
        <span>Servir /robots.txt y /sitemap.xml automáticamente</span>
      </label>
    </div>

    <div class="seo-grid-2">
      <div style="display:flex; flex-direction:column; gap:8px;">
        <div style="display:grid; grid-template-columns:1fr auto; gap:8px; align-items:end;">
          <div>
            <label class="ts-label" style="font-size:0.72rem;">User-agent</label>
            <input type="text" id="seoRobotsAgent" class="ts-input-text" value="*" style="font-family:monospace;">
          </div>
          <label style="display:inline-flex; align-items:center; gap:6px; font-size:0.76rem; color:var(--ts-text); padding-bottom:8px; cursor:pointer;">
            <input type="checkbox" id="seoRobotsIncludeSitemap" checked>
            <span>Incluir línea Sitemap:</span>
          </label>
        </div>
        <div>
          <label class="ts-label" style="font-size:0.72rem;">Rutas Allow (coma o una por línea)</label>
          <textarea id="seoRobotsAllow" class="ts-input-text" rows="2" style="font-family:monospace; font-size:0.76rem;" placeholder="/"></textarea>
        </div>
        <div>
          <label class="ts-label" style="font-size:0.72rem;">Rutas Disallow (coma o una por línea)</label>
          <textarea id="seoRobotsDisallow" class="ts-input-text" rows="2" style="font-family:monospace; font-size:0.76rem;" placeholder="/admin, /_frame/"></textarea>
        </div>
        <div>
          <label class="ts-label" style="font-size:0.72rem;">Directivas extra (opcional)</label>
          <textarea id="seoRobotsCustom" class="ts-input-text" rows="2" style="font-family:monospace; font-size:0.75rem;" placeholder="Crawl-delay: 5"></textarea>
        </div>
      </div>

      <div style="display:flex; flex-direction:column; gap:6px;">
        <div style="display:flex; justify-content:space-between; align-items:center;">
          <span style="font-size:0.75rem; font-weight:700; color:#e2e8f0;">Vista Previa <code>/robots.txt</code></span>
          <button type="button" class="ts-btn ts-btn-secondary" style="padding:3px 8px; font-size:0.71rem;" onclick="copySeoPreviewBox('seoRobotsPreviewPre', 'robots.txt')">📋 Copiar</button>
        </div>
        <pre id="seoRobotsPreviewPre" class="seo-code-box" style="flex:1;"></pre>
      </div>
    </div>
  </section>

  <!-- 4. sitemap.xml -->
  <section class="seo-card" data-seo-block="sitemap">
    <div>
      <h3 style="font-size:0.96rem; font-weight:700; color:#fff;">🗺️ Generación de <code>sitemap.xml</code></h3>
      <p style="font-size:0.75rem; color:var(--ts-muted);">Incluye rutas GET estáticas del proyecto (con soporte automático <code>hreflang</code> si <code>APP_MULTILANG=true</code>).</p>
    </div>

    <div class="seo-grid-2">
      <div>
        <label class="ts-label" style="font-size:0.72rem;">Rutas excluidas del sitemap (coma)</label>
        <input type="text" id="seoSitemapExcludes" class="ts-input-text" style="font-family:monospace; font-size:0.76rem;" placeholder="/sitemap.xml, /robots.txt, /admin*, /_frame/*">
      </div>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
        <div>
          <label class="ts-label" style="font-size:0.72rem;">Frecuencia por defecto</label>
          <select id="seoSitemapFreq" class="ts-input-text">
            <option value="daily">daily</option>
            <option value="weekly" selected>weekly</option>
            <option value="monthly">monthly</option>
            <option value="yearly">yearly</option>
            <option value="always">always</option>
            <option value="hourly">hourly</option>
          </select>
        </div>
        <div>
          <label class="ts-label" style="font-size:0.72rem;">Prioridad por defecto</label>
          <input type="number" id="seoSitemapPriority" class="ts-input-text" min="0.0" max="1.0" step="0.1" value="0.8">
        </div>
      </div>
    </div>

    <div class="sec-table-wrap" style="max-height:220px; overflow-y:auto;">
      <table class="sec-table">
        <thead>
          <tr><th>Ruta GET</th><th>Controlador</th><th>Frecuencia</th><th>Prioridad</th><th>Incluir</th></tr>
        </thead>
        <tbody id="seoSitemapRoutesBody"></tbody>
      </table>
    </div>

    <div style="display:flex; flex-direction:column; gap:6px;">
      <div style="display:flex; justify-content:space-between; align-items:center;">
        <span style="font-size:0.75rem; font-weight:700; color:#e2e8f0;">Vista Previa <code>/sitemap.xml</code></span>
        <button type="button" class="ts-btn ts-btn-secondary" style="padding:3px 8px; font-size:0.71rem;" onclick="copySeoPreviewBox('seoSitemapPreviewPre', 'sitemap.xml')">📋 Copiar</button>
      </div>
      <pre id="seoSitemapPreviewPre" class="seo-code-box"></pre>
    </div>
  </section>

  <!-- 5. SEO Global vs Controladores -->
  <section class="seo-card" data-seo-block="controllers">
    <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
      <div>
        <h3 style="font-size:0.96rem; font-weight:700; color:#fff;">🎛️ Herencia Global vs SEO Dinámico por Controlador</h3>
        <p style="font-size:0.75rem; color:var(--ts-muted);">Cada controlador que extiende <code>Base\Control\Control</code> hereda automáticamente el SEO global. Para secciones dinámicas (artículos, productos, perfiles) puedes sobrescribir solo los campos necesarios.</p>
      </div>
      <button type="button" class="ts-btn ts-btn-secondary" style="padding:5px 10px; font-size:0.74rem;" onclick="copySeoPreviewBox('seoControllerSnippetPre', 'Snippet PHP')">📋 Copiar ejemplo PHP</button>
    </div>

    <pre id="seoControllerSnippetPre" class="seo-code-box">// En cualquier controlador que extienda Base\Control\Control:
// Los campos omitidos heredan automáticamente la configuración SEO global.
public function show(string $slug): void
{
  $post = Post::findBySlug($slug);

  $this->seo([
    'title'       => $post['titulo'],
    'description' => $post['resumen'],
    'keywords'    => $post['tags'],
    'image'       => $post['portada_url'],
    'type'        => 'article',
    'canonical'   => '/blog/' . $slug,
  ])->view('blog.show', ['post' => $post]);
}</pre>

    <div class="sec-table-wrap" style="max-height:240px; overflow-y:auto;">
      <table class="sec-table">
        <thead>
          <tr><th>Controlador</th><th>Archivo</th><th>Modo SEO</th><th>Métodos detectados</th></tr>
        </thead>
        <tbody id="seoControllersBody"></tbody>
      </table>
    </div>
  </section>
</div>

<script>
  (function () {
    const seoState = {
      target: 'local',
      loadedOnce: false,
      activeSection: 'all',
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

    function splitList(raw) {
      return String(raw || '').split(/[\r\n,]+/).map(s => s.trim()).filter(Boolean);
    }

    window.setSeoTarget = function (target, opts = {}) {
      const next = target === 'remote' ? 'remote' : 'local';
      if (!opts.fromTopbar && typeof window.setStudioEnvMode === 'function' && typeof window.getStudioEnvMode === 'function') {
        const mappedEnv = next === 'remote' ? 'production' : 'local';
        if (window.getStudioEnvMode() !== mappedEnv) {
          window.setStudioEnvMode(mappedEnv, { fromSeo: true, skipNetwork: !!opts.skipNetwork });
          return;
        }
      }
      seoState.target = next;
      const badge = document.getElementById('seoTargetBadge');
      const pill = document.getElementById('seoHeaderEnvPill');
      const syncWrap = document.getElementById('seoSyncEnvWrap');
      const opsBox = document.getElementById('seoRemoteOpsBox');
      if (badge) badge.textContent = next === 'remote' ? 'Producción' : 'Local';
      if (pill) {
        pill.textContent = next === 'remote' ? '🛡️ Producción (Remoto)' : '💻 Dev Local';
        pill.style.color = next === 'remote' ? '#6ee7b7' : 'var(--ts-primary)';
        pill.style.borderColor = next === 'remote' ? 'rgba(16, 185, 129, 0.4)' : 'rgba(56, 189, 248, 0.3)';
        pill.style.background = next === 'remote' ? 'rgba(16, 185, 129, 0.14)' : 'rgba(56, 189, 248, 0.15)';
      }
      if (syncWrap) syncWrap.style.display = next === 'local' ? 'inline-flex' : 'none';
      if (opsBox) opsBox.style.display = 'none';

      if (opts.skipNetwork) {
        seoState.loadedOnce = false;
      } else {
        window.loadSeoState(true);
      }
    };

    window.setSeoSectionFilter = function (secId) {
      seoState.activeSection = secId || 'all';
      document.querySelectorAll('.seo-nav-btn').forEach(btn => {
        const isAct = btn.getAttribute('data-seo-section') === seoState.activeSection;
        btn.className = 'ts-btn seo-nav-btn ' + (isAct ? 'ts-btn-primary' : 'ts-btn-secondary');
      });
      document.querySelectorAll('[data-seo-block]').forEach(el => {
        const blk = el.getAttribute('data-seo-block');
        el.style.display = (seoState.activeSection === 'all' || seoState.activeSection === blk) ? 'flex' : 'none';
      });
    };

    window.loadSeoState = async function (force = false) {
      if (seoState.loadedOnce && !force && seoState.data) {
        renderAllSeo();
        return;
      }
      try {
        const res = await fetch('/_frame/studio/seo-state?target=' + encodeURIComponent(seoState.target));
        const data = await res.json();
        seoState.loadedOnce = true;

        const hintBox = document.getElementById('seoRemoteHintBox');
        const hintMsg = document.getElementById('seoRemoteHintMsg');
        const opsBox = document.getElementById('seoRemoteOpsBox');
        if (hintBox && hintMsg) {
          if (seoState.target === 'remote' && !data.success) {
            hintBox.style.display = 'block';
            hintMsg.textContent = data.message || 'No se pudo consultar SEO en producción.';
          } else {
            hintBox.style.display = 'none';
          }
        }
        if (opsBox) {
          opsBox.style.display = (seoState.target === 'remote' && data.needs_receiver_sync) ? 'flex' : 'none';
        }

        if (!data.success) {
          seoState.data = null;
          const hb = document.getElementById('seoHealthBox');
          if (hb) hb.innerHTML = `<span style="color:var(--ts-warning);">${esc(data.message || 'Sin datos disponibles')}</span>`;
          return;
        }

        seoState.data = data;
        renderAllSeo();
      } catch (e) {
        if (typeof showToast === 'function') showToast('❌ Error de red cargando SEO', 'error');
      }
    };

    function renderAllSeo() {
      if (!seoState.data || !seoState.data.config) return;
      const cfg = seoState.data.config;
      const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v ?? ''; };
      const setChk = (id, v) => { const el = document.getElementById(id); if (el) el.checked = !!v; };

      setVal('seoSiteName', cfg.site_name);
      setVal('seoSiteUrl', cfg.site_url);
      setVal('seoTitleTemplate', cfg.title_template);
      setVal('seoAuthor', cfg.author);
      setVal('seoDescription', cfg.description);
      setVal('seoKeywords', cfg.keywords);
      setVal('seoDefaultRobots', cfg.default_robots || 'index, follow');
      setVal('seoNoIndexHosts', Array.isArray(cfg.no_index_hosts) ? cfg.no_index_hosts.join(', ') : '');
      setVal('seoNoIndexRoutes', Array.isArray(cfg.no_index_routes) ? cfg.no_index_routes.join(', ') : '');

      setVal('seoOgLocale', cfg.og_locale || 'es');
      setVal('seoOgType', cfg.og_type || 'website');
      setVal('seoOgImage', cfg.og_image || '');
      setVal('seoTwitterCard', cfg.twitter_card || 'summary_large_image');
      setVal('seoTwitterSite', cfg.twitter_site || '');

      const ps = cfg.person_schema || {};
      setChk('seoPersonEnabled', ps.enabled);
      setVal('seoPersonName', ps.name);
      setVal('seoPersonUrl', ps.url);
      setVal('seoPersonJob', ps.jobTitle);
      setVal('seoPersonKnows', ps.knowsAbout);

      setChk('seoAutoRoutesEnabled', cfg.auto_routes_enabled !== false);
      const rb = cfg.robots || {};
      setVal('seoRobotsAgent', rb.user_agent || '*');
      setChk('seoRobotsIncludeSitemap', rb.include_sitemap !== false);
      setVal('seoRobotsAllow', Array.isArray(rb.allow) ? rb.allow.join('\n') : '/');
      setVal('seoRobotsDisallow', Array.isArray(rb.disallow) ? rb.disallow.join('\n') : '');
      setVal('seoRobotsCustom', rb.custom_rules || '');

      const sm = cfg.sitemap || {};
      setVal('seoSitemapExcludes', Array.isArray(sm.exclude_routes) ? sm.exclude_routes.join(', ') : '');
      setVal('seoSitemapFreq', sm.default_changefreq || 'weekly');
      setVal('seoSitemapPriority', sm.default_priority || '0.8');

      renderSitemapRoutesTable();
      renderControllersTable();
      window.updateSeoLiveSerp();
      renderPreviews(seoState.data.previews || {});
      renderSeoHealth(cfg);
    }

    function renderSeoHealth(cfg) {
      const box = document.getElementById('seoHealthBox');
      if (!box) return;
      const row = (ok, label) => `<div>${ok ? '🟢' : '🟡'} ${esc(label)}</div>`;
      const descLen = (cfg.description || '').length;
      box.innerHTML =
        row(Boolean(cfg.site_name), 'Nombre de aplicación') +
        row(Boolean(cfg.site_url && /^https?:\/\//i.test(cfg.site_url)), 'Dirección web canónica') +
        row(descLen >= 50 && descLen <= 165, `Descripción (${descLen} chars)`) +
        row(Boolean(cfg.keywords), 'Keywords configuradas') +
        row(Boolean(cfg.og_image), 'Imagen Open Graph') +
        row(cfg.auto_routes_enabled !== false, '/robots.txt + /sitemap.xml activos');
    }

    window.updateSeoLiveSerp = function () {
      const name = (document.getElementById('seoSiteName')?.value || '').trim() || 'Mi Sitio';
      const url = (document.getElementById('seoSiteUrl')?.value || '').trim() || 'https://www.tudominio.com';
      const desc = (document.getElementById('seoDescription')?.value || '').trim() || 'Descripción global del sitio en resultados de búsqueda.';
      const cnt = document.getElementById('seoDescCount');
      const uEl = document.getElementById('seoSerpUrl');
      const tEl = document.getElementById('seoSerpTitle');
      const dEl = document.getElementById('seoSerpDesc');

      if (cnt) {
        const len = (document.getElementById('seoDescription')?.value || '').length;
        cnt.textContent = `${len} / 160 chars`;
        cnt.style.color = len > 165 ? 'var(--ts-warning)' : 'var(--ts-muted)';
      }
      if (uEl) uEl.textContent = url;
      if (tEl) tEl.textContent = name;
      if (dEl) dEl.textContent = desc;
    };

    function renderSitemapRoutesTable() {
      const tbody = document.getElementById('seoSitemapRoutesBody');
      if (!tbody || !seoState.data) return;
      const routes = Array.isArray(seoState.data.routes) ? seoState.data.routes : [];
      const sm = (seoState.data.config && seoState.data.config.sitemap) || {};
      const excludes = Array.isArray(sm.exclude_routes) ? sm.exclude_routes : [];
      const opts = sm.route_options || {};
      const defFreq = sm.default_changefreq || 'weekly';
      const defPrio = sm.default_priority || '0.8';

      if (!routes.length) {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; color:var(--ts-muted); padding:14px;">No hay rutas GET registradas aún.</td></tr>';
        return;
      }

      const isExcl = (uri) => excludes.some(ex => uri === ex || (ex.endsWith('*') && uri.startsWith(ex.slice(0, -1))));
      tbody.innerHTML = routes.map(r => {
        const uri = String(r.uri || '/');
        const ro = opts[uri] || {};
        const freq = ro.changefreq || defFreq;
        const prio = ro.priority || defPrio;
        const excluded = isExcl(uri);
        return `
          <tr>
            <td><code>${esc(uri)}</code></td>
            <td style="font-family:monospace; font-size:0.72rem; color:var(--ts-muted);">${esc(r.action || '')}</td>
            <td>
              <select class="ts-input-text" style="padding:3px 6px; font-size:0.73rem;" onchange="setSeoRouteOption('${esc(uri)}', 'changefreq', this.value)">
                ${['daily', 'weekly', 'monthly', 'yearly', 'always', 'hourly'].map(f => `<option value="${f}" ${freq === f ? 'selected' : ''}>${f}</option>`).join('')}
              </select>
            </td>
            <td>
              <input type="number" class="ts-input-text" min="0.0" max="1.0" step="0.1" value="${esc(prio)}" style="width:74px; padding:3px 6px; font-size:0.73rem;" onchange="setSeoRouteOption('${esc(uri)}', 'priority', this.value)">
            </td>
            <td>
              <input type="checkbox" ${!excluded ? 'checked' : ''} onchange="toggleSeoSitemapRouteInclude('${esc(uri)}', this.checked)">
            </td>
          </tr>
        `;
      }).join('');
    }

    window.setSeoRouteOption = function (uri, field, val) {
      if (!seoState.data || !seoState.data.config) return;
      if (!seoState.data.config.sitemap) seoState.data.config.sitemap = {};
      if (!seoState.data.config.sitemap.route_options) seoState.data.config.sitemap.route_options = {};
      if (!seoState.data.config.sitemap.route_options[uri]) seoState.data.config.sitemap.route_options[uri] = {};
      seoState.data.config.sitemap.route_options[uri][field] = val;
    };

    window.toggleSeoSitemapRouteInclude = function (uri, include) {
      if (!seoState.data || !seoState.data.config) return;
      if (!seoState.data.config.sitemap) seoState.data.config.sitemap = {};
      const excl = splitList(document.getElementById('seoSitemapExcludes')?.value || '');
      const idx = excl.indexOf(uri);
      if (include && idx >= 0) {
        excl.splice(idx, 1);
      } else if (!include && idx < 0) {
        excl.push(uri);
      }
      seoState.data.config.sitemap.exclude_routes = excl;
      const inp = document.getElementById('seoSitemapExcludes');
      if (inp) inp.value = excl.join(', ');
    };

    function renderControllersTable() {
      const tbody = document.getElementById('seoControllersBody');
      if (!tbody || !seoState.data) return;
      const list = Array.isArray(seoState.data.controllers) ? seoState.data.controllers : [];
      if (!list.length) {
        tbody.innerHTML = '<tr><td colspan="4" style="text-align:center; color:var(--ts-muted); padding:14px;">Sin controladores en App/Controllers/ (usa configuración global por defecto).</td></tr>';
        return;
      }
      tbody.innerHTML = list.map(c => {
        const isDyn = c.mode === 'dynamic';
        return `
          <tr>
            <td><strong>${esc(c.name)}</strong></td>
            <td style="font-family:monospace; font-size:0.72rem; color:var(--ts-muted);">${esc(c.file)}</td>
            <td><span class="ts-badge" style="color:${isDyn ? '#7dd3fc' : '#6ee7b7'};">${isDyn ? '🎛️ Dinámico' : '🌐 Global'}</span></td>
            <td style="font-family:monospace; font-size:0.72rem; color:var(--ts-muted);">${(c.methods || []).length ? esc(c.methods.join(', ')) : 'Hereda global'}</td>
          </tr>
        `;
      }).join('');
    }

    function renderPreviews(previews) {
      const rPre = document.getElementById('seoRobotsPreviewPre');
      const sPre = document.getElementById('seoSitemapPreviewPre');
      if (rPre) rPre.textContent = previews.robots_txt || '';
      if (sPre) sPre.textContent = previews.sitemap_xml || '';
    }

    function collectSeoConfigPayload() {
      const base = (seoState.data && seoState.data.config) ? JSON.parse(JSON.stringify(seoState.data.config)) : {};
      base.site_name = document.getElementById('seoSiteName')?.value || '';
      base.site_url = document.getElementById('seoSiteUrl')?.value || '';
      base.title_template = document.getElementById('seoTitleTemplate')?.value || '{title} | {site_name}';
      base.author = document.getElementById('seoAuthor')?.value || '';
      base.description = document.getElementById('seoDescription')?.value || '';
      base.keywords = document.getElementById('seoKeywords')?.value || '';
      base.default_robots = document.getElementById('seoDefaultRobots')?.value || 'index, follow';
      base.no_index_hosts = splitList(document.getElementById('seoNoIndexHosts')?.value || '');
      base.no_index_routes = splitList(document.getElementById('seoNoIndexRoutes')?.value || '');

      base.og_locale = document.getElementById('seoOgLocale')?.value || 'es';
      base.og_type = document.getElementById('seoOgType')?.value || 'website';
      base.og_image = document.getElementById('seoOgImage')?.value || '';
      base.twitter_card = document.getElementById('seoTwitterCard')?.value || 'summary_large_image';
      base.twitter_site = document.getElementById('seoTwitterSite')?.value || '';

      base.person_schema = {
        enabled: !!document.getElementById('seoPersonEnabled')?.checked,
        name: document.getElementById('seoPersonName')?.value || '',
        url: document.getElementById('seoPersonUrl')?.value || '',
        jobTitle: document.getElementById('seoPersonJob')?.value || '',
        knowsAbout: document.getElementById('seoPersonKnows')?.value || ''
      };

      base.auto_routes_enabled = !!document.getElementById('seoAutoRoutesEnabled')?.checked;
      base.robots = {
        user_agent: document.getElementById('seoRobotsAgent')?.value || '*',
        include_sitemap: !!document.getElementById('seoRobotsIncludeSitemap')?.checked,
        allow: splitList(document.getElementById('seoRobotsAllow')?.value || ''),
        disallow: splitList(document.getElementById('seoRobotsDisallow')?.value || ''),
        custom_rules: document.getElementById('seoRobotsCustom')?.value || ''
      };

      base.sitemap = Object.assign({}, base.sitemap || {}, {
        exclude_routes: splitList(document.getElementById('seoSitemapExcludes')?.value || ''),
        default_changefreq: document.getElementById('seoSitemapFreq')?.value || 'weekly',
        default_priority: document.getElementById('seoSitemapPriority')?.value || '0.8'
      });

      return base;
    }

    window.refreshSeoPreview = async function () {
      const config = collectSeoConfigPayload();
      try {
        const res = await fetch('/_frame/studio/seo-preview', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
          body: JSON.stringify({ config, routes: (seoState.data && seoState.data.routes) || [] })
        });
        const data = await res.json();
        if (data.success && data.previews) {
          renderPreviews(data.previews);
          renderSeoHealth(config);
          if (typeof showToast === 'function') showToast('👁️ Previsualización SEO actualizada');
        }
      } catch (e) {
        if (typeof showToast === 'function') showToast('❌ Error generando previsualización SEO', 'error');
      }
    };

    window.saveSeoConfig = async function () {
      const config = collectSeoConfigPayload();
      const sync_env = !!document.getElementById('seoSyncEnvCheck')?.checked;
      try {
        const res = await fetch('/_frame/studio/seo-save', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
          body: JSON.stringify({ target: seoState.target, config, sync_env })
        });
        const data = await res.json();
        if (data.success) {
          if (seoState.data) {
            seoState.data.config = data.config || config;
            if (data.previews) {
              seoState.data.previews = data.previews;
              renderPreviews(data.previews);
            }
          }
          renderSeoHealth(data.config || config);
          if (typeof showToast === 'function') showToast('✅ ' + (data.message || 'SEO global guardado'));
        } else {
          if (typeof showToast === 'function') showToast('❌ ' + (data.message || 'No se pudo guardar SEO'), 'error');
        }
      } catch (e) {
        if (typeof showToast === 'function') showToast('❌ Error de red guardando SEO', 'error');
      }
    };

    window.copySeoPreviewBox = function (preId, label) {
      const el = document.getElementById(preId);
      if (!el || !navigator.clipboard) return;
      navigator.clipboard.writeText(el.textContent || '').then(() => {
        if (typeof showToast === 'function') showToast('📋 ' + label + ' copiado al portapapeles');
      });
    };
  })();
</script>
