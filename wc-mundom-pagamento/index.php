<?php

/**
 * Plugin Name: WooCommerce MundoM - Pagamento na Loja e Dinheiro
 * Description: Adiciona as formas de pagamento "Pagar na loja" e "Pagar com dinheiro" ao WooCommerce.
 * Author: Cainhooow
 * Version: 1.1.5
 */

if (!defined('ABSPATH')) {
    exit;
}

// Server-side validation shared by the two explicitly supported local gateways.
class ArchGTi_Local_Payment_Validation
{
    public static function supported($id)
    {
        return in_array($id, array('pagamento_na_loja', 'pagamento_dinheiro'), true);
    }

    // Human input accepts BRL formatting or an ungrouped decimal; never strip junk.
    public static function cents($value, $human = false)
    {
        if ($human) {
            if (!is_string($value) || strlen($value) > 40 || preg_match('/[\x00-\x1F\x7F]/', $value)) return null;
            $value = trim($value);
            $brl = strpos($value, 'R$') === 0;
            if ($brl) $value = ltrim(substr($value, 2));
            if (strpos($value, ',') !== false) {
                if (!preg_match('/^(?:[0-9]+|[1-9][0-9]{0,2}(?:\.[0-9]{3})+),[0-9]{1,2}$/D', $value)) return null;
                $value = str_replace(array('.', ','), array('', '.'), $value);
            } elseif (!preg_match($brl ? '/^[0-9]+$/D' : '/^[0-9]+(?:\.[0-9]{1,2})?$/D', $value)) {
                return null;
            }
        } else {
            if ((!is_string($value) && !is_int($value) && !is_float($value)) || !is_numeric($value)
                || !is_finite((float) $value) || abs((float) $value) > 999999999999.99) return null;
            // WooCommerce owns these amounts and may use extra calculation precision.
            $value = number_format((float) $value, 2, '.', '');
        }
        if (!preg_match('/^-?[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', $value)) return null;
        $negative = $value[0] === '-';
        $parts = explode('.', ltrim($value, '-'));
        return ($negative ? -1 : 1) * ((int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0'));
    }

    public static function shipping_matches($chosen, $allowed)
    {
        if (!is_string($chosen) || !preg_match('/^[a-z0-9_-]+(?::[0-9]+)?$/D', $chosen)) return false;
        foreach ($allowed as $method) {
            if (!is_string($method) || !preg_match('/^[a-z0-9_-]+(?::[0-9]+)?$/D', $method)) continue;
            if ($chosen === $method || (strpos($method, ':') === false && explode(':', $chosen)[0] === $method)) return true;
        }
        return false;
    }

    public static function cart_methods()
    {
        if (!WC()->cart->needs_shipping()) return array();
        $chosen = WC()->session->get('chosen_shipping_methods', array());
        $packages = WC()->shipping()->get_packages();
        if (!is_array($chosen) || !$packages || count($chosen) !== count($packages)) return null;
        $methods = array();
        foreach ($packages as $key => $package) {
            $id = $chosen[$key] ?? null;
            if (!is_string($id) || !isset($package['rates'][$id])) return null;
            $rate = $package['rates'][$id];
            // Delivery rates use custom IDs; trust the calculated rate's gateway identity.
            $methods[] = $rate->get_method_id() . ':' . $rate->get_instance_id();
        }
        return $methods;
    }

    public static function eligible($gateway, $order = null)
    {
        if (!self::supported($gateway->id) || $gateway->enabled !== 'yes') return false;
        $methods = array();
        if ($order) {
            foreach ($order->get_shipping_methods() as $item) {
                $methods[] = $item->get_method_id() . ':' . $item->get_instance_id();
            }
            $country = $order->get_shipping_country() ?: $order->get_billing_country();
            $state = $order->get_shipping_state() ?: $order->get_billing_state();
            $city = $order->get_shipping_city() ?: $order->get_billing_city();
        } else {
            if (!WC() || !WC()->session || !WC()->cart || !WC()->customer) return false;
            $methods = self::cart_methods();
            if ($methods === null) return false;
            $country = WC()->customer->get_shipping_country();
            $state = WC()->customer->get_shipping_state();
            $city = WC()->customer->get_shipping_city();
        }
        if ($gateway->enable_for_methods) {
            if (!$methods) return false;
            foreach ($methods as $method) if (!self::shipping_matches($method, $gateway->enable_for_methods)) return false;
        }
        return (!$gateway->enable_for_states || ($country === 'BR' && in_array($state, $gateway->enable_for_states, true)))
            && (!$gateway->enable_for_cities || in_array($city, $gateway->enable_for_cities, true));
    }

    private static function fees($fees, $order = false)
    {
        $out = array();
        foreach ($fees as $fee) {
            $name = $order ? $fee->get_name() : $fee->name;
            $amount = self::cents($order ? $fee->get_total() : $fee->total);
            $tax = self::cents($order ? $fee->get_total_tax() : $fee->tax);
            // PAY-01 interest belongs exclusively to the PagBank credit card gateway.
            if (preg_match('/^Juros [0-9]+x \(/', $name) || $amount === null || $tax === null) return null;
            $out[] = array($name, $amount, $tax);
        }
        sort($out);
        return $out;
    }

    public static function validate($gateway, $order = null, $compare_cart = false)
    {
        $error = new WP_Error('localpay_invalid', 'Pagamento local inválido. Confira a entrega, o valor informado e o total atualizado do pedido.');
        if (!self::supported($gateway->id) || ($_POST['payment_method'] ?? null) !== $gateway->id
            || !self::eligible($gateway, $order)) return $error;
        $cart = WC()->cart;
        $total = self::cents($order ? $order->get_total() : ($cart ? $cart->get_total('edit') : null));
        if (($order ? $order->get_currency() : get_woocommerce_currency()) !== 'BRL' || $total === null || $total <= 0) return $error;
        if ($gateway->id === 'pagamento_dinheiro') {
            $cash = self::cents(wp_unslash($_POST['pagamento_dinheiro_valor_disponivel'] ?? null), true);
            if ($cash === null || $cash < $total || (isset($_POST['pagamento_dinheiro_observacoes']) && !is_string($_POST['pagamento_dinheiro_observacoes']))) return $error;
        }
        if (!$order) return self::fees($cart->get_fees()) === null ? $error : true;
        if ($order->get_payment_method() !== $gateway->id || !$order->has_status(array('pending', 'failed')) || $order->is_paid()) return $error;
        $fees = self::fees($order->get_fees(), true);
        if ($fees === null || !$order->get_items()) return $error;
        $sum = (float) $order->get_shipping_total() + (float) $order->get_total_tax();
        foreach ($order->get_items(array('line_item', 'fee')) as $item) {
            if (self::cents($item->get_total()) === null) return $error;
            $sum += (float) $item->get_total();
        }
        if (self::cents($sum) !== $total) return $error;
        if ($compare_cart) {
            if (!$cart || $cart->is_empty() || !self::eligible($gateway) || self::cents($cart->get_total('edit')) !== $total
                || self::fees($cart->get_fees()) !== $fees) return $error;
            $cart_items = $order_items = array();
            foreach ($cart->get_cart() as $item) $cart_items[] = array((int) $item['product_id'], (int) $item['variation_id'],
                (string) $item['quantity'], self::cents($item['line_total']), self::cents($item['line_tax']));
            foreach ($order->get_items() as $item) $order_items[] = array($item->get_product_id(), $item->get_variation_id(),
                (string) $item->get_quantity(), self::cents($item->get_total()), self::cents($item->get_total_tax()));
            sort($cart_items); sort($order_items);
            if ($cart_items !== $order_items || self::cents($cart->get_shipping_total()) !== self::cents($order->get_shipping_total())
                || self::cents($cart->get_total_tax()) !== self::cents($order->get_total_tax())
                || self::cents($cart->get_shipping_tax()) !== self::cents($order->get_shipping_tax())
                || self::cents($cart->get_discount_total()) !== self::cents($order->get_discount_total())
                || self::cents($cart->get_discount_tax()) !== self::cents($order->get_discount_tax())) return $error;
            $chosen = self::cart_methods();
            $shipping = array();
            foreach ($order->get_shipping_methods() as $item) $shipping[] = $item->get_method_id() . ':' . $item->get_instance_id();
            sort($chosen); sort($shipping);
            if ($chosen !== $shipping) return $error;
        }
        return true;
    }

    public static function fields($gateway)
    {
        $order = is_wc_endpoint_url('order-pay') ? wc_get_order(absint(get_query_var('order-pay'))) : null;
        $result = self::validate($gateway, $order);
        if (is_wp_error($result)) { wc_add_notice($result->get_error_message(), 'error'); return false; }
        return true;
    }
}

// Reject inconsistent local orders before WooCommerce persists or processes them.
add_action('woocommerce_checkout_create_order', function ($order, $data) {
    $method = $data['payment_method'] ?? null;
    if (!ArchGTi_Local_Payment_Validation::supported($method)) return;
    $gateways = WC()->payment_gateways()->payment_gateways();
    $gateway = $gateways[$method] ?? null;
    $result = $gateway ? ArchGTi_Local_Payment_Validation::validate($gateway, $order, true) : new WP_Error('localpay_invalid', 'Forma de pagamento local indisponível.');
    if (is_wp_error($result)) throw new Exception($result->get_error_message());
}, PHP_INT_MAX, 2);

// Registrar os gateways de pagamento
add_filter('woocommerce_payment_gateways', 'pagamento_local_gateways');
function pagamento_local_gateways($gateways)
{
    $gateways[] = 'WC_Pagamento_Na_Loja_Gateway';
    $gateways[] = 'WC_Pagamento_Dinheiro_Gateway';
    return $gateways;
}

add_action('plugins_loaded', 'pagamento_local_gateways_init');
function pagamento_local_gateways_init()
{
    // Verificar se o WooCommerce está ativo
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }

    // Gateway: Pagamento na Loja (existente)
    class WC_Pagamento_Na_Loja_Gateway extends WC_Payment_Gateway
    {
        public function __construct()
        {
            $this->id                 = 'pagamento_na_loja';
            $this->icon               = '';
            $this->has_fields         = false;
            $this->method_title       = 'Pagamento na Loja';
            $this->method_description = 'Permite que os clientes paguem diretamente na loja, apenas se selecionarem retirada local. Pode ser limitado por estado e cidade.';

            $this->init_form_fields();
            $this->init_settings();

            $this->title              = $this->get_option('title');
            $this->description        = $this->get_option('description');
            $this->enabled            = $this->get_option('enabled');
            $this->enable_for_methods = (array) $this->get_option('enable_for_methods', array());
            $this->enable_for_states  = array_filter(array_map('trim', explode(',', $this->get_option('enable_for_states', ''))));
            $this->enable_for_cities  = array_filter(array_map('trim', explode(',', $this->get_option('enable_for_cities', ''))));

            add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        }

        public function init_form_fields()
        {
            $shipping_methods = $this->get_shipping_methods_for_admin();

            $this->form_fields = array(
                'enabled' => array(
                    'title'   => 'Ativar/Desativar',
                    'type'    => 'checkbox',
                    'label'   => 'Ativar pagamento na loja',
                    'default' => 'yes'
                ),
                'title' => array(
                    'title'       => 'Título',
                    'type'        => 'text',
                    'description' => 'Título que o cliente vê durante o checkout.',
                    'default'     => 'Pagar na loja',
                    'desc_tip'    => true,
                ),
                'description' => array(
                    'title'       => 'Descrição',
                    'type'        => 'textarea',
                    'description' => 'Descrição que o cliente vê durante o checkout.',
                    'default'     => 'Pague diretamente na loja ao retirar seu pedido.',
                ),
                'enable_for_methods' => array(
                    'title'       => 'Métodos de envio permitidos',
                    'type'        => 'multiselect',
                    'class'       => 'wc-enhanced-select',
                    'css'         => 'width: 400px;',
                    'default'     => array(),
                    'description' => 'Selecione os métodos de envio nos quais este método de pagamento estará disponível. Deixe em branco para permitir todos.',
                    'options'     => $shipping_methods,
                    'desc_tip'    => true,
                ),
                'enable_for_states' => array(
                    'title'       => 'Estados permitidos',
                    'type'        => 'text',
                    'description' => 'Digite os estados permitidos, separados por vírgula (ex: SP, RJ, MG). Deixe em branco para permitir todos.',
                    'default'     => '',
                ),
                'enable_for_cities' => array(
                    'title'       => 'Cidades permitidas',
                    'type'        => 'text',
                    'description' => 'Digite as cidades permitidas, separadas por vírgula (ex: São Paulo, Guarulhos). Deixe em branco para permitir todas.',
                    'default'     => '',
                ),
            );
        }

        private function get_shipping_methods_for_admin()
        {
            $shipping_methods = array();
            
            if (is_admin()) {
                // Métodos base
                foreach (WC()->shipping()->load_shipping_methods() as $method) {
                    $shipping_methods[$method->id] = $method->get_method_title();
                }

                // Instâncias específicas de zonas de envio
                $zones = WC_Shipping_Zones::get_zones();
                foreach ($zones as $zone_data) {
                    foreach ($zone_data['shipping_methods'] as $instance) {
                        $key = $instance->id . ':' . $instance->instance_id;
                        $shipping_methods[$key] = $instance->title . ' (ID: ' . $key . ')';
                    }
                }

                // Zona "Rest of World"
                $zone = new WC_Shipping_Zone(0);
                foreach ($zone->get_shipping_methods() as $instance) {
                    $key = $instance->id . ':' . $instance->instance_id;
                    $shipping_methods[$key] = $instance->title . ' (ID: ' . $key . ')';
                }
            }

            return $shipping_methods;
        }

        public function is_available()
        {
            if (is_admin() && !wp_doing_ajax()) return $this->enabled === 'yes';
            $order = is_wc_endpoint_url('order-pay') ? wc_get_order(absint(get_query_var('order-pay'))) : null;
            return ArchGTi_Local_Payment_Validation::eligible($this, $order);
        }

        public function validate_fields()
        {
            return ArchGTi_Local_Payment_Validation::fields($this);
        }

        public function process_payment($order_id)
        {
            $order = wc_get_order($order_id);
            $validation = $order ? ArchGTi_Local_Payment_Validation::validate($this, $order, !is_wc_endpoint_url('order-pay')) : new WP_Error('localpay_order', 'Pedido inválido.');
            if (is_wp_error($validation)) {
                wc_add_notice($validation->get_error_message(), 'error');
                return array('result' => 'failure');
            }
            $order->update_status('on-hold', 'Aguardando pagamento na loja.');
            wc_reduce_stock_levels($order_id);
            if (WC()->cart) WC()->cart->empty_cart();

            return array(
                'result'   => 'success',
                'redirect' => $this->get_return_url($order),
            );
        }
    }

    // Gateway: Pagar com Dinheiro (novo)
    class WC_Pagamento_Dinheiro_Gateway extends WC_Payment_Gateway
    {
        public function __construct()
        {
            $this->id                 = 'pagamento_dinheiro';
            $this->icon               = '';
            $this->has_fields         = true;
            $this->method_title       = 'Pagar com Dinheiro';
            $this->method_description = 'Permite que os clientes paguem com dinheiro na entrega/retirada, com opção de informar troco.';

            $this->init_form_fields();
            $this->init_settings();

            $this->title              = $this->get_option('title');
            $this->description        = $this->get_option('description');
            $this->enabled            = $this->get_option('enabled');
            $this->enable_for_methods = (array) $this->get_option('enable_for_methods', array());
            $this->enable_for_states  = array_filter(array_map('trim', explode(',', $this->get_option('enable_for_states', ''))));
            $this->enable_for_cities  = array_filter(array_map('trim', explode(',', $this->get_option('enable_for_cities', ''))));

            add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        }

        public function init_form_fields()
        {
            $shipping_methods = $this->get_shipping_methods_for_admin();

            $this->form_fields = array(
                'enabled' => array(
                    'title'   => 'Ativar/Desativar',
                    'type'    => 'checkbox',
                    'label'   => 'Ativar pagamento com dinheiro',
                    'default' => 'yes'
                ),
                'title' => array(
                    'title'       => 'Título',
                    'type'        => 'text',
                    'description' => 'Título que o cliente vê durante o checkout.',
                    'default'     => 'Pagar com dinheiro',
                    'desc_tip'    => true,
                ),
                'description' => array(
                    'title'       => 'Descrição',
                    'type'        => 'textarea',
                    'description' => 'Descrição que o cliente vê durante o checkout.',
                    'default'     => 'Pague com dinheiro na entrega/retirada. Informe o valor disponível para troco.',
                ),
                'enable_for_methods' => array(
                    'title'       => 'Métodos de envio permitidos',
                    'type'        => 'multiselect',
                    'class'       => 'wc-enhanced-select',
                    'css'         => 'width: 400px;',
                    'default'     => array(),
                    'description' => 'Selecione os métodos de envio nos quais este método de pagamento estará disponível. Deixe em branco para permitir todos.',
                    'options'     => $shipping_methods,
                    'desc_tip'    => true,
                ),
                'enable_for_states' => array(
                    'title'       => 'Estados permitidos',
                    'type'        => 'text',
                    'description' => 'Digite os estados permitidos, separados por vírgula (ex: SP, RJ, MG). Deixe em branco para permitir todos.',
                    'default'     => '',
                ),
                'enable_for_cities' => array(
                    'title'       => 'Cidades permitidas',
                    'type'        => 'text',
                    'description' => 'Digite as cidades permitidas, separadas por vírgula (ex: São Paulo, Guarulhos). Deixe em branco para permitir todas.',
                    'default'     => '',
                ),
            );
        }

        private function get_shipping_methods_for_admin()
        {
            $shipping_methods = array();
            
            if (is_admin()) {
                // Métodos base
                foreach (WC()->shipping()->load_shipping_methods() as $method) {
                    $shipping_methods[$method->id] = $method->get_method_title();
                }

                // Instâncias específicas de zonas de envio
                $zones = WC_Shipping_Zones::get_zones();
                foreach ($zones as $zone_data) {
                    foreach ($zone_data['shipping_methods'] as $instance) {
                        $key = $instance->id . ':' . $instance->instance_id;
                        $shipping_methods[$key] = $instance->title . ' (ID: ' . $key . ')';
                    }
                }

                // Zona "Rest of World"
                $zone = new WC_Shipping_Zone(0);
                foreach ($zone->get_shipping_methods() as $instance) {
                    $key = $instance->id . ':' . $instance->instance_id;
                    $shipping_methods[$key] = $instance->title . ' (ID: ' . $key . ')';
                }
            }

            return $shipping_methods;
        }

        public function payment_fields()
        {
            if ($this->description) {
                echo wp_kses_post(wpautop(wptexturize($this->description)));
            }

            $order_total = WC()->cart ? WC()->cart->get_total('') : 0;
            $order_total_formatted = wc_price($order_total);
            ?>
            <fieldset class="wc-pagamento-dinheiro-form wc-payment-form" style="background: transparent;">
                <div class="wc-pagamento-dinheiro-fields">
                    <p class="form-row form-row-wide">
                        <label for="pagamento_dinheiro_valor_disponivel">
                            Valor total do seu pagamento em dinheiro <span class="required">*</span>
                        </label>
                        <input 
                            id="pagamento_dinheiro_valor_disponivel" 
                            class="input-text wc-pagamento-dinheiro-valor-form" 
                            type="text" 
                            maxlength="20" 
                            autocomplete="off" 
                            placeholder="R$ 0,00" 
                            name="pagamento_dinheiro_valor_disponivel" 
                            style="font-size: 1.41575em; padding: 8px;" 
                        />
                        <small style="color: #666; font-size: 0.9em; display: block; margin-top: 5px;">
                            Total do pedido: <?php echo wp_kses_post($order_total_formatted); ?>
                        </small>
                    </p>

                    <p class="form-row form-row-wide">
                        <label for="pagamento_dinheiro_observacoes">
                            Observações (opcional)
                        </label>
                        <textarea 
                            id="pagamento_dinheiro_observacoes" 
                            class="input-text" 
                            name="pagamento_dinheiro_observacoes" 
                            placeholder="Informações adicionais sobre o pagamento..."
                            rows="3"
                            style="resize: vertical; padding: 8px;"
                        ></textarea>
                    </p>
                </div>
                <div class="clear"></div>
            </fieldset>

            <script type="text/javascript">
            jQuery(document).ready(function($) {
                // Máscara de moeda para o campo valor
                function formatCurrency(input) {
                    let value = input.val().replace(/\D/g, '');
                    value = (value/100).toFixed(2) + '';
                    value = value.replace(".", ",");
                    value = value.replace(/(\d)(?=(\d{3})+(?!\d))/g, "$1.");
                    input.val('R$ ' + value);
                }

                $('#pagamento_dinheiro_valor_disponivel').on('input', function() {
                    formatCurrency($(this));
                });

                // Calcular troco em tempo real
                $('#pagamento_dinheiro_valor_disponivel').on('input', function() {
                    let valorInput = $(this).val().replace(/[^\d,]/g, '').replace(',', '.');
                    let valorDisponivel = parseFloat(valorInput) || 0;
                    let totalPedido = <?php echo wp_json_encode((float) $order_total); ?>;
                    
                    let troco = valorDisponivel - totalPedido;
                    
                    // Remover mensagem anterior
                    $('.troco-info').remove();
                    
                    if (valorDisponivel > 0) {
                        let trocoMsg = '';
                        if (troco > 0) {
                            trocoMsg = '<small class="troco-info" style="color: #0073aa; font-weight: bold; display: block; margin-top: 5px;">Troco necessário: R$ ' + troco.toFixed(2).replace('.', ',') + '</small>';
                        } else if (troco < 0) {
                            trocoMsg = '<small class="troco-info" style="color: #dc3232; display: block; margin-top: 5px;">Valor insuficiente. Faltam: R$ ' + Math.abs(troco).toFixed(2).replace('.', ',') + '</small>';
                        } else {
                            trocoMsg = '<small class="troco-info" style="color: #46b450; font-weight: bold; display: block; margin-top: 5px;">✓ Valor exato</small>';
                        }
                        $(this).parent().append(trocoMsg);
                    }
                });
            });
            </script>

            <style>
            .wc-pagamento-dinheiro-form {
                border: 1px solid #ddd;
                border-radius: 5px;
                padding: 15px;
                margin: 10px 0;
                background: #fafafa;
            }
            .wc-pagamento-dinheiro-form .form-row {
                margin-bottom: 15px;
            }
            .wc-pagamento-dinheiro-form label {
                font-weight: bold;
                margin-bottom: 5px;
                display: block;
            }
            .wc-pagamento-dinheiro-form input,
            .wc-pagamento-dinheiro-form textarea {
                width: 100%;
                box-sizing: border-box;
                border: 1px solid #ccc;
                border-radius: 4px;
            }
            .wc-pagamento-dinheiro-form input:focus,
            .wc-pagamento-dinheiro-form textarea:focus {
                border-color: #0073aa;
                outline: none;
                box-shadow: 0 0 0 1px #0073aa;
            }
            .wc-pagamento-dinheiro-form .required {
                color: #dc3232;
            }
            </style>
            <?php
        }

        public function validate_fields()
        {
            return ArchGTi_Local_Payment_Validation::fields($this);
        }

        public function is_available()
        {
            if (is_admin() && !wp_doing_ajax()) return $this->enabled === 'yes';
            $order = is_wc_endpoint_url('order-pay') ? wc_get_order(absint(get_query_var('order-pay'))) : null;
            return ArchGTi_Local_Payment_Validation::eligible($this, $order);
        }

        public function process_payment($order_id)
        {
            $order = wc_get_order($order_id);
            $validation = $order ? ArchGTi_Local_Payment_Validation::validate($this, $order, !is_wc_endpoint_url('order-pay')) : new WP_Error('localpay_order', 'Pedido inválido.');
            if (is_wp_error($validation)) {
                wc_add_notice($validation->get_error_message(), 'error');
                return array('result' => 'failure');
            }
            
            // Salvar dados do pagamento
            $valor_disponivel = isset($_POST['pagamento_dinheiro_valor_disponivel'])
                ? sanitize_text_field(wp_unslash($_POST['pagamento_dinheiro_valor_disponivel'])) : '';
            $observacoes = isset($_POST['pagamento_dinheiro_observacoes'])
                ? sanitize_textarea_field(wp_unslash($_POST['pagamento_dinheiro_observacoes'])) : '';
            
            // Calcular troco
            $valor_centavos = ArchGTi_Local_Payment_Validation::cents(wp_unslash($_POST['pagamento_dinheiro_valor_disponivel']), true);
            $valor_numeric = $valor_centavos / 100;
            $order_total = $order->get_total();
            $troco = ($valor_centavos - ArchGTi_Local_Payment_Validation::cents($order_total)) / 100;
            
            // Salvar meta dados do pedido
            $order->update_meta_data('_pagamento_dinheiro_valor_disponivel', $valor_disponivel);
            $order->update_meta_data('_pagamento_dinheiro_valor_numerico', $valor_numeric);
            $order->update_meta_data('_pagamento_dinheiro_troco', $troco);
            if (!empty($observacoes)) {
                $order->update_meta_data('_pagamento_dinheiro_observacoes', $observacoes);
            }
            
            // Nota do pedido
            $nota = "Pagamento com dinheiro - Valor disponível: {$valor_disponivel}";
            if ($troco > 0) {
                $nota .= " - Troco necessário: R$ " . number_format($troco, 2, ',', '.');
            }
            if (!empty($observacoes)) {
                $nota .= " - Observações: {$observacoes}";
            }
            
            $order->update_status('on-hold', $nota);
            $order->save();
            
            wc_reduce_stock_levels($order_id);
            if (WC()->cart) WC()->cart->empty_cart();

            return array(
                'result'   => 'success',
                'redirect' => $this->get_return_url($order),
            );
        }
    }
}

// Adicionar informações do pagamento na tela de administração
add_action('woocommerce_admin_order_data_after_billing_address', 'mostrar_dados_pagamento_dinheiro_admin');
function mostrar_dados_pagamento_dinheiro_admin($order) 
{
    if ($order->get_payment_method() === 'pagamento_dinheiro') {
        $valor_disponivel = $order->get_meta('_pagamento_dinheiro_valor_disponivel');
        $troco = $order->get_meta('_pagamento_dinheiro_troco');
        $observacoes = $order->get_meta('_pagamento_dinheiro_observacoes');
        
        echo '<div class="address"><p><strong>Detalhes do Pagamento em Dinheiro:</strong><br/>';
        echo '<strong>Valor disponível:</strong> ' . esc_html($valor_disponivel) . '<br/>';
        
        if ($troco > 0) {
            echo '<strong>Troco necessário:</strong> R$ ' . number_format($troco, 2, ',', '.') . '<br/>';
        } elseif ($troco == 0) {
            echo '<strong>Valor exato</strong><br/>';
        }
        
        if (!empty($observacoes)) {
            echo '<strong>Observações:</strong> ' . esc_html($observacoes) . '<br/>';
        }
        echo '</p></div>';
    }
}

// Mostrar informações na tela de detalhes do pedido para o cliente
add_action('woocommerce_order_details_after_order_table', 'mostrar_dados_pagamento_dinheiro_cliente');
function mostrar_dados_pagamento_dinheiro_cliente($order) 
{
    if ($order->get_payment_method() === 'pagamento_dinheiro') {
        $valor_disponivel = $order->get_meta('_pagamento_dinheiro_valor_disponivel');
        $troco = $order->get_meta('_pagamento_dinheiro_troco');
        $observacoes = $order->get_meta('_pagamento_dinheiro_observacoes');
        
        echo '<section class="woocommerce-order-details">';
        echo '<h2 class="woocommerce-order-details__title">Detalhes do Pagamento</h2>';
        echo '<table class="woocommerce-table woocommerce-table--order-details shop_table order_details">';
        echo '<tbody>';
        echo '<tr><th>Método de pagamento:</th><td>Dinheiro</td></tr>';
        echo '<tr><th>Valor disponível:</th><td>' . esc_html($valor_disponivel) . '</td></tr>';
        
        if ($troco > 0) {
            echo '<tr><th>Troco necessário:</th><td>R$ ' . number_format($troco, 2, ',', '.') . '</td></tr>';
        } elseif ($troco == 0) {
            echo '<tr><th>Observação:</th><td>Valor exato - não há troco</td></tr>';
        }
        
        if (!empty($observacoes)) {
            echo '<tr><th>Observações:</th><td>' . esc_html($observacoes) . '</td></tr>';
        }
        echo '</tbody>';
        echo '</table>';
        echo '</section>';
    }
}

// // Função de debug melhorada (remover após resolver)
// add_action('wp_footer', 'debug_payment_methods_detailed');
// function debug_payment_methods_detailed() {
//     if (is_checkout() && current_user_can('administrator')) {
//         $chosen_methods = WC()->session ? WC()->session->get('chosen_shipping_methods') : array();
//         $available_gateways = WC()->payment_gateways->get_available_payment_gateways();
//         $dinheiro_gateway = isset($available_gateways['pagamento_dinheiro']) ? $available_gateways['pagamento_dinheiro'] : null;
//         $configured_methods = $dinheiro_gateway ? $dinheiro_gateway->enable_for_methods : array();
        
//         echo '<div id="payment-debug" style="position:fixed; top:50px; right:10px; background:white; border:1px solid #ccc; padding:10px; max-width:350px; z-index:9999; font-size:12px;">';
//         echo '<div id="payment-debug" style="position:fixed; top:50px; right:10px; background:white; border:1px solid #ccc; padding:10px; max-width:350px; z-index:9999; font-size:12px;">';
//         echo '<strong>Debug Pagamento Dinheiro:</strong><br>';
//         echo '<strong>Métodos escolhidos:</strong><br>' . implode('<br>', $chosen_methods) . '<br><br>';
//         echo '<strong>Métodos configurados:</strong><br>' . implode('<br>', $configured_methods) . '<br><br>';
//         echo '<strong>Gateway disponível:</strong> ' . ($dinheiro_gateway ? 'SIM' : 'NÃO') . '<br>';
//         if ($dinheiro_gateway) {
//             echo '<strong>Gateway ativo:</strong> ' . ($dinheiro_gateway->enabled === 'yes' ? 'SIM' : 'NÃO') . '<br>';
//             echo '<strong>is_available():</strong> ' . ($dinheiro_gateway->is_available() ? 'SIM' : 'NÃO') . '<br>';
//         }
//         echo '</div>';
//     }
// }
