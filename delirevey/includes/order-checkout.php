<?php
$chosen_methods = WC()->session->get('chosen_shipping_methods');

if (empty($chosen_methods)) {
    return;
}

foreach ($chosen_methods as $method_id) {
    if (strpos($method_id, 'motorista') !== false) {
        $shipping_methods = WC()->shipping()->get_shipping_methods();
        if (isset($shipping_methods['motorista'])) {
            $motorista_method = $shipping_methods['motorista'];
            $tempo_estimado = $motorista_method->get_option('estimated_time', 'De 20 a 30 minutos');

            echo '<tr class="delivery-time-row">';
            echo '<th>Tempo estimado de entrega</th>';
            echo '<td>' . esc_html($tempo_estimado) . '</td>';
            echo '</tr>';
            break;
        }
    }
}
