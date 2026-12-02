<?php

namespace Core\ConfigLoader;

use Core\Route;

/**
 * RouteLoader
 *
 * Clase encargada de cargar dinámicamente todos los archivos de rutas dentro de
 * un directorio de forma recursiva, con soporte de caché compilada en `Cache/routes.php`
 * para rutas no-Closure optimizada para OPcache.
 */
class RouteLoader
{
  /**
   * Ruta relativa del archivo de caché de rutas compiladas.
   */
  public const COMPILED_ROUTES_REL = 'Cache/routes.php';

  /**
   * Carga todos los archivos de rutas de un directorio.
   * Si existe `Cache/routes.php` válido y actualizado (solo rutas no-Closure), carga desde caché.
   *
   * @param string $directory Ruta absoluta al directorio de rutas.
   * @param array $priorityFiles Archivos a cargar primero (en orden).
   * @param array $excludedFiles Archivos a excluir de la carga.
   * @return void
   */
  public static function load(
    string $directory,
    array $priorityFiles = ['route.php', 'web.php'],
    array $excludedFiles = []
  ): void {
    if (!is_dir($directory)) {
      return;
    }

    $cacheFile = self::resolveCachePath($directory);
    $useCache = !defined('USE_CACHE') || USE_CACHE;

    if ($useCache && $cacheFile !== null && is_file($cacheFile)) {
      $cacheMtime = (int)@filemtime($cacheFile);
      $latestRouteMtime = self::getLatestMtime($directory);

      if ($cacheMtime > 0 && $cacheMtime >= $latestRouteMtime) {
        $cached = require $cacheFile;
        if (is_array($cached) && isset($cached['routes']) && is_array($cached['routes'])) {
          Route::loadFromCache($cached['routes']);
          return;
        }
      }
    }

    self::loadDirectory($directory, $priorityFiles, $excludedFiles);
  }

  /**
   * Compila las rutas no-Closure de `$directory` hacia `Cache/routes.php`.
   * Si el proyecto contiene rutas con Closures, omite la generación para preservar la ejecución exacta.
   *
   * @param string $directory Directorio de rutas (ej. ROOT_PATH . '/App/Route').
   * @param string|null $cachePath Ruta de salida opcional (por defecto Cache/routes.php).
   * @param array $priorityFiles Archivos prioritarios.
   * @param array $excludedFiles Archivos excluidos.
   * @return array{compiled: bool, count: int, path: ?string, reason?: string}
   */
  public static function compile(
    string $directory,
    ?string $cachePath = null,
    array $priorityFiles = ['route.php', 'web.php'],
    array $excludedFiles = []
  ): array {
    if (!is_dir($directory)) {
      return ['compiled' => false, 'count' => 0, 'path' => null, 'reason' => 'directory_not_found'];
    }

    $normDir = rtrim(str_replace('\\', '/', $directory), '/');
    $root = (basename(dirname($normDir)) === 'App')
      ? dirname($normDir, 2)
      : (defined('ROOT_PATH') ? rtrim(str_replace('\\', '/', (string)ROOT_PATH), '/') : dirname($normDir, 2));
    if (LoadViewStyle::isFrameworkRepoStatic($root)) {
      return ['compiled' => false, 'count' => 0, 'path' => null, 'reason' => 'framework_repo'];
    }

    $previousRoutes = Route::getRoutes();
    Route::reset();

    try {
      self::loadFilesFresh($directory, $priorityFiles, $excludedFiles);
      $serializable = Route::exportSerializableRoutes();
      if ($serializable === null) {
        return ['compiled' => false, 'count' => 0, 'path' => null, 'reason' => 'contains_closures'];
      }

      $target = $cachePath ?? self::resolveCachePath($directory);
      if ($target === null) {
        return ['compiled' => false, 'count' => 0, 'path' => null, 'reason' => 'invalid_cache_path'];
      }

      $dir = dirname($target);
      if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
      }

      $payload = [
        'version' => 1,
        'generated_at' => time(),
        'routes' => $serializable,
      ];

      $php = "<?php\n\n"
        . "/**\n * Caché compilada de rutas (no-Closure) para OPcache.\n */\n"
        . "return " . var_export($payload, true) . ";\n";

      if (@file_put_contents($target, $php, LOCK_EX) === false) {
        return ['compiled' => false, 'count' => 0, 'path' => $target, 'reason' => 'write_failed'];
      }

      if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($target, true);
      }

      return ['compiled' => true, 'count' => count($serializable), 'path' => $target];
    } finally {
      if (!empty($previousRoutes)) {
        Route::loadFromCache($previousRoutes);
      } else {
        Route::reset();
      }
    }
  }

  /**
   * Resuelve la ruta del archivo Cache/routes.php para el directorio de rutas indicado.
   */
  private static function resolveCachePath(string $routeDirectory): ?string
  {
    $normRouteDir = rtrim(str_replace('\\', '/', $routeDirectory), '/');
    $appDir = dirname($normRouteDir);
    if (basename($appDir) === 'App') {
      return dirname($appDir) . '/' . self::COMPILED_ROUTES_REL;
    }

    if (defined('ROOT_PATH')) {
      $root = rtrim(str_replace('\\', '/', (string)ROOT_PATH), '/');
      if (str_starts_with($normRouteDir, $root . '/')) {
        return $root . '/' . self::COMPILED_ROUTES_REL;
      }
      return $root . '/' . self::COMPILED_ROUTES_REL;
    }

    return null;
  }

  /**
   * Obtiene el filemtime más reciente de todos los archivos PHP dentro del directorio de rutas.
   */
  private static function getLatestMtime(string $directory): int
  {
    $latest = (int)@filemtime($directory);
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($directory, \RecursiveDirectoryIterator::SKIP_DOTS),
      \RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iterator as $file) {
      if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
        $mtime = (int)$file->getMTime();
        if ($mtime > $latest) {
          $latest = $mtime;
        }
      }
    }
    return $latest;
  }

  /**
   * Carga recursivamente todos los archivos PHP de un directorio (require_once para ejecución normal).
   */
  private static function loadDirectory(
    string $directory,
    array $priorityFiles,
    array $excludedFiles
  ): void {
    $files = glob($directory . '/*.php');
    if ($files === false) {
      return;
    }

    $orderedFiles = self::orderFiles($directory, $files, $priorityFiles, $excludedFiles);
    foreach ($orderedFiles as $file) {
      require_once $file;
    }

    $subdirectories = glob($directory . '/*', GLOB_ONLYDIR);
    if ($subdirectories === false) {
      return;
    }

    foreach ($subdirectories as $subdirectory) {
      self::loadDirectory($subdirectory, [], $excludedFiles);
    }
  }

  /**
   * Carga recursivamente usando require (sin once) para compilación limpia tras Route::reset().
   */
  private static function loadFilesFresh(
    string $directory,
    array $priorityFiles,
    array $excludedFiles
  ): void {
    $files = glob($directory . '/*.php');
    if ($files === false) {
      return;
    }

    $orderedFiles = self::orderFiles($directory, $files, $priorityFiles, $excludedFiles);
    foreach ($orderedFiles as $file) {
      require $file;
    }

    $subdirectories = glob($directory . '/*', GLOB_ONLYDIR);
    if ($subdirectories === false) {
      return;
    }

    foreach ($subdirectories as $subdirectory) {
      self::loadFilesFresh($subdirectory, [], $excludedFiles);
    }
  }

  /**
   * Ordena los archivos según prioridad.
   */
  private static function orderFiles(
    string $directory,
    array $files,
    array $priorityFiles,
    array $excludedFiles
  ): array {
    $orderedFiles = [];

    foreach ($priorityFiles as $priorityFile) {
      $fullPath = $directory . '/' . $priorityFile;
      if (in_array($fullPath, $files, true) && !in_array($priorityFile, $excludedFiles, true)) {
        $orderedFiles[] = $fullPath;
      }
    }

    sort($files);
    foreach ($files as $file) {
      $filename = basename($file);
      if (in_array($filename, $excludedFiles, true) || in_array($file, $orderedFiles, true)) {
        continue;
      }
      $orderedFiles[] = $file;
    }

    return $orderedFiles;
  }
}
