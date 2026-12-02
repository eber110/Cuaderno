<?php

namespace Base\Middleware;

use Base\Module\CacheModule;
use Base\Module\ResponseModule;
use Base\Module\Security\AccessBlocker;
use Base\Module\SecurityModule;
use Core\Request;

/**
 * Middleware de límite de tasa (Rate Limiting) por IP y ruta.
 *
 * Resuelve la IP real del cliente con `SecurityModule::resolveClientIp()`,
 * contabiliza los hits en una ventana deslizante atómica vía `AccessBlocker::updateJsonTransaction()`
 * (y respalda la lectura rápida en `CacheModule`), retornando HTTP 429 JSON con cabecera `Retry-After`
 * cuando se supera el umbral configurado.
 */
class RateLimitMiddleware
{
  private const MAX_TRACKED_KEYS = 5000;

  /**
   * Configuración global por defecto modificable para pruebas o ajuste global.
   */
  private static int $defaultMaxAttempts = 60;
  private static int $defaultWindowSeconds = 60;
  private static ?string $customStoragePath = null;

  private int $maxAttempts;
  private int $windowSeconds;
  private string $prefix;
  private ?string $storagePath;

  /**
   * Inicializa el middleware con parámetros opcionales de límite y ventana temporal.
   *
   * @param int|null $maxAttempts Máximo de peticiones permitidas por ventana (null = default global 60).
   * @param int|null $windowSeconds Duración de la ventana en segundos (null = default global 60).
   * @param string $prefix Prefijo de namespace del bucket.
   * @param string|null $storagePath Ruta personalizada del almacén JSON (null = automática).
   */
  public function __construct(
    ?int $maxAttempts = null,
    ?int $windowSeconds = null,
    string $prefix = 'api_rate_limit',
    ?string $storagePath = null
  ) {
    $this->maxAttempts = max(1, $maxAttempts ?? self::$defaultMaxAttempts);
    $this->windowSeconds = max(1, $windowSeconds ?? self::$defaultWindowSeconds);
    $this->prefix = trim($prefix) !== '' ? trim($prefix) : 'api_rate_limit';
    $this->storagePath = $storagePath ?? self::$customStoragePath;
  }

  /**
   * Configura los límites por defecto y ruta opcional de almacenamiento (útil en apps y tests).
   *
   * @param int $maxAttempts Máximo de peticiones permitidas en la ventana.
   * @param int $windowSeconds Ventana de tiempo en segundos.
   * @param string|null $storagePath Ruta de archivo JSON opcional.
   * @return void
   */
  public static function configure(int $maxAttempts = 60, int $windowSeconds = 60, ?string $storagePath = null): void
  {
    self::$defaultMaxAttempts = max(1, $maxAttempts);
    self::$defaultWindowSeconds = max(1, $windowSeconds);
    self::$customStoragePath = $storagePath;
  }

  /**
   * Reinicia los contadores almacenados y restaura los valores predeterminados.
   *
   * @param string|null $storagePath Ruta específica a limpiar, o null para la ruta activa.
   * @return void
   */
  public static function reset(?string $storagePath = null): void
  {
    $target = $storagePath ?? self::$customStoragePath ?? self::resolveDefaultStoragePath();
    if (is_file($target)) {
      @unlink($target);
    }
    CacheModule::flushMemory();
    self::$defaultMaxAttempts = 60;
    self::$defaultWindowSeconds = 60;
    self::$customStoragePath = null;
  }

  /**
   * Evalúa el límite de peticiones para la IP del cliente y responde 429 si fue excedido.
   *
   * @param mixed $requestData Datos de la solicitud actual.
   * @param callable $next Siguiente middleware o acción de ruta.
   * @return mixed
   */
  public function handle($requestData, callable $next): mixed
  {
    $ip = SecurityModule::resolveClientIp();
    $path = Request::current()->path();
    $bucketKey = hash('sha256', $this->prefix . '|' . $ip . '|' . $path);

    $storageFile = $this->storagePath ?? self::resolveDefaultStoragePath();
    $now = time();
    $window = $this->windowSeconds;
    $limit = $this->maxAttempts;

    $decision = AccessBlocker::updateJsonTransaction(
      $storageFile,
      [],
      static function (array &$data, bool &$dirty) use ($bucketKey, $now, $window, $limit): array {
        // Podar buckets expirados para acotar uso de disco/RAM
        foreach ($data as $k => $timestamps) {
          if (!is_array($timestamps)) {
            unset($data[$k]);
            $dirty = true;
            continue;
          }
          $recent = array_values(array_filter(
            $timestamps,
            static fn($ts): bool => ($now - (int)$ts) < $window
          ));
          if ($recent === []) {
            unset($data[$k]);
            $dirty = true;
          } elseif (count($recent) !== count($timestamps)) {
            $data[$k] = $recent;
            $dirty = true;
          }
        }

        if (count($data) > self::MAX_TRACKED_KEYS) {
          $data = array_slice($data, -self::MAX_TRACKED_KEYS, null, true);
          $dirty = true;
        }

        $hits = isset($data[$bucketKey]) && is_array($data[$bucketKey]) ? $data[$bucketKey] : [];
        if (count($hits) >= $limit) {
          $oldest = (int)min($hits);
          $retryAfter = max(1, ($oldest + $window) - $now);
          return [
            'allowed' => false,
            'remaining' => 0,
            'retry_after' => $retryAfter,
          ];
        }

        $hits[] = $now;
        $data[$bucketKey] = $hits;
        $dirty = true;

        return [
          'allowed' => true,
          'remaining' => max(0, $limit - count($hits)),
          'retry_after' => 0,
        ];
      }
    );

    CacheModule::setMemory('rl_' . $bucketKey, $decision, $window);

    if (empty($decision['allowed'])) {
      $retryAfter = (int)($decision['retry_after'] ?? $window);
      ResponseModule::json([
        'success'     => false,
        'status'      => 'error',
        'message'     => 'Demasiadas peticiones. Intente nuevamente más tarde.',
        'retry_after' => $retryAfter,
      ], 429, [
        'Retry-After'           => (string)$retryAfter,
        'X-RateLimit-Limit'     => (string)$limit,
        'X-RateLimit-Remaining' => '0',
      ]);
      return null;
    }

    if (!headers_sent()) {
      header('X-RateLimit-Limit: ' . $limit);
      header('X-RateLimit-Remaining: ' . (int)($decision['remaining'] ?? 0));
    }

    return $next($requestData);
  }

  /**
   * Resuelve la ruta del archivo JSON de rate limiting sin contaminar el repo del framework.
   *
   * @return string
   */
  private static function resolveDefaultStoragePath(): string
  {
    if (defined('ROOT_PATH')) {
      $root = rtrim(str_replace('\\', '/', (string)ROOT_PATH), '/');
      if (is_dir($root . '/App')) {
        $safetyDir = defined('ROUTE_SAFETY')
          ? rtrim(str_replace('\\', '/', (string)ROUTE_SAFETY), '/')
          : ($root . '/App/Safety');
        return $safetyDir . '/rate_limits.json';
      }
    }

    $key = sha1((string)(defined('ROOT_PATH') ? ROOT_PATH : getcwd()));
    return str_replace('\\', '/', sys_get_temp_dir()) . '/frame_rate_limit_' . $key . '.json';
  }
}
