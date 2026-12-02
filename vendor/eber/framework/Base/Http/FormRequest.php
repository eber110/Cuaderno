<?php

namespace Base\Http;

use Base\Module\ValidatorModule;

/**
 * Clase base para validación declarativa de peticiones HTTP (FormRequest).
 *
 * Encapsula la autorización previa, reglas de validación, mensajes personalizados
 * y acceso seguro únicamente a los datos validados.
 */
abstract class FormRequest
{
  /**
   * Datos validados de la última ejecución exitosa.
   *
   * @var array<string, mixed>
   */
  protected array $validated = [];

  /**
   * Errores agrupados por campo de la última validación.
   *
   * @var array<string, array<int, string>>
   */
  protected array $errors = [];

  /**
   * Estado de autorización de la última validación.
   */
  protected bool $authorized = true;

  /**
   * Define las reglas de validación declarativas por campo.
   *
   * @return array<string, string|array<int|string, mixed>>
   */
  abstract public function rules(): array;

  /**
   * Define mensajes de error personalizados ('campo.regla' o 'regla').
   *
   * @return array<string, string>
   */
  public function messages(): array
  {
    return [];
  }

  /**
   * Determina si la petición está autorizada antes de ejecutar las reglas.
   *
   * @return bool
   */
  public function authorize(): bool
  {
    return true;
  }

  /**
   * Autoriza y valida un arreglo de datos contra las reglas de la petición.
   *
   * @param array<string, mixed> $data Datos recibidos en la petición.
   * @return array{valid: bool, errors: array<string, array<int, string>>, validated: array<string, mixed>, authorized?: bool}
   */
  public function validate(array $data): array
  {
    if (!$this->authorize()) {
      $this->authorized = false;
      $this->validated = [];

      $authMsg = 'No autorizado para realizar esta acción.';
      if (function_exists('__')) {
        $translated = __('global.errors.403');
        if (is_string($translated) && $translated !== '' && $translated !== 'global.errors.403') {
          $authMsg = $translated;
        }
      }

      $this->errors = ['_authorization' => [$authMsg]];

      return [
        'valid' => false,
        'errors' => $this->errors,
        'validated' => [],
        'authorized' => false,
      ];
    }

    $this->authorized = true;
    $result = ValidatorModule::validate($data, $this->rules(), $this->messages());
    $this->errors = $result['errors'];
    $this->validated = $result['validated'];

    return $result;
  }

  /**
   * Retorna únicamente los datos que superaron todas las reglas de validación.
   *
   * @return array<string, mixed>
   */
  public function validated(): array
  {
    return $this->validated;
  }

  /**
   * Retorna los errores de validación agrupados por campo.
   *
   * @return array<string, array<int, string>>
   */
  public function errors(): array
  {
    return $this->errors;
  }

  /**
   * Indica si la última validación falló por autorización o por reglas.
   *
   * @return bool
   */
  public function fails(): bool
  {
    return !$this->authorized || !empty($this->errors);
  }

  /**
   * Indica si la petición superó la verificación de `authorize()`.
   *
   * @return bool
   */
  public function isAuthorized(): bool
  {
    return $this->authorized;
  }
}
