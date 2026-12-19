<?php
/**
 * Busca limitada e paginada para os seletores administrativos de campanha (produtos, variações, categorias, marcas),
 * duplicação de campanha e saúde do Analytics. A apresentação fica no ArchPanel (src/Opportunities.php).
 */

defined('ABSPATH') || exit;

const AGCE_SEARCH_PAGE = 20;

function agce_pick_item($type, $id)
{
    if ('category' === $type || 'brand' === $type) {
        $term = get_term((int) $id, 'category' === $type ? 'product_cat' : 'product_brand');
        if (!$term || is_wp_error($term)) return null;
        return ['id' => (int) $term->term_id, 'label' => html_entity_decode($term->name, ENT_QUOTES, 'UTF-8'), 'meta' => $term->count . ' produto(s)', 'thumb' => ''];
    }
    $product = wc_get_product((int) $id);
    if (!$product) return null;
    $thumb = $product->get_image_id() ? wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') : '';
    $stock = ['instock' => 'Em estoque', 'outofstock' => 'Esgotado', 'onbackorder' => 'Sob encomenda'][$product->get_stock_status()] ?? $product->get_stock_status();
    $meta = array_filter([$product->get_sku() ? 'SKU ' . $product->get_sku() : '', $stock, 'publish' === $product->get_status() ? '' : 'Não publicado']);
    return ['id' => $product->get_id(), 'label' => html_entity_decode(wp_strip_all_tags($product->get_name()), ENT_QUOTES, 'UTF-8'), 'meta' => implode(' · ', $meta), 'thumb' => (string) $thumb];
}

/** @return array{items:array,more:bool} */
function agce_search($type, $q = '', $page = 1, $parent = 0)
{
    $q = mb_substr(trim((string) $q), 0, 80);
    $offset = (max(1, min(50, (int) $page)) - 1) * AGCE_SEARCH_PAGE;
    $drill = false;
    if ('category' === $type || 'brand' === $type) {
        $taxonomy = 'category' === $type ? 'product_cat' : 'product_brand';
        $ids = taxonomy_exists($taxonomy) ? get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'fields' => 'ids', 'search' => $q, 'number' => AGCE_SEARCH_PAGE + 1, 'offset' => $offset]) : [];
        $ids = is_wp_error($ids) ? [] : $ids;
    } elseif ('variation' === $type && $parent) {
        $product = wc_get_product((int) $parent);
        $ids = $product && $product->is_type('variable') ? array_slice($product->get_children(), $offset, AGCE_SEARCH_PAGE + 1) : [];
        $type = 'product';
    } elseif (in_array($type, ['product', 'variation'], true)) {
        // Para variação, o primeiro passo é escolher o produto variável.
        $drill = 'variation' === $type;
        $args = ['post_type' => 'product', 'post_status' => ['publish', 'draft', 'private'], 'fields' => 'ids', 'posts_per_page' => AGCE_SEARCH_PAGE + 1, 'offset' => $offset, 'no_found_rows' => true];
        if ($drill) $args['tax_query'] = [['taxonomy' => 'product_type', 'field' => 'slug', 'terms' => 'variable']];
        if ('' !== $q) {
            // Nome e SKU (inclusive de variações, que devolvem o produto pai).
            $found = array_map(static function ($id) { return wp_get_post_parent_id($id) ?: $id; }, array_filter(WC_Data_Store::load('product')->search_products($q, '', true, true, 200)));
            $args['post__in'] = array_values(array_unique($found)) ?: [0];
        }
        $ids = get_posts($args);
    } else {
        $ids = [];
    }
    $items = [];
    foreach (array_slice($ids, 0, AGCE_SEARCH_PAGE) as $id) {
        if ($item = agce_pick_item($type, $id)) $items[] = $item + ($drill ? ['drill' => true] : []);
    }
    return ['items' => $items, 'more' => count($ids) > AGCE_SEARCH_PAGE];
}

add_action('rest_api_init', static function () {
    register_rest_route('agce/v1', '/search', [
        'methods' => 'GET', 'permission_callback' => static function () { return current_user_can('manage_woocommerce'); },
        'args' => ['type' => ['type' => 'string', 'required' => true, 'enum' => ['product', 'variation', 'category', 'brand']], 'q' => ['type' => 'string', 'default' => ''], 'page' => ['type' => 'integer', 'default' => 1], 'parent' => ['type' => 'integer', 'default' => 0]],
        'callback' => static function (WP_REST_Request $r) { return agce_search($r['type'], $r['q'], $r['page'], $r['parent']); },
    ]);
});

/** Cópia em rascunho, com as mesmas regras. */
function agce_duplicate_campaign($id)
{
    $post = get_post($id);
    if (!$post || 'agce_campaign' !== $post->post_type) return 0;
    $meta = [];
    foreach (array_keys(agce_meta_schema()) as $key) $meta[$key] = (string) get_post_meta($id, $key, true);
    return (int) wp_insert_post(wp_slash(['post_type' => 'agce_campaign', 'post_status' => 'draft', 'post_title' => $post->post_title . ' (cópia)', 'post_content' => $post->post_content, 'meta_input' => $meta]));
}

add_action('admin_post_agce_duplicate', static function () {
    $id = absint($_GET['campaign'] ?? 0);
    if (!current_user_can('manage_woocommerce') || 'agce_campaign' !== get_post_type($id)) wp_die('Sem permissão.', '', ['response' => 403]);
    check_admin_referer('agce_duplicate_' . $id);
    $copy = agce_duplicate_campaign($id);
    wp_safe_redirect(agce_panel_url(['route' => 'opportunity', 'id' => $copy]));
    exit;
});

/** Situação do Analytics sem expor o segredo. */
function agce_ga4_health()
{
    $s = agce_ga4_settings();
    $raw = (array) get_option('agce_ga4', []);
    $pending = function_exists('as_get_scheduled_actions') ? count(as_get_scheduled_actions(['hook' => 'agce_ga4_send', 'status' => 'pending', 'per_page' => 50], 'ids')) : 0;
    return [
        'id' => $s['id'], 'since' => (int) $s['since'], 'pending' => $pending, 'last' => (int) get_option('agce_ga4_last'),
        'server' => '' !== $s['secret'],
        'stale_secret_for' => '' === $s['secret'] && !empty($raw['secret']) ? (string) ($raw['secret_for'] ?? '') : '',
    ];
}

add_action('admin_post_agce_panel_ga4', static function () {
    if (!current_user_can('manage_woocommerce')) wp_die('Sem permissão.', '', ['response' => 403]);
    check_admin_referer('agce_panel_ga4');
    $id = strtoupper(sanitize_text_field(wp_unslash($_POST['ga4_id'] ?? '')));
    // ID inválido não apaga a configuração em uso.
    if (preg_match('/^G-[A-Z0-9]{6,12}$/D', $id)) {
        agce_ga4_save($id, sanitize_text_field(wp_unslash($_POST['ga4_secret'] ?? '')));
        agce_purge();
        $done = ['saved' => 1];
    } else {
        $done = ['invalid' => 1];
    }
    wp_safe_redirect(agce_panel_url(['route' => 'opportunities', 'view' => 'settings'] + $done));
    exit;
});
