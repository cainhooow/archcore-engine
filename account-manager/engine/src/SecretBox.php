<?php
declare(strict_types=1);
namespace MundoMasculino\Identity;
/** Cifra segredos recuperáveis (ex.: semente TOTP) com AES-256-GCM do OpenSSL. Chave derivada por HKDF do segredo do motor; sem criptografia própria. */
final class SecretBox {
    private string $key;
    public function __construct(string $secret) { $this->key = hash_hkdf('sha256', $secret, 32, 'mm-identity-secretbox'); }
    public function seal(string $plain): string { $iv = random_bytes(12); $ct = openssl_encrypt($plain, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag); if ($ct === false) throw new \RuntimeException('cifra'); return base64_encode($iv . $tag . $ct); }
    public function open(string $boxed): ?string { $raw = base64_decode($boxed, true); if ($raw === false || strlen($raw) < 29) return null; $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16)); return $p === false ? null : $p; }
}
