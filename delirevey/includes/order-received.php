<?php
$shipping_methods = $current_order->get_shipping_methods();

foreach ($shipping_methods as $shipping_method) {
    $method_id = $shipping_method->get_method_id();
    if ($method_id === 'motorista') {
        $shipping_methods_available = WC()->shipping()->get_shipping_methods();

        if (isset($shipping_methods_available['motorista'])) {
            $motorista_method = $shipping_methods_available['motorista'];
            $tempo_estimado = $motorista_method->get_option('estimated_time', 'De 20 a 30 minutos');

            echo '<div class="delivery-time-confirmation" style="margin-top: 20px; padding: 15px; background-color: #f8f9fa; border-left: 4px solid #007cba; border-radius: 4px;">';
            echo '<h3 style="margin-top: 0; color: #333; font-size: 18px;">Tempo de entrega</h3>';
            echo '<p style="margin: 0; font-size: 16px; color: #666;">' . esc_html($tempo_estimado) . '</p>';
            echo '</div>';
            break;
        }
    }
}
