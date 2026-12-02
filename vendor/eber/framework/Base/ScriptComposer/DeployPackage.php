<?php

/**
 * Gestor de Despliegue y Empaquetado para Eber Framework.
 * 
 * Comandos:
 *   frame package                 -> Genera el ZIP completo inicial para cPanel/Hosting.
 *   frame deploy                  -> Despliega código actualizado vía HTTP POST a deploy.php.
 *   frame deploy --all            -> Despliega código y vendor/ vía HTTP POST.
 */

if (php_sapi_name() !== 'cli') {
  die("Este script solo puede ejecutarse desde la interfaz de comandos (CLI).\n");
}

class DeployPackage
{
  /**
   * Rutas de herramientas de diseño (Theme Studio) y documentación excluidas de producción.
   *
   * @var array<int, string>
   */
  public const EXCLUDED_STUDIO_PATHS = [
    'Base/Studio/',
    'Base/ScriptComposer/',
    'Base/Views/themeStudio.php',
    'Base/Control/ThemeStudioControl.php',
    'Docs/',
    'tests/',
    'vendor/eber/framework/Base/Studio/',
    'vendor/eber/framework/Base/ScriptComposer/',
    'vendor/eber/framework/Base/Views/themeStudio.php',
    'vendor/eber/framework/Base/Control/ThemeStudioControl.php',
    'vendor/eber/framework/Docs/',
    'vendor/eber/framework/tests/',
  ];

  /**
   * Respuestas explícitas aceptadas para confirmar un despliegue a producción.
   *
   * @var array<int, string>
   */
  public const DEPLOY_CONFIRMATION_ANSWERS = ['yes', 'y', 'Yes', 'YES'];

  /**
   * Archivos específicos dentro de directorios excluidos que deben conservarse en producción
   * (ej. font-project.css como catálogo de fuentes instaladas para selectores runtime).
   *
   * @var array<int, string>
   */
  public const PRODUCTION_INCLUDE_OVERRIDES = [
    'App/Public/Css/font-project.css',
  ];

  private string $basePath;
  private string $projectName;
  private string $frameworkPath;

  /**
   * Valida si la respuesta ingresada por el usuario confirma explícitamente el despliegue.
   *
   * @param string $input Texto ingresado por consola.
   * @return bool
   */
  public static function isDeployConfirmed(string $input): bool
  {
    return in_array(trim($input), self::DEPLOY_CONFIRMATION_ANSWERS, true);
  }

  /**
   * Determina si una ruta relativa pertenece a Theme Studio o Docs y debe excluirse de producción.
   *
   * @param string $relativePath Ruta relativa dentro del paquete o proyecto.
   * @return bool
   */
  public static function isExcludedStudioPath(string $relativePath): bool
  {
    $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');
    if ($normalized === '') {
      return false;
    }
    foreach (self::EXCLUDED_STUDIO_PATHS as $excluded) {
      $cleanExcluded = rtrim($excluded, '/');
      if ($normalized === $cleanExcluded || str_starts_with($normalized, $cleanExcluded . '/')) {
        return true;
      }
    }
    return false;
  }

  /**
   * Asegura la carga de EnvModule, RemoteDeployClient y SafeHttpClient sin depender del autoloader.
   */
  private static function ensureSupportModules(): void
  {
    if (!class_exists(\Base\Module\EnvModule::class) && is_file(__DIR__ . '/../Module/EnvModule.php')) {
      require_once __DIR__ . '/../Module/EnvModule.php';
    }
    if (!class_exists(\Base\Module\Security\SafeHttpClient::class) && is_file(__DIR__ . '/../Module/Security/SafeHttpClient.php')) {
      require_once __DIR__ . '/../Module/Security/SafeHttpClient.php';
    }
    if (!class_exists(\Base\Module\RemoteDeployClient::class) && is_file(__DIR__ . '/../Module/RemoteDeployClient.php')) {
      require_once __DIR__ . '/../Module/RemoteDeployClient.php';
    }
  }

  public function __construct(?string $basePath = null)
  {
    $this->basePath = rtrim(str_replace('\\', '/', $basePath ?? (string)getcwd()), '/');
    $this->projectName = basename($this->basePath);
    $this->frameworkPath = str_replace('\\', '/', dirname(__DIR__, 2));

    // Cargar autoloader de Composer si está disponible (para CaBundle y utilidades)
    $autoload = file_exists($this->basePath . '/vendor/autoload.php')
      ? $this->basePath . '/vendor/autoload.php'
      : $this->frameworkPath . '/vendor/autoload.php';
    if (file_exists($autoload)) {
      require_once $autoload;
    }
    self::ensureSupportModules();

    // Si hay composer.json, intentar leer el nombre del paquete
    $composerJson = $this->basePath . '/composer.json';
    if (file_exists($composerJson)) {
      $data = json_decode((string)file_get_contents($composerJson), true);
      if (!empty($data['name'])) {
        $parts = explode('/', $data['name']);
        $this->projectName = end($parts);
      }
    }
  }

  public function run(array $args): void
  {
    require_once __DIR__ . '/FrameworkGuard.php';
    \Base\ScriptComposer\FrameworkGuard::abortIfFrameworkRepo("'frame package/deploy'", $this->basePath);

    $action = strtolower($args[1] ?? 'package');

    if ($action === 'deploy') {
      $includeVendor = in_array('--all', $args, true);
      $allowInsecureSsl = in_array('--allow-insecure-ssl', $args, true);
      $allowInsecureHttp = in_array('--allow-insecure-http', $args, true);
      $includeConfig = in_array('--config', $args, true);
      $rotateKey = in_array('--rotate-key', $args, true);
      $skipConfigBackup = in_array('--no-config-backup', $args, true);
      $this->runDeploy($includeVendor, $allowInsecureSsl, $includeConfig, $rotateKey, $allowInsecureHttp, $skipConfigBackup);
    } elseif ($action === 'package' || $action === 'init') {
      $this->runPackage();
    } else {
      echo "Comando no reconocido. Uso: frame package | frame deploy [--all] [--config] [--rotate-key] [--allow-insecure-ssl] [--allow-insecure-http]\n";
      exit(1);
    }
  }

  /**
   * Obtiene la lista de librerías activas desde App/Config/loadLibraryJsConfiguration.php.
   *
   * @return array<int, string>
   */
  private function getActiveLibraries(): array
  {
    $libConfig = $this->basePath . '/App/Config/loadLibraryJsConfiguration.php';
    if (!is_file($libConfig)) {
      return [];
    }
    $loaded = require $libConfig;
    if (!is_array($loaded)) {
      return [];
    }
    $active = [];
    foreach ($loaded as $key => $val) {
      if (is_string($val) && $val !== '') {
        $active[] = $val;
      } elseif (is_string($key) && ($val === true || is_array($val))) {
        $active[] = $key;
      }
    }
    return array_values(array_unique($active));
  }

  /**
   * Construye la lista de rutas excluidas para mantener el paquete de producción ultra ligero.
   *
   * @return array<int, string>
   */
  private function getProductionExcludePaths(
    bool $includeConfig,
    bool $includeVaultKey,
    bool $includeCompiledConfig = false
  ): array {
    $excludes = [
      'backups',
      'dist',
      'App/Public/Uploads',
      'App/Public/Css',
      'App/Public/Js',
      'App/Config/theme.json',
      'App/Config/.studio.production.local.json',
      'App/Config/.studio.logs.local.json',
      'App/Config/.gitignore',
      'App/Safety/.gitignore',
      'vendor/eber/framework/Resources/Css',
      'vendor/eber/framework/Resources/Js',
      'vendor/eber/framework/Resources/Ico',
      'vendor/eber/framework/Resources/Library',
      'vendor/eber/framework/Resources/Img',
    ];

    if (!$includeConfig && !$includeCompiledConfig) {
      $excludes[] = 'App/Config/compiled.config.php';
    }
    if (!$includeConfig) {
      $excludes[] = 'App/Config/secrets.vault.php';
    }
    if (!$includeVaultKey) {
      $excludes[] = 'App/Safety/vault.key.php';
    }

    // Podar librerías inactivas dentro de App/Rsc/Library/
    $libDir = $this->basePath . '/App/Rsc/Library';
    if (is_dir($libDir)) {
      $activeLibs = $this->getActiveLibraries();
      foreach (scandir($libDir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
          continue;
        }
        $full = $libDir . '/' . $entry;
        if (is_dir($full) && !in_array($entry, $activeLibs, true)) {
          $excludes[] = 'App/Rsc/Library/' . $entry;
        }
      }
    }

    return $excludes;
  }

  /**
   * Genera el ZIP completo inicial para subir una única vez al hosting (cPanel).
   * Incluye App (podado), Bootstrap, vendor, Database (SQLite), Uploads, configuración compilada + Vault cifrado y deploy.php.
   */
  public function runPackage(): void
  {
    echo "\n======================================================\n";
    echo "📦 FRAME — GENERADOR DE PRIMER DESPLIEGUE (ZIP)\n";
    echo "======================================================\n\n";

    echo "🔍 Proyecto detectado: {$this->projectName}\n";
    echo "📁 Directorio local:   {$this->basePath}\n\n";

    // 1. Compilar assets locales antes de empaquetar
    echo "🎨 Compilando assets JIT (min-script)...\n";
    $this->runMinScript();

    // 2. Asegurar existencia de deploy.php con token secreto
    $deployToken = $this->ensureDeployReceiverFile();

    // 3. Asegurar estructura de carpetas persistentes (Database con SQLite, Uploads)
    $this->ensurePersistentDirectories();

    // 4. Asegurar que .env tenga SEED y DEPLOY_TOKEN generados en local
    $this->ensureProjectEnv($deployToken);

    // 5. Compilar configuración no sensible y Vault cifrado AEAD para producción
    $hasCompiledVault = false;
    if (class_exists(\Base\Studio\Services\ConfigCompilerService::class)) {
      echo "🔐 Compilando configuración de producción y Vault AEAD...\n";
      $compileRes = \Base\Studio\Services\ConfigCompilerService::compile($this->basePath);
      if (!empty($compileRes['success'])) {
        $hasCompiledVault = true;
        echo "   ✓ Algoritmo: {$compileRes['cipher']} ({$compileRes['envCount']} vars + {$compileRes['secretsCount']} secretos cifrados)\n";
      } else {
        echo "   ⚠️  No se pudo compilar el Vault (" . ($compileRes['message'] ?? 'error') . "). Se incluirá .env como respaldo.\n";
      }
    }

    // 6. Crear carpeta de salida 'dist/'
    $distDir = $this->basePath . '/dist';
    if (!is_dir($distDir)) {
      @mkdir($distDir, 0755, true);
    }

    $zipFileName = "{$this->projectName}-primer-despliegue.zip";
    $zipFilePath = "{$distDir}/{$zipFileName}";

    if (file_exists($zipFilePath)) {
      echo "♻️  Se detectó un archivo ZIP previo ('dist/{$zipFileName}'). Eliminando versión antigua para generar un paquete nuevo y actualizado...\n";
      @unlink($zipFilePath);
    }

    echo "\n⏳ Empaquetando proyecto ligero en 'dist/{$zipFileName}'...\n";
    echo "🛡️  Excluyendo Base/Studio/, Docs/, tests/, ScriptComposer/, fuentes sin minificar y librerías inactivas...\n";

    $zip = new ZipArchive();
    if ($zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
      echo "❌ Error: No se pudo crear el archivo ZIP en {$zipFilePath}\n";
      exit(1);
    }

    // Crear carpetas vacías requeridas en el ZIP para que el servidor tenga la estructura lista
    $zip->addEmptyDir('Database');
    $zip->addEmptyDir('Uploads');
    $zip->addEmptyDir('Cache');
    $zip->addEmptyDir('Cache/Views');
    $zip->addEmptyDir('Logs');
    $zip->addEmptyDir('Logs/UserLog');
    $zip->addEmptyDir('Logs/VisitLog');

    // Archivos y carpetas a incluir en el primer despliegue
    $includeItems = [
      'App',
      'Bootstrap',
      'Database',
      'Uploads',
      'vendor',
      'index.php',
      '.htaccess',
      'providers.json',
      'deploy.php'
    ];

    if (!$hasCompiledVault) {
      $includeItems[] = '.env';
      $includeItems[] = 'jsConfig.json';
    }

    // Opcionales si existen en la raíz
    if (file_exists($this->basePath . '/config.php')) {
      $includeItems[] = 'config.php';
    }
    if (file_exists($this->basePath . '/composer.json')) {
      $includeItems[] = 'composer.json';
    }

    $excludes = $this->getProductionExcludePaths(true, true);

    $fileCount = 0;
    foreach ($includeItems as $item) {
      if (self::isExcludedStudioPath($item)) {
        continue;
      }
      $fullPath = $this->basePath . '/' . $item;
      if (is_dir($fullPath)) {
        $fileCount += $this->addDirectoryToZip($zip, $fullPath, $item, $excludes);
      } elseif (is_file($fullPath)) {
        $zip->addFile($fullPath, $item);
        $fileCount++;
      }
    }

    $zip->close();

    $sizeMb = round(filesize($zipFilePath) / (1024 * 1024), 2);

    echo "\n======================================================\n";
    echo "🎉 ¡ZIP INICIAL GENERADO CON ÉXITO!\n";
    echo "======================================================\n";
    echo "📦 Archivo:     dist/{$zipFileName}\n";
    echo "📊 Tamaño:      {$sizeMb} MB ({$fileCount} archivos)\n";
    echo "🔑 Token Deploy: {$deployToken}\n";
    echo "🗄️  Base de Datos: Incluida en Database/\n";
    if ($hasCompiledVault) {
      echo "🔐 Configuración: Compilada + Vault cifrado en App/Config/ (sin .env en texto plano)\n";
    } else {
      echo "📄 Configuración: Archivo .env incluido en la raíz\n";
    }
    echo "======================================================\n\n";

    echo "👉 PASOS PARA EL SERVIDOR (Una única vez):\n";
    echo "   1. Sube 'dist/{$zipFileName}' a la carpeta de tu proyecto en public_html.\n";
    echo "   2. Descomprímelo en el servidor (incluye tu configuración compilada, Vault cifrado y Database/).\n";
    echo "   3. Agrega en tu archivo local '.env' la URL de tu sitio para futuros deploys:\n";
    echo "      DEPLOY_URL=https://tudominio.com/deploy.php\n\n";
    echo "✨ A partir de ahora, solo ejecutarás 'frame deploy' (o 'frame deploy --config' si editas variables).\n";
  }

  /**
   * Despliega actualizaciones continuas de código hacia el servidor sin tocar Database/ ni Uploads/.
   */
  public function runDeploy(
    bool $includeVendor = false,
    bool $allowInsecureSsl = false,
    bool $includeConfig = false,
    bool $rotateKey = false,
    bool $allowInsecureHttp = false,
    bool $skipConfigBackup = false
  ): void {
    echo "\n======================================================\n";
    echo "🚀 FRAME — DESPLIEGUE RÁPIDO DE CÓDIGO\n";
    echo "======================================================\n\n";

    if ($rotateKey) {
      $includeConfig = true;
    }

    // 1. Leer configuración desde .env local, perfil producción o deploy.json
    $config = $this->loadDeployConfig();

    if (empty($config['url']) || empty($config['token'])) {
      echo "❌ Error: Configuración de despliegue incompleta.\n";
      echo "   Debes definir en tu archivo .env local:\n";
      echo "   DEPLOY_URL=https://tudominio.com/deploy.php\n";
      echo "   DEPLOY_TOKEN=tu_token_secreto\n";
      echo "   SEED=tu_semilla_secreta\n\n";
      exit(1);
    }

    if (strlen($config['token']) < 16) {
      echo "❌ Error: DEPLOY_TOKEN no cumple la longitud mínima segura (16+ caracteres).\n\n";
      exit(1);
    }

    $deployUrl = \Base\Module\RemoteDeployClient::normalizeDeployUrl($config['url']);
    $deployToken = $config['token'];
    $httpOptIn = $allowInsecureHttp || !empty($config['allow_insecure_http']);

    $lowerUrl = strtolower($deployUrl);
    if (str_starts_with($lowerUrl, 'http://')) {
      $host = strtolower(trim((string)(parse_url($deployUrl, PHP_URL_HOST) ?? ''), '[]'));
      $isLocalHost = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
      $isDevEnv = in_array(strtolower(trim((string)(getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? '')))), ['dev', 'development', 'local', 'testing', 'test'], true);
      if (!$httpOptIn || (!$isLocalHost && !$isDevEnv)) {
        echo "❌ Bloqueado por seguridad: el despliegue requiere HTTPS obligatorio ({$deployUrl}).\n";
        echo "   Usa https:// en DEPLOY_URL (o --allow-insecure-http / DEPLOY_ALLOW_INSECURE_HTTP=true únicamente en localhost/dev).\n\n";
        exit(1);
      }
    } elseif (!str_starts_with($lowerUrl, 'https://')) {
      echo "❌ Error: DEPLOY_URL inválida ('{$deployUrl}'). Debe comenzar con https://.\n\n";
      exit(1);
    }

    echo "🎯 Servidor destino: {$deployUrl}\n";
    echo "📦 Modo:            " . ($includeVendor ? "Completo (Código + vendor/)" : "Ligero (Solo código compilado App/)") . ($includeConfig ? " + Config/Vault" : "") . ($rotateKey ? " + Rotación Master Key" : "") . "\n\n";

    if (!$this->confirmDeploy()) {
      echo "\n🛑 Despliegue cancelado. No se compiló ni envió ningún cambio al servidor.\n\n";
      return;
    }
    echo "\n";

    if (empty($config['seed']) || strlen($config['seed']) < 16) {
      echo "❌ Error: SEED ausente o no cumple la longitud mínima segura (16+ caracteres) en .env local.\n\n";
      exit(1);
    }
    $deploySeed = $config['seed'];

    // 2. Compilar assets locales
    echo "🎨 Compilando assets JIT (min-script)...\n";
    $this->runMinScript();

    // 3. Recompilar configuración y Vault si se solicitó --config o --rotate-key,
    //    o sincronizar jsConfig y librerías en compiled.config.php si ya existe.
    $includeCompiledConfig = false;
    if ($includeConfig && !$skipConfigBackup && class_exists(\Base\Studio\Services\ConfigBackupService::class)) {
      echo "🕒 Respaldando configuración previa en backups/config/ (30 días, solo local)...\n";
      $backupRes = \Base\Studio\Services\ConfigBackupService::createPreDeployBackup($this->basePath);
      if (!empty($backupRes['created']) && !empty($backupRes['backup']['id'])) {
        echo "   ✓ Backup local creado: " . $backupRes['backup']['id'] . "\n";
      } elseif (!empty($backupRes['skipped'])) {
        echo "   ✓ " . ($backupRes['message'] ?? 'Sin cambios respecto al último backup.') . "\n";
      }
    }
    if ($includeConfig && class_exists(\Base\Studio\Services\ConfigCompilerService::class)) {
      echo "🔐 Recompilando configuración de producción y Vault AEAD...\n";
      $compileRes = \Base\Studio\Services\ConfigCompilerService::compile($this->basePath, null, $rotateKey);
      if (empty($compileRes['success'])) {
        echo "❌ Error compilando configuración: " . ($compileRes['message'] ?? 'desconocido') . "\n";
        exit(1);
      }
      $includeCompiledConfig = true;
      echo "   ✓ Vault actualizado ({$compileRes['cipher']})\n";
    } else {
      $includeCompiledConfig = $this->syncCompiledJsForDeploy(false);
    }

    // 4. Crear ZIP temporal de actualización
    $tempZip = sys_get_temp_dir() . '/frame_update_' . uniqid() . '.zip';
    try {
      $fileCount = $this->createUpdateZip($tempZip, $includeVendor, $includeConfig, $rotateKey, $includeCompiledConfig);
    } catch (\RuntimeException $e) {
      echo "❌ Error al crear paquete temporal de despliegue.\n";
      exit(1);
    }

    $zipKb = round(filesize($tempZip) / 1024, 2);
    echo "\n📦 Paquete ligero generado: {$zipKb} KB ({$fileCount} archivos).\n";
    echo "🛡️  PROTECCIÓN ACTIVA: Database/, Uploads/, *.mmdb (GeoIP), .env, Base/Studio/, Docs/ y librerías inactivas excluidos.\n";

    // Pre-validación local contra el límite anti-ZipBomb de deploy.php (32 MB por archivo individual)
    $oversizedEntries = [];
    $inspectZip = new ZipArchive();
    if ($inspectZip->open($tempZip) === true) {
      $maxSingle = 32 * 1024 * 1024;
      for ($i = 0; $i < $inspectZip->numFiles; $i++) {
        $st = $inspectZip->statIndex($i);
        $entrySize = (int)($st['size'] ?? 0);
        if ($entrySize > $maxSingle) {
          $oversizedEntries[] = ($st['name'] ?? '?') . ' (' . round($entrySize / (1024 * 1024), 2) . ' MB)';
        }
      }
      $inspectZip->close();
    }
    if (!empty($oversizedEntries)) {
      @unlink($tempZip);
      echo "\n❌ Despliegue abortado antes de transferir: los siguientes archivos exceden el límite de 32 MB por archivo:\n";
      foreach ($oversizedEntries as $ov) {
        echo "   • {$ov}\n";
      }
      echo "\n💡 Sugerencia: excluye archivos pesados o sincroniza GeoIP con 'frame remote:geoip'.\n\n";
      exit(1);
    }

    echo "\n⏳ Transfiriendo y actualizando servidor...\n";

    // 5. Enviar vía cURL por HTTP POST
    $response = $this->sendPackage($deployUrl, $deployToken, $tempZip, $allowInsecureSsl, $rotateKey, $deploySeed, $httpOptIn);
    @unlink($tempZip);

    if ($response['success']) {
      echo "\n======================================================\n";
      echo "🎉 ¡DESPLIEGUE COMPLETADO CON ÉXITO!\n";
      echo "======================================================\n";
      echo "⏱️  Tiempo/Respuesta del servidor: " . ($response['message'] ?? 'OK') . "\n";
      echo "📁 Archivos actualizados:         " . ($response['extracted_files'] ?? $fileCount) . "\n\n";
    } else {
      echo "\n❌ Falló el despliegue en el servidor:\n";
      echo "   " . ($response['error'] ?? 'Error desconocido') . "\n\n";
      exit(1);
    }
  }

  /**
   * Ejecuta MinJsCss.php del proyecto (o framework) para compilar JIT y minificar CSS/JS.
   */
  private function runMinScript(): void
  {
    $minScript = file_exists($this->basePath . '/vendor/eber/framework/Base/ScriptComposer/MinJsCss.php')
      ? $this->basePath . '/vendor/eber/framework/Base/ScriptComposer/MinJsCss.php'
      : $this->frameworkPath . '/Base/ScriptComposer/MinJsCss.php';

    if (file_exists($minScript)) {
      @passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($minScript));
      return;
    }

    @passthru('composer min-script');
  }

  /**
   * Sincroniza jsConfig.json y loadLibraryJsConfiguration.php dentro de compiled.config.php
   * si el proyecto utiliza configuración compilada, para que los cambios de módulos JS suban
   * en 'frame deploy' sin requerir --config.
   *
   * @param bool $includeConfig Si ya se recompiló la configuración completa con --config.
   * @return bool True si compiled.config.php debe incluirse en el paquete de actualización.
   */
  public function syncCompiledJsForDeploy(bool $includeConfig = false): bool
  {
    if ($includeConfig) {
      return true;
    }

    if (class_exists(\Base\Studio\Services\ConfigCompilerService::class)) {
      $syncRes = \Base\Studio\Services\ConfigCompilerService::syncJsConfig($this->basePath);
      if (!empty($syncRes['exists']) && !empty($syncRes['success'])) {
        if (!empty($syncRes['updated'])) {
          echo "🔄 Módulos JS y librerías sincronizados en App/Config/compiled.config.php\n";
        }
        return true;
      }
    }

    return false;
  }

  /**
   * Genera el archivo ZIP temporal de actualización para 'frame deploy'.
   *
   * @param string $zipPath Ruta de salida del ZIP.
   * @param bool $includeVendor Si se debe incluir vendor/.
   * @param bool $includeConfig Si se incluyen secretos compilados (--config).
   * @param bool $rotateKey Si se incluye App/Safety/vault.key.php (--rotate-key).
   * @param bool $includeCompiledConfig Si se incluye App/Config/compiled.config.php (sincronización JS).
   * @return int Cantidad de archivos agregados al ZIP.
   * @throws \RuntimeException Si no se puede abrir o crear el archivo ZIP.
   */
  public function createUpdateZip(
    string $zipPath,
    bool $includeVendor = false,
    bool $includeConfig = false,
    bool $rotateKey = false,
    bool $includeCompiledConfig = false
  ): int {
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
      throw new \RuntimeException("No se pudo crear el paquete ZIP en {$zipPath}");
    }

    $updateItems = [
      'App',
      'Bootstrap',
      'index.php',
      '.htaccess',
      'providers.json',
      'jsConfig.json',
    ];

    if ($includeVendor) {
      $updateItems[] = 'vendor';
    }

    $excludes = $this->getProductionExcludePaths($includeConfig, $rotateKey, $includeCompiledConfig);
    $excludes[] = 'App/DatabaseComponent/GeoLite2-City';
    $excludeExtensions = ['mmdb', 'sqlite', 'sqlite3', 'sqlite-wal', 'sqlite-shm'];

    $fileCount = 0;
    foreach ($updateItems as $item) {
      if (self::isExcludedStudioPath($item)) {
        continue;
      }
      $fullPath = $this->basePath . '/' . $item;
      if (is_dir($fullPath)) {
        $fileCount += $this->addDirectoryToZip($zip, $fullPath, $item, $excludes, self::PRODUCTION_INCLUDE_OVERRIDES, $excludeExtensions);
      } elseif (is_file($fullPath)) {
        $zip->addFile($fullPath, $item);
        $fileCount++;
      }
    }

    $zip->close();

    return $fileCount;
  }

  /**
   * Solicita confirmación interactiva explícita antes de compilar y desplegar a producción.
   *
   * @param resource|null $inputStream Flujo de entrada opcional (por defecto STDIN).
   * @return bool
   */
  private function confirmDeploy($inputStream = null): bool
  {
    echo "⚠️  ATENCIÓN: Estás a punto de desplegar cambios al servidor de producción.\n";
    echo "   Asegúrate de haber terminado tus cambios, variables y pruebas locales.\n";
    echo "¿Confirmas el despliegue? Escribe [yes / y / Yes / YES] para continuar (cualquier otra entrada cancela): ";

    $openedStream = false;
    $stream = $inputStream;
    if (!is_resource($stream)) {
      if (defined('STDIN')) {
        $stream = STDIN;
      } else {
        $stream = @fopen('php://stdin', 'r');
        $openedStream = is_resource($stream);
      }
    }

    if (!is_resource($stream)) {
      return false;
    }

    $rawAnswer = fgets($stream);
    if ($openedStream) {
      fclose($stream);
    }

    $answer = $rawAnswer === false ? '' : $rawAnswer;
    return self::isDeployConfirmed($answer);
  }

  /**
   * Asegura que exista el archivo deploy.php en el proyecto y retorna su token.
   */
  private function ensureDeployReceiverFile(): string
  {
    $deployFile = $this->basePath . '/deploy.php';
    $config = $this->loadDeployConfig();
    $token = !empty($config['token']) ? $config['token'] : bin2hex(random_bytes(16));

    if (!file_exists($deployFile)) {
      $template = $this->getDeployReceiverTemplate($token);
      file_put_contents($deployFile, $template);
      echo "✅ Archivo 'deploy.php' creado con token generado.\n";
    } else {
      // Si ya existe, leer el token del archivo si es posible
      $content = (string)file_get_contents($deployFile);
      if (preg_match('/\$expectedToken\s*=\s*\'([^\']+)\'/', $content, $m)) {
        if (!empty($m[1]) && $m[1] !== '###DEPLOY_TOKEN###') {
          $token = $m[1];
          echo "🔒 Token de despliegue existente conservado desde 'deploy.php'.\n";
        } else {
          // Token vacío o placeholder, reescribirlo con token seguro
          $template = $this->getDeployReceiverTemplate($token);
          file_put_contents($deployFile, $template);
          echo "🔧 Archivo 'deploy.php' configurado con token seguro.\n";
        }
      } else {
        $template = $this->getDeployReceiverTemplate($token);
        file_put_contents($deployFile, $template);
      }
    }

    return $token;
  }

  /**
   * Asegura que Database/ y Uploads/ existan con sus permisos.
   */
  private function ensurePersistentDirectories(): void
  {
    $dirs = [
      $this->basePath . '/Database',
      $this->basePath . '/Uploads',
      $this->basePath . '/App/Public/Uploads',
    ];

    foreach ($dirs as $dir) {
      if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
      }
    }

    // Asegurar que exista una base de datos SQLite si el directorio está vacío
    $databaseDir = $this->basePath . '/Database';
    $sqliteFiles = glob($databaseDir . '/*.sqlite*') ?: [];
    if (empty($sqliteFiles)) {
      $defaultDb = $databaseDir . '/' . strtolower(preg_replace('/[^a-zA-Z0-9_]/', '_', $this->projectName)) . '.sqlite';
      @touch($defaultDb);
      @chmod($defaultDb, 0664);
      echo "🗄️  Base de datos SQLite preparada: Database/" . basename($defaultDb) . "\n";
    }
  }

  /**
   * Asegura que el archivo .env exista y contenga SEED y DEPLOY_TOKEN válidos.
   */
  private function ensureProjectEnv(string $token): void
  {
    $envFile = $this->basePath . '/.env';
    $envExample = $this->basePath . '/.env.example';
    $frameworkEnvExample = __DIR__ . '/../../.env.example';

    if (!file_exists($envFile)) {
      if (file_exists($envExample)) {
        @copy($envExample, $envFile);
      } elseif (file_exists($frameworkEnvExample)) {
        @copy($frameworkEnvExample, $envFile);
      } else {
        file_put_contents($envFile, "APP_ENV=development\n");
      }
    }

    self::ensureSupportModules();
    $envVars = \Base\Module\EnvModule::read($envFile);
    $updates = [];

    // 1. Generar SEED si está vacía o no existe
    if (trim((string)($envVars['SEED'] ?? '')) === '') {
      $updates['SEED'] = bin2hex(random_bytes(32));
      echo "🔑 Semilla de seguridad (SEED) configurada en .env\n";
    } else {
      echo "🔒 Semilla de seguridad (SEED) existente conservada.\n";
    }

    // 2. Configurar DEPLOY_TOKEN
    $sectionHeader = null;
    if (!array_key_exists('DEPLOY_TOKEN', $envVars) || trim((string)$envVars['DEPLOY_TOKEN']) === '') {
      if (!array_key_exists('DEPLOY_URL', $envVars)) {
        $updates['DEPLOY_URL'] = '';
      }
      $updates['DEPLOY_TOKEN'] = $token;
      if (!array_key_exists('DEPLOY_TOKEN', $envVars)) {
        $sectionHeader = '# ==================== DEPLOYMENT ====================';
      }
      echo "🚀 Clave de despliegue (DEPLOY_TOKEN) configurada en .env\n";
    } else {
      echo "🔒 Token de despliegue (DEPLOY_TOKEN) existente conservado.\n";
    }

    if (!empty($updates)) {
      \Base\Module\EnvModule::write($envFile, $updates, $sectionHeader);
    }
  }

  /**
   * Carga la configuración de despliegue desde .env, perfil de producción local o deploy.json.
   */
  private function loadDeployConfig(): array
  {
    self::ensureSupportModules();
    return \Base\Module\RemoteDeployClient::loadCredentials($this->basePath);
  }

  /**
   * Envía el paquete ZIP al servidor mediante SafeHttpClient con HTTPS obligatorio y validación TLS estricta por defecto.
   */
  private function sendPackage(
    string $url,
    string $token,
    string $zipPath,
    bool $allowInsecureSsl = false,
    bool $rotateKey = false,
    string $seed = '',
    bool $allowInsecureHttp = false
  ): array {
    self::ensureSupportModules();
    $url = \Base\Module\RemoteDeployClient::normalizeDeployUrl($url);

    $lowerUrl = strtolower($url);
    $envAllowHttp = getenv('DEPLOY_ALLOW_INSECURE_HTTP');
    $httpOptIn = $allowInsecureHttp || ($envAllowHttp !== false && \Base\Module\EnvModule::parseBool($envAllowHttp, false));

    if (str_starts_with($lowerUrl, 'http://')) {
      $isLocalHost = \Base\Module\RemoteDeployClient::isLoopbackUrl($url);
      $isDevEnv = in_array(strtolower(trim((string)(getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? '')))), ['dev', 'development', 'local', 'testing', 'test'], true);
      if (!$httpOptIn || (!$isLocalHost && !$isDevEnv)) {
        return [
          'success' => false,
          'error' => 'HTTPS obligatorio para despliegue remoto. Usa https:// en DEPLOY_URL (o --allow-insecure-http / DEPLOY_ALLOW_INSECURE_HTTP=true únicamente en localhost/dev).'
        ];
      }
      echo "⚠️  ADVERTENCIA: Estás enviando un paquete y credenciales por HTTP sin cifrado ({$url}) en modo opt-in local/dev.\n";
    } elseif (!str_starts_with($lowerUrl, 'https://')) {
      return [
        'success' => false,
        'error' => 'DEPLOY_URL inválida: debe comenzar con https://.'
      ];
    }

    if ($seed === '') {
      $seed = (string)($this->loadDeployConfig()['seed'] ?? '');
    }
    if ($seed === '' || strlen($seed) < 16) {
      return [
        'success' => false,
        'error' => 'SEED inválida o ausente: es obligatoria para firmar el paquete ZIP con HMAC-SHA256.'
      ];
    }

    $postData = [
      'token'   => $token,
      'package' => new CURLFile($zipPath, 'application/zip', basename($zipPath))
    ];

    $zipSha256 = (string)(@hash_file('sha256', $zipPath) ?: '');
    if ($zipSha256 === '') {
      return [
        'success' => false,
        'error' => 'No se pudo calcular el hash SHA-256 del paquete ZIP.'
      ];
    }

    $sigHeaders = \Base\Module\RemoteDeployClient::buildPackageSignatureHeaders($zipSha256, $token, $seed, $rotateKey);
    $timestamp = (string)($sigHeaders['X-Deploy-Timestamp'] ?? time());
    $nonce = (string)($sigHeaders['X-Deploy-Nonce'] ?? '');
    $hmacSignature = (string)($sigHeaders['X-Deploy-Signature'] ?? '');

    // Detectar CA bundle de certificados (Composer / Mozilla) para Windows
    $caBundle = \Base\Module\Security\SafeHttpClient::resolveCaBundle($this->basePath);

    // Validación TLS estricta por defecto (sin degradación silenciosa ante fallos de certificado)
    $verifySsl = !$allowInsecureSsl;
    if ($allowInsecureSsl) {
      echo "⚠️  ADVERTENCIA DE SEGURIDAD: --allow-insecure-ssl activo. Validación de certificado TLS deshabilitada bajo responsabilidad del operador.\n";
    }

    $response = $this->executeCurl($url, $token, $postData, $verifySsl, $caBundle, $timestamp, $zipSha256, $hmacSignature, $rotateKey, $httpOptIn, $nonce);

    if (!$response['success'] && $verifySsl && isset($response['error']) && str_contains(strtolower($response['error']), 'certificate')) {
      $response['error'] .= "\n   💡 Sugerencia: Configura 'curl.cainfo' en php.ini o instala composer/ca-bundle. "
        . "No se deshabilita TLS automáticamente para prevenir ataques MITM. "
        . "Solo en entornos locales/controlados puedes usar --allow-insecure-ssl.";
    }

    return $response;
  }

  private function executeCurl(
    string $url,
    string $token,
    array $postData,
    bool $verifySsl = true,
    ?string $caBundle = null,
    string $timestamp = '',
    string $zipSha256 = '',
    string $hmacSignature = '',
    bool $rotateKey = false,
    bool $allowInsecureHttp = false,
    string $nonce = ''
  ): array {
    self::ensureSupportModules();

    $headers = [
      'X-Deploy-Token' => $token,
      'Accept'         => 'application/json',
    ];
    if ($rotateKey) {
      $headers['X-Deploy-Rotate-Key'] = '1';
    }
    if ($timestamp !== '' && $zipSha256 !== '' && $hmacSignature !== '') {
      $headers['X-Deploy-Timestamp'] = $timestamp;
      $headers['X-Deploy-Sha256'] = $zipSha256;
      $headers['X-Deploy-Signature'] = $hmacSignature;
      if ($nonce !== '') {
        $headers['X-Deploy-Nonce'] = $nonce;
      }
    }

    $isHttps = str_starts_with(strtolower($url), 'https://');
    $allowPrivate = $allowInsecureHttp || \Base\Module\RemoteDeployClient::isLoopbackUrl($url);

    $res = \Base\Module\Security\SafeHttpClient::postMultipart($url, $postData, [
      'headers'           => $headers,
      'timeout'           => 300,
      'connectTimeout'    => 15,
      'userAgent'         => 'EberFrame-Deploy/1.0',
      'requireHttps'      => $isHttps && !$allowInsecureHttp,
      'allowInsecureSsl'  => !$verifySsl,
      'caBundle'          => $caBundle,
      'basePath'          => $this->basePath,
      'allowPrivateHosts' => $allowPrivate,
    ]);

    $httpCode = (int)($res['httpCode'] ?? 0);
    $raw = (string)($res['body'] ?? '');

    if ($httpCode === 0 && empty($res['success'])) {
      return ['success' => false, 'error' => 'Error de conexión cURL: ' . (string)($res['error'] ?? 'sin respuesta')];
    }

    $json = json_decode($raw, true);
    if ($httpCode === 200 && is_array($json) && !empty($json['success'])) {
      return $json;
    }

    return [
      'success' => false,
      'error'   => "Servidor respondió con código HTTP {$httpCode}: " . ($json['error'] ?? substr($raw, 0, 300))
    ];
  }

  /**
   * Agrega un directorio recursivamente al ZIP excluyendo patrones especificados
   * y respetando excepciones puntuales de archivos requeridos en producción.
   */
  private function addDirectoryToZip(
    ZipArchive $zip,
    string $dir,
    string $zipDir,
    array $excludePaths = [],
    array $includeOverrides = self::PRODUCTION_INCLUDE_OVERRIDES,
    array $excludeExtensions = []
  ): int {
    $count = 0;
    $iterator = new RecursiveIteratorIterator(
      new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
      RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $file) {
      $filePath = str_replace('\\', '/', $file->getPathname());
      $relativePath = $zipDir . '/' . ltrim(substr($filePath, strlen($dir)), '/');

      if (self::isExcludedStudioPath($relativePath)) {
        continue;
      }

      if (str_contains($relativePath, '/.git/') || str_starts_with($relativePath, '.git/') || str_ends_with($relativePath, '/.git')) {
        continue;
      }

      if (!empty($excludeExtensions) && $file->isFile()) {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if ($ext !== '' && in_array($ext, $excludeExtensions, true)) {
          continue;
        }
      }

      // Comprobar si coincide con exclusiones
      $isExcluded = false;
      foreach ($excludePaths as $ex) {
        if (str_starts_with($relativePath, $ex)) {
          $isExcluded = true;
          break;
        }
      }

      if ($isExcluded) {
        $isOverrideIncluded = false;
        foreach ($includeOverrides as $inc) {
          if ($relativePath === $inc) {
            $isOverrideIncluded = true;
            break;
          }
          if ($file->isDir() && str_starts_with($inc, $relativePath . '/') && is_file($this->basePath . '/' . $inc)) {
            $isOverrideIncluded = true;
            break;
          }
        }
        if (!$isOverrideIncluded) {
          continue;
        }
      }

      if ($file->isDir()) {
        $zip->addEmptyDir($relativePath);
      } elseif ($file->isFile()) {
        $zip->addFile($filePath, $relativePath);
        $count++;
      }
    }

    return $count;
  }

  /**
   * Retorna el contenido del archivo deploy.php que se colocará en el servidor.
   */
  public static function getDeployReceiverTemplate(string $token): string
  {
    $template = <<<'PHP'
<?php

/**
 * RECEPTOR DE DESPLIEGUE Y ADMINISTRACIÓN REMOTA — EBER FRAMEWORK
 *
 * Este archivo recibe y descomprime los despliegues de 'frame deploy' y
 * ejecuta operaciones administrativas autorizadas ('frame remote:*') mediante
 * lista blanca cerrada, firma HMAC-SHA256 (DEPLOY_TOKEN + SEED) y anti-replay.
 */

// 1. No exponer banner ni confirmar existencia en métodos distintos a POST
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
  http_response_code(404);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['error' => 'Not found']);
  exit;
}

// 2. Obtener configuración desde Vault AEAD, compiled.config.php, .env o token embebido (compatible con frame key:rotate)
$expectedToken = '###DEPLOY_TOKEN###';
$expectedSeed = '';
$configuredDbDriver = '';
$configuredDbHost = '127.0.0.1';
$configuredDbPort = '';
$configuredDbDatabase = '';
$configuredDbUser = 'root';
$configuredDbPass = '';
$configuredDbCharset = 'utf8mb4';
$configuredExtraLogPaths = 'error_log';
$deployEnabled = true;
$allowInsecureHttp = false;
$allowedIps = [];
$trustedProxies = [];

if (!defined('ROOT_PATH')) {
  define('ROOT_PATH', str_replace('\\', '/', __DIR__));
}

$compiledCfgLoaded = null;
$vaultSecretsLoaded = null;
$vaultCipherLoaded = '';
$vaultKeyFingerprint = '';
$configSourceMode = 'none';

$compiledCfgFile = __DIR__ . '/App/Config/compiled.config.php';
if (is_file($compiledCfgFile)) {
  $compiledCfg = @require $compiledCfgFile;
  if (is_array($compiledCfg)) {
    $compiledCfgLoaded = $compiledCfg;
    $configSourceMode = 'compiled_only';
  }
  if (is_array($compiledCfg) && is_array($compiledCfg['env'] ?? null)) {
    $cEnv = $compiledCfg['env'];
    if (!empty($cEnv['EXTRA_LOG_PATHS'])) {
      $configuredExtraLogPaths = (string)$cEnv['EXTRA_LOG_PATHS'];
    }
    if (!empty($cEnv['DB_CONNECTION'])) {
      $configuredDbDriver = (string)$cEnv['DB_CONNECTION'];
    }
    if (!empty($cEnv['DB_DATABASE'])) {
      $configuredDbDatabase = (string)$cEnv['DB_DATABASE'];
    }
    if (!empty($cEnv['TRUSTED_PROXIES'])) {
      $trustedProxies = array_values(array_filter(array_map('trim', explode(',', (string)$cEnv['TRUSTED_PROXIES']))));
    }
    if (array_key_exists('DEPLOY_ALLOW_INSECURE_HTTP', $cEnv)) {
      $allowInsecureHttp = filter_var($cEnv['DEPLOY_ALLOW_INSECURE_HTTP'], FILTER_VALIDATE_BOOLEAN);
    }
  }
}

$vaultFile = __DIR__ . '/App/Config/secrets.vault.php';
$keyFile = __DIR__ . '/App/Safety/vault.key.php';
if (is_file($vaultFile)) {
  $vaultEnvelope = @require $vaultFile;
  $masterKeyHex = getenv('FRAME_MASTER_KEY') ?: '';
  if ($masterKeyHex === '' && is_file($keyFile)) {
    $keyData = @require $keyFile;
    $masterKeyHex = is_array($keyData) ? (string)($keyData['key'] ?? '') : (is_string($keyData) ? $keyData : '');
  }
  $masterKeyHex = strtolower(trim($masterKeyHex));
  if ($masterKeyHex !== '') {
    $vaultKeyFingerprint = substr(hash('sha256', $masterKeyHex), 0, 12);
  }
  if (is_array($vaultEnvelope) && preg_match('/^[a-f0-9]{64}$/', $masterKeyHex)) {
    $keyBin = @hex2bin($masterKeyHex);
    $cipher = (string)($vaultEnvelope['cipher'] ?? '');
    $nonce = base64_decode((string)($vaultEnvelope['nonce'] ?? ''), true);
    $ciphertext = base64_decode((string)($vaultEnvelope['ciphertext'] ?? ''), true);
    $aad = 'eber-frame-vault-v1';
    $plain = false;
    if ($keyBin !== false && $nonce !== false && $ciphertext !== false) {
      if ($cipher === 'xchacha20-poly1305' && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')) {
        $plain = @sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, $aad, $nonce, $keyBin);
      } elseif ($cipher === 'aes-256-gcm') {
        $tag = base64_decode((string)($vaultEnvelope['tag'] ?? ''), true);
        if ($tag !== false) {
          $plain = @openssl_decrypt($ciphertext, 'aes-256-gcm', $keyBin, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
        }
      }
    }
    if (is_string($plain) && $plain !== '') {
      $vaultSecrets = json_decode($plain, true);
      if (is_array($vaultSecrets)) {
        $vaultSecretsLoaded = $vaultSecrets;
        $vaultCipherLoaded = $cipher;
        $configSourceMode = 'vault';
        if (!empty($vaultSecrets['DEPLOY_TOKEN'])) {
          $expectedToken = (string)$vaultSecrets['DEPLOY_TOKEN'];
        }
        if (!empty($vaultSecrets['SEED'])) {
          $expectedSeed = (string)$vaultSecrets['SEED'];
        }
        if (!empty($vaultSecrets['DB_CONNECTION'])) {
          $configuredDbDriver = (string)$vaultSecrets['DB_CONNECTION'];
        }
        if (!empty($vaultSecrets['DB_HOST'])) {
          $configuredDbHost = (string)$vaultSecrets['DB_HOST'];
        }
        if (isset($vaultSecrets['DB_PORT']) && (string)$vaultSecrets['DB_PORT'] !== '') {
          $configuredDbPort = (string)$vaultSecrets['DB_PORT'];
        }
        if (!empty($vaultSecrets['DB_DATABASE'])) {
          $configuredDbDatabase = (string)$vaultSecrets['DB_DATABASE'];
        }
        if (array_key_exists('DB_USERNAME', $vaultSecrets) && (string)$vaultSecrets['DB_USERNAME'] !== '') {
          $configuredDbUser = (string)$vaultSecrets['DB_USERNAME'];
        }
        if (array_key_exists('DB_PASSWORD', $vaultSecrets)) {
          $configuredDbPass = (string)$vaultSecrets['DB_PASSWORD'];
        }
        if (!empty($vaultSecrets['DB_CHARSET'])) {
          $configuredDbCharset = (string)$vaultSecrets['DB_CHARSET'];
        }
        if (array_key_exists('EXTRA_LOG_PATHS', $vaultSecrets)) {
          $configuredExtraLogPaths = (string)$vaultSecrets['EXTRA_LOG_PATHS'];
        }
        if (array_key_exists('DEPLOY_ENABLED', $vaultSecrets)) {
          $deployEnabled = filter_var($vaultSecrets['DEPLOY_ENABLED'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('DEPLOY_ALLOW_INSECURE_HTTP', $vaultSecrets)) {
          $allowInsecureHttp = filter_var($vaultSecrets['DEPLOY_ALLOW_INSECURE_HTTP'], FILTER_VALIDATE_BOOLEAN);
        }
        if (!empty($vaultSecrets['DEPLOY_ALLOWED_IPS'])) {
          $allowedIps = array_values(array_filter(array_map('trim', explode(',', (string)$vaultSecrets['DEPLOY_ALLOWED_IPS']))));
        }
        if (!empty($vaultSecrets['TRUSTED_PROXIES'])) {
          $trustedProxies = array_values(array_filter(array_map('trim', explode(',', (string)$vaultSecrets['TRUSTED_PROXIES']))));
        }
      }
    }
  }
}

$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
  $envLines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
  foreach ($envLines as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#')) {
      continue;
    }
    if (str_starts_with($line, 'DEPLOY_TOKEN=')) {
      $val = trim(substr($line, 13), " \"'");
      if ($val !== '') {
        $expectedToken = $val;
      }
    } elseif (str_starts_with($line, 'SEED=')) {
      $val = trim(substr($line, 5), " \"'");
      if ($val !== '') {
        $expectedSeed = $val;
      }
    } elseif (str_starts_with($line, 'DB_CONNECTION=')) {
      $val = trim(substr($line, 14), " \"'");
      if ($val !== '') {
        $configuredDbDriver = $val;
      }
    } elseif (str_starts_with($line, 'DB_HOST=')) {
      $val = trim(substr($line, 8), " \"'");
      if ($val !== '') {
        $configuredDbHost = $val;
      }
    } elseif (str_starts_with($line, 'DB_PORT=')) {
      $val = trim(substr($line, 8), " \"'");
      if ($val !== '') {
        $configuredDbPort = $val;
      }
    } elseif (str_starts_with($line, 'DB_DATABASE=')) {
      $val = trim(substr($line, 12), " \"'");
      if ($val !== '') {
        $configuredDbDatabase = $val;
      }
    } elseif (str_starts_with($line, 'DB_USERNAME=')) {
      $val = trim(substr($line, 12), " \"'");
      if ($val !== '') {
        $configuredDbUser = $val;
      }
    } elseif (str_starts_with($line, 'DB_PASSWORD=')) {
      $configuredDbPass = trim(substr($line, 12), " \"'");
    } elseif (str_starts_with($line, 'DB_CHARSET=')) {
      $val = trim(substr($line, 11), " \"'");
      if ($val !== '') {
        $configuredDbCharset = $val;
      }
    } elseif (str_starts_with($line, 'EXTRA_LOG_PATHS=')) {
      $configuredExtraLogPaths = trim(substr($line, 16), " \"'");
    } elseif (str_starts_with($line, 'DEPLOY_ENABLED=')) {
      $val = strtolower(trim(substr($line, 15), " \"'"));
      $deployEnabled = !in_array($val, ['false', '0', 'off', 'no'], true);
    } elseif (str_starts_with($line, 'DEPLOY_ALLOW_INSECURE_HTTP=')) {
      $val = strtolower(trim(substr($line, 27), " \"'"));
      $allowInsecureHttp = in_array($val, ['true', '1', 'on', 'yes'], true);
    } elseif (str_starts_with($line, 'DEPLOY_ALLOWED_IPS=')) {
      $val = trim(substr($line, 19), " \"'");
      if ($val !== '') {
        $allowedIps = array_values(array_filter(array_map('trim', explode(',', $val))));
      }
    } elseif (str_starts_with($line, 'TRUSTED_PROXIES=')) {
      $val = trim(substr($line, 16), " \"'");
      if ($val !== '') {
        $trustedProxies = array_values(array_filter(array_map('trim', explode(',', $val))));
      }
    }
  }
}

$envAllowHttp = getenv('DEPLOY_ALLOW_INSECURE_HTTP');
if ($envAllowHttp !== false && in_array(strtolower(trim((string)$envAllowHttp)), ['true', '1', 'on', 'yes'], true)) {
  $allowInsecureHttp = true;
}

header('Content-Type: application/json; charset=utf-8');

if (!$deployEnabled) {
  http_response_code(403);
  echo json_encode(['error' => 'Despliegue deshabilitado por configuración (DEPLOY_ENABLED=false).']);
  exit;
}

$ipMatchesRules = static function (string $ip, array $rules): bool {
  $ipBin = @inet_pton($ip);
  foreach ($rules as $rule) {
    if ($rule === $ip) {
      return true;
    }
    if (str_contains($rule, '/') && $ipBin !== false) {
      [$net, $mask] = explode('/', $rule, 2);
      $netBin = @inet_pton($net);
      if ($netBin !== false && strlen($netBin) === strlen($ipBin) && ctype_digit($mask)) {
        $bits = (int)$mask;
        $maxBits = strlen($ipBin) * 8;
        if ($bits >= 0 && $bits <= $maxBits) {
          $bytes = intdiv($bits, 8);
          $rem = $bits % 8;
          $maskBin = str_repeat("\xff", $bytes);
          if ($rem > 0) {
            $maskBin .= chr((0xff << (8 - $rem)) & 0xff);
          }
          $maskBin = str_pad($maskBin, strlen($ipBin), "\x00");
          if (($ipBin & $maskBin) === ($netBin & $maskBin)) {
            return true;
          }
        }
      }
    }
  }
  return false;
};

// 3. Validar IP origen si DEPLOY_ALLOWED_IPS está definido
$clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
if (!empty($allowedIps) && !$ipMatchesRules($clientIp, $allowedIps)) {
  http_response_code(403);
  echo json_encode(['error' => 'IP no autorizada para despliegue.']);
  exit;
}

// 3.5 Exigir HTTPS obligatorio en producción (permitiendo loopback local o DEPLOY_ALLOW_INSECURE_HTTP=true)
$isDirectHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
  || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
$isTrustedProxyHttps = !empty($trustedProxies)
  && $ipMatchesRules($clientIp, $trustedProxies)
  && (strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https'
    || strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? ''))) === 'on');
$isHttps = $isDirectHttps || $isTrustedProxyHttps;
$isLoopbackIp = in_array($clientIp, ['127.0.0.1', '::1'], true);
$rawHostHeader = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '')));
$hostOnly = str_starts_with($rawHostHeader, '[')
  ? (string)preg_replace('/^\[([^\]]+)\].*$/', '$1', $rawHostHeader)
  : (string)explode(':', $rawHostHeader, 2)[0];
$isLocalLoopback = $isLoopbackIp && ($rawHostHeader === '' || in_array($hostOnly, ['127.0.0.1', '::1', 'localhost'], true));

if (!$isHttps && !$isLocalLoopback && !$allowInsecureHttp) {
  http_response_code(403);
  echo json_encode(['error' => 'HTTPS obligatorio para operar deploy.php en producción.']);
  exit;
}

// 4. Fail-closed si no existe token válido configurado
if ($expectedToken === '' || $expectedToken === ('###' . 'DEPLOY_TOKEN' . '###') || strlen($expectedToken) < 16) {
  http_response_code(403);
  echo json_encode(['error' => 'Receptor de despliegue no configurado correctamente.']);
  exit;
}

// 5. Rate limiting atómico y caché anti-replay en App/Safety/ (0600)
$safetyDir = __DIR__ . '/App/Safety';
if (!is_dir($safetyDir)) {
  @mkdir($safetyDir, 0755, true);
}
$rlFile = $safetyDir . '/deploy_rl_' . sha1(__FILE__) . '.json';
$replayFile = $safetyDir . '/deploy_replay_' . sha1(__FILE__) . '.json';
$now = time();
$rlWindow = 900;
$rlMaxAttempts = 5;
$replayWindow = 300;

$recordFailedAttempt = static function () use ($rlFile, $clientIp, $now, $rlWindow): void {
  $rlFp = @fopen($rlFile, 'c+');
  if ($rlFp && @flock($rlFp, LOCK_EX)) {
    $rawRl = stream_get_contents($rlFp);
    $rlData = json_decode((string)$rawRl, true);
    if (!is_array($rlData)) {
      $rlData = [];
    }
    $attempts = array_values(array_filter(
      (array)($rlData[$clientIp] ?? []),
      fn($ts) => is_int($ts) && ($now - $ts) < $rlWindow
    ));
    $attempts[] = $now;
    $rlData[$clientIp] = $attempts;
    ftruncate($rlFp, 0);
    rewind($rlFp);
    fwrite($rlFp, json_encode($rlData));
    fflush($rlFp);
    @chmod($rlFile, 0600);
    flock($rlFp, LOCK_UN);
    fclose($rlFp);
  }
};

$clearRateLimit = static function () use ($rlFile, $clientIp): void {
  $rlFp = @fopen($rlFile, 'c+');
  if ($rlFp && @flock($rlFp, LOCK_EX)) {
    $rawRl = stream_get_contents($rlFp);
    $rlData = json_decode((string)$rawRl, true);
    if (is_array($rlData) && isset($rlData[$clientIp])) {
      unset($rlData[$clientIp]);
      ftruncate($rlFp, 0);
      rewind($rlFp);
      fwrite($rlFp, json_encode($rlData));
      fflush($rlFp);
      @chmod($rlFile, 0600);
    }
    flock($rlFp, LOCK_UN);
    fclose($rlFp);
  }
};

$consumeReplayKey = static function (string $replayKey) use ($replayFile, $now, $replayWindow): bool {
  $fp = @fopen($replayFile, 'c+');
  if (!$fp) {
    return false;
  }
  if (!@flock($fp, LOCK_EX)) {
    fclose($fp);
    return false;
  }
  try {
    $raw = stream_get_contents($fp);
    $entries = json_decode((string)$raw, true);
    if (!is_array($entries)) {
      $entries = [];
    }
    foreach ($entries as $k => $ts) {
      if (!is_int($ts) || ($now - $ts) > $replayWindow) {
        unset($entries[$k]);
      }
    }
    if (isset($entries[$replayKey])) {
      return false;
    }
    $entries[$replayKey] = $now;
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($entries));
    fflush($fp);
    @chmod($replayFile, 0600);
    return true;
  } finally {
    flock($fp, LOCK_UN);
    fclose($fp);
  }
};

$isRateLimited = false;
$rlFp = @fopen($rlFile, 'c+');
if ($rlFp && @flock($rlFp, LOCK_EX)) {
  $rawRl = stream_get_contents($rlFp);
  $rlData = json_decode((string)$rawRl, true);
  if (!is_array($rlData)) {
    $rlData = [];
  }
  $attempts = array_values(array_filter(
    (array)($rlData[$clientIp] ?? []),
    fn($ts) => is_int($ts) && ($now - $ts) < $rlWindow
  ));
  if (count($attempts) >= $rlMaxAttempts) {
    $isRateLimited = true;
  }
  $rlData[$clientIp] = $attempts;
  ftruncate($rlFp, 0);
  rewind($rlFp);
  fwrite($rlFp, json_encode($rlData));
  fflush($rlFp);
  @chmod($rlFile, 0600);
  flock($rlFp, LOCK_UN);
  fclose($rlFp);
}

if ($isRateLimited) {
  http_response_code(429);
  echo json_encode(['error' => 'Demasiados intentos de despliegue fallidos. Espera unos minutos.']);
  exit;
}

// 6. Validar token de seguridad (timing-attack safe)
$receivedToken = (string)($_SERVER['HTTP_X_DEPLOY_TOKEN'] ?? $_POST['token'] ?? '');
if ($receivedToken === '' || !hash_equals($expectedToken, $receivedToken)) {
  $recordFailedAttempt();
  http_response_code(403);
  echo json_encode(['error' => 'Acceso no autorizado. Token de despliegue inválido o ausente.']);
  exit;
}

// 6.5 Dispatcher de operaciones remotas administrativas ('frame remote:*')
$remoteAction = trim((string)($_SERVER['HTTP_X_DEPLOY_ACTION'] ?? ''));
if ($remoteAction !== '') {
  if ($expectedSeed === '' || strlen($expectedSeed) < 16) {
    http_response_code(403);
    echo json_encode(['error' => 'Receptor remoto sin SEED configurada en producción (.env o Vault).']);
    exit;
  }

  $hdrTs    = trim((string)($_SERVER['HTTP_X_DEPLOY_TIMESTAMP'] ?? ''));
  $hdrSha   = strtolower(trim((string)($_SERVER['HTTP_X_DEPLOY_SHA256'] ?? '')));
  $hdrSig   = strtolower(trim((string)($_SERVER['HTTP_X_DEPLOY_SIGNATURE'] ?? '')));
  $hdrNonce = strtolower(trim((string)($_SERVER['HTTP_X_DEPLOY_NONCE'] ?? '')));

  if ($hdrTs === '' || $hdrSha === '' || $hdrSig === '') {
    $recordFailedAttempt();
    http_response_code(403);
    echo json_encode(['error' => 'Cabeceras criptográficas HMAC obligatorias ausentes.']);
    exit;
  }

  if (!ctype_digit($hdrTs) || abs(time() - (int)$hdrTs) > 300) {
    $recordFailedAttempt();
    http_response_code(403);
    echo json_encode(['error' => 'Firma remota expirada o timestamp inválido.']);
    exit;
  }

  if ($hdrNonce !== '') {
    $validRemoteNonce = preg_match('/^[a-f0-9]{16,64}$/', $hdrNonce) === 1;
    if (!$validRemoteNonce) {
      $recordFailedAttempt();
      http_response_code(403);
      echo json_encode(['error' => 'Nonce de solicitud remota inválido.']);
      exit;
    }
  }

  $readBoundedRaw = static function (int $maxBytes): ?string {
    $cl = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($cl > $maxBytes) {
      return null;
    }
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false) {
      return '';
    }
    if (strlen($raw) > $maxBytes) {
      return null;
    }
    return $raw;
  };

  $payload = [];
  if ($remoteAction === 'geoip_chunk') {
    if (!empty($_FILES['package']['tmp_name']) && is_uploaded_file($_FILES['package']['tmp_name'])) {
      $actualPayloadSha = (string)@hash_file('sha256', (string)$_FILES['package']['tmp_name']);
      if ($actualPayloadSha === '') {
        http_response_code(400);
        echo json_encode(['error' => 'No se pudo calcular el hash del paquete GeoIP recibido.']);
        exit;
      }
    } elseif (!empty($_FILES['chunk']['tmp_name']) && is_uploaded_file($_FILES['chunk']['tmp_name'])) {
      $chunkTmp = (string)$_FILES['chunk']['tmp_name'];
      $uploadIdRaw = (string)($_POST['upload_id'] ?? '');
      $chunkIndexRaw = (string)($_POST['chunk_index'] ?? '');
      $chunkTotalRaw = (string)($_POST['chunk_total'] ?? '');
      $actualChunkSha = (string)@hash_file('sha256', $chunkTmp);
      if ($actualChunkSha === '') {
        http_response_code(400);
        echo json_encode(['error' => 'No se pudo calcular el hash del fragmento recibido.']);
        exit;
      }
      $actualPayloadSha = hash('sha256', $uploadIdRaw . '|' . $chunkIndexRaw . '|' . $chunkTotalRaw . '|' . $actualChunkSha);
    } else {
      $rawBody = $readBoundedRaw(25165824); // 24 MB máx. para chunk GeoIP JSON Base64
      if ($rawBody === null) {
        header('Connection: close');
        http_response_code(413);
        echo json_encode(['error' => 'Fragmento GeoIP excede el tamaño máximo permitido.']);
        exit;
      }
      if ($rawBody === '') {
        http_response_code(400);
        echo json_encode(['error' => 'No se recibió fragmento GeoIP válido.']);
        exit;
      }
      $actualPayloadSha = hash('sha256', $rawBody);
      $decodedPayload = json_decode($rawBody, true);
      if (!is_array($decodedPayload)) {
        http_response_code(400);
        echo json_encode(['error' => 'Payload JSON de fragmento GeoIP inválido.']);
        exit;
      }
      $payload = $decodedPayload;
    }
  } else {
    $rawBody = $readBoundedRaw(2097152); // 2 MB máx. para acciones JSON remotas
    if ($rawBody === null) {
      header('Connection: close');
      http_response_code(413);
      echo json_encode(['error' => 'Payload JSON excede el tamaño máximo permitido.']);
      exit;
    }
    $actualPayloadSha = hash('sha256', $rawBody);
    if ($rawBody !== '') {
      $decodedPayload = json_decode($rawBody, true);
      if (!is_array($decodedPayload)) {
        http_response_code(400);
        echo json_encode(['error' => 'Payload JSON inválido.']);
        exit;
      }
      $payload = $decodedPayload;
    }
  }

  if (!hash_equals($hdrSha, strtolower($actualPayloadSha))) {
    $recordFailedAttempt();
    header('Connection: close');
    http_response_code(403);
    echo json_encode(['error' => 'Integridad del payload remoto comprometida (SHA-256 no coincide).']);
    exit;
  }

  $signingInput = $hdrNonce !== ''
    ? $hdrTs . '|' . $hdrNonce . '|' . $remoteAction . '|' . $actualPayloadSha
    : $hdrTs . '|' . $remoteAction . '|' . $actualPayloadSha;
  $expectedSig = hash_hmac('sha256', $signingInput, $expectedToken . '|' . $expectedSeed);
  if (!hash_equals($expectedSig, $hdrSig)) {
    $recordFailedAttempt();
    header('Connection: close');
    http_response_code(403);
    echo json_encode(['error' => 'Firma HMAC remota inválida.']);
    exit;
  }

  $remoteReplayKey = hash('sha256', $hdrNonce !== '' ? ('n:' . $hdrNonce) : ('s:' . $hdrTs . ':' . $remoteAction . ':' . $hdrSig));
  if (!$consumeReplayKey($remoteReplayKey)) {
    $recordFailedAttempt();
    header('Connection: close');
    http_response_code(403);
    echo json_encode(['error' => 'Solicitud remota duplicada o replay attack detectado.']);
    exit;
  }

  $clearRateLimit();

  $resolveSqlitePath = static function () use ($configuredDbDatabase): ?string {
    $dbDirReal = realpath(__DIR__ . '/Database');
    if ($dbDirReal === false || !is_dir($dbDirReal)) {
      return null;
    }
    $dbDirNorm = rtrim(str_replace('\\', '/', $dbDirReal), '/');
    if ($configuredDbDatabase !== '') {
      $rel = ltrim(str_replace('\\', '/', $configuredDbDatabase), '/');
      $candidates = [__DIR__ . '/' . $rel, $dbDirNorm . '/' . basename($rel)];
      foreach ($candidates as $cand) {
        $real = realpath($cand);
        if ($real !== false && is_file($real)) {
          $realNorm = str_replace('\\', '/', $real);
          if (str_starts_with($realNorm, $dbDirNorm . '/')) {
            return $realNorm;
          }
        }
      }
    }
    $files = glob($dbDirNorm . '/*.sqlite') ?: [];
    if (empty($files)) {
      $files = glob($dbDirNorm . '/*.sqlite3') ?: [];
    }
    if (empty($files)) {
      $files = glob($dbDirNorm . '/*.db') ?: [];
    }
    foreach ($files as $f) {
      $real = realpath($f);
      if ($real !== false && is_file($real)) {
        $realNorm = str_replace('\\', '/', $real);
        if (str_starts_with($realNorm, $dbDirNorm . '/')) {
          return $realNorm;
        }
      }
    }
    return null;
  };

  $resolveLogFile = static function (string $relPath): array {
    $logsReal = realpath(__DIR__ . '/Logs');
    if ($logsReal === false || !is_dir($logsReal)) {
      return ['status' => 404, 'error' => 'Directorio Logs/ no encontrado.'];
    }
    $logsNorm = rtrim(str_replace('\\', '/', $logsReal), '/');
    $clean = trim($relPath);
    if (
      $clean === '' ||
      str_contains($clean, "\0") ||
      str_contains($clean, '\\') ||
      str_starts_with($clean, '/')
    ) {
      return ['status' => 403, 'error' => 'Ruta de log no permitida.'];
    }
    $hasDrive = preg_match("/^[a-zA-Z]:/", $clean) === 1;
    $hasTraversal = preg_match("#(^|/)\\.\\.?(/|$)#", $clean) === 1;
    if ($hasDrive || $hasTraversal) {
      return ['status' => 403, 'error' => 'Acceso denegado: intento de path traversal detectado.'];
    }
    $target = realpath($logsNorm . '/' . $clean);
    if ($target === false || !is_file($target) || is_link($logsNorm . '/' . $clean) || is_link($target)) {
      return ['status' => 404, 'error' => 'Archivo de log no encontrado.'];
    }
    $targetNorm = str_replace('\\', '/', $target);
    if (!str_starts_with($targetNorm, $logsNorm . '/')) {
      return ['status' => 403, 'error' => 'Acceso denegado fuera del directorio Logs/.'];
    }
    $base = basename($targetNorm);
    if ($base === '.gitkeep' || $base === '.htaccess') {
      return ['status' => 403, 'error' => 'Archivo de sistema protegido.'];
    }
    return ['status' => 200, 'path' => $targetNorm, 'relative' => substr($targetNorm, strlen($logsNorm) + 1), 'scope' => 'logs'];
  };

  $resolveLogSource = static function (string $scope, string $relPath) use ($resolveLogFile): array {
    $cleanScope = strtolower(trim($scope));
    if ($cleanScope === '' || $cleanScope === 'logs') {
      return $resolveLogFile($relPath);
    }

    $rootReal = realpath(__DIR__);
    if ($rootReal === false || !is_dir($rootReal)) {
      return ['status' => 500, 'error' => 'No se pudo resolver la raíz del proyecto.'];
    }
    $rootNorm = rtrim(str_replace('\\', '/', $rootReal), '/');

    $clean = trim($relPath);
    $clean = ltrim(str_replace('\\', '/', $clean), '/');
    if (
      $clean === '' ||
      str_contains($clean, "\0") ||
      str_contains($clean, '://') ||
      preg_match('/^[a-zA-Z]:/', $clean) === 1 ||
      preg_match('#(^|/)\.\.?(/|$)#', $clean) === 1
    ) {
      return ['status' => 403, 'error' => 'Ruta de log no permitida.'];
    }

    if ($cleanScope === 'security') {
      if ($clean !== 'intrusions.log' && $clean !== 'App/Safety/intrusions.log') {
        return ['status' => 403, 'error' => 'Solo se permite intrusions.log en el alcance de seguridad.'];
      }
      $cand = $rootNorm . '/App/Safety/intrusions.log';
      if (is_link($cand)) {
        return ['status' => 403, 'error' => 'Enlaces simbólicos no permitidos.'];
      }
      $real = realpath($cand);
      if ($real === false || !is_file($real) || is_link($real)) {
        return ['status' => 404, 'error' => 'Archivo de seguridad no encontrado.'];
      }
      $realNorm = str_replace('\\', '/', $real);
      $safetyReal = realpath(__DIR__ . '/App/Safety');
      $safetyNorm = $safetyReal !== false ? rtrim(str_replace('\\', '/', $safetyReal), '/') : '';
      if ($safetyNorm === '' || !str_starts_with($realNorm, $safetyNorm . '/')) {
        return ['status' => 403, 'error' => 'Acceso denegado fuera de App/Safety/.'];
      }
      return ['status' => 200, 'path' => $realNorm, 'relative' => 'App/Safety/intrusions.log', 'scope' => 'security'];
    }

    if ($cleanScope !== 'server') {
      return ['status' => 400, 'error' => 'Alcance de log inválido.'];
    }

    // Deny-list dura de archivos sensibles/ejecutables
    $lowerClean = strtolower($clean);
    $baseLower = strtolower(basename($clean));
    if (
      str_starts_with($baseLower, '.env') ||
      str_starts_with($baseLower, '.ht') ||
      $baseLower === 'deploy.php' ||
      str_starts_with($baseLower, 'composer.') ||
      preg_match('/\.(php|phtml|phar|key|pem|crt|sqlite|sqlite3|db|sql|json|lock|ini|yml|yaml|sh|bat|ps1)$/i', $baseLower) === 1 ||
      str_starts_with($lowerClean, 'app/config/') ||
      str_starts_with($lowerClean, 'app/safety/') ||
      str_starts_with($lowerClean, 'vendor/') ||
      str_starts_with($lowerClean, 'database/')
    ) {
      return ['status' => 403, 'error' => 'Acceso denegado: ruta bloqueada por política de seguridad.'];
    }

    // Whitelist estricta de nombres de archivos de log del servidor
    $isValidServerName = preg_match('/^(error_log(\.txt)?|php_error\.log|[a-zA-Z0-9._-]+\.log|[a-zA-Z0-9._-]*error_log[a-zA-Z0-9._-]*\.txt)$/i', basename($clean)) === 1;
    if (!$isValidServerName) {
      return ['status' => 403, 'error' => 'Nombre de archivo no permitido como log del servidor.'];
    }

    $cand = $rootNorm . '/' . $clean;
    if (is_link($cand)) {
      return ['status' => 403, 'error' => 'Enlaces simbólicos no permitidos.'];
    }
    $target = realpath($cand);
    if ($target === false || !is_file($target) || is_link($target)) {
      return ['status' => 404, 'error' => 'Archivo de log del servidor no encontrado.'];
    }
    $targetNorm = str_replace('\\', '/', $target);
    if (!str_starts_with($targetNorm, $rootNorm . '/')) {
      return ['status' => 403, 'error' => 'Acceso denegado fuera del proyecto.'];
    }

    return ['status' => 200, 'path' => $targetNorm, 'relative' => substr($targetNorm, strlen($rootNorm) + 1), 'scope' => 'server'];
  };

  $openAppPdo = static function () use (
    $configuredDbDriver,
    $configuredDbHost,
    $configuredDbPort,
    $configuredDbDatabase,
    $configuredDbUser,
    $configuredDbPass,
    $configuredDbCharset,
    $resolveSqlitePath
  ): array {
    $driver = strtolower(trim($configuredDbDriver));
    if ($driver === '') {
      if ($resolveSqlitePath() !== null) {
        $driver = 'sqlite';
      } elseif ($configuredDbDatabase !== '') {
        $driver = 'mysql';
      }
    }

    if ($driver === 'sqlite') {
      if (!extension_loaded('pdo_sqlite')) {
        return ['status' => 500, 'error' => 'Extensión pdo_sqlite no disponible en el servidor.'];
      }
      $sqlitePath = $resolveSqlitePath();
      if ($sqlitePath === null) {
        return ['status' => 404, 'error' => 'No se encontró archivo SQLite en Database/.'];
      }
      try {
        $pdo = new PDO('sqlite:' . $sqlitePath, null, null, [
          PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
          PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
          PDO::ATTR_TIMEOUT            => 5,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');
        return ['status' => 200, 'pdo' => $pdo, 'driver' => 'sqlite', 'database' => 'Database/' . basename($sqlitePath)];
      } catch (Throwable $e) {
        return ['status' => 500, 'error' => 'Error abriendo SQLite: ' . $e->getMessage()];
      }
    }

    if ($configuredDbDatabase === '') {
      return ['status' => 404, 'error' => 'Base de datos no configurada en producción.'];
    }

    if ($driver === 'pgsql' || $driver === 'postgres' || $driver === 'postgresql') {
      if (!extension_loaded('pdo_pgsql')) {
        return ['status' => 500, 'error' => 'Extensión pdo_pgsql no disponible en el servidor.'];
      }
      try {
        $portStr = $configuredDbPort !== '' ? ';port=' . (int)$configuredDbPort : '';
        $dsn = "pgsql:host={$configuredDbHost}{$portStr};dbname={$configuredDbDatabase}";
        if ($configuredDbCharset !== '') {
          $dsn .= ";options='--client_encoding={$configuredDbCharset}'";
        }
        $pdo = new PDO($dsn, $configuredDbUser, $configuredDbPass, [
          PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
          PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
          PDO::ATTR_TIMEOUT            => 5,
        ]);
        return ['status' => 200, 'pdo' => $pdo, 'driver' => 'pgsql', 'database' => $configuredDbDatabase];
      } catch (Throwable $e) {
        return ['status' => 500, 'error' => 'Error conectando a PostgreSQL: ' . $e->getMessage()];
      }
    }

    if (!extension_loaded('pdo_mysql')) {
      return ['status' => 500, 'error' => 'Extensión pdo_mysql no disponible en el servidor.'];
    }
    try {
      $portStr = $configuredDbPort !== '' ? ';port=' . (int)$configuredDbPort : '';
      $charset = $configuredDbCharset !== '' ? $configuredDbCharset : 'utf8mb4';
      $dsn = "mysql:host={$configuredDbHost}{$portStr};dbname={$configuredDbDatabase};charset={$charset}";
      $pdo = new PDO($dsn, $configuredDbUser, $configuredDbPass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 5,
      ]);
      return ['status' => 200, 'pdo' => $pdo, 'driver' => 'mysql', 'database' => $configuredDbDatabase];
    } catch (Throwable $e) {
      return ['status' => 500, 'error' => 'Error conectando a MySQL: ' . $e->getMessage()];
    }
  };

  $sessionsTableExists = static function (PDO $pdo, string $driver): bool {
    if ($driver === 'sqlite') {
      $stmt = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'frame_user_sessions' LIMIT 1");
      return $stmt && $stmt->fetchColumn() !== false;
    }
    if ($driver === 'pgsql') {
      $stmt = $pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'frame_user_sessions' LIMIT 1");
      return $stmt && $stmt->fetchColumn() !== false;
    }
    $stmt = $pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'frame_user_sessions' LIMIT 1");
    return $stmt && $stmt->fetchColumn() !== false;
  };

  $removePhpSessionFilesDeploy = static function (array $phpSessionIds): int {
    $cleanIds = [];
    foreach ($phpSessionIds as $id) {
      $trimmed = trim((string)$id);
      if ($trimmed !== '' && preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $trimmed) === 1) {
        $cleanIds[$trimmed] = true;
      }
    }
    if (empty($cleanIds)) {
      return 0;
    }

    $dirs = [];
    $iniPath = (string)ini_get('session.save_path');
    if ($iniPath !== '') {
      if (str_contains($iniPath, ';')) {
        $parts = explode(';', $iniPath);
        $iniPath = (string)end($parts);
      }
      $cand = rtrim(str_replace('\\', '/', trim($iniPath)), '/');
      if ($cand !== '' && is_dir($cand)) {
        $dirs[] = $cand;
      }
    }
    $hash = substr(hash('sha256', str_replace('\\', '/', __DIR__)), 0, 12);
    $fallbackDir = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/') . '/frame_sessions_' . $hash;
    if (is_dir($fallbackDir)) {
      $dirs[] = $fallbackDir;
    }
    $dirs = array_values(array_unique($dirs));

    $removed = 0;
    foreach (array_keys($cleanIds) as $sessId) {
      foreach ($dirs as $dir) {
        $file = $dir . '/sess_' . $sessId;
        if (is_file($file) && !is_link($file) && @unlink($file)) {
          $removed++;
        }
      }
    }
    return $removed;
  };

  $auditSessionAction = static function (array $event) use ($clientIp): void {
    $secDir = __DIR__ . '/Logs/security';
    if (!is_dir($secDir)) {
      @mkdir($secDir, 0755, true);
    }
    if (!is_dir($secDir)) {
      return;
    }
    $event['timestamp'] = date('c');
    $event['actor_ip'] = $clientIp;
    $logFile = $secDir . '/session_revocations_' . date('d-m-Y') . '.json';
    $line = json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
  };

  $removeDirRecursive = static function (string $dirPath) use (&$removeDirRecursive): void {
    if (!is_dir($dirPath)) {
      return;
    }
    foreach (scandir($dirPath) ?: [] as $entry) {
      if ($entry === '.' || $entry === '..') {
        continue;
      }
      $full = $dirPath . '/' . $entry;
      if (is_dir($full) && !is_link($full)) {
        $removeDirRecursive($full);
      } else {
        @unlink($full);
      }
    }
    @rmdir($dirPath);
  };

  $handleRemoteAction = static function () use (
    $remoteAction,
    $payload,
    $resolveSqlitePath,
    $resolveLogFile,
    $resolveLogSource,
    $configuredExtraLogPaths,
    $openAppPdo,
    $sessionsTableExists,
    $removePhpSessionFilesDeploy,
    $auditSessionAction,
    $removeDirRecursive,
    $compiledCfgFile,
    $vaultFile,
    $envFile,
    $compiledCfgLoaded,
    $vaultSecretsLoaded,
    $vaultCipherLoaded,
    $vaultKeyFingerprint,
    $configSourceMode
  ): void {
    switch ($remoteAction) {
      case 'health':
        $sqlitePath = $resolveSqlitePath();
        $sqliteInfo = ['exists' => false, 'path' => null, 'size_bytes' => 0, 'mtime' => null, 'journal_mode' => null];
        if ($sqlitePath !== null) {
          $sqliteInfo['exists'] = true;
          $sqliteInfo['path'] = 'Database/' . basename($sqlitePath);
          $sqliteInfo['size_bytes'] = (int)@filesize($sqlitePath);
          $sqliteInfo['mtime'] = date('c', (int)@filemtime($sqlitePath));
          if (extension_loaded('pdo_sqlite')) {
            try {
              $pdo = new PDO('sqlite:' . $sqlitePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
              $pdo->exec('PRAGMA busy_timeout = 5000');
              $sqliteInfo['journal_mode'] = (string)$pdo->query('PRAGMA journal_mode')->fetchColumn();
              $pdo = null;
            } catch (Throwable $e) {
              $sqliteInfo['journal_mode'] = 'error: ' . $e->getMessage();
            }
          }
        }

        $mmdbPath = __DIR__ . '/App/DatabaseComponent/GeoLite2-City.mmdb';
        $geoipInfo = [
          'exists' => is_file($mmdbPath),
          'path' => 'App/DatabaseComponent/GeoLite2-City.mmdb',
          'size_bytes' => is_file($mmdbPath) ? (int)@filesize($mmdbPath) : 0,
          'mtime' => is_file($mmdbPath) ? date('c', (int)@filemtime($mmdbPath)) : null,
        ];

        $writableDirs = [];
        foreach (['Database', 'Cache/Views', 'Logs', 'Uploads', 'App/DatabaseComponent'] as $relDir) {
          $abs = __DIR__ . '/' . $relDir;
          $writableDirs[$relDir] = [
            'exists' => is_dir($abs),
            'writable' => is_dir($abs) && is_writable($abs),
          ];
        }

        $exts = [];
        foreach (['pdo_sqlite', 'sodium', 'gd', 'imagick', 'zip', 'zlib', 'curl', 'Zend OPcache'] as $extName) {
          $exts[$extName] = extension_loaded($extName);
        }

        $patchedMatrix = ['8.6' => '8.6.0', '8.5' => '8.5.13', '8.4' => '8.4.28', '8.3' => '8.3.37', '8.2' => '8.2.36'];
        $verParts = explode('.', PHP_VERSION);
        $phpBranch = ($verParts[0] ?? '0') . '.' . ($verParts[1] ?? '0');
        $patchedMin = $patchedMatrix[$phpBranch] ?? null;
        $isEolPhp = version_compare(PHP_VERSION, '8.2.0', '<');
        $isPatchedPhp = version_compare(PHP_VERSION, '8.6.0', '>=') || ($patchedMin !== null && version_compare(PHP_VERSION, $patchedMin, '>='));
        $cfgTz = trim((string)get_cfg_var('date.timezone'));
        $tzValid = $cfgTz !== '' && in_array($cfgTz, DateTimeZone::listIdentifiers(), true);

        echo json_encode([
          'success' => true,
          'receiver_version' => '2.1',
          'capabilities' => ['logs_incremental', 'server_logs', 'sessions', 'receiver_update'],
          'php_version' => PHP_VERSION,
          'sapi' => PHP_SAPI,
          'os' => PHP_OS_FAMILY,
          'server_time' => date('c'),
          'extensions' => $exts,
          'limits' => [
            'upload_max_filesize' => (string)ini_get('upload_max_filesize'),
            'post_max_size' => (string)ini_get('post_max_size'),
            'memory_limit' => (string)ini_get('memory_limit'),
            'max_execution_time' => (string)ini_get('max_execution_time'),
          ],
          'disk' => [
            'free_bytes' => @disk_free_space(__DIR__),
            'total_bytes' => @disk_total_space(__DIR__),
          ],
          'writable' => $writableDirs,
          'sqlite' => $sqliteInfo,
          'geoip' => $geoipInfo,
          'security' => [
            'php_branch' => $phpBranch,
            'patched_version' => $patchedMin,
            'is_patched' => $isPatchedPhp,
            'is_eol' => $isEolPhp,
            'upload_progress_enabled' => filter_var((string)ini_get('session.upload_progress.enabled'), FILTER_VALIDATE_BOOLEAN),
            'date_timezone_ini' => $cfgTz,
            'date_timezone_valid' => $tzValid,
            'zend_exception_ignore_args' => filter_var((string)ini_get('zend.exception_ignore_args'), FILTER_VALIDATE_BOOLEAN),
            'fatal_error_backtraces' => PHP_VERSION_ID >= 80500 ? filter_var((string)ini_get('fatal_error_backtraces'), FILTER_VALIDATE_BOOLEAN) : null,
            'cgi_fix_pathinfo' => filter_var((string)ini_get('cgi.fix_pathinfo'), FILTER_VALIDATE_BOOLEAN),
            'allow_url_fopen' => filter_var((string)ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN),
            'allow_url_include' => filter_var((string)ini_get('allow_url_include'), FILTER_VALIDATE_BOOLEAN),
            'phar_readonly' => filter_var((string)ini_get('phar.readonly'), FILTER_VALIDATE_BOOLEAN),
            'soap_loaded' => extension_loaded('soap'),
            'expose_php' => filter_var((string)ini_get('expose_php'), FILTER_VALIDATE_BOOLEAN),
            'display_errors' => filter_var((string)ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN),
          ],
        ]);
        return;

      case 'geoip_chunk':
        $uploadId = '';
        $chunkIdxRaw = '';
        $chunkTotalRaw = '';
        $clientChunkSha = '';
        $chunkBytes = null;
        $chunkTmpFile = null;

        if (!empty($_FILES['package']['tmp_name']) && is_uploaded_file($_FILES['package']['tmp_name'])) {
          $pkgTmp = (string)$_FILES['package']['tmp_name'];
          if (!class_exists('ZipArchive')) {
            @unlink($pkgTmp);
            http_response_code(500);
            echo json_encode(['error' => 'ZipArchive no está disponible en el servidor.']);
            return;
          }
          $z = new ZipArchive();
          if ($z->open($pkgTmp) !== true) {
            @unlink($pkgTmp);
            http_response_code(422);
            echo json_encode(['error' => 'Paquete ZIP de fragmento GeoIP inválido o dañado.']);
            return;
          }
          $metaRaw = $z->getFromName('meta.json');
          $dataRaw = $z->getFromName('chunk.dat');
          $z->close();
          @unlink($pkgTmp);

          $meta = is_string($metaRaw) ? json_decode($metaRaw, true) : null;
          if (!is_array($meta) || !is_string($dataRaw)) {
            http_response_code(400);
            echo json_encode(['error' => 'Estructura interna del ZIP de fragmento GeoIP inválida.']);
            return;
          }
          $uploadId = (string)($meta['upload_id'] ?? '');
          $chunkIdxRaw = (string)($meta['chunk_index'] ?? '');
          $chunkTotalRaw = (string)($meta['chunk_total'] ?? '');
          $clientChunkSha = strtolower(trim((string)($meta['chunk_sha256'] ?? '')));
          $chunkBytes = $dataRaw;
        } elseif (isset($payload['chunk_b64'])) {
          $uploadId = (string)($payload['upload_id'] ?? '');
          $chunkIdxRaw = (string)($payload['chunk_index'] ?? '');
          $chunkTotalRaw = (string)($payload['chunk_total'] ?? '');
          $clientChunkSha = strtolower(trim((string)($payload['chunk_sha256'] ?? '')));
          $decoded = base64_decode((string)$payload['chunk_b64'], true);
          if ($decoded === false) {
            http_response_code(400);
            echo json_encode(['error' => 'Contenido Base64 de fragmento GeoIP inválido.']);
            return;
          }
          $chunkBytes = $decoded;
        } else {
          $uploadId = (string)($_POST['upload_id'] ?? '');
          $chunkIdxRaw = (string)($_POST['chunk_index'] ?? '');
          $chunkTotalRaw = (string)($_POST['chunk_total'] ?? '');
          $clientChunkSha = strtolower(trim((string)($_POST['chunk_sha256'] ?? '')));
          $chunkTmpFile = (string)($_FILES['chunk']['tmp_name'] ?? '');
        }

        $validUploadId = preg_match("/^[a-f0-9]{16,64}$/", $uploadId) === 1;
        if (!$validUploadId || !ctype_digit($chunkIdxRaw) || !ctype_digit($chunkTotalRaw)) {
          http_response_code(400);
          echo json_encode(['error' => 'Parámetros de fragmento GeoIP inválidos.']);
          return;
        }

        $chunkIndex = (int)$chunkIdxRaw;
        $chunkTotal = (int)$chunkTotalRaw;
        if ($chunkTotal < 1 || $chunkTotal > 1024 || $chunkIndex < 0 || $chunkIndex >= $chunkTotal) {
          http_response_code(400);
          echo json_encode(['error' => 'Índices de fragmento GeoIP fuera de rango.']);
          return;
        }

        if ($chunkBytes !== null) {
          $chunkSize = strlen($chunkBytes);
          if ($chunkSize <= 0 || $chunkSize > 16 * 1024 * 1024) {
            http_response_code(413);
            echo json_encode(['error' => 'Tamaño de fragmento GeoIP inválido o excede 16 MB.']);
            return;
          }
          $actualChunkSha = strtolower(hash('sha256', $chunkBytes));
        } else {
          $chunkSize = (int)@filesize((string)$chunkTmpFile);
          if ($chunkSize <= 0 || $chunkSize > 16 * 1024 * 1024) {
            http_response_code(413);
            echo json_encode(['error' => 'Tamaño de fragmento GeoIP inválido o excede 16 MB.']);
            return;
          }
          $actualChunkSha = strtolower((string)@hash_file('sha256', (string)$chunkTmpFile));
        }

        if ($clientChunkSha !== '' && !hash_equals($clientChunkSha, $actualChunkSha)) {
          http_response_code(422);
          echo json_encode(['error' => 'El SHA-256 del fragmento GeoIP no coincide.']);
          return;
        }

        // Limpiar cargas GeoIP temporales abandonadas (> 2 horas)
        $tmpRoot = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/');
        foreach (glob($tmpRoot . '/frame_geoip_*') ?: [] as $staleDir) {
          if (is_dir($staleDir) && (time() - (int)@filemtime($staleDir)) > 7200) {
            $removeDirRecursive($staleDir);
          }
        }

        $chunkDir = $tmpRoot . '/frame_geoip_' . sha1(__FILE__) . '_' . $uploadId;
        if (!is_dir($chunkDir) && !@mkdir($chunkDir, 0755, true)) {
          http_response_code(500);
          echo json_encode(['error' => 'No se pudo crear directorio temporal para fragmentos GeoIP.']);
          return;
        }

        $partFile = $chunkDir . '/chunk_' . $chunkIndex . '.part';
        if ($chunkBytes !== null) {
          if (@file_put_contents($partFile, $chunkBytes, LOCK_EX) === false) {
            http_response_code(500);
            echo json_encode(['error' => 'No se pudo almacenar el fragmento GeoIP en el servidor.']);
            return;
          }
        } elseif (!@move_uploaded_file((string)$chunkTmpFile, $partFile)) {
          http_response_code(500);
          echo json_encode(['error' => 'No se pudo almacenar el fragmento GeoIP en el servidor.']);
          return;
        }

        echo json_encode([
          'success' => true,
          'upload_id' => $uploadId,
          'chunk_index' => $chunkIndex,
          'chunk_total' => $chunkTotal,
          'bytes' => (int)@filesize($partFile),
          'chunk_sha256' => $actualChunkSha,
        ]);
        return;

      case 'geoip_commit':
        $uploadId = (string)($payload['upload_id'] ?? '');
        $chunkTotal = (int)($payload['chunk_total'] ?? 0);
        $expectedGzSha = strtolower(trim((string)($payload['gz_sha256'] ?? '')));
        $expectedMmdbSha = strtolower(trim((string)($payload['mmdb_sha256'] ?? '')));

        $validUploadId = preg_match("/^[a-f0-9]{16,64}$/", $uploadId) === 1;
        $validGzSha = preg_match("/^[a-f0-9]{64}$/", $expectedGzSha) === 1;
        if (!$validUploadId || $chunkTotal < 1 || $chunkTotal > 1024 || !$validGzSha) {
          http_response_code(400);
          echo json_encode(['error' => 'Parámetros de confirmación GeoIP inválidos.']);
          return;
        }

        $tmpRoot = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/');
        $chunkDir = $tmpRoot . '/frame_geoip_' . sha1(__FILE__) . '_' . $uploadId;
        if (!is_dir($chunkDir)) {
          http_response_code(404);
          echo json_encode(['error' => 'Sesión de subida GeoIP no encontrada o expirada.']);
          return;
        }

        $assembledGz = $chunkDir . '/assembled.mmdb.gz';
        $tmpMmdb = null;
        try {
          $outFp = @fopen($assembledGz, 'wb');
          if (!$outFp) {
            http_response_code(500);
            echo json_encode(['error' => 'No se pudo ensamblar archivo comprimido GeoIP.']);
            return;
          }

          $gzHashCtx = hash_init('sha256');
          for ($i = 0; $i < $chunkTotal; $i++) {
            $partFile = $chunkDir . '/chunk_' . $i . '.part';
            if (!is_file($partFile)) {
              fclose($outFp);
              http_response_code(422);
              echo json_encode(['error' => "Falta el fragmento GeoIP #{$i}."]);
              return;
            }
            $inFp = @fopen($partFile, 'rb');
            if (!$inFp) {
              fclose($outFp);
              http_response_code(500);
              echo json_encode(['error' => "No se pudo leer el fragmento GeoIP #{$i}."]);
              return;
            }
            while (!feof($inFp)) {
              $buf = fread($inFp, 65536);
              if ($buf !== false && $buf !== '') {
                fwrite($outFp, $buf);
                hash_update($gzHashCtx, $buf);
              }
            }
            fclose($inFp);
          }
          fclose($outFp);

          $actualGzSha = hash_final($gzHashCtx);
          if (!hash_equals($expectedGzSha, $actualGzSha)) {
            http_response_code(422);
            echo json_encode(['error' => 'Integridad del paquete .gz comprometida (SHA-256 no coincide).']);
            return;
          }

          if (!function_exists('gzopen')) {
            http_response_code(500);
            echo json_encode(['error' => 'La extensión zlib no está habilitada en el servidor.']);
            return;
          }

          $geoDir = __DIR__ . '/App/DatabaseComponent';
          if (!is_dir($geoDir) && !@mkdir($geoDir, 0755, true)) {
            http_response_code(500);
            echo json_encode(['error' => 'No se pudo crear App/DatabaseComponent/ en el servidor.']);
            return;
          }

          $tmpMmdb = $geoDir . '/GeoLite2-City.mmdb.tmp.' . bin2hex(random_bytes(4));
          $gzFp = @gzopen($assembledGz, 'rb');
          $mmdbFp = @fopen($tmpMmdb, 'wb');
          if (!$gzFp || !$mmdbFp) {
            if ($gzFp) gzclose($gzFp);
            if ($mmdbFp) fclose($mmdbFp);
            http_response_code(500);
            echo json_encode(['error' => 'No se pudo descomprimir el archivo GeoIP.']);
            return;
          }

          $maxMmdbBytes = 250 * 1024 * 1024;
          $written = 0;
          $mmdbHashCtx = hash_init('sha256');
          while (!gzeof($gzFp)) {
            $chunk = gzread($gzFp, 65536);
            if ($chunk === false) {
              break;
            }
            if ($chunk !== '') {
              $written += strlen($chunk);
              if ($written > $maxMmdbBytes) {
                gzclose($gzFp);
                fclose($mmdbFp);
                @unlink($tmpMmdb);
                http_response_code(413);
                echo json_encode(['error' => 'El archivo descomprimido GeoIP excede el límite seguro (250 MB).']);
                return;
              }
              fwrite($mmdbFp, $chunk);
              hash_update($mmdbHashCtx, $chunk);
            }
          }
          gzclose($gzFp);
          fclose($mmdbFp);

          $actualMmdbSha = hash_final($mmdbHashCtx);
          if ($expectedMmdbSha !== '' && !hash_equals($expectedMmdbSha, $actualMmdbSha)) {
            @unlink($tmpMmdb);
            http_response_code(422);
            echo json_encode(['error' => 'El SHA-256 del archivo .mmdb descomprimido no coincide.']);
            return;
          }

          // Verificar firma de metadatos binaria estándar de MaxMind MMDB en los últimos 128 KB
          $checkFp = @fopen($tmpMmdb, 'rb');
          $hasMaxMindMarker = false;
          if ($checkFp) {
            $totalSize = (int)@filesize($tmpMmdb);
            $seekPos = max(0, $totalSize - 131072);
            fseek($checkFp, $seekPos);
            $tailBytes = (string)fread($checkFp, 131072);
            fclose($checkFp);
            $hasMaxMindMarker = str_contains($tailBytes, "\xab\xcd\xefMaxMind.com");
          }
          if (!$hasMaxMindMarker) {
            @unlink($tmpMmdb);
            http_response_code(422);
            echo json_encode(['error' => 'El archivo recibido no tiene una firma binaria MaxMind (.mmdb) válida.']);
            return;
          }

          $finalMmdb = $geoDir . '/GeoLite2-City.mmdb';
          @chmod($tmpMmdb, 0644);
          if (!@rename($tmpMmdb, $finalMmdb)) {
            if (!@copy($tmpMmdb, $finalMmdb)) {
              @unlink($tmpMmdb);
              http_response_code(500);
              echo json_encode(['error' => 'No se pudo reemplazar App/DatabaseComponent/GeoLite2-City.mmdb.']);
              return;
            }
            @unlink($tmpMmdb);
          }

          echo json_encode([
            'success' => true,
            'path' => 'App/DatabaseComponent/GeoLite2-City.mmdb',
            'size_bytes' => (int)@filesize($finalMmdb),
            'sha256' => $actualMmdbSha,
          ]);
        } finally {
          if (is_string($tmpMmdb) && is_file($tmpMmdb)) {
            @unlink($tmpMmdb);
          }
          $removeDirRecursive($chunkDir);
        }
        return;

      case 'db_info':
        $sqlitePath = $resolveSqlitePath();
        if ($sqlitePath === null) {
          http_response_code(404);
          echo json_encode(['error' => 'No se encontró ningún archivo SQLite en Database/.']);
          return;
        }
        if (!extension_loaded('pdo_sqlite')) {
          http_response_code(500);
          echo json_encode(['error' => 'La extensión pdo_sqlite no está disponible en el servidor.']);
          return;
        }

        $pdo = new PDO('sqlite:' . $sqlitePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $journalMode = (string)$pdo->query('PRAGMA journal_mode')->fetchColumn();

        $tablesRows = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
        $hasSequence = (bool)$pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'")->fetchColumn();
        $seqMap = [];
        if ($hasSequence) {
          foreach ($pdo->query('SELECT name, seq FROM sqlite_sequence')->fetchAll(PDO::FETCH_ASSOC) as $seqRow) {
            $seqMap[(string)$seqRow['name']] = (int)$seqRow['seq'];
          }
        }

        $tables = [];
        foreach ($tablesRows as $tblName) {
          $tbl = (string)$tblName;
          $safeTbl = '"' . str_replace('"', '""', $tbl) . '"';
          $cnt = (int)$pdo->query("SELECT COUNT(*) FROM {$safeTbl}")->fetchColumn();
          $tables[] = [
            'name' => $tbl,
            'rows' => $cnt,
            'sequence' => $seqMap[$tbl] ?? null,
          ];
        }
        $pdo = null;

        echo json_encode([
          'success' => true,
          'database' => basename($sqlitePath),
          'size_bytes' => (int)@filesize($sqlitePath),
          'journal_mode' => $journalMode,
          'tables' => $tables,
        ]);
        return;

      case 'db_pull':
        $sqlitePath = $resolveSqlitePath();
        if ($sqlitePath === null) {
          http_response_code(404);
          echo json_encode(['error' => 'No se encontró ningún archivo SQLite en Database/.']);
          return;
        }
        if (!extension_loaded('pdo_sqlite') || !function_exists('gzopen')) {
          http_response_code(500);
          echo json_encode(['error' => 'Se requieren pdo_sqlite y zlib en el servidor para exportar la BD.']);
          return;
        }

        $tmpDir = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/');
        $tmpSnap = $tmpDir . '/frame_pull_' . bin2hex(random_bytes(8)) . '.sqlite';
        $tmpGz = $tmpSnap . '.gz';
        register_shutdown_function(static function () use ($tmpSnap, $tmpGz): void {
          if (is_file($tmpSnap)) @unlink($tmpSnap);
          if (is_file($tmpGz)) @unlink($tmpGz);
        });

        try {
          $pdo = new PDO('sqlite:' . $sqlitePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
          $pdo->exec('PRAGMA busy_timeout = 5000');
          $pdo->exec('VACUUM INTO ' . $pdo->quote($tmpSnap));
          $pdo = null;
        } catch (Throwable $e) {
          http_response_code(500);
          echo json_encode(['error' => 'Error generando snapshot consistente SQLite: ' . $e->getMessage()]);
          return;
        }

        $inFp = @fopen($tmpSnap, 'rb');
        $gzFp = @gzopen($tmpGz, 'wb6');
        if (!$inFp || !$gzFp) {
          if ($inFp) fclose($inFp);
          if ($gzFp) gzclose($gzFp);
          http_response_code(500);
          echo json_encode(['error' => 'No se pudo comprimir el snapshot SQLite.']);
          return;
        }
        while (!feof($inFp)) {
          $chunk = fread($inFp, 65536);
          if ($chunk !== false && $chunk !== '') {
            gzwrite($gzFp, $chunk);
          }
        }
        fclose($inFp);
        gzclose($gzFp);
        @unlink($tmpSnap);

        $gzSha = (string)@hash_file('sha256', $tmpGz);
        $gzSize = (int)@filesize($tmpGz);
        $downloadName = pathinfo($sqlitePath, PATHINFO_FILENAME) . '_' . date('Ymd_His') . '.sqlite.gz';

        while (ob_get_level() > 0) {
          @ob_end_clean();
        }
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Content-Length: ' . $gzSize);
        header('X-Backup-Sha256: ' . $gzSha);
        header('X-Backup-Database: ' . basename($sqlitePath));
        readfile($tmpGz);
        @unlink($tmpGz);
        exit;

      case 'db_truncate':
        $sqlitePath = $resolveSqlitePath();
        if ($sqlitePath === null) {
          http_response_code(404);
          echo json_encode(['error' => 'No se encontró ningún archivo SQLite en Database/.']);
          return;
        }
        if (!extension_loaded('pdo_sqlite')) {
          http_response_code(500);
          echo json_encode(['error' => 'La extensión pdo_sqlite no está disponible en el servidor.']);
          return;
        }

        $reqTables = $payload['tables'] ?? [];
        if (!is_array($reqTables) || empty($reqTables)) {
          http_response_code(400);
          echo json_encode(['error' => 'Debes indicar al menos una tabla para truncar.']);
          return;
        }

        $cleanTables = [];
        foreach ($reqTables as $rawTbl) {
          if (!is_string($rawTbl)) {
            http_response_code(400);
            echo json_encode(['error' => 'Nombre de tabla inválido.']);
            return;
          }
          $tbl = trim($rawTbl);
          $validTbl = preg_match("/^[a-zA-Z_][a-zA-Z0-9_]*$/", $tbl) === 1;
          if (!$validTbl || stripos($tbl, 'sqlite_') === 0) {
            http_response_code(400);
            echo json_encode(['error' => "Nombre de tabla no permitido o protegido: {$tbl}"]);
            return;
          }
          if (!in_array($tbl, $cleanTables, true)) {
            $cleanTables[] = $tbl;
          }
        }

        $pdo = new PDO('sqlite:' . $sqlitePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        $existingTables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($cleanTables as $tbl) {
          if (!in_array($tbl, $existingTables, true)) {
            $pdo = null;
            http_response_code(400);
            echo json_encode(['error' => "La tabla '{$tbl}' no existe en la base de datos."]);
            return;
          }
        }

        $hasSequence = (bool)$pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'")->fetchColumn();
        $summary = [];

        try {
          $pdo->exec('BEGIN IMMEDIATE');
          $seqStmt = $hasSequence ? $pdo->prepare('DELETE FROM sqlite_sequence WHERE name = ?') : null;
          foreach ($cleanTables as $tbl) {
            $safeTbl = '"' . str_replace('"', '""', $tbl) . '"';
            $beforeRows = (int)$pdo->query("SELECT COUNT(*) FROM {$safeTbl}")->fetchColumn();
            $pdo->exec("DELETE FROM {$safeTbl}");
            if ($seqStmt !== null) {
              $seqStmt->execute([$tbl]);
            }
            $summary[$tbl] = [
              'deleted_rows' => $beforeRows,
              'autoincrement_reset' => $hasSequence,
            ];
          }
          $pdo->exec('COMMIT');
        } catch (Throwable $e) {
          if ($pdo->inTransaction()) {
            $pdo->exec('ROLLBACK');
          }
          $pdo = null;
          http_response_code(500);
          echo json_encode(['error' => 'Error truncando tablas: ' . $e->getMessage()]);
          return;
        }

        $vacuumed = false;
        try {
          $pdo->exec('VACUUM');
          $vacuumed = true;
        } catch (Throwable $e) {
          $vacuumed = false;
        }
        $pdo = null;

        echo json_encode([
          'success' => true,
          'database' => basename($sqlitePath),
          'truncated' => $summary,
          'vacuum' => $vacuumed,
        ]);
        return;

      case 'cache_clear':
        $viewCache = __DIR__ . '/Cache/Views';
        $removed = 0;
        if (is_dir($viewCache)) {
          $cleanCacheDir = static function (string $dir, bool $isRoot) use (&$cleanCacheDir, &$removed): void {
            foreach (scandir($dir) ?: [] as $entry) {
              if ($entry === '.' || $entry === '..' || ($isRoot && $entry === '.gitkeep')) {
                continue;
              }
              $full = $dir . '/' . $entry;
              if (is_dir($full) && !is_link($full)) {
                $cleanCacheDir($full, false);
                @rmdir($full);
              } elseif (is_file($full) || is_link($full)) {
                if (@unlink($full)) {
                  $removed++;
                }
              }
            }
          };
          $cleanCacheDir($viewCache, true);
        }
        $opcacheCleared = function_exists('opcache_reset') ? @opcache_reset() : false;

        echo json_encode([
          'success' => true,
          'removed_files' => $removed,
          'opcache_reset' => (bool)$opcacheCleared,
        ]);
        return;

      case 'logs_list':
        $logsReal = realpath(__DIR__ . '/Logs');
        $files = [];
        if ($logsReal !== false && is_dir($logsReal)) {
          $logsNorm = rtrim(str_replace('\\', '/', $logsReal), '/');
          $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($logsReal, RecursiveDirectoryIterator::SKIP_DOTS)
          );
          foreach ($it as $entry) {
            if (!$entry->isFile() || $entry->isLink()) {
              continue;
            }
            $base = $entry->getFilename();
            if ($base === '.gitkeep' || $base === '.htaccess') {
              continue;
            }
            $fullNorm = str_replace('\\', '/', (string)$entry->getRealPath());
            if (!str_starts_with($fullNorm, $logsNorm . '/')) {
              continue;
            }
            $rel = substr($fullNorm, strlen($logsNorm) + 1);
            $dirPart = dirname($rel);
            $folder = ($dirPart === '.' || $dirPart === '') ? '(raíz)' : $dirPart;
            $files[] = [
              'file'       => $rel,
              'folder'     => $folder,
              'scope'      => 'logs',
              'format'     => str_ends_with(strtolower($rel), '.json') ? 'jsonl' : 'text',
              'size_bytes' => (int)$entry->getSize(),
              'mtime'      => date('c', (int)$entry->getMTime()),
              'mtime_ts'   => (int)$entry->getMTime(),
            ];
          }
          usort($files, static fn(array $a, array $b): int => strcmp($a['file'], $b['file']));
        }

        // Fuentes de log del servidor y seguridad
        $serverCandidates = ['error_log', 'error_log.txt', 'php_error.log'];
        if (trim($configuredExtraLogPaths) !== '') {
          foreach (explode(',', $configuredExtraLogPaths) as $p) {
            $trimmed = ltrim(trim(str_replace('\\', '/', $p)), '/');
            if ($trimmed !== '' && !in_array($trimmed, $serverCandidates, true)) {
              $serverCandidates[] = $trimmed;
            }
          }
        }
        $rejectedPaths = [];
        if (is_array($payload['extra_paths'] ?? null)) {
          foreach ($payload['extra_paths'] as $p) {
            if (!is_string($p)) {
              continue;
            }
            $trimmed = ltrim(trim(str_replace('\\', '/', $p)), '/');
            if ($trimmed !== '' && !in_array($trimmed, $serverCandidates, true)) {
              $serverCandidates[] = $trimmed;
            }
          }
        }

        $serverFiles = [];
        $seenServerPaths = [];
        foreach ($serverCandidates as $cand) {
          $resSrv = $resolveLogSource('server', $cand);
          if ($resSrv['status'] === 200) {
            $abs = $resSrv['path'];
            if (isset($seenServerPaths[$abs])) {
              continue;
            }
            $seenServerPaths[$abs] = true;
            $mtimeTs = (int)@filemtime($abs);
            $serverFiles[] = [
              'file'       => $resSrv['relative'],
              'label'      => '/' . $resSrv['relative'],
              'scope'      => 'server',
              'format'     => 'text',
              'size_bytes' => (int)@filesize($abs),
              'mtime'      => date('c', $mtimeTs),
              'mtime_ts'   => $mtimeTs,
            ];
          } elseif ($resSrv['status'] === 403) {
            $rejectedPaths[] = ['path' => $cand, 'reason' => $resSrv['error']];
          }
        }

        $secRes = $resolveLogSource('security', 'intrusions.log');
        if ($secRes['status'] === 200) {
          $abs = $secRes['path'];
          $mtimeTs = (int)@filemtime($abs);
          $serverFiles[] = [
            'file'       => 'intrusions.log',
            'label'      => 'App/Safety/intrusions.log',
            'scope'      => 'security',
            'format'     => 'text',
            'size_bytes' => (int)@filesize($abs),
            'mtime'      => date('c', $mtimeTs),
            'mtime_ts'   => $mtimeTs,
          ];
        }

        echo json_encode([
          'success'        => true,
          'files'          => $files,
          'server_files'   => $serverFiles,
          'rejected_paths' => $rejectedPaths,
        ]);
        return;

      case 'logs_tail':
        $scope = (string)($payload['scope'] ?? 'logs');
        $relFile = (string)($payload['file'] ?? '');
        $linesCount = (int)($payload['lines'] ?? 100);
        if ($linesCount < 1) $linesCount = 1;
        if ($linesCount > 5000) $linesCount = 5000;

        $hasOffset = array_key_exists('offset', $payload) && $payload['offset'] !== null && $payload['offset'] !== '';
        $offset = $hasOffset ? max(0, (int)$payload['offset']) : null;
        $clientMtime = (int)($payload['mtime_ts'] ?? 0);
        $maxBytes = (int)($payload['max_bytes'] ?? 131072);
        if ($maxBytes < 1024) $maxBytes = 1024;
        if ($maxBytes > 524288) $maxBytes = 524288;

        $resolved = $resolveLogSource($scope, $relFile);
        if ($resolved['status'] !== 200) {
          http_response_code($resolved['status']);
          echo json_encode(['error' => $resolved['error']]);
          return;
        }

        $logPath = $resolved['path'];
        clearstatcache(true, $logPath);
        $size = (int)@filesize($logPath);
        $mtimeTs = (int)@filemtime($logPath);

        if ($offset !== null) {
          if ($offset === $size && ($clientMtime <= 0 || $clientMtime === $mtimeTs)) {
            echo json_encode([
              'success'         => true,
              'changed'         => false,
              'truncated'       => false,
              'scope'           => $resolved['scope'],
              'file'            => $resolved['relative'],
              'size_bytes'      => $size,
              'mtime'           => date('c', $mtimeTs),
              'mtime_ts'        => $mtimeTs,
              'offset'          => $offset,
              'next_offset'     => $offset,
              'has_more'        => false,
              'lines_requested' => $linesCount,
              'lines'           => [],
            ]);
            return;
          }

          $truncated = false;
          if ($offset > $size) {
            $offset = 0;
            $truncated = true;
          }

          $linesOut = [];
          $nextOffset = $offset;
          $hasMore = false;
          if ($size > $offset) {
            $fp = @fopen($logPath, 'rb');
            if ($fp) {
              @fseek($fp, $offset);
              $chunk = (string)@fread($fp, $maxBytes);
              $eofReached = feof($fp);
              fclose($fp);

              if ($chunk !== '') {
                if (!$eofReached) {
                  $lastNl = strrpos($chunk, "\n");
                  if ($lastNl !== false) {
                    $chunk = substr($chunk, 0, $lastNl + 1);
                    $hasMore = true;
                  }
                }
                $nextOffset = $offset + strlen($chunk);
                if ($nextOffset < $size) {
                  $hasMore = true;
                }
                $rawLines = preg_split("/\r\n|\n|\r/", rtrim($chunk, "\r\n")) ?: [];
                foreach ($rawLines as $ln) {
                  if ($ln !== '') {
                    $linesOut[] = $ln;
                  }
                }
              }
            }
          }

          echo json_encode([
            'success'         => true,
            'changed'         => true,
            'truncated'       => $truncated,
            'scope'           => $resolved['scope'],
            'file'            => $resolved['relative'],
            'size_bytes'      => $size,
            'mtime'           => date('c', $mtimeTs),
            'mtime_ts'        => $mtimeTs,
            'offset'          => $offset,
            'next_offset'     => $nextOffset,
            'has_more'        => $hasMore,
            'lines_requested' => $linesCount,
            'lines'           => $linesOut,
          ]);
          return;
        }

        // Lectura inicial optimizada desde el final (máx. 2 MB hacia atrás para evitar leer archivos enormes desde 0)
        $ring = [];
        $totalLines = 0;
        if ($size > 0) {
          $fp = @fopen($logPath, 'rb');
          if ($fp) {
            if ($size <= 2097152) {
              while (($line = fgets($fp)) !== false) {
                $totalLines++;
                $ring[] = rtrim($line, "\r\n");
                if (count($ring) > $linesCount) {
                  array_shift($ring);
                }
              }
            } else {
              $chunkSize = 16384;
              $pos = $size;
              $buffer = '';
              $bytesScanned = 0;
              while ($pos > 0 && $bytesScanned < 2097152) {
                $readLen = min($chunkSize, $pos);
                $pos -= $readLen;
                $bytesScanned += $readLen;
                fseek($fp, $pos);
                $data = (string)fread($fp, $readLen);
                $buffer = $data . $buffer;
                if (substr_count($buffer, "\n") > ($linesCount + 2)) {
                  break;
                }
              }
              $split = preg_split("/\r\n|\n|\r/", rtrim($buffer, "\r\n")) ?: [];
              if ($pos > 0 && count($split) > 1) {
                array_shift($split);
              }
              $ring = array_slice($split, -$linesCount);
              $totalLines = count($ring);
            }
            fclose($fp);
          }
        }

        echo json_encode([
          'success'         => true,
          'changed'         => true,
          'truncated'       => false,
          'scope'           => $resolved['scope'],
          'file'            => $resolved['relative'],
          'size_bytes'      => $size,
          'mtime'           => date('c', $mtimeTs),
          'mtime_ts'        => $mtimeTs,
          'next_offset'     => $size,
          'has_more'        => false,
          'lines_requested' => $linesCount,
          'total_lines'     => $totalLines,
          'lines'           => $ring,
        ]);
        return;

      case 'logs_clear':
        $scope = (string)($payload['scope'] ?? 'logs');
        $targetFiles = $payload['files'] ?? [];
        $pathsToClear = [];
        if (is_array($targetFiles) && !empty($targetFiles)) {
          foreach ($targetFiles as $tf) {
            if (!is_string($tf)) {
              http_response_code(400);
              echo json_encode(['error' => 'Nombre de archivo de log inválido.']);
              return;
            }
            $resolved = $resolveLogSource($scope, $tf);
            if ($resolved['status'] !== 200) {
              http_response_code($resolved['status']);
              echo json_encode(['error' => $resolved['error']]);
              return;
            }
            $pathsToClear[$resolved['relative']] = $resolved['path'];
          }
        } else {
          $logsReal = realpath(__DIR__ . '/Logs');
          if ($logsReal !== false && is_dir($logsReal)) {
            $logsNorm = rtrim(str_replace('\\', '/', $logsReal), '/');
            $it = new RecursiveIteratorIterator(
              new RecursiveDirectoryIterator($logsReal, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($it as $entry) {
              if (!$entry->isFile()) {
                continue;
              }
              $base = $entry->getFilename();
              if ($base === '.gitkeep' || $base === '.htaccess') {
                continue;
              }
              $fullNorm = str_replace('\\', '/', (string)$entry->getRealPath());
              if (str_starts_with($fullNorm, $logsNorm . '/')) {
                $rel = substr($fullNorm, strlen($logsNorm) + 1);
                $pathsToClear[$rel] = $fullNorm;
              }
            }
          }
        }

        $cleared = [];
        foreach ($pathsToClear as $rel => $abs) {
          $prevBytes = (int)@filesize($abs);
          $fp = @fopen($abs, 'c+b');
          if ($fp && @flock($fp, LOCK_EX)) {
            ftruncate($fp, 0);
            fflush($fp);
            flock($fp, LOCK_UN);
            fclose($fp);
            $cleared[] = ['file' => $rel, 'freed_bytes' => $prevBytes];
          } elseif ($fp) {
            fclose($fp);
          }
        }

        echo json_encode([
          'success' => true,
          'cleared_count' => count($cleared),
          'cleared' => $cleared,
        ]);
        return;

      case 'sessions_search':
        $connRes = $openAppPdo();
        if ($connRes['status'] !== 200) {
          http_response_code($connRes['status']);
          echo json_encode(['error' => $connRes['error']]);
          return;
        }
        /** @var PDO $pdo */
        $pdo = $connRes['pdo'];
        $driver = (string)$connRes['driver'];
        if (!$sessionsTableExists($pdo, $driver)) {
          echo json_encode([
            'success'      => true,
            'table_exists' => false,
            'driver'       => $driver,
            'database'     => $connRes['database'],
            'server_time'  => date('c'),
            'users'        => [],
          ]);
          return;
        }

        $query = mb_strtolower(trim((string)($payload['query'] ?? '')), 'UTF-8');
        $statusFilter = strtolower(trim((string)($payload['status'] ?? 'all')));
        if (!in_array($statusFilter, ['all', 'active', 'revoked', 'logged_out', 'expired'], true)) {
          $statusFilter = 'all';
        }
        $limit = max(1, min(200, (int)($payload['limit'] ?? 50)));
        $nowStr = date('Y-m-d H:i:s');

        $expStmt = $pdo->prepare("UPDATE frame_user_sessions SET status = 'expired' WHERE status = 'active' AND expires_at <= ?");
        $expStmt->execute([$nowStr]);

        $whereParts = [];
        $params = [];
        if ($query !== '') {
          $like = '%' . $query . '%';
          $whereParts[] = "(LOWER(user_id) LIKE ? OR LOWER(COALESCE(username, '')) LIKE ? OR LOWER(COALESCE(user_email, '')) LIKE ? OR LOWER(COALESCE(ip_address, '')) LIKE ?)";
          $params[] = $like;
          $params[] = $like;
          $params[] = $like;
          $params[] = $like;
        }
        $whereSql = !empty($whereParts) ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

        $havingSql = '';
        if ($statusFilter === 'active') {
          $havingSql = "HAVING SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) > 0";
        } elseif ($statusFilter === 'revoked') {
          $havingSql = "HAVING SUM(CASE WHEN status = 'revoked' THEN 1 ELSE 0 END) > 0";
        } elseif ($statusFilter === 'logged_out') {
          $havingSql = "HAVING SUM(CASE WHEN status = 'logged_out' THEN 1 ELSE 0 END) > 0";
        } elseif ($statusFilter === 'expired') {
          $havingSql = "HAVING SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) > 0";
        }

        $sql = "SELECT
          user_id,
          MAX(username) AS username,
          MAX(user_email) AS user_email,
          MAX(user_role) AS user_role,
          MAX(ip_address) AS last_ip,
          COUNT(*) AS total_sessions,
          SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_sessions,
          SUM(CASE WHEN status = 'revoked' THEN 1 ELSE 0 END) AS revoked_sessions,
          MAX(logged_in_at) AS last_login_at,
          MAX(last_activity_at) AS last_activity_at,
          MAX(logged_out_at) AS last_logout_at
        FROM frame_user_sessions
        {$whereSql}
        GROUP BY user_id
        {$havingSql}
        ORDER BY MAX(logged_in_at) DESC
        LIMIT {$limit}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $users = [];
        foreach ($rows as $r) {
          $users[] = [
            'user_id'          => (string)($r['user_id'] ?? ''),
            'username'         => $r['username'] !== null ? (string)$r['username'] : null,
            'user_email'       => $r['user_email'] !== null ? (string)$r['user_email'] : null,
            'user_role'        => $r['user_role'] !== null ? (string)$r['user_role'] : null,
            'last_ip'          => $r['last_ip'] !== null ? (string)$r['last_ip'] : null,
            'total_sessions'   => (int)($r['total_sessions'] ?? 0),
            'active_sessions'  => (int)($r['active_sessions'] ?? 0),
            'revoked_sessions' => (int)($r['revoked_sessions'] ?? 0),
            'last_login_at'    => $r['last_login_at'] !== null ? (string)$r['last_login_at'] : null,
            'last_activity_at' => $r['last_activity_at'] !== null ? (string)$r['last_activity_at'] : null,
            'last_logout_at'   => $r['last_logout_at'] !== null ? (string)$r['last_logout_at'] : null,
          ];
        }

        echo json_encode([
          'success'      => true,
          'table_exists' => true,
          'driver'       => $driver,
          'database'     => $connRes['database'],
          'server_time'  => date('c'),
          'users'        => $users,
        ]);
        return;

      case 'sessions_user':
        $userId = trim((string)($payload['user_id'] ?? ''));
        if ($userId === '') {
          http_response_code(400);
          echo json_encode(['error' => 'ID de usuario requerido.']);
          return;
        }
        $connRes = $openAppPdo();
        if ($connRes['status'] !== 200) {
          http_response_code($connRes['status']);
          echo json_encode(['error' => $connRes['error']]);
          return;
        }
        /** @var PDO $pdo */
        $pdo = $connRes['pdo'];
        $driver = (string)$connRes['driver'];
        if (!$sessionsTableExists($pdo, $driver)) {
          echo json_encode(['success' => true, 'table_exists' => false, 'driver' => $driver, 'user' => null, 'sessions' => []]);
          return;
        }

        $limit = max(1, min(300, (int)($payload['limit'] ?? 100)));
        $nowStr = date('Y-m-d H:i:s');
        $expStmt = $pdo->prepare("UPDATE frame_user_sessions SET status = 'expired' WHERE user_id = ? AND status = 'active' AND expires_at <= ?");
        $expStmt->execute([$userId, $nowStr]);

        $stmt = $pdo->prepare(
          "SELECT sid, user_id, username, user_email, user_role, ip_address, user_agent,
                  status, logged_in_at, last_activity_at, expires_at, logged_out_at, revoked_at, revoked_reason
           FROM frame_user_sessions
           WHERE user_id = ?
           ORDER BY logged_in_at DESC
           LIMIT {$limit}"
        );
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $sessions = [];
        $activeCount = 0;
        $username = null;
        $userEmail = null;
        $userRole = null;
        $lastLoginAt = null;
        $lastLogoutAt = null;

        foreach ($rows as $r) {
          $st = (string)($r['status'] ?? '');
          $isAct = ($st === 'active');
          if ($isAct) $activeCount++;
          if ($username === null && !empty($r['username'])) $username = (string)$r['username'];
          if ($userEmail === null && !empty($r['user_email'])) $userEmail = (string)$r['user_email'];
          if ($userRole === null && !empty($r['user_role'])) $userRole = (string)$r['user_role'];
          if ($lastLoginAt === null && !empty($r['logged_in_at'])) $lastLoginAt = (string)$r['logged_in_at'];
          if (!empty($r['logged_out_at']) && ($lastLogoutAt === null || (string)$r['logged_out_at'] > $lastLogoutAt)) {
            $lastLogoutAt = (string)$r['logged_out_at'];
          }
          $sidVal = (string)($r['sid'] ?? '');
          $sessions[] = [
            'sid'                 => $sidVal,
            'sid_preview'         => $sidVal !== '' ? substr($sidVal, 0, 12) . '…' : '',
            'user_id'             => (string)($r['user_id'] ?? ''),
            'username'            => $r['username'] !== null ? (string)$r['username'] : null,
            'user_email'          => $r['user_email'] !== null ? (string)$r['user_email'] : null,
            'user_role'           => $r['user_role'] !== null ? (string)$r['user_role'] : null,
            'ip_address'          => $r['ip_address'] !== null ? (string)$r['ip_address'] : null,
            'user_agent'          => $r['user_agent'] !== null ? (string)$r['user_agent'] : null,
            'status'              => $st,
            'is_currently_active' => $isAct,
            'logged_in_at'        => (string)($r['logged_in_at'] ?? ''),
            'last_activity_at'    => (string)($r['last_activity_at'] ?? ''),
            'expires_at'          => (string)($r['expires_at'] ?? ''),
            'logged_out_at'       => $r['logged_out_at'] !== null ? (string)$r['logged_out_at'] : null,
            'revoked_at'          => $r['revoked_at'] !== null ? (string)$r['revoked_at'] : null,
            'revoked_reason'      => $r['revoked_reason'] !== null ? (string)$r['revoked_reason'] : null,
          ];
        }

        echo json_encode([
          'success'      => true,
          'table_exists' => true,
          'driver'       => $driver,
          'database'     => $connRes['database'],
          'user'         => [
            'user_id'        => $userId,
            'username'       => $username,
            'user_email'     => $userEmail,
            'user_role'      => $userRole,
            'active_count'   => $activeCount,
            'total_count'    => count($sessions),
            'last_login_at'  => $lastLoginAt,
            'last_logout_at' => $lastLogoutAt,
          ],
          'sessions'     => $sessions,
        ]);
        return;

      case 'sessions_revoke':
        $mode = strtolower(trim((string)($payload['mode'] ?? 'single')));
        $sid = trim((string)($payload['sid'] ?? ''));
        $userId = trim((string)($payload['user_id'] ?? ''));
        $reason = trim((string)($payload['reason'] ?? 'Deslogueo forzado desde Frame Studio'));
        if ($reason === '') {
          $reason = 'Deslogueo forzado desde Frame Studio';
        }
        $reason = mb_substr($reason, 0, 255, 'UTF-8');

        if ($mode === 'all') {
          if ($userId === '') {
            http_response_code(400);
            echo json_encode(['error' => 'ID de usuario requerido para revocación global.']);
            return;
          }
        } else {
          $isValidSid = preg_match('/^[a-f0-9]{32,64}$/', $sid) === 1;
          if (!$isValidSid) {
            http_response_code(400);
            echo json_encode(['error' => 'Identificador de token/sesión (sid) inválido.']);
            return;
          }
        }

        $connRes = $openAppPdo();
        if ($connRes['status'] !== 200) {
          http_response_code($connRes['status']);
          echo json_encode(['error' => $connRes['error']]);
          return;
        }
        /** @var PDO $pdo */
        $pdo = $connRes['pdo'];
        $driver = (string)$connRes['driver'];
        if (!$sessionsTableExists($pdo, $driver)) {
          http_response_code(404);
          echo json_encode(['error' => 'Tabla frame_user_sessions no encontrada en producción.']);
          return;
        }

        $nowStr = date('Y-m-d H:i:s');
        $phpSessIds = [];
        if ($mode === 'all') {
          $sel = $pdo->prepare("SELECT php_session_id FROM frame_user_sessions WHERE user_id = ? AND status = 'active'");
          $sel->execute([$userId]);
          foreach ($sel->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            if (!empty($r['php_session_id'])) {
              $phpSessIds[] = (string)$r['php_session_id'];
            }
          }
          $upd = $pdo->prepare(
            "UPDATE frame_user_sessions
             SET status = 'revoked', revoked_at = ?, logged_out_at = COALESCE(logged_out_at, ?), revoked_reason = ?
             WHERE user_id = ? AND status = 'active'"
          );
          $upd->execute([$nowStr, $nowStr, $reason, $userId]);
          $affected = $upd->rowCount();
        } else {
          $sel = $pdo->prepare("SELECT user_id, php_session_id FROM frame_user_sessions WHERE sid = ? LIMIT 1");
          $sel->execute([$sid]);
          $row = $sel->fetch(PDO::FETCH_ASSOC);
          if (!is_array($row)) {
            http_response_code(404);
            echo json_encode(['error' => 'Sesión no encontrada.']);
            return;
          }
          $userId = (string)($row['user_id'] ?? $userId);
          if (!empty($row['php_session_id'])) {
            $phpSessIds[] = (string)$row['php_session_id'];
          }
          $upd = $pdo->prepare(
            "UPDATE frame_user_sessions
             SET status = 'revoked', revoked_at = ?, logged_out_at = COALESCE(logged_out_at, ?), revoked_reason = ?
             WHERE sid = ? AND status = 'active'"
          );
          $upd->execute([$nowStr, $nowStr, $reason, $sid]);
          $affected = $upd->rowCount();
        }

        $removedFiles = $removePhpSessionFilesDeploy($phpSessIds);
        $auditSessionAction([
          'action'                => 'revoke',
          'mode'                  => $mode,
          'user_id'               => $userId,
          'sid_prefix'            => $sid !== '' ? substr($sid, 0, 12) : null,
          'reason'                => $reason,
          'affected'              => $affected,
          'session_files_removed' => $removedFiles,
        ]);

        echo json_encode([
          'success'               => true,
          'mode'                  => $mode,
          'affected'              => $affected,
          'session_files_removed' => $removedFiles,
        ]);
        return;

      case 'sessions_delete':
        $sid = trim((string)($payload['sid'] ?? ''));
        $isValidSid = preg_match('/^[a-f0-9]{32,64}$/', $sid) === 1;
        if (!$isValidSid) {
          http_response_code(400);
          echo json_encode(['error' => 'Identificador de token/sesión (sid) inválido.']);
          return;
        }
        $connRes = $openAppPdo();
        if ($connRes['status'] !== 200) {
          http_response_code($connRes['status']);
          echo json_encode(['error' => $connRes['error']]);
          return;
        }
        /** @var PDO $pdo */
        $pdo = $connRes['pdo'];
        $driver = (string)$connRes['driver'];
        if (!$sessionsTableExists($pdo, $driver)) {
          http_response_code(404);
          echo json_encode(['error' => 'Tabla frame_user_sessions no encontrada en producción.']);
          return;
        }

        $sel = $pdo->prepare("SELECT user_id, php_session_id FROM frame_user_sessions WHERE sid = ? LIMIT 1");
        $sel->execute([$sid]);
        $row = $sel->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
          http_response_code(404);
          echo json_encode(['error' => 'Token/sesión no encontrado.']);
          return;
        }

        $del = $pdo->prepare("DELETE FROM frame_user_sessions WHERE sid = ?");
        $del->execute([$sid]);
        $affected = $del->rowCount();
        $removedFiles = $removePhpSessionFilesDeploy([(string)($row['php_session_id'] ?? '')]);

        $auditSessionAction([
          'action'                => 'delete',
          'user_id'               => (string)($row['user_id'] ?? ''),
          'sid_prefix'            => substr($sid, 0, 12),
          'affected'              => $affected,
          'session_files_removed' => $removedFiles,
        ]);

        echo json_encode([
          'success'               => true,
          'affected'              => $affected,
          'session_files_removed' => $removedFiles,
        ]);
        return;

      case 'config_pull':
        $remoteValues = [];
        $activeSource = $configSourceMode;
        if (is_array($compiledCfgLoaded)) {
          if (is_array($compiledCfgLoaded['env'] ?? null)) {
            $remoteValues = array_merge($remoteValues, $compiledCfgLoaded['env']);
          }
          if (is_array($compiledCfgLoaded['constants'] ?? null)) {
            $remoteValues = array_merge($remoteValues, $compiledCfgLoaded['constants']);
          }
        }
        if (is_array($vaultSecretsLoaded)) {
          $remoteValues = array_merge($remoteValues, $vaultSecretsLoaded);
        }
        if (empty($remoteValues) && is_file($envFile)) {
          $activeSource = 'env';
          $rawEnvLines = @file($envFile, FILE_IGNORE_NEW_LINES) ?: [];
          foreach ($rawEnvLines as $rawLine) {
            $trimmedLine = trim((string)$rawLine);
            if ($trimmedLine === '' || str_starts_with($trimmedLine, '#')) {
              continue;
            }
            $eqPos = strpos($trimmedLine, '=');
            if ($eqPos === false) {
              continue;
            }
            $kEnv = trim(substr($trimmedLine, 0, $eqPos));
            if ($kEnv === '' || !preg_match('/^[A-Z0-9_]+$/i', $kEnv)) {
              continue;
            }
            $vEnv = trim(substr($trimmedLine, $eqPos + 1));
            if (strlen($vEnv) >= 2) {
              $q1 = $vEnv[0];
              $q2 = $vEnv[strlen($vEnv) - 1];
              if (($q1 === '"' && $q2 === '"') || ($q1 === "'" && $q2 === "'")) {
                $vEnv = substr($vEnv, 1, -1);
                if ($q1 === '"') {
                  $vEnv = str_replace(['\\"', '\\\\'], ['"', '\\'], $vEnv);
                }
              }
            }
            $remoteValues[$kEnv] = $vEnv;
          }
        }

        echo json_encode([
          'success'         => true,
          'source'          => $activeSource,
          'generated_at'    => is_array($compiledCfgLoaded) ? ($compiledCfgLoaded['generated_at'] ?? null) : null,
          'cipher'          => $vaultCipherLoaded !== '' ? $vaultCipherLoaded : null,
          'key_fingerprint' => $vaultKeyFingerprint,
          'compiled_exists' => is_file($compiledCfgFile),
          'vault_exists'    => is_file($vaultFile),
          'compiled_sha256' => is_file($compiledCfgFile) ? (string)@hash_file('sha256', $compiledCfgFile) : '',
          'vault_sha256'    => is_file($vaultFile) ? (string)@hash_file('sha256', $vaultFile) : '',
          'values'          => $remoteValues,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return;

      case 'receiver_update':
        $contentB64 = (string)($payload['content_b64'] ?? '');
        $expectedSha = strtolower(trim((string)($payload['content_sha256'] ?? '')));
        $isValidSha = preg_match('/^[a-f0-9]{64}$/', $expectedSha) === 1;
        if ($contentB64 === '' || !$isValidSha) {
          http_response_code(400);
          echo json_encode(['error' => 'Parámetros de actualización de receptor inválidos (content_b64 / content_sha256).']);
          return;
        }

        $decoded = base64_decode($contentB64, true);
        if (!is_string($decoded)) {
          http_response_code(422);
          echo json_encode(['error' => 'Contenido Base64 inválido para deploy.php.']);
          return;
        }

        $decodedLen = strlen($decoded);
        if ($decodedLen < 1024 || $decodedLen > 1048576) {
          http_response_code(422);
          echo json_encode(['error' => 'Tamaño fuera de rango permitido para deploy.php.']);
          return;
        }

        $actualSha = strtolower(hash('sha256', $decoded));
        if (!hash_equals($expectedSha, $actualSha)) {
          http_response_code(422);
          echo json_encode(['error' => 'Integridad SHA-256 de deploy.php no coincide.']);
          return;
        }

        $placeholderToken = '###' . 'DEPLOY_TOKEN' . '###';
        if (
          !str_starts_with(ltrim($decoded), '<?php') ||
          !str_contains($decoded, 'RECEPTOR DE DESPLIEGUE Y ADMINISTRACIÓN REMOTA') ||
          str_contains($decoded, $placeholderToken)
        ) {
          http_response_code(422);
          echo json_encode(['error' => 'El archivo enviado no es un receptor deploy.php válido con token configurado.']);
          return;
        }

        if (function_exists('token_get_all')) {
          try {
            token_get_all($decoded, TOKEN_PARSE);
          } catch (ParseError $pe) {
            http_response_code(422);
            echo json_encode(['error' => 'Error de sintaxis PHP en el receptor enviado: ' . $pe->getMessage()]);
            return;
          }
        }

        $targetSelf = __FILE__;
        $tmpSelf = $targetSelf . '.tmp.' . bin2hex(random_bytes(6));
        $fpSelf = @fopen($tmpSelf, 'wb');
        if ($fpSelf === false) {
          http_response_code(500);
          echo json_encode(['error' => 'No se pudo crear archivo temporal para actualizar deploy.php.']);
          return;
        }
        $writtenSelf = @fwrite($fpSelf, $decoded);
        $flushedSelf = @fflush($fpSelf);
        @fclose($fpSelf);

        if ($writtenSelf !== $decodedLen || $flushedSelf === false) {
          @unlink($tmpSelf);
          http_response_code(500);
          echo json_encode(['error' => 'Escritura incompleta al actualizar deploy.php.']);
          return;
        }

        @chmod($tmpSelf, 0644);
        if (!@rename($tmpSelf, $targetSelf)) {
          if (!@copy($tmpSelf, $targetSelf)) {
            @unlink($tmpSelf);
            http_response_code(500);
            echo json_encode(['error' => 'No se pudo reemplazar deploy.php en el servidor.']);
            return;
          }
          @unlink($tmpSelf);
        }

        $opInv = function_exists('opcache_invalidate') ? (bool)@opcache_invalidate($targetSelf, true) : false;

        $secDir = __DIR__ . '/Logs/security';
        if (!is_dir($secDir)) {
          @mkdir($secDir, 0755, true);
        }
        if (is_dir($secDir)) {
          $updLog = $secDir . '/receiver_updates_' . date('d-m-Y') . '.json';
          $updEntry = json_encode([
            'timestamp'           => date('c'),
            'action'              => 'receiver_update',
            'bytes'               => $decodedLen,
            'sha256'              => $actualSha,
            'opcache_invalidated' => $opInv,
            'actor_ip'            => (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
          ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
          @file_put_contents($updLog, $updEntry, FILE_APPEND | LOCK_EX);
        }

        echo json_encode([
          'success'             => true,
          'bytes'               => $decodedLen,
          'sha256'              => $actualSha,
          'opcache_invalidated' => $opInv,
          'message'             => 'Receptor deploy.php actualizado atómicamente en producción.',
        ]);
        return;

      case 'security_state':
        $safetyDir = __DIR__ . '/App/Safety';
        $blockedFile = $safetyDir . '/blocked_ips.json';
        $intrusionsJsonFile = $safetyDir . '/intrusions.json';
        $routesFile = $safetyDir . '/routes_security.json';
        $policyFile = $safetyDir . '/security_policy.json';
        $errorViewsDir = __DIR__ . '/App/errorViews';

        $readJsonSafe = static function (string $path, array $fallback): array {
          if (!is_file($path)) {
            return $fallback;
          }
          $fp = @fopen($path, 'r');
          if ($fp === false) {
            return $fallback;
          }
          try {
            @flock($fp, LOCK_SH);
            $raw = stream_get_contents($fp);
            $dec = (is_string($raw) && trim($raw) !== '') ? json_decode($raw, true) : null;
            return is_array($dec) ? $dec : $fallback;
          } finally {
            @flock($fp, LOCK_UN);
            @fclose($fp);
          }
        };

        $blockedData = $readJsonSafe($blockedFile, ['blocked' => [], 'attempts' => []]);
        $nowTs = time();
        $activeBlocked = [];
        foreach (($blockedData['blocked'] ?? []) as $bIp => $bInfo) {
          if (!is_array($bInfo)) {
            continue;
          }
          $exp = (int)($bInfo['expires_timestamp'] ?? 0);
          if ($exp === 0 || $nowTs <= $exp) {
            $activeBlocked[$bIp] = $bInfo;
          }
        }

        $intrusions = $readJsonSafe($intrusionsJsonFile, []);
        if (count($intrusions) > 100) {
          $intrusions = array_slice($intrusions, -100);
        }

        $routesSec = $readJsonSafe($routesFile, ['generated_at' => null, 'total_routes' => 0, 'static_routes' => [], 'dynamic_routes' => [], 'summary_by_method' => []]);
        $policyData = $readJsonSafe($policyFile, []);

        $errorViews = [];
        if (is_dir($errorViewsDir)) {
          foreach (scandir($errorViewsDir) ?: [] as $evFile) {
            if (is_string($evFile) && str_ends_with(strtolower($evFile), '.php')) {
              $errorViews[] = substr($evFile, 0, -4);
            }
          }
          sort($errorViews);
        }

        $envFlags = [];
        if (is_array($compiledCfgLoaded['env'] ?? null)) {
          $envFlags = $compiledCfgLoaded['env'];
        }
        $isHttpsSrv = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;

        echo json_encode([
          'success'         => true,
          'blocked_ips'     => $activeBlocked,
          'intrusions'      => array_reverse($intrusions),
          'routes_security' => $routesSec,
          'policy'          => $policyData,
          'error_views'     => $errorViews,
          'environment'     => [
            'env'             => (string)($envFlags['APP_ENV'] ?? 'production'),
            'config_source'   => $configSourceMode,
            'https'           => $isHttpsSrv,
            'csrf_protection' => array_key_exists('CSRF_PROTECTION', $envFlags) ? (bool)$envFlags['CSRF_PROTECTION'] : true,
            'session_safe'    => array_key_exists('SESSION_SAFE_HANDLER', $envFlags) ? (bool)$envFlags['SESSION_SAFE_HANDLER'] : true,
            'disable_phar'    => array_key_exists('DISABLE_PHAR_WRAPPER', $envFlags) ? (bool)$envFlags['DISABLE_PHAR_WRAPPER'] : true,
            'force_domain'    => (string)($envFlags['FORCE_DOMAIN'] ?? ''),
            'allowed_hosts'   => (string)($envFlags['ALLOWED_HOSTS'] ?? ''),
          ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return;

      case 'security_block_ip':
        $ip = trim((string)($payload['ip'] ?? ''));
        $reason = trim(strip_tags((string)($payload['reason'] ?? 'Bloqueo manual desde Frame Studio')));
        $duration = max(0, (int)($payload['duration_seconds'] ?? 86400));
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
          http_response_code(422);
          echo json_encode(['success' => false, 'message' => 'Dirección IP no válida.']);
          return;
        }
        if ($reason === '') {
          $reason = 'Bloqueo manual desde Frame Studio';
        }
        $safetyDir = __DIR__ . '/App/Safety';
        if (!is_dir($safetyDir)) {
          @mkdir($safetyDir, 0755, true);
        }
        $blockedFile = $safetyDir . '/blocked_ips.json';
        $fp = @fopen($blockedFile, 'c+');
        if ($fp === false) {
          http_response_code(500);
          echo json_encode(['success' => false, 'message' => 'No se pudo abrir blocked_ips.json.']);
          return;
        }
        try {
          @flock($fp, LOCK_EX);
          $raw = stream_get_contents($fp);
          $data = (is_string($raw) && trim($raw) !== '') ? json_decode($raw, true) : null;
          if (!is_array($data)) {
            $data = ['blocked' => [], 'attempts' => []];
          }
          if (!is_array($data['blocked'] ?? null)) {
            $data['blocked'] = [];
          }
          $exp = $duration > 0 ? (time() + $duration) : 0;
          $data['blocked'][$ip] = [
            'ip'                => $ip,
            'reason'            => $reason,
            'blocked_at'        => date('Y-m-d H:i:s'),
            'expires_at'        => $exp > 0 ? date('Y-m-d H:i:s', $exp) : 'permanent',
            'expires_timestamp' => $exp,
          ];
          rewind($fp);
          ftruncate($fp, 0);
          fwrite($fp, (string)json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
          fflush($fp);
        } finally {
          @flock($fp, LOCK_UN);
          @fclose($fp);
        }
        echo json_encode(['success' => true, 'message' => "IP {$ip} bloqueada en producción."]);
        return;

      case 'security_unblock_ip':
        $ip = trim((string)($payload['ip'] ?? ''));
        if ($ip === '') {
          http_response_code(422);
          echo json_encode(['success' => false, 'message' => 'IP requerida.']);
          return;
        }
        $blockedFile = __DIR__ . '/App/Safety/blocked_ips.json';
        $removed = false;
        if (is_file($blockedFile)) {
          $fp = @fopen($blockedFile, 'c+');
          if ($fp !== false) {
            try {
              @flock($fp, LOCK_EX);
              $raw = stream_get_contents($fp);
              $data = (is_string($raw) && trim($raw) !== '') ? json_decode($raw, true) : null;
              if (is_array($data) && isset($data['blocked'][$ip])) {
                unset($data['blocked'][$ip]);
                $removed = true;
                rewind($fp);
                ftruncate($fp, 0);
                fwrite($fp, (string)json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                fflush($fp);
              }
            } finally {
              @flock($fp, LOCK_UN);
              @fclose($fp);
            }
          }
        }
        echo json_encode([
          'success' => $removed,
          'message' => $removed ? "IP {$ip} desbloqueada en producción." : "La IP {$ip} no estaba bloqueada.",
        ]);
        return;

      case 'security_clear_intrusions':
        $safetyDir = __DIR__ . '/App/Safety';
        if (!is_dir($safetyDir)) {
          @mkdir($safetyDir, 0755, true);
        }
        @file_put_contents($safetyDir . '/intrusions.json', "[]\n", LOCK_EX);
        @file_put_contents($safetyDir . '/intrusions.log', '', LOCK_EX);
        echo json_encode(['success' => true, 'message' => 'Registro de intrusiones limpiado en producción.']);
        return;

      case 'security_save_policy':
        $policy = is_array($payload['policy'] ?? null) ? $payload['policy'] : null;
        if ($policy === null) {
          http_response_code(422);
          echo json_encode(['success' => false, 'message' => 'Política de seguridad inválida.']);
          return;
        }
        $safetyDir = __DIR__ . '/App/Safety';
        if (!is_dir($safetyDir)) {
          @mkdir($safetyDir, 0755, true);
        }
        $policyFile = $safetyDir . '/security_policy.json';
        $fp = @fopen($policyFile, 'c+');
        if ($fp === false) {
          http_response_code(500);
          echo json_encode(['success' => false, 'message' => 'No se pudo escribir security_policy.json.']);
          return;
        }
        try {
          @flock($fp, LOCK_EX);
          rewind($fp);
          ftruncate($fp, 0);
          fwrite($fp, (string)json_encode($policy, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
          fflush($fp);
        } finally {
          @flock($fp, LOCK_UN);
          @fclose($fp);
        }
        if (function_exists('opcache_invalidate')) {
          @opcache_invalidate($policyFile, true);
        }
        echo json_encode(['success' => true, 'message' => 'Política de seguridad guardada en producción.']);
        return;

      case 'seo_state':
        $seoFile = __DIR__ . '/App/Config/seo.json';
        $seoData = null;
        if (is_file($seoFile)) {
          $rawSeo = @file_get_contents($seoFile);
          $decSeo = (is_string($rawSeo) && trim($rawSeo) !== '') ? json_decode($rawSeo, true) : null;
          if (is_array($decSeo)) {
            $seoData = $decSeo;
          }
        }
        $remoteEnv = [];
        if (is_array($compiledCfgLoaded)) {
          if (is_array($compiledCfgLoaded['env'] ?? null)) {
            $remoteEnv = array_merge($remoteEnv, $compiledCfgLoaded['env']);
          }
          if (is_array($compiledCfgLoaded['constants'] ?? null)) {
            $remoteEnv = array_merge($remoteEnv, $compiledCfgLoaded['constants']);
          }
        }
        $routesFile = __DIR__ . '/App/Safety/routes_security.json';
        $routesList = [];
        if (is_file($routesFile)) {
          $rDec = json_decode((string)@file_get_contents($routesFile), true);
          if (is_array($rDec['static_routes'] ?? null)) {
            foreach ($rDec['static_routes'] as $sr) {
              if (strtoupper((string)($sr['method'] ?? 'GET')) === 'GET' && !empty($sr['uri'])) {
                $routesList[] = [
                  'method' => 'GET',
                  'uri'    => (string)$sr['uri'],
                  'action' => (string)($sr['action'] ?? ''),
                ];
              }
            }
          }
        }
        echo json_encode([
          'success'    => true,
          'seo_exists' => $seoData !== null,
          'seo'        => $seoData ?? [],
          'env'        => [
            'APP_NAME'        => (string)($remoteEnv['APP_NAME'] ?? ''),
            'APP_DESCRIPTION' => (string)($remoteEnv['APP_DESCRIPTION'] ?? ''),
            'FORCE_DOMAIN'    => (string)($remoteEnv['FORCE_DOMAIN'] ?? ''),
            'OG_LOCALE'       => (string)($remoteEnv['OG_LOCALE'] ?? ''),
            'NO_INDEX_HOSTS'  => (string)($remoteEnv['NO_INDEX_HOSTS'] ?? ''),
            'NO_INDEX'        => $remoteEnv['NO_INDEX'] ?? [],
            'SEO_PERSON_NAME' => (string)($remoteEnv['SEO_PERSON_NAME'] ?? ''),
            'SEO_PERSON_URL'  => (string)($remoteEnv['SEO_PERSON_URL'] ?? ''),
            'SEO_PERSON_JOB'  => (string)($remoteEnv['SEO_PERSON_JOB'] ?? ''),
            'SEO_PERSON_KNOWS'=> (string)($remoteEnv['SEO_PERSON_KNOWS'] ?? ''),
          ],
          'routes'     => $routesList,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return;

      case 'seo_save':
        $seoCfg = is_array($payload['config'] ?? null) ? $payload['config'] : null;
        if ($seoCfg === null) {
          http_response_code(422);
          echo json_encode(['success' => false, 'message' => 'Configuración SEO inválida.']);
          return;
        }
        $cfgDir = __DIR__ . '/App/Config';
        if (!is_dir($cfgDir)) {
          @mkdir($cfgDir, 0755, true);
        }
        $seoFile = $cfgDir . '/seo.json';
        $fp = @fopen($seoFile, 'c+');
        if ($fp === false) {
          http_response_code(500);
          echo json_encode(['success' => false, 'message' => 'No se pudo escribir App/Config/seo.json.']);
          return;
        }
        try {
          @flock($fp, LOCK_EX);
          rewind($fp);
          ftruncate($fp, 0);
          fwrite($fp, (string)json_encode($seoCfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
          fflush($fp);
        } finally {
          @flock($fp, LOCK_UN);
          @fclose($fp);
        }
        if (function_exists('opcache_invalidate')) {
          @opcache_invalidate($seoFile, true);
        }
        $viewsCache = __DIR__ . '/Cache/Views';
        if (is_dir($viewsCache)) {
          foreach (glob($viewsCache . '/*') ?: [] as $cacheItem) {
            if (is_dir($cacheItem)) {
              $removeDirRecursive($cacheItem);
            } else {
              @unlink($cacheItem);
            }
          }
        }
        echo json_encode(['success' => true, 'message' => 'Configuración SEO guardada en producción.']);
        return;

      default:
        http_response_code(400);
        echo json_encode(['error' => "Acción remota no reconocida: {$remoteAction}"]);
        return;
    }
  };

  $handleRemoteAction();
  exit;
}

// 7. Validar archivo ZIP recibido
if (empty($_FILES['package']['tmp_name']) || !is_uploaded_file($_FILES['package']['tmp_name'])) {
  http_response_code(400);
  echo json_encode(['error' => 'No se recibió ningún paquete ZIP para desplegar.']);
  exit;
}

$zipPath = $_FILES['package']['tmp_name'];

// 8. Validar firma HMAC-SHA256 obligatoria (DEPLOY_TOKEN|SEED) + anti-replay para ZIP deploy
if ($expectedSeed === '' || strlen($expectedSeed) < 16) {
  @unlink($zipPath);
  http_response_code(403);
  echo json_encode(['error' => 'Receptor de despliegue sin SEED configurada en producción (.env o Vault).']);
  exit;
}

$hdrTs    = trim((string)($_SERVER['HTTP_X_DEPLOY_TIMESTAMP'] ?? ''));
$hdrSha   = strtolower(trim((string)($_SERVER['HTTP_X_DEPLOY_SHA256'] ?? '')));
$hdrSig   = strtolower(trim((string)($_SERVER['HTTP_X_DEPLOY_SIGNATURE'] ?? '')));
$hdrNonce = strtolower(trim((string)($_SERVER['HTTP_X_DEPLOY_NONCE'] ?? '')));

if ($hdrTs === '' || $hdrSha === '' || $hdrSig === '') {
  $recordFailedAttempt();
  @unlink($zipPath);
  http_response_code(403);
  echo json_encode(['error' => 'Cabeceras criptográficas HMAC obligatorias ausentes en despliegue ZIP.']);
  exit;
}

if (!ctype_digit($hdrTs) || abs(time() - (int)$hdrTs) > 300) {
  $recordFailedAttempt();
  @unlink($zipPath);
  http_response_code(403);
  echo json_encode(['error' => 'Firma de despliegue expirada o timestamp inválido.']);
  exit;
}

if ($hdrNonce !== '') {
  $validZipNonce = preg_match('/^[a-f0-9]{16,64}$/', $hdrNonce) === 1;
  if (!$validZipNonce) {
    $recordFailedAttempt();
    @unlink($zipPath);
    http_response_code(403);
    echo json_encode(['error' => 'Nonce de despliegue inválido.']);
    exit;
  }
}

$actualSha = strtolower((string)@hash_file('sha256', $zipPath));
if ($actualSha === '' || !hash_equals($hdrSha, $actualSha)) {
  $recordFailedAttempt();
  @unlink($zipPath);
  http_response_code(403);
  echo json_encode(['error' => 'Integridad del paquete ZIP comprometida (SHA-256 no coincide).']);
  exit;
}

$zipSigningInput = $hdrNonce !== ''
  ? $hdrTs . '|' . $hdrNonce . '|' . $actualSha
  : $hdrTs . '|' . $actualSha;
$expectedSig = hash_hmac('sha256', $zipSigningInput, $expectedToken . '|' . $expectedSeed);
if (!hash_equals($expectedSig, $hdrSig)) {
  $recordFailedAttempt();
  @unlink($zipPath);
  http_response_code(403);
  echo json_encode(['error' => 'Firma HMAC de despliegue inválida.']);
  exit;
}

$zipReplayKey = hash('sha256', $hdrNonce !== '' ? ('nz:' . $hdrNonce) : ('sz:' . $hdrTs . ':' . $hdrSig));
if (!$consumeReplayKey($zipReplayKey)) {
  $recordFailedAttempt();
  @unlink($zipPath);
  header('Connection: close');
  http_response_code(403);
  echo json_encode(['error' => 'Paquete de despliegue duplicado o replay attack detectado.']);
  exit;
}

$startTime = microtime(true);
$zip = new ZipArchive();

if ($zip->open($zipPath) !== true) {
  http_response_code(422);
  echo json_encode(['error' => 'El archivo recibido no es un ZIP válido o está dañado.']);
  exit;
}

// 9. PROTECCIÓN CRÍTICA ANTI-ZIPSLIP, ANTI-ZIPBOMB, ANTI-SYMLINKS Y DATOS PROTEGIDOS
$maxEntries = 15000;
$maxTotalUncompressed = 256 * 1024 * 1024; // 256 MB
$maxSingleFileBytes = 32 * 1024 * 1024;    // 32 MB

if ($zip->numFiles > $maxEntries) {
  $zip->close();
  @unlink($zipPath);
  http_response_code(413);
  echo json_encode(['error' => 'Paquete ZIP excede el máximo de entradas permitidas.']);
  exit;
}

$allowedFiles = [];
$totalUncompressed = 0;

$allowRotateKey = (($_SERVER['HTTP_X_DEPLOY_ROTATE_KEY'] ?? '') === '1');

for ($i = 0; $i < $zip->numFiles; $i++) {
  $stat = $zip->statIndex($i);
  $name = (string)($stat['name'] ?? '');
  $size = (int)($stat['size'] ?? 0);

  // Rechazar por completo rutas maliciosas (traversal, backslashes, unidades Windows, rutas absolutas o byte nulo)
  if (
    $name === '' ||
    str_contains($name, "\0") ||
    str_contains($name, '\\') ||
    str_starts_with($name, '/') ||
    preg_match('/^[a-zA-Z]:/', $name) ||
    preg_match('#(^|/)\.\.?(/|$)#', $name)
  ) {
    $zip->close();
    @unlink($zipPath);
    http_response_code(422);
    echo json_encode(['error' => 'Paquete ZIP rechazado: entrada con path traversal o ruta ilegal detectada.']);
    exit;
  }

  // Bloquear enlaces simbólicos Unix dentro del ZIP
  $opsys = 0;
  $attr = 0;
  if ($zip->getExternalAttributesIndex($i, $opsys, $attr)) {
    if ($opsys === ZipArchive::OPSYS_UNIX && ((($attr >> 16) & 0170000) === 0120000)) {
      $zip->close();
      @unlink($zipPath);
      http_response_code(422);
      echo json_encode(['error' => 'Paquete ZIP rechazado: los enlaces simbólicos no están permitidos.']);
      exit;
    }
  }

  if ($size < 0 || $size > $maxSingleFileBytes) {
    $sizeMb = round($size / (1024 * 1024), 2);
    $zip->close();
    @unlink($zipPath);
    http_response_code(413);
    echo json_encode(['error' => "Paquete ZIP rechazado: archivo individual excede tamaño máximo permitido (32 MB): {$name} ({$sizeMb} MB)."]);
    exit;
  }

  $totalUncompressed += $size;
  if ($totalUncompressed > $maxTotalUncompressed) {
    $zip->close();
    @unlink($zipPath);
    http_response_code(413);
    echo json_encode(['error' => 'Paquete ZIP rechazado: tamaño descomprimido excede el límite seguro.']);
    exit;
  }

  // NUNCA sobrescribir datos de usuario, secretos, logs, Studio, ScriptComposer, Docs ni el propio deploy.php
  $isVaultKeyEntry = ($name === 'App/Safety/vault.key.php');
  if ($isVaultKeyEntry && $allowRotateKey) {
    $allowedFiles[] = $name;
    continue;
  }
  if (preg_match('#^(backups/|dist/|Database/|Uploads/|App/Public/Uploads/|App/DatabaseComponent/.*\.mmdb$|App/Safety/|App/Config/\.studio\..*\.local\.json$|Logs/|Cache/|Docs/|tests/|Base/Studio/|Base/ScriptComposer/|vendor/eber/framework/(Docs|tests|Base/Studio|Base/ScriptComposer)/|\.git/|\.env(\.|$)|deploy\.php$|Base/Views/themeStudio\.php$|Base/Control/ThemeStudioControl\.php$|vendor/eber/framework/Base/Views/themeStudio\.php$|vendor/eber/framework/Base/Control/ThemeStudioControl\.php$)#i', $name)) {
    continue;
  }

  $allowedFiles[] = $name;
}

if (!empty($allowedFiles)) {
  $zip->extractTo(__DIR__, $allowedFiles);
}
$zip->close();
@unlink($zipPath);

// Invalidar OPcache de archivos PHP actualizados (compiled.config.php, configuraciones, controladores)
if (function_exists('opcache_invalidate')) {
  foreach ($allowedFiles as $extractedRel) {
    if (str_ends_with(strtolower($extractedRel), '.php')) {
      @opcache_invalidate(__DIR__ . '/' . $extractedRel, true);
    }
  }
}

// Limpiar directorios y archivos residuales de Frame Studio / Docs / ScriptComposer en producción
$removeRecursive = static function (string $targetPath) use (&$removeRecursive): void {
  if (is_file($targetPath) || is_link($targetPath)) {
    @unlink($targetPath);
    return;
  }
  if (!is_dir($targetPath)) {
    return;
  }
  foreach (scandir($targetPath) ?: [] as $item) {
    if ($item === '.' || $item === '..') {
      continue;
    }
    $removeRecursive($targetPath . '/' . $item);
  }
  @rmdir($targetPath);
};

foreach ([
  'Base/Studio',
  'Base/ScriptComposer',
  'Base/Views/themeStudio.php',
  'Base/Control/ThemeStudioControl.php',
  'vendor/eber/framework/Base/Studio',
  'vendor/eber/framework/Base/ScriptComposer',
  'vendor/eber/framework/Base/Views/themeStudio.php',
  'vendor/eber/framework/Base/Control/ThemeStudioControl.php',
] as $studioRelPath) {
  $removeRecursive(__DIR__ . '/' . $studioRelPath);
}

// Limpiar contador de intentos fallidos tras despliegue exitoso
$clearRateLimit();

// 10. Limpiar caché de vistas si existe
$viewCache = __DIR__ . '/Cache/Views';
if (is_dir($viewCache)) {
  $cachedFiles = glob($viewCache . '/*') ?: [];
  foreach ($cachedFiles as $cf) {
    if (is_file($cf)) @unlink($cf);
  }
}

// 11. Respuesta de éxito
$duration = round(microtime(true) - $startTime, 2);
echo json_encode([
  'success'         => true,
  'message'         => "Despliegue completado con éxito en {$duration}s",
  'extracted_files' => count($allowedFiles),
  'duration'        => "{$duration}s"
]);
PHP;
    return str_replace('###DEPLOY_TOKEN###', str_replace("'", "\\'", $token), $template);
  }
}

// Iniciar ejecución si se llama directamente desde CLI
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['argv'][0] ?? '')) {
  $deployer = new DeployPackage();
  $deployer->run($_SERVER['argv'] ?? []);
}
