<?php

/**
 * Script para crear y actualizar la estructura de directorios y archivos base de /App.
 * Se ejecuta automáticamente después de instalar o actualizar con Composer.
 * 
 * Uso en composer.json:
 * "scripts": {
 *   "post-install-cmd": ["@php vendor/eber/framework/Base/ScriptComposer/InitAppStructure.php"],
 *   "post-update-cmd": ["@php vendor/eber/framework/Base/ScriptComposer/InitAppStructure.php"]
 * }
 */

class InitAppStructure
{
  private string $basePath;
  private string $appPath;
  private string $frameworkResources;

  /**
   * Estructura completa de directorios para iniciar cualquier proyecto desde cero
   * sin depender de archivos .gitkeep en el repositorio.
   *
   * @var array<int, string>
   */
  private array $directories = [
    // Estructura principal de /App
    'App',
    'App/Components',
    'App/Config',
    'App/Console',
    'App/Controllers',
    'App/Database',
    'App/Database/Migrations',
    'App/Database/Seeders',
    'App/DatabaseComponent',
    'App/Middleware',
    'App/Middleware/MiddlewareInterface',
    'App/Models',
    'App/Providers',
    'App/Requests',
    'App/Public',
    'App/Public/Css',
    'App/Public/Img',
    'App/Public/Img/Custom',
    'App/Public/Img/Thumbnail',
    'App/Public/Js',
    'App/Public/Min',
    'App/Public/Min/Css',
    'App/Public/Min/Js',
    'App/Public/Uploads',
    'App/Route',
    // Recursos en /App/Rsc (Fonts, Helper, Ico y Library)
    'App/Rsc',
    'App/Rsc/Fonts',
    'App/Rsc/Helper',
    'App/Rsc/Ico',
    'App/Rsc/Ico/Custom',
    'App/Rsc/Ico/Separator',
    'App/Rsc/JsLoad',
    'App/Rsc/Library',
    'App/Rsc/Library/Charts',
    'App/Rsc/Library/Gsap',
    // Seguridad de rutas e IPs
    'App/Safety',
    // Diccionarios de idioma (i18n)
    'App/Lang',
    'App/Lang/es',
    'App/Lang/en',
    // Segmentos reutilizables del proyecto (vacíos al iniciar)
    'App/Segment',
    'App/Segment/Form',
    'App/Segment/Menu',
    'App/Segment/Template',
    // Vistas del proyecto y vistas de error
    'App/Views',
    'App/errorViews',
    // Directorios de arranque y sistema en la raíz del proyecto
    'Bootstrap',
    'Cache',
    'Cache/Views',
    'Database',
    'Logs',
    'Logs/UserLog',
    'Logs/VisitLog',
    'Uploads',
    'tests',
    'tests/Unit',
    'tests/Feature',
  ];

  private bool $isFrameworkRepo = false;
  private bool $isCustomPath = false;

  public function __construct(?string $basePath = null)
  {
    $this->isCustomPath = $basePath !== null;
    $this->basePath = $basePath ? str_replace('\\', '/', $basePath) : str_replace('\\', '/', getcwd());
    $this->appPath = $this->basePath . '/App';
    $this->frameworkResources = str_replace('\\', '/', dirname(__DIR__, 2) . '/Resources');

    // Cargar autoloader de Composer si está disponible para utilidades como RouteScanner
    if (file_exists($this->basePath . '/vendor/autoload.php')) {
      require_once $this->basePath . '/vendor/autoload.php';
    }
    if (!class_exists(\Base\Module\EnvModule::class) && is_file(__DIR__ . '/../Module/EnvModule.php')) {
      require_once __DIR__ . '/../Module/EnvModule.php';
    }

    // Detectar si estamos en el repositorio del framework mismo
    $composerJsonPath = $this->basePath . '/composer.json';
    if (file_exists($composerJsonPath)) {
      $composerData = json_decode((string)file_get_contents($composerJsonPath), true);
      if (($composerData['name'] ?? '') === 'eber/framework') {
        $this->isFrameworkRepo = true;
      }
    }
  }

  /**
   * Crea la estructura de directorios y copia los archivos iniciales desde Resources/
   * verificando siempre su existencia previa para no sobrescribir código del usuario.
   *
   * @return bool
   */
  public function create(): bool
  {
    if ($this->isFrameworkRepo && !$this->isCustomPath) {
      echo "ℹ️  Repositorio del framework ('eber/framework') detectado.\n";
      echo "   La carpeta /App no se genera en el framework (solo en proyectos derivados).\n";
      echo "   Toda la estructura base reside en /Resources y se construye en cada proyecto derivado.\n";
      return true;
    }

    echo "🔧 Iniciando estructura de directorios de /App...\n\n";

    $created = 0;
    $skipped = 0;

    $writableDirs = [
      'Database',
      'Cache',
      'Cache/Views',
      'Logs',
      'Logs/UserLog',
      'Logs/VisitLog',
      'Uploads',
      'App/Public/Uploads',
      'App/Public/Min',
      'App/Public/Min/Css',
      'App/Public/Min/Js',
    ];

    foreach ($this->directories as $dir) {
      $fullPath = $this->basePath . '/' . $dir;
      $isWritable = in_array($dir, $writableDirs, true);

      if (is_dir($fullPath)) {
        if ($isWritable) {
          @chmod($fullPath, 0775);
        }
        echo "⏭️  Saltado: {$dir} (ya existe)\n";
        $skipped++;
      } else {
        $mode = $isWritable ? 0775 : 0755;
        if (@mkdir($fullPath, $mode, true)) {
          if ($isWritable) {
            @chmod($fullPath, 0775);
          }
          echo "✅ Creado: {$dir}\n";
          $created++;
        } else {
          echo "❌ Error: No se pudo crear {$dir}\n";
        }
      }
    }

    // Asegurar permisos de escritura para bases de datos SQLite existentes en Database/
    $databaseDir = $this->basePath . '/Database';
    if (is_dir($databaseDir)) {
      $sqliteFiles = glob($databaseDir . '/*.sqlite*') ?: [];
      foreach ($sqliteFiles as $sqf) {
        if (is_file($sqf)) {
          @chmod($sqf, 0664);
        }
      }
    }

    // 1. Copiar y sincronizar recursos base (Fonts, Helper, Ico, Library) de Resources/ a App/Rsc/
    $this->copyResources();

    // 2. Copiar archivos iniciales de configuración y estructura desde Resources/ a App/ y Bootstrap/
    $this->createBootstrapFiles();
    $this->createConfigFiles();
    $this->createLangFiles();
    $this->createMiddlewareInterface();
    $this->copyErrorView();
    $this->createThemeConfig();
    $this->createDefaultRouteFile();
    $this->createSafetyFiles();

    // 3. Crear archivos raíz del proyecto si no existen o sincronizar mejoras críticas
    $this->createProvidersFiles();
    $this->createEnvFiles();
    $this->createJsConfig();
    $this->updateComposerScripts();
    $this->createHtaccess();
    $this->createIndexPhp();
    $this->createGitignore();
    $this->copyAgentsFile();
    $this->createDeployReceiver();
    $this->createTestBootstrap();

    echo "\n📊 Resumen:\n";
    echo "   Directorios creados: {$created}\n";
    echo "   Directorios existentes: {$skipped}\n";
    if (!$this->isFrameworkRepo) {
      echo "\n💡 Recuerda ejecutar 'composer min-script' (o 'frame min') para recompilar\n";
      echo "   App/Public/Min/ con los últimos scripts JS y CSS endurecidos del framework.\n";
    }
    echo "\n✨ ¡Estructura de /App lista!\n";

    return true;
  }

  /**
   * Copia los archivos de Resources/{Fonts,Helper,Ico,Library} al directorio App/Rsc/ del proyecto.
   * Para librerías del framework (Library/Charts, Library/Gsap) e iconos del framework (Ico/),
   * sincroniza automáticamente si el archivo origen ha sido actualizado, garantizando que
   * las correcciones y mejoras del framework se reflejen en los proyectos derivados.
   */
  private function copyResources(): void
  {
    $projectRsc = $this->basePath . '/App/Rsc';

    if (!is_dir($this->frameworkResources)) {
      echo "⚠️  Directorio Resources del framework no encontrado: {$this->frameworkResources}\n";
      return;
    }

    if (!is_dir($projectRsc)) {
      @mkdir($projectRsc, 0755, true);
    }

    $copied = 0;
    $skipped = 0;
    $updated = 0;

    foreach (['Fonts', 'Helper', 'Ico', 'JsLoad', 'Library'] as $folder) {
      $src = $this->frameworkResources . '/' . $folder;
      $dest = $projectRsc . '/' . $folder;
      // Permitir actualización automática de recursos provistos por el framework (Library, Ico y JsLoad)
      $updateIfDifferent = ($folder === 'Library' || $folder === 'Ico' || $folder === 'JsLoad');
      if (is_dir($src)) {
        $this->copyDirectory($src, $dest, $copied, $skipped, $updated, $updateIfDifferent);
      }
    }

    $detail = "{$copied} copiados, {$updated} actualizados, {$skipped} al día";
    echo "\n📦 Recursos en App/Rsc (Fonts, Helper, Ico, JsLoad y Library): {$detail}\n";
  }

  /**
   * Copia recursivamente un directorio respetando archivos personalizados del usuario
   * e ignorando cualquier archivo .gitkeep.
   *
   * @param string $source Directorio origen
   * @param string $dest Directorio destino
   * @param int $copied Contador de archivos creados
   * @param int $skipped Contador de archivos omitidos
   * @param int $updated Contador de archivos actualizados
   * @param bool $updateIfDifferent Si es true y el archivo origen difiere del destino, lo actualiza
   */
  private function copyDirectory(string $source, string $dest, int &$copied, int &$skipped, int &$updated = 0, bool $updateIfDifferent = false): void
  {
    $dir = opendir($source);
    if (!$dir) {
      return;
    }

    if (!is_dir($dest)) {
      @mkdir($dest, 0755, true);
    }

    while (($file = readdir($dir)) !== false) {
      if ($file === '.' || $file === '..' || $file === '.gitkeep') {
        continue;
      }

      $srcFile = $source . '/' . $file;
      $destFile = $dest . '/' . $file;

      if (is_dir($srcFile)) {
        // No sobrescribir subcarpetas exclusivas del usuario como App/Rsc/Ico/Custom
        $isUserCustomDir = ($file === 'Custom');
        $this->copyDirectory($srcFile, $destFile, $copied, $skipped, $updated, $isUserCustomDir ? false : $updateIfDifferent);
      } else {
        if (file_exists($destFile)) {
          if ($updateIfDifferent && md5_file($srcFile) !== md5_file($destFile)) {
            if (@copy($srcFile, $destFile)) {
              $updated++;
            } else {
              $skipped++;
            }
          } else {
            $skipped++;
          }
        } else {
          if (@copy($srcFile, $destFile)) {
            $copied++;
          }
        }
      }
    }
    closedir($dir);
  }

  /**
   * Copia un archivo individual desde Resources/ hacia el proyecto solo si no existe en destino.
   */
  private function copyFileIfNotExists(string $srcRelativeToResources, string $destRelativeToProject): bool
  {
    $srcPath = $this->frameworkResources . '/' . ltrim($srcRelativeToResources, '/');
    $destPath = $this->basePath . '/' . ltrim($destRelativeToProject, '/');

    if (file_exists($destPath)) {
      echo "⏭️  Saltado: {$destRelativeToProject} (ya existe)\n";
      return true;
    }

    if (!is_dir(dirname($destPath))) {
      @mkdir(dirname($destPath), 0755, true);
    }

    if (file_exists($srcPath) && @copy($srcPath, $destPath)) {
      echo "✅ Creado: {$destRelativeToProject} (desde Resources/{$srcRelativeToResources})\n";
      return true;
    }

    echo "❌ Error: No se pudo copiar {$destRelativeToProject} desde Resources/{$srcRelativeToResources}\n";
    return false;
  }

  /**
   * Inicializa o actualiza Bootstrap/App.php desde Resources/Bootstrap/App.php.
   */
  private function createBootstrapFiles(): void
  {
    $appPhpPath = $this->basePath . '/Bootstrap/App.php';

    if (file_exists($appPhpPath)) {
      $content = (string)file_get_contents($appPhpPath);
      if (str_contains($content, "require_once __DIR__ . '/../providers.json.php';") || str_contains($content, "require_once __DIR__ . '/..//providers.json.php';")) {
        $content = str_replace(
          [
            "\$providers = require_once __DIR__ . '/../providers.json.php';",
            "\$providers = require_once __DIR__ . '/..//providers.json.php';"
          ],
          "\$providers = \\Core\\ConfigLoader\\ProviderLoader::load();",
          $content
        );
        if (file_put_contents($appPhpPath, $content)) {
          echo "🔧 Actualizado: Bootstrap/App.php para usar ProviderLoader\n";
        }
      } else {
        echo "⏭️  Saltado: Bootstrap/App.php (ya existe y está actualizado)\n";
      }
      return;
    }

    $this->copyFileIfNotExists('Bootstrap/App.php', 'Bootstrap/App.php');
  }

  /**
   * Copia los archivos iniciales de configuración desde Resources/Config/ a App/Config/
   * respetando las configuraciones ya existentes en el proyecto.
   */
  private function createConfigFiles(): void
  {
    $oldConfigPath = $this->basePath . '/config.php';
    $newConfigPath = $this->basePath . '/App/Config/config.php';

    if (!is_dir(dirname($newConfigPath))) {
      @mkdir(dirname($newConfigPath), 0755, true);
    }

    // Si en un proyecto derivado existe el antiguo config.php en la raíz, trasladarlo a App/Config/config.php
    if (file_exists($oldConfigPath) && !file_exists($newConfigPath) && !$this->isFrameworkRepo) {
      $configContent = (string)file_get_contents($oldConfigPath);
      $configContent = str_replace(
        ['$basePath = __DIR__;', '$basePath = __DIR__ ;'],
        '$basePath = dirname(__DIR__, 2);',
        $configContent
      );
      if (file_put_contents($newConfigPath, $configContent)) {
        @unlink($oldConfigPath);
        echo "🚚 Trasladado y corregido: config.php a App/Config/config.php\n";
      }
    }

    // Si App/Config/config.php ya existe, validar su basePath y no sobrescribir
    if (file_exists($newConfigPath)) {
      $configContent = (string)file_get_contents($newConfigPath);
      if (str_contains($configContent, '$basePath = __DIR__;')) {
        $configContent = str_replace(
          ['$basePath = __DIR__;', '$basePath = __DIR__ ;'],
          '$basePath = dirname(__DIR__, 2);',
          $configContent
        );
        file_put_contents($newConfigPath, $configContent);
        echo "🔧 Corregido: basePath en App/Config/config.php\n";
      } else {
        echo "⏭️  Saltado: App/Config/config.php (ya existe)\n";
      }

      if (file_exists($oldConfigPath) && !$this->isFrameworkRepo) {
        @unlink($oldConfigPath);
      }
    } else {
      $this->copyFileIfNotExists('Config/config.php', 'App/Config/config.php');
    }

    // Copiar resto de archivos de configuración desde Resources/Config/ si no existen
    $this->copyFileIfNotExists('Config/.gitignore', 'App/Config/.gitignore');
    $this->copyFileIfNotExists('Config/CookieConfiguration.php', 'App/Config/CookieConfiguration.php');
    $this->copyFileIfNotExists('Config/CorsConfiguration.php', 'App/Config/CorsConfiguration.php');
    $this->copyFileIfNotExists('Config/TokenConfiguration.php', 'App/Config/TokenConfiguration.php');
    $this->copyFileIfNotExists('Config/LangConfiguration.php', 'App/Config/LangConfiguration.php');
    $this->copyFileIfNotExists('Config/preloadFonts.json', 'App/Config/preloadFonts.json');

    // theme.json: Si no existe, pero ya existe un _configTheme.css en el proyecto,
    // extraemos la configuración original del CSS (colores, fuentes, modo oscuro)
    // para nunca pisar los colores que el usuario ya había definido en su proyecto.
    $themeJsonPath = $this->basePath . '/App/Config/theme.json';
    if (!file_exists($themeJsonPath)) {
      $destThemeConfig = $this->basePath . '/App/Public/Css/_configTheme.css';
      if (file_exists($destThemeConfig) && class_exists('\\Base\\Module\\ThemeModule')) {
        $extracted = \Base\Module\ThemeModule::extractConfigFromCss(null, $this->basePath);
        $full = [
          'activeTheme' => 'default',
          'themes' => [
            'default' => array_merge(
              ['name' => 'Predeterminado', 'slug' => 'default', 'schedule' => null],
              $extracted
            )
          ]
        ];
        \Base\Module\ThemeModule::saveFullConfig($full, $themeJsonPath);
        echo "✅ Creado: App/Config/theme.json (extraído desde tu _configTheme.css existente)\n";
      } else {
        $this->copyFileIfNotExists('Config/theme.json', 'App/Config/theme.json');
      }
    } else {
      echo "⏭️  Saltado: App/Config/theme.json (ya existe)\n";
    }

    // loadLibraryJsConfiguration.php (con migración automática a Charts si ya existe)
    $libConfigPath = $this->basePath . '/App/Config/loadLibraryJsConfiguration.php';
    if (file_exists($libConfigPath)) {
      $content = (string)file_get_contents($libConfigPath);
      if (!str_contains($content, "'Charts'") && !str_contains($content, '"Charts"')) {
        if (str_contains($content, "'Gsap',")) {
          $content = str_replace("'Gsap',", "'Gsap',\n    'Charts',", $content);
          file_put_contents($libConfigPath, $content);
          echo "🔧 Actualizado: App/Config/loadLibraryJsConfiguration.php (agregada librería 'Charts')\n";
          return;
        } elseif (str_contains($content, "'Gsap'")) {
          $content = str_replace("'Gsap'", "'Gsap',\n    'Charts'", $content);
          file_put_contents($libConfigPath, $content);
          echo "🔧 Actualizado: App/Config/loadLibraryJsConfiguration.php (agregada librería 'Charts')\n";
          return;
        }
      }
      echo "⏭️  Saltado: App/Config/loadLibraryJsConfiguration.php (ya existe y está actualizado)\n";
    } else {
      $this->copyFileIfNotExists('Config/loadLibraryJsConfiguration.php', 'App/Config/loadLibraryJsConfiguration.php');
    }
  }

  /**
   * Copia los diccionarios de idioma base desde Resources/Lang/ a App/Lang/
   * sin sobrescribir archivos de traducción personalizados del usuario.
   */
  private function createLangFiles(): void
  {
    $srcLang = $this->frameworkResources . '/Lang';
    $destLang = $this->basePath . '/App/Lang';

    if (!is_dir($srcLang)) {
      return;
    }

    $copied = 0;
    $skipped = 0;
    $updated = 0;

    $this->copyDirectory($srcLang, $destLang, $copied, $skipped, $updated, false);
    echo "🌐 Diccionarios en App/Lang: {$copied} copiados, {$skipped} respetados\n";
  }

  /**
   * Copia MiddlewareInterface.php y LocaleMiddleware.php desde Resources/Middleware/ si no existen.
   */
  private function createMiddlewareInterface(): void
  {
    $this->copyFileIfNotExists(
      'Middleware/MiddlewareInterface/MiddlewareInterface.php',
      'App/Middleware/MiddlewareInterface/MiddlewareInterface.php'
    );
    $this->copyFileIfNotExists(
      'Middleware/LocaleMiddleware.php',
      'App/Middleware/LocaleMiddleware.php'
    );
  }

  /**
   * Copia o actualiza la plantilla de error desde Base/Error/HandlerError.php a App/errorViews/HandlerError.php.
   */
  private function copyErrorView(): void
  {
    $source = __DIR__ . '/../Error/HandlerError.php';
    $dest = $this->basePath . '/App/errorViews/HandlerError.php';

    if (file_exists($dest)) {
      if (file_exists($source)) {
        $content = (string)file_get_contents($dest);
        if (!str_contains($content, '$dbDiagnostic') || !str_contains($content, "__('global.errors.") || str_contains($content, "=== 'eber'")) {
          if (!str_contains($content, '<!-- CUSTOM_ERROR_VIEW -->')) {
            @copy($source, $dest);
            echo "🔧 Actualizado: App/errorViews/HandlerError.php (diagnóstico seguro e i18n sincronizados)\n";
            return;
          }
        }
      }
      echo "⏭️  Saltado: App/errorViews/HandlerError.php (ya existe y está actualizado)\n";
      return;
    }

    if (!file_exists($source)) {
      echo "⚠️  No se encontró el template de error en: {$source}\n";
      return;
    }

    if (@copy($source, $dest)) {
      echo "✅ Creado: App/errorViews/HandlerError.php\n";
    } else {
      echo "❌ Error: No se pudo crear App/errorViews/HandlerError.php\n";
    }
  }

  /**
   * Copia _configTheme.css y theme.css desde Resources/Public/Css/ a App/Public/Css/ si no existen.
   * Si _configTheme.css ya existe pero proviene de una versión previa sin variables de animación/hover
   * o derivaciones de modo oscuro, las sincroniza respetando todos los colores personalizados del usuario.
   */
  private function createThemeConfig(): void
  {
    $destThemeConfig = $this->basePath . '/App/Public/Css/_configTheme.css';
    if (file_exists($destThemeConfig)) {
      if (class_exists('\\Base\\Module\\JitCssModule')) {
        if (!\Base\Module\JitCssModule::syncThemeConfigVariables($destThemeConfig, true)) {
          echo "⏭️  Saltado: App/Public/Css/_configTheme.css (ya existe y está actualizado)\n";
        }
      } else {
        echo "⏭️  Saltado: App/Public/Css/_configTheme.css (ya existe)\n";
      }
    } else {
      if (class_exists('\\Base\\Module\\ThemeModule')) {
        \Base\Module\ThemeModule::build($this->basePath);
        echo "✅ Creado: App/Public/Css/_configTheme.css (compilado desde theme.json)\n";
      } else {
        $this->copyFileIfNotExists('Public/Css/_configTheme.css', 'App/Public/Css/_configTheme.css');
      }
    }

    $this->copyFileIfNotExists('Public/Css/theme.css', 'App/Public/Css/theme.css');
  }

  /**
   * Copia el archivo de rutas inicial desde Resources/Route/web.php a App/Route/web.php
   * solo si el directorio App/Route no tiene ya archivos de rutas definidos.
   */
  private function createDefaultRouteFile(): void
  {
    $routeDir = $this->basePath . '/App/Route';
    $existingPhpRoutes = is_dir($routeDir) ? glob($routeDir . '/*.php') : [];

    if (!empty($existingPhpRoutes)) {
      echo "⏭️  Saltado: App/Route/web.php (el proyecto ya posee archivos de rutas)\n";
      return;
    }

    $this->copyFileIfNotExists('Route/web.php', 'App/Route/web.php');
  }

  /**
   * Inicializa los archivos de seguridad en App/Safety/ desde Resources/Safety/
   * y genera el mapa de rutas en App/Safety/routes_security.json.
   */
  private function createSafetyFiles(): void
  {
    $this->copyFileIfNotExists('Safety/.gitignore', 'App/Safety/.gitignore');
    $this->copyFileIfNotExists('Safety/blocked_ips.json', 'App/Safety/blocked_ips.json');
    $this->copyFileIfNotExists('Safety/intrusions.json', 'App/Safety/intrusions.json');

    $configPath = $this->basePath . '/App/Safety/routes_security.json';
    if (class_exists('\\Base\\Module\\Security\\RouteScanner')) {
      $routeDir = $this->basePath . '/App/Route';
      if (is_dir($routeDir) && class_exists('\\Core\\ConfigLoader\\RouteLoader')) {
        \Core\ConfigLoader\RouteLoader::load($routeDir);
      }
      \Base\Module\Security\RouteScanner::scanAndSaveRoutes($configPath);
      echo "✅ Actualizado: App/Safety/routes_security.json (mapa de rutas del proyecto)\n";
    }
  }

  private function createProvidersFiles(): void
  {
    $providersJsonPath = $this->basePath . '/providers.json';
    $providersJsonPhpPath = $this->basePath . '/providers.json.php';

    if (file_exists($providersJsonPhpPath) && !$this->isFrameworkRepo) {
      if (@unlink($providersJsonPhpPath)) {
        echo "🗑️  Eliminado: providers.json.php residual de la raíz\n";
      }
    }

    if (!file_exists($providersJsonPath)) {
      $content = json_encode(['providers' => []], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if (file_put_contents($providersJsonPath, $content)) {
        echo "✅ Creado: providers.json\n";
      } else {
        echo "❌ Error: No se pudo crear providers.json\n";
      }
    } else {
      echo "⏭️  Saltado: providers.json (ya existe)\n";
    }
  }

  private function createEnvFiles(): void
  {
    $envPath = $this->basePath . '/.env';
    $envExamplePath = $this->basePath . '/.env.example';
    $frameworkEnvExample = __DIR__ . '/../../.env.example';

    if (!file_exists($envPath)) {
      if (file_exists($frameworkEnvExample)) {
        if (@copy($frameworkEnvExample, $envPath)) {
          echo "✅ Creado: .env (desde plantilla del framework)\n";
        } else {
          echo "❌ Error: No se pudo crear .env\n";
        }
      } else {
        echo "⏭️  Saltado: .env (no se encontró plantilla)\n";
      }
    } else {
      echo "⏭️  Saltado: .env (ya existe)\n";
    }

    if (!$this->isFrameworkRepo && file_exists($frameworkEnvExample)) {
      if (@copy($frameworkEnvExample, $envExamplePath)) {
        echo "✅ Actualizado: .env.example (con la plantilla más reciente del framework)\n";
      }
    }

    // Si no es el repositorio del framework, asegurar que SEED, DEPLOY_TOKEN y variables base estén sincronizados vía EnvModule
    if (!$this->isFrameworkRepo && file_exists($envPath)) {
      if (!class_exists(\Base\Module\EnvModule::class) && is_file(__DIR__ . '/../Module/EnvModule.php')) {
        require_once __DIR__ . '/../Module/EnvModule.php';
      }

      $envVars = \Base\Module\EnvModule::read($envPath);
      $envUpdates = [];

      // 1. Generar SEED si está vacía o no existe
      if (trim((string)($envVars['SEED'] ?? '')) === '') {
        $envUpdates['SEED'] = bin2hex(random_bytes(32));
        echo "🔑 Semilla de seguridad (SEED) generada automáticamente en .env\n";
      }

      // 2. Generar DEPLOY_TOKEN si no existe o está vacío
      if (!array_key_exists('DEPLOY_TOKEN', $envVars) || trim((string)$envVars['DEPLOY_TOKEN']) === '') {
        if (!array_key_exists('DEPLOY_URL', $envVars)) {
          $envUpdates['DEPLOY_URL'] = '';
        }
        $envUpdates['DEPLOY_TOKEN'] = bin2hex(random_bytes(16));
        echo "🚀 Clave de despliegue (DEPLOY_TOKEN) generada automáticamente en .env\n";
      }

      // 3. Agregar bloque de configuración de idioma (i18n) si no existe en un proyecto actual
      if (!array_key_exists('APP_MULTILANG', $envVars)) {
        $envUpdates['APP_MULTILANG'] = false;
        if (!array_key_exists('APP_LOCALE', $envVars)) {
          $envUpdates['APP_LOCALE'] = 'es';
        }
        if (!array_key_exists('APP_FALLBACK_LOCALE', $envVars)) {
          $envUpdates['APP_FALLBACK_LOCALE'] = 'es';
        }
        if (!array_key_exists('APP_LOCALES', $envVars)) {
          $envUpdates['APP_LOCALES'] = 'es,en';
        }
        echo "🌐 Configuración de idioma (APP_MULTILANG, APP_LOCALE, APP_FALLBACK_LOCALE, APP_LOCALES) añadida a .env\n";
      }

      // 4. Sincronizar CSS_INLINE si falta en .env
      if (!array_key_exists('CSS_INLINE', $envVars)) {
        $envUpdates['CSS_INLINE'] = 'false';
        echo "🎨 Variable CSS_INLINE añadida a .env\n";
      }

      // 5. Sincronizar MAXMIND_LICENSE_KEY si falta en .env
      if (!array_key_exists('MAXMIND_LICENSE_KEY', $envVars)) {
        $envUpdates['MAXMIND_LICENSE_KEY'] = '';
        echo "🌍 Variable MAXMIND_LICENSE_KEY añadida a .env\n";
      }

      // 6. Sincronizar variables de hardening (ALLOWED_HOSTS, TRUSTED_PROXIES, DEPLOY_ENABLED, DEPLOY_ALLOWED_IPS) si faltan
      if (!array_key_exists('ALLOWED_HOSTS', $envVars) || !array_key_exists('TRUSTED_PROXIES', $envVars)) {
        if (!array_key_exists('ALLOWED_HOSTS', $envVars)) {
          $envUpdates['ALLOWED_HOSTS'] = '';
        }
        if (!array_key_exists('TRUSTED_PROXIES', $envVars)) {
          $envUpdates['TRUSTED_PROXIES'] = '';
        }
        echo "🛡️  Variables de proxy/host confiable sincronizadas en .env\n";
      }

      if (!array_key_exists('DEPLOY_ENABLED', $envVars)) {
        $envUpdates['DEPLOY_ENABLED'] = 'false';
        if (!array_key_exists('DEPLOY_ALLOWED_IPS', $envVars)) {
          $envUpdates['DEPLOY_ALLOWED_IPS'] = '';
        }
        echo "🚀 Variables DEPLOY_ENABLED y DEPLOY_ALLOWED_IPS añadidas a .env\n";
      }

      if (!empty($envUpdates)) {
        \Base\Module\EnvModule::write($envPath, $envUpdates);
      }
    }
  }

  private function createJsConfig(): void
  {
    $jsConfigPath = $this->basePath . '/jsConfig.json';

    if (file_exists($jsConfigPath)) {
      $raw = (string)file_get_contents($jsConfigPath);
      $decoded = json_decode($raw, true);
      if (is_array($decoded)) {
        $priority = isset($decoded['priority']) && is_array($decoded['priority'])
          ? $decoded['priority']
          : [];
        $updated = false;
        $changes = [];

        // Reemplazar querys.js por querie.js si existía
        $querysIdx = array_search('querys.js', $priority, true);
        if ($querysIdx !== false) {
          $priority[$querysIdx] = 'querie.js';
          $updated = true;
          $changes[] = "renombrado 'querys.js' a 'querie.js'";
        }

        // Eliminar archivos obsoletos de priority
        foreach (['component.js', 'config.js'] as $obsolete) {
          $obsIdx = array_search($obsolete, $priority, true);
          if ($obsIdx !== false) {
            unset($priority[$obsIdx]);
            $updated = true;
            $changes[] = "removido '{$obsolete}'";
          }
        }
        $priority = array_values(array_unique($priority));

        // Asegurar que querie.js siempre esté en priority
        if (!in_array('querie.js', $priority, true)) {
          $aaIdx = array_search('aaSvgStore.js', $priority, true);
          if ($aaIdx !== false) {
            array_splice($priority, $aaIdx + 1, 0, ['querie.js']);
          } else {
            array_unshift($priority, 'querie.js');
          }
          $updated = true;
          $changes[] = "agregado 'querie.js' a priority";
        }

        // Asegurar que lang.js siempre esté en priority
        if (!in_array('lang.js', $priority, true)) {
          $priority[] = 'lang.js';
          $updated = true;
          $changes[] = "agregado 'lang.js' a priority";
        }

        $excludeList = isset($decoded['exclude']) && is_array($decoded['exclude']) ? $decoded['exclude'] : [];

        // Asegurar que uiFormUtils.js, http.js, confirmDialog.js y notification.js estén en priority si no fueron excluidos
        if (!in_array('uiFormUtils.js', $priority, true) && !in_array('uiFormUtils.js', $excludeList, true)) {
          $langIdx = array_search('lang.js', $priority, true);
          if ($langIdx !== false) {
            array_splice($priority, $langIdx + 1, 0, ['uiFormUtils.js']);
          } else {
            $priority[] = 'uiFormUtils.js';
          }
          $updated = true;
          $changes[] = "agregado 'uiFormUtils.js' a priority";
        }

        foreach (['http.js', 'confirmDialog.js', 'notification.js'] as $coreJsFile) {
          if (!in_array($coreJsFile, $priority, true) && !in_array($coreJsFile, $excludeList, true)) {
            $priority[] = $coreJsFile;
            $updated = true;
            $changes[] = "agregado '{$coreJsFile}' a priority";
          }
        }

        // Registrar nuevos componentes de formulario en defer si formComponents está activo y no fueron excluidos
        if (isset($decoded['functions']['defer']) && is_array($decoded['functions']['defer']) && array_key_exists('formComponents', $decoded['functions']['defer'])) {
          $newFormComponents = [
            'datePicker',
            'timePicker',
            'rangeSlider',
            'passwordInput',
            'otpCodeInput',
            'tagsInput',
            'stepperInput',
            'ratingInput',
            'fileDropzone',
            'multiStepForm',
          ];
          $addedComps = [];
          foreach ($newFormComponents as $compFn) {
            if (
              !array_key_exists($compFn, $decoded['functions']['defer'])
              && (!isset($decoded['functions']['async']) || !is_array($decoded['functions']['async']) || !array_key_exists($compFn, $decoded['functions']['async']))
              && !in_array($compFn . '.js', $excludeList, true)
            ) {
              $decoded['functions']['defer'][$compFn] = [];
              $addedComps[] = $compFn;
            }
          }
          if (!empty($addedComps)) {
            $updated = true;
            $changes[] = 'agregados componentes UI: ' . implode(', ', $addedComps);
          }
        }

        if ($updated) {
          $decoded['priority'] = $priority;
          if (empty($decoded['functions']['async'])) {
            $decoded['functions']['async'] = new \stdClass();
          }
          if (file_put_contents($jsConfigPath, json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))) {
            echo "🔧 Actualizado: jsConfig.json (" . implode(', ', $changes) . ")\n";
            return;
          }
        }
      }
      echo "⏭️  Saltado: jsConfig.json (ya existe)\n";
      return;
    }

    $content = json_encode([
      'priority' => ['aaSvgStore.js', 'querie.js', 'lang.js', 'uiFormUtils.js', 'http.js', 'confirmDialog.js', 'notification.js'],
      'exclude' => [],
      'functions' => [
        'defer' => new \stdClass(),
        'async' => new \stdClass()
      ]
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

    if (file_put_contents($jsConfigPath, $content)) {
      echo "✅ Creado: jsConfig.json\n";
    } else {
      echo "❌ Error: No se pudo crear jsConfig.json\n";
    }
  }

  /**
   * Sincroniza los scripts CLI del framework en el composer.json del proyecto derivado
   * sin alterar dependencias ni scripts personalizados existentes.
   */
  private function updateComposerScripts(): void
  {
    if ($this->isFrameworkRepo) {
      return;
    }

    $composerJsonPath = $this->basePath . '/composer.json';
    if (!file_exists($composerJsonPath)) {
      return;
    }

    $raw = (string)file_get_contents($composerJsonPath);
    $data = json_decode($raw, true);
    if (!is_array($data)) {
      return;
    }

    if (!isset($data['scripts']) || !is_array($data['scripts'])) {
      $data['scripts'] = [];
    }

    $standardScripts = [
      'init-app'           => '@php vendor/eber/framework/Base/ScriptComposer/InitAppStructure.php',
      'frame'              => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php',
      'serve'              => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php serve',
      'watch'              => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php watch',
      'routes:list'        => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php routes:list',
      'cache:clear'        => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php cache:clear',
      'test'               => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php test',
      'package'            => '@php vendor/eber/framework/Base/ScriptComposer/DeployPackage.php package',
      'deploy'             => '@php vendor/eber/framework/Base/ScriptComposer/DeployPackage.php deploy',
      'config:build'       => '@php vendor/eber/framework/Base/ScriptComposer/BuildConfig.php',
      'link'               => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php link',
      'theme:build'        => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php theme:build',
      'theme:studio'       => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php theme:studio',
      'min-script'         => '@php vendor/eber/framework/Base/ScriptComposer/MinJsCss.php',
      'create-table-mysql' => '@php vendor/eber/framework/Base/ScriptComposer/ConfigInitBdMySql.php',
      'create-table-pgsql' => '@php vendor/eber/framework/Base/ScriptComposer/ConfigInitBdPostgreSql.php',
      'migrate'            => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php migrate',
      'migrate:rollback'   => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php migrate:rollback',
      'migrate:status'     => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php migrate:status',
      'db:seed'            => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php db:seed',
      'queue:work'         => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php queue:work',
      'schedule:run'       => '@php vendor/eber/framework/Base/ScriptComposer/FrameCli.php schedule:run',
      'install-font'       => '@php vendor/eber/framework/Base/ScriptComposer/InstallFont.php',
      'reset-font'         => '@php vendor/eber/framework/Base/ScriptComposer/ResetFont.php',
      'update-geoip'       => '@php vendor/eber/framework/Base/ScriptComposer/UpdateGeoIp.php',
      'scan-routes'        => '@php vendor/eber/framework/Base/ScriptComposer/ScanRoutes.php',
      'security:audit'     => '@php vendor/eber/framework/Base/ScriptComposer/SecurityAudit.php',
      'convert-image'      => '@php vendor/eber/framework/Base/ScriptComposer/ConvertImage.php',
      'key:rotate'         => '@php vendor/eber/framework/Base/ScriptComposer/RotateKeys.php',
      'remote:health'      => '@php vendor/eber/framework/Base/ScriptComposer/RemoteCli.php health',
      'remote:geoip'       => '@php vendor/eber/framework/Base/ScriptComposer/RemoteCli.php geoip',
      'remote:db-info'     => '@php vendor/eber/framework/Base/ScriptComposer/RemoteCli.php db-info',
      'remote:db-pull'     => '@php vendor/eber/framework/Base/ScriptComposer/RemoteCli.php db-pull',
      'remote:db-truncate' => '@php vendor/eber/framework/Base/ScriptComposer/RemoteCli.php db-truncate',
      'remote:cache-clear' => '@php vendor/eber/framework/Base/ScriptComposer/RemoteCli.php cache-clear',
      'remote:logs'        => '@php vendor/eber/framework/Base/ScriptComposer/RemoteCli.php logs',
      'remote:logs-clear'  => '@php vendor/eber/framework/Base/ScriptComposer/RemoteCli.php logs-clear',
      'remote:sync-receiver' => '@php vendor/eber/framework/Base/ScriptComposer/RemoteCli.php sync-receiver',
      'make:controller'    => '@php vendor/eber/framework/Base/ScriptComposer/MakeCli.php controller',
      'make:model'         => '@php vendor/eber/framework/Base/ScriptComposer/MakeCli.php model',
      'make:component'     => '@php vendor/eber/framework/Base/ScriptComposer/MakeCli.php component',
      'make:middleware'    => '@php vendor/eber/framework/Base/ScriptComposer/MakeCli.php middleware',
      'make:migration'     => '@php vendor/eber/framework/Base/ScriptComposer/MakeCli.php migration',
      'make:seeder'        => '@php vendor/eber/framework/Base/ScriptComposer/MakeCli.php seeder',
      'lang:make'          => '@php vendor/eber/framework/Base/ScriptComposer/LangCli.php make',
      'lang:check'         => '@php vendor/eber/framework/Base/ScriptComposer/LangCli.php check',
      'lang:scan'          => '@php vendor/eber/framework/Base/ScriptComposer/LangCli.php scan',
      'lang:export'        => '@php vendor/eber/framework/Base/ScriptComposer/LangCli.php export',
      'lang:import'        => '@php vendor/eber/framework/Base/ScriptComposer/LangCli.php import',
    ];

    $added = 0;
    foreach ($standardScripts as $name => $cmd) {
      if (!isset($data['scripts'][$name])) {
        $data['scripts'][$name] = $cmd;
        $added++;
      }
    }

    if ($added > 0) {
      $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
      if (file_put_contents($composerJsonPath, $encoded) !== false) {
        echo "🔧 Actualizado: composer.json ({$added} scripts CLI añadidos)\n";
      }
    }
  }

  /**
   * Crea o sincroniza .htaccess con las cabeceras de seguridad y mitigaciones CVE críticas
   * sin sobrescribir reglas o configuraciones personalizadas del proyecto.
   */
  private function createHtaccess(): void
  {
    $htaccessPath = $this->basePath . '/.htaccess';

    if (file_exists($htaccessPath)) {
      $content = (string)file_get_contents($htaccessPath);
      $updated = $content;
      $changed = false;

      // 1. Inyectar mitigación php_flag session.upload_progress.enabled Off y zend.exception_ignore_args On si falta
      if (!str_contains($updated, 'session.upload_progress.enabled')) {
        $phpFlagBlock = <<<'HTACCESS'
DirectoryIndex index.php

# Mitigación contra CVE-2026-109618, CVE-2026-109619, CVE-2026-115560 y CVE-2026-129474
<IfModule mod_php.c>
  php_flag session.upload_progress.enabled Off
  php_flag zend.exception_ignore_args On
</IfModule>
<IfModule mod_php8.c>
  php_flag session.upload_progress.enabled Off
  php_flag zend.exception_ignore_args On
</IfModule>
HTACCESS;
        if (str_contains($updated, 'DirectoryIndex index.php')) {
          $updated = (string)preg_replace('/^DirectoryIndex\s+index\.php\r?$/m', $phpFlagBlock, $updated, 1);
          $changed = true;
        }
      } elseif (!str_contains($updated, 'zend.exception_ignore_args')) {
        $updated = (string)preg_replace(
          '/(php_flag\s+session\.upload_progress\.enabled\s+Off)/',
          "$1\n  php_flag zend.exception_ignore_args On",
          $updated
        );
        $changed = true;
      }

      // 2. Inyectar bloqueo RewriteCond contra PHP_SESSION_UPLOAD_PROGRESS y PATH_INFO .php/ si faltan
      if (!str_contains($updated, 'PHP_SESSION_UPLOAD_PROGRESS')) {
        $rewriteBlock = <<<'HTACCESS'
RewriteEngine On

# Bloquear vectores de inyección de estado de progreso de sesión (CVE-2026-109619 / CVE-2026-115560)
RewriteCond %{QUERY_STRING} PHP_SESSION_UPLOAD_PROGRESS [NC,OR]
RewriteCond %{HTTP_COOKIE} PHP_SESSION_UPLOAD_PROGRESS [NC]
RewriteRule ^ - [F,L]

# Bloquear encadenamiento PATH_INFO sobre scripts PHP (CVE-2026-129538)
RewriteCond %{REQUEST_URI} \.php[0-9]?/ [NC]
RewriteRule ^ - [F,L]
HTACCESS;
        if (str_contains($updated, 'RewriteEngine On')) {
          $updated = (string)preg_replace('/^RewriteEngine\s+On\r?$/m', $rewriteBlock, $updated, 1);
          $changed = true;
        }
      } elseif (!str_contains($updated, '\\.php[0-9]?/')) {
        $pathInfoBlock = <<<'HTACCESS'
# Bloquear encadenamiento PATH_INFO sobre scripts PHP (CVE-2026-129538)
RewriteCond %{REQUEST_URI} \.php[0-9]?/ [NC]
RewriteRule ^ - [F,L]
HTACCESS;
        if (preg_match('/^RewriteRule\s+\^\s+-\s+\[F,L\]\r?$/m', $updated)) {
          $updated = (string)preg_replace('/^(RewriteRule\s+\^\s+-\s+\[F,L\]\r?)$/m', "$1\n\n{$pathInfoBlock}", $updated, 1);
          $changed = true;
        } elseif (str_contains($updated, 'RewriteEngine On')) {
          $updated = (string)preg_replace('/^(RewriteEngine\s+On\r?)$/m', "$1\n\n{$pathInfoBlock}", $updated, 1);
          $changed = true;
        }
      }

      // 3. Asegurar bloqueo de archivos de configuración JSON, .user.ini y .phar del proyecto
      if (!str_contains($updated, 'jsConfig\\.json') || !str_contains($updated, 'providers\\.json') || !str_contains($updated, '\\.user\\.ini') || !str_contains($updated, '.*\\.phar')) {
        $legacyFilesMatch = '#<FilesMatch\s+"[^"]*\\\\\.env[^"]*">\s*.*?\s*</FilesMatch>#s';
        $hardenedFilesMatch = <<<'HTACCESS'
<FilesMatch "^(\.env|\.env\..*|\.user\.ini|\.git.*|composer\.(json|lock)|jsConfig\.json|providers\.json|preloadFonts\.json|deploy\.json|\.htaccess|.*\.vault\.php|.*\.key\.php|.*\.local\.json|.*\.sql|.*\.sqlite|.*\.log|.*\.cache|.*\.phar)$">
  <IfModule mod_authz_core.c>
    Require all denied
  </IfModule>
  <IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
  </IfModule>
</FilesMatch>
HTACCESS;
        if (preg_match($legacyFilesMatch, $updated)) {
          $updated = (string)preg_replace_callback($legacyFilesMatch, static fn(): string => $hardenedFilesMatch, $updated, 1);
          $changed = true;
        } elseif (str_contains($updated, 'RewriteEngine On')) {
          $updated = (string)preg_replace('/^(RewriteEngine\s+On\r?)$/m', $hardenedFilesMatch . "\n\n$1", $updated, 1);
          $changed = true;
        }
      }

      // 4. Asegurar bloqueo HTTP directo sobre App/*, Core/, Base/, Resources/, Bootstrap/, dist/ y backups/
      if (!str_contains($updated, 'App/(Config|Controllers') || !str_contains($updated, 'Database|Console|Requests') || !str_contains($updated, '|backups|')) {
        $internalRule = 'RewriteRule ^(Cache|Logs|Database|dist|backups|\.git|vendor|Bootstrap|Base|Core|Resources|App/(Config|Controllers|Models|Views|Middleware|Providers|Segment|Lang|Route|Safety|errorViews|DatabaseComponent|Components|Database|Console|Requests))(/|$) - [F,L,NC]';
        if (preg_match('/^RewriteRule\s+\^\(Cache\|[^\r\n]+$/m', $updated)) {
          $updated = (string)preg_replace('/^RewriteRule\s+\^\(Cache\|[^\r\n]+$/m', $internalRule, $updated, 1);
          $changed = true;
        } elseif (str_contains($updated, 'RewriteEngine On')) {
          $updated = (string)preg_replace('/^(RewriteEngine\s+On\r?)$/m', "$1\n\n{$internalRule}", $updated, 1);
          $changed = true;
        }
      }

      if ($changed && file_put_contents($htaccessPath, $updated) !== false) {
        echo "🔧 Actualizado: .htaccess (reglas de seguridad, CVE y bloqueo App/* sincronizados)\n";
      } else {
        echo "⏭️  Saltado: .htaccess (ya existe y está actualizado)\n";
      }

      $this->createUploadsHtaccess();
      return;
    }

    $frameworkHtaccess = __DIR__ . '/../../.htaccess';
    if (file_exists($frameworkHtaccess) && @copy($frameworkHtaccess, $htaccessPath)) {
      echo "✅ Creado: .htaccess\n";
    }

    $this->createUploadsHtaccess();
  }

  /**
   * Crea o asegura archivos .htaccess restrictivos en los directorios de subidas
   * para impedir ejecución de scripts y neutralizar activos HTML/SVG heredados.
   */
  private function createUploadsHtaccess(): void
  {
    if ($this->isFrameworkRepo) {
      return;
    }

    $uploadsHtaccess = <<<'HTACCESS'
# Protección de directorio de archivos subidos (desactivar ejecución de scripts)
Options -Indexes -ExecCGI

<IfModule mod_php.c>
  php_flag engine off
</IfModule>
<IfModule mod_php8.c>
  php_flag engine off
</IfModule>

<FilesMatch "\.(?i:php[0-9]?|phtml|phar|pl|py|jsp|asp|sh|cgi|htaccess)$">
  <IfModule mod_authz_core.c>
    Require all denied
  </IfModule>
  <IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
  </IfModule>
</FilesMatch>

<IfModule mod_headers.c>
  Header always set X-Content-Type-Options "nosniff"
  <FilesMatch "\.(?i:svg|svgz|html|htm|xhtml|xml|js|mjs)$">
    Header set Content-Disposition "attachment"
    Header set Content-Security-Policy "sandbox"
  </FilesMatch>
</IfModule>
HTACCESS;

    foreach (['Uploads', 'App/Public/Uploads'] as $relDir) {
      $dir = $this->basePath . '/' . $relDir;
      if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
      }
      $file = $dir . '/.htaccess';
      if (!file_exists($file) || !str_contains((string)@file_get_contents($file), 'php_flag engine off')) {
        if (@file_put_contents($file, $uploadsHtaccess) !== false) {
          echo "🛡️  Protegido: {$relDir}/.htaccess\n";
        }
      }
    }
  }

  /**
   * Crea o actualiza index.php aplicando protecciones de seguridad
   * (como sanitización anti-CRLF en FORCE_DOMAIN y Trusted Proxies) respetando el código existente.
   */
  private function createIndexPhp(): void
  {
    $indexPath = $this->basePath . '/index.php';

    if (file_exists($indexPath)) {
      if ($this->isFrameworkRepo) {
        echo "⏭️  Saltado: index.php (ya existe y estamos en el repositorio del framework)\n";
        return;
      }

      $content = (string)file_get_contents($indexPath);
      $updated = $content;
      $changed = false;

      // 1. Migración de ruta antigua de config.php a App/Config/config.php
      if (str_contains($updated, "require_once __DIR__ . '/config.php';")) {
        $updated = str_replace(
          "require_once __DIR__ . '/config.php';",
          "require_once __DIR__ . '/App/Config/config.php';",
          $updated
        );
        $changed = true;
      }

      // 2. Sanitización anti-CRLF Header Injection en redirección de FORCE_DOMAIN
      if (str_contains($updated, 'FORCE_DOMAIN') && str_contains($updated, '$_SERVER[\'REQUEST_URI\']') && !str_contains($updated, '$safeRequestUri')) {
        $pattern = '/header\(\s*["\']Location:\s*["\']\s*\.\s*\$protocol\s*\.\s*FORCE_DOMAIN\s*\.\s*\$_SERVER\[[\'"]REQUEST_URI[\'"]\]\s*\);/s';
        $replacement = <<<'PHP'
$safeRequestUri = str_replace(["\r", "\n", "%0d", "%0a", "%0D", "%0A"], '', (string)($_SERVER['REQUEST_URI'] ?? '/'));
        $safeRequestUri = '/' . ltrim($safeRequestUri, '/');
        header("Location: " . $protocol . FORCE_DOMAIN . $safeRequestUri);
PHP;
        $replaced = (string)preg_replace($pattern, $replacement, $updated, 1);
        if ($replaced !== $updated) {
          $updated = $replaced;
          $changed = true;
        }
      }

      // 3. Migrar detección HTTPS/producción antigua a helpers fail-closed de SecurityModule
      if (!str_contains($updated, 'SecurityModule::isHttpsRequest') && str_contains($updated, 'HTTP_X_FORWARDED_PROTO')) {
        $httpsPattern = '/\$isHttps\s*=\s*.*?(?:HTTP_X_FORWARDED_SSL|SERVER_PORT).*?;/s';
        $httpsReplacement = <<<'PHP'
$isHttps = class_exists(\Base\Module\SecurityModule::class)
    ? \Base\Module\SecurityModule::isHttpsRequest()
    : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443));
PHP;
        $replaced = (string)preg_replace($httpsPattern, $httpsReplacement, $updated, 1);
        if ($replaced !== $updated) {
          $updated = $replaced;
          $changed = true;
        }
      }

      if (!str_contains($updated, 'SecurityModule::isProduction')) {
        $prodPattern = '/\$isProd\s*=\s*defined\([\'"]ENVIRONMENT[\'"]\)[^;]+;/';
        $prodReplacement = <<<'PHP'
$isProd = class_exists(\Base\Module\SecurityModule::class)
    ? \Base\Module\SecurityModule::isProduction()
    : (defined('ENVIRONMENT') && in_array(strtolower((string)ENVIRONMENT), ['production', 'prod'], true));
PHP;
        $replaced = (string)preg_replace($prodPattern, $prodReplacement, $updated, 1);
        if ($replaced !== $updated) {
          $updated = $replaced;
          $changed = true;
        } elseif (str_contains($updated, "ENVIRONMENT === 'production'")) {
          $updated = str_replace(
            "ENVIRONMENT === 'production'",
            "in_array(strtolower((string)ENVIRONMENT), ['production', 'prod'], true)",
            $updated
          );
          $changed = true;
        }
      }

      if ($changed && file_put_contents($indexPath, $updated)) {
        echo "🔧 Actualizado: index.php (HTTPS TrustedProxy, fail-closed y redirecciones sincronizadas)\n";
      } else {
        echo "⏭️  Saltado: index.php (ya existe y está actualizado)\n";
      }
      return;
    }

    $content = <<<'PHP'
<?php

define('ROOT_PATH', str_replace('\\', '/', __DIR__));

require_once __DIR__ . '/vendor/autoload.php';

require_once __DIR__ . '/App/Config/config.php';

$isHttps = class_exists(\Base\Module\SecurityModule::class)
    ? \Base\Module\SecurityModule::isHttpsRequest()
    : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443));

$isProd = class_exists(\Base\Module\SecurityModule::class)
    ? \Base\Module\SecurityModule::isProduction()
    : (defined('ENVIRONMENT') && in_array(strtolower((string)ENVIRONMENT), ['production', 'prod'], true));
if ($isProd && defined('FORCE_DOMAIN') && !empty(FORCE_DOMAIN)) {
    $currentHost = $_SERVER['HTTP_HOST'] ?? '';
    if ($currentHost !== FORCE_DOMAIN) {
        $protocol = $isHttps ? "https://" : "http://";
        $safeRequestUri = str_replace(["\r", "\n", "%0d", "%0a", "%0D", "%0A"], '', (string)($_SERVER['REQUEST_URI'] ?? '/'));
        $safeRequestUri = '/' . ltrim($safeRequestUri, '/');
        header("HTTP/1.1 301 Moved Permanently");
        header("Location: " . $protocol . FORCE_DOMAIN . $safeRequestUri);
        exit();
    }
}

require_once __DIR__ . '/Bootstrap/App.php';

\Core\Route::run();
PHP;

    if (file_put_contents($indexPath, $content)) {
      echo "✅ Creado: index.php\n";
    } else {
      echo "❌ Error: No se pudo crear index.php\n";
    }
  }

  /**
   * Crea o sincroniza .gitignore asegurando que todas las reglas esenciales
   * (seguridad, base de datos local, temporales y subidas) estén presentes
   * sin alterar las reglas personalizadas del proyecto.
   */
  private function createGitignore(): void
  {
    if ($this->isFrameworkRepo) {
      return;
    }

    $gitignorePath = $this->basePath . '/.gitignore';

    $essentialIgnores = [
      '/vendor/',
      '.env',
      '.env.*',
      '!.env.example',
      '*.vault.php',
      '*.key.php',
      'App/Config/compiled.config.php',
      'App/Config/secrets.vault.php',
      'App/Config/*.local.json',
      'App/Safety/vault.key.php',
      'deploy.php',
      'deploy.json',
      '/dist/',
      '/backups/',
      '*.zip',
      '/App/Public/Min/',
      '/Cache/*',
      '/Logs/*',
      '/Uploads/*',
      '/Database/*',
      '*.mmdb',
      '*.sqlite',
      '*.sqlite-wal',
      '*.sqlite-shm',
      '.vscode/',
    ];

    if (file_exists($gitignorePath)) {
      $content = (string)file_get_contents($gitignorePath);
      $missing = [];
      foreach ($essentialIgnores as $pattern) {
        $escaped = preg_quote($pattern, '/');
        if (!preg_match('/(^|\r?\n)\s*' . $escaped . '\s*($|\r?\n)/', $content)) {
          // Si ya existe una variante equivalente, considerarla cubierta
          if ($pattern === '/vendor/' && (str_contains($content, '/vendor/*') || str_contains($content, 'vendor/'))) {
            continue;
          }
          if (($pattern === '/Uploads/' || $pattern === '/Uploads/*') && (str_contains($content, '/Uploads/*') || str_contains($content, '/Uploads/'))) {
            continue;
          }
          if (($pattern === '/Cache/' || $pattern === '/Cache/*') && (str_contains($content, '/Cache/*') || str_contains($content, '/Cache/'))) {
            continue;
          }
          if (($pattern === '/Logs/' || $pattern === '/Logs/*') && (str_contains($content, '/Logs/*') || str_contains($content, '/Logs/'))) {
            continue;
          }
          if (($pattern === '/Database/' || $pattern === '/Database/*') && (str_contains($content, '/Database/*') || str_contains($content, '/Database/'))) {
            continue;
          }
          if ($pattern === '/backups/' && (str_contains($content, '/backups/') || str_contains($content, 'backups/'))) {
            continue;
          }
          $missing[] = $pattern;
        }
      }

      if (!empty($missing)) {
        $append = "\n# Reglas esenciales del framework (sincronizadas por InitAppStructure)\n" . implode("\n", $missing) . "\n";
        if (file_put_contents($gitignorePath, rtrim($content) . "\n" . $append)) {
          echo "🔧 Actualizado: .gitignore (agregadas " . count($missing) . " reglas esenciales faltantes: " . implode(', ', $missing) . ")\n";
        }
      } else {
        echo "⏭️  Saltado: .gitignore (ya existe y está actualizado)\n";
      }
      return;
    }

    $content = <<<'GITIGNORE'
/vendor/
.env
.env.*
!.env.example
*.vault.php
*.key.php
App/Config/compiled.config.php
App/Config/secrets.vault.php
App/Config/*.local.json
App/Safety/vault.key.php
deploy.php
deploy.json
/dist/
/backups/
/App/Public/Min/
/Cache/*
!/Cache/.gitkeep
/Logs/*
!/Logs/.gitkeep
/Uploads/*
!/Uploads/.gitkeep
/Database/*
!/Database/.gitkeep
*.mmdb
*.sqlite
*.sqlite-wal
*.sqlite-shm
*.zip
.vscode/
GITIGNORE;

    if (file_put_contents($gitignorePath, $content)) {
      echo "✅ Creado: .gitignore\n";
    } else {
      echo "❌ Error: No se pudo crear .gitignore\n";
    }
  }

  /**
   * Copia o actualiza el AGENTS_PROJECTS.md del framework como AGENTS.md al proyecto.
   * Si AGENTS.md ya existe y no tiene personalizaciones exclusivas del usuario,
   * lo mantiene sincronizado con las últimas convenciones y herramientas del framework.
   */
  private function copyAgentsFile(): void
  {
    $source = __DIR__ . '/../../AGENTS_PROJECTS.md';
    $dest = $this->basePath . '/AGENTS.md';

    if ($this->isFrameworkRepo) {
      echo "⏭️  Saltado: AGENTS.md (repo del framework, usa su propia guía)\n";
      return;
    }

    if (file_exists($dest)) {
      if (file_exists($source)) {
        $srcContent = (string)file_get_contents($source);
        $destContent = (string)file_get_contents($dest);
        if ($srcContent !== $destContent) {
          // Si el usuario no agregó una sección de reglas personalizadas explícitas, sincronizar
          if (!str_contains($destContent, '<!-- CUSTOM_PROJECT_RULES -->')) {
            @copy($source, $dest);
            echo "🔧 Actualizado: AGENTS.md (guía de convenciones sincronizada con el framework)\n";
            return;
          }
        }
      }
      echo "⏭️  Saltado: AGENTS.md (ya existe y está actualizado)\n";
      return;
    }

    if (!file_exists($source)) {
      echo "⚠️  No se encontró el template AGENTS.md en: {$source}\n";
      return;
    }

    if (@copy($source, $dest)) {
      echo "✅ Creado: AGENTS.md (guía de trabajo del proyecto)\n";
    } else {
      echo "❌ Error: No se pudo crear AGENTS.md\n";
    }
  }

  /**
   * Crea deploy.php en la raíz del proyecto para habilitar 'frame deploy' inmediatamente.
   */
  private function createDeployReceiver(): void
  {
    if ($this->isFrameworkRepo) {
      return;
    }

    $deployFile = $this->basePath . '/deploy.php';
    if (file_exists($deployFile)) {
      $deployContent = (string)@file_get_contents($deployFile);
      if (!str_contains($deployContent, 'DEPLOY_ENABLED') || !str_contains($deployContent, 'OPSYS_UNIX')) {
        echo "⚠️  Aviso de seguridad: Tu 'deploy.php' existente proviene de una versión anterior sin bloqueo GET 404, rate-limiting ni validación anti-symlinks/ZipBomb.\n";
        echo "   Recomendado: elimínalo y ejecuta 'frame init' para regenerarlo, o agrega DEPLOY_ENABLED=\"false\" en tu .env de producción.\n";
      } elseif (!str_contains($deployContent, 'X_DEPLOY_ACTION')) {
        echo "ℹ️  Aviso: Tu 'deploy.php' aún no soporta operaciones remotas ('frame remote:*').\n";
        echo "   Ejecuta 'frame remote:sync-receiver' para regenerarlo conservando tu token y súbelo una única vez a producción.\n";
      } else {
        echo "⏭️  Saltado: deploy.php (ya existe)\n";
      }
      return;
    }

    $token = bin2hex(random_bytes(16));
    $envPath = $this->basePath . '/.env';
    if (file_exists($envPath)) {
      if (!class_exists(\Base\Module\EnvModule::class) && is_file(__DIR__ . '/../Module/EnvModule.php')) {
        require_once __DIR__ . '/../Module/EnvModule.php';
      }
      $envToken = trim((string)(\Base\Module\EnvModule::get($envPath, 'DEPLOY_TOKEN', '')));
      if ($envToken !== '') {
        $token = $envToken;
      }
    }

    $deployClassFile = __DIR__ . '/DeployPackage.php';
    if (file_exists($deployClassFile)) {
      require_once $deployClassFile;
      $template = DeployPackage::getDeployReceiverTemplate($token);
      if (file_put_contents($deployFile, $template)) {
        echo "✅ Creado: deploy.php (receptor de despliegue con token configurado)\n";
      }
    }
  }

  /**
   * Crea tests/bootstrap.php en proyectos derivados si aún no existe,
   * permitiendo ejecutar suites Unit/Feature con 'frame test' y Base\Testing\TestCase.
   */
  private function createTestBootstrap(): void
  {
    if ($this->isFrameworkRepo) {
      return;
    }

    $bootstrapFile = $this->basePath . '/tests/bootstrap.php';
    if (file_exists($bootstrapFile)) {
      echo "⏭️  Saltado: tests/bootstrap.php (ya existe)\n";
      return;
    }

    if (!is_dir(dirname($bootstrapFile))) {
      @mkdir(dirname($bootstrapFile), 0755, true);
    }

    $content = <<<'PHP'
<?php

/**
 * Bootstrap de pruebas para proyecto derivado (Unit / Feature).
 * Compatible con 'frame test' y Base\Testing\TestCase.
 */

if (!defined('ROOT_PATH')) {
  define('ROOT_PATH', str_replace('\\', '/', dirname(__DIR__)));
}

$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';
putenv('APP_ENV=testing');

if (!defined('ENVIRONMENT')) {
  define('ENVIRONMENT', 'testing');
}
if (!defined('APP_ENV')) {
  define('APP_ENV', 'testing');
}

require_once ROOT_PATH . '/vendor/autoload.php';

if (is_file(ROOT_PATH . '/App/Config/config.php')) {
  require_once ROOT_PATH . '/App/Config/config.php';
} elseif (is_file(ROOT_PATH . '/vendor/eber/framework/config.php')) {
  require_once ROOT_PATH . '/vendor/eber/framework/config.php';
}

if (!class_exists('ModularSuiteRunner', false)) {
  /**
   * Ejecutor ligero de casos de prueba modulares compatible con FrameCli::handleTest().
   */
  class ModularSuiteRunner
  {
    private string $suiteName;
    private int $passed = 0;
    private int $failed = 0;
    private int $skipped = 0;
    private string $filter = '';

    public function __construct(string $suiteName)
    {
      $this->suiteName = $suiteName;
      $envFilter = getenv('FRAME_TEST_FILTER');
      if (is_string($envFilter) && trim($envFilter) !== '') {
        $this->filter = trim($envFilter);
      } else {
        global $argv;
        foreach (($argv ?? []) as $arg) {
          if (str_starts_with((string)$arg, '--filter=')) {
            $this->filter = trim(substr((string)$arg, 9));
            break;
          }
        }
      }
    }

    public function test(string $name, callable $callback): void
    {
      if ($this->filter !== '' && stripos($this->suiteName . ' ' . $name, $this->filter) === false) {
        $this->skipped++;
        return;
      }

      echo "  🧪 {$name}... ";
      try {
        $callback($this);
        echo "\033[32m[OK]\033[0m\n";
        $this->passed++;
      } catch (\Throwable $e) {
        echo "\033[31m[FALLÓ]\033[0m\n";
        echo "     ⚠️  " . $e->getMessage() . " ({$e->getFile()}:{$e->getLine()})\n";
        $this->failed++;
      }
    }

    public function assert(bool $condition, string $message = 'La aserción falló'): void
    {
      if (!$condition) {
        throw new \RuntimeException($message);
      }
    }

    public function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
      if ($expected !== $actual) {
        $prefix = $message !== '' ? ($message . ': ') : '';
        throw new \RuntimeException(
          $prefix . 'se esperaba ' . var_export($expected, true) . ', se obtuvo ' . var_export($actual, true)
        );
      }
    }

    public function finish(): bool
    {
      echo "📊 [{$this->suiteName}] Exitosas: {$this->passed} | Fallidas: {$this->failed}"
        . ($this->skipped > 0 ? " | Omitidas: {$this->skipped}" : '') . "\n";
      return $this->failed === 0;
    }
  }
}
PHP;

    if (@file_put_contents($bootstrapFile, $content) !== false) {
      echo "✅ Creado: tests/bootstrap.php (listo para suites Unit/Feature con frame test)\n";
    }
  }

  public static function run(?string $basePath = null): bool
  {
    $init = new self($basePath);
    return $init->create();
  }
}

// Ejecutar si se llama directamente desde CLI
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['argv'][0] ?? '')) {
  InitAppStructure::run();
}
