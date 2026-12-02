<?php

namespace Base\Testing;

use Base\Module\ResponseModule;
use Base\Module\SecurityModule;
use Base\Module\Session;
use Core\Container;
use Core\ErrorHandler;
use Core\Request;
use Core\Route;

/**
 * Clase base ligera para pruebas HTTP in-process (Feature y Unit).
 *
 * Simula peticiones GET, POST, PUT, PATCH y DELETE contra `Core\Route::run()`,
 * captura respuestas de `ResponseModule`, `ErrorHandler` o salidas directas
 * sin invocar `exit` y ofrece aserciones fluidas para APIs JSON y vistas HTML.
 */
class TestCase
{
  /**
   * Cabeceras por defecto acumuladas para las siguientes peticiones.
   *
   * @var array<string, string>
   */
  protected array $defaultHeaders = [];

  /**
   * Cookies acumuladas para las siguientes peticiones.
   *
   * @var array<string, string>
   */
  protected array $cookies = [];

  /**
   * Datos de usuario autenticado simulado vía `actingAs()`.
   *
   * @var array<string, mixed>|null
   */
  protected ?array $actingUser = null;

  /**
   * Indica si se debe adjuntar token CSRF válido automáticamente en peticiones mutables.
   */
  protected bool $autoCsrf = false;

  /**
   * Última respuesta normalizada capturada tras ejecutar una petición.
   *
   * @var array{status: int, headers: array<string, string>, body: string, json: mixed, redirect: ?string, type: string}
   */
  protected array $lastResponse = [
    'status'   => 0,
    'headers'  => [],
    'body'     => '',
    'json'     => null,
    'redirect' => null,
    'type'     => 'empty',
  ];

  /**
   * Prepara el entorno de pruebas antes de ejecutar peticiones.
   *
   * @return void
   */
  public function setUp(): void
  {
    $_ENV['APP_ENV'] = $_ENV['APP_ENV'] ?? 'testing';
    $_SERVER['APP_ENV'] = $_SERVER['APP_ENV'] ?? 'testing';

    ResponseModule::resetTestingState();
    ErrorHandler::resetTestingState();
    ResponseModule::setTestingMode(true);
    ErrorHandler::setTestingMode(true);
  }

  /**
   * Limpia el estado de pruebas al finalizar.
   *
   * @return void
   */
  public function tearDown(): void
  {
    ResponseModule::resetTestingState();
    ErrorHandler::resetTestingState();
    Request::setCurrent(null);
    $this->defaultHeaders = [];
    $this->cookies = [];
    $this->actingUser = null;
    $this->autoCsrf = false;
  }

  /**
   * Define cabeceras HTTP por defecto para las siguientes peticiones.
   *
   * @param array<string, string> $headers Mapa cabecera => valor.
   * @return static
   */
  public function withHeaders(array $headers): static
  {
    foreach ($headers as $name => $value) {
      $this->defaultHeaders[(string)$name] = (string)$value;
    }
    return $this;
  }

  /**
   * Define una cabecera HTTP individual para las siguientes peticiones.
   *
   * @param string $name Nombre de la cabecera.
   * @param string $value Valor de la cabecera.
   * @return static
   */
  public function withHeader(string $name, string $value): static
  {
    $this->defaultHeaders[$name] = $value;
    return $this;
  }

  /**
   * Configura la cabecera `Authorization: Bearer <token>` para peticiones API.
   *
   * @param string $token Token JWT o Bearer.
   * @return static
   */
  public function withToken(string $token): static
  {
    $this->defaultHeaders['Authorization'] = 'Bearer ' . $token;
    return $this;
  }

  /**
   * Define cookies para las siguientes peticiones.
   *
   * @param array<string, string> $cookies Mapa cookie => valor.
   * @return static
   */
  public function withCookies(array $cookies): static
  {
    foreach ($cookies as $name => $value) {
      $this->cookies[(string)$name] = (string)$value;
    }
    return $this;
  }

  /**
   * Habilita o deshabilita la inyección automática de token CSRF válido en peticiones mutables.
   *
   * @param bool $enabled True para adjuntar token CSRF automáticamente.
   * @return static
   */
  public function withCsrf(bool $enabled = true): static
  {
    $this->autoCsrf = $enabled;
    return $this;
  }

  /**
   * Simula un usuario autenticado en sesión para las siguientes peticiones.
   *
   * @param array<string, mixed> $userData Datos del usuario en sesión (`id`, `email`, `role`, etc.).
   * @return static
   */
  public function actingAs(array $userData): static
  {
    $this->actingUser = $userData;
    if (!isset($_SESSION) || !is_array($_SESSION)) {
      $_SESSION = [];
    }
    $_SESSION['user'] = $userData;
    return $this;
  }

  /**
   * Limpia las cabeceras acumuladas.
   *
   * @return static
   */
  public function flushHeaders(): static
  {
    $this->defaultHeaders = [];
    return $this;
  }

  /**
   * Ejecuta una petición GET in-process contra el router.
   *
   * @param string $uri Ruta o URI con query string (ej. `/api/users?page=1`).
   * @param array<string, string> $headers Cabeceras adicionales para esta petición.
   * @return static
   */
  public function get(string $uri, array $headers = []): static
  {
    return $this->request('GET', $uri, [], $headers);
  }

  /**
   * Ejecuta una petición POST in-process contra el router.
   *
   * @param string $uri Ruta destino.
   * @param array<string, mixed> $data Datos del cuerpo o formulario.
   * @param array<string, string> $headers Cabeceras adicionales.
   * @return static
   */
  public function post(string $uri, array $data = [], array $headers = []): static
  {
    return $this->request('POST', $uri, $data, $headers);
  }

  /**
   * Ejecuta una petición PUT in-process contra el router.
   *
   * @param string $uri Ruta destino.
   * @param array<string, mixed> $data Datos del cuerpo.
   * @param array<string, string> $headers Cabeceras adicionales.
   * @return static
   */
  public function put(string $uri, array $data = [], array $headers = []): static
  {
    return $this->request('PUT', $uri, $data, $headers);
  }

  /**
   * Ejecuta una petición PATCH in-process contra el router.
   *
   * @param string $uri Ruta destino.
   * @param array<string, mixed> $data Datos del cuerpo.
   * @param array<string, string> $headers Cabeceras adicionales.
   * @return static
   */
  public function patch(string $uri, array $data = [], array $headers = []): static
  {
    return $this->request('PATCH', $uri, $data, $headers);
  }

  /**
   * Ejecuta una petición DELETE in-process contra el router.
   *
   * @param string $uri Ruta destino.
   * @param array<string, mixed> $data Datos del cuerpo opcionales.
   * @param array<string, string> $headers Cabeceras adicionales.
   * @return static
   */
  public function delete(string $uri, array $data = [], array $headers = []): static
  {
    return $this->request('DELETE', $uri, $data, $headers);
  }

  /**
   * Ejecuta una petición simulada completa a través de `Core\Route::run()`.
   *
   * @param string $method Método HTTP (`GET`, `POST`, `PUT`, `PATCH`, `DELETE`).
   * @param string $uri URI solicitada (puede incluir query string).
   * @param array<string, mixed> $data Datos de entrada.
   * @param array<string, string> $headers Cabeceras HTTP adicionales.
   * @return static
   */
  public function request(string $method, string $uri, array $data = [], array $headers = []): static
  {
    $method = strtoupper(trim($method));
    $mergedHeaders = array_merge($this->defaultHeaders, $headers);

    $_ENV['APP_ENV'] = $_ENV['APP_ENV'] ?? 'testing';
    $_SERVER['APP_ENV'] = $_SERVER['APP_ENV'] ?? 'testing';

    ResponseModule::resetTestingState();
    ErrorHandler::resetTestingState();
    ResponseModule::setTestingMode(true);
    ErrorHandler::setTestingMode(true);

    $backupServer = $_SERVER;
    $backupGet = $_GET;
    $backupPost = $_POST;
    $backupCookie = $_COOKIE;
    $backupRequest = $_REQUEST;

    $normalizedUri = str_starts_with($uri, '/') ? $uri : '/' . $uri;
    $queryStr = (string)(parse_url($normalizedUri, PHP_URL_QUERY) ?? '');
    $queryParams = [];
    if ($queryStr !== '') {
      parse_str($queryStr, $queryParams);
    }

    $_GET = $queryParams;
    $_POST = in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) ? $data : [];
    $_COOKIE = $this->cookies;
    $_REQUEST = array_merge($_GET, $_POST);

    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $normalizedUri;
    $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $_SERVER['QUERY_STRING'] = $queryStr;

    foreach ($mergedHeaders as $name => $value) {
      $normKey = strtoupper(str_replace('-', '_', trim((string)$name)));
      if ($normKey === 'CONTENT_TYPE') {
        $_SERVER['CONTENT_TYPE'] = (string)$value;
      } elseif ($normKey === 'CONTENT_LENGTH') {
        $_SERVER['CONTENT_LENGTH'] = (string)$value;
      } else {
        $_SERVER['HTTP_' . $normKey] = (string)$value;
      }
    }

    if ($this->actingUser !== null) {
      if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = [];
      }
      $_SESSION['user'] = $this->actingUser;
    }

    if ($this->autoCsrf && in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
      if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = [];
      }
      $csrfToken = bin2hex(random_bytes(16));
      $_SESSION['csrf_token'] = [
        'token' => $csrfToken,
        'expiry' => time() + 3600,
      ];
      if (!isset($_POST['_token']) && !isset($_POST['csrf_token'])) {
        $_POST['_token'] = $csrfToken;
        $_REQUEST['_token'] = $csrfToken;
      }
      if (!isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $csrfToken;
      }
    }

    $rawBody = null;
    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($contentType, 'application/json') && !empty($data)) {
      $rawBody = (string)json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    $request = new Request($_GET, $_POST, $_SERVER, [], $_COOKIE, $rawBody);
    Request::setCurrent($request);
    Container::getInstance()->instance(Request::class, $request);

    $bufferLevel = ob_get_level();
    ob_start();
    $routeReturn = null;
    try {
      $routeReturn = Route::run();
    } finally {
      $capturedOutput = '';
      while (ob_get_level() > $bufferLevel) {
        $chunk = ob_get_clean();
        if (is_string($chunk)) {
          $capturedOutput = $chunk . $capturedOutput;
        }
      }

      $_SERVER = $backupServer;
      $_GET = $backupGet;
      $_POST = $backupPost;
      $_COOKIE = $backupCookie;
      $_REQUEST = $backupRequest;
      Request::setCurrent(null);
    }

    $this->lastResponse = $this->resolveCapturedResponse($routeReturn, $capturedOutput);
    return $this;
  }

  /**
   * Devuelve la respuesta completa capturada en la última petición.
   *
   * @return array{status: int, headers: array<string, string>, body: string, json: mixed, redirect: ?string, type: string}
   */
  public function getResponse(): array
  {
    return $this->lastResponse;
  }

  /**
   * Devuelve el código HTTP de la última respuesta.
   *
   * @return int
   */
  public function getStatus(): int
  {
    return (int)($this->lastResponse['status'] ?? 0);
  }

  /**
   * Devuelve el cuerpo en texto plano de la última respuesta.
   *
   * @return string
   */
  public function getBody(): string
  {
    return (string)($this->lastResponse['body'] ?? '');
  }

  /**
   * Devuelve el payload JSON decodificado de la última respuesta.
   *
   * @return mixed
   */
  public function getJson(): mixed
  {
    return $this->lastResponse['json'] ?? null;
  }

  /**
   * Verifica que el código de estado HTTP coincida con el esperado.
   *
   * @param int $expected Código HTTP esperado (ej. 200, 201, 401, 429).
   * @return static
   */
  public function assertStatus(int $expected): static
  {
    $actual = $this->getStatus();
    if ($actual !== $expected) {
      throw new \RuntimeException(
        "Se esperaba HTTP {$expected}, pero se obtuvo HTTP {$actual}. Cuerpo: " . substr($this->getBody(), 0, 300)
      );
    }
    return $this;
  }

  /**
   * Verifica un valor dentro de la respuesta JSON usando notación por puntos (`data.user.email`).
   *
   * @param string $path Ruta con puntos dentro del payload JSON.
   * @param mixed $expected Valor esperado en esa ruta.
   * @return static
   */
  public function assertJsonPath(string $path, mixed $expected): static
  {
    $json = $this->lastResponse['json'] ?? null;
    if (!is_array($json)) {
      $decoded = json_decode($this->getBody(), true);
      if (is_array($decoded)) {
        $json = $decoded;
      }
    }

    if (!is_array($json)) {
      throw new \RuntimeException(
        "La respuesta no contiene JSON válido para validar '{$path}'. Cuerpo: " . substr($this->getBody(), 0, 300)
      );
    }

    $segments = explode('.', $path);
    $cursor = $json;
    foreach ($segments as $segment) {
      if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
        throw new \RuntimeException("Ruta JSON '{$path}' no encontrada en la respuesta.");
      }
      $cursor = $cursor[$segment];
    }

    if ($cursor !== $expected) {
      throw new \RuntimeException(
        "Valor inesperado en JSON '{$path}': se esperaba " . var_export($expected, true) . ", se obtuvo " . var_export($cursor, true)
      );
    }

    return $this;
  }

  /**
   * Verifica que el cuerpo de la respuesta contenga una subcadena esperada.
   *
   * @param string $needle Texto que debe estar presente en el cuerpo de la respuesta.
   * @return static
   */
  public function assertContains(string $needle): static
  {
    $body = $this->getBody();
    if (!str_contains($body, $needle)) {
      throw new \RuntimeException(
        "El cuerpo de la respuesta no contiene '{$needle}'. Cuerpo: " . substr($body, 0, 300)
      );
    }
    return $this;
  }

  /**
   * Verifica que una cabecera HTTP esté presente y, opcionalmente, coincida con un valor esperado.
   *
   * @param string $name Nombre de la cabecera.
   * @param string|null $expected Valor esperado opcional.
   * @return static
   */
  public function assertHeader(string $name, ?string $expected = null): static
  {
    $headers = $this->lastResponse['headers'] ?? [];
    $target = strtolower(trim($name));
    $found = null;

    foreach ($headers as $k => $v) {
      if (strtolower(trim((string)$k)) === $target) {
        $found = (string)$v;
        break;
      }
    }

    if ($found === null) {
      throw new \RuntimeException("Cabecera HTTP '{$name}' ausente en la respuesta.");
    }

    if ($expected !== null && $found !== $expected) {
      throw new \RuntimeException("Cabecera '{$name}' esperada '{$expected}', obtenida '{$found}'.");
    }

    return $this;
  }

  /**
   * Verifica que la respuesta sea una redirección (302) y opcionalmente valide su ruta destino.
   *
   * @param string|null $expectedUri URI o prefijo esperado en Location.
   * @return static
   */
  public function assertRedirect(?string $expectedUri = null): static
  {
    $this->assertStatus(302);
    $redirect = (string)($this->lastResponse['redirect'] ?? '');
    if ($expectedUri !== null && $redirect !== $expectedUri && !str_starts_with($redirect, $expectedUri)) {
      throw new \RuntimeException("Redirección esperada '{$expectedUri}', obtenida '{$redirect}'.");
    }
    return $this;
  }

  /**
   * Normaliza la respuesta capturada priorizando `ResponseModule`, `ErrorHandler` y salida directa.
   *
   * @param mixed $routeReturn Valor retornado por la acción de ruta.
   * @param string $capturedOutput Salida capturada del buffer.
   * @return array{status: int, headers: array<string, string>, body: string, json: mixed, redirect: ?string, type: string}
   */
  private function resolveCapturedResponse(mixed $routeReturn, string $capturedOutput): array
  {
    $rmResp = ResponseModule::getLastResponse();
    if (is_array($rmResp)) {
      $body = (string)($rmResp['body'] ?? '');
      $json = $rmResp['json'] ?? null;
      if ($json === null && $body !== '') {
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
          $json = $decoded;
        }
      }

      return [
        'status'   => (int)($rmResp['status'] ?? 200),
        'headers'  => is_array($rmResp['headers'] ?? null) ? $rmResp['headers'] : [],
        'body'     => $body,
        'json'     => $json,
        'redirect' => isset($rmResp['redirect']) ? (string)$rmResp['redirect'] : null,
        'type'     => (string)($rmResp['type'] ?? 'json'),
      ];
    }

    $ehResp = ErrorHandler::getLastResponse();
    if (is_array($ehResp)) {
      $body = (string)($ehResp['body'] ?? '');
      $isJson = !empty($ehResp['is_json']);
      $decoded = $isJson ? json_decode($body, true) : null;

      return [
        'status'   => (int)($ehResp['http_code'] ?? 500),
        'headers'  => $isJson ? ['Content-Type' => 'application/json; charset=utf-8'] : ['Content-Type' => 'text/html; charset=utf-8'],
        'body'     => $body,
        'json'     => is_array($decoded) ? $decoded : null,
        'redirect' => null,
        'type'     => $isJson ? 'json' : 'error',
      ];
    }

    if (is_array($routeReturn)) {
      $encoded = (string)json_encode($routeReturn, JSON_UNESCAPED_UNICODE);
      return [
        'status'   => 200,
        'headers'  => ['Content-Type' => 'application/json; charset=utf-8'],
        'body'     => $encoded,
        'json'     => $routeReturn,
        'redirect' => null,
        'type'     => 'json',
      ];
    }

    $body = $capturedOutput !== '' ? $capturedOutput : (is_scalar($routeReturn) ? (string)$routeReturn : '');
    $decoded = $body !== '' ? json_decode($body, true) : null;

    return [
      'status'   => 200,
      'headers'  => [],
      'body'     => $body,
      'json'     => is_array($decoded) ? $decoded : null,
      'redirect' => null,
      'type'     => is_array($decoded) ? 'json' : 'text',
    ];
  }
}
