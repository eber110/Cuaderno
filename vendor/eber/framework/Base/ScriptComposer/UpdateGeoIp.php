<?php
namespace Base\ScriptComposer;

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Acceso denegado: este script solo puede ejecutarse por CLI.\n");
}

// Asegurar autoloading correcto sin importar si se corre desde la raíz o dentro de vendor
$baseDir = getcwd();
if (file_exists($baseDir . '/vendor/autoload.php')) {
    require_once $baseDir . '/vendor/autoload.php';
} elseif (file_exists(__DIR__ . '/../../vendor/autoload.php')) {
    require_once __DIR__ . '/../../vendor/autoload.php';
}

use Base\Module\GeoIpModule;
use Dotenv\Dotenv;

/**
 * Script CLI para descargar y actualizar la base de datos local MaxMind GeoLite2-City.mmdb.
 */
class UpdateGeoIp
{
  /**
   * Ejecuta la actualización de la base de datos GeoIP delegando en GeoIpModule::downloadAndExtract(),
   * el cual utiliza SafeHttpClient::downloadToFile() y valida la firma binaria MMDB.
   */
  public static function run(): void
  {
    ini_set("memory_limit", "512M");
    echo "Iniciando actualización de la base de datos GeoIP...\n";

    $baseDir = getcwd() ?: ".";

    require_once __DIR__ . "/FrameworkGuard.php";
    FrameworkGuard::abortIfFrameworkRepo("'frame geoip:update'", $baseDir);

    if (file_exists($baseDir . "/.env")) {
      $dotenv = Dotenv::createImmutable($baseDir);
      $dotenv->load();
    } elseif (file_exists(__DIR__ . "/../../.env")) {
      $dotenv = Dotenv::createImmutable((string)realpath(__DIR__ . "/../../"));
      $dotenv->load();
    }

    $licenseKey = $_ENV["MAXMIND_LICENSE_KEY"] ?? getenv("MAXMIND_LICENSE_KEY");
    if (empty($licenseKey)) {
      echo "ERROR: No se encontró la variable MAXMIND_LICENSE_KEY en tu archivo .env\n";
      echo "Por favor, regístrate en MaxMind, obtén una License Key gratuita y añádela a tu .env\n";
      exit(1);
    }

    $databaseDir = $baseDir . "/App/DatabaseComponent";
    if (!is_dir($databaseDir) && !@mkdir($databaseDir, 0755, true)) {
      echo "ERROR: No se pudo crear el directorio: {$databaseDir}\n";
      exit(1);
    }

    $gitkeep = $databaseDir . "/.gitkeep";
    if (!file_exists($gitkeep)) {
      @file_put_contents($gitkeep, "");
    }

    $finalMmdbPath = $databaseDir . "/GeoLite2-City.mmdb";
    echo "Descargando y validando la base de datos de forma segura (HTTPS estricto + cURL)...\n";

    $result = GeoIpModule::downloadAndExtract((string)$licenseKey, $finalMmdbPath, $baseDir);
    if (empty($result["success"])) {
      echo "ERROR: " . ($result["message"] ?? "No se pudo actualizar la base de datos GeoIP.") . "\n";
      exit(1);
    }

    echo "✅ Base de datos GeoLite2-City.mmdb instalada y actualizada correctamente en: {$result["path"]}\n";
  }
}

// Ejecutar automáticamente al invocar el script
UpdateGeoIp::run();
