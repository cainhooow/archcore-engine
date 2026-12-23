<?php
/**
 * E-mails da loja (transacionais) nativos: tipos, ativação, destinatários, assunto/título, identidade, visual, teste e restauração.
 * Separados das campanhas (Marketing Engine). A assinatura de suporte ArchGTi é a do Conversion Engine (agce_provider_*), apenas exibida aqui.
 * SMTP/DKIM/SPF/DMARC não são tocados.
 */
defined('ABSPATH') || exit;
if (!function_exists('WC')) return;

function ap2_mail_get(string $id): WC_Email|WP_Error {
    foreach (WC()->mailer()->get_emails() as $e) if ($e->id === $id) return $e;
    return archpanel2_error('E-mail não encontrado.', 404);
}

const AP2_MAIL_KEYS = ['enabled', 'recipient', 'subject', 'subject_full', 'subject_partial', 'heading', 'heading_full', 'heading_partial', 'additional_content', 'email_type', 'cc', 'bcc'];

function ap2_mail_fields(WC_Email $e): array {
    $fields = ap2_wcs_fields($e, AP2_MAIL_KEYS);
    foreach ($fields as &$f) {
        if ($f['key'] === 'enabled') $f['label'] = 'Enviar este e-mail';
        if ($f['key'] === 'additional_content') $f['label'] = 'Texto adicional (antes do rodapé)';
        if ($f['key'] === 'email_type') $f['label'] = 'Formato';
    }
    return $fields;
}

/** Moldura do WooCommerce (cabeçalho, cores, rodapé e assinatura) em volta de um corpo de exemplo. */
function ap2_mail_html(WC_Email $e, string $heading, string $body): string {
    ob_start();
    wc_get_template('emails/email-header.php', ['email_heading' => $heading, 'email' => $e]);
    echo '<div style="font-size:14px;line-height:1.5">' . $body . '</div>';
    wc_get_template('emails/email-footer.php', ['email' => $e]);
    $html = ob_get_clean();
    return $e->style_inline($html);
}

function ap2_mail_sample(WC_Email $e): array {
    $placeholders = array_keys($e->placeholders);
    $map = ['{order_date}' => wp_date('d/m/Y'), '{order_number}' => '1234', '{site_title}' => get_bloginfo('name'), '{site_url}' => home_url(), '{customer_name}' => 'Maria', '{billing_first_name}' => 'Maria', '{order_billing_full_name}' => 'Maria Souza'];
    $subject = strtr((string) ($e->get_option('subject') ?: $e->get_default_subject()), $map);
    $heading = strtr((string) ($e->get_option('heading') ?: $e->get_default_heading()), $map);
    $extra = wp_kses_post((string) $e->get_option('additional_content'));
    $body = '<p>Olá, Maria. Este é um exemplo com dados fictícios para você ver o visual da mensagem.</p><table style="width:100%;border:1px solid #e5e5e5" cellpadding="8"><tr><td>Camiseta (M) × 1</td><td align="right">R$ 89,90</td></tr><tr><td><strong>Total</strong></td><td align="right"><strong>R$ 89,90</strong></td></tr></table>' . ($extra ? '<p>' . strtr($extra, $map) . '</p>' : '');
    return [$subject, $heading, $body, $placeholders];
}

archpanel2_resource([
    'id' => 'emails-loja', 'label' => 'E-mails da loja', 'singular' => 'E-mail', 'module' => 'E-mails', 'icon' => 'mail', 'order' => 47,
    'help' => 'Mensagens automáticas de pedidos e contas (confirmação, envio, redefinição de senha). Campanhas e newsletters ficam no Marketing e não são afetadas.',
    'caps' => ['list' => 'manage_woocommerce', 'update' => 'manage_woocommerce'],
    'columns' => [['key' => 'title', 'label' => 'E-mail'], ['key' => 'to', 'label' => 'Quem recebe'], ['key' => 'subject', 'label' => 'Assunto'], ['key' => 'enabled', 'label' => 'Situação', 'type' => 'status']],
    'list' => static function (array $q): array {
        $items = [];
        foreach (WC()->mailer()->get_emails() as $e) {
            if ($q['search'] !== '' && stripos($e->get_title() . $e->id, $q['search']) === false) continue;
            $items[] = ['id' => $e->id, 'title' => $e->get_title(), 'to' => $e->is_customer_email() ? 'Cliente' : ($e->get_option('recipient') ?: get_option('admin_email')), 'subject' => $e->get_option('subject') ?: $e->get_default_subject(), 'enabled' => $e->is_enabled() ? 'Ativo' : 'Desativado'];
        }
        return ['total' => count($items), 'items' => array_slice($items, ($q['page'] - 1) * $q['per_page'], $q['per_page'])];
    },
    'fields' => static function (?string $id) { $e = $id ? ap2_mail_get($id) : null; return $e && !is_wp_error($e) ? ap2_mail_fields($e) : []; },
    'get' => static function (string $id) {
        $e = ap2_mail_get($id);
        if (is_wp_error($e)) return $e;
        [$subject, $heading, $body, $vars] = ap2_mail_sample($e);
        $sig = function_exists('agce_provider_on') && agce_provider_on('email_transactional');
        return ap2_wcs_values($e, ap2_mail_fields($e)) + ['_title' => $e->get_title(), '_panels' => [
            ['type' => 'text', 'title' => $e->get_title(), 'text' => wp_strip_all_tags($e->get_description())],
            ['type' => 'stats', 'items' => [['label' => 'Assunto padrão', 'value' => $e->get_default_subject()], ['label' => 'Título padrão', 'value' => $e->get_default_heading()], ['label' => 'Assinatura de suporte ArchGTi', 'value' => $sig ? 'Ligada' : 'Desligada', 'note' => 'Definida no Conversion Engine']]],
            ['type' => 'text', 'title' => 'Variáveis que você pode usar', 'text' => $vars ? implode('   ', $vars) : 'Este e-mail não oferece variáveis.'],
            ['type' => 'preview', 'title' => 'Pré-visualização (dados fictícios): ' . $subject, 'html' => ap2_mail_html($e, $heading, $body), 'text_alt' => wp_strip_all_tags($heading . "\n\n" . str_replace(['</p>', '</tr>'], "\n", $body))],
        ]];
    },
    'update' => static function (string $id, array $d) {
        $e = ap2_mail_get($id);
        if (is_wp_error($e)) return $e;
        foreach (['recipient', 'cc', 'bcc'] as $k) {
            foreach (array_filter(array_map('trim', explode(',', (string) ($d[$k] ?? '')))) as $addr) if (!is_email($addr)) return archpanel2_error('Endereço inválido em ' . $k . ': ' . $addr, 422, [$k => 'Endereço inválido.']);
        }
        $r = ap2_wcs_save($e, ap2_mail_fields($e), $d);
        if (!is_wp_error($r)) archpanel2_audit('update', 'emails-loja', $id, array_keys($d));
        return $r;
    },
    'actions' => [
        'ativar' => ['label' => 'Ativar', 'bulk' => true, 'cap' => 'manage_woocommerce', 'run' => static fn(string $id) => ap2_mail_toggle($id, 'yes')],
        'desativar' => ['label' => 'Desativar', 'bulk' => true, 'cap' => 'manage_woocommerce', 'danger' => true, 'confirm' => 'Este e-mail deixará de ser enviado. Continuar?', 'run' => static fn(string $id) => ap2_mail_toggle($id, 'no')],
        'testar' => ['label' => 'Enviar teste', 'featured' => true, 'cap' => 'manage_woocommerce', 'fields' => [['key' => 'to', 'label' => 'Enviar para', 'type' => 'email', 'required' => true]],
            'run' => static function (string $id, array $d) {
                $e = ap2_mail_get($id);
                if (is_wp_error($e)) return $e;
                [$subject, $heading, $body] = ap2_mail_sample($e);
                $ok = wp_mail($d['to'], '[TESTE] ' . $subject, ap2_mail_html($e, $heading, $body), ['Content-Type: text/html; charset=UTF-8']);
                archpanel2_audit('test', 'emails-loja', $id, ['to']);
                return $ok ? true : archpanel2_error('O servidor de e-mail recusou o envio. Veja o diagnóstico de e-mails.', 502);
            }],
        'restaurar' => ['label' => 'Restaurar textos padrão', 'cap' => 'manage_woocommerce', 'danger' => true, 'confirm' => 'Assunto, título e texto adicional voltam ao padrão do WooCommerce. Continuar?',
            'run' => static function (string $id) {
                $e = ap2_mail_get($id);
                if (is_wp_error($e)) return $e;
                $s = (array) get_option($e->get_option_key(), []);
                foreach (['subject', 'subject_full', 'subject_partial', 'heading', 'heading_full', 'heading_partial', 'additional_content'] as $k) unset($s[$k]);
                update_option($e->get_option_key(), $s, 'yes');
                archpanel2_audit('restore', 'emails-loja', $id);
                return true;
            }],
    ],
]);

function ap2_mail_toggle(string $id, string $state): true|WP_Error {
    $e = ap2_mail_get($id);
    if (is_wp_error($e)) return $e;
    $s = (array) get_option($e->get_option_key(), []);
    $s['enabled'] = $state;
    update_option($e->get_option_key(), $s, 'yes');
    archpanel2_audit($state === 'yes' ? 'enable' : 'disable', 'emails-loja', $id);
    return true;
}

/* Identidade e visual */
function ap2_mail_color(string $label): array { return ['label' => $label, 'type' => 'text', 'max' => 7, 'help' => 'Cor em hexadecimal, ex.: #1a1a1a']; }
archpanel2_settings([
    'id' => 'emails-identidade', 'label' => 'Identidade dos e-mails', 'module' => 'E-mails', 'icon' => 'mail', 'order' => 48, 'cap' => 'manage_woocommerce',
    'help' => 'Remetente, resposta e visual de todos os e-mails da loja. A autenticação (SMTP, DKIM, SPF, DMARC) é configurada no servidor e não muda aqui.',
    'fields' => static fn() => [
        ['key' => 'from_name', 'label' => 'Nome do remetente', 'type' => 'text', 'max' => 100, 'section' => 'Remetente'],
        ['key' => 'from_address', 'label' => 'E-mail do remetente', 'type' => 'email', 'help' => 'Use um endereço do seu domínio para não cair no spam.'],
        ['key' => 'reply_to', 'label' => 'Responder para (Reply-To)', 'type' => 'email', 'help' => 'Em branco: respostas vão ao remetente.'],
        ['key' => 'header_image', 'label' => 'Logotipo (endereço da imagem)', 'type' => 'url', 'section' => 'Visual'],
        ['key' => 'footer_text', 'label' => 'Texto do rodapé', 'type' => 'textarea', 'max' => 1000, 'help' => 'Aceita {site_title}, {site_url}.'],
        ['key' => 'base_color', 'section' => 'Cores'] + ap2_mail_color('Cor principal'),
        ['key' => 'background_color'] + ap2_mail_color('Fundo'),
        ['key' => 'body_background_color'] + ap2_mail_color('Fundo da mensagem'),
        ['key' => 'text_color'] + ap2_mail_color('Texto'),
    ],
    'load' => static fn() => ['from_name' => (string) get_option('woocommerce_email_from_name'), 'from_address' => (string) get_option('woocommerce_email_from_address'), 'reply_to' => (string) get_option('archpanel2_mail_reply_to'),
        'header_image' => (string) get_option('woocommerce_email_header_image'), 'footer_text' => (string) get_option('woocommerce_email_footer_text'),
        'base_color' => (string) get_option('woocommerce_email_base_color'), 'background_color' => (string) get_option('woocommerce_email_background_color'),
        'body_background_color' => (string) get_option('woocommerce_email_body_background_color'), 'text_color' => (string) get_option('woocommerce_email_text_color')],
    'save' => static function (array $d) {
        foreach (['base_color', 'background_color', 'body_background_color', 'text_color'] as $k) if (!empty($d[$k]) && !preg_match('/^#[0-9a-f]{6}$/i', $d[$k])) return archpanel2_error('Cor inválida.', 422, [$k => 'Use o formato #rrggbb.']);
        $map = ['from_name' => 'woocommerce_email_from_name', 'from_address' => 'woocommerce_email_from_address', 'reply_to' => 'archpanel2_mail_reply_to', 'header_image' => 'woocommerce_email_header_image', 'footer_text' => 'woocommerce_email_footer_text',
            'base_color' => 'woocommerce_email_base_color', 'background_color' => 'woocommerce_email_background_color', 'body_background_color' => 'woocommerce_email_body_background_color', 'text_color' => 'woocommerce_email_text_color'];
        foreach ($map as $k => $opt) if (array_key_exists($k, $d)) update_option($opt, $k === 'footer_text' ? wp_kses_post($d[$k]) : $d[$k]);
        return true;
    },
]);

archpanel2_view(['id' => 'emails-diagnostico', 'label' => 'Diagnóstico de e-mails', 'module' => 'E-mails', 'icon' => 'pulse', 'order' => 49, 'cap' => 'manage_woocommerce',
    'help' => 'Como os e-mails saem hoje: remetente, transporte e o que está desligado. Não envia nada sozinho.',
    'blocks' => static function (): array {
        $emails = WC()->mailer()->get_emails();
        $off = array_filter($emails, static fn($e) => !$e->is_enabled());
        $from = (string) get_option('woocommerce_email_from_address');
        $domain = substr(strrchr($from, '@') ?: '', 1);
        $site = preg_replace('/^www\./', '', (string) wp_parse_url(home_url(), PHP_URL_HOST));
        $alerts = [];
        if (!is_email($from)) $alerts[] = ['text' => 'E-mail do remetente ausente ou inválido.', 'to' => 'emails-identidade'];
        elseif ($domain !== '' && $site !== '' && !str_ends_with($site, $domain) && !str_ends_with($domain, $site)) $alerts[] = ['text' => "O remetente ($domain) é de outro domínio que o site ($site): risco de SPF/DKIM falhar.", 'to' => 'emails-identidade'];
        $important = ['new_order', 'customer_processing_order', 'customer_completed_order', 'customer_new_account', 'customer_reset_password'];
        foreach ($important as $id) foreach ($emails as $e) if ($e->id === $id && !$e->is_enabled()) $alerts[] = ['text' => 'Desativado: ' . $e->get_title(), 'to' => 'emails-loja/' . $id];
        $smtp = defined('FLUENTMAIL') || class_exists('FluentMail\\App\\Models\\Settings') ? 'FluentSMTP ativo' : 'wp_mail padrão do servidor';
        $sig = function_exists('agce_provider_on') ? (agce_provider_on('email_transactional') ? 'Ligada' : 'Desligada') : 'Indisponível';
        $rows = array_map(static fn($e) => ['cells' => [$e->get_title(), $e->is_customer_email() ? 'Cliente' : 'Administração', $e->is_enabled() ? 'Ativo' : 'Desativado'], 'to' => 'emails-loja/' . $e->id], array_values($emails));
        return [['type' => 'stats', 'items' => [['label' => 'Tipos de e-mail', 'value' => (string) count($emails)], ['label' => 'Desativados', 'value' => (string) count($off)], ['label' => 'Transporte', 'value' => $smtp], ['label' => 'Assinatura ArchGTi', 'value' => $sig]]],
            ['type' => 'alerts', 'title' => 'Pontos de atenção', 'items' => $alerts, 'empty' => 'Nenhum ponto de atenção.'],
            ['type' => 'text', 'text' => 'Histórico de entrega: o WordPress não guarda; consulte o registro do FluentSMTP (Todas as telas) quando ativo. Esta tela não mostra dados que não existem.'],
            ['type' => 'table', 'title' => 'Todos os e-mails', 'columns' => ['E-mail', 'Destino', 'Situação'], 'rows' => $rows]];
    }]);
