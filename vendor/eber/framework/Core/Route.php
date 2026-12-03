<?php

namespace Core;

use Exception;

/**
 * Clase Route
 *
 * Gestiona el registro, indexación O(1), nombres, recursos RESTful, políticas de caché pública
 * y despacho de rutas HTTP con soporte de inyección de dependencias vía Core\Container.
 *
 * @method static static public(int $maxAge = 0, bool $csrf = false) Marca el siguiente grupo o ruta como pública (habilita bfcache).
 * @method static public(int $maxAge = 0, bool $csrf = false) Marca la ruta o grupo actual como pública (habilita bfcache).
 */
class Route
{
  /**
   * Lista completa de rutas registradas (mantiene compatibilidad con Route::getRoutes()).
   *
   * @var array<int, array<string, mixed>>
   */
  private static array $routes = [];

  /**
   * Índice O(1) para rutas estáticas: [$method][$uri] => $routeIndex.
   *
   * @var array<string, array<string, int>>
   */
  private static array $staticRoutes = [];

  /**
   * Índice de rutas dinámicas por método HTTP: [$method][] => $routeIndex.
   *
   * @var array<string, array<int, int>>
   */
  private static array $dynamicRoutes = [];

  /**
   * Mapa O(1) de URIs estáticas hacia los métodos que aceptan: [$uri][$method] => true.
   *
   * @var array<string, array<string, bool>>
   */
  private static array $staticUris = [];

  /**
   * Mapa de rutas nombradas: [$name] => $routeIndex.
   *
   * @var array<string, int>
   */
  private static array $namedRoutes = [];

  /**
   * Índice en self::$routes de la ruta recién creada para encadenamiento ->name().
   */
  private ?int $lastRouteIndex = null;

  /**
   * Obtiene todas las rutas registradas.
   *
   * @return array<int, array<string, mixed>>
   */
  public static function getRoutes(): array
  {
    return self::$routes;
  }

  // Almacena los middlewares globales que se aplicarán a todas las rutas.
  private static array $globalMiddlewares = [];
  // Prefijo actual para las rutas (útil para agrupar rutas, ej. /admin)
  private static string $currentPrefix = '';
  // Grupo actual de middlewares
  private static array $currentMiddlewareGroup = [];
  // Middlewares a excluir para la siguiente ruta.
  private static array $excludeMiddlewareForNextRoute = [];
  // Middlewares pendientes para el siguiente grupo.
  private static array $pendingMiddlewares = [];
  // Prefijo pendiente para el siguiente grupo.
  private static string $pendingPrefix = '';
  // Política de caché pública activa para el grupo actual.
  private static ?array $currentPublicGroup = null;
  // Política de caché pública pendiente para la siguiente ruta o grupo.
  private static ?array $pendingPublic = null;
  // Ruta coincidente durante la ejecución de Route::run().
  private static ?array $currentRoute = null;

  // Constantes para los métodos HTTP para evitar errores tipográficos.
  private const METHOD_GET = 'GET';
  private const METHOD_POST = 'POST';
  private const METHOD_PUT = 'PUT';
  private const METHOD_PATCH = 'PATCH';
  private const METHOD_DELETE = 'DELETE';

  /**
   * Constructor privado/interno para instancias fluidas de registro.
   */
  public function __construct(?int $routeIndex = null)
  {
    $this->lastRouteIndex = $routeIndex;
  }

  /**
   * Agrega una ruta para el método GET.
   *
   * @param string $uri La URI de la ruta. Puede contener parámetros dinámicos (ej. /usuarios/:id).
   * @param array|callable|string $action El controlador y método a ejecutar, o una función anónima.
   * @param array $middlewares Middlewares específicos para esta ruta.
   * @return static
   */
  public static function get(string $uri, array|callable|string $action, array $middlewares = []): static
  {
    return self::addRoute(self::METHOD_GET, $uri, $action, $middlewares);
  }

  /**
   * Agrega una ruta para el método POST.
   *
   * @param string $uri
   * @param array|callable|string $action
   * @param array $middlewares
   * @return static
   */
  public static function post(string $uri, array|callable|string $action, array $middlewares = []): static
  {
    return self::addRoute(self::METHOD_POST, $uri, $action, $middlewares);
  }

  /**
   * Agrega una ruta para el método PUT.
   *
   * @param string $uri
   * @param array|callable|string $action
   * @param array $middlewares
   * @return static
   */
  public static function put(string $uri, array|callable|string $action, array $middlewares = []): static
  {
    return self::addRoute(self::METHOD_PUT, $uri, $action, $middlewares);
  }

  /**
   * Agrega una ruta para el método PATCH.
   *
   * @param string $uri
   * @param array|callable|string $action
   * @param array $middlewares
   * @return static
   */
  public static function patch(string $uri, array|callable|string $action, array $middlewares = []): static
  {
    return self::addRoute(self::METHOD_PATCH, $uri, $action, $middlewares);
  }

  /**
   * Agrega una ruta para el método DELETE.
   *
   * @param string $uri
   * @param array|callable|string $action
   * @param array $middlewares
   * @return static
   */
  public static function delete(string $uri, array|callable|string $action, array $middlewares = []): static
  {
    return self::addRoute(self::METHOD_DELETE, $uri, $action, $middlewares);
  }

  /**
   * Registra las 7 rutas RESTful estándar para un recurso web (index, create, store, show, edit, update, destroy).
   *
   * @param string $uri Recurso base (ej. 'users' o 'admin/posts').
   * @param string $controller Clase del controlador.
   * @param array $middlewares Middlewares opcionales compartidos por el recurso.
   * @return void
   */
  public static function resource(string $uri, string $controller, array $middlewares = []): void
  {
    self::registerResourceRoutes($uri, $controller, $middlewares, true);
  }

  /**
   * Registra las rutas RESTful para un recurso API sin vistas HTML de creación/edición (index, store, show, update, destroy).
   *
   * @param string $uri Recurso base (ej. 'users' o 'v1/posts').
   * @param string $controller Clase del controlador.
   * @param array $middlewares Middlewares opcionales compartidos por el recurso.
   * @return void
   */
  public static function apiResource(string $uri, string $controller, array $middlewares = []): void
  {
    self::registerResourceRoutes($uri, $controller, $middlewares, false);
  }

  /**
   * Registra internamente rutas RESTful compartiendo lógica entre resource() y apiResource().
   */
  private static function registerResourceRoutes(
    string $uri,
    string $controller,
    array $middlewares,
    bool $includeHtmlForms
  ): void {
    $clean = trim($uri, '/');
    $baseUri = $clean === '' ? '/' : '/' . $clean;
    $idUri = ($baseUri === '/' ? '' : $baseUri) . '/:id';
    $nameBase = $clean === '' ? 'resource' : str_replace('/', '.', $clean);

    self::get($baseUri, [$controller, 'index'], $middlewares)->name("{$nameBase}.index");
    if ($includeHtmlForms) {
      self::get(($baseUri === '/' ? '' : $baseUri) . '/create', [$controller, 'create'], $middlewares)->name("{$nameBase}.create");
    }
    self::post($baseUri, [$controller, 'store'], $middlewares)->name("{$nameBase}.store");
    self::get($idUri, [$controller, 'show'], $middlewares)->name("{$nameBase}.show");
    if ($includeHtmlForms) {
      self::get($idUri . '/edit', [$controller, 'edit'], $middlewares)->name("{$nameBase}.edit");
    }
    self::put($idUri, [$controller, 'update'], $middlewares)->name("{$nameBase}.update");
    self::patch($idUri, [$controller, 'update'], $middlewares);
    self::delete($idUri, [$controller, 'destroy'], $middlewares)->name("{$nameBase}.destroy");
  }

  /**
   * Asigna un nombre único a la ruta recién registrada para generar URLs mediante route().
   *
   * @param string $name Nombre de la ruta (ej. 'users.show').
   * @return static
   */
  public function name(string $name): static
  {
    $cleanName = trim($name);
    if ($cleanName !== '' && $this->lastRouteIndex !== null && isset(self::$routes[$this->lastRouteIndex])) {
      self::$routes[$this->lastRouteIndex]['name'] = $cleanName;
      self::$namedRoutes[$cleanName] = $this->lastRouteIndex;
    }
    return $this;
  }

  /**
   * Interpreta los argumentos de ->public($maxAge, $csrf) / Route::public($maxAge, $csrf).
   *
   * @param array<int|string, mixed> $args Argumentos posicionales o nombrados.
   * @return array{enabled: bool, max_age: int, csrf: bool}
   */
  private static function parsePublicArgs(array $args): array
  {
    $rawMaxAge = $args['maxAge'] ?? ($args[0] ?? 0);
    $rawCsrf = $args['csrf'] ?? ($args[1] ?? false);

    return [
      'enabled' => true,
      'max_age' => max(0, (int)$rawMaxAge),
      'csrf'    => (bool)$rawCsrf,
    ];
  }

  /**
   * Sobrecarga de métodos de instancia para soportar ->public() en PHP 8 sin colisión con la palabra reservada.
   *
   * @param string $name Nombre del método invocado.
   * @param array<int|string, mixed> $arguments Argumentos recibidos.
   * @return mixed
   */
  public function __call(string $name, array $arguments): mixed
  {
    if ($name === 'public') {
      $cfg = self::parsePublicArgs($arguments);
      if ($this->lastRouteIndex !== null && isset(self::$routes[$this->lastRouteIndex])) {
        self::$routes[$this->lastRouteIndex]['public'] = true;
        self::$routes[$this->lastRouteIndex]['public_max_age'] = $cfg['max_age'];
        self::$routes[$this->lastRouteIndex]['public_csrf'] = $cfg['csrf'];
        return $this;
      }

      self::$pendingPublic = $cfg;
      return $this;
    }

    throw new \BadMethodCallException("Método Route::{$name}() no existe.");
  }

  /**
   * Sobrecarga estática para soportar Route::public() en grupos o rutas individuales.
   *
   * @param string $name Nombre del método estático invocado.
   * @param array<int|string, mixed> $arguments Argumentos recibidos.
   * @return mixed
   */
  public static function __callStatic(string $name, array $arguments): mixed
  {
    if ($name === 'public') {
      self::$pendingPublic = self::parsePublicArgs($arguments);
      return new static();
    }

    throw new \BadMethodCallException("Método estático Route::{$name}() no existe.");
  }

  /**
   * Devuelve la entrada de la ruta actualmente despachada, o null si no se está ejecutando una ruta.
   *
   * @return array<string, mixed>|null
   */
  public static function current(): ?array
  {
    return self::$currentRoute;
  }

  /**
   * Indica si la ruta actual fue declarada como pública mediante ->public().
   *
   * @return bool
   */
  public static function isCurrentPublic(): bool
  {
    return !empty(self::$currentRoute['public']);
  }

  /**
   * Determina si las vistas deben emitir <meta name="csrf-token"> en la petición actual.
   * En rutas públicas sin sesión previa ni bandera csrf:true se omite para evitar iniciar sesión PHP anónima.
   *
   * @return bool
   */
  public static function shouldRenderCsrfMeta(): bool
  {
    if (self::$currentRoute === null || empty(self::$currentRoute['public'])) {
      return true;
    }

    if (!empty(self::$currentRoute['public_csrf'])) {
      return true;
    }

    if (class_exists(\Base\Module\Session::class)) {
      return \Base\Module\Session::isStarted() || \Base\Module\Session::hasSessionCookie();
    }

    return session_status() === PHP_SESSION_ACTIVE;
  }

  /**
   * Aplica la política HTTP Cache-Control correspondiente a la ruta coincidente.
   *
   * @param array<string, mixed> $route Entrada de ruta resuelta.
   * @return void
   */
  private static function applyCachePolicy(array $route): void
  {
    if (!class_exists(\Base\Module\ResponseModule::class)) {
      return;
    }

    if (!empty($route['public'])) {
      $maxAge = max(0, (int)($route['public_max_age'] ?? 0));
      \Base\Module\ResponseModule::publicCache($maxAge);
      return;
    }

    \Base\Module\ResponseModule::noCache();
  }

  /**
   * Verifica si existe una ruta nombrada registrada.
   *
   * @param string $name Nombre de la ruta.
   * @return bool
   */
  public static function hasNamedRoute(string $name): bool
  {
    return isset(self::$namedRoutes[$name]);
  }

  /**
   * Genera la URL correspondiente a una ruta nombrada sustituyendo sus parámetros dinámicos.
   *
   * @param string $name Nombre de la ruta (ej. 'users.show').
   * @param array<int|string, mixed> $params Parámetros de ruta o query string adicional.
   * @param bool $absolute Si es true, antepone DOMAIN cuando está definido.
   * @return string URL generada.
   * @throws \InvalidArgumentException Si la ruta no existe o falta un parámetro requerido.
   */
  public static function route(string $name, array $params = [], bool $absolute = false): string
  {
    if (!isset(self::$namedRoutes[$name])) {
      throw new \InvalidArgumentException("Ruta nombrada '{$name}' no encontrada.");
    }

    $index = self::$namedRoutes[$name];
    $uri = (string)(self::$routes[$index]['uri'] ?? '/');
    $remaining = $params;
    $positionalIndex = 0;

    $resolved = preg_replace_callback(
      '/(?::([a-zA-Z0-9_]+)|\{([a-zA-Z0-9_]+)\})/',
      static function (array $match) use (&$remaining, &$positionalIndex, $name): string {
        $paramName = $match[1] !== '' ? $match[1] : $match[2];
        if (array_key_exists($paramName, $remaining)) {
          $val = $remaining[$paramName];
          unset($remaining[$paramName]);
          return rawurlencode((string)$val);
        }
        if (array_key_exists($positionalIndex, $remaining)) {
          $val = $remaining[$positionalIndex];
          unset($remaining[$positionalIndex]);
          $positionalIndex++;
          return rawurlencode((string)$val);
        }
        throw new \InvalidArgumentException("Falta el parámetro requerido ':{$paramName}' para la ruta '{$name}'.");
      },
      $uri
    );

    $path = ($resolved !== null && $resolved !== '') ? $resolved : '/';
    $extraQuery = [];
    foreach ($remaining as $k => $v) {
      if (is_string($k) && $v !== null) {
        $extraQuery[$k] = $v;
      }
    }
    if (!empty($extraQuery)) {
      $path .= '?' . http_build_query($extraQuery);
    }

    if ($absolute && defined('DOMAIN')) {
      return rtrim((string)DOMAIN, '/') . '/' . ltrim($path, '/');
    }

    return $path;
  }

  /**
   * Método interno para agregar una ruta al array de rutas e indexarla en O(1)/dinámico.
   *
   * @param string $method Método HTTP (GET, POST, etc.).
   * @param string $uri URI de la ruta.
   * @param array|callable|string $action Acción a ejecutar.
   * @param array $routeSpecificMiddlewares Middlewares específicos de la ruta.
   * @return static
   */
  private static function addRoute(
    string $method,
    string $uri,
    array|callable|string $action,
    array $routeSpecificMiddlewares
  ): static {
    $processedUri = self::normalizeUri(self::$currentPrefix . '/' . ltrim($uri, '/'));
    $publicCfg = self::$pendingPublic ?? self::$currentPublicGroup;
    self::$pendingPublic = null;

    $entry = [
      'method'              => $method,
      'uri'                 => $processedUri,
      'action'              => $action,
      'middlewares'         => array_merge(self::$currentMiddlewareGroup, $routeSpecificMiddlewares),
      'exclude_middlewares' => self::$excludeMiddlewareForNextRoute,
      'name'                => null,
      'public'              => !empty($publicCfg['enabled']),
      'public_max_age'      => max(0, (int)($publicCfg['max_age'] ?? 0)),
      'public_csrf'         => !empty($publicCfg['csrf']),
    ];

    $index = self::indexRouteEntry($entry);
    self::$excludeMiddlewareForNextRoute = [];

    return new static($index);
  }

  /**
   * Normaliza una URI asegurando barra inicial y sin barras duplicadas ni barra final innecesaria.
   */
  private static function normalizeUri(string $uri): string
  {
    $clean = preg_replace('#(?<!:)//+#', '/', $uri) ?? '/';
    $clean = rtrim($clean, '/');
    if ($clean === '' || $clean === '/') {
      return '/';
    }
    $clean = '/' . ltrim($clean, '/');
    return preg_replace('#(?<!:)//+#', '/', $clean) ?? '/';
  }

  /**
   * Inserta y clasifica una entrada de ruta en los índices estático/dinámico/nombrado.
   *
   * @param array<string, mixed> $entry Entrada normalizada de ruta.
   * @return int Índice asignado en self::$routes.
   */
  private static function indexRouteEntry(array $entry): int
  {
    $index = count(self::$routes);
    self::$routes[] = $entry;

    $method = strtoupper((string)($entry['method'] ?? self::METHOD_GET));
    $uri = (string)($entry['uri'] ?? '/');
    $isDynamic = str_contains($uri, ':') || str_contains($uri, '{');

    if ($isDynamic) {
      self::$dynamicRoutes[$method][] = $index;
    } else {
      if (!isset(self::$staticRoutes[$method][$uri])) {
        self::$staticRoutes[$method][$uri] = $index;
      }
      self::$staticUris[$uri][$method] = true;
    }

    if (!empty($entry['name']) && is_string($entry['name'])) {
      self::$namedRoutes[$entry['name']] = $index;
    }

    return $index;
  }

  /**
   * Exporta las rutas registradas si todas son serializables (sin Closures) para Cache/routes.php.
   *
   * @return array<int, array<string, mixed>>|null Null si existe alguna ruta con Closure.
   */
  public static function exportSerializableRoutes(): ?array
  {
    $export = [];
    foreach (self::$routes as $route) {
      $action = $route['action'] ?? null;
      if ($action instanceof \Closure || is_object($action)) {
        return null;
      }
      if (is_array($action)) {
        foreach ($action as $part) {
          if ($part instanceof \Closure || is_object($part)) {
            return null;
          }
        }
      }
      $export[] = [
        'method'              => (string)($route['method'] ?? self::METHOD_GET),
        'uri'                 => (string)($route['uri'] ?? '/'),
        'action'              => $action,
        'middlewares'         => array_values((array)($route['middlewares'] ?? [])),
        'exclude_middlewares' => array_values((array)($route['exclude_middlewares'] ?? [])),
        'name'                => isset($route['name']) && is_string($route['name']) ? $route['name'] : null,
        'public'              => !empty($route['public']),
        'public_max_age'      => max(0, (int)($route['public_max_age'] ?? 0)),
        'public_csrf'         => !empty($route['public_csrf']),
      ];
    }
    return $export;
  }

  /**
   * Carga en O(n) una lista de rutas precompiladas desde Cache/routes.php reconstruyendo los índices.
   *
   * @param array<int, array<string, mixed>> $cachedRoutes Lista serializada de rutas.
   * @return void
   */
  public static function loadFromCache(array $cachedRoutes): void
  {
    self::$routes = [];
    self::$staticRoutes = [];
    self::$dynamicRoutes = [];
    self::$staticUris = [];
    self::$namedRoutes = [];

    foreach ($cachedRoutes as $entry) {
      if (!is_array($entry) || empty($entry['uri']) || !isset($entry['action'])) {
        continue;
      }
      $entry['method'] = strtoupper((string)($entry['method'] ?? self::METHOD_GET));
      $entry['uri'] = self::normalizeUri((string)$entry['uri']);
      $entry['middlewares'] = array_values((array)($entry['middlewares'] ?? []));
      $entry['exclude_middlewares'] = array_values((array)($entry['exclude_middlewares'] ?? []));
      $entry['name'] = isset($entry['name']) && is_string($entry['name']) ? $entry['name'] : null;
      $entry['public'] = !empty($entry['public']);
      $entry['public_max_age'] = max(0, (int)($entry['public_max_age'] ?? 0));
      $entry['public_csrf'] = !empty($entry['public_csrf']);
      self::indexRouteEntry($entry);
    }
  }

  /**
   * Agrupa rutas bajo un prefijo común y/o middlewares.
   *
   * @param callable $callback Función que define las rutas dentro del grupo.
   */
  public static function group(callable $callback): void
  {
    $previousPrefix = self::$currentPrefix;
    $previousMiddlewareGroup = self::$currentMiddlewareGroup;
    $previousPublicGroup = self::$currentPublicGroup;

    if (self::$pendingPrefix !== '') {
      self::$currentPrefix .= '/' . trim(self::$pendingPrefix, '/');
      self::$pendingPrefix = '';
    }

    self::$currentMiddlewareGroup = array_merge(self::$currentMiddlewareGroup, self::$pendingMiddlewares);
    self::$pendingMiddlewares = [];

    if (self::$pendingPublic !== null) {
      self::$currentPublicGroup = self::$pendingPublic;
      self::$pendingPublic = null;
    }

    try {
      call_user_func($callback);
    } finally {
      self::$currentPrefix = $previousPrefix;
      self::$currentMiddlewareGroup = $previousMiddlewareGroup;
      self::$currentPublicGroup = $previousPublicGroup;
    }
  }

  /**
   * Agrupa rutas localizadas bajo MULTILANG=true.
   *
   * @param callable $callback Función que define las rutas dentro del grupo localizado.
   * @return void
   */
  public static function localized(callable $callback): void
  {
    self::group($callback);
  }

  /**
   * Establece un prefijo para un grupo de rutas.
   *
   * @param string $prefix El prefijo para las URIs.
   * @return static
   */
  public static function prefix(string $prefix): static
  {
    self::$pendingPrefix .= '/' . trim($prefix, '/');
    return new static();
  }

  /**
   * Establece middlewares para un grupo de rutas.
   *
   * @param array $middlewares Array de nombres de clases de middleware.
   * @return static
   */
  public static function middleware(array $middlewares): static
  {
    self::$pendingMiddlewares = array_merge(self::$pendingMiddlewares, $middlewares);
    return new static();
  }

  /**
   * Especifica middlewares a excluir para la siguiente ruta que se defina.
   *
   * @param array $middlewares Array de nombres de clases de middleware a excluir.
   * @return static
   */
  public static function except(array $middlewares): static
  {
    self::$excludeMiddlewareForNextRoute = array_merge(self::$excludeMiddlewareForNextRoute, $middlewares);
    return new static();
  }

  /**
   * Excluye la siguiente ruta de la verificación automática CSRF (p. ej. webhooks externos firmados).
   */
  public static function withoutCsrf(): static
  {
    return self::except([\Base\Middleware\CsrfMiddleware::class]);
  }

  /**
   * Agrega middlewares globales que se aplicarán a todas las rutas.
   *
   * @param array $middlewares Array de nombres de clases de middleware.
   */
  public static function addGlobalMiddleware(array $middlewares): void
  {
    self::$globalMiddlewares = array_merge(self::$globalMiddlewares, $middlewares);
  }

  /**
   * Emite cabeceras HTTP de seguridad centralizadas para cualquier servidor.
   *
   * @return void
   */
  public static function sendSecurityHeaders(): void
  {
    if (headers_sent()) {
      return;
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), camera=(), microphone=()');

    $isHttps = class_exists(\Base\Module\SecurityModule::class) && \Base\Module\SecurityModule::isHttpsRequest();
    if ($isHttps) {
      header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    $rawCsp = defined('CSP_POLICY')
      ? CSP_POLICY
      : ($_ENV['CSP_POLICY'] ?? $_SERVER['CSP_POLICY'] ?? getenv('CSP_POLICY'));

    if ($rawCsp === false || $rawCsp === null || trim((string)$rawCsp) === '') {
      $csp = "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; font-src 'self' data: https:; connect-src 'self'; frame-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'";
      header('Content-Security-Policy: ' . $csp);
      return;
    }

    $cleanCsp = str_replace(["\r", "\n", "\0"], '', trim((string)$rawCsp));
    if (!in_array(strtolower($cleanCsp), ['false', 'off', 'disabled', '0'], true) && $cleanCsp !== '') {
      header('Content-Security-Policy: ' . $cleanCsp);
    }
  }

  /**
   * Procesa la solicitud actual, encuentra la ruta coincidente (O(1) para estáticas) y ejecuta la acción.
   *
   * @return mixed El resultado de la acción del controlador.
   */
  public static function run()
  {
    self::sendSecurityHeaders();

    $request = Request::capture();
    Container::getInstance()->instance(Request::class, $request);

    // Defensa temprana contra bloqueo de IPs y vectores PHP 2026
    if (class_exists('\Base\Module\Security\AccessBlocker')) {
      \Base\Module\Security\AccessBlocker::checkAndBlockRequest();
    }

    if (class_exists('\Base\Module\Security\PhpRuntimeHardener')) {
      $reqCheck = \Base\Module\Security\PhpRuntimeHardener::validateIncomingRequest();
      if (empty($reqCheck['ok'])) {
        unset($_POST['PHP_SESSION_UPLOAD_PROGRESS'], $_GET['PHP_SESSION_UPLOAD_PROGRESS'], $_REQUEST['PHP_SESSION_UPLOAD_PROGRESS']);
        if (!headers_sent()) {
          header('Connection: close');
        }
        if (class_exists('\Base\Module\SecurityModule')) {
          \Base\Module\SecurityModule::logIntrusion("Solicitud bloqueada ({$reqCheck['cve']}): {$reqCheck['reason']}");
        }
        $blockCode = (int)($reqCheck['code'] ?? 403);
        ErrorHandler::handleCode($blockCode, $blockCode, function_exists('__') ? __('global.errors.403_security') : 'Solicitud bloqueada por política de seguridad.');
        return null;
      }
    } elseif (
      isset($_POST['PHP_SESSION_UPLOAD_PROGRESS']) ||
      isset($_GET['PHP_SESSION_UPLOAD_PROGRESS']) ||
      isset($_COOKIE['PHP_SESSION_UPLOAD_PROGRESS'])
    ) {
      unset($_POST['PHP_SESSION_UPLOAD_PROGRESS'], $_GET['PHP_SESSION_UPLOAD_PROGRESS'], $_REQUEST['PHP_SESSION_UPLOAD_PROGRESS']);
      if (class_exists('\Base\Module\SecurityModule')) {
        \Base\Module\SecurityModule::logIntrusion('Intento de explotación de PHP_SESSION_UPLOAD_PROGRESS (CVE-2026-109619)');
      }
      ErrorHandler::handle403(function_exists('__') ? __('global.errors.403_security') : 'Solicitud bloqueada por política de seguridad.');
      return null;
    }

    // Detectar idioma en cascada y registrar ruta de cambio de idioma si MULTILANG está activo
    if (class_exists('\\Base\\Module\\LangModule')) {
      \Base\Module\LangModule::detect();
    }

    // Cargar rutas del proyecto si no se han registrado previamente
    if (empty(self::$routes) && defined('ROOT_PATH')) {
      $routeDir = ROOT_PATH . '/App/Route';
      if (is_dir($routeDir) && class_exists('\\Core\\ConfigLoader\\RouteLoader')) {
        \Core\ConfigLoader\RouteLoader::load($routeDir);
      }
    }

    // Asegurar que la ruta '/lang/:locale' esté disponible cuando MULTILANG=true
    if (class_exists('\\Base\\Module\\LangModule') && \Base\Module\LangModule::isMultilang()) {
      $hasLangRoute = false;
      foreach (self::$dynamicRoutes[self::METHOD_GET] ?? [] as $idx) {
        if ((self::$routes[$idx]['uri'] ?? '') === '/lang/:locale') {
          $hasLangRoute = true;
          break;
        }
      }
      if (!$hasLangRoute) {
        self::get('/lang/:locale', function (string $locale) {
          \Base\Module\LangModule::handleSwitchRoute($locale);
        });
      }
    }

    // Registrar herramientas internas de desarrollo del framework solo en entorno dev explícito (fail-closed)
    if (
      class_exists('\\Base\\Module\\SecurityModule')
      && \Base\Module\SecurityModule::isDevelopment()
      && class_exists('\\Base\\Studio\\StudioKernel')
    ) {
      \Base\Studio\StudioKernel::registerRoutes();
    }

    // Ejecutar CORS al inicio de la solicitud
    if (class_exists('\Base\Module\CorsModule')) {
      \Base\Module\CorsModule::handle();
    }

    $rawReqUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $uri = (string)(parse_url($rawReqUri, PHP_URL_PATH) ?? '/');
    $uri = preg_replace('#(?<!:)//+#', '/', $uri) ?? '/';
    $uri = trim($uri, '/');
    $uri = ($uri === '') ? '/' : '/' . $uri;

    if (class_exists('\\Base\\Module\\LangModule') && \Base\Module\LangModule::isMultilang()) {
      $extractedLocale = null;
      $strippedUri = \Base\Module\LangModule::stripLocalePrefix($uri, $extractedLocale);
      if ($extractedLocale !== null) {
        \Base\Module\LangModule::setLocale($extractedLocale, true);
        $uri = $strippedUri;
      }
    }

    // Política de seguridad de rutas y anti-scraping configurable desde Studio
    if (class_exists('\\Base\\Module\\Security\\SecurityPolicy')) {
      if (\Base\Module\Security\SecurityPolicy::isRouteBlocked($uri)) {
        ErrorHandler::handle403(function_exists('__') ? __('global.errors.403_security') : 'Ruta bloqueada por la política de seguridad.');
        return null;
      }
      $secPolicy = \Base\Module\Security\SecurityPolicy::load();
      if (!empty($secPolicy['anti_scraper_enabled']) && !str_starts_with($uri, '/_frame/') && class_exists('\\Base\\Module\\Security\\AntiScraper')) {
        $clientIp = class_exists('\\Base\\Module\\SecurityModule')
          ? \Base\Module\SecurityModule::resolveClientIp()
          : (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $rpm = max(5, (int)($secPolicy['anti_scraper_rpm'] ?? 60));
        if (\Base\Module\Security\AntiScraper::checkScrapingRateLimit($clientIp, $rpm)) {
          ErrorHandler::handleCode(429, 429, 'Demasiadas solicitudes. Intenta nuevamente en unos momentos.');
          return null;
        }
      }
    }

    // Integración SEO global: X-Robots-Tag y rutas automáticas /robots.txt + /sitemap.xml
    if (class_exists('\\Base\\Module\\SeoModule')) {
      $seoGlobalCfg = \Base\Module\SeoModule::loadGlobalConfig();
      if (!empty($seoGlobalCfg['no_index_routes']) && is_array($seoGlobalCfg['no_index_routes'])) {
        \Base\Module\SeoModule::noindex($seoGlobalCfg['no_index_routes']);
      }
      \Base\Module\SeoModule::applyHeaderIfMatch($uri);

      if (!empty($seoGlobalCfg['auto_routes_enabled'])) {
        if (!isset(self::$staticRoutes[self::METHOD_GET]['/robots.txt'])) {
          self::get('/robots.txt', static function (): string {
            if (!headers_sent()) {
              header('Content-Type: text/plain; charset=UTF-8');
            }
            return \Base\Module\SeoModule::buildRobotsTxt();
          })->public();
        }
        if (!isset(self::$staticRoutes[self::METHOD_GET]['/sitemap.xml'])) {
          self::get('/sitemap.xml', static function (): string {
            if (!headers_sent()) {
              header('Content-Type: application/xml; charset=UTF-8');
            }
            return \Base\Module\SeoModule::buildSitemapXml();
          })->public();
        }
      }
    }

    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? self::METHOD_GET));
    if ($method === self::METHOD_POST && isset($_POST['_method'])) {
      $submittedMethod = strtoupper($_POST['_method']);
      if (in_array($submittedMethod, [self::METHOD_PUT, self::METHOD_PATCH, self::METHOD_DELETE], true)) {
        $method = $submittedMethod;
      }
    }

    $lookupMethod = ($method === 'HEAD') ? self::METHOD_GET : $method;
    $matchedRoute = null;
    $params = [];

    // 1. Búsqueda O(1) en mapa de rutas estáticas para el método efectivo
    if (isset(self::$staticRoutes[$lookupMethod][$uri])) {
      $matchedRoute = self::$routes[self::$staticRoutes[$lookupMethod][$uri]];
    }

    // 2. Búsqueda en rutas dinámicas únicamente del método efectivo
    if ($matchedRoute === null && !empty(self::$dynamicRoutes[$lookupMethod])) {
      foreach (self::$dynamicRoutes[$lookupMethod] as $idx) {
        $route = self::$routes[$idx];
        if (self::matchUri($uri, $route['uri'], $params)) {
          $matchedRoute = $route;
          break;
        }
      }
    }

    if ($matchedRoute !== null) {
      self::$currentRoute = $matchedRoute;
      self::applyCachePolicy($matchedRoute);
      try {
        $effectiveGlobals = self::$globalMiddlewares;
        $csrfActive = defined('CSRF_PROTECTION') && (CSRF_PROTECTION === true || CSRF_PROTECTION === 'true' || CSRF_PROTECTION === 1 || CSRF_PROTECTION === '1');
        if ($csrfActive && class_exists('\\Base\\Middleware\\CsrfMiddleware') && !in_array('\\Base\\Middleware\\CsrfMiddleware', $effectiveGlobals, true) && !in_array(\Base\Middleware\CsrfMiddleware::class, $effectiveGlobals, true)) {
          array_unshift($effectiveGlobals, \Base\Middleware\CsrfMiddleware::class);
        }
        $allMiddlewares = array_merge($effectiveGlobals, $matchedRoute['middlewares']);
        $excludedMiddlewares = $matchedRoute['exclude_middlewares'] ?? [];
        $middlewaresToRun = array_diff($allMiddlewares, $excludedMiddlewares);

        $next = function ($requestData) use ($matchedRoute, $params) {
          return self::executeAction($matchedRoute['action'], $params, $requestData);
        };

        foreach (array_reverse($middlewaresToRun) as $middlewareClass) {
          if (!class_exists($middlewareClass)) {
            throw new Exception("Clase de Middleware no encontrada: {$middlewareClass}");
          }
          $middlewareInstance = Container::getInstance()->make($middlewareClass);
          if (!method_exists($middlewareInstance, 'handle')) {
            throw new Exception("Método 'handle' no encontrado en el Middleware: {$middlewareClass}");
          }
          $next = function ($requestData) use ($middlewareInstance, $next) {
            return $middlewareInstance->handle($requestData, $next);
          };
        }

        $requestData = in_array($method, [self::METHOD_GET, 'HEAD'], true) ? $_GET : self::getInputData();
        return $next($requestData);
      } catch (\Throwable $e) {
        if (class_exists(\Base\Module\Session::class)) {
          \Base\Module\Session::safeClose();
        }
        $isDev = class_exists(\Base\Module\SecurityModule::class) && \Base\Module\SecurityModule::isDevelopment();
        $logMessage = sprintf(
          '[Route::run] %s: %s en %s:%d',
          get_class($e),
          $e->getMessage(),
          $e->getFile(),
          $e->getLine()
        );
        if ($isDev) {
          $logMessage .= "\n" . $e->getTraceAsString();
        }
        error_log($logMessage);
        ErrorHandler::handle500($e->getMessage(), true, $e);
        return null;
      }
    }

    // 3. Detección rápida de 405 Method Not Allowed
    $allowedMethodsForUri = [];
    if (isset(self::$staticUris[$uri])) {
      $allowedMethodsForUri = array_keys(self::$staticUris[$uri]);
    }
    foreach (self::$dynamicRoutes as $dynMethod => $indices) {
      if ($dynMethod === $lookupMethod) {
        continue;
      }
      foreach ($indices as $idx) {
        $dummyParams = [];
        if (self::matchUri($uri, self::$routes[$idx]['uri'], $dummyParams)) {
          $allowedMethodsForUri[] = $dynMethod;
          break;
        }
      }
    }

    if (!empty($allowedMethodsForUri)) {
      $allowedMethods = array_values(array_unique($allowedMethodsForUri));
      if (in_array(self::METHOD_GET, $allowedMethods, true) && !in_array('HEAD', $allowedMethods, true)) {
        $allowedMethods[] = 'HEAD';
      }
      ErrorHandler::handle405(implode(', ', $allowedMethods));
    } else {
      ErrorHandler::handleCode(404, 404, function_exists('__') ? __('global.errors.404_desc') : 'Página no encontrada');
    }

    return null;
  }

  /**
   * Ejecuta la acción de la ruta resolviendo dependencias vía Core\Container.
   *
   * @param array|callable|string $action
   * @param array $params Parámetros extraídos de la URI.
   * @param mixed $requestData Datos de la solicitud (GET, POST, JSON, etc.).
   * @return mixed
   * @throws Exception Si el controlador o la acción no son válidos.
   */
  private static function executeAction(array|callable|string $action, array $params, mixed $requestData)
  {
    $container = Container::getInstance();
    $container->instance(Request::class, Request::current());

    if (is_callable($action)) {
      return $container->call($action, $params, $requestData, true);
    }

    if (is_array($action) && count($action) === 2) {
      $controllerClass = (string)$action[0];
      $methodName = (string)$action[1];

      if (!class_exists($controllerClass)) {
        throw new Exception("Controlador no encontrado: {$controllerClass}");
      }
      $controllerInstance = $container->make($controllerClass);
      if (!method_exists($controllerInstance, $methodName)) {
        throw new Exception("Método '{$methodName}' no encontrado en el controlador {$controllerClass}");
      }
      return $container->call([$controllerInstance, $methodName], $params, $requestData, true);
    }

    if (is_string($action) && str_contains($action, '@')) {
      [$controllerClass, $methodName] = explode('@', $action, 2);
      $controllerClass = trim($controllerClass);
      $methodName = trim($methodName);

      if (!class_exists($controllerClass)) {
        $namespacedClass = 'App\\Controllers\\' . $controllerClass;
        if (class_exists($namespacedClass)) {
          $controllerClass = $namespacedClass;
        } else {
          throw new Exception("Controlador no encontrado: {$controllerClass}");
        }
      }
      $controllerInstance = $container->make($controllerClass);
      if (!method_exists($controllerInstance, $methodName)) {
        throw new Exception("Método '{$methodName}' no encontrado en el controlador {$controllerClass}");
      }
      return $container->call([$controllerInstance, $methodName], $params, $requestData, true);
    }

    throw new Exception("Acción de ruta no válida.");
  }

  /**
   * Compara la URI solicitada con la URI de una ruta definida (soporta :param y {param}).
   *
   * @param string $currentUri La URI actual de la solicitud.
   * @param string $routeUri La URI de la ruta definida en el sistema.
   * @param array &$params Array donde se almacenarán los valores de los parámetros.
   * @return bool True si las URIs coinciden, false en caso contrario.
   */
  private static function matchUri(string $currentUri, string $routeUri, array &$params): bool
  {
    $params = [];
    if ($currentUri === '/' && $routeUri === '/') {
      return true;
    }

    $currentUriSegments = explode('/', trim($currentUri, '/'));
    $routeUriSegments = explode('/', trim($routeUri, '/'));

    if (count($currentUriSegments) !== count($routeUriSegments)) {
      return false;
    }

    foreach ($routeUriSegments as $key => $routeSegment) {
      $isParam = str_starts_with($routeSegment, ':')
        || (str_starts_with($routeSegment, '{') && str_ends_with($routeSegment, '}'));
      if ($isParam) {
        if (isset($currentUriSegments[$key]) && $currentUriSegments[$key] !== '') {
          $params[] = $currentUriSegments[$key];
        } else {
          return false;
        }
      } elseif (!isset($currentUriSegments[$key]) || $routeSegment !== $currentUriSegments[$key]) {
        return false;
      }
    }

    return true;
  }

  /**
   * Obtiene los datos de entrada crudos de la solicitud (para PUT, PATCH, DELETE).
   *
   * @return array|null Los datos decodificados o null si no hay datos.
   */
  public static function getInputData(): ?array
  {
    if (!empty($_POST)) {
      return $_POST;
    }

    $maxBytes = defined('MAX_INPUT_BYTES') ? (int)MAX_INPUT_BYTES : 10485760;
    if (class_exists(\Base\Module\Security\PhpRuntimeHardener::class)) {
      $bounded = \Base\Module\Security\PhpRuntimeHardener::readBoundedInput($maxBytes > 0 ? $maxBytes : null);
      if (empty($bounded['ok'])) {
        if (!empty($bounded['exceeded'])) {
          ErrorHandler::handleCode(413, 413, function_exists('__') ? __('global.errors.413_desc') : 'El cuerpo de la solicitud excede el tamaño máximo permitido.');
        }
        return null;
      }
      $dataJS = (string)($bounded['body'] ?? '');
    } else {
      $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
      if ($maxBytes > 0 && $contentLength > $maxBytes) {
        if (!headers_sent()) {
          header('Connection: close');
        }
        ErrorHandler::handleCode(413, 413, function_exists('__') ? __('global.errors.413_desc') : 'El cuerpo de la solicitud excede el tamaño máximo permitido.');
        return null;
      }

      $raw = ($maxBytes > 0)
        ? file_get_contents('php://input', false, null, 0, $maxBytes + 1)
        : file_get_contents('php://input');

      if ($raw === false) {
        return null;
      }

      if ($maxBytes > 0 && strlen($raw) > $maxBytes) {
        if (!headers_sent()) {
          header('Connection: close');
        }
        ErrorHandler::handleCode(413, 413, function_exists('__') ? __('global.errors.413_desc') : 'El cuerpo de la solicitud excede el tamaño máximo permitido.');
        return null;
      }
      $dataJS = $raw;
    }

    if ($dataJS === '') {
      return null;
    }

    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
      $decodedData = json_decode($dataJS, true, 64);
      return is_array($decodedData) ? $decodedData : null;
    }

    $parsedData = [];
    parse_str($dataJS, $parsedData);
    return $parsedData;
  }

  /**
   * Limpia todas las rutas, índices y nombres definidos. Útil para testing.
   */
  public static function reset(): void
  {
    self::$routes = [];
    self::$staticRoutes = [];
    self::$dynamicRoutes = [];
    self::$staticUris = [];
    self::$namedRoutes = [];
    self::$globalMiddlewares = [];
    self::$currentPrefix = '';
    self::$currentMiddlewareGroup = [];
    self::$excludeMiddlewareForNextRoute = [];
    self::$pendingMiddlewares = [];
    self::$pendingPrefix = '';
    self::$currentPublicGroup = null;
    self::$pendingPublic = null;
    self::$currentRoute = null;
    Request::setCurrent(null);
  }
}
