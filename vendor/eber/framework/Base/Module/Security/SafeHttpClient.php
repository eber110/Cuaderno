<?php

namespace Base\Module\Security;

use Base\Module\SecurityModule;

/**
 * Cliente HTTP cURL endurecido contra SSRF, DNS Rebinding, redirecciones inseguras,
 * fugas TLS y agotamiento de memoria por respuestas gigantes.
 */
class SafeHttpClient
{
  /**
   * Rangos CIDR adicionales bloqueados más allá de FILTER_FLAG_NO_PRIV_RANGE | NO_RES_RANGE.
   */
  private const BLOCKED_CIDRS = [
    '0.0.0.0/8',
    '10.0.0.0/8',
    '100.64.0.0/10',
    '127.0.0.0/8',
    '169.254.0.0/16',
    '172.16.0.0/12',
    '192.0.0.0/24',
    '192.0.2.0/24',
    '192.168.0.0/16',
    '198.18.0.0/15',
    '198.51.100.0/24',
    '203.0.113.0/24',
    '224.0.0.0/4',
    '240.0.0.0/4',
    '::/128',
    '::1/128',
    'fc00::/7',
    'fe80::/10',
    'ff00::/8',
  ];

  /**
   * Verifica si una IP (IPv4 o IPv6, incluyendo mapeadas ::ffff:x.x.x.x) es pública y enrutable.
   */
  public static function isPublicIp(string $ip): bool
  {
    $clean = trim($ip, "[] \t\n\r\0\x0B");
    if (filter_var($clean, FILTER_VALIDATE_IP) === false) {
      return false;
    }

    // Extraer IPv4 si es dirección IPv6 mapeada ::ffff:x.x.x.x
    if (stripos($clean, '::ffff:') === 0) {
      $mapped = substr($clean, 7);
      if (filter_var($mapped, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
        $clean = $mapped;
      }
    }

    if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
      return false;
    }

    foreach (self::BLOCKED_CIDRS as $cidr) {
      if (SecurityModule::isIpInCidr($clean, $cidr)) {
        return false;
      }
    }

    return true;
  }

  /**
   * Normaliza una URL HTTP/HTTPS forzando esquema y host en minúsculas y bloqueando
   * caracteres de control o esquemas inseguros (mitigación CVE-2026-128064).
   *
   * @param string $url URL de entrada.
   * @param bool $requireHttps Si es true, exige esquema https://.
   * @return string|null URL normalizada o null si es inválida/insegura.
   */
  public static function normalizeUrl(string $url, bool $requireHttps = false): ?string
  {
    $clean = str_replace(["\r", "\n", "\0"], '', trim($url));
    $clean = preg_replace('/[\x00-\x1F\x7F]/', '', $clean) ?? '';
    if ($clean === '' || filter_var($clean, FILTER_VALIDATE_URL) === false) {
      return null;
    }

    $parsed = @parse_url($clean);
    if (!is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
      return null;
    }

    $scheme = strtolower((string)$parsed['scheme']);
    $allowedSchemes = $requireHttps ? ['https'] : ['http', 'https'];
    if (!in_array($scheme, $allowedSchemes, true)) {
      return null;
    }

    // Rechazar credenciales embebidas en URL
    if (isset($parsed['user']) || isset($parsed['pass'])) {
      return null;
    }

    $host = strtolower(trim((string)$parsed['host']));
    $normalized = $scheme . '://' . $host;
    if (isset($parsed['port'])) {
      $normalized .= ':' . (int)$parsed['port'];
    }
    $normalized .= (string)($parsed['path'] ?? '');
    if (isset($parsed['query']) && $parsed['query'] !== '') {
      $normalized .= '?' . $parsed['query'];
    }
    if (isset($parsed['fragment']) && $parsed['fragment'] !== '') {
      $normalized .= '#' . $parsed['fragment'];
    }

    return $normalized;
  }

  /**
   * Crea un callback CURLOPT_HEADERFUNCTION que rechaza cabeceras HTTP plegadas
   * en múltiples líneas (obs-fold) y acota cantidad/tamaño total (mitigación CVE-2026-127960).
   *
   * @param int $maxHeaders Número máximo de líneas de cabecera aceptadas.
   * @param int $maxLineBytes Longitud máxima por línea de cabecera.
   * @param int $maxTotalBytes Tamaño máximo acumulado de cabeceras.
   * @param array|null $capturedHeaders Array asociativo opcional donde almacenar cabeceras en minúsculas.
   * @param bool|null $aborted Referencia booleana que pasa a true si se aborta por cabecera maliciosa.
   * @return callable
   */
  public static function createHeaderGuard(
    int $maxHeaders = 128,
    int $maxLineBytes = 8192,
    int $maxTotalBytes = 32768,
    ?array &$capturedHeaders = null,
    ?bool &$aborted = null
  ): callable {
    $count = 0;
    $totalBytes = 0;

    return static function ($ch, string $line) use ($maxHeaders, $maxLineBytes, $maxTotalBytes, &$capturedHeaders, &$aborted, &$count, &$totalBytes): int {
      $len = strlen($line);
      if ($len > $maxLineBytes) {
        $aborted = true;
        return 0;
      }

      // Rechazar líneas plegadas (obs-fold: comienzan con espacio o tabulación)
      if ($len > 0 && ($line[0] === ' ' || $line[0] === "\t")) {
        $aborted = true;
        return 0;
      }

      $totalBytes += $len;
      $count++;
      if ($count > $maxHeaders || $totalBytes > $maxTotalBytes) {
        $aborted = true;
        return 0;
      }

      if ($capturedHeaders !== null) {
        $trimmed = trim($line);
        if (str_starts_with(strtoupper($trimmed), 'HTTP/')) {
          $capturedHeaders = [];
        } elseif ($trimmed !== '' && str_contains($trimmed, ':')) {
          [$name, $value] = explode(':', $trimmed, 2);
          $capturedHeaders[strtolower(trim($name))] = trim($value);
        }
      }

      return $len;
    };
  }

  /**
   * Resuelve una ubicación relativa o absoluta de cabecera Location contra la URL actual.
   */
  private static function resolveRedirectTarget(string $baseUrl, string $location): ?string
  {
    $loc = str_replace(["\r", "\n", "\0"], '', trim($location));
    if ($loc === '') {
      return null;
    }

    if (preg_match('#^[a-z][a-z0-9+\-.]*://#i', $loc)) {
      return $loc;
    }

    $base = @parse_url($baseUrl);
    if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
      return null;
    }

    $scheme = strtolower((string)$base['scheme']);
    $host = strtolower((string)$base['host']);
    $port = isset($base['port']) ? ':' . (int)$base['port'] : '';

    if (str_starts_with($loc, '//')) {
      return $scheme . ':' . $loc;
    }

    if (str_starts_with($loc, '/')) {
      return $scheme . '://' . $host . $port . $loc;
    }

    $basePath = (string)($base['path'] ?? '/');
    $dir = rtrim(dirname($basePath), '/');
    return $scheme . '://' . $host . $port . ($dir !== '' ? $dir : '') . '/' . $loc;
  }

  /**
   * Resuelve todas las IPs (IPv4 e IPv6) de un host, valida que todas sean públicas
   * y prepara entradas para CURLOPT_RESOLVE evitando TOCTOU / DNS Rebinding.
   *
   * @return array{ok: bool, error?: string, status?: int, url?: string, host?: string, port?: int, ip?: string, resolve?: array<int, string>}
   */
  public static function validateUrlAndResolve(
    string $url,
    array $allowedDomains = [],
    array $allowedPorts = [80, 443],
    bool $requireHttps = false
  ): array {
    $normalizedUrl = self::normalizeUrl($url, $requireHttps);
    if ($normalizedUrl === null) {
      return ['ok' => false, 'status' => 400, 'error' => 'URL o esquema no permitido'];
    }

    $parsed = parse_url($normalizedUrl);
    $scheme = strtolower((string)($parsed['scheme'] ?? ''));
    $host = strtolower(trim((string)($parsed['host'] ?? ''), '[]'));
    $port = isset($parsed['port']) ? (int)$parsed['port'] : ($scheme === 'https' ? 443 : 80);

    if ($host === '' || !in_array($scheme, $requireHttps ? ['https'] : ['http', 'https'], true)) {
      return ['ok' => false, 'status' => 400, 'error' => 'Protocolo o host no permitido'];
    }

    if (!in_array($port, $allowedPorts, true)) {
      return ['ok' => false, 'status' => 403, 'error' => 'Puerto destino no permitido'];
    }

    if (!empty($allowedDomains)) {
      $domainAllowed = false;
      foreach ($allowedDomains as $domain) {
        $d = strtolower(trim((string)$domain));
        if ($d !== '' && ($host === $d || str_ends_with($host, '.' . $d))) {
          $domainAllowed = true;
          break;
        }
      }
      if (!$domainAllowed) {
        return ['ok' => false, 'status' => 403, 'error' => 'Dominio no permitido'];
      }
    }

    $resolvedIps = [];
    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
      $resolvedIps[] = $host;
    } else {
      $recordsA = @dns_get_record($host, DNS_A) ?: [];
      foreach ($recordsA as $rec) {
        if (!empty($rec['ip'])) {
          $resolvedIps[] = (string)$rec['ip'];
        }
      }

      $recordsAAAA = @dns_get_record($host, DNS_AAAA) ?: [];
      foreach ($recordsAAAA as $rec) {
        if (!empty($rec['ipv6'])) {
          $resolvedIps[] = (string)$rec['ipv6'];
        }
      }

      if (empty($resolvedIps)) {
        $fallback = @gethostbynamel($host);
        if (is_array($fallback)) {
          $resolvedIps = $fallback;
        }
      }
    }

    $resolvedIps = array_values(array_unique(array_filter($resolvedIps)));
    if (empty($resolvedIps)) {
      return ['ok' => false, 'status' => 404, 'error' => 'No se pudo resolver el host'];
    }

    foreach ($resolvedIps as $ip) {
      if (!self::isPublicIp($ip)) {
        return ['ok' => false, 'status' => 403, 'error' => 'Acceso a dirección IP privada o reservada denegado'];
      }
    }

    $pinnedIp = $resolvedIps[0];
    $formattedPin = str_contains($pinnedIp, ':') ? "[{$pinnedIp}]" : $pinnedIp;

    return [
      'ok' => true,
      'url' => $normalizedUrl,
      'host' => $host,
      'port' => $port,
      'ip' => $pinnedIp,
      'resolve' => ["{$host}:{$port}:{$formattedPin}"],
    ];
  }

  /**
   * Resuelve la ruta al archivo CA bundle (certificados raíz) si está disponible.
   *
   * @param string|null $basePath Ruta raíz opcional del proyecto.
   * @return string|null Ruta al archivo cacert.pem o null si no se encontró.
   */
  public static function resolveCaBundle(?string $basePath = null): ?string
  {
    if (class_exists('\\Composer\\CaBundle\\CaBundle')) {
      $path = \Composer\CaBundle\CaBundle::getSystemCaRootBundlePath();
      if (is_string($path) && $path !== '' && is_file($path)) {
        return $path;
      }
    }

    $candidates = [];
    if ($basePath !== null && $basePath !== '') {
      $root = rtrim(str_replace('\\', '/', $basePath), '/');
      $candidates[] = $root . '/vendor/composer/ca-bundle/res/cacert.pem';
    }
    $candidates[] = str_replace('\\', '/', dirname(__DIR__, 3)) . '/vendor/composer/ca-bundle/res/cacert.pem';
    if (defined('ROOT_PATH')) {
      $candidates[] = rtrim(str_replace('\\', '/', (string)ROOT_PATH), '/') . '/vendor/composer/ca-bundle/res/cacert.pem';
    }

    foreach (array_unique($candidates) as $cand) {
      if (is_file($cand)) {
        return $cand;
      }
    }

    return null;
  }

  /**
   * Realiza una petición HTTP/HTTPS segura (GET/POST/PUT/PATCH/DELETE) con validación SSRF/DNS pinning,
   * protección contra cabeceras plegadas (obs-fold), límite de tamaño y soporte JSON/multipart/streaming.
   *
   * @param string $method Método HTTP: GET, POST, PUT, PATCH o DELETE.
   * @param string $url URL de destino.
   * @param array $options Opciones:
   *   - headers: array<int|string, string>
   *   - body: string|array|null
   *   - json: mixed
   *   - multipart: array<string, mixed>
   *   - timeout: int (default: 30)
   *   - connectTimeout: int (default: 10)
   *   - maxBytes: int (default: 10485760, o 268435456 si se usa sink)
   *   - userAgent: string
   *   - requireHttps: bool (default: false)
   *   - allowedDomains: array<int, string>
   *   - allowedPorts: array<int, int>
   *   - allowPrivateHosts: bool (default: false)
   *   - allowInsecureSsl: bool (default: false)
   *   - caBundle: string|null
   *   - basePath: string|null
   *   - sink: string|null (ruta de archivo destino para streaming)
   * @return array{success: bool, httpCode: int, contentType: string, headers: array<string, string>, body: string, bytes: int, error: string|null, status: int}
   */
  public static function request(string $method, string $url, array $options = []): array
  {
    $normalizedMethod = strtoupper(trim($method));
    if (!in_array($normalizedMethod, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
      return [
        'success' => false,
        'httpCode' => 0,
        'contentType' => '',
        'headers' => [],
        'body' => '',
        'bytes' => 0,
        'error' => "Método HTTP no soportado: {$normalizedMethod}",
        'status' => 400,
      ];
    }

    if (!function_exists('curl_init')) {
      return [
        'success' => false,
        'httpCode' => 0,
        'contentType' => '',
        'headers' => [],
        'body' => '',
        'bytes' => 0,
        'error' => 'La extensión cURL de PHP es requerida para realizar peticiones HTTP.',
        'status' => 500,
      ];
    }

    $requireHttps = (bool)($options['requireHttps'] ?? false);
    $allowPrivateHosts = (bool)($options['allowPrivateHosts'] ?? false);
    $allowInsecureSsl = (bool)($options['allowInsecureSsl'] ?? false);
    $allowedDomains = (array)($options['allowedDomains'] ?? []);
    $hasExplicitPorts = array_key_exists('allowedPorts', $options);
    $allowedPorts = $hasExplicitPorts
      ? array_map('intval', (array)$options['allowedPorts'])
      : ($requireHttps ? [443] : [80, 443]);
    $timeout = max(1, (int)($options['timeout'] ?? 30));
    $connectTimeout = max(1, (int)($options['connectTimeout'] ?? 10));
    $sinkPath = isset($options['sink']) && is_string($options['sink']) && $options['sink'] !== ''
      ? $options['sink']
      : null;
    $defaultMaxBytes = $sinkPath !== null ? 268435456 : 10485760;
    $maxBytes = max(1024, (int)($options['maxBytes'] ?? $defaultMaxBytes));
    $userAgent = (string)($options['userAgent'] ?? 'EberFrame-SafeClient/1.0');
    $basePath = isset($options['basePath']) && is_string($options['basePath']) ? $options['basePath'] : null;
    $caBundle = isset($options['caBundle']) && is_string($options['caBundle']) && $options['caBundle'] !== ''
      ? $options['caBundle']
      : self::resolveCaBundle($basePath);

    $resolveEntries = null;
    if (!$allowPrivateHosts) {
      $validation = self::validateUrlAndResolve($url, $allowedDomains, $allowedPorts, $requireHttps);
      if (empty($validation['ok'])) {
        return [
          'success' => false,
          'httpCode' => 0,
          'contentType' => '',
          'headers' => [],
          'body' => '',
          'bytes' => 0,
          'error' => (string)($validation['error'] ?? 'URL rechazada'),
          'status' => (int)($validation['status'] ?? 403),
        ];
      }
      $targetUrl = (string)$validation['url'];
      $resolveEntries = $validation['resolve'] ?? null;
    } else {
      $targetUrl = self::normalizeUrl($url, $requireHttps);
      if ($targetUrl === null) {
        return [
          'success' => false,
          'httpCode' => 0,
          'contentType' => '',
          'headers' => [],
          'body' => '',
          'bytes' => 0,
          'error' => 'URL o esquema no permitido',
          'status' => 400,
        ];
      }

      $parsed = parse_url($targetUrl);
      $scheme = strtolower((string)($parsed['scheme'] ?? ''));
      $host = strtolower(trim((string)($parsed['host'] ?? ''), '[]'));
      $port = isset($parsed['port']) ? (int)$parsed['port'] : ($scheme === 'https' ? 443 : 80);

      if ($hasExplicitPorts && !in_array($port, $allowedPorts, true)) {
        return [
          'success' => false,
          'httpCode' => 0,
          'contentType' => '',
          'headers' => [],
          'body' => '',
          'bytes' => 0,
          'error' => 'Puerto destino no permitido',
          'status' => 403,
        ];
      }

      if (!empty($allowedDomains)) {
        $domainAllowed = false;
        foreach ($allowedDomains as $domain) {
          $d = strtolower(trim((string)$domain));
          if ($d !== '' && ($host === $d || str_ends_with($host, '.' . $d))) {
            $domainAllowed = true;
            break;
          }
        }
        if (!$domainAllowed) {
          return [
            'success' => false,
            'httpCode' => 0,
            'contentType' => '',
            'headers' => [],
            'body' => '',
            'bytes' => 0,
            'error' => 'Dominio no permitido',
            'status' => 403,
          ];
        }
      }
    }

    $headerMap = [];
    foreach ((array)($options['headers'] ?? []) as $hKey => $hVal) {
      if (is_int($hKey)) {
        $line = str_replace(["\r", "\n", "\0"], '', (string)$hVal);
        if (str_contains($line, ':')) {
          [$name, $val] = explode(':', $line, 2);
          $cleanName = trim($name);
          if ($cleanName !== '') {
            $headerMap[strtolower($cleanName)] = $cleanName . ': ' . trim($val);
          }
        }
      } else {
        $cleanName = trim(str_replace(["\r", "\n", "\0"], '', (string)$hKey));
        $cleanVal = trim(str_replace(["\r", "\n", "\0"], '', (string)$hVal));
        if ($cleanName !== '') {
          $headerMap[strtolower($cleanName)] = $cleanName . ': ' . $cleanVal;
        }
      }
    }

    $postFields = null;
    if (array_key_exists('multipart', $options) && is_array($options['multipart'])) {
      $postFields = $options['multipart'];
      unset($headerMap['content-type']);
    } elseif (array_key_exists('json', $options) && $options['json'] !== null) {
      $encoded = json_encode($options['json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
      if ($encoded === false) {
        return [
          'success' => false,
          'httpCode' => 0,
          'contentType' => '',
          'headers' => [],
          'body' => '',
          'bytes' => 0,
          'error' => 'No se pudo serializar el payload JSON',
          'status' => 400,
        ];
      }
      $postFields = $encoded;
      if (!isset($headerMap['content-type'])) {
        $headerMap['content-type'] = 'Content-Type: application/json';
      }
    } elseif (array_key_exists('body', $options) && $options['body'] !== null) {
      if (is_array($options['body'])) {
        $postFields = http_build_query($options['body']);
        if (!isset($headerMap['content-type'])) {
          $headerMap['content-type'] = 'Content-Type: application/x-www-form-urlencoded';
        }
      } else {
        $postFields = (string)$options['body'];
      }
    }

    $sinkFp = null;
    if ($sinkPath !== null) {
      $sinkDir = dirname($sinkPath);
      if (!is_dir($sinkDir)) {
        @mkdir($sinkDir, 0755, true);
      }
      $sinkFp = @fopen($sinkPath, 'wb');
      if ($sinkFp === false) {
        return [
          'success' => false,
          'httpCode' => 0,
          'contentType' => '',
          'headers' => [],
          'body' => '',
          'bytes' => 0,
          'error' => 'No se pudo abrir el archivo destino para streaming',
          'status' => 500,
        ];
      }
    }

    $body = '';
    $writtenBytes = 0;
    $sizeExceeded = false;
    $headerAborted = false;
    $capturedHeaders = [];
    $allowedProtoMask = $requireHttps ? CURLPROTO_HTTPS : (CURLPROTO_HTTP | CURLPROTO_HTTPS);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $targetUrl);
    if (!empty($resolveEntries)) {
      curl_setopt($ch, CURLOPT_RESOLVE, $resolveEntries);
    }
    curl_setopt($ch, CURLOPT_PROTOCOLS, $allowedProtoMask);
    curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, $allowedProtoMask);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $connectTimeout);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
    curl_setopt($ch, CURLOPT_HEADERFUNCTION, self::createHeaderGuard(128, 8192, 32768, $capturedHeaders, $headerAborted));

    if ($normalizedMethod === 'GET') {
      curl_setopt($ch, CURLOPT_HTTPGET, true);
    } elseif ($normalizedMethod === 'POST') {
      curl_setopt($ch, CURLOPT_POST, true);
      curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields ?? '');
    } else {
      curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $normalizedMethod);
      if ($postFields !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
      }
    }

    if (!empty($headerMap)) {
      curl_setopt($ch, CURLOPT_HTTPHEADER, array_values($headerMap));
    }

    if ($allowInsecureSsl) {
      curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
      curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    } else {
      curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
      curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
      if ($caBundle !== null && is_file($caBundle)) {
        curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
      }
    }

    if ($sinkFp !== null) {
      curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($curlHandle, string $chunk) use ($sinkFp, &$body, &$writtenBytes, &$sizeExceeded, $maxBytes): int {
        $len = strlen($chunk);
        $codeNow = (int)curl_getinfo($curlHandle, CURLINFO_HTTP_CODE);
        if ($codeNow >= 200 && $codeNow < 300) {
          if ($writtenBytes + $len > $maxBytes) {
            $sizeExceeded = true;
            return 0;
          }
          $w = fwrite($sinkFp, $chunk);
          if ($w !== $len) {
            return 0;
          }
          $writtenBytes += $len;
          return $len;
        }

        if (strlen($body) < 65536) {
          $body .= substr($chunk, 0, 65536 - strlen($body));
        }
        return $len;
      });
    } else {
      curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($curlHandle, string $chunk) use (&$body, &$sizeExceeded, $maxBytes): int {
        $len = strlen($chunk);
        if (strlen($body) + $len > $maxBytes) {
          $sizeExceeded = true;
          return 0;
        }
        $body .= $chunk;
        return $len;
      });
    }

    curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = (string)(curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: '');
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($sinkFp !== null) {
      @fflush($sinkFp);
      @fclose($sinkFp);
    }

    if ($headerAborted) {
      if ($sinkPath !== null && is_file($sinkPath)) {
        @unlink($sinkPath);
      }
      return [
        'success' => false,
        'httpCode' => $httpCode,
        'contentType' => $contentType,
        'headers' => $capturedHeaders,
        'body' => '',
        'bytes' => 0,
        'error' => 'Cabeceras HTTP remotas inválidas o excesivas (posible obs-fold)',
        'status' => 502,
      ];
    }

    if ($sizeExceeded) {
      if ($sinkPath !== null && is_file($sinkPath)) {
        @unlink($sinkPath);
      }
      return [
        'success' => false,
        'httpCode' => $httpCode,
        'contentType' => $contentType,
        'headers' => $capturedHeaders,
        'body' => '',
        'bytes' => 0,
        'error' => 'El recurso remoto excede el tamaño máximo permitido',
        'status' => 413,
      ];
    }

    if ($curlError !== '' || $httpCode < 200 || $httpCode >= 300) {
      if ($sinkPath !== null && is_file($sinkPath)) {
        @unlink($sinkPath);
      }
      return [
        'success' => false,
        'httpCode' => $httpCode,
        'contentType' => $contentType,
        'headers' => $capturedHeaders,
        'body' => $body,
        'bytes' => 0,
        'error' => $curlError !== '' ? $curlError : "El servidor respondió con código HTTP {$httpCode}",
        'status' => $httpCode >= 400 ? $httpCode : ($curlError !== '' ? 0 : 502),
      ];
    }

    return [
      'success' => true,
      'httpCode' => $httpCode,
      'contentType' => $contentType,
      'headers' => $capturedHeaders,
      'body' => $body,
      'bytes' => $sinkPath !== null ? $writtenBytes : strlen($body),
      'error' => null,
      'status' => $httpCode,
    ];
  }

  /**
   * Envía una petición POST con cuerpo JSON serializado de forma segura.
   *
   * @param string $url URL destino.
   * @param array $payload Datos a codificar en JSON.
   * @param array $options Opciones adicionales compatibles con SafeHttpClient::request().
   * @return array{success: bool, httpCode: int, contentType: string, headers: array<string, string>, body: string, bytes: int, error: string|null, status: int}
   */
  public static function postJson(string $url, array $payload, array $options = []): array
  {
    $options['json'] = $payload;
    return self::request('POST', $url, $options);
  }

  /**
   * Envía una petición POST multipart/form-data de forma segura (archivos CURLFile y campos).
   *
   * @param string $url URL destino.
   * @param array $fields Campos multipart (incluyendo instancias de \CURLFile).
   * @param array $options Opciones adicionales compatibles con SafeHttpClient::request().
   * @return array{success: bool, httpCode: int, contentType: string, headers: array<string, string>, body: string, bytes: int, error: string|null, status: int}
   */
  public static function postMultipart(string $url, array $fields, array $options = []): array
  {
    $options['multipart'] = $fields;
    return self::request('POST', $url, $options);
  }

  /**
   * Realiza una petición GET segura con DNS pinning (CURLOPT_RESOLVE), TLS estricto,
   * normalización de esquema/redirecciones y protección contra cabeceras plegadas (CVE-2026-128064 / CVE-2026-127960).
   *
   * @return array{success: bool, httpCode: int, contentType: string, body: string, error: string|null, status: int}
   */
  public static function fetch(string $url, array $options = []): array
  {
    $allowedDomains = (array)($options['allowedDomains'] ?? []);
    $requireHttps = (bool)($options['requireHttps'] ?? false);
    $allowedPorts = (array)($options['allowedPorts'] ?? ($requireHttps ? [443] : [80, 443]));
    $timeout = (int)($options['timeout'] ?? 15);
    $connectTimeout = (int)($options['connectTimeout'] ?? 5);
    $maxBytes = (int)($options['maxBytes'] ?? 5242880); // 5 MB por defecto
    $userAgent = (string)($options['userAgent'] ?? 'Mozilla/5.0 (compatible; FrameSafeClient/1.0)');

    $validation = self::validateUrlAndResolve($url, $allowedDomains, $allowedPorts, $requireHttps);
    if (empty($validation['ok'])) {
      return [
        'success' => false,
        'httpCode' => 0,
        'contentType' => '',
        'body' => '',
        'error' => (string)($validation['error'] ?? 'URL rechazada'),
        'status' => (int)($validation['status'] ?? 403),
      ];
    }

    $targetUrl = (string)$validation['url'];
    $body = '';
    $sizeExceeded = false;
    $headerAborted = false;
    $capturedHeaders = [];
    $allowedProtoMask = $requireHttps ? CURLPROTO_HTTPS : (CURLPROTO_HTTP | CURLPROTO_HTTPS);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $targetUrl);
    curl_setopt($ch, CURLOPT_RESOLVE, $validation['resolve']);
    curl_setopt($ch, CURLOPT_PROTOCOLS, $allowedProtoMask);
    curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, $allowedProtoMask);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $connectTimeout);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
    curl_setopt($ch, CURLOPT_HEADERFUNCTION, self::createHeaderGuard(128, 8192, 32768, $capturedHeaders, $headerAborted));

    if (defined('CURLOPT_MAXFILESIZE')) {
      curl_setopt($ch, CURLOPT_MAXFILESIZE, $maxBytes);
    }

    $caBundle = self::resolveCaBundle(isset($options['basePath']) ? (string)$options['basePath'] : null);
    if ($caBundle !== null && is_file($caBundle)) {
      curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
    }

    curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($curlHandle, string $chunk) use (&$body, &$sizeExceeded, $maxBytes): int {
      $len = strlen($chunk);
      if (strlen($body) + $len > $maxBytes) {
        $sizeExceeded = true;
        return 0; // Aborta descarga al superar el límite máximo de bytes
      }
      $body .= $chunk;
      return $len;
    });

    curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = (string)(curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: '');
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($headerAborted) {
      return [
        'success' => false,
        'httpCode' => $httpCode,
        'contentType' => $contentType,
        'body' => '',
        'error' => 'Cabeceras HTTP remotas inválidas o excesivas (posible obs-fold)',
        'status' => 502,
      ];
    }

    if ($sizeExceeded) {
      return [
        'success' => false,
        'httpCode' => $httpCode,
        'contentType' => $contentType,
        'body' => '',
        'error' => 'El recurso remoto excede el tamaño máximo permitido',
        'status' => 413,
      ];
    }

    if ($curlError !== '' || $httpCode < 200 || $httpCode >= 300 || $body === '') {
      return [
        'success' => false,
        'httpCode' => $httpCode,
        'contentType' => $contentType,
        'body' => '',
        'error' => $curlError ?: 'No se pudo obtener el recurso remoto',
        'status' => $httpCode >= 400 ? $httpCode : 404,
      ];
    }

    return [
      'success' => true,
      'httpCode' => $httpCode,
      'contentType' => $contentType,
      'body' => $body,
      'error' => null,
      'status' => 200,
    ];
  }

  /**
   * Descarga un recurso remoto en streaming hacia un archivo local con validación manual
   * de redirecciones (prohibiendo degradación HTTPS -> HTTP y esquemas en mayúsculas),
   * DNS pinning, protección contra cabeceras plegadas y escritura atómica.
   *
   * @param string $url URL origen.
   * @param string $destPath Ruta de destino final en disco.
   * @param array $options Opciones: requireHttps, allowedDomains, allowedPorts, maxRedirects, timeout, connectTimeout, maxBytes, userAgent, allowInsecureSsl.
   * @return array{success: bool, httpCode: int, bytes: int, finalUrl: string, error: string|null, status: int}
   */
  public static function downloadToFile(string $url, string $destPath, array $options = []): array
  {
    $requireHttps = (bool)($options['requireHttps'] ?? true);
    $allowedDomains = (array)($options['allowedDomains'] ?? []);
    $allowedPorts = (array)($options['allowedPorts'] ?? ($requireHttps ? [443] : [80, 443]));
    $maxRedirects = max(0, min(10, (int)($options['maxRedirects'] ?? 0)));
    $timeout = max(1, (int)($options['timeout'] ?? 120));
    $connectTimeout = max(1, (int)($options['connectTimeout'] ?? 10));
    $maxBytes = max(1024, (int)($options['maxBytes'] ?? 104857600)); // 100 MB por defecto
    $userAgent = (string)($options['userAgent'] ?? 'EberFrame-SafeClient/1.0');
    $allowInsecureSsl = (bool)($options['allowInsecureSsl'] ?? false);

    $currentUrl = $url;
    $mustStayHttps = $requireHttps || str_starts_with(strtolower(trim($url)), 'https://');

    for ($hop = 0; $hop <= $maxRedirects; $hop++) {
      $validation = self::validateUrlAndResolve($currentUrl, $allowedDomains, $allowedPorts, $mustStayHttps);
      if (empty($validation['ok'])) {
        return [
          'success' => false,
          'httpCode' => 0,
          'bytes' => 0,
          'finalUrl' => $currentUrl,
          'error' => (string)($validation['error'] ?? 'URL rechazada'),
          'status' => (int)($validation['status'] ?? 403),
        ];
      }

      $targetUrl = (string)$validation['url'];
      $tmpFile = $destPath . '.tmp.' . bin2hex(random_bytes(6));
      $fp = @fopen($tmpFile, 'wb');
      if ($fp === false) {
        return [
          'success' => false,
          'httpCode' => 0,
          'bytes' => 0,
          'finalUrl' => $targetUrl,
          'error' => 'No se pudo crear el archivo temporal de descarga',
          'status' => 500,
        ];
      }

      $writtenBytes = 0;
      $sizeExceeded = false;
      $headerAborted = false;
      $capturedHeaders = [];
      $protoMask = $mustStayHttps ? CURLPROTO_HTTPS : (CURLPROTO_HTTP | CURLPROTO_HTTPS);

      $ch = curl_init();
      curl_setopt($ch, CURLOPT_URL, $targetUrl);
      curl_setopt($ch, CURLOPT_RESOLVE, $validation['resolve']);
      curl_setopt($ch, CURLOPT_PROTOCOLS, $protoMask);
      curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, $protoMask);
      curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
      curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $connectTimeout);
      curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
      curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
      curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
      curl_setopt($ch, CURLOPT_HEADERFUNCTION, self::createHeaderGuard(128, 8192, 32768, $capturedHeaders, $headerAborted));

      if ($allowInsecureSsl) {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
      } else {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        $caBundle = self::resolveCaBundle(isset($options['basePath']) ? (string)$options['basePath'] : null);
        if ($caBundle !== null && is_file($caBundle)) {
          curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
        }
      }

      curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($curlHandle, string $chunk) use ($fp, &$writtenBytes, &$sizeExceeded, $maxBytes): int {
        $len = strlen($chunk);
        if ($writtenBytes + $len > $maxBytes) {
          $sizeExceeded = true;
          return 0;
        }
        $w = fwrite($fp, $chunk);
        if ($w !== $len) {
          return 0;
        }
        $writtenBytes += $len;
        return $len;
      });

      curl_exec($ch);
      $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
      $curlError = curl_error($ch);
      curl_close($ch);

      @fflush($fp);
      @fclose($fp);

      if ($headerAborted) {
        @unlink($tmpFile);
        return [
          'success' => false,
          'httpCode' => $httpCode,
          'bytes' => 0,
          'finalUrl' => $targetUrl,
          'error' => 'Cabeceras HTTP remotas inválidas o excesivas (posible obs-fold)',
          'status' => 502,
        ];
      }

      if ($sizeExceeded) {
        @unlink($tmpFile);
        return [
          'success' => false,
          'httpCode' => $httpCode,
          'bytes' => 0,
          'finalUrl' => $targetUrl,
          'error' => 'La descarga excede el tamaño máximo permitido',
          'status' => 413,
        ];
      }

      if (in_array($httpCode, [301, 302, 303, 307, 308], true) && isset($capturedHeaders['location'])) {
        @unlink($tmpFile);
        if ($hop >= $maxRedirects) {
          return [
            'success' => false,
            'httpCode' => $httpCode,
            'bytes' => 0,
            'finalUrl' => $targetUrl,
            'error' => 'Se superó el número máximo de redirecciones permitidas',
            'status' => 502,
          ];
        }
        $nextUrl = self::resolveRedirectTarget($targetUrl, (string)$capturedHeaders['location']);
        if ($nextUrl === null) {
          return [
            'success' => false,
            'httpCode' => $httpCode,
            'bytes' => 0,
            'finalUrl' => $targetUrl,
            'error' => 'Redirección HTTP inválida o bloqueada',
            'status' => 502,
          ];
        }
        // Impedir cualquier degradación de HTTPS hacia HTTP en redirecciones (CVE-2026-128064)
        $normalizedNext = self::normalizeUrl($nextUrl, $mustStayHttps);
        if ($normalizedNext === null) {
          return [
            'success' => false,
            'httpCode' => $httpCode,
            'bytes' => 0,
            'finalUrl' => $targetUrl,
            'error' => 'Redirección bloqueada: degradación TLS o esquema no permitido (CVE-2026-128064)',
            'status' => 403,
          ];
        }
        $currentUrl = $normalizedNext;
        continue;
      }

      if ($curlError !== '' || $httpCode < 200 || $httpCode >= 300 || $writtenBytes === 0) {
        @unlink($tmpFile);
        return [
          'success' => false,
          'httpCode' => $httpCode,
          'bytes' => 0,
          'finalUrl' => $targetUrl,
          'error' => $curlError ?: "Fallo en la descarga remota (HTTP {$httpCode})",
          'status' => $httpCode >= 400 ? $httpCode : 502,
        ];
      }

      $destDir = dirname($destPath);
      if (!is_dir($destDir)) {
        @mkdir($destDir, 0755, true);
      }

      if (!@rename($tmpFile, $destPath)) {
        @unlink($tmpFile);
        return [
          'success' => false,
          'httpCode' => $httpCode,
          'bytes' => 0,
          'finalUrl' => $targetUrl,
          'error' => 'No se pudo mover el archivo descargado al destino final',
          'status' => 500,
        ];
      }

      return [
        'success' => true,
        'httpCode' => $httpCode,
        'bytes' => $writtenBytes,
        'finalUrl' => $targetUrl,
        'error' => null,
        'status' => 200,
      ];
    }

    return [
      'success' => false,
      'httpCode' => 0,
      'bytes' => 0,
      'finalUrl' => $currentUrl,
      'error' => 'Bucle de redirecciones inesperado',
      'status' => 502,
    ];
  }
}
