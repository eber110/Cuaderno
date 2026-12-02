<?php

namespace Base\Studio\Services;

use Base\Module\RemoteDeployClient;
use Base\Module\Session;

/**
 * Puente seguro desde Frame Studio local hacia el receptor remoto `deploy.php` en producción.
 *
 * Delega la carga de credenciales, firma HMAC-SHA256 y transporte HTTP seguro
 * en `Base\Module\RemoteDeployClient` sin exponer secretos al navegador.
 */
class RemoteBridgeService
{
  /**
   * Lee `DEPLOY_URL`, `DEPLOY_TOKEN` y `SEED` desde `.env`, perfil local y `deploy.json`.
   *
   * @param string|null $basePath Ruta raíz del proyecto.
   * @return array{url: string, token: string, seed: string}
   */
  public static function loadCredentials(?string $basePath = null): array
  {
    $creds = RemoteDeployClient::loadCredentials($basePath);
    return [
      "url"   => $creds["url"],
      "token" => $creds["token"],
      "seed"  => $creds["seed"],
    ];
  }

  /**
   * Devuelve el estado de configuración del puente remoto sin exponer credenciales.
   *
   * @param string|null $basePath Ruta raíz del proyecto.
   * @return array{configured: bool, url: string, is_https: bool, is_local_http: bool, message: string}
   */
  public static function getStatus(?string $basePath = null): array
  {
    return RemoteDeployClient::getStatus($basePath);
  }

  /**
   * Envía una acción JSON firmada con HMAC-SHA256 hacia `deploy.php`.
   *
   * @param string               $action   Acción remota permitida.
   * @param array<string, mixed> $payload  Cuerpo JSON de la acción.
   * @param string|null          $basePath Ruta raíz del proyecto.
   * @param int                  $timeout  Timeout máximo en segundos.
   * @return array<string, mixed>
   */
  public static function sendAction(
    string $action,
    array $payload = [],
    ?string $basePath = null,
    int $timeout = 5
  ): array {
    $status = self::getStatus($basePath);
    if (!$status["configured"]) {
      return [
        "success"   => false,
        "http_code" => 422,
        "error"     => $status["message"],
      ];
    }

    if (!function_exists("curl_init")) {
      return [
        "success"   => false,
        "http_code" => 500,
        "error"     => "La extensión cURL de PHP es requerida para consultar el servidor remoto.",
      ];
    }

    // Liberar bloqueo de sesión local antes de realizar red externa (evita trabar php -S monohilo)
    if (class_exists(Session::class)) {
      Session::safeClose();
    }

    return RemoteDeployClient::sendAction($action, $payload, $basePath, [
      "timeout"           => max(2, min(15, $timeout)),
      "connectTimeout"    => 3,
      "allowInsecureHttp" => !empty($status["is_local_http"]),
      "userAgent"         => "EberFrame-StudioBridge/1.0",
    ]);
  }
}
