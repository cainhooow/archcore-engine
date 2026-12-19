<?php
/**
 * Modelos reutilizáveis: o documento editável (`doc`) é a fonte; `compiled` é só o HTML derivado do último
 * salvamento. Revisões, duplicação, importação/exportação, envio de teste e a API do editor.
 */

defined('ABSPATH') || exit;

const AGME_KINDS = ['email' => 'E-mail', 'header' => 'Cabeçalho', 'footer' => 'Rodapé'];
const AGME_REVISIONS_KEPT = 40;
const AGME_AUTOSAVE_WINDOW = 300;
const AGME_EXPORT_FORMAT = 'agme-template';

function agme_template($id)
{
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . agme_table('templates') . ' WHERE id=%d AND deleted=0', (int) $id), ARRAY_A);
    if (!$row) return null;
    $row['doc'] = agme_clean_doc(json_decode($row['doc'], true));
    $row['id'] = (int) $row['id'];
    $row['version'] = (int) $row['version'];
    return $row;
}

function agme_templates($kind = '')
{
    global $wpdb;
    $where = isset(AGME_KINDS[$kind]) ? $wpdb->prepare(' AND kind=%s', $kind) : '';
    return (array) $wpdb->get_results('SELECT id,kind,name,slug,version,updated_at FROM ' . agme_table('templates') . " WHERE deleted=0$where ORDER BY updated_at DESC, id DESC LIMIT 200", ARRAY_A);
}

/** Blocos de um cabeçalho ou rodapé reutilizável. */
function agme_partial_blocks($id)
{
    $t = agme_template($id);
    return $t && 'email' !== $t['kind'] ? $t['doc']['blocks'] : [];
}

function agme_template_name($name)
{
    return mb_substr(sanitize_text_field((string) $name), 0, 150) ?: 'Modelo sem nome';
}

/** HTML derivado, com as variáveis preservadas. Nunca é lido de volta pelo editor. */
function agme_compiled_html($doc)
{
    return agme_compile($doc)['html'];
}

function agme_add_revision($id, $version, $name, $doc, $type)
{
    global $wpdb;
    $t = agme_table('revisions');
    $user = get_current_user_id();
    $now = current_time('mysql', true);
    $data = ['version' => $version, 'name' => $name, 'doc' => wp_json_encode($doc), 'type' => $type, 'created_at' => $now];
    // Salvamentos automáticos seguidos da mesma pessoa viram um só ponto do histórico.
    $last = $wpdb->get_row($wpdb->prepare("SELECT id,type,user_id,created_at FROM $t WHERE template_id=%d ORDER BY id DESC LIMIT 1", $id), ARRAY_A);
    if ('auto' === $type && $last && 'auto' === $last['type'] && (int) $last['user_id'] === $user && strtotime($last['created_at'] . ' UTC') > time() - AGME_AUTOSAVE_WINDOW) {
        $wpdb->update($t, ['version' => $version, 'name' => $name, 'doc' => $data['doc']], ['id' => $last['id']]);
        return;
    }
    $wpdb->insert($t, $data + ['template_id' => $id, 'user_id' => $user]);
    $cut = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE template_id=%d ORDER BY id DESC LIMIT 1 OFFSET %d", $id, AGME_REVISIONS_KEPT));
    if ($cut) $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE template_id=%d AND id<=%d", $id, $cut));
}

/** @return int id criado */
function agme_create_template($name, $doc, $kind = 'email', $slug = '')
{
    global $wpdb;
    $kind = isset(AGME_KINDS[$kind]) ? $kind : 'email';
    $doc = agme_clean_doc($doc);
    $name = agme_template_name($name);
    $now = current_time('mysql', true);
    $ok = $wpdb->insert(agme_table('templates'), ['kind' => $kind, 'name' => $name, 'slug' => sanitize_title($slug), 'doc' => wp_json_encode($doc),
        'compiled' => agme_compiled_html($doc), 'version' => 1, 'updated_by' => get_current_user_id(), 'created_at' => $now, 'updated_at' => $now]);
    if (!$ok) return 0;
    $id = (int) $wpdb->insert_id;
    agme_add_revision($id, 1, $name, $doc, 'save');
    return $id;
}

/**
 * Grava somente se ninguém alterou desde a versão que o editor abriu.
 * @return int|WP_Error nova versão
 */
function agme_save_template($id, $doc, $name, $version, $type = 'auto')
{
    global $wpdb;
    $current = agme_template($id);
    if (!$current) return new WP_Error('agme_missing', 'Modelo não encontrado.', ['status' => 404]);
    $doc = agme_clean_doc($doc);
    $name = null === $name ? $current['name'] : agme_template_name($name);
    if (wp_json_encode($doc) === wp_json_encode($current['doc']) && $name === $current['name'] && 'auto' === $type) return $current['version'];
    $sql = 'UPDATE ' . agme_table('templates') . ' SET doc=%s, name=%s, version=version+1, updated_by=%d, updated_at=%s';
    $args = [wp_json_encode($doc), $name, get_current_user_id(), current_time('mysql', true)];
    if ('auto' !== $type) {
        $sql .= ', compiled=%s';
        $args[] = agme_compiled_html($doc);
    }
    array_push($args, (int) $id, (int) $version);
    $done = $wpdb->query($wpdb->prepare("$sql WHERE id=%d AND version=%d AND deleted=0", $args));
    if (1 !== $done) return new WP_Error('agme_conflict', 'Este modelo foi alterado em outra janela. Recarregue antes de continuar.', ['status' => 409]);
    agme_add_revision($id, (int) $version + 1, $name, $doc, $type);
    return (int) $version + 1;
}

function agme_revisions($id)
{
    global $wpdb;
    return (array) $wpdb->get_results($wpdb->prepare('SELECT id,version,name,type,user_id,created_at FROM ' . agme_table('revisions') . ' WHERE template_id=%d ORDER BY id DESC', $id), ARRAY_A);
}

/** Restaurar cria uma nova versão: o histórico nunca é reescrito. */
function agme_restore_revision($id, $revision, $version)
{
    global $wpdb;
    $r = $wpdb->get_row($wpdb->prepare('SELECT name,doc FROM ' . agme_table('revisions') . ' WHERE id=%d AND template_id=%d', $revision, $id), ARRAY_A);
    if (!$r) return new WP_Error('agme_missing', 'Revisão não encontrada.', ['status' => 404]);
    return agme_save_template($id, json_decode($r['doc'], true), $r['name'], $version, 'restore');
}

function agme_duplicate_template($id)
{
    $t = agme_template($id);
    return $t ? agme_create_template($t['name'] . ' (cópia)', $t['doc'], $t['kind']) : 0;
}

function agme_delete_template($id)
{
    global $wpdb;
    return 1 === $wpdb->update(agme_table('templates'), ['deleted' => 1, 'updated_at' => current_time('mysql', true)], ['id' => (int) $id]);
}

function agme_export_template($id)
{
    $t = agme_template($id);
    return $t ? ['format' => AGME_EXPORT_FORMAT, 'v' => 1, 'kind' => $t['kind'], 'name' => $t['name'], 'doc' => $t['doc']] : null;
}

/** @return int|WP_Error */
function agme_import_template($json)
{
    if (!is_string($json) || strlen($json) > 300000) return new WP_Error('agme_import', 'Arquivo grande demais.', ['status' => 400]);
    $data = json_decode($json, true, 16);
    if (!is_array($data) || AGME_EXPORT_FORMAT !== ($data['format'] ?? '') || 1 !== (int) ($data['v'] ?? 0) || !is_array($data['doc'] ?? null)) return new WP_Error('agme_import', 'O arquivo não é um modelo exportado por este editor.', ['status' => 400]);
    // Cabeçalho e rodapé reutilizáveis são desta instalação: o número de outra loja apontaria para outro conteúdo.
    $doc = $data['doc'];
    $doc['header'] = 'none' === ($doc['header'] ?? '') ? 'none' : 'brand';
    $doc['footer'] = 'brand';
    return agme_create_template($data['name'] ?? '', $doc, (string) ($data['kind'] ?? 'email')) ?: new WP_Error('agme_import', 'Não foi possível salvar.', ['status' => 500]);
}

/** Dados de exemplo para prévia e teste: contato fictício e produtos reais do catálogo. */
function agme_sample_vars()
{
    $ids = agme_source_ids('new', 2, []);
    $first = $ids ? wc_get_product($ids[0]) : null;
    return ['nome' => 'Cliente Teste', 'sobrenome' => '', 'product_ids' => $ids, 'produto' => $first ? html_entity_decode(wp_strip_all_tags($first->get_name()), ENT_QUOTES, 'UTF-8') : 'produto',
        'link_produto' => $first ? $first->get_permalink() : home_url('/'), 'link_carrinho' => function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/'), 'link_confirmacao' => home_url('/'), 'link_avaliacao' => home_url('/'), 'link_satisfacao' => home_url('/')];
}

/** Pendências que impedem o envio e avisos que não impedem. */
function agme_validate_doc($doc)
{
    $doc = agme_clean_doc($doc);
    $r = agme_compile($doc, ['vars' => agme_sample_vars(), 'unsubscribe' => home_url('/'), 'preferences' => home_url('/'), 'sample' => true]);
    $errors = [];
    $warnings = [];
    if ('' === trim($doc['subject'])) $errors[] = 'Informe o assunto.';
    if (!$doc['blocks']) $errors[] = 'O modelo não tem blocos.';
    foreach ($r['problems'] as $id => $message) $errors[$id] = $message;
    foreach ($r['warnings'] as $id => $message) $warnings[$id] = $message;
    if ('' === trim($doc['preheader'])) $warnings[] = 'Sem texto de pré-visualização.';
    if (strlen($r['html']) > 102000) $warnings[] = 'Mensagem acima de 102 KB: o Gmail corta o final.';
    preg_match_all('/\{\{\s*([a-z_]+)/', wp_json_encode($doc), $m);
    if ($unknown = array_diff(array_unique($m[1]), array_keys(AGME_TEXT_VARS + AGME_URL_VARS))) $errors[] = 'Variável desconhecida: ' . implode(', ', $unknown) . '.';
    // Texto de link com cara de endereço diferente do destino é lido como golpe pelos filtros.
    foreach ($doc['blocks'] as $block) {
        if (!preg_match_all('#<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', (string) ($block['props']['html'] ?? ''), $links, PREG_SET_ORDER)) continue;
        foreach ($links as $l) {
            $host = preg_replace('/^www\./', '', strtolower((string) wp_parse_url($l[1], PHP_URL_HOST)));
            if ($host && preg_match('/\b([a-z0-9-]+\.)+[a-z]{2,}\b/i', wp_strip_all_tags($l[2]), $shown) && preg_replace('/^www\./', '', strtolower($shown[0])) !== $host) $warnings[$block['id']] = 'O texto do link mostra um endereço diferente do destino.';
        }
    }
    return ['errors' => $errors, 'warnings' => $warnings];
}

/**
 * Teste de um modelo, somente para a lista de teste, pela fila normal (cotas e supressão valem).
 * @return int|WP_Error
 */
function agme_test_template($id, $email)
{
    $t = agme_template($id);
    $email = agme_email($email);
    if (!$t || 'email' !== $t['kind']) return new WP_Error('agme_missing', 'Modelo não encontrado.', ['status' => 404]);
    if (!$email || !in_array($email, agme_test_recipients(), true)) return new WP_Error('agme_test', 'Endereço fora da lista de teste.', ['status' => 400]);
    $check = agme_validate_doc($t['doc']);
    if ($check['errors']) return new WP_Error('agme_invalid', reset($check['errors']), ['status' => 400]);
    $contact = agme_upsert_contact($email, ['first_name' => 'Cliente Teste', 'source' => 'teste']);
    agme_add_group($contact, 'list', 'Teste interno');
    $doc = $t['doc'];
    $vars = agme_sample_vars();
    unset($vars['nome'], $vars['sobrenome']);
    return agme_enqueue($contact, 'tpl:' . $id . ':' . wp_generate_password(12, false), [
        'subject' => apply_filters('agme_test_subject_prefix', '[ARCHGTI TEST]') . ' ' . $doc['subject'], 'campaign' => $doc['campaign'] ?: 'teste-modelo', 'vars' => $vars,
    ] + $doc, 'test') ?: new WP_Error('agme_test', 'Não foi possível colocar o teste na fila.', ['status' => 500]);
}

/** Busca para os seletores do editor. */
function agme_catalog_search($type, $q, $ids = [])
{
    $q = mb_substr(sanitize_text_field((string) $q), 0, 80);
    $ids = array_slice(array_filter(array_map('absint', (array) $ids)), 0, 20);
    $out = [];
    if ('product' === $type) {
        if ($ids) $found = $ids;
        else {
            $store = \WC_Data_Store::load('product');
            $found = '' === $q ? wc_get_products(['limit' => 20, 'status' => 'publish', 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids']) : array_slice(array_filter($store->search_products($q, '', false, false, 40)), 0, 40);
        }
        foreach ($found as $id) {
            $p = wc_get_product($id);
            if (!$p || 'publish' !== $p->get_status()) continue;
            $out[] = ['id' => $p->get_id(), 'label' => html_entity_decode(wp_strip_all_tags($p->get_name()), ENT_QUOTES, 'UTF-8'), 'detail' => $p->is_in_stock() ? ($p->get_sku() ?: 'em estoque') : 'sem estoque', 'image' => (string) wp_get_attachment_image_url($p->get_image_id(), 'thumbnail')];
            if (count($out) >= 20) break;
        }
    } elseif ('coupon' === $type) {
        foreach (get_posts(['post_type' => 'shop_coupon', 'post_status' => 'publish', 's' => $q, 'numberposts' => 20]) as $post) {
            $coupon = new WC_Coupon($post->ID);
            $expires = $coupon->get_date_expires();
            $out[] = ['id' => $coupon->get_code(), 'label' => strtoupper($coupon->get_code()), 'detail' => $expires ? ($expires->getTimestamp() <= time() ? 'expirado' : 'até ' . wp_date('d/m/Y', $expires->getTimestamp())) : 'sem validade'];
        }
    } elseif ('campaign' === $type && function_exists('agce_campaign')) {
        foreach (get_posts(['post_type' => 'agce_campaign', 'post_status' => ['publish', 'draft'], 's' => $q, 'numberposts' => 30]) as $post) {
            $out[] = ['id' => $post->ID, 'label' => html_entity_decode(wp_strip_all_tags($post->post_title), ENT_QUOTES, 'UTF-8') ?: '(sem título)', 'detail' => agce_state(agce_campaign($post))];
        }
    }
    return $out;
}

add_action('rest_api_init', static function () {
    $can = static function () { return current_user_can(AGME_CAP); };
    $route = static function ($path, $methods, $callback) use ($can) {
        register_rest_route('agme/v1', $path, ['methods' => $methods, 'permission_callback' => $can, 'callback' => $callback]);
    };
    $found = static function ($id) { return agme_template($id) ?: new WP_Error('agme_missing', 'Modelo não encontrado.', ['status' => 404]); };
    $created = static function ($id) { return is_wp_error($id) ? $id : ($id ? ['id' => $id] : new WP_Error('agme_save', 'Não foi possível criar o modelo.', ['status' => 400])); };

    $route('/templates', 'GET', static function () { return agme_templates(); });
    $route('/templates', 'POST', static function (WP_REST_Request $r) use ($created) {
        $starter = agme_starters()[(string) $r->get_param('starter')] ?? null;
        if ($starter) return $created(agme_create_template($starter['name'], $starter['doc'], 'email', (string) $r->get_param('starter')));
        $kind = (string) $r->get_param('kind') ?: 'email';
        return $created(agme_create_template($r->get_param('name') ?: 'Novo modelo', ['subject' => '', 'blocks' => []], $kind));
    });
    $route('/templates/import', 'POST', static function (WP_REST_Request $r) use ($created) { return $created(agme_import_template($r->get_param('json'))); });
    $route('/templates/(?P<id>\d+)', 'GET', static function (WP_REST_Request $r) use ($found) {
        $t = $found((int) $r['id']);
        if (!is_wp_error($t)) unset($t['compiled']);
        return $t;
    });
    $route('/templates/(?P<id>\d+)', 'PUT', static function (WP_REST_Request $r) {
        if (!is_array($r->get_param('doc'))) return new WP_Error('agme_doc', 'Documento ausente.', ['status' => 400]);
        $v = agme_save_template((int) $r['id'], $r->get_param('doc'), $r->get_param('name'), (int) $r->get_param('version'), $r->get_param('manual') ? 'save' : 'auto');
        return is_wp_error($v) ? $v : ['version' => $v];
    });
    $route('/templates/(?P<id>\d+)', 'DELETE', static function (WP_REST_Request $r) { return ['deleted' => agme_delete_template((int) $r['id'])]; });
    $route('/templates/(?P<id>\d+)/duplicate', 'POST', static function (WP_REST_Request $r) use ($created) { return $created(agme_duplicate_template((int) $r['id'])); });
    $route('/templates/(?P<id>\d+)/revisions', 'GET', static function (WP_REST_Request $r) {
        return array_map(static function ($v) {
            $user = get_userdata((int) $v['user_id']);
            return ['id' => (int) $v['id'], 'version' => (int) $v['version'], 'type' => $v['type'], 'when' => get_date_from_gmt($v['created_at'], 'd/m/Y H:i'), 'who' => $user ? $user->display_name : ''];
        }, agme_revisions((int) $r['id']));
    });
    $route('/templates/(?P<id>\d+)/restore', 'POST', static function (WP_REST_Request $r) {
        $v = agme_restore_revision((int) $r['id'], (int) $r->get_param('revision'), (int) $r->get_param('version'));
        return is_wp_error($v) ? $v : ['version' => $v];
    });
    $route('/templates/(?P<id>\d+)/export', 'GET', static function (WP_REST_Request $r) use ($found) {
        $t = $found((int) $r['id']);
        return is_wp_error($t) ? $t : ['file' => agme_export_template($t['id']), 'html' => agme_compiled_html($t['doc'])];
    });
    $route('/templates/(?P<id>\d+)/test', 'POST', static function (WP_REST_Request $r) {
        $id = agme_test_template((int) $r['id'], sanitize_email((string) $r->get_param('email')));
        return is_wp_error($id) ? $id : ['queued' => $id];
    });
    $route('/render', 'POST', static function (WP_REST_Request $r) {
        $doc = (array) $r->get_param('doc');
        $out = agme_compile($doc, ['vars' => agme_sample_vars(), 'unsubscribe' => home_url('/#descadastro'), 'preferences' => home_url('/#preferencias'), 'reason' => agme_reason_line('marketing'), 'sample' => true, 'fragments' => true]);
        $check = agme_validate_doc($doc);
        return ['subject' => $out['subject'], 'html' => $out['html'], 'text' => $out['text'], 'fragments' => (object) $out['fragments'], 'header_html' => $out['header_html'], 'footer_html' => $out['footer_html'],
            'errors' => (object) $check['errors'], 'warnings' => (object) $check['warnings'], 'doc' => agme_clean_doc($doc)];
    });
    $route('/catalog', 'GET', static function (WP_REST_Request $r) {
        return agme_catalog_search((string) $r->get_param('type'), $r->get_param('q'), wp_parse_id_list($r->get_param('ids') ?: []));
    });
});
