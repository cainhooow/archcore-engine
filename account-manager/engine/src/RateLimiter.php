<?php
declare(strict_types=1);
namespace MundoMasculino\Identity;
/** Janela fixa por escopo+identidade. A chave é HMAC com segredo próprio: IP e e-mail nunca ficam em claro (paridade com AUTH-03). */
final class RateLimiter {
    public function __construct(private Store $s, private Clock $c, private string $secret, private int $window = 600) {}
    public function key(string $scope, string $identity): string { return hash_hmac('sha256', $scope . '|' . strtolower($identity), $this->secret); }
    /** Conta a chamada numa janela própria e devolve o total (para limites por conta que não dependem de acertar ou errar). */
    public function count(string $scope, string $identity, int $window): int { return $this->s->counter($this->key($scope, $identity), $this->c->now(), $window); }
    /** Registra a tentativa de forma atômica e diz se ainda está dentro do limite. */
    public function hit(string $scope, string $identity, int $max): bool { return $this->s->counter($this->key($scope, $identity), $this->c->now(), $this->window) <= $max; }
}
