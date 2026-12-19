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
    /** @return array{subject:string,email:string,email_verified:bool} */
    public function claims(string $idToken, string $nonce): array {
        JWT::$timestamp = $this->clock->now(); JWT::$leeway = 60;
        try { try { $c = (array)JWT::decode($idToken, JWK::parseKeySet($this->keys(), 'RS256')); } catch (\UnexpectedValueException $e) { if (!$this->cache) throw $e; $c = (array)JWT::decode($idToken, JWK::parseKeySet($this->keys(true), 'RS256')); } } finally { JWT::$timestamp = null; }
        $aud = (array)($c['aud'] ?? []);
        if (!in_array($c['iss'] ?? '', self::ISSUERS, true) || !in_array($this->clientId, $aud, true) || !hash_equals($nonce, (string)($c['nonce'] ?? '')) || (count($aud) > 1 && ($c['azp'] ?? '') !== $this->clientId) || empty($c['sub']) || empty($c['email'])) throw new \RuntimeException('ID token recusado.');
        return ['subject' => (string)$c['sub'], 'email' => (string)$c['email'], 'email_verified' => ($c['email_verified'] ?? false) === true];
    }
}
