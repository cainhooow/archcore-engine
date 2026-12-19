<?php
/**
 * Plugin Name: MundoM Algoritmo de sugestão de produtos
 * Description: Exibe modal com produtos que combinam após adicionar ao carrinho
 * Version: 1.1.1
 * Author: Cainhooow
 * Requires Plugins: modal-api, woocommerce
 * License: MIT
 * Text Domain: mundom-upsell-modal
 */

if (!defined('ABSPATH')) {
    exit;
}

class WooCommerce_Upsell_Modal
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
        // Verificar se WooCommerce e Modal API estão ativos
        add_action('plugins_loaded', [$this, 'check_dependencies']);

        // Enqueue scripts
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);

        // AJAX para adicionar produto principal e abrir modal
        add_action('wp_ajax_add_product_show_modal', [$this, 'ajax_add_product_show_modal']);
        add_action('wp_ajax_nopriv_add_product_show_modal', [$this, 'ajax_add_product_show_modal']);

        // AJAX para buscar produtos que combinam
        add_action('wp_ajax_get_matching_products', [$this, 'ajax_get_matching_products']);
        add_action('wp_ajax_nopriv_get_matching_products', [$this, 'ajax_get_matching_products']);

        // AJAX para adicionar produto ao carrinho via modal
        add_action('wp_ajax_add_to_cart_from_modal', [$this, 'ajax_add_to_cart']);
        add_action('wp_ajax_nopriv_add_to_cart_from_modal', [$this, 'ajax_add_to_cart']);
    }

    public function check_dependencies()
    {
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', function () {
                echo '<div class="error"><p><strong>WooCommerce Upsell Modal</strong> requer o WooCommerce ativo.</p></div>';
            });
            return;
        }

        if (!class_exists('Modal_API')) {
            add_action('admin_notices', function () {
                echo '<div class="error"><p><strong>WooCommerce Upsell Modal</strong> requer o plugin Modal API ativo.</p></div>';
            });
            return;
        }
    }

    public function enqueue_assets()
    {
        if (!is_product()) {
            return;
        }

        wp_enqueue_style(
            'woo-upsell-modal-styles',
            plugin_dir_url(__FILE__) . 'assets/css/upsell-modal.css',
            ['modal-api-styles'],
            '1.1.1'
        );

        wp_enqueue_script(
            'woo-upsell-modal-script',
            plugin_dir_url(__FILE__) . 'assets/js/upsell-modal.js',
            ['jquery', 'modal-api-script'],
            '1.1.1-ups01-mod01',
            ['strategy' => 'defer', 'in_footer' => true]
        );

        wp_localize_script('woo-upsell-modal-script', 'wooUpsellModal', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('woo_upsell_modal_nonce'),
            'cart_url' => wc_get_cart_url(),
            'i18n' => [
                'title' => __('Produtos que combinam', 'woo-upsell-modal'),
                'subtitle' => __('Clientes que compraram este produto também levaram:', 'woo-upsell-modal'),
                'add_to_cart' => __('Adicionar ao carrinho', 'woo-upsell-modal'),
                'added' => __('✓ Adicionado', 'woo-upsell-modal'),
                'continue' => __('Continuar comprando', 'woo-upsell-modal'),
                'view_cart' => __('Ver carrinho', 'woo-upsell-modal'),
                'loading' => __('Carregando produtos...', 'woo-upsell-modal'),
                'error' => __('Erro ao carregar produtos', 'woo-upsell-modal')
            ]
        ]);
    }

    /**
     * AJAX: Adicionar produto principal ao carrinho e retornar dados para modal
     */
    public function ajax_add_product_show_modal()
    {
        check_ajax_referer('woo_upsell_modal_nonce', 'nonce');

        $product_id = isset($_POST['product_id']) && is_scalar($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        $quantity = isset($_POST['quantity']) && is_scalar($_POST['quantity']) ? absint($_POST['quantity']) : 1;
        $variation_id = isset($_POST['variation_id']) && is_scalar($_POST['variation_id']) ? absint($_POST['variation_id']) : 0;
        $variation = isset($_POST['variation']) && is_array($_POST['variation']) ? wp_unslash($_POST['variation']) : [];

        if (!$product_id || !$quantity || !function_exists('WC') || !WC()->cart) {
            wp_send_json_error(['message' => 'ID do produto inválido']);
            return;
        }

        // Limpar variation array
        $variation_clean = [];
        foreach ($variation as $key => $value) {
            if (is_string($key) && is_scalar($value) && $value !== '') {
                $variation_clean[sanitize_key($key)] = sanitize_text_field((string) $value);
            }
        }

        // Adicionar ao carrinho
        $buffer_level = ob_get_level();
        try {
            if ($variation_id) {
                $cart_item_key = WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variation_clean);
            } else {
                $cart_item_key = WC()->cart->add_to_cart($product_id, $quantity);
            }

            if (!$cart_item_key) {
                wp_send_json_error(['message' => 'Erro ao adicionar produto ao carrinho']);
                return;
            }

            // Obter fragmentos atualizados do carrinho (igual ao WooCommerce faz)
            ob_start();
            woocommerce_mini_cart();
            $mini_cart = ob_get_clean();
            $data = [
                'fragments' => apply_filters(
                    'woocommerce_add_to_cart_fragments',
                    [
                        'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>',
                    ]
                ),
                'cart_hash' => WC()->cart->get_cart_hash(),
            ];

            wp_send_json($data);
        } catch (Throwable $e) {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
            try {
                // Não registrar mensagem, trace ou dados da requisição.
                wc_get_logger()->error('Falha ao atualizar o carrinho no upsell.', [
                    'source' => 'mundom-upsell',
                    'exception_type' => preg_replace('/@.*$/s', '', get_class($e)),
                    'exception_code' => (int) $e->getCode(),
                    'file' => sanitize_file_name(basename($e->getFile())),
                    'line' => $e->getLine(),
                ]);
            } catch (Throwable $logging_error) {
                // Uma falha no logger não deve expor detalhes ao cliente.
            }
            wp_send_json_error(['message' => 'Não foi possível atualizar o carrinho. Confira os itens antes de tentar novamente.']);
        }
    }

    /**
     * AJAX: Buscar produtos que combinam
     */
    public function ajax_get_matching_products()
    {
        check_ajax_referer('woo_upsell_modal_nonce', 'nonce');

        $product_id = isset($_POST['product_id']) && is_scalar($_POST['product_id']) ? absint($_POST['product_id']) : 0;

        if (!$product_id) {
            wp_send_json_error(['message' => 'ID do produto inválido']);
            return;
        }

        $matching_products = $this->get_matching_products($product_id);

        if (empty($matching_products)) {
            wp_send_json_error(['message' => 'Nenhum produto encontrado']);
            return;
        }

        $products_data = [];

        foreach ($matching_products as $match_product_id) {
            $product = wc_get_product($match_product_id);

            if (!$product || !$product->is_in_stock() || !$product->is_visible()) {
                continue;
            }

            $products_data[] = [
                'id' => $product->get_id(),
                'type' => $product->get_type(),
                'name' => esc_html($product->get_name()),
                'price' => wp_kses_post($product->get_price_html()),
                'image' => esc_url_raw(wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_thumbnail')),
                'url' => esc_url_raw($product->get_permalink()),
                'in_stock' => $product->is_in_stock(),
                'stock_status' => $product->get_stock_status()
            ];
        }

        wp_send_json_success(['products' => $products_data]);
    }

    /**
     * Lógica para encontrar produtos que combinam
     */
    private function get_matching_products($product_id, $limit = 4)
    {
        $product = wc_get_product($product_id);

        if (!$product) {
            return [];
        }

        $matching_products = [];

        // 1. Primeiro tentar pegar produtos upsell definidos manualmente
        $upsell_ids = $product->get_upsell_ids();
        if (!empty($upsell_ids)) {
            $matching_products = array_merge($matching_products, $upsell_ids);
        }

        // 2. Produtos cross-sell
        $crosssell_ids = $product->get_cross_sell_ids();
        if (!empty($crosssell_ids)) {
            $matching_products = array_merge($matching_products, $crosssell_ids);
        }
        $matching_products = $this->filter_matching_products($matching_products, $product_id);

        // 3. Produtos da mesma categoria
        if (count($matching_products) < $limit) {
            $categories = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']);

            if (!empty($categories) && !is_wp_error($categories)) {
                $args = [
                    'post_type' => 'product',
                    'posts_per_page' => $limit - count($matching_products),
                    'fields' => 'ids',
                    'no_found_rows' => true,
                    'suppress_filters' => false,
                    'post__not_in' => array_merge([$product_id], $matching_products),
                    'tax_query' => [
                        [
                            'taxonomy' => 'product_cat',
                            'field' => 'term_id',
                            'terms' => $categories,
                        ],
                    ],
                    'orderby' => 'date',
                    'order' => 'DESC',
                    'meta_query' => [
                        [
                            'key' => '_stock_status',
                            'value' => 'instock'
                        ]
                    ]
                ];

                $category_products = get_posts($args);
                foreach ($category_products as $cat_product_id) {
                    $matching_products[] = (int) $cat_product_id;
                }
                $matching_products = $this->filter_matching_products($matching_products, $product_id);
            }
        }

        // 4. Se ainda não tiver produtos suficientes, pegar produtos relacionados
        if (count($matching_products) < $limit) {
            $related_ids = wc_get_related_products($product_id, $limit);
            $matching_products = array_merge($matching_products, $related_ids);
        }

        // Remover duplicatas e limitar
        return array_slice($this->filter_matching_products($matching_products, $product_id), 0, $limit);
    }

    private function filter_matching_products($ids, $product_id)
    {
        return array_values(array_unique(array_filter($ids, function ($id) use ($product_id) {
            if ((int) $id === (int) $product_id) {
                return false;
            }
            $candidate = wc_get_product($id);
            return $candidate && $candidate->is_visible() && $candidate->is_in_stock();
        })));
    }

    /**
     * AJAX: Adicionar produto ao carrinho via modal
     */
    public function ajax_add_to_cart()
    {
        check_ajax_referer('woo_upsell_modal_nonce', 'nonce');

        $product_id = isset($_POST['product_id']) && is_scalar($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        $quantity = isset($_POST['quantity']) && is_scalar($_POST['quantity']) ? absint($_POST['quantity']) : 1;

        if (!$product_id || !$quantity || !function_exists('WC') || !WC()->cart) {
            wp_send_json_error(['message' => 'ID do produto inválido']);
            return;
        }

        $result = WC()->cart->add_to_cart($product_id, $quantity);

        if ($result) {
            wp_send_json_success([
                'message' => 'Produto adicionado ao carrinho',
                'cart_count' => WC()->cart->get_cart_contents_count()
            ]);
        } else {
            wp_send_json_error(['message' => 'Erro ao adicionar produto ao carrinho']);
        }
    }
}

// Inicializar plugin
WooCommerce_Upsell_Modal::get_instance();
