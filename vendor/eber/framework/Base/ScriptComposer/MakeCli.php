<?php

/**
 * Generador interactivo y CLI para controladores, modelos, componentes,
 * middlewares, migraciones y seeders.
 *
 * Uso vía Composer o CLI:
 * php Base/ScriptComposer/MakeCli.php controller NombreController [--resource|--api]
 * php Base/ScriptComposer/MakeCli.php model NombreModel
 * php Base/ScriptComposer/MakeCli.php component NombreComponent
 * php Base/ScriptComposer/MakeCli.php middleware NombreMiddleware
 * php Base/ScriptComposer/MakeCli.php migration create_users_table
 * php Base/ScriptComposer/MakeCli.php seeder UsersSeeder
 */

class MakeCli
{
  private string $basePath;
  private bool $isFrameworkRepo = false;
  private bool $isCustomPath = false;

  /**
   * Inicializa el generador CLI.
   *
   * @param string|null $basePath Ruta raíz del proyecto destino (null = getcwd()).
   */
  public function __construct(?string $basePath = null)
  {
    $this->isCustomPath = $basePath !== null;
    $this->basePath = $basePath ? rtrim(str_replace('\\', '/', $basePath), '/') : rtrim(str_replace('\\', '/', (string)getcwd()), '/');
    $this->isFrameworkRepo = $this->detectFrameworkRepo($this->basePath);
  }

  /**
   * Ejecuta un generador de forma programática.
   *
   * @param string            $type     Tipo de artefacto (controller, model, component, middleware, migration, seeder).
   * @param string            $name     Nombre o ruta relativa (ej. `Admin/User`).
   * @param string|null       $basePath Ruta raíz destino opcional.
   * @param array<int,string> $options  Flags adicionales (ej. `['--resource']` o `['--api']`).
   * @return void
   */
  public static function make(string $type, string $name, ?string $basePath = null, array $options = []): void
  {
    $cli = new self($basePath);
    $cli->run(array_merge(['cli', $type, $name], $options));
  }

  /**
   * Procesa los argumentos CLI y despacha al generador correspondiente.
   *
   * @param array<int, string> $args Argumentos tipo `$argv`.
   * @return void
   */
  public function run(array $args): void
  {
    if ($this->isFrameworkRepo && !$this->isCustomPath) {
      echo "ℹ️  Repositorio del framework ('eber/framework') detectado.\n";
      echo "   Los comandos make:* solo deben ejecutarse en proyectos derivados.\n";
      return;
    }

    $parsedArgs = $this->parseCliArguments(array_slice($args, 1));
    $type = strtolower(trim((string)($parsedArgs['positional'][0] ?? '')));
    $name = $parsedArgs['positional'][1] ?? null;
    $flags = $parsedArgs['flags'];

    if (str_starts_with($type, 'make:')) {
      $type = substr($type, 5);
    }

    if ($type === '') {
      echo "🛠️  Generadores CLI disponibles:\n";
      echo "   1. controller [Nombre] [--resource|--api] -> Crea un Controlador en App/Controllers/\n";
      echo "   2. model [Nombre]                         -> Crea un Modelo en App/Models/\n";
      echo "   3. component [Nombre]                     -> Crea un Componente en App/Components/\n";
      echo "   4. middleware [Nombre]                    -> Crea un Middleware en App/Middleware/\n";
      echo "   5. migration [Nombre]                     -> Crea una Migración en App/Database/Migrations/\n";
      echo "   6. seeder [Nombre]                        -> Crea un Seeder en App/Database/Seeders/\n\n";
      echo "Ingrese el tipo a generar (1-6 o controller/model/component/middleware/migration/seeder): ";
      $input = trim(preg_replace('/^\xef\xbb\xbf/', '', (string)fgets(STDIN)));

      $tokens = preg_split('/\s+/', $input) ?: [];
      $interactiveParsed = $this->parseCliArguments($tokens);
      $type = strtolower(trim(preg_replace('/^\xef\xbb\xbf/', '', (string)($interactiveParsed['positional'][0] ?? ''))));
      if (empty($name) && !empty($interactiveParsed['positional'][1])) {
        $name = trim(preg_replace('/^\xef\xbb\xbf/', '', (string)$interactiveParsed['positional'][1]));
      }
      $flags = array_merge($flags, $interactiveParsed['flags']);
    }

    if (str_starts_with($type, 'make:')) {
      $type = substr($type, 5);
    }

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
      '5'           => 'migration',
      'migration'   => 'migration',
      'migracion'   => 'migration',
      'mig'         => 'migration',
      '6'           => 'seeder',
      'seeder'      => 'seeder',
      'seed'        => 'seeder',
    ];

    if (isset($typeMap[$type])) {
      $type = $typeMap[$type];
    }

    if (empty($name)) {
      echo "Ingrese el nombre (ej: User o Admin/User): ";
      $rawLine = trim(preg_replace('/^\xef\xbb\xbf/', '', (string)fgets(STDIN)));
      $lineParsed = $this->parseCliArguments(preg_split('/\s+/', $rawLine) ?: []);
      $name = $lineParsed['positional'][0] ?? '';
      $flags = array_merge($flags, $lineParsed['flags']);
    }

    if (empty($name)) {
      echo "❌ Error: El nombre no puede estar vacío.\n";
      exit(1);
    }

    $rawName = trim((string)$name);
    $isApi = isset($flags['api']);
    $isResource = isset($flags['resource']) || isset($flags['r']);

    switch ($type) {
      case 'controller':
        $this->makeController($rawName, $isResource, $isApi);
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
      case 'migration':
        $this->makeMigration($rawName);
        break;
      case 'seeder':
        $this->makeSeeder($rawName);
        break;
      default:
        echo "❌ Error: Tipo desconocido '{$type}'. Use controller, model, component, middleware, migration o seeder.\n";
        exit(1);
    }
  }

  /**
   * Genera un archivo de migración en `App/Database/Migrations/YYYY_MM_DD_HHMMSS_name.php`.
   *
   * @param string      $name     Nombre descriptivo de la migración (ej. `create_users_table` o `CreateUsersTable`).
   * @param string|null $basePath Ruta raíz destino opcional.
   * @return string Ruta relativa o absoluta del archivo creado (o existente).
   */
  public function makeMigration(string $name, ?string $basePath = null): string
  {
    $targetRoot = $this->resolveTargetBasePath($basePath);
    if ($basePath === null && $this->isFrameworkRepo && !$this->isCustomPath) {
      echo "ℹ️  Repositorio del framework ('eber/framework') detectado.\n";
      echo "   make:migration solo debe ejecutarse en proyectos derivados.\n";
      return '';
    }

    $cleanName = $this->normalizeMigrationName($name);
    if ($cleanName === '') {
      echo "❌ Error: Nombre de migración inválido '{$name}'.\n";
      exit(1);
    }

    $dir = $targetRoot . '/App/Database/Migrations';
    $this->ensureDir($dir);

    $timestamp = date('Y_m_d_His');
    $fileName = "{$timestamp}_{$cleanName}.php";
    $filePath = $dir . '/' . $fileName;
    $relativePath = "App/Database/Migrations/{$fileName}";

    if (file_exists($filePath)) {
      echo "⚠️  El archivo ya existe: {$filePath}\n";
      return $filePath;
    }

    $content = <<<'PHP'
<?php

return new class {
  /**
   * Ejecuta la migración.
   *
   * @param \PDO $pdo Conexión PDO activa.
   * @param string $driver Controlador de base de datos (mysql|pgsql|sqlite).
   * @return void
   */
  public function up(\PDO $pdo, string $driver): void
  {
    // TODO: Implementar cambios de esquema
  }

  /**
   * Revierte la migración.
   *
   * @param \PDO $pdo Conexión PDO activa.
   * @param string $driver Controlador de base de datos (mysql|pgsql|sqlite).
   * @return void
   */
  public function down(\PDO $pdo, string $driver): void
  {
    // TODO: Revertir cambios de esquema
  }
};

PHP;

    file_put_contents($filePath, $content);
    echo "✅ Migración creada con éxito: {$relativePath}\n";
    return $filePath;
  }

  /**
   * Genera una clase Seeder en `App/Database/Seeders/{Name}Seeder.php` (soporta subcarpetas).
   *
   * @param string      $name     Nombre del seeder (ej. `Users` o `Admin/UsersSeeder`).
   * @param string|null $basePath Ruta raíz destino opcional.
   * @return string Ruta del archivo creado (o existente).
   */
  public function makeSeeder(string $name, ?string $basePath = null): string
  {
    $targetRoot = $this->resolveTargetBasePath($basePath);
    if ($basePath === null && $this->isFrameworkRepo && !$this->isCustomPath) {
      echo "ℹ️  Repositorio del framework ('eber/framework') detectado.\n";
      echo "   make:seeder solo debe ejecutarse en proyectos derivados.\n";
      return '';
    }

    $parsed = $this->parseRelativeTarget($name);
    $subfolders = $parsed['subfolders'];
    $baseName = $parsed['baseName'];

    if (!str_ends_with($baseName, 'Seeder')) {
      $className = $baseName . 'Seeder';
    } else {
      $className = $baseName;
    }

    $namespace = 'App\\Database\\Seeders' . ($subfolders !== [] ? '\\' . implode('\\', $subfolders) : '');
    $relativeSubdir = $subfolders !== [] ? '/' . implode('/', $subfolders) : '';
    $dir = $targetRoot . '/App/Database/Seeders' . $relativeSubdir;
    $this->ensureDir($dir);

    $filePath = $dir . '/' . $className . '.php';
    $relativePath = 'App/Database/Seeders' . $relativeSubdir . '/' . $className . '.php';

    if (file_exists($filePath)) {
      echo "⚠️  El archivo ya existe: {$filePath}\n";
      return $filePath;
    }

    $content = <<<PHP
<?php

namespace {$namespace};

use PDO;

class {$className}
{
  /**
   * Ejecuta la carga inicial de datos del seeder.
   *
   * @param PDO \$pdo Conexión PDO activa.
   * @param string \$driver Controlador de base de datos (mysql|pgsql|sqlite).
   * @return void
   */
  public function run(PDO \$pdo, string \$driver): void
  {
    // TODO: Insertar datos iniciales con \$pdo->prepare(...)
  }
}

PHP;

    file_put_contents($filePath, $content);
    echo "✅ Seeder creado con éxito: {$relativePath}\n";
    return $filePath;
  }

  /**
   * Separa argumentos posicionales y banderas (`--flag` / `-f`) sin depender de su orden.
   *
   * @param array<int, string> $rawArgs Lista de argumentos sin el nombre del script.
   * @return array{positional: array<int, string>, flags: array<string, bool>}
   */
  private function parseCliArguments(array $rawArgs): array
  {
    $positional = [];
    $flags = [];

    foreach ($rawArgs as $arg) {
      $trimmed = trim((string)$arg);
      if ($trimmed === '') {
        continue;
      }
      if (str_starts_with($trimmed, '--')) {
        $flagName = strtolower(ltrim(substr($trimmed, 2), '-'));
        $eqPos = strpos($flagName, '=');
        if ($eqPos !== false) {
          $flagName = substr($flagName, 0, $eqPos);
        }
        if ($flagName !== '') {
          $flags[$flagName] = true;
        }
        continue;
      }
      if (str_starts_with($trimmed, '-') && strlen($trimmed) === 2) {
        $flags[strtolower(substr($trimmed, 1))] = true;
        continue;
      }
      $positional[] = $trimmed;
    }

    return [
      'positional' => $positional,
      'flags'      => $flags,
    ];
  }

  /**
   * Normaliza un nombre con subcarpetas opcionales (ej. "Admin/User" o "Menu.MenuHome").
   *
   * @param string $rawName   Nombre ingresado por CLI.
   * @param bool   $allowDots Si es true, convierte puntos en separadores de carpeta.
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

  /**
   * Crea un controlador en `App/Controllers/` con soporte de subcarpetas y flags `--resource` / `--api`.
   *
   * @param string $name     Nombre o ruta relativa del controlador.
   * @param bool   $resource Genera métodos CRUD web estándar con `view()` y `redirect()`.
   * @param bool   $api      Genera métodos CRUD REST JSON con `json()` y `jsonInput()`.
   * @return void
   */
  private function makeController(string $name, bool $resource = false, bool $api = false): void
  {
    $parsed = $this->parseRelativeTarget($name);
    $subfolders = $parsed['subfolders'];
    $baseName = $parsed['baseName'];

    if (!str_ends_with($baseName, 'Controllers') && !str_ends_with($baseName, 'Controller')) {
      $className = $baseName . 'Controllers';
    } else {
      $className = $baseName;
    }

    $stem = (string)preg_replace('/Controllers?$/', '', $className);
    if ($stem === '') {
      $stem = $baseName;
    }

    $namespace = 'App\\Controllers' . ($subfolders !== [] ? '\\' . implode('\\', $subfolders) : '');
    $relativeSubdir = $subfolders !== [] ? '/' . implode('/', $subfolders) : '';
    $dir = $this->basePath . '/App/Controllers' . $relativeSubdir;
    $this->ensureDir($dir);

    $filePath = $dir . '/' . $className . '.php';
    $relativePath = 'App/Controllers' . $relativeSubdir . '/' . $className . '.php';

    if (file_exists($filePath)) {
      echo "⚠️  El archivo ya existe: {$filePath}\n";
      return;
    }

    $viewPrefix = $subfolders !== []
      ? implode('.', array_map('strtolower', $subfolders)) . '.' . strtolower($stem)
      : $stem;
    $routeSlug = strtolower((string)preg_replace('/(?<!^)[A-Z]/', '-$0', $stem));
    $routePrefix = $subfolders !== []
      ? '/' . implode('/', array_map('strtolower', $subfolders)) . '/' . $routeSlug
      : '/' . $routeSlug;

    if ($api) {
      $methodsBlock = $this->buildApiControllerMethods($stem);
    } elseif ($resource) {
      $methodsBlock = $this->buildResourceControllerMethods($stem, $viewPrefix, $routePrefix);
    } else {
      $methodsBlock = <<<PHP
  /**
   * Acción principal del controlador.
   */
  public function index()
  {
    \$data = [
      'title' => '{$stem}'
    ];

    return \$this->view('{$viewPrefix}.index', \$data);
  }
PHP;
    }

    $content = <<<PHP
<?php

namespace {$namespace};

use Base\Control\Control;

class {$className} extends Control
{
{$methodsBlock}
}

PHP;

    file_put_contents($filePath, $content);
    $modeLabel = $api ? ' (API REST)' : ($resource ? ' (Resource CRUD)' : '');
    echo "✅ Controlador creado con éxito: {$relativePath}{$modeLabel}\n";
  }

  /**
   * Construye los métodos CRUD JSON estándar para un controlador `--api`.
   *
   * @param string $stem Nombre base del recurso.
   * @return string
   */
  private function buildApiControllerMethods(string $stem): string
  {
    return <<<PHP
  /**
   * Lista los recursos de {$stem}.
   *
   * @return never
   */
  public function index()
  {
    return \$this->json([
      'ok'      => true,
      'resource'=> '{$stem}',
      'data'    => [],
    ]);
  }

  /**
   * Muestra un recurso específico de {$stem}.
   *
   * @param string \$id Identificador del recurso.
   * @return never
   */
  public function show(string \$id)
  {
    return \$this->json([
      'ok'   => true,
      'id'   => \$id,
      'data' => null,
    ]);
  }

  /**
   * Crea un nuevo recurso de {$stem}.
   *
   * @param array|null \$requestData Datos de entrada capturados por Route.
   * @return never
   */
  public function store(?array \$requestData = null)
  {
    \$payload = \$requestData ?? \$this->jsonInput() ?? [];

    return \$this->json([
      'ok'      => true,
      'message' => 'Recurso creado correctamente',
      'data'    => \$payload,
    ], 201);
  }

  /**
   * Actualiza un recurso existente de {$stem}.
   *
   * @param string     \$id          Identificador del recurso.
   * @param array|null \$requestData Datos de entrada capturados por Route.
   * @return never
   */
  public function update(string \$id, ?array \$requestData = null)
  {
    \$payload = \$requestData ?? \$this->jsonInput() ?? [];

    return \$this->json([
      'ok'      => true,
      'id'      => \$id,
      'message' => 'Recurso actualizado correctamente',
      'data'    => \$payload,
    ]);
  }

  /**
   * Elimina un recurso específico de {$stem}.
   *
   * @param string \$id Identificador del recurso.
   * @return never
   */
  public function destroy(string \$id)
  {
    return \$this->json([
      'ok'      => true,
      'id'      => \$id,
      'message' => 'Recurso eliminado correctamente',
    ]);
  }
PHP;
  }

  /**
   * Construye los métodos CRUD web estándar para un controlador `--resource`.
   *
   * @param string $stem        Nombre base del recurso.
   * @param string $viewPrefix  Prefijo de vista con notación de puntos.
   * @param string $routePrefix Prefijo de URL base para redirecciones.
   * @return string
   */
  private function buildResourceControllerMethods(string $stem, string $viewPrefix, string $routePrefix): string
  {
    return <<<PHP
  /**
   * Muestra el listado de {$stem}.
   */
  public function index()
  {
    \$data = [
      'title' => '{$stem}',
      'items' => [],
    ];

    return \$this->view('{$viewPrefix}.index', \$data);
  }

  /**
   * Muestra el formulario de creación de {$stem}.
   */
  public function create()
  {
    \$data = [
      'title' => 'Crear {$stem}',
    ];

    return \$this->view('{$viewPrefix}.create', \$data);
  }

  /**
   * Almacena un nuevo registro de {$stem}.
   *
   * @param array|null \$requestData Datos enviados en la solicitud.
   */
  public function store(?array \$requestData = null)
  {
    \$payload = \$requestData ?? [];

    if (isset(\$_SERVER['HTTP_ACCEPT']) && str_contains((string)\$_SERVER['HTTP_ACCEPT'], 'application/json')) {
      return \$this->json(['ok' => true, 'data' => \$payload], 201);
    }

    return \$this->redirect('{$routePrefix}', 'Registro creado correctamente', 0, true);
  }

  /**
   * Muestra el detalle de un registro de {$stem}.
   *
   * @param string \$id Identificador del registro.
   */
  public function show(string \$id)
  {
    \$data = [
      'title' => 'Detalle de {$stem}',
      'id'    => \$id,
    ];

    return \$this->view('{$viewPrefix}.show', \$data);
  }

  /**
   * Muestra el formulario de edición de un registro de {$stem}.
   *
   * @param string \$id Identificador del registro.
   */
  public function edit(string \$id)
  {
    \$data = [
      'title' => 'Editar {$stem}',
      'id'    => \$id,
    ];

    return \$this->view('{$viewPrefix}.edit', \$data);
  }

  /**
   * Actualiza un registro existente de {$stem}.
   *
   * @param string     \$id          Identificador del registro.
   * @param array|null \$requestData Datos enviados en la solicitud.
   */
  public function update(string \$id, ?array \$requestData = null)
  {
    \$payload = \$requestData ?? [];

    if (isset(\$_SERVER['HTTP_ACCEPT']) && str_contains((string)\$_SERVER['HTTP_ACCEPT'], 'application/json')) {
      return \$this->json(['ok' => true, 'id' => \$id, 'data' => \$payload]);
    }

    return \$this->redirect('{$routePrefix}', 'Registro actualizado correctamente', 0, true);
  }

  /**
   * Elimina un registro de {$stem}.
   *
   * @param string \$id Identificador del registro.
   */
  public function destroy(string \$id)
  {
    if (isset(\$_SERVER['HTTP_ACCEPT']) && str_contains((string)\$_SERVER['HTTP_ACCEPT'], 'application/json')) {
      return \$this->json(['ok' => true, 'id' => \$id]);
    }

    return \$this->redirect('{$routePrefix}', 'Registro eliminado correctamente', 0, true);
  }
PHP;
  }

  /**
   * Crea un modelo en `App/Models/` con soporte de subcarpetas.
   *
   * @param string $name Nombre o ruta relativa del modelo.
   * @return void
   */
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

  /**
   * Crea un componente en `App/Components/` con soporte de subcarpetas.
   *
   * @param string $name Nombre o ruta relativa del componente.
   * @return void
   */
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

  /**
   * Crea un middleware en `App/Middleware/` con soporte de subcarpetas.
   *
   * @param string $name Nombre o ruta relativa del middleware.
   * @return void
   */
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

  /**
   * Normaliza un nombre de migración a formato `snake_case` seguro.
   *
   * @param string $name Nombre ingresado.
   * @return string
   */
  private function normalizeMigrationName(string $name): string
  {
    $trimmed = trim($name);
    $trimmed = (string)preg_replace('/\.php$/i', '', $trimmed);
    $trimmed = (string)preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', $trimmed);
    $snake = (string)preg_replace('/(?<!^)[A-Z]/', '_$0', $trimmed);
    $snake = strtolower((string)preg_replace('/[^a-zA-Z0-9]+/', '_', $snake));
    return trim($snake, '_');
  }

  /**
   * Resuelve la ruta raíz efectiva para métodos públicos con `$basePath` opcional.
   *
   * @param string|null $basePath Ruta personalizada o null.
   * @return string
   */
  private function resolveTargetBasePath(?string $basePath): string
  {
    if ($basePath !== null && trim($basePath) !== '') {
      return rtrim(str_replace('\\', '/', $basePath), '/');
    }
    return $this->basePath;
  }

  /**
   * Determina si la ruta indicada pertenece al repositorio del framework (`eber/framework`).
   *
   * @param string $path Ruta raíz a inspeccionar.
   * @return bool
   */
  private function detectFrameworkRepo(string $path): bool
  {
    $composerJsonPath = $path . '/composer.json';
    if (!is_file($composerJsonPath)) {
      return false;
    }

    $composerData = json_decode((string)@file_get_contents($composerJsonPath), true);
    return is_array($composerData) && (($composerData['name'] ?? '') === 'eber/framework');
  }

  /**
   * Garantiza que el directorio indicado exista.
   *
   * @param string $dir Ruta del directorio.
   * @return void
   */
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
