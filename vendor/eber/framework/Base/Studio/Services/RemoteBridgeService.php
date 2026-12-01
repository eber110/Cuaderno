<?php

namespace Base\Studio\Services;

use Base\Module\Session;

/**
 * Puente seguro desde Frame Studio local hacia el receptor remoto `deploy.php` en producción.
 *
 * Lee las credenciales (`DEPLOY_URL`, `DEPLOY_TOKEN`, `SEED`) únicamente en el backend local
 * sin exponer secretos al navegador y firma cada operación con HMAC-SHA256.
 */
class RemoteBridgeService
{
  private static function resolveBasePath(?string $basePath): string
  {
    $raw = $basePath ?: (defined('ROOT_PATH') ? ROOT_PATH : getcwd());
    return rtrim(str_replace('\\', '/', (string)$raw), '/');
  }

  /**
   * Lee `DEPLOY_URL`, `DEPLOY_TOKEN` y `SEED` desde `.env` y `deploy.json`.
   *
   * @return array{url: string, token: string, seed: string}
   */
  public static function loadCredentials(?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $url = '';
    $token = '';
    $seed = '';

    $envFile = $root . '/.env';
    if (is_file($envFile)) {
      $vars = EnvConfigService::readEnvFile($envFile);
      $url = trim((string)($vars['DEPLOY_URL'] ?? ''));
      $token = trim((string)($vars['DEPLOY_TOKEN'] ?? ''));
      $seed = trim((string)($vars['SEED'] ?? ''));
    }

    // Perfil producción local (por si DEPLOY_TOKEN o SEED se guardaron allí)
    $prodDraft = $root . '/' . EnvConfigService::PRODUCTION_DRAFT_REL;
    if (is_file($prodDraft)) {
      $draft = json_decode((string)@file_get_contents($prodDraft), true);
      if (is_array($draft)) {
        if ($token === '' && !empty($draft['DEPLOY_TOKEN'])) {
          $token = trim((string)$draft['DEPLOY_TOKEN']);
        }
        if ($seed === '' && !empty($draft['SEED'])) {
          $seed = trim((string)$draft['SEED']);
        }
      }
    }

    $deployJson = $root . '/deploy.json';
    if (is_file($deployJson)) {
      $data = json_decode((string)@file_get_contents($deployJson), true);
      if (is_array($data)) {
        if ($url === '' && !empty($data['url'])) {
          $url = trim((string)$data['url']);
        }
        if ($token === '' && !empty($data['token'])) {
          $token = trim((string)$data['token']);
        }
      }
    }

    if ($url !== '' && !str_ends_with(strtolower($url), '.php')) {
      $url = rtrim($url, '/') . '/deploy.php';
    }

    return [
      'url'   => $url,
      'token' => $token,
      'seed'  => $seed,
    ];
  }

  /**
   * Devuelve el estado de configuración del puente remoto sin exponer credenciales.
   *
   * @return array{configured: bool, url: string, is_https: bool, is_local_http: bool, message: string}
   */
  public static function getStatus(?string $basePath = null): array
  {
    $creds = self::loadCredentials($basePath);
    $url = $creds['url'];
    $lowerUrl = strtolower($url);
    $isHttps = str_starts_with($lowerUrl, 'https://');
    $isLocalHttp = self::isLocalHttpUrl($url);

    if ($url === '' || $creds['token'] === '' || $creds['seed'] === '') {
      return [
        'configured'    => false,
        'url'           => $url,
        'is_https'      => $isHttps,
        'is_local_http' => $isLocalHttp,
        'message'       => 'Configura DEPLOY_URL, DEPLOY_TOKEN y SEED en .env (pestaña Config) para consultar producción.',
      ];
    }

    if (strlen($creds['token']) < 16 || strlen($creds['seed']) < 16) {
      return [
        'configured'    => false,
        'url'           => $url,
        'is_https'      => $isHttps,
        'is_local_http' => $isLocalHttp,
        'message'       => 'DEPLOY_TOKEN o SEED no cumplen la longitud mínima segura (16+ caracteres).',
      ];
    }

    if (!$isHttps && !$isLocalHttp) {
      return [
        'configured'    => false,
        'url'           => $url,
        'is_https'      => false,
        'is_local_http' => false,
        'message'       => 'DEPLOY_URL remota debe usar HTTPS obligatorio.',
      ];
    }

    return [
      'configured'    => true,
      'url'           => $url,
      'is_https'      => $isHttps,
      'is_local_http' => $isLocalHttp,
      'message'       => 'Puente remoto listo.',
    ];
  }

  /**
   * Envía una acción JSON firmada con HMAC-SHA256 hacia `deploy.php`.
   *
   * @param array<string, mixed> $payload
   * @return array<string, mixed>
   */
  public static function sendAction(
    string $action,
    array $payload = [],
    ?string $basePath = null,
    int $timeout = 5
  ): array {
    $status = self::getStatus($basePath);
    if (!$status['configured']) {
      return [
        'success'   => false,
        'http_code' => 422,
        'error'     => $status['message'],
      ];
    }

    if (!function_exists('curl_init')) {
      return [
        'success'   => false,
        'http_code' => 500,
        'error'     => 'La extensión cURL de PHP es requerida para consultar el servidor remoto.',
      ];
    }

    // Liberar bloqueo de sesión local antes de realizar red externa (evita trabar php -S monohilo)
    if (class_exists(Session::class)) {
      Session::safeClose();
    }

    $creds = self::loadCredentials($basePath);
    $rawBody = empty($payload) ? '{}' : (string)json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $payloadSha = strtolower(hash('sha256', $rawBody));
    $ts = (string)time();
    $sig = hash_hmac('sha256', $ts . '|' . $action . '|' . $payloadSha, $creds['token'] . '|' . $creds['seed']);

    $headers = [
      'Accept: application/json',
      'Content-Type: application/json',
      'X-Deploy-Token: ' . $creds['token'],
      'X-Deploy-Action: ' . $action,
      'X-Deploy-Timestamp: ' . $ts,
      'X-Deploy-Sha256: ' . $payloadSha,
      'X-Deploy-Signature: ' . $sig,
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $creds['url']);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $rawBody);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_USERAGENT, 'EberFrame-StudioBridge/1.0');
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, max(2, min(15, $timeout)));

    if (defined('CURLPROTO_HTTPS') && defined('CURLPROTO_HTTP')) {
      curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS | CURLPROTO_HTTP);
    }

    if ($status['is_https']) {
      curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
      curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
      $caBundle = self::resolveCaBundle(self::resolveBasePath($basePath));
      if ($caBundle !== null) {
        curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
      }
    }

    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
      return [
        'success'   => false,
        'http_code' => 0,
        'error'     => 'Error de conexión con producción: ' . ($curlErr !== '' ? $curlErr : 'sin respuesta'),
      ];
    }

    $json = json_decode((string)$raw, true);
    if ($httpCode === 200 && is_array($json) && !empty($json['success'])) {
      $json['http_code'] = 200;
      return $json;
    }

    $msg = is_array($json) && !empty($json['error'])
      ? (string)$json['error']
      : ('Respuesta HTTP ' . $httpCode . ' del servidor remoto');

    return [
      'success'   => false,
      'http_code' => $httpCode,
      'error'     => $msg,
    ];
  }

  private static function isLocalHttpUrl(string $url): bool
  {
    $parts = @parse_url($url);
    if (!is_array($parts)) {
      return false;
    }
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = strtolower((string)($parts['host'] ?? ''));
    return $scheme === 'http' && in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
  }

  private static function resolveCaBundle(string $root): ?string
  {
    if (class_exists('Composer\\CaBundle\\CaBundle')) {
      $path = \Composer\CaBundle\CaBundle::getSystemCaRootBundlePath();
      if (is_string($path) && is_file($path)) {
        return $path;
      }
    }

    $candidates = [
      $root . '/vendor/composer/ca-bundle/res/cacert.pem',
      dirname(__DIR__, 3) . '/vendor/composer/ca-bundle/res/cacert.pem',
    ];
    foreach ($candidates as $cand) {
      if (is_file($cand)) {
        return $cand;
      }
    }
    return null;
  }
}
