<?php
declare(strict_types=1);
namespace MundoMasculino\Identity\Wp;
/** Segundo passo do login em página própria. Funciona para qualquer origem do login (wp-login, formulário do Woo, [mundomauth]) porque nasce do filtro `authenticate`, não do formulário. */
final class Mfa {
    private const COOKIE = 'mm_mfa'; private const TTL = 300;
    public static function boot(): void { add_action('template_redirect', [self::class, 'page'], 1); add_action('login_init', [self::class, 'pageFromLogin'], 1); }
    private static function url(): string { return add_query_arg('mm-mfa', '1', function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/')); }
    private static function key(string $ch): string { return 'mm_mfa_' . substr(hash('sha256', $ch), 0, 40); }
    /** Chamado dentro de `authenticate` quando a senha foi aceita e a conta tem 2FA. Guarda o desafio e leva o cliente à página do código. */
    public static function start(string $challenge, \WP_User $wp) {
        $to = isset($_REQUEST['redirect_to']) ? wp_validate_redirect((string)wp_unslash($_REQUEST['redirect_to']), '') : '';
        set_transient(self::key($challenge), ['uid' => $wp->ID, 'to' => $to, 'remember' => !empty($_POST['rememberme'])], self::TTL);
        $err = new \WP_Error('mm_mfa', 'Verificação em duas etapas necessária.');
        if (headers_sent() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)) { $err->add_data(['mm_mfa_url' => self::url()], 'mm_mfa'); return $err; }
        setcookie(self::COOKIE, $challenge, ['expires' => time() + self::TTL, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN ?: '', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
        wp_safe_redirect(self::url()); exit;
    }
    public static function pageFromLogin(): void { if (isset($_GET['mm-mfa'])) { wp_safe_redirect(self::url()); exit; } }
    public static function page(): void {
        if (!isset($_GET['mm-mfa'])) return; $ch = isset($_COOKIE[self::COOKIE]) ? preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$_COOKIE[self::COOKIE]) : '';
        $st = $ch !== '' ? get_transient(self::key($ch)) : false; $e = Connector::engine(); $msg = '';
        if (!$st || $e->mfaChallengeAccount($ch) === null) { self::clear($ch); wp_safe_redirect(add_query_arg('mm-mfa-expired', '1', wc_get_page_permalink('myaccount'))); exit; }
        if (!empty($_POST['mm_code'])) {
            if (!wp_verify_nonce((string)($_POST['_mm_nonce'] ?? ''), 'mm_mfa')) $msg = 'A página expirou. Tente de novo.';
            else {
                $code = trim((string)wp_unslash($_POST['mm_code'])); $type = preg_match('/^\d{6}$/', $code) ? 'totp' : 'recovery';
                $r = $e->completeMfa($ch, $type, ['code' => $code], ['ip' => Connector::ip(), 'ua' => (string)($_SERVER['HTTP_USER_AGENT'] ?? '')]);
                $acc = $e->linkedAccount(Connector::PROVIDER, (string)$st['uid']);
                if (!empty($r['ok']) && $r['account'] === $acc) {
                    self::clear($ch); Connector::trust((int)$st['uid'], (string)$r['session']);
                    wp_set_current_user((int)$st['uid']); wp_set_auth_cookie((int)$st['uid'], !empty($st['remember']));
                    wp_safe_redirect($st['to'] ?: wc_get_page_permalink('myaccount')); exit;
                }
                $msg = $e->mfaChallengeAccount($ch) === null ? '' : 'Código inválido ou expirado.';
                if ($e->mfaChallengeAccount($ch) === null) { self::clear($ch); wp_safe_redirect(add_query_arg('mm-mfa-expired', '1', wc_get_page_permalink('myaccount'))); exit; }
            }
        }
        nocache_headers(); status_header(200); header('X-Robots-Tag: noindex'); get_header();
        echo '<main class="mm-mfa-step" style="max-width:420px;margin:48px auto;padding:0 16px"><h1>Verificação em duas etapas</h1><p>Digite o código de 6 dígitos do seu aplicativo autenticador, ou um código de recuperação.</p>';
        if ($msg) echo '<div class="woocommerce-error" role="alert">' . esc_html($msg) . '</div>';
        echo '<form method="post" action="' . esc_url(self::url()) . '"><input type="hidden" name="_mm_nonce" value="' . esc_attr(wp_create_nonce('mm_mfa')) . '"><p><label>Código<br><input type="text" name="mm_code" inputmode="text" autocomplete="one-time-code" autofocus required style="width:100%;min-height:44px"></label></p><p><button class="button" type="submit" style="min-height:44px">Confirmar</button></p></form></main>';
        get_footer(); exit;
    }
    private static function clear(string $ch): void { if ($ch !== '') delete_transient(self::key($ch)); setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN ?: '', 'httponly' => true]); }
}
