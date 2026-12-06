<?php

require_once dirname(__DIR__) . '/bootstrap.php';

use Base\Module\EventModule;
use Base\Module\MailServiceModule;
use Base\Module\PhpCliResolver;
use Base\Module\ResponseModule;
use Base\Module\Security\ConfigVault;
use Base\Studio\Services\ConfigBackupService;
use Base\Studio\Services\ConfigCompilerService;
use Base\Studio\Services\ConfigSchema;
use Base\Studio\Services\EnvConfigService;
use Base\Studio\Services\JsRegistryService;
use Base\Studio\Services\WorkflowReadinessService;
use Core\Container;
use Core\Request;
use Core\Route;

$runner = new ModularSuiteRunner('Unit/CoreAndServicesTest');

$runner->test('Core\\Request - Path, override _method, cabeceras, Bearer y JSON', function (ModularSuiteRunner $r): void {
  $req = new Request(
    ['page' => '2'],
    ['_method' => 'PATCH', 'title' => 'Hola'],
    [
      'REQUEST_METHOD'     => 'POST',
      'REQUEST_URI'        => '/api/posts?page=2',
      'HTTP_AUTHORIZATION' => 'Bearer tok_abc_123',
      'HTTP_ACCEPT'        => 'application/json',
      'CONTENT_TYPE'       => 'application/json',
    ],
    [],
    [],
    '{"title":"JsonTitle","count":5}'
  );

  $r->assertSame('PATCH', $req->method(), 'method() debe aplicar override _method');
  $r->assertSame('/api/posts', $req->path(), 'path() debe normalizar la ruta sin query string');
  $r->assertSame('2', $req->query('page'), 'query() debe leer parámetros GET');
  $r->assertSame('tok_abc_123', $req->bearerToken(), 'bearerToken() debe extraer token Bearer');
  $r->assert($req->wantsJson() === true, 'wantsJson() debe detectar Accept application/json');
  $r->assertSame('JsonTitle', $req->json('title'), 'json() debe decodificar el cuerpo crudo');
  $r->assertSame('application/json', $req->header('accept'), 'header() debe ser insensible a mayúsculas');
});

$runner->test('Core\\Container - Bindings, singleton, autowiring y detección circular', function (ModularSuiteRunner $r): void {
  $container = new Container();

  if (!class_exists('TestContainerDepA')) {
    eval('
      class TestContainerDepA { public string $tag = "depA"; }
      class TestContainerService {
        public TestContainerDepA $dep;
        public function __construct(TestContainerDepA $dep) { $this->dep = $dep; }
      }
      class TestCircularA { public function __construct(TestCircularB $b) {} }
      class TestCircularB { public function __construct(TestCircularA $a) {} }
    ');
  }

  $container->singleton('TestContainerDepA');
  $svc1 = $container->make('TestContainerService');
  $svc2 = $container->make('TestContainerService');

  $r->assert($svc1->dep === $svc2->dep, 'singleton debe compartir la misma instancia');

  $circularDetected = false;
  try {
    $container->make('TestCircularA');
  } catch (\RuntimeException $e) {
    $circularDetected = str_contains($e->getMessage(), 'circular');
  }
  $r->assert($circularDetected, 'Container debe detectar dependencias circulares');
});

$runner->test('Core\\Route - Índice O(1), rutas nombradas, apiResource y caché serializable', function (ModularSuiteRunner $r): void {
  Route::reset();
  Route::get('/ping', 'PingController@index')->name('ping');
  Route::apiResource('articles', 'ArticleController');
  Route::withoutCsrf()->post('/webhook', 'WebhookController@handle');

  $routes = Route::getRoutes();
  $r->assert(count($routes) === 8, 'apiResource debe registrar 6 rutas + ping + webhook');
  $r->assertSame('/articles/99', Route::route('articles.show', ['id' => 99]), 'apiResource debe nombrar artículos.show');

  $exported = Route::exportSerializableRoutes();
  $r->assert(is_array($exported) && count($exported) === 8, 'exportSerializableRoutes debe exportar rutas sin Closures');

  Route::reset();
  Route::loadFromCache($exported);
  $r->assert(Route::hasNamedRoute('ping'), 'loadFromCache debe reconstruir rutas nombradas');
  $r->assertSame('/ping', Route::route('ping'), 'loadFromCache debe reconstruir índice O(1)');
  Route::reset();
});

$runner->test('MailServiceModule - Drivers array y log aislados sin conexión SMTP', function (ModularSuiteRunner $r): void {
  MailServiceModule::clearSentMessages();
  $mail = (new MailServiceModule('noreply@frame.test', 'Frame'))
    ->setDriver('array')
    ->setReplyTo('soporte@frame.test');

  $r->assert($mail->testConnection() === true, 'testConnection() en driver array debe retornar true sin socket SMTP');
  $sent = $mail->sendEmail('dest@frame.test', 'Bienvenida', '<h1>Hola</h1>');
  $r->assert($sent === true, 'sendEmail() en driver array debe retornar true');

  $inbox = MailServiceModule::getSentMessages();
  $r->assert(count($inbox) === 1 && ($inbox[0]['subject'] ?? '') === 'Bienvenida', 'getSentMessages() debe capturar el correo');
  MailServiceModule::clearSentMessages();

  // Driver log ejecutado en subproceso con ROOT_PATH aislado en temp dir
  $sandbox = str_replace('\\', '/', sys_get_temp_dir() . '/frame_mail_log_' . uniqid());
  @mkdir($sandbox . '/Logs', 0755, true);
  $tmpScript = tempnam(sys_get_temp_dir(), 'frame_mail_') . '.php';
  $sandboxLit = var_export($sandbox, true);
  $rootLit = var_export(ROOT_PATH, true);
  file_put_contents($tmpScript, <<<PHP
<?php
define('ROOT_PATH', {$sandboxLit});
\$_ENV['APP_ENV'] = 'testing';
\$_SERVER['APP_ENV'] = 'testing';
require_once {$rootLit} . '/vendor/autoload.php';
require_once {$rootLit} . '/config.php';
\$m = (new \\Base\\Module\\MailServiceModule('noreply@frame.test', 'Frame'))->setDriver('log');
\$ok = \$m->sendEmail('log@frame.test', 'Asunto Log', '<p>Cuerpo</p>');
echo \$ok ? 'OK' : 'FAIL';
PHP);

  try {
    $out = [];
    $code = 1;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpScript) . ' 2>&1', $out, $code);
    $r->assert($code === 0 && trim(implode('', $out)) === 'OK', 'MailServiceModule driver log debe registrar correo sin SMTP');
    $logFiles = glob($sandbox . '/Logs/mail/*.json') ?: [];
    $r->assert(count($logFiles) >= 1, 'Driver log debe escribir un archivo JSON en Logs/mail/');
  } finally {
    @unlink($tmpScript);
    frameSuiteRmDir($sandbox);
  }
});

$runner->test('EventModule - Prioridad, once(), off() y eventos de ciclo de vida', function (ModularSuiteRunner $r): void {
  EventModule::clear();
  $order = [];

  EventModule::on('order.created', static function (array $d) use (&$order): void {
    $order[] = 'low:' . ($d['id'] ?? '');
  }, 5);

  EventModule::on('order.created', static function (array $d) use (&$order): void {
    $order[] = 'high:' . ($d['id'] ?? '');
  }, 20);

  EventModule::once('order.created', static function () use (&$order): void {
    $order[] = 'once';
  }, 10);

  EventModule::trigger('order.created', ['id' => 7]);
  EventModule::trigger('order.created', ['id' => 8]);

  $r->assertSame(['high:7', 'once', 'low:7', 'high:8', 'low:8'], $order, 'Los listeners deben ejecutarse por prioridad y once() una sola vez');
  $r->assert(EventModule::hasListeners('order.created'), 'hasListeners debe detectar listeners activos');
  EventModule::clear('order.created');
  $r->assert(!EventModule::has('order.created'), 'clear(event) debe limpiar el evento');
});

$runner->test('PhpCliResolver - Resolución de PHP CLI en Apache/Wamp64, XAMPP, FPM, override y fallback', function (ModularSuiteRunner $r): void {
  $norm = static fn(string $p): string => strtolower(str_replace('\\', '/', $p));
  $makeVfs = static function (array $files, array $symlinks = []): array {
    $norm = static fn(string $p): string => strtolower(str_replace('\\', '/', $p));
    $fileSet = array_flip(array_map($norm, $files));
    $linkMap = [];
    foreach ($symlinks as $src => $dst) {
      $linkMap[$norm($src)] = $dst;
    }
    return [
      'is_file' => static fn(string $p): bool => isset($fileSet[$norm($p)]),
      'is_executable' => static fn(string $p): bool => isset($fileSet[$norm($p)]),
      'realpath' => static fn(string $p): string|false => $linkMap[$norm($p)] ?? (isset($fileSet[$norm($p)]) ? $p : false),
      'glob' => static fn(string $pattern): array => [],
    ];
  };

  // 1. Validación estricta de nombres de ejecutables CLI vs servidores web
  $r->assert(PhpCliResolver::isCliBinaryPath('C:\wamp64\bin\php\php8.4.15\php.exe', true), 'php.exe debe aceptarse en Windows');
  $r->assert(!PhpCliResolver::isCliBinaryPath('C:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe', true), 'httpd.exe debe rechazarse en Windows');
  $r->assert(!PhpCliResolver::isCliBinaryPath('C:\wamp64\bin\php\php8.4.15\php-cgi.exe', true), 'php-cgi.exe debe rechazarse en Windows');
  $r->assert(!PhpCliResolver::isCliBinaryPath('C:\wamp64\bin\php\php8.4.15\php-win.exe', true), 'php-win.exe debe rechazarse en Windows');

  $r->assert(PhpCliResolver::isCliBinaryPath('/usr/bin/php', false), 'php debe aceptarse en Unix');
  $r->assert(PhpCliResolver::isCliBinaryPath('/usr/bin/php8.4', false), 'php8.4 debe aceptarse en Unix');
  $r->assert(PhpCliResolver::isCliBinaryPath('/usr/bin/php-cli', false), 'php-cli debe aceptarse en Unix');
  $r->assert(!PhpCliResolver::isCliBinaryPath('/usr/sbin/apache2', false), 'apache2 debe rechazarse en Unix');
  $r->assert(!PhpCliResolver::isCliBinaryPath('/usr/sbin/php-fpm8.4', false), 'php-fpm8.4 debe rechazarse en Unix');
  $r->assert(!PhpCliResolver::isCliBinaryPath('/usr/local/lsws/fcgi-bin/lsphp', false), 'lsphp debe rechazarse en Unix');

  // 2. Wamp64 Apache: PHP_BINARY = httpd.exe -> realpath(php.ini) -> php.exe
  $vfsWampIni = $makeVfs(
    [
      'C:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe',
      'C:\wamp64\bin\apache\apache2.4.65\bin\php.ini',
      'C:\wamp64\bin\php\php8.4.15\phpForApache.ini',
      'C:\wamp64\bin\php\php8.4.15\php.exe',
    ],
    [
      'C:\wamp64\bin\apache\apache2.4.65\bin\php.ini' => 'C:\wamp64\bin\php\php8.4.15\phpForApache.ini',
    ]
  );
  $resWampIni = PhpCliResolver::detect(null, $vfsWampIni + [
    'is_windows'      => true,
    'php_binary'      => 'C:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe',
    'php_version'     => '8.4.15',
    'php_bindir'      => 'C:\php',
    'ini_loaded_file' => 'C:\wamp64\bin\apache\apache2.4.65\bin\php.ini',
    'extension_dir'   => '',
    'path_env'        => '',
  ]);
  $r->assertSame('C:\wamp64\bin\php\php8.4.15\php.exe', $resWampIni['binary'], 'Wamp64 debe resolver php.exe vía symlink de php.ini');
  $r->assertSame('php_ini', $resWampIni['source'], 'Origen esperado para Wamp64 php.ini');

  // 3. Wamp64 Apache sin symlink en php.ini -> extension_dir
  $vfsWampExt = $makeVfs([
    'C:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe',
    'C:\wamp64\bin\apache\apache2.4.65\bin\php.ini',
    'C:\wamp64\bin\php\php8.4.15\php.exe',
  ]);
  $resWampExt = PhpCliResolver::detect(null, $vfsWampExt + [
    'is_windows'      => true,
    'php_binary'      => 'C:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe',
    'php_version'     => '8.4.15',
    'php_bindir'      => 'C:\php',
    'ini_loaded_file' => 'C:\wamp64\bin\apache\apache2.4.65\bin\php.ini',
    'extension_dir'   => 'c:/wamp64/bin/php/php8.4.15/ext/',
    'path_env'        => '',
  ]);
  $r->assertSame('c:\wamp64\bin\php\php8.4.15\php.exe', $resWampExt['binary'], 'Wamp64 sin symlink debe resolver php.exe vía extension_dir');
  $r->assertSame('extension_dir', $resWampExt['source'], 'Origen esperado para extension_dir');

  // 4. Wamp64 Apache sin php.ini ni extension_dir -> ancestros desde httpd.exe
  $vfsWampAnc = $makeVfs([
    'D:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe',
    'D:\wamp64\bin\php\php8.4.15\php.exe',
  ]);
  $resWampAnc = PhpCliResolver::detect(null, $vfsWampAnc + [
    'is_windows'      => true,
    'php_binary'      => 'D:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe',
    'php_version'     => '8.4.15',
    'php_bindir'      => 'C:\php',
    'ini_loaded_file' => false,
    'extension_dir'   => '',
    'path_env'        => '',
  ]);
  $r->assertSame('D:\wamp64\bin\php\php8.4.15\php.exe', $resWampAnc['binary'], 'Wamp64 debe resolver php.exe por ancestros de httpd.exe');
  $r->assertSame('windows_stack_ancestor', $resWampAnc['source'], 'Origen esperado para ancestros Windows');

  // 5. XAMPP (C:\xampp\apache\bin\httpd.exe -> C:\xampp\php\php.exe)
  $vfsXampp = $makeVfs([
    'C:\xampp\apache\bin\httpd.exe',
    'C:\xampp\php\php.exe',
  ]);
  $resXampp = PhpCliResolver::detect(null, $vfsXampp + [
    'is_windows'      => true,
    'php_binary'      => 'C:\xampp\apache\bin\httpd.exe',
    'php_version'     => '8.3.12',
    'php_bindir'      => 'C:\php',
    'ini_loaded_file' => false,
    'extension_dir'   => '',
    'path_env'        => '',
  ]);
  $r->assertSame('C:\xampp\php\php.exe', $resXampp['binary'], 'XAMPP debe resolver C:\\xampp\\php\\php.exe desde httpd.exe');

  // 6. Linux fpm-fcgi (/usr/sbin/php-fpm8.4 -> /usr/bin/php8.4)
  $vfsFpm = $makeVfs([
    '/usr/sbin/php-fpm8.4',
    '/usr/bin/php8.4',
  ]);
  $resFpm = PhpCliResolver::detect(null, $vfsFpm + [
    'is_windows'      => false,
    'php_binary'      => '/usr/sbin/php-fpm8.4',
    'php_version'     => '8.4.15',
    'php_bindir'      => '/usr/bin',
    'ini_loaded_file' => '/etc/php/8.4/fpm/php.ini',
    'extension_dir'   => '',
    'path_env'        => '',
  ]);
  $r->assertSame('/usr/bin/php8.4', $resFpm['binary'], 'Linux php-fpm8.4 debe resolver /usr/bin/php8.4 en hermano ../bin');
  $r->assertSame('php_binary_sibling', $resFpm['source'], 'Origen esperado para sibling ../bin');

  // 7. Override explícito con PHP_CLI_BINARY y FRAME_PHP_BINARY (rechaza httpd.exe)
  $vfsOverride = $makeVfs([
    'D:\custom\php84\php.exe',
    'C:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe',
  ]);
  $resOverride = PhpCliResolver::detect(null, $vfsOverride + [
    'is_windows' => true,
    'php_binary' => 'C:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe',
    'env'        => [
      'FRAME_PHP_BINARY' => 'C:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe',
      'PHP_CLI_BINARY'   => 'D:\custom\php84\php.exe',
    ],
  ]);
  $r->assertSame('D:\custom\php84\php.exe', $resOverride['binary'], 'PHP_CLI_BINARY debe prevalecer cuando es válido y rechazar httpd.exe');
  $r->assertSame('env_override', $resOverride['source'], 'Origen esperado para override');

  // 8. Fallback cuando no existe ningún binario válido (nunca retorna httpd.exe)
  $vfsEmpty = $makeVfs(['C:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe']);
  $resFallback = PhpCliResolver::detect(null, $vfsEmpty + [
    'is_windows'      => true,
    'php_binary'      => 'C:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe',
    'php_version'     => '8.4.15',
    'php_bindir'      => 'C:\php',
    'ini_loaded_file' => false,
    'extension_dir'   => '',
    'path_env'        => 'C:\wamp64\bin\apache\apache2.4.65\bin',
  ]);
  $r->assertSame('php', $resFallback['binary'], 'Fallback debe retornar "php" y nunca httpd.exe');
  $r->assert($resFallback['found'] === false, 'Fallback debe marcar found=false');

  // 9. Entorno real actual
  $realBinary = PhpCliResolver::resolve(ROOT_PATH);
  $r->assert(is_file($realBinary), 'PhpCliResolver::resolve() en el entorno real debe retornar un binario existente');
  $r->assert(PhpCliResolver::isCliBinaryPath($realBinary), 'El binario resuelto en el entorno real debe cumplir isCliBinaryPath()');
  unset($norm);
});

$runner->test('WorkflowReadinessService + ConfigBackupService - FORCE_DOMAIN en producción, retención 30 días y rollback', function (ModularSuiteRunner $r): void {
  $sandbox = str_replace('\\', '/', sys_get_temp_dir() . '/frame_cfg_backup_' . bin2hex(random_bytes(5)));
  @mkdir($sandbox . '/App/Config', 0755, true);
  @mkdir($sandbox . '/App/Safety', 0755, true);
  @mkdir($sandbox . '/App/Public/Css', 0755, true);
  @mkdir($sandbox . '/App/Public/Min/Css', 0755, true);
  @mkdir($sandbox . '/App/Public/Min/Js', 0755, true);
  @mkdir($sandbox . '/Cache', 0755, true);

  try {
    // 1. .env local con FORCE_DOMAIN= vacío y perfil producción con www.clikhub.app -> Etapa 1 debe quedar 'ready'
    $seed = bin2hex(random_bytes(16));
    $token = bin2hex(random_bytes(16));
    file_put_contents($sandbox . '/.env', implode("\n", [
      'APP_ENV=development',
      'APP_NAME="TestSite"',
      'APP_URL=',
      'FORCE_DOMAIN=',
      'ALLOWED_HOSTS=',
      'SEED=' . $seed,
      'DEPLOY_URL=https://clikhub.app/deploy.php',
      'DEPLOY_TOKEN=' . $token,
    ]) . "\n");
    file_put_contents($sandbox . '/composer.json', json_encode(['name' => 'demo/clikhub-test']));

    $saveProd1 = EnvConfigService::saveProfile('production', [
      'APP_NAME'     => 'Clikhub',
      'FORCE_DOMAIN' => 'www.clikhub.app',
      'SEED'         => $seed,
      'DEPLOY_TOKEN' => $token,
      'DB_PASSWORD'  => 'ClaveSecreta_V1!',
    ], $sandbox);
    $r->assert(!empty($saveProd1['success']), 'saveProfile production debe guardar borrador');

    $compile1 = ConfigCompilerService::compile($sandbox);
    $r->assert(!empty($compile1['success']), 'ConfigCompilerService::compile debe compilar v1');

    $wfStatus = WorkflowReadinessService::getStatus($sandbox);
    $stage1 = $wfStatus['stages'][0] ?? [];
    $r->assertSame('ready', $stage1['status'] ?? '', 'Etapa 1 debe marcar Listo cuando FORCE_DOMAIN está en el perfil de producción aunque esté vacío en .env');

    // 2. Crear backup v1, comprobar cifrado AEAD (no secreto en texto plano) y deduplicación por hash
    $t0 = 1700000000;
    $b1 = ConfigBackupService::createBackup($sandbox, [
      'source'      => 'local_pre_deploy',
      'next_values' => ['FORCE_DOMAIN' => 'v2.clikhub.app', 'DB_PASSWORD' => 'ClaveSecreta_V2!'],
      'now'         => $t0,
    ]);
    $r->assert(!empty($b1['success']) && !empty($b1['created']), 'createBackup debe crear snapshot v1');
    $b1Id = (string)$b1['backup']['id'];
    $r->assert(in_array('FORCE_DOMAIN', $b1['backup']['changed_keys'], true), 'changed_keys debe listar FORCE_DOMAIN');
    $r->assert(is_file($sandbox . '/backups/.gitignore'), 'Debe crearse backups/.gitignore para nunca subir backups a Git');

    $manifestRaw = (string)file_get_contents($sandbox . '/backups/config/' . $b1Id . '/manifest.json');
    $r->assert(!str_contains($manifestRaw, 'ClaveSecreta_V1!'), 'manifest.json jamás debe almacenar secretos en texto plano');

    $bDup = ConfigBackupService::createBackup($sandbox, ['source' => 'local_pre_deploy', 'now' => $t0 + 60]);
    $r->assert(!empty($bDup['success']) && !empty($bDup['skipped']), 'Backup idéntico debe deduplicarse sin crear copia repetida');

    // 3. Modificar perfil a v2 y compilar
    EnvConfigService::saveProfile('production', [
      'APP_NAME'     => 'Clikhub V2',
      'FORCE_DOMAIN' => 'v2.clikhub.app',
      'SEED'         => $seed,
      'DEPLOY_TOKEN' => $token,
      'DB_PASSWORD'  => 'ClaveSecreta_V2!',
    ], $sandbox);
    ConfigCompilerService::compile($sandbox);

    // Crear backup v2 con fecha posterior
    $b2 = ConfigBackupService::createBackup($sandbox, ['source' => 'local_pre_deploy', 'now' => $t0 + 3600]);
    $r->assert(!empty($b2['created']), 'Backup v2 debe crearse al haber cambios');
    $b2Id = (string)$b2['backup']['id'];

    // 4. Retención de 30 días: a los 10 días ambos siguen vigentes; a los 31 días desde b1, b1 expira si b2 es más nuevo
    $listDay10 = ConfigBackupService::listBackups($sandbox, $t0 + (10 * 86400));
    $r->assert(count($listDay10['backups']) === 2, 'A los 10 días deben conservarse ambos backups');
    $r->assert((int)$listDay10['backups'][0]['days_left'] >= 20, 'days_left debe reflejar vigencia restante de 30 días');

    $listDay31 = ConfigBackupService::listBackups($sandbox, $t0 + (31 * 86400));
    $r->assert(count($listDay31['backups']) === 0, 'Pasados 31 días desde ambos backups, la purga automática debe eliminarlos');

    // Recrear b1 en tiempo actual para probar rollback y bloqueo de path traversal
    $bReal = ConfigBackupService::createBackup($sandbox, ['source' => 'local_pre_deploy']);
    $bRealId = (string)$bReal['backup']['id'];
    $loadedBad = ConfigBackupService::loadBackupValues('../../.env', $sandbox);
    $r->assert(empty($loadedBad['success']), 'Debe rechazar backupId con path traversal');

    // Cambiar estado actual a v3
    EnvConfigService::saveProfile('production', [
      'APP_NAME'     => 'Clikhub V3',
      'FORCE_DOMAIN' => 'v3.clikhub.app',
      'SEED'         => $seed,
      'DEPLOY_TOKEN' => $token,
      'DB_PASSWORD'  => 'ClaveSecreta_V3!',
    ], $sandbox);
    ConfigCompilerService::compile($sandbox);

    // Rollback local al backup bRealId (que tenía v2)
    $rb = ConfigBackupService::restoreBackup($bRealId, false, $sandbox);
    $r->assert(!empty($rb['success']), 'restoreBackup debe restaurar el perfil y recompilar el Vault');
    $restoredProfile = EnvConfigService::readProfile('production', $sandbox);
    $r->assertSame('v2.clikhub.app', $restoredProfile['FORCE_DOMAIN'], 'FORCE_DOMAIN debe volver al valor del backup restaurado');
    $r->assertSame('ClaveSecreta_V2!', $restoredProfile['DB_PASSWORD'], 'DB_PASSWORD debe descifrarse y restaurarse del backup');

    // Rotación de master key debe invalidar compatibilidad del backup cifrado con la clave anterior
    ConfigCompilerService::compile($sandbox, null, true);
    $incompatible = ConfigBackupService::loadBackupValues($bRealId, $sandbox);
    $r->assert(empty($incompatible['success']) && str_contains((string)$incompatible['message'], 'rotada'), 'Backup cifrado con otra clave maestra debe reportar incompatibilidad');

    // Eliminación manual de backup
    $delRes = ConfigBackupService::deleteBackup($bRealId, $sandbox);
    $r->assert(!empty($delRes['success']), 'deleteBackup debe eliminar el backup seleccionado');
    $r->assert($b2Id !== '' && !is_dir($sandbox . '/backups/config/' . $bRealId), 'La carpeta del backup eliminado no debe existir');
  } finally {
    frameSuiteRmDir($sandbox);
  }
});

$runner->test('Scaffolding proyectos nuevos - InitAppStructure, ConfigSchema Mail, JsRegistry, Workflow y FrameCli', function (ModularSuiteRunner $r): void {
  if (!class_exists('InitAppStructure', false)) {
    require_once ROOT_PATH . '/Base/ScriptComposer/InitAppStructure.php';
  }
  if (!class_exists('FrameCli', false)) {
    require_once ROOT_PATH . '/Base/ScriptComposer/FrameCli.php';
  }

  $sandbox = str_replace('\\', '/', sys_get_temp_dir() . '/frame_new_proj_sync_' . bin2hex(random_bytes(5)));
  @mkdir($sandbox, 0755, true);

  try {
    file_put_contents($sandbox . '/composer.json', json_encode([
      'name'    => 'demo/proyecto-nuevo',
      'scripts' => [],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    $init = new \InitAppStructure($sandbox);
    ob_start();
    $ok = $init->create();
    ob_end_clean();
    $r->assert($ok === true, 'InitAppStructure::create() debe completar en proyecto derivado limpio');

    // 1. Directorios nuevos y tests/bootstrap.php
    foreach ([
      'App/Console',
      'App/Database/Migrations',
      'App/Database/Seeders',
      'App/Requests',
      'tests/Unit',
      'tests/Feature',
    ] as $relDir) {
      $r->assert(is_dir($sandbox . '/' . $relDir), "Debe crearse {$relDir}");
    }
    $r->assert(is_file($sandbox . '/tests/bootstrap.php'), 'Debe crearse tests/bootstrap.php');

    // 2. jsConfig.json incluye http.js, confirmDialog.js y notification.js en priority
    $jsCfg = json_decode((string)file_get_contents($sandbox . '/jsConfig.json'), true);
    $r->assert(in_array('http.js', $jsCfg['priority'] ?? [], true), 'jsConfig.json nuevo debe incluir http.js en priority');
    $r->assert(in_array('confirmDialog.js', $jsCfg['priority'] ?? [], true), 'jsConfig.json nuevo debe incluir confirmDialog.js en priority');
    $r->assert(in_array('notification.js', $jsCfg['priority'] ?? [], true), 'jsConfig.json nuevo debe incluir notification.js en priority');

    // Migración de jsConfig.json existente respetando exclude
    file_put_contents($sandbox . '/jsConfig.json', json_encode([
      'priority'  => ['aaSvgStore.js', 'querie.js', 'lang.js'],
      'exclude'   => ['confirmDialog.js'],
      'functions' => ['defer' => new \stdClass(), 'async' => new \stdClass()],
    ], JSON_PRETTY_PRINT));
    ob_start();
    (new \InitAppStructure($sandbox))->create();
    ob_end_clean();
    $jsCfgMigrated = json_decode((string)file_get_contents($sandbox . '/jsConfig.json'), true);
    $r->assert(in_array('http.js', $jsCfgMigrated['priority'] ?? [], true), 'Migración debe añadir http.js si no está excluido');
    $r->assert(in_array('notification.js', $jsCfgMigrated['priority'] ?? [], true), 'Migración debe añadir notification.js si no está excluido');
    $r->assert(!in_array('confirmDialog.js', $jsCfgMigrated['priority'] ?? [], true), 'Migración debe respetar exclude para confirmDialog.js');

    // 3. .htaccess nuevo y migrado bloquea backups y App/{Database,Console,Requests}
    $htaccessNew = (string)file_get_contents($sandbox . '/.htaccess');
    $r->assert(
      str_contains($htaccessNew, '|backups|') && str_contains($htaccessNew, 'Database|Console|Requests'),
      '.htaccess nuevo debe bloquear backups/ y App/{Database,Console,Requests}'
    );

    file_put_contents($sandbox . '/.htaccess', "DirectoryIndex index.php\n\nRewriteEngine On\n\nRewriteRule ^(Cache|Logs|Database|\\.git|vendor|Bootstrap|Base|Core|Resources|App/(Config|Controllers|Models|Views|Middleware|Providers|Segment|Lang|Route|Safety|errorViews))(/|\$) - [F,L,NC]\n");
    ob_start();
    (new \InitAppStructure($sandbox))->create();
    ob_end_clean();
    $htaccessMigrated = (string)file_get_contents($sandbox . '/.htaccess');
    $r->assert(
      str_contains($htaccessMigrated, '|backups|') && str_contains($htaccessMigrated, 'Database|Console|Requests'),
      'InitAppStructure debe migrar regla interna de .htaccess hacia la versión endurecida'
    );

    // 4. composer.json sincronizado con todos los scripts nuevos
    $compData = json_decode((string)file_get_contents($sandbox . '/composer.json'), true);
    foreach ([
      'config:build', 'security:audit', 'serve', 'watch', 'routes:list',
      'cache:clear', 'test', 'migrate', 'migrate:rollback', 'migrate:status',
      'db:seed', 'queue:work', 'schedule:run', 'make:migration', 'make:seeder',
    ] as $scriptKey) {
      $r->assert(isset($compData['scripts'][$scriptKey]), "composer.json debe incluir el script '{$scriptKey}'");
    }

    // 5. .env y .env.example con variables de correo nuevas + ConfigSchema/Vault
    $envRaw = (string)file_get_contents($sandbox . '/.env');
    $envExRaw = (string)file_get_contents($sandbox . '/.env.example');
    foreach (['MAIL_DRIVER', 'SMTP_ENCRYPTION', 'SMTP_TIMEOUT', 'SMTP_FROM', 'SMTP_FROM_NAME'] as $mailVar) {
      $r->assert(str_contains($envRaw, $mailVar), ".env debe incluir {$mailVar}");
      $r->assert(str_contains($envExRaw, $mailVar), ".env.example debe incluir {$mailVar}");
    }

    $valMail = ConfigSchema::validate([
      'MAIL_DRIVER'     => 'log',
      'SMTP_ENCRYPTION' => '',
      'SMTP_TIMEOUT'    => '25',
      'SMTP_FROM'       => 'noreply@demo.test',
      'SMTP_FROM_NAME'  => 'DemoApp',
    ], 'production');
    $r->assert(empty($valMail['errors']), 'ConfigSchema debe validar campos de correo sin errores');
    $r->assertSame('auto', $valMail['values']['SMTP_ENCRYPTION'] ?? '', 'SMTP_ENCRYPTION vacío debe normalizarse a auto');

    $compileRes = ConfigCompilerService::compile($sandbox, [
      'MAIL_DRIVER'     => 'log',
      'SMTP_ENCRYPTION' => 'tls',
      'SMTP_TIMEOUT'    => 30,
      'SMTP_FROM'       => 'mailer@demo.test',
      'SMTP_FROM_NAME'  => 'Demo Mailer',
    ]);
    $r->assert(!empty($compileRes['success']), 'ConfigCompilerService::compile debe compilar perfil con claves de correo');
    $compiledArr = require $sandbox . '/App/Config/compiled.config.php';
    $r->assertSame('log', $compiledArr['env']['MAIL_DRIVER'] ?? null, 'compiled.config.php debe conservar MAIL_DRIVER');
    $r->assertSame('tls', $compiledArr['env']['SMTP_ENCRYPTION'] ?? null, 'compiled.config.php debe conservar SMTP_ENCRYPTION');
    $r->assertSame(30, $compiledArr['env']['SMTP_TIMEOUT'] ?? null, 'compiled.config.php debe conservar SMTP_TIMEOUT');
    $r->assertSame('mailer@demo.test', $compiledArr['env']['SMTP_FROM'] ?? null, 'compiled.config.php debe conservar SMTP_FROM');
    $r->assertSame('Demo Mailer', $compiledArr['env']['SMTP_FROM_NAME'] ?? null, 'compiled.config.php debe conservar SMTP_FROM_NAME');

    // 6. JsRegistryService::detectUsage() detecta nuevos componentes UI y core
    @mkdir($sandbox . '/App/Views/Demo', 0755, true);
    file_put_contents($sandbox . '/App/Views/Demo/demo.php', <<<'HTML'
<div class="fme-datatable" data-datatable></div>
<div class="fme-combobox" data-combobox></div>
<aside class="fme-drawer" data-drawer></aside>
<div class="fme-command-palette" data-command-palette></div>
<script>confirmDialog({}); httpRequest('/api/test');</script>
HTML
    );
    $usage = JsRegistryService::detectUsage($sandbox);
    foreach (['http', 'confirmDialog', 'dataTable', 'combobox', 'drawer', 'commandPalette'] as $modKey) {
      $r->assert(!empty($usage['components'][$modKey]['used']), "JsRegistryService debe detectar uso de {$modKey}");
    }

    // 7. WorkflowReadinessService detecta cambios en vendor/eber/framework/Resources/Css
    @mkdir($sandbox . '/vendor/eber/framework/Resources/Css', 0755, true);
    @mkdir($sandbox . '/App/Public/Min/Css', 0755, true);
    @mkdir($sandbox . '/App/Public/Min/Js', 0755, true);
    file_put_contents($sandbox . '/App/Public/Min/Css/css.min.css', 'body{}');
    file_put_contents($sandbox . '/App/Public/Min/Js/js.min.js', '');
    file_put_contents($sandbox . '/Cache/assets-manifest.php', "<?php return [];\n");
    $oldTs = time() - 3600;
    @touch($sandbox . '/App/Public/Css/_configTheme.css', $oldTs);
    @touch($sandbox . '/App/Public/Min/Css/css.min.css', $oldTs);
    @touch($sandbox . '/App/Public/Min/Js/js.min.js', $oldTs);
    @touch($sandbox . '/Cache/assets-manifest.php', $oldTs);
    file_put_contents($sandbox . '/vendor/eber/framework/Resources/Css/styles.css', '/* updated */');
    @touch($sandbox . '/vendor/eber/framework/Resources/Css/styles.css', time() + 60);

    $wf = WorkflowReadinessService::getStatus($sandbox);
    $r->assertSame('warning', $wf['stages'][1]['checks'][1]['status'] ?? '', 'WorkflowReadinessService debe marcar min_css como warning cuando cambia vendor/eber/framework/Resources/Css');

    // 8. FrameCli::execute(['frame', 'test', '--path=...']) en proyecto sin pruebas retorna 0 sin correr tests del framework
    $cli = new \FrameCli($sandbox);
    ob_start();
    $testExit = $cli->execute(['frame', 'test', '--path=' . $sandbox]);
    $testOut = (string)ob_get_clean();
    $r->assertSame(0, $testExit, 'frame test en proyecto derivado sin pruebas debe retornar 0');
    $r->assert(str_contains($testOut, 'aún no tiene archivos de prueba'), 'frame test debe mostrar aviso informativo en proyecto sin tests');
    $r->assert(!str_contains($testOut, 'tests/run_tests.php'), 'frame test en proyecto derivado no debe ejecutar la suite interna del framework');

    // 9. FrameCli::loadProjectBootstrap() carga App/Config/config.php en proyecto derivado (vía schedule:run en subproceso aislado)
    file_put_contents($sandbox . '/App/Config/config.php', "<?php\ndefine('PROJECT_CUSTOM_BOOT_MARKER', 'loaded_from_app_config');\nrequire_once " . var_export(ROOT_PATH . '/config.php', true) . ";\n");
    file_put_contents($sandbox . '/App/Console/schedule.php', <<<'PHP'
<?php
if (!defined('PROJECT_CUSTOM_BOOT_MARKER') || PROJECT_CUSTOM_BOOT_MARKER !== 'loaded_from_app_config') {
  throw new \RuntimeException('App/Config/config.php no fue cargado');
}
return static function (\Base\Console\Scheduler $scheduler): void {
  $scheduler->call(static fn() => 'ok', 'boot-check')->everyMinute();
};
PHP
    );
    $proc = proc_open(
      [PHP_BINARY, ROOT_PATH . '/Base/ScriptComposer/FrameCli.php', 'schedule:run', '--path=' . $sandbox],
      [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
      $pipes,
      $sandbox
    );
    $r->assert(is_resource($proc), 'Debe poder ejecutarse FrameCli schedule:run en subproceso');
    if (is_resource($proc)) {
      fclose($pipes[0]);
      $schedOut = (string)stream_get_contents($pipes[1]);
      $schedErr = (string)stream_get_contents($pipes[2]);
      fclose($pipes[1]);
      fclose($pipes[2]);
      $schedCode = proc_close($proc);
      $r->assertSame(0, $schedCode, 'schedule:run debe retornar 0 cargando App/Config/config.php: ' . $schedOut . $schedErr);
      $r->assert(str_contains($schedOut, 'boot-check'), 'schedule:run debe ejecutar la tarea tras cargar App/Config/config.php');
    }
  } finally {
    frameSuiteRmDir($sandbox);
  }
});

$runner->test('Core\\Route ->public(), caché serializable, política HTTP y omisión de sesión anónima', function (ModularSuiteRunner $r): void {
  Route::reset();
  ResponseModule::resetTestingState();
  ResponseModule::setTestingMode(true);

  Route::get('/publico', static fn() => 'ok')->public();
  Route::get('/publico-ttl', static fn() => 'ttl')->public(60);
  Route::get('/publico-csrf', static fn() => 'csrf')->public(csrf: true);
  Route::public()->get('/publico-prefijo', static fn() => 'pre');
  Route::public(maxAge: 120)->group(function (): void {
    Route::get('/grupo-a', static fn() => 'a');
  });
  Route::prefix('/op')->public()->group(function (): void {
    Route::post('/track', static fn() => 'track');
  });
  Route::get('/privado', static fn() => 'priv');

  $routes = Route::getRoutes();
  $byUri = [];
  foreach ($routes as $rt) {
    $byUri[$rt['uri']] = $rt;
  }

  $r->assert(!empty($byUri['/publico']['public']), '->public() debe marcar la ruta como pública');
  $r->assertSame(0, $byUri['/publico']['public_max_age'] ?? -1, '->public() por defecto debe usar max_age 0');
  $r->assert(empty($byUri['/publico']['public_csrf']), '->public() por defecto no debe activar public_csrf');
  $r->assertSame(60, $byUri['/publico-ttl']['public_max_age'] ?? 0, '->public(60) debe guardar max_age=60');
  $r->assert(!empty($byUri['/publico-csrf']['public_csrf']), '->public(csrf: true) debe activar public_csrf');
  $r->assert(!empty($byUri['/publico-prefijo']['public']), 'Route::public()->get(...) debe marcar la ruta');
  $r->assert(!empty($byUri['/grupo-a']['public']) && ($byUri['/grupo-a']['public_max_age'] ?? 0) === 120, 'Route::public(maxAge: 120)->group() debe propagar política');
  $r->assert(!empty($byUri['/op/track']['public']), 'Route::prefix()->public()->group() debe propagar política');
  $r->assert(empty($byUri['/privado']['public']), 'La ruta sin ->public() debe permanecer privada por defecto');

  // Persistencia en exportSerializableRoutes + loadFromCache
  Route::reset();
  Route::get('/cached-pub', 'DummyController@show')->public(maxAge: 90, csrf: true);
  Route::get('/cached-priv', 'DummyController@secret');
  $exported = Route::exportSerializableRoutes();
  $r->assert(is_array($exported) && count($exported) === 2, 'exportSerializableRoutes debe exportar rutas con ->public()');
  Route::reset();
  Route::loadFromCache($exported);
  $reloaded = Route::getRoutes();
  $r->assert(!empty($reloaded[0]['public']) && ($reloaded[0]['public_max_age'] ?? 0) === 90 && !empty($reloaded[0]['public_csrf']), 'loadFromCache debe restaurar flags public, public_max_age y public_csrf');
  $r->assert(empty($reloaded[1]['public']), 'loadFromCache debe mantener privada la ruta sin ->public()');

  // Ejecución en Route::run(): políticas Cache-Control anónima vs autenticada
  Route::reset();
  Route::get('/run-pub', static fn() => 'pub')->public();
  Route::get('/run-pub-ttl', static fn() => 'ttl')->public(60);
  Route::get('/run-priv', static fn() => 'priv');

  $prevMethod = $_SERVER['REQUEST_METHOD'] ?? null;
  $prevUri = $_SERVER['REQUEST_URI'] ?? null;
  try {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/run-pub';
    Route::run();
    $r->assertSame('no-cache, must-revalidate', ResponseModule::getLastCacheControl(), 'Ruta pública anónima debe emitir no-cache, must-revalidate');

    $_SERVER['REQUEST_URI'] = '/run-pub-ttl';
    Route::run();
    $r->assertSame('public, max-age=60', ResponseModule::getLastCacheControl(), 'Ruta pública con maxAge=60 debe emitir public, max-age=60');

    $_SERVER['REQUEST_URI'] = '/run-priv';
    Route::run();
    $r->assertSame('no-store, no-cache, must-revalidate, max-age=0', ResponseModule::getLastCacheControl(), 'Ruta privada debe emitir no-store');

    // Simular usuario autenticado: ->public() debe degradar automáticamente a no-store
    if (session_status() === PHP_SESSION_NONE) {
      @session_start();
    }
    $_SESSION['user'] = ['user_id' => 1, 'username' => 'eber'];
    $_SERVER['REQUEST_URI'] = '/run-pub';
    Route::run();
    $r->assertSame('no-store, no-cache, must-revalidate, max-age=0', ResponseModule::getLastCacheControl(), 'Ruta pública con usuario autenticado debe degradar a no-store');
    unset($_SESSION['user']);
  } finally {
    if ($prevMethod === null) {
      unset($_SERVER['REQUEST_METHOD']);
    } else {
      $_SERVER['REQUEST_METHOD'] = $prevMethod;
    }
    if ($prevUri === null) {
      unset($_SERVER['REQUEST_URI']);
    } else {
      $_SERVER['REQUEST_URI'] = $prevUri;
    }
    ResponseModule::resetTestingState();
    Route::reset();
  }

  // Subprocesos aislados para verificar Control::view(), session_status() y <meta name="csrf-token">
  $sandbox = str_replace('\\', '/', sys_get_temp_dir() . '/frame_pub_view_' . bin2hex(random_bytes(5)));
  @mkdir($sandbox . '/App/Views/Demo', 0755, true);
  @mkdir($sandbox . '/App/Public/Css', 0755, true);
  @mkdir($sandbox . '/App/Public/Min/Css', 0755, true);
  @mkdir($sandbox . '/App/Public/Min/Js', 0755, true);
  @mkdir($sandbox . '/App/Safety', 0755, true);
  @mkdir($sandbox . '/App/Lang/es', 0755, true);
  file_put_contents($sandbox . '/App/Views/Demo/pub.php', '<h1>Vista Publica</h1>');

  $runScenario = static function (string $scenarioCode) use ($sandbox): array {
    $tmpScript = tempnam(sys_get_temp_dir(), 'frame_pub_sub_') . '.php';
    $sandboxLit = var_export($sandbox, true);
    $rootLit = var_export(ROOT_PATH, true);
    file_put_contents($tmpScript, <<<PHP
<?php
define('ROOT_PATH', {$sandboxLit});
define('FRAMEWORK_PATH', {$rootLit} . '/');
\$_ENV['APP_ENV'] = 'testing';
\$_SERVER['APP_ENV'] = 'testing';
require_once {$rootLit} . '/vendor/autoload.php';
require_once {$rootLit} . '/config.php';
\Base\Module\ResponseModule::setTestingMode(true);
{$scenarioCode}
PHP);
    $out = [];
    $code = 1;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpScript) . ' 2>&1', $out, $code);
    @unlink($tmpScript);
    return ['code' => $code, 'output' => trim(implode("\n", $out))];
  };

  try {
    // 1. Ruta pública anónima: sin csrf-token meta, sin sesión PHP activa, con no-cache, must-revalidate
    $resPub = $runScenario(<<<'PHP'
\Core\Route::get('/demo-pub', static function () {
  (new \Base\Control\Control())->view('Demo.pub');
})->public();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/demo-pub';
\Core\Route::run();
$resp = \Base\Module\ResponseModule::getLastResponse();
echo json_encode([
  'has_csrf_meta' => str_contains((string)($resp['body'] ?? ''), 'name="csrf-token"'),
  'session_active' => session_status() === PHP_SESSION_ACTIVE,
  'cache_control' => \Base\Module\ResponseModule::getLastCacheControl(),
]);
PHP);
    $dataPub = json_decode($resPub['output'], true);
    $r->assert($resPub['code'] === 0 && is_array($dataPub), 'Subproceso ruta pública debe ejecutarse correctamente: ' . $resPub['output']);
    $r->assert(($dataPub['has_csrf_meta'] ?? true) === false, 'Ruta ->public() anónima no debe renderizar meta csrf-token');
    $r->assert(($dataPub['session_active'] ?? true) === false, 'Ruta ->public() anónima no debe iniciar sesión PHP');
    $r->assertSame('no-cache, must-revalidate', $dataPub['cache_control'] ?? '', 'Ruta ->public() anónima debe mantener no-cache, must-revalidate');

    // 2. Ruta pública con csrf:true: sí renderiza meta csrf-token y mantiene no-cache, must-revalidate
    $resPubCsrf = $runScenario(<<<'PHP'
\Core\Route::get('/demo-pub-csrf', static function () {
  (new \Base\Control\Control())->view('Demo.pub');
})->public(csrf: true);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/demo-pub-csrf';
\Core\Route::run();
$resp = \Base\Module\ResponseModule::getLastResponse();
echo json_encode([
  'has_csrf_meta' => str_contains((string)($resp['body'] ?? ''), 'name="csrf-token"'),
  'cache_control' => \Base\Module\ResponseModule::getLastCacheControl(),
]);
PHP);
    $dataPubCsrf = json_decode($resPubCsrf['output'], true);
    $r->assert($resPubCsrf['code'] === 0 && is_array($dataPubCsrf), 'Subproceso ruta pública con csrf:true debe ejecutarse correctamente: ' . $resPubCsrf['output']);
    $r->assert(($dataPubCsrf['has_csrf_meta'] ?? false) === true, 'Ruta ->public(csrf: true) sí debe renderizar meta csrf-token');
    $r->assertSame('no-cache, must-revalidate', $dataPubCsrf['cache_control'] ?? '', 'Ruta ->public(csrf: true) debe mantener no-cache, must-revalidate sin no-store');

    // 3. Ruta privada normal: renderiza meta csrf-token y emite no-store
    $resPriv = $runScenario(<<<'PHP'
\Core\Route::get('/demo-priv', static function () {
  (new \Base\Control\Control())->view('Demo.pub');
});
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/demo-priv';
\Core\Route::run();
$resp = \Base\Module\ResponseModule::getLastResponse();
echo json_encode([
  'has_csrf_meta' => str_contains((string)($resp['body'] ?? ''), 'name="csrf-token"'),
  'cache_control' => \Base\Module\ResponseModule::getLastCacheControl(),
]);
PHP);
    $dataPriv = json_decode($resPriv['output'], true);
    $r->assert($resPriv['code'] === 0 && is_array($dataPriv), 'Subproceso ruta privada debe ejecutarse correctamente: ' . $resPriv['output']);
    $r->assert(($dataPriv['has_csrf_meta'] ?? false) === true, 'Ruta privada debe renderizar meta csrf-token');
    $r->assertSame('no-store, no-cache, must-revalidate, max-age=0', $dataPriv['cache_control'] ?? '', 'Ruta privada debe emitir no-store');
  } finally {
    frameSuiteRmDir($sandbox);
  }
});

$runner->test('Core\\ConfigLoader\\LoadViewStyle & LoadStyle - Arrancador JS inline, modulepreload 1:1 y opt-out', function (ModularSuiteRunner $r): void {
  $sandbox = str_replace('\\', '/', sys_get_temp_dir() . '/frame_js_loader_' . bin2hex(random_bytes(5)));
  @mkdir($sandbox . '/App/Public/Min/Js', 0755, true);
  @mkdir($sandbox . '/App/Public/Min/Css', 0755, true);
  @mkdir($sandbox . '/App/Rsc/JsLoad', 0755, true);
  file_put_contents($sandbox . '/jsConfig.json', '{"priority":["querie.js"],"exclude":[],"functions":{"defer":{"animations":[]},"async":{}}}');
  file_put_contents($sandbox . '/App/Public/Min/Js/js.min.js', 'export function animations(){}');
  $jsMtime = (int)@filemtime($sandbox . '/App/Public/Min/Js/js.min.js');
  file_put_contents($sandbox . '/App/Rsc/JsLoad/loader.js', '/* fallback */');

  $runLoadStyle = static function (string $envMode, ?string $jsInlineEnv = null) use ($sandbox): array {
    $tmpScript = tempnam(sys_get_temp_dir(), 'frame_lvs_sub_') . '.php';
    $sandboxLit = var_export($sandbox, true);
    $rootLit = var_export(ROOT_PATH, true);
    $envLit = var_export($envMode, true);
    $jsInlineLine = $jsInlineEnv !== null
      ? '$_ENV["JS_INLINE_LOADER"] = $_SERVER["JS_INLINE_LOADER"] = ' . var_export($jsInlineEnv, true) . ';'
      : '';
    file_put_contents($tmpScript, <<<PHP
<?php
define('ROOT_PATH', {$sandboxLit});
define('FRAMEWORK_PATH', {$rootLit} . '/');
\$_ENV['APP_ENV'] = {$envLit};
\$_SERVER['APP_ENV'] = {$envLit};
{$jsInlineLine}
require_once {$rootLit} . '/vendor/autoload.php';
require_once {$rootLit} . '/config.php';
ob_start();
require {$rootLit} . '/Core/ConfigLoader/LoadStyle.php';
echo ob_get_clean();
PHP);
    $out = [];
    $code = 1;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpScript) . ' 2>&1', $out, $code);
    @unlink($tmpScript);
    return ['code' => $code, 'output' => trim(implode("\n", $out))];
  };

  try {
    // 1. Modo disco con js.min.js: modulepreload e import coinciden exactamente (?v=mtime), sin loader.js
    $resDisk = $runLoadStyle('testing');
    $r->assertSame(0, $resDisk['code'], 'Subproceso disco LoadStyle debe terminar con código 0: ' . $resDisk['output']);
    $preloadMatched = preg_match('/<link rel="modulepreload" href="([^"]*\/App\/Public\/Min\/Js\/js\.min\.js\?v=' . $jsMtime . ')" crossorigin>/', $resDisk['output'], $mPreload);
    $importMatched = preg_match('/import \* as functionModule from "([^"]*\/App\/Public\/Min\/Js\/js\.min\.js\?v=' . $jsMtime . ')";/', $resDisk['output'], $mImport);
    $r->assert($preloadMatched === 1, 'LoadStyle debe emitir modulepreload versionado para js.min.js');
    $r->assert($importMatched === 1, 'LoadStyle debe emitir import versionado en script module inline');
    $r->assertSame($mPreload[1] ?? '', $mImport[1] ?? '', 'URL de modulepreload y de import inline deben coincidir exactamente');
    $r->assert(!str_contains($resDisk['output'], '/App/Rsc/JsLoad/loader.js'), 'LoadStyle no debe emitir loader.js externo cuando inlineJsLoader está activo');

    // 2. Modo producción con Cache/assets-manifest.php
    $resMan = \Core\ConfigLoader\LoadViewStyle::generateAssetsManifest($sandbox);
    $r->assert(!empty($resMan['written']), 'generateAssetsManifest debe escribir Cache/assets-manifest.php en sandbox');
    $resProd = $runLoadStyle('production');
    $r->assertSame(0, $resProd['code'], 'Subproceso producción LoadStyle debe terminar con código 0: ' . $resProd['output']);
    $preloadProd = preg_match('/<link rel="modulepreload" href="([^"]*\/App\/Public\/Min\/Js\/js\.min\.js\?v=' . $jsMtime . ')" crossorigin>/', $resProd['output'], $mPreProd);
    $importProd = preg_match('/import \* as functionModule from "([^"]*\/App\/Public\/Min\/Js\/js\.min\.js\?v=' . $jsMtime . ')";/', $resProd['output'], $mImpProd);
    $r->assert($preloadProd === 1 && $importProd === 1, 'En producción con assets-manifest.php deben emitirse modulepreload e import versionados');
    $r->assertSame($mPreProd[1] ?? '', $mImpProd[1] ?? '', 'En producción las URLs de modulepreload e import deben coincidir exactamente');
    $r->assert(!str_contains($resProd['output'], '/App/Rsc/JsLoad/loader.js'), 'En producción no debe emitirse loader.js externo con JS_INLINE_LOADER activo');

    // 3. Múltiples bundles .js en App/Public/Min/Js/
    @unlink($sandbox . '/Cache/assets-manifest.php');
    file_put_contents($sandbox . '/App/Public/Min/Js/extra.min.js', 'export function extraFn(){}');
    $extraMtime = (int)@filemtime($sandbox . '/App/Public/Min/Js/extra.min.js');
    $resMulti = $runLoadStyle('testing');
    $r->assertSame(0, $resMulti['code'], 'Subproceso multi-bundle debe terminar con código 0: ' . $resMulti['output']);
    $r->assert(
      str_contains($resMulti['output'], 'import * as __fmeMod0 from ')
      && str_contains($resMulti['output'], 'import * as __fmeMod1 from ')
      && str_contains($resMulti['output'], 'js.min.js?v=' . $jsMtime)
      && str_contains($resMulti['output'], 'extra.min.js?v=' . $extraMtime)
      && str_contains($resMulti['output'], 'const functionModule = Object.assign({}, __fmeMod0, __fmeMod1);'),
      'inlineJsLoader debe importar múltiples bundles versionados y combinarlos con Object.assign'
    );

    // 4. Opt-out JS_INLINE_LOADER=false recurre a loader.js externo (sin /vendor/)
    $resOptOut = $runLoadStyle('production', 'false');
    $r->assertSame(0, $resOptOut['code'], 'Subproceso opt-out debe terminar con código 0: ' . $resOptOut['output']);
    $r->assert(
      str_contains($resOptOut['output'], '/App/Rsc/JsLoad/loader.js?v=')
      && !str_contains($resOptOut['output'], 'import * as functionModule')
      && !str_contains($resOptOut['output'], '/vendor/'),
      'Con JS_INLINE_LOADER=false LoadStyle debe usar /App/Rsc/JsLoad/loader.js?v= y nunca /vendor/'
    );

    // 5. ConfigSchema incluye JS_INLINE_LOADER con default true
    $fieldsMap = ConfigSchema::getFieldsMap();
    $r->assert(isset($fieldsMap['JS_INLINE_LOADER']), 'ConfigSchema debe incluir JS_INLINE_LOADER');
    $r->assert(($fieldsMap['JS_INLINE_LOADER']['default'] ?? null) === true, 'ConfigSchema JS_INLINE_LOADER debe tener default true');
  } finally {
    frameSuiteRmDir($sandbox);
  }
});

$runner->test('Base\\Module\\MinifyModule & LoadViewStyle - Empaquetado único de Charts y regresión Gsap', function (ModularSuiteRunner $r): void {
  $sandbox = str_replace('\\', '/', sys_get_temp_dir() . '/frame_charts_bundle_' . bin2hex(random_bytes(5)));
  $chartsDst = $sandbox . '/App/Rsc/Library/Charts';
  $gsapDst = $sandbox . '/App/Rsc/Library/Gsap';
  @mkdir($chartsDst, 0755, true);
  @mkdir($gsapDst, 0755, true);

  foreach (scandir(ROOT_PATH . '/Resources/Library/Charts') ?: [] as $f) {
    if ($f !== '.' && $f !== '..' && is_file(ROOT_PATH . '/Resources/Library/Charts/' . $f)) {
      @copy(ROOT_PATH . '/Resources/Library/Charts/' . $f, $chartsDst . '/' . $f);
    }
  }
  foreach (scandir(ROOT_PATH . '/Resources/Library/Gsap') ?: [] as $f) {
    if ($f !== '.' && $f !== '..' && is_file(ROOT_PATH . '/Resources/Library/Gsap/' . $f)) {
      @copy(ROOT_PATH . '/Resources/Library/Gsap/' . $f, $gsapDst . '/' . $f);
    }
  }

  $runLibraryCall = static function (string $envMode, string $libName) use ($sandbox): array {
    $tmpScript = tempnam(sys_get_temp_dir(), 'frame_lib_sub_') . '.php';
    $sandboxLit = var_export($sandbox, true);
    $rootLit = var_export(ROOT_PATH, true);
    $envLit = var_export($envMode, true);
    $libLit = var_export($libName, true);
    file_put_contents($tmpScript, <<<PHP
<?php
define('ROOT_PATH', {$sandboxLit});
define('FRAMEWORK_PATH', {$rootLit} . '/');
\$_ENV['APP_ENV'] = {$envLit};
\$_SERVER['APP_ENV'] = {$envLit};
require_once {$rootLit} . '/vendor/autoload.php';
require_once {$rootLit} . '/config.php';
\$lvs = new \\Core\\ConfigLoader\\LoadViewStyle();
ob_start();
\$lvs->library({$libLit});
echo ob_get_clean();
PHP);
    $out = [];
    $code = 1;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpScript) . ' 2>&1', $out, $code);
    @unlink($tmpScript);
    return ['code' => $code, 'output' => trim(implode("\n", $out))];
  };

  try {
    // 1. Fallback sin bundle: emite charts.js?v=... con type="module" y charts.css?v=... sin fetchpriority="high"
    $resFallback = $runLibraryCall('testing', 'Charts');
    $r->assertSame(0, $resFallback['code'], 'Subproceso fallback Charts debe terminar con código 0: ' . $resFallback['output']);
    $r->assert(
      str_contains($resFallback['output'], '/App/Rsc/Library/Charts/charts.css?v=')
      && str_contains($resFallback['output'], '/App/Rsc/Library/Charts/charts.js?v=')
      && str_contains($resFallback['output'], 'type="module"')
      && !str_contains($resFallback['output'], 'fetchpriority="high"')
      && !str_contains($resFallback['output'], 'arcMeter.js'),
      'Sin bundle empaquetado, library(Charts) debe emitir charts.js type="module" y charts.css sin fetchpriority="high"'
    );

    // 2. Empaquetado con MinifyModule::minifyChartsLibrary()
    $bundleRes = \Base\Module\MinifyModule::minifyChartsLibrary($chartsDst, false);
    $r->assert(!empty($bundleRes['jsPath']) && is_file($chartsDst . '/charts.min.js'), 'minifyChartsLibrary debe generar charts.min.js');
    $r->assert(!empty($bundleRes['cssPath']) && is_file($chartsDst . '/charts.min.css'), 'minifyChartsLibrary debe generar charts.min.css');

    $minJsContent = (string)file_get_contents($chartsDst . '/charts.min.js');
    $minCssContent = (string)file_get_contents($chartsDst . '/charts.min.css');
    $r->assert(
      !preg_match('/^\s*import\s+[\s\S]*?from\s+/m', $minJsContent)
      && !preg_match('/^\s*export\s+/m', $minJsContent)
      && str_contains($minJsContent, 'window.initCharts'),
      'charts.min.js debe ser IIFE autocontenido sin import/export y con window.initCharts'
    );
    $r->assert(str_contains($minCssContent, '.mono-chart-svg'), 'charts.min.css debe contener las reglas CSS de Charts');

    $jsMtime = (int)@filemtime($chartsDst . '/charts.min.js');
    $cssMtime = (int)@filemtime($chartsDst . '/charts.min.css');

    // 3. Modo disco tras empaquetar: solo charts.min.css?v= y charts.min.js?v= defer
    $resDisk = $runLibraryCall('testing', 'Charts');
    $r->assertSame(0, $resDisk['code'], 'Subproceso disco Charts minificado debe terminar con código 0: ' . $resDisk['output']);
    $r->assert(
      str_contains($resDisk['output'], '/App/Rsc/Library/Charts/charts.min.css?v=' . $cssMtime . '"')
      && str_contains($resDisk['output'], '/App/Rsc/Library/Charts/charts.min.js?v=' . $jsMtime . '" defer></script>')
      && !str_contains($resDisk['output'], '/charts.css?v=')
      && !str_contains($resDisk['output'], '/charts.js?v=')
      && !str_contains($resDisk['output'], 'type="module"')
      && !str_contains($resDisk['output'], 'fetchpriority="high"')
      && !str_contains($resDisk['output'], 'arcMeter.js'),
      'Tras empaquetar, library(Charts) en disco debe emitir únicamente charts.min.css?v= y charts.min.js?v= defer'
    );

    // 4. Modo producción con Cache/assets-manifest.php tras empaquetar
    $resMan = \Core\ConfigLoader\LoadViewStyle::generateAssetsManifest($sandbox);
    $r->assert(!empty($resMan['written']), 'generateAssetsManifest debe escribir Cache/assets-manifest.php');
    $resProd = $runLibraryCall('production', 'Charts');
    $r->assertSame(0, $resProd['code'], 'Subproceso producción Charts minificado debe terminar con código 0: ' . $resProd['output']);
    $r->assert(
      str_contains($resProd['output'], '/App/Rsc/Library/Charts/charts.min.css?v=' . $cssMtime . '"')
      && str_contains($resProd['output'], '/App/Rsc/Library/Charts/charts.min.js?v=' . $jsMtime . '" defer></script>')
      && !str_contains($resProd['output'], '/charts.css?v=')
      && !str_contains($resProd['output'], '/charts.js?v=')
      && !str_contains($resProd['output'], 'type="module"')
      && !str_contains($resProd['output'], 'fetchpriority="high"')
      && !str_contains($resProd['output'], 'arcMeter.js'),
      'En producción con assets-manifest.php, library(Charts) debe emitir únicamente charts.min.css?v= y charts.min.js?v= defer'
    );

    // 5. Regresión de Gsap: sigue emitiendo gsap.min.js antes que ScrollTrigger.min.js
    $resGsap = $runLibraryCall('production', 'Gsap');
    $r->assertSame(0, $resGsap['code'], 'Subproceso Gsap debe terminar con código 0: ' . $resGsap['output']);
    $posGsap = strpos($resGsap['output'], '/App/Rsc/Library/Gsap/gsap.min.js?v=');
    $posScroll = strpos($resGsap['output'], '/App/Rsc/Library/Gsap/ScrollTrigger.min.js?v=');
    $r->assert(
      $posGsap !== false && $posScroll !== false && $posGsap < $posScroll,
      'library(Gsap) debe seguir cargando gsap.min.js antes que ScrollTrigger.min.js'
    );
  } finally {
    frameSuiteRmDir($sandbox);
  }
});

$runner->test('JsRegistryService - Parser JSDoc avanzado (corchetes balanceados, >24KB, @note/@cssvar/@method/@event/@desc)', function (ModularSuiteRunner $r): void {
  $sandbox = str_replace('\\', '/', sys_get_temp_dir() . '/frame_js_jsdoc_' . bin2hex(random_bytes(5)));
  @mkdir($sandbox . '/App/Public/Js', 0755, true);

  try {
    // Generar bloque JSDoc > 28 KB para verificar límite de 64 KB
    $padding = str_repeat(" * Línea de relleno para superar 24KB en la cabecera JSDoc.\n", 450);
    $jsContent = <<<JS
/**
 * Resumen introductorio corto.
 *
 * @function demoRichWidget
 * @description Este componente renderiza paneles interactivos con soporte completo de teclado y estilos :where().
 *
 * Permite personalizar colores mediante variables CSS y utilidades JIT sin usar !important.
 * @note Requiere que el contenedor padre tenga posición relativa cuando se usa el modo flotante.
 * @note Respeta prefers-reduced-motion desactivando transiciones automáticamente.
 *
 * @param {Array<string>} [options.preserveFunctionality=[]] - Selectores que permanecen funcionales aunque estén ocultos.
 * @param {Array<string>} [options.items=['a', 'b']] - Lista inicial de elementos con corchetes y comillas.
 * @param {Object} [options.config={}] - Mapa vacío de configuración por defecto.
 * @param {string} [options.label="Texto con espacios"] - Etiqueta visible por defecto.
 *
 * @attribute data-position="right|left|top|bottom" - (Opcional, defecto: "right") Define desde qué borde se desliza el panel.
 * @attribute data-target - (Requerido) Selector CSS del elemento destino.
 *
 * @css .fme-widget - Contenedor principal del widget.
 * @cssvar --widget-bg - (Defecto: #0f172a) Color de fondo del panel.
 *
 * @method open(targetEl, opts) - Abre el widget programáticamente sobre el nodo indicado.
 * @api destroy() - Limpia listeners y restaura el DOM original.
 *
 * @event widget:opened - [emite] Se dispara cuando finaliza la apertura.
 * @event contentUpdated - [escucha] Re-inicializa nodos insertados dinámicamente.
 *
 * @example
 * // Personalización CSS con variables del tema
 * // @desc Demuestra cómo sobrescribir tokens del widget sin !important.
 * :root {
 *   --widget-bg: #1e293b;
 * }
 * .fme-widget {
 *   border-radius: 12px;
 * }
 *
{$padding} * @example
 * <!-- Uso HTML final tras bloque >24KB -->
 * <!-- @desc Verifica que extractHeaderJsDoc no trunque a 24KB. -->
 * <div class="fme-widget" data-position="left" data-target="#app"></div>
 */
export function demoRichWidget() {}
JS;

    $r->assert(strlen($jsContent) > 25000, 'El archivo JS de prueba debe superar los 24 KB');
    file_put_contents($sandbox . '/App/Public/Js/demoRichWidget.js', $jsContent);

    $catalog = JsRegistryService::getCatalog($sandbox);
    $found = null;
    foreach ($catalog['modules'] as $mod) {
      if ($mod['file'] === 'demoRichWidget.js') {
        $found = $mod;
        break;
      }
    }

    $r->assert($found !== null, 'El módulo demoRichWidget.js debe aparecer en el catálogo');
    $docs = $found['docs'] ?? [];

    // 1. Sin duplicación de intro cuando @description tiene >= 60 chars
    $r->assert(!str_contains((string)($docs['fullDescription'] ?? ''), 'Resumen introductorio corto'), 'fullDescription no debe duplicar intro cuando @description >= 60 chars');
    $r->assert(str_contains((string)($docs['fullDescription'] ?? ''), 'variables CSS'), 'fullDescription debe contener los párrafos de @description');

    // 2. Corchetes balanceados en @param
    $paramsByName = [];
    foreach ($docs['params'] ?? [] as $p) {
      $paramsByName[$p['name']] = $p;
    }
    $r->assertSame('[]', $paramsByName['options.preserveFunctionality']['default'] ?? '', 'preserveFunctionality debe extraer defecto []');
    $r->assertSame('Selectores que permanecen funcionales aunque estén ocultos.', $paramsByName['options.preserveFunctionality']['description'] ?? '', 'preserveFunctionality no debe conservar ] en descripción');
    $r->assertSame("['a', 'b']", $paramsByName['options.items']['default'] ?? '', 'items debe extraer defecto [\'a\', \'b\'] completo');
    $r->assertSame('{}', $paramsByName['options.config']['default'] ?? '', 'config debe extraer defecto {}');
    $r->assertSame('"Texto con espacios"', $paramsByName['options.label']['default'] ?? '', 'label debe extraer defecto string con espacios');

    // 3. @note, @cssvar, @method, @event, @attribute
    $r->assert(count($docs['notes'] ?? []) === 2, 'Debe parsear 2 @note');
    $r->assertSame('--widget-bg', $docs['cssVars'][0]['name'] ?? '', 'Debe parsear @cssvar');
    $r->assertSame('#0f172a', $docs['cssVars'][0]['default'] ?? '', 'Debe extraer defecto de @cssvar');
    $r->assert(count($docs['methods'] ?? []) === 2, 'Debe parsear @method y alias @api');
    $r->assertSame('open(targetEl, opts)', $docs['methods'][0]['signature'] ?? '', 'Debe preservar firma con comas en @method');
    $r->assertSame('emite', $docs['events'][0]['direction'] ?? '', 'Primer evento debe ser emite');
    $r->assertSame('escucha', $docs['events'][1]['direction'] ?? '', 'Segundo evento debe ser escucha');

    $attrsByName = [];
    foreach ($docs['attributes'] ?? [] as $a) {
      $attrsByName[$a['name']] = $a;
    }
    $r->assertSame('right|left|top|bottom', $attrsByName['data-position']['values'] ?? '', 'Debe extraer valores permitidos de @attribute');
    $r->assertSame('right', $attrsByName['data-position']['default'] ?? '', 'Debe extraer defecto de @attribute');
    $r->assert(($attrsByName['data-position']['optional'] ?? false) === true, 'data-position debe marcarse opcional');
    $r->assert(($attrsByName['data-target']['optional'] ?? true) === false, 'data-target (Requerido) debe marcarse no opcional');

    // 4. @example con @desc, lenguaje css y lectura > 24KB
    $examples = $docs['examples'] ?? [];
    $r->assert(count($examples) === 2, 'Debe parsear ambos ejemplos incluyendo el ubicado tras >24KB');
    $r->assertSame('css', $examples[0]['lang'] ?? '', 'Primer ejemplo debe detectarse como css');
    $r->assertSame('Demuestra cómo sobrescribir tokens del widget sin !important.', $examples[0]['description'] ?? '', 'Debe extraer @desc del primer ejemplo');
    $r->assertSame('html', $examples[1]['lang'] ?? '', 'Segundo ejemplo (>24KB) debe detectarse como html');
    $r->assertSame('Verifica que extractHeaderJsDoc no trunque a 24KB.', $examples[1]['description'] ?? '', 'Debe extraer @desc del segundo ejemplo');

    // 5. Detección de sobrescritura del framework y respaldo descriptivo en módulo sin JSDoc
    file_put_contents($sandbox . '/App/Public/Js/modal.js', "export function modal() { return true; }\n");
    $catalogOverride = JsRegistryService::getCatalog($sandbox);
    $overrideMod = null;
    foreach ($catalogOverride['modules'] as $mod) {
      if ($mod['file'] === 'modal.js') {
        $overrideMod = $mod;
        break;
      }
    }
    $r->assert($overrideMod !== null, 'modal.js sobrescrito en App/Public/Js debe aparecer en el catálogo');
    $r->assertSame('app', $overrideMod['source'] ?? '', 'modal.js sobrescrito debe reportar source=app');
    $r->assert(($overrideMod['overridesFramework'] ?? false) === true, 'modal.js en App/Public/Js debe marcar overridesFramework=true');
    $r->assert(($overrideMod['shortDescription'] ?? '') !== '', 'Módulo sin JSDoc debe recibir shortDescription de respaldo no vacía');
    $r->assert(($overrideMod['docs']['fullDescription'] ?? '') !== '', 'Módulo sin JSDoc debe recibir fullDescription de respaldo no vacía');
  } finally {
    frameSuiteRmDir($sandbox);
  }
});

exit($runner->finish() ? 0 : 1);
