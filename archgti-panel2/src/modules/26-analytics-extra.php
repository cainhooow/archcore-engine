<?php
/**
 * Painel de vendas, parte 2: situação dos pedidos, reembolsos/cancelamentos, geografia, desempenho do estoque,
 * engajamento (favoritos, avaliações, campanhas) e funil. Reusa ap2_sa_* (mesmos filtros, mesma base de pedidos).
 * Dado que a loja não registra aparece como "Indisponível", nunca como zero. Sem margem: não há custo cadastrado.
 */
defined('ABSPATH') || exit;
if (!function_exists('WC') || !function_exists('ap2_sa_view')) return;

const AP2_NA = 'Indisponível';

ap2_sa_view('vendas-situacao', 'Situação, reembolsos e regiões', 106, 'pulse', 'Quantos pedidos estão em cada situação, quanto foi cancelado ou reembolsado e de onde vêm os pedidos.', static function (array $d): array {
    $all = $d['all'];
    $names = wc_get_order_statuses();
    $by = [];
    foreach ($all as $r) { $k = 'wc-' . $r['status']; $by[$k] = ($by[$k] ?? ['n' => 0, 'v' => 0.0]); $by[$k]['n']++; $by[$k]['v'] += $r['total']; }
    arsort($by);
    $statusRows = [];
    foreach ($by as $k => $v) $statusRows[] = ['cells' => [$names[$k] ?? $k, (string) $v['n'], ap2_money($v['v']), ap2_sa_pct($v['n'], count($all))], 'to' => 'pedidos?status=' . $k . '&period=' . max(1, (int) ceil(($d['to'] - $d['from']) / DAY_IN_SECONDS))];
    $refunded = array_filter($all, static fn($r) => $r['refunded'] > 0);
    $cancel = array_filter($all, static fn($r) => in_array($r['status'], ['cancelled', 'failed'], true));
    $gross = ap2_sa_sum($d['rows'], 'total');
    $refVal = ap2_sa_sum($d['rows'], 'refunded');
    $geo = [];
    foreach ($d['rows'] as $r) { $s = $r['state'] ?: '(sem estado)'; $g = &$geo[$s]; $g = $g ?? ['n' => 0, 'v' => 0.0]; $g['n']++; $g['v'] += ap2_sa_net($r); unset($g); }
    uasort($geo, static fn($a, $b) => $b['v'] <=> $a['v']);
    $city = [];
    foreach ($d['rows'] as $r) { $c = $r['city'] !== '' ? $r['city'] . ($r['state'] ? '/' . $r['state'] : '') : '(sem cidade)'; $g = &$city[$c]; $g = $g ?? ['n' => 0, 'v' => 0.0]; $g['n']++; $g['v'] += ap2_sa_net($r); unset($g); }
    uasort($city, static fn($a, $b) => $b['v'] <=> $a['v']);
    $taxState = [];
    foreach ($d['rows'] as $r) { if ($r['tax'] <= 0) continue; $k = $r['state'] ?: '(sem estado)'; $taxState[$k] = ($taxState[$k] ?? 0.0) + $r['tax']; }
    arsort($taxState);
    $totalNet = ap2_sa_sum(array_map(static fn($r) => ['v' => ap2_sa_net($r)], $d['rows']), 'v');
    return [
        ['type' => 'stats', 'items' => [
            ap2_sa_stat('Pedidos no período', (string) count($all)), ap2_sa_stat('Reembolsados (total ou parcial)', (string) count($refunded), ap2_sa_pct(count($refunded), count($d['rows'])) . ' dos pedidos considerados'),
            ap2_sa_stat('Valor reembolsado', ap2_money($refVal), ap2_sa_pct($refVal, $gross) . ' da receita bruta'), ap2_sa_stat('Impostos cobrados', ap2_money(ap2_sa_sum($d['rows'], 'tax'))), ap2_sa_stat('Cancelados ou falhos', (string) count($cancel), ap2_sa_pct(count($cancel), count($all)) . ' de todos os pedidos'),
        ]],
        ['type' => 'chart', 'title' => 'Pedidos por situação', 'points' => array_map(static fn($k, $v) => ['label' => $names[$k] ?? $k, 'value' => $v['n']], array_keys($by), $by)],
        ['type' => 'table', 'title' => 'Por situação (clique para ver os pedidos)', 'columns' => ['Situação', 'Pedidos', 'Valor', '% dos pedidos'], 'rows' => $statusRows, 'empty' => 'Sem pedidos no período.', 'export' => true],
        ap2_sa_table('Vendas por estado', ['Estado', 'Pedidos', 'Receita líquida', '% da receita'], array_map(static fn($k, $v) => [$k, $v['n'], ap2_money($v['v']), ap2_sa_pct($v['v'], $totalNet)], array_keys($geo), $geo)),
        ap2_sa_table('Impostos cobrados por estado', ['Estado', 'Imposto cobrado'], array_map(static fn($k, $v) => [$k, ap2_money($v)], array_keys($taxState), $taxState), 'Nenhum imposto cobrado no período (cálculo de impostos desligado ou sem alíquotas).'),
        ap2_sa_table('Principais cidades', ['Cidade', 'Pedidos', 'Receita líquida'], array_map(static fn($k, $v) => [$k, $v['n'], ap2_money($v['v'])], array_slice(array_keys($city), 0, 20), array_slice($city, 0, 20, true))),
    ];
});

ap2_sa_view('vendas-estoque', 'Desempenho do estoque', 107, 'box', 'O que está parado, o que vende rápido e o que pode acabar, cruzando o estoque atual com as vendas do período.', static function (array $d): array {
    global $wpdb;
    $days = max(1, (int) ceil(($d['to'] - $d['from']) / DAY_IN_SECONDS));
    $sold = [];
    foreach ($d['rows'] as $r) foreach ($r['lines'] as [$pid, $vid, $name, $qty, $total]) { $s = &$sold[$pid]; $s = $s ?? ['name' => $name, 'qty' => 0, 'rev' => 0.0]; $s['qty'] += $qty; $s['rev'] += $total; unset($s); }
    $lookup = $wpdb->prefix . 'wc_product_meta_lookup';
    $stocked = $wpdb->get_results("SELECT l.product_id id, l.stock_quantity qty, l.stock_status st FROM $lookup l JOIN {$wpdb->posts} p ON p.ID=l.product_id WHERE p.post_type='product' AND p.post_status='publish' AND l.stock_quantity IS NOT NULL LIMIT 5000", ARRAY_A);
    $tracked = count($stocked);
    $totalPub = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='product' AND post_status='publish'");
    $out = (int) $wpdb->get_var("SELECT COUNT(*) FROM $lookup l JOIN {$wpdb->posts} p ON p.ID=l.product_id WHERE p.post_type='product' AND p.post_status='publish' AND l.stock_status='outofstock'");
    $low = (int) get_option('woocommerce_notify_low_stock_amount', 2);
    $rows = [];
    $dead = 0; $risk = 0;
    foreach ($stocked as $s) {
        $id = (int) $s['id']; $stock = (int) $s['qty']; $q = $sold[$id]['qty'] ?? 0;
        if ($stock > 0 && $q === 0) $dead++;
        $rate = $q / $days;
        $cover = $rate > 0 ? $stock / $rate : null;
        if ($stock > 0 && $cover !== null && $cover < 14) $risk++;
        $rows[] = [get_the_title($id), $stock, $q, $cover === null ? 'Sem vendas' : ap2_sa_num($cover, 0) . ' dias', $stock > 0 && $q > 0 ? ap2_sa_pct($q, $q + $stock) : ($stock > 0 ? '0,0%' : '—'), $id, $q, $cover ?? 1e9];
    }
    usort($rows, static fn($a, $b) => $b[6] <=> $a[6]);
    $best = array_slice($rows, 0, 15);
    $stopped = array_values(array_filter($rows, static fn($r) => $r[1] > 0 && $r[2] === 0));
    usort($stopped, static fn($a, $b) => $b[1] <=> $a[1]);
    $atRisk = array_values(array_filter($rows, static fn($r) => $r[1] > 0 && $r[7] < 14));
    usort($atRisk, static fn($a, $b) => $a[7] <=> $b[7]);
    $fmt = static fn(array $list, int $n) => array_map(static fn($r) => ['cells' => [$r[0], (string) $r[1], (string) $r[2], $r[3], $r[4]], 'to' => 'produtos/' . $r[5]], array_slice($list, 0, $n));
    $cols = ['Produto', 'Em estoque', 'Vendidos no período', 'Cobertura do estoque', 'Giro (vendido ÷ vendido+estoque)'];
    return [
        ['type' => 'stats', 'items' => [
            ap2_sa_stat('Produtos publicados', (string) $totalPub), ap2_sa_stat('Com estoque controlado', (string) $tracked, $tracked < $totalPub ? 'Os demais não têm controle de estoque: sem dado de giro' : ''),
            ap2_sa_stat('Esgotados', (string) $out), ap2_sa_stat('Parados (estoque, sem venda no período)', (string) $dead), ap2_sa_stat('Podem acabar em 14 dias', (string) $risk, 'No ritmo de venda do período'),
            ap2_sa_stat('Limite de estoque baixo', (string) $low),
        ]],
        ['type' => 'text', 'text' => 'Margem e lucro: ' . AP2_NA . '. A loja não tem custo do produto cadastrado e o painel não inventa esse número. Cobertura = estoque atual ÷ média diária vendida no período.'],
        ['type' => 'table', 'title' => 'Mais vendidos (com estoque controlado)', 'columns' => $cols, 'rows' => $fmt($best, 15), 'empty' => 'Sem dados.', 'export' => true],
        ['type' => 'table', 'title' => 'Podem acabar logo', 'columns' => $cols, 'rows' => $fmt($atRisk, 20), 'empty' => 'Nenhum produto com menos de 14 dias de cobertura.', 'export' => true],
        ['type' => 'table', 'title' => 'Parados: estoque sem nenhuma venda no período', 'columns' => $cols, 'rows' => $fmt($stopped, 20), 'empty' => 'Nenhum produto parado.', 'export' => true],
    ];
});

ap2_sa_view('vendas-engajamento', 'Favoritos, avaliações e campanhas', 108, 'heart', 'Sinais de interesse e de relacionamento ao lado das vendas. Onde a loja não mede, aparece "Indisponível".', static function (array $d): array {
    global $wpdb;
    $from = gmdate('Y-m-d H:i:s', $d['from']); $to = gmdate('Y-m-d H:i:s', $d['to']);
    $items = [];
    if (function_exists('agw_table')) {
        $i = agw_table('items');
        $items[] = ap2_sa_stat('Favoritos adicionados', (string) (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $i WHERE created_at BETWEEN %s AND %s", $from, $to)));
        $items[] = ap2_sa_stat('Produtos favoritados (distintos)', (string) (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT product_id) FROM $i WHERE created_at BETWEEN %s AND %s", $from, $to)));
        $top = $wpdb->get_results($wpdb->prepare("SELECT product_id id, COUNT(*) n FROM $i WHERE created_at BETWEEN %s AND %s GROUP BY product_id ORDER BY n DESC LIMIT 15", $from, $to), ARRAY_A);
    } else { $items[] = ap2_sa_stat('Favoritos', AP2_NA, 'Plugin de favoritos inativo'); $top = []; }
    $reviews = null;
    if (post_type_exists('product')) {
        $reviews = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) n, AVG(CAST(m.meta_value AS DECIMAL(4,2))) avg FROM {$wpdb->comments} c LEFT JOIN {$wpdb->commentmeta} m ON m.comment_id=c.comment_ID AND m.meta_key='rating' WHERE c.comment_type='review' AND c.comment_parent=0 AND c.comment_approved='1' AND c.comment_date_gmt BETWEEN %s AND %s", $from, $to), ARRAY_A);
        $pending = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_type='review' AND comment_approved='0'");
        $items[] = ap2_sa_stat('Avaliações aprovadas no período', (string) (int) $reviews['n'], $reviews['n'] ? 'Nota média ' . ap2_sa_num((float) $reviews['avg'], 1) . ' de 5' : 'Nota média: ' . AP2_NA . ' (sem avaliações)');
        $items[] = ap2_sa_stat('Avaliações aguardando moderação', (string) $pending);
    }
    $camp = [];
    if (function_exists('agme_table')) {
        $t = agme_table('campaigns');
        foreach ((array) $wpdb->get_results("SELECT status, COUNT(*) n FROM $t GROUP BY status", ARRAY_A) as $r) $camp[] = [['draft' => 'Rascunho', 'approved' => 'Aprovada', 'sending' => 'Enviando', 'paused' => 'Pausada', 'done' => 'Concluída'][$r['status']] ?? $r['status'], $r['n']];
    }
    $fromCampaign = array_filter($d['rows'], static fn($r) => $r['campaign'] !== '');
    $items[] = ap2_sa_stat('Pedidos com campanha rastreada', (string) count($fromCampaign), ap2_sa_pct(count($fromCampaign), count($d['rows'])) . ' dos pedidos (UTM do WooCommerce)');
    $blocks = [['type' => 'stats', 'items' => $items]];
    $blocks[] = ap2_sa_table('Produtos mais favoritados', ['Produto', 'Favoritos'], array_map(static fn($r) => [get_the_title((int) $r['id']) ?: 'Produto removido', $r['n']], $top), function_exists('agw_table') ? 'Nenhum favorito no período.' : AP2_NA);
    $blocks[] = ap2_sa_table('Campanhas de e-mail (Marketing)', ['Situação', 'Campanhas'], $camp, function_exists('agme_table') ? 'Nenhuma campanha.' : AP2_NA);
    $blocks[] = ['type' => 'text', 'title' => 'Funil de conversão', 'text' => 'Visitas, produtos vistos e carrinhos: ' . AP2_NA . '. A loja não registra visitas, e o painel não estima taxa de conversão. Use o Google Analytics (Site Kit) para o topo do funil. Abaixo disso há dados reais: pedidos criados × pagos × concluídos na tela "Situação, reembolsos e regiões".'];
    return $blocks;
});
