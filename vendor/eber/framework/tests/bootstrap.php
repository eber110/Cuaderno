<?php

/**
 * Bootstrap compartido para suites modulares en tests/Unit/ y tests/Feature/.
 *
 * Aísla rutas mutables (ROUTE_SAFETY, ROUTE_DATABASE, ROUTE_VIEW, etc.) dentro
 * de `sys_get_temp_dir()` para garantizar cero creación de `/App`, `/Logs`, `/Cache`
 * o archivos `.sqlite` en el repositorio del framework.
 */

if (!defined('ROOT_PATH')) {
  define('ROOT_PATH', str_replace('\\', '/', dirname(__DIR__)));
}

$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';
putenv('APP_ENV=testing');

if (!defined('ENVIRONMENT')) {
  define('ENVIRONMENT', 'testing');
}
if (!defined('APP_ENV')) {
  define('APP_ENV', 'testing');
}

$__frameTestSandbox = str_replace('\\', '/', sys_get_temp_dir() . '/frame_suite_' . bin2hex(random_bytes(6)));
@mkdir($__frameTestSandbox . '/App/Safety', 0755, true);
@mkdir($__frameTestSandbox . '/App/Views', 0755, true);
@mkdir($__frameTestSandbox . '/App/errorViews', 0755, true);
@mkdir($__frameTestSandbox . '/App/Lang', 0755, true);
@mkdir($__frameTestSandbox . '/Database', 0755, true);

if (!defined('ROUTE_SAFETY')) {
  define('ROUTE_SAFETY', $__frameTestSandbox . '/App/Safety/');
}
if (!defined('ROUTE_VIEW')) {
  define('ROUTE_VIEW', $__frameTestSandbox . '/App/Views/');
}
if (!defined('ROUTE_ERROR_VIEW')) {
  define('ROUTE_ERROR_VIEW', $__frameTestSandbox . '/App/errorViews/');
}
if (!defined('ROUTE_LANG')) {
  define('ROUTE_LANG', $__frameTestSandbox . '/App/Lang/');
}
if (!defined('ROUTE_DATABASE')) {
  define('ROUTE_DATABASE', $__frameTestSandbox . '/Database/');
}

require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';

/**
 * Eliminación recursiva de un directorio temporal.
 */
function frameSuiteRmDir(string $dirPath): void
{
  if (!is_dir($dirPath)) {
    return;
  }
  foreach (scandir($dirPath) ?: [] as $item) {
    if ($item === '.' || $item === '..') {
      continue;
    }
    $target = $dirPath . '/' . $item;
    is_dir($target) ? frameSuiteRmDir($target) : @unlink($target);
  }
  @rmdir($dirPath);
}

register_shutdown_function(static function () use ($__frameTestSandbox): void {
  frameSuiteRmDir($__frameTestSandbox);
});

/**
 * Ejecutor ligero de casos de prueba modulares compatible con FrameCli::handleTest().
 */
class ModularSuiteRunner
{
  private string $suiteName;
  private int $passed = 0;
  private int $failed = 0;
  private int $skipped = 0;
  private array $errors = [];
  private string $filter = '';

  public function __construct(string $suiteName)
  {
    $this->suiteName = $suiteName;
    $envFilter = getenv('FRAME_TEST_FILTER');
    if (is_string($envFilter) && trim($envFilter) !== '') {
      $this->filter = trim($envFilter);
    } else {
      global $argv;
      foreach (($argv ?? []) as $arg) {
        if (str_starts_with((string)$arg, '--filter=')) {
          $this->filter = trim(substr((string)$arg, 9));
          break;
        }
      }
    }
  }

  public function sandboxPath(): string
  {
    global $__frameTestSandbox;
    return $__frameTestSandbox;
  }

  public function test(string $name, callable $callback): void
  {
    if ($this->filter !== '' && stripos($this->suiteName . ' ' . $name, $this->filter) === false) {
      $this->skipped++;
      return;
    }

    echo "  🧪 {$name}... ";
    try {
      $callback($this);
      echo "\033[32m[OK]\033[0m\n";
      $this->passed++;
    } catch (\Throwable $e) {
      echo "\033[31m[FALLÓ]\033[0m\n";
      echo "     ⚠️  " . $e->getMessage() . " ({$e->getFile()}:{$e->getLine()})\n";
      $this->failed++;
      $this->errors[] = ['test' => $name, 'error' => $e->getMessage()];
    }
  }

  public function assert(bool $condition, string $message = 'La aserción falló'): void
  {
    if (!$condition) {
      throw new \RuntimeException($message);
    }
  }

  public function assertSame(mixed $expected, mixed $actual, string $message = ''): void
  {
    if ($expected !== $actual) {
      $prefix = $message !== '' ? ($message . ': ') : '';
      throw new \RuntimeException(
        $prefix . 'se esperaba ' . var_export($expected, true) . ', se obtuvo ' . var_export($actual, true)
      );
    }
  }

  public function finish(): bool
  {
    echo "📊 [{$this->suiteName}] Exitosas: {$this->passed} | Fallidas: {$this->failed}"
      . ($this->skipped > 0 ? " | Omitidas: {$this->skipped}" : '') . "\n";
    return $this->failed === 0;
  }
}
