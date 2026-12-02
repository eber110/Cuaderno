<?php

namespace Base\Console;

/**
 * Planificador declarativo de tareas programadas (Cron Zero-Infra).
 *
 * Permite registrar comandos CLI (`command()`) o cierres/callables (`call()`)
 * con expresiones de frecuencia (`everyMinute()`, `hourly()`, `daily()`, `dailyAt()`, `cron()`)
 * y ejecutar únicamente las tareas vencidas para una fecha/hora dada (`runDue()`).
 */
class Scheduler
{
  /**
   * Lista de tareas programadas registradas.
   *
   * @var array<int, array<string, mixed>>
   */
  private array $tasks = [];

  /**
   * Índice de la última tarea registrada para encadenamiento fluido de frecuencia.
   */
  private ?int $currentTaskIndex = null;

  /**
   * Ejecutor opcional para comandos CLI registrados con `command()` (útil para testing o integración FrameCli).
   *
   * @var callable|null
   */
  private $commandRunner = null;

  /**
   * Define un ejecutor personalizado para tareas de tipo `command()`.
   *
   * @param callable|null $runner Callback `fn(string $command, array $args): mixed`.
   * @return static
   */
  public function setCommandRunner(?callable $runner): static
  {
    $this->commandRunner = $runner;
    return $this;
  }

  /**
   * Registra un comando CLI de Frame para ejecutarse según la frecuencia encadenada.
   *
   * @param string $command Nombre del comando (ej. `'cache:clear'`, `'queue:work'`).
   * @param array<int, string> $args Argumentos adicionales del comando.
   * @return static
   */
  public function command(string $command, array $args = []): static
  {
    $clean = trim($command);
    if ($clean === '') {
      throw new \InvalidArgumentException('El nombre del comando programado no puede estar vacío.');
    }

    $this->tasks[] = [
      'type'       => 'command',
      'name'       => $clean,
      'command'    => $clean,
      'args'       => array_values(array_map('strval', $args)),
      'callback'   => null,
      'expression' => '* * * * *',
    ];
    $this->currentTaskIndex = count($this->tasks) - 1;

    return $this;
  }

  /**
   * Registra una función o callable PHP para ejecutarse según la frecuencia encadenada.
   *
   * @param callable $callback Función a ejecutar cuando la tarea venza.
   * @param string|null $name Etiqueta descriptiva opcional para reportes.
   * @return static
   */
  public function call(callable $callback, ?string $name = null): static
  {
    $this->tasks[] = [
      'type'       => 'call',
      'name'       => $name !== null && trim($name) !== '' ? trim($name) : ('closure#' . (count($this->tasks) + 1)),
      'command'    => null,
      'args'       => [],
      'callback'   => $callback,
      'expression' => '* * * * *',
    ];
    $this->currentTaskIndex = count($this->tasks) - 1;

    return $this;
  }

  /**
   * Configura la tarea actual para ejecutarse cada minuto (`* * * * *`).
   *
   * @return static
   */
  public function everyMinute(): static
  {
    return $this->cron('* * * * *');
  }

  /**
   * Configura la tarea actual para ejecutarse cada cinco minutos (expresión cada 5 min).
   *
   * @return static
   */
  public function everyFiveMinutes(): static
  {
    return $this->cron('*/5 * * * *');
  }

  /**
   * Configura la tarea actual para ejecutarse cada hora en el minuto 0 (`0 * * * *`).
   *
   * @return static
   */
  public function hourly(): static
  {
    return $this->cron('0 * * * *');
  }

  /**
   * Configura la tarea actual para ejecutarse diariamente a medianoche (`0 0 * * *`).
   *
   * @return static
   */
  public function daily(): static
  {
    return $this->cron('0 0 * * *');
  }

  /**
   * Configura la tarea actual para ejecutarse diariamente a una hora específica (`HH:MM`).
   *
   * @param string $time Hora en formato 24h (`HH:MM`, ej. `'03:30'`).
   * @return static
   */
  public function dailyAt(string $time): static
  {
    if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($time), $m)) {
      throw new \InvalidArgumentException("Formato de hora inválido '{$time}'. Use 'HH:MM' (00:00 a 23:59).");
    }
    return $this->cron((int)$m[2] . ' ' . (int)$m[1] . ' * * *');
  }

  /**
   * Configura una expresión cron estándar de 5 campos (`min hora día mes día_semana`).
   *
   * @param string $expression Expresión cron de 5 campos.
   * @return static
   */
  public function cron(string $expression): static
  {
    if ($this->currentTaskIndex === null || !isset($this->tasks[$this->currentTaskIndex])) {
      throw new \LogicException('Debe registrar una tarea con command() o call() antes de asignar su frecuencia.');
    }

    $parts = preg_split('/\s+/', trim($expression)) ?: [];
    if (count($parts) !== 5) {
      throw new \InvalidArgumentException("Expresión cron inválida: '{$expression}'. Se requieren exactamente 5 campos.");
    }

    $this->tasks[$this->currentTaskIndex]['expression'] = implode(' ', $parts);
    return $this;
  }

  /**
   * Devuelve todas las tareas registradas en el planificador.
   *
   * @return array<int, array<string, mixed>>
   */
  public function getTasks(): array
  {
    return $this->tasks;
  }

  /**
   * Evalúa si una expresión cron de 5 campos coincide con la fecha/hora indicada.
   *
   * @param string $expression Expresión cron (`min hour day month weekday`).
   * @param \DateTimeInterface $now Fecha/hora de evaluación.
   * @return bool
   */
  public function isExpressionDue(string $expression, \DateTimeInterface $now): bool
  {
    $fields = preg_split('/\s+/', trim($expression)) ?: [];
    if (count($fields) !== 5) {
      return false;
    }

    $values = [
      (int)$now->format('i'), // minuto 0-59
      (int)$now->format('G'), // hora 0-23
      (int)$now->format('j'), // día del mes 1-31
      (int)$now->format('n'), // mes 1-12
      (int)$now->format('w'), // día semana 0 (dom) - 6 (sab)
    ];

    $bounds = [
      [0, 59],
      [0, 23],
      [1, 31],
      [1, 12],
      [0, 6],
    ];

    foreach ($fields as $idx => $field) {
      if (!$this->matchCronField($field, $values[$idx], $bounds[$idx][0], $bounds[$idx][1])) {
        return false;
      }
    }

    return true;
  }

  /**
   * Ejecuta todas las tareas cuya programación coincida con `$now` (por defecto la hora actual).
   *
   * @param \DateTimeInterface|null $now Marca temporal a evaluar (útil para pruebas deterministas).
   * @return array<int, array<string, mixed>> Reporte de tareas ejecutadas.
   */
  public function runDue(?\DateTimeInterface $now = null): array
  {
    $moment = $now ?? new \DateTimeImmutable('now');
    $executed = [];

    foreach ($this->tasks as $task) {
      $expr = (string)$task['expression'];
      if (!$this->isExpressionDue($expr, $moment)) {
        continue;
      }

      try {
        if ($task['type'] === 'call' && is_callable($task['callback'])) {
          $result = ($task['callback'])($moment);
        } else {
          $result = $this->executeCommand((string)$task['command'], (array)$task['args']);
        }

        $executed[] = [
          'name'       => $task['name'],
          'type'       => $task['type'],
          'expression' => $expr,
          'status'     => 'ok',
          'result'     => $result,
        ];
      } catch (\Throwable $e) {
        $executed[] = [
          'name'       => $task['name'],
          'type'       => $task['type'],
          'expression' => $expr,
          'status'     => 'error',
          'error'      => $e->getMessage(),
        ];
      }
    }

    return $executed;
  }

  /**
   * Ejecuta un comando CLI usando el runner configurado o despachando `FrameCli.php`.
   *
   * @param string $command Nombre del comando.
   * @param array<int, string> $args Argumentos del comando.
   * @return mixed
   */
  private function executeCommand(string $command, array $args): mixed
  {
    if ($this->commandRunner !== null) {
      return ($this->commandRunner)($command, $args);
    }

    $cliScript = dirname(__DIR__) . '/ScriptComposer/FrameCli.php';
    if (!is_file($cliScript)) {
      throw new \RuntimeException("No se encontró FrameCli.php para ejecutar '{$command}'.");
    }

    $phpBinary = \Base\Module\PhpCliResolver::resolve();
    $cmdParts = array_merge(
      [escapeshellarg($phpBinary), escapeshellarg($cliScript), escapeshellarg($command)],
      array_map('escapeshellarg', $args)
    );
    $cmdLine = implode(' ', $cmdParts) . ' 2>&1';

    $output = [];
    $exitCode = 1;
    exec($cmdLine, $output, $exitCode);

    if ($exitCode !== 0) {
      throw new \RuntimeException("Comando '{$command}' finalizó con código {$exitCode}: " . implode("\n", $output));
    }

    return implode("\n", $output);
  }

  /**
   * Evalúa un campo individual de una expresión cron (`*`, paso por intervalo, `a-b`, `a,b` o entero).
   *
   * @param string $field Campo cron.
   * @param int $value Valor numérico actual.
   * @param int $min Límite inferior permitido.
   * @param int $max Límite superior permitido.
   * @return bool
   */
  private function matchCronField(string $field, int $value, int $min, int $max): bool
  {
    $field = trim($field);
    if ($field === '*') {
      return true;
    }

    foreach (explode(',', $field) as $segment) {
      $segment = trim($segment);
      if ($segment === '') {
        continue;
      }

      $step = 1;
      $range = $segment;
      if (str_contains($segment, '/')) {
        [$range, $stepStr] = explode('/', $segment, 2);
        if (!ctype_digit($stepStr) || (int)$stepStr <= 0) {
          continue;
        }
        $step = (int)$stepStr;
      }

      if ($range === '*') {
        if ((($value - $min) % $step) === 0) {
          return true;
        }
        continue;
      }

      if (str_contains($range, '-')) {
        [$startStr, $endStr] = explode('-', $range, 2);
        if (!ctype_digit($startStr) || !ctype_digit($endStr)) {
          continue;
        }
        $start = max($min, (int)$startStr);
        $end = min($max, (int)$endStr);
        if ($value >= $start && $value <= $end && ((($value - $start) % $step) === 0)) {
          return true;
        }
        continue;
      }

      if (ctype_digit($range) && (int)$range === $value) {
        return true;
      }
    }

    return false;
  }
}
