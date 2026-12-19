<?php
/** MUNDO-208: central de ocorrências logísticas (lista, detalhe, responsável, prazo, comentários, resolução) e configurações. */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Incidents;
use ArchGTi\Panel2\Tracking;
use ArchGTi\Panel2\Modules;

function ap2_inc_orders(): array {
    $ids = wc_get_orders(['type' => 'shop_order', 'limit' => 400, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids', 'meta_key' => Incidents::META, 'meta_compare' => 'EXISTS']);
    $out = []; foreach ($ids as $id) { $o = wc_get_order($id); if ($o instanceof WC_Order) $out[] = $o; }
    return $out;
}
function ap2_inc_split(string $id): array|WP_Error {
    if (!preg_match('/^(\d+)-(\d+)$/', $id, $m)) return archpanel2_error('Ocorrência não encontrada.', 404);
    $o = wc_get_order((int) $m[1]); if (!$o instanceof WC_Order || $o->get_type() !== 'shop_order') return archpanel2_error('Ocorrência não encontrada.', 404);
    foreach (Incidents::all($o) as $i) if ((int) $i['id'] === (int) $m[2]) return [$o, $i];
    return archpanel2_error('Ocorrência não encontrada.', 404);
}
function ap2_inc_user(int $id): string { return $id ? (get_userdata($id)->display_name ?? '#' . $id) : '—'; }
function ap2_inc_row(WC_Order $o, array $i): array {
    return ['id' => $o->get_id() . '-' . $i['id'], 'order' => '#' . $o->get_order_number(), 'cat' => Incidents::CATS[$i['cat']] ?? $i['cat'], 'who' => ap2_inc_user((int) $i['assignee']),
        'due' => $i['due'] ? wp_date('d/m H:i', $i['due']) : '—', 'status' => Incidents::STATUS[$i['status']] . (Incidents::overdue($i) ? ' · VENCIDA' : '')];
}
archpanel2_resource(['id' => 'ocorrencias', 'label' => 'Ocorrências', 'singular' => 'Ocorrência', 'module' => 'Entrega', 'icon' => 'alert', 'order' => 44,
    'caps' => ['list' => 'edit_shop_orders', 'update' => 'edit_shop_orders'],
    'help' => 'Problemas de entrega e retirada com responsável, prazo e histórico. Comentário interno fica só na equipe; o comentário ao cliente aparece no pedido dele quando o aviso estiver ligado.',
    'columns' => [['key' => 'order', 'label' => 'Pedido'], ['key' => 'cat', 'label' => 'Categoria'], ['key' => 'who', 'label' => 'Responsável'], ['key' => 'due', 'label' => 'Prazo'], ['key' => 'status', 'label' => 'Situação']],
    'filters' => static fn() => [['key' => 'status', 'label' => 'Situação', 'options' => archpanel2_options(Incidents::STATUS + ['overdue' => 'Vencidas'])], ['key' => 'cat', 'label' => 'Categoria', 'options' => archpanel2_options(Incidents::CATS)],
        ['key' => 'mine', 'label' => 'Responsável', 'options' => archpanel2_options(['1' => 'Minhas'])]],
    'summary' => static function (array $q): array {
        $c = ['open' => 0, 'working' => 0, 'overdue' => 0, 'resolved' => 0];
        foreach (ap2_inc_orders() as $o) foreach (Incidents::all($o) as $i) { $c[$i['status']]++; if (Incidents::overdue($i)) $c['overdue']++; }
        return [['label' => 'Abertas', 'value' => (string) $c['open'], 'note' => '', 'set' => ['status' => 'open']], ['label' => 'Em tratamento', 'value' => (string) $c['working'], 'note' => '', 'set' => ['status' => 'working']],
            ['label' => 'Vencidas', 'value' => (string) $c['overdue'], 'note' => '', 'set' => ['status' => 'overdue']], ['label' => 'Resolvidas', 'value' => (string) $c['resolved'], 'note' => '', 'set' => ['status' => 'resolved']]];
    },
    'list' => static function (array $q): array {
        $f = $q['filters']; $rows = [];
        foreach (ap2_inc_orders() as $o) foreach (Incidents::all($o) as $i) {
            if (isset($f['status'])) { if ($f['status'] === 'overdue' ? !Incidents::overdue($i) : $i['status'] !== $f['status']) continue; } elseif ($i['status'] === 'resolved') continue;
            if (isset($f['cat']) && $i['cat'] !== $f['cat']) continue;
            if (!empty($f['mine']) && (int) $i['assignee'] !== get_current_user_id()) continue;
            if ($q['search'] !== '' && stripos('#' . $o->get_order_number() . ' ' . $i['text'], $q['search']) === false) continue;
            $rows[] = [$o, $i];
        }
        usort($rows, static fn($a, $b) => [(int) !Incidents::overdue($a[1]), $a[1]['due']] <=> [(int) !Incidents::overdue($b[1]), $b[1]['due']]);
        return ['total' => count($rows), 'items' => array_map(static fn($r) => ap2_inc_row($r[0], $r[1]), array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page']))];
    },
    'fields' => [],
    'get' => static function (string $id): array|WP_Error {
        $r = ap2_inc_split($id); if (is_wp_error($r)) return $r; [$o, $i] = $r;
        $hist = array_map(static fn($h) => ['cells' => [wp_date('d/m H:i', $h['ts']), ap2_inc_user((int) $h['by']), $h['what']]], array_reverse($i['history']));
        $com = array_map(static fn($c) => ['cells' => [wp_date('d/m H:i', $c['ts']), ap2_inc_user((int) $c['by']), $c['vis'] === 'customer' ? 'Ao cliente' : 'Interno', $c['text']]], array_reverse($i['comments']));
        return ['_title' => 'Ocorrência · pedido #' . $o->get_order_number(), '_status' => $i['status'], '_links' => [['label' => 'Abrir pedido', 'screen' => 'pedidos', 'id' => (string) $o->get_id()]],
            '_panels' => [['type' => 'stats', 'items' => [['label' => 'Categoria', 'value' => Incidents::CATS[$i['cat']] ?? $i['cat']], ['label' => 'Situação', 'value' => Incidents::STATUS[$i['status']] . (Incidents::overdue($i) ? ' · vencida' : '')],
                ['label' => 'Responsável', 'value' => ap2_inc_user((int) $i['assignee'])], ['label' => 'Prazo', 'value' => $i['due'] ? wp_date('d/m/Y H:i', $i['due']) : '—'], ['label' => 'Resolução', 'value' => $i['resolution'] ?: '—']], 'note' => $i['text']],
                ['type' => 'table', 'title' => 'Comentários', 'columns' => ['Quando', 'Quem', 'Para', 'Texto'], 'rows' => $com, 'empty' => 'Sem comentários.'],
                ['type' => 'table', 'title' => 'Histórico', 'columns' => ['Quando', 'Quem', 'O que'], 'rows' => $hist, 'empty' => '']]];
    },
    'actions' => [
        'atribuir' => ['label' => 'Responsável e prazo', 'visible' => static fn($v) => $v['_status'] !== 'resolved',
            'fields' => static function () { $u = []; foreach (get_users(['capability' => 'edit_shop_orders', 'number' => 100, 'fields' => ['ID', 'display_name']]) as $x) $u[(string) $x->ID] = $x->display_name; return [['key' => 'assignee', 'label' => 'Responsável', 'type' => 'select', 'required' => true, 'options' => archpanel2_options($u)], ['key' => 'due', 'label' => 'Prazo (dia)', 'type' => 'date']]; },
            'run' => static function (string $id, array $d) { $r = ap2_inc_split($id); if (is_wp_error($r)) return $r; $due = !empty($d['due']) ? \ArchGTi\Panel2\Pickup::ts((string) $d['due'], '18:00') : 0; $x = Incidents::assign($r[0], (int) $r[1]['id'], (int) $d['assignee'], $due, get_current_user_id()); return is_wp_error($x) ? $x : true; }],
        'comentar' => ['label' => 'Comentar', 'visible' => static fn($v) => $v['_status'] !== 'resolved',
            'fields' => static fn() => [['key' => 'text', 'label' => 'Comentário', 'type' => 'textarea', 'required' => true, 'max' => 500], ['key' => 'customer', 'label' => 'Visível ao cliente (vai para o pedido dele se o aviso estiver ligado)', 'type' => 'boolean']],
            'run' => static function (string $id, array $d) { $r = ap2_inc_split($id); if (is_wp_error($r)) return $r; $x = Incidents::comment($r[0], (int) $r[1]['id'], (string) $d['text'], !empty($d['customer']), get_current_user_id()); return is_wp_error($x) ? $x : true; }],
        'resolver' => ['label' => 'Resolver', 'visible' => static fn($v) => $v['_status'] !== 'resolved',
            'fields' => static fn() => [['key' => 'resolution', 'label' => 'Como foi resolvida', 'type' => 'textarea', 'required' => true, 'max' => 300]],
            'run' => static function (string $id, array $d) { $r = ap2_inc_split($id); if (is_wp_error($r)) return $r; $x = Incidents::resolve($r[0], (int) $r[1]['id'], (string) $d['resolution'], get_current_user_id()); return is_wp_error($x) ? $x : true; }],
    ],
]);

archpanel2_settings(['id' => 'config-ocorrencias', 'label' => 'Ocorrências e reagendamento', 'module' => 'Entrega', 'icon' => 'alert', 'order' => 47, 'cap' => 'manage_woocommerce',
    'help' => 'Prazo padrão das ocorrências, aviso ao cliente e quantas entregas da loja por dia o cliente pode reagendar. Capacidade 0 = o cliente não reagenda sozinho.',
    'fields' => static fn() => [
        ['key' => 'notify', 'label' => 'Avisar o cliente nos comentários visíveis a ele', 'type' => 'boolean', 'help' => 'Cada comentário é enviado uma única vez, como nota do pedido.'],
        ['key' => 'due', 'label' => 'Prazo padrão (horas)', 'type' => 'integer', 'min' => 1],
        ['key' => 'cap', 'label' => 'Entregas da loja por dia (capacidade)', 'type' => 'integer', 'min' => 0, 'help' => '0 = o cliente não reagenda entrega sozinho.'],
        ['key' => 'ahead', 'label' => 'Dias à frente que o cliente pode escolher', 'type' => 'integer', 'min' => 1]],
    'load' => static fn() => ['notify' => (bool) get_option(Incidents::OPT_NOTIFY, false), 'due' => (int) get_option(Incidents::OPT_DUE, 24), 'cap' => (int) get_option(Incidents::OPT_DCAP, 0), 'ahead' => (int) get_option(Incidents::OPT_AHEAD, 7)],
    'save' => static function (array $d) {
        update_option(Incidents::OPT_NOTIFY, !empty($d['notify']) ? 1 : 0); update_option(Incidents::OPT_DUE, max(1, (int) ($d['due'] ?? 24))); update_option(Incidents::OPT_DCAP, max(0, (int) ($d['cap'] ?? 0))); update_option(Incidents::OPT_AHEAD, min(14, max(1, (int) ($d['ahead'] ?? 7))));
        return true;
    }]);
