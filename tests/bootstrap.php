<?php

/**
 * Bootstrap de pruebas para proyecto derivado (Unit / Feature).
 * Compatible con 'frame test' y Base\Testing\TestCase.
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

require_once ROOT_PATH . '/vendor/autoload.php';

if (is_file(ROOT_PATH . '/App/Config/config.php')) {
  require_once ROOT_PATH . '/App/Config/config.php';
} elseif (is_file(ROOT_PATH . '/vendor/eber/framework/config.php')) {
  require_once ROOT_PATH . '/vendor/eber/framework/config.php';
}

if (!class_exists('ModularSuiteRunner', false)) {
  /**
   * Ejecutor ligero de casos de prueba modulares compatible con FrameCli::handleTest().
   */
  class ModularSuiteRunner
  {
    private string $suiteName;
    private int $passed = 0;
    private int $failed = 0;
    private int $skipped = 0;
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
}