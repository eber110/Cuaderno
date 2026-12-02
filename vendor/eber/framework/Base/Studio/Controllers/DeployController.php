<?php

namespace Base\Studio\Controllers;

use Base\Control\Control;
use Base\Module\CacheModule;
use Base\Module\EnvModule;
use Base\Module\PhpCliResolver;
use Base\Module\Session;
use Base\Module\ThemeModule;
use Base\ScriptComposer\FrameworkGuard;
use Base\Studio\Services\ConfigCompilerService;
use Base\Studio\Services\DeployStudioService;
use Base\Studio\Services\WorkflowReadinessService;
use Base\Studio\StudioKernel;
use Core\Conexion;
use Core\ConfigLoader\LoadViewStyle;
use Core\ConfigLoader\ProviderLoader;
use Core\ConfigLoader\RouteLoader;
use Core\Route;

/**
 * Controlador de Frame Studio para flujo guiado de compilación, acciones 1-Click, profiler y despliegue.
 */
class DeployController extends Control
{
  /**
   * Resuelve la ruta raíz normalizada del proyecto activo.
   */
  private function resolveBasePath(): string
  {
    return WorkflowReadinessService::resolveBasePath();
  }

  /**
   * Localiza un script CLI dentro de Base/ScriptComposer/ (proyecto derivado o framework).
   */
  private function resolveCliScript(string $root, string $filename): ?string
  {
    $candidates = [
      $root . "/vendor/eber/framework/Base/ScriptComposer/" . $filename,
      dirname(__DIR__, 2) . "/ScriptComposer/" . $filename,
    ];
    foreach ($candidates as $cand) {
      if (is_file($cand)) {
        return $cand;
      }
    }
    return null;
  }

  /**
   * Ejecuta un script CLI en un subproceso controlado liberando previamente la sesión PHP.
   *
   * @param array<int, string> $cmd Comando y argumentos.
   * @param string             $cwd Directorio de trabajo.
   * @return array{code: int, output: string}
   */
  private function runCliSubprocess(array $cmd, string $cwd): array
  {
    if (class_exists(Session::class)) {
      Session::safeClose();
    }

    if (function_exists("set_time_limit")) {
      @set_time_limit(0);
    }

    $proc = @proc_open(
      $cmd,
      [0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]],
      $pipes,
      $cwd
    );

    if (!is_resource($proc)) {
      $attempted = (string)($cmd[0] ?? "php");
      return [
        "code"   => 1,
        "output" => "No se pudo iniciar el subproceso CLI (binario intentado: {$attempted}). "
          . "Si tu entorno usa una ruta personalizada de PHP, define PHP_CLI_BINARY en .env.",
      ];
    }

    fclose($pipes[0]);
    $stdout = (string)stream_get_contents($pipes[1]);
    $stderr = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    $code = (int)proc_close($proc);
    $raw = trim($stdout . ($stderr !== "" ? "\n" . $stderr : ""));
    $clean = trim((string)preg_replace("/\x1B\[[0-9;]*[A-Za-z]/", "", $raw));

    return ["code" => $code, "output" => $clean];
  }

  /**
   * Verifica prerrequisitos con WorkflowReadinessService y responde HTTP 422 si la acción está bloqueada.
   */
  private function ensureActionReady(string $action, string $basePath): bool
  {
    $check = WorkflowReadinessService::checkAction($action, $basePath);
    if (!empty($check["ready"])) {
      return true;
    }

    $missing = $check["blocked_by"] ?? [];
    $firstDetail = $missing[0]["detail"] ?? "Faltan pasos previos obligatorios para ejecutar esta acción.";

    $this->json([
      "success"      => false,
      "blocked"      => true,
      "action"       => $action,
      "message"      => $firstDetail,
      "missingSteps" => $missing,
      "readiness"    => WorkflowReadinessService::getStatus($basePath),
    ], 422);
    return false;
  }

  /**
   * Devuelve el estado del receptor local y credenciales remotas.
   */
  public function status(): void
  {
    if (!StudioKernel::guardRequest($this, false)) {
      return;
    }

    $this->json(DeployStudioService::getStatus($this->resolveBasePath()));
  }

  /**
   * Devuelve el estado completo de preparación del flujo dev en 4 etapas.
   */
  public function workflowStatus(): void
  {
    if (!StudioKernel::guardRequest($this, false)) {
      return;
    }

    $this->json(WorkflowReadinessService::getStatus($this->resolveBasePath()));
  }

  /**
   * Ejecuta `remote:sync-receiver [--push]` desde Frame Studio.
   */
  public function syncReceiver(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput(null, true) ?? [];
    $pushRemote = array_key_exists("push", $data) ? (bool)$data["push"] : true;
    $basePath = $this->resolveBasePath();

    $res = DeployStudioService::syncReceiver($pushRemote, $basePath);
    $res["readiness"] = WorkflowReadinessService::getStatus($basePath);
    $status = (!empty($res["success"]) || !empty($res["needs_manual_first_upload"])) ? 200 : 422;
    $this->json($res, $status);
  }

  /**
   * Ejecuta `frame deploy` desde Frame Studio validando estrictamente prerrequisitos previos.
   */
  public function runDeploy(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput(null, true) ?? [];
    $basePath = $this->resolveBasePath();

    if (!$this->ensureActionReady("deploy", $basePath)) {
      return;
    }

    $includeConfig = !empty($data["include_config"]);
    $includeVendor = !empty($data["include_vendor"]);
    $res = DeployStudioService::runDeploy($includeConfig, $includeVendor, $basePath);
    $res["readiness"] = WorkflowReadinessService::getStatus($basePath);
    $this->json($res, !empty($res["success"]) ? 200 : 422);
  }

  /**
   * Alias de endpoint 1-Click para despliegue a producción (`POST /_frame/studio/api/actions/deploy`).
   */
  public function actionDeploy(): void
  {
    $this->runDeploy();
  }

  /**
   * Ejecuta `frame min` (compilación JIT + minificación CSS/JS + assets-manifest) en 1 clic.
   */
  public function actionMin(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $this->jsonInput(null, true);
    $basePath = $this->resolveBasePath();

    if (!$this->ensureActionReady("min", $basePath)) {
      return;
    }

    $script = $this->resolveCliScript($basePath, "MinJsCss.php");
    if ($script === null) {
      $this->json(["success" => false, "message" => "No se encontró Base/ScriptComposer/MinJsCss.php."], 500);
      return;
    }

    $phpCli = PhpCliResolver::resolve($basePath);
    $exec = $this->runCliSubprocess([$phpCli, $script], $basePath);
    $ok = ($exec["code"] === 0);

    $this->json([
      "success"   => $ok,
      "action"    => "min",
      "message"   => $ok
        ? "Assets JIT, CSS/JS minificados y manifiesto compilados con éxito (frame min)."
        : "Error ejecutando frame min (código " . $exec["code"] . ").",
      "output"    => $exec["output"],
      "readiness" => WorkflowReadinessService::getStatus($basePath),
    ], $ok ? 200 : 422);
  }

  /**
   * Ejecuta la compilación de `theme.json` hacia `_configTheme.css` usando `ThemeModule`.
   */
  public function actionThemeBuild(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput(null, true) ?? [];
    $basePath = $this->resolveBasePath();

    if (!$this->ensureActionReady("theme-build", $basePath)) {
      return;
    }

    $force = !empty($data["force"]);
    $res = ThemeModule::build($basePath, $force);
    $ok = !empty($res["success"]);
    $res["action"] = "theme-build";
    $res["readiness"] = WorkflowReadinessService::getStatus($basePath);

    $this->json($res, $ok ? 200 : 422);
  }

  /**
   * Compila configuración de producción y Vault AEAD (`config:build`) validando prerrequisitos.
   */
  public function actionConfigBuild(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput(null, true) ?? [];
    $basePath = $this->resolveBasePath();

    if (!$this->ensureActionReady("config-build", $basePath)) {
      return;
    }

    $override = is_array($data["values"] ?? null) ? $data["values"] : null;
    $rotateKey = !empty($data["rotateKey"]);

    $res = ConfigCompilerService::compile($basePath, $override, $rotateKey);
    $ok = !empty($res["success"]);

    if ($ok) {
      if (class_exists(LoadViewStyle::class)) {
        LoadViewStyle::generateAssetsManifest($basePath);
      }
      if (class_exists(ProviderLoader::class)) {
        ProviderLoader::compile($basePath);
      }
      $routeDir = $basePath . "/App/Route";
      if (is_dir($routeDir) && class_exists(RouteLoader::class)) {
        try {
          RouteLoader::compile($routeDir);
        } catch (\Throwable $e) {
          // Las rutas con Closures no bloquean config:build
        }
      }
    }

    $res["action"] = "config-build";
    $res["status"] = ConfigCompilerService::getStatus($basePath);
    $res["readiness"] = WorkflowReadinessService::getStatus($basePath);

    $this->json($res, $ok ? 200 : 422);
  }

  /**
   * Genera el paquete ZIP inicial en `dist/` (`frame package`) validando prerrequisitos.
   */
  public function actionPackage(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $this->jsonInput(null, true);
    $basePath = $this->resolveBasePath();

    if (!$this->ensureActionReady("package", $basePath)) {
      return;
    }

    $script = $this->resolveCliScript($basePath, "DeployPackage.php");
    if ($script === null) {
      $this->json(["success" => false, "message" => "No se encontró Base/ScriptComposer/DeployPackage.php."], 500);
      return;
    }

    $phpCli = PhpCliResolver::resolve($basePath);
    $exec = $this->runCliSubprocess([$phpCli, $script, "package"], $basePath);
    $ok = ($exec["code"] === 0);

    $this->json([
      "success"   => $ok,
      "action"    => "package",
      "message"   => $ok
        ? "Paquete ZIP de primer despliegue generado en dist/."
        : "Error generando paquete ZIP (código " . $exec["code"] . ").",
      "output"    => $exec["output"],
      "readiness" => WorkflowReadinessService::getStatus($basePath),
    ], $ok ? 200 : 422);
  }

  /**
   * Limpia caché local de vistas/datos (`Cache/` y `Cache/Views/*`) e invalida OPcache.
   */
  public function actionCacheClear(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $this->jsonInput(null, true);
    $basePath = $this->resolveBasePath();

    $removed = 0;
    if (class_exists(CacheModule::class)) {
      $removed += CacheModule::flush("views", $basePath);
      $removed += CacheModule::flush("", $basePath);
    }

    $viewsDir = $basePath . "/Cache/Views";
    if (is_dir($viewsDir)) {
      $removed += $this->purgeDirectoryFiles($viewsDir, true);
    }

    $opcacheReset = false;
    if (function_exists("opcache_reset")) {
      $opcacheReset = @opcache_reset();
    }

    $this->json([
      "success"       => true,
      "action"        => "cache-clear",
      "removed_files" => $removed,
      "opcache_reset" => $opcacheReset,
      "message"       => "Caché limpiado ({$removed} archivo(s) eliminados" . ($opcacheReset ? ", OPcache reiniciado" : "") . ").",
      "readiness"     => WorkflowReadinessService::getStatus($basePath),
    ]);
  }

  /**
   * Escanea rutas de `App/Route` generando `App/Safety/routes_security.json`.
   */
  public function actionRoutesScan(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $this->jsonInput(null, true);
    $basePath = $this->resolveBasePath();

    if (!$this->ensureActionReady("routes-scan", $basePath)) {
      return;
    }

    $script = $this->resolveCliScript($basePath, "ScanRoutes.php");
    if ($script === null) {
      $this->json(["success" => false, "message" => "No se encontró Base/ScriptComposer/ScanRoutes.php."], 500);
      return;
    }

    $phpCli = PhpCliResolver::resolve($basePath);
    $exec = $this->runCliSubprocess([$phpCli, $script], $basePath);
    $ok = ($exec["code"] === 0);

    $summary = null;
    $mapPath = $basePath . "/App/Safety/routes_security.json";
    if ($ok && is_file($mapPath)) {
      $decoded = json_decode((string)@file_get_contents($mapPath), true);
      if (is_array($decoded)) {
        $summary = [
          "total_routes"      => (int)($decoded["total_routes"] ?? 0),
          "static_count"      => count($decoded["static_routes"] ?? []),
          "dynamic_count"     => count($decoded["dynamic_routes"] ?? []),
          "summary_by_method" => $decoded["summary_by_method"] ?? [],
        ];
      }
    }

    $this->json([
      "success"   => $ok,
      "action"    => "routes-scan",
      "message"   => $ok
        ? "Escaneo de rutas completado en App/Safety/routes_security.json."
        : "Error escaneando rutas (código " . $exec["code"] . ").",
      "output"    => $exec["output"],
      "summary"   => $summary,
      "readiness" => WorkflowReadinessService::getStatus($basePath),
    ], $ok ? 200 : 422);
  }

  /**
   * Devuelve el resumen de diagnóstico/profiler del entorno local (PHP, OPcache, rutas, BD y tamaño de Cache/Logs).
   */
  public function profilerSummary(): void
  {
    if (!StudioKernel::guardRequest($this, false)) {
      return;
    }

    $basePath = $this->resolveBasePath();
    $isFramework = class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($basePath);

    // 1. OPcache
    $opcacheRaw = function_exists("opcache_get_status") ? @opcache_get_status(false) : false;
    $opcacheEnabled = is_array($opcacheRaw) && !empty($opcacheRaw["opcache_enabled"]);
    $opcacheStats = is_array($opcacheRaw["opcache_statistics"] ?? null) ? $opcacheRaw["opcache_statistics"] : [];
    $opcacheMem = is_array($opcacheRaw["memory_usage"] ?? null) ? $opcacheRaw["memory_usage"] : [];
    $jitInfo = is_array($opcacheRaw["jit"] ?? null) ? $opcacheRaw["jit"] : [];

    $opcache = [
      "enabled"        => $opcacheEnabled,
      "jit_enabled"    => !empty($jitInfo["enabled"]),
      "cached_scripts" => (int)($opcacheStats["num_cached_scripts"] ?? 0),
      "hit_rate"       => round((float)($opcacheStats["opcache_hit_rate"] ?? 0.0), 2),
      "memory_used_mb" => round(((int)($opcacheMem["used_memory"] ?? 0)) / 1048576, 2),
    ];

    // 2. Rutas en App/Route
    $appRoutesCount = $this->countAppRoutes($basePath, $isFramework);
    $routesSecPath = $basePath . "/App/Safety/routes_security.json";

    // 3. Base de datos vía Conexion::tryGetPdo()
    $envVars = is_file($basePath . "/.env") ? EnvModule::read($basePath . "/.env") : [];
    $dbDriver = strtolower(trim((string)($envVars["DB_CONNECTION"] ?? (defined("DB_DRIVER") ? DB_DRIVER : "mysql"))));
    $dbName = trim((string)($envVars["DB_DATABASE"] ?? (defined("BD") ? BD : "")));

    $dbConnected = false;
    $dbStatusText = "Sin base de datos configurada";
    $dbError = null;

    if ($dbName !== "") {
      $pdo = Conexion::tryGetPdo([
        "driver"    => $dbDriver !== "" ? $dbDriver : "mysql",
        "host"      => (string)($envVars["DB_HOST"] ?? (defined("NAMESERVER") ? NAMESERVER : "127.0.0.1")),
        "port"      => (string)($envVars["DB_PORT"] ?? (defined("DB_PORT") ? DB_PORT : "")),
        "database"  => $dbName,
        "user"      => (string)($envVars["DB_USERNAME"] ?? (defined("USER") ? USER : "root")),
        "password"  => (string)($envVars["DB_PASSWORD"] ?? (defined("PASS") ? PASS : "")),
        "charset"   => (string)($envVars["DB_CHARSET"] ?? (defined("CHARSET") ? CHARSET : "utf8mb4")),
        "root_path" => $basePath,
        "timeout"   => 2,
      ]);
      if ($pdo !== null) {
        $dbConnected = true;
        $dbStatusText = "Conectada (" . strtoupper($dbDriver) . ": " . $dbName . ")";
      } else {
        $dbError = Conexion::getLastError();
        $dbStatusText = "Error de conexión (" . strtoupper($dbDriver) . ")";
      }
    }

    // 4. Tamaño de Cache/ y Logs/
    $cacheStats = $this->measureDirectory($basePath . "/Cache");
    $logsStats = $this->measureDirectory($basePath . "/Logs");

    $this->json([
      "success"           => true,
      "is_framework_repo" => $isFramework,
      "php_version"       => PHP_VERSION,
      "php_sapi"          => PHP_SAPI,
      "php_cli_binary"    => PhpCliResolver::resolve($basePath),
      "opcache"           => $opcache,
      "routes"            => [
        "app_routes_count"    => $appRoutesCount,
        "route_files_count"   => count(glob($basePath . "/App/Route/*.php") ?: []),
        "security_map_exists" => is_file($routesSecPath),
      ],
      "database"          => [
        "driver"    => $dbDriver !== "" ? $dbDriver : "mysql",
        "database"  => $dbName,
        "connected" => $dbConnected,
        "status"    => $dbStatusText,
        "error"     => $dbError,
      ],
      "storage"           => [
        "cache" => $cacheStats,
        "logs"  => $logsStats,
      ],
      "collected_at"      => date("c"),
    ]);
  }

  /**
   * Cuenta las rutas de aplicación registradas en App/Route sin contar las rutas internas /_frame/.
   */
  private function countAppRoutes(string $basePath, bool $isFramework): int
  {
    $routes = class_exists(Route::class) ? Route::getRoutes() : [];
    $appCount = 0;
    foreach ($routes as $r) {
      $uri = (string)($r["uri"] ?? "");
      if (!str_starts_with($uri, "/_frame/")) {
        $appCount++;
      }
    }

    if ($appCount > 0 || $isFramework) {
      return $appCount;
    }

    $routeFiles = glob($basePath . "/App/Route/*.php") ?: [];
    $parsedCount = 0;
    foreach ($routeFiles as $file) {
      $src = (string)@file_get_contents($file);
      if ($src !== "" && preg_match_all('/\bRoute::(get|post|put|patch|delete|any)\s*\(/i', $src, $matches)) {
        $parsedCount += count($matches[0]);
      }
    }
    return $parsedCount;
  }

  /**
   * Calcula cantidad de archivos y tamaño total en bytes de un directorio.
   *
   * @return array{exists: bool, files: int, bytes: int, human: string}
   */
  private function measureDirectory(string $dir): array
  {
    if (!is_dir($dir)) {
      return [
        "exists" => false,
        "files"  => 0,
        "bytes"  => 0,
        "human"  => "0 B",
      ];
    }

    $files = 0;
    $bytes = 0;
    try {
      $it = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
      );
      foreach ($it as $entry) {
        if ($entry instanceof \SplFileInfo && $entry->isFile()) {
          $files++;
          $bytes += (int)$entry->getSize();
        }
      }
    } catch (\Throwable $e) {
      // Ignorar errores puntuales de permisos
    }

    return [
      "exists" => true,
      "files"  => $files,
      "bytes"  => $bytes,
      "human"  => $this->formatBytesHuman($bytes),
    ];
  }

  /**
   * Formatea bytes a una cadena legible (B, KB, MB).
   */
  private function formatBytesHuman(int $bytes): string
  {
    if ($bytes < 1024) {
      return $bytes . " B";
    }
    if ($bytes < 1048576) {
      return round($bytes / 1024, 1) . " KB";
    }
    return round($bytes / 1048576, 2) . " MB";
  }

  /**
   * Elimina archivos cacheados dentro de un directorio conservando `.gitkeep`.
   */
  private function purgeDirectoryFiles(string $dir, bool $isRoot): int
  {
    if (!is_dir($dir)) {
      return 0;
    }

    $removed = 0;
    foreach (scandir($dir) ?: [] as $entry) {
      if ($entry === "." || $entry === ".." || ($isRoot && $entry === ".gitkeep")) {
        continue;
      }
      $full = $dir . "/" . $entry;
      if (is_dir($full) && !is_link($full)) {
        $removed += $this->purgeDirectoryFiles($full, false);
        @rmdir($full);
      } elseif (is_file($full) || is_link($full)) {
        if (@unlink($full)) {
          $removed++;
        }
      }
    }
    return $removed;
  }
}
