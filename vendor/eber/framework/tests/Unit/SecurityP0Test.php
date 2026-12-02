<?php

require_once dirname(__DIR__) . '/bootstrap.php';

use Base\Builder\Builder;
use Base\Control\Control;
use Base\Module\AuthModule;
use Base\Module\EnvModule;
use Base\Module\RemoteDeployClient;
use Base\Module\Security\PhpRuntimeHardener;
use Base\Module\Security\SafeHttpClient;
use Base\Module\Session;
use Core\Conexion;
use Core\ErrorHandler;
use Core\Route;

$runner = new ModularSuiteRunner('Unit/SecurityP0Test');

$runner->test('Control - Bloqueo de traversal en vistas, file() fail-closed y jsonInput()', function (ModularSuiteRunner $r): void {
  ErrorHandler::resetTestingState();
  ErrorHandler::setTestingMode(true);

  $ctrl = new class extends Control {
    public function exposeJsonInput(?int $maxBytes = null, bool $allowEmpty = false): ?array
    {
      return $this->jsonInput($maxBytes, $allowEmpty);
    }
  };

  ob_start();
  $outTraversal = $ctrl->viewClean('../etc/passwd');
  ob_end_clean();
  $r->assertSame('', $outTraversal, 'viewClean debe bloquear path traversal');
  $lastErr = ErrorHandler::getLastResponse();
  $r->assert(is_array($lastErr) && (int)($lastErr['http_code'] ?? 0) === 400, 'Debe registrar HTTP 400 ante traversal');

  $tmpFile = tempnam(sys_get_temp_dir(), 'frame_upload_');
  file_put_contents($tmpFile, 'contenido');
  try {
    $uploadRes = $ctrl->file(
      ['name' => 'nota.txt', 'tmp_name' => $tmpFile, 'size' => 9, 'error' => UPLOAD_ERR_OK],
      []
    );
    $r->assert(isset($uploadRes['error']), 'file() con allowed_types vacío debe fallar fail-closed');
  } finally {
    @unlink($tmpFile);
    ErrorHandler::resetTestingState();
  }

  $streamFile = $r->sandboxPath() . '/payload.json';
  file_put_contents($streamFile, '{"name":"Eber","role":"admin"}');
  $parsed = PhpRuntimeHardener::readJsonInput(1024, 32, $streamFile);
  $r->assert(!empty($parsed['ok']) && ($parsed['data']['name'] ?? '') === 'Eber', 'readJsonInput debe decodificar JSON válido');

  $bigFile = $r->sandboxPath() . '/oversized.json';
  file_put_contents($bigFile, json_encode(['data' => str_repeat('x', 1500)]));
  $oversized = PhpRuntimeHardener::readJsonInput(1024, 32, $bigFile);
  $r->assert(empty($oversized['ok']) && (int)($oversized['status'] ?? 0) === 413, 'readJsonInput debe rechazar payload mayor al límite con 413');
  $r->assert($ctrl->exposeJsonInput(null, true) === [], 'jsonInput con allowEmpty en cuerpo vacío debe retornar []');
});

$runner->test('Session::flash() y Session::old() + helper route()', function (ModularSuiteRunner $r): void {
  if (!isset($_SESSION) || !is_array($_SESSION)) {
    $_SESSION = [];
  }
  $_SESSION['_flash'] = [];

  Session::flash('notice', 'Guardado con éxito');
  $r->assert(Session::hasFlash('notice'), 'hasFlash debe detectar mensaje almacenado');
  $r->assertSame('Guardado con éxito', Session::flash('notice'), 'flash(key) debe devolver y consumir el mensaje');
  $r->assert(!Session::hasFlash('notice'), 'El mensaje flash debe consumirse tras la primera lectura');

  Session::flashOld(['email' => 'test@frame.local', 'password' => 'secret123', 'csrf_token' => 'abc']);
  $r->assertSame('test@frame.local', Session::old('email'), 'old() debe recuperar campos no sensibles');
  $r->assertSame(null, Session::old('password'), 'flashOld() debe excluir contraseñas');
  $r->assertSame(null, Session::old('csrf_token'), 'flashOld() debe excluir tokens CSRF');

  Route::reset();
  Route::get('/usuarios/:id', static fn(string $id): string => $id)->name('users.show');
  $r->assertSame('/usuarios/42?tab=perfil', route('users.show', ['id' => 42, 'tab' => 'perfil']), 'route() debe resolver parámetros y query string');
  Route::reset();
});

$runner->test('AuthModule - Tiempo constante en usuario inexistente y hashing seguro', function (ModularSuiteRunner $r): void {
  $pdo = new \PDO('sqlite::memory:');
  $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
  $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT, password TEXT)');

  $hash = AuthModule::hashPassword('ClaveSegura2026!');
  $r->assert(AuthModule::verifyPassword('ClaveSegura2026!', $hash), 'verifyPassword debe validar el hash generado');
  $r->assert(!AuthModule::verifyPassword('Incorrecta', $hash), 'verifyPassword debe rechazar contraseña errónea');

  $stmt = $pdo->prepare('INSERT INTO users (email, password) VALUES (?, ?)');
  $stmt->execute(['real@example.com', $hash]);

  Conexion::setConnection($pdo);
  try {
    $okMissing = AuthModule::attempt('missing@example.com', 'cualquiera', 'users', 'email', 'password', 0);
    $errMissing = AuthModule::getLastError();
    $okWrongPass = AuthModule::attempt('real@example.com', 'Incorrecta', 'users', 'email', 'password', 0);
    $errWrongPass = AuthModule::getLastError();

    $r->assert($okMissing === false && $okWrongPass === false, 'attempt debe fallar en ambos casos');
    $r->assertSame($errMissing, $errWrongPass, 'El mensaje de error debe ser idéntico para evitar enumeración de usuarios');
  } finally {
    Conexion::resetConnection();
  }
});

$runner->test('Builder - Mass assignment con fillable() y bloqueo de identificadores inseguros', function (ModularSuiteRunner $r): void {
  $pdo = new \PDO('sqlite::memory:');
  $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
  $pdo->exec('CREATE TABLE items (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, is_admin INTEGER DEFAULT 0)');

  $builder = (new Builder('items', $pdo))->fillable(['title']);
  $id = $builder->create(['title' => 'Item seguro', 'is_admin' => 1]);
  $r->assert((int)$id > 0, 'create() debe insertar el registro');

  $row = (new Builder('items', $pdo))->where('id', $id)->first();
  $record = $row[0] ?? $row;
  $r->assertSame('Item seguro', $record['title'] ?? null, 'fillable debe permitir title');
  $r->assertSame(0, (int)($record['is_admin'] ?? 0), 'fillable debe ignorar is_admin no autorizado');

  $blocked = false;
  try {
    (new Builder('items; DROP TABLE items', $pdo))->get();
  } catch (\Throwable $e) {
    $blocked = true;
  }
  $r->assert($blocked, 'Builder debe rechazar nombres de tabla con sintaxis SQL inválida');
});

$runner->test('DeployPackage, SafeHttpClient, EnvModule y RemoteDeployClient', function (ModularSuiteRunner $r): void {
  if (!class_exists('DeployPackage', false)) {
    require_once ROOT_PATH . '/Base/ScriptComposer/DeployPackage.php';
  }
  $r->assert(\DeployPackage::isDeployConfirmed('yes') === true, 'DeployPackage debe aceptar confirmación yes');
  $r->assert(\DeployPackage::isDeployConfirmed('no') === false && \DeployPackage::isDeployConfirmed('') === false, 'DeployPackage debe rechazar cancelación o vacío');
  $r->assert(\DeployPackage::isExcludedStudioPath('Base/Studio/StudioKernel.php') === true, 'DeployPackage debe excluir Base/Studio en producción');

  $r->assert(SafeHttpClient::isPublicIp('8.8.8.8') === true, '8.8.8.8 es IP pública');
  $r->assert(SafeHttpClient::isPublicIp('::ffff:127.0.0.1') === false, 'IPv4 mapeada ::ffff:127.0.0.1 debe bloquearse');
  $r->assert(SafeHttpClient::normalizeUrl('https://user:pass@example.com/hook') === null, 'URL con credenciales embebidas debe rechazarse');
  $r->assert(SafeHttpClient::normalizeUrl('http://example.com', true) === null, 'HTTP plano debe rechazarse cuando requireHttps=true');

  $aborted = false;
  $captured = [];
  $guard = SafeHttpClient::createHeaderGuard(10, 512, 2048, $captured, $aborted);
  $r->assert($guard(null, "X-Test: ok\r\n") > 0 && !$aborted, 'Cabecera válida debe aceptarse');
  $r->assert($guard(null, " folded-header\r\n") === 0 && $aborted, 'Cabecera plegada obs-fold debe abortarse');

  $envFile = $r->sandboxPath() . '/.env';
  file_put_contents($envFile, "# Comentario\nAPP_NAME=\"Demo App\"\nAPP_DEBUG=false\n");
  $vars = EnvModule::read($envFile);
  $r->assertSame('Demo App', $vars['APP_NAME'] ?? null, 'EnvModule::read debe decodificar comillas');
  $r->assert(EnvModule::parseBool($vars['APP_DEBUG'] ?? null, true) === false, 'parseBool debe interpretar false');
  EnvModule::set($envFile, 'CUSTOM_KEY', 'valor nuevo');
  $r->assertSame('valor nuevo', EnvModule::get($envFile, 'CUSTOM_KEY'), 'EnvModule::set debe persistir valores con seguridad');
  $r->assert(str_contains((string)file_get_contents($envFile), '# Comentario'), 'EnvModule::set debe preservar comentarios');

  $r->assertSame('https://demo.cl/deploy.php', RemoteDeployClient::normalizeDeployUrl('https://demo.cl/'), 'normalizeDeployUrl debe anexar /deploy.php');
  $r->assert(RemoteDeployClient::isLocalHttpUrl('http://127.0.0.1:8000/deploy.php') === true, 'isLocalHttpUrl debe detectar loopback');
  $r->assert(RemoteDeployClient::isLocalHttpUrl('https://demo.cl/deploy.php') === false, 'HTTPS remoto no es HTTP local');

  $credsDir = $r->sandboxPath() . '/remote_proj';
  @mkdir($credsDir, 0755, true);
  file_put_contents($credsDir . '/.env', "DEPLOY_URL=https://miapp.cl\nDEPLOY_TOKEN=tok_123456\nSEED=" . str_repeat('s', 32) . "\n");
  $creds = RemoteDeployClient::loadCredentials($credsDir);
  $r->assertSame('https://miapp.cl/deploy.php', $creds['url'] ?? '', 'loadCredentials debe cargar y normalizar DEPLOY_URL');
  $r->assertSame('tok_123456', $creds['token'] ?? '', 'loadCredentials debe cargar DEPLOY_TOKEN');
});

exit($runner->finish() ? 0 : 1);
