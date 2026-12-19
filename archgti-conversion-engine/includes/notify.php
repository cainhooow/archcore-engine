<?php
/**
 * Avisos de produto disparados por mudança real de estoque ou preço. Nada varre o catálogo em visitas:
 * o evento do WooCommerce enfileira a conferência apenas quando há alguém esperando por aquele produto.
 */

defined('ABSPATH') || exit;

const AGCE_ALERT_BATCH = 25;

function agce_queue_check($id)
{
    global $wpdb;
    static $done = [];
    if (isset($done[$id]) || !agce_lead_settings()['alerts'] || !function_exists('as_enqueue_async_action')) return;
    $done[$id] = true;
    $parent = (int) wp_get_post_parent_id($id) ?: (int) $id;
    $waiting = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$wpdb->prefix}agce_leads WHERE product_id=%d AND status='confirmed' AND type IN ('restock','size','price','launch') LIMIT 1", $parent));
    // Conferência adiada em um minuto: o WooCommerce ainda sincroniza o produto pai depois da variação.
    if ($waiting && !as_has_scheduled_action('agce_check_interest', [$parent, 0], 'agce')) as_schedule_single_action(time() + MINUTE_IN_SECONDS, 'agce_check_interest', [$parent, 0], 'agce');
}
foreach (['woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status', 'woocommerce_update_product', 'woocommerce_update_product_variation'] as $hook) {
    add_action($hook, 'agce_queue_check', 20, 1);
}

/** @return array|null dados da notificação quando a condição pedida passou a ser verdadeira */
function agce_alert_condition($row)
{
    $product = wc_get_product($row->variation_id ?: $row->product_id);
    if (!$product || 'publish' !== get_post_status($row->product_id) || 'publish' !== $product->get_status()) return null;
    if (!$product->is_in_stock() || !$product->is_purchasable()) return null;
    if (in_array($row->type, ['restock', 'size', 'launch'], true)) return ['product' => $product];
    $price = (float) $product->get_price();
    if ('price' !== $row->type || $price <= 0 || null === $row->price || $price > (float) $row->price - 0.01) return null;
    return ['product' => $product, 'price' => $price];
}

function agce_check_interest($product_id, $after = 0)
{
    global $wpdb;
    if (!agce_lead_settings()['alerts']) return 0;
    $table = $wpdb->prefix . 'agce_leads';
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE product_id=%d AND status='confirmed' AND type IN ('restock','size','price','launch') AND id>%d ORDER BY id LIMIT %d", $product_id, $after, AGCE_ALERT_BATCH));
    $sent = 0;
    foreach ($rows as $row) {
        if (function_exists('agce_sellable_only') && agce_sellable_only() && in_array($row->type, ['restock', 'size'], true)) continue;
        $match = agce_alert_condition($row);
        if (!$match || agce_suppressed($row->email)) continue;
        $now = current_time('mysql', true);
        // Marca antes de enviar: duas execuções simultâneas não repetem o mesmo aviso.
        $claimed = 'price' === $row->type
            ? $wpdb->query($wpdb->prepare("UPDATE $table SET price=%f, notified_at=%s WHERE id=%d AND status='confirmed' AND price>%f", $match['price'], $now, $row->id, $match['price'] + 0.009))
            : $wpdb->query($wpdb->prepare("UPDATE $table SET status='notified', notified_at=%s WHERE id=%d AND status='confirmed'", $now, $row->id));
        if (1 !== $claimed) continue;
        // Uma automação do Marketing Engine pode assumir este aviso; sem ela nada muda.
        if (apply_filters('agce_alert_handled', false, $row, $match)) { $sent++; continue; }
        $name = wp_strip_all_tags($match['product']->get_name());
        $line = 'price' === $row->type
            ? 'O preço baixou para ' . html_entity_decode(wp_strip_all_tags(wc_price($match['price'])), ENT_QUOTES, 'UTF-8') . '.'
            : ('launch' === $row->type ? 'O produto já está à venda.' : 'O produto voltou ao estoque.');
        $mailed = wp_mail($row->email, $name . ' — ' . get_bloginfo('name'),
            "{$name}\n{$line}\n\n" . $match['product']->get_permalink() . "\n\nPara não receber mais avisos deste pedido:\n" . agce_lead_link('cancel', $row->token) . "\n");
        if ($mailed) {
            $sent++;
        } else {
            $wpdb->update($table, ['status' => 'confirmed', 'price' => $row->price, 'notified_at' => $row->notified_at], ['id' => $row->id]);
        }
    }
    if (count($rows) === AGCE_ALERT_BATCH) as_schedule_single_action(time() + MINUTE_IN_SECONDS, 'agce_check_interest', [(int) $product_id, (int) end($rows)->id], 'agce');
    return $sent;
}
add_action('agce_check_interest', 'agce_check_interest', 10, 2);
