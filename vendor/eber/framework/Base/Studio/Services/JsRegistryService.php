<?php

namespace Base\Studio\Services;

use Base\Module\MinifyModule;

/**
 * Servicio de descubrimiento, auto-detección de uso y persistencia de módulos JS y librerías.
 *
 * Gestiona jsConfig.json y App/Config/loadLibraryJsConfiguration.php desde Frame Studio.
 */
class JsRegistryService
{
  private const CORE_FILES = [
    'aaSvgStore.js',
    'querie.js',
    'lang.js',
    'uiFormUtils.js',
    'http.js',
    'confirmDialog.js',
    'notification.js',
  ];

  private const FILE_TO_MODULE_ALIASES = [
    'darkMode.js' => 'initDarkMode',
    'querie.js' => 'initResponsiveVisibility',
    'toast.js' => 'toastTrigger',
  ];

  /**
   * Especificación declarativa de los 56 módulos del framework:
   * - scope: core | global | hybrid | local
   * - patterns: regex PCRE estrictos (con límites de palabra/clase/contexto)
   * - requires: dependencias transitivas en runtime
   */
  private const MODULE_SPECS = [
    // Núcleo (7)
    'aaSvgStore' => [
      'scope' => 'core',
      'patterns' => ['/\bsvg\s*\(/', '/\bdata-icon-name\b/'],
      'requires' => [],
    ],
    'http' => [
      'scope' => 'core',
      'patterns' => ['/\bhttpRequest\s*\(/', '/\bhttpClient\b/'],
      'requires' => [],
    ],
    'lang' => [
      'scope' => 'core',
      'patterns' => ['/\b(?:window\.)?t\s*\(/', '/\bfmeLang\b/', '/\b__\s*\(/'],
      'requires' => [],
    ],
    'notification' => [
      'scope' => 'core',
      'patterns' => ['/\bshowNotification\s*\(/', '/#divNotification\b/', '/\bdata-notification\b/'],
      'requires' => [],
    ],
    'initResponsiveVisibility' => [
      'scope' => 'core',
      'patterns' => ['/(?<![a-zA-Z0-9_-])no-(?:phone|tablet|desk|dark-mode|light-mode)(?![a-zA-Z0-9_-])/'],
      'requires' => [],
    ],
    'uiFormUtils' => [
      'scope' => 'core',
      'patterns' => ['/\bFmeUi\b/', '/\buiInput\s*\(/', '/\buiForm\s*\(/'],
      'requires' => [],
    ],
    'confirmDialog' => [
      'scope' => 'core',
      'patterns' => ['/\bconfirmDialog\s*\(/', '/\bdata-confirm\b/'],
      'requires' => [],
    ],

    // Globales puros (3)
    'hideNavigationPath' => [
      'scope' => 'global',
      'patterns' => ['/\bhideNavigationPath\s*\(/'],
      'requires' => [],
    ],
    'protectedMenuImage' => [
      'scope' => 'global',
      'patterns' => ['/\bprotectedMenuImage\s*\(/', '/(?<![a-zA-Z0-9_-])protected-img(?![a-zA-Z0-9_-])/'],
      'requires' => [],
    ],
    'toUp' => [
      'scope' => 'global',
      'patterns' => ['/\btoUp\s*\(/', '/#toUp\b/'],
      'requires' => [],
    ],

    // Híbridos global + local (8)
    'floatingScroll' => [
      'scope' => 'hybrid',
      'patterns' => ['/(?<![a-zA-Z0-9_-])floating-scroll(?![a-zA-Z0-9_-])/', '/\bFloatingScroll\b/', '/\bdata-fs-/'],
      'requires' => [],
    ],
    'initDarkMode' => [
      'scope' => 'hybrid',
      'patterns' => ['/(?<![a-zA-Z0-9_-])dark-mode-toggle(?![a-zA-Z0-9_-])/', '/(?<![a-zA-Z0-9_-])dm-icon-(?:light|dark)(?![a-zA-Z0-9_-])/', '/\b(?:window\.)?toggleTheme\b/', '/\binitDarkMode\b/'],
      'requires' => [],
    ],
    'backgroundMotionText' => [
      'scope' => 'hybrid',
      'patterns' => ['/(?<![a-zA-Z0-9_-])background-motion-text(?![a-zA-Z0-9_-])/', '/\bdata-bmt(?:-|\b)/', '/\bBackgroundMotionText\b/', '/\bbackgroundMotionText\s*\(/'],
      'requires' => [],
    ],
    'scrollMemory' => [
      'scope' => 'hybrid',
      'patterns' => ['/\bdata-scroll-memory\b/', '/(?<![a-zA-Z0-9_-])scroll-memory(?![a-zA-Z0-9_-])/', '/\bdata-scroll-forward-container\b/', '/(?<![a-zA-Z0-9_-])(?:back-card-container|user-profile-preview|preview-profile)(?![a-zA-Z0-9_-])/', '/\bscrollMemory\s*\(/'],
      'requires' => [],
    ],
    'scrollObserver' => [
      'scope' => 'hybrid',
      'patterns' => ['/\bclass\s*=\s*["\'][^"\']*(?<![a-zA-Z0-9_-])observer(?![a-zA-Z0-9_-])/i', '/(?<![a-zA-Z0-9_-])ob-(?:desk-|mid-|sml-)?\d+(?![a-zA-Z0-9_-])/', '/\bdata-animate\b/', '/\bscrollObserver\b/'],
      'requires' => [],
    ],
    'animations' => [
      'scope' => 'hybrid',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:slide-in-(?:bottom|top|left|right)|fade-in|animate-(?:slow|slower|fast|infinite)|hover-(?:scale(?:-soft)?|lift(?:-ns|-no-shadow)?|shrink|tilt|spin|glow|arrow|slide-right))(?![a-zA-Z0-9_-])/', '/\bwindow\.animate\b/', '/\banimations\s*\(/'],
      'requires' => [],
    ],
    'commandPalette' => [
      'scope' => 'hybrid',
      'patterns' => ['/(?<![a-zA-Z0-9_-])fme-command-palette(?![a-zA-Z0-9_-])/', '/\bdata-command-palette\b/', '/\bdata-command-open\b/', '/\bcommandPalette\s*\(/'],
      'requires' => [],
    ],
    'toastTrigger' => [
      'scope' => 'hybrid',
      'patterns' => ['/\bdata-toast\b/', '/\b(?:window\.)?toast\s*\(/', '/\btoastTrigger\b/'],
      'requires' => [],
    ],

    // Locales (38)
    'accordion' => [
      'scope' => 'local',
      'patterns' => ['/\bclass\s*=\s*["\'][^"\']*(?<![a-zA-Z0-9_-])accordion(?![a-zA-Z0-9_-])/i', '/(?<![a-zA-Z0-9_-])accordion-(?:header|content|item)(?![a-zA-Z0-9_-])/', '/\bdata-accordion\b/', '/\baccordion\s*\(/'],
      'requires' => [],
    ],
    'adjustSizeHeight' => [
      'scope' => 'local',
      'patterns' => ['/\bclass\s*=\s*["\'][^"\']*(?<![a-zA-Z0-9_-])size-height(?![a-zA-Z0-9_-])/i', '/\bdata-size-subtract\b/', '/\badjustSizeHeight\s*\(/'],
      'requires' => [],
    ],
    'autoSubmitForm' => [
      'scope' => 'local',
      'patterns' => ['/\bclass\s*=\s*["\'][^"\']*(?<![a-zA-Z0-9_-])auto-submit(?![a-zA-Z0-9_-])/i', '/\bdata-auto-submit\b/', '/\bautoSubmitForm\s*\(/'],
      'requires' => [],
    ],
    'carousel' => [
      'scope' => 'local',
      'patterns' => ['/\bclass\s*=\s*["\'][^"\']*(?<![a-zA-Z0-9_-])carousel(?:-slide|-fade)?(?![a-zA-Z0-9_-])/i', '/(?<![a-zA-Z0-9_-])carousel-(?:inner|item|prev|next)(?![a-zA-Z0-9_-])/', '/\bdata-carousel\b/', '/\bcarousel\s*\(/'],
      'requires' => [],
    ],
    'codeBlock' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:code-block|post-content)(?![a-zA-Z0-9_-])/', '/<pre[^>]*>\s*<code\b/i', '/\bcodeBlock\s*\(/'],
      'requires' => [],
    ],
    'combobox' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])fme-combobox(?![a-zA-Z0-9_-])/', '/\bdata-combobox\b/', '/\bcombobox\s*\(/'],
      'requires' => [],
    ],
    'copyToClipboard' => [
      'scope' => 'local',
      'patterns' => ['/\bclass\s*=\s*["\'][^"\']*(?<![a-zA-Z0-9_-])copy-btn(?![a-zA-Z0-9_-])/i', '/\bdata-copy(?:-target)?\b/', '/\bcopyToClipboard\s*\(/'],
      'requires' => [],
    ],
    'cropImage' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])selectAndCropImage(?![a-zA-Z0-9_-])/', '/\buiInput\s*\(\s*[\'"]cropImage[\'"]/', '/\bcropImage\s*\(/'],
      'requires' => ['floatingScroll'],
    ],
    'cutPhrase' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])cut-phrase(?![a-zA-Z0-9_-])/', '/\bcutPhrase\s*\(/'],
      'requires' => [],
    ],
    'dataTable' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])fme-datatable(?![a-zA-Z0-9_-])/', '/\bdata-datatable\b/', '/\bdataTable\s*\(/'],
      'requires' => [],
    ],
    'datePicker' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:date-picker|fme-date)(?![a-zA-Z0-9_-])/', '/\bdata-datepicker\b/', '/\buiInput\s*\(\s*[\'"]datePicker[\'"]/', '/\bdatePicker\s*\(/'],
      'requires' => ['floatingScroll'],
    ],
    'drawer' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])fme-drawer(?![a-zA-Z0-9_-])/', '/\bdata-drawer(?:-open|-close)?\b/', '/\bdrawer\s*\(/'],
      'requires' => [],
    ],
    'dropdown' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])dropdown-select(?![a-zA-Z0-9_-])/', '/\bdata-dropdown\b/', '/\buiInput\s*\(\s*[\'"]dropdown[\'"]/', '/\bdropdown\s*\(/'],
      'requires' => ['floatingScroll'],
    ],
    'fileDropzone' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:file-dropzone|fme-dropzone)(?![a-zA-Z0-9_-])/', '/\buiInput\s*\(\s*[\'"]fileDropzone[\'"]/', '/\bfileDropzone\s*\(/'],
      'requires' => ['floatingScroll'],
    ],
    'formComponents' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:checkbox-switch|color-picker|ui-(?:textarea|text-input))(?![a-zA-Z0-9_-])/', '/\buiInput\s*\(\s*[\'"](?:textInput|textarea|colorPicker|switch|checkbox|radio)[\'"]/', '/\bformComponents\s*\(/'],
      'requires' => [],
    ],
    'hamburgerMenu' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:hamburger-(?:menu|toggle|overlay)|closed-hamburger)(?![a-zA-Z0-9_-])/', '/\bhamburgerMenu\s*\(/'],
      'requires' => [],
    ],
    'imageGallery' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:image-gallery|gallery-(?:item|main|thumbs))(?![a-zA-Z0-9_-])/', '/\bimageGallery\s*\(/'],
      'requires' => [],
    ],
    'inlineCarousel' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:inline-carousel|ic-track)(?![a-zA-Z0-9_-])/', '/\binlineCarousel\s*\(/'],
      'requires' => [],
    ],
    'loadImgModern' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])loadImgModern(?![a-zA-Z0-9_-])/', '/\buiInput\s*\(\s*[\'"]loadImgModern[\'"]/'],
      'requires' => ['floatingScroll'],
    ],
    'modal' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:modal-btn|modal-close-button)(?![a-zA-Z0-9_-])/', '/\bmodal\s*\(/'],
      'requires' => [],
    ],
    'modalMenu' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:open-modal-menu|content-modal-menu)(?![a-zA-Z0-9_-])/', '/\bmodalMenu\s*\(/'],
      'requires' => [],
    ],
    'multiStepForm' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])multi-step-form(?![a-zA-Z0-9_-])/', '/\bdata-multi-step\b/', '/\bclass\s*=\s*["\'][^"\']*(?<![a-zA-Z0-9_-])form-step(?![a-zA-Z0-9_-])/i', '/\buiForm\s*\(/', '/\bmultiStepForm\s*\(/'],
      'requires' => ['floatingScroll'],
    ],
    'otpCodeInput' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:otp-input|fme-otp)(?![a-zA-Z0-9_-])/', '/\buiInput\s*\(\s*[\'"]otpCodeInput[\'"]/', '/\botpCodeInput\s*\(/'],
      'requires' => [],
    ],
    'passwordInput' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:password-input|fme-password)(?![a-zA-Z0-9_-])/', '/\buiInput\s*\(\s*[\'"]passwordInput[\'"]/', '/\bpasswordInput\s*\(/'],
      'requires' => [],
    ],
    'rangeSlider' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:range-slider|fme-range)(?![a-zA-Z0-9_-])/', '/\buiInput\s*\(\s*[\'"]rangeSlider[\'"]/', '/\brangeSlider\s*\(/'],
      'requires' => [],
    ],
    'ratingInput' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:rating-input|fme-rating)(?![a-zA-Z0-9_-])/', '/\buiInput\s*\(\s*[\'"]ratingInput[\'"]/', '/\bratingInput\s*\(/'],
      'requires' => [],
    ],
    'remoteContent' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])remote-(?:container|content|btn)(?![a-zA-Z0-9_-])/', '/\bdata-remote\b/', '/\bremoteContent\s*\(/'],
      'requires' => [],
    ],
    'repeat_camp' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])repeat-camp(?![a-zA-Z0-9_-])/', '/\bdata-repeat-camp\b/', '/\buiInput\s*\(\s*[\'"]repeatCamp[\'"]/', '/\brepeat_camp\s*\(/'],
      'requires' => ['floatingScroll'],
    ],
    'sidebar' => [
      'scope' => 'local',
      'patterns' => ['/\bdata-sticky\s*=\s*["\']true["\']/i', '/\bsidebar\s*\(/'],
      'requires' => [],
    ],
    'sortableContent' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:sortable-(?:container|item|content-list|rrss-list))(?![a-zA-Z0-9_-])/', '/\bdata-sortable\b/', '/\bsortableContent\s*\(/'],
      'requires' => [],
    ],
    'stepperInput' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:stepper-input|fme-stepper)(?![a-zA-Z0-9_-])/', '/\buiInput\s*\(\s*[\'"]stepperInput[\'"]/', '/\bstepperInput\s*\(/'],
      'requires' => [],
    ],
    'tabs' => [
      'scope' => 'local',
      'patterns' => ['/\bclass\s*=\s*["\'][^"\']*(?<![a-zA-Z0-9_-])tabs(?![a-zA-Z0-9_-])/i', '/(?<![a-zA-Z0-9_-])tab-(?:btn|content)(?![a-zA-Z0-9_-])/', '/\bdata-tab\b/', '/\btabs\s*\(/'],
      'requires' => [],
    ],
    'tagsInput' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:tags-input|fme-tags)(?![a-zA-Z0-9_-])/', '/\buiInput\s*\(\s*[\'"]tagsInput[\'"]/', '/\btagsInput\s*\(/'],
      'requires' => ['floatingScroll'],
    ],
    'textAnimator' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])text-(?:animation|scramble|typewriter|counter|fade-blur|slide-up|split-chars)(?![a-zA-Z0-9_-])/', '/\bTextAnimator\b/', '/\btextAnimator\s*\(/'],
      'requires' => [],
    ],
    'textLimiter' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])text-limiter(?![a-zA-Z0-9_-])/', '/\buiInput\s*\(\s*[\'"]textLimiter[\'"]/', '/\btextLimiter\s*\(/'],
      'requires' => ['floatingScroll'],
    ],
    'timePicker' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])(?:time-picker|fme-time)(?![a-zA-Z0-9_-])/', '/\bdata-timepicker\b/', '/\buiInput\s*\(\s*[\'"]timePicker[\'"]/', '/\btimePicker\s*\(/'],
      'requires' => ['floatingScroll'],
    ],
    'tooltip' => [
      'scope' => 'local',
      'patterns' => ['/\bdata-tooltip\b/', '/\btooltip\s*\(/'],
      'requires' => [],
    ],
    'verticalMenu' => [
      'scope' => 'local',
      'patterns' => ['/(?<![a-zA-Z0-9_-])vertical-menu(?:-(?:item|header|link))?(?![a-zA-Z0-9_-])/', '/\bverticalMenu\s*\(/'],
      'requires' => [],
    ],
  ];

  /**
   * Tokens genéricos de HTML/CSS/JS excluidos al inferir selectores de módulos custom.
   */
  private const GENERIC_SELECTOR_TOKENS = [
    'body', 'html', 'head', 'main', 'header', 'footer', 'section', 'article', 'aside', 'nav',
    'div', 'span', 'button', 'input', 'form', 'select', 'textarea', 'option', 'label', 'fieldset',
    'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'ul', 'ol', 'li', 'dl', 'dt', 'dd',
    'img', 'svg', 'path', 'circle', 'rect', 'line', 'code', 'pre', 'script', 'style', 'link', 'meta',
    'href', 'src', 'alt', 'title', 'name', 'type', 'value', 'class', 'id', 'role', 'style',
    'disabled', 'readonly', 'checked', 'selected', 'required', 'multiple', 'hidden', 'open', 'show',
    'active', 'inactive', 'error', 'success', 'warning', 'info', 'not', 'and', 'or', 'is', 'has',
    'where', 'scope', 'root', 'fill', 'stroke', 'tabindex', 'aria', 'true', 'false', 'null',
    'data-value', 'data-id', 'data-index', 'data-type', 'data-name', 'data-src', 'data-key',
  ];

  private const LIBRARY_HINTS = [
    'Gsap' => ['/\bgsap\b/i', '/\bScrollTrigger\b/', '/\bdata-gsap\b/', '/(?<![a-zA-Z0-9_-])animated(?![a-zA-Z0-9_-])/'],
    'Charts' => ['/\bGraphicsModule\b/', '/\buiChart\s*\(/', '/(?<![a-zA-Z0-9_-])(?:fme-chart|chart-container)(?![a-zA-Z0-9_-])/', '/\bdata-chart\b/'],
  ];

  /**
   * Resuelve la ruta raíz del proyecto.
   */
  private static function resolveBasePath(?string $basePath): string
  {
    $raw = $basePath ?: (defined('ROOT_PATH') ? ROOT_PATH : getcwd());
    return rtrim(str_replace('\\', '/', (string)$raw), '/');
  }

  /**
   * Lee y normaliza jsConfig.json del proyecto.
   */
  public static function readJsConfig(string $basePath): array
  {
    $path = $basePath . '/jsConfig.json';
    $default = [
      'priority' => self::CORE_FILES,
      'exclude' => [],
      'functions' => [
        'defer' => [],
        'async' => [],
      ],
    ];

    if (!is_file($path)) {
      return $default;
    }

    $decoded = json_decode((string)file_get_contents($path), true);
    if (!is_array($decoded)) {
      return $default;
    }

    return [
      'priority' => array_values(array_filter(array_map('strval', (array)($decoded['priority'] ?? self::CORE_FILES)))),
      'exclude' => array_values(array_filter(array_map('strval', (array)($decoded['exclude'] ?? [])))),
      'functions' => [
        'defer' => is_array($decoded['functions']['defer'] ?? null) ? $decoded['functions']['defer'] : [],
        'async' => is_array($decoded['functions']['async'] ?? null) ? $decoded['functions']['async'] : [],
      ],
    ];
  }

  /**
   * Lee las librerías configuradas en App/Config/loadLibraryJsConfiguration.php.
   *
   * @return array<int, string>
   */
  public static function readConfiguredLibraries(string $basePath): array
  {
    $candidates = [
      $basePath . '/App/Config/loadLibraryJsConfiguration.php',
      $basePath . '/Resources/Config/loadLibraryJsConfiguration.php',
    ];

    foreach ($candidates as $file) {
      if (!is_file($file)) {
        continue;
      }
      $loaded = require $file;
      if (!is_array($loaded)) {
        continue;
      }
      $active = [];
      foreach ($loaded as $key => $val) {
        if (is_string($val) && $val !== '') {
          $active[] = $val;
        } elseif (is_string($key) && ($val === true || is_array($val))) {
          $active[] = $key;
        }
      }
      return array_values(array_unique($active));
    }

    return [];
  }

  /**
   * Extrae el primer bloque JSDoc de cabecera antes de cualquier código ejecutable.
   */
  private static function extractHeaderJsDoc(string $content): string
  {
    $head = ltrim($content, "\xEF\xBB\xBF\r\n\t ");
    $head = substr($head, 0, 65536);

    $offset = 0;
    $len = strlen($head);
    while ($offset < $len) {
      // Saltar espacios en blanco y saltos de línea
      if (preg_match('/\G\s+/s', $head, $ws, 0, $offset)) {
        $offset += strlen($ws[0]);
        continue;
      }
      // Permitir comentarios de una línea // antes del bloque JSDoc principal
      if (preg_match('/\G\/\/[^\r\n]*(?:\r?\n|$)/', $head, $lc, 0, $offset)) {
        $offset += strlen($lc[0]);
        continue;
      }
      // Bloque JSDoc principal
      if (preg_match('/\G\/\*\*[\s\S]*?\*\//', $head, $jm, 0, $offset)) {
        return $jm[0];
      }
      // Cualquier otro token indica código ejecutable antes de JSDoc
      if (preg_match('/\G(?:export\s+|function\s+|class\s+|const\s+|let\s+|var\s+|document\.|window\.)/', $head, $codeMatch, 0, $offset)) {
        return '';
      }
      return '';
    }

    return '';
  }

  /**
   * Limpia un título introductorio redundante (nombre de archivo o línea con emoji inicial).
   */
  private static function cleanIntroParagraphs(string $intro): string
  {
    $lines = preg_split('/\r?\n/', trim($intro)) ?: [];
    $kept = [];
    foreach ($lines as $i => $line) {
      $trimmed = trim($line);
      if ($i === 0 && $trimmed !== '') {
        $isFilenameTitle = (bool)preg_match('/^(?:[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]\s*)?[a-zA-Z0-9_.-]+\.js$/u', $trimmed);
        $isShortTitleOnly = (bool)preg_match('/^[A-Z][A-Za-z0-9_.-]{2,32}$/', $trimmed);
        if ($isFilenameTitle || $isShortTitleOnly) {
          continue;
        }
      }
      $kept[] = $line;
    }

    return trim(implode("\n", $kept));
  }

  /**
   * Construye una descripción corta de 1-2 frases limpias para tarjetas.
   */
  private static function buildShortDescription(string $descriptionText, string $introText): string
  {
    $source = trim($descriptionText) !== '' ? trim($descriptionText) : self::cleanIntroParagraphs($introText);
    if ($source === '') {
      return '';
    }

    // Seguridad extra: cortar antes de cualquier etiqueta JSDoc residual
    $source = preg_replace('/@[a-zA-Z0-9_-]+\b[\s\S]*$/', '', $source) ?? $source;
    $singleLine = trim((string)preg_replace('/\s+/', ' ', $source));
    if ($singleLine === '') {
      return '';
    }

    // Limitar a 1-2 frases y ~190 caracteres
    if (preg_match('/^(.+?[.!?])(?:\s+(.+?[.!?]))?(?:\s|$)/u', $singleLine, $sm)) {
      $twoSentences = trim($sm[1] . (isset($sm[2]) ? ' ' . $sm[2] : ''));
      if (mb_strlen($twoSentences, 'UTF-8') <= 190) {
        return $twoSentences;
      }
      if (mb_strlen($sm[1], 'UTF-8') <= 190) {
        return trim($sm[1]);
      }
    }

    if (mb_strlen($singleLine, 'UTF-8') <= 190) {
      return $singleLine;
    }

    $cut = mb_substr($singleLine, 0, 187, 'UTF-8');
    $lastSpace = mb_strrpos($cut, ' ', 0, 'UTF-8');
    if ($lastSpace !== false && $lastSpace > 110) {
      $cut = mb_substr($cut, 0, $lastSpace, 'UTF-8');
    }
    return rtrim($cut, " .,;:") . '…';
  }

  /**
   * Normaliza un bloque @example preservando saltos de línea, indentación relativa, título, descripción e idioma.
   */
  private static function normalizeExampleBlock(string $rawExample): array
  {
    $lines = preg_split('/\r?\n/', $rawExample) ?: [];

    // Recortar líneas vacías al inicio y final
    while (!empty($lines) && trim($lines[0]) === '') {
      array_shift($lines);
    }
    while (!empty($lines) && trim($lines[count($lines) - 1]) === '') {
      array_pop($lines);
    }

    if (empty($lines)) {
      return ['title' => 'Ejemplo', 'description' => '', 'lang' => 'js', 'code' => ''];
    }

    // Dedent del margen común en líneas no vacías
    $minIndent = null;
    foreach ($lines as $line) {
      if (trim($line) === '') {
        continue;
      }
      if (preg_match('/^([ \t]*)/', $line, $im)) {
        $indentLen = strlen(str_replace("\t", '  ', $im[1]));
        if ($minIndent === null || $indentLen < $minIndent) {
          $minIndent = $indentLen;
        }
      }
    }

    if ($minIndent !== null && $minIndent > 0) {
      $lines = array_map(static function (string $line) use ($minIndent): string {
        if (trim($line) === '') {
          return '';
        }
        $expanded = preg_replace_callback('/^[ \t]+/', static fn(array $m): string => str_replace("\t", '  ', $m[0]), $line) ?? $line;
        return substr($expanded, $minIndent);
      }, $lines);
    }

    $title = '';
    $description = '';

    $firstTrimmed = trim($lines[0]);
    if (count($lines) > 1) {
      if (preg_match('/^\/\/\s*(?!@desc\b)(.+)$/', $firstTrimmed, $cm)) {
        $title = trim($cm[1]);
        array_shift($lines);
      } elseif (preg_match('/^<!--\s*(?!@desc\b)(.+?)\s*-->$/', $firstTrimmed, $hm)) {
        $title = trim($hm[1]);
        array_shift($lines);
      } elseif (preg_match('/^\/\*\s*(?!@desc\b)(.+?)\s*\*\/$/', $firstTrimmed, $bm)) {
        $title = trim($bm[1]);
        array_shift($lines);
      }
    }

    while (!empty($lines) && trim($lines[0]) === '') {
      array_shift($lines);
    }

    if (!empty($lines) && count($lines) > 1) {
      $descTrimmed = trim($lines[0]);
      if (preg_match('/^\/\/\s*@desc\s+(.+)$/i', $descTrimmed, $dm)) {
        $description = trim($dm[1]);
        array_shift($lines);
      } elseif (preg_match('/^<!--\s*@desc\s+(.+?)\s*-->$/i', $descTrimmed, $dh)) {
        $description = trim($dh[1]);
        array_shift($lines);
      } elseif (preg_match('/^\/\*\s*@desc\s+(.+?)\s*\*\/$/i', $descTrimmed, $db)) {
        $description = trim($db[1]);
        array_shift($lines);
      }
    }

    while (!empty($lines) && trim($lines[0]) === '') {
      array_shift($lines);
    }

    $code = implode("\n", $lines);
    $trimmedCode = ltrim($code);

    $lang = 'js';
    $startsWithHtmlTag = (bool)preg_match('/^<(?:[a-zA-Z][a-zA-Z0-9-]*|!--|!DOCTYPE)/', $trimmedCode);
    $startsWithCssRule = (bool)preg_match(
      '/^(?::root\b|@(?:media|keyframes|layer|supports|import)\b|--[a-zA-Z0-9_-]+\s*:|(?:[.#*][a-zA-Z0-9_-]+|[a-zA-Z][a-zA-Z0-9_-]*)(?:\s*,\s*[.#*a-zA-Z0-9_-]+)*[^{};]{0,80}\{(?:\s*[\r\n]|\s*(?:--|[a-zA-Z-]+\s*:)))/',
      $trimmedCode
    );
    $hasJsKeywords = (bool)preg_match('/\b(?:export|import|const|let|var|function|async|await|document\.|window\.)\b/', $code);
    $hasHtmlTags = (bool)preg_match('/<[a-zA-Z][a-zA-Z0-9-]*(?:\s|>|\/)/', $code);

    if ($startsWithHtmlTag) {
      $lang = 'html';
    } elseif (stripos($title, 'jsConfig') !== false || preg_match('/\bjson\b/i', $title) || preg_match('/^(?:\{|\[|"[a-zA-Z0-9_.-]+"\s*:)/', $trimmedCode)) {
      $lang = 'json';
    } elseif ($startsWithCssRule || (preg_match('/\bcss\b/i', $title) && !$hasHtmlTags && !$hasJsKeywords)) {
      $lang = 'css';
    } elseif ($hasHtmlTags) {
      $lang = 'html';
    }

    if ($title === '') {
      $title = match ($lang) {
        'html' => 'Ejemplo en HTML',
        'css' => 'Personalización CSS',
        'json' => 'Configuración en jsConfig.json',
        default => 'Ejemplo en JavaScript',
      };
    }

    return [
      'title' => $title,
      'description' => $description,
      'lang' => $lang,
      'code' => $code,
    ];
  }

  /**
   * Extrae un segmento delimitado por delimitadores balanceados ($open / $close) respetando comillas.
   *
   * @return array{0: string, 1: string}|null [contenido interno, resto tras el cierre]
   */
  private static function extractBalancedDelimiter(string $text, string $open, string $close): ?array
  {
    $len = strlen($text);
    if ($len === 0 || $text[0] !== $open) {
      return null;
    }

    $depth = 0;
    $inQuote = null;
    $escaped = false;

    for ($i = 0; $i < $len; $i++) {
      $ch = $text[$i];

      if ($escaped) {
        $escaped = false;
        continue;
      }
      if ($ch === '\\') {
        $escaped = true;
        continue;
      }
      if ($inQuote !== null) {
        if ($ch === $inQuote) {
          $inQuote = null;
        }
        continue;
      }
      if ($ch === "'" || $ch === '"' || $ch === '`') {
        $inQuote = $ch;
        continue;
      }
      if ($ch === $open) {
        $depth++;
        continue;
      }
      if ($ch === $close) {
        $depth--;
        if ($depth === 0) {
          return [substr($text, 1, $i - 1), substr($text, $i + 1)];
        }
      }
    }

    return null;
  }

  /**
   * Parsea una línea @param JSDoc en estructura uniforme, soportando corchetes balanceados en valores por defecto.
   */
  private static function parseParamTag(string $rawLine): ?array
  {
    $line = trim($rawLine);
    if ($line === '') {
      return null;
    }

    $type = 'any';
    $rest = $line;
    $typeParts = self::extractBalancedDelimiter($line, '{', '}');
    if ($typeParts !== null) {
      $type = trim($typeParts[0]) !== '' ? trim($typeParts[0]) : 'any';
      $rest = ltrim($typeParts[1]);
    }

    $name = '';
    $default = '';
    $optional = false;
    $description = '';

    $bracketParts = self::extractBalancedDelimiter($rest, '[', ']');
    if ($bracketParts !== null) {
      $optional = true;
      $inner = trim($bracketParts[0]);
      $after = ltrim($bracketParts[1]);
      $description = trim((string)preg_replace('/^[-–—:]\s*/', '', $after));
      if (str_contains($inner, '=')) {
        [$n, $d] = explode('=', $inner, 2);
        $name = trim($n);
        $default = trim($d);
      } else {
        $name = $inner;
      }
    } elseif (preg_match('/^([a-zA-Z0-9_$.]+)\s*(?:[-–—:]\s*)?(.*)$/', $rest, $nm)) {
      $name = trim($nm[1]);
      $description = trim($nm[2]);
    } else {
      return null;
    }

    if ($name === '') {
      return null;
    }

    return [
      'name' => $name,
      'type' => $type,
      'default' => $default,
      'optional' => $optional,
      'description' => $description,
    ];
  }

  /**
   * Parsea una línea @css en selector y descripción.
   */
  private static function parseCssTag(string $rawLine): ?array
  {
    $line = trim($rawLine);
    if ($line === '') {
      return null;
    }

    if (preg_match('/^(\S+(?:\s*\/\s*\S+)?)\s+[-–—:]\s+(.+)$/', $line, $m)) {
      return [
        'selector' => trim($m[1]),
        'description' => trim($m[2]),
      ];
    }
    if (preg_match('/^(\S+)\s+(.+)$/', $line, $m)) {
      return [
        'selector' => trim($m[1]),
        'description' => trim($m[2]),
      ];
    }

    return [
      'selector' => $line,
      'description' => '',
    ];
  }

  /**
   * Parsea una línea @cssvar en nombre, valor por defecto y descripción.
   */
  private static function parseCssVarTag(string $rawLine): ?array
  {
    $line = trim($rawLine);
    if ($line === '') {
      return null;
    }

    $rawName = $line;
    $description = '';
    if (preg_match('/^([^\s]+)\s+[-–—:]\s+(.+)$/', $line, $m)) {
      $rawName = trim($m[1]);
      $description = trim($m[2]);
    } elseif (preg_match('/^([^\s]+)\s+(.+)$/', $line, $m)) {
      $rawName = trim($m[1]);
      $description = trim($m[2]);
    }

    $name = $rawName;
    $default = '';
    if (str_contains($rawName, '=')) {
      [$n, $d] = explode('=', $rawName, 2);
      $name = trim($n);
      $default = trim($d, " \t\"'");
    }
    if ($default === '' && preg_match('/\((?:[^)]*?\bdefecto\s*:\s*([^);]+))/i', $description, $dm)) {
      $default = trim($dm[1], " \t\"'");
    }

    return [
      'name' => $name,
      'default' => $default,
      'description' => $description,
    ];
  }

  /**
   * Parsea una línea @attribute en nombre, valores posibles, defecto, opcionalidad y descripción.
   */
  private static function parseAttributeTag(string $rawLine): ?array
  {
    $line = trim($rawLine);
    if ($line === '') {
      return null;
    }

    // Extraer primer token respetando comillas para soportar data-foo="a b"
    $len = strlen($line);
    $inQuote = null;
    $splitPos = null;
    for ($i = 0; $i < $len; $i++) {
      $ch = $line[$i];
      if ($inQuote !== null) {
        if ($ch === $inQuote) {
          $inQuote = null;
        }
        continue;
      }
      if ($ch === '"' || $ch === "'") {
        $inQuote = $ch;
        continue;
      }
      if ($ch === ' ' || $ch === "\t") {
        $splitPos = $i;
        break;
      }
    }

    if ($splitPos !== null) {
      $rawName = trim(substr($line, 0, $splitPos));
      $after = ltrim(substr($line, $splitPos));
      $description = trim((string)preg_replace('/^[-–—:]\s*/', '', $after));
    } else {
      $rawName = $line;
      $description = '';
    }

    $name = $rawName;
    $values = '';
    if (str_contains($rawName, '=')) {
      [$base, $rawVals] = explode('=', $rawName, 2);
      $name = trim($base);
      $values = trim($rawVals, " \t\"'");
    }

    $default = '';
    if (preg_match('/\((?:[^)]*?\bdefecto\s*:\s*([^);]+))/i', $description, $dm)) {
      $default = trim($dm[1], " \t\"'");
    }

    $isRequired = (bool)preg_match('/^\(?\s*(?:requerido|obligatorio)\b/i', $description)
      || (stripos($description, 'requerido') !== false && stripos($description, 'opcional') === false);
    $optional = !$isRequired && (stripos($description, 'opcional') !== false || str_contains($rawName, '='));

    return [
      'name' => $name,
      'values' => $values,
      'default' => $default,
      'optional' => $optional,
      'description' => $description,
    ];
  }

  /**
   * Parsea una línea @method / @api en firma y descripción.
   */
  private static function parseMethodTag(string $rawLine): ?array
  {
    $line = trim($rawLine);
    if ($line === '') {
      return null;
    }

    if (preg_match('/^(.+?)\s+[-–—:]\s+(.+)$/', $line, $m)) {
      return [
        'signature' => trim($m[1]),
        'description' => trim($m[2]),
      ];
    }

    // Buscar cierre de paréntesis si la firma tiene argumentos
    $parenPos = strpos($line, '(');
    if ($parenPos !== false) {
      $restFromParen = substr($line, $parenPos);
      $balanced = self::extractBalancedDelimiter($restFromParen, '(', ')');
      if ($balanced !== null) {
        $sig = trim(substr($line, 0, $parenPos) . '(' . $balanced[0] . ')');
        $desc = trim((string)preg_replace('/^[-–—:]\s*/', '', ltrim($balanced[1])));
        return [
          'signature' => $sig,
          'description' => $desc,
        ];
      }
    }

    if (preg_match('/^(\S+)\s+(.+)$/', $line, $m)) {
      return [
        'signature' => trim($m[1]),
        'description' => trim($m[2]),
      ];
    }

    return [
      'signature' => $line,
      'description' => '',
    ];
  }

  /**
   * Parsea una línea @event / @fires / @listens en nombre, dirección (emite/escucha) y descripción.
   */
  private static function parseEventTag(string $rawLine, string $defaultDirection = 'emite'): ?array
  {
    $line = trim($rawLine);
    if ($line === '') {
      return null;
    }

    $direction = $defaultDirection;
    if (preg_match('/^\[(emite|escucha)\]\s+(.+)$/i', $line, $dirPre)) {
      $direction = strtolower($dirPre[1]);
      $line = trim($dirPre[2]);
    }

    $name = $line;
    $description = '';
    if (preg_match('/^(\S+)\s+(?:\[(emite|escucha)\]\s*)?[-–—:]\s+(.+)$/i', $line, $m)) {
      $name = trim($m[1]);
      if (!empty($m[2])) {
        $direction = strtolower($m[2]);
      }
      $description = trim($m[3]);
    } elseif (preg_match('/^(\S+)\s+(.+)$/', $line, $m)) {
      $name = trim($m[1]);
      $description = trim($m[2]);
    }

    if (preg_match('/^\[(emite|escucha)\]\s*(.+)$/i', $description, $dirDesc)) {
      $direction = strtolower($dirDesc[1]);
      $description = trim($dirDesc[2]);
    }

    return [
      'name' => $name,
      'direction' => $direction,
      'description' => $description,
    ];
  }

  /**
   * Normaliza bloques multilínea de @description preservando párrafos y listas con viñetas.
   */
  private static function formatDescriptionLines(array $lines): string
  {
    $blocks = [];
    $currentLines = [];

    $flush = static function () use (&$currentLines, &$blocks): void {
      if (empty($currentLines)) {
        return;
      }
      $out = [];
      foreach ($currentLines as $ln) {
        $t = trim($ln);
        if ($t === '') {
          continue;
        }
        $isListItem = (bool)preg_match('/^(?:[-*•]|\d+[.)])\s+/', $t);
        if ($isListItem || empty($out)) {
          $out[] = $t;
        } else {
          $out[count($out) - 1] .= ' ' . $t;
        }
      }
      if (!empty($out)) {
        $blocks[] = implode("\n", $out);
      }
      $currentLines = [];
    };

    foreach ($lines as $line) {
      if (trim($line) === '') {
        $flush();
      } else {
        $currentLines[] = $line;
      }
    }
    $flush();

    return trim(implode("\n\n", $blocks));
  }

  /**
   * Detecta atributos data-* presentes en los ejemplos que no estén documentados explícitamente.
   */
  private static function extractDataAttributesFromExamples(array $examples, array $existingAttributes): array
  {
    $known = [];
    foreach ($existingAttributes as $attr) {
      $base = strtolower(trim(explode('=', (string)($attr['name'] ?? ''), 2)[0]));
      if ($base !== '') {
        $known[$base] = true;
      }
    }

    $result = $existingAttributes;
    foreach ($examples as $ex) {
      if (($ex['lang'] ?? '') !== 'html') {
        continue;
      }
      if (preg_match_all('/\b(data-[a-zA-Z0-9_-]+)\b/', (string)($ex['code'] ?? ''), $am)) {
        foreach ($am[1] as $attrName) {
          $key = strtolower($attrName);
          if (isset($known[$key])) {
            continue;
          }
          $known[$key] = true;
          $result[] = [
            'name' => $attrName,
            'optional' => true,
            'description' => 'Atributo HTML utilizado en los ejemplos del módulo.',
          ];
        }
      }
    }

    return $result;
  }

  /**
   * Parsea línea por línea el bloque JSDoc principal preservando indentación y ejemplos.
   */
  private static function parseHeaderJsDoc(string $rawBlock): array
  {
    if ($rawBlock === '') {
      return [
        'tagModule' => '',
        'scope' => '',
        'shortDescription' => '',
        'fullDescription' => '',
        'notes' => [],
        'examples' => [],
        'params' => [],
        'cssClasses' => [],
        'cssVars' => [],
        'attributes' => [],
        'methods' => [],
        'events' => [],
        'requires' => [],
      ];
    }

    $inner = preg_replace('/^\/\*\*\s*|\s*\*\/$/', '', $rawBlock) ?? '';
    $rawLines = preg_split('/\r?\n/', $inner) ?: [];

    $cleanLines = array_map(static function (string $line): string {
      return preg_replace('/^[ \t]*\* ?/', '', $line) ?? $line;
    }, $rawLines);

    $section = 'intro';
    $introLines = [];
    $descriptionLines = [];
    $notesRaw = [];
    $examplesRaw = [];
    $currentExampleLines = [];
    $paramsRaw = [];
    $cssRaw = [];
    $cssVarsRaw = [];
    $attributesRaw = [];
    $methodsRaw = [];
    $eventsRaw = [];
    $requires = [];
    $tagModule = '';
    $scope = '';

    $flushExample = static function () use (&$currentExampleLines, &$examplesRaw): void {
      if (!empty($currentExampleLines)) {
        $examplesRaw[] = implode("\n", $currentExampleLines);
        $currentExampleLines = [];
      }
    };

    foreach ($cleanLines as $line) {
      if ($section === 'example' && preg_match('/^[ \t]*@desc\b/i', $line)) {
        $currentExampleLines[] = $line;
        continue;
      }

      if (preg_match('/^[ \t]*@([a-zA-Z0-9_-]+)(?:[ \t]+(.*))?$/', $line, $tm)) {
        $tag = strtolower($tm[1]);
        $rest = $tm[2] ?? '';

        if ($section === 'example') {
          $flushExample();
        }

        switch ($tag) {
          case 'function':
          case 'module':
            $section = 'other';
            if ($tagModule === '' && preg_match('/^([a-zA-Z0-9_]+)/', trim($rest), $mm)) {
              $tagModule = $mm[1];
            }
            break;

          case 'scope':
            $section = 'other';
            $candidateScope = strtolower(trim($rest));
            if (in_array($candidateScope, ['core', 'global', 'hybrid', 'local'], true)) {
              $scope = $candidateScope;
            }
            break;

          case 'description':
            $section = 'description';
            if (trim($rest) !== '') {
              $descriptionLines[] = trim($rest);
            }
            break;

          case 'note':
            $section = 'note';
            if (trim($rest) !== '') {
              $notesRaw[] = trim($rest);
            }
            break;

          case 'example':
            $section = 'example';
            $currentExampleLines = [];
            if (trim($rest) !== '') {
              $currentExampleLines[] = $rest;
            }
            break;

          case 'param':
            $section = 'param';
            if (trim($rest) !== '') {
              $paramsRaw[] = trim($rest);
            }
            break;

          case 'css':
            $section = 'css';
            if (trim($rest) !== '') {
              $cssRaw[] = trim($rest);
            }
            break;

          case 'cssvar':
            $section = 'cssvar';
            if (trim($rest) !== '') {
              $cssVarsRaw[] = trim($rest);
            }
            break;

          case 'attribute':
            $section = 'attribute';
            if (trim($rest) !== '') {
              $attributesRaw[] = trim($rest);
            }
            break;

          case 'method':
          case 'api':
            $section = 'method';
            if (trim($rest) !== '') {
              $methodsRaw[] = trim($rest);
            }
            break;

          case 'event':
          case 'fires':
            $section = 'event';
            if (trim($rest) !== '') {
              $eventsRaw[] = ['raw' => trim($rest), 'defaultDir' => 'emite'];
            }
            break;

          case 'listens':
            $section = 'event';
            if (trim($rest) !== '') {
              $eventsRaw[] = ['raw' => trim($rest), 'defaultDir' => 'escucha'];
            }
            break;

          case 'requires':
            $section = 'requires';
            if (trim($rest) !== '') {
              $requires[] = trim(explode('-', $rest)[0]);
            }
            break;

          default:
            $section = 'other';
            break;
        }
        continue;
      }

      switch ($section) {
        case 'intro':
          $introLines[] = $line;
          break;
        case 'description':
          $descriptionLines[] = trim($line);
          break;
        case 'note':
          if (trim($line) !== '' && !empty($notesRaw)) {
            $lastIdx = count($notesRaw) - 1;
            $notesRaw[$lastIdx] .= ' ' . trim($line);
          }
          break;
        case 'example':
          $currentExampleLines[] = $line;
          break;
        case 'param':
          if (trim($line) !== '' && !empty($paramsRaw)) {
            $lastIdx = count($paramsRaw) - 1;
            $paramsRaw[$lastIdx] .= ' ' . trim($line);
          }
          break;
        case 'css':
          if (trim($line) !== '' && !empty($cssRaw)) {
            $lastIdx = count($cssRaw) - 1;
            $cssRaw[$lastIdx] .= ' ' . trim($line);
          }
          break;
        case 'cssvar':
          if (trim($line) !== '' && !empty($cssVarsRaw)) {
            $lastIdx = count($cssVarsRaw) - 1;
            $cssVarsRaw[$lastIdx] .= ' ' . trim($line);
          }
          break;
        case 'attribute':
          if (trim($line) !== '' && !empty($attributesRaw)) {
            $lastIdx = count($attributesRaw) - 1;
            $attributesRaw[$lastIdx] .= ' ' . trim($line);
          }
          break;
        case 'method':
          if (trim($line) !== '' && !empty($methodsRaw)) {
            $lastIdx = count($methodsRaw) - 1;
            $methodsRaw[$lastIdx] .= ' ' . trim($line);
          }
          break;
        case 'event':
          if (trim($line) !== '' && !empty($eventsRaw)) {
            $lastIdx = count($eventsRaw) - 1;
            $eventsRaw[$lastIdx]['raw'] .= ' ' . trim($line);
          }
          break;
        default:
          break;
      }
    }

    if ($section === 'example') {
      $flushExample();
    }

    $introText = trim(implode("\n", $introLines));
    $cleanIntro = self::cleanIntroParagraphs($introText);
    $descriptionText = self::formatDescriptionLines($descriptionLines);

    $shortDescription = self::buildShortDescription($descriptionText, $introText);

    if (mb_strlen($descriptionText, 'UTF-8') >= 60) {
      $fullDescription = $descriptionText;
    } else {
      $fullParts = [];
      if ($descriptionText !== '') {
        $fullParts[] = $descriptionText;
      }
      if ($cleanIntro !== '') {
        $normIntro = trim((string)preg_replace('/\s+/', ' ', $cleanIntro));
        $normDesc = trim((string)preg_replace('/\s+/', ' ', $descriptionText));
        if ($normDesc === '' || (!str_contains($normDesc, $normIntro) && !str_contains($normIntro, $normDesc))) {
          if ($normDesc === '') {
            $fullParts[] = $cleanIntro;
          } else {
            array_unshift($fullParts, $cleanIntro);
          }
        }
      }
      $fullDescription = trim(implode("\n\n", array_filter($fullParts)));
    }

    $notes = array_values(array_filter(array_map('trim', $notesRaw), static fn(string $n): bool => $n !== ''));

    $examples = [];
    foreach ($examplesRaw as $rawEx) {
      $normalized = self::normalizeExampleBlock($rawEx);
      if ($normalized['code'] !== '') {
        $examples[] = $normalized;
      }
    }

    $params = [];
    foreach ($paramsRaw as $rawParam) {
      $parsed = self::parseParamTag($rawParam);
      if ($parsed !== null) {
        $params[] = $parsed;
      }
    }

    $cssClasses = [];
    foreach ($cssRaw as $rawCss) {
      $parsed = self::parseCssTag($rawCss);
      if ($parsed !== null) {
        $cssClasses[] = $parsed;
      }
    }

    $cssVars = [];
    foreach ($cssVarsRaw as $rawVar) {
      $parsed = self::parseCssVarTag($rawVar);
      if ($parsed !== null) {
        $cssVars[] = $parsed;
      }
    }

    $attributes = [];
    foreach ($attributesRaw as $rawAttr) {
      $parsed = self::parseAttributeTag($rawAttr);
      if ($parsed !== null) {
        $attributes[] = $parsed;
      }
    }
    $attributes = self::extractDataAttributesFromExamples($examples, $attributes);

    $methods = [];
    foreach ($methodsRaw as $rawMethod) {
      $parsed = self::parseMethodTag($rawMethod);
      if ($parsed !== null) {
        $methods[] = $parsed;
      }
    }

    $events = [];
    foreach ($eventsRaw as $evItem) {
      $parsed = self::parseEventTag($evItem['raw'], $evItem['defaultDir']);
      if ($parsed !== null) {
        $events[] = $parsed;
      }
    }

    return [
      'tagModule' => $tagModule,
      'scope' => $scope,
      'shortDescription' => $shortDescription,
      'fullDescription' => $fullDescription !== '' ? $fullDescription : $shortDescription,
      'notes' => $notes,
      'examples' => $examples,
      'params' => $params,
      'cssClasses' => $cssClasses,
      'cssVars' => $cssVars,
      'attributes' => $attributes,
      'methods' => $methods,
      'events' => $events,
      'requires' => array_values(array_unique(array_filter($requires))),
    ];
  }

  /**
   * Genera un fragmento JSON formateado listo para usar en jsConfig.json.
   */
  private static function buildJsConfigSnippet(
    string $basename,
    string $moduleName,
    string $mode,
    array $configuredArgs,
    array $params
  ): string {
    if (in_array($basename, self::CORE_FILES, true)) {
      return (string)json_encode(
        ['priority' => [$basename]],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
      );
    }

    $snippetArgs = [];
    if (!empty($configuredArgs)) {
      $snippetArgs = array_values($configuredArgs);
    } else {
      foreach ($params as $param) {
        $pName = (string)($param['name'] ?? '');
        if ($pName === '' || str_contains($pName, '.')) {
          continue;
        }
        $def = trim((string)($param['default'] ?? ''));
        if ($def !== '') {
          if (($def[0] === "'" && str_ends_with($def, "'")) || ($def[0] === '"' && str_ends_with($def, '"'))) {
            $snippetArgs[] = substr($def, 1, -1);
          } elseif ($def === 'true') {
            $snippetArgs[] = true;
          } elseif ($def === 'false') {
            $snippetArgs[] = false;
          } elseif (is_numeric($def)) {
            $snippetArgs[] = str_contains($def, '.') ? (float)$def : (int)$def;
          } elseif ($def === '{}') {
            $snippetArgs[] = new \stdClass();
          } elseif ($def === '[]') {
            $snippetArgs[] = [];
          } else {
            $snippetArgs[] = $def;
          }
        }
      }
    }

    $section = ($mode === 'async') ? 'async' : 'defer';
    $payload = [
      'functions' => [
        $section => [
          $moduleName => $snippetArgs,
        ],
      ],
    ];

    return (string)json_encode(
      $payload,
      JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
  }

  /**
   * Extrae metadatos JSDoc, nombre exportado y selectores de un archivo JS.
   */
  private static function inspectJsFile(string $filePath): array
  {
    $basename = basename($filePath);
    $stem = pathinfo($basename, PATHINFO_FILENAME);
    $content = (string)@file_get_contents($filePath);
    $headerBlock = self::extractHeaderJsDoc($content);
    $docs = self::parseHeaderJsDoc($headerBlock);

    if (isset(self::FILE_TO_MODULE_ALIASES[$basename])) {
      $moduleName = self::FILE_TO_MODULE_ALIASES[$basename];
    } elseif ($docs['tagModule'] !== '') {
      $moduleName = $docs['tagModule'];
    } elseif (preg_match('/export\s+(?:async\s+)?function\s+' . preg_quote($stem, '/') . '\s*\(/', $content)) {
      $moduleName = $stem;
    } elseif (preg_match('/export\s+(?:async\s+)?function\s+([a-zA-Z0-9_]+)\s*\(/', $content, $m)) {
      $moduleName = $m[1];
    } else {
      $moduleName = $stem;
    }

    // Extraer selectores únicamente para módulos custom (los del framework usan MODULE_SPECS estricto)
    $selectors = [];
    $isKnownFrameworkModule = isset(self::MODULE_SPECS[$moduleName]);
    $normFilePath = str_replace('\\', '/', $filePath);
    $isFrameworkFile = str_contains($normFilePath, '/Resources/Js/');

    if (!$isKnownFrameworkModule && !$isFrameworkFile) {
      if (preg_match_all('/(?:querySelector(?:All)?|getElementsByClassName|getElementById)\(\s*[\'"]([^\'"]+)[\'"]/', $content, $sm)) {
        foreach ($sm[1] as $rawSel) {
          if (preg_match_all('/(?:\.([a-zA-Z][a-zA-Z0-9_-]{3,})|#([a-zA-Z][a-zA-Z0-9_-]{3,})|\[(data-[a-zA-Z0-9_-]{3,}))/', $rawSel, $parts, PREG_SET_ORDER)) {
            foreach ($parts as $match) {
              $tok = $match[1] !== '' ? $match[1] : ($match[2] !== '' ? $match[2] : ($match[3] ?? ''));
              if ($tok !== '' && !in_array(strtolower($tok), self::GENERIC_SELECTOR_TOKENS, true)) {
                $selectors[] = $tok;
              }
            }
          }
        }
      }
    }

    $specScope = self::MODULE_SPECS[$moduleName]['scope'] ?? '';
    $resolvedScope = $docs['scope'] !== ''
      ? $docs['scope']
      : ($specScope !== '' ? $specScope : (in_array($basename, self::CORE_FILES, true) ? 'core' : 'local'));

    $specRequires = self::MODULE_SPECS[$moduleName]['requires'] ?? [];
    $mergedRequires = array_values(array_unique(array_merge($docs['requires'], $specRequires)));

    return [
      'module' => $moduleName,
      'scope' => $resolvedScope,
      'description' => $docs['shortDescription'] !== ''
        ? $docs['shortDescription']
        : "Módulo personalizado ({$moduleName}) cargado mediante jsConfig.json.",
      'shortDescription' => $docs['shortDescription'] !== ''
        ? $docs['shortDescription']
        : "Módulo personalizado ({$moduleName}) cargado mediante jsConfig.json.",
      'docs' => [
        'fullDescription' => $docs['fullDescription'] !== ''
          ? $docs['fullDescription']
          : "Módulo JavaScript ({$basename}) activado desde jsConfig.json. Funciona de forma automática sin requerir atributos HTML obligatorios salvo que sus notas o ejemplos indiquen selectores específicos.",
        'notes' => $docs['notes'],
        'examples' => $docs['examples'],
        'params' => $docs['params'],
        'cssClasses' => $docs['cssClasses'],
        'cssVars' => $docs['cssVars'],
        'attributes' => $docs['attributes'],
        'methods' => $docs['methods'],
        'events' => $docs['events'],
        'requires' => $mergedRequires,
      ],
      'requires' => $mergedRequires,
      'sizeBytes' => is_file($filePath) ? (int)filesize($filePath) : 0,
      'selectors' => array_values(array_unique($selectors)),
    ];
  }

  /**
   * Obtiene el catálogo completo de módulos JS, librerías y estado actual de jsConfig.json.
   */
  public static function getCatalog(?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $jsConfig = self::readJsConfig($root);
    $activeLibraries = self::readConfiguredLibraries($root);

    $jsDirs = [
      ['dir' => $root . '/App/Public/Js', 'source' => 'app', 'category' => 'custom'],
      ['dir' => $root . '/Resources/Js', 'source' => 'framework', 'category' => 'auto'],
      ['dir' => $root . '/vendor/eber/framework/Resources/Js', 'source' => 'framework', 'category' => 'auto'],
    ];

    $frameworkResourcesJs = str_replace('\\', '/', dirname(__DIR__, 3)) . '/Resources/Js';
    if (is_dir($frameworkResourcesJs)) {
      $jsDirs[] = ['dir' => $frameworkResourcesJs, 'source' => 'framework', 'category' => 'auto'];
    }

    // Registrar previamente los archivos del framework para detectar sobrescrituras desde App/Public/Js
    $frameworkBasenames = [];
    foreach ($jsDirs as $entry) {
      if ($entry['source'] !== 'framework' || !is_dir($entry['dir'])) {
        continue;
      }
      foreach (MinifyModule::getDirectoryFilesRecursive($entry['dir'], 'js') as $fwFilePath) {
        $frameworkBasenames[basename($fwFilePath)] = true;
      }
    }

    $seenFiles = [];
    $modules = [];

    foreach ($jsDirs as $entry) {
      if (!is_dir($entry['dir'])) {
        continue;
      }
      $files = MinifyModule::getDirectoryFilesRecursive($entry['dir'], 'js');
      foreach ($files as $filePath) {
        $basename = basename($filePath);
        if (isset($seenFiles[$basename])) {
          continue;
        }
        $seenFiles[$basename] = true;

        $meta = self::inspectJsFile($filePath);
        $moduleName = $meta['module'];
        $isCore = in_array($basename, self::CORE_FILES, true);
        $isPriority = in_array($basename, $jsConfig['priority'], true);
        $isExcluded = in_array($basename, $jsConfig['exclude'], true);

        $deferKeys = $jsConfig['functions']['defer'];
        $asyncKeys = $jsConfig['functions']['async'];

        $mode = 'inactive';
        $args = [];
        if ($isExcluded) {
          $mode = 'excluded';
        } elseif ($isPriority) {
          $mode = 'priority';
        } elseif (array_key_exists($moduleName, $deferKeys)) {
          $mode = 'defer';
          $args = is_array($deferKeys[$moduleName]) ? array_values($deferKeys[$moduleName]) : [];
        } elseif (array_key_exists($moduleName, $asyncKeys)) {
          $mode = 'async';
          $args = is_array($asyncKeys[$moduleName]) ? array_values($asyncKeys[$moduleName]) : [];
        }

        $docs = $meta['docs'];
        $docs['jsConfigSnippet'] = self::buildJsConfigSnippet(
          $basename,
          $moduleName,
          $mode,
          $args,
          $docs['params'] ?? []
        );

        $modules[] = [
          'file' => $basename,
          'module' => $moduleName,
          'scope' => $meta['scope'],
          'source' => $entry['source'],
          'overridesFramework' => ($entry['source'] === 'app' && isset($frameworkBasenames[$basename])),
          'category' => $isCore ? 'core' : ($entry['source'] === 'app' ? 'custom' : 'component'),
          'description' => $meta['shortDescription'],
          'shortDescription' => $meta['shortDescription'],
          'docs' => $docs,
          'requires' => $meta['requires'],
          'sizeBytes' => $meta['sizeBytes'],
          'mode' => $mode,
          'active' => in_array($mode, ['priority', 'defer', 'async'], true),
          'args' => $args,
          'selectors' => $meta['selectors'],
        ];
      }
    }

    usort($modules, static function (array $a, array $b): int {
      $order = ['core' => 0, 'custom' => 1, 'component' => 2];
      $ca = $order[$a['category']] ?? 9;
      $cb = $order[$b['category']] ?? 9;
      if ($ca !== $cb) {
        return $ca <=> $cb;
      }
      return strcasecmp($a['module'], $b['module']);
    });

    // Descubrir librerías disponibles
    $libDirs = [
      $root . '/App/Rsc/Library',
      $root . '/Resources/Library',
      $root . '/vendor/eber/framework/Resources/Library',
    ];
    $seenLibs = [];
    $libraries = [];

    foreach ($libDirs as $libRoot) {
      if (!is_dir($libRoot)) {
        continue;
      }
      foreach (scandir($libRoot) ?: [] as $item) {
        if ($item === '.' || $item === '..' || isset($seenLibs[$item])) {
          continue;
        }
        $fullItem = $libRoot . '/' . $item;
        if (!is_dir($fullItem)) {
          continue;
        }
        $seenLibs[$item] = true;
        $totalSize = 0;
        $filesList = [];
        $it = new \RecursiveIteratorIterator(
          new \RecursiveDirectoryIterator($fullItem, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
          if ($f->isFile()) {
            $totalSize += (int)$f->getSize();
            $filesList[] = $f->getFilename();
          }
        }
        $libraries[] = [
          'name' => $item,
          'active' => in_array($item, $activeLibraries, true),
          'sizeBytes' => $totalSize,
          'filesCount' => count($filesList),
          'files' => array_slice($filesList, 0, 10),
        ];
      }
    }

    usort($libraries, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));

    $totalBytes = 0;
    $activeBytes = 0;
    $activeCount = 0;
    foreach ($modules as $mod) {
      $totalBytes += $mod['sizeBytes'];
      if ($mod['active']) {
        $activeBytes += $mod['sizeBytes'];
        $activeCount++;
      }
    }

    $minJsPath = $root . '/App/Public/Min/Js/js.min.js';

    return [
      'jsConfig' => $jsConfig,
      'modules' => $modules,
      'libraries' => $libraries,
      'stats' => [
        'totalModules' => count($modules),
        'activeModules' => $activeCount,
        'totalSourceBytes' => $totalBytes,
        'activeSourceBytes' => $activeBytes,
        'minifiedBytes' => is_file($minJsPath) ? (int)filesize($minJsPath) : 0,
      ],
    ];
  }

  /**
   * Determina si los argumentos de floatingScroll lo restringen exclusivamente al modo local.
   */
  private static function isFloatingScrollLocalOnlyArgs(array $args): bool
  {
    if (empty($args)) {
      return false;
    }
    $first = $args[0] ?? null;
    if (is_string($first) && strtolower(trim($first)) === 'local') {
      return true;
    }
    if (is_array($first) && isset($first['mode']) && strtolower(trim((string)$first['mode'])) === 'local') {
      return true;
    }
    return false;
  }

  /**
   * Escanea vistas, segmentos y código del proyecto para auto-detectar qué módulos JS y librerías se usan realmente.
   */
  public static function detectUsage(?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);
    $catalog = self::getCatalog($root);

    $scanDirs = [
      $root . '/App/Views',
      $root . '/App/Segment',
      $root . '/App/Components',
      $root . '/App/Controllers',
      $root . '/App/Public/Js',
    ];

    $projectFiles = [];
    foreach ($scanDirs as $dir) {
      if (!is_dir($dir)) {
        continue;
      }
      foreach (['php', 'html', 'js'] as $ext) {
        foreach (MinifyModule::getDirectoryFilesRecursive($dir, $ext) as $f) {
          $norm = str_replace('\\', '/', $f);
          $rel = ltrim(substr($norm, strlen($root)), '/');
          $projectFiles[$rel] = (string)@file_get_contents($f);
        }
      }
    }

    $localResults = [];
    $requiredByMap = [];

    // Fase 1: detección directa en archivos del proyecto
    foreach ($catalog['modules'] as $mod) {
      $modName = $mod['module'];
      $modFile = $mod['file'];
      $scope = $mod['scope'] ?? ($mod['category'] === 'core' ? 'core' : 'local');
      $isCore = ($mod['category'] === 'core' || $scope === 'core');

      $patterns = self::MODULE_SPECS[$modName]['patterns'] ?? [];
      if (empty($patterns)) {
        foreach ($mod['selectors'] ?? [] as $sel) {
          $patterns[] = '/(?<![a-zA-Z0-9_-])' . preg_quote($sel, '/') . '(?![a-zA-Z0-9_-])/';
        }
        $patterns[] = '/\b' . preg_quote($modName, '/') . '\s*\(/';
      }

      $matchedFiles = [];
      foreach ($projectFiles as $relPath => $content) {
        // Excluir el propio archivo JS del módulo para evitar auto-coincidencias
        if ($relPath === 'App/Public/Js/' . $modFile) {
          continue;
        }
        foreach ($patterns as $regex) {
          if (@preg_match($regex, $content) === 1) {
            $matchedFiles[] = $relPath;
            break;
          }
        }
      }

      $localMatches = count($matchedFiles);
      $activeGlobal = false;
      if ($scope === 'global') {
        $activeGlobal = !empty($mod['active']);
      } elseif ($scope === 'hybrid') {
        $activeGlobal = !empty($mod['active'])
          && !($modName === 'floatingScroll' && self::isFloatingScrollLocalOnlyArgs($mod['args'] ?? []));
      } elseif ($isCore) {
        $activeGlobal = true;
      }

      $localResults[$modName] = [
        'mod' => $mod,
        'scope' => $isCore ? 'core' : $scope,
        'isCore' => $isCore,
        'activeGlobal' => $activeGlobal,
        'localMatches' => $localMatches,
        'files' => array_slice($matchedFiles, 0, 5),
      ];

      // Propagar dependencias transitivas si el módulo está en uso local o activo globalmente
      if (!$isCore && ($localMatches > 0 || $activeGlobal)) {
        $deps = self::MODULE_SPECS[$modName]['requires'] ?? ($mod['requires'] ?? []);
        foreach ($deps as $depName) {
          if (!isset($requiredByMap[$depName])) {
            $requiredByMap[$depName] = [];
          }
          if (!in_array($modName, $requiredByMap[$depName], true)) {
            $requiredByMap[$depName][] = $modName;
          }
        }
      }
    }

    // Fase 2: consolidar clasificación final (usageKind, dependencias y recomendaciones)
    $componentsUsage = [];
    $estimatedSavingsBytes = 0;
    $recommendedActive = [];

    foreach ($catalog['modules'] as $mod) {
      $modName = $mod['module'];
      $res = $localResults[$modName];
      $scope = $res['scope'];
      $isCore = $res['isCore'];
      $activeGlobal = $res['activeGlobal'];
      $localMatches = $res['localMatches'];
      $files = $res['files'];
      $requiredBy = $requiredByMap[$modName] ?? [];

      if ($isCore) {
        $componentsUsage[$modName] = [
          'scope' => 'core',
          'used' => true,
          'usageKind' => 'core',
          'activeGlobal' => true,
          'localMatches' => $localMatches,
          'requiredBy' => [],
          'reason' => 'Núcleo base requerido',
          'matches' => max(1, $localMatches),
          'files' => $files,
        ];
        $recommendedActive[] = $modName;
        continue;
      }

      $usageKind = 'unused';
      $isUsed = false;
      $reasonParts = [];

      if ($activeGlobal && $localMatches > 0) {
        $usageKind = 'global_and_local';
        $isUsed = true;
        $reasonParts[] = 'Activo global (jsConfig.json)';
        $reasonParts[] = "Detectado en {$localMatches} archivo(s)";
      } elseif ($activeGlobal) {
        $usageKind = 'global_active';
        $isUsed = true;
        $reasonParts[] = 'Activo en modo global (jsConfig.json)';
      } elseif ($localMatches > 0) {
        $usageKind = 'local_detected';
        $isUsed = true;
        $reasonParts[] = "Detectado en {$localMatches} archivo(s)";
      } elseif (!empty($requiredBy)) {
        $usageKind = 'dependency';
        $isUsed = true;
      }

      if (!empty($requiredBy)) {
        $reasonParts[] = 'Requerido por ' . count($requiredBy) . ' módulo(s): ' . implode(', ', array_slice($requiredBy, 0, 3));
      }

      if (!$isUsed) {
        $reason = $scope === 'global'
          ? 'Disponible en modo global (inactivo)'
          : 'Sin referencias detectadas en App/';
        if (!empty($mod['active'])) {
          $estimatedSavingsBytes += $mod['sizeBytes'];
        }
      } else {
        $reason = implode(' · ', $reasonParts);
        $recommendedActive[] = $modName;
      }

      $componentsUsage[$modName] = [
        'scope' => $scope,
        'used' => $isUsed,
        'usageKind' => $usageKind,
        'activeGlobal' => $activeGlobal,
        'localMatches' => $localMatches,
        'requiredBy' => $requiredBy,
        'reason' => $reason,
        'matches' => $localMatches > 0 ? $localMatches : count($requiredBy),
        'files' => $files,
      ];
    }

    $librariesUsage = [];
    foreach ($catalog['libraries'] as $lib) {
      $libName = $lib['name'];
      $patterns = self::LIBRARY_HINTS[$libName] ?? ['/\b' . preg_quote($libName, '/') . '\b/i'];
      $matchedFiles = [];

      foreach ($projectFiles as $relPath => $content) {
        foreach ($patterns as $regex) {
          if (@preg_match($regex, $content) === 1) {
            $matchedFiles[] = $relPath;
            break;
          }
        }
      }

      $matchCount = count($matchedFiles);
      $librariesUsage[$libName] = [
        'used' => $matchCount > 0,
        'matches' => $matchCount,
        'files' => array_slice($matchedFiles, 0, 5),
      ];
    }

    return [
      'scannedFiles' => count($projectFiles),
      'components' => $componentsUsage,
      'libraries' => $librariesUsage,
      'recommendedActive' => $recommendedActive,
      'estimatedSavingsBytes' => $estimatedSavingsBytes,
    ];
  }

  /**
   * Valida y guarda jsConfig.json y App/Config/loadLibraryJsConfiguration.php, y recompila js.min.js si existe /App.
   */
  public static function saveConfig(array $payload, ?string $basePath = null): array
  {
    $root = self::resolveBasePath($basePath);

    $sanitizeFile = static function (string $name): string {
      $clean = trim(basename(str_replace('\\', '/', $name)));
      return preg_match('/^[a-zA-Z0-9_.\-]+\.js$/', $clean) ? $clean : '';
    };

    $sanitizeModule = static function (string $name): string {
      $clean = trim($name);
      return preg_match('/^[a-zA-Z0-9_]+$/', $clean) ? $clean : '';
    };

    $priority = [];
    foreach ((array)($payload['priority'] ?? self::CORE_FILES) as $item) {
      $clean = $sanitizeFile((string)$item);
      if ($clean !== '' && !in_array($clean, $priority, true)) {
        $priority[] = $clean;
      }
    }
    if (!in_array('querie.js', $priority, true)) {
      array_unshift($priority, 'querie.js');
    }

    $exclude = [];
    foreach ((array)($payload['exclude'] ?? []) as $item) {
      $clean = $sanitizeFile((string)$item);
      if ($clean !== '' && !in_array($clean, $exclude, true)) {
        $exclude[] = $clean;
      }
    }

    $argDrop = new \stdClass();
    $sanitizeArg = static function (mixed $val, int $depth = 0) use (&$sanitizeArg, $argDrop): mixed {
      if ($depth > 4) {
        return $argDrop;
      }
      if ($val === null || is_bool($val) || is_int($val) || is_float($val)) {
        return $val;
      }
      if (is_string($val)) {
        return str_replace(["\r", "\n", "\0"], '', $val);
      }
      if (is_array($val)) {
        if (array_is_list($val)) {
          $out = [];
          foreach ($val as $item) {
            $cleanItem = $sanitizeArg($item, $depth + 1);
            if ($cleanItem !== $argDrop) {
              $out[] = $cleanItem;
            }
          }
          return $out;
        }
        $out = [];
        foreach ($val as $k => $v) {
          $cleanKey = trim(str_replace(["\r", "\n", "\0"], '', (string)$k));
          if ($cleanKey === '' || strlen($cleanKey) > 64) {
            continue;
          }
          $cleanVal = $sanitizeArg($v, $depth + 1);
          if ($cleanVal !== $argDrop) {
            $out[$cleanKey] = $cleanVal;
          }
        }
        return $out;
      }
      return $argDrop;
    };

    $sanitizeArgsList = static function (mixed $args) use ($sanitizeArg, $argDrop): array {
      if (!is_array($args)) {
        return [];
      }
      $cleanArgs = [];
      foreach ($args as $arg) {
        $clean = $sanitizeArg($arg, 0);
        if ($clean !== $argDrop) {
          $cleanArgs[] = $clean;
        }
      }
      return $cleanArgs;
    };

    $defer = [];
    foreach ((array)($payload['defer'] ?? []) as $modName => $args) {
      $cleanMod = $sanitizeModule((string)$modName);
      if ($cleanMod === '') {
        continue;
      }
      $defer[$cleanMod] = $sanitizeArgsList($args);
    }

    $async = [];
    foreach ((array)($payload['async'] ?? []) as $modName => $args) {
      $cleanMod = $sanitizeModule((string)$modName);
      if ($cleanMod === '' || array_key_exists($cleanMod, $defer)) {
        continue;
      }
      $async[$cleanMod] = $sanitizeArgsList($args);
    }

    $jsConfigData = [
      'priority' => $priority,
      'exclude' => $exclude,
      'functions' => [
        'defer' => (object)$defer,
        'async' => (object)$async,
      ],
    ];

    $jsConfigPath = $root . '/jsConfig.json';
    $jsonOut = json_encode($jsConfigData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    if (@file_put_contents($jsConfigPath, $jsonOut, LOCK_EX) === false) {
      return ['success' => false, 'message' => 'No se pudo escribir jsConfig.json'];
    }

    // Guardar App/Config/loadLibraryJsConfiguration.php
    $librariesInput = $payload['libraries'] ?? null;
    if (is_array($librariesInput)) {
      $cleanLibs = [];
      foreach ($librariesInput as $lib) {
        $libClean = trim((string)$lib);
        if (preg_match('/^[a-zA-Z0-9_\-]+$/', $libClean) && !in_array($libClean, $cleanLibs, true)) {
          $cleanLibs[] = $libClean;
        }
      }

      $configDir = $root . '/App/Config';
      if (!is_dir($configDir)) {
        @mkdir($configDir, 0755, true);
      }

      $libLines = array_map(
        static fn(string $lib): string => "    '" . addslashes($lib) . "',",
        $cleanLibs
      );
      $phpLibs = "<?php\n\n/**\n * Configuración de librerías JS y CSS para carga automática en el <head>.\n * Generado desde Frame Studio.\n */\n\nreturn [\n"
        . implode("\n", $libLines)
        . ($libLines ? "\n" : '')
        . "];\n";

      @file_put_contents($configDir . '/loadLibraryJsConfiguration.php', $phpLibs, LOCK_EX);
    }

    // Recompilar js.min.js si existe carpeta App/Public
    $minifiedBytes = 0;
    if (is_dir($root . '/App/Public') && class_exists(MinifyModule::class)) {
      $jsPaths = [];
      if (is_dir($root . '/App/Public/Js')) {
        $jsPaths[] = $root . '/App/Public/Js/';
      }
      if (is_dir($root . '/vendor/eber/framework/Resources/Js')) {
        $jsPaths[] = $root . '/vendor/eber/framework/Resources/Js';
      } elseif (is_dir($root . '/Resources/Js')) {
        $jsPaths[] = $root . '/Resources/Js';
      }

      if (!empty($jsPaths)) {
        $outJs = $root . '/App/Public/Min/Js/js.min.js';
        if (!is_dir(dirname($outJs))) {
          @mkdir(dirname($outJs), 0755, true);
        }
        ob_start();
        MinifyModule::minifyJs($jsPaths, $outJs);
        ob_end_clean();
        if (is_file($outJs)) {
          $minifiedBytes = (int)filesize($outJs);
        }
      }
    }

    return [
      'success' => true,
      'message' => 'Configuración de módulos JS y librerías guardada correctamente.',
      'minifiedBytes' => $minifiedBytes,
      'activeCount' => count($defer) + count($async) + count($priority),
    ];
  }
}
