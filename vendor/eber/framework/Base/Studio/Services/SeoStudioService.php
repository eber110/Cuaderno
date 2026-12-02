<?php

namespace Base\Studio\Services;

use Base\Module\EnvModule;
use Base\Module\SeoModule;
use Base\ScriptComposer\FrameworkGuard;
use Core\Route;

/**
 * Servicio de gestión del panel SEO en Frame Studio (Dev Local y Producción).
 *
 * Permite configurar la identidad global SEO (`App/Config/seo.json` + `.env`),
 * `robots.txt`, `sitemap.xml`, Open Graph, JSON-LD y auditar qué controladores
 * sobrescriben el SEO dinámicamente frente a los que heredan la configuración global.
 */
class SeoStudioService
{
  /**
   * Resuelve la ruta raíz normalizada del proyecto.
   */
  public static function resolveBasePath(?string $basePath = null): string
  {
    $raw = $basePath ?: (defined('ROOT_PATH') ? ROOT_PATH : getcwd());
    return rtrim(str_replace('\\', '/', (string)$raw), '/');
  }

  /**
   * Obtiene las rutas GET estáticas disponibles para sitemap.
   *
   * @return array<int, array<string, string>>
   */
  private static function collectProjectGetRoutes(string $root): array
  {
    $allRoutes = Route::getRoutes();
    if (empty($allRoutes) && is_dir($root . '/App/Route') && class_exists(\Core\ConfigLoader\RouteLoader::class)) {
      \Core\ConfigLoader\RouteLoader::load($root . '/App/Route');
      $allRoutes = Route::getRoutes();
    }

    $list = [];
    $seen = [];
    foreach ($allRoutes as $r) {
      if (strtoupper((string)($r['method'] ?? 'GET')) !== 'GET') {
        continue;
      }
      $uri = (string)($r['uri'] ?? '/');
      if (str_starts_with($uri, '/_frame/') || str_contains($uri, ':')) {
        continue;
      }
      $norm = '/' . ltrim($uri, '/');
      if ($norm === '//') {
        $norm = '/';
      }
      if (isset($seen[$norm])) {
        continue;
      }
      $seen[$norm] = true;
      $action = $r['action'] ?? null;
      $actionStr = is_array($action) && count($action) === 2
        ? ((is_object($action[0]) ? get_class($action[0]) : (string)$action[0]) . '@' . $action[1])
        : (is_string($action) ? $action : 'Closure');
      $list[] = [
        'method' => 'GET',
        'uri'    => $norm,
        'action' => $actionStr,
      ];
    }

    return $list;
  }

  /**
   * Analiza `App/Controllers/` para detectar qué controladores definen SEO dinámico vs herencia global.
   *
   * @return array<int, array<string, mixed>>
   */
  public static function scanControllersSeo(?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $dir = $root . '/App/Controllers';
    if (!is_dir($dir)) {
      return [];
    }

    $results = [];
    $it = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
    );

    foreach ($it as $file) {
      if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
      }
      $full = str_replace('\\', '/', $file->getPathname());
      $rel = ltrim(substr($full, strlen($root)), '/');
      $src = (string)@file_get_contents($full);

      $usesDynamic = (
        preg_match('/\$this->seo\s*\(/', $src) === 1 ||
        preg_match('/protected\s+(?:array\s+)?\$seo\s*=/', $src) === 1 ||
        preg_match('/SeoModule::(setTitle|setMetaDescription|setOpenGraph|setKeywords|setAuthor|setCanonical|setRobotsMeta|configure|addSchema)\s*\(/', $src) === 1
      );

      $methodsDetected = [];
      if (preg_match_all('/(?:SeoModule::|\$this->)(seo|setTitle|setMetaDescription|setOpenGraph|setKeywords|setAuthor|setCanonical|setRobotsMeta|configure|addSchema)\s*\(/', $src, $matches)) {
        $methodsDetected = array_values(array_unique($matches[1]));
      }

      $results[] = [
        'name'    => basename($full, '.php'),
        'file'    => $rel,
        'mode'    => $usesDynamic ? 'dynamic' : 'global',
        'methods' => $methodsDetected,
      ];
    }

    usort($results, static fn(array $a, array $b): int => strcmp($a['file'], $b['file']));
    return $results;
  }

  /**
   * Genera las previsualizaciones de `robots.txt`, `sitemap.xml` y `<head>` SEO.
   *
   * @param array<string, mixed>              $config   Configuración SEO normalizada.
   * @param array<int, array<string, string>> $routes   Rutas GET del proyecto.
   * @param string|null                       $basePath Ruta raíz opcional.
   * @return array<string, string>
   */
  public static function buildPreviews(array $config, array $routes = [], ?string $basePath = null): array
  {
    $norm = SeoModule::normalizeGlobalConfig($config);
    $root = self::resolveBasePath($basePath);
    if (empty($routes)) {
      $routes = self::collectProjectGetRoutes($root);
    }

    $robotsTxt = SeoModule::buildRobotsTxt($norm, $root);
    $sitemapCfg = is_array($norm['sitemap'] ?? null) ? $norm['sitemap'] : [];
    $sitemapXml = SeoModule::buildSitemapXml(
      $sitemapCfg['exclude_routes'] ?? [],
      $sitemapCfg['route_options'] ?? [],
      $norm['site_url'] !== '' ? $norm['site_url'] : null,
      $routes,
      $root
    );

    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $siteUrl = $norm['site_url'] !== '' ? $norm['site_url'] : 'https://tusitio.com';
    $headLines = [
      '<title>' . $esc($norm['site_name']) . '</title>',
    ];
    if ($norm['description'] !== '') {
      $headLines[] = '<meta name="description" content="' . $esc($norm['description']) . '">';
    }
    if ($norm['keywords'] !== '') {
      $headLines[] = '<meta name="keywords" content="' . $esc($norm['keywords']) . '">';
    }
    if ($norm['author'] !== '') {
      $headLines[] = '<meta name="author" content="' . $esc($norm['author']) . '">';
    }
    $headLines[] = '<link rel="canonical" href="' . $esc($siteUrl . '/') . '">';
    $headLines[] = '<meta name="robots" content="' . $esc($norm['default_robots']) . '">';
    $headLines[] = '<meta property="og:site_name" content="' . $esc($norm['site_name']) . '" />';
    $headLines[] = '<meta property="og:locale" content="' . $esc($norm['og_locale']) . '" />';
    $headLines[] = '<meta property="og:type" content="' . $esc($norm['og_type']) . '" />';
    if ($norm['og_image'] !== '') {
      $headLines[] = '<meta property="og:image" content="' . $esc($norm['og_image']) . '" />';
    }
    $headLines[] = '<meta name="twitter:card" content="' . $esc($norm['twitter_card']) . '" />';
    if ($norm['twitter_site'] !== '') {
      $headLines[] = '<meta name="twitter:site" content="' . $esc($norm['twitter_site']) . '" />';
    }

    return [
      'robots_txt'  => $robotsTxt,
      'sitemap_xml' => $sitemapXml,
      'head_html'   => implode("\n", $headLines),
    ];
  }

  /**
   * Devuelve el estado completo del panel SEO para `local` o `remote`.
   *
   * @return array<string, mixed>
   */
  public static function getState(string $target = 'local', ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $normTarget = ($target === 'remote') ? 'remote' : 'local';

    if ($normTarget === 'remote') {
      $remoteStatus = RemoteBridgeService::getStatus($root);
      if (empty($remoteStatus['configured'])) {
        return [
          'success'       => false,
          'target'        => 'remote',
          'remote_status' => $remoteStatus,
          'message'       => (string)($remoteStatus['message'] ?? 'Configura DEPLOY_URL, DEPLOY_TOKEN y SEED para consultar SEO en producción.'),
        ];
      }

      $res = RemoteBridgeService::sendAction('seo_state', [], $root, 6);
      if (empty($res['success'])) {
        $httpCode = (int)($res['http_code'] ?? 0);
        $errMsg = (string)($res['error'] ?? 'No se pudo consultar la configuración SEO en producción.');
        $needsSync = ($httpCode === 400 && (str_contains($errMsg, 'no reconocida') || str_contains($errMsg, 'seo_state')));
        return [
          'success'             => false,
          'target'              => 'remote',
          'remote_status'       => $remoteStatus,
          'needs_receiver_sync' => $needsSync,
          'message'             => $needsSync
            ? 'Tu deploy.php en producción es anterior a seo_state. Ejecuta Sync deploy.php (--push) una vez.'
            : $errMsg,
        ];
      }

      $remoteSeo = is_array($res['seo'] ?? null) ? $res['seo'] : [];
      $remoteEnv = is_array($res['env'] ?? null) ? $res['env'] : [];
      if (empty($res['seo_exists'])) {
        if (!empty($remoteEnv['APP_NAME'])) {
          $remoteSeo['site_name'] = $remoteEnv['APP_NAME'];
        }
        if (!empty($remoteEnv['APP_DESCRIPTION'])) {
          $remoteSeo['description'] = $remoteEnv['APP_DESCRIPTION'];
        }
        if (!empty($remoteEnv['FORCE_DOMAIN'])) {
          $remoteSeo['site_url'] = 'https://' . ltrim((string)$remoteEnv['FORCE_DOMAIN'], '/');
        }
        if (!empty($remoteEnv['OG_LOCALE'])) {
          $remoteSeo['og_locale'] = $remoteEnv['OG_LOCALE'];
        }
        if (!empty($remoteEnv['NO_INDEX_HOSTS'])) {
          $remoteSeo['no_index_hosts'] = $remoteEnv['NO_INDEX_HOSTS'];
        }
        if (!empty($remoteEnv['SEO_PERSON_NAME'])) {
          $remoteSeo['person_schema'] = [
            'enabled'    => true,
            'name'       => (string)$remoteEnv['SEO_PERSON_NAME'],
            'url'        => (string)($remoteEnv['SEO_PERSON_URL'] ?? ''),
            'jobTitle'   => (string)($remoteEnv['SEO_PERSON_JOB'] ?? ''),
            'knowsAbout' => (string)($remoteEnv['SEO_PERSON_KNOWS'] ?? ''),
          ];
        }
      }

      $config = SeoModule::normalizeGlobalConfig($remoteSeo);
      $routes = is_array($res['routes'] ?? null) && !empty($res['routes'])
        ? $res['routes']
        : self::collectProjectGetRoutes($root);

      return [
        'success'       => true,
        'target'        => 'remote',
        'remote_status' => $remoteStatus,
        'seo_exists'    => !empty($res['seo_exists']),
        'config'        => $config,
        'routes'        => $routes,
        'controllers'   => self::scanControllersSeo($root),
        'previews'      => self::buildPreviews($config, $routes, $root),
      ];
    }

    $seoFile = $root . '/' . SeoModule::CONFIG_REL;
    $rawSeo = [];
    if (is_file($seoFile)) {
      $dec = json_decode((string)@file_get_contents($seoFile), true);
      if (is_array($dec)) {
        $rawSeo = $dec;
      }
    } else {
      $envVars = is_file($root . '/.env') ? EnvConfigService::readEnvFile($root . '/.env') : [];
      if (!empty($envVars['APP_NAME'])) {
        $rawSeo['site_name'] = $envVars['APP_NAME'];
      }
      if (!empty($envVars['APP_DESCRIPTION'])) {
        $rawSeo['description'] = $envVars['APP_DESCRIPTION'];
      }
      if (!empty($envVars['FORCE_DOMAIN'])) {
        $rawSeo['site_url'] = 'https://' . ltrim((string)$envVars['FORCE_DOMAIN'], '/');
      }
      if (!empty($envVars['OG_LOCALE'])) {
        $rawSeo['og_locale'] = $envVars['OG_LOCALE'];
      }
      if (!empty($envVars['NO_INDEX_HOSTS'])) {
        $rawSeo['no_index_hosts'] = $envVars['NO_INDEX_HOSTS'];
      }
    }

    $config = SeoModule::normalizeGlobalConfig($rawSeo);
    $routes = self::collectProjectGetRoutes($root);

    return [
      'success'      => true,
      'target'       => 'local',
      'is_framework' => class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root),
      'seo_exists'   => is_file($seoFile),
      'config'       => $config,
      'routes'       => $routes,
      'controllers'  => self::scanControllersSeo($root),
      'previews'     => self::buildPreviews($config, $routes, $root),
    ];
  }

  /**
   * Guarda la configuración SEO global en local o producción.
   *
   * @param array<string, mixed> $config  Configuración enviada desde Studio.
   * @param bool                 $syncEnv Si en local debe sincronizar variables básicas en `.env`.
   * @return array<string, mixed>
   */
  public static function saveConfig(
    string $target,
    array $config,
    bool $syncEnv = true,
    ?string $basePath = null
  ): array {
    $root = self::resolveBasePath($basePath);
    $normalized = SeoModule::normalizeGlobalConfig($config);
    $routes = self::collectProjectGetRoutes($root);

    if ($target === 'remote') {
      $res = RemoteBridgeService::sendAction('seo_save', ['config' => $normalized], $root, 6);
      if (empty($res['success'])) {
        return ['success' => false, 'message' => (string)($res['error'] ?? $res['message'] ?? 'No se pudo guardar la configuración SEO en producción.')];
      }
      return [
        'success'  => true,
        'config'   => $normalized,
        'previews' => self::buildPreviews($normalized, $routes, $root),
        'message'  => (string)($res['message'] ?? 'Configuración SEO guardada en producción.'),
      ];
    }

    if (class_exists(FrameworkGuard::class) && FrameworkGuard::isFrameworkRepo($root) && $basePath === null) {
      return ['success' => false, 'message' => 'Operación de escritura bloqueada en el repositorio del framework (sin /App).'];
    }

    $saved = SeoModule::saveGlobalConfig($normalized, $root);

    $envFile = $root . '/.env';
    if ($syncEnv && is_file($envFile) && class_exists(EnvModule::class)) {
      $person = is_array($saved['person_schema'] ?? null) ? $saved['person_schema'] : [];
      EnvModule::update($envFile, [
        'APP_NAME'         => (string)$saved['site_name'],
        'APP_DESCRIPTION'  => (string)$saved['description'],
        'OG_LOCALE'        => (string)$saved['og_locale'],
        'NO_INDEX_HOSTS'   => implode(',', $saved['no_index_hosts'] ?? []),
        'SEO_PERSON_NAME'  => !empty($person['enabled']) ? (string)($person['name'] ?? '') : '',
        'SEO_PERSON_URL'   => !empty($person['enabled']) ? (string)($person['url'] ?? '') : '',
        'SEO_PERSON_JOB'   => !empty($person['enabled']) ? (string)($person['jobTitle'] ?? '') : '',
        'SEO_PERSON_KNOWS' => !empty($person['enabled']) ? (string)($person['knowsAbout'] ?? '') : '',
      ]);
    }

    return [
      'success'  => true,
      'config'   => $saved,
      'previews' => self::buildPreviews($saved, $routes, $root),
      'message'  => 'Configuración SEO global guardada correctamente.',
    ];
  }
}
