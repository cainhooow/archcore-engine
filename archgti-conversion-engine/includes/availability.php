<?php
/**
 * Política "esgotado não volta": o público vê somente o que dá para comprar. A fonte é o estoque do WooCommerce; nada é
 * gravado nem apagado, e desligar a opção devolve o comportamento anterior. Estoque devolvido por cancelamento ou
 * reembolso faz o item reaparecer sozinho.
 */

defined('ABSPATH') || exit;

const AGCE_SELLABLE_OPTION = 'agce_sellable_only';
const AGCE_GONE_TEXT = 'Esgotado. Este modelo não volta ao estoque.';

function agce_sellable_only()
{
    return 'yes' === get_option(AGCE_SELLABLE_OPTION, 'no') && function_exists('wc_get_product');
}

/** Tela administrativa (não é requisição AJAX da loja). */
function agce_admin_screen()
{
    return is_admin() && !wp_doing_ajax();
}

/** Contexto de vitrine. Quem edita produtos continua vendo tudo no painel, nas APIs e nas ações AJAX. */
function agce_storefront()
{
    if (!agce_sellable_only() || agce_admin_screen() || wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) return false;
    return !((wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) && current_user_can('edit_products'));
}

/** Publicados sem nada comprável (ou sem preço). @return int[] */
function agce_unsellable_ids($reset = false)
{
    static $ids = null;
    if ($reset) $ids = null;
    if (null === $ids && !$reset) {
        global $wpdb;
        $lookup = $wpdb->prefix . 'wc_product_meta_lookup';
        $priced = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=%s AND m.meta_key='_price' AND m.meta_value<>'')";
        $variation = "{$wpdb->posts} v WHERE v.post_parent=p.ID AND v.post_type='product_variation' AND v.post_status='publish'";
        $ids = array_map('intval', $wpdb->get_col("SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN $lookup l ON l.product_id=p.ID
            WHERE p.post_type='product' AND p.post_status='publish' AND (
                COALESCE(l.stock_status,'')<>'instock' OR NOT " . sprintf($priced, 'p.ID') . "
                OR (EXISTS (SELECT 1 FROM $variation) AND NOT EXISTS (SELECT 1 FROM {$wpdb->posts} v JOIN $lookup s ON s.product_id=v.ID
                    WHERE v.post_parent=p.ID AND v.post_type='product_variation' AND v.post_status='publish' AND s.stock_status='instock' AND " . sprintf($priced, 'v.ID') . ")))"));
    }
    return (array) $ids;
}

/** @return WC_Product_Variation[] compráveis */
function agce_sellable_variations(WC_Product $product)
{
    $out = [];
    foreach ($product->get_children() as $id) {
        $v = wc_get_product($id);
        if ($v && 'publish' === $v->get_status() && 'instock' === $v->get_stock_status() && '' !== (string) $v->get_price()) $out[] = $v;
    }
    return $out;
}

/* ---------- estoque: sem encomenda, em qualquer contexto de leitura (o cadastro não muda) ---------- */

foreach (['woocommerce_product_get_', 'woocommerce_product_variation_get_'] as $agce_prefix) {
    add_filter($agce_prefix . 'backorders', static function ($value) { return agce_sellable_only() ? 'no' : $value; }, 50);
    add_filter($agce_prefix . 'stock_status', static function ($value) { return agce_sellable_only() && 'onbackorder' === $value ? 'outofstock' : $value; }, 50);
}
unset($agce_prefix);

/* ---------- listagens ---------- */

/*
 * Vale também no painel: é ao salvar o produto que o WooCommerce recalcula a contagem das categorias.
 * Só a tela de configurações do WooCommerce mostra o valor realmente gravado.
 */
add_filter('pre_option_woocommerce_hide_out_of_stock_items', static function ($value) {
    $settings = is_admin() && !wp_doing_ajax() && 'wc-settings' === ($_GET['page'] ?? '');
    return agce_sellable_only() && !$settings ? 'yes' : $value;
});

add_action('pre_get_posts', static function ($query) {
    if (!agce_storefront()) return;
    // Endereço direto de um produto continua respondendo, com o aviso de esgotado.
    if ($query->is_singular() || $query->get('p') || $query->get('name') || $query->get('product')) return;
    $types = (array) $query->get('post_type');
    $taxonomies = get_object_taxonomies('product');
    $listing = in_array('product', $types, true) || ($query->is_main_query() && ($query->is_search() || ($taxonomies && $query->is_tax($taxonomies))));
    if (!$listing || !($gone = agce_unsellable_ids())) return;
    // O WordPress ignora post__not_in quando há post__in.
    if ($in = (array) $query->get('post__in')) $query->set('post__in', array_values(array_diff($in, $gone)) ?: [0]);
    else $query->set('post__not_in', array_values(array_unique(array_merge((array) $query->get('post__not_in'), $gone))));
}, 99);

add_filter('relevanssi_post_ok', static function ($ok, $post_id) {
    return $ok && !(agce_storefront() && in_array((int) $post_id, agce_unsellable_ids(), true));
}, 50, 2);

/* Também vale no agendador: é por aqui que o feed do Google decide o que enviar. */
add_filter('woocommerce_product_is_visible', static function ($visible, $id) {
    if (!$visible || !agce_sellable_only() || agce_admin_screen()) return $visible;
    if (in_array((int) $id, agce_unsellable_ids(), true)) return false;
    $p = 'product_variation' === get_post_type($id) ? wc_get_product($id) : null;
    return !$p || 'instock' === $p->get_stock_status();
}, 50, 2);

/* ---------- tamanhos e cores ---------- */

foreach (['woocommerce_variation_is_visible', 'woocommerce_variation_is_active'] as $agce_hook) {
    add_filter($agce_hook, static function ($ok) {
        $args = func_get_args();
        $variation = end($args);
        return $ok && !(agce_storefront() && $variation instanceof WC_Product && 'instock' !== $variation->get_stock_status());
    }, 50, 4);
}
unset($agce_hook);

add_filter('woocommerce_dropdown_variation_attribute_options_args', static function ($args) {
    $product = $args['product'] ?? null;
    if (!agce_storefront() || !$product instanceof WC_Product || empty($args['attribute'])) return $args;
    $key = sanitize_title($args['attribute']);
    $values = [];
    foreach (agce_sellable_variations($product) as $v) {
        $attributes = $v->get_attributes();
        // Variação "qualquer valor" mantém todas as opções.
        if ('' === (string) ($attributes[$key] ?? '')) return $args;
        $values[] = (string) $attributes[$key];
    }
    $options = $args['options'] ?: ($product->get_variation_attributes()[$args['attribute']] ?? []);
    $args['options'] = array_values(array_intersect((array) $options, $values));
    // Lista vazia faria o WooCommerce recarregar todas as opções.
    if (!$args['options']) $args['options'] = ['__esgotado__'];
    if (!empty($args['selected']) && !in_array($args['selected'], $args['options'], true)) $args['selected'] = '';
    return $args;
}, 50);

/* A combinação entre atributos é filtrada no navegador somente quando as variações vão junto na página. */
add_filter('woocommerce_ajax_variation_threshold', static function ($n) { return agce_sellable_only() ? max(200, (int) $n) : $n; }, 50);

add_filter('woocommerce_product_get_default_attributes', static function ($defaults, $product) {
    if (!$defaults || !agce_storefront()) return $defaults;
    foreach (agce_sellable_variations($product) as $v) {
        $attributes = $v->get_attributes();
        foreach ($defaults as $key => $value) if (!in_array((string) ($attributes[$key] ?? ''), ['', (string) $value], true)) continue 2;
        return $defaults;
    }
    return [];
}, 50, 2);

/* ---------- carrinho e página do produto ---------- */

/*
 * Item que esgotou sai do carrinho. O aviso é do tipo "erro" para que um pedido em envio pare e a pessoa confira o
 * carrinho antes de pagar um total diferente do que viu.
 */
add_action('woocommerce_cart_loaded_from_session', static function ($cart) {
    if (!agce_sellable_only()) return;
    foreach ($cart->get_cart() as $key => $item) {
        $p = $item['data'] ?? null;
        if ($p instanceof WC_Product && $p->exists() && 'instock' === $p->get_stock_status()) continue;
        $cart->remove_cart_item($key);
        $name = $p instanceof WC_Product ? wp_strip_all_tags($p->get_name()) : 'Um item';
        $message = sprintf('“%s” esgotou e saiu do seu carrinho. Confira os itens antes de finalizar.', $name);
        if (function_exists('wc_add_notice') && did_action('woocommerce_init') && WC()->session && !wc_has_notice($message, 'error')) wc_add_notice($message, 'error');
    }
}, 50);

add_filter('woocommerce_get_availability_text', static function ($text, $product) {
    return agce_storefront() && 'instock' !== $product->get_stock_status() ? AGCE_GONE_TEXT : $text;
}, 50, 2);

/* O modelo de produto do Elementor não chama o resumo do WooCommerce: o aviso usa o próprio bloco de compra. */
add_filter('woocommerce_out_of_stock_message', static function ($text) { return agce_storefront() ? AGCE_GONE_TEXT : $text; }, 50);

function agce_gone_link()
{
    global $product;
    static $done = [];
    if (!agce_storefront() || !$product instanceof WC_Product || isset($done[$product->get_id()]) || !in_array($product->get_id(), agce_unsellable_ids(), true)) return;
    $done[$product->get_id()] = true;
    $terms = get_the_terms($product->get_id(), 'product_cat');
    $term = $terms && !is_wp_error($terms) ? end($terms) : null;
    $url = $term ? get_term_link($term) : wc_get_page_permalink('shop');
    echo '<p class="agce-gone" role="status"><a href="' . esc_url(is_wp_error($url) ? wc_get_page_permalink('shop') : $url) . '">Ver o que está disponível' . ($term ? ' em ' . esc_html($term->name) : '') . '</a></p>';
}
// Variável sem opções passa pelo primeiro; simples esgotado, pelo segundo.
add_action('woocommerce_after_variations_form', 'agce_gone_link');
add_filter('woocommerce_get_stock_html', static function ($html) {
    ob_start();
    agce_gone_link();
    return $html . ob_get_clean();
}, 50);

/* ---------- favoritos: esgotados saem da lista exibida; a associação continua salva ---------- */

add_filter('rest_post_dispatch', static function ($response, $server, $request) {
    if (!agce_sellable_only() || 0 !== strpos($request->get_route(), '/archgti-wishlist/') || current_user_can('edit_products')) return $response;
    $strip = static function ($data) use (&$strip) {
        if (!is_array($data)) return $data;
        if (isset($data[0]['item_id'], $data[0]['available'])) return array_values(array_filter($data, static function ($item) { return !empty($item['available']); }));
        return array_map($strip, $data);
    };
    $response->set_data($strip($response->get_data()));
    return $response;
}, 50, 3);

/* ---------- nada de "voltou ao estoque" ---------- */

add_filter('agme_wishlist_active', static function ($active, $item_id = 0, $type = '') {
    return agce_sellable_only() && 'restock' === $type ? false : $active;
}, 99, 3);

/* Lembrete sobre peças que esgotaram todas não é enviado; a automação continua como está. */
add_filter('agme_dispatch_veto', static function ($veto, $message) {
    if ($veto || !agce_sellable_only() || !function_exists('agme_product_data')) return $veto;
    $ids = (array) (((array) json_decode((string) $message['content'], true))['vars']['product_ids'] ?? []);
    return $ids && !array_filter(array_map('agme_product_data', $ids)) ? 'produtos do lembrete esgotados' : $veto;
}, 51, 2);

/* ---------- caches: somente quando a disponibilidade muda ---------- */

function agce_availability_changed($id)
{
    agce_unsellable_ids(true);
    if (!agce_sellable_only()) return;
    $parent = wp_get_post_parent_id($id) ?: (int) $id;
    foreach (array_unique([(int) $id, $parent]) as $post) {
        clean_post_cache($post);
        do_action('litespeed_purge_post', $post);
    }
    $urls = [home_url('/'), wc_get_page_permalink('shop'), home_url('/wp-sitemap-posts-product-1.xml')];
    foreach ((array) get_the_terms($parent, 'product_cat') as $term) {
        if ($term instanceof WP_Term && !is_wp_error($link = get_term_link($term))) $urls[] = $link;
    }
    foreach ($urls as $url) do_action('litespeed_purge_url', $url);
    // Elementor guarda o HTML de vitrines; sem isso a peça esgotada continuaria na tela.
    delete_post_meta_by_key('_elementor_element_cache');
}
add_action('woocommerce_product_set_stock_status', 'agce_availability_changed', 50);
add_action('woocommerce_variation_set_stock_status', 'agce_availability_changed', 50);

// A página mostra quantas unidades restam (MUNDO-38): mudar só a quantidade também precisa limpar o cache dela.
function agce_stock_quantity_changed($product)
{
    if (!is_object($product) || get_option('agce_stock_qty', '1') !== '1') return;
    $page = $product->get_parent_id() ?: $product->get_id();
    clean_post_cache($page);
    do_action('litespeed_purge_post', $page);
}
add_action('woocommerce_product_set_stock', 'agce_stock_quantity_changed', 50);
add_action('woocommerce_variation_set_stock', 'agce_stock_quantity_changed', 50);

add_filter('woocommerce_inventory_settings', static function ($settings) {
    $field = ['title' => 'Mostrar só o que dá para comprar', 'desc' => 'Esgotado não volta: oculta esgotados e tamanhos ou cores indisponíveis, bloqueia encomendas e desliga avisos de volta ao estoque. Nada é apagado.', 'id' => AGCE_SELLABLE_OPTION, 'type' => 'checkbox', 'default' => 'no'];
    $last = array_key_last($settings);
    if (($settings[$last]['type'] ?? '') !== 'sectionend') return array_merge($settings, [$field]);
    array_splice($settings, -1, 0, [$field]);
    return $settings;
});
