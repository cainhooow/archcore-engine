<?php
/**
 * Painel de vendas: período, origem, produtos, clientes, pagamento e entrega, horários.
 * Lê pedidos pelo CRUD do WooCommerce (CPT e HPOS) e agrega aqui; não grava nada.
 * Pedido "válido" = Processando, Em espera ou Concluído. É volume de vendas, não prova de recebimento.
 */
defined('ABSPATH') || exit;
if (!function_exists('WC')) return;

const AP2_SA_MAX_ORDERS = 20000;

function ap2_sa_filters(): array {
    return [
        ['key' => 'periodo', 'label' => 'Período', 'type' => 'select', 'default' => '30d', 'options' => archpanel2_options(['hoje' => 'Hoje', 'ontem' => 'Ontem', '7d' => 'Últimos 7 dias', '30d' => 'Últimos 30 dias', '90d' => 'Últimos 90 dias', 'mes' => 'Este mês', 'mes-passado' => 'Mês passado', 'ano' => 'Este ano', 'ano-passado' => 'Ano passado', 'custom' => 'Escolher datas'])],
        ['key' => 'de', 'label' => 'De', 'type' => 'date', 'showIf' => ['periodo' => 'custom']],
        ['key' => 'ate', 'label' => 'Até', 'type' => 'date', 'showIf' => ['periodo' => 'custom']],
        ['key' => 'base', 'label' => 'Pedidos considerados', 'type' => 'select', 'default' => 'validos', 'options' => archpanel2_options(['validos' => 'Pagos e em andamento (Processando, Em espera, Concluído)', 'concluidos' => 'Só concluídos', 'todos' => 'Todos, inclusive cancelados e falhos'])],
        ['key' => 'comparar', 'label' => 'Comparar com', 'type' => 'select', 'default' => 'anterior', 'options' => archpanel2_options(['anterior' => 'Período anterior', 'nao' => 'Não comparar'])],
    ];
}

/** [início, fim, rótulo] em timestamps do fuso da loja. */
function ap2_sa_range(array $p): array {
    $tz = wp_timezone();
    $today = new DateTimeImmutable('today', $tz);
    $end = $today->setTime(23, 59, 59);
    switch ($p['periodo'] ?? '30d') {
        case 'hoje': $from = $today; break;
        case 'ontem': $from = $today->modify('-1 day'); $end = $from->setTime(23, 59, 59); break;
        case '7d': $from = $today->modify('-6 days'); break;
        case '90d': $from = $today->modify('-89 days'); break;
        case 'mes': $from = $today->modify('first day of this month'); break;
        case 'mes-passado': $from = $today->modify('first day of last month'); $end = $today->modify('last day of last month')->setTime(23, 59, 59); break;
        case 'ano': $from = $today->setDate((int) $today->format('Y'), 1, 1); break;
        case 'ano-passado': $from = $today->setDate((int) $today->format('Y') - 1, 1, 1); $end = $today->setDate((int) $today->format('Y') - 1, 12, 31)->setTime(23, 59, 59); break;
        case 'custom':
            $a = DateTimeImmutable::createFromFormat('Y-m-d', (string) ($p['de'] ?? ''), $tz);
            $b = DateTimeImmutable::createFromFormat('Y-m-d', (string) ($p['ate'] ?? ''), $tz);
            $from = $a ? $a->setTime(0, 0) : $today->modify('-29 days');
            $end = $b ? $b->setTime(23, 59, 59) : $end;
            if ($end < $from) [$from, $end] = [$end->setTime(0, 0), $from->setTime(23, 59, 59)];
            break;
        default: $from = $today->modify('-29 days');
    }
    $from = $from->setTime(0, 0);
    return [$from->getTimestamp(), $end->getTimestamp(), wp_date('d/m/Y', $from->getTimestamp()) . ' a ' . wp_date('d/m/Y', $end->getTimestamp())];
}

/** Canal de origem a partir da atribuição nativa do WooCommerce (_wc_order_attribution_*). */
function ap2_sa_origin(WC_Order $o): array {
    $type = (string) $o->get_meta('_wc_order_attribution_source_type');
    $src = trim((string) $o->get_meta('_wc_order_attribution_utm_source'));
    $medium = trim((string) $o->get_meta('_wc_order_attribution_utm_medium'));
    $campaign = trim((string) $o->get_meta('_wc_order_attribution_utm_campaign'));
    $device = (string) $o->get_meta('_wc_order_attribution_device_type');
    $s = mb_strtolower($src);
    $m = mb_strtolower($medium);
    if ($o->get_created_via() === 'admin' || $type === 'admin') $channel = 'Pedido manual (feito no painel)';
    elseif ($type === '' && $src === '') $channel = 'Não identificada';
    elseif (in_array($m, ['cpc', 'ppc', 'paid', 'paidsocial', 'display', 'cpm'], true)) $channel = 'Anúncios pagos';
    elseif ($m === 'email' || in_array($s, ['email', 'newsletter', 'mailmint'], true)) $channel = 'E-mail marketing';
    elseif (preg_match('/instagram|facebook|^ig$|^fb$|tiktok|whatsapp|youtube|pinterest|twitter|^x$|linkedin|kwai/', $s)) $channel = 'Redes sociais';
    elseif ($type === 'organic') $channel = 'Busca orgânica (Google e similares)';
    elseif ($type === 'referral') $channel = 'Indicação de outros sites';
    elseif ($type === 'typein') $channel = 'Direto (digitou o endereço)';
    else $channel = 'Campanhas com link rastreado';
    return ['channel' => $channel, 'source' => $src !== '' ? $src : ($type === 'typein' ? '(direto)' : '(sem origem)'), 'medium' => $medium !== '' ? $medium : '—', 'campaign' => $campaign, 'device' => $device];
}

function ap2_sa_row(WC_Order $o): array {
    $created = $o->get_date_created();
    $lines = [];
    $qty = 0;
    foreach ($o->get_items() as $item) {
        if (!$item instanceof WC_Order_Item_Product) continue;
        $q = (int) $item->get_quantity();
        $qty += $q;
        $lines[] = [(int) $item->get_product_id(), (int) $item->get_variation_id(), $item->get_name(), $q, (float) $item->get_total()];
    }
    $first = trim($o->get_billing_first_name() . ' ' . $o->get_billing_last_name());
    return [
        'ts' => $created ? $created->getTimestamp() : 0, 'status' => $o->get_status(), 'total' => (float) $o->get_total(), 'refunded' => (float) $o->get_total_refunded(),
        'shipping' => (float) $o->get_shipping_total(), 'discount' => (float) $o->get_discount_total(), 'tax' => (float) $o->get_total_tax(), 'qty' => $qty,
        'pay' => $o->get_payment_method_title() ?: 'Não informado', 'ship' => implode(', ', array_map(static fn($s) => $s->get_method_title(), $o->get_shipping_methods())) ?: 'Sem entrega',
        'coupons' => array_map('strtoupper', $o->get_coupon_codes()), 'state' => strtoupper((string) $o->get_billing_state()), 'city' => (string) $o->get_billing_city(),
        'email' => mb_strtolower((string) $o->get_billing_email()), 'name' => $first, 'guest' => !$o->get_customer_id(), 'lines' => $lines,
    ] + ap2_sa_origin($o);
}

/** Todos os pedidos do intervalo, em lotes; avisa quando o teto é atingido. */
function ap2_sa_orders(int $from, int $to): array {
    static $cache = [];
    $key = $from . '-' . $to;
    if (isset($cache[$key])) return $cache[$key];
    $statuses = array_values(array_diff(array_keys(wc_get_order_statuses()), ['wc-checkout-draft']));
    $rows = [];
    $page = 1;
    do {
        $batch = wc_get_orders(['type' => 'shop_order', 'limit' => 500, 'paged' => $page, 'status' => $statuses, 'date_created' => $from . '...' . $to, 'orderby' => 'date', 'order' => 'ASC']);
        foreach ($batch as $o) $rows[] = ap2_sa_row($o);
        $page++;
    } while (count($batch) === 500 && count($rows) < AP2_SA_MAX_ORDERS);
    return $cache[$key] = ['rows' => $rows, 'truncated' => count($rows) >= AP2_SA_MAX_ORDERS];
}

function ap2_sa_valid(array $rows, string $base): array {
    $allowed = match ($base) { 'concluidos' => ['completed'], 'todos' => null, default => ['processing', 'completed', 'on-hold'] };
    return $allowed === null ? $rows : array_values(array_filter($rows, static fn($r) => in_array($r['status'], $allowed, true)));
}

/** Dados prontos para as telas. */
function ap2_sa_data(array $p): array {
    [$from, $to, $label] = ap2_sa_range($p);
    $base = $p['base'] ?? 'validos';
    $all = ap2_sa_orders($from, $to);
    $data = ['from' => $from, 'to' => $to, 'label' => $label, 'base' => $base, 'all' => $all['rows'], 'rows' => ap2_sa_valid($all['rows'], $base), 'truncated' => $all['truncated'], 'prev' => null];
    if (($p['comparar'] ?? 'anterior') !== 'nao') {
        $span = $to - $from + 1;
        $prev = ap2_sa_orders($from - $span, $from - 1);
        $data['prev'] = ap2_sa_valid($prev['rows'], $base);
    }
    return $data;
}

function ap2_sa_sum(array $rows, string $key): float { return array_sum(array_column($rows, $key)); }
function ap2_sa_num(float $v, int $d = 0): string { return number_format($v, $d, ',', '.'); }
function ap2_sa_pct(float $part, float $whole): string { return $whole > 0 ? ap2_sa_num($part / $whole * 100, 1) . '%' : '—'; }
function ap2_sa_delta(float $now, ?float $before): string {
    if ($before === null) return '';
    if ($before <= 0) return $now > 0 ? 'Sem vendas no período anterior' : '';
    $d = ($now - $before) / $before * 100;
    return ($d >= 0 ? '▲ ' : '▼ ') . ap2_sa_num(abs($d), 1) . '% vs período anterior';
}
function ap2_sa_net(array $r): float { return $r['total'] - $r['refunded']; }
function ap2_sa_stat(string $label, string $value, string $note = ''): array { return ['label' => $label, 'value' => $value] + ($note !== '' ? ['note' => $note] : []); }

/** Agrupa linhas por chave e soma pedidos/faturamento. */
function ap2_sa_group(array $rows, callable $key): array {
    $out = [];
    foreach ($rows as $r) {
        foreach ((array) $key($r) as $k) {
            $g = &$out[$k];
            $g = $g ?? ['orders' => 0, 'revenue' => 0.0, 'qty' => 0];
            $g['orders']++;
            $g['revenue'] += ap2_sa_net($r);
            $g['qty'] += $r['qty'];
            unset($g);
        }
    }
    uasort($out, static fn($a, $b) => $b['revenue'] <=> $a['revenue']);
    return $out;
}
function ap2_sa_table(string $title, array $columns, array $rows, string $empty = 'Sem dados no período.'): array {
    return ['type' => 'table', 'title' => $title, 'columns' => $columns, 'rows' => array_values(array_map(static fn($c) => ['cells' => array_map('strval', $c)], $rows)), 'empty' => $empty, 'export' => true];
}
function ap2_sa_notes(array $d): array {
    $out = [];
    if ($d['truncated']) $out[] = ['type' => 'alerts', 'title' => 'Atenção', 'items' => [['text' => 'Período com mais de ' . ap2_sa_num(AP2_SA_MAX_ORDERS) . ' pedidos: mostrando os mais antigos. Escolha um período menor.']]];
    return $out;
}
function ap2_sa_head(array $d): array {
    return ['type' => 'text', 'text' => 'Período: ' . $d['label'] . '. ' . ($d['base'] === 'todos' ? 'Todos os pedidos.' : ($d['base'] === 'concluidos' ? 'Somente pedidos concluídos.' : 'Pedidos pagos e em andamento.')) . ' Valores já descontam reembolsos. Não substitui a conciliação financeira.'];
}

/** Série por dia (até 92 dias) ou por mês. */
function ap2_sa_series(array $rows, int $from, int $to): array {
    $tz = wp_timezone();
    $byMonth = ($to - $from) > 92 * DAY_IN_SECONDS;
    $format = $byMonth ? 'm/Y' : 'd/m';
    $buckets = [];
    for ($t = (new DateTimeImmutable('@' . $from))->setTimezone($tz); $t->getTimestamp() <= $to; $t = $byMonth ? $t->modify('first day of next month')->setTime(0, 0) : $t->modify('+1 day')) $buckets[$t->format($format)] = ['orders' => 0, 'revenue' => 0.0, 'qty' => 0];
    foreach ($rows as $r) {
        $k = wp_date($format, $r['ts']);
        if (!isset($buckets[$k])) continue;
        $buckets[$k]['orders']++;
        $buckets[$k]['revenue'] += ap2_sa_net($r);
        $buckets[$k]['qty'] += $r['qty'];
    }
    return [$buckets, $byMonth];
}

function ap2_sa_view(string $id, string $label, int $order, string $icon, string $help, callable $blocks): void {
    archpanel2_view(['id' => $id, 'label' => $label, 'module' => 'Vendas', 'icon' => $icon, 'order' => $order, 'cap' => 'view_woocommerce_reports', 'help' => $help, 'filters' => 'ap2_sa_filters',
        'blocks' => static function (array $p) use ($blocks): array { $d = ap2_sa_data($p); return array_merge([ap2_sa_head($d)], ap2_sa_notes($d), $blocks($d, $p)); }]);
}

/* ---------- Resumo ---------- */
ap2_sa_view('vendas-resumo', 'Resumo de vendas', 100, 'chart', 'Quanto você vendeu, em quantos pedidos e como isso se compara ao período anterior.', static function (array $d): array {
    $rows = $d['rows'];
    $prev = $d['prev'];
    $gross = ap2_sa_sum($rows, 'total');
    $net = $gross - ap2_sa_sum($rows, 'refunded');
    $orders = count($rows);
    $pnet = $prev === null ? null : ap2_sa_sum($prev, 'total') - ap2_sa_sum($prev, 'refunded');
    $porders = $prev === null ? null : (float) count($prev);
    $ticket = $orders ? $net / $orders : 0.0;
    $pticket = $prev === null ? null : (count($prev) ? $pnet / count($prev) : 0.0);
    $items = (int) ap2_sa_sum($rows, 'qty');
    [$series, $monthly] = ap2_sa_series($rows, $d['from'], $d['to']);
    $unit = $monthly ? 'mês' : 'dia';
    $status = [];
    foreach ($d['all'] as $r) { $s = &$status[$r['status']]; $s = $s ?? ['n' => 0, 'v' => 0.0]; $s['n']++; $s['v'] += $r['total']; unset($s); }
    $pending = $status['pending'] ?? ['n' => 0, 'v' => 0.0];
    $lost = ['cancelled', 'failed', 'refunded'];
    $lostN = array_sum(array_map(static fn($k) => $status[$k]['n'] ?? 0, $lost));
    $alerts = [];
    if ($pending['n']) $alerts[] = ['text' => $pending['n'] . ' pedido(s) aguardando pagamento, somando ' . ap2_money($pending['v']) . '. Vale entrar em contato para recuperar.', 'to' => 'pedidos'];
    if ($lostN) $alerts[] = ['text' => $lostN . ' pedido(s) cancelado(s), falho(s) ou reembolsado(s) no período.', 'to' => 'pedidos'];
    return array_merge([
        ['type' => 'stats', 'title' => 'Resultado', 'items' => [
            ap2_sa_stat('Receita líquida', ap2_money($net), ap2_sa_delta($net, $pnet)),
            ap2_sa_stat('Pedidos', ap2_sa_num($orders), ap2_sa_delta($orders, $porders)),
            ap2_sa_stat('Ticket médio', ap2_money($ticket), ap2_sa_delta($ticket, $pticket)),
            ap2_sa_stat('Itens vendidos', ap2_sa_num($items)),
            ap2_sa_stat('Faturamento bruto', ap2_money($gross)),
            ap2_sa_stat('Reembolsos', ap2_money(ap2_sa_sum($rows, 'refunded'))),
            ap2_sa_stat('Frete cobrado', ap2_money(ap2_sa_sum($rows, 'shipping'))),
            ap2_sa_stat('Descontos dados', ap2_money(ap2_sa_sum($rows, 'discount'))),
            ap2_sa_stat('Impostos', ap2_money(ap2_sa_sum($rows, 'tax'))),
        ]],
        ['type' => 'chart', 'kind' => 'line', 'money' => true, 'title' => 'Receita por ' . $unit, 'points' => array_map(static fn($k, $v) => ['label' => (string) $k, 'value' => round($v['revenue'], 2)], array_keys($series), $series)],
        ['type' => 'chart', 'kind' => 'line', 'title' => 'Pedidos por ' . $unit, 'points' => array_map(static fn($k, $v) => ['label' => (string) $k, 'value' => $v['orders']], array_keys($series), $series)],
    ], $alerts ? [['type' => 'alerts', 'title' => 'Para agir', 'items' => $alerts]] : [], [
        ap2_sa_table('Por ' . $unit, [ucfirst($unit), 'Pedidos', 'Receita líquida', 'Ticket médio', 'Itens'], array_map(static fn($k, $v) => [$k, $v['orders'], ap2_money($v['revenue']), $v['orders'] ? ap2_money($v['revenue'] / $v['orders']) : '—', $v['qty']], array_keys($series), $series)),
        ap2_sa_table('Pedidos por situação (todos os pedidos do período)', ['Situação', 'Pedidos', 'Valor', '% dos pedidos'], array_map(static fn($k, $v) => [wc_get_order_status_name($k), $v['n'], ap2_money($v['v']), ap2_sa_pct($v['n'], count($d['all']))], array_keys($status), $status)),
    ]);
});

/* ---------- Origem ---------- */
ap2_sa_view('vendas-origem', 'Origem das vendas', 101, 'chart', 'De onde vêm os pedidos: busca, redes sociais, anúncios, e-mail, indicação ou acesso direto.', static function (array $d): array {
    $rows = $d['rows'];
    $total = ap2_sa_sum(array_map(static fn($r) => ['v' => ap2_sa_net($r)], $rows), 'v');
    $channels = ap2_sa_group($rows, static fn($r) => $r['channel']);
    $known = count(array_filter($rows, static fn($r) => $r['channel'] !== 'Não identificada'));
    $top = $channels ? array_key_first(array_diff_key($channels, ['Não identificada' => 1]) ?: $channels) : '—';
    $blocks = [['type' => 'stats', 'title' => 'Resumo', 'items' => [
        ap2_sa_stat('Pedidos com origem conhecida', ap2_sa_pct($known, count($rows))),
        ap2_sa_stat('Canal que mais vende', (string) $top),
        ap2_sa_stat('Canais ativos', (string) count(array_diff_key($channels, ['Não identificada' => 1]))),
    ]]];
    if (count($rows) && $known / count($rows) < 0.5) $blocks[] = ['type' => 'alerts', 'title' => 'Para ter a origem de todas as vendas', 'items' => [['text' => 'Mais da metade dos pedidos não registrou a origem. Ative o rastreamento de origem do WooCommerce (Avançado > Recursos > Atribuição de pedidos) e use links com UTM nas campanhas. Pedidos antigos não são alterados.']]];
    $blocks[] = ['type' => 'chart', 'title' => 'Receita por canal', 'points' => array_map(static fn($k, $v) => ['label' => (string) $k, 'value' => round($v['revenue'], 2)], array_keys($channels), $channels)];
    $blocks[] = ap2_sa_table('Por canal', ['Canal', 'Pedidos', 'Receita líquida', '% da receita', 'Ticket médio'], array_map(static fn($k, $v) => [$k, $v['orders'], ap2_money($v['revenue']), ap2_sa_pct($v['revenue'], $total), ap2_money($v['revenue'] / max(1, $v['orders']))], array_keys($channels), $channels));
    $sources = ap2_sa_group($rows, static fn($r) => $r['source'] . '|' . $r['medium']);
    $blocks[] = ap2_sa_table('Por origem e meio (utm_source / utm_medium)', ['Origem', 'Meio', 'Pedidos', 'Receita líquida', 'Ticket médio'], array_map(static function ($k, $v) { [$s, $m] = explode('|', $k); return [$s, $m, $v['orders'], ap2_money($v['revenue']), ap2_money($v['revenue'] / max(1, $v['orders']))]; }, array_keys($sources), $sources));
    $campaigns = ap2_sa_group(array_filter($rows, static fn($r) => $r['campaign'] !== ''), static fn($r) => $r['campaign']);
    $blocks[] = ap2_sa_table('Por campanha (utm_campaign)', ['Campanha', 'Pedidos', 'Receita líquida', 'Ticket médio'], array_map(static fn($k, $v) => [$k, $v['orders'], ap2_money($v['revenue']), ap2_money($v['revenue'] / max(1, $v['orders']))], array_keys($campaigns), $campaigns), 'Nenhuma venda com campanha (utm_campaign) no período.');
    $devices = ap2_sa_group($rows, static fn($r) => $r['device'] !== '' ? ucfirst($r['device']) : 'Não identificado');
    $blocks[] = ap2_sa_table('Por aparelho', ['Aparelho', 'Pedidos', 'Receita líquida', '% da receita'], array_map(static fn($k, $v) => [$k, $v['orders'], ap2_money($v['revenue']), ap2_sa_pct($v['revenue'], $total)], array_keys($devices), $devices));
    $blocks[] = ['type' => 'text', 'title' => 'Google Analytics e Merchant Center', 'text' => 'Indisponível no painel: não há acesso autorizado aos dados dessas contas. Os números acima vêm dos pedidos da loja.'];
    return $blocks;
});

/* ---------- Produtos ---------- */
ap2_sa_view('vendas-produtos', 'Produtos e categorias', 102, 'box', 'O que mais vende, em quais variações e categorias, e o que não vendeu nada.', static function (array $d): array {
    $products = [];
    $variations = [];
    $categories = [];
    $brands = [];
    $brandCache = [];
    $sold = [];
    $termCache = [];
    foreach ($d['rows'] as $r) {
        foreach ($r['lines'] as [$pid, $vid, $name, $qty, $value]) {
            $sold[$pid] = true;
            $p = &$products[$pid];
            $p = $p ?? ['name' => $name, 'qty' => 0, 'revenue' => 0.0, 'orders' => 0];
            $p['qty'] += $qty; $p['revenue'] += $value; $p['orders']++;
            unset($p);
            if ($vid) { $v = &$variations[$vid]; $v = $v ?? ['name' => $name, 'qty' => 0, 'revenue' => 0.0, 'orders' => 0]; $v['qty'] += $qty; $v['revenue'] += $value; $v['orders']++; unset($v); }
            if (taxonomy_exists('product_brand')) {
                $brandCache[$pid] ??= array_map(static fn($t) => html_entity_decode($t->name, ENT_QUOTES, 'UTF-8'), array_filter((array) get_the_terms($pid, 'product_brand')));
                foreach ($brandCache[$pid] ?: ['Sem marca'] as $term) { $b = &$brands[$term]; $b = $b ?? ['qty' => 0, 'revenue' => 0.0]; $b['qty'] += $qty; $b['revenue'] += $value; unset($b); }
            }
            $termCache[$pid] ??= array_map(static fn($t) => html_entity_decode($t->name, ENT_QUOTES, 'UTF-8'), array_filter((array) get_the_terms($pid, 'product_cat')));
            foreach ($termCache[$pid] ?: ['Sem categoria'] as $term) { $c = &$categories[$term]; $c = $c ?? ['qty' => 0, 'revenue' => 0.0]; $c['qty'] += $qty; $c['revenue'] += $value; unset($c); }
        }
    }
    uasort($products, static fn($a, $b) => $b['revenue'] <=> $a['revenue']);
    uasort($variations, static fn($a, $b) => $b['revenue'] <=> $a['revenue']);
    uasort($categories, static fn($a, $b) => $b['revenue'] <=> $a['revenue']);
    uasort($brands, static fn($a, $b) => $b['revenue'] <=> $a['revenue']);
    $total = array_sum(array_column($products, 'revenue'));
    $none = array_filter(wc_get_products(['limit' => 300, 'status' => 'publish', 'orderby' => 'date', 'order' => 'ASC', 'return' => 'objects']), static fn($p) => !isset($sold[$p->get_id()]));
    return [
        ['type' => 'stats', 'items' => [ap2_sa_stat('Produtos vendidos', (string) count($products)), ap2_sa_stat('Unidades', ap2_sa_num(array_sum(array_column($products, 'qty')))), ap2_sa_stat('Publicados sem venda no período', (string) count($none))]],
        ['type' => 'chart', 'title' => 'Receita dos 10 produtos que mais vendem', 'points' => array_values(array_map(static fn($p) => ['label' => mb_strimwidth($p['name'], 0, 14, '…'), 'value' => round($p['revenue'], 2)], array_slice($products, 0, 10)))],
        ap2_sa_table('Produtos mais vendidos', ['Produto', 'Unidades', 'Receita', '% da receita', 'Pedidos'], array_map(static fn($p) => [$p['name'], $p['qty'], ap2_money($p['revenue']), ap2_sa_pct($p['revenue'], $total), $p['orders']], array_slice($products, 0, 50))),
        ap2_sa_table('Variações mais vendidas', ['Variação', 'Unidades', 'Receita'], array_map(static fn($p) => [$p['name'], $p['qty'], ap2_money($p['revenue'])], array_slice($variations, 0, 50)), 'Nenhuma variação vendida no período.'),
        ap2_sa_table('Categorias', ['Categoria', 'Unidades', 'Receita'], array_map(static fn($k, $c) => [$k, $c['qty'], ap2_money($c['revenue'])], array_keys($categories), $categories)),
        ap2_sa_table('Marcas', ['Marca', 'Unidades', 'Receita'], array_map(static fn($k, $c) => [$k, $c['qty'], ap2_money($c['revenue'])], array_keys($brands), $brands), taxonomy_exists('product_brand') ? 'Sem vendas no período.' : 'Indisponível: a loja não tem marcas cadastradas.'),
        ap2_sa_table('Publicados sem nenhuma venda no período (mais antigos primeiro)', ['Produto', 'Preço', 'Estoque'], array_map(static fn($p) => [$p->get_name(), ap2_money($p->get_price()), $p->get_manage_stock() ? (string) $p->get_stock_quantity() : ($p->is_in_stock() ? 'Disponível' : 'Esgotado')], array_slice(array_values($none), 0, 30)), 'Todos os produtos publicados venderam.'),
    ];
});

/* ---------- Clientes ---------- */
ap2_sa_view('vendas-clientes', 'Clientes e recompra', 103, 'users', 'Quem compra, quem volta a comprar e de onde vêm.', static function (array $d): array {
    $rows = $d['rows'];
    $customers = [];
    foreach ($rows as $r) {
        $key = $r['email'] ?: 'sem-email-' . $r['ts'];
        $c = &$customers[$key];
        $c = $c ?? ['name' => $r['name'] ?: $r['email'], 'email' => $r['email'], 'orders' => 0, 'spent' => 0.0, 'guest' => $r['guest']];
        $c['orders']++; $c['spent'] += ap2_sa_net($r);
        unset($c);
    }
    // Novo = sem pedido válido antes do período. Confere até 400 clientes; o resto entra como estimativa.
    $new = 0; $checked = 0;
    foreach (array_keys($customers) as $email) {
        if ($checked >= 400 || !str_contains($email, '@')) continue;
        $checked++;
        $before = wc_get_orders(['type' => 'shop_order', 'limit' => 1, 'return' => 'ids', 'billing_email' => $email, 'status' => ['wc-processing', 'wc-completed', 'wc-on-hold'], 'date_created' => '<' . $d['from']]);
        if (!$before) $new++;
    }
    $returning = $checked - $new;
    uasort($customers, static fn($a, $b) => $b['spent'] <=> $a['spent']);
    $states = ap2_sa_group($rows, static fn($r) => $r['state'] ?: 'Não informado');
    $cities = ap2_sa_group($rows, static fn($r) => ($r['city'] ?: 'Não informada') . ($r['state'] ? ' - ' . $r['state'] : ''));
    $guests = count(array_filter($customers, static fn($c) => $c['guest']));
    $repeatInside = count(array_filter($customers, static fn($c) => $c['orders'] > 1));
    return [
        ['type' => 'stats', 'items' => [
            ap2_sa_stat('Clientes que compraram', (string) count($customers)),
            ap2_sa_stat('Novos', (string) $new, $checked < count($customers) ? 'Estimado com ' . $checked . ' clientes' : ''),
            ap2_sa_stat('Já eram clientes', (string) $returning),
            ap2_sa_stat('Taxa de recompra', ap2_sa_pct($returning, $checked)),
            ap2_sa_stat('Compraram mais de uma vez no período', (string) $repeatInside),
            ap2_sa_stat('Compras sem conta', (string) $guests),
            ap2_sa_stat('Gasto médio por cliente', ap2_money(count($customers) ? array_sum(array_column($customers, 'spent')) / count($customers) : 0)),
        ]],
        ap2_sa_table('Melhores clientes do período', ['Cliente', 'E-mail', 'Pedidos', 'Gasto'], array_map(static fn($c) => [$c['name'], $c['email'], $c['orders'], ap2_money($c['spent'])], array_slice($customers, 0, 30))),
        ap2_sa_table('Vendas por estado', ['Estado', 'Pedidos', 'Receita líquida'], array_map(static fn($k, $v) => [$k, $v['orders'], ap2_money($v['revenue'])], array_keys($states), $states)),
        ap2_sa_table('Vendas por cidade (30 maiores)', ['Cidade', 'Pedidos', 'Receita líquida'], array_slice(array_map(static fn($k, $v) => [$k, $v['orders'], ap2_money($v['revenue'])], array_keys($cities), $cities), 0, 30)),
    ];
});

/* ---------- Pagamento, entrega e cupons ---------- */
ap2_sa_view('vendas-pagamento', 'Pagamento, entrega e cupons', 104, 'tag', 'Como os clientes pagam, como recebem e quais cupons funcionam.', static function (array $d): array {
    $rows = $d['rows'];
    $pay = ap2_sa_group($rows, static fn($r) => $r['pay']);
    $ship = ap2_sa_group($rows, static fn($r) => $r['ship']);
    $shipAvg = [];
    foreach ($rows as $r) { $a = &$shipAvg[$r['ship']]; $a = $a ?? [0.0, 0]; $a[0] += $r['shipping']; $a[1]++; unset($a); }
    $coupons = [];
    foreach ($rows as $r) foreach ($r['coupons'] as $code) { $c = &$coupons[$code]; $c = $c ?? ['uses' => 0, 'discount' => 0.0, 'revenue' => 0.0]; $c['uses']++; $c['discount'] += $r['discount']; $c['revenue'] += ap2_sa_net($r); unset($c); }
    uasort($coupons, static fn($a, $b) => $b['uses'] <=> $a['uses']);
    $withCoupon = count(array_filter($rows, static fn($r) => $r['coupons']));
    $bands = ['Até R$ 100' => 0, 'R$ 100 a 200' => 0, 'R$ 200 a 300' => 0, 'R$ 300 a 500' => 0, 'Acima de R$ 500' => 0];
    foreach ($rows as $r) { $t = ap2_sa_net($r); $bands[$t < 100 ? 'Até R$ 100' : ($t < 200 ? 'R$ 100 a 200' : ($t < 300 ? 'R$ 200 a 300' : ($t < 500 ? 'R$ 300 a 500' : 'Acima de R$ 500')))]++; }
    $total = ap2_sa_sum(array_map(static fn($r) => ['v' => ap2_sa_net($r)], $rows), 'v');
    return [
        ['type' => 'stats', 'items' => [ap2_sa_stat('Pedidos com cupom', ap2_sa_pct($withCoupon, count($rows))), ap2_sa_stat('Descontos dados', ap2_money(ap2_sa_sum($rows, 'discount'))), ap2_sa_stat('Frete cobrado', ap2_money(ap2_sa_sum($rows, 'shipping')))]],
        ap2_sa_table('Formas de pagamento', ['Forma', 'Pedidos', 'Receita líquida', '% da receita', 'Ticket médio'], array_map(static fn($k, $v) => [$k, $v['orders'], ap2_money($v['revenue']), ap2_sa_pct($v['revenue'], $total), ap2_money($v['revenue'] / max(1, $v['orders']))], array_keys($pay), $pay)),
        ap2_sa_table('Formas de entrega', ['Entrega', 'Pedidos', 'Receita líquida', 'Frete médio cobrado'], array_map(static fn($k, $v) => [$k, $v['orders'], ap2_money($v['revenue']), ap2_money($shipAvg[$k][0] / max(1, $shipAvg[$k][1]))], array_keys($ship), $ship)),
        ap2_sa_table('Cupons usados', ['Cupom', 'Usos', 'Desconto total', 'Receita dos pedidos'], array_map(static fn($k, $c) => [$k, $c['uses'], ap2_money($c['discount']), ap2_money($c['revenue'])], array_keys($coupons), $coupons), 'Nenhum cupom usado no período.'),
        ap2_sa_table('Faixas de valor do pedido', ['Faixa', 'Pedidos', '% dos pedidos'], array_map(static fn($k, $n) => [$k, $n, ap2_sa_pct($n, count($rows))], array_keys($bands), $bands)),
    ];
});

/* ---------- Quando vendem ---------- */
ap2_sa_view('vendas-horarios', 'Quando você vende', 105, 'pulse', 'Dias da semana e horas com mais pedidos, para planejar anúncios, atendimento e envios.', static function (array $d): array {
    $days = array_fill(0, 7, ['orders' => 0, 'revenue' => 0.0]);
    $hours = array_fill(0, 24, ['orders' => 0, 'revenue' => 0.0]);
    foreach ($d['rows'] as $r) {
        $w = (int) wp_date('w', $r['ts']); $h = (int) wp_date('G', $r['ts']);
        $days[$w]['orders']++; $days[$w]['revenue'] += ap2_sa_net($r);
        $hours[$h]['orders']++; $hours[$h]['revenue'] += ap2_sa_net($r);
    }
    $names = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];
    $bestDay = $names[array_search(max(array_column($days, 'orders')), array_column($days, 'orders'), true)];
    $bestHour = array_search(max(array_column($hours, 'orders')), array_column($hours, 'orders'), true);
    return [
        ['type' => 'stats', 'items' => [ap2_sa_stat('Dia com mais pedidos', count($d['rows']) ? $bestDay : '—'), ap2_sa_stat('Hora com mais pedidos', count($d['rows']) ? sprintf('%02dh', $bestHour) : '—')]],
        ['type' => 'chart', 'title' => 'Pedidos por dia da semana', 'points' => array_map(static fn($i) => ['label' => mb_substr($names[$i], 0, 3), 'value' => $days[$i]['orders']], array_keys($days))],
        ['type' => 'chart', 'title' => 'Pedidos por hora do dia', 'points' => array_map(static fn($i) => ['label' => sprintf('%02d', $i), 'value' => $hours[$i]['orders']], array_keys($hours))],
        ap2_sa_table('Por dia da semana', ['Dia', 'Pedidos', 'Receita líquida'], array_map(static fn($i) => [$names[$i], $days[$i]['orders'], ap2_money($days[$i]['revenue'])], array_keys($days))),
        ap2_sa_table('Por hora', ['Hora', 'Pedidos', 'Receita líquida'], array_map(static fn($i) => [sprintf('%02dh', $i), $hours[$i]['orders'], ap2_money($hours[$i]['revenue'])], array_keys($hours))),
    ];
});
