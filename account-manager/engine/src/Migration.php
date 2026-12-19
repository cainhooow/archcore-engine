<?php
declare(strict_types=1);
namespace MundoMasculino\Identity;
/** Migração de contas de cliente a partir de linhas já extraídas do WordPress. Não lê o WordPress: recebe dados. Hashes legados são credenciais sensíveis e nunca vão a relatório.
 *  Autoridade de credencial: 'wordpress' (sombra, o motor NÃO autentica) até promote(); depois 'engine'. rollback() devolve a autoridade ao WordPress. */
final class Migration {
    public const CUSTOMER_ROLES = ['customer', 'subscriber'];
    public function __construct(private Store $s, private Engine $e, private Clock $c) {}
    /** @param list<array{external_id:int|string,email:string,hash:string,roles:list<string>,profile?:array<string,mixed>}> $rows @return array<string,int> */
    public function run(string $batch, array $rows, bool $dry = false, string $provider = 'wordpress'): array {
        $r = ['imported' => 0, 'exists' => 0, 'staff_skipped' => 0, 'email_conflict' => 0, 'bad_hash' => 0, 'invalid' => 0];
        $seen = [];
        foreach ($rows as $row) {
            $email = Engine::email((string)$row['email']); $ext = (string)$row['external_id'];
            if (array_diff($row['roles'], self::CUSTOMER_ROLES) || !array_intersect($row['roles'], self::CUSTOMER_ROLES)) { $r['staff_skipped']++; continue; } /* administradores e equipe nunca migram */
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $ext === '') { $r['invalid']++; continue; }
            if ($this->e->linkedAccount($provider, $ext)) { $r['exists']++; continue; }
            if (isset($seen[$email]) || $this->s->find('accounts', ['email' => $email])) { $r['email_conflict']++; continue; }
            if (!str_starts_with((string)$row['hash'], '$wp$') && !str_starts_with((string)$row['hash'], '$2y$')) { $r['bad_hash']++; continue; }
            $seen[$email] = true;
            if (!$dry) { try { $this->e->importLegacy($email, (string)$row['hash'], $provider, $ext, 'customer', (array)($row['profile'] ?? []), true, 'wordpress', $batch); } catch (UniqueViolation) { $r['exists']++; continue; } }
            $r['imported']++;
        }
        if (!$dry) $this->e->audit('migration.run', null, [], ['batch' => $batch] + $r);
        return $r;
    }
    /** Cutover de credenciais do lote: o motor passa a ser a autoridade. */
    public function promote(string $batch): int { $n = $this->s->update('accounts', ['batch' => $batch, 'authority' => 'wordpress'], ['authority' => 'engine']); $this->e->audit('migration.promote', null, [], ['batch' => $batch, 'n' => $n]); return $n; }
    /** Rollback pós-cutover: devolve a autoridade ao WordPress. Contas cuja senha mudou de verdade no motor (reset/troca) ou cujo hash legado já foi descartado ficam em reset_required; o rehash automático não conta, pois a senha é a mesma. @return array{reverted:int,reset_required:list<string>} */
    public function rollback(string $batch, LegacyCredentialSink $sink, string $provider = 'wordpress'): array {
        $reset = []; $n = 0;
        foreach ($this->s->all('accounts', ['batch' => $batch, 'authority' => 'engine']) as $a) {
            $cr = $this->s->find('credentials', ['account_id' => $a['id']]);
            if (!$cr || $cr['legacy_hash'] === null) { /* senha trocada no motor (ou hash legado já descartado): o WordPress não consegue verificar */ foreach ($this->s->all('links', ['account_id' => $a['id'], 'provider' => $provider]) as $l) $reset[] = (string)$l['external_id']; }
            $this->s->update('accounts', ['id' => $a['id']], ['authority' => 'wordpress']); $this->e->revokeAll((string)$a['id']); $n++;
        }
        /* contas criadas pelo motor sem senha (Google/passkey; fora de qualquer lote): o hash do WordPress é aleatório e desconhecido; sem este aviso o cliente ficaria sem caminho de volta */
        foreach ($this->s->all('accounts', ['authority' => 'engine']) as $a) {
            if ($a['batch'] !== null || $this->s->find('credentials', ['account_id' => $a['id']]) || $a['status'] !== 'active') continue;
            foreach ($this->s->all('links', ['account_id' => $a['id'], 'provider' => $provider]) as $l) $reset[] = (string)$l['external_id'];
            $this->s->update('accounts', ['id' => $a['id']], ['authority' => 'wordpress']); $this->e->revokeAll((string)$a['id']); $n++;
        }
        foreach ($reset as $ext) $sink->invalidateAndNotify($ext); /* hash antigo do WordPress não pode voltar a valer */
        $this->e->audit('migration.rollback', null, [], ['batch' => $batch, 'n' => $n, 'reset_required' => count($reset)]);
        return ['reverted' => $n, 'reset_required' => $reset];
    }
    /** Desfaz um lote ainda em sombra (antes do cutover): remove as cópias do motor; o WordPress segue intacto. */
    public function discard(string $batch): int {
        $n = 0; foreach ($this->s->all('accounts', ['batch' => $batch, 'authority' => 'wordpress']) as $a) { $id = $a['id'];
            foreach (['credentials', 'links', 'sessions', 'factors'] as $t) $this->s->delete($t, ['account_id' => $id]); $this->s->delete('accounts', ['id' => $id]); $n++; }
        return $n;
    }
    /** Fim do prazo de compatibilidade: apaga os hashes legados guardados para rollback. */
    public function purgeLegacyHashes(string $batch): int { $n = 0; foreach ($this->s->all('accounts', ['batch' => $batch, 'authority' => 'engine']) as $a) $n += $this->s->update('credentials', ['account_id' => $a['id']], ['legacy_hash' => null]); return $n; }
}
