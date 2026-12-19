<?php
declare(strict_types=1);
namespace MundoMasculino\Identity\Factors;
use MundoMasculino\Identity\{Clock, Engine, SecondFactor, Store};
use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\{AuthenticatorAssertionResponse, AuthenticatorAssertionResponseValidator, AuthenticatorAttestationResponse, AuthenticatorAttestationResponseValidator, AuthenticatorSelectionCriteria, CredentialRecord, PublicKeyCredential, PublicKeyCredentialCreationOptions, PublicKeyCredentialDescriptor, PublicKeyCredentialRequestOptions, PublicKeyCredentialRpEntity, PublicKeyCredentialUserEntity};
use Webauthn\AttestationStatement\{AttestationStatementSupportManager, NoneAttestationStatementSupport};
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
/** WebAuthn / passkeys sobre web-auth/webauthn-lib. Algoritmos ES256 e RS256 (OpenSSL), sem EdDSA/sodium; atestação "none" (privacidade). Desafios de uso único com validade de 5 min.
 *  Credenciais ficam na tabela de fatores; só a chave pública é guardada. Desligado até ser registrado no Mfa. */
final class WebAuthnFactor implements SecondFactor {
    public const TTL = 300; private SerializerInterface $ser; private AuthenticatorAttestationResponseValidator $att; private AuthenticatorAssertionResponseValidator $ass;
    /** @param list<string> $origins origens HTTPS permitidas, ex.: ['https://mundomasculino12.com.br'] */
    public function __construct(private Store $s, private Clock $c, private string $rpId, private string $rpName, array $origins) {
        $asm = new AttestationStatementSupportManager([new NoneAttestationStatementSupport()]); $this->ser = (new WebauthnSerializerFactory($asm))->create();
        $f = new CeremonyStepManagerFactory(); $f->setAllowedOrigins($origins); $f->setAttestationStatementSupportManager($asm);
        $this->att = AuthenticatorAttestationResponseValidator::create($f->creationCeremony()); $this->ass = AuthenticatorAssertionResponseValidator::create($f->requestCeremony());
    }
    public function type(): string { return 'webauthn'; }
    private function json(object $o): string { return $this->ser->serialize($o, 'json', ['skip_null_values' => true, 'json_encode_options' => JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES]); }
    private function pending(string $accountId, string $kind, string $json): void {
        $this->s->delete('factors', ['account_id' => $accountId, 'type' => 'wa_' . $kind]);
        $this->s->insert('factors', ['id' => Engine::uuid(), 'account_id' => $accountId, 'type' => 'wa_' . $kind, 'label' => '', 'secret' => $json, 'enabled_at' => null, 'last_step' => $this->c->now() + self::TTL, 'created_at' => $this->c->now(), 'used_at' => null]);
    }
    /** Consome o desafio pendente de uma vez só (troca atômica). @return string|null JSON das opções */
    private function take(string $accountId, string $kind): ?string {
        $r = $this->s->find('factors', ['account_id' => $accountId, 'type' => 'wa_' . $kind, 'used_at' => null]); if (!$r || (int)$r['last_step'] < $this->c->now()) return null;
        return $this->s->update('factors', ['id' => $r['id'], 'used_at' => null], ['used_at' => $this->c->now()]) === 1 ? (string)$r['secret'] : null;
    }
    /** @return list<array<string,mixed>> */ private function records(string $accountId): array { return $this->s->all('factors', ['account_id' => $accountId, 'type' => 'webauthn']); }
    /** @return array{options:string} opções para navigator.credentials.create() */
    public function beginEnrollment(string $accountId): array {
        $a = $this->s->find('accounts', ['id' => $accountId]); if (!$a) throw new \RuntimeException('conta');
        $exclude = []; foreach ($this->records($accountId) as $r) $exclude[] = $this->ser->deserialize((string)$r['secret'], CredentialRecord::class, 'json')->getPublicKeyCredentialDescriptor();
        $o = PublicKeyCredentialCreationOptions::create(PublicKeyCredentialRpEntity::create($this->rpName, $this->rpId), PublicKeyCredentialUserEntity::create((string)$a['email'], $accountId, (string)$a['email']), random_bytes(32),
            excludeCredentials: $exclude, authenticatorSelection: AuthenticatorSelectionCriteria::create(residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_PREFERRED, userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED),
            attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE, timeout: self::TTL * 1000);
        $j = $this->json($o); $this->pending($accountId, 'create', $j); return ['options' => $j];
    }
    /** @param array{credential:string,label?:string} $response */
    public function completeEnrollment(string $accountId, array $response): bool {
        $opt = $this->take($accountId, 'create'); if ($opt === null) return false;
        try {
            $cred = $this->ser->deserialize((string)($response['credential'] ?? ''), PublicKeyCredential::class, 'json'); $r = $cred->response; if (!$r instanceof AuthenticatorAttestationResponse) return false;
            $rec = $this->att->check($r, $this->ser->deserialize($opt, PublicKeyCredentialCreationOptions::class, 'json'), $this->rpId);
            foreach ($this->s->all('factors', ['type' => 'webauthn']) as $x) { $o = $this->ser->deserialize((string)$x['secret'], CredentialRecord::class, 'json'); if (hash_equals($o->publicKeyCredentialId, $rec->publicKeyCredentialId)) return false; } /* credencial já cadastrada */
            $this->s->insert('factors', ['id' => Engine::uuid(), 'account_id' => $accountId, 'type' => 'webauthn', 'label' => substr((string)($response['label'] ?? 'Chave de acesso'), 0, 80), 'secret' => $this->json($rec), 'enabled_at' => $this->c->now(), 'last_step' => 0, 'created_at' => $this->c->now(), 'used_at' => null]);
            return true;
        } catch (\Throwable) { return false; }
    }
    /** @return array{options:string} opções para navigator.credentials.get() */
    public function requestOptions(string $accountId): array {
        $allow = []; foreach ($this->records($accountId) as $r) $allow[] = $this->ser->deserialize((string)$r['secret'], CredentialRecord::class, 'json')->getPublicKeyCredentialDescriptor();
        $o = PublicKeyCredentialRequestOptions::create(random_bytes(32), rpId: $this->rpId, allowCredentials: $allow, userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_PREFERRED, timeout: self::TTL * 1000);
        $j = $this->json($o); $this->pending($accountId, 'get', $j); return ['options' => $j];
    }
    /** @param array{credential:string} $response */
    public function verify(string $accountId, array $response): bool {
        $opt = $this->take($accountId, 'get'); if ($opt === null) return false;
        try {
            $cred = $this->ser->deserialize((string)($response['credential'] ?? ''), PublicKeyCredential::class, 'json'); $r = $cred->response; if (!$r instanceof AuthenticatorAssertionResponse) return false;
            foreach ($this->records($accountId) as $row) {
                $rec = $this->ser->deserialize((string)$row['secret'], CredentialRecord::class, 'json'); if (!hash_equals($rec->publicKeyCredentialId, $cred->rawId)) continue;
                $upd = $this->ass->check($rec, $r, $this->ser->deserialize($opt, PublicKeyCredentialRequestOptions::class, 'json'), $this->rpId, $accountId);
                $this->s->update('factors', ['id' => $row['id']], ['secret' => $this->json($upd), 'used_at' => $this->c->now()]); return true; /* atualiza o contador anti-clonagem */
            }
        } catch (\Throwable) { return false; }
        return false;
    }
}
