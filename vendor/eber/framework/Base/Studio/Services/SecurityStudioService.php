<?php

namespace Base\Studio\Services;

use Base\Module\Security\AccessBlocker;
use Base\Module\Security\IntrusionLogger;
use Base\Module\Security\RouteScanner;
use Base\Module\Security\SecurityPolicy;
use Base\Module\SecurityModule;
use Base\ScriptComposer\FrameworkGuard;
use Core\Route;

/**
 * Servicio de gestión del panel de Seguridad en Frame Studio (Dev Local y Producción).
 *
 * Administra bloqueos de IP, registro de intrusiones, mapa de rutas accesibles/bloqueadas,
 * políticas anti-scraping y personalización de páginas de error HTTP.
 */
class SecurityStudioService
{
  /**
   * Resuelve la ruta raíz normalizada del proyecto.
   */
  public static function resolveBasePath(?string $basePath = null): string
  {
    $raw = $basePath ?: (defined('ROOT_PATH') ? ROOT_PATH : getcwd());
    return rtrim(str_replace('\\', '/', (string)$raw), '/');
  }

  /**
   * Lee un JSON de forma segura sin crear archivos ni carpetas en disco.
   *
   * @return array<string, mixed>
   */
  private static function readJsonNoCreate(string $filePath, array $fallback): array
  {
    if (!is_file($filePath)) {
      return $fallback;
    }
    $raw = @file_get_contents($filePath);
    $dec = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
    return is_array($dec) ? $dec : $fallback;
  }

  /**
   * Obtiene el mapa de rutas registradas sin escribir archivos si aún no existe `routes_security.json`.
   *
   * @return array<string, mixed>
   */
  private static function readLocalRoutesMap(string $root): array
  {
    $routesFile = $root . '/App/Safety/routes_security.json';
    if (is_file($routesFile)) {
      return self::readJsonNoCreate($routesFile, [
        'generated_at'      => null,
        'total_routes'      => 0,
        'static_routes'     => [],
        'dynamic_routes'    => [],
        'summary_by_method' => [],
      ]);
    }

    $allRoutes = Route::getRoutes();
    if (empty($allRoutes) && is_dir($root . '/App/Route') && class_exists(\Core\ConfigLoader\RouteLoader::class)) {
      \Core\ConfigLoader\RouteLoader::load($root . '/App/Route');
      $allRoutes = Route::getRoutes();
    }

    $staticRoutes = [];
    $dynamicRoutes = [];
    $summary = [];

    foreach ($allRoutes as $r) {
      $method = strtoupper((string)($r['method'] ?? 'GET'));
      $uri = (string)($r['uri'] ?? '/');
      if (str_starts_with($uri, '/_frame/')) {
        continue;
      }
      $summary[$method] = ($summary[$method] ?? 0) + 1;
      $action = $r['action'] ?? null;
      $actionStr = is_array($action) && count($action) === 2
        ? ((is_object($action[0]) ? get_class($action[0]) : (string)$action[0]) . '@' . $action[1])
        : (is_string($action) ? $action : 'Closure');

      preg_match_all('/:([a-zA-Z0-9_]+)/', $uri, $m);
      $vars = $m[1] ?? [];
      $item = [
        'method'        => $method,
        'uri'           => $uri,
        'has_variables' => !empty($vars),
        'variables'     => $vars,
        'action'        => $actionStr,
        'middlewares'   => is_array($r['middlewares'] ?? null) ? $r['middlewares'] : [],
      ];
      if (!empty($vars)) {
        $dynamicRoutes[] = $item;
      } else {
        $staticRoutes[] = $item;
      }
    }

    return [
      'generated_at'      => null,
      'total_routes'      => count($staticRoutes) + count($dynamicRoutes),
      'static_routes'     => $staticRoutes,
      'dynamic_routes'    => $dynamicRoutes,
      'summary_by_method' => $summary,
    ];
  }

  /**
   * Detecta el catálogo de vistas de error disponibles en `App/errorViews`.
   *
   * @return array<int, string>
   */
  private static function listErrorViews(string $root): array
  {
    $dir = $root . '/App/errorViews';
    if (!is_dir($dir)) {
      return ['HandlerError'];
    }
    $views = [];
    foreach (scandir($dir) ?: [] as $f) {
      if (is_string($f) && str_ends_with(strtolower($f), '.php')) {
        $views[] = substr($f, 0, -4);
      }
    }
    sort($views);
    return !empty($views) ? $views : ['HandlerError'];
  }

  /**
   * Devuelve el estado completo del panel de Seguridad para `local` o `remote`.
   *
   * @return array<string, mixed>
   */
  public static function getState(string $target = 'local', ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $normTarget = ($target === 'remote') ? 'remote' : 'local';

    if ($normTarget === 'remote') {
      $remoteStatus = RemoteBridgeService::getStatus($root);
      if (empty($remoteStatus['configured'])) {
        return [
          'success'       => false,
          'target'        => 'remote',
          'remote_status' => $remoteStatus,
          'message'       => (string)($remoteStatus['message'] ?? 'Configura DEPLOY_URL, DEPLOY_TOKEN y SEED para consultar producción.'),
        ];
      }

      $res = RemoteBridgeService::sendAction('security_state', [], $root, 6);
      if (empty($res['success'])) {
        $httpCode = (int)($res['http_code'] ?? 0);
        $errMsg = (string)($res['error'] ?? 'No se pudo consultar la seguridad en producción.');
        $needsSync = ($httpCode === 400 && (str_contains($errMsg, 'no reconocida') || str_contains($errMsg, 'security_state')));
        return [
          'success'             => false,
          'target'              => 'remote',
          'remote_status'       => $remoteStatus,
          'needs_receiver_sync' => $needsSync,
          'message'             => $needsSync
            ? 'Tu deploy.php en producción es anterior a security_state. Ejecuta Sync deploy.php (--push) una vez.'
            : $errMsg,
        ];
      }

      $policy = SecurityPolicy::normalize(is_array($res['policy'] ?? null) ? $res['policy'] : []);
      return [
        'success'         => true,
        'target'          => 'remote',
        'remote_status'   => $remoteStatus,
        'blocked_ips'     => is_array($res['blocked_ips'] ?? null) ? $res['blocked_ips'] : [],
        'intrusions'      => is_array($res['intrusions'] ?? null) ? $res['intrusions'] : [],
        'routes_security' => is_array($res['routes_security'] ?? null) ? $res['routes_security'] : [],
        'policy'          => $policy,
        'error_views'     => is_array($res['error_views'] ?? null) ? $res['error_views'] : ['HandlerError'],
        'environment'     => is_array($res['environment'] ?? null) ? $res['environment'] : [],
      ];
    }

    $blockedFile = $root . '/App/Safety/blocked_ips.json';
    $blockedData = self::readJsonNoCreate($blockedFile, ['blocked' => [], 'attempts' => []]);
    $now = time();
    $activeBlocked = [];
    foreach (($blockedData['blocked'] ?? []) as $ip => $info) {
      if (!is_array($info)) {
        continue;
      }
      $exp = (int)($info['expires_timestamp'] ?? 0);
      if ($exp === 0 || $now <= $exp) {
        $activeBlocked[$ip] = $info;
      }
    }

    $intrusionsFile = $root . '/App/Safety/intrusions.json';
    $intrusions = self::readJsonNoCreate($intrusionsFile, []);
    if (count($intrusions) > 100) {
      $intrusions = array_slice($intrusions, -100);
    }

    $policy = SecurityPolicy::load($root, true);
    $routesSec = self::readLocalRoutesMap($root);

    $envVars = is_file($root . '/.env') ? EnvConfigService::readEnvFile($root . '/.env') : [];
    $isHttps = class_exists(SecurityModule::class) ? SecurityModule::isHttpsRequest() : false;

    return [
      'success'         => true,
      'target'          => 'local',
      'is_framework'    => class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root),
      'blocked_ips'     => $activeBlocked,
      'intrusions'      => array_reverse($intrusions),
      'routes_security' => $routesSec,
      'policy'          => $policy,
      'error_views'     => self::listErrorViews($root),
      'environment'     => [
        'env'             => defined('ENVIRONMENT') ? (string)ENVIRONMENT : (string)($envVars['APP_ENV'] ?? 'development'),
        'config_source'   => is_file($root . '/.env') ? 'env' : 'default',
        'https'           => $isHttps,
        'csrf_protection' => defined('CSRF_PROTECTION') ? (bool)CSRF_PROTECTION : true,
        'session_safe'    => defined('SESSION_SAFE_HANDLER') ? (bool)SESSION_SAFE_HANDLER : true,
        'disable_phar'    => defined('DISABLE_PHAR_WRAPPER') ? (bool)DISABLE_PHAR_WRAPPER : true,
        'force_domain'    => (string)($envVars['FORCE_DOMAIN'] ?? (defined('FORCE_DOMAIN') ? FORCE_DOMAIN : '')),
        'allowed_hosts'   => (string)($envVars['ALLOWED_HOSTS'] ?? ''),
      ],
    ];
  }

  /**
   * Bloquea una dirección IP en local o producción.
   *
   * @return array<string, mixed>
   */
  public static function blockIp(
    string $target,
    string $ip,
    string $reason = 'Bloqueo manual desde Frame Studio',
    int $durationSeconds = 86400,
    ?string $basePath = null
  ): array {
    $root = self::resolveBasePath($basePath);
    $cleanIp = trim($ip);
    if ($cleanIp === '' || filter_var($cleanIp, FILTER_VALIDATE_IP) === false) {
      return ['success' => false, 'message' => 'Dirección IP no válida.'];
    }

    if ($target === 'remote') {
      $res = RemoteBridgeService::sendAction('security_block_ip', [
        'ip'               => $cleanIp,
        'reason'           => $reason,
        'duration_seconds' => max(0, $durationSeconds),
      ], $root, 6);
      if (empty($res['success'])) {
        return ['success' => false, 'message' => (string)($res['error'] ?? $res['message'] ?? 'No se pudo bloquear la IP en producción.')];
      }
      return ['success' => true, 'message' => (string)($res['message'] ?? "IP {$cleanIp} bloqueada en producción.")];
    }

    if (class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root) && $basePath === null) {
      return ['success' => false, 'message' => 'Operación de escritura bloqueada en el repositorio del framework (sin /App).'];
    }

    $ok = AccessBlocker::blockIp($cleanIp, $reason ?: 'Bloqueo manual desde Frame Studio', max(0, $durationSeconds));
    if (!$ok) {
      return ['success' => false, 'message' => 'La IP pertenece a proxies confiables o a la whitelist y no puede bloquearse.'];
    }
    return ['success' => true, 'message' => "IP {$cleanIp} bloqueada correctamente."];
  }

  /**
   * Desbloquea una dirección IP en local o producción.
   *
   * @return array<string, mixed>
   */
  public static function unblockIp(string $target, string $ip, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $cleanIp = trim($ip);
    if ($cleanIp === '') {
      return ['success' => false, 'message' => 'IP requerida.'];
    }

    if ($target === 'remote') {
      $res = RemoteBridgeService::sendAction('security_unblock_ip', ['ip' => $cleanIp], $root, 6);
      if (empty($res['success'])) {
        return ['success' => false, 'message' => (string)($res['error'] ?? $res['message'] ?? 'No se pudo desbloquear la IP en producción.')];
      }
      return ['success' => true, 'message' => (string)($res['message'] ?? "IP {$cleanIp} desbloqueada.")];
    }

    $ok = AccessBlocker::unblockIp($cleanIp);
    return [
      'success' => $ok,
      'message' => $ok ? "IP {$cleanIp} desbloqueada." : "La IP {$cleanIp} no estaba bloqueada.",
    ];
  }

  /**
   * Limpia el registro de intrusiones en local o producción.
   *
   * @return array<string, mixed>
   */
  public static function clearIntrusions(string $target, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    if ($target === 'remote') {
      $res = RemoteBridgeService::sendAction('security_clear_intrusions', [], $root, 6);
      if (empty($res['success'])) {
        return ['success' => false, 'message' => (string)($res['error'] ?? $res['message'] ?? 'No se pudo limpiar intrusiones en producción.')];
      }
      return ['success' => true, 'message' => (string)($res['message'] ?? 'Intrusiones limpiadas en producción.')];
    }

    if (class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root) && $basePath === null) {
      return ['success' => false, 'message' => 'Operación bloqueada en eber/framework.'];
    }

    $safetyDir = $root . '/App/Safety';
    if (!is_dir($safetyDir)) {
      @mkdir($safetyDir, 0755, true);
    }
    @file_put_contents($safetyDir . '/intrusions.json', "[]\n", LOCK_EX);
    @file_put_contents($safetyDir . '/intrusions.log', '', LOCK_EX);

    return ['success' => true, 'message' => 'Registro de intrusiones limpiado.'];
  }

  /**
   * Ejecuta el escaneo de rutas de seguridad (`routes_security.json`).
   *
   * @return array<string, mixed>
   */
  public static function scanRoutes(?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    if (class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root) && $basePath === null) {
      return [
        'success'         => true,
        'routes_security' => self::readLocalRoutesMap($root),
        'message'         => 'Rutas escaneadas en memoria (modo repositorio framework).',
      ];
    }

    $map = RouteScanner::scanAndSaveRoutes($root . '/App/Safety/routes_security.json');
    return [
      'success'         => true,
      'routes_security' => $map,
      'message'         => 'Rutas escaneadas: ' . (int)($map['total_routes'] ?? 0) . ' ruta(s) detectadas.',
    ];
  }

  /**
   * Guarda la política de seguridad y páginas de error en local o producción.
   *
   * @param array<string, mixed> $policy Política enviada desde el formulario.
   * @return array<string, mixed>
   */
  public static function savePolicy(string $target, array $policy, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $normalized = SecurityPolicy::normalize($policy);

    if ($target === 'remote') {
      $res = RemoteBridgeService::sendAction('security_save_policy', ['policy' => $normalized], $root, 6);
      if (empty($res['success'])) {
        return ['success' => false, 'message' => (string)($res['error'] ?? $res['message'] ?? 'No se pudo guardar la política en producción.')];
      }
      return [
        'success' => true,
        'policy'  => $normalized,
        'message' => (string)($res['message'] ?? 'Política de seguridad guardada en producción.'),
      ];
    }

    if (class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root) && $basePath === null) {
      return ['success' => false, 'message' => 'Operación de escritura bloqueada en el repositorio del framework (sin /App).'];
    }

    $saved = SecurityPolicy::save($normalized, $root);
    return [
      'success' => true,
      'policy'  => $saved,
      'message' => 'Política de seguridad y páginas de error guardadas.',
    ];
  }
}
