<?php

/**
 * Plugin Name: MundoM Widget - BestSellersLoop
 * Description: Adiciona um widget de loop grid para produtos mais vendidos do WooCommerce
 * Version: 1.7.1
 * Author: Cainhooow
 * Text Domain: elementor-bestsellers-loop
 * Requires Plugins: elementor, woocommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once(__DIR__ . '/includes/class-mundom-bestsellers-query.php');

final class Elementor_BestSellers_Loop
{

const VERSION = '1.7.1';
    const MINIMUM_ELEMENTOR_VERSION = '3.0.0';
    const MINIMUM_PHP_VERSION = '7.4';

    private static $_instance = null;

    public static function instance()
    {
        if (is_null(self::$_instance)) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    public function __construct()
    {
        add_action('plugins_loaded', [$this, 'init']);
        foreach (['woocommerce_analytics_update_product', 'woocommerce_analytics_delete_product', 'woocommerce_analytics_update_order_stats', 'woocommerce_analytics_delete_order_stats', 'woocommerce_order_status_changed'] as $hook) add_action($hook, ['Mundom_Bestsellers_Query', 'invalidate_sales']);
        foreach (['woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status', 'woocommerce_product_set_visibility'] as $hook) add_action($hook, ['Mundom_Bestsellers_Query', 'purge_showcase']);
        add_action('transition_post_status', ['Mundom_Bestsellers_Query', 'purge_on_product_status'], 10, 3);
        add_action('wp_head', [$this, 'render_initial_skeleton'], 1);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_storefront_assets']);
        add_filter('elementor/widget/render_content', [$this, 'skip_legacy_product_offsets'], 20, 2);
        add_action('wp_ajax_mundom_bestsellers_nonce', ['Mundom_Bestsellers_Query', 'ajax_nonce']);
        add_action('wp_ajax_nopriv_mundom_bestsellers_nonce', ['Mundom_Bestsellers_Query', 'ajax_nonce']);
        add_action('wp_ajax_mundom_load_more_bestsellers', ['Mundom_Bestsellers_Query', 'ajax_load_more']);
        add_action('wp_ajax_nopriv_mundom_load_more_bestsellers', ['Mundom_Bestsellers_Query', 'ajax_load_more']);
    }

    /** Paint a tiny placeholder while a document's blocking assets finish parsing. */
    public function render_initial_skeleton()
    {
        if (is_admin()) return;
        ?>
        <style id="mundom-initial-skeleton">
        html.mm-document-loading::before, html.mm-document-loading::after { content:""; position:fixed; z-index:2147483000; pointer-events:none; opacity:0; animation:mm-document-reveal 0s 250ms forwards; }
        html.mm-document-loading::before { inset:0; background:#282a2a; }
        html.mm-document-loading::after { top:80px; left:max(16px,calc((100vw - 1280px)/2)); right:max(16px,calc((100vw - 1280px)/2)); height:70vh; background:linear-gradient(#3b3d3d 0 0) 0 0/45% 28px no-repeat,linear-gradient(#3b3d3d 0 0) 0 64px/24% 62% no-repeat,linear-gradient(#3b3d3d 0 0) 34% 64px/24% 62% no-repeat,linear-gradient(#3b3d3d 0 0) 68% 64px/24% 62% no-repeat; }
        @media(max-width:767px) { html.mm-document-loading::after { background:linear-gradient(#3b3d3d 0 0) 0 0/70% 28px no-repeat,linear-gradient(#3b3d3d 0 0) 0 64px/47% 50% no-repeat,linear-gradient(#3b3d3d 0 0) 100% 64px/47% 50% no-repeat; } }
        @keyframes mm-document-reveal { to { opacity:1; } }
        </style>
        <script>(function(){var root=document.documentElement;root.classList.add('mm-document-loading');var done=function(){root.classList.remove('mm-document-loading')};document.addEventListener('DOMContentLoaded',done,{once:true});window.setTimeout(done,6000)})()</script>
        <?php
    }

    public function enqueue_storefront_assets()
    {
        if (is_admin()) {
            return;
        }

        wp_enqueue_style(
            'mundom-bestsellers-storefront',
            plugin_dir_url(__FILE__) . 'assets/storefront.css',
            [],
            self::VERSION
        );

        wp_enqueue_style(
            'mundom-desktop-layout',
            plugin_dir_url(__FILE__) . 'assets/desktop-layout.css',
            ['mundom-bestsellers-storefront'],
            self::VERSION
        );

        wp_enqueue_style(
            'mundom-sitewide-ui',
            plugin_dir_url(__FILE__) . 'assets/sitewide-ui.css',
            ['mundom-desktop-layout'],
            self::VERSION
        );

        wp_enqueue_script(
            'mundom-storefront-ui',
            plugin_dir_url(__FILE__) . 'assets/storefront-ui.js',
            ['jquery'],
            self::VERSION,
            true
        );

        wp_enqueue_script(
            'mundom-loading-skeleton',
            plugin_dir_url(__FILE__) . 'assets/loading-skeleton.js',
            [],
            self::VERSION,
            ['strategy' => 'defer', 'in_footer' => false]
        );

        wp_enqueue_script(
            'mundom-bestsellers-infinite-scroll',
            plugin_dir_url(__FILE__) . 'assets/infinite-scroll.js',
            [],
            self::VERSION,
            true
        );

        wp_localize_script(
            'mundom-bestsellers-infinite-scroll',
            'mundomBestsellers',
            [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('mundom_bestsellers_load_more'),
                'loadingText' => esc_html__('Carregando mais produtos…', 'elementor-bestsellers-loop'),
                'errorText' => esc_html__('Não foi possível carregar. Tente novamente.', 'elementor-bestsellers-loop'),
                'finishedText' => esc_html__('Todos os produtos foram carregados.', 'elementor-bestsellers-loop'),
            ]
        );
    }

    /** Keep the gallery widget intact; retire only its obsolete JS offset helper. */
    public function skip_legacy_product_offsets($content, $widget)
    {
        if (function_exists('is_product') && is_product()
            && 'd84fa8a' === $widget->get_id()
            && false !== strpos($content, 'function aplicarEstilosResponsivos()')) {
            return '<!-- Product geometry is managed by mundom-sitewide-ui. -->';
        }
        return $content;
    }

    public function init()
    {
        // Verifica se Elementor está instalado
        if (!did_action('elementor/loaded')) {
            add_action('admin_notices', [$this, 'admin_notice_missing_elementor']);
            return;
        }

        // Verifica versão do Elementor
        if (!version_compare(ELEMENTOR_VERSION, self::MINIMUM_ELEMENTOR_VERSION, '>=')) {
            add_action('admin_notices', [$this, 'admin_notice_minimum_elementor_version']);
            return;
        }

        // Verifica versão do PHP
        if (version_compare(PHP_VERSION, self::MINIMUM_PHP_VERSION, '<')) {
            add_action('admin_notices', [$this, 'admin_notice_minimum_php_version']);
            return;
        }

        // Verifica se WooCommerce está ativo
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', [$this, 'admin_notice_missing_woocommerce']);
            return;
        }

        // Registra o widget
        add_action('elementor/widgets/register', [$this, 'register_widgets']);
        add_action('elementor/elements/categories_registered', [$this, 'add_elementor_widget_categories']);
    }

    public function admin_notice_missing_elementor()
    {
        $message = sprintf(
            esc_html__('"%1$s" requer "%2$s" para funcionar.', 'elementor-bestsellers-loop'),
            '<strong>' . esc_html__('Elementor Best Sellers Loop Grid', 'elementor-bestsellers-loop') . '</strong>',
            '<strong>' . esc_html__('Elementor', 'elementor-bestsellers-loop') . '</strong>'
        );
        printf('<div class="notice notice-warning is-dismissible"><p>%1$s</p></div>', $message);
    }

    public function admin_notice_minimum_elementor_version()
    {
        $message = sprintf(
            esc_html__('"%1$s" requer "%2$s" versão %3$s ou superior.', 'elementor-bestsellers-loop'),
            '<strong>' . esc_html__('Elementor Best Sellers Loop Grid', 'elementor-bestsellers-loop') . '</strong>',
            '<strong>' . esc_html__('Elementor', 'elementor-bestsellers-loop') . '</strong>',
            self::MINIMUM_ELEMENTOR_VERSION
        );
        printf('<div class="notice notice-warning is-dismissible"><p>%1$s</p></div>', $message);
    }

    public function admin_notice_minimum_php_version()
    {
        $message = sprintf(
            esc_html__('"%1$s" requer PHP versão %2$s ou superior.', 'elementor-bestsellers-loop'),
            '<strong>' . esc_html__('Elementor Best Sellers Loop Grid', 'elementor-bestsellers-loop') . '</strong>',
            self::MINIMUM_PHP_VERSION
        );
        printf('<div class="notice notice-warning is-dismissible"><p>%1$s</p></div>', $message);
    }

    public function admin_notice_missing_woocommerce()
    {
        $message = sprintf(
            esc_html__('"%1$s" requer "%2$s" para funcionar.', 'elementor-bestsellers-loop'),
            '<strong>' . esc_html__('Elementor Best Sellers Loop Grid', 'elementor-bestsellers-loop') . '</strong>',
            '<strong>' . esc_html__('WooCommerce', 'elementor-bestsellers-loop') . '</strong>'
        );
        printf('<div class="notice notice-warning is-dismissible"><p>%1$s</p></div>', $message);
    }

    public function add_elementor_widget_categories($elements_manager)
    {
        $elements_manager->add_category(
            'woocommerce-custom',
            [
                'title' => esc_html__('WooCommerce Custom', 'elementor-bestsellers-loop'),
                'icon' => 'fa fa-plug',
            ]
        );
    }

    public function register_widgets($widgets_manager)
    {
        require_once(__DIR__ . '/widgets/bestsellers-loop-grid.php');
        $widgets_manager->register(new \Elementor_BestSellers_Loop_Widget());
    }
}

Elementor_BestSellers_Loop::instance();
