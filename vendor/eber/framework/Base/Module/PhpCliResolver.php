<?php

namespace Base\Module;

/**
 * Módulo para resolver de forma segura el ejecutable PHP CLI real del entorno.
 *
 * Evita el problema clásico en servidores web SAPI (`apache2handler`, `fpm-fcgi`,
 * `cgi-fcgi`, `litespeed`) donde `PHP_BINARY` apunta al binario del servidor web
 * (por ejemplo `httpd.exe` en Wamp64/XAMPP o `php-fpm` en Linux) en lugar del
 * intérprete CLI (`php.exe` / `php`).
 */
class PhpCliResolver
{
  /**
   * Nombres de variables de entorno aceptadas para forzar el binario PHP CLI.
   *
   * @var array<int, string>
   */
  private const OVERRIDE_ENV_KEYS = ["FRAME_PHP_BINARY", "PHP_CLI_BINARY"];

  /**
   * Resuelve y retorna la ruta del binario PHP CLI utilizable en subprocesos.
   *
   * @param string|null               $basePath Ruta raíz del proyecto para inspeccionar `.env` si aplica.
   * @param array<string, mixed>|null $context  Contexto inyectable opcional para pruebas deterministas.
   * @return string Ruta al binario PHP CLI o `"php"` como fallback seguro.
   */
  public static function resolve(?string $basePath = null, ?array $context = null): string
  {
    $detected = self::detect($basePath, $context);
    return $detected["binary"];
  }

  /**
   * Detecta el binario PHP CLI y reporta el origen de resolución y si fue hallado en disco.
   *
   * @param string|null               $basePath Ruta raíz del proyecto para inspeccionar `.env` si aplica.
   * @param array<string, mixed>|null $context  Contexto inyectable opcional para pruebas deterministas.
   * @return array{binary: string, source: string, found: bool}
   */
  public static function detect(?string $basePath = null, ?array $context = null): array
  {
    $ctx = $context ?? [];
    $isWindows = array_key_exists("is_windows", $ctx)
      ? (bool)$ctx["is_windows"]
      : (DIRECTORY_SEPARATOR === "\\");

    $phpBinary = (string)($ctx["php_binary"] ?? (defined("PHP_BINARY") ? PHP_BINARY : ""));
    $phpVersion = (string)($ctx["php_version"] ?? PHP_VERSION);
    $phpBinDir = (string)($ctx["php_bindir"] ?? (defined("PHP_BINDIR") ? PHP_BINDIR : ""));
    $iniFileRaw = array_key_exists("ini_loaded_file", $ctx)
      ? $ctx["ini_loaded_file"]
      : (function_exists("php_ini_loaded_file") ? php_ini_loaded_file() : false);
    $extDir = (string)($ctx["extension_dir"] ?? (string)ini_get("extension_dir"));
    $pathEnv = (string)($ctx["path_env"] ?? self::readSystemPath($ctx));

    $isFile = $ctx["is_file"] ?? static fn(string $p): bool => is_file($p);
    $isExecutable = $ctx["is_executable"] ?? static fn(string $p): bool => is_executable($p);
    $realpathFn = $ctx["realpath"] ?? static fn(string $p): string|false => realpath($p);
    $globFn = $ctx["glob"] ?? static fn(string $pattern): array => glob($pattern) ?: [];

    $isValidFile = static function (string $path) use ($isWindows, $isFile, $isExecutable): bool {
      if ($path === "" || !$isFile($path)) {
        return false;
      }
      return $isWindows ? true : (bool)$isExecutable($path);
    };

    $isValidCli = static function (string $path) use ($isWindows, $isValidFile): bool {
      return $isValidFile($path) && self::isCliBinaryPath($path, $isWindows);
    };

    [$major, $minor] = self::parseMajorMinor($phpVersion);

    // 1. Override explícito vía variable de entorno o .env del proyecto
    $override = self::findOverrideBinary($basePath, $ctx, $isValidFile, $isWindows);
    if ($override !== null) {
      return ["binary" => $override, "source" => "env_override", "found" => true];
    }

    // 2. PHP_BINARY actual si ya corresponde al ejecutable CLI
    if ($phpBinary !== "" && $isValidCli($phpBinary)) {
      return [
        "binary" => self::formatPath($phpBinary, $isWindows),
        "source" => "php_binary",
        "found"  => true,
      ];
    }

    // 3. Mismo directorio y directorio hermano ../bin de PHP_BINARY (ej. php-cgi.exe o php-fpm)
    if ($phpBinary !== "") {
      $binDir = self::parentDir($phpBinary);
      $siblingBin = $binDir !== "" ? self::parentDir($binDir) . "/bin" : "";
      $found = self::findInDirectories([$binDir, $siblingBin], $major, $minor, $isWindows, $isValidCli);
      if ($found !== null) {
        return ["binary" => $found, "source" => "php_binary_sibling", "found" => true];
      }
    }

    // 4. Directorio real de php.ini (en Wamp64 Apache php.ini es symlink hacia la carpeta PHP)
    if (is_string($iniFileRaw) && $iniFileRaw !== "") {
      $iniDirs = [];
      $resolvedIni = $realpathFn($iniFileRaw);
      if (is_string($resolvedIni) && $resolvedIni !== "") {
        $iniDirs[] = self::parentDir($resolvedIni);
      }
      $iniDirs[] = self::parentDir($iniFileRaw);
      $found = self::findInDirectories($iniDirs, $major, $minor, $isWindows, $isValidCli);
      if ($found !== null) {
        return ["binary" => $found, "source" => "php_ini", "found" => true];
      }
    }

    // 5. Directorio padre de extension_dir (ej. c:/wamp64/bin/php/php8.4.15/ext/)
    if ($extDir !== "") {
      $extNorm = rtrim(self::normalizeSlashes($extDir), "/");
      $extDirs = [self::parentDir($extNorm)];
      $resolvedExt = $realpathFn($extNorm);
      if (is_string($resolvedExt) && $resolvedExt !== "") {
        $extDirs[] = self::parentDir(rtrim(self::normalizeSlashes($resolvedExt), "/"));
      }
      $found = self::findInDirectories($extDirs, $major, $minor, $isWindows, $isValidCli);
      if ($found !== null) {
        return ["binary" => $found, "source" => "extension_dir", "found" => true];
      }
    }

    // 6. Constante PHP_BINDIR (útil en Linux/macOS/Homebrew)
    if ($phpBinDir !== "") {
      $found = self::findInDirectories([$phpBinDir], $major, $minor, $isWindows, $isValidCli);
      if ($found !== null) {
        return ["binary" => $found, "source" => "php_bindir", "found" => true];
      }
    }

    // 7. Heurística de stacks Windows (Wamp64/Wamp/XAMPP/Laragon) desde ancestros de PHP_BINARY
    if ($isWindows && $phpBinary !== "") {
      $found = self::findInWindowsAncestors(
        $phpBinary,
        $phpVersion,
        $major,
        $minor,
        $globFn,
        $isValidCli
      );
      if ($found !== null) {
        return ["binary" => $found, "source" => "windows_stack_ancestor", "found" => true];
      }
    }

    // 8. Búsqueda en PATH priorizando coincidencias con la versión activa de PHP
    if ($pathEnv !== "") {
      $found = self::findInPathEnv($pathEnv, $phpVersion, $major, $minor, $isWindows, $isValidCli);
      if ($found !== null) {
        return ["binary" => $found, "source" => "path", "found" => true];
      }
    }

    // 9. Rutas conocidas del sistema según plataforma
    $systemDirs = $isWindows
      ? [
          "C:/wamp64/bin/php/php{$phpVersion}",
          "C:/wamp/bin/php/php{$phpVersion}",
          "C:/xampp/php",
          "C:/php",
        ]
      : [
          "/opt/homebrew/opt/php@{$major}.{$minor}/bin",
          "/opt/homebrew/bin",
          "/usr/local/bin",
          "/usr/bin",
        ];

    $found = self::findInDirectories($systemDirs, $major, $minor, $isWindows, $isValidCli);
    if ($found !== null) {
      return ["binary" => $found, "source" => "system_default", "found" => true];
    }

    // 10. Fallback seguro (nunca retornar httpd.exe, apache2 ni php-fpm)
    return ["binary" => "php", "source" => "fallback", "found" => false];
  }

  /**
   * Determina si una ruta corresponde a un ejecutable PHP CLI válido (y no a un servidor web/FPM/CGI).
   *
   * @param string    $path      Ruta al binario candidato.
   * @param bool|null $isWindows Forzar reglas Windows o Unix (null usa el SO actual).
   * @return bool
   */
  public static function isCliBinaryPath(string $path, ?bool $isWindows = null): bool
  {
    $win = $isWindows ?? (DIRECTORY_SEPARATOR === "\\");
    $normalized = self::normalizeSlashes(trim($path));
    if ($normalized === "") {
      return false;
    }

    $base = strtolower(basename($normalized));
    if ($win) {
      return $base === "php.exe";
    }

    return (bool)preg_match("/^php(?:-cli|\d+(?:\.\d+)?)?$/i", $base);
  }

  /**
   * Busca un binario override válido en variables de entorno o en `.env`.
   *
   * @param string|null          $basePath
   * @param array<string, mixed> $ctx
   * @param callable             $isValidFile
   * @param bool                 $isWindows
   * @return string|null
   */
  private static function findOverrideBinary(
    ?string $basePath,
    array $ctx,
    callable $isValidFile,
    bool $isWindows
  ): ?string {
    $ctxEnv = is_array($ctx["env"] ?? null) ? $ctx["env"] : [];
    $dotEnvVars = null;

    foreach (self::OVERRIDE_ENV_KEYS as $key) {
      $val = "";
      if (isset($ctxEnv[$key]) && trim((string)$ctxEnv[$key]) !== "") {
        $val = trim((string)$ctxEnv[$key]);
      } elseif (isset($_ENV[$key]) && trim((string)$_ENV[$key]) !== "") {
        $val = trim((string)$_ENV[$key]);
      } elseif (isset($_SERVER[$key]) && trim((string)$_SERVER[$key]) !== "") {
        $val = trim((string)$_SERVER[$key]);
      } else {
        $envVal = getenv($key);
        if (is_string($envVal) && trim($envVal) !== "") {
          $val = trim($envVal);
        } elseif ($basePath !== null && $basePath !== "") {
          if ($dotEnvVars === null) {
            $envFile = rtrim(self::normalizeSlashes($basePath), "/") . "/.env";
            $dotEnvVars = is_file($envFile) ? EnvModule::read($envFile) : [];
          }
          if (isset($dotEnvVars[$key]) && trim((string)$dotEnvVars[$key]) !== "") {
            $val = trim((string)$dotEnvVars[$key]);
          }
        }
      }

      if ($val === "") {
        continue;
      }

      $base = strtolower(basename(self::normalizeSlashes($val)));
      if (preg_match("/^(?:httpd|apache2?)(?:\.exe)?$/i", $base)) {
        continue;
      }

      if ($isValidFile($val)) {
        return self::formatPath($val, $isWindows);
      }
    }

    return null;
  }

  /**
   * Inspecciona una lista de directorios candidatos en busca de un ejecutable PHP CLI.
   *
   * @param array<int, string> $dirs
   * @param string             $major
   * @param string             $minor
   * @param bool               $isWindows
   * @param callable           $isValidCli
   * @return string|null
   */
  private static function findInDirectories(
    array $dirs,
    string $major,
    string $minor,
    bool $isWindows,
    callable $isValidCli
  ): ?string {
    $seen = [];
    foreach ($dirs as $dir) {
      $cleanDir = rtrim(self::normalizeSlashes($dir), "/");
      if ($cleanDir === "" || isset($seen[$cleanDir])) {
        continue;
      }
      $seen[$cleanDir] = true;

      foreach (self::candidateNamesInDir($cleanDir, $major, $minor, $isWindows) as $candidate) {
        if ($isValidCli($candidate)) {
          return self::formatPath($candidate, $isWindows);
        }
      }
    }
    return null;
  }

  /**
   * Genera las rutas candidatas de ejecutable PHP CLI dentro de un directorio.
   *
   * @param string $cleanDir
   * @param string $major
   * @param string $minor
   * @param bool   $isWindows
   * @return array<int, string>
   */
  private static function candidateNamesInDir(
    string $cleanDir,
    string $major,
    string $minor,
    bool $isWindows
  ): array {
    if ($isWindows) {
      return [$cleanDir . "/php.exe"];
    }

    $candidates = [];
    if ($major !== "" && $minor !== "") {
      $candidates[] = "{$cleanDir}/php{$major}.{$minor}";
    }
    if ($major !== "") {
      $candidates[] = "{$cleanDir}/php{$major}";
    }
    $candidates[] = "{$cleanDir}/php";
    $candidates[] = "{$cleanDir}/php-cli";

    return array_values(array_unique($candidates));
  }

  /**
   * Recorre hasta 4 ancestros de `PHP_BINARY` en Windows para detectar stacks (Wamp64, XAMPP, Laragon).
   *
   * @param string   $phpBinary
   * @param string   $phpVersion
   * @param string   $major
   * @param string   $minor
   * @param callable $globFn
   * @param callable $isValidCli
   * @return string|null
   */
  private static function findInWindowsAncestors(
    string $phpBinary,
    string $phpVersion,
    string $major,
    string $minor,
    callable $globFn,
    callable $isValidCli
  ): ?string {
    $curr = self::parentDir($phpBinary);
    $majorMinor = ($major !== "" && $minor !== "") ? "{$major}.{$minor}" : "";

    for ($depth = 0; $depth < 4; $depth++) {
      $ancestor = self::parentDir($curr);
      if ($ancestor === "" || $ancestor === $curr) {
        break;
      }
      $curr = $ancestor;

      $directDirs = [
        "{$ancestor}/bin/php/php{$phpVersion}",
        "{$ancestor}/php",
      ];
      $found = self::findInDirectories($directDirs, $major, $minor, true, $isValidCli);
      if ($found !== null) {
        return $found;
      }

      if ($majorMinor !== "") {
        $patterns = [
          "{$ancestor}/bin/php/php{$majorMinor}*",
          "{$ancestor}/bin/php/php-{$majorMinor}*",
        ];
        $globDirs = [];
        foreach ($patterns as $pattern) {
          $matches = $globFn($pattern);
          if (is_array($matches)) {
            rsort($matches, SORT_NATURAL);
            foreach ($matches as $m) {
              $globDirs[] = (string)$m;
            }
          }
        }
        $found = self::findInDirectories($globDirs, $major, $minor, true, $isValidCli);
        if ($found !== null) {
          return $found;
        }
      }
    }

    return null;
  }

  /**
   * Busca un binario PHP CLI en los directorios de `PATH`, priorizando la versión activa.
   *
   * @param string   $pathEnv
   * @param string   $phpVersion
   * @param string   $major
   * @param string   $minor
   * @param bool     $isWindows
   * @param callable $isValidCli
   * @return string|null
   */
  private static function findInPathEnv(
    string $pathEnv,
    string $phpVersion,
    string $major,
    string $minor,
    bool $isWindows,
    callable $isValidCli
  ): ?string {
    $sep = $isWindows ? ";" : ":";
    $dirs = array_filter(array_map("trim", explode($sep, $pathEnv)), static fn(string $d): bool => $d !== "");
    $majorMinor = ($major !== "" && $minor !== "") ? "{$major}.{$minor}" : "";
    $firstMatch = null;

    foreach ($dirs as $dir) {
      $cleanDir = rtrim(self::normalizeSlashes($dir), "/");
      if ($cleanDir === "") {
        continue;
      }
      foreach (self::candidateNamesInDir($cleanDir, $major, $minor, $isWindows) as $candidate) {
        if (!$isValidCli($candidate)) {
          continue;
        }
        $formatted = self::formatPath($candidate, $isWindows);
        if ($firstMatch === null) {
          $firstMatch = $formatted;
        }
        $lower = strtolower($candidate);
        if (
          ($phpVersion !== "" && str_contains($lower, strtolower($phpVersion))) ||
          ($majorMinor !== "" && str_contains($lower, $majorMinor))
        ) {
          return $formatted;
        }
      }
    }

    return $firstMatch;
  }

  /**
   * Extrae componentes mayor y menor de una versión PHP (ej. `8.4.15` -> `['8', '4']`).
   *
   * @param string $version
   * @return array{0: string, 1: string}
   */
  private static function parseMajorMinor(string $version): array
  {
    if (preg_match("/^(\d+)\.(\d+)/", trim($version), $m)) {
      return [$m[1], $m[2]];
    }
    return ["", ""];
  }

  /**
   * Lee la variable `PATH` de forma insensible a mayúsculas en Windows/Unix.
   *
   * @param array<string, mixed> $ctx
   * @return string
   */
  private static function readSystemPath(array $ctx): string
  {
    if (isset($ctx["env"]["PATH"])) {
      return (string)$ctx["env"]["PATH"];
    }
    if (isset($ctx["env"]["Path"])) {
      return (string)$ctx["env"]["Path"];
    }
    $envPath = getenv("PATH");
    if (is_string($envPath) && $envPath !== "") {
      return $envPath;
    }
    return (string)($_SERVER["PATH"] ?? $_SERVER["Path"] ?? $_ENV["PATH"] ?? $_ENV["Path"] ?? "");
  }

  /**
   * Obtiene el directorio padre normalizado con `/` sin depender del SO huésped durante pruebas.
   *
   * @param string $path
   * @return string
   */
  private static function parentDir(string $path): string
  {
    $norm = rtrim(self::normalizeSlashes($path), "/");
    if ($norm === "") {
      return "";
    }
    $pos = strrpos($norm, "/");
    if ($pos === false) {
      return "";
    }
    if ($pos === 0) {
      return "/";
    }
    $parent = substr($norm, 0, $pos);
    // Preservar unidad Windows raíz (ej. "C:") como "C:/"
    if (preg_match("/^[A-Za-z]:$/", $parent)) {
      return $parent . "/";
    }
    return $parent;
  }

  /**
   * Normaliza separadores de ruta a `/`.
   *
   * @param string $path
   * @return string
   */
  private static function normalizeSlashes(string $path): string
  {
    return str_replace("\\", "/", $path);
  }

  /**
   * Formatea la ruta final usando el separador nativo de la plataforma objetivo.
   *
   * @param string $path
   * @param bool   $isWindows
   * @return string
   */
  private static function formatPath(string $path, bool $isWindows): string
  {
    $norm = self::normalizeSlashes($path);
    return $isWindows ? str_replace("/", "\\", $norm) : $norm;
  }
}
