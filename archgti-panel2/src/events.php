<?php
/**
 * Eventos de negócio que viram avisos da equipe. Textos sem nome, e-mail ou dado de pagamento do cliente:
 * o mesmo texto pode aparecer na tela bloqueada do aparelho.
 */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Notifications as N;

add_action('archpanel2_notify', [N::class, 'deliver'], 10, 2);

function ap2_n_order(string $key, int $id, string $category, int $priority, string $title, string $body = ''): void {
    $o = function_exists('wc_get_order') ? wc_get_order($id) : null;
    if (!$o instanceof WC_Order || $o->get_type() !== 'shop_order') return;
    N::emit($key . ':' . $id, ['category' => $category, 'priority' => $priority, 'title' => $title,
        'body' => 'Pedido #' . $o->get_order_number() . ' · ' . html_entity_decode(wp_strip_all_tags(wc_price($o->get_total())), ENT_QUOTES, 'UTF-8') . ($body ? ' · ' . $body : ''), 'link' => 'pedidos/' . $id]);
}

// Pedido novo não é pagamento: o texto só informa que o pedido chegou.
$ap2_new = static function ($id): void {
    $o = wc_get_order($id);
    if ($o instanceof WC_Order && !in_array($o->get_status(), ['checkout-draft', 'auto-draft'], true)) ap2_n_order('pedido-novo', (int) $o->get_id(), 'pedidos', 2, 'Novo pedido recebido');
};
add_action('woocommerce_new_order', $ap2_new, 20);
add_action('woocommerce_order_status_changed', static function ($id, $from, $to) use ($ap2_new): void {
    if ($from === 'checkout-draft') $ap2_new($id);
    if ($to === 'processing') ap2_n_order('pedido-enviar', (int) $id, 'pedidos', 2, 'Pedido aguardando envio');
    if ($to === 'cancelled') ap2_n_order('pedido-cancelado', (int) $id, 'pedidos', 2, 'Pedido cancelado');
    if ($to === 'failed') ap2_n_order('pagamento-falhou', (int) $id, 'pagamentos', 3, 'Pagamento não concluído');
}, 20, 3);

/*
 * PagBank chama payment_complete() com cartão ainda em análise: "confirmado" só depois de consultar a cobrança.
 * Outros meios usam o próprio sinal do WooCommerce. Sem como consultar, o aviso não diz "confirmado".
 */
add_action('woocommerce_payment_complete', static function ($id): void {
    if (function_exists('as_enqueue_async_action')) as_enqueue_async_action('archpanel2_payment_check', [(int) $id, 1], 'archpanel2');
}, 20);
add_action('archpanel2_payment_check', static function ($id, $try = 1): void {
    $o = wc_get_order($id);
    if (!$o instanceof WC_Order) return;
    if (!str_starts_with((string) $o->get_payment_method(), 'rm-pagbank') && !str_contains((string) $o->get_payment_method(), 'pagbank')) {
        ap2_n_order('pagamento-ok', (int) $id, 'pagamentos', 2, 'Pagamento confirmado', 'pronto para separação');
        return;
    }
    $state = function_exists('agce_pagbank_verify') ? agce_pagbank_verify($o)['state'] : 'unknown';
    if ($state === 'paid') ap2_n_order('pagamento-ok', (int) $id, 'pagamentos', 2, 'Pagamento confirmado', 'pronto para separação');
    elseif ($state === 'unpaid' || $state === 'mismatch') ap2_n_order('pagamento-conferir', (int) $id, 'pagamentos', 3, 'Pagamento precisa de conferência');
    elseif ($try < 6) as_schedule_single_action(time() + 900 * $try, 'archpanel2_payment_check', [(int) $id, $try + 1], 'archpanel2');
    else ap2_n_order('pagamento-conferir', (int) $id, 'pagamentos', 3, 'Pagamento sem confirmação', 'confira antes de enviar');
}, 10, 2);

add_action('agme_shipment_delivered', static function ($order): void {
    $id = $order instanceof WC_Order ? $order->get_id() : (is_numeric($order) ? (int) $order : 0);
    if ($id) ap2_n_order('entrega', $id, 'pedidos', 1, 'Entrega atualizada', 'entregue');
}, 20);

$ap2_stock = static function ($product): void {
    if (!$product instanceof WC_Product || !$product->managing_stock()) return;
    $qty = (int) $product->get_stock_quantity();
    if ($qty > 20) return;
    $out = $qty <= 0;
    N::emit('estoque:' . $product->get_id() . ':' . max(0, $qty) . ':' . wp_date('Ymd'), ['category' => 'estoque', 'priority' => $out ? 3 : 2, 'stock' => max(0, $qty),
        'title' => $out ? 'Produto esgotado' : 'Estoque baixo', 'body' => $product->get_name() . ($out ? '' : ' — ' . $qty . ' unidade(s)'), 'link' => 'produtos/' . ($product->get_parent_id() ?: $product->get_id())]);
};
add_action('woocommerce_product_set_stock', $ap2_stock, 20);
add_action('woocommerce_variation_set_stock', $ap2_stock, 20);

add_action('woocommerce_created_customer', static function ($id): void {
    N::emit('cliente:' . (int) $id, ['category' => 'clientes', 'priority' => 1, 'title' => 'Nova conta de cliente', 'link' => 'clientes/' . (int) $id]);
}, 20);

add_action('comment_post', static function ($id, $approved): void {
    $c = get_comment($id);
    if ($c && $approved !== 'spam' && (string) $approved !== '1' && get_post_type($c->comment_post_ID) === 'product')
        N::emit('avaliacao:' . (int) $id, ['category' => 'avaliacoes', 'priority' => 2, 'title' => 'Nova avaliação recebida', 'body' => 'Uma avaliação está aguardando moderação.', 'link' => 'avaliacoes']);
}, 20, 2);

add_action('wp_mail_failed', static function (): void {
    N::emit('email-falhou:' . wp_date('Ymd'), ['category' => 'sistema', 'priority' => 3, 'title' => 'Falha no envio de e-mail', 'body' => 'Ao menos um e-mail da loja não saiu hoje.']);
});
add_action('action_scheduler_failed_execution', static function (): void {
    N::emit('tarefa-falhou:' . wp_date('Ymd'), ['category' => 'sistema', 'priority' => 2, 'title' => 'Tarefa automática falhou', 'body' => 'Confira as tarefas agendadas.']);
});
add_action('set_user_role', static function ($user, $role): void {
    if ($role === 'administrator') N::emit('admin:' . (int) $user . ':' . wp_date('YmdH'), ['category' => 'sistema', 'priority' => 3, 'title' => 'Novo administrador', 'body' => 'Uma conta recebeu acesso de administrador.', 'link' => 'usuarios']);
}, 20, 2);
add_action('activated_plugin', static function ($file): void {
    N::emit('plugin-on:' . md5($file) . ':' . wp_date('YmdH'), ['category' => 'sistema', 'priority' => 2, 'title' => 'Plugin ativado', 'body' => dirname($file)]);
});
add_action('deactivated_plugin', static function ($file): void {
    N::emit('plugin-off:' . md5($file) . ':' . wp_date('YmdH'), ['category' => 'sistema', 'priority' => 2, 'title' => 'Plugin desativado', 'body' => dirname($file)]);
});

// Campanhas: só estados que pedem atenção ou fecham o trabalho. Nome da campanha é interno; nenhum contato ou e-mail entra no texto.
add_action('agme_campaign_status', static function ($id, $status, $name): void {
    $map = ['done' => ['Campanha concluída', 1], 'paused' => ['Campanha pausada', 3], 'cancelled' => ['Campanha cancelada', 2]];
    if (!isset($map[$status])) return;
    N::emit('campanha:' . (int) $id . ':' . $status, ['category' => 'marketing', 'priority' => $map[$status][1], 'title' => $map[$status][0],
        'body' => mb_substr(wp_strip_all_tags((string) $name), 0, 120), 'link' => 'campanhas/' . (int) $id]);
}, 20, 3);
// Reclamação de spam derruba a reputação de envio: avisa sem dizer quem reclamou.
add_action('agme_suppressed_email', static function ($email, $reason): void {
    if ($reason === 'complaint') N::emit('reclamacao:' . wp_date('YmdH'), ['category' => 'marketing', 'priority' => 3, 'title' => 'Reclamação de e-mail recebida', 'body' => 'Um contato marcou uma mensagem como spam e foi retirado dos envios.', 'link' => 'entregas']);
}, 20, 2);

/* Resumo e limpeza diários; o agendamento é garantido quando alguém abre os avisos no painel. */
add_action('archpanel2_daily', static function (): void {
    N::purge();
    \ArchGTi\Panel2\Registry::load();
    if (!function_exists('ap2_sa_data')) return;
    foreach (['diario' => 'ontem', 'semanal' => '7d'] as $frequency => $period) {
        if ($frequency === 'semanal' && wp_date('N') !== '1') continue;
        $d = ap2_sa_data(['periodo' => $period, 'comparar' => 'nao']);
        N::emit('resumo:' . $frequency . ':' . wp_date('Ymd'), ['category' => 'resumo', 'priority' => 1, 'summary' => $frequency,
            'title' => $frequency === 'diario' ? 'Resumo de ontem' : 'Resumo da semana',
            'body' => count($d['rows']) . ' pedido(s) · ' . html_entity_decode(wp_strip_all_tags(wc_price(array_sum(array_map('ap2_sa_net', $d['rows'])))), ENT_QUOTES, 'UTF-8') . ' em vendas líquidas', 'link' => 'analises']);
    }
});
