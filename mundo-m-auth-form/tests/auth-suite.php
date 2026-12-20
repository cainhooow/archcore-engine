<?php
// Laboratório somente. Contrato do plugin de autenticação: formulários, gancho de verificação humana e script publicado.
$_SERVER['HTTP_HOST'] = '172.25.0.3';
require '/var/www/html/wp-load.php';
if (!class_exists('AuthFormMundoM12')) {   // replica a produção: ativo sem o "Requires Plugins" declarado
    update_option('active_plugins', array_values(array_unique(array_merge((array) get_option('active_plugins'), ['mundo-m-auth-form/index.php']))));
    require WP_PLUGIN_DIR . '/mundo-m-auth-form/index.php';
}
$fail = 0; $ok = function ($c, $m) use (&$fail) { echo ($c ? 'ok ' : 'FAIL ') . $m . "\n"; if (!$c) $fail++; };
$seen = [];
add_action('mundom_auth_form_fields', function ($a) use (&$seen) { $seen[] = $a; });
$html = do_shortcode('[mundomauth]');
sort($seen);
$ok($seen === ['forgot_password', 'login', 'register'], 'gancho de verificação nos três formulários: ' . implode(',', $seen));
foreach (['login', 'register', 'forgot_password', 'reset_password'] as $a) $ok(str_contains($html, 'name="mundom_action" value="' . $a . '"'), "formulário $a");
$ok(substr_count($html, 'name="mundom_nonce"') >= 4, 'nonce em todos os formulários');
(new ReflectionClass('AuthFormMundoM12'))->newInstanceWithoutConstructor()->enqueue_scripts();   // o hook inteiro encerra o PHP CLI neste conjunto de plugins
$s = wp_scripts()->registered['auth-form-mundom-js'] ?? null;
$ok($s && str_ends_with($s->src, 'assets/script-2.0.12.js') && is_file(WP_PLUGIN_DIR . '/mundo-m-auth-form/assets/script-2.0.12.js'), 'script publicado existe');
$ok(apply_filters('mundom_auth_human_check', true, 'login') === true || is_wp_error(apply_filters('mundom_auth_human_check', true, 'login')), 'filtro devolve true ou erro');
echo $fail ? "FAIL $fail\n" : "tudo ok\n"; exit($fail ? 1 : 0);
