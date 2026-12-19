<?php

/**
 * Plugin Name: Autocomplete-City CEP
 * Description: Plugin para autocompletar campos no checkout quando digitar o CEP
 * Version: 1.0.11
 * Author: Cainhooow
 * Requires Plugins: modal-api, woocommerce
 * Text Domain: autocomplete-city
 */

if (!defined('ABSPATH')) {
    exit;
}

define('M_AUTOCOMPLETE_PLUGIN_VERSION', '1.0.11');

class AutocompleteCityCEP
{
    public function __construct()
    {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
    }

    public function enqueue_scripts()
    {
        if (!class_exists('WooCommerce') || !is_checkout()) return;

        wp_enqueue_style(
            'autocomplete-cep-css',
            plugin_dir_url(__FILE__) . 'assets/css/autocomplete.css',
            array(),
            M_AUTOCOMPLETE_PLUGIN_VERSION
        );

        wp_register_script(
            'autocomplete-cep-js',
            plugin_dir_url(__FILE__) . 'assets/js/autocomplete.js',
            array('jquery'),
            M_AUTOCOMPLETE_PLUGIN_VERSION,
            array(
                'in_footer' => true,
                'strategy' => 'defer'
            )
        );
        wp_enqueue_script('autocomplete-cep-js');

        wp_localize_script('autocomplete-cep-js', 'autocomplete_vars', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('autocomplete_nonce'),
            'messages' => array(
                'cep_not_found' => __('Não foi possível consultar o CEP. Confira o código ou preencha o endereço manualmente.', 'autocomplete-city'),
                'invalid_cep' => __('CEP inválido. Digite um CEP válido.', 'autocomplete-city'),
                'loading' => __('Buscando informações...', 'autocomplete-city')
            )
        ));
    }
}

new AutocompleteCityCEP();
