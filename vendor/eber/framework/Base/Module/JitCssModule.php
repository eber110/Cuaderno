<?php

namespace Base\Module;

use Base\LibraryCssJit\JitRuleInterface;
use Core\ConfigLoader\LoadViewStyle;

class JitCssModule
{
    /**
     * Caché estática de nombres de clases de reglas JIT detectadas en Base/LibraryCssJit.
     *
     * @var array<int, string>|null
     */
    private static ?array $ruleClassNames = null;

    /**
     * Mapa rápido en memoria [rulesSignature => [word => ruleIndex|-1]] para acelerar processWords().
     *
     * @var array<string, array<string, int>>
     */
    private static array $wordRuleMap = [];

    /**
     * Extensiones válidas para escaneo JIT en un solo recorrido.
     */
    private const SCAN_EXTENSIONS = [
        'php' => true,
        'js' => true,
        'html' => true,
    ];

    /**
     * Escanea un directorio en un único recorrido recursivo filtrando extensiones y excluyendo carpetas
     * generadas o internas (App/Public/Min/, App/Models/, Base/Studio/, etc.).
     *
     * @param string $dir Directorio raíz a escanear.
     * @return array<int, array{path: string, mtime: int, size: int}>
     */
    private static function scanFilesSinglePass(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }

        $excludedDirTokens = [
            '/App/Public/Min',
            '/App/Models',
            '/Base/LibraryCssJit',
            '/Base/ScriptComposer',
            '/Base/Studio',
            '/.git',
            '/Cache',
            '/Logs',
            '/Uploads',
        ];

        $excludedFileSuffixes = [
            '/Base/Module/JitCssModule.php',
            '/Base/Views/themeStudio.php',
            '/Base/Control/ThemeStudioControl.php',
        ];

        $dirIterator = new \RecursiveDirectoryIterator(
            $dir,
            \RecursiveDirectoryIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO
        );

        $filterIterator = new \RecursiveCallbackFilterIterator(
            $dirIterator,
            static function (\SplFileInfo $current) use ($excludedDirTokens, $excludedFileSuffixes): bool {
                $normalized = str_replace('\\', '/', $current->getPathname());
                if ($current->isDir()) {
                    $checkPath = rtrim($normalized, '/');
                    foreach ($excludedDirTokens as $token) {
                        if (str_ends_with($checkPath, $token) || str_contains($checkPath, $token . '/')) {
                            return false;
                        }
                    }
                    if (
                        (str_ends_with($checkPath, '/vendor') || str_contains($checkPath, '/vendor/'))
                        && !str_contains($checkPath, '/vendor/eber/framework')
                    ) {
                        return false;
                    }
                    return true;
                }

                $ext = strtolower($current->getExtension());
                if (!isset(self::SCAN_EXTENSIONS[$ext])) {
                    return false;
                }

                foreach ($excludedFileSuffixes as $suffix) {
                    if (str_ends_with($normalized, $suffix)) {
                        return false;
                    }
                }
                return true;
            }
        );

        $iterator = new \RecursiveIteratorIterator($filterIterator, \RecursiveIteratorIterator::LEAVES_ONLY);
        $collected = [];

        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                continue;
            }
            $normalized = str_replace('\\', '/', $file->getPathname());
            $collected[] = [
                'path' => $normalized,
                'mtime' => (int)$file->getMTime(),
                'size' => (int)$file->getSize(),
            ];
        }

        return $collected;
    }

    /**
     * Resuelve la ruta del archivo de estado incremental para omitir recompilaciones JIT sin cambios.
     */
    private static function resolveIncrementalCachePath(string $outPath, string $rootPath): string
    {
        $normRoot = rtrim(str_replace('\\', '/', $rootPath), '/');
        $isFramework = class_exists(LoadViewStyle::class) && LoadViewStyle::isFrameworkRepoStatic($normRoot);
        if (!$isFramework && is_dir($normRoot . '/App')) {
            return $normRoot . '/Cache/jit-state-' . substr(sha1($outPath), 0, 12) . '.php';
        }
        return str_replace('\\', '/', sys_get_temp_dir()) . '/frame_jit_' . sha1($outPath) . '.php';
    }

    /**
     * Extrae las palabras de los archivos indicados y genera el CSS al vuelo
     * utilizando las clases de reglas en Base/LibraryCssJit.
     *
     * @param array $scanDirs Directorios a escanear (App, Base, etc)
     * @param string $outPath Archivo donde se guardará el CSS temporal generado
     * @param bool $verbose
     */
    public static function generateJitCss(array $scanDirs, string $outPath, bool $verbose = true): array
    {
        if ($verbose) {
            echo "🔍 Analizando uso de clases para JIT CSS Compiler...\n";
        }

        // Escaneo único por directorio deduplicado
        $uniqueFiles = [];
        foreach ($scanDirs as $dir) {
            foreach (self::scanFilesSinglePass((string)$dir) as $meta) {
                $uniqueFiles[$meta['path']] = $meta;
            }
        }
        ksort($uniqueFiles);

        $rootPath = defined('ROOT_PATH') ? ROOT_PATH : str_replace('\\', '/', getcwd());
        $jsConfigFile = rtrim(str_replace('\\', '/', $rootPath), '/') . '/jsConfig.json';

        // Calcular hash incremental (archivos escaneados + jsConfig.json + reglas JIT)
        $hashCtx = hash_init('sha256');
        hash_update($hashCtx, $outPath . "\n");
        foreach ($uniqueFiles as $path => $meta) {
            hash_update($hashCtx, $path . '|' . $meta['mtime'] . '|' . $meta['size'] . "\n");
        }
        if (is_file($jsConfigFile)) {
            hash_update($hashCtx, $jsConfigFile . '|' . (int)@filemtime($jsConfigFile) . '|' . (int)@filesize($jsConfigFile) . "\n");
        }
        $rulesDir = __DIR__ . '/../LibraryCssJit';
        if (is_dir($rulesDir)) {
            $ruleFiles = scandir($rulesDir) ?: [];
            sort($ruleFiles);
            foreach ($ruleFiles as $rf) {
                if (str_ends_with($rf, '.php')) {
                    $rfPath = $rulesDir . '/' . $rf;
                    hash_update($hashCtx, $rf . '|' . (int)@filemtime($rfPath) . '|' . (int)@filesize($rfPath) . "\n");
                }
            }
        }
        $incrementalHash = hash_final($hashCtx);

        $cacheStatePath = self::resolveIncrementalCachePath($outPath, $rootPath);
        if (is_file($outPath) && is_file($cacheStatePath)) {
            $cachedState = @include $cacheStatePath;
            if (
                is_array($cachedState)
                && ($cachedState['hash'] ?? '') === $incrementalHash
                && isset($cachedState['words'])
                && is_array($cachedState['words'])
            ) {
                if ($verbose) {
                    echo "⚡ JIT CSS sin cambios (caché incremental válida), omitiendo recompilación.\n\n";
                }
                return $cachedState['words'];
            }
        }

        $words = [];
        foreach ($uniqueFiles as $scanFile => $meta) {
            $content = (string)@file_get_contents($scanFile);
            if ($content === '') {
                continue;
            }
            // Limpiar bloques de comentarios para evitar falsos positivos con palabras de documentación
            if (str_contains($content, '/*')) {
                $content = (string)preg_replace('/\/\*.*?\*\//s', ' ', $content);
            }

            if (preg_match_all('/[a-zA-Z0-9_-]+(?:\[[^\]\r\n\t "\'<>]+\])?(?:-[a-zA-Z0-9_-]+)?/', $content, $matches)) {
                foreach ($matches[0] as $word) {
                    $words[$word] = true;
                }
            }
        }

        // Incluir jsConfig.json de la raíz del proyecto si existe
        if (is_file($jsConfigFile)) {
            $jsConfigContent = (string)@file_get_contents($jsConfigFile);
            if (preg_match_all('/[a-zA-Z0-9_-]+(?:\[[^\]\r\n\t "\'<>]+\])?(?:-[a-zA-Z0-9_-]+)?/', $jsConfigContent, $matches)) {
                foreach ($matches[0] as $word) {
                    $words[$word] = true;
                }
            }
        }

        $uniqueWordsCount = count($words);
        if ($verbose) {
            echo "   ✓ Se encontraron {$uniqueWordsCount} palabras únicas.\n";
        }

        // Cargar reglas dinámicamente
        $rules = self::loadRules();

        if ($verbose) {
            echo "   ✓ " . count($rules) . " librerías JIT cargadas.\n";
        }

        $generatedCss = self::processWords(array_keys($words), $rules);

        $outDir = dirname($outPath);
        if (!is_dir($outDir)) {
            @mkdir($outDir, 0755, true);
        }
        file_put_contents($outPath, $generatedCss);

        $cacheDir = dirname($cacheStatePath);
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        @file_put_contents(
            $cacheStatePath,
            "<?php\nreturn " . var_export(['hash' => $incrementalHash, 'words' => $words], true) . ";\n",
            LOCK_EX
        );

        if ($verbose) {
            $size = round(strlen($generatedCss) / 1024, 2);
            echo "✅ JIT CSS generado: {$outPath} ({$size} KB)\n\n";
        }

        return $words;
    }

    /**
     * Analiza font-project.css y detecta qué fuentes personalizadas están siendo utilizadas
     * en el proyecto según las palabras/clases extraídas por JIT.
     * Genera App/Config/preloadFonts.json con la lista de fuentes a precargar.
     *
     * @param array $words Diccionario de palabras detectadas en el escaneo
     * @param string $fontCssPath Ruta al archivo font-project.css
     * @param string $outJsonPath Ruta al archivo preloadFonts.json
     * @param bool $verbose
     */
    public static function generatePreloadFontsConfig(array $words, string $fontCssPath, string $outJsonPath, bool $verbose = true): array
    {
        $activeFonts = [];

        if (file_exists($fontCssPath)) {
            $cssContent = file_get_contents($fontCssPath);
            
            // Construir diccionario insensible a mayúsculas/minúsculas para máxima robustez
            $lowerWords = [];
            foreach ($words as $word => $val) {
                $lowerWords[strtolower($word)] = true;
            }

            // Incluir también la familia declarada en _configTheme.css (--font)
            $rootPath = defined('ROOT_PATH') ? ROOT_PATH : str_replace('\\', '/', getcwd());
            $themeConfigPath = rtrim($rootPath, '/') . '/App/Public/Css/_configTheme.css';
            if (is_file($themeConfigPath)) {
                $themeContent = (string)file_get_contents($themeConfigPath);
                if (preg_match_all('/[a-zA-Z0-9_-]+/', $themeContent, $themeMatches)) {
                    foreach ($themeMatches[0] as $tw) {
                        $words[$tw] = true;
                        $lowerWords[strtolower($tw)] = true;
                    }
                }
            }

            // Separar por bloques de @font-face
            $blocks = explode('@font-face', $cssContent);
            
            foreach ($blocks as $block) {
                if (empty(trim($block))) {
                    continue;
                }
                
                // Extraer la url de la fuente dentro de src: url(...)
                if (preg_match('/url\([\'"]?([^\'")]+)[\'"]?\)/i', $block, $urlMatches)) {
                    $fontUrl = $urlMatches[1];
                    
                    // Extraer los nombres de las clases CSS definidas en este bloque (ej: .miFuente400 -> miFuente400)
                    preg_match_all('/\.([a-zA-Z0-9_-]+)\s*\{/i', $block, $classMatches);
                    $classes = $classMatches[1] ?? [];
                    
                    // Extraer candidatos para el nombre de la font-family si existe
                    $fontFamilyCandidates = [];
                    if (preg_match('/font-family:\s*[\'"]?([^\'";]+)[\'"]?/i', $block, $familyMatches)) {
                        $familyClean = trim($familyMatches[1]);
                        $fontFamilyCandidates[] = $familyClean;
                        $fontFamilyCandidates[] = strtolower($familyClean);
                        $fontFamilyCandidates[] = preg_replace('/[^a-zA-Z0-9]/', '', $familyClean);
                        $subParts = preg_split('/[\s_-]+/', $familyClean);
                        foreach ($subParts as $sp) {
                            if (!empty($sp)) {
                                $fontFamilyCandidates[] = $sp;
                            }
                        }
                    }

                    // Extraer font-weight para identificar si es variable o estática
                    $fontWeight = '';
                    if (preg_match('/font-weight:\s*([^;]+);/i', $block, $weightMatches)) {
                        $fontWeight = trim($weightMatches[1]);
                    }
                    $isVariable = (strpos($fontWeight, ' ') !== false || $fontWeight === '100 900');
                    $isBaseRegularWeight = ($fontWeight === '400' || strtolower($fontWeight) === 'normal');

                    // 1. Verificar si la clase específica (ej. miFuente200, miFuente700) está en uso explícito
                    $isUsedClass = false;
                    foreach ($classes as $class) {
                        // Omitir la clase base genérica (ej. miFuente) para no marcar todos los pesos como clase específica
                        if (isset($familyClean) && (strtolower($class) === strtolower($familyClean) || strtolower($class) === strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $familyClean)))) {
                            continue;
                        }
                        if (isset($words[$class]) || isset($lowerWords[strtolower($class)])) {
                            $isUsedClass = true;
                            break;
                        }
                    }

                    // 2. Verificar si se invocó la familia globalmente (ej. en variables CSS como --font o la clase base de la fuente)
                    $isUsedFamily = false;
                    foreach ($fontFamilyCandidates as $fCandidate) {
                        if (!empty($fCandidate) && (isset($words[$fCandidate]) || isset($lowerWords[strtolower($fCandidate)]))) {
                            $isUsedFamily = true;
                            break;
                        }
                    }

                    $isBoldWeight = ($fontWeight === '700' || strtolower($fontWeight) === 'bold');
                    $isBoldInUse = isset($words['bold']) || isset($words['bold700']) || isset($words['b700']) || isset($lowerWords['bold']) || isset($lowerWords['bold700']);

                    // Decisión de precarga para optimización máxima de red:
                    // 1. Si es Fuente Variable: precargar el archivo único (contiene todos los pesos 100-900 en un solo archivo).
                    // 2. Si son Fuentes Estáticas (por peso): precargar el peso base regular (400 / normal) y bold (700) si se detecta su uso,
                    //    o cualquier peso cuya clase específica esté en uso en las vistas (evitando saltos secuenciales en la ruta crítica).
                    $shouldPreload = false;
                    if ($isVariable && $isUsedFamily) {
                        $shouldPreload = true;
                    } elseif (!$isVariable && $isUsedFamily && $isBaseRegularWeight) {
                        $shouldPreload = true;
                    } elseif (!$isVariable && $isUsedFamily && $isBoldWeight && $isBoldInUse) {
                        $shouldPreload = true;
                    } elseif (!$isVariable && $isUsedClass) {
                        $shouldPreload = true;
                    }

                    if ($shouldPreload && !in_array($fontUrl, $activeFonts, true)) {
                        $activeFonts[] = $fontUrl;
                    }
                }
            }
        }

        $dir = dirname($outJsonPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        file_put_contents($outJsonPath, json_encode($activeFonts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        if ($verbose) {
            $count = count($activeFonts);
            if ($count > 0) {
                echo "🔤 Precarga de fuentes configurada: {$count} fuente(s) activa(s) en App/Config/preloadFonts.json\n";
                foreach ($activeFonts as $f) {
                    echo "   ✓ " . basename($f) . "\n";
                }
                echo "\n";
            } else {
                echo "🔤 Precarga de fuentes: 0 fuentes personalizadas activas (usando fuente del sistema).\n\n";
            }
        }

        return $activeFonts;
    }

    /**
     * Sincroniza de forma no destructiva las variables de animación/hover en :root y
     * las derivaciones --back-color*-hover en [data-theme="dark"] dentro de un _configTheme.css
     * existente, respetando todos los colores y fuentes personalizados del proyecto.
     *
     * @param string $themeConfigPath Ruta absoluta a App/Public/Css/_configTheme.css
     * @param bool $verbose Mostrar mensaje si se actualiza el archivo
     * @return bool True si el archivo fue actualizado
     */
    public static function syncThemeConfigVariables(string $themeConfigPath, bool $verbose = true): bool
    {
        if (!is_file($themeConfigPath)) {
            return false;
        }

        $content = (string)file_get_contents($themeConfigPath);
        $updated = $content;
        $changed = false;

        // 0. Eliminar variables obsoletas --font2, --font3... y redirigir sus referencias a --font
        $cleanedFonts = (string)preg_replace('/^[ \t]*--font[2-9]\d*\s*:[^\r\n]*\r?\n?/m', '', $updated);
        $cleanedFonts = (string)preg_replace('/var\(\s*--font[2-9]\d*\s*(?:,\s*([^)]+))?\)/', 'var(--font)', $cleanedFonts);
        if ($cleanedFonts !== $updated) {
            $updated = $cleanedFonts;
            $changed = true;
        }

        // 1. Sincronizar variables de animación y efectos hover en :root si aún no existen
        if (!str_contains($updated, '--animate-duration:') && str_contains($updated, '--transition-slow:')) {
            $extraVars = <<<'CSS'
  --transition-slow: all 0.25s ease-in-out;

  /* Variables de animación y efectos hover */
  --animate-duration: 400ms;
  --animate-delay: 0ms;
  --animate-ease: cubic-bezier(0.25, 1, 0.5, 1);
  --animate-ease-elastic: cubic-bezier(0.34, 1.56, 0.64, 1);
  --animate-ease-in: cubic-bezier(0.55, 0, 1, 0.45);

  --hover-duration-in: 250ms;
  --hover-duration-out: 350ms;
  --hover-duration-soft: 350ms;
  --hover-ease-in: cubic-bezier(0.25, 1, 0.5, 1);
  --hover-ease-out: cubic-bezier(0.25, 1, 0.5, 1);
  --hover-ease-elastic: cubic-bezier(0.34, 1.56, 0.64, 1);
  --hover-scale: 1.20;
  --hover-scale-soft: 1.02;
  --hover-scale-shrink: 0.95;
  --hover-y: -6px;
  --hover-x: 6px;
  --hover-rotate: 2deg;
  --hover-rotate-tilt: -3deg;
  --hover-glow-color: rgba(255, 255, 255, 0.4);
  --hover-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
  --hover-shadow-active: 0 4px 8px rgba(0, 0, 0, 0.1);
  --hover-shadow-soft: 0 6px 12px rgba(0, 0, 0, 0.12);
CSS;
            $replaced = (string)preg_replace('/^\s*--transition-slow:\s*[^;]+;/m', $extraVars, $updated, 1);
            if ($replaced !== $updated) {
                $updated = $replaced;
                $changed = true;
            }
        }

        // 2. Sincronizar --back-color{N}-hover en [data-theme="dark"] si el bloque existe y no los tiene
        if (preg_match('/(\[data-theme\s*=\s*["\']dark["\']\]\s*\{)([^}]*)(\})/s', $updated, $darkMatch)) {
            $darkBody = $darkMatch[2];
            if (!str_contains($darkBody, '--back-color-hover')) {
                if (preg_match_all('/--back-color(\d*)\s*:/', $darkBody, $colorMatches)) {
                    $hoverLines = "\n";
                    foreach ($colorMatches[1] as $suffix) {
                        $varName = $suffix === '' ? '--back-color' : "--back-color{$suffix}";
                        $hoverLines .= "  {$varName}-hover: oklch(from var({$varName}) calc(l * 1.2) calc(c - 0.02) h);\n";
                    }
                    $newDarkBlock = $darkMatch[1] . rtrim($darkBody) . "\n" . $hoverLines . "\n" . $darkMatch[3];
                    $updated = str_replace($darkMatch[0], $newDarkBlock, $updated);
                    $changed = true;
                }
            }
        }

        if ($changed && file_put_contents($themeConfigPath, $updated) !== false) {
            if ($verbose) {
                echo "🔧 Actualizado: App/Public/Css/_configTheme.css (variables de tema/animación sincronizadas)\n";
            }
            return true;
        }

        return false;
    }

    /**
     * Escanea el directorio Base/LibraryCssJit (con caché estática de nombres de clase)
     * e instancia todas las clases que implementen JitRuleInterface.
     */
    private static function loadRules(): array
    {
        if (self::$ruleClassNames === null) {
            self::$ruleClassNames = [];
            $dir = __DIR__ . '/../LibraryCssJit';
            if (is_dir($dir)) {
                $files = scandir($dir) ?: [];
                foreach ($files as $file) {
                    if (pathinfo($file, PATHINFO_EXTENSION) === 'php') {
                        $className = pathinfo($file, PATHINFO_FILENAME);
                        if ($className === 'JitRuleInterface' || $className === 'JitRuleBase') {
                            continue;
                        }
                        $fullClass = "\\Base\\LibraryCssJit\\{$className}";
                        if (class_exists($fullClass) && is_subclass_of($fullClass, JitRuleInterface::class)) {
                            self::$ruleClassNames[] = $fullClass;
                        }
                    }
                }
            }
        }

        $rules = [];
        foreach (self::$ruleClassNames as $fullClass) {
            $rules[] = new $fullClass();
        }
        return $rules;
    }

    /**
     * Pasa cada palabra por las librerías JIT cargadas utilizando un mapa rápido en memoria
     * para evitar re-evaluar tokens no coincidentes o repetir escaneos lineales.
     */
    private static function processWords(array $words, array $rules): string
    {
        $css = "/* Generado automáticamente por JitCssModule (Modular) */\n";

        $baseCss = [];
        $mediaCss = [];
        $ruleClasses = [];
        foreach ($rules as $idx => $rule) {
            $cls = get_class($rule);
            $ruleClasses[$idx] = $cls;
            $baseCss[$cls] = '';
            $mediaCss[$cls] = '';
        }

        $rulesKey = implode('|', $ruleClasses);
        if (!isset(self::$wordRuleMap[$rulesKey])) {
            self::$wordRuleMap[$rulesKey] = [];
        }
        $ruleMap = &self::$wordRuleMap[$rulesKey];

        // Ordenar palabras alfabéticamente para evitar inconsistencias de orden
        sort($words);

        foreach ($words as $word) {
            if (isset($ruleMap[$word])) {
                $cachedRuleIdx = $ruleMap[$word];
                if ($cachedRuleIdx === -1) {
                    continue;
                }
                $generated = $rules[$cachedRuleIdx]->processWord($word);
                if ($generated !== null) {
                    $cls = $ruleClasses[$cachedRuleIdx];
                    if (str_contains($generated, '@media')) {
                        $mediaCss[$cls] .= $generated;
                    } else {
                        $baseCss[$cls] .= $generated;
                    }
                }
                continue;
            }

            $matchedIdx = -1;
            foreach ($rules as $idx => $rule) {
                $generated = $rule->processWord($word);
                if ($generated !== null) {
                    $matchedIdx = $idx;
                    $cls = $ruleClasses[$idx];
                    if (str_contains($generated, '@media')) {
                        $mediaCss[$cls] .= $generated;
                    } else {
                        $baseCss[$cls] .= $generated;
                    }
                    break;
                }
            }
            $ruleMap[$word] = $matchedIdx;
        }

        foreach ($baseCss as $ruleCss) {
            $css .= $ruleCss;
        }
        $css .= "\n/* --- Media Queries --- */\n";
        foreach ($mediaCss as $ruleCss) {
            $css .= $ruleCss;
        }

        return $css;
    }

    /**
     * Compila una lista arbitraria de clases CSS JIT en memoria sin escribir archivos en disco.
     * Usado por Theme Studio para previsualizar clases utilitarias JIT sin contaminar jit-compiled.css.
     *
     * @param array<int, string> $words Clases candidatas separadas.
     * @return string Reglas CSS JIT compiladas.
     */
    public static function compileWords(array $words): string
    {
        $clean = [];
        foreach ($words as $word) {
            if (!is_string($word)) {
                continue;
            }
            $tok = trim($word);
            if ($tok !== '' && preg_match('/^[a-zA-Z0-9_:\[\]\.-]+$/', $tok)) {
                $clean[$tok] = $tok;
            }
        }
        if (empty($clean)) {
            return '';
        }

        $rules = self::loadRules();
        if (empty($rules)) {
            return '';
        }

        return self::processWords(array_values($clean), $rules);
    }
}
