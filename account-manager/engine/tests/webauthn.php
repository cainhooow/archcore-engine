<?php
declare(strict_types=1);
/* WebAuthn/passkeys com um autenticador de software (ES256, atestação "none"): inscrição, login, replay, origem, assinatura adulterada e contador. Sem rede. */
require __DIR__ . '/bootstrap.php';
use MundoMasculino\Identity\{Engine,MemoryStore,Clock,Mailer,Scheduler};
use MundoMasculino\Identity\Factors\WebAuthnFactor;
final class C implements Clock { public int $t = 1800000000; public function now(): int { return $this->t; } }
final class M implements Mailer { public function send(string $to, string $t, array $v): void {} } final class Q implements Scheduler { public function defer(callable $f): void { $f(); } }
$fail = 0; $n = 0; function ck(string $m, bool $ok): void { global $fail, $n; $n++; if (!$ok) { $fail++; echo "FAIL $m\n"; } }
function b64(string $x): string { return rtrim(strtr(base64_encode($x), '+/', '-_'), '='); } function unb64(string $x): string { return base64_decode(strtr($x, '-_', '+/')); }
function bstr(string $b): string { $l = strlen($b); return ($l < 24 ? chr(0x40 + $l) : ($l < 256 ? "\x58" . chr($l) : "\x59" . pack('n', $l))) . $b; }
function tstr(string $t): string { return chr(0x60 + strlen($t)) . $t; }
final class Authn { public bool $uv = true; public string $cred; public $key; public int $count = 0; public string $x; public string $y;
  public function __construct(private string $rpId, private string $origin) { $this->cred = random_bytes(32); $this->key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, 'config' => __DIR__ . '/openssl-min.cnf']); $d = openssl_pkey_get_details($this->key); $this->x = str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT); $this->y = str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT); }
  private function cose(): string { return "\xA5\x01\x02\x03\x26\x20\x01\x21\x58\x20" . $this->x . "\x22\x58\x20" . $this->y; }
  public function create(array $opts, ?string $origin = null, ?string $rp = null): string {
    $ad = hash('sha256', $rp ?? $this->rpId, true) . ($this->uv ? "\x45" : "\x41") . pack('N', $this->count) . str_repeat("\0", 16) . pack('n', 32) . $this->cred . $this->cose();
    $cd = json_encode(['type' => 'webauthn.create', 'challenge' => $opts['challenge'], 'origin' => $origin ?? $this->origin, 'crossOrigin' => false]);
    $att = "\xA3" . tstr('fmt') . tstr('none') . tstr('attStmt') . "\xA0" . tstr('authData') . bstr($ad);
    return json_encode(['id' => b64($this->cred), 'rawId' => b64($this->cred), 'type' => 'public-key', 'response' => ['clientDataJSON' => b64($cd), 'attestationObject' => b64($att)]]);
  }
  public function get(array $opts, string $userHandle, bool $tamper = false, ?int $count = null): string {
    $this->count = $count ?? $this->count + 1; $ad = hash('sha256', $this->rpId, true) . ($this->uv ? "\x05" : "\x01") . pack('N', $this->count);
    $cd = json_encode(['type' => 'webauthn.get', 'challenge' => $opts['challenge'], 'origin' => $this->origin, 'crossOrigin' => false]);
    openssl_sign($ad . hash('sha256', $cd, true), $sig, $this->key, OPENSSL_ALGO_SHA256); if ($tamper) $sig[10] = chr(ord($sig[10]) ^ 1);
    return json_encode(['id' => b64($this->cred), 'rawId' => b64($this->cred), 'type' => 'public-key', 'response' => ['clientDataJSON' => b64($cd), 'authenticatorData' => b64($ad), 'signature' => b64($sig), 'userHandle' => b64($userHandle)]]);
  } }
$c = new C(); $s = getenv('MMID_DSN') ? (function () { $st = new \MundoMasculino\Identity\PdoStore(mmid_pdo()); $st->install(); return $st; })() : new MemoryStore(); $e = new Engine($s, $c, new M(), new Q(), 'segredo-de-teste'); $rp = 'loja.test'; $origin = 'https://loja.test';
$wa = new WebAuthnFactor($s, $c, $rp, 'Mundo Masculino', [$origin]); $e->mfa()->register($wa);
function acct(Engine $e, \MundoMasculino\Identity\Store $s, string $em): string { $e->register($em, 'senha-longa-123', []); $a = $s->find('accounts', ['email' => $em]); $s->update('accounts', ['id' => $a['id']], ['email_verified_at' => 1]); return (string)$a['id']; }
$id = acct($e, $s, 'wa@x.test'); $id2 = acct($e, $s, 'wa2@x.test');
$opt = json_decode($wa->beginEnrollment($id)['options'], true);
ck('opções de criação: rp, desafio e atestação none', ($opt['rp']['id'] ?? '') === $rp && strlen(unb64($opt['challenge'])) === 32 && ($opt['attestation'] ?? '') === 'none' && ($opt['user']['name'] ?? '') === 'wa@x.test');
$au = new Authn($rp, $origin);
ck('origem errada é recusada', !$wa->completeEnrollment($id, ['credential' => $au->create($opt, 'https://evil.test')]));
ck('depois de uma falha, as mesmas opções não podem ser reutilizadas (desafio consumido)', !$wa->completeEnrollment($id, ['credential' => $au->create($opt)]));
$opt = json_decode($wa->beginEnrollment($id)['options'], true); ck('rpIdHash de outro site é recusado', !$wa->completeEnrollment($id, ['credential' => $au->create($opt, null, 'outro.test')]));
$opt = json_decode($wa->beginEnrollment($id)['options'], true); $att = $au->create($opt); ck('inscrição válida', $wa->completeEnrollment($id, ['credential' => $att, 'label' => 'Meu celular']));
ck('o mesmo atestado não vale duas vezes', !$wa->completeEnrollment($id, ['credential' => $att]));
$o2 = json_decode($wa->beginEnrollment($id2)['options'], true); ck('a mesma credencial não vincula a duas contas', !$wa->completeEnrollment($id2, ['credential' => $au->create($o2)]));
$row = $s->find('factors', ['account_id' => $id, 'type' => 'webauthn']); ck('só chave pública guardada e fator ativo', $row !== null && $row['enabled_at'] !== null && !str_contains((string)$row['secret'], 'PRIVATE'));
$r = $e->login('wa@x.test', 'senha-longa-123', []); ck('login passa a exigir passkey', !empty($r['mfa']) && $r['factors'] === ['webauthn']);
$ro = json_decode($wa->requestOptions($id)['options'], true); ck('opções de login listam a credencial', count($ro['allowCredentials'] ?? []) === 1 && ($ro['rpId'] ?? '') === $rp);
$ok = $e->completeMfa($r['challenge'], 'webauthn', ['credential' => $au->get($ro, $id)]); ck('assinatura válida abre sessão com amr pwd+webauthn', $ok['ok'] && $s->find('sessions', ['hash' => hash('sha256', $ok['session'])])['amr'] === 'pwd+webauthn');
$r = $e->login('wa@x.test', 'senha-longa-123', []); $ro = json_decode($wa->requestOptions($id)['options'], true); $good = $au->get($ro, $id);
ck('assinatura adulterada é recusada', !$e->completeMfa($r['challenge'], 'webauthn', ['credential' => $au->get($ro, $id, true)])['ok']);
$r = $e->login('wa@x.test', 'senha-longa-123', []); $ro = json_decode($wa->requestOptions($id)['options'], true); $a1 = $au->get($ro, $id);
ck('resposta válida entra uma vez', $e->completeMfa($r['challenge'], 'webauthn', ['credential' => $a1])['ok']);
$r = $e->login('wa@x.test', 'senha-longa-123', []); ck('replay da mesma resposta é recusado (desafio novo ou consumido)', !$e->completeMfa($r['challenge'], 'webauthn', ['credential' => $a1])['ok']);
$r = $e->login('wa@x.test', 'senha-longa-123', []); $ro = json_decode($wa->requestOptions($id)['options'], true); ck('contador regressivo (autenticador clonado) é recusado', !$e->completeMfa($r['challenge'], 'webauthn', ['credential' => $au->get($ro, $id, false, 1)])['ok']);
$r = $e->login('wa@x.test', 'senha-longa-123', []); $ro = json_decode($wa->requestOptions($id)['options'], true); ck('userHandle de outra conta é recusado', !$e->completeMfa($r['challenge'], 'webauthn', ['credential' => $au->get($ro, $id2)])['ok']);
$r = $e->login('wa@x.test', 'senha-longa-123', []); ck('sem opções de login emitidas não há como autenticar', !$e->completeMfa($r['challenge'], 'webauthn', ['credential' => $au->get($ro, $id)])['ok']);
$au2 = new Authn($rp, $origin); $r = $e->login('wa@x.test', 'senha-longa-123', []); $ro = json_decode($wa->requestOptions($id)['options'], true); ck('credencial desconhecida é recusada', !$e->completeMfa($r['challenge'], 'webauthn', ['credential' => $au2->get($ro, $id)])['ok']);
$r = $e->login('wa@x.test', 'senha-longa-123', []); $ro = json_decode($wa->requestOptions($id)['options'], true); $c->t += 400; ck('desafio de login expira em 5 min', !$e->completeMfa($r['challenge'], 'webauthn', ['credential' => $au->get($ro, $id)])['ok']);
/* ---- Passkey SEM SENHA (credenciais próprias, UV obrigatória) */
use MundoMasculino\Identity\Factors\PasskeyLogin;
$pk = new PasskeyLogin($s, $c, $rp, 'Mundo Masculino', [$origin]); $e->enablePasskeys($pk); $c->t += 1000;
$pid = acct($e, $s, 'pk@x.test'); $pid2 = acct($e, $s, 'pk2@x.test'); $ses = $e->login('pk@x.test', 'senha-longa-123', []);
$po = json_decode($e->passkeyBegin($ses['session'])['options'], true);
ck('passkey: credencial descobrível e verificação do usuário obrigatórias', ($po['authenticatorSelection']['residentKey'] ?? '') === 'required' && ($po['authenticatorSelection']['userVerification'] ?? '') === 'required');
$auN = new Authn($rp, $origin); $auN->uv = false; ck('passkey: inscrição sem verificação do usuário é recusada', !$e->passkeyComplete($ses['session'], ['credential' => $auN->create($po)]));
$c->t += 700; ck('passkey: sessão sem autenticação recente não inscreve', $e->passkeyBegin($ses['session']) === null);
$ses = $e->login('pk@x.test', 'senha-longa-123', []); $po = json_decode($e->passkeyBegin($ses['session'])['options'], true); $auP = new Authn($rp, $origin);
ck('passkey: inscrição válida', $e->passkeyComplete($ses['session'], ['credential' => $auP->create($po), 'label' => 'Notebook']) && count($e->passkeysOf($pid)) === 1);
ck('passkey não conta como segundo fator no login por senha', ($l = $e->login('pk@x.test', 'senha-longa-123', []))['ok'] && empty($l['mfa']) && $e->mfa()->enabledTypes($pid) === []);
$lo = $e->passkeyLoginOptions(['ip' => '1.1.1.1']); $lopt = json_decode($lo['options'], true); ck('login sem usuário: sem allowCredentials e UV obrigatória', ($lopt['allowCredentials'] ?? []) === [] && ($lopt['userVerification'] ?? '') === 'required');
$a1 = $auP->get($lopt, $pid); $r1 = $e->passkeyLogin($lo['ceremony'], $a1, ['ip' => '1.1.1.1']); ck('login sem senha abre sessão (amr passkey)', $r1['ok'] && $s->find('sessions', ['hash' => hash('sha256', $r1['session'])])['amr'] === 'passkey' && $e->authenticate($r1['session']) === $pid);
ck('replay da mesma asserção é recusado', !$e->passkeyLogin($lo['ceremony'], $a1, [])['ok']);
$lo = $e->passkeyLoginOptions([]); $lopt = json_decode($lo['options'], true); ck('assinatura adulterada recusada', !$e->passkeyLogin($lo['ceremony'], $auP->get($lopt, $pid, true), [])['ok']);
$lo = $e->passkeyLoginOptions([]); $lopt = json_decode($lo['options'], true); $auP->uv = false; ck('asserção sem verificação do usuário é recusada', !$e->passkeyLogin($lo['ceremony'], $auP->get($lopt, $pid), [])['ok']); $auP->uv = true;
$lo = $e->passkeyLoginOptions([]); $lopt = json_decode($lo['options'], true); ck('userHandle de outra conta com a credencial desta é recusado', !$e->passkeyLogin($lo['ceremony'], $auP->get($lopt, $pid2), [])['ok']);
$lo = $e->passkeyLoginOptions([]); $lopt = json_decode($lo['options'], true); ck('contador regressivo recusado', !$e->passkeyLogin($lo['ceremony'], $auP->get($lopt, $pid, false, 1), [])['ok']);
$lo = $e->passkeyLoginOptions([]); $lopt = json_decode($lo['options'], true); $c->t += 400; ck('desafio expira em 5 min', !$e->passkeyLogin($lo['ceremony'], $auP->get($lopt, $pid), [])['ok']);
$lo = $e->passkeyLoginOptions([]); $lopt = json_decode($lo['options'], true); $s->update('accounts', ['id' => $pid], ['status' => 'suspended']); ck('conta suspensa não entra por passkey', !$e->passkeyLogin($lo['ceremony'], $auP->get($lopt, $pid), [])['ok']); $s->update('accounts', ['id' => $pid], ['status' => 'active']);
$lo = $e->passkeyLoginOptions([]); $lopt = json_decode($lo['options'], true); $s->update('accounts', ['id' => $pid], ['authority' => 'wordpress']); ck('conta sob autoridade do WordPress não entra por passkey', !$e->passkeyLogin($lo['ceremony'], $auP->get($lopt, $pid), [])['ok']); $s->update('accounts', ['id' => $pid], ['authority' => 'engine']);
$lo = $e->passkeyLoginOptions([]); $lopt = json_decode($lo['options'], true); ck('credencial de segundo fator (webauthn) NÃO serve para login sem senha', !$e->passkeyLogin($lo['ceremony'], $au->get($lopt, $id), [])['ok']);
$lo = $e->passkeyLoginOptions([]); $lopt = json_decode($lo['options'], true); ck('depois de reativar, a passkey volta a funcionar', $e->passkeyLogin($lo['ceremony'], $auP->get($lopt, $pid, false, 50), [])['ok']);
$ses3 = $e->login('pk@x.test', 'senha-longa-123', []); $row3 = (string)$s->find('sessions', ['hash' => hash('sha256', $ses3['session'])])['id']; $c->t += 700; $s->update('sessions', ['id' => $row3], ['seen_at' => $c->t]);
$lo = $e->passkeyLoginOptions([]); $lopt = json_decode($lo['options'], true); ck('reautenticação por passkey exige a passkey da MESMA conta', !$e->reauthenticatePasskey($row3, $lo['ceremony'], $auP->get($lopt, $pid2), []));
$lo = $e->passkeyLoginOptions([]); $lopt = json_decode($lo['options'], true); ck('reautenticação por passkey libera a sessão', $e->reauthenticatePasskey($row3, $lo['ceremony'], $auP->get($lopt, $pid, false, 60), []));
ck('depois da reautenticação por passkey a sessão volta a ser recente', $e->beginFactor(new \MundoMasculino\Identity\SessionRef($row3), 'recovery') !== null);
$fresh = $e->login('pk@x.test', 'senha-longa-123', []); $pkid = $e->passkeysOf($pid)[0]['id']; ck('remover a passkey exige sessão recente e funciona', $e->removeFactor($fresh['session'], $pkid, []) && $e->passkeysOf($pid) === []);
echo $fail ? "$fail de $n falharam\n" : "OK $n verificações de WebAuthn\n"; exit($fail ? 1 : 0);
