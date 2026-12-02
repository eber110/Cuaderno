<?php

namespace Base\Module;

/**
 * Módulo de caché con soporte para archivo y memoria.
 * 
 * Proporciona un sistema de caché con múltiples capas:
 * - Caché en memoria (runtime): Más rápido, solo dura el request actual
 * - Caché en archivo: Persistente entre requests
 * 
 * @example
 * // Guardar en caché
 * CacheModule::set('user_data', $userData, 3600); // 1 hora
 * 
 * // Obtener de caché (busca primero en memoria, luego en archivo)
 * $data = CacheModule::get('user_data');
 * 
 * // Solo caché en memoria (ultra rápido, solo este request)
 * CacheModule::setMemory('temp_data', $data);
 * 
 * // Eliminar entrada
 * CacheModule::forget('user_data');
 */
class CacheModule
{
  /**
   * Ruta del directorio de caché de archivos.
   */
  private static ?string $cachePath = null;

  /**
   * Caché en memoria (runtime).
   * Acceso más rápido, pero solo persiste durante el request.
   */
  private static array $memoryCache = [];

  /**
   * Estadísticas de uso del caché.
   */
  private static array $stats = [
    'hits' => 0,
    'misses' => 0,
    'memory_hits' => 0,
    'file_hits' => 0
  ];

  // =========================================================================
  // CACHÉ EN MEMORIA (RUNTIME)
  // =========================================================================

  /**
   * Resuelve la clave efectiva de caché incorporando el namespace opcional y el idioma activo
   * cuando el modo multiidioma (MULTILANG) está habilitado, evitando servir
   * contenido cacheado en un idioma a usuarios de otro idioma.
   *
   * @param string $key Clave original.
   * @param string $subDir Subdirectorio/namespace opcional.
   * @return string Clave con prefijo de namespace y/o locale si aplica.
   */
  public static function resolveKey(string $key, string $subDir = ''): string
  {
    $normSub = self::normalizeSubDir($subDir);
    $prefixed = $normSub !== '' ? ($normSub . ':' . $key) : $key;

    if (class_exists(LangModule::class) && LangModule::isMultilang()) {
      $loc = LangModule::getLocale();
      if (!str_starts_with($prefixed, 'i18n_' . $loc . ':')) {
        return 'i18n_' . $loc . ':' . $prefixed;
      }
    }
    return $prefixed;
  }

  /**
   * Devuelve un almacén de caché aislado para un namespace/subdirectorio específico (ej. `'views'`).
   *
   * @param string $namespace Nombre del subdirectorio bajo `Cache/`.
   * @param string|null $basePath Directorio raíz opcional del proyecto.
   * @return object Instancia con métodos get, set, has, forget, flush, remember, cleanup, getRaw, setRaw, forgetRaw y prune.
   */
  public static function store(string $namespace = '', ?string $basePath = null): object
  {
    $normNs = self::normalizeSubDir($namespace);

    return new class($normNs, $basePath) {
      private string $namespace;
      private ?string $basePath;

      public function __construct(string $namespace, ?string $basePath)
      {
        $this->namespace = $namespace;
        $this->basePath = $basePath;
      }

      public function get(string $key, mixed $default = null): mixed
      {
        return CacheModule::get($key, $default, $this->namespace, $this->basePath);
      }

      public function set(string $key, mixed $value, int $ttl = 3600): bool
      {
        return CacheModule::set($key, $value, $ttl, $this->namespace, $this->basePath);
      }

      public function has(string $key): bool
      {
        return CacheModule::has($key, $this->namespace, $this->basePath);
      }

      public function forget(string $key): bool
      {
        return CacheModule::forget($key, $this->namespace, $this->basePath);
      }

      public function flush(): int
      {
        return CacheModule::flush($this->namespace, $this->basePath);
      }

      public function remember(string $key, callable $callback, int $ttl = 3600): mixed
      {
        return CacheModule::remember($key, $callback, $ttl, $this->namespace, $this->basePath);
      }

      public function cleanup(): int
      {
        return CacheModule::cleanup($this->namespace, $this->basePath);
      }

      public function getRaw(string $key, int $ttl = 3600, string $ext = '.html'): ?string
      {
        return CacheModule::getRaw($key, $ttl, $this->namespace, $ext, $this->basePath);
      }

      public function setRaw(string $key, string $content, int $ttl = 3600, string $ext = '.html', int $maxFiles = 500): bool
      {
        return CacheModule::setRaw($key, $content, $ttl, $this->namespace, $ext, $maxFiles, $this->basePath);
      }

      public function forgetRaw(string $key, string $ext = '.html'): bool
      {
        return CacheModule::forgetRaw($key, $this->namespace, $ext, $this->basePath);
      }

      public function prune(int $ttl = 3600, int $maxFiles = 500, string $ext = '.html'): int
      {
        return CacheModule::prune($ttl, $maxFiles, $this->namespace, $ext, $this->basePath);
      }

      public function getPath(): string
      {
        return CacheModule::resolveDirectory($this->namespace, $this->basePath, false);
      }
    };
  }

  /**
   * Obtiene un valor del caché en memoria.
   * 
   * @param string $key Clave del caché.
   * @param mixed $default Valor por defecto si no existe.
   * @param string $subDir Subdirectorio/namespace opcional.
   * @return mixed Valor cacheado o el valor por defecto.
   */
  public static function getMemory(string $key, mixed $default = null, string $subDir = ''): mixed
  {
    $key = self::resolveKey($key, $subDir);
    if (!isset(self::$memoryCache[$key])) {
      return $default;
    }

    $item = self::$memoryCache[$key];

    // Verificar expiración
    if ($item['expires'] !== 0 && $item['expires'] <= time()) {
      unset(self::$memoryCache[$key]);
      return $default;
    }

    self::$stats['memory_hits']++;
    return $item['data'];
  }

  /**
   * Guarda un valor en el caché en memoria.
   * 
   * @param string $key Clave del caché.
   * @param mixed $value Valor a cachear.
   * @param int $ttl Tiempo de vida en segundos (0 = sin expiración).
   * @param string $subDir Subdirectorio/namespace opcional.
   */
  public static function setMemory(string $key, mixed $value, int $ttl = 0, string $subDir = ''): void
  {
    $key = self::resolveKey($key, $subDir);
    self::$memoryCache[$key] = [
      'expires' => $ttl > 0 ? time() + $ttl : 0,
      'data' => $value
    ];
  }

  /**
   * Verifica si existe una clave en el caché en memoria.
   * 
   * @param string $key Clave del caché.
   * @param string $subDir Subdirectorio/namespace opcional.
   * @return bool True si existe y es válido.
   */
  public static function hasMemory(string $key, string $subDir = ''): bool
  {
    return self::getMemory($key, null, $subDir) !== null;
  }

  /**
   * Elimina una entrada del caché en memoria.
   * 
   * @param string $key Clave del caché.
   * @param string $subDir Subdirectorio/namespace opcional.
   */
  public static function forgetMemory(string $key, string $subDir = ''): void
  {
    $key = self::resolveKey($key, $subDir);
    unset(self::$memoryCache[$key]);
  }

  /**
   * Limpia todo el caché en memoria.
   */
  public static function flushMemory(): void
  {
    self::$memoryCache = [];
  }

  // =========================================================================
  // CACHÉ EN ARCHIVO (PERSISTENTE)
  // =========================================================================

  /**
   * Sanitiza un nombre de subdirectorio/namespace de caché evitando traversal.
   */
  private static function normalizeSubDir(string $subDir): string
  {
    $clean = trim(str_replace(["\0", '..', '\\', '/'], '', $subDir));
    $clean = (string)preg_replace('/[^a-zA-Z0-9_-]/', '', $clean);
    if ($clean === '') {
      return '';
    }
    if (strtolower($clean) === 'views') {
      return 'Views';
    }
    return $clean;
  }

  /**
   * Normaliza una extensión de archivo de caché (ej. `.html` o `.cache`).
   */
  private static function normalizeExt(string $ext): string
  {
    $clean = preg_replace('/[^a-zA-Z0-9]/', '', ltrim(trim($ext), '.')) ?: 'cache';
    return '.' . strtolower($clean);
  }

  /**
   * Resuelve la ruta del directorio de caché (con subdirectorio opcional).
   *
   * @param string $subDir Subdirectorio/namespace opcional.
   * @param string|null $basePath Directorio raíz opcional del proyecto.
   * @param bool $create Si es true, crea el directorio si no existe.
   * @return string Ruta del directorio terminada en `/`.
   */
  public static function resolveDirectory(string $subDir = '', ?string $basePath = null, bool $create = false): string
  {
    if ($basePath !== null && trim($basePath) !== '') {
      $base = rtrim(str_replace('\\', '/', $basePath), '/') . '/Cache/';
    } else {
      if (self::$cachePath === null) {
        $root = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
        self::$cachePath = rtrim(str_replace('\\', '/', (string)$root), '/') . '/Cache/';
      }
      $base = self::$cachePath;
    }

    $normSub = self::normalizeSubDir($subDir);
    $dir = $normSub !== '' ? ($base . $normSub . '/') : $base;

    if ($create && !is_dir($dir)) {
      @mkdir($dir, 0775, true);
    }

    return $dir;
  }

  /**
   * Obtiene la ruta del directorio de caché raíz.
   * 
   * @return string Ruta del directorio de caché.
   */
  private static function getCachePath(): string
  {
    return self::resolveDirectory('', null, true);
  }

  /**
   * Genera el nombre de archivo para una clave serializada.
   * 
   * @param string $key Clave del caché.
   * @param string $subDir Subdirectorio/namespace opcional.
   * @param string|null $basePath Directorio raíz opcional.
   * @param bool $create Si debe crear el directorio destino.
   * @return string Ruta completa del archivo.
   */
  private static function getFilename(string $key, string $subDir = '', ?string $basePath = null, bool $create = false): string
  {
    $resolvedKey = self::resolveKey($key, $subDir);
    return self::resolveDirectory($subDir, $basePath, $create) . md5($resolvedKey) . '.cache';
  }

  /**
   * Genera la ruta de archivo para caché raw (ej. HTML de vistas).
   */
  private static function getRawFilename(
    string $key,
    string $subDir = '',
    string $ext = '.html',
    ?string $basePath = null,
    bool $create = false
  ): string {
    $resolvedKey = self::resolveKey($key, $subDir);
    $activeLoc = function_exists('locale')
      ? (string)locale()
      : (defined('LANG_DEFAULT') ? (string)LANG_DEFAULT : '');
    $locPrefix = $activeLoc !== '' ? (preg_replace('/[^a-zA-Z0-9_-]/', '', $activeLoc) . '_') : '';

    return self::resolveDirectory($subDir, $basePath, $create)
      . $locPrefix
      . md5($resolvedKey)
      . self::normalizeExt($ext);
  }

  /**
   * Obtiene un valor del caché (busca en memoria primero, luego en archivo).
   * 
   * @param string $key Clave del caché.
   * @param mixed $default Valor por defecto si no existe o expiró.
   * @param string $subDir Subdirectorio/namespace opcional.
   * @param string|null $basePath Directorio raíz opcional.
   * @return mixed Valor cacheado o el valor por defecto.
   */
  public static function get(string $key, mixed $default = null, string $subDir = '', ?string $basePath = null): mixed
  {
    // Verificar caché deshabilitado
    if (defined('USE_CACHE') && !USE_CACHE) {
      self::$stats['misses']++;
      return $default;
    }

    // Primero buscar en memoria (más rápido)
    $memoryValue = self::getMemory($key, null, $subDir);
    if ($memoryValue !== null) {
      self::$stats['hits']++;
      return $memoryValue;
    }

    // Luego buscar en archivo
    $filename = self::getFilename($key, $subDir, $basePath, false);

    if (!file_exists($filename)) {
      self::$stats['misses']++;
      return $default;
    }

    $content = @unserialize((string)file_get_contents($filename), ['allowed_classes' => false]);

    if ($content === false) {
      @unlink($filename);
      self::$stats['misses']++;
      return $default;
    }

    // Verificar expiración
    if ($content['expires'] !== 0 && $content['expires'] <= time()) {
      @unlink($filename);
      self::$stats['misses']++;
      return $default;
    }

    // Guardar en memoria para acceso más rápido en el mismo request
    $remTtl = $content['expires'] === 0 ? 0 : max(1, $content['expires'] - time());
    self::setMemory($key, $content['data'], $remTtl, $subDir);

    self::$stats['hits']++;
    self::$stats['file_hits']++;
    return $content['data'];
  }

  /**
   * Guarda un valor en el caché (memoria y archivo).
   * 
   * @param string $key Clave del caché.
   * @param mixed $value Valor a cachear.
   * @param int $ttl Tiempo de vida en segundos (0 = sin expiración).
   * @param string $subDir Subdirectorio/namespace opcional.
   * @param string|null $basePath Directorio raíz opcional.
   * @return bool True si se guardó correctamente.
   */
  public static function set(string $key, mixed $value, int $ttl = 3600, string $subDir = '', ?string $basePath = null): bool
  {
    // Siempre guardar en memoria
    self::setMemory($key, $value, $ttl, $subDir);

    // Verificar caché deshabilitado para archivos
    if (defined('USE_CACHE') && !USE_CACHE) {
      return true;
    }

    $content = [
      'expires' => $ttl > 0 ? time() + $ttl : 0,
      'data' => $value
    ];

    return file_put_contents(
      self::getFilename($key, $subDir, $basePath, true),
      serialize($content),
      LOCK_EX
    ) !== false;
  }

  /**
   * Verifica si existe una clave en el caché y no ha expirado.
   * 
   * @param string $key Clave del caché.
   * @param string $subDir Subdirectorio/namespace opcional.
   * @param string|null $basePath Directorio raíz opcional.
   * @return bool True si existe y es válido.
   */
  public static function has(string $key, string $subDir = '', ?string $basePath = null): bool
  {
    return self::get($key, null, $subDir, $basePath) !== null;
  }

  /**
   * Elimina una entrada del caché (memoria y archivo).
   * 
   * @param string $key Clave del caché.
   * @param string $subDir Subdirectorio/namespace opcional.
   * @param string|null $basePath Directorio raíz opcional.
   * @return bool True si se eliminó de archivo correctamente.
   */
  public static function forget(string $key, string $subDir = '', ?string $basePath = null): bool
  {
    // Eliminar de memoria
    self::forgetMemory($key, $subDir);

    // Eliminar de archivo
    $filename = self::getFilename($key, $subDir, $basePath, false);

    if (file_exists($filename)) {
      return @unlink($filename);
    }

    return false;
  }

  /**
   * Limpia todo el caché (memoria y archivos) de un namespace o raíz.
   * 
   * @param string $subDir Subdirectorio/namespace opcional.
   * @param string|null $basePath Directorio raíz opcional.
   * @return int Número de archivos eliminados.
   */
  public static function flush(string $subDir = '', ?string $basePath = null): int
  {
    // Limpiar memoria
    self::flushMemory();

    // Limpiar archivos
    $path = self::resolveDirectory($subDir, $basePath, false);
    if (!is_dir($path)) {
      return 0;
    }
    $count = 0;

    $files = glob($path . '*.cache') ?: [];
    foreach ($files as $file) {
      if (@unlink($file)) {
        $count++;
      }
    }

    $htmlFiles = glob($path . '*.html') ?: [];
    foreach ($htmlFiles as $file) {
      if (@unlink($file)) {
        $count++;
      }
    }

    return $count;
  }

  /**
   * Obtiene o crea un valor en caché.
   * 
   * @param string $key Clave del caché.
   * @param callable $callback Función para generar el valor.
   * @param int $ttl Tiempo de vida en segundos.
   * @param string $subDir Subdirectorio/namespace opcional.
   * @param string|null $basePath Directorio raíz opcional.
   * @return mixed Valor del caché o generado.
   */
  public static function remember(string $key, callable $callback, int $ttl = 3600, string $subDir = '', ?string $basePath = null): mixed
  {
    $value = self::get($key, null, $subDir, $basePath);

    if ($value !== null) {
      return $value;
    }

    $value = $callback();
    self::set($key, $value, $ttl, $subDir, $basePath);

    return $value;
  }

  /**
   * Obtiene contenido raw (ej. HTML pre-renderizado) desde caché de archivos.
   *
   * @param string $key Clave del caché.
   * @param int $ttl Tiempo de vida máximo en segundos (0 = sin expiración).
   * @param string $subDir Subdirectorio/namespace (ej. `'views'`).
   * @param string $ext Extensión del archivo raw (por defecto `.html`).
   * @param string|null $basePath Directorio raíz opcional.
   * @return string|null Contenido raw vigente o null si no existe/expiró.
   */
  public static function getRaw(
    string $key,
    int $ttl = 3600,
    string $subDir = '',
    string $ext = '.html',
    ?string $basePath = null
  ): ?string {
    if (defined('USE_CACHE') && !USE_CACHE) {
      self::$stats['misses']++;
      return null;
    }

    $filename = self::getRawFilename($key, $subDir, $ext, $basePath, false);
    if (!is_file($filename)) {
      self::$stats['misses']++;
      return null;
    }

    if ($ttl > 0 && (time() - (int)@filemtime($filename)) >= $ttl) {
      @unlink($filename);
      self::$stats['misses']++;
      return null;
    }

    $raw = @file_get_contents($filename);
    if ($raw === false || $raw === '') {
      self::$stats['misses']++;
      return null;
    }

    self::$stats['hits']++;
    self::$stats['file_hits']++;
    return $raw;
  }

  /**
   * Almacena contenido raw (ej. HTML de vista) aplicando poda previa para evitar agotamiento de disco.
   *
   * @param string $key Clave del caché.
   * @param string $content Contenido raw a guardar.
   * @param int $ttl Tiempo de vida en segundos.
   * @param string $subDir Subdirectorio/namespace (ej. `'views'`).
   * @param string $ext Extensión del archivo (por defecto `.html`).
   * @param int $maxFiles Límite máximo de archivos permitidos en el namespace.
   * @param string|null $basePath Directorio raíz opcional.
   * @return bool True si se persistió correctamente.
   */
  public static function setRaw(
    string $key,
    string $content,
    int $ttl = 3600,
    string $subDir = '',
    string $ext = '.html',
    int $maxFiles = 500,
    ?string $basePath = null
  ): bool {
    if (defined('USE_CACHE') && !USE_CACHE) {
      return true;
    }

    if ($content === '') {
      return false;
    }

    self::prune($ttl, $maxFiles, $subDir, $ext, $basePath);
    $filename = self::getRawFilename($key, $subDir, $ext, $basePath, true);
    return @file_put_contents($filename, $content, LOCK_EX) !== false;
  }

  /**
   * Elimina una entrada raw específica del caché en disco.
   *
   * @param string $key Clave del caché.
   * @param string $subDir Subdirectorio/namespace.
   * @param string $ext Extensión del archivo.
   * @param string|null $basePath Directorio raíz opcional.
   * @return bool True si el archivo existía y fue eliminado.
   */
  public static function forgetRaw(
    string $key,
    string $subDir = '',
    string $ext = '.html',
    ?string $basePath = null
  ): bool {
    $filename = self::getRawFilename($key, $subDir, $ext, $basePath, false);
    if (is_file($filename)) {
      return @unlink($filename);
    }
    return false;
  }

  /**
   * Poda archivos expirados y aplica un límite máximo por antigüedad para prevenir agotamiento de disco.
   *
   * @param int $ttl Tiempo máximo de vigencia en segundos.
   * @param int $maxFiles Cantidad máxima de archivos conservados.
   * @param string $subDir Subdirectorio/namespace (ej. `'views'`).
   * @param string $ext Extensión de los archivos a podar.
   * @param string|null $basePath Directorio raíz opcional.
   * @return int Cantidad de archivos eliminados.
   */
  public static function prune(
    int $ttl = 3600,
    int $maxFiles = 500,
    string $subDir = '',
    string $ext = '.html',
    ?string $basePath = null
  ): int {
    $dir = self::resolveDirectory($subDir, $basePath, false);
    if (!is_dir($dir)) {
      return 0;
    }

    $files = glob($dir . '*' . self::normalizeExt($ext));
    if (!is_array($files) || empty($files)) {
      return 0;
    }

    $now = time();
    $maxAge = max($ttl, 3600);
    $remaining = [];
    $deleted = 0;

    foreach ($files as $file) {
      $mtime = (int)@filemtime($file);
      if ($mtime <= 0 || ($now - $mtime) >= $maxAge) {
        if (@unlink($file)) {
          $deleted++;
        }
      } else {
        $remaining[$file] = $mtime;
      }
    }

    if ($maxFiles > 0 && count($remaining) >= $maxFiles) {
      asort($remaining, SORT_NUMERIC);
      $excess = count($remaining) - $maxFiles + 1;
      foreach (array_keys($remaining) as $oldFile) {
        if ($excess <= 0) {
          break;
        }
        if (@unlink($oldFile)) {
          $deleted++;
        }
        $excess--;
      }
    }

    return $deleted;
  }

  /**
   * Obtiene las estadísticas del caché.
   * 
   * @return array Estadísticas de uso.
   */
  public static function getStats(): array
  {
    $total = self::$stats['hits'] + self::$stats['misses'];
    $hitRate = $total > 0 ? round((self::$stats['hits'] / $total) * 100, 2) : 0;

    return array_merge(self::$stats, [
      'total_requests' => $total,
      'hit_rate' => $hitRate . '%',
      'memory_cache_size' => count(self::$memoryCache)
    ]);
  }

  /**
   * Limpia entradas expiradas del caché de archivos.
   * 
   * @param string $subDir Subdirectorio/namespace opcional.
   * @param string|null $basePath Directorio raíz opcional.
   * @return int Número de archivos expirados eliminados.
   */
  public static function cleanup(string $subDir = '', ?string $basePath = null): int
  {
    $path = self::resolveDirectory($subDir, $basePath, false);
    if (!is_dir($path)) {
      return 0;
    }
    $count = 0;

    $files = glob($path . '*.cache') ?: [];

    foreach ($files as $file) {
      $content = @unserialize((string)file_get_contents($file), ['allowed_classes' => false]);

      if ($content === false) {
        @unlink($file);
        $count++;
        continue;
      }

      if ($content['expires'] !== 0 && $content['expires'] <= time()) {
        @unlink($file);
        $count++;
      }
    }

    return $count;
  }
}
