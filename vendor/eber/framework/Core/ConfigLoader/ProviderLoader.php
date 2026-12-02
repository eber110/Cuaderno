<?php

namespace Core\ConfigLoader;

use Base\Module\Security\ConfigVault;
use Base\Providers\ServiceProvider;
use Core\Container;

/**
 * Cargador de Service Providers con soporte de caché compilada para OPcache
 * e inyección automática de Core\Container.
 */
class ProviderLoader
{
  /**
   * Ruta relativa del archivo de caché compilado de providers.
   */
  public const COMPILED_PROVIDERS_REL = 'Cache/providers.php';

  /**
   * Caché en memoria por ruta base.
   *
   * @var array<string, array<int, string>>
   */
  private static array $memoryCache = [];

  /**
   * Carga y devuelve la lista completa de clases de Service Providers.
   * Prioriza caché compilada (ConfigVault o Cache/providers.php) antes de leer providers.json.
   *
   * @param string|null $basePath Ruta raíz opcional del proyecto.
   * @return array<int, string>
   */
  public static function load(?string $basePath = null): array
  {
    $root = self::resolveRoot($basePath);
    if (isset(self::$memoryCache[$root])) {
      return self::$memoryCache[$root];
    }

    if (class_exists(ConfigVault::class) && ConfigVault::isBooted()) {
      $compiledProviders = ConfigVault::getCompiledSection('providers');
      if (is_array($compiledProviders)) {
        self::$memoryCache[$root] = self::normalizeList($compiledProviders);
        return self::$memoryCache[$root];
      }
    }

    $providersFile = self::resolveProvidersJsonPath($root);
    $cacheFile = $root . '/' . self::COMPILED_PROVIDERS_REL;
    $useCache = !defined('USE_CACHE') || USE_CACHE;

    if ($useCache && is_file($cacheFile)) {
      $jsonMtime = ($providersFile !== null && is_file($providersFile)) ? (int)@filemtime($providersFile) : 0;
      $cacheMtime = (int)@filemtime($cacheFile);
      if ($jsonMtime === 0 || $cacheMtime >= $jsonMtime) {
        $cached = require $cacheFile;
        if (is_array($cached)) {
          self::$memoryCache[$root] = array_values(array_filter($cached, 'is_string'));
          return self::$memoryCache[$root];
        }
      }
    }

    if ($providersFile !== null && is_file($providersFile)) {
      $json = (string)@file_get_contents($providersFile);
      $config = json_decode($json, true);

      if (json_last_error() === JSON_ERROR_NONE && isset($config['providers']) && is_array($config['providers'])) {
        $normalized = self::normalizeList($config['providers']);
        self::$memoryCache[$root] = $normalized;
        return $normalized;
      }
    }

    self::$memoryCache[$root] = [];
    return [];
  }

  /**
   * Compila la lista de Service Providers desde providers.json hacia Cache/providers.php
   * para su carga inmediata con OPcache en proyectos derivados.
   *
   * @param string|null $basePath Ruta raíz del proyecto.
   * @return bool True si se generó la caché correctamente.
   */
  public static function compile(?string $basePath = null): bool
  {
    $root = self::resolveRoot($basePath);
    if (LoadViewStyle::isFrameworkRepoStatic($root)) {
      return false;
    }

    $providers = self::loadFromJsonDirect($root);
    $cacheFile = $root . '/' . self::COMPILED_PROVIDERS_REL;
    $cacheDir = dirname($cacheFile);
    if (!is_dir($cacheDir)) {
      @mkdir($cacheDir, 0755, true);
    }

    $php = "<?php\n\n"
      . "/**\n * Lista compilada de Service Providers (cacheada por OPcache).\n */\n"
      . "return " . var_export($providers, true) . ";\n";

    $ok = @file_put_contents($cacheFile, $php, LOCK_EX) !== false;
    if ($ok) {
      self::$memoryCache[$root] = $providers;
      if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($cacheFile, true);
      }
    }
    return $ok;
  }

  /**
   * Instancia y ejecuta el ciclo register() + boot() de todos los Service Providers
   * pasando el contenedor Core\Container a cada instancia.
   *
   * @param Container|null $container Contenedor IoC a inyectar (por defecto Container::getInstance()).
   * @param string|null $basePath Ruta raíz opcional del proyecto.
   * @return array<int, object> Instancias de providers inicializadas.
   */
  public static function boot(?Container $container = null, ?string $basePath = null): array
  {
    $app = $container ?? Container::getInstance();
    $providers = self::load($basePath);
    $instances = [];

    foreach ($providers as $providerClass) {
      if (!class_exists($providerClass)) {
        continue;
      }

      $provider = is_subclass_of($providerClass, ServiceProvider::class)
        ? new $providerClass($app)
        : $app->make($providerClass);

      if ($provider instanceof ServiceProvider) {
        $provider->setContainer($app);
      }

      $instances[] = $provider;
      if (method_exists($provider, 'register')) {
        $provider->register();
      }
    }

    foreach ($instances as $provider) {
      if (method_exists($provider, 'boot')) {
        $provider->boot();
      }
    }

    return $instances;
  }

  /**
   * Limpia la caché estática en memoria (útil en testing).
   *
   * @return void
   */
  public static function resetCache(): void
  {
    self::$memoryCache = [];
  }

  /**
   * Resuelve la ruta raíz normalizada.
   */
  private static function resolveRoot(?string $basePath): string
  {
    $raw = $basePath ?: (defined('ROOT_PATH') ? ROOT_PATH : getcwd());
    return rtrim(str_replace('\\', '/', (string)$raw), '/');
  }

  /**
   * Localiza providers.json en el proyecto o en el framework.
   */
  private static function resolveProvidersJsonPath(string $root): ?string
  {
    $projectFile = $root . '/providers.json';
    if (is_file($projectFile)) {
      return $projectFile;
    }

    if (defined('FRAMEWORK_PATH')) {
      $frameworkFile = rtrim(str_replace('\\', '/', (string)FRAMEWORK_PATH), '/') . '/providers.json';
      if (is_file($frameworkFile)) {
        return $frameworkFile;
      }
    }

    return null;
  }

  /**
   * Lee providers.json directamente sin consultar Cache/providers.php.
   *
   * @return array<int, string>
   */
  private static function loadFromJsonDirect(string $root): array
  {
    $providersFile = self::resolveProvidersJsonPath($root);
    if ($providersFile === null || !is_file($providersFile)) {
      return [];
    }

    $json = (string)@file_get_contents($providersFile);
    $config = json_decode($json, true);
    if (json_last_error() !== JSON_ERROR_NONE || !isset($config['providers']) || !is_array($config['providers'])) {
      return [];
    }

    return self::normalizeList($config['providers']);
  }

  /**
   * Normaliza una lista de nombres de provider hacia namespaces App\Providers\...
   *
   * @param array<int, mixed> $providers Lista cruda.
   * @return array<int, string>
   */
  private static function normalizeList(array $providers): array
  {
    $normalized = [];
    foreach ($providers as $provider) {
      if (!is_string($provider) || trim($provider) === '') {
        continue;
      }
      $namespace = str_replace('.', '\\', trim($provider));
      $trimmed = ltrim($namespace, '\\');
      if (
        !str_starts_with($namespace, 'App\\Providers\\')
        && !str_starts_with($namespace, '\\')
        && !class_exists($trimmed)
      ) {
        $trimmed = 'App\\Providers\\' . $trimmed;
      }
      $normalized[] = $trimmed;
    }
    return $normalized;
  }
}
