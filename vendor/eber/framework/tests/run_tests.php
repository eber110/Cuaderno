<?php

/**
 * Suite de Pruebas Automatizadas — Eber Framework
 * 
 * Verifica las optimizaciones de arquitectura de las Fases 1, 2 y 3:
 * 1. Desacoplamiento de Builder y Conexion (Composición).
 * 2. ImgProcessModule independiente sin herencia de Builder.
 * 3. AnalyticsModule desacoplado con soporte genérico y retrocompatible.
 * 4. Zero-Config en SecurityModule para tablas SQL seguras.
 * 5. Control (viewClean, json, layouts y limpieza de deprecated).
 * 6. Session y AuthModule agnóstico de esquemas.
 * 7. SeoModule (personSchema, schemaJson).
 * 8. GeminiModule (cliente universal).
 * 9. GeoLocation (resolución híbrida).
 * 10. CLI MakeCli (generadores de código).
 * 11. Inicialización de estructura en InitAppStructure y recursos nativos.
 */

define('ROOT_PATH', str_replace('\\', '/', dirname(__DIR__)));

if (!defined('ENVIRONMENT')) {
  $_ENV['APP_ENV'] = 'testing';
  $_SERVER['APP_ENV'] = 'testing';
}

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../Base/ScriptComposer/MakeCli.php';
require_once __DIR__ . '/../Base/ScriptComposer/InitAppStructure.php';

class TestRunner
{
  private int $passed = 0;
  private int $failed = 0;
  private array $errors = [];

  public function runTest(string $name, callable $callback): void
  {
    echo "🧪 Probando: {$name}... ";
    try {
      $callback();
      echo "\033[32m[OK]\033[0m\n";
      $this->passed++;
    } catch (\Throwable $e) {
      echo "\033[31m[FALLÓ]\033[0m\n";
      echo "   ⚠️  Error: " . $e->getMessage() . " en " . $e->getFile() . ":" . $e->getLine() . "\n";
      $this->failed++;
      $this->errors[] = ['test' => $name, 'error' => $e->getMessage()];
    }
  }

  public function assert(bool $condition, string $message = 'La aserción falló'): void
  {
    if (!$condition) {
      throw new \Exception($message);
    }
  }

  public function summary(): bool
  {
    echo "\n" . str_repeat('=', 60) . "\n";
    echo "📊 RESUMEN DE PRUEBAS DEL FRAMEWORK:\n";
    echo "   ✅ Exitosas: {$this->passed}\n";
    echo "   ❌ Fallidas: {$this->failed}\n";
    echo str_repeat('=', 60) . "\n";

    if ($this->failed > 0) {
      echo "\n❌ Pruebas con fallos:\n";
      foreach ($this->errors as $err) {
        echo " - {$err['test']}: {$err['error']}\n";
      }
      return false;
    }

    echo "\n✨ ¡Todas las pruebas del framework pasaron satisfactoriamente!\n";
    return true;
  }
}

$runner = new TestRunner();

// Helper interno para limpiar directorios temporales de pruebas
function frameTestRmDir(string $dirPath): void
{
  if (!is_dir($dirPath)) {
    return;
  }
  foreach (scandir($dirPath) ?: [] as $item) {
    if ($item === '.' || $item === '..') {
      continue;
    }
    $target = $dirPath . '/' . $item;
    is_dir($target) ? frameTestRmDir($target) : @unlink($target);
  }
  @rmdir($dirPath);
}

$rmDirRecursive = static function (string $dirPath): void {
  frameTestRmDir($dirPath);
};

// Helper interno para ejecutar pruebas en subproceso PHP aislado
$runSecSubprocess = static function (string $phpCode): array {
  $tmpScript = tempnam(sys_get_temp_dir(), 'frame_sec_test_');
  if ($tmpScript === false) {
    return ['code' => 1, 'output' => 'No se pudo crear script temporal'];
  }
  $scriptPath = $tmpScript . '.php';
  @rename($tmpScript, $scriptPath);
  file_put_contents($scriptPath, "<?php\n" . $phpCode);
  $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($scriptPath) . ' 2>&1';
  $out = [];
  $exitCode = 1;
  exec($cmd, $out, $exitCode);
  @unlink($scriptPath);
  return ['code' => $exitCode, 'output' => implode("\n", $out)];
};

// =========================================================================
// 1. BUILDER & CONEXION (COMPOSICIÓN)
// =========================================================================
$runner->runTest("Builder - Desacoplamiento de Conexion (Composición)", function () use ($runner) {
  $reflection = new \ReflectionClass(\Base\Builder\Builder::class);
  $runner->assert(
    $reflection->getParentClass() === false,
    "Builder no debe heredar de ninguna clase (no debe hacer 'extends Conexion')"
  );

  // Inyección de PDO en memoria para probar Builder
  $sqlitePdo = new \PDO('sqlite::memory:');
  $sqlitePdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
  $sqlitePdo->exec("CREATE TABLE test_users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, active INTEGER)");

  $builder = new \Base\Builder\Builder('test_users', $sqlitePdo);

  // Insert
  $id = $builder->insert(['name' => 'John Doe', 'email' => 'john@example.com', 'active' => 1]);
  $runner->assert($id == 1, "Insert debe retornar el ID generado");

  // Select con where y first
  $builder2 = new \Base\Builder\Builder('test_users', $sqlitePdo);
  $res = $builder2->where('email', 'john@example.com')->first();
  $row = $res[0] ?? $res;
  $runner->assert($row !== null && $row['name'] === 'John Doe', "first() debe retornar la fila insertada");

  // Count y exists
  $builder3 = new \Base\Builder\Builder('test_users', $sqlitePdo);
  $count = $builder3->where('active', 1)->count();
  $runner->assert($count === 1, "count() debe retornar 1");

  $builder4 = new \Base\Builder\Builder('test_users', $sqlitePdo);
  $exists = $builder4->where('name', 'John Doe')->exists();
  $runner->assert($exists === true, "exists() debe retornar true");

  // Update
  $builder5 = new \Base\Builder\Builder('test_users', $sqlitePdo);
  $builder5->update('id', 1, ['name' => 'Jane Doe']);

  $builder6 = new \Base\Builder\Builder('test_users', $sqlitePdo);
  $updRes = $builder6->where('id', 1)->first();
  $updatedRow = $updRes[0] ?? $updRes;
  $runner->assert($updatedRow['name'] === 'Jane Doe', "El nombre debe estar actualizado a Jane Doe");

  // get() fluido
  $builder7 = new \Base\Builder\Builder('test_users', $sqlitePdo);
  $rows = $builder7->select('*')->get();
  $runner->assert(is_array($rows) && count($rows) === 1, "get() debe retornar todos los registros");

  // Transacciones en Builder vía PDO inyectado
  $builder8 = new \Base\Builder\Builder('test_users', $sqlitePdo);
  $builder8->beginTransaction();
  $builder8->insert(['name' => 'Rollback User', 'email' => 'rb@example.com', 'active' => 0]);
  $builder8->rollback();

  $builder9 = new \Base\Builder\Builder('test_users', $sqlitePdo);
  $rbCount = $builder9->where('email', 'rb@example.com')->count();
  $runner->assert($rbCount === 0, "El usuario insertado dentro del rollback no debe existir");

  // Verificar que Conexion::setConnection permite a Builder usar la conexión global sin inyección directa
  \Core\Conexion::setConnection($sqlitePdo);
  $runner->assert(\Core\Conexion::getPdo() === $sqlitePdo, "Conexion::getPdo() debe retornar el PDO inyectado");

  $builderDefault = new \Base\Builder\Builder('test_users');
  $defaultCount = $builderDefault->where('name', 'Jane Doe')->count();
  $runner->assert($defaultCount === 1, "Builder instanciado sin PDO debe obtener la conexión global de Conexion::getPdo()");

  // Reset de conexión y validación de excepción amigable en lugar de Fatal Error on null
  \Core\Conexion::resetConnection();
  $runner->assert(\Core\Conexion::getLastError() === null, "resetConnection debe limpiar el último error");

  // Prueba con conexión nula para validar PDOException informativa
  $builderSinPdo = new class('test_users') extends \Base\Builder\Builder {
    public function pdo_conexion(): ?\PDO { return null; }
  };

  $exLanzada = false;
  try {
    $builderSinPdo->first();
  } catch (\PDOException $e) {
    $exLanzada = str_contains($e->getMessage(), 'No hay conexión activa');
  } catch (\Throwable $t) {
    $exLanzada = false;
  }
  $runner->assert($exLanzada === true, "Builder debe arrojar PDOException informativa si no hay conexión en lugar de un Fatal Error on null");

  // Restaurar conexión para siguientes pruebas
  \Core\Conexion::resetConnection();
});

// =========================================================================
// 2. IMGPROCESSMODULE (DESACOPLADO DE BUILDER)
// =========================================================================
$runner->runTest("ImgProcessModule - Desacoplado de Builder", function () use ($runner) {
  $reflection = new \ReflectionClass(\Base\Module\ImgProcessModule::class);
  $runner->assert(
    $reflection->getParentClass() === false,
    "ImgProcessModule no debe heredar de Builder"
  );

  $tmpImgDir = str_replace('\\', '/', sys_get_temp_dir() . '/frame_img_test_' . uniqid());
  try {
    $imgModule = new \Base\Module\ImgProcessModule('', $tmpImgDir);
    $runner->assert(is_object($imgModule), "ImgProcessModule debe instanciarse correctamente sin requerir conexión a BD");
    $runner->assert(method_exists($imgModule, 'record_img_disk'), "ImgProcessModule debe tener el método record_img_disk");
    $runner->assert(method_exists($imgModule, 'save_img_disk'), "ImgProcessModule debe tener el método save_img_disk");
    $runner->assert(method_exists($imgModule, 'createThumbnail'), "ImgProcessModule debe tener el método createThumbnail");
  } finally {
    frameTestRmDir($tmpImgDir);
  }
});

// =========================================================================
// 3. ANALYTICS MODULE (DESACOPLADO Y RETROCOMPATIBLE)
// =========================================================================
$runner->runTest("AnalyticsModule - SQLite desacoplado y retrocompatibilidad", function () use ($runner) {
  $tempDb = sys_get_temp_dir() . '/test_analytics_' . uniqid() . '.sqlite';
  $testPdo = new \PDO("sqlite:" . $tempDb);
  $testPdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
  \Base\Module\AnalyticsModule::setPdo($testPdo);

  // Probar nuevo sistema de eventos genéricos
  $loggedEvent = \Base\Module\AnalyticsModule::logEvent('page_view', 'post_100', ['referrer' => 'google.com']);
  $runner->assert($loggedEvent === true, "logEvent() debe registrar eventos correctamente");

  $eventSummary = \Base\Module\AnalyticsModule::getEventSummary('page_view');
  $runner->assert(isset($eventSummary['total_events']) && $eventSummary['total_events'] >= 1, "getEventSummary() debe contabilizar el evento");

  // Probar métodos retrocompatibles de analíticas de perfiles
  $loggedProfile = \Base\Module\AnalyticsModule::logProfileView('profile_999', [
    'ip_address' => '127.0.0.1',
    'device_type' => 'Desktop',
    'browser' => 'Chrome',
    'country_code' => 'CL',
    'referrer' => 'Direct'
  ]);
  $runner->assert($loggedProfile === true, "logProfileView() debe funcionar por retrocompatibilidad");

  $loggedClick = \Base\Module\AnalyticsModule::logLinkClick('profile_999', 'link_123', ['country_code' => 'CL']);
  $runner->assert($loggedClick === true, "logLinkClick() debe funcionar por retrocompatibilidad");

  $summary = \Base\Module\AnalyticsModule::getProfileSummary('profile_999');
  $runner->assert(isset($summary['total_views']) && $summary['total_views'] >= 1, "getProfileSummary() debe retornar vistas");
  $runner->assert(isset($summary['total_clicks']) && $summary['total_clicks'] >= 1, "getProfileSummary() debe retornar clicks");

  // Reset y eliminación de archivo temporal
  \Base\Module\AnalyticsModule::setPdo(null);
  $testPdo = null;
  if (file_exists($tempDb)) {
    @unlink($tempDb);
  }
});

// =========================================================================
// 4. SECURITY MODULE (ZERO-CONFIG SQL TABLE WHITELIST)
// =========================================================================
$runner->runTest("SecurityModule - Zero-Config de tablas SQL", function () use ($runner) {
  // Nombres válidos y seguros deben permitirse automáticamente
  $runner->assert(\Base\Module\SecurityModule::isAllowedTable('users') === true, "users debe ser permitida");
  $runner->assert(\Base\Module\SecurityModule::isAllowedTable('custom_ecommerce_invoices_2026') === true, "custom_ecommerce_invoices_2026 debe ser permitida");
  $runner->assert(\Base\Module\SecurityModule::validateTableName('products') === 'products', "validateTableName debe retornar el nombre normalizado");

  // Inyecciones SQL maliciosas deben rechazarse
  $runner->assert(\Base\Module\SecurityModule::isAllowedTable('users; DROP TABLE users') === false, "Inyección SQL con punto y coma debe ser rechazada");
  $runner->assert(\Base\Module\SecurityModule::isAllowedTable('users --') === false, "Inyección SQL con comentarios debe ser rechazada");
  $runner->assert(\Base\Module\SecurityModule::isAllowedTable('admin\' OR \'1\'=\'1') === false, "Inyección SQL con comillas debe ser rechazada");

  // addAllowedTable debe ejecutarse sin errores
  \Base\Module\SecurityModule::addAllowedTable('new_custom_table');
  $runner->assert(\Base\Module\SecurityModule::isAllowedTable('new_custom_table') === true, "addAllowedTable debe seguir funcionando");
});

// =========================================================================
// 5. SESSION & AUTHMODULE (AGNOSTIC AUTH)
// =========================================================================
$runner->runTest("Session & AuthModule - Autenticación desacoplada y hashing seguro", function () use ($runner) {
  // Password hashing y verificación
  $password = 'Secret123!';
  $hash = \Base\Module\AuthModule::hashPassword($password);
  $runner->assert(is_string($hash) && strlen($hash) > 20, "hashPassword debe generar un hash seguro");
  $runner->assert(\Base\Module\AuthModule::verifyPassword($password, $hash) === true, "verifyPassword debe validar la contraseña correcta");
  $runner->assert(\Base\Module\AuthModule::verifyPassword('wrong_password', $hash) === false, "verifyPassword debe rechazar contraseñas incorrectas");

  // Resolver de roles desacoplado en Session
  \Base\Module\Session::setRoleResolver(function ($user, $sessionData) {
    if (($sessionData['email'] ?? '') === 'admin@example.com') {
      return ['role_id' => 1, 'role_name' => 'superadmin'];
    }
    return ['role_id' => 2, 'role_name' => 'member'];
  });

  $adminRole = \Base\Module\Session::role(['email' => 'admin@example.com']);
  $runner->assert($adminRole['role_name'] === 'superadmin', "Resolver de roles personalizado debe devolver superadmin");

  $userRole = \Base\Module\Session::role(['email' => 'user@example.com']);
  $runner->assert($userRole['role_name'] === 'member', "Resolver de roles personalizado debe devolver member");

  // Fallback seguro sin resolver
  \Base\Module\Session::setRoleResolver(null);
  $fallbackRole = \Base\Module\Session::role();
  $runner->assert($fallbackRole['role_name'] === 'guest', "Sin resolver ni sesión, el rol por defecto debe ser guest");
});

// =========================================================================
// 6. CONTROL (VIEWCLEAN, JSON, REDIRECT & LAYOUTS)
// =========================================================================
$runner->runTest("Control - Métodos viewClean, json, redirect y layouts", function () use ($runner, $runSecSubprocess, $rmDirRecursive) {
  // Verificar existencia de métodos modernos
  $reflection = new \ReflectionClass(\Base\Control\Control::class);
  $runner->assert($reflection->hasMethod('viewClean'), "Control debe contar con viewClean()");
  $runner->assert($reflection->hasMethod('json'), "Control debe contar con json()");
  $runner->assert($reflection->hasMethod('redirect'), "Control debe contar con redirect()");

  // Ejecutar renderizado en sandbox temporal aislado para nunca crear /App en el framework
  $sandbox = str_replace('\\', '/', sys_get_temp_dir() . '/frame_ctrl_test_' . uniqid());
  try {
    $tempViewDir = $sandbox . '/App/Views/TestDummy';
    @mkdir($tempViewDir, 0755, true);
    file_put_contents($tempViewDir . '/dummy.php', '<?php echo "Hola " . ($name ?? "Mundo"); ?>');

    $sandboxLit = var_export($sandbox, true);
    $rootLit = var_export(ROOT_PATH, true);
    $res = $runSecSubprocess(<<<PHP
define('ROOT_PATH', {$sandboxLit});
require_once {$rootLit} . '/vendor/autoload.php';
require_once {$rootLit} . '/config.php';
\$controller = new class extends \\Base\\Control\\Control {
  public function testViewClean(string \$viewPath, array \$data = []): string
  {
    return \$this->viewClean(\$viewPath, \$data);
  }
};
echo \$controller->testViewClean('TestDummy.dummy', ['name' => 'Eber']);
PHP);

    $runner->assert($res['code'] === 0 && trim($res['output']) === 'Hola Eber', "viewClean debe renderizar la vista sin doctype ni layout (salida: " . $res['output'] . ")");
  } finally {
    $rmDirRecursive($sandbox);
  }
});

// =========================================================================
// 7. SEOMODULE (SCHEMAS Y METAS)
// =========================================================================
$runner->runTest("SeoModule - Estructura JSON-LD y personSchema", function () use ($runner) {
  $personSchema = \Base\Module\SeoModule::personSchema([
    'name' => 'Juan Perez',
    'url' => 'https://juanperez.com',
    'jobTitle' => 'Arquitecto de Software',
    'knowsAbout' => ['PHP', 'Architecture']
  ]);

  $runner->assert(str_contains($personSchema, '<script type="application/ld+json">'), "personSchema debe envolver el script JSON-LD");
  $runner->assert(str_contains($personSchema, '"name": "Juan Perez"'), "personSchema debe incluir el nombre");
  $runner->assert(str_contains($personSchema, '"jobTitle": "Arquitecto de Software"'), "personSchema debe incluir jobTitle");

  // OpenGraph tamaños recomendados por defecto (1200x630)
  $ogDefault = \Base\Module\SeoModule::openGraph(['image' => 'https://example.com/test.jpg']);
  $runner->assert(str_contains($ogDefault, '<meta property="og:image:width" content="1200" />'), "openGraph por defecto debe tener ancho 1200");
  $runner->assert(str_contains($ogDefault, '<meta property="og:image:height" content="630" />'), "openGraph por defecto debe tener alto 630");

  // OpenGraph respetando tamaños personalizados
  $ogCustom = \Base\Module\SeoModule::openGraph([
    'image' => 'https://example.com/test.jpg',
    'image_width' => 800,
    'image_height' => 450
  ]);
  $runner->assert(str_contains($ogCustom, '<meta property="og:image:width" content="800" />'), "openGraph personalizado debe respetar ancho 800");
  $runner->assert(str_contains($ogCustom, '<meta property="og:image:height" content="450" />'), "openGraph personalizado debe respetar alto 450");
});

// =========================================================================
// 8. GEMINIMODULE (UNIVERSAL AI CLIENT)
// =========================================================================
$runner->runTest("GeminiModule - Cliente universal de IA", function () use ($runner) {
  $reflection = new \ReflectionClass(\Base\Module\GeminiModule::class);
  $runner->assert($reflection->hasMethod('generate'), "GeminiModule debe contar con método generate()");
  $runner->assert($reflection->hasMethod('prompt'), "GeminiModule debe contar con método estático prompt()");
  $runner->assert($reflection->hasMethod('generateSummary'), "GeminiModule debe conservar generateSummary() por retrocompatibilidad");
});

// =========================================================================
// 9. GEOLOCATION (RESOLVER HÍBRIDO)
// =========================================================================
$runner->runTest("GeoLocation - Servicio híbrido de resolución geográfica", function () use ($runner) {
  // Consulta de IP local/privada debe retornar datos por defecto seguros
  $result = \Base\Module\GeoLocation::resolve('127.0.0.1');
  $runner->assert(is_array($result), "resolve() debe retornar un array");
  $runner->assert(isset($result['country_code']), "El resultado debe contener country_code");
  $runner->assert(isset($result['city_name']), "El resultado debe contener city_name");
});

// =========================================================================
// 10. CLI MAKE GENERATORS
// =========================================================================
$runner->runTest("MakeCli - Generadores de código CLI", function () use ($runner) {
  $runner->assert(class_exists('MakeCli'), "MakeCli debe existir");

  // Probar en un sandbox temporal aislado para no generar /App en el framework
  $sandbox = str_replace('\\', '/', sys_get_temp_dir() . '/frame_make_sandbox_' . uniqid());
  @mkdir($sandbox, 0755, true);

  // Probar generación de controlador temporal
  $dummyController = 'PruebaTest';
  $controllerPath = $sandbox . '/App/Controllers/' . $dummyController . 'Controllers.php';

  \MakeCli::make('controller', $dummyController, $sandbox);
  $runner->assert(file_exists($controllerPath), "make:controller debe crear el archivo del controlador en sandbox");
  $content = file_get_contents($controllerPath);
  $runner->assert(str_contains($content, "class {$dummyController}Controllers extends Control"), "El controlador generado debe extender Control");

  // Probar generación de modelo temporal
  $dummyModel = 'PruebaTest';
  $modelPath = $sandbox . '/App/Models/' . $dummyModel . 'Models.php';

  \MakeCli::make('model', $dummyModel, $sandbox);
  $runner->assert(file_exists($modelPath), "make:model debe crear el archivo del modelo en sandbox");
  $modelContent = file_get_contents($modelPath);
  $runner->assert(str_contains($modelContent, "class {$dummyModel}Models extends Builder"), "El modelo generado debe extender Builder");

  // Limpiar sandbox temporal
  $cleanSandbox = function (string $dirPath) use (&$cleanSandbox): void {
    if (!is_dir($dirPath)) return;
    foreach (scandir($dirPath) ?: [] as $item) {
      if ($item === '.' || $item === '..') continue;
      $target = $dirPath . '/' . $item;
      is_dir($target) ? $cleanSandbox($target) : @unlink($target);
    }
    @rmdir($dirPath);
  };
  $cleanSandbox($sandbox);
});

// =========================================================================
// 11. INITAPPSTRUCTURE & RECURSOS NATIVOS
// =========================================================================
$runner->runTest("InitAppStructure - Reconstrucción completa de /App desde /Resources", function () use ($runner) {
  $chartsDir = ROOT_PATH . '/Resources/Library/Charts';
  $runner->assert(is_dir($chartsDir), "Resources/Library/Charts debe existir en el framework");
  $runner->assert(file_exists($chartsDir . '/charts.js'), "Resources/Library/Charts/charts.js debe existir");
  $runner->assert(file_exists($chartsDir . '/charts.css'), "Resources/Library/Charts/charts.css debe existir");
  $runner->assert(file_exists(ROOT_PATH . '/Resources/Config/config.php'), "Resources/Config/config.php debe existir");

  // 1. Probar que en el repositorio del framework no se genera /App
  $fwInit = new \InitAppStructure();
  ob_start();
  $fwResult = $fwInit->create();
  ob_end_clean();
  $runner->assert($fwResult === true, "InitAppStructure::create() en el repo del framework debe retornar true sin errores");
  $runner->assert(!is_dir(ROOT_PATH . '/App'), "InitAppStructure no debe crear /App en el repositorio del framework");

  // 2. Probar reconstrucción completa de /App en un sandbox temporal de proyecto derivado
  $sandbox = str_replace('\\', '/', sys_get_temp_dir() . '/frame_init_sandbox_' . uniqid());
  @mkdir($sandbox, 0755, true);

  $init = new \InitAppStructure($sandbox);
  ob_start();
  $result = $init->create();
  ob_end_clean();
  $runner->assert($result === true, "InitAppStructure::create() debe ejecutarse sin errores en sandbox");

  // Verificar directorios vacíos de Segment y archivos base copiados desde Resources
  $runner->assert(is_dir($sandbox . '/App/Segment/Form'), "App/Segment/Form debe crearse");
  $runner->assert(is_dir($sandbox . '/App/Segment/Menu'), "App/Segment/Menu debe crearse");
  $runner->assert(is_dir($sandbox . '/App/Segment/Template'), "App/Segment/Template debe crearse");
  $runner->assert(file_exists($sandbox . '/App/Config/config.php'), "App/Config/config.php debe copiarse desde Resources");
  $runner->assert(file_exists($sandbox . '/App/Config/CookieConfiguration.php'), "App/Config/CookieConfiguration.php debe copiarse desde Resources");
  $runner->assert(file_exists($sandbox . '/App/Middleware/MiddlewareInterface/MiddlewareInterface.php'), "MiddlewareInterface.php debe copiarse desde Resources");
  $runner->assert(file_exists($sandbox . '/App/Public/Css/_configTheme.css'), "_configTheme.css debe copiarse desde Resources");
  $runner->assert(file_exists($sandbox . '/App/Route/web.php'), "App/Route/web.php debe copiarse desde Resources");

  // Limpiar sandbox temporal
  $cleanSandbox = function (string $dirPath) use (&$cleanSandbox): void {
    if (!is_dir($dirPath)) return;
    foreach (scandir($dirPath) ?: [] as $item) {
      if ($item === '.' || $item === '..') continue;
      $target = $dirPath . '/' . $item;
      is_dir($target) ? $cleanSandbox($target) : @unlink($target);
    }
    @rmdir($dirPath);
  };
  $cleanSandbox($sandbox);
});

// =========================================================================
// 12. JIT CSS - CONTAINERRULE
// =========================================================================
$runner->runTest("Jit CSS - ContainerRule (anchos responsivos 90%, 96%, 95%)", function () use ($runner) {
  $rule = new \Base\LibraryCssJit\ContainerRule();

  $containerCss = $rule->processWord('container');
  $runner->assert(str_contains($containerCss, '.container { max-width: 90%;'), "El contenedor base .container debe tener max-width: 90%");

  $deskCss = $rule->processWord('container-desk');
  $runner->assert(str_contains($deskCss, '.container-desk { max-width: 90%;') && str_contains($deskCss, '@media screen and (min-width: 993px)'), "container-desk debe tener max-width: 90% con media query desk");

  $midCss = $rule->processWord('container-mid');
  $runner->assert(str_contains($midCss, '.container-mid { max-width: 96%;') && str_contains($midCss, '@media screen and (min-width: 577px) and (max-width: 992px)'), "container-mid debe tener max-width: 96% con media query mid");

  $smlCss = $rule->processWord('container-sml');
  $runner->assert(str_contains($smlCss, '.container-sml { max-width: 95%;') && str_contains($smlCss, '@media screen and (max-width: 576px)'), "container-sml debe tener max-width: 95% con media query sml");
});

// =========================================================================
// 13. JIT CSS - BORDERRULE
// =========================================================================
$runner->runTest("Jit CSS - BorderRule (bordes .border1..N, .border-b-1..N y direccionales ligados a _configTheme.css)", function () use ($runner) {
  $rule = new \Base\LibraryCssJit\BorderRule();

  $b1 = $rule->processWord('border1');
  $runner->assert(str_contains($b1, '.border1 { border: 1px solid var(--back-color); }'), "border1 debe usar var(--back-color)");

  $b2 = $rule->processWord('border2');
  $runner->assert(str_contains($b2, '.border2 { border: 1px solid var(--back-color2); }'), "border2 debe usar var(--back-color2)");

  $b6 = $rule->processWord('border6');
  $runner->assert(str_contains($b6, '.border6 { border: 1px solid var(--back-color6); }'), "border6 debe usar var(--back-color6)");

  $b8 = $rule->processWord('border8');
  $runner->assert(str_contains($b8, '.border8 { border: 1px solid var(--back-color8); }'), "border8 debe usar var(--back-color8)");

  $bb1 = $rule->processWord('border-b-1');
  $runner->assert(str_contains($bb1, '.border-b-1 { border-bottom: 1px solid var(--back-color); }'), "border-b-1 debe usar border-bottom con var(--back-color)");

  $bb3 = $rule->processWord('border-b-3');
  $runner->assert(str_contains($bb3, '.border-b-3 { border-bottom: 1px solid var(--back-color3); }'), "border-b-3 debe usar border-bottom con var(--back-color3)");

  $bt2 = $rule->processWord('border-t-2');
  $runner->assert(str_contains($bt2, '.border-t-2 { border-top: 1px solid var(--back-color2); }'), "border-t-2 debe usar border-top");

  $bbSml = $rule->processWord('border-b-1-sml');
  $runner->assert(str_contains($bbSml, '@media screen and (max-width: 576px)') && str_contains($bbSml, 'border-bottom: 1px solid var(--back-color);'), "border-b-1-sml debe incluir media query móvil");

  $bw2 = $rule->processWord('border-w2');
  $runner->assert(str_contains($bw2, '.border-w2 { border-width: 2px !important; }'), "border-w2 debe definir border-width: 2px");
});

// =========================================================================
// 14. JIT CSS - TEXTSTYLERULE
// =========================================================================
$runner->runTest("Jit CSS - TextStyleRule (stroke, gradientes multidireccionales, sombras y efectos)", function () use ($runner) {
  $rule = new \Base\LibraryCssJit\TextStyleRule();

  // 1. Text Stroke sin fondo
  $stroke1 = $rule->processWord('text-stroke1');
  $runner->assert(str_contains($stroke1, '-webkit-text-stroke: 1px var(--back-color);') && str_contains($stroke1, 'color: transparent;'), "text-stroke1 debe tener borde de color y color transparente");

  $strokeW2 = $rule->processWord('text-stroke1-w2');
  $runner->assert(str_contains($strokeW2, '-webkit-text-stroke: 2px var(--back-color);'), "text-stroke1-w2 debe permitir ancho de trazo");

  // 1b. Text Stroke con relleno y orden de pintura optimizado (paint-order)
  $strokeFill = $rule->processWord('text-stroke-fill1-w2');
  $runner->assert(str_contains($strokeFill, '-webkit-text-stroke: 2px var(--back-color);') && str_contains($strokeFill, 'paint-order: stroke fill;'), "text-stroke-fill1-w2 debe incluir paint-order: stroke fill");

  // 1c. Text Outline unificado
  $outline = $rule->processWord('text-outline1-w2');
  $runner->assert(str_contains($outline, 'text-shadow:') && str_contains($outline, 'var(--back-color)'), "text-outline1-w2 debe generar sombra de contorno exterior");

  // 2. Text Gradient
  $gradR = $rule->processWord('text-gradient-r-1-2');
  $runner->assert(str_contains($gradR, 'linear-gradient(to right, var(--back-color), var(--back-color2))') && str_contains($gradR, '-webkit-background-clip: text;'), "text-gradient-r-1-2 debe ser degradado de izquierda a derecha clip text");

  $gradCenter = $rule->processWord('text-gradient-center-1-3');
  $runner->assert(str_contains($gradCenter, 'radial-gradient(circle, var(--back-color), var(--back-color3))'), "text-gradient-center debe ser gradiente radial");

  $gradB = $rule->processWord('text-gradient-b-1');
  $runner->assert(str_contains($gradB, 'linear-gradient(to bottom, var(--back-color),'), "text-gradient-b-1 debe calcular degradado vertical");

  // 3. Sombras de texto (opacidad negra y colores temáticos)
  $shadowOp = $rule->processWord('text-shadow-op40');
  $runner->assert(str_contains($shadowOp, 'rgba(0, 0, 0, 0.4)'), "text-shadow-op40 debe tener opacidad 0.4");

  $shadowColor = $rule->processWord('text-shadow2-lg');
  $runner->assert(str_contains($shadowColor, 'var(--back-color2)'), "text-shadow2-lg debe usar var(--back-color2)");

  // 4. Efectos sugeridos (Glow, 3D, Shimmer, Blur)
  $glow = $rule->processWord('text-glow1');
  $runner->assert(str_contains($glow, '0 0 5px var(--back-color)'), "text-glow1 debe generar efecto neón");

  $d3 = $rule->processWord('text-3d-1');
  $runner->assert(str_contains($d3, 'color-mix(in srgb, var(--back-color)'), "text-3d-1 debe generar sombreado 3D temático");

  $shimmer = $rule->processWord('text-shimmer2');
  $runner->assert(str_contains($shimmer, 'linear-gradient(90deg, var(--back-color2)'), "text-shimmer2 debe generar gradiente metálico");

  $blur = $rule->processWord('text-blur');
  $runner->assert(str_contains($blur, 'filter: blur(4px)'), "text-blur debe desenfocar texto");

  // 5. Dirección, espejo y rotación de texto (con propiedades CSS independientes para convivir con animaciones)
  $mirror = $rule->processWord('text-mirror');
  $runner->assert(str_contains($mirror, 'scale: -1 1;'), "text-mirror debe aplicar propiedad CSS scale: -1 1");

  $mirrorY = $rule->processWord('text-mirror-y');
  $runner->assert(str_contains($mirrorY, 'scale: 1 -1;'), "text-mirror-y debe aplicar scale: 1 -1");

  $inverted = $rule->processWord('text-inverted');
  $runner->assert(str_contains($inverted, 'rotate: 180deg;'), "text-inverted debe aplicar rotate: 180deg");
  $runner->assert(str_contains($inverted, '--text-rotate: 180deg;'), "text-inverted debe definir variable --text-rotate: 180deg");

  $rot90 = $rule->processWord('text-rotate-90');
  $runner->assert(str_contains($rot90, 'rotate: 90deg;'), "text-rotate-90 debe aplicar rotate: 90deg");
  $runner->assert(str_contains($rot90, '--text-rotate: 90deg;'), "text-rotate-90 debe definir variable --text-rotate: 90deg");

  $rot180 = $rule->processWord('text-rotate-180');
  $runner->assert(str_contains($rot180, 'rotate: 180deg;'), "text-rotate-180 debe aplicar rotate: 180deg");

  $rotN90 = $rule->processWord('text-rotate-n90');
  $runner->assert(str_contains($rotN90, 'rotate: -90deg;'), "text-rotate-n90 debe aplicar propiedad CSS independiente rotate: -90deg");
  $runner->assert(str_contains($rotN90, '--text-rotate: -90deg;'), "text-rotate-n90 debe definir variable --text-rotate: -90deg");

  $normal = $rule->processWord('text-normal');
  $runner->assert(str_contains($normal, 'rotate: 0deg !important;'), "text-normal debe resetear rotate");
  $runner->assert(str_contains($normal, 'scale: 1 1 !important;'), "text-normal debe resetear scale");

  $vertical = $rule->processWord('text-vertical');
  $runner->assert(str_contains($vertical, 'writing-mode: vertical-rl;'), "text-vertical debe activar modo de escritura vertical-rl");

  $upright = $rule->processWord('text-upright');
  $runner->assert(str_contains($upright, 'text-orientation: upright;'), "text-upright debe apilar caracteres verticalmente de pie");
});

// =========================================================================
// 15. JIT CSS - PROVISIONSRULE (W-AUTO, W-FIT, H-AUTO, H-FIT)
// =========================================================================
$runner->runTest("Jit CSS - ProvisionsRule (w-auto, w-fit, h-auto, h-fit y responsive)", function () use ($runner) {
  $rule = new \Base\LibraryCssJit\ProvisionsRule();

  $wAuto = $rule->processWord('w-auto');
  $runner->assert(str_contains($wAuto, 'width: auto !important;'), "w-auto debe aplicar width: auto !important");

  $wFit = $rule->processWord('w-fit');
  $runner->assert(str_contains($wFit, 'width: fit-content !important;'), "w-fit debe aplicar width: fit-content !important");

  $wFitDesk = $rule->processWord('w-fit-desk');
  $runner->assert(str_contains($wFitDesk, '@media screen and (min-width: 993px)') && str_contains($wFitDesk, 'width: fit-content !important;'), "w-fit-desk debe envolverse en media query desk");

  $hAuto = $rule->processWord('h-auto');
  $runner->assert(str_contains($hAuto, 'height: auto !important;'), "h-auto debe aplicar height: auto !important");

  $hFit = $rule->processWord('h-fit');
  $runner->assert(str_contains($hFit, 'height: fit-content !important;'), "h-fit debe aplicar height: fit-content !important");

  $hFitMid = $rule->processWord('h-fit-mid');
  $runner->assert(str_contains($hFitMid, '@media screen and (min-width: 577px)') && str_contains($hFitMid, 'height: fit-content !important;'), "h-fit-mid debe envolverse en media query mid");
});

// =========================================================================
// 16. THEME ENGINE & THEMEMODULE (FASE 1)
// =========================================================================
$runner->runTest("Theme Engine - ThemeModule (esquema JSON, colores, HSL y compilación CSS)", function () use ($runner) {
  // 1. Carga y normalización de esquema
  $defaultConfig = \Base\Module\ThemeModule::getDefaultConfig();
  $runner->assert(isset($defaultConfig['layout']['font']), "Configuración default debe incluir layout.font");
  $runner->assert(count($defaultConfig['light']['colors']) === 3, "Paleta clara debe tener 3 colores por defecto");
  $runner->assert($defaultConfig['dark']['auto'] === true, "dark.auto debe ser true por defecto");

  $templatePath = ROOT_PATH . '/Resources/Config/theme.json';
  $runner->assert(file_exists($templatePath), "Resources/Config/theme.json debe existir como plantilla");
  $loaded = \Base\Module\ThemeModule::loadConfig($templatePath);
  $runner->assert(!empty($loaded['light']['body']), "loadConfig debe cargar light.body");
  $runner->assert(isset($loaded['status']['hoverSuccess']), "loadConfig debe garantizar hoverSuccess");

  // 2. Conversiones HSL y RGB
  $testHex = '#FF4400';
  [$r, $g, $b] = \Base\Module\ThemeModule::hexToRgb($testHex);
  $runner->assert($r === 255 && $g === 68 && $b === 0, "hexToRgb debe descomponer #FF4400 correctamente");
  [$h, $s, $l] = \Base\Module\ThemeModule::rgbToHsl($r, $g, $b);
  $runner->assert($h >= 15 && $h <= 17, "rgbToHsl debe calcular un tono ~16 grados para naranja");
  [$backR, $backG, $backB] = \Base\Module\ThemeModule::hslToRgb($h, $s, $l);
  $runner->assert(abs($backR - $r) <= 1 && abs($backG - $g) <= 1 && abs($backB - $b) <= 1, "hslToRgb debe revertir a RGB con fidelidad");
  $reHex = \Base\Module\ThemeModule::rgbToHex($backR, $backG, $backB);
  $runner->assert(strtoupper($reHex) === strtoupper($testHex), "rgbToHex debe devolver el hex original");

  // 3. Generación automática de modo oscuro
  $darkPalette = \Base\Module\ThemeModule::generateDarkPalette($loaded['light']['colors']);
  $runner->assert(count($darkPalette) === count($loaded['light']['colors']), "generateDarkPalette debe devolver la misma cantidad de colores");
  
  // Comprobar que un color muy claro (#FFC7B3) se vuelve oscuro en dark palette
  [$lightR, $lightG, $lightB] = \Base\Module\ThemeModule::hexToRgb('#FFC7B3');
  [$darkR, $darkG, $darkB] = \Base\Module\ThemeModule::hexToRgb($darkPalette[0]);
  [, , $lightL] = \Base\Module\ThemeModule::rgbToHsl($lightR, $lightG, $lightB);
  [, , $darkL] = \Base\Module\ThemeModule::rgbToHsl($darkR, $darkG, $darkB);
  $runner->assert($darkL < $lightL, "El primer color en dark palette debe ser más oscuro que el original claro");

  // 4. Compilación a CSS con sincronización segura
  $existingCss = <<<CSS
:root {
  --animate-duration: 750ms;
  --custom-var-test: #abcdef;
}
[data-theme="dark"] {
  --custom-dark-test: 20px;
}
.test-trailing { display: block; }
CSS;

  $compiled = \Base\Module\ThemeModule::compileToCss($loaded, $existingCss);
  $runner->assert(str_contains($compiled, ':root {'), "CSS debe incluir bloque :root");
  $runner->assert(str_contains($compiled, '[data-theme="dark"] {'), "CSS debe incluir bloque [data-theme='dark']");
  $runner->assert(str_contains($compiled, '--back-color: #FFC7B3;'), "CSS debe contener --back-color");
  $runner->assert(str_contains($compiled, '--back-color-hover: oklch('), "CSS debe contener hovers oklch");
  $runner->assert(str_contains($compiled, '--animate-duration: 750ms;'), "CSS debe preservar la duración personalizada de animación");
  $runner->assert(str_contains($compiled, '--custom-var-test: #abcdef;'), "CSS debe preservar variables personalizadas en :root");
  $runner->assert(str_contains($compiled, '--custom-dark-test: 20px;'), "CSS debe preservar variables personalizadas en [data-theme='dark']");
  $runner->assert(str_contains($compiled, '.test-trailing { display: block; }'), "CSS debe preservar reglas CSS finales");

  // 5. Test de build a disco y soporte de Coloristia
  $coloristiaSnippet = <<<CSS
/* Paleta generada en Coloristia */
:root {
  --color-base: #11EEB3;
  --color-step-1: #102820;
  --color-step-2: #11372B;
  --color-step-3: #114636;
}
CSS;
  $parsedColoristia = \Base\Module\ThemeModule::parseColorsFromInput($coloristiaSnippet);
  $runner->assert(count($parsedColoristia) === 3 && $parsedColoristia[0] === '#102820', "parseColorsFromInput debe parsear steps de Coloristia en orden");

  // 6. Test de Multi-tema, Programación por Calendario y Utilidades Condicionales (Fase 4)
  $fullDef = \Base\Module\ThemeModule::getDefaultFullConfig();
  $runner->assert(isset($fullDef['activeTheme']) && $fullDef['activeTheme'] === 'default', "getDefaultFullConfig debe tener activeTheme='default'");
  $runner->assert(isset($fullDef['themes']['default']), "getDefaultFullConfig debe incluir el tema 'default'");

  // Comprobar programación por calendario estacional (Año Nuevo 12-28 a 01-05 cruzando fin de año)
  $nySched = [
    'enabled' => true,
    'recurring' => true,
    'start' => '12-28',
    'end' => '01-05'
  ];
  $runner->assert(\Base\Module\ThemeModule::isScheduleActive($nySched, new \DateTimeImmutable('2026-12-31')), "isScheduleActive debe ser true el 31 de Diciembre");
  $runner->assert(\Base\Module\ThemeModule::isScheduleActive($nySched, new \DateTimeImmutable('2027-01-02')), "isScheduleActive debe ser true el 2 de Enero");
  $runner->assert(!\Base\Module\ThemeModule::isScheduleActive($nySched, new \DateTimeImmutable('2026-06-15')), "isScheduleActive debe ser false el 15 de Junio");

  // Comprobar resolución automática de tema y retorno a 'default' tras vencimiento
  $testThemesConfig = [
    'activeTheme' => 'default',
    'themes' => [
      'default' => \Base\Module\ThemeModule::getDefaultConfig('default', 'Predeterminado'),
      'new-year' => array_merge(\Base\Module\ThemeModule::getDefaultConfig('new-year', 'Año Nuevo'), ['schedule' => $nySched])
    ]
  ];
  $activeInSeason = \Base\Module\ThemeModule::resolveActiveThemeSlug($testThemesConfig, null, new \DateTimeImmutable('2026-12-30'));
  $runner->assert($activeInSeason === 'new-year', "resolveActiveThemeSlug debe resolver 'new-year' cuando está dentro de la fecha programada");
  
  $activeOutOfSeason = \Base\Module\ThemeModule::resolveActiveThemeSlug($testThemesConfig, null, new \DateTimeImmutable('2026-03-10'));
  $runner->assert($activeOutOfSeason === 'default', "resolveActiveThemeSlug debe volver automáticamente a 'default' cuando termina la fecha");

  // Comprobar compilación de utilidades condicionales en CSS
  $compiledMulti = \Base\Module\ThemeModule::compileToCss($testThemesConfig, null, $testThemesConfig['themes']);
  $runner->assert(str_contains($compiledMulti, '--theme-active:'), "CSS compilado debe incluir la variable global --theme-active en :root");
  $runner->assert(str_contains($compiledMulti, '.only-theme-new-year') && str_contains($compiledMulti, '.no-theme-new-year'), "CSS debe incluir utilidades .only-theme-new-year y .no-theme-new-year");
  $runner->assert(str_contains($compiledMulti, 'data-theme-name="new-year"'), "CSS debe incluir selectores por atributo data-theme-name");
  $runner->assert(str_contains($compiledMulti, 'body.theme-new-year'), "CSS debe incluir selectores por clase de body");
  $runner->assert(function_exists('theme_name') && is_string(theme_name()), "Helper global theme_name() debe existir y devolver un string");

  $tempDir = str_replace('\\', '/', sys_get_temp_dir() . '/frame_theme_test_' . uniqid());
  try {
    @mkdir($tempDir . '/App/Config', 0755, true);
    @mkdir($tempDir . '/App/Public/Css', 0755, true);

    $jsonFile = $tempDir . '/App/Config/theme.json';
    \Base\Module\ThemeModule::saveConfig($loaded, $jsonFile);
    $runner->assert(file_exists($jsonFile), "saveConfig debe escribir theme.json en disco");

    $buildRes = \Base\Module\ThemeModule::build($tempDir, true);
    $runner->assert($buildRes['success'] === true, "ThemeModule::build debe retornar success=true");
    $runner->assert(file_exists($tempDir . '/App/Public/Css/_configTheme.css'), "build debe generar _configTheme.css");

    // Verificar timestamps y needsRebuild
    $runner->assert(!\Base\Module\ThemeModule::needsRebuild($tempDir), "needsRebuild debe retornar false tras un build");

    // Modificar theme.json (avanzar timestamp) y comprobar needsRebuild
    touch($jsonFile, time() + 10);
    $runner->assert(\Base\Module\ThemeModule::needsRebuild($tempDir), "needsRebuild debe ser true cuando theme.json es más reciente");
  } finally {
    frameTestRmDir($tempDir);
  }
});

// =========================================================================
// 17. THEME STUDIO - CONTROLADOR, ENTORNO Y VISTAS (FASE 2)
// =========================================================================
$runner->runTest("Theme Studio - Controlador, seguridad de entorno y registro de rutas", function () use ($runner) {
  // 1. Verificación de entorno de desarrollo
  $runner->assert(\Base\Studio\Controllers\ThemeStudioController::isDevEnvironment(), "isDevEnvironment debe ser true en entorno de pruebas/desarrollo");

  // 2. Registro de rutas de desarrollo
  \Base\Studio\Controllers\ThemeStudioController::registerRoutes();
  $routes = \Core\Route::getRoutes();

  $foundGet = false;
  $foundPost = false;
  $foundLoadToSite = false;
  $foundSetActive = false;
  $foundDelete = false;
  foreach ($routes as $route) {
    if ($route['uri'] === '/_frame/theme-studio' && $route['method'] === 'GET') {
      $foundGet = true;
    }
    if ($route['uri'] === '/_frame/theme-studio/save' && $route['method'] === 'POST') {
      $foundPost = true;
    }
    if ($route['uri'] === '/_frame/theme-studio/load-to-site' && $route['method'] === 'POST') {
      $foundLoadToSite = true;
    }
    if ($route['uri'] === '/_frame/theme-studio/set-active' && $route['method'] === 'POST') {
      $foundSetActive = true;
    }
    if ($route['uri'] === '/_frame/theme-studio/delete-theme' && $route['method'] === 'POST') {
      $foundDelete = true;
    }
  }
  $runner->assert($foundGet, "Debe registrarse la ruta GET /_frame/theme-studio");
  $runner->assert($foundPost, "Debe registrarse la ruta POST /_frame/theme-studio/save");
  $runner->assert($foundLoadToSite, "Debe registrarse la ruta POST /_frame/theme-studio/load-to-site");
  $runner->assert($foundSetActive, "Debe registrarse la ruta POST /_frame/theme-studio/set-active");
  $runner->assert($foundDelete, "Debe registrarse la ruta POST /_frame/theme-studio/delete-theme");

  // 3. Fuentes instaladas (en repo framework sin /App devuelve al menos la fuente por defecto del navegador)
  $fonts = \Base\Studio\Controllers\ThemeStudioController::getInstalledFonts();
  $runner->assert(is_array($fonts) && count($fonts) >= 1, "getInstalledFonts debe devolver al menos la fuente por defecto del navegador");
  $runner->assert(!empty($fonts[0]['name']) && !empty($fonts[0]['value']), "Cada entrada de fuente debe incluir 'name' y 'value'");
  $hasBrowserDefault = false;
  foreach ($fonts as $fontEntry) {
    if (str_contains((string)($fontEntry['name'] ?? ''), 'Navegador')) {
      $hasBrowserDefault = true;
      break;
    }
  }
  $runner->assert($hasBrowserDefault, "getInstalledFonts debe incluir la fuente por defecto del navegador");

  // 4. Existencia y estructura de la vista
  $viewPath = ROOT_PATH . '/Base/Studio/Views/themeStudio.php';
  $runner->assert(file_exists($viewPath), "Base/Studio/Views/themeStudio.php debe existir");
  $viewContent = (string)file_get_contents($viewPath);
  $runner->assert(str_contains($viewContent, 'Frame Theme Studio'), "La vista debe incluir la cabecera de Frame Theme Studio");
  $runner->assert(str_contains($viewContent, 'batchInput'), "La vista debe incluir el área de Pegado Rápido");
  $runner->assert(str_contains($viewContent, 'darkBatchInput'), "La vista debe incluir el área de Pegado Rápido para Modo Oscuro (Coloristia)");
  $runner->assert(str_contains($viewContent, 'parseColorsFromInput'), "La vista debe incluir el parser universal de Coloristia");
  $runner->assert(str_contains($viewContent, 'btnAddColor'), "La vista debe incluir el botón para agregar colores a la paleta");
  $runner->assert(str_contains($viewContent, 'removeColorSlot'), "La vista debe incluir la función para eliminar colores de la paleta");
  $runner->assert(!str_contains($viewContent, 'harmonyType'), "La vista no debe incluir el generador armónico");
  $runner->assert(str_contains($viewContent, 'id="sandbox"'), "La vista debe incluir el contenedor sandbox de previsualización interactiva");
  // 5. Verificación de Vista Real del Proyecto en Vivo y Diagnóstico (Fase 3)
  $projectRoutes = \Base\Studio\Controllers\ThemeStudioController::getProjectRoutes();
  $runner->assert(is_array($projectRoutes) && !empty($projectRoutes) && $projectRoutes[0]['uri'] === '/', "getProjectRoutes debe devolver las rutas del proyecto con '/' como vista principal");
  $runner->assert(str_contains($viewContent, 'id="projectPreviewFrame"'), "La vista debe incluir el iframe #projectPreviewFrame para renderizar las vistas reales del proyecto");
  $runner->assert(str_contains($viewContent, 'projectRouteSelect') && str_contains($viewContent, 'projectRouteInput'), "La vista debe incluir el selector y campo de rutas de App/Route");
  $runner->assert(str_contains($viewContent, 'injectLiveThemeIntoIframe') && str_contains($viewContent, 'buildLiveThemeCssString'), "La vista debe inyectar y sobrescribir las variables de _configTheme.css en vivo dentro del iframe del proyecto");
  $runner->assert(str_contains($viewContent, 'getContrastRatio') && str_contains($viewContent, 'getWcagRating'), "La vista debe incluir el motor matemático de evaluación de contraste WCAG 2.1");
  $runner->assert(str_contains($viewContent, 'tab-wcag') && str_contains($viewContent, 'wcagMatrixContainer'), "La vista debe incluir la pestaña y contenedor de la matriz WCAG en vivo");
  $runner->assert(str_contains($viewContent, 'renderGradientsShowcase') && str_contains($viewContent, 'tab-gradients'), "La vista debe incluir el showcase y pestaña de gradientes armónicos de Coloristia");
  // 6. Verificación de Múltiples Temas Guardados, Selector y Modal (Fase 4)
  $runner->assert(str_contains($viewContent, 'id="themeSelector"'), "La vista debe incluir el selector de temas guardados en la cabecera");
  $runner->assert(str_contains($viewContent, 'tab-themes') && str_contains($viewContent, 'themesListContainer'), "La vista debe incluir la pestaña de gestión de temas y su contenedor");
  $runner->assert(str_contains($viewContent, 'id="modalSaveTheme"'), "La vista debe incluir el modal para guardar paletas como nuevo tema");
  $runner->assert(str_contains($viewContent, 'submitSaveNewTheme') && str_contains($viewContent, 'saveCurrentThemeSchedule'), "La vista debe incluir las funciones JS para persistir nuevos temas y programaciones");
  $runner->assert(str_contains($viewContent, 'loadThemeToSite'), "La vista debe incluir la función JS loadThemeToSite para cargar y aplicar un tema al sitio real");
  $runner->assert(str_contains($viewContent, 'id="btnSave"') && str_contains($viewContent, '💾 Guardar'), "El botón principal debe ser '💾 Guardar' para modo aislado");
  $runner->assert(str_contains($viewContent, 'data-theme-name'), "La vista debe inyectar el atributo data-theme-name en vivo en el iframe");

  // 7. Verificación de Selector de Fechas (Date Picker) y FloatingScroll en Preview (Fase 5)
  $runner->assert(str_contains($viewContent, 'id="tsDatePickerPopover"'), "La vista debe incluir el popover del selector de fechas (#tsDatePickerPopover)");
  $runner->assert(str_contains($viewContent, 'openDatePicker') && str_contains($viewContent, 'applySchedulePreset'), "La vista debe incluir las funciones JS del calendario interactivo y presets rápidos");
  $runner->assert(str_contains($viewContent, 'setupIframeFloatingScroll') && str_contains($viewContent, 'PreviewFloatingScroll'), "La vista debe incluir el motor floatingScroll para la barra de previsualización sin alterar el ancho");

  $floatingJsPath = ROOT_PATH . '/Resources/Js/Components/floatingScroll.js';
  $runner->assert(file_exists($floatingJsPath), "Resources/Js/Components/floatingScroll.js debe existir");
  $floatingJsContent = (string)file_get_contents($floatingJsPath);
  $runner->assert(str_contains($floatingJsContent, 'targetWindow') && str_contains($floatingJsContent, 'targetDocument'), "floatingScroll.js debe soportar targetWindow y targetDocument para previsualizaciones e iframes");
});

// =========================================================================
// 18. CHART STUDIO - RENDERIZADO, PERSISTENCIA Y GENERADOR DE GRÁFICOS
// =========================================================================
$runner->runTest("Chart Studio - Renderizado de 12 gráficos, presets, persistencia y UI", function () use ($runner) {
  // 1. Verificar ruta POST /_frame/theme-studio/render-chart
  \Base\Studio\Controllers\ThemeStudioController::registerRoutes();
  $routes = \Core\Route::getRoutes();
  $foundRenderChart = false;
  foreach ($routes as $route) {
    if (($route['uri'] ?? '') === '/_frame/theme-studio/render-chart' && ($route['method'] ?? '') === 'POST') {
      $foundRenderChart = true;
      break;
    }
  }
  $runner->assert($foundRenderChart, "Debe registrarse la ruta POST /_frame/theme-studio/render-chart");

  // 2. Verificar bundle autocontenido CSS/JS de Charts
  $assets = \Base\Studio\Controllers\ThemeStudioController::getChartsLibraryAssets(ROOT_PATH);
  $runner->assert(!empty($assets['css']) && str_contains($assets['css'], '.mono-chart-svg'), "getChartsLibraryAssets debe cargar charts.css");
  $runner->assert(!empty($assets['js']) && str_contains($assets['js'], 'window.initCharts'), "getChartsLibraryAssets debe generar el bundle JS con window.initCharts");

  // 3. Renderizar vista 'all' con los 12 gráficos
  $allRes = \Base\Studio\Controllers\ThemeStudioController::renderChartPayload([
    'type' => 'all',
    'globalConfig' => [
      'color' => 'color1',
      'colorLabel' => 'textw',
      'axisLabel' => 'texto',
      'axisLabelSize' => 14,
      'barWidth' => 25,
      'yLabelPosition' => '[between],[50, 40, start]',
      'transition' => 450,
      'tooltip' => true,
    ],
    'datasetPreset' => 'standard',
  ]);
  $runner->assert(!empty($allRes['success']), "renderChartPayload('all') debe retornar success=true");
  $runner->assert(isset($allRes['charts']) && count($allRes['charts']) === 12, "renderChartPayload('all') debe renderizar exactamente los 12 tipos de gráficos");
  foreach (\Base\Studio\Controllers\ThemeStudioController::CHART_TYPES as $chartType) {
    $runner->assert(!empty($allRes['charts'][$chartType]), "Debe renderizarse el gráfico '{$chartType}'");
  }

  // 4. Verificar render individual y aplicación exacta de barWidth, axisLabelSize, yLabelPosition y tooltip
  $hbarRes = \Base\Studio\Controllers\ThemeStudioController::renderChartPayload([
    'type' => 'horizontalBars',
    'globalConfig' => [
      'color' => 'color2',
      'axisLabel' => 'texto',
      'axisLabelSize' => 14,
      'barWidth' => 25,
      'yLabelPosition' => '[between],[50, 40, start]',
      'tooltip' => false,
    ],
    'datasetPreset' => 'long-labels',
  ]);
  $runner->assert(!empty($hbarRes['success']) && !empty($hbarRes['html']), "horizontalBars debe renderizarse correctamente");
  $hbarHtml = $hbarRes['html'];
  $runner->assert(str_contains($hbarHtml, 'height: 25.00px'), "horizontalBars debe respetar barWidth=25");
  $runner->assert(str_contains($hbarHtml, 'font-size: 14px'), "horizontalBars debe respetar axisLabelSize=14");
  $runner->assert(str_contains($hbarHtml, 'justify-content: space-between'), "horizontalBars debe aplicar row='between' de yLabelPosition");
  $runner->assert(str_contains($hbarHtml, 'flex: 0 0 50%') && str_contains($hbarHtml, 'flex: 0 0 40%'), "horizontalBars debe aplicar reparto 50% / 40%");
  $runner->assert(str_contains($hbarHtml, 'data-tooltip="false"'), "horizontalBars debe reflejar tooltip=false");
  $runner->assert(str_contains($hbarHtml, 'Autenticación y Control de Acceso'), "Preset long-labels debe inyectar etiquetas largas");

  // Verificar presets compact y dense
  $compactData = \Base\Studio\Controllers\ThemeStudioController::getPresetDataset('horizontalBars', 'compact');
  $denseData = \Base\Studio\Controllers\ThemeStudioController::getPresetDataset('horizontalBars', 'dense');
  $runner->assert(count($compactData['bars']) === 3, "Preset compact de horizontalBars debe tener 3 ítems");
  $runner->assert(count($denseData['bars']) >= 8, "Preset dense de horizontalBars debe tener al menos 8 ítems");

  // Verificar tipo inválido
  $badRes = \Base\Studio\Controllers\ThemeStudioController::renderChartPayload(['type' => 'graficoInexistente']);
  $runner->assert(empty($badRes['success']), "renderChartPayload debe rechazar tipos desconocidos");

  // 5. Persistencia de configuración charts en ThemeModule y theme.json
  $defCfg = \Base\Module\ThemeModule::getDefaultConfig();
  $runner->assert(isset($defCfg['charts']) && $defCfg['charts']['color'] === 'texto', "getDefaultConfig debe incluir la sección charts con defaults");

  $tempChartsDir = str_replace('\\', '/', sys_get_temp_dir() . '/frame_chart_theme_test_' . uniqid());
  try {
    @mkdir($tempChartsDir . '/App/Config', 0755, true);
    $tempJson = $tempChartsDir . '/App/Config/theme.json';

    $customTheme = \Base\Module\ThemeModule::getDefaultConfig('default', 'Predeterminado');
    $customTheme['charts'] = [
      'color' => 'color1',
      'colorLabel' => 'textw',
      'axisLabel' => 'texto',
      'axisLabelSize' => 14,
      'transition' => 600,
      'tooltip' => false,
      'barWidth' => 25,
      'yLabelPosition' => '[between],[50, 40, start]',
      'localOverrides' => [
        'bulletTarget' => ['targetColor' => '#38bdf8'],
      ],
    ];

    $saved = \Base\Module\ThemeModule::saveConfig($customTheme, $tempJson);
    $runner->assert($saved === true, "saveConfig debe guardar theme.json con configuración de charts");

    $reloaded = \Base\Module\ThemeModule::loadConfig($tempJson);
    $runner->assert(isset($reloaded['charts']), "loadConfig debe conservar la sección charts");
    $runner->assert($reloaded['charts']['color'] === 'color1', "charts.color debe persistirse");
    $runner->assert((int)$reloaded['charts']['barWidth'] === 25, "charts.barWidth debe persistirse");
    $runner->assert($reloaded['charts']['yLabelPosition'] === '[between],[50, 40, start]', "charts.yLabelPosition debe persistirse");
    $runner->assert($reloaded['charts']['tooltip'] === false, "charts.tooltip=false debe persistirse");
    $runner->assert(($reloaded['charts']['localOverrides']['bulletTarget']['targetColor'] ?? '') === '#38bdf8', "charts.localOverrides debe persistirse");

    // Verificar que compileToCss sigue funcionando sin afectar _configTheme.css
    $cssOut = \Base\Module\ThemeModule::compileToCss($reloaded);
    $runner->assert(str_contains($cssOut, ':root {') && !str_contains($cssOut, 'localOverrides'), "compileToCss no debe filtrar claves JSON de charts al CSS");
  } finally {
    frameTestRmDir($tempChartsDir);
  }

  // 6. Verificar elementos clave de Chart Studio en Base/Studio/Views/themeStudio.php
  $viewContent = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/themeStudio.php');
  $runner->assert(str_contains($viewContent, 'id="tab-charts"'), "themeStudio.php debe incluir la pestaña #tab-charts");
  $runner->assert(str_contains($viewContent, 'id="chartSandboxView"'), "themeStudio.php debe incluir el escenario #chartSandboxView");
  $runner->assert(str_contains($viewContent, 'setStageMode('), "themeStudio.php debe incluir setStageMode para alternar Sitio / Gráficos");
  $runner->assert(str_contains($viewContent, 'serializeYLabelPosition') && str_contains($viewContent, 'csYPosRowGrid'), "themeStudio.php debe incluir el constructor visual de yLabelPosition");
  $runner->assert(str_contains($viewContent, 'updateChartCodeOutput') && str_contains($viewContent, '_chart(') && str_contains($viewContent, 'GraphicsModule') && str_contains($viewContent, 'configStyle('), "themeStudio.php debe incluir el generador de código PHP Copy & Paste");
});

// =========================================================================
// 19. ICON STUDIO - GALERÍA SVG POR CARPETAS, ESCANEO DINÁMICO Y HELPER svg()
// =========================================================================
$runner->runTest("Icon Studio - Galería SVG por carpetas, escaneo dinámico y helper svg()", function () use ($runner) {
  // 1. Verificar ruta GET /_frame/theme-studio/icons
  \Base\Studio\Controllers\ThemeStudioController::registerRoutes();
  $routes = \Core\Route::getRoutes();
  $foundIconsRoute = false;
  foreach ($routes as $route) {
    if (($route['uri'] ?? '') === '/_frame/theme-studio/icons' && ($route['method'] ?? '') === 'GET') {
      $foundIconsRoute = true;
      break;
    }
  }
  $runner->assert($foundIconsRoute, "Debe registrarse la ruta GET /_frame/theme-studio/icons");

  // 2. Verificar catálogo base en Resources/Ico/ separado por carpetas (Raíz, Custom, Separator)
  $baseCatalog = \Base\Studio\Controllers\ThemeStudioController::getIconsCatalog(ROOT_PATH);
  $runner->assert($baseCatalog['totalIcons'] >= 142, "El catálogo base debe detectar al menos 142 iconos SVG");
  $folderMap = [];
  foreach ($baseCatalog['folders'] as $f) {
    $folderMap[$f['key']] = $f;
  }
  $runner->assert(isset($folderMap['']), "Debe existir la sección raíz (/Ico)");
  $runner->assert(isset($folderMap['Custom']), "Debe existir la sección de carpeta Custom");
  $runner->assert(isset($folderMap['Separator']) && $folderMap['Separator']['count'] >= 20, "Debe existir la sección de carpeta Separator con sus SVG");

  $foundAsterisk = false;
  foreach ($folderMap['']['icons'] as $ico) {
    if ($ico['name'] === 'asterisk') {
      $foundAsterisk = true;
      $runner->assert($ico['phpCode'] === 'svg("asterisk");', "El código PHP copiable para asterisk debe ser svg(\"asterisk\");");
      $runner->assert(str_contains($ico['svgHtml'], '<svg') && str_contains($ico['svgHtml'], '<path'), "asterisk debe incluir su markup <svg> renderizado");
      break;
    }
  }
  $runner->assert($foundAsterisk, "El catálogo raíz debe incluir el icono asterisk");

  // 3. Verificar resolución de helper svg() en raíz, subcarpetas con mayúsculas y bloqueo de traversal
  $rootSvg = svg('asterisk');
  $sepSvg = svg('Separator/fire-solid-full');
  $traversalSvg = svg('../composer.json');
  $runner->assert($rootSvg !== '?!' && str_contains($rootSvg, '<svg'), "svg('asterisk') debe renderizar un SVG válido");
  $runner->assert($sepSvg !== '?!' && str_contains($sepSvg, '<svg'), "svg('Separator/fire-solid-full') debe resolver la subcarpeta Separator");
  $runner->assert($traversalSvg === '?!', "svg() debe rechazar rutas con '..'");

  // 4. Verificar escaneo dinámico al agregar nuevos SVG y carpetas en App/Rsc/Ico/
  $tempIcoBase = str_replace('\\', '/', sys_get_temp_dir() . '/frame_ico_gallery_test_' . uniqid());
  try {
    @mkdir($tempIcoBase . '/App/Rsc/Ico/Custom', 0755, true);
    @mkdir($tempIcoBase . '/App/Rsc/Ico/Separator', 0755, true);
    @mkdir($tempIcoBase . '/App/Rsc/Ico/Brand', 0755, true);

    file_put_contents(
      $tempIcoBase . '/App/Rsc/Ico/root-demo.svg',
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M4 4h16v16H4z"/></svg>'
    );
    file_put_contents(
      $tempIcoBase . '/App/Rsc/Ico/Custom/outline-ring.svg',
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/></svg>'
    );
    file_put_contents(
      $tempIcoBase . '/App/Rsc/Ico/Separator/wave.svg',
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M2 12h20"/></svg>'
    );
    file_put_contents(
      $tempIcoBase . '/App/Rsc/Ico/Brand/badge.svg',
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="4"/></svg>'
    );

    $dynCatalog1 = \Base\Studio\Controllers\ThemeStudioController::getIconsCatalog($tempIcoBase);
    $runner->assert($dynCatalog1['totalIcons'] === 4, "El catálogo dinámico inicial debe contar 4 iconos en el proyecto temporal");
    $runner->assert($dynCatalog1['totalFolders'] === 4, "El catálogo dinámico debe detectar 4 secciones (Raíz, Brand, Custom, Separator)");

    $dynFolders = [];
    foreach ($dynCatalog1['folders'] as $f) {
      $dynFolders[$f['key']] = $f;
    }
    $runner->assert($dynFolders['Custom']['count'] === 1 && $dynFolders['Custom']['icons'][0]['phpCode'] === 'svg("Custom/outline-ring");', "Custom debe listar su icono con phpCode svg(\"Custom/outline-ring\");");
    $runner->assert(str_contains($dynFolders['Custom']['icons'][0]['svgHtml'], '<circle') && str_contains($dynFolders['Custom']['icons'][0]['svgHtml'], 'fill="none"'), "renderSvgFile debe soportar iconos outline y figuras <circle> en Custom");
    $runner->assert($dynFolders['Brand']['count'] === 1 && str_contains($dynFolders['Brand']['icons'][0]['svgHtml'], '<rect'), "Nueva carpeta Brand debe ser detectada y soportar <rect>");

    // Agregar un nuevo SVG dinámicamente y comprobar reflejo inmediato
    file_put_contents(
      $tempIcoBase . '/App/Rsc/Ico/Custom/second-icon.svg',
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 2L2 22h20z"/></svg>'
    );
    $dynCatalog2 = \Base\Studio\Controllers\ThemeStudioController::getIconsCatalog($tempIcoBase);
    $runner->assert($dynCatalog2['totalIcons'] === 5, "Al agregar un nuevo SVG en Custom debe reflejarse inmediatamente (5 iconos)");
  } finally {
    frameTestRmDir($tempIcoBase);
  }

  // 5. Verificar elementos de Icon Studio en Base/Studio/Views/themeStudio.php
  $viewContent = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/themeStudio.php');
  $runner->assert(str_contains($viewContent, 'id="tab-icons"') && str_contains($viewContent, 'id="tabBtnIcons"'), "themeStudio.php debe incluir la pestaña #tab-icons");
  $runner->assert(str_contains($viewContent, 'id="btnStageIcons"') && str_contains($viewContent, 'id="iconSandboxView"'), "themeStudio.php debe incluir el conmutador y escenario #iconSandboxView");
  $runner->assert(str_contains($viewContent, 'id="isFoldersContainer"'), "themeStudio.php debe incluir el contenedor de grillas por carpeta #isFoldersContainer");
  $runner->assert(str_contains($viewContent, 'initIconStudio') && str_contains($viewContent, 'refreshIconsCatalog') && str_contains($viewContent, 'buildIconCodeSnippet'), "themeStudio.php debe incluir el motor JS de Icon Studio");
});

// =========================================================================
// 20. SEGURIDAD (SEC-01 / SEC-15 / SEC-16) - ENTORNO FAIL-CLOSED Y BACKDOOR
// =========================================================================
$runner->runTest("Seguridad SEC-01/15/16 - Entorno fail-closed, HandlerError sin backdoor y display_errors", function () use ($runner, $runSecSubprocess) {
  $rootLit = var_export(ROOT_PATH, true);

  foreach (['', 'production ', 'staging', 'INVALIDO'] as $envVal) {
    $envLit = var_export($envVal, true);
    $res = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => {$envLit}];
\$_SERVER['APP_ENV'] = {$envLit};
putenv('APP_ENV=' . {$envLit});
@ini_set('display_errors', '1');
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
echo json_encode([
  'env' => ENVIRONMENT,
  'isProd' => \\Base\\Module\\SecurityModule::isProduction(),
  'isDev' => \\Base\\Module\\SecurityModule::isDevelopment(),
  'studioDev' => \\Base\\Studio\\StudioKernel::isDevEnvironment(),
  'errDev' => \\Core\\ErrorHandler::isDev(),
  'displayErrors' => (string)ini_get('display_errors'),
]);
PHP);
    $data = json_decode(trim($res['output']), true);
    $runner->assert(is_array($data), "Subproceso fail-closed para APP_ENV='{$envVal}' debe responder JSON válido: " . $res['output']);
    $runner->assert(($data['env'] ?? '') === 'production', "APP_ENV='{$envVal}' debe resolver ENVIRONMENT='production' fail-closed");
    $runner->assert(($data['isProd'] ?? false) === true && ($data['isDev'] ?? true) === false, "isProduction() debe ser true e isDevelopment() false para '{$envVal}'");
    $runner->assert(($data['studioDev'] ?? true) === false && ($data['errDev'] ?? true) === false, "ThemeStudioControl y ErrorHandler deben ser false para '{$envVal}'");
    $runner->assert(($data['displayErrors'] ?? '1') === '0', "configureErrorHandling() debe forzar display_errors=0 fuera de desarrollo");
  }

  // Verificar retrocompatibilidad con APP_ENV="DEV"
  $resDev = $runSecSubprocess(<<<PHP
\$_ENV = [];
\$_SERVER['APP_ENV'] = 'DEV';
putenv('APP_ENV=DEV');
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
echo json_encode([
  'env' => ENVIRONMENT,
  'isDev' => \\Base\\Module\\SecurityModule::isDevelopment(),
]);
PHP);
  $devData = json_decode(trim($resDev['output']), true);
  $runner->assert(($devData['env'] ?? '') === 'development' && ($devData['isDev'] ?? false) === true, "APP_ENV='DEV' debe ser reconocido como development");

  // Verificar eliminación del backdoor 'eber' y escape XSS en HandlerError.php en producción
  $resErr = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'production'];
\$_SERVER['APP_ENV'] = 'production';
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
\$_SESSION['user_session'] = ['username' => 'eber', 'role_id' => 2];
\$num_error = 1052;
\$msg = ['', 'Err', '<script>alert(1)</script>', 'javascript:alert(1)', '<b>SQL_SECRET</b>'];
\$dbDiagnostic = ['engine' => 'sqlite', 'path' => '/var/www/Database/secreta.sqlite', 'error' => 'PDO_SECRET_TRACE'];
ob_start();
require ROOT_PATH . '/Base/Error/HandlerError.php';
echo (string)ob_get_clean();
PHP);
  $errOut = $resErr['output'];
  $runner->assert(!str_contains($errOut, 'eber'), "HandlerError.php no debe mencionar ni privilegiar el usuario 'eber'");
  $runner->assert(!str_contains($errOut, 'secreta.sqlite') && !str_contains($errOut, 'PDO_SECRET_TRACE'), "Usuario 'eber' no admin en producción no debe ver diagnóstico BD");
  $runner->assert(!str_contains($errOut, '<script>alert(1)</script>'), "HandlerError.php debe escapar HTML potencialmente malicioso en \$msg");
});

// =========================================================================
// 21. SEGURIDAD (SEC-02 / SEC-03) - THEME STUDIO, /_frame Y CSS INJECTION
// =========================================================================
$runner->runTest("Seguridad SEC-02/03 - Theme Studio 404 en prod, vista directa y sanitización CSS", function () use ($runner, $runSecSubprocess) {
  $rootLit = var_export(ROOT_PATH, true);

  // 1. Inclusión directa de themeStudio.php sin ROOT_PATH
  $resView = $runSecSubprocess(<<<PHP
register_shutdown_function(function () {
  echo '|HTTP_CODE:' . http_response_code();
});
require {$rootLit} . '/Base/Studio/Views/themeStudio.php';
PHP);
  $runner->assert(str_contains($resView['output'], '|HTTP_CODE:404') && !str_contains($resView['output'], '<html'), "Base/Studio/Views/themeStudio.php sin ROOT_PATH debe terminar con HTTP 404 sin contenido");

  // 2. En producción, Route no registra /_frame/* y ThemeStudioControl::save() responde 404 JSON
  $resProdRoute = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'production'];
\$_SERVER['APP_ENV'] = 'production';
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
\\Core\\Route::reset();
\\Base\\Studio\\StudioKernel::registerRoutes();
\$routes = \\Core\\Route::getRoutes();
\$hasFrame = false;
foreach (\$routes as \$r) {
  if (str_contains(\$r['uri'] ?? '', '_frame')) {
    \$hasFrame = true;
  }
}
echo json_encode(['hasFrame' => \$hasFrame]);
PHP);
  $prodRouteData = json_decode(trim($resProdRoute['output']), true);
  $runner->assert(isset($prodRouteData['hasFrame']) && $prodRouteData['hasFrame'] === false, "ThemeStudioControl::registerRoutes() no debe registrar rutas /_frame en producción");

  // 3. Sanitización de valores CSS en ThemeModule
  $badCssVal = \Base\Module\ThemeModule::sanitizeCssValue("#ff0000; } body { background: url(javascript:alert(1)) } </style><script>", '#112233');
  $runner->assert(!str_contains($badCssVal, '}') && !str_contains($badCssVal, '</style') && !str_contains($badCssVal, 'javascript:'), "ThemeModule::sanitizeCssValue debe neutralizar rupturas de regla CSS y </style>");
  $exprCss = \Base\Module\ThemeModule::sanitizeCssValue("expression(alert(1))", '#000000');
  $runner->assert(!str_contains(strtolower($exprCss), 'expression('), "ThemeModule::sanitizeCssValue debe rechazar expression()");
});

// =========================================================================
// 22. SEGURIDAD (SEC-12 / SEC-11 / SEC-06) - UPLOADS, EXTR_SKIP, LOGS Y CONFVIEW
// =========================================================================
$runner->runTest("Seguridad SEC-12/11/06 - Control::file() MIME real/SVG, EXTR_SKIP, LogModule y SeoModule/confView", function () use ($runner, $runSecSubprocess) {
  $sandbox = str_replace('\\', '/', sys_get_temp_dir() . '/frame_sec22_' . uniqid());
  try {
    $tmpDir = $sandbox . '/tmp_uploads';
    @mkdir($tmpDir, 0755, true);
    @mkdir($sandbox . '/App/Views/SecTest', 0755, true);
    file_put_contents($sandbox . '/App/Views/SecTest/isolated.php', 'VISTA_SEGURA:<?= e($val ?? "") ?>');

    // 1. Subida con MIME falsificado en cabecera cliente ($file['type'] = 'image/png') pero cuerpo HTML/PHP
    $fakePng = $tmpDir . '/payload.png';
    file_put_contents($fakePng, "<?php echo 'hack'; ?><html><body><script>alert(1)</script></body></html>");

    // 2. Subida SVG bloqueada incluso si se intenta incluir
    $svgFile = $tmpDir . '/xss.svg';
    file_put_contents($svgFile, '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');

    // 3. Subida PNG válida genera nombre aleatorio y crea .htaccess protector
    $validPng = $tmpDir . '/real.png';
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    file_put_contents($validPng, $pngBytes);

    $sandboxLit = var_export($sandbox, true);
    $rootLit = var_export(ROOT_PATH, true);
    $fakePngLit = var_export($fakePng, true);
    $svgFileLit = var_export($svgFile, true);
    $validPngLit = var_export($validPng, true);

    $resIso = $runSecSubprocess(<<<PHP
define('ROOT_PATH', {$sandboxLit});
require_once {$rootLit} . '/vendor/autoload.php';
require_once {$rootLit} . '/config.php';
\$ctrl = new \\Base\\Control\\Control();

\$resSpoof = \$ctrl->file([
  'name' => 'avatar.png',
  'type' => 'image/png',
  'tmp_name' => {$fakePngLit},
  'error' => UPLOAD_ERR_OK,
  'size' => filesize({$fakePngLit}),
], 'Uploads/sec_test', ['image/png']);

\$resSvg = \$ctrl->file([
  'name' => 'icon.svg',
  'type' => 'image/svg+xml',
  'tmp_name' => {$svgFileLit},
  'error' => UPLOAD_ERR_OK,
  'size' => filesize({$svgFileLit}),
], 'Uploads/sec_test', ['image/svg+xml', 'image/png']);

\$resOk = \$ctrl->file([
  'name' => 'Mi Foto Original.png',
  'type' => 'image/png',
  'tmp_name' => {$validPngLit},
  'error' => UPLOAD_ERR_OK,
  'size' => filesize({$validPngLit}),
], 'Uploads/sec_test', ['image/png']);

\$viewOut = \$ctrl->viewClean('SecTest.isolated', [
  'templatePath' => {$rootLit} . '/composer.json',
  'filePath' => {$rootLit} . '/composer.json',
  'val' => 'OK_AISLADO',
]);

echo json_encode([
  'spoofErr' => isset(\$resSpoof['error']),
  'svgErr' => isset(\$resSvg['error']),
  'okSuccess' => !empty(\$resOk['success']),
  'okRenamed' => ((\$resOk['filename'] ?? '') !== 'Mi Foto Original.png'),
  'htaccessExists' => file_exists({$sandboxLit} . '/Uploads/sec_test/.htaccess'),
  'viewOut' => \$viewOut,
]);
PHP);

    $isoData = json_decode(trim($resIso['output']), true);
    $runner->assert(is_array($isoData), "Subproceso aislado SEC-12/11/06 debe retornar JSON válido: " . $resIso['output']);
    $runner->assert(($isoData['spoofErr'] ?? false) === true, "Control::file() debe rechazar MIME falsificado si finfo no confirma image/png");
    $runner->assert(($isoData['svgErr'] ?? false) === true, "Control::file() debe bloquear archivos SVG activos siempre");
    $runner->assert(($isoData['okSuccess'] ?? false) === true, "PNG válido debe subirse correctamente en CLI");
    $runner->assert(($isoData['okRenamed'] ?? false) === true, "Control::file() debe aleatorizar el nombre final");
    $runner->assert(($isoData['htaccessExists'] ?? false) === true, "Control::file() debe crear .htaccess restrictivo en el destino");

    $viewOut = (string)($isoData['viewOut'] ?? '');
    $runner->assert(str_contains($viewOut, 'VISTA_SEGURA:OK_AISLADO') && !str_contains($viewOut, 'eber/framework'), "viewClean() debe aislar extract(EXTR_SKIP) frente a colisión de templatePath/filePath");
  } finally {
    frameTestRmDir($sandbox);
  }

  // 5. Part::resolvePath y LogModule confinados
  $runner->assert(\resolvePath('../composer.json', ROUTE_VIEW) === null, "Part resolvePath() debe rechazar traversal '..'");
  $runner->assert(\Base\Module\LogModule::simpleLog(['dir' => '../../App', 'name' => 'evil', 'content' => ['a' => 1]]) === false, "LogModule::simpleLog() debe rechazar salidas fuera de Logs/");
  $runner->assert(\Base\Module\LogModule::readLogLines('../../composer.json') === [], "LogModule::readLogLines() debe rechazar rutas traversal fuera de Logs/");

  // 6. Escape JSON-LD y OpenGraph en SeoModule
  $jsonLd = \Base\Module\SeoModule::schemaJson(['name' => '</script><script>alert(1)</script>']);
  $runner->assert(!str_contains($jsonLd, '</script><script>alert(1)'), "SeoModule::schemaJson() debe codificar etiquetas HTML con JSON_HEX_TAG");
  $ogHtml = \Base\Module\SeoModule::openGraph(['title' => 'Hola" onmouseover="alert(1)', 'image' => 'https://example.com/a.png" onerror="x']);
  $runner->assert(!str_contains($ogHtml, '" onmouseover="'), "SeoModule::openGraph() debe escapar atributos con htmlspecialchars");
});

// =========================================================================
// 23. SEGURIDAD (SEC-10) - BUILDER Y BUILDERSQLITE ANTI-SQLI Y ALLOWED_TABLES
// =========================================================================
$runner->runTest("Seguridad SEC-10 - Validación estructural en Builder / BuilderSqlite y ALLOWED_TABLES", function () use ($runner, $runSecSubprocess) {
  $pdo = new \PDO('sqlite::memory:');
  $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
  $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, role TEXT)');
  $pdo->exec("INSERT INTO users (name, role) VALUES ('Alice', 'user')");

  $threw = static function (callable $fn): bool {
    try {
      $fn();
      return false;
    } catch (\InvalidArgumentException|\Throwable $e) {
      return true;
    }
  };

  // Identificador de tabla malicioso
  $runner->assert($threw(fn() => new \Base\Builder\Builder('users; DROP TABLE users--', $pdo)), "Builder debe rechazar SQLi en nombre de tabla");

  // Clave de columna maliciosa en insert()/update()
  $runner->assert($threw(fn() => (new \Base\Builder\Builder('users', $pdo))->insert(['name = "x"; DROP TABLE users--' => 'hack'])), "Builder::insert() debe rechazar claves de columna con SQLi");
  $runner->assert($threw(fn() => (new \Base\Builder\Builder('users', $pdo))->update('id; --', 1, ['name' => 'Bob'])), "Builder::update() debe rechazar columna filtro inválida");

  // Operador inválido en where()
  $runner->assert($threw(fn() => (new \Base\Builder\Builder('users', $pdo))->where('id', '= 1 OR 1=1 --', 1)), "Builder::where() debe rechazar operadores fuera de lista blanca");

  // Proyección Select maliciosa vs agregación legítima
  $runner->assert($threw(fn() => (new \Base\Builder\Builder('users', $pdo))->select('id, (SELECT 1) AS x; DROP TABLE users')->get()), "Builder::select() debe rechazar comentarios/stacked queries");
  $aggRes = (new \Base\Builder\Builder('users', $pdo))->select('COUNT(DISTINCT id) AS total')->get();
  $runner->assert((int)($aggRes[0]['total'] ?? 0) === 1, "Builder::select() debe conservar compatibilidad con COUNT(DISTINCT col) AS alias");

  // limit() seguro ante strings no numéricos
  $runner->assert($threw(fn() => (new \Base\Builder\Builder('users', $pdo))->select('*')->limit('1; DROP TABLE users')), "Builder::limit() debe rechazar valores no numéricos");

  // fillable() filtra campos no permitidos contra mass-assignment
  $bFill = (new \Base\Builder\Builder('users', $pdo))->fillable(['name']);
  $bFill->insert(['name' => 'Carol', 'role' => 'admin']);
  $carol = (new \Base\Builder\Builder('users', $pdo))->where('name', 'Carol')->first();
  $runner->assert($carol && ($carol['role'] ?? null) === null, "fillable() debe ignorar columnas no autorizadas como 'role'");

  // BuilderSqlite limit() inválido
  $sqliteFile = str_replace('\\', '/', sys_get_temp_dir() . '/frame_sec_builder_' . uniqid() . '.sqlite');
  try {
    $sqliteDb = new \PDO('sqlite:' . $sqliteFile);
    $sqliteDb->exec('CREATE TABLE IF NOT EXISTS items (id INTEGER PRIMARY KEY, title TEXT)');
    $bSqlite = new \Base\Builder\BuilderSqlite('items');
    $runner->assert($threw(fn() => $bSqlite->limit('1 UNION SELECT 1')), "BuilderSqlite::limit() debe rechazar strings no numéricos");
  } finally {
    $bSqlite = null;
    $sqliteDb = null;
    @unlink($sqliteFile);
  }

  // ALLOWED_TABLES whitelist estricta opt-in (subproceso)
  $rootLit = var_export(ROOT_PATH, true);
  $resWhitelist = $runSecSubprocess(<<<PHP
define('ROOT_PATH', {$rootLit});
define('ALLOWED_TABLES', ['users']);
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
\$pdo = new PDO('sqlite::memory:');
try {
  new \\Base\\Builder\\Builder('posts', \$pdo);
  echo 'NO_EXCEPTION';
} catch (\\Throwable \$e) {
  echo 'THREW:' . \$e->getMessage();
}
PHP);
  $runner->assert(str_starts_with(trim($resWhitelist['output']), 'THREW:'), "ALLOWED_TABLES definido debe rechazar tablas fuera de la whitelist ('posts')");
});

// =========================================================================
// 24. SEGURIDAD (SEC-14 / SEC-15) - CSRF GLOBAL, JWT AUTHMODULE Y PLAINTEXT
// =========================================================================
$runner->runTest("Seguridad SEC-14/15 - CSRF en POST/PUT/PATCH/DELETE/_method y AuthModule JWT", function () use ($runner, $runSecSubprocess) {
  $token = \Base\Module\SecurityModule::getCsrfToken();
  $runner->assert(strlen($token) >= 32, "getCsrfToken() debe generar un token criptográfico");

  // Sin token, POST/PUT/PATCH/DELETE y POST + _method=PUT deben fallar
  $_POST = [];
  $_SERVER['HTTP_X_CSRF_TOKEN'] = '';
  $runner->assert(\Base\Module\SecurityModule::verifyCsrf(false, 'POST', []) === false, "verifyCsrf() debe fallar en POST sin token");
  $runner->assert(\Base\Module\SecurityModule::verifyCsrf(false, 'DELETE', []) === false, "verifyCsrf() debe fallar en DELETE sin token");
  $runner->assert(\Base\Module\SecurityModule::verifyCsrf(false, 'POST', ['_method' => 'PUT']) === false, "verifyCsrf() debe fallar en POST + _method=PUT sin token");

  // Con token válido en _token o header HTTP_X_CSRF_TOKEN debe aprobar
  $runner->assert(\Base\Module\SecurityModule::verifyCsrf(false, 'POST', ['_token' => $token]) === true, "verifyCsrf() debe aprobar _token válido");
  $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
  $runner->assert(\Base\Module\SecurityModule::verifyCsrf(false, 'PATCH', []) === true, "verifyCsrf() debe aprobar PATCH con X-CSRF-TOKEN válido");
  unset($_SERVER['HTTP_X_CSRF_TOKEN']);

  // Route::withoutCsrf() debe marcar exención explícita en la ruta y CsrfMiddleware respetarla
  \Core\Route::reset();
  \Core\Route::withoutCsrf()->post('/webhook-test', static function (): string {
    return 'HOOK_OK';
  });
  \Core\Route::post('/form-test', static function (): string {
    return 'FORM_OK';
  });
  $routes = \Core\Route::getRoutes();
  $hookExempt = false;
  $formExempt = false;
  foreach ($routes as $r) {
    if ($r['uri'] === '/webhook-test') {
      $hookExempt = in_array(\Base\Middleware\CsrfMiddleware::class, $r['exclude_middlewares'] ?? [], true);
    }
    if ($r['uri'] === '/form-test') {
      $formExempt = in_array(\Base\Middleware\CsrfMiddleware::class, $r['exclude_middlewares'] ?? [], true);
    }
  }
  $runner->assert($hookExempt === true && $formExempt === false, "Route::withoutCsrf() debe excluir CsrfMiddleware únicamente de esa ruta");
  \Core\Route::reset();

  // JWT AuthModule + rechazo de contraseñas en texto plano + tolerancia SEED ausente
  $rootLit = var_export(ROOT_PATH, true);
  $resJwt = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'testing', 'SEED' => '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef'];
\$_SERVER['APP_ENV'] = 'testing';
\$_SERVER['SEED'] = \$_ENV['SEED'];
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';

// 1. Builder::login() rechaza contraseña en texto plano
\$pdo = new PDO('sqlite::memory:');
\$pdo->exec('CREATE TABLE accounts (id INTEGER PRIMARY KEY, username TEXT, password TEXT, role INTEGER, status TEXT)');
\$pdo->exec("INSERT INTO accounts (id, username, password, role, status) VALUES (1, 'plainuser', '123456', 2, 'active')");
\$hashed = password_hash('SecretPass123!', PASSWORD_BCRYPT);
\$stmt = \$pdo->prepare("INSERT INTO accounts (id, username, password, role, status) VALUES (2, 'hashuser', ?, 2, 'active')");
\$stmt->execute([\$hashed]);

\$bPlain = new \\Base\\Builder\\Builder('accounts', \$pdo);
\$plainAttempt = \$bPlain->login('password', '123456', 'plainuser', ['username'], []);
\$bHash = new \\Base\\Builder\\Builder('accounts', \$pdo);
\$hashAttempt = \$bHash->login('password', 'SecretPass123!', 'hashuser', ['username'], []);

// 2. AuthModule::login() genera JWT compacto sin password y valida con validateJWT()
\\Base\\Module\\AuthModule::login(['id' => 2, 'username' => 'hashuser', 'password' => \$hashed, 'role' => 2, 'status' => 'active']);
\$sessionUser = \\Base\\Module\\AuthModule::user();
\$jwtCookie = \$_COOKIE['auth_token'] ?? '';
\$claims = \$jwtCookie !== '' ? \\Base\\Module\\TokenModule::validateJWT(\$jwtCookie) : false;

// 3. Simular nueva petición solo con cookie auth_token + comprobar restauración por Session::start()
\$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) {
  session_write_close();
}
\\Base\\Module\\Session::start();
\$restoredActive = \\Base\\Module\\Session::session_active();

echo json_encode([
  'plainRejected' => is_array(\$plainAttempt) && (\$plainAttempt[0] ?? true) === false,
  'hashAccepted' => is_array(\$hashAttempt) && (\$hashAttempt[0] ?? false) === true,
  'noPassInSession' => is_array(\$sessionUser) && !array_key_exists('password', \$sessionUser),
  'jwtHasStatus' => is_array(\$claims) && (\$claims['status'] ?? '') === 'active' && !array_key_exists('password', \$claims),
  'restoredActive' => \$restoredActive,
]);
PHP);
  $jwtData = json_decode(trim($resJwt['output']), true);
  $runner->assert(is_array($jwtData), "Subproceso AuthModule/JWT debe retornar JSON válido: " . $resJwt['output']);
  $runner->assert(($jwtData['plainRejected'] ?? false) === true, "Builder::login() debe rechazar contraseñas en texto plano");
  $runner->assert(($jwtData['hashAccepted'] ?? false) === true, "Builder::login() debe aceptar password_hash válido");
  $runner->assert(($jwtData['noPassInSession'] ?? false) === true && ($jwtData['jwtHasStatus'] ?? false) === true, "Sesión y JWT no deben exponer 'password' y sí alinear 'status'");
  $runner->assert(($jwtData['restoredActive'] ?? false) === true, "Session::start() debe validar cookie JWT generada por AuthModule::login()");

  // Token corrupto con SEED ausente no debe provocar fatal en Session::start()
  $resNoSeed = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'production', 'SEED' => ''];
\$_SERVER['APP_ENV'] = 'production';
\$_COOKIE['auth_token'] = 'header.payload.invalid_sig';
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
\\Base\\Module\\Session::start();
echo 'SURVIVED';
PHP);
  $runner->assert(str_contains($resNoSeed['output'], 'SURVIVED'), "Cookie JWT corrupta con SEED vacío no debe lanzar error fatal 500");
});

// =========================================================================
// 25. SEGURIDAD (SEC-07 / SEC-08 / SEC-09 / SEC-13) - XSS, REDIRECTS, DD Y PERMISOS
// =========================================================================
$runner->runTest("Seguridad SEC-07/08/09/13 - TextModule, Redirects /\\, dd() prod y ausencia de 0777", function () use ($runner, $runSecSubprocess) {
  // 1. TextModule::clean() decodifica entidades ANTES de eliminar scripts/atributos
  $cleaned = \Base\Module\TextModule::clean('&lt;script&gt;alert(1)&lt;/script&gt;<p onclick="evil()">Hola</p>');
  $runner->assert(!str_contains(strtolower($cleaned), '<script') && !str_contains(strtolower($cleaned), 'onclick') && str_contains($cleaned, 'Hola'), "TextModule::clean() debe neutralizar etiquetas codificadas y atributos de evento");

  // 2. sanitizeRichHtml conserva etiqueta permitida pero elimina atributos peligrosos y <script>
  $rich = \Base\Module\SecurityModule::sanitizeRichHtml('<p onclick="alert(1)" style="position:fixed">Texto</p><script>x()</script><a href="javascript:alert(1)">Link</a>', '<p><a>');
  $runner->assert(!str_contains($rich, '<script') && !str_contains($rich, 'onclick') && !str_contains($rich, 'style=') && !str_contains($rich, 'javascript:'), "sanitizeRichHtml() debe limpiar scripts, on*, style y javascript:");

  // 3. sanitizeRedirectUrl bloquea /\, //, URLs externas y CRLF
  $runner->assert(\Base\Module\SecurityModule::sanitizeRedirectUrl('/\\evil.example') === '/', "sanitizeRedirectUrl debe bloquear /\\");
  $runner->assert(\Base\Module\SecurityModule::sanitizeRedirectUrl('%2f%5cevil.example') === '/', "sanitizeRedirectUrl debe bloquear %2f%5c");
  $runner->assert(\Base\Module\SecurityModule::sanitizeRedirectUrl('//evil.example/a') === '/', "sanitizeRedirectUrl debe bloquear protocol-relative //");
  $runner->assert(\Base\Module\SecurityModule::sanitizeRedirectUrl('https://evil.example/phish') === '/', "sanitizeRedirectUrl debe bloquear dominios externos");
  $runner->assert(!str_contains(\Base\Module\SecurityModule::sanitizeRedirectUrl("/ok\r\nSet-Cookie: a=b"), "\r"), "sanitizeRedirectUrl debe eliminar CRLF");
  $runner->assert(\Base\Module\SecurityModule::sanitizeRedirectUrl('/panel/perfil?tab=2') === '/panel/perfil?tab=2', "sanitizeRedirectUrl debe conservar rutas locales seguras");

  // 4. dd() y debugComment() sin salida en producción
  $rootLit = var_export(ROOT_PATH, true);
  $resDd = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'production'];
\$_SERVER['APP_ENV'] = 'production';
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
ob_start();
dd(['db_pass' => 'secret'], false);
debugComment('hidden', 'dbg');
echo ob_get_clean();
PHP);
  $runner->assert(trim($resDd['output']) === '', "dd() y debugComment() no deben imprimir nada en producción");

  // 5. Verificar ausencia de umask(0) y 0777 en Base/Module/ y Base/Exec/
  $hasPermIssue = false;
  foreach ([ROOT_PATH . '/Base/Module', ROOT_PATH . '/Base/Exec'] as $scanDir) {
    $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($scanDir, \RecursiveDirectoryIterator::SKIP_DOTS));
    foreach ($it as $file) {
      if ($file->getExtension() !== 'php') continue;
      $src = (string)file_get_contents($file->getPathname());
      if (str_contains($src, 'umask(0)') || preg_match('/\b0777\b/', $src)) {
        $hasPermIssue = true;
      }
    }
  }
  $runner->assert(!$hasPermIssue, "Base/Module y Base/Exec no deben contener umask(0) ni permisos 0777");
});

// =========================================================================
// 26. SEGURIDAD (SEC-17 / SEC-18 / SEC-19 / SEC-04) - SSRF, PROXY CIDR, JSON ATOMICO Y DEPLOY
// =========================================================================
$runner->runTest("Seguridad SEC-17/18/19/04 - SafeHttpClient IPv6, Proxy CIDR, concurrencia flock y deploy.php", function () use ($runner, $runSecSubprocess) {
  // 1. SafeHttpClient::isPublicIp y validateUrlAndResolve
  $runner->assert(\Base\Module\Security\SafeHttpClient::isPublicIp('127.0.0.1') === false, "Loopback IPv4 debe ser bloqueado");
  $runner->assert(\Base\Module\Security\SafeHttpClient::isPublicIp('169.254.169.254') === false, "Cloud Metadata IPv4 debe ser bloqueado");
  $runner->assert(\Base\Module\Security\SafeHttpClient::isPublicIp('100.64.0.1') === false, "CGNAT IPv4 debe ser bloqueado");
  $runner->assert(\Base\Module\Security\SafeHttpClient::isPublicIp('::1') === false, "Loopback IPv6 ::1 debe ser bloqueado");
  $runner->assert(\Base\Module\Security\SafeHttpClient::isPublicIp('fc00::1') === false, "ULA IPv6 fc00::/7 debe ser bloqueado");
  $runner->assert(\Base\Module\Security\SafeHttpClient::isPublicIp('fe80::1') === false, "Link-local IPv6 fe80::/10 debe ser bloqueado");
  $runner->assert(\Base\Module\Security\SafeHttpClient::isPublicIp('::ffff:127.0.0.1') === false, "IPv4-mapped IPv6 ::ffff:127.0.0.1 debe ser bloqueado");
  $runner->assert(\Base\Module\Security\SafeHttpClient::isPublicIp('8.8.8.8') === true, "IPv4 pública 8.8.8.8 debe ser aceptada");

  $ssrfMapped = \Base\Module\Security\SafeHttpClient::validateUrlAndResolve('http://[::ffff:127.0.0.1]/admin');
  $ssrfScheme = \Base\Module\Security\SafeHttpClient::validateUrlAndResolve('file:///etc/passwd');
  $runner->assert(empty($ssrfMapped['ok']) && empty($ssrfScheme['ok']), "SafeHttpClient debe bloquear esquema file:// e IP mapeada privada");

  // 2. TRUSTED_PROXIES CIDR real (sin prefix spoofing) y X-Forwarded-Proto bloqueado sin proxy confiable
  $rootLit = var_export(ROOT_PATH, true);
  $resProxy = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'production', 'TRUSTED_PROXIES' => '10.0.0.0/24'];
\$_SERVER['APP_ENV'] = 'production';
\$_SERVER['TRUSTED_PROXIES'] = '10.0.0.0/24';
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';

// Caso A: IP externa spoofeando X-Forwarded-*
\$_SERVER['REMOTE_ADDR'] = '203.0.113.99';
\$_SERVER['HTTP_X_FORWARDED_FOR'] = '8.8.8.8';
\$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
\$ipA = \\Base\\Module\\SecurityModule::resolveClientIp();
\$httpsA = \\Base\\Module\\SecurityModule::isHttpsRequest();

// Caso B: IP fuera de 10.0.0.0/24 si TRUSTED_PROXIES fuera 10.0.0.2/32 (verificar CIDR 10.0.0.0/29)
\$match29False = \\Base\\Module\\SecurityModule::isIpInCidr('10.0.0.25', '10.0.0.0/29');
\$match29True  = \\Base\\Module\\SecurityModule::isIpInCidr('10.0.0.5', '10.0.0.0/29');

// Caso C: Proxy confiable dentro de 10.0.0.0/24 sí resuelve cliente real y HTTPS
\$_SERVER['REMOTE_ADDR'] = '10.0.0.5';
\$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.10, 10.0.0.5';
\$ipC = \\Base\\Module\\SecurityModule::resolveClientIp();
\$httpsC = \\Base\\Module\\SecurityModule::isHttpsRequest();

echo json_encode([
  'ipA' => \$ipA,
  'httpsA' => \$httpsA,
  'match29False' => \$match29False,
  'match29True' => \$match29True,
  'ipC' => \$ipC,
  'httpsC' => \$httpsC,
]);
PHP);
  $proxyData = json_decode(trim($resProxy['output']), true);
  $runner->assert(($proxyData['ipA'] ?? '') === '203.0.113.99' && ($proxyData['httpsA'] ?? true) === false, "Cliente no confiable no puede falsificar IP ni HTTPS");
  $runner->assert(($proxyData['match29False'] ?? true) === false && ($proxyData['match29True'] ?? false) === true, "isIpInCidr debe validar máscara CIDR binaria sin coincidencia de prefijo string");
  $runner->assert(($proxyData['ipC'] ?? '') === '198.51.100.10' && ($proxyData['httpsC'] ?? false) === true, "Proxy dentro de TRUSTED_PROXIES debe resolver la IP real y HTTPS");

  // 3. Concurrencia/integridad JSON atómica en AccessBlocker y AntiScraper (aislado en sandbox para no crear /App en el framework)
  $tmpSafetyProj = str_replace('\\', '/', sys_get_temp_dir() . '/frame_tmp_safety_' . uniqid());
  try {
    @mkdir($tmpSafetyProj . '/App/Safety', 0755, true);
    $tmpSafetyLit = var_export($tmpSafetyProj, true);
    $rootLitSafety = var_export(ROOT_PATH, true);
    $resSafety = $runSecSubprocess(<<<PHP
define('ROOT_PATH', {$tmpSafetyLit});
require_once {$rootLitSafety} . '/vendor/autoload.php';
require_once {$rootLitSafety} . '/config.php';
for (\$i = 0; \$i < 25; \$i++) {
  \Base\Module\Security\AccessBlocker::recordIntrusionAttempt("198.51.100." . (\$i % 5), 'Test intento', 100, 3600);
  \Base\Module\Security\AntiScraper::checkScrapingRateLimit("198.51.100." . (\$i % 5), 200);
}
\$blockerJson = json_decode((string)@file_get_contents(\Base\Module\Security\AccessBlocker::getStorageFilePath()), true);
\$scraperJson = json_decode((string)@file_get_contents(\Base\Module\Security\AntiScraper::getRateStoragePath()), true);
echo json_encode(['ok' => is_array(\$blockerJson) && is_array(\$scraperJson)]);
PHP);
    $safetyData = json_decode(trim($resSafety['output']), true);
    $runner->assert(($safetyData['ok'] ?? false) === true, "AccessBlocker y AntiScraper deben preservar JSON íntegro tras escrituras repetidas");
  } finally {
    frameTestRmDir($tmpSafetyProj);
  }

  // 4. Plantilla deploy.php oculta huella en GET y contiene guardias ZipSlip/Symlinks
  if (!class_exists('DeployPackage', false)) {
    require_once ROOT_PATH . '/Base/ScriptComposer/DeployPackage.php';
  }
  $tpl = \DeployPackage::getDeployReceiverTemplate('abcdef0123456789abcdef0123456789');
  $runner->assert(!str_contains($tpl, 'Frame Deploy Receiver'), "deploy.php no debe exponer banner identificativo");
  $runner->assert(str_contains($tpl, 'DEPLOY_ENABLED') && str_contains($tpl, 'OPSYS_UNIX') && str_contains($tpl, 'DEPLOY_ALLOWED_IPS'), "deploy.php debe validar DEPLOY_ENABLED, symlinks Unix y lista de IPs");

  $tmpDeploy = tempnam(sys_get_temp_dir(), 'frame_deploy_tpl_') . '.php';
  file_put_contents($tmpDeploy, $tpl);
  $tmpDeployLit = var_export($tmpDeploy, true);
  $resGetDeploy = $runSecSubprocess(<<<PHP
\$_SERVER['REQUEST_METHOD'] = 'GET';
register_shutdown_function(function () {
  echo '|HTTP:' . http_response_code();
});
require {$tmpDeployLit};
PHP);
  @unlink($tmpDeploy);
  $runner->assert(str_contains($resGetDeploy['output'], '|HTTP:404') && str_contains($resGetDeploy['output'], 'Not found'), "GET /deploy.php debe responder 404 genérico");

  // 5. LoadStyle carga loader.js desde ruta pública App/Rsc/JsLoad/ y nunca desde /vendor/
  $tmpProj = str_replace('\\', '/', sys_get_temp_dir() . '/frame_tmp_loadstyle_' . uniqid());
  try {
    @mkdir($tmpProj . '/App/Public/Min/Js', 0755, true);
    @mkdir($tmpProj . '/App/Public/Min/Css', 0755, true);
    file_put_contents($tmpProj . '/jsConfig.json', '{"functions":{}}');
    $tmpProjLit = var_export($tmpProj, true);
    $rootLit = var_export(ROOT_PATH, true);
    $resLoader = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'production'];
\$_SERVER['APP_ENV'] = 'production';
define('ROOT_PATH', {$tmpProjLit});
require_once {$rootLit} . '/vendor/autoload.php';
require_once {$rootLit} . '/config.php';
ob_start();
require {$rootLit} . '/Core/ConfigLoader/LoadStyle.php';
echo ob_get_clean();
PHP);
    $runner->assert(str_contains($resLoader['output'], '/App/Rsc/JsLoad/loader.js?v=') && !str_contains($resLoader['output'], '/vendor/'), "LoadStyle debe servir loader.js desde /App/Rsc/JsLoad/ y nunca desde /vendor/");

    // 6. LoadViewStyle::library() publica librerías desde vendor/ hacia App/Rsc/Library/ sin emitir URLs a /vendor/
    @mkdir($tmpProj . '/vendor/eber/framework/Resources/Library/DemoLib', 0755, true);
    file_put_contents($tmpProj . '/vendor/eber/framework/Resources/Library/DemoLib/demoLib.js', 'console.log("ok");');
    file_put_contents($tmpProj . '/vendor/eber/framework/Resources/Library/singleLib.js', 'console.log("single");');
    $resLibs = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'production'];
\$_SERVER['APP_ENV'] = 'production';
define('ROOT_PATH', {$tmpProjLit});
require_once {$rootLit} . '/vendor/autoload.php';
require_once {$rootLit} . '/config.php';
\$lvs = new \\Core\\ConfigLoader\\LoadViewStyle();
ob_start();
\$lvs->library('DemoLib');
\$lvs->library('singleLib');
echo ob_get_clean();
PHP);
    $runner->assert(
      str_contains($resLibs['output'], '/App/Rsc/Library/DemoLib/demoLib.js') &&
      str_contains($resLibs['output'], '/App/Rsc/Library/singleLib.js') &&
      is_file($tmpProj . '/App/Rsc/Library/DemoLib/demoLib.js') &&
      is_file($tmpProj . '/App/Rsc/Library/singleLib.js') &&
      !str_contains($resLibs['output'], '/vendor/'),
      "LoadViewStyle::library() debe autopublicar librerías de vendor/ hacia App/Rsc/Library/ y nunca emitir URLs /vendor/"
    );
  } finally {
    frameTestRmDir($tmpProj);
  }

  // 7. AccessBlocker no debe auto-bloquear loopback localhost en desarrollo ni ante falsos positivos repetidos
  $runner->assert(
    \Base\Module\Security\AccessBlocker::recordIntrusionAttempt('::1', 'Dev test', 1, 60) === false &&
    \Base\Module\Security\AccessBlocker::recordIntrusionAttempt('127.0.0.1', 'Dev test', 1, 60) === false,
    "AccessBlocker::recordIntrusionAttempt() no debe auto-bloquear 127.0.0.1 ni ::1 en desarrollo"
  );

  // 8. config.php con valores vacíos "" en .env conserva defaults seguros (CSRF_PROTECTION=true, timeouts/dimensiones válidas)
  $rootLit = var_export(ROOT_PATH, true);
  $resEmptyEnv = $runSecSubprocess(<<<PHP
\$_ENV = [
  'APP_ENV' => '',
  'CSRF_PROTECTION' => '',
  'DB_POOLING' => '',
  'DB_CONNECTION' => '',
  'MAX_IMAGE_WIDTH' => '',
  'MAX_IMAGE_HEIGHT' => '',
  'MAX_IMAGE_KB' => '0',
  'QUALITY_STEP' => '',
  'GEO_API_PRIMARY' => '',
  'GEO_REQUEST_TIMEOUT' => '',
  'IMAGE_FORMAT' => '',
];
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
echo json_encode([
  'csrf' => CSRF_PROTECTION,
  'pooling' => DB_POOLING,
  'driver' => DB_DRIVER,
  'maxW' => MAX_IMAGE_WIDTH,
  'maxKb' => MAX_IMAGE_KB,
  'step' => QUALITY_STEP,
  'geoPrimary' => GEO_API_PRIMARY,
  'geoTimeout' => GEO_REQUEST_TIMEOUT,
  'fmt' => OUTPUT_FORMAT,
  'cookieSecureHttp' => (string)ini_get('session.cookie_secure'),
]);
PHP);
  $emptyData = json_decode(trim($resEmptyEnv['output']), true);
  $runner->assert(
    is_array($emptyData) &&
    $emptyData['csrf'] === true &&
    $emptyData['pooling'] === true &&
    $emptyData['driver'] === 'mysql' &&
    $emptyData['maxW'] === 1920 &&
    $emptyData['maxKb'] === 0 &&
    $emptyData['step'] === 5 &&
    $emptyData['geoPrimary'] === 'https://ip.guide/' &&
    $emptyData['geoTimeout'] === 5 &&
    $emptyData['fmt'] === 'webp' &&
    $emptyData['cookieSecureHttp'] === '0',
    "config.php debe preservar defaults seguros aunque .env tenga cadenas vacías ''"
  );
});

// =========================================================================
// 26. FORM UI MODULE, THEME INPUTS, JIT RULES E INPUT STUDIO
// =========================================================================
$runner->runTest("FormUiModule - Renderizado de los 19 componentes, tokens, compatibilidad legacy y XSS", function () use ($runner) {
  \Base\Module\FormUiModule::resetConfig();

  // 1. Verificar constantes y configuración global/reset
  $runner->assert(count(\Base\Module\FormUiModule::COMPONENT_TYPES) === 19, "FormUiModule debe definir exactamente 19 tipos de componentes");

  \Base\Module\FormUiModule::configStyle([
    'btnPrimaryBg' => '#1E40AF',
    'btnPrimaryText' => 'textw',
    'radius' => 20,
    'touchSize' => 48,
  ]);
  $cfg = \Base\Module\FormUiModule::getGlobalConfig();
  $runner->assert($cfg['btnPrimaryBg'] === '#1E40AF' && (int)$cfg['radius'] === 20 && (int)$cfg['touchSize'] === 48, "FormUiModule::configStyle debe actualizar propiedades globales");

  // 2. Resolución segura de tokens de color (y bloqueo de inyección)
  $tokBack = \Base\Module\FormUiModule::resolveColorToken('back6');
  $runner->assert($tokBack['cssValue'] === 'var(--back-color6, #d3d3d3)', "resolveColorToken debe resolver back6 a CSS var");
  $tokHex = \Base\Module\FormUiModule::resolveColorToken('#FF5500');
  $runner->assert($tokHex['cssValue'] === '#FF5500', "resolveColorToken debe aceptar #HEX válidos");
  $tokBad = \Base\Module\FormUiModule::resolveColorToken('red; } body { background: url(javascript:alert(1)) }');
  $runner->assert($tokBad['cssValue'] === 'transparent' && !str_contains($tokBad['cssValue'], 'javascript:'), "resolveColorToken debe rechazar payloads maliciosos");

  // 3. Renderizado de los 16 componentes sin errores y con clase base .ui-input-component
  foreach (\Base\Module\FormUiModule::COMPONENT_TYPES as $compType) {
    $html = \Base\Module\FormUiModule::render($compType);
    $runner->assert(
      $html !== '' && !str_contains($html, 'not supported') && str_contains($html, 'ui-input-component'),
      "FormUiModule::render('{$compType}') debe generar markup válido"
    );
  }

  // 4. Separación Save vs Cancel + Retrocompatibilidad clásica + Escape XSS
  $cropHtml = \Base\Module\FormUiModule::buildHtmlSnippet('cropImage', [
    'name' => 'avatar" onclick="alert(1)',
    'label' => 'Foto <script>x</script>',
    'wrapContainer' => true,
    'boxImage' => 'back1 p10',
    'boxBtnImage' => 'p10 br10',
    'uiBtnPrimary' => 'back6 textw',
    'uiBtnSecondary' => 'back2 texto',
    'inlineVars' => true,
  ]);
  $runner->assert(str_contains($cropHtml, '<div class="br15 p15 ui-field-card"') && str_contains($cropHtml, '<label'), "buildHtmlSnippet debe soportar wrapContainer y label");
  $runner->assert(str_contains($cropHtml, 'box-image="back1 p10"') && str_contains($cropHtml, 'box-btn-image="p10 br10"'), "buildHtmlSnippet debe preservar atributos legacy");
  $runner->assert(str_contains($cropHtml, 'ui-btn-primary="back6 textw"') && str_contains($cropHtml, 'ui-btn-secondary="back2 texto"'), "buildHtmlSnippet debe separar zonas Guardar y Cancelar");
  $runner->assert(str_contains($cropHtml, '--ui-btn-primary-bg: #1E40AF') && str_contains($cropHtml, '--ui-touch-size: 48px'), "buildHtmlSnippet debe emitir variables --ui-* inline cuando se solicita");
  $runner->assert(!str_contains($cropHtml, '<script>') && !str_contains($cropHtml, '" onclick="alert(1)"'), "buildHtmlSnippet debe escapar atributos y etiquetas XSS");

  // 5. Helpers globales _inputToString() e _input()
  $helperStr = _inputToString('datePicker', ['name' => 'fecha_cita', 'mode' => 'range', 'showPresets' => true]);
  $runner->assert(str_contains($helperStr, 'class="date-picker ui-input-component"') && str_contains($helperStr, 'data-mode="range"'), "_inputToString debe delegar a FormUiModule");
  ob_start();
  _input('stepperInput', ['name' => 'qty', 'min' => 1, 'max' => 10]);
  $echoOut = ob_get_clean();
  $runner->assert(str_contains($echoOut, 'class="stepper-input ui-input-component"'), "_input debe imprimir HTML directo");

  \Base\Module\FormUiModule::resetConfig();
});

$runner->runTest("Helpers seguros uiInput/uiForm/uiChart, Theme Studio PHP snippets y textLimiter", function () use ($runner) {
  \Base\Module\FormUiModule::resetConfig();

  // 1. Helpers seguros para short-echo (uiInput, uiForm, uiChart) y textLimiter inicialización
  $uiInputStr = uiInput('textLimiter', ['value' => 'hola value', 'limit' => 160, 'rows' => 5]);
  $runner->assert(
    str_contains($uiInputStr, 'class="text-limiter ui-input-component"') &&
    str_contains($uiInputStr, '<span class="tl-current">10</span> / <span class="tl-limit">160</span>'),
    "uiInput('textLimiter') debe retornar string y calcular conteo inicial real en chars"
  );
  $uiInputWords = uiInput('textLimiter', ['value' => 'uno dos tres', 'limitType' => 'words', 'limit' => 10]);
  $runner->assert(
    str_contains($uiInputWords, '<span class="tl-current">3</span> / <span class="tl-limit">10</span>') &&
    !str_contains($uiInputWords, 'maxlength='),
    "textLimiter con limitType=words debe contar palabras iniciales sin imponer maxlength"
  );
  $tlA = uiInput('textLimiter', ['name' => 'bio']);
  $tlB = uiInput('textLimiter', ['name' => 'bio']);
  preg_match('/id="(tl-counter-[^"]+)"/', $tlA, $mTlA);
  preg_match('/id="(tl-counter-[^"]+)"/', $tlB, $mTlB);
  $runner->assert(!empty($mTlA[1]) && !empty($mTlB[1]) && $mTlA[1] !== $mTlB[1], "textLimiter sin id explícito debe generar IDs de contador únicos por instancia");

  $tlOneRow = uiInput('textLimiter', ['value' => 'Esc', 'rows' => 1]);
  $runner->assert(str_contains($tlOneRow, 'rows="1"'), "textLimiter debe respetar rows=1");
  $taOneRow = uiInput('textareaInput', ['value' => 'Esc', 'rows' => 1]);
  $runner->assert(str_contains($taOneRow, 'rows="1"'), "textareaInput debe permitir rows=1");
  $formCompCss = (string)file_get_contents(ROOT_PATH . '/Resources/Css/formComponents.css');
  $runner->assert(
    !preg_match('/textarea\.text-limiter\s*\{[^}]*min-height:\s*110px/s', $formCompCss) &&
    !preg_match('/textarea\.ui-textarea\s*\{[^}]*min-height:\s*110px/s', $formCompCss),
    "formComponents.css no debe fijar min-height: 110px en textarea.text-limiter ni textarea.ui-textarea para permitir rows=1"
  );

  $uiFormStr = uiForm(['action' => '/test', 'method' => 'POST', 'csrf' => false], [
    ['type' => 'textInput', 'name' => 'nombre'],
  ]);
  $runner->assert(str_contains($uiFormStr, '<form') && str_contains($uiFormStr, 'name="nombre"'), "uiForm debe retornar string HTML válido para <?=");

  $uiChartStr = uiChart('arcMeter', ['value' => 80]);
  $runner->assert(str_contains($uiChartStr, '<svg'), "uiChart debe retornar SVG string válido para <?=");

  $inputSnippetRes = \Base\Studio\Controllers\ThemeStudioController::renderInputPayload([
    'type' => 'textLimiter',
    'localParams' => ['value' => 'hola value', 'rows' => 5],
  ]);
  $runner->assert(
    str_contains($inputSnippetRes['phpSnippet'] ?? '', '<?= uiInput(') &&
    !str_contains($inputSnippetRes['phpSnippet'] ?? '', '<?= _input('),
    "ThemeStudioController::renderInputPayload debe emitir <?= uiInput(...) ?> y nunca <?= _input(...) ?>"
  );

  $formSnippetRes = \Base\Studio\Controllers\ThemeStudioController::renderFormPayload([
    'formConfig' => ['action' => '/save', 'method' => 'POST'],
    'stepsOrFields' => [['type' => 'textInput', 'name' => 'titulo']],
  ]);
  $runner->assert(
    str_contains($formSnippetRes['phpFormSnippet'] ?? '', '<?= uiForm(') &&
    str_contains($formSnippetRes['phpFieldsSnippet'] ?? '', '<?= uiInput(') &&
    !str_contains($formSnippetRes['phpFormSnippet'] ?? '', '<?= _form(') &&
    !str_contains($formSnippetRes['phpFieldsSnippet'] ?? '', '<?= _input('),
    "ThemeStudioController::renderFormPayload debe emitir <?= uiForm(...) ?> y <?= uiInput(...) ?>"
  );

  $studioHtml = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/themeStudio.php');
  $runner->assert(
    str_contains($studioHtml, 'id="iuOptWrapContainer" onchange=') &&
    str_contains($studioHtml, 'id="iuOptIncludeLabel" onchange=') &&
    str_contains($studioHtml, 'id="iuOptIncludeGlobalInCode" onchange=') &&
    str_contains($studioHtml, 'id="iuOptInlineVars" onchange=') &&
    str_contains($studioHtml, 'id="iuOptMultiline" checked onchange='),
    "En el dock de código de Inputs solo iuOptMultiline debe iniciar marcado por defecto"
  );

  \Base\Module\FormUiModule::resetConfig();
});

$runner->runTest("ThemeModule (inputs) + JIT Rules (InputRule y StylesRule touch)", function () use ($runner) {
  // 1. Persistencia y compilación de inputs en ThemeModule
  $defInputs = \Base\Module\ThemeModule::getDefaultInputsConfig();
  $runner->assert(isset($defInputs['btnPrimaryBg'], $defInputs['btnSecondaryBg'], $defInputs['touchSize']), "ThemeModule::getDefaultInputsConfig debe exponer tokens de inputs");

  $defTheme = \Base\Module\ThemeModule::getDefaultConfig();
  $runner->assert(isset($defTheme['inputs']) && (int)$defTheme['inputs']['radius'] === 15, "getDefaultConfig debe incluir sección inputs");

  $customTheme = \Base\Module\ThemeModule::getDefaultConfig('default', 'Predeterminado');
  $customTheme['inputs']['preset'] = 'pill';
  $customTheme['inputs']['radius'] = 24;
  $customTheme['inputs']['touchSize'] = 48;
  $customTheme['inputs']['fontSize'] = 18;
  $customTheme['inputs']['btnPrimaryBg'] = '#0F766E';
  $customTheme['inputs']['localOverrides'] = ['cropImage' => ['cropShape' => 'circle']];

  $tmpDir = str_replace('\\', '/', sys_get_temp_dir() . '/frame_ui_theme_' . uniqid());
  try {
    @mkdir($tmpDir, 0777, true);
    $tmpJson = $tmpDir . '/theme.json';
    $runner->assert(\Base\Module\ThemeModule::saveConfig($customTheme, $tmpJson) === true, "ThemeModule::saveConfig debe guardar inputs");

    $reloaded = \Base\Module\ThemeModule::loadConfig($tmpJson);
    $runner->assert((int)$reloaded['inputs']['radius'] === 24 && (int)$reloaded['inputs']['fontSize'] === 18 && $reloaded['inputs']['btnPrimaryBg'] === '#0F766E', "loadConfig debe persistir theme.inputs");
    $runner->assert(($reloaded['inputs']['localOverrides']['cropImage']['cropShape'] ?? '') === 'circle', "loadConfig debe preservar localOverrides de inputs");

    $compiledCss = \Base\Module\ThemeModule::compileToCss($reloaded);
    $runner->assert(str_contains($compiledCss, '--ui-radius: 24px;') && str_contains($compiledCss, '--ui-font-size: 18px;') && str_contains($compiledCss, '--ui-btn-primary-bg: #0F766E;'), "compileToCss debe emitir variables --ui-* en _configTheme.css");
    $runner->assert(!str_contains($compiledCss, 'cropShape') && !str_contains($compiledCss, 'localOverrides'), "compileToCss no debe filtrar claves JSON de localOverrides al CSS");

    // Recompilar sobre CSS previo no debe duplicar --ui-* ni --theme-active
    $recompiledCss = \Base\Module\ThemeModule::compileToCss($reloaded, $compiledCss);
    $runner->assert(
      substr_count($recompiledCss, '--ui-radius:') === 1 &&
      substr_count($recompiledCss, '--theme-active:') === 1,
      "compileToCss sobre CSS existente no debe duplicar --ui-* ni --theme-active"
    );
  } finally {
    frameTestRmDir($tmpDir);
  }

  // 2. Nuevas reglas JIT: InputRule y StylesRule touch
  $inputRule = new \Base\LibraryCssJit\InputRule();
  $stylesRule = new \Base\LibraryCssJit\StylesRule();

  $runner->assert(str_contains((string)$inputRule->processWord('accent2'), 'accent-color: var(--back-color2'), "InputRule debe compilar accent2");
  $runner->assert(str_contains((string)$inputRule->processWord('focus-ring3'), ':focus-visible'), "InputRule debe compilar focus-ring3");
  $runner->assert((string)$inputRule->processWord('ui-radius-20') === ".ui-radius-20 { --ui-radius: 20px !important; }\n", "InputRule debe compilar ui-radius-20");
  $runner->assert((string)$inputRule->processWord('ui-touch-48') === ".ui-touch-48 { --ui-touch-size: 48px !important; }\n", "InputRule debe compilar ui-touch-48");
  $runner->assert((string)$inputRule->processWord('ui-text-18') === ".ui-text-18 { --ui-font-size: 18px !important; }\n", "InputRule debe compilar ui-text-18");

  $runner->assert(str_contains((string)$stylesRule->processWord('touch-target'), 'min-height: var(--ui-touch-size, 44px)'), "StylesRule debe compilar touch-target con --ui-touch-size");
  $runner->assert(str_contains((string)$stylesRule->processWord('touch-none'), 'touch-action: none'), "StylesRule debe compilar touch-none");
  $runner->assert(str_contains((string)$stylesRule->processWord('touch-manipulation'), 'touch-action: manipulation'), "StylesRule debe compilar touch-manipulation");
  $runner->assert(str_contains((string)$stylesRule->processWord('tap-transparent'), '-webkit-tap-highlight-color: transparent'), "StylesRule debe compilar tap-transparent");
});

$runner->runTest("Input Studio + Recursos JS/CSS - Assets autocontenidos, renderInputPayload y sin ES imports en Resources/Js", function () use ($runner) {
  // 1. Assets autocontenidos para Theme Studio
  $assets = \Base\Studio\Controllers\ThemeStudioController::getInputsStudioAssets(ROOT_PATH);
  $runner->assert(!empty($assets['css']) && str_contains($assets['css'], '.ui-dp-popover') && str_contains($assets['css'], '--ui-btn-primary-bg'), "getInputsStudioAssets debe cargar CSS de formComponents con tokens --ui-*");
  $runner->assert(!empty($assets['js']) && str_contains($assets['js'], 'window.FmeUi') && str_contains($assets['js'], 'window.initFormUiComponents'), "getInputsStudioAssets debe incluir uiFormUtils e inicializador de studio");
  $runner->assert(!preg_match('/^\s*export\s+function/m', $assets['js']), "getInputsStudioAssets debe limpiar keywords export para IIFE");

  // 2. Endpoint lógico renderInputPayload (todos + individual + HTML-first snippet)
  $allPayload = \Base\Studio\Controllers\ThemeStudioController::renderInputPayload([
    'type' => 'all',
    'activeInput' => 'datePicker',
    'globalConfig' => ['radius' => 18, 'fontSize' => 16, 'btnPrimaryBg' => '#2563EB'],
    'codeOptions' => ['wrapContainer' => true, 'label' => 'Fecha', 'inlineVars' => true],
  ]);
  $runner->assert(!empty($allPayload['success']) && count($allPayload['inputs'] ?? []) === count(\Base\Module\FormUiModule::COMPONENT_TYPES), "renderInputPayload('all') debe devolver los 19 componentes");
  $runner->assert(str_contains($allPayload['htmlSnippet'] ?? '', 'class="date-picker ui-input-component"'), "renderInputPayload debe devolver htmlSnippet del activeInput");
  $runner->assert(str_contains($allPayload['htmlSnippet'] ?? '', '--ui-radius: 18px') && str_contains($allPayload['htmlSnippet'] ?? '', '--ui-font-size: 16px'), "renderInputPayload debe aplicar globalConfig al htmlSnippet");

  // Verificación de supresión explícita de label cuando usuario desmarca Incluir <label>
  $noLabelPayload = \Base\Studio\Controllers\ThemeStudioController::renderInputPayload([
    'type' => 'colorPicker',
    'localParams' => ['label' => 'Color guardado'],
    'codeOptions' => ['wrapContainer' => false, 'label' => ''],
  ]);
  $runner->assert(!empty($noLabelPayload['success']) && !str_contains($noLabelPayload['htmlSnippet'] ?? '', '<label'), "codeOptions.label vacío explícito debe omitir <label> en htmlSnippet");

  // 3. Presencia en vista ThemeStudio (con pestaña HTML Completo activa primero)
  $studioView = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/themeStudio.php');
  $runner->assert(
    str_contains($studioView, 'id="inputSandboxView"') &&
    str_contains($studioView, 'id="tab-inputs"') &&
    str_contains($studioView, 'class="cs-code-tab active" id="iuCodeTab_php"') &&
    str_contains($studioView, 'id="iuCodeTab_html"') &&
    str_contains($studioView, 'id="ts-inputs-core-css"') &&
    str_contains($studioView, 'id="ts-inputs-core-js"') &&
    str_contains($studioView, 'id="iuInlinePreviewHost"') &&
    str_contains($studioView, 'id="iu_fontSize"') &&
    str_contains($studioView, 'id="iuLocal_class"') &&
    str_contains($studioView, 'renderFocusedHiddenPreview') &&
    str_contains($studioView, 'toggleInputTouchSim'),
    "themeStudio.php debe incluir UI / Input Studio con tab HTML Completo activa primero, vista inline de popovers/modales ocultos y simulador touch"
  );

  // 3.5 Todos los componentes con modal/popover/preview oculto deben soportar vista previa inline en Enfoque
  $runner->assert(str_contains($assets['css'], '.is-inline-preview'), "formComponents.css debe incluir reglas .is-inline-preview para vista en vivo al enfocar");
  $runner->assert(
    !str_contains($assets['css'], ':where(.ui-btn') &&
    !str_contains($assets['css'], ':where(.crop-zoom-btn)') &&
    !str_contains($assets['css'], ':where(.js-crop-img-mask)') &&
    str_contains($assets['css'], 'button.ui-btn-primary') &&
    str_contains($assets['css'], 'button.ui-btn-secondary'),
    "formComponents.css debe usar especificidad suficiente en botones/inputs para no perder ante _config-normalize.css"
  );
  $utilsSrc = (string)file_get_contents(ROOT_PATH . '/Resources/Js/uiFormUtils.js');
  $runner->assert(
    str_contains($utilsSrc, "closest('[style*=\"--ui-\"]')") && str_contains($utilsSrc, "closest('.ui-field-card')"),
    "uiFormUtils::copyUiVars debe propagar variables --ui-* entre wrapper .ui-field-card, input y portales"
  );
  foreach (['cropImage.js', 'formComponents.js', 'datePicker.js', 'timePicker.js', 'dropdown.js', 'loadImgModern.js', 'fileDropzone.js'] as $inlineCompFile) {
    $compSrc = (string)file_get_contents(ROOT_PATH . '/Resources/Js/Components/' . $inlineCompFile);
    $runner->assert(
      str_contains($compSrc, 'fme:renderInlinePreview') && str_contains($compSrc, 'is-inline-preview'),
      "Componente {$inlineCompFile} debe soportar fme:renderInlinePreview e .is-inline-preview sin afectar su apertura normal"
    );
  }

  // 4. Ningún archivo en Resources/Js o Resources/Js/Components debe tener `import ... from` (rompe MinifyModule)
  $jsFiles = array_merge(
    glob(ROOT_PATH . '/Resources/Js/*.js') ?: [],
    glob(ROOT_PATH . '/Resources/Js/Components/*.js') ?: []
  );
  $runner->assert(count($jsFiles) >= 16, "Resources/Js debe contener utilidades y componentes");
  foreach ($jsFiles as $jsFile) {
    $src = (string)file_get_contents($jsFile);
    $runner->assert(
      !preg_match('/^\s*import\s+[\s\S]*?from\s+["\']/m', $src),
      "Archivo JS no debe contener imports ES entre módulos para compatibilidad MinifyModule: " . basename($jsFile)
    );
  }

  // 5. jsConfig.json incluye uiFormUtils.js en priority y todos los componentes nuevos en functions.defer
  $jsCfg = json_decode((string)file_get_contents(ROOT_PATH . '/jsConfig.json'), true);
  $runner->assert(in_array('uiFormUtils.js', $jsCfg['priority'] ?? [], true), "jsConfig.json priority debe incluir uiFormUtils.js");
  foreach (['datePicker', 'timePicker', 'rangeSlider', 'passwordInput', 'otpCodeInput', 'tagsInput', 'stepperInput', 'ratingInput', 'fileDropzone'] as $fn) {
    $runner->assert(array_key_exists($fn, $jsCfg['functions']['defer'] ?? []), "jsConfig.json functions.defer debe registrar {$fn}");
  }
});

// =========================================================================
// PRUEBA 30: Frame Studio Modular, Módulos JS, ConfigSchema y Vault AEAD
// =========================================================================
$runner->runTest("Frame Studio Modular + Módulos JS + ConfigSchema + Vault AEAD + .gitignore sensible", function () use ($runner) {
  // 1. Fase 1: Encapsulación Base/Studio/ y exclusión en DeployPackage
  $runner->assert(class_exists(\Base\Studio\StudioKernel::class), "StudioKernel debe existir en Base\\Studio");
  $runner->assert(!file_exists(ROOT_PATH . '/Base/Control/ThemeStudioControl.php'), "ThemeStudioControl legacy debe haber sido removido");
  $runner->assert(!file_exists(ROOT_PATH . '/Base/Views/themeStudio.php'), "Base/Views/themeStudio.php legacy debe haber sido removido");
  $runner->assert(file_exists(ROOT_PATH . '/Base/Studio/Views/themeStudio.php'), "Vista encapsulada en Base/Studio/Views/themeStudio.php debe existir");

  if (!class_exists('DeployPackage', false)) {
    require_once ROOT_PATH . '/Base/ScriptComposer/DeployPackage.php';
  }
  $runner->assert(\DeployPackage::isExcludedStudioPath('Base/Studio/StudioKernel.php'), "DeployPackage debe excluir Base/Studio/*");
  $runner->assert(\DeployPackage::isExcludedStudioPath('vendor/eber/framework/Base/Studio/Views/themeStudio.php'), "DeployPackage debe excluir vendor/.../Base/Studio/*");
  $runner->assert(\DeployPackage::isExcludedStudioPath('Base/ScriptComposer/OpenStudio.php'), "DeployPackage debe excluir Base/ScriptComposer/*");

  // 2. Fase 2: JsRegistryService en directorio temporal
  $tmpProj = sys_get_temp_dir() . '/frame_studio_test_' . uniqid();
  @mkdir($tmpProj . '/App/Views/Home', 0755, true);
  @mkdir($tmpProj . '/App/Config', 0755, true);
  @mkdir($tmpProj . '/App/Public/Js', 0755, true);
  @mkdir($tmpProj . '/App/Rsc/Library/Gsap', 0755, true);
  @mkdir($tmpProj . '/App/Rsc/Library/Charts', 0755, true);
  @file_put_contents($tmpProj . '/App/Rsc/Library/Gsap/gsap.min.js', '/* gsap */');
  @file_put_contents($tmpProj . '/App/Rsc/Library/Charts/charts.js', '/* charts */');
  @file_put_contents($tmpProj . '/App/Views/Home/home.php', '<button class="modal-btn">Abrir</button><div class="gsap"></div>');
  @file_put_contents($tmpProj . '/App/Public/Js/customWidget.js', "/**\n * @description Widget personalizado de prueba\n */\nexport function customWidget() { document.querySelector('.custom-widget'); }\n");

  $catalog = \Base\Studio\Services\JsRegistryService::getCatalog($tmpProj);
  $runner->assert(!empty($catalog['modules']), "JsRegistryService::getCatalog debe listar módulos");
  $usage = \Base\Studio\Services\JsRegistryService::detectUsage($tmpProj);
  $runner->assert(!empty($usage['components']['modal']['used']), "Auto-detección debe detectar uso de modal en App/Views");
  $runner->assert(!empty($usage['libraries']['Gsap']['used']), "Auto-detección debe detectar uso de Gsap");

  $saveJs = \Base\Studio\Services\JsRegistryService::saveConfig([
    'priority' => ['aaSvgStore.js', 'querie.js'],
    'exclude' => [],
    'defer' => ['modal' => [], 'customWidget' => []],
    'async' => [],
    'libraries' => ['Gsap'],
  ], $tmpProj);
  $runner->assert(!empty($saveJs['success']), "JsRegistryService::saveConfig debe guardar jsConfig.json y loadLibraryJsConfiguration.php");
  $savedLibs = require $tmpProj . '/App/Config/loadLibraryJsConfiguration.php';
  $runner->assert($savedLibs === ['Gsap'], "loadLibraryJsConfiguration.php debe conservar únicamente las librerías seleccionadas");

  // 2b. Parser JSDoc estructurado y modal de documentación en stage_js_modules.php
  $realCatalog = \Base\Studio\Services\JsRegistryService::getCatalog(ROOT_PATH);
  $modulesByFile = [];
  foreach ($realCatalog['modules'] as $modItem) {
    $modulesByFile[$modItem['file']] = $modItem;
    $shortDesc = (string)($modItem['shortDescription'] ?? '');
    $runner->assert($shortDesc !== '', "El módulo {$modItem['file']} debe tener shortDescription no vacía");
    $runner->assert(
      !preg_match('/@(?:example|css|param|attribute|returns)\b/i', $shortDesc),
      "shortDescription de {$modItem['file']} no debe contener etiquetas JSDoc crudas"
    );
    $runner->assert(
      !empty($modItem['docs']['examples']) && is_array($modItem['docs']['examples']),
      "El módulo {$modItem['file']} debe incluir al menos un ejemplo estructurado en docs.examples"
    );
  }
  $runner->assert(($modulesByFile['scrollObserver.js']['module'] ?? '') === 'scrollObserver', "scrollObserver.js debe resolver module === 'scrollObserver'");
  $runner->assert(($modulesByFile['textAnimator.js']['module'] ?? '') === 'textAnimator', "textAnimator.js debe resolver module === 'textAnimator'");
  $runner->assert(($modulesByFile['animations.js']['module'] ?? '') === 'animations', "animations.js debe resolver module === 'animations'");
  $runner->assert(($modulesByFile['formComponents.js']['module'] ?? '') === 'formComponents', "formComponents.js debe resolver module === 'formComponents'");

  foreach (['cutPhrase.js', 'cropImage.js', 'modal.js', 'floatingScroll.js'] as $richFile) {
    $richMod = $modulesByFile[$richFile] ?? null;
    $runner->assert($richMod !== null, "Debe existir {$richFile} en el catálogo JS");
    $richExamples = $richMod['docs']['examples'] ?? [];
    $runner->assert(!empty($richExamples), "{$richFile} debe exponer ejemplos estructurados");
    $runner->assert(str_contains((string)($richExamples[0]['code'] ?? ''), "\n"), "{$richFile} debe preservar saltos de línea en docs.examples[0].code");
    $runner->assert(json_decode((string)($richMod['docs']['jsConfigSnippet'] ?? ''), true) !== null, "{$richFile} debe incluir jsConfigSnippet JSON válido");
  }
  $runner->assert(!empty($modulesByFile['modal.js']['docs']['cssClasses']), "modal.js debe exponer cssClasses estructuradas");
  $runner->assert(!empty($modulesByFile['cutPhrase.js']['docs']['attributes']), "cutPhrase.js debe exponer attributes estructurados");
  $runner->assert(!empty($modulesByFile['floatingScroll.js']['docs']['params']), "floatingScroll.js debe exponer params estructurados");

  $bmtMod = $modulesByFile['backgroundMotionText.js'] ?? null;
  $runner->assert($bmtMod !== null, "Debe existir backgroundMotionText.js en el catálogo JS");
  $runner->assert(($bmtMod['module'] ?? '') === 'backgroundMotionText', "backgroundMotionText.js debe resolver module === 'backgroundMotionText'");
  $bmtParamNames = array_column($bmtMod['docs']['params'] ?? [], 'name');
  $runner->assert(in_array('options.stagger', $bmtParamNames, true), "backgroundMotionText.js debe documentar options.stagger en docs.params");
  $runner->assert(in_array('options.direction', $bmtParamNames, true), "backgroundMotionText.js debe documentar options.direction en docs.params");
  $bmtAttrsByName = [];
  foreach ($bmtMod['docs']['attributes'] ?? [] as $bmtAttr) {
    $bmtAttrsByName[(string)($bmtAttr['name'] ?? '')] = (string)($bmtAttr['description'] ?? '');
  }
  $runner->assert(
    isset($bmtAttrsByName['data-bmt-stagger']) && !str_contains($bmtAttrsByName['data-bmt-stagger'], 'Atributo HTML utilizado en los ejemplos'),
    "backgroundMotionText.js debe documentar data-bmt-stagger con descripción específica en docs.attributes"
  );
  $runner->assert(
    isset($bmtAttrsByName['data-bmt-direction']) && !str_contains($bmtAttrsByName['data-bmt-direction'], 'Atributo HTML utilizado en los ejemplos'),
    "backgroundMotionText.js debe documentar data-bmt-direction con descripción específica en docs.attributes"
  );
  $bmtCssVarNames = array_column($bmtMod['docs']['cssVars'] ?? [], 'name');
  $runner->assert(in_array('--bmt-stagger', $bmtCssVarNames, true), "backgroundMotionText.js debe documentar --bmt-stagger en docs.cssVars");
  $runner->assert(in_array('--bmt-direction', $bmtCssVarNames, true), "backgroundMotionText.js debe documentar --bmt-direction en docs.cssVars");
  $bmtSnippet = json_decode((string)($bmtMod['docs']['jsConfigSnippet'] ?? ''), true);
  $runner->assert(($bmtSnippet['functions']['defer']['backgroundMotionText'][0] ?? null) === '•', "backgroundMotionText.js debe incluir '•' como primer argumento en jsConfigSnippet");

  $stageJsView = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/partials/stage_js_modules.php');
  $runner->assert(
    str_contains($stageJsView, 'id="modalJsModuleDocs"')
      && str_contains($stageJsView, 'highlightCodeStudio')
      && str_contains($stageJsView, 'copyJsModuleCode')
      && str_contains($stageJsView, 'formatStudioRichText')
      && str_contains($stageJsView, 'jsmAnchorNav')
      && str_contains($stageJsView, 'filterJsModalProperties'),
    "stage_js_modules.php debe incluir #modalJsModuleDocs, resaltado de sintaxis, copia de código, rich text, anclas y filtro de propiedades"
  );

  // 3. Fase 3: ConfigSchema y EnvConfigService
  $valRes = \Base\Studio\Services\ConfigSchema::validate([
    'ROOT_PATH' => '/hacked',
    'ROUTE_VIEW' => '/hacked',
    'DOMAIN' => 'https://evil.test/',
    'APP_ENV' => 'development',
    'APP_NAME' => "Sitio Seguro\r\nEVIL=1",
    'DB_PASSWORD' => 'super-secret-pass',
    'CSRF_PROTECTION' => 'true',
  ], 'production');
  $runner->assert(!isset($valRes['values']['ROOT_PATH']) && !isset($valRes['values']['ROUTE_VIEW']) && !isset($valRes['values']['DOMAIN']), "ConfigSchema debe bloquear constantes estructurales y dinámicas");
  $runner->assert(($valRes['values']['APP_ENV'] ?? '') === 'production', "ConfigSchema debe forzar APP_ENV=production en perfil producción");
  $runner->assert(!str_contains((string)$valRes['values']['APP_NAME'], "\n"), "ConfigSchema debe sanear saltos de línea");

  @file_put_contents($tmpProj . '/.env', "# Comentario original\nAPP_NAME=\"Viejo\"\nCUSTOM_VAR=\"mantener\"\n");
  $saveLocal = \Base\Studio\Services\EnvConfigService::saveProfile('local', ['APP_NAME' => 'Nuevo Local'], $tmpProj);
  $runner->assert(!empty($saveLocal['success']), "EnvConfigService debe guardar perfil local");
  $envAfter = (string)file_get_contents($tmpProj . '/.env');
  $runner->assert(str_contains($envAfter, '# Comentario original') && str_contains($envAfter, 'CUSTOM_VAR="mantener"') && str_contains($envAfter, 'APP_NAME="Nuevo Local"'), "writeEnvFile debe preservar comentarios y variables personalizadas");

  $saveProd = \Base\Studio\Services\EnvConfigService::saveProfile('production', [
    'APP_NAME' => 'Sitio Prod',
    'FORCE_DOMAIN' => 'ejemplo.com',
    'DB_HOST' => '127.0.0.1',
    'DB_DATABASE' => 'prod_db',
    'DB_USERNAME' => 'prod_user',
    'DB_PASSWORD' => 'MiClaveUltraSecreta123!',
    'SMTP_PASS' => 'SmtpPassSegura!',
    'DEPLOY_ENABLED' => true,
  ], $tmpProj);
  $runner->assert(!empty($saveProd['success']) && is_file($tmpProj . '/App/Config/.studio.production.local.json'), "Perfil de producción debe guardarse en borrador local gitignored");

  // 4. Fase 4: ConfigVault AEAD (cifrado, detección de manipulación fail-closed, arranque sin .env ni jsConfig.json)
  $mKey = \Base\Module\Security\ConfigVault::generateMasterKey();
  $envEnc = \Base\Module\Security\ConfigVault::encrypt(['DB_PASSWORD' => 'secret99'], $mKey);
  $dec = \Base\Module\Security\ConfigVault::decrypt($envEnc, $mKey);
  $runner->assert(($dec['DB_PASSWORD'] ?? '') === 'secret99', "ConfigVault::decrypt debe recuperar el secreto original");

  $tampered = $envEnc;
  $ct = base64_decode((string)$tampered['ciphertext'], true);
  $ct[0] = chr(ord($ct[0]) ^ 0xFF);
  $tampered['ciphertext'] = base64_encode($ct);
  $tamperFailed = false;
  try {
    \Base\Module\Security\ConfigVault::decrypt($tampered, $mKey);
  } catch (\RuntimeException $e) {
    $tamperFailed = true;
  }
  $runner->assert($tamperFailed, "ConfigVault::decrypt debe fallar cerrado (fail-closed) ante manipulación de 1 byte");

  // Compilar proyecto temporal (sin .env usado en runtime)
  $compileRes = \Base\Studio\Services\ConfigCompilerService::compile($tmpProj);
  $runner->assert(!empty($compileRes['success']), "ConfigCompilerService::compile debe generar compilado + vault");
  $runner->assert(is_file($tmpProj . '/App/Config/compiled.config.php') && is_file($tmpProj . '/App/Config/secrets.vault.php') && is_file($tmpProj . '/App/Safety/vault.key.php'), "Artefactos compilados y clave autocontenida deben generarse en App/Config y App/Safety");
  $runner->assert(is_file($tmpProj . '/App/Config/.gitignore') && is_file($tmpProj . '/App/Safety/.gitignore'), "Deben generarse archivos .gitignore dedicados en App/Config y App/Safety");

  // Verificar que los archivos .gitignore ignoren artefactos sensibles
  $cfgGi = (string)file_get_contents($tmpProj . '/App/Config/.gitignore');
  $safGi = (string)file_get_contents($tmpProj . '/App/Safety/.gitignore');
  $runner->assert(str_contains($cfgGi, 'secrets.vault.php') && str_contains($cfgGi, '.studio.*.json'), "App/Config/.gitignore debe ignorar secrets.vault.php y borradores locales");
  $runner->assert(str_contains($safGi, 'vault.key.php'), "App/Safety/.gitignore debe ignorar vault.key.php");

  // Probar arranque en subproceso PHP limpio SIN .env y SIN jsConfig.json
  @unlink($tmpProj . '/.env');
  @unlink($tmpProj . '/jsConfig.json');
  $rootLit = var_export(ROOT_PATH, true);
  $tmpLit = var_export($tmpProj, true);
  $bootCode = <<<PHP
<?php
\$_SERVER['HTTP_HOST'] = 'mi-prod.example';
\$_SERVER['HTTPS'] = 'on';
require_once {$rootLit} . '/vendor/autoload.php';
\Base\Module\Security\ConfigVault::boot({$tmpLit});
require_once {$rootLit} . '/config.php';
\$lvs = new \Core\ConfigLoader\LoadViewStyle();
ob_start();
\$lvs->inlineJsConfig('jsConfig.json');
\$htmlJs = ob_get_clean();
echo json_encode([
  'booted' => \Base\Module\Security\ConfigVault::isBooted(),
  'env' => ENVIRONMENT,
  'dbPass' => DB_PASSWORD,
  'siteName' => NAME_SITE,
  'domain' => DOMAIN,
  'htmlJs' => \$htmlJs,
]);
PHP;
  $bootScript = $tmpProj . '/test_boot.php';
  @file_put_contents($bootScript, $bootCode);
  $bootOut = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($bootScript));
  $bootJson = json_decode((string)$bootOut, true);
  $runner->assert(!empty($bootJson['booted']) && ($bootJson['env'] ?? '') === 'production', "Runtime sin .env debe arrancar vía ConfigVault en modo production");
  $runner->assert(($bootJson['dbPass'] ?? '') === 'MiClaveUltraSecreta123!', "DB_PASSWORD descifrado del Vault debe hidratar config.php");
  $runner->assert(($bootJson['siteName'] ?? '') === 'Sitio Prod' && str_contains((string)($bootJson['domain'] ?? ''), 'ejemplo.com'), "Constantes compiladas y URL dinámica deben funcionar en producción");
  $runner->assert(str_contains((string)($bootJson['htmlJs'] ?? ''), 'window.jsConfig') && !str_contains((string)($bootJson['htmlJs'] ?? ''), 'MiClaveUltraSecreta123!'), "LoadViewStyle::inlineJsConfig debe usar el compilado en memoria sin filtrar secretos");

  // 5. Plantilla deploy.php debe incluir lectura del Vault y exclusión de Base/Studio/
  $tpl = \DeployPackage::getDeployReceiverTemplate('abcdef0123456789abcdef0123456789');
  $runner->assert(str_contains($tpl, 'secrets.vault.php') && str_contains($tpl, 'Base/Studio/'), "deploy.php debe soportar lectura de secrets.vault.php y excluir Base/Studio/");

  // 7. Media paths unificados (DIR_UPLOAD_MEDIA -> DIR_SHOW_MEDIA) + DIR_SHOW_MEDIA_CUSTOM + ancho/floatingScroll Studio
  $mediaScript = <<<PHP
<?php
\$_ENV = ['APP_ENV' => 'testing', 'DIR_UPLOAD_MEDIA' => '/Media/Galeria'];
\$_SERVER['APP_ENV'] = 'testing';
\$_SERVER['HTTP_HOST'] = 'localhost';
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
echo json_encode([
  'upload' => DIR_UPLOAD_MEDIA,
  'show' => DIR_SHOW_MEDIA,
  'custom' => DIR_SHOW_MEDIA_CUSTOM,
]);
PHP;
  $mediaFile = $tmpProj . '/test_media.php';
  @file_put_contents($mediaFile, $mediaScript);
  $mediaJson = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($mediaFile)), true);
  $runner->assert(
    str_ends_with((string)($mediaJson['upload'] ?? ''), '/Media/Galeria/') && str_ends_with((string)($mediaJson['show'] ?? ''), '/Media/Galeria/'),
    "DIR_UPLOAD_MEDIA y DIR_SHOW_MEDIA deben apuntar a la misma carpeta desde una sola configuración"
  );
  $runner->assert(
    str_ends_with((string)($mediaJson['custom'] ?? ''), '/App/Public/Img/'),
    "DIR_SHOW_MEDIA_CUSTOM debe apuntar por defecto a /App/Public/Img/"
  );

  $fieldsMap = \Base\Studio\Services\ConfigSchema::getFieldsMap();
  $runner->assert(
    isset($fieldsMap['DIR_SHOW_MEDIA_CUSTOM']) && !isset($fieldsMap['DIR_SHOW_MEDIA']) && in_array('DIR_SHOW_MEDIA', \Base\Studio\Services\ConfigSchema::PROTECTED_KEYS, true),
    "ConfigSchema debe incluir DIR_SHOW_MEDIA_CUSTOM y derivar/proteger DIR_SHOW_MEDIA"
  );

  $studioMainSrc = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/themeStudio.php');
  $stageCfgSrc = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/partials/stage_config.php');
  $runner->assert(
    str_contains($studioMainSrc, 'initStudioFloatingScrolls') && str_contains($studioMainSrc, 'FloatingScroll.attach') && str_contains($stageCfgSrc, 'width:100%; align-self:stretch;'),
    "Studio debe usar FloatingScroll.attach y stage_config ocupar 100% de ancho"
  );

  // 6. InitAppStructure debe generar .gitignore raíz con reglas sensibles y copiar .gitignore de Config y Safety
  if (!class_exists('InitAppStructure', false)) {
    require_once ROOT_PATH . '/Base/ScriptComposer/InitAppStructure.php';
  }
  $tmpInit = sys_get_temp_dir() . '/frame_init_gi_' . uniqid();
  @mkdir($tmpInit, 0755, true);
  @file_put_contents($tmpInit . '/composer.json', json_encode(['name' => 'eber/demo-test']));
  $initApp = new \InitAppStructure($tmpInit);
  ob_start();
  $initApp->create();
  ob_end_clean();
  $rootGi = (string)@file_get_contents($tmpInit . '/.gitignore');
  $runner->assert(
    str_contains($rootGi, '*.vault.php') && str_contains($rootGi, '*.key.php') && str_contains($rootGi, 'App/Config/secrets.vault.php') && str_contains($rootGi, 'App/Safety/vault.key.php'),
    "InitAppStructure debe incluir reglas sensibles en .gitignore raíz"
  );
  $runner->assert(
    is_file($tmpInit . '/App/Config/.gitignore') && is_file($tmpInit . '/App/Safety/.gitignore'),
    "InitAppStructure debe copiar App/Config/.gitignore y App/Safety/.gitignore"
  );

  // Limpiar directorios temporales
  $rmRec = static function (string $d) use (&$rmRec): void {
    if (!is_dir($d)) return;
    foreach (scandir($d) ?: [] as $i) {
      if ($i === '.' || $i === '..') continue;
      $p = $d . '/' . $i;
      is_dir($p) ? $rmRec($p) : @unlink($p);
    }
    @rmdir($d);
  };
  $rmRec($tmpProj);
  $rmRec($tmpInit);
});

// =========================================================================
// SUITE: DeployPackage — Confirmación obligatoria de deploy
// =========================================================================
$runner->runTest('DeployPackage — Confirmación obligatoria de deploy', function () use ($runner) {
  if (!class_exists('DeployPackage', false)) {
    require_once ROOT_PATH . '/Base/ScriptComposer/DeployPackage.php';
  }

  foreach (['yes', 'y', 'Yes', 'YES', " yes \r\n", "y\n", " Yes ", "YES\r\n"] as $accepted) {
    $runner->assert(
      \DeployPackage::isDeployConfirmed($accepted) === true,
      "isDeployConfirmed debe aceptar '" . trim($accepted) . "'"
    );
  }

  foreach (['', '   ', 'no', 'n', 'Y', 'yEs', 'YeS', 'si', 's', 'yes!', 'true', '1'] as $rejected) {
    $runner->assert(
      \DeployPackage::isDeployConfirmed($rejected) === false,
      "isDeployConfirmed debe rechazar '" . $rejected . "'"
    );
  }

  $tmpDeployDir = sys_get_temp_dir() . '/frame_deploy_confirm_' . uniqid();
  @mkdir($tmpDeployDir, 0755, true);
  @file_put_contents(
    $tmpDeployDir . '/.env',
    "DEPLOY_URL=\"https://ejemplo.invalid/deploy.php\"\nDEPLOY_TOKEN=\"1234567890abcdef1234567890abcdef\"\n"
  );

  $deployScript = ROOT_PATH . '/Base/ScriptComposer/DeployPackage.php';
  foreach (['' => 'EOF vacío', "no\n" => 'no', "Y\n" => 'Y mayúscula'] as $stdinInput => $label) {
    $descriptors = [
      0 => ['pipe', 'r'],
      1 => ['pipe', 'w'],
      2 => ['pipe', 'w'],
    ];
    $process = proc_open([PHP_BINARY, $deployScript, 'deploy'], $descriptors, $pipes, $tmpDeployDir);
    $runner->assert(is_resource($process), "Debe poder iniciarse DeployPackage.php ({$label})");

    if (is_resource($process)) {
      fwrite($pipes[0], $stdinInput);
      fclose($pipes[0]);
      $stdout = stream_get_contents($pipes[1]);
      $stderr = stream_get_contents($pipes[2]);
      fclose($pipes[1]);
      fclose($pipes[2]);
      $exitCode = proc_close($process);

      $runner->assert($exitCode === 0, "Deploy cancelado ({$label}) debe retornar código 0 (obtenido: {$exitCode}; stderr: {$stderr})");
      $runner->assert(
        str_contains((string)$stdout, 'Despliegue cancelado'),
        "Salida debe indicar 'Despliegue cancelado' para {$label}"
      );
      $runner->assert(
        !str_contains((string)$stdout, 'Compilando assets JIT') && !str_contains((string)$stdout, 'Transfiriendo y actualizando servidor'),
        "No debe compilar ni transferir archivos cuando se rechaza con {$label}"
      );
    }
  }

  $rmDeployTmp = static function (string $d) use (&$rmDeployTmp): void {
    if (!is_dir($d)) return;
    foreach (scandir($d) ?: [] as $i) {
      if ($i === '.' || $i === '..') continue;
      $p = $d . '/' . $i;
      is_dir($p) ? $rmDeployTmp($p) : @unlink($p);
    }
    @rmdir($d);
  };
  $rmDeployTmp($tmpDeployDir);
});

// =========================================================================
// SUITE: DeployPackage — Sincronización de jsConfig.json y compiled.config.php en deploy
// =========================================================================
$runner->runTest('DeployPackage — Sincronización de jsConfig.json y compiled.config.php en deploy', function () use ($runner) {
  if (!class_exists('DeployPackage', false)) {
    require_once ROOT_PATH . '/Base/ScriptComposer/DeployPackage.php';
  }

  $rmRec = static function (string $d) use (&$rmRec): void {
    if (!is_dir($d)) return;
    foreach (scandir($d) ?: [] as $i) {
      if ($i === '.' || $i === '..') continue;
      $p = $d . '/' . $i;
      is_dir($p) ? $rmRec($p) : @unlink($p);
    }
    @rmdir($d);
  };

  $rootLit = var_export(ROOT_PATH, true);

  // 1. Modo clásico (sin compiled.config.php)
  $tmpClassic = sys_get_temp_dir() . '/frame_deploy_classic_' . uniqid();
  @mkdir($tmpClassic . '/App/Config', 0755, true);
  @mkdir($tmpClassic . '/App/Safety', 0755, true);
  @mkdir($tmpClassic . '/App/Public/Min/Js', 0755, true);
  @mkdir($tmpClassic . '/App/Public/Css', 0755, true);
  @mkdir($tmpClassic . '/App/Rsc/Fonts/agravepro', 0755, true);
  @mkdir($tmpClassic . '/App/DatabaseComponent', 0755, true);
  @mkdir($tmpClassic . '/Bootstrap', 0755, true);
  @mkdir($tmpClassic . '/Base/Studio', 0755, true);
  @file_put_contents($tmpClassic . '/index.php', "<?php\n");
  @file_put_contents($tmpClassic . '/.htaccess', "RewriteEngine On\n");
  @file_put_contents($tmpClassic . '/providers.json', "[]\n");
  @file_put_contents($tmpClassic . '/.env', "APP_ENV=production\n");
  @file_put_contents($tmpClassic . '/App/Safety/vault.key.php', "<?php return ['key' => '00'];\n");
  @file_put_contents($tmpClassic . '/Base/Studio/StudioKernel.php', "<?php\n");
  @file_put_contents($tmpClassic . '/App/Public/Min/Js/js.min.js', "/* min */");
  @file_put_contents($tmpClassic . '/App/Public/Css/font-project.css', "@font-face { font-family: 'AgravePro'; src: url('/App/Rsc/Fonts/agravepro/AgravePro-Regular.woff2') format('woff2'); }\n");
  @file_put_contents($tmpClassic . '/App/Public/Css/theme.css', "body { color: #000; }\n");
  @file_put_contents($tmpClassic . '/App/Public/Css/_configTheme.css', ":root { --back-color: #fff; }\n");
  @file_put_contents($tmpClassic . '/App/Public/Css/jit-compiled.css', ".p10 { padding: 10px; }\n");
  @file_put_contents($tmpClassic . '/App/Rsc/Fonts/agravepro/AgravePro-Regular.woff2', "woff2-dummy");
  @file_put_contents($tmpClassic . '/App/DatabaseComponent/GeoLite2-City.mmdb', "mmdb-dummy");
  @file_put_contents($tmpClassic . '/App/Config/loadLibraryJsConfiguration.php', "<?php\nreturn ['Gsap'];\n");
  $classicJsCfg = [
    'priority' => ['aaSvgStore.js', 'querie.js'],
    'exclude' => [],
    'functions' => [
      'defer' => ['modal' => [], 'accordion' => []],
      'async' => new \stdClass(),
    ],
  ];
  @file_put_contents($tmpClassic . '/jsConfig.json', json_encode($classicJsCfg, JSON_PRETTY_PRINT));

  $deployerClassic = new \DeployPackage($tmpClassic);
  $includeCompiledClassic = $deployerClassic->syncCompiledJsForDeploy(false);
  $runner->assert($includeCompiledClassic === false, "Modo clásico sin compiled.config.php debe retornar false en syncCompiledJsForDeploy");
  $runner->assert(!is_file($tmpClassic . '/App/Config/compiled.config.php'), "Modo clásico no debe crear compiled.config.php");

  $classicZipPath = $tmpClassic . '/classic_update.zip';
  $deployerClassic->createUpdateZip($classicZipPath, false, false, false, $includeCompiledClassic);
  $zipC = new \ZipArchive();
  $runner->assert($zipC->open($classicZipPath) === true, "Debe abrirse ZIP de actualización clásico");
  $runner->assert($zipC->locateName('jsConfig.json') !== false, "Modo clásico debe incluir jsConfig.json en el ZIP");
  $runner->assert($zipC->locateName('App/Config/loadLibraryJsConfiguration.php') !== false, "Modo clásico debe incluir loadLibraryJsConfiguration.php");
  $runner->assert($zipC->locateName('App/Public/Css/font-project.css') !== false, "Despliegue debe incluir App/Public/Css/font-project.css para selectores en producción");
  $runner->assert($zipC->locateName('App/Rsc/Fonts/agravepro/AgravePro-Regular.woff2') !== false, "Despliegue debe incluir las fuentes físicas en App/Rsc/Fonts/");
  $runner->assert($zipC->locateName('App/Public/Css/theme.css') === false, "Despliegue debe seguir excluyendo App/Public/Css/theme.css");
  $runner->assert($zipC->locateName('App/Public/Css/_configTheme.css') === false, "Despliegue debe seguir excluyendo App/Public/Css/_configTheme.css");
  $runner->assert($zipC->locateName('App/Public/Css/jit-compiled.css') === false, "Despliegue debe seguir excluyendo App/Public/Css/jit-compiled.css");
  $runner->assert($zipC->locateName('.env') === false, "Modo clásico no debe incluir .env");
  $runner->assert($zipC->locateName('App/Safety/vault.key.php') === false, "Modo clásico no debe incluir App/Safety/vault.key.php");
  $runner->assert($zipC->locateName('App/DatabaseComponent/GeoLite2-City.mmdb') === false, "Despliegue rápido debe excluir App/DatabaseComponent/GeoLite2-City.mmdb");
  $runner->assert($zipC->locateName('Base/Studio/StudioKernel.php') === false, "Modo clásico no debe incluir Base/Studio/");
  $zipC->close();
  $rmRec($tmpClassic);

  // 2. Modo Vault (con compiled.config.php + secrets.vault.php + vault.key.php)
  $tmpVault = sys_get_temp_dir() . '/frame_deploy_vault_' . uniqid();
  @mkdir($tmpVault . '/App/Config', 0755, true);
  @mkdir($tmpVault . '/App/Safety', 0755, true);
  @mkdir($tmpVault . '/App/Public/Min/Js', 0755, true);
  @mkdir($tmpVault . '/Bootstrap', 0755, true);
  @file_put_contents($tmpVault . '/index.php', "<?php\n");
  @file_put_contents($tmpVault . '/.htaccess', "RewriteEngine On\n");
  @file_put_contents($tmpVault . '/providers.json', "[]\n");
  @file_put_contents($tmpVault . '/App/Public/Min/Js/js.min.js', "/* min */");
  @file_put_contents($tmpVault . '/App/Config/loadLibraryJsConfiguration.php', "<?php\nreturn ['Gsap'];\n");
  @file_put_contents($tmpVault . '/jsConfig.json', json_encode([
    'priority' => ['aaSvgStore.js', 'querie.js'],
    'exclude' => [],
    'functions' => [
      'defer' => ['modal' => []],
      'async' => new \stdClass(),
    ],
  ], JSON_PRETTY_PRINT));

  \Base\Studio\Services\EnvConfigService::saveProfile('production', [
    'APP_NAME' => 'Vault Deploy Site',
    'FORCE_DOMAIN' => 'vault-deploy.example',
    'DB_HOST' => '127.0.0.1',
    'DB_DATABASE' => 'vault_db',
    'DB_USERNAME' => 'vault_user',
    'DB_PASSWORD' => 'SecretoVault99!',
    'DEPLOY_ENABLED' => true,
  ], $tmpVault);

  $compileRes = \Base\Studio\Services\ConfigCompilerService::compile($tmpVault);
  $runner->assert(!empty($compileRes['success']), "Compilación inicial de Vault debe completarse con éxito");

  $vaultPath = $tmpVault . '/App/Config/secrets.vault.php';
  $keyPath = $tmpVault . '/App/Safety/vault.key.php';
  $vaultHashBefore = md5_file($vaultPath);
  $keyHashBefore = md5_file($keyPath);

  // Activar nuevo componente (toastTrigger), desactivar modal y cambiar librerías
  @file_put_contents($tmpVault . '/jsConfig.json', json_encode([
    'priority' => ['aaSvgStore.js', 'querie.js'],
    'exclude' => [],
    'functions' => [
      'defer' => ['toastTrigger' => ['bottom-right']],
      'async' => ['tooltip' => []],
    ],
  ], JSON_PRETTY_PRINT));
  @file_put_contents($tmpVault . '/App/Config/loadLibraryJsConfiguration.php', "<?php\nreturn ['Charts'];\n");

  $deployerVault = new \DeployPackage($tmpVault);
  $includeCompiledVault = $deployerVault->syncCompiledJsForDeploy(false);
  $runner->assert($includeCompiledVault === true, "syncCompiledJsForDeploy debe retornar true cuando existe compiled.config.php");

  // Reintento cuando ya coincide también debe retornar true
  $retryFlag = $deployerVault->syncCompiledJsForDeploy(false);
  $runner->assert($retryFlag === true, "syncCompiledJsForDeploy en reintento sin cambios adicionales debe seguir retornando true");

  $runner->assert(md5_file($vaultPath) === $vaultHashBefore, "secrets.vault.php no debe modificarse durante syncCompiledJsForDeploy");
  $runner->assert(md5_file($keyPath) === $keyHashBefore, "vault.key.php no debe modificarse durante syncCompiledJsForDeploy");

  $vaultZipPath = $tmpVault . '/vault_update.zip';
  $deployerVault->createUpdateZip($vaultZipPath, false, false, false, $includeCompiledVault);
  $zipV = new \ZipArchive();
  $runner->assert($zipV->open($vaultZipPath) === true, "Debe abrirse ZIP de actualización Vault");
  $runner->assert($zipV->locateName('App/Config/compiled.config.php') !== false, "Modo Vault debe incluir App/Config/compiled.config.php al actualizar JS");
  $runner->assert($zipV->locateName('jsConfig.json') !== false, "Modo Vault debe incluir jsConfig.json actualizado en el ZIP");
  $runner->assert($zipV->locateName('App/Config/secrets.vault.php') === false, "Modo Vault sin --config no debe incluir secrets.vault.php");
  $runner->assert($zipV->locateName('App/Safety/vault.key.php') === false, "Modo Vault sin --rotate-key no debe incluir vault.key.php");

  $compiledFromZip = $zipV->getFromName('App/Config/compiled.config.php');
  $zipV->close();
  $runner->assert(is_string($compiledFromZip) && $compiledFromZip !== '', "compiled.config.php extraído del ZIP no debe estar vacío");
  $tmpCheckPhp = $tmpVault . '/check_compiled.php';
  @file_put_contents($tmpCheckPhp, $compiledFromZip);
  if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', ROOT_PATH);
  }
  $parsedCompiled = require $tmpCheckPhp;
  $runner->assert(
    isset($parsedCompiled['jsConfig']['functions']['defer']['toastTrigger'])
      && !isset($parsedCompiled['jsConfig']['functions']['defer']['modal'])
      && isset($parsedCompiled['jsConfig']['functions']['async']['tooltip']),
    "compiled.config.php en ZIP debe reflejar los módulos JS activados/desactivados"
  );
  $runner->assert(
    ($parsedCompiled['libraries'] ?? []) === ['Charts'],
    "compiled.config.php en ZIP debe reflejar las librerías actualizadas"
  );
  $runner->assert(
    ($parsedCompiled['env']['APP_NAME'] ?? '') === 'Vault Deploy Site'
      && ($parsedCompiled['env']['FORCE_DOMAIN'] ?? '') === 'vault-deploy.example',
    "compiled.config.php debe preservar intactos env y constants al sincronizar JS"
  );

  // 3. Runtime LoadViewStyle en modo Vault
  $compiledFile = $tmpVault . '/App/Config/compiled.config.php';
  $diskJsFile = $tmpVault . '/jsConfig.json';

  // 3a. jsConfig.json más reciente en disco que compiled.config.php
  @file_put_contents($diskJsFile, json_encode([
    'priority' => ['aaSvgStore.js', 'querie.js'],
    'exclude' => [],
    'functions' => [
      'defer' => ['accordion' => ['single']],
      'async' => new \stdClass(),
    ],
  ], JSON_PRETTY_PRINT));
  $nowTs = time();
  @touch($compiledFile, $nowTs - 10);
  @touch($diskJsFile, $nowTs);

  $tmpLit = var_export($tmpVault, true);
  $runtimeScriptA = <<<PHP
<?php
\$_SERVER['HTTP_HOST'] = 'vault-deploy.example';
\$_SERVER['HTTPS'] = 'on';
require_once {$rootLit} . '/vendor/autoload.php';
\\Base\\Module\\Security\\ConfigVault::boot({$tmpLit});
require_once {$rootLit} . '/config.php';
\$lvs = new \\Core\\ConfigLoader\\LoadViewStyle();
ob_start();
\$lvs->inlineJsConfig('jsConfig.json');
echo ob_get_clean();
PHP;
  $runtimeFileA = $tmpVault . '/test_runtime_disk_newer.php';
  @file_put_contents($runtimeFileA, $runtimeScriptA);
  $outA = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runtimeFileA));
  $runner->assert(
    str_contains($outA, '"accordion"') && !str_contains($outA, 'SecretoVault99!'),
    "LoadViewStyle::inlineJsConfig debe priorizar jsConfig.json en disco cuando es más reciente que compiled.config.php sin filtrar secretos"
  );

  // 3b. Sin jsConfig.json en disco -> usa el compiled.config.php del Vault
  @unlink($diskJsFile);
  $outB = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runtimeFileA));
  $runner->assert(
    str_contains($outB, '"toastTrigger"') && !str_contains($outB, 'SecretoVault99!'),
    "LoadViewStyle::inlineJsConfig debe usar ConfigVault cuando no existe jsConfig.json en disco"
  );

  // 4. Plantilla deploy.php debe incluir opcache_invalidate y permitir jsConfig.json y compiled.config.php
  $tpl = \DeployPackage::getDeployReceiverTemplate('abcdef0123456789abcdef0123456789');
  $runner->assert(
    str_contains($tpl, 'opcache_invalidate'),
    "deploy.php debe invalidar OPcache de archivos PHP extraídos"
  );
  $runner->assert(
    preg_match('/if\s*\(\s*preg_match\(\s*\'([^\']+)\'/', $tpl, $regexMatch) === 1,
    "deploy.php debe contener la regex de archivos protegidos"
  );
  if (!empty($regexMatch[1])) {
    $blockPattern = $regexMatch[1];
    $runner->assert(preg_match($blockPattern, 'jsConfig.json') === 0, "deploy.php NO debe bloquear jsConfig.json");
    $runner->assert(preg_match($blockPattern, 'App/Config/compiled.config.php') === 0, "deploy.php NO debe bloquear App/Config/compiled.config.php");
    $runner->assert(preg_match($blockPattern, 'App/Public/Css/font-project.css') === 0, "deploy.php NO debe bloquear App/Public/Css/font-project.css");
    $runner->assert(preg_match($blockPattern, 'App/Rsc/Fonts/agravepro/AgravePro-Regular.woff2') === 0, "deploy.php NO debe bloquear fuentes en App/Rsc/Fonts/");
    $runner->assert(preg_match($blockPattern, '.env') === 1, "deploy.php debe seguir bloqueando .env");
    $runner->assert(preg_match($blockPattern, 'App/Safety/vault.key.php') === 1, "deploy.php debe seguir bloqueando App/Safety/");
    $runner->assert(preg_match($blockPattern, 'Database/app.sqlite') === 1, "deploy.php debe seguir bloqueando Database/");
    $runner->assert(preg_match($blockPattern, 'Uploads/foto.jpg') === 1, "deploy.php debe seguir bloqueando Uploads/");
    $runner->assert(preg_match($blockPattern, 'Base/Studio/StudioKernel.php') === 1, "deploy.php debe seguir bloqueando Base/Studio/");
    $runner->assert(preg_match($blockPattern, 'App/DatabaseComponent/GeoLite2-City.mmdb') === 1, "deploy.php debe proteger App/DatabaseComponent/GeoLite2-City.mmdb en ZIPs de deploy");
    $runner->assert(preg_match($blockPattern, 'deploy.php') === 1, "deploy.php debe seguir bloqueando deploy.php");
  }

  $rmRec($tmpVault);
});

// =========================================================================
// SUITE: FrameworkGuard — Cero /App en repo del framework + InstallFont comillas
// =========================================================================
$runner->runTest('FrameworkGuard — Bloqueo de /App en eber/framework, LoadViewStyle y comillas en InstallFont', function () use ($runner, $runSecSubprocess) {
  $guardedScripts = [
    'InstallFont.php',
    'ResetFont.php',
    'MinJsCss.php',
    'BuildTheme.php',
    'BuildConfig.php',
    'UpdateGeoIp.php',
    'DeployPackage.php',
    'ScanRoutes.php',
  ];

  foreach ($guardedScripts as $script) {
    $scriptPath = ROOT_PATH . '/Base/ScriptComposer/' . $script;
    $process = proc_open(
      [PHP_BINARY, $scriptPath],
      [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
      $pipes,
      ROOT_PATH
    );
    $runner->assert(is_resource($process), "Debe poder iniciarse {$script} en cwd del framework");
    if (is_resource($process)) {
      fclose($pipes[0]);
      $stdout = (string)stream_get_contents($pipes[1]);
      $stderr = (string)stream_get_contents($pipes[2]);
      fclose($pipes[1]);
      fclose($pipes[2]);
      $code = proc_close($process);
      $runner->assert($code === 0, "{$script} debe terminar con código 0 en eber/framework (stderr: {$stderr})");
      $runner->assert(str_contains($stdout, 'eber/framework'), "{$script} debe informar que detectó el repositorio eber/framework");
      $runner->assert(!is_dir(ROOT_PATH . '/App'), "{$script} no debe crear /App en eber/framework");
    }
  }

  // LoadViewStyle::library() en eber/framework debe usar Resources/Library sin crear /App
  $rootLit = var_export(ROOT_PATH, true);
  $resLvs = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'testing'];
\$_SERVER['APP_ENV'] = 'testing';
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
\$lvs = new \\Core\\ConfigLoader\\LoadViewStyle();
ob_start();
\$lvs->library('Charts');
echo ob_get_clean();
PHP);
  $runner->assert($resLvs['code'] === 0 && str_contains($resLvs['output'], '/Resources/Library/Charts/'), "LoadViewStyle::library() en eber/framework debe servir directo desde /Resources/Library/");
  $runner->assert(!is_dir(ROOT_PATH . '/App'), "LoadViewStyle::library() en eber/framework no debe crear /App");

  // InstallFont.php en sandbox temporal acepta rutas con comillas dobles, simples, sin comillas y con espacios
  $tmpFontDir = str_replace('\\', '/', sys_get_temp_dir() . '/frame_installfont_test_' . uniqid());
  try {
    @mkdir($tmpFontDir, 0755, true);
    $installScript = ROOT_PATH . '/Base/ScriptComposer/InstallFont.php';
    $fontCases = [
      '"C:\ruta\inexistente\AgravePro-Regular.ttf"' . "\n" => 'C:\ruta\inexistente\AgravePro-Regular.ttf',
      "'C:\\ruta\\inexistente\\AgravePro-Regular.ttf'\n" => 'C:\ruta\inexistente\AgravePro-Regular.ttf',
      'C:\ruta\inexistente\AgravePro-Regular.ttf' . "\n" => 'C:\ruta\inexistente\AgravePro-Regular.ttf',
      '  "C:\Users\O\'Connor\Desktop\mi fuente\AgravePro-Regular.ttf"  ' . "\n" => "C:\\Users\\O'Connor\\Desktop\\mi fuente\\AgravePro-Regular.ttf",
    ];
    foreach ($fontCases as $stdinLine => $expectedClean) {
      $proc = proc_open(
        [PHP_BINARY, $installScript],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $tmpFontDir,
        array_merge(getenv(), ['APP_TEST_ENV' => '1'])
      );
      $runner->assert(is_resource($proc), "Debe poder iniciarse InstallFont.php en sandbox temporal");
      if (is_resource($proc)) {
        fwrite($pipes[0], $stdinLine);
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        $runner->assert(
          str_contains($out, "'{$expectedClean}'"),
          "InstallFont.php debe limpiar comillas/espacios externos dejando '{$expectedClean}' (salida: {$out})"
        );
      }
    }
    $runner->assert(!is_dir(ROOT_PATH . '/App'), "Las pruebas de InstallFont.php no deben crear /App en eber/framework");
  } finally {
    frameTestRmDir($tmpFontDir);
  }

  // Verificación global previa al cleanup: ningún test debe haber creado /App ni /Uploads en el repo
  $runner->assert(!is_dir(ROOT_PATH . '/App'), "Ninguna prueba debe crear /App en el repositorio del framework");
  $runner->assert(!is_dir(ROOT_PATH . '/Uploads'), "Ninguna prueba debe crear /Uploads en el repositorio del framework");
});

// =========================================================================
// SUITE: RemoteCli y acciones remotas en deploy.php (100% en sys_get_temp_dir)
// =========================================================================
$runner->runTest('RemoteCli y acciones remotas en deploy.php', function () use ($runner) {
  if (!class_exists('DeployPackage', false)) {
    require_once ROOT_PATH . '/Base/ScriptComposer/DeployPackage.php';
  }
  if (!class_exists('RemoteCli', false)) {
    require_once ROOT_PATH . '/Base/ScriptComposer/RemoteCli.php';
  }

  // 1. RemoteCli::isActionConfirmed() estricto
  foreach (['yes', 'y', 'Yes', 'YES', " yes \r\n", "y\n"] as $okInput) {
    $runner->assert(\RemoteCli::isActionConfirmed($okInput) === true, "isActionConfirmed debe aceptar '" . trim($okInput) . "'");
  }
  foreach (['', '   ', 'no', 'n', 'Y', 'yEs', 'si', 's', 'true', '1'] as $badInput) {
    $runner->assert(\RemoteCli::isActionConfirmed($badInput) === false, "isActionConfirmed debe rechazar '" . $badInput . "'");
  }

  // 2. FrameworkGuard: RemoteCli.php debe abortar en eber/framework sin crear /App
  $remoteScript = ROOT_PATH . '/Base/ScriptComposer/RemoteCli.php';
  $procGuard = proc_open(
    [PHP_BINARY, $remoteScript, 'health'],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipesGuard,
    ROOT_PATH
  );
  $runner->assert(is_resource($procGuard), "Debe poder iniciarse RemoteCli.php en ROOT_PATH");
  if (is_resource($procGuard)) {
    fclose($pipesGuard[0]);
    $outGuard = (string)stream_get_contents($pipesGuard[1]);
    fclose($pipesGuard[1]);
    fclose($pipesGuard[2]);
    $codeGuard = proc_close($procGuard);
    $runner->assert($codeGuard === 0 && str_contains($outGuard, 'eber/framework'), "RemoteCli debe abortar limpiamente en eber/framework");
    $runner->assert(!is_dir(ROOT_PATH . '/App'), "RemoteCli en eber/framework no debe crear /App");
  }

  // 3. Plantilla deploy.php reemplaza ###DEPLOY_TOKEN### y conserva regex de archivos protegidos
  $testToken = '0123456789abcdef0123456789abcdef';
  $testSeed = 'fedcba9876543210fedcba9876543210fedcba9876543210fedcba9876543210';
  $tpl = \DeployPackage::getDeployReceiverTemplate($testToken);
  $runner->assert(!str_contains($tpl, '###DEPLOY_TOKEN###') && str_contains($tpl, $testToken), "getDeployReceiverTemplate debe inyectar DEPLOY_TOKEN real");
  $runner->assert(
    preg_match('/if\s*\(\s*preg_match\(\s*\'([^\']+)\'/', $tpl, $mTpl) === 1 && str_contains((string)($mTpl[1] ?? ''), 'Database/'),
    "La primera regex if (preg_match('...')) en deploy.php debe seguir siendo la protección de archivos ZIP"
  );

  // 4. InitAppStructure: /backups/ en .gitignore y aviso si deploy.php es antiguo
  $tmpInitRemote = str_replace('\\', '/', sys_get_temp_dir() . '/frame_init_remote_' . uniqid());
  $tmpRemote = str_replace('\\', '/', sys_get_temp_dir() . '/frame_remote_srv_' . uniqid());
  $serverProc = null;

  try {
    @mkdir($tmpInitRemote . '/App', 0755, true);
    @file_put_contents($tmpInitRemote . '/composer.json', json_encode(['name' => 'eber/demo-init']));
    @file_put_contents($tmpInitRemote . '/deploy.php', "<?php\n\$expectedToken = '{$testToken}';\n// DEPLOY_ENABLED OPSYS_UNIX\n");

    $initScript = ROOT_PATH . '/Base/ScriptComposer/InitAppStructure.php';
    $procInit = proc_open(
      [PHP_BINARY, $initScript],
      [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
      $pipesInit,
      $tmpInitRemote
    );
    if (is_resource($procInit)) {
      fclose($pipesInit[0]);
      $outInit = (string)stream_get_contents($pipesInit[1]);
      fclose($pipesInit[1]);
      fclose($pipesInit[2]);
      proc_close($procInit);
      $runner->assert(str_contains($outInit, 'remote:sync-receiver'), "InitAppStructure debe avisar cuando deploy.php no soporta acciones remotas");
    }
    $giContent = (string)@file_get_contents($tmpInitRemote . '/.gitignore');
    $runner->assert(str_contains($giContent, '/backups/'), "InitAppStructure debe incluir /backups/ en .gitignore");

    // 5. Preparar proyecto temporal + servidor HTTP efímero php -S
    @mkdir($tmpRemote . '/App/DatabaseComponent', 0755, true);
    @mkdir($tmpRemote . '/Database', 0755, true);
    @mkdir($tmpRemote . '/Cache/Views', 0755, true);
    @mkdir($tmpRemote . '/Logs/UserLog', 0755, true);
    @mkdir($tmpRemote . '/Logs/VisitLog', 0755, true);
    @mkdir($tmpRemote . '/Uploads', 0755, true);

    // Buscar puerto libre
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $runner->assert(is_resource($sock), "Debe poder reservar puerto loopback para servidor de pruebas");
    $sockName = (string)stream_socket_get_name($sock, false);
    fclose($sock);
    $port = (int)substr($sockName, (int)strrpos($sockName, ':') + 1);
    $url = "http://127.0.0.1:{$port}/deploy.php";

    @file_put_contents($tmpRemote . '/composer.json', json_encode(['name' => 'eber/remote-demo']));
    @file_put_contents($tmpRemote . '/deploy.php', $tpl);
    @file_put_contents(
      $tmpRemote . '/.env',
      "DEPLOY_URL=\"{$url}\"\nDEPLOY_TOKEN=\"{$testToken}\"\nSEED=\"{$testSeed}\"\nDEPLOY_ENABLED=\"true\"\nDB_DATABASE=\"Database/app.sqlite\"\n"
    );
    @file_put_contents($tmpRemote . '/Cache/Views/cached_home.html', '<div>cached</div>');
    @file_put_contents($tmpRemote . '/Logs/UserLog/.gitkeep', '');
    @file_put_contents($tmpRemote . '/Logs/VisitLog/.gitkeep', '');
    $logLines = [];
    for ($i = 1; $i <= 150; $i++) {
      $logLines[] = "2026-11-26 INFO evento #{$i}";
    }
    @file_put_contents($tmpRemote . '/Logs/UserLog/app.log', implode("\n", $logLines) . "\n");
    @file_put_contents($tmpRemote . '/Logs/VisitLog/visits.log', "2026-11-26 VISIT /home\n");
    @file_put_contents($tmpRemote . '/secret_outside.txt', "SECRET_OUTSIDE_LOGS\n");

    $dbPath = $tmpRemote . '/Database/app.sqlite';
    $pdo = new \PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('CREATE TABLE visits (id INTEGER PRIMARY KEY AUTOINCREMENT, path TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
    $pdo->exec("INSERT INTO visits (path) VALUES ('/'), ('/login'), ('/docs')");
    $pdo->exec("INSERT INTO users (name) VALUES ('Alice'), ('Bob')");
    $pdo = null;

    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $serverProc = proc_open(
      [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $tmpRemote],
      [0 => ['pipe', 'r'], 1 => ['file', $nullDev, 'w'], 2 => ['file', $nullDev, 'w']],
      $srvPipes,
      $tmpRemote
    );
    $runner->assert(is_resource($serverProc), "Debe iniciarse servidor HTTP efímero php -S");

    $ready = false;
    for ($w = 0; $w < 30; $w++) {
      $conn = @fsockopen('127.0.0.1', $port, $cErr, $cStr, 0.2);
      if (is_resource($conn)) {
        fclose($conn);
        $ready = true;
        break;
      }
      usleep(100000);
    }
    $runner->assert($ready, "Servidor HTTP efímero debe aceptar conexiones en 127.0.0.1:{$port}");

    $httpCall = static function (string $action, array $payload = [], ?array $overrideHeaders = null) use ($url, $testToken, $testSeed): array {
      $body = empty($payload) ? '{}' : (string)json_encode($payload);
      $sha = hash('sha256', $body);
      $headersAssoc = $overrideHeaders ?? \RemoteCli::buildSignatureHeaders($action, $sha, $testToken, $testSeed);
      $headers = ['Accept: application/json', 'Content-Type: application/json'];
      foreach ($headersAssoc as $k => $v) {
        $headers[] = $k . ': ' . $v;
      }
      $respHeaders = [];
      $ch = curl_init();
      curl_setopt($ch, CURLOPT_URL, $url);
      curl_setopt($ch, CURLOPT_POST, true);
      curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
      curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
      curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
      curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($chH, string $line) use (&$respHeaders): int {
        $parts = explode(':', $line, 2);
        if (count($parts) === 2) {
          $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
        }
        return strlen($line);
      });
      $raw = (string)curl_exec($ch);
      $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
      curl_close($ch);
      return ['code' => $code, 'raw' => $raw, 'json' => json_decode($raw, true), 'headers' => $respHeaders];
    };

    // 5a. Rechazos 403 ante firma inválida, SEED incorrecto y timestamp expirado (3 fallos < límite 5)
    $badSigHeaders = \RemoteCli::buildSignatureHeaders('health', hash('sha256', '{}'), $testToken, $testSeed);
    $badSigHeaders['X-Deploy-Signature'] = str_repeat('0', 64);
    $rBadSig = $httpCall('health', [], $badSigHeaders);
    $runner->assert($rBadSig['code'] === 403, "Firma HMAC inválida debe devolver HTTP 403 (obtenido: {$rBadSig['code']})");

    $badSeedHeaders = \RemoteCli::buildSignatureHeaders('health', hash('sha256', '{}'), $testToken, 'seed_incorrecta_0000000000000000');
    $rBadSeed = $httpCall('health', [], $badSeedHeaders);
    $runner->assert($rBadSeed['code'] === 403, "SEED incorrecto debe devolver HTTP 403 (obtenido: {$rBadSeed['code']})");

    $expiredHeaders = \RemoteCli::buildSignatureHeaders('health', hash('sha256', '{}'), $testToken, $testSeed, time() - 600);
    $rExpired = $httpCall('health', [], $expiredHeaders);
    $runner->assert($rExpired['code'] === 403, "Timestamp expirado debe devolver HTTP 403 (obtenido: {$rExpired['code']})");

    // 5b. health válido (también resetea contador rate-limit)
    $rHealth = $httpCall('health');
    $runner->assert(
      $rHealth['code'] === 200 && !empty($rHealth['json']['success']) && !empty($rHealth['json']['sqlite']['exists']) && ($rHealth['json']['geoip']['exists'] ?? true) === false,
      "Acción health debe responder 200 con estado de PHP, SQLite y GeoIP"
    );
    $runner->assert(
      isset($rHealth['json']['security']['php_branch']) && array_key_exists('is_patched', $rHealth['json']['security']) && array_key_exists('date_timezone_valid', $rHealth['json']['security']),
      "Acción health debe incluir diagnóstico de seguridad PHP (CVE-2026)"
    );

    // Acción no listada -> 400
    $rUnknown = $httpCall('shell_exec');
    $runner->assert($rUnknown['code'] === 400, "Acción fuera de lista blanca debe responder HTTP 400");

    // 5c. db_info
    $rInfo = $httpCall('db_info');
    $runner->assert($rInfo['code'] === 200 && !empty($rInfo['json']['success']), "db_info debe responder 200");
    $tableCounts = [];
    foreach ((array)($rInfo['json']['tables'] ?? []) as $tRow) {
      $tableCounts[$tRow['name']] = (int)$tRow['rows'];
    }
    $runner->assert(($tableCounts['visits'] ?? -1) === 3 && ($tableCounts['users'] ?? -1) === 2, "db_info debe reportar visits=3 y users=2");

    // 5d. db_pull (VACUUM INTO + SHA-256)
    $rPull = $httpCall('db_pull');
    $runner->assert($rPull['code'] === 200 && !empty($rPull['headers']['x-backup-sha256']), "db_pull debe responder 200 con X-Backup-Sha256");
    $pullGzSha = hash('sha256', $rPull['raw']);
    $runner->assert(hash_equals(strtolower((string)($rPull['headers']['x-backup-sha256'] ?? '')), $pullGzSha), "SHA-256 de db_pull debe coincidir");
    $pullTmpGz = $tmpRemote . '/pulled.sqlite.gz';
    $pullTmpDb = $tmpRemote . '/pulled.sqlite';
    @file_put_contents($pullTmpGz, $rPull['raw']);
    $gzRead = gzopen($pullTmpGz, 'rb');
    $dbOut = fopen($pullTmpDb, 'wb');
    while (!gzeof($gzRead)) {
      fwrite($dbOut, (string)gzread($gzRead, 65536));
    }
    gzclose($gzRead);
    fclose($dbOut);
    $pdoPull = new \PDO('sqlite:' . $pullTmpDb);
    $runner->assert((int)$pdoPull->query('SELECT COUNT(*) FROM visits')->fetchColumn() === 3, "Snapshot db_pull debe contener las 3 filas de visits");
    $pdoPull = null;

    // 5e. db_truncate: rechaza SQLi y sqlite_sequence, trunca visits y reinicia AUTOINCREMENT a 1 manteniendo users
    $rSqli = $httpCall('db_truncate', ['tables' => ['visits; DROP TABLE users;--']]);
    $runner->assert($rSqli['code'] === 400, "db_truncate debe rechazar intento de SQLi");
    $rSys = $httpCall('db_truncate', ['tables' => ['sqlite_sequence']]);
    $runner->assert($rSys['code'] === 400, "db_truncate debe rechazar tabla interna sqlite_sequence");

    $rTrunc = $httpCall('db_truncate', ['tables' => ['visits']]);
    $runner->assert(
      $rTrunc['code'] === 200 && ($rTrunc['json']['truncated']['visits']['deleted_rows'] ?? -1) === 3,
      "db_truncate debe truncar visits (3 filas)"
    );
    $pdoCheck = new \PDO('sqlite:' . $dbPath);
    $runner->assert((int)$pdoCheck->query('SELECT COUNT(*) FROM visits')->fetchColumn() === 0, "visits debe quedar vacía");
    $runner->assert((int)$pdoCheck->query('SELECT COUNT(*) FROM users')->fetchColumn() === 2, "users debe conservar intactas sus 2 filas");
    $pdoCheck->exec("INSERT INTO visits (path) VALUES ('/nuevo')");
    $nextId = (int)$pdoCheck->lastInsertId();
    $pdoCheck = null;
    $runner->assert($nextId === 1, "Tras db_truncate, el siguiente INSERT en visits debe obtener id = 1 (obtenido: {$nextId})");

    // 5f. geoip_chunk + geoip_commit
    $dummyMmdb = str_repeat("GEOIP_TEST_PAYLOAD_", 1200) . "\xab\xcd\xefMaxMind.com\x00";
    $dummyMmdbSha = hash('sha256', $dummyMmdb);
    $dummyGz = (string)gzencode($dummyMmdb, 6);
    $dummyGzSha = hash('sha256', $dummyGz);
    $splitPos = (int)floor(strlen($dummyGz) / 2);
    $chunks = [substr($dummyGz, 0, $splitPos), substr($dummyGz, $splitPos)];

    $uploadChunksHelper = static function (string $uId) use ($chunks, $tmpRemote, $url, $testToken, $testSeed, $runner): void {
      foreach ($chunks as $idx => $bin) {
        $pFile = $tmpRemote . "/geo_part_{$idx}.bin";
        @file_put_contents($pFile, $bin);
        $cSha = (string)hash_file('sha256', $pFile);
        $pSha = hash('sha256', $uId . '|' . $idx . '|' . count($chunks) . '|' . $cSha);
        $hdrs = \RemoteCli::buildSignatureHeaders('geoip_chunk', $pSha, $testToken, $testSeed);
        $hdrList = ['Accept: application/json'];
        foreach ($hdrs as $k => $v) {
          $hdrList[] = $k . ': ' . $v;
        }
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, [
          'upload_id'    => $uId,
          'chunk_index'  => (string)$idx,
          'chunk_total'  => (string)count($chunks),
          'chunk_sha256' => $cSha,
          'chunk'        => new \CURLFile($pFile, 'application/octet-stream', basename($pFile)),
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $hdrList);
        $raw = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        @unlink($pFile);
        $runner->assert($code === 200, "geoip_chunk #{$idx} debe responder HTTP 200 (obtenido: {$code}; {$raw})");
      }
    };

    $badUploadId = bin2hex(random_bytes(16));
    $uploadChunksHelper($badUploadId);
    $rBadCommit = $httpCall('geoip_commit', [
      'upload_id'   => $badUploadId,
      'chunk_total' => 2,
      'gz_sha256'   => str_repeat('a', 64),
      'mmdb_sha256' => $dummyMmdbSha,
    ]);
    $runner->assert($rBadCommit['code'] === 422, "geoip_commit con SHA-256 alterado debe rechazarse con HTTP 422");

    $okUploadId = bin2hex(random_bytes(16));
    $uploadChunksHelper($okUploadId);
    $rOkCommit = $httpCall('geoip_commit', [
      'upload_id'   => $okUploadId,
      'chunk_total' => 2,
      'gz_sha256'   => $dummyGzSha,
      'mmdb_sha256' => $dummyMmdbSha,
    ]);
    $finalMmdb = $tmpRemote . '/App/DatabaseComponent/GeoLite2-City.mmdb';
    $runner->assert(
      $rOkCommit['code'] === 200 && is_file($finalMmdb) && hash_equals($dummyMmdbSha, (string)hash_file('sha256', $finalMmdb)),
      "geoip_commit válido debe ensamblar, descomprimir y reemplazar GeoLite2-City.mmdb con hash íntegro"
    );

    // 5f-bis. geoip_chunk vía ZIP-empaquetado ($_FILES['package']) + JSON Base64
    $zipUploadId = bin2hex(random_bytes(16));
    foreach ($chunks as $idx => $bin) {
      $zPath = $tmpRemote . "/geo_pkg_{$idx}.zip";
      $z = new \ZipArchive();
      $runner->assert($z->open($zPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true, "Debe crear ZIP temporal de chunk GeoIP");
      $z->addFromString('meta.json', (string)json_encode([
        'upload_id'    => $zipUploadId,
        'chunk_index'  => $idx,
        'chunk_total'  => count($chunks),
        'chunk_sha256' => hash('sha256', $bin),
      ]));
      $z->addFromString('chunk.dat', $bin);
      $z->close();
      $zSha = (string)hash_file('sha256', $zPath);
      $hdrs = \RemoteCli::buildSignatureHeaders('geoip_chunk', $zSha, $testToken, $testSeed);
      $hdrList = ['Accept: application/json'];
      foreach ($hdrs as $k => $v) {
        $hdrList[] = $k . ': ' . $v;
      }
      $ch = curl_init();
      curl_setopt($ch, CURLOPT_URL, $url);
      curl_setopt($ch, CURLOPT_POST, true);
      curl_setopt($ch, CURLOPT_POSTFIELDS, [
        'token'   => $testToken,
        'package' => new \CURLFile($zPath, 'application/zip', basename($zPath)),
      ]);
      curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
      curl_setopt($ch, CURLOPT_HTTPHEADER, $hdrList);
      $raw = (string)curl_exec($ch);
      $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
      curl_close($ch);
      @unlink($zPath);
      $runner->assert($code === 200, "geoip_chunk ZIP #{$idx} debe responder HTTP 200 (obtenido: {$code}; {$raw})");
    }
    $rZipCommit = $httpCall('geoip_commit', [
      'upload_id'   => $zipUploadId,
      'chunk_total' => count($chunks),
      'gz_sha256'   => $dummyGzSha,
      'mmdb_sha256' => $dummyMmdbSha,
    ]);
    $runner->assert(
      $rZipCommit['code'] === 200 && hash_equals($dummyMmdbSha, (string)hash_file('sha256', $finalMmdb)),
      "geoip_commit tras subida ZIP-empaquetada debe dejar GeoLite2-City.mmdb íntegro"
    );

    $jsonUploadId = bin2hex(random_bytes(16));
    foreach ($chunks as $idx => $bin) {
      $rJsonChunk = $httpCall('geoip_chunk', [
        'upload_id'    => $jsonUploadId,
        'chunk_index'  => $idx,
        'chunk_total'  => count($chunks),
        'chunk_sha256' => hash('sha256', $bin),
        'chunk_b64'    => base64_encode($bin),
      ]);
      $runner->assert($rJsonChunk['code'] === 200, "geoip_chunk JSON Base64 #{$idx} debe responder HTTP 200");
    }
    $rJsonCommit = $httpCall('geoip_commit', [
      'upload_id'   => $jsonUploadId,
      'chunk_total' => count($chunks),
      'gz_sha256'   => $dummyGzSha,
      'mmdb_sha256' => $dummyMmdbSha,
    ]);
    $runner->assert(
      $rJsonCommit['code'] === 200 && hash_equals($dummyMmdbSha, (string)hash_file('sha256', $finalMmdb)),
      "geoip_commit tras subida JSON Base64 debe dejar GeoLite2-City.mmdb íntegro"
    );

    // 5g. cache_clear
    $rCache = $httpCall('cache_clear');
    $runner->assert(
      $rCache['code'] === 200 && !is_file($tmpRemote . '/Cache/Views/cached_home.html') && is_dir($tmpRemote . '/Cache/Views'),
      "cache_clear debe eliminar Cache/Views/* preservando la carpeta"
    );

    // 5h. logs_list, logs_tail (con anti-traversal) y logs_clear
    $rLogList = $httpCall('logs_list');
    $runner->assert($rLogList['code'] === 200 && count((array)($rLogList['json']['files'] ?? [])) === 2, "logs_list debe listar los 2 archivos de log");

    $rLogTail = $httpCall('logs_tail', ['file' => 'UserLog/app.log', 'lines' => 10]);
    $tailLines = (array)($rLogTail['json']['lines'] ?? []);
    $runner->assert(
      $rLogTail['code'] === 200 && count($tailLines) === 10 && str_contains((string)end($tailLines), 'evento #150'),
      "logs_tail debe devolver exactamente las últimas 10 líneas"
    );

    $rTraversal = $httpCall('logs_tail', ['file' => '../secret_outside.txt', 'lines' => 10]);
    $runner->assert($rTraversal['code'] === 403, "logs_tail debe rechazar path traversal con HTTP 403");

    $rLogsClear = $httpCall('logs_clear');
    $runner->assert(
      $rLogsClear['code'] === 200
        && (int)@filesize($tmpRemote . '/Logs/UserLog/app.log') === 0
        && (int)@filesize($tmpRemote . '/Logs/VisitLog/visits.log') === 0
        && is_dir($tmpRemote . '/Logs/UserLog')
        && is_dir($tmpRemote . '/Logs/VisitLog'),
      "logs_clear debe vaciar los archivos a 0 bytes sin eliminar las subcarpetas"
    );

    // 6. Pruebas CLI reales sobre RemoteCli.php (cancelación, bloqueo http://, sync-receiver, db-pull)
    $runRemoteCli = static function (array $cliArgs, string $stdinData, string $cwd) use ($remoteScript): array {
      $proc = proc_open(
        array_merge([PHP_BINARY, $remoteScript], $cliArgs),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $cwd
      );
      fwrite($pipes[0], $stdinData);
      fclose($pipes[0]);
      $out = (string)stream_get_contents($pipes[1]);
      $err = (string)stream_get_contents($pipes[2]);
      fclose($pipes[1]);
      fclose($pipes[2]);
      $code = proc_close($proc);
      return ['code' => $code, 'out' => $out, 'err' => $err];
    };

    $cliCancel = $runRemoteCli(['health', '--allow-insecure-http'], "no\n", $tmpRemote);
    $runner->assert($cliCancel['code'] === 0 && str_contains($cliCancel['out'], 'Operación cancelada'), "RemoteCli debe cancelar sin conectar ante 'no'");

    $cliHttpsBlock = $runRemoteCli(['health'], "yes\n", $tmpRemote);
    $runner->assert($cliHttpsBlock['code'] === 1 && str_contains($cliHttpsBlock['out'], 'HTTPS obligatorio'), "RemoteCli debe bloquear URL http:// sin --allow-insecure-http");

    $cliSync = $runRemoteCli(['sync-receiver'], "yes\n", $tmpRemote);
    $runner->assert(
      $cliSync['code'] === 0 && str_contains((string)@file_get_contents($tmpRemote . '/deploy.php'), $testToken),
      "remote:sync-receiver debe regenerar deploy.php conservando DEPLOY_TOKEN"
    );

    $cliPull = $runRemoteCli(['db-pull', '--allow-insecure-http'], "yes\n", $tmpRemote);
    $pulledBackups = glob($tmpRemote . '/backups/*.sqlite.gz') ?: [];
    $runner->assert($cliPull['code'] === 0 && count($pulledBackups) === 1, "remote:db-pull debe guardar respaldo verificado en backups/");

    $cliGeoSrc = $tmpRemote . '/local_source.mmdb';
    @file_put_contents($cliGeoSrc, $dummyMmdb);
    $cliGeo = $runRemoteCli(['geoip', "--file=\"{$cliGeoSrc}\"", '--allow-insecure-http'], "yes\n", $tmpRemote);
    $runner->assert(
      $cliGeo['code'] === 0 && str_contains($cliGeo['out'], '[ZIP (2 MB)]') && hash_equals($dummyMmdbSha, (string)hash_file('sha256', $finalMmdb)),
      "remote:geoip CLI debe subir archivo local por ZIP-empaquetado con verificación SHA-256"
    );

    // Aserciones finales anti-contaminación del repositorio del framework
    $runner->assert(!is_dir(ROOT_PATH . '/App'), "Ninguna prueba remota debe crear /App en eber/framework");
    $runner->assert(!is_dir(ROOT_PATH . '/Uploads'), "Ninguna prueba remota debe crear /Uploads en eber/framework");
    $runner->assert(!is_dir(ROOT_PATH . '/Database'), "Ninguna prueba remota debe crear /Database en eber/framework");
  } finally {
    if (is_resource($serverProc)) {
      @proc_terminate($serverProc);
      @proc_close($serverProc);
    }
    $rlTmp = sys_get_temp_dir() . '/frame_deploy_rl_' . sha1($tmpRemote . '/deploy.php') . '.json';
    if (is_file($rlTmp)) {
      @unlink($rlTmp);
    }
    frameTestRmDir($tmpInitRemote);
    frameTestRmDir($tmpRemote);
  }
});

// =========================================================================
// SUITE: Seguridad PHP 2026 (CVE-2026-128064 / phpAfterShell / FPM / Timezone / Backtraces / Phar / Audit)
// =========================================================================
$runner->runTest('Seguridad PHP 2026 (CVE-2026-128064 / phpAfterShell / FPM / Timezone / Backtraces / Phar / Audit)', function () use ($runner, $runSecSubprocess) {
  // 1. SafeHttpClient::normalizeUrl (CVE-2026-128064)
  $runner->assert(
    \Base\Module\Security\SafeHttpClient::normalizeUrl('HTTPS://Example.COM:443/api?x=1', true) === 'https://example.com:443/api?x=1',
    'normalizeUrl debe convertir esquema y host a minúsculas conservando ruta/query'
  );
  $runner->assert(
    \Base\Module\Security\SafeHttpClient::normalizeUrl('httpS://ejemplo.cl/recurso', true) === 'https://ejemplo.cl/recurso',
    'normalizeUrl debe aceptar esquema mixto httpS:// normalizándolo a https://'
  );
  $runner->assert(
    \Base\Module\Security\SafeHttpClient::normalizeUrl('http://ejemplo.cl/login', true) === null,
    'normalizeUrl con requireHttps=true debe rechazar http://'
  );
  $runner->assert(
    \Base\Module\Security\SafeHttpClient::normalizeUrl('FTPS://files.ejemplo.cl/a', false) === null
      && \Base\Module\Security\SafeHttpClient::normalizeUrl('file:///etc/passwd', false) === null
      && \Base\Module\Security\SafeHttpClient::normalizeUrl("https://ejemplo.cl/\r\nX-Test: 1", true) === null,
    'normalizeUrl debe rechazar FTPS://, file:// y CRLF'
  );

  // 2. SafeHttpClient::createHeaderGuard (CVE-2026-127960)
  $captured = [];
  $aborted = false;
  $guard = \Base\Module\Security\SafeHttpClient::createHeaderGuard(10, 512, 2048, $captured, $aborted);
  $runner->assert($guard(null, "HTTP/1.1 200 OK\r\n") > 0, 'HeaderGuard debe aceptar línea de estado');
  $runner->assert($guard(null, "Content-Type: application/json\r\n") > 0 && ($captured['content-type'] ?? '') === 'application/json', 'HeaderGuard debe capturar cabeceras válidas');
  $runner->assert($guard(null, " folded-continuation\r\n") === 0 && $aborted === true, 'HeaderGuard debe rechazar cabeceras plegadas obs-fold');

  $abortedTab = false;
  $guardTab = \Base\Module\Security\SafeHttpClient::createHeaderGuard(10, 512, 2048, $captured, $abortedTab);
  $runner->assert($guardTab(null, "\tfolded-tab\r\n") === 0 && $abortedTab === true, 'HeaderGuard debe rechazar cabeceras plegadas con tabulación');

  $abortedFlood = false;
  $guardFlood = \Base\Module\Security\SafeHttpClient::createHeaderGuard(2, 512, 2048, $captured, $abortedFlood);
  $guardFlood(null, "X-A: 1\r\n");
  $guardFlood(null, "X-B: 2\r\n");
  $runner->assert($guardFlood(null, "X-C: 3\r\n") === 0 && $abortedFlood === true, 'HeaderGuard debe abortar al superar el máximo de líneas');

  // 3. Migración de UpdateGeoIp.php y RemoteCli.php a SafeHttpClient::downloadToFile
  $updCode = (string)file_get_contents(ROOT_PATH . '/Base/ScriptComposer/UpdateGeoIp.php');
  $remCode = (string)file_get_contents(ROOT_PATH . '/Base/ScriptComposer/RemoteCli.php');
  $runner->assert(
    str_contains($updCode, 'SafeHttpClient::downloadToFile') && !str_contains($updCode, 'file_get_contents($url'),
    'UpdateGeoIp.php debe descargar usando SafeHttpClient::downloadToFile'
  );
  $runner->assert(
    str_contains($remCode, 'SafeHttpClient::downloadToFile') && !str_contains($remCode, 'file_get_contents($url'),
    'RemoteCli.php debe descargar usando SafeHttpClient::downloadToFile'
  );

  // 4. SafeSessionHandler en directorio temporal (CVE-2026-126714 / phpAfterShell)
  $tmpSessDir = str_replace('\\', '/', sys_get_temp_dir() . '/frame_safe_sess_' . uniqid());
  @mkdir($tmpSessDir, 0700, true);
  try {
    $handler = new \Base\Module\Security\SafeSessionHandler($tmpSessDir, 'clave_secreta_test_hmac_2026', 2048);
    $runner->assert($handler->open($tmpSessDir, 'PHPSESSID') === true, 'SafeSessionHandler::open debe funcionar en directorio temporal');

    $sid = 'sessidvalido1234567890abcdef';
    $payload = 'user|a:1:{s:2:"id";i:42;}';
    $runner->assert($handler->write($sid, $payload) === true, 'SafeSessionHandler::write debe escribir atómicamente');
    $runner->assert($handler->validateId($sid) === true, 'SafeSessionHandler::validateId debe aceptar sesión íntegra');
    $runner->assert($handler->validateId('inexistente1234567890abcd') === false, 'validateId debe rechazar sesión inexistente');
    $runner->assert($handler->read($sid) === $payload, 'SafeSessionHandler::read debe devolver el payload original verificado');

    // Escritura por encima de maxBytes debe rechazarse preservando el archivo previo intacto
    $oversized = str_repeat('A', 3000);
    $runner->assert($handler->write($sid, $oversized) === false, 'write debe rechazar payloads mayores a MAX_SESSION_BYTES');
    $runner->assert($handler->read($sid) === $payload, 'Tras fallo de tamaño, la sesión previa debe permanecer intacta');

    // Simular escritura parcial / truncamiento en disco
    $sessFile = $tmpSessDir . '/sess_' . $sid;
    $rawSess = (string)file_get_contents($sessFile);
    file_put_contents($sessFile, substr($rawSess, 0, -5));
    $runner->assert($handler->read($sid) === '', 'SafeSessionHandler::read debe rechazar archivo truncado');
    $runner->assert(!is_file($sessFile), 'SafeSessionHandler::read debe eliminar el archivo truncado/corrupto');

    // Simular manipulación de 1 byte en payload
    $handler->write($sid, $payload);
    $rawSess2 = (string)file_get_contents($sessFile);
    $tampered = substr($rawSess2, 0, -1) . ($rawSess2[strlen($rawSess2) - 1] === '}' ? 'X' : '}');
    file_put_contents($sessFile, $tampered);
    $runner->assert($handler->read($sid) === '', 'SafeSessionHandler::read debe rechazar archivo manipulado (HMAC inválido)');

    // Rechazo de path traversal en ID
    $runner->assert($handler->write('../evil_session_id_1234', 'data') === false, 'SafeSessionHandler debe rechazar IDs con path traversal');
    $runner->assert($handler->read('../evil_session_id_1234') === '', 'SafeSessionHandler::read debe rechazar IDs con path traversal');
  } finally {
    frameTestRmDir($tmpSessDir);
  }

  // 5. PhpRuntimeHardener::validateIncomingRequest (CVE-2026-115560 / 129289 / 129538)
  $okReq = \Base\Module\Security\PhpRuntimeHardener::validateIncomingRequest(
    ['REQUEST_URI' => '/productos/detalle', 'HTTP_HOST' => 'ejemplo.com'],
    ['q' => 'laptop'],
    [],
    []
  );
  $runner->assert($okReq['ok'] === true, 'Petición normal debe ser permitida');

  $upPost = \Base\Module\Security\PhpRuntimeHardener::validateIncomingRequest([], [], ['PHP_SESSION_UPLOAD_PROGRESS' => 'evil'], []);
  $upCookie = \Base\Module\Security\PhpRuntimeHardener::validateIncomingRequest([], [], [], ['PHP_SESSION_UPLOAD_PROGRESS' => 'evil']);
  $runner->assert(!$upPost['ok'] && $upPost['code'] === 403 && !$upCookie['ok'], 'Debe bloquear PHP_SESSION_UPLOAD_PROGRESS en POST/COOKIE');

  $smuggle = \Base\Module\Security\PhpRuntimeHardener::validateIncomingRequest([
    'REQUEST_URI' => '/',
    'HTTP_TRANSFER_ENCODING' => 'chunked',
    'CONTENT_LENGTH' => '42',
  ]);
  $runner->assert(!$smuggle['ok'] && $smuggle['code'] === 400, 'Debe bloquear conflicto Transfer-Encoding + Content-Length');

  $pathInfoUri = \Base\Module\Security\PhpRuntimeHardener::validateIncomingRequest(['REQUEST_URI' => '/index.php/admin/shell']);
  $pathInfoVar = \Base\Module\Security\PhpRuntimeHardener::validateIncomingRequest(['REQUEST_URI' => '/', 'PATH_INFO' => '/evil.php']);
  $nullByteUri = \Base\Module\Security\PhpRuntimeHardener::validateIncomingRequest(['REQUEST_URI' => '/test%00.php']);
  $runner->assert(!$pathInfoUri['ok'] && !$pathInfoVar['ok'] && !$nullByteUri['ok'], 'Debe bloquear encadenamiento .php/, PATH_INFO y bytes nulos');

  // 6. Timezone hardening y auditoría (CVE-2026-129496)
  $rootLit = var_export(ROOT_PATH, true);
  $resTz = $runSecSubprocess(<<<PHP
require_once {$rootLit} . '/vendor/autoload.php';
\$applied = \\Base\\Module\\Security\\PhpRuntimeHardener::hardenTimezone('Invalid/Zone');
echo json_encode([
  'applied' => \$applied,
  'default' => date_default_timezone_get(),
]);
PHP);
  $tzOut = json_decode(trim($resTz['output']), true);
  $runner->assert(($tzOut['applied'] ?? '') === 'UTC' && ($tzOut['default'] ?? '') === 'UTC', 'hardenTimezone debe hacer fallback silencioso a UTC ante zona inválida');

  $auditInvalidTz = \Base\Module\Security\PhpRuntimeHardener::auditEnvironment([
    'php_version' => '8.4.15',
    'cfg' => ['date.timezone' => 'Mars/Olympus'],
    'ini' => ['session.upload_progress.enabled' => '1', 'zend.exception_ignore_args' => '0'],
  ]);
  $tzCheck = null;
  foreach ($auditInvalidTz['checks'] as $c) {
    if ($c['id'] === 'date_timezone_ini') {
      $tzCheck = $c;
      break;
    }
  }
  $runner->assert($tzCheck !== null && $tzCheck['status'] === 'critical', 'auditEnvironment debe reportar estado critical si date.timezone en php.ini es inválido');

  // 7. Backtraces en producción y FormUiModule::__callStatic seguro (CVE-2026-129474)
  $resProdBt = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'production'];
\$_SERVER['APP_ENV'] = 'production';
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
echo json_encode([
  'ignore_args' => ini_get('zend.exception_ignore_args'),
  'safe_handler' => \\Base\\Module\\Session::isSafeHandlerActive(),
  'call_static' => \\Base\\Module\\FormUiModule::inexistenteTest(['x' => '<script>']),
]);
PHP);
  $prodBt = json_decode(trim($resProdBt['output']), true);
  $runner->assert(($prodBt['ignore_args'] ?? '') === '1', 'En producción zend.exception_ignore_args debe forzarse a 1');
  $runner->assert(
    str_contains((string)($prodBt['call_static'] ?? ''), 'not supported') && !str_contains((string)($prodBt['call_static'] ?? ''), '<script>'),
    'FormUiModule::__callStatic debe rechazar componentes inválidos de forma segura'
  );

  // 8. Phar wrapper deshabilitado y verificación OpenSSL (CVE-2026-128090)
  $resPhar = $runSecSubprocess(<<<PHP
require_once {$rootLit} . '/vendor/autoload.php';
\$ok = \\Base\\Module\\Security\\PhpRuntimeHardener::hardenStreamWrappers(true);
\$disabled = \\Base\\Module\\Security\\PhpRuntimeHardener::isPharWrapperDisabled();
echo json_encode(['ok' => \$ok, 'disabled' => \$disabled]);
PHP);
  $pharOut = json_decode(trim($resPhar['output']), true);
  $runner->assert(($pharOut['ok'] ?? false) === true && ($pharOut['disabled'] ?? false) === true, 'hardenStreamWrappers(true) debe desregistrar phar://');

  $tmpFakePhar = sys_get_temp_dir() . '/frame_fake_' . uniqid() . '.phar';
  file_put_contents($tmpFakePhar, 'not-a-valid-phar');
  $sigRes = \Base\Module\Security\PhpRuntimeHardener::verifyPharOpenSslSignature($tmpFakePhar);
  @unlink($tmpFakePhar);
  $runner->assert($sigRes['valid'] === false, 'verifyPharOpenSslSignature debe rechazar archivos PHAR inválidos o sin firma OpenSSL');

  // 9. Matriz de versiones seguras (Oct/Nov 2026)
  $runner->assert(\Base\Module\Security\PhpRuntimeHardener::checkPhpVersion('8.1.30')['status'] === 'eol', '8.1.30 debe ser EOL');
  $runner->assert(\Base\Module\Security\PhpRuntimeHardener::checkPhpVersion('8.2.35')['is_patched'] === false, '8.2.35 debe ser vulnerable');
  $runner->assert(\Base\Module\Security\PhpRuntimeHardener::checkPhpVersion('8.2.36')['is_patched'] === true, '8.2.36 debe estar parcheada');
  $runner->assert(\Base\Module\Security\PhpRuntimeHardener::checkPhpVersion('8.3.36')['is_patched'] === false, '8.3.36 debe ser vulnerable');
  $runner->assert(\Base\Module\Security\PhpRuntimeHardener::checkPhpVersion('8.3.37')['is_patched'] === true, '8.3.37 debe estar parcheada');
  $runner->assert(\Base\Module\Security\PhpRuntimeHardener::checkPhpVersion('8.4.15')['is_patched'] === false, '8.4.15 debe ser vulnerable');
  $runner->assert(\Base\Module\Security\PhpRuntimeHardener::checkPhpVersion('8.4.28')['is_patched'] === true, '8.4.28 debe estar parcheada');
  $v8512 = \Base\Module\Security\PhpRuntimeHardener::checkPhpVersion('8.5.12');
  $cveIds85 = array_column($v8512['applicable_cves'], 'id');
  $runner->assert(
    $v8512['is_patched'] === false && in_array('CVE-2026-129474', $cveIds85, true) && in_array('CVE-2026-129182', $cveIds85, true),
    '8.5.12 debe reportar CVE-2026-129474 y CVE-2026-129182'
  );
  $runner->assert(\Base\Module\Security\PhpRuntimeHardener::checkPhpVersion('8.5.13')['is_patched'] === true, '8.5.13 debe estar parcheada');
  $runner->assert(\Base\Module\Security\PhpRuntimeHardener::checkPhpVersion('8.6.0')['is_patched'] === true, '8.6.0 debe estar parcheada');

  // 10. Plantillas de servidor y sincronización .htaccess de InitAppStructure
  $htaccessRoot = (string)file_get_contents(ROOT_PATH . '/.htaccess');
  $nginxTpl = (string)file_get_contents(ROOT_PATH . '/Resources/Server/nginx.conf.example');
  $iniTpl = (string)file_get_contents(ROOT_PATH . '/Resources/Server/php-hardening.ini.example');
  $runner->assert(
    str_contains($htaccessRoot, 'zend.exception_ignore_args') && str_contains($htaccessRoot, '\\.php[0-9]?/') && str_contains($htaccessRoot, '\\.user\\.ini') && str_contains($htaccessRoot, '.*\\.phar'),
    '.htaccess raíz debe incluir mitigaciones 2026 (.user.ini, .phar, PATH_INFO y zend.exception_ignore_args)'
  );
  $runner->assert(
    str_contains($nginxTpl, 'fastcgi_keep_conn off') && str_contains($nginxTpl, 'fpm-status') && str_contains($nginxTpl, 'fastcgi_param PATH_INFO ""'),
    'nginx.conf.example debe incluir fastcgi_keep_conn off, PATH_INFO vacío y bloqueo fpm-status'
  );
  $runner->assert(
    str_contains($iniTpl, 'session.upload_progress.enabled = 0') && str_contains($iniTpl, 'cgi.fix_pathinfo = 0') && str_contains($iniTpl, 'fatal_error_backtraces = 0'),
    'php-hardening.ini.example debe documentar las directivas críticas'
  );

  $tmpSync = str_replace('\\', '/', sys_get_temp_dir() . '/frame_htaccess_sync_' . uniqid());
  try {
    @mkdir($tmpSync, 0755, true);
    file_put_contents($tmpSync . '/composer.json', json_encode(['name' => 'eber/demo-sync']));
    file_put_contents($tmpSync . '/.htaccess', "DirectoryIndex index.php\n\nRewriteEngine On\n");
    $initSync = new \InitAppStructure($tmpSync);
    ob_start();
    $initSync->create();
    ob_end_clean();
    $syncedHtaccess = (string)file_get_contents($tmpSync . '/.htaccess');
    $runner->assert(
      str_contains($syncedHtaccess, 'session.upload_progress.enabled Off')
        && str_contains($syncedHtaccess, 'zend.exception_ignore_args On')
        && str_contains($syncedHtaccess, '\\.php[0-9]?/')
        && str_contains($syncedHtaccess, '.*\\.phar'),
      'InitAppStructure debe sincronizar reglas 2026 en .htaccess existente'
    );
  } finally {
    frameTestRmDir($tmpSync);
  }

  // 11. CLI SecurityAudit --json sin contaminar ROOT_PATH
  $auditProc = proc_open(
    [PHP_BINARY, ROOT_PATH . '/Base/ScriptComposer/SecurityAudit.php', '--json'],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $auditPipes,
    ROOT_PATH
  );
  $runner->assert(is_resource($auditProc), 'Debe poder ejecutarse SecurityAudit.php --json');
  if (is_resource($auditProc)) {
    fclose($auditPipes[0]);
    $auditOut = (string)stream_get_contents($auditPipes[1]);
    fclose($auditPipes[1]);
    fclose($auditPipes[2]);
    $auditCode = proc_close($auditProc);
    $auditJson = json_decode($auditOut, true);
    $runner->assert(
      $auditCode === 0 && is_array($auditJson) && isset($auditJson['php']['version']) && isset($auditJson['checks']),
      'SecurityAudit.php --json debe devolver JSON válido y código 0'
    );
  }
  $runner->assert(!is_dir(ROOT_PATH . '/App'), 'SecurityAudit.php no debe crear /App en eber/framework');
});

// =========================================================================
// SUITE: SessionRegistry - Modo estricto, revocación de tokens y búsqueda multi-motor
// =========================================================================
$runner->runTest('SessionRegistry - Modo estricto, revocación de tokens y búsqueda multi-motor', function () use ($runner, $runSecSubprocess) {
  $sqliteDdl = implode("\n", \Base\Module\Security\SessionRegistry::getCreateTableStatements('sqlite'));
  $mysqlDdl = implode("\n", \Base\Module\Security\SessionRegistry::getCreateTableStatements('mysql'));
  $pgsqlDdl = implode("\n", \Base\Module\Security\SessionRegistry::getCreateTableStatements('pgsql'));

  $runner->assert(str_contains($sqliteDdl, 'frame_user_sessions'), 'DDL SQLite debe definir frame_user_sessions');
  $runner->assert(str_contains($mysqlDdl, 'ENGINE=InnoDB') && str_contains($mysqlDdl, 'PRIMARY KEY (`sid`)'), 'DDL MySQL debe definir InnoDB y PK sid');
  $runner->assert(str_contains($pgsqlDdl, 'TIMESTAMP NOT NULL') && str_contains($pgsqlDdl, 'idx_fus_user_id'), 'DDL PostgreSQL debe definir TIMESTAMP e índices');

  $rootLit = var_export(ROOT_PATH, true);
  $tmpDb = str_replace('\\', '/', sys_get_temp_dir() . '/frame_sess_reg_' . uniqid() . '.sqlite');
  $dbLit = var_export($tmpDb, true);

  try {
    $res = $runSecSubprocess(<<<PHP
\$_ENV = [
  'APP_ENV' => 'testing',
  'SEED' => '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef',
  'DB_CONNECTION' => 'sqlite',
  'DB_DATABASE' => {$dbLit},
];
\$_SERVER['APP_ENV'] = 'testing';
\$_SERVER['SEED'] = \$_ENV['SEED'];
\$_SERVER['DB_CONNECTION'] = 'sqlite';
\$_SERVER['DB_DATABASE'] = {$dbLit};
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';

\$pdo = new PDO('sqlite:' . {$dbLit});
\$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
\\Base\\Module\\Security\\SessionRegistry::setPdo(\$pdo);
\\Base\\Module\\Security\\SessionRegistry::ensureTable(\$pdo);

// 1. Login con AuthModule genera sid y registra sesión activa
\\Base\\Module\\AuthModule::login([
  'id' => 10,
  'username' => 'ana_admin',
  'email' => 'ana@demo.cl',
  'role' => 'editor',
  'status' => 'active',
]);
\$sid1 = (string)(\$_SESSION['_frame_sid'] ?? '');
\$jwt1 = (string)(\$_COOKIE['auth_token'] ?? '');
\$claims1 = \$jwt1 !== '' ? \\Base\\Module\\TokenModule::validateJWT(\$jwt1) : false;

// 2. Búsqueda de usuario y detalle
\$search1 = \\Base\\Module\\Security\\SessionRegistry::searchUsers('ana', 'active', 20, \$pdo);
\$detail1 = \\Base\\Module\\Security\\SessionRegistry::getUserSessions('10', 50, \$pdo);

// 3. Modo estricto: JWT legacy sin sid debe rechazarse al restaurar
\$legacyJwt = \\Base\\Module\\TokenModule::configJWT(['id' => 10, 'user_id' => 10, 'username' => 'ana_admin', 'status' => 'active']);
\$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
\$_COOKIE['auth_token'] = \$legacyJwt;
\\Base\\Module\\Session::start();
\$legacyAccepted = \\Base\\Module\\Session::session_active();

// 4. Modo estricto: sesión en memoria sin _frame_sid debe expulsarse
\$_SESSION = ['user' => ['id' => 10, 'username' => 'ana_admin']];
\$sessionWithoutSid = \\Base\\Module\\Session::session_active();

// 5. Restaurar con JWT válido con sid1 y luego revocar forzosamente
\$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
\$_COOKIE['auth_token'] = \$jwt1;
\\Base\\Module\\Session::start();
\$restoredValid = \\Base\\Module\\Session::session_active();

\$revRes = \\Base\\Module\\Security\\SessionRegistry::revokeBySid(\$sid1, 'Token comprometido en test', \$pdo);
\$activeAfterRevokeSameReq = \\Base\\Module\\Session::session_active();

// Simular nueva petición del atacante con el mismo JWT robado
\$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
\$_COOKIE['auth_token'] = \$jwt1;
\\Base\\Module\\Session::start();
\$attackerRestored = \\Base\\Module\\Session::session_active();
\$rowAfterRevoke = \$pdo->query("SELECT status, revoked_reason FROM frame_user_sessions WHERE sid = " . \$pdo->quote(\$sid1))->fetch(PDO::FETCH_ASSOC);

// 6. Segundo login + logout normal marca logged_out
\\Base\\Module\\AuthModule::login(['id' => 10, 'username' => 'ana_admin', 'email' => 'ana@demo.cl', 'status' => 'active']);
\$sid2 = (string)(\$_SESSION['_frame_sid'] ?? '');
\\Base\\Module\\AuthModule::logout();
\$rowAfterLogout = \$pdo->query("SELECT status, logged_out_at FROM frame_user_sessions WHERE sid = " . \$pdo->quote(\$sid2))->fetch(PDO::FETCH_ASSOC);

// 7. Tercer y cuarto login + revocación global + deleteBySid
\\Base\\Module\\AuthModule::login(['id' => 20, 'username' => 'carlos', 'email' => 'carlos@demo.cl', 'status' => 'active']);
\$sid3 = (string)(\$_SESSION['_frame_sid'] ?? '');
\\Base\\Module\\AuthModule::login(['id' => 20, 'username' => 'carlos', 'email' => 'carlos@demo.cl', 'status' => 'active']);
\$sid4 = (string)(\$_SESSION['_frame_sid'] ?? '');
\$revAll = \\Base\\Module\\Security\\SessionRegistry::revokeAllByUser('20', 'Cierre global', \$pdo);

\\Base\\Module\\AuthModule::login(['id' => 30, 'username' => 'maria', 'email' => 'maria@demo.cl', 'status' => 'active']);
\$sid5 = (string)(\$_SESSION['_frame_sid'] ?? '');
\$jwt5 = (string)(\$_COOKIE['auth_token'] ?? '');
\$delRes = \\Base\\Module\\Security\\SessionRegistry::deleteBySid(\$sid5, \$pdo);
\$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
\$_COOKIE['auth_token'] = \$jwt5;
\\Base\\Module\\Session::start();
\$afterDeleteActive = \\Base\\Module\\Session::session_active();

echo json_encode([
  'sidValid' => preg_match('/^[a-f0-9]{64}$/', \$sid1) === 1,
  'jwtHasSid' => is_array(\$claims1) && (\$claims1['sid'] ?? '') === \$sid1,
  'searchFound' => !empty(\$search1['success']) && count(\$search1['users'] ?? []) === 1 && (int)(\$search1['users'][0]['active_sessions'] ?? 0) === 1,
  'detailFound' => !empty(\$detail1['success']) && (int)(\$detail1['user']['active_count'] ?? 0) === 1,
  'legacyRejected' => \$legacyAccepted === false,
  'withoutSidRejected' => \$sessionWithoutSid === false,
  'restoredValid' => \$restoredValid === true,
  'revokedAffected' => (int)(\$revRes['affected'] ?? 0) === 1,
  'activeAfterRevokeSameReq' => \$activeAfterRevokeSameReq === false,
  'attackerBlocked' => \$attackerRestored === false,
  'statusPreservedRevoked' => (\$rowAfterRevoke['status'] ?? '') === 'revoked' && (\$rowAfterRevoke['revoked_reason'] ?? '') === 'Token comprometido en test',
  'logoutMarked' => (\$rowAfterLogout['status'] ?? '') === 'logged_out' && !empty(\$rowAfterLogout['logged_out_at']),
  'revokeAllCount' => (int)(\$revAll['affected'] ?? 0) === 2,
  'deletedAffected' => (int)(\$delRes['affected'] ?? 0) === 1,
  'afterDeleteBlocked' => \$afterDeleteActive === false,
]);
PHP);
    $out = json_decode(trim($res['output']), true);
    $runner->assert(is_array($out), 'Subproceso SessionRegistry debe devolver JSON válido: ' . $res['output']);
    foreach ($out as $k => $v) {
      $runner->assert($v === true, "Aserción SessionRegistry '{$k}' falló");
    }
  } finally {
    @unlink($tmpDb);
    @unlink($tmpDb . '-wal');
    @unlink($tmpDb . '-shm');
  }
});

// =========================================================================
// SUITE: LogViewerService + acciones extendidas de deploy.php (Logs y Sesiones)
// =========================================================================
$runner->runTest('LogViewerService y acciones extendidas de deploy.php (Logs en vivo + Sesiones)', function () use ($runner) {
  if (!class_exists('DeployPackage', false)) {
    require_once ROOT_PATH . '/Base/ScriptComposer/DeployPackage.php';
  }
  if (!class_exists('RemoteCli', false)) {
    require_once ROOT_PATH . '/Base/ScriptComposer/RemoteCli.php';
  }

  $testToken = '0123456789abcdef0123456789abcdef';
  $testSeed = 'fedcba9876543210fedcba9876543210fedcba9876543210fedcba9876543210';
  $tpl = \DeployPackage::getDeployReceiverTemplate($testToken);
  $runner->assert(
    str_contains($tpl, 'pdo_mysql') && str_contains($tpl, 'pdo_pgsql') && str_contains($tpl, 'pdo_sqlite'),
    'Template deploy.php debe soportar PDO SQLite, MySQL y PostgreSQL'
  );

  $tmpProj = str_replace('\\', '/', sys_get_temp_dir() . '/frame_studio_logs_sess_' . uniqid());
  $serverProc = null;

  try {
    @mkdir($tmpProj . '/App/Config', 0755, true);
    @mkdir($tmpProj . '/App/Safety', 0755, true);
    @mkdir($tmpProj . '/Database', 0755, true);
    @mkdir($tmpProj . '/Logs/error', 0755, true);
    @mkdir($tmpProj . '/Logs/pagos', 0755, true);

    @file_put_contents($tmpProj . '/composer.json', json_encode(['name' => 'eber/demo-studio-logs']));
    @file_put_contents($tmpProj . '/Logs/error/app.json', "{\"level\":\"error\",\"msg\":\"fallo 1\"}\n");
    @file_put_contents($tmpProj . '/Logs/pagos/webhook.log', "[2026-11-30] webhook ok\n");
    @file_put_contents($tmpProj . '/error_log', "[30-Nov-2026 10:00:00 America/Santiago] [ErrorHandler] {\"code\":404,\"url\":\"/wp-admin/install.php\"}\n");
    @file_put_contents($tmpProj . '/App/Safety/intrusions.log', "[2026-11-30 10:00:00] INTRUSION DETECTED | IP: 1.2.3.4\n");
    @file_put_contents($tmpProj . '/App/Safety/vault.key.php', "<?php return ['key' => 'secret'];\n");

    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $runner->assert(is_resource($sock), 'Debe poder abrir socket loopback para test de deploy.php');
    $sockName = (string)stream_socket_get_name($sock, false);
    fclose($sock);
    $port = (int)substr($sockName, (int)strrpos($sockName, ':') + 1);
    $url = "http://127.0.0.1:{$port}/deploy.php";

    @file_put_contents($tmpProj . '/deploy.php', $tpl);
    @file_put_contents(
      $tmpProj . '/.env',
      "DEPLOY_URL=\"{$url}\"\nDEPLOY_TOKEN=\"{$testToken}\"\nSEED=\"{$testSeed}\"\nDEPLOY_ENABLED=\"true\"\nDB_CONNECTION=\"sqlite\"\nDB_DATABASE=\"Database/app.sqlite\"\nEXTRA_LOG_PATHS=\"error_log\"\n"
    );

    $dbPath = $tmpProj . '/Database/app.sqlite';
    $pdo = new \PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    \Base\Module\Security\SessionRegistry::ensureTable($pdo);
    $sidA = str_repeat('a', 64);
    $sidB = str_repeat('b', 64);
    $future = date('Y-m-d H:i:s', time() + 3600);
    $nowStr = date('Y-m-d H:i:s');
    $pdo->exec("INSERT INTO frame_user_sessions (sid, user_id, username, user_email, ip_address, user_agent, status, logged_in_at, last_activity_at, expires_at) VALUES ('{$sidA}', '42', 'eber', 'eber@demo.cl', '190.10.20.30', 'Chrome', 'active', '{$nowStr}', '{$nowStr}', '{$future}')");
    $pdo->exec("INSERT INTO frame_user_sessions (sid, user_id, username, user_email, ip_address, user_agent, status, logged_in_at, last_activity_at, expires_at) VALUES ('{$sidB}', '42', 'eber', 'eber@demo.cl', '190.10.20.31', 'Firefox', 'active', '{$nowStr}', '{$nowStr}', '{$future}')");
    $pdo = null;

    // 1. Pruebas locales de LogViewerService
    $listLocal = \Base\Studio\Services\LogViewerService::listLogs('local', $tmpProj);
    $runner->assert(!empty($listLocal['success']), 'LogViewerService::listLogs local debe responder success');
    $folderNames = array_column($listLocal['folders'] ?? [], 'name');
    $runner->assert(in_array('error', $folderNames, true) && in_array('pagos', $folderNames, true), 'Debe agrupar subcarpetas de /Logs por separado');
    $srvFiles = array_column($listLocal['server_files'] ?? [], 'file');
    $runner->assert(in_array('error_log', $srvFiles, true) && in_array('intrusions.log', $srvFiles, true), 'Debe detectar /error_log y App/Safety/intrusions.log');

    $tailInit = \Base\Studio\Services\LogViewerService::tailLog('local', 'server', '/error_log', 100, null, 0, $tmpProj);
    $runner->assert(!empty($tailInit['success']) && count($tailInit['lines'] ?? []) === 1, 'Debe leer línea inicial de /error_log');
    $tailNoChange = \Base\Studio\Services\LogViewerService::tailLog('local', 'server', 'error_log', 100, (int)$tailInit['next_offset'], (int)$tailInit['mtime_ts'], $tmpProj);
    $runner->assert(!empty($tailNoChange['success']) && ($tailNoChange['changed'] ?? true) === false, 'Sin cambios debe responder changed=false');

    file_put_contents($tmpProj . '/error_log', "[30-Nov-2026 10:05:00 America/Santiago] PHP Fatal error: Boom\n", FILE_APPEND);
    $tailDelta = \Base\Studio\Services\LogViewerService::tailLog('local', 'server', 'error_log', 100, (int)$tailInit['next_offset'], (int)$tailInit['mtime_ts'], $tmpProj);
    $runner->assert(
      !empty($tailDelta['success']) && ($tailDelta['changed'] ?? false) === true && count($tailDelta['lines'] ?? []) === 1 && str_contains((string)$tailDelta['lines'][0], 'PHP Fatal error: Boom'),
      'Lectura incremental por offset debe traer únicamente la nueva línea añadida'
    );

    // Bloqueos de seguridad en rutas externas
    foreach (['.env', '../.env', 'App/Safety/vault.key.php', 'deploy.php', 'Database/app.sqlite'] as $badPath) {
      $blocked = \Base\Studio\Services\LogViewerService::resolveLocalLogSource('server', $badPath, $tmpProj);
      $runner->assert(($blocked['status'] ?? 0) === 403, "Ruta sensible '{$badPath}' debe bloquearse con 403");
    }

    // 2. Servidor HTTP efímero php -S para probar acciones remotas firmadas en deploy.php
    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $serverProc = proc_open(
      [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $tmpProj],
      [0 => ['pipe', 'r'], 1 => ['file', $nullDev, 'w'], 2 => ['file', $nullDev, 'w']],
      $srvPipes,
      $tmpProj
    );
    $runner->assert(is_resource($serverProc), 'Debe iniciarse php -S para pruebas de Studio/deploy.php');

    $ready = false;
    for ($w = 0; $w < 30; $w++) {
      $conn = @fsockopen('127.0.0.1', $port, $cErr, $cStr, 0.2);
      if (is_resource($conn)) {
        fclose($conn);
        $ready = true;
        break;
      }
      usleep(100000);
    }
    $runner->assert($ready, 'Servidor HTTP efímero debe aceptar conexiones');

    // Probar RemoteBridgeService vía LogViewerService & SessionConsultantService en modo remote
    $remoteList = \Base\Studio\Services\LogViewerService::listLogs('remote', $tmpProj);
    $runner->assert(!empty($remoteList['success']) && count($remoteList['folders'] ?? []) === 2, 'logs_list remoto debe devolver subcarpetas separadas');
    $remoteSrvFiles = array_column($remoteList['server_files'] ?? [], 'file');
    $runner->assert(in_array('error_log', $remoteSrvFiles, true) && in_array('intrusions.log', $remoteSrvFiles, true), 'logs_list remoto debe incluir error_log e intrusions.log');

    $remoteTail1 = \Base\Studio\Services\LogViewerService::tailLog('remote', 'server', '/error_log', 50, null, 0, $tmpProj);
    $runner->assert(!empty($remoteTail1['success']) && count($remoteTail1['lines'] ?? []) === 2, 'logs_tail remoto de /error_log debe devolver 2 líneas');
    $remoteTail2 = \Base\Studio\Services\LogViewerService::tailLog('remote', 'server', 'error_log', 50, (int)$remoteTail1['next_offset'], (int)$remoteTail1['mtime_ts'], $tmpProj);
    $runner->assert(!empty($remoteTail2['success']) && ($remoteTail2['changed'] ?? true) === false, 'logs_tail incremental remoto sin cambios debe responder changed=false');

    $remoteBad = \Base\Studio\Services\RemoteBridgeService::sendAction('logs_tail', ['scope' => 'server', 'file' => '.env'], $tmpProj);
    $runner->assert(empty($remoteBad['success']) && (int)($remoteBad['http_code'] ?? 0) === 403, 'deploy.php debe rechazar .env con HTTP 403');

    // Consultor remoto de sesiones + revocación + eliminación
    $sessSearch = \Base\Studio\Services\SessionConsultantService::search('remote', 'eber@demo.cl', 'active', 50, $tmpProj);
    $runner->assert(!empty($sessSearch['success']) && count($sessSearch['users'] ?? []) === 1 && (int)($sessSearch['users'][0]['active_sessions'] ?? 0) === 2, 'sessions_search remoto debe encontrar usuario con 2 sesiones activas');

    $sessDetail = \Base\Studio\Services\SessionConsultantService::getUserDetail('remote', '42', 50, $tmpProj);
    $runner->assert(!empty($sessDetail['success']) && (int)($sessDetail['user']['active_count'] ?? 0) === 2, 'sessions_user remoto debe devolver 2 tokens activos');

    $sessRev = \Base\Studio\Services\SessionConsultantService::revoke('remote', 'single', $sidA, '42', 'Robo detectado', $tmpProj);
    $runner->assert(!empty($sessRev['success']) && (int)($sessRev['affected'] ?? 0) === 1, 'sessions_revoke remoto debe revocar 1 sesión');

    $sessDel = \Base\Studio\Services\SessionConsultantService::deleteToken('remote', $sidB, $tmpProj);
    $runner->assert(!empty($sessDel['success']) && (int)($sessDel['affected'] ?? 0) === 1, 'sessions_delete remoto debe eliminar el segundo token');

    $sessAfter = \Base\Studio\Services\SessionConsultantService::getUserDetail('remote', '42', 50, $tmpProj);
    $runner->assert((int)($sessAfter['user']['active_count'] ?? -1) === 0 && (int)($sessAfter['user']['total_count'] ?? -1) === 1, 'Usuario 42 debe quedar con 0 activos y 1 registro histórico revocado');

    $auditFiles = glob($tmpProj . '/Logs/security/session_revocations_*.json') ?: [];
    $runner->assert(count($auditFiles) === 1, 'deploy.php debe registrar auditoría en Logs/security/session_revocations_*.json');

    // 3. Auto-actualización atómica receiver_update (rechazo sintaxis/SHA + éxito + DeployStudioService)
    $badSyntaxPhp = "<?php\n// RECEPTOR DE DESPLIEGUE Y ADMINISTRACIÓN REMOTA\nfunction broken( {\n";
    $rBadSyntax = \Base\Studio\Services\RemoteBridgeService::sendAction('receiver_update', [
      'content_b64'    => base64_encode(str_pad($badSyntaxPhp, 1200, ' ')),
      'content_sha256' => hash('sha256', str_pad($badSyntaxPhp, 1200, ' ')),
    ], $tmpProj);
    $runner->assert(empty($rBadSyntax['success']) && (int)($rBadSyntax['http_code'] ?? 0) === 422, 'receiver_update debe rechazar PHP con error de sintaxis con HTTP 422');

    $rBadSha = \Base\Studio\Services\RemoteBridgeService::sendAction('receiver_update', [
      'content_b64'    => base64_encode($tpl),
      'content_sha256' => str_repeat('0', 64),
    ], $tmpProj);
    $runner->assert(empty($rBadSha['success']) && (int)($rBadSha['http_code'] ?? 0) === 422, 'receiver_update debe rechazar SHA-256 inválido con HTTP 422');

    // Probar DeployStudioService::syncReceiver(true) y DeployStudioService::runDeploy()
    @mkdir($tmpProj . '/App/Views', 0755, true);
    @file_put_contents($tmpProj . '/App/Views/home.php', '<h1>Demo</h1>');
    @file_put_contents($tmpProj . '/index.php', "<?php // demo index\n");

    $syncStudioRes = \Base\Studio\Services\DeployStudioService::syncReceiver(true, $tmpProj);
    $runner->assert(
      !empty($syncStudioRes['success']) && !empty($syncStudioRes['local_synced']) && !empty($syncStudioRes['remote_updated']),
      'DeployStudioService::syncReceiver(true) debe regenerar local y actualizar remoto vía receiver_update: ' . ($syncStudioRes['message'] ?? '')
    );

    $updAuditFiles = glob($tmpProj . '/Logs/security/receiver_updates_*.json') ?: [];
    $runner->assert(count($updAuditFiles) === 1, 'receiver_update debe registrar auditoría en Logs/security/receiver_updates_*.json');

    $deployStudioRes = \Base\Studio\Services\DeployStudioService::runDeploy(false, false, $tmpProj);
    $runner->assert(
      !empty($deployStudioRes['success']),
      'DeployStudioService::runDeploy() debe completar el despliegue desde Studio: ' . ($deployStudioRes['message'] ?? '') . ' | ' . ($deployStudioRes['output'] ?? '')
    );

    // 4. Lectura en vivo config_pull + backup pre-deploy + exclusión absoluta de backups/ en ZIP y extractor
    \Base\Studio\Services\EnvConfigService::saveProfile('production', [
      'APP_NAME'     => 'DemoPullApp',
      'FORCE_DOMAIN' => 'www.demo-pull.test',
      'SEED'         => $testSeed,
      'DEPLOY_TOKEN' => $testToken,
      'DB_PASSWORD'  => 'SecretPullPass!123',
    ], $tmpProj);
    $compPull = \Base\Studio\Services\ConfigCompilerService::compile($tmpProj);
    $runner->assert(!empty($compPull['success']), 'ConfigCompilerService debe compilar Vault antes de probar config_pull');

    // Enviar Vault inicial al servidor remoto ($tmpProj ya sirve como remoto vía php -S en el mismo root,
    // pero probemos config_pull HTTP explícito y cambio a v2 con backup previo)
    $pullRes1 = \Base\Studio\Services\RemoteBridgeService::sendAction('config_pull', [], $tmpProj, 5);
    $runner->assert(
      !empty($pullRes1['success'])
        && ($pullRes1['source'] ?? '') === 'vault'
        && ($pullRes1['values']['FORCE_DOMAIN'] ?? '') === 'www.demo-pull.test'
        && ($pullRes1['values']['DB_PASSWORD'] ?? '') === 'SecretPullPass!123'
        && !isset($pullRes1['key']),
      'Acción remota config_pull debe devolver configuración activa del servidor sin exponer clave maestra: ' . json_encode($pullRes1)
    );

    // Cambiar perfil local a v2 y ejecutar DeployStudioService::runDeploy(true) -> crea backup pre-deploy y excluye backups/ del ZIP
    \Base\Studio\Services\EnvConfigService::saveProfile('production', [
      'APP_NAME'     => 'DemoPullAppV2',
      'FORCE_DOMAIN' => 'www.demo-v2.test',
      'SEED'         => $testSeed,
      'DEPLOY_TOKEN' => $testToken,
      'DB_PASSWORD'  => 'SecretPullPass!456',
    ], $tmpProj);
    $deployCfgRes = \Base\Studio\Services\DeployStudioService::runDeploy(true, false, $tmpProj);
    $runner->assert(
      !empty($deployCfgRes['success']) && !empty($deployCfgRes['backup']['created']),
      'DeployStudioService::runDeploy(true) debe crear backup local previo antes de subir --config: ' . ($deployCfgRes['message'] ?? '')
    );
    $runner->assert(
      in_array('FORCE_DOMAIN', (array)($deployCfgRes['backup']['backup']['changed_keys'] ?? []), true),
      'Backup pre-deploy debe registrar FORCE_DOMAIN en changed_keys'
    );

    // Verificar que createUpdateZip excluye backups/
    $checkZipPath = sys_get_temp_dir() . '/frame_chk_backups_' . uniqid() . '.zip';
    $pkgCheck = new \DeployPackage($tmpProj);
    $pkgCheck->createUpdateZip($checkZipPath, false, true, false, true);
    $za = new \ZipArchive();
    $hasBackupsInZip = false;
    if ($za->open($checkZipPath) === true) {
      for ($zi = 0; $zi < $za->numFiles; $zi++) {
        $zName = (string)$za->getNameIndex($zi);
        if (str_starts_with($zName, 'backups/')) {
          $hasBackupsInZip = true;
          break;
        }
      }
      $za->close();
    }
    @unlink($checkZipPath);
    $runner->assert(!$hasBackupsInZip, 'DeployPackage::createUpdateZip() nunca debe incluir backups/ en el paquete');

    // FrameworkGuard en DeployStudioService sobre repositorio eber/framework
    $fwSyncBlock = \Base\Studio\Services\DeployStudioService::syncReceiver(true, ROOT_PATH);
    $fwDeployBlock = \Base\Studio\Services\DeployStudioService::runDeploy(false, false, ROOT_PATH);
    $runner->assert(empty($fwSyncBlock['success']) && empty($fwDeployBlock['success']), 'DeployStudioService debe bloquear ejecución sobre eber/framework');
  } finally {
    if (is_resource($serverProc)) {
      @proc_terminate($serverProc);
      @proc_close($serverProc);
    }
    frameTestRmDir($tmpProj);
  }
});

// =========================================================================
// SUITE: Frame Studio - Rutas y UI de Logs en Vivo y Consultor de Sesiones
// =========================================================================
$runner->runTest('Frame Studio - Rutas, ConfigSchema y UI de Logs en Vivo y Consultor de Sesiones', function () use ($runner, $runSecSubprocess) {
  $rootLit = var_export(ROOT_PATH, true);
  $resRoutes = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'development'];
\$_SERVER['APP_ENV'] = 'development';
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
\\Base\\Studio\\StudioKernel::registerRoutes();
\$registered = [];
foreach (\\Core\\Route::getRoutes() as \$r) {
  \$registered[] = (\$r['method'] ?? '') . ' ' . (\$r['uri'] ?? '');
}
echo json_encode(\$registered);
PHP);
  $registered = json_decode(trim($resRoutes['output']), true);
  $runner->assert(is_array($registered), 'Subproceso StudioKernel debe retornar rutas JSON: ' . $resRoutes['output']);

  $expectedRoutes = [
    'GET /_frame/studio/logs-list',
    'POST /_frame/studio/logs-tail',
    'POST /_frame/studio/logs-clear',
    'POST /_frame/studio/logs-extra-paths',
    'POST /_frame/studio/sessions-search',
    'POST /_frame/studio/sessions-user',
    'POST /_frame/studio/sessions-revoke',
    'POST /_frame/studio/sessions-delete',
    'GET /_frame/studio/deploy-status',
    'POST /_frame/studio/deploy-sync-receiver',
    'POST /_frame/studio/deploy-run',
    'POST /_frame/studio/config-pull-remote',
    'GET /_frame/studio/config-backups',
    'POST /_frame/studio/config-backups/load',
    'POST /_frame/studio/config-backups/rollback',
    'POST /_frame/studio/config-backups/delete',
  ];

  foreach ($expectedRoutes as $exp) {
    $runner->assert(in_array($exp, $registered, true), "StudioKernel debe registrar la ruta {$exp}");
  }

  $fieldsMap = \Base\Studio\Services\ConfigSchema::getFieldsMap();
  $runner->assert(isset($fieldsMap['EXTRA_LOG_PATHS']), 'ConfigSchema debe incluir EXTRA_LOG_PATHS');

  $partials = [
    ROOT_PATH . '/Base/Studio/Views/partials/tab_logs.php',
    ROOT_PATH . '/Base/Studio/Views/partials/stage_logs.php',
    ROOT_PATH . '/Base/Studio/Views/partials/tab_sessions.php',
    ROOT_PATH . '/Base/Studio/Views/partials/stage_sessions.php',
    ROOT_PATH . '/Base/Studio/Views/partials/tab_workflow.php',
    ROOT_PATH . '/Base/Studio/Views/partials/stage_workflow.php',
  ];
  foreach ($partials as $p) {
    $runner->assert(is_file($p), 'Debe existir parcial ' . basename($p));
  }

  $studioView = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/themeStudio.php');
  $tabLogs = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/partials/tab_logs.php');
  $tabSess = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/partials/tab_sessions.php');
  $tabCfg = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/partials/tab_config.php');
  $stageCfg = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/partials/stage_config.php');
  $stageWf = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/partials/stage_workflow.php');
  $stageSess = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/partials/stage_sessions.php');

  $runner->assert(
    str_contains($studioView, 'data-tab-id="logs"')
      && str_contains($studioView, 'data-tab-id="sessions"')
      && str_contains($studioView, 'data-tab-id="workflow"')
      && str_contains($studioView, 'btnTopWorkflowAlert')
      && str_contains($studioView, 'setStudioEnvMode')
      && str_contains($studioView, 'STUDIO_ENV_STORAGE_KEY')
      && str_contains($studioView, 'btnStageLogs')
      && str_contains($studioView, 'btnStageSessions')
      && str_contains($studioView, 'pauseLogsPolling')
      && str_contains($studioView, 'modalConfirmExtras')
      && str_contains($stageSess, 'Borrar sesión')
      && str_contains($tabLogs, 'studioTriggerSyncReceiver') && str_contains($tabLogs, 'studioTriggerDeploy')
      && str_contains($tabSess, 'studioTriggerSyncReceiver') && str_contains($tabSess, 'studioTriggerDeploy')
      && str_contains($tabCfg, 'studioTriggerSyncReceiver') && str_contains($tabCfg, 'studioTriggerDeploy')
      && str_contains($stageCfg, 'pullRemoteProductionConfig') && str_contains($stageCfg, 'confirmRollbackBackup')
      && str_contains($stageWf, 'setGlobalPipelineBusy') && str_contains($stageWf, 'wfDeployIncludeConfig')
      && str_contains($stageWf, 'updateTopbarWorkflowAlert') && str_contains($stageWf, 'wfConsoleBody'),
    'themeStudio.php y parciales deben integrar Logs, Sesiones, Pipeline/Consola, Sync/Deploy, config_pull, backups y bloqueo global de pipeline'
  );
});

// =========================================================================
// SUITE: Frame Studio - Panel de Seguridad, Páginas de Error y SEO Global/Controlador
// =========================================================================
$runner->runTest('Frame Studio - SecurityPolicy, SeoModule Global/Controlador y Paneles UI', function () use ($runner, $runSecSubprocess) {
  $tmpDir = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/') . '/frame_sec_seo_' . bin2hex(random_bytes(4));
  @mkdir($tmpDir . '/App/Safety', 0755, true);
  @mkdir($tmpDir . '/App/Config', 0755, true);

  try {
    // 1. SecurityPolicy: guardado, lectura, rutas bloqueadas, whitelist y error_pages
    \Base\Module\Security\SecurityPolicy::resetCache();
    $savedPol = \Base\Module\Security\SecurityPolicy::save([
      'auto_block_enabled'   => true,
      'intrusion_threshold'  => 3,
      'anti_scraper_enabled' => true,
      'anti_scraper_rpm'     => 45,
      'blocked_routes'       => ['/secreto', '/beta*'],
      'whitelist_ips'        => ['10.0.0.5', 'invalid-ip'],
      'error_pages'          => [
        '404' => [
          'title'       => 'No encontrado custom',
          'message'     => 'Recurso no disponible',
          'button_text' => 'Inicio',
          'button_url'  => '/',
        ],
      ],
    ], $tmpDir);

    $runner->assert($savedPol['intrusion_threshold'] === 3, 'SecurityPolicy debe persistir umbral personalizado');
    $runner->assert($savedPol['whitelist_ips'] === ['10.0.0.5'], 'SecurityPolicy debe filtrar IPs inválidas de whitelist');
    $runner->assert(\Base\Module\Security\SecurityPolicy::isRouteBlocked('/secreto', $tmpDir) === true, 'isRouteBlocked debe detectar coincidencia exacta');
    $runner->assert(\Base\Module\Security\SecurityPolicy::isRouteBlocked('/beta/panel', $tmpDir) === true, 'isRouteBlocked debe detectar prefijo comodín');
    $runner->assert(\Base\Module\Security\SecurityPolicy::isRouteBlocked('/_frame/studio', $tmpDir) === false, 'isRouteBlocked nunca debe bloquear /_frame/');
    $runner->assert(\Base\Module\Security\SecurityPolicy::isIpWhitelisted('10.0.0.5', $tmpDir) === true, 'isIpWhitelisted debe detectar IP autorizada');
    $err404 = \Base\Module\Security\SecurityPolicy::getErrorPage(404, $tmpDir);
    $runner->assert(is_array($err404) && ($err404['title'] ?? '') === 'No encontrado custom', 'getErrorPage(404) debe retornar textos configurados');

    // 2. SeoModule: configuración global en seo.json + override desde Control::seo()
    \Base\Module\SeoModule::resetRequestState();
    $savedSeo = \Base\Module\SeoModule::saveGlobalConfig([
      'site_name'      => 'Mi Marca Global',
      'site_url'       => 'https://mimarca.test',
      'title_template' => '{title} | {site_name}',
      'description'    => 'Descripción global del sitio',
      'keywords'       => 'php, framework, seo',
      'author'         => 'Equipo Global',
      'robots'         => [
        'user_agent'      => '*',
        'allow'           => ['/'],
        'disallow'        => ['/admin', '/privado'],
        'include_sitemap' => true,
      ],
      'sitemap'        => [
        'exclude_routes'     => ['/admin*'],
        'default_changefreq' => 'weekly',
        'default_priority'   => '0.8',
      ],
    ], $tmpDir);

    $runner->assert(($savedSeo['site_name'] ?? '') === 'Mi Marca Global', 'SeoModule debe guardar site_name en seo.json');
    $robotsTxt = \Base\Module\SeoModule::buildRobotsTxt(null, $tmpDir);
    $runner->assert(str_contains($robotsTxt, 'Disallow: /privado') && str_contains($robotsTxt, 'Sitemap: https://mimarca.test/sitemap.xml'), 'buildRobotsTxt debe reflejar disallow y sitemap');

    $xml = \Base\Module\SeoModule::buildSitemapXml(null, null, null, [
      ['method' => 'GET', 'uri' => '/'],
      ['method' => 'GET', 'uri' => '/blog'],
      ['method' => 'GET', 'uri' => '/admin/users'],
    ], $tmpDir);
    $runner->assert(str_contains($xml, 'https://mimarca.test/blog') && !str_contains($xml, '/admin/users'), 'buildSitemapXml debe incluir rutas GET válidas y excluir /admin*');

    // Subproceso aislado para probar cascada Control::seo() > seo.json global
    $rootLit = var_export(ROOT_PATH, true);
    $tmpLit = var_export($tmpDir, true);
    $seoRes = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'testing'];
\$_SERVER = ['APP_ENV' => 'testing', 'HTTP_HOST' => 'mimarca.test', 'REQUEST_URI' => '/blog/articulo'];
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
\\Base\\Module\\SeoModule::resetRequestState();
\\Base\\Module\\SeoModule::loadGlobalConfig({$tmpLit}, true);
\$ctrl = new class extends \\Base\\Control\\Control {};
\$ctrl->seo(['title' => 'Artículo Dinámico', 'keywords' => 'dinamico, articulo']);
ob_start();
\$ctrl->confView();
\$headHtml = (string)ob_get_clean();
echo json_encode([
  'head' => \$headHtml,
  'title' => \\Base\\Module\\SeoModule::title(),
  'author' => \\Base\\Module\\SeoModule::metaAuthor(),
  'keywords' => \\Base\\Module\\SeoModule::metaKeywords(),
  'canonical' => \\Base\\Module\\SeoModule::canonicalUrl('/blog/articulo'),
]);
PHP);
    $seoOut = json_decode(trim($seoRes['output']), true);
    $runner->assert(is_array($seoOut), 'Subproceso SEO debe retornar JSON válido: ' . $seoRes['output']);
    $runner->assert(str_contains((string)$seoOut['title'], 'Artículo Dinámico | Mi Marca Global'), 'Control::seo() debe combinar título dinámico con plantilla global');
    $runner->assert(str_contains((string)$seoOut['keywords'], 'dinamico, articulo'), 'Control::seo() debe sobrescribir keywords');
    $runner->assert(str_contains((string)$seoOut['author'], 'Equipo Global'), 'Control::seo() debe heredar author global si no se sobrescribe');
    $runner->assert(($seoOut['canonical'] ?? '') === 'https://mimarca.test/blog/articulo', 'canonicalUrl debe usar site_url global');
    $runner->assert(str_contains((string)$seoOut['head'], 'Descripción global del sitio'), 'confView() debe heredar descripción global cuando el controlador no la sobrescribe');

    // 3. Rutas en StudioKernel y vistas/acciones remotas
    $routesRes = $runSecSubprocess(<<<PHP
\$_ENV = ['APP_ENV' => 'development'];
\$_SERVER['APP_ENV'] = 'development';
define('ROOT_PATH', {$rootLit});
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/config.php';
\\Base\\Studio\\StudioKernel::registerRoutes();
\$reg = [];
foreach (\\Core\\Route::getRoutes() as \$r) {
  \$reg[] = (\$r['method'] ?? '') . ' ' . (\$r['uri'] ?? '');
}
echo json_encode(\$reg);
PHP);
    $regRoutes = json_decode(trim($routesRes['output']), true);
    $runner->assert(is_array($regRoutes), 'Subproceso StudioKernel debe listar rutas');
    foreach ([
      'GET /_frame/studio/security-state',
      'POST /_frame/studio/security-block-ip',
      'POST /_frame/studio/security-unblock-ip',
      'POST /_frame/studio/security-clear-intrusions',
      'POST /_frame/studio/security-scan-routes',
      'POST /_frame/studio/security-save-policy',
      'GET /_frame/studio/seo-state',
      'POST /_frame/studio/seo-save',
      'POST /_frame/studio/seo-preview',
    ] as $expRoute) {
      $runner->assert(in_array($expRoute, $regRoutes, true), "StudioKernel debe registrar {$expRoute}");
    }

    foreach (['tab_security.php', 'stage_security.php', 'tab_seo.php', 'stage_seo.php'] as $pf) {
      $runner->assert(is_file(ROOT_PATH . '/Base/Studio/Views/partials/' . $pf), "Debe existir parcial {$pf}");
    }

    $studioView = (string)file_get_contents(ROOT_PATH . '/Base/Studio/Views/themeStudio.php');
    $deployPkg = (string)file_get_contents(ROOT_PATH . '/Base/ScriptComposer/DeployPackage.php');
    $runner->assert(
      str_contains($studioView, 'data-tab-id="security"')
        && str_contains($studioView, 'data-tab-id="seo"')
        && str_contains($studioView, 'setSecurityTarget')
        && str_contains($studioView, 'setSeoTarget')
        && str_contains($deployPkg, "case 'security_state':")
        && str_contains($deployPkg, "case 'security_save_policy':")
        && str_contains($deployPkg, "case 'seo_state':")
        && str_contains($deployPkg, "case 'seo_save':"),
      'themeStudio.php y DeployPackage.php deben integrar los paneles y acciones remotas de Seguridad y SEO'
    );
  } finally {
    \Base\Module\Security\SecurityPolicy::resetCache();
    \Base\Module\SeoModule::resetRequestState();
    if (is_dir($tmpDir)) {
      frameTestRmDir($tmpDir);
    }
  }
});

// Limpiar /App y carpetas de proyecto en el repositorio del framework
foreach (['App', 'Cache', 'Database', 'Logs', 'Uploads'] as $dirToClean) {
  $target = ROOT_PATH . '/' . $dirToClean;
  if (is_dir($target)) {
    frameTestRmDir($target);
  }
}

// =========================================================================
// FINALIZAR Y SALIDA
// =========================================================================
$success = $runner->summary();
exit($success ? 0 : 1);
