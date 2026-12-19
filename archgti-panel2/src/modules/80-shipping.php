<?php
/**
 * Entrega nativa: zonas, regiões, métodos (taxa fixa, frete grátis, retirada), classes e diagnóstico.
 * Usa a API de zonas do WooCommerce; métodos de terceiros (Melhor Envio etc.) são listados e preservados, nunca recriados.
 * Não toca em credenciais nem gera etiquetas.
 */
defined('ABSPATH') || exit;
if (!function_exists('WC')) return;

const AP2_SHIP_CORE = ['flat_rate', 'free_shipping', 'local_pickup'];

function ap2_ship_zone(string $id): WC_Shipping_Zone|WP_Error {
    if (!preg_match('/^z(\d+)$/', $id, $m)) return archpanel2_error('Zona não encontrada.', 404);
    try { $zone = new WC_Shipping_Zone((int) $m[1]); } catch (Exception $e) { return archpanel2_error('Zona não encontrada.', 404); }
    return $zone->get_id() === (int) $m[1] ? $zone : archpanel2_error('Zona não encontrada.', 404);
}

function ap2_ship_region_options(): array {
    $countries = WC()->countries->get_countries();
    $states = [];
    foreach (WC()->countries->get_states('BR') ?: [] as $code => $name) $states[] = ['value' => "BR:$code", 'label' => "Brasil — $name"];
    $c = [];
    foreach ($countries as $code => $name) $c[] = ['value' => $code, 'label' => $name];
    return ['states' => $states, 'countries' => $c];
}

function ap2_ship_method_label(string $id): string {
    return ['flat_rate' => 'Taxa fixa', 'free_shipping' => 'Frete grátis', 'local_pickup' => 'Retirada na loja'][$id] ?? $id;
}

function ap2_ship_fields(?string $id): array {
    $regions = ap2_ship_region_options();
    $zero = $id === 'z0';
    $fields = [['key' => 'name', 'label' => 'Nome da zona', 'type' => 'text', 'required' => true, 'max' => 100, 'readonly' => $zero, 'section' => 'Zona', 'help' => 'Ex.: "Sudeste" ou "Capital de São Paulo". A zona vale para o primeiro endereço que combinar, de cima para baixo.']];
    if (!$zero) {
        $fields[] = ['key' => 'order', 'label' => 'Prioridade', 'type' => 'integer', 'min' => 0, 'help' => 'Menor número é avaliado primeiro.'];
        $fields[] = ['key' => 'states', 'label' => 'Estados', 'type' => 'multiselect', 'options' => $regions['states'], 'section' => 'Regiões atendidas'];
        $fields[] = ['key' => 'countries', 'label' => 'Países inteiros', 'type' => 'multiselect', 'options' => $regions['countries']];
        $fields[] = ['key' => 'postcodes', 'label' => 'Faixas de CEP', 'type' => 'tags', 'help' => 'Um CEP, faixa (01000-000...05999-999) ou curinga (013*). Digite e pressione Enter.'];
    }
    $fields[] = ['key' => 'methods', 'label' => 'Formas de entrega desta zona', 'type' => 'repeater', 'section' => 'Formas de entrega', 'help' => 'Aparecem ao cliente na ordem abaixo. Formas de outros plugins (Melhor Envio, etc.) ficam preservadas e são mostradas no resumo.',
        'fields' => [
            ['key' => 'instance', 'label' => 'Código', 'type' => 'text', 'hidden' => true],
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(['flat_rate' => 'Taxa fixa', 'free_shipping' => 'Frete grátis', 'local_pickup' => 'Retirada na loja'])],
            ['key' => 'title', 'label' => 'Nome mostrado ao cliente', 'type' => 'text', 'required' => true, 'max' => 100],
            ['key' => 'enabled', 'label' => 'Ativa', 'type' => 'boolean', 'default' => true],
            ['key' => 'cost', 'label' => 'Valor (R$)', 'type' => 'text', 'max' => 200, 'showIf' => ['type' => ['flat_rate', 'local_pickup']], 'help' => 'Número, ou fórmula como 10 + ( 2 * [qty] ).'],
            ['key' => 'tax_status', 'label' => 'Imposto sobre o frete', 'type' => 'select', 'options' => archpanel2_options(['taxable' => 'Tributável', 'none' => 'Nenhum']), 'showIf' => ['type' => ['flat_rate', 'local_pickup']]],
            ['key' => 'requires', 'label' => 'Frete grátis exige', 'type' => 'select', 'showIf' => ['type' => 'free_shipping'], 'options' => archpanel2_options(['' => 'Nada (sempre grátis)', 'coupon' => 'Cupom de frete grátis', 'min_amount' => 'Valor mínimo do pedido', 'either' => 'Cupom ou valor mínimo', 'both' => 'Cupom e valor mínimo'])],
            ['key' => 'min_amount', 'label' => 'Valor mínimo (R$)', 'type' => 'money', 'showIf' => ['type' => 'free_shipping']],
        ]];
    return $fields;
}

function ap2_ship_load_methods(WC_Shipping_Zone $zone): array {
    $rows = [];
    foreach ($zone->get_shipping_methods(false, 'admin') as $m) {
        if (!in_array($m->id, AP2_SHIP_CORE, true)) continue;
        $rows[] = ['instance' => (string) $m->get_instance_id(), 'type' => $m->id, 'title' => (string) $m->get_option('title'), 'enabled' => $m->is_enabled(),
            'cost' => (string) $m->get_option('cost'), 'tax_status' => (string) ($m->get_option('tax_status') ?: 'taxable'), 'requires' => (string) $m->get_option('requires'), 'min_amount' => (string) $m->get_option('min_amount')];
    }
    return $rows;
}

function ap2_ship_foreign(WC_Shipping_Zone $zone): array {
    $out = [];
    foreach ($zone->get_shipping_methods(false, 'admin') as $m) if (!in_array($m->id, AP2_SHIP_CORE, true)) $out[] = ['cells' => [$m->get_method_title(), $m->is_enabled() ? 'Ativa' : 'Desativada', 'Configuração própria do plugin']];
    return $out;
}

function ap2_ship_save_zone(WC_Shipping_Zone $zone, array $d): true|WP_Error {
    global $wpdb;
    $zero = $zone->get_id() === 0;
    // Validação completa antes de gravar qualquer coisa.
    foreach ($d['methods'] ?? [] as $i => $m) {
        $cost = trim((string) ($m['cost'] ?? ''));
        if (in_array($m['type'], ['flat_rate', 'local_pickup'], true) && $cost !== '' && !preg_match('/^[0-9\s.,+\-*\/()%\[\]a-z_="\']*$/i', $cost)) return archpanel2_error('Forma ' . ($i + 1) . ': valor inválido.', 422);
        if ($m['type'] === 'free_shipping' && in_array($m['requires'] ?? '', ['min_amount', 'either', 'both'], true) && (float) ($m['min_amount'] ?? 0) <= 0) return archpanel2_error('Forma ' . ($i + 1) . ': informe o valor mínimo do frete grátis.', 422);
        if (!empty($m['instance']) && !ctype_digit((string) $m['instance'])) return archpanel2_error('Forma ' . ($i + 1) . ': código inválido.', 422);
    }
    if (!$zero) {
        if (isset($d['name'])) $zone->set_zone_name($d['name']);
        if (isset($d['order'])) $zone->set_zone_order((int) $d['order']);
        $zone->save();
        foreach (['states' => 'state', 'countries' => 'country', 'postcodes' => 'postcode'] as $key => $type) {
            if (!array_key_exists($key, $d)) continue;
            $zone->clear_locations([$type]);
            foreach ($d[$key] as $v) $zone->add_location($type === 'postcode' ? wc_normalize_postcode($v) : $v, $type);
        }
        $zone->save();
    }
    if (!array_key_exists('methods', $d)) return true;
    $existing = [];
    foreach ($zone->get_shipping_methods(false, 'admin') as $m) if (in_array($m->id, AP2_SHIP_CORE, true)) $existing[(string) $m->get_instance_id()] = $m;
    $keep = [];
    $order = 1;
    foreach ($d['methods'] as $row) {
        $inst = (string) ($row['instance'] ?? '');
        if ($inst !== '' && isset($existing[$inst]) && $existing[$inst]->id === $row['type']) {
            $method = $existing[$inst];
        } else {
            $new = $zone->add_shipping_method($row['type']);
            if (!$new) return archpanel2_error('Não foi possível criar a forma de entrega.', 500);
            $inst = (string) $new;
            $method = WC_Shipping_Zones::get_shipping_method($new);
        }
        $keep[] = $inst;
        $settings = array_merge((array) $method->instance_settings, ['title' => $row['title']]);
        if ($row['type'] === 'free_shipping') {
            $settings['requires'] = $row['requires'] ?? '';
            $settings['min_amount'] = (string) ($row['min_amount'] ?? '0');
        } else {
            $settings['cost'] = (string) ($row['cost'] ?? '');
            $settings['tax_status'] = in_array($row['tax_status'] ?? '', ['taxable', 'none'], true) ? $row['tax_status'] : 'taxable';
        }
        update_option($method->get_instance_option_key(), apply_filters('woocommerce_shipping_' . $method->id . '_instance_settings_values', $settings, $method), 'yes');
        $wpdb->update($wpdb->prefix . 'woocommerce_shipping_zone_methods', ['is_enabled' => !empty($row['enabled']) ? 1 : 0, 'method_order' => $order++], ['instance_id' => (int) $inst]);
    }
    foreach ($existing as $inst => $method) {
        if (in_array((string) $inst, $keep, true)) continue;
        $wpdb->delete($wpdb->prefix . 'woocommerce_shipping_zone_methods', ['instance_id' => (int) $inst]);
        delete_option($method->get_instance_option_key());
    }
    WC_Cache_Helper::get_transient_version('shipping', true);
    return true;
}

archpanel2_resource([
    'id' => 'entrega-zonas', 'label' => 'Zonas e formas de entrega', 'singular' => 'Zona', 'module' => 'Entrega', 'icon' => 'truck', 'order' => 40,
    'help' => 'Defina para onde você entrega e como: taxa fixa, frete grátis ou retirada. Cotações de transportadoras (Melhor Envio) continuam vindo do plugin e aparecem aqui só como resumo.',
    'caps' => ['list' => 'manage_woocommerce', 'create' => 'manage_woocommerce', 'update' => 'manage_woocommerce', 'delete' => 'manage_woocommerce'],
    'columns' => [['key' => 'name', 'label' => 'Zona'], ['key' => 'regions', 'label' => 'Regiões'], ['key' => 'methods', 'label' => 'Formas de entrega']],
    'list' => static function (array $q): array {
        $items = [];
        $zones = array_map(static fn($z) => new WC_Shipping_Zone($z['id']), WC_Shipping_Zones::get_zones() ? array_values(WC_Shipping_Zones::get_zones()) : []);
        $zones[] = new WC_Shipping_Zone(0);
        foreach ($zones as $zone) {
            $name = $zone->get_id() === 0 ? 'Resto do Brasil e do mundo (sem zona)' : $zone->get_zone_name();
            if ($q['search'] !== '' && stripos($name, $q['search']) === false) continue;
            $methods = array_map(static fn($m) => $m->get_title() . ($m->is_enabled() ? '' : ' (desativada)'), array_values($zone->get_shipping_methods(false, 'admin')));
            $items[] = ['id' => 'z' . $zone->get_id(), 'name' => $name, 'regions' => $zone->get_id() === 0 ? 'Qualquer endereço sem zona' : ($zone->get_formatted_location(6) ?: 'Sem regiões'), 'methods' => $methods ? implode(', ', $methods) : 'Nenhuma'];
        }
        return ['total' => count($items), 'items' => array_slice($items, ($q['page'] - 1) * $q['per_page'], $q['per_page'])];
    },
    'fields' => static fn(?string $id) => ap2_ship_fields($id),
    'defaults' => ['name' => '', 'order' => 0, 'states' => [], 'countries' => [], 'postcodes' => [], 'methods' => []],
    'get' => static function (string $id) {
        $zone = ap2_ship_zone($id);
        if (is_wp_error($zone)) return $zone;
        $zero = $zone->get_id() === 0;
        $loc = ['state' => [], 'country' => [], 'postcode' => []];
        foreach ($zone->get_zone_locations() as $l) if (isset($loc[$l->type])) $loc[$l->type][] = $l->code;
        $foreign = ap2_ship_foreign($zone);
        return ['name' => $zero ? 'Resto do Brasil e do mundo (sem zona)' : $zone->get_zone_name(), 'order' => $zone->get_zone_order(), 'states' => $loc['state'], 'countries' => $loc['country'], 'postcodes' => $loc['postcode'],
            'methods' => ap2_ship_load_methods($zone), '_title' => $zero ? 'Sem zona' : $zone->get_zone_name(),
            '_panels' => $foreign ? [['type' => 'table', 'title' => 'Formas de outros plugins nesta zona (preservadas)', 'columns' => ['Forma', 'Situação', 'Observação'], 'rows' => $foreign]] : []];
    },
    'create' => static function (array $d) {
        $zone = new WC_Shipping_Zone(0);
        $zone = new WC_Shipping_Zone();
        $zone->set_zone_name($d['name']);
        $zone->save();
        $r = ap2_ship_save_zone($zone, $d);
        if (is_wp_error($r)) { $zone->delete(); return $r; }
        return 'z' . $zone->get_id();
    },
    'update' => static function (string $id, array $d) {
        $zone = ap2_ship_zone($id);
        return is_wp_error($zone) ? $zone : ap2_ship_save_zone($zone, $d);
    },
    'delete' => static function (string $id) {
        $zone = ap2_ship_zone($id);
        if (is_wp_error($zone)) return $zone;
        if ($zone->get_id() === 0) return archpanel2_error('A zona padrão não pode ser removida.', 409);
        $zone->delete();
        return true;
    },
]);

/* Classes de entrega */
archpanel2_resource([
    'id' => 'entrega-classes', 'label' => 'Classes de entrega', 'singular' => 'Classe', 'module' => 'Entrega', 'icon' => 'tag', 'order' => 41,
    'help' => 'Agrupe produtos com custos de envio diferentes (ex.: volumosos). A taxa fixa de cada zona pode ter valores por classe no WooCommerce; aqui você cria e atribui as classes.',
    'caps' => ['list' => 'manage_woocommerce', 'create' => 'manage_woocommerce', 'update' => 'manage_woocommerce', 'delete' => 'manage_woocommerce'],
    'columns' => [['key' => 'name', 'label' => 'Classe'], ['key' => 'slug', 'label' => 'Identificador'], ['key' => 'count', 'label' => 'Produtos']],
    'list' => static function (array $q): array {
        $terms = get_terms(['taxonomy' => 'product_shipping_class', 'hide_empty' => false, 'search' => $q['search'], 'number' => $q['per_page'], 'offset' => ($q['page'] - 1) * $q['per_page']]);
        $total = (int) wp_count_terms(['taxonomy' => 'product_shipping_class', 'hide_empty' => false, 'search' => $q['search']]);
        return ['total' => $total, 'items' => array_map(static fn($t) => ['id' => (string) $t->term_id, 'name' => $t->name, 'slug' => $t->slug, 'count' => (string) $t->count], is_wp_error($terms) ? [] : $terms)];
    },
    'fields' => [['key' => 'name', 'label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 100], ['key' => 'slug', 'label' => 'Identificador', 'type' => 'text', 'max' => 100, 'help' => 'Em branco: gerado a partir do nome.'], ['key' => 'description', 'label' => 'Descrição', 'type' => 'textarea', 'max' => 500]],
    'defaults' => ['name' => '', 'slug' => '', 'description' => ''],
    'get' => static function (string $id) {
        $t = get_term((int) $id, 'product_shipping_class');
        return $t instanceof WP_Term ? ['name' => $t->name, 'slug' => $t->slug, 'description' => $t->description, '_title' => $t->name] : archpanel2_error('Classe não encontrada.', 404);
    },
    'create' => static function (array $d) {
        $r = wp_insert_term($d['name'], 'product_shipping_class', ['slug' => sanitize_title($d['slug'] ?? ''), 'description' => $d['description'] ?? '']);
        return is_wp_error($r) ? archpanel2_error($r->get_error_message(), 422) : (string) $r['term_id'];
    },
    'update' => static function (string $id, array $d) {
        if (!get_term((int) $id, 'product_shipping_class') instanceof WP_Term) return archpanel2_error('Classe não encontrada.', 404);
        $r = wp_update_term((int) $id, 'product_shipping_class', ['name' => $d['name'], 'slug' => sanitize_title($d['slug'] ?? ''), 'description' => $d['description'] ?? '']);
        return is_wp_error($r) ? archpanel2_error($r->get_error_message(), 422) : true;
    },
    'delete' => static function (string $id) {
        if (!get_term((int) $id, 'product_shipping_class') instanceof WP_Term) return archpanel2_error('Classe não encontrada.', 404);
        $r = wp_delete_term((int) $id, 'product_shipping_class');
        return is_wp_error($r) || !$r ? archpanel2_error('Não foi possível remover.', 409) : true;
    },
]);

/* Opções gerais de entrega, unidades de medida */
ap2_option_settings(['id' => 'entrega-opcoes', 'label' => 'Opções de entrega', 'module' => 'Entrega', 'icon' => 'truck', 'order' => 42, 'cap' => 'manage_woocommerce',
    'help' => 'Comportamento geral do cálculo de frete e unidades usadas no peso e nas dimensões dos produtos.'], [
    'enabled' => ['woocommerce_calc_shipping', ['label' => 'Calcular frete', 'type' => 'boolean']],
    'calc' => ['woocommerce_enable_shipping_calc', ['label' => 'Permitir calcular o frete no carrinho', 'type' => 'boolean']],
    'address_first' => ['woocommerce_shipping_cost_requires_address', ['label' => 'Só mostrar o frete após informar o endereço', 'type' => 'boolean']],
    'hide_when_free' => ['woocommerce_shipping_hide_rates_when_free', ['label' => 'Esconder outras opções quando houver frete grátis', 'type' => 'boolean']],
    'destination' => ['woocommerce_ship_to_destination', ['label' => 'Entregar em', 'type' => 'select', 'options' => archpanel2_options(['shipping' => 'Endereço de entrega do cliente', 'billing' => 'Endereço de cobrança', 'billing_only' => 'Só cobrança (sem endereço separado)'])]],
    'weight_unit' => ['woocommerce_weight_unit', ['label' => 'Unidade de peso', 'type' => 'select', 'options' => archpanel2_options(['kg' => 'kg', 'g' => 'g', 'lbs' => 'lbs', 'oz' => 'oz'])]],
    'dimension_unit' => ['woocommerce_dimension_unit', ['label' => 'Unidade de dimensões', 'type' => 'select', 'options' => archpanel2_options(['cm' => 'cm', 'm' => 'm', 'mm' => 'mm', 'in' => 'in', 'yd' => 'yd'])]],
]);

/* Diagnóstico */
archpanel2_view(['id' => 'entrega-diagnostico', 'label' => 'Diagnóstico de entrega', 'module' => 'Entrega', 'icon' => 'pulse', 'order' => 43, 'cap' => 'manage_woocommerce',
    'help' => 'Aponta o que pode impedir o cálculo de frete. Nenhuma credencial é exibida e nenhuma etiqueta é gerada.',
    'blocks' => static function (): array {
        global $wpdb;
        $zones = WC_Shipping_Zones::get_zones();
        $rows = [];
        $problems = [];
        $all = array_merge(array_map(static fn($z) => new WC_Shipping_Zone($z['id']), array_values($zones)), [new WC_Shipping_Zone(0)]);
        $melhor = false;
        foreach ($all as $zone) {
            $name = $zone->get_id() === 0 ? 'Sem zona' : $zone->get_zone_name();
            $methods = $zone->get_shipping_methods(true, 'admin');
            foreach ($zone->get_shipping_methods(false, 'admin') as $m) if (stripos($m->id . $m->get_method_title(), 'melhor') !== false) $melhor = true;
            if ($zone->get_id() !== 0 && !$zone->get_zone_locations()) $problems[] = "A zona \"$name\" não tem regiões e nunca será usada.";
            if (!$methods) $problems[] = "A zona \"$name\" não tem forma de entrega ativa" . ($zone->get_id() === 0 ? ': clientes fora das zonas não conseguem comprar produtos físicos.' : '.');
            $rows[] = ['cells' => [$name, (string) count($methods), $zone->get_id() === 0 ? '—' : ($zone->get_formatted_location(4) ?: 'Sem regiões')]];
        }
        $weightless = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} w ON w.post_id=p.ID AND w.meta_key='_weight' LEFT JOIN {$wpdb->postmeta} v ON v.post_id=p.ID AND v.meta_key='_virtual' WHERE p.post_type='product' AND p.post_status='publish' AND (w.meta_value IS NULL OR w.meta_value='') AND (v.meta_value IS NULL OR v.meta_value<>'yes')");
        $nodim = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} l ON l.post_id=p.ID AND l.meta_key='_length' LEFT JOIN {$wpdb->postmeta} v ON v.post_id=p.ID AND v.meta_key='_virtual' WHERE p.post_type='product' AND p.post_status='publish' AND (l.meta_value IS NULL OR l.meta_value='') AND (v.meta_value IS NULL OR v.meta_value<>'yes')");
        if ($weightless) $problems[] = "$weightless produto(s) físico(s) sem peso: transportadoras não conseguem cotar.";
        if ($nodim) $problems[] = "$nodim produto(s) físico(s) sem dimensões.";
        if (!wc_get_base_location()['country'] || get_option('woocommerce_store_postcode') === '') $problems[] = 'CEP de origem da loja não configurado (Configurações > Loja).';
        $meActive = false;
        foreach ((array) get_option('active_plugins', []) as $p) if (str_contains($p, 'melhor-envio')) $meActive = true;
        $meToken = $meActive ? (\ArchGTi\Panel2\Health::melhor_envio_token() ? 'Configurada' : 'Não configurada') : 'Plugin inativo';
        $blocks = [['type' => 'stats', 'items' => [
            ['label' => 'Zonas', 'value' => (string) count($zones)], ['label' => 'Produtos sem peso', 'value' => (string) $weightless], ['label' => 'Produtos sem dimensões', 'value' => (string) $nodim],
            ['label' => 'Unidade de peso', 'value' => (string) get_option('woocommerce_weight_unit')], ['label' => 'Melhor Envio', 'value' => $meActive ? ($melhor ? 'Ativo nas zonas' : 'Ativo, sem forma em zona') : 'Inativo', 'note' => 'Credencial: ' . $meToken],
        ]]];
        $blocks[] = $problems ? ['type' => 'alerts', 'title' => 'Pontos de atenção', 'items' => array_map(static fn($t) => ['text' => $t], $problems)] : ['type' => 'text', 'title' => 'Tudo certo', 'text' => 'Nenhum problema encontrado na configuração de entrega.'];
        $blocks[] = ['type' => 'table', 'title' => 'Zonas', 'columns' => ['Zona', 'Formas ativas', 'Regiões'], 'rows' => $rows, 'empty' => 'Nenhuma zona.'];
        return $blocks;
    }]);
