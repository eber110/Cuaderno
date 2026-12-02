<?php

namespace Core;

use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use RuntimeException;

/**
 * Contenedor ligero de Inyección de Dependencias (IoC) con autowiring por reflexión.
 *
 * Soporta bindings transitorios (`bind`), compartidos (`singleton`), instancias directas (`instance`)
 * y resolución automática de dependencias de constructores y callables simples.
 */
class Container
{
  /**
   * Instancia singleton global del contenedor.
   */
  private static ?self $globalInstance = null;

  /**
   * Definiciones registradas en el contenedor.
   *
   * @var array<string, array{concrete: callable|string, shared: bool}>
   */
  private array $bindings = [];

  /**
   * Instancias compartidas ya resueltas.
   *
   * @var array<string, mixed>
   */
  private array $instances = [];

  /**
   * Caché de metadatos de constructores para acelerar autowiring.
   *
   * @var array<string, array{instantiable: bool, params: array<int, ReflectionParameter>}>
   */
  private array $reflectionCache = [];

  /**
   * Pila de resolución activa para detectar dependencias circulares.
   *
   * @var array<string, bool>
   */
  private array $buildingStack = [];

  /**
   * Obtiene o crea la instancia global del contenedor.
   *
   * @return self
   */
  public static function getInstance(): self
  {
    if (self::$globalInstance === null) {
      self::$globalInstance = new self();
    }
    return self::$globalInstance;
  }

  /**
   * Define manualmente la instancia global del contenedor.
   *
   * @param self|null $container Contenedor o null para reiniciar.
   * @return void
   */
  public static function setInstance(?self $container): void
  {
    self::$globalInstance = $container;
  }

  /**
   * Registra un binding en el contenedor.
   *
   * @param string $abstract Identificador o interfaz/clase abstracta.
   * @param callable|string|null $concrete Clase concreta, Closure o null (usa $abstract).
   * @param bool $shared Si es true, se comporta como singleton.
   * @return void
   */
  public function bind(string $abstract, callable|string|null $concrete = null, bool $shared = false): void
  {
    unset($this->instances[$abstract]);
    $this->bindings[$abstract] = [
      'concrete' => $concrete ?? $abstract,
      'shared' => $shared,
    ];
  }

  /**
   * Registra un binding compartido (singleton) en el contenedor.
   *
   * @param string $abstract Identificador o clase.
   * @param callable|string|null $concrete Implementación concreta o factory callable.
   * @return void
   */
  public function singleton(string $abstract, callable|string|null $concrete = null): void
  {
    $this->bind($abstract, $concrete, true);
  }

  /**
   * Registra una instancia ya construida como singleton en el contenedor.
   *
   * @param string $abstract Identificador o nombre de clase.
   * @param mixed $instance Instancia a compartir.
   * @return mixed La misma instancia registrada.
   */
  public function instance(string $abstract, mixed $instance): mixed
  {
    $this->instances[$abstract] = $instance;
    return $instance;
  }

  /**
   * Determina si un identificador está registrado explícitamente en el contenedor.
   *
   * @param string $abstract Identificador o clase.
   * @return bool
   */
  public function has(string $abstract): bool
  {
    return array_key_exists($abstract, $this->instances)
      || isset($this->bindings[$abstract]);
  }

  /**
   * Resuelve y devuelve una instancia de $abstract aplicando autowiring si corresponde.
   *
   * @param string $abstract Nombre de clase, interfaz o identificador registrado.
   * @param array<string, mixed> $parameters Parámetros manuales por nombre para el constructor/factory.
   * @return mixed
   * @throws RuntimeException Si la clase no existe, no es instanciable o hay dependencia circular.
   */
  public function make(string $abstract, array $parameters = []): mixed
  {
    if (empty($parameters) && array_key_exists($abstract, $this->instances)) {
      return $this->instances[$abstract];
    }

    $binding = $this->bindings[$abstract] ?? null;
    $concrete = $binding !== null ? $binding['concrete'] : $abstract;
    $shared = $binding['shared'] ?? false;

    if (!is_string($concrete) && is_callable($concrete)) {
      $object = $concrete($this, $parameters);
    } elseif ($concrete === $abstract) {
      $object = $this->build((string)$concrete, $parameters);
    } elseif (is_string($concrete)) {
      $object = $this->make($concrete, $parameters);
    } else {
      throw new RuntimeException("Binding no válido para '{$abstract}'.");
    }

    if ($shared && empty($parameters)) {
      $this->instances[$abstract] = $object;
    }

    return $object;
  }

  /**
   * Ejecuta un callable o método [clase/objeto, método] inyectando dependencias y parámetros posicionales/nombrados.
   *
   * @param callable|array{0: object|string, 1: string} $target Callable o par [controlador, método].
   * @param array<int|string, mixed> $positionalArgs Argumentos posicionales de ruta u otros valores.
   * @param mixed $fallbackExtraArg Argumento extra opcional (ej. $requestData legacy) si sobra un parámetro compatible.
   * @param bool $hasFallbackExtra Indica si se proporcionó $fallbackExtraArg.
   * @return mixed
   */
  public function call(
    callable|array $target,
    array $positionalArgs = [],
    mixed $fallbackExtraArg = null,
    bool $hasFallbackExtra = false
  ): mixed {
    if (is_array($target) && count($target) === 2) {
      $instance = is_string($target[0]) ? $this->make($target[0]) : $target[0];
      $method = (string)$target[1];
      $ref = new ReflectionMethod($instance, $method);
      $args = $this->resolveFunctionParameters($ref->getParameters(), $positionalArgs, $fallbackExtraArg, $hasFallbackExtra);
      return $ref->invokeArgs($instance, $args);
    }

    $closure = \Closure::fromCallable($target);
    $ref = new ReflectionFunction($closure);
    $args = $this->resolveFunctionParameters($ref->getParameters(), $positionalArgs, $fallbackExtraArg, $hasFallbackExtra);
    return $ref->invokeArgs($args);
  }

  /**
   * Limpia todos los bindings, instancias y cachés del contenedor.
   *
   * @return void
   */
  public function reset(): void
  {
    $this->bindings = [];
    $this->instances = [];
    $this->reflectionCache = [];
    $this->buildingStack = [];
  }

  /**
   * Construye una clase concreta resolviendo las dependencias de su constructor.
   *
   * @param string $concrete Nombre de la clase concreta.
   * @param array<string, mixed> $parameters Parámetros manuales por nombre.
   * @return object
   * @throws RuntimeException
   */
  private function build(string $concrete, array $parameters = []): object
  {
    if (isset($this->buildingStack[$concrete])) {
      throw new RuntimeException("Dependencia circular detectada al resolver '{$concrete}'.");
    }

    if (!isset($this->reflectionCache[$concrete])) {
      if (!class_exists($concrete)) {
        throw new RuntimeException("La clase '{$concrete}' no existe y no está registrada en el contenedor.");
      }
      $reflector = new ReflectionClass($concrete);
      $constructor = $reflector->getConstructor();
      $this->reflectionCache[$concrete] = [
        'instantiable' => $reflector->isInstantiable(),
        'params' => $constructor !== null ? $constructor->getParameters() : [],
      ];
    }

    $meta = $this->reflectionCache[$concrete];
    if (!$meta['instantiable']) {
      throw new RuntimeException("La clase '{$concrete}' no es instanciable.");
    }

    $ctorParams = $meta['params'];
    if (empty($ctorParams)) {
      return new $concrete();
    }

    $this->buildingStack[$concrete] = true;
    try {
      $dependencies = [];
      foreach ($ctorParams as $param) {
        $name = $param->getName();
        if (array_key_exists($name, $parameters)) {
          $dependencies[] = $parameters[$name];
          continue;
        }

        $type = $param->getType();
        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
          $depClass = $type->getName();
          try {
            $dependencies[] = $this->make($depClass);
            continue;
          } catch (RuntimeException $e) {
            if ($param->isDefaultValueAvailable()) {
              $dependencies[] = $param->getDefaultValue();
              continue;
            }
            if ($param->allowsNull()) {
              $dependencies[] = null;
              continue;
            }
            throw $e;
          }
        }

        if ($param->isDefaultValueAvailable()) {
          $dependencies[] = $param->getDefaultValue();
        } elseif ($param->allowsNull()) {
          $dependencies[] = null;
        } else {
          throw new RuntimeException("No se pudo resolver el parámetro '\${$name}' del constructor de '{$concrete}'.");
        }
      }

      return new $concrete(...$dependencies);
    } finally {
      unset($this->buildingStack[$concrete]);
    }
  }

  /**
   * Resuelve los argumentos para una función o método combinando dependencias del contenedor,
   * parámetros posicionales de ruta y un posible argumento extra legacy.
   *
   * @param array<int, ReflectionParameter> $refParams Parámetros reflejados.
   * @param array<int|string, mixed> $positionalArgs Argumentos posicionales de la ruta.
   * @param mixed $fallbackExtraArg Argumento extra opcional ($requestData).
   * @param bool $hasFallbackExtra Si se dispone de argumento extra.
   * @return array<int, mixed>
   */
  private function resolveFunctionParameters(
    array $refParams,
    array $positionalArgs,
    mixed $fallbackExtraArg,
    bool $hasFallbackExtra
  ): array {
    $resolved = [];
    $posValues = array_values($positionalArgs);
    $posIndex = 0;
    $usedExtra = false;

    foreach ($refParams as $param) {
      $name = $param->getName();
      if (array_key_exists($name, $positionalArgs) && !is_int($name)) {
        $resolved[] = $positionalArgs[$name];
        continue;
      }

      $type = $param->getType();
      if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
        $className = $type->getName();
        if ($className === Request::class) {
          $resolved[] = $this->has(Request::class) ? $this->make(Request::class) : Request::current();
          continue;
        }
        try {
          $resolved[] = $this->make($className);
          continue;
        } catch (RuntimeException $e) {
          if ($param->isDefaultValueAvailable()) {
            $resolved[] = $param->getDefaultValue();
            continue;
          }
          if ($param->allowsNull()) {
            $resolved[] = null;
            continue;
          }
          throw $e;
        }
      }

      if ($posIndex < count($posValues)) {
        $resolved[] = $posValues[$posIndex++];
        continue;
      }

      if ($hasFallbackExtra && !$usedExtra) {
        if ($this->isCompatibleWithFallback($type, $fallbackExtraArg)) {
          $resolved[] = $fallbackExtraArg;
          $usedExtra = true;
          continue;
        }
      }

      if ($param->isDefaultValueAvailable()) {
        $resolved[] = $param->getDefaultValue();
      } elseif ($param->allowsNull()) {
        $resolved[] = null;
      } else {
        throw new RuntimeException("Falta el argumento requerido '\${$name}'.");
      }
    }

    return $resolved;
  }

  /**
   * Verifica si un parámetro es compatible con el argumento extra ($requestData).
   */
  private function isCompatibleWithFallback(?\ReflectionType $type, mixed $value): bool
  {
    if ($type === null) {
      return true;
    }
    if (!($type instanceof ReflectionNamedType)) {
      return true;
    }
    $typeName = $type->getName();
    if ($typeName === 'mixed') {
      return true;
    }
    if ($value === null) {
      return $type->allowsNull();
    }
    return match ($typeName) {
      'array' => is_array($value),
      'string' => is_string($value),
      'int' => is_int($value),
      'float' => is_float($value) || is_int($value),
      'bool' => is_bool($value),
      default => true,
    };
  }
}
