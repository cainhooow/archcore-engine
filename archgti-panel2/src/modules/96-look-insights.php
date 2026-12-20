<?php
/** MUNDO-169: desempenho dos looks salvos e sugestões por compra conjunta. Toda sugestão nasce como rascunho: publicar é decisão da lojista. */
defined('ABSPATH') || exit;
if (!function_exists('wc_get_orders') || !method_exists('ArchGTi\\MundoM\\Core\\Layout\\Collections', 'used')) return;

/** Itens de cada pedido pago do período: [ [ [produto, variação, quantidade, total], ... ], ... ]. */
function archpanel2_look_orders(int $days): array {
    static $memo = [];
    return $memo[$days] ??= array_map(static fn($order) => array_values(array_map(static fn($i) => [(int) $i->get_product_id(), (int) $i->get_variation_id(), (int) $i->get_quantity(), (float) $i->get_total()], $order->get_items())),
        wc_get_orders(['type' => 'shop_order', 'status' => wc_get_is_paid_statuses(), 'date_created' => '>' . (time() - $days * DAY_IN_SECONDS), 'limit' => 2000, 'orderby' => 'date', 'order' => 'DESC']));
}

/** Um pedido conta para o look quando leva duas ou mais peças dele. É um indício de compra conjunta, não prova de que veio do componente. */
function archpanel2_look_performance(array $collections, array $orders): array {
    $out = [];
    foreach ($collections as $c) {
        $pieces = array_fill_keys(array_map('intval', array_merge($c['products'], $c['swaps'] ?? [])), true);
        $row = ['title' => (string) $c['title'], 'orders' => 0, 'units' => 0, 'revenue' => 0.0];
        foreach ($orders as $items) {
            $hit = [];
            foreach ($items as [$product, $variation, $qty, $total]) {
                $id = isset($pieces[$variation]) ? $variation : (isset($pieces[$product]) ? $product : 0);
                if ($id) $hit[] = [$id, $qty, $total];
            }
            if (count(array_unique(array_column($hit, 0))) < 2) continue;
            $row['orders']++; $row['units'] += array_sum(array_column($hit, 1)); $row['revenue'] += array_sum(array_column($hit, 2));
        }
        $out[] = $row;
    }
    return $out;
}

/** Pares de produtos vistos juntos em ao menos $min pedidos, de categorias diferentes, à venda e ainda fora de um mesmo look. @return array<string,array{0:int,1:int,2:int}> */
function archpanel2_look_suggestions(array $collections, array $orders, int $min = 2, int $limit = 10): array {
    $count = [];
    foreach ($orders as $items) {
        $ids = array_slice(array_unique(array_column($items, 0)), 0, 20);
        sort($ids);
        foreach ($ids as $k => $a) foreach (array_slice($ids, $k + 1) as $b) if ($a && $b) $count["$a-$b"] = ($count["$a-$b"] ?? 0) + 1;
    }
    arsort($count);
    $sellable = static function (int $id): bool { $p = wc_get_product($id); return $p && $p->get_status() === 'publish' && $p->is_in_stock() && in_array($p->get_catalog_visibility(), ['visible', 'catalog'], true); };
    $out = [];
    foreach ($count as $key => $times) {
        if ($times < $min || count($out) >= $limit) break;
        [$a, $b] = array_map('intval', explode('-', $key));
        foreach ($collections as $c) if (in_array($a, $c['products'], true) && in_array($b, $c['products'], true)) continue 2;
        if (array_intersect(wc_get_product_term_ids($a, 'product_cat'), wc_get_product_term_ids($b, 'product_cat')) || !$sellable($a) || !$sellable($b)) continue;
        $out[$key] = [$a, $b, $times];
    }
    return $out;
}

function archpanel2_look_name(int $id): string { $p = wc_get_product($id); return $p ? wp_strip_all_tags($p->get_name()) : "#$id"; }

/** Acrescenta o par como rascunho de look, sem mexer no que já existe. */
function archpanel2_look_draft(int $a, int $b): array|WP_Error {
    $class = 'ArchGTi\\MundoM\\Core\\Layout\\Collections';
    $all = $class::all();
    $title = mb_substr('Sugestão: ' . archpanel2_look_name($a) . ' + ' . archpanel2_look_name($b), 0, 80);
    $slug = "sugestao-$a-$b";
    if ($class::find($slug)) return archpanel2_error('Esse rascunho já existe na Vitrine.', 409);
    $all[] = ['slug' => $slug, 'title' => $title, 'products' => [$a, $b], 'draft' => true];
    $saved = $class::replace(['schema' => $class::SCHEMA, 'features' => $class::FEATURES, 'collections' => $all]);
    return is_wp_error($saved) ? archpanel2_error($saved->get_error_message()) : ['message' => 'Rascunho criado. Revise na tela Vitrine e desmarque “Rascunho” para publicar.'];
}

archpanel2_view(['id' => 'looks-desempenho', 'label' => 'Looks: desempenho e sugestões', 'module' => 'Marketing', 'icon' => 'chart', 'order' => 7, 'cap' => 'manage_woocommerce',
    'help' => 'Quanto cada look vendeu nos últimos 90 dias (pedidos pagos com duas ou mais peças dele) e quais produtos os clientes compraram juntos nos últimos 180 dias. Nada é publicado sem você aprovar.',
    'blocks' => static function (): array {
        $all = \ArchGTi\MundoM\Core\Layout\Collections::all();
        $money = static fn(float $v) => html_entity_decode(wp_strip_all_tags(wc_price($v)), ENT_QUOTES, 'UTF-8');
        return [
            ['type' => 'table', 'title' => 'Desempenho em 90 dias', 'columns' => ['Look', 'Pedidos', 'Peças vendidas', 'Valor das peças'], 'export' => true, 'empty' => 'Nenhum look salvo na Vitrine.',
                'rows' => array_map(static fn($r) => ['cells' => [$r['title'], (string) $r['orders'], (string) $r['units'], $money($r['revenue'])]], archpanel2_look_performance($all, archpanel2_look_orders(90)))],
            ['type' => 'table', 'title' => 'Comprados juntos (sugestões)', 'columns' => ['Produto', 'Junto com', 'Pedidos'], 'empty' => 'Ainda não há dois produtos de categorias diferentes comprados juntos em dois ou mais pedidos.',
                'rows' => array_values(array_map(static fn($s) => ['cells' => [archpanel2_look_name($s[0]), archpanel2_look_name($s[1]), (string) $s[2]]], archpanel2_look_suggestions($all, archpanel2_look_orders(180))))],
        ];
    },
    'actions' => static function (): array {
        $options = [];
        foreach (archpanel2_look_suggestions(\ArchGTi\MundoM\Core\Layout\Collections::all(), archpanel2_look_orders(180)) as $key => $s) $options[$key] = archpanel2_look_name($s[0]) . ' + ' . archpanel2_look_name($s[1]);
        if (!$options) return [];
        return ['criar-rascunho' => ['label' => 'Criar rascunho de look', 'cap' => 'manage_woocommerce',
            'fields' => [['key' => 'par', 'label' => 'Sugestão', 'type' => 'select', 'options' => archpanel2_options($options), 'required' => true]],
            'run' => static function (array $d) use ($options) {
                if (!isset($options[$d['par'] ?? ''])) return archpanel2_error('Escolha uma das sugestões da lista.');
                [$a, $b] = array_map('intval', explode('-', $d['par']));
                return archpanel2_look_draft($a, $b);
            }]];
    },
]);
