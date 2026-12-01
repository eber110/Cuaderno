<?php

namespace Base\Studio\Controllers;

use Base\Control\Control;
use Base\Module\Security\PhpRuntimeHardener;
use Base\Studio\Services\DeployStudioService;
use Base\Studio\StudioKernel;

/**
 * Controlador de Frame Studio para sincronizar `deploy.php` y ejecutar `frame deploy` desde la UI.
 */
class DeployController extends Control
{
  /**
   * Devuelve el estado del receptor local y credenciales remotas.
   */
  public function status(): void
  {
    if (!StudioKernel::guardRequest($this, false)) {
      return;
    }

    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $this->json(DeployStudioService::getStatus($basePath));
  }

  /**
   * Ejecuta `remote:sync-receiver [--push]` desde Frame Studio.
   */
  public function syncReceiver(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = json_decode(PhpRuntimeHardener::readBoundedInput()['body'], true);
    if (!is_array($data)) {
      $data = [];
    }

    $pushRemote = array_key_exists('push', $data) ? (bool)$data['push'] : true;
    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $res = DeployStudioService::syncReceiver($pushRemote, $basePath);
    $status = (!empty($res['success']) || !empty($res['needs_manual_first_upload'])) ? 200 : 422;
    $this->json($res, $status);
  }

  /**
   * Ejecuta `frame deploy` desde Frame Studio.
   */
  public function runDeploy(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = json_decode(PhpRuntimeHardener::readBoundedInput()['body'], true);
    if (!is_array($data)) {
      $data = [];
    }

    $includeConfig = !empty($data['include_config']);
    $includeVendor = !empty($data['include_vendor']);
    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $res = DeployStudioService::runDeploy($includeConfig, $includeVendor, $basePath);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }
}
