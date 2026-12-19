<?php
/**
 * Histórico do Mail Mint guardado com origem (tabela, id e hash), rascunhos de campanha convertidos, conferência
 * contra a origem e liberação dos contatos com dupla adesão. O Mail Mint é apenas lido; nada aqui agenda ou envia.
 */

defined('ABSPATH') || exit;

const AGME_MINT_RELEASE = 'migração Mail Mint';
/* Tabela => coluna que aponta para o contato do Mint. Caches de pedidos e conversas de IA não são histórico de marketing. */
const AGME_MINT_ARCHIVE = ['contacts' => 'id', 'contact_meta' => 'contact_id', 'contact_note' => 'contact_id', 'contact_group_relationship' => 'contact_id',
    'contact_groups' => '', 'custom_fields' => '', 'forms' => '', 'form_meta' => '', 'form_submissions' => 'contact_id', 'form_entry_details' => '',
    'campaigns' => '', 'campaigns_meta' => '', 'campaign_emails' => '', 'campaign_emails_meta' => '', 'campaign_email_builder' => '', 'email_templates' => '',
    'automations' => '', 'automation_meta' => '', 'automation_steps' => '', 'automation_step_meta' => '', 'automation_jobs' => '', 'automation_log' => '',
    'broadcast_emails' => 'contact_id', 'broadcast_email_meta' => '', 'abandoned_carts' => '', 'abandoned_carts_meta' => ''];

/** @return array contato do Mint => contato daqui (0 = eliminado a pedido: nada dele é copiado) */
function agme_mint_contact_map()
{
    global $wpdb;
    $map = [];
    foreach ((array) $wpdb->get_results("SELECT id,email FROM {$wpdb->prefix}mint_contacts", ARRAY_A) as $r) {
        if (!($email = agme_email($r['email']))) continue;
        $c = agme_get_contact($email);
        $map[(int) $r['id']] = in_array('erasure', agme_suppressions($email), true) ? 0 : ($c ? (int) $c['id'] : null);
    }
    return $map;
}

/** @return array{historico:array,historico_divergente:int,rascunhos_de_campanha:int} */
function agme_mint_archive($apply = false)
{
    global $wpdb;
    $p = $wpdb->prefix . 'mint_';
    $table = agme_table('archive');
    $map = agme_mint_contact_map();
    $report = ['historico' => [], 'historico_divergente' => 0, 'rascunhos_de_campanha' => 0];
    $submissions = [];
    if (agme_table_exists($p . 'form_submissions')) foreach ((array) $wpdb->get_results("SELECT id,contact_id FROM {$p}form_submissions", ARRAY_A) as $r) $submissions[(int) $r['id']] = (int) $r['contact_id'];
    $have = [];
    if (agme_table_exists($table)) foreach ((array) $wpdb->get_results("SELECT source_table,source_id,sha256 FROM $table", ARRAY_A) as $r) $have[$r['source_table']][(int) $r['source_id']] = $r['sha256'];
    $copy = static function ($name, $id, $contact, $row) use ($wpdb, $table, $apply, &$have, &$report) {
        $data = wp_json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $hash = hash('sha256', $data);
        $count = &$report['historico'][$name];
        $count = $count ?: ['origem' => 0, 'guardados' => 0, 'excluidos' => 0];
        $count['origem']++;
        if (isset($have[$name][$id])) {
            $count['guardados']++;
            // A primeira cópia é a evidência: mudança posterior na origem é só apontada.
            if ($have[$name][$id] !== $hash) $report['historico_divergente']++;
        } elseif ($apply && $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $table (source_table,source_id,contact_id,data,sha256,imported_at) VALUES (%s,%d,%d,%s,%s,%s)", $name, $id, $contact, $data, $hash, current_time('mysql', true)))) {
            $count['guardados']++;
        }
    };
    foreach (AGME_MINT_ARCHIVE as $name => $column) {
        if (!agme_table_exists($p . $name)) continue;
        for ($after = 0; $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$p}{$name} WHERE id>%d ORDER BY id LIMIT 500", $after), ARRAY_A); $after = (int) end($rows)['id']) {
            foreach ($rows as $row) {
                $mint = $column ? (int) $row[$column] : ('form_entry_details' === $name ? ($submissions[(int) $row['submission_id']] ?? 0) : 0);
                if (isset($map[$mint]) && 0 === $map[$mint]) {
                    $report['historico'][$name] = ($report['historico'][$name] ?? ['origem' => 0, 'guardados' => 0, 'excluidos' => 0]);
                    $report['historico'][$name]['origem']++;
                    $report['historico'][$name]['excluidos']++;
                    continue;
                }
                $copy($name, (int) $row['id'], (int) ($map[$mint] ?? 0), $row);
            }
        }
    }
    // Configuração e texto do pedido de dupla adesão: é o escopo que o titular confirmou.
    if (false !== ($optin = get_option('_mrm_optin_settings'))) $copy('option_optin', 1, 0, ['value' => $optin]);
    $report['rascunhos_de_campanha'] = agme_mint_campaigns($apply);
    return $report;
}

/* Só texto e botões do próprio rascunho. Imagens embutidas, redes e rodapé do Mint dão lugar à marca daqui. */
function agme_mint_blocks($node, &$out)
{
    $type = (string) ($node['type'] ?? '');
    if (false !== strpos($type, 'footer')) return;
    $content = (string) ($node['data']['value']['content'] ?? '');
    if (preg_match('/(^|_)text$/', $type) && '' !== trim(wp_strip_all_tags($content))) $out[] = ['type' => 'text', 'value' => trim(wp_strip_all_tags($content))];
    if (preg_match('/(^|_)button$/', $type) && '' !== trim(wp_strip_all_tags($content))) {
        $href = (string) ($node['attributes']['href'] ?? '');
        // Endereço de exemplo ("#") não é inventado: o botão fica sem destino e impede a aprovação até a revisão.
        $out[] = ['type' => 'button', 'value' => trim(wp_strip_all_tags($content)), 'url' => 0 === strpos($href, 'http') ? $href : ''];
    }
    foreach ((array) ($node['children'] ?? []) as $child) agme_mint_blocks((array) $child, $out);
}

/** Somente rascunhos viram campanha (também rascunho). As demais ficam só no histórico, sem como reenviar. */
function agme_mint_campaigns($apply)
{
    global $wpdb;
    $p = $wpdb->prefix . 'mint_';
    if (!agme_table_exists($p . 'campaigns') || !agme_table_exists($p . 'campaign_emails')) return 0;
    $table = agme_table('archive');
    $n = 0;
    foreach ((array) $wpdb->get_results("SELECT id,title FROM {$p}campaigns WHERE status='draft' ORDER BY id", ARRAY_A) as $campaign) {
        $audience = 'all|';
        $meta = maybe_unserialize($wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$p}campaigns_meta WHERE campaign_id=%d AND meta_key='recipients'", $campaign['id'])));
        foreach (['lists' => 'list', 'tags' => 'tag'] as $key => $type) {
            if (!empty($meta[$key][0]['title'])) { $audience = $type . '|' . $meta[$key][0]['title']; break; }
        }
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id,email_subject,email_preview_text FROM {$p}campaign_emails WHERE campaign_id=%d ORDER BY email_index,id", $campaign['id']), ARRAY_A) as $email) {
            $n++;
            if (!$apply) continue;
            $row = $wpdb->get_row($wpdb->prepare("SELECT id,target_id FROM $table WHERE source_table='campaign_emails' AND source_id=%d", $email['id']), ARRAY_A);
            if (!$row || $row['target_id']) continue;
            $json = maybe_unserialize($wpdb->get_var($wpdb->prepare("SELECT json_data FROM {$p}campaign_email_builder WHERE email_id=%d", $email['id'])));
            if (is_string($json)) $json = json_decode($json, true);
            $blocks = [];
            agme_mint_blocks((array) ($json['content'] ?? []), $blocks);
            $name = 'Mail Mint: ' . $campaign['title'];
            $template = agme_create_template($name, ['subject' => (string) $email['email_subject'], 'preheader' => (string) $email['email_preview_text'], 'blocks' => $blocks]);
            if (!$template) continue;
            $input = ['name' => $name, 'template_id' => $template, 'audience' => $audience, 'subject' => (string) $email['email_subject']];
            $id = agme_campaign_save($input);
            // Público que não existe aqui: fica "todos", ainda rascunho e sujeito a revisão.
            if (is_wp_error($id)) $id = agme_campaign_save(['audience' => 'all|'] + $input);
            if (!is_wp_error($id)) $wpdb->update($table, ['target_id' => $id], ['id' => $row['id']]);
        }
    }
    return $n;
}

/**
 * Torna elegível somente quem confirmou a dupla adesão no formulário promocional, continua inscrito na origem, tem o
 * consentimento importado como última decisão e nenhuma supressão. Não é inscrição nova: nenhum fluxo é disparado.
 */
function agme_mint_release($apply = false)
{
    global $wpdb;
    $report = ['modo' => $apply ? 'gravação' : 'simulação', 'comprovados_na_origem' => 0, 'liberaveis' => 0, 'ja_liberados' => 0, 'retidos_por_escopo' => 0, 'retidos_por_preferencia_ou_supressao' => 0];
    for ($after = 0; $rows = agme_mint_batch($after); $after = (int) end($rows)['id']) {
        foreach ($rows as $r) {
            if ('granted' !== $r['consent']) continue;
            $report['comprovados_na_origem']++;
            if ('Form-1' !== $r['source']) { $report['retidos_por_escopo']++; continue; }
            $c = agme_get_contact(agme_email($r['email']));
            if (!$c || agme_suppressions($c['email']) || 'granted' !== agme_consent_state($c['id'])) { $report['retidos_por_preferencia_ou_supressao']++; continue; }
            if (!(int) $c['review_required']) { $report['ja_liberados']++; continue; }
            $report['liberaveis']++;
            if (!$apply) continue;
            agme_record_consent($c['id'], 'granted', AGME_MINT_RELEASE, 'Operador #' . get_current_user_id() . ': dupla adesão no formulário "Inscrever-se para promoções" (ofertas, novidades e cupons) conferida, sem descadastro ou supressão.', '', 'review');
            $wpdb->update(agme_table('contacts'), ['review_required' => 0, 'updated_at' => current_time('mysql', true)], ['id' => $c['id']]);
        }
    }
    return $report;
}

function agme_mint_rollback_extra()
{
    global $wpdb;
    $table = agme_table('archive');
    $out = ['liberacoes_desfeitas' => 0, 'campanhas_removidas' => 0, 'campanhas_mantidas' => 0, 'historico_removido' => 0];
    foreach ((array) $wpdb->get_col($wpdb->prepare('SELECT DISTINCT contact_id FROM ' . agme_table('consents') . " WHERE purpose='review' AND source=%s", AGME_MINT_RELEASE)) as $id) {
        $out['liberacoes_desfeitas'] += (int) $wpdb->update(agme_table('contacts'), ['review_required' => 1], ['id' => (int) $id, 'review_required' => 0]);
        $wpdb->delete(agme_table('consents'), ['contact_id' => (int) $id, 'purpose' => 'review', 'source' => AGME_MINT_RELEASE]);
    }
    foreach ((array) $wpdb->get_results("SELECT id,target_id FROM $table WHERE source_table='campaign_emails' AND target_id>0", ARRAY_A) as $row) {
        $c = agme_campaign_get($row['target_id']);
        if (!$c) continue;
        $template = agme_template((int) $c['template_id']);
        if ('draft' !== $c['status'] || 1 !== count($c['audit']) || ($template && 1 !== (int) $template['version'])) { $out['campanhas_mantidas']++; continue; }
        $wpdb->delete(agme_table('campaigns'), ['id' => $c['id']]);
        if ($template) {
            $wpdb->delete(agme_table('revisions'), ['template_id' => $template['id']]);
            $wpdb->delete(agme_table('templates'), ['id' => $template['id']]);
        }
        $out['campanhas_removidas']++;
    }
    // O histórico de contato mantido (ou de campanha mantida) continua como evidência.
    $out['historico_removido'] = $out['campanhas_mantidas'] ? 0 : (int) $wpdb->query("DELETE FROM $table WHERE contact_id=0");
    return $out;
}
