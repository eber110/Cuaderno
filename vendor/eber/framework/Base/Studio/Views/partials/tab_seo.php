<?php
if (!defined('ROOT_PATH') || !class_exists(\Base\Studio\StudioKernel::class) || !\Base\Studio\StudioKernel::isDevEnvironment()) {
  http_response_code(404);
  exit;
}
?>
<!-- TAB: SEO (Global, robots.txt, sitemap.xml y Controladores) -->
<div id="tab-seo" class="ts-tab-content">
  <div class="ts-section">
    <div class="ts-section-title">
      <span>Entorno SEO</span>
      <span id="seoTargetBadge" style="font-size:0.72rem; color:var(--ts-primary);">Local</span>
    </div>

    <div id="seoRemoteHintBox" style="display:none; background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.35); border-radius:8px; padding:8px 10px; font-size:0.74rem; color:#fcd34d; margin-bottom:10px; line-height:1.45;">
      <div id="seoRemoteHintMsg">Configura DEPLOY_URL, DEPLOY_TOKEN y SEED para consultar producción.</div>
      <button type="button" class="ts-btn ts-btn-secondary" style="margin-top:6px; padding:4px 8px; font-size:0.72rem;" onclick="switchTab('config')">⚙️ Ir a Config</button>
    </div>

    <div id="seoRemoteOpsBox" style="display:none; background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:9px 10px; margin-bottom:10px; flex-direction:column; gap:7px;">
      <div style="font-size:0.72rem; font-weight:700; color:#cbd5e1;">🚀 Despliegue y Receptor Remoto</div>
      <label style="display:flex; align-items:center; gap:6px; font-size:0.73rem; color:var(--ts-muted); cursor:pointer;">
        <input type="checkbox" id="seoDeployIncludeConfig">
        <span>Incluir Config / Vault (--config)</span>
      </label>
      <div style="display:flex; flex-direction:column; gap:6px;">
        <button type="button" class="ts-btn ts-btn-secondary" id="seoBtnSyncReceiver" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="studioTriggerSyncReceiver('seo')">🔄 1. Sync deploy.php (--push)</button>
        <button type="button" class="ts-btn ts-btn-primary" id="seoBtnRunDeploy" style="width:100%; justify-content:center; padding:6px 8px; font-size:0.74rem;" onclick="studioTriggerDeploy('seo')">🚀 2. Ejecutar frame deploy</button>
      </div>
      <div id="seoDeployResultBox" style="display:none; font-size:0.72rem; line-height:1.45; border-radius:6px; padding:7px 8px; border:1px solid var(--ts-border);"></div>
    </div>

    <p style="font-size:0.72rem; color:var(--ts-muted); line-height:1.45;">
      Lo que guardes aquí aplica de forma <strong>global</strong> en todo el sitio. Si un controlador llama <code>$this->seo([...])</code>, solo sobrescribe sus campos y hereda el resto.
    </p>
  </div>

  <div class="ts-section">
    <div class="ts-section-title"><span>Secciones</span></div>
    <div id="seoSectionsNav" style="display:flex; flex-direction:column; gap:4px;">
      <button type="button" class="ts-btn ts-btn-primary seo-nav-btn" data-seo-section="all" style="justify-content:flex-start; padding:7px 10px; font-size:0.78rem;" onclick="setSeoSectionFilter('all', this)">🧭 Todas las secciones</button>
      <button type="button" class="ts-btn ts-btn-secondary seo-nav-btn" data-seo-section="identity" style="justify-content:flex-start; padding:7px 10px; font-size:0.78rem;" onclick="setSeoSectionFilter('identity', this)">🌐 Identidad y Keywords</button>
      <button type="button" class="ts-btn ts-btn-secondary seo-nav-btn" data-seo-section="opengraph" style="justify-content:flex-start; padding:7px 10px; font-size:0.78rem;" onclick="setSeoSectionFilter('opengraph', this)">📱 Open Graph y Schema</button>
      <button type="button" class="ts-btn ts-btn-secondary seo-nav-btn" data-seo-section="robots" style="justify-content:flex-start; padding:7px 10px; font-size:0.78rem;" onclick="setSeoSectionFilter('robots', this)">🤖 robots.txt</button>
      <button type="button" class="ts-btn ts-btn-secondary seo-nav-btn" data-seo-section="sitemap" style="justify-content:flex-start; padding:7px 10px; font-size:0.78rem;" onclick="setSeoSectionFilter('sitemap', this)">🗺️ sitemap.xml</button>
      <button type="button" class="ts-btn ts-btn-secondary seo-nav-btn" data-seo-section="controllers" style="justify-content:flex-start; padding:7px 10px; font-size:0.78rem;" onclick="setSeoSectionFilter('controllers', this)">🎛️ Controladores (Global vs Dinámico)</button>
    </div>
  </div>

  <div class="ts-section">
    <div class="ts-section-title"><span>Salud SEO Global</span></div>
    <div id="seoHealthBox" style="background:var(--ts-bg); border:1px solid var(--ts-border); border-radius:8px; padding:10px; font-size:0.75rem; color:var(--ts-muted); display:flex; flex-direction:column; gap:5px;">
      Evaluando metadatos...
    </div>
  </div>
</div>
