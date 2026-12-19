<?php
/**
 * Plugin Name: ArchGTi Wishlist
 * Description: Favoritos independentes para WooCommerce, com administração ArchPanel.
 * Version: 0.2.7
 * Author: ArchGTi / Cainhooow
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Text Domain: archgti-wishlist
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;
define('AGW_FILE', __FILE__);
require_once __DIR__ . '/includes/service.php';
require_once __DIR__ . '/includes/alerts.php';
require_once __DIR__ . '/includes/http.php';
require_once __DIR__ . '/includes/ui.php';
require_once __DIR__ . '/includes/compat.php';
require_once __DIR__ . '/includes/migration.php';
register_activation_hook(__FILE__, 'agw_install');
add_action('wp_login', 'agw_login_sync', 10, 2);
add_action('before_woocommerce_init', static function () {
    if (class_exists('Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', AGW_FILE, true);
});

add_action('plugins_loaded', static function(){ if((int)get_option('agw_schema')!==2){agw_install();update_option('agw_schema',2,false);} });
