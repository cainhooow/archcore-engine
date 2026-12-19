<?php
/**
 * Avisos da lista de desejos. A lista é do serviço de wishlist (docs/SERVICE-CONTRACTS.md): aqui não se guarda item
 * nem preço de referência. Usa os mesmos gatilhos de preço e reposição dos avisos do Conversion Engine.
 */

defined('ABSPATH') || exit;

/** O pedido de aviso explícito do Conversion Engine, quando ativo, tem prioridade: a pessoa recebe um só. */
function agme_alert_covered($email, $product_id, $variation_id, $type)
{
    global $wpdb;
    $t = $wpdb->prefix . 'agce_leads';
    if (!function_exists('agce_lead_settings') || empty(agce_lead_settings()['alerts']) || !agme_table_exists($t)) return false;
    $types = 'price_drop' === $type ? "'price'" : "'restock','size','launch'";
    return (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM $t WHERE email=%s AND product_id=%d AND variation_id IN (0,%d) AND type IN ($types) AND (status='confirmed' OR (status='notified' AND notified_at>%s)) LIMIT 1", $email, $product_id, $variation_id, gmdate('Y-m-d H:i:s', time() - WEEK_IN_SECONDS)));
}

/**
 * ['type' => price_drop|restock, 'item_id', 'email', 'product_id', 'variation_id', 'price']. @return int inscrições criadas
 */
function agme_wishlist_alert($alert)
{
    $a = (array) $alert;
    $type = (string) ($a['type'] ?? '');
    $item = (int) ($a['item_id'] ?? 0);
    $email = agme_email($a['email'] ?? '');
    $product_id = (int) ($a['product_id'] ?? 0);
    $variation = (int) ($a['variation_id'] ?? 0);
    if (!in_array($type, ['price_drop', 'restock'], true) || !$item || !$email || !$product_id || !function_exists('wc_get_product')) return 0;
    $product = wc_get_product($variation ?: $product_id);
    if (!$product || 'publish' !== $product->get_status() || !$product->is_in_stock() || !$product->is_purchasable()) return 0;
    $price = 'price_drop' === $type ? (float) ($a['price'] ?? 0) : null;
    if ('price_drop' === $type && ($price <= 0 || (float) $product->get_price() > $price + 0.009)) return 0;
    $event = 'price_drop' === $type ? 'price_drop' : ($variation ? 'variation_restock' : 'restock');
    $workflows = agme_wf_active($event);
    if (!$workflows) return 0;
    if ('live' !== agme_settings()['mode'] && !in_array($email, agme_test_recipients(), true)) return 0;
    // Preferência explícita: sem resposta afirmativa do serviço, não há aviso.
    if (true !== apply_filters('agme_wishlist_active', false, $item, $type) || agme_alert_covered($email, $product_id, $variation, $type) || agme_suppressions($email)) return 0;
    $contact = agme_upsert_contact($email, ['source' => 'lista de desejos']);
    if (!$contact) return 0;
    $context = agme_product_context($product->get_id()) + ['lead' => "wl:$item:$type", 'price' => $price];
    $key = 'wl:' . $product->get_id() . ':' . (null === $price ? wp_date('Ymd') : number_format($price, 2, '.', ''));
    $n = 0;
    foreach ($workflows as $wf) $n += agme_wf_enroll($wf, $contact, $key, $context) ? 1 : 0;
    return $n;
}
add_action('agme_wishlist_alert', 'agme_wishlist_alert');
