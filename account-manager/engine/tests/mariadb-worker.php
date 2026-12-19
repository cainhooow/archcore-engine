<?php
declare(strict_types=1);
/* Trabalhador do teste de concorrência: argv = dsn, tarefa, parâmetro, instante de largada (microtime). */
require __DIR__ . '/bootstrap.php';
use MundoMasculino\Identity\{Engine,PdoStore,Clock,Mailer,Scheduler,RecoveryCodes};
final class WC implements Clock { public function now(): int { return time(); } }
final class WM implements Mailer { public function send(string $to, string $t, array $v): void {} }
final class WQ implements Scheduler { public function defer(callable $f): void { $f(); } }
[, $dsn, $task, $arg, $go] = $argv; $s = mmid_store(false);
$c = new WC(); $e = new Engine($s, $c, new WM(), new WQ(), 'segredo-de-teste');
while (microtime(true) < (float)$go) usleep(200);
switch ($task) {
  case 'register': $r = $e->register($arg, 'senha-longa-123', [], ['ip' => '10.0.0.' . random_int(1, 250)]); echo json_encode($r); break;
  case 'counter': echo $s->counter('k-conc', time(), 600); break;
  case 'recover': echo $e->resetPassword($arg, 'nova-senha-longa-9')['ok'] ? 'ok' : 'no'; break;
  case 'recovery_code': echo (new RecoveryCodes($s, $c, 'segredo-de-teste'))->verify(explode('|', $arg)[0], ['code' => explode('|', $arg)[1]]) ? 'ok' : 'no'; break;
  case 'totp': [$acc, $code] = explode('|', $arg); $tf = new \MundoMasculino\Identity\Factors\TotpFactor($s, $c, $e->box()); echo $tf->verify($acc, ['code' => $code]) ? 'ok' : 'no'; break;
  case 'claim': echo $e->claimPurge($arg) ? 'ok' : 'no'; break;
  case 'cancel': echo $e->cancelDeletion($arg) ? 'ok' : 'no'; break;
  case 'challenge': $r = $e->completeMfa(explode('|', $arg)[0], 'recovery', ['code' => explode('|', $arg)[1]]); echo !empty($r['ok']) ? 'ok' : 'no'; break;
}
