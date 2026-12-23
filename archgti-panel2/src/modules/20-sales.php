<?php
/** Pedidos, clientes e cupons. Pedidos só por CRUD do WooCommerce (válido para CPT e HPOS). */
defined('ABSPATH') || exit;
if (!function_exists('WC')) return;

function ap2_order(string $id): WC_Order|WP_Error {
    $order = wc_get_order((int) $id);
    return $order instanceof WC_Order && !$order instanceof WC_Order_Refund ? $order : archpanel2_error('Pedido não encontrado.', 404);
}
function ap2_statuses(): array {
    $out = [];
    foreach (wc_get_order_statuses() as $key => $label) $out[substr($key, 3)] = $label;
    return $out;
}
function ap2_order_row(WC_Order $o): array {
    return ['id' => (string) $o->get_id(), 'number' => '#' . $o->get_order_number(), 'customer' => trim($o->get_formatted_billing_full_name()) ?: ($o->get_billing_email() ?: 'Sem identificação'),
        'date' => ap2_date($o->get_date_created()), 'total' => ap2_money($o->get_total()), 'status' => wc_get_order_status_name($o->get_status())];
}
function ap2_order_address_fields(string $prefix, string $section): array {
    $labels = ['first_name' => 'Nome', 'last_name' => 'Sobrenome', 'address_1' => 'Endereço', 'address_2' => 'Complemento', 'city' => 'Cidade', 'state' => 'UF', 'postcode' => 'CEP'];
    $fields = [];
    foreach ($labels as $key => $label) $fields[] = ['key' => $prefix . '_' . $key, 'label' => $label, 'type' => 'text', 'max' => 190, 'section' => $section];
    return $fields;
}
/** Produto simples ou variação completa, com preço: o que pode entrar num pedido manual. */
function ap2_sellable(WC_Product $p): bool {
    if (!$p->is_type(['simple', 'variation']) || $p->get_price() === '') return false;
    return !$p->is_type('variation') || !in_array('', $p->get_variation_attributes(), true);
}
archpanel2_lookup('sellable', 'edit_shop_orders', static function (string $search, array $ids): array {
    if (!$ids) $ids = $search !== '' ? (WC_Data_Store::load('product')->search_products($search, '', true, true, 60) ?: []) : array_map('intval', wc_get_products(['limit' => 20, 'return' => 'ids', 'type' => 'simple']));
    $out = [];
    foreach (array_unique(array_filter($ids)) as $id) {
        $p = wc_get_product($id);
        if ($p && ap2_sellable($p)) $out[] = ['id' => $p->get_id(), 'label' => wp_strip_all_tags($p->get_name()) . ($p->get_sku() ? ' · ' . $p->get_sku() : ''), 'image' => (string) wp_get_attachment_image_url($p->get_image_id(), 'thumbnail')];
        if (count($out) >= 20) break;
    }
    return $out;
});

function ap2_order_fields(?string $id): array {
    $contact = array_merge([
        ['key' => 'billing_email', 'label' => 'E-mail', 'type' => 'email', 'section' => 'Cliente'],
        ['key' => 'billing_phone', 'label' => 'Telefone', 'type' => 'text', 'max' => 40, 'section' => 'Cliente'],
    ], ap2_order_address_fields('billing', 'Cobrança'), ap2_order_address_fields('shipping', 'Entrega'));
    if ($id !== null) return $contact;
    return array_merge([
        ['key' => 'items', 'label' => 'Itens', 'type' => 'repeater', 'required' => true, 'section' => 'Itens', 'fields' => [
            ['key' => 'product_id', 'label' => 'Produto ou variação', 'type' => 'lookup', 'source' => 'sellable', 'required' => true],
            ['key' => 'quantity', 'label' => 'Quantidade', 'type' => 'integer', 'required' => true, 'min' => 1],
        ]],
    ], $contact);
}

archpanel2_resource([
    'id' => 'pedidos', 'editor' => ['form' => 'Corrigir contato e endereços'], 'label' => 'Pedidos', 'singular' => 'Pedido', 'module' => 'Vendas', 'icon' => 'cart', 'order' => 20,
    'help' => 'Acompanhe e atenda os pedidos.',
    'caps' => ['list' => 'edit_shop_orders', 'create' => 'publish_shop_orders', 'update' => 'edit_shop_orders'],
    'columns' => [['key' => 'number', 'label' => 'Pedido'], ['key' => 'customer', 'label' => 'Cliente'], ['key' => 'date', 'label' => 'Data'], ['key' => 'total', 'label' => 'Total'], ['key' => 'status', 'label' => 'Situação', 'type' => 'status']],
    'filters' => static fn() => [
        ['key' => 'status', 'label' => 'Situação', 'options' => archpanel2_options(ap2_statuses())],
        ['key' => 'period', 'label' => 'Período', 'options' => archpanel2_options(['1' => 'Últimas 24 horas', '7' => '7 dias', '30' => '30 dias', '90' => '90 dias'])],
    ],
    // Contagem por situação no período escolhido; situação não comprova pagamento.
    'summary' => static function (array $q): array {
        $out = [];
        foreach (['pending' => ['Aguardando pagamento', 'Conferir'], 'on-hold' => ['Em espera', 'Verificar'], 'processing' => ['Processando', 'Preparar'], 'completed' => ['Concluídos', 'Ver pedidos']] as $status => [$label, $note]) {
            $args = ['type' => 'shop_order', 'status' => $status, 'limit' => 1, 'paginate' => true, 'return' => 'ids'];
            if (isset($q['filters']['period'])) $args['date_created'] = '>' . (time() - (int) $q['filters']['period'] * DAY_IN_SECONDS);
            $out[] = ['label' => $label, 'value' => (string) (int) wc_get_orders($args)->total, 'note' => $note, 'set' => ['status' => $status]];
        }
        return $out;
    },
    'list' => static function (array $q): array {
        $args = ['type' => 'shop_order', 'limit' => $q['per_page'], 'paged' => $q['page'], 'paginate' => true, 'orderby' => 'date', 'order' => 'DESC', 'status' => $q['filters']['status'] ?? array_keys(ap2_statuses())];
        if (isset($q['filters']['period'])) $args['date_created'] = '>' . (time() - (int) $q['filters']['period'] * DAY_IN_SECONDS);
        if ($q['search'] !== '') {
            $ids = array_values(array_filter(array_map('intval', wc_order_search($q['search']))));
            // Os 300 mais recentes: termos comuns não carregam o histórico inteiro.
            rsort($ids);
            $ids = array_slice($ids, 0, 300);
            if (ctype_digit($q['search']) && wc_get_order((int) $q['search'])) $ids[] = (int) $q['search'];
            $orders = array_values(array_filter(array_map('wc_get_order', array_unique($ids)), static fn($o) => $o instanceof WC_Order && !$o instanceof WC_Order_Refund && (empty($q['filters']['period']) || ($o->get_date_created() && $o->get_date_created()->getTimestamp() > time() - (int) $q['filters']['period'] * DAY_IN_SECONDS)) && (empty($q['filters']['status']) || $o->has_status($q['filters']['status']))));
            return ['total' => count($orders), 'items' => array_map('ap2_order_row', array_slice($orders, ($q['page'] - 1) * $q['per_page'], $q['per_page']))];
        }
        $result = wc_get_orders($args);
        return ['total' => (int) $result->total, 'items' => array_map('ap2_order_row', $result->orders)];
    },
    'fields' => 'ap2_order_fields',
    'get' => static function (string $id): array|WP_Error {
        $o = ap2_order($id);
        if (is_wp_error($o)) return $o;
        $values = ['billing_email' => $o->get_billing_email('edit'), 'billing_phone' => $o->get_billing_phone('edit')];
        foreach (['billing', 'shipping'] as $type) foreach (['first_name', 'last_name', 'address_1', 'address_2', 'city', 'state', 'postcode'] as $key) $values[$type . '_' . $key] = $o->{"get_{$type}_$key"}('edit');
        $items = [];
        foreach ($o->get_items() as $item) {
            $product = $item instanceof WC_Order_Item_Product ? $item->get_product() : null;
            $meta = [];
            foreach ($item->get_formatted_meta_data() as $m) $meta[] = wp_strip_all_tags($m->display_key . ': ' . $m->display_value);
            $items[] = ['label' => wp_strip_all_tags($item->get_name()), 'note' => implode(' · ', array_merge([$item->get_quantity() . ' un.'], $meta)), 'value' => ap2_money($item->get_total()),
                'icon' => $product ? (string) wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') : ''];
        }
        $totals = [['label' => 'Frete', 'value' => ap2_money($o->get_shipping_total())]];
        if ((float) $o->get_discount_total() > 0) $totals[] = ['label' => 'Desconto', 'value' => ap2_money($o->get_discount_total())];
        $totals[] = ['label' => 'Total', 'value' => ap2_money($o->get_total())];
        $summary = [
            ['label' => 'Situação', 'value' => wc_get_order_status_name($o->get_status())], ['label' => 'Pagamento informado', 'value' => $o->get_payment_method_title() ?: '—'],
            ['label' => 'Feito em', 'value' => ap2_date($o->get_date_created())], ['label' => 'Cliente', 'value' => trim($o->get_formatted_billing_full_name()) ?: '—'],
        ];
        // Endereço de entrega; pedidos sem ele (retirada, pedido manual) mostram o de cobrança, identificado.
        $shipping = $o->get_formatted_shipping_address();
        $address = $shipping ?: $o->get_formatted_billing_address();
        $delivery = [['label' => 'Modalidade', 'value' => $o->get_shipping_method() ?: '—'],
            ['label' => $shipping ? 'Endereço de entrega' : 'Endereço de cobrança', 'value' => $address ? trim(wp_strip_all_tags(str_replace(['<br/>', '<br />', '<br>'], "\n", $address))) : '—']];
        if ($o->get_billing_phone()) $delivery[] = ['label' => 'Telefone', 'value' => $o->get_billing_phone()];
        $notes = array_map(static fn($n) => ['cells' => [ap2_date($n->date_created), $n->customer_note ? 'Enviada ao cliente' : 'Interna', wp_strip_all_tags($n->content)]], wc_get_order_notes(['order_id' => $o->get_id()]));
        $values['_title'] = 'Pedido #' . $o->get_order_number();
        $values['_status'] = $o->get_status();
        $values['_panels'] = [
            ['type' => 'stats', 'items' => $summary, 'note' => 'A situação do pedido não comprova pagamento. Confira a cobrança antes de considerar a venda recebida.'],
            ['type' => 'lines', 'title' => 'Itens do pedido', 'items' => $items, 'totals' => $totals],
            ['type' => 'stats', 'title' => 'Entrega', 'items' => $delivery],
            ['type' => 'table', 'title' => 'Histórico e observações', 'collapsed' => true, 'columns' => ['Quando', 'Tipo', 'Nota'], 'rows' => $notes, 'empty' => 'Sem notas.'],
        ];
        if ($o->get_customer_note()) $values['_panels'][] = ['type' => 'text', 'title' => 'Observação do cliente', 'text' => $o->get_customer_note()];
        $values['_panels'][] = \ArchGTi\Panel2\Tracking::panel($o);
        $values['_track_mode'] = \ArchGTi\Panel2\Tracking::mode($o);
        $values['_links'] = [['label' => 'Abrir no WooCommerce', 'legacy' => ltrim(str_replace(admin_url(), '', $o->get_edit_order_url()), '/')]];
        if ($o->get_customer_id() && current_user_can('list_users')) $values['_links'][] = ['label' => 'Ver cliente', 'to' => 'clientes/' . $o->get_customer_id()];
        return $values;
    },
    'create' => static function (array $data): int|WP_Error {
        foreach ($data['items'] as $row) {
            $p = wc_get_product($row['product_id']);
            if (!$p || !ap2_sellable($p)) return archpanel2_error('Escolha um produto simples ou uma variação com preço e todas as opções definidas.', 422, ['items' => 'Produto sem condição de venda.']);
            if (!$p->has_enough_stock((int) $row['quantity']) && !$p->backorders_allowed()) return archpanel2_error('Estoque insuficiente para ' . wp_strip_all_tags($p->get_name()) . '.', 422, ['items' => 'Quantidade acima do estoque.']);
        }
        $o = wc_create_order(['status' => 'pending', 'created_via' => 'archpanel2']);
        if (is_wp_error($o)) return archpanel2_error($o->get_error_message());
        foreach ($data['items'] as $row) $o->add_product(wc_get_product($row['product_id']), (int) $row['quantity']);
        foreach ($data as $key => $value) if (preg_match('/^(billing|shipping)_/', $key) && is_callable([$o, "set_$key"])) $o->{"set_$key"}($value);
        $o->calculate_totals();
        $o->add_order_note('Pedido manual criado no ArchPanel.', 0, true);
        $o->save();
        return $o->get_id();
    },
    'update' => static function (string $id, array $data): true|WP_Error {
        $o = ap2_order($id);
        if (is_wp_error($o)) return $o;
        foreach ($data as $key => $value) if (is_callable([$o, "set_$key"])) $o->{"set_$key"}($value);
        $o->save();
        $o->add_order_note('Dados de contato/entrega corrigidos no ArchPanel.', 0, true);
        return true;
    },
    'actions' => [
        'rastreio' => ['label' => 'Registrar evento de entrega', 'fields' => static fn(?array $v) => \ArchGTi\Panel2\Tracking::fieldsFor($v['_track_mode'] ?? 'carrier'),
            'visible' => static fn($v) => \ArchGTi\Panel2\Tracking::on(),
            'run' => static function (string $id, array $data) {
                $o = ap2_order($id);
                if (is_wp_error($o)) return $o;
                if (!\ArchGTi\Panel2\Tracking::on()) return archpanel2_error('O rastreio está desativado em Módulos e recursos.', 409);
                $r = \ArchGTi\Panel2\Tracking::add($o, (string) $data['type'], 'store', get_current_user_id(), (string) ($data['note'] ?? ''), '', null, !empty($data['notify']));
                if (is_wp_error($r)) return $r;
                return true;
            }],
        'rastreio-transportadora' => ['label' => 'Atualizar pela transportadora', 'visible' => static fn($v) => \ArchGTi\Panel2\Tracking::on() && ($v['_track_mode'] ?? '') === 'carrier',
            'run' => static function (string $id, array $data) {
                $o = ap2_order($id);
                if (is_wp_error($o)) return $o;
                $r = \ArchGTi\Panel2\Tracking::pullCarrier($o);
                return is_wp_error($r) ? $r : ['added' => $r['added'] ?? 0];
            }],
        'rastreio-lido' => ['label' => 'Marcar como lido pela loja',
            'visible' => static fn($v) => \ArchGTi\Panel2\Tracking::on(),
            'run' => static function (string $id, array $data) {
                $o = ap2_order($id);
                if (is_wp_error($o)) return $o;
                $r = \ArchGTi\Panel2\Tracking::add($o, 'read', 'store', get_current_user_id(), '', 'read');
                return is_wp_error($r) ? $r : true;
            }],
        'nota' => ['label' => 'Adicionar nota', 'featured' => true, 'fields' => [
                ['key' => 'note', 'label' => 'Nota', 'type' => 'textarea', 'required' => true, 'max' => 2000],
                ['key' => 'customer', 'label' => 'Enviar ao cliente por e-mail', 'type' => 'boolean'],
            ],
            'run' => static function (string $id, array $data) {
                $o = ap2_order($id);
                if (is_wp_error($o)) return $o;
                $o->add_order_note($data['note'], !empty($data['customer']), true);
                return true;
            }],
        'situacao' => ['label' => 'Mudar situação', 'featured' => true, 'confirm' => 'A mudança pode enviar e-mail ao cliente e movimentar estoque.', 'fields' => static function (?array $values) {
                $allowed = ['pending' => ['processing', 'on-hold', 'cancelled'], 'on-hold' => ['processing', 'cancelled', 'pending'], 'processing' => ['completed', 'on-hold', 'cancelled'], 'completed' => ['processing'], 'failed' => ['pending', 'cancelled'], 'cancelled' => ['pending'], 'checkout-draft' => ['pending', 'cancelled']];
                $labels = ap2_statuses();
                $next = $values ? ($allowed[$values['_status']] ?? []) : [];
                return [['key' => 'status', 'label' => 'Nova situação', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(array_intersect_key($labels, array_flip($next)))]];
            },
            'visible' => static fn($v) => $v['_status'] !== 'refunded',
            'run' => static function (string $id, array $data) {
                $o = ap2_order($id);
                if (is_wp_error($o)) return $o;
                return $o->update_status($data['status'], 'Situação alterada no ArchPanel.', true) ? true : archpanel2_error('Não foi possível mudar a situação.');
            }],
    ],
]);

/* ---------- Clientes ---------- */
function ap2_customer_user(string $id): WP_User|WP_Error {
    $user = get_userdata((int) $id);
    // Contas que também têm papel de equipe só são administradas em Usuários.
    if (!$user || (is_multisite() && !is_user_member_of_blog($user->ID)) || !array_intersect($user->roles, ['customer', 'subscriber']) || array_diff($user->roles, ['customer', 'subscriber'])) return archpanel2_error('Cliente não encontrado.', 404);
    return $user;
}
function ap2_buyer_ids(): array {
    $ids = [];
    // Compradores = contas com pedido em andamento ou concluído (CRUD, CPT e HPOS), nos 2000 pedidos mais recentes (aviso na tela).
    foreach (wc_get_orders(['type' => 'shop_order', 'limit' => 2000, 'status' => ['processing', 'completed'], 'return' => 'objects']) as $o) if ($o->get_customer_id()) $ids[$o->get_customer_id()] = true;
    return array_keys($ids);
}
/** Relação comercial e consentimento: nem o papel do WordPress nem a compra autorizam marketing. */
function ap2_customer_relation(WP_User $u): array {
    $orders = count(wc_get_orders(['type' => 'shop_order', 'customer_id' => $u->ID, 'status' => ['processing', 'completed'], 'limit' => -1, 'return' => 'ids']));
    $consent = 'Indisponível';
    if (function_exists('agme_get_contact') && function_exists('agme_consent_state')) {
        $contact = agme_get_contact($u->user_email);
        $consent = ['granted' => 'Consentiu', 'revoked' => 'Revogado'][$contact ? agme_consent_state($contact['id']) : ''] ?? 'Sem registro';
    }
    return ['kind' => $orders ? 'Comprador' : 'Sem compras', 'orders' => (string) $orders, 'consent' => $consent];
}
function ap2_customer_fields(?string $id): array {
    $fields = [
        ['key' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true, 'section' => 'Contato'],
        ['key' => 'first_name', 'label' => 'Nome', 'type' => 'text', 'max' => 80, 'section' => 'Contato'],
        ['key' => 'last_name', 'label' => 'Sobrenome', 'type' => 'text', 'max' => 80, 'section' => 'Contato'],
        ['key' => 'billing_phone', 'label' => 'Telefone', 'type' => 'text', 'max' => 40, 'section' => 'Contato'],
    ];
    foreach (['address_1' => 'Endereço', 'address_2' => 'Complemento', 'city' => 'Cidade', 'state' => 'UF', 'postcode' => 'CEP'] as $key => $label) $fields[] = ['key' => 'billing_' . $key, 'label' => $label, 'type' => 'text', 'max' => 190, 'section' => 'Endereço'];
    return $fields;
}
function ap2_customer_apply(WC_Customer $c, array $data): int|WP_Error {
    if (isset($data['email'])) {
        $owner = email_exists($data['email']);
        if ($owner && $owner !== $c->get_id()) return archpanel2_error('Este e-mail já está em uso.', 422, ['email' => 'Já cadastrado.']);
        $c->set_email($data['email']);
    }
    foreach ($data as $key => $value) if ($key !== 'email' && is_callable([$c, "set_$key"])) $c->{"set_$key"}($value);
    return $c->save();
}

archpanel2_resource([
    'id' => 'clientes', 'label' => 'Clientes', 'singular' => 'Cliente', 'module' => 'Relacionamento', 'icon' => 'users', 'order' => 22,
    'help' => 'Contas da loja. “Comprador” é quem tem pedido em andamento ou concluído (o filtro olha os 2000 mais recentes). Marketing mostra o consentimento registrado, nunca deduzido da compra.',
    'caps' => ['list' => 'list_users', 'create' => 'create_customers', 'update' => 'edit_users'],
    'object_cap' => static fn(string $verb, string $id) => $verb === 'read' || !get_userdata((int) $id) || current_user_can('edit_user', (int) $id),
    'columns' => [['key' => 'name', 'label' => 'Nome'], ['key' => 'email', 'label' => 'E-mail'], ['key' => 'kind', 'label' => 'Relação', 'type' => 'status'], ['key' => 'orders', 'label' => 'Pedidos válidos'], ['key' => 'consent', 'label' => 'Marketing', 'type' => 'status'], ['key' => 'since', 'label' => 'Desde']],
    'filters' => [['key' => 'kind', 'label' => 'Relação', 'options' => [['value' => 'buyer', 'label' => 'Compradores'], ['value' => 'none', 'label' => 'Sem compras']]]],
    'summary' => static function (): array {
        $count = static fn(array $more) => (string) (int) (new WP_User_Query($more + ['role__in' => ['customer', 'subscriber'], 'number' => 1, 'fields' => 'ID', 'count_total' => true]))->get_total();
        $buyers = ap2_buyer_ids();
        return [['label' => 'Cadastros', 'value' => $count([]), 'note' => 'Todos', 'set' => ['kind' => '']],
            ['label' => 'Já compraram', 'value' => $count(['include' => $buyers ?: [0]]), 'note' => 'Ver quem comprou', 'set' => ['kind' => 'buyer']],
            ['label' => 'Sem compra', 'value' => $count(['exclude' => $buyers]), 'note' => 'Ver cadastros', 'set' => ['kind' => 'none']]];
    },
    'list' => static function (array $q): array {
        $kind = $q['filters']['kind'] ?? '';
        $args = ['role__in' => ['customer', 'subscriber'], 'number' => $q['per_page'], 'paged' => $q['page'], 'orderby' => 'registered', 'order' => 'DESC', 'count_total' => true];
        if ($kind === 'buyer') $args['include'] = ap2_buyer_ids() ?: [0];
        if ($kind === 'none') $args['exclude'] = ap2_buyer_ids();
        if ($q['search'] !== '') { $args['search'] = '*' . $q['search'] . '*'; $args['search_columns'] = ['user_login', 'user_email', 'display_name']; }
        $query = new WP_User_Query($args);
        return ['total' => (int) $query->get_total(), 'items' => array_map(static fn($u) => ['id' => (string) $u->ID, 'name' => trim($u->first_name . ' ' . $u->last_name) ?: $u->display_name, 'email' => $u->user_email,
            'since' => mysql2date('d/m/Y', $u->user_registered)] + ap2_customer_relation($u), $query->get_results())];
    },
    'fields' => 'ap2_customer_fields',
    'get' => static function (string $id): array|WP_Error {
        $u = ap2_customer_user($id);
        if (is_wp_error($u)) return $u;
        $c = new WC_Customer($u->ID);
        $values = ['email' => $c->get_email(), 'first_name' => $c->get_first_name(), 'last_name' => $c->get_last_name(), 'billing_phone' => $c->get_billing_phone()];
        foreach (['address_1', 'address_2', 'city', 'state', 'postcode'] as $key) $values['billing_' . $key] = $c->{"get_billing_$key"}();
        $values['_title'] = trim($c->get_first_name() . ' ' . $c->get_last_name()) ?: $u->display_name;
        // Quatro fatos separados (nunca um deduz o outro): papel no WordPress, relação comercial, pedidos e consentimento registrado. Somente leitura; papéis não são alterados aqui.
        $rel = ap2_customer_relation($u); $names = wp_roles()->get_names();
        $roles = implode(', ', array_map(static fn($r) => translate_user_role($names[$r] ?? $r), $u->roles)) ?: 'Sem papel';
        $values['_panels'] = [['type' => 'stats', 'title' => 'Situação desta conta', 'items' => [
            ['label' => 'Papel no WordPress', 'value' => $roles, 'note' => 'Define o acesso ao site; não indica compra nem consentimento.'],
            ['label' => 'Relação comercial', 'value' => $rel['kind'], 'note' => 'Vem dos pedidos em andamento ou concluídos.'],
            ['label' => 'Pedidos válidos', 'value' => $rel['orders']],
            ['label' => 'Consentimento de marketing', 'value' => $rel['consent'], 'note' => 'Registro do cliente; nunca deduzido da compra.'],
        ]]];
        if (current_user_can('edit_shop_orders')) {
            $orders = wc_get_orders(['type' => 'shop_order', 'customer_id' => $u->ID, 'limit' => 20, 'orderby' => 'date', 'order' => 'DESC']);
            $values['_panels'][] = ['type' => 'table', 'title' => 'Histórico de pedidos', 'columns' => ['Pedido', 'Data', 'Total', 'Situação'], 'empty' => 'Nenhum pedido.',
                'rows' => array_map(static fn($o) => ['cells' => ['#' . $o->get_order_number(), ap2_date($o->get_date_created()), ap2_money($o->get_total()), wc_get_order_status_name($o->get_status())], 'to' => 'pedidos/' . $o->get_id()], $orders)];
        }
        return $values;
    },
    'create' => static function (array $data): int|WP_Error {
        if (email_exists($data['email'])) return archpanel2_error('Este e-mail já está em uso.', 422, ['email' => 'Já cadastrado.']);
        $id = wc_create_new_customer($data['email'], '', wp_generate_password(24));
        if (is_wp_error($id)) return archpanel2_error($id->get_error_message());
        unset($data['email']);
        return ap2_customer_apply(new WC_Customer($id), $data);
    },
    'update' => static function (string $id, array $data): true|WP_Error {
        $u = ap2_customer_user($id);
        if (is_wp_error($u)) return $u;
        $result = ap2_customer_apply(new WC_Customer($u->ID), $data);
        return is_wp_error($result) ? $result : true;
    },
]);

/* ---------- Cupons ---------- */
function ap2_coupon_fields(?string $id): array {
    return [
        ['key' => 'code', 'label' => 'Código', 'type' => 'text', 'required' => true, 'max' => 60, 'section' => 'Cupom'],
        ['key' => 'description', 'label' => 'Descrição interna', 'type' => 'textarea', 'section' => 'Cupom'],
        ['key' => 'discount_type', 'label' => 'Tipo de desconto', 'type' => 'select', 'options' => archpanel2_options(wc_get_coupon_types()), 'section' => 'Cupom'],
        ['key' => 'amount', 'label' => 'Valor do desconto', 'type' => 'money', 'required' => true, 'section' => 'Cupom'],
        ['key' => 'status', 'label' => 'Situação', 'type' => 'select', 'options' => archpanel2_options(['publish' => 'Ativo', 'draft' => 'Rascunho']), 'section' => 'Cupom'],
        ['key' => 'date_expires', 'label' => 'Válido até', 'type' => 'date', 'section' => 'Limites'],
        ['key' => 'usage_limit', 'label' => 'Limite total de usos', 'type' => 'integer', 'min' => 0, 'section' => 'Limites'],
        ['key' => 'usage_limit_per_user', 'label' => 'Limite por cliente', 'type' => 'integer', 'min' => 0, 'section' => 'Limites'],
        ['key' => 'minimum_amount', 'label' => 'Compra mínima', 'type' => 'money', 'section' => 'Restrições'],
        ['key' => 'maximum_amount', 'label' => 'Compra máxima', 'type' => 'money', 'section' => 'Restrições'],
        ['key' => 'individual_use', 'label' => 'Não acumular com outros cupons', 'type' => 'boolean', 'section' => 'Restrições'],
        ['key' => 'exclude_sale_items', 'label' => 'Ignorar produtos em promoção', 'type' => 'boolean', 'section' => 'Restrições'],
        ['key' => 'free_shipping', 'label' => 'Libera frete grátis', 'type' => 'boolean', 'section' => 'Restrições'],
        ['key' => 'product_ids', 'label' => 'Somente nestes produtos', 'type' => 'lookup', 'source' => 'products', 'multiple' => true, 'section' => 'Restrições'],
        ['key' => 'product_categories', 'label' => 'Somente nestas categorias', 'type' => 'multiselect', 'options' => ap2_terms_options('product_cat'), 'section' => 'Restrições'],
        ['key' => 'email_restrictions', 'label' => 'Somente para estes e-mails', 'type' => 'tags', 'section' => 'Restrições'],
    ];
}
function ap2_coupon(string $id): WC_Coupon|WP_Error {
    return get_post_type((int) $id) === 'shop_coupon' ? new WC_Coupon((int) $id) : archpanel2_error('Cupom não encontrado.', 404);
}
function ap2_coupon_apply(WC_Coupon $c, array $data): int|WP_Error {
    $type = $data['discount_type'] ?? $c->get_discount_type();
    if ((isset($data['amount']) || isset($data['discount_type'])) && $type === 'percent' && (float) ($data['amount'] ?? $c->get_amount()) > 100) return archpanel2_error('Desconto percentual vai até 100.', 422, ['amount' => 'Máximo 100.']);
    if (isset($data['code'])) {
        $other = wc_get_coupon_id_by_code($data['code'], $c->get_id());
        if ($other) return archpanel2_error('Já existe um cupom com este código.', 422, ['code' => 'Código repetido.']);
    }
    if (isset($data['status'])) {
        if ($data['status'] === 'publish' && !current_user_can('publish_shop_coupons')) return archpanel2_error('Você não pode publicar cupons.', 403);
        $c->set_status($data['status']);
        unset($data['status']);
    }
    foreach ($data as $key => $value) {
        if ($key === 'date_expires') $value = $value ? $value . ' 23:59:59' : null;
        if ($key === 'product_categories') $value = array_map('intval', $value);
        if (in_array($key, ['usage_limit', 'usage_limit_per_user'], true)) $value = (int) $value;
        $c->{"set_$key"}($value);
    }
    return $c->save();
}
archpanel2_resource([
    'id' => 'cupons', 'label' => 'Cupons', 'singular' => 'Cupom', 'module' => 'Vendas', 'icon' => 'ticket', 'order' => 24,
    'caps' => ['list' => 'edit_shop_coupons', 'create' => 'publish_shop_coupons', 'update' => 'edit_shop_coupons', 'delete' => 'delete_shop_coupons'],
    'object_cap' => static fn(string $verb, string $id) => !get_post((int) $id) || current_user_can($verb === 'delete' ? 'delete_post' : 'edit_post', (int) $id),
    'columns' => [['key' => 'code', 'label' => 'Código'], ['key' => 'discount', 'label' => 'Desconto'], ['key' => 'usage', 'label' => 'Usos'], ['key' => 'expires', 'label' => 'Validade'], ['key' => 'status', 'label' => 'Situação', 'type' => 'status']],
    'list' => static function (array $q): array {
        $query = new WP_Query(['post_type' => 'shop_coupon', 'post_status' => ['publish', 'draft'], 'posts_per_page' => $q['per_page'], 'paged' => $q['page'], 's' => $q['search']]);
        return ['total' => (int) $query->found_posts, 'items' => array_map(static function ($post) {
            $c = new WC_Coupon($post->ID);
            $expires = $c->get_date_expires();
            return ['id' => (string) $post->ID, 'code' => strtoupper($c->get_code()), 'discount' => $c->get_discount_type() === 'percent' ? $c->get_amount() . '%' : ap2_money($c->get_amount()),
                'usage' => $c->get_usage_count() . ($c->get_usage_limit() ? ' de ' . $c->get_usage_limit() : ''), 'expires' => $expires ? wp_date('d/m/Y', $expires->getTimestamp()) : 'Sem validade',
                'status' => $post->post_status !== 'publish' ? 'Rascunho' : ($expires && $expires->getTimestamp() < time() ? 'Expirado' : 'Ativo')];
        }, $query->posts)];
    },
    'fields' => 'ap2_coupon_fields', 'defaults' => ['discount_type' => 'percent', 'status' => 'draft'],
    'get' => static function (string $id): array|WP_Error {
        $c = ap2_coupon($id);
        if (is_wp_error($c)) return $c;
        $expires = $c->get_date_expires();
        return ['code' => $c->get_code(), 'description' => $c->get_description(), 'discount_type' => $c->get_discount_type(), 'amount' => $c->get_amount(), 'status' => get_post_status($c->get_id()) === 'publish' ? 'publish' : 'draft',
            'date_expires' => $expires ? wp_date('Y-m-d', $expires->getTimestamp()) : '', 'usage_limit' => $c->get_usage_limit() ? (string) $c->get_usage_limit() : '', 'usage_limit_per_user' => $c->get_usage_limit_per_user() ? (string) $c->get_usage_limit_per_user() : '',
            'minimum_amount' => $c->get_minimum_amount(), 'maximum_amount' => $c->get_maximum_amount(), 'individual_use' => $c->get_individual_use(), 'exclude_sale_items' => $c->get_exclude_sale_items(), 'free_shipping' => $c->get_free_shipping(),
            'product_ids' => array_map('intval', $c->get_product_ids()), 'product_categories' => array_map('strval', $c->get_product_categories()), 'email_restrictions' => $c->get_email_restrictions(),
            '_title' => strtoupper($c->get_code()),
            '_panels' => [['type' => 'stats', 'items' => [['label' => 'Usos registrados', 'value' => (string) $c->get_usage_count()]], 'note' => 'Contagem do WooCommerce; não representa receita recebida.']]];
    },
    'create' => static fn(array $data) => ap2_coupon_apply(new WC_Coupon(), $data + ['status' => 'draft']),
    'update' => static function (string $id, array $data) {
        $c = ap2_coupon($id);
        if (is_wp_error($c)) return $c;
        $result = ap2_coupon_apply($c, $data);
        return is_wp_error($result) ? $result : true;
    },
    'delete' => static function (string $id) {
        $c = ap2_coupon($id);
        return is_wp_error($c) ? $c : (wp_trash_post($c->get_id()) ? true : archpanel2_error('Não foi possível excluir.'));
    },
]);
