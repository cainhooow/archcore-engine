<?php
/**
 * Inventário e troca reversível dos formulários do Mail Mint pelo [agme_inscricao].
 * Só troca o shortcode [mintmrm] escrito em páginas e dados do Elementor. Popups e blocos do Mint são apenas listados.
 * A gravação é direta e literal: salvar pelo WordPress ou pelo Elementor sem usuário filtraria o restante do documento.
 *
 * Uso: wp agme forms status | replace --yes | rollback --yes
 */

defined('ABSPATH') || exit;

const AGME_MINT_SHORTCODE = '/\[mintmrm\b[^\]]*\]/';

/** Locais publicados com formulário do Mint. @return array[] ['post' => id, 'field' => content|elementor, 'value' => texto] */
function agme_mint_form_places()
{
    global $wpdb;
    $live = "p.post_status IN ('publish','private') AND p.post_type<>'revision'";
    $out = [];
    foreach ($wpdb->get_results("SELECT p.ID id, p.post_content v FROM {$wpdb->posts} p WHERE $live AND (p.post_content LIKE '%[mintmrm%' OR p.post_content LIKE '%<!-- wp:mrm/%')") as $r) $out[] = ['post' => (int) $r->id, 'field' => 'content', 'value' => $r->v];
    foreach ($wpdb->get_results("SELECT p.ID id, m.meta_value v FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE $live AND m.meta_key='_elementor_data' AND m.meta_value LIKE '%mintmrm%'") as $r) $out[] = ['post' => (int) $r->id, 'field' => 'elementor', 'value' => $r->v];
    return $out;
}

/** Somente leitura. @return array{forms:array[],places:array[]} */
function agme_mint_form_inventory()
{
    global $wpdb;
    $p = $wpdb->prefix;
    $forms = [];
    if (agme_table_exists("{$p}mint_forms")) {
        foreach ($wpdb->get_results("SELECT id,title,status FROM {$p}mint_forms ORDER BY id") as $f) {
            $meta = json_decode((string) maybe_unserialize($wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$p}mint_form_meta WHERE form_id=%d AND meta_key='settings'", $f->id))), true);
            $forms[] = ['id' => (int) $f->id, 'title' => $f->title, 'status' => $f->status, 'position' => (string) ($meta['settings']['form_layout']['form_position'] ?? '')];
        }
    }
    $places = [];
    foreach (agme_mint_form_places() as $place) {
        $places[] = ['post' => $place['post'], 'field' => $place['field'], 'shortcodes' => (int) preg_match_all(AGME_MINT_SHORTCODE, $place['value'])];
    }
    return ['forms' => $forms, 'places' => $places];
}

function agme_mint_form_write($post_id, $field, $value)
{
    global $wpdb;
    $ok = 'content' === $field
        ? $wpdb->update($wpdb->posts, ['post_content' => $value], ['ID' => $post_id])
        : $wpdb->update($wpdb->postmeta, ['meta_value' => $value], ['post_id' => $post_id, 'meta_key' => '_elementor_data']);
    delete_post_meta($post_id, '_elementor_element_cache');
    clean_post_cache($post_id);
    do_action('litespeed_purge_post', $post_id);
    return false !== $ok;
}

function agme_mint_form_read($post_id, $field)
{
    global $wpdb;
    return (string) ('content' === $field
        ? $wpdb->get_var($wpdb->prepare("SELECT post_content FROM {$wpdb->posts} WHERE ID=%d", $post_id))
        : $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_elementor_data'", $post_id)));
}

/** @return int|WP_Error locais trocados */
function agme_mint_forms_replace()
{
    if (!agme_signup_available()) return new WP_Error('agme_forms', 'Publique a política de privacidade antes: sem ela o formulário próprio não aparece.');
    // Em modo de teste o visitante ficaria sem formulário nenhum.
    if (!agme_signup_open()) return new WP_Error('agme_forms', 'A inscrição pública está fechada: o formulário novo só apareceria para a equipe.');
    $backup = (array) get_option('agme_forms_backup', []);
    $n = 0;
    foreach (agme_mint_form_places() as $place) {
        $new = preg_replace(AGME_MINT_SHORTCODE, '[agme_inscricao]', $place['value']);
        $key = $place['post'] . ':' . $place['field'];
        if ($new === $place['value'] || isset($backup[$key])) continue;
        // A cópia é gravada antes da troca.
        $backup[$key] = ['before' => base64_encode($place['value']), 'after' => hash('sha256', $new)];
        update_option('agme_forms_backup', $backup, false);
        if (!agme_mint_form_write($place['post'], $place['field'], $new)) return new WP_Error('agme_forms', "Falha ao gravar $key; execute o rollback.");
        $n++;
    }
    return $n;
}

/** Restaura somente o que não foi editado depois da troca. @return array{restored:int,kept:string[]} */
function agme_mint_forms_rollback()
{
    $backup = (array) get_option('agme_forms_backup', []);
    $out = ['restored' => 0, 'kept' => []];
    foreach ($backup as $key => $row) {
        [$post, $field] = explode(':', $key);
        $before = base64_decode($row['before']);
        $now = agme_mint_form_read((int) $post, $field);
        if ($now !== $before && (hash('sha256', $now) !== $row['after'] || !agme_mint_form_write((int) $post, $field, $before))) {
            $out['kept'][] = $key;
            continue;
        }
        unset($backup[$key]);
        $out['restored']++;
    }
    $backup ? update_option('agme_forms_backup', $backup, false) : delete_option('agme_forms_backup');
    return $out;
}

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    WP_CLI::add_command('agme forms', static function ($args, $assoc) {
        $do = $args[0] ?? 'status';
        if ('status' === $do) {
            WP_CLI::line(wp_json_encode(agme_mint_form_inventory(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return;
        }
        if (!in_array($do, ['replace', 'rollback'], true) || !isset($assoc['yes'])) WP_CLI::error('Use: wp agme forms status | replace --yes | rollback --yes');
        $r = 'replace' === $do ? agme_mint_forms_replace() : agme_mint_forms_rollback();
        if (is_wp_error($r)) WP_CLI::error($r->get_error_message());
        WP_CLI::success('replace' === $do ? "$r local(is) trocado(s)." : $r['restored'] . ' restaurado(s); mantidos por edição posterior: ' . (implode(', ', $r['kept']) ?: 'nenhum') . '.');
    });
}
