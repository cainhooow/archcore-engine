<?php
/**
 * Pagamentos nativos: formas de pagamento, ordem, ativação, configuração, saúde e transações recentes.
 * Só lê/grava as configurações que o próprio gateway declara (form_fields) e usa a validação dele.
 * Segredos nunca são devolvidos. Não cria cobranças, estornos nem chama a API do gateway.
 */
defined('ABSPATH') || exit;
if (!function_exists('WC')) return;

/** Campos do formulário de um WC_Settings_API (gateway, e-mail) em campos do painel. */
function ap2_wcs_fields(WC_Settings_API $obj, array $only = [], array $skip = []): array {
    $out = [];
    $section = '';
    foreach ($obj->get_form_fields() as $key => $f) {
        $type = $f['type'] ?? 'text';
        if ($only && !in_array($key, $only, true)) continue;
        if (in_array($key, $skip, true) || ($key === 'pagbank_connect' && str_starts_with($obj->id, 'pagbank_'))) continue;
        if ($type === 'title') { $section = wp_strip_all_tags((string) ($f['title'] ?? '')); continue; }
        $clean = static fn($t) => trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags(html_entity_decode(wp_strip_all_tags((string) $t), ENT_QUOTES, 'UTF-8'))));
        $label = $clean($f['title'] ?? $key);
        $help = $clean($f['description'] ?? '');
        $base = ['key' => $key, 'label' => $label ?: $key, 'section' => $section, 'help' => mb_substr($help, 0, 300)];
        $sensitive = $type === 'password' || preg_match('/token|secret|api_?key|password|senha|chave|private|credential|client_id|app_?id/i', $key);
        if ($sensitive && in_array($type, ['text', 'password', 'textarea'], true)) {
            $out[] = ['type' => 'password', 'help' => trim($base['help'] . ' Por segurança o valor atual não é exibido: preencha só para trocar; em branco, mantém.')] + $base;
            continue;
        }
        switch ($type) {
            case 'checkbox': $out[] = ['type' => 'boolean'] + $base; break;
            case 'textarea': $out[] = ['type' => 'textarea', 'max' => 5000] + $base; break;
            case 'number': $out[] = ['type' => 'number'] + $base; break;
            case 'select':
                $opts = [];
                foreach ((array) ($f['options'] ?? []) as $v => $l) if (!is_array($l)) $opts[(string) $v] = (string) $l;
                $out[] = ['type' => 'select', 'options' => archpanel2_options($opts)] + $base; break;
            case 'multiselect':
                $opts = [];
                foreach ((array) ($f['options'] ?? []) as $v => $l) if (!is_array($l)) $opts[(string) $v] = (string) $l;
                $out[] = ['type' => 'multiselect', 'options' => archpanel2_options($opts)] + $base; break;
            case 'text': case 'email': case 'url': case 'color': $out[] = ['type' => in_array($type, ['email', 'url'], true) ? $type : 'text', 'max' => 500] + $base; break;
            default: break; // tipos customizados do gateway (tabelas, botões) ficam no legado
        }
    }
    return $out;
}

function ap2_wcs_values(WC_Settings_API $obj, array $fields): array {
    $out = [];
    foreach ($fields as $f) {
        $v = $obj->get_option($f['key']);
        $out[$f['key']] = match ($f['type']) { 'boolean' => $v === 'yes', 'password' => '', 'multiselect' => array_values((array) $v), default => (string) $v };
    }
    return $out;
}

/** Grava usando a validação do próprio objeto (validate_*_field). Devolve WP_Error se alguma falhar. */
function ap2_wcs_save(WC_Settings_API $obj, array $fields, array $data): true|WP_Error {
    $settings = (array) $obj->settings;
    $prefix = $obj->plugin_id . $obj->id . '_';
    $post = [];
    foreach ($fields as $f) {
        if (!array_key_exists($f['key'], $data)) continue;
        $v = $data[$f['key']];
        if ($f['type'] === 'password' && $v === '') continue;
        if ($f['type'] === 'boolean') { if ($v) $post[$prefix . $f['key']] = '1'; }
        else $post[$prefix . $f['key']] = $v;
    }
    $all = $obj->get_form_fields();
    foreach ($fields as $f) {
        if (!array_key_exists($f['key'], $data)) continue;
        if ($f['type'] === 'password' && $data[$f['key']] === '') continue;
        try {
            $settings[$f['key']] = $obj->get_field_value($f['key'], $all[$f['key']], $post);
        } catch (Exception $e) {
            return archpanel2_error($e->getMessage(), 422, [$f['key'] => $e->getMessage()]);
        }
    }
    update_option($obj->get_option_key(), apply_filters('woocommerce_settings_api_sanitized_fields_' . $obj->id, $settings), 'yes');
    $obj->init_settings();
    return true;
}

function ap2_pay_gateway(string $id): WC_Payment_Gateway|WP_Error {
    $g = WC()->payment_gateways()->payment_gateways()[$id] ?? null;
    return $g ?: archpanel2_error('Forma de pagamento não encontrada.', 404);
}

function ap2_pay_env(WC_Payment_Gateway $g): string {
    foreach ($g->settings as $k => $v) {
        if (!preg_match('/sandbox|test_?mode|testmode|environment|ambiente/i', (string) $k)) continue;
        $v = strtolower((string) $v);
        if (in_array($v, ['yes', 'sandbox', 'test', 'teste', 'homologacao'], true)) return 'Teste';
        if (in_array($v, ['no', 'production', 'producao', 'produção', ''], true)) return 'Produção';
    }
    return 'Não informado';
}

function ap2_pay_webhook(WC_Payment_Gateway $g): array {
    if (str_starts_with($g->id, 'pagbank_')) return [has_action('woocommerce_api_pagbank_woocommerce_handler') ? 'Recebimento registrado' : 'Sem recebimento de notificações', WC()->api_request_url('pagbank_woocommerce_handler')];
    $class = strtolower(get_class($g));
    $hook = has_action('woocommerce_api_' . $class);
    $alt = has_action('woocommerce_api_' . $g->id);
    return [$hook || $alt ? 'Recebimento registrado' : 'Sem recebimento de notificações', WC()->api_request_url($hook || !$alt ? $class : $g->id)];
}

archpanel2_resource([
    'id' => 'pagamentos', 'label' => 'Formas de pagamento', 'singular' => 'Forma de pagamento', 'module' => 'Pagamentos', 'icon' => 'tag', 'order' => 45,
    'help' => 'Ative, ordene e configure como seus clientes pagam. As regras de cada gateway (PagBank, Pix, cartão) continuam as do plugin dono; aqui nada cobra, estorna ou chama o banco.',
    'caps' => ['list' => 'manage_woocommerce', 'update' => 'manage_woocommerce'],
    'columns' => [['key' => 'title', 'label' => 'Forma'], ['key' => 'order', 'label' => 'Ordem'], ['key' => 'env', 'label' => 'Ambiente'], ['key' => 'enabled', 'label' => 'Situação', 'type' => 'status']],
    'list' => static function (array $q): array {
        $items = [];
        foreach (WC()->payment_gateways()->payment_gateways() as $id => $g) {
            $title = wp_strip_all_tags($g->get_method_title() ?: $g->title);
            if ($q['search'] !== '' && stripos($title . $id, $q['search']) === false) continue;
            $items[] = ['id' => (string) $id, 'order' => (string) (((array) get_option('woocommerce_gateway_order', []))[$id] ?? '—'), 'title' => $title, 'env' => ap2_pay_env($g), 'enabled' => $g->enabled === 'yes' ? 'Ativa' : 'Desativada'];
        }
        return ['total' => count($items), 'items' => array_slice($items, ($q['page'] - 1) * $q['per_page'], $q['per_page'])];
    },
    'fields' => static function (?string $id) {
        $g = $id ? ap2_pay_gateway($id) : null;
        if (!$g || is_wp_error($g)) return [];
        $fields = ap2_wcs_fields($g, [], ['enabled']);
        array_unshift($fields, ['key' => 'pay_enabled', 'label' => 'Disponível no checkout', 'type' => 'boolean', 'section' => 'Situação'], ['key' => 'pay_order', 'label' => 'Posição na lista de pagamento', 'type' => 'integer', 'min' => 0, 'help' => 'Menor número aparece primeiro.']);
        return $fields;
    },
    'get' => static function (string $id) {
        $g = ap2_pay_gateway($id);
        if (is_wp_error($g)) return $g;
        $fields = ap2_wcs_fields($g, [], ['enabled']);
        [$webhook, $url] = ap2_pay_webhook($g);
        $orders = wc_get_orders(['payment_method' => $id, 'limit' => 10, 'orderby' => 'date', 'order' => 'DESC']);
        $rows = array_map(static fn($o) => ['cells' => ['#' . $o->get_order_number(), wc_get_order_status_name($o->get_status()), ap2_money((float) $o->get_total()), $o->get_date_created() ? $o->get_date_created()->date_i18n('d/m/Y H:i') : '', (string) ($o->get_transaction_id() ?: 'sem código')], 'to' => 'pedidos/' . $o->get_id()], $orders);
        $secretKeys = array_filter($fields, static fn($f) => $f['type'] === 'password');
        $missing = array_filter($secretKeys, static fn($f) => (string) $g->get_option($f['key']) === '');
        return ['pay_enabled' => $g->enabled === 'yes', 'pay_order' => (int) (((array) get_option('woocommerce_gateway_order', []))[$id] ?? 0)] + ap2_wcs_values($g, $fields) + ['_title' => wp_strip_all_tags($g->get_method_title() ?: $g->title), '_panels' => [
            ['type' => 'stats', 'items' => [
                ['label' => 'Ambiente', 'value' => ap2_pay_env($g)], ['label' => 'Conta PagBank', 'value' => ap2_pagbank_connection($g)], ['label' => 'Credenciais', 'value' => str_starts_with($g->id, 'pagbank_') ? 'Geridas pela conexão PagBank' : (!$secretKeys ? 'Sem credenciais' : ($missing ? count($missing) . ' de ' . count($secretKeys) . ' em branco' : 'Preenchidas')), 'note' => 'Valores nunca exibidos'],
                ['label' => 'Notificações (webhook)', 'value' => $webhook, 'note' => $url],
                ['label' => 'Moedas / recursos', 'value' => $g->supports ? implode(', ', array_slice($g->supports, 0, 6)) : '—'],
            ]],
            ['type' => 'table', 'title' => 'Últimos pedidos nesta forma de pagamento (somente leitura)', 'columns' => ['Pedido', 'Situação', 'Total', 'Data', 'Código da transação'], 'rows' => $rows, 'empty' => 'Nenhum pedido ainda.'],
            ['type' => 'text', 'text' => 'Atenção: "Concluído" ou ter código de transação não prova recebimento. A conferência financeira usa o fluxo já qualificado; esta tela não reabre esse ciclo.'],
        ]];
    },
    'update' => static function (string $id, array $d) {
        $g = ap2_pay_gateway($id);
        if (is_wp_error($g)) return $g;
        $fields = ap2_wcs_fields($g, [], ['enabled']);
        $r = ap2_wcs_save($g, $fields, $d);
        if (is_wp_error($r)) return $r;
        $s = (array) get_option($g->get_option_key(), []);
        if (array_key_exists('pay_enabled', $d)) { $s['enabled'] = $d['pay_enabled'] ? 'yes' : 'no'; update_option($g->get_option_key(), $s, 'yes'); }
        if (array_key_exists('pay_order', $d)) {
            $order = (array) get_option('woocommerce_gateway_order', []);
            $order[$id] = (int) $d['pay_order'];
            update_option('woocommerce_gateway_order', $order);
        }
        archpanel2_audit('update', 'pagamentos', $id, array_keys($d));
        return true;
    },
    'actions' => [
        'ativar' => ['label' => 'Ativar', 'bulk' => true, 'cap' => 'manage_woocommerce', 'run' => static function (string $id) { return ap2_pay_toggle($id, 'yes'); }],
        'desativar' => ['label' => 'Desativar', 'bulk' => true, 'cap' => 'manage_woocommerce', 'danger' => true, 'confirm' => 'Clientes deixarão de ver esta forma de pagamento. Continuar?', 'run' => static function (string $id) { return ap2_pay_toggle($id, 'no'); }],
    ],
]);

function ap2_pay_toggle(string $id, string $state): true|WP_Error {
    $g = ap2_pay_gateway($id);
    if (is_wp_error($g)) return $g;
    $s = (array) get_option($g->get_option_key(), []);
    $s['enabled'] = $state;
    update_option($g->get_option_key(), $s, 'yes');
    archpanel2_audit($state === 'yes' ? 'enable' : 'disable', 'pagamentos', $id);
    return true;
}

archpanel2_view(['id' => 'pagamentos-saude', 'label' => 'Saúde dos pagamentos', 'module' => 'Pagamentos', 'icon' => 'pulse', 'order' => 46, 'cap' => 'manage_woocommerce',
    'help' => 'Resumo operacional: o que está ativo, em qual ambiente e o que pode impedir uma venda. Somente leitura.',
    'blocks' => static function (): array {
        $rows = [];
        $alerts = [];
        $active = 0;
        foreach (WC()->payment_gateways()->payment_gateways() as $id => $g) {
            if ($g->enabled !== 'yes') continue;
            $active++;
            [$webhook] = ap2_pay_webhook($g);
            $env = ap2_pay_env($g);
            $fields = ap2_wcs_fields($g, [], ['enabled']);
            $missing = count(array_filter($fields, static fn($f) => $f['type'] === 'password' && (string) $g->get_option($f['key']) === ''));
            $title = wp_strip_all_tags($g->get_method_title() ?: $g->title);
            $rows[] = ['cells' => [$title, $env, $missing ? "$missing em branco" : 'Ok', $webhook], 'to' => 'pagamentos/' . $id];
            if ($env === 'Teste') $alerts[] = ['text' => "$title está em modo de teste: pagamentos reais não serão processados.", 'to' => 'pagamentos/' . $id];
            if ($missing) $alerts[] = ['text' => "$title tem $missing credencial(is) em branco.", 'to' => 'pagamentos/' . $id];
            if (str_starts_with($id, 'pagbank_') && ap2_pagbank_connection($g) === 'Não conectada') $alerts[] = ['text' => "$title não tem conexão PagBank registrada neste ambiente.", 'to' => 'pagamentos/' . $id];
        }
        if (!$active) $alerts[] = ['text' => 'Nenhuma forma de pagamento ativa: ninguém consegue finalizar compras.'];
        if (!is_ssl() && !str_starts_with((string) home_url(), 'https://')) $alerts[] = ['text' => 'O site não usa HTTPS: gateways costumam recusar.'];
        return [['type' => 'stats', 'items' => [['label' => 'Formas ativas', 'value' => (string) $active], ['label' => 'Total instaladas', 'value' => (string) count(WC()->payment_gateways()->payment_gateways())]]],
            ['type' => 'alerts', 'title' => 'Pontos de atenção', 'items' => $alerts, 'empty' => 'Nenhum ponto de atenção.'],
            ['type' => 'table', 'title' => 'Formas ativas', 'columns' => ['Forma', 'Ambiente', 'Credenciais', 'Notificações'], 'rows' => $rows, 'empty' => 'Nenhuma ativa.']];
    }]);

/** Adaptador explícito para PagBank 2.x: só estado, sem tokens nem renovação OAuth. */
function ap2_pagbank_connection(WC_Payment_Gateway $g): string {
    if (!str_starts_with($g->id, 'pagbank_')) return 'Não se aplica';
    $env=$g->get_option('environment')==='production'?'production':'sandbox';
    $data=(array)get_option('woocommerce_pagbank_connect_data_'.$env,[]);
    return !empty($data['access_token'])?'Conectada (validade não consultada no banco)':'Não conectada';
}
