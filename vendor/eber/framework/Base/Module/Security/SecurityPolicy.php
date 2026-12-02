<?php

namespace Base\Module\Security;

/**
 * Política configurable de seguridad, bloqueo de rutas y páginas de error HTTP (SRP).
 *
 * Persiste la configuración en `App/Safety/security_policy.json` (sin crear `/App`
 * durante lecturas) y expone reglas en tiempo real para `AccessBlocker`,
 * `Core\Route` y `Core\ErrorHandler`.
 */
class SecurityPolicy
{
  public const POLICY_REL = 'App/Safety/security_policy.json';

  public const SUPPORTED_ERROR_CODES = ['401', '403', '404', '405', '429', '500', '503'];

  /**
   * Caché en memoria por ruta raíz normalizada.
   *
   * @var array<string, array<string, mixed>>
   */
  private static array $cache = [];

  /**
   * Indica qué rutas raíz tienen archivo físico `security_policy.json` en disco.
   *
   * @var array<string, bool>
   */
  private static array $hasFileCache = [];

  /**
   * Resuelve la ruta raíz normalizada del proyecto.
   *
   * @param string|null $basePath Ruta base opcional.
   * @return string
   */
  public static function resolveBasePath(?string $basePath = null): string
  {
    $raw = $basePath ?: (defined('ROOT_PATH') ? ROOT_PATH : getcwd());
    return rtrim(str_replace('\\', '/', (string)$raw), '/');
  }

  /**
   * Devuelve la ruta física de `security_policy.json` sin crear directorios.
   *
   * @param string|null $basePath Ruta base opcional.
   * @return string
   */
  public static function getFilePath(?string $basePath = null): string
  {
    if ($basePath === null && defined('ROUTE_SAFETY')) {
      return rtrim(str_replace('\\', '/', (string)ROUTE_SAFETY), '/') . '/security_policy.json';
    }
    return self::resolveBasePath($basePath) . '/' . self::POLICY_REL;
  }

  /**
   * Limpia la caché estática en memoria (útil tras guardar o en pruebas).
   *
   * @return void
   */
  public static function resetCache(): void
  {
    self::$cache = [];
    self::$hasFileCache = [];
  }

  /**
   * Devuelve la política de seguridad por defecto.
   *
   * @return array<string, mixed>
   */
  public static function defaultPolicy(): array
  {
    $errorPages = [];
    foreach (self::SUPPORTED_ERROR_CODES as $code) {
      $errorPages[$code] = [
        'title'       => '',
        'message'     => '',
        'button_text' => '',
        'button_url'  => '',
        'icon'        => '',
        'custom_view' => '',
      ];
    }

    return [
      'auto_block_enabled'       => true,
      'intrusion_threshold'      => 5,
      'intrusion_window_seconds' => 3600,
      'block_duration_seconds'   => 86400,
      'strict_route_enforcement' => false,
      'anti_scraper_enabled'     => false,
      'anti_scraper_rpm'         => 60,
      'blocked_routes'           => [],
      'whitelist_ips'            => [],
      'error_pages'              => $errorPages,
    ];
  }

  /**
   * Normaliza y sanea un arreglo de política de seguridad.
   *
   * @param array<string, mixed> $raw Datos crudos.
   * @return array<string, mixed>
   */
  public static function normalize(array $raw): array
  {
    $def = self::defaultPolicy();

    $blockedRoutes = [];
    $rawBlocked = $raw['blocked_routes'] ?? $def['blocked_routes'];
    if (is_string($rawBlocked)) {
      $rawBlocked = preg_split('/[\r\n,]+/', $rawBlocked) ?: [];
    }
    if (is_array($rawBlocked)) {
      foreach ($rawBlocked as $r) {
        if (!is_string($r)) {
          continue;
        }
        $clean = trim(str_replace(["\r", "\n", "\0"], '', $r));
        if ($clean === '') {
          continue;
        }
        $clean = '/' . ltrim($clean, '/');
        if ($clean === '//') {
          $clean = '/';
        }
        if (!in_array($clean, $blockedRoutes, true)) {
          $blockedRoutes[] = $clean;
        }
      }
    }

    $whitelistIps = [];
    $rawWhitelist = $raw['whitelist_ips'] ?? $def['whitelist_ips'];
    if (is_string($rawWhitelist)) {
      $rawWhitelist = preg_split('/[\r\n,]+/', $rawWhitelist) ?: [];
    }
    if (is_array($rawWhitelist)) {
      foreach ($rawWhitelist as $ip) {
        if (!is_string($ip)) {
          continue;
        }
        $cleanIp = trim($ip);
        if ($cleanIp !== '' && filter_var($cleanIp, FILTER_VALIDATE_IP) !== false && !in_array($cleanIp, $whitelistIps, true)) {
          $whitelistIps[] = $cleanIp;
        }
      }
    }

    $errorPages = $def['error_pages'];
    $rawPages = is_array($raw['error_pages'] ?? null) ? $raw['error_pages'] : [];
    foreach (self::SUPPORTED_ERROR_CODES as $code) {
      $entry = is_array($rawPages[$code] ?? null) ? $rawPages[$code] : [];
      $customView = trim((string)($entry['custom_view'] ?? ''));
      if ($customView !== '') {
        $customView = str_replace(['..', '/', '\\', ':', "\0"], '', $customView);
        $customView = preg_replace('/\.php$/i', '', $customView) ?? '';
        if ($customView !== '' && preg_match('/^[a-zA-Z0-9_-]+$/', $customView) !== 1) {
          $customView = '';
        }
      }
      $icon = trim((string)($entry['icon'] ?? ''));
      if ($icon !== '' && preg_match('/^[a-zA-Z0-9_.-]+$/', $icon) !== 1) {
        $icon = '';
      }

      $btnUrl = trim(str_replace(["\r", "\n", "\0"], '', (string)($entry['button_url'] ?? '')));

      $errorPages[$code] = [
        'title'       => trim(strip_tags((string)($entry['title'] ?? ''))),
        'message'     => trim(strip_tags((string)($entry['message'] ?? ''))),
        'button_text' => trim(strip_tags((string)($entry['button_text'] ?? ''))),
        'button_url'  => $btnUrl,
        'icon'        => $icon,
        'custom_view' => $customView,
      ];
    }

    $threshold = (int)($raw['intrusion_threshold'] ?? $def['intrusion_threshold']);
    $window = (int)($raw['intrusion_window_seconds'] ?? $def['intrusion_window_seconds']);
    $duration = (int)($raw['block_duration_seconds'] ?? $def['block_duration_seconds']);
    $rpm = (int)($raw['anti_scraper_rpm'] ?? $def['anti_scraper_rpm']);

    return [
      'auto_block_enabled'       => array_key_exists('auto_block_enabled', $raw)
        ? filter_var($raw['auto_block_enabled'], FILTER_VALIDATE_BOOLEAN)
        : (bool)$def['auto_block_enabled'],
      'intrusion_threshold'      => max(1, min(100, $threshold)),
      'intrusion_window_seconds' => max(60, min(604800, $window)),
      'block_duration_seconds'   => max(0, min(31536000, $duration)),
      'strict_route_enforcement' => array_key_exists('strict_route_enforcement', $raw)
        ? filter_var($raw['strict_route_enforcement'], FILTER_VALIDATE_BOOLEAN)
        : (bool)$def['strict_route_enforcement'],
      'anti_scraper_enabled'     => array_key_exists('anti_scraper_enabled', $raw)
        ? filter_var($raw['anti_scraper_enabled'], FILTER_VALIDATE_BOOLEAN)
        : (bool)$def['anti_scraper_enabled'],
      'anti_scraper_rpm'         => max(5, min(5000, $rpm)),
      'blocked_routes'           => $blockedRoutes,
      'whitelist_ips'            => $whitelistIps,
      'error_pages'              => $errorPages,
    ];
  }

  /**
   * Indica si existe el archivo de política en disco.
   *
   * @param string|null $basePath Ruta base opcional.
   * @return bool
   */
  public static function exists(?string $basePath = null): bool
  {
    $file = self::getFilePath($basePath);
    return is_file($file);
  }

  /**
   * Carga la política de seguridad combinada con los valores por defecto.
   *
   * @param string|null $basePath    Ruta base opcional.
   * @param bool        $forceReload Fuerza relectura desde disco.
   * @return array<string, mixed>
   */
  public static function load(?string $basePath = null, bool $forceReload = false): array
  {
    $file = self::getFilePath($basePath);
    if (!$forceReload && isset(self::$cache[$file])) {
      return self::$cache[$file];
    }

    if (!is_file($file)) {
      self::$hasFileCache[$file] = false;
      self::$cache[$file] = self::defaultPolicy();
      return self::$cache[$file];
    }

    self::$hasFileCache[$file] = true;
    $raw = @file_get_contents($file);
    $decoded = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
    $normalized = self::normalize(is_array($decoded) ? $decoded : []);
    self::$cache[$file] = $normalized;
    return $normalized;
  }

  /**
   * Guarda de forma atómica la política de seguridad en disco.
   *
   * @param array<string, mixed> $policy   Política a guardar.
   * @param string|null          $basePath Ruta base opcional.
   * @return array<string, mixed>
   */
  public static function save(array $policy, ?string $basePath = null): array
  {
    $normalized = self::normalize($policy);
    $file = self::getFilePath($basePath);

    if (class_exists(AccessBlocker::class)) {
      AccessBlocker::updateJsonTransaction(
        $file,
        $normalized,
        static function (array &$data, bool &$dirty) use ($normalized): void {
          $data = $normalized;
          $dirty = true;
        }
      );
    } else {
      $dir = dirname($file);
      if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
      }
      @file_put_contents($file, (string)json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    self::$hasFileCache[$file] = true;
    self::$cache[$file] = $normalized;
    return $normalized;
  }

  /**
   * Devuelve la configuración personalizada para un código de error HTTP, o null si no hay cambios activos.
   *
   * @param int         $httpCode Código HTTP.
   * @param string|null $basePath Ruta base opcional.
   * @return array<string, string>|null
   */
  public static function getErrorPage(int $httpCode, ?string $basePath = null): ?array
  {
    $file = self::getFilePath($basePath);
    if (!isset(self::$hasFileCache[$file])) {
      self::$hasFileCache[$file] = is_file($file);
    }
    if (!self::$hasFileCache[$file]) {
      return null;
    }

    $policy = self::load($basePath);
    $key = (string)$httpCode;
    $entry = $policy['error_pages'][$key] ?? null;
    if (!is_array($entry)) {
      return null;
    }

    foreach ($entry as $val) {
      if (is_string($val) && $val !== '') {
        return $entry;
      }
    }
    return null;
  }

  /**
   * Verifica si una IP está en la lista blanca de la política.
   *
   * @param string      $ip       Dirección IP.
   * @param string|null $basePath Ruta base opcional.
   * @return bool
   */
  public static function isIpWhitelisted(string $ip, ?string $basePath = null): bool
  {
    $clean = trim($ip);
    if ($clean === '') {
      return false;
    }
    $policy = self::load($basePath);
    return in_array($clean, $policy['whitelist_ips'] ?? [], true);
  }

  /**
   * Verifica si una URI está bloqueada por `blocked_routes` (exacta o prefijo `*`).
   * Nunca bloquea rutas internas `/_frame/` en desarrollo.
   *
   * @param string      $uri      URI normalizada.
   * @param string|null $basePath Ruta base opcional.
   * @return bool
   */
  public static function isRouteBlocked(string $uri, ?string $basePath = null): bool
  {
    $cleanUri = '/' . ltrim(trim($uri), '/');
    if ($cleanUri === '//') {
      $cleanUri = '/';
    }

    if (str_starts_with($cleanUri, '/_frame/')) {
      return false;
    }

    $policy = self::load($basePath);
    $blocked = $policy['blocked_routes'] ?? [];
    if (empty($blocked)) {
      return false;
    }

    foreach ($blocked as $pattern) {
      if (!is_string($pattern) || $pattern === '') {
        continue;
      }
      if (str_ends_with($pattern, '*')) {
        $prefix = rtrim($pattern, '*');
        if ($prefix !== '' && str_starts_with($cleanUri, $prefix)) {
          return true;
        }
      } elseif ($cleanUri === $pattern) {
        return true;
      }
    }

    return false;
  }
}
