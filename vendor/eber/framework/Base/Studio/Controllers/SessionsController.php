<?php

namespace Base\Studio\Controllers;

use Base\Control\Control;
use Base\Module\Security\PhpRuntimeHardener;
use Base\Studio\Services\SessionConsultantService;
use Base\Studio\StudioKernel;

/**
 * Controlador de Frame Studio para el consultor de usuarios y revocación forzada de tokens.
 */
class SessionsController extends Control
{
  /**
   * Busca usuarios con registros de sesión en BD local o remota.
   */
  public function search(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = json_decode(PhpRuntimeHardener::readBoundedInput()['body'], true);
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $target = (($data['target'] ?? 'local') === 'remote') ? 'remote' : 'local';
    $query = (string)($data['query'] ?? '');
    $status = (string)($data['status'] ?? 'all');
    $limit = (int)($data['limit'] ?? 50);

    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $res = SessionConsultantService::search($target, $query, $status, $limit, $basePath);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Obtiene los tokens activos y el historial de conexiones/desconexiones de un usuario.
   */
  public function userDetail(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = json_decode(PhpRuntimeHardener::readBoundedInput()['body'], true);
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $target = (($data['target'] ?? 'local') === 'remote') ? 'remote' : 'local';
    $userId = (string)($data['user_id'] ?? '');
    $limit = (int)($data['limit'] ?? 100);

    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $res = SessionConsultantService::getUserDetail($target, $userId, $limit, $basePath);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Revoca una sesión específica o todas las sesiones activas del usuario.
   */
  public function revoke(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = json_decode(PhpRuntimeHardener::readBoundedInput()['body'], true);
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $target = (($data['target'] ?? 'local') === 'remote') ? 'remote' : 'local';
    $mode = (($data['mode'] ?? 'single') === 'all') ? 'all' : 'single';
    $sid = (string)($data['sid'] ?? '');
    $userId = (string)($data['user_id'] ?? '');
    $reason = (string)($data['reason'] ?? 'Deslogueo forzado desde Frame Studio');

    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $res = SessionConsultantService::revoke($target, $mode, $sid, $userId, $reason, $basePath);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Elimina el registro del token (`sid`) forzando el deslogueo inmediato en modo estricto.
   */
  public function deleteToken(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = json_decode(PhpRuntimeHardener::readBoundedInput()['body'], true);
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $target = (($data['target'] ?? 'local') === 'remote') ? 'remote' : 'local';
    $sid = (string)($data['sid'] ?? '');

    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $res = SessionConsultantService::deleteToken($target, $sid, $basePath);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }
}
