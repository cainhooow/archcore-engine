<?php
/**
 * Plugin Name: ArchGTi — Produtos e Catálogo
 * Description: Apresentação unificada dos produtos, vitrines e filtros do Mundo Masculino, integrada ao WooCommerce e Elementor.
 * Version: 1.1.4
 * Author: ArchGTi/Cainhooow
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 11.3
 * WC tested up to: 11.3.1
 * License: GPL-3.0-or-later
 * Text Domain: archgti-product-catalog-ui
 */
defined('ABSPATH') || exit;
// Optional Core adapter: existing frontend remains functional when Core is inactive.
require_once __DIR__ . '/includes/core-integration.php';


final class ArchGTi_Product_Catalog_UI {
    const VERSION = '1.1.4';
    private $shipping_rendered = false;
    // Only templates inspected in this storefront. Other Elementor documents remain untouched.
    const CARD_DOCUMENTS = array(1677, 628);
    const LAYOUT_DOCUMENTS = array(228, 2828, 2819, 1043);

    public function __construct() {
        add_action('wp_enqueue_scripts', array($this, 'assets'), 120);
        add_filter('single_product_archive_thumbnail_size', function() { return 'woocommerce_single'; });
        add_filter('woocommerce_page_title', function($title) { return is_shop() && !is_search() ? __('Produtos', 'archgti-product-catalog-ui') : $title; });
        add_filter('body_class', array($this, 'body_classes'));
        add_filter('elementor/frontend/builder_content_data', array($this, 'layout_data'), 40, 2);
        add_filter('elementor/frontend/the_content', array($this, 'document_content'), 40);
        add_filter('elementor/widget/render_content', array($this, 'widget_content'), 40, 2);
        add_filter('elementor/frontend/builder_content/before_enqueue_css_file', array($this, 'document_css_file'), 999);
        add_filter('get_post_metadata', array($this, 'presentation_css_meta'), 20, 4);
        add_filter('style_loader_tag', array($this, 'retire_document_css'), 30, 2);
        add_filter('elementor/frontend/builder_content/before_print_css', array($this, 'inline_document_css'));
        add_filter('wc_get_template_part', array($this, 'loop_template'), 30, 3);
        add_filter('do_shortcode_tag', array($this, 'filters_presentation'), 30, 4);
        add_filter('woocommerce_product_add_to_cart_text', array($this, 'loop_action_text'), 30, 2);
        add_action('woocommerce_before_shop_loop', array($this, 'native_filters'), 5);
        add_action('woocommerce_no_products_found', array($this, 'native_filters'), 5);
        add_filter('wp_dark_mode_excluded_elements', array($this, 'dark_mode_exclusions'));
        $this->retire_filter_styles();
    }

    private function editor() {
        return (is_admin() && !wp_doing_ajax()) || (class_exists('Elementor\\Plugin') && \Elementor\Plugin::$instance->editor->is_edit_mode());
    }

    public function assets() {
        if (is_admin()) return;
        // Cards and AJAX recommendations can appear on any public page. All selectors are scoped.
        // The legacy product quantity helper binds every .qty input as one collection.
        // Cart/checkout already have their own native quantity enhancement in the checkout UI.
        if (is_cart() || is_checkout()) wp_dequeue_script('qty-manage-mundom-js');
        $url = plugin_dir_url(__FILE__);
        wp_enqueue_style('archgti-product-catalog-ui', $url.'assets/css/catalog.css', array(), self::VERSION);
        wp_enqueue_style('archgti-wishlist-ui', $url.'assets/css/wishlist.css', array('archgti-product-catalog-ui'), self::VERSION);
        wp_enqueue_script('archgti-product-catalog-ui', $url.'assets/js/catalog.js', array('jquery'), self::VERSION, true);
    }

    public function body_classes($classes) {
        if (is_shop() || is_product_taxonomy() || (is_search() && get_query_var('post_type') === 'product')) $classes[] = 'archgti-catalog';
        return $classes;
    }

    /** Stop outputting the old filter stylesheet, while retaining its shortcode, JS and queries. */
    private function retire_filter_styles() {
        global $wp_filter;
        if (empty($wp_filter['wp_head'])) return;
        foreach ($wp_filter['wp_head']->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $entry) {
                $fn = $entry['function'];
                if (is_array($fn) && is_object($fn[0]) && get_class($fn[0]) === 'WooCommerce_Advanced_Filters' && $fn[1] === 'add_styles') {
                    remove_action('wp_head', $fn, $priority);
                }
            }
        }
    }

    public function presentation_css_meta($value, $post_id, $key, $single) {
        if ($key === '_elementor_css' && !$this->editor() && in_array((int)$post_id, array_merge(self::CARD_DOCUMENTS,self::LAYOUT_DOCUMENTS), true)) {
            // Elementor may enqueue theme-builder CSS before rendering. Retire only its cached
            // presentation metadata for this request; the stored document/cache remains intact.
            return array(array('status'=>'empty', 'time'=>time(), 'css'=>'', 'fonts'=>array(), 'icons'=>array(), 'dynamic_elements_ids'=>array()));
        }
        return $value;
    }

    public function document_css_file($file) {
        if (!$this->editor() && method_exists($file, 'get_post_id') && in_array((int)$file->get_post_id(), array_merge(self::CARD_DOCUMENTS, self::LAYOUT_DOCUMENTS), true)) {
            // A real Post CSS subclass covers both internal and external Elementor print modes.
            return new class($file->get_post_id()) extends \Elementor\Core\Files\CSS\Post {
                public function enqueue() {}
                public function print_css() {}
            };
        }
        return $file;
    }

    public function retire_document_css($html, $handle) {
        if ($this->editor()) return $html;
        foreach (array_merge(self::CARD_DOCUMENTS, self::LAYOUT_DOCUMENTS) as $id) {
            if ($handle === 'elementor-post-'.$id) return '';
        }
        return $html;
    }

    public function inline_document_css($with_css) {
        if ($this->editor()) return $with_css;
        $doc = \Elementor\Plugin::$instance->documents->get_current();
        return $doc && in_array((int)$doc->get_main_id(), array_merge(self::CARD_DOCUMENTS, self::LAYOUT_DOCUMENTS), true) ? false : $with_css;
    }

    public function layout_data($data, $post_id) {
        if ($this->editor() || !in_array((int)$post_id, self::LAYOUT_DOCUMENTS, true)) return $data;
        $classes = array(
            '2b89fc44'=>'archgti-product-layout', '18c58041'=>'archgti-gallery-column', '1639f45a'=>'archgti-gallery',
            '5753a5d4'=>'archgti-gallery-widget', '392c13b5'=>'archgti-product-summary', '2dc4debe'=>'archgti-product-intro',
            '182b73b2'=>'archgti-product-pricing', '1f42e73c'=>'archgti-product-purchase',
            '28eaa20c'=>'archgti-product-information', '27069006'=>'archgti-product-related',
            '91c0d'=>'archgti-archive-layout', '7292391d'=>'archgti-archive-layout',
            '9b4b0f3'=>'archgti-filter-column', '7988417f'=>'archgti-filter-column',
            '54b98073'=>'archgti-results-column', '497fcd31'=>'archgti-results-column', '4c8c36b2'=>'archgti-wishlist-layout',
        );
        $clean = function($nodes) use (&$clean, $classes) {
            $nodes = array_values(array_filter($nodes, function($node){ return !in_array($node['id'], array('832a273','d84fa8a'), true); }));
            foreach ($nodes as &$node) {
                $s = &$node['settings'];
                // Discard presentation offsets in memory; never write Elementor metadata.
                foreach (array_keys($s) as $key) {
                    if (preg_match('/^(custom_css|_?margin|_?padding|width|height|min_height|_offset|_position|position|_transform)/', $key)) unset($s[$key]);
                }
                if (isset($classes[$node['id']])) $s['css_classes'] = trim(($s['css_classes'] ?? '').' '.$classes[$node['id']]);
                if (!empty($node['elements'])) $node['elements'] = $clean($node['elements']);
            }
            return $nodes;
        };
        $data = $clean($data);
        if ((int)$post_id === 228) {
            // Move the existing installment widget next to the price. The calculation is unchanged.
            $move = null;
            $extract = function(&$nodes) use (&$extract, &$move) {
                foreach ($nodes as $i => &$n) {
                    if ($n['id'] === '6abb7b3') { $move=$n; unset($nodes[$i]); continue; }
                    if (!empty($n['elements'])) $extract($n['elements']);
                }
                $nodes = array_values($nodes);
            };
            $extract($data);
            $insert = function(&$nodes) use (&$insert, $move) {
                foreach ($nodes as &$n) {
                    if ($n['id'] === '182b73b2' && $move) $n['elements'][]=$move;
                    elseif (!empty($n['elements'])) $insert($n['elements']);
                }
            };
            $insert($data);
            // Reviews and recommendations are independent sections, outside the description tabs.
            $sections = array();
            $extract_sections = function(&$nodes) use (&$extract_sections, &$sections) {
                foreach ($nodes as $i => &$n) {
                    if (in_array($n['id'], array('5b3055a8','6bffedc3','2958122f'), true)) { $sections[$n['id']]=$n; unset($nodes[$i]); continue; }
                    if (!empty($n['elements'])) $extract_sections($n['elements']);
                }
                $nodes=array_values($nodes);
            };
            $extract_sections($data);
            $reordered = array();
            foreach ($data as $node) {
                if ($node['id'] === '27069006') {
                    if (isset($sections['2958122f'])) array_unshift($node['elements'], $sections['2958122f']);
                    $reviews = array_values(array_intersect_key($sections, array_flip(array('5b3055a8','6bffedc3'))));
                    if ($reviews) $reordered[]=array('id'=>'a9c2026', 'elType'=>'container', 'settings'=>array('css_classes'=>'archgti-product-reviews'), 'elements'=>$reviews);
                }
                $reordered[]=$node;
            }
            $data=$reordered;
        }
        return $data;
    }

    public function document_content($content) {
        if ($this->editor()) return $content;
        // Loop CSS is printed directly by PRO Elements, outside the ordinary CSS enqueue path.
        $content = preg_replace('/<style\b[^>]*\bid=["\']loop-(?:dynamic-)?(?:628|1677)["\'][^>]*>.*?<\/style>/si', '', $content);
        $doc = \Elementor\Plugin::$instance->documents->get_current();
        if (!$doc) return $content;
        $id = (int)$doc->get_main_id();
        if (in_array($id, self::CARD_DOCUMENTS, true)) {
            $p = wc_get_product(get_the_ID());
            if (!$p || !$p->is_visible()) return $content;
            // Keep Elementor's wrapper (including Swiper / loop attributes), replace only its content.
            if (!preg_match('/^\s*(<div\b[^>]*>)/', $content, $match)) return $content;
            $tag = new WP_HTML_Tag_Processor($match[1]);
            $tag->next_tag();
            $tag->add_class('archgti-card-host');
            $tag->add_class('wp-dark-mode-ignore');
            return $tag->get_updated_html().$this->elementor_card($p).'</div>';
        }
        if (in_array($id, self::LAYOUT_DOCUMENTS, true)) {
            $tag = new WP_HTML_Tag_Processor($content);
            if ($tag->next_tag()) {
                // Retire the old document selector so its legacy geometry cannot compete.
                $tag->remove_class('elementor-'.$id);
                $tag->add_class($id === 228 ? 'archgti-product-document' : ($id === 1043 ? 'archgti-wishlist-document' : 'archgti-archive-document'));
                $tag->add_class('wp-dark-mode-ignore');
            }
            return $tag->get_updated_html();
        }
        return $content;
    }

    private function elementor_card($p) {
        $previous = $GLOBALS['product'] ?? null;
        $GLOBALS['product'] = $p;
        ob_start();
        ?>
        <article class="archgti-card" aria-label="<?php echo esc_attr($p->get_name()); ?>">
            <div class="archgti-card-media">
                <a href="<?php echo esc_url($p->get_permalink()); ?>" tabindex="-1" aria-hidden="true"><?php echo $p->get_image('woocommerce_single', array('loading'=>'lazy')); ?></a>
                <?php if ($p->is_on_sale()) : ?><span class="archgti-sale">Oferta</span><?php endif; ?>
                <?php if (shortcode_exists('ti_wishlists_addtowishlist')) : ?><div class="archgti-card-wishlist"><?php echo do_shortcode('[ti_wishlists_addtowishlist]'); ?></div><?php endif; ?>
            </div>
            <div class="archgti-card-content">
                <h2 class="archgti-card-title"><a href="<?php echo esc_url($p->get_permalink()); ?>"><?php echo esc_html($p->get_name()); ?></a></h2>
                <?php if (function_exists('ryviu_shortcode_review_data') && function_exists('ryviu_shortcode_stars_html')) {
                    list($total) = ryviu_shortcode_review_data($p->get_id());
                    if ($total > 0) echo ryviu_shortcode_stars_html($p->get_id(), true);
                } else { echo wc_get_rating_html($p->get_average_rating(), $p->get_rating_count()); } ?>
                <div class="price archgti-card-price"><?php echo wp_kses_post($p->get_price_html()); ?></div>
                <?php if (shortcode_exists('pagbank_parcelas')) : ?><div class="archgti-card-installments"><?php echo do_shortcode('[pagbank_parcelas text_format="Parcele em %dx de %s"]'); ?></div><?php endif; ?>
                <?php if (!$p->is_in_stock()) : ?><p class="stock out-of-stock">Indisponível no momento</p><?php endif; ?>
                <div class="archgti-card-actions"><?php woocommerce_template_loop_add_to_cart(); ?></div>
            </div>
        </article>
        <?php
        $html = ob_get_clean();
        $GLOBALS['product'] = $previous;
        return $html;
    }

    public function widget_content($content, $widget) {
        if ($this->editor()) return $content;
        $doc = \Elementor\Plugin::$instance->documents->get_current();
        if (!$doc) return $content;
        if (in_array((int)$doc->get_main_id(), array(2828,2819), true) && $widget->get_name() === 'woocommerce-breadcrumb') {
            $title = is_product_taxonomy() ? single_term_title('', false) : get_search_query();
            global $wp_query;
            return $content.'<h1 class="archgti-archive-heading">'.esc_html($title).'</h1><p class="archgti-results-count">'.sprintf(esc_html__('%s produtos encontrados', 'archgti-product-catalog-ui'), number_format_i18n($wp_query->found_posts)).'</p>';
        }
        if ((int)$doc->get_main_id() !== 228) return $content;
        if ($widget->get_id() === 'd155c9c' && function_exists('ryviu_shortcode_review_data')) {
            list($total) = ryviu_shortcode_review_data(get_queried_object_id());
            if (!$total) return '<p class="archgti-review-note">Ainda sem avaliações</p>';
        }
        // WooCommerce already provides gallery navigation, keyboard support, zoom and lightbox.
        if (in_array($widget->get_id(), array('832a273', 'd84fa8a'), true)) return '';
        if ($widget->get_name() === 'woocommerce-product-add-to-cart') {
            if (strpos($content, 'containerCalculator') !== false) $this->shipping_rendered = true;
            $p = wc_get_product(get_queried_object_id());
            if ($p && !$p->is_in_stock()) {
                // Inspect tags, not the variation JSON, which also contains availability HTML.
                $markup = new WP_HTML_Tag_Processor($content);
                $has_stock_notice = false;
                while ($markup->next_tag()) {
                    if (preg_match('/(?:^|\\s)out-of-stock(?:\\s|$)/', (string)$markup->get_attribute('class'))) { $has_stock_notice=true; break; }
                }
                if (!$has_stock_notice) $content = '<p class="stock out-of-stock archgti-product-stock">Indisponível no momento</p>'.$content;
            }
        }
        if ($widget->get_id() === '4862a270' && $this->shipping_rendered) return '';
        if ($widget->get_id() === '6bffedc3' && !shortcode_exists('ryviu_widget')) {
            ob_start();
            comments_template();
            $reviews = ob_get_clean();
            return trim($reviews) !== '' ? $reviews : '<p class="archgti-review-note">As avaliações deste produto ainda não estão disponíveis.</p>';
        }
        return $content;
    }

    public function loop_template($template, $slug, $name) {
        return !$this->editor() && $slug === 'content' && $name === 'product' ? __DIR__.'/templates/content-product.php' : $template;
    }

    public function loop_action_text($text, $p) {
        return !$this->editor() && $p->is_type('variable') ? __('Ver opções', 'archgti-product-catalog-ui') : $text;
    }

    public function filters_presentation($output, $tag, $attr, $match) {
        if ($tag === 'ti_wishlistsview' && !$this->editor()) return '<section class="archgti-wishlist wp-dark-mode-ignore" aria-label="Lista de favoritos">'.$output.'</section>';
        if ($tag !== 'filtros_produtos' || $this->editor()) return $output;
        // Labels are added without changing IDs or event handlers used by the existing controller.
        $html = new WP_HTML_Tag_Processor($output);
        $labels = array('category-filter'=>'Categoria', 'orderby'=>'Ordenar por', 'min-price'=>'Preço mínimo em reais', 'max-price'=>'Preço máximo em reais');
        while ($html->next_tag()) {
            $id = $html->get_attribute('id');
            if (isset($labels[$id])) $html->set_attribute('aria-label', $labels[$id]);
        }
        $reset = remove_query_arg(array('min_price','max_price','orderby','product_cat','categories','with_categories','paged','page'));
        $reset = preg_replace('~/page/\d+/?(?=\?|$)~', '/', $reset);
        return '<details class="archgti-filters wp-dark-mode-ignore" open><summary>Filtrar e ordenar<span aria-hidden="true">+</span></summary><div class="archgti-filter-body">'.$html->get_updated_html().'<a class="archgti-filter-reset" href="'.esc_url($reset).'">Limpar filtros</a></div></details>';
    }

    public function native_filters() {
        static $rendered = false;
        if ($rendered || !shortcode_exists('filtros_produtos') || !(is_shop() || is_product_taxonomy() || is_search())) return;
        $rendered = true;
        // Use the installed filter controller and the current archive query, including empty results.
        echo '<div class="archgti-native-filters">'.do_shortcode('[filtros_produtos mostrar_ordenacao="nao"]').'</div>';
    }

    public function dark_mode_exclusions($selectors) {
        $own = '#search-modal, #search-modal *, .archgti-wishlist, .archgti-wishlist *, .archgti-card, .archgti-card *, .archgti-card-native, .archgti-card-native *, .archgti-product-document, .archgti-product-document *, .archgti-archive-document, .archgti-archive-document *, .archgti-filters, .archgti-filters *, #woo-upsell-modal, #woo-upsell-modal *';
        return is_string($selectors) && trim($selectors) !== '' ? $selectors.', '.$own : $own;
    }
}
add_action('plugins_loaded', function() { if (class_exists('WooCommerce')) new ArchGTi_Product_Catalog_UI(); }, 100);
