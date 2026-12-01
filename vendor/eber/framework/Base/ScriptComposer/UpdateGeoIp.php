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

use Dotenv\Dotenv;
use PharData;
use Exception;

class UpdateGeoIp
{
    public static function run()
    {
        ini_set('memory_limit', '512M'); // Aumentar límite de memoria para extracción con PharData
        echo "Iniciando actualización de la base de datos GeoIP...\n";

        // Obtener la raíz del proyecto actual
        $baseDir = getcwd();

        require_once __DIR__ . '/FrameworkGuard.php';
        FrameworkGuard::abortIfFrameworkRepo("'frame geoip:update'", $baseDir);
        if (file_exists($baseDir . '/.env')) {
            $dotenv = Dotenv::createImmutable($baseDir);
            $dotenv->load();
        } elseif (file_exists(__DIR__ . '/../../.env')) {
            $dotenv = Dotenv::createImmutable(realpath(__DIR__ . '/../../'));
            $dotenv->load();
        }

        $licenseKey = $_ENV['MAXMIND_LICENSE_KEY'] ?? getenv('MAXMIND_LICENSE_KEY');

        if (empty($licenseKey)) {
            echo "ERROR: No se encontró la variable MAXMIND_LICENSE_KEY en tu archivo .env\n";
            echo "Por favor, regístrate en MaxMind, obtén una License Key gratuita y añádela a tu .env\n";
            exit(1);
        }

        // Directorio App/DatabaseComponent en el proyecto
        $databaseDir = $baseDir . '/App/DatabaseComponent';
        if (!is_dir($databaseDir)) {
            if (!@mkdir($databaseDir, 0755, true)) {
                echo "ERROR: No se pudo crear el directorio: {$databaseDir}\n";
                exit(1);
            }
        }

        // Asegurar que exista .gitkeep en Database
        $gitkeep = $databaseDir . '/.gitkeep';
        if (!file_exists($gitkeep)) {
            @file_put_contents($gitkeep, "");
        }

        $url = "https://download.maxmind.com/app/geoip_download?edition_id=GeoLite2-City&license_key=" . urlencode((string)$licenseKey) . "&suffix=tar.gz";
        $tmpTarGz = $databaseDir . '/GeoLite2-City.tar.gz';
        $tmpTar = $databaseDir . '/GeoLite2-City.tar';
        $finalMmdbPath = $databaseDir . '/GeoLite2-City.mmdb';

        echo "Descargando la base de datos de forma segura (HTTPS estricto + cURL)...\n";

        $dlResult = \Base\Module\Security\SafeHttpClient::downloadToFile($url, $tmpTarGz, [
            'requireHttps' => true,
            'allowedPorts' => [443],
            'maxRedirects' => 5,
            'maxBytes' => 268435456,
            'timeout' => 120,
            'userAgent' => 'EberFrame-CLI/1.0',
        ]);

        if (empty($dlResult['success']) || !is_file($tmpTarGz)) {
            echo "ERROR: Falló la descarga desde MaxMind (" . ($dlResult['error'] ?? 'Error desconocido') . "). Verifica tu License Key o conexión a internet.\n";
            exit(1);
        }

        // Validar cabecera mágica GZIP (\x1f\x8b) antes de invocar PharData
        $gzCheckFp = @fopen($tmpTarGz, 'rb');
        $gzMagic = $gzCheckFp ? fread($gzCheckFp, 2) : '';
        if ($gzCheckFp) {
            fclose($gzCheckFp);
        }
        if ($gzMagic !== "\x1f\x8b") {
            @unlink($tmpTarGz);
            echo "ERROR: El paquete descargado no es un archivo GZIP válido.\n";
            exit(1);
        }

        echo "Descarga completada. Extrayendo archivos...\n";

        try {
            // Eliminar restos anteriores si existen
            if (file_exists($tmpTar)) @unlink($tmpTar);

            $phar = new PharData($tmpTarGz);
            $phar->decompress(); // Crea un archivo .tar

            $tar = new PharData($tmpTar);
            
            // Extraer a un directorio temporal dentro de Database
            $extractPath = $databaseDir . '/temp_extract';
            if (!is_dir($extractPath)) {
                mkdir($extractPath, 0755, true);
            }
            $tar->extractTo($extractPath, null, true);
            $extractReal = rtrim(str_replace('\\', '/', (string)realpath($extractPath)), '/');
            
            // Buscar el archivo .mmdb dentro de la carpeta extraída validando anti-traversal
            $mmdbFound = false;
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($extractPath));
            foreach ($iterator as $file) {
                if ($file->isFile() && !$file->isLink() && $file->getExtension() === 'mmdb') {
                    $realEntry = str_replace('\\', '/', (string)$file->getRealPath());
                    if ($extractReal !== '' && str_starts_with($realEntry, $extractReal . '/')) {
                        copy($realEntry, $finalMmdbPath);
                        $mmdbFound = true;
                        break;
                    }
                }
            }

            // Limpieza
            self::deleteDir($extractPath);
            @unlink($tmpTarGz);
            @unlink($tmpTar);

            if ($mmdbFound) {
                echo "✅ Base de datos GeoLite2-City.mmdb instalada y actualizada correctamente en: {$finalMmdbPath}\n";
            } else {
                echo "❌ Se descargó y extrajo el archivo pero no se encontró un archivo .mmdb dentro.\n";
                exit(1);
            }

        } catch (Exception $e) {
            echo "ERROR al procesar el archivo comprimido: " . $e->getMessage() . "\n";
            // Limpieza de emergencia
            if (file_exists($tmpTarGz)) @unlink($tmpTarGz);
            if (file_exists($tmpTar)) @unlink($tmpTar);
            if (isset($extractPath) && is_dir($extractPath)) self::deleteDir($extractPath);
            exit(1);
        }
    }

    private static function deleteDir($dirPath) {
        if (!is_dir($dirPath)) {
            return;
        }
        if (substr($dirPath, strlen($dirPath) - 1, 1) != '/') {
            $dirPath .= '/';
        }
        $files = glob($dirPath . '*', GLOB_MARK);
        foreach ($files as $file) {
            if (is_dir($file)) {
                self::deleteDir($file);
            } else {
                unlink($file);
            }
        }
        rmdir($dirPath);
    }
}

// Ejecutar automáticamente al invocar el script
UpdateGeoIp::run();
