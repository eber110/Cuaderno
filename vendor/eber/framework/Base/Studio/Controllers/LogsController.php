<?php

namespace Base\Studio\Controllers;

use Base\Control\Control;
use Base\Module\Security\PhpRuntimeHardener;
use Base\Studio\Services\LogViewerService;
use Base\Studio\StudioKernel;

/**
 * Controlador de Frame Studio para el visor de logs en vivo y gestión de rutas de servidor.
 */
class LogsController extends Control
{
  /**
   * Lista archivos de `/Logs` agrupados por subcarpetas y logs del servidor.
   */
  public function list(): void
  {
    if (!StudioKernel::guardRequest($this, false)) {
      return;
    }

    $target = (($_GET['target'] ?? 'local') === 'remote') ? 'remote' : 'local';
    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $res = LogViewerService::listLogs($target, $basePath);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Lee líneas iniciales o delta incremental (`offset`) de un archivo de log.
   */
  public function tail(): void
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
    $scope = (string)($data['scope'] ?? 'logs');
    $file = (string)($data['file'] ?? '');
    $lines = (int)($data['lines'] ?? 100);
    $hasOffset = array_key_exists('offset', $data) && $data['offset'] !== null && $data['offset'] !== '';
    $offset = $hasOffset ? (int)$data['offset'] : null;
    $mtimeTs = (int)($data['mtime_ts'] ?? 0);

    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $res = LogViewerService::tailLog($target, $scope, $file, $lines, $offset, $mtimeTs, $basePath);
    $status = !empty($res['success']) ? 200 : (int)($res['http_code'] ?? 422);
    if ($status < 200 || $status > 599) {
      $status = 422;
    }
    $this->json($res, $status);
  }

  /**
   * Vacía un archivo de log específico tras confirmación explícita.
   */
  public function clear(): void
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
    $scope = (string)($data['scope'] ?? 'logs');
    $file = (string)($data['file'] ?? '');
    if (trim($file) === '') {
      $this->json(['success' => false, 'message' => 'Archivo requerido.'], 400);
      return;
    }

    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $res = LogViewerService::clearLog($target, $scope, $file, $basePath);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }

  /**
   * Valida y guarda las rutas extra de logs del servidor (ej. `/error_log`, `/error_log.txt`).
   */
  public function saveExtraPaths(): void
  {
    if (!StudioKernel::guardRequest($this, true)) {
      return;
    }

    $data = json_decode(PhpRuntimeHardener::readBoundedInput()['body'], true);
    if (!is_array($data)) {
      $this->json(['success' => false, 'message' => 'Payload JSON inválido.'], 400);
      return;
    }

    $rawPaths = is_array($data['paths'] ?? null) ? $data['paths'] : [];
    $basePath = defined('ROOT_PATH') ? ROOT_PATH : getcwd();
    $res = LogViewerService::saveExtraPaths($rawPaths, $basePath);
    $this->json($res, !empty($res['success']) ? 200 : 422);
  }
}
