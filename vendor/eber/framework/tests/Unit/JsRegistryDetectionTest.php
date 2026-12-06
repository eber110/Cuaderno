<?php

require_once dirname(__DIR__) . '/bootstrap.php';

use Base\Studio\Services\JsRegistryService;

$runner = new ModularSuiteRunner('Unit/JsRegistryDetectionTest');

$runner->test('Test A: Proyecto HTML vanilla genera 0 falsos positivos en módulos no-core', function (ModularSuiteRunner $r): void {
  $sandbox = $r->sandboxPath() . '/vanilla_html';
  @mkdir($sandbox . '/App/Views/Home', 0755, true);
  @mkdir($sandbox . '/App/Segment/Template', 0755, true);

  file_put_contents($sandbox . '/App/Views/Home/index.php', <<<'HTML'
<!DOCTYPE html>
<html lang="es">
<head><title>Vanilla</title></head>
<body>
  <header class="panel-sidebar">
    <a href="/acerca" class="nav-link">Acerca</a>
    <span class="color-icon-accordion">Icono</span>
    <span class="product-carousel-item">Producto</span>
  </header>
  <main>
    <img src="/logo.webp" alt="Logo">
    <form id="form-step-email" action="/enviar" method="post">
      <input type="text" name="nombre" disabled tabindex="0">
      <select name="pais"><option value="cl">Chile</option></select>
      <textarea name="nota"></textarea>
      <button type="submit">Enviar</button>
    </form>
    <table>
      <thead><tr><th>Col</th></tr></thead>
      <tbody><tr><td><code><?= strtoupper('hola') ?></code></td></tr></tbody>
    </table>
    <div class="icon-wrap"><?= svg('home') ?></div>
  </main>
  <script>
    const txt = 'not an input'.toUpperCase();
  </script>
</body>
</html>
HTML
  );

  $usage = JsRegistryService::detectUsage($sandbox);
  $falsePositives = [];
  foreach ($usage['components'] as $modName => $info) {
    if (($info['scope'] ?? 'local') !== 'core' && !empty($info['used'])) {
      $falsePositives[] = $modName;
    }
  }

  $r->assertSame([], $falsePositives, 'HTML vanilla no debe disparar falsos positivos en módulos no-core');
});

$runner->test('Test B: Módulos global e hybrid activos en jsConfig.json se reportan usados y se preservan en recomendación', function (ModularSuiteRunner $r): void {
  $sandbox = $r->sandboxPath() . '/global_hybrid';
  @mkdir($sandbox . '/App/Views/Home', 0755, true);
  file_put_contents($sandbox . '/App/Views/Home/clean.php', '<main><h1>Inicio limpio</h1></main>');

  file_put_contents($sandbox . '/jsConfig.json', json_encode([
    'priority' => ['aaSvgStore.js', 'querie.js', 'lang.js', 'uiFormUtils.js', 'http.js', 'confirmDialog.js', 'notification.js'],
    'exclude' => [],
    'functions' => [
      'defer' => [
        'floatingScroll' => [8, 'color2', 'no-phone'],
        'toUp' => ['back6'],
        'protectedMenuImage' => [false],
        'hideNavigationPath' => [],
        'initDarkMode' => [['storageKey' => 'demo-theme', 'autoDetect' => true]],
        'backgroundMotionText' => ['DEMO'],
      ],
      'async' => new stdClass(),
    ],
  ], JSON_PRETTY_PRINT));

  $usage = JsRegistryService::detectUsage($sandbox);
  foreach (['floatingScroll', 'toUp', 'protectedMenuImage', 'hideNavigationPath', 'initDarkMode', 'backgroundMotionText'] as $modName) {
    $info = $usage['components'][$modName] ?? null;
    $r->assert(is_array($info), "Debe existir entrada para {$modName}");
    $r->assert(!empty($info['used']), "{$modName} activo en modo global debe reportarse como usado");
    $r->assert(!empty($info['activeGlobal']), "{$modName} debe marcar activeGlobal=true");
    $r->assertSame('global_active', $info['usageKind'] ?? '', "{$modName} debe tener usageKind=global_active");
    $r->assert(in_array($modName, $usage['recommendedActive'], true), "{$modName} debe preservarse en recommendedActive");
  }

  // Modo local explícito en floatingScroll no se marca como global activo
  file_put_contents($sandbox . '/jsConfig.json', json_encode([
    'priority' => ['aaSvgStore.js', 'querie.js'],
    'exclude' => [],
    'functions' => [
      'defer' => ['floatingScroll' => ['local']],
      'async' => new stdClass(),
    ],
  ], JSON_PRETTY_PRINT));
  $usageLocalOnly = JsRegistryService::detectUsage($sandbox);
  $r->assert(($usageLocalOnly['components']['floatingScroll']['activeGlobal'] ?? true) === false, 'floatingScroll(["local"]) no debe marcar activeGlobal=true');
  $r->assert(($usageLocalOnly['components']['floatingScroll']['used'] ?? true) === false, 'floatingScroll(["local"]) sin cajas .floating-scroll ni dependientes debe reportarse sin uso');
});

$runner->test('Detección de uiInput(), data-sticky="true" y dependencia transitiva floatingScroll', function (ModularSuiteRunner $r): void {
  $sandbox = $r->sandboxPath() . '/ui_inputs';
  @mkdir($sandbox . '/App/Views/Panel', 0755, true);
  file_put_contents($sandbox . '/App/Views/Panel/edit.php', <<<'PHP'
<aside data-sticky="true"></aside>
<form>
  <?= uiInput('cropImage', ['name' => 'avatar']) ?>
  <?= uiInput('datePicker', ['name' => 'fecha']) ?>
  <?= uiInput('textLimiter', ['name' => 'bio']) ?>
</form>
PHP
  );

  $usage = JsRegistryService::detectUsage($sandbox);
  foreach (['sidebar', 'cropImage', 'datePicker', 'textLimiter'] as $expected) {
    $r->assert(!empty($usage['components'][$expected]['used']), "Debe detectarse {$expected}");
    $r->assertSame('local_detected', $usage['components'][$expected]['usageKind'] ?? '', "{$expected} debe ser local_detected");
  }

  $fs = $usage['components']['floatingScroll'] ?? [];
  $r->assert(!empty($fs['used']), 'floatingScroll debe detectarse como dependencia transitiva');
  $r->assertSame('dependency', $fs['usageKind'] ?? '', 'floatingScroll debe tener usageKind=dependency');
  $r->assert(in_array('cropImage', $fs['requiredBy'] ?? [], true), 'requiredBy debe incluir cropImage');
  $r->assert(in_array('datePicker', $fs['requiredBy'] ?? [], true), 'requiredBy debe incluir datePicker');
  $r->assert(in_array('textLimiter', $fs['requiredBy'] ?? [], true), 'requiredBy debe incluir textLimiter');
  $r->assert(in_array('floatingScroll', $usage['recommendedActive'], true), 'recommendedActive debe incluir floatingScroll por dependencia');
});

$runner->test('Test D: saveConfig() preserva booleanos false, números y objetos JSON sin corrupción', function (ModularSuiteRunner $r): void {
  $sandbox = $r->sandboxPath() . '/save_types';
  @mkdir($sandbox . '/App/Config', 0755, true);

  $res = JsRegistryService::saveConfig([
    'priority' => ['aaSvgStore.js', 'querie.js'],
    'exclude' => [],
    'defer' => [
      'floatingScroll' => [8, 'color2', 'no-phone', ['autoHide' => true]],
      'protectedMenuImage' => [false],
      'initDarkMode' => [['storageKey' => 'miapp-theme', 'autoDetect' => true]],
    ],
    'async' => [],
    'libraries' => [],
  ], $sandbox);

  $r->assert(!empty($res['success']), 'saveConfig debe retornar success=true');
  $decoded = json_decode((string)file_get_contents($sandbox . '/jsConfig.json'), true);
  $r->assert(is_array($decoded), 'jsConfig.json debe ser JSON válido');

  $fsArgs = $decoded['functions']['defer']['floatingScroll'] ?? null;
  $r->assertSame(8, $fsArgs[0] ?? null, 'Primer arg de floatingScroll debe preservar entero 8');
  $r->assertSame('color2', $fsArgs[1] ?? null, 'Segundo arg debe preservar string');
  $r->assertSame('no-phone', $fsArgs[2] ?? null, 'Tercer arg debe preservar string');
  $r->assertSame(['autoHide' => true], $fsArgs[3] ?? null, 'Cuarto arg debe preservar objeto {"autoHide":true}');

  $pmArgs = $decoded['functions']['defer']['protectedMenuImage'] ?? null;
  $r->assertSame([false], $pmArgs, 'protectedMenuImage debe preservar booleano false');

  $dmArgs = $decoded['functions']['defer']['initDarkMode'] ?? null;
  $r->assertSame([['storageKey' => 'miapp-theme', 'autoDetect' => true]], $dmArgs, 'initDarkMode debe preservar objeto de configuración');
});

exit($runner->finish() ? 0 : 1);
