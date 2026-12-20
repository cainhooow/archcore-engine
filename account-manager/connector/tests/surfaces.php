<?php
// Prepara o laboratório para o teste de telas do botão do Google. Só laboratório. Uso: php surfaces.php <on|off>
define('WP_USE_THEMES', false); require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php'; require_once ABSPATH . 'wp-admin/includes/misc.php';
foreach (['modal-api/plugin.php', 'account-manager/custom-account-shortcodes.php', 'fluid-checkout/fluid-checkout.php'] as $p) { $r = activate_plugin($p); if (is_wp_error($r)) { echo "ERR $p ", $r->get_error_message(), "\n"; exit(1); } }
foreach (['woocommerce_enable_myaccount_registration' => 'yes', 'woocommerce_registration_generate_password' => 'no', 'woocommerce_enable_checkout_login_reminder' => 'yes', 'woocommerce_enable_guest_checkout' => 'yes', 'woocommerce_enable_signup_and_login_from_checkout' => 'yes', 'woocommerce_coming_soon' => 'no'] as $k => $v) update_option($k, $v);
global $wp_rewrite; $wp_rewrite->set_permalink_structure('/%postname%/'); $wp_rewrite->flush_rules(false);
$u = get_user_by('login', 'telas'); $uid = $u ? $u->ID : wp_insert_user(['user_login' => 'telas', 'user_pass' => 'Senha-Telas-1!x', 'user_email' => 'telas@example.test', 'role' => 'customer']);
/* Como em produção: a Minha conta usa a moldura do ArchCore. */
$reg = new \ArchGTi\MundoM\Core\Layout\Registry(); foreach (['Components', 'Commerce', 'Storefront'] as $c) ("\\ArchGTi\\MundoM\\Core\\Layout\\$c")::register($reg);
$store = new \ArchGTi\MundoM\Core\Layout\Store(new \ArchGTi\MundoM\Core\Layout\Schema($reg)); $store->boot(); wp_set_current_user(1);
$preset = \ArchGTi\MundoM\Core\Layout\Presets::all()['account']; $tpl = $store->create('Telas: minha conta', 'template', $preset['doc']); if (is_wp_error($tpl)) { echo 'ERR ', $tpl->get_error_message(), "\n"; exit(1); }
$pub = $store->publish($tpl, 'telas'); if (is_wp_error($pub)) { echo 'ERR ', $pub->get_error_message(), "\n"; exit(1); }
$head = \ArchGTi\MundoM\Core\Layout\Presets::all()['header']; $hid = $store->create('Telas: cabeçalho', 'header', $head['doc']); if (is_wp_error($hid)) { echo 'ERR ', $hid->get_error_message(), "\n"; exit(1); } $store->publish($hid, 'telas');
\ArchGTi\MundoM\Core\Layout\Router::saveRoutes(['account' => ['on' => 1, 'body' => $tpl, 'header' => $hid]]);
$d = WP_PLUGIN_DIR . '/account-manager';
require_once $d . '/engine/vendor/autoload.php'; foreach (['WpdbStore', 'Account', 'Mfa', 'External', 'Connector'] as $c) require_once "$d/connector/$c.php";
use MundoMasculino\Identity\Wp\{Connector, External};
Connector::store()->install();
/* Mesma ordem da ativação real: sombra, migração, promoção e só então modo ativo. */
if (!get_option('mm_lab_promovido')) { update_option('mm_identity_mode', 'shadow'); $m = Connector::migration(); $m->run('telas', Connector::customerRows(), false); $m->promote('telas'); update_option('mm_lab_promovido', 1); }
update_option('mm_identity_mode', 'enforce');
External::save(true, '123456789-telas.apps.googleusercontent.com', 'GOCSPX-synthetic-screens-0001', 'lab');
if (($argv[1] ?? 'on') === 'off') update_option('mm_identity_mode', 'off');
$prod = wc_get_products(['status' => 'publish', 'type' => 'simple', 'stock_status' => 'instock', 'limit' => 1]);
$page = get_page_by_path('auth') ?: get_post(wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'auth', 'post_title' => 'auth', 'post_content' => '[mundomauth]']));
echo json_encode(['readiness' => External::readiness()[0], 'product' => $prod ? $prod[0]->get_id() : 0, 'checkout' => wc_get_checkout_url(), 'account' => wc_get_page_permalink('myaccount')]), "\n";
