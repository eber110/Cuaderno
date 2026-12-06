<?php

namespace Base\Module;

use MatthiasMullie\Minify;
use MatthiasMullie\Minify\CSS;
use MatthiasMullie\Minify\JS;
use MatthiasMullie\Minify\Exceptions;

class MinifyModule
{

  /**
   * Obtiene los archivos de un directorio de forma recursiva
   * @param string $dir Directorio a escanear
   * @param string $extension Extensión de archivos a buscar (opcional)
   * @return array Lista de archivos con rutas completas
   */
  public static function getDirectoryFilesRecursive(string $dir, string $extension = ''): array
  {
    if (!is_dir($dir)) {
      return [];
    }

    $files = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
      \RecursiveIteratorIterator::LEAVES_ONLY
    );

    foreach ($iterator as $file) {
      if ($file->isFile()) {
        // Si se especifica extensión, filtrar por ella
        if ($extension === '' || $file->getExtension() === $extension) {
          $files[] = $file->getPathname();
        }
      }
    }

    return $files;
  }

  /**
   * Ordena los archivos según el archivo de prioridad jsConfig.json
   * @param array $files Lista de archivos con rutas completas
   * @param string $orderFile Ruta al archivo de configuración de orden
   * @return array Lista ordenada de archivos
   */
  private static function sortFilesByPriority(array $files, ?string $orderFile = null): array
  {
    if ($orderFile === null) {
      $orderFile = ROOT_PATH . '/jsConfig.json';
    }
    // Si no existe el archivo de orden, devolver los archivos sin modificar
    if (!file_exists($orderFile)) {
      return $files;
    }

    $config = json_decode(file_get_contents($orderFile), true);

    if (!$config) {
      return $files;
    }

    $priority = $config['priority'] ?? [];
    $exclude = $config['exclude'] ?? [];

    // Compatibilidad automática querys.js -> querie.js y carga prioritaria garantizada de querie.js
    $querysIdx = array_search('querys.js', $priority, true);
    if ($querysIdx !== false) {
      $priority[$querysIdx] = 'querie.js';
    }
    if (!in_array('querie.js', $priority, true)) {
      $aaIdx = array_search('aaSvgStore.js', $priority, true);
      if ($aaIdx !== false) {
        array_splice($priority, $aaIdx + 1, 0, ['querie.js']);
      } else {
        array_unshift($priority, 'querie.js');
      }
    }
    $priority = array_values(array_unique($priority));

    $deferModules = array_keys($config['functions']['defer'] ?? []);
    $asyncModules = array_keys($config['functions']['async'] ?? []);

    // Detectar si querie.js existe físicamente en los archivos fuente
    $hasQuerieJs = false;
    foreach ($files as $f) {
      if (basename($f) === 'querie.js') {
        $hasQuerieJs = true;
        break;
      }
    }

    // Construir lista de archivos permitidos
    $allowedFiles = $priority;
    if (!$hasQuerieJs && !in_array('querys.js', $allowedFiles, true)) {
      $allowedFiles[] = 'querys.js';
    }
    foreach (array_merge($deferModules, $asyncModules) as $mod) {
        $filename = $mod . '.js';
        if (!in_array($filename, $allowedFiles)) {
            $allowedFiles[] = $filename;
        }
        // Compatibilidad para módulos con nombres alternativos de archivo
        if ($mod === 'initDarkMode' && !in_array('darkMode.js', $allowedFiles)) {
            $allowedFiles[] = 'darkMode.js';
        } elseif ($mod === 'darkMode' && !in_array('initDarkMode.js', $allowedFiles)) {
            $allowedFiles[] = 'initDarkMode.js';
        } elseif ($mod === 'initResponsiveVisibility' && !in_array('querie.js', $allowedFiles)) {
            $allowedFiles[] = 'querie.js';
        } elseif ($mod === 'toastTrigger' && !in_array('toast.js', $allowedFiles)) {
            $allowedFiles[] = 'toast.js';
        } elseif ($mod === 'toast' && !in_array('toastTrigger.js', $allowedFiles)) {
            $allowedFiles[] = 'toastTrigger.js';
        }
    }

    $priorityFiles = [];
    $remainingFiles = [];

    foreach ($files as $file) {
      $basename = basename($file);

      // Evitar duplicación con querys.js obsoleto cuando querie.js está disponible
      if ($basename === 'querys.js' && $hasQuerieJs) {
          continue;
      }

      // Filtrado estricto: solo incluir archivos listados en jsConfig.json
      if (!in_array($basename, $allowedFiles)) {
          continue;
      }

      if (in_array($basename, $exclude)) {
          continue;
      }

      $priorityIndex = array_search($basename, $priority);

      if ($priorityIndex !== false) {
        // Guardar solo la primera instancia encontrada (permite sobrescribir framework con App)
        if (!isset($priorityFiles[$priorityIndex])) {
            $priorityFiles[$priorityIndex] = $file;
        }
      } else {
        // Guardar solo la primera instancia encontrada
        if (!isset($remainingFiles[$basename])) {
            $remainingFiles[$basename] = $file;
        }
      }
    }

    ksort($priorityFiles);
    ksort($remainingFiles);

    return array_merge(array_values($priorityFiles), array_values($remainingFiles));
  }

  /**
   * Minifica archivos CSS de múltiples directorios o rutas respetando la cascada:
   * 1. Variables y fuentes del proyecto (_configTheme.css, font-project.css)
   * 2. Base y componentes del framework (Resources/Css/*)
   * 3. Utilidades compiladas por JIT (jit-compiled.css)
   * 4. Hojas de estilo personalizadas del proyecto en App/Public/Css/* (con theme.css al final)
   *
   * @param array $dir_css Directorios o archivos CSS
   * @param string $out_minifier Archivo de salida
   * @param bool $verbose Mostrar información de debug
   */
  public static function minifyCss(array $dir_css, string $out_minifier, bool $verbose = true): void
  {
    $collected = [];
    $seen = [];

    foreach ($dir_css as $entry) {
      if (is_file($entry) && strtolower(pathinfo($entry, PATHINFO_EXTENSION)) === 'css') {
        $files = [$entry];
      } else {
        $files = self::getDirectoryFilesRecursive($entry, 'css');
        sort($files);
      }

      foreach ($files as $f) {
        $norm = strtolower(str_replace('\\', '/', (string)(realpath($f) ?: $f)));
        if (!isset($seen[$norm])) {
          $seen[$norm] = true;
          $collected[] = $f;
        }
      }
    }

    if (empty($collected)) {
      if ($verbose) {
        echo "⚠️  No se encontraron archivos CSS para minificar.\n";
      }
      return;
    }

    $themeConfigFiles = [];
    $fontProjectFiles = [];
    $frameworkCssFiles = [];
    $jitCssFiles = [];
    $projectCustomFiles = [];
    $themeFinalFiles = [];

    foreach ($collected as $file) {
      $normPath = str_replace('\\', '/', $file);
      $base = basename($normPath);

      if ($base === '_configTheme.css') {
        $themeConfigFiles[] = $file;
      } elseif ($base === 'font-project.css') {
        $fontProjectFiles[] = $file;
      } elseif (str_contains($normPath, '/Resources/Css/')) {
        $frameworkCssFiles[] = $file;
      } elseif ($base === 'jit-compiled.css') {
        $jitCssFiles[] = $file;
      } elseif ($base === 'theme.css') {
        $themeFinalFiles[] = $file;
      } else {
        $projectCustomFiles[] = $file;
      }
    }

    usort($frameworkCssFiles, static function (string $a, string $b): int {
      static $priority = [
        '_config-normalize.css' => 0,
        'styles.css' => 1,
        'form.css' => 2,
        'moduleJsStyle.css' => 3,
        'formComponents.css' => 4,
        'sortable.css' => 5,
        'text-animator.css' => 6,
        'editorFormat.css' => 7,
        'skeleton.css' => 8,
      ];
      $ba = basename($a);
      $bb = basename($b);
      $pa = $priority[$ba] ?? 100;
      $pb = $priority[$bb] ?? 100;
      return $pa !== $pb ? ($pa <=> $pb) : strcmp($ba, $bb);
    });

    $new_arch = array_merge(
      $themeConfigFiles,
      $fontProjectFiles,
      $frameworkCssFiles,
      $jitCssFiles,
      $projectCustomFiles,
      $themeFinalFiles
    );

    $outDir = dirname($out_minifier);
    if (!is_dir($outDir)) {
      @mkdir($outDir, 0755, true);
    }

    $minifier_css = new \MatthiasMullie\Minify\CSS();

    if ($verbose) {
      echo "📦 Minificando CSS:\n";
    }

    foreach ($new_arch as $file) {
      $minifier_css->add($file);
      if ($verbose) {
        echo "   ✓ " . basename($file) . "\n";
      }
    }

    $minifier_css_out = $minifier_css->minify();
    file_put_contents($out_minifier, $minifier_css_out);

    if ($verbose) {
      $size = round(strlen($minifier_css_out) / 1024, 2);
      echo "✅ CSS minificado: {$out_minifier} ({$size} KB)\n\n";
    }
  }

  /**
   * Minifica archivos JS de múltiples directorios
   * @param array $dir_js Directorios con archivos JS
   * @param string $out_minifier Archivo de salida
   * @param bool $verbose Mostrar información de debug
   */
  public static function minifyJs(array $dir_js, string $out_minifier, bool $verbose = true): void
  {
    $new_arch = [];

    foreach ($dir_js as $dir) {
      // Búsqueda recursiva de archivos JS
      $files = self::getDirectoryFilesRecursive($dir, 'js');
      $new_arch = array_merge($new_arch, $files);
    }

    if (empty($new_arch)) {
      if ($verbose) {
        echo "⚠️  No se encontraron archivos JS para minificar.\n";
      }
      return;
    }

    // Ordenar con prioridad configurable
    $new_arch = self::sortFilesByPriority($new_arch);

    $outDir = dirname($out_minifier);
    if (!is_dir($outDir)) {
      @mkdir($outDir, 0755, true);
    }

    $minifier_js = new \MatthiasMullie\Minify\JS();

    if ($verbose) {
      echo "📦 Minificando JS:\n";
    }

    foreach ($new_arch as $file) {
      $minifier_js->add($file);
      if ($verbose) {
        echo "   ✓ " . basename($file) . "\n";
      }
    }

    $minifier_js_out = $minifier_js->minify();
    file_put_contents($out_minifier, $minifier_js_out);

    if ($verbose) {
      $size = round(strlen($minifier_js_out) / 1024, 2);
      echo "✅ JS minificado: {$out_minifier} ({$size} KB)\n\n";
    }
  }

  /**
   * Minifica CSS desde contenido string
   * @param string $cssContent Contenido CSS
   * @return string CSS minificado
   */
  public static function minifyCssFromContent(string $cssContent): string
  {
    $minifier = new \MatthiasMullie\Minify\CSS();
    $minifier->add($cssContent);
    return $minifier->minify();
  }

  /**
   * Minifica JS desde contenido string
   * @param string $jsContent Contenido JS
   * @return string JS minificado
   */
  public static function minifyJsFromContent(string $jsContent): string
  {
    $minifier = new \MatthiasMullie\Minify\JS();
    $minifier->add($jsContent);
    return $minifier->minify();
  }

  /**
   * Ensambla la librería Charts (módulos ES + charts.js) en un único IIFE autocontenido
   * y devuelve también el contenido CSS original de charts.css.
   *
   * @param string $chartsDir Directorio físico de la librería Charts.
   * @return array{css: string, js: string}
   */
  public static function assembleChartsBundle(string $chartsDir): array
  {
    $dir = rtrim(str_replace('\\', '/', $chartsDir), '/');
    $entryPath = $dir . '/charts.js';
    if (!is_file($entryPath)) {
      return ['css' => '', 'js' => ''];
    }

    $css = is_file($dir . '/charts.css') ? (string)@file_get_contents($dir . '/charts.css') : '';

    $orderedFiles = [
      'arcMeter.js',
      'stackedTones.js',
      'tileTreemap.js',
      'hybridSpline.js',
      'pillPillars.js',
      'simpleBars.js',
      'horizontalBars.js',
      'bulletTarget.js',
      'roundedDonut.js',
      'pyramidStack.js',
      'splineDynamics.js',
      'matrixHeatmap.js',
      'tooltip.js',
    ];

    // Descubrir dinámicamente cualquier submódulo relativo adicional importado por charts.js
    $entryCode = (string)@file_get_contents($entryPath);
    if (preg_match_all('/^\s*import\s+[\s\S]*?from\s+["\']\.\/([^"\']+\.js)["\'];?/m', $entryCode, $matches)) {
      foreach ($matches[1] as $relFile) {
        $baseName = basename($relFile);
        if ($baseName === 'charts.js' || $baseName === 'charts.min.js') {
          continue;
        }
        if (!in_array($baseName, $orderedFiles, true)) {
          $orderedFiles[] = $baseName;
        }
      }
    }
    $orderedFiles[] = 'charts.js';

    $bundleParts = ["(function() {\n\"use strict\";"];
    foreach ($orderedFiles as $file) {
      $filePath = $dir . '/' . $file;
      if (!is_file($filePath)) {
        continue;
      }
      $code = (string)@file_get_contents($filePath);
      $code = (string)preg_replace('/^\s*import\s+[\s\S]*?from\s+["\'][^"\']+["\'];?\s*$/m', '', $code);
      $code = (string)preg_replace('/^\s*export\s+\{[\s\S]*?\};?\s*$/m', '', $code);
      $code = (string)preg_replace('/^\s*export\s+(?=(?:async\s+)?function\b|const\b|let\b|var\b|class\b)/m', '', $code);
      $code = str_ireplace('</script', '<\/script', $code);
      $bundleParts[] = "// --- {$file} ---\n" . trim($code);
    }
    $bundleParts[] = "})();";

    return [
      'css' => $css,
      'js' => implode("\n\n", $bundleParts),
    ];
  }

  /**
   * Empaqueta y minifica la librería Charts en charts.min.js y charts.min.css
   * dentro del directorio indicado para eliminar la cascada de módulos ES.
   *
   * @param string $chartsDir Directorio físico de la librería Charts.
   * @param bool $verbose Mostrar resumen por consola.
   * @return array{jsPath: ?string, cssPath: ?string, jsBytes: int, cssBytes: int}
   */
  public static function minifyChartsLibrary(string $chartsDir, bool $verbose = true): array
  {
    $dir = rtrim(str_replace('\\', '/', $chartsDir), '/');
    $assembled = self::assembleChartsBundle($dir);
    if ($assembled['js'] === '') {
      return [
        'jsPath' => null,
        'cssPath' => null,
        'jsBytes' => 0,
        'cssBytes' => 0,
      ];
    }

    $minJs = self::minifyJsFromContent($assembled['js']);
    $jsOut = $dir . '/charts.min.js';
    if (@file_put_contents($jsOut, $minJs, LOCK_EX) === false) {
      $jsOut = null;
    }

    $cssOut = null;
    $minCss = '';
    if ($assembled['css'] !== '') {
      $minCss = self::minifyCssFromContent($assembled['css']);
      $cssTarget = $dir . '/charts.min.css';
      if (@file_put_contents($cssTarget, $minCss, LOCK_EX) !== false) {
        $cssOut = $cssTarget;
      }
    }

    $jsBytes = strlen($minJs);
    $cssBytes = strlen($minCss);

    if ($verbose) {
      $jsKb = round($jsBytes / 1024, 2);
      $cssKb = round($cssBytes / 1024, 2);
      echo "📊 Charts empaquetado: charts.min.js ({$jsKb} KB) + charts.min.css ({$cssKb} KB)\n";
    }

    return [
      'jsPath' => $jsOut,
      'cssPath' => $cssOut,
      'jsBytes' => $jsBytes,
      'cssBytes' => $cssBytes,
    ];
  }
}
