<?php

namespace Base\Module;

/**
 * Módulo para manejo de CORS (Cross-Origin Resource Sharing).
 * 
 * Permite configurar y aplicar políticas de CORS de forma dinámica
 * y diferenciada para múltiples endpoints o microservicios.
 */
class CorsModule
{
  /**
   * Aplica la configuración de CORS a la respuesta HTTP actual.
   * Carga la configuración desde el proyecto local y evalúa el patrón de la ruta.
   * 
   * @return void
   */
  public static function handle(): void
  {
    $config = self::loadConfig();

    if (empty($config) || !($config['enabled'] ?? false)) {
      return;
    }

    // Obtener la URI de la solicitud actual
    $requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $requestUri = trim((string)$requestUri, '/');
    if ($requestUri === '') {
      $requestUri = '/';
    }

    // Buscar el primer patrón que coincida con la solicitud
    $activeConfig = null;
    $paths = $config['paths'] ?? [];

    foreach ($paths as $pattern => $settings) {
      if (self::matchesPattern((string)$pattern, $requestUri)) {
        $activeConfig = $settings;
        break;
      }
    }

    // Si no coincide con ningún patrón, no aplicamos cabeceras
    if (!is_array($activeConfig)) {
      return;
    }

    self::apply(
      (array)($activeConfig['allowed_origins'] ?? []),
      (array)($activeConfig['allowed_methods'] ?? ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS']),
      (array)($activeConfig['allowed_headers'] ?? ['Content-Type', 'Authorization', 'X-Requested-With']),
      (bool)($activeConfig['supports_credentials'] ?? false),
      (array)($activeConfig['exposed_headers'] ?? []),
      (int)($activeConfig['max_age'] ?? 0)
    );
  }

  /**
   * Aplica cabeceras CORS y maneja preflight OPTIONS para una política explícita.
   *
   * @param array $allowedOrigins Orígenes permitidos (o ['*']).
   * @param array $allowedMethods Métodos HTTP permitidos.
   * @param array $allowedHeaders Cabeceras HTTP permitidas.
   * @param bool $supportsCredentials Si permite credenciales (requiere origen explícito distinto de '*').
   * @param array $exposedHeaders Cabeceras expuestas al cliente.
   * @param int $maxAge Tiempo de caché del preflight en segundos.
   * @return void
   */
  public static function apply(
    array $allowedOrigins,
    array $allowedMethods = ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS'],
    array $allowedHeaders = ['Content-Type', 'Authorization', 'X-Requested-With'],
    bool $supportsCredentials = false,
    array $exposedHeaders = [],
    int $maxAge = 0
  ): void {
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    // Validar origen de forma estricta (fail-closed si no hay coincidencias)
    $selectedOrigin = null;
    if (in_array('*', $allowedOrigins, true)) {
      $selectedOrigin = '*';
    } elseif ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
      $selectedOrigin = $origin;
    } else {
      if ($method === 'OPTIONS') {
        Session::safeClose();
        http_response_code(403);
        exit;
      }
      return;
    }

    // Cabeceras básicas de CORS
    header('Access-Control-Allow-Origin: ' . $selectedOrigin);
    if ($selectedOrigin !== '*') {
      header('Vary: Origin', false);
    }

    if ($selectedOrigin !== '*' && $supportsCredentials) {
      header('Access-Control-Allow-Credentials: true');
    }

    if (!empty($exposedHeaders)) {
      header('Access-Control-Expose-Headers: ' . implode(', ', $exposedHeaders));
    }

    // Si es una petición OPTIONS (preflight)
    if ($method === 'OPTIONS') {
      header('Access-Control-Allow-Methods: ' . implode(', ', $allowedMethods));
      header('Access-Control-Allow-Headers: ' . implode(', ', $allowedHeaders));

      if ($maxAge > 0) {
        header('Access-Control-Max-Age: ' . $maxAge);
      }

      Session::safeClose();
      http_response_code(204);
      exit;
    }
  }

  /**
   * Compara un patrón con comodín '*' con una ruta dada.
   * 
   * @param string $pattern Patrón de ruta (ej: 'api/*' o '*').
   * @param string $path Ruta de solicitud actual (ej: 'api/usuarios').
   * @return bool True si coincide.
   */
  private static function matchesPattern(string $pattern, string $path): bool
  {
    $pattern = trim($pattern, '/');
    $path = trim($path, '/');

    if ($pattern === '*') {
      return true;
    }

    if ($pattern === '') {
      return $path === '';
    }

    // Convertir comodín '*' a regex
    $regex = '^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$';
    return (bool) preg_match('#' . $regex . '#i', $path);
  }

  /**
   * Carga la configuración de CORS del proyecto local o retorna los valores por defecto.
   * 
   * @return array
   */
  private static function loadConfig(): array
  {
    $localConfigPath = null;
    if (defined('ROOT_PATH')) {
      $localConfigPath = ROOT_PATH . '/App/Config/CorsConfiguration.php';
    } else {
      $dirFallback = dirname(__DIR__, 5) . '/App/Config/CorsConfiguration.php';
      if (file_exists($dirFallback)) {
        $localConfigPath = $dirFallback;
      } else {
        $cwdFallback = getcwd() . '/App/Config/CorsConfiguration.php';
        if (file_exists($cwdFallback)) {
          $localConfigPath = $cwdFallback;
        }
      }
    }

    if ($localConfigPath && file_exists($localConfigPath)) {
      $config = require $localConfigPath;
      if (is_array($config)) {
        return $config;
      }
    }

    // Configuración predeterminada de fallback (fail-closed)
    return [
      'enabled' => false,
      'paths' => []
    ];
  }
}
