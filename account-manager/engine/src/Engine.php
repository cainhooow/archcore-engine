<?php
declare(strict_types=1);
namespace MundoMasculino\Identity;
/** Domínio de identidade e ciclo de vida de contas. Puro: recebe portas (Store, Clock, Mailer, Scheduler) e não conhece WordPress. */
final class Engine {
    public const MFA_PER_HOUR = 10; public const FRESH_AUTH = 600;
    public const TOKEN_TTL = ['verify_email' => 86400, 'recover' => 3600];
    public const SESSION_IDLE = 1209600; public const SESSION_ABSOLUTE = 2592000;
    private Passwords $pw; private RateLimiter $rl; private string $dummy; private Mfa $mfa; private ProfileSchema $schema; private SecretBox $box; /** @var array<string,ExternalIdentityProvider> */ private array $idp = [];
    public function __construct(private Store $s, private Clock $c, private Mailer $m, private Scheduler $q, private string $secret) { $this->pw = new Passwords(); $this->rl = new RateLimiter($s, $c, $secret); $this->dummy = $this->pw->hash(bin2hex(random_bytes(8))); $this->mfa = new Mfa($s, $c, $secret); $this->schema = ProfileSchema::defaults(); $this->box = new SecretBox($secret); }
    /** @var (callable(string,?string):void)|null chamado com (accountId, linhaDaSessão|null=todas) quando sessões são revogadas */ private $onRevoke = null;
    public function setRevocationListener(callable $f): void { $this->onRevoke = $f; }
    private function revoked(string $accountId, ?string $rowId): void { if ($this->onRevoke) ($this->onRevoke)($accountId, $rowId); }
    public function mfa(): Mfa { return $this->mfa; }
    public function box(): SecretBox { return $this->box; }
    public function setProfileSchema(ProfileSchema $p): void { $this->schema = $p; }
    /** Provedores externos ficam desligados até serem registrados (configurados) explicitamente. */
    private ?\MundoMasculino\Identity\Factors\PasskeyLogin $pk = null;
    public function enablePasskeys(\MundoMasculino\Identity\Factors\PasskeyLogin $p): void { $this->pk = $p; }
    public function passkeysEnabled(): bool { return $this->pk !== null; }
    /** @return list<array{id:string,label:string}> */ public function passkeysOf(string $accountId): array { return array_values(array_map(fn($f) => ['id' => (string)$f['id'], 'label' => (string)$f['label']], array_filter($this->s->all('factors', ['account_id' => $accountId, 'type' => 'passkey']), fn($f) => $f['enabled_at'] !== null))); }
    public function passkeyBegin(string|SessionRef $sid): ?array { $f = $this->freshAccount($sid); if (!$f || !$this->pk) return null; $a = $this->s->find('accounts', ['id' => $f['account']]); if (!$a || ($a['authority'] ?? '') !== 'engine') return null; $this->audit('passkey.enroll_started', $f['account']); return $this->pk->beginEnrollment($f['account']); }
    public function passkeyComplete(string|SessionRef $sid, array $response, array $ctx = []): bool { $f = $this->freshAccount($sid); if (!$f || !$this->pk || !$this->pk->completeEnrollment($f['account'], $response)) return false; $a = $this->s->find('accounts', ['id' => $f['account']]); $this->q->defer(fn() => $this->m->send((string)$a['email'], 'passkey_added', [])); $this->audit('passkey.enrolled', $f['account'], $ctx); return true; }
    /** Opções de login sem senha (limitadas por IP). */
    public function passkeyLoginOptions(array $ctx = []): ?array { if (!$this->pk || !$this->ipHit('pk-opts', $ctx, 60)) return null; return $this->pk->loginOptions(); }
    /** Login sem senha: a passkey (posse + verificação do usuário) basta; conta suspensa/em sombra/inexistente falha com a mesma resposta. */
    public function passkeyLogin(string $ceremony, string $credentialJson, array $ctx = []): array {
        $fail = ['ok' => false, 'error' => 'Não foi possível entrar com a chave de acesso.'];
        if (!$this->pk || !$this->ipHit('pk-login', $ctx, 30)) return $fail;
        $id = $this->pk->verifyLogin($ceremony, $credentialJson); if ($id === null) { $this->audit('passkey.failed', null, $ctx); return $fail; }
        $a = $this->s->find('accounts', ['id' => $id]); if (!$a || $a['status'] !== 'active' || ($a['authority'] ?? 'engine') !== 'engine') return $fail;
        return $this->startSession($id, 'passkey', $ctx);
    }
    /** @var (callable():list<string>)|null métodos ligados agora na loja (provedores e 'passkey'); sem isso, vale o que foi registrado neste motor */ private $offered = null;
    public function setOfferedMethods(callable $f): void { $this->offered = $f; }
    /** Formas de entrar que continuariam funcionando: senha, outro provedor LIGADO ou chave de acesso LIGADA. */
    private function usableMethods(string $acc, ?string $withoutProvider = null, ?string $withoutFactor = null): int {
        $on = $this->offered ? ($this->offered)() : array_merge(array_keys($this->idp), $this->pk ? ['passkey'] : []);
        $n = $this->s->find('credentials', ['account_id' => $acc]) ? 1 : 0;
        foreach ($this->s->all('links', ['account_id' => $acc]) as $l) if ($l['provider'] !== 'wordpress' && $l['provider'] !== $withoutProvider && in_array($l['provider'], $on, true)) $n++;
        if (in_array('passkey', $on, true)) foreach ($this->s->all('factors', ['account_id' => $acc, 'type' => 'passkey']) as $f) if ($f['id'] !== $withoutFactor && $f['enabled_at'] !== null) $n++;
        return $n;
    }
    /** Duas remoções ao mesmo tempo não podem passar ambas pela conferência. */
    private function withMethodLock(string $acc, callable $f): bool {
        $key = ['hash' => hash('sha256', 'methods:' . $acc)]; $old = $this->s->find('tokens', $key);
        /* Só a linha vencida que foi VISTA é apagada: se outro já a trocou, o dono novo fica. */
        if ($old && (int)$old['expires_at'] < $this->c->now()) $this->s->delete('tokens', $key + ['expires_at' => $old['expires_at'], 'used_at' => $old['used_at']]);
        $owner = random_int(1, PHP_INT_MAX);
        try { $this->s->insert('tokens', $key + ['type' => 'lock', 'account_id' => $acc, 'expires_at' => $this->c->now() + 300, 'used_at' => $owner]); } catch (UniqueViolation) { return false; }
        try { return $f(); } finally { $this->s->delete('tokens', $key + ['used_at' => $owner]); /* libera só a própria trava */ }
    }
    public function enableProvider(ExternalIdentityProvider $p): void { $this->idp[$p->name()] = $p; }
    public static function uuid(): string { $b = random_bytes(16); $b[6] = chr((ord($b[6]) & 0x0f) | 0x40); $b[8] = chr((ord($b[8]) & 0x3f) | 0x80); return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4)); }
    public static function email(string $e): string { return strtolower(trim($e)); }
    /** Sem IP confiável não há balde por IP (evita um único balde para todos os clientes); o limite por identidade continua valendo. */
    private function ipHit(string $scope, array $ctx, int $max): bool { $ip = (string)($ctx['ip'] ?? ''); return $ip === '' ? true : $this->rl->hit($scope, $ip, $max); }
    private function ctx(array $ctx): string { return hash_hmac('sha256', (string)($ctx['ip'] ?? ''), $this->secret); }
    public function audit(string $event, ?string $accountId, array $ctx = [], array $data = []): void {
        $this->s->insert('audit', ['id' => self::uuid(), 'account_id' => $accountId, 'event' => $event, 'ip_hash' => $this->ctx($ctx), 'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'at' => $this->c->now()]);
    }
    /** @return list<array<string,mixed>> */ public function auditFor(string $accountId): array { return $this->s->all('audit', ['account_id' => $accountId]); }
    private function token(string $type, string $accountId): string {
        $raw = bin2hex(random_bytes(32));
        $this->s->insert('tokens', ['hash' => hash('sha256', $raw), 'type' => $type, 'account_id' => $accountId, 'expires_at' => $this->c->now() + self::TOKEN_TTL[$type], 'used_at' => null]);
        return $raw;
    }
    /** Consome o token uma única vez (comparação em tempo constante sobre o hash). */
    private function consume(string $type, string $raw): ?string {
        if (!preg_match('/^[a-f0-9]{64}$/', $raw)) return null;
        $row = $this->s->find('tokens', ['hash' => hash('sha256', $raw)]);
        if (!$row || !hash_equals((string)$row['type'], $type) || $row['used_at'] !== null || (int)$row['expires_at'] < $this->c->now()) return null;
        return $this->s->update('tokens', ['hash' => $row['hash'], 'used_at' => null], ['used_at' => $this->c->now()]) === 1 ? (string)$row['account_id'] : null;
    }
    public function policyError(string $password): ?string { return strlen($password) < 10 ? 'A senha precisa ter pelo menos 10 caracteres.' : (strlen($password) > 4096 ? 'Senha longa demais.' : null); }
    /** Resposta pública sempre igual; quem já tem conta recebe um aviso por e-mail em vez de um segundo cadastro. */
    public function register(string $email, string $password, array $profile, array $ctx = []): array {
        $email = self::email($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'E-mail inválido.'];
        if ($e = $this->policyError($password)) return ['ok' => false, 'error' => $e];
        if (!$this->rl->hit('register', $email, 3) || !$this->ipHit('register-ip', $ctx, 60)) return ['ok' => false, 'error' => 'Muitas tentativas. Aguarde alguns minutos.'];
        $hash = $this->pw->hash($password); /* sempre paga o custo do hash: cadastro novo e duplicado têm o mesmo tempo */
        $ex = $this->s->find('accounts', ['email' => $email]);
        if ($ex) { $this->q->defer(fn() => $this->m->send($email, 'register_existing', [])); $this->audit('register.duplicate', (string)$ex['id'], $ctx); return ['ok' => true, 'status' => 'pending']; }
        $id = self::uuid();
        try { $this->s->insert('accounts', ['id' => $id, 'email' => $email, 'status' => 'active', 'email_verified_at' => null, 'roles' => 'customer', 'profile' => json_encode($profile, JSON_UNESCAPED_UNICODE), 'created_at' => $this->c->now(), 'authority' => 'engine', 'batch' => null, 'pending_deletion_at' => null, 'email_trust' => 'verified']); }
        catch (UniqueViolation) { $this->q->defer(fn() => $this->m->send($email, 'register_existing', [])); return ['ok' => true, 'status' => 'pending']; } /* cadastro concorrente: perdeu a corrida, mesma resposta */
        $this->s->insert('credentials', ['account_id' => $id, 'hash' => $hash, 'legacy_hash' => null, 'updated_at' => $this->c->now()]);
        $t = $this->token('verify_email', $id); $this->q->defer(fn() => $this->m->send($email, 'verify_email', ['token' => $t]));
        $this->audit('register', $id, $ctx);
        return ['ok' => true, 'status' => 'pending'];
    }
    public function verifyEmail(string $raw, array $ctx = []): bool {
        $id = $this->consume('verify_email', $raw); if (!$id) return false;
        $this->s->update('accounts', ['id' => $id], ['email_verified_at' => $this->c->now(), 'email_trust' => 'verified']); $this->audit('email.verified', $id, $ctx); return true;
    }
    /** @return array{ok:bool,session?:string,account?:string,error?:string} */
    public function login(string $email, string $password, array $ctx = []): array {
        $email = self::email($email); $fail = ['ok' => false, 'error' => 'E-mail ou senha incorretos.'];
        if (!$this->rl->hit('login', $email, 10) || !$this->ipHit('login-ip', $ctx, 60)) { $this->audit('login.limited', null, $ctx); return ['ok' => false, 'error' => 'Muitas tentativas. Aguarde alguns minutos.']; }
        $a = $this->s->find('accounts', ['email' => $email]); $cr = $a ? $this->s->find('credentials', ['account_id' => $a['id']]) : null;
        $ok = $this->pw->verify($password, $cr ? (string)$cr['hash'] : $this->dummy) && $cr !== null; /* conta inexistente também paga o custo do hash */
        if (!$a || !$cr || !$ok || $a['status'] !== 'active') { $this->audit('login.failed', $a ? (string)$a['id'] : null, $ctx); return $fail; }
        if (($a['authority'] ?? 'engine') !== 'engine') { $this->audit('login.not_authoritative', (string)$a['id'], $ctx); return $fail; } /* antes do cutover quem autentica é o WordPress */
        if ($a['email_verified_at'] === null) return ['ok' => false, 'error' => 'Confirme seu e-mail para entrar.'];
        if ($this->pw->needsRehash((string)$cr['hash'])) { $this->s->update('credentials', ['account_id' => $a['id']], ['hash' => $this->pw->hash($password), 'updated_at' => $this->c->now()]); $this->audit('password.rehashed', (string)$a['id'], $ctx); }
        if ($types = $this->mfa->enabledTypes((string)$a['id'])) return ['ok' => false, 'mfa' => true, 'challenge' => $this->mfa->openChallenge((string)$a['id']), 'factors' => $types];
        return $this->startSession((string)$a['id'], 'pwd', $ctx);
    }
    private function startSession(string $accountId, string $amr, array $ctx, ?int $authAt = null, ?int $expiresAt = null): array {
        $sid = bin2hex(random_bytes(32)); $n = $this->c->now();
        $this->s->insert('sessions', ['id' => self::uuid(), 'hash' => hash('sha256', $sid), 'account_id' => $accountId, 'created_at' => $n, 'seen_at' => $n, 'auth_at' => $authAt ?? $n, 'expires_at' => $expiresAt ?? $n + self::SESSION_ABSOLUTE, 'ua' => substr((string)($ctx['ua'] ?? ''), 0, 200), 'amr' => $amr, 'revoked_at' => null]);
        $this->audit('login', $accountId, $ctx, ['amr' => $amr]);
        return ['ok' => true, 'session' => $sid, 'account' => $accountId];
    }
    /** Segundo passo do login: desafio de uso único com limite de tentativas; o código de recuperação também é aceito. */
    public function completeMfa(string $challenge, string $type, array $response, array $ctx = []): array {
        $fail = ['ok' => false, 'error' => 'Código inválido ou expirado.']; $ch = $this->mfa->peek($challenge); if (!$ch) return $fail;
        $id0 = (string)$ch['account_id']; $nAcc = $this->rl->count('mfa-acct', $id0, 3600);
        if ($nAcc > self::MFA_PER_HOUR) { if ($nAcc === self::MFA_PER_HOUR + 1) { $acc = $this->s->find('accounts', ['id' => $id0]); $this->q->defer(fn() => $this->m->send((string)$acc['email'], 'mfa_locked', [])); $this->audit('mfa.account_locked', $id0, $ctx); } return $fail; }
        if (!$this->rl->hit('mfa', substr($challenge, 0, 16), Mfa::MAX_ATTEMPTS)) { $this->mfa->close($challenge); $this->audit('mfa.locked', (string)$ch['account_id'], $ctx); return $fail; }
        $f = $this->mfa->factor($type); $id = (string)$ch['account_id'];
        if (!$f || ($type !== 'recovery' && !in_array($type, $this->mfa->enabledTypes($id), true)) || !$f->verify($id, $response)) { $this->audit('mfa.failed', $id, $ctx, ['type' => $type]); return $fail; }
        if (!$this->mfa->close($challenge)) return $fail; /* consumo atômico: um desafio, uma sessão */
        $this->audit('mfa.ok', $id, $ctx, ['type' => $type]); return $this->startSession($id, 'pwd+' . $type, $ctx);
    }
    /** Sessão que provou a identidade há pouco (senha/MFA): exigida para inscrever, trocar ou remover fatores. A rotação NÃO renova esse relógio. */
    /** `$sid` é o segredo da sessão (string vinda do cliente) ou um SessionRef, que só código confiável (o conector, depois de validar o cookie do WordPress) consegue criar. Uma string NUNCA vira SessionRef. */
    private function freshAccount(string|SessionRef $sid): ?array {
        if ($sid instanceof SessionRef) { $r = $this->s->find('sessions', ['id' => $sid->rowId]); $acc = $r && $this->sessionActive((string)$r['id']) ? (string)$r['account_id'] : null; }
        else { $r = $this->s->find('sessions', ['hash' => hash('sha256', $sid)]); $acc = $this->authenticate($sid); }
        return $r && $acc && $this->c->now() - (int)($r['auth_at'] ?? 0) <= self::FRESH_AUTH ? ['row' => $r, 'account' => $acc] : null;
    }
    /** Reautenticação com a senha (eleva auth_at da sessão atual); devolve false se a senha não confere ou a conta não está sob autoridade do motor. */
    public function reauthenticate(string $rowId, string $password, array $ctx = []): bool {
        $r = $this->s->find('sessions', ['id' => $rowId]); if (!$r || !$this->sessionActive($rowId)) return false;
        $a = $this->s->find('accounts', ['id' => $r['account_id']]); $c = $this->s->find('credentials', ['account_id' => $r['account_id']]);
        if (!$a || !$c || $a['authority'] !== 'engine' || !$this->rl->hit('reauth', (string)$r['account_id'], 10) || !$this->pw->verify($password, (string)$c['hash'])) return false;
        $this->s->update('sessions', ['id' => $rowId], ['auth_at' => $this->c->now()]); $this->audit('session.reauth', (string)$r['account_id'], $ctx); return true;
    }
    public function isFresh(string $rowId): bool { $r = $this->s->find('sessions', ['id' => $rowId]); return $r && $this->sessionActive($rowId) && $this->c->now() - (int)($r['auth_at'] ?? 0) <= self::FRESH_AUTH; }
    /** Reautenticação por provedor externo (conta sem senha): o `sub` precisa estar vinculado à conta DESTA sessão. */
    public function reauthenticateExternal(string $rowId, string $provider, array $claims, array $ctx = []): bool {
        $r = $this->s->find('sessions', ['id' => $rowId]); if (!$r || !$this->sessionActive($rowId) || !isset($this->idp[$provider]) || !$claims['email_verified']) return false;
        $a = $this->s->find('accounts', ['id' => $r['account_id']]); if (!$a || ($a['authority'] ?? '') !== 'engine' || $this->linkedAccount($provider, (string)$claims['subject']) !== (string)$r['account_id']) return false;
        $this->s->update('sessions', ['id' => $rowId], ['auth_at' => $this->c->now()]); $this->audit('session.reauth', (string)$r['account_id'], $ctx, ['via' => $provider]); return true;
    }
    /** Reautenticação com passkey (conta sem senha): a asserção precisa ser de uma passkey da conta desta sessão. */
    public function reauthenticatePasskey(string $rowId, string $ceremony, string $credentialJson, array $ctx = []): bool {
        $r = $this->s->find('sessions', ['id' => $rowId]); if (!$this->pk || !$r || !$this->sessionActive($rowId) || !$this->ipHit('pk-login', $ctx, 30)) return false;
        $id = $this->pk->verifyLogin($ceremony, $credentialJson); if ($id === null || $id !== (string)$r['account_id']) return false;
        $this->s->update('sessions', ['id' => $rowId], ['auth_at' => $this->c->now()]); $this->audit('session.reauth', $id, $ctx, ['via' => 'passkey']); return true;
    }
    /** Sessão do cliente aberta por contexto confiável do conector (cadastro/compra que acabou de criar a conta). Só contas sob autoridade do motor. */
    public function openTrustedSession(string $accountId, string $amr, array $ctx = []): ?array {
        $a = $this->s->find('accounts', ['id' => $accountId]); if (!$a || $a['status'] !== 'active' || ($a['authority'] ?? '') !== 'engine') return null;
        return $this->startSession($accountId, $amr, $ctx);
    }
    /** O WordPress gravou um novo hash de senha (conta do Woo, redefinição, ArchPanel). O hash do WordPress vira a credencial legada (verificada e regravada em argon2id no próximo login) e as OUTRAS sessões caem. */
    public function adoptAuthorityHash(string $accountId, string $wpHash, ?string $keepRow = null): void {
        if (!str_starts_with($wpHash, '$wp$') && !str_starts_with($wpHash, '$P$') && !str_starts_with($wpHash, '$2y$')) return;
        $c = $this->s->find('credentials', ['account_id' => $accountId]); if (!$c || (string)$c['legacy_hash'] === $wpHash) return; /* nada mudou; conta sem senha no motor (Google/passkey) nunca ganha credencial nem perde sessões por salvar o perfil */
        $this->s->update('credentials', ['account_id' => $accountId], ['hash' => $wpHash, 'legacy_hash' => $wpHash, 'updated_at' => $this->c->now()]);
        foreach ($this->s->all('sessions', ['account_id' => $accountId, 'revoked_at' => null]) as $o) if ($o['id'] !== $keepRow) { $this->s->update('sessions', ['id' => $o['id']], ['revoked_at' => $this->c->now()]); $this->revoked($accountId, (string)$o['id']); }
        $this->audit('password.synced', $accountId);
    }
    /** O e-mail foi alterado pelo WordPress (Woo "Detalhes da conta"). O novo endereço entra como herdado (não verificado pelo motor). */
    public function changeEmailFromAuthority(string $accountId, string $email): bool {
        $email = self::email($email); if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
        try { $this->s->update('accounts', ['id' => $accountId], ['email' => $email, 'email_trust' => 'legacy']); } catch (UniqueViolation) { $this->audit('email.sync_conflict', $accountId); return false; }
        $this->audit('email.synced', $accountId); return true;
    }
    public function factorsOf(string $accountId): array { return array_values(array_map(fn($f) => ['id' => $f['id'], 'type' => $f['type'], 'label' => $f['label']], array_filter($this->s->all('factors', ['account_id' => $accountId]), fn($f) => $f['enabled_at'] !== null && $f['type'] !== 'passkey' && $f['type'] !== 'recovery' && !str_starts_with((string)$f['type'], 'wa_')))); }
    /** Inscrição de fator (TOTP, passkey, códigos de recuperação) só com autenticação recente. @return array<string,mixed>|null */
    public function beginFactor(string|SessionRef $sid, string $type): ?array { $f = $this->freshAccount($sid); $fac = $this->mfa->factor($type); if (!$f || !$fac) return null; $this->audit('mfa.enroll_started', $f['account'], [], ['type' => $type]); return $fac->beginEnrollment($f['account']); }
    public function completeFactor(string|SessionRef $sid, string $type, array $response): bool {
        $f = $this->freshAccount($sid); $fac = $this->mfa->factor($type); if (!$f || !$fac || !$fac->completeEnrollment($f['account'], $response)) return false;
        $this->audit('mfa.enrolled', $f['account'], [], ['type' => $type]); return true;
    }
    public function regenerateRecoveryCodes(string|SessionRef $sid): ?array { $f = $this->freshAccount($sid); if (!$f || !$this->mfa->enabledTypes($f['account'])) return null; $this->audit('mfa.recovery_regenerated', $f['account']); return $this->mfa->factor('recovery')->beginEnrollment($f['account'])['codes']; }
    /** Remove um fator exigindo autenticação recente; revoga as outras sessões e avisa por e-mail. */
    public function removeFactor(string|SessionRef $sid, string $factorId, array $ctx = []): bool {
        $f = $this->freshAccount($sid); if (!$f) return false; $acc = $f['account']; $r = $f['row'];
        if (!$this->withMethodLock($acc, function () use ($acc, $factorId, $ctx) {
            $x = $this->s->find('factors', ['id' => $factorId, 'account_id' => $acc]);
            if ($x && $x['type'] === 'passkey' && $this->usableMethods($acc, null, $factorId) < 1) { $this->audit('mfa.remove_refused_last_method', $acc, $ctx); return false; }
            return (bool)$this->s->delete('factors', ['id' => $factorId, 'account_id' => $acc]);
        })) return false;
        if (!$this->mfa->enabledTypes($acc)) $this->s->delete('factors', ['account_id' => $acc, 'type' => 'recovery']);
        foreach ($this->s->all('sessions', ['account_id' => $acc, 'revoked_at' => null]) as $o) if ($o['id'] !== $r['id']) { $this->s->update('sessions', ['id' => $o['id']], ['revoked_at' => $this->c->now()]); $this->revoked($acc, (string)$o['id']); }
        $a = $this->s->find('accounts', ['id' => $acc]); $this->q->defer(fn() => $this->m->send((string)$a['email'], 'factor_removed', [])); $this->audit('mfa.factor_removed', $acc, $ctx); return true;
    }
    /** Rotação: novo token, o antigo deixa de valer (após troca de senha, MFA ou elevação de privilégio). */
    public function rotateSession(string $sid, array $ctx = []): ?string {
        $r = $this->s->find('sessions', ['hash' => hash('sha256', $sid)]); if (!$r || !$this->authenticate($sid)) return null;
        if ($this->s->update('sessions', ['id' => $r['id'], 'revoked_at' => null], ['revoked_at' => $this->c->now()]) !== 1) return null;
        $n = $this->startSession((string)$r['account_id'], (string)($r['amr'] ?? 'pwd'), $ctx, (int)($r['auth_at'] ?? $r['created_at']), (int)($r['expires_at'] ?? ((int)$r['created_at'] + self::SESSION_ABSOLUTE))); return $n['session'];
    }
    /** Linha da sessão ativa (para o conector ligar a sessão do WordPress). */
    public function sessionRow(string $sid): ?array { return $this->authenticate($sid) ? $this->s->find('sessions', ['hash' => hash('sha256', $sid)]) : null; }
    public function accountRow(string $id): ?array { return $this->s->find('accounts', ['id' => $id]); }
    public function sessionActive(string $rowId): bool { $r = $this->s->find('sessions', ['id' => $rowId]); $n = $this->c->now(); return $r && $r['revoked_at'] === null && $n - (int)$r['seen_at'] <= self::SESSION_IDLE && $n <= (int)$r['expires_at'] && ($a = $this->s->find('accounts', ['id' => $r['account_id']])) && $a['status'] === 'active'; }
    public function authenticate(string $sid): ?string {
        $r = $this->s->find('sessions', ['hash' => hash('sha256', $sid)]); $n = $this->c->now();
        if (!$r || $r['revoked_at'] !== null || $n - (int)$r['seen_at'] > self::SESSION_IDLE || $n > (int)($r['expires_at'] ?? ((int)$r['created_at'] + self::SESSION_ABSOLUTE))) return null;
        $a = $this->s->find('accounts', ['id' => $r['account_id']]); if (!$a || $a['status'] !== 'active') return null;
        $this->s->update('sessions', ['id' => $r['id']], ['seen_at' => $n]); return (string)$r['account_id'];
    }
    /** Conta dona do desafio (sem consumi-lo nem contar tentativa); o conector confere que é a conta do usuário informado. */
    public function mfaChallengeAccount(string $challenge): ?string { $c = $this->mfa->peek($challenge); return $c ? (string)$c['account_id'] : null; }
    /** @return list<array<string,mixed>> */ public function sessions(string $accountId): array { return array_values(array_filter($this->s->all('sessions', ['account_id' => $accountId]), fn($r) => $r['revoked_at'] === null)); }
    public function revoke(string $accountId, string $sessionRowId, array $ctx = []): bool { $n = $this->s->update('sessions', ['id' => $sessionRowId, 'account_id' => $accountId, 'revoked_at' => null], ['revoked_at' => $this->c->now()]); if ($n) { $this->audit('session.revoked', $accountId, $ctx); $this->revoked($accountId, $sessionRowId); } return $n > 0; }
    public function revokeAll(string $accountId, array $ctx = []): int { $n = $this->s->update('sessions', ['account_id' => $accountId, 'revoked_at' => null], ['revoked_at' => $this->c->now()]); $this->audit('session.revoked_all', $accountId, $ctx, ['n' => $n]); $this->revoked($accountId, null); return $n; }
    /** Resposta idêntica para conta existente ou não; o envio é adiado (sem diferença de tempo observável). */
    public function requestRecovery(string $email, array $ctx = []): array {
        $email = self::email($email); $uniform = ['ok' => true];
        if (!$this->rl->hit('recover', $email, 3) || !$this->ipHit('recover-ip', $ctx, 60)) return $uniform;
        $a = $this->s->find('accounts', ['email' => $email]);
        if ($a && $a['status'] === 'active' && ($a['authority'] ?? 'engine') === 'engine') { $id = (string)$a['id']; $this->q->defer(function () use ($email, $id) { $t = $this->token('recover', $id); $this->m->send($email, 'recover', ['token' => $t]); }); $this->audit('recover.requested', $id, $ctx); }
        return $uniform;
    }
    public function resetPassword(string $raw, string $new, array $ctx = []): array {
        if ($e = $this->policyError($new)) return ['ok' => false, 'error' => $e];
        $id = $this->consume('recover', $raw); $acc0 = $id ? $this->s->find('accounts', ['id' => $id]) : null;
        if (!$id || !$acc0 || ($acc0['authority'] ?? 'engine') !== 'engine' || $acc0['status'] !== 'active') return ['ok' => false, 'error' => 'Link inválido, expirado ou já usado.'];
        $cred = ['hash' => $this->pw->hash($new), 'legacy_hash' => null, 'updated_at' => $this->c->now()]; /* senha mudou de verdade: o hash do WordPress deixa de valer para rollback */
        if ($this->s->find('credentials', ['account_id' => $id])) $this->s->update('credentials', ['account_id' => $id], $cred);
        else $this->s->insert('credentials', ['account_id' => $id] + $cred); /* conta criada pelo Google: o link no e-mail é a prova para a primeira senha */
        $this->s->update('accounts', ['id' => $id, 'email_verified_at' => null], ['email_verified_at' => $this->c->now(), 'email_trust' => 'verified']); /* receber o link prova posse do e-mail */
        $this->revokeAll($id, $ctx); $this->audit('password.reset', $id, $ctx); return ['ok' => true];
    }
    /** Importa conta existente preservando o ID do WordPress (vínculo). O hash legado é credencial sensível: nunca vai a log, auditoria ou memória compartilhada. */
    public function importLegacy(string $email, string $legacyHash, string $provider, string $externalId, string $roles = 'customer', array $profile = [], bool $verified = true, string $authority = 'engine', ?string $batch = null): string {
        $id = self::uuid();
        $this->s->insert('accounts', ['id' => $id, 'email' => self::email($email), 'status' => 'active', 'email_verified_at' => $verified ? $this->c->now() : null, 'roles' => $roles, 'profile' => json_encode($profile, JSON_UNESCAPED_UNICODE), 'created_at' => $this->c->now(), 'authority' => $authority, 'batch' => $batch, 'pending_deletion_at' => null, 'email_trust' => 'legacy']);
        $this->s->insert('credentials', ['account_id' => $id, 'hash' => $legacyHash, 'legacy_hash' => $legacyHash, 'updated_at' => $this->c->now()]);
        $this->s->insert('links', ['account_id' => $id, 'provider' => $provider, 'external_id' => $externalId]);
        return $id;
    }
    // ---- perfil, papéis e ciclo de vida
    public function profile(string $accountId): array { $a = $this->s->find('accounts', ['id' => $accountId]); return $a ? (json_decode((string)$a['profile'], true) ?: []) : []; }
    /** @return array{ok:bool,errors?:array<string,string>} */ public function updateProfile(string $accountId, array $patch, array $ctx = []): array {
        $v = $this->schema->validate($patch, true); if (!$v['ok']) return ['ok' => false, 'errors' => $v['errors']];
        $this->s->update('accounts', ['id' => $accountId], ['profile' => json_encode(array_replace($this->profile($accountId), $v['profile']), JSON_UNESCAPED_UNICODE)]); $this->audit('profile.updated', $accountId, $ctx, ['fields' => array_keys($v['profile'])]); return ['ok' => true];
    }
    public function rolesOf(string $accountId): string { $a = $this->s->find('accounts', ['id' => $accountId]); return $a ? (string)$a['roles'] : ''; }
    public function allowed(string $actorId, string $cap): bool { return Permissions::can($this->rolesOf($actorId), $cap); }
    public function assignRole(string $actorId, string $targetId, string $role, array $ctx = []): bool {
        $t = $this->s->find('accounts', ['id' => $targetId]); $a = $this->s->find('accounts', ['id' => $actorId]); if (!$t || !$a || $a['status'] !== 'active') return false;
        if (!Permissions::canAssign((string)$a['roles'], $actorId, (string)$t['roles'], $targetId, $role)) { $this->audit('role.denied', $actorId, $ctx, ['target' => $targetId, 'role' => $role]); return false; }
        $this->s->update('accounts', ['id' => $targetId], ['roles' => $role]); $this->revokeAll($targetId, $ctx); $this->audit('role.assigned', $targetId, $ctx, ['by' => $actorId, 'role' => $role]); return true;
    }
    /** Troca de senha autenticada: exige a senha atual, mantém só a sessão atual (rotacionada) e avisa por e-mail. */
    public function changePassword(string $sid, string $old, string $new, array $ctx = []): ?string {
        $acc = $this->authenticate($sid); if (!$acc || $this->policyError($new) || ($this->s->find('accounts', ['id' => $acc])['authority'] ?? 'engine') !== 'engine') return null; $cr = $this->s->find('credentials', ['account_id' => $acc]);
        if (!$cr || !$this->rl->hit('chpw', $acc, 5) || !$this->pw->verify($old, (string)$cr['hash'])) { $this->audit('password.change_failed', $acc, $ctx); return null; }
        $this->s->update('credentials', ['account_id' => $acc], ['hash' => $this->pw->hash($new), 'legacy_hash' => null, 'updated_at' => $this->c->now()]);
        $this->revokeAll($acc, $ctx); $a = $this->s->find('accounts', ['id' => $acc]); $this->q->defer(fn() => $this->m->send((string)$a['email'], 'password_changed', [])); $this->audit('password.changed', $acc, $ctx);
        $n = $this->startSession($acc, 'pwd', $ctx); return $n['session'];
    }
    /** Ações de operador de confiança (o chamador, o conector, já verificou a capacidade da equipe no WordPress). O motor só registra quem agiu. */
    public function operatorStatus(string $accountId, string $status, string $by): bool {
        if (!in_array($status, ['active', 'suspended'], true) || !($a = $this->s->find('accounts', ['id' => $accountId])) || !in_array($a['status'], ['active', 'suspended'], true)) return false;
        $this->s->update('accounts', ['id' => $accountId], ['status' => $status]); if ($status === 'suspended') $this->revokeAll($accountId);
        $this->audit('account.operator_' . $status, $accountId, [], ['by' => $by]); return true;
    }
    /** Remove todos os segundos fatores (cliente perdeu o autenticador e a recuperação). Revoga sessões e avisa o cliente. */
    public function operatorResetFactors(string $accountId, string $by): int {
        if (!($a = $this->s->find('accounts', ['id' => $accountId]))) return 0;
        $n = $this->s->delete('factors', ['account_id' => $accountId]); $this->revokeAll($accountId); $this->audit('mfa.operator_reset', $accountId, [], ['by' => $by, 'n' => $n]);
        $this->q->defer(fn() => $this->m->send((string)$a['email'], 'factor_removed', [])); return $n;
    }
    public function suspend(string $actorId, string $targetId, array $ctx = []): bool {
        $t = $this->s->find('accounts', ['id' => $targetId]); if (!$t || $actorId === $targetId || !$this->allowed($actorId, 'accounts.suspend') || Permissions::rank($this->rolesOf($actorId)) <= Permissions::rank((string)$t['roles'])) return false;
        $this->s->update('accounts', ['id' => $targetId], ['status' => 'suspended']); $this->revokeAll($targetId, $ctx); $this->audit('account.suspended', $targetId, $ctx, ['by' => $actorId]); return true;
    }
    public function reactivate(string $actorId, string $targetId, array $ctx = []): bool {
        $t = $this->s->find('accounts', ['id' => $targetId]); if (!$t || $t['status'] !== 'suspended' || !$this->allowed($actorId, 'accounts.reactivate')) return false;
        $this->s->update('accounts', ['id' => $targetId], ['status' => 'active']); $this->audit('account.reactivated', $targetId, $ctx, ['by' => $actorId]); return true;
    }
    /** Exclusão com carência: a conta é bloqueada e revogada; a anonimização acontece em purgeDue(). */
    public function requestDeletion(string $accountId, array $ctx = []): bool {
        if (!$this->s->update('accounts', ['id' => $accountId, 'status' => 'active'], ['status' => 'pending_deletion', 'pending_deletion_at' => $this->c->now()])) return false;
        $this->revokeAll($accountId, $ctx); $this->audit('account.deletion_requested', $accountId, $ctx); return true;
    }
    public function cancelDeletion(string $accountId, array $ctx = []): bool { $ok = $this->s->update('accounts', ['id' => $accountId, 'status' => 'pending_deletion'], ['status' => 'active', 'pending_deletion_at' => null]) === 1; if ($ok) $this->audit('account.deletion_cancelled', $accountId, $ctx); return $ok; }
    public const DELETION_GRACE = 1209600;
    /** Exclusão durável em duas fases: claimPurge() (pending_deletion -> purging, atômico: só um processo vence) e finishPurge() (só depois de o trabalho externo terminar).
     *  'erased' é o ÚLTIMO estado: nunca aparece antes de o conector confirmar o trabalho externo (apagadores do WordPress, anonimização do Woo). */
    public function claimPurge(string $accountId): bool { return $this->s->update('accounts', ['id' => $accountId, 'status' => 'pending_deletion'], ['status' => 'purging']) === 1; }
    /** @return list<array<string,mixed>> contas vencidas (carência cumprida) em pending_deletion ou já em purging (retomada) */
    public function purgeCandidates(int $limit = 25): array {
        $out = []; $now = $this->c->now();
        foreach (['purging', 'pending_deletion'] as $st) foreach ($this->s->all('accounts', ['status' => $st]) as $a) {
            if ((int)$a['pending_deletion_at'] + self::DELETION_GRACE > $now) continue;
            $out[] = $a; if (count($out) >= $limit) return $out;
        }
        return $out;
    }
    public function finishPurge(string $accountId, array $ctx = []): bool {
        $a = $this->s->find('accounts', ['id' => $accountId]);
        return $a && $a['status'] === 'purging' && $this->erase($accountId, $ctx, 'purging');
    }
    /** Motor sem trabalho externo (sem WordPress): as duas fases em sequência. */
    public function purgeDue(?callable $external = null): int {
        $n = 0;
        foreach ($this->purgeCandidates() as $a) {
            $id = (string)$a['id'];
            if ($a['status'] === 'pending_deletion' && !$this->claimPurge($id)) continue;
            if ($external !== null && $external($a) !== true) continue;
            if ($this->finishPurge($id, ['by' => 'purge'])) $n++;
        }
        return $n;
    }
    // ---- identidade externa (Google/OIDC): só com provedor habilitado
    /** @param array{subject:string,email:string,email_verified:bool} $claims já verificados pelo provedor */
    public function loginExternal(string $provider, array $claims, array $ctx = []): array {
        $fail = ['ok' => false, 'error' => 'Não foi possível entrar com este provedor.'];
        if (!isset($this->idp[$provider]) || $claims['subject'] === '' || !$claims['email_verified']) return $fail;
        if (!$this->rl->hit('ext-login', hash('sha256', $provider . '|' . $claims['subject']), 20)) return $fail;
        $email = self::email($claims['email']); $id = $this->linkedAccount($provider, $claims['subject']);
        if ($id) { $a = $this->s->find('accounts', ['id' => $id]); }
        else {
            /* NUNCA vincula por e-mail a uma conta existente (qualquer confiança): o vínculo só nasce com sessão recente (linkExternal). Conta nova só se o e-mail está livre. */
            if ($this->s->find('accounts', ['email' => $email])) { $this->audit('external.refused_email_exists', null, $ctx, ['provider' => $provider]); return $fail + ['link_required' => true]; }
            $id = self::uuid(); try { $this->s->insert('accounts', ['id' => $id, 'email' => $email, 'status' => 'active', 'email_verified_at' => $this->c->now(), 'roles' => 'customer', 'profile' => '{}', 'created_at' => $this->c->now(), 'authority' => 'engine', 'batch' => null, 'pending_deletion_at' => null, 'email_trust' => 'verified']); } catch (UniqueViolation) { return $fail + ['link_required' => true]; }
            try { $this->s->insert('links', ['account_id' => $id, 'provider' => $provider, 'external_id' => $claims['subject']]); } catch (UniqueViolation) { $this->s->delete('accounts', ['id' => $id]); return $fail; }
            $a = $this->s->find('accounts', ['id' => $id]); $this->audit('register.external', $id, $ctx, ['provider' => $provider]);
        }
        if (!$a || $a['status'] !== 'active' || ($a['authority'] ?? 'engine') !== 'engine') return $fail;
        $id = (string)$a['id'];
        if ($this->mfa->enabledTypes($id)) return ['ok' => false, 'mfa' => true, 'challenge' => $this->mfa->openChallenge($id), 'factors' => $this->mfa->enabledTypes($id)];
        return $this->startSession($id, 'ext:' . $provider, $ctx);
    }
    /** Desfaz uma conta recém-criada por provedor cuja projeção na loja falhou. Só apaga se não houver usuário da loja nem senha: nada comercial existe. */
    public function discardUnprojected(string $accountId): bool {
        if ($this->s->find('credentials', ['account_id' => $accountId]) || $this->s->find('links', ['account_id' => $accountId, 'provider' => 'wordpress'])) return false;
        $this->revokeAll($accountId);
        foreach ($this->s->all('links', ['account_id' => $accountId]) as $l) $this->s->delete('links', ['account_id' => $accountId, 'provider' => $l['provider']]);
        $this->s->delete('sessions', ['account_id' => $accountId]); return $this->s->delete('accounts', ['id' => $accountId]) === 1;
    }
    /** Vínculo de provedor: exige sessão com autenticação recente (é um novo método de entrada) e conta sob autoridade do motor. Um subject pertence a uma única conta. */
    public function linkExternal(string|SessionRef $sid, string $provider, array $claims, array $ctx = []): bool {
        $f = $this->freshAccount($sid); if (!$f || !isset($this->idp[$provider]) || !$claims['email_verified'] || $claims['subject'] === '') return false;
        $acc = $f['account']; $a = $this->s->find('accounts', ['id' => $acc]); if (!$a || ($a['authority'] ?? '') !== 'engine' || $a['status'] !== 'active') return false;
        if ($this->s->find('links', ['account_id' => $acc, 'provider' => $provider])) return false; /* um vínculo por provedor e conta */
        /* L2: o e-mail do provedor pertence a OUTRA conta local? Recusa (nunca funde nem troca o ID). Não depende de e-mail verificado para recusar. */
        $owner = $this->s->find('accounts', ['email' => self::email((string)$claims['email'])]); if ($owner && $owner['id'] !== $acc) { $this->audit('account.link_refused_email', $acc, $ctx, ['provider' => $provider]); return false; }
        try { $this->s->insert('links', ['account_id' => $acc, 'provider' => $provider, 'external_id' => $claims['subject']]); } catch (UniqueViolation) { return false; }
        $this->q->defer(fn() => $this->m->send((string)$a['email'], 'provider_linked', ['provider' => $provider])); $this->audit('account.linked', $acc, $ctx, ['provider' => $provider]); return true;
    }
    /** Remove o vínculo (autenticação recente). Recusa se for o último método de entrada (senha, outro provedor ou passkey). Avisa por e-mail e derruba as outras sessões. */
    public function unlinkExternal(string|SessionRef $sid, string $provider, array $ctx = []): bool {
        $f = $this->freshAccount($sid); if (!$f) return false; $acc = $f['account'];
        $l = $this->s->find('links', ['account_id' => $acc, 'provider' => $provider]); if (!$l) return false;
        if (!$this->withMethodLock($acc, function () use ($acc, $provider, $ctx) {
            if ($this->usableMethods($acc, $provider) < 1) { $this->audit('account.unlink_refused_last_method', $acc, $ctx, ['provider' => $provider]); return false; }
            return (bool)$this->s->delete('links', ['account_id' => $acc, 'provider' => $provider]);
        })) return false;
        foreach ($this->s->all('sessions', ['account_id' => $acc, 'revoked_at' => null]) as $o) if ($o['id'] !== $f['row']['id'] && str_starts_with((string)$o['amr'], 'ext:' . $provider)) { $this->s->update('sessions', ['id' => $o['id']], ['revoked_at' => $this->c->now()]); $this->revoked($acc, (string)$o['id']); }
        $a = $this->s->find('accounts', ['id' => $acc]); $this->q->defer(fn() => $this->m->send((string)$a['email'], 'provider_unlinked', ['provider' => $provider])); $this->audit('account.unlinked', $acc, $ctx, ['provider' => $provider]); return true;
    }
    /** Provedores vinculados à conta (para a tela de segurança). @return list<string> */
    public function linkedProviders(string $accountId): array { return array_values(array_map(fn($l) => (string)$l['provider'], array_filter($this->s->all('links', ['account_id' => $accountId]), fn($l) => $l['provider'] !== 'wordpress'))); }
    public function linkedAccount(string $provider, string $externalId): ?string { $l = $this->s->find('links', ['provider' => $provider, 'external_id' => $externalId]); return $l ? (string)$l['account_id'] : null; }
    /** Exportação (LGPD): conta, vínculos, fatores (sem segredos), sessões e auditoria. */
    public function export(string $accountId): array {
        $a = $this->s->find('accounts', ['id' => $accountId]); if (!$a) return [];
        return ['account' => $a, 'links' => array_map(fn($l) => ['provider' => $l['provider']], $this->s->all('links', ['account_id' => $accountId])), 'factors' => array_map(fn($f) => ['type' => $f['type'], 'label' => $f['label'], 'created_at' => $f['created_at']], array_filter($this->s->all('factors', ['account_id' => $accountId]), fn($f) => !str_starts_with((string)$f['type'], 'wa_'))), 'audit' => $this->auditFor($accountId), 'sessions' => $this->sessions($accountId)];
    }
    /** Anonimiza: apaga credencial, fatores (inclusive semente TOTP e passkeys) e vínculos de provedores externos. Mantém só o vínculo comercial com o WordPress. */
    public function erase(string $accountId, array $ctx = [], ?string $from = null): bool {
        if (!$this->s->find('accounts', ['id' => $accountId])) return false;
        $this->revokeAll($accountId, $ctx); $this->s->delete('credentials', ['account_id' => $accountId]); $this->s->delete('factors', ['account_id' => $accountId]);
        foreach ($this->s->all('links', ['account_id' => $accountId]) as $l) if ($l['provider'] !== 'wordpress') $this->s->delete('links', ['account_id' => $accountId, 'provider' => $l['provider']]);
        $changed = $this->s->update('accounts', ['id' => $accountId] + ($from === null ? [] : ['status' => $from]), ['email' => 'erased+' . substr($accountId, 0, 8) . '@invalid', 'status' => 'erased', 'profile' => '{}', 'email_verified_at' => null]);
        if ($from !== null && $changed !== 1) return false; /* outra execução concluiu primeiro: um único evento 'erased' */
        $this->audit('account.erased', $accountId, $ctx); return true;
    }
}
