<?php

namespace Base\Module;

/**
 * Módulo de eventos pub/sub.
 *
 * Sistema de eventos para desacoplar componentes y escuchar el ciclo de vida del framework.
 *
 * Eventos estándar del ciclo de vida:
 * - `request.before`   (`EventModule::EVENT_REQUEST_BEFORE`): antes de despachar la ruta (`['method', 'uri', 'ip']`).
 * - `response.after`   (`EventModule::EVENT_RESPONSE_AFTER`): tras generar la respuesta (`['status', 'uri']`).
 * - `auth.login`       (`EventModule::EVENT_AUTH_LOGIN`): tras iniciar sesión correctamente (`['user', 'id']`).
 * - `auth.logout`      (`EventModule::EVENT_AUTH_LOGOUT`): tras cerrar sesión (`['id']`).
 * - `exception.thrown` (`EventModule::EVENT_EXCEPTION_THROWN`): ante una excepción no capturada (`['exception', 'uri']`).
 *
 * @example
 * // Listener anónimo o función
 * EventModule::on('user.created', function (array $data): void {
 *   // procesar usuario
 * });
 *
 * // Listener de clase [Class::class, 'method'] (estático o de instancia)
 * EventModule::on(EventModule::EVENT_AUTH_LOGIN, [AuditListener::class, 'onLogin']);
 *
 * // Disparar evento
 * EventModule::trigger('user.created', ['email' => 'user@example.com']);
 */
class EventModule
{
  public const EVENT_REQUEST_BEFORE = 'request.before';
  public const EVENT_RESPONSE_AFTER = 'response.after';
  public const EVENT_AUTH_LOGIN = 'auth.login';
  public const EVENT_AUTH_LOGOUT = 'auth.logout';
  public const EVENT_EXCEPTION_THROWN = 'exception.thrown';

  /**
   * Lista canónica de eventos estándar del ciclo de vida del framework.
   *
   * @var array<int, string>
   */
  public const LIFECYCLE_EVENTS = [
    self::EVENT_REQUEST_BEFORE,
    self::EVENT_RESPONSE_AFTER,
    self::EVENT_AUTH_LOGIN,
    self::EVENT_AUTH_LOGOUT,
    self::EVENT_EXCEPTION_THROWN,
  ];

  /**
   * Mapa de listeners registrados indexados por evento.
   *
   * @var array<string, array<int, array{callback: callable|array, priority: int}>>
   */
  private static array $events = [];

  /**
   * Registra un listener para un evento.
   * Acepta cualquier `callable` o un par `[Class::class, 'method']` (método estático o de instancia).
   *
   * @param string $event Nombre del evento.
   * @param callable|array $callback Función o `[Class::class, 'method']` a ejecutar.
   * @param int $priority Prioridad (mayor = primero). Default: 10.
   * @return void
   */
  public static function on(string $event, callable|array $callback, int $priority = 10): void
  {
    self::assertValidListener($callback);

    if (!isset(self::$events[$event])) {
      self::$events[$event] = [];
    }

    self::$events[$event][] = [
      'callback' => $callback,
      'priority' => $priority,
    ];

    // Ordenar por prioridad descendente (mayor primero)
    usort(self::$events[$event], static fn(array $a, array $b): int => $b['priority'] <=> $a['priority']);
  }

  /**
   * Dispara un evento ejecutando todos sus listeners por orden de prioridad.
   *
   * @param string $event Nombre del evento.
   * @param array<string, mixed> $data Datos a pasar a los listeners.
   * @return array<int, mixed> Resultados retornados por cada listener.
   */
  public static function trigger(string $event, array $data = []): array
  {
    $results = [];

    if (!isset(self::$events[$event])) {
      return $results;
    }

    // Iterar sobre copia para permitir que listeners tipo once() modifiquen la suscripción con seguridad
    $listeners = self::$events[$event];
    foreach ($listeners as $listener) {
      $results[] = self::invokeListener($listener['callback'], $data);
    }

    return $results;
  }

  /**
   * Elimina un listener específico o todos los listeners de un evento.
   *
   * @param string $event Nombre del evento.
   * @param callable|array|null $callback Listener específico a eliminar, o null para eliminar todos.
   * @return bool True si se eliminó algún listener.
   */
  public static function off(string $event, callable|array|null $callback = null): bool
  {
    if (!isset(self::$events[$event])) {
      return false;
    }

    if ($callback === null) {
      unset(self::$events[$event]);
      return true;
    }

    $initial = count(self::$events[$event]);

    self::$events[$event] = array_values(array_filter(
      self::$events[$event],
      static fn(array $listener): bool => $listener['callback'] !== $callback
    ));

    if (empty(self::$events[$event])) {
      unset(self::$events[$event]);
    }

    return ($initial - count(self::$events[$event] ?? [])) > 0;
  }

  /**
   * Registra un listener que se ejecuta una sola vez.
   *
   * @param string $event Nombre del evento.
   * @param callable|array $callback Función o `[Class::class, 'method']` a ejecutar.
   * @param int $priority Prioridad del listener. Default: 10.
   * @return void
   */
  public static function once(string $event, callable|array $callback, int $priority = 10): void
  {
    self::assertValidListener($callback);

    $wrapper = null;
    $wrapper = static function (array $data) use ($event, $callback, &$wrapper): mixed {
      self::off($event, $wrapper);
      return self::invokeListener($callback, $data);
    };

    self::on($event, $wrapper, $priority);
  }

  /**
   * Verifica si un evento tiene listeners registrados.
   *
   * @param string $event Nombre del evento.
   * @return bool True si tiene al menos un listener.
   */
  public static function has(string $event): bool
  {
    return isset(self::$events[$event]) && count(self::$events[$event]) > 0;
  }

  /**
   * Alias legible de `has()` para comprobar si un evento posee listeners activos.
   *
   * @param string $event Nombre del evento.
   * @return bool True si tiene al menos un listener.
   */
  public static function hasListeners(string $event): bool
  {
    return self::has($event);
  }

  /**
   * Obtiene todos los nombres de eventos que tienen listeners registrados.
   *
   * @return array<int, string> Lista de nombres de eventos.
   */
  public static function getEvents(): array
  {
    return array_keys(self::$events);
  }

  /**
   * Devuelve la lista estándar de eventos del ciclo de vida del framework.
   *
   * @return array<int, string>
   */
  public static function getLifecycleEvents(): array
  {
    return self::LIFECYCLE_EVENTS;
  }

  /**
   * Limpia los listeners de un evento específico o de todos los eventos si se omite el parámetro.
   *
   * @param string|null $event Nombre del evento a limpiar, o null para limpiar todos.
   * @return void
   */
  public static function clear(?string $event = null): void
  {
    if ($event === null) {
      self::$events = [];
      return;
    }

    unset(self::$events[$event]);
  }

  /**
   * Limpia todos los eventos registrados (alias retrocompatible de `clear()`).
   *
   * @return void
   */
  public static function reset(): void
  {
    self::clear();
  }

  /**
   * Valida que el listener sea un callable válido o un par `[Class::class, 'method']` existente.
   *
   * @param callable|array $callback Listener a validar.
   * @throws \InvalidArgumentException Si la firma del listener no es invocable.
   */
  private static function assertValidListener(callable|array $callback): void
  {
    if (is_callable($callback)) {
      return;
    }

    if (
      is_array($callback)
      && count($callback) === 2
      && isset($callback[0], $callback[1])
      && is_string($callback[0])
      && is_string($callback[1])
      && class_exists($callback[0])
      && method_exists($callback[0], $callback[1])
    ) {
      return;
    }

    throw new \InvalidArgumentException('El listener debe ser un callable válido o [Class::class, "method"].');
  }

  /**
   * Ejecuta un listener callable o instancia una clase `[Class::class, 'method']` bajo demanda.
   *
   * @param callable|array $callback Listener registrado.
   * @param array<string, mixed> $data Payload del evento.
   * @return mixed
   */
  private static function invokeListener(callable|array $callback, array $data): mixed
  {
    if (is_callable($callback)) {
      return call_user_func($callback, $data);
    }

    if (is_array($callback) && count($callback) === 2 && is_string($callback[0]) && is_string($callback[1])) {
      $className = $callback[0];
      $method = $callback[1];
      $instance = new $className();
      return $instance->{$method}($data);
    }

    return null;
  }
}
