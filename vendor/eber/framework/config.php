<?php

/**
 * Configuración principal de la aplicación - Eber Framework.
 * 
 * Las variables configurables provienen de .env.
 * Este archivo define constantes derivadas y de estructura.
 */

// ==================== ENV HELPERS ====================
$envReadRaw = static function (string $key): ?string {
    $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($val === false || $val === null) {
        return null;
    }
    return (string)$val;
};

$envStr = static function (string $key, string $default = '') use ($envReadRaw): string {
    $val = $envReadRaw($key);
    if ($val === null || trim($val) === '') {
        return $default;
    }
    return $val;
};

$envBool = static function (string $key, bool $default) use ($envReadRaw): bool {
    $val = $envReadRaw($key);
    if ($val === null || trim($val) === '') {
        return $default;
    }
    return filter_var($val, FILTER_VALIDATE_BOOLEAN);
};

$envInt = static function (string $key, int $default) use ($envReadRaw): int {
    $val = $envReadRaw($key);
    if ($val === null) {
        return $default;
    }
    $trimmed = trim($val);
    return ($trimmed !== '' && is_numeric($trimmed)) ? (int)$trimmed : $default;
};

// ==================== ROOT PATH ====================
if (!defined('ROOT_PATH')) {
    $isInstalledInVendor = basename(dirname(__DIR__)) === 'eber'
        && basename(dirname(__DIR__, 2)) === 'vendor';
    $rootPath = ($isInstalledInVendor && file_exists(dirname(__DIR__, 3) . '/vendor'))
        ? dirname(__DIR__, 3)
        : __DIR__;
    define('ROOT_PATH', str_replace('\\', '/', $rootPath));
}

// ==================== FRAMEWORK PATH ====================
if (!defined('FRAMEWORK_PATH')) {
    define('FRAMEWORK_PATH', rtrim(str_replace('\\', '/', __DIR__), '/') . '/');
}

// ==================== DATABASE ====================
if (!defined('NAMESERVER')) define('NAMESERVER', $envStr('DB_HOST', '127.0.0.1'));
if (!defined('DB_HOST')) define('DB_HOST', NAMESERVER);
if (!defined('DB_PORT')) define('DB_PORT', $envStr('DB_PORT', ''));
if (!defined('USER')) define('USER', $envStr('DB_USERNAME', 'root'));
if (!defined('DB_USERNAME')) define('DB_USERNAME', USER);
if (!defined('PASS')) define('PASS', $envStr('DB_PASSWORD', ''));
if (!defined('DB_PASSWORD')) define('DB_PASSWORD', PASS);
if (!defined('BD')) define('BD', $envStr('DB_DATABASE', ''));
if (!defined('DB_DATABASE')) define('DB_DATABASE', BD);
if (!defined('CHARSET')) define('CHARSET', $envStr('DB_CHARSET', 'utf8mb4'));
if (!defined('DB_CHARSET')) define('DB_CHARSET', CHARSET);
if (!defined('DB_DRIVER')) define('DB_DRIVER', $envStr('DB_CONNECTION', 'mysql'));
if (!defined('DB_CONNECTION')) define('DB_CONNECTION', DB_DRIVER);

// ==================== ENVIRONMENT & SECURITY ====================
$envCandidates = [
    $_ENV['APP_ENV'] ?? null,
    $_SERVER['APP_ENV'] ?? null,
    getenv('APP_ENV') !== false ? getenv('APP_ENV') : null,
    $_ENV['ENVIRONMENT'] ?? null,
    $_SERVER['ENVIRONMENT'] ?? null,
    getenv('ENVIRONMENT') !== false ? getenv('ENVIRONMENT') : null,
];
$rawEnv = '';
foreach ($envCandidates as $candidate) {
    if ($candidate !== null && trim((string)$candidate) !== '') {
        $rawEnv = strtolower(trim((string)$candidate));
        break;
    }
}
if (in_array($rawEnv, ['testing', 'test'], true)) {
    $normalizedEnv = 'testing';
} elseif (in_array($rawEnv, ['dev', 'development', 'local'], true)) {
    $normalizedEnv = 'development';
} else {
    // Fail-closed: valores vacíos, desconocidos o erróneos operan en modo producción
    $normalizedEnv = 'production';
}
if (!defined('ENVIRONMENT')) define('ENVIRONMENT', $normalizedEnv);
if (!defined('APP_ENV')) define('APP_ENV', $normalizedEnv);

if (!defined('CSRF_PROTECTION')) define('CSRF_PROTECTION', $envBool('CSRF_PROTECTION', true));
if (!defined('DB_POOLING')) define('DB_POOLING', $envBool('DB_POOLING', true));
if (!defined('USE_CACHE')) define('USE_CACHE', $envBool('USE_CACHE', true));
if (!defined('CSS_INLINE')) define('CSS_INLINE', $envBool('CSS_INLINE', false));
if (!defined('JS_INLINE_LOADER')) define('JS_INLINE_LOADER', $envBool('JS_INLINE_LOADER', true));

// Límite de lectura para cuerpos crudos JSON/PUT/PATCH/DELETE en php://input (10 MB por defecto; no afecta $_FILES)
if (!defined('MAX_INPUT_BYTES')) {
    define('MAX_INPUT_BYTES', $envInt('MAX_INPUT_BYTES', 10485760));
}

// Blindaje de runtime PHP (Oct/Nov 2026: timezone, sesiones atómicas HMAC, wrapper phar://, backtraces)
if (!defined('APP_TIMEZONE')) {
    define('APP_TIMEZONE', trim($envStr('APP_TIMEZONE', '')));
}
if (!defined('SESSION_SAFE_HANDLER')) {
    define('SESSION_SAFE_HANDLER', $envBool('SESSION_SAFE_HANDLER', true));
}
if (!defined('MAX_SESSION_BYTES')) {
    define('MAX_SESSION_BYTES', max(1024, $envInt('MAX_SESSION_BYTES', 1048576)));
}
if (!defined('DISABLE_PHAR_WRAPPER')) {
    define('DISABLE_PHAR_WRAPPER', $envBool('DISABLE_PHAR_WRAPPER', true));
}

if (class_exists('\Base\Module\Security\PhpRuntimeHardener')) {
    \Base\Module\Security\PhpRuntimeHardener::boot();
}

if (class_exists('\Base\Module\SecurityModule')) {
    \Base\Module\SecurityModule::configureErrorHandling();
}

// Whitelist de tablas SQL y proxies/hosts confiables
if (!defined('ALLOWED_TABLES')) {
    define('ALLOWED_TABLES', []);
}
if (!defined('TRUSTED_PROXIES')) {
    define('TRUSTED_PROXIES', $envStr('TRUSTED_PROXIES', ''));
}
if (!defined('FORCE_DOMAIN')) {
    define('FORCE_DOMAIN', trim($envStr('FORCE_DOMAIN', '')));
}
if (!defined('ALLOWED_HOSTS')) {
    $rawAllowedHosts = $envStr('ALLOWED_HOSTS', '');
    $parsedAllowed = array_values(array_filter(array_map(
        static fn(string $h): string => strtolower(trim($h)),
        explode(',', $rawAllowedHosts)
    )));
    define('ALLOWED_HOSTS', $parsedAllowed);
}

// ==================== URL & SCHEME ====================
$isHttps = class_exists('\Base\Module\SecurityModule')
    ? \Base\Module\SecurityModule::isHttpsRequest()
    : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443));

// Configuración de sesión segura acorde al protocolo activo (antes de session_start)
if (session_status() !== PHP_SESSION_ACTIVE) {
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.cookie_secure', $isHttps ? '1' : '0');
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    @ini_set('session.upload_progress.enabled', '0');
    @ini_set('session.cache_limiter', '');
}

$request_scheme = $isHttps ? 'https' : 'http';
if (!defined('SCHEME')) define('SCHEME', $request_scheme . '://');

$rawHttpHost = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', (string)($_SERVER['HTTP_HOST'] ?? '')) ?: '';
$rawServerName = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', (string)($_SERVER['SERVER_NAME'] ?? '')) ?: '';
$isProdEnv = class_exists('\Base\Module\SecurityModule') ? \Base\Module\SecurityModule::isProduction() : true;

if ($isProdEnv && FORCE_DOMAIN !== '') {
	$server_name = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', FORCE_DOMAIN) ?: 'localhost';
} elseif ($isProdEnv && !empty(ALLOWED_HOSTS)) {
	$httpHostNoPort = strtolower((string)preg_replace('/:\d+$/', '', $rawHttpHost));
	$server_name = in_array($httpHostNoPort, ALLOWED_HOSTS, true) ? $rawHttpHost : ALLOWED_HOSTS[0];
} elseif ($isProdEnv && $rawServerName !== '' && $rawServerName !== '_' && $rawServerName !== '*') {
	$server_name = $rawServerName;
	if (!str_contains($server_name, ':') && !empty($_SERVER['SERVER_PORT']) && !in_array((int)$_SERVER['SERVER_PORT'], [80, 443], true)) {
		$server_name .= ':' . (int)$_SERVER['SERVER_PORT'];
	}
} else {
	$server_name = $rawHttpHost !== '' ? $rawHttpHost : ($rawServerName !== '' ? $rawServerName : 'localhost');
	if (!str_contains($server_name, ':') && !empty($_SERVER['SERVER_PORT']) && !in_array((int)$_SERVER['SERVER_PORT'], [80, 443], true)) {
		$server_name .= ':' . (int)$_SERVER['SERVER_PORT'];
	}
}

if (!defined('URL')) define('URL', SCHEME . trim((string) $server_name, '/') . '/');
if (!defined('APP')) define('APP', '');
if (!defined('LINK')) define('LINK', trim((string) URL, '/'));

$app = (APP !== '') ? '/' . APP : '';
if (!defined('DOMAIN')) define('DOMAIN', trim(URL, '/') . $app . '/');
if (!defined('ROOT')) define('ROOT', trim(URL, '/') . $app);
if (!defined('HOST')) define('HOST', $server_name);

// Hosts (subdominios) a no indexar
$noIndexHosts = $envStr('NO_INDEX_HOSTS', '');
if (!defined('NO_INDEX_HOSTS')) define('NO_INDEX_HOSTS', array_filter(array_map('trim', explode(',', $noIndexHosts))));

// URLs noIndex para SEO por defecto
if (!defined('NO_INDEX')) {
	define('NO_INDEX', [
		'/test',
		'/test1',
		'/sitemap.xml',
		'/robots.txt',
		'/terminar-sesion',
		'/admin*'
	]);
}

// ==================== TIME CONSTANTS ====================
if (!defined('TIME_SEC')) define('TIME_SEC', 1);
if (!defined('TIME_MIN')) define('TIME_MIN', 60);
if (!defined('TIME_HOUR')) define('TIME_HOUR', 3600);
if (!defined('TIME_DAY')) define('TIME_DAY', 86400);
if (!defined('TIME_WEEK')) define('TIME_WEEK', 604800);        // 7 días
if (!defined('TIME_MONTH_S')) define('TIME_MONTH_S', 2592000); // 30 días estándar
if (!defined('TIME_YEAR')) define('TIME_YEAR', 31536000);     // 365 días estándar

// ==================== SESSION ====================
if (!defined('TIME_SESSION')) define('TIME_SESSION', TIME_MONTH_S);
if (!defined('PATH_SESSION')) define('PATH_SESSION', '/');
if (!defined('DOMAIN_SESSION')) define('DOMAIN_SESSION', '');
if (!defined('SSL_SESSION')) define('SSL_SESSION', $isHttps);

// ==================== ROUTES (Filesystem) ====================
if (!defined('ROUTE_VIEW')) define('ROUTE_VIEW', ROOT_PATH . '/App/Views/');
if (!defined('ROUTE_ERROR_VIEW')) define('ROUTE_ERROR_VIEW', ROOT_PATH . '/App/errorViews/');
if (!defined('ROUTE_CONTROLLER')) define('ROUTE_CONTROLLER', ROOT_PATH . '/App/Controllers/');
if (!defined('ROUTE_MIDDLEWARE')) define('ROUTE_MIDDLEWARE', ROOT_PATH . '/App/Middleware/');
if (!defined('ROUTE_MODEL')) define('ROUTE_MODEL', ROOT_PATH . '/App/Models/');
if (!defined('ROUTE_TEMPLATE')) define('ROUTE_TEMPLATE', ROOT_PATH . '/App/Segment/Template/');
if (!defined('ROUTE_FORM')) define('ROUTE_FORM', ROOT_PATH . '/App/Segment/Form/');
if (!defined('ROUTE_MENU')) define('ROUTE_MENU', ROOT_PATH . '/App/Segment/Menu/');
if (!defined('ROUTE_RESOURCE')) define('ROUTE_RESOURCE', ROOT_PATH . '/App/Rsc/');
if (!defined('ROUTE_ICO')) define('ROUTE_ICO', ROOT_PATH . '/App/Rsc/Ico/');
if (!defined('ROUTE_ICON')) define('ROUTE_ICON', ROOT_PATH . '/App/Rsc/Ico/');
if (!defined('ROUTE_IMG')) define('ROUTE_IMG', ROOT_PATH . '/App/Public/Img/');
if (!defined('ROUTE_IMG_PUBLIC')) define('ROUTE_IMG_PUBLIC', ROOT_PATH . '/App/Public/Img/');
if (!defined('ROUTE_DATABASE')) define('ROUTE_DATABASE', ROOT_PATH . '/Database/');
if (!defined('ROUTE_DATABASE_COMPONENT')) define('ROUTE_DATABASE_COMPONENT', ROOT_PATH . '/App/DatabaseComponent/');
if (!defined('ROUTE_SAFETY')) define('ROUTE_SAFETY', ROOT_PATH . '/App/Safety/');
if (!defined('ROUTE_LANG')) define('ROUTE_LANG', ROOT_PATH . '/App/Lang/');

// ==================== IDIOMA (i18n) ====================
if (!defined('MULTILANG')) {
  define('MULTILANG', $envBool('APP_MULTILANG', false));
}
if (!defined('LANG_DEFAULT')) {
  $rawDefaultLocale = trim($envStr('APP_LOCALE', 'es'));
  define('LANG_DEFAULT', preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $rawDefaultLocale) ? $rawDefaultLocale : 'es');
}
if (!defined('LANG_FALLBACK')) {
  $rawFallbackLocale = trim($envStr('APP_FALLBACK_LOCALE', LANG_DEFAULT));
  define('LANG_FALLBACK', preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $rawFallbackLocale) ? $rawFallbackLocale : LANG_DEFAULT);
}
if (!defined('LANG_AVAILABLE')) {
  if (!MULTILANG) {
    define('LANG_AVAILABLE', [LANG_DEFAULT]);
  } else {
    $rawLocales = explode(',', $envStr('APP_LOCALES', 'es,en'));
    $validLocales = [];
    foreach ($rawLocales as $loc) {
      $loc = trim($loc);
      if (preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $loc) && !in_array($loc, $validLocales, true)) {
        $validLocales[] = $loc;
      }
    }
    if (!in_array(LANG_DEFAULT, $validLocales, true)) {
      array_unshift($validLocales, LANG_DEFAULT);
    }
    define('LANG_AVAILABLE', $validLocales ?: [LANG_DEFAULT]);
  }
}

// ==================== URL PATHS (para HTML) ====================
if (!defined('URL_RESOURCE')) define('URL_RESOURCE', '/App/Rsc/');
if (!defined('URL_IMG')) define('URL_IMG', '/App/Public/Img/Custom/');
if (!defined('URL_IMG_PUBLIC')) define('URL_IMG_PUBLIC', '/App/Public/Img/');
if (!defined('URL_ICON')) define('URL_ICON', '/App/Rsc/Ico/');

// ==================== SITE INFO (desde .env) ====================
if (!defined('NAME_SITE')) define('NAME_SITE', $envStr('APP_NAME', 'Mi Sitio'));
if (!defined('DESCRIPTION')) define('DESCRIPTION', $envStr('APP_DESCRIPTION', ''));
if (!defined('LOGO')) define('LOGO', rtrim(DOMAIN, '/') . '/' . ltrim(URL_IMG, '/') . 'logo.webp');
if (!defined('LOGOPAG')) define('LOGOPAG', rtrim(DOMAIN, '/') . '/' . ltrim(URL_IMG, '/') . 'logo-pag.webp');
if (!defined('IMG_OG')) define('IMG_OG', rtrim(DOMAIN, '/') . '/' . ltrim(URL_IMG, '/') . 'img-og.webp');
if (!defined('DIR_IMG_APP')) define('DIR_IMG_APP', URL_IMG);

// ==================== GEOLOCATION (desde .env) ====================
if (!defined('GEO_API_PRIMARY')) define('GEO_API_PRIMARY', $envStr('GEO_API_PRIMARY', 'https://ip.guide/'));
if (!defined('GEO_API_FALLBACK')) define('GEO_API_FALLBACK', $envStr('GEO_API_FALLBACK', 'https://api.ipquery.io/'));
if (!defined('GEO_CONNECT_TIMEOUT')) define('GEO_CONNECT_TIMEOUT', max(1, $envInt('GEO_CONNECT_TIMEOUT', 3)));
if (!defined('GEO_REQUEST_TIMEOUT')) define('GEO_REQUEST_TIMEOUT', max(1, $envInt('GEO_REQUEST_TIMEOUT', 5)));

// ==================== SEO LOCALE (desde .env) ====================
if (!defined('OG_LOCALE')) define('OG_LOCALE', $envStr('OG_LOCALE', 'es'));
if (!defined('SEO_PERSON_NAME')) define('SEO_PERSON_NAME', $envStr('SEO_PERSON_NAME', ''));
if (!defined('SEO_PERSON_URL')) define('SEO_PERSON_URL', $envStr('SEO_PERSON_URL', ''));
if (!defined('SEO_PERSON_JOB')) define('SEO_PERSON_JOB', $envStr('SEO_PERSON_JOB', ''));
if (!defined('SEO_PERSON_KNOWS')) define('SEO_PERSON_KNOWS', $envStr('SEO_PERSON_KNOWS', ''));

// ==================== IMAGE PROCESSING ====================
if (!defined('IMG_ADMITTED')) {
	define('IMG_ADMITTED', [
		'image/jpg',
		'image/jpeg',
		'image/gif',
		'image/png',
		'image/webp',
		'image/avif',
		'image/bmp',
		'image/x-ms-bmp',
		'image/tiff',
		'image/x-tiff',
		'image/heic',
		'image/heif'
	]);
}

$resolveUploadPath = static function (string $envValue): string {
	$clean = trim(str_replace('\\', '/', $envValue));
	$normalized = trim($clean, '/');
	if ($clean === '' || strcasecmp($normalized, 'Uploads') === 0) {
		return ROOT_PATH . '/Uploads/';
	}
	if (preg_match('/^[a-zA-Z]:\//', $clean) || str_starts_with($clean, ROOT_PATH . '/')) {
		return rtrim($clean, '/') . '/';
	}
	if (str_starts_with($clean, '/')) {
		return ROOT_PATH . '/' . ltrim($clean, '/') . (str_ends_with($clean, '/') ? '' : '/');
	}
	return ROOT_PATH . '/' . trim($clean, '/') . '/';
};

$resolveShowUrl = static function (string $envValue, string $defaultRelative): string {
	$clean = trim(str_replace('\\', '/', $envValue));
	if ($clean === '') {
		return ROOT . '/' . trim($defaultRelative, '/') . '/';
	}
	if (preg_match('#^https?://#i', $clean)) {
		return rtrim($clean, '/') . '/';
	}
	$rootPrefix = rtrim(str_replace('\\', '/', ROOT_PATH), '/') . '/';
	if (str_starts_with($clean, $rootPrefix)) {
		$clean = substr($clean, strlen($rootPrefix));
	}
	$trimmed = trim($clean, '/');
	if ($trimmed === '') {
		return ROOT . '/' . trim($defaultRelative, '/') . '/';
	}
	return ROOT . '/' . $trimmed . '/';
};

$rawUploadMedia = $envStr('DIR_UPLOAD_MEDIA', '');

if (!defined('DIR_UPLOAD_MEDIA')) {
	define('DIR_UPLOAD_MEDIA', $resolveUploadPath($rawUploadMedia));
}

if (!defined('DIR_UPLOAD_GIF')) {
	$envGif = $envStr('DIR_UPLOAD_GIF', '');
	define('DIR_UPLOAD_GIF', $envGif !== '' ? $resolveUploadPath($envGif) : DIR_UPLOAD_MEDIA);
}

if (!defined('DIR_SHOW_MEDIA')) {
	// Retrocompatibilidad si se configuró una URL externa explícita en DIR_SHOW_MEDIA;
	// por defecto se deriva exactamente de la misma carpeta que DIR_UPLOAD_MEDIA.
	$legacyExternalShow = trim(str_replace('\\', '/', $envStr('DIR_SHOW_MEDIA', '')));
	if ($legacyExternalShow !== '' && preg_match('#^https?://#i', $legacyExternalShow)) {
		define('DIR_SHOW_MEDIA', rtrim($legacyExternalShow, '/') . '/');
	} else {
		define('DIR_SHOW_MEDIA', $resolveShowUrl($rawUploadMedia, 'Uploads'));
	}
}

if (!defined('DIR_SHOW_MEDIA_CUSTOM')) {
	define('DIR_SHOW_MEDIA_CUSTOM', $resolveShowUrl($envStr('DIR_SHOW_MEDIA_CUSTOM', ''), 'App/Public/Img'));
}

if (!defined('DIR_IMG_SHOW_STATIC')) define('DIR_IMG_SHOW_STATIC', ROOT . '/App/Public/Img/');
if (!defined('DIR_UPLOAD_MEDIA_STATIC')) define('DIR_UPLOAD_MEDIA_STATIC', ROOT . '/App/Public/Img/');

if (!defined('COMPRESS_IMAGE')) define('COMPRESS_IMAGE', $envBool('COMPRESS_IMAGE', true));
if (!defined('MAX_IMAGE_KB')) define('MAX_IMAGE_KB', max(0, $envInt('MAX_IMAGE_KB', 0)));
if (!defined('OUTPUT_FORMAT')) define('OUTPUT_FORMAT', $envStr('IMAGE_FORMAT', 'webp'));
if (!defined('SMART_COMPRESSION')) define('SMART_COMPRESSION', $envBool('SMART_COMPRESSION', true));
if (!defined('MAX_IMAGE_WIDTH')) define('MAX_IMAGE_WIDTH', max(1, $envInt('MAX_IMAGE_WIDTH', 1920)));
if (!defined('MAX_IMAGE_HEIGHT')) define('MAX_IMAGE_HEIGHT', max(1, $envInt('MAX_IMAGE_HEIGHT', 1080)));
if (!defined('MAX_IMAGE_PIXELS')) define('MAX_IMAGE_PIXELS', max(1, $envInt('MAX_IMAGE_PIXELS', 50000000)));
if (!defined('MAX_GIF_FRAMES')) define('MAX_GIF_FRAMES', max(1, $envInt('MAX_GIF_FRAMES', 600)));
if (!defined('MIN_QUALITY')) define('MIN_QUALITY', max(1, $envInt('MIN_QUALITY', 20)));
if (!defined('QUALITY_STEP')) define('QUALITY_STEP', max(1, $envInt('QUALITY_STEP', 5)));
if (!defined('LAZY_LOAD_IMAGES')) define('LAZY_LOAD_IMAGES', $envBool('LAZY_LOAD_IMAGES', true));

// Calidad de compresión - Landscape
if (!defined('XL_QUALITY')) define('XL_QUALITY', 65);
if (!defined('XL_WIDE')) define('XL_WIDE', 0.55);
if (!defined('XL_PNG_QUALITY')) define('XL_PNG_QUALITY', 9);
if (!defined('QUALITY')) define('QUALITY', 70);
if (!defined('WIDE')) define('WIDE', 0.65);
if (!defined('PNG_QUALITY')) define('PNG_QUALITY', 8);
if (!defined('MID_QUALITY')) define('MID_QUALITY', 75);
if (!defined('MID_WIDE')) define('MID_WIDE', 0.80);
if (!defined('MID_PNG_QUALITY')) define('MID_PNG_QUALITY', 6);
if (!defined('SML_QUALITY')) define('SML_QUALITY', 80);
if (!defined('SML_WIDE')) define('SML_WIDE', 0.95);
if (!defined('SML_PNG_QUALITY')) define('SML_PNG_QUALITY', 5);

// Calidad de compresión - Portrait
if (!defined('P_XL_QUALITY')) define('P_XL_QUALITY', 65);
if (!defined('P_XL_WIDE')) define('P_XL_WIDE', 0.40);
if (!defined('P_XL_PNG_QUALITY')) define('P_XL_PNG_QUALITY', 8);
if (!defined('P_QUALITY')) define('P_QUALITY', 70);
if (!defined('P_WIDE')) define('P_WIDE', 0.55);
if (!defined('P_PNG_QUALITY')) define('P_PNG_QUALITY', 7);
if (!defined('P_MID_QUALITY')) define('P_MID_QUALITY', 75);
if (!defined('P_MID_WIDE')) define('P_MID_WIDE', 0.68);
if (!defined('P_MID_PNG_QUALITY')) define('P_MID_PNG_QUALITY', 6);
if (!defined('P_SML_QUALITY')) define('P_SML_QUALITY', 80);
if (!defined('P_SML_WIDE')) define('P_SML_WIDE', 0.95);
if (!defined('P_SML_PNG_QUALITY')) define('P_SML_PNG_QUALITY', 5);

// Etiquetas válidas para text_editor.js
if (!defined('TAGS_VALID_TEXT_INPUT')) {
	define('TAGS_VALID_TEXT_INPUT', '<h1><h2><h3><h4><strong><p><blockquote><ul><ol><li>');
}

// ==================== INIT SESSION (LAZY) ====================
if (php_sapi_name() !== 'cli' && !headers_sent()) {
	\Base\Module\Session::startIfExists();
}
