<?php

namespace Core;

use PDO;
use PDOException;
use \Core\ErrorHandler;

/**
 * Clase de conexión a base de datos con patrón Singleton.
 * 
 * Cuando DB_POOLING está activo, reutiliza la misma conexión PDO
 * para todas las instancias, mejorando el rendimiento.
 */
class Conexion
{
  /**
   * Instancia PDO compartida (Singleton por request).
   */
  private static ?PDO $sharedPdo = null;

  /**
   * Estado de la conexión compartida.
   */
  private static array $sharedState = [];

  /**
   * Último error registrado al conectar.
   */
  private static ?string $lastError = null;

  /**
   * DSNs SQLite persistentes cuya configuración PRAGMA ya fue aplicada en este proceso.
   *
   * @var array<string, bool>
   */
  private static array $initializedSqliteDsns = [];

  private string $host;
  private string $db;
  private string $user;
  private string $password;
  private string $charset;
  private ?PDO $pdo = null;
  private ?string $error = null;
  private array $state = [];

  /**
   * Inicializa la conexión a la base de datos reutilizando el Singleton cuando aplica.
   *
   * @param string|null $host Host de la base de datos.
   * @param string|null $db Nombre de la base de datos o ruta SQLite.
   * @param string|null $user Usuario de conexión.
   * @param string|null $password Contraseña de conexión.
   * @param string|null $charset Conjunto de caracteres.
   */
  public function __construct(
    ?string $host = null,
    ?string $db = null,
    ?string $user = null,
    ?string $password = null,
    ?string $charset = null
  ) {
    $this->host = $host ?? (defined('NAMESERVER') ? (string)NAMESERVER : '127.0.0.1');
    $this->db = $db ?? (defined('BD') ? (string)BD : '');
    $this->user = $user ?? (defined('USER') ? (string)USER : 'root');
    $this->password = $password ?? (defined('PASS') ? (string)PASS : '');
    $this->charset = $charset ?? (defined('CHARSET') ? (string)CHARSET : 'utf8mb4');

    // Reutilizar conexión compartida si es la conexión por defecto y ya existe
    if ($this->isDefaultConnection() && self::$sharedPdo !== null) {
      $this->pdo = self::$sharedPdo;
      $this->state = self::$sharedState;
      return;
    }

    // Conectar a la base de datos
    $this->connect();

    // Si es la conexión por defecto y la conexión fue exitosa, almacenarla como compartida
    if ($this->isDefaultConnection() && ($this->state[0] ?? false) === true) {
      self::$sharedPdo = $this->pdo;
      self::$sharedState = $this->state;
    }
  }

  /**
   * Determina si los parámetros corresponden a la conexión principal por defecto.
   */
  private function isDefaultConnection(): bool
  {
    $defaultHost = defined('NAMESERVER') ? (string)NAMESERVER : '127.0.0.1';
    $defaultDb = defined('BD') ? (string)BD : '';
    $defaultUser = defined('USER') ? (string)USER : 'root';

    return $this->host === $defaultHost && $this->db === $defaultDb && $this->user === $defaultUser;
  }

  /**
   * Normaliza parámetros de conexión combinando overrides con constantes y variables de entorno.
   *
   * @param array<string, mixed>|null $overrideConfig Configuración opcional que sobrescribe el entorno.
   * @return array<string, mixed>
   */
  private static function buildConnectionParams(?array $overrideConfig = null): array
  {
    $cfg = $overrideConfig ?? [];
    $hasSqliteOverride = isset($cfg['sqlite_path']) && trim((string)$cfg['sqlite_path']) !== '';

    $rawDriver = $cfg['driver']
      ?? ($hasSqliteOverride ? 'sqlite' : (defined('DB_DRIVER') ? DB_DRIVER : ($_ENV['DB_CONNECTION'] ?? $_SERVER['DB_CONNECTION'] ?? '')));
    $driver = strtolower(trim((string)$rawDriver));
    if ($driver === '' || $driver === 'mysqli') {
      $driver = 'mysql';
    } elseif ($driver === 'postgres' || $driver === 'postgresql') {
      $driver = 'pgsql';
    }

    $database = $driver === 'sqlite' && $hasSqliteOverride
      ? trim((string)$cfg['sqlite_path'])
      : trim((string)($cfg['database'] ?? $cfg['db'] ?? (defined('BD') ? BD : ($_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? ''))));

    $host = trim((string)($cfg['host'] ?? (defined('NAMESERVER') ? NAMESERVER : ($_ENV['DB_HOST'] ?? $_SERVER['DB_HOST'] ?? '127.0.0.1'))));
    $port = trim((string)($cfg['port'] ?? (defined('DB_PORT') ? DB_PORT : ($_ENV['DB_PORT'] ?? $_SERVER['DB_PORT'] ?? ''))));
    $user = (string)($cfg['user'] ?? $cfg['username'] ?? (defined('USER') ? USER : ($_ENV['DB_USERNAME'] ?? $_SERVER['DB_USERNAME'] ?? 'root')));
    $password = (string)($cfg['password'] ?? $cfg['pass'] ?? (defined('PASS') ? PASS : ($_ENV['DB_PASSWORD'] ?? $_SERVER['DB_PASSWORD'] ?? '')));
    $charset = trim((string)($cfg['charset'] ?? (defined('CHARSET') ? CHARSET : ($_ENV['DB_CHARSET'] ?? $_SERVER['DB_CHARSET'] ?? 'utf8mb4'))));
    $persistent = array_key_exists('persistent', $cfg)
      ? (bool)$cfg['persistent']
      : (defined('DB_POOLING') && DB_POOLING);
    $timeout = isset($cfg['timeout']) ? max(1, (int)$cfg['timeout']) : 3;
    $rootPath = (string)($cfg['root_path'] ?? (defined('ROOT_PATH') ? ROOT_PATH : getcwd()));

    return [
      'driver'     => $driver,
      'database'   => $database,
      'host'       => $host,
      'port'       => $port,
      'user'       => $user,
      'password'   => $password,
      'charset'    => $charset !== '' ? $charset : 'utf8mb4',
      'persistent' => $persistent,
      'timeout'    => $timeout,
      'root_path'  => $rootPath,
    ];
  }

  /**
   * Resuelve una ruta SQLite relativa contra root_path y crea su directorio padre si no existe.
   */
  private static function resolveSqlitePath(string $sqlitePath, string $rootPath): string
  {
    if ($sqlitePath === ':memory:' || $sqlitePath === '') {
      return $sqlitePath;
    }

    $normalized = str_replace('\\', '/', $sqlitePath);
    if (!str_starts_with($normalized, '/') && !preg_match('/^[a-zA-Z]:\//', $normalized)) {
      $normalized = rtrim(str_replace('\\', '/', $rootPath), '/') . '/' . ltrim($normalized, '/');
    }

    $dir = dirname($normalized);
    if ($dir !== '' && $dir !== '.' && !is_dir($dir)) {
      @mkdir($dir, 0775, true);
    }

    return $normalized;
  }

  /**
   * Aplica PRAGMAs de rendimiento en SQLite evitando re-ejecutar WAL en conexiones ya inicializadas.
   */
  private static function configureSqlitePragmas(PDO $pdo, string $sqlitePath, string $dsn, bool $isPersistent): void
  {
    if ($isPersistent && isset(self::$initializedSqliteDsns[$dsn])) {
      return;
    }

    if ($sqlitePath !== ':memory:') {
      $currentMode = strtolower((string)$pdo->query("PRAGMA journal_mode;")->fetchColumn());
      if ($currentMode !== 'wal') {
        $pdo->exec("PRAGMA journal_mode = WAL;");
      }
    }

    $pdo->exec("PRAGMA synchronous = NORMAL;");
    $pdo->exec("PRAGMA busy_timeout = 5000;");
    $pdo->exec("PRAGMA cache_size = -64000;");
    $pdo->exec("PRAGMA mmap_size = 268435456;");
    $pdo->exec("PRAGMA temp_store = MEMORY;");

    if ($isPersistent) {
      self::$initializedSqliteDsns[$dsn] = true;
    }
  }

  /**
   * Abre una instancia PDO configurada para SQLite, PostgreSQL o MySQL.
   *
   * @param array<string, mixed> $params Parámetros normalizados de conexión.
   * @return PDO
   */
  private static function openPdo(array $params): PDO
  {
    $driver = (string)$params['driver'];
    $port = (string)$params['port'];
    $portStr = $port !== '' ? ";port={$port}" : '';
    $isPersistent = (bool)$params['persistent'];
    $timeout = (int)($params['timeout'] ?? 3);

    $options = [
      PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_PERSISTENT         => $isPersistent,
      PDO::ATTR_TIMEOUT            => $timeout,
    ];

    if ($driver === 'sqlite') {
      $sqlitePath = self::resolveSqlitePath((string)$params['database'], (string)$params['root_path']);
      $dsn = "sqlite:{$sqlitePath}";
      $pdo = new PDO($dsn, null, null, $options);
      self::configureSqlitePragmas($pdo, $sqlitePath, $dsn, $isPersistent);
      return $pdo;
    }

    if ($driver === 'pgsql') {
      $dsn = "pgsql:host={$params['host']}{$portStr};dbname={$params['database']};options='--client_encoding={$params['charset']}'";
      return new PDO($dsn, (string)$params['user'], (string)$params['password'], $options);
    }

    $options[PDO::ATTR_EMULATE_PREPARES] = false;
    $dsn = "mysql:host={$params['host']}{$portStr};dbname={$params['database']};charset={$params['charset']}";
    return new PDO($dsn, (string)$params['user'], (string)$params['password'], $options);
  }

  /**
   * Intenta obtener una conexión PDO de forma segura (fail-soft) sin invocar ErrorHandler ni exit.
   *
   * @param array<string, mixed>|null $overrideConfig Configuración opcional (ej. driver, sqlite_path, database, host, port, user, password, charset).
   * @return PDO|null Instancia PDO lista para usar o null si no hay configuración o falla la conexión.
   */
  public static function tryGetPdo(?array $overrideConfig = null): ?PDO
  {
    $params = self::buildConnectionParams($overrideConfig);
    if ($params['database'] === '') {
      return null;
    }

    try {
      $pdo = self::openPdo($params);
      self::$lastError = null;
      return $pdo;
    } catch (\Throwable $e) {
      self::$lastError = $e->getMessage();
      error_log('[Core\Conexion::tryGetPdo] Error de conexión: ' . $e->getMessage());
      return null;
    }
  }

  /**
   * Establece la conexión PDO de la instancia actual.
   *
   * @return array{0: bool, 1: string}
   */
  private function connect(): array
  {
    $params = self::buildConnectionParams([
      'host'     => $this->host,
      'database' => $this->db,
      'user'     => $this->user,
      'password' => $this->password,
      'charset'  => $this->charset,
    ]);

    try {
      $this->pdo = self::openPdo($params);
      $this->state = [true, "Conexión exitosa"];
      self::$lastError = null;
      return $this->state;
    } catch (PDOException $e) {
      $this->error = $e->getMessage();
      self::$lastError = $e->getMessage();
      $this->state = [false, $this->getSecureErrorMessage($e)];

      // Manejar errores específicos
      $this->handleConnectionError($e);

      return $this->state;
    }
  }

  /**
   * Obtiene un mensaje de error seguro según el entorno.
   */
  private function getSecureErrorMessage(PDOException $e): string
  {
    if (!ErrorHandler::isDev()) {
      return 'Error de conexión a la base de datos';
    }

    // En desarrollo, mostrar el mensaje completo
    return $e->getMessage();
  }

  /**
   * Maneja errores de conexión específicos.
   */
  private function handleConnectionError(PDOException $e): void
  {
    // Solo mostrar errores detallados en desarrollo explícito (fail-closed)
    $showDetails = ErrorHandler::isDev();

    if ($e->getCode() == 1049) {
      $message = $showDetails
        ? 'Este error indica que no existe la base de datos. Verifique que exista la base de datos si no es asi, diríjase a su panel y cree una antes de instalar las tablas a la base de datos'
        : 'Error de configuración de base de datos';
      ErrorHandler::handle_code(409, '1049', $message);
    }

    if ($e->getCode() == 1045) {
      $message = $showDetails
        ? 'Las credenciales de acceso a la base de dato son incorrectas. Por favor revise su configuración y vuelva a intentarlo'
        : 'Error de autenticación de base de datos';
      ErrorHandler::handle_code(401, '1045', $message);
    }
  }

  /**
   * Devuelve el estado de la conexión actual.
   *
   * @return array<int, mixed>
   */
  public function pdo_state(): array
  {
    return $this->state;
  }

  /**
   * Devuelve la instancia PDO de esta conexión.
   */
  public function pdo_conexion(): ?PDO
  {
    return $this->pdo;
  }

  /**
   * Obtiene el último error de conexión registrado.
   */
  public static function getLastError(): ?string
  {
    return self::$lastError;
  }

  /**
   * Reinicia la conexión Singleton (útil para tests).
   */
  public static function resetConnection(): void
  {
    self::$sharedPdo = null;
    self::$sharedState = [];
    self::$lastError = null;
    self::$initializedSqliteDsns = [];
  }

  /**
   * Establece manualmente una instancia PDO (útil para inyección o tests).
   */
  public static function setConnection(?PDO $pdo): void
  {
    self::$sharedPdo = $pdo;
    self::$sharedState = $pdo !== null ? [true, 'Conexión inyectada'] : [];
    self::$lastError = null;
  }

  /**
   * Obtiene la instancia PDO compartida directamente.
   * Si aún no existe, inicializa la conexión por defecto.
   */
  public static function getInstance(): ?PDO
  {
    if (self::$sharedPdo === null) {
      $conexion = new self();
      if ($conexion->pdo !== null) {
        self::$sharedPdo = $conexion->pdo;
        self::$sharedState = $conexion->state;
      }
    }
    return self::$sharedPdo;
  }

  /**
   * Alias de conveniencia para getInstance() (Composición).
   */
  public static function getPdo(): ?PDO
  {
    return self::getInstance();
  }
}
