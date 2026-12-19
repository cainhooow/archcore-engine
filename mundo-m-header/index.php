<?php

/**
 * Plugin Name: Header Intelij Mundo Masculino12
 * Description: Plugin de header avançado com menu mobile, dropdown animado e busca de produtos WooCommerce
 * Version: 1.8.2
 * Author: Cainhooow
 * Requires Plugins: woocommerce
 * Text Domain: advanced-header
 */

if (!defined('ABSPATH')) {
    exit;
}

define('INTELIJ_PLUGIN_VERSION', '1.8.2');

if (!function_exists('write_log')) {

    function write_log($log)
    {
        if (true === WP_DEBUG) {
            if (is_array($log) || is_object($log)) {
                error_log(print_r($log, true));
            } else {
                error_log($log);
            }
        }
    }
}

class AdvancedHeaderPlugin
{
    /** Valores usados enquanto o campo nunca foi salvo; campo salvo vazio desativa o recurso. */
    const TEXT_DEFAULTS = array(
        'announcement_text' => 'Enviamos para todo o Brasil',
        'seo_title' => 'Mundo Masculino 12 | Moda masculina em Registro e Pariquera-Açu',
        'seo_description' => 'Tênis, camisetas, bermudas, calças e acessórios. Lojas em Registro e Pariquera-Açu (SP). Enviamos para todo o Brasil.',
    );

    public static function text_option($key)
    {
        $options = get_option('advanced_header_options', array());
        $value = is_array($options) && isset($options[$key]) ? $options[$key] : self::TEXT_DEFAULTS[$key];
        return is_string($value) ? trim($value) : '';
    }

    public function __construct()
    {
        add_action('init', array($this, 'init'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_head', array($this, 'render_first_paint_styles'), 0);
        add_filter('pre_get_document_title', array($this, 'front_page_title'), 20);
        add_action('wp_head', array($this, 'render_front_page_meta'), 2);
        add_action('wp_head', array($this, 'render_inner_page_meta'), 2);
        add_action('wp_footer', array($this, 'ensure_product_structured_data'), 5);
        add_filter('wp_sitemaps_add_provider', array($this, 'hide_users_sitemap'), 10, 2);
        add_action('wp_enqueue_scripts', array($this, 'use_local_bakbak_font'), 999);
        add_filter('style_loader_tag', array($this, 'remove_remote_bakbak_stylesheet'), 10, 4);
        add_action('admin_menu', array($this, 'admin_menu'));
        add_action('admin_init', array($this, 'admin_init'));
        add_action('wp_ajax_search_products', array($this, 'ajax_search_products'));
        add_action('wp_ajax_nopriv_search_products', array($this, 'ajax_search_products'));
        add_shortcode('advanced_header', array($this, 'render_header'));

        add_action('wp_ajax_mundom_get_header_cart_count', array($this, 'get_header_cart_count'));
        add_action('wp_ajax_nopriv_mundom_get_header_cart_count', array($this, 'get_header_cart_count'));
        add_filter('woocommerce_add_to_cart_fragments', array($this, 'cart_fragments'));
    }

    public function init()
    {
        if (!has_nav_menu('advanced_header_menu')) {
            register_nav_menus(array(
                'advanced_header_menu' => __('Menu do Header Avançado', 'advanced-header')
            ));
        }
    }

    /** Paint the gray canvas before deferred theme styles and dark mode run. */
    public function render_first_paint_styles()
    {
        if (is_admin()) {
            return;
        }
        ?>
        <meta name="theme-color" content="#242525">
        <style id="mundom-first-paint" data-no-optimize="1">
            html,html body{background-color:#242525!important}
            html body{color:#e5e5e5}
            .mm-announcement{position:absolute;width:1px;height:1px;margin:-1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
            @media(max-width:640px){body .banner-header{flex-direction:column}body .mm-announcement{position:static;width:auto;height:auto;margin:0;overflow:visible;clip-path:none;white-space:normal;padding:8px 16px;background:#0b1633!important;color:#fff!important;font-size:14px;font-weight:600;line-height:1.4;text-align:center;overflow-wrap:break-word}}
        </style>
        <?php
    }

    /** Cede lugar a um plugin de SEO, se um dia for instalado. */
    private function manages_seo()
    {
        return !is_admin() && $this->manages_seo_site();
    }

    private function manages_front_seo()
    {
        return $this->manages_seo() && is_front_page();
    }

    /** Texto de busca somente a partir do conteúdo já cadastrado; sem texto, nenhuma descrição é inventada. */
    private static function summary($text)
    {
        $text = wp_strip_all_tags(strip_shortcodes((string) $text), true);
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES, 'UTF-8')));
        return wp_html_excerpt($text, 155, '…');
    }

    /** Produto, categoria/marca/etiqueta de produto e loja. A home segue em render_front_page_meta(). */
    public function render_inner_page_meta()
    {
        if (!$this->manages_seo() || is_front_page() || !function_exists('is_shop')) {
            return;
        }
        $description = '';
        $image = 0;
        $canonical = '';
        $type = 'website';
        if (is_singular('product')) {
            // O canonical de conteúdo individual já é emitido pelo WordPress.
            $product = wc_get_product(get_queried_object_id());
            if (!$product || post_password_required($product->get_id())) {
                return;
            }
            $url = get_permalink($product->get_id());
            $description = self::summary($product->get_short_description() ?: $product->get_description());
            $image = $product->get_image_id();
            $type = 'product';
        } elseif (is_product_taxonomy() || is_shop()) {
            if (is_search()) {
                return;
            }
            if (is_shop()) {
                $url = wc_get_page_permalink('shop');
            } else {
                $term = get_queried_object();
                $url = get_term_link($term);
                if (is_wp_error($url)) {
                    return;
                }
                $description = self::summary($term->description);
                $image = (int) get_term_meta($term->term_id, 'thumbnail_id', true);
            }
            $page = (int) get_query_var('paged');
            if ($page > 1) {
                $url = user_trailingslashit(trailingslashit($url) . 'page/' . $page);
            }
            $canonical = $url;
        } else {
            return;
        }
        if ($canonical) {
            echo '<link rel="canonical" href="' . esc_url($canonical) . '">' . "\n";
        }
        $tags = array('og:type' => $type, 'og:locale' => get_locale(), 'og:site_name' => get_bloginfo('name'), 'og:title' => wp_get_document_title(), 'og:url' => $url);
        if ('' !== $description) {
            echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
            $tags['og:description'] = $description;
        }
        $src = $image ? wp_get_attachment_image_url($image, 'large') : get_site_icon_url(512);
        if ($src) {
            $tags['og:image'] = $src;
        }
        foreach ($tags as $property => $content) {
            echo '<meta property="' . esc_attr($property) . '" content="' . esc_attr($content) . '">' . "\n";
        }
    }

    /**
     * O template de produto do tema não dispara woocommerce_single_product_summary, onde o WooCommerce
     * gera o JSON-LD. Gera pelo próprio WooCommerce, apenas se ainda não existir.
     */
    public function ensure_product_structured_data()
    {
        if (!$this->manages_seo() || !function_exists('is_product') || !is_product() || !isset(WC()->structured_data)) {
            return;
        }
        foreach ((array) WC()->structured_data->get_data() as $entry) {
            if (isset($entry['@type']) && 'Product' === $entry['@type']) {
                return;
            }
        }
        $product = wc_get_product(get_queried_object_id());
        if ($product && !post_password_required($product->get_id())) {
            WC()->structured_data->generate_product_data($product);
        }
    }

    /** O sitemap de usuários publica nomes de login e não ajuda a loja nas buscas. */
    public function hide_users_sitemap($provider, $name)
    {
        return 'users' === $name && $this->manages_seo_site() ? false : $provider;
    }

    private function manages_seo_site()
    {
        return !defined('WPSEO_VERSION') && !defined('RANK_MATH_VERSION') && !defined('AIOSEO_VERSION') && !defined('SEOPRESS_VERSION');
    }

    public function front_page_title($title)
    {
        $custom = $this->manages_front_seo() ? self::text_option('seo_title') : '';
        return '' !== $custom ? $custom : $title;
    }

    public function render_front_page_meta()
    {
        if (!$this->manages_front_seo()) {
            return;
        }
        $title = wp_get_document_title();
        $description = self::text_option('seo_description');
        $tags = array('og:type' => 'website', 'og:locale' => get_locale(), 'og:site_name' => get_bloginfo('name'), 'og:title' => $title, 'og:url' => home_url('/'));
        if ('' !== $description) {
            echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
            $tags['og:description'] = $description;
        }
        $image = get_site_icon_url(512);
        if ($image) {
            $tags['og:image'] = $image;
        }
        foreach ($tags as $property => $content) {
            echo '<meta property="' . esc_attr($property) . '" content="' . esc_attr($content) . '">' . "\n";
        }
    }

    public function enqueue_scripts()
    {
        wp_enqueue_script('jquery');
        wp_enqueue_style('advanced-header-css', plugin_dir_url(__FILE__) . 'assets/style.css', array(), INTELIJ_PLUGIN_VERSION);

        wp_register_script('advanced-header-js', plugin_dir_url(__FILE__) . 'assets/script.js', array('jquery'), INTELIJ_PLUGIN_VERSION, array(
            'in_footer' => true,
            'strategy' => 'defer'
        ));
        wp_enqueue_script('advanced-header-js');
        wp_register_script('advanced-header-sidecard-sync-js', plugin_dir_url(__FILE__) . 'assets/sidecart-sync.js', array('jquery', 'advanced-header-js'), INTELIJ_PLUGIN_VERSION, array(
            'in_footer' => true,
            'strategy' => 'defer'
        ));
        wp_enqueue_script('advanced-header-sidecard-sync-js');

        wp_enqueue_style('remixicon', plugin_dir_url(__FILE__) . 'assets/remixicon/remixicon.min.css', array(), INTELIJ_PLUGIN_VERSION);

        wp_localize_script('advanced-header-js', 'advanced_header_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('advanced_header_nonce')
        ));
        wp_localize_script('advanced-header-sidecard-sync-js', 'advanced_header_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('advanced_header_nonce')
        ));
    }

    /**
     * Elementor requests every possible Bakbak One weight from Google even
     * though the font only provides weight 400. The local Latin subset is
     * declared in style.css, avoiding a render-blocking third-party request.
     */
    public function use_local_bakbak_font()
    {
        wp_dequeue_style('elementor-gf-bakbakone');
        wp_deregister_style('elementor-gf-bakbakone');
    }

    public function remove_remote_bakbak_stylesheet($html, $handle, $href, $media)
    {
        if ('elementor-gf-bakbakone' === $handle) {
            return '';
        }

        return $html;
    }

    public function admin_menu()
    {
        add_options_page(
            'Configurações do Header Avançado',
            'Header Avançado',
            'manage_options',
            'advanced-header-settings',
            array($this, 'admin_page')
        );
    }

    public function admin_init()
    {
        register_setting('advanced_header_settings', 'advanced_header_options', ['type'=>'array','sanitize_callback'=>[$this, 'sanitize_options']]);

        add_settings_section(
            'advanced_header_main',
            'Configurações Principais',
            null,
            'advanced-header-settings'
        );

        add_settings_field(
            'banner_image',
            'Mídia do Banner (1920x300px)',
            array($this, 'banner_image_field'),
            'advanced-header-settings',
            'advanced_header_main'
        );

        add_settings_field(
            'menu_location',
            'Menu WordPress',
            array($this, 'menu_location_field'),
            'advanced-header-settings',
            'advanced_header_main'
        );

        add_settings_field(
            'logo_image',
            'Logo do Header',
            array($this, 'logo_image_field'),
            'advanced-header-settings',
            'advanced_header_main'
        );

        foreach (array(
            'announcement_text' => array('Aviso no celular', 120, 'Texto exibido abaixo do banner em telas de até 640px. Deixe vazio para ocultar.'),
            'seo_title' => array('Título da página inicial (SEO)', 120, 'Deixe vazio para usar o título padrão do WordPress.'),
            'seo_description' => array('Descrição da página inicial (SEO)', 200, 'Deixe vazio para não emitir a descrição.'),
        ) as $key => $field) {
            add_settings_field($key, $field[0], array($this, 'text_field'), 'advanced-header-settings', 'advanced_header_main',
                array('key' => $key, 'max' => $field[1], 'help' => $field[2]));
        }
    }

    public function text_field($args)
    {
        $key = $args['key'];
        printf('<input type="text" class="large-text" maxlength="%d" name="advanced_header_options[%s]" value="%s">',
            (int) $args['max'], esc_attr($key), esc_attr(self::text_option($key)));
        echo '<p class="description">' . esc_html($args['help']) . '</p>';
    }

    public function sanitize_options($input)
    {
        $old = get_option('advanced_header_options', []);
        $old = is_array($old) ? $old : [];
        if (!is_array($input)) return $old;
        $clean = [];
        foreach (['banner_image', 'banner_mobile', 'logo_image'] as $key) {
            $value = $input[$key] ?? ($old[$key] ?? '');
            $clean[$key] = is_string($value) && strlen($value)<=2048 ? esc_url_raw($value, ['http','https']) : '';
        }
        foreach (self::TEXT_DEFAULTS as $key => $default) {
            $value = $input[$key] ?? ($old[$key] ?? $default);
            $clean[$key] = is_string($value) ? mb_substr(sanitize_text_field($value), 0, 200) : $default;
        }
        $id = $input['menu_location'] ?? ($old['menu_location'] ?? '');
        $clean['menu_location'] = is_scalar($id) && ctype_digit((string)$id) && strlen((string)$id)<=10 && wp_get_nav_menu_object((int)$id) ? (int)$id : '';
        return $clean;
    }

    private function require_public_nonce()
    {
        if (!is_string($_POST['nonce'] ?? null) || strlen($_POST['nonce'])>32) wp_send_json_error(['message'=>'Requisição inválida.'],400);
        check_ajax_referer('advanced_header_nonce', 'nonce');
    }

    public function banner_image_field()
    {
        require __DIR__ . '/ui/admin/banner-image-field.php';
    }

    public function menu_location_field()
    {
        require __DIR__ . '/ui/admin/menu-location-field.php';
    }

    public function logo_image_field()
    {
        require __DIR__ . '/ui/admin/logo-image-field.php';
    }

    public function admin_page()
    {
        require __DIR__ . '/ui/admin/admin-page.php';
    }

    public function render_header($atts = array())
    {
        require __DIR__ . '/ui/menu/header.php';
    }

    private function render_desktop_menu($menu_items)
    {
        require __DIR__ . '/ui/menu/desktop-menu.php';
    }

    private function render_mobile_menu($menu_items)
    {
        require __DIR__ . '/ui/menu/mobile-menu.php';
    }

    public function get_header_cart_count()
    {
        $this->require_public_nonce();
        $count = function_exists('WC') && WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0;

        wp_send_json_success(array(
            'count' => $count
        ));
    }

    public function cart_fragments($fragments)
    {
        ob_start();
        $cart_count = function_exists('WC') && WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0;
        $count_class = $cart_count == 0 ? 'mundom-header-cart-count empty' : 'mundom-header-cart-count';
?>
        <span class="<?php echo esc_attr($count_class); ?>"><?php echo esc_html($cart_count); ?></span>
<?php
        $fragments['span.mundom-header-cart-count'] = ob_get_clean();

        return $fragments;
    }

    private function build_menu_tree($menu_items)
    {
        if (empty($menu_items)) {
            return array();
        }

        $items = array();
        foreach ($menu_items as $menu_item) {
            $id = (int) $menu_item->ID;
            $menu_item->children = array();
            $items[$id] = $menu_item;
        }

        $tree = array();
        foreach ($items as $id => $item) {
            $parent_id = (int) $item->menu_item_parent;
            if ($parent_id && isset($items[$parent_id])) {
                $items[$parent_id]->children[] = $item;
            } else {
                $tree[] = $item;
            }
        }

        return $tree;
    }

    public function ajax_search_products()
    {
        $this->require_public_nonce();
        $raw = $_POST['search_term'] ?? null;
        if (!is_string($raw) || strlen($raw)>320) wp_send_json_error(['message'=>'Busca inválida.'],400);
        $search_term = trim(sanitize_text_field(wp_unslash($raw)));
        $length = function_exists('mb_strlen') ? mb_strlen($search_term) : strlen($search_term);
        if ($length>80 || count(preg_split('/\s+/u',$search_term,-1,PREG_SPLIT_NO_EMPTY))>6) wp_send_json_error(['message'=>'Busca inválida.'],400);
        $results = [];
        if (class_exists('WooCommerce') && $length>=2) {
            $products = wc_get_products(['status'=>'publish','visibility'=>'search','limit'=>10,'s'=>$search_term]);
            if (!is_wp_error($products) && is_array($products)) foreach ($products as $product) {
                if (!$product instanceof WC_Product) continue;
                $price = $product->get_price_html();
                $results[] = ['type'=>'product','title'=>$product->get_name(),'url'=>esc_url_raw(get_permalink($product->get_id())),
                    'price'=>$price,'price_text'=>html_entity_decode(wp_strip_all_tags($price),ENT_QUOTES,get_bloginfo('charset')),
                    'image'=>esc_url_raw((string)wp_get_attachment_url($product->get_image_id()))];
            }
            $categories = get_terms(['taxonomy'=>'product_cat','name__like'=>$search_term,'number'=>5]);
            if (!is_wp_error($categories) && is_array($categories)) foreach ($categories as $category) {
                $url = get_term_link($category);
                if (is_wp_error($url)) continue;
                $results[] = ['type'=>'category','title'=>$category->name,'url'=>esc_url_raw($url),'count'=>(int)$category->count . ' produtos'];
            }
        }
        wp_send_json_success($results);
    }
}

new AdvancedHeaderPlugin();
