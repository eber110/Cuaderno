<?php

namespace Base\Module;

use Base\Module\Security\SafeHttpClient;

if (!class_exists(EnvModule::class) && is_file(__DIR__ . "/EnvModule.php")) {
  require_once __DIR__ . "/EnvModule.php";
}
if (!class_exists(SecurityModule::class) && is_file(__DIR__ . "/SecurityModule.php")) {
  require_once __DIR__ . "/SecurityModule.php";
}
if (!class_exists(SafeHttpClient::class) && is_file(__DIR__ . "/Security/SafeHttpClient.php")) {
  require_once __DIR__ . "/Security/SafeHttpClient.php";
}

/**
 * Cliente unificado de comunicación remota firmada con `deploy.php`.
 *
 * Centraliza la carga de credenciales (`.env`, perfil producción local y `deploy.json`),
 * normalización de endpoint, detección de HTTP local/loopback, firma HMAC-SHA256
 * con protección anti-replay y envío seguro de acciones JSON, multipart y descargas
 * en streaming mediante `SafeHttpClient`.
 */
class RemoteDeployClient
{
  public const PRODUCTION_DRAFT_REL = "App/Config/.studio.production.local.json";

  /**
   * Resuelve la ruta raíz del proyecto normalizada con barras diagonales.
   *
   * @param string|null $basePath Ruta opcional explícita.
   * @return string
   */
  public static function resolveBasePath(?string $basePath = null): string
  {
    $raw = $basePath ?: (defined("ROOT_PATH") ? ROOT_PATH : getcwd());
    return rtrim(str_replace("\\", "/", (string)$raw), "/");
  }

  /**
   * Normaliza la URL del receptor asegurando el sufijo `/deploy.php` si no termina en `.php`.
   *
   * @param string $url URL configurada en `.env` o `deploy.json`.
   * @return string
   */
  public static function normalizeDeployUrl(string $url): string
  {
    $clean = trim($url);
    if ($clean !== "" && !str_ends_with(strtolower($clean), ".php")) {
      $clean = rtrim($clean, "/") . "/deploy.php";
    }
    return $clean;
  }

  /**
   * Determina si la URL utiliza HTTP plano sobre un host loopback local (`127.0.0.1`, `localhost`, `::1`).
   *
   * @param string $url URL del receptor.
   * @return bool
   */
  public static function isLocalHttpUrl(string $url): bool
  {
    $parts = @parse_url($url);
    if (!is_array($parts)) {
      return false;
    }
    $scheme = strtolower((string)($parts["scheme"] ?? ""));
    $host = strtolower(trim((string)($parts["host"] ?? ""), "[]"));
    return $scheme === "http" && in_array($host, ["127.0.0.1", "localhost", "::1"], true);
  }

  /**
   * Determina si la URL apunta a un host loopback (`127.0.0.1`, `localhost`, `::1`) sin importar esquema.
   *
   * @param string $url URL de destino.
   * @return bool
   */
  public static function isLoopbackUrl(string $url): bool
  {
    $parts = @parse_url($url);
    if (!is_array($parts)) {
      return false;
    }
    $host = strtolower(trim((string)($parts["host"] ?? ""), "[]"));
    return in_array($host, ["127.0.0.1", "localhost", "::1"], true);
  }

  /**
   * Lee credenciales y configuración de despliegue desde `.env`, perfil producción local y `deploy.json`.
   *
   * @param string|null $basePath Ruta raíz del proyecto.
   * @return array{url: string, token: string, seed: string, maxmindKey: string, allow_insecure_http: bool}
   */
  public static function loadCredentials(?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $url = "";
    $token = "";
    $seed = "";
    $maxmindKey = "";
    $allowInsecureHttp = false;

    $envFile = $root . "/.env";
    if (is_file($envFile)) {
      $vars = EnvModule::read($envFile);
      $url = trim((string)($vars["DEPLOY_URL"] ?? ""));
      $token = trim((string)($vars["DEPLOY_TOKEN"] ?? ""));
      $seed = trim((string)($vars["SEED"] ?? ""));
      $maxmindKey = trim((string)($vars["MAXMIND_LICENSE_KEY"] ?? ""));
      $allowInsecureHttp = EnvModule::parseBool($vars["DEPLOY_ALLOW_INSECURE_HTTP"] ?? null, false);
    }

    // Perfil producción local (por si DEPLOY_TOKEN o SEED se guardaron allí)
    $prodDraft = $root . "/" . self::PRODUCTION_DRAFT_REL;
    if (is_file($prodDraft)) {
      $draft = json_decode((string)@file_get_contents($prodDraft), true);
      if (is_array($draft)) {
        if ($token === "" && !empty($draft["DEPLOY_TOKEN"])) {
          $token = trim((string)$draft["DEPLOY_TOKEN"]);
        }
        if ($seed === "" && !empty($draft["SEED"])) {
          $seed = trim((string)$draft["SEED"]);
        }
      }
    }

    // Respaldo legacy deploy.json
    $deployJson = $root . "/deploy.json";
    if (is_file($deployJson)) {
      $data = json_decode((string)@file_get_contents($deployJson), true);
      if (is_array($data)) {
        if ($url === "" && !empty($data["url"])) {
          $url = trim((string)$data["url"]);
        }
        if ($token === "" && !empty($data["token"])) {
          $token = trim((string)$data["token"]);
        }
      }
    }

    $envFlag = getenv("DEPLOY_ALLOW_INSECURE_HTTP");
    if ($envFlag !== false && EnvModule::parseBool($envFlag, false)) {
      $allowInsecureHttp = true;
    }

    return [
      "url"                 => self::normalizeDeployUrl($url),
      "token"               => $token,
      "seed"                => $seed,
      "maxmindKey"          => $maxmindKey,
      "allow_insecure_http" => $allowInsecureHttp,
    ];
  }

  /**
   * Evalúa el estado de configuración del puente remoto sin exponer secretos.
   *
   * @param string|null $basePath Ruta raíz del proyecto.
   * @return array{configured: bool, url: string, is_https: bool, is_local_http: bool, message: string}
   */
  public static function getStatus(?string $basePath = null): array
  {
    $creds = self::loadCredentials($basePath);
    $url = $creds["url"];
    $lowerUrl = strtolower($url);
    $isHttps = str_starts_with($lowerUrl, "https://");
    $isLocalHttp = self::isLocalHttpUrl($url);

    if ($url === "" || $creds["token"] === "" || $creds["seed"] === "") {
      return [
        "configured"    => false,
        "url"           => $url,
        "is_https"      => $isHttps,
        "is_local_http" => $isLocalHttp,
        "message"       => "Configura DEPLOY_URL, DEPLOY_TOKEN y SEED en .env (pestaña Config) para consultar producción.",
      ];
    }

    if (strlen($creds["token"]) < 16 || strlen($creds["seed"]) < 16) {
      return [
        "configured"    => false,
        "url"           => $url,
        "is_https"      => $isHttps,
        "is_local_http" => $isLocalHttp,
        "message"       => "DEPLOY_TOKEN o SEED no cumplen la longitud mínima segura (16+ caracteres).",
      ];
    }

    if (!$isHttps && !$isLocalHttp) {
      return [
        "configured"    => false,
        "url"           => $url,
        "is_https"      => false,
        "is_local_http" => false,
        "message"       => "DEPLOY_URL remota debe usar HTTPS obligatorio.",
      ];
    }

    return [
      "configured"    => true,
      "url"           => $url,
      "is_https"      => $isHttps,
      "is_local_http" => $isLocalHttp,
      "message"       => "Puente remoto listo.",
    ];
  }

  /**
   * Construye las cabeceras HMAC-SHA256 firmadas para acciones remotas en `deploy.php`.
   *
   * Si `$nonce` es null, genera un nonce criptográfico aleatorio de 32 hex para evitar
   * colisiones y replay attacks. Pasar `""` desactiva el nonce para receptores legacy.
   *
   * @param string      $action        Nombre de la acción en lista blanca.
   * @param string      $payloadSha256 Hash SHA-256 del cuerpo/parámetros.
   * @param string      $token         DEPLOY_TOKEN del proyecto.
   * @param string      $seed          SEED criptográfica del proyecto.
   * @param int|null    $timestamp     Marca de tiempo UNIX opcional.
   * @param string|null $nonce         Nonce opcional (null = autogenerar, "" = omitir).
   * @return array<string, string>
   */
  public static function buildSignatureHeaders(
    string $action,
    string $payloadSha256,
    string $token,
    string $seed,
    ?int $timestamp = null,
    ?string $nonce = null
  ): array {
    $ts = (string)($timestamp ?? time());
    $shaLower = strtolower($payloadSha256);
    $resolvedNonce = $nonce === null ? bin2hex(random_bytes(16)) : trim($nonce);

    $signingInput = $resolvedNonce !== ""
      ? $ts . "|" . $resolvedNonce . "|" . $action . "|" . $shaLower
      : $ts . "|" . $action . "|" . $shaLower;
    $signature = hash_hmac("sha256", $signingInput, $token . "|" . $seed);

    $headers = [
      "X-Deploy-Token"     => $token,
      "X-Deploy-Action"    => $action,
      "X-Deploy-Timestamp" => $ts,
      "X-Deploy-Sha256"    => $shaLower,
      "X-Deploy-Signature" => $signature,
    ];
    if ($resolvedNonce !== "") {
      $headers["X-Deploy-Nonce"] = $resolvedNonce;
    }

    return $headers;
  }

  /**
   * Construye las cabeceras HMAC-SHA256 firmadas para subida de paquetes ZIP en `frame deploy`.
   *
   * @param string      $zipSha256 Hash SHA-256 del archivo ZIP.
   * @param string      $token     DEPLOY_TOKEN del proyecto.
   * @param string      $seed      SEED criptográfica del proyecto.
   * @param bool        $rotateKey Si se incluye `X-Deploy-Rotate-Key: 1`.
   * @param int|null    $timestamp Marca de tiempo UNIX opcional.
   * @param string|null $nonce     Nonce opcional (null = autogenerar).
   * @return array<string, string>
   */
  public static function buildPackageSignatureHeaders(
    string $zipSha256,
    string $token,
    string $seed,
    bool $rotateKey = false,
    ?int $timestamp = null,
    ?string $nonce = null
  ): array {
    $ts = (string)($timestamp ?? time());
    $shaLower = strtolower($zipSha256);
    $resolvedNonce = $nonce === null ? bin2hex(random_bytes(16)) : trim($nonce);

    $signingInput = $resolvedNonce !== ""
      ? $ts . "|" . $resolvedNonce . "|" . $shaLower
      : $ts . "|" . $shaLower;
    $signature = hash_hmac("sha256", $signingInput, $token . "|" . $seed);

    $headers = [
      "X-Deploy-Token"     => $token,
      "X-Deploy-Timestamp" => $ts,
      "X-Deploy-Sha256"    => $shaLower,
      "X-Deploy-Signature" => $signature,
      "Accept"             => "application/json",
    ];
    if ($resolvedNonce !== "") {
      $headers["X-Deploy-Nonce"] = $resolvedNonce;
    }
    if ($rotateKey) {
      $headers["X-Deploy-Rotate-Key"] = "1";
    }

    return $headers;
  }

  /**
   * Envía una acción JSON firmada con HMAC-SHA256 hacia `deploy.php` usando `SafeHttpClient`.
   *
   * @param string               $action   Acción remota permitida.
   * @param array<string, mixed> $payload  Cuerpo JSON a enviar.
   * @param string|null          $basePath Ruta raíz del proyecto.
   * @param array<string, mixed> $options  Opciones: credentials, timeout, connectTimeout, allowInsecureHttp, allowInsecureSsl, allowPrivateHosts, userAgent, useNonce.
   * @return array<string, mixed>
   */
  public static function sendAction(
    string $action,
    array $payload = [],
    ?string $basePath = null,
    array $options = []
  ): array {
    $root = self::resolveBasePath($basePath);
    $creds = isset($options["credentials"]) && is_array($options["credentials"])
      ? $options["credentials"]
      : self::loadCredentials($root);

    $url = self::normalizeDeployUrl((string)($creds["url"] ?? ""));
    $token = (string)($creds["token"] ?? "");
    $seed = (string)($creds["seed"] ?? "");

    if ($url === "" || $token === "" || $seed === "" || strlen($token) < 16 || strlen($seed) < 16) {
      return [
        "success"   => false,
        "http_code" => 422,
        "error"     => "Credenciales remotas incompletas o inválidas (DEPLOY_URL, DEPLOY_TOKEN, SEED).",
      ];
    }

    $isHttps = str_starts_with(strtolower($url), "https://");
    $isLocalHttp = self::isLocalHttpUrl($url);
    $allowInsecureHttp = (bool)($options["allowInsecureHttp"] ?? $isLocalHttp);
    if (!$isHttps && !$allowInsecureHttp) {
      return [
        "success"   => false,
        "http_code" => 422,
        "error"     => "DEPLOY_URL remota debe usar HTTPS obligatorio.",
      ];
    }

    $rawBody = empty($payload) ? "{}" : (string)json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $payloadSha = strtolower(hash("sha256", $rawBody));
    $useNonce = array_key_exists("useNonce", $options)
      ? (bool)$options["useNonce"]
      : ($action !== "receiver_update");
    $sigHeaders = self::buildSignatureHeaders($action, $payloadSha, $token, $seed, null, $useNonce ? null : "");
    $headers = array_merge(["Accept" => "application/json", "Content-Type" => "application/json"], $sigHeaders);

    $allowPrivate = array_key_exists("allowPrivateHosts", $options)
      ? (bool)$options["allowPrivateHosts"]
      : (self::isLoopbackUrl($url) || $allowInsecureHttp);

    $res = SafeHttpClient::request("POST", $url, [
      "body"              => $rawBody,
      "headers"           => $headers,
      "timeout"           => max(2, (int)($options["timeout"] ?? 15)),
      "connectTimeout"    => max(1, (int)($options["connectTimeout"] ?? 5)),
      "requireHttps"      => $isHttps,
      "allowPrivateHosts" => $allowPrivate,
      "allowInsecureSsl"  => (bool)($options["allowInsecureSsl"] ?? false),
      "userAgent"         => (string)($options["userAgent"] ?? "EberFrame-RemoteClient/1.0"),
      "basePath"          => $root,
      "maxBytes"          => max(1048576, (int)($options["maxBytes"] ?? 16777216)),
    ]);

    return self::decodeJsonResponse($res);
  }

  /**
   * Envía una acción multipart/form-data firmada con HMAC-SHA256 hacia `deploy.php` usando `SafeHttpClient`.
   *
   * @param string               $action        Nombre de la acción remota.
   * @param array<string, mixed> $fields        Campos multipart incluyendo instancias `\CURLFile`.
   * @param string               $payloadSha256 Hash SHA-256 calculado según protocolo de la acción.
   * @param string|null          $basePath      Ruta raíz del proyecto.
   * @param array<string, mixed> $options       Opciones compatibles con `sendAction()`.
   * @return array<string, mixed>
   */
  public static function sendMultipartAction(
    string $action,
    array $fields,
    string $payloadSha256,
    ?string $basePath = null,
    array $options = []
  ): array {
    $root = self::resolveBasePath($basePath);
    $creds = isset($options["credentials"]) && is_array($options["credentials"])
      ? $options["credentials"]
      : self::loadCredentials($root);

    $url = self::normalizeDeployUrl((string)($creds["url"] ?? ""));
    $token = (string)($creds["token"] ?? "");
    $seed = (string)($creds["seed"] ?? "");

    if ($url === "" || $token === "" || $seed === "" || strlen($token) < 16 || strlen($seed) < 16) {
      return [
        "success"   => false,
        "http_code" => 422,
        "error"     => "Credenciales remotas incompletas o inválidas (DEPLOY_URL, DEPLOY_TOKEN, SEED).",
      ];
    }

    $isHttps = str_starts_with(strtolower($url), "https://");
    $isLocalHttp = self::isLocalHttpUrl($url);
    $allowInsecureHttp = (bool)($options["allowInsecureHttp"] ?? $isLocalHttp);
    if (!$isHttps && !$allowInsecureHttp) {
      return [
        "success"   => false,
        "http_code" => 422,
        "error"     => "DEPLOY_URL remota debe usar HTTPS obligatorio.",
      ];
    }

    $useNonce = array_key_exists("useNonce", $options) ? (bool)$options["useNonce"] : true;
    $sigHeaders = self::buildSignatureHeaders($action, $payloadSha256, $token, $seed, null, $useNonce ? null : "");
    $headers = array_merge(["Accept" => "application/json"], $sigHeaders);

    $allowPrivate = array_key_exists("allowPrivateHosts", $options)
      ? (bool)$options["allowPrivateHosts"]
      : (self::isLoopbackUrl($url) || $allowInsecureHttp);

    $res = SafeHttpClient::postMultipart($url, $fields, [
      "headers"           => $headers,
      "timeout"           => max(5, (int)($options["timeout"] ?? 300)),
      "connectTimeout"    => max(1, (int)($options["connectTimeout"] ?? 10)),
      "requireHttps"      => $isHttps,
      "allowPrivateHosts" => $allowPrivate,
      "allowInsecureSsl"  => (bool)($options["allowInsecureSsl"] ?? false),
      "userAgent"         => (string)($options["userAgent"] ?? "EberFrame-RemoteClient/1.0"),
      "basePath"          => $root,
      "maxBytes"          => max(1048576, (int)($options["maxBytes"] ?? 16777216)),
    ]);

    return self::decodeJsonResponse($res);
  }

  /**
   * Descarga por streaming la respuesta binaria de una acción remota firmada hacia disco,
   * verificando opcionalmente su integridad SHA-256 mediante la cabecera `X-Backup-Sha256`.
   *
   * @param string               $action   Acción remota (ej: `db_pull`).
   * @param array<string, mixed> $payload  Payload JSON de solicitud.
   * @param string               $destPath Ruta final del archivo descargado.
   * @param string|null          $basePath Ruta raíz del proyecto.
   * @param array<string, mixed> $options  Opciones: credentials, timeout, allowInsecureSsl, allowInsecureHttp, allowPrivateHosts, verifyHeaderSha256.
   * @return array{success: bool, path?: string, bytes?: int, sha256?: string, http_code: int, error?: string}
   */
  public static function downloadStream(
    string $action,
    array $payload,
    string $destPath,
    ?string $basePath = null,
    array $options = []
  ): array {
    $root = self::resolveBasePath($basePath);
    $creds = isset($options["credentials"]) && is_array($options["credentials"])
      ? $options["credentials"]
      : self::loadCredentials($root);

    $url = self::normalizeDeployUrl((string)($creds["url"] ?? ""));
    $token = (string)($creds["token"] ?? "");
    $seed = (string)($creds["seed"] ?? "");

    if ($url === "" || $token === "" || $seed === "" || strlen($token) < 16 || strlen($seed) < 16) {
      return [
        "success"   => false,
        "http_code" => 422,
        "error"     => "Credenciales remotas incompletas o inválidas (DEPLOY_URL, DEPLOY_TOKEN, SEED).",
      ];
    }

    $isHttps = str_starts_with(strtolower($url), "https://");
    $isLocalHttp = self::isLocalHttpUrl($url);
    $allowInsecureHttp = (bool)($options["allowInsecureHttp"] ?? $isLocalHttp);
    if (!$isHttps && !$allowInsecureHttp) {
      return [
        "success"   => false,
        "http_code" => 422,
        "error"     => "DEPLOY_URL remota debe usar HTTPS obligatorio.",
      ];
    }

    $rawBody = empty($payload) ? "{}" : (string)json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $payloadSha = strtolower(hash("sha256", $rawBody));
    $sigHeaders = self::buildSignatureHeaders($action, $payloadSha, $token, $seed);
    $headers = array_merge(["Content-Type" => "application/json"], $sigHeaders);

    $partPath = $destPath . ".part." . bin2hex(random_bytes(4));
    $allowPrivate = array_key_exists("allowPrivateHosts", $options)
      ? (bool)$options["allowPrivateHosts"]
      : (self::isLoopbackUrl($url) || $allowInsecureHttp);

    $res = SafeHttpClient::request("POST", $url, [
      "body"              => $rawBody,
      "headers"           => $headers,
      "sink"              => $partPath,
      "timeout"           => max(10, (int)($options["timeout"] ?? 300)),
      "connectTimeout"    => max(1, (int)($options["connectTimeout"] ?? 10)),
      "requireHttps"      => $isHttps,
      "allowPrivateHosts" => $allowPrivate,
      "allowInsecureSsl"  => (bool)($options["allowInsecureSsl"] ?? false),
      "userAgent"         => (string)($options["userAgent"] ?? "EberFrame-Remote/1.0"),
      "basePath"          => $root,
      "maxBytes"          => max(1024, (int)($options["maxBytes"] ?? 268435456)),
    ]);

    $httpCode = (int)($res["httpCode"] ?? 0);
    if (empty($res["success"])) {
      @unlink($partPath);
      if ($httpCode === 0) {
        return [
          "success"   => false,
          "http_code" => 0,
          "error"     => "Error de conexión cURL descargando flujo remoto: " . (string)($res["error"] ?? "sin respuesta"),
        ];
      }
      $errRaw = (string)($res["body"] ?? "");
      $errJson = json_decode($errRaw, true);
      $msg = is_array($errJson) && !empty($errJson["error"])
        ? (string)$errJson["error"]
        : ($errRaw !== "" ? substr($errRaw, 0, 300) : (string)($res["error"] ?? "Error HTTP {$httpCode}"));
      return [
        "success"   => false,
        "http_code" => $httpCode,
        "error"     => "El servidor respondió HTTP {$httpCode}: {$msg}",
      ];
    }

    $actualSha = strtolower((string)@hash_file("sha256", $partPath));
    $verifyHeaderSha = (bool)($options["verifyHeaderSha256"] ?? true);
    if ($verifyHeaderSha) {
      $respHeaders = (array)($res["headers"] ?? []);
      $expectedSha = strtolower((string)($respHeaders["x-backup-sha256"] ?? ""));
      if ($expectedSha === "" || $actualSha === "" || !hash_equals($expectedSha, $actualSha)) {
        @unlink($partPath);
        return [
          "success"   => false,
          "http_code" => $httpCode,
          "error"     => "Error de integridad: el SHA-256 del respaldo descargado no coincide con X-Backup-Sha256.",
        ];
      }
    }

    $destDir = dirname($destPath);
    if (!is_dir($destDir)) {
      @mkdir($destDir, 0755, true);
    }

    if (!@rename($partPath, $destPath)) {
      if (!@copy($partPath, $destPath)) {
        @unlink($partPath);
        return [
          "success"   => false,
          "http_code" => 500,
          "error"     => "Error al mover el archivo verificado hacia '{$destPath}'.",
        ];
      }
      @unlink($partPath);
    }

    return [
      "success"   => true,
      "http_code" => 200,
      "path"      => $destPath,
      "bytes"     => (int)@filesize($destPath),
      "sha256"    => $actualSha,
    ];
  }

  /**
   * Normaliza la respuesta JSON devuelta por `SafeHttpClient::request()`.
   *
   * @param array<string, mixed> $res Respuesta cruda de `SafeHttpClient`.
   * @return array<string, mixed>
   */
  private static function decodeJsonResponse(array $res): array
  {
    $httpCode = (int)($res["httpCode"] ?? 0);
    $raw = (string)($res["body"] ?? "");

    if ($httpCode === 0 && empty($res["success"])) {
      return [
        "success"   => false,
        "http_code" => 0,
        "error"     => "Error de conexión con producción: " . (string)($res["error"] ?? "sin respuesta"),
      ];
    }

    $json = json_decode($raw, true);
    if ($httpCode === 200 && is_array($json) && !empty($json["success"])) {
      $json["http_code"] = 200;
      return $json;
    }

    $msg = is_array($json) && !empty($json["error"])
      ? (string)$json["error"]
      : ($raw !== "" ? ("Respuesta HTTP {$httpCode}: " . substr($raw, 0, 300)) : ("Respuesta HTTP {$httpCode} del servidor remoto"));

    return [
      "success"   => false,
      "http_code" => $httpCode,
      "error"     => $msg,
    ];
  }
}
