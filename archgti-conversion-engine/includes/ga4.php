<?php
/**
 * Funil de e-commerce no GA4 usando a tag Google já presente na loja (somente send_to do ID configurado).
 * Nenhum dado pessoal é enviado: apenas produtos, valores, cupons e o número do pedido.
 */

defined('ABSPATH') || exit;

function agce_ga4_settings()
{
    $s = wp_parse_args((array) get_option('agce_ga4', []), ['id' => '', 'secret' => '', 'secret_for' => '', 'since' => 0]);
    if (defined('AGCE_GA4_API_SECRET')) $s['secret'] = (string) AGCE_GA4_API_SECRET;
    // 0.7.0: o segredo pertence a um fluxo. Até a 0.6.0 bastava existir; ao trocar o ID, o Google responderia 204 a um
    // segredo de outra propriedade e descartaria a compra sem erro (e o navegador, com segredo presente, não enviaria).
    elseif ('' !== $s['secret_for'] && $s['secret_for'] !== $s['id']) $s['secret'] = '';
    return $s;
}

/* Pagamentos anteriores à troca de propriedade (since) não são reenviados à nova. */
function agce_ga4_after_cutover($order)
{
    return $order->get_date_paid() && $order->get_date_paid()->getTimestamp() >= (int) agce_ga4_settings()['since'];
}

function agce_ga4_on()
{
    return '' !== agce_ga4_settings()['id'] && !current_user_can('manage_woocommerce');
}

function agce_ga4_item($product, $qty = 1, $price = null)
{
    $parent = $product->get_parent_id() ?: $product->get_id();
    $terms = get_the_terms($parent, 'product_cat');
    return array_filter([
        'item_id' => (string) ($product->get_sku() ?: $parent),
        'item_name' => html_entity_decode(wp_strip_all_tags(get_the_title($parent)), ENT_QUOTES, 'UTF-8'),
        'item_category' => $terms && !is_wp_error($terms) ? $terms[0]->name : '',
        'item_variant' => $product->get_parent_id() ? wp_strip_all_tags(wc_get_formatted_variation($product, true, false)) : '',
        'price' => (float) wc_format_decimal(null === $price ? wc_get_price_to_display($product) : $price, 2),
        'quantity' => (int) $qty,
    ]);
}

function agce_ga4_payload($items, $extra = [])
{
    $value = 0;
    foreach ($items as $i) $value += $i['price'] * $i['quantity'];
    return $extra + ['currency' => get_woocommerce_currency(), 'value' => round($value, 2), 'items' => array_values($items)];
}

function agce_ga4_purchase($order)
{
    $items = [];
    foreach ($order->get_items() as $line) {
        if ($product = $line->get_product()) $items[] = agce_ga4_item($product, $line->get_quantity(), $order->get_item_total($line, true));
    }
    return agce_ga4_payload($items, array_filter([
        'transaction_id' => (string) $order->get_order_number(), 'coupon' => implode(',', $order->get_coupon_codes()),
        // Receita atribuída à campanha que o cliente clicou antes de comprar.
        'promotion_id' => (string) $order->get_meta('_agce_campaign'),
    ]) + ['value' => round(max(0, (float) $order->get_total() - (float) $order->get_shipping_total() - (float) $order->get_total_tax()), 2), 'shipping' => (float) $order->get_shipping_total(), 'tax' => (float) $order->get_total_tax()]);
}

/* Adições e remoções viajam em cookie: funciona com AJAX, recarregamento e páginas em cache. */
function agce_ga4_queue($name, $params)
{
    if (!agce_ga4_on() || !agce_consent_allows('analytics') || headers_sent()) return;
    $queue = json_decode(wp_unslash($_COOKIE['agce_ga4'] ?? ''), true);
    $queue = is_array($queue) ? $queue : [];
    $queue[] = [$name, $params];
    $value = wp_json_encode(array_slice($queue, -5));
    if (strlen(rawurlencode($value)) > 3500) $value = wp_json_encode([end($queue)]);
    $_COOKIE['agce_ga4'] = wp_slash($value);
    setcookie('agce_ga4', $value, ['expires' => time() + HOUR_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'samesite' => 'Lax']);
}

add_action('woocommerce_add_to_cart', static function ($key, $product_id, $qty, $variation_id) {
    $product = wc_get_product($variation_id ?: $product_id);
    if ($product) agce_ga4_queue('add_to_cart', agce_ga4_payload([agce_ga4_item($product, $qty)]));
}, 20, 4);
add_action('woocommerce_remove_cart_item', static function ($key, $cart) {
    $line = $cart->cart_contents[$key] ?? null;
    if ($line && !empty($line['data'])) agce_ga4_queue('remove_from_cart', agce_ga4_payload([agce_ga4_item($line['data'], $line['quantity'])]));
}, 20, 2);
add_action('woocommerce_applied_coupon', static function ($code) {
    agce_ga4_queue('coupon_applied', ['coupon' => wc_format_coupon_code($code)]);
}, 20);

function agce_ga4_page_events()
{
    global $wp;
    $events = [];
    if (is_product() && ($product = wc_get_product(get_queried_object_id()))) {
        $events[] = ['view_item', agce_ga4_payload([agce_ga4_item($product)])];
    } elseif (is_order_received_page() || is_wc_endpoint_url('view-order')) {
        $received = is_order_received_page();
        $order = wc_get_order(absint($wp->query_vars[$received ? 'order-received' : 'view-order'] ?? 0));
        $allowed = $order && ($received
            ? $order->key_is_valid(wc_clean(wp_unslash($_GET['key'] ?? '')))
            : current_user_can('view_order', $order->get_id()) && $order->get_date_paid() && $order->get_date_paid()->getTimestamp() > time() - 3 * DAY_IN_SECONDS);
        // PagBank com segredo configurado: só o servidor envia, depois de consultar a cobrança.
        if ($allowed && agce_is_pagbank($order) && agce_ga4_settings()['secret']) {
            if (!$order->get_meta('_agce_ga_client')) {
                agce_ga4_remember($order);
                $order->save_meta_data();
                agce_ga4_server_purchase($order->get_id());
            }
            $allowed = false;
        }
        // Compra feita sem permissão não é enviada depois, mesmo que ela venha a ser dada nesta página.
        if ($allowed && !agce_consent_allows('analytics', $order)) $allowed = false;
        // Só pedido pago, uma única vez. No PagBank, sem envio pelo servidor, a cobrança é consultada aqui:
        // cartão em análise recebe payment_complete() sem estar pago.
        if ($allowed && agce_ga4_confirmed($order) && agce_ga4_after_cutover($order) && !$order->get_meta('_agce_ga4_sent')
            && (!agce_is_pagbank($order) || 'paid' === agce_pagbank_verify($order)['state'] || (function_exists('agce_financial_confirms') && agce_financial_confirms($order))) && agce_ga4_claim($order->get_id())) {
            $events[] = ['purchase', agce_ga4_purchase($order) + ['page_location' => wc_get_checkout_url()]];
            $order->update_meta_data('_agce_ga4_sent', 'browser');
            $order->save_meta_data();
        }
    } elseif ((is_cart() || is_checkout()) && WC()->cart && !WC()->cart->is_empty()) {
        $items = [];
        foreach (WC()->cart->get_cart() as $line) $items[] = agce_ga4_item($line['data'], $line['quantity']);
        $events[] = [is_checkout() ? 'begin_checkout' : 'view_cart', agce_ga4_payload($items, array_filter(['coupon' => implode(',', WC()->cart->get_applied_coupons())]))];
    }
    return $events;
}

/*
 * Vitrines (view_item_list/select_item): todo card de produto passa por post_class, inclusive os loops do Elementor.
 * Só IDs são guardados durante a página; os itens são montados no rodapé. Cards carregados depois por AJAX não entram.
 */
function agce_ga4_collected($add = 0)
{
    static $ids = [];
    if ($add && count($ids) < 48) $ids[$add] = true;
    return array_keys($ids);
}
add_filter('post_class', static function ($classes, $class, $post_id) {
    if (!is_admin() && 'product' === get_post_type($post_id) && !(is_product() && (int) $post_id === get_queried_object_id())) agce_ga4_collected((int) $post_id);
    return $classes;
}, 99, 3);

function agce_ga4_list()
{
    $items = [];
    foreach (agce_ga4_collected() as $id) {
        if ($product = wc_get_product($id)) $items[$id] = agce_ga4_item($product);
    }
    if (!$items) return [];
    $name = is_front_page() ? 'Início' : (is_product_taxonomy() ? 'Categoria: ' . single_term_title('', false) : (is_shop() ? 'Loja' : (is_product() ? 'Relacionados' : (is_search() ? 'Busca' : 'Vitrine'))));
    return ['name' => html_entity_decode($name, ENT_QUOTES, 'UTF-8'), 'items' => $items];
}

add_action('wp_enqueue_scripts', static function () {
    if (!agce_ga4_on()) return;
    wp_enqueue_script('agce-ga4', AGCE_URL . 'assets/ga4.js', [], AGCE_VERSION, ['strategy' => 'defer', 'in_footer' => true]);
});
add_action('wp_footer', static function () {
    if (!agce_ga4_on()) return;
    $data = ['id' => agce_ga4_settings()['id'], 'events' => agce_ga4_page_events()];
    if ($list = agce_ga4_list()) $data['list'] = $list;
    if (is_checkout() && !is_wc_endpoint_url() && ($data['events'][0][0] ?? '') === 'begin_checkout') $data['checkout'] = $data['events'][0][1];
    echo '<script type="application/json" id="agce-ga4-data">' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
}, 5);

/*
 * Evidência local de pagamento. No PagBank exige o ID da cobrança (o envio pelo servidor ainda consulta o provedor);
 * conclusão manual em outros meios não gera purchase, salvo se o meio for incluído em agce_ga4_trusted_gateways.
 */
function agce_ga4_confirmed($order)
{
    if (!$order->is_paid() || !$order->get_date_paid()) return false;
    if (agce_is_pagbank($order)) return '' !== (string) $order->get_transaction_id();
    return in_array($order->get_payment_method(), (array) apply_filters('agce_ga4_trusted_gateways', []), true);
}

/* Reserva atômica por pedido: webhooks simultâneos ou repetidos não geram segundo envio. */
function agce_ga4_claim($order_id)
{
    global $wpdb;
    return 1 === $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'off')", 'agce_ga4_tx_' . (int) $order_id, (string) time()));
}

function agce_ga4_release($order)
{
    delete_option('agce_ga4_tx_' . $order->get_id());
    $order->delete_meta_data('_agce_ga4_sent');
    $order->save_meta_data();
}

function agce_ga4_consent()
{
    return (bool) apply_filters('agce_ga4_consent', function_exists('wp_has_consent') ? wp_has_consent('statistics') : true);
}

/*
 * Recusa declarada pela loja depois da coleta. No servidor não há visitante (webhook, agendamento): só o filtro explícito
 * é consultado, nunca wp_has_consent(), que ali responderia sempre pela ausência de cookie.
 */
function agce_ga4_denied($order)
{
    return !apply_filters('agce_ga4_consent', true, $order);
}

/* Confirmação no servidor (Pix e boleto), quando houver segredo do Measurement Protocol. */
function agce_ga4_remember($order)
{
    if (!agce_ga4_on() || !agce_ga4_consent()) return;
    // Sem o cookie _ga (recusa ou bloqueio) nada é guardado nem inventado.
    if (!preg_match('/^GA\d\.\d\.(\d+\.\d+)$/D', sanitize_text_field(wp_unslash($_COOKIE['_ga'] ?? '')), $m)) return;
    $order->update_meta_data('_agce_ga_client', $m[1]);
    $session = sanitize_text_field(wp_unslash($_COOKIE['_ga_' . substr(agce_ga4_settings()['id'], 2)] ?? ''));
    if (preg_match('/^GS\d\.\d\.(?:s)?(\d{9,11})(?:\D|$)/', $session, $x)) $order->update_meta_data('_agce_ga_session', $x[1]);
    return true;
}
add_action('woocommerce_checkout_create_order', 'agce_ga4_remember');
add_action('woocommerce_store_api_checkout_update_order_meta', static function ($order) {
    if (agce_ga4_remember($order) && $order->get_id()) $order->save_meta_data();
});

function agce_ga4_mp_body($order)
{
    $params = agce_ga4_purchase($order) + ['engagement_time_msec' => 1];
    if ($session = $order->get_meta('_agce_ga_session')) $params['session_id'] = $session;
    return [
        'client_id' => (string) $order->get_meta('_agce_ga_client'),
        'timestamp_micros' => $order->get_date_paid()->getTimestamp() * 1000000,
        'consent' => ['ad_user_data' => 'DENIED', 'ad_personalization' => 'DENIED'],
        'events' => [['name' => 'purchase', 'params' => $params]],
    ];
}

function agce_ga4_server_purchase($order_id)
{
    $s = agce_ga4_settings();
    $order = wc_get_order($order_id);
    if (!$s['id'] || !$s['secret'] || !$order || !agce_ga4_confirmed($order) || $order->get_meta('_agce_ga4_sent') || agce_ga4_denied($order)) return;
    // Pagamentos antigos não são reenviados; sem identificador real do navegador não se fabrica sessão.
    if ($order && !agce_ga4_after_cutover($order)) return;
    if ($order->get_date_paid()->getTimestamp() < time() - 3 * DAY_IN_SECONDS || !$order->get_meta('_agce_ga_client')) return;
    if (!function_exists('as_enqueue_async_action') || !agce_ga4_claim($order->get_id())) return;
    $order->update_meta_data('_agce_ga4_sent', 'server');
    $order->save_meta_data();
    as_enqueue_async_action('agce_ga4_send', [$order->get_id(), 1], 'agce');
}
add_action('woocommerce_payment_complete', 'agce_ga4_server_purchase', 20);
add_action('woocommerce_order_status_processing', 'agce_ga4_server_purchase', 20);
add_action('woocommerce_order_status_completed', 'agce_ga4_server_purchase', 20);

/* Envio assíncrono com no máximo 4 tentativas. O log não contém segredo, identificador do cliente nem corpo. */
add_action('agce_ga4_send', static function ($order_id, $attempt = 1) {
    $s = agce_ga4_settings();
    $order = wc_get_order($order_id);
    if (!$s['id'] || !$s['secret'] || !$order || !$order->get_date_paid()) return;
    if (agce_ga4_denied($order)) {
        agce_ga4_release($order);
        return;
    }
    if (agce_is_pagbank($order)) {
        $v = agce_pagbank_verify($order);
        if ('paid' !== $v['state'] && !(function_exists('agce_financial_confirms') && agce_financial_confirms($order))) {
            $log = ['source' => 'agce-ga4', 'order' => (int) $order_id, 'attempt' => (int) $attempt, 'state' => $v['state'], 'status' => $v['status']];
            if ($attempt < 4 && in_array($v['state'], ['unknown', 'pending'], true)) {
                as_schedule_single_action(time() + [1 => 300, 2 => 1800, 3 => 7200][$attempt], 'agce_ga4_send', [(int) $order_id, $attempt + 1], 'agce');
                wc_get_logger()->warning('pagamento ainda não confirmado no PagBank; nova consulta agendada', $log);
            } else {
                // Libera a reserva: uma confirmação posterior pode enviar.
                agce_ga4_release($order);
                wc_get_logger()->error('purchase retido: PagBank não confirma o pagamento', $log);
            }
            return;
        }
    }
    $response = wp_remote_post(add_query_arg(['measurement_id' => $s['id'], 'api_secret' => rawurlencode($s['secret'])], 'https://www.google-analytics.com/mp/collect'), [
        'timeout' => 5, 'body' => wp_json_encode(agce_ga4_mp_body($order)),
    ]);
    $code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
    $ok = $code >= 200 && $code < 300;
    $log = ['source' => 'agce-ga4', 'order' => (int) $order_id, 'attempt' => (int) $attempt, 'http' => $code];
    if ($ok) {
        $order->update_meta_data('_agce_ga4_delivered', time());
        $order->save_meta_data();
        update_option('agce_ga4_last', time(), false);
        wc_get_logger()->info('purchase entregue ao Measurement Protocol', $log);
    } elseif ($attempt < 4 && (0 === $code || 429 === $code || $code >= 500)) {
        wc_get_logger()->warning('falha temporária; nova tentativa agendada', $log);
        as_schedule_single_action(time() + [1 => 300, 2 => 1800, 3 => 7200][$attempt], 'agce_ga4_send', [(int) $order_id, $attempt + 1], 'agce');
    } else {
        wc_get_logger()->error('purchase não entregue', $log);
    }
}, 10, 2);
