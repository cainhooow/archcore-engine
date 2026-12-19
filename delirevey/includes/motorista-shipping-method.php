<?php
// ADICIONAR CAMPO BAIRRO NO CHECKOUT
add_filter('woocommerce_checkout_fields', function ($fields) {
    $fields['billing']['billing_neighborhood'] = array(
        'label'       => __('Bairro *'),
        'placeholder' => __('Digite seu bairro'),
        'required'    => true,
        'class'       => array('form-row-wide'),
        'clear'       => true,
        'priority'    => 65,
        'type'        => 'text'
    );

    $fields['shipping']['shipping_neighborhood'] = array(
        'label'       => __('Bairro'),
        'placeholder' => __('Digite seu bairro'),
        'required'    => false,
        'class'       => array('form-row-wide'),
        'clear'       => true,
        'priority'    => 65,
        'type'        => 'text'
    );

    return $fields;
});

add_action('woocommerce_checkout_create_order', function ($order, $data) {
    if (isset($data['billing_neighborhood'])) {
        $order->update_meta_data('_billing_neighborhood', delirevey_address_text($data['billing_neighborhood']));
    }
    if (isset($data['shipping_neighborhood'])) {
        $order->update_meta_data('_shipping_neighborhood', delirevey_address_text($data['shipping_neighborhood']));
    }
}, 10, 2);

// FORÇAR RECÁLCULO QUANDO BAIRRO MUDAR
add_action('wp_footer', function () {
    if (is_checkout()) {
?>
        <script type="text/javascript">
            jQuery(document).ready(function($) {
                $(document.body).on('change', 'input[name="billing_neighborhood"], input[name="shipping_neighborhood"]', function() {
                    $('body').trigger('update_checkout');
                });
            });
        </script>
<?php
    }
});

if (! class_exists('WC_Motorista_Shipping_Method')) {

    class WC_Motorista_Shipping_Method extends WC_Shipping_Method
    {

        public function __construct($instance_id = 0)
        {
            $this->id                 = 'motorista';
            $this->instance_id        = absint($instance_id);
            $this->method_title       = __('Entrega Delivery', 'delirivey');
            $this->method_description = __('Entrega via Delivery por regiões/CEP.', 'delirivey');
            $this->supports           = ['shipping-zones', 'instance-settings'];
            $this->enabled            = "yes";
            $this->title              = "Entrega Delivery";

            $this->init();
        }

        function init()
        {
            $this->init_form_fields();
            $this->init_settings();
            add_action('woocommerce_update_options_shipping_' . $this->id, [$this, 'process_admin_options']);
        }

        /**
         * Debug function
         */
        private function debug_log($message, $data = null)
        {
            if (defined('DELIREVEY_DEBUG') && DELIREVEY_DEBUG) {
                error_log('MOTORISTA_SHIPPING: ' . $message . ($data ? ' | Data: ' . print_r($data, true) : ''));
            }
        }

        /**
         * Verifica se existe cupom ativo que oferece frete grátis
         */
        private function has_free_shipping_coupon()
        {
            // Verifica se a opção de aceitar cupons está habilitada
            $accept_coupons = $this->get_option('accept_free_shipping_coupons', 'no');

            if ($accept_coupons !== 'yes') {
                $this->debug_log('Cupons de frete grátis desabilitados na configuração');
                return false;
            }

            // Verifica se há cupons aplicados no carrinho
            if (!WC()->cart || WC()->cart->is_empty()) {
                return false;
            }

            $applied_coupons = WC()->cart->get_applied_coupons();

            if (empty($applied_coupons)) {
                $this->debug_log('Nenhum cupom aplicado no carrinho');
                return false;
            }

            $this->debug_log('Cupons aplicados', $applied_coupons);

            // Verifica cada cupom aplicado
            foreach ($applied_coupons as $coupon_code) {
                $coupon = new WC_Coupon($coupon_code);

                // Verifica se o cupom é válido
                if (!$coupon->is_valid()) {
                    continue;
                }

                $this->debug_log("Verificando cupom: {$coupon_code}");
                $this->debug_log("Cupom oferece frete grátis: " . ($coupon->get_free_shipping() ? 'SIM' : 'NÃO'));

                // Verifica se o cupom oferece frete grátis
                if ($coupon->get_free_shipping()) {

                    // Verifica se o cupom tem valor mínimo e se foi atingido
                    $minimum_amount = $coupon->get_minimum_amount();

                    if ($minimum_amount > 0) {
                        $cart_total = WC()->cart->get_subtotal();

                        $this->debug_log("Valor mínimo do cupom: {$minimum_amount}");
                        $this->debug_log("Total do carrinho: {$cart_total}");

                        if ($cart_total < $minimum_amount) {
                            $this->debug_log("Valor mínimo não atingido para cupom {$coupon_code}");
                            continue;
                        }
                    }

                    // Verifica se o cupom tem restrições de produto
                    $product_ids = $coupon->get_product_ids();
                    $excluded_product_ids = $coupon->get_excluded_product_ids();
                    $product_categories = $coupon->get_product_categories();
                    $excluded_product_categories = $coupon->get_excluded_product_categories();

                    // Se tem restrições de produtos/categorias, verifica se são aplicáveis
                    if (
                        !empty($product_ids) || !empty($excluded_product_ids) ||
                        !empty($product_categories) || !empty($excluded_product_categories)
                    ) {

                        $valid_for_cart = true;

                        foreach (WC()->cart->get_cart() as $cart_item) {
                            $product_id = $cart_item['product_id'];
                            $product = wc_get_product($product_id);

                            // Verifica produtos específicos
                            if (!empty($product_ids) && !in_array($product_id, $product_ids)) {
                                $valid_for_cart = false;
                                break;
                            }

                            // Verifica produtos excluídos
                            if (!empty($excluded_product_ids) && in_array($product_id, $excluded_product_ids)) {
                                $valid_for_cart = false;
                                break;
                            }

                            // Verifica categorias (implementação básica)
                            if (!empty($product_categories)) {
                                $product_cats = wp_get_post_terms($product_id, 'product_cat', array('fields' => 'ids'));
                                if (empty(array_intersect($product_categories, $product_cats))) {
                                    $valid_for_cart = false;
                                    break;
                                }
                            }
                        }

                        if (!$valid_for_cart) {
                            $this->debug_log("Cupom {$coupon_code} não é válido para produtos no carrinho");
                            continue;
                        }
                    }

                    $this->debug_log("✅ Cupom {$coupon_code} oferece frete grátis válido!");
                    return true;
                }
            }

            $this->debug_log("❌ Nenhum cupom válido para frete grátis encontrado");
            return false;
        }

        public function calculate_shipping($package = [])
        {
            if (!delirevey_postcode($package['destination']['postcode'] ?? '') ||
                !in_array(strtoupper(delirevey_address_text($package['destination']['country'] ?? 'BR')), ['', 'BR'], true)) {
                return;
            }

            $this->debug_log('=== INICIANDO CÁLCULO DE FRETE ===');
            $this->debug_log('Package destination completo', $package['destination']);

            $bairro = $this->get_neighborhood_from_package($package);
            $rules = delirevey_rules();
            // Eligibility first: a coupon changes the price, never the coverage.
            $result = delirevey_resolve($rules, $package['destination']['postcode'], $bairro);
            if ($result['status'] !== 'ok') {
                $this->debug_log('Sem entrega local: ' . $result['status']);
                return;
            }

            $rule_id = $result['rule'];
            $type = $rules[$rule_id]['bairros'] ? 'bairro' : 'zona';
            $local = $type === 'bairro' ? $bairro : delirevey_address_text($package['destination']['city'] ?? '');
            $free = $this->has_free_shipping_coupon();
            $label = ($free ? 'Entrega local grátis' : 'Entrega local') . ($local !== '' ? ' · ' . $local : '');

            $drivers = [];
            foreach ((array) get_post_meta($rule_id, '_motoristas_responsaveis', true) as $driver_id) {
                $driver = $driver_id ? get_post($driver_id) : null;
                if ($driver && in_array((string) get_post_meta($driver_id, '_status_motorista', true), ['', 'ativo'], true)) {
                    $drivers[] = $driver->post_title;
                }
            }

            $this->add_rate([
                'id'        => $free ? $this->id . '_free_shipping' : $this->id . '_' . $type . '_' . $rule_id,
                'label'     => $label,
                'cost'      => $free ? 0 : $rules[$rule_id]['price'],
                'meta_data' => ['tipo' => $free ? 'free_shipping' : $type, 'local' => $local, 'regra_id' => $rule_id, 'motoristas' => $drivers],
            ]);
        }

        private function get_neighborhood_from_package($package)
        {
            return delirevey_package_neighborhood($package['destination'] ?? []);
        }

        /**
         * Configurações do método
         */
        public function init_form_fields()
        {
            $this->form_fields = array(
                'enabled' => array(
                    'title' => __('Ativar/Desativar'),
                    'type' => 'checkbox',
                    'description' => __('Ativar este método de entrega'),
                    'default' => 'yes'
                ),
                'title' => array(
                    'title' => __('Título do Método'),
                    'type' => 'text',
                    'description' => __('Título que o usuário vê durante o checkout.'),
                    'default' => __('Entrega Delivery'),
                    'desc_tip' => true
                ),
                'accept_free_shipping_coupons' => array(
                    'title' => __('Aceitar Cupons de Frete Grátis'),
                    'type' => 'checkbox',
                    'description' => __('Quando habilitado, cupons de desconto que oferecem frete grátis serão aplicados também para este método de entrega.'),
                    'default' => 'yes',
                    'desc_tip' => true
                ),
                'estimated_time' => array(
                    'title' => __('Tempo estimado de entrega.'),
                    'description' => __('Ex: De 20 a 30 minutos'),
                    'default' => 'De 40 a 120 minutos',
                    'type' => 'text',
                    'desc_tip' => true
                )
            );
        }
    }
}
