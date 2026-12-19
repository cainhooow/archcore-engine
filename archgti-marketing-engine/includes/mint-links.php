<?php
/**
 * Links de e-mails já enviados pelo Mail Mint, atendidos somente quando ele está desligado. As tabelas dele são apenas
 * lidas; nenhum clique é registrado.
 *  - ?mrm=1&route=unsubscribe|mrm-preference: GET só mostra (leitores automáticos de link não descadastram); POST
 *    cancela, inclusive o cancelamento de um clique do cabeçalho List-Unsubscribe.
 *  - ?mrm=1&route=confirmation: não concede consentimento; pede uma nova inscrição.
 *  - ?action=mint_action (link rastreado): leva ao destino original.
 */

defined('ABSPATH') || exit;

function agme_mint_link_email($hash)
{
    global $wpdb;
    if (!is_string($hash) || !preg_match('/^[a-f0-9]{16,64}$/i', $hash)) return '';
    $suppress = $wpdb->suppress_errors(true); // a tabela pode não existir
    $email = agme_email($wpdb->get_var($wpdb->prepare("SELECT email_address FROM {$wpdb->prefix}mint_broadcast_emails WHERE email_hash=%s LIMIT 1", $hash)));
    if (!$email) {
        $email = agme_email($wpdb->get_var($wpdb->prepare("SELECT email FROM {$wpdb->prefix}mint_contacts WHERE hash=%s LIMIT 1", $hash)));
        // Como o próprio Mail Mint: token antigo igual a md5(e-mail) é dedutível por terceiros e não vale.
        if ($email && hash_equals(md5($email), strtolower($hash))) $email = '';
    }
    $wpdb->suppress_errors($suppress);
    return $email;
}

/** Reconstrói o destino como o Mail Mint: o endereço vai sem codificação, e o que vier depois de target= faz parte dele. */
function agme_mint_target($query)
{
    $params = explode('&', str_replace('&amp;', '&', (string) $query));
    $target = null;
    $extra = [];
    foreach ($params as $param) {
        if (null === $target) {
            if (0 === strpos($param, 'target=')) $target = rawurldecode(substr($param, 7));
        } elseif ('' !== $param && !preg_match('/^(hash|mts|tmode|action|mint)=/', $param)) {
            $extra[] = $param;
        }
    }
    if (null === $target) return '';
    if ($extra) $target .= (in_array(substr($target, -1), ['?', '&'], true) ? '' : (false === strpos($target, '?') ? '?' : '&')) . implode('&', $extra);
    return $target;
}

/**
 * Destino externo só com a assinatura do próprio envio; sem ela, apenas endereços desta loja (o redirecionamento livre
 * serviria a golpes). Caso contrário, a página inicial.
 */
function agme_mint_redirect_to($target, $hash, $signature)
{
    $parts = wp_parse_url($target);
    if (empty($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) return home_url('/');
    $secret = defined('AUTH_KEY') ? AUTH_KEY : wp_salt('auth');
    if (is_string($signature) && '' !== $signature && hash_equals(substr(hash_hmac('sha256', $hash . '|' . $target, $secret), 0, 16), $signature)) return $target;
    return strtolower($parts['host']) === strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST)) ? $target : home_url('/');
}

add_action('template_redirect', static function () {
    if (defined('MRM_VERSION')) return;
    $get = static function ($key) { return isset($_GET[$key]) && is_string($_GET[$key]) ? wp_unslash($_GET[$key]) : ''; };
    $tracked = 'mint_action' === $get('action');
    $route = $get('route');
    if (!$tracked && '1' !== $get('mrm')) return;
    if ('confirmation' === $route) agme_public_page('Link de confirmação antigo', 200, '<p>Este link não vale mais e nada foi alterado. Para receber novidades, faça uma nova inscrição.</p>');
    if (!in_array($route, ['unsubscribe', 'mrm-preference'], true)) {
        if (!$tracked) return;
        nocache_headers();
        do_action('litespeed_control_set_nocache', 'agme link');
        wp_redirect(agme_mint_redirect_to(agme_mint_target(wp_unslash($_SERVER['QUERY_STRING'] ?? '')), $get('hash'), $get('mts')), 302); // phpcs:ignore WordPress.Security.SafeRedirect
        exit;
    }
    $email = agme_mint_link_email($get('hash'));
    if (!$email) agme_public_page('Link inválido', 404, '<p>Use o link mais recente recebido por e-mail ou fale com a loja.</p>');
    if ('POST' === ($_SERVER['REQUEST_METHOD'] ?? '')) agme_suppress($email, 'unsubscribed', 'link antigo do Mail Mint');
    elseif ('mrm-preference' === $route && !agme_suppressions($email) && ($c = agme_get_contact($email))) {
        nocache_headers();
        wp_safe_redirect(agme_preferences_url($c['id']));
        exit;
    }
    if (agme_suppressions($email)) agme_public_page('Inscrição cancelada', 200, '<p>Você não receberá e-mails promocionais.</p>');
    agme_public_page('Cancelar inscrição', 200, '<form method="post"><p>Deseja parar de receber e-mails promocionais?</p><p><button>Cancelar inscrição</button></p></form>');
}, 1);
