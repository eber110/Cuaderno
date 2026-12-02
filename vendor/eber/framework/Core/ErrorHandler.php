<?php

namespace Core;

use Base\Control\Control;
use Base\Module\SecurityModule;
use Base\Module\Session;

/**
 * Manejador de errores HTTP y excepciones.
 *
 * Gestiona la presentación de errores HTTP, registro de logs, negociación de contenido
 * (JSON para APIs/AJAX o HTML para navegadores), vista enriquecida de depuración en
 * desarrollo y modo retornable sin `exit` para pruebas automatizadas.
 */
class ErrorHandler
{
  /**
   * Indica si el modo testing sin exit está activado.
   */
  private static bool $testingMode = false;

  /**
   * Indica si en modo testing se debe lanzar una excepción controlada en lugar de solo retornar.
   */
  private static bool $testingThrow = false;

  /**
   * Última respuesta capturada en modo testing.
   *
   * @var array<string, mixed>|null
   */
  private static ?array $lastResponse = null;

  /**
   * Indica si estamos en desarrollo (fail-closed: retorna false si no hay entorno explícito dev/testing).
   */
  public static function isDev(): bool
  {
    if (class_exists('\\Base\\Module\\SecurityModule')) {
      return SecurityModule::isDevelopment();
    }
    if (!defined('ENVIRONMENT')) {
      return false;
    }
    $env = strtolower(trim((string)ENVIRONMENT));
    return in_array($env, ['dev', 'development', 'local', 'testing', 'test'], true);
  }

  /**
   * Determina si el entorno actual corresponde explícitamente a pruebas (`testing`).
   */
  public static function isTestingEnvironment(): bool
  {
    if (class_exists('\\Base\\Module\\SecurityModule')) {
      return SecurityModule::resolveEnvironment() === 'testing';
    }
    if (defined('APP_ENV') && strtolower(trim((string)APP_ENV)) === 'testing') {
      return true;
    }
    if (defined('ENVIRONMENT') && strtolower(trim((string)ENVIRONMENT)) === 'testing') {
      return true;
    }
    return false;
  }

  /**
   * Habilita o deshabilita el modo retornable sin `exit` para pruebas automatizadas (`APP_ENV === 'testing'` o dev).
   * En producción queda siempre deshabilitado (fail-closed).
   *
   * @param bool $enabled True para evitar `exit` al finalizar render().
   * @param bool $throwException Si es true, lanza RuntimeException controlada tras capturar la respuesta.
   * @return void
   */
  public static function setTestingMode(bool $enabled, bool $throwException = false): void
  {
    if (!self::isTestingEnvironment() && !self::isDev()) {
      self::$testingMode = false;
      self::$testingThrow = false;
      return;
    }
    self::$testingMode = $enabled;
    self::$testingThrow = $enabled && $throwException;
    if (!$enabled) {
      self::$lastResponse = null;
    }
  }

  /**
   * Indica si el modo retornable sin `exit` está activo.
   */
  public static function isTestingMode(): bool
  {
    return self::$testingMode && (self::isTestingEnvironment() || self::isDev());
  }

  /**
   * Devuelve la última respuesta capturada durante el modo testing.
   *
   * @return array<string, mixed>|null
   */
  public static function getLastResponse(): ?array
  {
    return self::$lastResponse;
  }

  /**
   * Reinicia el estado de pruebas del manejador de errores.
   */
  public static function resetTestingState(): void
  {
    self::$testingMode = false;
    self::$testingThrow = false;
    self::$lastResponse = null;
  }

  /**
   * Determina por negociación de contenido si la respuesta debe ser JSON.
   */
  private static function wantsJsonResponse(): bool
  {
    $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    if (str_contains($accept, 'application/json') || str_contains($accept, '+json')) {
      return true;
    }

    $xhr = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    if ($xhr === 'xmlhttprequest') {
      return true;
    }

    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($contentType, 'application/json')) {
      return true;
    }

    $rawUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $path = (string)(parse_url($rawUri, PHP_URL_PATH) ?? '/');
    $cleanPath = '/' . ltrim((string)(preg_replace('#(?<!:)//+#', '/', $path) ?? '/'), '/');
    return $cleanPath === '/api' || str_starts_with($cleanPath, '/api/');
  }

  /**
   * Registra un error en el log.
   */
  private static function log(int $code, string $message, array $context = []): void
  {
    $uri = (string)($_SERVER['REQUEST_URI'] ?? 'unknown');
    $ip = class_exists('\\Base\\Module\\SecurityModule')
      ? SecurityModule::resolveClientIp()
      : (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $method = (string)($_SERVER['REQUEST_METHOD'] ?? 'unknown');

    $logData = [
      'time' => date('Y-m-d H:i:s'),
      'code' => $code,
      'msg' => $message,
      'ip' => $ip,
      'url' => $uri,
      'method' => $method,
    ];

    if (!empty($context)) {
      $logData['context'] = $context;
    }

    error_log('[ErrorHandler] ' . json_encode($logData, JSON_UNESCAPED_SLASHES));

    // Registrar intrusión; incrementar contador de auto-baneo únicamente ante rutas sospechosas reales
    if (class_exists('\\Base\\Module\\SecurityModule')) {
      $isSuspicious = SecurityModule::isSuspiciousPath($uri);
      if ($code === 403 || $code === 405 || $isSuspicious) {
        \Base\Module\Security\IntrusionLogger::log(
          "HTTP Error {$code} ({$message})" . ($isSuspicious ? " [Ruta Sospechosa]" : ""),
          $logData,
          $isSuspicious
        );
      }
    }
  }

  /**
   * Finaliza el envío de la respuesta respetando el modo testing sin `exit`.
   *
   * @throws \RuntimeException Cuando está habilitado testingThrow.
   */
  private static function finishResponse(int $httpCode, string $message): void
  {
    if (self::isTestingMode()) {
      if (self::$testingThrow) {
        throw new \RuntimeException($message !== '' ? $message : "HTTP Error {$httpCode}", $httpCode);
      }
      return;
    }
    exit;
  }

  /**
   * Emite una respuesta JSON estructurada para APIs y peticiones AJAX.
   */
  private static function renderJson(
    int $httpCode,
    int|string $errorCode,
    string $userMessage,
    ?\Throwable $exception = null
  ): void {
    if (!headers_sent()) {
      http_response_code($httpCode);
      header('Content-Type: application/json; charset=utf-8');
    }
    $_SERVER['REDIRECT_STATUS'] = (string)$httpCode;

    if (class_exists(Session::class)) {
      Session::safeClose();
    }

    $payload = [
      'success' => false,
      'status' => 'error',
      'code' => $httpCode,
      'error' => $errorCode,
      'message' => $userMessage,
    ];

    if (self::isDev() && $exception !== null) {
      $payload['debug'] = [
        'exception' => get_class($exception),
        'message' => $exception->getMessage(),
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
        'trace' => explode("\n", $exception->getTraceAsString()),
      ];
    }

    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    if (self::isDev()) {
      $flags |= JSON_PRETTY_PRINT;
    }

    $body = (string)json_encode($payload, $flags);
    self::$lastResponse = [
      'http_code' => $httpCode,
      'error_code' => $errorCode,
      'message' => $userMessage,
      'is_json' => true,
      'body' => $body,
    ];

    echo $body;
    self::finishResponse($httpCode, $userMessage);
  }

  /**
   * Renderiza la página de error con negociación de contenido y soporte dev/testing.
   */
  private static function render(
    int $httpCode,
    string $errorFile,
    string $title,
    string $description,
    array $data = [],
    ?\Throwable $exception = null
  ): void {
    if (self::wantsJsonResponse()) {
      $errCode = $data[1] ?? $httpCode;
      $plainMsg = html_entity_decode(strip_tags((string)($data[2] ?? $description)), ENT_QUOTES, 'UTF-8');
      self::renderJson($httpCode, $errCode, $plainMsg, $exception);
      return;
    }

    if (!headers_sent()) {
      http_response_code($httpCode);
    }
    $_SERVER['REDIRECT_STATUS'] = (string)$httpCode;

    if (class_exists('\Base\Module\SeoModule')) {
      \Base\Module\SeoModule::setMetaDescription($description);
      \Base\Module\SeoModule::setTitle($title);
    }
    if (class_exists(Session::class)) {
      Session::safeClose();
    }

    if ($exception !== null && self::isDev()) {
      $body = self::renderDevExceptionHtml($httpCode, $exception);
    } else {
      $control = new Control();
      $body = (string)$control->pag_error($errorFile, $data);
    }

    self::$lastResponse = [
      'http_code' => $httpCode,
      'error_code' => $data[1] ?? $httpCode,
      'message' => $description,
      'is_json' => false,
      'body' => $body,
    ];

    echo $body;
    self::finishResponse($httpCode, $description);
  }

  /**
   * Maneja cualquier excepción o error Throwable aplicando negociación JSON o vista enriquecida en desarrollo.
   *
   * @param \Throwable $exception Excepción capturada.
   * @param int $httpCode Código HTTP asociado (por defecto 500).
   * @return void
   */
  public static function handleException(\Throwable $exception, int $httpCode = 500): void
  {
    self::handle500($exception->getMessage(), true, $exception, $httpCode);
  }

  /**
   * Resuelve textos, botón, icono y vista personalizada de error desde SecurityPolicy si existe configuración.
   *
   * @return array{errorFile: string, title: string, description: string, messageHtml: string, buttonText: string, buttonUrl: string, icon: string}
   */
  private static function resolveConfiguredErrorPage(
    int $httpCode,
    string $defaultTitle,
    string $defaultDesc,
    string $defaultMessageHtml,
    string $defaultButtonText,
    string $defaultButtonUrl,
    string $defaultIcon = ''
  ): array {
    $resolved = [
      'errorFile'   => 'HandlerError',
      'title'       => $defaultTitle,
      'description' => $defaultDesc,
      'messageHtml' => $defaultMessageHtml,
      'buttonText'  => $defaultButtonText,
      'buttonUrl'   => $defaultButtonUrl,
      'icon'        => $defaultIcon,
    ];

    if (!class_exists(\Base\Module\Security\SecurityPolicy::class)) {
      return $resolved;
    }

    $cfg = \Base\Module\Security\SecurityPolicy::getErrorPage($httpCode);
    if (!is_array($cfg)) {
      return $resolved;
    }

    if (!empty($cfg['title'])) {
      $resolved['title'] = (string)$cfg['title'];
    }
    if (!empty($cfg['message'])) {
      $resolved['description'] = (string)$cfg['message'];
      $resolved['messageHtml'] = htmlspecialchars((string)$cfg['message'], ENT_QUOTES, 'UTF-8');
    }
    if (!empty($cfg['button_text'])) {
      $resolved['buttonText'] = (string)$cfg['button_text'];
    }
    if (!empty($cfg['button_url'])) {
      $resolved['buttonUrl'] = (string)$cfg['button_url'];
    }
    if (!empty($cfg['icon'])) {
      $resolved['icon'] = (string)$cfg['icon'];
    }
    if (!empty($cfg['custom_view'])) {
      $viewName = (string)$cfg['custom_view'];
      $errorDir = defined('ROUTE_ERROR_VIEW')
        ? rtrim(str_replace('\\', '/', (string)ROUTE_ERROR_VIEW), '/')
        : (defined('ROOT_PATH') ? ROOT_PATH . '/App/errorViews' : '');
      if ($errorDir !== '' && is_file($errorDir . '/' . $viewName . '.php')) {
        $resolved['errorFile'] = $viewName;
      }
    }

    return $resolved;
  }

  /**
   * Error 404 - No Encontrado.
   */
  public static function handle404(): void
  {
    self::log(404, 'Página no encontrada', [
      'referrer' => $_SERVER['HTTP_REFERER'] ?? 'direct'
    ]);

    $title = function_exists('__') ? __('global.errors.404_title') : 'Error 404 - No Encontrado';
    $desc = function_exists('__') ? __('global.errors.404_desc') : 'La página que buscas no existe en esta aplicación.';
    $btn = function_exists('__') ? __('global.back_home') : 'Volver al Inicio';
    $homeLink = function_exists('langUrl') ? langUrl('/') : (defined('LINK') ? LINK : '/');

    $cfg = self::resolveConfiguredErrorPage(404, $title, $desc, htmlspecialchars($desc, ENT_QUOTES, 'UTF-8'), $btn, $homeLink, '');

    self::render(
      404,
      $cfg['errorFile'],
      $cfg['title'],
      $cfg['description'],
      [404, '404', $cfg['messageHtml'], $cfg['buttonUrl'], $cfg['buttonText'], $cfg['icon']]
    );
  }

  /**
   * Error 405 - Método No Permitido.
   */
  public static function handle405(string $allowedMethods = ''): void
  {
    self::log(405, 'Método no permitido', [
      'request_method' => $_SERVER['REQUEST_METHOD'] ?? '',
      'allowed' => $allowedMethods
    ]);

    if ($allowedMethods && !headers_sent()) {
      header("Allow: {$allowedMethods}");
    }

    $reqMethod = (string)($_SERVER['REQUEST_METHOD'] ?? 'desconocido');
    if (function_exists('__')) {
      $message = __('global.errors.405_method', ['method' => $reqMethod]);
      if ($allowedMethods) {
        $message .= ' ' . __('global.errors.405_allowed', ['methods' => $allowedMethods]);
      }
    } else {
      $message = 'El método ' . htmlspecialchars($reqMethod, ENT_QUOTES, 'UTF-8') . ' no está permitido.';
      if ($allowedMethods) {
        $message .= ' Métodos permitidos: ' . htmlspecialchars($allowedMethods, ENT_QUOTES, 'UTF-8');
      }
    }

    $title = function_exists('__') ? __('global.errors.405_title') : 'Error 405 - Método No Permitido';
    $desc = function_exists('__') ? __('global.errors.405_desc') : 'El método solicitado no está permitido para esta URI.';
    $btn = function_exists('__') ? __('global.back') : 'Volver';

    $cfg = self::resolveConfiguredErrorPage(405, $title, $desc, $message, $btn, '', '');

    self::render(
      405,
      $cfg['errorFile'],
      $cfg['title'],
      $cfg['description'],
      [405, 'METHOD_NOT_ALLOWED', $cfg['messageHtml'], $cfg['buttonUrl'], $cfg['buttonText'], $cfg['icon']]
    );
  }

  /**
   * Error 500 - Error Interno.
   *
   * @param string $message Mensaje de error interno.
   * @param bool $showDetails Si se deben mostrar detalles en entorno de desarrollo.
   * @param \Throwable|null $exception Excepción opcional para vista enriquecida en dev/JSON debug.
   * @param int $httpCode Código HTTP (500 por defecto).
   */
  public static function handle500(
    string $message = '',
    bool $showDetails = false,
    ?\Throwable $exception = null,
    int $httpCode = 500
  ): void {
    $traceContext = [];
    if (self::isDev()) {
      $traceContext = $exception !== null
        ? $exception->getTraceAsString()
        : debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5);
    }

    self::log($httpCode, $message ?: 'Error interno del servidor', [
      'trace' => $traceContext,
    ]);

    $defaultUserMsg = function_exists('__')
      ? __('global.errors.500_user')
      : 'Lo sentimos, algo salió mal. Estamos trabajando para solucionarlo.';

    $userMessage = (self::isDev() && $showDetails && $message !== '')
      ? htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
      : htmlspecialchars($defaultUserMsg, ENT_QUOTES, 'UTF-8');

    $title = function_exists('__') ? __('global.errors.500_title') : 'Error 500 - Error del Servidor';
    $desc = function_exists('__') ? __('global.errors.500_desc') : 'Error interno del servidor.';
    $btn = function_exists('__') ? __('global.back') : 'Volver';

    $cfg = self::resolveConfiguredErrorPage($httpCode, $title, $desc, $userMessage, $btn, '', '');
    $finalMsgHtml = (self::isDev() && $showDetails && $message !== '') ? $userMessage : $cfg['messageHtml'];

    self::render(
      $httpCode,
      $cfg['errorFile'],
      $cfg['title'],
      $cfg['description'],
      [$httpCode, 'INTERNAL_SERVER_ERROR', $finalMsgHtml, $cfg['buttonUrl'], $cfg['buttonText'], $cfg['icon']],
      $exception
    );
  }

  /**
   * Error 403 - Prohibido.
   */
  public static function handle403(string $message = ''): void
  {
    if ($message === '') {
      $message = function_exists('__')
        ? __('global.errors.403_desc')
        : 'No tienes permiso para acceder a este recurso.';
    }

    self::log(403, $message);

    $title = function_exists('__') ? __('global.errors.403_title') : 'Error 403 - Acceso Prohibido';
    $btn = function_exists('__') ? __('global.back') : 'Volver';
    $cfg = self::resolveConfiguredErrorPage(403, $title, $message, htmlspecialchars($message, ENT_QUOTES, 'UTF-8'), $btn, '', '');

    self::render(
      403,
      $cfg['errorFile'],
      $cfg['title'],
      $cfg['description'],
      [403, 'FORBIDDEN', $cfg['messageHtml'], $cfg['buttonUrl'], $cfg['buttonText'], $cfg['icon']]
    );
  }

  /**
   * Error 401 - No Autorizado.
   */
  public static function handle401(string $message = ''): void
  {
    if ($message === '') {
      $message = function_exists('__')
        ? __('global.errors.401_desc')
        : 'Debes iniciar sesión para acceder.';
    }

    self::log(401, $message);

    $title = function_exists('__') ? __('global.errors.401_title') : 'Error 401 - No Autorizado';
    $btn = function_exists('__') ? __('global.login') : 'Iniciar Sesión';
    $loginUrl = function_exists('langUrl') ? langUrl('/login') : (defined('LINK') ? LINK . 'login' : '/login');
    $cfg = self::resolveConfiguredErrorPage(401, $title, $message, htmlspecialchars($message, ENT_QUOTES, 'UTF-8'), $btn, $loginUrl, '');

    self::render(
      401,
      $cfg['errorFile'],
      $cfg['title'],
      $cfg['description'],
      [401, 'UNAUTHORIZED', $cfg['messageHtml'], $cfg['buttonUrl'], $cfg['buttonText'], $cfg['icon']]
    );
  }

  /**
   * Error personalizado.
   *
   * @param int $http Código HTTP.
   * @param int|string $code Código de error interno.
   * @param string $message Mensaje para el usuario.
   * @param string $redirect URL de redirección (opcional).
   * @param string $buttonText Texto del botón.
   * @param string $svg Icono SVG (opcional).
   */
  public static function handleCode(
    int $http,
    int|string $code,
    string $message,
    string $redirect = '',
    string $buttonText = '',
    string $svg = ''
  ): void {
    if ($buttonText === '') {
      $buttonText = function_exists('__') ? __('global.leave') : 'Salir de aquí';
    }

    self::log($http, $message, [
      'code' => $code,
      'redirect' => $redirect
    ]);

    $errorPrefix = function_exists('__') ? __('global.errors.title') : 'Error';
    $cfg = self::resolveConfiguredErrorPage($http, "{$errorPrefix} {$code}", $message, htmlspecialchars($message, ENT_QUOTES, 'UTF-8'), $buttonText, $redirect, $svg);

    self::render(
      $http,
      $cfg['errorFile'],
      $cfg['title'],
      $cfg['description'],
      [$http, $code, $cfg['messageHtml'], $cfg['buttonUrl'], $cfg['buttonText'], $cfg['icon']]
    );
  }

  /**
   * Solo establece el código HTTP sin renderizar.
   *
   * @param int $http Código HTTP.
   * @return string Código como string.
   */
  public static function setHttpCode(int $http): string
  {
    if (!headers_sent()) {
      http_response_code($http);
    }
    return $_SERVER['REDIRECT_STATUS'] = (string)$http;
  }

  /**
   * Construye la vista HTML enriquecida de excepción para entornos locales/desarrollo.
   */
  private static function renderDevExceptionHtml(int $httpCode, \Throwable $exception): string
  {
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $exClass = $esc(get_class($exception));
    $exMsg = $esc($exception->getMessage());
    $exFile = $esc($exception->getFile());
    $exLine = $exception->getLine();

    // Fragmento de código fuente (+/- 8 líneas)
    $snippetHtml = '';
    $filePath = $exception->getFile();
    if (is_file($filePath) && is_readable($filePath)) {
      $lines = @file($filePath, FILE_IGNORE_NEW_LINES);
      if (is_array($lines)) {
        $start = max(1, $exLine - 8);
        $end = min(count($lines), $exLine + 8);
        for ($ln = $start; $ln <= $end; $ln++) {
          $codeLine = $esc((string)($lines[$ln - 1] ?? ''));
          $isErrLine = ($ln === $exLine);
          $rowStyle = $isErrLine
            ? 'background:rgba(239,68,68,0.22);border-left:3px solid #ef4444;color:#fecaca;'
            : 'color:#cbd5e1;';
          $snippetHtml .= '<div style="display:flex;gap:12px;padding:2px 10px;' . $rowStyle . '">'
            . '<span style="min-width:42px;text-align:right;color:#64748b;user-select:none;">' . $ln . '</span>'
            . '<code style="white-space:pre;font-family:ui-monospace,Consolas,monospace;">' . ($codeLine === '' ? ' ' : $codeLine) . '</code>'
            . '</div>';
        }
      }
    }

    // Stack trace
    $traceHtml = '';
    foreach ($exception->getTrace() as $idx => $frame) {
      $frameFile = $esc((string)($frame['file'] ?? '[interno]'));
      $frameLine = isset($frame['line']) ? ':' . (int)$frame['line'] : '';
      $frameCall = '';
      if (!empty($frame['class'])) {
        $frameCall .= (string)$frame['class'] . (string)($frame['type'] ?? '->');
      }
      $frameCall .= (string)($frame['function'] ?? '');
      $traceHtml .= '<li style="padding:8px 12px;border-bottom:1px solid #1e293b;">'
        . '<div style="color:#f8fafc;font-weight:600;">#' . (int)$idx . ' ' . $esc($frameCall) . '()</div>'
        . '<div style="color:#94a3b8;font-size:12px;margin-top:2px;">' . $frameFile . $esc($frameLine) . '</div>'
        . '</li>';
    }

    // Contexto de request sanitizado
    $method = $esc((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $uri = $esc((string)($_SERVER['REQUEST_URI'] ?? '/'));
    $ip = $esc(class_exists(SecurityModule::class) ? SecurityModule::resolveClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    $envName = $esc(class_exists(SecurityModule::class) ? SecurityModule::resolveEnvironment() : (defined('ENVIRONMENT') ? (string)ENVIRONMENT : 'development'));

    $sensitiveHeaders = ['authorization', 'cookie', 'set-cookie', 'x-csrf-token', 'x-xsrf-token', 'x-deploy-token', 'php-auth-pw'];
    $headersRows = '';
    foreach ($_SERVER as $k => $v) {
      if (!is_string($k) || (!is_string($v) && !is_numeric($v))) {
        continue;
      }
      if (str_starts_with($k, 'HTTP_') || in_array($k, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
        $hName = str_starts_with($k, 'HTTP_') ? strtolower(str_replace('_', '-', substr($k, 5))) : strtolower(str_replace('_', '-', $k));
        $hVal = in_array($hName, $sensitiveHeaders, true) ? '[REDACTED]' : (string)$v;
        $headersRows .= '<tr><td style="padding:4px 8px;color:#94a3b8;">' . $esc($hName) . '</td><td style="padding:4px 8px;color:#e2e8f0;word-break:break-all;">' . $esc($hVal) . '</td></tr>';
      }
    }

    $querySafe = [];
    foreach ($_GET as $qk => $qv) {
      $qkStr = (string)$qk;
      if (preg_match('/pass|token|secret|key|auth/i', $qkStr)) {
        $querySafe[$qkStr] = '[REDACTED]';
      } else {
        $querySafe[$qkStr] = $qv;
      }
    }
    $queryJson = $esc((string)json_encode($querySafe, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>HTTP {$httpCode} — {$exClass}</title>
</head>
<body style="margin:0;padding:24px;background:#0f172a;color:#e2e8f0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;line-height:1.5;">
  <div style="max-width:1100px;margin:0 auto;display:flex;flex-direction:column;gap:18px;">
    <section style="background:#1e293b;border:1px solid #ef4444;border-radius:10px;padding:20px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <span style="background:#ef4444;color:#fff;font-weight:700;padding:3px 10px;border-radius:6px;font-size:13px;">HTTP {$httpCode} · {$exClass}</span>
        <span style="color:#94a3b8;font-size:13px;">Entorno: {$envName} · PHP {$esc(PHP_VERSION)}</span>
      </div>
      <h1 style="margin:12px 0 8px;font-size:22px;color:#f8fafc;word-break:break-word;">{$exMsg}</h1>
      <div style="color:#cbd5e1;font-size:13px;font-family:ui-monospace,Consolas,monospace;">{$exFile}:{$exLine}</div>
    </section>

    <section style="background:#111827;border:1px solid #334155;border-radius:10px;overflow:hidden;">
      <div style="padding:10px 14px;background:#1e293b;font-weight:600;font-size:14px;">Fragmento de código fuente</div>
      <div style="padding:10px 0;overflow-x:auto;font-size:13px;">{$snippetHtml}</div>
    </section>

    <section style="background:#111827;border:1px solid #334155;border-radius:10px;overflow:hidden;">
      <div style="padding:10px 14px;background:#1e293b;font-weight:600;font-size:14px;">Stack Trace</div>
      <ul style="list-style:none;margin:0;padding:0;font-family:ui-monospace,Consolas,monospace;font-size:13px;">{$traceHtml}</ul>
    </section>

    <section style="background:#111827;border:1px solid #334155;border-radius:10px;overflow:hidden;">
      <div style="padding:10px 14px;background:#1e293b;font-weight:600;font-size:14px;">Contexto de Request</div>
      <div style="padding:12px 14px;font-size:13px;">
        <div style="margin-bottom:8px;"><strong>Petición:</strong> {$method} {$uri} · <strong>IP:</strong> {$ip}</div>
        <div style="margin-bottom:8px;"><strong>Query:</strong><pre style="margin:4px 0 0;padding:8px;background:#0f172a;border-radius:6px;overflow:auto;">{$queryJson}</pre></div>
        <table style="width:100%;border-collapse:collapse;font-family:ui-monospace,Consolas,monospace;font-size:12px;">{$headersRows}</table>
      </div>
    </section>
  </div>
</body>
</html>
HTML;
  }

  // ============================================
  // MÉTODOS LEGACY (compatibilidad hacia atrás)
  // ============================================

  /**
   * @deprecated Usar handleCode() directamente.
   */
  public static function handle_code($http, $code, $msg, $redirect = '', $textButton = '', $svg = ''): void
  {
    self::handleCode((int)$http, $code, $msg, $redirect, $textButton, $svg);
  }

  /**
   * @deprecated Usar setHttpCode() directamente.
   */
  public static function stateHttp($http): string
  {
    return self::setHttpCode((int)$http);
  }
}
