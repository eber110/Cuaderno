<?php

namespace Base\Module;

// Importar las clases de PHPMailer al namespace global.
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/**
 * MailServiceModule
 *
 * Módulo para envío de correos electrónicos con soporte multi-driver:
 * - `smtp` (por defecto): Envío mediante PHPMailer y credenciales SMTP.
 * - `log`: Registro estructurado en `Logs/mail/` mediante `LogModule`.
 * - `array`: Almacenamiento en memoria para pruebas automatizadas (`getSentMessages()`).
 */
class MailServiceModule
{
  private const VALID_DRIVERS = ['smtp', 'log', 'array'];

  private PHPMailer $mailer;
  private string $fromEmail = '';
  private string $userEmail = '';
  private string $lastError = '';
  private string $driver = 'smtp';
  private bool $isConfigured = false;

  /**
   * Dirección o lista Reply-To por defecto configurada en la instancia.
   *
   * @var string|array<int|string, mixed>|null
   */
  private string|array|null $defaultReplyTo = null;

  /**
   * Buzón en memoria para el driver `array` (tests y entornos locales).
   *
   * @var array<int, array<string, mixed>>
   */
  private static array $sentMessages = [];

  /**
   * Lee una variable de entorno de forma segura.
   *
   * @param string $key Nombre de la variable.
   * @param string $default Valor por defecto si no existe o está vacía.
   * @return string
   */
  private function readEnv(string $key, string $default = ''): string
  {
    $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($val === false || $val === null) {
      return $default;
    }
    $trimmed = trim((string)$val);
    return $trimmed !== '' ? $trimmed : $default;
  }

  /**
   * Constructor. Configura PHPMailer con las credenciales SMTP y el driver activo (`MAIL_DRIVER`).
   *
   * @param string|null $fromEmail El correo electrónico del remitente.
   * @param string|null $userEmail El nombre visible del remitente.
   */
  public function __construct(?string $fromEmail = null, ?string $userEmail = null)
  {
    $this->driver = $this->normalizeDriver($this->readEnv('MAIL_DRIVER', 'smtp'));

    $smtpHost       = $this->readEnv('SMTP_HOST');
    $smtpUser       = $this->readEnv('SMTP_USER');
    $smtpPass       = $this->readEnv('SMTP_PASS');
    $smtpPortRaw    = $this->readEnv('SMTP_PORT', '587');
    $smtpPort       = is_numeric($smtpPortRaw) ? (int)$smtpPortRaw : 587;
    $smtpEncryption = strtolower($this->readEnv('SMTP_ENCRYPTION'));
    $smtpTimeoutRaw = $this->readEnv('SMTP_TIMEOUT', '15');
    $smtpTimeout    = is_numeric($smtpTimeoutRaw) ? max(5, (int)$smtpTimeoutRaw) : 15;

    $defaultFrom = $this->readEnv('SMTP_FROM', $this->readEnv('MAIL_FROM_ADDRESS', $smtpUser));
    $defaultName = $this->readEnv(
      'SMTP_FROM_NAME',
      $this->readEnv(
        'MAIL_FROM_NAME',
        (defined('NAME_SITE') && NAME_SITE !== '')
          ? (string)NAME_SITE
          : $this->readEnv('APP_NAME', 'Notificaciones')
      )
    );

    $this->fromEmail = $this->sanitizeHeaderString((string)($fromEmail ?? $defaultFrom));
    $this->userEmail = $this->sanitizeHeaderString((string)($userEmail ?? $defaultName));

    $this->mailer = new PHPMailer(true);
    $this->mailer->CharSet = PHPMailer::CHARSET_UTF8;
    $this->mailer->isSMTP();
    $this->mailer->Host     = $smtpHost;
    $this->mailer->SMTPAuth = true;
    $this->mailer->Username = $smtpUser;
    $this->mailer->Password = $smtpPass;
    $this->mailer->Port     = $smtpPort;
    $this->mailer->Timeout  = $smtpTimeout;

    if ($smtpEncryption === 'ssl' || $smtpEncryption === 'smtps') {
      $this->mailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    } elseif ($smtpEncryption === 'tls' || $smtpEncryption === 'starttls') {
      $this->mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    } elseif ($smtpEncryption === 'none' || $smtpEncryption === 'false') {
      $this->mailer->SMTPSecure = '';
      $this->mailer->SMTPAutoTLS = false;
    } else {
      $this->mailer->SMTPSecure = ($smtpPort === 465)
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;
    }

    $this->isConfigured = ($smtpHost !== '' && $smtpUser !== '' && $smtpPass !== '' && $this->fromEmail !== '');
  }

  /**
   * Establece el driver de correo en tiempo de ejecución (`smtp`, `log` o `array`).
   *
   * @param string $driver Nombre del driver.
   * @return self
   */
  public function setDriver(string $driver): self
  {
    $normalized = strtolower(trim($driver));
    if (!in_array($normalized, self::VALID_DRIVERS, true)) {
      throw new \InvalidArgumentException("Driver de correo no soportado: '{$driver}'. Use smtp, log o array.");
    }
    $this->driver = $normalized;
    return $this;
  }

  /**
   * Obtiene el driver de correo configurado actualmente.
   *
   * @return string
   */
  public function getDriver(): string
  {
    return $this->driver;
  }

  /**
   * Define una dirección o listado Reply-To por defecto para los correos enviados.
   *
   * @param string|array<int|string, mixed>|null $replyTo Correo o mapa correo/nombre.
   * @return self
   */
  public function setReplyTo(string|array|null $replyTo): self
  {
    $this->defaultReplyTo = $replyTo;
    return $this;
  }

  /**
   * Retorna los correos capturados en memoria cuando se usa el driver `array`.
   *
   * @return array<int, array<string, mixed>>
   */
  public static function getSentMessages(): array
  {
    return self::$sentMessages;
  }

  /**
   * Limpia los correos capturados en memoria del driver `array`.
   *
   * @return void
   */
  public static function clearSentMessages(): void
  {
    self::$sentMessages = [];
  }

  /**
   * Devuelve el último mensaje de error registrado al intentar conectar o enviar.
   *
   * @return string
   */
  public function getLastError(): string
  {
    return $this->lastError;
  }

  /**
   * Verifica la conexión y autenticación con el servidor SMTP sin enviar correos.
   * En drivers `log` y `array` retorna true sin abrir socket SMTP.
   *
   * @return bool True si la conexión SMTP fue exitosa o no aplica, false en caso contrario.
   */
  public function testConnection(): bool
  {
    $this->lastError = '';

    if ($this->driver !== 'smtp') {
      return true;
    }

    if (!$this->isConfigured) {
      $this->lastError = 'Configuración SMTP incompleta (SMTP_HOST, SMTP_USER o SMTP_PASS ausentes).';
      error_log('[MailServiceModule] ' . $this->lastError);
      return false;
    }

    try {
      if ($this->mailer->smtpConnect()) {
        $this->mailer->smtpClose();
        return true;
      }
      $this->lastError = $this->mailer->ErrorInfo !== '' ? $this->mailer->ErrorInfo : 'No se pudo establecer conexión SMTP.';
      error_log('[MailServiceModule] ' . $this->lastError);
      return false;
    } catch (PHPMailerException|\Throwable $e) {
      $this->lastError = $this->mailer->ErrorInfo !== '' ? $this->mailer->ErrorInfo : $e->getMessage();
      error_log('[MailServiceModule] Error de conexión SMTP: ' . $this->lastError);
      return false;
    }
  }

  /**
   * Renderiza una vista PHP como cuerpo del correo y la envía al destinatario indicado.
   *
   * @param string $to Correo del destinatario principal.
   * @param string $subject Asunto del correo.
   * @param string $viewPath Vista en formato puntos (`emails.welcome`) o ruta directa a archivo `.php`.
   * @param array<string, mixed> $data Variables inyectadas de forma aislada en la vista.
   * @param array<string, mixed> $options Opciones adicionales (`isHTML`, `attachments`, `cc`, `bcc`, `altBody`, `replyTo`, `driver`).
   * @return bool True si el correo fue procesado correctamente.
   */
  public function sendView(
    string $to,
    string $subject,
    string $viewPath,
    array $data = [],
    array $options = []
  ): bool {
    $this->lastError = '';
    $resolvedFile = $this->resolveMailViewPath($viewPath);

    if ($resolvedFile === null) {
      $this->lastError = "No se encontró la plantilla de correo: '{$viewPath}'.";
      error_log('[MailServiceModule] ' . $this->lastError);
      return false;
    }

    $initialLevel = ob_get_level();
    ob_start();
    try {
      $render = static function (string $templateFile, array $viewData): string {
        if (!empty($viewData)) {
          extract($viewData, EXTR_SKIP);
        }
        include func_get_arg(0);
        return '';
      };
      $render($resolvedFile, $data);
      $body = (string)ob_get_clean();
    } catch (\Throwable $e) {
      while (ob_get_level() > $initialLevel) {
        ob_end_clean();
      }
      $this->lastError = 'Error al renderizar la plantilla de correo: ' . $e->getMessage();
      error_log('[MailServiceModule] ' . $this->lastError);
      return false;
    }

    return $this->sendEmail(
      $to,
      $subject,
      $body,
      (bool)($options['isHTML'] ?? true),
      is_array($options['attachments'] ?? null) ? $options['attachments'] : [],
      is_array($options['cc'] ?? null) ? $options['cc'] : [],
      is_array($options['bcc'] ?? null) ? $options['bcc'] : [],
      isset($options['altBody']) ? (string)$options['altBody'] : null,
      $options['replyTo'] ?? null,
      isset($options['driver']) ? (string)$options['driver'] : null
    );
  }

  /**
   * Envía un correo electrónico utilizando el driver configurado (`smtp`, `log` o `array`).
   *
   * @param string|array<int, string> $to Dirección o array de direcciones del destinatario.
   * @param string $subject El asunto del correo.
   * @param string $body El cuerpo del correo (puede ser HTML).
   * @param bool $isHTML Define si el cuerpo del correo es HTML.
   * @param array<int, string> $attachments Array con las rutas a los archivos adjuntos.
   * @param array<int, string> $cc Array con direcciones para copia (CC).
   * @param array<int, string> $bcc Array con direcciones para copia oculta (BCC).
   * @param string|null $altBody Texto plano alternativo explícito (opcional).
   * @param string|array<int|string, mixed>|null $replyTo Dirección(es) Reply-To opcional(es).
   * @param string|null $driverOverride Driver puntual para este envío (opcional).
   * @return bool Devuelve true si el correo se envió/registró, false en caso de error.
   */
  public function sendEmail(
    $to,
    string $subject,
    string $body,
    bool $isHTML = true,
    array $attachments = [],
    array $cc = [],
    array $bcc = [],
    ?string $altBody = null,
    string|array|null $replyTo = null,
    ?string $driverOverride = null
  ): bool {
    $this->lastError = '';

    $activeDriver = $driverOverride !== null
      ? $this->normalizeDriver($driverOverride)
      : $this->driver;

    $cleanSubject = $this->sanitizeHeaderString($subject);
    $normalizedTo = $this->normalizeAddressList($to);
    $normalizedCc = $this->normalizeAddressList($cc);
    $normalizedBcc = $this->normalizeAddressList($bcc);
    $normalizedReplyTo = $this->normalizeReplyToList($replyTo ?? $this->defaultReplyTo);

    if (empty($normalizedTo)) {
      $this->lastError = 'No se especificaron destinatarios válidos.';
      error_log('[MailServiceModule] ' . $this->lastError);
      return false;
    }

    $plainAltBody = $isHTML
      ? (($altBody !== null && trim($altBody) !== '') ? $altBody : $this->buildPlainTextFallback($body))
      : '';

    $effectiveFrom = $this->fromEmail !== '' ? $this->fromEmail : 'noreply@localhost';
    $effectiveFromName = $this->userEmail !== '' ? $this->userEmail : 'Notificaciones';

    if ($activeDriver === 'array') {
      self::$sentMessages[] = [
        'driver'      => 'array',
        'from'        => $effectiveFrom,
        'fromName'    => $effectiveFromName,
        'to'          => $normalizedTo,
        'cc'          => $normalizedCc,
        'bcc'         => $normalizedBcc,
        'replyTo'     => $normalizedReplyTo,
        'subject'     => $cleanSubject,
        'body'        => $body,
        'altBody'     => $plainAltBody,
        'isHTML'      => $isHTML,
        'attachments' => array_values($attachments),
        'sentAt'      => date('c'),
      ];
      return true;
    }

    if ($activeDriver === 'log') {
      $logged = LogModule::simpleLog([
        'dir' => '/Logs/mail',
        'name' => 'mail',
        'duration' => 'daily',
        'content' => [
          'timestamp'   => date('c'),
          'driver'      => 'log',
          'from'        => $effectiveFrom,
          'fromName'    => $effectiveFromName,
          'to'          => $normalizedTo,
          'cc'          => $normalizedCc,
          'bcc'         => $normalizedBcc,
          'replyTo'     => $normalizedReplyTo,
          'subject'     => $cleanSubject,
          'isHTML'      => $isHTML,
          'body'        => $body,
          'altBody'     => $plainAltBody,
          'attachments' => array_values($attachments),
        ],
      ]);

      if (!$logged) {
        $this->lastError = 'No se pudo registrar el correo en LogModule.';
        error_log('[MailServiceModule] ' . $this->lastError);
        return false;
      }

      return true;
    }

    if (!$this->isConfigured) {
      $this->lastError = 'Configuración SMTP incompleta (SMTP_HOST, SMTP_USER o SMTP_PASS ausentes).';
      error_log('[MailServiceModule] ' . $this->lastError);
      return false;
    }

    try {
      // Limpiar destinatarios, adjuntos y cabeceras previas para reutilización segura de la instancia
      $this->mailer->clearAllRecipients();
      $this->mailer->clearAttachments();
      $this->mailer->clearReplyTos();
      $this->mailer->clearCustomHeaders();

      // Remitente
      $this->mailer->setFrom($this->fromEmail, $this->userEmail);

      // Destinatarios
      foreach ($normalizedTo as $address) {
        $this->mailer->addAddress($address);
      }

      // Copias (CC y BCC)
      foreach ($normalizedCc as $address) {
        $this->mailer->addCC($address);
      }

      foreach ($normalizedBcc as $address) {
        $this->mailer->addBCC($address);
      }

      // Reply-To explícito
      foreach ($normalizedReplyTo as $rt) {
        $this->mailer->addReplyTo($rt['email'], $rt['name']);
      }

      // Archivos adjuntos
      foreach ($attachments as $path) {
        if (is_string($path) && file_exists($path)) {
          $this->mailer->addAttachment($path);
        }
      }

      // Contenido del correo
      $this->mailer->isHTML($isHTML);
      $this->mailer->Subject = $cleanSubject;
      $this->mailer->Body    = $body;
      $this->mailer->AltBody = $plainAltBody;

      $this->mailer->send();
      return true;
    } catch (PHPMailerException|\Throwable $e) {
      $this->lastError = $this->mailer->ErrorInfo !== '' ? $this->mailer->ErrorInfo : $e->getMessage();
      error_log('[MailServiceModule] Error al enviar correo: ' . $this->lastError);
      return false;
    } finally {
      $this->mailer->clearAllRecipients();
      $this->mailer->clearAttachments();
      $this->mailer->clearReplyTos();
      $this->mailer->clearCustomHeaders();
    }
  }

  /**
   * Genera texto plano limpio a partir de un cuerpo HTML eliminando bloques <style> y <script>.
   *
   * @param string $html Cuerpo HTML del correo.
   * @return string Texto plano limpio para AltBody.
   */
  private function buildPlainTextFallback(string $html): string
  {
    $clean = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
    $clean = preg_replace('/<\s*br\s*\/?>/i', "\n", $clean) ?? $clean;
    $clean = preg_replace('/<\/\s*(p|div|li|tr|h[1-6])\s*>/i', "\n", $clean) ?? $clean;
    $plain = strip_tags($clean);
    $plain = html_entity_decode($plain, ENT_QUOTES, 'UTF-8');
    $plain = preg_replace("/[ \t]+/", ' ', $plain) ?? $plain;
    $plain = preg_replace("/\n{3,}/", "\n\n", $plain) ?? $plain;
    return trim($plain);
  }

  /**
   * Normaliza el nombre del driver de correo con fallback seguro a `smtp`.
   */
  private function normalizeDriver(string $rawDriver): string
  {
    $clean = strtolower(trim($rawDriver));
    return in_array($clean, self::VALID_DRIVERS, true) ? $clean : 'smtp';
  }

  /**
   * Sanitiza cadenas usadas en cabeceras de correo para evitar Header Injection (CRLF).
   */
  private function sanitizeHeaderString(string $value): string
  {
    return trim(str_replace(["\r", "\n", "\0"], '', $value));
  }

  /**
   * Normaliza una dirección o arreglo de direcciones de correo.
   *
   * @param string|array<int, string> $addresses Direcciones crudas.
   * @return array<int, string>
   */
  private function normalizeAddressList(string|array $addresses): array
  {
    $rawList = is_array($addresses) ? $addresses : [$addresses];
    $clean = [];
    foreach ($rawList as $address) {
      $email = $this->sanitizeHeaderString((string)$address);
      if ($email !== '') {
        $clean[] = $email;
      }
    }
    return $clean;
  }

  /**
   * Normaliza direcciones Reply-To en formato `[['email' => ..., 'name' => ...]]`.
   *
   * @param string|array<int|string, mixed>|null $replyTo Entrada Reply-To.
   * @return array<int, array{email: string, name: string}>
   */
  private function normalizeReplyToList(string|array|null $replyTo): array
  {
    if ($replyTo === null) {
      return [];
    }

    if (is_string($replyTo)) {
      $email = $this->sanitizeHeaderString($replyTo);
      return $email !== '' ? [['email' => $email, 'name' => '']] : [];
    }

    if (isset($replyTo['email'])) {
      $email = $this->sanitizeHeaderString((string)$replyTo['email']);
      $name = $this->sanitizeHeaderString((string)($replyTo['name'] ?? ''));
      return $email !== '' ? [['email' => $email, 'name' => $name]] : [];
    }

    $result = [];
    foreach ($replyTo as $key => $val) {
      if (is_array($val) && isset($val['email'])) {
        $email = $this->sanitizeHeaderString((string)$val['email']);
        $name = $this->sanitizeHeaderString((string)($val['name'] ?? ''));
      } elseif (is_string($key) && str_contains($key, '@')) {
        $email = $this->sanitizeHeaderString($key);
        $name = $this->sanitizeHeaderString((string)$val);
      } else {
        $email = $this->sanitizeHeaderString((string)$val);
        $name = '';
      }

      if ($email !== '') {
        $result[] = ['email' => $email, 'name' => $name];
      }
    }

    return $result;
  }

  /**
   * Resuelve de forma segura la ruta de una plantilla de correo dentro de `ROUTE_VIEW` o archivo `.php`.
   */
  private function resolveMailViewPath(string $viewPath): ?string
  {
    $clean = trim($viewPath);
    if ($clean === '' || str_contains($clean, "\0") || str_contains($clean, '..') || str_contains($clean, '://')) {
      return null;
    }

    $normalized = str_replace('\\', '/', $clean);
    if (str_ends_with(strtolower($normalized), '.php') && is_file($normalized)) {
      $real = realpath($normalized);
      return ($real !== false && is_file($real)) ? str_replace('\\', '/', $real) : null;
    }

    $baseDir = defined('ROUTE_VIEW')
      ? (string)ROUTE_VIEW
      : ((defined('ROOT_PATH') ? rtrim((string)ROOT_PATH, '/\\') : getcwd()) . '/App/Views/');
    $realBase = realpath(rtrim(str_replace('\\', '/', $baseDir), '/'));
    if ($realBase === false || !is_dir($realBase)) {
      return null;
    }

    $normBase = rtrim(str_replace('\\', '/', $realBase), '/') . '/';
    $rel = ltrim(str_replace('.', '/', $normalized), '/');
    if ($rel === '') {
      return null;
    }

    $candidate = $normBase . $rel . '.php';
    $realCandidate = realpath($candidate);
    if ($realCandidate === false || !is_file($realCandidate)) {
      return null;
    }

    $normCandidate = str_replace('\\', '/', $realCandidate);
    return str_starts_with($normCandidate, $normBase) ? $normCandidate : null;
  }
}
