<?php
namespace Base\Module;

use Base\Module\Security\SafeHttpClient;
use GeoIp2\Database\Reader;
use PharData;

/**
 * Módulo para extraer información geográfica de una dirección IP usando la base de datos MaxMind GeoIP2.
 * Requiere que el archivo GeoLite2-City.mmdb se encuentre en el directorio /Database/ del proyecto.
 */
class GeoIpModule {
    private static $reader = null;

    /**
     * Resuelve la ruta del archivo de base de datos GeoLite2-City.mmdb.
     * 
     * @return string|null Ruta absoluta si el archivo existe, o null si no se encuentra.
     */
    public static function getDatabasePath(): ?string {
        $paths = [];

        if (defined('ROUTE_DATABASE_COMPONENT')) {
            $paths[] = rtrim(ROUTE_DATABASE_COMPONENT, '/\\') . '/GeoLite2-City.mmdb';
        }
        if (defined('ROOT_PATH')) {
            $paths[] = rtrim(ROOT_PATH, '/\\') . '/App/DatabaseComponent/GeoLite2-City.mmdb';
        }
        $paths[] = getcwd() . '/App/DatabaseComponent/GeoLite2-City.mmdb';

        // Fallbacks de compatibilidad
        if (defined('ROUTE_DATABASE')) {
            $paths[] = rtrim(ROUTE_DATABASE, '/\\') . '/GeoLite2-City.mmdb';
        }
        $paths[] = getcwd() . '/Database/GeoLite2-City.mmdb';
        $paths[] = __DIR__ . '/../../App/DatabaseComponent/GeoLite2-City.mmdb';
        $paths[] = __DIR__ . '/../../Resources/dbLocation/GeoLite2-City.mmdb';

        foreach ($paths as $path) {
            if (!empty($path) && file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Inicializa el lector de la base de datos MMDB.
     */
    private static function init() {
        if (self::$reader === null) {
            $dbPath = self::getDatabasePath();
            
            if ($dbPath !== null) {
                self::$reader = new Reader($dbPath);
            } else {
                $target = defined('ROUTE_DATABASE') ? ROUTE_DATABASE . 'GeoLite2-City.mmdb' : 'Database/GeoLite2-City.mmdb';
                throw new \Exception("La base de datos GeoIP no se encuentra en: {$target}. Por favor, ejecuta 'composer update-geoip' para descargarla en la carpeta /Database/ del proyecto.");
            }
        }
    }

    /**
     * Obtiene el registro completo de la ciudad a partir de una IP.
     * 
     * @param string $ip La dirección IP a buscar.
     * @return \GeoIp2\Model\City|null Retorna el modelo City o null si no se encuentra.
     */
    public static function getCityRecord(string $ip) {
        try {
            self::init();
            return self::$reader->city($ip);
        } catch (\Exception $e) {
            // Captura AddressNotFoundException u otros errores si la IP no existe o la DB no se ha cargado.
            return null; 
        }
    }

    /**
     * Obtiene el nombre de la ciudad a partir de una IP.
     * 
     * @param string $ip
     * @return string|null
     */
    public static function getCityName(string $ip) {
        $record = self::getCityRecord($ip);
        return $record ? $record->city->name : null;
    }

    /**
     * Obtiene el nombre del país a partir de una IP.
     * 
     * @param string $ip
     * @return string|null
     */
    public static function getCountryName(string $ip) {
        $record = self::getCityRecord($ip);
        return $record ? $record->country->name : null;
    }

    /**
     * Obtiene el código ISO del país a partir de una IP (ej: 'CL', 'US', 'ES').
     * 
     * @param string $ip
     * @return string|null
     */
    public static function getCountryCode(string $ip) {
        $record = self::getCityRecord($ip);
        return $record ? $record->country->isoCode : null;
    }

    /**
     * Obtiene el nombre del estado/región/provincia a partir de una IP.
     * 
     * @param string $ip
     * @return string|null
     */
    public static function getStateName(string $ip) {
        $record = self::getCityRecord($ip);
        return ($record && !empty($record->subdivisions)) ? $record->subdivisions[0]->name : null;
    }

    /**
     * Obtiene el código ISO del estado/región/provincia a partir de una IP.
     * 
     * @param string $ip
     * @return string|null
     */
    public static function getStateCode(string $ip) {
        $record = self::getCityRecord($ip);
        return ($record && !empty($record->subdivisions)) ? $record->subdivisions[0]->isoCode : null;
    }

    /**
     * Obtiene el código postal a partir de una IP.
     * 
     * @param string $ip
     * @return string|null
     */
    public static function getPostalCode(string $ip) {
        $record = self::getCityRecord($ip);
        return $record ? $record->postal->code : null;
    }

    /**
     * Obtiene la latitud de la ubicación de la IP.
     * 
     * @param string $ip
     * @return float|null
     */
    public static function getLatitude(string $ip) {
        $record = self::getCityRecord($ip);
        return $record ? $record->location->latitude : null;
    }

    /**
     * Obtiene la longitud de la ubicación de la IP.
     * 
     * @param string $ip
     * @return float|null
     */
    public static function getLongitude(string $ip) {
        $record = self::getCityRecord($ip);
        return $record ? $record->location->longitude : null;
    }

    /**
     * Obtiene la zona horaria a partir de la IP (ej: 'America/Santiago').
     * 
     * @param string $ip
     * @return string|null
     */
    public static function getTimeZone(string $ip) {
        $record = self::getCityRecord($ip);
        return $record ? $record->location->timeZone : null;
    }

    /**
     * Obtiene el nombre del continente a partir de la IP.
     * 
     * @param string $ip
     * @return string|null
     */
    public static function getContinentName(string $ip) {
        $record = self::getCityRecord($ip);
        return $record ? $record->continent->name : null;
    }

    /**
     * Obtiene el código del continente a partir de la IP (ej: 'SA', 'NA', 'EU').
     * 
     * @param string $ip
     * @return string|null
     */
    public static function getContinentCode(string $ip) {
        $record = self::getCityRecord($ip);
        return $record ? $record->continent->code : null;
    }

  /**
   * Verifica si un archivo en disco posee la firma binaria estándar de MaxMind MMDB (`\xab\xcd\xefMaxMind.com`).
   *
   * @param string $path Ruta del archivo `.mmdb` a validar.
   * @return bool True si es un archivo legible con la firma de metadatos MaxMind.
   */
  public static function isValidMmdbFile(string $path): bool
  {
    if (!is_file($path) || !is_readable($path) || is_link($path)) {
      return false;
    }

    $size = @filesize($path);
    if ($size === false || $size < 14) {
      return false;
    }

    $fp = @fopen($path, "rb");
    if ($fp === false) {
      return false;
    }

    try {
      $readLen = min($size, 131072);
      @fseek($fp, -$readLen, SEEK_END);
      $tail = (string)@fread($fp, $readLen);
      return str_contains($tail, "\xab\xcd\xefMaxMind.com");
    } finally {
      @fclose($fp);
    }
  }

  /**
   * Descarga de forma segura el paquete GeoLite2-City desde MaxMind, verifica su cabecera GZIP,
   * extrae el `.mmdb` evitando path traversal, valida la firma MaxMind y lo instala atómicamente.
   *
   * @param string $licenseKey Clave de licencia de MaxMind (`MAXMIND_LICENSE_KEY`).
   * @param string $destPath Ruta destino del archivo `.mmdb` (absoluta o relativa a `$basePath`).
   * @param string|null $basePath Directorio base opcional para resolver rutas relativas.
   * @return array{success: bool, path: string, bytes: int, message: string}
   */
  public static function downloadAndExtract(string $licenseKey, string $destPath, ?string $basePath = null): array
  {
    $cleanKey = trim($licenseKey);
    if ($cleanKey === "") {
      return [
        "success" => false,
        "path"    => $destPath,
        "bytes"   => 0,
        "message" => "La clave de licencia MaxMind (MAXMIND_LICENSE_KEY) es requerida.",
      ];
    }

    $resolvedDest = str_replace("\\", "/", trim($destPath));
    if ($resolvedDest === "") {
      return [
        "success" => false,
        "path"    => "",
        "bytes"   => 0,
        "message" => "La ruta de destino para el archivo .mmdb no puede estar vacía.",
      ];
    }

    if (
      $basePath !== null
      && trim($basePath) !== ""
      && !str_starts_with($resolvedDest, "/")
      && !preg_match("/^[a-zA-Z]:\//", $resolvedDest)
    ) {
      $resolvedDest = rtrim(str_replace("\\", "/", $basePath), "/") . "/" . ltrim($resolvedDest, "/");
    }

    $destDir = dirname($resolvedDest);
    if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
      return [
        "success" => false,
        "path"    => $resolvedDest,
        "bytes"   => 0,
        "message" => "No se pudo crear el directorio de destino: {$destDir}",
      ];
    }

    $tmpWork = rtrim(str_replace("\\", "/", sys_get_temp_dir()), "/") . "/frame_geoip_" . bin2hex(random_bytes(6));
    if (!@mkdir($tmpWork, 0755, true)) {
      return [
        "success" => false,
        "path"    => $resolvedDest,
        "bytes"   => 0,
        "message" => "No se pudo crear el directorio temporal de trabajo.",
      ];
    }

    $tmpTarGz = $tmpWork . "/GeoLite2-City.tar.gz";
    $tmpTar = $tmpWork . "/GeoLite2-City.tar";
    $extractPath = $tmpWork . "/extract";

    try {
      $url = "https://download.maxmind.com/app/geoip_download?edition_id=GeoLite2-City&license_key="
        . urlencode($cleanKey) . "&suffix=tar.gz";

      $dlResult = SafeHttpClient::downloadToFile($url, $tmpTarGz, [
        "requireHttps" => true,
        "allowedPorts" => [443],
        "maxRedirects" => 5,
        "maxBytes"     => 268435456,
        "timeout"      => 120,
        "userAgent"    => "EberFrame-CLI/1.0",
      ]);

      if (empty($dlResult["success"]) || !is_file($tmpTarGz)) {
        return [
          "success" => false,
          "path"    => $resolvedDest,
          "bytes"   => 0,
          "message" => "Falló la descarga desde MaxMind (" . ($dlResult["error"] ?? "Error desconocido") . "). Verifica tu License Key o conexión a internet.",
        ];
      }

      // Validar cabecera mágica GZIP (\x1f\x8b) antes de invocar PharData
      $gzFp = @fopen($tmpTarGz, "rb");
      $gzMagic = $gzFp ? (string)@fread($gzFp, 2) : "";
      if ($gzFp) {
        @fclose($gzFp);
      }
      if ($gzMagic !== "\x1f\x8b") {
        return [
          "success" => false,
          "path"    => $resolvedDest,
          "bytes"   => 0,
          "message" => "El paquete descargado no es un archivo GZIP válido.",
        ];
      }

      if (!is_dir($extractPath) && !@mkdir($extractPath, 0755, true)) {
        return [
          "success" => false,
          "path"    => $resolvedDest,
          "bytes"   => 0,
          "message" => "No se pudo crear el directorio temporal de extracción.",
        ];
      }

      $phar = new PharData($tmpTarGz);
      $phar->decompress();

      if (!is_file($tmpTar)) {
        return [
          "success" => false,
          "path"    => $resolvedDest,
          "bytes"   => 0,
          "message" => "No se generó el archivo .tar intermedio al descomprimir.",
        ];
      }

      $tar = new PharData($tmpTar);
      $tar->extractTo($extractPath, null, true);

      $extractReal = rtrim(str_replace("\\", "/", (string)realpath($extractPath)), "/");
      $foundMmdb = null;
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($extractPath, \FilesystemIterator::SKIP_DOTS)
      );

      foreach ($iterator as $file) {
        if ($file->isFile() && !$file->isLink() && strtolower($file->getExtension()) === "mmdb") {
          $realEntry = str_replace("\\", "/", (string)$file->getRealPath());
          if ($extractReal !== "" && str_starts_with($realEntry, $extractReal . "/")) {
            $foundMmdb = $realEntry;
            break;
          }
        }
      }

      if ($foundMmdb === null) {
        return [
          "success" => false,
          "path"    => $resolvedDest,
          "bytes"   => 0,
          "message" => "Se descargó y extrajo el paquete pero no se encontró ningún archivo .mmdb dentro.",
        ];
      }

      if (!self::isValidMmdbFile($foundMmdb)) {
        return [
          "success" => false,
          "path"    => $resolvedDest,
          "bytes"   => 0,
          "message" => "El archivo .mmdb extraído no contiene una firma binaria MaxMind válida.",
        ];
      }

      $tmpDest = $resolvedDest . ".tmp." . bin2hex(random_bytes(4));
      if (!@copy($foundMmdb, $tmpDest) || !@rename($tmpDest, $resolvedDest)) {
        @unlink($tmpDest);
        return [
          "success" => false,
          "path"    => $resolvedDest,
          "bytes"   => 0,
          "message" => "No se pudo escribir el archivo .mmdb en el destino final: {$resolvedDest}",
        ];
      }

      self::$reader = null;
      return [
        "success" => true,
        "path"    => $resolvedDest,
        "bytes"   => (int)@filesize($resolvedDest),
        "message" => "Base de datos GeoLite2-City.mmdb instalada y actualizada correctamente.",
      ];
    } catch (\Throwable $e) {
      return [
        "success" => false,
        "path"    => $resolvedDest,
        "bytes"   => 0,
        "message" => "Error al procesar el paquete GeoIP: " . $e->getMessage(),
      ];
    } finally {
      self::removeDirectoryRecursive($tmpWork);
    }
  }

  /**
   * Elimina recursivamente un directorio temporal de trabajo.
   */
  private static function removeDirectoryRecursive(string $dirPath): void
  {
    if (!is_dir($dirPath)) {
      return;
    }

    $it = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($dirPath, \FilesystemIterator::SKIP_DOTS),
      \RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $entry) {
      if ($entry->isDir() && !$entry->isLink()) {
        @rmdir($entry->getPathname());
      } else {
        @unlink($entry->getPathname());
      }
    }
    @rmdir($dirPath);
  }
}
