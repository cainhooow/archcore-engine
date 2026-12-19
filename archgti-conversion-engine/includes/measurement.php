<?php
/** Contadores agregados, sem dado pessoal, e atribuição reconciliada com pedidos do WooCommerce. */

defined('ABSPATH') || exit;

/* Um gerenciador de consentimento (ex.: ArchGTi Consent) responde por aqui; sem ele nada muda. */
function agce_consent_allows($category, $order = null)
{
    return (bool) apply_filters('agce_consent_allows', true, $category, $order);
}

function agce_count($campaign_id, $metric)
{
    if (!agce_consent_allows('analytics')) return;
    global $wpdb;
    $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->prefix}agce_stats (day,campaign_id,metric,total) VALUES (%s,%d,%s,1) ON DUPLICATE KEY UPDATE total=total+1", wp_date('Y-m-d'), $campaign_id, $metric));
}

function agce_active_id($id)
{
    $post = $id ? get_post($id) : null;
    return $post && 'agce_campaign' === $post->post_type && 'ativa' === agce_state(agce_campaign($post)) ? $post->ID : 0;
}

/** Limite por origem; o endereço é guardado apenas como hash temporário. */
function agce_rate_ok($bucket, $max, $window)
{
    $key = 'agce_rl_' . substr(hash_hmac('sha256', $bucket . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''), wp_salt()), 0, 32);
    $n = (int) get_transient($key);
    if ($n >= $max) return false;
    set_transient($key, $n + 1, $window);
    return true;
}

add_action('rest_api_init', static function () {
    register_rest_route('agce/v1', '/event', [
        'methods' => 'POST', 'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $request) {
            $metric = $request->get_param('metric');
            $id = agce_active_id(absint($request->get_param('campaign')));
            if (!$id || !in_array($metric, ['impression', 'click', 'dismiss', 'copy'], true)) return new WP_REST_Response(['ok' => false], 400);
            if (!current_user_can('manage_woocommerce') && agce_rate_ok('event', 200, HOUR_IN_SECONDS)) agce_count($id, $metric);
            return new WP_REST_Response(['ok' => true]);
        },
    ]);
    register_rest_route('agce/v1', '/report', [
        'methods' => 'GET', 'permission_callback' => static function () { return current_user_can('manage_woocommerce'); },
        'callback' => static function () { return agce_report(); },
    ]);
});

add_action('woocommerce_applied_coupon', static function ($code) {
    $code = wc_format_coupon_code($code);
    foreach (get_posts(['post_type' => 'agce_campaign', 'post_status' => 'publish', 'numberposts' => 50, 'meta_key' => '_agce_coupon', 'meta_value' => $code]) as $post) {
        if (agce_active_id($post->ID)) agce_count($post->ID, 'coupon');
    }
});

/** O cookie só existe depois de um clique na campanha. */
function agce_attribute_order($order)
{
    $id = agce_consent_allows('marketing') ? agce_active_id(absint($_COOKIE['agce_c'] ?? 0)) : 0;
    if (!$id) return false;
    $order->update_meta_data('_agce_campaign', $id);
    return true;
}
add_action('woocommerce_checkout_create_order', 'agce_attribute_order');
add_action('woocommerce_store_api_checkout_update_order_meta', static function ($order) { if (agce_attribute_order($order) && $order->get_id()) $order->save_meta_data(); });

function agce_report()
{
    global $wpdb;
    $rows = [];
    foreach (get_posts(['post_type' => 'agce_campaign', 'post_status' => ['publish', 'draft'], 'numberposts' => 100]) as $post) {
        $c = agce_campaign($post);
        $row = ['id' => $post->ID, 'title' => $post->post_title, 'state' => agce_state($c), 'coupon_problem' => agce_coupon_problem($c['coupon']),
            'impression' => 0, 'click' => 0, 'dismiss' => 0, 'copy' => 0, 'coupon' => 0, 'lead' => 0, 'lead_confirmed' => 0, 'price_watch' => 0, 'restock_watch' => 0, 'orders' => 0, 'revenue' => 0.0, 'discount' => 0.0];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT metric,SUM(total) t FROM {$wpdb->prefix}agce_stats WHERE campaign_id=%d GROUP BY metric", $post->ID)) as $s) $row[$s->metric] = (int) $s->t;
        foreach (wc_get_orders(['type' => 'shop_order', 'status' => wc_get_is_paid_statuses(), 'limit' => 500, 'meta_key' => '_agce_campaign', 'meta_value' => (string) $post->ID]) as $order) {
            // PagBank sem ID de cobrança (status alterado à mão) não conta como receita da campanha.
            if (agce_is_pagbank($order) && !$order->get_transaction_id()) continue;
            $row['orders']++;
            $row['revenue'] += (float) $order->get_total() - (float) $order->get_total_refunded();
            $row['discount'] += (float) $order->get_discount_total();
        }
        $rows[] = $row;
    }
    $leads = [];
    foreach ($wpdb->get_results("SELECT type,status,COUNT(*) n,COUNT(DISTINCT email) people FROM {$wpdb->prefix}agce_leads GROUP BY type,status", ARRAY_A) as $l) $leads[] = $l;
    return ['campaigns' => $rows, 'leads' => $leads, 'interests' => agce_interest_summary()];
}

/** Interesses por produto, agregados e sem e-mail. */
function agce_interest_summary($limit = 50)
{
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT product_id,variation_id,type,status,COUNT(*) n FROM {$wpdb->prefix}agce_leads WHERE type<>'prefs' GROUP BY product_id,variation_id,type,status ORDER BY n DESC LIMIT %d", $limit), ARRAY_A);
    foreach ($rows as &$r) $r['name'] = html_entity_decode(wp_strip_all_tags(get_the_title((int) ($r['variation_id'] ?: $r['product_id']))), ENT_QUOTES, 'UTF-8');
    return $rows;
}

/** Quantas pessoas confirmadas escolheram cada assunto. */
function agce_preference_summary()
{
    global $wpdb;
    $counts = array_fill_keys(array_keys(AGCE_PREFERENCES), 0);
    foreach ($wpdb->get_col("SELECT data FROM {$wpdb->prefix}agce_leads WHERE type='prefs' AND status='confirmed' LIMIT 5000") as $raw) {
        foreach ((array) (json_decode((string) $raw, true)['interests'] ?? []) as $key) if (isset($counts[$key])) $counts[$key]++;
    }
    return $counts;
}

/** Campanha com estado derivado, para listagens administrativas. */
function agce_campaign_summary($post)
{
    $c = agce_campaign($post);
    // Antes o carrinho tinha precedência; vazio, ele não mostra a campanha. Agora só quando é o único local.
    $target = in_array('home', $c['placements'], true) ? home_url('/') : '';
    if (!$target && $c['products']) $target = get_permalink($c['products'][0]);
    if (!$target) $target = ['cart'] === array_values($c['placements']) ? wc_get_cart_url() : agce_default_target($c);
    $keys = ['id', 'title', 'type', 'start', 'end', 'priority', 'placements', 'open', 'paused', 'audience', 'max_views', 'coupon', 'products', 'categories', 'brands', 'variations'];
    return array_intersect_key($c, array_flip($keys)) + [
        'state' => agce_state($c), 'problem' => agce_problem($c),
        'preview_url' => $target ? add_query_arg('agce_preview', $c['id'], $target) : '',
    ];
}

/* Contrato de leitura e ações para o painel (somente quem administra a loja). */
add_action('rest_api_init', static function () {
    $admin = static function () { return current_user_can('manage_woocommerce'); };
    $get = static function ($route, $callback) use ($admin) {
        register_rest_route('agce/v1', $route, ['methods' => 'GET', 'permission_callback' => $admin, 'callback' => $callback]);
    };
    $get('/options', static function () {
        return ['types' => AGCE_TYPES, 'placements' => AGCE_PLACEMENTS, 'preferences' => AGCE_PREFERENCES, 'interest_types' => AGCE_INTEREST_TYPES,
            'meta' => array_keys(agce_meta_schema()), 'capture_enabled' => agce_leads_enabled(), 'settings' => agce_lead_settings()];
    });
    $get('/campaigns', static function () {
        return array_map('agce_campaign_summary', get_posts(['post_type' => 'agce_campaign', 'post_status' => ['publish', 'draft'], 'numberposts' => 100]));
    });
    $get('/interests', static function () { return ['products' => agce_interest_summary(200), 'preferences' => agce_preference_summary()]; });
    $get('/health', static function () {
        return ['reconcile' => get_option('agce_reconcile_last') ?: null, 'last_webhook' => (int) get_option('agce_webhook_last')];
    });
    register_rest_route('agce/v1', '/campaigns/(?P<id>\d+)/pause', [
        'methods' => 'POST', 'permission_callback' => $admin,
        'args' => ['paused' => ['type' => 'boolean', 'required' => true]],
        'callback' => static function (WP_REST_Request $request) {
            $post = get_post((int) $request['id']);
            if (!$post || 'agce_campaign' !== $post->post_type) return new WP_Error('agce_not_found', 'Campanha não encontrada.', ['status' => 404]);
            agce_set_paused($post->ID, (bool) $request['paused']);
            return agce_campaign_summary($post);
        },
    ]);
});

function agce_set_paused($id, $paused)
{
    update_post_meta($id, '_agce_paused', $paused ? '1' : '');
    agce_after_change($id);
}
