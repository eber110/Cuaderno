<?php

namespace Base\Module;

/**
 * Módulo para procesamiento de texto.
 * 
 * Proporciona utilidades para:
 * - Eliminar acentos y caracteres especiales
 * - Generar slugs para URLs
 * - Sanitizar y limpiar texto HTML
 * - Truncar texto por palabras
 * - Formatear párrafos
 * 
 * @example
 * // Generar slug
 * $slug = TextModule::toSlug("Hóla Múndo!"); // "hola-mundo"
 * 
 * // Truncar texto
 * $excerpt = TextModule::truncate($text, 20); // primeras 20 palabras
 * $excerpt = TextModule::truncate($text, 20, "..."); // primeras 20 palabras con '...' si excede
 * $excerpt = TextModule::truncate($text, 20, " leer más"); // con ' leer más' si excede
 * 
 * // Limpiar HTML
 * $clean = TextModule::clean($htmlContent);
 */
class TextModule
{
  /**
   * Elimina acentos y caracteres especiales de un string.
   * 
   * @param string $string Texto a procesar.
   * @param bool $stripPunctuation Si es true (por defecto), elimina signos de puntuación y guiones.
   * @return string Texto sin acentos.
   */
  public static function removeAccents(string $string, bool $stripPunctuation = true): string
  {
    // Reemplazar vocales acentuadas
    $replacements = [
      // A
      ['Á', 'À', 'Â', 'Ä', 'á', 'à', 'ä', 'â', 'ª'],
      ['A', 'A', 'A', 'A', 'a', 'a', 'a', 'a', 'a'],
      // E
      ['É', 'È', 'Ê', 'Ë', 'é', 'è', 'ë', 'ê'],
      ['E', 'E', 'E', 'E', 'e', 'e', 'e', 'e'],
      // I
      ['Í', 'Ì', 'Ï', 'Î', 'í', 'ì', 'ï', 'î'],
      ['I', 'I', 'I', 'I', 'i', 'i', 'i', 'i'],
      // O
      ['Ó', 'Ò', 'Ö', 'Ô', 'ó', 'ò', 'ö', 'ô'],
      ['O', 'O', 'O', 'O', 'o', 'o', 'o', 'o'],
      // U
      ['Ú', 'Ù', 'Û', 'Ü', 'ú', 'ù', 'ü', 'û'],
      ['U', 'U', 'U', 'U', 'u', 'u', 'u', 'u'],
      // N, C
      ['Ñ', 'ñ', 'Ç', 'ç'],
      ['N', 'n', 'C', 'c'],
    ];

    if ($stripPunctuation) {
      $replacements[] = [',', '.', ':', ';', '_', '-'];
      $replacements[] = ['', '', '', '', '', ''];
    }

    for ($i = 0; $i < count($replacements); $i += 2) {
      $string = str_replace($replacements[$i], $replacements[$i + 1], $string);
    }

    return $string;
  }

  /**
   * Genera un slug URL-friendly o identificador normalizado a partir de un texto.
   * 
   * @param string $text Texto a convertir.
   * @param bool $distinct Si es true, agrega un sufijo aleatorio único.
   * @param string $separator Separador entre tokens (ej. '-', '_', o '' para concatenar).
   * @param bool $allowUnderscore Si es true, conserva guiones bajos `_` como caracteres válidos.
   * @return string Slug generado en minúsculas.
   */
  public static function toSlug(
    string $text,
    bool $distinct = true,
    string $separator = '-',
    bool $allowUnderscore = false
  ): string {
    $clean = self::removeAccents($text, false);
    $allowedPattern = $allowUnderscore ? '/[^A-Za-z0-9_]+/' : '/[^A-Za-z0-9]+/';

    if ($separator === '') {
      $slug = (string)preg_replace($allowedPattern, '', $clean);
    } else {
      $slug = (string)preg_replace($allowedPattern, $separator, $clean);
      $quotedSep = preg_quote($separator, '/');
      $slug = (string)preg_replace('/' . $quotedSep . '{2,}/', $separator, $slug);
      $slug = trim($slug, $separator);
    }

    $slug = strtolower($slug);

    if ($distinct) {
      $suffix = (string)random_int(1000000000, 999999999999999999);
      $joiner = $separator !== '' ? $separator : '-';
      $slug = $slug !== '' ? ($slug . $joiner . $suffix) : $suffix;
    }

    return $slug;
  }

  /**
   * Sanitiza texto eliminando etiquetas HTML tras decodificar entidades HTML iterativamente
   * para evitar bypass mediante entidades doblemente codificadas.
   * 
   * @param string $text Texto a limpiar.
   * @return string Texto plano limpio sin etiquetas HTML.
   */
  public static function clean(string $text): string
  {
    $prev = null;
    $current = $text;
    $iterations = 0;

    // Decodificar entidades antes de eliminar HTML (con tope para evitar ciclos)
    while ($current !== $prev && $iterations < 3) {
      $prev = $current;
      $current = html_entity_decode($current, ENT_QUOTES | ENT_HTML5, 'UTF-8');
      $iterations++;
    }

    // Eliminar bloques script/style completos y cualquier etiqueta restante
    $current = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $current) ?? $current;
    return strip_tags($current);
  }

  /**
   * Procesa texto con opciones configurables.
   * 
   * @param string $text Texto a procesar.
   * @param int|null $wordCount Cantidad de palabras (opcional).
   * @param array $options Opciones de formato:
   *   - strip_tags: bool - Eliminar etiquetas HTML (default: true)
   *   - decode_html: bool - Decodificar entidades HTML antes de limpiar (default: false)
   *   - escape_html: bool - Escapar HTML en salida segura (default: true)
   *   - nl2br: bool - Convertir saltos de línea (default: true)
   *   - suffix: string - Sufijo a concatenar si excede el límite de palabras (default: '')
   * @return string Texto procesado.
   */
  public static function process(string $text, ?int $wordCount = null, array $options = []): string
  {
    $options = array_merge([
      'strip_tags' => true,
      'decode_html' => false,
      'escape_html' => true,
      'nl2br' => true,
      'suffix' => ''
    ], $options);

    if ($options['decode_html']) {
      $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    if ($options['strip_tags']) {
      $text = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $text) ?? $text;
      $text = strip_tags($text);
    }

    if ($wordCount !== null && $wordCount >= 0) {
      $words = explode(' ', $text);
      if (count($words) > $wordCount) {
        $text = implode(' ', array_slice($words, 0, $wordCount));
        if ($options['suffix'] !== '') {
          $text .= $options['suffix'];
        }
      }
    }

    if ($options['escape_html']) {
      $text = htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    if ($options['nl2br']) {
      $text = nl2br($text);
    }

    return $text;
  }

  /**
   * Trunca texto a un número específico de palabras de forma segura contra XSS.
   * 
   * @param string $text Texto a truncar.
   * @param int|null $wordCount Cantidad de palabras.
   * @param string $suffix Texto o sufijo a concatenar solo si el texto excede la cantidad de palabras (ej: '...', ' leer más').
   * @return string Texto truncado seguro para imprimir en HTML.
   */
  public static function truncate(string $text, ?int $wordCount = null, string $suffix = ''): string
  {
    return self::process($text, $wordCount, [
      'strip_tags'  => true,
      'decode_html' => false,
      'escape_html' => true,
      'nl2br'       => true,
      'suffix'      => $suffix
    ]);
  }

  /**
   * Trunca texto sin formato HTML.
   * 
   * @param string $text Texto a truncar.
   * @param int|null $wordCount Cantidad de palabras.
   * @param string $suffix Texto o sufijo a concatenar solo si el texto excede la cantidad de palabras (ej: '...', ' leer más').
   * @return string Texto truncado sin formato.
   */
  public static function truncateRaw(string $text, ?int $wordCount = null, string $suffix = ''): string
  {
    return self::process($text, $wordCount, [
      'strip_tags'  => true,
      'decode_html' => false,
      'nl2br'       => true,
      'suffix'      => $suffix
    ]);
  }

  /**
   * Formatea texto en párrafos HTML.
   * 
   * Convierte saltos de línea dobles en etiquetas <p> y
   * saltos simples en <br>.
   * 
   * @param string $text Texto a formatear.
   * @return string HTML con párrafos.
   */
  public static function formatParagraphs(string $text, string $class = ""): string
  {
    // Normalizar saltos de línea
    $text = preg_replace('/<br\s*\/?>/i', "\n", $text);
    $text = str_replace("\r\n", "\n", $text);

    // Dividir por saltos de línea
    $paragraphs = explode("\n", $text);
    $html = '';

    foreach ($paragraphs as $paragraph) {
      $clean = trim($paragraph);

      if (!empty($clean)) {
        $withBr = nl2br($clean);
        $html .= "<p class='".$class."'>" . $withBr . "</p>\n";
      }
    }

    return $html;
  }
}
