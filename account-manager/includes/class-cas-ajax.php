<?php

/**
 * Gerenciador de AJAX
 */

if (!defined('ABSPATH')) {
    exit;
}

class CAS_Ajax
{
    private static $instance = null;

    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('wp_ajax_cas_get_states', array($this, 'get_states_ajax'));
        add_action('wp_ajax_nopriv_cas_get_states', array($this, 'get_states_ajax'));
    }

    /**
     * AJAX handler para buscar estados por país
     */
    public function get_states_ajax()
    {
        // Leitura pública, sem gravações, nonce ou autenticação obrigatória.
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_send_json_error('Método inválido', 405);
        }
        $country = $_POST['country'] ?? null;
        $address_type = $_POST['address_type'] ?? 'billing';
        if (!is_string($country) || strlen($country) !== 2 || !preg_match('/^[a-zA-Z]{2}$/D', $country)
            || !is_string($address_type) || !in_array($address_type, array('billing', 'shipping'), true)) {
            wp_send_json_error('Dados de endereço inválidos', 400);
        }
        $country = strtoupper($country);
        try {
            if (!function_exists('WC') || !WC() || !WC()->countries) {
                wp_send_json_error('Consulta de estados temporariamente indisponível', 503);
            }
            $countries = WC()->countries;
            if (!array_key_exists($country, $countries->get_countries())) {
                wp_send_json_error('Dados de endereço inválidos', 400);
            }
            // País com duas letras e allowlist fixa: nenhuma consulta externa ou paginação pública.
            $states = $countries->get_states($country);
        } catch (Throwable $error) {
            wp_send_json_error('Consulta de estados temporariamente indisponível', 503);
        }
        wp_send_json_success(array(
            'type' => empty($states) ? 'input' : 'select',
            'options' => empty($states) ? array() : $states,
        ));
    }
}
