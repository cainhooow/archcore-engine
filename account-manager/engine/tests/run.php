<?php
declare(strict_types=1);
/* Roda com PHP puro: sem wp-load, sem WordPress, sem Ultimate Member. Uso: php tests/run.php */
require __DIR__ . '/bootstrap.php';
use MundoMasculino\Identity\{Engine,Passwords,MemoryStore,PdoStore,Clock,Mailer,Scheduler};
const WP_VECTOR = '$wp$2y$10$2PBGhZ0qxIb7U0PRcB70qeCvj4/vWxSgHgml9ouMChz3XZCD7qfh2'; /* gerado por wp_hash_password() do WordPress 7.1.5 para "Senha-Teste-123!" */
final class TClock implements Clock { public int $t = 1800000000; public function now(): int { return $this->t; } }
final class TMail implements Mailer { public array $out = []; public function send(string $to, string $tpl, array $v): void { $this->out[] = [$to, $tpl, $v]; } public function last(string $tpl): ?array { foreach (array_reverse($this->out) as $m) if ($m[1] === $tpl) return $m; return null; } }
final class TQueue implements Scheduler { private array $j = []; public function defer(callable $job): void { $this->j[] = $job; } public function flush(): void { while ($this->j) (array_shift($this->j))(); } }
$fail = 0; $n = 0;
function check(string $name, bool $ok): void { global $fail, $n; $n++; if (!$ok) { $fail++; echo "FAIL $name\n"; } }
function rig(string $kind): array { $c = new TClock(); $m = new TMail(); $q = new TQueue(); if ($kind === 'pdo') { $s = new PdoStore(mmid_pdo()); $s->install(); } else $s = new MemoryStore(); return [new Engine($s, $c, $m, $q, 'segredo-de-teste'), $c, $m, $q, $s]; }
$pw = new Passwords();
check('vetor WP 7.1.5 verifica a senha certa', $pw->verify('Senha-Teste-123!', WP_VECTOR));
check('vetor WP recusa senha errada', !$pw->verify('senha-teste-123!', WP_VECTOR));
check('hash legado é reconhecido e pede rehash', $pw->isLegacy(WP_VECTOR) && $pw->needsRehash(WP_VECTOR));
check('hash novo é argon2id e não pede rehash', str_starts_with($pw->hash('x-y-z-123456'), '$argon2id$') && !$pw->needsRehash($pw->hash('x-y-z-123456')));

/* vetores gerados por wp_hash_password() do WordPress 7.2 (a versão em produção): espaços nas pontas, senha > 72 bytes e Unicode */
foreach ([
  ["Senha-Teste-123!", '$wp$2y$12$7KD1.nCrVcl9tKWthHzjuORzJbjk7zQtLTqvD1NuYJmRzx0kucK/2'],
  ["  espaços nas pontas  ", '$wp$2y$12$JSeq9BmbMBmBcXvf2thPMugchHt9/r2BPzb64wDgQ2YaVHG9WM41u'],
  ["aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaXYZ", '$wp$2y$12$rIz1tYigyHIO7imvmmmtUednLDtiCK802PWKoyp0ZuBJg6HGRHnfm'],
  ["ação-ç-ü-密码-🔐", '$wp$2y$12$KH5eR2BDBJzaSWr1xn1PeeK6VFj4BSMkVO3FzAKXkOcpRP/lgoc02']
] as [$p72, $h72]) check('vetor WP 7.2 verifica: ' . substr($p72, 0, 12), (new Passwords())->verify($p72, $h72) && !(new Passwords())->verify($p72 . 'x', $h72));
foreach (['memory', 'pdo'] as $kind) {
  [$e, $c, $m, $q, $s] = rig($kind); $P = "[$kind] "; $ctx = ['ip' => '203.0.113.9', 'ua' => 'teste'];
  $r = $e->register('Ana@Example.test', 'curta', [], $ctx); check($P.'senha curta recusada', !$r['ok']);
  $r = $e->register('Ana@Example.test', 'uma-senha-longa-1', ['nome' => 'Ana'], $ctx); $q->flush(); check($P.'cadastro pendente', $r === ['ok' => true, 'status' => 'pending']);
  $v = $m->last('verify_email'); check($P.'e-mail de verificação enviado', $v !== null && $v[0] === 'ana@example.test');
  check($P.'login sem verificar é recusado', !$e->login('ana@example.test', 'uma-senha-longa-1', $ctx)['ok']);
  check($P.'token adulterado não verifica', !$e->verifyEmail(str_repeat('a', 64)));
  check($P.'verifica e-mail', $e->verifyEmail($v[2]['token'], $ctx)); check($P.'token de verificação é de uso único', !$e->verifyEmail($v[2]['token']));
  $bad = $e->login('ana@example.test', 'errada-errada', $ctx); $none = $e->login('nao@existe.test', 'errada-errada', $ctx); check($P.'falha igual para conta existente e inexistente', $bad === $none);
  $l = $e->login('ana@example.test', 'uma-senha-longa-1', $ctx); check($P.'login ok', $l['ok'] && strlen($l['session']) === 64);
  $aid = $l['account']; check($P.'sessão autentica', $e->authenticate($l['session']) === $aid);
  check($P.'uma sessão ativa listada', count($e->sessions($aid)) === 1);
  $dup = $e->register('ana@example.test', 'outra-senha-longa', [], $ctx); $q->flush(); check($P.'cadastro duplicado tem a mesma resposta pública', $dup === ['ok' => true, 'status' => 'pending'] && $m->last('register_existing') !== null);
  $r1 = $e->requestRecovery('ana@example.test', $ctx); $r2 = $e->requestRecovery('ninguem@example.test', $ctx); $q->flush(); check($P.'recuperação: resposta idêntica', $r1 === $r2);
  $rec = $m->last('recover'); check($P.'só a conta existente recebe e-mail', $rec !== null && $rec[0] === 'ana@example.test' && count(array_filter($m->out, fn($x) => $x[1] === 'recover')) === 1);
  check($P.'senha curta no reset é recusada sem gastar o link', !$e->resetPassword($rec[2]['token'], 'curta')['ok']);
  $c->t += 3601; check($P.'link com mais de 1 h expira', !$e->resetPassword($rec[2]['token'], 'nova-senha-longa-2')['ok']);
  $c->t += 700; $e->requestRecovery('ana@example.test', $ctx); $q->flush(); $rec = $m->last('recover');
  check($P.'reset troca a senha', $e->resetPassword($rec[2]['token'], 'nova-senha-longa-2', $ctx)['ok']);
  check($P.'link reutilizado é recusado', !$e->resetPassword($rec[2]['token'], 'terceira-senha-3')['ok']);
  check($P.'reset revoga todas as sessões', $e->authenticate($l['session']) === null);
  check($P.'senha antiga deixa de valer', !$e->login('ana@example.test', 'uma-senha-longa-1', $ctx)['ok']);
  $l2 = $e->login('ana@example.test', 'nova-senha-longa-2', $ctx); check($P.'senha nova entra', $l2['ok']);
  check($P.'revogar uma sessão', $e->revoke($aid, $e->sessions($aid)[0]['id']) && $e->authenticate($l2['session']) === null);
  $l3 = $e->login('ana@example.test', 'nova-senha-longa-2', $ctx); $c->t += Engine::SESSION_IDLE + 5; check($P.'sessão ociosa expira', $e->authenticate($l3['session']) === null);
  $ev = array_column($e->auditFor($aid), 'event'); foreach (['register','email.verified','login','recover.requested','password.reset','session.revoked_all'] as $x) check($P."auditoria registra $x", in_array($x, $ev, true));
  check($P.'auditoria não guarda IP em claro', !str_contains(json_encode($e->auditFor($aid)), '203.0.113.9'));
  /* limite de tentativas */
  [$e2, $c2] = rig($kind); $e2->register('b@example.test', 'senha-longa-bbb1', [], ['ip' => '198.51.100.1']); $lim = false; for ($i = 0; $i < 12; $i++) { $r = $e2->login('b@example.test', 'errada-errada-' . $i, ['ip' => '198.51.100.1']); if (str_contains((string)($r['error'] ?? ''), 'Muitas')) $lim = true; }
  check($P.'login limitado após 10 tentativas', $lim); $c2->t += 601; check($P.'limite libera após a janela', !str_contains((string)($e2->login('b@example.test', 'errada-errada-x', ['ip' => '198.51.100.1'])['error'] ?? ''), 'Muitas'));
  /* importação legada: preserva vínculo com o ID do WordPress e migra o hash no primeiro login */
  [$e3, $c3, $m3, $q3, $s3] = rig($kind); $id = $e3->importLegacy('Cli@Example.test', WP_VECTOR, 'wordpress', '1234', 'customer', ['nome' => 'Cli']);
  check($P.'vínculo preserva o ID do WordPress', $e3->linkedAccount('wordpress', '1234') === $id && $e3->linkedAccount('wordpress', '9') === null);
  check($P.'senha errada não entra com hash legado', !$e3->login('cli@example.test', 'errada-errada', [])['ok']);
  $li = $e3->login('cli@example.test', 'Senha-Teste-123!', []); check($P.'conta importada entra com a senha antiga', $li['ok']);
  check($P.'hash legado foi trocado por argon2id', str_starts_with((string)$s3->find('credentials', ['account_id' => $id])['hash'], '$argon2id$'));
  check($P.'segundo login com o hash novo', $e3->login('cli@example.test', 'Senha-Teste-123!', [])['ok']);
  /* LGPD */
  $x = $e3->export($id); check($P.'exportação traz a conta', ($x['account']['email'] ?? '') === 'cli@example.test');
  check($P.'exclusão anonimiza e revoga', $e3->erase($id) && $e3->authenticate($li['session']) === null && !$e3->login('cli@example.test', 'Senha-Teste-123!', [])['ok'] && $s3->find('accounts', ['id' => $id])['status'] === 'erased' && $e3->linkedAccount('wordpress', '1234') === $id);
}
/* independência: nada de WordPress, UM ou dependências institucionais no motor */
$bad = []; foreach (array_merge(glob(__DIR__ . '/../src/*.php'), glob(__DIR__ . '/../src/*/*.php')) as $f) { $src = preg_replace('~//.*|/\*.*?\*/~s', '', (string)file_get_contents($f)); if (preg_match('~\b(wp_[a-z_]+|get_option|update_option|add_action|add_filter|apply_filters|do_action|\$wpdb|WP_[A-Z][A-Za-z_]+|ABSPATH|um_[a-z_]+|UM\(\)|archgti)\b~i', $src, $mm)) $bad[] = basename($f) . ':' . $mm[0]; }
check('motor sem chamadas ao WordPress/UM/ArchGTi: ' . implode(',', $bad), !$bad);
echo $fail ? "$fail de $n falharam\n" : "OK $n verificações\n"; exit($fail ? 1 : 0);
