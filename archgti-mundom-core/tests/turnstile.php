<?php
// MUNDO-237: Siteverify simulado (laboratório sem rede). php tests/turnstile.php, dentro do laboratório.
define('MUNDOM_TURNSTILE_SITE_KEY', '1x00000000000000000000AA');
define('MUNDOM_TURNSTILE_SECRET', 'secret-only-in-this-test');
require '/var/www/html/wp-load.php';
use ArchGTi\MundoM\Core\Security\Turnstile as T;
$fails = 0; $t = static function (string $n, bool $ok) use (&$fails) { echo ($ok ? 'ok   ' : 'FAIL '), $n, "\n"; if (!$ok) $fails++; };
$host = wp_parse_url(home_url(), PHP_URL_HOST); $reply = []; $sent = [];
add_filter('pre_http_request', static function ($p, $args, $url) use (&$reply, &$sent) { if (!str_contains($url, 'siteverify')) return $p; $sent[] = $args['body']; return $reply === null ? new WP_Error('x', 'down') : ['response' => ['code' => 200], 'body' => wp_json_encode($reply)]; }, PHP_INT_MAX, 3);
$ok = static fn(string $action, array $over = []) => $over + ['success' => true, 'hostname' => $host, 'action' => $action, 'challenge_ts' => gmdate('c')];
$code = static fn($r) => is_wp_error($r) ? $r->get_error_code() : 'ok';
$tk = static fn() => 'tk-' . bin2hex(random_bytes(8));
delete_option(T::OPTION); $t('desligado por padrão', !T::enabled('login') && !T::enabled('checkout'));
$t('sem token', $code(T::check('login', '')) === 'mundom_turnstile_missing');
$reply = $ok('login'); $x = $tk(); $t('válido', $code(T::check('login', $x)) === 'ok');
$t('mesma requisição não consome duas vezes', $code(T::check('login', $x)) === 'ok' && count($sent) === 1);
$r = new ReflectionProperty(T::class, 'passed'); $r->setValue(null, []);
$t('repetição recusada', $code(T::check('login', $x)) === 'mundom_turnstile_replay');
foreach ([['hostname', ['hostname' => 'outro.example'], 'hostname'], ['ação', ['action' => 'register'], 'action'], ['vencido', ['challenge_ts' => gmdate('c', time() - 600)], 'expired'], ['recusado', ['success' => false], 'rejected']] as [$n, $over, $want]) { $reply = $ok('login', $over); $t($n, $code(T::check('login', $tk())) === 'mundom_turnstile_' . $want); }
$reply = null; $t('Cloudflare fora do ar: não passa', $code(T::check('login', $tk())) === 'mundom_turnstile_unavailable');
update_option(T::OPTION, ['login' => true, 'register' => false, 'checkout' => true]);
$t('interruptores independentes', T::enabled('login') && !T::enabled('register') && T::enabled('checkout'));
update_option(T::OPTION, ['login' => true, 'register' => false, 'checkout' => true]);
foreach (['google', 'login', 'register'] as $a) { $reply = $ok($a); $t("Google aceita o desafio do formulário ($a)", $code(T::check('google', $tk())) === 'ok'); }
$reply = $ok('checkout'); $t('Google recusa desafio de outra tela', $code(T::check('google', $tk())) === 'mundom_turnstile_action');
$reply = $ok('login'); $x = $tk(); $t('resposta usada no login', $code(T::check('login', $x)) === 'ok'); $t('a mesma resposta não vale de novo no Google', $code(T::check('google', $x)) === 'mundom_turnstile_replay');
$_POST = []; $e = apply_filters('woocommerce_process_login_errors', new WP_Error(), 'u', 'p'); $t('login Woo sem token é barrado', $e->has_errors());
$e = apply_filters('woocommerce_process_registration_errors', new WP_Error(), 'u', 'p', 'a@example.invalid'); $t('cadastro desligado segue livre', !in_array('mundom_turnstile_missing', $e->get_error_codes(), true));
$e = new WP_Error(); do_action('woocommerce_after_checkout_validation', [], $e); $t('checkout sem token é barrado', in_array('mundom_turnstile_missing', $e->get_error_codes(), true));
$e = new WP_Error('billing', 'x'); $n = count($sent); $_POST[T::FIELD] = $tk(); do_action('woocommerce_after_checkout_validation', [], $e); $t('formulário inválido não gasta o token', count($sent) === $n);
$reply = $ok('checkout'); $_POST[T::FIELD] = $tk(); $e = new WP_Error(); do_action('woocommerce_after_checkout_validation', [], $e); $t('checkout com token válido passa', !in_array(true, array_map(fn($c) => str_starts_with($c, 'mundom_'), $e->get_error_codes()), true));
$_POST = []; $res = rest_do_request(new WP_REST_Request('POST', '/wc/store/v1/checkout')); $d = apply_filters('rest_pre_dispatch', null, rest_get_server(), new WP_REST_Request('POST', '/wc/store/v1/checkout')); $t('API da loja não contorna', is_wp_error($d) && $d->get_error_code() === 'mundom_turnstile_missing');
$d = apply_filters('rest_pre_dispatch', null, rest_get_server(), new WP_REST_Request('POST', '/wc/v3/webhooks')); $t('webhooks e outras rotas livres', $d === null);
$t('formulário próprio: recuperação usa a proteção de login', is_wp_error(apply_filters('mundom_auth_human_check', true, 'forgot_password')) && apply_filters('mundom_auth_human_check', true, 'reset_password') === true);
ob_start(); T::widget('login'); do_action('wp_footer'); $html = ob_get_clean(); $t('segredo nunca vai para a página', str_contains($html, T::siteKey()) && !str_contains($html, 'secret-only-in-this-test'));
// Recuperação uniforme (MUNDO-166 + MUNDO-237): sem desafio válido, conta inexistente não pode receber a resposta de sucesso.
add_filter('pre_option_archcore_routes', static fn() => ['account' => ['on' => true]]);
add_filter('wp_redirect', static function ($url) { throw new RuntimeException((string) $url); });
$forgot = static function (string $token): string { $_POST = ['wc_reset_password' => 'true', 'user_login' => 'nao-existe@example.invalid', 'woocommerce-lost-password-nonce' => wp_create_nonce('lost_password')] + ($token !== '' ? [T::FIELD => $token] : []);
    try { \ArchGTi\MundoM\Core\Layout\Isolation::uniformForgot(); } catch (RuntimeException $e) { return $e->getMessage(); } return ''; };
$t('recuperação sem desafio: nada de sucesso uniforme', $forgot('') === '');
$reply = $ok('recover'); $t('recuperação com desafio válido: resposta uniforme', str_contains($forgot($tk()), 'reset-link-sent=true'));
$_POST = [];
delete_option(T::OPTION);
echo $fails ? "$fails falha(s)\n" : "tudo ok\n"; exit($fails ? 1 : 0);
