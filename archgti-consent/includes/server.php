<?php
/** A mesma escolha vale no servidor: GA4, medição de ofertas, atribuição e métricas de desempenho. */

defined('ABSPATH') || exit;

/* Registro no pedido, antes de qualquer consumidor (prioridade 5): é o que vale depois, sem o navegador. */
function agco_stamp($order)
{
    if (!agco_enabled()) return;
    $bits = '';
    foreach (array_keys(agco_categories()) as $category) $bits .= agco_allows($category) ? '1' : '0';
    $order->update_meta_data('_agco_consent', $bits);
}
add_action('woocommerce_checkout_create_order', 'agco_stamp', 5);
add_action('woocommerce_store_api_checkout_update_order_meta', 'agco_stamp', 5);

add_filter('agce_consent_allows', static function ($allowed, $category, $order = null) {
    return $allowed && agco_allows($category, $order);
}, 10, 3);
add_filter('agce_ga4_consent', static function ($allowed, $order = null) {
    return $allowed && agco_allows('analytics', $order);
}, 10, 2);

/* Atribuição de origem do WooCommerce: sem permissão de publicidade, nada fica no pedido. */
add_action('woocommerce_order_save_attribution_data', static function ($order) {
    if (!agco_enabled() || agco_allows('marketing')) return;
    $removed = false;
    foreach ($order->get_meta_data() as $meta) {
        if (0 === strpos($meta->key, '_wc_order_attribution_')) {
            $order->delete_meta_data($meta->key);
            $removed = true;
        }
    }
    if ($removed) $order->save();
}, 999);

/* Métricas de visitante do compressor de imagens. */
foreach (['wp_ajax_wpc_v', 'wp_ajax_nopriv_wpc_v'] as $agco_hook) {
    add_action($agco_hook, static function () {
        if (!agco_allows('diagnostics')) wp_die('', '', ['response' => 204]);
    }, 0);
}
