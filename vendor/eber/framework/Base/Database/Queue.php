<?php

namespace Base\Database;

use Core\Conexion;
use Core\Container;
use PDO;

/**
 * Sistema ligero de colas de trabajos sobre base de datos (SQLite, MySQL, PostgreSQL).
 *
 * Administra las tablas `_jobs` y `_failed_jobs` usando `Core\Conexion::tryGetPdo()`
 * o una instancia `PDO` inyectada, permitiendo encolar (`push`), reservar (`pop`),
 * procesar trabajadores (`work`), consultar fallidos (`failed`) y reintentar (`retryFailed`).
 */
class Queue
{
  private ?PDO $pdo;
  private string $driver = 'sqlite';
  private bool $tablesEnsured = false;

  /**
   * Inicializa la cola con una conexión PDO opcional o autodetectada vía `Core\Conexion::tryGetPdo()`.
   *
   * @param PDO|null    $pdo    Instancia PDO explícita (útil para `:memory:` o pruebas aisladas).
   * @param string|null $driver Controlador SQL explícito (`sqlite`, `mysql`, `pgsql`).
   */
  public function __construct(?PDO $pdo = null, ?string $driver = null)
  {
    $this->pdo = $pdo;
    if ($driver !== null && trim($driver) !== '') {
      $this->driver = $this->normalizeDriver($driver);
    } elseif ($this->pdo !== null) {
      $this->driver = $this->normalizeDriver((string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    }
  }

  /**
   * Devuelve el controlador SQL activo (`sqlite`, `mysql` o `pgsql`).
   *
   * @return string
   */
  public function getDriver(): string
  {
    $this->resolvePdo();
    return $this->driver;
  }

  /**
   * Garantiza la existencia de las tablas `_jobs` y `_failed_jobs` en el motor activo.
   *
   * @return void
   */
  public function ensureTables(): void
  {
    if ($this->tablesEnsured) {
      return;
    }

    $pdo = $this->resolvePdo();

    if ($this->driver === 'sqlite') {
      $pdo->exec(
        "CREATE TABLE IF NOT EXISTS _jobs (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          queue VARCHAR(100) NOT NULL DEFAULT 'default',
          handler VARCHAR(255) NOT NULL,
          payload TEXT NOT NULL,
          attempts INTEGER NOT NULL DEFAULT 0,
          max_attempts INTEGER NOT NULL DEFAULT 3,
          available_at INTEGER NOT NULL,
          reserved_at INTEGER NULL,
          created_at INTEGER NOT NULL
        )"
      );
      $pdo->exec("CREATE INDEX IF NOT EXISTS idx_jobs_queue_avail ON _jobs (queue, available_at, reserved_at)");
      $pdo->exec(
        "CREATE TABLE IF NOT EXISTS _failed_jobs (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          queue VARCHAR(100) NOT NULL DEFAULT 'default',
          handler VARCHAR(255) NOT NULL,
          payload TEXT NOT NULL,
          exception TEXT NOT NULL,
          failed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )"
      );
      $this->tablesEnsured = true;
      return;
    }

    if ($this->driver === 'pgsql') {
      $pdo->exec(
        'CREATE TABLE IF NOT EXISTS "_jobs" (
          id SERIAL PRIMARY KEY,
          queue VARCHAR(100) NOT NULL DEFAULT \'default\',
          handler VARCHAR(255) NOT NULL,
          payload TEXT NOT NULL,
          attempts INTEGER NOT NULL DEFAULT 0,
          max_attempts INTEGER NOT NULL DEFAULT 3,
          available_at BIGINT NOT NULL,
          reserved_at BIGINT NULL,
          created_at BIGINT NOT NULL
        )'
      );
      $pdo->exec('CREATE INDEX IF NOT EXISTS idx_jobs_queue_avail ON "_jobs" (queue, available_at, reserved_at)');
      $pdo->exec(
        'CREATE TABLE IF NOT EXISTS "_failed_jobs" (
          id SERIAL PRIMARY KEY,
          queue VARCHAR(100) NOT NULL DEFAULT \'default\',
          handler VARCHAR(255) NOT NULL,
          payload TEXT NOT NULL,
          exception TEXT NOT NULL,
          failed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
      );
      $this->tablesEnsured = true;
      return;
    }

    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS `_jobs` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `queue` VARCHAR(100) NOT NULL DEFAULT 'default',
        `handler` VARCHAR(255) NOT NULL,
        `payload` LONGTEXT NOT NULL,
        `attempts` INT NOT NULL DEFAULT 0,
        `max_attempts` INT NOT NULL DEFAULT 3,
        `available_at` BIGINT NOT NULL,
        `reserved_at` BIGINT NULL,
        `created_at` BIGINT NOT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_jobs_queue_avail` (`queue`, `available_at`, `reserved_at`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS `_failed_jobs` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `queue` VARCHAR(100) NOT NULL DEFAULT 'default',
        `handler` VARCHAR(255) NOT NULL,
        `payload` LONGTEXT NOT NULL,
        `exception` LONGTEXT NOT NULL,
        `failed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $this->tablesEnsured = true;
  }

  /**
   * Encola un nuevo trabajo serializando su payload en JSON.
   *
   * @param string|array{0: class-string, 1: string} $job Clase job (`App\Jobs\MailJob`), `Clase@metodo` o `[Clase::class, 'metodo']`.
   * @param array<string, mixed> $payload Datos del trabajo.
   * @param string $queue Nombre de la cola (por defecto `'default'`).
   * @param int $delaySeconds Retraso inicial en segundos antes de estar disponible.
   * @param int $maxAttempts Intentos máximos antes de mover a `_failed_jobs`.
   * @return int ID del trabajo insertado.
   */
  public function push(
    string|array $job,
    array $payload = [],
    string $queue = 'default',
    int $delaySeconds = 0,
    int $maxAttempts = 3
  ): int {
    $this->ensureTables();
    $pdo = $this->resolvePdo();

    $handler = $this->normalizeHandler($job);
    $queueName = trim($queue) !== '' ? trim($queue) : 'default';
    $now = time();
    $availableAt = $now + max(0, $delaySeconds);
    $encodedPayload = (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $sql = $this->driver === 'pgsql'
      ? 'INSERT INTO "_jobs" (queue, handler, payload, attempts, max_attempts, available_at, reserved_at, created_at) VALUES (:queue, :handler, :payload, 0, :max_attempts, :available_at, NULL, :created_at) RETURNING id'
      : 'INSERT INTO _jobs (queue, handler, payload, attempts, max_attempts, available_at, reserved_at, created_at) VALUES (:queue, :handler, :payload, 0, :max_attempts, :available_at, NULL, :created_at)';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
      ':queue'        => $queueName,
      ':handler'      => $handler,
      ':payload'      => $encodedPayload,
      ':max_attempts' => max(1, $maxAttempts),
      ':available_at' => $availableAt,
      ':created_at'   => $now,
    ]);

    if ($this->driver === 'pgsql') {
      return (int)$stmt->fetchColumn();
    }

    return (int)$pdo->lastInsertId();
  }

  /**
   * Reserva y devuelve el siguiente trabajo disponible en la cola de forma transaccional.
   *
   * @param string $queue Nombre de la cola.
   * @param int $reserveTimeout Segundos tras los cuales una reserva colgada se considera expirada.
   * @return array<string, mixed>|null Datos del trabajo o null si la cola está vacía.
   */
  public function pop(string $queue = 'default', int $reserveTimeout = 60): ?array
  {
    $this->ensureTables();
    $pdo = $this->resolvePdo();
    $queueName = trim($queue) !== '' ? trim($queue) : 'default';
    $now = time();
    $staleThreshold = $now - max(1, $reserveTimeout);

    $startedTx = false;
    if (!$pdo->inTransaction()) {
      $pdo->beginTransaction();
      $startedTx = true;
    }

    try {
      $table = $this->driver === 'pgsql' ? '"_jobs"' : '_jobs';
      $stmt = $pdo->prepare(
        "SELECT id, queue, handler, payload, attempts, max_attempts, available_at, reserved_at, created_at
         FROM {$table}
         WHERE queue = :queue
           AND available_at <= :now
           AND (reserved_at IS NULL OR reserved_at <= :stale)
         ORDER BY id ASC
         LIMIT 1"
      );
      $stmt->execute([
        ':queue' => $queueName,
        ':now'   => $now,
        ':stale' => $staleThreshold,
      ]);

      $row = $stmt->fetch(PDO::FETCH_ASSOC);
      if (!is_array($row)) {
        if ($startedTx) {
          $pdo->commit();
        }
        return null;
      }

      $newAttempts = (int)$row['attempts'] + 1;
      $upd = $pdo->prepare("UPDATE {$table} SET reserved_at = :reserved_at, attempts = :attempts WHERE id = :id");
      $upd->execute([
        ':reserved_at' => $now,
        ':attempts'    => $newAttempts,
        ':id'          => (int)$row['id'],
      ]);

      if ($startedTx) {
        $pdo->commit();
      }

      $decodedPayload = json_decode((string)$row['payload'], true);
      return [
        'id'           => (int)$row['id'],
        'queue'        => (string)$row['queue'],
        'handler'      => (string)$row['handler'],
        'payload'      => is_array($decodedPayload) ? $decodedPayload : [],
        'attempts'     => $newAttempts,
        'max_attempts' => (int)$row['max_attempts'],
        'available_at' => (int)$row['available_at'],
        'reserved_at'  => $now,
        'created_at'   => (int)$row['created_at'],
      ];
    } catch (\Throwable $e) {
      if ($startedTx && $pdo->inTransaction()) {
        $pdo->rollBack();
      }
      throw $e;
    }
  }

  /**
   * Procesa los trabajos disponibles de una cola hasta agotarla o alcanzar `$maxJobs`.
   *
   * @param string        $queue          Nombre de la cola.
   * @param int           $maxJobs        Máximo de trabajos a procesar (0 = sin límite mientras haya trabajos).
   * @param bool          $stopWhenEmpty  Si es true, detiene el bucle cuando la cola queda vacía.
   * @param callable|null $customResolver Ejecutor personalizado opcional `fn(string $handler, array $payload, array $job)`.
   * @param int           $retryDelay     Segundos de espera antes de reintentar un trabajo fallido.
   * @return array{processed: int, succeeded: int, failed: int, jobs: array<int, array<string, mixed>>}
   */
  public function work(
    string $queue = 'default',
    int $maxJobs = 0,
    bool $stopWhenEmpty = true,
    ?callable $customResolver = null,
    int $retryDelay = 0
  ): array {
    $processed = 0;
    $succeeded = 0;
    $failed = 0;
    $results = [];

    while ($maxJobs <= 0 || $processed < $maxJobs) {
      $job = $this->pop($queue);
      if ($job === null) {
        if ($stopWhenEmpty) {
          break;
        }
        usleep(250000);
        continue;
      }

      $processed++;
      try {
        $this->executeJob($job, $customResolver);
        $this->deleteJob((int)$job['id']);
        $succeeded++;
        $results[] = [
          'id'      => $job['id'],
          'handler' => $job['handler'],
          'status'  => 'succeeded',
        ];
      } catch (\Throwable $e) {
        $failed++;
        $this->handleJobFailure($job, $e, $retryDelay);
        $results[] = [
          'id'      => $job['id'],
          'handler' => $job['handler'],
          'status'  => 'failed',
          'error'   => $e->getMessage(),
        ];
      }
    }

    return [
      'processed' => $processed,
      'succeeded' => $succeeded,
      'failed'    => $failed,
      'jobs'      => $results,
    ];
  }

  /**
   * Devuelve los trabajos registrados en `_failed_jobs`.
   *
   * @param string|null $queue Filtrar opcionalmente por nombre de cola.
   * @return array<int, array<string, mixed>>
   */
  public function failed(?string $queue = null): array
  {
    $this->ensureTables();
    $pdo = $this->resolvePdo();
    $table = $this->driver === 'pgsql' ? '"_failed_jobs"' : '_failed_jobs';

    if ($queue !== null && trim($queue) !== '') {
      $stmt = $pdo->prepare("SELECT id, queue, handler, payload, exception, failed_at FROM {$table} WHERE queue = :queue ORDER BY id ASC");
      $stmt->execute([':queue' => trim($queue)]);
    } else {
      $stmt = $pdo->query("SELECT id, queue, handler, payload, exception, failed_at FROM {$table} ORDER BY id ASC");
    }

    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    foreach ($rows as &$row) {
      $decoded = json_decode((string)($row['payload'] ?? ''), true);
      $row['id'] = (int)$row['id'];
      $row['payload'] = is_array($decoded) ? $decoded : [];
    }
    unset($row);

    return $rows;
  }

  /**
   * Reencola uno o todos los trabajos fallidos eliminándolos de `_failed_jobs`.
   *
   * @param int|null $failedJobId ID específico en `_failed_jobs`, o null para reencolar todos.
   * @return int Cantidad de trabajos reencolados.
   */
  public function retryFailed(?int $failedJobId = null): int
  {
    $this->ensureTables();
    $pdo = $this->resolvePdo();
    $failedTable = $this->driver === 'pgsql' ? '"_failed_jobs"' : '_failed_jobs';

    if ($failedJobId !== null) {
      $stmt = $pdo->prepare("SELECT id, queue, handler, payload FROM {$failedTable} WHERE id = :id");
      $stmt->execute([':id' => $failedJobId]);
      $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
      $stmt = $pdo->query("SELECT id, queue, handler, payload FROM {$failedTable} ORDER BY id ASC");
      $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    if (empty($rows)) {
      return 0;
    }

    $retried = 0;
    $delStmt = $pdo->prepare("DELETE FROM {$failedTable} WHERE id = :id");
    foreach ($rows as $row) {
      $payload = json_decode((string)($row['payload'] ?? ''), true);
      $this->push(
        (string)$row['handler'],
        is_array($payload) ? $payload : [],
        (string)($row['queue'] ?? 'default')
      );
      $delStmt->execute([':id' => (int)$row['id']]);
      $retried++;
    }

    return $retried;
  }

  /**
   * Devuelve el número de trabajos pendientes en una cola.
   *
   * @param string|null $queue Nombre de cola o null para contar todas las colas.
   * @return int
   */
  public function pendingCount(?string $queue = 'default'): int
  {
    $this->ensureTables();
    $pdo = $this->resolvePdo();
    $table = $this->driver === 'pgsql' ? '"_jobs"' : '_jobs';

    if ($queue !== null && trim($queue) !== '') {
      $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE queue = :queue");
      $stmt->execute([':queue' => trim($queue)]);
      return (int)$stmt->fetchColumn();
    }

    return (int)$pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
  }

  /**
   * Ejecuta el handler de un trabajo reservado.
   *
   * @param array<string, mixed> $job Registro del trabajo.
   * @param callable|null $customResolver Ejecutor personalizado opcional.
   * @return void
   */
  private function executeJob(array $job, ?callable $customResolver): void
  {
    $handler = (string)$job['handler'];
    $payload = is_array($job['payload']) ? $job['payload'] : [];

    if ($customResolver !== null) {
      $customResolver($handler, $payload, $job);
      return;
    }

    $container = Container::getInstance();

    if (str_contains($handler, '@')) {
      [$className, $methodName] = explode('@', $handler, 2);
      if (!class_exists($className)) {
        throw new \RuntimeException("Clase de trabajo no encontrada: {$className}");
      }
      $instance = $container->make($className);
      if (!method_exists($instance, $methodName)) {
        throw new \RuntimeException("Método '{$methodName}' no encontrado en {$className}");
      }
      $instance->{$methodName}($payload);
      return;
    }

    if (class_exists($handler)) {
      $instance = $container->make($handler);
      if (method_exists($instance, 'handle')) {
        $instance->handle($payload);
        return;
      }
      if (is_callable($instance)) {
        $instance($payload);
        return;
      }
      throw new \RuntimeException("El trabajo {$handler} debe implementar handle(array \$payload) o __invoke().");
    }

    if (function_exists($handler)) {
      $handler($payload);
      return;
    }

    throw new \RuntimeException("Handler de trabajo no encontrado: {$handler}");
  }

  /**
   * Maneja el fallo de un trabajo reintentándolo o moviéndolo a `_failed_jobs`.
   *
   * @param array<string, mixed> $job Registro del trabajo.
   * @param \Throwable $e Excepción ocurrida.
   * @param int $retryDelay Segundos de espera para reintento.
   * @return void
   */
  private function handleJobFailure(array $job, \Throwable $e, int $retryDelay): void
  {
    $pdo = $this->resolvePdo();
    $attempts = (int)($job['attempts'] ?? 1);
    $maxAttempts = (int)($job['max_attempts'] ?? 3);

    if ($attempts >= $maxAttempts) {
      $failedTable = $this->driver === 'pgsql' ? '"_failed_jobs"' : '_failed_jobs';
      $stmt = $pdo->prepare(
        "INSERT INTO {$failedTable} (queue, handler, payload, exception) VALUES (:queue, :handler, :payload, :exception)"
      );
      $stmt->execute([
        ':queue'     => (string)$job['queue'],
        ':handler'   => (string)$job['handler'],
        ':payload'   => (string)json_encode($job['payload'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':exception' => sprintf('%s: %s en %s:%d', get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()),
      ]);
      $this->deleteJob((int)$job['id']);
      return;
    }

    $table = $this->driver === 'pgsql' ? '"_jobs"' : '_jobs';
    $upd = $pdo->prepare("UPDATE {$table} SET reserved_at = NULL, available_at = :available_at WHERE id = :id");
    $upd->execute([
      ':available_at' => time() + max(0, $retryDelay),
      ':id'           => (int)$job['id'],
    ]);
  }

  /**
   * Elimina un trabajo de `_jobs`.
   *
   * @param int $id ID del trabajo.
   * @return void
   */
  private function deleteJob(int $id): void
  {
    $pdo = $this->resolvePdo();
    $table = $this->driver === 'pgsql' ? '"_jobs"' : '_jobs';
    $stmt = $pdo->prepare("DELETE FROM {$table} WHERE id = :id");
    $stmt->execute([':id' => $id]);
  }

  /**
   * Normaliza el identificador del trabajo a una cadena serializable.
   *
   * @param string|array{0: class-string, 1: string} $job Definición del trabajo.
   * @return string
   */
  private function normalizeHandler(string|array $job): string
  {
    if (is_array($job)) {
      if (count($job) !== 2 || !is_string($job[0]) || !is_string($job[1])) {
        throw new \InvalidArgumentException("El arreglo de trabajo debe tener formato [Clase::class, 'metodo'].");
      }
      return trim($job[0]) . '@' . trim($job[1]);
    }

    $clean = trim($job);
    if ($clean === '') {
      throw new \InvalidArgumentException('El nombre del trabajo no puede estar vacío.');
    }
    return $clean;
  }

  /**
   * Obtiene la conexión PDO activa o falla de manera descriptiva si no existe configuración.
   *
   * @return PDO
   */
  private function resolvePdo(): PDO
  {
    if ($this->pdo === null) {
      $this->pdo = Conexion::tryGetPdo();
      if ($this->pdo === null) {
        throw new \RuntimeException('No se pudo obtener una conexión PDO activa para la cola de trabajos.');
      }
      $this->driver = $this->normalizeDriver((string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    }
    return $this->pdo;
  }

  /**
   * Normaliza el nombre del driver PDO (`sqlite`, `mysql` o `pgsql`).
   *
   * @param string $rawDriver Nombre crudo reportado por PDO.
   * @return string
   */
  private function normalizeDriver(string $rawDriver): string
  {
    $d = strtolower(trim($rawDriver));
    if ($d === 'pgsql' || $d === 'postgres' || $d === 'postgresql') {
      return 'pgsql';
    }
    if ($d === 'sqlite' || $d === 'sqlite2') {
      return 'sqlite';
    }
    return 'mysql';
  }
}
