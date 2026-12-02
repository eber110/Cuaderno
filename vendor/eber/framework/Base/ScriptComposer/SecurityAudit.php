<?php

namespace Base\ScriptComposer;

if (php_sapi_name() !== 'cli') {
  http_response_code(403);
  exit("Acceso denegado: este script solo puede ejecutarse por CLI.\n");
}

$baseDir = getcwd() ?: dirname(__DIR__, 2);
if (file_exists($baseDir . '/vendor/autoload.php')) {
  require_once $baseDir . '/vendor/autoload.php';
} elseif (file_exists(__DIR__ . '/../../vendor/autoload.php')) {
  require_once __DIR__ . '/../../vendor/autoload.php';
}

use Base\Module\Security\PhpRuntimeHardener;

/**
 * Auditoría de seguridad del runtime PHP y código fuente frente a las oleadas
 * PHP2Shell (octubre 2026) y los 17 avisos del 19 de noviembre de 2026.
 *
 * Uso:
 *   frame security:audit [--json] [--strict] [--no-scan]
 */
class SecurityAudit
{
  /**
   * Ejecuta la auditoría completa desde CLI sin crear directorios en el proyecto.
   *
   * @param array<int, string> $argv Argumentos de línea de comandos.
   * @return void
   */
  public static function run(array $argv = []): void
  {
    $args = array_slice($argv, 1);
    $jsonMode = in_array('--json', $args, true);
    $strictMode = in_array('--strict', $args, true);
    $noScan = in_array('--no-scan', $args, true);

    $baseDir = rtrim(str_replace('\\', '/', getcwd() ?: dirname(__DIR__, 2)), '/');

    if (file_exists($baseDir . '/.env') && class_exists(\Dotenv\Dotenv::class)) {
      \Dotenv\Dotenv::createImmutable($baseDir)->safeLoad();
    }

    if (!defined('ROOT_PATH')) {
      define('ROOT_PATH', $baseDir);
    }

    $envAudit = PhpRuntimeHardener::auditEnvironment();
    $vaultCheck = self::checkVaultKeyExposure($baseDir);
    if ($vaultCheck !== null) {
      $envAudit['checks'][] = $vaultCheck;
      $statusKey = $vaultCheck['status'];
      if (isset($envAudit['summary'][$statusKey])) {
        $envAudit['summary'][$statusKey]++;
      }
    }

    $scanTargets = [];
    if (!$noScan) {
      if (is_dir($baseDir . '/App')) {
        $scanTargets[] = $baseDir . '/App';
      } else {
        if (is_dir($baseDir . '/Base')) {
          $scanTargets[] = $baseDir . '/Base';
        }
        if (is_dir($baseDir . '/Core')) {
          $scanTargets[] = $baseDir . '/Core';
        }
      }
    }

    $findings = [];
    foreach ($scanTargets as $target) {
      foreach (PhpRuntimeHardener::scanDirectoryForRisks($target) as $item) {
        $relPrefix = ltrim(substr(str_replace('\\', '/', $target), strlen($baseDir)), '/');
        $item['file'] = ($relPrefix !== '' ? $relPrefix . '/' : '') . $item['file'];
        $findings[] = $item;
      }
    }

    $hasCriticalOrHigh = false;
    foreach ($envAudit['checks'] as $chk) {
      if (in_array($chk['status'], ['critical', 'high'], true)) {
        $hasCriticalOrHigh = true;
        break;
      }
    }
    if (!$hasCriticalOrHigh) {
      foreach ($findings as $f) {
        if (in_array($f['severity'], ['critical', 'high'], true)) {
          $hasCriticalOrHigh = true;
          break;
        }
      }
    }

    if ($jsonMode) {
      echo json_encode([
        'ok' => !$hasCriticalOrHigh,
        'php' => $envAudit['php'],
        'sapi' => $envAudit['sapi'],
        'checks' => $envAudit['checks'],
        'summary' => $envAudit['summary'],
        'static_findings' => $findings,
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
      exit(($strictMode && $hasCriticalOrHigh) ? 1 : 0);
    }

    self::renderReport($envAudit, $findings, $baseDir);
    exit(($strictMode && $hasCriticalOrHigh) ? 1 : 0);
  }

  /**
   * Evalúa si `App/Safety/vault.key.php` existe en el webroot sin `FRAME_MASTER_KEY`
   * configurada como variable de entorno del servidor.
   *
   * @param string $baseDir Directorio base del proyecto auditado.
   * @return array<string, string>|null Registro de chequeo o null si no existe `vault.key.php`.
   */
  public static function checkVaultKeyExposure(string $baseDir): ?array
  {
    $relPath = class_exists(\Base\Module\Security\ConfigVault::class)
      ? \Base\Module\Security\ConfigVault::VAULT_KEY_REL
      : 'App/Safety/vault.key.php';
    $vaultKeyPath = rtrim(str_replace('\\', '/', $baseDir), '/') . '/' . ltrim($relPath, '/');

    if (!is_file($vaultKeyPath)) {
      return null;
    }

    $envMasterKey = $_SERVER['FRAME_MASTER_KEY'] ?? $_ENV['FRAME_MASTER_KEY'] ?? getenv('FRAME_MASTER_KEY');
    $hasEnvMasterKey = is_string($envMasterKey) && trim($envMasterKey) !== '';

    if ($hasEnvMasterKey) {
      return [
        'id'          => 'vault_key_webroot',
        'cve'         => 'Vault AEAD / Hardening',
        'status'      => 'ok',
        'label'       => 'Clave maestra del Vault (FRAME_MASTER_KEY)',
        'current'     => 'FRAME_MASTER_KEY configurada en entorno (vault.key.php aún presente)',
        'recommended' => 'Eliminar App/Safety/vault.key.php del webroot en producción',
        'detail'      => 'FRAME_MASTER_KEY está configurada en el entorno; se recomienda retirar App/Safety/vault.key.php del webroot.',
      ];
    }

    return [
      'id'          => 'vault_key_webroot',
      'cve'         => 'Vault AEAD / Hardening',
      'status'      => 'medium',
      'label'       => 'Clave maestra del Vault en webroot (App/Safety/vault.key.php)',
      'current'     => 'App/Safety/vault.key.php presente sin FRAME_MASTER_KEY en entorno',
      'recommended' => 'Configurar FRAME_MASTER_KEY como variable de entorno del servidor y retirar App/Safety/vault.key.php',
      'detail'      => 'Advertencia: App/Safety/vault.key.php existe en el webroot del proyecto sin FRAME_MASTER_KEY configurada como variable de entorno del servidor.',
    ];
  }

  /**
   * Imprime el informe legible en terminal.
   *
   * @param array<string, mixed> $envAudit Resultado de PhpRuntimeHardener::auditEnvironment().
   * @param array<int, array<string, mixed>> $findings Hallazgos del escaneo estático.
   * @param string $baseDir Directorio base auditado.
   * @return void
   */
  private static function renderReport(array $envAudit, array $findings, string $baseDir): void
  {
    $php = $envAudit['php'];
    $badge = match ($php['status']) {
      'patched' => '✅ PARCHEADA',
      'eol'     => '⛔ EOL (SIN SOPORTE)',
      default   => '⚠️  VULNERABLE',
    };

    echo "\n====================================================================\n";
    echo "🛡️  AUDITORÍA DE SEGURIDAD PHP (OCT–NOV 2026) — EBER FRAMEWORK\n";
    echo "====================================================================\n";
    echo "Proyecto:  {$baseDir}\n";
    echo "PHP:       {$php['version']} (SAPI: {$envAudit['sapi']}) -> {$badge}\n";
    echo "Detalle:   {$php['note']}\n";

    if (!empty($php['applicable_cves'])) {
      echo "\n📌 CVEs aplicables a la rama {$php['branch']} sin parchear (" . count($php['applicable_cves']) . "):\n";
      foreach ($php['applicable_cves'] as $cve) {
        $sev = strtoupper((string)$cve['severity']);
        echo "   • [{$sev}] {$cve['id']}: {$cve['summary']}\n";
        echo "     └─ Blindaje framework: {$cve['mitigation']}\n";
      }
    }

    echo "\n⚙️  Controles de Runtime y php.ini:\n";
    foreach ($envAudit['checks'] as $chk) {
      $icon = match ($chk['status']) {
        'ok'       => '✅',
        'medium'   => '🟡',
        'high'     => '🟠',
        'critical' => '🔴',
        default    => 'ℹ️',
      };
      echo "   {$icon} {$chk['label']} [{$chk['cve']}]\n";
      echo "      Actual: {$chk['current']} | Recomendado: {$chk['recommended']}\n";
      if ($chk['status'] !== 'ok') {
        echo "      -> {$chk['detail']}\n";
      }
    }

    echo "\n🔎 Escaneo estático de patrones de riesgo:\n";
    if (empty($findings)) {
      echo "   ✅ No se detectaron patrones expuestos en los directorios analizados.\n";
    } else {
      foreach ($findings as $f) {
        $sev = strtoupper((string)$f['severity']);
        echo "   • [{$sev}] {$f['file']}:{$f['line']} ({$f['cve']}) - {$f['pattern']}\n";
        echo "     {$f['snippet']}\n";
      }
    }

    echo "\n💡 Acciones recomendadas en servidor:\n";
    echo "   1. Actualizar PHP a una versión parcheada: 8.2.36+, 8.3.37+, 8.4.28+, 8.5.13+ u 8.6.0+.\n";
    echo "   2. Aplicar las directivas de Resources/Server/php-hardening.ini.example en php.ini / pool FPM.\n";
    echo "   3. Desactivar reutilización FastCGI: fastcgi_keep_conn off (Nginx) o enablereuse=off (Apache).\n\n";
  }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
  SecurityAudit::run($argv ?? []);
}
