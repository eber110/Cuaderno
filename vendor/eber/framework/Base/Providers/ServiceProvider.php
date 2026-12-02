<?php

namespace Base\Providers;

use Core\Container;

/**
 * ServiceProvider
 *
 * Clase base abstracta para todos los Service Providers.
 * Extiende esta clase para crear nuevos providers con una estructura consistente.
 *
 * Ciclo de vida:
 * 1. register() - Registrar bindings y configuraciones básicas en el contenedor
 * 2. boot() - Ejecutar lógica después de que todos los providers se registraron
 */
abstract class ServiceProvider
{
  /**
   * Contenedor IoC compartido para el registro y resolución de servicios.
   */
  protected ?Container $app = null;

  /**
   * Inicializa el Service Provider recibiendo opcionalmente el contenedor IoC.
   *
   * @param Container|null $app Instancia de Core\Container.
   */
  public function __construct(?Container $app = null)
  {
    $this->app = $app ?? Container::getInstance();
  }

  /**
   * Asigna el contenedor IoC al Service Provider.
   *
   * @param Container $app Instancia del contenedor.
   * @return static
   */
  public function setContainer(Container $app): static
  {
    $this->app = $app;
    return $this;
  }

  /**
   * Obtiene el contenedor IoC asociado al Service Provider.
   *
   * @return Container
   */
  public function getContainer(): Container
  {
    if ($this->app === null) {
      $this->app = Container::getInstance();
    }
    return $this->app;
  }

  /**
   * Registra bindings básicos en el contenedor.
   * Se ejecuta ANTES de boot() de cualquier provider.
   *
   * NO uses otros servicios aquí, podrían no estar disponibles.
   *
   * @return void
   */
  public function register(): void
  {
    // Implementar en clases hijas si es necesario
  }

  /**
   * Ejecuta acciones de inicialización.
   * Se ejecuta DESPUÉS de que todos los providers llamaron register().
   *
   * Aquí SÍ puedes usar otros servicios y cargar datos.
   *
   * @return void
   */
  public function boot(): void
  {
    // Implementar en clases hijas si es necesario
  }
}
