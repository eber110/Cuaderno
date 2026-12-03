<?php

namespace Base\Module;

/**
 * Módulo para manejo de respuestas HTTP.
 * 
 * Proporciona utilidades para:
 * - Respuestas JSON
 * - Redirecciones con mensajes
 * - Manejo de errores de URL
 * 
 * @example
 * // Respuesta JSON
 * ResponseModule::json(['success' => true, 'data' => $result]);
 * 
 * // Redirección con mensaje
 * ResponseModule::redirect("/Dashboard", 'Guardado correctamente', 0);
 */
class ResponseModule
{
  /**
   * Modo retornable explícito sin `exit` para pruebas automatizadas (null = automático si APP_ENV === 'testing').
   */
  private static ?bool $explicitTestingMode = null;

  /**
   * Indica si en modo testing se debe lanzar una excepción controlada tras capturar la respuesta.
   */
  private static bool $testingThrow = false;

  /**
   * Última respuesta capturada durante el modo testing.
   *
   * @var array<string, mixed>|null
   */
  private static ?array $lastResponse = null;

  /**
   * Última directiva Cache-Control aplicada en la petición actual.
   */
  private static ?string $lastCacheControl = null;

  /**
   * Determina si el entorno actual corresponde explícitamente a pruebas (`testing`).
   *
   * @return bool
   */
  private static function isTestingEnvironment(): bool
  {
    if (class_exists(SecurityModule::class)) {
      return SecurityModule::resolveEnvironment() === 'testing';
    }

    $candidates = [
      $_ENV['APP_ENV'] ?? null,
      $_SERVER['APP_ENV'] ?? null,
      getenv('APP_ENV') !== false ? getenv('APP_ENV') : null,
      defined('APP_ENV') ? APP_ENV : null,
      defined('ENVIRONMENT') ? ENVIRONMENT : null,
    ];

    foreach ($candidates as $candidate) {
      if ($candidate !== null && in_array(strtolower(trim((string)$candidate)), ['testing', 'test'], true)) {
        return true;
      }
    }

    return false;
  }

  /**
   * Verifica si es seguro habilitar el modo retornable (solo entornos dev o testing; fail-closed en producción).
   *
   * @return bool
   */
  private static function canUseTestingMode(): bool
  {
    if (self::isTestingEnvironment()) {
      return true;
    }

    if (class_exists(SecurityModule::class)) {
      return SecurityModule::isDevelopment();
    }

    return defined('ENVIRONMENT')
      && in_array(strtolower(trim((string)ENVIRONMENT)), ['local', 'development', 'dev', 'testing', 'test'], true);
  }

  /**
   * Habilita o deshabilita el modo retornable sin `exit` para pruebas automatizadas.
   * En producción queda siempre deshabilitado (fail-closed).
   *
   * @param bool $enabled True para evitar `exit` y capturar la respuesta en memoria.
   * @param bool $throwException Si es true, lanza RuntimeException controlada tras capturar la respuesta.
   * @return void
   */
  public static function setTestingMode(bool $enabled, bool $throwException = false): void
  {
    if (!self::canUseTestingMode()) {
      self::$explicitTestingMode = false;
      self::$testingThrow = false;
      return;
    }

    self::$explicitTestingMode = $enabled;
    self::$testingThrow = $enabled && $throwException;
    if (!$enabled) {
      self::$lastResponse = null;
    }
  }

  /**
   * Indica si el modo retornable sin `exit` está activo actualmente.
   *
   * @return bool
   */
  public static function isTestingMode(): bool
  {
    if (!self::canUseTestingMode()) {
      return false;
    }

    if (self::$explicitTestingMode !== null) {
      return self::$explicitTestingMode;
    }

    return self::isTestingEnvironment();
  }

  /**
   * Devuelve la última respuesta capturada en modo testing.
   *
   * @return array<string, mixed>|null
   */
  public static function getLastResponse(): ?array
  {
    return self::$lastResponse;
  }

  /**
   * Reinicia el estado y la respuesta capturada del modo testing.
   *
   * @return void
   */
  public static function resetTestingState(): void
  {
    self::$explicitTestingMode = null;
    self::$testingThrow = false;
    self::$lastResponse = null;
    self::$lastCacheControl = null;
  }

  /**
   * Devuelve la última directiva Cache-Control emitida por ResponseModule.
   *
   * @return string|null
   */
  public static function getLastCacheControl(): ?string
  {
    return self::$lastCacheControl;
  }

  /**
   * Registra en memoria la respuesta emitida cuando el modo testing está activo.
   *
   * @param int $status Código HTTP de la respuesta.
   * @param array<string, string> $headers Cabeceras enviadas.
   * @param string $body Cuerpo serializado de la respuesta.
   * @param mixed $json Payload estructurado original si aplica.
   * @param string|null $redirect URL destino si es redirección.
   * @param string $type Tipo de respuesta (`json`, `redirect`, `text`, `content`).
   * @return void
   */
  private static function recordTestingResponse(
    int $status,
    array $headers,
    string $body,
    mixed $json = null,
    ?string $redirect = null,
    string $type = 'json'
  ): void {
    self::$lastResponse = [
      'status'   => $status,
      'headers'  => $headers,
      'body'     => $body,
      'json'     => $json,
      'redirect' => $redirect,
      'type'     => $type,
    ];
  }

  /**
   * Finaliza la respuesta respetando el modo testing sin `exit`.
   *
   * @param int $status Código HTTP de la respuesta.
   * @param string $body Contenido o mensaje asociado.
   * @return void
   */
  private static function finishResponse(int $status, string $body = ''): void
  {
    if (self::isTestingMode()) {
      if (self::$testingThrow) {
        throw new \RuntimeException($body !== '' ? $body : "HTTP Response {$status}", $status);
      }
      return;
    }

    exit;
  }

  /**
   * Envía una respuesta JSON.
   * 
   * @param mixed $data Datos a convertir a JSON.
   * @param int $status Código de estado HTTP.
   * @param array $headers Cabeceras adicionales.
   * @return void
   */
  public static function json(mixed $data, int $status = 200, array $headers = []): void
  {
    $isTesting = self::isTestingMode();
    Session::safeClose();

    if (!$isTesting) {
      while (ob_get_level() > 0) {
        ob_end_clean();
      }
    }

    $sentHeaders = ['Content-Type' => 'application/json; charset=utf-8'];
    foreach ($headers as $key => $value) {
      $sentHeaders[(string)$key] = (string)$value;
    }

    if (!headers_sent()) {
      http_response_code($status);
      header('Content-Type: application/json; charset=utf-8');
      foreach ($headers as $key => $value) {
        header("$key: $value");
      }
    }

    $flags = JSON_UNESCAPED_UNICODE;
    $isDev = class_exists(SecurityModule::class)
      ? SecurityModule::isDevelopment()
      : (defined('ENVIRONMENT') && in_array(strtolower(trim((string)ENVIRONMENT)), ['local', 'development', 'dev', 'testing', 'test'], true));
    if ($isDev) {
      $flags |= JSON_PRETTY_PRINT;
    }

    $jsonBody = (string)json_encode($data, $flags);

    if ($isTesting) {
      self::recordTestingResponse($status, $sentHeaders, $jsonBody, $data, null, 'json');
      self::finishResponse($status, $jsonBody);
      return;
    }

    echo $jsonBody;
    exit;
  }

  /**
   * Redirecciona a una URL con mensaje opcional vía query string o Session::flash().
   * 
   * @param string $route Ruta destino.
   * @param string|null $message Mensaje a mostrar.
   * @param int|null $type Tipo de mensaje: 0=success, 1=warning, 2=danger, null=error.
   * @param bool $useFlash Si es true, almacena el mensaje en sesión con Session::flash() sin exponerlo en la URL.
   * @return void
   */
  public static function redirect(string $route, ?string $message = null, ?int $type = null, bool $useFlash = false): void
  {
    $typeMap = [
      0 => 'success',
      1 => 'warning',
      2 => 'danger',
    ];

    $typeError = $typeMap[$type] ?? 'error';

    // Limpiar query string existente
    if (strpos($route, '?') !== false) {
      $route = substr($route, 0, strpos($route, '?'));
    }

    // Sanitizar ruta de destino evitando Open Redirect, CRLF injection y variantes protocol-relative (// o /\)
    $allowExternal = defined('ALLOW_EXTERNAL_REDIRECTS') && ALLOW_EXTERNAL_REDIRECTS === true;
    $route = class_exists(SecurityModule::class)
      ? SecurityModule::sanitizeRedirectUrl($route, $allowExternal)
      : '/' . ltrim(str_replace(["\r", "\n", "\0", '\\'], '', $route), '/');

    if ($route === '#' || $route === '') {
      $route = '/';
    }

    // Normalizar barras múltiples tras protocolo
    if (str_starts_with($route, 'http://') || str_starts_with($route, 'https://')) {
      $route = preg_replace('#(?<!:)//+#', '/', $route);
    } else {
      $route = '/' . ltrim($route, '/');
      $route = preg_replace('#(?<!:)//+#', '/', $route);
    }

    if ($message !== null && $useFlash) {
      Session::flash($typeError, $message);
    }

    Session::safeClose();

    $target = ($message === null || $useFlash)
      ? $route
      : ($route . '?' . $typeError . '=' . urlencode($message));

    if (!headers_sent()) {
      http_response_code(302);
      header('Location: ' . $target);
    }

    if (self::isTestingMode()) {
      self::recordTestingResponse(302, ['Location' => $target], '', null, $target, 'redirect');
      self::finishResponse(302, $target);
      return;
    }

    exit;
  }

  /**
   * Muestra errores o notificaciones recibidas por Session::flash() o por URL (query string).
   * 
   * @param string|null $cssClass Clase CSS para el contenedor.
   * @return void
   */
  public static function showError(?string $cssClass = null): void
  {
    $types = ['error', 'success', 'warning', 'danger'];
    $canReadFlash = session_status() === PHP_SESSION_ACTIVE || !empty($_COOKIE[session_name()]);

    foreach ($types as $type) {
      $rawMessage = null;
      if ($canReadFlash && Session::hasFlash($type)) {
        $flashVal = Session::getFlash($type);
        if (is_scalar($flashVal) && (string)$flashVal !== '') {
          $rawMessage = (string)$flashVal;
        }
      }

      if ($rawMessage === null && isset($_GET[$type])) {
        $rawMessage = (string)$_GET[$type];
      }

      if ($rawMessage !== null) {
        $message = htmlspecialchars($rawMessage, ENT_QUOTES, 'UTF-8');

        if ($cssClass === null) {
          echo $message;
        } else {
          $safeCssClass = htmlspecialchars($cssClass, ENT_QUOTES, 'UTF-8');
          echo '<div class="' . $safeCssClass . ' ' . $type . '">' . $message . '</div>';
        }

        return;
      }
    }
  }

  /**
   * Establece cabeceras para prevenir caché (política estricta no-store).
   *
   * @return void
   */
  public static function noCache(): void
  {
    $policy = 'no-store, no-cache, must-revalidate, max-age=0';
    self::$lastCacheControl = $policy;

    if (!headers_sent()) {
      header('Cache-Control: ' . $policy, true);
      header('Cache-Control: post-check=0, pre-check=0', false);
      header('Pragma: no-cache', true);
      header('Expires: Thu, 01 Jan 1970 00:00:00 GMT', true);
    }
  }

  /**
   * Establece cabeceras HTTP de caché pública compatibles con bfcache.
   * Si existe una sesión de usuario autenticada (salvo $allowAuthenticated = true),
   * degrada automáticamente a noCache() (fail-closed) para proteger datos privados.
   *
   * @param int $maxAge Segundos de vigencia en caché pública (0 = no-cache, must-revalidate).
   * @param bool $allowAuthenticated Si es true, omite la degradación automática aunque haya sesión activa.
   * @return void
   */
  public static function publicCache(int $maxAge = 0, bool $allowAuthenticated = false): void
  {
    $isAuthenticated = !$allowAuthenticated
      && class_exists(Session::class)
      && Session::session_active();

    if ($isAuthenticated) {
      self::noCache();
      return;
    }

    $ttl = max(0, $maxAge);
    $cacheHeader = $ttl > 0 ? "public, max-age={$ttl}" : 'no-cache, must-revalidate';
    self::$lastCacheControl = $cacheHeader;

    if (!headers_sent()) {
      if (function_exists('header_remove')) {
        @header_remove('Pragma');
        @header_remove('Expires');
      }
      header('Cache-Control: ' . $cacheHeader, true);
    }
  }

  /**
   * Establece cabeceras CORS delegando en CorsModule (fail-closed por defecto).
   *
   * Si `$origin` es null, aplica la política declarada en CorsConfiguration.php vía CorsModule::handle().
   * Si se especifica un origen o lista de orígenes, delega en CorsModule::apply().
   * 
   * @param string|array|null $origin Origen permitido, arreglo de orígenes, o null para usar configuración CORS segura.
   * @param array $methods Métodos permitidos.
   * @param array $headers Cabeceras permitidas.
   * @param bool $supportsCredentials Si permite credenciales (requiere origen explícito distinto de '*').
   * @param array $exposedHeaders Cabeceras expuestas al cliente.
   * @param int $maxAge Tiempo de caché del preflight en segundos.
   * @return void
   */
  public static function cors(
    string|array|null $origin = null,
    array $methods = ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS'],
    array $headers = ['Content-Type', 'Authorization', 'X-Requested-With'],
    bool $supportsCredentials = false,
    array $exposedHeaders = [],
    int $maxAge = 0
  ): void {
    if ($origin === null) {
      CorsModule::handle();
      return;
    }

    $allowedOrigins = is_array($origin) ? $origin : [trim($origin)];
    $allowedOrigins = array_values(array_filter(array_map('strval', $allowedOrigins), static fn(string $o): bool => $o !== ''));
    CorsModule::apply($allowedOrigins, $methods, $headers, $supportsCredentials, $exposedHeaders, $maxAge);
  }

  /**
   * Envía una respuesta de texto plano.
   * 
   * @param string $content Contenido a enviar.
   * @param int $status Código de estado HTTP.
   * @return void
   */
  public static function text(string $content, int $status = 200): void
  {
    $isTesting = self::isTestingMode();
    Session::safeClose();

    if (!headers_sent()) {
      http_response_code($status);
      header('Content-Type: text/plain; charset=utf-8');
    }

    if ($isTesting) {
      self::recordTestingResponse(
        $status,
        ['Content-Type' => 'text/plain; charset=utf-8'],
        $content,
        null,
        null,
        'text'
      );
      self::finishResponse($status, $content);
      return;
    }

    echo $content;
    exit;
  }

  /**
   * Envía una respuesta de error JSON.
   * 
   * @param string $message Mensaje de error.
   * @param int $status Código de estado HTTP.
   * @param array $details Detalles adicionales.
   * @return void
   */
  public static function error(string $message, int $status = 400, array $details = []): void
  {
    self::json([
      'success' => false,
      'error' => $message,
      'details' => $details
    ], $status);
  }

  /**
   * Envía una respuesta de éxito JSON.
   * 
   * @param mixed $data Datos a enviar.
   * @param string|null $message Mensaje de éxito.
   * @return void
   */
  public static function success(mixed $data = null, ?string $message = null): void
  {
    $response = ['success' => true];

    if ($message !== null) {
      $response['message'] = $message;
    }

    if ($data !== null) {
      $response['data'] = $data;
    }

    self::json($response);
  }

  /**
   * Envía una respuesta JSON inmediatamente y continúa la ejecución del script.
   * Ideal para procesar tareas pesadas en segundo plano.
   * 
   * @param mixed $data Datos a enviar.
   * @param int $status Código de estado HTTP.
   * @return void
   */
  public static function sendAndContinue(mixed $data, int $status = 200): void
  {
    $isTesting = self::isTestingMode();

    // Limpiamos buffers anteriores si existen (excepto en modo testing para preservar captura)
    if (!$isTesting && ob_get_level() > 0) {
      ob_end_clean();
    }

    if (!headers_sent()) {
      http_response_code($status);
      header('Content-Type: application/json; charset=utf-8');
    }

    // Renderizamos el JSON
    $json = (string)json_encode($data, JSON_UNESCAPED_UNICODE);

    // Liberar bloqueo de sesión y drenar entrada antes de finalizar la petición (mitigación CVE-2026-109619 / CVE-2026-129481 / CVE-2026-129289)
    Session::safeClose();
    if (class_exists(\Base\Module\Security\PhpRuntimeHardener::class)) {
      \Base\Module\Security\PhpRuntimeHardener::drainRequestInput();
    }

    if ($isTesting) {
      self::recordTestingResponse(
        $status,
        ['Content-Type' => 'application/json; charset=utf-8'],
        $json,
        $data,
        null,
        'json'
      );
      return;
    }

    // Forzamos el envío y cierre de conexión
    if (function_exists('fastcgi_finish_request')) {
      echo $json;
      fastcgi_finish_request();
    } else {
      // Fallback para Apache/CGI
      $size = strlen($json);
      if (!headers_sent()) {
        header("Content-Length: $size");
        header('Connection: close');
      }

      ob_start();
      echo $json; // Aseguramos que esté en el buffer
      ob_end_flush();
      flush();
    }
  }

  /**
   * Envía contenido (HTML, Texto, etc) inmediatamente y continúa la ejecución del script.
   * 
   * @param string $content Contenido a enviar.
   * @param string $contentType Tipo de contenido MIME (default: text/html).
   * @param int $status Código de estado HTTP.
   * @return void
   */
  public static function sendContent(string $content, string $contentType = 'text/html', int $status = 200): void
  {
    $isTesting = self::isTestingMode();

    // Limpiamos buffers anteriores si existen (excepto en modo testing para preservar captura)
    if (!$isTesting) {
      while (ob_get_level() > 0) {
        ob_end_clean();
      }
    }

    if (!headers_sent()) {
      http_response_code($status);
      header("Content-Type: $contentType; charset=utf-8");
    }

    // Liberar bloqueo de sesión y drenar entrada antes de finalizar la petición (mitigación CVE-2026-109619 / CVE-2026-129481 / CVE-2026-129289)
    Session::safeClose();
    if (class_exists(\Base\Module\Security\PhpRuntimeHardener::class)) {
      \Base\Module\Security\PhpRuntimeHardener::drainRequestInput();
    }

    if ($isTesting) {
      self::recordTestingResponse(
        $status,
        ['Content-Type' => "$contentType; charset=utf-8"],
        $content,
        null,
        null,
        'content'
      );
      return;
    }

    // Forzamos el envío y cierre de conexión
    if (function_exists('fastcgi_finish_request')) {
      echo $content;
      fastcgi_finish_request();
    } else {
      // Fallback para Apache/CGI
      // Calculamos tamaño ANTES de enviar nada
      $size = strlen($content);
      if (!headers_sent()) {
        header("Content-Length: $size");
        header('Connection: close');
      }

      // Enviamos el contenido y forzamos el flush
      ob_start();
      echo $content;
      ob_end_flush();
      flush();
    }
  }
}
