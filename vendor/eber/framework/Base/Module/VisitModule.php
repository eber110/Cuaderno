<?php

namespace Base\Module;

/**
 * Módulo de gestión de visitantes y geolocalización.
 * 
 * Obtiene datos geográficos basados en la IP del usuario,
 * implementa caché para minimizar peticiones a la API externa,
 * y gestiona los datos de sesión del visitante.
 * 
 * @example
 * // Inicializar geolocalización en sesión
 * VisitModule::initSession('my_cookie_name');
 * 
 * // Obtener datos de ubicación
 * $location = VisitModule::getLocation();
 * echo $location['pais']; // "Chile"
 */
class VisitModule
{
  /**
   * Inicializa la sesión de geolocalización.
   * 
   * Verifica si es necesario actualizar los datos de ubicación
   * y clasifica al visitante como usuario o invitado.
   * 
   * @param string $cookieName Nombre de la cookie identificadora.
   * @return void
   */
  public static function initSession(string $cookieName): void
  {
    if (session_status() === PHP_SESSION_NONE) {
      if (class_exists('\Base\Module\Session')) {
        \Base\Module\Session::start();
      } else {
        @session_start();
      }
    }

    $currentIp = self::getClientIp() ?? '127.0.0.1';
    $needsUpdate = self::needsGeoUpdate($currentIp);

    // Calcular clasificación del visitante PRIMERO
    $visitorData = self::getVisitorClassification($cookieName);

    if ($needsUpdate) {
      $geoData = self::fetchGeoData($currentIp);

      if (!empty($geoData)) {
        // Incluir datos del visitante junto con geo data
        $_SESSION['location'] = array_merge($geoData, $visitorData);
      } else {
        // Si no hay geoData pero necesitamos clasificar
        $_SESSION['location'] = array_merge($_SESSION['location'] ?? [], $visitorData, ['last_check' => time()]);
      }
    } else {
      // Siempre actualizar la clasificación del visitante incluso sin update de geo
      $_SESSION['location'] = array_merge($_SESSION['location'] ?? [], $visitorData);
    }
  }

  /**
   * Obtiene los datos de ubicación de la sesión actual.
   * 
   * @return array|null Datos de ubicación o null si no existen.
   */
  public static function getLocation(): ?array
  {
    return $_SESSION['location'] ?? null;
  }

  /**
   * Obtiene la IP del cliente.
   * 
   * @return string|null IP del cliente.
   */
  public static function getClientIp(): ?string
  {
    if (class_exists(SecurityModule::class)) {
      return SecurityModule::resolveClientIp();
    }

    return isset($_SERVER['REMOTE_ADDR']) && filter_var($_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP)
      ? $_SERVER['REMOTE_ADDR']
      : null;
  }

  /**
   * Verifica si la IP es local o privada (delegando en SecurityModule / SafeHttpClient).
   * 
   * @param string|null $ip IP a verificar.
   * @return bool True si es IP local o no enrutable.
   */
  public static function isLocalIp(?string $ip): bool
  {
    if (method_exists(SecurityModule::class, 'isLocalIp')) {
      return SecurityModule::isLocalIp($ip);
    }

    if ($ip === null || trim($ip) === '') {
      return true;
    }

    return !\Base\Module\Security\SafeHttpClient::isPublicIp(trim($ip));
  }

  /**
   * Verifica si es un usuario registrado o invitado.
   * 
   * @return bool True si es usuario registrado.
   */
  public static function isRegisteredUser(): bool
  {
    return !($_SESSION['location']['is_visitor'] ?? true);
  }

  /**
   * Obtiene el identificador del visitante.
   * 
   * @return string|null Identificador.
   */
  public static function getVisitorId(): ?string
  {
    return $_SESSION['location']['identifier'] ?? null;
  }

  /**
   * Fuerza actualización de datos geográficos.
   * 
   * @return array Nuevos datos de ubicación.
   */
  public static function refreshGeoData(): array
  {
    $ip = self::getClientIp();
    $geoData = self::fetchGeoData($ip, true);

    if (!empty($geoData)) {
      $_SESSION['location'] = array_merge(
        $_SESSION['location'] ?? [],
        $geoData
      );
    }

    return $geoData;
  }

  /**
   * Determina si se necesita actualizar la ubicación.
   */
  private static function needsGeoUpdate(string $currentIp): bool
  {
    // Si la ubicación ya está guardada en la sesión, la IP no ha cambiado Y el país es válido, no volver a consultar
    if (
      !empty($_SESSION['location']) &&
      is_array($_SESSION['location']) &&
      ($_SESSION['location']['ip'] ?? '') === $currentIp &&
      !empty($_SESSION['location']['pais']) &&
      $_SESSION['location']['pais'] !== 'Desconocido' &&
      $_SESSION['location']['pais'] !== 'Local Development'
    ) {
      return false;
    }

    return true;
  }

  /**
   * Obtiene datos geográficos para una IP.
   */
  public static function fetchGeoData(?string $ip, bool $forceRefresh = false): array
  {
    $defaultData = [
      'ip' => $ip ?? '127.0.0.1',
      'pais' => 'Desconocido',
      'codigo' => 'N/A',
      'region' => 'Desconocido',
      'ciudad' => 'Desconocido',
      'last_check' => time()
    ];

    if (empty($ip) || self::isLocalIp($ip)) {
      return array_merge($defaultData, [
        'pais' => 'Local Development',
        'codigo' => 'DEV',
        'region' => 'Local',
        'ciudad' => 'Localhost'
      ]);
    }

    try {
      // Consultar exclusivamente mediante GeoIpModule (base de datos local MaxMind)
      if (class_exists(\Base\Module\GeoIpModule::class)) {
        $record = \Base\Module\GeoIpModule::getCityRecord($ip);
        if ($record) {
          return [
            'ip'         => $ip,
            'pais'       => $record->country->name ?? 'Desconocido',
            'codigo'     => $record->country->isoCode ?? 'N/A',
            'region'     => (!empty($record->subdivisions)) ? ($record->subdivisions[0]->name ?? 'Desconocido') : 'Desconocido',
            'ciudad'     => $record->city->name ?? 'Desconocido',
            'last_check' => time()
          ];
        }
      }
    } catch (\Throwable $e) {
      error_log("VisitModule fetchGeoData local MaxMind error: " . $e->getMessage());
    }

    return $defaultData;
  }

  /**
   * Obtiene la clasificación del visitante como usuario o invitado.
   * 
   * @param string $cookieName Nombre de la cookie identificadora.
   * @return array Array con 'identifier' e 'is_visitor'.
   */
  private static function getVisitorClassification(string $cookieName): array
  {
    return [
      'identifier' => $_COOKIE[$cookieName] ?? null,
      'is_visitor' => empty($_SESSION['user'])
    ];
  }

  // ============================================
  // MÉTODOS LEGACY (compatibilidad hacia atrás)
  // ============================================

  /**
   * @deprecated Usar initSession() directamente.
   */
  public static function apiGeo_session($cookie): void
  {
    self::initSession($cookie);
  }
}
