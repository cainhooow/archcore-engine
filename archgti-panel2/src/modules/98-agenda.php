<?php
/** MUNDO-171/172: agenda operacional única (retiradas agendadas + entregas da loja) e horários/capacidade informados pelo operador. */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Pickup;
use ArchGTi\Panel2\Tracking;
use ArchGTi\Panel2\Modules;
use ArchGTi\Panel2\DeliveryPrefs;

/** Tela "ponto": dia a dia com entrada, pausa e saída; folgas e horários especiais por data. Grava no formato canônico lido por Pickup. */
function ap2_hours_times(): array { $o = ['' => '—']; for ($m = 5 * 60; $m <= 23 * 60 + 30; $m += 30) $o[sprintf('%02d:%02d', intdiv($m, 60), $m % 60)] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60); return $o; }
const AP2_DAYS = ['seg' => 'Segunda-feira', 'ter' => 'Terça-feira', 'qua' => 'Quarta-feira', 'qui' => 'Quinta-feira', 'sex' => 'Sexta-feira', 'sab' => 'Sábado', 'dom' => 'Domingo'];
archpanel2_settings(['id' => 'config-horarios', 'label' => 'Horários e capacidade da loja', 'module' => 'Entrega', 'icon' => 'clock', 'order' => 44, 'cap' => 'manage_woocommerce',
    'help' => 'Cadastre como num ponto: um dia por linha, com entrada, pausa (opcional) e saída. Dia sem linha = fechado. Folgas e horários especiais valem sobre a jornada. Nada é assumido: sem horários, não há vagas de retirada.',
    'fields' => static function () {
        $t = archpanel2_options(ap2_hours_times());
        return [
            ['key' => 'status', 'label' => 'Situação do agendamento', 'type' => 'readonly'],
            ['key' => 'preview', 'label' => 'Próximas faixas (livres/vagas)', 'type' => 'readonly'],
            ['key' => 'days', 'label' => 'Dias de funcionamento', 'type' => 'repeater', 'fixed' => true, 'compact' => true, 'help' => 'Ligue os dias em que a loja atende e informe entrada e saída. A pausa (almoço) é opcional. Dia desligado = fechado.', 'fields' => [
                ['key' => 'day', 'label' => 'Dia', 'type' => 'select', 'static' => true, 'options' => archpanel2_options(AP2_DAYS)],
                ['key' => 'on', 'label' => 'Abre', 'type' => 'boolean'],
                ['key' => 'open', 'label' => 'Entrada', 'type' => 'select', 'options' => $t, 'showIf' => ['on' => [true]]],
                ['key' => 'break_start', 'label' => 'Saída para pausa', 'type' => 'select', 'options' => $t, 'showIf' => ['on' => [true]]],
                ['key' => 'break_end', 'label' => 'Volta da pausa', 'type' => 'select', 'options' => $t, 'showIf' => ['on' => [true]]],
                ['key' => 'close', 'label' => 'Saída', 'type' => 'select', 'options' => $t, 'showIf' => ['on' => [true]]]]],
            ['key' => 'exceptions', 'label' => 'Folgas, feriados e horários especiais', 'type' => 'repeater', 'help' => 'Uma linha por data. “Fechado” cobre feriados e folgas.', 'fields' => [
                ['key' => 'date', 'label' => 'Data', 'type' => 'date', 'required' => true],
                ['key' => 'kind', 'label' => 'O que acontece', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(['closed' => 'Fechado', 'special' => 'Horário especial'])],
                ['key' => 'open', 'label' => 'Entrada', 'type' => 'select', 'options' => $t, 'showIf' => ['kind' => ['special']]],
                ['key' => 'close', 'label' => 'Saída', 'type' => 'select', 'options' => $t, 'showIf' => ['kind' => ['special']]],
                ['key' => 'capacity', 'label' => 'Vagas por faixa neste dia (opcional)', 'type' => 'integer', 'min' => 0, 'showIf' => ['kind' => ['special']]],
                ['key' => 'note', 'label' => 'Observação', 'type' => 'text', 'max' => 60]]],
            ['key' => 'slot', 'label' => 'Duração de cada faixa de retirada', 'type' => 'select', 'options' => archpanel2_options(['30' => '30 minutos', '60' => '1 hora', '90' => '1h30', '120' => '2 horas'])],
            ['key' => 'cap', 'label' => 'Retiradas por faixa', 'type' => 'integer', 'min' => 0, 'help' => 'Quantas retiradas a loja atende ao mesmo tempo em cada faixa. Com 0, o cliente não vê horário de retirada no checkout (a retirada segue sem agendamento).'],
            ['key' => 'lead', 'label' => 'Antecedência mínima', 'type' => 'select', 'options' => archpanel2_options(['0' => 'Nenhuma', '1' => '1 hora', '2' => '2 horas', '4' => '4 horas', '12' => '12 horas', '24' => '1 dia', '48' => '2 dias'])],
            ['key' => 'ahead', 'label' => 'Até quantos dias à frente oferecer', 'type' => 'select', 'options' => archpanel2_options(['7' => '7 dias', '14' => '14 dias', '21' => '21 dias', '30' => '30 dias'])],
        ];
    },
    'load' => static function (): array {
        $w = Pickup::parseWeekly((string) get_option(Pickup::OPT_WEEK, '')); $w = is_wp_error($w) ? [] : $w; $order = ['seg' => 1, 'ter' => 2, 'qua' => 3, 'qui' => 4, 'sex' => 5, 'sab' => 6, 'dom' => 0]; $days = [];
        foreach ($order as $k => $n) {
            if (!empty($w[$n])) { $iv = $w[$n]; $days[] = ['day' => $k, 'on' => true, 'open' => $iv[0][0], 'break_start' => count($iv) > 1 ? $iv[0][1] : '', 'break_end' => count($iv) > 1 ? $iv[1][0] : '', 'close' => end($iv)[1]]; }
            else $days[] = ['day' => $k, 'on' => false, 'open' => '', 'break_start' => '', 'break_end' => '', 'close' => ''];
        }
        $e = Pickup::parseExceptions((string) get_option(Pickup::OPT_EXC, '')); $e = is_wp_error($e) ? [] : $e; $cap = [];
        foreach (preg_split('/\R/', (string) get_option(Pickup::OPT_CAPD, '')) as $l) if (preg_match('/^(\d{4}-\d{2}-\d{2})\s+(\d+)$/', trim($l), $m)) $cap[$m[1]] = (int) $m[2];
        $ex = []; ksort($e);
        foreach ($e as $d => $x) { $sp = $x['type'] === 'especial' && $x['iv']; $ex[] = ['date' => $d, 'kind' => $sp ? 'special' : 'closed', 'open' => $sp ? $x['iv'][0][0] : '', 'close' => $sp ? end($x['iv'])[1] : '', 'capacity' => isset($cap[$d]) ? $cap[$d] : '', 'note' => $x['note']]; }
        return ['status' => Pickup::status()['text'], 'preview' => Pickup::preview(), 'days' => $days, 'exceptions' => $ex, 'slot' => (string) (int) get_option(Pickup::OPT_MIN, 60), 'cap' => (int) get_option(Pickup::OPT_CAP, 0), 'lead' => (string) (int) get_option(Pickup::OPT_LEAD, 2), 'ahead' => (string) (int) get_option(Pickup::OPT_AHEAD, 14)];
    },
    'save' => static function (array $d) {
        $week = []; $seen = [];
        foreach ((array) ($d['days'] ?? []) as $i => $r) {
            $day = (string) ($r['day'] ?? ''); $n = $i + 1;
            if (empty($r['on'])) continue; // dia desligado = fechado, nada é gravado
            if (!isset(AP2_DAYS[$day])) return archpanel2_error('Linha ' . $n . ': dia inválido.', 422, ['days' => 'Dia inválido.']);
            if (isset($seen[$day])) return archpanel2_error('O dia ' . AP2_DAYS[$day] . ' aparece duas vezes.', 422, ['days' => 'Dia repetido.']);
            $seen[$day] = 1; [$o, $c, $bs, $be] = [$r['open'] ?? '', $r['close'] ?? '', $r['break_start'] ?? '', $r['break_end'] ?? ''];
            if ($o === '' || $c === '' || $o >= $c) return archpanel2_error(AP2_DAYS[$day] . ': a saída deve ser depois da entrada.', 422, ['days' => 'Horário inválido.']);
            if (($bs === '') !== ($be === '')) return archpanel2_error(AP2_DAYS[$day] . ': informe a saída e a volta da pausa.', 422, ['days' => 'Pausa incompleta.']);
            if ($bs !== '' && !($o < $bs && $bs < $be && $be < $c)) return archpanel2_error(AP2_DAYS[$day] . ': a pausa deve ficar entre a entrada e a saída.', 422, ['days' => 'Pausa fora do expediente.']);
            $week[] = $day . ' ' . ($bs !== '' ? "$o-$bs,$be-$c" : "$o-$c");
        }
        $exc = []; $capd = []; $dates = [];
        foreach ((array) ($d['exceptions'] ?? []) as $i => $r) {
            $date = (string) ($r['date'] ?? ''); $n = $i + 1;
            if ($date === '' || isset($dates[$date])) return archpanel2_error('Linha ' . $n . ': ' . ($date === '' ? 'informe a data.' : 'data repetida.'), 422, ['exceptions' => 'Data inválida.']);
            $dates[$date] = 1; $note = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) ($r['note'] ?? ''))));
            if (($r['kind'] ?? '') === 'special') {
                $o = $r['open'] ?? ''; $c = $r['close'] ?? '';
                if ($o === '' || $c === '' || $o >= $c) return archpanel2_error('Linha ' . $n . ': informe entrada e saída do horário especial.', 422, ['exceptions' => 'Horário inválido.']);
                $exc[] = "$date especial $o-$c" . ($note !== '' ? " $note" : '');
                if (($r['capacity'] ?? '') !== '' && (int) $r['capacity'] >= 0) $capd[] = $date . ' ' . (int) $r['capacity'];
            } else $exc[] = "$date fechado" . ($note !== '' ? " $note" : '');
        }
        $wt = implode("\n", $week); $et = implode("\n", $exc);
        if (is_wp_error($x = Pickup::parseWeekly($wt))) return archpanel2_error($x->get_error_message(), 422, ['days' => $x->get_error_message()]);
        if (is_wp_error($x = Pickup::parseExceptions($et))) return archpanel2_error($x->get_error_message(), 422, ['exceptions' => $x->get_error_message()]);
        update_option(Pickup::OPT_WEEK, $wt); update_option(Pickup::OPT_EXC, $et); update_option(Pickup::OPT_CAPD, implode("\n", $capd));
        update_option(Pickup::OPT_MIN, max(15, (int) ($d['slot'] ?? 60))); update_option(Pickup::OPT_CAP, max(0, (int) ($d['cap'] ?? 0)));
        update_option(Pickup::OPT_LEAD, max(0, (int) ($d['lead'] ?? 2))); update_option(Pickup::OPT_AHEAD, min(30, max(1, (int) ($d['ahead'] ?? 14))));
        return true;
    },
]);

const AP2_AG_STAGES = ['pending' => 'Aguardando', 'done' => 'Concluída', 'incident' => 'Ocorrência', 'noshow' => 'Não compareceu'];
function ap2_ag_events(): array {
    static $memo = null; if ($memo !== null) return $memo; // um cálculo por requisição (a lista e os filtros usam o mesmo)
    $ids = wc_get_orders(['type' => 'shop_order', 'limit' => 400, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids', 'status' => ['processing', 'on-hold', 'completed'], 'date_created' => '>' . (time() - 60 * DAY_IN_SECONDS)]);
    $out = [];
    foreach ($ids as $id) {
        $o = wc_get_order($id); if (!$o instanceof WC_Order) continue; $mode = Tracking::mode($o); $n0 = count($out);
        if ($mode === 'pickup') { // retirada sem horário não entra: só agenda (a fila é de entregas e retiradas sem data)
            $b = Pickup::booking($o); $t = Tracking::current(Tracking::events($o))['type'] ?? 'received';
            if ($t === 'cancelled') continue;
            $out[] = ['key' => 'p-' . $id, 'order' => $o, 'kind' => 'pickup', 'day' => $b['day'] ?? '', 'time' => $b['slot'] ?? '', 'status' => $t === 'picked_up' ? 'done' : ($t === 'pickup_no_show' ? 'noshow' : 'pending'), 'who' => '—', 'confirmed' => (bool) $b];
        } elseif ($mode === 'own') {
            $st = ap2_deliv_stage($o); if ($st === 'cancelled') continue;
            $d = (string) $o->get_meta(AP2_DELIV_DATE, true, 'edit'); $pref = $o->get_meta(DeliveryPrefs::META, true, 'edit');
            $out[] = ['key' => 'd-' . $id, 'order' => $o, 'kind' => 'own', 'day' => $d, 'time' => '', 'status' => $st === 'delivered' ? 'done' : ($st === 'incident' ? 'incident' : 'pending'), 'who' => ap2_deliv_driver_name($o),
                'confirmed' => $d !== '', 'pref' => is_array($pref) ? DeliveryPrefs::label($pref) : ''];
        }
        if (count($out) > $n0) { $sh = $o->get_shipping_methods(); $m = $sh ? reset($sh) : null; $out[count($out) - 1]['store'] = $m ? trim((string) $m->get_name()) : ''; }
    }
    return $memo = $out;
}
function ap2_ag_range(string $r): array {
    $t = wp_date('Y-m-d');
    return match ($r) {
        'today' => [$t, $t], 'tomorrow' => [$d = wp_date('Y-m-d', time() + DAY_IN_SECONDS), $d],
        'week' => [(new DateTimeImmutable('monday this week', wp_timezone()))->format('Y-m-d'), (new DateTimeImmutable('sunday this week', wp_timezone()))->format('Y-m-d')],
        'month' => [wp_date('Y-m-01'), wp_date('Y-m-t')], default => ['', ''],
    };
}
function ap2_ag_row(array $e): array {
    $o = $e['order'];
    return ['id' => $e['key'], 'day' => $e['day'] ? wp_date('d/m/Y (D)', \ArchGTi\Panel2\Pickup::ts($e['day'], "12:00")) : 'Sem data', 'time' => $e['time'] ?: '—', 'type' => $e['kind'] === 'pickup' ? 'Retirada' : 'Entrega da loja',
        'order' => '#' . $o->get_order_number(), 'who' => $e['who'], 'status' => (in_array($e['status'], ['done'], true) ? '✓ ' : '') . AP2_AG_STAGES[$e['status']] . ($e['kind'] === 'own' && !$e['confirmed'] && $e['status'] === 'pending' ? ' · preferência' : '')];
}
archpanel2_resource(['id' => 'agenda', 'label' => 'Agenda', 'singular' => 'Compromisso', 'module' => 'Entrega', 'icon' => 'calendar', 'order' => 42,
    'caps' => ['list' => 'edit_shop_orders', 'update' => 'edit_shop_orders'],
    'help' => 'Retiradas agendadas e entregas da loja num só lugar. Transportadoras não aparecem. Sem data = fila de pendências.',
    'columns' => [['key' => 'day', 'label' => 'Dia'], ['key' => 'time', 'label' => 'Hora'], ['key' => 'type', 'label' => 'Tipo'], ['key' => 'order', 'label' => 'Pedido'], ['key' => 'who', 'label' => 'Responsável'], ['key' => 'status', 'label' => 'Situação']],
    'filters' => static fn() => [
        ['key' => 'range', 'label' => 'Período', 'options' => archpanel2_options(['today' => 'Dia (hoje)', 'tomorrow' => 'Amanhã', 'week' => 'Semana', 'month' => 'Mês', 'queue' => 'Fila sem data'])],
        ['key' => 'kind', 'label' => 'Tipo', 'options' => archpanel2_options(['pickup' => 'Retirada', 'own' => 'Entrega da loja'])],
        ['key' => 'state', 'label' => 'Situação', 'options' => archpanel2_options(AP2_AG_STAGES)],
        ['key' => 'store', 'label' => 'Loja / ponto', 'options' => archpanel2_options(array_combine($st = array_values(array_unique(array_filter(array_column(ap2_ag_events(), 'store')))), $st) ?: [])],
    ],
    'list' => static function (array $q): array {
        $f = $q['filters']; [$a, $b] = ap2_ag_range($f['range'] ?? ''); $rows = [];
        foreach (ap2_ag_events() as $e) {
            if (isset($f['kind']) && $e['kind'] !== $f['kind']) continue;
            if (isset($f['state']) && $e['status'] !== $f['state']) continue;
            if (isset($f['store']) && ($e['store'] ?? '') !== $f['store']) continue;
            if (($f['range'] ?? '') === 'queue') { if ($e['day'] !== '') continue; }
            elseif ($a !== '' && ($e['day'] === '' || $e['day'] < $a || $e['day'] > $b)) continue;
            if ($q['search'] !== '' && stripos('#' . $e['order']->get_order_number() . ' ' . $e['who'], $q['search']) === false) continue;
            $rows[] = $e;
        }
        usort($rows, static fn($x, $y) => [$x['day'] ?: '9999', (int) in_array($x['status'], ['done', 'noshow'], true), $x['time'], $x['key']] <=> [$y['day'] ?: '9999', (int) in_array($y['status'], ['done', 'noshow'], true), $y['time'], $y['key']]);
        return ['total' => count($rows), 'items' => array_map('ap2_ag_row', array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page']))];
    },
    'fields' => [],
    'get' => static function (string $id): array|WP_Error {
        foreach (ap2_ag_events() as $e) if ($e['key'] === $id) {
            $r = ap2_ag_row($e); $o = $e['order'];
            return ['_title' => $r['type'] . ' · pedido ' . $r['order'], '_status' => $e['kind'] . ':' . $e['status'],
                '_links' => [['label' => 'Abrir pedido', 'screen' => 'pedidos', 'id' => (string) $o->get_id()]] + ($e['kind'] === 'own' ? [1 => ['label' => 'Abrir entrega', 'screen' => 'entregas-loja', 'id' => (string) $o->get_id()]] : []),
                '_panels' => array_values(array_filter([['type' => 'stats', 'items' => [['label' => 'Dia', 'value' => $r['day']], ['label' => 'Hora', 'value' => $r['time']], ['label' => 'Responsável', 'value' => $r['who']], ['label' => 'Situação', 'value' => $r['status']]]],
                    $e['kind'] === 'own' ? DeliveryPrefs::panel($o) : null, Tracking::panel($o)]))];
        }
        return archpanel2_error('Compromisso não encontrado.', 404);
    },
    'actions' => ['reagendar' => ['label' => 'Reagendar', 'visible' => static fn($v) => Modules::enabled('agenda') && str_ends_with((string) $v['_status'], ':pending'),
        'fields' => static fn() => [['key' => 'day', 'label' => 'Novo dia', 'type' => 'date', 'required' => true], ['key' => 'slot', 'label' => 'Horário (retirada, HH:MM)', 'type' => 'text', 'max' => 5], ['key' => 'note', 'label' => 'Motivo', 'type' => 'text', 'max' => 200], ['key' => 'notify', 'label' => 'Avisar o cliente por e-mail', 'type' => 'boolean']],
        'run' => static function (string $id, array $d) {
            if (!Modules::enabled('agenda')) return archpanel2_error('A agenda está desativada em Módulos e recursos.', 409);
            if (!preg_match('/^([pd])-(\d+)$/', $id, $m)) return archpanel2_error('Compromisso inválido.', 404);
            $o = wc_get_order((int) $m[2]); if (!$o) return archpanel2_error('Pedido não encontrado.', 404);
            $mode = Tracking::mode($o);
            if ($m[1] === 'p') return $mode === 'pickup' ? Pickup::move($o, (string) $d['day'], (string) ($d['slot'] ?? ''), get_current_user_id(), (string) ($d['note'] ?? ''), !empty($d['notify'])) : archpanel2_error('Compromisso não é uma retirada.', 404);
            if ($mode !== 'own') return archpanel2_error('Compromisso não é entrega da loja.', 404);
            if ($d['day'] < wp_date('Y-m-d')) return archpanel2_error('O dia não pode estar no passado.', 422, ['day' => 'Data passada.']);
            if (in_array(ap2_deliv_stage($o), ['delivered', 'cancelled'], true)) return archpanel2_error('Esta entrega já foi encerrada.', 409);
            $old = (string) $o->get_meta(AP2_DELIV_DATE, true, 'edit'); $o->update_meta_data(AP2_DELIV_DATE, (string) $d['day']); $o->save_meta_data();
            $txt = ($old ? 'De ' . wp_date('d/m/Y', \ArchGTi\Panel2\Pickup::ts($old, "12:00")) . ' para ' : 'Para ') . wp_date('d/m/Y', \ArchGTi\Panel2\Pickup::ts($d['day'], "12:00")) . (!empty($d['note']) ? '. ' . $d['note'] : '');
            $o->add_order_note('Entrega reagendada: ' . $txt, 0, true);
            $e = Tracking::add($o, 'rescheduled', 'store', get_current_user_id(), $txt, '', null, !empty($d['notify']));
            return is_wp_error($e) ? $e : true;
        }]],
]);

/** "Minha agenda" (Visão geral): eventos de um mês. Gestor/vendedor veem todos; entregador só as próprias entregas. Sem dados financeiros nem de contato. */
/** Só bairro e cidade: o suficiente para o lojista se situar, sem endereço completo, telefone ou e-mail. */
function ap2_agenda_place(WC_Order $o): string { return implode(' · ', array_filter([$o->get_shipping_address_2() ?: '', $o->get_shipping_city() ?: $o->get_billing_city()])); }
function ap2_agenda_month(WP_REST_Request $r) {
    if (!(current_user_can('archpanel_access') && (current_user_can('edit_shop_orders') || current_user_can('ap2_driver')))) return archpanel2_error('Acesso negado.', 403);
    $month = (string) $r->get_param('month'); if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) $month = wp_date('Y-m');
    $a = $month . '-01'; $b = wp_date('Y-m-t', Pickup::ts($a, '12:00')); $mine = !current_user_can('edit_shop_orders'); $items = []; $queue = 0;
    if ($mine) {
        foreach (ap2_mine_orders() as $o) {
            $d = (string) $o->get_meta(AP2_DELIV_DATE, true, 'edit'); $st = ap2_deliv_stage($o); if ($st === 'cancelled') continue;
            if ($d === '') { if ($st !== 'delivered') $queue++; continue; }
            if ($d < $a || $d > $b) continue;
            $items[] = ['day' => $d, 'time' => '', 'type' => 'Entrega da loja', 'kind' => 'own', 'order' => '#' . $o->get_order_number(), 'who' => '—', 'status' => $st === 'delivered' ? '✓ Concluída' : 'Aguardando', 'done' => $st === 'delivered', 'place' => ap2_agenda_place($o), 'screen' => 'minhas-entregas', 'id' => (string) $o->get_id()];
        }
    } elseif (Modules::enabled('agenda')) {
        foreach (ap2_ag_events() as $e) {
            if ($e['day'] === '') { if ($e['status'] !== 'done') $queue++; continue; }
            if ($e['day'] < $a || $e['day'] > $b) continue;
            $r2 = ap2_ag_row($e);
            $items[] = ['day' => $e['day'], 'time' => $e['time'], 'type' => $r2['type'], 'kind' => $e['kind'], 'order' => $r2['order'], 'who' => $e['who'], 'status' => $r2['status'], 'done' => in_array($e['status'], ['done', 'noshow'], true), 'place' => ap2_agenda_place($e['order']), 'screen' => 'agenda', 'id' => $e['key']];
        }
    }
    usort($items, static fn($x, $y) => [$x['day'], $x['time']] <=> [$y['day'], $y['time']]);
    return ['month' => $month, 'today' => wp_date('Y-m-d'), 'items' => $items, 'queue' => $queue, 'queue_screen' => $mine ? 'minhas-entregas' : 'agenda'];
}
