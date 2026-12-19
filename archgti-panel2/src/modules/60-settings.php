<?php
/** Configurações: apenas opções listadas aqui podem ser lidas ou gravadas. */
defined('ABSPATH') || exit;

/** Registra um formulário sobre opções do WordPress. $map: chave => [opção, definição]. */
function ap2_option_settings(array $screen, array $map, ?callable $validate = null): void {
    $boolean = static fn(string $option, $value) => match ($option) {
        'blog_public' => $value ? '1' : '0',
        'default_comment_status', 'default_ping_status' => $value ? 'open' : 'closed',
        'uploads_use_yearmonth_folders', 'use_smilies', 'comment_moderation', 'comment_registration', 'require_name_email', 'comments_notify' => $value ? '1' : '',
        default => $value ? 'yes' : 'no',
    };
    archpanel2_settings($screen + [
        'fields' => static fn() => array_values(array_map(static fn($key, $item) => ['key' => $key] + (is_callable($item[1]) ? $item[1]() : $item[1]), array_keys($map), $map)),
        'load' => static function () use ($map): array {
            $out = [];
            foreach ($map as $key => [$option, $field]) {
                $field = is_callable($field) ? $field() : $field;
                $value = get_option($option);
                $out[$key] = in_array($field['type'], ['multiselect', 'tags'], true) ? array_values(array_filter((array) $value, static fn($v) => is_scalar($v) && (string) $v !== '')) : ($field['type'] === 'boolean' ? in_array((string) $value, ['1', 'yes', 'open'], true) : (string) $value);
            }
            return $out;
        },
        'save' => static function (array $data) use ($map, $boolean, $validate) {
            if ($validate) {
                $result = $validate($data);
                if (is_wp_error($result)) return $result;
            }
            foreach ($map as $key => [$option, $field]) {
                if (!array_key_exists($key, $data)) continue;
                $field = is_callable($field) ? $field() : $field;
                $value = $field['type'] === 'boolean' ? $boolean($option, $data[$key]) : $data[$key];
                // Formatador original do WooCommerce: também reagenda o cancelamento de pedidos não pagos.
                if ($option === 'woocommerce_hold_stock_minutes') $value = apply_filters('woocommerce_admin_settings_sanitize_option_' . $option, $value, ['id' => $option], $value);
                update_option($option, $value);
            }
            return true;
        },
    ]);
}

ap2_option_settings(['id' => 'config-geral', 'label' => 'Geral', 'module' => 'Configurações', 'icon' => 'gear', 'order' => 70, 'cap' => 'manage_options'], [
    'name' => ['blogname', ['label' => 'Nome do site', 'type' => 'text', 'required' => true, 'max' => 100]],
    'description' => ['blogdescription', ['label' => 'Frase de apresentação', 'type' => 'text', 'max' => 200]],
    'date_format' => ['date_format', ['label' => 'Formato de data', 'type' => 'text', 'max' => 30]],
    'time_format' => ['time_format', ['label' => 'Formato de hora', 'type' => 'text', 'max' => 30]],
    'week' => ['start_of_week', ['label' => 'Semana começa em', 'type' => 'select', 'options' => [['value' => '0', 'label' => 'Domingo'], ['value' => '1', 'label' => 'Segunda-feira']]]],
]);
ap2_option_settings(['id' => 'config-leitura', 'label' => 'Leitura', 'module' => 'Configurações', 'icon' => 'book', 'order' => 71, 'cap' => 'manage_options'], [
    'per_page' => ['posts_per_page', ['label' => 'Posts por página', 'type' => 'integer', 'min' => 1, 'required' => true]],
    'front' => ['show_on_front', ['label' => 'Página inicial mostra', 'type' => 'select', 'options' => [['value' => 'posts', 'label' => 'Posts recentes'], ['value' => 'page', 'label' => 'Uma página']]]],
    'front_page' => ['page_on_front', static fn() => ['label' => 'Página inicial', 'type' => 'select', 'options' => array_merge([['value' => '0', 'label' => '—']], array_map(static fn($p) => ['value' => (string) $p->ID, 'label' => $p->post_title], get_pages(['number' => 200])))]],
    'public' => ['blog_public', ['label' => 'Permitir que buscadores indexem o site', 'type' => 'boolean']],
]);
ap2_option_settings(['id' => 'config-discussao', 'label' => 'Discussão', 'module' => 'Configurações', 'icon' => 'chat', 'order' => 72, 'cap' => 'manage_options'], [
    'comments' => ['default_comment_status', ['label' => 'Permitir comentários em novos conteúdos', 'type' => 'boolean']],
    'moderation' => ['comment_moderation', ['label' => 'Todo comentário precisa de aprovação', 'type' => 'boolean']],
    'name_email' => ['require_name_email', ['label' => 'Exigir nome e e-mail', 'type' => 'boolean']],
    'registration' => ['comment_registration', ['label' => 'Exigir conta para comentar', 'type' => 'boolean']],
    'notify' => ['comments_notify', ['label' => 'Avisar por e-mail sobre novos comentários', 'type' => 'boolean']],
]);

archpanel2_settings([
    'id' => 'config-links', 'label' => 'Links permanentes', 'module' => 'Configurações', 'icon' => 'link', 'order' => 73, 'cap' => 'manage_options',
    'help' => 'Mudar a estrutura altera os endereços já publicados.',
    'fields' => static function () {
        $current = (string) get_option('permalink_structure');
        $options = ['/%postname%/' => 'Nome do post', '/%year%/%monthnum%/%postname%/' => 'Mês e nome', '/%category%/%postname%/' => 'Categoria e nome'];
        if ($current !== '' && !isset($options[$current])) $options[$current] = 'Atual: ' . $current;
        if ($current === '') $options[''] = 'Padrão (com números)';
        return [['key' => 'structure', 'label' => 'Estrutura', 'type' => 'select', 'options' => archpanel2_options($options)]];
    },
    'load' => static fn() => ['structure' => (string) get_option('permalink_structure')],
    'save' => static function (array $data) {
        if ($data['structure'] === (string) get_option('permalink_structure')) return true;
        require_once ABSPATH . 'wp-admin/includes/misc.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        global $wp_rewrite;
        $wp_rewrite->set_permalink_structure($data['structure']);
        flush_rewrite_rules(true);
        return true;
    },
]);

function ap2_sales_countries(string $modeKey): array {
    $list = static fn(string $label, string $mode) => static fn() => [
        'label' => $label, 'type' => 'multiselect', 'showIf' => [$modeKey => $mode],
        'options' => archpanel2_options(WC()->countries->get_countries()),
    ];
    return [
        $modeKey => ['woocommerce_allowed_countries', ['label' => 'Vender para', 'type' => 'select', 'options' =>
            archpanel2_options(['all' => 'Todos os países', 'all_except' => 'Todos, exceto alguns', 'specific' => 'Só países escolhidos'])]],
        'specific' => ['woocommerce_specific_allowed_countries', $list('Países de venda', 'specific')],
        'except' => ['woocommerce_all_except_countries', $list('Países excluídos da venda', 'all_except')],
    ];
}

function ap2_validate_sales_countries(array $data) {
    if (($data['allowed'] ?? $data['selling'] ?? '') === 'specific' && empty($data['specific'])) {
        return archpanel2_error('Selecione pelo menos um país de venda.', 422, ['specific' => 'Escolha um ou mais países.']);
    }
    return true;
}

if (function_exists('WC')) {
    ap2_option_settings(['id' => 'config-loja', 'label' => 'Loja', 'module' => 'Configurações', 'icon' => 'store', 'order' => 60, 'cap' => 'manage_woocommerce'], [
        'address' => ['woocommerce_store_address', ['label' => 'Endereço', 'type' => 'text', 'max' => 200]],
        'city' => ['woocommerce_store_city', ['label' => 'Cidade', 'type' => 'text', 'max' => 100]],
        'postcode' => ['woocommerce_store_postcode', ['label' => 'CEP', 'type' => 'text', 'max' => 20]],
        'address_2' => ['woocommerce_store_address_2', ['label' => 'Complemento', 'type' => 'text', 'max' => 200]],
        'country' => ['woocommerce_default_country', static fn() => ['label' => 'País e estado da loja', 'type' => 'select', 'options' => ap2_country_options()]],
        'customer_location' => ['woocommerce_default_customer_address', ['label' => 'Localização padrão do cliente', 'type' => 'select', 'options' => archpanel2_options(['' => 'Nenhuma', 'base' => 'Endereço da loja', 'geolocation' => 'Geolocalização', 'geolocation_ajax' => 'Geolocalização com suporte a cache'])]],
        'taxes' => ['woocommerce_calc_taxes', ['label' => 'Ativar impostos', 'type' => 'boolean']],
        'coupons' => ['woocommerce_enable_coupons', ['label' => 'Aceitar cupons', 'type' => 'boolean']],
        'guest' => ['woocommerce_enable_guest_checkout', ['label' => 'Permitir compra sem conta', 'type' => 'boolean']],
        'reviews' => ['woocommerce_enable_reviews', ['label' => 'Aceitar avaliações de produtos', 'type' => 'boolean']],
        'sequential' => ['woocommerce_calc_discounts_sequentially', ['label' => 'Aplicar cupons um sobre o outro (em sequência)', 'type' => 'boolean']],
        'shipping_debug' => ['woocommerce_shipping_debug_mode', ['label' => 'Modo de diagnóstico do frete (ignora o cache)', 'type' => 'boolean']],
    ] + ap2_sales_countries('allowed'), 'ap2_validate_sales_countries');
    ap2_option_settings(['id' => 'config-estoque', 'label' => 'Produtos e estoque', 'module' => 'Configurações', 'icon' => 'box', 'order' => 61, 'cap' => 'manage_woocommerce'], [
        'manage' => ['woocommerce_manage_stock', ['label' => 'Controlar estoque', 'type' => 'boolean']],
        'low' => ['woocommerce_notify_low_stock_amount', ['label' => 'Avisar estoque baixo a partir de', 'type' => 'integer', 'min' => 0]],
        'out' => ['woocommerce_notify_no_stock_amount', ['label' => 'Considerar esgotado a partir de', 'type' => 'integer', 'min' => 0]],
        'hide' => ['woocommerce_hide_out_of_stock_items', ['label' => 'Esconder esgotados na loja', 'type' => 'boolean']],
        'hold' => ['woocommerce_hold_stock_minutes', ['label' => 'Reservar estoque de pedido não pago (minutos)', 'type' => 'integer', 'min' => 0, 'help' => 'Passado o prazo, o pedido pendente é cancelado. Vazio desliga.']],
        'mail_low' => ['woocommerce_notify_low_stock', ['label' => 'Enviar e-mail de estoque baixo', 'type' => 'boolean']],
        'mail_out' => ['woocommerce_notify_no_stock', ['label' => 'Enviar e-mail de produto esgotado', 'type' => 'boolean']],
        'mail_to' => ['woocommerce_stock_email_recipient', ['label' => 'E-mails que recebem os avisos', 'type' => 'text', 'max' => 400, 'help' => 'Separe por vírgula.']],
        'format' => ['woocommerce_stock_format', ['label' => 'Mostrar quantidade na loja', 'type' => 'select', 'options' => archpanel2_options(['' => 'Sempre', 'low_amount' => 'Só quando estiver baixo', 'no_amount' => 'Nunca'])]],
        'weight' => ['woocommerce_weight_unit', ['label' => 'Unidade de peso', 'type' => 'select', 'options' => [['value' => 'kg', 'label' => 'kg'], ['value' => 'g', 'label' => 'g']]]],
        'dimension' => ['woocommerce_dimension_unit', ['label' => 'Unidade de medida', 'type' => 'select', 'options' => [['value' => 'cm', 'label' => 'cm'], ['value' => 'm', 'label' => 'm'], ['value' => 'mm', 'label' => 'mm']]]],
    ], static function (array $data) {
        foreach (array_filter(array_map('trim', explode(',', (string) ($data['mail_to'] ?? '')))) as $mail) {
            if (!is_email($mail)) return archpanel2_error('Revise os e-mails de aviso.', 422, ['mail_to' => 'E-mail inválido: ' . $mail]);
        }
        return true;
    });
    ap2_option_settings(['id' => 'config-downloads', 'label' => 'Downloads de produtos', 'module' => 'Configurações', 'icon' => 'box', 'order' => 62, 'cap' => 'manage_woocommerce'], [
        'method' => ['woocommerce_file_download_method', ['label' => 'Forma de entrega do arquivo', 'type' => 'select', 'options' => archpanel2_options(['force' => 'Forçar download', 'xsendfile' => 'X-Accel / X-Sendfile', 'redirect' => 'Somente redirecionar (inseguro)'])]],
        'fallback' => ['woocommerce_downloads_redirect_fallback_allowed', ['label' => 'Redirecionar se a entrega forçada falhar', 'type' => 'boolean']],
        'inline' => ['woocommerce_downloads_deliver_inline', ['label' => 'Abrir no navegador em vez de baixar', 'type' => 'boolean']],
        'login' => ['woocommerce_downloads_require_login', ['label' => 'Exigir login para baixar', 'type' => 'boolean']],
        'after_payment' => ['woocommerce_downloads_grant_access_after_payment', ['label' => 'Liberar após o pagamento', 'type' => 'boolean']],
        'hash' => ['woocommerce_downloads_add_hash_to_filename', ['label' => 'Acrescentar código ao nome do arquivo', 'type' => 'boolean']],
        'partial' => ['woocommerce_downloads_count_partial', ['label' => 'Contar download parcial', 'type' => 'boolean']],
    ]);
}

/* ---------- Informações do negócio (agce_*) ---------- */
if (function_exists('agce_business') && function_exists('agce_business_save')) {
    $days = ['mon' => 'Segunda', 'tue' => 'Terça', 'wed' => 'Quarta', 'thu' => 'Quinta', 'fri' => 'Sexta', 'sat' => 'Sábado', 'sun' => 'Domingo'];
    $text = static fn($ranges) => $ranges === null ? '' : ($ranges === [] ? 'fechado' : implode(', ', array_map(static fn($r) => $r[0] . '-' . $r[1], $ranges)));
    $locationFields = static function (string $id) use ($days): array {
        $fields = [];
        foreach (['name' => 'Nome da unidade', 'street' => 'Endereço', 'district' => 'Bairro', 'city' => 'Cidade', 'state' => 'UF', 'zip' => 'CEP', 'phone' => 'Telefone', 'whatsapp' => 'WhatsApp', 'email' => 'E-mail'] as $key => $label) $fields[] = ['key' => $key, 'label' => $label, 'type' => $key === 'email' ? 'email' : 'text', 'section' => 'Dados', 'max' => 190];
        foreach (['hours' => 'Horário da loja', 'service_hours' => 'Atendimento por WhatsApp'] as $group => $section) foreach ($days as $day => $label) $fields[] = ['key' => $group . '_' . $day, 'label' => $label, 'type' => 'text', 'section' => $section, 'help' => $day === 'mon' ? 'Ex.: 09:30-12:00, 13:00-18:00 · “fechado” · vazio = não informado' : ''];
        return array_merge($fields, [
            ['key' => 'exceptions', 'label' => 'Feriados e datas especiais', 'type' => 'textarea', 'section' => 'Feriados e fechamentos', 'help' => 'Uma por linha: 2026-12-24 09:30-13:00 Véspera · 12-25 fechado Natal'],
            ['key' => 'closure_from', 'label' => 'Fechado temporariamente de', 'type' => 'date', 'section' => 'Feriados e fechamentos'],
            ['key' => 'closure_to', 'label' => 'até', 'type' => 'date', 'section' => 'Feriados e fechamentos'],
            ['key' => 'closure_message', 'label' => 'Aviso durante o fechamento', 'type' => 'text', 'section' => 'Feriados e fechamentos', 'max' => 190],
        ]);
    };
    $save = static function (array $input) {
        $errors = agce_business_input_errors($input);
        if ($errors) return archpanel2_error('Revise os horários: ' . implode('; ', array_slice($errors, 0, 5)));
        agce_business_save($input);
        return true;
    };
    $order = 62;
    foreach (array_keys(agce_business()['locations']) as $id) {
        archpanel2_settings([
            'id' => 'unidade-' . sanitize_key($id), 'label' => 'Unidade ' . agce_business()['locations'][$id]['name'], 'module' => 'Negócio', 'icon' => 'pin', 'order' => $order++, 'cap' => 'manage_woocommerce',
            'help' => 'Usado pela vitrine, WhatsApp, rodapé e SEO.',
            'fields' => static fn() => $locationFields($id),
            'load' => static function () use ($id, $days, $text) {
                $l = agce_business()['locations'][$id];
                $out = [];
                foreach (['name', 'street', 'district', 'city', 'state', 'zip', 'phone', 'whatsapp', 'email'] as $key) $out[$key] = (string) ($l[$key] ?? '');
                foreach (['hours', 'service_hours'] as $group) foreach (array_keys($days) as $day) $out[$group . '_' . $day] = ($l[$group] ?? null) === null ? '' : $text($l[$group][$day] ?? []);
                $out['exceptions'] = implode("\n", array_map(static fn($e) => trim($e['date'] . ' ' . ($e['hours'] ? str_replace(', ', ',', $text($e['hours'])) : 'fechado') . ' ' . $e['label']), (array) ($l['exceptions'] ?? [])));
                foreach (['from', 'to', 'message'] as $key) $out['closure_' . $key] = (string) ($l['closure'][$key] ?? '');
                return $out;
            },
            'save' => static function (array $data) use ($id, $days, $save) {
                $all = agce_business();
                // Reenvia todas as unidades no formato que o serviço entende, trocando apenas esta.
                $input = ['identity' => $all['identity'] ?? [], 'messages' => $all['messages'], 'locations' => $all['locations']];
                $row = $all['locations'][$id];
                foreach (['name', 'street', 'district', 'city', 'state', 'zip', 'phone', 'whatsapp', 'email'] as $key) $row[$key] = $data[$key] ?? ($row[$key] ?? '');
                foreach (['hours', 'service_hours'] as $group) {
                    $week = [];
                    foreach (array_keys($days) as $day) { $value = trim((string) ($data[$group . '_' . $day] ?? '')); $week[$day] = mb_strtolower($value) === 'fechado' ? 'fechado' : $value; }
                    $row[$group] = $week;
                }
                $row['exceptions'] = (string) ($data['exceptions'] ?? '');
                $row['closure'] = ['from' => $data['closure_from'] ?? '', 'to' => $data['closure_to'] ?? '', 'message' => $data['closure_message'] ?? ''];
                if ($row['closure']['from'] && $row['closure']['to'] && $row['closure']['from'] > $row['closure']['to']) return archpanel2_error('O fim do fechamento vem antes do início.', 422, ['closure_to' => 'Data anterior ao início.']);
                $input['locations'][$id] = $row;
                return $save($input);
            },
        ]);
    }
    archpanel2_settings([
        'id' => 'mensagens-whatsapp', 'label' => 'Mensagens do WhatsApp', 'module' => 'Negócio', 'icon' => 'chat', 'order' => 66, 'cap' => 'manage_woocommerce',
        'fields' => [
            ['key' => 'greeting_open', 'label' => 'Saudação com a loja aberta', 'type' => 'text'], ['key' => 'greeting_closed', 'label' => 'Saudação fora do horário', 'type' => 'text'],
            ['key' => 'cta_open', 'label' => 'Botão com a loja aberta', 'type' => 'text', 'max' => 60], ['key' => 'cta_closed', 'label' => 'Botão fora do horário', 'type' => 'text', 'max' => 60],
        ],
        'load' => static fn() => array_intersect_key(agce_business()['messages'], array_flip(['greeting_open', 'greeting_closed', 'cta_open', 'cta_closed'])),
        'save' => static function (array $data) use ($save) {
            $all = agce_business();
            return $save(['identity' => $all['identity'] ?? [], 'locations' => $all['locations'], 'messages' => array_merge($all['messages'], $data)]);
        },
    ]);
}

if (function_exists('agce_provider_save')) {
    $strings = ['brand' => 'Marca', 'website' => 'Site', 'email' => 'E-mail de suporte', 'phone' => 'Telefone', 'whatsapp' => 'WhatsApp (https)', 'instagram' => 'Instagram', 'signature' => 'Texto de assinatura', 'support_text' => 'Texto do suporte técnico'];
    archpanel2_settings([
        'id' => 'suporte-archgti', 'label' => 'Suporte técnico ArchGTi', 'module' => 'Negócio', 'icon' => 'tool', 'order' => 67, 'cap' => 'manage_options',
        'fields' => static fn() => array_merge(
            array_map(static fn($k, $l) => ['key' => $k, 'label' => $l, 'type' => 'text', 'max' => 200], array_keys($strings), $strings),
            array_map(static fn($k, $l) => ['key' => 'place_' . $k, 'label' => $l, 'type' => 'boolean', 'section' => 'Onde aparece'], array_keys(agce_provider_places()), agce_provider_places())
        ),
        'load' => static function () use ($strings) {
            $p = agce_provider();
            $out = array_intersect_key($p, $strings);
            foreach (array_keys(agce_provider_places()) as $key) $out['place_' . $key] = !empty($p['places'][$key]);
            return $out;
        },
        'save' => static function (array $data) use ($strings) {
            $input = array_intersect_key($data, $strings);
            foreach (array_keys(agce_provider_places()) as $key) $input['places'][$key] = !empty($data['place_' . $key]);
            $result = agce_provider_save($input);
            return is_wp_error($result) ? archpanel2_error($result->get_error_message()) : true;
        },
    ]);
}

/* ---------- Consentimento e privacidade ---------- */
if (function_exists('agco_save')) {
    archpanel2_settings([
        'id' => 'consentimento', 'label' => 'Cookies e consentimento', 'module' => 'Privacidade', 'icon' => 'shield', 'order' => 90, 'cap' => 'manage_options',
        'fields' => static fn() => array_merge([
            ['key' => 'enabled', 'label' => 'Mostrar o aviso de cookies', 'type' => 'boolean'],
            ['key' => 'title', 'label' => 'Título do aviso', 'type' => 'text', 'max' => 120],
            ['key' => 'text', 'label' => 'Texto do aviso', 'type' => 'textarea'],
            ['key' => 'days', 'label' => 'Lembrar a escolha por (dias)', 'type' => 'integer', 'min' => 30],
            ['key' => 'gtm', 'label' => 'Gerenciador de tags carrega com', 'type' => 'select', 'options' => [['value' => 'analytics', 'label' => 'Análise'], ['value' => 'both', 'label' => 'Análise e publicidade']]],
            ['key' => 'renew', 'label' => 'Pedir a escolha novamente a todos', 'type' => 'boolean'],
        ], array_map(static fn($k, $c) => ['key' => 'rule_' . $k, 'label' => 'Regras: ' . (is_array($c) ? ($c['label'] ?? $k) : $c), 'type' => 'textarea', 'section' => 'Regras de bloqueio'], array_keys(agco_categories()), agco_categories())),
        'load' => static function () {
            $s = agco_settings();
            $out = ['enabled' => !empty($s['enabled']), 'title' => $s['title'], 'text' => $s['text'], 'days' => (string) $s['days'], 'gtm' => $s['gtm'], 'renew' => false];
            foreach (array_keys(agco_categories()) as $key) $out['rule_' . $key] = (string) ($s['rules'][$key] ?? '');
            return $out;
        },
        'save' => static function (array $data) {
            $rules = [];
            foreach (array_keys(agco_categories()) as $key) $rules[$key] = $data['rule_' . $key] ?? '';
            if (!function_exists('agco_save')) return archpanel2_error('Plugin de consentimento indisponível.');
            agco_save(['rules' => $rules] + $data);
            return true;
        },
    ]);
}

$requestStatus = ['request-pending' => 'Aguardando confirmação', 'request-confirmed' => 'Confirmado', 'request-completed' => 'Concluído', 'request-failed' => 'Falhou'];
archpanel2_resource([
    'id' => 'solicitacoes-de-dados', 'label' => 'Solicitações de dados', 'singular' => 'Solicitação', 'module' => 'Privacidade', 'icon' => 'lock', 'order' => 91,
    'help' => 'Pedidos de exportação ou apagamento (LGPD). A pessoa confirma por e-mail.',
    'caps' => ['list' => 'manage_privacy_options', 'create' => 'manage_privacy_options', 'update' => 'manage_privacy_options'],
    'columns' => [['key' => 'email', 'label' => 'E-mail'], ['key' => 'kind', 'label' => 'Tipo'], ['key' => 'date', 'label' => 'Aberta em'], ['key' => 'status', 'label' => 'Situação', 'type' => 'status']],
    'list' => static function (array $q) use ($requestStatus): array {
        $query = new WP_Query(['post_type' => 'user_request', 'post_status' => 'any', 'posts_per_page' => $q['per_page'], 'paged' => $q['page'], 's' => $q['search']]);
        return ['total' => (int) $query->found_posts, 'items' => array_map(static fn($p) => ['id' => (string) $p->ID, 'email' => $p->post_title, 'kind' => $p->post_name === 'export_personal_data' ? 'Exportação' : 'Apagamento', 'date' => mysql2date('d/m/Y', $p->post_date), 'status' => $requestStatus[$p->post_status] ?? $p->post_status], $query->posts)];
    },
    'fields' => static fn(?string $id) => $id ? [] : [
        ['key' => 'email', 'label' => 'E-mail da pessoa', 'type' => 'email', 'required' => true],
        ['key' => 'kind', 'label' => 'Tipo de pedido', 'type' => 'select', 'required' => true, 'options' => [['value' => 'export_personal_data', 'label' => 'Exportar dados'], ['value' => 'remove_personal_data', 'label' => 'Apagar dados']]],
    ],
    'create' => static function (array $d) {
        $id = wp_create_user_request($d['email'], $d['kind']);
        if (is_wp_error($id)) return archpanel2_error($id->get_error_message());
        wp_send_user_request($id);
        return $id;
    },
    'get' => static function (string $id) use ($requestStatus) {
        $r = wp_get_user_request((int) $id);
        if (!$r) return archpanel2_error('Solicitação não encontrada.', 404);
        return ['_title' => $r->email, '_status' => $r->status, '_panels' => [['type' => 'stats', 'items' => [['label' => 'Situação', 'value' => $requestStatus[$r->status] ?? $r->status], ['label' => 'Tipo', 'value' => $r->action_name === 'export_personal_data' ? 'Exportação' : 'Apagamento']]]],
            '_links' => [['label' => 'Processar na administração legada', 'legacy' => $r->action_name === 'export_personal_data' ? 'export-personal-data.php' : 'erase-personal-data.php']]];
    },
    'actions' => ['reenviar' => ['label' => 'Reenviar confirmação', 'visible' => static fn($v) => $v['_status'] === 'request-pending', 'run' => static function (string $id) { $r = wp_send_user_request((int) $id); return is_wp_error($r) ? archpanel2_error($r->get_error_message()) : true; }]],
]);
