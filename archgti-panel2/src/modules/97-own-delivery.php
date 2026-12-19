<?php
/** LOG-DELIVERY-01: painel de entregas da loja (modalidade própria). Reusa Delirevey (motorista) e a linha do tempo do Tracking; sem agenda paralela. */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Tracking;
use ArchGTi\Panel2\Modules;

const AP2_DELIV_DRIVER = '_ag_deliv_driver';
const AP2_DELIV_DATE = '_ag_deliv_date';

/** Pedidos de entrega própria ativos (modalidade pelo método persistido; nunca por rótulo). Janela de 45 dias, no máximo 400 pedidos. */
function ap2_deliv_orders(): array {
    $ids = wc_get_orders(['type' => 'shop_order', 'limit' => 400, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids', 'status' => ['processing', 'on-hold', 'completed'], 'date_created' => '>' . (time() - 45 * DAY_IN_SECONDS)]);
    $out = [];
    foreach ($ids as $id) { $o = wc_get_order($id); if ($o instanceof WC_Order && Tracking::mode($o) === 'own') $out[] = $o; }
    return $out;
}
function ap2_deliv_stage(WC_Order $o): string {
    $cur = Tracking::current(Tracking::events($o));
    $t = $cur['type'] ?? 'received';
    return match (true) {
        $t === 'delivered' => 'delivered', $t === 'cancelled' => 'cancelled', $t === 'out_for_delivery' => 'route',
        in_array($t, ['attempt_failed', 'rescheduled'], true) => 'incident',
        (int) $o->get_meta(AP2_DELIV_DRIVER, true, 'edit') > 0 => 'assigned', default => 'pending',
    };
}
const AP2_DELIV_STAGES = ['pending' => 'Aguardando atribuição', 'assigned' => 'Atribuída', 'route' => 'Em rota', 'incident' => 'Ocorrência', 'delivered' => '✓ Entregue (concluída)'];
function ap2_deliv_driver_name(WC_Order $o): string {
    $d = (int) $o->get_meta(AP2_DELIV_DRIVER, true, 'edit');
    $p = $d ? get_post($d) : null;
    return $p && $p->post_type === 'motorista' ? $p->post_title : '—';
}
function ap2_deliv_get(string $id): WC_Order|WP_Error {
    $o = ap2_order($id);
    if (is_wp_error($o)) return $o;
    return Tracking::mode($o) === 'own' ? $o : archpanel2_error('Pedido não pertence à entrega da loja.', 404); // transportadoras/retirada nunca entram (IDOR por tipo)
}
function ap2_deliv_drivers(): array {
    $o = [];
    foreach (get_posts(['post_type' => 'motorista', 'post_status' => 'publish', 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC']) as $p)
        if ((get_post_meta($p->ID, '_status_motorista', true) ?: 'ativo') === 'ativo') $o[(string) $p->ID] = $p->post_title;
    return $o;
}
function ap2_deliv_row(WC_Order $o): array {
    $date = (string) $o->get_meta(AP2_DELIV_DATE, true, 'edit');
    return ['id' => (string) $o->get_id(), 'number' => '#' . $o->get_order_number(), 'area' => trim(($o->get_shipping_address_2() ?: '') . ' ' . ($o->get_shipping_city() ?: '')) ?: '—',
        'day' => $date ? wp_date('d/m/Y', \ArchGTi\Panel2\Pickup::ts($date, "12:00")) : 'Sem agenda', 'driver' => ap2_deliv_driver_name($o), 'stage' => (AP2_DELIV_STAGES[ap2_deliv_stage($o)] ?? 'Cancelada') . (ap2_deliv_late($o) ? ' · ATRASADA' : '')];
}
archpanel2_resource(['id' => 'entregas-loja', 'label' => 'Entregas da loja', 'singular' => 'Entrega', 'module' => 'Entrega', 'icon' => 'truck', 'order' => 43,
    'caps' => ['list' => 'edit_shop_orders', 'update' => 'edit_shop_orders'],
    'help' => 'Pedidos entregues pela própria loja: atribua motorista e dia, acompanhe a rota e registre ocorrências. Transportadoras e retirada não aparecem aqui. Entregas fora de agenda ficam na fila “Sem agenda”.',
    'columns' => [['key' => 'number', 'label' => 'Pedido'], ['key' => 'area', 'label' => 'Bairro / cidade'], ['key' => 'day', 'label' => 'Dia'], ['key' => 'driver', 'label' => 'Motorista'], ['key' => 'stage', 'label' => 'Situação']],
    'filters' => static fn() => [
        ['key' => 'stage', 'label' => 'Situação', 'options' => archpanel2_options(AP2_DELIV_STAGES)],
        ['key' => 'when', 'label' => 'Dia', 'options' => archpanel2_options(['today' => 'Hoje', 'tomorrow' => 'Amanhã', 'week' => 'Próximos 7 dias', 'none' => 'Sem agenda', 'late' => 'Atrasadas'])],
        ['key' => 'driver', 'label' => 'Motorista', 'options' => archpanel2_options(ap2_deliv_drivers())],
    ],
    'summary' => static function (array $q): array {
        $c = array_fill_keys(array_keys(AP2_DELIV_STAGES), 0);
        foreach (ap2_deliv_orders() as $o) { $s = ap2_deliv_stage($o); if (isset($c[$s])) $c[$s]++; }
        return array_map(static fn($k, $l) => ['label' => $l, 'value' => (string) $c[$k], 'note' => '', 'set' => ['stage' => $k]], array_keys(AP2_DELIV_STAGES), AP2_DELIV_STAGES);
    },
    'list' => static function (array $q): array {
        $f = $q['filters']; $today = wp_date('Y-m-d'); $rows = [];
        foreach (ap2_deliv_orders() as $o) {
            $stage = ap2_deliv_stage($o); $date = (string) $o->get_meta(AP2_DELIV_DATE, true, 'edit');
            if (isset($f['stage']) && $stage !== $f['stage']) continue;
                        if (isset($f['driver']) && (string) $o->get_meta(AP2_DELIV_DRIVER, true, 'edit') !== (string) $f['driver']) continue;
            $when = $f['when'] ?? '';
            if ($when === 'today' && $date !== $today) continue;
            if ($when === 'tomorrow' && $date !== wp_date('Y-m-d', time() + DAY_IN_SECONDS)) continue;
            if ($when === 'week' && ($date === '' || $date < $today || $date > wp_date('Y-m-d', time() + 7 * DAY_IN_SECONDS))) continue;
            if ($when === 'none' && $date !== '') continue;
            if ($when === 'late' && !ap2_deliv_late($o)) continue;
            if ($q['search'] !== '' && stripos('#' . $o->get_order_number() . ' ' . $o->get_shipping_address_2() . ' ' . $o->get_shipping_city() . ' ' . ap2_deliv_driver_name($o), $q['search']) === false) continue;
            $rows[] = $o;
        }
        usort($rows, static fn($a, $b) => [(int) (ap2_deliv_stage($a) === 'delivered'), (string) $a->get_meta(AP2_DELIV_DATE, true, 'edit') ?: '9999', $a->get_id()] <=> [(int) (ap2_deliv_stage($b) === 'delivered'), (string) $b->get_meta(AP2_DELIV_DATE, true, 'edit') ?: '9999', $b->get_id()]); // concluídas ao fim, sempre marcadas
        return ['total' => count($rows), 'items' => array_map('ap2_deliv_row', array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page']))];
    },
    'fields' => [],
    'get' => static function (string $id): array|WP_Error {
        $o = ap2_deliv_get($id);
        if (is_wp_error($o)) return $o;
        $addr = trim(wp_strip_all_tags(str_replace(['<br/>', '<br />', '<br>'], "\n", $o->get_formatted_shipping_address() ?: '')));
        $query = rawurlencode(implode(', ', array_filter([$o->get_shipping_address_1(), $o->get_shipping_address_2(), $o->get_shipping_city(), $o->get_shipping_state(), $o->get_shipping_postcode(), 'Brasil'])));
        $route = ap2_route_panel($o);
        return ['_title' => 'Entrega · pedido #' . $o->get_order_number(), '_status' => ap2_deliv_stage($o), '_track_mode' => 'own',
            '_links' => [['label' => 'Abrir pedido', 'screen' => 'pedidos', 'id' => (string) $o->get_id()], ['label' => 'Abrir rota no mapa', 'url' => 'https://www.google.com/maps/dir/?api=1&destination=' . $query]] + (!empty($route['url']) ? [2 => ['label' => 'Rota completa do dia', 'url' => $route['url']]] : []),
            '_panels' => [
                ['type' => 'stats', 'items' => [['label' => 'Situação', 'value' => AP2_DELIV_STAGES[ap2_deliv_stage($o)] ?? 'Cancelada'], ['label' => 'Motorista', 'value' => ap2_deliv_driver_name($o)],
                    ['label' => 'Dia', 'value' => ($d = (string) $o->get_meta(AP2_DELIV_DATE, true, 'edit')) ? wp_date('d/m/Y', \ArchGTi\Panel2\Pickup::ts($d, "12:00")) : 'Sem agenda'], ['label' => 'Destinatário', 'value' => trim($o->get_shipping_first_name() . ' ' . $o->get_shipping_last_name()) ?: '—'],
                    ['label' => 'Telefone', 'value' => $o->get_billing_phone() ?: '—']], 'note' => 'O mapa abre o endereço informado; a loja não calcula coordenadas.'],
                ['type' => 'text', 'title' => 'Endereço', 'text' => $addr ?: 'Sem endereço de entrega.'],
                $route ?? ['type' => 'text', 'title' => 'Rota do dia', 'text' => 'Atribua motorista e dia para ver as paradas do dia.'],
                \ArchGTi\Panel2\Proof::panel($o),
                \ArchGTi\Panel2\DeliveryPrefs::panel($o),
                Tracking::panel($o),
            ]];
    },
    'actions' => [
        'atribuir' => ['label' => 'Atribuir motorista e dia', 'visible' => static fn($v) => Modules::enabled('own-delivery') && $v['_status'] !== 'delivered' && $v['_status'] !== 'cancelled',
            'fields' => static fn() => [['key' => 'driver', 'label' => 'Motorista', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(ap2_deliv_drivers())], ['key' => 'day', 'label' => 'Dia da entrega', 'type' => 'date'], ['key' => 'window', 'label' => 'Janela confirmada (opcional)', 'type' => 'select', 'options' => archpanel2_options(AP2_WINDOWS)]],
            'run' => static function (string $id, array $d) {
                if (!Modules::enabled('own-delivery')) return archpanel2_error('O painel de entregas está desativado em Módulos e recursos.', 409);
                $o = ap2_deliv_get($id);
                if (is_wp_error($o)) return $o;
                if (in_array(ap2_deliv_stage($o), ['delivered', 'cancelled'], true)) return archpanel2_error('Esta entrega já foi encerrada.', 409);
                $drivers = ap2_deliv_drivers();
                if (!isset($drivers[(string) $d['driver']])) return archpanel2_error('Escolha um motorista ativo.', 422, ['driver' => 'Motorista inválido.']);
                if (!empty($d['day']) && $d['day'] < wp_date('Y-m-d')) return archpanel2_error('O dia não pode estar no passado.', 422, ['day' => 'Data passada.']);
                $o->update_meta_data(AP2_DELIV_DRIVER, (int) $d['driver']);
                $o->update_meta_data(AP2_DELIV_DATE, (string) ($d['day'] ?? ''));
                $o->update_meta_data('_ag_deliv_window', isset(AP2_WINDOWS[(string) ($d['window'] ?? '')]) ? (string) $d['window'] : '');
                $o->delete_meta_data('_ag_route_seq');
                $o->save_meta_data();
                \ArchGTi\Panel2\Proof::snapshot($o);
                $o->add_order_note('Entrega atribuída a ' . $drivers[(string) $d['driver']] . (!empty($d['day']) ? ' para ' . wp_date('d/m/Y', \ArchGTi\Panel2\Pickup::ts($d['day'], "12:00")) : '') . ' (ArchPanel).', 0, true);
                return true;
            }],
        'ocorrencia' => ['label' => 'Registrar andamento', 'visible' => static fn($v) => Modules::enabled('own-delivery') && !in_array($v['_status'], ['delivered', 'cancelled'], true),
            'fields' => static fn() => [['key' => 'type', 'label' => 'Andamento', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(['out_for_delivery' => 'Saiu para entrega', 'attempt_failed' => 'Tentativa frustrada', 'rescheduled' => 'Reagendada'])],
                ['key' => 'reason', 'label' => 'Motivo (obrigatório se não conseguiu entregar)', 'type' => 'select', 'options' => archpanel2_options(['' => '—', 'ausente' => 'Destinatário ausente', 'endereco' => 'Endereço divergente', 'recusa' => 'Recusa', 'retorno' => 'Retorno à loja'])], ['key' => 'note', 'label' => 'Mensagem ao cliente (opcional)', 'type' => 'textarea', 'max' => 500], ['key' => 'notify', 'label' => 'Avisar o cliente por e-mail agora', 'type' => 'boolean']],
            'run' => static function (string $id, array $d) {
                if (!Modules::enabled('own-delivery')) return archpanel2_error('O painel de entregas está desativado em Módulos e recursos.', 409);
                $o = ap2_deliv_get($id);
                if (is_wp_error($o)) return $o;
                if ($d['type'] === 'out_for_delivery' && !(int) $o->get_meta(AP2_DELIV_DRIVER, true, 'edit')) return archpanel2_error('Atribua um motorista antes de sair para entrega.', 409);
                $reasons = ['ausente' => 'Destinatário ausente', 'endereco' => 'Endereço divergente', 'recusa' => 'Recusa do recebimento', 'retorno' => 'Retorno à loja'];
                if ($d['type'] === 'attempt_failed' && !isset($reasons[(string) ($d['reason'] ?? '')])) return archpanel2_error('Informe o motivo da tentativa frustrada.', 422, ['reason' => 'Motivo obrigatório.']);
                $note = trim(($d['type'] === 'attempt_failed' ? $reasons[$d['reason']] . '. ' : '') . (string) ($d['note'] ?? ''));
                $r = Tracking::add($o, (string) $d['type'], 'store', get_current_user_id(), $note, '', null, !empty($d['notify']));
                return is_wp_error($r) ? $r : true;
            }],
        'custo' => ['label' => 'Registrar custo logístico', 'cap' => 'manage_woocommerce', 'visible' => static fn($v) => Modules::enabled('own-delivery'),
            'fields' => static fn() => [['key' => 'kind', 'label' => 'Tipo', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(['motorista' => 'Motorista', 'combustivel' => 'Combustível', 'embalagem' => 'Embalagem', 'outro' => 'Outro'])], ['key' => 'amount', 'label' => 'Valor (R$)', 'type' => 'text', 'required' => true, 'max' => 12]],
            'run' => static function (string $id, array $d) {
                $o = ap2_deliv_get($id); if (is_wp_error($o)) return $o; $v = (float) str_replace(',', '.', preg_replace('/[^\d,.]/', '', (string) $d['amount']));
                if ($v <= 0 || $v > 100000) return archpanel2_error('Informe um valor maior que zero.', 422, ['amount' => 'Valor inválido.']);
                $c = $o->get_meta('_ag_log_costs', true, 'edit'); $c = is_array($c) ? $c : []; $c[] = ['kind' => (string) $d['kind'], 'amount' => round($v, 2), 'by' => get_current_user_id(), 'ts' => time()];
                $o->update_meta_data('_ag_log_costs', $c); $o->save_meta_data(); return true;
            }],
        'rota-posicao' => ['label' => 'Posição na rota', 'visible' => static fn($v) => Modules::enabled('own-delivery') && !in_array($v['_status'], ['delivered', 'cancelled'], true),
            'fields' => static fn() => [['key' => 'pos', 'label' => 'Parada número', 'type' => 'integer', 'min' => 1, 'required' => true]],
            'run' => static function (string $id, array $d) { $o = ap2_deliv_get($id); return is_wp_error($o) ? $o : ap2_route_move($o, (int) $d['pos']); }],
        'ocorrencia-abrir' => ['label' => 'Abrir ocorrência', 'visible' => static fn($v) => Modules::enabled('incidents'),
            'fields' => static fn() => [['key' => 'cat', 'label' => 'Categoria', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(\ArchGTi\Panel2\Incidents::CATS)], ['key' => 'text', 'label' => 'O que aconteceu', 'type' => 'textarea', 'required' => true, 'max' => 500]],
            'run' => static function (string $id, array $d) { $o = ap2_deliv_get($id); if (is_wp_error($o)) return $o; $r = \ArchGTi\Panel2\Incidents::open($o, (string) $d['cat'], (string) $d['text'], get_current_user_id()); return is_wp_error($r) ? $r : true; }],
        'reagendar' => ['label' => 'Reagendar entrega', 'visible' => static fn($v) => Modules::enabled('own-delivery') && !in_array($v['_status'], ['delivered', 'cancelled'], true),
            'fields' => static fn() => [['key' => 'day', 'label' => 'Novo dia', 'type' => 'date', 'required' => true], ['key' => 'reason', 'label' => 'Motivo', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(AP2_RESCHEDULE_REASONS)],
                ['key' => 'note', 'label' => 'Mensagem ao cliente (opcional)', 'type' => 'text', 'max' => 200], ['key' => 'notify', 'label' => 'Avisar o cliente', 'type' => 'boolean']],
            'run' => static function (string $id, array $d) {
                if (!Modules::enabled('own-delivery')) return archpanel2_error('O painel de entregas está desativado em Módulos e recursos.', 409);
                $o = ap2_deliv_get($id);
                if (is_wp_error($o)) return $o;
                if (in_array(ap2_deliv_stage($o), ['delivered', 'cancelled'], true)) return archpanel2_error('Esta entrega já foi encerrada.', 409);
                if (empty($d['day']) || $d['day'] < wp_date('Y-m-d')) return archpanel2_error('Escolha um dia a partir de hoje.', 422, ['day' => 'Data inválida.']);
                if (!isset(AP2_RESCHEDULE_REASONS[(string) ($d['reason'] ?? '')])) return archpanel2_error('Informe o motivo.', 422, ['reason' => 'Motivo obrigatório.']);
                $old = (string) $o->get_meta(AP2_DELIV_DATE, true, 'edit');
                $o->update_meta_data(AP2_DELIV_DATE, (string) $d['day']); $o->save_meta_data();
                $new = wp_date('d/m/Y', \ArchGTi\Panel2\Pickup::ts($d['day'], '12:00'));
                $r = Tracking::add($o, 'rescheduled', 'store', get_current_user_id(), 'Nova data: ' . $new . '. ' . trim((string) ($d['note'] ?? '')), '', null, !empty($d['notify']));
                if (is_wp_error($r)) return $r;
                $o->add_order_note('Entrega reagendada de ' . ($old ?: 'sem data') . ' para ' . $d['day'] . ' — ' . AP2_RESCHEDULE_REASONS[$d['reason']] . ' (ArchPanel).', 0, false);
                return true;
            }],
        'comprovante' => ['label' => 'Confirmar entrega', 'visible' => static fn($v) => Modules::enabled('own-delivery') && !in_array($v['_status'], ['delivered', 'cancelled'], true),
            'fields' => static fn() => [['key' => 'receiver', 'label' => 'Nome de quem recebeu', 'type' => 'text', 'required' => true, 'max' => 80],
                ['key' => 'relation', 'label' => 'Quem recebeu', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(\ArchGTi\Panel2\Proof::RELATIONS)],
                ['key' => 'address_ok', 'label' => 'Confirmo que entreguei no endereço do pedido', 'type' => 'boolean'],
                ['key' => 'pin', 'label' => 'PIN informado pelo cliente (quando o pedido exige)', 'type' => 'password', 'max' => 12],
                ['key' => 'exception', 'label' => 'Só gestor, sem PIN: motivo da exceção', 'type' => 'textarea', 'max' => 300]],
            'run' => static function (string $id, array $d) {
                if (!Modules::enabled('own-delivery')) return archpanel2_error('O painel de entregas está desativado em Módulos e recursos.', 409);
                $o = ap2_deliv_get($id);
                if (is_wp_error($o)) return $o;
                return \ArchGTi\Panel2\Proof::confirm($o, $d, current_user_can('manage_woocommerce'));
            }],
        'pin-novo' => ['label' => 'Gerar novo PIN', 'cap' => 'manage_woocommerce', 'confirm' => 'O PIN anterior deixa de valer. O cliente verá o novo em Minha Conta.',
            'visible' => static fn($v) => Modules::enabled('own-delivery') && !in_array($v['_status'], ['delivered', 'cancelled'], true),
            'run' => static function (string $id, array $d) {
                $o = ap2_deliv_get($id);
                return is_wp_error($o) ? $o : \ArchGTi\Panel2\Proof::reissue($o);
            }],
    ],
]);
