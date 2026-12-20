<?php
declare(strict_types=1);
namespace MundoMasculino\Identity\Providers;
use Firebase\JWT\{JWK, JWT};
use MundoMasculino\Identity\{Clock, ExternalIdentityProvider};
/** Google OpenID Connect (code flow + PKCE S256 + nonce). O ID token é validado com firebase/php-jwt: só RS256, chaves do JWKS do Google, iss, aud, exp e nonce.
 *  A rede entra por um callable injetado (testes sem internet). Fica DESLIGADO até o motor registrar o provedor com enableProvider(). */
final class GoogleOidc implements ExternalIdentityProvider {
    public const ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];
    /** @param callable(string,array<string,string>|null):array<string,mixed> $http GET (null) ou POST de formulário, devolve JSON decodificado */
    public function __construct(private string $clientId, private string $clientSecret, private string $secret, private $http, private Clock $clock, private $cache = null) {}
    /** JWKS com cache opcional: callable(string $key, ?array $set): ?array (lê com $set=null, grava com array). Um kid desconhecido força uma nova busca. */
    private function keys(bool $fresh = false): array {
        if (!$fresh && $this->cache && is_array($k = ($this->cache)('google-jwks', null)) && $k) return $k;
        $k = ($this->http)('https://www.googleapis.com/oauth2/v3/certs', null); if ($this->cache && !empty($k['keys'])) ($this->cache)('google-jwks', $k); return $k;
    }
    public function name(): string { return 'google'; }
    public function verifier(string $state): string { return rtrim(strtr(base64_encode(hash_hmac('sha256', 'pkce|' . $state, $this->secret, true)), '+/', '-_'), '='); }
    public function authorizationUrl(string $state, string $nonce, string $redirectUri): string {
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(['client_id' => $this->clientId, 'redirect_uri' => $redirectUri, 'response_type' => 'code', 'scope' => 'openid email', 'state' => $state, 'nonce' => $nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $this->verifier($state), true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'prompt' => 'select_account'], '', '&', PHP_QUERY_RFC3986);
    }
    public function exchange(string $code, string $nonce, string $redirectUri, string $state): array {
        $tok = ($this->http)('https://oauth2.googleapis.com/token', ['code' => $code, 'client_id' => $this->clientId, 'client_secret' => $this->clientSecret, 'redirect_uri' => $redirectUri, 'grant_type' => 'authorization_code', 'code_verifier' => $this->verifier($state)]);
        if (empty($tok['id_token']) || !is_string($tok['id_token'])) throw new \RuntimeException('Resposta sem id_token.');
        return $this->claims($tok['id_token'], $nonce);
    }
    /** Pequena tolerância de relógio (segundos). Restrita a esta validação e restaurada no finally. */
    public const LEEWAY = 60;
    /** Algoritmo único aceito para o ID token (lista fechada: nunca "none", HS*, nem o que o cabeçalho pedir). */
    public const ALG = 'RS256';

    /** Valida o ID token e devolve as afirmações. Qualquer falha lança RuntimeException genérica (sem detalhe que vaze ao cliente).
     *  @return array{subject:string,email:string,email_verified:bool} */
    public function claims(string $idToken, string $nonce): array {
        $parts = explode('.', $idToken); if (count($parts) !== 3) throw new \RuntimeException('ID token recusado.');
        $header = json_decode(self::b64u($parts[0]) ?? '', true);
        if (!is_array($header) || ($header['alg'] ?? null) !== self::ALG) throw new \RuntimeException('ID token recusado.');
        $kid = is_string($header['kid'] ?? null) ? $header['kid'] : '';
        /* Estado global do php-jwt: guardado e restaurado em finally, mesmo quando a validação falha. */
        $prevLeeway = JWT::$leeway; $prevTs = JWT::$timestamp;
        try {
            JWT::$leeway = self::LEEWAY; JWT::$timestamp = $this->clock->now();
            $keys = $this->keys(); /* busca nova só quando o kid não está no cache: nada de nova busca por token inválido */
            if (!$this->hasKid($keys, $kid)) $keys = $this->keys(true);
            $c = (array)JWT::decode($idToken, JWK::parseKeySet($keys, self::ALG));
        } catch (\Throwable) {
            throw new \RuntimeException('ID token recusado.');
        } finally { JWT::$leeway = $prevLeeway; JWT::$timestamp = $prevTs; }
        $aud = is_string($c['aud'] ?? null) ? [$c['aud']] : (is_array($c['aud'] ?? null) ? $c['aud'] : []);
        $okExp = (is_int($c['exp'] ?? null) || is_float($c['exp'] ?? null)); /* exp numérico é obrigatório (php-jwt só checa quando existe) */
        $okAzp = !isset($c['azp']) || $c['azp'] === $this->clientId;
        $okAzpMulti = count($aud) <= 1 || ($c['azp'] ?? null) === $this->clientId;
        if (!$okExp || !in_array($c['iss'] ?? null, self::ISSUERS, true) || !in_array($this->clientId, $aud, true) || !$okAzp || !$okAzpMulti
            || !is_string($c['nonce'] ?? null) || $c['nonce'] === '' || !hash_equals($nonce, $c['nonce'])
            || !is_string($c['sub'] ?? null) || $c['sub'] === '' || !is_string($c['email'] ?? null) || $c['email'] === ''
            || ($c['email_verified'] ?? null) !== true) throw new \RuntimeException('ID token recusado.');
        return ['subject' => (string)$c['sub'], 'email' => (string)$c['email'], 'email_verified' => true];
    }
    /** @param array<string,mixed>|null $keys */
    private function hasKid($keys, string $kid): bool { foreach ((array)($keys['keys'] ?? []) as $k) if (is_array($k) && ($k['kid'] ?? null) === $kid && $kid !== '') return true; return false; }
    private static function b64u(string $s): ?string { $d = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true); return $d === false ? null : $d; }
}
