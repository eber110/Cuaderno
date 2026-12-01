<?php

namespace Base\Studio\Services;

use Base\Module\Security\SessionRegistry;

/**
 * Servicio consultor de usuarios, historial de sesiones y revocación de tokens para Frame Studio.
 *
 * Opera en modo Local (sobre la BD configurada en `.env`) o Producción (vía `RemoteBridgeService`).
 */
class SessionConsultantService
{
  private static function resolveBasePath(?string $basePath): string
  {
    $raw = $basePath ?: (defined('ROOT_PATH') ? ROOT_PATH : getcwd());
    return rtrim(str_replace('\\', '/', (string)$raw), '/');
  }

  /**
   * Busca usuarios con registros de conexión/desconexión y tokens activos.
   *
   * @return array<string, mixed>
   */
  public static function search(
    string $target = 'local',
    string $query = '',
    string $status = 'all',
    int $limit = 50,
    ?string $basePath = null
  ): array {
    $root = self::resolveBasePath($basePath);
    $remoteStatus = RemoteBridgeService::getStatus($root);

    if ($target === 'remote') {
      $res = RemoteBridgeService::sendAction('sessions_search', [
        'query'  => $query,
        'status' => $status,
        'limit'  => $limit,
      ], $root, 8);
      if (empty($res['success'])) {
        return [
          'success'       => false,
          'target'        => 'remote',
          'remote_status' => $remoteStatus,
          'users'         => [],
          'message'       => $res['error'] ?? 'No se pudieron consultar las sesiones en producción.',
        ];
      }
      $res['target'] = 'remote';
      $res['remote_status'] = $remoteStatus;
      return $res;
    }

    $res = SessionRegistry::searchUsers($query, $status, $limit);
    $res['target'] = 'local';
    $res['remote_status'] = $remoteStatus;
    return $res;
  }

  /**
   * Obtiene el detalle de sesiones activas e historial de un usuario.
   *
   * @return array<string, mixed>
   */
  public static function getUserDetail(
    string $target,
    string $userId,
    int $limit = 100,
    ?string $basePath = null
  ): array {
    $root = self::resolveBasePath($basePath);
    if (trim($userId) === '') {
      return ['success' => false, 'message' => 'ID de usuario requerido.'];
    }

    if ($target === 'remote') {
      $res = RemoteBridgeService::sendAction('sessions_user', [
        'user_id' => $userId,
        'limit'   => $limit,
      ], $root, 8);
      if (empty($res['success'])) {
        return ['success' => false, 'message' => $res['error'] ?? 'No se pudo obtener el detalle remoto del usuario.'];
      }
      $res['target'] = 'remote';
      return $res;
    }

    $res = SessionRegistry::getUserSessions($userId, $limit);
    $res['target'] = 'local';
    return $res;
  }

  /**
   * Revoca una sesión (`mode = 'single'`) o todas las sesiones activas de un usuario (`mode = 'all'`).
   *
   * @return array<string, mixed>
   */
  public static function revoke(
    string $target,
    string $mode,
    string $sid = '',
    string $userId = '',
    string $reason = 'Deslogueo forzado desde Frame Studio',
    ?string $basePath = null
  ): array {
    $root = self::resolveBasePath($basePath);
    $cleanMode = ($mode === 'all') ? 'all' : 'single';

    if ($target === 'remote') {
      $res = RemoteBridgeService::sendAction('sessions_revoke', [
        'mode'    => $cleanMode,
        'sid'     => $sid,
        'user_id' => $userId,
        'reason'  => $reason,
      ], $root, 8);
      if (empty($res['success'])) {
        return ['success' => false, 'message' => $res['error'] ?? 'No se pudo revocar la sesión en producción.'];
      }
      $res['target'] = 'remote';
      return $res;
    }

    if ($cleanMode === 'all') {
      $res = SessionRegistry::revokeAllByUser($userId, $reason);
    } else {
      $res = SessionRegistry::revokeBySid($sid, $reason);
    }
    $res['target'] = 'local';
    $res['mode'] = $cleanMode;
    return $res;
  }

  /**
   * Elimina el registro del token (`sid`) y su archivo `sess_*` para forzar deslogueo inmediato.
   *
   * @return array<string, mixed>
   */
  public static function deleteToken(string $target, string $sid, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);

    if ($target === 'remote') {
      $res = RemoteBridgeService::sendAction('sessions_delete', ['sid' => $sid], $root, 8);
      if (empty($res['success'])) {
        return ['success' => false, 'message' => $res['error'] ?? 'No se pudo eliminar el token en producción.'];
      }
      $res['target'] = 'remote';
      return $res;
    }

    $res = SessionRegistry::deleteBySid($sid);
    $res['target'] = 'local';
    return $res;
  }
}
