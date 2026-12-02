<?php

namespace Base\Studio\Controllers;

use Base\Control\Control;
use Base\Studio\Services\ConfigBackupService;
use Base\Studio\Services\ConfigCompilerService;
use Base\Studio\Services\ConfigSchema;
use Base\Studio\Services\EnvConfigService;
use Base\Studio\Services\RemoteBridgeService;
use Base\Studio\Services\WorkflowReadinessService;
use Base\Studio\StudioKernel;

/**
 * Controlador de Frame Studio para gestión visual de .env, constantes seguras y compilación al Vault.
 */
class ConfigController extends Control
{
  /**
   * Devuelve esquema de configuración, ambos perfiles (local/production) y estado del Vault.
   */
  public function state(): void
  {
    if (!StudioKernel::guardRequest($this, false)) {
      return;
    }

    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $this->json([
      'success' => true,
      'sections' => ConfigSchema::getSections(),
      'fields' => ConfigSchema::getFields(),
      'profiles' => [
        'local' => EnvConfigService::readProfile('local', $basePath),
        'production' => EnvConfigService::readProfile('production', $basePath),
      ],
      'status' => ConfigCompilerService::getStatus($basePath),
    ]);
  }

  /**
   * Guarda un perfil ('local' o 'production') y opcionalmente compila para producción.
   */
  public function save(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput();
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $profile = (($data['profile'] ?? 'local') === 'production') ? 'production' : 'local';
    $values = is_array($data['values'] ?? null) ? $data['values'] : [];
    $compileAfter = !empty($data['compile']);

    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $result = EnvConfigService::saveProfile($profile, $values, $basePath);
    if (empty($result['success'])) {
      $this->json($result, 422);
      return;
    }

    if ($compileAfter && $profile === 'production') {
      $result['compile'] = ConfigCompilerService::compile($basePath);
    }
    $result['status'] = ConfigCompilerService::getStatus($basePath);
    $result['readiness'] = WorkflowReadinessService::getStatus($basePath);

    $this->json($result);
  }

  /**
   * Genera un SEED o DEPLOY_TOKEN criptográfico seguro.
   */
  public function generateKey(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput(null, true) ?? [];
    $type = strtolower((string)($data['type'] ?? 'seed'));
    $key = EnvConfigService::generateCryptoKey($type);

    $this->json([
      'success' => true,
      'type' => $type,
      'key' => $key,
    ]);
  }

  /**
   * Prueba la conexión PDO con los parámetros enviados desde Studio.
   */
  public function testDatabase(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput();
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $res = EnvConfigService::testDatabaseConnection($data, $basePath);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Compila compiled.config.php y secrets.vault.php para producción.
   */
  public function compileProduction(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput(null, true) ?? [];
    $override = is_array($data['values'] ?? null) ? $data['values'] : null;
    $rotateKey = !empty($data['rotateKey']);

    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $res = ConfigCompilerService::compile($basePath, $override, $rotateKey);
    $res['status'] = ConfigCompilerService::getStatus($basePath);
    $res['readiness'] = WorkflowReadinessService::getStatus($basePath);

    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Consulta en vivo la configuración y estado del Vault activos en producción (`config_pull`).
   */
  public function pullRemote(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $this->jsonInput(null, true);
    $basePath = WorkflowReadinessService::resolveBasePath();
    $remoteStatus = RemoteBridgeService::getStatus($basePath);
    if (empty($remoteStatus['configured'])) {
      $this->json([
        'success'        => false,
        'not_configured' => true,
        'message'        => (string)($remoteStatus['message'] ?? 'Configura DEPLOY_URL, DEPLOY_TOKEN y SEED para leer desde producción.'),
      ]);
      return;
    }

    $res = RemoteBridgeService::sendAction('config_pull', [], $basePath, 5);
    if (empty($res['success'])) {
      $httpCode = (int)($res['http_code'] ?? 0);
      $errMsg = (string)($res['error'] ?? 'No se pudo consultar la configuración en producción.');
      if ($httpCode === 400 && (str_contains($errMsg, 'no reconocida') || str_contains($errMsg, 'config_pull'))) {
        $this->json([
          'success'             => false,
          'needs_receiver_sync' => true,
          'message'             => 'Tu deploy.php en producción es anterior a config_pull. Ejecuta Sync deploy.php (--push) una vez para habilitar lectura remota.',
        ]);
        return;
      }

      $this->json([
        'success' => false,
        'message' => $errMsg,
      ]);
      return;
    }

    $remoteRaw = is_array($res['values'] ?? null) ? $res['values'] : [];
    $localProd = EnvConfigService::readProfile('production', $basePath);
    $remoteTyped = ConfigBackupService::normalizeValuesBySchema($remoteRaw);
    $diffKeys = ConfigBackupService::computeChangedKeys($remoteTyped, $localProd);

    $remoteFp = (string)($res['key_fingerprint'] ?? '');
    $localFp = ConfigBackupService::getKeyFingerprint($basePath);
    $keyMatches = ($remoteFp === '' || $localFp === '' || hash_equals($localFp, $remoteFp));
    $draftExists = is_file($basePath . '/' . EnvConfigService::PRODUCTION_DRAFT_REL);

    $this->json([
      'success'               => true,
      'source'                => (string)($res['source'] ?? 'none'),
      'generated_at'          => $res['generated_at'] ?? null,
      'cipher'                => $res['cipher'] ?? null,
      'key_fingerprint'       => $remoteFp,
      'local_key_fingerprint' => $localFp,
      'key_matches'           => $keyMatches,
      'compiled_exists'       => !empty($res['compiled_exists']),
      'vault_exists'          => !empty($res['vault_exists']),
      'draft_exists'          => $draftExists,
      'diff_keys'             => $diffKeys,
      'in_sync'               => empty($diffKeys),
      'values'                => $remoteTyped,
    ]);
  }

  /**
   * Lista los backups locales de configuración vigentes (máximo 30 días) y purga expirados.
   */
  public function listBackups(): void
  {
    if (!StudioKernel::guardRequest($this, false)) {
      return;
    }

    $basePath = WorkflowReadinessService::resolveBasePath();
    $this->json(ConfigBackupService::listBackups($basePath));
  }

  /**
   * Descifra y devuelve los valores de un backup local para previsualizarlos en el editor.
   */
  public function loadBackup(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput();
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $backupId = trim((string)($data['id'] ?? ''));
    $basePath = WorkflowReadinessService::resolveBasePath();
    $res = ConfigBackupService::loadBackupValues($backupId, $basePath);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Restaura un backup local hacia Producción + Vault y opcionalmente despliega a producción.
   */
  public function rollbackBackup(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput();
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $backupId = trim((string)($data['id'] ?? ''));
    $deploy = !empty($data['deploy']);
    $basePath = WorkflowReadinessService::resolveBasePath();
    $res = ConfigBackupService::restoreBackup($backupId, $deploy, $basePath);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Elimina manualmente un backup local específico.
   */
  public function deleteBackup(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput();
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $backupId = trim((string)($data['id'] ?? ''));
    $basePath = WorkflowReadinessService::resolveBasePath();
    $res = ConfigBackupService::deleteBackup($backupId, $basePath);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }
}
