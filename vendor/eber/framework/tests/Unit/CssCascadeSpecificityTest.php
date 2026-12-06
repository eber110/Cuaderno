<?php

require_once dirname(__DIR__) . '/bootstrap.php';

use Base\Module\MinifyModule;

$runner = new ModularSuiteRunner('Unit/CssCascadeSpecificityTest');

$runner->test('Arquitectura @layer, orden de compilación CSS y estados funcionales críticos', function (ModularSuiteRunner $r): void {
  $outCss = $r->sandboxPath() . '/css.min.css';
  ob_start();
  MinifyModule::minifyCss([ROOT_PATH . '/Resources/Css'], $outCss, false);
  ob_end_clean();

  $r->assert(is_file($outCss), 'Debe generar css.min.css desde Resources/Css');
  $minCss = (string)file_get_contents($outCss);

  $r->assert(str_contains($minCss, '@layer normalize,base,components'), 'Debe declarar orden explícito @layer normalize,base,components');
  $r->assertSame(substr_count($minCss, '{'), substr_count($minCss, '}'), 'Las llaves { y } deben estar balanceadas tras minificar');

  $posTrack = strpos($minCss, '.floating-scroll-track)');
  $posContainer = strpos($minCss, '.floating-scroll-track.is-container-scroll)');
  $r->assert($posTrack !== false && $posContainer !== false, 'Deben existir ambos selectores de floating-scroll-track');
  $r->assert($posTrack < $posContainer, '.floating-scroll-track.is-container-scroll debe ir después de .floating-scroll-track');

  // Estados funcionales fuera de :where(...) para prevalecer sobre .flex-column y utilidades JIT
  $sortableCss = (string)file_get_contents(ROOT_PATH . '/Resources/Css/sortable.css');
  $r->assert(
    preg_match('/^\.sortable-item\.is-collapsed\s+\.content-item-body/m', $sortableCss) === 1,
    'sortable.css debe exponer .sortable-item.is-collapsed .content-item-body fuera de :where()'
  );
  $r->assert(
    str_contains($sortableCss, '.sortable-item.dragging') && str_contains($sortableCss, '.item-deleting'),
    'sortable.css debe promover estados dragging e item-deleting'
  );

  $moduleCss = (string)file_get_contents(ROOT_PATH . '/Resources/Css/moduleJsStyle.css');
  $r->assert(str_contains($moduleCss, '.hidden {') && str_contains($moduleCss, 'display: none !important;'), 'moduleJsStyle.css debe garantizar .hidden');
  $r->assert(str_contains($moduleCss, 'html.has-floating-scroll'), 'moduleJsStyle.css debe ocultar scrollbar nativo con html.has-floating-scroll');
  $r->assert(str_contains($moduleCss, 'html.js-loading .carousel:not([data-carousel-ready])'), 'Anti-FOUC de carousel debe condicionarse a html.js-loading');
  $r->assert(str_contains($moduleCss, 'html.js-loading .image-gallery:not([data-gallery-ready])'), 'Anti-FOUC de image-gallery debe condicionarse a html.js-loading');
  $r->assert(str_contains($moduleCss, 'html.js-loading .vertical-menu:not([data-menu-ready])'), 'Anti-FOUC de vertical-menu debe condicionarse a html.js-loading');
  $r->assert(str_contains($moduleCss, 'html.js-loading .remote-container:not([data-container-ready])'), 'Anti-FOUC de remote-container debe condicionarse a html.js-loading');

  $formCss = (string)file_get_contents(ROOT_PATH . '/Resources/Css/form.css');
  $r->assert(str_contains($formCss, 'html.js-loading .cut-phrase:not([data-cut-phrase-ready])'), 'Anti-FOUC de cut-phrase debe condicionarse a html.js-loading');

  $formCompCss = (string)file_get_contents(ROOT_PATH . '/Resources/Css/formComponents.css');
  $r->assert(str_contains($formCompCss, '.js-crop-img-preview-area.is-empty'), 'formComponents.css debe promover .js-crop-img-preview-area.is-empty');
  $r->assert(str_contains($formCompCss, '.js-load-img-preview-area.is-empty'), 'formComponents.css debe promover .js-load-img-preview-area.is-empty');
  $r->assert(str_contains($formCompCss, '.ui-dropzone-list.is-empty'), 'formComponents.css debe promover .ui-dropzone-list.is-empty');
});

$runner->test('Jerarquía z-index unificada en :root sin inversiones', function (ModularSuiteRunner $r): void {
  $moduleCss = (string)file_get_contents(ROOT_PATH . '/Resources/Css/moduleJsStyle.css');
  $tokens = [];
  if (preg_match_all('/--z-([a-z0-9-]+)\s*:\s*(\d+)\s*;/i', $moduleCss, $matches, PREG_SET_ORDER)) {
    foreach ($matches as $m) {
      $tokens[$m[1]] = (int)$m[2];
    }
  }

  $required = [
    'dropdown', 'modal-menu', 'combobox', 'to-up',
    'hamburger', 'floating-scroll-global', 'drawer-backdrop', 'drawer',
    'modal', 'floating-backdrop', 'popover', 'crop-modal',
    'floating-scroll-box', 'confirm', 'command-palette', 'sortable-avatar',
    'tooltip', 'toast', 'notification',
  ];
  foreach ($required as $key) {
    $r->assert(isset($tokens[$key]), "Debe existir token --z-{$key} en moduleJsStyle.css");
  }

  $r->assert($tokens['to-up'] < $tokens['hamburger'], '--z-to-up < --z-hamburger');
  $r->assert($tokens['hamburger'] < $tokens['floating-scroll-global'], '--z-hamburger < --z-floating-scroll-global');
  $r->assert($tokens['floating-scroll-global'] < $tokens['drawer'], '--z-floating-scroll-global < --z-drawer');
  $r->assert($tokens['drawer'] < $tokens['modal'], '--z-drawer < --z-modal');
  $r->assert($tokens['modal'] < $tokens['popover'], '--z-modal < --z-popover');
  $r->assert($tokens['popover'] < $tokens['crop-modal'], '--z-popover < --z-crop-modal');
  $r->assert($tokens['crop-modal'] < $tokens['floating-scroll-box'], '--z-crop-modal < --z-floating-scroll-box');
  $r->assert($tokens['floating-scroll-box'] < $tokens['confirm'], '--z-floating-scroll-box < --z-confirm');
  $r->assert($tokens['confirm'] < $tokens['tooltip'], '--z-confirm < --z-tooltip');
  $r->assert($tokens['tooltip'] < $tokens['notification'], '--z-tooltip < --z-notification');
});

$runner->test('Theme Studio incluye CSS completo de FloatingScroll y respeta @layer normalize', function (ModularSuiteRunner $r): void {
  $assets = \Base\Studio\Controllers\ThemeStudioController::getInputsStudioAssets(ROOT_PATH);
  $css = (string)($assets['css'] ?? '');
  $r->assert(str_contains($css, '.floating-scroll-track'), 'getInputsStudioAssets debe incluir .floating-scroll-track');
  $r->assert(str_contains($css, '.floating-scroll-track.is-container-scroll'), 'getInputsStudioAssets debe incluir .floating-scroll-track.is-container-scroll');
  $r->assert(str_contains($css, '.floating-scroll-thumb'), 'getInputsStudioAssets debe incluir .floating-scroll-thumb');

  $studioView = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/themeStudio.php');
  $r->assert(str_contains($studioView, '@layer normalize, base, components;'), 'themeStudio.php debe declarar @layer normalize, base, components;');
  $r->assert(
    preg_match('/@layer\s+normalize\s*\{\s*\*\s*\{\s*box-sizing:\s*border-box;\s*margin:\s*0;\s*padding:\s*0;\s*\}\s*\}/s', $studioView) === 1,
    'themeStudio.php debe aislar el reset * en @layer normalize'
  );
});

exit($runner->finish() ? 0 : 1);
