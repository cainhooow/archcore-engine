<?php
declare(strict_types=1);
namespace MundoMasculino\Identity\Factors;
use MundoMasculino\Identity\{Clock, Engine, Store};
use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\{AuthenticatorAssertionResponse, AuthenticatorAssertionResponseValidator, AuthenticatorAttestationResponse, AuthenticatorAttestationResponseValidator, AuthenticatorSelectionCriteria, CredentialRecord, PublicKeyCredential, PublicKeyCredentialCreationOptions, PublicKeyCredentialRequestOptions, PublicKeyCredentialRpEntity, PublicKeyCredentialUserEntity};
use Webauthn\AttestationStatement\{AttestationStatementSupportManager, NoneAttestationStatementSupport};
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
/** Login SEM SENHA por passkey. Credenciais próprias (tipo "passkey"), separadas do WebAuthn de segundo fator: aqui a credencial é descobrível (residentKey obrigatório) e a verificação do usuário (biometria/PIN) é OBRIGATÓRIA na inscrição e em cada login,
 *  porque a passkey sozinha vale como dois fatores. Login sem nome de usuário: o userHandle (id da conta) localiza a conta, e o validador confere handle, assinatura, origem, rpId, UV e contador. ES256/RS256, atestação "none". Nunca conta como segundo fator no login por senha. */
final class PasskeyLogin {
    public const TTL = 300; private SerializerInterface $ser; private AuthenticatorAttestationResponseValidator $att; private AuthenticatorAssertionResponseValidator $ass;
    /** @param list<string> $origins */
    public function __construct(private Store $s, private Clock $c, private string $rpId, private string $rpName, array $origins) {
        $asm = new AttestationStatementSupportManager([new NoneAttestationStatementSupport()]); $this->ser = (new WebauthnSerializerFactory($asm))->create();
        $f = new CeremonyStepManagerFactory(); $f->setAllowedOrigins($origins); $f->setAttestationStatementSupportManager($asm);
        $this->att = AuthenticatorAttestationResponseValidator::create($f->creationCeremony()); $this->ass = AuthenticatorAssertionResponseValidator::create($f->requestCeremony());
    }
    private function json(object $o): string { return $this->ser->serialize($o, 'json', ['skip_null_values' => true, 'json_encode_options' => JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES]); }
    private function pending(string $owner, string $type, string $json): void {
        $this->s->delete('factors', ['account_id' => $owner, 'type' => $type]);
        $this->s->insert('factors', ['id' => Engine::uuid(), 'account_id' => $owner, 'type' => $type, 'label' => '', 'secret' => $json, 'enabled_at' => null, 'last_step' => $this->c->now() + self::TTL, 'created_at' => $this->c->now(), 'used_at' => null]);
    }
    private function take(string $owner, string $type): ?string {
        $r = $this->s->find('factors', ['account_id' => $owner, 'type' => $type, 'used_at' => null]); if (!$r || (int)$r['last_step'] < $this->c->now()) return null;
        return $this->s->update('factors', ['id' => $r['id'], 'used_at' => null], ['used_at' => $this->c->now()]) === 1 ? (string)$r['secret'] : null; /* uso único, atômico */
    }
    /** @return list<array<string,mixed>> */ public function records(string $accountId): array { return $this->s->all('factors', ['account_id' => $accountId, 'type' => 'passkey']); }
    /** @return array{options:string} para navigator.credentials.create() */
    public function beginEnrollment(string $accountId): array {
        $a = $this->s->find('accounts', ['id' => $accountId]); if (!$a) throw new \RuntimeException('conta');
        $ex = []; foreach ($this->records($accountId) as $r) $ex[] = $this->ser->deserialize((string)$r['secret'], CredentialRecord::class, 'json')->getPublicKeyCredentialDescriptor();
        $o = PublicKeyCredentialCreationOptions::create(PublicKeyCredentialRpEntity::create($this->rpName, $this->rpId), PublicKeyCredentialUserEntity::create((string)$a['email'], $accountId, (string)$a['email']), random_bytes(32), excludeCredentials: $ex,
            authenticatorSelection: AuthenticatorSelectionCriteria::create(residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED, userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED),
            attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE, timeout: self::TTL * 1000);
        $j = $this->json($o); $this->pending($accountId, 'pk_create', $j); return ['options' => $j];
    }
    /** @param array{credential:string,label?:string} $response */
    public function completeEnrollment(string $accountId, array $response): bool {
        $opt = $this->take($accountId, 'pk_create'); if ($opt === null) return false;
        try {
            $cred = $this->ser->deserialize((string)($response['credential'] ?? ''), PublicKeyCredential::class, 'json'); $r = $cred->response; if (!$r instanceof AuthenticatorAttestationResponse) return false;
            $o = $this->ser->deserialize($opt, PublicKeyCredentialCreationOptions::class, 'json'); $rec = $this->att->check($r, $o, $this->rpId);
            if (!$rec->uvInitialized) return false; /* verificação do usuário obrigatória: sem UV não vira login sem senha */
            foreach (array_merge($this->s->all('factors', ['type' => 'passkey']), $this->s->all('factors', ['type' => 'webauthn'])) as $x) { $p = $this->ser->deserialize((string)$x['secret'], CredentialRecord::class, 'json'); if (hash_equals($p->publicKeyCredentialId, $rec->publicKeyCredentialId)) return false; }
            $this->s->insert('factors', ['id' => Engine::uuid(), 'account_id' => $accountId, 'type' => 'passkey', 'label' => substr((string)($response['label'] ?? 'Chave de acesso'), 0, 80), 'secret' => $this->json($rec), 'enabled_at' => $this->c->now(), 'last_step' => 0, 'created_at' => $this->c->now(), 'used_at' => null]);
            return true;
        } catch (\Throwable) { return false; }
    }
    /** Opções de login sem nome de usuário. @return array{ceremony:string,options:string} */
    public function loginOptions(): array {
        foreach ($this->s->all('factors', ['type' => 'pk_login']) as $r) if ((int)$r['last_step'] < $this->c->now() - 60) $this->s->delete('factors', ['id' => $r['id']]); /* limpa desafios vencidos */
        $cer = Engine::uuid(); $o = PublicKeyCredentialRequestOptions::create(random_bytes(32), rpId: $this->rpId, allowCredentials: [], userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED, timeout: self::TTL * 1000);
        $j = $this->json($o); $this->pending($cer, 'pk_login', $j); return ['ceremony' => $cer, 'options' => $j];
    }
    /** Valida a asserção e devolve o id da conta ou null. O Engine confere status/autoridade depois. */
    public function verifyLogin(string $ceremony, string $credentialJson): ?string {
        $opt = $this->take($ceremony, 'pk_login'); if ($opt === null) return null;
        try {
            $cred = $this->ser->deserialize($credentialJson, PublicKeyCredential::class, 'json'); $r = $cred->response; if (!$r instanceof AuthenticatorAssertionResponse || !is_string($r->userHandle) || $r->userHandle === '') return null;
            $acc = $r->userHandle; foreach ($this->records($acc) as $row) {
                $rec = $this->ser->deserialize((string)$row['secret'], CredentialRecord::class, 'json'); if (!hash_equals($rec->publicKeyCredentialId, $cred->rawId)) continue;
                $upd = $this->ass->check($rec, $r, $this->ser->deserialize($opt, PublicKeyCredentialRequestOptions::class, 'json'), $this->rpId, $acc);
                if (!$upd->uvInitialized) return null;
                $this->s->update('factors', ['id' => $row['id']], ['secret' => $this->json($upd), 'used_at' => $this->c->now()]); return $acc; /* atualiza o contador */
            }
        } catch (\Throwable) { return null; }
        return null;
    }
}
