# AGENTS.md — Proyecto nuevo (Eber Framework)

Guía de trabajo para agentes de IA y desarrolladores en **proyectos derivados del Eber Framework**. Léelo siempre antes de programar.

> El framework vive en `vendor/eber/framework/` (Core, Base, Resources, config). Todo el trabajo del día a día ocurre dentro de `App/`. Arquitectura **MVC estricta** en 3 capas: Controladores (lógica de negocio), Modelos (datos) y Vistas (presentación por módulo).

---

## 1. Stack y requisitos

| Tecnología | Detalle |
|---|---|
| **PHP** | 8.0+ (tipos unión, `str_starts_with`, typed properties; entorno 8.3) |
| **Base de datos** | MySQL / MariaDB / PostgreSQL (`DB_CONNECTION` en `.env`) |
| **JS** | Vanilla, ES Modules (`export function`), sin frameworks |
| **CSS** | Custom properties + utilidades atómicas propias + JIT (`composer min-script`) |
| **Servidor** | Apache/Nginx, entry point único `index.php` |

---

## 2. Estructura del proyecto

```
tu-proyecto/
├── index.php                  # Front controller (NO tocar)
├── composer.json              # Dependencia: eber/framework + scripts CLI
├── .env / .env.example        # Variables de entorno (NUNCA comitear .env)
├── providers.json             # Service Providers
├── jsConfig.json              # Config minificación JS
├── .htaccess                  # Rewrites + caché
│
├── App/                       # ⬅ TODO TU CÓDIGO VIVE AQUÍ
│   ├── Controllers/           # Lógica de negocio (HomeControllers.php, …)
│   ├── Models/                # Procesamiento y suministro de datos (UserModels.php, …)
│   ├── Requests/              # FormRequests declarativos (Base\Http\FormRequest)
│   ├── Database/              # Migrations/ y Seeders/ (Migrator / Seeder)
│   ├── Console/               # schedule.php (tareas programadas del Scheduler)
│   ├── Views/                 # Vista = carpeta por módulo + orquestador + subcarpetas de partes
│   │   └── Home/
│   │       ├── home.php       # Orquestador/base de la vista (estructura container y _part)
│   │       ├── Hero/hero.php  # Parte desacoplada enlazada con _part("Home.hero")
│   │       └── ...
│   ├── Segment/               # Piezas reutilizables entre vistas
│   │   ├── Form/              # _form("Login.login")
│   │   ├── Menu/              # _menu("Home.menuHome")
│   │   └── Template/          # _template("Footer.footerUser")
│   ├── Components/            # Componentes autocontenidos con sus datos
│   │   └── Menu/menuHomeComponent.php
│   ├── Middleware/            # Interceptores de peticiones (auth, permisos)
│   │   └── MiddlewareInterface/MiddlewareInterface.php
│   ├── Route/                 # web.php, test.php… (se cargan solos)
│   ├── Lang/                  # Diccionarios de traducción por idioma (es/, en/…)
│   ├── errorViews/            # Vistas de error (HandlerError.php)
│   ├── Providers/             # Service Providers del proyecto
│   ├── Config/                # config.php, seo.json, CookieConfiguration, TokenConfiguration…
│   ├── Safety/                # security_policy.json, routes_security.json, blocked_ips.json…
│   ├── Public/                # Css/, Js/ (proyecto), Min/ (generado), Img/, Uploads/
│   └── Rsc/                   # Fonts/, Helper/, Ico/, Library/ (recursos del proyecto y framework)
│
├── Bootstrap/App.php          # Ciclo de vida de providers (no tocar)
├── Database/                  # Bases de datos locales (analytics.sqlite, GeoLite2-City.mmdb, gitignored)
├── backups/                   # Respaldos remotos (db-pull) y backups locales de configuración (gitignored)
├── Cache/                     # Caché (gitignored)
├── Logs/                      # Logs de ejecución (gitignored)
├── Uploads/                   # Subidas (gitignored)
├── tests/                     # Pruebas Unit/ y Feature/ (bootstrap.php + Base\Testing\TestCase)
└── vendor/eber/framework/     # ⚠ EL FRAMEWORK: Core/, Base/, Resources/ — NO EDITAR
```

---

## 3. Arquitectura MVC estricta (LA REGLA DE ORO)

```
Request → Route (App/Route/) → Middlewares → Controlador → Modelos → Vista (base + partes + componentes)
```

### 3.1 Controladores (`App/Controllers/`) — SOLO lógica de negocio

- Extienden `Base\Control\Control`.
- Reciben la petición, orquestan el flujo, **llaman a los modelos** para obtener/procesar datos y responden (vista con `$this->view()`, vista limpia para AJAX/HTMX con `$this->viewClean()`, `$this->json()` o `$this->redirect()`).
- Soporte para layouts globales en vistas: `$this->view('Home.home', $data, 'layouts.main')`.
- **Prohibido**: SQL directo, consultas al Builder y HTML. Eso es de Modelos y Vistas.
- Nomenclatura: `<Vista>Controllers.php` (plural) → `HomeControllers.php`, `LoginControllers.php`.
- Métodos: una acción por método, `camelCase`.

```php
<?php

namespace App\Controllers;

use Base\Control\Control;

class HomeControllers extends Control
{
  public function home()
  {
    $posts = HomeModels::getRecentPosts(6);
    return $this->view("Home.home", ["posts" => $posts]);
  }
}
```

### 3.2 Modelos (`App/Models/`) — procesamiento y suministro de datos

- Procesan datos, consultan BD y **sirven los datos** a controladores, middlewares y componentes.
- Extienden `Base\Builder\Builder` y definen `protected $table`.
- Nomenclatura: `<Dominio>Models.php` → `UserModels.php`, `VisitModels.php`.
- Métodos estáticos para consultas de solo lectura; instancia para operaciones con `$table`.

```php
<?php

namespace App\Models;

use Base\Builder\Builder;

class HomeModels extends Builder
{
  protected $table = "posts";
  protected array $fillable = [];

  /**
   * Obtiene los posts recientes publicados.
   *
   * @param int $limit Cantidad máxima de posts.
   * @return array Lista de posts.
   */
  public static function getRecentPosts(int $limit = 6): array
  {
    return (new self())->select()->where("state", "published")
      ->orderBy("created_at", "DESC")->limit($limit)->get();
  }
}
```

### 3.3 Vistas (`App/Views/`) — una carpeta por vista (Orquestador + Partes)

Toda vista del sistema se organiza dentro de su propia carpeta modular. En esta carpeta residen **el orquestador principal de la vista** y **todas las subcarpetas de partes** que la componen.

**Estructura estándar de una vista:**

```
App/Views/
└── <ModuloVista>/              # Carpeta principal de la vista (PascalCase)
    ├── <moduloVista>.php       # ⭐ ORQUESTADOR: plantilla base que conecta las partes
    ├── <ParteUno>/             # Subcarpeta por parte (PascalCase)
    │   └── <parteUno>.php      # Parte autocontenida (archivo en camelCase)
    ├── <ParteDos>/             # Subcarpeta de otra parte (PascalCase)
    │   └── <parteDos>.php      # Parte autocontenida (archivo en camelCase)
    └── ...
```

#### 3.3.1 El Orquestador (`<moduloVista>.php`) — control y estructura
- Vive en la raíz de la carpeta de la vista (ej. `home.php`, `statisticsPanel.php`, `statisticsLink.php`).
- **Función única de orquestación**: Define la estructura envolvente (`div.container`, grids o columnas flexibles), estandariza anchos responsivos (`container-xl-mid`, `container-sml`, `wpx890`, etc.), e incluye las partes en orden mediante `_part()`.
- **Lógica de control y visibilidad**: Si se desea mover de posición un bloque, ocultar una sección según permisos/planes o alternar variantes, **esa lógica se define exclusivamente en el orquestador**, manteniendo los archivos de partes limpios y desacoplados.
- **Prohibido**: Escribir HTML monolítico de bloques enteros o lógica de cálculo de gráficos dentro del orquestador. Cada widget o sección debe separarse en su propia parte.

#### 3.3.2 Las Partes (`<Parte>/<parte>.php`) — piezas autocontenidas y reutilizables
- Se guardan en una **subcarpeta en PascalCase** con su **archivo en camelCase** dentro de la carpeta de la vista (ej. `Hero/hero.php`, `MonthlyViews/monthlyViews.php`, `RecentVisitors/recentVisitors.php`, `Cto/cto.php`).
- **Autocontenidas**: Cada parte se encarga de su propia preparación de datos, lógica visual interna (ej. vista Premium vs Free teaser, estados vacíos) y su renderizado HTML/SVG.
- **Reutilizables**: Al estar desacopladas del orquestador, cualquier parte queda disponible para utilizarse como widget en cualquier otra vista o sección del sistema (por ejemplo, invocándola con `_part("Dashboard.recentVisitors", $data)`).
- **Inclusión con `_part()`**: Se enlazan desde el orquestador con `_part("Modulo.nombreParte", $data)`. El framework resuelve recursivamente la ruta dentro del módulo. Reciben datos explícitos pasados en el segundo parámetro y también tienen acceso a variables globales de la vista vía `ViewData`.

#### 3.3.3 Ejemplo práctico: Vista General vs Dashboard Modular

**Ejemplo 1: Vista de Página (`Home/`):**
```
App/Views/
└── Home/
    ├── home.php                 # Orquestador container
    ├── Hero/
    │   └── hero.php             # Parte con slider o titular
    ├── Description/
    │   └── description.php      # Parte informativa
    └── Product/
        └── product.php          # Parte catálogo de productos
```

```php
<?php
  /** @var array $posts */
?>
<div class="container container-xl-mid container-sml flex-column gap20 w100">
  <?php
    _component("Menu.menuHome");
    _part("Home.hero", ["posts" => $posts]);
    _part("Home.description");
    _part("Home.product");
  ?>
</div>
```

**Ejemplo 2: Panel Complejo o Dashboard (`Dashboard/StatisticsPanel/`):**
```
App/Views/Dashboard/StatisticsPanel/
├── statisticsPanel.php          # ⭐ Orquestador general
├── MonthlyViews/
│   └── monthlyViews.php         # Widget gráfico de visitas mensuales
├── RecentVisitors/
│   └── recentVisitors.php       # Widget lista de visitantes
├── GeoRanking/
│   └── geoRanking.php           # Widget gráfico de geolocalización
├── TrafficSources/
│   └── trafficSources.php       # Widget gráfico de fuentes de tráfico
└── Heatmap/
    └── heatmap.php              # Widget matriz horaria 5x7
```

```php
<div class="flex-column gap25 w100 texto">
  <!-- Cabecera general -->
  <?php _part("Dashboard.monthlyViews", ["monthly" => $monthlyViews]); ?>
  <?php _part("Dashboard.recentVisitors", ["visitors" => $visitors, "isPremium" => $isPremium]); ?>
  <?php _part("Dashboard.geoRanking", ["geo" => $geo, "isPremium" => $isPremium]); ?>
  <?php _part("Dashboard.trafficSources", ["referrers" => $referrers, "isPremium" => $isPremium]); ?>
  <?php _part("Dashboard.heatmap", ["heatmap" => $heatmap, "isPremium" => $isPremium]); ?>
</div>
```

**Helpers de vistas disponibles** (autoload de `Base/Helpers/Part.php`):

| Función | Uso |
|---|---|
| `_part("Home.hero", $data)` | Incluye una parte de `App/Views/` |
| `_form("Login.login")` | Incluye un formulario de `App/Segment/Form/` |
| `_menu("Home.menuHome")` | Incluye un menú de `App/Segment/Menu/` |
| `_template("Footer.footerUser")` | Incluye un template de `App/Segment/Template/` |
| `_component("Menu.menuHome")` | Renderiza un componente autocontenido |
| `_chart("arcMeter", $params)` | Renderiza un gráfico SVG puro de GraphicsModule |
| `_each("Home.postCard", $posts, "post")` | Repite la parte por cada item (da `$post`, `$index`, `$first`, `$last`…) |
| `_if($condicion, "Home.banner")` | Incluye la parte solo si se cumple la condición |
| `_partToString(...)` / `_componentToString(...)` | Version que retorna string en vez de imprimir |
| `e()` / `ee()` | Escape HTML anti-XSS |
| `eUrl()` / `csrf_field()` | Sanitiza URLs anti-Open Redirect / campo oculto CSRF en formularios |
| `nd($number, $decimals = 2, $thousands = true)` | Formatea número con COMA decimal (`1.250,50`) (`Base/Helpers/Number.php`) |
| `ndp($number, $decimals = 2, $thousands = true)` | Formatea número con PUNTO decimal (`1,250.50`) (`Base/Helpers/Number.php`) |
| `__('grupo.clave', $replace)` / `t(...)` | Traduce texto con interpolación `:param` escapada (`Base/Helpers/Lang.php`) |
| `__n('grupo.clave', $count, $replace)` | Traduce texto con pluralización (`Base/Helpers/Lang.php`) |
| `__raw('grupo.clave', $replace)` | Traduce texto permitiendo HTML seguro del diccionario (`Base/Helpers/Lang.php`) |
| `locale()` / `langUrl('en')` | Idioma activo actual / URL equivalente en otro idioma (`Base/Helpers/Lang.php`) |

### 3.4 Componentes (`App/Components/`) — piezas de código con sus datos

- Piezas autocontenidas que **se alimentan solas** (de modelos, sesión o parámetros) sin depender del controlador.
- Cada componente = clase estática con `data()` + una vista que lo renderiza.
- Nomenclatura: `App/Components/<Carpeta>/<Nombre>Component.php` → clase `NombreComponent`.
- Uso en cualquier vista: `_component("Menu.menuHome")` o `_component("UserPreview.userPreview", $id)` (si pasas un escalar se convierte en `['id' => $id]`).

```php
<?php

namespace App\Components\Menu;

use Base\Module\Session;

class menuHomeComponent
{
  /**
   * Datos del componente.
   *
   * @param string $view Ruta de la vista a renderizar.
   * @param string $viewType Tipo: part|form|menu|template.
   * @param array $params Parámetros recibidos desde _component().
   * @return array Datos para la vista.
   */
  public static function data($view = "Home.menuHome", $viewType = "menu", $params = [])
  {
    return [
      "connect"  => Session::session_active(),
      "username" => Session::session_data("username"),
    ];
  }
}
```

### 3.5 Middlewares (`App/Middleware/`) — interceptores de peticiones

- Interceptan la petición antes del controlador: auth, permisos, visitas, validaciones.
- Implementan `App\Middleware\MiddlewareInterface\MiddlewareInterface` (`handle($requestData, callable $next)`).
- **Se alimentan de los modelos** para validar reglas de negocio; nunca consultan BD directo.
- Si la petición no pasa, responden con `ResponseModule::redirect(...)`; si pasa, devuelven `$next($requestData)`.

```php
<?php

namespace App\Middleware;

use App\Middleware\MiddlewareInterface\MiddlewareInterface;
use App\Models\UserModels;
use Base\Module\ResponseModule;
use Base\Module\Session;

class DashboardMiddleware implements MiddlewareInterface
{
  public function handle($requestData, callable $next)
  {
    if (!Session::session_active()) {
      return ResponseModule::redirect("/ingresar");
    }

    $user = Session::session_data("username");
    if (!UserModels::canAccessDashboard($user, $urlUser)) {
      return ResponseModule::redirect("/panel/" . $user, "Sin permisos.", 1);
    }

    return $next($requestData);
  }
}
```

### 3.6 Rutas (`App/Route/web.php`)

- Se cargan solas (recursivo con `RouteLoader`), sin registrarlas en ningún lado.
- Usa grupos con `prefix()` y `middleware()` para agrupar permisos, y `->public()` (o `Route::public()->group(...)`) en rutas públicas para habilitar `bfcache` y evitar sesiones PHP innecesarias a visitantes anónimos (`->public(csrf: true)` si la vista pública usa formularios/AJAX CSRF).

```php
<?php

use Core\Route;
use App\Controllers\HomeControllers;
use App\Controllers\Dashboard\DashboardControllers;
use App\Middleware\AuthMiddleware;
use App\Middleware\DashboardMiddleware;

// Grupo con prefijo y middleware (solo usuarios logueados con permiso)
Route::prefix("/panel/:user")->middleware([DashboardMiddleware::class])->group(function () {
  Route::get("/", [DashboardControllers::class, "panel"]);
});

// Grupo con middleware (no visible si estás logueado)
Route::middleware([AuthMiddleware::class])->group(function () {
  Route::get("/", [HomeControllers::class, "home"]);
  Route::get("/ingresar", [LoginControllers::class, "login"]);
  Route::post("/ingresar", [LoginControllers::class, "processLogin"]);
});
```

---

## 4. Módulos del framework más usados (`Base\Module\`)

| Módulo | Uso |
|---|---|
| `Session` | `session_active()`, `session_data()`, `create_user_session()`, `role()`, `admin()` |
| `AuthModule` | `attempt()`, `login()`, `check()`, `user()`, `logout()`, `hashPassword()`, `verifyPassword()` |
| `GeoLocation` | `resolve()`, `getCountry()`, `getCity()` — híbrido MaxMind local + fallback API |
| `ResponseModule` | `redirect()`, respuestas JSON, `sendContent()` |
| `SeoModule` | `setTitle()`, `setMetaDescription()`, `setOpenGraph()`, `schemaJson()`, `personSchema()`, `sitemap()`, `robots()` |
| `HttpPostModule` | Entrada de `$_GET`/`$_POST` sanitizada (nunca superglobales directas) |
| `Builder` | `Base\Builder\Builder` — query builder fluido anti-inyección |
| `ImgProcessModule` | Procesamiento/compresión de imágenes |
| `ValidatorModule` | Validación de datos |
| `DateTimeModule` | Fechas y "time ago" |
| `TextModule` | Utilidades de texto |
| `GraphicsModule` | `configStyle()`, `arcMeter()`, `stackedTones()`, `tileTreemap()`, `hybridSpline()`, `pillPillars()` — gráficos SVG puros con OKLCH y 400ms |
| `LangModule` | `get()`, `choice()`, `detect()`, `setLocale()`, `getLocale()`, `localizedUrl()` — internacionalización (i18n) |

### Nuevas APIs DX, Validación, Migraciones, Colas y Testing

- **Entrada JSON y sesión flash (`Control`, `Session`):**
  - En controladores: `$payload = $this->jsonInput();` lee y decodifica JSON de forma acotada y segura (`null` si es inválido o vacío).
  - Mensajes flash de un solo uso y repoblación de formularios: `Session::flash("success", "Guardado")`, `Session::flash("success")`, `Session::flashOld($_POST)` y `Session::old("email", "")`.
- **Rutas nombradas y REST API (`Core\Route`, helper `route()`):**
  - `Route::get("/usuarios/:id", [UserControllers::class, "show"])->name("users.show");` y `route("users.show", ["id" => 7])`.
  - `Route::apiResource("items", ItemControllers::class)` registra rutas REST JSON; usar `Route::withoutCsrf()` en endpoints API/webhooks autenticados por token o firma.
- **Validación declarativa y `FormRequest`:**
  - `ValidatorModule::validate($data, ["email" => "required|email", "age" => "integer|min:18"])` retorna `['valid', 'errors', 'validated']`.
  - Subclases de `Base\Http\FormRequest` definen `authorize()`, `rules()`, `messages()` y exponen `$request->validate($data)` / `$request->validated()`.
- **Migraciones, Colas y Scheduler (`Base\Database\`, `Base\Console\`):**
  - `Base\Database\Migrator` administra `_migrations` (`frame migrate`, `frame migrate:rollback`, `frame migrate:status`, `frame db:seed`).
  - `Base\Database\Queue` encola y procesa trabajos en `_jobs`/`_failed_jobs` (`push()`, `pop()`, `work()`, `failed()`, `retryFailed()`; CLI `frame queue:work`).
  - `Base\Console\Scheduler` planifica tareas (`command()`, `call()`, `everyMinute()`, `hourly()`, `daily()`, `runDue()`; CLI `frame schedule:run`).
- **Middlewares API y Pruebas (`Base\Middleware\`, `Base\Testing\TestCase`):**
  - `Base\Middleware\BearerAuthMiddleware` valida `Authorization: Bearer <jwt>` con `TokenModule::validateJWT()` (401 JSON si falla) y expone `BearerAuthMiddleware::user()`.
  - `Base\Middleware\RateLimitMiddleware` aplica límite de peticiones por IP con `SecurityModule::resolveClientIp()` (429 JSON + `Retry-After`).
  - `Base\Testing\TestCase` permite pruebas in-process (`get()`, `post()`, `put()`, `delete()`, `withHeaders()`, `withToken()`, `actingAs()`, `assertStatus()`, `assertJsonPath()`, `assertContains()`; CLI `frame test`).

### Frame Studio (`/_frame/studio`)

Panel visual de desarrollo integrado en el framework (accesible solo en entorno local/dev desde `127.0.0.1` / `::1` vía `/_frame/studio` o `frame theme:studio`; deshabilitado y excluido automáticamente en producción). Incluye módulos visuales para: **Workflow Guiado** (verificación de prerrequisitos y acciones 1-click), **Theme & UI Studio** (colores, fuentes, iconos, gráficos e inputs), **JS Modules** (catálogo, autodetección en vistas y `jsConfig.json`), **Config & Vault** (`.env` local/producción, llaves, test PDO, compilación AEAD y backups locales de configuración por 30 días con rollback), **Seguridad** (`SecurityPolicy`, bloqueo de IPs/rutas, anti-scraping y páginas de error HTTP personalizadas), **SEO** (`App/Config/seo.json`, herencia en controladores con `$this->seo()`, `/robots.txt` y `/sitemap.xml` automáticos), **Logs** en vivo, **Sesiones/Tokens** y **Deploy**.

---

## 5. Comandos CLI (Frame CLI y Composer)

Los comandos se pueden ejecutar directamente desde cualquier terminal de PowerShell o CMD usando `frame <comando>`, o a través de scripts de Composer:

```bash
# Desarrollo, Rutas y Optimización
frame serve [--port=8000]            # Inicia el servidor local de desarrollo PHP (composer serve)
frame watch [--interval=1]           # Observa cambios en vistas/assets y recompila con MinJsCss (composer watch)
frame routes:list [--json]           # Lista las rutas registradas en App/Route/ (composer routes:list)
frame cache:clear                    # Limpia Cache/Views/*, routes.php, assets-manifest.php y OPcache (composer cache:clear)
frame theme:build [--force]          # Compila theme.json a _configTheme.css (composer theme:build)
frame theme:studio [--port=8000]     # Muestra URL de acceso a Frame Studio /_frame/studio (composer theme:studio)
frame min                            # JIT + minificación CSS/JS → App/Public/Min + jit-compiled.css (composer min-script)
frame link                           # Vincula o actualiza la ruta del framework en composer.json (composer link)
frame image:convert                  # Conversor de imágenes (composer convert-image)

# Despliegue y Empaquetado
frame package                                     # Genera ZIP ligero inicial con Vault AEAD (composer package)
frame deploy [--all] [--config] [--rotate-key]    # Despliega cambios (y opcionalmente Vault) vía HTTP (composer deploy)
frame config:build [--rotate-key]                 # Compila configuración de producción y Vault AEAD (composer config:build)

# Operaciones Remotas (Producción)
frame remote:health                               # Diagnóstico remoto (PHP, extensiones, disco, SQLite y GeoIP)
frame remote:geoip [--file=ruta]                  # Descarga/sube GeoLite2-City.mmdb por fragmentos con SHA-256
frame remote:db-info                              # Lista tablas, filas y modo journal de SQLite en producción
frame remote:db-pull [--out=ruta]                 # Descarga snapshot consistente (VACUUM INTO) a backups/
frame remote:db-truncate [--tables=t1,t2]         # Respalda y trunca tablas SQLite reiniciando AUTOINCREMENT a 1
frame remote:cache-clear                          # Limpia Cache/Views/* e invalida OPcache en producción
frame remote:logs [archivo] [lineas]              # Lista logs o muestra últimas N líneas dentro de Logs/
frame remote:logs-clear [archivo]                 # Vacía archivos en Logs/ conservando subcarpetas
frame remote:sync-receiver                        # Regenera deploy.php local conservando DEPLOY_TOKEN

# Fuentes Tipográficas
frame font:install                   # Instalar fuentes woff2/ttf/otf (composer install-font)
frame font:reset                     # Gestor/reset de fuentes instaladas (composer reset-font)

# Base de Datos, Colas y Tareas
frame db:mysql                       # Inicializar tablas BD MySQL (composer create-table-mysql)
frame db:pgsql                       # Inicializar tablas BD PostgreSQL (composer create-table-pgsql)
frame migrate                        # Ejecuta migraciones pendientes en App/Database/Migrations/
frame migrate:rollback [--steps=1]   # Revierte el último lote de migraciones
frame migrate:status                 # Muestra el estado de migraciones ejecutadas/pendientes
frame db:seed [SeederClass]          # Ejecuta seeders en App/Database/Seeders/
frame queue:work [--queue=default]   # Procesa trabajos pendientes de la cola (_jobs)
frame schedule:run                   # Ejecuta tareas vencidas definidas en App/Console/schedule.php
frame test [--filter=patron]         # Ejecuta suites de pruebas (run_tests.php, Unit y Feature)

# Seguridad y Servicios
frame routes:scan                    # Escanear y cachear mapa de rutas (composer scan-routes)
frame security:audit [--json] [--strict] # Auditar versión PHP, php.ini y código fuente (composer security:audit)
frame geoip:update                   # Descargar GeoLite2 actualizado (composer update-geoip)
frame key:rotate [--seed] [--token] [--master-key]  # Rotar claves SEED, DEPLOY_TOKEN y/o clave maestra del Vault (composer key:rotate)

# Generadores CLI rápidos (make):
frame make:controller <Nombre> [--resource|--api] # Crea controlador en App/Controllers/ (composer make:controller)
frame make:model <Nombre>            # Crea modelo en App/Models/ (soporta subcarpetas, ej. Admin/User) (composer make:model)
frame make:component <Carpeta/Nombre> # Crea componente en App/Components/<Carpeta>/<Nombre>Component.php (composer make:component)
frame make:middleware <Nombre>       # Crea middleware en App/Middleware/ implementando MiddlewareInterface (composer make:middleware)
frame make:migration <nombre>        # Crea migración en App/Database/Migrations/ (composer make:migration)
frame make:seeder <Nombre>           # Crea seeder en App/Database/Seeders/ (composer make:seeder)

# Internacionalización (i18n):
frame lang:make <locale> [--auto]    # Crea idioma nuevo desde el base; --auto traduce con Gemini (composer lang:make)
frame lang:check                     # Audita claves faltantes/sobrantes y :placeholders (composer lang:check)
frame lang:scan                      # Escanea vistas buscando textos sin traducir o claves huérfanas (composer lang:scan)
frame lang:export [archivo]          # Exporta diccionarios a JSON/CSV (composer lang:export)
frame lang:import <archivo>          # Importa traducciones desde JSON/CSV (composer lang:import)
```

⚠ Tras cambiar CSS/JS siempre ejecutar `frame min` (o `composer min-script`).

---

## 6. Reglas críticas

1. **NUNCA escribir código en el framework (`vendor/eber/framework/`)**: Todos los módulos, helpers, modelos y utilidades adicionales del proyecto deben residir dentro de `App/` (como en `/App/Rsc/Helper/`). Si se requiere una funcionalidad o módulo a nivel de framework, **NUNCA debes modificar `vendor/eber/framework/` directamente**; debes **SOLICITARLO AL USUARIO** para que sea escrito directamente en el repositorio del framework y luego poder utilizarlo.
2. **MVC estricto:** controladores sin SQL ni HTML, modelos sin HTML, vistas sin lógica de negocio.
3. **Iconos:** `svg("nombre-icono", "clases")` lee de `App/Rsc/Ico/` (copiado del framework). Para un icono nuevo: añadirlo en el framework (`Resources/Ico`) y copiarlo a `App/Rsc/Ico/`.
4. **No editar generados:** `App/Public/Min/*`, `App/Public/Css/jit-compiled.css`, `App/Config/preloadFonts.json` → se regeneran con `composer min-script`.
5. **`.env` nunca se commitea** (gitignored). Usar `.env.example` como plantilla.
6. **Constantes:** usar las de `config.php` del framework (`ROUTE_VIEW`, `ROUTE_ICO`, `TIME_DAY`, `URL_IMG`, `NAME_SITE`, `DOMAIN`…), nunca rutas literales.
7. **Seguridad:** no usar valores de `$_ENV`/`$_SERVER`/`$_GET`/`$_POST` sin sanitizar. El Builder valida identificadores y usa *prepared statements*; **prohibido concatenar SQL o pasar `$_POST`/`$requestData` crudo a `Builder::create()` / `update()`** (filtrar campos explícitamente o definir `$model->fillable([...])`).
8. **Tablas nuevas (Zero-Config):** por defecto no requiere registrar tablas en listas fijas; valida sintaxis de identificador SQL seguro contra inyección. Si se define `ALLOWED_TABLES` con un array no vacío en `config.php`, opera en modo whitelist estricto opt-in.
9. **Escribir en español** (código, docblocks, commits y docs).
10. **Seguridad contra IDOR e inyección:** Prohibido terminantemente usar `extract()` sobre datos de usuario o arrays de parámetros de peticiones. Leer explícitamente cada campo.
11. **Escapado obligatorio en vistas (Anti-XSS):** Toda salida dinámica en plantillas o vistas debe escaparse: `e()` para texto HTML, `eUrl()` para URLs en `href` o `src`, y `safeCssColor()` para valores de color en estilos CSS en línea o bloques `<style>`. No confiar en `TAGS_VALID_TEXT_INPUT` (desactivado por defecto); para HTML enriquecido usar `SecurityModule::sanitizeRichHtml()`.
12. **Protección CSRF y métodos seguros:** Todas las operaciones mutables (`POST`, `PUT`, `PATCH`, `DELETE`) validan CSRF automáticamente vía `Base\Middleware\CsrfMiddleware` cuando `CSRF_PROTECTION="true"`. Usar `csrf_field()` en formularios HTML, `<meta name="csrf-token">` / `X-CSRF-TOKEN` en `fetch()`, y reservar `Route::withoutCsrf()->post(...)` exclusivamente para webhooks externos verificados criptográficamente (HMAC).
13. **Despliegue y Proxy en Producción:** Establecer `APP_ENV="production"` (cualquier valor vacío o desconocido actúa *fail-closed* como producción), definir `FORCE_DOMAIN` o `ALLOWED_HOSTS` (anti Host-Header Poisoning), configurar `TRUSTED_PROXIES` (IPs/CIDRs) detrás de Cloudflare/Nginx/ALB, y replicar reglas de bloqueo si se usa Nginx (`vendor/eber/framework/Docs/DEPLOY_NGINX.md`).
14. **Internacionalización (i18n):** Todo texto visible en vistas debe pasar por `__('grupo.clave')` (o `t()` / `__n()`) centralizando los diccionarios en `App/Lang/{locale}/`.
15. **Module-First Policy:** Antes de implementar lógica transversal (HTTP/cURL, `.env`, JSON input, IP/HTTPS/tokens, PDO, logs, caché, slugs, GeoIP) en `App/Rsc/Helper/`, controladores o modelos, revisar primero `vendor/eber/framework/Base/Module/` y `Base/Helpers/` para reutilizar el módulo existente (y si falta un parámetro o método del framework, solicitar su extensión al usuario en lugar de duplicar lógica, respetando la Regla #1).

---

## 7. Convenciones de código

### PHP
- Namespaces: `App\Controllers\`, `App\Models\`, `App\Middleware\`, `App\Components\` (PSR-4).
- Clases `PascalCase` (`HomeControllers`, `UserModels`), métodos `camelCase` con visibilidad explícita.
- **Indentación de 2 espacios**, comillas dobles, sin cerrar etiqueta `?>`.
- **Docblocks PHPDoc en español** con `@param` y `@return` en cada método público.
- Type hints + return types (PHP 8): `public static function getRecentPosts(int $limit = 6): array`.
- Modelos extienden `Builder` con `protected $table`; consultas solo con el query builder.

### JavaScript
- Vanilla, ES Modules: `export function nombre() { ... }`.
- **JSDoc en español** (`@function`, `@description`, `@example`, `@css`, `@requires`, `@returns`).
- JS del proyecto en `App/Public/Js/` (se minifica a `Min/Js`).
- Sin dependencias; si necesitas GSAP está en `App/Rsc/Library/Gsap`.

### CSS
- Utilidades atómicas propias (`center`, `flex-row`, `gap10`, `w50`, `x25`, `bold600`, `br50`, `back8`, `color2`…) → compiladas por JIT a `jit-compiled.css`.
- **`container`, `container-xl-mid`, `container-sml`** → estandarizan el ancho de cada vista en sus breakpoints (usar en la base de cada vista).
- Variables de tema en `App/Public/Css/_configTheme.css` (`--back-color`, `--text-primary`, `--success`…); tema oscuro en `[data-theme="dark"]`.

---

## 8. Flujo de trabajo habitual

1. **Ruta** en `App/Route/web.php` (con middleware si aplica).
2. **Controlador**: valida la petición, llama al modelo, decide la respuesta.
3. **Modelo**: procesa y sirve los datos.
4. **Vista**: carpeta en `App/Views/<Vista>/`, orquestador `<vista>.php` con layout/container y partes desacopladas en subcarpetas (`<Parte>/<parte>.php`) enlazadas con `_part()`; piezas reutilizables globales a `App/Segment/` y componentes autocontenidos a `App/Components/`.
5. **SEO/Metas** con `SeoModule` en el controlador.
6. **JS/CSS**: después de cambios, `composer min-script`.

---

## 9. Commits: Conventional Commits

Prefijo + español (o inglés si queda más claro), en pasado/imperativo:

| Prefijo | Uso |
|---|---|
| `feat:` | Nueva funcionalidad |
| `fix:` | Corrección de bug |
| `perf:` | Optimización de rendimiento |
| `refactor:` | Refactor sin cambio de comportamiento |
| `docs:` | Documentación |
| `style:` | Formato (sin cambio de lógica) |
| `test:` | Pruebas |

Ejemplo: `feat(home): agregar hero con datos de HomeModels`, `fix(middleware): redirigir panel sin permisos`.

---

## 10. Antipatrones a evitar

- ❌ SQL directo o `$_GET`/`$_POST` crudos en controladores — usar modelos y `HttpPostModule`.
- ❌ Usar `extract()` sobre inputs o arrays de parámetros provenientes del usuario.
- ❌ Salidas dinámicas en vistas sin escapar (`e()`, `eUrl()`).
- ❌ Operaciones mutables o logout mediante `GET` sin token CSRF.
- ❌ Lógica de negocio o consultas dentro de vistas o componentes — van a modelos.
- ❌ Vistas monolíticas: incrustar múltiples gráficos, widgets o bloques HTML directamente en el orquestador en lugar de separarlos en su propia subcarpeta y archivo de parte (`_part`).
- ❌ Duplicar piezas entre vistas — mover a `App/Segment/` o componente.
- ❌ Añadir frameworks/libs frontend sin avisar.
- ❌ Comitear `.env`, `Logs/`, `Cache/`, `App/Public/Min/`, mmdb.
- ❌ Escribir o editar código en los archivos del framework (`vendor/eber/framework/`). Si se necesita un módulo del framework, solicitarlo al usuario para que se escriba en el repositorio del framework primero.
- ❌ Concatenar fragmentos traducidos (`__('a') . ' ' . $x . ' ' . __('b')`) en vez de usar interpolación `__('frase', ['x' => $x])` (el orden gramatical cambia por idioma).