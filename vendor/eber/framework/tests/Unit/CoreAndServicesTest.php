<?php

require_once dirname(__DIR__) . '/bootstrap.php';

use Base\Module\EventModule;
use Base\Module\MailServiceModule;
use Base\Module\PhpCliResolver;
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

exit($runner->finish() ? 0 : 1);
