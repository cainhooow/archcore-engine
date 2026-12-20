<?php
/** Vitrine: produtos escolhidos pela loja e campanha agendada. A exibição é do ArchCore (fonte "Escolhidos pela loja"). */
defined('ABSPATH') || exit;
if (!function_exists('WC') || !method_exists('ArchGTi\\MundoM\\Core\\Layout\\Commerce', 'curated')) return;

/** Página inicial em cache: limpa ao salvar e nas viradas da campanha. */
add_action('archpanel2_vitrine_refresh', static function () { do_action('litespeed_purge_all'); });
add_action('archpanel2_vitrine_collection', static function () { do_action('litespeed_purge_all'); });

/** Produtos escolhidos que a loja não exibe agora (esgotados, ocultos ou removidos). */
function archpanel2_vitrine_warnings(array $ids): string {
    $out = [];
    foreach (array_unique(array_map('intval', $ids)) as $id) {
        $p = wc_get_product($id);
        if (!$p) $out[] = "#$id (removido)";
        elseif ($p->get_status() !== 'publish' || !in_array($p->get_catalog_visibility(), ['visible', 'catalog'], true)) $out[] = $p->get_name() . ' (oculto)';
        elseif (!$p->is_in_stock()) $out[] = $p->get_name() . ' (esgotado)';
    }
    return $out ? implode(', ', $out) : 'Todos os produtos escolhidos estão à venda.';
}

/** O que a loja mostraria agora para a coleção, mesmo em rascunho (mesma seleção usada pelo ArchCore). */
function archpanel2_vitrine_preview(array $c): string {
    $commerce = 'ArchGTi\\MundoM\\Core\\Layout\\Commerce';
    if (!method_exists($commerce, 'picked')) return '';
    $campaign = $c['campaign'] ?? [];
    $window = empty($campaign['products']) ? null : \ArchGTi\MundoM\Core\Layout\Collections::window($campaign, time());
    $on = $window && $window[0] <= time();
    $found = $commerce::picked($on ? $campaign['products'] : $c['products'], ['status' => 'publish', 'limit' => 12, 'stock_status' => 'instock', 'visibility' => 'catalog', 'return' => 'objects'], (string) ($c['fill'] ?? ''));
    return (empty($c['draft']) ? '' : 'Rascunho (não aparece na loja). ') . ($found ? implode(', ', array_map(static fn($p) => wp_strip_all_tags($p->get_name()), $found)) : 'Nenhum produto disponível: o grupo não aparece.');
}

/** Só quando o Core instalado já oferece coleções (contrato archcore/v1/collections). */
$archpanel2_collections = 'ArchGTi\\MundoM\\Core\\Layout\\Collections';
$archpanel2_has_collections = method_exists($archpanel2_collections, 'replace');

/** Próximas viradas das campanhas (hora da loja). @return array<int,array{0:int,1:string,2:string}> instante, grupo, o que acontece */
function archpanel2_vitrine_calendar(int $from, int $to): array {
    $class = 'ArchGTi\\MundoM\\Core\\Layout\\Collections';
    if (!method_exists($class, 'window')) return [];
    $out = [];
    foreach ($class::all() as $c) {
        $title = $c['title'] . (empty($c['draft']) ? '' : ' (rascunho)');
        foreach (['from' => 'Começa a aparecer', 'until' => 'Sai da loja'] as $key => $what) {
            $at = empty($c[$key]) ? false : date_create_immutable($c[$key], wp_timezone());
            if ($at && $at->getTimestamp() >= $from && $at->getTimestamp() <= $to) $out[] = [$at->getTimestamp(), $title, $what];
        }
        if (empty($c['campaign']['products'])) continue;
        for ($cursor = $from, $i = 0; $i < 60; $i++) {
            $w = $class::window($c['campaign'], $cursor);
            if (!$w || $w[0] > $to) break;
            if ($w[0] >= $from) $out[] = [$w[0], $title, 'Entra a seleção agendada'];
            if ($w[1] && $w[1] <= $to) $out[] = [$w[1], $title, 'Volta à seleção normal'];
            if (!$w[1] || empty($c['campaign']['repeat'])) break;
            $cursor = $w[1] + 1;
        }
    }
    usort($out, static fn($a, $b) => $a[0] <=> $b[0]);
    return $out;
}

/** Agenda a próxima limpeza de cache de cada coleção; chamada ao salvar e depois de cada virada (repetições). */
function archpanel2_vitrine_schedule(): void {
    wp_unschedule_hook('archpanel2_vitrine_collection');
    $class = 'ArchGTi\\MundoM\\Core\\Layout\\Collections';
    if (!method_exists($class, 'window')) return;
    foreach ($class::all() as $c) {
        $w = empty($c['campaign']) ? null : $class::window($c['campaign'], time());
        $edges = $w ? ['start' => $w[0], 'end' => $w[1]] : [];
        foreach (['from', 'until'] as $key) if (!empty($c[$key]) && ($d = date_create_immutable($c[$key], wp_timezone()))) $edges[$key] = $d->getTimestamp();
        foreach ($edges as $edge => $at) if ($at > time()) wp_schedule_single_event($at, 'archpanel2_vitrine_collection', [$c['slug'], $edge]);
    }
}
add_action('archpanel2_vitrine_collection', static function () { archpanel2_vitrine_schedule(); }, 20);

if (method_exists('ArchGTi\\MundoM\\Core\\Layout\\Collections', 'window')) archpanel2_view(['id' => 'calendario-vitrine', 'label' => 'Calendário da vitrine', 'module' => 'Marketing', 'icon' => 'clock', 'order' => 6, 'cap' => 'manage_woocommerce',
    'help' => 'Quando cada grupo de produtos troca na loja, nos próximos 90 dias (horário da loja).',
    'blocks' => static fn() => [['type' => 'table', 'title' => 'Próximos 90 dias', 'columns' => ['Quando', 'Grupo', 'O que acontece'], 'export' => true, 'empty' => 'Nenhuma campanha agendada. Agende na tela Vitrine.',
        'rows' => array_map(static fn($e) => ['cells' => [wp_date('d/m/Y H:i', $e[0]), $e[1], $e[2]]], archpanel2_vitrine_calendar(time(), time() + 90 * DAY_IN_SECONDS))]],
]);

archpanel2_settings(['id' => 'vitrine', 'label' => 'Vitrine', 'module' => 'Marketing', 'icon' => 'box', 'order' => 5, 'cap' => 'manage_woocommerce',
    'help' => 'Escolha, na ordem, os produtos das vitrines com a fonte “Escolhidos pela loja”. Esgotados e ocultos não aparecem.',
    'fields' => static fn() => array_merge([
        ['key' => 'warnings', 'label' => 'Disponibilidade', 'type' => 'readonly', 'section' => 'Seleção atual'],
        ['key' => 'products', 'label' => 'Produtos escolhidos', 'type' => 'lookup', 'source' => 'products', 'multiple' => true, 'sortable' => true, 'section' => 'Seleção atual'],
        ['key' => 'scheduled', 'label' => 'Produtos da campanha', 'type' => 'lookup', 'source' => 'products', 'multiple' => true, 'sortable' => true, 'section' => 'Campanha agendada', 'help' => 'Substitui a seleção atual somente no período abaixo.'],
        ['key' => 'start', 'label' => 'Começa em', 'type' => 'datetime', 'section' => 'Campanha agendada'],
        ['key' => 'end', 'label' => 'Termina em (vazio = sem fim)', 'type' => 'datetime', 'section' => 'Campanha agendada'],
    ], !$archpanel2_has_collections ? [] : [
        ['key' => 'collections', 'label' => 'Coleção', 'type' => 'repeater', 'sortable' => true, 'section' => 'Coleções e looks', 'help' => 'Grupos com nome, como “Look da semana”. No Studio, escolha a origem “Escolhidos pela loja” e depois a coleção.', 'fields' => [
            ['key' => 'title', 'label' => 'Nome', 'type' => 'text'],
            ['key' => 'slug', 'label' => 'Código (vazio = criado pelo nome; não mude depois de usar no Studio)', 'type' => 'text'],
            ['key' => 'products', 'label' => 'Produtos fixados (nesta ordem)', 'type' => 'lookup', 'source' => 'sellables', 'multiple' => true, 'sortable' => true, 'default' => []],
            ['key' => 'fill', 'label' => 'Completar as vagas com', 'type' => 'select', 'options' => archpanel2_options(['' => 'Nada: só os fixados', 'recent' => 'Mais novos', 'popular' => 'Mais vendidos', 'featured' => 'Em destaque', 'sale' => 'Em promoção']), 'default' => ''],
            ['key' => 'draft', 'label' => 'Rascunho (ainda não aparece na loja)', 'type' => 'boolean', 'default' => false],
            ['key' => 'from', 'label' => 'Mostrar a partir de', 'type' => 'datetime'],
            ['key' => 'until', 'label' => 'Mostrar até', 'type' => 'datetime'],
            ['key' => 'cover', 'label' => 'Look: foto de capa', 'type' => 'media'],
            ['key' => 'optional', 'label' => 'Look: peças opcionais (as demais fixadas são obrigatórias)', 'type' => 'lookup', 'source' => 'sellables', 'multiple' => true, 'default' => []],
            ['key' => 'swaps', 'label' => 'Look: substitutas quando uma peça esgotar (mesma categoria)', 'type' => 'lookup', 'source' => 'sellables', 'multiple' => true, 'sortable' => true, 'default' => []],
            ['key' => 'state', 'label' => 'Situação', 'type' => 'readonly'],
            ['key' => 'scheduled', 'label' => 'Produtos agendados', 'type' => 'lookup', 'source' => 'sellables', 'multiple' => true, 'sortable' => true, 'default' => []],
            ['key' => 'start', 'label' => 'Agendados começam em', 'type' => 'datetime'],
            ['key' => 'end', 'label' => 'Agendados terminam em', 'type' => 'datetime'],
            ['key' => 'repeat', 'label' => 'Repetir', 'type' => 'select', 'options' => archpanel2_options(['' => 'Não repetir', 'weekly' => 'Toda semana', 'monthly' => 'Todo mês', 'yearly' => 'Todo ano']), 'default' => ''],
            ['key' => 'warnings', 'label' => 'Disponibilidade', 'type' => 'readonly'],
            ['key' => 'preview', 'label' => 'Prévia (salve para atualizar)', 'type' => 'readonly'],
        ]],
    ]),
    'load' => static function () use ($archpanel2_collections, $archpanel2_has_collections) {
        $v = (array) get_option('archcore_vitrine', []);
        $rows = array_map(static fn($c) => ['title' => $c['title'], 'slug' => $c['slug'], 'products' => $c['products'],
            'from' => $c['from'] ?? '', 'until' => $c['until'] ?? '', 'cover' => $c['cover'] ?? 0, 'optional' => $c['optional'] ?? [], 'swaps' => $c['swaps'] ?? [],
            'state' => method_exists('ArchGTi\\MundoM\\Core\\Layout\\Collections', 'state') ? ['draft' => 'Rascunho', 'scheduled' => 'Agendado', 'active' => 'No ar', 'expired' => 'Encerrado'][\ArchGTi\MundoM\Core\Layout\Collections::state($c)] : '',
            'fill' => $c['fill'] ?? '', 'draft' => !empty($c['draft']), 'preview' => archpanel2_vitrine_preview($c),
            'repeat' => $c['campaign']['repeat'] ?? '',
            'scheduled' => $c['campaign']['products'] ?? [], 'start' => $c['campaign']['start'] ?? '', 'end' => $c['campaign']['end'] ?? '',
            'warnings' => archpanel2_vitrine_warnings(array_merge($c['products'], $c['campaign']['products'] ?? []))], $archpanel2_has_collections ? $archpanel2_collections::all() : []);
        $out = ['products' => array_map('intval', $v['products'] ?? []), 'scheduled' => array_map('intval', $v['scheduled'] ?? []), 'start' => (string) ($v['start'] ?? ''), 'end' => (string) ($v['end'] ?? '')];
        $out['warnings'] = archpanel2_vitrine_warnings(array_merge($out['products'], $out['scheduled']));
        return $archpanel2_has_collections ? $out + ['collections' => $rows] : $out;
    },
    'save' => static function (array $d) use ($archpanel2_collections, $archpanel2_has_collections) {
        $rows = $archpanel2_has_collections ? ($d['collections'] ?? null) : null;
        unset($d['collections'], $d['warnings']);
        $v = array_merge((array) get_option('archcore_vitrine', []), $d);
        if (!empty($v['scheduled']) && empty($v['start'])) return archpanel2_error('Informe quando a campanha começa.', 422, ['start' => 'Obrigatório com produtos de campanha.']);
        if (!empty($v['end']) && !empty($v['start']) && strtotime($v['end']) <= strtotime($v['start'])) return archpanel2_error('O fim precisa ser depois do começo.', 422, ['end' => 'Antes do começo.']);
        // As coleções são validadas e gravadas pelo serviço do Core, antes de qualquer outra gravação.
        if ($rows !== null) {
            $saved = $archpanel2_collections::replace(['schema' => $archpanel2_collections::SCHEMA, 'features' => defined($archpanel2_collections . '::FEATURES') ? constant($archpanel2_collections . '::FEATURES') : [], 'collections' => array_map(static function ($r) {
                $c = ['slug' => ($r['slug'] ?? '') ?: substr(sanitize_title($r['title'] ?? ''), 0, 40), 'title' => (string) ($r['title'] ?? ''), 'products' => array_values((array) ($r['products'] ?? []))];
                if (!empty($r['fill'])) $c['fill'] = (string) $r['fill'];
                if (!empty($r['draft'])) $c['draft'] = true;
                foreach (['from', 'until', 'cover', 'optional', 'swaps'] as $key) if (!empty($r[$key])) $c[$key] = $r[$key];
                if (!empty($r['scheduled']) || !empty($r['start'])) $c['campaign'] = ['products' => array_values((array) ($r['scheduled'] ?? [])), 'start' => (string) ($r['start'] ?? ''), 'end' => (string) ($r['end'] ?? '')];
                if (!empty($r['repeat']) && isset($c['campaign'])) $c['campaign']['repeat'] = (string) $r['repeat'];
                return $c;
            }, array_values((array) $rows))]);
            if (is_wp_error($saved)) return archpanel2_error($saved->get_error_message(), 422, ['collections' => $saved->get_error_message()]);
            $stored = (array) get_option('archcore_vitrine', []);
            $v['schema'] = $stored['schema']; $v['collections'] = $stored['collections'];
        }
        update_option('archcore_vitrine', $v, false);
        wp_clear_scheduled_hook('archpanel2_vitrine_refresh', ['start']);
        wp_clear_scheduled_hook('archpanel2_vitrine_refresh', ['end']);
        foreach (['start', 'end'] as $edge) {
            $at = empty($v[$edge]) ? false : date_create_immutable($v[$edge], wp_timezone());
            if ($at && $at->getTimestamp() > time()) wp_schedule_single_event($at->getTimestamp(), 'archpanel2_vitrine_refresh', [$edge]);
        }
        archpanel2_vitrine_schedule();
        do_action('archpanel2_vitrine_refresh');
        return true;
    },
]);
