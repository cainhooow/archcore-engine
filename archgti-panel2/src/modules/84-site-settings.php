<?php
/** Configurações restantes do WordPress/WooCommerce (escrita, mídia, privacidade, moeda e país, visibilidade) e perfil do próprio usuário. */
defined('ABSPATH') || exit;

$pageOptions = static fn() => array_merge([['value' => '', 'label' => '—'], ['value' => '0', 'label' => 'Nenhuma']], array_map(static fn($p) => ['value' => (string) $p->ID, 'label' => $p->post_title], get_pages(['number' => 300, 'post_status' => ['publish', 'draft', 'private']])));

ap2_option_settings(['id' => 'config-escrita', 'label' => 'Escrita', 'module' => 'Configurações', 'icon' => 'book', 'order' => 74, 'cap' => 'manage_options'], [
    'category' => ['default_category', static fn() => ['label' => 'Categoria padrão dos posts', 'type' => 'select', 'options' => array_map(static fn($t) => ['value' => (string) $t->term_id, 'label' => $t->name], get_terms(['taxonomy' => 'category', 'hide_empty' => false, 'number' => 300]) ?: [])]],
    'format' => ['default_post_format', ['label' => 'Formato padrão dos posts', 'type' => 'select', 'options' => archpanel2_options(['0' => 'Padrão', 'aside' => 'Nota', 'gallery' => 'Galeria', 'image' => 'Imagem', 'quote' => 'Citação', 'status' => 'Status', 'video' => 'Vídeo', 'audio' => 'Áudio', 'chat' => 'Chat', 'link' => 'Link'])]],
    'smilies' => ['use_smilies', ['label' => 'Converter :) em carinhas', 'type' => 'boolean']],
]);
ap2_option_settings(['id' => 'config-midia', 'label' => 'Mídia', 'module' => 'Configurações', 'icon' => 'image', 'order' => 75, 'cap' => 'manage_options',
    'help' => 'Tamanhos gerados a cada imagem enviada. Mudar não refaz as imagens antigas.'], [
    'thumb_w' => ['thumbnail_size_w', ['label' => 'Miniatura: largura (px)', 'type' => 'integer', 'min' => 0]],
    'thumb_h' => ['thumbnail_size_h', ['label' => 'Miniatura: altura (px)', 'type' => 'integer', 'min' => 0]],
    'medium_w' => ['medium_size_w', ['label' => 'Média: largura máxima (px)', 'type' => 'integer', 'min' => 0]],
    'medium_h' => ['medium_size_h', ['label' => 'Média: altura máxima (px)', 'type' => 'integer', 'min' => 0]],
    'large_w' => ['large_size_w', ['label' => 'Grande: largura máxima (px)', 'type' => 'integer', 'min' => 0]],
    'large_h' => ['large_size_h', ['label' => 'Grande: altura máxima (px)', 'type' => 'integer', 'min' => 0]],
    'folders' => ['uploads_use_yearmonth_folders', ['label' => 'Organizar uploads em pastas por mês e ano', 'type' => 'boolean']],
]);
ap2_option_settings(['id' => 'config-privacidade', 'label' => 'Política de privacidade', 'module' => 'Privacidade', 'icon' => 'shield', 'order' => 60, 'cap' => 'manage_privacy_options'], [
    'policy' => ['wp_page_for_privacy_policy', static fn() => ['label' => 'Página da política de privacidade', 'type' => 'select', 'options' => $GLOBALS['ap2_page_options']()]],
]);
$GLOBALS['ap2_page_options'] = $pageOptions;

function ap2_country_options(): array {
    $out = [];
    foreach (WC()->countries->get_countries() as $code => $name) $out[] = ['value' => $code, 'label' => $name];
    foreach (WC()->countries->get_states('BR') ?: [] as $code => $name) $out[] = ['value' => "BR:$code", 'label' => "Brasil — $name"];
    $cur = (string) get_option('woocommerce_default_country');
    if ($cur !== '' && !in_array($cur, array_column($out, 'value'), true)) $out[] = ['value' => $cur, 'label' => 'Atual: ' . $cur];
    return $out;
}
function ap2_currency_options(): array {
    $map = [];
    foreach (get_woocommerce_currencies() as $code => $name) $map[$code] = html_entity_decode(wp_strip_all_tags("$name ($code)"), ENT_QUOTES, 'UTF-8');
    return archpanel2_options($map);
}
if (function_exists('WC')) {
    ap2_option_settings(['id' => 'config-moeda', 'label' => 'Moeda e países', 'module' => 'Configurações', 'icon' => 'store', 'order' => 66, 'cap' => 'manage_woocommerce',
        'help' => 'Como os preços aparecem e para onde a loja vende. Trocar a moeda não converte os preços já cadastrados.'], [
        'country' => ['woocommerce_default_country', static fn() => ['label' => 'País/estado da loja', 'type' => 'select', 'options' => ap2_country_options()]],
        'currency' => ['woocommerce_currency', static fn() => ['label' => 'Moeda', 'type' => 'select', 'options' => ap2_currency_options()]],
        'pos' => ['woocommerce_currency_pos', ['label' => 'Posição do símbolo', 'type' => 'select', 'options' => archpanel2_options(['left' => 'Antes (R$99)', 'right' => 'Depois (99R$)', 'left_space' => 'Antes, com espaço (R$ 99)', 'right_space' => 'Depois, com espaço (99 R$)'])]],
        'thousand' => ['woocommerce_price_thousand_sep', ['label' => 'Separador de milhar', 'type' => 'text', 'max' => 1]],
        'decimal' => ['woocommerce_price_decimal_sep', ['label' => 'Separador decimal', 'type' => 'text', 'max' => 1]],
        'decimals' => ['woocommerce_price_num_decimals', ['label' => 'Casas decimais', 'type' => 'integer', 'min' => 0]],
        'shipping' => ['woocommerce_ship_to_countries', ['label' => 'Entregar para', 'type' => 'select', 'options' => archpanel2_options([
            '' => 'Países onde a loja vende', 'all' => 'Todos os países', 'specific' => 'Só países escolhidos', 'disabled' => 'Desativar entregas',
        ])]],
        'ship_specific' => ['woocommerce_specific_ship_to_countries', static fn() => [
            'label' => 'Países de entrega', 'type' => 'multiselect', 'showIf' => ['shipping' => 'specific'],
            'options' => archpanel2_options(WC()->countries->get_countries()),
        ]],
    ] + ap2_sales_countries('selling'), static function (array $data) {
        if ($data['shipping'] === 'specific' && empty($data['ship_specific'])) {
            return archpanel2_error('Selecione pelo menos um país de entrega.', 422, ['ship_specific' => 'Escolha um ou mais países.']);
        }
        return ap2_validate_sales_countries($data);
    });
    ap2_option_settings(['id' => 'config-visibilidade', 'label' => 'Visibilidade da loja', 'module' => 'Configurações', 'icon' => 'store', 'order' => 67, 'cap' => 'manage_woocommerce',
        'help' => 'Modo "em breve" esconde a loja dos visitantes. Quem tem permissão de administração continua vendo.'], [
        'soon' => ['woocommerce_coming_soon', ['label' => 'Modo "em breve" ativo', 'type' => 'boolean']],
        'pages_only' => ['woocommerce_store_pages_only', ['label' => 'Esconder só as páginas da loja (o resto do site continua público)', 'type' => 'boolean']],
    ]);
}

/* Perfil do próprio usuário */
archpanel2_settings([
    'id' => 'meu-perfil', 'label' => 'Meu perfil', 'module' => 'Administração', 'icon' => 'users', 'order' => 90, 'cap' => 'read',
    'help' => 'Seus dados de acesso. Trocar e-mail ou senha exige a senha atual. A verificação em duas etapas (MFA), se existir, continua a do plugin que a fornece.',
    'fields' => static fn() => [
        ['key' => 'first_name', 'label' => 'Nome', 'type' => 'text', 'max' => 60, 'section' => 'Dados'],
        ['key' => 'last_name', 'label' => 'Sobrenome', 'type' => 'text', 'max' => 60],
        ['key' => 'display_name', 'label' => 'Nome exibido', 'type' => 'text', 'required' => true, 'max' => 100],
        ['key' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true, 'section' => 'Acesso'],
        ['key' => 'new_password', 'label' => 'Nova senha', 'type' => 'password', 'help' => 'Em branco mantém a atual. Mínimo de 12 caracteres.'],
        ['key' => 'current_password', 'label' => 'Senha atual', 'type' => 'password', 'help' => 'Obrigatória para trocar e-mail ou senha.'],
    ],
    'load' => static function () { $u = wp_get_current_user(); return ['first_name' => (string) $u->first_name, 'last_name' => (string) $u->last_name, 'display_name' => $u->display_name, 'email' => $u->user_email, 'new_password' => '', 'current_password' => '']; },
    'save' => static function (array $d) {
        $u = wp_get_current_user();
        $sensitive = ($d['email'] ?? $u->user_email) !== $u->user_email || !empty($d['new_password']);
        if ($sensitive && !wp_check_password((string) ($d['current_password'] ?? ''), $u->user_pass, $u->ID)) return archpanel2_error('A senha atual não confere.', 403, ['current_password' => 'Senha incorreta.']);
        if (!empty($d['new_password']) && strlen($d['new_password']) < 12) return archpanel2_error('A nova senha precisa ter ao menos 12 caracteres.', 422, ['new_password' => 'Mínimo de 12 caracteres.']);
        if (isset($d['email']) && $d['email'] !== $u->user_email && email_exists($d['email'])) return archpanel2_error('Este e-mail já está em uso.', 422, ['email' => 'Já em uso.']);
        $args = ['ID' => $u->ID, 'first_name' => $d['first_name'] ?? '', 'last_name' => $d['last_name'] ?? '', 'display_name' => $d['display_name'] ?? $u->display_name, 'user_email' => $d['email'] ?? $u->user_email];
        if (!empty($d['new_password'])) $args['user_pass'] = $d['new_password'];
        $r = wp_update_user($args);
        if (is_wp_error($r)) return archpanel2_error($r->get_error_message(), 422);
        if (!empty($d['new_password'])) { wp_set_current_user($u->ID); wp_set_auth_cookie($u->ID, true); }
        archpanel2_audit('update', 'meu-perfil', (string) $u->ID, $sensitive ? ['email/senha'] : ['dados']);
        return true;
    },
]);
