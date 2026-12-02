<?php

namespace Base\Module;

/**
 * LogModule - Módulo premium para la gestión y creación de logs en formato JSON.
 * 
 * Permite guardar registros estructurados en archivos JSON de forma dinámica
 * soportando nombres basados en fechas, marcas de tiempo UNIX, o archivos únicos.
 * Ideal para depuración, auditoría, o sistemas de colas de procesamiento.
 * 
 * @example
 * // Uso Estático
 * LogModule::simpleLog([
 *   "dir" => "/Logs/error",
 *   "name" => "log de errores",
 *   "timestamp" => true,
 *   "duration" => "daily",
 *   "content" => ["message" => "Error de conexión", "code" => 500]
 * ]);
 * 
 * // Uso Instanciado
 * (new LogModule)->simpleLog($config);
 */
class LogModule
{
  /**
   * Registra un log simple en formato JSON basado en la configuración entregada.
   * 
   * @param array $config {
   *   @var string $dir Directorio relativo o absoluto donde se guardará el archivo.
   *   @var string $name Nombre base del archivo de log.
   *   @var bool $timestamp Si es true, añade la marca de tiempo UNIX al nombre del archivo.
   *   @var string $duration Si es 'daily', añade la fecha actual (dd-mm-yyyy) al nombre del archivo.
   *   @var array|object $content Contenido del log que será codificado a JSON.
   * }
   * @return bool True si el log se escribió con éxito, false en caso contrario.
   */
  public static function simpleLog(array $config = []): bool
  {
    if (empty($config['dir']) || empty($config['name'])) {
      return false;
    }

    // 1. Normalizar y resolver el directorio confinado dentro de ROOT_PATH/Logs
    $fullPath = self::resolveSafePath($config['dir'], true);
    if ($fullPath === null) {
      error_log("LogModule [Security]: Ruta fuera de Logs/ rechazada: " . (string)$config['dir']);
      return false;
    }

    // 2. Asegurar que el directorio existe
    if (!is_dir($fullPath)) {
      if (!@mkdir($fullPath, 0755, true)) {
        error_log("LogModule: No se pudo crear el directorio de logs: {$fullPath}");
        return false;
      }
    }

    // 3. Sanitizar el nombre del archivo
    $sanitizedName = self::sanitizeFilename($config['name']);

    // 4. Determinar el nombre final del archivo según las reglas de precedencia
    if (!empty($config['timestamp'])) {
      $filename = $sanitizedName . '_' . time() . '.json';
    } elseif (($config['duration'] ?? '') === 'daily') {
      $filename = $sanitizedName . '_' . date('d-m-Y') . '.json';
    } else {
      $filename = $sanitizedName . '.json';
    }

    // 5. Preparar la línea de contenido en formato JSON Lines
    $content = $config['content'] ?? [];
    $jsonLine = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

    // 6. Escribir y asegurar bloqueo de archivo en concurrencia
    $filePath = rtrim($fullPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;
    return @file_put_contents($filePath, $jsonLine, FILE_APPEND | LOCK_EX) !== false;
  }

  /**
   * Obtiene todos los archivos de log en el directorio especificado que coincidan con el nombre base.
   * Útil para recuperar logs acumulados en sistemas de colas.
   * 
   * @param array $config Configuración con 'dir' y 'name'.
   * @return array Lista de rutas completas de archivos de log encontrados.
   */
  public static function getLogFiles(array $config): array
  {
    if (empty($config['dir']) || empty($config['name'])) {
      return [];
    }

    $fullPath = self::resolveSafePath($config['dir'], true);
    if ($fullPath === null || !is_dir($fullPath)) {
      return [];
    }

    $sanitizedName = self::sanitizeFilename($config['name']);
    $pattern = rtrim($fullPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $sanitizedName . '*.json';
    return glob($pattern) ?: [];
  }

  /**
   * Lee un archivo de log (formato JSON Lines) y devuelve sus registros decodificados.
   * Valida estrictamente que la ruta pertenezca a ROOT_PATH/Logs.
   * 
   * @param string $filePath Ruta del archivo de log.
   * @return array Lista de registros decodificados.
   */
  public static function readLogLines(string $filePath): array
  {
    $resolvedPath = self::resolveSafePath($filePath);
    if ($resolvedPath === null || !file_exists($resolvedPath) || !is_readable($resolvedPath)) {
      return [];
    }

    $lines = file($resolvedPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
      return [];
    }

    $records = [];
    foreach ($lines as $line) {
      $decoded = json_decode($line, true);
      if ($decoded !== null) {
        $records[] = $decoded;
      }
    }

    return $records;
  }

  /**
   * Elimina un archivo de log confinado en ROOT_PATH/Logs.
   * 
   * @param string $filePath Ruta del archivo a eliminar.
   * @return bool True si se eliminó correctamente, false en caso contrario.
   */
  public static function deleteLog(string $filePath): bool
  {
    $resolvedPath = self::resolveSafePath($filePath);
    if ($resolvedPath !== null && file_exists($resolvedPath)) {
      return @unlink($resolvedPath);
    }
    return false;
  }

  /**
   * Renombra o mueve un archivo de log dentro de ROOT_PATH/Logs.
   * 
   * @param string $filePath Ruta del archivo de origen.
   * @param string $newPathOrName Nueva ruta o nuevo nombre del archivo.
   * @return bool True si se renombró correctamente, false en caso contrario.
   */
  public static function renameLog(string $filePath, string $newPathOrName): bool
  {
    $resolvedSource = self::resolveSafePath($filePath);
    if ($resolvedSource === null || !file_exists($resolvedSource)) {
      return false;
    }

    if (str_contains($newPathOrName, '/') || str_contains($newPathOrName, '\\')) {
      $resolvedTarget = self::resolveSafePath($newPathOrName);
      if ($resolvedTarget === null) {
        return false;
      }
    } else {
      $cleanName = basename(trim(str_replace(["\0", '..'], '', $newPathOrName)));
      if ($cleanName === '' || $cleanName === '.' || $cleanName === '..') {
        return false;
      }
      $dir = dirname($resolvedSource);
      $resolvedTarget = $dir . DIRECTORY_SEPARATOR . $cleanName;
    }

    $targetDir = dirname($resolvedTarget);
    if (!is_dir($targetDir)) {
      if (!@mkdir($targetDir, 0755, true)) {
        return false;
      }
    }

    return @rename($resolvedSource, $resolvedTarget);
  }

  /**
   * Lista de forma recursiva los archivos de log dentro de Logs/ (o de una subcarpeta).
   *
   * @param string $subDir Subcarpeta opcional dentro de Logs/.
   * @param string|null $basePath Directorio raíz del proyecto (opcional).
   * @return array<int, array<string, mixed>> Lista ordenada de descriptores de archivos.
   */
  public static function listFilesRecursive(string $subDir = '', ?string $basePath = null): array
  {
    $root = self::resolveRootPath($basePath);
    $logsDir = $root . '/Logs';
    $logsReal = realpath($logsDir);
    if ($logsReal === false || !is_dir($logsReal)) {
      return [];
    }

    $logsNorm = rtrim(str_replace('\\', '/', $logsReal), '/');
    $scanRoot = $logsReal;

    if (trim($subDir) !== '') {
      $resolvedSub = self::resolveSafePath($subDir, false, $root);
      if ($resolvedSub === null || !is_dir($resolvedSub)) {
        return [];
      }
      $scanRoot = $resolvedSub;
    }

    $files = [];
    $it = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($scanRoot, \RecursiveDirectoryIterator::SKIP_DOTS)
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
        'path'       => $fullNorm,
        'format'     => str_ends_with(strtolower($rel), '.json') ? 'jsonl' : 'text',
        'size_bytes' => (int)$entry->getSize(),
        'mtime'      => date('c', (int)$entry->getMTime()),
        'mtime_ts'   => (int)$entry->getMTime(),
      ];
    }

    usort($files, static fn(array $a, array $b): int => strcmp($a['file'], $b['file']));
    return $files;
  }

  /**
   * Lee las últimas líneas o el delta incremental desde `$offset` de un archivo en Logs/.
   *
   * @param string $filePath Ruta del archivo dentro de Logs/.
   * @param int $lines Máximo de líneas finales cuando `$offset` es null.
   * @param int|null $offset Offset en bytes para lectura incremental.
   * @param int $mtimeTs Marca de tiempo previa para detectar ausencia de cambios.
   * @param string|null $basePath Directorio raíz del proyecto (opcional).
   * @return array<string, mixed>
   */
  public static function tail(
    string $filePath,
    int $lines = 100,
    ?int $offset = null,
    int $mtimeTs = 0,
    ?string $basePath = null
  ): array {
    $root = self::resolveRootPath($basePath);
    $logsReal = realpath($root . '/Logs');
    if ($logsReal === false || !is_dir($logsReal)) {
      return ['success' => false, 'http_code' => 404, 'message' => 'Directorio Logs/ no encontrado.'];
    }

    $resolved = self::resolveSafePath($filePath, false, $root);
    if ($resolved === null) {
      return ['success' => false, 'http_code' => 403, 'message' => 'Ruta de log no permitida.'];
    }
    if (is_link($resolved)) {
      return ['success' => false, 'http_code' => 403, 'message' => 'Enlaces simbólicos no permitidos.'];
    }
    if (!is_file($resolved)) {
      return ['success' => false, 'http_code' => 404, 'message' => 'Archivo de log no encontrado.'];
    }

    $base = basename($resolved);
    if ($base === '.gitkeep' || $base === '.htaccess') {
      return ['success' => false, 'http_code' => 403, 'message' => 'Archivo de sistema protegido.'];
    }

    $logsNorm = rtrim(str_replace('\\', '/', $logsReal), '/');
    $resolvedNorm = str_replace('\\', '/', $resolved);
    $relative = str_starts_with($resolvedNorm, $logsNorm . '/')
      ? substr($resolvedNorm, strlen($logsNorm) + 1)
      : $base;

    $result = self::readFileTail($resolvedNorm, $lines, $offset, $mtimeTs);
    $result['file'] = $relative;
    return $result;
  }

  /**
   * Lee las últimas líneas o el delta incremental desde `$offset` sobre un archivo ya validado.
   *
   * @param string $absolutePath Ruta absoluta validada.
   * @param int $lines Cantidad de líneas a devolver cuando `$offset` es null.
   * @param int|null $offset Offset en bytes para lectura incremental.
   * @param int $mtimeTs Marca de tiempo previa del archivo.
   * @return array<string, mixed>
   */
  public static function readFileTail(
    string $absolutePath,
    int $lines = 100,
    ?int $offset = null,
    int $mtimeTs = 0
  ): array {
    $safeLines = max(1, min(5000, $lines));
    clearstatcache(true, $absolutePath);
    $size = (int)@filesize($absolutePath);
    $currentMtime = (int)@filemtime($absolutePath);

    if ($offset !== null) {
      $safeOffset = max(0, $offset);
      if ($safeOffset === $size && ($mtimeTs <= 0 || $mtimeTs === $currentMtime)) {
        return [
          'success'         => true,
          'changed'         => false,
          'truncated'       => false,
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
        $fp = @fopen($absolutePath, 'rb');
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
        'changed'         => true,
        'truncated'       => $truncated,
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
      $fp = @fopen($absolutePath, 'rb');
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
      'changed'         => true,
      'truncated'       => false,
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
   * Vacía a 0 bytes un archivo de log confinado en Logs/ usando bloqueo exclusivo flock().
   *
   * @param string $filePath Ruta del archivo dentro de Logs/.
   * @param string|null $basePath Directorio raíz del proyecto (opcional).
   * @return bool True si se truncó correctamente.
   */
  public static function clearLog(string $filePath, ?string $basePath = null): bool
  {
    $resolved = self::resolveSafePath($filePath, false, $basePath);
    if ($resolved === null || is_link($resolved) || !is_file($resolved)) {
      return false;
    }
    $base = basename($resolved);
    if ($base === '.gitkeep' || $base === '.htaccess') {
      return false;
    }
    return self::truncateLockedFile($resolved);
  }

  /**
   * Trunca a 0 bytes un archivo ya validado bajo bloqueo exclusivo flock(LOCK_EX).
   *
   * @param string $absolutePath Ruta absoluta del archivo.
   * @return bool
   */
  public static function truncateLockedFile(string $absolutePath): bool
  {
    $fp = @fopen($absolutePath, 'c+b');
    if ($fp && @flock($fp, LOCK_EX)) {
      ftruncate($fp, 0);
      fflush($fp);
      flock($fp, LOCK_UN);
      fclose($fp);
      return true;
    }
    if ($fp) {
      fclose($fp);
    }
    return false;
  }

  /**
   * Normaliza el directorio raíz base para resolución de logs.
   */
  private static function resolveRootPath(?string $basePath = null): string
  {
    $raw = ($basePath !== null && trim($basePath) !== '')
      ? $basePath
      : (defined('ROOT_PATH') ? ROOT_PATH : getcwd());
    return rtrim(str_replace('\\', '/', (string)$raw), '/');
  }

  /**
   * Resuelve una ruta y verifica confinamiento estricto dentro de ROOT_PATH/Logs
   * previniendo ataques de Path Traversal, enlaces simbólicos y lectura/eliminación arbitraria.
   * 
   * @param string $path Ruta a resolver.
   * @param bool $allowNewDirectory Si permite crear/resolver directorios aún inexistentes bajo Logs/.
   * @param string|null $basePath Directorio raíz del proyecto (opcional).
   * @return string|null Ruta absoluta validada o null si intenta salir de Logs/.
   */
  public static function resolveSafePath(string $path, bool $allowNewDirectory = false, ?string $basePath = null): ?string
  {
    $clean = trim($path);
    if ($clean === '' || str_contains($clean, "\0") || str_contains($clean, '://') || preg_match('/^[a-zA-Z0-9+.-]+:\/\//', $clean)) {
      return null;
    }

    $normalized = str_replace(['\\', '/'], '/', $clean);
    $segments = explode('/', $normalized);
    foreach ($segments as $seg) {
      if ($seg === '..') {
        return null;
      }
    }

    $root = self::resolveRootPath($basePath);
    $logsBase = $root . '/Logs';
    if (!is_dir($logsBase)) {
      if (!$allowNewDirectory) {
        return null;
      }
      @mkdir($logsBase, 0755, true);
    }
    $realLogsBase = realpath($logsBase);
    if ($realLogsBase === false) {
      return null;
    }
    $realLogsNorm = rtrim(str_replace('\\', '/', $realLogsBase), '/');

    $isAbsolute = (DIRECTORY_SEPARATOR === '\\')
      ? (bool)preg_match('/^[a-zA-Z]:\//', $normalized)
      : str_starts_with($normalized, '/');

    // Interpretar "/Logs/foo" o "/foo" relativo a ROOT_PATH cuando no apunta ya a $realLogsNorm
    if (str_starts_with($normalized, $realLogsNorm . '/') || $normalized === $realLogsNorm) {
      $candidate = $normalized;
    } elseif ($isAbsolute) {
      // En Unix una ruta /Logs/... se resuelve respecto a ROOT_PATH si no existe como ruta bajo Logs reales
      $trimmed = ltrim($normalized, '/');
      if (str_starts_with($trimmed, 'Logs/') || $trimmed === 'Logs') {
        $candidate = $root . '/' . $trimmed;
      } else {
        return null;
      }
    } else {
      $trimmed = ltrim($normalized, '/');
      if ($trimmed === '') {
        return null;
      }
      if (str_starts_with($trimmed, 'Logs/') || $trimmed === 'Logs') {
        $candidate = $root . '/' . $trimmed;
      } else {
        $candidate = $realLogsNorm . '/' . $trimmed;
      }
    }

    // Verificar confinamiento por realpath() y rechazar enlaces simbólicos
    $candidateNative = str_replace('/', DIRECTORY_SEPARATOR, $candidate);
    if (is_link($candidateNative)) {
      return null;
    }
    if (file_exists($candidateNative)) {
      $realCandidate = realpath($candidateNative);
      if ($realCandidate === false || is_link($realCandidate)) {
        return null;
      }
      $realCandNorm = str_replace('\\', '/', $realCandidate);
      return ($realCandNorm === $realLogsNorm || str_starts_with($realCandNorm, $realLogsNorm . '/'))
        ? $realCandidate
        : null;
    }

    // Para archivos o subdirectorios nuevos: verificar el ancestro existente más cercano
    if (!$allowNewDirectory) {
      return null;
    }

    $probe = $candidateNative;
    while ($probe !== '' && !file_exists($probe)) {
      $parent = dirname($probe);
      if ($parent === $probe) {
        return null;
      }
      $probe = $parent;
    }

    $realAncestor = realpath($probe);
    if ($realAncestor === false) {
      return null;
    }
    $realAncNorm = rtrim(str_replace('\\', '/', $realAncestor), '/');
    if ($realAncNorm !== $realLogsNorm && !str_starts_with($realAncNorm, $realLogsNorm . '/')) {
      return null;
    }

    return $candidateNative;
  }

  /**
   * Sanitiza el nombre de un archivo de log para evitar vulnerabilidades de ruta o caracteres extraños.
   * 
   * @param string $name Nombre a sanitizar.
   * @return string Nombre sanitizado.
   */
  private static function sanitizeFilename(string $name): string
  {
    $name = mb_strtolower(trim($name), 'UTF-8');
    $name = str_replace(' ', '_', $name);
    $name = preg_replace('/[^a-z0-9_\-]/', '', $name);
    return $name ?: 'log';
  }
}
