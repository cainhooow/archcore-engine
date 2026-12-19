<?php
/** Modelo de campanha. Contrato administrativo: CPT e metadados expostos na REST API (wp/v2/agce-campaigns). */

defined('ABSPATH') || exit;

const AGCE_PLACEMENTS = ['home' => 'Página inicial', 'category' => 'Páginas de categoria e marca', 'product' => 'Página do produto', 'variation' => 'Seletor de variação', 'cart' => 'Carrinho', 'center' => 'Central de oportunidades', 'shortcode' => 'Shortcode [agce_slot]'];
const AGCE_TYPES = ['geral' => 'Campanha geral', 'relampago' => 'Oferta relâmpago', 'tempo_limitado' => 'Promoção por tempo limitado', 'lancamento' => 'Lançamento', 'categoria' => 'Promoção de categoria', 'marca' => 'Promoção de marca', 'produto' => 'Promoção de produto', 'variacao' => 'Oportunidade de variação', 'reducao_preco' => 'Redução de preço', 'reposicao' => 'Reposição', 'cupom' => 'Cupom', 'sazonal' => 'Sazonal', 'fidelidade' => 'Fidelidade (quem já comprou)'];

function agce_meta_schema()
{
    $text = 'sanitize_text_field';
    $ids = static function ($v) { return implode(',', array_slice(array_filter(array_unique(array_map('absint', explode(',', is_scalar($v) ? (string) $v : '')))), 0, 200)); };
    $date = static function ($v) { return is_string($v) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d$/D', $v) ? $v : ''; };
    return [
        '_agce_type' => ['string', static function ($v) { return isset(AGCE_TYPES[$v]) ? $v : 'geral'; }],
        '_agce_paused' => ['string', static function ($v) { return $v ? '1' : ''; }],
        '_agce_start' => ['string', $date],
        '_agce_end' => ['string', $date],
        '_agce_priority' => ['string', static function ($v) { return (string) min(100, absint($v)); }],
        // Um ou mais locais separados por vírgula.
        '_agce_placement' => ['string', static function ($v) { return implode(',', array_intersect(array_keys(AGCE_PLACEMENTS), array_map('trim', explode(',', is_scalar($v) ? (string) $v : '')))) ?: 'product'; }],
        '_agce_products' => ['string', $ids],
        '_agce_categories' => ['string', $ids],
        '_agce_brands' => ['string', $ids],
        '_agce_variations' => ['string', $ids],
        '_agce_audience' => ['string', static function ($v) { return 'cliente' === $v ? 'cliente' : ''; }],
        '_agce_open' => ['string', static function ($v) { return 'auto' === $v ? 'auto' : 'click'; }],
        '_agce_max_views' => ['string', static function ($v) { return (string) min(50, absint($v)); }],
        '_agce_coupon' => ['string', static function ($v) { return wc_format_coupon_code((string) $v); }],
        '_agce_cta_label' => ['string', $text],
        '_agce_cta_url' => ['string', static function ($v) { return esc_url_raw((string) $v, ['https', 'http']); }],
        '_agce_whatsapp' => ['string', static function ($v) { $d = preg_replace('/\D/', '', (string) $v); return strlen($d) >= 10 && strlen($d) <= 15 ? $d : ''; }],
        '_agce_form' => ['string', static function ($v) { return (string) absint($v); }],
        '_agce_dismiss_days' => ['string', static function ($v) { return (string) min(90, absint($v)); }],
    ];
}

add_action('init', static function () {
    $cap = 'manage_woocommerce';
    register_post_type('agce_campaign', [
        'labels' => ['name' => 'Campanhas', 'singular_name' => 'Campanha', 'add_new_item' => 'Nova campanha', 'edit_item' => 'Editar campanha', 'menu_name' => 'Campanhas'],
        'public' => false, 'show_ui' => true, 'show_in_menu' => 'woocommerce', 'show_in_rest' => true, 'rest_base' => 'agce-campaigns',
        'supports' => ['title', 'editor', 'custom-fields'], 'map_meta_cap' => true,
        'capabilities' => array_fill_keys(['edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_others_posts', 'delete_published_posts', 'delete_private_posts', 'edit_published_posts', 'edit_private_posts', 'create_posts'], $cap),
    ]);
    foreach (agce_meta_schema() as $key => $def) {
        register_post_meta('agce_campaign', $key, [
            'type' => $def[0], 'single' => true, 'sanitize_callback' => $def[1], 'show_in_rest' => true,
            'auth_callback' => static function () use ($cap) { return current_user_can($cap); },
        ]);
    }
    // A REST de um CPT privado só pode ser lida por quem administra a loja.
});

add_filter('rest_pre_dispatch', static function ($result, $server, $request) {
    if (0 === strpos($request->get_route(), '/wp/v2/agce-campaigns') && !current_user_can('manage_woocommerce')) {
        return new WP_Error('agce_forbidden', 'Sem permissão.', ['status' => rest_authorization_required_code()]);
    }
    return $result;
}, 10, 3);

function agce_timestamp($local)
{
    if (!$local) return 0;
    $date = date_create_immutable_from_format('Y-m-d\TH:i', $local, wp_timezone());
    return $date ? $date->getTimestamp() : 0;
}

function agce_campaign($post)
{
    $m = static function ($k) use ($post) { return (string) get_post_meta($post->ID, '_agce_' . $k, true); };
    $csv = static function ($v) { return array_values(array_filter(array_map('absint', explode(',', $v)))); };
    $type = $m('type') ?: 'geral';
    return [
        'id' => $post->ID, 'post_status' => $post->post_status, 'title' => $post->post_title, 'text' => $post->post_content, 'type' => $type,
        'paused' => '1' === $m('paused'), 'start' => agce_timestamp($m('start')), 'end' => agce_timestamp($m('end')),
        'priority' => (int) $m('priority'), 'placements' => explode(',', $m('placement') ?: 'product'),
        'products' => $csv($m('products')), 'categories' => $csv($m('categories')), 'brands' => $csv($m('brands')), 'variations' => $csv($m('variations')),
        'audience' => 'fidelidade' === $type ? 'cliente' : $m('audience'), 'max_views' => (int) $m('max_views'), 'open' => $m('open') ?: 'click',
        'coupon' => $m('coupon'), 'cta_label' => $m('cta_label'), 'cta_url' => $m('cta_url'), 'whatsapp' => $m('whatsapp'),
        'dismiss_days' => (int) $m('dismiss_days'), 'form' => (int) $m('form'),
    ];
}

/** Cupom nativo é a única fonte da condição comercial: se ele não vale, a campanha não aparece. */
function agce_coupon_problem($code)
{
    if ('' === $code) return '';
    $coupon = new WC_Coupon($code);
    if (!$coupon->get_id() || 'publish' !== get_post_status($coupon->get_id())) return 'cupom inexistente ou não publicado';
    if ($coupon->get_date_expires() && $coupon->get_date_expires()->getTimestamp() <= time()) return 'cupom expirado';
    if ($coupon->get_usage_limit() && $coupon->get_usage_count() >= $coupon->get_usage_limit()) return 'cupom esgotado';
    return '';
}

/** Condições que o tipo exige: sem elas a campanha não aparece (nada de urgência ou desconto fictício). */
function agce_problem($c)
{
    if ($problem = agce_coupon_problem($c['coupon'])) return $problem;
    $type = $c['type'] ?? 'geral';
    if (in_array($type, ['relampago', 'tempo_limitado'], true) && !$c['end']) return 'este tipo exige data de término real';
    if ('cupom' === $type && '' === $c['coupon']) return 'informe um cupom do WooCommerce';
    if ('variacao' === $type && empty($c['variations'])) return 'informe os IDs das variações';
    if (agce_needs_sale($c) && !agce_has_sale($c)) return 'nenhum produto do alvo está em promoção no WooCommerce';
    return '';
}

function agce_needs_sale($c)
{
    return in_array($c['type'] ?? '', ['relampago', 'reducao_preco'], true) && '' === $c['coupon'];
}

function agce_has_sale($c)
{
    $sale = wc_get_product_ids_on_sale();
    if (empty($c['products']) && empty($c['variations']) && empty($c['categories']) && empty($c['brands'])) return (bool) $sale;
    if (array_intersect($sale, array_merge($c['products'] ?? [], $c['variations'] ?? []))) return true;
    foreach (['product_cat' => $c['categories'] ?? [], 'product_brand' => $c['brands'] ?? []] as $taxonomy => $terms) {
        if ($terms && $sale && get_posts(['post_type' => 'product', 'post__in' => $sale, 'numberposts' => 1, 'fields' => 'ids', 'tax_query' => [['taxonomy' => $taxonomy, 'terms' => $terms]]])) return true;
    }
    return false;
}

function agce_state($c, $now = null)
{
    $now = $now ?: time();
    if ('publish' !== $c['post_status']) return 'rascunho';
    if ($c['paused']) return 'pausada';
    if ($c['end'] && $now >= $c['end']) return 'expirada';
    if ($c['start'] && $now < $c['start']) return 'agendada';
    return agce_problem($c) ? 'bloqueada' : 'ativa';
}

function agce_targeted($c)
{
    return $c['products'] || $c['categories'] || $c['brands'] || $c['variations'];
}

function agce_matches_product($c, $product)
{
    if (agce_targeted($c)) {
        $id = $product->get_id();
        $hit = in_array($id, $c['products'], true)
            || array_intersect(wc_get_product_cat_ids($id), $c['categories'])
            || ($c['brands'] && has_term($c['brands'], 'product_brand', $id))
            || ($c['variations'] && $product->is_type('variable') && array_intersect($product->get_children(), $c['variations']));
        if (!$hit) return false;
    }
    // Não anuncia cupom em produto que o próprio cupom recusaria.
    if ($c['coupon']) {
        $coupon = new WC_Coupon($c['coupon']);
        if ($coupon->is_type(['percent', 'fixed_product']) && !$coupon->is_valid_for_product($product)) return false;
        if ($coupon->get_exclude_sale_items() && $product->is_on_sale()) return false;
    }
    if (agce_needs_sale($c) && !$product->is_on_sale()) return false;
    return $product->is_in_stock();
}

function agce_matches_term($c, $term)
{
    if (!agce_targeted($c)) return true;
    $ids = array_merge([$term->term_id], get_ancestors($term->term_id, $term->taxonomy, 'taxonomy'));
    $wanted = 'product_brand' === $term->taxonomy ? $c['brands'] : $c['categories'];
    return (bool) array_intersect($ids, $wanted);
}

/** Elegibilidade do visitante. Campanhas restritas a clientes nunca entram em páginas anônimas (cacheadas). */
function agce_audience_ok($c)
{
    if ('cliente' !== $c['audience']) return true;
    return is_user_logged_in() && wc_get_customer_order_count(get_current_user_id()) > 0;
}

function agce_all_campaigns()
{
    static $all = null;
    if (null === $all) {
        $all = array_map('agce_campaign', get_posts(['post_type' => 'agce_campaign', 'post_status' => 'publish', 'numberposts' => 50, 'suppress_filters' => false]));
        usort($all, static function ($a, $b) { return [$b['priority'], $a['id']] <=> [$a['priority'], $b['id']]; });
    }
    return $all;
}

/**
 * Campanhas ativas para o local, por prioridade.
 * Contexto: WC_Product (produto/variação), WP_Term (categoria/marca), array de produtos (carrinho) ou null (home/central).
 */
function agce_eligible($placement, $context = null)
{
    $list = [];
    foreach (agce_all_campaigns() as $c) {
        if (!in_array($placement, $c['placements'], true) || 'ativa' !== agce_state($c)) continue;
        if ('cliente' === $c['audience'] && is_user_logged_in()) do_action('litespeed_control_set_nocache', 'agce audience');
        if (!agce_audience_ok($c)) continue;
        if ($context instanceof WC_Product && !agce_matches_product($c, $context)) continue;
        if ($context instanceof WP_Term && !agce_matches_term($c, $context)) continue;
        if (is_array($context) && agce_targeted($c) && !array_filter($context, static function ($p) use ($c) { return agce_matches_product($c, $p); })) continue;
        // Seletor de variação: só quando há variações deste produto no alvo.
        if ('variation' === $placement && (!$context instanceof WC_Product || !$context->is_type('variable') || !array_intersect($context->get_children(), $c['variations']))) continue;
        $list[] = $c;
    }
    return $list;
}

/** A campanha ativa de maior prioridade para o local e contexto informados. */
function agce_pick($placement, $context = null)
{
    return agce_eligible($placement, $context)[0] ?? null;
}

/* Cache: invalida somente páginas marcadas com a etiqueta "agce". */
function agce_purge()
{
    do_action('litespeed_purge', 'agce');
}
add_action('agce_scheduled_purge', 'agce_purge');

function agce_after_change($post_id)
{
    if ('agce_campaign' !== get_post_type($post_id) || wp_is_post_revision($post_id)) return;
    $c = agce_campaign(get_post($post_id));
    wp_clear_scheduled_hook('agce_scheduled_purge', [$post_id]);
    foreach (['start', 'end'] as $edge) {
        if ('publish' === $c['post_status'] && $c[$edge] > time()) wp_schedule_single_event($c[$edge], 'agce_scheduled_purge', [$post_id]);
    }
    agce_purge();
    // Páginas armazenadas antes da ativação do plugin não têm a etiqueta.
    foreach (array_slice($c['products'], 0, 50) as $id) do_action('litespeed_purge_post', $id);
}
add_action('wp_after_insert_post', 'agce_after_change', 20);
add_action('trashed_post', static function ($id) { if ('agce_campaign' === get_post_type($id)) agce_purge(); });
add_action('woocommerce_update_coupon', 'agce_purge');
add_action('woocommerce_new_coupon', 'agce_purge');
