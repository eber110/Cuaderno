<?php

namespace Base\Module\Security;

/**
 * Manejador de sesiones en disco endurecido contra escrituras parciales,
 * truncamiento y corrupción de archivos de sesión (mitigación CVE-2026-126714 / phpAfterShell).
 *
 * Características:
 * - Escritura atómica (archivo temporal + fflush + rename) evitando lecturas parciales.
 * - Sobre firmado con HMAC-SHA256 ligado al ID de sesión y longitud exacta.
 * - Límite configurable de tamaño máximo de sesión (MAX_SESSION_BYTES).
 * - Rechazo y limpieza automática de archivos truncados, manipulados o corruptos
 *   antes de que alcancen el deserializador nativo de PHP.
 */
class SafeSessionHandler implements \SessionHandlerInterface, \SessionUpdateTimestampHandlerInterface
{
  private const MAGIC_PREFIX = 'FSV1';
  private const DEFAULT_MAX_BYTES = 1048576; // 1 MB

  private string $savePath;
  private string $hmacKey;
  private int $maxBytes;

  /**
   * Constructor del manejador seguro de sesiones.
   *
   * @param string|null $savePath Directorio de almacenamiento de sesiones (null = auto).
   * @param string|null $hmacKey Clave secreta opcional para firmar sobres (null = usa SEED/fallback).
   * @param int $maxBytes Tamaño máximo permitido por archivo de sesión en bytes.
   */
  public function __construct(?string $savePath = null, ?string $hmacKey = null, int $maxBytes = self::DEFAULT_MAX_BYTES)
  {
    $this->maxBytes = max(1024, $maxBytes);
    $this->savePath = $this->resolveSavePath($savePath);
    $this->hmacKey = $this->deriveHmacKey($hmacKey);
  }

  /**
   * Resuelve la ruta de guardado sin contaminar el repositorio del framework.
   *
   * @param string|null $savePath Ruta preferida.
   * @return string Ruta normalizada sin barra final.
   */
  private function resolveSavePath(?string $savePath): string
  {
    if ($savePath !== null && trim($savePath) !== '') {
      return rtrim(str_replace('\\', '/', trim($savePath)), '/');
    }

    $iniPath = (string)ini_get('session.save_path');
    if ($iniPath !== '') {
      // Soportar formato "N;/ruta" de PHP
      if (str_contains($iniPath, ';')) {
        $parts = explode(';', $iniPath);
        $iniPath = (string)end($parts);
      }
      $candidate = rtrim(str_replace('\\', '/', trim($iniPath)), '/');
      if ($candidate !== '' && ((is_dir($candidate) && is_writable($candidate)) || (!is_dir($candidate) && @mkdir($candidate, 0700, true)))) {
        return $candidate;
      }
    }

    $root = defined('ROOT_PATH') ? ROOT_PATH : __DIR__;
    $hash = substr(hash('sha256', (string)$root), 0, 12);
    return rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/') . '/frame_sessions_' . $hash;
  }

  /**
   * Deriva la clave binaria HMAC-SHA256 para autenticar sobres de sesión.
   * En producción exige SEED o FRAME_MASTER_KEY sin usar fallback predecible.
   *
   * @param string|null $hmacKey Clave explícita opcional.
   * @return string Clave binaria de 32 bytes.
   * @throws \RuntimeException Si falta SEED/FRAME_MASTER_KEY en producción.
   */
  private function deriveHmacKey(?string $hmacKey): string
  {
    if ($hmacKey !== null && trim($hmacKey) !== '') {
      return hash_hmac('sha256', 'frame:safe_session_v1', trim($hmacKey), true);
    }

    foreach (['SEED', 'FRAME_MASTER_KEY'] as $envName) {
      $val = $_ENV[$envName] ?? $_SERVER[$envName] ?? null;
      if (!is_string($val) || trim($val) === '') {
        $envVal = getenv($envName);
        if ($envVal !== false && trim($envVal) !== '') {
          $val = $envVal;
        } elseif (defined($envName)) {
          $constVal = constant($envName);
          $val = is_string($constVal) ? $constVal : '';
        }
      }

      if (is_string($val) && trim($val) !== '') {
        return hash_hmac('sha256', 'frame:safe_session_v1', trim($val), true);
      }
    }

    $isProd = class_exists(\Base\Module\SecurityModule::class)
      ? \Base\Module\SecurityModule::isProduction()
      : !in_array(
        strtolower(trim((string)($_ENV['APP_ENV'] ?? $_SERVER['APP_ENV'] ?? (getenv('APP_ENV') ?: 'production')))),
        ['dev', 'development', 'local', 'testing', 'test'],
        true
      );

    if ($isProd) {
      throw new \RuntimeException(
        'Configuración de seguridad crítica: SEED o FRAME_MASTER_KEY es obligatorio en producción para SafeSessionHandler.'
      );
    }

    $root = defined('ROOT_PATH') ? (string)ROOT_PATH : __DIR__;
    return hash('sha256', 'frame:safe_session_fallback:' . php_uname('n') . ':' . $root, true);
  }

  /**
   * Valida que el ID de sesión contenga únicamente caracteres seguros (anti path-traversal).
   *
   * @param string $id Identificador de sesión.
   * @return bool
   */
  private function isValidId(string $id): bool
  {
    return preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $id) === 1;
  }

  /**
   * Construye la ruta absoluta al archivo de sesión.
   *
   * @param string $id Identificador de sesión validado.
   * @return string
   */
  private function filePath(string $id): string
  {
    return $this->savePath . '/sess_' . $id;
  }

  /**
   * Calcula la firma HMAC-SHA256 ligada al ID, longitud y contenido serializado.
   *
   * @param string $id Identificador de sesión.
   * @param int $len Longitud exacta de $data en bytes.
   * @param string $data Contenido serializado de sesión.
   * @return string Firma hexadecimal.
   */
  private function computeMac(string $id, int $len, string $data): string
  {
    return hash_hmac('sha256', $id . '|' . $len . '|' . $data, $this->hmacKey);
  }

  /**
   * Verifica la integridad y longitud exacta del sobre almacenado en disco.
   *
   * @param string $id Identificador de sesión.
   * @param string $raw Contenido crudo leído del archivo.
   * @return string|null Payload original verificado o null si fue truncado/alterado.
   */
  private function verifyEnvelope(string $id, string $raw): ?string
  {
    $nlPos = strpos($raw, "\n");
    if ($nlPos === false) {
      return null;
    }

    $header = substr($raw, 0, $nlPos);
    $payload = substr($raw, $nlPos + 1);
    $parts = explode('|', $header);

    if (count($parts) !== 3 || $parts[0] !== self::MAGIC_PREFIX || !ctype_digit($parts[1])) {
      return null;
    }

    $expectedLen = (int)$parts[1];
    $actualLen = strlen($payload);
    if ($expectedLen !== $actualLen || $actualLen > $this->maxBytes) {
      return null;
    }

    $expectedMac = $this->computeMac($id, $expectedLen, $payload);
    if (!hash_equals($expectedMac, strtolower(trim($parts[2])))) {
      return null;
    }

    return $payload;
  }

  /**
   * Abre el almacenamiento de sesión asegurando el directorio destino.
   *
   * @param string $path Ruta configurada por PHP.
   * @param string $name Nombre de la sesión.
   * @return bool
   */
  public function open(string $path, string $name): bool
  {
    if (!is_dir($this->savePath)) {
      return @mkdir($this->savePath, 0700, true);
    }
    return is_writable($this->savePath);
  }

  /**
   * Cierra el almacenamiento de sesión.
   *
   * @return bool
   */
  public function close(): bool
  {
    return true;
  }

  /**
   * Lee y valida criptográficamente el archivo de sesión antes de devolverlo a PHP.
   *
   * @param string $id Identificador de sesión.
   * @return string|false Datos de sesión validados o cadena vacía si no existe o está corrupto.
   */
  public function read(string $id): string|false
  {
    if (!$this->isValidId($id)) {
      return '';
    }

    $file = $this->filePath($id);
    if (!is_file($file)) {
      return '';
    }

    $fp = @fopen($file, 'rb');
    if ($fp === false) {
      return '';
    }

    $raw = '';
    try {
      if (!@flock($fp, LOCK_SH)) {
        return '';
      }

      $maxRead = $this->maxBytes + 256;
      while (!feof($fp) && strlen($raw) <= $maxRead) {
        $chunk = fread($fp, 8192);
        if ($chunk === false) {
          break;
        }
        $raw .= $chunk;
      }
      @flock($fp, LOCK_UN);
    } finally {
      @fclose($fp);
    }

    if ($raw === '') {
      @unlink($file);
      return '';
    }

    $verified = $this->verifyEnvelope($id, $raw);
    if ($verified === null) {
      error_log('[SafeSessionHandler] Sesión corrupta, truncada o con firma inválida descartada para ID ' . substr($id, 0, 8) . '...');
      @unlink($file);
      return '';
    }

    return $verified;
  }

  /**
   * Escribe la sesión de forma atómica con sobre firmado HMAC-SHA256.
   *
   * @param string $id Identificador de sesión.
   * @param string $data Datos serializados de sesión.
   * @return bool True si se escribió atómicamente, false en caso de error o exceso de tamaño.
   */
  public function write(string $id, string $data): bool
  {
    if (!$this->isValidId($id)) {
      return false;
    }

    $len = strlen($data);
    if ($len > $this->maxBytes) {
      error_log("[SafeSessionHandler] Sesión excede MAX_SESSION_BYTES ({$len} > {$this->maxBytes}) para ID " . substr($id, 0, 8) . '...');
      return false;
    }

    if (!is_dir($this->savePath) && !@mkdir($this->savePath, 0700, true)) {
      return false;
    }

    $mac = $this->computeMac($id, $len, $data);
    $envelope = self::MAGIC_PREFIX . '|' . $len . '|' . $mac . "\n" . $data;
    $envelopeLen = strlen($envelope);

    $file = $this->filePath($id);
    $tmp = $file . '.tmp.' . bin2hex(random_bytes(8));

    $fp = @fopen($tmp, 'wb');
    if ($fp === false) {
      return false;
    }

    $written = @fwrite($fp, $envelope);
    $flushed = @fflush($fp);
    @fclose($fp);

    if ($written !== $envelopeLen || $flushed === false) {
      @unlink($tmp);
      return false;
    }

    @chmod($tmp, 0600);
    if (!@rename($tmp, $file)) {
      @unlink($tmp);
      return false;
    }

    return true;
  }

  /**
   * Destruye el archivo de sesión asociado al ID.
   *
   * @param string $id Identificador de sesión.
   * @return bool
   */
  public function destroy(string $id): bool
  {
    if (!$this->isValidId($id)) {
      return false;
    }

    $file = $this->filePath($id);
    if (is_file($file)) {
      @unlink($file);
    }

    return true;
  }

  /**
   * Recolector de basura de sesiones expiradas y archivos temporales huérfanos.
   *
   * @param int $max_lifetime Tiempo máximo de vida en segundos.
   * @return int|false Número de archivos eliminados.
   */
  public function gc(int $max_lifetime): int|false
  {
    if (!is_dir($this->savePath)) {
      return 0;
    }

    $deleted = 0;
    $now = time();

    foreach (glob($this->savePath . '/sess_*') ?: [] as $file) {
      if (!is_file($file)) {
        continue;
      }

      $mtime = (int)@filemtime($file);
      $isTemp = str_contains(basename($file), '.tmp.');

      if ($isTemp && ($now - $mtime) > 300) {
        if (@unlink($file)) {
          $deleted++;
        }
        continue;
      }

      if (!$isTemp && ($now - $mtime) > $max_lifetime) {
        if (@unlink($file)) {
          $deleted++;
        }
      }
    }

    return $deleted;
  }

  /**
   * Verifica si un ID de sesión existe y su sobre es íntegro (session.use_strict_mode).
   *
   * @param string $id Identificador de sesión.
   * @return bool
   */
  public function validateId(string $id): bool
  {
    if (!$this->isValidId($id)) {
      return false;
    }

    $file = $this->filePath($id);
    if (!is_file($file)) {
      return false;
    }

    $fp = @fopen($file, 'rb');
    if ($fp === false) {
      return false;
    }

    $raw = '';
    try {
      if (!@flock($fp, LOCK_SH)) {
        return false;
      }
      $maxRead = $this->maxBytes + 256;
      while (!feof($fp) && strlen($raw) <= $maxRead) {
        $chunk = fread($fp, 8192);
        if ($chunk === false) {
          break;
        }
        $raw .= $chunk;
      }
      @flock($fp, LOCK_UN);
    } finally {
      @fclose($fp);
    }

    return $raw !== '' && $this->verifyEnvelope($id, $raw) !== null;
  }

  /**
   * Actualiza la marca de tiempo de la sesión preservando su sobre firmado.
   *
   * @param string $id Identificador de sesión.
   * @param string $data Datos de sesión.
   * @return bool
   */
  public function updateTimestamp(string $id, string $data): bool
  {
    if (!$this->isValidId($id)) {
      return false;
    }

    $file = $this->filePath($id);
    if (is_file($file) && $this->validateId($id)) {
      return @touch($file);
    }

    return $this->write($id, $data);
  }

  /**
   * Devuelve el directorio efectivo donde se almacenan las sesiones.
   *
   * @return string
   */
  public function getSavePath(): string
  {
    return $this->savePath;
  }
}
