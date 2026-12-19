<?php
/** Dados do dashboard pessoal (blueprint p.4). Só leitura; reusa ap2_sa_* e não recalcula nada próprio. */
defined('ABSPATH') || exit;
if (!function_exists('WC') || !function_exists('ap2_sa_data')) return;

function ap2_dash_delta(float $now, ?float $before): string {
    if ($before === null || $before <= 0) return '';
    $d = ($now - $before) / $before * 100;
    return ($d >= 0 ? '+' : '−') . ap2_sa_num(abs($d), 1) . '%';
}

function ap2_dash_blocks(array $p): array {
    $period = in_array($p['periodo'] ?? '', ['hoje', '7d', '30d'], true) ? $p['periodo'] : 'hoje';
    $blocks = [];
    if (current_user_can('view_woocommerce_reports')) {
        $d = ap2_sa_data(['periodo' => $period]);
        $net = static fn(array $rows) => array_sum(array_map('ap2_sa_net', $rows));
        $now = $net($d['rows']); $before = $net($d['prev']);
        $n = count($d['rows']); $m = count($d['prev']);
        $ticket = $n ? $now / $n : 0.0; $old = $m ? $before / $m : 0.0;
        $blocks[] = ['id' => 'kpis', 'type' => 'stats', 'note' => 'Pedidos pagos e em andamento, descontados os reembolsos. É volume de vendas, não prova de recebimento.', 'items' => [
            ['label' => 'Vendas líquidas', 'value' => ap2_money($now), 'delta' => ap2_dash_delta($now, $before), 'to' => 'analises?periodo=' . $period],
            ['label' => 'Pedidos', 'value' => (string) $n, 'delta' => ap2_dash_delta($n, $m), 'to' => 'analises?periodo=' . $period],
            ['label' => 'Ticket médio', 'value' => ap2_money($ticket), 'delta' => ap2_dash_delta($ticket, $old), 'to' => 'analises?periodo=' . $period],
        ]];
        // O gráfico nunca mostra um ponto só: "hoje" é desenhado dentro dos últimos 7 dias.
        $span = $period === '30d' ? '30d' : '7d';
        $g = ap2_sa_data(['periodo' => $span, 'comparar' => 'nao']);
        [$series] = ap2_sa_series($g['rows'], $g['from'], $g['to']);
        $blocks[] = ['id' => 'grafico', 'type' => 'chart', 'kind' => 'line', 'money' => true, 'title' => 'Desempenho de vendas', 'note' => $span === '30d' ? 'Últimos 30 dias' : 'Últimos 7 dias',
            'points' => array_map(static fn($k, $v) => ['label' => (string) $k, 'value' => round($v['revenue'], 2)], array_keys($series), $series)];
    }
    $alerts = [];
    if (current_user_can('edit_shop_orders')) {
        $ship = (int) wc_orders_count('processing');
        $hold = (int) wc_orders_count('on-hold') + (int) wc_orders_count('pending');
        $alerts[] = ['key' => 'enviar', 'icon' => 'truck', 'text' => 'Pedidos a enviar', 'value' => $ship, 'to' => 'pedidos?status=processing'];
        $alerts[] = ['key' => 'pagamento', 'icon' => 'cart', 'text' => 'Aguardando pagamento', 'value' => $hold, 'to' => 'pedidos?status=on-hold'];
    }
    if (current_user_can('edit_products')) {
        $out = wc_get_products(['limit' => 1, 'paginate' => true, 'stock_status' => 'outofstock', 'status' => 'publish'])->total;
        $alerts[] = ['key' => 'esgotados', 'icon' => 'box', 'text' => 'Produtos esgotados', 'value' => (int) $out, 'to' => 'produtos?stock=outofstock'];
        $drafts = wc_get_products(['limit' => 1, 'paginate' => true, 'status' => ['draft', 'pending']])->total;
        $alerts[] = ['key' => 'rascunhos', 'icon' => 'page', 'text' => 'Aguardando publicação', 'value' => (int) $drafts, 'to' => 'produtos?status=draft'];
    }
    if (current_user_can('moderate_comments')) {
        $pending = (int) get_comments(['type' => 'review', 'status' => 'hold', 'count' => true]);
        $alerts[] = ['key' => 'avaliacoes', 'icon' => 'star', 'text' => 'Avaliações pendentes', 'value' => $pending, 'to' => \ArchGTi\Panel2\Registry::get('avaliacoes') ? 'avaliacoes' : ''];
    }
    if ($alerts) $blocks[] = ['id' => 'atencao', 'type' => 'alerts', 'title' => 'Central de atenção', 'items' => $alerts];
    if (current_user_can('edit_shop_orders')) {
        $recent = wc_get_orders(['type' => 'shop_order', 'limit' => 5, 'orderby' => 'date', 'order' => 'DESC']);
        $blocks[] = ['id' => 'pedidos', 'type' => 'table', 'title' => 'Pedidos recentes', 'columns' => ['Pedido', 'Cliente', 'Total', 'Situação'], 'empty' => 'Nenhum pedido ainda.',
            'rows' => array_map(static function (WC_Order $o) {
                $r = ap2_order_row($o);
                return ['cells' => [(string) $r['number'], (string) $r['customer'], ap2_money($o->get_total()), wc_get_order_status_name($o->get_status())], 'to' => 'pedidos/' . $o->get_id()];
            }, $recent)];
    }
    return $blocks;
}

archpanel2_view(['id' => 'painel', 'label' => 'Dados do painel', 'module' => 'Início', 'icon' => 'home', 'order' => 2, 'nav' => false, 'cap' => 'archpanel_access', 'blocks' => 'ap2_dash_blocks']);
