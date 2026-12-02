<?php

namespace Base\Database;

use Core\Conexion;
use PDO;

/**
 * Ejecutor de seeders de base de datos ubicados en `App/Database/Seeders/`.
 *
 * Permite ejecutar un seeder específico o toda la suite de seeders del proyecto
 * pasando la instancia `PDO` y el nombre del controlador activo.
 */
class Seeder
{
  private ?PDO $pdo;
  private string $basePath;
  private ?string $driver;
  private ?string $seedersPath = null;

  /**
   * Inicializa el ejecutor de seeders.
   *
   * @param PDO|null    $pdo      Instancia PDO explícita (útil para pruebas aisladas).
   * @param string|null $basePath Ruta raíz del proyecto.
   * @param string|null $driver   Controlador SQL explícito (`mysql`, `pgsql`, `sqlite`).
   */
  public function __construct(?PDO $pdo = null, ?string $basePath = null, ?string $driver = null)
  {
    $this->pdo = $pdo;
    $this->basePath = $this->normalizePath($basePath ?? $this->resolveDefaultBasePath());
    $this->driver = $driver !== null ? $this->normalizeDriver($driver) : null;
  }

  /**
   * Establece la ruta raíz del proyecto.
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
   * Devuelve la ruta raíz del proyecto configurada.
   *
   * @return string
   */
  public function getBasePath(): string
  {
    return $this->basePath;
  }

  /**
   * Establece una ruta personalizada para el directorio de seeders.
   *
   * @param string|null $seedersPath Ruta personalizada o null para usar `App/Database/Seeders`.
   * @return self
   */
  public function setSeedersPath(?string $seedersPath): self
  {
    $this->seedersPath = $seedersPath !== null ? $this->normalizePath($seedersPath) : null;
    return $this;
  }

  /**
   * Devuelve la ruta efectiva del directorio de seeders.
   *
   * @return string
   */
  public function getSeedersPath(): string
  {
    return $this->seedersPath ?? ($this->basePath . '/App/Database/Seeders');
  }

  /**
   * Ejecuta un seeder específico o todos los seeders registrados en `App/Database/Seeders/`.
   *
   * Si `$seederClass` es null:
   * - Si existe `DatabaseSeeder.php`, ejecuta `DatabaseSeeder`.
   * - En caso contrario, ejecuta todos los archivos `*.php` en `App/Database/Seeders/` en orden alfabético.
   *
   * @param string|null $seederClass Nombre del seeder (ej. `'UsersSeeder'`, `'Users'`, `'Admin/UsersSeeder'` o FQCN).
   * @return array{executed: array<int, string>} Lista de seeders ejecutados.
   */
  public function run(?string $seederClass = null): array
  {
    $seedersDir = $this->getSeedersPath();
    if (!is_dir($seedersDir)) {
      return ['executed' => []];
    }

    $pdo = $this->resolvePdo();
    $driver = $this->getDriver($pdo);
    $executed = [];

    if ($seederClass !== null && trim($seederClass) !== '') {
      $filePath = $this->resolveSeederFile($seedersDir, trim($seederClass));
      if ($filePath === null) {
        throw new \RuntimeException(
          "No se encontró el seeder '{$seederClass}' en {$seedersDir}."
        );
      }

      $executed[] = $this->executeSeederFile($filePath, $pdo, $driver);
      return ['executed' => $executed];
    }

    $databaseSeeder = $seedersDir . '/DatabaseSeeder.php';
    if (is_file($databaseSeeder)) {
      $executed[] = $this->executeSeederFile($databaseSeeder, $pdo, $driver);
      return ['executed' => $executed];
    }

    $files = $this->discoverSeederFiles($seedersDir);
    foreach ($files as $filePath) {
      $executed[] = $this->executeSeederFile($filePath, $pdo, $driver);
    }

    return ['executed' => $executed];
  }

  /**
   * Invoca uno o varios seeders secundarios desde otro seeder.
   *
   * @param string|array<int, string> $seederClasses Nombre o lista de nombres de seeders.
   * @return array<int, string> Lista de seeders ejecutados.
   */
  public function call(string|array $seederClasses): array
  {
    $classes = is_array($seederClasses) ? $seederClasses : [$seederClasses];
    $executed = [];
    foreach ($classes as $seederClass) {
      $res = $this->run((string)$seederClass);
      foreach ($res['executed'] as $item) {
        $executed[] = $item;
      }
    }
    return $executed;
  }

  /**
   * Resuelve la ruta en disco de un seeder a partir de su nombre o FQCN.
   *
   * @param string $seedersDir  Directorio base de seeders.
   * @param string $seederClass Nombre o clase solicitada.
   * @return string|null Ruta encontrada o null si no existe.
   */
  private function resolveSeederFile(string $seedersDir, string $seederClass): ?string
  {
    $clean = str_replace('\\', '/', $seederClass);
    if (str_starts_with($clean, 'App/Database/Seeders/')) {
      $clean = substr($clean, strlen('App/Database/Seeders/'));
    }
    $clean = ltrim($clean, '/');
    if (str_ends_with(strtolower($clean), '.php')) {
      $clean = substr($clean, 0, -4);
    }

    $segments = array_values(array_filter(explode('/', $clean), static fn(string $s): bool => $s !== ''));
    if ($segments === []) {
      return null;
    }

    foreach ($segments as $segment) {
      if ($segment === '.' || $segment === '..' || !preg_match('/^[A-Za-z0-9_]+$/', $segment)) {
        return null;
      }
    }

    $last = (string)array_pop($segments);
    $subPath = $segments !== [] ? implode('/', $segments) . '/' : '';
    $candidates = [
      $seedersDir . '/' . $subPath . $last . '.php',
      $seedersDir . '/' . $subPath . ucfirst($last) . '.php',
    ];

    if (!str_ends_with($last, 'Seeder')) {
      $candidates[] = $seedersDir . '/' . $subPath . $last . 'Seeder.php';
      $candidates[] = $seedersDir . '/' . $subPath . ucfirst($last) . 'Seeder.php';
    }

    foreach ($candidates as $candidate) {
      if (is_file($candidate)) {
        return $this->normalizePath($candidate);
      }
    }

    return null;
  }

  /**
   * Descubre recursivamente todos los archivos PHP de seeders ordenados alfabéticamente.
   *
   * @param string $seedersDir Directorio raíz de seeders.
   * @return array<int, string>
   */
  private function discoverSeederFiles(string $seedersDir): array
  {
    $it = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($seedersDir, \RecursiveDirectoryIterator::SKIP_DOTS)
    );

    $files = [];
    foreach ($it as $file) {
      if ($file->isFile() && strtolower((string)$file->getExtension()) === 'php') {
        $files[] = $this->normalizePath($file->getPathname());
      }
    }

    sort($files, SORT_STRING);
    return $files;
  }

  /**
   * Carga e invoca el método `run()` de un archivo seeder.
   *
   * @param string $filePath Ruta del archivo seeder.
   * @param PDO    $pdo      Instancia PDO activa.
   * @param string $driver   Controlador SQL activo.
   * @return string Identificador del seeder ejecutado.
   */
  private function executeSeederFile(string $filePath, PDO $pdo, string $driver): string
  {
    $declaredBefore = get_declared_classes();
    $loaded = require_once $filePath;

    if (is_object($loaded) && method_exists($loaded, 'run')) {
      $loaded->run($pdo, $driver);
      return pathinfo($filePath, PATHINFO_FILENAME);
    }

    $declaredAfter = get_declared_classes();
    $newClasses = array_values(array_diff($declaredAfter, $declaredBefore));
    foreach ($newClasses as $candidateClass) {
      if (method_exists($candidateClass, 'run')) {
        $instance = $this->instantiateSeeder($candidateClass, $pdo, $driver);
        $instance->run($pdo, $driver);
        return $candidateClass;
      }
    }

    $seedersDir = $this->getSeedersPath();
    $relative = ltrim(substr($filePath, strlen($seedersDir)), '/');
    $relativeNoExt = str_ends_with($relative, '.php') ? substr($relative, 0, -4) : $relative;
    $classCandidates = [
      'App\\Database\\Seeders\\' . str_replace('/', '\\', $relativeNoExt),
      pathinfo($filePath, PATHINFO_FILENAME),
    ];

    foreach ($classCandidates as $candidateClass) {
      if (class_exists($candidateClass) && method_exists($candidateClass, 'run')) {
        $instance = $this->instantiateSeeder($candidateClass, $pdo, $driver);
        $instance->run($pdo, $driver);
        return $candidateClass;
      }
    }

    throw new \RuntimeException(
      "El seeder '{$filePath}' no define una clase válida con método run(\\PDO \$pdo, string \$driver)."
    );
  }

  /**
   * Instancia un seeder pasando constructor compatible si extiende `Base\Database\Seeder`.
   *
   * @param string $className Nombre completo de la clase seeder.
   * @param PDO    $pdo       Instancia PDO activa.
   * @param string $driver    Controlador SQL activo.
   * @return object
   */
  private function instantiateSeeder(string $className, PDO $pdo, string $driver): object
  {
    if (is_subclass_of($className, self::class)) {
      return new $className($pdo, $this->basePath, $driver);
    }

    return new $className();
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
      throw new \RuntimeException("No se pudo obtener una conexión PDO válida para ejecutar seeders{$detail}.");
    }

    $this->pdo = $pdo;
    return $this->pdo;
  }

  /**
   * Obtiene el controlador SQL normalizado.
   *
   * @param PDO $pdo Instancia PDO activa.
   * @return string
   */
  private function getDriver(PDO $pdo): string
  {
    if ($this->driver !== null) {
      return $this->driver;
    }

    $this->driver = $this->normalizeDriver((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    return $this->driver;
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
