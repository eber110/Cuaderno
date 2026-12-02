<?php

/**
 * Generador interactivo y CLI para controladores, modelos, componentes y middlewares.
 * 
 * Uso vía Composer o CLI:
 * php Base/ScriptComposer/MakeCli.php controller NombreController
 * php Base/ScriptComposer/MakeCli.php model NombreModel
 * php Base/ScriptComposer/MakeCli.php component NombreComponent
 * php Base/ScriptComposer/MakeCli.php middleware NombreMiddleware
 */

class MakeCli
{
  private string $basePath;
  private bool $isFrameworkRepo = false;
  private bool $isCustomPath = false;

  public function __construct(?string $basePath = null)
  {
    $this->isCustomPath = $basePath !== null;
    $this->basePath = $basePath ? str_replace('\\', '/', $basePath) : str_replace('\\', '/', getcwd());

    $composerJsonPath = $this->basePath . '/composer.json';
    if (file_exists($composerJsonPath)) {
      $composerData = json_decode((string)file_get_contents($composerJsonPath), true);
      if (($composerData['name'] ?? '') === 'eber/framework') {
        $this->isFrameworkRepo = true;
      }
    }
  }

  public static function make(string $type, string $name, ?string $basePath = null): void
  {
    $cli = new self($basePath);
    $cli->run(['cli', $type, $name]);
  }

  public function run(array $args): void
  {
    if ($this->isFrameworkRepo && !$this->isCustomPath) {
      echo "ℹ️  Repositorio del framework ('eber/framework') detectado.\n";
      echo "   Los comandos make:* solo deben ejecutarse en proyectos derivados.\n";
      return;
    }

    $type = strtolower(trim((string)($args[1] ?? '')));
    $name = $args[2] ?? null;

    if (str_starts_with($type, 'make:')) {
      $type = substr($type, 5);
    }

    if (empty($type)) {
      echo "🛠️  Generadores CLI disponibles:\n";
      echo "   1. controller [Nombre]   -> Crea un Controlador en App/Controllers/\n";
      echo "   2. model [Nombre]        -> Crea un Modelo en App/Models/\n";
      echo "   3. component [Nombre]    -> Crea un Componente en App/Components/\n";
      echo "   4. middleware [Nombre]   -> Crea un Middleware en App/Middleware/\n\n";
      echo "Ingrese el tipo a generar (1-4 o controller/model/component/middleware): ";
      $input = trim(preg_replace('/^\xef\xbb\xbf/', '', (string)fgets(STDIN)));

      // Si el usuario ingresó tipo y nombre juntos (ej: "controller Prueba" o "1 Prueba")
      $parts = preg_split('/\s+/', $input, 2);
      $type = strtolower(trim(preg_replace('/^\xef\xbb\xbf/', '', $parts[0] ?? '')));
      if (empty($name) && !empty($parts[1])) {
        $name = trim(preg_replace('/^\xef\xbb\xbf/', '', $parts[1]));
      }
    }

    if (str_starts_with($type, 'make:')) {
      $type = substr($type, 5);
    }

    // Mapear números y nombres en español/inglés
    $typeMap = [
      '1'           => 'controller',
      'controller'  => 'controller',
      'controlador' => 'controller',
      'c'           => 'controller',
      '2'           => 'model',
      'model'       => 'model',
      'modelo'      => 'model',
      'm'           => 'model',
      '3'           => 'component',
      'component'   => 'component',
      'componente'  => 'component',
      'comp'        => 'component',
      '4'           => 'middleware',
      'middleware'  => 'middleware',
      'mid'         => 'middleware',
    ];

    if (isset($typeMap[$type])) {
      $type = $typeMap[$type];
    }

    if (empty($name)) {
      echo "Ingrese el nombre de la clase (ej: User): ";
      $name = trim(preg_replace('/^\xef\xbb\xbf/', '', (string)fgets(STDIN)));
    }

    if (empty($name)) {
      echo "❌ Error: El nombre no puede estar vacío.\n";
      exit(1);
    }

    $rawName = trim((string)$name);

    switch ($type) {
      case 'controller':
        $this->makeController(ucfirst($rawName));
        break;
      case 'model':
        $this->makeModel($rawName);
        break;
      case 'component':
        $this->makeComponent($rawName);
        break;
      case 'middleware':
        $this->makeMiddleware($rawName);
        break;
      default:
        echo "❌ Error: Tipo desconocido '{$type}'. Use controller, model, component o middleware.\n";
        exit(1);
    }
  }

  /**
   * Normaliza un nombre con subcarpetas opcionales (ej. "Admin/User" o "Menu.MenuHome").
   *
   * @param string $rawName Nombre ingresado por CLI.
   * @param bool $allowDots Si es true, convierte puntos en separadores de carpeta.
   * @return array{subfolders: array<int, string>, baseName: string}
   */
  private function parseRelativeTarget(string $rawName, bool $allowDots = false): array
  {
    $normalized = str_replace('\\', '/', trim($rawName));
    if ($allowDots) {
      $normalized = str_replace('.', '/', $normalized);
    }
    $normalized = trim($normalized, '/');
    $segments = array_values(array_filter(explode('/', $normalized), static fn(string $seg): bool => $seg !== ''));

    if ($segments === []) {
      echo "❌ Error: El nombre no puede estar vacío.\n";
      exit(1);
    }

    foreach ($segments as $segment) {
      if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $segment)) {
        echo "❌ Error: Nombre inválido '{$segment}'. Use solo letras, números y guiones bajos.\n";
        exit(1);
      }
    }

    $lastSegment = (string)array_pop($segments);
    $subfolders = array_map(static fn(string $seg): string => ucfirst($seg), $segments);

    return [
      'subfolders' => $subfolders,
      'baseName'   => ucfirst($lastSegment),
    ];
  }

  private function makeController(string $name): void
  {
    if (!str_ends_with($name, 'Controllers') && !str_ends_with($name, 'Controller')) {
      $className = $name . 'Controllers';
    } else {
      $className = $name;
    }

    $dir = $this->basePath . '/App/Controllers';
    $this->ensureDir($dir);
    $filePath = $dir . '/' . $className . '.php';

    if (file_exists($filePath)) {
      echo "⚠️  El archivo ya existe: {$filePath}\n";
      return;
    }

    $content = <<<PHP
<?php

namespace App\Controllers;

use Base\Control\Control;

class {$className} extends Control
{
  /**
   * Acción principal del controlador.
   */
  public function index()
  {
    \$data = [
      'title' => '{$name}'
    ];

    return \$this->view('{$name}.index', \$data);
  }
}

PHP;

    file_put_contents($filePath, $content);
    echo "✅ Controlador creado con éxito: App/Controllers/{$className}.php\n";
  }

  private function makeModel(string $name): void
  {
    $parsed = $this->parseRelativeTarget($name);
    $subfolders = $parsed['subfolders'];
    $baseName = $parsed['baseName'];

    if (!str_ends_with($baseName, 'Models') && !str_ends_with($baseName, 'Model')) {
      $className = $baseName . 'Models';
    } else {
      $className = $baseName;
    }

    $stem = (string)preg_replace('/Models?$/', '', $className);
    $tableName = strtolower((string)preg_replace('/(?<!^)[A-Z]/', '_$0', $stem)) . 's';

    $namespace = 'App\\Models' . ($subfolders !== [] ? '\\' . implode('\\', $subfolders) : '');
    $relativeSubdir = $subfolders !== [] ? '/' . implode('/', $subfolders) : '';
    $dir = $this->basePath . '/App/Models' . $relativeSubdir;
    $this->ensureDir($dir);
    $filePath = $dir . '/' . $className . '.php';
    $relativePath = 'App/Models' . $relativeSubdir . '/' . $className . '.php';

    if (file_exists($filePath)) {
      echo "⚠️  El archivo ya existe: {$filePath}\n";
      return;
    }

    $content = <<<PHP
<?php

namespace {$namespace};

use Base\Builder\Builder;

class {$className} extends Builder
{
  protected \$table = "{$tableName}";
  protected array \$fillable = [];

  /**
   * Obtiene todos los registros activos del modelo.
   *
   * @return array Lista de registros.
   */
  public function getAll(): array
  {
    return \$this->select("*")->order("id", "DESC")->get();
  }
}

PHP;

    file_put_contents($filePath, $content);
    echo "✅ Modelo creado con éxito: {$relativePath} (tabla: '{$tableName}')\n";
  }

  private function makeComponent(string $name): void
  {
    $parsed = $this->parseRelativeTarget($name, true);
    $subfolders = $parsed['subfolders'];
    $componentBase = (string)preg_replace('/Component$/', '', $parsed['baseName']);

    if ($componentBase === '') {
      echo "❌ Error: El nombre del componente no puede estar vacío.\n";
      exit(1);
    }

    $componentBase = ucfirst($componentBase);
    if ($subfolders === []) {
      $subfolders = [$componentBase];
    }

    $className = $componentBase . 'Component';
    $namespace = 'App\\Components\\' . implode('\\', $subfolders);
    $relativeSubdir = '/' . implode('/', $subfolders);
    $dir = $this->basePath . '/App/Components' . $relativeSubdir;
    $this->ensureDir($dir);
    $filePath = $dir . '/' . $className . '.php';
    $relativePath = 'App/Components' . $relativeSubdir . '/' . $className . '.php';

    if (file_exists($filePath)) {
      echo "⚠️  El archivo ya existe: {$filePath}\n";
      return;
    }

    $folderDot = implode('.', $subfolders);
    $defaultView = $folderDot . '.' . lcfirst($componentBase);
    $componentCall = $folderDot . '.' . $componentBase;

    $content = <<<PHP
<?php

namespace {$namespace};

class {$className}
{
  /**
   * Datos del componente.
   *
   * @param string \$view Ruta de la vista a renderizar.
   * @param string \$viewType Tipo: part|form|menu|template.
   * @param array \$params Parámetros recibidos desde _component().
   * @return array Datos para la vista.
   */
  public static function data(string \$view = "{$defaultView}", string \$viewType = "part", array \$params = []): array
  {
    return [
      "params" => \$params,
    ];
  }
}

PHP;

    file_put_contents($filePath, $content);
    echo "✅ Componente creado con éxito: {$relativePath} (uso: _component(\"{$componentCall}\"))\n";
  }

  private function makeMiddleware(string $name): void
  {
    $parsed = $this->parseRelativeTarget($name);
    $subfolders = $parsed['subfolders'];
    $baseName = $parsed['baseName'];

    if (!str_ends_with($baseName, 'Middleware')) {
      $className = $baseName . 'Middleware';
    } else {
      $className = $baseName;
    }

    $namespace = 'App\\Middleware' . ($subfolders !== [] ? '\\' . implode('\\', $subfolders) : '');
    $relativeSubdir = $subfolders !== [] ? '/' . implode('/', $subfolders) : '';
    $dir = $this->basePath . '/App/Middleware' . $relativeSubdir;
    $this->ensureDir($dir);
    $filePath = $dir . '/' . $className . '.php';
    $relativePath = 'App/Middleware' . $relativeSubdir . '/' . $className . '.php';

    if (file_exists($filePath)) {
      echo "⚠️  El archivo ya existe: {$filePath}\n";
      return;
    }

    $content = <<<PHP
<?php

namespace {$namespace};

use App\Middleware\MiddlewareInterface\MiddlewareInterface;

class {$className} implements MiddlewareInterface
{
  /**
   * Maneja una solicitud entrante.
   *
   * @param mixed \$requestData Los datos de la solicitud actual (ej. \$_GET, \$_POST).
   * @param callable \$next El siguiente middleware en la pila o el controlador final.
   * @return mixed La respuesta generada por el siguiente middleware o el controlador.
   */
  public function handle(\$requestData, callable \$next)
  {
    // Lógica previa del middleware (ej: verificar permisos o sesión)

    return \$next(\$requestData);
  }
}

PHP;

    file_put_contents($filePath, $content);
    echo "✅ Middleware creado con éxito: {$relativePath}\n";
  }

  private function ensureDir(string $dir): void
  {
    if (!is_dir($dir)) {
      @mkdir($dir, 0755, true);
    }
  }
}

// Ejecución directa por CLI
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['argv'][0] ?? '')) {
  $cli = new MakeCli();
  $cli->run($_SERVER['argv'] ?? []);
}
