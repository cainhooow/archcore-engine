<?php

/**
 * Plugin Name: SideCart MundoM
 * Description: Plugin para criar um carrinho flutuante e personalizado
 * Version: 1.7.1
 * Author: Cainhooow
 * Requires Plugins: modal-api, woocommerce
 * Text Domain: sidecart-mundom
 */

if (!defined('ABSPATH')) {
    exit;
}

define('M_SIDECART_PLUGIN_VERSION', '1.7.1');

require __DIR__ . '/includes/dock.php';

class SideCartMundoM
{
    public function __construct()
    {
        add_action('init', array($this, 'lock_cart_session'), -1);
        add_action('wp_ajax_mundom_cart_session', array($this, 'cart_session'));
        add_action('wp_ajax_nopriv_mundom_cart_session', array($this, 'cart_session'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_body_open', array($this, 'render_cart_menu'));

        add_action('wp_ajax_mundom_update_cart_item', array($this, 'update_cart_item'));
        add_action('wp_ajax_nopriv_mundom_update_cart_item', array($this, 'update_cart_item'));
        add_action('wp_ajax_mundom_remove_cart_item', array($this, 'remove_cart_item'));
        add_action('wp_ajax_nopriv_mundom_remove_cart_item', array($this, 'remove_cart_item'));
        add_action('wp_ajax_mundom_get_cart_data', array($this, 'get_cart_data'));
        add_action('wp_ajax_nopriv_mundom_get_cart_data', array($this, 'get_cart_data'));

        add_action('wp_ajax_animated_add_to_cart', array($this, 'ajax_add_to_cart'));
        add_action('wp_ajax_nopriv_animated_add_to_cart', array($this, 'ajax_add_to_cart'));

        add_action('woocommerce_after_add_to_cart_quantity', array($this, 'render_qty_manage_buttons'));
        add_filter('woocommerce_add_to_cart_fragments', array($this, 'cart_fragments'));

        add_filter('woocommerce_quantity_input_args', array($this, 'modify_quantity_field'), 10, 2);
        add_action('woocommerce_before_add_to_cart_quantity', array($this, 'hide_quantity_wrapper_start'));
        add_action('woocommerce_after_add_to_cart_quantity', array($this, 'hide_quantity_wrapper_end'), 999);

        add_action('template_redirect', array($this, 'setup_custom_button'));
    }

    public function setup_custom_button()
    {
        if (is_product()) {
            wp_enqueue_style('bac-styles', plugin_dir_url(__FILE__) . 'assets/css/bac.css', array(), M_SIDECART_PLUGIN_VERSION);
            wp_enqueue_script('bac-script', plugin_dir_url(__FILE__) . 'assets/js/bac-script.js', array('jquery', 'sidecart-mundom-js'), M_SIDECART_PLUGIN_VERSION, true);

            wp_localize_script('bac-script', 'animatedCartButton', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => ''
            ));

            add_action('woocommerce_after_add_to_cart_button', array($this, 'custom_add_to_cart_button'));
            add_action('woocommerce_after_add_to_cart_button', array($this, 'hide_default_button_css'), 20);
        }
    }

    public function modify_quantity_field($args, $product)
    {
        if (!$product) {
            return $args;
        }

        if ($this->should_hide_quantity($product)) {
            $args['min_value'] = 1;
            $args['max_value'] = 1;
            $args['input_value'] = 1;
        }

        return $args;
    }

    public function hide_quantity_wrapper_start()
    {
        global $product;

        if (!$product) {
            return;
        }

        if ($this->should_hide_quantity($product)) {
            echo '<div class="mundom-hide-quantity" style="display: none !important;">';
        }
    }

    public function hide_quantity_wrapper_end()
    {
        global $product;

        if (!$product) {
            return;
        }

        if ($this->should_hide_quantity($product)) {
            echo '</div>';
        }
    }

    private function should_hide_quantity($product)
    {
        $stock_quantity = $product->get_stock_quantity();
        return $product->is_sold_individually() || (!$product->backorders_allowed() && $stock_quantity !== null && $stock_quantity < 2);
    }

    public function enqueue_scripts()
    {
        if (!class_exists('WooCommerce')) {
            return;
        }

        wp_enqueue_style('sidecart-mundom-css', plugin_dir_url(__FILE__) . 'assets/css/style.css', array(), M_SIDECART_PLUGIN_VERSION);

        wp_register_script('sidecart-mundom-js', plugin_dir_url(__FILE__) . 'assets/js/cart.js', array('jquery'), M_SIDECART_PLUGIN_VERSION, array(
            'in_footer' => true,
            'strategy' => 'defer'
        ));

        wp_register_script('qty-manage-mundom-js', plugin_dir_url(__FILE__) . 'assets/js/qty-manage.js', array('jquery'), M_SIDECART_PLUGIN_VERSION, array(
            'in_footer' => true,
            'strategy' => 'defer'
        ));

        wp_enqueue_script('sidecart-mundom-js');
        if (is_product()) {
            wp_enqueue_script('qty-manage-mundom-js');
        }

        wp_localize_script('sidecart-mundom-js', 'mundom_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => '',
            'cart_count' => WC()->cart ? WC()->cart->get_cart_contents_count() : 0,
            'cart_url' => wc_get_cart_url(),
            'checkout_url' => wc_get_checkout_url(),
            'shop_url' => wc_get_page_permalink('shop')
        ));
    }

    public function hide_default_button_css()
    {
        global $product;
        if (!$product || !$product->is_purchasable() || !$product->is_type(array('simple', 'variable'))) {
            return;
        }
        echo '<style>
            .single_add_to_cart_button,
            button.single_add_to_cart_button,
            .woocommerce div.product form.cart .single_add_to_cart_button,
            .woocommerce #content div.product form.cart .single_add_to_cart_button,
            form.cart button.single_add_to_cart_button {
                display: none !important;
                visibility: hidden !important;
                opacity: 0 !important;
                pointer-events: none !important;
            }
            .animated-cart-button-wrapper {
                display: block !important;
            }
            .mundom-hide-quantity {
                display: none !important;
            }
        </style>';
    }

    public function custom_add_to_cart_button()
    {
        global $product;

        if (!$product || !$product->is_purchasable() || !$product->is_type(array('simple', 'variable'))) {
            return;
        }

        $is_variable = $product->is_type('variable');
        $disabled_class = $is_variable ? 'disabled' : '';

?>
        <div class="animated-cart-button-wrapper">
            <button type="button"
                class="animated-add-to-cart-button <?php echo $disabled_class; ?>"
                data-product-id="<?php echo esc_attr($product->get_id()); ?>"
                data-product-type="<?php echo esc_attr($product->get_type()); ?>"
                data-quantity="1"
                <?php echo $is_variable ? 'disabled' : ''; ?>>
                <span class="button-icon">
                    <svg class="cart-icon" viewBox="0 0 24 24" width="24" height="24">
                        <path d="M7 18c-1.1 0-1.99.9-1.99 2S5.9 22 7 22s2-.9 2-2-.9-2-2-2zM1 2v2h2l3.6 7.59-1.35 2.45c-.16.28-.25.61-.25.96 0 1.1.9 2 2 2h12v-2H7.42c-.14 0-.25-.11-.25-.25l.03-.12.9-1.63h7.45c.75 0 1.41-.41 1.75-1.03l3.58-6.49c.08-.14.12-.31.12-.48 0-.55-.45-1-1-1H5.21l-.94-2H1zm16 16c-1.1 0-1.99.9-1.99 2s.89 2 1.99 2 2-.9 2-2-.9-2-2-2z" />
                    </svg>
                    <svg class="product-icon" viewBox="0 0 24 24" width="16" height="16">
                        <rect x="4" y="4" width="16" height="16" rx="2" />
                    </svg>
                </span>
                <span class="button-text">Adicionar ao Carrinho</span>
                <span class="loading-spinner"></span>
            </button>
            <div class="cart-feedback"></div>
        </div>
<?php
    }

    public function render_qty_manage_buttons()
    {
        global $product;

        if (!$product) {
            return;
        }

        if ($this->should_hide_quantity($product)) {
            return;
        }

        require __DIR__ . '/ui/qty-buttons.php';
    }

    public function render_cart_menu()
    {
        if (!class_exists('WooCommerce')) {
            return;
        }
        require_once __DIR__ . '/ui/cart-menu.php';
    }

    /** Lock before WooCommerce loads session/cart; release only after its shutdown save. */
    public function lock_cart_session()
    {
        $action = $_REQUEST['action'] ?? '';
        $wc_ajax = $_GET['wc-ajax'] ?? '';
        $path = wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $cart_page = in_array($path, array(wp_parse_url(wc_get_cart_url(), PHP_URL_PATH), wp_parse_url(wc_get_checkout_url(), PHP_URL_PATH)), true);
        $actions = array('mundom_cart_session', 'mundom_get_cart_data', 'mundom_update_cart_item', 'mundom_remove_cart_item', 'animated_add_to_cart', 'add_product_show_modal', 'add_to_cart_from_modal');
        if (!in_array($action, $actions, true) && !(is_string($wc_ajax) && $wc_ajax !== '') && !isset($_POST['woocommerce-cart-nonce']) && !isset($_REQUEST['add-to-cart']) && !$cart_page) {
            return;
        }
        if (!class_exists('WC_Session_Handler')) {
            return;
        }
        $handler = new WC_Session_Handler();
        $cookie = $handler->get_session_cookie();
        $owner = get_current_user_id() ?: ($cookie[0] ?? '');
        if (!$owner) {
            return; // First guest read establishes a native session; mutations still require its nonce.
        }
        global $wpdb;
        $name = 'mundom_cart_' . substr(hash('sha256', get_current_blog_id() . ':' . $owner), 0, 48);
        if ('1' !== (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $name))) {
            wp_send_json_error(array('message' => 'Carrinho ocupado. Tente novamente.'), 409);
        }
        register_shutdown_function(static function () use ($wpdb, $name) {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        });
    }

    private function validate_request($fields, $nonce = true)
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || array_diff(array_keys($_POST), array_merge(array('action', 'nonce'), $fields))) {
            throw new InvalidArgumentException();
        }
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin && wp_parse_url($origin, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
            throw new InvalidArgumentException();
        }
        $this->ensure_cart();
        if ($nonce && (!is_string($_POST['nonce'] ?? null) || !wp_verify_nonce(wp_unslash($_POST['nonce']), 'woocommerce_mundom_cart'))) {
            throw new InvalidArgumentException();
        }
    }

    private function integer_parameter($name, $max, $default = null)
    {
        $value = $_POST[$name] ?? $default;
        if (!is_string($value) || !preg_match('/^(0|[1-9][0-9]{0,9})$/D', $value) || (float) $value > $max) {
            throw new InvalidArgumentException();
        }
        return (int) $value;
    }

    public function cart_session()
    {
        $this->serve_cart('session');
    }

    public function ajax_add_to_cart()
    {
        $this->serve_cart('add');
    }

    public function update_cart_item()
    {
        $this->serve_cart('update');
    }

    public function remove_cart_item()
    {
        $this->serve_cart('remove');
    }

    public function get_cart_data()
    {
        $this->serve_cart('read');
    }

    /** One response path: native validation, totals and fragments complete before success. */
    private function serve_cart($operation)
    {
        $level = ob_get_level();
        $snapshot = null;
        $notices = null;
        $status = 400;
        $message = 'Dados inválidos ou sessão expirada. Recarregue a página.';
        ob_start();
        try {
            $fields = array();
            $mutating = in_array($operation, array('add', 'update', 'remove'), true);
            if ($mutating) {
                $fields = array('request_id', 'cart_hash', 'cart_revision');
                $fields = array_merge($fields, $operation === 'add' ? array('product_id', 'variation_id', 'variation', 'quantity') : array('cart_item_key'));
                if ($operation === 'update') {
                    $fields[] = 'quantity';
                }
            }
            $this->validate_request($fields, $operation !== 'session');
            if ($operation === 'session') {
                WC()->session->set_customer_session_cookie(true);
            }
            if ($mutating) {
                $request_id = $_POST['request_id'] ?? '';
                $hash = $_POST['cart_hash'] ?? null;
                if (!is_string($request_id) || !preg_match('/^[a-f0-9]{32}$/D', $request_id) || !is_string($hash) || ($hash !== '' && !preg_match('/^[a-f0-9]{32}$/D', $hash))) {
                    throw new InvalidArgumentException();
                }
                $revision = $this->integer_parameter('cart_revision', PHP_INT_MAX);
                $requests = (array) WC()->session->get('mundom_cart_requests', array());
                if ($revision !== (int) WC()->session->get('mundom_cart_revision', 0) || isset($requests[$request_id]) || !hash_equals(WC()->cart->get_cart_hash(), $hash)) {
                    $status = 409;
                    $message = 'O carrinho mudou. Atualize-o antes de tentar novamente.';
                    throw new InvalidArgumentException();
                }
                $snapshot = clone WC()->cart;
                $notices = WC()->session->get('wc_notices');
                $message = 'Produto ou quantidade indisponível. Confira o carrinho.';
                if ($operation === 'add') {
                    $id = $this->integer_parameter('product_id', PHP_INT_MAX);
                    $quantity = $this->integer_parameter('quantity', 9999);
                    $variation_id = $this->integer_parameter('variation_id', PHP_INT_MAX, '0');
                    $variation = $_POST['variation'] ?? array();
                    $parent = wc_get_product($id);
                    if (!$id || !$quantity || !$parent || !$parent->is_type(array('simple', 'variable')) || !is_array($variation) || count($variation) > 50) {
                        throw new InvalidArgumentException();
                    }
                    foreach ($variation as $key => $value) {
                        if (!is_string($key) || !preg_match('/^attribute_[a-z0-9_%-]+$/D', $key) || !is_string($value) || strlen($value) > 200) {
                            throw new InvalidArgumentException();
                        }
                    }
                    $allowed_attributes = array();
                    foreach ($parent->get_attributes() as $attribute) {
                        if ($attribute->get_variation()) {
                            $allowed_attributes[] = 'attribute_' . sanitize_title($attribute->get_name());
                        }
                    }
                    if (array_diff(array_keys($variation), $allowed_attributes)) {
                        throw new InvalidArgumentException();
                    }
                    $variation = wc_clean(wp_unslash($variation));
                    $product = $variation_id ? wc_get_product($variation_id) : $parent;
                    if (($parent->is_type('variable') && (!$product || !$product->is_type('variation') || $product->get_parent_id() !== $id)) || ($parent->is_type('simple') && ($variation_id || $variation))) {
                        throw new InvalidArgumentException();
                    }
                    $this->validate_product_quantity($product, $quantity);
                    if (!apply_filters('woocommerce_add_to_cart_validation', true, $id, $quantity, $variation_id, $variation) || !WC()->cart->add_to_cart($id, $quantity, $variation_id, $variation)) {
                        throw new InvalidArgumentException();
                    }
                } else {
                    $key = $_POST['cart_item_key'] ?? '';
                    if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/D', $key)) {
                        throw new InvalidArgumentException();
                    }
                    $item = WC()->cart->get_cart_item($key);
                    if (!$item) {
                        throw new InvalidArgumentException(); // Only keys in this native session are usable.
                    }
                    if ($operation === 'update') {
                        $quantity = $this->integer_parameter('quantity', 9999);
                        $this->validate_product_quantity($item['data'], $quantity, $item['quantity']);
                        if (!apply_filters('woocommerce_update_cart_validation', true, $key, $item, $quantity) || !WC()->cart->set_quantity($key, $quantity, false)) {
                            throw new InvalidArgumentException();
                        }
                    } elseif (!WC()->cart->remove_cart_item($key)) {
                        throw new InvalidArgumentException();
                    }
                }
                if ($operation !== 'remove' && is_wp_error(WC()->cart->check_cart_item_stock())) {
                    throw new InvalidArgumentException();
                }
                WC()->cart->calculate_totals();
            }
            $data = $this->get_cart_data_array();
            if ($mutating) {
                ob_start();
                woocommerce_mini_cart();
                $mini_cart = ob_get_clean();
                $data['fragments'] = apply_filters('woocommerce_add_to_cart_fragments', array('div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>'));
                $data['cart_count'] = $data['count'];
                $data['message'] = 'Carrinho atualizado!';
                $data['cart_revision'] = $revision + 1;
                WC()->session->set('mundom_cart_revision', $revision + 1);
                $requests[$request_id] = time();
                WC()->session->set('mundom_cart_requests', array_slice($requests, -20, null, true));
            }
            $success = true;
        } catch (Throwable $error) {
            if ($snapshot) {
                WC()->cart->set_cart_contents($snapshot->get_cart());
                WC()->cart->set_removed_cart_contents($snapshot->get_removed_cart_contents());
                WC()->cart->set_applied_coupons($snapshot->get_applied_coupons());
                WC()->cart->set_totals($snapshot->get_totals());
                WC()->cart->set_coupon_discount_totals($snapshot->get_coupon_discount_totals());
                WC()->cart->set_coupon_discount_tax_totals($snapshot->get_coupon_discount_tax_totals());
                $session = new WC_Cart_Session(WC()->cart);
                $session->set_session();
                $session->persistent_cart_update();
            }
            if (!($error instanceof InvalidArgumentException)) {
                $status = 500;
                $message = 'Não foi possível atualizar o carrinho. Tente novamente.';
                wc_get_logger()->error('Cart operation failed: ' . get_class($error), array('source' => 'mundom-cart'));
            }
            $data = array('message' => $message);
            $success = false;
        } finally {
            if ($snapshot) {
                WC()->session->set('wc_notices', $notices);
            }
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
        if ($success) {
            wp_send_json_success($data);
        }
        wp_send_json_error($data, $status);
    }

    private function validate_product_quantity($product, $quantity, $replaced = 0)
    {
        if (!$product || !$quantity || !$product->is_purchasable() || !$product->is_in_stock() || ($product->is_sold_individually() && $quantity !== 1)) {
            throw new InvalidArgumentException();
        }
        $max = $product->get_max_purchase_quantity();
        $min = $product->get_min_purchase_quantity();
        $quantities = WC()->cart->get_cart_item_quantities();
        $aggregate = ($quantities[$product->get_stock_managed_by_id()] ?? 0) - $replaced + $quantity;
        if ($aggregate > 9999 || ($product->is_sold_individually() && $aggregate > 1) || $quantity < $min || ($max >= 0 && $quantity > $max) || !$product->has_enough_stock($aggregate)) {
            throw new InvalidArgumentException();
        }
    }

    private function ensure_cart()
    {
        if (!class_exists('WooCommerce') || !function_exists('WC')) {
            throw new RuntimeException('Cart unavailable');
        }
        if (!WC()->cart && function_exists('wc_load_cart')) {
            wc_load_cart();
        }
        if (!WC()->cart || !WC()->session) {
            throw new RuntimeException('Cart unavailable');
        }
    }

    private function get_cart_data_array()
    {
        $cart_items = array();
        $cart_total = 0;
        $cart_count = 0;

        if (WC()->cart && !WC()->cart->is_empty()) {
            foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
                $product = $cart_item['data'];
                $product_id = $cart_item['product_id'];
                $quantity = $cart_item['quantity'];
                $stock_quantity = $product->get_stock_quantity();
                $max_quantity = $product->get_max_purchase_quantity();

                $cart_items[] = array(
                    'key' => $cart_item_key,
                    'product_id' => $product_id,
                    'name' => $product->get_name(),
                    'price' => wp_kses_post(wc_price(wc_get_price_to_display($product))),
                    'quantity' => $quantity,
                    'line_total' => $cart_item['line_total'],
                    'image' => wp_get_attachment_image_src($product->get_image_id(), 'thumbnail')[0] ?? '',
                    'permalink' => $product->get_permalink(),
                    'stock_quantity' => $stock_quantity,
                    'max_quantity' => $max_quantity >= 0 ? min(9999, $max_quantity) : 9999
                );

                $cart_count += $quantity;
            }
            $cart_total = WC()->cart->get_total('edit');
        }

        return array(
            'nonce' => wp_create_nonce('woocommerce_mundom_cart'),
            'cart_hash' => WC()->cart->get_cart_hash(),
            'cart_revision' => (int) WC()->session->get('mundom_cart_revision', 0),
            'items' => $cart_items,
            'total' => wc_price($cart_total),
            'count' => $cart_count,
            'is_empty' => !WC()->cart || WC()->cart->is_empty()
        );
    }

    public function cart_fragments($fragments)
    {
        $fragments['#mundom-cart-trigger span.cart-count'] = '<span class="cart-count">' . esc_html(WC()->cart ? WC()->cart->get_cart_contents_count() : 0) . '</span>';
        return $fragments;
    }
}

new SideCartMundoM();
