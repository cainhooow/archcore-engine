<?php
/**
 * Pós-entrega: registro de entrega confirmada, pedidos de avaliação e alerta de avaliação negativa.
 * Nenhuma avaliação é guardada aqui: o serviço de avaliações é o dono delas (docs/SERVICE-CONTRACTS.md).
 * Pagamento confirmado e status "Concluído" NÃO significam entrega: só vale o registro explícito.
 */

defined('ABSPATH') || exit;

/* Entrega mais antiga que isto é só registrada: não dispara mensagens sobre compras históricas. */
const AGME_DELIVERY_WINDOW = 30 * DAY_IN_SECONDS;
const AGME_TEST_ALERT = 'suporte@archgti.com.br';

/** Destino do alerta interno: fixo em modo de teste; em modo real, o configurado (vazio desliga). */
function agme_alert_recipient()
{
    $s = agme_settings();
    return 'live' === $s['mode'] ? agme_email($s['review_alert_to']) : AGME_TEST_ALERT;
}

/** @return array|null ['at' => timestamp, 'source' => string, 'reference' => string] */
function agme_delivery($order)
{
    $d = $order ? $order->get_meta('_agme_delivered') : null;
    return is_array($d) && !empty($d['at']) ? $d : null;
}

/** O primeiro registro vale; repetir não duplica nada. @return true|WP_Error */
function agme_register_delivery($order_id, $source, $reference, $delivered_at = 0)
{
    $order = wc_get_order((int) $order_id);
    $source = mb_substr(sanitize_text_field((string) $source), 0, 100);
    $reference = mb_substr(sanitize_text_field((string) $reference), 0, 150);
    if (!$order || 'shop_order' !== $order->get_type()) return new WP_Error('agme_delivery', 'Pedido não encontrado.');
    if ('' === $source || '' === $reference) return new WP_Error('agme_delivery', 'Informe a origem e a referência da prova de entrega.');
    if ($order->has_status(['cancelled', 'refunded', 'failed', 'pending', 'checkout-draft'])) return new WP_Error('agme_delivery', 'A situação do pedido não admite entrega.');
    if (agme_delivery($order)) return true;
    $at = $delivered_at ? (int) $delivered_at : time();
    $created = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0;
    if ($at > time() + 300 || $at < $created) return new WP_Error('agme_delivery', 'Data de entrega fora do intervalo do pedido.');
    $order->update_meta_data('_agme_delivered', ['at' => $at, 'source' => $source, 'reference' => $reference]);
    $order->save();
    $order->add_order_note(sprintf('Entrega registrada em %s (%s: %s).', wp_date('d/m/Y H:i', $at), $source, $reference));
    if ($at > time() - AGME_DELIVERY_WINDOW && function_exists('as_schedule_single_action')) as_schedule_single_action(time(), 'agme_delivery_enroll', [$order->get_id(), 1], 'agme');
    return true;
}

function agme_revoke_delivery($order_id)
{
    $order = wc_get_order((int) $order_id);
    if (!$order || !agme_delivery($order)) return false;
    $order->delete_meta_data('_agme_delivered');
    $order->save();
    $order->add_order_note('Registro de entrega desfeito.');
    agme_stop_delivery_flows($order->get_id(), 'registro de entrega desfeito');
    return true;
}

/* Contrato para transportadoras e integrações. */
add_action('agme_shipment_delivered', static function ($order_id, $data = []) {
    $data = (array) $data;
    agme_register_delivery($order_id, $data['source'] ?? '', $data['reference'] ?? '', $data['delivered_at'] ?? 0);
}, 10, 2);

/* A inscrição roda fora da requisição: a verificação do pagamento pode consultar o provedor. */
add_action('agme_delivery_enroll', static function ($order_id, $attempt = 1) {
    global $wpdb;
    $order = wc_get_order((int) $order_id);
    $workflows = agme_wf_active('order_delivered');
    if (!$workflows || !agme_delivery($order)) return;
    $known = static function () use ($wpdb, $order) { return (bool) $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . agme_table('orders') . ' WHERE order_id=%d', $order->get_id())); };
    if (!$known()) {
        $payment = null;
        if (agme_record_order($order->get_id(), $payment)) do_action('agme_order_paid', $order->get_id());
        if (!$known()) {
            $delay = AGME_VERIFY_DELAYS[max(1, (int) $attempt) - 1] ?? null;
            if ($payment && $payment['retry'] && null !== $delay) as_schedule_single_action(time() + $delay, 'agme_delivery_enroll', [$order->get_id(), (int) $attempt + 1], 'agme');
            return;
        }
    }
    if (!($c = agme_get_contact(agme_email($order->get_billing_email())))) return;
    $ids = [];
    foreach ($order->get_items() as $item) $ids[] = (int) $item->get_product_id();
    $context = ['order_id' => $order->get_id(), 'product_ids' => array_slice(array_values(array_unique($ids)), 0, 6)];
    if (agme_review_block($context)) return;
    foreach ($workflows as $wf) agme_wf_enroll($wf, $c['id'], 'delivery:' . $order->get_id(), $context);
}, 10, 2);

/** @return array ['product' => url, 'order' => url], ou vazio quando o serviço de avaliações não responde */
function agme_review_links($order_id)
{
    $links = (array) apply_filters('agme_review_links', [], (int) $order_id);
    $out = [];
    foreach (['product', 'order'] as $kind) {
        $url = esc_url_raw((string) ($links[$kind] ?? ''), ['https', 'http']);
        if ('' === $url) return [];
        $out[$kind] = $url;
    }
    return $out;
}

/** Motivo para não pedir (mais) avaliação, ou vazio. Conferido a cada passo, ao enfileirar e no despacho. */
function agme_review_block(array $context)
{
    global $wpdb;
    $order = wc_get_order((int) ($context['order_id'] ?? 0));
    if (!$order || $order->has_status(['cancelled', 'refunded', 'failed']) || (float) $order->get_total() - (float) $order->get_total_refunded() <= 0) return 'pedido cancelado ou reembolsado';
    if (!agme_delivery($order)) return 'entrega não registrada';
    if ($order->get_meta('_agme_reviewed') || apply_filters('agme_review_submitted', false, $order->get_id())) return 'avaliação já enviada';
    if (!$wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . agme_table('orders') . ' WHERE order_id=%d', $order->get_id()))) return 'pagamento sem confirmação';
    return agme_review_links($order->get_id()) ? '' : 'serviço de avaliações indisponível';
}

function agme_stop_delivery_flows($order_id, $why)
{
    global $wpdb;
    foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT id,workflow_id FROM ' . agme_table('executions') . ' WHERE event_key=%s', 'delivery:' . (int) $order_id), ARRAY_A) as $e) {
        agme_execution_end((int) $e['id'], 'stopped', $why);
        agme_wf_cancel_messages('wf:' . $e['workflow_id'] . ':' . $e['id'] . ':%');
    }
}

/*
 * O serviço de avaliações avisa cada envio: ['review_id', 'order_id', 'kind' => product|order, 'rating' => 1..5, 'product_id'].
 * Só o fato do envio fica no pedido; texto e nota continuam no serviço de avaliações.
 */
add_action('agme_review_received', static function ($review) {
    $review = (array) $review;
    $order = wc_get_order((int) ($review['order_id'] ?? 0));
    $id = (string) ($review['review_id'] ?? '');
    if (!$order || '' === $id) return;
    if (!$order->get_meta('_agme_reviewed')) {
        $order->update_meta_data('_agme_reviewed', time());
        $order->save();
    }
    agme_stop_delivery_flows($order->get_id(), 'avaliação já enviada');
    $s = agme_settings();
    $rating = (int) ($review['rating'] ?? 0);
    $to = agme_alert_recipient();
    if (!$to || $rating < 1 || $rating > (int) $s['review_alert_max']) return;
    $contact = agme_upsert_contact($to, ['source' => 'atendimento interno']);
    if (!$contact) return;
    $what = 'order' === ($review['kind'] ?? '') ? 'satisfação com o pedido' : 'avaliação de produto';
    $product = !empty($review['product_id']) && ($p = wc_get_product((int) $review['product_id'])) ? ' Produto: ' . html_entity_decode(wp_strip_all_tags($p->get_name()), ENT_QUOTES, 'UTF-8') . '.' : '';
    $subject = "Avaliação negativa: pedido {$order->get_order_number()}, nota $rating";
    if ('live' !== $s['mode']) $subject = apply_filters('agme_test_subject_prefix', '[ARCHGTI TEST]') . ' ' . $subject;
    agme_enqueue($contact, 'neg:' . sha1($id), ['subject' => $subject, 'campaign' => 'atendimento', 'blocks' => [
        ['type' => 'heading', 'value' => 'Cliente insatisfeito'],
        ['type' => 'text', 'value' => "Nota $rating de 5 na $what do pedido {$order->get_order_number()}.$product Leia o texto no serviço de avaliações e entre em contato."],
        ['type' => 'button', 'value' => 'Abrir o pedido', 'url' => $order->get_edit_order_url()],
    ]], 'internal');
});

/* Autorização no checkout: desligada por padrão, nunca vem marcada e desmarcar não é registrado como resposta. */
add_action('woocommerce_review_order_before_submit', static function () {
    if (!agme_settings()['review_optin_checkout']) return;
    // O checkout é redesenhado por AJAX: a marcação feita pelo cliente precisa sobreviver.
    parse_str((string) wp_unslash($_POST['post_data'] ?? ''), $posted); // phpcs:ignore WordPress.Security.NonceVerification
    echo '<p class="form-row agme-review-optin"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox"><input type="checkbox" class="woocommerce-form__input-checkbox" name="agme_review_optin" value="1"' . checked(!empty($posted['agme_review_optin']), true, false) . '> <span>' . esc_html(AGME_REVIEW_LABEL) . '</span></label></p>';
});
add_action('woocommerce_checkout_order_processed', static function ($order_id) {
    if (!agme_settings()['review_optin_checkout'] || empty($_POST['agme_review_optin'])) return; // phpcs:ignore WordPress.Security.NonceVerification
    $order = wc_get_order($order_id);
    $email = $order ? agme_email($order->get_billing_email()) : '';
    if ($email && ($id = agme_upsert_contact($email, ['source' => 'checkout']))) agme_record_consent($id, 'granted', 'checkout', 'Marcou no checkout do pedido ' . (int) $order_id . ': "' . AGME_REVIEW_LABEL . '".', '', AGME_REVIEW_PURPOSE);
});

add_filter('woocommerce_order_actions', static function ($actions, $order = null) {
    if (!current_user_can(AGME_CAP) || !$order) return $actions;
    if (agme_delivery($order)) $actions['agme_undelivered'] = 'Marketing: desfazer registro de entrega';
    else $actions['agme_delivered'] = 'Marketing: registrar entrega confirmada';
    return $actions;
}, 10, 2);
add_action('woocommerce_order_action_agme_delivered', static function ($order) {
    $r = agme_register_delivery($order->get_id(), 'confirmação manual', 'usuário #' . get_current_user_id());
    if (is_wp_error($r)) $order->add_order_note($r->get_error_message());
});
add_action('woocommerce_order_action_agme_undelivered', static function ($order) { agme_revoke_delivery($order->get_id()); });

if (defined('WP_CLI') && WP_CLI) {
    // wp agme delivery <pedido> --reference=<prova> [--source=<origem>] [--at=<AAAA-MM-DD HH:MM>]
    WP_CLI::add_command('agme delivery', static function ($args, $flags) {
        $at = 0;
        if (!empty($flags['at'])) {
            $date = date_create_immutable((string) $flags['at'], wp_timezone());
            if (!$date) WP_CLI::error('Data inválida.');
            $at = $date->getTimestamp();
        }
        $r = agme_register_delivery((int) ($args[0] ?? 0), $flags['source'] ?? 'comprovante', $flags['reference'] ?? '', $at);
        is_wp_error($r) ? WP_CLI::error($r->get_error_message()) : WP_CLI::success('Entrega registrada.');
    });
}
