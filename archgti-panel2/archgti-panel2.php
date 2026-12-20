<?php
/**
 * Plugin Name: ArchPanel 2.0
 * Description: Plataforma administrativa independente sobre WordPress e WooCommerce, por ArchGTi.
 * Version: 2.0.0-rc.52
 * Author: ArchGTi / Cainhooow
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * License: GPL-2.0-or-later
 * Text Domain: archgti-panel2
 */
defined('ABSPATH') || exit;
define('ARCHPANEL2_VERSION', '2.0.0-rc.52');
define('ARCHPANEL2_DIR', __DIR__ . '/');
define('ARCHPANEL2_URL', plugin_dir_url(__FILE__));

foreach (['Registry', 'Fields', 'Audit', 'Policy', 'Routing', 'App', 'Studio', 'StudioContract', 'Extensions', 'PostRevisions', 'Api', 'Modules', 'OrderSet', 'Tracking', 'Proof', 'DeliveryPrefs', 'Pickup', 'Roles', 'Packing', 'Incidents', 'Returns', 'Risk', 'Notices', 'Notifications', 'Health', 'Push', 'LoginIntent'] as $class) require_once ARCHPANEL2_DIR . 'src/' . $class . '.php';
require_once ARCHPANEL2_DIR . 'src/sdk.php';
// Eventos precisam valer na loja e nas tarefas agendadas, não só quando o painel carrega os módulos.
require_once ARCHPANEL2_DIR . 'src/events.php';
require_once ARCHPANEL2_DIR . 'src/module-defs.php';
\ArchGTi\Panel2\Tracking::boot();
\ArchGTi\Panel2\LoginIntent::boot();
\ArchGTi\Panel2\DeliveryPrefs::boot();
\ArchGTi\Panel2\Pickup::boot();
\ArchGTi\Panel2\Roles::boot();
\ArchGTi\Panel2\Packing::boot();
\ArchGTi\Panel2\Incidents::boot();
\ArchGTi\Panel2\Returns::boot();
\ArchGTi\Panel2\Risk::boot(); // MUNDO-236: observação por padrão
\ArchGTi\Panel2\Notices::boot();
\ArchGTi\Panel2\Health::boot();

add_action('plugins_loaded', static function (): void {
    \ArchGTi\Panel2\Policy::boot();
    \ArchGTi\Panel2\Push::boot();
    \ArchGTi\Panel2\Routing::boot();
    \ArchGTi\Panel2\Api::boot();
    \ArchGTi\Panel2\StudioContract::boot();
}, 40);

/* Módulos nativos registrados pela mesma API pública oferecida a terceiros. */
add_action('archpanel2/register', static function (): void {
    foreach (glob(ARCHPANEL2_DIR . 'src/modules/*.php') as $file) require_once $file;
}, 5);

/* Os módulos também agendam tarefas (viradas da Vitrine, varredura do catálogo): sem carregá-los no cron, o evento dispara sem executor.
   Só depois de todo o init: há telas que dependem de tipos registrados por outros plugins (ex.: motorista). */
add_action('wp_loaded', static function (): void {
    if (wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) \ArchGTi\Panel2\Registry::load();
});

/* Responder para (e-mails transacionais da loja): vem da tela Identidade dos e-mails; as campanhas usam o Marketing Engine. */
add_filter('woocommerce_email_headers', static function ($headers, $id = '', $object = null) {
    $reply = (string) get_option('archpanel2_mail_reply_to', '');
    if ($reply === '' || !is_email($reply) || stripos((string) $headers, 'reply-to:') !== false) return $headers;
    return rtrim((string) $headers) . "\r\nReply-To: " . $reply . "\r\n";
}, 20, 3);

add_action('before_woocommerce_init', static function (): void {
    if (class_exists('Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
register_activation_hook(__FILE__, static function (): void {
    \ArchGTi\Panel2\Audit::install();
    // Prepara o alias; ativar nunca fecha automaticamente o wp-admin direto.
    \ArchGTi\Panel2\Routing::configure(false, \ArchGTi\Panel2\Routing::base());
});
register_deactivation_hook(__FILE__, static function (): void {
    delete_option('archpanel2_routing');
    // Retira a regra do legado antes de regravar o .htaccess.
    global $wp_rewrite;
    foreach (array_keys((array) $wp_rewrite->non_wp_rules) as $rule) if (str_contains((string) $rule, '/legacy/wp-admin/')) unset($wp_rewrite->non_wp_rules[$rule]);
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/misc.php';
    flush_rewrite_rules(true);
});
