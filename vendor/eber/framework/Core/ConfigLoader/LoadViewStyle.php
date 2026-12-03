<?php

namespace Core\ConfigLoader;

use Base\Module\Security\ConfigVault;
use Base\Module\SecurityModule;

/**
 * Cargador y optimizador de hojas de estilo, fuentes, scripts y librerías en vistas.
 *
 * En producción aprovecha el manifiesto precompilado `Cache/assets-manifest.php` (cacheado por OPcache)
 * para evitar escaneos `scandir()`, lecturas de `composer.json` y parsing de módulos ES por petición.
 */
class LoadViewStyle
{
  /**
   * Ruta relativa del manifiesto de assets precalculado para OPcache.
   */
  public const ASSETS_MANIFEST_REL = 'Cache/assets-manifest.php';

  /**
   * Estado forzado de inyección inline para CSS (true/false) o null si debe resolverse por entorno.
   */
  private static ?bool $forceInlineCss = null;

  /**
   * Estado forzado de inyección inline para el cargador JS modular (true/false) o null si se resuelve por entorno.
   */
  private static ?bool $forceInlineJsLoader = null;

  /**
   * Caché en memoria para almacenar el contenido de archivos CSS y evitar lecturas repetidas de disco.
   *
   * @var array<string, string>
   */
  private static array $cssCache = [];

  /**
   * Caché estática por ruta raíz para determinar si corresponde al repositorio 'eber/framework'.
   *
   * @var array<string, bool>
   */
  private static array $frameworkRepoCache = [];

  /**
   * Caché estática por ruta raíz del manifiesto cargado desde Cache/assets-manifest.php.
   *
   * @var array<string, array<string, mixed>|false>
   */
  private static array $manifestCache = [];

  /**
   * Define o anula el comportamiento de inyección inline de CSS para la petición actual.
   *
   * @param bool|null $status True para forzar inline, false para forzar <link>, null para resolver por entorno (.env)
   */
  public static function setInlineCss(?bool $status): void
  {
    self::$forceInlineCss = $status;
  }

  /**
   * Determina si se debe usar CSS inline basándose en la siguiente prioridad:
   * 1. Decisión local explícita del controlador ($forceInlineCss !== null)
   * 2. Constante global CSS_INLINE
   * 3. Variable de entorno $_ENV['CSS_INLINE']
   * 4. Fallback: false (usa <link>)
   *
   * @return bool
   */
  public static function isInlineCss(): bool
  {
    if (self::$forceInlineCss !== null) {
      return self::$forceInlineCss;
    }

    if (defined('CSS_INLINE')) {
      return (bool) CSS_INLINE;
    }

    return filter_var($_ENV['CSS_INLINE'] ?? false, FILTER_VALIDATE_BOOLEAN);
  }

  /**
   * Define o anula la inyección inline del arrancador JS modular para la petición actual.
   *
   * @param bool|null $status True para forzar inline, false para forzar loader.js externo, null para resolver por entorno (.env)
   */
  public static function setInlineJsLoader(?bool $status): void
  {
    self::$forceInlineJsLoader = $status;
  }

  /**
   * Determina si se debe inyectar el arrancador JS modular inline en <head> basándose en:
   * 1. Decisión local explícita ($forceInlineJsLoader !== null)
   * 2. Constante global JS_INLINE_LOADER
   * 3. Variables de entorno JS_INLINE_LOADER ($_ENV / $_SERVER / getenv)
   * 4. Fallback: true (activo por defecto)
   *
   * @return bool
   */
  public static function isInlineJsLoader(): bool
  {
    if (self::$forceInlineJsLoader !== null) {
      return self::$forceInlineJsLoader;
    }

    if (defined('JS_INLINE_LOADER')) {
      return (bool) JS_INLINE_LOADER;
    }

    $raw = $_ENV['JS_INLINE_LOADER']
      ?? $_SERVER['JS_INLINE_LOADER']
      ?? (getenv('JS_INLINE_LOADER') !== false ? getenv('JS_INLINE_LOADER') : null);

    if ($raw !== null && trim((string)$raw) !== '') {
      return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    return true;
  }

  /**
   * Determina de forma estática y cacheada si una ruta corresponde al repositorio 'eber/framework'.
   *
   * @param string|null $rootPath Ruta raíz opcional (por defecto ROOT_PATH).
   * @return bool
   */
  public static function isFrameworkRepoStatic(?string $rootPath = null): bool
  {
    $root = $rootPath !== null
      ? rtrim(str_replace('\\', '/', $rootPath), '/')
      : (defined('ROOT_PATH') ? rtrim(str_replace('\\', '/', (string)ROOT_PATH), '/') : '');

    if ($root === '') {
      return false;
    }

    if (isset(self::$frameworkRepoCache[$root])) {
      return self::$frameworkRepoCache[$root];
    }

    $composerPath = $root . '/composer.json';
    if (!is_file($composerPath)) {
      return self::$frameworkRepoCache[$root] = false;
    }

    $data = json_decode((string)@file_get_contents($composerPath), true);
    return self::$frameworkRepoCache[$root] = is_array($data) && (($data['name'] ?? '') === 'eber/framework');
  }

  /**
   * Reinicia las cachés estáticas internas (útil en testing).
   */
  public static function resetCaches(): void
  {
    self::$frameworkRepoCache = [];
    self::$manifestCache = [];
    self::$cssCache = [];
  }

  /**
   * Determina si ROOT_PATH corresponde al repositorio del framework ('eber/framework').
   */
  private function isFrameworkRepo(): bool
  {
    return self::isFrameworkRepoStatic();
  }

  /**
   * Obtiene el manifiesto `Cache/assets-manifest.php` si existe, es válido y el entorno está en producción.
   *
   * @return array<string, mixed>|null
   */
  public function getAssetsManifest(): ?array
  {
    $isProduction = class_exists(SecurityModule::class)
      ? SecurityModule::isProduction()
      : (defined('ENVIRONMENT') && ENVIRONMENT === 'production');

    $useCache = !defined('USE_CACHE') || USE_CACHE;
    if (!$isProduction || !$useCache) {
      return null;
    }

    $root = defined('ROOT_PATH') ? rtrim(str_replace('\\', '/', (string)ROOT_PATH), '/') : '';
    if ($root === '') {
      return null;
    }

    if (array_key_exists($root, self::$manifestCache)) {
      return self::$manifestCache[$root] === false ? null : self::$manifestCache[$root];
    }

    $manifestFile = $root . '/' . self::ASSETS_MANIFEST_REL;
    if (!is_file($manifestFile)) {
      self::$manifestCache[$root] = false;
      return null;
    }

    $loaded = require $manifestFile;
    if (!is_array($loaded) || ($loaded['version'] ?? 0) !== 1) {
      self::$manifestCache[$root] = false;
      return null;
    }

    if (isset($loaded['is_framework_repo'])) {
      self::$frameworkRepoCache[$root] = (bool)$loaded['is_framework_repo'];
    }

    self::$manifestCache[$root] = $loaded;
    return $loaded;
  }

  /**
   * Genera y escribe `Cache/assets-manifest.php` con metadatos precalculados de CSS, JS,
   * fuentes y librerías para proyectos derivados (respeta la guardia de `eber/framework`).
   *
   * @param string|null $basePath Ruta raíz del proyecto derivado.
   * @return array{written: bool, path: ?string, reason?: string, manifest?: array<string, mixed>}
   */
  public static function generateAssetsManifest(?string $basePath = null): array
  {
    $root = $basePath !== null
      ? rtrim(str_replace('\\', '/', $basePath), '/')
      : (defined('ROOT_PATH') ? rtrim(str_replace('\\', '/', (string)ROOT_PATH), '/') : str_replace('\\', '/', (string)getcwd()));

    if ($root === '' || self::isFrameworkRepoStatic($root)) {
      return ['written' => false, 'path' => null, 'reason' => 'framework_repo'];
    }

    $instance = new self();
    $manifest = [
      'version' => 1,
      'generated_at' => time(),
      'is_framework_repo' => false,
      'min_css' => self::scanAssetFilesMeta($root . '/App/Public/Min/Css', 'css'),
      'min_js' => self::scanAssetFilesMeta($root . '/App/Public/Min/Js', 'js'),
      'js_load' => self::scanAssetFilesMeta($root . '/App/Rsc/JsLoad', 'js'),
      'fonts' => self::buildFontsManifest($root, $instance),
      'js_config' => self::buildJsConfigManifest($root),
      'libraries_config' => self::buildLibrariesConfigManifest($root),
      'libraries' => self::buildLibrariesManifest($root, $instance),
    ];

    $manifestPath = $root . '/' . self::ASSETS_MANIFEST_REL;
    $cacheDir = dirname($manifestPath);
    if (!is_dir($cacheDir)) {
      @mkdir($cacheDir, 0755, true);
    }

    $php = "<?php\n\n"
      . "/**\n * Manifiesto precompilado de assets para OPcache.\n * Generado automáticamente por MinJsCss / BuildConfig.\n */\n"
      . "return " . var_export($manifest, true) . ";\n";

    if (@file_put_contents($manifestPath, $php, LOCK_EX) === false) {
      return ['written' => false, 'path' => $manifestPath, 'reason' => 'write_failed'];
    }

    if (function_exists('opcache_invalidate')) {
      @opcache_invalidate($manifestPath, true);
    }
    unset(self::$manifestCache[$root]);

    return ['written' => true, 'path' => $manifestPath, 'manifest' => $manifest];
  }

  /**
   * Escanea archivos de un directorio filtrando por extensión y extrae mtime y hash.
   *
   * @return array<int, array{file: string, mtime: int, hash: string}>
   */
  private static function scanAssetFilesMeta(string $dir, string $expectedExt): array
  {
    if (!is_dir($dir)) {
      return [];
    }
    $entries = @scandir($dir);
    if (!is_array($entries)) {
      return [];
    }
    $items = [];
    foreach ($entries as $entry) {
      if ($entry === '.' || $entry === '..') {
        continue;
      }
      $full = $dir . '/' . $entry;
      if (!is_file($full) || strtolower(pathinfo($entry, PATHINFO_EXTENSION)) !== $expectedExt) {
        continue;
      }
      $items[] = [
        'file' => $entry,
        'mtime' => (int)@filemtime($full),
        'hash' => (string)@md5_file($full),
      ];
    }
    return $items;
  }

  /**
   * Construye la sección de fuentes precargables para el manifiesto.
   *
   * @return array{mtime: int, items: array<int, array{url: string, mime: string}>}
   */
  private static function buildFontsManifest(string $root, self $instance): array
  {
    $jsonFile = $root . '/App/Config/preloadFonts.json';
    if (!is_file($jsonFile)) {
      return ['mtime' => 0, 'items' => []];
    }

    $decoded = json_decode((string)@file_get_contents($jsonFile), true);
    if (!is_array($decoded)) {
      return ['mtime' => (int)@filemtime($jsonFile), 'items' => []];
    }

    $items = [];
    foreach ($decoded as $fontUrl) {
      if (!is_string($fontUrl) || $fontUrl === '') {
        continue;
      }
      $fontPathClean = '/' . ltrim((string)parse_url($fontUrl, PHP_URL_PATH), '/');
      if (is_file($root . $fontPathClean)) {
        $items[] = [
          'url' => ltrim($fontPathClean, '/'),
          'mime' => $instance->getFontMimeType($fontPathClean),
        ];
      }
    }

    return [
      'mtime' => (int)@filemtime($jsonFile),
      'items' => $items,
    ];
  }

  /**
   * Construye la sección de jsConfig.json para el manifiesto.
   *
   * @return array<string, mixed>|null
   */
  private static function buildJsConfigManifest(string $root): ?array
  {
    $jsConfigFile = $root . '/jsConfig.json';
    if (!is_file($jsConfigFile)) {
      return null;
    }
    $decoded = json_decode((string)@file_get_contents($jsConfigFile), true);
    if (!is_array($decoded)) {
      return null;
    }
    return [
      'mtime' => (int)@filemtime($jsConfigFile),
      'hash' => (string)@md5_file($jsConfigFile),
      'data' => $decoded,
    ];
  }

  /**
   * Construye la sección de loadLibraryJsConfiguration.php para el manifiesto.
   *
   * @return array<string, mixed>|null
   */
  private static function buildLibrariesConfigManifest(string $root): ?array
  {
    $libConfigFile = $root . '/App/Config/loadLibraryJsConfiguration.php';
    if (!is_file($libConfigFile)) {
      return null;
    }
    $loaded = require $libConfigFile;
    if (!is_array($loaded)) {
      return null;
    }
    return [
      'mtime' => (int)@filemtime($libConfigFile),
      'items' => $loaded,
    ];
  }

  /**
   * Precalcula metadatos de librerías CSS/JS (incluyendo detección de ES Modules e imports relativos).
   *
   * @return array<string, array<string, mixed>>
   */
  private static function buildLibrariesManifest(string $root, self $instance): array
  {
    $libraries = [];
    $baseDirs = [
      'App/Rsc/Library' => $root . '/App/Rsc/Library',
      'App/Rcs/Library' => $root . '/App/Rcs/Library',
    ];

    foreach ($baseDirs as $urlRel => $fsBase) {
      if (!is_dir($fsBase)) {
        continue;
      }
      $entries = @scandir($fsBase);
      if (!is_array($entries)) {
        continue;
      }

      foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..' || isset($libraries[$entry])) {
          continue;
        }
        $fullEntry = $fsBase . '/' . $entry;
        if (is_dir($fullEntry)) {
          $subFiles = $instance->getDirectoryFiles($fullEntry);
          $cssFiles = [];
          $jsFiles = [];

          foreach ($subFiles as $sf) {
            $sfPath = $fullEntry . '/' . $sf;
            if (!is_file($sfPath)) {
              continue;
            }
            $ext = strtolower(pathinfo($sf, PATHINFO_EXTENSION));
            if ($ext === 'css') {
              $cssFiles[] = $sf;
            } elseif ($ext === 'js') {
              $jsFiles[] = $sf;
            }
          }

          $cssMeta = [];
          foreach ($instance->resolveLibraryCssFiles($cssFiles) as $cssName) {
            $cssPath = $fullEntry . '/' . $cssName;
            $cssMeta[] = [
              'file' => $cssName,
              'mtime' => (int)@filemtime($cssPath),
              'hash' => (string)@md5_file($cssPath),
            ];
          }

          $orderedJs = $instance->resolveLibraryJsOrder($entry, $fullEntry, $jsFiles);
          $jsInjectMeta = [];
          foreach ($orderedJs as $jsName) {
            $jsPath = $fullEntry . '/' . $jsName;
            $jsInjectMeta[] = [
              'file' => $jsName,
              'mtime' => (int)@filemtime($jsPath),
              'hash' => (string)@md5_file($jsPath),
              'is_es_module' => $instance->isEsModuleFile($jsPath),
              'has_relative_imports' => $instance->hasRelativeImports($jsPath),
            ];
          }

          $libraries[$entry] = [
            'type' => 'dir',
            'url_base' => $urlRel . '/' . $entry . '/',
            'css' => $cssMeta,
            'js_to_inject' => $jsInjectMeta,
          ];
        } elseif (is_file($fullEntry) && strtolower(pathinfo($entry, PATHINFO_EXTENSION)) === 'js') {
          $keyNoExt = pathinfo($entry, PATHINFO_FILENAME);
          $fileMeta = [
            'type' => 'file',
            'url_base' => $urlRel . '/',
            'file' => $entry,
            'mtime' => (int)@filemtime($fullEntry),
            'hash' => (string)@md5_file($fullEntry),
            'is_es_module' => $instance->isEsModuleFile($fullEntry),
            'has_relative_imports' => $instance->hasRelativeImports($fullEntry),
          ];
          $libraries[$entry] = $fileMeta;
          if (!isset($libraries[$keyNoExt])) {
            $libraries[$keyNoExt] = $fileMeta;
          }
        }
      }
    }

    return $libraries;
  }

  /**
   * Filtra los archivos CSS de una librería priorizando versiones `.min.css` sobre su fuente sin minificar.
   *
   * @param array<int, string> $cssFiles Lista de archivos .css encontrados.
   * @return array<int, string>
   */
  private function resolveLibraryCssFiles(array $cssFiles): array
  {
    $minBases = [];
    foreach ($cssFiles as $css) {
      $lower = strtolower($css);
      if (str_ends_with($lower, '.min.css')) {
        $minBases[substr($lower, 0, -8)] = true;
      }
    }

    if (empty($minBases)) {
      return $cssFiles;
    }

    $resolved = [];
    foreach ($cssFiles as $css) {
      $lower = strtolower($css);
      if (!str_ends_with($lower, '.min.css') && str_ends_with($lower, '.css')) {
        $base = substr($lower, 0, -4);
        if (isset($minBases[$base])) {
          continue;
        }
      }
      $resolved[] = $css;
    }

    return $resolved;
  }

  /**
   * Ordena y filtra los archivos JS de una librería aplicando detección de entry-point ES Module.
   * Si un entry-point con imports relativos tiene su bundle hermano `<nombre>.min.js`, lo prioriza.
   *
   * @param string $ruteClean Nombre de la librería.
   * @param string $libDir Ruta física del directorio.
   * @param array<int, string> $jsFiles Lista de archivos .js encontrados.
   * @return array<int, string>
   */
  private function resolveLibraryJsOrder(string $ruteClean, string $libDir, array $jsFiles): array
  {
    $entryFile = null;
    $ruteLower = strtolower($ruteClean);
    foreach ($jsFiles as $js) {
      $jsLower = strtolower($js);
      if (str_ends_with($jsLower, '.min.js')) {
        continue;
      }
      $fileBase = strtolower(pathinfo($js, PATHINFO_FILENAME));
      if ($fileBase === $ruteLower || $fileBase === 'index' || $fileBase === 'main' || str_starts_with($fileBase, $ruteLower . '.')) {
        $entryFile = $js;
        break;
      }
    }

    $isEntryModule = ($entryFile !== null) ? $this->isEsModuleFile($libDir . '/' . $entryFile) : false;
    $hasRelativeImports = $isEntryModule && $this->hasRelativeImports($libDir . '/' . $entryFile);

    if ($hasRelativeImports && $entryFile !== null) {
      $minExpected = strtolower(pathinfo($entryFile, PATHINFO_FILENAME)) . '.min.js';
      foreach ($jsFiles as $js) {
        if (strtolower($js) === $minExpected) {
          $minPath = $libDir . '/' . $js;
          if (is_file($minPath) && (int)@filesize($minPath) > 0) {
            return [$js];
          }
        }
      }
      return [$entryFile];
    }

    usort($jsFiles, static function (string $a, string $b) use ($ruteLower): int {
      $aLower = strtolower($a);
      $bLower = strtolower($b);

      $aIsCore = (strpos($aLower, $ruteLower) !== false || strpos($aLower, 'core') !== false || strpos($aLower, 'main') !== false || strpos($aLower, 'index') !== false);
      $bIsCore = (strpos($bLower, $ruteLower) !== false || strpos($bLower, 'core') !== false || strpos($bLower, 'main') !== false || strpos($bLower, 'index') !== false);

      if ($aIsCore && !$bIsCore) return -1;
      if (!$aIsCore && $bIsCore) return 1;
      return strcmp($aLower, $bLower);
    });

    return $jsFiles;
  }

  /**
   * Convierte una ruta de filesystem a una URL relativa.
   */
  private function fsPathToUrl(string $fsPath): string
  {
    $normalizedFs = str_replace('\\', '/', $fsPath);
    $normalizedRoot = str_replace('\\', '/', defined('ROOT_PATH') ? ROOT_PATH : '');
    if ($normalizedRoot !== '' && stripos($normalizedFs, $normalizedRoot) === 0) {
      return substr($normalizedFs, strlen($normalizedRoot));
    }
    return str_ireplace($normalizedRoot, '', $normalizedFs);
  }

  private function getDirectoryFiles($dir)
  {
    if (!is_dir($dir)) {
      return [];
    }
    $files = array_diff(scandir($dir), ['.', '..']);
    return array_values($files);
  }

  private function getFontMimeType($file)
  {
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $mimeTypes = [
      'woff2' => 'font/woff2',
      'woff' => 'font/woff',
      'ttf' => 'font/ttf',
      'otf' => 'font/otf',
      'eot' => 'application/vnd.ms-fontobject'
    ];
    return $mimeTypes[$ext] ?? 'font/woff2';
  }

  /**
   * Verifica si un archivo JavaScript contiene sintaxis de módulos ES (import / export).
   */
  private function isEsModuleFile(string $filePath): bool
  {
    if (!file_exists($filePath) || !is_file($filePath)) {
      return false;
    }
    $chunk = file_get_contents($filePath, false, null, 0, 8192);
    if ($chunk === false) {
      return false;
    }
    return (bool) preg_match('/^\s*(import\s+[\w*{}\s,]+from\s+[\x22\x27]|import\s+[\x22\x27]|import\s*\(|export\s+(default|function|const|let|var|class|async|\{))/m', $chunk);
  }

  /**
   * Verifica si un archivo JavaScript importa dependencias relativas locales (./ o ../).
   */
  private function hasRelativeImports(string $filePath): bool
  {
    if (!file_exists($filePath) || !is_file($filePath)) {
      return false;
    }
    $chunk = file_get_contents($filePath, false, null, 0, 8192);
    if ($chunk === false) {
      return false;
    }
    return (bool) preg_match('/^\s*import\s+.*[\x22\x27]\.\.?\//m', $chunk);
  }

  /**
   * Precarga automáticamente las fuentes personalizadas activas detectadas por JIT
   * desde Cache/assets-manifest.php (en producción) o App/Config/preloadFonts.json.
   *
   * @param string|null $configPath Ruta opcional personalizada al archivo JSON
   */
  public function ruteFont(?string $configPath = null): void
  {
    if ($configPath === null) {
      $manifest = $this->getAssetsManifest();
      if ($manifest !== null && isset($manifest['fonts']['items']) && is_array($manifest['fonts']['items'])) {
        $items = $manifest['fonts']['items'];
        if (empty($items)) {
          return;
        }
        foreach ($items as $item) {
          print '<link rel="preload" href="' . DOMAIN . ltrim((string)$item['url'], '/') . '" as="font" type="' . (string)$item['mime'] . '" crossorigin>';
        }
        $this->printFontsLoadedScript();
        return;
      }
    }

    $jsonFile = $configPath ?? (ROOT_PATH . '/App/Config/preloadFonts.json');

    if (!file_exists($jsonFile)) {
      return;
    }

    $content = file_get_contents($jsonFile);
    $fonts = json_decode($content, true);

    if (!is_array($fonts) || empty($fonts)) {
      return;
    }

    $preloadedCount = 0;
    foreach ($fonts as $fontUrl) {
      $fontPathClean = '/' . ltrim((string)parse_url($fontUrl, PHP_URL_PATH), '/');
      $fullPath = ROOT_PATH . $fontPathClean;
      if (file_exists($fullPath)) {
        $mimeType = $this->getFontMimeType($fontPathClean);
        print '<link rel="preload" href="' . DOMAIN . ltrim($fontPathClean, '/') . '" as="font" type="' . $mimeType . '" crossorigin>';
        $preloadedCount++;
      }
    }

    if ($preloadedCount > 0) {
      $this->printFontsLoadedScript();
    }
  }

  /**
   * Imprime el script que marca `fonts-loaded` cuando document.fonts resuelve.
   */
  private function printFontsLoadedScript(): void
  {
    print "<script>\n";
    print "if ('fonts' in document) {\n";
    print "  document.fonts.ready.then(function() {\n";
    print "    document.documentElement.classList.add('fonts-loaded');\n";
    print "  });\n";
    print "}\n";
    print "</script>\n";
  }

  public function ruteCss($ruteCss, $param = '')
  {
    $normInput = rtrim(str_replace('\\', '/', (string)$ruteCss), '/');
    $defaultMinCss = rtrim(str_replace('\\', '/', defined('ROOT_PATH') ? ROOT_PATH : ''), '/') . '/App/Public/Min/Css';
    if ($normInput === $defaultMinCss) {
      $manifest = $this->getAssetsManifest();
      if ($manifest !== null && isset($manifest['min_css']) && is_array($manifest['min_css'])) {
        foreach ($manifest['min_css'] as $entry) {
          $href = DOMAIN . 'App/Public/Min/Css/' . $entry['file'] . '?v=' . $entry['mtime'];
          print '<link rel="stylesheet" href="' . $href . '"' . ($param ? ' ' . $param : '') . '>';
        }
        return;
      }
    }

    $files = $this->getDirectoryFiles($ruteCss);
    $urlPath = $this->fsPathToUrl($ruteCss);
    foreach ($files as $file) {
      $fullFilePath = rtrim($ruteCss, '/\\') . '/' . $file;
      $v = file_exists($fullFilePath) ? '?v=' . filemtime($fullFilePath) : '';
      $href = DOMAIN . ltrim($urlPath, '/') . $file . $v;
      print '<link rel="stylesheet" href="' . $href . '"' . ($param ? ' ' . $param : '') . '>';
    }
  }

  /**
   * Inyecta el contenido de los archivos CSS directamente en una etiqueta <style> en el <head>.
   *
   * @param string $ruteCss Ruta física del directorio o archivo CSS.
   */
  public function inlineCss(string $ruteCss): void
  {
    $normInput = rtrim(str_replace('\\', '/', $ruteCss), '/');
    $defaultMinCss = rtrim(str_replace('\\', '/', defined('ROOT_PATH') ? ROOT_PATH : ''), '/') . '/App/Public/Min/Css';

    if ($normInput === $defaultMinCss) {
      $manifest = $this->getAssetsManifest();
      if ($manifest !== null && isset($manifest['min_css']) && is_array($manifest['min_css'])) {
        foreach ($manifest['min_css'] as $entry) {
          $fullFilePath = $defaultMinCss . '/' . $entry['file'];
          $this->printInlineCssFile($fullFilePath);
        }
        return;
      }
    }

    if (is_file($ruteCss)) {
      $files = [basename($ruteCss)];
      $baseDir = dirname($ruteCss);
    } elseif (is_dir($ruteCss)) {
      $files = $this->getDirectoryFiles($ruteCss);
      $baseDir = rtrim($ruteCss, '/\\');
    } else {
      return;
    }

    foreach ($files as $file) {
      if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'css') {
        continue;
      }
      $this->printInlineCssFile($baseDir . '/' . $file);
    }
  }

  /**
   * Lee (con caché estática en memoria) e imprime el bloque `<style>` para un archivo CSS.
   */
  private function printInlineCssFile(string $fullFilePath): void
  {
    if (!isset(self::$cssCache[$fullFilePath])) {
      if (!file_exists($fullFilePath)) {
        return;
      }
      $content = @file_get_contents($fullFilePath);
      self::$cssCache[$fullFilePath] = ($content !== false) ? $content : '';
    }

    $cssContent = self::$cssCache[$fullFilePath];
    if ($cssContent !== '') {
      print "<style>\n" . $cssContent . "\n</style>\n";
    }
  }

  public function ruteJs($ruteJs, $param = '')
  {
    $files = $this->getDirectoryFiles($ruteJs);
    $urlPath = $this->fsPathToUrl($ruteJs);
    foreach ($files as $file) {
      $fullFilePath = rtrim($ruteJs, '/\\') . '/' . $file;
      $v = file_exists($fullFilePath) ? '?v=' . filemtime($fullFilePath) : '';
      print '<script src="' . DOMAIN . ltrim($urlPath, '/') . $file . $v . '"' . ($param ? ' ' . $param : '') . '></script>';
    }
  }

  public function ruteStyle($rute, $param = null)
  {
    $normInput = rtrim(str_replace('\\', '/', (string)$rute), '/');
    $defaultJsLoad = rtrim(str_replace('\\', '/', defined('ROOT_PATH') ? ROOT_PATH : ''), '/') . '/App/Rsc/JsLoad';
    if ($normInput === $defaultJsLoad) {
      $manifest = $this->getAssetsManifest();
      if ($manifest !== null && isset($manifest['js_load']) && is_array($manifest['js_load'])) {
        foreach ($manifest['js_load'] as $entry) {
          $assetUrl = htmlspecialchars(DOMAIN . 'App/Rsc/JsLoad/' . $entry['file'] . '?v=' . $entry['mtime'], ENT_QUOTES, 'UTF-8');
          print '<script src="' . $assetUrl . '"' . ($param ? ' ' . $param : '') . ' fetchpriority="high"></script>';
        }
        return;
      }
    }

    $files = $this->getDirectoryFiles($rute);
    $urlPath = $this->fsPathToUrl($rute);
    $baseDir = rtrim(str_replace('\\', '/', (string)$rute), '/');

    foreach ($files as $file) {
      $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
      $fullFilePath = $baseDir . '/' . $file;
      $v = file_exists($fullFilePath) ? '?v=' . filemtime($fullFilePath) : '';
      $assetUrl = htmlspecialchars(DOMAIN . ltrim($urlPath, '/') . $file . $v, ENT_QUOTES, 'UTF-8');

      if ($extension === 'css') {
        $tag = '<link rel="stylesheet" href="' . $assetUrl . '"' .
          ($param ? ' ' . $param : '') . ' fetchpriority="high">';
        print $tag;
      } elseif ($extension === 'js') {
        $tag = '<script src="' . $assetUrl . '"' .
          ($param ? ' ' . $param : '') . ' fetchpriority="high"></script>';
        print $tag;
      }
    }
  }

  /**
   * Publica un recurso estático (archivo o directorio) desde carpetas internas (vendor/Resources)
   * hacia App/Rsc/ para que sea accesible vía HTTP sin exponer /vendor/ ni /Resources/.
   */
  private function publishToPublicRsc(string $source, string $dest): bool
  {
    if (is_file($source)) {
      $parent = dirname($dest);
      if (!is_dir($parent)) {
        @mkdir($parent, 0755, true);
      }
      return @copy($source, $dest);
    }

    if (!is_dir($source)) {
      return false;
    }

    if (!is_dir($dest)) {
      @mkdir($dest, 0755, true);
    }

    $entries = @scandir($source);
    if (!is_array($entries)) {
      return false;
    }

    foreach ($entries as $entry) {
      if ($entry === '.' || $entry === '..') {
        continue;
      }
      $srcItem = rtrim($source, '/\\') . '/' . $entry;
      $destItem = rtrim($dest, '/\\') . '/' . $entry;
      $this->publishToPublicRsc($srcItem, $destItem);
    }

    return is_dir($dest);
  }

  /**
   * Construye el atributo de script JS respetando módulos ES y atributos personalizados.
   */
  private function resolveLibraryJsParam(bool $isModule, ?string $param): string
  {
    $hasExplicitModule = ($param !== null && stripos($param, 'type="module"') !== false);
    if ($isModule || $hasExplicitModule) {
      if ($param !== null) {
        $cleanParam = trim((string)preg_replace('/\bdefer\b/i', '', $param));
        $jsParam = (stripos($cleanParam, 'type=') === false) ? ($cleanParam . ' type="module"') : $cleanParam;
        return trim($jsParam);
      }
      return 'type="module"';
    }
    return $param ?? 'defer';
  }

  /**
   * Construye el atributo limpio para etiquetas <link rel="stylesheet"> de librerías.
   */
  private function resolveLibraryCssAttr(?string $param): string
  {
    if (!$param) {
      return '';
    }
    $cleanCssParam = trim((string)preg_replace('/\b(defer|async|type=[\x22\x27][^\x22\x27]*[\x22\x27])\b/i', '', $param));
    return $cleanCssParam !== '' ? ' ' . $cleanCssParam : '';
  }

  /**
   * Carga una librería (o conjunto de archivos CSS y JS) desde Cache/assets-manifest.php o App/Rsc/Library/{$rute}.
   *
   * @param string $rute Nombre de la carpeta de la librería o archivo.
   * @param string|null $param Atributos adicionales para las etiquetas (ej. 'defer', 'async', etc.)
   */
  public function library(string $rute, ?string $param = null): void
  {
    $ruteClean = trim(str_replace(['..', '\\', "\0"], ['', '/', ''], $rute), '/');
    if ($ruteClean === '') {
      return;
    }

    $manifest = $this->getAssetsManifest();
    if ($manifest !== null && isset($manifest['libraries'][$ruteClean]) && is_array($manifest['libraries'][$ruteClean])) {
      $libMeta = $manifest['libraries'][$ruteClean];
      $urlBase = DOMAIN . ltrim((string)$libMeta['url_base'], '/');

      if (($libMeta['type'] ?? '') === 'dir') {
        $cssAttr = $this->resolveLibraryCssAttr($param);
        foreach ((array)($libMeta['css'] ?? []) as $css) {
          print '<link rel="stylesheet" href="' . $urlBase . $css['file'] . '?v=' . $css['mtime'] . '"' . $cssAttr . '>';
        }
        foreach ((array)($libMeta['js_to_inject'] ?? []) as $js) {
          $jsParam = $this->resolveLibraryJsParam(!empty($js['is_es_module']), $param);
          print '<script src="' . $urlBase . $js['file'] . '?v=' . $js['mtime'] . '" ' . $jsParam . '></script>';
        }
        return;
      }

      if (($libMeta['type'] ?? '') === 'file') {
        $jsParam = $this->resolveLibraryJsParam(!empty($libMeta['is_es_module']), $param);
        print '<script src="' . $urlBase . $libMeta['file'] . '?v=' . $libMeta['mtime'] . '" ' . $jsParam . '></script>';
        return;
      }
    }

    $publicDestDir = ROOT_PATH . '/App/Rsc/Library/' . $ruteClean;
    $legacyPublicDir = ROOT_PATH . '/App/Rcs/Library/' . $ruteClean;

    $libDir = null;
    $urlBase = null;

    if (is_dir($publicDestDir)) {
      $libDir = $publicDestDir;
      $urlBase = DOMAIN . ltrim($this->fsPathToUrl($publicDestDir), '/') . '/';
    } elseif (is_dir($legacyPublicDir)) {
      $libDir = $legacyPublicDir;
      $urlBase = DOMAIN . ltrim($this->fsPathToUrl($legacyPublicDir), '/') . '/';
    } elseif ($this->isFrameworkRepo()) {
      $frameworkDir = ROOT_PATH . '/Resources/Library/' . $ruteClean;
      if (is_dir($frameworkDir)) {
        $libDir = $frameworkDir;
        $urlBase = DOMAIN . ltrim($this->fsPathToUrl($frameworkDir), '/') . '/';
      }
    } else {
      $vendorCandidates = [
        ROOT_PATH . '/vendor/eber/framework/Resources/Library/' . $ruteClean,
      ];
      if (defined('FRAMEWORK_PATH')) {
        $vendorCandidates[] = rtrim(str_replace('\\', '/', (string)FRAMEWORK_PATH), '/') . '/Resources/Library/' . $ruteClean;
      }
      foreach ($vendorCandidates as $candidate) {
        if (is_dir($candidate) && $this->publishToPublicRsc($candidate, $publicDestDir)) {
          $libDir = $publicDestDir;
          $urlBase = DOMAIN . ltrim($this->fsPathToUrl($publicDestDir), '/') . '/';
          break;
        }
      }
    }

    // Caso 1: Es una carpeta con archivos
    if ($libDir !== null) {
      $files = $this->getDirectoryFiles($libDir);

      $cssFiles = [];
      $jsFiles = [];

      foreach ($files as $file) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($ext === 'css') {
          $cssFiles[] = $file;
        } elseif ($ext === 'js') {
          $jsFiles[] = $file;
        }
      }

      $cssFiles = $this->resolveLibraryCssFiles($cssFiles);
      $cssAttr = $this->resolveLibraryCssAttr($param);
      foreach ($cssFiles as $css) {
        $cssFullPath = $libDir . '/' . $css;
        $vCss = file_exists($cssFullPath) ? '?v=' . filemtime($cssFullPath) : '';
        print '<link rel="stylesheet" href="' . $urlBase . $css . $vCss . '"' . $cssAttr . '>';
      }

      $jsFilesToInject = $this->resolveLibraryJsOrder($ruteClean, $libDir, $jsFiles);

      foreach ($jsFilesToInject as $js) {
        $isModule = $this->isEsModuleFile($libDir . '/' . $js);
        $jsParam = $this->resolveLibraryJsParam($isModule, $param);

        $jsFullPath = $libDir . '/' . $js;
        $vJs = file_exists($jsFullPath) ? '?v=' . filemtime($jsFullPath) : '';
        print '<script src="' . $urlBase . $js . $vJs . '" ' . $jsParam . '></script>';
      }

      return;
    }

    // Caso 2: Es un archivo directo o compatibilidad anterior
    $fileName = pathinfo($ruteClean, PATHINFO_EXTENSION) ? $ruteClean : $ruteClean . '.js';
    $publicFile = ROOT_PATH . '/App/Rsc/Library/' . $fileName;
    $legacyFile = ROOT_PATH . '/App/Rcs/Library/' . $fileName;

    $filePath = null;
    if (is_file($publicFile)) {
      $filePath = $publicFile;
    } elseif (is_file($legacyFile)) {
      $filePath = $legacyFile;
    } elseif ($this->isFrameworkRepo()) {
      $frameworkFile = ROOT_PATH . '/Resources/Library/' . $fileName;
      if (is_file($frameworkFile)) {
        $filePath = $frameworkFile;
      }
    } else {
      $vendorFileCandidates = [
        ROOT_PATH . '/vendor/eber/framework/Resources/Library/' . $fileName,
      ];
      if (defined('FRAMEWORK_PATH')) {
        $vendorFileCandidates[] = rtrim(str_replace('\\', '/', (string)FRAMEWORK_PATH), '/') . '/Resources/Library/' . $fileName;
      }
      foreach ($vendorFileCandidates as $candidate) {
        if (is_file($candidate) && $this->publishToPublicRsc($candidate, $publicFile)) {
          $filePath = $publicFile;
          break;
        }
      }
    }

    if ($filePath === null) {
      return;
    }

    $isModule = $this->isEsModuleFile($filePath);
    $jsParam = $this->resolveLibraryJsParam($isModule, $param);

    $v = file_exists($filePath) ? '?v=' . filemtime($filePath) : '';
    $publicUrl = $this->isFrameworkRepo()
      ? DOMAIN . ltrim($this->fsPathToUrl($filePath), '/')
      : DOMAIN . ltrim(URL_RESOURCE, '/') . 'Library/' . $fileName;
    print '<script src="' . $publicUrl . $v . '" ' . $jsParam . '></script>';
  }

  /**
   * Carga automáticamente todas las librerías configuradas en loadLibraryJsConfiguration.php
   *
   * @param string|null $configFile Ruta al archivo de configuración
   */
  public function loadLibraries(?string $configFile = null): void
  {
    $defaultLibConfig = ROOT_PATH . '/App/Config/loadLibraryJsConfiguration.php';

    if (
      $configFile === null
      && class_exists(ConfigVault::class)
      && ConfigVault::isBooted()
    ) {
      $compiledPath = ROOT_PATH . '/' . ConfigVault::COMPILED_CONFIG_REL;
      $compiledMtime = is_file($compiledPath) ? (int)@filemtime($compiledPath) : 0;
      $diskMtime = is_file($defaultLibConfig) ? (int)@filemtime($defaultLibConfig) : 0;

      if (!is_file($defaultLibConfig) || $compiledMtime > $diskMtime) {
        $compiledLibs = ConfigVault::getCompiledSection('libraries');
        if (is_array($compiledLibs)) {
          $libraries = $compiledLibs;
          goto resolve_libraries;
        }
      }
    }

    if ($configFile === null) {
      $manifest = $this->getAssetsManifest();
      if ($manifest !== null && isset($manifest['libraries_config']['items']) && is_array($manifest['libraries_config']['items'])) {
        $libraries = $manifest['libraries_config']['items'];
        goto resolve_libraries;
      }
      $configFile = $defaultLibConfig;
    }

    if (!file_exists($configFile)) {
      return;
    }

    $libraries = require $configFile;

    resolve_libraries:
    if (!is_array($libraries)) {
      return;
    }

    foreach ($libraries as $key => $value) {
      if (is_string($value)) {
        $this->library($value);
      } elseif (is_array($value)) {
        $libName = is_string($key) ? $key : ($value['name'] ?? null);
        $param = $value['param'] ?? ($value['attr'] ?? null);
        if ($libName) {
          $this->library($libName, $param);
        }
      } elseif (is_string($key) && $value === true) {
        $this->library($key);
      }
    }
  }

  public function cdn_load($cdn)
  {
    print $cdn;
  }

  /**
   * Carga la biblioteca GSAP y plugins opcionales
   */
  public function gsapLoad(array $plugins = [], bool $preload = true): void
  {
    $basePath = ROUTE_RESOURCE . 'Library/Gsap/';
    $urlBase = ltrim(URL_RESOURCE, '/') . 'Library/Gsap/';

    if ($preload) {
      print '<link rel="preload" href="' . DOMAIN . $urlBase . 'gsap.min.js" as="script">';
      foreach ($plugins as $plugin) {
        $pluginFile = $basePath . $plugin . '.min.js';
        if (file_exists($pluginFile)) {
          print '<link rel="preload" href="' . DOMAIN . $urlBase . $plugin . '.min.js" as="script">';
        }
      }
    }

    print '<script src="' . DOMAIN . $urlBase . 'gsap.min.js" defer></script>';

    foreach ($plugins as $plugin) {
      $pluginFile = $basePath . $plugin . '.min.js';
      if (file_exists($pluginFile)) {
        print '<script src="' . DOMAIN . $urlBase . $plugin . '.min.js" defer></script>';
      }
    }

    if (!empty($plugins)) {
      print "<script>";
      print "document.addEventListener('DOMContentLoaded', function() {";
      print "  if (typeof gsap !== 'undefined') {";
      foreach ($plugins as $plugin) {
        print "    if (typeof {$plugin} !== 'undefined') gsap.registerPlugin({$plugin});";
      }
      print "  }";
      print "});";
      print "</script>";
    }
  }

  /**
   * Normaliza e imprime la configuración pública de window.jsConfig en el HTML.
   *
   * @param array<string, mixed> $rawConfig
   */
  private function printPublicJsConfig(array $rawConfig): void
  {
    $functions = is_array($rawConfig['functions'] ?? null) ? $rawConfig['functions'] : [];
    $deferRaw = is_array($functions['defer'] ?? null) ? $functions['defer'] : [];
    $asyncRaw = is_array($functions['async'] ?? null) ? $functions['async'] : [];

    $publicConfig = [
      'priority' => array_values((array)($rawConfig['priority'] ?? [])),
      'exclude' => array_values((array)($rawConfig['exclude'] ?? [])),
      'functions' => [
        'defer' => empty($deferRaw) ? (object)[] : $deferRaw,
        'async' => empty($asyncRaw) ? (object)[] : $asyncRaw,
      ],
    ];

    print "<script>\n";
    print "window.jsConfig = " . json_encode($publicConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";\n";
    print "</script>\n";
  }

  /**
   * Carga e incrusta la configuración JSON unificada directamente en el HTML
   */
  public function inlineJsConfig(?string $configFile = null)
  {
    $defaultJsConfigPath = str_replace('\\', '/', ROOT_PATH) . '/jsConfig.json';
    $normalizedTarget = $configFile !== null ? str_replace('\\', '/', (string)$configFile) : '';
    $isDefaultTarget = ($configFile === null || $configFile === 'jsConfig.json' || $normalizedTarget === $defaultJsConfigPath);

    if (
      $isDefaultTarget
      && class_exists(ConfigVault::class)
      && ConfigVault::isBooted()
    ) {
      $compiledPath = ROOT_PATH . '/' . ConfigVault::COMPILED_CONFIG_REL;
      $compiledMtime = is_file($compiledPath) ? (int)@filemtime($compiledPath) : 0;

      if (is_file($defaultJsConfigPath)) {
        $diskMtime = (int)@filemtime($defaultJsConfigPath);
        if ($diskMtime >= $compiledMtime) {
          $decodedDisk = json_decode((string)@file_get_contents($defaultJsConfigPath), true);
          if (is_array($decodedDisk)) {
            $this->printPublicJsConfig($decodedDisk);
            return;
          }
        }
      }

      $compiledJs = ConfigVault::getCompiledSection('jsConfig');
      if (is_array($compiledJs) && !empty($compiledJs)) {
        $this->printPublicJsConfig($compiledJs);
        return;
      }
    }

    if ($isDefaultTarget) {
      $manifest = $this->getAssetsManifest();
      if ($manifest !== null && isset($manifest['js_config']['data']) && is_array($manifest['js_config']['data'])) {
        $manifestMtime = (int)($manifest['js_config']['mtime'] ?? 0);
        if (!is_file($defaultJsConfigPath) || (int)@filemtime($defaultJsConfigPath) <= $manifestMtime) {
          $this->printPublicJsConfig($manifest['js_config']['data']);
          return;
        }
      }
    }

    if ($configFile === null) {
      $configFile = ROOT_PATH . '/jsConfig.json';
    } elseif (!file_exists($configFile) && file_exists(ROOT_PATH . '/' . ltrim($configFile, '/\\'))) {
      $configFile = ROOT_PATH . '/' . ltrim($configFile, '/\\');
    }

    if (!file_exists($configFile)) {
      echo "<!-- Error: $configFile no encontrado -->";
      return;
    }

    $config = file_get_contents($configFile);
    print "<script>\n";
    print "window.jsConfig = " . $config . ";\n";
    print "</script>\n";
  }

  /**
   * @deprecated Usar inlineJsConfig() en su lugar
   */
  public function inlineJsonConfig($asyncFile, $deferFile)
  {
    if (file_exists(ROOT_PATH . '/jsConfig.json')) {
      $this->inlineJsConfig(ROOT_PATH . '/jsConfig.json');
      return;
    }

    print "<script>\n";
    print "window.asyncConfig = " . file_get_contents($asyncFile) . ";\n";
    print "window.deferConfig = " . file_get_contents($deferFile) . ";\n";
    print "</script>\n";
  }

  /**
   * Obtiene las URLs versionadas (?v=mtime) de los bundles JS minificados.
   * Sirve como fuente única de verdad para modulePreloadJs() e inlineJsLoader().
   *
   * @param string $dir Directorio opcional con los bundles JS minificados.
   * @return array<int, string>
   */
  public function getMinJsUrls(string $dir = ''): array
  {
    $normInput = rtrim(str_replace('\\', '/', $dir), '/');
    $root = defined('ROOT_PATH') ? rtrim(str_replace('\\', '/', (string)ROOT_PATH), '/') : '';
    $defaultDir = $root . '/App/Public/Min/Js';
    $domainBase = rtrim((string)(defined('DOMAIN') ? DOMAIN : '/'), '/') . '/';

    if ($dir === '' || $normInput === $defaultDir) {
      $manifest = $this->getAssetsManifest();
      if ($manifest !== null && isset($manifest['min_js']) && is_array($manifest['min_js'])) {
        $urls = [];
        foreach ($manifest['min_js'] as $entry) {
          if (!is_array($entry) || empty($entry['file'])) {
            continue;
          }
          $v = isset($entry['mtime']) ? '?v=' . (int)$entry['mtime'] : '';
          $urls[] = $domainBase . 'App/Public/Min/Js/' . $entry['file'] . $v;
        }
        return $urls;
      }
    }

    if ($dir === '') {
      $dir = $defaultDir . '/';
    }

    if (!is_dir($dir)) {
      return [];
    }

    $files = $this->getDirectoryFiles($dir);
    $urlRel = trim($this->fsPathToUrl($dir), '/');
    $urlPrefix = $urlRel !== '' ? $urlRel . '/' : '';
    $baseDir = rtrim(str_replace('\\', '/', $dir), '/');

    $urls = [];
    foreach ($files as $file) {
      if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'js') {
        $fullPath = $baseDir . '/' . $file;
        $v = file_exists($fullPath) ? '?v=' . filemtime($fullPath) : '';
        $urls[] = $domainBase . $urlPrefix . $file . $v;
      }
    }

    return $urls;
  }

  /**
   * Inyecta la directiva modulepreload para el JS minificado principal con caché-busting `?v=filemtime()`,
   * eliminando el delay en el descubrimiento por import.
   *
   * @param string $dir Directorio opcional con los bundles JS minificados.
   */
  public function modulePreloadJs(string $dir = '')
  {
    foreach ($this->getMinJsUrls($dir) as $url) {
      print '<link rel="modulepreload" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" crossorigin>';
    }
  }

  /**
   * Imprime el arrancador JS modular inline importando directamente las URLs versionadas (?v=mtime)
   * para eliminar el salto HTTP de loader.js y garantizar coincidencia 1:1 con modulepreload.
   *
   * @param string $dir Directorio opcional con los bundles JS minificados.
   * @return bool True si se inyectó el loader inline; false si no hay bundles JS y debe usarse fallback.
   */
  public function inlineJsLoader(string $dir = ''): bool
  {
    $urls = $this->getMinJsUrls($dir);
    if (empty($urls)) {
      return false;
    }

    $jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP;
    if (count($urls) === 1) {
      $importsCode = 'import * as functionModule from ' . json_encode($urls[0], $jsonFlags) . ';';
    } else {
      $importLines = [];
      $modNames = [];
      foreach ($urls as $idx => $url) {
        $varName = '__fmeMod' . $idx;
        $importLines[] = 'import * as ' . $varName . ' from ' . json_encode($url, $jsonFlags) . ';';
        $modNames[] = $varName;
      }
      $importsCode = implode("\n", $importLines)
        . "\nconst functionModule = Object.assign({}, " . implode(', ', $modNames) . ');';
    }

    $script = "<script type=\"module\">\n"
      . $importsCode . "\n"
      . "async function __fmeRun(cfg) {\n"
      . "  if (!cfg || typeof cfg !== \"object\") return;\n"
      . "  for (const name in cfg) {\n"
      . "    const args = Array.isArray(cfg[name]) ? cfg[name] : [];\n"
      . "    if (typeof functionModule[name] === \"function\") {\n"
      . "      try {\n"
      . "        await functionModule[name](...args);\n"
      . "      } catch (error) {\n"
      . "        console.error(\"Error ejecutando \\\"\" + name + \"\\\":\", error);\n"
      . "      }\n"
      . "    } else {\n"
      . "      console.warn(\"ADVERTENCIA: La función \\\"\" + name + \"\\\" no existe en el módulo.\");\n"
      . "    }\n"
      . "  }\n"
      . "}\n"
      . "(async () => {\n"
      . "  if (!window.jsConfig) {\n"
      . "    console.error(\"Error: window.jsConfig no está definido. Verifica que inlineJsConfig() se ejecute antes de este script.\");\n"
      . "    return;\n"
      . "  }\n"
      . "  const fns = window.jsConfig.functions || {};\n"
      . "  const tasks = [];\n"
      . "  if (fns.async && Object.keys(fns.async).length > 0) tasks.push(__fmeRun(fns.async));\n"
      . "  if (fns.defer && Object.keys(fns.defer).length > 0) tasks.push(__fmeRun(fns.defer));\n"
      . "  if (tasks.length > 0) await Promise.all(tasks);\n"
      . "  document.documentElement.classList.remove(\"js-loading\");\n"
      . "})();\n"
      . "</script>\n";

    print $script;
    return true;
  }
}
