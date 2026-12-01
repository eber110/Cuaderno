<?php

namespace Base\Module;

use Base\Builder\Builder;
use Base\Module\Security\SessionRegistry;

/**
 * Clase de manejo de sesiones con seguridad mejorada y JWT persistente.
 * 
 * Características de seguridad:
 * - Cookies HttpOnly y Secure
 * - Modo estricto de sesión
 * - Regeneración de ID en login
 * - SameSite cookie attribute
 * - Persistencia de sesión mediante JWT firmado con la semilla SEED de .env
 */
class Session
{
  /**
   * Indica si la sesión ya fue iniciada por esta clase.
   */
  private static bool $started = false;

  /**
   * Serializador de sesión observado al inicio para detectar mutaciones en runtime (CVE-2026-115560).
   */
  private static ?string $initialSerializeHandler = null;

  /**
   * Indica si SafeSessionHandler quedó registrado para la petición actual.
   */
  private static bool $safeHandlerRegistered = false;

  /**
   * Inicia la sesión con configuración de seguridad mejorada.
   */
  public static function start(): void
  {
    if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
      self::$started = true;
      self::checkJwtSession();
      return;
    }

    $currentSerializeHandler = (string)ini_get('session.serialize_handler');
    if (self::$initialSerializeHandler === null) {
      self::$initialSerializeHandler = $currentSerializeHandler;
    } elseif ($currentSerializeHandler !== self::$initialSerializeHandler) {
      error_log("[Session::start] Alerta CVE-2026-115560: session.serialize_handler cambió de '" . self::$initialSerializeHandler . "' a '{$currentSerializeHandler}'.");
    }

    $timeSession = defined('TIME_SESSION') ? TIME_SESSION : (defined('TIME_MONTH_S') ? TIME_MONTH_S : 2592000);
    $pathSession = defined('PATH_SESSION') ? PATH_SESSION : '/';
    $domainSession = defined('DOMAIN_SESSION') ? DOMAIN_SESSION : '';
    $sslSession = defined('SSL_SESSION') ? SSL_SESSION : false;

    // Configurar tiempo de vida del garbage collector
    ini_set('session.gc_maxlifetime', (string)$timeSession);

    // Configuraciones de seguridad
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    @ini_set('session.upload_progress.enabled', '0');

    // Registrar SafeSessionHandler cuando el manejador es 'files' (mitigación CVE-2026-126714 / phpAfterShell)
    $useSafeHandler = !defined('SESSION_SAFE_HANDLER') || SESSION_SAFE_HANDLER === true;
    $saveHandler = strtolower((string)ini_get('session.save_handler'));
    if ($useSafeHandler && $saveHandler === 'files' && !self::$safeHandlerRegistered && class_exists(\Base\Module\Security\SafeSessionHandler::class)) {
      $maxSessBytes = defined('MAX_SESSION_BYTES') ? (int)MAX_SESSION_BYTES : 1048576;
      $safeHandler = new \Base\Module\Security\SafeSessionHandler(null, null, $maxSessBytes);
      if (@session_set_save_handler($safeHandler, true)) {
        self::$safeHandlerRegistered = true;
      }
    }

    // Habilitar SameSite para protección CSRF adicional
    if (PHP_VERSION_ID >= 70300) {
      // PHP 7.3+ soporta SameSite en session_set_cookie_params
      session_set_cookie_params([
        'lifetime' => $timeSession,
        'path' => $pathSession,
        'domain' => $domainSession,
        'secure' => $sslSession,
        'httponly' => true,
        'samesite' => 'Lax'
      ]);
    } else {
      // Versiones anteriores
      session_set_cookie_params(
        $timeSession,
        $pathSession . '; SameSite=Lax',
        $domainSession,
        $sslSession,
        true // httponly siempre true
      );
    }

    session_start();
    self::$started = true;

    // Purgar cualquier clave residual de upload_progress en la sesión activa (mitigación CVE-2026-109619 / CVE-2026-115560)
    $prefixes = ['upload_progress_'];
    $iniPrefix = (string)ini_get('session.upload_progress.prefix');
    if ($iniPrefix !== '' && !in_array($iniPrefix, $prefixes, true)) {
      $prefixes[] = $iniPrefix;
    }
    if (!empty($_SESSION)) {
      foreach (array_keys($_SESSION) as $sessionKey) {
        if (!is_string($sessionKey)) {
          continue;
        }
        foreach ($prefixes as $prefix) {
          if (str_starts_with($sessionKey, $prefix)) {
            unset($_SESSION[$sessionKey]);
            break;
          }
        }
      }
    }

    self::checkJwtSession();
  }

  /**
   * Cierra la escritura de la sesión de forma segura antes de finalizar la petición (mitigación CVE-2026-129481).
   *
   * @return void
   */
  public static function safeClose(): void
  {
    if (session_status() !== PHP_SESSION_ACTIVE) {
      return;
    }

    try {
      @session_write_close();
    } catch (\Throwable $e) {
      error_log('[Session::safeClose] Error cerrando sesión, abortando de forma segura: ' . $e->getMessage());
      @session_abort();
    }
  }

  /**
   * Aborta la sesión activa sin persistir cambios (uso en errores fatales / RSHUTDOWN; CVE-2026-129481).
   *
   * @return void
   */
  public static function safeAbort(): void
  {
    if (session_status() === PHP_SESSION_ACTIVE) {
      @session_abort();
    }
  }

  /**
   * Indica si el manejador atómico HMAC SafeSessionHandler está activo en la petición actual.
   *
   * @return bool
   */
  public static function isSafeHandlerActive(): bool
  {
    return self::$safeHandlerRegistered;
  }

  /**
   * Callback opcional para revalidar estado/revocación de usuario en BD al restaurar sesión JWT.
   *
   * @var callable|null
   */
  private static $userRevalidator = null;

  /**
   * Campos sensibles que nunca deben serializarse en JWT de cookie ni en sesión por defecto.
   */
  private const DEFAULT_SENSITIVE_FIELDS = [
    'password',
    'pass',
    'password_hash',
    'pwd',
    'secret',
    'two_factor_secret',
    'two_factor_recovery_codes',
    'recovery_codes',
    'remember_token',
    'email_verification_token',
    'password_reset_token',
    'reset_token',
    'api_token',
  ];

  /**
   * Registra un callback opcional que recibe los claims del JWT y devuelve el usuario vigente o false si fue revocado.
   */
  public static function setUserRevalidator(?callable $resolver): void
  {
    self::$userRevalidator = $resolver;
  }

  /**
   * Destruye inmediatamente la sesión y cookies locales cuando el `sid` fue revocado o es inválido,
   * sin sobrescribir el estado `'revoked'` almacenado en la base de datos.
   */
  private static function terminateRevokedSession(): void
  {
    $_SESSION = [];

    if (class_exists('\Base\Module\CookieModule')) {
      $path = defined('PATH_SESSION') ? PATH_SESSION : '/';
      $domain = defined('DOMAIN_SESSION') ? DOMAIN_SESSION : '';
      CookieModule::delete('auth_token', $path, $domain);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
      if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
          session_name(),
          '',
          time() - 42000,
          $params['path'],
          $params['domain'],
          $params['secure'],
          $params['httponly']
        );
      }
      @session_unset();
      @session_destroy();
    }

    self::$started = false;
  }

  /**
   * En modo estricto, valida que la sesión activa en memoria posea un `sid` vigente en SessionRegistry.
   */
  private static function validateActiveSessionSid(): void
  {
    if (empty($_SESSION['user'])) {
      return;
    }
    if (!class_exists(SessionRegistry::class) || !SessionRegistry::isStrictMode() || !SessionRegistry::isAvailable()) {
      return;
    }

    $sid = (string)($_SESSION['_frame_sid'] ?? '');
    if ($sid === '' || !SessionRegistry::isSessionActive($sid)) {
      self::terminateRevokedSession();
    }
  }

  /**
   * Verifica si $_SESSION['user'] está vacía y la restaura usando el JWT firmado con SEED.
   * Si la sesión ya está cargada, valida en modo estricto que su `sid` siga activo.
   */
  private static function checkJwtSession(): void
  {
    if (!empty($_SESSION['user'])) {
      self::validateActiveSessionSid();
      return;
    }

    if (class_exists('\Base\Module\CookieModule') && class_exists('\Base\Module\TokenModule')) {
      $jwtToken = CookieModule::get('auth_token');
      if ($jwtToken) {
        $path = defined('PATH_SESSION') ? PATH_SESSION : '/';
        $domain = defined('DOMAIN_SESSION') ? DOMAIN_SESSION : '';
        try {
          $userData = TokenModule::validateJWT((string)$jwtToken);
        } catch (\Throwable $e) {
          // Si falta SEED o el token está corrupto, limpiar cookie de forma segura sin interrumpir la carga
          CookieModule::delete('auth_token', $path, $domain);
          error_log('[Session::checkJwtSession] Error validando auth_token: ' . $e->getMessage());
          return;
        }

        if ($userData !== false && is_array($userData)) {
          if (isset($userData['user_status']) || isset($userData['status'])) {
            $status = $userData['user_status'] ?? $userData['status'] ?? '';
            if (!in_array($status, ['active', '1', 1, true], true)) {
              CookieModule::delete('auth_token', $path, $domain);
              return;
            }
          } elseif (empty($userData['user_id']) && empty($userData['id']) && empty($userData['id_user'])) {
            CookieModule::delete('auth_token', $path, $domain);
            return;
          }

          $sid = (string)($userData['sid'] ?? '');
          if (class_exists(SessionRegistry::class) && SessionRegistry::isStrictMode() && SessionRegistry::isAvailable()) {
            if ($sid === '' || !SessionRegistry::isSessionActive($sid)) {
              CookieModule::delete('auth_token', $path, $domain);
              return;
            }
          }

          if (is_callable(self::$userRevalidator)) {
            $revalidated = call_user_func(self::$userRevalidator, $userData);
            if ($revalidated === false || !is_array($revalidated)) {
              CookieModule::delete('auth_token', $path, $domain);
              return;
            }
            $userData = array_diff_key($revalidated, array_flip(self::DEFAULT_SENSITIVE_FIELDS));
          }

          unset($userData['sid']);
          $_SESSION['user'] = $userData;
          if ($sid !== '') {
            $_SESSION['_frame_sid'] = $sid;
          }
        } else {
          CookieModule::delete('auth_token', $path, $domain);
        }
      }
    }
  }

  /**
   * Regenera el ID de sesión (usar después de login).
   * Previene ataques de fijación de sesión.
   * 
   * @param bool $deleteOldSession Si es true, elimina la sesión anterior.
   */
  public static function regenerateId(bool $deleteOldSession = true): bool
  {
    if (session_status() !== PHP_SESSION_ACTIVE) {
      return false;
    }

    return session_regenerate_id($deleteOldSession);
  }

  /**
   * Crea los datos de sesión para un usuario e integra JWT persistente usando SEED.
   * Incluye regeneración de ID por seguridad.
   * 
   * @param array $data Datos del usuario.
   * @param array|null $noSelect Campos a excluir de la sesión.
   */
  public static function create_user_session($data, $noSelect = null): void
  {
    // Regenerar ID de sesión en login (previene session fixation)
    self::regenerateId(true);

    if (empty($data[0])) {
      $data = $data;
    } else {
      $data = $data[0];
    }

    $excluded = self::DEFAULT_SENSITIVE_FIELDS;
    if (is_array($noSelect) && !empty($noSelect)) {
      $excluded = array_merge($excluded, $noSelect);
    }
    $data = array_diff_key((array)$data, array_flip($excluded));

    $sid = SessionRegistry::generateSid();
    $_SESSION['user'] = $data;
    $_SESSION['_frame_sid'] = $sid;

    $ttl = class_exists('\Base\Module\TokenModule')
      ? TokenModule::getJwtExpiration()
      : (defined('TIME_MONTH_S') ? TIME_MONTH_S : (86400 * 30));
    SessionRegistry::registerSession($data, $sid, $ttl, session_id() ?: null);

    // Crear cookie JWT con payload mínimo seguro + sid revocable
    if (class_exists('\Base\Module\TokenModule') && class_exists('\Base\Module\CookieModule')) {
      try {
        $jwtPayload = $data;
        if ($noSelect === null) {
          // Por defecto almacenar solo identificadores y estado mínimo si el caller no definió proyección explícita
          $jwtPayload = array_filter([
            'user_id' => $data['user_id'] ?? $data['id_user'] ?? $data['id'] ?? null,
            'id' => $data['id'] ?? $data['user_id'] ?? null,
            'username' => $data['username'] ?? null,
            'status' => $data['status'] ?? $data['user_status'] ?? 'active',
          ], static fn($v): bool => $v !== null);
        }
        $jwtPayload['sid'] = $sid;

        $jwtToken = TokenModule::configJWT($jwtPayload, $ttl);
        $expiration = $ttl;
        $path = defined('PATH_SESSION') ? PATH_SESSION : '/';
        $domain = defined('DOMAIN_SESSION') ? DOMAIN_SESSION : '';
        $secure = defined('SSL_SESSION') ? SSL_SESSION : SecurityModule::isHttpsRequest();

        CookieModule::set('auth_token', [
          'value' => $jwtToken,
          'expired' => $expiration,
          'path' => $path,
          'domain' => $domain,
          'secure' => $secure,
          'httponly' => true,
          'samesite' => 'Lax'
        ]);
      } catch (\Throwable $e) {
        error_log('[Session::create_user_session] No se pudo emitir JWT persistente: ' . $e->getMessage());
      }
    }
  }

  /**
   * Verifica si la sesión pertenece al usuario especificado.
   * 
   * @param mixed $my_id ID del usuario a verificar.
   * @param string $camp Campo de la BD a comparar.
   * @return bool True si la sesión pertenece al usuario.
   */
  public static function my_session($my_id = null, $camp = 'user_id'): bool
  {
    self::checkJwtSession();
    $my_post = false;

    if (!is_null($my_id)) {
      $user = (!empty($_SESSION['user'])) ? $_SESSION['user'][$camp] : null;
    } else {
      $user = ($_SESSION['user'][$camp]) ?? null;
    }

    if ($user !== null) {
      if (!is_null($my_id)) {
        $my_post = ($user == $my_id) ? true : false;
      } else {
        $my_post = true;
      }
    }

    return $my_post;
  }

  /**
   * Muestra los datos de sesión del usuario.
   * 
   * @return array|false Datos del usuario o false si no existe.
   */
  public static function user_session_show()
  {
    self::checkJwtSession();
    if (!empty($_SESSION['user'])) {
      return $_SESSION['user'];
    } else {
      return false;
    }
  }

  /**
   * Verifica si existe una sesión de usuario activa.
   * 
   * @return bool True si hay sesión activa.
   */
  public static function session_active(): bool
  {
    self::checkJwtSession();
    return !empty($_SESSION['user']);
  }

  /**
   * Obtiene un dato específico de la sesión del usuario.
   * 
   * @param string $request_data Nombre del campo a obtener.
   * @return mixed Valor del campo o null si no existe.
   */
  public static function session_data($request_data)
  {
    self::checkJwtSession();
    return $_SESSION['user'][$request_data] ?? null;
  }

  /**
   * Destruye completamente la sesión y elimina el JWT de autenticación.
   * Usar en logout para máxima seguridad.
   */
  public static function session_end_all(): void
  {
    $sid = (string)($_SESSION['_frame_sid'] ?? '');
    if ($sid === '' && class_exists('\Base\Module\CookieModule') && class_exists('\Base\Module\TokenModule')) {
      $jwtToken = CookieModule::get('auth_token');
      if (!empty($jwtToken)) {
        try {
          $claims = TokenModule::validateJWT((string)$jwtToken);
          if (is_array($claims) && !empty($claims['sid'])) {
            $sid = (string)$claims['sid'];
          }
        } catch (\Throwable $e) {
          // Ignorar token inválido o SEED ausente en cierre de sesión
        }
      }
    }

    if ($sid !== '' && class_exists(SessionRegistry::class) && SessionRegistry::isAvailable()) {
      SessionRegistry::markLoggedOut($sid);
    }

    // Limpiar todas las variables de sesión
    $_SESSION = [];

    // Eliminar cookie JWT de autenticación persistente
    if (class_exists('\Base\Module\CookieModule')) {
      $path = defined('PATH_SESSION') ? PATH_SESSION : '/';
      $domain = defined('DOMAIN_SESSION') ? DOMAIN_SESSION : '';
      CookieModule::delete('auth_token', $path, $domain);
    }

    // Eliminar cookie de sesión
    if (ini_get('session.use_cookies')) {
      $params = session_get_cookie_params();
      setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
      );
    }

    // Destruir la sesión
    session_unset();
    session_destroy();
    self::$started = false;
  }

  /**
   * Alias de session_end_all() para destruir completamente la sesión activa.
   */
  public static function clear(): void
  {
    self::session_end_all();
  }

  /**
   * Limpia una variable específica de la sesión.
   * 
   * @param string $session Nombre de la variable a limpiar.
   */
  public static function session_end($session): void
  {
    unset($_SESSION[$session]);
  }

  /**
   * Resolver personalizado para roles de usuario.
   */
  private static $roleResolver = null;

  /**
   * Registra un callback personalizado para resolver roles de usuario.
   * 
   * @param callable $resolver Función que recibe ($userId, $sessionData) y retorna array ['role_id' => ..., 'role_name' => ...]
   */
  public static function setRoleResolver(?callable $resolver): void
  {
    self::$roleResolver = $resolver;
  }

  /**
   * Obtiene el rol del usuario actual.
   * 
   * @param array|null $userContext Contexto o datos opcionales de usuario para resolver el rol.
   * @return array Datos del rol (role_id, role_name).
   */
  public static function role(?array $userContext = null): array
  {
    if (self::$roleResolver !== null) {
      $user = $userContext ?? (Session::session_active() ? Session::session_data('user_id') : null);
      $sessionData = $userContext ?? ($_SESSION['user'] ?? ($_SESSION ?? []));
      $resolved = call_user_func(self::$roleResolver, $user, $sessionData);
      if (is_array($resolved)) {
        return $resolved;
      }
    }

    // Si se pasa contexto con rol explícito
    if ($userContext !== null && isset($userContext['role'])) {
      if (is_array($userContext['role'])) {
        return $userContext['role'];
      }
      return [
        'role_id' => $userContext['role_id'] ?? 1,
        'role_name' => (string)$userContext['role']
      ];
    }

    // Si el rol está guardado directamente en los datos de sesión:
    if (Session::session_active()) {
      $roleData = Session::session_data('role');
      if (is_array($roleData)) {
        return $roleData;
      } elseif (is_string($roleData) && !empty($roleData)) {
        return [
          'role_id' => Session::session_data('role_id') ?? 1,
          'role_name' => $roleData
        ];
      }
    }

    // Fallback seguro: usuario invitado sin privilegios
    return [
      'role_id' => 0,
      'role_name' => 'guest'
    ];
  }

  /**
   * Verifica si el usuario actual es administrador.
   * 
   * @return bool True si es administrador.
   */
  public static function admin(): bool
  {
    $roleName = Session::role()['role_name'] ?? '';
    return in_array($roleName, ['administrator', 'admin'], true);
  }

  /**
   * Alias para SecurityModule::getCsrfToken()
   * 
   * @return string Token CSRF.
   */
  public static function csrfToken(): string
  {
    return SecurityModule::getCsrfToken();
  }

  /**
   * Alias para SecurityModule::validateCsrfToken()
   * 
   * @param string|null $token Token a validar.
   * @return bool True si es válido.
   */
  public static function validateCsrf(?string $token): bool
  {
    return SecurityModule::validateCsrfToken($token);
  }
}
