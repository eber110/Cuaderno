<?php

namespace Base\Module;

/**
 * Módulo para enviar datos POST a rutas internas sin formulario.
 * 
 * Permite enviar arrays de datos a rutas de la aplicación
 * de forma programática usando cURL.
 * 
 * @example
 * // Uso estático
 * HttpPostModule::postData(['nombre' => 'Juan', 'edad' => 25], '/mi-ruta');
 * 
 * // Uso como instancia
 * $enviar = new HttpPostModule();
 * $enviar->postData(['nombre' => 'Juan'], '/mi-ruta');
 */
class HttpPostModule
{
  /**
   * URL base de la aplicación.
   * @var string
   */
  private static ?string $baseUrl = null;

  /**
   * Obtiene la URL base de la aplicación.
   * 
   * @return string
   */
  private static function getBaseUrl(): string
  {
    if (self::$baseUrl !== null) {
      return rtrim(self::$baseUrl, '/');
    }

    if (defined('FORCE_DOMAIN') && !empty(FORCE_DOMAIN)) {
      $proto = SecurityModule::isHttpsRequest() ? 'https://' : 'http://';
      return $proto . trim((string)FORCE_DOMAIN, '/');
    }

    $appUrl = trim((string)($_ENV['APP_URL'] ?? $_SERVER['APP_URL'] ?? ''));
    if ($appUrl !== '' && preg_match('#^https?://[a-zA-Z0-9.\-:]+#i', $appUrl)) {
      return rtrim($appUrl, '/');
    }

    if (defined('DOMAIN') && !empty(DOMAIN)) {
      return rtrim((string)DOMAIN, '/');
    }

    return 'http://127.0.0.1';
  }

  /**
   * Envía datos POST a una ruta interna segura con TLS estricto y sin redirecciones automáticas.
   * 
   * @param array $data Array de datos a enviar.
   * @param string $route Ruta destino (ej: '/mi-ruta').
   * @param array $options Opciones adicionales ['timeout' => 30, 'headers' => [], 'baseUrl' => ...].
   * @return array ['success' => bool, 'response' => mixed, 'httpCode' => int, 'error' => string|null]
   */
  public static function postData(array $data, string $route, array $options = []): array
  {
    $timeout = (int)($options['timeout'] ?? 30);
    $headers = (array)($options['headers'] ?? []);

    // Validar ruta interna estricta evitando SSRF hacia esquemas/hosts arbitrarios
    $cleanRoute = str_replace(["\r", "\n", "\0"], '', trim($route));
    if (preg_match('#^(https?:)?//#i', $cleanRoute) || str_starts_with($cleanRoute, '/\\') || str_contains($cleanRoute, '\\')) {
      return [
        'success' => false,
        'response' => false,
        'httpCode' => 0,
        'error' => 'Ruta destino inválida para HttpPostModule'
      ];
    }

    $base = !empty($options['baseUrl']) ? rtrim((string)$options['baseUrl'], '/') : self::getBaseUrl();
    $rawUrl = $base . '/' . ltrim($cleanRoute, '/');
    $url = class_exists(\Base\Module\Security\SafeHttpClient::class)
      ? \Base\Module\Security\SafeHttpClient::normalizeUrl($rawUrl, false)
      : $rawUrl;

    if ($url === null) {
      return [
        'success' => false,
        'response' => false,
        'httpCode' => 0,
        'error' => 'URL destino inválida tras normalización de seguridad'
      ];
    }

    if (!class_exists(\Base\Module\Security\SafeHttpClient::class) && is_file(__DIR__ . '/Security/SafeHttpClient.php')) {
      require_once __DIR__ . '/Security/SafeHttpClient.php';
    }

    $parsedHost = strtolower(trim((string)(parse_url($url, PHP_URL_HOST) ?? ''), '[]'));
    $isLoopback = in_array($parsedHost, ['127.0.0.1', 'localhost', '::1'], true);
    $allowPrivateHosts = array_key_exists('allowPrivateHosts', $options)
      ? (bool)$options['allowPrivateHosts']
      : (empty($options['baseUrl']) || $isLoopback);

    $res = \Base\Module\Security\SafeHttpClient::request('POST', $url, [
      'body'              => http_build_query($data),
      'headers'           => array_merge(['Content-Type: application/x-www-form-urlencoded'], $headers),
      'timeout'           => max(1, $timeout),
      'connectTimeout'    => (int)($options['connectTimeout'] ?? 10),
      'requireHttps'      => (bool)($options['requireHttps'] ?? false),
      'allowPrivateHosts' => $allowPrivateHosts,
      'allowInsecureSsl'  => (bool)($options['allowInsecureSsl'] ?? false),
    ]);

    $httpCode = (int)($res['httpCode'] ?? 0);
    $ok = !empty($res['success']);
    return [
      'success'  => $ok,
      'response' => ($httpCode === 0 && !$ok) ? false : $res['body'],
      'httpCode' => $httpCode,
      'error'    => $ok ? null : ($res['error'] ?? null),
    ];
  }

  /**
   * Envía datos POST y retorna la respuesta decodificada como JSON.
   * 
   * @param array $data Array de datos a enviar.
   * @param string $route Ruta destino.
   * @param array $options Opciones adicionales.
   * @return array ['success' => bool, 'data' => mixed, 'httpCode' => int, 'error' => string|null]
   */
  public static function postDataJson(array $data, string $route, array $options = []): array
  {
    $result = self::postData($data, $route, $options);

    if ($result['success'] && !empty($result['response'])) {
      $decoded = json_decode($result['response'], true);
      $result['data'] = $decoded ?? $result['response'];
    } else {
      $result['data'] = null;
    }

    return $result;
  }

  /**
   * Envío simple - solo retorna true/false.
   * 
   * @param array $data Array de datos a enviar.
   * @param string $route Ruta destino.
   * @return bool
   * 
   * @example
   * if (HttpPostModule::enviar(['id' => 5], '/procesar')) {
   *     echo "Enviado!";
   * }
   */
  public static function enviar(array $data, string $route): bool
  {
    return self::postData($data, $route)['success'];
  }

  /**
   * Permite establecer una URL base personalizada.
   * 
   * @param string $url URL base.
   * @return void
   */
  public static function setBaseUrl(string $url): void
  {
    self::$baseUrl = rtrim($url, '/');
  }

  /**
   * Obtiene todos los datos de $_POST sanitizados (o un campo específico).
   *
   * @param string|null $key Clave opcional de $_POST.
   * @param mixed $default Valor por defecto si no existe la clave.
   * @param bool $stripTags Si es true, elimina etiquetas HTML.
   * @return mixed Array completo sanitizado o valor del campo.
   */
  public static function getPost(?string $key = null, mixed $default = null, bool $stripTags = false): mixed
  {
    if ($key !== null) {
      return SecurityModule::post($key, $default, $stripTags);
    }
    return SecurityModule::sanitizeArray($_POST ?? [], $stripTags);
  }
}
