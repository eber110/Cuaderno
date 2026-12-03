<?php

use App\Controllers\Dashboard\DashboardControllers;
use App\Controllers\DesignControllers;
use App\Controllers\HomeControllers;
use App\Controllers\LoginControllers;
use App\Controllers\UserControllers;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\DashboardMiddleware;
use Base\Module\ImgProcessModule;
use Base\Module\ResponseModule;
use Base\Module\SeoModule;
use Core\Route;

// Registro del Middleware de protección CSRF para todas las solicitudes POST
Route::addGlobalMiddleware([CsrfMiddleware::class]);

#Configuración SEO
Route::get("/robots.txt", function(){ SeoModule::robots([],["llms.txt"]); })->public();
Route::get("/sitemap.xml", function(){ 
  SeoModule::sitemap([
    "/ingresar",
    "/registrar",
    "/recuperar"
  ], ['/' => ['priority' => 1.0, 'changefreq' => 'daily']]); 
})->public();
Route::get("/llms.txt", function(){ SeoModule::llms([
    "title"    => "Mi Proyecto Web",
    "summary"  => "Aplicación web optimizada construida con Eber-Framework (Software propietario).",
    "details"  => "Este sitio proporciona herramientas de gestión y perfil de usuario.",
    'sections' => [
      'Recursos Externos' => [
        [
          "title"       => "Repositorio GitHub",
          "url"         => "https://github.com/eber110/Cuaderno",
          "description" => "Código fuente oficial."
        ]
      ]
    ]
  ])
;})->public();

// ==================== LEMON SQUEEZY PAYMENT GATEWAY ====================
use App\Controllers\LemonSqueezyControllers;

Route::get("/suscripcion", [LemonSqueezyControllers::class, "salesPage"]);
Route::get("/planes", [LemonSqueezyControllers::class, "salesPage"]);

Route::prefix("/lemon-squeezy")->group(function(){
  Route::get("/test", [LemonSqueezyControllers::class, "testApi"]);
  Route::get("/checkout", [LemonSqueezyControllers::class, "checkout"]);
  Route::post("/checkout", [LemonSqueezyControllers::class, "checkout"]);
  Route::withoutCsrf()->post("/webhook", [LemonSqueezyControllers::class, "webhook"]);
  Route::get("/success", [LemonSqueezyControllers::class, "success"]);
  Route::get("/cancel", [LemonSqueezyControllers::class, "cancel"]);
  Route::get("/init-db", function(){
    if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
      ResponseModule::error("Acceso denegado en producción", 403);
    }
    $res = \App\DatabaseComponent\LemonSqueezyTable::setupTables();
    header("Content-Type: application/json");
    echo json_encode($res, JSON_PRETTY_PRINT);
    exit;
  });
});

#este grupo de paginas son solo para el usuario logueado
Route::prefix("/panel/:user")->middleware([DashboardMiddleware::class])->group(function(){

  Route::get("/", [DashboardControllers::class, "panel"]);
  Route::get("/diseno", function(string $user) {
    $userClean = mb_strtolower($user, "UTF-8");
    return \Base\Module\ResponseModule::redirect("/panel/{$userClean}");
  });
  Route::post("/diseno", [DesignControllers::class, "configDesign"]);
  Route::get("/cloudinary-sign", [DesignControllers::class, "getCloudinarySignature"]);
  Route::post("/cloudinary-sign", [DesignControllers::class, "getCloudinarySignature"]);
  Route::get("/guardar", [DesignControllers::class, "saveDesign"]);
  Route::post("/guardar", [DesignControllers::class, "saveDesign"]);
  Route::get("/csrf-token", function(string $user) {
    return \Base\Module\ResponseModule::json([
      "csrf_token" => class_exists('\Base\Module\SecurityModule') ? \Base\Module\SecurityModule::getCsrfToken() : ''
    ]);
  });
  Route::get("/descartar", [DesignControllers::class, "discardDesign"]);
  Route::post("/descartar", [DesignControllers::class, "discardDesign"]);
  Route::get("/simular-datos", [\App\Controllers\StatisticsControllers::class, "generateTestData"]);
  Route::post("/simular-datos", [\App\Controllers\StatisticsControllers::class, "generateTestData"]);
  Route::get("/estadisticas", [\App\Controllers\StatisticsControllers::class, "loadStatsHtml"]);
  Route::post("/estadisticas", [\App\Controllers\StatisticsControllers::class, "loadStatsHtml"]);
  Route::get("/extraer-metadatos", [DesignControllers::class, "extractMetadataBackground"]);
  Route::post("/extraer-metadatos", [DesignControllers::class, "extractMetadataBackground"]);

});

#estas paginas no las puedo ver si estoy logueado (No las debe ver el usuario logueado)
Route::middleware([AuthMiddleware::class])->group(function(){

  //HomeControllers: pagina de entrada de la aplicación
  Route::get("/", [HomeControllers::class, "home"])->public();
  
  //LoginController: métodos de registro y validación de ingreso de usuarios
  Route::get("/ingresar", [LoginControllers::class, "login"]);
  Route::post("/ingresar", [LoginControllers::class, "processLogin"]);
  Route::get("/registrar", [LoginControllers::class, "register"]);
  Route::post("/registrar", [LoginControllers::class, "processRegister"]);
  #estas rutas chequean el usuario y el email para registrar los usuarios
  Route::post("/registrar/check-username", [LoginControllers::class, "checkUsername"]);
  Route::post("/registrar/check-email", [LoginControllers::class, "checkEmail"]);

  // Verificación de correo electrónico (1 clic) y recuperación de contraseña
  Route::get("/verificar-pendiente", [LoginControllers::class, "verifyPending"]);
  Route::post("/verificar-reenviar", [LoginControllers::class, "resendVerification"]);
  Route::get("/verificar-cuenta", [LoginControllers::class, "verifyEmail"]);
  Route::get("/recuperar", [LoginControllers::class, "forgotPassword"]);
  Route::post("/recuperar", [LoginControllers::class, "sendPasswordReset"]);
  Route::get("/restablecer", [LoginControllers::class, "resetPasswordForm"]);
  Route::post("/restablecer", [LoginControllers::class, "processResetPassword"]);

});

//LoginController: métodos de registro y validación de ingreso de usuarios
Route::get("/salir", [LoginControllers::class, "exitApp"]);
Route::post("/salir", [LoginControllers::class, "exitApp"]);

//Proxy global
Route::get("/proxy", function() {
    $requestUri = $_SERVER['REQUEST_URI'] ?? '';
    $url = '';
    $matches = [];
    
    // Extraer todo lo que viene después de 'url=' para evitar que parámetros como &t= de LinkedIn se pierdan 
    // si el frontend olvidó hacer encodeURIComponent().
    if (preg_match('/[?&]url=(.*)$/', $requestUri, $matches)) {
        $url = urldecode($matches[1]);
    } else {
        $url = $_GET['url'] ?? '';
    }

    if ($url) {
        \Base\Module\ProxyModule::proxyImage($url, ['licdn.com', 'linkedin.com', 'githubusercontent.com', 'ebersanchez.cl']);
    }
});

// UserControllers: Datos y página pública del perfil de usuario
Route::get("/:user", [UserControllers::class, "userPage"])->public();

Route::get("/op/image", function(){
  if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
    ResponseModule::error("No disponible en producción", 403);
  }
  // Optimizamos las imágenes de /App/Public/Img/ y las guardamos en /App/Public/Img/Optimized/ en formato WebP a un máximo de 50 KB
  $result = ImgProcessModule::optimizeDirectoryImages(
    ROOT_PATH . '/App/Public/Img/Custom/', 
    ROOT_PATH . '/App/Public/Img/Custom/', 
    40, 
    'webp', 
    false
  );
  header('Content-Type: application/json');
  echo json_encode($result, JSON_PRETTY_PRINT);
  exit;
});

Route::get("/op/check", function(){
  ResponseModule::error("Página no encontrada", 404);
});

Route::withoutCsrf()->post("/op/track-view", function(){
  header('Content-Type: application/json');
  $rawInput = file_get_contents('php://input');
  $decoded  = json_decode($rawInput, true);
  $input    = is_array($decoded) ? $decoded : ($_POST ?? []);

  $user     = trim($input['user'] ?? '');
  $referrer = trim($input['referrer'] ?? '');

  $success  = \App\Models\VisitModels::processVisit($user, ['referrer' => $referrer]);
  echo json_encode(['success' => $success]);
  exit;
})->public();

Route::withoutCsrf()->post("/op/track-click", function(){
  header('Content-Type: application/json');
  $rawInput = file_get_contents('php://input');
  $decoded  = json_decode($rawInput, true);
  $input    = is_array($decoded) ? $decoded : ($_POST ?? []);

  $user      = trim($input['user'] ?? '');
  $linkId    = trim($input['linkId'] ?? '');
  $isTrusted = isset($input['isTrusted']) ? (bool)$input['isTrusted'] : true;

  $success   = \App\Models\VisitModels::processClick($user, $linkId, [
    'is_trusted' => $isTrusted,
    'is_trap'    => !empty($input['isTrap'])
  ]);
  echo json_encode(['success' => $success]);
  exit;
})->public();

Route::withoutCsrf()->post("/op/active-viewers", function(){
  header('Content-Type: application/json');
  $rawInput = file_get_contents('php://input');
  $decoded  = json_decode($rawInput, true);
  $input    = is_array($decoded) ? $decoded : ($_POST ?? []);

  $user  = mb_strtolower(trim($input['user'] ?? $_GET['user'] ?? ''), 'UTF-8');
  $token = trim($input['token'] ?? $_GET['token'] ?? '');

  if (empty($user)) {
    echo json_encode(['success' => false, 'count' => 0]);
    exit;
  }

  if (empty($token)) {
    if (session_status() === PHP_SESSION_NONE) {
      @session_start();
    }
    $token = $_SESSION['viewer_token'] ?? null;
    if (empty($token)) {
      $token = bin2hex(random_bytes(16));
      $_SESSION['viewer_token'] = $token;
    }
  }

  $count = \App\Rsc\Helper\ActiveViewersHelper::registerHeartbeat($user, $token);
  echo json_encode(['success' => true, 'count' => $count, 'token' => $token]);
  exit;
})->public();

Route::get("/op/active-viewers", function(){
  header('Content-Type: application/json');
  $user  = mb_strtolower(trim($_GET['user'] ?? ''), 'UTF-8');
  $token = trim($_GET['token'] ?? '');

  if (empty($user)) {
    echo json_encode(['success' => false, 'count' => 0]);
    exit;
  }

  if (empty($token)) {
    if (session_status() === PHP_SESSION_NONE) {
      @session_start();
    }
    $token = $_SESSION['viewer_token'] ?? null;
    if (empty($token)) {
      $token = bin2hex(random_bytes(16));
      $_SESSION['viewer_token'] = $token;
    }
  }

  $count = \App\Rsc\Helper\ActiveViewersHelper::registerHeartbeat($user, $token);
  echo json_encode(['success' => true, 'count' => $count, 'token' => $token]);
  exit;
})->public();