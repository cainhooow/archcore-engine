<?php
// S1 · validação do ID token do Google com IdP simulado (RS256 real, chave gerada no teste). Sem rede.
// Uso: php google-claims.php   (exige engine/vendor/autoload.php)
declare(strict_types=1);
$root = dirname(__DIR__, 2);
require $root . '/engine/vendor/autoload.php';

use Firebase\JWT\JWT;
use MundoMasculino\Identity\Clock;
use MundoMasculino\Identity\Providers\GoogleOidc;

$fails = 0; $n = 0;
$ck = static function (string $name, bool $ok) use (&$fails, &$n): void { $n++; if (!$ok) $fails++; echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; };

const CID = '123456789-labr8.apps.googleusercontent.com';
const NONCE = 'nonce-lab-r8-0001';
$b64u = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $root . '/engine/tests/openssl-min.cnf']);
$det = openssl_pkey_get_details($key)['rsa'];
$jwks = ['keys' => [['kty' => 'RSA', 'kid' => 'k1', 'alg' => 'RS256', 'use' => 'sig', 'n' => $b64u($det['n']), 'e' => $b64u($det['e'])]]];

$now = 1_800_000_000;
$clock = new class ($now) implements Clock { public function __construct(public int $t) {} public function now(): int { return $this->t; } };
$http = static function (string $url, ?array $post) use ($jwks): array { if ($post !== null) throw new \RuntimeException('no POST'); return $jwks; };
$idp = new GoogleOidc(CID, 'client-secret-synthetic', str_repeat('s', 64), $http, $clock, null);

/** Monta e assina um token. $header/$payload sobrescrevem o padrão; null remove a chave. */
$mint = static function (array $payload = [], array $header = []) use ($key, $b64u): string {
    $base = ['iss' => 'https://accounts.google.com', 'aud' => CID, 'sub' => '1029384756', 'email' => 'ana@example.test', 'email_verified' => true, 'nonce' => NONCE, 'iat' => 1_800_000_000, 'exp' => 1_800_000_600];
    foreach ($payload as $k => $v) { if ($v === null) unset($base[$k]); else $base[$k] = $v; }
    $h = $b64u(json_encode($header + ['alg' => 'RS256', 'kid' => 'k1', 'typ' => 'JWT']));
    $p = $b64u(json_encode($base));
    openssl_sign("$h.$p", $sig, $key, OPENSSL_ALGO_SHA256);
    return "$h.$p." . $b64u($sig);
};
$accepts = static function (string $tok) use ($idp): bool { try { $idp->claims($tok, NONCE); return true; } catch (\RuntimeException) { return false; } };

// Controle positivo
$ck('token válido é aceito e devolve sub/e-mail', (function () use ($idp, $mint) { $c = $idp->claims($mint(), NONCE); return $c === ['subject' => '1029384756', 'email' => 'ana@example.test', 'email_verified' => true]; })());
$ck('exp dentro da tolerância de 60 s é aceito', $accepts($mint(['exp' => $now - 30])));
$ck('azp igual ao cliente com aud múltipla é aceito', $accepts($mint(['aud' => [CID, 'outro.apps.googleusercontent.com'], 'azp' => CID])));

// S1 negativos
$ck('exp ausente é recusado (mandatório)', !$accepts($mint(['exp' => null])));
$ck('exp como string é recusado', !$accepts($mint(['exp' => (string)($now + 600)])));
$ck('exp vencido é recusado', !$accepts($mint(['exp' => $now - 3600])));
$ck('nbf além da tolerância é recusado', !$accepts($mint(['nbf' => $now + 3600])));
$ck('alg HS256 é recusado (lista fechada RS256)', !$accepts(rtrim(strtr(base64_encode(json_encode(['alg' => 'HS256', 'kid' => 'k1'])), '+/', '-_'), '=') . '.' . $b64u(json_encode(['iss' => 'https://accounts.google.com', 'aud' => CID, 'sub' => '1', 'email' => 'a@b.test', 'email_verified' => true, 'nonce' => NONCE, 'exp' => $now + 600])) . '.' . $b64u('x')));
$ck('alg none é recusado', !$accepts($b64u(json_encode(['alg' => 'none'])) . '.' . $b64u(json_encode(['iss' => 'https://accounts.google.com', 'aud' => CID, 'sub' => '1', 'email' => 'a@b.test', 'email_verified' => true, 'nonce' => NONCE, 'exp' => $now + 600])) . '.'));
$tok = $mint(); $parts = explode('.', $tok); $parts[1] = $b64u(json_encode(['iss' => 'https://accounts.google.com', 'aud' => CID, 'sub' => 'atacante', 'email' => 'ana@example.test', 'email_verified' => true, 'nonce' => NONCE, 'exp' => $now + 600, 'iat' => $now]));
$ck('assinatura alterada (payload trocado) é recusada', !$accepts(implode('.', $parts)));
$ck('iss de outro emissor é recusado', !$accepts($mint(['iss' => 'https://evil.example.test'])));
$ck('aud de outro cliente é recusado', !$accepts($mint(['aud' => 'outro.apps.googleusercontent.com'])));
$ck('aud múltipla sem azp é recusada', !$accepts($mint(['aud' => [CID, 'outro.apps.googleusercontent.com']])));
$ck('azp diferente do cliente é recusado', !$accepts($mint(['azp' => 'outro.apps.googleusercontent.com'])));
$ck('nonce diferente é recusado', !$accepts($mint(['nonce' => 'outro-nonce'])));
$ck('nonce ausente é recusado', !$accepts($mint(['nonce' => null])));
$ck('sub ausente é recusado', !$accepts($mint(['sub' => null])));
$ck('sub vazio é recusado', !$accepts($mint(['sub' => ''])));
$ck('email_verified falso é recusado', !$accepts($mint(['email_verified' => false])));
$ck('email_verified como texto "true" é recusado', !$accepts($mint(['email_verified' => 'true'])));
$ck('token com 2 partes é recusado', !$accepts('a.b'));

// Estado global do php-jwt restaurado (também depois de recusa)
JWT::$leeway = 7; JWT::$timestamp = 123;
$accepts($mint(['exp' => $now - 3600])); $ck('recusa restaura JWT::$leeway e JWT::$timestamp', JWT::$leeway === 7 && JWT::$timestamp === 123);
$accepts($mint()); $ck('aceite restaura JWT::$leeway e JWT::$timestamp', JWT::$leeway === 7 && JWT::$timestamp === 123);
JWT::$leeway = 0; JWT::$timestamp = null;

echo "google-claims: " . ($n - $fails) . "/$n checks passed\n";
exit($fails ? 1 : 0);
