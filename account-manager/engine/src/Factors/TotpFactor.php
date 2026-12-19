<?php
declare(strict_types=1);
namespace MundoMasculino\Identity\Factors;
use MundoMasculino\Identity\{Clock, Engine, SecondFactor, SecretBox, Store};
use OTPHP\TOTP;
/** TOTP (RFC 6238) sobre spomky-labs/otphp. Semente cifrada em repouso (AES-GCM); o fator só vale depois de confirmado com um código; anti-replay por passo de tempo. */
final class TotpFactor implements SecondFactor {
    public const PERIOD = 30; public const LEEWAY_STEPS = 1;
    public function __construct(private Store $s, private Clock $c, private SecretBox $box, private string $issuer = 'Mundo Masculino') {}
    public function type(): string { return 'totp'; }
    public function beginEnrollment(string $accountId): array {
        $this->s->delete('factors', ['account_id' => $accountId, 'type' => 'totp', 'enabled_at' => null]); /* reinicia inscrição pendente */
        $totp = TOTP::generate(); $totp->setPeriod(self::PERIOD); $totp->setIssuer($this->issuer); $label = 'conta-' . substr($accountId, 0, 8); $totp->setLabel($label);
        $this->s->insert('factors', ['id' => Engine::uuid(), 'account_id' => $accountId, 'type' => 'totp', 'label' => 'Aplicativo autenticador', 'secret' => $this->box->seal($totp->getSecret()), 'enabled_at' => null, 'last_step' => 0, 'created_at' => $this->c->now(), 'used_at' => null]);
        return ['secret' => $totp->getSecret(), 'uri' => $totp->getProvisioningUri()];
    }
    public function completeEnrollment(string $accountId, array $response): bool {
        $f = $this->s->find('factors', ['account_id' => $accountId, 'type' => 'totp', 'enabled_at' => null]); if (!$f) return false;
        $step = $this->match($f, (string)($response['code'] ?? '')); if ($step === null) return false;
        return $this->s->update('factors', ['id' => $f['id'], 'enabled_at' => null], ['enabled_at' => $this->c->now(), 'last_step' => $step]) === 1;
    }
    public function verify(string $accountId, array $response): bool {
        foreach ($this->s->all('factors', ['account_id' => $accountId, 'type' => 'totp']) as $f) {
            if ($f['enabled_at'] === null) continue; $step = $this->match($f, (string)($response['code'] ?? '')); if ($step === null || $step <= (int)$f['last_step']) continue;
            if ($this->s->update('factors', ['id' => $f['id'], 'last_step' => $f['last_step']], ['last_step' => $step]) === 1) return true; /* troca atômica: o mesmo código não vale duas vezes */
        }
        return false;
    }
    /** @param array<string,mixed> $f */ private function match(array $f, string $code): ?int {
        if (!preg_match('/^\d{6}$/', $code)) return null; $secret = $this->box->open((string)$f['secret']); if ($secret === null) return null;
        $totp = TOTP::createFromSecret($secret); $totp->setPeriod(self::PERIOD); $now = intdiv($this->c->now(), self::PERIOD);
        for ($d = -self::LEEWAY_STEPS; $d <= self::LEEWAY_STEPS; $d++) { $st = $now + $d; if (hash_equals($totp->at($st * self::PERIOD), $code)) return $st; }
        return null;
    }
}
