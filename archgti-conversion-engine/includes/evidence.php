<?php
/**
 * Evidência financeira persistente (contrato versão 1, docs/FINANCIAL-EVIDENCE.md).
 *
 * Não é outro verificador: só registra o que agce_pagbank_verify() leu do provedor e entrega uma leitura local.
 * Estado financeiro (state) e atualidade (freshness) são independentes; falha de consulta não apaga nada.
 */

defined('ABSPATH') || exit;

const AGCE_EVIDENCE = '_agce_financial';
const AGCE_ATTEMPTS = '_agce_charge_attempts';
const AGCE_ATTESTATION = '_agce_attestation';
const AGCE_REFRESH = 'agce_financial_refresh';
const AGCE_TTL_CONCLUSIVE = 900;
const AGCE_TTL_OPEN = 300;
const AGCE_ATTEMPTS_MAX = 5;
const AGCE_RENEW_CALLS = 5;

function agce_minor($value)
{
    return (int) round((float) $value * 100);
}

/* O plugin PagBank sobrescreve o ID da cobrança a cada tentativa: guarda os anteriores. */
add_action('woocommerce_before_order_object_save', static function ($order) {
    if (!$order instanceof WC_Order || !agce_is_pagbank($order)) return;
    $id = (string) $order->get_meta('_pagbank_charge_id');
    $list = array_values((array) ($order->get_meta(AGCE_ATTEMPTS) ?: []));
    if ('' === $id || in_array($id, $list, true)) return;
    $list[] = $id;
    $order->update_meta_data(AGCE_ATTEMPTS, array_slice($list, -AGCE_ATTEMPTS_MAX));
});

function agce_attempt_ids($order)
{
    $ids = array_values((array) ($order->get_meta(AGCE_ATTEMPTS) ?: []));
    $ids[] = (string) $order->get_meta('_pagbank_charge_id');
    return array_values(array_unique(array_filter($ids)));
}

/* A evidência vale apenas para o pedido como ele estava quando foi lida. */
function agce_binding($order)
{
    return [
        'method' => (string) $order->get_payment_method(),
        'environment' => (string) ($order->get_meta('_pagbank_environment') ?: 'production'),
        'amount_minor' => agce_minor($order->get_total()),
        'currency' => (string) $order->get_currency(),
        'charge_id' => (string) $order->get_meta('_pagbank_charge_id'),
        'reference' => (string) $order->get_meta('_pagbank_reference_signature'),
    ];
}

/* Estado do pedido derivado de todas as tentativas conhecidas: uma recusada não apaga outra paga. */
function agce_evidence_derive($ids, $attempts, $current)
{
    foreach (array_reverse($ids) as $id) {
        if ('paid' === ($attempts[$id]['state'] ?? '')) return ['confirmed', $id, ''];
    }
    $states = [];
    foreach ($ids as $id) {
        if (!isset($attempts[$id])) return ['unknown', $current, 'attempts_not_checked'];
        $states[$id] = $attempts[$id]['state'];
    }
    if ($id = array_search('pending', $states, true)) return ['unconfirmed', $id, 'pending'];
    if ($id = array_search('mismatch', $states, true)) return ['unknown', $id, 'mismatch'];
    return $states ? ['unconfirmed', $current, 'not_paid'] : ['unknown', $current, 'no_reading'];
}

/** Chamado somente por agce_pagbank_verify(). Nunca altera status, total ou datas do pedido. */
function agce_evidence_record($order, $charge_id, $result, $charge = null)
{
    // Cópia própria: o objeto recebido pode estar no meio de payment_complete().
    $fresh = $order && $order->get_id() ? wc_get_order($order->get_id()) : null;
    if (!$fresh || '' === (string) $charge_id) return;
    $now = time();
    $e = (array) ($fresh->get_meta(AGCE_EVIDENCE) ?: []) + ['version' => 1, 'attempts' => [], 'last_confirmed' => null, 'failure' => null];
    if ('unknown' === $result['state'] || !is_array($charge)) {
        $e['failure'] = ['at' => $now, 'http' => (int) $result['http'], 'reason' => (string) $result['reason']];
    } else {
        $summary = $charge['amount']['summary'] ?? null;
        $paid = is_array($summary) ? (int) ($summary['paid'] ?? 0) : null;
        $refunded = is_array($summary) ? (int) ($summary['refunded'] ?? 0) : null;
        $state = $result['state'];
        // Estorno integral chega como CANCELED: o pagamento existiu e o reembolso é outra dimensão.
        // A promoção exige o mesmo vínculo de uma cobrança paga: referência legível, moeda e valor do pedido.
        if ('unpaid' === $state && $paid > 0 && $refunded > 0) {
            $total = agce_minor($fresh->get_total());
            $value = (int) ($charge['amount']['value'] ?? -1) - (int) ($charge['amount']['fees']['buyer']['interest']['total'] ?? 0);
            $bound = true === agce_pagbank_reference_matches($fresh, $charge['reference_id'] ?? '') && ($charge['amount']['currency'] ?? '') === $fresh->get_currency()
                && abs($value - $total) <= 1 && $paid >= $total - 1;
            $state = $bound ? 'paid' : 'mismatch';
        }
        $e['attempts'][$charge_id] = [
            'state' => $state, 'status' => (string) $result['status'], 'checked_at' => $now,
            'amount_minor' => isset($charge['amount']['value']) ? (int) $charge['amount']['value'] - (int) ($charge['amount']['fees']['buyer']['interest']['total'] ?? 0) : null,
            'currency' => (string) ($charge['amount']['currency'] ?? ''),
            'refunded_minor' => $refunded, 'paid_minor' => $paid,
        ];
        $e['failure'] = null;
        $e['binding'] = agce_binding($fresh);
        $ids = agce_attempt_ids($fresh);
        if (!in_array($charge_id, $ids, true)) $ids[] = $charge_id;
        $e['attempts'] = array_intersect_key($e['attempts'], array_flip($ids));
        [$e['state'], $e['charge_id'], $e['reason']] = agce_evidence_derive($ids, $e['attempts'], $e['binding']['charge_id']);
        $decisive = $e['attempts'][$e['charge_id']] ?? $e['attempts'][$charge_id];
        $e['checked_at'] = $decisive['checked_at'];
        $e['expires_at'] = $e['checked_at'] + ('confirmed' === $e['state'] || 'not_paid' === $e['reason'] ? AGCE_TTL_CONCLUSIVE : AGCE_TTL_OPEN);
        if ('confirmed' === $e['state']) $e['last_confirmed'] = ['charge_id' => $e['charge_id']] + $decisive;
    }
    $fresh->update_meta_data(AGCE_EVIDENCE, $e);
    $fresh->save_meta_data();
}

function agce_attestation($order)
{
    $a = (array) ($order->get_meta(AGCE_ATTESTATION) ?: []);
    if (!$a || !empty($a['revoked_at']) || agce_is_pagbank($order)) return null;
    $same = $a['method'] === $order->get_payment_method() && $a['currency'] === $order->get_currency() && $a['amount_minor'] === agce_minor($order->get_total());
    return $same ? $a : null;
}

/* Pagamento recebido fora do PagBank: atestação individual, com responsável, referência e revogação. */
function agce_financial_attest(WC_Order $order, $reference)
{
    $reference = sanitize_text_field((string) $reference);
    if (!current_user_can('manage_woocommerce')) return new WP_Error('forbidden', 'Sem permissão para atestar pagamentos.');
    if (agce_is_pagbank($order) || '' === (string) $order->get_payment_method()) return new WP_Error('gateway', 'Atestação manual não se aplica a este meio de pagamento.');
    if (strlen($reference) < 4 || strlen($reference) > 80) return new WP_Error('reference', 'Informe a referência do comprovante (4 a 80 caracteres).');
    $order->update_meta_data(AGCE_ATTESTATION, ['by' => get_current_user_id(), 'at' => time(), 'reference' => $reference, 'method' => $order->get_payment_method(),
        'amount_minor' => agce_minor($order->get_total()), 'currency' => $order->get_currency(), 'revoked_at' => null]);
    $order->save_meta_data();
    $order->add_order_note('Recebimento atestado manualmente (referência: ' . $reference . ').', 0, true);
    return true;
}

function agce_financial_revoke(WC_Order $order)
{
    if (!current_user_can('manage_woocommerce')) return new WP_Error('forbidden', 'Sem permissão para revogar atestações.');
    $a = (array) ($order->get_meta(AGCE_ATTESTATION) ?: []);
    if (!$a || !empty($a['revoked_at'])) return new WP_Error('missing', 'Não há atestação vigente.');
    $order->update_meta_data(AGCE_ATTESTATION, ['revoked_at' => time(), 'revoked_by' => get_current_user_id()] + $a);
    $order->save_meta_data();
    $order->add_order_note('Atestação manual de recebimento revogada.', 0, true);
    // Ato explícito do operador (não é publicação de leitura): consumidores retiram o que contavam por ele.
    do_action('agce_financial_revoked', $order->get_id());
    return true;
}

/**
 * Leitura local: zero HTTP, zero gravação, zero hooks comerciais. A autorização do pedido é do chamador.
 */
function agce_financial_confirmation_read(WC_Order $order): array
{
    $none = [
        'version' => 1, 'state' => 'unknown', 'source' => agce_is_pagbank($order) ? 'pagbank' : 'manual', 'freshness' => 'missing',
        'checked_at' => null, 'expires_at' => null, 'available' => false, 'provider' => agce_is_pagbank($order) ? 'pagbank' : null,
        'method' => null, 'provider_ids' => ['order_id' => null, 'charge_id' => null], 'charge_status' => null, 'amount_minor' => null, 'currency' => null,
        'refund' => ['state' => 'unknown', 'amount_minor' => null, 'currency' => null, 'source' => null, 'checked_at' => null],
    ];
    if (!agce_is_pagbank($order)) {
        if (!($a = agce_attestation($order))) return $none;
        // As datas são as da atestação: abrir o pedido nunca renova a validade (contrato v1). Atestar de novo renova.
        $checked = (int) $a['at'];
        $expires = $checked + AGCE_TTL_CONCLUSIVE;
        return ['state' => 'confirmed', 'source' => 'manual', 'freshness' => $expires > time() ? 'current' : 'stale', 'checked_at' => $checked, 'expires_at' => $expires,
            'available' => true, 'method' => 'manual_attestation', 'amount_minor' => $a['amount_minor'], 'currency' => $a['currency']] + $none;
    }
    $e = (array) ($order->get_meta(AGCE_EVIDENCE) ?: []);
    if (1 !== ($e['version'] ?? null) || empty($e['state']) || ($e['binding'] ?? null) !== agce_binding($order)) return $none;
    $a = $e['attempts'][$e['charge_id']] ?? [];
    $refund = $none['refund'];
    if ('confirmed' === $e['state'] && null !== ($a['refunded_minor'] ?? null)) {
        $r = $a['refunded_minor'];
        $refund = ['state' => $r <= 0 ? 'none' : ($r >= (int) $a['paid_minor'] ? 'full' : 'partial'), 'amount_minor' => $r, 'currency' => $a['currency'], 'source' => 'pagbank', 'checked_at' => $a['checked_at']];
    }
    return [
        'state' => $e['state'], 'freshness' => $e['expires_at'] > time() ? 'current' : 'stale',
        'checked_at' => $e['checked_at'], 'expires_at' => $e['expires_at'], 'available' => true, 'method' => 'provider_charge_read',
        'provider_ids' => ['order_id' => (string) $order->get_meta('_pagbank_order_id') ?: null, 'charge_id' => $e['charge_id']],
        'charge_status' => $a['status'] ?? null, 'amount_minor' => 'confirmed' === $e['state'] ? $a['amount_minor'] : null,
        'currency' => 'confirmed' === $e['state'] ? $a['currency'] : null, 'refund' => $refund,
    ] + $none;
}

/**
 * Consulta a cobrança atual e, se ela não estiver paga, as tentativas anteriores ainda não conclusivas.
 *
 * @return array{calls:int,http:int,failed:bool}
 */
function agce_financial_refresh($order_id, $max = AGCE_ATTEMPTS_MAX)
{
    $run = ['calls' => 0, 'http' => 0, 'failed' => false];
    if (get_transient('agce_reconcile_cooldown') || !agce_pay_lock($order_id)) return $run;
    try {
        $order = agce_fresh_order($order_id);
        if (!$order || !agce_is_pagbank($order)) return $run;
        $current = (string) $order->get_meta('_pagbank_charge_id');
        foreach (array_reverse(agce_attempt_ids($order)) as $id) {
            if ($run['calls'] >= $max) break;
            $known = $order->get_meta(AGCE_EVIDENCE)['attempts'][$id]['state'] ?? '';
            if ($id !== $current && in_array($known, ['unpaid', 'mismatch'], true)) continue;
            $v = agce_pagbank_verify($order, $id);
            $run['calls']++;
            $run['http'] = $v['http'];
            if ('unknown' === $v['state']) $run['failed'] = true;
            if (429 === $v['http']) set_transient('agce_reconcile_cooldown', 1, 30 * MINUTE_IN_SECONDS);
            if ('paid' === $v['state'] || 429 === $v['http']) break;
            $order = agce_fresh_order($order_id);
        }
    } finally {
        agce_pay_unlock($order_id);
    }
    return $run;
}

/**
 * Para GA4, Marketing e reconciliação, depois que a consulta da cobrança atual NÃO respondeu "paga": a evidência
 * compartilhada ainda sustenta a compra? Vale a confirmação vigente (uma falha de consulta não a apaga; outra tentativa
 * paga a mantém), nunca com estorno integral. Só consulta o provedor quando há outras tentativas ainda sem resposta.
 * Não é outro verificador e não deve ser chamada em telas.
 */
function agce_financial_confirms($order)
{
    if (!$order || !agce_is_pagbank($order)) return false;
    $id = $order->get_id();
    $paid = static function () use ($id) {
        $r = agce_financial_confirmation_read(agce_fresh_order($id));
        return 'confirmed' === $r['state'] && 'current' === $r['freshness'] && 'full' !== $r['refund']['state'];
    };
    if ($paid()) return true;
    if (count(agce_attempt_ids($order)) < 2) return false;
    agce_financial_refresh($id);
    return $paid();
}

/* Webhook, conclusão e reembolso atualizam a evidência depois, fora da requisição do visitante. */
function agce_financial_schedule($order_id)
{
    $order = wc_get_order($order_id);
    if (!$order || !function_exists('as_schedule_single_action') || !agce_is_pagbank($order) || !$order->get_meta('_pagbank_charge_id')) return;
    if (!as_has_scheduled_action(AGCE_REFRESH, [$order->get_id()], 'agce')) as_schedule_single_action(time() + MINUTE_IN_SECONDS, AGCE_REFRESH, [$order->get_id()], 'agce');
}
foreach (['woocommerce_payment_complete', 'woocommerce_order_status_on-hold', 'woocommerce_order_status_failed', 'woocommerce_order_status_cancelled', 'woocommerce_order_refunded'] as $agce_hook) add_action($agce_hook, 'agce_financial_schedule', 40, 1);
add_action(AGCE_REFRESH, 'agce_financial_refresh', 10, 1);

/*
 * Mesmo trabalhador da reconciliação, com o que sobrar do orçamento: renova confirmações vencidas de pedidos ainda
 * em preparo. Só pedidos que já têm evidência (nenhuma carga histórica) e criados há até 10 dias.
 */
function agce_financial_renew($budget, $start)
{
    $out = ['renewed' => 0, 'stale' => 0, 'stopped' => ''];
    $orders = wc_get_orders(['limit' => 100, 'type' => 'shop_order', 'status' => 'processing', 'orderby' => 'date', 'order' => 'DESC',
        'payment_method' => AGCE_PAGBANK_METHODS, 'date_created' => '>' . ($start - 10 * DAY_IN_SECONDS)]);
    $due = [];
    foreach ($orders as $order) {
        $e = (array) ($order->get_meta(AGCE_EVIDENCE) ?: []);
        if ('confirmed' !== ($e['state'] ?? '') || $e['expires_at'] > $start) continue;
        // Falha recente espera um intervalo antes de nova tentativa.
        if ((int) ($e['failure']['at'] ?? 0) > $start - HOUR_IN_SECONDS) continue;
        $due[$order->get_id()] = $e['checked_at'];
    }
    $out['stale'] = count($due);
    asort($due);
    $calls = 0;
    $failures = 0;
    foreach (array_keys($due) as $id) {
        if ($calls >= $budget || time() - $start > 60) break;
        $run = agce_financial_refresh($id, 1);
        $calls += $run['calls'];
        if (!$run['calls']) continue;
        if (!$run['failed']) { $out['renewed']++; $failures = 0; continue; }
        if (429 === $run['http'] || ++$failures >= 3) { $out['stopped'] = 429 === $run['http'] ? 'PagBank limitou as requisições' : 'três falhas seguidas'; break; }
    }
    return $out;
}

if (defined('WP_CLI') && WP_CLI) {
    // wp agce financial read|attest|revoke <pedido> [--reference=...] --user=<operador>
    WP_CLI::add_command('agce financial', static function ($args, $flags) {
        $order = wc_get_order((int) ($args[1] ?? 0));
        if (!$order) WP_CLI::error('Pedido não encontrado.');
        if ('read' === $args[0]) return WP_CLI::line(wp_json_encode(agce_financial_confirmation_read($order)));
        if (!in_array($args[0], ['attest', 'revoke'], true)) WP_CLI::error('Use read, attest ou revoke.');
        $r = 'attest' === $args[0] ? agce_financial_attest($order, $flags['reference'] ?? '') : agce_financial_revoke($order);
        is_wp_error($r) ? WP_CLI::error($r->get_error_message()) : WP_CLI::success('Registrado.');
    });
}
