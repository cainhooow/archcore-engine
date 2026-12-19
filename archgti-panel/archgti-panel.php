<?php
/**
 * Plugin Name: ArchPanel
 * Description: Administração responsiva WordPress e WooCommerce, por ArchGTi.
 * Version: 1.3.0-rc.5
 * Author: ArchGTi / Cainhooow
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 * Text Domain: archgti-panel
 */
defined('ABSPATH') || exit;
define('ARCHPANEL_VERSION', '1.3.0-rc.5');
define('ARCHPANEL_FILE', __FILE__);
define('ARCHPANEL_DIR', __DIR__ . '/');
spl_autoload_register(static function (string $class): void {
    $prefix = 'ArchGTi\\Panel\\';
    if (str_starts_with($class, $prefix)) {
        $file = ARCHPANEL_DIR . 'src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require_once $file;
    }
});
function archpanel(): \ArchGTi\Panel\Plugin { return \ArchGTi\Panel\Plugin::instance(); }
// Registration precedes the Core's plugins_loaded event; storefront assets are never requested.
(new \ArchGTi\Panel\CoreIntegration())->boot();
add_action('plugins_loaded', static function():void {
    if (!defined('ARCHPANEL_DISABLED') || !ARCHPANEL_DISABLED) archpanel()->boot();
}, 30);
add_action('before_woocommerce_init', static function (): void {
    if (class_exists('Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
register_activation_hook(__FILE__, static function (): void {
    add_option('archpanel_version', ARCHPANEL_VERSION, '', false);
    add_option('archpanel_mode', 'full', '', false);
});
