<?php

/**
 * Eber Framework - CLI Runner Central (Frame CLI)
 *
 * Despacha todos los comandos de la CLI del framework hacia sus respectivos
 * scripts en Base/ScriptComposer o manejadores integrados de desarrollo/BD.
 *
 * Uso:
 *   frame <comando> [argumentos] [opciones]
 */

if (php_sapi_name() !== 'cli') {
  die("Este script solo puede ejecutarse desde la interfaz de comandos (CLI).\n");
}

class FrameCli
{
  private string $frameworkPath;
  private string $workingPath;

  /**
   * Definición de comandos disponibles, scripts/handlers correspondientes,
   * argumentos predeterminados, descripción y categorías.
   */
  private array $commands = [
    // --- Proyecto y Estructura ---
    'new' => [
      'script'   => 'NewProject.php',
      'desc'     => 'Crea un nuevo proyecto basado en el framework',
      'category' => 'Proyecto y Estructura',
      'usage'    => 'frame new <nombre> [directorio]',
      'aliases'  => ['new-project'],
    ],
    'init' => [
      'script'   => 'InitAppStructure.php',
      'desc'     => 'Inicializa o actualiza la estructura de directorios y recursos de /App',
      'category' => 'Proyecto y Estructura',
      'usage'    => 'frame init',
      'aliases'  => ['init-app'],
    ],
    'link' => [
      'script'   => 'LinkProject.php',
      'desc'     => 'Vincula o actualiza la ruta del framework en el composer.json del proyecto',
      'category' => 'Proyecto y Estructura',
      'usage'    => 'frame link',
      'aliases'  => ['relink'],
    ],

    // --- Desarrollo y Pruebas ---
    'serve' => [
      'handler'  => 'handleServe',
      'desc'     => 'Inicia el servidor local de desarrollo PHP (php -S)',
      'category' => 'Desarrollo y Pruebas',
      'usage'    => 'frame serve [--port=8000] [--host=127.0.0.1]',
      'aliases'  => ['server'],
    ],
    'routes:list' => [
      'handler'  => 'handleRoutesList',
      'desc'     => 'Lista en tabla las rutas registradas en App/Route/ (método, URI, acción, middlewares, nombre)',
      'category' => 'Desarrollo y Pruebas',
      'usage'    => 'frame routes:list [--json] [--method=GET] [--filter=texto]',
      'aliases'  => ['route:list'],
    ],
    'test' => [
      'handler'  => 'handleTest',
      'desc'     => 'Ejecuta tests/run_tests.php y suites modulares en tests/Unit/ y tests/Feature/',
      'category' => 'Desarrollo y Pruebas',
      'usage'    => 'frame test [--filter=patron]',
      'aliases'  => ['tests'],
    ],

    // --- Despliegue y Producción ---
    'package' => [
      'script'   => 'DeployPackage.php',
      'prepend'  => ['package'],
      'desc'     => 'Genera el archivo ZIP de despliegue inicial completo (para cPanel/Hosting)',
      'category' => 'Despliegue y Producción',
      'usage'    => 'frame package',
      'aliases'  => [],
    ],
    'deploy' => [
      'script'   => 'DeployPackage.php',
      'prepend'  => ['deploy'],
      'desc'     => 'Despliega cambios al servidor web vía HTTP POST a deploy.php',
      'category' => 'Despliegue y Producción',
      'usage'    => 'frame deploy [--all] [--config] [--rotate-key]',
      'aliases'  => [],
    ],
    'config:build' => [
      'script'   => 'BuildConfig.php',
      'desc'     => 'Compila configuración de producción y cifra secretos al Vault AEAD',
      'category' => 'Despliegue y Producción',
      'usage'    => 'frame config:build [--rotate-key]',
      'aliases'  => ['config:compile', 'vault:build'],
    ],

    // --- Operaciones Remotas (Producción) ---
    'remote:health' => [
      'script'   => 'RemoteCli.php',
      'prepend'  => ['health'],
      'desc'     => 'Diagnóstico del servidor remoto (PHP, extensiones, disco, SQLite y GeoIP)',
      'category' => 'Operaciones Remotas (Producción)',
      'usage'    => 'frame remote:health',
      'aliases'  => [],
    ],
    'remote:geoip' => [
      'script'   => 'RemoteCli.php',
      'prepend'  => ['geoip'],
      'desc'     => 'Descarga/sube GeoLite2-City.mmdb en fragmentos con verificación SHA-256',
      'category' => 'Operaciones Remotas (Producción)',
      'usage'    => 'frame remote:geoip [--file=ruta]',
      'aliases'  => [],
    ],
    'remote:db-info' => [
      'script'   => 'RemoteCli.php',
      'prepend'  => ['db-info'],
      'desc'     => 'Lista tablas, filas, tamaño y modo journal de SQLite en producción',
      'category' => 'Operaciones Remotas (Producción)',
      'usage'    => 'frame remote:db-info',
      'aliases'  => [],
    ],
    'remote:db-pull' => [
      'script'   => 'RemoteCli.php',
      'prepend'  => ['db-pull'],
      'desc'     => 'Genera snapshot consistente (VACUUM INTO) y descarga respaldo a backups/',
      'category' => 'Operaciones Remotas (Producción)',
      'usage'    => 'frame remote:db-pull [--out=ruta]',
      'aliases'  => [],
    ],
    'remote:db-truncate' => [
      'script'   => 'RemoteCli.php',
      'prepend'  => ['db-truncate'],
      'desc'     => 'Respalda y vacía tablas SQLite seleccionadas reiniciando AUTOINCREMENT a 1',
      'category' => 'Operaciones Remotas (Producción)',
      'usage'    => 'frame remote:db-truncate [--tables=t1,t2]',
      'aliases'  => [],
    ],
    'remote:cache-clear' => [
      'script'   => 'RemoteCli.php',
      'prepend'  => ['cache-clear'],
      'desc'     => 'Limpia Cache/Views/* e invalida OPcache en producción sin re-desplegar',
      'category' => 'Operaciones Remotas (Producción)',
      'usage'    => 'frame remote:cache-clear',
      'aliases'  => [],
    ],
    'remote:logs' => [
      'script'   => 'RemoteCli.php',
      'prepend'  => ['logs'],
      'desc'     => 'Lista archivos de Logs/ o muestra últimas N líneas de un log remoto',
      'category' => 'Operaciones Remotas (Producción)',
      'usage'    => 'frame remote:logs [archivo] [lineas]',
      'aliases'  => [],
    ],
    'remote:logs-clear' => [
      'script'   => 'RemoteCli.php',
      'prepend'  => ['logs-clear'],
      'desc'     => 'Vacía archivos dentro de Logs/ en producción conservando subcarpetas',
      'category' => 'Operaciones Remotas (Producción)',
      'usage'    => 'frame remote:logs-clear [archivo]',
      'aliases'  => [],
    ],
    'remote:sync-receiver' => [
      'script'   => 'RemoteCli.php',
      'prepend'  => ['sync-receiver'],
      'desc'     => 'Regenera deploy.php local conservando DEPLOY_TOKEN para subirlo una única vez',
      'category' => 'Operaciones Remotas (Producción)',
      'usage'    => 'frame remote:sync-receiver',
      'aliases'  => [],
    ],

    // --- Optimización y Assets ---
    'theme:build' => [
      'script'   => 'BuildTheme.php',
      'desc'     => 'Compila theme.json a App/Public/Css/_configTheme.css',
      'category' => 'Optimización y Assets',
      'usage'    => 'frame theme:build [--force]',
      'aliases'  => ['theme', 'build-theme'],
    ],
    'theme:studio' => [
      'script'   => 'OpenStudio.php',
      'desc'     => 'Abre o muestra la URL de Theme Studio en entorno local',
      'category' => 'Optimización y Assets',
      'usage'    => 'frame theme:studio [--port=8000]',
      'aliases'  => ['studio'],
    ],
    'min' => [
      'script'   => 'MinJsCss.php',
      'desc'     => 'Compila CSS JIT y minifica CSS/JS a App/Public/Min',
      'category' => 'Optimización y Assets',
      'usage'    => 'frame min',
      'aliases'  => ['min-script', 'build'],
    ],
    'watch' => [
      'handler'  => 'handleWatch',
      'desc'     => 'Observa cambios en App/Views, App/Public/Css, App/Public/Js y Resources/ ejecutando MinJsCss',
      'category' => 'Optimización y Assets',
      'usage'    => 'frame watch [--once] [--interval=1] [--path=ruta]',
      'aliases'  => [],
    ],
    'cache:clear' => [
      'handler'  => 'handleCacheClear',
      'desc'     => 'Limpia Cache/Views/*, Cache/routes.php, Cache/assets-manifest.php e invalida OPcache',
      'category' => 'Optimización y Assets',
      'usage'    => 'frame cache:clear [--path=ruta]',
      'aliases'  => [],
    ],
    'image:convert' => [
      'script'   => 'ConvertImage.php',
      'desc'     => 'Conversor interactivo de imágenes (GIF animado, WebP, AVIF, PNG, JPG)',
      'category' => 'Optimización y Assets',
      'usage'    => 'frame image:convert',
      'aliases'  => ['convert-image', 'convert'],
    ],

    // --- Tipografía y Fuentes ---
    'font:install' => [
      'script'   => 'InstallFont.php',
      'desc'     => 'Instalador interactivo de fuentes tipográficas (.woff2, .ttf, .otf)',
      'category' => 'Tipografía y Fuentes',
      'usage'    => 'frame font:install',
      'aliases'  => ['install-font', 'font:add'],
    ],
    'font:reset' => [
      'script'   => 'ResetFont.php',
      'desc'     => 'Gestor y reseteador de fuentes instaladas en el proyecto',
      'category' => 'Tipografía y Fuentes',
      'usage'    => 'frame font:reset',
      'aliases'  => ['reset-font', 'font:remove'],
    ],

    // --- Base de Datos ---
    'db:mysql' => [
      'script'   => 'ConfigInitBdMySql.php',
      'desc'     => 'Inicializa tablas y esquemas en base de datos MySQL / MariaDB',
      'category' => 'Base de Datos',
      'usage'    => 'frame db:mysql',
      'aliases'  => ['create-table-mysql', 'db-mysql'],
    ],
    'db:pgsql' => [
      'script'   => 'ConfigInitBdPostgreSql.php',
      'desc'     => 'Inicializa tablas y esquemas en base de datos PostgreSQL',
      'category' => 'Base de Datos',
      'usage'    => 'frame db:pgsql',
      'aliases'  => ['create-table-pgsql', 'db-pgsql'],
    ],
    'migrate' => [
      'handler'  => 'handleMigrate',
      'desc'     => 'Ejecuta las migraciones pendientes en App/Database/Migrations/',
      'category' => 'Base de Datos',
      'usage'    => 'frame migrate [--path=ruta] [--sqlite=archivo]',
      'aliases'  => [],
    ],
    'migrate:rollback' => [
      'handler'  => 'handleMigrateRollback',
      'desc'     => 'Revierte el último lote (o N lotes) de migraciones ejecutadas',
      'category' => 'Base de Datos',
      'usage'    => 'frame migrate:rollback [--steps=1] [--path=ruta] [--sqlite=archivo]',
      'aliases'  => [],
    ],
    'migrate:status' => [
      'handler'  => 'handleMigrateStatus',
      'desc'     => 'Muestra el estado de migraciones ejecutadas y pendientes',
      'category' => 'Base de Datos',
      'usage'    => 'frame migrate:status [--path=ruta] [--sqlite=archivo]',
      'aliases'  => [],
    ],
    'db:seed' => [
      'handler'  => 'handleDbSeed',
      'desc'     => 'Ejecuta los seeders en App/Database/Seeders/',
      'category' => 'Base de Datos',
      'usage'    => 'frame db:seed [SeederClass] [--path=ruta] [--sqlite=archivo]',
      'aliases'  => ['seed'],
    ],

    // --- Colas y Tareas Programadas ---
    'queue:work' => [
      'handler'  => 'handleQueueWork',
      'desc'     => 'Procesa trabajos pendientes de la cola en base de datos (_jobs)',
      'category' => 'Colas y Tareas Programadas',
      'usage'    => 'frame queue:work [--queue=default] [--max-jobs=0] [--once] [--sqlite=archivo] [--path=ruta]',
      'aliases'  => ['queue'],
    ],
    'schedule:run' => [
      'handler'  => 'handleScheduleRun',
      'desc'     => 'Ejecuta las tareas programadas vencidas definidas en App/Console/schedule.php',
      'category' => 'Colas y Tareas Programadas',
      'usage'    => 'frame schedule:run [--path=ruta] [--now="Y-m-d H:i"]',
      'aliases'  => ['schedule'],
    ],

    // --- Seguridad y Servicios ---
    'routes:scan' => [
      'script'   => 'ScanRoutes.php',
      'desc'     => 'Escanea y cachea las rutas de la aplicación en routes_security.json',
      'category' => 'Seguridad y Servicios',
      'usage'    => 'frame routes:scan',
      'aliases'  => ['scan-routes', 'routes'],
    ],
    'geoip:update' => [
      'script'   => 'UpdateGeoIp.php',
      'desc'     => 'Descarga y actualiza la base de datos local MaxMind GeoLite2-City.mmdb',
      'category' => 'Seguridad y Servicios',
      'usage'    => 'frame geoip:update',
      'aliases'  => ['update-geoip', 'geoip'],
    ],
    'key:rotate' => [
      'script'   => 'RotateKeys.php',
      'desc'     => 'Rota la semilla SEED, DEPLOY_TOKEN y/o la clave maestra del Vault',
      'category' => 'Seguridad y Servicios',
      'usage'    => 'frame key:rotate [--seed] [--token] [--master-key] [--force]',
      'aliases'  => ['key:generate', 'rotate:keys', 'rotate-seed'],
    ],
    'security:audit' => [
      'script'   => 'SecurityAudit.php',
      'desc'     => 'Audita la versión PHP, php.ini y código fuente frente a CVEs (Oct–Nov 2026)',
      'category' => 'Seguridad y Servicios',
      'usage'    => 'frame security:audit [--json] [--strict] [--no-scan]',
      'aliases'  => ['audit', 'php:audit'],
    ],

    // --- Generadores (make) ---
    'make:controller' => [
      'script'   => 'MakeCli.php',
      'prepend'  => ['controller'],
      'desc'     => 'Crea un nuevo controlador en App/Controllers/ (--resource / --api)',
      'category' => 'Generadores (make)',
      'usage'    => 'frame make:controller [Nombre] [--resource|--api]',
      'aliases'  => [],
    ],
    'make:model' => [
      'script'   => 'MakeCli.php',
      'prepend'  => ['model'],
      'desc'     => 'Crea un nuevo modelo en App/Models/',
      'category' => 'Generadores (make)',
      'usage'    => 'frame make:model [Nombre]',
      'aliases'  => [],
    ],
    'make:component' => [
      'script'   => 'MakeCli.php',
      'prepend'  => ['component'],
      'desc'     => 'Crea un nuevo componente en App/Components/',
      'category' => 'Generadores (make)',
      'usage'    => 'frame make:component [Nombre]',
      'aliases'  => [],
    ],
    'make:middleware' => [
      'script'   => 'MakeCli.php',
      'prepend'  => ['middleware'],
      'desc'     => 'Crea un nuevo middleware en App/Middleware/',
      'category' => 'Generadores (make)',
      'usage'    => 'frame make:middleware [Nombre]',
      'aliases'  => [],
    ],
    'make:migration' => [
      'script'   => 'MakeCli.php',
      'prepend'  => ['migration'],
      'desc'     => 'Crea una nueva migración en App/Database/Migrations/',
      'category' => 'Generadores (make)',
      'usage'    => 'frame make:migration <Nombre>',
      'aliases'  => [],
    ],
    'make:seeder' => [
      'script'   => 'MakeCli.php',
      'prepend'  => ['seeder'],
      'desc'     => 'Crea un nuevo seeder en App/Database/Seeders/',
      'category' => 'Generadores (make)',
      'usage'    => 'frame make:seeder <Nombre>',
      'aliases'  => [],
    ],
    'make' => [
      'script'   => 'MakeCli.php',
      'desc'     => 'Asistente interactivo o generador rápido: make <tipo> [Nombre]',
      'category' => 'Generadores (make)',
      'usage'    => 'frame make [tipo] [Nombre]',
      'aliases'  => [],
    ],

    // --- Idiomas (i18n) ---
    'lang:make' => [
      'script'   => 'LangCli.php',
      'prepend'  => ['make'],
      'desc'     => 'Crea un nuevo idioma en App/Lang/<locale>/ clonando claves del idioma base',
      'category' => 'Idiomas (i18n)',
      'usage'    => 'frame lang:make <locale> [--auto]',
      'aliases'  => [],
    ],
    'lang:check' => [
      'script'   => 'LangCli.php',
      'prepend'  => ['check'],
      'desc'     => 'Compara todos los idiomas contra el idioma por defecto y reporta claves faltantes',
      'category' => 'Idiomas (i18n)',
      'usage'    => 'frame lang:check',
      'aliases'  => [],
    ],
    'lang:scan' => [
      'script'   => 'LangCli.php',
      'prepend'  => ['scan'],
      'desc'     => 'Escanea vistas y segmentos buscando claves __() que no existan en diccionarios',
      'category' => 'Idiomas (i18n)',
      'usage'    => 'frame lang:scan',
      'aliases'  => [],
    ],
    'lang:export' => [
      'script'   => 'LangCli.php',
      'prepend'  => ['export'],
      'desc'     => 'Exporta todos los diccionarios de idioma a un archivo JSON o CSV',
      'category' => 'Idiomas (i18n)',
      'usage'    => 'frame lang:export [json|csv] [archivo]',
      'aliases'  => [],
    ],
    'lang:import' => [
      'script'   => 'LangCli.php',
      'prepend'  => ['import'],
      'desc'     => 'Importa traducciones desde un archivo JSON o CSV hacia App/Lang/',
      'category' => 'Idiomas (i18n)',
      'usage'    => 'frame lang:import <archivo>',
      'aliases'  => [],
    ],
  ];

  public function __construct(?string $workingPath = null)
  {
    $this->frameworkPath = str_replace('\\', '/', dirname(__DIR__, 2));
    $this->workingPath = $workingPath !== null
      ? rtrim(str_replace('\\', '/', $workingPath), '/')
      : rtrim(str_replace('\\', '/', (string)getcwd()), '/');
  }

  public static function run(array $argv): void
  {
    $cli = new self();
    $exitCode = $cli->execute($argv);
    exit($exitCode);
  }

  public function execute(array $argv): int
  {
    array_shift($argv);

    $command = strtolower(trim((string)($argv[0] ?? '')));

    if (empty($command) || in_array($command, ['help', '--help', '-h', 'list'], true)) {
      $this->showHelp();
      return 0;
    }

    if (in_array($command, ['version', '--version', '-v'], true)) {
      $this->showVersion();
      return 0;
    }

    array_shift($argv);

    $targetConfig = $this->resolveCommand($command);

    if ($targetConfig === null) {
      echo "\n\033[31m❌ Error: Comando no reconocido: \"{$command}\"\033[0m\n\n";
      echo "Ejecuta \033[36mframe help\033[0m para ver la lista completa de comandos disponibles.\n\n";
      return 1;
    }

    // Sincronizar automáticamente vendor/eber/framework si el proyecto usa copia local (symlink: false)
    $this->syncProjectVendorFramework();

    if (!empty($targetConfig['handler'])) {
      $handlerMethod = (string)$targetConfig['handler'];
      if (method_exists($this, $handlerMethod)) {
        return (int)$this->{$handlerMethod}($argv);
      }
      echo "\n\033[31m❌ Error: Manejador interno no encontrado: \"{$handlerMethod}\".\033[0m\n\n";
      return 1;
    }

    $scriptFile = $this->findScriptPath((string)$targetConfig['script']);
    if ($scriptFile === null || !file_exists($scriptFile)) {
      echo "\n\033[31m❌ Error: No se encontró el script asociado \"{$targetConfig['script']}\".\033[0m\n\n";
      return 1;
    }

    $finalArgs = [];
    if (!empty($targetConfig['prepend'])) {
      $finalArgs = array_merge($finalArgs, $targetConfig['prepend']);
    }
    $finalArgs = array_merge($finalArgs, $argv);

    return $this->dispatch($scriptFile, $finalArgs);
  }

  /**
   * Inicia el servidor PHP local integrado apuntando a `index.php`.
   *
   * @param array<int, string> $args Opciones (`--port=8000`, `--host=127.0.0.1`, `--dry-run`).
   * @return int Código de salida.
   */
  private function handleServe(array $args): int
  {
    $parsed = $this->parseCommandOptions($args);
    $host = trim((string)($parsed['options']['host'] ?? '127.0.0.1'));
    $portRaw = (string)($parsed['options']['port'] ?? '8000');
    $dryRun = isset($parsed['flags']['dry-run']);

    if (!preg_match('/^[a-zA-Z0-9.\[\]:-]+$/', $host)) {
      echo "❌ Error: Host inválido '{$host}'.\n";
      return 1;
    }

    if (!ctype_digit($portRaw) || (int)$portRaw < 1 || (int)$portRaw > 65535) {
      echo "❌ Error: Puerto inválido '{$portRaw}'. Debe estar entre 1 y 65535.\n";
      return 1;
    }
    $port = (int)$portRaw;

    $docRoot = $this->resolveTargetPath($parsed['options']['path'] ?? null);
    $indexPath = $docRoot . '/index.php';
    if (!is_file($indexPath)) {
      echo "❌ Error: No se encontró index.php en {$docRoot}.\n";
      return 1;
    }

    $routerFile = sys_get_temp_dir() . '/frame_cli_router_' . substr(md5($docRoot), 0, 12) . '.php';
    $docRootExport = var_export($docRoot, true);
    $routerCode = <<<PHP
<?php
\$docRoot = {$docRootExport};
\$uriPath = urldecode((string)(parse_url(\$_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/'));
\$candidate = \$docRoot . \$uriPath;
if (\$uriPath !== '/' && is_file(\$candidate)) {
  return false;
}
require \$docRoot . '/index.php';
PHP;
    @file_put_contents($routerFile, $routerCode);

    $phpBinary = PHP_BINARY ?: 'php';
    echo "\n\033[1;32m🚀 Servidor local Eber Framework iniciado\033[0m\n";
    echo "   URL:       \033[36mhttp://{$host}:{$port}\033[0m\n";
    echo "   Raíz:      {$docRoot}\n";
    echo "   Router:    index.php\n";

    if ($dryRun) {
      echo "   Modo:      dry-run (verificación)\n\n";
      @unlink($routerFile);
      return 0;
    }

    echo "   Detener:   Ctrl + C\n\n";

    $cmd = [$phpBinary, '-S', "{$host}:{$port}", '-t', $docRoot, $routerFile];
    $process = proc_open($cmd, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $docRoot);
    $exitCode = is_resource($process) ? proc_close($process) : 1;
    @unlink($routerFile);

    return $exitCode;
  }

  /**
   * Observa cambios en vistas y assets y ejecuta `MinJsCss.php` automáticamente.
   *
   * @param array<int, string> $args Opciones (`--once`, `--interval=1`, `--path=ruta`).
   * @return int Código de salida.
   */
  private function handleWatch(array $args): int
  {
    $parsed = $this->parseCommandOptions($args);
    $once = isset($parsed['flags']['once']);
    $interval = isset($parsed['options']['interval']) && is_numeric($parsed['options']['interval'])
      ? max(1, (int)$parsed['options']['interval'])
      : 1;
    $customPath = $parsed['options']['path'] ?? null;
    $targetRoot = $this->resolveTargetPath($customPath);

    require_once __DIR__ . '/FrameworkGuard.php';
    if ($customPath === null || \Base\ScriptComposer\FrameworkGuard::isFrameworkRepo($targetRoot)) {
      \Base\ScriptComposer\FrameworkGuard::abortIfFrameworkRepo("'frame watch'", $targetRoot);
    }

    $minScript = $this->findScriptPath('MinJsCss.php');
    if ($minScript === null || !is_file($minScript)) {
      echo "❌ Error: No se encontró Base/ScriptComposer/MinJsCss.php.\n";
      return 1;
    }

    $watchTargets = [
      $targetRoot . '/App/Views',
      $targetRoot . '/App/Segment',
      $targetRoot . '/App/Components',
      $targetRoot . '/App/Public/Css',
      $targetRoot . '/App/Public/Js',
      $targetRoot . '/vendor/eber/framework/Resources',
      $targetRoot . '/Resources',
    ];

    $snapshot = $this->collectWatchSnapshot($watchTargets, $targetRoot);
    echo "👀 Observando " . count($snapshot) . " archivo(s) en App/{Views,Segment,Components,Public} y Resources/\n";

    if ($once) {
      return $this->dispatch($minScript, [], $targetRoot);
    }

    echo "💡 Presiona Ctrl + C para detener el watcher (intervalo: {$interval}s).\n";
    while (true) {
      sleep($interval);
      clearstatcache();
      $current = $this->collectWatchSnapshot($watchTargets, $targetRoot);
      $changed = $this->diffWatchSnapshots($snapshot, $current);
      if ($changed !== []) {
        $preview = implode(', ', array_slice($changed, 0, 5));
        $extra = count($changed) > 5 ? ' (+' . (count($changed) - 5) . ' más)' : '';
        echo "\n🔄 Cambio detectado [{$preview}{$extra}] — recompilando assets...\n";
        $this->dispatch($minScript, [], $targetRoot);
        clearstatcache();
        $snapshot = $this->collectWatchSnapshot($watchTargets, $targetRoot);
      }
    }
  }

  /**
   * Carga `App/Route/` e imprime una tabla ordenada de rutas registradas.
   *
   * @param array<int, string> $args Opciones (`--json`, `--method=GET`, `--filter=texto`, `--path=ruta`).
   * @return int Código de salida.
   */
  private function handleRoutesList(array $args): int
  {
    $parsed = $this->parseCommandOptions($args);
    $jsonMode = isset($parsed['flags']['json']);
    $methodFilter = isset($parsed['options']['method']) ? strtoupper(trim((string)$parsed['options']['method'])) : '';
    $textFilter = isset($parsed['options']['filter']) ? trim((string)$parsed['options']['filter']) : '';
    $targetRoot = $this->resolveTargetPath($parsed['options']['path'] ?? null);

    $this->loadProjectBootstrap($targetRoot, false);

    $routeDir = $targetRoot . '/App/Route';
    if (!is_dir($routeDir)) {
      if ($jsonMode) {
        echo "[]\n";
      } else {
        echo "ℹ️  No se encontró el directorio App/Route en {$targetRoot}.\n";
      }
      return 0;
    }

    \Core\Route::reset();
    \Core\ConfigLoader\RouteLoader::load($routeDir);
    $routes = \Core\Route::getRoutes();

    $rows = [];
    foreach ($routes as $route) {
      $method = strtoupper((string)($route['method'] ?? 'GET'));
      $uri = (string)($route['uri'] ?? '/');
      $action = $this->formatRouteAction($route['action'] ?? null);
      $middlewares = is_array($route['middlewares'] ?? null) ? $route['middlewares'] : [];
      $excluded = is_array($route['exclude_middlewares'] ?? null) ? $route['exclude_middlewares'] : [];
      $effectiveMw = array_values(array_diff($middlewares, $excluded));
      $mwStr = $effectiveMw !== [] ? implode(', ', $effectiveMw) : '-';
      $name = trim((string)($route['name'] ?? ''));
      $nameDisplay = $name !== '' ? $name : '-';
      $isPublic = !empty($route['public']);
      $publicMaxAge = max(0, (int)($route['public_max_age'] ?? 0));
      $cacheDisplay = $isPublic
        ? ($publicMaxAge > 0 ? "public ({$publicMaxAge}s)" : 'public')
        : 'private';

      if ($methodFilter !== '' && $method !== $methodFilter) {
        continue;
      }
      if ($textFilter !== '') {
        $haystack = $method . ' ' . $uri . ' ' . $action . ' ' . $mwStr . ' ' . $nameDisplay . ' ' . $cacheDisplay;
        if (stripos($haystack, $textFilter) === false) {
          continue;
        }
      }

      $rows[] = [
        'method'         => $method,
        'uri'            => $uri,
        'action'         => $action,
        'middlewares'    => $effectiveMw,
        'mw_text'        => $mwStr,
        'name'           => $nameDisplay,
        'public'         => $isPublic,
        'public_max_age' => $publicMaxAge,
        'cache_text'     => $cacheDisplay,
      ];
    }

    usort($rows, static function (array $a, array $b): int {
      $uriCmp = strcmp($a['uri'], $b['uri']);
      return $uriCmp !== 0 ? $uriCmp : strcmp($a['method'], $b['method']);
    });

    if ($jsonMode) {
      $jsonRows = array_map(static fn(array $r): array => [
        'method'         => $r['method'],
        'uri'            => $r['uri'],
        'action'         => $r['action'],
        'middlewares'    => $r['middlewares'],
        'name'           => $r['name'] === '-' ? null : $r['name'],
        'public'         => $r['public'],
        'public_max_age' => $r['public_max_age'],
      ], $rows);
      echo json_encode($jsonRows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
      return 0;
    }

    if ($rows === []) {
      echo "ℹ️  No hay rutas registradas que coincidan con el filtro.\n";
      return 0;
    }

    $tableRows = array_map(static fn(array $r): array => [
      $r['method'],
      $r['uri'],
      $r['action'],
      $r['mw_text'],
      $r['name'],
      $r['cache_text'],
    ], $rows);

    $this->renderTable(['Método', 'URI', 'Acción', 'Middlewares', 'Nombre', 'Caché'], $tableRows);
    echo "Total de rutas: " . count($rows) . "\n";
    return 0;
  }

  /**
   * Limpia archivos de caché en `Cache/Views/*`, `Cache/routes.php`, `Cache/assets-manifest.php`, etc.
   *
   * @param array<int, string> $args Opciones (`--path=ruta`).
   * @return int Código de salida.
   */
  private function handleCacheClear(array $args): int
  {
    $parsed = $this->parseCommandOptions($args);
    $customPath = $parsed['options']['path'] ?? ($parsed['positional'][0] ?? null);
    $targetRoot = $this->resolveTargetPath($customPath);

    require_once __DIR__ . '/FrameworkGuard.php';
    if ($customPath === null || \Base\ScriptComposer\FrameworkGuard::isFrameworkRepo($targetRoot)) {
      \Base\ScriptComposer\FrameworkGuard::abortIfFrameworkRepo("'frame cache:clear'", $targetRoot);
    }

    $this->loadAutoloader($targetRoot);

    $deleted = 0;
    if (class_exists(\Base\Module\CacheModule::class)) {
      \Base\Module\CacheModule::flushMemory();
      $deleted += \Base\Module\CacheModule::flush('views', $targetRoot);
      $deleted += \Base\Module\CacheModule::flush('', $targetRoot);
    }

    $cacheDir = $targetRoot . '/Cache';
    if (is_dir($cacheDir)) {
      $realCacheRoot = realpath($cacheDir);
      if ($realCacheRoot !== false) {
        $normCacheRoot = rtrim(str_replace('\\', '/', $realCacheRoot), '/');
        $it = new \RecursiveIteratorIterator(
          new \RecursiveDirectoryIterator($realCacheRoot, \RecursiveDirectoryIterator::SKIP_DOTS),
          \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($it as $entry) {
          $entryPath = str_replace('\\', '/', $entry->getPathname());
          if (is_link($entryPath)) {
            continue;
          }
          $realEntry = realpath($entryPath);
          if ($realEntry === false) {
            continue;
          }
          $normReal = str_replace('\\', '/', $realEntry);
          if (!str_starts_with($normReal, $normCacheRoot . '/')) {
            continue;
          }

          $baseName = basename($normReal);
          if ($baseName === '.htaccess' || $baseName === '.gitkeep') {
            continue;
          }

          if ($entry->isFile()) {
            if (@unlink($normReal)) {
              $deleted++;
            }
          } elseif ($entry->isDir() && $baseName !== 'Views') {
            $items = @scandir($normReal);
            if (is_array($items) && count($items) <= 2) {
              @rmdir($normReal);
            }
          }
        }
      }
    }

    $opcacheCleared = false;
    if (function_exists('opcache_reset')) {
      $opcacheCleared = @opcache_reset();
    }

    echo "✅ Caché limpiada en {$targetRoot}/Cache: {$deleted} archivo(s) eliminado(s)";
    if ($opcacheCleared) {
      echo " + OPcache invalidado";
    }
    echo ".\n";

    return 0;
  }

  /**
   * Ejecuta `tests/run_tests.php` y suites modulares en `tests/Unit/` y `tests/Feature/`.
   *
   * @param array<int, string> $args Opciones (`--filter=patron`, `--path=ruta`).
   * @return int Código de salida agregado (`0` si pasan todas, `1` si alguna falla).
   */
  private function handleTest(array $args): int
  {
    $parsed = $this->parseCommandOptions($args);
    $filter = trim((string)($parsed['options']['filter'] ?? ''));
    $baseDir = $this->resolveTargetPath($parsed['options']['path'] ?? null);

    require_once __DIR__ . '/FrameworkGuard.php';
    $isFrameworkRepo = \Base\ScriptComposer\FrameworkGuard::isFrameworkRepo($baseDir);

    $testsDir = $isFrameworkRepo ? ($this->frameworkPath . '/tests') : ($baseDir . '/tests');
    $runRoot = $isFrameworkRepo ? dirname($testsDir) : $baseDir;
    if (!is_dir($testsDir)) {
      echo "ℹ️  No se encontró el directorio tests/ en {$baseDir}.\n";
      echo "   Ejecuta 'frame init' para inicializar tests/bootstrap.php y crea tus pruebas en tests/Unit/ o tests/Feature/ usando Base\\Testing\\TestCase.\n";
      return 0;
    }

    $modularFiles = [];
    foreach (['Unit', 'Feature'] as $subDir) {
      $subPath = $testsDir . '/' . $subDir;
      if (!is_dir($subPath)) {
        continue;
      }
      $it = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($subPath, \RecursiveDirectoryIterator::SKIP_DOTS)
      );
      foreach ($it as $file) {
        if ($file->isFile() && strtolower((string)$file->getExtension()) === 'php') {
          $modularFiles[] = str_replace('\\', '/', $file->getPathname());
        }
      }
    }
    sort($modularFiles, SORT_STRING);

    $selectedModular = [];
    foreach ($modularFiles as $filePath) {
      $rel = ltrim(substr($filePath, strlen($testsDir)), '/');
      if ($filter === '') {
        $selectedModular[] = $filePath;
        continue;
      }
      if (stripos($rel, $filter) !== false) {
        $selectedModular[] = $filePath;
        continue;
      }
      $content = @file_get_contents($filePath);
      if (is_string($content) && stripos($content, $filter) !== false) {
        $selectedModular[] = $filePath;
      }
    }

    $runTestsPath = $testsDir . '/run_tests.php';
    $shouldRunMainSuite = is_file($runTestsPath) && (
      $filter === ''
      || stripos('run_tests.php', $filter) !== false
      || $selectedModular === []
    );

    $targets = [];
    if ($shouldRunMainSuite) {
      $targets[] = $runTestsPath;
    }
    foreach ($selectedModular as $modFile) {
      $targets[] = $modFile;
    }

    if ($targets === []) {
      if ($filter === '' && !$isFrameworkRepo) {
        echo "ℹ️  El proyecto aún no tiene archivos de prueba en {$testsDir}.\n";
        echo "   Crea archivos PHP en tests/Unit/ o tests/Feature/ (usando tests/bootstrap.php y Base\\Testing\\TestCase).\n";
        return 0;
      }
      echo "⚠️  No se encontraron archivos de prueba que coincidan con '{$filter}'.\n";
      return 1;
    }

    $phpBinary = PHP_BINARY ?: 'php';
    $overallCode = 0;

    foreach ($targets as $testFile) {
      $relName = ltrim(substr($testFile, strlen($runRoot)), '/');
      echo "\n🧪 Ejecutando {$relName}" . ($filter !== '' ? " (filter: {$filter})" : '') . "...\n";
      $cmd = [$phpBinary, $testFile];
      if ($filter !== '') {
        $cmd[] = '--filter=' . $filter;
      }
      $env = $_ENV;
      if ($filter !== '') {
        $env['FRAME_TEST_FILTER'] = $filter;
      }

      $proc = proc_open($cmd, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $runRoot, $env ?: null);
      $code = is_resource($proc) ? proc_close($proc) : 1;
      if ($code !== 0) {
        $overallCode = 1;
      }
    }

    return $overallCode;
  }

  /**
   * Ejecuta las migraciones pendientes en `App/Database/Migrations/`.
   *
   * @param array<int, string> $args Opciones (`--path=ruta`, `--sqlite=archivo`).
   * @return int Código de salida.
   */
  private function handleMigrate(array $args): int
  {
    $parsed = $this->parseCommandOptions($args);
    $customPath = $parsed['options']['path'] ?? null;
    $sqlitePath = $parsed['options']['sqlite'] ?? null;
    $targetRoot = $this->resolveTargetPath($customPath);

    require_once __DIR__ . '/FrameworkGuard.php';
    if ($customPath === null || \Base\ScriptComposer\FrameworkGuard::isFrameworkRepo($targetRoot)) {
      \Base\ScriptComposer\FrameworkGuard::abortIfFrameworkRepo("'frame migrate'", $targetRoot);
    }

    $this->loadProjectBootstrap($targetRoot, true);

    try {
      $pdo = $this->resolveCliPdo($sqlitePath);
      $migrator = new \Base\Database\Migrator($pdo, $targetRoot);
      $res = $migrator->migrate();

      if ($res['executed'] === []) {
        echo "ℹ️  No hay migraciones pendientes.\n";
        return 0;
      }

      echo "✅ Migraciones ejecutadas (batch #{$res['batch']}):\n";
      foreach ($res['executed'] as $mig) {
        echo "   • {$mig}\n";
      }
      return 0;
    } catch (\Throwable $e) {
      echo "❌ Error en migrate: " . $e->getMessage() . "\n";
      return 1;
    }
  }

  /**
   * Revierte los últimos lotes de migraciones ejecutadas.
   *
   * @param array<int, string> $args Opciones (`--steps=1`, `--step=1`, `--path=ruta`, `--sqlite=archivo`).
   * @return int Código de salida.
   */
  private function handleMigrateRollback(array $args): int
  {
    $parsed = $this->parseCommandOptions($args);
    $customPath = $parsed['options']['path'] ?? null;
    $sqlitePath = $parsed['options']['sqlite'] ?? null;
    $stepsRaw = $parsed['options']['steps'] ?? $parsed['options']['step'] ?? '1';
    $steps = max(1, (int)$stepsRaw);
    $targetRoot = $this->resolveTargetPath($customPath);

    require_once __DIR__ . '/FrameworkGuard.php';
    if ($customPath === null || \Base\ScriptComposer\FrameworkGuard::isFrameworkRepo($targetRoot)) {
      \Base\ScriptComposer\FrameworkGuard::abortIfFrameworkRepo("'frame migrate:rollback'", $targetRoot);
    }

    $this->loadProjectBootstrap($targetRoot, true);

    try {
      $pdo = $this->resolveCliPdo($sqlitePath);
      $migrator = new \Base\Database\Migrator($pdo, $targetRoot);
      $res = $migrator->rollback($steps);

      if ($res['rolled_back'] === []) {
        echo "ℹ️  No hay migraciones ejecutadas para revertir.\n";
        return 0;
      }

      echo "✅ Rollback completado (" . count($res['rolled_back']) . " migración/es):\n";
      foreach ($res['rolled_back'] as $mig) {
        echo "   • {$mig}\n";
      }
      return 0;
    } catch (\Throwable $e) {
      echo "❌ Error en migrate:rollback: " . $e->getMessage() . "\n";
      return 1;
    }
  }

  /**
   * Imprime el estado de todas las migraciones detectadas y registradas en `_migrations`.
   *
   * @param array<int, string> $args Opciones (`--path=ruta`, `--sqlite=archivo`).
   * @return int Código de salida.
   */
  private function handleMigrateStatus(array $args): int
  {
    $parsed = $this->parseCommandOptions($args);
    $customPath = $parsed['options']['path'] ?? null;
    $sqlitePath = $parsed['options']['sqlite'] ?? null;
    $targetRoot = $this->resolveTargetPath($customPath);

    require_once __DIR__ . '/FrameworkGuard.php';
    if ($customPath === null || \Base\ScriptComposer\FrameworkGuard::isFrameworkRepo($targetRoot)) {
      \Base\ScriptComposer\FrameworkGuard::abortIfFrameworkRepo("'frame migrate:status'", $targetRoot);
    }

    $this->loadProjectBootstrap($targetRoot, true);

    try {
      $pdo = $this->resolveCliPdo($sqlitePath);
      $migrator = new \Base\Database\Migrator($pdo, $targetRoot);
      $rows = $migrator->status();

      if ($rows === []) {
        echo "ℹ️  No hay migraciones registradas ni archivos en App/Database/Migrations/.\n";
        return 0;
      }

      $tableRows = [];
      foreach ($rows as $row) {
        $statusLabel = $row['ran'] ? 'Ejecutada' : 'Pendiente';
        if ($row['ran'] && !$row['file_exists']) {
          $statusLabel = 'Ejecutada (sin archivo)';
        }
        $tableRows[] = [
          $row['migration'],
          $statusLabel,
          $row['batch'] !== null ? (string)$row['batch'] : '-',
          $row['executed_at'] ?? '-',
        ];
      }

      $this->renderTable(['Migración', 'Estado', 'Batch', 'Ejecutada'], $tableRows);
      return 0;
    } catch (\Throwable $e) {
      echo "❌ Error en migrate:status: " . $e->getMessage() . "\n";
      return 1;
    }
  }

  /**
   * Ejecuta seeders ubicados en `App/Database/Seeders/`.
   *
   * @param array<int, string> $args Opciones (`[SeederClass]`, `--class=SeederClass`, `--path=ruta`, `--sqlite=archivo`).
   * @return int Código de salida.
   */
  private function handleDbSeed(array $args): int
  {
    $parsed = $this->parseCommandOptions($args);
    $customPath = $parsed['options']['path'] ?? null;
    $sqlitePath = $parsed['options']['sqlite'] ?? null;
    $seederClass = $parsed['options']['class'] ?? ($parsed['positional'][0] ?? null);
    $targetRoot = $this->resolveTargetPath($customPath);

    require_once __DIR__ . '/FrameworkGuard.php';
    if ($customPath === null || \Base\ScriptComposer\FrameworkGuard::isFrameworkRepo($targetRoot)) {
      \Base\ScriptComposer\FrameworkGuard::abortIfFrameworkRepo("'frame db:seed'", $targetRoot);
    }

    $this->loadProjectBootstrap($targetRoot, true);

    try {
      $pdo = $this->resolveCliPdo($sqlitePath);
      $seeder = new \Base\Database\Seeder($pdo, $targetRoot);
      $res = $seeder->run($seederClass !== null ? (string)$seederClass : null);

      if ($res['executed'] === []) {
        echo "ℹ️  No se encontraron seeders en App/Database/Seeders/.\n";
        return 0;
      }

      echo "✅ Seeders ejecutados:\n";
      foreach ($res['executed'] as $item) {
        echo "   • {$item}\n";
      }
      return 0;
    } catch (\Throwable $e) {
      echo "❌ Error en db:seed: " . $e->getMessage() . "\n";
      return 1;
    }
  }

  /**
   * Procesa trabajos pendientes en la cola de base de datos (`_jobs`).
   *
   * @param array<int, string> $args Opciones (`--queue=default`, `--max-jobs=0`, `--once`, `--sqlite=archivo`, `--path=ruta`).
   * @return int Código de salida.
   */
  private function handleQueueWork(array $args): int
  {
    $parsed = $this->parseCommandOptions($args);
    $customPath = $parsed['options']['path'] ?? null;
    $sqlitePath = $parsed['options']['sqlite'] ?? null;
    $queueName = trim((string)($parsed['options']['queue'] ?? 'default'));
    if ($queueName === '') {
      $queueName = 'default';
    }
    $maxJobs = isset($parsed['flags']['once'])
      ? 1
      : max(0, (int)($parsed['options']['max-jobs'] ?? 0));
    $targetRoot = $this->resolveTargetPath($customPath);

    require_once __DIR__ . '/FrameworkGuard.php';
    if ($customPath === null || \Base\ScriptComposer\FrameworkGuard::isFrameworkRepo($targetRoot)) {
      \Base\ScriptComposer\FrameworkGuard::abortIfFrameworkRepo("'frame queue:work'", $targetRoot);
    }

    $this->loadProjectBootstrap($targetRoot, true);

    try {
      $pdo = $this->resolveCliPdo($sqlitePath);
      $queue = new \Base\Database\Queue($pdo);
      $res = $queue->work($queueName, $maxJobs, true);

      if ($res['processed'] === 0) {
        echo "ℹ️  No hay trabajos pendientes en la cola '{$queueName}'.\n";
        return 0;
      }

      echo "✅ Cola '{$queueName}' procesada: {$res['processed']} trabajo(s) ({$res['succeeded']} exitosos, {$res['failed']} fallidos).\n";
      return $res['failed'] > 0 ? 1 : 0;
    } catch (\Throwable $e) {
      echo "❌ Error en queue:work: " . $e->getMessage() . "\n";
      return 1;
    }
  }

  /**
   * Evalúa y ejecuta las tareas programadas vencidas desde `App/Console/schedule.php`.
   *
   * @param array<int, string> $args Opciones (`--path=ruta`, `--now="Y-m-d H:i"`).
   * @return int Código de salida.
   */
  private function handleScheduleRun(array $args): int
  {
    $parsed = $this->parseCommandOptions($args);
    $customPath = $parsed['options']['path'] ?? null;
    $nowRaw = $parsed['options']['now'] ?? null;
    $targetRoot = $this->resolveTargetPath($customPath);

    require_once __DIR__ . '/FrameworkGuard.php';
    if ($customPath === null || \Base\ScriptComposer\FrameworkGuard::isFrameworkRepo($targetRoot)) {
      \Base\ScriptComposer\FrameworkGuard::abortIfFrameworkRepo("'frame schedule:run'", $targetRoot);
    }

    $this->loadProjectBootstrap($targetRoot, true);

    try {
      $now = ($nowRaw !== null && trim((string)$nowRaw) !== '')
        ? new \DateTimeImmutable(trim((string)$nowRaw))
        : new \DateTimeImmutable('now');

      $scheduler = new \Base\Console\Scheduler();
      $candidates = [
        $targetRoot . '/App/Console/schedule.php',
        $targetRoot . '/App/Config/schedule.php',
      ];
      $scheduleFile = null;
      foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
          $scheduleFile = $candidate;
          break;
        }
      }

      if ($scheduleFile === null) {
        echo "ℹ️  No se encontró App/Console/schedule.php en {$targetRoot}.\n";
        return 0;
      }

      $returned = (static function (string $file, \Base\Console\Scheduler $scheduler): mixed {
        return require $file;
      })($scheduleFile, $scheduler);

      if ($returned instanceof \Base\Console\Scheduler) {
        $scheduler = $returned;
      } elseif (is_callable($returned)) {
        $returned($scheduler);
      }

      $results = $scheduler->runDue($now);
      if ($results === []) {
        echo "ℹ️  No hay tareas programadas vencidas para " . $now->format('Y-m-d H:i') . ".\n";
        return 0;
      }

      $hasError = false;
      foreach ($results as $item) {
        if (($item['status'] ?? '') === 'ok') {
          echo "✅ [{$item['expression']}] {$item['name']}\n";
        } else {
          $hasError = true;
          echo "❌ [{$item['expression']}] {$item['name']}: " . ($item['error'] ?? 'Error desconocido') . "\n";
        }
      }

      return $hasError ? 1 : 0;
    } catch (\Throwable $e) {
      echo "❌ Error en schedule:run: " . $e->getMessage() . "\n";
      return 1;
    }
  }

  /**
   * Carga el autoloader de Composer del proyecto o del framework.
   *
   * @param string $targetRoot Ruta raíz del proyecto.
   * @return void
   */
  private function loadAutoloader(string $targetRoot): void
  {
    $candidates = [
      $targetRoot . '/vendor/autoload.php',
      $this->workingPath . '/vendor/autoload.php',
      $this->frameworkPath . '/vendor/autoload.php',
    ];
    foreach ($candidates as $autoload) {
      if (is_file($autoload)) {
        require_once $autoload;
        return;
      }
    }
  }

  /**
   * Prepara el autoloader, entorno `.env` y configuración para comandos de rutas/BD.
   *
   * @param string $targetRoot   Ruta raíz del proyecto.
   * @param bool   $loadEnvAndDb Si debe cargar `.env` y `config.php`.
   * @return void
   */
  private function loadProjectBootstrap(string $targetRoot, bool $loadEnvAndDb): void
  {
    $this->loadAutoloader($targetRoot);

    if (!defined('ROOT_PATH')) {
      define('ROOT_PATH', $targetRoot);
    }

    if (!$loadEnvAndDb) {
      return;
    }

    if (is_file($targetRoot . '/App/Config/config.php')) {
      require_once $targetRoot . '/App/Config/config.php';
      return;
    }

    if (is_file($targetRoot . '/.env') && class_exists(\Dotenv\Dotenv::class)) {
      \Dotenv\Dotenv::createImmutable($targetRoot)->safeLoad();
    }

    if (is_file($targetRoot . '/config.php')) {
      require_once $targetRoot . '/config.php';
    } elseif (is_file($this->frameworkPath . '/config.php')) {
      require_once $this->frameworkPath . '/config.php';
    }
  }

  /**
   * Resuelve una instancia PDO opcional para pruebas SQLite aisladas o usa `Conexion::tryGetPdo()`.
   *
   * @param string|null $sqlitePath Ruta SQLite opcional (`--sqlite=...`).
   * @return PDO|null
   */
  private function resolveCliPdo(?string $sqlitePath): ?PDO
  {
    if ($sqlitePath === null || trim($sqlitePath) === '') {
      return null;
    }

    return \Core\Conexion::tryGetPdo([
      'driver'      => 'sqlite',
      'sqlite_path' => trim($sqlitePath),
    ]);
  }

  /**
   * Recolecta un mapa `[ruta => mtime:size]` para el watcher excluyendo salidas generadas.
   *
   * @param array<int, string> $dirs       Directorios a observar.
   * @param string             $targetRoot Ruta raíz del proyecto.
   * @return array<string, string>
   */
  private function collectWatchSnapshot(array $dirs, string $targetRoot): array
  {
    $snapshot = [];
    $excludedPrefixes = [
      $targetRoot . '/App/Public/Min/',
    ];
    $excludedFiles = [
      $targetRoot . '/App/Public/Css/jit-compiled.css',
      $targetRoot . '/App/Config/preloadFonts.json',
    ];

    foreach ($dirs as $dir) {
      if (!is_dir($dir)) {
        continue;
      }
      $it = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)
      );
      foreach ($it as $file) {
        if (!$file->isFile()) {
          continue;
        }
        $path = str_replace('\\', '/', $file->getPathname());
        $skip = in_array($path, $excludedFiles, true);
        if (!$skip) {
          foreach ($excludedPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
              $skip = true;
              break;
            }
          }
        }
        if ($skip) {
          continue;
        }
        $snapshot[$path] = $file->getMTime() . ':' . $file->getSize();
      }
    }

    ksort($snapshot, SORT_STRING);
    return $snapshot;
  }

  /**
   * Compara dos snapshots de archivos y devuelve las rutas modificadas, agregadas o eliminadas.
   *
   * @param array<string, string> $prev Snapshot previo.
   * @param array<string, string> $curr Snapshot actual.
   * @return array<int, string>
   */
  private function diffWatchSnapshots(array $prev, array $curr): array
  {
    $changed = [];
    foreach ($curr as $path => $sig) {
      if (!isset($prev[$path]) || $prev[$path] !== $sig) {
        $changed[] = basename($path);
      }
    }
    foreach ($prev as $path => $sig) {
      if (!isset($curr[$path])) {
        $changed[] = basename($path);
      }
    }
    return array_values(array_unique($changed));
  }

  /**
   * Formatea la acción de una ruta para imprimir en `routes:list`.
   *
   * @param mixed $action Acción registrada en `Core\Route`.
   * @return string
   */
  private function formatRouteAction(mixed $action): string
  {
    if ($action instanceof \Closure) {
      return 'Closure';
    }
    if (is_array($action) && count($action) === 2) {
      return (string)$action[0] . '@' . (string)$action[1];
    }
    if (is_string($action) && $action !== '') {
      return $action;
    }
    return is_callable($action) ? 'Callable' : '-';
  }

  /**
   * Imprime una tabla ASCII alineada en consola.
   *
   * @param array<int, string>             $headers Encabezados de columna.
   * @param array<int, array<int, string>> $rows    Filas de datos.
   * @return void
   */
  private function renderTable(array $headers, array $rows): void
  {
    $widths = array_map(static fn(string $h): int => mb_strlen($h, 'UTF-8'), $headers);
    foreach ($rows as $row) {
      foreach ($row as $i => $cell) {
        $len = mb_strlen((string)$cell, 'UTF-8');
        if ($len > ($widths[$i] ?? 0)) {
          $widths[$i] = $len;
        }
      }
    }

    $sep = '+';
    foreach ($widths as $w) {
      $sep .= str_repeat('-', $w + 2) . '+';
    }

    $printRow = static function (array $cols) use ($widths): void {
      echo '|';
      foreach ($widths as $i => $w) {
        $val = (string)($cols[$i] ?? '');
        $pad = max(0, $w - mb_strlen($val, 'UTF-8'));
        echo ' ' . $val . str_repeat(' ', $pad) . ' |';
      }
      echo "\n";
    };

    echo "\n{$sep}\n";
    $printRow($headers);
    echo "{$sep}\n";
    foreach ($rows as $row) {
      $printRow($row);
    }
    echo "{$sep}\n";
  }

  /**
   * Parsea flags (`--flag`), opciones (`--key=val` o `--key val`) y argumentos posicionales.
   *
   * @param array<int, string> $args Argumentos recibidos tras el subcomando.
   * @return array{options: array<string, string>, flags: array<string, bool>, positional: array<int, string>}
   */
  private function parseCommandOptions(array $args): array
  {
    $options = [];
    $flags = [];
    $positional = [];

    $count = count($args);
    for ($i = 0; $i < $count; $i++) {
      $arg = (string)$args[$i];
      if (str_starts_with($arg, '--')) {
        $body = substr($arg, 2);
        $eqPos = strpos($body, '=');
        if ($eqPos !== false) {
          $key = strtolower(substr($body, 0, $eqPos));
          $val = substr($body, $eqPos + 1);
          $options[$key] = $val;
        } else {
          $key = strtolower($body);
          if (isset($args[$i + 1]) && !str_starts_with((string)$args[$i + 1], '-') && in_array($key, ['port', 'host', 'filter', 'path', 'steps', 'step', 'class', 'method', 'interval', 'sqlite', 'queue', 'max-jobs', 'now'], true)) {
            $options[$key] = (string)$args[++$i];
          } else {
            $flags[$key] = true;
          }
        }
        continue;
      }

      $positional[] = $arg;
    }

    return [
      'options'    => $options,
      'flags'      => $flags,
      'positional' => $positional,
    ];
  }

  /**
   * Resuelve una ruta destino opcional relativa o absoluta respecto a `$workingPath`.
   *
   * @param string|null $customPath Ruta opcional entregada por `--path`.
   * @return string
   */
  private function resolveTargetPath(?string $customPath): string
  {
    if ($customPath === null || trim($customPath) === '') {
      return $this->workingPath;
    }

    $normalized = str_replace('\\', '/', trim($customPath));
    if (!str_starts_with($normalized, '/') && !preg_match('/^[a-zA-Z]:\//', $normalized)) {
      $normalized = $this->workingPath . '/' . ltrim($normalized, '/');
    }
    return rtrim($normalized, '/');
  }

  /**
   * Sincroniza los archivos del núcleo del framework (Base, Core, Resources, config.php)
   * hacia vendor/eber/framework del proyecto actual cuando se trabaja sin symlinks en Windows.
   */
  private function syncProjectVendorFramework(): void
  {
    $vendorFramework = $this->workingPath . '/vendor/eber/framework';
    if ($this->workingPath === $this->frameworkPath || !is_dir($vendorFramework) || is_link($vendorFramework)) {
      return;
    }

    $realSource = realpath($this->frameworkPath);
    $realTarget = realpath($vendorFramework);
    if ($realSource && $realTarget && $realSource === $realTarget) {
      return;
    }

    $dirsToSync = ['Base', 'Core', 'Resources'];
    foreach ($dirsToSync as $dir) {
      $srcDir = $this->frameworkPath . '/' . $dir;
      $dstDir = $vendorFramework . '/' . $dir;
      if (is_dir($srcDir)) {
        $this->syncDirectory($srcDir, $dstDir);
      }
    }

    $filesToSync = ['config.php', '.env.example', '.htaccess', 'AGENTS.md', 'AGENTS_PROJECTS.md'];
    foreach ($filesToSync as $file) {
      $srcFile = $this->frameworkPath . '/' . $file;
      $dstFile = $vendorFramework . '/' . $file;
      if (is_file($srcFile)) {
        if (!is_file($dstFile) || filesize($srcFile) !== filesize($dstFile) || filemtime($srcFile) > filemtime($dstFile)) {
          @copy($srcFile, $dstFile);
        }
      }
    }
  }

  /**
   * Sincroniza recursivamente un directorio origen hacia destino:
   * copia archivos nuevos o modificados y elimina los archivos/carpetas obsoletos en destino.
   */
  private function syncDirectory(string $src, string $dst): void
  {
    if (!is_dir($dst)) {
      @mkdir($dst, 0755, true);
    }
    $items = @scandir($src);
    if (!is_array($items)) {
      return;
    }

    $srcSet = [];
    foreach ($items as $item) {
      if ($item === '.' || $item === '..') {
        continue;
      }
      $srcSet[$item] = true;
      $srcPath = $src . '/' . $item;
      $dstPath = $dst . '/' . $item;
      if (is_dir($srcPath)) {
        $this->syncDirectory($srcPath, $dstPath);
      } elseif (is_file($srcPath)) {
        if (!is_file($dstPath) || filesize($srcPath) !== filesize($dstPath) || filemtime($srcPath) > filemtime($dstPath)) {
          @copy($srcPath, $dstPath);
        }
      }
    }

    $dstItems = @scandir($dst);
    if (is_array($dstItems)) {
      foreach ($dstItems as $dstItem) {
        if ($dstItem === '.' || $dstItem === '..' || isset($srcSet[$dstItem])) {
          continue;
        }
        $obsoletePath = $dst . '/' . $dstItem;
        if (is_dir($obsoletePath)) {
          $this->removeDirectory($obsoletePath);
        } elseif (is_file($obsoletePath)) {
          @unlink($obsoletePath);
        }
      }
    }
  }

  /**
   * Elimina recursivamente un directorio obsoleto.
   */
  private function removeDirectory(string $dir): void
  {
    $items = @scandir($dir);
    if (is_array($items)) {
      foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
          continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
          $this->removeDirectory($path);
        } elseif (is_file($path)) {
          @unlink($path);
        }
      }
    }
    @rmdir($dir);
  }

  /**
   * Resuelve el nombre del comando contra el mapa de comandos o sus aliases.
   */
  private function resolveCommand(string $command): ?array
  {
    if (isset($this->commands[$command])) {
      return $this->commands[$command];
    }

    foreach ($this->commands as $config) {
      if (!empty($config['aliases']) && in_array($command, $config['aliases'], true)) {
        return $config;
      }
    }

    return null;
  }

  /**
   * Busca la ubicación del script PHP (prioriza la ruta canónica del framework global,
   * y luego recurre a vendor/eber/framework del proyecto local si fuera necesario).
   */
  private function findScriptPath(string $scriptName): ?string
  {
    $globalFrameworkScript = $this->frameworkPath . '/Base/ScriptComposer/' . $scriptName;
    if (file_exists($globalFrameworkScript)) {
      return $globalFrameworkScript;
    }

    $localProjectScript = $this->workingPath . '/vendor/eber/framework/Base/ScriptComposer/' . $scriptName;
    if (file_exists($localProjectScript)) {
      return $localProjectScript;
    }

    return null;
  }

  /**
   * Despacha el comando en un proceso PHP secundario independiente con STDIN/STDOUT directos.
   *
   * @param string             $scriptFile Ruta del script PHP a ejecutar.
   * @param array<int, string> $args       Argumentos CLI.
   * @param string|null        $cwd        Directorio de trabajo opcional.
   * @return int Código de salida del proceso.
   */
  private function dispatch(string $scriptFile, array $args, ?string $cwd = null): int
  {
    $phpBinary = PHP_BINARY ?: 'php';
    $cmd = array_merge([$phpBinary, $scriptFile], $args);

    $descriptors = [
      0 => STDIN,
      1 => STDOUT,
      2 => STDERR
    ];

    $process = proc_open($cmd, $descriptors, $pipes, $cwd ?? $this->workingPath);

    if (is_resource($process)) {
      return proc_close($process);
    }

    echo "\n\033[31m❌ Error: No se pudo iniciar el proceso PHP para {$scriptFile}.\033[0m\n";
    return 1;
  }

  /**
   * Muestra el menú de ayuda formateado y organizado por secciones.
   */
  private function showHelp(): void
  {
    echo "\n";
    echo "\033[1;36m======================================================\033[0m\n";
    echo "\033[1;32m 🚀 EBER FRAMEWORK CLI — HERRAMIENTAS Y SCRIPTS\033[0m\n";
    echo "\033[1;36m======================================================\033[0m\n";
    echo "Uso:\n";
    echo "  \033[33mframe <comando> [argumentos] [opciones]\033[0m\n\n";

    $categories = [];
    foreach ($this->commands as $cmdName => $info) {
      $categories[$info['category']][$cmdName] = $info;
    }

    foreach ($categories as $catName => $items) {
      echo "\033[1;35m" . strtoupper($catName) . ":\033[0m\n";
      foreach ($items as $name => $item) {
        $aliasesStr = !empty($item['aliases']) ? ' (alias: ' . implode(', ', $item['aliases']) . ')' : '';
        printf("  \033[32m%-22s\033[0m %s\033[90m%s\033[0m\n", $name, $item['desc'], $aliasesStr);
      }
      echo "\n";
    }

    echo "\033[1;35mINFORMACIÓN Y AYUDA:\033[0m\n";
    printf("  \033[32m%-22s\033[0m %s\n", "help", "Muestra esta ayuda completa de comandos");
    printf("  \033[32m%-22s\033[0m %s\n", "version", "Muestra la versión instalada del framework");
    echo "\n";
    echo "\033[1;36m======================================================\033[0m\n\n";
  }

  /**
   * Muestra la versión del framework.
   */
  private function showVersion(): void
  {
    $version = 'dev-main';
    $composerJson = $this->frameworkPath . '/composer.json';
    if (file_exists($composerJson)) {
      $data = json_decode((string)file_get_contents($composerJson), true);
      if (!empty($data['version'])) {
        $version = $data['version'];
      }
    }

    echo "\n\033[1;32mEber Framework CLI\033[0m versión \033[33m{$version}\033[0m\n\n";
  }
}

// Iniciar ejecución
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['argv'][0] ?? '')) {
  FrameCli::run($_SERVER['argv'] ?? []);
}
