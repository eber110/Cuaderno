<?php

namespace Base\Module\Security;

use Base\Module\SecurityModule;
use Base\Module\Session;

/**
 * Endurecimiento del runtime PHP y auditoría de seguridad frente a las oleadas
 * de vulnerabilidades PHP2Shell (octubre 2026) y parches críticos del 19 de noviembre de 2026.
 */
class PhpRuntimeHardener
{
  /**
   * Versiones mínimas parcheadas por rama PHP (parches de octubre y 19 de noviembre de 2026).
   *
   * @var array<string, string>
   */
  public const PATCHED_VERSIONS = [
    '8.6' => '8.6.0',
    '8.5' => '8.5.13',
    '8.4' => '8.4.28',
    '8.3' => '8.3.37',
    '8.2' => '8.2.36',
  ];

  /**
   * Catálogo de CVEs de octubre–noviembre 2026 cubiertos por el blindaje y auditoría.
   *
   * @var array<int, array<string, mixed>>
   */
  public const CVE_CATALOG = [
    [
      'id' => 'CVE-2026-128064',
      'severity' => 'high',
      'branches' => ['5.6', '7.0', '7.1', '7.2', '7.3', '7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5'],
      'summary' => 'Degradación silenciosa a HTTP/FTP en texto plano con esquemas en mayúsculas (HTTPS://) en file_get_contents()/fopen().',
      'mitigation' => 'SafeHttpClient::normalizeUrl() + SafeHttpClient::downloadToFile() con verificación estricta de redirecciones.',
    ],
    [
      'id' => 'CVE-2026-126714',
      'severity' => 'critical',
      'branches' => ['8.2', '8.3', '8.4', '8.5'],
      'summary' => 'Escritura parcial en archivos de sesión (phpAfterShell) con manejador files nativo.',
      'mitigation' => 'SafeSessionHandler con escritura atómica y sobre HMAC-SHA256 antes de deserializar.',
    ],
    [
      'id' => 'CVE-2026-129289',
      'severity' => 'critical',
      'branches' => ['5.6', '7.0', '7.1', '7.2', '7.3', '7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5'],
      'summary' => 'Request smuggling en PHP-FPM con RCE cuando se reutilizan conexiones FastCGI y no se drena php://input.',
      'mitigation' => 'Drenaje acotado en shutdown/ResponseModule, bloqueo TE+CL y fastcgi_keep_conn off en Nginx.',
    ],
    [
      'id' => 'CVE-2026-115560',
      'severity' => 'critical',
      'branches' => ['8.2', '8.3', '8.4', '8.5'],
      'summary' => 'RCE por desajuste de serializadores con session.upload_progress.enabled=1 y cambio de serialize_handler.',
      'mitigation' => 'Bloqueo de upload_progress en Route/Apache/Nginx, prohibición de mutar serialize_handler y plantilla php.ini.',
    ],
    [
      'id' => 'CVE-2026-129496',
      'severity' => 'critical',
      'branches' => ['8.2', '8.3', '8.4', '8.5'],
      'summary' => 'Use-after-free en caché de zonas horarias al disparar advertencia de arranque con date.timezone inválido.',
      'mitigation' => 'Validación estricta de timezone en config.php y auditoría directa sobre get_cfg_var(date.timezone).',
    ],
    [
      'id' => 'CVE-2026-129481',
      'severity' => 'critical',
      'branches' => ['8.3', '8.4', '8.5'],
      'summary' => 'Use-after-free al interrumpirse el cierre de sesión por un error fatal en el mismo worker.',
      'mitigation' => 'Session::safeClose() previo a exit, captura Throwable en Route y session_abort() en shutdown fatal.',
    ],
    [
      'id' => 'CVE-2026-129474',
      'severity' => 'critical',
      'branches' => ['8.5'],
      'summary' => 'Use-after-free en PHP 8.5 al recolectar argumentos en backtraces entrando a __call/__callStatic.',
      'mitigation' => 'zend.exception_ignore_args=1, fatal_error_backtraces=0 en PHP 8.5 y validación en FormUiModule::__callStatic.',
    ],
    [
      'id' => 'CVE-2026-129182',
      'severity' => 'critical',
      'branches' => ['8.5'],
      'summary' => 'Corrupción de memoria en PHP 8.5 ligada a configuraciones por directorio y diagnósticos tempranos.',
      'mitigation' => 'Directivas globales en php.ini/FPM y bloqueo HTTP sobre archivos .user.ini.',
    ],
    [
      'id' => 'CVE-2026-127960',
      'severity' => 'high',
      'branches' => ['8.2', '8.3', '8.4', '8.5'],
      'summary' => 'DoS por consumo excesivo de CPU ante cabeceras HTTP plegadas en múltiples líneas en streams.',
      'mitigation' => 'SafeHttpClient::createHeaderGuard() rechaza líneas obs-fold y acota cabeceras en cURL.',
    ],
    [
      'id' => 'CVE-2026-128090',
      'severity' => 'high',
      'branches' => ['8.2', '8.3', '8.4', '8.5'],
      'summary' => 'Suplantación de firma OpenSSL en archivos .phar por un hash simple.',
      'mitigation' => 'Desregistro del wrapper phar:// en SAPIs web, bloqueo *.phar y verifyPharOpenSslSignature().',
    ],
    [
      'id' => 'CVE-2026-129538',
      'severity' => 'medium',
      'branches' => ['8.2', '8.3', '8.4', '8.5'],
      'summary' => 'Lectura/escritura fuera de límites en PHP-CGI al corregir PATH_INFO.',
      'mitigation' => 'Bloqueo de encadenamiento .php/ y bytes nulos en Route/Apache/Nginx y cgi.fix_pathinfo=0.',
    ],
    [
      'id' => 'CVE-2026-129292',
      'severity' => 'medium',
      'branches' => ['8.2', '8.3', '8.4', '8.5'],
      'summary' => 'XSS en página de estado PHP-FPM al imprimir campos de petición sin escapar.',
      'mitigation' => 'Restricción a localhost/denegación de /fpm-status, /fpm-ping y /php-fpm-status en Nginx.',
    ],
    [
      'id' => 'CVE-2026-15353',
      'severity' => 'medium',
      'branches' => ['8.2', '8.3', '8.4', '8.5'],
      'summary' => 'Divulgación de información en extensión SOAP por tamaños de arreglo malformados.',
      'mitigation' => 'Detección de extensión soap cargada y usos de SoapClient/SoapServer en auditoría.',
    ],
    [
      'id' => 'CVE-2026-129506',
      'severity' => 'medium',
      'branches' => ['8.2', '8.3', '8.4', '8.5'],
      'summary' => 'Divulgación de información al procesar mensajes SOAP malformados.',
      'mitigation' => 'Detección de extensión soap cargada y usos de SoapClient/SoapServer en auditoría.',
    ],
    [
      'id' => 'CVE-2026-109618',
      'severity' => 'critical',
      'branches' => ['8.2', '8.3', '8.4', '8.5'],
      'summary' => 'PHP2Shell: corrupción de memoria por agotamiento de memoria (OOM) con RCE previo al código.',
      'mitigation' => 'Lectura acotada MAX_INPUT_BYTES en Route/Studio/deploy.php y límites de píxeles/frames en imágenes.',
    ],
    [
      'id' => 'CVE-2026-109619',
      'severity' => 'critical',
      'branches' => ['8.2', '8.3', '8.4', '8.5'],
      'summary' => 'PHP2Shell: estado global obsoleto (stale global state) explotado vía upload_progress/sesiones.',
      'mitigation' => 'Purgado de upload_progress, SafeSessionHandler y cierre temprano de sesión.',
    ],
  ];

  private static bool $booted = false;
  private static bool $shutdownRegistered = false;
  private static bool $pharUnregistered = false;

  /** @var array<string, int>|null */
  private static ?array $validTimezonesMap = null;

  /**
   * Inicializa todas las protecciones de runtime de forma idempotente.
   *
   * @return void
   */
  public static function boot(): void
  {
    if (self::$booted) {
      return;
    }
    self::$booted = true;

    self::hardenTimezone();
    self::hardenErrorAndBacktraces();
    self::hardenStreamWrappers();
    self::registerSafeShutdown();
  }

  /**
   * Comprueba si una zona horaria pertenece a la base de datos IANA de PHP.
   *
   * @param string $tz Nombre de zona horaria.
   * @return bool
   */
  public static function isValidTimezone(string $tz): bool
  {
    $clean = trim($tz);
    if ($clean === '') {
      return false;
    }

    if (self::$validTimezonesMap === null) {
      self::$validTimezonesMap = array_flip(\DateTimeZone::listIdentifiers());
    }

    return isset(self::$validTimezonesMap[$clean]);
  }

  /**
   * Valida y aplica una zona horaria IANA segura con fallback a UTC (mitigación CVE-2026-129496).
   *
   * @param string|null $preferred Zona horaria preferida opcional.
   * @return string Zona horaria aplicada efectivamente.
   */
  public static function hardenTimezone(?string $preferred = null): string
  {
    $candidates = [];
    if ($preferred !== null) {
      $candidates[] = $preferred;
    }
    if (defined('APP_TIMEZONE')) {
      $candidates[] = (string)APP_TIMEZONE;
    }
    foreach (['APP_TIMEZONE'] as $envKey) {
      $val = $_ENV[$envKey] ?? $_SERVER[$envKey] ?? getenv($envKey);
      if (is_string($val)) {
        $candidates[] = $val;
      }
    }
    $iniTz = (string)ini_get('date.timezone');
    if ($iniTz !== '') {
      $candidates[] = $iniTz;
    }

    $selected = 'UTC';
    foreach ($candidates as $candidate) {
      $trimmed = trim((string)$candidate);
      if ($trimmed !== '' && self::isValidTimezone($trimmed)) {
        $selected = $trimmed;
        break;
      }
    }

    @date_default_timezone_set($selected);
    @ini_set('date.timezone', $selected);

    return $selected;
  }

  /**
   * Endurece la recolección de argumentos en excepciones y backtraces fatales
   * (mitigación CVE-2026-129474 y CVE-2026-129182).
   *
   * @return void
   */
  public static function hardenErrorAndBacktraces(): void
  {
    $isProd = class_exists(SecurityModule::class) ? SecurityModule::isProduction() : true;
    $isVulnerable85 = PHP_VERSION_ID >= 80500 && PHP_VERSION_ID < 80513;

    if ($isProd || $isVulnerable85) {
      @ini_set('zend.exception_ignore_args', '1');
    }

    if (PHP_VERSION_ID >= 80500 && ($isProd || $isVulnerable85)) {
      @ini_set('fatal_error_backtraces', '0');
    }
  }

  /**
   * Desregistra el stream wrapper phar:// en SAPIs web para impedir deserialización
   * o firmas suplantadas vía Phar (mitigación CVE-2026-128090).
   *
   * @param bool $forceInCli Si es true, desregistra también en CLI (útil en pruebas).
   * @return bool True si el wrapper quedó deshabilitado o ya no estaba registrado.
   */
  public static function hardenStreamWrappers(bool $forceInCli = false): bool
  {
    $disablePhar = !defined('DISABLE_PHAR_WRAPPER') || DISABLE_PHAR_WRAPPER === true;
    if (!$disablePhar) {
      return false;
    }

    $isCli = in_array(PHP_SAPI, ['cli', 'phpdbg'], true);
    if ($isCli && !$forceInCli) {
      return false;
    }

    if (in_array('phar', stream_get_wrappers(), true)) {
      if (@stream_wrapper_unregister('phar')) {
        self::$pharUnregistered = true;
        return true;
      }
      return false;
    }

    self::$pharUnregistered = true;
    return true;
  }

  /**
   * Indica si el stream wrapper phar:// se encuentra deshabilitado en el proceso actual.
   *
   * @return bool
   */
  public static function isPharWrapperDisabled(): bool
  {
    return !in_array('phar', stream_get_wrappers(), true);
  }

  /**
   * Registra el manejador de apagado seguro para web SAPIs:
   * - Aborta sesión ante errores fatales (CVE-2026-129481) o la cierra limpiamente.
   * - Drena php://input remanente para prevenir Request Smuggling en FastCGI (CVE-2026-129289).
   *
   * @return void
   */
  public static function registerSafeShutdown(): void
  {
    if (self::$shutdownRegistered || in_array(PHP_SAPI, ['cli', 'phpdbg'], true)) {
      return;
    }
    self::$shutdownRegistered = true;

    register_shutdown_function(static function (): void {
      $lastError = error_get_last();
      $fatalMask = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;
      $isFatal = is_array($lastError) && (((int)($lastError['type'] ?? 0) & $fatalMask) !== 0);

      if (session_status() === PHP_SESSION_ACTIVE) {
        if ($isFatal) {
          if (class_exists(Session::class)) {
            Session::safeAbort();
          } else {
            @session_abort();
          }
        } else {
          if (class_exists(Session::class)) {
            Session::safeClose();
          } else {
            @session_write_close();
          }
        }
      }

      try {
        self::drainRequestInput();
      } catch (\Throwable) {
        // Silencioso en shutdown
      }
    });
  }

  /**
   * Drena el flujo de entrada pendiente hasta EOF o hasta MAX_INPUT_BYTES
   * para evitar desincronización de peticiones FastCGI reutilizadas (CVE-2026-129289).
   *
   * @param int|null $maxBytes Tope máximo en bytes a drenar.
   * @param string $stream Flujo a drenar (por defecto php://input).
   * @return bool True si se alcanzó EOF dentro del límite, false si el cuerpo excedió el tope.
   */
  public static function drainRequestInput(?int $maxBytes = null, string $stream = 'php://input'): bool
  {
    if ($stream === 'php://input' && in_array(PHP_SAPI, ['cli', 'phpdbg'], true)) {
      return true;
    }

    if ($stream === 'php://input') {
      $hasBody = ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) || !empty($_SERVER['HTTP_TRANSFER_ENCODING']);
      if (!$hasBody) {
        return true;
      }
    }

    $limit = $maxBytes ?? (defined('MAX_INPUT_BYTES') ? (int)MAX_INPUT_BYTES : 10485760);
    $limit = max(1024, $limit);

    $fp = @fopen($stream, 'rb');
    if ($fp === false) {
      return true;
    }

    $read = 0;
    $exceeded = false;
    try {
      while (!feof($fp)) {
        $chunk = fread($fp, 8192);
        if ($chunk === false || $chunk === '') {
          if (feof($fp)) {
            break;
          }
          break;
        }
        $read += strlen($chunk);
        if ($read > $limit) {
          $exceeded = true;
          break;
        }
      }
    } finally {
      @fclose($fp);
    }

    if ($exceeded && !headers_sent()) {
      header('Connection: close');
    }

    return !$exceeded;
  }

  /**
   * Lee el cuerpo de la petición acotado a un tamaño máximo en memoria (mitigación CVE-2026-109618 / CVE-2026-129289).
   *
   * @param int|null $maxBytes Tope en bytes (null = MAX_INPUT_BYTES o 10 MB).
   * @param string $stream Flujo origen (por defecto php://input).
   * @return array{ok: bool, body: string, exceeded: bool}
   */
  public static function readBoundedInput(?int $maxBytes = null, string $stream = 'php://input'): array
  {
    $limit = $maxBytes ?? (defined('MAX_INPUT_BYTES') ? (int)MAX_INPUT_BYTES : 10485760);
    $limit = max(1024, $limit);

    if ($stream === 'php://input') {
      $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
      if ($contentLength > $limit) {
        if (!headers_sent()) {
          header('Connection: close');
        }
        return ['ok' => false, 'body' => '', 'exceeded' => true];
      }
    }

    $fp = @fopen($stream, 'rb');
    if ($fp === false) {
      return ['ok' => false, 'body' => '', 'exceeded' => false];
    }

    $body = '';
    $exceeded = false;
    try {
      while (!feof($fp)) {
        $chunk = fread($fp, 8192);
        if ($chunk === false || $chunk === '') {
          break;
        }
        $body .= $chunk;
        if (strlen($body) > $limit) {
          $exceeded = true;
          $body = '';
          break;
        }
      }
    } finally {
      @fclose($fp);
    }

    if ($exceeded) {
      if (!headers_sent()) {
        header('Connection: close');
      }
      return ['ok' => false, 'body' => '', 'exceeded' => true];
    }

    return ['ok' => true, 'body' => $body, 'exceeded' => false];
  }

  /**
   * Lee y decodifica un cuerpo JSON de la petición de forma acotada y segura.
   * Envuelve readBoundedInput() validando límite de bytes, JSON válido, profundidad y tipo array/objeto.
   *
   * @param int|null $maxBytes Tope en bytes (null = MAX_INPUT_BYTES o 10 MB).
   * @param int $depth Profundidad máxima de anidamiento JSON (por defecto 64).
   * @param string $stream Flujo origen (por defecto php://input).
   * @return array{ok: bool, data: ?array, error: ?string, status: int}
   */
  public static function readJsonInput(?int $maxBytes = null, int $depth = 64, string $stream = 'php://input'): array
  {
    $depth = max(1, $depth);
    $bounded = self::readBoundedInput($maxBytes, $stream);

    if (empty($bounded['ok'])) {
      if (!empty($bounded['exceeded'])) {
        return [
          'ok' => false,
          'data' => null,
          'error' => 'El cuerpo de la solicitud excede el tamaño máximo permitido.',
          'status' => 413,
        ];
      }

      return [
        'ok' => false,
        'data' => null,
        'error' => 'No se pudo leer el cuerpo de la solicitud.',
        'status' => 400,
      ];
    }

    $raw = trim((string)($bounded['body'] ?? ''));
    if ($raw === '') {
      return [
        'ok' => false,
        'data' => null,
        'error' => 'El cuerpo JSON está vacío.',
        'status' => 400,
      ];
    }

    try {
      $decoded = json_decode($raw, true, $depth, JSON_THROW_ON_ERROR);
    } catch (\JsonException) {
      return [
        'ok' => false,
        'data' => null,
        'error' => 'JSON inválido o profundidad máxima excedida.',
        'status' => 400,
      ];
    }

    if (!is_array($decoded)) {
      return [
        'ok' => false,
        'data' => null,
        'error' => 'El payload JSON debe ser un objeto o arreglo.',
        'status' => 400,
      ];
    }

    return [
      'ok' => true,
      'data' => $decoded,
      'error' => null,
      'status' => 200,
    ];
  }

  /**
   * Valida la petición HTTP entrante contra vectores de ataque PHP 2026:
   * - upload_progress (CVE-2026-115560 / CVE-2026-109619)
   * - Conflicto Transfer-Encoding + Content-Length (CVE-2026-129289)
   * - PATH_INFO / bytes nulos / encadenamiento .php/ (CVE-2026-129538)
   *
   * @param array|null $server Override opcional de $_SERVER para pruebas.
   * @param array|null $get Override opcional de $_GET para pruebas.
   * @param array|null $post Override opcional de $_POST para pruebas.
   * @param array|null $cookie Override opcional de $_COOKIE para pruebas.
   * @return array{ok: bool, code: int, cve: string, reason: string}
   */
  public static function validateIncomingRequest(
    ?array $server = null,
    ?array $get = null,
    ?array $post = null,
    ?array $cookie = null
  ): array {
    $srv = $server ?? $_SERVER;
    $g = $get ?? $_GET;
    $p = $post ?? $_POST;
    $c = $cookie ?? $_COOKIE;

    // 1. Vectores upload_progress (nombre por defecto + valor dinámico en php.ini)
    $uploadNames = ['PHP_SESSION_UPLOAD_PROGRESS'];
    $iniUploadName = trim((string)ini_get('session.upload_progress.name'));
    if ($iniUploadName !== '' && !in_array($iniUploadName, $uploadNames, true)) {
      $uploadNames[] = $iniUploadName;
    }

    foreach ($uploadNames as $keyName) {
      if (isset($p[$keyName]) || isset($g[$keyName]) || isset($c[$keyName])) {
        return [
          'ok' => false,
          'code' => 403,
          'cve' => 'CVE-2026-115560/CVE-2026-109619',
          'reason' => "Vector {$keyName} bloqueado por política de seguridad.",
        ];
      }
    }

    // 2. Conflicto Transfer-Encoding + Content-Length (request smuggling FastCGI)
    $hasTe = isset($srv['HTTP_TRANSFER_ENCODING']) && trim((string)$srv['HTTP_TRANSFER_ENCODING']) !== '';
    $hasCl = isset($srv['CONTENT_LENGTH']) && trim((string)$srv['CONTENT_LENGTH']) !== '';
    if ($hasTe && $hasCl) {
      return [
        'ok' => false,
        'code' => 400,
        'cve' => 'CVE-2026-129289',
        'reason' => 'Cabeceras ambiguas Transfer-Encoding y Content-Length simultáneas.',
      ];
    }

    // 3. PATH_INFO / REQUEST_URI con bytes nulos, caracteres de control o encadenamiento .php/
    $rawUri = (string)($srv['REQUEST_URI'] ?? '');
    $pathInfo = (string)($srv['PATH_INFO'] ?? '');
    $origPathInfo = (string)($srv['ORIG_PATH_INFO'] ?? '');

    foreach ([$rawUri, $pathInfo, $origPathInfo] as $segment) {
      if ($segment === '') {
        continue;
      }
      if (str_contains($segment, "\0") || stripos($segment, '%00') !== false || preg_match('/[\x00-\x1F\x7F]/', $segment) === 1) {
        return [
          'ok' => false,
          'code' => 403,
          'cve' => 'CVE-2026-129538',
          'reason' => 'Caracteres de control o byte nulo detectados en URI/PATH_INFO.',
        ];
      }
    }

    $uriPath = (string)(parse_url($rawUri, PHP_URL_PATH) ?? $rawUri);
    if (preg_match('#\.php[0-9]?/#i', $uriPath) === 1) {
      return [
        'ok' => false,
        'code' => 403,
        'cve' => 'CVE-2026-129538',
        'reason' => 'Encadenamiento PATH_INFO sobre script PHP bloqueado.',
      ];
    }

    if (($pathInfo !== '' && preg_match('#\.php[0-9]?(/|$)#i', $pathInfo) === 1)
      || ($origPathInfo !== '' && preg_match('#\.php[0-9]?(/|$)#i', $origPathInfo) === 1)
    ) {
      return [
        'ok' => false,
        'code' => 403,
        'cve' => 'CVE-2026-129538',
        'reason' => 'PATH_INFO malicioso dirigido a intérprete PHP bloqueado.',
      ];
    }

    return [
      'ok' => true,
      'code' => 200,
      'cve' => '',
      'reason' => '',
    ];
  }

  /**
   * Verifica la firma criptográfica de un archivo .phar exigiendo firma OpenSSL
   * y rechazando hashes simples suplantables (mitigación CVE-2026-128090).
   *
   * @param string $pharPath Ruta al archivo .phar.
   * @param string|null $expectedSha256 Hash SHA-256 esperado opcional del archivo completo.
   * @return array{valid: bool, hash_type: string, error: ?string}
   */
  public static function verifyPharOpenSslSignature(string $pharPath, ?string $expectedSha256 = null): array
  {
    if (!is_file($pharPath) || !is_readable($pharPath)) {
      return ['valid' => false, 'hash_type' => '', 'error' => 'Archivo PHAR inexistente o ilegible.'];
    }

    if ($expectedSha256 !== null && trim($expectedSha256) !== '') {
      $actualSha = strtolower((string)@hash_file('sha256', $pharPath));
      if ($actualSha === '' || !hash_equals(strtolower(trim($expectedSha256)), $actualSha)) {
        return ['valid' => false, 'hash_type' => '', 'error' => 'El SHA-256 del archivo PHAR no coincide.'];
      }
    }

    if (!class_exists(\Phar::class)) {
      return ['valid' => false, 'hash_type' => '', 'error' => 'Extensión Phar no disponible.'];
    }

    try {
      $phar = new \Phar($pharPath);
      $sig = $phar->getSignature();
    } catch (\Throwable $e) {
      return ['valid' => false, 'hash_type' => '', 'error' => 'PHAR inválido o sin firma verificable: ' . $e->getMessage()];
    }

    if (!is_array($sig) || empty($sig['hash_type'])) {
      return ['valid' => false, 'hash_type' => '', 'error' => 'El archivo PHAR no contiene firma.'];
    }

    $hashType = (string)$sig['hash_type'];
    $allowedOpenSsl = ['OpenSSL', 'OpenSSL_SHA256', 'OpenSSL_SHA512'];
    if (!in_array($hashType, $allowedOpenSsl, true)) {
      return [
        'valid' => false,
        'hash_type' => $hashType,
        'error' => "Firma PHAR rechazada ({$hashType}): se requiere firma OpenSSL asimétrica (mitigación CVE-2026-128090).",
      ];
    }

    if (!is_file($pharPath . '.pubkey')) {
      return [
        'valid' => false,
        'hash_type' => $hashType,
        'error' => 'Falta el archivo de clave pública (.pubkey) requerido para verificar la firma OpenSSL.',
      ];
    }

    return ['valid' => true, 'hash_type' => $hashType, 'error' => null];
  }

  /**
   * Evalúa si una versión PHP está parcheada contra las oleadas de octubre–noviembre 2026.
   *
   * @param string|null $phpVersion Versión PHP a evaluar (null = PHP_VERSION actual).
   * @return array{
   *   version: string,
   *   branch: string,
   *   patched_version: ?string,
   *   is_patched: bool,
   *   is_eol: bool,
   *   status: string,
   *   note: string,
   *   applicable_cves: array<int, array<string, mixed>>
   * }
   */
  public static function checkPhpVersion(?string $phpVersion = null): array
  {
    $ver = trim((string)($phpVersion ?? PHP_VERSION));
    // Limpiar sufijos de compilación tipo "-dev" o "+ubuntu..." conservando semver principal
    $cleanVer = preg_replace('/[^0-9.].*$/', '', $ver) ?: $ver;
    $parts = explode('.', $cleanVer);
    $branch = ($parts[0] ?? '0') . '.' . ($parts[1] ?? '0');

    $patchedTarget = self::PATCHED_VERSIONS[$branch] ?? null;
    $isEol = version_compare($cleanVer, '8.2.0', '<');
    $isNewerBranch = version_compare($cleanVer, '8.6.0', '>=');

    if ($isEol) {
      $isPatched = false;
      $status = 'eol';
      $note = 'Rama sin soporte oficial (EOL); requiere actualización a una rama soportada o backports del sistema.';
    } elseif ($isNewerBranch) {
      $isPatched = true;
      $status = 'patched';
      $note = 'Versión igual o superior a PHP 8.6.0 (parcheada).';
    } elseif ($patchedTarget !== null) {
      $isPatched = version_compare($cleanVer, $patchedTarget, '>=');
      $status = $isPatched ? 'patched' : 'vulnerable';
      $note = $isPatched
        ? "Versión parcheada (>= {$patchedTarget})."
        : "Versión expuesta: actualizar al menos a PHP {$patchedTarget}.";
      if ($branch === '8.2') {
        $note .= ' Nota: PHP 8.2 finaliza su soporte el 31 de diciembre de 2026.';
      }
    } else {
      $isPatched = false;
      $status = 'vulnerable';
      $note = 'Rama PHP no reconocida como parcheada.';
    }

    $applicable = [];
    if (!$isPatched) {
      foreach (self::CVE_CATALOG as $cve) {
        if ($isEol || in_array($branch, $cve['branches'], true)) {
          $applicable[] = $cve;
        }
      }
    }

    return [
      'version' => $ver,
      'branch' => $branch,
      'patched_version' => $patchedTarget,
      'is_patched' => $isPatched,
      'is_eol' => $isEol,
      'status' => $status,
      'note' => $note,
      'applicable_cves' => $applicable,
    ];
  }

  /**
   * Audita el entorno PHP activo y su configuración php.ini frente a los CVEs de 2026.
   *
   * @param array|null $overrides Overrides opcionales para pruebas: ['php_version', 'sapi', 'ini', 'extensions', 'cfg'].
   * @return array{
   *   php: array<string, mixed>,
   *   sapi: string,
   *   checks: array<int, array<string, mixed>>,
   *   summary: array<string, int>
   * }
   */
  public static function auditEnvironment(?array $overrides = null): array
  {
    $phpInfo = self::checkPhpVersion($overrides['php_version'] ?? null);
    $sapi = (string)($overrides['sapi'] ?? PHP_SAPI);
    $iniMap = (array)($overrides['ini'] ?? []);
    $cfgMap = (array)($overrides['cfg'] ?? []);
    $extMap = (array)($overrides['extensions'] ?? []);

    $readIni = static function (string $key) use ($iniMap): string {
      if (array_key_exists($key, $iniMap)) {
        return (string)$iniMap[$key];
      }
      $val = ini_get($key);
      return $val === false ? '' : (string)$val;
    };

    $readCfg = static function (string $key) use ($cfgMap, $iniMap): string {
      if (array_key_exists($key, $cfgMap)) {
        return (string)$cfgMap[$key];
      }
      if (array_key_exists($key, $iniMap)) {
        return (string)$iniMap[$key];
      }
      $val = get_cfg_var($key);
      return $val === false ? '' : (string)$val;
    };

    $hasExt = static function (string $ext) use ($extMap): bool {
      if (array_key_exists($ext, $extMap)) {
        return (bool)$extMap[$ext];
      }
      return extension_loaded($ext);
    };

    $toBool = static fn(string $v): bool => filter_var($v, FILTER_VALIDATE_BOOLEAN);

    $checks = [];

    // 1. Versión PHP
    $checks[] = [
      'id' => 'php_version',
      'cve' => 'Oct/Nov 2026 (19 CVEs)',
      'status' => $phpInfo['is_patched'] ? 'ok' : 'critical',
      'label' => 'Versión de PHP',
      'current' => $phpInfo['version'],
      'recommended' => $phpInfo['patched_version'] ?? '8.3.37+ / 8.4.28+ / 8.5.13+',
      'detail' => $phpInfo['note'],
    ];

    // 2. session.upload_progress.enabled (PHP_INI_PERDIR)
    $upEnabled = $toBool($readIni('session.upload_progress.enabled'));
    $checks[] = [
      'id' => 'session_upload_progress',
      'cve' => 'CVE-2026-115560 / CVE-2026-109619',
      'status' => $upEnabled ? ($phpInfo['is_patched'] ? 'medium' : 'critical') : 'ok',
      'label' => 'session.upload_progress.enabled',
      'current' => $upEnabled ? '1 (habilitado)' : '0 (deshabilitado)',
      'recommended' => '0 (Off en php.ini / pool FPM)',
      'detail' => $upEnabled
        ? 'Directiva PHP_INI_PERDIR activa: establecer session.upload_progress.enabled = 0 en php.ini o pool FPM y reiniciar workers.'
        : 'Deshabilitado correctamente.',
    ];

    // 3. date.timezone en php.ini de arranque (get_cfg_var detecta errores previos a hardenTimezone)
    $rawCfgTz = trim($readCfg('date.timezone'));
    $tzValid = $rawCfgTz !== '' && self::isValidTimezone($rawCfgTz);
    $checks[] = [
      'id' => 'date_timezone_ini',
      'cve' => 'CVE-2026-129496',
      'status' => $tzValid ? 'ok' : ($phpInfo['is_patched'] ? 'medium' : 'critical'),
      'label' => 'date.timezone (php.ini)',
      'current' => $rawCfgTz !== '' ? $rawCfgTz : '(vacío)',
      'recommended' => 'Zona IANA válida (ej. UTC, America/Santiago)',
      'detail' => $tzValid
        ? 'Zona horaria de arranque válida.'
        : 'Una zona horaria vacía o inválida en php.ini puede disparar advertencias al arrancar el worker (CVE-2026-129496).',
    ];

    // 4. zend.exception_ignore_args
    $ignoreArgs = $toBool($readIni('zend.exception_ignore_args'));
    $checks[] = [
      'id' => 'zend_exception_ignore_args',
      'cve' => 'CVE-2026-129474',
      'status' => $ignoreArgs ? 'ok' : ($phpInfo['branch'] === '8.5' && !$phpInfo['is_patched'] ? 'critical' : 'medium'),
      'label' => 'zend.exception_ignore_args',
      'current' => $ignoreArgs ? '1' : '0',
      'recommended' => '1',
      'detail' => $ignoreArgs
        ? 'Argumentos omitidos en backtraces de excepciones.'
        : 'Activar zend.exception_ignore_args = 1 para impedir fuga de secretos y UAF en PHP 8.5.',
    ];

    // 5. fatal_error_backtraces (PHP 8.5+)
    if (version_compare($phpInfo['branch'], '8.5', '>=')) {
      $fatalBtRaw = $readIni('fatal_error_backtraces');
      $fatalBt = $fatalBtRaw !== '' && $toBool($fatalBtRaw);
      $checks[] = [
        'id' => 'fatal_error_backtraces',
        'cve' => 'CVE-2026-129474 / CVE-2026-129182',
        'status' => $fatalBt ? ($phpInfo['is_patched'] ? 'medium' : 'critical') : 'ok',
        'label' => 'fatal_error_backtraces (PHP 8.5+)',
        'current' => $fatalBt ? '1' : '0',
        'recommended' => '0',
        'detail' => $fatalBt
          ? 'Establecer fatal_error_backtraces = 0 en php.ini para mitigar UAF en errores fatales de PHP 8.5.'
          : 'Deshabilitado correctamente.',
      ];
    }

    // 6. cgi.fix_pathinfo
    $fixPathInfo = $toBool($readIni('cgi.fix_pathinfo'));
    $isCgiOrFpm = str_contains(strtolower($sapi), 'cgi') || str_contains(strtolower($sapi), 'fpm');
    $checks[] = [
      'id' => 'cgi_fix_pathinfo',
      'cve' => 'CVE-2026-129538',
      'status' => ($fixPathInfo && $isCgiOrFpm) ? 'high' : ($fixPathInfo ? 'medium' : 'ok'),
      'label' => 'cgi.fix_pathinfo',
      'current' => $fixPathInfo ? '1' : '0',
      'recommended' => '0',
      'detail' => $fixPathInfo
        ? 'Se recomienda cgi.fix_pathinfo = 0 en php.ini (especialmente en PHP-CGI/FPM).'
        : 'Deshabilitado correctamente.',
    ];

    // 7. allow_url_include y allow_url_fopen
    $allowUrlInclude = $toBool($readIni('allow_url_include'));
    $allowUrlFopen = $toBool($readIni('allow_url_fopen'));
    $checks[] = [
      'id' => 'allow_url_wrappers',
      'cve' => 'CVE-2026-128064 / CVE-2026-127960',
      'status' => $allowUrlInclude ? 'high' : ($allowUrlFopen && !$phpInfo['is_patched'] ? 'medium' : 'ok'),
      'label' => 'allow_url_include / allow_url_fopen',
      'current' => 'include=' . ($allowUrlInclude ? '1' : '0') . ', fopen=' . ($allowUrlFopen ? '1' : '0'),
      'recommended' => 'allow_url_include=0 (y allow_url_fopen=0 si no se requiere)',
      'detail' => $allowUrlInclude
        ? 'allow_url_include debe ser 0 siempre.'
        : ($allowUrlFopen ? 'El framework usa SafeHttpClient/cURL para tráfico externo; desactivar allow_url_fopen=0 en producción añade defensa en profundidad.' : 'Ambos deshabilitados.'),
    ];

    // 8. Phar hardening
    $pharReadonly = $readIni('phar.readonly') === '' ? true : $toBool($readIni('phar.readonly'));
    $pharRequireHash = $readIni('phar.require_hash') === '' ? true : $toBool($readIni('phar.require_hash'));
    $checks[] = [
      'id' => 'phar_hardening',
      'cve' => 'CVE-2026-128090',
      'status' => (!$pharReadonly || !$pharRequireHash) ? 'high' : 'ok',
      'label' => 'phar.readonly / phar.require_hash',
      'current' => 'readonly=' . ($pharReadonly ? '1' : '0') . ', require_hash=' . ($pharRequireHash ? '1' : '0'),
      'recommended' => 'readonly=1, require_hash=1 (wrapper phar:// deshabilitado en web)',
      'detail' => ($pharReadonly && $pharRequireHash)
        ? 'Configuración Phar segura.'
        : 'Establecer phar.readonly = 1 y phar.require_hash = 1 en php.ini.',
    ];

    // 9. Extensión SOAP
    $soapLoaded = $hasExt('soap');
    $checks[] = [
      'id' => 'soap_extension',
      'cve' => 'CVE-2026-15353 / CVE-2026-129506',
      'status' => ($soapLoaded && !$phpInfo['is_patched']) ? 'medium' : 'ok',
      'label' => 'Extensión SOAP',
      'current' => $soapLoaded ? 'habilitada' : 'deshabilitada',
      'recommended' => 'Deshabilitar ext-soap si no se utiliza',
      'detail' => $soapLoaded
        ? 'Extensión soap activa; desactivarla si no se consumen/exponen servicios SOAP.'
        : 'Extensión soap no cargada.',
    ];

    // 10. SafeSessionHandler
    $safeSessEnabled = !defined('SESSION_SAFE_HANDLER') || SESSION_SAFE_HANDLER === true;
    $checks[] = [
      'id' => 'safe_session_handler',
      'cve' => 'CVE-2026-126714',
      'status' => $safeSessEnabled ? 'ok' : 'high',
      'label' => 'SafeSessionHandler (HMAC + atómico)',
      'current' => $safeSessEnabled ? 'activo' : 'desactivado',
      'recommended' => 'SESSION_SAFE_HANDLER=true',
      'detail' => $safeSessEnabled
        ? 'Protección contra escrituras parciales en archivos de sesión activa.'
        : 'Habilitar SESSION_SAFE_HANDLER=true para blindar sesiones en disco.',
    ];

    // 11. expose_php y display_errors
    $exposePhp = $toBool($readIni('expose_php'));
    $displayErrors = $toBool($readIni('display_errors'));
    $isProd = class_exists(SecurityModule::class) ? SecurityModule::isProduction() : false;
    $checks[] = [
      'id' => 'expose_php_display_errors',
      'cve' => 'Hardening general',
      'status' => ($exposePhp || ($isProd && $displayErrors)) ? 'medium' : 'ok',
      'label' => 'expose_php / display_errors',
      'current' => 'expose_php=' . ($exposePhp ? '1' : '0') . ', display_errors=' . ($displayErrors ? '1' : '0'),
      'recommended' => 'expose_php=0, display_errors=0 en producción',
      'detail' => (!$exposePhp && (!$isProd || !$displayErrors))
        ? 'Exposición de versión PHP y errores controlada.'
        : 'Configurar expose_php = Off en php.ini (y display_errors = Off en producción).',
    ];

    $summary = ['ok' => 0, 'medium' => 0, 'high' => 0, 'critical' => 0];
    foreach ($checks as $chk) {
      $st = $chk['status'];
      if (isset($summary[$st])) {
        $summary[$st]++;
      }
    }

    return [
      'php' => $phpInfo,
      'sapi' => $sapi,
      'checks' => $checks,
      'summary' => $summary,
    ];
  }

  /**
   * Escanea estáticamente un directorio PHP en busca de patrones expuestos a los CVEs de 2026.
   *
   * @param string $directory Ruta raíz a inspeccionar.
   * @return array<int, array{file: string, line: int, cve: string, severity: string, pattern: string, snippet: string}>
   */
  public static function scanDirectoryForRisks(string $directory): array
  {
    $root = realpath($directory);
    if ($root === false || !is_dir($root)) {
      return [];
    }

    $skipDirs = ['vendor', '.git', 'Cache', 'Logs', 'Uploads', 'tests', 'node_modules', 'backups'];
    $findings = [];

    $dirIt = new \RecursiveDirectoryIterator($root, \RecursiveDirectoryIterator::SKIP_DOTS);
    $filterIt = new \RecursiveCallbackFilterIterator($dirIt, static function ($current) use ($skipDirs): bool {
      if ($current->isDir()) {
        return !in_array($current->getFilename(), $skipDirs, true);
      }
      return strtolower((string)$current->getExtension()) === 'php';
    });

    $rules = [
      [
        'cve' => 'CVE-2026-128064',
        'severity' => 'high',
        'pattern' => 'Stream URL externa (file_get_contents/fopen)',
        'regex' => '/\b(?:file_get_contents|fopen)\s*\([^;\n]*(?:https?:\/\/|ftps?:\/\/|\$url\b|\$apiUrl\b)/i',
      ],
      [
        'cve' => 'CVE-2026-127960',
        'severity' => 'medium',
        'pattern' => 'stream_context_create HTTP',
        'regex' => '/\bstream_context_create\s*\(/i',
      ],
      [
        'cve' => 'CVE-2026-115560',
        'severity' => 'critical',
        'pattern' => 'Cambio en runtime de session.serialize_handler',
        'regex' => '/\bini_set\s*\(\s*[\'"]session\.serialize_handler[\'"]/i',
      ],
      [
        'cve' => 'CVE-2026-15353 / CVE-2026-129506',
        'severity' => 'medium',
        'pattern' => 'Uso de SoapClient / SoapServer',
        'regex' => '/\bnew\s+\\\\?Soap(?:Client|Server)\b/i',
      ],
      [
        'cve' => 'CVE-2026-128090',
        'severity' => 'high',
        'pattern' => 'Uso de wrapper phar:// o clase Phar',
        'regex' => '/(?:(?:file_get_contents|fopen|include|require|stat|is_file|file_exists)\s*\([^;\n]*phar:\/\/|\bnew\s+\\\\?Phar\s*\()/i',
      ],
      [
        'cve' => 'CVE-2026-129474',
        'severity' => 'info',
        'pattern' => 'Método mágico __call / __callStatic',
        'regex' => '/\bfunction\s+__call(?:Static)?\s*\(/i',
      ],
      [
        'cve' => 'CVE-2026-109618',
        'severity' => 'high',
        'pattern' => 'Lectura sin límite de php://input',
        'regex' => '/(?<!:\s)\bfile_get_contents\s*\(\s*[\'"]php:\/\/input[\'"]\s*\)/i',
      ],
    ];

    $it = new \RecursiveIteratorIterator($filterIt);
    foreach ($it as $file) {
      $path = str_replace('\\', '/', $file->getPathname());
      // Omitir este mismo archivo de análisis para evitar falsos positivos en definiciones de reglas
      if (str_ends_with($path, '/Base/Module/Security/PhpRuntimeHardener.php')) {
        continue;
      }

      $lines = @file($path, FILE_IGNORE_NEW_LINES);
      if (!is_array($lines)) {
        continue;
      }

      $rel = ltrim(substr($path, strlen(str_replace('\\', '/', $root))), '/');
      foreach ($lines as $idx => $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*')) {
          continue;
        }
        foreach ($rules as $rule) {
          if (preg_match($rule['regex'], $line) === 1) {
            $findings[] = [
              'file' => $rel,
              'line' => $idx + 1,
              'cve' => $rule['cve'],
              'severity' => $rule['severity'],
              'pattern' => $rule['pattern'],
              'snippet' => substr($trimmed, 0, 120),
            ];
          }
        }
      }
    }

    return $findings;
  }
}
