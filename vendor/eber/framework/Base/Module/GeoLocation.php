<?php

namespace Base\Module;

use Exception;

/**
 * Servicio unificado de geolocalización por dirección IP.
 * 
 * Estrategia local:
 * 1. Comprueba si es IP local o privada vía SecurityModule::isLocalIp() / SafeHttpClient::isPublicIp().
 * 2. Resuelve mediante el driver local MaxMind MMDB (GeoIpModule) sin latencia de red.
 */
class GeoLocation
{
  /**
   * Determina si una IP es de entorno local o privada.
   */
  public static function isLocalIp(string $ip): bool
  {
    if (method_exists(SecurityModule::class, 'isLocalIp')) {
      return SecurityModule::isLocalIp($ip);
    }

    $clean = trim($ip);
    if ($clean === '' || strtolower($clean) === 'localhost') {
      return true;
    }

    return !\Base\Module\Security\SafeHttpClient::isPublicIp($clean);
  }

  /**
   * Alias de lookup(). Resuelve la información geográfica de una IP.
   *
   * @param string $ip Dirección IP a consultar
   * @return array Array normalizado con país, código de país, ciudad y driver utilizado
   */
  public static function resolve(string $ip): array
  {
    return self::lookup($ip);
  }

  /**
   * Resuelve la información geográfica de una IP.
   *
   * @param string $ip Dirección IP a consultar
   * @return array Array normalizado con país, código de país, ciudad y driver utilizado
   */
  public static function lookup(string $ip): array
  {
    $ip = trim($ip);

    // 1. Caso IP local
    if (self::isLocalIp($ip)) {
      return [
        'ip'           => $ip,
        'country_code' => 'DEV',
        'country_name' => 'Localhost',
        'city_name'    => 'Local Development',
        'source'       => 'local_network'
      ];
    }

    // 2. Intentar base local MaxMind MMDB (GeoIpModule)
    if (class_exists(GeoIpModule::class) && GeoIpModule::getDatabasePath() !== null) {
      try {
        $record = GeoIpModule::getCityRecord($ip);
        if ($record && !empty($record->country->isoCode)) {
          return [
            'ip'           => $ip,
            'country_code' => $record->country->isoCode ?? 'N/A',
            'country_name' => $record->country->name ?? 'Desconocido',
            'city_name'    => $record->city->name ?? 'Desconocido',
            'source'       => 'maxmind_mmdb'
          ];
        }
      } catch (Exception $e) {
        error_log("GeoLocation MaxMind lookup error: " . $e->getMessage());
      }
    }

    return [
      'ip'           => $ip,
      'country_code' => 'N/A',
      'country_name' => 'Desconocido',
      'city_name'    => 'Desconocido',
      'source'       => 'none'
    ];
  }
}
