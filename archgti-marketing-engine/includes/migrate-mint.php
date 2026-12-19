<?php
/**
 * Migração do Mail Mint, retomável e idempotente. O Mail Mint é apenas lido.
 *
 * Consentimento só é considerado concedido quando há prova: status "subscribed" E a nota de confirmação dupla que o
 * próprio Mail Mint grava. Todo o resto fica "desconhecido". Importados exigem revisão antes de qualquer campanha.
 *
 * Corte reversível: cutover.php.
 * Uso: wp agme migrate-mint            (simulação; não grava nada, funciona sem as tabelas do plugin)
 *      wp agme migrate-mint --apply
 *      wp agme migrate-mint --release [--apply] --user=ID   (libera quem tem dupla adesão conferida)
 *      wp agme migrate-mint --rollback --yes   (remove só o que a importação criou e ninguém mexeu depois)
 */

defined('ABSPATH') || exit;

const AGME_MINT_IMPORT = 'agme_mint_import';
const AGME_MINT_PROOF = 'Confirmação de adesão dupla do assinante';

/** Lê um lote e decide o destino de cada contato, sem gravar. */
function agme_mint_batch($after_id, $limit = 200)
{
    global $wpdb;
    $p = $wpdb->prefix;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT id,email,first_name,last_name,wp_user_id,source,status,created_at FROM {$p}mint_contacts WHERE id>%d ORDER BY id LIMIT %d", $after_id, $limit), ARRAY_A);
    foreach ($rows as &$r) {
        $proof = $wpdb->get_var($wpdb->prepare("SELECT MIN(created_at) FROM {$p}mint_contact_note WHERE contact_id=%d AND title=%s", $r['id'], AGME_MINT_PROOF));
        $r['groups'] = $wpdb->get_results($wpdb->prepare("SELECT g.type,g.title FROM {$p}mint_contact_group_relationship x JOIN {$p}mint_contact_groups g ON g.id=x.group_id WHERE x.contact_id=%d", $r['id']), ARRAY_A);
        $r['consent'] = 'subscribed' === $r['status'] && $proof ? 'granted' : 'unknown';
        // Datas do Mail Mint estão no horário do site.
        $r['proof_at'] = $proof ? get_gmt_from_date($proof) : '';
        $r['suppression'] = ['unsubscribed' => 'unsubscribed', 'bounced' => 'bounce', 'complained' => 'complaint'][$r['status']] ?? '';
    }
    return $rows;
}

/** @return array contagens sem dados pessoais */
function agme_mint_migrate($apply = false)
{
    global $wpdb;
    $report = ['modo' => $apply ? 'gravação' : 'simulação', 'lidos' => 0, 'email_invalido' => 0, 'duplicados' => 0, 'importaveis' => 0, 'consentimento_comprovado' => 0, 'consentimento_desconhecido' => 0, 'suprimidos' => 0, 'vinculos_de_grupo' => 0];
    $report['vinculos_orfaos'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}mint_contact_group_relationship x LEFT JOIN {$wpdb->prefix}mint_contacts c ON c.id=x.contact_id WHERE c.id IS NULL");
    if ($apply && AGME_DB !== get_option('agme_db')) return ['erro' => 'tabelas do Marketing Engine ausentes'] + $report;
    $seen = [];
    $created = [];
    // Repetir é seguro (nada duplica), então cada execução percorre tudo e recolhe mudanças do Mail Mint.
    for ($after = 0; $rows = agme_mint_batch($after); $after = (int) end($rows)['id']) {
        foreach ($rows as $r) {
            $report['lidos']++;
            if (!($email = agme_email($r['email']))) { $report['email_invalido']++; continue; }
            if (isset($seen[$email])) $report['duplicados']++;
            else $report['importaveis']++;
            $seen[$email] = true;
            $report['granted' === $r['consent'] ? 'consentimento_comprovado' : 'consentimento_desconhecido']++;
            if ($r['suppression']) $report['suprimidos']++;
            $report['vinculos_de_grupo'] += count($r['groups']);
            if (!$apply) continue;
            // Quem pediu eliminação não volta por uma reimportação.
            if (in_array('erasure', agme_suppressions($email), true)) continue;
            $existed = (bool) agme_get_contact($email);
            $id = agme_upsert_contact($email, ['first_name' => $r['first_name'], 'last_name' => $r['last_name'], 'wp_user_id' => $r['wp_user_id'], 'source' => 'Mail Mint: ' . $r['source'], 'review_required' => true]);
            // Só o que nasceu aqui pode ser desfeito; contato que já existia continua do jeito que está.
            if (!$existed && $id) $created[] = $id;
            foreach ($r['groups'] as $g) agme_add_group($id, 'lists' === $g['type'] ? 'list' : 'tag', $g['title']);
            if ('granted' === $r['consent']) agme_record_consent($id, 'granted', 'Mail Mint', 'Adesão dupla registrada no Mail Mint (contato ' . (int) $r['id'] . ').', $r['proof_at']);
            if ($r['suppression']) agme_suppress($email, $r['suppression'], 'Mail Mint');
        }
    }
    if ($apply) update_option(AGME_MINT_IMPORT, array_values(array_unique(array_merge((array) get_option(AGME_MINT_IMPORT, []), $created))), false);
    // Histórico, rascunhos e conferência contra a origem (mint-archive.php).
    $report += agme_mint_archive($apply);
    return $report;
}

/**
 * Desfaz a importação. Contato com consentimento de outra origem, mensagem, pedido de revisão já resolvido ou conta
 * vinculada depois é mantido. Supressões nunca são removidas.
 *
 * @return array contagens sem dados pessoais
 */
function agme_mint_rollback()
{
    global $wpdb;
    $report = ['registrados' => 0, 'removidos' => 0, 'mantidos' => 0];
    $keep = [];
    foreach (array_map('absint', (array) get_option(AGME_MINT_IMPORT, [])) as $id) {
        $report['registrados']++;
        $c = agme_get_contact($id);
        if (!$c) continue;
        // A liberação feita pela própria migração não conta como uso: ela é desfeita junto.
        $released = $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . agme_table('consents') . " WHERE contact_id=%d AND purpose='review' AND source=%s LIMIT 1", $id, AGME_MINT_RELEASE));
        $touched = (!$c['review_required'] && !$released) || 0 !== strpos($c['source'], 'Mail Mint')
            || $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . agme_table('consents') . " WHERE contact_id=%d AND source NOT IN ('Mail Mint',%s) LIMIT 1", $id, AGME_MINT_RELEASE))
            || $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . agme_table('messages') . ' WHERE contact_id=%d LIMIT 1', $id));
        if ($touched) { $report['mantidos']++; $keep[] = $id; continue; }
        $wpdb->delete(agme_table('archive'), ['contact_id' => $id]);
        foreach (['consents', 'groups'] as $t) $wpdb->delete(agme_table($t), ['contact_id' => $id]);
        $wpdb->delete(agme_table('contacts'), ['id' => $id]);
        $report['removidos']++;
    }
    update_option(AGME_MINT_IMPORT, $keep, false);
    // Liberados que permanecem voltam para revisão; rascunhos intocados e o histórico sem contato mantido saem.
    $report += agme_mint_rollback_extra();
    return $report;
}

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    WP_CLI::add_command('agme migrate-mint', static function ($args, $assoc) {
        if (isset($assoc['rollback']) && !isset($assoc['yes'])) WP_CLI::error('Use: wp agme migrate-mint --rollback --yes');
        if (isset($assoc['release']) && isset($assoc['apply']) && !current_user_can(AGME_CAP)) WP_CLI::error('A liberação exige --user com permissão de marketing.');
        $result = isset($assoc['rollback']) ? agme_mint_rollback() : (isset($assoc['release']) ? agme_mint_release(isset($assoc['apply'])) : agme_mint_migrate(isset($assoc['apply'])));
        foreach ($result as $key => $value) WP_CLI::line("$key: " . (is_array($value) ? wp_json_encode($value) : $value));
    });
}
