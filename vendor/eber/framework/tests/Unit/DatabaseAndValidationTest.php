<?php

require_once dirname(__DIR__) . '/bootstrap.php';

use Base\Database\Migrator;
use Base\Http\FormRequest;
use Base\Module\ValidatorModule;
use Core\Conexion;

$runner = new ModularSuiteRunner('Unit/DatabaseAndValidationTest');

$runner->test('Conexion::tryGetPdo() - Conexión SQLite aislada y fallo controlado', function (ModularSuiteRunner $r): void {
  $sqliteFile = $r->sandboxPath() . '/db_try_get.sqlite';
  $pdo = Conexion::tryGetPdo([
    'driver'      => 'sqlite',
    'sqlite_path' => $sqliteFile,
  ]);

  $r->assert($pdo instanceof \PDO, 'tryGetPdo debe retornar una instancia PDO válida para SQLite');
  $r->assertSame('sqlite', $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME), 'El driver PDO debe ser sqlite');

  $nullPdo = Conexion::tryGetPdo([
    'driver'   => 'mysql',
    'database' => '',
  ]);
  $r->assert($nullPdo === null, 'tryGetPdo sin base de datos configurada debe retornar null sin exit');
});

$runner->test('Migrator - Ejecución, estado y rollback en SQLite :memory:', function (ModularSuiteRunner $r): void {
  $pdo = new \PDO('sqlite::memory:');
  $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

  $migDir = $r->sandboxPath() . '/App/Database/Migrations';
  @mkdir($migDir, 0755, true);

  file_put_contents($migDir . '/2026_01_01_000001_create_posts_table.php', <<<'PHP'
<?php
return new class {
  public function up(\PDO $pdo, string $driver): void
  {
    $pdo->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL)');
  }
  public function down(\PDO $pdo, string $driver): void
  {
    $pdo->exec('DROP TABLE IF EXISTS posts');
  }
};
PHP);

  $migrator = new Migrator($pdo, $r->sandboxPath(), 'sqlite');
  $statusBefore = $migrator->status();
  $r->assert(count($statusBefore) === 1 && $statusBefore[0]['ran'] === false, 'La migración debe figurar pendiente inicialmente');

  $runRes = $migrator->migrate();
  $r->assert(count($runRes['executed']) === 1 && $runRes['batch'] === 1, 'migrate() debe ejecutar la migración en batch 1');

  $tableExists = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='posts'")->fetchColumn();
  $r->assertSame('posts', $tableExists, 'La tabla posts debe existir tras migrate()');

  $rbRes = $migrator->rollback(1);
  $r->assert(count($rbRes['rolled_back']) === 1, 'rollback() debe revertir el último lote');

  $tableAfter = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='posts'")->fetchColumn();
  $r->assert($tableAfter === false, 'La tabla posts debe eliminarse tras rollback()');
});

$runner->test('ValidatorModule::validate() - Reglas declarativas, errores y mensajes personalizados', function (ModularSuiteRunner $r): void {
  $ok = ValidatorModule::validate(
    [
      'name'                  => 'Ana María',
      'email'                 => 'ana@example.com',
      'age'                   => 25,
      'password'              => 'secret123',
      'password_confirmation' => 'secret123',
      'role'                  => 'editor',
      'bio'                   => null,
    ],
    [
      'name'     => 'required|string|min:3|max:50',
      'email'    => 'required|email',
      'age'      => 'required|integer|min:18|max:99',
      'password' => 'required|min:6|confirmed',
      'role'     => 'required|in:admin,editor,viewer',
      'bio'      => 'nullable|string|max:200',
    ]
  );

  $r->assert($ok['valid'] === true && empty($ok['errors']), 'Datos válidos deben superar validate()');
  $r->assertSame('ana@example.com', $ok['validated']['email'] ?? null, 'validated debe incluir campos validados');

  $bad = ValidatorModule::validate(
    ['email' => 'no-es-correo', 'age' => 12],
    ['name' => 'required', 'email' => 'required|email', 'age' => 'integer|min:18'],
    ['name.required' => 'Nombre obligatorio']
  );

  $r->assert($bad['valid'] === false && $bad['validated'] === [], 'Datos inválidos deben retornar valid=false y validated vacío');
  $r->assertSame('Nombre obligatorio', $bad['errors']['name'][0] ?? '', 'Debe respetar mensajes personalizados por campo.regla');
  $r->assert(!empty($bad['errors']['email']) && !empty($bad['errors']['age']), 'Debe reportar errores en email y age');
});

$runner->test('FormRequest - Autorización y extracción segura de datos validados', function (ModularSuiteRunner $r): void {
  $storeReq = new class extends FormRequest {
    public function authorize(): bool
    {
      return true;
    }

    public function rules(): array
    {
      return [
        'title' => 'required|string|min:3',
      ];
    }
  };

  $res = $storeReq->validate(['title' => 'Nuevo Artículo', 'is_admin' => true]);
  $r->assert($res['valid'] === true && !$storeReq->fails(), 'FormRequest válido no debe fallar');
  $r->assertSame(['title' => 'Nuevo Artículo'], $storeReq->validated(), 'validated() debe excluir campos no declarados en rules()');

  $deniedReq = new class extends FormRequest {
    public function authorize(): bool
    {
      return false;
    }

    public function rules(): array
    {
      return ['title' => 'required'];
    }
  };

  $deniedRes = $deniedReq->validate(['title' => 'Test']);
  $r->assert($deniedRes['valid'] === false && !$deniedReq->isAuthorized() && $deniedReq->fails(), 'FormRequest sin autorización debe fallar');
  $r->assert(!empty($deniedReq->errors()['_authorization']), 'Debe registrar error bajo _authorization');
});

exit($runner->finish() ? 0 : 1);
