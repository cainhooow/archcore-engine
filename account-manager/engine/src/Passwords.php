<?php
declare(strict_types=1);
namespace MundoMasculino\Identity;
/** Senhas com primitivas padrão do PHP. Sem criptografia própria. Aceita o formato legado do WordPress 6.8+ ("$wp$2y$...") só para verificação. */
final class Passwords {
    public function hash(string $password): string { return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT); }
    public function isLegacy(string $hash): bool { return str_starts_with($hash, '$wp$'); }
    public function verify(string $password, string $hash): bool {
        if (strlen($password) > 4096 || $hash === '') return false;
        if ($this->isLegacy($hash)) { /* WordPress 7.2 gera o hash da senha SEM espaços nas pontas (verificado com wp_hash_password do 7.2): aceita o texto exato ou aparado */
            $chk = fn(string $p) => password_verify(base64_encode(hash_hmac('sha384', $p, 'wp-sha384', true)), substr($hash, 3));
            return $chk($password) || (trim($password) !== $password && $chk(trim($password)));
        }
        return password_verify($password, $hash);
    }
    public function needsRehash(string $hash): bool { return $this->isLegacy($hash) || password_needs_rehash($hash, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT); }
}
