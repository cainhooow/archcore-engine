<?php
/** MUNDO-202/211: espaço do entregador. Só as entregas atribuídas ao cadastro ligado ao usuário; contato mínimo; sem financeiro e sem pedidos de outras modalidades. */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Roles;
use ArchGTi\Panel2\Tracking;
use ArchGTi\Panel2\Proof;
use ArchGTi\Panel2\Modules;

function ap2_mine_orders(): array {
    $d = Roles::myDriver(); if (!$d) return [];
    return array_values(array_filter(ap2_deliv_orders(), static fn($o) => (int) $o->get_meta(AP2_DELIV_DRIVER, true, 'edit') === $d));
}
/** Escopo de objeto no servidor: id de outro motorista ou de outra modalidade é indistinguível de inexistente (404). */
function ap2_mine_get(string $id): WC_Order|WP_Error {
    $d = Roles::myDriver(); $o = $d && ctype_digit($id) ? wc_get_order((int) $id) : null;
    if (!$o instanceof WC_Order || Tracking::mode($o) !== 'own' || (int) $o->get_meta(AP2_DELIV_DRIVER, true, 'edit') !== $d) return archpanel2_error('Entrega não encontrada.', 404);
    return $o;
}
const AP2_MINE_STAGES = ['assigned' => 'A sair', 'route' => 'Em rota', 'incident' => 'Ocorrência', 'delivered' => '✓ Entregue (concluída)'];
archpanel2_resource(['id' => 'minhas-entregas', 'label' => 'Minhas entregas', 'singular' => 'Entrega', 'module' => 'Entrega', 'icon' => 'truck', 'order' => 1,
    'caps' => ['list' => 'ap2_driver', 'update' => 'ap2_driver'],
    'help' => 'Entregas atribuídas a você. Para concluir, registre quem recebeu (e o PIN do cliente, quando houver).',
    'columns' => [['key' => 'number', 'label' => 'Pedido'], ['key' => 'area', 'label' => 'Bairro / cidade'], ['key' => 'day', 'label' => 'Dia'], ['key' => 'stage', 'label' => 'Situação']],
    'filters' => static fn() => [['key' => 'stage', 'label' => 'Situação', 'options' => archpanel2_options(AP2_MINE_STAGES)]],
    'list' => static function (array $q): array {
        $rows = [];
        foreach (ap2_mine_orders() as $o) {
            $st = ap2_deliv_stage($o); if ($st === 'cancelled') continue;
            if (isset($q['filters']['stage']) && $st !== $q['filters']['stage']) continue;
            $rows[] = $o;
        }
        usort($rows, static fn($a, $b) => [(int) (ap2_deliv_stage($a) === 'delivered'), (string) $a->get_meta(AP2_DELIV_DATE, true, 'edit') ?: '9999', $a->get_id()] <=> [(int) (ap2_deliv_stage($b) === 'delivered'), (string) $b->get_meta(AP2_DELIV_DATE, true, 'edit') ?: '9999', $b->get_id()]);
        $out = array_map(static function ($o) { $r = ap2_deliv_row($o); return ['id' => $r['id'], 'number' => $r['number'], 'area' => $r['area'], 'day' => $r['day'], 'stage' => $r['stage']]; }, array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page']));
        return ['total' => count($rows), 'items' => $out];
    },
    'fields' => [],
    'get' => static function (string $id): array|WP_Error {
        $o = ap2_mine_get($id); if (is_wp_error($o)) return $o;
        $addr = trim(wp_strip_all_tags(str_replace(['<br/>', '<br />', '<br>'], "\n", $o->get_formatted_shipping_address() ?: '')));
        $q = rawurlencode(implode(', ', array_filter([$o->get_shipping_address_1(), $o->get_shipping_address_2(), $o->get_shipping_city(), $o->get_shipping_state(), $o->get_shipping_postcode(), 'Brasil'])));
        $pref = $o->get_meta(\ArchGTi\Panel2\DeliveryPrefs::META, true, 'edit');
        return ['_title' => 'Entrega · pedido #' . $o->get_order_number(), '_status' => ap2_deliv_stage($o), '_track_mode' => 'own',
            '_links' => [['label' => 'Abrir rota no mapa', 'url' => 'https://www.google.com/maps/dir/?api=1&destination=' . $q]],
            '_panels' => [['type' => 'stats', 'items' => [['label' => 'Destinatário', 'value' => trim($o->get_shipping_first_name() . ' ' . $o->get_shipping_last_name()) ?: '—'], ['label' => 'Telefone', 'value' => $o->get_billing_phone() ?: '—'],
                ['label' => 'Dia', 'value' => ($d = (string) $o->get_meta(AP2_DELIV_DATE, true, 'edit')) ? wp_date('d/m/Y', \ArchGTi\Panel2\Pickup::ts($d, '12:00')) : 'Sem agenda']]],
                ['type' => 'text', 'title' => 'Endereço', 'text' => $addr ?: 'Sem endereço.'],
                ['type' => 'table', 'title' => 'Ocorrências desta entrega', 'columns' => ['Quando', 'Tipo', 'Situação'], 'rows' => array_map(static fn($i) => ['cells' => [wp_date('d/m H:i', $i['created']), \ArchGTi\Panel2\Incidents::CATS[$i['cat']] ?? $i['cat'], \ArchGTi\Panel2\Incidents::STATUS[$i['status']]]], \ArchGTi\Panel2\Incidents::all($o)), 'empty' => 'Nenhuma.'],
                ['type' => 'text', 'title' => 'Preferência do cliente', 'text' => is_array($pref) ? \ArchGTi\Panel2\DeliveryPrefs::label($pref) : 'Nenhuma.']]];
    },
    'actions' => [
        'ocorrencia' => ['label' => 'Registrar andamento', 'visible' => static fn($v) => !in_array($v['_status'], ['delivered', 'cancelled'], true),
            'fields' => static fn() => [['key' => 'type', 'label' => 'Andamento', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(['out_for_delivery' => 'Saí para entrega', 'attempt_failed' => 'Não consegui entregar'])],
                ['key' => 'reason', 'label' => 'Motivo (se não conseguiu entregar)', 'type' => 'select', 'options' => archpanel2_options(['' => '—', 'ausente' => 'Destinatário ausente', 'endereco' => 'Endereço divergente', 'recusa' => 'Recusa do recebimento', 'retorno' => 'Retorno à loja'])],
                ['key' => 'note', 'label' => 'Observação', 'type' => 'text', 'max' => 200]],
            'run' => static function (string $id, array $d) {
                $o = ap2_mine_get($id); if (is_wp_error($o)) return $o;
                if (!in_array($d['type'], ['out_for_delivery', 'attempt_failed'], true)) return archpanel2_error('Andamento inválido.', 422, ['type' => 'Escolha uma opção.']);
                $reasons = ['ausente' => 'Destinatário ausente', 'endereco' => 'Endereço divergente', 'recusa' => 'Recusa do recebimento', 'retorno' => 'Retorno à loja'];
                if ($d['type'] === 'attempt_failed' && !isset($reasons[(string) ($d['reason'] ?? '')])) return archpanel2_error('Informe o motivo.', 422, ['reason' => 'Motivo obrigatório.']);
                $r = Tracking::add($o, $d['type'], 'driver', get_current_user_id(), trim(($d['type'] === 'attempt_failed' ? $reasons[$d['reason']] . '. ' : '') . (string) ($d['note'] ?? '')));
                return is_wp_error($r) ? $r : true;
            }],
        'ocorrencia-abrir' => ['label' => 'Abrir ocorrência', 'visible' => static fn($v) => Modules::enabled('incidents') && !in_array($v['_status'], ['delivered', 'cancelled'], true),
            'fields' => static fn() => [['key' => 'cat', 'label' => 'O que aconteceu', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(array_intersect_key(\ArchGTi\Panel2\Incidents::CATS, array_flip(['ausente', 'endereco', 'avaria', 'recusa', 'atraso', 'outro'])))], ['key' => 'text', 'label' => 'Descreva', 'type' => 'textarea', 'required' => true, 'max' => 500]],
            'run' => static function (string $id, array $d) {
                if (!Modules::enabled('incidents')) return archpanel2_error('A central de ocorrências está desativada.', 409);
                $o = ap2_mine_get($id); if (is_wp_error($o)) return $o; // só entrega atribuída a este motorista
                if (!in_array((string) ($d['cat'] ?? ''), ['ausente', 'endereco', 'avaria', 'recusa', 'atraso', 'outro'], true)) return archpanel2_error('Categoria inválida.', 422, ['cat' => 'Escolha uma opção.']);
                $r = \ArchGTi\Panel2\Incidents::open($o, (string) $d['cat'], (string) $d['text'], get_current_user_id(), 0, 0, '');
                return is_wp_error($r) ? $r : true;
            }],
        'comprovante' => ['label' => 'Confirmar entrega', 'visible' => static fn($v) => !in_array($v['_status'], ['delivered', 'cancelled'], true),
            'fields' => static fn() => [['key' => 'receiver', 'label' => 'Nome de quem recebeu', 'type' => 'text', 'required' => true, 'max' => 80],
                ['key' => 'relation', 'label' => 'Quem recebeu', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(Proof::RELATIONS)],
                ['key' => 'address_ok', 'label' => 'Confirmo que entreguei no endereço do pedido', 'type' => 'boolean'],
                ['key' => 'pin', 'label' => 'PIN informado pelo cliente (quando o pedido exige)', 'type' => 'password', 'max' => 12]],
            'run' => static function (string $id, array $d) {
                $o = ap2_mine_get($id); if (is_wp_error($o)) return $o;
                unset($d['exception']); // exceção de PIN é só do gestor
                return Proof::confirm($o, $d, false);
            }],
    ],
]);
