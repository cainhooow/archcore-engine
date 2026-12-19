<?php
/**
 * Administração do WooCommerce sem wp-admin: marcas, atributos, impostos, reembolsos, checkout/contas/privacidade,
 * páginas, ações agendadas, logs, webhooks e chaves de API (sem exibir ou criar segredos).
 */
defined('ABSPATH') || exit;
if (!function_exists('WC')) return;

/* ---------- Marcas ---------- */
if (taxonomy_exists('product_brand')) ap2_taxonomy_resource('marcas', 'product_brand', 'Marcas', 'Marca', 'Catálogo', 13, 'manage_product_terms');

/* ---------- Atributos globais ---------- */
function ap2_attr_find(string $id): ?object {
    foreach (wc_get_attribute_taxonomies() as $a) if ((string) $a->attribute_id === $id) return $a;
    return null;
}
function ap2_attr_terms(object $a): array {
    $t = get_terms(['taxonomy' => wc_attribute_taxonomy_name($a->attribute_name), 'hide_empty' => false, 'number' => 500, 'fields' => 'names']);
    return is_wp_error($t) ? [] : array_map('wp_specialchars_decode', $t);
}
archpanel2_resource([
    'id' => 'atributos', 'label' => 'Atributos e valores', 'singular' => 'Atributo', 'module' => 'Catálogo', 'icon' => 'tag', 'order' => 14,
    'help' => 'Características usadas nas variações (Tamanho, Cor). Os valores listados aqui ficam disponíveis em todos os produtos.',
    'caps' => ['list' => 'manage_product_terms', 'create' => 'manage_product_terms', 'update' => 'manage_product_terms', 'delete' => 'manage_product_terms'],
    'columns' => [['key' => 'name', 'label' => 'Atributo'], ['key' => 'slug', 'label' => 'Identificador'], ['key' => 'values', 'label' => 'Valores']],
    'list' => static function (array $q): array {
        $items = [];
        foreach (wc_get_attribute_taxonomies() as $a) {
            if ($q['search'] !== '' && stripos($a->attribute_label . $a->attribute_name, $q['search']) === false) continue;
            $terms = ap2_attr_terms($a);
            $items[] = ['id' => (string) $a->attribute_id, 'name' => $a->attribute_label, 'slug' => $a->attribute_name, 'values' => implode(', ', array_slice($terms, 0, 8)) . (count($terms) > 8 ? '…' : '')];
        }
        return ['total' => count($items), 'items' => array_slice($items, ($q['page'] - 1) * $q['per_page'], $q['per_page'])];
    },
    'fields' => static fn() => [
        ['key' => 'name', 'label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 100],
        ['key' => 'slug', 'label' => 'Identificador', 'type' => 'text', 'max' => 28, 'help' => 'Letras minúsculas sem acento. Em branco: gerado do nome. Não muda depois de criado.'],
        ['key' => 'orderby', 'label' => 'Ordem dos valores', 'type' => 'select', 'options' => archpanel2_options(['menu_order' => 'Personalizada', 'name' => 'Nome', 'name_num' => 'Nome (numérico)', 'id' => 'Criação'])],
        ['key' => 'archives', 'label' => 'Ativar página de listagem por este atributo', 'type' => 'boolean'],
        ['key' => 'terms', 'label' => 'Valores', 'type' => 'tags', 'help' => 'Digite e pressione Enter. Remover um valor aqui o retira dos produtos.'],
    ],
    'defaults' => ['name' => '', 'slug' => '', 'orderby' => 'menu_order', 'archives' => false, 'terms' => []],
    'get' => static function (string $id) {
        $a = ap2_attr_find($id);
        return $a ? ['name' => $a->attribute_label, 'slug' => $a->attribute_name, 'orderby' => $a->attribute_orderby, 'archives' => (bool) $a->attribute_public, 'terms' => ap2_attr_terms($a), '_title' => $a->attribute_label] : archpanel2_error('Atributo não encontrado.', 404);
    },
    'create' => static function (array $d) {
        $r = wc_create_attribute(['name' => $d['name'], 'slug' => sanitize_title($d['slug'] ?? '') ?: sanitize_title($d['name']), 'type' => 'select', 'order_by' => $d['orderby'] ?? 'menu_order', 'has_archives' => !empty($d['archives'])]);
        if (is_wp_error($r)) return archpanel2_error($r->get_error_message(), 422);
        ap2_attr_sync_terms((int) $r, $d['terms'] ?? []);
        return (string) $r;
    },
    'update' => static function (string $id, array $d) {
        $a = ap2_attr_find($id);
        if (!$a) return archpanel2_error('Atributo não encontrado.', 404);
        $r = wc_update_attribute((int) $id, ['name' => $d['name'], 'slug' => $a->attribute_name, 'type' => $a->attribute_type, 'order_by' => $d['orderby'] ?? $a->attribute_orderby, 'has_archives' => !empty($d['archives'])]);
        if (is_wp_error($r)) return archpanel2_error($r->get_error_message(), 422);
        if (array_key_exists('terms', $d)) ap2_attr_sync_terms((int) $id, $d['terms']);
        return true;
    },
    'delete' => static function (string $id) {
        if (!ap2_attr_find($id)) return archpanel2_error('Atributo não encontrado.', 404);
        return wc_delete_attribute((int) $id) ? true : archpanel2_error('Não foi possível remover.', 409);
    },
]);
function ap2_attr_sync_terms(int $id, array $names): void {
    $a = ap2_attr_find((string) $id);
    if (!$a) return;
    $tax = wc_attribute_taxonomy_name($a->attribute_name);
    if (!taxonomy_exists($tax)) register_taxonomy($tax, 'product', ['hierarchical' => false]);
    $want = array_values(array_unique(array_map('trim', $names)));
    $have = get_terms(['taxonomy' => $tax, 'hide_empty' => false, 'number' => 0]);
    $haveNames = [];
    foreach (is_wp_error($have) ? [] : $have as $t) { $haveNames[mb_strtolower(wp_specialchars_decode($t->name))] = $t; }
    foreach ($want as $n) if ($n !== '' && !isset($haveNames[mb_strtolower($n)])) wp_insert_term($n, $tax);
    $wantLower = array_map('mb_strtolower', $want);
    foreach ($haveNames as $lower => $t) if (!in_array($lower, $wantLower, true)) wp_delete_term($t->term_id, $tax);
}

/* ---------- Impostos ---------- */
function ap2_tax_classes(): array { return ['' => 'Padrão'] + array_combine(array_map('sanitize_title', WC_Tax::get_tax_classes()), WC_Tax::get_tax_classes()); }
ap2_option_settings(['id' => 'impostos-opcoes', 'label' => 'Impostos: opções', 'module' => 'Impostos', 'icon' => 'tag', 'order' => 50, 'cap' => 'manage_woocommerce',
    'help' => 'Se e como a loja calcula e mostra impostos. As alíquotas ficam em "Alíquotas".'], [
    'calc' => ['woocommerce_calc_taxes', ['label' => 'Calcular impostos', 'type' => 'boolean']],
    'incl' => ['woocommerce_prices_include_tax', ['label' => 'Preços cadastrados já incluem imposto', 'type' => 'boolean']],
    'based' => ['woocommerce_tax_based_on', ['label' => 'Calcular com base em', 'type' => 'select', 'options' => archpanel2_options(['shipping' => 'Endereço de entrega', 'billing' => 'Endereço de cobrança', 'base' => 'Endereço da loja'])]],
    'ship_class' => ['woocommerce_shipping_tax_class', static fn() => ['label' => 'Classe de imposto do frete', 'type' => 'select', 'options' => archpanel2_options(['inherit' => 'Mesma dos itens do carrinho'] + ap2_tax_classes())]],
    'round' => ['woocommerce_tax_round_at_subtotal', ['label' => 'Arredondar no subtotal, não por item', 'type' => 'boolean']],
    'shop' => ['woocommerce_tax_display_shop', ['label' => 'Preços na loja', 'type' => 'select', 'options' => archpanel2_options(['incl' => 'Com imposto', 'excl' => 'Sem imposto'])]],
    'cart' => ['woocommerce_tax_display_cart', ['label' => 'Preços no carrinho e checkout', 'type' => 'select', 'options' => archpanel2_options(['incl' => 'Com imposto', 'excl' => 'Sem imposto'])]],
    'total' => ['woocommerce_tax_total_display', ['label' => 'Mostrar o total de impostos', 'type' => 'select', 'options' => archpanel2_options(['itemized' => 'Item por item', 'single' => 'Em uma só linha'])]],
    'suffix' => ['woocommerce_price_display_suffix', ['label' => 'Texto após o preço', 'type' => 'text', 'max' => 100]],
]);
archpanel2_resource([
    'id' => 'impostos-classes', 'label' => 'Classes de imposto', 'singular' => 'Classe', 'module' => 'Impostos', 'icon' => 'tag', 'order' => 51,
    'caps' => ['list' => 'manage_woocommerce', 'create' => 'manage_woocommerce', 'delete' => 'manage_woocommerce'],
    'columns' => [['key' => 'name', 'label' => 'Classe'], ['key' => 'slug', 'label' => 'Identificador']],
    'list' => static function (array $q): array {
        $items = [['id' => 'padrao', 'name' => 'Padrão (não removível)', 'slug' => '—']];
        foreach (WC_Tax::get_tax_class_slugs() as $slug) $items[] = ['id' => $slug, 'name' => WC_Tax::get_tax_classes()[array_search($slug, WC_Tax::get_tax_class_slugs(), true)] ?? $slug, 'slug' => $slug];
        return ['total' => count($items), 'items' => $items];
    },
    'fields' => [['key' => 'name', 'label' => 'Nome da classe', 'type' => 'text', 'required' => true, 'max' => 100]],
    'defaults' => ['name' => ''],
    'get' => static fn(string $id) => ['name' => $id, '_title' => $id],
    'create' => static function (array $d) {
        $r = WC_Tax::create_tax_class($d['name']);
        return is_wp_error($r) ? archpanel2_error($r->get_error_message(), 422) : (string) $r['slug'];
    },
    'delete' => static function (string $id) {
        if ($id === 'padrao') return archpanel2_error('A classe padrão não pode ser removida.', 409);
        return WC_Tax::delete_tax_class_by('slug', $id) ? true : archpanel2_error('Classe não encontrada.', 404);
    },
]);
function ap2_tax_row(object $r): array {
    return ['id' => (string) $r->tax_rate_id, 'country' => $r->tax_rate_country, 'state' => $r->tax_rate_state, 'rate' => (string) $r->tax_rate, 'name' => $r->tax_rate_name, 'priority' => (string) $r->tax_rate_priority, 'compound' => ((int) $r->tax_rate_compound) ? 'Sim' : 'Não', 'shipping' => ((int) $r->tax_rate_shipping) ? 'Sim' : 'Não', 'class' => $r->tax_rate_class ?: 'padrao'];
}
function ap2_tax_save(array $d, ?int $id): int|WP_Error {
    $rate = str_replace(',', '.', (string) $d['rate']);
    if (!is_numeric($rate) || (float) $rate < 0 || (float) $rate > 100) return archpanel2_error('A alíquota deve estar entre 0 e 100.', 422, ['rate' => 'Informe de 0 a 100.']);
    $class = (string) ($d['class'] ?? '');
    if ($class !== '' && !in_array($class, WC_Tax::get_tax_class_slugs(), true)) return archpanel2_error('Classe de imposto inválida.', 422, ['class' => 'Opção inválida.']);
    $row = ['tax_rate_country' => strtoupper($d['country'] ?? ''), 'tax_rate_state' => strtoupper($d['state'] ?? ''), 'tax_rate' => $rate, 'tax_rate_name' => $d['name'] ?: 'Imposto', 'tax_rate_priority' => max(1, (int) ($d['priority'] ?: 1)),
        'tax_rate_compound' => !empty($d['compound']) ? 1 : 0, 'tax_rate_shipping' => !empty($d['shipping']) ? 1 : 0, 'tax_rate_class' => $class];
    if ($id) WC_Tax::_update_tax_rate($id, $row); else $id = WC_Tax::_insert_tax_rate($row);
    if (isset($d['postcodes'])) WC_Tax::_update_tax_rate_postcodes($id, implode(';', array_map('wc_normalize_postcode', (array) $d['postcodes'])));
    if (isset($d['cities'])) WC_Tax::_update_tax_rate_cities($id, implode(';', array_map('wc_clean', (array) $d['cities'])));
    return (int) $id;
}
archpanel2_resource([
    'id' => 'impostos-aliquotas', 'label' => 'Alíquotas', 'singular' => 'Alíquota', 'module' => 'Impostos', 'icon' => 'tag', 'order' => 52,
    'caps' => ['list' => 'manage_woocommerce', 'create' => 'manage_woocommerce', 'update' => 'manage_woocommerce', 'delete' => 'manage_woocommerce'],
    'filters' => static fn() => [['key' => 'class', 'label' => 'Classe', 'options' => array_map(static fn($k, $v) => ['value' => $k ?: 'padrao', 'label' => $v], array_keys(ap2_tax_classes()), ap2_tax_classes())]],
    'columns' => [['key' => 'name', 'label' => 'Nome'], ['key' => 'country', 'label' => 'País'], ['key' => 'state', 'label' => 'Estado'], ['key' => 'rate', 'label' => '%'], ['key' => 'priority', 'label' => 'Prioridade'], ['key' => 'class', 'label' => 'Classe']],
    'list' => static function (array $q): array {
        global $wpdb;
        $t = $wpdb->prefix . 'woocommerce_tax_rates';
        $where = '1=1'; $args = [];
        if (!empty($q['filters']['class'])) { $where .= ' AND tax_rate_class=%s'; $args[] = $q['filters']['class'] === 'padrao' ? '' : $q['filters']['class']; }
        if ($q['search'] !== '') { $where .= ' AND tax_rate_name LIKE %s'; $args[] = '%' . $wpdb->esc_like($q['search']) . '%'; }
        $total = (int) ($args ? $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE $where", $args)) : $wpdb->get_var("SELECT COUNT(*) FROM $t"));
        $sql = "SELECT * FROM $t WHERE $where ORDER BY tax_rate_order LIMIT %d OFFSET %d";
        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($args, [$q['per_page'], ($q['page'] - 1) * $q['per_page']])));
        return ['total' => $total, 'items' => array_map('ap2_tax_row', $rows)];
    },
    'fields' => static fn() => [
        ['key' => 'name', 'label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 100, 'help' => 'Aparece ao cliente. Ex.: ICMS, ISS.'],
        ['key' => 'rate', 'label' => 'Alíquota (%)', 'type' => 'text', 'required' => true, 'max' => 8],
        ['key' => 'country', 'label' => 'País (sigla)', 'type' => 'text', 'max' => 2, 'help' => 'Ex.: BR. Em branco: todos.', 'section' => 'Onde vale'],
        ['key' => 'state', 'label' => 'Estado (sigla)', 'type' => 'text', 'max' => 10],
        ['key' => 'postcodes', 'label' => 'CEPs', 'type' => 'tags', 'help' => 'Um CEP, faixa (01000-000...05999-999) ou curinga.'],
        ['key' => 'cities', 'label' => 'Cidades', 'type' => 'tags'],
        ['key' => 'class', 'label' => 'Classe de imposto', 'type' => 'select', 'options' => archpanel2_options(ap2_tax_classes()), 'section' => 'Regras'],
        ['key' => 'priority', 'label' => 'Prioridade', 'type' => 'integer', 'min' => 1, 'help' => 'Alíquotas de mesma prioridade não se somam.'],
        ['key' => 'compound', 'label' => 'Composta (aplicada sobre os outros impostos)', 'type' => 'boolean'],
        ['key' => 'shipping', 'label' => 'Também incide sobre o frete', 'type' => 'boolean'],
    ],
    'defaults' => ['name' => '', 'rate' => '', 'country' => 'BR', 'state' => '', 'postcodes' => [], 'cities' => [], 'class' => '', 'priority' => 1, 'compound' => false, 'shipping' => true],
    'get' => static function (string $id) {
        $r = WC_Tax::_get_tax_rate((int) $id, OBJECT);
        if (!$r) return archpanel2_error('Alíquota não encontrada.', 404);
        global $wpdb;
        $pc = $wpdb->get_col($wpdb->prepare("SELECT location_code FROM {$wpdb->prefix}woocommerce_tax_rate_locations WHERE tax_rate_id=%d AND location_type='postcode'", $id));
        $ci = $wpdb->get_col($wpdb->prepare("SELECT location_code FROM {$wpdb->prefix}woocommerce_tax_rate_locations WHERE tax_rate_id=%d AND location_type='city'", $id));
        return ['name' => $r->tax_rate_name, 'rate' => rtrim(rtrim((string) $r->tax_rate, '0'), '.'), 'country' => $r->tax_rate_country, 'state' => $r->tax_rate_state, 'postcodes' => $pc, 'cities' => $ci, 'class' => $r->tax_rate_class, 'priority' => (int) $r->tax_rate_priority, 'compound' => (bool) $r->tax_rate_compound, 'shipping' => (bool) $r->tax_rate_shipping, '_title' => $r->tax_rate_name];
    },
    'create' => static function (array $d) { $r = ap2_tax_save($d, null); return is_wp_error($r) ? $r : (string) $r; },
    'update' => static function (string $id, array $d) {
        if (!WC_Tax::_get_tax_rate((int) $id)) return archpanel2_error('Alíquota não encontrada.', 404);
        $r = ap2_tax_save($d + ['name' => 'Imposto', 'rate' => '0', 'priority' => 1], (int) $id);
        return is_wp_error($r) ? $r : true;
    },
    'delete' => static function (string $id) { if (!WC_Tax::_get_tax_rate((int) $id)) return archpanel2_error('Alíquota não encontrada.', 404); WC_Tax::_delete_tax_rate((int) $id); return true; },
]);

/* ---------- Reembolsos ---------- */
archpanel2_view(['id' => 'reembolsos', 'label' => 'Reembolsos', 'module' => 'Vendas', 'icon' => 'tag', 'order' => 109, 'cap' => 'edit_shop_orders',
    'help' => 'Histórico de reembolsos e registro manual. O registro manual só anota o reembolso no pedido: NÃO devolve dinheiro no gateway de pagamento. Estornos reais seguem pelo fluxo financeiro qualificado do gateway.',
    'blocks' => static function (): array {
        $refunds = wc_get_orders(['type' => 'shop_order_refund', 'limit' => 100, 'orderby' => 'date', 'order' => 'DESC']);
        $rows = array_map(static fn($r) => ['cells' => [$r->get_date_created() ? $r->get_date_created()->date_i18n('d/m/Y H:i') : '', '#' . $r->get_parent_id(), ap2_money((float) $r->get_amount()), (string) $r->get_reason() ?: '—', $r->get_refunded_payment() ? 'Devolvido no gateway' : 'Só registrado'], 'to' => 'pedidos/' . $r->get_parent_id()], $refunds);
        $sum = array_sum(array_map(static fn($r) => (float) $r->get_amount(), $refunds));
        return [['type' => 'stats', 'items' => [['label' => 'Reembolsos listados (últimos 100)', 'value' => (string) count($refunds)], ['label' => 'Valor somado', 'value' => ap2_money($sum)]]],
            ['type' => 'table', 'title' => 'Reembolsos', 'columns' => ['Data', 'Pedido', 'Valor', 'Motivo', 'Situação'], 'rows' => $rows, 'empty' => 'Nenhum reembolso.', 'export' => true]];
    },
    'actions' => [
        'registrar' => ['label' => 'Registrar reembolso manual', 'cap' => 'edit_shop_orders', 'confirm' => 'Isso só anota o reembolso no pedido. O dinheiro NÃO é devolvido pelo gateway. Continuar?',
            'fields' => [['key' => 'order', 'label' => 'Número do pedido', 'type' => 'integer', 'required' => true, 'min' => 1], ['key' => 'amount', 'label' => 'Valor (R$)', 'type' => 'money', 'required' => true], ['key' => 'reason', 'label' => 'Motivo', 'type' => 'text', 'max' => 200], ['key' => 'restock', 'label' => 'Devolver itens ao estoque', 'type' => 'boolean']],
            'run' => static function (array $d) {
                $o = wc_get_order((int) $d['order']);
                if (!$o instanceof WC_Order || $o instanceof WC_Order_Refund) return archpanel2_error('Pedido não encontrado.', 404);
                if (!current_user_can('edit_shop_order', $o->get_id())) return archpanel2_error('Sem permissão neste pedido.', 403);
                $amount = (float) str_replace(',', '.', (string) $d['amount']);
                $left = (float) $o->get_total() - (float) $o->get_total_refunded();
                if ($amount <= 0 || $amount > $left + 0.0001) return archpanel2_error('Valor inválido: restam ' . ap2_money($left) . ' a reembolsar neste pedido.', 422, ['amount' => 'Acima do saldo do pedido.']);
                $r = wc_create_refund(['order_id' => $o->get_id(), 'amount' => $amount, 'reason' => $d['reason'] ?? '', 'refund_payment' => false, 'restock_items' => !empty($d['restock'])]);
                if (is_wp_error($r)) return archpanel2_error($r->get_error_message(), 422);
                archpanel2_audit('refund-record', 'reembolsos', $o->get_id(), ['amount']);
                return true;
            }],
    ]]);

/* ---------- Checkout, contas, privacidade, páginas ---------- */
$pages = static fn() => array_merge([['value' => '', 'label' => '—'], ['value' => '0', 'label' => 'Nenhuma'], ['value' => '-1', 'label' => 'Não definida']], array_map(static fn($p) => ['value' => (string) $p->ID, 'label' => $p->post_title], get_pages(['number' => 300])));
ap2_option_settings(['id' => 'config-checkout', 'label' => 'Checkout e carrinho', 'module' => 'Configurações', 'icon' => 'store', 'order' => 62, 'cap' => 'manage_woocommerce'], [
    'login_reminder' => ['woocommerce_enable_checkout_login_reminder', ['label' => 'Mostrar "já tem conta? entre" no checkout', 'type' => 'boolean']],
    'signup' => ['woocommerce_enable_signup_and_login_from_checkout', ['label' => 'Permitir criar conta ao finalizar a compra', 'type' => 'boolean']],
    'redirect' => ['woocommerce_cart_redirect_after_add', ['label' => 'Ir ao carrinho após adicionar um produto', 'type' => 'boolean']],
    'ajax' => ['woocommerce_enable_ajax_add_to_cart', ['label' => 'Adicionar ao carrinho sem recarregar a página (listagens)', 'type' => 'boolean']],
    'terms' => ['woocommerce_terms_page_id', static fn() => ['label' => 'Página de termos e condições', 'type' => 'select', 'options' => $GLOBALS['ap2_pages']()]],
    'checkout_privacy' => ['woocommerce_checkout_privacy_policy_text', ['label' => 'Texto de privacidade no checkout', 'type' => 'textarea', 'max' => 1000]],
    'checkout_terms' => ['woocommerce_checkout_terms_and_conditions_checkbox_text', ['label' => 'Texto da caixa de aceite dos termos', 'type' => 'text', 'max' => 300]],
]);
$GLOBALS['ap2_pages'] = $pages;
ap2_option_settings(['id' => 'config-contas', 'label' => 'Contas e privacidade', 'module' => 'Configurações', 'icon' => 'users', 'order' => 63, 'cap' => 'manage_woocommerce',
    'help' => 'Cadastro de clientes e retenção de dados pessoais (LGPD).'], [
    'myaccount_reg' => ['woocommerce_enable_myaccount_registration', ['label' => 'Permitir cadastro em "Minha conta"', 'type' => 'boolean']],
    'gen_user' => ['woocommerce_registration_generate_username', ['label' => 'Gerar nome de usuário a partir do e-mail', 'type' => 'boolean']],
    'gen_pass' => ['woocommerce_registration_generate_password', ['label' => 'Enviar link para o cliente definir a senha', 'type' => 'boolean']],
    'reg_privacy' => ['woocommerce_registration_privacy_policy_text', ['label' => 'Texto de privacidade no cadastro', 'type' => 'textarea', 'max' => 1000]],
    'erase_orders' => ['woocommerce_erasure_request_removes_order_data', ['label' => 'Pedidos: apagar dados pessoais ao atender pedido de exclusão', 'type' => 'boolean']],
    'erase_downloads' => ['woocommerce_erasure_request_removes_download_data', ['label' => 'Downloads: apagar registros ao atender exclusão', 'type' => 'boolean']],
]);
$ap2_retention = [
    'woocommerce_delete_inactive_accounts' => 'Contas inativas',
    'woocommerce_trash_pending_orders' => 'Pedidos pendentes',
    'woocommerce_trash_failed_orders' => 'Pedidos com falha',
    'woocommerce_trash_cancelled_orders' => 'Pedidos cancelados',
    'woocommerce_anonymize_refunded_orders' => 'Pedidos reembolsados',
    'woocommerce_anonymize_completed_orders' => 'Pedidos concluídos',
];
archpanel2_settings([
    'id' => 'config-retencao', 'label' => 'Retenção de dados pessoais', 'module' => 'Configurações', 'icon' => 'users', 'order' => 63, 'cap' => 'manage_woocommerce',
    'help' => 'Define a política aplicada pela rotina do WooCommerce. Não executa exclusão agora. Em branco: conservar indefinidamente. Reduzir prazos pode causar exclusão ou anonimização no próximo processamento.',
    'fields' => static function () use ($ap2_retention) {
        $fields=[];
        foreach ($ap2_retention as $key=>$label) {
            $fields[]=['key'=>$key.'_number','label'=>'Prazo','section'=>$label,'type'=>'integer','min'=>1];
            $fields[]=['key'=>$key.'_unit','label'=>'Unidade','section'=>$label,'type'=>'select','options'=>archpanel2_options(['days'=>'Dias','weeks'=>'Semanas','months'=>'Meses','years'=>'Anos'])];
        }
        return $fields;
    },
    'load' => static function () use ($ap2_retention) {
        $out=[]; foreach ($ap2_retention as $key=>$label) { $v=(array)get_option($key, []); $out[$key.'_number']=(string)($v['number']??''); $out[$key.'_unit']=$v['unit']??'months'; } return $out;
    },
    'save' => static function (array $data) use ($ap2_retention) {
        foreach ($ap2_retention as $key=>$label) update_option($key,['number'=>$data[$key.'_number']===''?'':absint($data[$key.'_number']),'unit'=>$data[$key.'_unit']],false);
        return true;
    },
]);
ap2_option_settings(['id' => 'config-produtos', 'label' => 'Avaliações e downloads', 'module' => 'Configurações', 'icon' => 'star', 'order' => 64, 'cap' => 'manage_woocommerce'], [
    'rating' => ['woocommerce_enable_review_rating', ['label' => 'Avaliar com estrelas', 'type' => 'boolean']],
    'rating_req' => ['woocommerce_review_rating_required', ['label' => 'Estrelas obrigatórias', 'type' => 'boolean']],
    'verified' => ['woocommerce_review_rating_verification_label', ['label' => 'Mostrar selo "compra verificada"', 'type' => 'boolean']],
    'verified_only' => ['woocommerce_review_rating_verification_required', ['label' => 'Só quem comprou pode avaliar', 'type' => 'boolean']],
    'dl_method' => ['woocommerce_file_download_method', ['label' => 'Entrega de arquivos baixáveis', 'type' => 'select', 'options' => archpanel2_options(['force' => 'Forçar download', 'xsendfile' => 'X-Accel-Redirect / X-Sendfile', 'redirect' => 'Apenas redirecionar (menos seguro)'])]],
    'dl_login' => ['woocommerce_downloads_require_login', ['label' => 'Exigir login para baixar', 'type' => 'boolean']],
    'dl_grant' => ['woocommerce_downloads_grant_access_after_payment', ['label' => 'Liberar download após o pagamento', 'type' => 'boolean']],
]);
ap2_option_settings(['id' => 'config-paginas', 'label' => 'Páginas da loja', 'module' => 'Configurações', 'icon' => 'book', 'order' => 65, 'cap' => 'manage_woocommerce',
    'help' => 'Quais páginas fazem papel de loja, carrinho, finalização e conta. Trocar errado quebra a compra: confira em seguida.'], [
    'shop' => ['woocommerce_shop_page_id', static fn() => ['label' => 'Loja', 'type' => 'select', 'options' => $GLOBALS['ap2_pages']()]],
    'cart' => ['woocommerce_cart_page_id', static fn() => ['label' => 'Carrinho', 'type' => 'select', 'options' => $GLOBALS['ap2_pages']()]],
    'checkout' => ['woocommerce_checkout_page_id', static fn() => ['label' => 'Finalização da compra', 'type' => 'select', 'options' => $GLOBALS['ap2_pages']()]],
    'myaccount' => ['woocommerce_myaccount_page_id', static fn() => ['label' => 'Minha conta', 'type' => 'select', 'options' => $GLOBALS['ap2_pages']()]],
]);

/* ---------- Ações agendadas ---------- */
if (function_exists('as_get_scheduled_actions')) {
    $asStatus = ['pending' => 'Pendente', 'in-progress' => 'Em execução', 'failed' => 'Falhou', 'complete' => 'Concluída', 'canceled' => 'Cancelada'];
    archpanel2_view(['id' => 'acoes-agendadas', 'label' => 'Ações agendadas', 'module' => 'Sistema', 'icon' => 'pulse', 'order' => 105, 'cap' => 'manage_woocommerce',
        'help' => 'Tarefas em segundo plano (e-mails, sincronizações, limpezas). Falhas repetidas indicam problema de integração.',
        'filters' => [['key' => 'status', 'label' => 'Situação', 'type' => 'select', 'default' => 'failed', 'options' => archpanel2_options(['failed' => 'Falharam', 'pending' => 'Pendentes', 'in-progress' => 'Em execução', 'complete' => 'Concluídas', 'canceled' => 'Canceladas'])], ['key' => 'busca', 'label' => 'Nome da ação', 'type' => 'text']],
        'blocks' => static function (array $p) use ($asStatus): array {
            $status = array_key_exists($p['status'] ?? 'failed', $asStatus) ? $p['status'] ?? 'failed' : 'failed';
            $counts = [];
            foreach (array_keys($asStatus) as $s) $counts[$s] = count(as_get_scheduled_actions(['status' => $s, 'per_page' => 1000], 'ids'));
            $actions = as_get_scheduled_actions(['status' => $status, 'per_page' => 100, 'orderby' => 'date', 'order' => 'DESC', 'search' => (string) ($p['busca'] ?? '')]);
            $rows = [];
            foreach ($actions as $id => $a) {
                $when = $a->get_schedule()->get_date();
                $rows[] = ['cells' => [(string) $id, $a->get_hook(), $a->get_group() ?: '—', $when ? get_date_from_gmt($when->format('Y-m-d H:i:s'), 'd/m/Y H:i') : '—', $asStatus[$status]]];
            }
            return [['type' => 'stats', 'items' => array_map(static fn($k, $v) => ['label' => $asStatus[$k], 'value' => $v >= 1000 ? '1000+' : (string) $v], array_keys($counts), $counts)],
                ['type' => 'table', 'title' => $asStatus[$status] . ' (até 100)', 'columns' => ['Código', 'Ação', 'Grupo', 'Quando', 'Situação'], 'rows' => $rows, 'empty' => 'Nenhuma ação nesta situação.', 'export' => true]];
        },
        'actions' => [
            'cancelar' => ['label' => 'Cancelar ação pendente', 'cap' => 'manage_woocommerce', 'confirm' => 'A ação não será executada. Continuar?', 'fields' => [['key' => 'id', 'label' => 'Código da ação', 'type' => 'integer', 'required' => true, 'min' => 1]],
                'run' => static function (array $d) {
                    $store = ActionScheduler::store();
                    if ($store->get_status((string) $d['id']) !== 'pending') return archpanel2_error('Só ações pendentes podem ser canceladas.', 409);
                    $store->cancel_action((string) $d['id']);
                    archpanel2_audit('cancel', 'acoes-agendadas', (string) $d['id']);
                    return true;
                }],
        ],
    ]);
}

/* ---------- Logs do WooCommerce ---------- */
archpanel2_view(['id' => 'logs-woocommerce', 'label' => 'Logs do WooCommerce', 'module' => 'Sistema', 'icon' => 'list', 'order' => 106, 'cap' => 'manage_options',
    'help' => 'Últimas linhas dos arquivos de log (pagamentos, e-mails, integrações). Chaves, tokens e e-mails são mascarados.',
    'filters' => static function (): array {
        $files = [];
        foreach (ap2_wc_log_files() as $f) $files[basename($f)] = basename($f);
        return [['key' => 'arquivo', 'label' => 'Arquivo', 'type' => 'select', 'options' => archpanel2_options($files)]];
    },
    'blocks' => static function (array $p): array {
        $files = ap2_wc_log_files();
        $rows = array_map(static fn($f) => ['cells' => [basename($f), size_format(filesize($f)), wp_date('d/m/Y H:i', filemtime($f))]], array_slice($files, 0, 40));
        $pick = null;
        foreach ($files as $f) if (basename($f) === ($p['arquivo'] ?? '')) $pick = $f;
        $pick = $pick ?: ($files[0] ?? null);
        $blocks = [['type' => 'table', 'title' => 'Arquivos (mais recentes)', 'columns' => ['Arquivo', 'Tamanho', 'Modificado'], 'rows' => $rows, 'empty' => 'Nenhum log gravado em arquivo.']];
        if ($pick) {
            $handle = fopen($pick, 'rb');
            if (!$handle) return $blocks;
            $size = filesize($pick); $start = max(0, $size - 65536); fseek($handle, $start);
            $tail = stream_get_contents($handle, 65536); fclose($handle);
            $lines = explode("\n", (string) $tail); if ($start) array_shift($lines);
            $lines = array_slice(array_values(array_filter($lines, static fn($line) => $line !== '')), -150);
            $lines = array_map(static fn($line) => preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]+/i', '$1 ••••', $line), $lines);
            $mask = static fn($l) => preg_replace(['/(bearer|token|secret|key|senha|password|authorization)(["\']?\s*[:=]\s*["\']?)[^\s"\',}]+/i', '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/'], ['$1$2••••', '••@••', '•••.•••.•••-••'], $l);
            $blocks[] = ['type' => 'text', 'title' => basename($pick) . ' — últimas ' . count($lines) . ' linhas', 'text' => implode("\n", array_map($mask, $lines))];
        }
        return $blocks;
    }]);
function ap2_wc_log_files(): array {
    $dir = defined('WC_LOG_DIR') ? WC_LOG_DIR : '';
    if (!$dir || !is_dir($dir)) return [];
    $files = array_filter(glob(rtrim($dir, '/') . '/*.log') ?: [], 'is_file');
    usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    return array_values($files);
}

/* ---------- Webhooks e chaves de API ---------- */
archpanel2_view(['id' => 'integracoes', 'label' => 'Webhooks e chaves de API', 'module' => 'Sistema', 'icon' => 'plug', 'order' => 107, 'cap' => 'manage_woocommerce',
    'help' => 'Conexões do WooCommerce com outros sistemas. Segredos nunca são exibidos. Criar chaves novas continua no legado (o segredo aparece uma única vez).',
    'blocks' => static function (): array {
        global $wpdb;
        $ids = (new WC_Webhook_Data_Store())->search_webhooks(['limit' => 100, 'status' => '']);
        $hooks = array_filter(array_map('wc_get_webhook', $ids));
        $rows = array_map(static fn($h) => ['cells' => [$h->get_name(), $h->get_topic(), (string) wp_parse_url($h->get_delivery_url(), PHP_URL_HOST), ['active' => 'Ativo', 'paused' => 'Pausado', 'disabled' => 'Desativado'][$h->get_status()] ?? $h->get_status(), (string) $h->get_failure_count()]], $hooks);
        $keys = $wpdb->get_results("SELECT key_id, description, permissions, last_access, user_id, truncated_key FROM {$wpdb->prefix}woocommerce_api_keys ORDER BY key_id DESC LIMIT 100", ARRAY_A);
        $krows = array_map(static fn($k) => ['cells' => [(string) $k['key_id'], $k['description'] ?: '—', ['read' => 'Leitura', 'write' => 'Escrita', 'read_write' => 'Leitura e escrita'][$k['permissions']] ?? $k['permissions'], '…' . $k['truncated_key'], $k['last_access'] ?: 'Nunca usada']], $keys ?: []);
        return [['type' => 'table', 'title' => 'Webhooks', 'columns' => ['Nome', 'Evento', 'Destino', 'Situação', 'Falhas'], 'rows' => array_values($rows), 'empty' => 'Nenhum webhook.'],
            ['type' => 'table', 'title' => 'Chaves da API REST', 'columns' => ['Código', 'Descrição', 'Permissão', 'Final da chave', 'Último uso'], 'rows' => $krows, 'empty' => 'Nenhuma chave.']];
    },
    'actions' => [
        'revogar' => ['label' => 'Revogar chave de API', 'cap' => 'manage_woocommerce', 'danger' => true, 'confirm' => 'Sistemas que usam esta chave perderão o acesso imediatamente. Continuar?', 'fields' => [['key' => 'id', 'label' => 'Código da chave', 'type' => 'integer', 'required' => true, 'min' => 1]],
            'run' => static function (array $d) {
                global $wpdb;
                $n = $wpdb->delete($wpdb->prefix . 'woocommerce_api_keys', ['key_id' => (int) $d['id']]);
                if (!$n) return archpanel2_error('Chave não encontrada.', 404);
                archpanel2_audit('revoke', 'integracoes', (string) $d['id']);
                return true;
            }],
        'webhook-status' => ['label' => 'Alterar situação de um webhook', 'cap' => 'manage_woocommerce', 'fields' => [['key' => 'name', 'label' => 'Nome do webhook', 'type' => 'text', 'required' => true], ['key' => 'status', 'label' => 'Nova situação', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(['active' => 'Ativo', 'paused' => 'Pausado', 'disabled' => 'Desativado'])]],
            'run' => static function (array $d) {
                foreach ((new WC_Webhook_Data_Store())->search_webhooks(['limit' => 200, 'status' => '']) as $id) {
                    $h = wc_get_webhook($id);
                    if ($h && $h->get_name() === $d['name']) { $h->set_status($d['status']); $h->save(); archpanel2_audit('webhook-status', 'integracoes', (string) $id); return true; }
                }
                return archpanel2_error('Webhook não encontrado.', 404);
            }],
    ]]);
