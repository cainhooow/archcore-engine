<?php

/**
 * Plugin Name: Entrega Delivery para WooCommerce
 * Description: Adiciona a opção de entrega via Delivery no WooCommerce, com cálculo por faixas de CEP.
 * Version: 1.3.4
 * Author: Cainhooow
 * Requires Plugins: woocommerce
 * Text Domain: deliverey
 */

if (! defined('ABSPATH')) {
    exit;
}

// Inicializa o método de entrega
add_action('woocommerce_shipping_init', function () {
    require_once __DIR__ . '/includes/motorista-shipping-method.php';
});

// adiciona tempo estimado na entrega
add_action('woocommerce_review_order_after_shipping', function () {
    require_once __DIR__ . '/includes/order-checkout.php';
});

// adiciona estilização para o tempo de entrega
add_action('wp_head', function () {
    if (is_checkout() || is_wc_endpoint_url('order-received')) {
?>
        <style>
            .delivery-time-row th,
            .delivery-time-row td {
                border-top: 1px solid #e5e5e5 !important;
                padding: 12px 0 !important;
                font-weight: normal !important;
            }

            .delivery-time-row th {
                text-align: left !important;
                color: #333 !important;
                font-size: 16px !important;
            }

            .delivery-time-row td {
                text-align: right !important;
                color: #666 !important;
                font-size: 16px !important;
                font-weight: 500 !important;
            }
        </style>
<?php
    }
});

// Adicionar tempo estimado de entrega email/table depois da informação da order
add_action('woocommerce_order_details_after_order_table', function ($order) {
    $current_order = $order;
    include __DIR__ . '/includes/order-received.php';
});

// Registra o método de entrega
add_filter('woocommerce_shipping_methods', function ($methods) {
    $methods['motorista'] = 'WC_Motorista_Shipping_Method';
    return $methods;
});

require_once __DIR__ . '/includes/access-control.php';
require_once __DIR__ . '/includes/eligibility.php';
register_activation_hook(__FILE__, 'delirevey_migrate_capabilities');

// Admin – regras de frete
require_once __DIR__ . '/includes/admin-regras.php';

// Admin – cadastro de motoristas
require_once __DIR__ . '/includes/admin-motorista.php';

/**
 * Retorna a sessão do WooCommerce somente quando ela estiver disponível.
 *
 * Uma sessão PHP nativa aberta durante o carregamento global envia
 * PHPSESSID e impede o cache de página para todos os visitantes.
 */
function delirevey_get_wc_session()
{
    if (! function_exists('WC') || ! WC()->session) {
        return null;
    }

    return WC()->session;
}

function delirevey_debug_log($message)
{
    if (defined('DELIREVEY_DEBUG') && DELIREVEY_DEBUG) {
        error_log('BAIRRO_DEBUG: ' . $message);
    }
}

require_once __DIR__ . '/includes/address-context.php';
require_once __DIR__ . '/includes/simulator-modal.php';

// Utilitário administrativo: POST com _ajax_nonce de limpar_bairro_cache.
add_action('wp_ajax_limpar_bairro_cache', 'limpar_bairro_cache');

function limpar_bairro_cache()
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('Método não permitido.', '', ['response' => 405]);
    }

    if (!is_user_logged_in() || !current_user_can('manage_woocommerce')) {
        wp_die('Sem permissão para limpar o cache de bairro.', '', ['response' => 403]);
    }

    if (!isset($_POST['_ajax_nonce']) || !is_string($_POST['_ajax_nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_ajax_nonce'])), 'limpar_bairro_cache')) {
        wp_die('Nonce inválido.', '', ['response' => 403]);
    }

    if (!function_exists('WC') || !WC()) {
        wp_die('WooCommerce indisponível.', '', ['response' => 503]);
    }

    $session = delirevey_get_wc_session();
    if ($session) {
        delirevey_clear_address_context();
    }

    // Limpa transients criados por versões anteriores do plugin.
    if ($session) {
        $customer_id = $session->get_customer_id();
        delete_transient('checkout_neighborhood_' . $customer_id);
    }

    // Limpa meta do customer se existir
    if (WC()->customer) {
        WC()->customer->delete_meta_data('billing_neighborhood');
        WC()->customer->delete_meta_data('shipping_neighborhood');
        WC()->customer->save();
    }

    delirevey_debug_log('Cache de bairro limpo.');

    wp_die('Cache limpo!');
}

