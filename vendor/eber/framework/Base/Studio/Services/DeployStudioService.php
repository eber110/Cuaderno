<?php

namespace Base\Studio\Services;

use Base\Module\PhpCliResolver;
use Base\Module\Session;
use Base\ScriptComposer\FrameworkGuard;

/**
 * Servicio de Frame Studio para ejecutar `frame remote:sync-receiver` y `frame deploy`
 * directamente desde el panel web sin salir a la terminal.
 */
class DeployStudioService
{
  private static function resolveBasePath(?string $basePath): string
  {
    $raw = $basePath ?: (defined('ROOT_PATH') ? ROOT_PATH : getcwd());
    return rtrim(str_replace('\\', '/', (string)$raw), '/');
  }

  private static function resolveCliScript(string $root, string $filename): ?string
  {
    $candidates = [
      $root . '/vendor/eber/framework/Base/ScriptComposer/' . $filename,
      dirname(__DIR__, 2) . '/ScriptComposer/' . $filename,
    ];
    foreach ($candidates as $cand) {
      if (is_file($cand)) {
        return $cand;
      }
    }
    return null;
  }

  private static function stripAnsi(string $text): string
  {
    return (string)preg_replace('/\x1B\[[0-9;]*[A-Za-z]/', '', $text);
  }

  /**
   * Devuelve el estado del receptor y las credenciales remotas para los botones de Studio.
   *
   * @return array<string, mixed>
   */
  public static function getStatus(?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $isFramework = class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root);

    return [
      'success'               => true,
      'is_framework_repo'     => $isFramework,
      'local_receiver_exists' => is_file($root . '/deploy.php'),
      'remote_status'         => RemoteBridgeService::getStatus($root),
    ];
  }

  /**
   * Ejecuta `remote:sync-receiver` (regenera deploy.php local y opcionalmente envía `receiver_update`).
   *
   * @return array<string, mixed>
   */
  public static function syncReceiver(bool $pushRemote = true, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    if (class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root)) {
      return [
        'success'                   => false,
        'local_synced'              => false,
        'remote_updated'            => false,
        'needs_manual_first_upload' => false,
        'message'                   => 'Esta acción solo está disponible en proyectos derivados (no en el repositorio eber/framework).',
      ];
    }

    $remoteStatus = RemoteBridgeService::getStatus($root);
    if ($pushRemote && empty($remoteStatus['configured'])) {
      return [
        'success'                   => false,
        'local_synced'              => false,
        'remote_updated'            => false,
        'needs_manual_first_upload' => false,
        'message'                   => (string)($remoteStatus['message'] ?? 'Configura DEPLOY_URL, DEPLOY_TOKEN y SEED primero.'),
      ];
    }

    $remoteCliPath = self::resolveCliScript($root, 'RemoteCli.php');
    if ($remoteCliPath === null) {
      return [
        'success'                   => false,
        'local_synced'              => false,
        'remote_updated'            => false,
        'needs_manual_first_upload' => false,
        'message'                   => 'No se encontró Base/ScriptComposer/RemoteCli.php.',
      ];
    }

    if (class_exists(Session::class)) {
      Session::safeClose();
    }

    $phpCli = PhpCliResolver::resolve($root);
    $cmd = [$phpCli, $remoteCliPath, 'remote:sync-receiver'];
    if ($pushRemote) {
      $cmd[] = '--push';
      if (!empty($remoteStatus['is_local_http'])) {
        $cmd[] = '--allow-insecure-http';
      }
    }

    $exec = self::runProcess($cmd, $root, "yes\n");
    $cleanOutput = trim(self::stripAnsi($exec['output']));
    $code = $exec['code'];

    if ($code === 0) {
      return [
        'success'                   => true,
        'local_synced'              => true,
        'remote_updated'            => $pushRemote,
        'needs_manual_first_upload' => false,
        'message'                   => $pushRemote
          ? 'deploy.php regenerado localmente y actualizado en producción.'
          : 'deploy.php regenerado localmente conservando DEPLOY_TOKEN.',
        'output'                    => $cleanOutput,
      ];
    }

    if ($code === 2 || str_contains($cleanOutput, 'receiver_update')) {
      return [
        'success'                   => false,
        'local_synced'              => true,
        'remote_updated'            => false,
        'needs_manual_first_upload' => true,
        'message'                   => 'deploy.php local fue regenerado, pero el de producción es anterior a receiver_update. Súbelo una única vez por cPanel/FTP para activar futuras auto-actualizaciones desde aquí.',
        'output'                    => $cleanOutput,
      ];
    }

    return [
      'success'                   => false,
      'local_synced'              => false,
      'remote_updated'            => false,
      'needs_manual_first_upload' => false,
      'message'                   => 'Error ejecutando sync-receiver (código ' . $code . ').',
      'output'                    => $cleanOutput,
    ];
  }

  /**
   * Ejecuta `frame deploy` directamente desde Frame Studio hacia producción.
   *
   * @return array<string, mixed>
   */
  public static function runDeploy(
    bool $includeConfig = false,
    bool $includeVendor = false,
    ?string $basePath = null,
    bool $skipBackup = false
  ): array {
    $root = self::resolveBasePath($basePath);
    if (class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root)) {
      return [
        'success' => false,
        'message' => 'Esta acción solo está disponible en proyectos derivados (no en el repositorio eber/framework).',
      ];
    }

    $remoteStatus = RemoteBridgeService::getStatus($root);
    if (empty($remoteStatus['configured'])) {
      return [
        'success' => false,
        'message' => (string)($remoteStatus['message'] ?? 'Configura DEPLOY_URL, DEPLOY_TOKEN y SEED primero.'),
      ];
    }

    $deployPkgPath = self::resolveCliScript($root, 'DeployPackage.php');
    if ($deployPkgPath === null) {
      return [
        'success' => false,
        'message' => 'No se encontró Base/ScriptComposer/DeployPackage.php.',
      ];
    }

    if (class_exists(Session::class)) {
      Session::safeClose();
    }

    $backupRes = null;
    if ($includeConfig && !$skipBackup) {
      $nextValues = EnvConfigService::readProfile('production', $root);
      $backupRes = ConfigBackupService::createPreDeployBackup($root, $nextValues);
    }

    $phpCli = PhpCliResolver::resolve($root);
    $cmd = [$phpCli, $deployPkgPath, 'deploy'];
    if ($includeConfig) {
      $cmd[] = '--config';
      if ($skipBackup || ($backupRes !== null)) {
        $cmd[] = '--no-config-backup';
      }
    }
    if ($includeVendor) {
      $cmd[] = '--all';
    }
    if (!empty($remoteStatus['is_local_http'])) {
      $cmd[] = '--allow-insecure-http';
    }

    $exec = self::runProcess($cmd, $root, "yes\n");
    $cleanOutput = trim(self::stripAnsi($exec['output']));
    $ok = ($exec['code'] === 0);

    $result = [
      'success' => $ok,
      'message' => $ok
        ? 'Despliegue hacia producción completado con éxito.'
        : 'Falló el despliegue hacia producción (código ' . $exec['code'] . ').',
      'output'  => $cleanOutput,
    ];

    if ($includeConfig) {
      $result['backup'] = $backupRes;
      $result['backups'] = ConfigBackupService::listBackups($root)['backups'];
    }

    return $result;
  }

  /**
   * Ejecuta un comando CLI en subproceso controlado pasando confirmación por STDIN.
   *
   * @param array<int, string> $cmd
   * @return array{code: int, output: string}
   */
  private static function runProcess(array $cmd, string $cwd, string $stdinData): array
  {
    if (function_exists('set_time_limit')) {
      @set_time_limit(0);
    }

    $proc = @proc_open(
      $cmd,
      [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
      $pipes,
      $cwd
    );

    if (!is_resource($proc)) {
      $attempted = (string)($cmd[0] ?? 'php');
      return [
        'code'   => 1,
        'output' => "No se pudo iniciar el subproceso CLI (binario intentado: {$attempted}). "
          . "Si tu entorno usa una ruta personalizada de PHP, define PHP_CLI_BINARY en .env.",
      ];
    }

    fwrite($pipes[0], $stdinData);
    fclose($pipes[0]);

    $stdout = (string)stream_get_contents($pipes[1]);
    $stderr = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    $code = proc_close($proc);
    $combined = trim($stdout . ($stderr !== '' ? "\n" . $stderr : ''));

    return ['code' => (int)$code, 'output' => $combined];
  }
}
