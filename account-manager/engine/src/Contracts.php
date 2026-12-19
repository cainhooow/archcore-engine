<?php
declare(strict_types=1);
namespace MundoMasculino\Identity;
/* Portas do motor de identidade. Nenhuma depende de WordPress, Ultimate Member ou de sistemas institucionais da ArchGTi. */
/** Lançada pelos adaptadores quando uma chave única é violada (cadastro concorrente, vínculo duplicado). */
class UniqueViolation extends \RuntimeException {}
interface Clock { public function now(): int; }
interface Mailer { /** @param array<string,string> $vars */ public function send(string $to, string $template, array $vars): void; }
interface Scheduler { /** Executa depois da resposta ao cliente (conector: WP-Cron; testes: fila em memória). */ public function defer(callable $job): void; }
/** Armazenamento genérico por linhas; adaptadores: memória (testes) e PDO (MariaDB/SQLite). */
interface Store {
    /** @param array<string,mixed> $row */ public function insert(string $table, array $row): void;
    /** @param array<string,mixed> $where @return array<string,mixed>|null */ public function find(string $table, array $where): ?array;
    /** @param array<string,mixed> $where @return list<array<string,mixed>> */ public function all(string $table, array $where): array;
    /** @param array<string,mixed> $where @param array<string,mixed> $set */ public function update(string $table, array $where, array $set): int;
    /** @param array<string,mixed> $where */ public function delete(string $table, array $where): int;
    /** Contador de janela fixa atômico: abre/zera a janela vencida e soma 1. Devolve o total da janela atual. */
    public function counter(string $key, int $now, int $window): int;
}
/** Fatores adicionais (TOTP, WebAuthn/passkeys, códigos de recuperação). Implementações entram depois, sobre bibliotecas estabelecidas. */
interface SecondFactor {
    public function type(): string;
    /** @return array<string,mixed> dados para o cliente concluir o cadastro do fator */ public function beginEnrollment(string $accountId): array;
    /** @param array<string,mixed> $response */ public function completeEnrollment(string $accountId, array $response): bool;
    /** @param array<string,mixed> $response */ public function verify(string $accountId, array $response): bool;
}
/** Identidade externa (Google/OIDC). O vínculo é por (provider, subject) e só confirma e-mail verificado pelo provedor. */
interface ExternalIdentityProvider {
    public function name(): string;
    public function authorizationUrl(string $state, string $nonce, string $redirectUri): string;
    /** @return array{subject:string,email:string,email_verified:bool} */ public function exchange(string $code, string $nonce, string $redirectUri, string $state): array;
}
/** Lado WordPress do rollback: invalida o hash legado (hash inutilizável) e dispara a redefinição de senha para o cliente. */
interface LegacyCredentialSink { public function invalidateAndNotify(string $externalId): void; }
/** Referência a uma sessão ativa por id de linha. Só código confiável cria; uma string vinda do cliente nunca é convertida em SessionRef. */
final class SessionRef { public function __construct(public readonly string $rowId) {} }
