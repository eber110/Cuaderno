<?php

namespace Base\Module;

use Core\Route;

/**
 * Módulo unificado para gestión de SEO.
 * 
 * Incluye funcionalidades para:
 * - Generación dinámica de sitemap.xml
 * - Generación dinámica de robots.txt
 * - Gestión de cabeceras X-Robots-Tag
 * 
 * @example
 * // Sitemap
 * SeoModule::sitemap($excludeRoutes, $routeOptions);
 * 
 * // Robots.txt
 * SeoModule::robots($disallow, $allow);
 * 
 * // X-Robots-Tag
 * SeoModule::noindex(['/admin', '/test']);
 * SeoModule::applyHeaderIfMatch();
 */
class SeoModule
{
  public const CONFIG_REL = 'App/Config/seo.json';

  /**
   * Caché de configuración SEO global leída desde `App/Config/seo.json`.
   *
   * @var array<string, mixed>|null
   */
  private static ?array $globalConfigCache = null;

  /**
   * Ruta raíz asociada a la caché global de SEO.
   */
  private static ?string $globalConfigCacheRoot = null;

  /**
   * Palabras clave configuradas para la petición actual.
   */
  private static ?string $keywords = null;

  /**
   * Autor configurado para la petición actual.
   */
  private static ?string $author = null;

  /**
   * URL canónica personalizada para la petición actual.
   */
  private static ?string $canonicalOverride = null;

  /**
   * Directiva meta robots personalizada para la petición actual.
   */
  private static ?string $robotsMetaOverride = null;

  /**
   * Esquemas JSON-LD adicionales configurados por el controlador actual.
   *
   * @var array<int, array<string, mixed>>
   */
  private static array $customSchemas = [];

  /**
   * Obtiene la etiqueta meta robots basada en override de controlador, hosts bloqueados o configuración global.
   *
   * @return string Etiqueta meta robots.
   */
  public static function getRobotsMeta(): string
  {
    if (self::$robotsMetaOverride !== null && self::$robotsMetaOverride !== '') {
      return '<meta name="robots" content="' . htmlspecialchars(self::$robotsMetaOverride, ENT_QUOTES, 'UTF-8') . '">';
    }

    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    $global = self::loadGlobalConfig();

    // Verificar si el host actual coincide con alguno de los bloqueados (.env o seo.json)
    $blockedHosts = defined('NO_INDEX_HOSTS') && is_array(NO_INDEX_HOSTS) ? NO_INDEX_HOSTS : [];
    if (!empty($global['no_index_hosts']) && is_array($global['no_index_hosts'])) {
      $blockedHosts = array_values(array_unique(array_merge($blockedHosts, $global['no_index_hosts'])));
    }
    foreach ($blockedHosts as $blockedHost) {
      if (is_string($blockedHost) && $blockedHost !== '' && strpos($host, $blockedHost) !== false) {
        return '<meta name="robots" content="noindex, nofollow">';
      }
    }

    // Verificar si la URI actual está marcada como noindex en SeoModule o seo.json
    if (!empty($global['no_index_routes']) && is_array($global['no_index_routes'])) {
      self::noindex($global['no_index_routes']);
    }
    $directive = self::getDirective((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/'));
    if ($directive !== null) {
      return '<meta name="robots" content="' . htmlspecialchars($directive, ENT_QUOTES, 'UTF-8') . '">';
    }

    $defaultRobots = trim((string)($global['default_robots'] ?? 'index, follow'));
    if ($defaultRobots === '') {
      $defaultRobots = 'index, follow';
    }

    return '<meta name="robots" content="' . htmlspecialchars($defaultRobots, ENT_QUOTES, 'UTF-8') . '">';
  }

  // ============================================
  // PROPIEDADES PARA X-ROBOTS-TAG
  // ============================================

  /**
   * Almacena las rutas que deben tener noindex.
   * @var array
   */
  private static array $noindexRoutes = [];

  /**
   * Valores permitidos para X-Robots-Tag.
   * @var array
   */
  private static array $allowedDirectives = [
    'noindex',
    'nofollow',
    'noindex, nofollow',
    'noarchive',
    'nosnippet',
    'notranslate',
    'noimageindex',
    'none'
  ];

  /**
   * Almacena la descripción configurada.
   * @var string|null
   */
  private static ?string $description = null;

  /**
   * Almacena la configuración de Open Graph.
   * @var string|null
   */
  private static ?string $openGraphTags = null;

  /**
   * Almacena el título personalizado.
   * @var string|null
   */
  private static ?string $customTitle = null;

  // ============================================
  // MÉTODOS PARA TITLE Y META TAGS
  // ============================================

  /**
   * Establece el título personalizado para la página.
   *
   * @param string $title Título personalizado.
   * @return void
   */
  public static function setTitle(string $title): void
  {
    self::$customTitle = $title;
  }

  /**
   * Limpia los overrides SEO de la petición actual y la caché global (útil en tests).
   *
   * @return void
   */
  public static function resetRequestState(): void
  {
    self::$customTitle = null;
    self::$description = null;
    self::$openGraphTags = null;
    self::$keywords = null;
    self::$author = null;
    self::$canonicalOverride = null;
    self::$robotsMetaOverride = null;
    self::$customSchemas = [];
    self::$noindexRoutes = [];
    self::$globalConfigCache = null;
    self::$globalConfigCacheRoot = null;
  }

  /**
   * Resuelve la ruta raíz normalizada del proyecto.
   */
  private static function resolveBasePath(?string $basePath = null): string
  {
    $raw = $basePath ?: (defined('ROOT_PATH') ? ROOT_PATH : getcwd());
    return rtrim(str_replace('\\', '/', (string)$raw), '/');
  }

  /**
   * Devuelve la ruta física de `App/Config/seo.json`.
   */
  public static function getConfigFilePath(?string $basePath = null): string
  {
    return self::resolveBasePath($basePath) . '/' . self::CONFIG_REL;
  }

  /**
   * Devuelve la configuración SEO global por defecto derivada de `.env` y constantes del proyecto.
   *
   * @return array<string, mixed>
   */
  public static function defaultGlobalConfig(): array
  {
    $siteName = defined('NAME_SITE') && NAME_SITE !== '' ? (string)NAME_SITE : 'Mi Sitio';
    $siteDesc = defined('DESCRIPTION') ? (string)DESCRIPTION : '';
    $siteUrl = '';
    if (defined('FORCE_DOMAIN') && FORCE_DOMAIN !== '') {
      $scheme = (defined('SCHEME') && str_starts_with((string)SCHEME, 'http')) ? (string)SCHEME : 'https://';
      $siteUrl = $scheme . trim((string)FORCE_DOMAIN, '/');
    } elseif (defined('DOMAIN') && DOMAIN !== '') {
      $siteUrl = rtrim((string)DOMAIN, '/');
    }

    $ogLocale = defined('OG_LOCALE') && OG_LOCALE !== '' ? (string)OG_LOCALE : 'es';
    $ogImage = defined('IMG_OG') ? (string)IMG_OG : '';
    $noIndexHosts = defined('NO_INDEX_HOSTS') && is_array(NO_INDEX_HOSTS) ? array_values(NO_INDEX_HOSTS) : [];
    $noIndexRoutes = defined('NO_INDEX') && is_array(NO_INDEX)
      ? array_values(NO_INDEX)
      : ['/test', '/test1', '/sitemap.xml', '/robots.txt', '/terminar-sesion', '/admin*'];

    $personName = defined('SEO_PERSON_NAME') ? (string)SEO_PERSON_NAME : (string)($_ENV['SEO_PERSON_NAME'] ?? '');
    $personUrl = defined('SEO_PERSON_URL') ? (string)SEO_PERSON_URL : (string)($_ENV['SEO_PERSON_URL'] ?? '');
    $personJob = defined('SEO_PERSON_JOB') ? (string)SEO_PERSON_JOB : (string)($_ENV['SEO_PERSON_JOB'] ?? '');
    $personKnows = defined('SEO_PERSON_KNOWS') ? (string)SEO_PERSON_KNOWS : (string)($_ENV['SEO_PERSON_KNOWS'] ?? '');

    return [
      'site_name'         => $siteName,
      'site_url'          => $siteUrl,
      'title_template'    => '{title} | {site_name}',
      'description'       => $siteDesc,
      'keywords'          => '',
      'author'            => '',
      'default_robots'    => 'index, follow',
      'og_locale'         => $ogLocale,
      'og_type'           => 'website',
      'og_image'          => $ogImage,
      'twitter_card'      => 'summary_large_image',
      'twitter_site'      => '',
      'no_index_hosts'    => $noIndexHosts,
      'no_index_routes'   => $noIndexRoutes,
      'auto_routes_enabled' => true,
      'robots'            => [
        'user_agent'      => '*',
        'allow'           => ['/'],
        'disallow'        => ['/admin', '/_frame/'],
        'include_sitemap' => true,
        'custom_rules'    => '',
      ],
      'sitemap'           => [
        'exclude_routes'     => ['/sitemap.xml', '/robots.txt', '/admin*', '/_frame/*'],
        'default_changefreq' => 'weekly',
        'default_priority'   => '0.8',
        'route_options'      => [
          '/' => ['changefreq' => 'daily', 'priority' => '1.0'],
        ],
      ],
      'person_schema'     => [
        'enabled'    => $personName !== '',
        'name'       => $personName,
        'url'        => $personUrl,
        'jobTitle'   => $personJob,
        'knowsAbout' => $personKnows,
      ],
    ];
  }

  /**
   * Normaliza un listado de cadenas desde array o texto separado por comas/saltos de línea.
   *
   * @return array<int, string>
   */
  private static function normalizeStringList(mixed $raw, bool $leadingSlash = false): array
  {
    $items = [];
    if (is_string($raw)) {
      $raw = preg_split('/[\r\n,]+/', $raw) ?: [];
    }
    if (!is_array($raw)) {
      return [];
    }
    foreach ($raw as $entry) {
      if (!is_string($entry)) {
        continue;
      }
      $clean = trim(str_replace(["\r", "\n", "\0"], '', $entry));
      if ($clean === '') {
        continue;
      }
      if ($leadingSlash) {
        $clean = '/' . ltrim($clean, '/');
        if ($clean === '//') {
          $clean = '/';
        }
      }
      if (!in_array($clean, $items, true)) {
        $items[] = $clean;
      }
    }
    return $items;
  }

  /**
   * Normaliza y sanea la configuración global SEO.
   *
   * @param array<string, mixed> $raw Datos de entrada.
   * @return array<string, mixed>
   */
  public static function normalizeGlobalConfig(array $raw): array
  {
    $def = self::defaultGlobalConfig();

    $siteUrl = trim(str_replace(["\r", "\n", "\0"], '', (string)($raw['site_url'] ?? $def['site_url'])));
    if ($siteUrl !== '' && !preg_match('#^https?://#i', $siteUrl)) {
      $siteUrl = 'https://' . ltrim($siteUrl, '/');
    }
    $siteUrl = rtrim($siteUrl, '/');

    $keywords = $raw['keywords'] ?? $def['keywords'];
    if (is_array($keywords)) {
      $keywords = implode(', ', self::normalizeStringList($keywords, false));
    } else {
      $keywords = trim(strip_tags((string)$keywords));
    }

    $rawRobots = is_array($raw['robots'] ?? null) ? $raw['robots'] : [];
    $robotsAllow = array_key_exists('allow', $rawRobots)
      ? self::normalizeStringList($rawRobots['allow'], true)
      : $def['robots']['allow'];
    $robotsDisallow = array_key_exists('disallow', $rawRobots)
      ? self::normalizeStringList($rawRobots['disallow'], true)
      : $def['robots']['disallow'];
    $userAgent = trim(str_replace(["\r", "\n", "\0"], '', (string)($rawRobots['user_agent'] ?? $def['robots']['user_agent'])));
    if ($userAgent === '') {
      $userAgent = '*';
    }

    $rawSitemap = is_array($raw['sitemap'] ?? null) ? $raw['sitemap'] : [];
    $sitemapExcludes = array_key_exists('exclude_routes', $rawSitemap)
      ? self::normalizeStringList($rawSitemap['exclude_routes'], true)
      : $def['sitemap']['exclude_routes'];

    $allowedFreq = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];
    $defFreq = strtolower(trim((string)($rawSitemap['default_changefreq'] ?? $def['sitemap']['default_changefreq'])));
    if (!in_array($defFreq, $allowedFreq, true)) {
      $defFreq = 'weekly';
    }
    $defPrioFloat = max(0.0, min(1.0, (float)($rawSitemap['default_priority'] ?? $def['sitemap']['default_priority'])));
    $defPrio = number_format($defPrioFloat, 1, '.', '');

    $routeOptions = [];
    $rawRouteOpts = is_array($rawSitemap['route_options'] ?? null) ? $rawSitemap['route_options'] : $def['sitemap']['route_options'];
    foreach ($rawRouteOpts as $rPath => $rCfg) {
      if (!is_string($rPath) || !is_array($rCfg)) {
        continue;
      }
      $normPath = '/' . ltrim(trim($rPath), '/');
      if ($normPath === '//') {
        $normPath = '/';
      }
      $freq = strtolower(trim((string)($rCfg['changefreq'] ?? $defFreq)));
      if (!in_array($freq, $allowedFreq, true)) {
        $freq = $defFreq;
      }
      $prio = number_format(max(0.0, min(1.0, (float)($rCfg['priority'] ?? $defPrioFloat))), 1, '.', '');
      $entry = ['changefreq' => $freq, 'priority' => $prio];
      if (!empty($rCfg['lastmod']) && is_string($rCfg['lastmod'])) {
        $entry['lastmod'] = trim(strip_tags($rCfg['lastmod']));
      }
      $routeOptions[$normPath] = $entry;
    }

    $rawPerson = is_array($raw['person_schema'] ?? null) ? $raw['person_schema'] : [];
    $personName = trim(strip_tags((string)($rawPerson['name'] ?? $def['person_schema']['name'])));

    $noIndexHosts = array_key_exists('no_index_hosts', $raw)
      ? self::normalizeStringList($raw['no_index_hosts'], false)
      : $def['no_index_hosts'];
    $noIndexRoutes = array_key_exists('no_index_routes', $raw)
      ? self::normalizeStringList($raw['no_index_routes'], true)
      : $def['no_index_routes'];

    $titleTemplate = trim(strip_tags((string)($raw['title_template'] ?? $def['title_template'])));
    if ($titleTemplate === '') {
      $titleTemplate = '{title}';
    }

    return [
      'site_name'           => trim(strip_tags((string)($raw['site_name'] ?? $def['site_name']))),
      'site_url'            => $siteUrl,
      'title_template'      => $titleTemplate,
      'description'         => trim(strip_tags((string)($raw['description'] ?? $def['description']))),
      'keywords'            => $keywords,
      'author'              => trim(strip_tags((string)($raw['author'] ?? $def['author']))),
      'default_robots'      => trim(strip_tags((string)($raw['default_robots'] ?? $def['default_robots']))) ?: 'index, follow',
      'og_locale'           => trim(strip_tags((string)($raw['og_locale'] ?? $def['og_locale']))) ?: 'es',
      'og_type'             => trim(strip_tags((string)($raw['og_type'] ?? $def['og_type']))) ?: 'website',
      'og_image'            => trim(str_replace(["\r", "\n", "\0"], '', (string)($raw['og_image'] ?? $def['og_image']))),
      'twitter_card'        => trim(strip_tags((string)($raw['twitter_card'] ?? $def['twitter_card']))) ?: 'summary_large_image',
      'twitter_site'        => trim(strip_tags((string)($raw['twitter_site'] ?? $def['twitter_site']))),
      'no_index_hosts'      => $noIndexHosts,
      'no_index_routes'     => $noIndexRoutes,
      'auto_routes_enabled' => array_key_exists('auto_routes_enabled', $raw)
        ? filter_var($raw['auto_routes_enabled'], FILTER_VALIDATE_BOOLEAN)
        : (bool)$def['auto_routes_enabled'],
      'robots'              => [
        'user_agent'      => $userAgent,
        'allow'           => $robotsAllow,
        'disallow'        => $robotsDisallow,
        'include_sitemap' => array_key_exists('include_sitemap', $rawRobots)
          ? filter_var($rawRobots['include_sitemap'], FILTER_VALIDATE_BOOLEAN)
          : (bool)$def['robots']['include_sitemap'],
        'custom_rules'    => trim(str_replace("\0", '', (string)($rawRobots['custom_rules'] ?? $def['robots']['custom_rules']))),
      ],
      'sitemap'             => [
        'exclude_routes'     => $sitemapExcludes,
        'default_changefreq' => $defFreq,
        'default_priority'   => $defPrio,
        'route_options'      => $routeOptions,
      ],
      'person_schema'       => [
        'enabled'    => array_key_exists('enabled', $rawPerson)
          ? filter_var($rawPerson['enabled'], FILTER_VALIDATE_BOOLEAN)
          : ($personName !== ''),
        'name'       => $personName,
        'url'        => trim(str_replace(["\r", "\n", "\0"], '', (string)($rawPerson['url'] ?? $def['person_schema']['url']))),
        'jobTitle'   => trim(strip_tags((string)($rawPerson['jobTitle'] ?? $def['person_schema']['jobTitle']))),
        'knowsAbout' => trim(strip_tags((string)($rawPerson['knowsAbout'] ?? $def['person_schema']['knowsAbout']))),
      ],
    ];
  }

  /**
   * Carga la configuración SEO global combinando `App/Config/seo.json` con los defaults del proyecto.
   *
   * @param string|null $basePath    Ruta raíz opcional.
   * @param bool        $forceReload Fuerza recarga desde disco.
   * @return array<string, mixed>
   */
  public static function loadGlobalConfig(?string $basePath = null, bool $forceReload = false): array
  {
    $root = self::resolveBasePath($basePath);
    if (!$forceReload && self::$globalConfigCache !== null && ($basePath === null || self::$globalConfigCacheRoot === $root)) {
      return self::$globalConfigCache;
    }

    $file = $root . '/' . self::CONFIG_REL;
    $raw = [];
    if (is_file($file)) {
      $content = @file_get_contents($file);
      $decoded = is_string($content) && trim($content) !== '' ? json_decode($content, true) : null;
      if (is_array($decoded)) {
        $raw = $decoded;
      }
    }

    $normalized = self::normalizeGlobalConfig($raw);
    self::$globalConfigCache = $normalized;
    self::$globalConfigCacheRoot = $root;
    return $normalized;
  }

  /**
   * Guarda de forma atómica la configuración SEO global en `App/Config/seo.json`.
   *
   * @param array<string, mixed> $config   Configuración a guardar.
   * @param string|null          $basePath Ruta raíz opcional.
   * @return array<string, mixed>
   */
  public static function saveGlobalConfig(array $config, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $file = $root . '/' . self::CONFIG_REL;
    $normalized = self::normalizeGlobalConfig($config);

    if (class_exists(\Base\Module\Security\AccessBlocker::class)) {
      \Base\Module\Security\AccessBlocker::updateJsonTransaction(
        $file,
        $normalized,
        static function (array &$data, bool &$dirty) use ($normalized): void {
          $data = $normalized;
          $dirty = true;
        }
      );
    } else {
      $dir = dirname($file);
      if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
      }
      @file_put_contents($file, (string)json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    self::$globalConfigCache = $normalized;
    self::$globalConfigCacheRoot = $root;
    return $normalized;
  }

  /**
   * Configura dinámicamente todo el SEO desde un controlador (hereda cualquier campo omitido del global).
   *
   * @param array<string, mixed> $options Claves soportadas: title, description, keywords, author, canonical, robots,
   *                                      image, image_width, image_height, type, site_name, link/url, locale,
   *                                      twitter_card, twitter_site, open_graph, schema, schemas.
   * @return void
   */
  public static function configure(array $options): void
  {
    if (isset($options['title']) && is_string($options['title']) && $options['title'] !== '') {
      self::setTitle($options['title']);
    }
    if (isset($options['description']) && is_string($options['description']) && $options['description'] !== '') {
      self::setMetaDescription($options['description']);
    }
    if (array_key_exists('keywords', $options)) {
      self::setKeywords($options['keywords']);
    }
    if (isset($options['author']) && is_string($options['author'])) {
      self::setAuthor($options['author']);
    }
    if (isset($options['canonical']) && is_string($options['canonical']) && $options['canonical'] !== '') {
      self::setCanonical($options['canonical']);
    }
    if (isset($options['robots']) && is_string($options['robots']) && $options['robots'] !== '') {
      self::setRobotsMeta($options['robots']);
    }

    $ogInput = is_array($options['open_graph'] ?? null) ? $options['open_graph'] : [];
    foreach (['title', 'site_name', 'image', 'image_width', 'image_height', 'type', 'locale', 'twitter_card', 'twitter_site'] as $ogKey) {
      if (isset($options[$ogKey]) && !isset($ogInput[$ogKey])) {
        $ogInput[$ogKey] = $options[$ogKey];
      }
    }
    if (isset($options['description']) && !isset($ogInput['content']) && !isset($ogInput['description'])) {
      $ogInput['content'] = $options['description'];
    }
    if (isset($options['link']) && !isset($ogInput['link'])) {
      $ogInput['link'] = $options['link'];
    } elseif (isset($options['url']) && !isset($ogInput['link'])) {
      $ogInput['link'] = $options['url'];
    } elseif (isset($options['canonical']) && !isset($ogInput['link'])) {
      $ogInput['link'] = $options['canonical'];
    }
    if (!empty($ogInput)) {
      self::setOpenGraph($ogInput);
    }

    if (isset($options['schema']) && is_array($options['schema']) && !empty($options['schema'])) {
      self::addSchema($options['schema']);
    }
    if (isset($options['schemas']) && is_array($options['schemas'])) {
      foreach ($options['schemas'] as $sch) {
        if (is_array($sch) && !empty($sch)) {
          self::addSchema($sch);
        }
      }
    }
  }

  /**
   * Establece palabras clave SEO para la página actual.
   *
   * @param string|array<int, string> $keywords Palabras clave.
   * @return void
   */
  public static function setKeywords(string|array $keywords): void
  {
    $clean = is_array($keywords)
      ? implode(', ', self::normalizeStringList($keywords, false))
      : trim(strip_tags($keywords));
    self::$keywords = $clean;
  }

  /**
   * Genera la etiqueta `<meta name="keywords">` usando el valor del controlador o el global.
   */
  public static function metaKeywords(?string $override = null): string
  {
    $val = $override;
    if ($val === null) {
      $val = self::$keywords;
    }
    if ($val === null) {
      $global = self::loadGlobalConfig();
      $val = (string)($global['keywords'] ?? '');
    }
    $clean = trim(strip_tags((string)$val));
    if ($clean === '') {
      return '';
    }
    return '<meta name="keywords" content="' . htmlspecialchars($clean, ENT_QUOTES, 'UTF-8') . '">';
  }

  /**
   * Establece el autor de la página actual.
   */
  public static function setAuthor(string $author): void
  {
    self::$author = trim(strip_tags($author));
  }

  /**
   * Genera la etiqueta `<meta name="author">` usando el valor del controlador o el global.
   */
  public static function metaAuthor(?string $override = null): string
  {
    $val = $override ?? self::$author ?? (string)(self::loadGlobalConfig()['author'] ?? '');
    $clean = trim(strip_tags((string)$val));
    if ($clean === '') {
      return '';
    }
    return '<meta name="author" content="' . htmlspecialchars($clean, ENT_QUOTES, 'UTF-8') . '">';
  }

  /**
   * Establece una URL canónica personalizada para la petición actual.
   */
  public static function setCanonical(string $url): void
  {
    self::$canonicalOverride = trim(str_replace(["\r", "\n", "\0"], '', $url));
  }

  /**
   * Resuelve la URL canónica limpia combinando override > `seo.json['site_url']` > `DOMAIN`.
   */
  public static function canonicalUrl(?string $currentUri = null): string
  {
    if (self::$canonicalOverride !== null && self::$canonicalOverride !== '') {
      return self::makeAbsoluteUrl(self::$canonicalOverride);
    }

    $uri = $currentUri ?? (string)($_SERVER['REDIRECT_URL'] ?? $_SERVER['REQUEST_URI'] ?? '/');
    $uri = str_replace(["\r", "\n", "\0"], '', $uri);
    if (($qPos = strpos($uri, '?')) !== false) {
      $uri = substr($uri, 0, $qPos);
    }

    $global = self::loadGlobalConfig();
    $base = !empty($global['site_url']) ? rtrim((string)$global['site_url'], '/') : (defined('DOMAIN') ? rtrim((string)DOMAIN, '/') : '');
    if ($base === '') {
      return '/' . ltrim($uri, '/');
    }
    $full = $base . '/' . ltrim($uri, '/');
    return (string)preg_replace('#(?<!:)//+#', '/', $full);
  }

  /**
   * Establece la directiva `<meta name="robots">` para la petición actual.
   */
  public static function setRobotsMeta(string $directives): void
  {
    self::$robotsMetaOverride = trim(strip_tags($directives));
  }

  /**
   * Agrega un bloque Schema JSON-LD específico para la petición actual.
   *
   * @param array<string, mixed> $schemaData Datos estructurados JSON-LD.
   */
  public static function addSchema(array $schemaData): void
  {
    if (!empty($schemaData)) {
      self::$customSchemas[] = $schemaData;
    }
  }

  /**
   * Renderiza todos los bloques JSON-LD adicionales registrados en la petición actual.
   */
  public static function renderCustomSchemas(): string
  {
    if (empty(self::$customSchemas)) {
      return '';
    }
    $out = '';
    foreach (self::$customSchemas as $schema) {
      $out .= self::schemaJson($schema);
    }
    return $out;
  }

  /**
   * Obtiene el título de la página.
   *
   * Prioriza override directo > título de controlador (`setTitle`) > ruta actual / nombre global.
   *
   * @param string $override Título a usar directamente (sin guardar).
   * @return string Título formateado.
   */
  public static function title(string $override = ''): string
  {
    $global = self::loadGlobalConfig();
    $siteName = trim((string)($global['site_name'] ?? '')) ?: (defined('NAME_SITE') ? (string)NAME_SITE : 'Sitio Web');
    $template = trim((string)($global['title_template'] ?? ''));

    if ($override !== '') {
      return ucwords($override);
    }

    if (self::$customTitle !== null) {
      $rawTitle = self::$customTitle;
      if ($template !== '' && str_contains($template, '{title}') && !str_contains(mb_strtolower($rawTitle), mb_strtolower($siteName))) {
        return str_replace(['{title}', '{site_name}'], [$rawTitle, $siteName], $template);
      }
      return ucwords($rawTitle);
    }

    // Generar desde la URL (limpiando prefijo de idioma si MULTILANG está activo)
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    if (class_exists(LangModule::class) && LangModule::isMultilang()) {
      $uri = LangModule::stripLocalePrefix($uri);
    }

    $titles = trim($uri, '/');
    $titles = explode('/', $titles);
    $title = array_pop($titles) ?: '';
    $title = explode('-', $title);
    $title = implode(' ', $title);

    // Limpiar query strings
    if (strpos($title, '?') !== false) {
      $title = substr($title, 0, strpos($title, '?'));
    }

    // Si está vacío o es la raíz, usar nombre del sitio
    if ($title === '' || $uri === '/') {
      return ucwords($siteName);
    }

    $computed = ucwords($title);
    if ($template !== '' && str_contains($template, '{title}') && !str_contains(mb_strtolower($computed), mb_strtolower($siteName))) {
      return str_replace(['{title}', '{site_name}'], [$computed, $siteName], $template);
    }
    return $computed;
  }

  /**
   * Establece una descripción personalizada para la página.
   * 
   * @param string $desc Descripción personalizada.
   * @return void
   */
  public static function setMetaDescription(string $desc): void
  {
    // Limpiar y truncar
    $content = strip_tags($desc);
    $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $words = explode(' ', $content);
    $content = implode(' ', array_slice($words, 0, 27));

    self::$description = '<meta name="description" content="' . htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . '">';
  }

  /**
   * Obtiene la etiqueta meta description.
   * 
   * Si se estableció una descripción con setMetaDescription(), la devuelve.
   * De lo contrario, usa la descripción global (`seo.json` o `DESCRIPTION`).
   * 
   * @param string|null $override Descripción a usar directamente (sin guardar).
   * @return string Etiqueta meta o string vacío.
   */
  public static function metaDescription(?string $override = null): string
  {
    // Si hay descripción personalizada guardada, usarla
    if (self::$description !== null && $override === null) {
      return self::$description;
    }

    $globalDesc = (string)(self::loadGlobalConfig()['description'] ?? '');
    $content = $override ?? ($globalDesc !== '' ? $globalDesc : (defined('DESCRIPTION') ? DESCRIPTION : ''));

    if (empty($content)) {
      return '';
    }

    // Limpiar y truncar
    $content = strip_tags($content);
    $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $words = explode(' ', $content);
    $content = implode(' ', array_slice($words, 0, 27));

    $tag = '<meta name="description" content="' . htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . '">';

    // Solo guardar si viene del default
    if ($override === null) {
      self::$description = $tag;
    }

    return $tag;
  }

  /**
   * Establece las etiquetas Open Graph personalizadas.
   * 
   * @param array $config Configuración:
   *   - title: string - Título del contenido
   *   - content: string - Descripción
   *   - image: string - URL de la imagen
  /**
   * Convierte una URL relativa o mal construida en una URL absoluta limpia.
   * 
   * @param string $url URL relativa o absoluta.
   * @return string URL absoluta sin barras dobles redundantes.
   */
  public static function makeAbsoluteUrl(string $url): string
  {
    if (empty($url)) {
      return '';
    }

    if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
      return preg_replace('#(?<!:)//+#', '/', $url);
    }

    $domain = defined('DOMAIN') ? DOMAIN : (defined('URL') ? URL : '');
    if (empty($domain) && isset($_SERVER['HTTP_HOST'])) {
      $scheme = SecurityModule::isHttpsRequest() ? 'https' : 'http';
      $domain = $scheme . '://' . $_SERVER['HTTP_HOST'];
    }

    $full = rtrim($domain, '/') . '/' . ltrim($url, '/');
    return preg_replace('#(?<!:)//+#', '/', $full);
  }

  /**
   * Establece las etiquetas Open Graph personalizadas.
   * 
   * @param array $config Configuración:
   *   - title: string - Título del contenido
   *   - site_name: string - Nombre del sitio/marca (ej: "Sitio Web")
   *   - content: string - Descripción
   *   - image: string - URL de la imagen
   *   - image_width: int|string - Ancho de la imagen (default: 1200)
   *   - image_height: int|string - Alto de la imagen (default: 630)
   *   - link: string - URL del contenido
   *   - type: string - Tipo (article, website). Default: website
   * @return void
   */
  /**
   * Construye el bloque HTML de etiquetas Open Graph y Twitter Cards con escape consistente.
   */
  private static function renderOpenGraphBlock(array $config, bool $hasOverride = true): string
  {
    $global = self::loadGlobalConfig();
    $logo = defined('LOGO') ? LOGO : '';
    $siteUrlGlobal = !empty($global['site_url']) ? (string)$global['site_url'] : '';
    $linkOg = defined('LINK_OG') ? LINK_OG : ($siteUrlGlobal !== '' ? $siteUrlGlobal : (defined('DOMAIN') ? DOMAIN : ''));
    $imgOg = !empty($global['og_image']) ? (string)$global['og_image'] : (defined('IMG_OG') ? IMG_OG : '');
    $nameSite = !empty($global['site_name'])
      ? (string)$global['site_name']
      : (defined('NAME_SITE') && !empty(NAME_SITE) ? NAME_SITE : 'Sitio Web');
    $description = !empty($global['description'])
      ? (string)$global['description']
      : (defined('DESCRIPTION') ? DESCRIPTION : '');

    $defaultOgLocale = class_exists(LangModule::class) && LangModule::isMultilang()
      ? LangModule::getOgLocale()
      : (!empty($global['og_locale']) ? (string)$global['og_locale'] : (defined('OG_LOCALE') && !empty(OG_LOCALE) ? OG_LOCALE : 'es_CL'));

    $defaultOgType = !empty($global['og_type']) ? (string)$global['og_type'] : 'website';
    $defaultTwitterCard = !empty($global['twitter_card']) ? (string)$global['twitter_card'] : 'summary_large_image';
    $defaultTwitterSite = !empty($global['twitter_site']) ? (string)$global['twitter_site'] : '';

    $siteNameRaw = $hasOverride ? ($config['site_name'] ?? $config['siteName'] ?? $nameSite) : $nameSite;
    $localeRaw = $hasOverride ? ($config['locale'] ?? $defaultOgLocale) : $defaultOgLocale;
    $titleRaw = $hasOverride ? ($config['title'] ?? $nameSite) : $nameSite;
    $contentRaw = $hasOverride ? ($config['content'] ?? $config['description'] ?? $description) : $description;
    $rawImage = $hasOverride ? ($config['image'] ?? $imgOg) : $imgOg;
    $rawLink = $hasOverride ? ($config['link'] ?? $config['url'] ?? $linkOg) : $linkOg;
    $typeRaw = $hasOverride ? ($config['type'] ?? $defaultOgType) : $defaultOgType;
    $twitterCardRaw = $hasOverride ? ($config['twitter_card'] ?? $defaultTwitterCard) : $defaultTwitterCard;
    $twitterSiteRaw = $hasOverride ? ($config['twitter_site'] ?? $defaultTwitterSite) : $defaultTwitterSite;

    $widthRaw = $hasOverride
      ? ($config['image_width'] ?? $config['img_width'] ?? (is_array($config['image_size'] ?? null) ? ($config['image_size'][0] ?? '1200') : ($config['image_size'] ?? '1200')))
      : '1200';
    $heightRaw = $hasOverride
      ? ($config['image_height'] ?? $config['img_height'] ?? (is_array($config['image_size'] ?? null) ? ($config['image_size'][1] ?? '630') : ($config['image_size'] ?? '630')))
      : '630';

    $esc = static fn(mixed $val): string => htmlspecialchars(strip_tags((string)$val), ENT_QUOTES, 'UTF-8');

    $siteName = $esc($siteNameRaw);
    $locale = $esc($localeRaw);
    $title = $esc($titleRaw);
    $content = $esc($contentRaw);
    $alternateTags = self::buildOgLocaleAlternateTags();
    $image = !empty($rawImage) ? $esc(self::makeAbsoluteUrl((string)$rawImage)) : '';
    $link = $esc(self::makeAbsoluteUrl((string)$rawLink));
    $logoAbs = !empty($logo) ? $esc(self::makeAbsoluteUrl((string)$logo)) : '';
    $imageWidth = $esc((string)$widthRaw);
    $imageHeight = $esc((string)$heightRaw);
    $type = $esc($typeRaw);
    $twitterCard = $esc($twitterCardRaw);
    $twitterSite = $esc($twitterSiteRaw);
    $rawLinkAbs = self::makeAbsoluteUrl((string)$rawLink);
    $domainHostRaw = !empty($rawLinkAbs) ? (string)(parse_url($rawLinkAbs, PHP_URL_HOST) ?? '') : (defined('DOMAIN') ? (string)(parse_url((string)DOMAIN, PHP_URL_HOST) ?? '') : '');
    $domainHost = $esc($domainHostRaw);

    return '<meta property="og:site_name" content="' . $siteName . '" />
        <meta property="og:locale" content="' . $locale . '" />' . $alternateTags . '
        ' . (!empty($logoAbs) ? '<meta property="og:logo" content="' . $logoAbs . '" />' : '') . '
        <meta property="og:title" content="' . $title . '" />
        <meta property="og:description" content="' . $content . '" />
        ' . (!empty($image) ? '<meta property="og:image" content="' . $image . '" />' : '') . '
        ' . (!empty($image) ? '<meta property="og:image:width" content="' . $imageWidth . '" />' : '') . '
        ' . (!empty($image) ? '<meta property="og:image:height" content="' . $imageHeight . '" />' : '') . '
        <meta property="og:url" content="' . $link . '" />
        <meta property="og:type" content="' . $type . '" />
        
        <meta name="twitter:card" content="' . $twitterCard . '" />
        ' . (!empty($twitterSite) ? '<meta name="twitter:site" content="' . $twitterSite . '" />' : '') . '
        ' . (!empty($domainHost) ? '<meta name="twitter:domain" content="' . $domainHost . '" />' : '') . '
        <meta name="twitter:title" content="' . $title . '" />
        <meta name="twitter:description" content="' . $content . '" />
        ' . (!empty($image) ? '<meta name="twitter:image" content="' . $image . '" />' : '') . '
        <meta name="twitter:url" content="' . $link . '" />';
  }

  public static function setOpenGraph(array $config): void
  {
    self::$openGraphTags = self::renderOpenGraphBlock($config, true);
  }

  /**
   * Obtiene las etiquetas Open Graph y Twitter Cards.
   * 
   * Si se establecieron con setOpenGraph(), devuelve esas.
   * De lo contrario, genera con valores por defecto.
   * 
   * @param array|null $override Configuración para uso directo (sin guardar).
   * @return string Etiquetas meta generadas.
   */
  public static function openGraph(?array $override = null): string
  {
    // Si hay tags guardadas y no hay override, usarlas
    if (self::$openGraphTags !== null && $override === null) {
      return self::$openGraphTags;
    }

    $tags = self::renderOpenGraphBlock($override ?? [], $override !== null);

    // Solo guardar si es default
    if ($override === null) {
      self::$openGraphTags = $tags;
    }

    return $tags;
  }

  /**
   * Obtiene las etiquetas Open Graph configuradas.
   * 
   * @return string|null Etiquetas o null si no están configuradas.
   */
  public static function getOpenGraphTags(): ?string
  {
    return self::$openGraphTags;
  }

  /**
   * Verifica si hay descripción configurada.
   * 
   * @return bool True si hay descripción.
   */
  public static function hasDescription(): bool
  {
    return self::$description !== null;
  }

  /**
   * Genera las etiquetas <link rel="alternate" hreflang="..."> y x-default para la URI actual
   * cuando el modo multiidioma (MULTILANG) está activo.
   *
   * @param string|null $uri URI opcional (por defecto usa la URI de la solicitud actual).
   * @return string Etiquetas HTML <link rel="alternate" hreflang="..."> o string vacío si MULTILANG es false.
   */
  public static function hreflang(?string $uri = null): string
  {
    if (!class_exists(LangModule::class) || !LangModule::isMultilang()) {
      return '';
    }

    $available = LangModule::available();
    if (count($available) < 1) {
      return '';
    }

    if ($uri === null) {
      $uri = $_SERVER['REDIRECT_URL'] ?? $_SERVER['REQUEST_URI'] ?? '/';
      if (($qPos = strpos($uri, '?')) !== false) {
        $uri = substr($uri, 0, $qPos);
      }
    }

    $cleanPath = LangModule::stripLocalePrefix($uri);
    $tags = '';

    foreach ($available as $loc) {
      $altUrl = htmlspecialchars(LangModule::localizedUrl($cleanPath, $loc, true), ENT_QUOTES, 'UTF-8');
      $safeLoc = htmlspecialchars(str_replace('_', '-', $loc), ENT_QUOTES, 'UTF-8');
      $tags .= '<link rel="alternate" hreflang="' . $safeLoc . '" href="' . $altUrl . '">' . "\n";
    }

    $defaultLoc = LangModule::defaultLocale();
    $defaultUrl = htmlspecialchars(LangModule::localizedUrl($cleanPath, $defaultLoc, true), ENT_QUOTES, 'UTF-8');
    $tags .= '<link rel="alternate" hreflang="x-default" href="' . $defaultUrl . '">';

    return $tags;
  }

  /**
   * Construye las etiquetas <meta property="og:locale:alternate" content="...">
   * para todos los idiomas habilitados distintos al activo cuando MULTILANG=true.
   *
   * @return string
   */
  private static function buildOgLocaleAlternateTags(): string
  {
    if (!class_exists(LangModule::class) || !LangModule::isMultilang()) {
      return '';
    }

    $current = LangModule::getLocale();
    $available = LangModule::available();
    $out = '';

    foreach ($available as $loc) {
      if ($loc === $current) {
        continue;
      }
      $ogLoc = htmlspecialchars(LangModule::getOgLocale($loc), ENT_QUOTES, 'UTF-8');
      $out .= "\n        " . '<meta property="og:locale:alternate" content="' . $ogLoc . '" />';
    }

    return $out;
  }

  // ============================================
  // MÉTODOS PARA SITEMAP.XML
  // ============================================

  /**
   * Construye el contenido XML del sitemap sin enviarlo ni terminar la ejecución.
   *
   * @param array|null  $excludeRoutes   Rutas a excluir (null usa `seo.json`).
   * @param array|null  $routeOptions    Opciones por ruta (null usa `seo.json`).
   * @param string|null $baseUrlOverride Dominio base explícito opcional.
   * @param array|null  $routesOverride  Lista de rutas manuales (si null lee `Route::getRoutes()`).
   * @param string|null $basePath        Ruta raíz para cargar `seo.json`.
   * @return string XML completo del sitemap.
   */
  public static function buildSitemapXml(
    ?array $excludeRoutes = null,
    ?array $routeOptions = null,
    ?string $baseUrlOverride = null,
    ?array $routesOverride = null,
    ?string $basePath = null
  ): string {
    $global = self::loadGlobalConfig($basePath);
    $sitemapCfg = is_array($global['sitemap'] ?? null) ? $global['sitemap'] : [];

    if ($excludeRoutes === null) {
      $excludeRoutes = is_array($sitemapCfg['exclude_routes'] ?? null) ? $sitemapCfg['exclude_routes'] : [];
    }
    if ($routeOptions === null) {
      $routeOptions = is_array($sitemapCfg['route_options'] ?? null) ? $sitemapCfg['route_options'] : [];
    }

    $defaultFreq = (string)($sitemapCfg['default_changefreq'] ?? '');
    $defaultPriority = (string)($sitemapCfg['default_priority'] ?? '');

    $routes = $routesOverride ?? Route::getRoutes();
    $isMultilang = class_exists(LangModule::class) && LangModule::isMultilang();
    $langConfig = $isMultilang ? LangModule::getConfig() : [];
    $useUrlPrefix = $isMultilang && !empty($langConfig['url_prefix']);
    $availableLocales = $useUrlPrefix ? LangModule::available() : [''];

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    if ($useUrlPrefix && count($availableLocales) > 1) {
      $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
    } else {
      $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    }

    $resolvedGlobalUrl = !empty($global['site_url']) ? (string)$global['site_url'] : '';
    $baseUrl = rtrim($baseUrlOverride ?: ($resolvedGlobalUrl !== '' ? $resolvedGlobalUrl : (defined('URL') ? URL : (defined('DOMAIN') ? DOMAIN : 'http://localhost'))), '/');

    $excludeRoutes = array_map(static function ($route): string {
      return '/' . ltrim((string)$route, '/');
    }, $excludeRoutes);

    $normalizedRouteOptions = [];
    foreach ($routeOptions as $key => $value) {
      $normalizedRouteOptions['/' . ltrim((string)$key, '/')] = $value;
    }

    $processedRoutes = [];

    $appendUrlNode = function (string $uri) use (&$xml, $baseUrl, $normalizedRouteOptions, $useUrlPrefix, $availableLocales, $defaultFreq, $defaultPriority): void {
      $localesToEmit = ($useUrlPrefix && !empty($availableLocales)) ? $availableLocales : [''];

      foreach ($localesToEmit as $loc) {
        if ($loc !== '' && class_exists(LangModule::class)) {
          $relUrl = LangModule::localizedUrl($uri, $loc, false);
          $url = $baseUrl . $relUrl;
        } else {
          $url = $baseUrl . ($uri === '/' ? '/' : $uri);
        }

        $xml .= "  <url>\n";
        $xml .= '    <loc>' . htmlspecialchars($url, ENT_XML1, 'UTF-8') . "</loc>\n";

        if ($useUrlPrefix && count($availableLocales) > 1 && class_exists(LangModule::class)) {
          foreach ($availableLocales as $altLoc) {
            $altFull = $baseUrl . LangModule::localizedUrl($uri, $altLoc, false);
            $safeHreflang = htmlspecialchars(str_replace('_', '-', $altLoc), ENT_XML1, 'UTF-8');
            $xml .= '    <xhtml:link rel="alternate" hreflang="' . $safeHreflang . '" href="' . htmlspecialchars($altFull, ENT_XML1, 'UTF-8') . "\" />\n";
          }
          $defFull = $baseUrl . LangModule::localizedUrl($uri, LangModule::defaultLocale(), false);
          $xml .= '    <xhtml:link rel="alternate" hreflang="x-default" href="' . htmlspecialchars($defFull, ENT_XML1, 'UTF-8') . "\" />\n";
        }

        $options = is_array($normalizedRouteOptions[$uri] ?? null) ? $normalizedRouteOptions[$uri] : [];
        if (isset($options['lastmod']) && $options['lastmod'] !== '') {
          $xml .= '    <lastmod>' . htmlspecialchars((string)$options['lastmod'], ENT_XML1, 'UTF-8') . "</lastmod>\n";
        }
        $freq = (string)($options['changefreq'] ?? $defaultFreq);
        if ($freq !== '') {
          $xml .= '    <changefreq>' . htmlspecialchars($freq, ENT_XML1, 'UTF-8') . "</changefreq>\n";
        }
        $prio = (string)($options['priority'] ?? $defaultPriority);
        if ($prio !== '') {
          $xml .= '    <priority>' . htmlspecialchars($prio, ENT_XML1, 'UTF-8') . "</priority>\n";
        }

        $xml .= "  </url>\n";
      }
    };

    foreach ($routes as $route) {
      if (strtoupper((string)($route['method'] ?? 'GET')) !== 'GET') {
        continue;
      }

      $uri = (string)($route['uri'] ?? '/');
      if (strpos($uri, ':') !== false || str_starts_with($uri, '/_frame/')) {
        continue;
      }

      $uri = '/' . ltrim($uri, '/');
      if ($uri === '//') {
        $uri = '/';
      }

      $isExcluded = false;
      foreach ($excludeRoutes as $excluded) {
        if ($uri === $excluded || (str_ends_with($excluded, '*') && str_starts_with($uri, rtrim($excluded, '*')))) {
          $isExcluded = true;
          break;
        }
      }

      if ($isExcluded) {
        continue;
      }

      $processedRoutes[$uri] = true;
      $appendUrlNode($uri);
    }

    foreach ($normalizedRouteOptions as $uri => $options) {
      if (isset($processedRoutes[$uri])) {
        continue;
      }

      $isExcluded = false;
      foreach ($excludeRoutes as $excluded) {
        if ($uri === $excluded || (str_ends_with($excluded, '*') && str_starts_with($uri, rtrim($excluded, '*')))) {
          $isExcluded = true;
          break;
        }
      }

      if ($isExcluded) {
        continue;
      }

      $appendUrlNode($uri);
    }

    $xml .= '</urlset>';
    return $xml;
  }

  /**
   * Genera e imprime el sitemap.xml automáticamente.
   * Si MULTILANG está activo con url_prefix, emite las variantes por idioma e incluye xhtml:link hreflang.
   *
   * @param array|null $excludeRoutes Rutas a excluir del sitemap (null usa `seo.json`).
   * @param array|null $routeOptions  Opciones SEO específicas por ruta.
   * @return string El contenido XML del sitemap (impreso).
   */
  public static function sitemap(?array $excludeRoutes = null, ?array $routeOptions = null): string
  {
    $xml = self::buildSitemapXml($excludeRoutes, $routeOptions);
    if (!headers_sent()) {
      header('Content-Type: application/xml; charset=UTF-8');
    }
    return (string)print $xml;
  }

  // ============================================
  // MÉTODOS PARA ROBOTS.TXT
  // ============================================

  /**
   * Construye el texto de `robots.txt` sin enviar cabeceras ni ejecutar `exit`.
   *
   * @param array<string, mixed>|null $overrideCfg Configuración opcional (o null para usar `seo.json`).
   * @param string|null               $basePath    Ruta raíz opcional.
   * @return string
   */
  public static function buildRobotsTxt(?array $overrideCfg = null, ?string $basePath = null): string
  {
    $global = $overrideCfg !== null ? self::normalizeGlobalConfig($overrideCfg) : self::loadGlobalConfig($basePath);
    $robotsCfg = is_array($global['robots'] ?? null) ? $global['robots'] : [];

    $userAgent = (string)($robotsCfg['user_agent'] ?? '*');
    $allow = is_array($robotsCfg['allow'] ?? null) ? $robotsCfg['allow'] : [];
    $disallow = is_array($robotsCfg['disallow'] ?? null) ? $robotsCfg['disallow'] : [];
    $includeSitemap = array_key_exists('include_sitemap', $robotsCfg) ? (bool)$robotsCfg['include_sitemap'] : true;
    $customRules = trim((string)($robotsCfg['custom_rules'] ?? ''));

    $baseUrl = rtrim(!empty($global['site_url']) ? (string)$global['site_url'] : (defined('DOMAIN') ? (string)DOMAIN : 'http://localhost'), '/');
    $content = "User-agent: {$userAgent}\n";

    foreach ($allow as $path) {
      $path = '/' . ltrim((string)$path, '/');
      $content .= "Allow: {$path}\n";
    }

    foreach ($disallow as $path) {
      $path = '/' . ltrim((string)$path, '/');
      $content .= "Disallow: {$path}\n";
    }

    if ($customRules !== '') {
      $content .= "\n" . $customRules . "\n";
    }

    if ($includeSitemap) {
      $content .= "\nSitemap: " . $baseUrl . "/sitemap.xml\n";
    }

    return trim($content) . "\n";
  }

  /**
   * Genera el contenido de robots.txt dinámicamente.
   *
   * @param array $disallow Array de rutas a bloquear.
   * @param array $allow Array de rutas a permitir explícitamente.
   * @param string $userAgent User-agent a configurar. Por defecto '*'.
   * @param bool $includeSitemap Si se debe incluir la referencia al sitemap.xml.
   * @return void
   */
  public static function robots(
    array $disallow = [],
    array $allow = [],
    string $userAgent = '*',
    bool $includeSitemap = true
  ): void {
    header('Content-Type: text/plain; charset=UTF-8');

    $baseUrl = rtrim(DOMAIN, '/');
    $content = "User-agent: {$userAgent}\n";

    foreach ($allow as $path) {
      $path = '/' . ltrim($path, '/');
      $content .= "Allow: {$path}\n";
    }

    foreach ($disallow as $path) {
      $path = '/' . ltrim($path, '/');
      $content .= "Disallow: {$path}\n";
    }

    $content .= "\n";

    if ($includeSitemap) {
      $content .= "Sitemap: " . $baseUrl . "/sitemap.xml\n";
    }

    echo $content;
    exit;
  }

  /**
   * Genera robots.txt con múltiples configuraciones de user-agent.
   *
   * @param array $rules Array de reglas por user-agent.
   * @param bool $includeSitemap Si se debe incluir la referencia al sitemap.xml.
   * @return void
   */
  public static function robotsAdvanced(
    array $rules,
    bool $includeSitemap = true
  ): void {
    header('Content-Type: text/plain; charset=UTF-8');

    $baseUrl = rtrim(DOMAIN, '/');
    $content = '';

    foreach ($rules as $userAgent => $config) {
      $content .= "User-agent: {$userAgent}\n";

      if (isset($config['allow']) && is_array($config['allow'])) {
        foreach ($config['allow'] as $path) {
          $path = '/' . ltrim($path, '/');
          $content .= "Allow: {$path}\n";
        }
      }

      if (isset($config['disallow']) && is_array($config['disallow'])) {
        foreach ($config['disallow'] as $path) {
          $path = '/' . ltrim($path, '/');
          $content .= "Disallow: {$path}\n";
        }
      }

      $content .= "\n";
    }

    if ($includeSitemap) {
      $content .= "Sitemap: {$baseUrl}/sitemap.xml\n";
    }

    echo $content;
    exit;
  }

  // ============================================
  // MÉTODOS PARA X-ROBOTS-TAG
  // ============================================

  /**
   * Registra rutas que deben tener la cabecera X-Robots-Tag: noindex.
   *
   * @param array $routes Array de rutas a marcar como noindex.
   * @return void
   */
  public static function noindex(array $routes): void
  {
    foreach ($routes as $route) {
      $normalizedRoute = '/' . ltrim($route, '/');
      self::$noindexRoutes[$normalizedRoute] = 'noindex';
    }
  }

  /**
   * Registra rutas con una directiva personalizada de X-Robots-Tag.
   *
   * @param array $routes Array asociativo [ruta => directiva].
   * @return void
   */
  public static function customTag(array $routes): void
  {
    foreach ($routes as $route => $directive) {
      if (!in_array($directive, self::$allowedDirectives, true)) {
        continue;
      }
      $normalizedRoute = '/' . ltrim($route, '/');
      self::$noindexRoutes[$normalizedRoute] = $directive;
    }
  }

  /**
   * Obtiene la directiva X-Robots-Tag para una ruta específica.
   *
   * @param string $uri La URI a verificar.
   * @return string|null La directiva si coincide, null si no.
   */
  public static function getDirective(string $uri): ?string
  {
    $uri = '/' . ltrim(trim($uri, '/'), '/');
    if ($uri === '') {
      $uri = '/';
    }

    foreach (self::$noindexRoutes as $pattern => $directive) {
      if (str_ends_with($pattern, '*')) {
        $prefix = rtrim($pattern, '*');
        if (str_starts_with($uri, $prefix)) {
          return $directive;
        }
      } else {
        if ($uri === $pattern) {
          return $directive;
        }
      }
    }

    return null;
  }

  /**
   * Verifica si la URI actual coincide con alguna ruta registrada.
   *
   * @param string|null $uri Opcional. La URI a verificar.
   * @return bool True si la URI coincide con alguna ruta noindex.
   */
  public static function shouldApplyTag(?string $uri = null): bool
  {
    if ($uri === null) {
      $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    }

    return self::getDirective($uri) !== null;
  }

  /**
   * Aplica la cabecera X-Robots-Tag si la URI actual coincide.
   *
   * @param string|null $uri Opcional. La URI a verificar.
   * @return bool True si se aplicó la cabecera, false si no.
   */
  public static function applyHeaderIfMatch(?string $uri = null): bool
  {
    if ($uri === null) {
      $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    }

    $directive = self::getDirective($uri);

    if ($directive !== null) {
      if (!headers_sent()) {
        header("X-Robots-Tag: {$directive}");
        return true;
      }
    }

    return false;
  }

  /**
   * Aplica la cabecera X-Robots-Tag directamente.
   *
   * @param string $directive La directiva a aplicar. Default: 'noindex'.
   * @return bool True si se aplicó la cabecera.
   */
  public static function applyTag(string $directive = 'noindex'): bool
  {
    if (!in_array($directive, self::$allowedDirectives, true)) {
      $directive = 'noindex';
    }

    if (!headers_sent()) {
      header("X-Robots-Tag: {$directive}");
      return true;
    }

    return false;
  }

  /**
   * Obtiene todas las rutas registradas con sus directivas.
   *
   * @return array Array asociativo [ruta => directiva].
   */
  public static function getRegisteredRoutes(): array
  {
    return self::$noindexRoutes;
  }

  /**
   * Limpia todas las rutas registradas para X-Robots-Tag.
   *
   * @return void
   */
  public static function resetTags(): void
  {
    self::$noindexRoutes = [];
  }

  /**
   * Elimina una ruta específica del registro de tags.
   *
   * @param string $route La ruta a eliminar.
   * @return bool True si se eliminó.
   */
  public static function removeTag(string $route): bool
  {
    $normalizedRoute = '/' . ltrim($route, '/');

    if (isset(self::$noindexRoutes[$normalizedRoute])) {
      unset(self::$noindexRoutes[$normalizedRoute]);
      return true;
    }

    return false;
  }

  // ============================================
  // MÉTODOS PARA LLMS.TXT (AI / LLM OPTIMIZATION)
  // ============================================

  /**
   * Genera el archivo llms.txt en formato Markdown a partir de un arreglo estructurado.
   * Sigue la especificación estándar propuesta para LLMs (AnswerDotAI).
   *
   * @param array $config Arreglo estructurado con las siguientes claves:
   *   - title: string - Título principal del sitio/proyecto (# Título)
   *   - summary: string - Resumen corto (> Resumen)
   *   - details: string (opcional) - Párrafo descriptivo o detalles adicionales
   *   - sections: array (opcional) - Secciones con listas de enlaces:
   *               ['Nombre Sección' => [ ['title' => '', 'url' => '', 'description' => ''] ]]
   *   - full_file: string (opcional) - Ruta o URL hacia el archivo completo llms-full.txt
   * @return void
   */
  public static function llms(array $config): void
  {
    header('Content-Type: text/markdown; charset=UTF-8');

    $baseUrl = rtrim(defined('DOMAIN') ? DOMAIN : '', '/');
    $title = $config['title'] ?? (defined('NAME_SITE') ? NAME_SITE : 'Proyecto');
    $summary = $config['summary'] ?? (defined('DESCRIPTION') ? DESCRIPTION : '');
    $details = $config['details'] ?? '';
    $sections = $config['sections'] ?? [];
    $fullFile = $config['full_file'] ?? null;

    $md = "# {$title}\n\n";

    if (!empty($summary)) {
      $cleanSummary = trim(preg_replace('/\s+/', ' ', strip_tags($summary)));
      $md .= "> {$cleanSummary}\n\n";
    }

    if (!empty($details)) {
      $cleanDetails = trim(strip_tags($details));
      $md .= "{$cleanDetails}\n\n";
    }

    if (!empty($sections) && is_array($sections)) {
      foreach ($sections as $sectionName => $links) {
        $md .= "## {$sectionName}\n\n";
        if (is_array($links)) {
          foreach ($links as $link) {
            $linkTitle = $link['title'] ?? 'Enlace';
            $rawUrl = $link['url'] ?? '/';
            $linkUrl = (str_starts_with($rawUrl, 'http://') || str_starts_with($rawUrl, 'https://'))
              ? $rawUrl
              : $baseUrl . '/' . ltrim($rawUrl, '/');
            $linkDesc = isset($link['description']) && !empty($link['description'])
              ? ': ' . trim($link['description'])
              : '';

            $md .= "- [{$linkTitle}]({$linkUrl}){$linkDesc}\n";
          }
        }
        $md .= "\n";
      }
    }

    if (!empty($fullFile)) {
      $fullFileUrl = (str_starts_with($fullFile, 'http://') || str_starts_with($fullFile, 'https://'))
        ? $fullFile
        : $baseUrl . '/' . ltrim($fullFile, '/');
      $md .= "## Optional\n\n";
      $md .= "- [Full Documentation]({$fullFileUrl}): Archivo de documentación completa para LLMs.\n";
    }

    echo trim($md);
    exit;
  }

  /**
   * Sirve directamente una cadena de texto Markdown cruda para el archivo llms.txt.
   *
   * @param string $markdownContent Contenido en formato Markdown.
   * @return void
   */
  public static function llmsRaw(string $markdownContent): void
  {
    header('Content-Type: text/markdown; charset=UTF-8');
    echo trim($markdownContent);
    exit;
  }

  /**
   * Genera el bloque script JSON-LD a partir de un array de datos.
   *
   * @param array $schemaData Datos estructurados
   * @return string Etiqueta <script type="application/ld+json">...</script>
   */
  public static function schemaJson(array $schemaData): string
  {
    if (empty($schemaData)) {
      return '';
    }
    return "\n" . '<script type="application/ld+json">' . "\n" . json_encode($schemaData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n" . '</script>' . "\n";
  }

  /**
   * Genera el Schema JSON-LD de tipo Person de forma opcional y configurable.
   *
   * @param array $override Valores para sobreescribir name, url, jobTitle, knowsAbout
   * @return string Bloque script JSON-LD o string vacío si no hay nombre configurado
   */
  public static function personSchema(array $override = []): string
  {
    $global = self::loadGlobalConfig();
    $personCfg = is_array($global['person_schema'] ?? null) ? $global['person_schema'] : [];

    if (empty($override) && array_key_exists('enabled', $personCfg) && !$personCfg['enabled']) {
      return '';
    }

    $personName = $override['name'] ?? (!empty($personCfg['name']) ? (string)$personCfg['name'] : (defined('SEO_PERSON_NAME') && !empty(SEO_PERSON_NAME) ? SEO_PERSON_NAME : ($_ENV['SEO_PERSON_NAME'] ?? '')));
    if (empty($personName)) {
      return '';
    }

    $personUrl = $override['url'] ?? (!empty($personCfg['url']) ? (string)$personCfg['url'] : (defined('SEO_PERSON_URL') && !empty(SEO_PERSON_URL) ? SEO_PERSON_URL : ($_ENV['SEO_PERSON_URL'] ?? '')));
    if (empty($personUrl)) {
      $personUrl = !empty($global['site_url']) ? rtrim((string)$global['site_url'], '/') . '/' : (defined('DOMAIN') ? DOMAIN : '/');
    } else {
      $personUrl = rtrim($personUrl, '/') . '/';
    }

    $personJob = $override['jobTitle'] ?? (!empty($personCfg['jobTitle']) ? (string)$personCfg['jobTitle'] : (defined('SEO_PERSON_JOB') && !empty(SEO_PERSON_JOB) ? SEO_PERSON_JOB : ($_ENV['SEO_PERSON_JOB'] ?? '')));
    $personKnowsRaw = $override['knowsAbout'] ?? (!empty($personCfg['knowsAbout']) ? (string)$personCfg['knowsAbout'] : (defined('SEO_PERSON_KNOWS') && !empty(SEO_PERSON_KNOWS) ? SEO_PERSON_KNOWS : ($_ENV['SEO_PERSON_KNOWS'] ?? '')));
    $personKnows = is_array($personKnowsRaw) ? $personKnowsRaw : (empty($personKnowsRaw) ? [] : array_map('trim', explode(',', (string)$personKnowsRaw)));

    $schemaData = [
      "@context" => "https://schema.org",
      "@type" => "Person",
      "name" => $personName,
      "url" => $personUrl,
    ];

    if (!empty($personJob)) {
      $schemaData["jobTitle"] = $personJob;
    }
    if (!empty($personKnows)) {
      $schemaData["knowsAbout"] = $personKnows;
    }

    return self::schemaJson($schemaData);
  }
}
