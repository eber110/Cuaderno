<?php

namespace Base\Module;

/**
 * Módulo de lectura y escritura segura y atómica de archivos .env.
 *
 * Preserva comentarios, orden, comillas y variables personalizadas existentes,
 * serializando escrituras concurrentes mediante bloqueo exclusivo (LOCK_EX) y
 * reemplazo atómico en disco.
 */
class EnvModule
{
  /**
   * Lee y parsea un archivo .env sin ejecutar código.
   *
   * @param string $envPath Ruta absoluta al archivo .env.
   * @return array<string, string> Mapa clave => valor decodificado.
   */
  public static function read(string $envPath): array
  {
    if (!is_file($envPath)) {
      return [];
    }

    $lines = @file($envPath, FILE_IGNORE_NEW_LINES) ?: [];
    $vars = [];

    foreach ($lines as $line) {
      $trimmed = trim((string)$line);
      if ($trimmed === "" || str_starts_with($trimmed, "#")) {
        continue;
      }

      $eqPos = strpos($trimmed, "=");
      if ($eqPos === false) {
        continue;
      }

      $key = trim(substr($trimmed, 0, $eqPos));
      if ($key === "" || !preg_match("/^[A-Z0-9_]+$/i", $key)) {
        continue;
      }

      $val = trim(substr($trimmed, $eqPos + 1));
      if (strlen($val) >= 2) {
        $first = $val[0];
        $last = $val[strlen($val) - 1];
        if (($first === "\"" && $last === "\"") || ($first === "'" && $last === "'")) {
          $val = substr($val, 1, -1);
          if ($first === "\"") {
            $val = str_replace(["\\\"", "\\\\"], ["\"", "\\"], $val);
          }
        }
      }

      $vars[$key] = $val;
    }

    return $vars;
  }

  /**
   * Obtiene el valor de una clave desde .env o retorna un valor por defecto.
   *
   * @param string $envPath Ruta absoluta al archivo .env.
   * @param string $key     Nombre de la variable.
   * @param mixed  $default Valor de respaldo si no existe la clave.
   * @return mixed
   */
  public static function get(string $envPath, string $key, mixed $default = null): mixed
  {
    $vars = self::read($envPath);
    return array_key_exists($key, $vars) ? $vars[$key] : $default;
  }

  /**
   * Verifica si una clave existe en el archivo .env.
   *
   * @param string $envPath Ruta absoluta al archivo .env.
   * @param string $key     Nombre de la variable.
   * @return bool
   */
  public static function has(string $envPath, string $key): bool
  {
    $vars = self::read($envPath);
    return array_key_exists($key, $vars);
  }

  /**
   * Convierte un valor de entorno a booleano de forma consistente.
   *
   * @param mixed $value   Valor crudo leído de .env o getenv().
   * @param bool  $default Valor por defecto si está vacío o indefinido.
   * @return bool
   */
  public static function parseBool(mixed $value, bool $default = false): bool
  {
    if ($value === null || $value === false) {
      return $default;
    }
    if (is_bool($value)) {
      return $value;
    }
    $clean = strtolower(trim((string)$value));
    if ($clean === "") {
      return $default;
    }
    if (in_array($clean, ["true", "1", "on", "yes"], true)) {
      return true;
    }
    if (in_array($clean, ["false", "0", "off", "no"], true)) {
      return false;
    }
    return $default;
  }

  /**
   * Formatea un valor para persistencia segura en .env escapando comillas, barras y saltos de línea.
   *
   * @param mixed $val Valor a serializar.
   * @return string Representación lista para colocar tras '='.
   */
  public static function formatValue(mixed $val): string
  {
    if (is_bool($val)) {
      return $val ? "true" : "false";
    }
    if (is_array($val)) {
      $val = implode(",", $val);
    }
    $str = str_replace(["\r", "\n", "\0"], "", (string)$val);
    $escaped = str_replace(["\\", "\""], ["\\\\", "\\\""], $str);
    return "\"" . $escaped . "\"";
  }

  /**
   * Escribe o actualiza variables en .env de manera atómica y protegida con LOCK_EX,
   * preservando comentarios, orden y variables existentes no modificadas.
   *
   * @param string               $envPath       Ruta absoluta al archivo .env.
   * @param array<string, mixed> $values        Mapa de claves y valores a actualizar o agregar.
   * @param string|null          $sectionHeader Cabecera de comentario opcional antes de nuevas variables.
   * @return bool True si la escritura se completó con éxito.
   */
  public static function write(string $envPath, array $values, ?string $sectionHeader = null): bool
  {
    $dir = dirname($envPath);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
      return false;
    }

    $normalizedPath = str_replace("\\", "/", $envPath);
    $lockPath = rtrim(str_replace("\\", "/", sys_get_temp_dir()), "/") . "/frame_env_" . sha1($normalizedPath) . ".lock";
    $lockFp = @fopen($lockPath, "c+");
    if ($lockFp !== false) {
      @flock($lockFp, LOCK_EX);
    }

    $tmpFile = $envPath . ".tmp." . bin2hex(random_bytes(6));

    try {
      $existingLines = is_file($envPath)
        ? (@file($envPath, FILE_IGNORE_NEW_LINES) ?: [])
        : [];

      $written = [];
      $outLines = [];

      foreach ($existingLines as $line) {
        $trimmed = trim((string)$line);
        if ($trimmed === "" || str_starts_with($trimmed, "#") || !str_contains($trimmed, "=")) {
          $outLines[] = $line;
          continue;
        }

        $eqPos = strpos($trimmed, "=");
        $key = trim(substr($trimmed, 0, $eqPos));
        if ($key !== "" && array_key_exists($key, $values)) {
          $outLines[] = $key . "=" . self::formatValue($values[$key]);
          $written[$key] = true;
        } else {
          $outLines[] = $line;
        }
      }

      $pending = [];
      foreach ($values as $key => $val) {
        $cleanKey = trim((string)$key);
        if ($cleanKey === "" || !preg_match("/^[A-Z0-9_]+$/i", $cleanKey)) {
          continue;
        }
        if (!isset($written[$cleanKey])) {
          $pending[] = $cleanKey . "=" . self::formatValue($val);
        }
      }

      if (!empty($pending)) {
        if (!empty($outLines) && end($outLines) !== "") {
          $outLines[] = "";
        }
        if ($sectionHeader !== null && trim($sectionHeader) !== "") {
          $outLines[] = trim($sectionHeader);
        }
        foreach ($pending as $pLine) {
          $outLines[] = $pLine;
        }
      }

      $finalContent = implode("\n", $outLines) . "\n";

      $tmpFp = @fopen($tmpFile, "wb");
      if ($tmpFp !== false) {
        @flock($tmpFp, LOCK_EX);
        $bytes = @fwrite($tmpFp, $finalContent);
        $flushed = @fflush($tmpFp);
        @flock($tmpFp, LOCK_UN);
        @fclose($tmpFp);

        if ($bytes === strlen($finalContent) && $flushed) {
          if (@rename($tmpFile, $envPath)) {
            return true;
          }
        }
        @unlink($tmpFile);
      }

      return @file_put_contents($envPath, $finalContent, LOCK_EX) !== false;
    } finally {
      if (is_file($tmpFile)) {
        @unlink($tmpFile);
      }
      if ($lockFp !== false) {
        @flock($lockFp, LOCK_UN);
        @fclose($lockFp);
      }
    }
  }

  /**
   * Actualiza o agrega una única variable en el archivo .env de forma atómica.
   *
   * @param string      $envPath       Ruta absoluta al archivo .env.
   * @param string      $key           Nombre de la variable.
   * @param mixed       $value         Valor a almacenar.
   * @param string|null $sectionHeader Cabecera de comentario opcional si la variable es nueva.
   * @return bool
   */
  public static function set(string $envPath, string $key, mixed $value, ?string $sectionHeader = null): bool
  {
    return self::write($envPath, [$key => $value], $sectionHeader);
  }
}
