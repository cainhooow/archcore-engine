<?php
declare(strict_types=1);
/* Fatores reais: TOTP (otphp) e Google OIDC (php-jwt) com chaves e JWKS gerados no teste. Sem rede. */
require __DIR__ . '/bootstrap.php';
use MundoMasculino\Identity\{Engine,MemoryStore,Clock,Mailer,Scheduler,SecretBox};
use MundoMasculino\Identity\Factors\TotpFactor;
use MundoMasculino\Identity\Providers\GoogleOidc;
use Firebase\JWT\JWT;
use OTPHP\TOTP;
final class C implements Clock { public int $t = 1800000010; public function now(): int { return $this->t; } }
final class M implements Mailer { public function send(string $to, string $t, array $v): void {} } final class Q implements Scheduler { public function defer(callable $f): void { $f(); } }
$fail = 0; $n = 0; function ck(string $m, bool $ok): void { global $fail, $n; $n++; if (!$ok) { $fail++; echo "FAIL $m\n"; } }
/* ---- TOTP */
$c = new C(); $s = getenv('MMID_DSN') ? (function () { $st = new \MundoMasculino\Identity\PdoStore(mmid_pdo()); $st->install(); return $st; })() : new MemoryStore(); $e = new Engine($s, $c, new M(), new Q(), 'segredo-de-teste'); $totp = new TotpFactor($s, $c, $e->box()); $e->mfa()->register($totp);
$e->register('t@x.test', 'senha-longa-123', []); $a = $s->find('accounts', ['email' => 't@x.test']); $s->update('accounts', ['id' => $a['id']], ['email_verified_at' => 1]); $id = (string)$a['id'];
$en = $totp->beginEnrollment($id); $code = fn(int $t) => TOTP::createFromSecret($en['secret'])->at($t);
ck('URI de provisionamento otpauth', str_starts_with($en['uri'], 'otpauth://totp/') && str_contains($en['uri'], 'issuer=Mundo'));
ck('semente cifrada em repouso', !str_contains(json_encode($s->all('factors', ['account_id' => $id])), $en['secret']));
ck('fator pendente não vale nem exige MFA no login', !$totp->verify($id, ['code' => $code($c->t)]) && $e->login('t@x.test', 'senha-longa-123', [])['ok']);
ck('código errado não confirma', !$totp->completeEnrollment($id, ['code' => '000000']));
ck('código certo confirma a inscrição', $totp->completeEnrollment($id, ['code' => $code($c->t)]));
$r = $e->login('t@x.test', 'senha-longa-123', []); ck('login passa a exigir o segundo fator', !empty($r['mfa']) && $r['factors'] === ['totp']);
ck('o código usado na inscrição não vale de novo (replay)', !$e->completeMfa($r['challenge'], 'totp', ['code' => $code($c->t)])['ok']);
$c->t += 30; $ok = $e->completeMfa($r['challenge'], 'totp', ['code' => $code($c->t)]); ck('próximo passo é aceito e abre sessão', $ok['ok']);
$r = $e->login('t@x.test', 'senha-longa-123', []); ck('mesmo código não vale em outro desafio', !$e->completeMfa($r['challenge'], 'totp', ['code' => $code($c->t)])['ok']);
$c->t += 60; ck('código de 2 passos atrás (fora da tolerância) é recusado', !$totp->verify($id, ['code' => $code($c->t - 120)]));
ck('formato inválido é recusado', !$totp->verify($id, ['code' => 'abcdef']) && !$totp->verify($id, ['code' => '12345']));
ck('tolerância de 1 passo aceita relógio levemente atrasado, uma vez', $totp->verify($id, ['code' => $code($c->t - 30)]) && !$totp->verify($id, ['code' => $code($c->t - 30)]));
/* ---- Google OIDC */
$k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048, 'config' => __DIR__ . '/openssl-min.cnf']); openssl_pkey_export($k, $priv, null, ['config' => __DIR__ . '/openssl-min.cnf']); $d = openssl_pkey_get_details($k);
$b64 = fn(string $x) => rtrim(strtr(base64_encode($x), '+/', '-_'), '='); $jwks = ['keys' => [['kty' => 'RSA', 'kid' => 'k1', 'use' => 'sig', 'alg' => 'RS256', 'n' => $b64($d['rsa']['n']), 'e' => $b64($d['rsa']['e'])]]];
$cc = new C(); $now = $cc->t; $claims = fn(array $o = []) => $o + ['iss' => 'https://accounts.google.com', 'aud' => 'cid', 'sub' => '1234', 'email' => 'g@x.test', 'email_verified' => true, 'nonce' => 'n1', 'iat' => $now - 10, 'exp' => $now + 600];
$tokenResp = null; $http = function (string $url, ?array $post) use (&$tokenResp, $jwks) { return $post === null ? $jwks : $tokenResp; };
$g = new GoogleOidc('cid', 'csec', 'segredo-de-teste', $http, $cc); $sign = fn(array $c, string $kid = 'k1') => JWT::encode($c, $priv, 'RS256', $kid);
$u = $g->authorizationUrl('st1', 'n1', 'https://loja.test/cb'); parse_str((string)parse_url($u, PHP_URL_QUERY), $q);
ck('URL com PKCE S256, state e nonce', $q['code_challenge_method'] === 'S256' && $q['state'] === 'st1' && $q['nonce'] === 'n1' && $q['response_type'] === 'code' && $q['code_challenge'] === $b64(hash('sha256', $g->verifier('st1'), true)));
$tokenResp = ['id_token' => $sign($claims())]; $x = $g->exchange('code', 'n1', 'https://loja.test/cb', 'st1'); ck('token válido devolve subject, e-mail e verificação', $x === ['subject' => '1234', 'email' => 'g@x.test', 'email_verified' => true]);
$bad = function (string $name, array $c, ?string $tok = null) use ($g, $sign, &$tokenResp) { $tokenResp = ['id_token' => $tok ?? $sign($c)]; try { $g->exchange('c', 'n1', 'https://loja.test/cb', 'st1'); ck($name, false); } catch (\Throwable) { ck($name, true); } };
$bad('audiência errada é recusada', $claims(['aud' => 'outro'])); $bad('emissor errado é recusado', $claims(['iss' => 'https://evil.test'])); $bad('token expirado é recusado', $claims(['exp' => $now - 3600, 'iat' => $now - 4000]));
$bad('nonce diferente é recusado', $claims(['nonce' => 'outro'])); $bad('kid desconhecido é recusado', $claims(), $sign($claims(), 'zz'));
$bad('algoritmo HS256 com a chave pública como segredo é recusado', [], JWT::encode($claims(), $jwks['keys'][0]['n'], 'HS256', 'k1'));
$bad('token sem assinatura (alg none) é recusado', [], $b64('{"alg":"none","typ":"JWT"}') . '.' . $b64(json_encode($claims())) . '.');
$bad('sem sub/e-mail é recusado', $claims(['sub' => '']));
$tokenResp = ['id_token' => $sign($claims(['email_verified' => 'true']))]; ck('email_verified como texto não conta como verificado', $g->exchange('c', 'n1', 'https://loja.test/cb', 'st1')['email_verified'] === false);
$bad('aud múltipla sem azp igual ao client é recusada', $claims(['aud' => ['cid', 'outro']])); $tokenResp = ['id_token' => $sign($claims(['aud' => ['cid', 'outro'], 'azp' => 'cid']))]; ck('aud múltipla com azp correto passa', $g->exchange('c', 'n1', 'https://loja.test/cb', 'st1')['subject'] === '1234');
$hits = 0; $store = []; $http2 = function (string $u, ?array $p) use (&$hits, $jwks, &$tokenResp) { if ($p === null) $hits++; return $p === null ? $jwks : $tokenResp; }; $cache = function (string $k, ?array $v = null) use (&$store) { if ($v !== null) $store[$k] = $v; return $store[$k] ?? null; };
$g2 = new GoogleOidc('cid', 'csec', 'segredo-de-teste', $http2, $cc, $cache); $g2->claims($sign($claims()), 'n1'); $g2->claims($sign($claims()), 'n1'); ck('JWKS vem do cache na segunda validação', $hits === 1);
$e->enableProvider($g); $cl = $g->claims($sign($claims(['sub' => 'g-9', 'email' => 'novo@x.test'])), 'n1'); $lg = $e->loginExternal('google', $cl, []); ck('integra com o motor: conta criada e sessão aberta', $lg['ok'] && $s->find('accounts', ['email' => 'novo@x.test']) !== null);
echo $fail ? "$fail de $n falharam\n" : "OK $n verificações de fatores\n"; exit($fail ? 1 : 0);
