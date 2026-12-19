<?php
/**
 * Livro de compras confirmadas, base dos segmentos e dos fluxos pós-compra. Status do pedido não prova pagamento.
 *
 * Contrato (docs/PAYMENTS.md): este módulo só CONSOME a leitura do provedor feita pelo Conversion Engine
 * (agce_pagbank_verify, somente consulta) e nunca altera pedido ou cobrança.
 */

defined('ABSPATH') || exit;

/** Esperas entre novas verificações de um pagamento desconhecido ou pendente: 5 min, 30 min, 2 h, 12 h, 24 h. */
const AGME_VERIFY_DELAYS = [300, 1800, 7200, 43200, 86400];

/**
 * confirmed: há prova do pagamento. unconfirmed: o que se sabe diz que não está pago. unknown: não foi possível saber.
 * Somente "confirmed" conta como compra. retry indica que vale consultar de novo mais tarde.
 *
 * @return array{state:string,reason:string,retry:bool}
 */
function agme_payment_state($order)
{
    $r = static function ($state, $reason, $retry = false) { return ['state' => $state, 'reason' => $reason, 'retry' => $retry]; };
    if (!$order) return $r('unknown', 'pedido não encontrado');
    if ($order->has_status(['cancelled', 'refunded', 'failed']) || (float) $order->get_total() - (float) $order->get_total_refunded() <= 0) return $r('unconfirmed', 'cancelado, recusado ou reembolsado');
    if (!function_exists('agce_ga4_confirmed') || !function_exists('agce_is_pagbank') || !function_exists('agce_pagbank_verify') || !function_exists('agce_pay_lock')) return $r('unknown', 'verificação de pagamento indisponível', true);
    if (!$order->is_paid()) return $r('unconfirmed', 'pedido ainda sem pagamento');
    if (!agce_is_pagbank($order)) {
        if (function_exists('agce_attestation') && agce_attestation($order)) return $r('confirmed', 'recebimento atestado manualmente');
        return agce_ga4_confirmed($order) ? $r('confirmed', 'meio de pagamento declarado confiável') : $r('unknown', 'meio de pagamento sem confirmação automática');
    }
    // Falta de identificador não prova falta de pagamento.
    if (!agce_ga4_confirmed($order)) return $r('unknown', 'sem identificador de pagamento');
    // Evidência compartilhada ainda vigente: vale quando a consulta ao vivo não pode ser feita ou não responde.
    $evidence = static function () use ($order, $r) {
        return function_exists('agce_financial_confirms') && agce_financial_confirms($order) ? $r('confirmed', 'pagamento confirmado pela evidência vigente') : null;
    };
    // Mesma pausa e mesma trava por pedido usadas pelo aviso do PagBank e pela reconciliação.
    if (get_transient('agce_reconcile_cooldown')) return $evidence() ?: $r('unknown', 'PagBank limitou as consultas', true);
    if (!agce_pay_lock($order->get_id())) return $r('unknown', 'pedido sendo atualizado', true);
    try {
        $v = agce_pagbank_verify($order);
    } catch (\Throwable $e) {
        $v = [];
    } finally {
        agce_pay_unlock($order->get_id());
    }
    if (429 === ($v['http'] ?? 0)) set_transient('agce_reconcile_cooldown', 1, 30 * MINUTE_IN_SECONDS);
    // Fora da trava (a atualização das outras tentativas a obtém de novo).
    if ('paid' !== ($v['state'] ?? '') && ($confirmed = $evidence())) return $confirmed;
    switch ($v['state'] ?? '') {
        case 'paid': return $r('confirmed', 'cobrança paga no PagBank');
        case 'pending': return $r('unconfirmed', 'cobrança ainda não paga', true);
        case 'unpaid': return $r('unconfirmed', 'cobrança recusada ou cancelada');
        case 'mismatch': return $r('unconfirmed', 'cobrança diverge do pedido');
    }
    return $r('unknown', 'PagBank sem resposta conclusiva', true);
}

function agme_order_verified($order, $payment = null)
{
    $payment = $payment ?: agme_payment_state($order);
    return (bool) apply_filters('agme_order_verified', 'confirmed' === $payment['state'], $order, $payment);
}

/** @return bool true quando o pedido passou a constar como pago nesta chamada; $payment recebe a leitura, se houve */
function agme_record_order($order_id, &$payment = null)
{
    global $wpdb;
    $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
    if (!$order || 'shop_order' !== $order->get_type() || !($email = agme_email($order->get_billing_email()))) return false;
    $t = agme_table('orders');
    $items = agme_table('order_items');
    $net = (float) $order->get_total() - (float) $order->get_total_refunded();
    $known = (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM $t WHERE order_id=%d", $order->get_id()));
    // Estorno integral feito só no PagBank: já registrado na evidência, vale quando o pedido é reavaliado.
    $refunded = $known && function_exists('agce_financial_confirmation_read') && 'full' === agce_financial_confirmation_read($order)['refund']['state'];
    if ($refunded || $order->has_status(['cancelled', 'refunded', 'failed']) || $net <= 0) {
        agme_forget_order($order->get_id());
        return false;
    }
    if ($known) {
        $wpdb->update($t, ['total' => $net], ['order_id' => $order->get_id()]);
        return false;
    }
    $payment = agme_payment_state($order);
    if (!agme_order_verified($order, $payment)) return false;
    // A consulta demora: um cancelamento ou reembolso gravado nesse intervalo prevalece.
    if (function_exists('agce_fresh_order')) $order = agce_fresh_order($order_id);
    if (!$order || $order->has_status(['cancelled', 'refunded', 'failed'])) return false;
    $net = (float) $order->get_total() - (float) $order->get_total_refunded();
    if ($net <= 0) return false;
    $paid = $order->get_date_paid() ?: $order->get_date_created();
    if (1 !== $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $t (order_id,email,total,paid_at) VALUES (%d,%s,%f,%s)", $order->get_id(), $email, $net, gmdate('Y-m-d H:i:s', $paid ? $paid->getTimestamp() : time())))) return false;
    foreach ($order->get_items() as $item) {
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $items (order_id,product_id,variation_id) VALUES (%d,%d,%d)", $order->get_id(), $item->get_product_id(), $item->get_variation_id()));
    }
    return true;
}

/* Retira a compra do livro, sem disparar fluxo. */
function agme_forget_order($order_id)
{
    global $wpdb;
    $wpdb->delete(agme_table('orders'), ['order_id' => (int) $order_id]);
    $wpdb->delete(agme_table('order_items'), ['order_id' => (int) $order_id]);
}
add_action('agce_financial_revoked', 'agme_forget_order');

function agme_queue_order($order_id)
{
    if (!function_exists('as_schedule_single_action')) return;
    $id = (int) $order_id;
    if (as_has_scheduled_action('agme_verify_order', [$id, 1], 'agme')) return;
    // Um acontecimento novo reinicia a sequência: nunca há duas cadeias de consultas para o mesmo pedido.
    for ($attempt = 2; $attempt <= count(AGME_VERIFY_DELAYS) + 1; $attempt++) as_unschedule_all_actions('agme_verify_order', [$id, $attempt], 'agme');
    as_schedule_single_action(time() + MINUTE_IN_SECONDS, 'agme_verify_order', [$id, 1], 'agme');
}
foreach (['woocommerce_payment_complete', 'woocommerce_order_status_processing', 'woocommerce_order_status_completed', 'woocommerce_order_status_cancelled', 'woocommerce_order_status_refunded', 'woocommerce_order_refunded'] as $hook) add_action($hook, 'agme_queue_order', 30, 1);

add_action('agme_verify_order', static function ($order_id, $attempt = 1) {
    $payment = null;
    if (agme_record_order($order_id, $payment)) {
        do_action('agme_order_paid', (int) $order_id);
        return;
    }
    if (!$payment || 'confirmed' === $payment['state']) return;
    $delay = AGME_VERIFY_DELAYS[max(1, (int) $attempt) - 1] ?? null;
    if ($payment['retry'] && null !== $delay) {
        as_schedule_single_action(time() + $delay, 'agme_verify_order', [(int) $order_id, (int) $attempt + 1], 'agme');
    } elseif (('unknown' === $payment['state'] || $payment['retry']) && function_exists('wc_get_logger')) {
        // Nunca vira confirmado por desistência: fica registrado para conferência manual.
        wc_get_logger()->warning('Compra não registrada: pagamento ' . $payment['state'] . ' (' . $payment['reason'] . ')', ['source' => 'agme-payments', 'order' => (int) $order_id]);
    }
}, 10, 2);

if (defined('WP_CLI') && WP_CLI) {
    // Carga histórica sob demanda: grava somente o livro, sem disparar nenhum fluxo.
    WP_CLI::add_command('agme orders-backfill', static function ($args, $flags) {
        $ids = wc_get_orders(['limit' => max(1, min(500, (int) ($flags['limit'] ?? 100))), 'offset' => (int) ($flags['offset'] ?? 0), 'status' => ['processing', 'completed'], 'type' => 'shop_order', 'return' => 'ids', 'orderby' => 'ID', 'order' => 'ASC']);
        $n = 0;
        foreach ($ids as $id) $n += agme_record_order($id) ? 1 : 0;
        WP_CLI::success(count($ids) . ' pedido(s) conferido(s), ' . $n . ' com pagamento confirmado registrado(s).');
    });
}
