<?php
/**
 * Plugin Name: ArchGTi Reviews
 * Description: Avaliações WooCommerce e pesquisas privadas de satisfação.
 * Version: 0.2.4
 * Author: ArchGTi / Cainhooow
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Text Domain: archgti-reviews
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;
define('AGR_FILE', __FILE__);
require_once __DIR__.'/includes/service.php';
require_once __DIR__.'/includes/marketing.php';
require_once __DIR__.'/includes/http.php';
require_once __DIR__.'/includes/ui.php';
require_once __DIR__.'/includes/compat.php';
require_once __DIR__.'/includes/migration-media.php';
require_once __DIR__.'/includes/migration.php';
require_once __DIR__.'/includes/moderation.php';
register_activation_hook(__FILE__,'agr_install');
add_action('before_woocommerce_init',static function() {
    if(class_exists('Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', AGR_FILE, true);
});

add_action('plugins_loaded', static function(){ if((int)get_option('agr_schema')!==2){agr_install();update_option('agr_schema',2,false);} });
