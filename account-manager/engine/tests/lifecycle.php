<?php
declare(strict_types=1);
/* Ciclo de vida de conta criada por provedor: primeira senha (G2), último método utilizável (U1) e compensação (G1). */
require __DIR__ . '/bootstrap.php';
use MundoMasculino\Identity\{Engine,MemoryStore,Clock,Mailer,Scheduler,ExternalIdentityProvider};
$fail = 0; $n = 0; function ck(string $m, bool $ok): void { global $fail, $n; $n++; if (!$ok) { $fail++; echo "FAIL $m\n"; } }
$clock = new class implements Clock { public int $t = 1800000000; public function now(): int { return $this->t; } };
$mail = new class implements Mailer { public array $v = []; public function send(string $to, string $t, array $v): void { $this->v[$t] = $v; } };
$q = new class implements Scheduler { public function defer(callable $f): void { $f(); } };
$idp = new class implements ExternalIdentityProvider { public function name(): string { return 'google'; } public function authorizationUrl(string $s, string $n, string $r): string { return ''; } public function exchange(string $c, string $n, string $r, string $s): array { return []; } };
$s = new MemoryStore(); $e = new Engine($s, $clock, $mail, $q, 'segredo-de-teste'); $e->enableProvider($idp);
$google = static fn(string $sub) => $e->loginExternal('google', ['subject' => $sub, 'email' => "$sub@x.test", 'email_verified' => true], []);

/* G2 */
$a = $google('g2'); $id = (string)$a['account'];
ck('conta criada pelo Google nasce sem senha', $a['ok'] && !$s->find('credentials', ['account_id' => $id]));
$e->requestRecovery('g2@x.test', []);
$r = $e->resetPassword($mail->v['recover']['token'], 'primeira-senha-forte-1', []);
ck('redefinição cria a primeira senha (uma linha)', $r['ok'] && count($s->all('credentials', ['account_id' => $id])) === 1);
ck('a redefinição revoga as sessões anteriores', !array_filter($s->all('sessions', ['account_id' => $id]), static fn($x) => $x['revoked_at'] === null));
$e->setOfferedMethods(static fn() => []); /* Google desligado */
ck('entra com a senha com o Google desligado', !empty($e->login('g2@x.test', 'primeira-senha-forte-1', [])['ok']));

/* U1 */
$passkeys = static function (string $acc) use ($s, $clock) { $fid = bin2hex(random_bytes(8)); $s->insert('factors', ['id' => $fid, 'account_id' => $acc, 'type' => 'passkey', 'label' => 'k', 'secret' => '', 'enabled_at' => $clock->t, 'last_step' => 0, 'created_at' => $clock->t]); return $fid; };
$e->setOfferedMethods(static fn() => ['google']);
$b = $google('u1'); $acc = (string)$b['account']; $key = $passkeys($acc);
ck('chave de acesso DESLIGADA não conta: Google não pode ser removido', !$e->unlinkExternal((string)$b['session'], 'google', []) && $e->linkedAccount('google', 'u1') === $acc);
$e->setOfferedMethods(static fn() => ['passkey']); /* Google desligado, chave ligada */
ck('última chave de acesso utilizável não pode ser removida (vínculo Google desligado não conta)', !$e->removeFactor((string)$b['session'], $key, []) && $s->find('factors', ['id' => $key]));
$e->setOfferedMethods(static fn() => ['google', 'passkey']);
ck('com as duas ligadas, remove a chave', $e->removeFactor((string)$b['session'], $key, []));
ck('e então o Google, último método, permanece', !$e->unlinkExternal((string)$b['session'], 'google', []));
$key = $passkeys($acc);
$s->insert('tokens', ['hash' => hash('sha256', 'methods:' . $acc), 'type' => 'lock', 'account_id' => $acc, 'expires_at' => $clock->t + 30, 'used_at' => null]);
ck('remoção concorrente (trava ocupada) é recusada', !$e->unlinkExternal((string)$b['session'], 'google', []));
$clock->t += 301;
ck('trava vencida não prende a conta', $e->unlinkExternal((string)$b['session'], 'google', []));

/* Trava vencida disputada: o sucessor entra entre a leitura e a limpeza; a conta continua com um método */
$race = new class implements \MundoMasculino\Identity\Store {
    public MemoryStore $m; public ?array $successor = null; public function __construct() { $this->m = new MemoryStore(); }
    public function insert(string $t, array $r): void { $this->m->insert($t, $r); }
    public function find(string $t, array $w): ?array { $row = $this->m->find($t, $w); if ($t === 'tokens' && $row && $row['type'] === 'lock' && $this->successor) { $this->m->delete('tokens', ['hash' => $row['hash']]); $this->m->insert('tokens', $this->successor + ['hash' => $row['hash']]); $this->successor = null; } return $row; }
    public function all(string $t, array $w): array { return $this->m->all($t, $w); }
    public function update(string $t, array $w, array $s): int { return $this->m->update($t, $w, $s); }
    public function delete(string $t, array $w): int { return $this->m->delete($t, $w); }
    public function counter(string $k, int $now, int $win): int { return $this->m->counter($k, $now, $win); }
};
$e2 = new Engine($race, $clock, $mail, $q, 'segredo-de-teste'); $e2->enableProvider($idp);
$d = $e2->loginExternal('google', ['subject' => 'race', 'email' => 'race@x.test', 'email_verified' => true], []); $acc = (string)$d['account'];
$race->insert('credentials', ['account_id' => $acc, 'hash' => 'x', 'legacy_hash' => null, 'updated_at' => $clock->t]);
$lock = hash('sha256', 'methods:' . $acc);
$race->insert('tokens', ['hash' => $lock, 'type' => 'lock', 'account_id' => $acc, 'expires_at' => $clock->t - 1, 'used_at' => 1]);
$race->successor = ['type' => 'lock', 'account_id' => $acc, 'expires_at' => $clock->t + 300, 'used_at' => 2];
ck('quem perdeu a disputa pela trava vencida não entra na seção protegida', !$e2->unlinkExternal((string)$d['session'], 'google', []) && $e2->linkedAccount('google', 'race') === $acc);
ck('a trava do sucessor não é apagada', ($race->m->find('tokens', ['hash' => $lock])['used_at'] ?? null) === 2);

/* G1 */
$c = $google('g1'); $acc = (string)$c['account'];
ck('conta nova sem usuário na loja é desfeita por inteiro', $e->discardUnprojected($acc) && !$s->find('accounts', ['id' => $acc]) && !$e->linkedAccount('google', 'g1') && !$s->all('sessions', ['account_id' => $acc]));
ck('conta com senha nunca é desfeita', !$e->discardUnprojected($id) && $s->find('accounts', ['id' => $id]));
ck('a mesma identidade pode tentar de novo', !empty($google('g1')['ok']));
echo $fail ? "$fail de $n falharam\n" : "OK $n verificações de ciclo de vida\n"; exit($fail ? 1 : 0);
