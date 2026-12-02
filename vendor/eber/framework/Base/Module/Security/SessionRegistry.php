<?php

namespace Base\Module\Security;

use Base\Module\SecurityModule;

/**
 * Registro persistente de sesiones de usuario multi-motor (SQLite, MySQL y PostgreSQL).
 *
 * Permite vincular cada sesión PHP y token JWT persistente (`auth_token`) a un
 * identificador criptográfico revocable (`sid`), habilitando:
 * - Búsqueda de usuarios y consulta de historial de conexiones/desconexiones.
 * - Revocación forzada individual o global ante compromiso de token.
 * - Modo estricto por defecto: tokens sin `sid` válido o revocados se invalidan al instante.
 */
class SessionRegistry
{
  public const TABLE_NAME = 'frame_user_sessions';

  private static ?\PDO $customPdo = null;
  private static ?\PDO $cachedPdo = null;
  private static string $cachedDsnKey = '';

  /**
   * Instancias PDO ya inicializadas con la tabla en este proceso.
   *
   * @var array<int, bool>
   */
  private static array $ensuredPdoIds = [];

  /**
   * Caché por petición HTTP para realizar como máximo una consulta por `sid`.
   *
   * @var array<string, bool>
   */
  private static array $requestVerifiedSids = [];

  /**
   * Inyecta una instancia PDO personalizada (útil para pruebas aisladas).
   */
  public static function setPdo(?\PDO $pdo): void
  {
    self::$customPdo = $pdo;
    self::$requestVerifiedSids = [];
    if ($pdo === null) {
      self::$ensuredPdoIds = [];
    }
  }

  /**
   * Reinicia las cachés internas del registro de sesiones.
   */
  public static function reset(): void
  {
    self::$customPdo = null;
    self::$cachedPdo = null;
    self::$cachedDsnKey = '';
    self::$ensuredPdoIds = [];
    self::$requestVerifiedSids = [];
  }

  /**
   * Indica si la revocación estricta de sesiones y tokens está habilitada (true por defecto).
   */
  public static function isStrictMode(): bool
  {
    if (defined('SESSION_STRICT_REVOCATION')) {
      return filter_var(SESSION_STRICT_REVOCATION, FILTER_VALIDATE_BOOLEAN);
    }
    $envVal = $_ENV['SESSION_STRICT_REVOCATION'] ?? $_SERVER['SESSION_STRICT_REVOCATION'] ?? getenv('SESSION_STRICT_REVOCATION');
    if ($envVal !== false && $envVal !== null && trim((string)$envVal) !== '') {
      return filter_var($envVal, FILTER_VALIDATE_BOOLEAN);
    }
    return true;
  }

  /**
   * Genera un identificador criptográfico único de sesión (`sid` / `jti`).
   */
  public static function generateSid(): string
  {
    return bin2hex(random_bytes(32));
  }

  /**
   * Valida el formato hexadecimal seguro de un `sid`.
   */
  public static function isValidSid(string $sid): bool
  {
    return preg_match('/^[a-f0-9]{32,64}$/', $sid) === 1;
  }

  /**
   * Devuelve las sentencias DDL para crear la tabla `frame_user_sessions` e índices según el motor.
   *
   * @return array<int, string>
   */
  public static function getCreateTableStatements(string $driver): array
  {
    $driverNorm = strtolower(trim($driver));
    $table = self::TABLE_NAME;

    if ($driverNorm === 'mysql' || $driverNorm === 'mysqli') {
      return [
        "CREATE TABLE IF NOT EXISTS `{$table}` (
          `sid` VARCHAR(64) NOT NULL,
          `user_id` VARCHAR(128) NOT NULL,
          `username` VARCHAR(191) NULL DEFAULT NULL,
          `user_email` VARCHAR(255) NULL DEFAULT NULL,
          `user_role` VARCHAR(64) NULL DEFAULT NULL,
          `php_session_id` VARCHAR(128) NULL DEFAULT NULL,
          `ip_address` VARCHAR(64) NULL DEFAULT NULL,
          `user_agent` VARCHAR(512) NULL DEFAULT NULL,
          `status` VARCHAR(20) NOT NULL DEFAULT 'active',
          `logged_in_at` DATETIME NOT NULL,
          `last_activity_at` DATETIME NOT NULL,
          `expires_at` DATETIME NOT NULL,
          `logged_out_at` DATETIME NULL DEFAULT NULL,
          `revoked_at` DATETIME NULL DEFAULT NULL,
          `revoked_reason` VARCHAR(255) NULL DEFAULT NULL,
          PRIMARY KEY (`sid`),
          INDEX `idx_fus_user_id` (`user_id`),
          INDEX `idx_fus_user_email` (`user_email`(191)),
          INDEX `idx_fus_username` (`username`),
          INDEX `idx_fus_status` (`status`),
          INDEX `idx_fus_logged_in` (`logged_in_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",
      ];
    }

    if ($driverNorm === 'pgsql' || $driverNorm === 'postgres' || $driverNorm === 'postgresql') {
      return [
        "CREATE TABLE IF NOT EXISTS {$table} (
          sid VARCHAR(64) PRIMARY KEY,
          user_id VARCHAR(128) NOT NULL,
          username VARCHAR(191) NULL,
          user_email VARCHAR(255) NULL,
          user_role VARCHAR(64) NULL,
          php_session_id VARCHAR(128) NULL,
          ip_address VARCHAR(64) NULL,
          user_agent VARCHAR(512) NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'active',
          logged_in_at TIMESTAMP NOT NULL,
          last_activity_at TIMESTAMP NOT NULL,
          expires_at TIMESTAMP NOT NULL,
          logged_out_at TIMESTAMP NULL,
          revoked_at TIMESTAMP NULL,
          revoked_reason VARCHAR(255) NULL
        );",
        "CREATE INDEX IF NOT EXISTS idx_fus_user_id ON {$table} (user_id);",
        "CREATE INDEX IF NOT EXISTS idx_fus_user_email ON {$table} (user_email);",
        "CREATE INDEX IF NOT EXISTS idx_fus_username ON {$table} (username);",
        "CREATE INDEX IF NOT EXISTS idx_fus_status ON {$table} (status);",
        "CREATE INDEX IF NOT EXISTS idx_fus_logged_in ON {$table} (logged_in_at);",
      ];
    }

    return [
      "CREATE TABLE IF NOT EXISTS {$table} (
        sid TEXT PRIMARY KEY,
        user_id TEXT NOT NULL,
        username TEXT NULL,
        user_email TEXT NULL,
        user_role TEXT NULL,
        php_session_id TEXT NULL,
        ip_address TEXT NULL,
        user_agent TEXT NULL,
        status TEXT NOT NULL DEFAULT 'active',
        logged_in_at TEXT NOT NULL,
        last_activity_at TEXT NOT NULL,
        expires_at TEXT NOT NULL,
        logged_out_at TEXT NULL,
        revoked_at TEXT NULL,
        revoked_reason TEXT NULL
      );",
      "CREATE INDEX IF NOT EXISTS idx_fus_user_id ON {$table} (user_id);",
      "CREATE INDEX IF NOT EXISTS idx_fus_user_email ON {$table} (user_email);",
      "CREATE INDEX IF NOT EXISTS idx_fus_username ON {$table} (username);",
      "CREATE INDEX IF NOT EXISTS idx_fus_status ON {$table} (status);",
      "CREATE INDEX IF NOT EXISTS idx_fus_logged_in ON {$table} (logged_in_at);",
    ];
  }

  /**
   * Indica si existe una conexión de base de datos disponible para persistir sesiones.
   */
  public static function isAvailable(): bool
  {
    return self::resolvePdo() !== null;
  }

  /**
   * Resuelve una conexión PDO sin lanzar páginas de error HTML si la BD no está configurada.
   */
  public static function resolvePdo(): ?\PDO
  {
    if (self::$customPdo !== null) {
      return self::$customPdo;
    }

    $driver = strtolower(trim((string)(defined('DB_DRIVER') ? DB_DRIVER : ($_ENV['DB_CONNECTION'] ?? $_SERVER['DB_CONNECTION'] ?? ''))));
    $dbName = trim((string)(defined('BD') ? BD : ($_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? '')));

    if ($dbName === '') {
      return null;
    }

    if ($driver === '') {
      $driver = 'mysql';
    }

    $host = trim((string)(defined('NAMESERVER') ? NAMESERVER : ($_ENV['DB_HOST'] ?? $_SERVER['DB_HOST'] ?? '127.0.0.1')));
    $port = trim((string)(defined('DB_PORT') ? DB_PORT : ($_ENV['DB_PORT'] ?? $_SERVER['DB_PORT'] ?? '')));
    $user = (string)(defined('USER') ? USER : ($_ENV['DB_USERNAME'] ?? $_SERVER['DB_USERNAME'] ?? 'root'));
    $pass = (string)(defined('PASS') ? PASS : ($_ENV['DB_PASSWORD'] ?? $_SERVER['DB_PASSWORD'] ?? ''));
    $charset = trim((string)(defined('CHARSET') ? CHARSET : ($_ENV['DB_CHARSET'] ?? $_SERVER['DB_CHARSET'] ?? 'utf8mb4')));

    $dsnKey = $driver . '|' . $host . '|' . $port . '|' . $dbName . '|' . $user;
    if (self::$cachedPdo !== null && self::$cachedDsnKey === $dsnKey) {
      return self::$cachedPdo;
    }

    try {
      if ($driver === 'sqlite') {
        $sqlitePath = $dbName;
        if ($sqlitePath !== ':memory:' && defined('ROOT_PATH')) {
          if (!str_starts_with($sqlitePath, '/') && !preg_match('/^[a-zA-Z]:[\\\\\/]/', $sqlitePath)) {
            $sqlitePath = rtrim(str_replace('\\', '/', (string)ROOT_PATH), '/') . '/' . ltrim(str_replace('\\', '/', $sqlitePath), '/');
          }
        }
        $sqlitePath = str_replace('\\', '/', $sqlitePath);
        if ($sqlitePath !== ':memory:') {
          $dir = dirname($sqlitePath);
          if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
          }
        }
        $pdo = new \PDO('sqlite:' . $sqlitePath, null, null, [
          \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
          \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
          \PDO::ATTR_TIMEOUT            => 3,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA synchronous = NORMAL;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');
      } elseif ($driver === 'pgsql') {
        $portStr = $port !== '' ? ';port=' . (int)$port : '';
        $dsn = "pgsql:host={$host}{$portStr};dbname={$dbName}";
        if ($charset !== '') {
          $dsn .= ";options='--client_encoding={$charset}'";
        }
        $pdo = new \PDO($dsn, $user, $pass, [
          \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
          \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
          \PDO::ATTR_TIMEOUT            => 3,
        ]);
      } else {
        $portStr = $port !== '' ? ';port=' . (int)$port : '';
        $dsn = "mysql:host={$host}{$portStr};dbname={$dbName};charset={$charset}";
        $pdo = new \PDO($dsn, $user, $pass, [
          \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
          \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
          \PDO::ATTR_EMULATE_PREPARES   => false,
          \PDO::ATTR_TIMEOUT            => 3,
        ]);
      }

      self::$cachedPdo = $pdo;
      self::$cachedDsnKey = $dsnKey;
      return $pdo;
    } catch (\Throwable $e) {
      error_log('[SessionRegistry::resolvePdo] Error de conexión: ' . $e->getMessage());
      return null;
    }
  }

  /**
   * Garantiza la existencia de la tabla `frame_user_sessions` sobre la conexión PDO dada.
   */
  public static function ensureTable(\PDO $pdo): bool
  {
    $objId = spl_object_id($pdo);
    if (isset(self::$ensuredPdoIds[$objId])) {
      return true;
    }

    try {
      $driver = strtolower((string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME));
      foreach (self::getCreateTableStatements($driver) as $sql) {
        $pdo->exec($sql);
      }
      self::$ensuredPdoIds[$objId] = true;
      return true;
    } catch (\Throwable $e) {
      error_log('[SessionRegistry::ensureTable] Error creando tabla de sesiones: ' . $e->getMessage());
      return false;
    }
  }

  /**
   * Registra una nueva sesión activa tras iniciar sesión exitosamente.
   */
  public static function registerSession(
    array $userData,
    string $sid,
    int $ttlSeconds,
    ?string $phpSessionId = null,
    ?\PDO $pdo = null
  ): bool {
    if (!self::isValidSid($sid)) {
      return false;
    }

    $conn = $pdo ?? self::resolvePdo();
    if ($conn === null || !self::ensureTable($conn)) {
      return false;
    }

    $rawUserId = $userData['id'] ?? $userData['user_id'] ?? $userData['id_user'] ?? '';
    $userId = trim((string)$rawUserId);
    if ($userId === '') {
      return false;
    }

    $username = $userData['username'] ?? $userData['name'] ?? $userData['nombre'] ?? $userData['full_name'] ?? null;
    $usernameStr = ($username !== null && trim((string)$username) !== '') ? mb_substr(trim((string)$username), 0, 191, 'UTF-8') : null;

    $email = $userData['email'] ?? $userData['correo'] ?? $userData['mail'] ?? null;
    $emailStr = ($email !== null && trim((string)$email) !== '') ? mb_substr(trim((string)$email), 0, 255, 'UTF-8') : null;

    $roleRaw = $userData['role'] ?? $userData['user_role'] ?? $userData['role_name'] ?? null;
    if (is_array($roleRaw)) {
      $roleRaw = $roleRaw['role_name'] ?? $roleRaw['name'] ?? $roleRaw['role_id'] ?? null;
    }
    $roleStr = ($roleRaw !== null && trim((string)$roleRaw) !== '') ? mb_substr(trim((string)$roleRaw), 0, 64, 'UTF-8') : null;

    $ip = class_exists(SecurityModule::class)
      ? SecurityModule::resolveClientIp()
      : (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $ipStr = $ip !== '' ? substr($ip, 0, 64) : null;

    $ua = trim((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $uaStr = $ua !== '' ? substr($ua, 0, 500) : null;

    $phpSess = ($phpSessionId !== null && trim($phpSessionId) !== '') ? substr(trim($phpSessionId), 0, 128) : null;

    $nowTs = time();
    $ttl = max(60, $ttlSeconds);
    $nowStr = date('Y-m-d H:i:s', $nowTs);
    $expStr = date('Y-m-d H:i:s', $nowTs + $ttl);

    $table = self::TABLE_NAME;
    $sql = "INSERT INTO {$table} (
      sid, user_id, username, user_email, user_role, php_session_id,
      ip_address, user_agent, status, logged_in_at, last_activity_at, expires_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?)";

    try {
      $stmt = $conn->prepare($sql);
      $ok = $stmt->execute([
        $sid,
        substr($userId, 0, 128),
        $usernameStr,
        $emailStr,
        $roleStr,
        $phpSess,
        $ipStr,
        $uaStr,
        $nowStr,
        $nowStr,
        $expStr,
      ]);
      if ($ok) {
        self::$requestVerifiedSids[$sid] = true;
      }
      return $ok;
    } catch (\Throwable $e) {
      error_log('[SessionRegistry::registerSession] Error registrando sesión: ' . $e->getMessage());
      return false;
    }
  }

  /**
   * Comprueba si un `sid` permanece activo y vigente en la base de datos.
   */
  public static function isSessionActive(string $sid, ?\PDO $pdo = null): bool
  {
    if (!self::isValidSid($sid)) {
      return false;
    }

    if (array_key_exists($sid, self::$requestVerifiedSids)) {
      return self::$requestVerifiedSids[$sid];
    }

    $conn = $pdo ?? self::resolvePdo();
    if ($conn === null || !self::ensureTable($conn)) {
      // Fail-closed si no existe tabla/BD cuando la conexión estaba configurada pero falló
      self::$requestVerifiedSids[$sid] = false;
      return false;
    }

    $table = self::TABLE_NAME;
    try {
      $stmt = $conn->prepare("SELECT status, expires_at, last_activity_at FROM {$table} WHERE sid = ? LIMIT 1");
      $stmt->execute([$sid]);
      $row = $stmt->fetch(\PDO::FETCH_ASSOC);

      if (!is_array($row) || ($row['status'] ?? '') !== 'active') {
        self::$requestVerifiedSids[$sid] = false;
        return false;
      }

      $nowTs = time();
      $nowStr = date('Y-m-d H:i:s', $nowTs);
      $expiresAt = (string)($row['expires_at'] ?? '');
      if ($expiresAt !== '' && $expiresAt <= $nowStr) {
        $upd = $conn->prepare("UPDATE {$table} SET status = 'expired' WHERE sid = ? AND status = 'active'");
        $upd->execute([$sid]);
        self::$requestVerifiedSids[$sid] = false;
        return false;
      }

      // Actualización pasiva espaciada (máximo cada 5 min) para no saturar escrituras en disco
      $lastActivity = (string)($row['last_activity_at'] ?? '');
      $lastTs = $lastActivity !== '' ? strtotime($lastActivity) : false;
      if ($lastTs === false || ($nowTs - $lastTs) >= 300) {
        $updAct = $conn->prepare("UPDATE {$table} SET last_activity_at = ? WHERE sid = ? AND status = 'active'");
        $updAct->execute([$nowStr, $sid]);
      }

      self::$requestVerifiedSids[$sid] = true;
      return true;
    } catch (\Throwable $e) {
      error_log('[SessionRegistry::isSessionActive] Error verificando sesión: ' . $e->getMessage());
      self::$requestVerifiedSids[$sid] = false;
      return false;
    }
  }

  /**
   * Marca una sesión activa como cerrada voluntariamente (`logged_out`).
   * Nunca sobrescribe una sesión previamente revocada (`revoked`).
   */
  public static function markLoggedOut(string $sid, ?\PDO $pdo = null): bool
  {
    if (!self::isValidSid($sid)) {
      return false;
    }

    unset(self::$requestVerifiedSids[$sid]);

    $conn = $pdo ?? self::resolvePdo();
    if ($conn === null || !self::ensureTable($conn)) {
      return false;
    }

    $table = self::TABLE_NAME;
    $nowStr = date('Y-m-d H:i:s');
    try {
      $stmt = $conn->prepare("UPDATE {$table} SET status = 'logged_out', logged_out_at = ? WHERE sid = ? AND status = 'active'");
      return $stmt->execute([$nowStr, $sid]);
    } catch (\Throwable $e) {
      error_log('[SessionRegistry::markLoggedOut] Error marcando cierre de sesión: ' . $e->getMessage());
      return false;
    }
  }

  /**
   * Revoca una sesión específica por `sid` y elimina su archivo de sesión PHP en disco si existe.
   *
   * @return array<string, mixed>
   */
  public static function revokeBySid(
    string $sid,
    string $reason = 'Deslogueo forzado desde Frame Studio',
    ?\PDO $pdo = null
  ): array {
    if (!self::isValidSid($sid)) {
      return ['success' => false, 'message' => 'Identificador de token/sesión (sid) inválido.'];
    }

    $conn = $pdo ?? self::resolvePdo();
    if ($conn === null || !self::ensureTable($conn)) {
      return ['success' => false, 'message' => 'Base de datos no disponible para gestionar sesiones.'];
    }

    $table = self::TABLE_NAME;
    $nowStr = date('Y-m-d H:i:s');
    $cleanReason = mb_substr(trim($reason) !== '' ? trim($reason) : 'Deslogueo forzado desde Frame Studio', 0, 255, 'UTF-8');

    try {
      $sel = $conn->prepare("SELECT php_session_id, status FROM {$table} WHERE sid = ? LIMIT 1");
      $sel->execute([$sid]);
      $row = $sel->fetch(\PDO::FETCH_ASSOC);
      if (!is_array($row)) {
        return ['success' => false, 'message' => 'Sesión no encontrada.'];
      }

      $upd = $conn->prepare(
        "UPDATE {$table}
         SET status = 'revoked',
             revoked_at = ?,
             logged_out_at = COALESCE(logged_out_at, ?),
             revoked_reason = ?
         WHERE sid = ? AND status = 'active'"
      );
      $upd->execute([$nowStr, $nowStr, $cleanReason, $sid]);
      $affected = $upd->rowCount();

      unset(self::$requestVerifiedSids[$sid]);

      $removedFiles = self::removePhpSessionFiles([(string)($row['php_session_id'] ?? '')]);

      return [
        'success'               => true,
        'affected'              => $affected,
        'previous_status'       => (string)($row['status'] ?? ''),
        'session_files_removed' => $removedFiles,
      ];
    } catch (\Throwable $e) {
      error_log('[SessionRegistry::revokeBySid] ' . $e->getMessage());
      return ['success' => false, 'message' => 'Error interno al revocar la sesión.'];
    }
  }

  /**
   * Revoca todas las sesiones activas de un usuario y limpia sus archivos de sesión PHP.
   *
   * @return array<string, mixed>
   */
  public static function revokeAllByUser(
    string $userId,
    string $reason = 'Deslogueo global forzado desde Frame Studio',
    ?\PDO $pdo = null
  ): array {
    $cleanUserId = trim($userId);
    if ($cleanUserId === '') {
      return ['success' => false, 'message' => 'ID de usuario requerido.'];
    }

    $conn = $pdo ?? self::resolvePdo();
    if ($conn === null || !self::ensureTable($conn)) {
      return ['success' => false, 'message' => 'Base de datos no disponible para gestionar sesiones.'];
    }

    $table = self::TABLE_NAME;
    $nowStr = date('Y-m-d H:i:s');
    $cleanReason = mb_substr(trim($reason) !== '' ? trim($reason) : 'Deslogueo global forzado desde Frame Studio', 0, 255, 'UTF-8');

    try {
      $sel = $conn->prepare("SELECT sid, php_session_id FROM {$table} WHERE user_id = ? AND status = 'active'");
      $sel->execute([$cleanUserId]);
      $rows = $sel->fetchAll(\PDO::FETCH_ASSOC) ?: [];

      $upd = $conn->prepare(
        "UPDATE {$table}
         SET status = 'revoked',
             revoked_at = ?,
             logged_out_at = COALESCE(logged_out_at, ?),
             revoked_reason = ?
         WHERE user_id = ? AND status = 'active'"
      );
      $upd->execute([$nowStr, $nowStr, $cleanReason, $cleanUserId]);
      $affected = $upd->rowCount();

      $phpSessIds = [];
      foreach ($rows as $r) {
        $s = (string)($r['sid'] ?? '');
        if ($s !== '') {
          unset(self::$requestVerifiedSids[$s]);
        }
        if (!empty($r['php_session_id'])) {
          $phpSessIds[] = (string)$r['php_session_id'];
        }
      }

      $removedFiles = self::removePhpSessionFiles($phpSessIds);

      return [
        'success'               => true,
        'affected'              => $affected,
        'session_files_removed' => $removedFiles,
      ];
    } catch (\Throwable $e) {
      error_log('[SessionRegistry::revokeAllByUser] ' . $e->getMessage());
      return ['success' => false, 'message' => 'Error interno al revocar sesiones del usuario.'];
    }
  }

  /**
   * Elimina el registro del token de la base de datos y su archivo `sess_*`, forzando el deslogueo estricto.
   *
   * @return array<string, mixed>
   */
  public static function deleteBySid(string $sid, ?\PDO $pdo = null): array
  {
    if (!self::isValidSid($sid)) {
      return ['success' => false, 'message' => 'Identificador de token/sesión (sid) inválido.'];
    }

    $conn = $pdo ?? self::resolvePdo();
    if ($conn === null || !self::ensureTable($conn)) {
      return ['success' => false, 'message' => 'Base de datos no disponible para eliminar el token.'];
    }

    $table = self::TABLE_NAME;
    try {
      $sel = $conn->prepare("SELECT php_session_id FROM {$table} WHERE sid = ? LIMIT 1");
      $sel->execute([$sid]);
      $row = $sel->fetch(\PDO::FETCH_ASSOC);
      if (!is_array($row)) {
        return ['success' => false, 'message' => 'Token/sesión no encontrado.'];
      }

      $del = $conn->prepare("DELETE FROM {$table} WHERE sid = ?");
      $del->execute([$sid]);
      $affected = $del->rowCount();

      unset(self::$requestVerifiedSids[$sid]);
      $removedFiles = self::removePhpSessionFiles([(string)($row['php_session_id'] ?? '')]);

      return [
        'success'               => true,
        'affected'              => $affected,
        'session_files_removed' => $removedFiles,
      ];
    } catch (\Throwable $e) {
      error_log('[SessionRegistry::deleteBySid] ' . $e->getMessage());
      return ['success' => false, 'message' => 'Error interno al eliminar el token.'];
    }
  }

  /**
   * Busca usuarios con registros de sesión agrupados de forma compatible con SQLite, MySQL (ONLY_FULL_GROUP_BY) y PostgreSQL.
   *
   * @return array<string, mixed>
   */
  public static function searchUsers(
    string $query = '',
    string $statusFilter = 'all',
    int $limit = 50,
    ?\PDO $pdo = null
  ): array {
    $conn = $pdo ?? self::resolvePdo();
    if ($conn === null || !self::ensureTable($conn)) {
      return [
        'success'      => false,
        'table_exists' => false,
        'users'        => [],
        'message'      => 'No hay conexión de base de datos configurada para consultar sesiones.',
      ];
    }

    $table = self::TABLE_NAME;
    $driver = strtolower((string)$conn->getAttribute(\PDO::ATTR_DRIVER_NAME));
    $nowStr = date('Y-m-d H:i:s');
    $safeLimit = max(1, min(200, $limit));
    $cleanQuery = mb_strtolower(trim($query), 'UTF-8');
    $cleanStatus = strtolower(trim($statusFilter));
    if (!in_array($cleanStatus, ['all', 'active', 'revoked', 'logged_out', 'expired'], true)) {
      $cleanStatus = 'all';
    }

    try {
      $expStmt = $conn->prepare("UPDATE {$table} SET status = 'expired' WHERE status = 'active' AND expires_at <= ?");
      $expStmt->execute([$nowStr]);

      $whereParts = [];
      $params = [];

      if ($cleanQuery !== '') {
        $like = '%' . $cleanQuery . '%';
        $whereParts[] = "(LOWER(user_id) LIKE ? OR LOWER(COALESCE(username, '')) LIKE ? OR LOWER(COALESCE(user_email, '')) LIKE ? OR LOWER(COALESCE(ip_address, '')) LIKE ?)";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
      }

      $whereSql = !empty($whereParts) ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

      $havingSql = '';
      if ($cleanStatus === 'active') {
        $havingSql = "HAVING SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) > 0";
      } elseif ($cleanStatus === 'revoked') {
        $havingSql = "HAVING SUM(CASE WHEN status = 'revoked' THEN 1 ELSE 0 END) > 0";
      } elseif ($cleanStatus === 'logged_out') {
        $havingSql = "HAVING SUM(CASE WHEN status = 'logged_out' THEN 1 ELSE 0 END) > 0";
      } elseif ($cleanStatus === 'expired') {
        $havingSql = "HAVING SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) > 0";
      }

      $sql = "SELECT
        user_id,
        MAX(username) AS username,
        MAX(user_email) AS user_email,
        MAX(user_role) AS user_role,
        MAX(ip_address) AS last_ip,
        COUNT(*) AS total_sessions,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_sessions,
        SUM(CASE WHEN status = 'revoked' THEN 1 ELSE 0 END) AS revoked_sessions,
        MAX(logged_in_at) AS last_login_at,
        MAX(last_activity_at) AS last_activity_at,
        MAX(logged_out_at) AS last_logout_at
      FROM {$table}
      {$whereSql}
      GROUP BY user_id
      {$havingSql}
      ORDER BY MAX(logged_in_at) DESC
      LIMIT {$safeLimit}";

      $stmt = $conn->prepare($sql);
      $stmt->execute($params);
      $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

      $users = [];
      foreach ($rows as $r) {
        $users[] = [
          'user_id'          => (string)($r['user_id'] ?? ''),
          'username'         => $r['username'] !== null ? (string)$r['username'] : null,
          'user_email'       => $r['user_email'] !== null ? (string)$r['user_email'] : null,
          'user_role'        => $r['user_role'] !== null ? (string)$r['user_role'] : null,
          'last_ip'          => $r['last_ip'] !== null ? (string)$r['last_ip'] : null,
          'total_sessions'   => (int)($r['total_sessions'] ?? 0),
          'active_sessions'  => (int)($r['active_sessions'] ?? 0),
          'revoked_sessions' => (int)($r['revoked_sessions'] ?? 0),
          'last_login_at'    => $r['last_login_at'] !== null ? (string)$r['last_login_at'] : null,
          'last_activity_at' => $r['last_activity_at'] !== null ? (string)$r['last_activity_at'] : null,
          'last_logout_at'   => $r['last_logout_at'] !== null ? (string)$r['last_logout_at'] : null,
        ];
      }

      return [
        'success'      => true,
        'table_exists' => true,
        'driver'       => $driver,
        'users'        => $users,
      ];
    } catch (\Throwable $e) {
      error_log('[SessionRegistry::searchUsers] ' . $e->getMessage());
      return [
        'success'      => false,
        'table_exists' => true,
        'driver'       => $driver,
        'users'        => [],
        'message'      => 'Error interno al consultar usuarios.',
      ];
    }
  }

  /**
   * Obtiene la ficha completa de sesiones activas e historial de conexiones/desconexiones de un usuario.
   *
   * @return array<string, mixed>
   */
  public static function getUserSessions(string $userId, int $limit = 100, ?\PDO $pdo = null): array
  {
    $cleanUserId = trim($userId);
    if ($cleanUserId === '') {
      return ['success' => false, 'message' => 'ID de usuario requerido.'];
    }

    $conn = $pdo ?? self::resolvePdo();
    if ($conn === null || !self::ensureTable($conn)) {
      return ['success' => false, 'message' => 'Base de datos no disponible para consultar sesiones.'];
    }

    $table = self::TABLE_NAME;
    $driver = strtolower((string)$conn->getAttribute(\PDO::ATTR_DRIVER_NAME));
    $nowStr = date('Y-m-d H:i:s');
    $safeLimit = max(1, min(300, $limit));

    try {
      $expStmt = $conn->prepare("UPDATE {$table} SET status = 'expired' WHERE user_id = ? AND status = 'active' AND expires_at <= ?");
      $expStmt->execute([$cleanUserId, $nowStr]);

      $stmt = $conn->prepare(
        "SELECT sid, user_id, username, user_email, user_role, php_session_id,
                ip_address, user_agent, status, logged_in_at, last_activity_at,
                expires_at, logged_out_at, revoked_at, revoked_reason
         FROM {$table}
         WHERE user_id = ?
         ORDER BY logged_in_at DESC
         LIMIT {$safeLimit}"
      );
      $stmt->execute([$cleanUserId]);
      $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

      $sessions = [];
      $activeCount = 0;
      $username = null;
      $userEmail = null;
      $userRole = null;
      $lastLoginAt = null;
      $lastLogoutAt = null;

      foreach ($rows as $r) {
        $status = (string)($r['status'] ?? '');
        $isActive = ($status === 'active');
        if ($isActive) {
          $activeCount++;
        }
        if ($username === null && !empty($r['username'])) {
          $username = (string)$r['username'];
        }
        if ($userEmail === null && !empty($r['user_email'])) {
          $userEmail = (string)$r['user_email'];
        }
        if ($userRole === null && !empty($r['user_role'])) {
          $userRole = (string)$r['user_role'];
        }
        if ($lastLoginAt === null && !empty($r['logged_in_at'])) {
          $lastLoginAt = (string)$r['logged_in_at'];
        }
        if (!empty($r['logged_out_at']) && ($lastLogoutAt === null || (string)$r['logged_out_at'] > $lastLogoutAt)) {
          $lastLogoutAt = (string)$r['logged_out_at'];
        }

        $sid = (string)($r['sid'] ?? '');
        $sessions[] = [
          'sid'                 => $sid,
          'sid_preview'         => $sid !== '' ? substr($sid, 0, 12) . '…' : '',
          'user_id'             => (string)($r['user_id'] ?? ''),
          'username'            => $r['username'] !== null ? (string)$r['username'] : null,
          'user_email'          => $r['user_email'] !== null ? (string)$r['user_email'] : null,
          'user_role'           => $r['user_role'] !== null ? (string)$r['user_role'] : null,
          'ip_address'          => $r['ip_address'] !== null ? (string)$r['ip_address'] : null,
          'user_agent'          => $r['user_agent'] !== null ? (string)$r['user_agent'] : null,
          'status'              => $status,
          'is_currently_active' => $isActive,
          'logged_in_at'        => (string)($r['logged_in_at'] ?? ''),
          'last_activity_at'    => (string)($r['last_activity_at'] ?? ''),
          'expires_at'          => (string)($r['expires_at'] ?? ''),
          'logged_out_at'       => $r['logged_out_at'] !== null ? (string)$r['logged_out_at'] : null,
          'revoked_at'          => $r['revoked_at'] !== null ? (string)$r['revoked_at'] : null,
          'revoked_reason'      => $r['revoked_reason'] !== null ? (string)$r['revoked_reason'] : null,
        ];
      }

      return [
        'success' => true,
        'driver'  => $driver,
        'user'    => [
          'user_id'        => $cleanUserId,
          'username'       => $username,
          'user_email'     => $userEmail,
          'user_role'      => $userRole,
          'active_count'   => $activeCount,
          'total_count'    => count($sessions),
          'last_login_at'  => $lastLoginAt,
          'last_logout_at' => $lastLogoutAt,
        ],
        'sessions' => $sessions,
      ];
    } catch (\Throwable $e) {
      error_log('[SessionRegistry::getUserSessions] ' . $e->getMessage());
      return ['success' => false, 'message' => 'Error interno al obtener sesiones del usuario.'];
    }
  }

  /**
   * Elimina archivos físicos `sess_<id>` de PHP en disco si pertenecen al savePath configurado.
   *
   * @param array<int, string> $phpSessionIds
   */
  public static function removePhpSessionFiles(array $phpSessionIds): int
  {
    $cleanIds = [];
    foreach ($phpSessionIds as $id) {
      $trimmed = trim((string)$id);
      if ($trimmed !== '' && preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $trimmed) === 1) {
        $cleanIds[$trimmed] = true;
      }
    }

    if (empty($cleanIds)) {
      return 0;
    }

    $candidateDirs = [];
    if (class_exists(SafeSessionHandler::class)) {
      try {
        $handler = new SafeSessionHandler();
        $candidateDirs[] = $handler->getSavePath();
      } catch (\Throwable $e) {
        // Ignorar
      }
    }

    $iniPath = (string)ini_get('session.save_path');
    if ($iniPath !== '') {
      if (str_contains($iniPath, ';')) {
        $parts = explode(';', $iniPath);
        $iniPath = (string)end($parts);
      }
      $candidateDirs[] = rtrim(str_replace('\\', '/', trim($iniPath)), '/');
    }

    $root = defined('ROOT_PATH') ? (string)ROOT_PATH : getcwd();
    $hash = substr(hash('sha256', $root), 0, 12);
    $candidateDirs[] = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/') . '/frame_sessions_' . $hash;

    $dirs = array_values(array_unique(array_filter($candidateDirs, static fn(string $d): bool => $d !== '' && is_dir($d))));
    $removed = 0;

    foreach (array_keys($cleanIds) as $sessId) {
      foreach ($dirs as $dir) {
        $file = $dir . '/sess_' . $sessId;
        if (is_file($file) && !is_link($file) && @unlink($file)) {
          $removed++;
        }
      }
    }

    return $removed;
  }
}
