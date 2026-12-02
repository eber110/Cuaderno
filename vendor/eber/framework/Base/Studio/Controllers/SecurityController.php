<?php

namespace Base\Studio\Controllers;

use Base\Control\Control;
use Base\Studio\Services\SecurityStudioService;
use Base\Studio\StudioKernel;

/**
 * Controlador de Frame Studio para el panel de Seguridad, Rutas y Páginas de Error.
 */
class SecurityController extends Control
{
  /**
   * Devuelve el estado de seguridad (bloqueos, intrusiones, rutas y política) para local o remoto.
   */
  public function state(): void
  {
    if (!StudioKernel::guardRequest($this, false)) {
      return;
    }

    $target = (($_GET['target'] ?? 'local') === 'remote') ? 'remote' : 'local';
    $res = SecurityStudioService::getState($target);
    $this->json($res, !empty($res['success']) ? 200 : 200);
  }

  /**
   * Bloquea una dirección IP manualmente.
   */
  public function blockIp(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput();
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $target = (($data['target'] ?? 'local') === 'remote') ? 'remote' : 'local';
    $ip = (string)($data['ip'] ?? '');
    $reason = (string)($data['reason'] ?? 'Bloqueo manual desde Frame Studio');
    $duration = (int)($data['duration_seconds'] ?? 86400);

    $res = SecurityStudioService::blockIp($target, $ip, $reason, $duration);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Desbloquea una IP previamente bloqueada.
   */
  public function unblockIp(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput();
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $target = (($data['target'] ?? 'local') === 'remote') ? 'remote' : 'local';
    $ip = (string)($data['ip'] ?? '');

    $res = SecurityStudioService::unblockIp($target, $ip);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Limpia el historial de intrusiones detectadas.
   */
  public function clearIntrusions(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput();
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $target = (($data['target'] ?? 'local') === 'remote') ? 'remote' : 'local';
    $res = SecurityStudioService::clearIntrusions($target);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Re-escanea las rutas de la aplicación y actualiza `routes_security.json`.
   */
  public function scanRoutes(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $res = SecurityStudioService::scanRoutes();
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Guarda la política de seguridad, rutas bloqueadas y páginas de error personalizadas.
   */
  public function savePolicy(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = $this->jsonInput();
    if (!is_array($data) || !is_array($data['policy'] ?? null)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $target = (($data['target'] ?? 'local') === 'remote') ? 'remote' : 'local';
    $res = SecurityStudioService::savePolicy($target, $data['policy']);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }
}
