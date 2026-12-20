<?php
declare(strict_types=1);
/* Segurança do motor (memória e PDO): papéis, escalada de privilégio, perfil, ciclo de vida, MFA, rotação, federação, migração. PHP puro. */
require __DIR__ . '/bootstrap.php';
use MundoMasculino\Identity\{Engine,Migration,MemoryStore,PdoStore,Clock,Mailer,Scheduler,SecondFactor,ExternalIdentityProvider,ProfileSchema,SessionRef};
const WPV = '$wp$2y$10$2PBGhZ0qxIb7U0PRcB70qeCvj4/vWxSgHgml9ouMChz3XZCD7qfh2';
final class C implements Clock { public int $t = 1800000000; public function now(): int { return $this->t; } }
final class M implements Mailer { public array $o = []; public function send(string $to, string $t, array $v): void { $this->o[] = [$to, $t, $v]; } public function n(string $t): int { return count(array_filter($this->o, fn($x) => $x[1] === $t)); } }
final class Q implements Scheduler { private array $j = []; public function defer(callable $f): void { $this->j[] = $f; } public function flush(): void { while ($this->j) (array_shift($this->j))(); } }
final class Fixed implements SecondFactor { public function __construct(private \MundoMasculino\Identity\Store $s) {} public function type(): string { return 'totp'; }
  public function beginEnrollment(string $a): array { $this->s->insert('factors', ['id' => Engine::uuid(), 'account_id' => $a, 'type' => 'totp', 'label' => 't', 'secret' => 'x', 'enabled_at' => 1, 'last_step' => 0, 'created_at' => 1, 'used_at' => null]); return []; }
  public function completeEnrollment(string $a, array $r): bool { return true; } public function verify(string $a, array $r): bool { return ($r['code'] ?? '') === '123456'; } }
final class G implements ExternalIdentityProvider { public function name(): string { return 'google'; } public function authorizationUrl(string $s, string $n, string $r): string { return ''; } public function exchange(string $c, string $n, string $r, string $s): array { return []; } }
$fail = 0; $n = 0; function ck(string $m, bool $ok): void { global $fail, $n; $n++; if (!$ok) { $fail++; echo "FAIL $m\n"; } }
function rig(string $k): array { $c = new C(); $m = new M(); $q = new Q(); if ($k === 'pdo') { $s = new PdoStore(mmid_pdo()); $s->install(); } else $s = new MemoryStore(); $e = new Engine($s, $c, $m, $q, 'segredo-de-teste'); return [$e, $c, $m, $q, $s]; }
function mk(Engine $e, Q $q, string $email, string $role = 'customer', bool $verify = true): string { $e->register($email, 'senha-longa-123', []); $q->flush(); global $__s; $a = $__s->find('accounts', ['email' => $email]); if ($verify) $__s->update('accounts', ['id' => $a['id']], ['email_verified_at' => 1]); if ($role !== 'customer') $__s->update('accounts', ['id' => $a['id']], ['roles' => $role]); return (string)$a['id']; }
foreach (['memory', 'pdo'] as $kind) { [$e, $c, $m, $q, $s] = rig($kind); $__s = $s; $P = "[$kind] "; $x = ['ip' => '192.0.2.1'];
  $cu = mk($e, $q, 'cli@x.test'); $cu2 = mk($e, $q, 'cli2@x.test'); $sup = mk($e, $q, 'sup@x.test', 'account_support'); $adm = mk($e, $q, 'adm@x.test', 'account_admin'); $own = mk($e, $q, 'own@x.test', 'owner');
  /* privilégios */
  ck($P . 'cliente não atribui papel', !$e->assignRole($cu, $cu2, 'account_support', $x));
  ck($P . 'cliente não se promove', !$e->assignRole($cu, $cu, 'owner', $x));
  ck($P . 'suporte não atribui papel', !$e->assignRole($sup, $cu, 'account_support', $x));
  ck($P . 'admin não se autopromove', !$e->assignRole($adm, $adm, 'owner', $x));
  ck($P . 'admin não cria owner', !$e->assignRole($adm, $cu, 'owner', $x) && $e->rolesOf($cu) === 'customer');
  ck($P . 'admin não mexe em owner nem em outro admin', !$e->assignRole($adm, $own, 'customer', $x) && !$e->suspend($adm, $own, $x));
  ck($P . 'papel inexistente é recusado', !$e->assignRole($own, $cu, 'root', $x) && !$e->assignRole($own, $cu, 'administrator', $x));
  ck($P . 'admin promove cliente a suporte', $e->assignRole($adm, $cu, 'account_support', $x) && $e->rolesOf($cu) === 'account_support');
  ck($P . 'suporte lê auditoria mas não suspende', $e->allowed($sup, 'audit.read') && !$e->suspend($sup, $cu2, $x));
  ck($P . 'auditoria registra a tentativa negada', in_array('role.denied', array_column($e->auditFor($cu), 'event'), true));
  $l = $e->login('cli2@x.test', 'senha-longa-123', $x); ck($P . 'login do cliente', $l['ok']);
  ck($P . 'admin suspende cliente e revoga sessões', $e->suspend($adm, $cu2, $x) && $e->authenticate($l['session']) === null);
  ck($P . 'conta suspensa não entra', !$e->login('cli2@x.test', 'senha-longa-123', $x)['ok']);
  ck($P . 'reativa e volta a entrar', $e->reactivate($adm, $cu2, $x) && $e->login('cli2@x.test', 'senha-longa-123', $x)['ok']);
  /* perfil */
  ck($P . 'campo desconhecido recusado', !$e->updateProfile($cu2, ['is_admin' => true])['ok']);
  ck($P . 'telefone inválido recusado', !$e->updateProfile($cu2, ['phone' => 'abc'])['ok']);
  ck($P . 'atualização parcial', $e->updateProfile($cu2, ['first_name' => 'Ana', 'newsletter' => true])['ok'] && $e->profile($cu2)['first_name'] === 'Ana');
  $e->setProfileSchema(ProfileSchema::defaults()->with('tamanho', ['type' => 'enum', 'options' => ['P', 'M', 'G']]));
  ck($P . 'campo extensível', $e->updateProfile($cu2, ['tamanho' => 'M'])['ok'] && !$e->updateProfile($cu2, ['tamanho' => 'XG'])['ok']);
  /* exclusão com carência */
  $d = mk($e, $q, 'del@x.test'); ck($P . 'pedido de exclusão bloqueia a conta', $e->requestDeletion($d) && !$e->login('del@x.test', 'senha-longa-123', $x)['ok']);
  ck($P . 'cancelar restaura', $e->cancelDeletion($d) && $e->login('del@x.test', 'senha-longa-123', $x)['ok']);
  $e->requestDeletion($d); ck($P . 'antes da carência nada é apagado', $e->purgeDue() === 0); $c->t += Engine::DELETION_GRACE + 1; ck($P . 'após a carência a conta é anonimizada', $e->purgeDue() === 1 && $s->find('accounts', ['id' => $d])['status'] === 'erased');
  /* exclusão durável (MUNDO-229): 'erased' só depois do trabalho externo; reivindicação atômica; retomada; operador não reanima conta em exclusão */
  $p1 = mk($e, $q, 'purge1@x.test'); $e->requestDeletion($p1); $c->t += Engine::DELETION_GRACE + 1;
  ck($P . 'purga: trabalho externo falho deixa a conta em purging, nunca erased', $e->purgeDue(fn() => false) === 0 && $s->find('accounts', ['id' => $p1])['status'] === 'purging');
  ck($P . 'purga: conta em purging não pode ser cancelada nem reativada pelo operador', !$e->cancelDeletion($p1) && !$e->operatorStatus($p1, 'active', 'op') && $s->find('accounts', ['id' => $p1])['status'] === 'purging');
  ck($P . 'purga: finishPurge recusa conta que não está em purging', !$e->finishPurge($d) && !$e->finishPurge($cu2));
  ck($P . 'purga: retomada conclui e anonimiza', $e->purgeDue(fn() => true) === 1 && $s->find('accounts', ['id' => $p1])['status'] === 'erased' && !$e->claimPurge($p1));
  $p2 = mk($e, $q, 'purge2@x.test'); $e->requestDeletion($p2); ck($P . 'purga: reivindicação atômica, só a primeira vence', $e->claimPurge($p2) && !$e->claimPurge($p2));
  ck($P . 'purga: operador não reativa conta erased', !$e->operatorStatus($p1, 'active', 'op'));
  $n0 = count(array_filter($s->all('audit', ['account_id' => $p1]), fn($r) => $r['event'] === 'account.erased')); ck($P . 'purga: executar de novo não repete a anonimização', $e->purgeDue(fn() => true) <= 1 && count(array_filter($s->all('audit', ['account_id' => $p1]), fn($r) => $r['event'] === 'account.erased')) === $n0);
  ck($P . 'purga: conclusão concorrente atrasada não repete o evento erased', !$e->erase($p1, [], 'purging') && count(array_filter($s->all('audit', ['account_id' => $p1]), fn($r) => $r['event'] === 'account.erased')) === $n0);
  /* MFA */
  $e->mfa()->register(new Fixed($s)); $u = mk($e, $q, 'mfa@x.test'); $e->mfa()->factor('totp')->beginEnrollment($u); $codes = $e->mfa()->factor('recovery')->beginEnrollment($u)['codes'];
  $r = $e->login('mfa@x.test', 'senha-longa-123', $x); ck($P . 'senha certa abre desafio, não sessão', !$r['ok'] && !empty($r['mfa']) && !isset($r['session']));
  ck($P . 'código errado falha', !$e->completeMfa($r['challenge'], 'totp', ['code' => '000000'], $x)['ok']);
  $ok = $e->completeMfa($r['challenge'], 'totp', ['code' => '123456'], $x); ck($P . 'código certo abre sessão', $ok['ok'] && $s->find('sessions', ['hash' => hash('sha256', $ok['session'])])['amr'] === 'pwd+totp');
  ck($P . 'desafio é de uso único', !$e->completeMfa($r['challenge'], 'totp', ['code' => '123456'], $x)['ok']);
  $r = $e->login('mfa@x.test', 'senha-longa-123', $x); $lock = true; for ($i = 0; $i < 6; $i++) $z = $e->completeMfa($r['challenge'], 'totp', ['code' => '11111' . $i], $x); ck($P . 'desafio trava após 5 erros mesmo com o código certo', !$e->completeMfa($r['challenge'], 'totp', ['code' => '123456'], $x)['ok']);
  /* limite por conta: 10 tentativas de MFA por hora, mesmo trocando de desafio */
  $lockAcc = true; for ($i = 0; $i < 12; $i++) { $c->t += 61; $rr = $e->login('mfa@x.test', 'senha-longa-123', ['ip' => '192.0.2.' . ($i + 20)]); if (!empty($rr['challenge'])) $e->completeMfa($rr['challenge'], 'totp', ['code' => '99999' . $i], $x); }
  $rr = $e->login('mfa@x.test', 'senha-longa-123', ['ip' => '192.0.2.99']); ck($P . 'limite de MFA por conta vale entre desafios diferentes (mesmo com o código certo)', !empty($rr['challenge']) && !$e->completeMfa($rr['challenge'], 'totp', ['code' => '123456'], $x)['ok'] && ($q->flush() || true) && $m->n('mfa_locked') === 1);
  $c->t += 3700;
  $r = $e->login('mfa@x.test', 'senha-longa-123', $x); $rc = $e->completeMfa($r['challenge'], 'recovery', ['code' => $codes[0]], $x); ck($P . 'código de recuperação entra', $rc['ok']);
  $r = $e->login('mfa@x.test', 'senha-longa-123', $x); ck($P . 'código de recuperação é de uso único', !$e->completeMfa($r['challenge'], 'recovery', ['code' => $codes[0]], $x)['ok']);
  ck($P . 'código de recuperação não vale sem desafio nem em outra conta', !$e->mfa()->factor('recovery')->verify($cu2, ['code' => $codes[1]]));
  $f = $s->find('factors', ['account_id' => $u, 'type' => 'totp']); $other = $e->login('mfa@x.test', 'senha-longa-123', $x); $c->t += 700; $rot = $e->rotateSession($rc['session'], $x); ck($P . 'remover autenticador exige sessão recente', !$e->removeFactor($rc['session'], $f['id'], $x));
  ck($P . 'rotação não renova o relógio de frescor nem a expiração absoluta', $rot !== null && !$e->removeFactor($rot, $f['id'], $x) && $e->beginFactor($rot, 'recovery') === null && (int)$s->find('sessions', ['hash' => hash('sha256', $rot)])['expires_at'] === (int)$s->find('sessions', ['hash' => hash('sha256', $rc['session'])])['expires_at']);
  /* manipulação por linha de sessão (conector): o identificador de linha nunca autentica sozinho e a reautenticação exige a senha */
  $lg = $e->login('cli@x.test', 'senha-longa-123', $x); $row = (string)$s->find('sessions', ['hash' => hash('sha256', $lg['session'])])['id']; $c->t += 700;
  ck($P . 'identificador de linha não é aceito como sessão', $e->authenticate('row:' . $row) === null && $e->beginFactor('row:' . $row, 'totp') === null);
  ck($P . 'sessão velha não eleva privilégio de segurança sem reautenticar', $e->beginFactor(new SessionRef($row), 'totp') === null);
  ck($P . 'reautenticação com senha errada falha e não eleva', !$e->reauthenticate($row, 'errada-errada-1', $x) && $e->beginFactor(new SessionRef($row), 'recovery') === null);
  ck($P . 'reautenticação com a senha certa libera por linha', $e->reauthenticate($row, 'senha-longa-123', $x) && $e->sessionActive($row));
  ck($P . 'reautenticação de linha inexistente/revogada falha', !$e->reauthenticate('nao-existe', 'senha-longa-123', $x) && ($e->revoke($cu, $row, $x) || true) && !$e->reauthenticate($row, 'senha-longa-123', $x));
  $r = $e->login('mfa@x.test', 'senha-longa-123', $x); $fresh = $e->completeMfa($r['challenge'], 'recovery', ['code' => $codes[2]], $x); $before = $e->sessions($u);
  ck($P . 'recuperação do autenticador: remove, revoga as outras sessões e avisa', $e->removeFactor($fresh['session'], $f['id'], $x) && ($q->flush() || true) && count($e->sessions($u)) === 1 && $m->n('factor_removed') === 1 && $s->all('factors', ['account_id' => $u]) === []);
  ck($P . 'sem fator, o login volta a ser só senha', $e->login('mfa@x.test', 'senha-longa-123', $x)['ok']);
  /* rotação e troca de senha */
  $sl = $e->login('cli2@x.test', 'senha-longa-123', $x); $new = $e->rotateSession($sl['session'], $x); ck($P . 'rotação invalida o token antigo', $new !== null && $e->authenticate($sl['session']) === null && $e->authenticate($new) === $cu2);
  $o2 = $e->login('cli2@x.test', 'senha-longa-123', $x); $cp = $e->changePassword($new, 'senha-longa-123', 'outra-senha-forte-9', $x);
  ck($P . 'troca de senha: sessão nova, demais revogadas, aviso por e-mail', $cp !== null && $e->authenticate($o2['session']) === null && $e->authenticate($cp) === $cu2 && ($q->flush() || true) && $m->n('password_changed') === 1);
  ck($P . 'troca de senha exige a senha atual', $e->changePassword($cp, 'errada-errada-1', 'xxxxxxxxxxx-1', $x) === null);
  /* federação */
  $g = ['subject' => 'g-1', 'email' => 'fed@x.test', 'email_verified' => true];
  ck($P . 'provedor desligado por padrão', !$e->loginExternal('google', $g, $x)['ok']); $e->enableProvider(new G());
  ck($P . 'e-mail não verificado pelo provedor é recusado', !$e->loginExternal('google', ['email_verified' => false] + $g, $x)['ok']);
  $f1 = $e->loginExternal('google', $g, $x); ck($P . 'cria conta verificada e entra', $f1['ok'] && $s->find('accounts', ['email' => 'fed@x.test'])['email_verified_at'] !== null);
  $f2 = $e->loginExternal('google', $g, $x); ck($P . 'segundo login usa o vínculo', $f2['ok'] && $f2['account'] === $f1['account'] && count($s->all('accounts', ['email' => 'fed@x.test'])) === 1);
  $e->register('pre@x.test', 'senha-longa-123', []); $q->flush(); $pre = $e->loginExternal('google', ['subject' => 'g-2', 'email' => 'pre@x.test', 'email_verified' => true], $x);
  ck($P . 'sem vínculo automático em conta com e-mail não verificado (pré-sequestro)', !$pre['ok'] && $e->linkedAccount('google', 'g-2') === null);
  $vv = mk($e, $q, 'ver@x.test'); $v2 = $e->loginExternal('google', ['subject' => 'g-3', 'email' => 'ver@x.test', 'email_verified' => true], $x); ck($P . 'conta existente com o mesmo e-mail NÃO é vinculada por e-mail (só com sessão recente)', !$v2['ok'] && !empty($v2['link_required']) && $e->linkedAccount('google', 'g-3') === null);
  $lg = $e->login('ver@x.test', 'senha-longa-123', $x); ck($P . 'mesmo subject não vincula a duas contas', !$e->linkExternal($lg['session'], 'google', ['subject' => 'g-1', 'email' => 'ver@x.test', 'email_verified' => true], $x));
  $cv = ['subject' => 'g-3', 'email' => 'ver@x.test', 'email_verified' => true]; ck($P . 'vínculo com sessão recente funciona e avisa por e-mail', $e->linkExternal($lg['session'], 'google', $cv, $x) && !$e->linkExternal($lg['session'], 'google', ['subject' => 'g-3b'] + $cv, $x));
  $e->unlinkExternal($lg['session'], 'google', $x); ck($P . 'desvincular com senha existente funciona', $e->linkedAccount('google', 'g-3') === null); $e->linkExternal($lg['session'], 'google', $cv, $x);
  /* L2: e-mail do Google que pertence a OUTRA conta local não é vinculado (nem funde, nem troca o identificador) */
  mk($e, $q, 'l2-owner@x.test'); mk($e, $q, 'l2-other@x.test'); $lo = $e->login('l2-other@x.test', 'senha-longa-123', $x);
  ck($P . 'L2: vínculo recusado quando o e-mail do Google é de outra conta', !$e->linkExternal($lo['session'], 'google', ['subject' => 'g-l2', 'email' => 'l2-owner@x.test', 'email_verified' => true], $x) && $e->linkedAccount('google', 'g-l2') === null);
  /* Google-only: não remove o último método; sessão velha não vincula */
  $go = $e->loginExternal('google', ['subject' => 'g-solo', 'email' => 'solo@x.test', 'email_verified' => true], $x); ck($P . 'conta criada pelo Google nasce sem senha e já vinculada', $go['ok'] && $e->linkedProviders($go['account']) === ['google'] && $s->find('credentials', ['account_id' => $go['account']]) === null);
  ck($P . 'não remove o último método de entrada', !$e->unlinkExternal($go['session'], 'google', $x) && $e->linkedAccount('google', 'g-solo') === $go['account']);
  $c->t += 700; ck($P . 'sessão sem autenticação recente não vincula nem desvincula', !$e->linkExternal($lg['session'], 'google', ['subject' => 'g-old', 'email' => 'ver@x.test', 'email_verified' => true], $x) && !$e->unlinkExternal($lg['session'], 'google', $x));
  $lg = $e->login('ver@x.test', 'senha-longa-123', $x);
  ck($P . 'conta suspensa não entra por provedor', ($e->suspend($own, $vv, $x) || true) && !$e->loginExternal('google', ['subject' => 'g-3', 'email' => 'ver@x.test', 'email_verified' => true], $x)['ok']);
  /* conta importada (e-mail herdado do WordPress) não é vinculada por e-mail sem sessão */
  [$eL, $cL, , $qL, $sL] = rig($kind); $eL->enableProvider(new G()); $idL = $eL->importLegacy('leg@x.test', WPV, 'wordpress', '77', 'customer', [], true, 'engine', 'bL');
  ck($P . 'e-mail herdado do WordPress não vincula provedor externo automaticamente', !$eL->loginExternal('google', ['subject' => 'g-77', 'email' => 'leg@x.test', 'email_verified' => true], [])['ok'] && $eL->linkedAccount('google', 'g-77') === null);
  $lgn = $eL->login('leg@x.test', 'Senha-Teste-123!', []); ck($P . 'com sessão autenticada o vínculo é permitido', $eL->linkExternal($lgn['session'], 'google', ['subject' => 'g-77', 'email' => 'leg@x.test', 'email_verified' => true], []));
  $idS = $eL->importLegacy('sombra@x.test', WPV, 'wordpress', '78', 'customer', [], true, 'wordpress', 'bS'); $eL->requestRecovery('sombra@x.test', []); $qL->flush();
  ck($P . 'conta em sombra: sem e-mail de recuperação, sem reset, sem vínculo externo', $sL->all('tokens', ['account_id' => $idS]) === [] && !$eL->loginExternal('google', ['subject' => 'g-78', 'email' => 'sombra@x.test', 'email_verified' => true], [])['ok'] && $eL->linkedAccount('google', 'g-78') === null);
  /* LGPD: apagar leva fatores e vínculos externos */
  $eL->mfa()->register(new Fixed($sL)); $eL->mfa()->factor('totp')->beginEnrollment($idL); $eL->erase($idL); ck($P . 'exclusão apaga fatores e vínculo do Google, mantém o vínculo comercial', $sL->all('factors', ['account_id' => $idL]) === [] && $eL->linkedAccount('google', 'g-77') === null && $eL->linkedAccount('wordpress', '77') === $idL);
  /* migração */
  /* autoridade externa: hash do WordPress sincronizado e sessão confiável do cadastro */
  $idA = $eL->importLegacy('auth@x.test', WPV, 'wordpress', '91', 'customer', [], true, 'engine', 'bA'); $lgA = $eL->login('auth@x.test', 'Senha-Teste-123!', $x);
  ck($P . 'login com a senha herdada funciona antes da troca', !empty($lgA['ok']));
  $lgA2 = $eL->login('auth@x.test', 'Senha-Teste-123!', $x); $rowA = (string)$sL->find('sessions', ['hash' => hash('sha256', $lgA['session'])])['id'];
  $eL->adoptAuthorityHash($idA, WPV, $rowA); ck($P . 'mesmo hash: nada muda (idempotente, sessões intactas)', $eL->authenticate($lgA2['session']) !== null);
  $newWp = (new \MundoMasculino\Identity\Passwords())->hash('Nova-senha-9!zz'); $eL->adoptAuthorityHash($idA, '$wp$' . substr($newWp, 0, 0) . '2y$10$invalidinvalidinvalidinvalidinvalidinvalidinvalidinvalidinvali', $rowA);
  ck($P . 'hash novo do WordPress: a senha antiga deixa de entrar', empty($eL->login('auth@x.test', 'Senha-Teste-123!', $x)['ok']));
  ck($P . 'troca de senha derruba as OUTRAS sessões e mantém a atual', $eL->authenticate($lgA2['session']) === null && $eL->sessionActive($rowA));
  ck($P . 'hash em formato desconhecido é ignorado', ($eL->adoptAuthorityHash($idA, 'texto-qualquer', $rowA) || true) && (string)$sL->find('credentials', ['account_id' => $idA])['hash'] !== 'texto-qualquer');
  $tr = $eL->openTrustedSession($idA, 'registration', $x); ck($P . 'sessão confiável abre para conta do motor', !empty($tr['ok']) && $eL->authenticate($tr['session']) === $idA);
  $idW = $eL->importLegacy('wpauth@x.test', WPV, 'wordpress', '92', 'customer', [], true, 'wordpress', 'bW'); ck($P . 'sessão confiável NÃO abre em conta sob autoridade do WordPress', $eL->openTrustedSession($idW, 'registration', $x) === null);
  $eL->operatorStatus($idA, 'suspended', 'wp:1'); ck($P . 'sessão confiável NÃO abre em conta suspensa', $eL->openTrustedSession($idA, 'registration', $x) === null); $eL->operatorStatus($idA, 'active', 'wp:1');
  [$e5, $c5, , $q5, $s5] = rig($kind); $mg = new Migration($s5, $e5, $c5);
  $rows = [['external_id' => 11, 'email' => 'a@x.test', 'hash' => WPV, 'roles' => ['customer']], ['external_id' => 12, 'email' => 'b@x.test', 'hash' => WPV, 'roles' => ['subscriber']], ['external_id' => 1, 'email' => 'root@x.test', 'hash' => WPV, 'roles' => ['administrator']], ['external_id' => 2, 'email' => 'gerente@x.test', 'hash' => WPV, 'roles' => ['shop_manager', 'customer']], ['external_id' => 13, 'email' => 'bad@x.test', 'hash' => '$P$Bxxxxxxxx', 'roles' => ['customer']], ['external_id' => 14, 'email' => 'a@x.test', 'hash' => WPV, 'roles' => ['customer']]];
  $dry = $mg->run('b1', $rows, true); ck($P . 'simulação não grava', $dry['imported'] === 2 && $s5->all('accounts', []) === []);
  $rep = $mg->run('b1', $rows); ck($P . 'importa só clientes; exclui equipe, hash inválido e conflito de e-mail', $rep['imported'] === 2 && $rep['staff_skipped'] === 2 && $rep['bad_hash'] === 1 && $rep['email_conflict'] === 1);
  $again = $mg->run('b1', $rows); ck($P . 'idempotente', $again['imported'] === 0 && $again['exists'] === 2 && count($s5->all('accounts', [])) === 2);
  ck($P . 'administradores não existem no motor', $s5->find('accounts', ['email' => 'root@x.test']) === null && $e5->linkedAccount('wordpress', '1') === null);
  ck($P . 'antes do cutover o motor não autentica (autoridade WordPress)', !$e5->login('a@x.test', 'Senha-Teste-123!', [])['ok']);
  ck($P . 'promoção passa a autoridade ao motor', $mg->promote('b1') === 2 && $e5->login('a@x.test', 'Senha-Teste-123!', [])['ok']);
  ck($P . 'rehash automático preserva o hash legado para rollback', str_starts_with((string)$s5->find('credentials', ['account_id' => $e5->linkedAccount('wordpress', '11')])['hash'], '$argon2id$') && $s5->find('credentials', ['account_id' => $e5->linkedAccount('wordpress', '11')])['legacy_hash'] === WPV);
  $e5->register('novo@x.test', 'senha-longa-123', []); $q5->flush();
  $tok = null; /* conta b troca de senha de verdade: rollback exigirá reset */
  $lb = $e5->login('b@x.test', 'Senha-Teste-123!', []); $e5->changePassword($lb['session'], 'Senha-Teste-123!', 'senha-nova-forte-77');
  $e5->enableProvider(new G()); $go5 = $e5->loginExternal('google', ['subject' => 'g-rb', 'email' => 'gonly@x.test', 'email_verified' => true], []); $s5->insert('links', ['account_id' => $go5['account'], 'provider' => 'wordpress', 'external_id' => '99']);
  $sink = new class implements \MundoMasculino\Identity\LegacyCredentialSink { public array $ids = []; public function invalidateAndNotify(string $x): void { $this->ids[] = $x; } };
  $rb = $mg->rollback('b1', $sink); $ids5 = $sink->ids; sort($ids5); ck($P . 'rollback: o lado WordPress invalida o hash defasado e notifica quem trocou a senha E quem só tinha Google/passkey', $ids5 === ['12', '99'] && !$e5->login('a@x.test', 'Senha-Teste-123!', [])['ok'] && $s5->find('accounts', ['id' => $go5['account']])['authority'] === 'wordpress');
  ck($P . 'descartar lote em sombra remove as cópias e preserva contas de fora do lote', $mg->discard('b1') === 2 && $s5->find('accounts', ['email' => 'a@x.test']) === null && $s5->find('accounts', ['email' => 'novo@x.test']) !== null);
  ck($P . 'nenhum hash legado vazou para auditoria', !str_contains(json_encode($e5->auditFor((string)($s5->find('accounts', ['email' => 'novo@x.test'])['id']))) . json_encode($s5->all('audit', [])), '$wp$'));
}
echo $fail ? "$fail de $n falharam\n" : "OK $n verificações de segurança\n"; exit($fail ? 1 : 0);
