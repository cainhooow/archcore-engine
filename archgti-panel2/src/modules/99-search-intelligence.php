<?php
/** MUNDO-180/181: buscas dos clientes na loja, busca→carrinho→compra e demanda não atendida. Dados do Conversion Engine. */
defined('ABSPATH') || exit;

function ap2_search_blocks(array $p): array {
    if (!function_exists('agce_ja_range') || !agce_ja_ready()) return [['type' => 'text', 'title' => 'Sem dados ainda', 'text' => 'O registro de buscas precisa do Conversion Engine 0.12.10 e do consentimento de análises do visitante. Nada foi coletado até agora.']];
    $days = max(1, min(90, (int) ($p['periodo'] ?? 30)));
    $dev = in_array($p['dispositivo'] ?? '', ['m', 'd'], true) ? $p['dispositivo'] : '';
    $r = agce_ja_report($days, 100, $dev);
    $before = agce_ja_report($days, 1, $dev, $days);
    // Sem registro cobrindo o período anterior inteiro, o número não existe: mostrar "—" em vez de zero.
    $comparable = $r['tracked_since'] !== '' && $r['tracked_since'] <= $before['range']['since'];
    $q = $r['queries']; $n = $r['totals'];
    $rate = static fn(int $part, int $whole): string => $whole > 0 ? number_format_i18n(100 * $part / $whole, 1) . '%' : '—';
    $blocks = [['type' => 'stats', 'items' => [
        ['label' => 'Buscas registradas', 'value' => (string) $n['searches'], 'note' => 'Só visitantes que aceitaram análises.'],
        ['label' => 'Período anterior', 'value' => $comparable ? (string) $before['total_searches'] : '—', 'note' => $comparable ? 'Mesma duração, imediatamente antes.' : 'Ainda não há registro do período anterior inteiro.'],
        ['label' => 'Buscas sem resultado', 'value' => $rate($n['zero'], $n['searches']), 'note' => $n['zero'] . ' de ' . $n['searches'] . ' buscas.'],
        ['label' => 'Cliques em resultados', 'value' => (string) $n['clicks'], 'note' => 'Sessão e produto únicos por termo.'],
        ['label' => 'Termos diferentes', 'value' => (string) $n['terms']],
        ['label' => 'Termos que nunca acharam produto', 'value' => (string) $n['unmet_terms']],
        ['label' => 'Carrinhos depois de buscar', 'value' => (string) $n['carts']],
        ['label' => 'Pedidos ligados a buscas', 'value' => (string) $n['orders']],
        ['label' => 'Com pagamento confirmado', 'value' => (string) $n['paid'], 'note' => 'Associação por sessão, não prova que a busca causou a compra.'],
        ['label' => 'Da busca ao carrinho', 'value' => $rate($n['carted'], $n['searched']), 'note' => 'Visitantes que buscaram e puseram no carrinho.'],
        ['label' => 'Da busca à compra', 'value' => $rate($n['bought'], $n['searched']), 'note' => 'Visitantes que buscaram e tiveram pagamento confirmado.'],
        ['label' => 'Receita confirmada ligada a buscas', 'value' => function_exists('wc_price') ? html_entity_decode(wp_strip_all_tags(wc_price($n['revenue'])), ENT_QUOTES, 'UTF-8') : (string) $n['revenue'], 'note' => 'Total dos pedidos pagos, menos reembolsos.'],
    ]]];
    $blocks[] = ['type' => 'table', 'title' => 'Demanda não atendida (busca sem nenhum resultado)', 'columns' => ['Termo', 'Buscas', 'Pessoas (sessões)'],
        'rows' => array_map(static fn($x) => ['cells' => [$x['query_text'], (string) $x['searches'], (string) $x['sessions']]], $r['unmet']),
        'empty' => 'Nenhum termo ficou sem resultado no período. Considere cadastrar o item, um sinônimo ou uma coleção.'];
    $blocks[] = ['type' => 'table', 'title' => $n['terms'] > count($q) ? 'Termos mais buscados (' . count($q) . ' de ' . $n['terms'] . '; o CSV traz todos)' : 'Termos mais buscados', 'columns' => ['Termo', 'Buscas', 'Sem resultado', 'Cliques', 'Taxa de clique', 'Carrinhos', 'Pedidos', 'Pagos'],
        'rows' => array_map(static fn($x) => ['cells' => [$x['query_text'], (string) $x['searches'], (string) $x['zero'], (string) $x['clicks'], $x['searches'] > 0 ? round(100 * $x['clicks'] / $x['searches']) . '%' : '—', (string) $x['carts'], (string) $x['orders'], (string) $x['paid']]], $q), 'empty' => 'Nenhuma busca no período.'];
    [$minSearches, $maxProducts] = ap2_search_thresholds($p);
    $low = ap2_search_low_stock($q, $minSearches, $maxProducts);
    $blocks[] = ['type' => 'table', 'title' => 'Muita procura, pouco estoque', 'columns' => ['Termo', 'Buscas', 'Produtos disponíveis', 'Unidades em estoque', 'Estoque não controlado'],
        'rows' => array_map(static fn($x) => ['cells' => [$x['term'], (string) $x['searches'], (string) $x['products'], (string) $x['units'], $x['unknown'] ? $x['unknown'] . ' produto(s) sem controle de quantidade' : '—']], $low),
        'empty' => "Nenhum termo com {$minSearches}+ buscas e até {$maxProducts} produto(s) disponível(is). Ajuste os limites nos filtros."];
    $blocks[] = ['type' => 'text', 'title' => 'Como ler', 'text' => $r['basis'] . ' Termos com e-mail, telefone, CPF ou endereço nunca são gravados.'];
    return $blocks;
}
/** Limites configuráveis (filtros da tela; padrão 3 buscas e 2 produtos; ajustáveis por filtro de código ap2_search_thresholds). */
function ap2_search_thresholds(array $p): array {
    $d = apply_filters('ap2_search_thresholds', ['min_searches' => 3, 'max_products' => 2]);
    $min = (int) ($p['min_buscas'] ?? 0) ?: (int) $d['min_searches']; $max = isset($p['max_produtos']) && $p['max_produtos'] !== '' ? (int) $p['max_produtos'] : (int) $d['max_products'];
    return [max(1, min(100, $min)), max(0, min(50, $max))];
}
/** Estoque de um produto disponível: [quantidade conhecida, 1 se a quantidade é desconhecida (sem controle de estoque)]. Variável soma as variações controladas. */
function ap2_search_stock_of($product): array {
    if (!$product) return [0, 1];
    if ($product->is_type('variable')) {
        $units = 0; $unknown = 0; $counted = [];
        foreach ($product->get_children() as $vid) {
            $v = wc_get_product($vid);
            if (!$v || !$v->is_in_stock()) continue;
            if (!$v->managing_stock()) { $unknown = 1; continue; }
            // Variações que herdam o estoque do produto pai dividem as mesmas unidades: cada dono de estoque conta uma vez.
            $owner = $v->get_stock_managed_by_id();
            if (!isset($counted[$owner])) { $counted[$owner] = true; $units += max(0, (int) $v->get_stock_quantity()); }
        }
        return [$units, $unknown];
    }
    return $product->managing_stock() ? [max(0, (int) $product->get_stock_quantity()), 0] : [0, 1];
}
/** Termos muito buscados, com resultado e poucos produtos disponíveis. Separa quantidade de produtos, unidades em estoque e estoque desconhecido. */
function ap2_search_low_stock(array $q, int $minSearches = 3, int $maxProducts = 2): array {
    $out = [];
    foreach ($q as $x) {
        if ((int) $x['searches'] < $minSearches || (int) $x['zero'] === (int) $x['searches'] || count($out) >= 15) continue;
        $ids = wc_get_products(['status' => 'publish', 'limit' => 50, 's' => $x['query_text'], 'return' => 'ids', 'stock_status' => 'instock']);
        if (!is_array($ids) || count($ids) > $maxProducts) continue;
        $units = 0; $unknown = 0; foreach ($ids as $id) { [$u, $k] = ap2_search_stock_of(wc_get_product($id)); $units += $u; $unknown += $k; }
        $out[] = ['term' => $x['query_text'], 'searches' => (int) $x['searches'], 'products' => count($ids), 'units' => $units, 'unknown' => $unknown, 'instock' => count($ids)];
    }
    return $out;
}
archpanel2_view(['id' => 'buscas-clientes', 'label' => 'Buscas dos clientes', 'module' => 'Marketing', 'icon' => 'list', 'order' => 49, 'cap' => 'manage_woocommerce',
    'help' => 'O que os clientes procuram na loja e o que aconteceu depois. Sem identificação pessoal.',
    'filters' => static fn() => [['key' => 'periodo', 'label' => 'Período (dias)', 'options' => archpanel2_options(['7' => '7', '30' => '30', '90' => '90'])],
        ['key' => 'dispositivo', 'label' => 'Dispositivo', 'options' => archpanel2_options(['m' => 'Celular', 'd' => 'Computador'])],
        ['key' => 'min_buscas', 'label' => 'Mínimo de buscas (pouco estoque)', 'options' => archpanel2_options(['2' => '2', '3' => '3', '5' => '5', '10' => '10'])],
        ['key' => 'max_produtos', 'label' => 'Máx. produtos disponíveis', 'options' => archpanel2_options(['0' => '0', '1' => '1', '2' => '2', '3' => '3', '5' => '5'])]],
    'actions' => static fn() => ['exportar' => ['label' => 'Exportar CSV (sem dados pessoais)', 'cap' => 'manage_woocommerce', 'fields' => [['key' => 'periodo', 'label' => 'Período (dias)', 'type' => 'select', 'options' => archpanel2_options(['7' => '7', '30' => '30', '90' => '90'])],
            ['key' => 'dispositivo', 'label' => 'Dispositivo (vazio: todos)', 'type' => 'select', 'options' => archpanel2_options(['m' => 'Celular', 'd' => 'Computador'])]],
        'run' => static function ($d) {
            if (!function_exists('agce_ja_report')) return archpanel2_error('Conversion Engine ausente.', 422);
            $esc = static fn($v) => '"' . str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v) . '"';
            $out = "termo,buscas,sem_resultado,cliques,carrinhos,pedidos,pagos\n";
            $dev = in_array($d['dispositivo'] ?? '', ['m', 'd'], true) ? $d['dispositivo'] : '';
            // Sem corte: a exportação leva todos os termos do período (a retenção é de 90 dias).
            foreach (agce_ja_report(max(1, min(90, (int) ($d['periodo'] ?? 30))), PHP_INT_MAX, $dev)['queries'] as $x) $out .= implode(',', [$esc($x['query_text']), (int) $x['searches'], (int) $x['zero'], (int) $x['clicks'], (int) $x['carts'], (int) $x['orders'], (int) $x['paid']]) . "\n";
            return ['message' => 'Exportação gerada.', 'download' => ['name' => 'buscas-' . gmdate('Ymd') . '.csv', 'mime' => 'text/csv', 'base64' => base64_encode("\xEF\xBB\xBF" . $out)]];
        }]],
    'blocks' => 'ap2_search_blocks']);
