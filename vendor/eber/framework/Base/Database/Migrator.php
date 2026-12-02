<?php

namespace Base\Database;

use Core\Conexion;
use PDO;

/**
 * Gestor de migraciones de base de datos con soporte multi-motor (MySQL, PostgreSQL, SQLite).
 *
 * Administra la tabla `_migrations` (`id`, `migration`, `batch`, `executed_at`) y ejecuta
 * o revierte archivos ubicados en `App/Database/Migrations/`.
 */
class Migrator
{
  private ?PDO $pdo;
  private string $basePath;
  private ?string $driver;
  private ?string $migrationsPath = null;

  /**
   * Inicializa el gestor de migraciones.
   *
   * @param PDO|null    $pdo      Instancia PDO explícita (útil para pruebas aisladas con `:memory:` o SQLite temporal).
   * @param string|null $basePath Ruta raíz del proyecto (por defecto ROOT_PATH o getcwd()).
   * @param string|null $driver   Controlador explícito (`mysql`, `pgsql`, `sqlite`); si es null se autodetecta desde PDO.
   */
  public function __construct(?PDO $pdo = null, ?string $basePath = null, ?string $driver = null)
  {
    $this->pdo = $pdo;
    $this->basePath = $this->normalizePath($basePath ?? $this->resolveDefaultBasePath());
    $this->driver = $driver !== null ? $this->normalizeDriver($driver) : null;
  }

  /**
   * Establece la ruta base del proyecto donde se encuentra `App/Database/Migrations`.
   *
   * @param string $basePath Ruta raíz del proyecto.
   * @return self
   */
  public function setBasePath(string $basePath): self
  {
    $this->basePath = $this->normalizePath($basePath);
    return $this;
  }

  /**
   * Obtiene la ruta base configurada para el proyecto.
   *
   * @return string
   */
  public function getBasePath(): string
  {
    return $this->basePath;
  }

  /**
   * Establece una ruta personalizada para el directorio de migraciones.
   *
   * @param string|null $migrationsPath Ruta al directorio de migraciones, o null para usar la ruta estándar.
   * @return self
   */
  public function setMigrationsPath(?string $migrationsPath): self
  {
    $this->migrationsPath = $migrationsPath !== null ? $this->normalizePath($migrationsPath) : null;
    return $this;
  }

  /**
   * Devuelve la ruta efectiva del directorio de migraciones.
   *
   * @return string
   */
  public function getMigrationsPath(): string
  {
    return $this->migrationsPath ?? ($this->basePath . '/App/Database/Migrations');
  }

  /**
   * Devuelve el controlador SQL normalizado (`mysql`, `pgsql` o `sqlite`).
   *
   * @return string
   */
  public function getDriver(): string
  {
    if ($this->driver !== null) {
      return $this->driver;
    }

    $pdo = $this->resolvePdo();
    $detected = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $this->driver = $this->normalizeDriver($detected);
    return $this->driver;
  }

  /**
   * Garantiza la existencia de la tabla `_migrations` según el motor de base de datos activo.
   *
   * @return void
   */
  public function ensureMigrationsTable(): void
  {
    $pdo = $this->resolvePdo();
    $driver = $this->getDriver();

    if ($driver === 'sqlite') {
      $pdo->exec(
        "CREATE TABLE IF NOT EXISTS _migrations (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          migration VARCHAR(255) NOT NULL UNIQUE,
          batch INTEGER NOT NULL,
          executed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )"
      );
      return;
    }

    if ($driver === 'pgsql') {
      $pdo->exec(
        'CREATE TABLE IF NOT EXISTS "_migrations" (
          id SERIAL PRIMARY KEY,
          migration VARCHAR(255) NOT NULL UNIQUE,
          batch INTEGER NOT NULL,
          executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
      );
      return;
    }

    $pdo->exec(
      "CREATE TABLE IF NOT EXISTS `_migrations` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `migration` VARCHAR(255) NOT NULL,
        `batch` INT NOT NULL,
        `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_migration` (`migration`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
  }

  /**
   * Ejecuta todas las migraciones pendientes en orden cronológico bajo un mismo número de lote (`batch`).
   *
   * @return array{batch: int, executed: array<int, string>, skipped: array<int, string>}
   */
  public function migrate(): array
  {
    $pdo = $this->resolvePdo();
    $driver = $this->getDriver();
    $this->ensureMigrationsTable();

    $files = $this->discoverMigrationFiles();
    if ($files === []) {
      return [
        'batch'    => 0,
        'executed' => [],
        'skipped'  => [],
      ];
    }

    $ranRecords = $this->fetchExecutedRecords($pdo, $driver);
    $ranMap = [];
    $maxBatch = 0;
    foreach ($ranRecords as $row) {
      $ranMap[(string)$row['migration']] = true;
      $batchNum = (int)$row['batch'];
      if ($batchNum > $maxBatch) {
        $maxBatch = $batchNum;
      }
    }

    $nextBatch = $maxBatch + 1;
    $executed = [];
    $skipped = [];

    foreach ($files as $name => $filePath) {
      if (isset($ranMap[$name])) {
        $skipped[] = $name;
        continue;
      }

      $migration = $this->loadMigrationInstance($filePath);
      $startedTx = $this->beginMigrationTransaction($pdo, $driver);

      try {
        $migration['up']($pdo, $driver);

        $tableRef = $this->quoteMigrationsTable($driver);
        $stmt = $pdo->prepare(
          "INSERT INTO {$tableRef} (migration, batch, executed_at) VALUES (:migration, :batch, :executed_at)"
        );
        $stmt->execute([
          ':migration'   => $name,
          ':batch'       => $nextBatch,
          ':executed_at' => date('Y-m-d H:i:s'),
        ]);

        if ($startedTx && $pdo->inTransaction()) {
          $pdo->commit();
        }
      } catch (\Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
          $pdo->rollBack();
        }
        throw new \RuntimeException(
          "Error al ejecutar la migración '{$name}': " . $e->getMessage(),
          (int)$e->getCode(),
          $e
        );
      }

      $executed[] = $name;
    }

    return [
      'batch'    => $executed !== [] ? $nextBatch : 0,
      'executed' => $executed,
      'skipped'  => $skipped,
    ];
  }

  /**
   * Revierte los últimos lotes (`$steps`) de migraciones ejecutadas en orden inverso.
   *
   * @param int $steps Cantidad de lotes (`batch`) a revertir (mínimo 1).
   * @return array{rolled_back: array<int, string>, batches: array<int, int>}
   */
  public function rollback(int $steps = 1): array
  {
    $steps = max(1, $steps);
    $pdo = $this->resolvePdo();
    $driver = $this->getDriver();
    $this->ensureMigrationsTable();

    $records = $this->fetchExecutedRecordsDesc($pdo, $driver);
    if ($records === []) {
      return [
        'rolled_back' => [],
        'batches'     => [],
      ];
    }

    $targetBatches = [];
    foreach ($records as $row) {
      $batch = (int)$row['batch'];
      if (!in_array($batch, $targetBatches, true)) {
        if (count($targetBatches) >= $steps) {
          break;
        }
        $targetBatches[] = $batch;
      }
    }

    $files = $this->discoverMigrationFiles();
    $rolledBack = [];
    $tableRef = $this->quoteMigrationsTable($driver);

    foreach ($records as $row) {
      $batch = (int)$row['batch'];
      if (!in_array($batch, $targetBatches, true)) {
        continue;
      }

      $name = (string)$row['migration'];
      if (!isset($files[$name])) {
        throw new \RuntimeException(
          "No se encontró el archivo de migración '{$name}.php' en {$this->getMigrationsPath()} para ejecutar rollback."
        );
      }

      $migration = $this->loadMigrationInstance($files[$name]);
      $startedTx = $this->beginMigrationTransaction($pdo, $driver);

      try {
        $migration['down']($pdo, $driver);

        $stmt = $pdo->prepare("DELETE FROM {$tableRef} WHERE id = :id");
        $stmt->execute([':id' => (int)$row['id']]);

        if ($startedTx && $pdo->inTransaction()) {
          $pdo->commit();
        }
      } catch (\Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
          $pdo->rollBack();
        }
        throw new \RuntimeException(
          "Error al revertir la migración '{$name}': " . $e->getMessage(),
          (int)$e->getCode(),
          $e
        );
      }

      $rolledBack[] = $name;
    }

    return [
      'rolled_back' => $rolledBack,
      'batches'     => $targetBatches,
    ];
  }

  /**
   * Obtiene el estado de todas las migraciones detectadas en disco y registradas en `_migrations`.
   *
   * @return array<int, array{migration: string, ran: bool, batch: int|null, executed_at: string|null, file_exists: bool}>
   */
  public function status(): array
  {
    $pdo = $this->resolvePdo();
    $driver = $this->getDriver();
    $this->ensureMigrationsTable();

    $files = $this->discoverMigrationFiles();
    $ranRecords = $this->fetchExecutedRecords($pdo, $driver);

    $ranByName = [];
    foreach ($ranRecords as $row) {
      $ranByName[(string)$row['migration']] = $row;
    }

    $allNames = array_values(array_unique(array_merge(array_keys($files), array_keys($ranByName))));
    sort($allNames, SORT_STRING);

    $statusList = [];
    foreach ($allNames as $name) {
      $record = $ranByName[$name] ?? null;
      $statusList[] = [
        'migration'   => $name,
        'ran'         => $record !== null,
        'batch'       => $record !== null ? (int)$record['batch'] : null,
        'executed_at' => $record !== null ? (string)$record['executed_at'] : null,
        'file_exists' => isset($files[$name]),
      ];
    }

    return $statusList;
  }

  /**
   * Resuelve y valida la instancia PDO activa.
   *
   * @return PDO
   */
  private function resolvePdo(): PDO
  {
    if ($this->pdo instanceof PDO) {
      return $this->pdo;
    }

    $pdo = Conexion::tryGetPdo();
    if (!$pdo instanceof PDO) {
      $lastError = Conexion::getLastError();
      $detail = $lastError ? " ({$lastError})" : '';
      throw new \RuntimeException("No se pudo obtener una conexión PDO válida para ejecutar migraciones{$detail}.");
    }

    $this->pdo = $pdo;
    return $this->pdo;
  }

  /**
   * Descubre y ordena cronológicamente los archivos PHP de migración.
   *
   * @return array<string, string> Mapa `[nombre_sin_ext => ruta_absoluta]`.
   */
  private function discoverMigrationFiles(): array
  {
    $dir = $this->getMigrationsPath();
    if (!is_dir($dir)) {
      return [];
    }

    $paths = glob($dir . '/*.php');
    if (!is_array($paths) || $paths === []) {
      return [];
    }

    sort($paths, SORT_STRING);
    $result = [];
    foreach ($paths as $path) {
      $normPath = $this->normalizePath($path);
      $name = pathinfo($normPath, PATHINFO_FILENAME);
      if ($name !== '') {
        $result[$name] = $normPath;
      }
    }

    return $result;
  }

  /**
   * Carga un archivo de migración y devuelve los callables `up` y `down`.
   *
   * @param string $filePath Ruta absoluta del archivo de migración.
   * @return array{up: callable, down: callable}
   */
  private function loadMigrationInstance(string $filePath): array
  {
    $declaredBefore = get_declared_classes();
    $loaded = require $filePath;

    if (is_object($loaded)) {
      return $this->extractUpDownFromObject($loaded, $filePath);
    }

    if (is_array($loaded) && isset($loaded['up']) && is_callable($loaded['up'])) {
      $down = isset($loaded['down']) && is_callable($loaded['down'])
        ? $loaded['down']
        : static function (PDO $pdo, string $driver): void {};
      return [
        'up'   => $loaded['up'],
        'down' => $down,
      ];
    }

    $declaredAfter = get_declared_classes();
    $newClasses = array_values(array_diff($declaredAfter, $declaredBefore));
    foreach ($newClasses as $candidateClass) {
      if (method_exists($candidateClass, 'up')) {
        return $this->extractUpDownFromObject(new $candidateClass(), $filePath);
      }
    }

    $derivedClass = $this->deriveMigrationClassName(pathinfo($filePath, PATHINFO_FILENAME));
    if ($derivedClass !== '' && class_exists($derivedClass) && method_exists($derivedClass, 'up')) {
      return $this->extractUpDownFromObject(new $derivedClass(), $filePath);
    }

    throw new \RuntimeException(
      "El archivo de migración '{$filePath}' debe retornar una clase anónima o definir métodos up() y down()."
    );
  }

  /**
   * Valida y extrae los callbacks `up` y `down` desde una instancia de migración.
   *
   * @param object $instance Instancia cargada.
   * @param string $filePath Ruta del archivo fuente.
   * @return array{up: callable, down: callable}
   */
  private function extractUpDownFromObject(object $instance, string $filePath): array
  {
    if (!method_exists($instance, 'up') || !method_exists($instance, 'down')) {
      throw new \RuntimeException(
        "La migración en '{$filePath}' debe implementar los métodos up(\\PDO \$pdo, string \$driver) y down(\\PDO \$pdo, string \$driver)."
      );
    }

    return [
      'up'   => static fn(PDO $pdo, string $driver) => $instance->up($pdo, $driver),
      'down' => static fn(PDO $pdo, string $driver) => $instance->down($pdo, $driver),
    ];
  }

  /**
   * Deriva el nombre StudlyCase esperado para migraciones con clase nombrada.
   *
   * @param string $filename Nombre de archivo sin extensión.
   * @return string
   */
  private function deriveMigrationClassName(string $filename): string
  {
    $stripped = (string)preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', $filename);
    $parts = preg_split('/[_\-\s]+/', $stripped) ?: [];
    $parts = array_filter($parts, static fn(string $p): bool => $p !== '');
    return implode('', array_map(static fn(string $p): string => ucfirst(strtolower($p)), $parts));
  }

  /**
   * Obtiene los registros ejecutados ordenados ascendentemente por lote e id.
   *
   * @param PDO    $pdo    Instancia PDO.
   * @param string $driver Driver SQL.
   * @return array<int, array<string, mixed>>
   */
  private function fetchExecutedRecords(PDO $pdo, string $driver): array
  {
    $tableRef = $this->quoteMigrationsTable($driver);
    $stmt = $pdo->query("SELECT id, migration, batch, executed_at FROM {$tableRef} ORDER BY batch ASC, id ASC");
    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    return is_array($rows) ? $rows : [];
  }

  /**
   * Obtiene los registros ejecutados ordenados descendentemente para rollback.
   *
   * @param PDO    $pdo    Instancia PDO.
   * @param string $driver Driver SQL.
   * @return array<int, array<string, mixed>>
   */
  private function fetchExecutedRecordsDesc(PDO $pdo, string $driver): array
  {
    $tableRef = $this->quoteMigrationsTable($driver);
    $stmt = $pdo->query("SELECT id, migration, batch, executed_at FROM {$tableRef} ORDER BY batch DESC, id DESC");
    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    return is_array($rows) ? $rows : [];
  }

  /**
   * Inicia una transacción cuando el motor soporta DDL transaccional (SQLite y PostgreSQL).
   *
   * @param PDO    $pdo    Instancia PDO.
   * @param string $driver Driver SQL.
   * @return bool True si este método inició la transacción.
   */
  private function beginMigrationTransaction(PDO $pdo, string $driver): bool
  {
    if ($driver === 'mysql' || $pdo->inTransaction()) {
      return false;
    }

    return $pdo->beginTransaction();
  }

  /**
   * Devuelve el identificador citado de la tabla `_migrations` según el motor SQL.
   *
   * @param string $driver Driver SQL.
   * @return string
   */
  private function quoteMigrationsTable(string $driver): string
  {
    return match ($driver) {
      'pgsql'  => '"_migrations"',
      'sqlite' => '_migrations',
      default  => '`_migrations`',
    };
  }

  /**
   * Normaliza el nombre del driver SQL.
   *
   * @param string $driver Driver crudo.
   * @return string
   */
  private function normalizeDriver(string $driver): string
  {
    $clean = strtolower(trim($driver));
    if ($clean === '' || $clean === 'mysqli' || $clean === 'mariadb') {
      return 'mysql';
    }
    if ($clean === 'postgres' || $clean === 'postgresql') {
      return 'pgsql';
    }
    if ($clean === 'sqlite3') {
      return 'sqlite';
    }
    return $clean;
  }

  /**
   * Resuelve la ruta base por defecto del proyecto.
   *
   * @return string
   */
  private function resolveDefaultBasePath(): string
  {
    if (defined('ROOT_PATH')) {
      return (string)ROOT_PATH;
    }
    return (string)(getcwd() ?: dirname(__DIR__, 2));
  }

  /**
   * Normaliza separadores de ruta.
   *
   * @param string $path Ruta a normalizar.
   * @return string
   */
  private function normalizePath(string $path): string
  {
    return rtrim(str_replace('\\', '/', $path), '/');
  }
}
