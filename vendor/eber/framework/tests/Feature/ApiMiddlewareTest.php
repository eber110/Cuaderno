<?php

require_once dirname(__DIR__) . '/bootstrap.php';

use Base\Middleware\BearerAuthMiddleware;
use Base\Middleware\RateLimitMiddleware;
use Base\Module\AuthModule;
use Base\Module\ResponseModule;
use Base\Module\TokenModule;
use Base\Testing\TestCase;
use Core\Route;

$runner = new ModularSuiteRunner('Feature/ApiMiddlewareTest');

// Asegurar SEED criptográfico de prueba en entorno aislado
$testSeed = str_repeat('a1b2c3d4', 4);
$_ENV['SEED'] = $testSeed;
$_SERVER['SEED'] = $testSeed;
putenv('SEED=' . $testSeed);

$runner->test('ResponseModule - Modo retornable en testing y fail-closed', function (ModularSuiteRunner $r): void {
  ResponseModule::resetTestingState();
  $r->assert(ResponseModule::isTestingMode() === true, 'Con APP_ENV=testing ResponseModule debe activar modo retornable');

  ResponseModule::json(['hello' => 'world'], 201, ['X-Custom' => 'Frame']);
  $last = ResponseModule::getLastResponse();
  $r->assert(is_array($last) && $last['status'] === 201, 'getLastResponse debe registrar el status 201');
  $r->assertSame('Frame', $last['headers']['X-Custom'] ?? null, 'getLastResponse debe registrar cabeceras');
  $r->assertSame('world', $last['json']['hello'] ?? null, 'getLastResponse debe conservar payload JSON');

  ResponseModule::resetTestingState();
  $r->assert($last !== null && ResponseModule::getLastResponse() === null, 'resetTestingState debe limpiar la última respuesta');
});

$runner->test('TestCase + BearerAuthMiddleware - 401 sin token, 401 inválido y 200 con JWT válido', function (ModularSuiteRunner $r): void {
  Route::reset();
  BearerAuthMiddleware::reset();

  Route::withoutCsrf()->post('/api/profile', static function (array $data): void {
    $claims = BearerAuthMiddleware::user();
    ResponseModule::json([
      'success' => true,
      'user'    => $claims,
      'note'    => $data['note'] ?? '',
    ], 200);
  }, [BearerAuthMiddleware::class]);

  $test = new TestCase();
  $test->setUp();

  // 1. Sin cabecera Authorization -> 401
  $test->post('/api/profile', ['note' => 'hola'])
    ->assertStatus(401)
    ->assertJsonPath('success', false)
    ->assertHeader('WWW-Authenticate', 'Bearer');

  // 2. Token JWT inválido -> 401
  $test->withToken('invalid.jwt.token')
    ->post('/api/profile', ['note' => 'hola'])
    ->assertStatus(401)
    ->assertJsonPath('success', false);

  // 3. Token JWT válido -> 200 y claims accesibles
  $jwt = TokenModule::configJWT(['id' => 77, 'email' => 'api@frame.local'], 300);
  $test->withToken($jwt)
    ->post('/api/profile', ['note' => 'desde-test'])
    ->assertStatus(200)
    ->assertJsonPath('success', true)
    ->assertJsonPath('user.email', 'api@frame.local')
    ->assertJsonPath('note', 'desde-test');

  $test->tearDown();
  BearerAuthMiddleware::reset();
  Route::reset();
});

$runner->test('TestCase + RateLimitMiddleware - Respuesta 429 con Retry-After al superar límite', function (ModularSuiteRunner $r): void {
  Route::reset();
  $rlFile = $r->sandboxPath() . '/rate_limits_feature.json';
  RateLimitMiddleware::reset($rlFile);
  RateLimitMiddleware::configure(2, 60, $rlFile);

  Route::get('/api/limited', static function (): void {
    ResponseModule::json(['ok' => true], 200);
  }, [RateLimitMiddleware::class]);

  $test = new TestCase();
  $test->setUp();

  $test->get('/api/limited')->assertStatus(200)->assertJsonPath('ok', true);
  $test->get('/api/limited')->assertStatus(200)->assertJsonPath('ok', true);
  $test->get('/api/limited')
    ->assertStatus(429)
    ->assertJsonPath('success', false)
    ->assertHeader('Retry-After');

  $test->tearDown();
  RateLimitMiddleware::reset($rlFile);
  Route::reset();
});

$runner->test('TestCase - actingAs(), PUT, DELETE, withHeaders() y assertContains()', function (ModularSuiteRunner $r): void {
  Route::reset();
  if (!isset($_SESSION) || !is_array($_SESSION)) {
    $_SESSION = [];
  }

  Route::get('/panel/whoami', static function (): void {
    $user = AuthModule::user();
    ResponseModule::text('Usuario: ' . (string)($user['email'] ?? 'anon'));
  });

  Route::withoutCsrf()->put('/api/items/:id', static function (string $id, array $data): void {
    ResponseModule::json(['updated' => (int)$id, 'title' => $data['title'] ?? ''], 200);
  });

  Route::withoutCsrf()->delete('/api/items/:id', static function (string $id): void {
    ResponseModule::json(['deleted' => (int)$id], 200);
  });

  $test = new TestCase();
  $test->setUp();

  $test->actingAs(['id' => 5, 'email' => 'admin@frame.local'])
    ->get('/panel/whoami')
    ->assertStatus(200)
    ->assertContains('admin@frame.local');

  $test->withHeaders(['Accept' => 'application/json'])
    ->put('/api/items/12', ['title' => 'Editado'])
    ->assertStatus(200)
    ->assertJsonPath('updated', 12)
    ->assertJsonPath('title', 'Editado');

  $test->delete('/api/items/12')
    ->assertStatus(200)
    ->assertJsonPath('deleted', 12);

  $test->tearDown();
  unset($_SESSION['user']);
  Route::reset();
});

exit($runner->finish() ? 0 : 1);
