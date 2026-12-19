<?php
/** MUNDO-206: tela de separação. Só carrega o conteúdo operacional (itens, quantidades), nunca valores financeiros. */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Packing;
use ArchGTi\Panel2\Tracking;
use ArchGTi\Panel2\Modules;

const AP2_PK2_STATES = ['pending' => 'A separar', 'divergence' => 'Divergência', 'packed' => 'Conferido', 'exception' => 'Liberado por exceção'];
function ap2_packing_orders(): array {
    $ids = wc_get_orders(['type' => 'shop_order', 'limit' => 300, 'orderby' => 'date', 'order' => 'ASC', 'return' => 'ids', 'status' => ['processing'], 'date_created' => '>' . (time() - 30 * DAY_IN_SECONDS)]);
    $out = [];
    foreach ($ids as $id) { $o = wc_get_order($id); if ($o instanceof WC_Order && !in_array(Tracking::current(Tracking::events($o))['type'] ?? '', ['delivered', 'picked_up', 'cancelled', 'pickup_no_show'], true)) $out[] = $o; }
    return $out;
}
function ap2_packing_get(string $id): WC_Order|WP_Error {
    $o = ctype_digit($id) ? wc_get_order((int) $id) : null;
    return $o instanceof WC_Order && $o->get_type() === 'shop_order' ? $o : archpanel2_error('Pedido não encontrado.', 404);
}
archpanel2_resource(['id' => 'separacao', 'label' => 'Separação', 'singular' => 'Pedido', 'module' => 'Entrega', 'icon' => 'package', 'order' => 41,
    'caps' => ['list' => 'ap2_pack', 'update' => 'ap2_pack'],
    'help' => 'Confira os itens, a embalagem, o peso e as medidas de cada pedido pago. Com a conferência ligada, o despacho só é liberado depois disso. Pedido pago não significa pronto.',
    'columns' => [['key' => 'number', 'label' => 'Pedido'], ['key' => 'mode', 'label' => 'Modalidade'], ['key' => 'items', 'label' => 'Itens'], ['key' => 'state', 'label' => 'Situação']],
    'filters' => static fn() => [['key' => 'state', 'label' => 'Situação', 'options' => archpanel2_options(AP2_PK2_STATES)], ['key' => 'mode', 'label' => 'Modalidade', 'options' => archpanel2_options(Tracking::MODES)]],
    'list' => static function (array $q): array {
        $f = $q['filters']; $rows = [];
        foreach (ap2_packing_orders() as $o) {
            $st = Packing::state($o); $m = Tracking::mode($o);
            if (isset($f['state'])) { if ($st !== $f['state']) continue; } elseif (in_array($st, ['packed', 'exception'], true)) continue;
            if (isset($f['mode']) && $m !== $f['mode']) continue;
            if ($q['search'] !== '' && stripos('#' . $o->get_order_number(), $q['search']) === false) continue;
            $rows[] = $o;
        }
        $items = array_map(static fn($o) => ['id' => (string) $o->get_id(), 'number' => '#' . $o->get_order_number(), 'mode' => Tracking::MODES[Tracking::mode($o)], 'items' => (string) array_sum(array_column(Packing::lines($o), 'qty')), 'state' => AP2_PK2_STATES[Packing::state($o)]], array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page']));
        return ['total' => count($rows), 'items' => $items];
    },
    'fields' => [],
    'get' => static function (string $id): array|WP_Error {
        $o = ap2_packing_get($id); if (is_wp_error($o)) return $o;
        $d = Packing::data($o); $lines = Packing::lines($o); $panel = [];
        foreach ($lines as $lid => $l) $panel[] = ['label' => $l['name'] . ($l['sku'] ? ' (' . $l['sku'] . ')' : ''), 'value' => $l['qty'] . ' un.' . (isset($d['items'][$lid]) ? ' · ' . Packing::COND[$d['items'][$lid]] : '')];
        return ['_title' => 'Separação · pedido #' . $o->get_order_number(), '_status' => Packing::state($o), '_eligible' => Packing::eligible($o), '_pack_lines' => array_map(static fn($l) => $l['name'] . ' × ' . $l['qty'], $lines),
            '_panels' => [['type' => 'stats', 'title' => 'Itens do pedido', 'items' => $panel ?: [['label' => 'Sem itens', 'value' => '—']]],
                ['type' => 'stats', 'title' => 'Embalagem', 'items' => [['label' => 'Situação', 'value' => AP2_PK2_STATES[Packing::state($o)]], ['label' => 'Embalagem', 'value' => ($d['package'] ?? '') ?: '—'], ['label' => 'Peso (kg)', 'value' => ($d['weight'] ?? '') ?: '—'],
                    ['label' => 'Medidas (cm)', 'value' => isset($d['dims']) ? implode(' × ', array_filter($d['dims'])) ?: '—' : '—'], ['label' => 'Modalidade', 'value' => Tracking::MODES[Tracking::mode($o)]]],
                    'note' => 'Esta etapa não baixa estoque nem altera pagamento.']]];
    },
    'actions' => [
        'conferir' => ['label' => 'Conferir e embalar', 'visible' => static fn($v) => !empty($v['_eligible']) && in_array($v['_status'], ['pending', 'divergence'], true),
            'fields' => static function ($v) {
                $f = [];
                foreach (($v['_pack_lines'] ?? []) as $i => $label) { $f[] = ['key' => 'i' . $i, 'label' => $label, 'type' => 'select', 'required' => true, 'options' => archpanel2_options(Packing::COND)]; }
                return array_merge($f, [['key' => 'scan', 'label' => 'Código/SKU lido (opcional)', 'type' => 'text', 'max' => 60], ['key' => 'package', 'label' => 'Embalagem usada', 'type' => 'text', 'max' => 60],
                    ['key' => 'weight', 'label' => 'Peso (kg)', 'type' => 'text', 'max' => 8], ['key' => 'length', 'label' => 'Comprimento (cm)', 'type' => 'text', 'max' => 8], ['key' => 'width', 'label' => 'Largura (cm)', 'type' => 'text', 'max' => 8],
                    ['key' => 'height', 'label' => 'Altura (cm)', 'type' => 'text', 'max' => 8], ['key' => 'note', 'label' => 'Observação', 'type' => 'text', 'max' => 200]]);
            },
            'run' => static function (string $id, array $d) {
                $o = ap2_packing_get($id); if (is_wp_error($o)) return $o;
                return Packing::check($o, $d, get_current_user_id());
            }],
        'excecao' => ['label' => 'Liberar com exceção (gestor)', 'cap' => 'manage_woocommerce', 'visible' => static fn($v) => !empty($v['_eligible']) && in_array($v['_status'], ['pending', 'divergence'], true),
            'fields' => static fn() => [['key' => 'reason', 'label' => 'Motivo da exceção', 'type' => 'textarea', 'required' => true, 'max' => 300]],
            'run' => static function (string $id, array $d) { $o = ap2_packing_get($id); return is_wp_error($o) ? $o : Packing::except($o, (string) $d['reason'], get_current_user_id()); }],
        'reabrir' => ['label' => 'Reabrir conferência', 'cap' => 'manage_woocommerce', 'confirm' => 'A conferência atual deixa de valer e o despacho volta a ser bloqueado. Reabrir?', 'visible' => static fn($v) => in_array($v['_status'], ['packed', 'exception', 'divergence'], true),
            'run' => static function (string $id, array $d) { $o = ap2_packing_get($id); return is_wp_error($o) ? $o : Packing::reopen($o, get_current_user_id()); }],
    ],
]);
