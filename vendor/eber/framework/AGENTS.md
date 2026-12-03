# AGENTS.md — Eber Framework

Guía de trabajo para agentes de IA y desarrolladores. **Léelo siempre antes de programar.**

> Framework PHP moderno para sitios web dinámicos y de alto rendimiento. Arquitectura MVC en 3 capas (`Core` / `Base` / `App`), sin dependencias frontend (JS/CSS vanilla) y con sistema de minificación + JIT propios.

---

## 1. Stack y requisitos

| Tecnología | Detalle |
|---|---|
| **PHP** | 8.0+ (el código usa tipos unión `array|callable|string`, `str_starts_with`…; entorno 8.3) |
| **Base de datos** | MySQL / MariaDB / PostgreSQL / SQLite (Driver vía `DB_CONNECTION` en `.env`) |
| **JS** | Vanilla, ES Modules (`export function`), sin frameworks |
| **CSS** | CSS custom properties + utilidades atómicas propias + JIT/compilación |
| **Composer** | Autoload PSR-4 + scripts CLI |
| **Servidor** | Apache/Nginx, entry point único `index.php` |

---

## 2. Estructura del proyecto

```
frame/                         # Repositorio del framework (también es un proyecto demo)
├── index.php                  # Front controller (NO mover; único entry point)
├── config.php                 # Constantes globales del framework (define ROUTE_*, URL_*, TIME_*)
├── composer.json              # Dependencias + scripts CLI
├── providers.json             # Lista de Service Providers
├── jsConfig.json              # Config de minificación JS (priority/exclude/defer/async)
├── .env / .env.example        # Variables de entorno (NUNCA comitear .env)
│
├── Core/                      # Núcleo (PSR-4: Core\)
│   ├── Route.php              # Router. API estática: Route::get/post/put/patch/delete
│   ├── Conexion.php           # Conexión BD (PDO Singleton, getPdo, pdo_conexion)
│   ├── ErrorHandler.php       # Renderiza vistas de error (ROUTE_ERROR_VIEW)
│   └── ConfigLoader/          # LoadViewStyle, LoadStyle, ProviderLoader, RouteLoader
│
├── Base/                      # Framework (PSR-4: Base\)
│   ├── Control/Control.php    # Controlador base (view(), viewClean(), json(), redirect(), etc.)
│   ├── Builder/Builder.php    # Query Builder MySQL/PostgreSQL (composición sobre PDO, anti-inyección)
│   ├── Module/                # 36 módulos reutilizables (AuthModule, GeoLocation, etc.) + Security/
│   ├── LibraryCssJit/         # Reglas JIT CSS (JitRule interface + reglas)
│   ├── Helpers/               # Part.php (vistas), Svg.php (svg()), Number.php (nd, ndp), Lang.php (__(), t(), __n(), locale(), langUrl())
│   ├── Cookie/                # CookieConfiguration
│   ├── Error/HandlerError.php # Plantilla de error (se copia a App/errorViews/)
│   ├── Providers/ServiceProvider.php  # Clase base de providers
│   ├── ScriptComposer/        # Scripts CLI (InitAppStructure, MakeCli, etc.) → ver §5
│   └── Studio/                # Frame Studio (/_frame/studio, solo dev/local; excluido en producción)
│
├── App/                       # CAPA DE APLICACIÓN (lo que cambia por proyecto)
│   ├── Controllers/           # Controladores del proyecto
│   ├── Models/                # Modelos
│   ├── Views/                 # Vistas (dummy_w.php ejemplo)
│   ├── Lang/                  # Diccionarios de traducción por idioma (es/, en/…)
│   ├── errorViews/            # Vistas de error (HandlerError.php)
│   ├── Route/                 # <- DEFINICIÓN DE RUTAS del proyecto
│   ├── Middleware/            # (con subcapa MiddlewareInterface/)
│   ├── Segment/               # Components reutilizables: Form/, Menu/, Template/
│   ├── Providers/             # Service Providers del proyecto
│   ├── Config/config.php      # Config hereda del framework (App/Config/config.php)
│   ├── Public/                # Assets finales del proyecto
│   │   ├── Css/               # theme.css, _configTheme.css (+ generados jit/compilado)
│   │   ├── Js/               # JS propio del proyecto (se minifica a Min/Js)
│   │   └── Min/               # ⚠ GENERADO por min-script (gitignored)
│   └── Rsc/                   # Recursos del proyecto y framework (Fonts, Helper, Ico, Library)
│       ├── Fonts/             # Fuentes tipográficas del proyecto
│       ├── Helper/            # Helpers y utilidades personalizadas de la aplicación
│       ├── Ico/               # Iconos SVG runtime (svg() los lee de aquí)
│       └── Library/           # Librerías (Gsap/…; carga config en App/Config/loadLibraryJsConfiguration.php)
│
├── Resources/                # FUENTE canónica de assets y configuración inicial ⚠ NO BORRAR
│   ├── Config/                # Configuraciones base (config, Cookie, Cors, Token, Lang, loadLibraryJs) → App/Config/
│   ├── Lang/                  # Diccionarios base de traducción (es/, en/) → App/Lang/
│   ├── Middleware/            # MiddlewareInterface y LocaleMiddleware base → App/Middleware/
│   ├── Public/Css/            # Tema base (_configTheme.css, theme.css) → App/Public/Css/
│   ├── Route/                 # Ruta inicial (web.php) → App/Route/
│   ├── Safety/                # JSON iniciales de seguridad → App/Safety/
│   ├── Bootstrap/             # Arranque de Service Providers (App.php) → Bootstrap/
│   ├── Css/                   # CSS del framework (styles, components, dark-mode…)
│   ├── Js/                    # JS del framework (4 utilidades raíz + 46 componentes en Js/Components/)
│   ├── Ico/                   # Iconos SVG Master (se copian a App/Rsc/Ico en cada proyecto)
│   ├── Library/               # Librerías base como Gsap y Charts (se copian a App/Rsc/Library)
│   └── Img/                    # Imágenes por defecto
│
├── Docs/                      # Documentación por módulo (Route, Builder, SEO, Security…)
└── vendor/                    # Composer (gitignored)
```

> **Nota sobre `/App`:** En el repositorio del framework, la carpeta `/App` (junto con `/Cache`, `/Database`, `/Logs` y `/Uploads`) no se sube a Git ni requiere archivos `.gitkeep`. Toda la estructura del proyecto se construye y actualiza automáticamente mediante `Base/ScriptComposer/InitAppStructure.php` (`composer init-app` o `composer install/update`) copiando la configuración inicial desde `/Resources` sin sobrescribir archivos existentes del usuario.

### Frame Studio (`Base/Studio/`)

Suite visual de desarrollo montada bajo `/_frame/studio` (y `/_frame/theme-studio`). `StudioKernel` restringe sus rutas exclusivamente a entornos `development`/`testing` y peticiones locales (`127.0.0.1` / `::1`, salvo `FRAME_STUDIO_ALLOW_REMOTE`), con validación CSRF y `Content-Type: application/json` en mutaciones. El directorio `Base/Studio/` completo se excluye al empaquetar para producción.

| Controlador (`Base/Studio/Controllers/`) | Rutas principales | Servicios y función |
|---|---|---|
| `ThemeStudioController` | `/_frame/studio`, `/_frame/theme-studio/*` | Diseño visual de `theme.json` → `_configTheme.css`, fuentes (`FontCatalogService`), iconos SVG, gráficos (`GraphicsModule`) e inputs/formularios (`FormUiModule` + JIT) |
| `JsModulesController` | `/_frame/studio/js-catalog`, `js-detect`, `js-save` | Catálogo de módulos JS y librerías, autodetección en vistas y persistencia de `jsConfig.json` (`JsRegistryService`) |
| `ConfigController` | `/_frame/studio/config-state`, `config-save`, `config-test-db`, `config-compile`, `config-backups*` | Gestión visual de `.env` (local/production), generación de llaves, prueba PDO, compilación del Vault (`ConfigSchema`, `EnvConfigService`, `ConfigCompilerService`) y backups 30 días con rollback (`ConfigBackupService`) |
| `SecurityController` | `/_frame/studio/security-state`, `security-block-ip`, `security-save-policy`, `security-scan-routes` | Bloqueo de IPs/rutas, registro de intrusiones, anti-scraping y páginas de error personalizadas (`SecurityPolicy`, `SecurityStudioService`) |
| `SeoController` | `/_frame/studio/seo-state`, `seo-save`, `seo-preview` | Configuración SEO global (`App/Config/seo.json`), `/robots.txt` y `/sitemap.xml` automáticos y auditoría de controladores (`SeoModule`, `SeoStudioService`) |
| `LogsController` | `/_frame/studio/logs-list`, `logs-tail`, `logs-clear`, `logs-extra-paths` | Visor incremental de logs en `/Logs` y rutas extra de servidor (`LogViewerService`) |
| `SessionsController` | `/_frame/studio/sessions-search`, `sessions-user`, `sessions-revoke`, `sessions-delete` | Consulta de usuarios/sesiones y revocación o eliminación de tokens (`SessionConsultantService`) |
| `DeployController` | `/_frame/studio/deploy-status`, `deploy-sync-receiver`, `deploy-run`, `api/workflow/status`, `api/actions/*` | Workflow guiado (`WorkflowReadinessService`), acciones 1-click, estado de receptor remoto, sincronización de `deploy.php` y disparo de `frame deploy` (`DeployStudioService`, `RemoteBridgeService`) |

---

## 3. Reglas críticas (IMPORTANTE)

1. **`Resources/` es la fuente de los recursos y configuración base.** `Base/ScriptComposer/InitAppStructure.php` reconstruye toda la estructura de `App/` (incluyendo `App/Segment/{Form,Menu,Template}` vacíos) y copia la configuración inicial (`Resources/{Config,Middleware,Public,Route,Safety}`) y recursos (`Resources/{Ico,Fonts,Helper,Library}`) a `App/` en cada proyecto sin sobrescribir código existente. **No elimines ni renombres nada ahí** sin avisar.
2. **Iconos:** la función global `svg($name_icon, $class, $transform)` (autoload `Base/Helpers/Svg.php`) lee de `ROUTE_ICON` (`App/Rsc/Ico/`). Para añadir un icono al framework: agréguelo únicamente a `Resources/Ico/` (`InitAppStructure` lo replicará automáticamente a `App/Rsc/Ico/` en los proyectos). Uso: `svg('heart-fill', 'color2 x25')`.
3. **No editar archivos generados:** `App/Public/Min/*`, `App/Public/Css/jit-compiled.css`, `preloadFonts.json`. Se regeneran con `composer min-script`.
4. **`.env` nunca se commitea** (está en `.gitignore`). Usa `.env.example` como plantilla.
5. **Constantes de ruta:** usa las definidas en `config.php` (`ROUTE_VIEW`, `ROUTE_CONTROLLER`, `ROUTE_ICO`, `TIME_DAY`, `TIME_HOUR`…) — no rutas literales.
6. **Escribir en español** (código, docblocks, commits y docs). El framework está en español.
7. **Sesión y autenticación:** usar `Base\Module\Session` para manejo de sesión y `Base\Module\AuthModule` para autenticación agnóstica de esquema (`AuthModule::attempt()`, `login()`, `check()`, `user()`, `logout()`, `hashPassword()`).
8. **Seguridad:** no uses valores de `$_ENV`/`$_SERVER`/`$_GET`/`$_POST` sin sanitizarlos. El Builder valida identificadores y usa *prepared statements*; NO concatenar SQL directamente ni pasar `$_POST` crudo a `create()`/`update()` (usar `fillable()`). Todas las rutas `POST`/`PUT`/`PATCH`/`DELETE` validan CSRF automáticamente cuando `CSRF_PROTECTION=true` (usar `Route::withoutCsrf()->post(...)` solo en webhooks firmados). Escapar vistas con `e()`, `eUrl()`, `safeCssColor()`.
9. **Permisos de tablas (Zero-Config):** Por defecto el framework no restringe tablas con listas fijas y valida nombres con sintaxis SQL segura contra inyecciones (`/^[a-zA-Z0-9_]+$/`). Si se define `ALLOWED_TABLES` con un array no vacío en `config.php`, opera en modo whitelist estricto opt-in.
10. **No comitear** en el repositorio del framework: `/App/`, `.env`, `Logs/`, `Cache/`, `Uploads/`, `Database/*.sqlite`, `*.mmdb`, `dist/`.
11. **Internacionalización (i18n):** Todo texto visible en vistas debe pasar por `__('grupo.clave')` (o `t()` / `__n()`) para permitir soporte multiidioma (`APP_MULTILANG` en `.env`) sin reescribir plantillas.
12. **Entorno *fail-closed*:** `APP_ENV` vacío o desconocido opera como `'production'`; configurar `FORCE_DOMAIN` / `ALLOWED_HOSTS` y `TRUSTED_PROXIES` en producción (y reglas Nginx si aplica: `Docs/DEPLOY_NGINX.md`).
13. **Cero `/App` en el repositorio del framework:** `/App` solo existe en proyectos derivados. Todos los scripts CLI que operan sobre `/App` usan `Base\ScriptComposer\FrameworkGuard` para abortar en `eber/framework`, y toda prueba de scripts CLI, vistas o subidas debe ejecutarse en un directorio temporal aislado (`sys_get_temp_dir()`).
14. **Module-First Policy:** Antes de implementar lógica transversal (HTTP/cURL, `.env`, JSON input, IP/HTTPS/tokens, PDO, logs, caché, slugs, GeoIP), revisar `Base/Module/` y `Base/Helpers/`; si el módulo existe pero le falta un parámetro o método, extender el módulo en lugar de duplicar código.

---

## 4. Convenciones de código

### PHP
- Namespaces: `Core\` → `Core/`, `Base\` → `Base/`, `App\...` → `App/...` (PSR-4 en `composer.json`).
- **Clases y métodos:** `PascalCase` clases, `camelCase` métodos con visibilidad explícita (`public`/`private`/`protected`).
- **Estilos:** indentación de **2 espacios**, comillas dobles, sin cerrar etiqueta `?>`.
- **Docblocks PHPDoc en español** describen cada método con `@param` y `@return`. Ver ejemplo `Base/Module/SeoModule.php`.
- **Helpers:** funciones globales autoloaded vía `composer.json` "files" (`svg()`, `Part`, `Number`, config) — accesibles desde cualquier vista.
- **Type hints + return types** (PHP 8): `public static function title(string $override = ''): string`.
- Preferir métodos **estáticos** para módulos (`Base\Module\X::metodo()`).
- Constantes favorecen `TIME_*` y `ROUTE_*` de `config.php`.

### JavaScript
- Vanilla, **ES Modules**: cada componente expone `export function nombre() { ... }`.
- **JSDoc en español** con tags: `@function`, `@description`, `@example`, `@css`, `@requires`, `@returns`. Ver `Resources/Js/Components/modal.js`.
- Archivos: `Resources/Js/*.js` (utilidades + 1 archivo por componente en `Js/Components/`).
- No añadir dependencias: si necesitas GSAP usa el incluido en `App/Rsc/Library/Gsap`.
- El orden/carga/async se controla en `jsConfig.json` (no en el HTML).

### CSS
- **Utilidades atómicas** propias: `center`, `flex-row`, `gap10`, `w50`, `x25`, `bold600`, `br50`, `back8`, `color2`… Compuestas por JIT (`LibraryCssJit`) y disponibles tras `min-script` → en `jit-compiled.css`.
- **Variables de tema** en `App/Public/Css/_configTheme.css`: `--back-color`, `--text-primary`, `--success`, `--danger`, `--font`, etc. El tema oscuro en `[data-theme="dark"]`.
- Reusar `Resources/Css/*.css` (components, animation, form…) antes de escribir CSS nuevo.

---

## 5. Comandos CLI (Frame CLI y Composer)

Los comandos se pueden ejecutar de forma global desde cualquier terminal (PowerShell o CMD) utilizando `frame <comando>` o mediante scripts de Composer:

```bash
# Proyecto y Estructura
frame new [nombre] [directorio]      # Crea un nuevo proyecto derivado (composer new-project)
frame init                           # Inicializa o repara la estructura /App (composer init-app)
frame link                           # Vincula o actualiza la ruta del framework en composer.json (composer link)

# Desarrollo y Pruebas
frame serve [--port=8000]            # Inicia el servidor local de desarrollo PHP (composer serve)
frame watch [--interval=1]           # Observa cambios en vistas/assets y recompila con MinJsCss (composer watch)
frame routes:list [--json]           # Lista las rutas registradas en App/Route/ (composer routes:list)
frame cache:clear                    # Limpia Cache/Views/*, routes.php, assets-manifest.php y OPcache (composer cache:clear)
frame test [--filter=patron]         # Ejecuta suites de pruebas Unit/Feature y run_tests.php (composer test)

# Despliegue y Empaquetado
frame package                                     # Genera ZIP inicial ligero con Vault AEAD (composer package)
frame deploy [--all] [--config] [--rotate-key]    # Despliega código (y opcionalmente Vault) vía HTTP (composer deploy)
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
frame remote:sync-receiver [--push]                 # Regenera deploy.php local conservando DEPLOY_TOKEN (--push actualiza el remoto)

# Optimización y Assets
frame theme:build [--force]          # Compila theme.json a _configTheme.css (composer theme:build)
frame theme:studio [--port=8000]     # Muestra URL de acceso a Frame Studio /_frame/studio (composer theme:studio)
frame min                            # Compila JIT + minifica CSS/JS (composer min-script)
frame image:convert                  # Conversor interactivo de imágenes (composer convert-image)

# Fuentes Tipográficas
frame font:install                   # Instalador interactivo de fuentes woff2/ttf/otf (composer install-font)
frame font:reset                     # Gestor/reset de fuentes instaladas (composer reset-font)

# Base de Datos, Colas y Tareas
frame db:mysql                       # Inicializa tablas BD MySQL (composer create-table-mysql)
frame db:pgsql                       # Inicializa tablas BD PostgreSQL (composer create-table-pgsql)
frame migrate                        # Ejecuta migraciones pendientes en App/Database/Migrations/ (composer migrate)
frame migrate:rollback [--steps=1]   # Revierte el último lote de migraciones (composer migrate:rollback)
frame migrate:status                 # Muestra estado de migraciones ejecutadas y pendientes (composer migrate:status)
frame db:seed [SeederClass]          # Ejecuta seeders en App/Database/Seeders/ (composer db:seed)
frame queue:work [--queue=default]   # Procesa trabajos pendientes en _jobs (composer queue:work)
frame schedule:run                   # Ejecuta tareas vencidas en App/Console/schedule.php (composer schedule:run)

# Seguridad y Servicios
frame routes:scan                    # Escanea y cachea mapa de seguridad de rutas (composer scan-routes)
frame security:audit [--json] [--strict] # Audita versión PHP, php.ini y código fuente (composer security:audit)
frame geoip:update                   # Descarga GeoLite2 actualizado (composer update-geoip)
frame key:rotate [--seed] [--token] [--master-key]  # Rota SEED, DEPLOY_TOKEN y/o clave maestra del Vault (composer key:rotate)

# Generadores de código (make):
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

⚠ Tras cambiar CSS/JS siempre ejecutar `frame min` (o `composer min-script`). `InitAppStructure` (estructura /App) se ejecuta con `composer install/update` o `frame init`.

---

## 6. Flujo de trabajo habitual

1. **Ruta:** se agrega una entrada en un archivo dentro de `App/Route/` (`Route::get('/x', [Controlador::class,'metodo'])`). Los archivos se cargan dinámicamente con `RouteLoader`.
2. **Controlador:** clase en `App/Controllers/` que extiende `Base\Control\Control` → usa `$this->view('ruta.vista', $data, 'layout')`, `$this->viewClean('ruta.vista', $data)` (para HTMX/AJAX), `$this->json($data, $status)` o `$this->redirect($url)`.
3. **Vista:** archivos en `App/Views/` (las `.` se convierten en `/`). Variables disponibles vía `extract`.
4. **Datos:** modelos o consultas con `Base\Builder\Builder` (desacoplado de conexión vía composición).
5. **SEO/Metas:** `Base\Module\SeoModule` (`setTitle`, `setMetaDescription`, `setOpenGraph`, `schemaJson`, `personSchema`, `sitemap`, `robots`, `noindex`…).
6. **Autenticación y Geolocation:** `Base\Module\AuthModule` para credenciales seguras y `Base\Module\GeoLocation` para geolocalización híbrida (MaxMind local + fallback API).
7. **Respuestas JSON/redirects:** `$this->json()`, `$this->redirect()` o `Base\Module\ResponseModule`.
8. **Etc.** — módulos de `Base/Module` resolver el problema o crear `App/`-módulo dentro.

---

## 7. Commits: Conventional Commits

Usar prefijo + español (o inglés si el mensaje queda más claro), en pasado/imperativo:

| Prefijo | Uso |
|---|---|
| `feat:` | Nueva funcionalidad |
| `fix:` | Corrección de bug |
| `perf:` | Optimización de rendimiento |
| `refactor:` | Refactor sin cambiar comportamiento |
| `docs:` | Documentación |
| `style:` | Formato (sin cambio de lógica) |
| `test:` | Pruebas |

Ejemplos reales de la repo:
```
feat(cli): add make commands for controller, model, component and middleware
refactor(builder): decouple builder from conexion using composition
feat(auth): add schema-agnostic AuthModule and hybrid GeoLocation
```

---

## 8. Documentación

La documentación por módulo está en `Docs/*.md`: `Route.md` (rutas), `LangModule.md` (internacionalización i18n), `grid`, `interactionModule.md`, `SecurityModule.md`, `SeoModule.md`, `HttpPostModule.md`, `ImgProcessModule.md`, `BUILDER_DOCS.md`, `GSAP_GUIDE.md`, `hostProtocol.md`, `PART_COMPONENTS_GUIDE.md`, `componentes-ui-js.md`.

Mantener la documentación actualizada cuando cambies módulos.

> **Proyectos nuevos:** `InitAppStructure.php` copia `AGENTS_PROJECTS.md` como `AGENTS.md` a la raíz de cada proyecto derivado. Esa guía contiene las convenciones MVC estrictas (controladores → modelos → vistas + componentes + middlewares) y los ejemplos de uso. Mantenerla sincronizada con este archivo.

---

## 9. Antipatrones a evitar

- ❌ Añadir frameworks/libs frontend sin avisar (mantener vanilla JS).
- ❌ Escribir `$_GET`/`$_POST` temporales directamente — usar `HttpPostModule`.
- ❌ Usar `extract()` sobre datos de usuario o parámetros de peticiones.
- ❌ Salidas dinámicas en vistas sin escapar (`e()`, `eUrl()`).
- ❌ Duplicar funcionalidades entre módulos — extender módulo existente.
- ❌ Comitear `.env` o artefactos generados (`Min/`, mmdb, logs).
- ❌ Usar `echo` fuera de vistas/`ResponseModule`.
- ❌ Concatenar fragmentos traducidos (`__('a') . ' ' . $x . ' ' . __('b')`) en vez de usar interpolación `__('frase', ['x' => $x])` (el orden gramatical cambia por idioma).