<?php

namespace Core;

use Base\Module\Security\PhpRuntimeHardener;
use Base\Module\SecurityModule;

/**
 * Representación estructurada de la petición HTTP entrante.
 *
 * Encapsula método, URI, path normalizado, parámetros de consulta, cuerpo POST/JSON,
 * cabeceras, archivos subidos e IP real del cliente resuelta de forma segura.
 */
class Request
{
  /**
   * Instancia actual de la petición en curso.
   */
  private static ?self $current = null;

  /**
   * Parámetros query ($_GET).
   *
   * @var array<string, mixed>
   */
  private array $queryParams;

  /**
   * Parámetros de formulario ($_POST).
   *
   * @var array<string, mixed>
   */
  private array $postParams;

  /**
   * Variables de servidor y cabeceras ($_SERVER).
   *
   * @var array<string, mixed>
   */
  private array $serverParams;

  /**
   * Archivos subidos ($_FILES).
   *
   * @var array<string, mixed>
   */
  private array $files;

  /**
   * Cookies de la petición ($_COOKIE).
   *
   * @var array<string, mixed>
   */
  private array $cookies;

  /**
   * Cuerpo crudo en caché para evitar múltiples lecturas de php://input.
   */
  private ?string $rawBody = null;

  /**
   * Cuerpo decodificado en caché (JSON o urlencoded para PUT/PATCH/DELETE).
   *
   * @var array<string, mixed>|null
   */
  private ?array $parsedBody = null;

  /**
   * Caché de cabeceras normalizadas en minúsculas.
   *
   * @var array<string, string>|null
   */
  private ?array $headersCache = null;

  /**
   * Crea una nueva instancia de Request.
   *
   * @param array<string, mixed> $query Parámetros GET.
   * @param array<string, mixed> $post Parámetros POST.
   * @param array<string, mixed> $server Parámetros SERVER.
   * @param array<string, mixed> $files Archivos FILES.
   * @param array<string, mixed> $cookies Cookies COOKIE.
   * @param string|null $rawBody Cuerpo crudo opcional (útil para testing).
   */
  public function __construct(
    array $query = [],
    array $post = [],
    array $server = [],
    array $files = [],
    array $cookies = [],
    ?string $rawBody = null
  ) {
    $this->queryParams = $query;
    $this->postParams = $post;
    $this->serverParams = $server;
    $this->files = $files;
    $this->cookies = $cookies;
    $this->rawBody = $rawBody;
  }

  /**
   * Captura la petición HTTP actual desde las superglobales de PHP.
   *
   * @return self
   */
  public static function capture(): self
  {
    $instance = new self($_GET, $_POST, $_SERVER, $_FILES, $_COOKIE);
    self::$current = $instance;
    return $instance;
  }

  /**
   * Obtiene la instancia actual de la petición o la captura si aún no existe.
   *
   * @return self
   */
  public static function current(): self
  {
    if (self::$current === null) {
      return self::capture();
    }
    return self::$current;
  }

  /**
   * Establece manualmente la instancia actual (útil en testing o despacho).
   *
   * @param self|null $request Instancia de Request o null para reiniciar.
   * @return void
   */
  public static function setCurrent(?self $request): void
  {
    self::$current = $request;
  }

  /**
   * Devuelve el método HTTP efectivo (soportando override vía _method en POST).
   *
   * @return string
   */
  public function method(): string
  {
    $method = strtoupper((string)($this->serverParams['REQUEST_METHOD'] ?? 'GET'));
    if ($method === 'POST' && isset($this->postParams['_method'])) {
      $override = strtoupper(trim((string)$this->postParams['_method']));
      if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
        return $override;
      }
    }
    return $method;
  }

  /**
   * Devuelve el método HTTP original sin override _method.
   *
   * @return string
   */
  public function rawMethod(): string
  {
    return strtoupper((string)($this->serverParams['REQUEST_METHOD'] ?? 'GET'));
  }

  /**
   * Devuelve la URI completa de la petición (incluyendo query string si existe).
   *
   * @return string
   */
  public function uri(): string
  {
    return (string)($this->serverParams['REQUEST_URI'] ?? '/');
  }

  /**
   * Devuelve la ruta normalizada sin query string (siempre empieza por '/').
   *
   * @return string
   */
  public function path(): string
  {
    $rawPath = (string)(parse_url($this->uri(), PHP_URL_PATH) ?? '/');
    $clean = preg_replace('#(?<!:)//+#', '/', $rawPath) ?? '/';
    $trimmed = trim($clean, '/');
    return $trimmed === '' ? '/' : '/' . $trimmed;
  }

  /**
   * Lee el cuerpo crudo de la petición de forma acotada y lo almacena en caché.
   *
   * @return string
   */
  public function rawBody(): string
  {
    if ($this->rawBody !== null) {
      return $this->rawBody;
    }

    $maxBytes = defined('MAX_INPUT_BYTES') ? (int)MAX_INPUT_BYTES : 10485760;
    if (class_exists(PhpRuntimeHardener::class)) {
      $bounded = PhpRuntimeHardener::readBoundedInput($maxBytes > 0 ? $maxBytes : null);
      $this->rawBody = !empty($bounded['ok']) ? (string)($bounded['body'] ?? '') : '';
      return $this->rawBody;
    }

    $raw = ($maxBytes > 0)
      ? @file_get_contents('php://input', false, null, 0, $maxBytes + 1)
      : @file_get_contents('php://input');

    if (!is_string($raw) || ($maxBytes > 0 && strlen($raw) > $maxBytes)) {
      $this->rawBody = '';
      return '';
    }

    $this->rawBody = $raw;
    return $this->rawBody;
  }

  /**
   * Decodifica y devuelve los datos del cuerpo JSON o una clave específica.
   *
   * @param string|null $key Clave opcional a extraer del JSON.
   * @param mixed $default Valor por defecto si la clave no existe.
   * @return mixed Array completo si $key es null, o el valor de la clave.
   */
  public function json(?string $key = null, mixed $default = null): mixed
  {
    $data = $this->parseBody(true);
    if ($key === null) {
      return $data;
    }
    return array_key_exists($key, $data) ? $data[$key] : $default;
  }

  /**
   * Obtiene un parámetro del query string ($_GET) o todos si $key es null.
   *
   * @param string|null $key Nombre del parámetro o null para todo el array.
   * @param mixed $default Valor por defecto si no existe.
   * @return mixed
   */
  public function query(?string $key = null, mixed $default = null): mixed
  {
    if ($key === null) {
      return $this->queryParams;
    }
    return array_key_exists($key, $this->queryParams) ? $this->queryParams[$key] : $default;
  }

  /**
   * Obtiene un valor de entrada buscando primero en el cuerpo (POST/JSON) y luego en query.
   *
   * @param string $key Nombre del campo.
   * @param mixed $default Valor por defecto si no existe.
   * @return mixed
   */
  public function input(string $key, mixed $default = null): mixed
  {
    $body = $this->parseBody(false);
    if (array_key_exists($key, $body)) {
      return $body[$key];
    }
    if (array_key_exists($key, $this->queryParams)) {
      return $this->queryParams[$key];
    }
    return $default;
  }

  /**
   * Devuelve todos los datos de entrada combinados (query + cuerpo).
   *
   * @return array<string, mixed>
   */
  public function all(): array
  {
    return array_merge($this->queryParams, $this->parseBody(false));
  }

  /**
   * Obtiene el valor de una cabecera HTTP de forma insensible a mayúsculas.
   *
   * @param string $name Nombre de la cabecera (ej. 'Accept', 'X-Requested-With').
   * @param string|null $default Valor por defecto si no está presente.
   * @return string|null
   */
  public function header(string $name, ?string $default = null): ?string
  {
    $headers = $this->resolveHeaders();
    $normalized = strtolower(trim($name));
    return $headers[$normalized] ?? $default;
  }

  /**
   * Extrae el token Bearer de la cabecera Authorization si está presente.
   *
   * @return string|null
   */
  public function bearerToken(): ?string
  {
    $auth = $this->header('Authorization');
    if ($auth === null || $auth === '') {
      return null;
    }
    if (preg_match('/^\s*Bearer\s+(.+)$/i', $auth, $matches)) {
      $token = trim($matches[1]);
      return $token !== '' ? $token : null;
    }
    return null;
  }

  /**
   * Determina si el cliente espera una respuesta JSON (Accept, XHR, Content-Type o ruta /api/*).
   *
   * @return bool
   */
  public function wantsJson(): bool
  {
    $accept = strtolower((string)($this->header('Accept') ?? ''));
    if (str_contains($accept, 'application/json') || str_contains($accept, '+json')) {
      return true;
    }

    $xhr = strtolower((string)($this->header('X-Requested-With') ?? ''));
    if ($xhr === 'xmlhttprequest') {
      return true;
    }

    $contentType = strtolower((string)($this->header('Content-Type') ?? ''));
    if (str_contains($contentType, 'application/json')) {
      return true;
    }

    $path = $this->path();
    return $path === '/api' || str_starts_with($path, '/api/');
  }

  /**
   * Obtiene los metadatos de un archivo subido en $_FILES.
   *
   * @param string $key Nombre del campo de archivo.
   * @return array<string, mixed>|null
   */
  public function file(string $key): ?array
  {
    if (!isset($this->files[$key]) || !is_array($this->files[$key])) {
      return null;
    }
    return $this->files[$key];
  }

  /**
   * Obtiene la dirección IP real del cliente respetando TRUSTED_PROXIES.
   *
   * @return string
   */
  public function ip(): string
  {
    if (class_exists(SecurityModule::class) && $this->serverParams === $_SERVER) {
      return SecurityModule::resolveClientIp();
    }

    $remote = (string)($this->serverParams['REMOTE_ADDR'] ?? '');
    if ($remote !== '' && filter_var($remote, FILTER_VALIDATE_IP)) {
      return $remote;
    }

    return class_exists(SecurityModule::class)
      ? SecurityModule::resolveClientIp()
      : '127.0.0.1';
  }

  /**
   * Obtiene una cookie de la petición.
   *
   * @param string $key Nombre de la cookie.
   * @param mixed $default Valor por defecto.
   * @return mixed
   */
  public function cookie(string $key, mixed $default = null): mixed
  {
    return $this->cookies[$key] ?? $default;
  }

  /**
   * Parsea y almacena en caché los datos del cuerpo de la petición.
   *
   * @param bool $jsonOnly Si true, prioriza decodificación JSON incluso si $_POST existe vacío.
   * @return array<string, mixed>
   */
  private function parseBody(bool $jsonOnly): array
  {
    if (!$jsonOnly && $this->parsedBody !== null) {
      return $this->parsedBody;
    }

    if (!$jsonOnly && !empty($this->postParams)) {
      $this->parsedBody = $this->postParams;
      return $this->parsedBody;
    }

    $raw = $this->rawBody();
    if ($raw === '') {
      if (!$jsonOnly) {
        $this->parsedBody = [];
      }
      return [];
    }

    $contentType = strtolower((string)($this->header('Content-Type') ?? ''));
    if ($jsonOnly || str_contains($contentType, 'application/json')) {
      $decoded = json_decode($raw, true, 64);
      $result = is_array($decoded) ? $decoded : [];
      if (!$jsonOnly) {
        $this->parsedBody = $result;
      }
      return $result;
    }

    $parsed = [];
    parse_str($raw, $parsed);
    $this->parsedBody = is_array($parsed) ? $parsed : [];
    return $this->parsedBody;
  }

  /**
   * Extrae y normaliza cabeceras HTTP desde $serverParams.
   *
   * @return array<string, string>
   */
  private function resolveHeaders(): array
  {
    if ($this->headersCache !== null) {
      return $this->headersCache;
    }

    $headers = [];
    foreach ($this->serverParams as $key => $value) {
      if (!is_string($key) || (!is_string($value) && !is_numeric($value))) {
        continue;
      }
      if (str_starts_with($key, 'HTTP_')) {
        $name = strtolower(str_replace('_', '-', substr($key, 5)));
        $headers[$name] = (string)$value;
      } elseif ($key === 'CONTENT_TYPE') {
        $headers['content-type'] = (string)$value;
      } elseif ($key === 'CONTENT_LENGTH') {
        $headers['content-length'] = (string)$value;
      } elseif ($key === 'REDIRECT_HTTP_AUTHORIZATION' && !isset($headers['authorization'])) {
        $headers['authorization'] = (string)$value;
      }
    }

    $this->headersCache = $headers;
    return $this->headersCache;
  }
}
