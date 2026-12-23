<?php
/** Catálogo: produtos, variações, categorias, tags e qualidade. Persistência exclusivamente por CRUD do WooCommerce. */
defined('ABSPATH') || exit;
if (!function_exists('WC')) return;

function ap2_money($value): string { return $value === '' || $value === null ? '—' : html_entity_decode(wp_strip_all_tags(wc_price((float) $value)), ENT_QUOTES, 'UTF-8'); }
function ap2_date($date): string { return $date ? wp_date('d/m/Y H:i', $date->getTimestamp()) : ''; }

function ap2_terms_options(string $taxonomy): array {
    $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => 500]);
    return is_wp_error($terms) ? [] : array_map(static fn($t) => ['value' => (string) $t->term_id, 'label' => html_entity_decode($t->name, ENT_QUOTES, 'UTF-8')], $terms);
}

archpanel2_lookup('products', 'edit_products', static function (string $search, array $ids): array {
    $args = ['limit' => 20, 'status' => ['publish', 'private', 'draft'], 'orderby' => 'title', 'order' => 'ASC'];
    if ($ids) { $args['include'] = $ids; $args['limit'] = count($ids); }
    elseif ($search !== '') { $args['include'] = WC_Data_Store::load('product')->search_products($search, '', true, true, 20) ?: [0]; }
    return array_map(static fn($p) => ['id' => $p->get_id(), 'label' => $p->get_name() . ($p->get_sku() ? ' · ' . $p->get_sku() : ''), 'image' => (string) wp_get_attachment_image_url($p->get_image_id(), 'thumbnail')], wc_get_products($args));
});

/** Produtos e variações para vitrines: a variação aparece com o nome completo (ex.: “Camiseta - M”). */
archpanel2_lookup('sellables', 'edit_products', static function (string $search, array $ids): array {
    if ($ids) $found = array_values(array_filter(array_map('wc_get_product', array_slice($ids, 0, 48))));
    elseif ($search !== '') $found = array_values(array_filter(array_map('wc_get_product', WC_Data_Store::load('product')->search_products($search, '', true, true, 20))));
    else $found = wc_get_products(['limit' => 20, 'status' => ['publish', 'private', 'draft'], 'orderby' => 'title', 'order' => 'ASC']);
    return array_map(static fn($p) => ['id' => $p->get_id(), 'label' => wp_strip_all_tags($p->get_name()) . ($p->get_sku() ? ' · ' . $p->get_sku() : ''), 'image' => (string) wp_get_attachment_image_url($p->get_image_id(), 'thumbnail')], $found);
});

function ap2_product(string $id): WC_Product|WP_Error {
    $product = wc_get_product((int) $id);
    return $product && !$product->is_type('variation') ? $product : archpanel2_error('Produto não encontrado.', 404);
}

function ap2_product_fields(?string $id): array {
    $product = $id ? wc_get_product((int) $id) : null;
    $type = $product ? $product->get_type() : 'simple';
    $basic = in_array($type, ['simple', 'variable'], true);
    $s = 'Informações'; $p = 'Preço e estoque';
    $fields = [
        ['key' => 'name', 'label' => 'Nome do produto', 'type' => 'text', 'required' => true, 'max' => 200, 'section' => $s],
        $basic ? ['key' => 'type', 'label' => 'Tipo', 'type' => 'select', 'options' => archpanel2_options(['simple' => 'Simples', 'variable' => 'Com variações']), 'section' => $s]
               : ['key' => 'type', 'label' => 'Tipo', 'type' => 'readonly', 'section' => $s, 'help' => 'Tipo fornecido por outra extensão; edite-o na administração legada.'],
        ['key' => 'status', 'label' => 'Situação', 'type' => 'select', 'options' => archpanel2_options(['draft' => 'Rascunho', 'pending' => 'Aguardando revisão', 'publish' => 'Publicado', 'private' => 'Privado']), 'section' => $s],
        ['key' => 'short_description', 'label' => 'Resumo', 'type' => 'html', 'section' => $s],
        ['key' => 'description', 'label' => 'Descrição completa', 'type' => 'html', 'section' => $s],
        ['key' => 'categories', 'label' => 'Categorias', 'type' => 'multiselect', 'options' => ap2_terms_options('product_cat'), 'section' => $s],
        ['key' => 'tags', 'label' => 'Etiquetas (tags)', 'type' => 'multiselect', 'options' => ap2_terms_options('product_tag'), 'section' => $s, 'help' => 'Palavras que ajudam o cliente a achar o produto (ex.: promoção, algodão).'],
        ['key' => 'sku', 'label' => 'SKU (código)', 'type' => 'text', 'max' => 100, 'section' => $p],
        ['key' => 'regular_price', 'label' => 'Preço', 'type' => 'money', 'section' => $p, 'showIf' => ['type' => 'simple']],
        ['key' => 'sale_price', 'label' => 'Preço promocional', 'type' => 'money', 'section' => $p, 'showIf' => ['type' => 'simple']],
        ['key' => 'manage_stock', 'label' => 'Controlar quantidade em estoque', 'type' => 'boolean', 'section' => $p],
        ['key' => 'stock_quantity', 'label' => 'Quantidade', 'type' => 'integer', 'section' => $p, 'showIf' => ['manage_stock' => true]],
        ['key' => 'stock_status', 'label' => 'Disponibilidade', 'type' => 'select', 'options' => archpanel2_options(['instock' => 'Em estoque', 'outofstock' => 'Esgotado', 'onbackorder' => 'Sob encomenda']), 'section' => $p, 'showIf' => ['manage_stock' => false]],
        ['key' => 'image', 'label' => 'Imagem principal', 'type' => 'media', 'section' => 'Mídia'],
        ['key' => 'gallery', 'label' => 'Galeria', 'type' => 'gallery', 'section' => 'Mídia'],
        ['key' => 'weight', 'label' => 'Peso do pacote', 'type' => 'weight', 'storage' => get_option('woocommerce_weight_unit'), 'min' => 0, 'section' => 'Entrega', 'help' => 'Pese o produto já embalado para envio. Exemplos: camiseta 250 g; tênis na caixa 1050 g.'],
        ['key' => 'length', 'label' => 'Comprimento da embalagem', 'type' => 'length', 'storage' => get_option('woocommerce_dimension_unit'), 'illustration' => 'box', 'min' => 0, 'section' => 'Entrega', 'help' => 'Meça o pacote fechado, não a peça. Exemplo: caixa de tênis 35 × 25 × 15 cm.'],
        ['key' => 'width', 'label' => 'Largura da embalagem', 'type' => 'length', 'storage' => get_option('woocommerce_dimension_unit'), 'min' => 0, 'section' => 'Entrega', 'warn' => ap2_ship_dim_range()],
        ['key' => 'height', 'label' => 'Altura da embalagem', 'type' => 'length', 'storage' => get_option('woocommerce_dimension_unit'), 'min' => 0, 'section' => 'Entrega', 'help' => 'Camiseta dobrada no saco: cerca de 5 cm.'],
        ['key' => 'shipping_class', 'label' => 'Classe de entrega', 'type' => 'select', 'options' => array_merge([['value' => '', 'label' => 'Padrão']], ap2_terms_options('product_shipping_class')), 'section' => 'Entrega', 'help' => 'Agrupa produtos com regras de frete próprias (ex.: volumosos).'],
        ['key' => 'slug', 'label' => 'Endereço da página (URL)', 'type' => 'text', 'max' => 200, 'section' => 'SEO', 'help' => 'Parte final do link do produto. Mudar o endereço de um produto publicado afeta links já divulgados.'],
        ['key' => 'upsell_ids', 'label' => 'Sugerir no lugar (upsell)', 'type' => 'lookup', 'source' => 'products', 'multiple' => true, 'section' => 'Relacionados'],
        ['key' => 'cross_sell_ids', 'label' => 'Comprar junto', 'type' => 'lookup', 'source' => 'products', 'multiple' => true, 'section' => 'Relacionados'],
    ];
    if (taxonomy_exists('product_brand')) array_splice($fields, 7, 0, [['key' => 'brands', 'label' => 'Marca', 'type' => 'multiselect', 'options' => ap2_terms_options('product_brand'), 'section' => $s]]);
    if ($basic) {
        $fields[] = ['key' => 'attributes', 'label' => 'Atributos', 'type' => 'repeater', 'section' => 'Variações', 'help' => 'Ex.: Tamanho com as opções P, M e G. Marque “Gera variações” e use a ação “Gerar variações”.', 'fields' => [
            ['key' => 'name', 'label' => 'Atributo', 'type' => 'text', 'required' => true, 'max' => 60],
            ['key' => 'options', 'label' => 'Opções', 'type' => 'tags', 'required' => true],
            ['key' => 'visible', 'label' => 'Mostrar na loja', 'type' => 'boolean'],
            ['key' => 'variation', 'label' => 'Gera variações', 'type' => 'boolean'],
        ]];
        $fields[] = ['key' => 'variations', 'label' => 'Variações', 'type' => 'repeater', 'fixed' => true, 'section' => 'Variações', 'showIf' => ['type' => 'variable'], 'fields' => [
            ['key' => 'id', 'label' => 'Código', 'type' => 'integer', 'hidden' => true, 'required' => true],
            ['key' => 'combination', 'label' => 'Combinação', 'type' => 'readonly'],
            ['key' => 'image', 'label' => 'Foto desta variação', 'type' => 'media'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text', 'max' => 100],
            ['key' => 'regular_price', 'label' => 'Preço', 'type' => 'money'],
            ['key' => 'sale_price', 'label' => 'Promocional', 'type' => 'money'],
            ['key' => 'stock_quantity', 'label' => 'Estoque (vazio = não controlar)', 'type' => 'integer'],
            ['key' => 'weight', 'label' => 'Peso (vazio = o do produto)', 'type' => 'weight', 'storage' => get_option('woocommerce_weight_unit'), 'min' => 0],
            ['key' => 'length', 'label' => 'Comprimento (vazio = o do produto)', 'type' => 'length', 'storage' => get_option('woocommerce_dimension_unit'), 'min' => 0],
            ['key' => 'width', 'label' => 'Largura (vazio = o do produto)', 'type' => 'length', 'storage' => get_option('woocommerce_dimension_unit'), 'min' => 0],
            ['key' => 'height', 'label' => 'Altura (vazio = o do produto)', 'type' => 'length', 'storage' => get_option('woocommerce_dimension_unit'), 'min' => 0],
            ['key' => 'enabled', 'label' => 'Ativa', 'type' => 'boolean'],
        ]];
    }
    // Ordem das abas do editor.
    $order = array_flip(['Informações', 'Mídia', 'Preço e estoque', 'Variações', 'Entrega', 'SEO', 'Relacionados']);
    usort($fields, static fn($a, $b) => $order[$a['section']] <=> $order[$b['section']]);
    return $fields;
}

function ap2_product_values(WC_Product $p): array {
    $attributes = [];
    foreach ($p->get_attributes() as $attribute) {
        if (!$attribute instanceof WC_Product_Attribute) continue;
        $options = $attribute->is_taxonomy() ? array_map(static fn($t) => $t->name, (array) $attribute->get_terms()) : $attribute->get_options();
        $attributes[] = ['name' => $attribute->is_taxonomy() ? wc_attribute_label($attribute->get_name()) : $attribute->get_name(), 'options' => array_values($options), 'visible' => $attribute->get_visible(), 'variation' => $attribute->get_variation()];
    }
    $variations = [];
    if ($p->is_type('variable')) {
        foreach (array_slice($p->get_children(), 0, 200) as $child) {
            $v = wc_get_product($child);
            if (!$v) continue;
            $variations[] = ['id' => $v->get_id(), 'combination' => wc_get_formatted_variation($v, true, false, false) ?: 'Qualquer opção', 'sku' => $v->get_sku('edit'), 'image' => (int) $v->get_image_id('edit'), 'weight' => $v->get_weight('edit'), 'length' => $v->get_length('edit'), 'width' => $v->get_width('edit'), 'height' => $v->get_height('edit'),
                'regular_price' => $v->get_regular_price('edit'), 'sale_price' => $v->get_sale_price('edit'),
                'stock_quantity' => $v->get_manage_stock() === true ? (string) $v->get_stock_quantity() : '', 'enabled' => $v->get_status() === 'publish'];
        }
    }
    return [
        'name' => $p->get_name('edit'), 'slug' => urldecode($p->get_slug('edit')), 'type' => $p->get_type(), 'status' => $p->get_status('edit'),
        'short_description' => $p->get_short_description('edit'), 'description' => $p->get_description('edit'),
        'categories' => array_map('strval', $p->get_category_ids('edit')), 'tags' => array_map('strval', $p->get_tag_ids('edit')),
        'sku' => $p->get_sku('edit'), 'regular_price' => $p->get_regular_price('edit'), 'sale_price' => $p->get_sale_price('edit'),
        'manage_stock' => (bool) $p->get_manage_stock('edit'), 'stock_quantity' => $p->get_stock_quantity('edit') === null ? '' : (string) $p->get_stock_quantity('edit'), 'stock_status' => $p->get_stock_status('edit'),
        'image' => (int) $p->get_image_id('edit'), 'gallery' => array_map('intval', $p->get_gallery_image_ids('edit')),
        'weight' => $p->get_weight('edit'), 'length' => $p->get_length('edit'), 'width' => $p->get_width('edit'), 'height' => $p->get_height('edit'),
        'shipping_class' => $p->get_shipping_class_id('edit') ? (string) $p->get_shipping_class_id('edit') : '',
        'brands' => taxonomy_exists('product_brand') ? array_map('strval', wp_get_post_terms($p->get_id(), 'product_brand', ['fields' => 'ids'])) : [],
        'upsell_ids' => array_map('intval', $p->get_upsell_ids('edit')), 'cross_sell_ids' => array_map('intval', $p->get_cross_sell_ids('edit')),
        'attributes' => $attributes, 'variations' => $variations,
    ];
}

function ap2_product_attributes(WC_Product $product, array $rows): array {
    $existing = [];
    foreach ($product->get_attributes() as $a) if ($a instanceof WC_Product_Attribute) $existing[mb_strtolower($a->is_taxonomy() ? wc_attribute_label($a->get_name()) : $a->get_name())] = $a;
    $out = [];
    foreach ($rows as $position => $row) {
        $attribute = new WC_Product_Attribute();
        $old = $existing[mb_strtolower($row['name'])] ?? null;
        if ($old && $old->is_taxonomy()) {
            $ids = [];
            foreach ($row['options'] as $name) {
                $term = get_term_by('name', $name, $old->get_name());
                if (!$term && current_user_can('manage_product_terms')) {
                    $created = wp_insert_term($name, $old->get_name());
                    if (!is_wp_error($created)) $term = get_term($created['term_id']);
                }
                if ($term) $ids[] = (int) $term->term_id;
            }
            $attribute->set_id($old->get_id());
            $attribute->set_name($old->get_name());
            $attribute->set_options($ids);
        } else {
            $attribute->set_name($row['name']);
            $attribute->set_options($row['options']);
        }
        $attribute->set_position($position);
        $attribute->set_visible(!empty($row['visible']));
        $attribute->set_variation(!empty($row['variation']));
        $out[] = $attribute;
    }
    return $out;
}

/** Confere o pedido inteiro, inclusive cada variação, antes de qualquer gravação. */
function ap2_product_check(WC_Product $p, array $data): true|WP_Error {
    if (isset($data['status']) && in_array($data['status'], ['publish', 'private'], true) && !current_user_can('publish_products')) return archpanel2_error('Você não pode publicar produtos.', 403);
    $regular = $data['regular_price'] ?? $p->get_regular_price('edit');
    $sale = $data['sale_price'] ?? $p->get_sale_price('edit');
    if ($sale !== '' && $regular !== '' && (float) $sale >= (float) $regular) return archpanel2_error('O preço promocional precisa ser menor que o preço.', 422, ['sale_price' => 'Maior ou igual ao preço.']);
    if (!empty($data['image']) && !wp_attachment_is_image($data['image'])) return archpanel2_error('Escolha um arquivo de imagem.', 422, ['image' => 'Não é imagem.']);
    if (!empty($data['sku']) && !wc_product_has_unique_sku($p->get_id(), $data['sku'])) return archpanel2_error('Este SKU já está em uso.', 422, ['sku' => 'SKU repetido.']);
    $skus = !empty($data['sku']) ? [mb_strtolower($data['sku'])] : [];
    $children = $p->get_id() ? $p->get_children() : [];
    foreach ($p->get_id() ? ($data['variations'] ?? []) : [] as $row) {
        $id = (int) ($row['id'] ?? 0);
        if (!in_array($id, $children, true)) return archpanel2_error('Variação não pertence a este produto.', 422);
        if (($row['sale_price'] ?? '') !== '' && (float) $row['sale_price'] >= (float) ($row['regular_price'] ?? 0)) return archpanel2_error('Preço promocional da variação precisa ser menor que o preço.', 422, ['variations' => 'Preço promocional inválido.']);
        if (!empty($row['image']) && !wp_attachment_is_image($row['image'])) return archpanel2_error('A foto da variação precisa ser uma imagem.', 422, ['variations' => 'Foto inválida.']);
        $sku = (string) ($row['sku'] ?? '');
        if ($sku === '') continue;
        if (in_array(mb_strtolower($sku), $skus, true) || !wc_product_has_unique_sku($id, $sku)) return archpanel2_error('SKU repetido: ' . $sku, 422, ['variations' => 'SKU repetido.']);
        $skus[] = mb_strtolower($sku);
    }
    return true;
}

/** Faixa usual de uma medida de pacote, na unidade da loja. Fora dela só avisa. */
function ap2_ship_dim_range(): array {
    return ['m' => [0.01, 1], 'mm' => [10, 1000]][(string) get_option('woocommerce_dimension_unit')] ?? [1, 100];
}
/** Problemas de dados de frete de um produto físico. */
function ap2_ship_data_issues(WC_Product $p): array {
    if ($p->is_virtual()) return [];
    $out = [];
    $dims = [(float) $p->get_length(), (float) $p->get_width(), (float) $p->get_height()];
    $kg = (float) wc_get_weight((float) $p->get_weight(), 'kg');
    [$low, $high] = ap2_ship_dim_range();
    if ($kg <= 0) $out[] = 'Sem peso';
    elseif ($kg > 5 || $kg < 0.03) $out[] = 'Peso suspeito';
    if (min($dims) <= 0) $out[] = 'Sem medidas da embalagem';
    elseif (min($dims) < $low || max($dims) > $high) $out[] = 'Medidas suspeitas';
    return $out;
}
/** Cotação do produto salvo, pelas mesmas regras do carrinho. Não cria pedido nem toca no carrinho de ninguém. */
function ap2_ship_simulate(WC_Product $p, string $postcode): array|WP_Error {
    $cep = preg_replace('/\D/', '', $postcode);
    if (strlen($cep) !== 8) return archpanel2_error('Informe um CEP com 8 números.', 422, ['postcode' => 'CEP incompleto.']);
    if ($p->is_type('variable')) {
        $child = null;
        foreach ($p->get_children() as $id) { $v = wc_get_product($id); if ($v && $v->is_purchasable()) { $child = $v; break; } }
        if (!$child) return archpanel2_error('Salve ao menos uma variação com preço para simular.');
        $p = $child;
    }
    $price = (float) $p->get_price();
    $package = ['contents' => ['sim' => ['data' => $p, 'quantity' => 1, 'product_id' => $p->get_parent_id() ?: $p->get_id(), 'variation_id' => $p->get_parent_id() ? $p->get_id() : 0, 'line_total' => $price]],
        'contents_cost' => $price, 'cart_subtotal' => $price, 'applied_coupons' => [], 'user' => ['ID' => 0], 'destination' => ['country' => 'BR', 'state' => '', 'postcode' => $cep, 'city' => '', 'address' => '', 'address_2' => '']];
    // O método do Melhor Envio lê os itens do carrinho: monta um carrinho temporário só em memória.
    if (function_exists('wc_load_cart')) wc_load_cart();
    $cart = WC()->cart;
    if (!$cart) return archpanel2_error('Não foi possível simular agora.');
    $before = $cart->cart_contents;
    $cart->cart_contents = $package['contents'];
    try { $rates = WC()->shipping()->calculate_shipping_for_package($package, 'archpanel_sim')['rates'] ?? []; } finally { $cart->cart_contents = $before; WC()->session && WC()->session->set('shipping_for_package_archpanel_sim', null); }
    if (!$rates) return ['message' => 'Nenhuma forma de entrega para este CEP. Confira peso, medidas e as transportadoras habilitadas.'];
    return ['message' => implode(' · ', array_map(static fn($r) => $r->get_label() . ': ' . ap2_money((float) $r->get_cost()), $rates))];
}

function ap2_product_apply(WC_Product $p, array $data): WP_Error|int {
    $check = ap2_product_check($p, $data);
    if (is_wp_error($check)) return $check;
    $creating = !$p->get_id();
    foreach (['name', 'short_description', 'description', 'sku', 'weight', 'length', 'width', 'height'] as $key) if (array_key_exists($key, $data)) $p->{"set_$key"}($data[$key]);
    if (!empty($data['slug'])) $p->set_slug(sanitize_title($data['slug']));
    if (isset($data['status'])) {
        if (in_array($data['status'], ['publish', 'private'], true) && !current_user_can('publish_products')) return archpanel2_error('Você não pode publicar produtos.', 403);
        $p->set_status($data['status']);
    }
    $regular = $data['regular_price'] ?? $p->get_regular_price('edit');
    $sale = $data['sale_price'] ?? $p->get_sale_price('edit');
    if ($sale !== '' && $regular !== '' && (float) $sale >= (float) $regular) return archpanel2_error('O preço promocional precisa ser menor que o preço.', 422, ['sale_price' => 'Maior ou igual ao preço.']);
    foreach (['regular_price', 'sale_price'] as $key) if (array_key_exists($key, $data)) $p->{"set_$key"}($data[$key]);
    if (isset($data['manage_stock'])) $p->set_manage_stock($data['manage_stock']);
    if (array_key_exists('stock_quantity', $data) && $p->get_manage_stock()) $p->set_stock_quantity($data['stock_quantity'] === '' ? 0 : (int) $data['stock_quantity']);
    if (isset($data['stock_status']) && !$p->get_manage_stock()) $p->set_stock_status($data['stock_status']);
    if (isset($data['categories'])) $p->set_category_ids(array_map('intval', $data['categories']));
    if (isset($data['tags'])) $p->set_tag_ids(array_map('intval', $data['tags']));
    if (isset($data['shipping_class'])) $p->set_shipping_class_id((int) $data['shipping_class']);
    if (isset($data['image'])) {
        if ($data['image'] && !wp_attachment_is_image($data['image'])) return archpanel2_error('Escolha um arquivo de imagem.', 422, ['image' => 'Não é imagem.']);
        $p->set_image_id($data['image'] ?: '');
    }
    if (isset($data['gallery'])) $p->set_gallery_image_ids(array_filter($data['gallery'], 'wp_attachment_is_image'));
    foreach (['upsell_ids', 'cross_sell_ids'] as $key) if (isset($data[$key])) $p->{"set_$key"}(array_values(array_diff($data[$key], [$p->get_id()])));
    if (isset($data['attributes'])) $p->set_attributes(ap2_product_attributes($p, $data['attributes']));
    $id = $p->save();
    if (isset($data['brands']) && taxonomy_exists('product_brand')) wp_set_object_terms($id, array_map('intval', $data['brands']), 'product_brand');
    // Produto novo com variações: gera as combinações dos atributos marcados, para já editar preço, foto e peso de cada uma.
    if ($creating && $p->is_type('variable') && !empty($data['attributes'])) {
        WC_Data_Store::load('product')->create_all_product_variations($p, 100);
        WC_Product_Variable::sync($id);
    }
    if (isset($data['variations']) && !$creating) {
        $children = $p->get_children();
        foreach ($data['variations'] as $row) {
            if (!in_array((int) $row['id'], $children, true)) return archpanel2_error('Variação não pertence a este produto.', 422);
            $v = wc_get_product((int) $row['id']);
            if (($row['sale_price'] ?? '') !== '' && (float) $row['sale_price'] >= (float) ($row['regular_price'] ?? 0)) return archpanel2_error('Preço promocional da variação precisa ser menor que o preço.', 422);
            $v->set_sku($row['sku'] ?? '');
            if (array_key_exists('image', $row)) $v->set_image_id($row['image'] ?: '');
            foreach (['weight', 'length', 'width', 'height'] as $key) if (array_key_exists($key, $row)) $v->{"set_$key"}($row[$key]);
            $v->set_regular_price($row['regular_price'] ?? '');
            $v->set_sale_price($row['sale_price'] ?? '');
            $quantity = $row['stock_quantity'] ?? '';
            $v->set_manage_stock($quantity !== '');
            if ($quantity !== '') $v->set_stock_quantity((int) $quantity);
            $v->set_status(!empty($row['enabled']) ? 'publish' : 'private');
            $v->save();
        }
        WC_Product_Variable::sync($id);
    }
    return $id;
}

/** Cadastro guiado: etapas, dicas e conferência final. Etapas "saved" só existem depois do produto criado (precisam das variações). */
function ap2_product_wizard(): array {
    $weight = (string) get_option('woocommerce_weight_unit');
    $dim = (string) get_option('woocommerce_dimension_unit');
    $units = ($weight === 'kg' ? 'Peso em quilos (kg)' : 'Atenção: sua loja usa "' . $weight . '" para peso. Para usar kg, altere em Produtos e estoque.') . ' Medidas em ' . $dim . '.';
    $simple = ['type' => 'simple'];
    $variable = ['type' => 'variable'];
    return ['steps' => [
        ['id' => 'basico', 'title' => 'O produto', 'intro' => 'Comece pelo básico: como o cliente vai encontrar e entender o que você vende.', 'keys' => ['name', 'type', 'categories', 'brands', 'tags'],
            'tips' => ['Use um nome claro, com o tipo do produto (ex.: "Camiseta Polo Slim Azul").', 'Escolha "Com variações" se ele muda de tamanho, cor ou modelo.', 'Etiquetas ajudam na busca: coloque as palavras que o cliente usaria.']],
        ['id' => 'descricao', 'title' => 'Descrição', 'intro' => 'Conte o que o cliente precisa saber para decidir a compra.', 'keys' => ['short_description', 'description'],
            'tips' => ['O resumo aparece ao lado da foto: 2 ou 3 linhas com o principal ganho.', 'Na descrição completa, informe material, medidas, cuidados e o que acompanha.']],
        ['id' => 'fotos', 'title' => 'Fotos', 'intro' => 'Foto boa vende mais. Adicione a principal e outras de ângulos diferentes.', 'keys' => ['image', 'gallery'],
            'tips' => ['A principal deve mostrar o produto inteiro, em fundo limpo.', 'Na galeria, mostre detalhes, costas e o produto em uso.']],
        ['id' => 'preco', 'title' => 'Preço e estoque', 'intro' => 'Defina quanto custa e quantas unidades você tem.', 'keys' => ['regular_price', 'sale_price', 'sku', 'manage_stock', 'stock_quantity', 'stock_status'], 'showIf' => $simple,
            'tips' => ['Preço promocional precisa ser menor que o preço normal.', 'Ligue "Controlar quantidade" para a loja avisar quando acabar.']],
        ['id' => 'atributos', 'title' => 'Opções do produto', 'intro' => 'Informe as opções (ex.: Tamanho: P, M, G). Cada combinação vira uma variação, com preço, foto e peso próprios.', 'keys' => ['attributes'], 'showIf' => $variable,
            'tips' => ['Marque "Gera variações" nas opções que mudam o produto (tamanho, cor).', 'Digite as opções separadas por vírgula.']],
        ['id' => 'entrega', 'title' => 'Entrega', 'intro' => 'Peso e medidas da embalagem alimentam o cálculo do frete e a emissão de etiquetas dos Correios e transportadoras.', 'keys' => ['weight', 'length', 'width', 'height', 'shipping_class'],
            'tips' => [$units, 'Pese o produto já embalado. Sem peso e medidas o frete não é calculado e a etiqueta de envio fica incompleta.', 'A classe de entrega só é necessária se você tem regras de frete diferentes para este produto.']],
        ['id' => 'variacoes', 'title' => 'Variações', 'intro' => 'Agora ajuste cada combinação: foto própria, preço, estoque e peso. O que ficar vazio usa o do produto.', 'keys' => ['variations'], 'showIf' => $variable, 'stage' => 'saved',
            'tips' => ['Cada variação pode ter a sua foto: ela troca quando o cliente escolhe a opção.', 'Desative combinações que você não vende.']],
        ['id' => 'relacionados', 'title' => 'Vender mais', 'intro' => 'Opcional: sugira produtos que combinam com este.', 'keys' => ['upsell_ids', 'cross_sell_ids'], 'optional' => true,
            'tips' => ['"Sugerir no lugar" aparece na página do produto; "Comprar junto" aparece no carrinho.']],
        ['id' => 'revisao', 'title' => 'Revisar e publicar', 'intro' => 'Confira o que falta e escolha se publica agora ou guarda como rascunho.', 'keys' => ['status'], 'review' => true,
            'checks' => [
                ['label' => 'Nome do produto', 'field' => 'name', 'level' => 'required', 'hint' => 'Dê um nome ao produto.'],
                ['label' => 'Categoria', 'field' => 'categories', 'level' => 'warn', 'hint' => 'Sem categoria o cliente não acha o produto pelo menu.'],
                ['label' => 'Foto principal', 'field' => 'image', 'level' => 'warn', 'hint' => 'Produtos com foto vendem mais.'],
                ['label' => 'Descrição', 'field' => 'description', 'level' => 'warn', 'hint' => 'Explique o produto para o cliente decidir.'],
                ['label' => 'Preço', 'field' => 'regular_price', 'level' => 'required', 'hint' => 'Defina o preço para poder publicar.', 'showIf' => $simple],
                ['label' => 'Preço em todas as variações', 'field' => 'variations', 'sub' => 'regular_price', 'level' => 'required', 'hint' => 'Há variações sem preço.', 'showIf' => $variable],
                ['label' => 'Foto em todas as variações', 'field' => 'variations', 'sub' => 'image', 'level' => 'warn', 'hint' => 'Variações sem foto usam a principal.', 'showIf' => $variable],
                ['label' => 'Peso (frete e etiqueta)', 'field' => 'weight', 'level' => 'warn', 'hint' => 'Sem peso o frete não calcula.'],
                ['label' => 'Medidas da embalagem', 'field' => 'length', 'level' => 'warn', 'hint' => 'Necessárias para calcular o frete e emitir a etiqueta.'],
            ]],
    ]];
}

archpanel2_resource([
    'id' => 'produtos', 'wizard' => 'ap2_product_wizard', 'editor' => ['tabs' => true, 'publish' => true], 'label' => 'Produtos', 'singular' => 'Produto', 'module' => 'Catálogo', 'icon' => 'box', 'order' => 10,
    'help' => 'Cadastre, precifique e controle o estoque.',
    'caps' => ['list' => 'edit_products', 'create' => 'edit_products', 'update' => 'edit_products', 'delete' => 'delete_products'],
    'object_cap' => static fn(string $verb, string $id) => !get_post((int) $id) || current_user_can($verb === 'delete' ? 'delete_post' : 'edit_post', (int) $id),
    'columns' => [['key' => 'image', 'label' => '', 'type' => 'image'], ['key' => 'name', 'label' => 'Produto'], ['key' => 'sku', 'label' => 'SKU'], ['key' => 'price', 'label' => 'Preço'], ['key' => 'stock', 'label' => 'Estoque'], ['key' => 'status', 'label' => 'Situação', 'type' => 'status']],
    'filters' => static fn() => [
        ['key' => 'status', 'label' => 'Situação', 'options' => archpanel2_options(['publish' => 'Publicados', 'draft' => 'Rascunhos', 'pending' => 'Em revisão', 'private' => 'Privados', 'trash' => 'Lixeira'])],
        ['key' => 'stock', 'label' => 'Estoque', 'options' => archpanel2_options(['instock' => 'Em estoque', 'outofstock' => 'Esgotados', 'onbackorder' => 'Sob encomenda'])],
        ['key' => 'category', 'label' => 'Categoria', 'options' => ap2_terms_options('product_cat')],
    ],
    'summary' => static function (): array {
        $own = current_user_can('edit_others_products') ? [] : ['author' => get_current_user_id()];
        $out = [];
        foreach ([['Publicados', 'Na loja', ['status' => 'publish', 'stock' => '']], ['Rascunhos', 'Concluir', ['status' => 'draft', 'stock' => '']], ['Esgotados', 'Revisar', ['status' => '', 'stock' => 'outofstock']]] as [$label, $note, $set]) {
            $args = $own + ['limit' => 1, 'paginate' => true, 'return' => 'ids', 'status' => $set['status'] ?: ['publish', 'draft', 'pending', 'private']];
            if ($set['stock'] !== '') $args['stock_status'] = $set['stock'];
            $out[] = ['label' => $label, 'value' => (string) (int) wc_get_products($args)->total, 'note' => $note, 'set' => $set];
        }
        return $out;
    },
    'list' => static function (array $q): array {
        $args = ['limit' => $q['per_page'], 'page' => $q['page'], 'paginate' => true, 'orderby' => 'date', 'order' => 'DESC', 'status' => $q['filters']['status'] ?? ['publish', 'draft', 'pending', 'private']];
        if (!current_user_can('edit_others_products')) $args['author'] = get_current_user_id();
        if (isset($q['filters']['stock'])) $args['stock_status'] = $q['filters']['stock'];
        if (isset($q['filters']['category'])) { $term = get_term((int) $q['filters']['category'], 'product_cat'); if ($term) $args['category'] = [$term->slug]; }
        if ($q['search'] !== '') $args['include'] = WC_Data_Store::load('product')->search_products($q['search'], '', false, true) ?: [0];
        $result = wc_get_products($args);
        $statuses = ['publish' => 'Publicado', 'draft' => 'Rascunho', 'pending' => 'Em revisão', 'private' => 'Privado', 'trash' => 'Lixeira'];
        return ['total' => (int) $result->total, 'items' => array_map(static fn($p) => [
            'id' => (string) $p->get_id(), 'image' => (string) wp_get_attachment_image_url($p->get_image_id(), 'thumbnail'), 'name' => $p->get_name(), 'sku' => $p->get_sku(),
            'price' => $p->is_type('variable') ? 'a partir de ' . ap2_money($p->get_price()) : ap2_money($p->get_price()),
            'stock' => $p->get_manage_stock() ? (string) $p->get_stock_quantity() . ' un.' : ($p->is_in_stock() ? 'Disponível' : 'Esgotado'),
            'status' => $statuses[$p->get_status()] ?? $p->get_status(),
        ], $result->products)];
    },
    'defaults' => ['type' => 'simple', 'status' => 'draft', 'manage_stock' => false, 'stock_status' => 'instock'],
    'fields' => 'ap2_product_fields',
    'get' => static function (string $id): array|WP_Error {
        $p = ap2_product($id);
        if (is_wp_error($p)) return $p;
        $links = $p->get_status() === 'publish' ? [['label' => 'Ver na loja', 'url' => $p->get_permalink(), 'external' => true]] : [];
        $links[] = ['label' => 'Editor do WooCommerce', 'legacy' => 'post.php?post=' . $p->get_id() . '&action=edit'];
        return ap2_product_values($p) + ['_title' => $p->get_name(), '_links' => $links, '_has_previous' => (bool) $p->get_meta('_archpanel2_previous')];
    },
    'create' => static function (array $data): int|WP_Error {
        $p = ($data['type'] ?? 'simple') === 'variable' ? new WC_Product_Variable() : new WC_Product_Simple();
        $p->set_status('draft');
        return ap2_product_apply($p, $data);
    },
    'update' => static function (string $id, array $data): true|WP_Error {
        $p = ap2_product($id);
        if (is_wp_error($p)) return $p;
        $before = ap2_product_values($p);
        $check = ap2_product_check($p, $data);
        if (is_wp_error($check)) return $check;
        if (isset($data['type']) && $data['type'] !== $p->get_type()) {
            $class = WC_Product_Factory::get_product_classname($p->get_id(), $data['type']);
            wp_set_object_terms($p->get_id(), $data['type'], 'product_type');
            $p = new $class($p->get_id());
        }
        $keys = array_flip(array_intersect(['name', 'status', 'short_description', 'description', 'sku', 'regular_price', 'sale_price', 'categories', 'tags'], array_keys($data)));
        $result = ap2_product_apply($p, $data);
        if (is_wp_error($result)) return $result;
        $fresh = wc_get_product((int) $id);
        if ($keys) $fresh->update_meta_data('_archpanel2_previous', ['before' => array_intersect_key($before, $keys), 'after' => array_intersect_key(ap2_product_values($fresh), $keys)]);
        else $fresh->delete_meta_data('_archpanel2_previous');
        $fresh->save_meta_data();
        return true;
    },
    'delete' => static function (string $id): true|WP_Error {
        $p = ap2_product($id);
        if (is_wp_error($p)) return $p;
        return $p->delete($p->get_status() === 'trash') ? true : archpanel2_error('Não foi possível excluir.');
    },
    'actions' => [
        'simular-frete' => ['label' => 'Simular frete', 'fields' => [['key' => 'postcode', 'label' => 'CEP do cliente', 'type' => 'text', 'required' => true, 'max' => 9, 'help' => 'Usa o peso e as medidas já salvos.']],
            'run' => static function (string $id, array $data) {
                $p = ap2_product($id);
                return is_wp_error($p) ? $p : ap2_ship_simulate($p, (string) ($data['postcode'] ?? ''));
            }],
        'publicar' => ['label' => 'Aprovar e publicar', 'featured' => true, 'cap' => 'publish_products', 'bulk' => true, 'visible' => static fn($v) => in_array($v['status'], ['draft', 'pending'], true),
            'run' => static function (string $id) {
                $p = ap2_product($id);
                if (is_wp_error($p)) return $p;
                if ($p->get_name() === '' || ($p->is_type('simple') && $p->get_regular_price() === '')) return archpanel2_error('Defina nome e preço antes de publicar.');
                $p->update_meta_data('_archpanel2_previous', ['before' => ['status' => $p->get_status()], 'after' => ['status' => 'publish']]);
                $p->set_status('publish');
                $p->save();
                return true;
            }],
        'rascunho' => ['label' => 'Mudar para rascunho', 'featured' => true, 'cap' => 'edit_products', 'bulk' => true, 'visible' => static fn($v) => !in_array($v['status'], ['draft', 'trash'], true),
            'run' => static function (string $id) { $p = ap2_product($id); if (is_wp_error($p)) return $p; $p->set_status('draft'); $p->save(); return true; }],
        'reverter' => ['label' => 'Reverter última alteração', 'cap' => 'edit_products', 'confirm' => 'Restaurar nome, textos, preços, situação e categorias anteriores?', 'visible' => static fn($v) => !empty($v['_has_previous']),
            'run' => static function (string $id) {
                $p = ap2_product($id);
                if (is_wp_error($p)) return $p;
                $previous = (array) $p->get_meta('_archpanel2_previous');
                if (empty($previous['before'])) return archpanel2_error('Não há alteração para reverter.', 409);
                $now = ap2_product_values($p);
                foreach ((array) ($previous['after'] ?? []) as $key => $value) if (($now[$key] ?? null) != $value) return archpanel2_error('O produto mudou depois dessa alteração; reverter apagaria a mudança mais nova.', 409);
                $result = ap2_product_apply($p, $previous['before']);
                if (is_wp_error($result)) return $result;
                $p->delete_meta_data('_archpanel2_previous');
                $p->save_meta_data();
                return true;
            }],
        'gerar-variacoes' => ['label' => 'Gerar variações', 'cap' => 'edit_products', 'visible' => static fn($v) => $v['type'] === 'variable',
            'run' => static function (string $id) {
                $p = ap2_product($id);
                if (is_wp_error($p)) return $p;
                $count = (int) WC_Data_Store::load('product')->create_all_product_variations($p, 100);
                WC_Product_Variable::sync($p->get_id());
                return ['message' => $count . ' variação(ões) criada(s).'];
            }],
        'estoque' => ['label' => 'Ajustar estoque', 'featured' => true, 'cap' => 'edit_products', 'bulk' => true, 'visible' => static fn($v) => $v['type'] === 'simple',
            'fields' => [['key' => 'quantity', 'label' => 'Quantidade em estoque', 'type' => 'integer', 'required' => true, 'min' => 0]],
            'run' => static function (string $id, array $data) {
                $p = ap2_product($id);
                if (is_wp_error($p)) return $p;
                if (!$p->is_type('simple')) return archpanel2_error('Ajuste o estoque nas variações.');
                $p->set_manage_stock(true);
                $p->set_stock_quantity((int) $data['quantity']);
                $p->save();
                return true;
            }],
        'restaurar' => ['label' => 'Restaurar da lixeira', 'cap' => 'delete_products', 'bulk' => true, 'visible' => static fn($v) => $v['status'] === 'trash',
            'run' => static fn(string $id) => wp_untrash_post((int) $id) ? true : archpanel2_error('Não foi possível restaurar.')],
        'lixeira' => ['label' => 'Mover para a lixeira', 'cap' => 'delete_products', 'bulk' => true, 'danger' => true, 'confirm' => 'Mover para a lixeira?', 'visible' => static fn($v) => $v['status'] !== 'trash',
            'run' => static function (string $id) { $p = ap2_product($id); if (is_wp_error($p)) return $p; if (!current_user_can('delete_post', (int) $id)) return archpanel2_error('Sem permissão.', 403); $p->delete(false); return true; }],
    ],
]);

/* ---------- Taxonomias (usadas por catálogo e conteúdo) ---------- */
function ap2_taxonomy_resource(string $screen, string $taxonomy, string $label, string $singular, string $module, int $order, string $manage): void {
    $hierarchical = $taxonomy === 'product_cat' || $taxonomy === 'category';
    $fields = static function (?string $id) use ($taxonomy, $hierarchical): array {
        $fields = [['key' => 'name', 'label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 150], ['key' => 'slug', 'label' => 'Endereço (slug)', 'type' => 'text', 'max' => 150], ['key' => 'description', 'label' => 'Descrição', 'type' => 'textarea']];
        if ($hierarchical) $fields[] = ['key' => 'parent', 'label' => 'Categoria superior', 'type' => 'select', 'options' => array_merge([['value' => '0', 'label' => 'Nenhuma']], array_values(array_filter(ap2_terms_options($taxonomy), static fn($o) => $o['value'] !== (string) $id)))];
        return $fields;
    };
    $term = static function (string $id) use ($taxonomy) {
        $term = get_term((int) $id, $taxonomy);
        return $term && !is_wp_error($term) ? $term : archpanel2_error('Registro não encontrado.', 404);
    };
    archpanel2_resource([
        'id' => $screen, 'label' => $label, 'singular' => $singular, 'module' => $module, 'icon' => 'tag', 'order' => $order,
        'caps' => ['list' => $manage, 'create' => $manage, 'update' => $manage, 'delete' => $manage],
        'columns' => [['key' => 'name', 'label' => 'Nome'], ['key' => 'slug', 'label' => 'Endereço'], ['key' => 'count', 'label' => 'Usos']],
        'list' => static function (array $q) use ($taxonomy): array {
            $base = ['taxonomy' => $taxonomy, 'hide_empty' => false, 'search' => $q['search']];
            $terms = get_terms($base + ['number' => $q['per_page'], 'offset' => ($q['page'] - 1) * $q['per_page']]);
            return ['total' => (int) wp_count_terms($base), 'items' => array_map(static fn($t) => ['id' => (string) $t->term_id, 'name' => html_entity_decode($t->name, ENT_QUOTES, 'UTF-8'), 'slug' => $t->slug, 'count' => (string) $t->count], is_wp_error($terms) ? [] : $terms)];
        },
        'fields' => $fields, 'defaults' => $hierarchical ? ['parent' => '0'] : [],
        'get' => static function (string $id) use ($term, $hierarchical) {
            $t = $term($id);
            if (is_wp_error($t)) return $t;
            return ['name' => html_entity_decode($t->name, ENT_QUOTES, 'UTF-8'), 'slug' => $t->slug, 'description' => $t->description, '_title' => $t->name] + ($hierarchical ? ['parent' => (string) $t->parent] : []);
        },
        'create' => static function (array $data) use ($taxonomy) {
            $result = wp_insert_term($data['name'], $taxonomy, ['slug' => $data['slug'] ?? '', 'description' => $data['description'] ?? '', 'parent' => (int) ($data['parent'] ?? 0)]);
            return is_wp_error($result) ? archpanel2_error($result->get_error_message()) : (int) $result['term_id'];
        },
        'update' => static function (string $id, array $data) use ($taxonomy) {
            if (isset($data['parent'])) $data['parent'] = (int) $data['parent'];
            $result = wp_update_term((int) $id, $taxonomy, $data);
            return is_wp_error($result) ? archpanel2_error($result->get_error_message()) : true;
        },
        'delete' => static function (string $id) use ($taxonomy) {
            $result = wp_delete_term((int) $id, $taxonomy);
            return $result === true ? true : archpanel2_error('Não foi possível excluir (a categoria padrão não pode ser removida).');
        },
    ]);
}
ap2_taxonomy_resource('categorias-de-produto', 'product_cat', 'Categorias de produto', 'Categoria', 'Catálogo', 12, 'manage_product_terms');
ap2_taxonomy_resource('tags-de-produto', 'product_tag', 'Tags de produto', 'Tag', 'Catálogo', 13, 'manage_product_terms');

/* ---------- Qualidade do catálogo (somente leitura; correções no cadastro) ---------- */
archpanel2_view([
    'id' => 'qualidade-do-catalogo', 'label' => 'Qualidade do catálogo', 'module' => 'Catálogo', 'icon' => 'check', 'order' => 14, 'cap' => 'edit_products',
    'help' => 'Diagnóstico por regras claras: impeditivos (atrapalham vender ou cotar) separados de recomendações. Só aponta; nada é corrigido em massa e preço e estoque nunca são alterados.',
    'filters' => static fn() => [...ap2_mc_filters(), ['key' => 'sev', 'label' => 'Gravidade', 'options' => archpanel2_options(['block' => 'Impeditivos', 'advice' => 'Recomendações'])], ['key' => 'rule', 'label' => 'Regra', 'options' => archpanel2_options(array_map(static fn($r) => $r[0], AP2_CQ_RULES))]],
    'blocks' => 'ap2_cq_blocks',
    'actions' => static fn() => (ap2_mc_access() ? ['consultar-google'=>['label'=>'Consultar Google','cap'=>'manage_woocommerce','run'=>'ap2_mc_refresh']] : []) + ['revalidar' => ['label' => 'Revalidar agora', 'cap' => 'edit_products', 'run' => static function ($d) { $n = ap2_cq_scan(true); return ['message' => 'Revalidados ' . $n . ' produto(s).']; }]],
]);
