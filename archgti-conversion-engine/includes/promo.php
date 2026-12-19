<?php
/**
 * Comunicação de promoções: regras reais do cupom no editor e item de menu condicional.
 * Nada muda na loja enquanto o operador não escolher a categoria de promoções.
 */

defined('ABSPATH') || exit;

/** Frase com o que o WooCommerce realmente impõe; não promete o que o cupom não garante. */
function agce_coupon_rules($code)
{
    $c = $code ? new WC_Coupon($code) : null;
    if (!$c || !$c->get_id()) return '';
    $value = 'percent' === $c->get_discount_type() ? wc_format_localized_decimal($c->get_amount()) . '% de desconto' : html_entity_decode(wp_strip_all_tags(wc_price($c->get_amount())), ENT_QUOTES, 'UTF-8') . ' de desconto';
    $per = (int) $c->get_usage_limit_per_user();
    $out = [$value, $per ? (1 === $per ? 'uma vez por cliente' : $per . ' vezes por cliente') : 'sem limite de usos por cliente', 'não é restrito à primeira compra'];
    if ($c->get_minimum_amount() > 0) $out[] = 'compra mínima de ' . html_entity_decode(wp_strip_all_tags(wc_price($c->get_minimum_amount())), ENT_QUOTES, 'UTF-8');
    if ($c->get_date_expires()) $out[] = 'válido até ' . $c->get_date_expires()->date_i18n('d/m/Y');
    if ($c->get_exclude_sale_items()) $out[] = 'não vale para produtos em oferta';
    $excluded = array_filter(array_map(static function ($id) { $t = get_term($id, 'product_cat'); return $t && !is_wp_error($t) ? $t->name : ''; }, $c->get_excluded_product_categories()));
    if ($excluded) $out[] = 'não vale para: ' . implode(', ', $excluded);
    if ($c->get_product_ids() || $c->get_product_categories() || $c->get_excluded_product_ids() || $c->get_email_restrictions() || $c->get_usage_limit() || $c->get_maximum_amount() > 0) $out[] = 'há outras restrições no cadastro do cupom';
    return implode('; ', $out) . '.';
}

function agce_promo_nav_settings()
{
    return wp_parse_args((array) get_option('agce_promo_nav', []), ['term' => 0, 'url' => '']);
}

function agce_has_active_offer()
{
    if (wc_get_product_ids_on_sale()) return true;
    foreach (get_posts(['post_type' => 'agce_campaign', 'post_status' => 'publish', 'numberposts' => 50]) as $post) {
        if ('ativa' === agce_state(agce_campaign($post))) return true;
    }
    return false;
}

/*
 * Categoria de promoções vazia: o item aponta para o destino de ofertas quando existe oferta real. Sem destino ou sem
 * oferta, some do menu; com subitens, permanece só como cabeçalho. Com produtos na categoria, nada muda.
 */
add_filter('wp_get_nav_menu_items', static function ($items) {
    $s = agce_promo_nav_settings();
    if (is_admin() || !$s['term']) return $items;
    $term = get_term((int) $s['term'], 'product_cat');
    if (!$term || is_wp_error($term) || $term->count > 0) return $items;
    $offer = $s['url'] && agce_has_active_offer();
    foreach ($items as $key => $item) {
        if ('taxonomy' !== $item->type || 'product_cat' !== $item->object || (int) $item->object_id !== $term->term_id) continue;
        if ($offer) $item->url = esc_url($s['url']);
        elseif (array_filter($items, static function ($child) use ($item) { return (int) $child->menu_item_parent === (int) $item->ID; })) $item->url = '#';
        else unset($items[$key]);
    }
    return array_values($items);
}, 20);

add_action('admin_menu', static function () {
    add_submenu_page('edit.php?post_type=agce_campaign', 'Menu de promoções', 'Menu de promoções', 'manage_woocommerce', 'agce-promo-nav', static function () {
        if (isset($_POST['agce_promo_nav']) && check_admin_referer('agce-promo-nav')) {
            $in = (array) wp_unslash($_POST['agce_promo_nav']);
            $url = esc_url_raw((string) ($in['url'] ?? ''), ['https', 'http']);
            update_option('agce_promo_nav', ['term' => absint($in['term'] ?? 0), 'url' => $url && wp_parse_url($url, PHP_URL_HOST) === wp_parse_url(home_url(), PHP_URL_HOST) ? $url : ''], true);
            echo '<div class="notice notice-success"><p>Salvo.</p></div>';
        }
        $s = agce_promo_nav_settings();
        echo '<div class="wrap"><h1>Menu de promoções</h1><form method="post">';
        wp_nonce_field('agce-promo-nav');
        echo '<p><label><strong>Categoria de promoções</strong><br>';
        wp_dropdown_categories(['taxonomy' => 'product_cat', 'name' => 'agce_promo_nav[term]', 'selected' => (int) $s['term'], 'hide_empty' => false, 'hierarchical' => true, 'show_option_none' => 'Não alterar o menu', 'option_none_value' => 0]);
        echo '</label></p><p><label><strong>Página de ofertas desta loja (opcional)</strong><br><input type="url" class="regular-text" name="agce_promo_nav[url]" value="' . esc_attr($s['url']) . '"></label></p>';
        echo '<p>Quando a categoria estiver sem produtos, o menu leva à página de ofertas se houver oferta ativa. Sem ela, o item é ocultado.</p>';
        submit_button('Salvar');
        echo '</form></div>';
    });
});
