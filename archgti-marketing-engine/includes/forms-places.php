<?php
/**
 * Onde o formulário próprio aparece sem editar páginas: acima do rodapé do tema e no painel da Minha conta.
 * Desligado por padrão. Preferências de quem tem conta chegam por link enviado ao próprio e-mail: o cadastro da loja
 * não comprova a posse do endereço.
 */

defined('ABSPATH') || exit;

function agme_footer_signup()
{
    static $done;
    if ($done || empty(agme_settings()['signup_footer']) || (function_exists('is_checkout') && is_checkout())) return;
    if (!($form = do_shortcode('[agme_inscricao]'))) return;
    $done = true;
    echo '<section class="agme-place agme-place-footer" aria-labelledby="agme-footer-title"><h2 id="agme-footer-title">Ofertas e novidades no seu e-mail</h2>' . $form . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
add_action('elementor/theme/before_do_footer', 'agme_footer_signup');

function agme_account_box()
{
    $user = wp_get_current_user();
    if (empty(agme_settings()['signup_account']) || !$user->exists() || !agme_signup_available() || !agme_signup_open()) return '';
    $c = agme_get_contact($user->user_email);
    $sent = isset($_GET['agme_pref']) ? '<p role="status">Se houver uma inscrição, o link foi enviado para o seu e-mail.</p>' : '';
    if ($c && agme_can_market($c['email'])) {
        $body = '<p>Você está inscrito em ofertas e novidades.</p>';
    } else {
        $form = do_shortcode('[agme_inscricao]');
        if (!$form) return '';
        $body = str_replace('type="email" name="email"', 'type="email" name="email" value="' . esc_attr($user->user_email) . '"', $form);
    }
    if ($c) {
        $body .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="agme_pref_link">' . wp_nonce_field('agme_pref_link', '_wpnonce', true, false)
            . '<button type="submit" class="agme-place-link">Receber link para mudar preferências ou cancelar</button></form>';
    }
    return '<section class="agme-place agme-place-account cas-card" id="agme-conta"><h2>E-mails da loja</h2>' . $sent . $body . '</section>';
}

add_filter('do_shortcode_tag', static function ($output, $tag) {
    if ('mundom_account' !== $tag || (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url())) return $output;
    return $output . agme_account_box();
}, 20, 2);

/** @return bool enfileirado. Um pedido por contato por dia. */
function agme_send_preferences_link($email)
{
    $c = agme_get_contact($email);
    if (!$c || array_intersect(agme_suppressions($c['email']), ['bounce', 'complaint', 'manual', 'erasure'])) return false;
    return (bool) agme_enqueue((int) $c['id'], 'pref:' . $c['id'] . ':' . gmdate('Y-m-d'), [
        'subject' => 'Suas preferências de e-mail — ' . get_bloginfo('name'), 'campaign' => 'preferencias',
        'blocks' => [
            ['type' => 'heading', 'value' => 'Suas preferências'],
            ['type' => 'text', 'value' => 'Use o botão para escolher os assuntos ou cancelar. Se não foi você, ignore esta mensagem.'],
            ['type' => 'button', 'value' => 'Abrir preferências', 'url' => agme_preferences_url($c['id'])],
        ],
    ], 'optin');
}

add_action('admin_post_agme_pref_link', static function () {
    check_admin_referer('agme_pref_link');
    agme_send_preferences_link(wp_get_current_user()->user_email);
    wp_safe_redirect(add_query_arg('agme_pref', '1', wc_get_page_permalink('myaccount')) . '#agme-conta');
    exit;
});

add_action('wp_enqueue_scripts', static function () {
    $s = agme_settings();
    if (empty($s['signup_footer']) && empty($s['signup_account'])) return;
    wp_register_style('agme-places', false, [], AGME_VERSION);
    wp_enqueue_style('agme-places');
    wp_add_inline_style('agme-places', '.agme-place{box-sizing:border-box;width:min(100% - 32px,560px);margin:32px auto;text-align:center}.agme-place h2{font-size:1.25rem;margin:0 0 12px}.agme-place-account{padding:24px;max-width:560px}.agme-place .agme-place-link{margin-top:12px;min-height:44px;white-space:normal}'
        // O tema pinta rótulos de preto e troca as cores dos botões; aqui a leitura é garantida sobre o fundo escuro.
        . '.agme-place .agme-signup,.agme-place .agme-signup :is(label,span,a,p),.agme-place>p{color:#f4efeb!important}.agme-place .agme-signup input[type=email]{background:#2b2725!important;color:#f4efeb!important;border:1px solid #8f8178!important}.agme-place button[type=submit],.agme-place button[type=submit]:is(:hover,:focus){display:block;width:100%;min-height:48px;padding:12px 18px;border:1px solid #d4c6b4!important;border-radius:99px;background:#d4c6b4!important;color:#2d2926!important}.agme-place button:focus-visible{outline:3px solid #b8bbff!important;outline-offset:3px}');
});
