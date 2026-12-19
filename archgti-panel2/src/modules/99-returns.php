<?php
/** MUNDO-210: central de pós-venda (trocas, devoluções e ajuda) no workspace Entregas e retirada / atendimento. Nenhuma ação financeira automática. */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Returns;
use ArchGTi\Panel2\Modules;

function ap2_ret_orders(): array {
    $ids = wc_get_orders(['type' => 'shop_order', 'limit' => 400, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids', 'meta_key' => Returns::META, 'meta_compare' => 'EXISTS']);
    $out = []; foreach ($ids as $id) { $o = wc_get_order($id); if ($o instanceof WC_Order && Returns::all($o)) $out[] = $o; } return $out;
}
function ap2_ret_split(string $id): array|WP_Error {
    if (!preg_match('/^(\d+)-(\d+)$/', $id, $m)) return archpanel2_error('Solicitação não encontrada.', 404);
    $o = wc_get_order((int) $m[1]); if (!$o instanceof WC_Order || $o->get_type() !== 'shop_order') return archpanel2_error('Solicitação não encontrada.', 404);
    foreach (Returns::all($o) as $r) if ((int) $r['id'] === (int) $m[2]) return [$o, $r];
    return archpanel2_error('Solicitação não encontrada.', 404);
}
function ap2_ret_who(int $id): string { return $id ? (get_userdata($id)->display_name ?? '#' . $id) : 'Cliente'; }
function ap2_ret_row(WC_Order $o, array $r): array {
    return ['id' => $o->get_id() . '-' . $r['id'], 'protocol' => $r['protocol'], 'order' => '#' . $o->get_order_number(), 'type' => Returns::TYPES[$r['type']], 'created' => wp_date('d/m H:i', $r['created']),
        'status' => Returns::STATUS[$r['status']] . (!empty($r['out_of_window']) && !in_array($r['status'], Returns::CLOSED, true) ? ' · fora do prazo' : '')];
}
archpanel2_resource(['id' => 'pos-venda', 'label' => 'Pós-venda', 'singular' => 'Solicitação', 'module' => 'Entrega', 'icon' => 'refresh', 'order' => 48,
    'caps' => ['list' => 'edit_shop_orders', 'update' => 'edit_shop_orders'],
    'help' => 'Trocas, devoluções e ajuda pedidas pelos clientes. Nada aqui estorna, cobra, gera etiqueta ou mexe no estoque: a decisão financeira é feita por você no pedido. Pedido fora do prazo não é negado sozinho.',
    'columns' => [['key' => 'protocol', 'label' => 'Protocolo'], ['key' => 'order', 'label' => 'Pedido'], ['key' => 'type', 'label' => 'Tipo'], ['key' => 'created', 'label' => 'Aberta'], ['key' => 'status', 'label' => 'Situação']],
    'filters' => static fn() => [['key' => 'status', 'label' => 'Situação', 'options' => archpanel2_options(Returns::STATUS)], ['key' => 'type', 'label' => 'Tipo', 'options' => archpanel2_options(Returns::TYPES)]],
    'summary' => static function (array $q): array { $c = array_fill_keys(array_keys(Returns::STATUS), 0); foreach (ap2_ret_orders() as $o) foreach (Returns::all($o) as $r) $c[$r['status']]++;
        $open = array_sum(array_diff_key($c, array_flip(Returns::CLOSED))); return [['label' => 'Em aberto', 'value' => (string) $open, 'note' => '', 'set' => []], ['label' => 'Recebidas', 'value' => (string) $c['received'], 'note' => '', 'set' => ['status' => 'received']], ['label' => 'Aguardando devolução', 'value' => (string) $c['awaiting'], 'note' => '', 'set' => ['status' => 'awaiting']]]; },
    'list' => static function (array $q): array {
        $f = $q['filters']; $rows = [];
        foreach (ap2_ret_orders() as $o) foreach (Returns::all($o) as $r) {
            if (isset($f['status'])) { if ($r['status'] !== $f['status']) continue; } elseif (in_array($r['status'], Returns::CLOSED, true)) continue;
            if (isset($f['type']) && $r['type'] !== $f['type']) continue;
            if ($q['search'] !== '' && stripos($r['protocol'] . ' #' . $o->get_order_number(), $q['search']) === false) continue;
            $rows[] = [$o, $r];
        }
        usort($rows, static fn($a, $b) => $a[1]['created'] <=> $b[1]['created']);
        return ['total' => count($rows), 'items' => array_map(static fn($x) => ap2_ret_row($x[0], $x[1]), array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page']))];
    },
    'fields' => [],
    'get' => static function (string $id): array|WP_Error {
        $x = ap2_ret_split($id); if (is_wp_error($x)) return $x; [$o, $r] = $x; $w = Returns::window($o);
        $items = array_map(static fn($i) => ['label' => $i['name'], 'value' => $i['qty'] . ' un.'], $r['items']);
        $msgs = array_map(static fn($m) => ['cells' => [wp_date('d/m H:i', $m['ts']), ap2_ret_who((int) $m['by']), $m['vis'] === 'customer' ? 'Ao cliente' : 'Interno', $m['text']]], array_reverse($r['messages']));
        $hist = array_map(static fn($h) => ['cells' => [wp_date('d/m H:i', $h['ts']), ap2_ret_who((int) $h['by']), $h['what']]], array_reverse($r['history']));
        return ['_title' => $r['protocol'] . ' · pedido #' . $o->get_order_number(), '_status' => $r['status'], '_type' => $r['type'], '_has_files' => !empty($r['files']), '_links' => [['label' => 'Abrir pedido', 'screen' => 'pedidos', 'id' => (string) $o->get_id()]],
            '_panels' => [['type' => 'stats', 'items' => [['label' => 'Tipo', 'value' => Returns::TYPES[$r['type']]], ['label' => 'Situação', 'value' => Returns::STATUS[$r['status']]], ['label' => 'Motivo', 'value' => Returns::REASONS[$r['reason']] ?? '—'],
                ['label' => 'Prazo da política', 'value' => ($w['inside'] ? 'dentro (até ' : 'passou (era até ') . wp_date('d/m', $w['until']) . ')'], ['label' => 'Resolução', 'value' => Returns::RESOLUTIONS[$r['resolution']] ?? '—'], ['label' => 'Anexos', 'value' => (string) count($r['files'])]], 'note' => $r['note'] ?: 'Sem observação do cliente.'],
                ['type' => 'stats', 'title' => 'Itens', 'items' => $items ?: [['label' => 'Sem itens (pedido de ajuda)', 'value' => '—']]],
                ['type' => 'table', 'title' => 'Mensagens', 'columns' => ['Quando', 'Quem', 'Para', 'Texto'], 'rows' => $msgs, 'empty' => 'Sem mensagens.'], ['type' => 'table', 'title' => 'Histórico', 'columns' => ['Quando', 'Quem', 'O que'], 'rows' => $hist, 'empty' => '']]];
    },
    'actions' => (static function () {
        $mv = static function (string $to, string $label, bool $needNote = false, bool $resolve = false) {
            return ['label' => $label, 'visible' => static fn($v) => in_array($to, ['review', 'instructed', 'awaiting', 'back', 'inspected', 'resolved', 'denied', 'cancelled'], true) && !in_array($v['_status'], Returns::CLOSED, true),
                'fields' => static fn() => array_merge($resolve ? [['key' => 'resolution', 'label' => 'Como foi resolvida', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(Returns::RESOLUTIONS)]] : [], [['key' => 'note', 'label' => $needNote ? 'Motivo (o cliente poderá ver)' : 'Observação (interna)', 'type' => 'text', 'required' => $needNote, 'max' => 300]]),
                'run' => static function (string $id, array $d) use ($to) { $x = ap2_ret_split($id); if (is_wp_error($x)) return $x; $r = Returns::move($x[0], (int) $x[1]['id'], $to, (string) ($d['note'] ?? ''), get_current_user_id(), $d); return is_wp_error($r) ? $r : true; }];
        };
        return ['analisar' => $mv('review', 'Iniciar análise'), 'instruir' => $mv('instructed', 'Instruções enviadas'), 'aguardar' => $mv('awaiting', 'Aguardar devolução'), 'recebido' => $mv('back', 'Item recebido'), 'conferido' => $mv('inspected', 'Conferido'),
            'resolver' => $mv('resolved', 'Resolver', false, true), 'negar' => $mv('denied', 'Negar com motivo', true), 'cancelar' => $mv('cancelled', 'Cancelar'),
            'mensagem' => ['label' => 'Mensagem', 'visible' => static fn($v) => !in_array($v['_status'], Returns::CLOSED, true), 'fields' => static fn() => [['key' => 'text', 'label' => 'Texto', 'type' => 'textarea', 'required' => true, 'max' => 600], ['key' => 'customer', 'label' => 'Visível ao cliente', 'type' => 'boolean']],
                'run' => static function (string $id, array $d) { $x = ap2_ret_split($id); if (is_wp_error($x)) return $x; $r = Returns::message($x[0], (int) $x[1]['id'], (string) $d['text'], !empty($d['customer']), get_current_user_id()); return is_wp_error($r) ? $r : true; }],
            'anexos' => ['label' => 'Baixar anexos', 'cap' => 'edit_shop_orders', 'visible' => static fn($v) => !empty($v['_has_files']), 'run' => static function (string $id, array $d) {
                $x = ap2_ret_split($id); if (is_wp_error($x)) return $x; [$o, $r] = $x; if (!current_user_can('edit_shop_orders')) return archpanel2_error('Sem permissão.', 403);
                $f = $r['files'][0] ?? null; $p = $f ? Returns::dir() . '/' . $o->get_id() . '/' . basename($f['file']) : ''; if (!$f || !is_file($p)) return archpanel2_error('Arquivo indisponível.', 404);
                Archgti_Audit_ret($o, $r); return ['message' => 'Anexo gerado.', 'download' => ['name' => $f['name'], 'mime' => $f['mime'], 'base64' => base64_encode((string) file_get_contents($p))]];
            }]];
    })(),
]);
function Archgti_Audit_ret(WC_Order $o, array $r): void { \ArchGTi\Panel2\Audit::log('returns.attachment', 'pos-venda', $o->get_id() . '-' . $r['id']); }

archpanel2_settings(['id' => 'config-posvenda', 'label' => 'Trocas e devoluções', 'module' => 'Entrega', 'icon' => 'refresh', 'order' => 49, 'cap' => 'manage_woocommerce',
    'help' => 'Prazo da sua política, aviso ao cliente e canal alternativo quando o módulo estiver desligado. O prazo só sinaliza: pedido fora do prazo vai para análise manual, nunca é negado automaticamente.',
    'fields' => static fn() => [['key' => 'days', 'label' => 'Prazo da política (dias após a entrega)', 'type' => 'integer', 'min' => 1, 'help' => 'Para compra online, o direito de arrependimento é de 7 dias (CDC art. 49); ajuste conforme a sua política.'],
        ['key' => 'notify', 'label' => 'Avisar o cliente nas mensagens visíveis a ele', 'type' => 'boolean'], ['key' => 'contact', 'label' => 'Canal alternativo (mostrado ao cliente quando o módulo está desligado)', 'type' => 'text', 'max' => 160]],
    'load' => static fn() => ['days' => (int) get_option(Returns::OPT_DAYS, 7), 'notify' => (bool) get_option(Returns::OPT_NOTIFY, false), 'contact' => (string) get_option(Returns::OPT_CONTACT, '')],
    'save' => static function (array $d) { update_option(Returns::OPT_DAYS, max(1, min(365, (int) ($d['days'] ?? 7)))); update_option(Returns::OPT_NOTIFY, !empty($d['notify']) ? 1 : 0); update_option(Returns::OPT_CONTACT, mb_substr(sanitize_text_field((string) ($d['contact'] ?? '')), 0, 160)); return true; }]);
