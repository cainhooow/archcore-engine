<?php
/**
 * Plugin Name: ArchGTi — Carrinho e Checkout
 * Description: Identidade visual Mundo Masculino para carrinho, mini carrinho e finalização da compra, integrada ao WooCommerce e Fluid Checkout.
 * Version: 1.2.2
 * Author: ArchGTi/Cainhooow
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 11.3
 * WC tested up to: 11.3.1
 * License: GPL-3.0-or-later
 * Text Domain: archgti-cart-checkout-ui
 */
defined('ABSPATH') || exit;
// Optional Core adapter: existing frontend remains functional when Core is inactive.
require_once __DIR__ . '/includes/core-integration.php';


final class ArchGTi_Cart_Checkout_UI {
    const VERSION = '1.2.2';

    public function __construct() {
        add_action('wp_enqueue_scripts', array($this, 'assets'), 100);
        add_filter('body_class', array($this, 'body_classes'));
        add_filter('the_content', array($this, 'dynamic_cart_content'), 8);
        add_filter('the_content', array($this, 'wrap_content'), 999);
        add_filter('elementor/frontend/builder_content_data', array($this, 'cart_builder_data'), 20, 2);
        add_filter('wc_get_template', array($this, 'cart_template'), 30, 3);
        add_action('woocommerce_before_checkout_form', array($this, 'checkout_heading'), 2, 0);
        add_filter('fc_checkout_step_attributes', array($this, 'step_attributes'), 20, 4);
        add_filter('fc_checkout_progress_bar_style', array($this, 'progress_style'));
        add_filter('wp_dark_mode_excluded_elements', array($this, 'dark_mode_exclusions'));
    }

    private function is_commerce_page() {
        return function_exists('is_cart') && (is_cart() || is_checkout());
    }

    private function is_main_commerce_content() {
        if (!$this->is_commerce_page() || !in_the_loop() || !is_main_query()) {
            return false;
        }
        return in_array((int) get_the_ID(), array(wc_get_page_id('cart'), wc_get_page_id('checkout')), true);
    }

    public function assets() {
        if (is_admin()) return;
        $url = plugin_dir_url(__FILE__);
        // O carrinho lateral existe em todo o site. Seus seletores são limitados ao próprio drawer.
        if (class_exists('SideCartMundoM')) {
            wp_enqueue_style('archgti-sidecart-ui', $url . 'assets/css/sidecart.css', array('sidecart-mundom-css'), self::VERSION);
        }
        if ($this->is_commerce_page()) {
            wp_enqueue_style('archgti-commerce-ui', $url . 'assets/css/commerce.css', array(), self::VERSION);
        }
        if (class_exists('SideCartMundoM') || $this->is_commerce_page()) {
            wp_enqueue_script('archgti-commerce-ui', $url . 'assets/js/commerce.js', array(), self::VERSION, true);
        }
    }

    public function body_classes($classes) {
        if ($this->is_commerce_page()) $classes[] = 'archgti-commerce';
        return $classes;
    }

    public function dynamic_cart_content($content) {
        // Usa sempre o carrinho da sessão e as APIs nativas. O documento Elementor não é modificado.
        if ($this->is_main_commerce_content()) return is_cart() ? '[woocommerce_cart]' : '[woocommerce_checkout]';
        return $content;
    }

    public function cart_builder_data($data, $post_id) {
        if ($this->is_commerce_page() && in_array((int) $post_id, array(wc_get_page_id('cart'), wc_get_page_id('checkout')), true)) return array();
        return $data;
    }

    public function wrap_content($content) {
        if ($this->is_main_commerce_content() && strpos($content, 'data-archgti-commerce') === false) {
            return '<div class="archgti-commerce-shell wp-dark-mode-ignore" data-archgti-commerce>' . $content . '</div>';
        }
        return $content;
    }

    public function cart_template($template, $name, $args) {
        if (!$this->is_commerce_page()) return $template;
        $allowed = is_cart() ? array('cart/cart.php', 'cart/cart-empty.php') : array();
        if (is_order_received_page()) $allowed[] = 'checkout/thankyou.php';
        return in_array($name, $allowed, true) ? __DIR__ . '/templates/' . $name : $template;
    }

    public static function heading($type) {
        $cart = $type === 'cart';
        echo '<header class="archgti-commerce-heading">';
        echo '<a class="archgti-back-link" href="' . esc_url($cart ? wc_get_page_permalink('shop') : wc_get_cart_url()) . '"><span aria-hidden="true">←</span> ' . ($cart ? 'Continuar comprando' : 'Voltar ao carrinho') . '</a>';
        echo '<p class="archgti-eyebrow">SUA COMPRA</p><h1>' . ($cart ? 'Seu carrinho' : 'Finalizar compra') . '</h1>';
        echo '<p>' . ($cart ? 'Suas escolhas, prontas para o próximo passo.' : 'Falta pouco para receber suas escolhas.') . '</p></header>';
    }

    public function checkout_heading() {
        if ($this->is_commerce_page() && !is_order_received_page() && !is_checkout_pay_page()) self::heading('checkout');
    }

    public function step_attributes($attributes, $step_id, $index, $context) {
        if ($context !== 'checkout' || !$this->is_commerce_page()) return $attributes;
        $attributes['class'] = ($attributes['class'] ?? '') . ' archgti-card';
        $attributes['style'] = ($attributes['style'] ?? '') . "--archgti-step:'" . sprintf('%02d', absint($index) + 1) . "';";
        return $attributes;
    }

    public function progress_style($style) {
        return $this->is_commerce_page() ? 'breadcrumbs' : $style;
    }

    public function dark_mode_exclusions($selectors) {
        $own = '#mundom-sidecart-menu, #mundom-sidecart-menu *, .archgti-commerce-shell, .archgti-commerce-shell *';
        return is_string($selectors) && trim($selectors) !== '' ? $selectors . ', ' . $own : $own;
    }
}

add_action('plugins_loaded', function () {
    if (class_exists('WooCommerce')) new ArchGTi_Cart_Checkout_UI();
});
