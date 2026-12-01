<?php

namespace Base\Studio\Services;

use Base\ScriptComposer\FrameworkGuard;

/**
 * Servicio de lectura incremental y gestión segura de logs para Frame Studio.
 *
 * Soporta tres alcances con aislamiento estricto contra Path Traversal y lectura arbitraria:
 * - `logs`: archivos dentro de `ROOT_PATH/Logs/` agrupados por subcarpetas.
 * - `server`: logs de servidor permitidos en `ROOT_PATH` (ej. `error_log`, `error_log.txt`, `php_error.log`).
 * - `security`: `App/Safety/intrusions.log`.
 */
class LogViewerService
{
  public const LOCAL_CONFIG_REL = 'App/Config/.studio.logs.local.json';

  private static function resolveBasePath(?string $basePath): string
  {
    $raw = $basePath ?: (defined('ROOT_PATH') ? ROOT_PATH : getcwd());
    return rtrim(str_replace('\\', '/', (string)$raw), '/');
  }

  private static function getExtraPathsStorageFile(string $root): string
  {
    if (class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root)) {
      return rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/')
        . '/frame_studio_logs_' . substr(sha1($root), 0, 12) . '.json';
    }
    return $root . '/' . self::LOCAL_CONFIG_REL;
  }

  /**
   * Valida y normaliza una ruta relativa de log de servidor contra política dura de seguridad.
   */
  public static function validateServerLogRelativePath(string $rawPath): ?string
  {
    $clean = trim($rawPath);
    $clean = ltrim(str_replace('\\', '/', $clean), '/');

    if (
      $clean === '' ||
      str_contains($clean, "\0") ||
      str_contains($clean, '://') ||
      preg_match('/^[a-zA-Z]:/', $clean) === 1 ||
      preg_match('#(^|/)\.\.?(/|$)#', $clean) === 1
    ) {
      return null;
    }

    $lowerClean = strtolower($clean);
    $baseLower = strtolower(basename($clean));

    if (
      str_starts_with($baseLower, '.env') ||
      str_starts_with($baseLower, '.ht') ||
      $baseLower === 'deploy.php' ||
      str_starts_with($baseLower, 'composer.') ||
      preg_match('/\.(php|phtml|phar|key|pem|crt|sqlite|sqlite3|db|sql|json|lock|ini|yml|yaml|sh|bat|ps1)$/i', $baseLower) === 1 ||
      str_starts_with($lowerClean, 'app/config/') ||
      str_starts_with($lowerClean, 'app/safety/') ||
      str_starts_with($lowerClean, 'vendor/') ||
      str_starts_with($lowerClean, 'database/')
    ) {
      return null;
    }

    if (preg_match('/^(error_log(\.txt)?|php_error\.log|[a-zA-Z0-9._-]+\.log|[a-zA-Z0-9._-]*error_log[a-zA-Z0-9._-]*\.txt)$/i', basename($clean)) !== 1) {
      return null;
    }

    return $clean;
  }

  /**
   * Lee las rutas extra configuradas para logs del servidor.
   *
   * @return array<int, string>
   */
  public static function getExtraPaths(?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $paths = [];

    $storageFile = self::getExtraPathsStorageFile($root);
    if (is_file($storageFile)) {
      $data = json_decode((string)@file_get_contents($storageFile), true);
      if (is_array($data) && is_array($data['extra_paths'] ?? null)) {
        foreach ($data['extra_paths'] as $p) {
          if (is_string($p)) {
            $valid = self::validateServerLogRelativePath($p);
            if ($valid !== null && !in_array($valid, $paths, true)) {
              $paths[] = $valid;
            }
          }
        }
        return $paths;
      }
    }

    $envFile = $root . '/.env';
    if (is_file($envFile)) {
      $vars = EnvConfigService::readEnvFile($envFile);
      $rawExtra = (string)($vars['EXTRA_LOG_PATHS'] ?? 'error_log');
      foreach (explode(',', $rawExtra) as $p) {
        $valid = self::validateServerLogRelativePath($p);
        if ($valid !== null && !in_array($valid, $paths, true)) {
          $paths[] = $valid;
        }
      }
    }

    if (empty($paths)) {
      $paths[] = 'error_log';
    }

    return $paths;
  }

  /**
   * Guarda las rutas extra de logs del servidor tras validarlas estrictamente.
   *
   * @param array<int, string> $rawPaths
   * @return array<string, mixed>
   */
  public static function saveExtraPaths(array $rawPaths, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $accepted = [];
    $rejected = [];

    foreach ($rawPaths as $raw) {
      if (!is_string($raw)) {
        continue;
      }
      $trimmed = trim($raw);
      if ($trimmed === '') {
        continue;
      }
      $valid = self::validateServerLogRelativePath($trimmed);
      if ($valid === null) {
        $rejected[] = $trimmed;
      } elseif (!in_array($valid, $accepted, true)) {
        $accepted[] = $valid;
      }
    }

    if (!empty($rejected) && empty($accepted) && !empty($rawPaths)) {
      return [
        'success'  => false,
        'message'  => 'Rutas rechazadas por seguridad: ' . implode(', ', $rejected),
        'rejected' => $rejected,
      ];
    }

    $storageFile = self::getExtraPathsStorageFile($root);
    $dir = dirname($storageFile);
    if (!is_dir($dir)) {
      @mkdir($dir, 0755, true);
    }

    if (!(class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root))) {
      ConfigCompilerService::ensureSensitiveGitignores($root);
    }

    $payload = json_encode(['extra_paths' => $accepted, 'updated_at' => date('c')], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    if (@file_put_contents($storageFile, $payload, LOCK_EX) === false) {
      return ['success' => false, 'message' => 'No se pudo guardar la configuración de rutas extra.'];
    }

    return [
      'success'     => true,
      'extra_paths' => $accepted,
      'rejected'    => $rejected,
      'message'     => empty($rejected)
        ? 'Rutas de logs del servidor actualizadas.'
        : 'Rutas guardadas. Algunas rutas inseguras fueron omitidas: ' . implode(', ', $rejected),
    ];
  }

  /**
   * Lista archivos de `/Logs` agrupados por subcarpetas y logs del servidor.
   *
   * @return array<string, mixed>
   */
  public static function listLogs(string $target = 'local', ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $extraPaths = self::getExtraPaths($root);
    $remoteStatus = RemoteBridgeService::getStatus($root);

    if ($target === 'remote') {
      $res = RemoteBridgeService::sendAction('logs_list', ['extra_paths' => $extraPaths], $root, 6);
      if (empty($res['success'])) {
        return [
          'success'       => false,
          'target'        => 'remote',
          'remote_status' => $remoteStatus,
          'extra_paths'   => $extraPaths,
          'folders'       => [],
          'files'         => [],
          'server_files'  => [],
          'message'       => $res['error'] ?? 'No se pudo listar los logs remotos.',
        ];
      }

      $files = is_array($res['files'] ?? null) ? $res['files'] : [];
      return [
        'success'        => true,
        'target'         => 'remote',
        'remote_status'  => $remoteStatus,
        'extra_paths'    => $extraPaths,
        'folders'        => self::groupFilesByFolder($files),
        'files'          => $files,
        'server_files'   => is_array($res['server_files'] ?? null) ? $res['server_files'] : [],
        'rejected_paths' => is_array($res['rejected_paths'] ?? null) ? $res['rejected_paths'] : [],
      ];
    }

    $logsDir = $root . '/Logs';
    $logsReal = realpath($logsDir);
    $files = [];
    if ($logsReal !== false && is_dir($logsReal)) {
      $logsNorm = rtrim(str_replace('\\', '/', $logsReal), '/');
      $it = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($logsReal, \RecursiveDirectoryIterator::SKIP_DOTS)
      );
      foreach ($it as $entry) {
        if (!$entry->isFile() || $entry->isLink()) {
          continue;
        }
        $base = $entry->getFilename();
        if ($base === '.gitkeep' || $base === '.htaccess') {
          continue;
        }
        $fullNorm = str_replace('\\', '/', (string)$entry->getRealPath());
        if (!str_starts_with($fullNorm, $logsNorm . '/')) {
          continue;
        }
        $rel = substr($fullNorm, strlen($logsNorm) + 1);
        $dirPart = dirname($rel);
        $folder = ($dirPart === '.' || $dirPart === '') ? '(raíz)' : $dirPart;
        $files[] = [
          'file'       => $rel,
          'folder'     => $folder,
          'scope'      => 'logs',
          'format'     => str_ends_with(strtolower($rel), '.json') ? 'jsonl' : 'text',
          'size_bytes' => (int)$entry->getSize(),
          'mtime'      => date('c', (int)$entry->getMTime()),
          'mtime_ts'   => (int)$entry->getMTime(),
        ];
      }
      usort($files, static fn(array $a, array $b): int => strcmp($a['file'], $b['file']));
    }

    $serverCandidates = array_values(array_unique(array_merge(['error_log', 'error_log.txt', 'php_error.log'], $extraPaths)));
    $serverFiles = [];
    $seenAbs = [];
    foreach ($serverCandidates as $cand) {
      $resolved = self::resolveLocalLogSource('server', $cand, $root);
      if ($resolved['status'] === 200) {
        $abs = $resolved['path'];
        if (isset($seenAbs[$abs])) {
          continue;
        }
        $seenAbs[$abs] = true;
        $mtimeTs = (int)@filemtime($abs);
        $serverFiles[] = [
          'file'       => $resolved['relative'],
          'label'      => '/' . $resolved['relative'],
          'scope'      => 'server',
          'format'     => 'text',
          'size_bytes' => (int)@filesize($abs),
          'mtime'      => date('c', $mtimeTs),
          'mtime_ts'   => $mtimeTs,
        ];
      }
    }

    $secResolved = self::resolveLocalLogSource('security', 'intrusions.log', $root);
    if ($secResolved['status'] === 200) {
      $abs = $secResolved['path'];
      $mtimeTs = (int)@filemtime($abs);
      $serverFiles[] = [
        'file'       => 'intrusions.log',
        'label'      => 'App/Safety/intrusions.log',
        'scope'      => 'security',
        'format'     => 'text',
        'size_bytes' => (int)@filesize($abs),
        'mtime'      => date('c', $mtimeTs),
        'mtime_ts'   => $mtimeTs,
      ];
    }

    return [
      'success'       => true,
      'target'        => 'local',
      'remote_status' => $remoteStatus,
      'extra_paths'   => $extraPaths,
      'folders'       => self::groupFilesByFolder($files),
      'files'         => $files,
      'server_files'  => $serverFiles,
    ];
  }

  /**
   * Lee las últimas líneas o el delta incremental desde `$offset` de un log local o remoto.
   *
   * @return array<string, mixed>
   */
  public static function tailLog(
    string $target,
    string $scope,
    string $file,
    int $lines = 100,
    ?int $offset = null,
    int $mtimeTs = 0,
    ?string $basePath = null
  ): array {
    $root = self::resolveBasePath($basePath);
    $safeLines = max(1, min(5000, $lines));

    if ($target === 'remote') {
      $payload = [
        'scope'    => $scope,
        'file'     => $file,
        'lines'    => $safeLines,
        'mtime_ts' => $mtimeTs,
      ];
      if ($offset !== null) {
        $payload['offset'] = max(0, $offset);
      }
      $res = RemoteBridgeService::sendAction('logs_tail', $payload, $root, 6);
      if (empty($res['success'])) {
        return [
          'success' => false,
          'message' => $res['error'] ?? 'No se pudo leer el archivo remoto.',
        ];
      }
      $res['target'] = 'remote';
      return $res;
    }

    $resolved = self::resolveLocalLogSource($scope, $file, $root);
    if ($resolved['status'] !== 200) {
      return [
        'success'   => false,
        'http_code' => $resolved['status'],
        'message'   => $resolved['error'],
      ];
    }

    $logPath = $resolved['path'];
    clearstatcache(true, $logPath);
    $size = (int)@filesize($logPath);
    $currentMtime = (int)@filemtime($logPath);

    if ($offset !== null) {
      $safeOffset = max(0, $offset);
      if ($safeOffset === $size && ($mtimeTs <= 0 || $mtimeTs === $currentMtime)) {
        return [
          'success'         => true,
          'target'          => 'local',
          'changed'         => false,
          'truncated'       => false,
          'scope'           => $resolved['scope'],
          'file'            => $resolved['relative'],
          'size_bytes'      => $size,
          'mtime'           => date('c', $currentMtime),
          'mtime_ts'        => $currentMtime,
          'offset'          => $safeOffset,
          'next_offset'     => $safeOffset,
          'has_more'        => false,
          'lines_requested' => $safeLines,
          'lines'           => [],
        ];
      }

      $truncated = false;
      if ($safeOffset > $size) {
        $safeOffset = 0;
        $truncated = true;
      }

      $linesOut = [];
      $nextOffset = $safeOffset;
      $hasMore = false;
      if ($size > $safeOffset) {
        $fp = @fopen($logPath, 'rb');
        if ($fp) {
          @fseek($fp, $safeOffset);
          $chunk = (string)@fread($fp, 131072);
          $eofReached = feof($fp);
          fclose($fp);

          if ($chunk !== '') {
            if (!$eofReached) {
              $lastNl = strrpos($chunk, "\n");
              if ($lastNl !== false) {
                $chunk = substr($chunk, 0, $lastNl + 1);
                $hasMore = true;
              }
            }
            $nextOffset = $safeOffset + strlen($chunk);
            if ($nextOffset < $size) {
              $hasMore = true;
            }
            $rawLines = preg_split("/\r\n|\n|\r/", rtrim($chunk, "\r\n")) ?: [];
            foreach ($rawLines as $ln) {
              if ($ln !== '') {
                $linesOut[] = $ln;
              }
            }
          }
        }
      }

      return [
        'success'         => true,
        'target'          => 'local',
        'changed'         => true,
        'truncated'       => $truncated,
        'scope'           => $resolved['scope'],
        'file'            => $resolved['relative'],
        'size_bytes'      => $size,
        'mtime'           => date('c', $currentMtime),
        'mtime_ts'        => $currentMtime,
        'offset'          => $safeOffset,
        'next_offset'     => $nextOffset,
        'has_more'        => $hasMore,
        'lines_requested' => $safeLines,
        'lines'           => $linesOut,
      ];
    }

    $ring = [];
    $totalLines = 0;
    if ($size > 0) {
      $fp = @fopen($logPath, 'rb');
      if ($fp) {
        if ($size <= 2097152) {
          while (($line = fgets($fp)) !== false) {
            $totalLines++;
            $ring[] = rtrim($line, "\r\n");
            if (count($ring) > $safeLines) {
              array_shift($ring);
            }
          }
        } else {
          $chunkSize = 16384;
          $pos = $size;
          $buffer = '';
          $bytesScanned = 0;
          while ($pos > 0 && $bytesScanned < 2097152) {
            $readLen = min($chunkSize, $pos);
            $pos -= $readLen;
            $bytesScanned += $readLen;
            fseek($fp, $pos);
            $data = (string)fread($fp, $readLen);
            $buffer = $data . $buffer;
            if (substr_count($buffer, "\n") > ($safeLines + 2)) {
              break;
            }
          }
          $split = preg_split("/\r\n|\n|\r/", rtrim($buffer, "\r\n")) ?: [];
          if ($pos > 0 && count($split) > 1) {
            array_shift($split);
          }
          $ring = array_slice($split, -$safeLines);
          $totalLines = count($ring);
        }
        fclose($fp);
      }
    }

    return [
      'success'         => true,
      'target'          => 'local',
      'changed'         => true,
      'truncated'       => false,
      'scope'           => $resolved['scope'],
      'file'            => $resolved['relative'],
      'size_bytes'      => $size,
      'mtime'           => date('c', $currentMtime),
      'mtime_ts'        => $currentMtime,
      'next_offset'     => $size,
      'has_more'        => false,
      'lines_requested' => $safeLines,
      'total_lines'     => $totalLines,
      'lines'           => $ring,
    ];
  }

  /**
   * Vacía a 0 bytes un archivo de log local o remoto.
   *
   * @return array<string, mixed>
   */
  public static function clearLog(string $target, string $scope, string $file, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    if ($target === 'remote') {
      $res = RemoteBridgeService::sendAction('logs_clear', [
        'scope' => $scope,
        'files' => [$file],
      ], $root, 6);
      if (empty($res['success'])) {
        return ['success' => false, 'message' => $res['error'] ?? 'No se pudo vaciar el log remoto.'];
      }
      return $res;
    }

    $resolved = self::resolveLocalLogSource($scope, $file, $root);
    if ($resolved['status'] !== 200) {
      return ['success' => false, 'http_code' => $resolved['status'], 'message' => $resolved['error']];
    }

    $abs = $resolved['path'];
    $prevBytes = (int)@filesize($abs);
    $fp = @fopen($abs, 'c+b');
    if ($fp && @flock($fp, LOCK_EX)) {
      ftruncate($fp, 0);
      fflush($fp);
      flock($fp, LOCK_UN);
      fclose($fp);
      return [
        'success'       => true,
        'cleared_count' => 1,
        'cleared'       => [['file' => $resolved['relative'], 'freed_bytes' => $prevBytes]],
      ];
    }
    if ($fp) {
      fclose($fp);
    }

    return ['success' => false, 'message' => 'No se pudo vaciar el archivo de log.'];
  }

  /**
   * Resuelve de forma segura una ruta de log local según su alcance.
   *
   * @return array{status: int, path?: string, relative?: string, scope?: string, error?: string}
   */
  public static function resolveLocalLogSource(string $scope, string $relPath, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $rootReal = realpath($root);
    if ($rootReal === false || !is_dir($rootReal)) {
      return ['status' => 500, 'error' => 'Directorio raíz inválido.'];
    }
    $rootNorm = rtrim(str_replace('\\', '/', $rootReal), '/');

    $cleanScope = strtolower(trim($scope));
    if ($cleanScope === '' || $cleanScope === 'logs') {
      $logsReal = realpath($rootNorm . '/Logs');
      if ($logsReal === false || !is_dir($logsReal)) {
        return ['status' => 404, 'error' => 'Directorio Logs/ no encontrado.'];
      }
      $logsNorm = rtrim(str_replace('\\', '/', $logsReal), '/');
      $clean = ltrim(str_replace('\\', '/', trim($relPath)), '/');
      if (
        $clean === '' ||
        str_contains($clean, "\0") ||
        str_contains($clean, '://') ||
        preg_match('/^[a-zA-Z]:/', $clean) === 1 ||
        preg_match('#(^|/)\.\.?(/|$)#', $clean) === 1
      ) {
        return ['status' => 403, 'error' => 'Ruta de log no permitida.'];
      }
      $cand = $logsNorm . '/' . $clean;
      if (is_link($cand)) {
        return ['status' => 403, 'error' => 'Enlaces simbólicos no permitidos.'];
      }
      $target = realpath($cand);
      if ($target === false || !is_file($target) || is_link($target)) {
        return ['status' => 404, 'error' => 'Archivo de log no encontrado.'];
      }
      $targetNorm = str_replace('\\', '/', $target);
      if (!str_starts_with($targetNorm, $logsNorm . '/')) {
        return ['status' => 403, 'error' => 'Acceso denegado fuera de Logs/.'];
      }
      $base = basename($targetNorm);
      if ($base === '.gitkeep' || $base === '.htaccess') {
        return ['status' => 403, 'error' => 'Archivo de sistema protegido.'];
      }
      return ['status' => 200, 'path' => $targetNorm, 'relative' => substr($targetNorm, strlen($logsNorm) + 1), 'scope' => 'logs'];
    }

    if ($cleanScope === 'security') {
      $clean = ltrim(str_replace('\\', '/', trim($relPath)), '/');
      if ($clean !== 'intrusions.log' && $clean !== 'App/Safety/intrusions.log') {
        return ['status' => 403, 'error' => 'Solo se permite intrusions.log en el alcance de seguridad.'];
      }
      $cand = $rootNorm . '/App/Safety/intrusions.log';
      if (is_link($cand)) {
        return ['status' => 403, 'error' => 'Enlaces simbólicos no permitidos.'];
      }
      $real = realpath($cand);
      if ($real === false || !is_file($real) || is_link($real)) {
        return ['status' => 404, 'error' => 'Archivo de intrusiones no encontrado.'];
      }
      $safetyReal = realpath($rootNorm . '/App/Safety');
      $safetyNorm = $safetyReal !== false ? rtrim(str_replace('\\', '/', $safetyReal), '/') : '';
      $realNorm = str_replace('\\', '/', $real);
      if ($safetyNorm === '' || !str_starts_with($realNorm, $safetyNorm . '/')) {
        return ['status' => 403, 'error' => 'Acceso denegado fuera de App/Safety/.'];
      }
      return ['status' => 200, 'path' => $realNorm, 'relative' => 'App/Safety/intrusions.log', 'scope' => 'security'];
    }

    if ($cleanScope !== 'server') {
      return ['status' => 400, 'error' => 'Alcance de log inválido.'];
    }

    $validRel = self::validateServerLogRelativePath($relPath);
    if ($validRel === null) {
      return ['status' => 403, 'error' => 'Ruta de log del servidor bloqueada por política de seguridad.'];
    }

    $cand = $rootNorm . '/' . $validRel;
    if (is_link($cand)) {
      return ['status' => 403, 'error' => 'Enlaces simbólicos no permitidos.'];
    }
    $target = realpath($cand);
    if ($target === false || !is_file($target) || is_link($target)) {
      return ['status' => 404, 'error' => 'Archivo de log del servidor no encontrado.'];
    }
    $targetNorm = str_replace('\\', '/', $target);
    if (!str_starts_with($targetNorm, $rootNorm . '/')) {
      return ['status' => 403, 'error' => 'Acceso denegado fuera del proyecto.'];
    }

    return ['status' => 200, 'path' => $targetNorm, 'relative' => substr($targetNorm, strlen($rootNorm) + 1), 'scope' => 'server'];
  }

  /**
   * Agrupa archivos de `/Logs` por subcarpeta para presentarlos por separado en la UI.
   *
   * @param array<int, array<string, mixed>> $files
   * @return array<int, array<string, mixed>>
   */
  public static function groupFilesByFolder(array $files): array
  {
    $groups = [];
    foreach ($files as $entry) {
      $rel = (string)($entry['file'] ?? '');
      $folder = (string)($entry['folder'] ?? '');
      if ($folder === '') {
        $dirPart = dirname($rel);
        $folder = ($dirPart === '.' || $dirPart === '') ? '(raíz)' : $dirPart;
      }
      if (!isset($groups[$folder])) {
        $groups[$folder] = [
          'name'        => $folder,
          'count'       => 0,
          'total_bytes' => 0,
          'files'       => [],
        ];
      }
      $groups[$folder]['count']++;
      $groups[$folder]['total_bytes'] += (int)($entry['size_bytes'] ?? 0);
      $groups[$folder]['files'][] = $entry;
    }

    uksort($groups, static function (string $a, string $b): int {
      if ($a === '(raíz)') {
        return -1;
      }
      if ($b === '(raíz)') {
        return 1;
      }
      return strcmp($a, $b);
    });

    return array_values($groups);
  }
}
