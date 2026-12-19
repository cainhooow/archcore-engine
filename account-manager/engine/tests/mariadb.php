<?php
declare(strict_types=1);
/* Teste contra MariaDB REAL com processos concorrentes. Uso: MMID_DSN=mysql:host=127.0.0.1;port=P;dbname=mmid MMID_PASS=... php tests/mariadb.php */
require __DIR__ . '/bootstrap.php';
use MundoMasculino\Identity\{Engine,PdoStore,RecoveryCodes,Clock,Mailer,Scheduler};
$dsn = getenv('MMID_DSN') ?: (getenv('MMID_WP') ? 'wpdb' : exit("defina MMID_DSN ou MMID_WP\n")); $s = mmid_store(true); $db = null;
$fail = 0; $n = 0; function ck(string $m, bool $ok): void { global $fail, $n; $n++; if (!$ok) { $fail++; echo "FAIL $m\n"; } }
function swarm(string $dsn, string $task, array $args): array { $go = microtime(true) + 1.5; $ps = [];
  foreach ($args as $a) { $p = proc_open([PHP_BINARY, __DIR__ . '/mariadb-worker.php', $dsn, $task, $a, (string)$go], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null); $ps[] = [$p, $pipes]; }
  $out = []; foreach ($ps as [$p, $pipes]) { $out[] = trim((string)stream_get_contents($pipes[1])) . trim((string)stream_get_contents($pipes[2])); proc_close($p); } return $out; }
final class C implements Clock { public function now(): int { return time(); } } final class M implements Mailer { public function send(string $to, string $t, array $v): void {} } final class Q implements Scheduler { public function defer(callable $f): void { $f(); } }
$e = new Engine($s, new C(), new M(), new Q(), 'segredo-de-teste');
/* 1. cadastro concorrente da mesma identidade */
$r = swarm($dsn, 'register', array_fill(0, 12, 'conc@x.test')); $bad = array_filter($r, fn($x) => !str_starts_with($x, '{"ok"')); $acc3 = count(array_filter($r, fn($x) => str_contains($x, '"pending"')));
ck('cadastro concorrente: nenhuma exceção/erro de banco e no máximo 3 aceitos (limite por identidade)', !$bad && $acc3 >= 1 && $acc3 <= 3);
ck('cadastro concorrente: exatamente 1 conta e 1 credencial', count($s->all('accounts', ['email' => 'conc@x.test'])) === 1 && count($s->all('credentials', ['account_id' => $s->find('accounts', ['email' => 'conc@x.test'])['id']])) === 1);
/* 2. contador de taxa atômico */
$r = swarm($dsn, 'counter', array_fill(0, 24, '')); sort($r, SORT_NUMERIC); ck('contador: 24 acessos simultâneos contam 1..24 sem perda', $r === array_map('strval', range(1, 24)));
/* 3. consumo atômico de link de recuperação */
$e->register('rec@x.test', 'senha-longa-123', []); $acc = $s->find('accounts', ['email' => 'rec@x.test'])['id']; $raw = bin2hex(random_bytes(32));
$s->insert('tokens', ['hash' => hash('sha256', $raw), 'type' => 'recover', 'account_id' => $acc, 'expires_at' => time() + 600, 'used_at' => null]);
$r = swarm($dsn, 'recover', array_fill(0, 12, $raw)); ck('link de recuperação: 12 tentativas, 1 sucesso', count(array_filter($r, fn($x) => $x === 'ok')) === 1);
/* 4. código de recuperação MFA: uso único sob concorrência */
$codes = (new RecoveryCodes($s, new C(), 'segredo-de-teste'))->beginEnrollment($acc)['codes'];
$r = swarm($dsn, 'recovery_code', array_fill(0, 12, $acc . '|' . $codes[0])); ck('código de recuperação: 12 tentativas, 1 sucesso', count(array_filter($r, fn($x) => $x === 'ok')) === 1);
/* 5. desafio MFA: um desafio, uma sessão */
$s->insert('factors', ['id' => Engine::uuid(), 'account_id' => $acc, 'type' => 'totp', 'label' => '', 'secret' => 'x', 'enabled_at' => 1, 'last_step' => 0, 'created_at' => 1, 'used_at' => null]);
$ch = $e->mfa()->openChallenge($acc); $before = count($s->all('sessions', ['account_id' => $acc]));
$r = swarm($dsn, 'challenge', array_fill(0, 4, $ch . '|' . $codes[1])); ck('desafio MFA sob concorrência: exatamente 1 sessão', count($s->all('sessions', ['account_id' => $acc])) - $before === 1 && count(array_filter($r, fn($x) => $x === 'ok')) === 1);
/* 6. mesmo código TOTP em paralelo: só um vale (anti-replay atômico) */
$s->delete('factors', ['account_id' => $acc, 'type' => 'totp']); $tf = new \MundoMasculino\Identity\Factors\TotpFactor($s, new C(), $e->box()); $en = $tf->beginEnrollment($acc); $now = time(); $code = \OTPHP\TOTP::createFromSecret($en['secret'])->at($now); $tf->completeEnrollment($acc, ['code' => $code]);
$s->update('factors', ['account_id' => $acc, 'type' => 'totp'], ['last_step' => 0]); $c2 = \OTPHP\TOTP::createFromSecret($en['secret'])->at(time());
$r = swarm($dsn, 'totp', array_fill(0, 12, $acc . '|' . $c2)); ck('TOTP: 12 usos simultâneos do mesmo código, 1 sucesso', count(array_filter($r, fn($x) => $x === 'ok')) === 1);
/* 7. exclusão: reivindicação atômica e corrida entre cancelar e reivindicar (MUNDO-229) */
$e->register('purge@x.test', 'senha-longa-123', []); $pa = $s->find('accounts', ['email' => 'purge@x.test'])['id']; $e->requestDeletion($pa);
$r = swarm($dsn, 'claim', array_fill(0, 12, $pa)); ck('purga: 12 reivindicações simultâneas, exatamente 1 vence', count(array_filter($r, fn($x) => $x === 'ok')) === 1 && $s->find('accounts', ['id' => $pa])['status'] === 'purging');
$r = swarm($dsn, 'cancel', array_fill(0, 6, $pa)); ck('purga: depois de reivindicada a conta não pode mais ser cancelada', count(array_filter($r, fn($x) => $x === 'ok')) === 0);
$e->register('race@x.test', 'senha-longa-123', []); $pb = $s->find('accounts', ['email' => 'race@x.test'])['id']; $e->requestDeletion($pb);
$r = swarm($dsn, 'claim', [$pb, $pb, $pb]); $r2 = swarm($dsn, 'cancel', [$pb, $pb, $pb]); $st = $s->find('accounts', ['id' => $pb])['status'];
ck('purga: cancelar e reivindicar são mutuamente exclusivos (nunca os dois)', !(in_array('ok', $r, true) && in_array('ok', $r2, true)) && in_array($st, ['purging', 'active'], true));
echo $fail ? "$fail de $n falharam\n" : "OK $n verificações em MariaDB real\n"; exit($fail ? 1 : 0);
