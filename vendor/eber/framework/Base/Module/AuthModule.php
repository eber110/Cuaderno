<?php

namespace Base\Module;

use Base\Builder\Builder;
use Base\Module\Security\AccessBlocker;
use Base\Module\Security\SessionRegistry;
use Exception;

/**
 * Módulo de Autenticación Ligero, Seguro y Agnóstico de Esquema.
 * 
 * Ofrece gestión de autenticación desacoplada sin imponer nombres rígidos
 * de tablas ni columnas. Compatible con Argon2id y Bcrypt nativo.
 * 
 * @example
 * // Iniciar sesión con email y contraseña:
 * if (AuthModule::attempt($email, $password)) {
 *     // Usuario autenticado
 *     $user = AuthModule::user();
 * }
 * 
 * // Verificar si hay usuario autenticado:
 * if (AuthModule::check()) { ... }
 * 
 * // Cerrar sesión:
 * AuthModule::logout();
 */
class AuthModule
{
  /**
   * Hash Argon2id ficticio válido (m=65536, t=4, p=3) para mitigación en tiempo constante contra enumeración.
   */
  private const DUMMY_ARGON2ID_HASH = '$argon2id$v=19$m=65536,t=4,p=3$VktSYUl2c2tzREZwb2IwTw$G4RG/o69zNhZF053yL9L/NlaqlobpVE4Ofg9i7QGNbo';

  /**
   * Hash Bcrypt ficticio válido (cost=12) usado como fallback cuando falta PASSWORD_ARGON2ID.
   */
  private const DUMMY_BCRYPT_HASH = '$2y$12$MZ4mcOR8nyT.a8WGEteYAukrVsYEByyGM1eBss5DmX3rPqCp97WpW';

  /**
   * Límite de entradas rastreadas en el archivo de rate limiting de autenticación.
   */
  private const MAX_RATE_LIMIT_KEYS = 5000;

  /**
   * Último mensaje de error genérico generado por attempt().
   */
  private static ?string $lastError = null;

  /**
   * Devuelve el último mensaje de error unificado de autenticación.
   *
   * @return string|null Mensaje genérico de error o null si no hubo fallo.
   */
  public static function getLastError(): ?string
  {
    return self::$lastError;
  }

  /**
   * Resuelve la ruta del archivo JSON para rate limiting de autenticación sin contaminar el repo del framework.
   */
  private static function getRateLimitStoragePath(): string
  {
    if (defined('ROUTE_SAFETY')) {
      $safetyDir = rtrim(str_replace('\\', '/', (string)ROUTE_SAFETY), '/');
      if (is_dir(dirname($safetyDir))) {
        return $safetyDir . '/auth_rate_limits.json';
      }
    }

    if (defined('ROOT_PATH')) {
      $root = rtrim(str_replace('\\', '/', (string)ROOT_PATH), '/');
      if (is_dir($root . '/App')) {
        return $root . '/App/Safety/auth_rate_limits.json';
      }
    }

    $key = sha1((string)(defined('ROOT_PATH') ? ROOT_PATH : getcwd()));
    return str_replace('\\', '/', sys_get_temp_dir()) . '/frame_auth_rl_' . $key . '.json';
  }

  /**
   * Poda entradas expiradas del almacenamiento de rate limiting de login.
   */
  private static function pruneRateLimits(array &$data, int $now, int $windowSeconds): void
  {
    foreach ($data as $k => $timestamps) {
      if (!is_array($timestamps)) {
        unset($data[$k]);
        continue;
      }
      $recent = array_values(array_filter(
        $timestamps,
        static fn($ts): bool => ($now - (int)$ts) <= $windowSeconds
      ));
      if (empty($recent)) {
        unset($data[$k]);
      } else {
        $data[$k] = $recent;
      }
    }

    if (count($data) > self::MAX_RATE_LIMIT_KEYS) {
      $data = array_slice($data, -self::MAX_RATE_LIMIT_KEYS, null, true);
    }
  }

  /**
   * Verifica si la combinación IP/identificador o la IP superó el umbral de intentos fallidos.
   */
  private static function isAttemptRateLimited(string $pairKey, string $ipKey, int $maxAttempts, int $windowSeconds): bool
  {
    if ($maxAttempts <= 0 || $windowSeconds <= 0) {
      return false;
    }

    $storage = self::getRateLimitStoragePath();
    if (!is_file($storage)) {
      return false;
    }

    $ipCap = max($maxAttempts * 4, 20);
    return (bool)AccessBlocker::updateJsonTransaction(
      $storage,
      [],
      static function (array &$data, bool &$dirty) use ($pairKey, $ipKey, $maxAttempts, $ipCap, $windowSeconds): bool {
        $now = time();
        $beforeCount = count($data);
        self::pruneRateLimits($data, $now, $windowSeconds);
        if (count($data) !== $beforeCount) {
          $dirty = true;
        }

        $pairCount = isset($data[$pairKey]) && is_array($data[$pairKey]) ? count($data[$pairKey]) : 0;
        $ipCount = isset($data[$ipKey]) && is_array($data[$ipKey]) ? count($data[$ipKey]) : 0;

        return $pairCount >= $maxAttempts || $ipCount >= $ipCap;
      }
    );
  }

  /**
   * Registra un intento fallido o limpia los intentos tras un login exitoso.
   */
  private static function updateAttemptRateLimit(string $pairKey, string $ipKey, int $windowSeconds, bool $clearPair = false): void
  {
    if ($windowSeconds <= 0) {
      return;
    }

    $storage = self::getRateLimitStoragePath();
    AccessBlocker::updateJsonTransaction(
      $storage,
      [],
      static function (array &$data, bool &$dirty) use ($pairKey, $ipKey, $windowSeconds, $clearPair): void {
        $now = time();
        self::pruneRateLimits($data, $now, $windowSeconds);

        if ($clearPair) {
          if (isset($data[$pairKey])) {
            unset($data[$pairKey]);
          }
          $dirty = true;
          return;
        }

        $data[$pairKey][] = $now;
        $data[$ipKey][] = $now;
        $dirty = true;
      }
    );
  }

  /**
   * Genera un hash seguro para la contraseña.
   * Utiliza PASSWORD_ARGON2ID si está disponible en PHP, de lo contrario PASSWORD_BCRYPT.
   *
   * @param string $password Contraseña en texto plano
   * @return string Hash de la contraseña
   */
  public static function hashPassword(string $password): string
  {
    if (defined('PASSWORD_ARGON2ID')) {
      return password_hash($password, PASSWORD_ARGON2ID, [
        'memory_cost' => 65536,
        'time_cost'   => 4,
        'threads'     => 3
      ]);
    }
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
  }

  /**
   * Comprueba si una contraseña coincide con su hash almacenado.
   *
   * @param string $password Contraseña en texto plano
   * @param string $hash Hash almacenado
   * @return bool True si es válida
   */
  public static function verifyPassword(string $password, string $hash): bool
  {
    return password_verify($password, $hash);
  }

  /**
   * Intenta autenticar a un usuario buscando en la base de datos y verificando su contraseña.
   * Ejecuta verificación en tiempo constante contra un hash ficticio cuando el usuario no existe
   * para prevenir enumeración, unifica el mensaje de fallo e integra rate limiting básico.
   *
   * @param string $identifier Identificador (correo, nombre de usuario, etc.)
   * @param string $password Contraseña en texto plano
   * @param string $table Nombre de la tabla de usuarios (por defecto 'users')
   * @param string $column Nombre de la columna de identificación (por defecto 'email')
   * @param string $passwordColumn Nombre de la columna que almacena el hash de la clave (por defecto 'password')
   * @param int $maxAttempts Máximo de intentos fallidos permitidos en la ventana (0 desactiva el límite)
   * @param int $windowSeconds Ventana de tiempo en segundos para rate limiting (por defecto 300)
   * @return bool True si la autenticación fue exitosa
   */
  public static function attempt(
    string $identifier,
    string $password,
    string $table = 'users',
    string $column = 'email',
    string $passwordColumn = 'password',
    int $maxAttempts = 5,
    int $windowSeconds = 300
  ): bool {
    self::$lastError = null;
    $clientIp = class_exists(SecurityModule::class)
      ? SecurityModule::resolveClientIp()
      : (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $normId = strtolower(trim($identifier));
    $pairKey = 'pair_' . hash('sha256', $clientIp . '|' . $normId);
    $ipKey = 'ip_' . hash('sha256', $clientIp);

    if (self::isAttemptRateLimited($pairKey, $ipKey, $maxAttempts, $windowSeconds)) {
      self::$lastError = 'Demasiados intentos de inicio de sesión. Intente nuevamente más tarde.';
      return false;
    }

    try {
      $builder = new Builder($table);
      $user = $builder->where($column, $identifier)->get_one();

      $userData = (is_array($user) && isset($user[0]) && is_array($user[0])) ? $user[0] : null;
      $storedHash = ($userData !== null && !empty($userData[$passwordColumn]))
        ? (string)$userData[$passwordColumn]
        : '';

      $dummyHash = defined('PASSWORD_ARGON2ID') ? self::DUMMY_ARGON2ID_HASH : self::DUMMY_BCRYPT_HASH;
      $hashToVerify = $storedHash !== '' ? $storedHash : $dummyHash;
      $isValidPassword = self::verifyPassword($password, $hashToVerify);

      if ($userData === null || $storedHash === '' || !$isValidPassword) {
        if ($maxAttempts > 0) {
          self::updateAttemptRateLimit($pairKey, $ipKey, $windowSeconds, false);
        }
        self::$lastError = 'Credenciales inválidas.';
        return false;
      }

      if ($maxAttempts > 0) {
        self::updateAttemptRateLimit($pairKey, $ipKey, $windowSeconds, true);
      }

      // No guardar el hash de la contraseña en la sesión
      unset($userData[$passwordColumn]);

      self::login($userData);
      return true;
    } catch (\Throwable $e) {
      error_log("AuthModule::attempt error: " . $e->getMessage());
      self::$lastError = 'Credenciales inválidas.';
      return false;
    }
  }

  /**
   * Inicia sesión manualmente pasando el array con datos del usuario.
   *
   * @param array $userData Datos del usuario
   * @return void
   */
  public static function login(array $userData): void
  {
    if (session_status() === PHP_SESSION_NONE) {
      Session::start();
    }

    Session::regenerateId(true);

    // Normalizar ID de usuario y eliminar campos sensibles antes de guardar en sesión/JWT
    unset(
      $userData['password'],
      $userData['pass'],
      $userData['password_hash'],
      $userData['pwd'],
      $userData['secret'],
      $userData['two_factor_secret'],
      $userData['recovery_codes']
    );

    $userId = $userData['id'] ?? $userData['id_user'] ?? $userData['user_id'] ?? null;
    if ($userId !== null && !isset($userData['user_id'])) {
      $userData['user_id'] = $userId;
    }

    $sid = SessionRegistry::generateSid();
    $_SESSION['user'] = $userData;
    $_SESSION['_frame_sid'] = $sid;

    $ttl = class_exists(TokenModule::class) ? TokenModule::getJwtExpiration() : (86400 * 7);
    SessionRegistry::registerSession($userData, $sid, $ttl, session_id() ?: null);

    // Sincronizar token JWT persistente con claims mínimos + sid revocable
    if (class_exists(TokenModule::class) && !empty($userId)) {
      try {
        $jwtClaims = array_filter([
          'user_id' => $userId,
          'id' => $userData['id'] ?? $userId,
          'username' => $userData['username'] ?? null,
          'status' => $userData['status'] ?? $userData['user_status'] ?? 'active',
          'sid' => $sid,
        ], static fn($v): bool => $v !== null);

        $jwt = TokenModule::configJWT($jwtClaims, $ttl);
        if ($jwt) {
          CookieModule::set('auth_token', [
            'value'    => $jwt,
            'expired'  => $ttl,
            'httponly' => true,
            'secure'   => defined('SSL_SESSION') ? SSL_SESSION : SecurityModule::isHttpsRequest(),
            'samesite' => 'Lax',
          ]);
        }
      } catch (\Throwable $e) {
        // Token opcional o SEED no configurado
      }
    }
  }

  /**
   * Inicia sesión para un usuario a partir de su ID en la base de datos.
   *
   * @param int|string $id ID del usuario
   * @param string $table Nombre de la tabla
   * @param string $idColumn Nombre de la columna ID
   * @return bool True si el usuario fue encontrado y logueado
   */
  public static function loginUsingId(int|string $id, string $table = 'users', string $idColumn = 'id'): bool
  {
    try {
      $builder = new Builder($table);
      $user = $builder->where($idColumn, $id)->get_one();

      if (empty($user) || !isset($user[0])) {
        return false;
      }

      $userData = $user[0];
      unset($userData['password'], $userData['pass']);

      self::login($userData);
      return true;
    } catch (Exception $e) {
      error_log("AuthModule::loginUsingId error: " . $e->getMessage());
      return false;
    }
  }

  /**
   * Comprueba si hay un usuario actualmente autenticado en la sesión.
   *
   * @return bool True si está autenticado
   */
  public static function check(): bool
  {
    return Session::session_active();
  }

  /**
   * Obtiene todos los datos del usuario autenticado actual.
   *
   * @return array|null Array con los datos del usuario o null si no está logueado
   */
  public static function user(): ?array
  {
    if (!self::check()) {
      return null;
    }
    return $_SESSION['user'] ?? null;
  }

  /**
   * Obtiene el identificador principal (ID) del usuario autenticado.
   *
   * @return int|string|null ID del usuario o null
   */
  public static function id(): int|string|null
  {
    $user = self::user();
    if (!$user) {
      return null;
    }
    return $user['id'] ?? $user['id_user'] ?? $user['user_id'] ?? null;
  }

  /**
   * Cierra la sesión del usuario actual y elimina tokens asociados.
   *
   * @return void
   */
  public static function logout(): void
  {
    Session::session_end_all();
    if (class_exists(CookieModule::class)) {
      CookieModule::delete('auth_token');
    }
  }
}
