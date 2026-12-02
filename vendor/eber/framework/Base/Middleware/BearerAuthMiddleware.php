<?php

namespace Base\Middleware;

use Base\Module\ResponseModule;
use Base\Module\TokenModule;
use Core\Container;
use Core\Request;

/**
 * Middleware de autenticación Bearer JWT para rutas API.
 *
 * Extrae el token de la cabecera `Authorization: Bearer <token>` mediante `Core\Request`
 * (con respaldo sobre cabeceras de servidor/Apache), lo valida con `TokenModule::validateJWT()`
 * y responde HTTP 401 JSON si el token está ausente, malformado o expirado.
 */
class BearerAuthMiddleware
{
  /**
   * Claims del último token JWT validado en la petición actual.
   *
   * @var array<string, mixed>|null
   */
  private static ?array $authenticatedClaims = null;

  /**
   * Procesa la petición validando el token Bearer antes de continuar al controlador.
   *
   * @param mixed $requestData Datos de la solicitud actual (`$_GET`, `$_POST`, JSON, etc.).
   * @param callable $next Siguiente middleware o acción de la ruta.
   * @return mixed
   */
  public function handle($requestData, callable $next): mixed
  {
    self::$authenticatedClaims = null;
    $token = $this->extractBearerToken();

    if ($token === null) {
      ResponseModule::json([
        'success' => false,
        'status'  => 'error',
        'message' => 'Token Bearer ausente o no proporcionado.',
      ], 401, ['WWW-Authenticate' => 'Bearer']);
      return null;
    }

    try {
      $claims = TokenModule::validateJWT($token);
    } catch (\Throwable $e) {
      error_log('[BearerAuthMiddleware] Error validando JWT: ' . $e->getMessage());
      $claims = false;
    }

    if (!is_array($claims)) {
      ResponseModule::json([
        'success' => false,
        'status'  => 'error',
        'message' => 'Token Bearer inválido o expirado.',
      ], 401, ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
      return null;
    }

    self::$authenticatedClaims = $claims;
    Container::getInstance()->instance('auth.bearer.claims', $claims);

    return $next($requestData);
  }

  /**
   * Devuelve los claims del token Bearer validado en la petición actual.
   *
   * @return array<string, mixed>|null
   */
  public static function user(): ?array
  {
    return self::$authenticatedClaims;
  }

  /**
   * Reinicia el estado de claims autenticados (útil en pruebas aisladas).
   *
   * @return void
   */
  public static function reset(): void
  {
    self::$authenticatedClaims = null;
  }

  /**
   * Extrae el token Bearer usando `Core\Request` y cabeceras HTTP alternativas.
   *
   * @return string|null
   */
  private function extractBearerToken(): ?string
  {
    $request = Request::current();
    $token = $request->bearerToken();
    if ($token !== null && $token !== '') {
      return $token;
    }

    $candidates = [
      $_SERVER['HTTP_AUTHORIZATION'] ?? null,
      $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null,
    ];

    if (function_exists('getallheaders')) {
      $allHeaders = @getallheaders();
      if (is_array($allHeaders)) {
        foreach ($allHeaders as $k => $v) {
          if (strtolower((string)$k) === 'authorization') {
            $candidates[] = $v;
            break;
          }
        }
      }
    }

    foreach ($candidates as $header) {
      if (!is_string($header) || trim($header) === '') {
        continue;
      }
      if (preg_match('/^\s*Bearer\s+(.+)$/i', $header, $matches)) {
        $extracted = trim($matches[1]);
        if ($extracted !== '') {
          return $extracted;
        }
      }
    }

    return null;
  }
}
