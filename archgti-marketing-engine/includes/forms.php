<?php
/**
 * Formulário próprio de inscrição ([agme_inscricao]), substituto dos formulários do Mail Mint. Sempre com dupla
 * adesão. Só aparece com política de privacidade publicada; em modo de teste, só para a equipe e a lista de teste.
 */

defined('ABSPATH') || exit;

function agme_signup_available()
{
    return '' !== (string) get_privacy_policy_url();
}

/** [agme_inscricao] embutido; [agme_inscricao modo="modal" botao="Receber ofertas" titulo="..."] abre na Modal API. */
add_shortcode('agme_inscricao', static function ($atts = []) {
    if (!agme_signup_available() || (!agme_signup_open() && !current_user_can(AGME_CAP))) return '';
    $atts = shortcode_atts(['modo' => '', 'botao' => 'Receber ofertas', 'titulo' => 'Ofertas e novidades'], (array) $atts);
    $modal = 'modal' === $atts['modo'];
    $url = plugins_url('assets/', dirname(__DIR__) . '/archgti-marketing-engine.php');
    // Cores e medidas vêm dos tokens da loja (Core); sem eles valem os padrões da folha.
    wp_enqueue_style('agme-signup', $url . 'signup.css', wp_style_is('archgti-mundom-tokens', 'registered') ? ['archgti-mundom-tokens'] : [], AGME_VERSION);
    wp_enqueue_script('agme-signup', $url . 'signup.js', [], AGME_VERSION, ['strategy' => 'defer', 'in_footer' => true]);
    $id = wp_unique_id('agme-email-');
    // Sem nonce: a página pode estar em cache e nada vale antes da confirmação no próprio endereço.
    $form = '<form class="agme-signup" method="post" action="' . esc_url(rest_url('agme/v1/subscribe')) . '">'
        . '<label class="agme-signup-field" for="' . $id . '">Seu e-mail<input id="' . $id . '" type="email" name="email" required maxlength="190" autocomplete="email"></label>'
        . '<label class="agme-signup-check"><input type="checkbox" name="consent" value="1" required><span>Quero receber ofertas e novidades por e-mail. <a href="' . esc_url(get_privacy_policy_url()) . '">Política de privacidade</a>.</span></label>'
        . '<input class="agme-signup-trap" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">'
        . agme_challenge_widget()
        . '<button type="submit">Inscrever</button><p class="agme-signup-status" role="status"></p></form>';
    // Sem JavaScript ou sem a Modal API o formulário continua visível no próprio lugar.
    return $modal ? '<div class="agme-signup-modal" data-title="' . esc_attr($atts['titulo']) . '"><button type="button" class="agme-signup-open" hidden>' . esc_html($atts['botao']) . '</button><div class="agme-signup-holder">' . $form . '</div></div>' : $form;
});

/** @return bool aceito para processamento. A resposta pública é a mesma em qualquer caso válido. */
function agme_signup($email, $consent, $trap, $ip)
{
    $email = agme_email($email);
    if (!agme_signup_available() || !$email || !$consent || '' !== (string) $trap) return false;
    foreach (['agme_sg_ip_' . md5($ip) => [5, HOUR_IN_SECONDS], 'agme_sg_all' => [200, DAY_IN_SECONDS]] as $key => [$max, $ttl]) {
        $n = (int) get_transient($key);
        if ($n >= $max) return false;
        set_transient($key, $n + 1, $ttl);
    }
    if (!agme_signup_open() && !in_array($email, agme_test_recipients(), true)) return true;
    if (!agme_can_market($email)) agme_request_subscription($email, ['source' => 'formulário da loja']);
    return true;
}

/** Desafio anti-robô do Core, quando ligado para formulários; sem o Core ou desligado, não imprime nada. */
function agme_challenge_widget(): string
{
    ob_start();
    do_action('mundom_turnstile_widget', 'newsletter');

    return (string) ob_get_clean();
}

add_action('rest_api_init', static function () {
    register_rest_route('agme/v1', '/subscribe', ['methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => static function (WP_REST_Request $r) {
        $challenge = apply_filters('mundom_turnstile_check', true, 'newsletter');
        if (is_wp_error($challenge)) {
            $refusal = $challenge->get_error_message();
            if (false !== strpos((string) $r->get_header('accept'), 'application/json')) return new WP_REST_Response(['ok' => false, 'message' => $refusal], 403, ['Cache-Control' => 'no-store']);
            agme_public_page('Não foi possível inscrever', 403, '<p>' . esc_html($refusal) . '</p>');
        }
        $ok = agme_signup($r->get_param('email'), $r->get_param('consent'), $r->get_param('website'), (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $message = $ok ? 'Se o endereço puder ser inscrito, você receberá um pedido de confirmação.' : 'Confira o endereço e a autorização, ou tente mais tarde.';
        if (false !== strpos((string) $r->get_header('accept'), 'application/json')) return new WP_REST_Response(['ok' => $ok, 'message' => $message], $ok ? 200 : 400, ['Cache-Control' => 'no-store']);
        agme_public_page($ok ? 'Confira seu e-mail' : 'Não foi possível inscrever', $ok ? 200 : 400, '<p>' . esc_html($message) . '</p>');
    }]);
});

/* O Core imprime os tokens só em páginas que os pedem. */
add_action('archgti_mundom/enqueue', static function ($assets) {
    $post = get_post();
    if ($post && has_shortcode((string) $post->post_content, 'agme_inscricao')) $assets->enqueue('tokens');
});
