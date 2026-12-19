<?php
/** Eventos reais do WooCommerce e do Conversion Engine que inscrevem contatos. Fluxo desligado não custa nada. */

defined('ABSPATH') || exit;

/** @return array automações ativas de um evento */
function agme_wf_active($event)
{
    global $wpdb;
    $out = [];
    // Loja sem reposição (política do Conversion Engine): fluxos de volta ao estoque não recebem ninguém.
    if (in_array($event, ['restock', 'variation_restock'], true) && function_exists('agce_sellable_only') && agce_sellable_only()) return $out;
    foreach ((array) $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . agme_table('workflows') . " WHERE status='active' AND deleted=0 AND event=%s", $event)) as $id) $out[] = agme_wf((int) $id);
    return $out;
}

function agme_product_context($id)
{
    $p = wc_get_product($id);
    if (!$p) return [];
    return ['product_ids' => [$p->get_parent_id() ?: $p->get_id()], 'variation_id' => $p->get_parent_id() ? $p->get_id() : 0,
        'produto' => html_entity_decode(wp_strip_all_tags($p->get_name()), ENT_QUOTES, 'UTF-8'), 'link_produto' => $p->get_permalink()];
}

add_action('agme_subscribed', static function ($contact_id) {
    foreach (agme_wf_active('subscribed') as $wf) agme_wf_enroll($wf, $contact_id, 'sub:' . gmdate('Y-m-d'));
});

/** Pedido de inscrição: se houver fluxo ligado, ele substitui a mensagem padrão. @return bool */
function agme_wf_optin($contact_id, $key)
{
    foreach (agme_wf_active('optin_requested') as $wf) {
        if (agme_wf_enroll($wf, $contact_id, $key)) return true;
    }
    return false;
}

/*
 * Avisos de produto pedidos pela pessoa (Conversion Engine). Devolver true assume o envio; sem fluxo ligado, ou
 * fora da lista de teste em modo de teste, o aviso original continua exatamente como antes.
 */
add_filter('agce_alert_handled', static function ($handled, $row, $match) {
    if ($handled) return $handled;
    $event = 'price' === $row->type ? 'price_drop' : ((int) $row->variation_id ? 'variation_restock' : 'restock');
    $workflows = agme_wf_active($event);
    if (!$workflows) return false;
    // Em modo de teste, quem está fora da lista nem vira contato.
    if ('live' !== agme_settings()['mode'] && !in_array(agme_email($row->email), agme_test_recipients(), true)) return false;
    $contact = agme_upsert_contact($row->email, ['source' => 'aviso de produto']);
    if (!$contact) return false;
    $context = agme_product_context($match['product']->get_id()) + ['lead' => (int) $row->id, 'price' => $match['price'] ?? null];
    foreach ($workflows as $wf) $handled = (bool) agme_wf_enroll($wf, $contact, 'lead:' . $row->id . ':' . ($match['price'] ?? gmdate('Y-m-d'))) ?: $handled;
    if ($handled) {
        global $wpdb;
        $wpdb->query($wpdb->prepare('UPDATE ' . agme_table('executions') . ' SET context=%s WHERE contact_id=%d AND event_key=%s', wp_json_encode($context), $contact, 'lead:' . $row->id . ':' . ($match['price'] ?? gmdate('Y-m-d'))));
    }
    return $handled;
}, 10, 3);

/* Carrinho: somente cliente identificado (conta logada) que já é contato. Cada mudança reinicia a contagem. */
function agme_cart_changed()
{
    global $wpdb;
    static $done = false;
    if ($done || !is_user_logged_in() || !function_exists('WC') || !WC()->cart) return;
    $done = true;
    $workflows = agme_wf_active('cart_abandoned');
    if (!$workflows) return;
    $contact = agme_get_contact(agme_email(wp_get_current_user()->user_email));
    if (!$contact) return;
    $items = WC()->cart->get_cart();
    $t = agme_table('executions');
    $ids = array_slice(array_values(array_unique(array_map(static function ($i) { return (int) $i['product_id']; }, $items))), 0, 6);
    foreach ($workflows as $wf) {
        $open = $wpdb->get_row($wpdb->prepare("SELECT id,node,context,status FROM $t WHERE workflow_id=%d AND contact_id=%d AND status IN ('waiting','paused') AND event_key LIKE 'cart:%%' ORDER BY id DESC LIMIT 1", $wf['id'], $contact['id']), ARRAY_A);
        if (!$ids) {
            if ($open) agme_execution_end((int) $open['id'], 'stopped', 'carrinho esvaziado');
            continue;
        }
        $revision = agme_wf_revision($wf['published_revision']);
        $trigger = agme_wf_trigger($revision['definition']);
        $wait = time() + 60 * $trigger['props']['minutes'];
        if ($open) {
            $context = ['product_ids' => $ids] + (array) json_decode($open['context'], true);
            // Depois do primeiro bloco o fluxo segue seu curso; só os produtos são atualizados.
            $set = ['context' => wp_json_encode($context)];
            if ($open['node'] === $trigger['id']) $set['run_at'] = gmdate('Y-m-d H:i:s', $wait);
            $wpdb->update($t, $set, ['id' => $open['id']]);
            continue;
        }
        // No máximo uma recuperação por dia para o mesmo contato.
        if ($wpdb->get_var($wpdb->prepare("SELECT 1 FROM $t WHERE workflow_id=%d AND contact_id=%d AND created_at>%s", $wf['id'], $contact['id'], gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)))) continue;
        agme_wf_enroll($wf, $contact['id'], 'cart:' . time(), ['product_ids' => $ids, 'since' => time(), 'link_carrinho' => wc_get_cart_url()], $wait);
    }
}
add_action('woocommerce_cart_updated', 'agme_cart_changed');
foreach (['woocommerce_add_to_cart', 'woocommerce_cart_item_removed', 'woocommerce_after_cart_item_quantity_update'] as $hook) add_action($hook, 'agme_cart_changed', 50, 0);

/* Compra encerra a recuperação imediatamente (e o despacho confere de novo). */
function agme_cart_purchased($order)
{
    global $wpdb;
    $order = is_object($order) ? $order : wc_get_order($order);
    if (!$order || $order->has_status(['failed', 'cancelled', 'checkout-draft'])) return;
    $emails = array_filter([agme_email($order->get_billing_email()), $order->get_user() ? agme_email($order->get_user()->user_email) : '']);
    foreach (array_unique($emails) as $email) {
        if (!($c = agme_get_contact($email))) continue;
        foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT id,workflow_id FROM ' . agme_table('executions') . " WHERE contact_id=%d AND event_key LIKE 'cart:%%' AND created_at>%s", $c['id'], gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS)), ARRAY_A) as $e) {
            agme_execution_end((int) $e['id'], 'stopped', 'compra detectada');
            agme_wf_cancel_messages('wf:' . $e['workflow_id'] . ':' . $e['id'] . ':%');
        }
    }
}
foreach (['woocommerce_checkout_order_processed', 'woocommerce_store_api_checkout_order_processed', 'woocommerce_payment_complete'] as $hook) add_action($hook, 'agme_cart_purchased', 20, 1);

add_action('agme_order_paid', static function ($order_id) {
    $order = wc_get_order($order_id);
    $workflows = agme_wf_active('order_paid');
    if (!$order || !$workflows || !($c = agme_get_contact(agme_email($order->get_billing_email())))) return;
    $ids = [];
    foreach ($order->get_items() as $item) $ids[] = (int) $item->get_product_id();
    foreach ($workflows as $wf) agme_wf_enroll($wf, $c['id'], 'order:' . $order_id, ['product_ids' => array_slice(array_unique($ids), 0, 6)]);
});

/* Eventos de muitos destinatários: inscrição em lotes, fora da requisição que os gerou. */
function agme_wf_schedule_batch($workflow_id, $when = 0, $product = 0, $after = 0)
{
    if (function_exists('as_schedule_single_action') && did_action('action_scheduler_init')) as_schedule_single_action(max(time(), (int) $when), 'agme_wf_batch', [(int) $workflow_id, (int) $product, (int) $after], 'agme');
}

/** Categorias e marcas do produto, com os ancestrais. */
function agme_wf_product_audience($event, $product_id)
{
    $terms = [];
    foreach (['product_cat' => 'category', 'product_brand' => 'brand'] as $taxonomy => $field) {
        $ids = taxonomy_exists($taxonomy) ? wp_get_post_terms($product_id, $taxonomy, ['fields' => 'ids']) : [];
        foreach (is_wp_error($ids) ? [] : $ids as $term) $terms[$field] = array_merge($terms[$field] ?? [], [$term], get_ancestors($term, $taxonomy, 'taxonomy'));
    }
    return agme_audience_rules($event, $terms);
}

add_action('agme_wf_batch', static function ($workflow_id, $product = 0, $after = 0) {
    $wf = agme_wf($workflow_id);
    if (!$wf || 'active' !== $wf['status'] || !($revision = agme_wf_revision($wf['published_revision']))) return;
    $trigger = agme_wf_trigger($revision['definition']);
    $event = $trigger['props']['event'];
    $context = [];
    if ('scheduled' === $event) {
        $end = date_create_immutable_from_format('Y-m-d\TH:i', $trigger['props']['end'], wp_timezone());
        $segment = agme_segment($trigger['props']['segment']);
        if (!$segment || !$end || $end->getTimestamp() <= time()) return;
        $rules = $segment['rules'];
        $key = 'season:' . $wf['published_revision'];
    } else {
        $p = wc_get_product($product);
        if (!$p || 'publish' !== $p->get_status() || !$p->is_in_stock() || ('flash_sale' === $event && !$p->is_on_sale())) return;
        $rules = agme_wf_product_audience($event, $p->get_parent_id() ?: $p->get_id());
        $context = agme_product_context($product);
        $key = ('flash_sale' === $event ? 'sale:' . $product . ':' . gmdate('Y-m-d') : 'new:' . $product);
    }
    $batch = agme_rules_contacts($rules, $after, 200);
    foreach ($batch as $c) {
        if (agme_can_market($c['email'])) agme_wf_enroll($wf, (int) $c['id'], $key, $context);
        $after = (int) $c['id'];
    }
    if (200 === count($batch)) agme_wf_schedule_batch($workflow_id, time() + 60, $product, $after);
}, 10, 3);

/* Produto novo: somente a primeira publicação, marcada no próprio produto. */
add_action('transition_post_status', static function ($new, $old, $post) {
    if ('publish' !== $new || 'publish' === $old || 'product' !== $post->post_type || get_post_meta($post->ID, '_agme_launched', true)) return;
    update_post_meta($post->ID, '_agme_launched', time());
    // Produto antigo despublicado e republicado não é novidade.
    if (strtotime($post->post_date_gmt . ' UTC') < time() - WEEK_IN_SECONDS) return;
    // Alguns minutos para categorias, preço e estoque serem gravados.
    foreach (agme_wf_active('new_product') as $wf) agme_wf_schedule_batch($wf['id'], time() + 10 * MINUTE_IN_SECONDS, $post->ID);
}, 10, 3);

add_action('wc_after_products_starting_sales', static function ($ids) {
    foreach (agme_wf_active('flash_sale') as $wf) {
        // Limite por rodada: uma liquidação do catálogo inteiro não vira uma avalanche.
        foreach (array_slice((array) $ids, 0, 5) as $i => $id) agme_wf_schedule_batch($wf['id'], time() + $i * 60, $id);
    }
});

/* ---- Checkout parado (MUNDO-222): lê tentativas do Conversion Engine; não cria coleta nem motor próprio ---- */

/** Público de recuperação: contagens separadas, sem e-mails. Usado pela prévia no painel e pelo gatilho. */
function agme_checkout_audience($limit = 500)
{
    $out = ['candidates' => 0, 'eligible' => 0, 'no_contact' => 0, 'not_permitted' => 0, 'already_ordered' => 0, 'capped' => 0, 'items' => []];
    if (!function_exists('agce_ck_recoverable') || !function_exists('agce_ck_enabled') || !agce_ck_enabled()) return $out;
    global $wpdb;
    foreach (agce_ck_recoverable($limit) as $a) {
        $out['candidates']++;
        $user = get_userdata((int) $a['user_id']);
        $contact = $user ? agme_get_contact(agme_email($user->user_email)) : null;
        if (!$contact) { $out['no_contact']++; continue; }
        if (!agme_can_market($contact['email'])) { $out['not_permitted']++; continue; }
        if (function_exists('wc_get_orders') && wc_get_orders(['customer_id' => (int) $a['user_id'], 'date_created' => '>=' . strtotime($a['started_at'] . ' UTC'), 'limit' => 1, 'return' => 'ids'])) { $out['already_ordered']++; continue; }
        if ($wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . agme_table('executions') . " WHERE contact_id=%d AND event_key LIKE 'checkout:%%' AND created_at>%s", $contact['id'], gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)))) { $out['capped']++; continue; }
        $out['eligible']++;
        $out['items'][] = ['attempt' => (int) $a['id'], 'contact' => (int) $contact['id'], 'stage' => $a['last_step'], 'value_cents' => (int) $a['cart_cents'], 'started_at' => $a['started_at']];
    }
    return $out;
}

/** Reconferência no envio: tentativa que virou pedido, ou consentimento retirado, interrompe. */
function agme_checkout_recheck(array $context)
{
    if (!function_exists('agce_ck_enabled') || !agce_ck_enabled()) return 'coleta do checkout desligada';
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT outcome,last_seen_at FROM ' . $wpdb->prefix . 'agce_checkout WHERE id=%d', (int) ($context['attempt'] ?? 0)), ARRAY_A);
    if (!$row) return 'tentativa removida (retenção ou pedido de apagamento)';
    if ($row['outcome'] !== '') return 'checkout concluído ou pedido criado';
    if (!function_exists('agce_ck_status') || agce_ck_status($row) !== 'exited') return 'checkout ativo ou fora da janela';
    return '';
}

/** Varredura periódica: inscreve cada tentativa elegível uma vez (event_key idempotente), só a partir de agora. */
function agme_checkout_scan()
{
    $workflows = agme_wf_active('checkout_abandoned');
    if (!$workflows) return 0;
    $enrolled = 0;
    $aud = agme_checkout_audience(200);
    foreach ($workflows as $wf) {
        $revision = agme_wf_revision($wf['published_revision']);
        $trigger = $revision ? agme_wf_trigger($revision['definition']) : null;
        if (!$trigger) continue;
        $activated = strtotime((string) ($revision['created_at'] ?? '') . ' UTC') ?: 0; // sem reprocessar histórico anterior à publicação
        foreach ($aud['items'] as $i) {
            $idle = time() - strtotime($i['started_at'] . ' UTC');
            if ($idle < 60 * (int) $trigger['props']['minutes'] || strtotime($i['started_at'] . ' UTC') < $activated) continue;
            if (agme_wf_enroll($wf, $i['contact'], 'checkout:' . $i['attempt'], ['attempt' => $i['attempt'], 'stage' => $i['stage'], 'since' => strtotime($i['started_at'] . ' UTC'), 'link_carrinho' => function_exists('agce_ck_recovery_link') ? agce_ck_recovery_link((int) $i['attempt'], 'checkout') : wc_get_cart_url()], time())) $enrolled++;
        }
    }
    return $enrolled;
}
add_action('agme_checkout_scan', 'agme_checkout_scan');
add_action('init', static function () {
    if (!wp_next_scheduled('agme_checkout_scan')) wp_schedule_event(time() + 600, 'agme_quarter', 'agme_checkout_scan');
});
add_filter('cron_schedules', static function ($s) { $s['agme_quarter'] = ['interval' => 900, 'display' => 'A cada 15 minutos']; return $s; });
