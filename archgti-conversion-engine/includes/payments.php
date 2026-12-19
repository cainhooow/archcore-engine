<?php
/**
 * Confirmação e reconciliação de pagamentos PagBank.
 * Só consulta (GET) a cobrança e aplica o mesmo mapeamento do plugin PagBank. Sem resposta conclusiva, nada muda.
 */

defined('ABSPATH') || exit;

const AGCE_RECONCILE = 'agce_pagbank_reconcile';
const AGCE_RECONCILE_CALLS = 15;
const AGCE_PAGBANK_METHODS = ['pagbank_pix', 'pagbank_boleto', 'pagbank_credit_card', 'pagbank_checkout', 'pagbank_google_pay', 'pagbank_apple_pay', 'pagbank_pay_with_pagbank'];

function agce_is_pagbank($order)
{
    return 0 === strpos((string) $order->get_payment_method(), 'pagbank');
}

/* Trava por pedido compartilhada entre webhook e reconciliação (liberada ao fim da conexão). */
function agce_pay_lock($order_id, $wait = 0)
{
    global $wpdb;
    return '1' === (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,%d)', 'agce_pay_' . md5(DB_NAME . $wpdb->prefix) . '_' . (int) $order_id, $wait));
}

function agce_pay_unlock($order_id)
{
    global $wpdb;
    $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', 'agce_pay_' . md5(DB_NAME . $wpdb->prefix) . '_' . (int) $order_id));
}

/* Descarta a cópia local do pedido para ler o que outro processo acabou de gravar. */
function agce_fresh_order($order_id)
{
    if (function_exists('wp_cache_supports') && wp_cache_supports('flush_runtime')) wp_cache_flush_runtime();
    clean_post_cache($order_id);
    return wc_get_order($order_id);
}

/* Webhooks repetidos ou simultâneos do mesmo pedido são processados um por vez (evita e-mail em dobro). */
add_action('woocommerce_api_pagbank_woocommerce_handler', static function () {
    $handler = 'PagBank_WooCommerce\\Presentation\\WebhookHandler';
    // O mesmo critério do handler: outro tipo de conteúdo é ignorado por ele.
    if ('application/json' !== ($_SERVER['CONTENT_TYPE'] ?? '')) return;
    $payload = json_decode((string) file_get_contents('php://input'), true);
    $reference = is_array($payload) && is_string($payload['reference_id'] ?? null) ? $payload['reference_id'] : null;
    if (!$reference || !class_exists($handler) || !($parsed = $handler::parse_reference_id($reference))) return;
    $order_id = (int) $parsed['order_id'];
    register_shutdown_function(static function () use ($order_id) {
        // 200 só é devolvido depois de a assinatura do pedido conferir e a cobrança ser relida no PagBank.
        if (200 === http_response_code() && wc_get_order($order_id)) update_option('agce_webhook_last', time(), false);
    });
    // Sem obter a trava o aviso segue assim mesmo: perder a notificação seria pior.
    agce_pay_lock($parsed['order_id'], 10);
}, 1);

/* null quando a referência não permite decidir; false quando aponta para outro pedido. */
function agce_pagbank_reference_matches($order, $reference)
{
    $handler = 'PagBank_WooCommerce\\Presentation\\WebhookHandler';
    if (!$reference || !method_exists($handler, 'parse_reference_id') || !($parsed = $handler::parse_reference_id((string) $reference))) return null;
    if ((int) $parsed['order_id'] !== $order->get_id()) return false;
    $signature = (string) $order->get_meta('_pagbank_reference_signature');
    return 'signed' !== ($parsed['kind'] ?? '') || '' === $signature || hash_equals($signature, (string) $parsed['hash']);
}

/**
 * Leitura única da situação financeira no provedor.
 *
 * Toda leitura é registrada como evidência (evidence.php).
 *
 * @param string|null $charge_id tentativa anterior do mesmo pedido; padrão: a cobrança atual
 * @return array{state:string,status:string,reason:string,http:int} state: paid|unpaid|pending|mismatch|unknown
 */
function agce_pagbank_verify($order, $charge_id = null)
{
    $charge_id = (string) ($charge_id ?: $order->get_meta('_pagbank_charge_id'));
    $charge = null;
    $result = agce_pagbank_assess($order, $charge_id, $charge);
    if (function_exists('agce_evidence_record')) agce_evidence_record($order, $charge_id, $result, $charge);
    return $result;
}

function agce_pagbank_assess($order, $charge_id, &$charge)
{
    $result = ['state' => 'unknown', 'status' => '', 'reason' => '', 'http' => 0];
    $handler = 'PagBank_WooCommerce\\Presentation\\WebhookHandler';
    $class = 'PagBank_WooCommerce\\Presentation\\Api';
    if (!$charge_id) return ['reason' => 'sem identificador de cobrança'] + $result;
    if (!class_exists($handler)) return ['reason' => 'integração PagBank indisponível'] + $result;

    $http = 0;
    $watch = static function ($response) use (&$http) {
        $http = (int) wp_remote_retrieve_response_code($response);
        return $response;
    };
    add_filter('http_response', $watch);
    try {
        $charge = apply_filters('agce_pagbank_charge', null, $order, $charge_id);
        if (null === $charge && class_exists($class)) $charge = (new $class($order->get_meta('_pagbank_environment') ?: 'production'))->get_charge($charge_id);
    } catch (\Throwable $e) {
        $charge = null;
    }
    remove_filter('http_response', $watch);
    if (is_wp_error($charge) && 'rate_limited' === $charge->get_error_code()) $http = 429;
    $result['http'] = $http;
    if (!is_array($charge) || empty($charge['status']) || ($charge['id'] ?? '') !== $charge_id) return ['reason' => 'consulta sem resposta conclusiva'] + $result;

    $result['status'] = sanitize_text_field((string) $charge['status']);
    $reference = agce_pagbank_reference_matches($order, $charge['reference_id'] ?? '');
    if (false === $reference) return ['state' => 'mismatch', 'reason' => 'cobrança pertence a outro pedido'] + $result;
    $mapped = $handler::map_charge_status($result['status']);
    // Sem referência legível não há vínculo comprovado: nunca confirma (e também não recusa).
    if ('completed' === $mapped && null === $reference) return ['reason' => 'referência da cobrança não verificável'] + $result;
    if ('completed' === $mapped) {
        $amount = $charge['amount'] ?? [];
        // Juros pagos pelo comprador vêm somados ao valor da cobrança.
        $cents = (int) ($amount['value'] ?? -1) - (int) ($amount['fees']['buyer']['interest']['total'] ?? 0);
        if (($amount['currency'] ?? '') !== $order->get_currency()) return ['state' => 'mismatch', 'reason' => 'moeda diferente'] + $result;
        // O plugin PagBank trunca ao converter para centavos (77,99 vira 7798): 1 centavo não é divergência.
        if (abs($cents - (int) round((float) $order->get_total() * 100)) > 1) return ['state' => 'mismatch', 'reason' => 'valor diferente'] + $result;
        return ['state' => 'paid'] + $result;
    }
    if (in_array($mapped, ['failed', 'cancelled'], true)) return ['state' => 'unpaid'] + $result;
    if ('on-hold' === $mapped) return ['state' => 'pending'] + $result;
    return $result;
}

/*
 * PagBank 2.0.3 (terceiro, não alterado): cartão IN_ANALYSIS vai a "Aguardando" e logo recebe payment_complete(),
 * aparecendo como pago. Aqui o pedido continua aguardando, sem data de pagamento, somente quando o provedor responde
 * que a cobrança está pendente. Sem resposta conclusiva nada muda. O aviso PAID/DECLINED (ou a reconciliação)
 * conclui depois pelo caminho normal. Desligar: add_filter('agce_pagbank_hold_analysis', '__return_false').
 */
add_filter('woocommerce_payment_complete_order_status', static function ($next, $order_id, $order = null) {
    if (!$order || !agce_is_pagbank($order) || !$order->has_status('on-hold') || !apply_filters('agce_pagbank_hold_analysis', true, $order)) return $next;
    $v = agce_pagbank_verify($order);
    if ('pending' !== $v['state']) return $next;
    $order->set_date_paid(null);
    $order->add_order_note('PagBank ainda não confirmou o pagamento (' . $v['status'] . '). Pedido mantido aguardando: não envie o produto.');
    wc_get_logger()->warning('payment_complete retido: cobrança pendente no PagBank', ['source' => 'agce-payments', 'order' => $order->get_id(), 'status' => $v['status']]);
    return 'on-hold';
}, 20, 3);

/* O webhook tem prioridade: a consulta só entra depois de uma folga (10 min no Pix, 1 h nos demais). */
function agce_reconcile_due($order, $now)
{
    $created = $order->get_date_created();
    if (!$created) return false;
    $age = $now - $created->getTimestamp();
    $wait = 'pagbank_pix' === $order->get_payment_method() ? 10 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS;
    return $age > $wait && $age < 10 * DAY_IN_SECONDS && $now >= (int) $order->get_meta('_agce_reconcile_next');
}

/* Pedido parado é consultado cada vez menos: a cada execução na 1ª hora, de hora em hora no 1º dia, depois a cada 6 h. */
function agce_reconcile_backoff($order, $now)
{
    $age = $now - $order->get_date_created()->getTimestamp();
    return $age < HOUR_IN_SECONDS ? 0 : ($age < DAY_IN_SECONDS ? HOUR_IN_SECONDS : 6 * HOUR_IN_SECONDS);
}

/** @return array{0:string,1:array} resultado aplicado ('' = nada mudou) e a leitura do provedor */
function agce_reconcile_apply($order_id)
{
    $handler = 'PagBank_WooCommerce\\Presentation\\WebhookHandler';
    // Webhook em andamento para este pedido: deixa para a próxima execução.
    if (!agce_pay_lock($order_id)) return ['', ['state' => 'locked', 'http' => 0]];
    try {
        $order = agce_fresh_order($order_id);
        if (!$order || !$order->has_status('on-hold') || !agce_is_pagbank($order) || !$order->get_meta('_pagbank_charge_id')) return ['', ['state' => 'skipped', 'http' => 0]];
        $v = agce_pagbank_verify($order);
        $log = ['source' => 'agce-payments', 'order' => $order->get_id(), 'status' => $v['status'], 'http' => $v['http']];
        if ('unknown' === $v['state']) {
            wc_get_logger()->warning('Consulta sem resposta conclusiva', $log);
            return ['', $v];
        }
        // Cobrança atual recusada, mas outra tentativa paga: não recusa um pedido pago; fica para conferência.
        if ('unpaid' === $v['state'] && function_exists('agce_financial_confirms') && agce_financial_confirms(agce_fresh_order($order_id))) {
            $v = ['state' => 'mismatch', 'reason' => 'outra tentativa do pedido consta paga'] + $v;
        }
        $order = agce_fresh_order($order_id);
        if (!$order->has_status('on-hold')) return ['', $v];
        $order->update_meta_data('_agce_reconcile_next', time() + agce_reconcile_backoff($order, time()));
        if ('mismatch' === $v['state'] && !$order->get_meta('_agce_reconcile_mismatch')) {
            $order->update_meta_data('_agce_reconcile_mismatch', $v['reason']);
            $order->add_order_note('Reconciliação automática: conferir manualmente no PagBank (' . $v['reason'] . '). O status não foi alterado.');
            wc_get_logger()->error('Divergência: ' . $v['reason'], $log);
        }
        $order->save_meta_data();
        if (!in_array($v['state'], ['paid', 'unpaid'], true)) return ['', $v];

        $target = $handler::map_charge_status($v['status']);
        $note = sprintf('Reconciliação automática: o PagBank informa %s e o aviso não havia atualizado o pedido.', $v['status']);
        if ('completed' === $target) {
            $order->add_order_note($note);
            $order->payment_complete((string) $order->get_meta('_pagbank_charge_id'));
        } else {
            $order->update_status($target, $note . ' ');
        }
        do_action('pagbank_order_' . $target, $order);
        wc_get_logger()->info('Pedido reconciliado: ' . $target, $log);
        return [$target, $v];
    } finally {
        agce_pay_unlock($order_id);
    }
}

function agce_reconcile_order($order_id)
{
    return agce_reconcile_apply($order_id)[0];
}

add_action(AGCE_RECONCILE, static function () {
    $start = time();
    $run = ['time' => $start, 'due' => 0, 'checked' => 0, 'changed' => 0, 'unknown' => 0, 'stopped' => ''];
    if (get_transient('agce_reconcile_cooldown')) {
        update_option('agce_reconcile_last', ['stopped' => 'aguardando limite de requisições'] + $run, false);
        return;
    }
    // Mais antigos primeiro: um lote grande de pedidos novos não deixa os outros sem consulta.
    $orders = wc_get_orders(['limit' => 200, 'type' => 'shop_order', 'status' => 'on-hold', 'orderby' => 'date', 'order' => 'ASC',
        'payment_method' => AGCE_PAGBANK_METHODS, 'date_created' => '>' . ($start - 10 * DAY_IN_SECONDS)]);
    $due = array_values(array_filter($orders, static function ($order) use ($start) { return agce_reconcile_due($order, $start); }));
    $run['due'] = count($due);
    $failures = 0;
    foreach ($due as $order) {
        if ($run['checked'] >= AGCE_RECONCILE_CALLS || time() - $start > 60) { $run['stopped'] = 'limite por execução'; break; }
        [$changed, $v] = agce_reconcile_apply($order->get_id());
        if (in_array($v['state'], ['locked', 'skipped'], true)) continue;
        $run['checked']++;
        if ($changed) $run['changed']++;
        if ('unknown' !== $v['state']) { $failures = 0; continue; }
        $run['unknown']++;
        if (429 === $v['http']) {
            set_transient('agce_reconcile_cooldown', 1, 30 * MINUTE_IN_SECONDS);
            $run['stopped'] = 'PagBank limitou as requisições';
            break;
        }
        if (++$failures >= 3) { $run['stopped'] = 'três falhas seguidas'; break; }
    }
    // Renovação de evidência só depois da reconciliação, sem passar do teto por execução.
    if ('' === $run['stopped'] && function_exists('agce_financial_renew')) $run['evidence'] = agce_financial_renew(min(AGCE_RENEW_CALLS, AGCE_RECONCILE_CALLS - $run['checked']), $start);
    $run['seconds'] = time() - $start;
    update_option('agce_reconcile_last', $run, false);
});

add_action('init', static function () {
    if (!function_exists('as_has_scheduled_action') || get_transient('agce_reconcile_checked')) return;
    set_transient('agce_reconcile_checked', 1, HOUR_IN_SECONDS);
    if (!as_has_scheduled_action(AGCE_RECONCILE)) as_schedule_recurring_action(time() + 5 * MINUTE_IN_SECONDS, 10 * MINUTE_IN_SECONDS, AGCE_RECONCILE, [], 'agce', true);
}, 30);

register_deactivation_hook(dirname(__DIR__) . '/archgti-conversion-engine.php', static function () {
    if (function_exists('as_unschedule_all_actions')) as_unschedule_all_actions(AGCE_RECONCILE);
});
