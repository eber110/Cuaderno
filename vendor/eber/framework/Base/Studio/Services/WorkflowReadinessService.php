<?php

namespace Base\Studio\Services;

use Base\Module\EnvModule;
use Base\Module\RemoteDeployClient;
use Base\Module\Security\ConfigVault;
use Base\ScriptComposer\FrameworkGuard;
use Core\ConfigLoader\LoadViewStyle;

/**
 * Servicio de evaluación de preparación (Readiness) del flujo de desarrollo y despliegue en Frame Studio.
 *
 * Evalúa en tiempo real las 4 etapas del pipeline:
 * 1. Configuración y secretos (.env, SEED, APP_URL/FORCE_DOMAIN, DEPLOY_URL, DEPLOY_TOKEN)
 * 2. Compilación de assets (theme.json -> _configTheme.css, Min/Css, Min/Js, Cache/assets-manifest.php)
 * 3. Compilación de Vault (secrets.vault.php, compiled.config.php, vault.key.php vigentes vs .env)
 * 4. Empaquetado y despliegue (deploy.php sincronizado, paquete ZIP en dist/, puente remoto listo)
 */
class WorkflowReadinessService
{
  public const SUPPORTED_ACTIONS = [
    "min",
    "theme-build",
    "config-build",
    "package",
    "deploy",
    "routes-scan",
    "cache-clear",
  ];

  /**
   * Normaliza la ruta raíz del proyecto.
   *
   * @param string|null $basePath Ruta raíz opcional.
   * @return string
   */
  public static function resolveBasePath(?string $basePath = null): string
  {
    $raw = $basePath ?: (defined("ROOT_PATH") ? ROOT_PATH : getcwd());
    return rtrim(str_replace("\\", "/", (string)$raw), "/");
  }

  /**
   * Evalúa el estado completo del pipeline de 4 etapas y la disponibilidad de cada acción.
   *
   * @param string|null $basePath Ruta raíz del proyecto.
   * @return array<string, mixed>
   */
  public static function getStatus(?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $isFramework = class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root);

    $snapshot = self::collectSnapshot($root);
    $stages = self::buildStages($root, $snapshot, $isFramework);

    $actions = [];
    foreach (self::SUPPORTED_ACTIONS as $action) {
      $actions[$action] = self::evaluateAction($action, $root, $snapshot, $isFramework);
    }

    $overall = "ready";
    foreach ($stages as $stage) {
      if ($stage["status"] === "blocked") {
        $overall = "blocked";
        break;
      }
      if ($stage["status"] === "warning") {
        $overall = "warning";
      }
    }

    return [
      "success"           => true,
      "is_framework_repo" => $isFramework,
      "overall_status"    => $overall,
      "stages"            => $stages,
      "actions"           => $actions,
      "artifacts"         => $snapshot["artifacts"],
      "checked_at"        => date("c"),
    ];
  }

  /**
   * Evalúa si una acción específica tiene todos sus prerrequisitos cumplidos.
   *
   * @param string      $action   Acción a verificar (min, theme-build, config-build, package, deploy, routes-scan, cache-clear).
   * @param string|null $basePath Ruta raíz del proyecto.
   * @return array<string, mixed>
   */
  public static function checkAction(string $action, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $normalized = strtolower(trim($action));
    $isFramework = class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root);
    $snapshot = self::collectSnapshot($root);

    return self::evaluateAction($normalized, $root, $snapshot, $isFramework);
  }

  /**
   * Recolecta en una sola pasada el estado de archivos, marcas de tiempo y credenciales en disco.
   *
   * @param string $root Ruta raíz normalizada.
   * @return array<string, mixed>
   */
  private static function collectSnapshot(string $root): array
  {
    $envPath = $root . "/.env";
    $envExists = is_file($envPath);
    $envVars = $envExists ? EnvModule::read($envPath) : [];
    $envMtime = $envExists ? (int)@filemtime($envPath) : 0;

    $draftPath = $root . "/" . EnvConfigService::PRODUCTION_DRAFT_REL;
    $draftExists = is_file($draftPath);
    $draftVars = $draftExists ? (json_decode((string)@file_get_contents($draftPath), true) ?: []) : [];
    $draftMtime = $draftExists ? (int)@filemtime($draftPath) : 0;

    $compiledPath = $root . "/" . ConfigVault::COMPILED_CONFIG_REL;
    $compiledEnv = [];
    if (is_file($compiledPath)) {
      if (!defined("ROOT_PATH")) {
        define("ROOT_PATH", $root);
      }
      try {
        $loadedCompiled = @require $compiledPath;
        if (is_array($loadedCompiled) && is_array($loadedCompiled["env"] ?? null)) {
          $compiledEnv = $loadedCompiled["env"];
        }
      } catch (\Throwable $e) {
        $compiledEnv = [];
      }
    }

    $creds = RemoteDeployClient::loadCredentials($root);
    $remoteStatus = RemoteDeployClient::getStatus($root);

    $appUrl = self::firstNonEmpty($draftVars["APP_URL"] ?? "", $compiledEnv["APP_URL"] ?? "", $envVars["APP_URL"] ?? "");
    $forceDomain = self::firstNonEmpty($draftVars["FORCE_DOMAIN"] ?? "", $compiledEnv["FORCE_DOMAIN"] ?? "", $envVars["FORCE_DOMAIN"] ?? "");
    $allowedHosts = self::firstNonEmpty($draftVars["ALLOWED_HOSTS"] ?? "", $compiledEnv["ALLOWED_HOSTS"] ?? "", $envVars["ALLOWED_HOSTS"] ?? "");

    // Etapa 2: Assets y Tema
    $themeJsonPath = $root . "/App/Config/theme.json";
    $themeCssPath = $root . "/App/Public/Css/_configTheme.css";
    $themeJsonExists = is_file($themeJsonPath);
    $themeCssExists = is_file($themeCssPath);
    $themeJsonMtime = $themeJsonExists ? (int)@filemtime($themeJsonPath) : 0;
    $themeCssMtime = $themeCssExists ? (int)@filemtime($themeCssPath) : 0;

    $minCssPath = $root . "/App/Public/Min/Css/css.min.css";
    $minJsPath = $root . "/App/Public/Min/Js/js.min.js";
    $manifestRel = class_exists(LoadViewStyle::class) ? LoadViewStyle::ASSETS_MANIFEST_REL : "Cache/assets-manifest.php";
    $manifestPath = $root . "/" . $manifestRel;

    $minCssExists = is_file($minCssPath);
    $minJsExists = is_file($minJsPath);
    $manifestExists = is_file($manifestPath);

    $minCssMtime = $minCssExists ? (int)@filemtime($minCssPath) : 0;
    $minJsMtime = $minJsExists ? (int)@filemtime($minJsPath) : 0;
    $manifestMtime = $manifestExists ? (int)@filemtime($manifestPath) : 0;

    $latestCssSrcMtime = max(
      $themeJsonMtime,
      $themeCssMtime,
      self::latestFileMtime($root . "/App/Public/Css", ["css"]),
      self::latestFileMtime($root . "/Resources/Css", ["css"]),
      self::latestFileMtime($root . "/vendor/eber/framework/Resources/Css", ["css"])
    );
    $jsConfigPath = $root . "/jsConfig.json";
    $latestJsSrcMtime = max(
      is_file($jsConfigPath) ? (int)@filemtime($jsConfigPath) : 0,
      self::latestFileMtime($root . "/App/Public/Js", ["js"]),
      self::latestFileMtime($root . "/Resources/Js", ["js"]),
      self::latestFileMtime($root . "/vendor/eber/framework/Resources/Js", ["js"])
    );

    // Etapa 3: Vault (compiledPath ya resuelto arriba)
    $vaultPath = $root . "/" . ConfigVault::SECRETS_VAULT_REL;
    $keyPath = $root . "/" . ConfigVault::VAULT_KEY_REL;

    $compiledExists = is_file($compiledPath);
    $vaultExists = is_file($vaultPath);
    $hasMasterKey = is_file($keyPath) || ConfigVault::resolveMasterKey($root) !== null;

    $compiledMtime = $compiledExists ? (int)@filemtime($compiledPath) : 0;
    $vaultMtime = $vaultExists ? (int)@filemtime($vaultPath) : 0;
    $configSourceMtime = max($envMtime, $draftMtime);

    // Etapa 4: Deploy & Package
    $deployPhpPath = $root . "/deploy.php";
    $deployPhpExists = is_file($deployPhpPath);
    $deployTokenMatches = false;
    if ($deployPhpExists && $creds["token"] !== "") {
      $deployPhpContent = (string)@file_get_contents($deployPhpPath);
      if (preg_match("/\\\$expectedToken\s*=\s*'([^']+)'/", $deployPhpContent, $m)) {
        $deployTokenMatches = hash_equals($creds["token"], $m[1]);
      }
    }

    $zipFiles = glob($root . "/dist/*.zip") ?: [];
    $latestZip = null;
    $latestZipSize = 0;
    $latestZipMtime = 0;
    foreach ($zipFiles as $zf) {
      $mt = (int)@filemtime($zf);
      if ($mt >= $latestZipMtime) {
        $latestZipMtime = $mt;
        $latestZip = "dist/" . basename($zf);
        $latestZipSize = (int)@filesize($zf);
      }
    }

    // Validaciones individuales
    $seedLen = strlen($creds["seed"]);
    $tokenLen = strlen($creds["token"]);
    $urlLower = strtolower($creds["url"]);
    $deployUrlValid = $creds["url"] !== ""
      && (str_starts_with($urlLower, "https://") || RemoteDeployClient::isLocalHttpUrl($creds["url"]));

    $appUrlValid = false;
    $appUrlStatus = "warning";
    $appUrlDetail = "Define APP_URL, FORCE_DOMAIN o ALLOWED_HOSTS en Config (Local o Producción).";
    if ($appUrl !== "") {
      $parsed = @parse_url($appUrl);
      $scheme = strtolower((string)($parsed["scheme"] ?? ""));
      if (filter_var($appUrl, FILTER_VALIDATE_URL) && in_array($scheme, ["http", "https"], true)) {
        $appUrlValid = true;
        $appUrlStatus = "ready";
        $appUrlDetail = "APP_URL configurada ({$appUrl}).";
      } else {
        $appUrlStatus = "warning";
        $appUrlDetail = "APP_URL en .env no tiene un formato http/https válido.";
      }
    } elseif ($forceDomain !== "" || $allowedHosts !== "") {
      $appUrlValid = true;
      $appUrlStatus = "ready";
      $appUrlDetail = "Dominio canónico/hosts configurado (" . ($forceDomain !== "" ? $forceDomain : $allowedHosts) . ").";
    }

    $themeUpToDate = $themeCssExists && (!$themeJsonExists || $themeCssMtime >= $themeJsonMtime);
    $minCssFresh = $minCssExists && ($latestCssSrcMtime === 0 || $minCssMtime >= $latestCssSrcMtime);
    $minJsFresh = $minJsExists && ($latestJsSrcMtime === 0 || $minJsMtime >= $latestJsSrcMtime);
    $manifestFresh = $manifestExists && ($manifestMtime >= max($minCssMtime, $minJsMtime));

    $vaultPresent = $compiledExists && $vaultExists && $hasMasterKey;
    $vaultFresh = $vaultPresent && ($configSourceMtime === 0 || min($compiledMtime, $vaultMtime) >= $configSourceMtime);

    return [
      "env_exists"           => $envExists,
      "env_mtime"            => $envMtime,
      "seed"                 => $creds["seed"],
      "seed_valid"           => $seedLen >= 16,
      "seed_len"             => $seedLen,
      "app_url"              => $appUrl,
      "app_url_valid"        => $appUrlValid,
      "app_url_status"       => $appUrlStatus,
      "app_url_detail"       => $appUrlDetail,
      "deploy_url"           => $creds["url"],
      "deploy_url_valid"     => $deployUrlValid,
      "deploy_token_valid"   => $tokenLen >= 16,
      "deploy_token_len"     => $tokenLen,
      "remote_status"        => $remoteStatus,
      "theme_json_exists"    => $themeJsonExists,
      "theme_css_exists"     => $themeCssExists,
      "theme_up_to_date"     => $themeUpToDate,
      "min_css_exists"       => $minCssExists,
      "min_css_fresh"        => $minCssFresh,
      "min_js_exists"        => $minJsExists,
      "min_js_fresh"         => $minJsFresh,
      "manifest_exists"      => $manifestExists,
      "manifest_fresh"       => $manifestFresh,
      "compiled_exists"      => $compiledExists,
      "vault_exists"         => $vaultExists,
      "has_master_key"       => $hasMasterKey,
      "vault_present"        => $vaultPresent,
      "vault_fresh"          => $vaultFresh,
      "deploy_php_exists"    => $deployPhpExists,
      "deploy_token_matches" => $deployTokenMatches,
      "latest_zip"           => $latestZip,
      "latest_zip_size"      => $latestZipSize,
      "artifacts"            => [
        "env_exists"       => $envExists,
        "theme_css_exists" => $themeCssExists,
        "min_css_bytes"    => $minCssExists ? (int)@filesize($minCssPath) : 0,
        "min_js_bytes"     => $minJsExists ? (int)@filesize($minJsPath) : 0,
        "manifest_exists"  => $manifestExists,
        "compiled_exists"  => $compiledExists,
        "vault_exists"     => $vaultExists,
        "key_exists"       => $hasMasterKey,
        "deploy_php"       => $deployPhpExists,
        "latest_zip"       => $latestZip,
        "latest_zip_bytes" => $latestZipSize,
      ],
    ];
  }

  /**
   * Construye las 4 etapas visuales del pipeline con sus verificaciones detalladas.
   *
   * @param string               $root        Ruta raíz normalizada.
   * @param array<string, mixed> $snap        Instantánea de archivos/configuración.
   * @param bool                 $isFramework Si corresponde a eber/framework.
   * @return array<int, array<string, mixed>>
   */
  private static function buildStages(string $root, array $snap, bool $isFramework): array
  {
    // Etapa 1: Configuración y Secretos
    $cfgChecks = [
      [
        "key"        => "env_exists",
        "label"      => "Archivo .env",
        "ok"         => $snap["env_exists"],
        "status"     => $snap["env_exists"] ? "ready" : "blocked",
        "detail"     => $snap["env_exists"] ? "Archivo .env detectado en la raíz." : "Falta .env en la raíz del proyecto. Guarda el perfil local en Config.",
        "target_tab" => "config",
        "fix_action" => null,
      ],
      [
        "key"        => "seed_valid",
        "label"      => "SEED (>=16 chars)",
        "ok"         => $snap["seed_valid"],
        "status"     => $snap["seed_valid"] ? "ready" : "blocked",
        "detail"     => $snap["seed_valid"]
          ? "SEED configurada (" . $snap["seed_len"] . " caracteres)."
          : "SEED faltante o menor a 16 caracteres (recomendado 32+).",
        "target_tab" => "config",
        "fix_action" => null,
      ],
      [
        "key"        => "app_url",
        "label"      => "APP_URL / Dominio",
        "ok"         => $snap["app_url_valid"],
        "status"     => $snap["app_url_status"],
        "detail"     => $snap["app_url_detail"],
        "target_tab" => "config",
        "fix_action" => null,
      ],
      [
        "key"        => "deploy_url_valid",
        "label"      => "DEPLOY_URL (HTTPS o loopback)",
        "ok"         => $snap["deploy_url_valid"],
        "status"     => $snap["deploy_url_valid"] ? "ready" : "blocked",
        "detail"     => $snap["deploy_url_valid"]
          ? "Endpoint remoto válido (" . $snap["deploy_url"] . ")."
          : (string)($snap["remote_status"]["message"] ?? "Configura DEPLOY_URL con HTTPS (o loopback local)."),
        "target_tab" => "config",
        "fix_action" => null,
      ],
      [
        "key"        => "deploy_token_valid",
        "label"      => "DEPLOY_TOKEN (>=16 chars)",
        "ok"         => $snap["deploy_token_valid"],
        "status"     => $snap["deploy_token_valid"] ? "ready" : "blocked",
        "detail"     => $snap["deploy_token_valid"]
          ? "DEPLOY_TOKEN configurado (" . $snap["deploy_token_len"] . " caracteres)."
          : "DEPLOY_TOKEN faltante o menor a 16 caracteres.",
        "target_tab" => "config",
        "fix_action" => null,
      ],
    ];

    // Etapa 2: Compilación de Assets (frame min)
    $assetsChecks = [
      [
        "key"        => "theme_compiled",
        "label"      => "Tema (_configTheme.css)",
        "ok"         => $snap["theme_up_to_date"],
        "status"     => !$snap["theme_css_exists"] ? "blocked" : ($snap["theme_up_to_date"] ? "ready" : "warning"),
        "detail"     => !$snap["theme_css_exists"]
          ? "Falta App/Public/Css/_configTheme.css."
          : ($snap["theme_up_to_date"] ? "_configTheme.css compilado y vigente." : "theme.json tiene cambios sin compilar en _configTheme.css."),
        "target_tab" => "themes",
        "fix_action" => "theme-build",
      ],
      [
        "key"        => "min_css",
        "label"      => "CSS Minificado (Min/Css)",
        "ok"         => $snap["min_css_fresh"],
        "status"     => !$snap["min_css_exists"] ? "blocked" : ($snap["min_css_fresh"] ? "ready" : "warning"),
        "detail"     => !$snap["min_css_exists"]
          ? "Falta App/Public/Min/Css/css.min.css. Ejecuta frame min."
          : ($snap["min_css_fresh"] ? "css.min.css generado y actualizado." : "Hay cambios en CSS/theme.json posteriores a css.min.css."),
        "target_tab" => "themes",
        "fix_action" => "min",
      ],
      [
        "key"        => "min_js",
        "label"      => "JS Minificado (Min/Js)",
        "ok"         => $snap["min_js_fresh"],
        "status"     => !$snap["min_js_exists"] ? "blocked" : ($snap["min_js_fresh"] ? "ready" : "warning"),
        "detail"     => !$snap["min_js_exists"]
          ? "Falta App/Public/Min/Js/js.min.js. Ejecuta frame min."
          : ($snap["min_js_fresh"] ? "js.min.js generado y actualizado." : "Hay cambios en JS o jsConfig.json posteriores a js.min.js."),
        "target_tab" => "jsmodules",
        "fix_action" => "min",
      ],
      [
        "key"        => "assets_manifest",
        "label"      => "Manifiesto (Cache/assets-manifest.php)",
        "ok"         => $snap["manifest_fresh"],
        "status"     => !$snap["manifest_exists"] ? "blocked" : ($snap["manifest_fresh"] ? "ready" : "warning"),
        "detail"     => !$snap["manifest_exists"]
          ? "Falta Cache/assets-manifest.php. Ejecuta frame min."
          : ($snap["manifest_fresh"] ? "Manifiesto OPcache de assets vigente." : "Manifiesto de assets desactualizado respecto a Min/."),
        "target_tab" => "jsmodules",
        "fix_action" => "min",
      ],
    ];

    // Etapa 3: Compilación de Vault (config:build)
    $vaultChecks = [
      [
        "key"        => "vault_files",
        "label"      => "secrets.vault.php + compiled.config.php",
        "ok"         => $snap["vault_present"],
        "status"     => $snap["vault_present"] ? "ready" : "blocked",
        "detail"     => $snap["vault_present"]
          ? "Artefactos del Vault AEAD y clave maestra presentes."
          : "Falta compilar App/Config/secrets.vault.php, compiled.config.php o vault.key.php.",
        "target_tab" => "config",
        "fix_action" => "config-build",
      ],
      [
        "key"        => "vault_fresh",
        "label"      => "Vigencia respecto a .env",
        "ok"         => $snap["vault_fresh"],
        "status"     => !$snap["vault_present"] ? "blocked" : ($snap["vault_fresh"] ? "ready" : "warning"),
        "detail"     => !$snap["vault_present"]
          ? "Compila el Vault de producción después de configurar .env."
          : ($snap["vault_fresh"] ? "Vault actualizado respecto a .env." : "El archivo .env fue modificado después de la última compilación del Vault."),
        "target_tab" => "config",
        "fix_action" => "config-build",
      ],
    ];

    // Etapa 4: Empaquetado y Despliegue
    $deployChecks = [
      [
        "key"        => "deploy_receiver",
        "label"      => "Receptor deploy.php sincronizado",
        "ok"         => $snap["deploy_php_exists"] && ($snap["deploy_token_matches"] || !$snap["deploy_token_valid"]),
        "status"     => !$snap["deploy_php_exists"] ? "blocked" : ($snap["deploy_token_matches"] ? "ready" : "warning"),
        "detail"     => !$snap["deploy_php_exists"]
          ? "Falta deploy.php en la raíz del proyecto. Ejecuta Sincronizar deploy.php."
          : ($snap["deploy_token_matches"] ? "deploy.php presente y sincronizado con DEPLOY_TOKEN." : "El token en deploy.php difiere de DEPLOY_TOKEN en .env."),
        "target_tab" => "config",
        "fix_action" => "sync-receiver",
      ],
      [
        "key"        => "package_zip",
        "label"      => "Paquete ZIP (dist/)",
        "ok"         => $snap["latest_zip"] !== null,
        "status"     => $snap["latest_zip"] !== null ? "ready" : "warning",
        "detail"     => $snap["latest_zip"] !== null
          ? "Paquete listo: " . $snap["latest_zip"] . " (" . round($snap["latest_zip_size"] / 1024, 1) . " KB)."
          : "Sin paquete ZIP previo en dist/. Usa Empaquetar ZIP para primer despliegue cPanel/FTP.",
        "target_tab" => "config",
        "fix_action" => "package",
      ],
      [
        "key"        => "remote_bridge",
        "label"      => "Puente remoto listo",
        "ok"         => !empty($snap["remote_status"]["configured"]),
        "status"     => !empty($snap["remote_status"]["configured"]) ? "ready" : "blocked",
        "detail"     => (string)($snap["remote_status"]["message"] ?? "Configura credenciales remotas en Config."),
        "target_tab" => "config",
        "fix_action" => null,
      ],
    ];

    if ($isFramework) {
      $fwNote = "Modo repositorio base (eber/framework): las compilaciones de /App solo corren en proyectos derivados.";
      return [
        [
          "id"      => "config",
          "order"   => 1,
          "label"   => "Configuración y Secretos",
          "status"  => self::aggregateStatus($cfgChecks),
          "summary" => $fwNote,
          "checks"  => $cfgChecks,
        ],
        [
          "id"      => "assets",
          "order"   => 2,
          "label"   => "Compilación de Assets (frame min)",
          "status"  => "blocked",
          "summary" => $fwNote,
          "checks"  => $assetsChecks,
        ],
        [
          "id"      => "vault",
          "order"   => 3,
          "label"   => "Compilación de Vault (config:build)",
          "status"  => "blocked",
          "summary" => $fwNote,
          "checks"  => $vaultChecks,
        ],
        [
          "id"      => "deploy",
          "order"   => 4,
          "label"   => "Empaquetado y Despliegue",
          "status"  => "blocked",
          "summary" => $fwNote,
          "checks"  => $deployChecks,
        ],
      ];
    }

    return [
      [
        "id"      => "config",
        "order"   => 1,
        "label"   => "Configuración y Secretos",
        "status"  => self::aggregateStatus($cfgChecks),
        "summary" => self::summarizeStage($cfgChecks, "Configuración y secretos listos."),
        "checks"  => $cfgChecks,
      ],
      [
        "id"      => "assets",
        "order"   => 2,
        "label"   => "Compilación de Assets (frame min)",
        "status"  => self::aggregateStatus($assetsChecks),
        "summary" => self::summarizeStage($assetsChecks, "Assets JIT, tema y manifiesto compilados."),
        "checks"  => $assetsChecks,
      ],
      [
        "id"      => "vault",
        "order"   => 3,
        "label"   => "Compilación de Vault (config:build)",
        "status"  => self::aggregateStatus($vaultChecks),
        "summary" => self::summarizeStage($vaultChecks, "Vault AEAD y configuración de producción vigentes."),
        "checks"  => $vaultChecks,
      ],
      [
        "id"      => "deploy",
        "order"   => 4,
        "label"   => "Empaquetado y Despliegue",
        "status"  => self::aggregateStatus($deployChecks),
        "summary" => self::summarizeStage($deployChecks, "Proyecto listo para empaquetar o desplegar."),
        "checks"  => $deployChecks,
      ],
    ];
  }

  /**
   * Evalúa los prerrequisitos de una acción puntual y devuelve los pasos faltantes estructurados.
   *
   * @param string               $action      Acción solicitada.
   * @param string               $root        Ruta raíz normalizada.
   * @param array<string, mixed> $snap        Instantánea del proyecto.
   * @param bool                 $isFramework Si es el repositorio del framework.
   * @return array<string, mixed>
   */
  private static function evaluateAction(string $action, string $root, array $snap, bool $isFramework): array
  {
    $blockedBy = [];
    $warnings = [];

    if ($action === "cache-clear") {
      return [
        "action"     => $action,
        "ready"      => true,
        "status"     => "ready",
        "blocked_by" => [],
        "warnings"   => [],
      ];
    }

    if ($isFramework) {
      return [
        "action"     => $action,
        "ready"      => false,
        "status"     => "blocked",
        "blocked_by" => [
          [
            "step"       => "framework_repo",
            "label"      => "Repositorio base eber/framework detectado",
            "detail"     => "Esta acción opera sobre /App y solo está disponible en proyectos derivados (no en el repositorio eber/framework).",
            "target_tab" => "config",
            "fix_action" => null,
          ],
        ],
        "warnings"   => [],
      ];
    }

    if ($action === "min" || $action === "theme-build" || $action === "routes-scan") {
      if ($action === "min" && !$snap["theme_up_to_date"] && $snap["theme_json_exists"]) {
        $warnings[] = "theme.json se sincronizará automáticamente hacia _configTheme.css durante frame min.";
      }
      return [
        "action"     => $action,
        "ready"      => true,
        "status"     => empty($warnings) ? "ready" : "warning",
        "blocked_by" => [],
        "warnings"   => $warnings,
      ];
    }

    // Prerrequisitos de config-build, package y deploy
    if (in_array($action, ["config-build", "package", "deploy"], true)) {
      if (!$snap["env_exists"]) {
        $blockedBy[] = [
          "step"       => "env_exists",
          "label"      => "Archivo .env inexistente",
          "detail"     => "Crea o guarda tu archivo .env en la pestaña Config antes de compilar producción.",
          "target_tab" => "config",
          "fix_action" => null,
        ];
      }
      if (!$snap["seed_valid"]) {
        $blockedBy[] = [
          "step"       => "seed_valid",
          "label"      => "SEED faltante o insegura (<16 caracteres)",
          "detail"     => "Genera y guarda una SEED criptográfica (mínimo 16 caracteres, recomendado 32+) en Config (.env).",
          "target_tab" => "config",
          "fix_action" => null,
        ];
      }
    }

    // Prerrequisitos de package y deploy: Assets + Vault compilados y vigentes
    if (in_array($action, ["package", "deploy"], true)) {
      if (!$snap["theme_css_exists"] || !$snap["min_css_exists"] || !$snap["min_js_exists"] || !$snap["manifest_exists"]) {
        $blockedBy[] = [
          "step"       => "assets_compiled",
          "label"      => "Assets sin compilar (frame min)",
          "detail"     => "Faltan artefactos en App/Public/Min/ o Cache/assets-manifest.php. Ejecuta frame min primero.",
          "target_tab" => "themes",
          "fix_action" => "min",
        ];
      } elseif (!$snap["theme_up_to_date"] || !$snap["min_css_fresh"] || !$snap["min_js_fresh"] || !$snap["manifest_fresh"]) {
        $blockedBy[] = [
          "step"       => "assets_stale",
          "label"      => "Assets desactualizados respecto a fuentes",
          "detail"     => "Hay cambios en CSS, JS, jsConfig.json o theme.json posteriores a la última compilación. Ejecuta frame min.",
          "target_tab" => "themes",
          "fix_action" => "min",
        ];
      }

      if (!$snap["vault_present"]) {
        $blockedBy[] = [
          "step"       => "vault_compiled",
          "label"      => "Vault de producción sin compilar (config:build)",
          "detail"     => "Faltan App/Config/secrets.vault.php, compiled.config.php o vault.key.php. Compila el Vault primero.",
          "target_tab" => "config",
          "fix_action" => "config-build",
        ];
      } elseif (!$snap["vault_fresh"]) {
        $blockedBy[] = [
          "step"       => "vault_stale",
          "label"      => "Vault desactualizado respecto a .env",
          "detail"     => "Modificaste .env o el perfil de producción después de compilar el Vault. Vuelve a ejecutar config:build.",
          "target_tab" => "config",
          "fix_action" => "config-build",
        ];
      }
    }

    // Prerrequisitos adicionales exclusivos de deploy
    if ($action === "deploy") {
      if (!$snap["deploy_url_valid"]) {
        $blockedBy[] = [
          "step"       => "deploy_url_valid",
          "label"      => "DEPLOY_URL inválida o ausente",
          "detail"     => (string)($snap["remote_status"]["message"] ?? "Configura DEPLOY_URL con HTTPS (o loopback en local) en Config (.env)."),
          "target_tab" => "config",
          "fix_action" => null,
        ];
      }
      if (!$snap["deploy_token_valid"]) {
        $blockedBy[] = [
          "step"       => "deploy_token_valid",
          "label"      => "DEPLOY_TOKEN faltante o menor a 16 caracteres",
          "detail"     => "Genera y guarda DEPLOY_TOKEN en Config (.env) antes de desplegar.",
          "target_tab" => "config",
          "fix_action" => null,
        ];
      }
      if (!$snap["deploy_php_exists"] || ($snap["deploy_token_valid"] && !$snap["deploy_token_matches"])) {
        $blockedBy[] = [
          "step"       => "deploy_receiver_synced",
          "label"      => $snap["deploy_php_exists"] ? "deploy.php desincronizado con DEPLOY_TOKEN" : "Receptor deploy.php inexistente",
          "detail"     => "Sincroniza deploy.php para alinear el token HMAC antes de ejecutar el despliegue.",
          "target_tab" => "config",
          "fix_action" => "sync-receiver",
        ];
      }
    }

    if (!$snap["app_url_valid"] && in_array($action, ["config-build", "package", "deploy"], true)) {
      $warnings[] = $snap["app_url_detail"];
    }

    $ready = empty($blockedBy);
    $status = !$ready ? "blocked" : (empty($warnings) ? "ready" : "warning");

    return [
      "action"     => $action,
      "ready"      => $ready,
      "status"     => $status,
      "blocked_by" => $blockedBy,
      "warnings"   => $warnings,
    ];
  }

  /**
   * Retorna el primer valor no vacío tras aplicar trim(), o cadena vacía si todos están vacíos.
   *
   * @param mixed ...$values Valores candidatos en orden de prioridad.
   * @return string
   */
  private static function firstNonEmpty(mixed ...$values): string
  {
    foreach ($values as $value) {
      $trimmed = trim((string)$value);
      if ($trimmed !== "") {
        return $trimmed;
      }
    }
    return "";
  }

  /**
   * Calcula el estado agregado de una etapa a partir de sus verificaciones.
   *
   * @param array<int, array<string, mixed>> $checks Lista de verificaciones.
   * @return string
   */
  private static function aggregateStatus(array $checks): string
  {
    $hasWarning = false;
    foreach ($checks as $check) {
      $st = $check["status"] ?? "ready";
      if ($st === "blocked") {
        return "blocked";
      }
      if ($st === "warning") {
        $hasWarning = true;
      }
    }
    return $hasWarning ? "warning" : "ready";
  }

  /**
   * Genera un resumen legible de una etapa según su primer fallo o advertencia.
   *
   * @param array<int, array<string, mixed>> $checks    Lista de verificaciones.
   * @param string                           $readyText Texto cuando todo está listo.
   * @return string
   */
  private static function summarizeStage(array $checks, string $readyText): string
  {
    foreach ($checks as $check) {
      if (($check["status"] ?? "") === "blocked") {
        return (string)($check["detail"] ?? $check["label"] ?? "Pendiente");
      }
    }
    foreach ($checks as $check) {
      if (($check["status"] ?? "") === "warning") {
        return (string)($check["detail"] ?? $check["label"] ?? "Con advertencias");
      }
    }
    return $readyText;
  }

  /**
   * Obtiene el mtime más reciente de archivos en un directorio recursivo (excluyendo Min/).
   *
   * @param string             $dir        Directorio base.
   * @param array<int, string> $extensions Extensiones a inspeccionar.
   * @return int
   */
  private static function latestFileMtime(string $dir, array $extensions = []): int
  {
    if (!is_dir($dir)) {
      return 0;
    }
    $latest = 0;
    try {
      $it = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
      );
      foreach ($it as $file) {
        if (!$file instanceof \SplFileInfo || !$file->isFile()) {
          continue;
        }
        $norm = str_replace("\\", "/", $file->getPathname());
        if (str_contains($norm, "/Min/")) {
          continue;
        }
        if (!empty($extensions)) {
          $ext = strtolower($file->getExtension());
          if (!in_array($ext, $extensions, true)) {
            continue;
          }
        }
        $mt = (int)$file->getMTime();
        if ($mt > $latest) {
          $latest = $mt;
        }
      }
    } catch (\Throwable $e) {
      return 0;
    }
    return $latest;
  }
}
