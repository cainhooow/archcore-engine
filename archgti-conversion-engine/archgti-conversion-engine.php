<?php
/**
 * Plugin Name: ArchGTi Conversion Engine
 * Description: Campanhas dinâmicas, captura voluntária de interesse e medição por campanha para WooCommerce.
 * Version: 0.14.0
 * Author: Cainhooow
 * Requires Plugins: woocommerce
 * Text Domain: archgti-conversion-engine
 */

defined('ABSPATH') || exit;

define('AGCE_VERSION', '0.14.0');
define('AGCE_URL', plugin_dir_url(__FILE__));

require __DIR__ . '/includes/campaigns.php';
require __DIR__ . '/includes/storefront.php';
require __DIR__ . '/includes/center.php';
require __DIR__ . '/includes/measurement.php';
require __DIR__ . '/includes/leads.php';
require __DIR__ . '/includes/admin.php';
require __DIR__ . '/includes/ga4.php';
require __DIR__ . '/includes/mint.php';
require __DIR__ . '/includes/payments.php';
require __DIR__ . '/includes/evidence.php';
require __DIR__ . '/includes/product-alt.php';
require __DIR__ . '/includes/availability.php';
require __DIR__ . '/includes/merchant-description.php';
require __DIR__ . '/includes/business.php';
require __DIR__ . '/includes/identity.php';
require __DIR__ . '/includes/stock-display.php';
require __DIR__ . '/includes/operations-calendar.php';
require __DIR__ . '/includes/provider.php';
require __DIR__ . '/includes/promo.php';
require __DIR__ . '/includes/notify.php';
require __DIR__ . '/includes/catalog-search.php';
require __DIR__ . '/includes/journey.php';
require __DIR__ . '/includes/journey-attribution.php';
require __DIR__ . '/includes/checkout.php';

register_activation_hook(__FILE__, 'agce_install');

function agce_install()
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$wpdb->prefix}agce_stats (
        day date NOT NULL,
        campaign_id bigint unsigned NOT NULL,
        metric varchar(20) NOT NULL,
        total bigint unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (day,campaign_id,metric)
    ) $charset;");
    dbDelta("CREATE TABLE {$wpdb->prefix}agce_leads (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        email varchar(190) NOT NULL,
        type varchar(20) NOT NULL,
        product_id bigint unsigned NOT NULL,
        variation_id bigint unsigned NOT NULL DEFAULT 0,
        data text NULL,
        price decimal(12,2) NULL,
        notified_at datetime NULL,
        status varchar(20) NOT NULL DEFAULT 'pending',
        token char(64) NOT NULL,
        consent text NOT NULL,
        created_at datetime NOT NULL,
        sent_at datetime NOT NULL,
        confirmed_at datetime NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY lead_target (email,type,product_id,variation_id),
        KEY target (product_id,status),
        KEY token (token)
    ) $charset;");
    // Índice da versão anterior impediria um aviso por variação.
    if ($wpdb->get_var("SHOW INDEX FROM {$wpdb->prefix}agce_leads WHERE Key_name='lead'")) $wpdb->query("ALTER TABLE {$wpdb->prefix}agce_leads DROP INDEX lead");
    update_option('agce_db', '2', true);
}

/* Atualização por cópia de arquivos não dispara a ativação. */
add_action('init', static function () {
    if ('2' !== get_option('agce_db')) agce_install();
}, 5);

add_action('before_woocommerce_init', static function () {
    if (class_exists('Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
