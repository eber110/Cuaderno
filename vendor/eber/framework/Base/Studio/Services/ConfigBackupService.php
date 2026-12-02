<?php

namespace Base\Studio\Services;

use Base\Module\Security\ConfigVault;

/**
 * Servicio de backups locales de configuración de producción y rollback en 1 clic.
 *
 * Los snapshots se almacenan únicamente en `backups/config/` del proyecto local
 * (gitignored y excluidos de cualquier paquete o despliegue hacia el servidor),
 * con cifrado AEAD para secretos y expiración automática de 30 días.
 */
class ConfigBackupService
{
  public const BACKUPS_REL = "backups/config";
  public const RETENTION_DAYS = 30;
  public const RETENTION_SECONDS = 2592000;
  public const BACKUP_ID_REGEX = "/^[0-9]{4}-[0-9]{2}-[0-9]{2}_[0-9]{2}-[0-9]{2}-[0-9]{2}_[a-f0-9]{6}$/";

  /**
   * Normaliza la ruta raíz del proyecto.
   *
   * @param string|null $basePath Ruta raíz opcional.
   * @return string
   */
  private static function resolveBasePath(?string $basePath = null): string
  {
    $raw = $basePath ?: (defined("ROOT_PATH") ? ROOT_PATH : getcwd());
    return rtrim(str_replace("\\", "/", (string)$raw), "/");
  }

  /**
   * Garantiza la existencia de `backups/config/` y `backups/.gitignore` en el proyecto local.
   *
   * @param string $root Ruta raíz normalizada.
   * @return string Ruta absoluta del directorio `backups/config`.
   */
  public static function ensureBackupDir(string $root): string
  {
    $rootNorm = self::resolveBasePath($root);
    $backupsRoot = $rootNorm . "/backups";
    $configDir = $rootNorm . "/" . self::BACKUPS_REL;

    if (!is_dir($configDir)) {
      @mkdir($configDir, 0755, true);
    }

    $gitignore = $backupsRoot . "/.gitignore";
    if (!is_file($gitignore) && is_dir($backupsRoot)) {
      @file_put_contents($gitignore, "*\n!.gitignore\n", LOCK_EX);
    }

    return $configDir;
  }

  /**
   * Obtiene una huella corta (12 hex) de la clave maestra del Vault actual.
   *
   * @param string|null $basePath Ruta raíz del proyecto.
   * @return string
   */
  public static function getKeyFingerprint(?string $basePath = null): string
  {
    $root = self::resolveBasePath($basePath);
    $masterKey = ConfigVault::resolveMasterKey($root);
    if ($masterKey === null || $masterKey === "") {
      return "";
    }
    return substr(hash("sha256", $masterKey), 0, 12);
  }

  /**
   * Normaliza un mapa de configuración según los tipos declarados en `ConfigSchema`.
   *
   * @param array<string, mixed> $raw Valores crudos.
   * @return array<string, mixed>
   */
  public static function normalizeValuesBySchema(array $raw): array
  {
    $normalized = [];
    foreach (ConfigSchema::getFields() as $spec) {
      $key = $spec["key"];
      $val = array_key_exists($key, $raw) ? $raw[$key] : $spec["default"];

      if ($spec["type"] === "bool") {
        $normalized[$key] = filter_var($val, FILTER_VALIDATE_BOOLEAN);
      } elseif ($spec["type"] === "int") {
        $normalized[$key] = is_numeric($val) ? (int)$val : (int)$spec["default"];
      } elseif ($spec["type"] === "list") {
        if (is_array($val)) {
          $normalized[$key] = array_values(array_filter(array_map(
            static fn(mixed $item): string => trim((string)$item),
            $val
          ), static fn(string $item): bool => $item !== ""));
        } else {
          $normalized[$key] = array_values(array_filter(array_map("trim", explode(",", (string)$val)), static fn(string $item): bool => $item !== ""));
        }
      } else {
        $normalized[$key] = (string)$val;
      }
    }

    $normalized["APP_ENV"] = "production";
    return $normalized;
  }

  /**
   * Calcula los nombres de claves modificadas entre dos perfiles sin exponer valores secretos.
   *
   * @param array<string, mixed> $previous Perfil previo.
   * @param array<string, mixed> $next     Perfil nuevo.
   * @return array<int, string>
   */
  public static function computeChangedKeys(array $previous, array $next): array
  {
    $prevNorm = self::normalizeValuesBySchema($previous);
    $nextNorm = self::normalizeValuesBySchema($next);
    $changed = [];

    foreach (ConfigSchema::getFields() as $spec) {
      $key = $spec["key"];
      if (($spec["storage"] ?? "") === "local_only" || $key === "DEPLOY_URL") {
        continue;
      }

      $a = $prevNorm[$key] ?? null;
      $b = $nextNorm[$key] ?? null;

      if (is_array($a) && is_array($b)) {
        if ($a !== $b) {
          $changed[] = $key;
        }
      } elseif ($a !== $b) {
        $changed[] = $key;
      }
    }

    return $changed;
  }

  /**
   * Elimina automáticamente los backups locales que excedan la vigencia de 30 días.
   *
   * @param string|null $basePath Ruta raíz del proyecto.
   * @param int|null    $now      Marca de tiempo Unix opcional (para pruebas deterministas).
   * @return int Cantidad de backups expirados eliminados.
   */
  public static function pruneExpired(?string $basePath = null, ?int $now = null): int
  {
    $root = self::resolveBasePath($basePath);
    $configDir = $root . "/" . self::BACKUPS_REL;
    if (!is_dir($configDir)) {
      return 0;
    }

    $currentTs = $now ?? time();
    $removed = 0;

    foreach (scandir($configDir) ?: [] as $entry) {
      if ($entry === "." || $entry === "..") {
        continue;
      }
      if (!preg_match(self::BACKUP_ID_REGEX, $entry)) {
        continue;
      }

      $entryDir = $configDir . "/" . $entry;
      if (!is_dir($entryDir)) {
        continue;
      }

      $manifestPath = $entryDir . "/manifest.json";
      $manifest = is_file($manifestPath)
        ? json_decode((string)@file_get_contents($manifestPath), true)
        : null;

      $createdTs = is_array($manifest) && isset($manifest["created_ts"])
        ? (int)$manifest["created_ts"]
        : (int)(@filemtime($entryDir) ?: $currentTs);
      $expiresTs = is_array($manifest) && isset($manifest["expires_ts"])
        ? (int)$manifest["expires_ts"]
        : ($createdTs + self::RETENTION_SECONDS);

      if ($currentTs >= $expiresTs || ($currentTs - $createdTs) > self::RETENTION_SECONDS) {
        self::removeDirRecursive($entryDir);
        $removed++;
      }
    }

    return $removed;
  }

  /**
   * Crea un backup local fechado en `backups/config/` con retención de 30 días.
   *
   * @param string|null          $basePath Ruta raíz del proyecto.
   * @param array<string, mixed> $options  Opciones: `source`, `remote_values`, `next_values`, `deduplicate`, `now`.
   * @return array<string, mixed>
   */
  public static function createBackup(?string $basePath = null, array $options = []): array
  {
    $root = self::resolveBasePath($basePath);
    $now = isset($options["now"]) ? (int)$options["now"] : time();
    $source = (string)($options["source"] ?? "local_pre_deploy");
    $deduplicate = array_key_exists("deduplicate", $options) ? (bool)$options["deduplicate"] : true;
    $hasRemoteValues = is_array($options["remote_values"] ?? null);
    $remoteValues = $hasRemoteValues ? $options["remote_values"] : null;
    $nextValues = is_array($options["next_values"] ?? null) ? $options["next_values"] : null;

    self::pruneExpired($root, $now);
    $backupsDir = self::ensureBackupDir($root);

    $localProfile = EnvConfigService::readProfile("production", $root);
    $snapshotProfile = $remoteValues !== null
      ? self::normalizeValuesBySchema(array_merge($localProfile, $remoteValues))
      : self::normalizeValuesBySchema($localProfile);

    $compiledSrc = $root . "/" . ConfigVault::COMPILED_CONFIG_REL;
    $vaultSrc = $root . "/" . ConfigVault::SECRETS_VAULT_REL;
    $masterKey = ConfigVault::resolveMasterKey($root);
    $keyFingerprint = $masterKey !== null ? substr(hash("sha256", $masterKey), 0, 12) : "";

    $compiledSha = is_file($compiledSrc) ? (string)@hash_file("sha256", $compiledSrc) : "";
    $vaultSha = is_file($vaultSrc) ? (string)@hash_file("sha256", $vaultSrc) : "";

    $copyLocalArtifacts = false;
    if ($remoteValues === null) {
      $copyLocalArtifacts = is_file($compiledSrc) || is_file($vaultSrc);
    } elseif (is_file($compiledSrc) && is_file($vaultSrc)) {
      $diffs = self::computeChangedKeys($localProfile, $snapshotProfile);
      $copyLocalArtifacts = empty($diffs);
    }

    $hashInput = $snapshotProfile;
    ksort($hashInput);
    $contentSha = hash("sha256", json_encode([
      "profile"         => $hashInput,
      "compiled_sha256" => $copyLocalArtifacts ? $compiledSha : "",
      "vault_sha256"    => $copyLocalArtifacts ? $vaultSha : "",
      "key_fingerprint" => $keyFingerprint,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    $existing = self::readAllManifests($backupsDir, $now, $keyFingerprint);
    if ($deduplicate && !empty($existing)) {
      $latest = $existing[0];
      if (($latest["content_sha256"] ?? "") !== "" && hash_equals((string)$latest["content_sha256"], $contentSha)) {
        return [
          "success" => true,
          "created" => false,
          "skipped" => true,
          "message" => "Sin cambios de configuración respecto al último backup local (" . $latest["id"] . ").",
          "backup"  => $latest,
        ];
      }
    }

    $changedKeys = [];
    if ($nextValues !== null) {
      $changedKeys = self::computeChangedKeys($snapshotProfile, $nextValues);
    } elseif (!empty($existing)) {
      $prevLoaded = self::loadBackupValues((string)$existing[0]["id"], $root);
      if (!empty($prevLoaded["success"]) && is_array($prevLoaded["values"] ?? null)) {
        $changedKeys = self::computeChangedKeys($prevLoaded["values"], $snapshotProfile);
      }
    }

    $id = date("Y-m-d_H-i-s", $now) . "_" . bin2hex(random_bytes(3));
    $targetDir = $backupsDir . "/" . $id;
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
      return [
        "success" => false,
        "created" => false,
        "skipped" => false,
        "message" => "No se pudo crear el directorio del backup local en backups/config/.",
      ];
    }

    $hasCompiled = false;
    $hasVault = false;
    $hasProfileVault = false;
    $sizeBytes = 0;

    if ($copyLocalArtifacts) {
      if (is_file($compiledSrc) && @copy($compiledSrc, $targetDir . "/compiled.config.php")) {
        $hasCompiled = true;
        $sizeBytes += (int)@filesize($targetDir . "/compiled.config.php");
      }
      if (is_file($vaultSrc) && @copy($vaultSrc, $targetDir . "/secrets.vault.php")) {
        $hasVault = true;
        $sizeBytes += (int)@filesize($targetDir . "/secrets.vault.php");
        @chmod($targetDir . "/secrets.vault.php", 0600);
      }
    }

    if ($masterKey !== null) {
      $envelope = ConfigVault::encrypt($snapshotProfile, $masterKey);
      $profileVaultPhp = "<?php\n\n"
        . "if (!defined('ROOT_PATH')) {\n  exit;\n}\n\n"
        . "/**\n * Snapshot cifrado AEAD del perfil de producción (solo backup local).\n */\n"
        . "return " . var_export($envelope, true) . ";\n";
      if (@file_put_contents($targetDir . "/profile.vault.php", $profileVaultPhp, LOCK_EX) !== false) {
        $hasProfileVault = true;
        $sizeBytes += (int)@filesize($targetDir . "/profile.vault.php");
        @chmod($targetDir . "/profile.vault.php", 0600);
      }
    } else {
      $publicOnly = [];
      foreach (ConfigSchema::getFields() as $spec) {
        $k = $spec["key"];
        if (($spec["storage"] ?? "") === "compiled" && array_key_exists($k, $snapshotProfile)) {
          $publicOnly[$k] = $snapshotProfile[$k];
        }
      }
      $publicJson = json_encode($publicOnly, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
      if (@file_put_contents($targetDir . "/profile.public.json", $publicJson, LOCK_EX) !== false) {
        $sizeBytes += strlen($publicJson);
      }
    }

    $expiresTs = $now + self::RETENTION_SECONDS;
    $manifest = [
      "id"                => $id,
      "created_at"        => date("c", $now),
      "created_ts"        => $now,
      "expires_at"        => date("c", $expiresTs),
      "expires_ts"        => $expiresTs,
      "retention_days"    => self::RETENTION_DAYS,
      "source"            => $source,
      "changed_keys"      => array_values($changedKeys),
      "compiled_sha256"   => $hasCompiled ? $compiledSha : "",
      "vault_sha256"      => $hasVault ? $vaultSha : "",
      "content_sha256"    => $contentSha,
      "key_fingerprint"   => $keyFingerprint,
      "has_compiled"      => $hasCompiled,
      "has_vault"         => $hasVault,
      "has_profile_vault" => $hasProfileVault,
      "size_bytes"        => $sizeBytes,
    ];

    $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    if (@file_put_contents($targetDir . "/manifest.json", $manifestJson, LOCK_EX) === false) {
      self::removeDirRecursive($targetDir);
      return [
        "success" => false,
        "created" => false,
        "skipped" => false,
        "message" => "No se pudo escribir el manifiesto del backup local.",
      ];
    }

    $manifest["days_left"] = self::RETENTION_DAYS;
    $manifest["key_compatible"] = true;

    return [
      "success" => true,
      "created" => true,
      "skipped" => false,
      "message" => "Backup local creado: {$id} (válido por " . self::RETENTION_DAYS . " días).",
      "backup"  => $manifest,
    ];
  }

  /**
   * Crea automáticamente un backup previo a un despliegue de configuración,
   * intentando capturar primero la configuración activa en producción (`config_pull`).
   *
   * @param string|null               $basePath   Ruta raíz del proyecto.
   * @param array<string, mixed>|null $nextValues Valores nuevos que se van a desplegar.
   * @return array<string, mixed>
   */
  public static function createPreDeployBackup(?string $basePath = null, ?array $nextValues = null): array
  {
    $root = self::resolveBasePath($basePath);
    $remoteValues = null;
    $source = "local_pre_deploy";

    $remoteStatus = RemoteBridgeService::getStatus($root);
    if (!empty($remoteStatus["configured"])) {
      $pullRes = RemoteBridgeService::sendAction("config_pull", [], $root, 4);
      if (!empty($pullRes["success"]) && is_array($pullRes["values"] ?? null)) {
        $remoteValues = $pullRes["values"];
        $source = "remote_pre_deploy";
      }
    }

    return self::createBackup($root, [
      "source"        => $source,
      "remote_values" => $remoteValues,
      "next_values"   => $nextValues,
      "deduplicate"   => true,
    ]);
  }

  /**
   * Lista los backups locales vigentes ordenados del más reciente al más antiguo.
   *
   * @param string|null $basePath Ruta raíz del proyecto.
   * @param int|null    $now      Marca de tiempo Unix opcional (para pruebas deterministas).
   * @return array<string, mixed>
   */
  public static function listBackups(?string $basePath = null, ?int $now = null): array
  {
    $root = self::resolveBasePath($basePath);
    $currentTs = $now ?? time();
    $pruned = self::pruneExpired($root, $currentTs);
    $backupsDir = $root . "/" . self::BACKUPS_REL;
    $currentFp = self::getKeyFingerprint($root);

    $list = self::readAllManifests($backupsDir, $currentTs, $currentFp);

    return [
      "success"        => true,
      "pruned"         => $pruned,
      "retention_days" => self::RETENTION_DAYS,
      "backups"        => $list,
    ];
  }

  /**
   * Lee y descifra los valores de configuración de un backup local específico.
   *
   * @param string      $backupId Identificador de carpeta del backup.
   * @param string|null $basePath Ruta raíz del proyecto.
   * @return array<string, mixed>
   */
  public static function loadBackupValues(string $backupId, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    if (!self::isValidBackupId($backupId)) {
      return ["success" => false, "message" => "Identificador de backup inválido."];
    }

    $entryDir = $root . "/" . self::BACKUPS_REL . "/" . $backupId;
    $manifestPath = $entryDir . "/manifest.json";
    if (!is_dir($entryDir) || !is_file($manifestPath)) {
      return ["success" => false, "message" => "El backup solicitado no existe o ya expiró."];
    }

    $manifest = json_decode((string)@file_get_contents($manifestPath), true);
    if (!is_array($manifest)) {
      return ["success" => false, "message" => "Manifiesto de backup corrupto."];
    }

    $masterKey = ConfigVault::resolveMasterKey($root);
    $currentFp = $masterKey !== null ? substr(hash("sha256", $masterKey), 0, 12) : "";
    $backupFp = (string)($manifest["key_fingerprint"] ?? "");

    if ($backupFp !== "" && $currentFp !== "" && !hash_equals($currentFp, $backupFp)) {
      return [
        "success" => false,
        "message" => "La clave maestra del Vault fue rotada desde este backup ({$backupFp} vs {$currentFp}) y no puede descifrarse.",
      ];
    }

    if (!defined("ROOT_PATH")) {
      define("ROOT_PATH", $root);
    }

    $rawValues = [];
    $profileVaultPath = $entryDir . "/profile.vault.php";
    $compiledPath = $entryDir . "/compiled.config.php";
    $secretsVaultPath = $entryDir . "/secrets.vault.php";
    $publicJsonPath = $entryDir . "/profile.public.json";

    try {
      if (is_file($profileVaultPath)) {
        if ($masterKey === null) {
          return ["success" => false, "message" => "Falta App/Safety/vault.key.php para descifrar el backup."];
        }
        $envelope = require $profileVaultPath;
        if (!is_array($envelope)) {
          return ["success" => false, "message" => "El archivo profile.vault.php del backup es inválido."];
        }
        $rawValues = ConfigVault::decrypt($envelope, $masterKey);
      } else {
        if (is_file($compiledPath)) {
          $compiled = require $compiledPath;
          if (is_array($compiled)) {
            $rawValues = array_merge(
              $rawValues,
              is_array($compiled["env"] ?? null) ? $compiled["env"] : [],
              is_array($compiled["constants"] ?? null) ? $compiled["constants"] : []
            );
          }
        }
        if (is_file($secretsVaultPath)) {
          if ($masterKey === null) {
            return ["success" => false, "message" => "Falta App/Safety/vault.key.php para descifrar secrets.vault.php del backup."];
          }
          $envelope = require $secretsVaultPath;
          if (is_array($envelope)) {
            $rawValues = array_merge($rawValues, ConfigVault::decrypt($envelope, $masterKey));
          }
        }
        if (empty($rawValues) && is_file($publicJsonPath)) {
          $pub = json_decode((string)@file_get_contents($publicJsonPath), true);
          if (is_array($pub)) {
            $rawValues = $pub;
          }
        }
      }
    } catch (\Throwable $e) {
      return [
        "success" => false,
        "message" => "No se pudo descifrar el backup ({$backupId}): " . $e->getMessage(),
      ];
    }

    if (empty($rawValues)) {
      return ["success" => false, "message" => "El backup no contiene valores restaurables."];
    }

    $baseLocal = EnvConfigService::readProfile("production", $root);
    $merged = self::normalizeValuesBySchema(array_merge($baseLocal, $rawValues));

    return [
      "success" => true,
      "backup"  => $manifest,
      "values"  => $merged,
    ];
  }

  /**
   * Restaura un backup local hacia el perfil de Producción + Vault compilado
   * y opcionalmente despliega esa configuración hacia el servidor remoto.
   *
   * @param string      $backupId       Identificador del backup a restaurar.
   * @param bool        $deployToRemote Si true, ejecuta inmediatamente `frame deploy --config`.
   * @param string|null $basePath       Ruta raíz del proyecto.
   * @return array<string, mixed>
   */
  public static function restoreBackup(string $backupId, bool $deployToRemote = false, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $loaded = self::loadBackupValues($backupId, $root);
    if (empty($loaded["success"])) {
      return $loaded;
    }

    $restoredValues = $loaded["values"];

    // Guardar snapshot de seguridad del estado actual antes de sobreescribir
    $preRollback = self::createBackup($root, [
      "source"      => "pre_rollback",
      "next_values" => $restoredValues,
      "deduplicate" => false,
    ]);

    $saveRes = EnvConfigService::saveProfile("production", $restoredValues, $root);
    if (empty($saveRes["success"])) {
      return [
        "success" => false,
        "message" => (string)($saveRes["message"] ?? "No se pudo restaurar el borrador de producción."),
      ];
    }

    $compileRes = ConfigCompilerService::compile($root, $restoredValues, false);
    if (empty($compileRes["success"])) {
      return [
        "success" => false,
        "message" => (string)($compileRes["message"] ?? "No se pudo recompilar el Vault tras restaurar el backup."),
      ];
    }

    if (function_exists("opcache_invalidate")) {
      @opcache_invalidate($root . "/" . ConfigVault::COMPILED_CONFIG_REL, true);
      @opcache_invalidate($root . "/" . ConfigVault::SECRETS_VAULT_REL, true);
    }

    $deployRes = null;
    if ($deployToRemote) {
      $deployRes = DeployStudioService::runDeploy(true, false, $root, true);
      if (empty($deployRes["success"])) {
        return [
          "success"             => false,
          "restored_local"      => true,
          "restored_id"         => $backupId,
          "pre_rollback_backup" => $preRollback["backup"] ?? null,
          "deploy"              => $deployRes,
          "message"             => "Backup restaurado localmente, pero falló el despliegue a producción: " . ($deployRes["message"] ?? "error"),
          "output"              => $deployRes["output"] ?? "",
          "status"              => ConfigCompilerService::getStatus($root),
          "backups"             => self::listBackups($root)["backups"],
          "readiness"           => WorkflowReadinessService::getStatus($root),
        ];
      }
    }

    return [
      "success"             => true,
      "restored_id"         => $backupId,
      "pre_rollback_backup" => $preRollback["backup"] ?? null,
      "deploy"              => $deployRes,
      "message"             => $deployToRemote
        ? "Rollback completado: backup {$backupId} restaurado y desplegado a producción."
        : "Backup {$backupId} restaurado en local y Vault recompilado.",
      "output"              => is_array($deployRes) ? ($deployRes["output"] ?? "") : "",
      "status"              => ConfigCompilerService::getStatus($root),
      "backups"             => self::listBackups($root)["backups"],
      "readiness"           => WorkflowReadinessService::getStatus($root),
    ];
  }

  /**
   * Elimina manualmente un backup local específico.
   *
   * @param string      $backupId Identificador del backup.
   * @param string|null $basePath Ruta raíz del proyecto.
   * @return array<string, mixed>
   */
  public static function deleteBackup(string $backupId, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    if (!self::isValidBackupId($backupId)) {
      return ["success" => false, "message" => "Identificador de backup inválido."];
    }

    $entryDir = $root . "/" . self::BACKUPS_REL . "/" . $backupId;
    if (!is_dir($entryDir)) {
      return ["success" => false, "message" => "El backup indicado no existe."];
    }

    self::removeDirRecursive($entryDir);

    return [
      "success" => true,
      "message" => "Backup {$backupId} eliminado localmente.",
      "backups" => self::listBackups($root)["backups"],
    ];
  }

  /**
   * Valida estrictamente el formato del ID de backup para impedir path traversal.
   */
  public static function isValidBackupId(string $backupId): bool
  {
    return preg_match(self::BACKUP_ID_REGEX, $backupId) === 1;
  }

  /**
   * Lee y ordena todos los manifiestos presentes en `backups/config/`.
   *
   * @return array<int, array<string, mixed>>
   */
  private static function readAllManifests(string $backupsDir, int $currentTs, string $currentFp): array
  {
    if (!is_dir($backupsDir)) {
      return [];
    }

    $list = [];
    foreach (scandir($backupsDir) ?: [] as $entry) {
      if ($entry === "." || $entry === ".." || !self::isValidBackupId($entry)) {
        continue;
      }
      $manifestPath = $backupsDir . "/" . $entry . "/manifest.json";
      if (!is_file($manifestPath)) {
        continue;
      }
      $decoded = json_decode((string)@file_get_contents($manifestPath), true);
      if (!is_array($decoded)) {
        continue;
      }
      $expiresTs = (int)($decoded["expires_ts"] ?? ($currentTs + self::RETENTION_SECONDS));
      $fp = (string)($decoded["key_fingerprint"] ?? "");
      $decoded["days_left"] = max(0, (int)ceil(($expiresTs - $currentTs) / 86400));
      $decoded["key_compatible"] = ($fp === "" || $currentFp === "" || hash_equals($currentFp, $fp));
      $list[] = $decoded;
    }

    usort($list, static function (array $a, array $b): int {
      $cmp = ((int)($b["created_ts"] ?? 0)) <=> ((int)($a["created_ts"] ?? 0));
      if ($cmp !== 0) {
        return $cmp;
      }
      return strcmp((string)($b["id"] ?? ""), (string)($a["id"] ?? ""));
    });

    return $list;
  }

  /**
   * Elimina recursivamente un directorio de backup local.
   */
  private static function removeDirRecursive(string $dir): void
  {
    if (is_file($dir) || is_link($dir)) {
      @unlink($dir);
      return;
    }
    if (!is_dir($dir)) {
      return;
    }
    foreach (scandir($dir) ?: [] as $item) {
      if ($item === "." || $item === "..") {
        continue;
      }
      self::removeDirRecursive($dir . "/" . $item);
    }
    @rmdir($dir);
  }
}
