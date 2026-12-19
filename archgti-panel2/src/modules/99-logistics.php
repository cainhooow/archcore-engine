<?php
/** MUNDO-207/208/209/214: rota assistida, atrasos/reagendamento, indicadores e saúde operacional. Vivem no workspace "Entregas e retirada"; sem dados inventados. */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Tracking;
use ArchGTi\Panel2\Modules;

/** Atrasada = tem dia combinado já passado e ainda não foi encerrada. */
function ap2_deliv_late(WC_Order $o): bool {
    $d = (string) $o->get_meta(AP2_DELIV_DATE, true, 'edit');
    return $d !== '' && $d < wp_date('Y-m-d') && !in_array(ap2_deliv_stage($o), ['delivered', 'cancelled'], true);
}
const AP2_RESCHEDULE_REASONS = ['cliente' => 'Pedido do cliente', 'ausente' => 'Destinatário ausente', 'rota' => 'Reorganização da rota', 'clima' => 'Clima ou trânsito', 'veiculo' => 'Problema no veículo', 'estoque' => 'Separação atrasada'];

const AP2_WINDOWS = ['' => 'Sem janela', 'manha' => 'Manhã', 'tarde' => 'Tarde', 'noite' => 'Noite'];
/** MUNDO-207: paradas abertas de um motorista/dia. Ordem: manual (posição salva) → janela confirmada → CEP (heurística de apoio). */
function ap2_route_stops(int $driver, string $day, bool $done = false): array {
    $stops = [];
    foreach (ap2_deliv_orders() as $x) {
        if ((int) $x->get_meta(AP2_DELIV_DRIVER, true, 'edit') !== $driver || (string) $x->get_meta(AP2_DELIV_DATE, true, 'edit') !== $day) continue;
        $st = ap2_deliv_stage($x); if ($st === 'cancelled' || ($st === 'delivered') !== $done) continue;
        $stops[] = $x;
    }
    $rank = array_flip(array_keys(AP2_WINDOWS)); $zip = static fn(WC_Order $x) => preg_replace('/\D/', '', $x->get_shipping_postcode());
    usort($stops, static function (WC_Order $a, WC_Order $b) use ($rank, $zip) {
        $sa = (int) $a->get_meta('_ag_route_seq', true, 'edit'); $sb = (int) $b->get_meta('_ag_route_seq', true, 'edit');
        $wa = $rank[(string) $a->get_meta('_ag_deliv_window', true, 'edit')] ?? 0; $wb = $rank[(string) $b->get_meta('_ag_deliv_window', true, 'edit')] ?? 0;
        return [$sa ?: PHP_INT_MAX, $wa ?: PHP_INT_MAX, $zip($a), $a->get_id()] <=> [$sb ?: PHP_INT_MAX, $wb ?: PHP_INT_MAX, $zip($b), $b->get_id()];
    });
    return $stops;
}
function ap2_route_origin(): string {
    $a = implode(', ', array_filter([get_option('woocommerce_store_address'), get_option('woocommerce_store_address_2'), get_option('woocommerce_store_city'), get_option('woocommerce_store_postcode'), 'Brasil']));
    return trim(get_option('woocommerce_store_address', '')) !== '' && trim(get_option('woocommerce_store_postcode', '')) !== '' ? $a : '';
}
function ap2_route_panel(WC_Order $o): ?array {
    $driver = (int) $o->get_meta(AP2_DELIV_DRIVER, true, 'edit'); $day = (string) $o->get_meta(AP2_DELIV_DATE, true, 'edit');
    if (!$driver || $day === '') return null;
    $stops = ap2_route_stops($driver, $day); $done = ap2_route_stops($driver, $day, true);
    if (!$stops && !$done) return null;
    $addr = static fn(WC_Order $x) => implode(', ', array_filter([$x->get_shipping_address_1(), $x->get_shipping_address_2(), $x->get_shipping_city(), $x->get_shipping_state(), $x->get_shipping_postcode(), 'Brasil']));
    $manual = count(array_filter($stops, static fn($x) => (int) $x->get_meta('_ag_route_seq', true, 'edit') > 0));
    $rows = []; foreach ($stops as $i => $x) {
        $p = $x->get_meta(\ArchGTi\Panel2\DeliveryPrefs::META, true, 'edit'); $pref = is_array($p) ? trim((\ArchGTi\Panel2\DeliveryPrefs::SLOTS[$p['slot'] ?? ''] ?? '') . ' ' . ($p['note'] ?? '')) : '';
        $rows[] = ['cells' => [(string) ($i + 1), '#' . $x->get_order_number(), trim($x->get_shipping_address_2() . ' ' . $x->get_shipping_city()) ?: '—', AP2_WINDOWS[(string) $x->get_meta('_ag_deliv_window', true, 'edit')] ?? '—', $pref !== '' ? $pref . ' (pedido, não garantia)' : '—'], 'to' => 'entregas-loja/' . $x->get_id()];
    }
    $origin = ap2_route_origin(); $url = '';
    if ($stops) { $last = $stops[count($stops) - 1]; $way = array_slice(array_map($addr, array_slice($stops, 0, -1)), 0, 9);
        $url = 'https://www.google.com/maps/dir/?api=1&travelmode=driving' . ($origin ? '&origin=' . rawurlencode($origin) : '') . '&destination=' . rawurlencode($addr($last)) . ($way ? '&waypoints=' . rawurlencode(implode('|', $way)) : ''); }
    $doneRows = array_map(static function (WC_Order $x) { $ts = 0; foreach (\ArchGTi\Panel2\Tracking::events($x) as $e) if ($e['type'] === 'delivered') $ts = $e['ts']; return ['cells' => ['#' . $x->get_order_number(), $ts ? wp_date('H:i', $ts) : '—'], 'to' => 'entregas-loja/' . $x->get_id()]; }, $done);
    return ['type' => 'table', 'title' => 'Rota do dia ' . wp_date('d/m', \ArchGTi\Panel2\Pickup::ts($day, '12:00')) . ' · planejada: ' . count($stops) . ' · concluídas: ' . count($done), 'columns' => ['Parada', 'Pedido', 'Bairro / cidade', 'Janela', 'Preferência'], 'rows' => $rows, 'empty' => 'Sem paradas abertas.', 'url' => $url,
        'done' => $doneRows,
        'note' => ($manual ? 'Ordem definida por você' . ($manual < count($stops) ? ' (paradas sem posição seguem janela e CEP)' : '') : 'Ordem sugerida por janela confirmada e CEP: é uma aproximação, não uma rota otimizada')
            . '. Origem: ' . ($origin ? 'endereço da loja (WooCommerce)' : 'não informada (cadastre o endereço da loja)') . '. Previsão de chegada não é calculada: nenhum serviço de rotas está integrado (Delirevey, Melhor Envio e o Core não oferecem roteirização).'
            . ($doneRows ? ' Concluídas: ' . implode('; ', array_map(static fn($r) => $r['cells'][0] . ' às ' . $r['cells'][1], $doneRows)) . '.' : '')];
}
function ap2_route_move(WC_Order $o, int $pos): bool|WP_Error {
    $driver = (int) $o->get_meta(AP2_DELIV_DRIVER, true, 'edit'); $day = (string) $o->get_meta(AP2_DELIV_DATE, true, 'edit');
    if (!$driver || $day === '') return archpanel2_error('Atribua motorista e dia antes de ordenar a rota.', 409);
    $stops = array_values(array_filter(ap2_route_stops($driver, $day), static fn($x) => $x->get_id() !== $o->get_id()));
    $pos = max(1, min(count($stops) + 1, $pos)); array_splice($stops, $pos - 1, 0, [$o]);
    foreach ($stops as $i => $x) { $x->update_meta_data('_ag_route_seq', $i + 1); $x->save_meta_data(); }
    return true;
}

/** MUNDO-209: inteligência logística. Uma linha por pedido (entrega da loja, retirada ou transportadora) a partir dos eventos reais; o que não existe fica "indisponível", nunca estimado. */
const AP2_WIN_HOURS = ['manha' => [5, 12], 'tarde' => [12, 18], 'noite' => [18, 24]];
function ap2_log_max(): int { return max(1, (int) apply_filters('ap2_log_max_orders', 3000)); }
function ap2_log_state(?array $set = null): array { static $s = ['truncated' => false, 'orders' => 0, 'max' => 3000]; if ($set !== null) $s = $set; return $s; }
function ap2_log_rows(array $f): array {
    $days = in_array($f['periodo'] ?? '', ['7', '30', '60', '90'], true) ? (int) $f['periodo'] : 30; $from = time() - $days * DAY_IN_SECONDS; $mode = (string) ($f['modo'] ?? '');
    // Leitura em lotes de objetos (o WooCommerce carrega metadados em bloco); teto explícito e sinalizado, nunca silencioso.
    $orders = []; $truncated = false; $stat = ['processing', 'on-hold', 'completed']; $max = ap2_log_max(); $size = min(100, $max);
    for ($pg = 1; $pg <= (int) ceil($max / $size); $pg++) {
        $b = wc_get_orders(['type' => 'shop_order', 'limit' => $size, 'paged' => $pg, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'objects', 'status' => $stat, 'date_created' => '>' . $from]);
        $orders = array_merge($orders, $b); if (count($b) < $size) break; if ($pg === (int) ceil($max / $size)) $truncated = count(wc_get_orders(['type' => 'shop_order', 'limit' => 1, 'offset' => $max, 'return' => 'ids', 'status' => $stat, 'date_created' => '>' . $from])) > 0;
    }
    ap2_log_state(['truncated' => $truncated, 'orders' => count($orders), 'max' => $max]);
    $startEv = ['own' => 'out_for_delivery', 'pickup' => 'pickup_ready', 'carrier' => 'shipped']; $endEv = ['own' => 'delivered', 'pickup' => 'picked_up', 'carrier' => 'delivered']; $rows = [];
    foreach ($orders as $o) {
        if (!$o instanceof WC_Order) continue; $id = $o->get_id(); $m = Tracking::mode($o); if ($mode !== '' && $m !== $mode) continue;
        $ev = Tracking::events($o); $t = [];
        foreach ($ev as $e) { $t[$e['type']] ??= $e['ts']; if ($e['type'] === $endEv[$m]) $t['_end'] = $e['ts']; }
        $created = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0; $start = $t[$startEv[$m]] ?? ($m === 'carrier' ? ($t['in_transit'] ?? null) : null); $end = $t['_end'] ?? null;
        $planned = $m === 'own' ? (string) $o->get_meta(AP2_DELIV_DATE, true, 'edit') : ''; $win = $m === 'own' ? (string) $o->get_meta('_ag_deliv_window', true, 'edit') : '';
        $punct = null; // só com janela confirmada e entrega concluída
        if ($end && $win !== '' && isset(AP2_WIN_HOURS[$win])) { $h = (int) wp_date('G', $end); $punct = wp_date('Y-m-d', $end) === $planned && $h >= AP2_WIN_HOURS[$win][0] && $h < AP2_WIN_HOURS[$win][1]; }
        $late = $planned !== '' && ($end ? wp_date('Y-m-d', $end) > $planned : $planned < wp_date('Y-m-d') && !in_array(Tracking::current($ev)['type'] ?? '', ['cancelled'], true));
        $inc = \ArchGTi\Panel2\Incidents::all($o); $costs = $o->get_meta('_ag_log_costs', true, 'edit'); $costs = is_array($costs) ? $costs : [];
        $driver = $m === 'own' ? ap2_deliv_driver_name($o) : '—';
        if (!empty($f['driver']) && (string) $o->get_meta(AP2_DELIV_DRIVER, true, 'edit') !== (string) $f['driver']) continue;
        $rows[] = ['id' => $id, 'num' => $o->get_order_number(), 'mode' => $m, 'driver' => $driver, 'created' => $created, 'prep' => $start && $created ? $start - $created : null, 'trip' => $start && $end ? $end - $start : null, 'done' => (bool) $end,
            'attempts' => count(array_filter($ev, static fn($e) => $e['type'] === 'attempt_failed')), 'resched' => count(array_filter($ev, static fn($e) => $e['type'] === 'rescheduled')), 'late' => $late, 'punct' => $punct, 'win' => $win,
            'inc' => count($inc), 'cost' => $costs ? array_sum(array_column($costs, 'amount')) : null, 'incs' => $inc];
    }
    return $rows;
}
function ap2_log_hours(array $v): string { $v = array_filter($v, static fn($x) => $x !== null); return $v ? number_format(array_sum($v) / count($v) / 3600, 1, ',', '') . ' h (' . count($v) . ')' : 'indisponível'; }
function ap2_log_capacity(): array {
    $pc = (int) get_option(\ArchGTi\Panel2\Pickup::OPT_CAP, 0); $dc = (int) get_option(\ArchGTi\Panel2\Incidents::OPT_DCAP, 0); $out = [];
    if ($pc > 0) { $tot = 0; $used = 0; $av = \ArchGTi\Panel2\Pickup::available(); $um = $av ? \ArchGTi\Panel2\Pickup::usedMap((string) array_key_first($av), (string) array_key_last($av)) : []; foreach ($av as $d => $sl) { $cd = \ArchGTi\Panel2\Pickup::capacity($d); foreach ($sl as $x) { $tot += $cd; $used += $um[$d . '|' . $x] ?? 0; } } $out[] = ['Retirada (faixas livres nos próximos dias)', $tot ? round($used * 100 / $tot) . '% ocupada (' . $used . '/' . $tot . ')' : 'sem faixas abertas']; }
    else $out[] = ['Retirada', 'indisponível: capacidade por faixa não informada'];
    if ($dc > 0) { $u = 0; $span = 7; $today = new DateTimeImmutable('today', wp_timezone()); for ($i = 0; $i < $span; $i++) $u += \ArchGTi\Panel2\Incidents::dayUsed($today->modify("+$i day")->format('Y-m-d')); $out[] = ['Entrega da loja (próximos 7 dias)', $u . ' entrega(s) para ' . ($span * $dc) . ' vaga(s)']; }
    else $out[] = ['Entrega da loja', 'indisponível: capacidade diária não informada'];
    return $out;
}
function ap2_logistics_blocks(array $p): array {
    $rows = ap2_log_rows($p); $by = []; foreach ($rows as $r) { $by[$r['mode']][] = $r; }
    $pct = static fn($a, $b) => $b ? round($a * 100 / $b) . '%' : 'indisponível';
    $seg = []; foreach (Tracking::MODES as $k => $label) { $g = $by[$k] ?? []; if (!$g) { $seg[] = ['cells' => [$label, '0', '—', '—', '—', '—']]; continue; }
        $seg[] = ['cells' => [$label, (string) count($g), $pct(count(array_filter($g, static fn($r) => $r['done'])), count($g)), ap2_log_hours(array_column($g, 'prep')), ap2_log_hours(array_column($g, 'trip')), (string) array_sum(array_column($g, 'attempts'))]]; }
    $own = $by['own'] ?? []; $withWin = array_filter($own, static fn($r) => $r['punct'] !== null); $onTime = count(array_filter($withWin, static fn($r) => $r['punct']));
    $costs = array_filter(array_column($rows, 'cost'), static fn($x) => $x !== null); $cats = []; foreach ($rows as $r) foreach ($r['incs'] as $i) $cats[Incidents_label($i['cat'])] = ($cats[Incidents_label($i['cat'])] ?? 0) + 1;
    $drv = []; foreach ($own as $r) { $drv[$r['driver']]['t'] = ($drv[$r['driver']]['t'] ?? 0) + 1; $drv[$r['driver']]['d'] = ($drv[$r['driver']]['d'] ?? 0) + (int) $r['done']; $drv[$r['driver']]['f'] = ($drv[$r['driver']]['f'] ?? 0) + $r['attempts']; $drv[$r['driver']]['l'] = ($drv[$r['driver']]['l'] ?? 0) + (int) $r['late']; }
    $dr = []; foreach ($drv as $n => $v) $dr[] = ['cells' => [$n, (string) $v['t'], (string) $v['d'], (string) $v['f'], (string) $v['l']]];
    $latest = array_slice(array_values(array_filter($rows, static fn($r) => $r['late'] || $r['attempts'] || $r['inc'])), 0, 30);
    return [
        ['type' => 'stats', 'note' => 'Período e modalidade escolhidos nos filtros. Valores vêm de eventos registrados; "indisponível" = não há dado para calcular, nunca zero fingido.' . (ap2_log_state()['truncated'] ? ' ATENÇÃO: o período tem mais de ' . ap2_log_state()['max'] . ' pedidos; só os mais recentes entraram. Reduza o período.' : ''), 'items' => [
            ['label' => 'Pedidos analisados', 'value' => (string) count($rows)], ['label' => 'Atrasados (entrega da loja)', 'value' => (string) count(array_filter($own, static fn($r) => $r['late'])), 'to' => 'entregas-loja?when=late'],
            ['label' => 'Pontualidade na janela', 'value' => $withWin ? $pct($onTime, count($withWin)) : 'indisponível', 'note' => $withWin ? count($withWin) . ' entrega(s) com janela confirmada' : 'sem janela confirmada concluída'],
            ['label' => 'Ocorrências', 'value' => (string) array_sum(array_column($rows, 'inc')), 'to' => 'ocorrencias'], ['label' => 'Reagendamentos', 'value' => (string) array_sum(array_column($rows, 'resched'))],
            ['label' => 'Custo registrado', 'value' => $costs ? 'R$ ' . number_format(array_sum($costs), 2, ',', '.') : 'indisponível', 'note' => $costs ? count($costs) . ' pedido(s) com custo' : 'nenhum custo registrado']]],
        ['type' => 'table', 'title' => 'Por modalidade', 'columns' => ['Modalidade', 'Pedidos', 'Concluídos', 'Preparo (média)', 'Trajeto/espera (média)', 'Tentativas frustradas'], 'rows' => $seg, 'empty' => ''],
        ['type' => 'table', 'title' => 'Entrega da loja por motorista', 'columns' => ['Motorista', 'Entregas', 'Concluídas', 'Frustradas', 'Atrasadas'], 'rows' => $dr, 'empty' => 'Sem entregas da loja no período.'],
        ['type' => 'table', 'title' => 'Ocorrências por categoria', 'columns' => ['Categoria', 'Quantidade'], 'rows' => array_map(static fn($k, $v) => ['cells' => [$k, (string) $v]], array_keys($cats), $cats), 'empty' => 'Nenhuma ocorrência registrada no período.'],
        ['type' => 'table', 'title' => 'Capacidade', 'columns' => ['Recurso', 'Situação'], 'rows' => array_map(static fn($r) => ['cells' => $r], ap2_log_capacity()), 'empty' => ''],
        ['type' => 'table', 'title' => 'Pedidos com atraso, tentativa ou ocorrência (até 30)', 'columns' => ['Pedido', 'Modalidade', 'Atraso', 'Tentativas', 'Ocorrências'], 'rows' => array_map(static fn($r) => ['cells' => ['#' . $r['num'], Tracking::MODES[$r['mode']], $r['late'] ? 'Sim' : '—', (string) $r['attempts'], (string) $r['inc']], 'to' => ($r['mode'] === 'own' ? 'entregas-loja/' : 'pedidos/') . $r['id']], $latest), 'empty' => 'Nenhum no período.'],
    ];
}
function Incidents_label(string $c): string { return \ArchGTi\Panel2\Incidents::CATS[$c] ?? $c; }
archpanel2_view(['id' => 'indicadores-entregas', 'label' => 'Indicadores logísticos', 'module' => 'Entrega', 'icon' => 'chart', 'order' => 45, 'cap' => 'manage_woocommerce',
    'help' => 'Entrega da loja, retirada e transportadoras separadas, com tempos reais, pontualidade, capacidade e custos registrados.',
    'filters' => static fn() => [['key' => 'periodo', 'label' => 'Período (dias)', 'options' => archpanel2_options(['7' => '7', '30' => '30', '60' => '60', '90' => '90'])], ['key' => 'modo', 'label' => 'Modalidade', 'options' => archpanel2_options(Tracking::MODES)], ['key' => 'driver', 'label' => 'Motorista', 'options' => archpanel2_options(ap2_deliv_drivers())]],
    'blocks' => 'ap2_logistics_blocks',
    'actions' => static fn() => ['exportar' => ['label' => 'Exportar CSV', 'cap' => 'manage_woocommerce', 'fields' => [['key' => 'periodo', 'label' => 'Período (dias)', 'type' => 'select', 'options' => archpanel2_options(['7' => '7', '30' => '30', '60' => '60', '90' => '90'])], ['key' => 'modo', 'label' => 'Modalidade', 'type' => 'select', 'options' => archpanel2_options(['' => 'Todas'] + Tracking::MODES)]],
        'run' => static function ($d) {
            $esc = static fn($v) => '"' . str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v) . '"'; $h = static fn($s) => $s === null ? '' : round($s / 3600, 2);
            $out = "pedido,modalidade,motorista,concluido,preparo_h,trajeto_h,tentativas,reagendamentos,atrasado,pontual_na_janela,ocorrencias,custo\n";
            foreach (ap2_log_rows($d) as $r) $out .= implode(',', [$esc('#' . $r['num']), $esc(Tracking::MODES[$r['mode']]), $esc($r['driver']), $r['done'] ? 'sim' : 'nao', $h($r['prep']), $h($r['trip']), $r['attempts'], $r['resched'], $r['late'] ? 'sim' : 'nao', $r['punct'] === null ? 'n/d' : ($r['punct'] ? 'sim' : 'nao'), $r['inc'], $r['cost'] === null ? '' : number_format($r['cost'], 2, '.', '')]) . "\n";
            return ['message' => 'Exportação gerada.', 'download' => ['name' => 'logistica-' . gmdate('Ymd') . '.csv', 'mime' => 'text/csv', 'base64' => base64_encode("\xEF\xBB\xBF" . $out)]];
        }]]]);

/** MUNDO-214: saúde operacional da loja inteira, a partir do retrato do agendador (ArchGTi\Panel2\Health). */
function ap2_health_blocks(array $p): array {
    $snap = \ArchGTi\Panel2\Health::snapshot(); $chk = $snap['checks'] ?? []; $rows = []; $att = 0; $order = ['fail' => 0, 'warn' => 1, 'unknown' => 2, 'ok' => 3];
    foreach (\ArchGTi\Panel2\Health::META as $id => $m) {
        $c = $chk[$id] ?? ['state' => 'unknown', 'evidence' => 'Ainda não verificado. Use "Verificar agora".', 'ts' => 0];
        if (in_array($c['state'], ['warn', 'fail'], true)) $att++;
        $rows[] = [$order[$c['state']], ['cells' => [$m[1] . ' — ' . \ArchGTi\Panel2\Health::STATES[$c['state']], $c['evidence'] . ($c['ts'] ? ' Verificado ' . wp_date('d/m H:i', $c['ts']) . ($c['state'] !== 'ok' && !empty($c['since']) ? ', desde ' . wp_date('d/m H:i', $c['since']) : '') . '.' : '')
            . ($c['state'] === 'ok' ? '' : ' Impacto: ' . $m[2] . ' Ação: ' . $m[3])], 'to' => $m[4]]];
    }
    usort($rows, static fn($a, $b) => $a[0] <=> $b[0]);
    return [['type' => 'stats', 'items' => [['label' => 'Pontos de atenção', 'value' => (string) $att], ['label' => 'Verificações', 'value' => (string) count($rows)], ['label' => 'Última rodada', 'value' => !empty($snap['ts']) ? wp_date('d/m H:i', $snap['ts']) : 'nunca']],
        'note' => 'Verificações automáticas a cada 15 minutos, com tempo limitado e sem testes de cobrança. "Não verificável" significa que não há como medir daqui, não que está bem.'],
        ['type' => 'table', 'title' => 'Situação', 'columns' => ['Item', 'Detalhe'], 'rows' => array_column($rows, 1), 'empty' => ''],
        ['type' => 'table', 'title' => 'Histórico', 'columns' => ['Quando', 'Mudança'], 'empty' => 'Nenhuma mudança registrada.', 'rows' => array_map(static fn($h) => ['cells' => [wp_date('d/m H:i', $h['ts']), (\ArchGTi\Panel2\Health::META[$h['id']][1] ?? $h['id']) . ' — ' . \ArchGTi\Panel2\Health::STATES[$h['state']] . '. ' . $h['ev']]], array_slice(\ArchGTi\Panel2\Health::history(), 0, 15))]];
}
archpanel2_view(['id' => 'saude-operacional', 'label' => 'Saúde operacional', 'module' => 'Sistema', 'icon' => 'pulse', 'order' => 40, 'cap' => 'manage_woocommerce',
    'help' => 'O que impede a loja de vender e entregar bem agora: vitrine, pagamento, frete, e-mails, catálogo, módulos e monitoramento.', 'blocks' => 'ap2_health_blocks',
    'actions' => static fn() => ['verificar' => ['label' => 'Verificar agora', 'cap' => 'manage_woocommerce', 'run' => static function ($d) {
        if (get_transient('ap2_health_busy')) return archpanel2_error('Uma verificação acabou de rodar. Aguarde um minuto.', 429);
        set_transient('ap2_health_busy', 1, 60); \ArchGTi\Panel2\Health::run(); return ['message' => 'Verificação concluída.'];
    }]]]);
