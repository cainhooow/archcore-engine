<?php
declare(strict_types=1);
namespace MundoMasculino\Identity;
/** Códigos de recuperação de uso único: 10 códigos, só o HMAC é guardado, consumo atômico. */
final class RecoveryCodes implements SecondFactor {
    public const COUNT = 10; private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    public function __construct(private Store $s, private Clock $c, private string $secret) {}
    public function type(): string { return 'recovery'; }
    private function mac(string $code): string { return hash_hmac('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code)), $this->secret); }
    /** Gera um novo conjunto (substitui o anterior) e devolve os códigos em claro uma única vez. */
    public function beginEnrollment(string $accountId): array {
        $this->s->delete('factors', ['account_id' => $accountId, 'type' => 'recovery']); $codes = [];
        for ($i = 0; $i < self::COUNT; $i++) { $raw = ''; for ($j = 0; $j < 10; $j++) $raw .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)]; $code = substr($raw, 0, 5) . '-' . substr($raw, 5); $codes[] = $code;
            $this->s->insert('factors', ['id' => Engine::uuid(), 'account_id' => $accountId, 'type' => 'recovery', 'label' => '', 'secret' => $this->mac($code), 'enabled_at' => $this->c->now(), 'last_step' => 0, 'created_at' => $this->c->now(), 'used_at' => null]); }
        return ['codes' => $codes];
    }
    public function completeEnrollment(string $accountId, array $response): bool { return true; }
    public function verify(string $accountId, array $response): bool {
        $code = (string)($response['code'] ?? ''); if (strlen($code) < 8 || strlen($code) > 16) return false;
        return $this->s->update('factors', ['account_id' => $accountId, 'type' => 'recovery', 'secret' => $this->mac($code), 'used_at' => null], ['used_at' => $this->c->now()]) === 1;
    }
    public function remaining(string $accountId): int { return count($this->s->all('factors', ['account_id' => $accountId, 'type' => 'recovery', 'used_at' => null])); }
}
/** Registro de fatores e desafios de MFA. Nenhum fator é exigido por padrão; só vale para quem cadastrou. */
final class Mfa {
    public const CHALLENGE_TTL = 300; public const MAX_ATTEMPTS = 5;
    /** @var array<string,SecondFactor> */ private array $f = [];
    public function __construct(private Store $s, private Clock $c, private string $secret) { $this->register(new RecoveryCodes($s, $c, $secret)); }
    public function register(SecondFactor $f): void { $this->f[$f->type()] = $f; }
    public function factor(string $type): ?SecondFactor { return $this->f[$type] ?? null; }
    /** Tipos ativos da conta (o conjunto de recuperação só conta se houver outro fator primário). */
    public function enabledTypes(string $accountId): array {
        $t = []; foreach ($this->s->all('factors', ['account_id' => $accountId]) as $r) if ($r['enabled_at'] !== null && $r['type'] !== 'recovery' && $r['type'] !== 'passkey') $t[$r['type']] = true; return array_keys($t);
    }
    public function openChallenge(string $accountId): string {
        $raw = bin2hex(random_bytes(32)); $this->s->insert('tokens', ['hash' => hash('sha256', $raw), 'type' => 'mfa_challenge', 'account_id' => $accountId, 'expires_at' => $this->c->now() + self::CHALLENGE_TTL, 'used_at' => null]); return $raw;
    }
    /** @return array<string,mixed>|null */ public function peek(string $raw): ?array {
        if (!preg_match('/^[a-f0-9]{64}$/', $raw)) return null; $r = $this->s->find('tokens', ['hash' => hash('sha256', $raw)]);
        return $r && $r['type'] === 'mfa_challenge' && $r['used_at'] === null && (int)$r['expires_at'] >= $this->c->now() ? $r : null;
    }
    public function close(string $raw): bool { return $this->s->update('tokens', ['hash' => hash('sha256', $raw), 'used_at' => null], ['used_at' => $this->c->now()]) === 1; }
}
