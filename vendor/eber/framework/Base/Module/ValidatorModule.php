<?php

namespace Base\Module;

/**
 * Módulo de validación de datos.
 * 
 * Validadores disponibles: email, max_length, min_length, min_string, 
 * min_capital, min_char, min_number, space
 * 
 * ============================================================================
 * INSTRUCCIONES DE USO Y EJEMPLOS:
 * ============================================================================
 * 
 * El método principal es `camp($content, ['regla1', 'regla2' => valor])`.
 * Devuelve un array con el resultado:
 *   - Si pasa: `[0 => true, 1 => $valor_validado]`
 *   - Si falla: `[0 => false, 1 => "nombre_regla_que_fallo"]`
 * 
 * ----------------------------------------------------------------------------
 * 1. Formatos aceptados para definir las reglas:
 * ----------------------------------------------------------------------------
 * A. Formato Asociativo (Recomendado):
 *    ValidatorModule::camp($input, ['min_length' => 8, 'space' => false]);
 * 
 * B. Formato de String con Espacio:
 *    ValidatorModule::camp($input, ['min_length 8', 'space false']);
 * 
 * C. Formato Simple (sin parámetros):
 *    ValidatorModule::camp($input, ['email']);
 * 
 * ----------------------------------------------------------------------------
 * 2. Detalle de Reglas de Validación:
 * ----------------------------------------------------------------------------
 * - 'email'       : Verifica si es un correo electrónico válido.
 * - 'max_length'  : Longitud máxima de caracteres (ej: 'max_length' => 50).
 * - 'min_length'  : Longitud mínima de caracteres (ej: 'min_length' => 8).
 * - 'min_string'  : Cantidad mínima de letras del abecedario (ej: 'min_string' => 3).
 * - 'min_capital' : Cantidad mínima de letras mayúsculas (ej: 'min_capital' => 1).
 * - 'min_char'    : Cantidad mínima de caracteres especiales de este grupo: [@#$%&_]
 * - 'min_number'  : Cantidad mínima de dígitos numéricos (ej: 'min_number' => 2).
 * - 'space'       : Si es `false`, valida que NO tenga espacios. Si es `true`,
 *                   valida que SÍ contenga espacios (por defecto es `true`).
 * 
 * ----------------------------------------------------------------------------
 * 3. Ejemplo práctico en un Controlador (Registro de Usuario):
 * ----------------------------------------------------------------------------
 * ```php
 * use Base\Module\ValidatorModule;
 * 
 * $email = $_POST['email'] ?? '';
 * $password = $_POST['pass'] ?? '';
 * 
 * // Validar Email
 * $valEmail = ValidatorModule::camp($email, ['email', 'max_length' => 100]);
 * if (!$valEmail[0]) {
 *     // Falló la validación. $valEmail[1] contiene la regla que falló
 *     echo "El email es inválido o excede el largo permitido (" . $valEmail[1] . ")";
 *     exit;
 * }
 * 
 * // Validar Contraseña (Min 8 caracteres, 1 mayúscula, 1 número, 1 carácter especial, sin espacios)
 * $valPass = ValidatorModule::camp($password, [
 *     'min_length' => 8,
 *     'min_capital' => 1,
 *     'min_number' => 1,
 *     'min_char' => 1,
 *     'space' => false
 * ]);
 * 
 * if ($valPass[0]) {
 *     $passwordValidado = $valPass[1]; // Acceso al valor validado
 *     echo "¡Registro exitoso!";
 * } else {
 *     echo "La contraseña no cumple con los requisitos mínimos de seguridad.";
 * }
 * ```
 */
class ValidatorModule
{

  private static $content;

  /**
   * Este método valida cada datos que se administre en los controladores y devuelve un array. En caso caso de ser aprobado 
   * el array devuelve [0 => true, 1 => el campo evaluado] y si se rechaza devuelve [0 => false, 1 => el validador que emitió el rechazo] 
   * .
   * estos validadores están aceptado: 
   * 'email',
   * 'max_length int',
   * 'min_length int',
   * 'min_string int',
   * 'min_capital int',
   * 'min_char int',
   * 'min_number int',
   * 'space'
   * @var content -- el valor a validar
   * @var validate -- el validador o los validadores de $content.
   * @property caracteres especiales soportados [ @ # $ % & _ ]
   */
  public static function camp($content, ...$validate)
  {

    self::$content = $content;

    // Validar que se hayan proporcionado validadores
    if (empty($validate[0])) {
      $msgMissing = function_exists('__')
        ? __('validation.missing_rule', ['field' => (string)$content])
        : 'Agregue un validador para el campo: "' . htmlspecialchars((string)$content, ENT_QUOTES, 'UTF-8') . '".';
      return '<p class="mt5 mb5">' . $msgMissing . '</p>';
    }

    $function_available = [
      'email',
      'max_length',
      'min_length',
      'min_string',
      'min_capital',
      'min_char',
      'min_number',
      'space'
    ];

    // Ejecutar cada validador
    foreach ($validate[0] as $key => $value) {

      $validator_name = null;
      $validator_param = null;
      $custom_message = null;

      if (is_numeric($key)) {
        // Formato con llave numérica: el valor contiene toda la definición
        if (is_string($value) && strpos($value, ',') !== false) {
          $parts = explode(',', $value);
          $partsCount = count($parts);
          
          if ($partsCount >= 3) {
            $validator_name = trim($parts[0]);
            $validator_param = trim($parts[1]);
            $custom_message = trim($parts[2]);
          } elseif ($partsCount === 2) {
            $validator_name = trim($parts[0]);
            $part2 = trim($parts[1]);
            
            // Si es 'email' (sin parámetros), el segundo elemento es el mensaje
            if ($validator_name === 'email') {
              $validator_param = null;
              $custom_message = $part2;
            } else {
              // Si el segundo elemento es un parámetro numérico o booleano, es el parámetro
              if ($part2 === 'true' || $part2 === 'false' || is_numeric($part2)) {
                $validator_param = $part2;
                $custom_message = null;
              } else {
                // De lo contrario, es el mensaje personalizado
                $validator_param = null;
                $custom_message = $part2;
              }
            }
          } else {
            $validator_name = trim($parts[0]);
            $validator_param = null;
            $custom_message = null;
          }
        } elseif (is_string($value) && strpos($value, ' ') !== false) {
          // Formato: "max_length 15"
          $parts = explode(' ', $value, 2);
          $validator_name = trim($parts[0]);
          $validator_param = trim($parts[1]);
          $custom_message = null;
        } else {
          // Formato: "email"
          $validator_name = $value;
          $validator_param = null;
          $custom_message = null;
        }

        // Convertir tipos de parámetros de string a boolean/int si aplica
        if ($validator_param !== null) {
          if ($validator_param === 'true') {
            $validator_param = true;
          } elseif ($validator_param === 'false') {
            $validator_param = false;
          } elseif (is_numeric($validator_param)) {
            $validator_param = (int)$validator_param;
          }
        }
      } else {
        // Formato Asociativo: 'max_length' => 100 o 'max_length' => [8, 'Mensaje']
        $validator_name = $key;
        if (is_array($value)) {
          $validator_param = $value[0] ?? null;
          $custom_message = $value[1] ?? null;
        } else {
          // Si el validador es 'email', el valor de la clave podría ser el mensaje de error directamente
          if ($validator_name === 'email') {
            $validator_param = null;
            $custom_message = $value;
          } else {
            $validator_param = $value;
            $custom_message = null;
          }
        }
      }

      // Establecer valor por defecto para 'space' si no se especificó
      if ($validator_name === 'space' && $validator_param === null) {
        $validator_param = true;
      }

      // Verificar si el validador existe
      if (!in_array($validator_name, $function_available)) {
        $msgInvalid = function_exists('__')
          ? __('validation.invalid_method', ['method' => (string)$validator_name])
          : 'Método "' . htmlspecialchars((string)$validator_name, ENT_QUOTES, 'UTF-8') . '" no aceptado.';
        return '<p>' . $msgInvalid . '</p>';
      }

      // Ejecutar el validador correspondiente
      $result = match ($validator_name) {
        'email' => self::email(),
        'max_length' => self::max_length($validator_param),
        'min_length' => self::min_length($validator_param),
        'min_string' => self::min_string($validator_param),
        'min_capital' => self::min_capital($validator_param),
        'min_char' => self::min_char($validator_param),
        'min_number' => self::min_number($validator_param),
        'space' => self::no_space($validator_param),
        default => false
      };

      // Si falla la validación, retornar el mensaje personalizado o el nombre del validador que falló
      if (!$result) {
        return [false, $custom_message ?? $validator_name];
      }
    }

    // Todos los validadores pasaron
    return [true, self::$content];
  }

  /**
   * Obtiene el mensaje de error traducido para una regla de validación desde el diccionario 'validation'.
   *
   * @param string $rule Nombre de la regla (ej: 'email', 'min_length', 'max_length').
   * @param array<string, scalar> $params Parámetros opcionales (ej: ['min' => 8, 'field' => 'correo']).
   * @return string Mensaje traducido.
   */
  public static function message(string $rule, array $params = []): string
  {
    $key = 'validation.' . trim($rule);
    if (function_exists('__')) {
      return __($key, $params);
    }
    return $rule;
  }


  //Métodos validadores -- aquí esta toda la lógica del validador
  private static function email()
  {
    return filter_var(self::$content, FILTER_VALIDATE_EMAIL) !== false;
  }

  private static function max_length($int)
  {
    return strlen(self::$content) <= $int;
  }

  private static function min_length($int)
  {
    return strlen(self::$content) >= $int;
  }

  private static function min_string($string)
  {
    $count = preg_match_all('/[a-zA-Z]/', self::$content);
    return $count >= $string;
  }

  private static function min_capital($string)
  {
    $count = preg_match_all('/[A-Z]/', self::$content);
    return $count >= $string;
  }

  private static function min_char($char)
  {
    $count = preg_match_all('/[@#$%&_]/', self::$content);
    return $count >= $char;
  }

  private static function min_number($int)
  {
    $count = preg_match_all('/\d/', self::$content);
    return $count >= $int;
  }

  private static function no_space($bool)
  {
    $has_space = preg_match('/\s/', self::$content) === 1;
    return $has_space === $bool;
  }

  /**
   * Valida un arreglo de datos de entrada frente a un conjunto declarativo de reglas.
   *
   * Soporta reglas en string separadas por `|` (ej. `'required|email|max_length:120'`)
   * o en arreglo (ej. `['required', 'regex:/^[a-z]+$/i']`), con mensajes i18n vía `__()`
   * o mensajes claros en español por defecto, sin etiquetas HTML.
   *
   * @param array<string, mixed> $data Datos de entrada (ej. $_POST o payload JSON).
   * @param array<string, string|array<int|string, mixed>> $rules Reglas por campo.
   * @param array<string, string> $messages Mensajes personalizados ('campo.regla' o 'regla').
   * @return array{valid: bool, errors: array<string, array<int, string>>, validated: array<string, mixed>}
   */
  public static function validate(array $data, array $rules, array $messages = []): array
  {
    $errors = [];
    $validated = [];

    foreach ($rules as $field => $fieldRules) {
      $fieldName = (string)$field;
      $parsedRules = self::parseFieldRules($fieldRules);
      [$exists, $value] = self::extractFieldValue($data, $fieldName);

      $ruleNames = array_column($parsedRules, 'name');
      $isRequired = in_array('required', $ruleNames, true);
      $isNullable = in_array('nullable', $ruleNames, true);
      $isNumericContext = in_array('numeric', $ruleNames, true) || in_array('integer', $ruleNames, true);

      if (!$exists && !$isRequired) {
        continue;
      }

      if ($exists && $isNullable && ($value === null || $value === '') && !$isRequired) {
        self::assignFieldValue($validated, $fieldName, $value);
        continue;
      }

      $fieldHasError = false;

      foreach ($parsedRules as $rule) {
        $ruleName = $rule['name'];
        $params = $rule['params'];
        $rawParam = $rule['rawParam'];

        if ($ruleName === 'nullable') {
          if ($value === null || $value === '') {
            break;
          }
          continue;
        }

        if ($ruleName !== 'required' && $isNullable && ($value === null || $value === '')) {
          continue;
        }

        $passed = self::evaluateRule(
          $ruleName,
          $value,
          $exists,
          $params,
          $rawParam,
          $fieldName,
          $data,
          $isNumericContext
        );

        if (!$passed) {
          $msgParams = self::buildMessageParams($fieldName, $ruleName, $params);
          $errors[$fieldName][] = self::resolveValidationMessage($fieldName, $ruleName, $msgParams, $messages);
          $fieldHasError = true;
        }
      }

      if (!$fieldHasError && $exists) {
        self::assignFieldValue($validated, $fieldName, $value);
      }
    }

    return [
      'valid' => empty($errors),
      'errors' => $errors,
      'validated' => empty($errors) ? $validated : [],
    ];
  }

  /**
   * Parsea las reglas de un campo desde string con tuberías `|` o desde arreglo.
   *
   * @param string|array<int|string, mixed> $fieldRules Definición de reglas del campo.
   * @return array<int, array{name: string, params: array<int, string>, rawParam: ?string}>
   */
  private static function parseFieldRules(string|array $fieldRules): array
  {
    $tokens = is_array($fieldRules)
      ? self::normalizeArrayRuleTokens($fieldRules)
      : self::splitPipeRules($fieldRules);

    $parsed = [];
    foreach ($tokens as $token) {
      $clean = trim($token);
      if ($clean === '') {
        continue;
      }

      $colonPos = strpos($clean, ':');
      if ($colonPos === false) {
        $parsed[] = [
          'name' => strtolower($clean),
          'params' => [],
          'rawParam' => null,
        ];
        continue;
      }

      $name = strtolower(trim(substr($clean, 0, $colonPos)));
      $rawParam = substr($clean, $colonPos + 1);

      if ($name === 'regex') {
        $params = [$rawParam];
      } else {
        $params = array_values(array_map('trim', explode(',', $rawParam)));
      }

      $parsed[] = [
        'name' => $name,
        'params' => $params,
        'rawParam' => $rawParam,
      ];
    }

    return $parsed;
  }

  /**
   * Normaliza un arreglo de reglas (indexado o asociativo) a tokens de regla uniformes.
   *
   * @param array<int|string, mixed> $rules Lista o mapa de reglas.
   * @return array<int, string>
   */
  private static function normalizeArrayRuleTokens(array $rules): array
  {
    $tokens = [];
    foreach ($rules as $key => $val) {
      if (is_int($key)) {
        if (is_string($val)) {
          $tokens[] = $val;
        }
        continue;
      }

      $ruleName = trim((string)$key);
      if ($ruleName === '') {
        continue;
      }

      if (is_array($val)) {
        $tokens[] = $ruleName . ':' . implode(',', array_map('strval', $val));
      } elseif ($val === true || $val === null) {
        $tokens[] = $ruleName;
      } elseif ($val === false) {
        $tokens[] = $ruleName . ':false';
      } else {
        $tokens[] = $ruleName . ':' . (string)$val;
      }
    }

    return $tokens;
  }

  /**
   * Divide una cadena de reglas por `|` sin romper patrones `regex:/a|b/`.
   *
   * @param string $rulesString Cadena de reglas separadas por `|`.
   * @return array<int, string>
   */
  private static function splitPipeRules(string $rulesString): array
  {
    $len = strlen($rulesString);
    $tokens = [];
    $buffer = '';
    $inRegex = false;
    $regexDelimiter = '';
    $regexBodyStarted = false;
    $escaped = false;

    for ($i = 0; $i < $len; $i++) {
      $ch = $rulesString[$i];

      if (!$inRegex) {
        if ($ch === '|') {
          $tokens[] = $buffer;
          $buffer = '';
          continue;
        }
        $buffer .= $ch;
        if (strtolower(trim($buffer)) === 'regex:') {
          $inRegex = true;
          $regexDelimiter = '';
          $regexBodyStarted = false;
          $escaped = false;
        }
        continue;
      }

      $buffer .= $ch;

      if (!$regexBodyStarted) {
        if (ctype_space($ch)) {
          continue;
        }
        $regexDelimiter = self::closingRegexDelimiter($ch);
        $regexBodyStarted = true;
        continue;
      }

      if ($escaped) {
        $escaped = false;
        continue;
      }

      if ($ch === '\\') {
        $escaped = true;
        continue;
      }

      if ($ch === $regexDelimiter) {
        $inRegex = false;
      }
    }

    if ($buffer !== '') {
      $tokens[] = $buffer;
    }

    return $tokens;
  }

  /**
   * Obtiene el delimitador de cierre correspondiente para patrones PCRE.
   */
  private static function closingRegexDelimiter(string $open): string
  {
    return match ($open) {
      '(' => ')',
      '[' => ']',
      '{' => '}',
      '<' => '>',
      default => $open,
    };
  }

  /**
   * Extrae el valor de un campo desde `$data` (soporta clave directa y notación con puntos).
   *
   * @param array<string, mixed> $data Datos fuente.
   * @param string $field Nombre del campo.
   * @return array{0: bool, 1: mixed} Tupla [existe, valor].
   */
  private static function extractFieldValue(array $data, string $field): array
  {
    if (array_key_exists($field, $data)) {
      return [true, $data[$field]];
    }

    if (!str_contains($field, '.')) {
      return [false, null];
    }

    $segments = explode('.', $field);
    $cursor = $data;
    foreach ($segments as $segment) {
      if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
        return [false, null];
      }
      $cursor = $cursor[$segment];
    }

    return [true, $cursor];
  }

  /**
   * Asigna un valor validado respetando notación con puntos cuando aplica.
   *
   * @param array<string, mixed> $target Arreglo destino.
   * @param string $field Nombre del campo.
   * @param mixed $value Valor validado.
   */
  private static function assignFieldValue(array &$target, string $field, mixed $value): void
  {
    if (!str_contains($field, '.')) {
      $target[$field] = $value;
      return;
    }

    $segments = explode('.', $field);
    $cursor = &$target;
    $lastIndex = count($segments) - 1;
    foreach ($segments as $index => $segment) {
      if ($index === $lastIndex) {
        $cursor[$segment] = $value;
        return;
      }
      if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
        $cursor[$segment] = [];
      }
      $cursor = &$cursor[$segment];
    }
  }

  /**
   * Evalúa una regla individual contra el valor entregado.
   *
   * @param string $rule Nombre de la regla.
   * @param mixed $value Valor del campo.
   * @param bool $exists Si el campo existe en los datos.
   * @param array<int, string> $params Parámetros de la regla.
   * @param string|null $rawParam Parámetro crudo sin dividir.
   * @param string $field Nombre del campo actual.
   * @param array<string, mixed> $data Conjunto completo de datos.
   * @param bool $isNumericContext Si el campo opera en contexto numérico.
   * @return bool
   */
  private static function evaluateRule(
    string $rule,
    mixed $value,
    bool $exists,
    array $params,
    ?string $rawParam,
    string $field,
    array $data,
    bool $isNumericContext
  ): bool {
    return match ($rule) {
      'required' => self::ruleRequired($exists, $value),
      'string' => is_string($value),
      'numeric' => self::ruleNumeric($value),
      'integer' => self::ruleInteger($value),
      'boolean' => in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true),
      'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
      'url' => is_string($value) && filter_var($value, FILTER_VALIDATE_URL) !== false,
      'date' => self::ruleDate($value),
      'in' => self::ruleIn($value, $params, true),
      'not_in' => self::ruleIn($value, $params, false),
      'regex' => self::ruleRegex($value, $rawParam),
      'confirmed' => self::ruleSame($value, $field . '_confirmation', $data),
      'same' => self::ruleSame($value, (string)($params[0] ?? ''), $data),
      'min' => self::ruleMinMax($value, (float)($params[0] ?? 0), true, $isNumericContext),
      'max' => self::ruleMinMax($value, (float)($params[0] ?? 0), false, $isNumericContext),
      'min_length' => self::ruleLength($value, (int)($params[0] ?? 0), true),
      'max_length' => self::ruleLength($value, (int)($params[0] ?? 0), false),
      'between' => self::ruleBetween($value, $params, $isNumericContext),
      'alpha_num' => (is_string($value) || is_int($value)) && preg_match('/^[a-zA-Z0-9]+$/', (string)$value) === 1,
      'array' => is_array($value),
      'file' => self::ruleFile($value),
      'unique' => self::ruleUnique($value, $params),
      'exists' => self::ruleExists($value, $params),
      'min_string' => is_scalar($value) && preg_match_all('/[a-zA-Z]/', (string)$value) >= (int)($params[0] ?? 0),
      'min_capital' => is_scalar($value) && preg_match_all('/[A-Z]/', (string)$value) >= (int)($params[0] ?? 0),
      'min_char' => is_scalar($value) && preg_match_all('/[@#$%&_]/', (string)$value) >= (int)($params[0] ?? 0),
      'min_number' => is_scalar($value) && preg_match_all('/\d/', (string)$value) >= (int)($params[0] ?? 0),
      'space' => self::ruleSpace($value, $params[0] ?? 'true'),
      default => throw new \InvalidArgumentException("Regla de validación no soportada: '{$rule}'."),
    };
  }

  private static function ruleRequired(bool $exists, mixed $value): bool
  {
    if (!$exists || $value === null) {
      return false;
    }
    if (is_string($value)) {
      return trim($value) !== '';
    }
    if (is_array($value)) {
      return count($value) > 0;
    }
    return true;
  }

  private static function ruleNumeric(mixed $value): bool
  {
    if (is_int($value) || is_float($value)) {
      return true;
    }
    return is_string($value) && trim($value) !== '' && is_numeric($value);
  }

  private static function ruleInteger(mixed $value): bool
  {
    if (is_bool($value)) {
      return false;
    }
    if (is_int($value)) {
      return true;
    }
    return is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1;
  }

  private static function ruleDate(mixed $value): bool
  {
    if ($value instanceof \DateTimeInterface) {
      return true;
    }
    if (!is_string($value) || trim($value) === '') {
      return false;
    }
    $parsed = date_parse($value);
    return ($parsed['error_count'] ?? 1) === 0
      && ($parsed['warning_count'] ?? 1) === 0
      && strtotime($value) !== false;
  }

  /**
   * Evalúa reglas `in` y `not_in`.
   *
   * @param array<int, string> $allowed Lista de valores permitidos/excluidos.
   */
  private static function ruleIn(mixed $value, array $allowed, bool $mustExist): bool
  {
    if (is_array($value) || is_object($value) || $value === null) {
      return false;
    }
    $normalized = is_bool($value) ? ($value ? '1' : '0') : (string)$value;
    $found = in_array($normalized, $allowed, true);
    return $mustExist ? $found : !$found;
  }

  private static function ruleRegex(mixed $value, ?string $pattern): bool
  {
    if ($pattern === null || $pattern === '' || (!is_string($value) && !is_int($value) && !is_float($value))) {
      return false;
    }
    return @preg_match($pattern, (string)$value) === 1;
  }

  /**
   * Evalúa coincidencia exacta contra otro campo presente en `$data`.
   *
   * @param array<string, mixed> $data Datos de entrada.
   */
  private static function ruleSame(mixed $value, string $otherField, array $data): bool
  {
    if ($otherField === '') {
      return false;
    }
    [$otherExists, $otherValue] = self::extractFieldValue($data, $otherField);
    return $otherExists && $value === $otherValue;
  }

  private static function ruleMinMax(mixed $value, float $limit, bool $isMin, bool $isNumericContext): bool
  {
    if ($isNumericContext || is_int($value) || is_float($value)) {
      if (!self::ruleNumeric($value)) {
        return false;
      }
      $num = (float)$value;
      return $isMin ? ($num >= $limit) : ($num <= $limit);
    }

    if (is_array($value)) {
      $count = count($value);
      return $isMin ? ($count >= $limit) : ($count <= $limit);
    }

    if (is_string($value)) {
      $len = mb_strlen($value, 'UTF-8');
      return $isMin ? ($len >= $limit) : ($len <= $limit);
    }

    return false;
  }

  private static function ruleLength(mixed $value, int $limit, bool $isMin): bool
  {
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
      return false;
    }
    $len = mb_strlen((string)$value, 'UTF-8');
    return $isMin ? ($len >= $limit) : ($len <= $limit);
  }

  /**
   * Evalúa regla `between:min,max`.
   *
   * @param array<int, string> $params Límites [min, max].
   */
  private static function ruleBetween(mixed $value, array $params, bool $isNumericContext): bool
  {
    if (count($params) < 2) {
      return false;
    }
    $min = (float)$params[0];
    $max = (float)$params[1];

    if ($isNumericContext || is_int($value) || is_float($value)) {
      if (!self::ruleNumeric($value)) {
        return false;
      }
      $num = (float)$value;
      return $num >= $min && $num <= $max;
    }

    if (is_array($value)) {
      $count = count($value);
      return $count >= $min && $count <= $max;
    }

    if (is_string($value)) {
      $len = mb_strlen($value, 'UTF-8');
      return $len >= $min && $len <= $max;
    }

    return false;
  }

  private static function ruleFile(mixed $value): bool
  {
    if ($value instanceof \SplFileInfo) {
      return $value->isFile();
    }
    if (!is_array($value)) {
      return false;
    }
    if (!isset($value['error'], $value['tmp_name']) || (int)$value['error'] !== UPLOAD_ERR_OK) {
      return false;
    }
    $tmp = $value['tmp_name'];
    if (!is_string($tmp) || $tmp === '') {
      return false;
    }
    if (is_uploaded_file($tmp)) {
      return true;
    }
    return PHP_SAPI === 'cli' && is_file($tmp);
  }

  private static function ruleSpace(mixed $value, string|bool $expected): bool
  {
    if (!is_scalar($value)) {
      return false;
    }
    $mustHaveSpace = is_bool($expected) ? $expected : ($expected !== 'false' && $expected !== '0');
    $hasSpace = preg_match('/\s/', (string)$value) === 1;
    return $hasSpace === $mustHaveSpace;
  }

  /**
   * Evalúa unicidad en base de datos (`unique:table,col[,ignoreId[,idCol]]`).
   *
   * @param array<int, string> $params Parámetros de la regla.
   */
  private static function ruleUnique(mixed $value, array $params): bool
  {
    if (!is_scalar($value) || count($params) < 2) {
      return false;
    }

    $table = self::validateSqlIdentifier($params[0], true);
    $column = self::validateSqlIdentifier($params[1], false);
    $ignoreId = $params[2] ?? null;
    $idColumn = isset($params[3]) && $params[3] !== ''
      ? self::validateSqlIdentifier($params[3], false)
      : 'id';

    $pdo = self::resolveDatabasePdo();
    if ($pdo === null) {
      return false;
    }

    $qTable = self::quoteSqlIdentifier($pdo, $table);
    $qCol = self::quoteSqlIdentifier($pdo, $column);

    if ($ignoreId !== null && $ignoreId !== '') {
      $qIdCol = self::quoteSqlIdentifier($pdo, $idColumn);
      $sql = "SELECT 1 FROM {$qTable} WHERE {$qCol} = :val AND {$qIdCol} != :ignore_id LIMIT 1";
      $stmt = $pdo->prepare($sql);
      $stmt->execute([
        ':val' => $value,
        ':ignore_id' => $ignoreId,
      ]);
    } else {
      $sql = "SELECT 1 FROM {$qTable} WHERE {$qCol} = :val LIMIT 1";
      $stmt = $pdo->prepare($sql);
      $stmt->execute([':val' => $value]);
    }

    return $stmt->fetchColumn() === false;
  }

  /**
   * Evalúa existencia de un valor en base de datos (`exists:table,col`).
   *
   * @param array<int, string> $params Parámetros de la regla.
   */
  private static function ruleExists(mixed $value, array $params): bool
  {
    if (!is_scalar($value) || count($params) < 2) {
      return false;
    }

    $table = self::validateSqlIdentifier($params[0], true);
    $column = self::validateSqlIdentifier($params[1], false);

    $pdo = self::resolveDatabasePdo();
    if ($pdo === null) {
      return false;
    }

    $qTable = self::quoteSqlIdentifier($pdo, $table);
    $qCol = self::quoteSqlIdentifier($pdo, $column);

    $stmt = $pdo->prepare("SELECT 1 FROM {$qTable} WHERE {$qCol} = :val LIMIT 1");
    $stmt->execute([':val' => $value]);

    return $stmt->fetchColumn() !== false;
  }

  /**
   * Valida estrictamente un identificador SQL (tabla o columna) contra SQL Injection.
   */
  private static function validateSqlIdentifier(string $identifier, bool $isTable): string
  {
    $clean = trim($identifier);
    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $clean)) {
      throw new \InvalidArgumentException("Identificador SQL inválido en regla de validación: '{$identifier}'.");
    }

    if ($isTable && class_exists(SecurityModule::class)) {
      SecurityModule::validateTableName($clean);
    }

    return $clean;
  }

  /**
   * Escapa un identificador SQL ya validado según el driver PDO activo.
   */
  private static function quoteSqlIdentifier(\PDO $pdo, string $identifier): string
  {
    $driver = strtolower((string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME));
    return ($driver === 'pgsql' || $driver === 'sqlite')
      ? '"' . $identifier . '"'
      : '`' . $identifier . '`';
  }

  /**
   * Obtiene una instancia PDO fail-soft mediante Core\Conexion::tryGetPdo() o conexión compartida.
   */
  private static function resolveDatabasePdo(): ?\PDO
  {
    if (!class_exists(\Core\Conexion::class)) {
      return null;
    }

    $pdo = \Core\Conexion::tryGetPdo();
    if ($pdo instanceof \PDO) {
      return $pdo;
    }

    // Compatibilidad con inyección directa en tests vía Conexion::setConnection() sin disparar ErrorHandler
    try {
      $prop = new \ReflectionProperty(\Core\Conexion::class, 'sharedPdo');
      $shared = $prop->getValue();
      if ($shared instanceof \PDO) {
        return $shared;
      }
    } catch (\Throwable) {
      return null;
    }

    return null;
  }

  /**
   * Construye los parámetros de interpolación para el mensaje de error.
   *
   * @param array<int, string> $params Parámetros de la regla.
   * @return array<string, string>
   */
  private static function buildMessageParams(string $field, string $rule, array $params): array
  {
    return [
      'field' => $field,
      'attribute' => $field,
      'min' => (string)($params[0] ?? ''),
      'max' => (string)(($rule === 'between' ? ($params[1] ?? '') : ($params[0] ?? ''))),
      'values' => implode(', ', $params),
      'other' => (string)($params[0] ?? ''),
    ];
  }

  /**
   * Resuelve el mensaje de error final sin HTML usando personalizados, i18n `__()` o defaults en español.
   *
   * @param array<string, string> $params Parámetros de interpolación.
   * @param array<string, string> $customMessages Mensajes personalizados del caller.
   */
  private static function resolveValidationMessage(
    string $field,
    string $rule,
    array $params,
    array $customMessages
  ): string {
    $specificKey = $field . '.' . $rule;
    $template = null;

    if (isset($customMessages[$specificKey]) && is_string($customMessages[$specificKey])) {
      $template = $customMessages[$specificKey];
    } elseif (isset($customMessages[$rule]) && is_string($customMessages[$rule])) {
      $template = $customMessages[$rule];
    } elseif (function_exists('__')) {
      $i18nKey = 'validation.' . $rule;
      $translated = __($i18nKey, $params);
      if (is_string($translated) && $translated !== '' && $translated !== $i18nKey) {
        return $translated;
      }
    }

    if ($template === null) {
      $template = self::defaultValidationMessage($rule);
    }

    foreach ($params as $key => $val) {
      $template = str_replace(':' . $key, $val, $template);
    }

    return $template;
  }

  /**
   * Mensajes claros en español por defecto para cada regla soportada.
   */
  private static function defaultValidationMessage(string $rule): string
  {
    return match ($rule) {
      'required' => 'El campo :field es obligatorio.',
      'string' => 'El campo :field debe ser una cadena de texto.',
      'numeric' => 'El campo :field debe ser un valor numérico.',
      'integer' => 'El campo :field debe ser un número entero.',
      'boolean' => 'El campo :field debe ser verdadero o falso.',
      'email' => 'El campo :field debe ser un correo electrónico válido.',
      'url' => 'El campo :field debe ser una URL válida.',
      'date' => 'El campo :field debe ser una fecha válida.',
      'in' => 'El campo :field debe ser uno de los siguientes valores: :values.',
      'not_in' => 'El valor seleccionado para :field no está permitido.',
      'regex' => 'El formato del campo :field no es válido.',
      'confirmed' => 'La confirmación de :field no coincide.',
      'same' => 'El campo :field debe coincidir con :other.',
      'min' => 'El campo :field debe tener un valor o longitud mínima de :min.',
      'max' => 'El campo :field no debe superar :max.',
      'min_length' => 'El campo :field debe tener al menos :min caracteres.',
      'max_length' => 'El campo :field no debe superar los :max caracteres.',
      'between' => 'El campo :field debe estar entre :min y :max.',
      'alpha_num' => 'El campo :field solo puede contener letras y números.',
      'array' => 'El campo :field debe ser un arreglo.',
      'file' => 'El campo :field debe ser un archivo válido.',
      'unique' => 'El valor de :field ya se encuentra registrado.',
      'exists' => 'El valor seleccionado en :field no existe.',
      'min_string' => 'El campo :field debe contener al menos :min letras.',
      'min_capital' => 'El campo :field debe incluir al menos :min letra(s) mayúscula(s).',
      'min_char' => 'El campo :field debe incluir al menos :min carácter(es) especial(es) (@#$%&_).',
      'min_number' => 'El campo :field debe incluir al menos :min número(s).',
      'space' => 'El campo :field no cumple con el formato de espacios requerido.',
      default => 'El campo :field no es válido.',
    };
  }
}
