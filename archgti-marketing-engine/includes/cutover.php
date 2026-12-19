<?php
/**
 * Corte reversível do Mail Mint. Desativa o plugin sem apagar nada; não muda o modo de envio nem ativa fluxo.
 * Antes de religar, as supressões daqui são devolvidas ao Mail Mint (apenas para restringir), para ele não enviar a
 * quem pediu para não receber depois do corte.
 *
 * Uso: wp agme cutover status | apply --yes | rollback --yes
 */

defined('ABSPATH') || exit;

const AGME_MINT_PLUGIN = 'mail-mint/mail-mint.php';
const AGME_MINT_STATUS_FOR = ['complaint' => 'complained', 'bounce' => 'bounced'];

/** Somente leitura. @return array{active:bool,blockers:string[],warnings:string[],contacts:int,missing:int,unsuppressed:int} */
function agme_cutover_status()
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $p = $wpdb->prefix;
    $out = ['active' => is_plugin_active(AGME_MINT_PLUGIN), 'blockers' => [], 'warnings' => [], 'contacts' => 0, 'missing' => 0, 'unsuppressed' => 0];
    $has = static function ($table) use ($wpdb) { return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table; };
    if (!$has("{$p}mint_contacts")) { $out['blockers'][] = 'tabelas do Mail Mint ausentes'; return $out; }
    for ($after = 0; $rows = $wpdb->get_results($wpdb->prepare("SELECT id,email,status FROM {$p}mint_contacts WHERE id>%d ORDER BY id LIMIT 500", $after), ARRAY_A); $after = (int) end($rows)['id']) {
        foreach ($rows as $r) {
            if (!($email = agme_email($r['email']))) continue;
            $out['contacts']++;
            $erased = in_array('erasure', agme_suppressions($email), true);
            if (!$erased && !agme_get_contact($email)) $out['missing']++;
            if (in_array($r['status'], ['unsubscribed', 'bounced', 'complained'], true) && !agme_suppressions($email)) $out['unsuppressed']++;
        }
    }
    // Envio em andamento no Mail Mint seria interrompido agora e retomado no retorno: resolver antes.
    if ($has("{$p}mint_campaigns") && ($n = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}mint_campaigns WHERE status NOT IN ('draft','archived','suspended','completed')"))) $out['blockers'][] = "$n campanha(s) do Mail Mint em andamento ou agendada(s)";
    if ($has("{$p}mint_automations") && ($n = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}mint_automations WHERE status='active'"))) $out['blockers'][] = "$n automação(ões) ativa(s) no Mail Mint";
    if ($has("{$p}mint_forms") && ($n = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}mint_forms WHERE status='published'"))) $out['warnings'][] = "$n formulário(s) do Mail Mint publicado(s) deixarão de funcionar";
    if ($n = count(agme_mint_form_places())) $out['warnings'][] = "$n local(is) publicado(s) ainda com formulário do Mail Mint (wp agme forms status)";
    if ('live' !== agme_settings()['mode']) $out['warnings'][] = 'o Marketing continua em modo de teste: após o corte nenhum e-mail promocional chega a clientes';
    return $out;
}

/** @return true|WP_Error */
function agme_cutover_apply()
{
    $s = agme_cutover_status();
    if (!$s['active'] && get_option('agme_cutover')) return new WP_Error('agme_cutover', 'O corte já está registrado.');
    if ($s['blockers']) return new WP_Error('agme_cutover', 'Corte bloqueado: ' . implode('; ', $s['blockers']));
    $report = agme_mint_migrate(true);
    if (isset($report['erro'])) return new WP_Error('agme_cutover', $report['erro']);
    $s = agme_cutover_status();
    if ($s['missing'] || $s['unsuppressed']) return new WP_Error('agme_cutover', "Conferência falhou: {$s['missing']} contato(s) ausente(s) e {$s['unsuppressed']} supressão(ões) pendente(s). Mail Mint mantido ativo.");
    update_option('agme_cutover', ['when' => current_time('mysql', true), 'user' => get_current_user_id(), 'was_active' => $s['active'], 'network' => is_plugin_active_for_network(AGME_MINT_PLUGIN)], false);
    deactivate_plugins(AGME_MINT_PLUGIN);
    return is_plugin_active(AGME_MINT_PLUGIN) ? new WP_Error('agme_cutover', 'Não foi possível desativar o Mail Mint.') : true;
}

/** @return int|WP_Error contatos restringidos no Mail Mint antes de religar */
function agme_cutover_rollback()
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $state = get_option('agme_cutover');
    if (!$state) return new WP_Error('agme_cutover', 'Não há corte registrado para desfazer.');
    $t = "{$wpdb->prefix}mint_contacts";
    $n = 0;
    for ($after = 0; $rows = $wpdb->get_results($wpdb->prepare("SELECT id,email,status FROM $t WHERE id>%d ORDER BY id LIMIT 500", $after), ARRAY_A); $after = (int) end($rows)['id']) {
        foreach ($rows as $r) {
            if (!($email = agme_email($r['email'])) || in_array($r['status'], ['unsubscribed', 'bounced', 'complained'], true)) continue;
            $why = agme_suppressions($email);
            $c = agme_get_contact($email);
            if (!$why && !($c && 'revoked' === agme_consent_state($c['id']))) continue;
            $status = 'unsubscribed';
            foreach (AGME_MINT_STATUS_FOR as $reason => $mint) if (in_array($reason, $why, true)) { $status = $mint; break; }
            // Falhando a gravação, o Mail Mint não é religado: ele voltaria a enviar a quem recusou.
            if (false === $wpdb->update($t, ['status' => $status], ['id' => $r['id']])) return new WP_Error('agme_cutover', 'Não foi possível devolver as supressões ao Mail Mint; ele continua desativado.');
            $n++;
        }
    }
    // Se já estava desativado antes do corte, o retorno só devolve as supressões; religar é decisão à parte.
    $r = ($state['was_active'] ?? true) ? activate_plugin(AGME_MINT_PLUGIN, '', !empty($state['network'])) : null;
    if (is_wp_error($r)) return $r;
    delete_option('agme_cutover');
    return $n;
}

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    WP_CLI::add_command('agme cutover', static function ($args, $assoc) {
        $do = $args[0] ?? 'status';
        if ('status' === $do) {
            foreach (agme_cutover_status() as $k => $v) WP_CLI::line("$k: " . (is_array($v) ? implode('; ', $v) : (int) $v));
            return;
        }
        if (!in_array($do, ['apply', 'rollback'], true) || !isset($assoc['yes'])) WP_CLI::error('Use: wp agme cutover status | apply --yes | rollback --yes');
        $r = 'apply' === $do ? agme_cutover_apply() : agme_cutover_rollback();
        if (is_wp_error($r)) WP_CLI::error($r->get_error_message());
        WP_CLI::success('apply' === $do ? 'Corte registrado: Mail Mint desativado; nada foi apagado.' : "Corte desfeito; $r contato(s) restringido(s) no Mail Mint.");
    });
}
