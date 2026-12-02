<?php

require_once dirname(__DIR__) . '/bootstrap.php';

use Base\Console\Scheduler;
use Base\Database\Queue;

$runner = new ModularSuiteRunner('Unit/QueueAndSchedulerTest');

$runner->test('Queue - push(), pop(), work(), fallo a _failed_jobs y retryFailed() en SQLite :memory:', function (ModularSuiteRunner $r): void {
  $pdo = new \PDO('sqlite::memory:');
  $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

  if (!class_exists('TestQueueSuccessJob')) {
    eval('
      class TestQueueSuccessJob {
        public static array $handled = [];
        public function handle(array $payload): void {
          self::$handled[] = $payload;
        }
      }
      class TestQueueFailingJob {
        public function handle(array $payload): void {
          throw new \RuntimeException("Fallo simulado para " . ($payload["id"] ?? ""));
        }
      }
    ');
  }

  \TestQueueSuccessJob::$handled = [];
  $queue = new Queue($pdo);

  $id1 = $queue->push('TestQueueSuccessJob', ['email' => 'a@test.cl'], 'emails');
  $id2 = $queue->push('TestQueueSuccessJob', ['email' => 'b@test.cl'], 'emails');
  $r->assert($id1 === 1 && $id2 === 2, 'push() debe asignar IDs incrementales');
  $r->assertSame(2, $queue->pendingCount('emails'), 'pendingCount debe reportar 2 trabajos');

  // pop() reserva manualmente un trabajo
  $popped = $queue->pop('emails');
  $r->assert(is_array($popped) && (int)$popped['id'] === 1 && ($popped['payload']['email'] ?? '') === 'a@test.cl', 'pop() debe reservar el trabajo más antiguo');

  // Ejecutar trabajo 1 manualmente con work() simulando el 2do trabajo
  $workRes = $queue->work('emails', 0, true);
  $r->assertSame(1, $workRes['succeeded'], 'work() debe procesar el trabajo restante disponible');
  $r->assertSame('b@test.cl', \TestQueueSuccessJob::$handled[0]['email'] ?? null, 'El handler del trabajo debe recibir el payload');

  // Probar fallo + reintento + _failed_jobs + retryFailed()
  $queue->push('TestQueueFailingJob', ['id' => 99], 'critical', 0, 2);
  $firstTry = $queue->work('critical', 1, true);
  $r->assertSame(1, $firstTry['failed'], 'Primer intento debe fallar');
  $r->assert(count($queue->failed('critical')) === 0, 'Con max_attempts=2, tras 1 fallo debe quedar pendiente de reintento');

  $secondTry = $queue->work('critical', 1, true);
  $r->assertSame(1, $secondTry['failed'], 'Segundo intento debe mover el trabajo a _failed_jobs');

  $failedRows = $queue->failed('critical');
  $r->assert(count($failedRows) === 1 && str_contains($failedRows[0]['exception'], 'Fallo simulado'), 'failed() debe devolver el trabajo fallido con traza');

  $retried = $queue->retryFailed((int)$failedRows[0]['id']);
  $r->assertSame(1, $retried, 'retryFailed() debe reencolar el trabajo fallido');
  $r->assert(count($queue->failed('critical')) === 0, 'El registro debe eliminarse de _failed_jobs al reencolar');
  $r->assertSame(1, $queue->pendingCount('critical'), 'El trabajo reencolado debe aparecer en _jobs');
});

$runner->test('Scheduler - command(), call(), frecuencias y runDue() determinista', function (ModularSuiteRunner $r): void {
  $scheduler = new Scheduler();
  $ranCommands = [];
  $ranCalls = [];

  $scheduler->setCommandRunner(static function (string $cmd, array $args) use (&$ranCommands): string {
    $ranCommands[] = [$cmd, $args];
    return 'ok';
  });

  $scheduler->command('cache:clear')->everyMinute();
  $scheduler->command('queue:work', ['--once'])->hourly();
  $scheduler->call(static function (\DateTimeInterface $dt) use (&$ranCalls): string {
    $ranCalls[] = 'daily:' . $dt->format('H:i');
    return 'cleaned';
  }, 'daily-cleanup')->daily();
  $scheduler->call(static function () use (&$ranCalls): void {
    $ranCalls[] = 'at-1430';
  }, 'afternoon-sync')->dailyAt('14:30');
  $scheduler->call(static function (): void {
    throw new \RuntimeException('Error controlado en tarea');
  }, 'failing-task')->everyMinute();

  // Caso 1: 00:00 -> vencen everyMinute, hourly, daily (00:00), no dailyAt(14:30)
  $midnight = new \DateTimeImmutable('2026-12-01 00:00:00');
  $resMidnight = $scheduler->runDue($midnight);
  $r->assertSame(4, count($resMidnight), 'A las 00:00 deben ejecutarse 4 tareas (no 14:30)');
  $r->assertSame([['cache:clear', []], ['queue:work', ['--once']]], $ranCommands, 'Deben ejecutarse ambos comandos a las 00:00');
  $r->assertSame(['daily:00:00'], $ranCalls, 'Solo debe ejecutarse daily a medianoche');
  $r->assertSame('error', $resMidnight[3]['status'] ?? '', 'Una tarea con excepción debe reportar error sin abortar el resto');

  // Caso 2: 14:30 -> vencen everyMinute y dailyAt('14:30'), no hourly ni daily
  $ranCommands = [];
  $ranCalls = [];
  $afternoon = new \DateTimeImmutable('2026-12-01 14:30:00');
  $resAfternoon = $scheduler->runDue($afternoon);
  $r->assertSame(3, count($resAfternoon), 'A las 14:30 deben ejecutarse everyMinute + dailyAt(14:30) + failing');
  $r->assertSame([['cache:clear', []]], $ranCommands, 'hourly no debe correr a las 14:30');
  $r->assertSame(['at-1430'], $ranCalls, 'dailyAt(14:30) debe ejecutarse exactamente a las 14:30');
});

$runner->test('FrameCli - Comandos queue:work y schedule:run en proyecto temporal aislado', function (ModularSuiteRunner $r): void {
  $projDir = $r->sandboxPath() . '/cli_project';
  @mkdir($projDir . '/App/Console', 0755, true);
  @mkdir($projDir . '/Database', 0755, true);
  $sqliteFile = $projDir . '/Database/queue.sqlite';
  $cliPath = ROOT_PATH . '/Base/ScriptComposer/FrameCli.php';

  // Cola vacía con queue:work --once
  $cmdQueue = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($cliPath)
    . ' queue:work --path=' . escapeshellarg($projDir)
    . ' --sqlite=' . escapeshellarg($sqliteFile) . ' --once 2>&1';
  $outQueue = [];
  $codeQueue = 1;
  exec($cmdQueue, $outQueue, $codeQueue);
  $r->assert($codeQueue === 0 && str_contains(implode("\n", $outQueue), 'No hay trabajos pendientes'), 'frame queue:work debe ejecutarse limpiamente con cola vacía');

  // schedule:run con App/Console/schedule.php
  $markerFile = $projDir . '/scheduled_ran.txt';
  file_put_contents($projDir . '/App/Console/schedule.php', sprintf(
    "<?php\n\$scheduler->call(static function () { file_put_contents(%s, 'ok'); }, 'marker')->everyMinute();\n",
    var_export($markerFile, true)
  ));

  $cmdSched = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($cliPath)
    . ' schedule:run --path=' . escapeshellarg($projDir) . ' 2>&1';
  $outSched = [];
  $codeSched = 1;
  exec($cmdSched, $outSched, $codeSched);
  $r->assert($codeSched === 0 && is_file($markerFile) && file_get_contents($markerFile) === 'ok', 'frame schedule:run debe ejecutar tareas vencidas de App/Console/schedule.php');
});

exit($runner->finish() ? 0 : 1);
