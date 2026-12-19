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

/** Só quando o Core instalado já oferece coleções (contrato archcore/v1/collections). */
$archpanel2_collections = 'ArchGTi\\MundoM\\Core\\Layout\\Collections';
$archpanel2_has_collections = method_exists($archpanel2_collections, 'replace');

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
            ['key' => 'products', 'label' => 'Produtos', 'type' => 'lookup', 'source' => 'products', 'multiple' => true, 'sortable' => true, 'default' => []],
            ['key' => 'scheduled', 'label' => 'Produtos agendados', 'type' => 'lookup', 'source' => 'products', 'multiple' => true, 'sortable' => true, 'default' => []],
            ['key' => 'start', 'label' => 'Agendados começam em', 'type' => 'datetime'],
            ['key' => 'end', 'label' => 'Agendados terminam em', 'type' => 'datetime'],
            ['key' => 'warnings', 'label' => 'Disponibilidade', 'type' => 'readonly'],
        ]],
    ]),
    'load' => static function () use ($archpanel2_collections, $archpanel2_has_collections) {
        $v = (array) get_option('archcore_vitrine', []);
        $rows = array_map(static fn($c) => ['title' => $c['title'], 'slug' => $c['slug'], 'products' => $c['products'],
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
            $saved = $archpanel2_collections::replace(['schema' => $archpanel2_collections::SCHEMA, 'collections' => array_map(static function ($r) {
                $c = ['slug' => ($r['slug'] ?? '') ?: substr(sanitize_title($r['title'] ?? ''), 0, 40), 'title' => (string) ($r['title'] ?? ''), 'products' => array_values((array) ($r['products'] ?? []))];
                if (!empty($r['scheduled']) || !empty($r['start'])) $c['campaign'] = ['products' => array_values((array) ($r['scheduled'] ?? [])), 'start' => (string) ($r['start'] ?? ''), 'end' => (string) ($r['end'] ?? '')];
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
        wp_unschedule_hook('archpanel2_vitrine_collection');
        foreach ((array) ($v['collections'] ?? []) as $c) foreach (['start', 'end'] as $edge) {
            $at = empty($c['campaign'][$edge]) ? false : date_create_immutable($c['campaign'][$edge], wp_timezone());
            if ($at && $at->getTimestamp() > time()) wp_schedule_single_event($at->getTimestamp(), 'archpanel2_vitrine_collection', [$c['slug'], $edge]);
        }
        do_action('archpanel2_vitrine_refresh');
        return true;
    },
]);
