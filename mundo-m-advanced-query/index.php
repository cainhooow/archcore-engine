<?php

/**
 * Plugin Name: Mundo Masculino - Advanced product query
 * Description: Permite filtrar produtos WooCommerce por múltiplas categorias via parâmetros de URL
 * Version: 1.0.2
 * Author: Cainhooow
 */

if (!defined('ABSPATH')) {
    exit;
}

class WC_Advanced_Category_Filter
{

    public function __construct()
    {
        add_action('init', array($this, 'validate_request'), 20);
        add_action('pre_get_posts', array($this, 'filter_products_by_categories'), 20);
        add_filter('query_vars', array($this, 'add_custom_query_vars'));
        add_action('wp_loaded', array($this, 'remove_legacy_rewrite_rules'), 99);
    }

    public static function parse_categories($value, $max = 20)
    {
        if (!is_string($value) || strlen($value)>2000) return new WP_Error('invalid_categories');
        if ($value === '') return [];
        $parts = explode(',', $value);
        if (count($parts)>$max) return new WP_Error('too_many_categories');
        $slugs = [];
        foreach ($parts as $part) {
            if (strlen($part)>200 || trim($part)==='') return new WP_Error('invalid_category');
            $slug = sanitize_title($part);
            if ($slug==='') return new WP_Error('invalid_category');
            $slugs[] = $slug;
        }
        return array_values(array_unique($slugs));
    }

    public function validate_request()
    {
        if (is_admin() || wp_doing_ajax()) return;
        foreach (['categories'=>20, 'with_categories'=>5] as $key=>$max) {
            if (isset($_GET[$key]) && is_wp_error(self::parse_categories(is_string($_GET[$key]) ? wp_unslash($_GET[$key]) : $_GET[$key],$max))) {
                nocache_headers();
                wp_die('Parâmetros de categoria inválidos.', 'Filtro inválido', ['response'=>400]);
            }
        }
    }

    public function remove_legacy_rewrite_rules()
    {
        if (get_option('mm_advanced_query_rewrite_version') !== '1.0.1') {
            // The previous version inserted fixed /shop and /product-category rules.
            // A one-time soft flush lets WooCommerce own its configured permalinks.
            flush_rewrite_rules(false);
            update_option('mm_advanced_query_rewrite_version', '1.0.1', false);
        }
    }


    public function add_custom_query_vars($vars)
    {
        $vars[] = 'categories';
        $vars[] = 'with_categories';
        return $vars;
    }

    public function filter_products_by_categories($query)
    {
        if (is_admin() || !$query->is_main_query()) {
            return;
        }

        if (!is_shop() && !is_product_category() && !is_product_tag()) {
            return;
        }

        $categories_param = $query->get('categories');
        $with_categories_param = $query->get('with_categories');

        if (empty($categories_param) && isset($_GET['categories']) && is_string($_GET['categories'])) {
            $categories_param = wp_unslash($_GET['categories']);
        }

        if (empty($with_categories_param) && isset($_GET['with_categories']) && is_string($_GET['with_categories'])) {
            $with_categories_param = wp_unslash($_GET['with_categories']);
        }

        if (is_string($categories_param) && $categories_param !== '' && is_shop()) {
            $categories = self::parse_categories($categories_param);
            if (is_wp_error($categories)) { $query->set('post__in', [0]); return; }

            if (!empty($categories)) {
                $this->apply_category_filter($query, $categories, 'IN');
            }
        }

        if (is_string($with_categories_param) && $with_categories_param !== '' && is_product_category()) {
            $additional_categories = self::parse_categories($with_categories_param,5);
            if (is_wp_error($additional_categories)) { $query->set('post__in', [0]); return; }

            if (!empty($additional_categories)) {
                // Pega a categoria atual
                $current_category = get_queried_object();
                if ($current_category && isset($current_category->slug)) {
                    // A taxonomia do arquivo já é aplicada pelo WordPress; não repetir o mesmo JOIN.
                    $additional_categories = array_values(array_diff($additional_categories, [$current_category->slug]));
                    if ($additional_categories) $this->apply_category_filter($query, $additional_categories, 'AND');
                }
            }
        }
    }

    private function apply_category_filter($query, $categories, $operator = 'IN')
    {
        $tax_query = $query->get('tax_query') ?: array();

        if ($operator === 'AND') {
            $new_clauses = array();
            foreach ($categories as $category) {
                $new_clauses[] = array(
                    'taxonomy' => 'product_cat',
                    'field'    => 'slug',
                    'terms'    => $category,
                    'operator' => 'IN'
                );
            }

            // Keep an existing OR group from WooCommerce or another filter intact.
            $tax_query = !empty($tax_query)
                ? array_merge(['relation' => 'AND', $tax_query], $new_clauses)
                : array_merge(['relation' => 'AND'], $new_clauses);
        } else {
            $tax_query[] = array(
                'taxonomy' => 'product_cat',
                'field'    => 'slug',
                'terms'    => $categories,
                'operator' => 'IN'
            );
        }

        $query->set('tax_query', $tax_query);
    }

    public static function get_filter_url($categories, $base_url = '')
    {
        if (empty($base_url)) {
            $base_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/');
        }

        if (is_array($categories)) {
            $categories = implode(',', $categories);
        }

        return add_query_arg('categories', $categories, $base_url);
    }


    public static function get_category_filter_url($base_category, $additional_categories)
    {
        $category_link = get_term_link($base_category, 'product_cat');

        if (is_wp_error($category_link)) {
            return '';
        }

        if (is_array($additional_categories)) {
            $additional_categories = implode(',', $additional_categories);
        }

        return add_query_arg('with_categories', $additional_categories, $category_link);
    }
}

add_action('plugins_loaded', function () {
    if (class_exists('WooCommerce')) {
        new WC_Advanced_Category_Filter();
    }
});

function wc_get_shop_filter_url($categories)
{
    return WC_Advanced_Category_Filter::get_filter_url($categories);
}


function wc_get_category_filter_url($base_category, $additional_categories)
{
    return WC_Advanced_Category_Filter::get_category_filter_url($base_category, $additional_categories);
}


function wc_has_active_filters()
{
    return !empty($_GET['categories']) || !empty($_GET['with_categories']);
}


function wc_get_active_filter_categories()
{
    $active_categories = array();

    if (!empty($_GET['categories']) && is_string($_GET['categories'])) {
        $categories = WC_Advanced_Category_Filter::parse_categories(wp_unslash($_GET['categories']));
        if (is_wp_error($categories)) $categories = [];
        $active_categories = array_merge($active_categories, $categories);
    }

    if (!empty($_GET['with_categories']) && is_string($_GET['with_categories'])) {
        $categories = WC_Advanced_Category_Filter::parse_categories(wp_unslash($_GET['with_categories']),5);
        if (is_wp_error($categories)) $categories = [];
        $active_categories = array_merge($active_categories, $categories);
    }

    return array_unique($active_categories);
}

function wc_display_category_filters()
{
    $product_categories = get_terms(array(
        'taxonomy' => 'product_cat',
        'hide_empty' => true,
        'number' => 500,
    ));

    if (!empty($product_categories) && !is_wp_error($product_categories)) {
        $active_categories = wc_get_active_filter_categories();
        echo '<div class="wc-category-filters">';
        echo '<h4>Filtrar por Categorias</h4>';

        foreach ($product_categories as $category) {
            $filter_url = wc_get_shop_filter_url($category->slug);
            $active_class = in_array($category->slug, $active_categories, true) ? ' active' : '';

            echo '<a href="' . esc_url($filter_url) . '" class="filter-link' . $active_class . '">';
            echo esc_html($category->name) . ' (' . esc_html($category->count) . ')';
            echo '</a> ';
        }

        echo '</div>';
    }
}

/**
 * CSS básico para os filtros (adicione ao seu tema)
 */
function wc_category_filter_styles()
{
?>
    <style>
        .wc-category-filters {
            margin: 20px 0;
            padding: 15px;
            background: #f9f9f9;
            border-radius: 5px;
        }

        .wc-category-filters h4 {
            margin-bottom: 10px;
            color: #333;
        }

        .wc-category-filters .filter-link {
            display: inline-block;
            margin: 5px 5px 5px 0;
            padding: 8px 12px;
            background: #fff;
            color: #333;
            text-decoration: none;
            border: 1px solid #ddd;
            border-radius: 3px;
            transition: all 0.3s ease;
        }

        .wc-category-filters .filter-link:hover {
            background: #007cba;
            color: #fff;
            border-color: #007cba;
        }

        .wc-category-filters .filter-link.active {
            background: #007cba;
            color: #fff;
            border-color: #007cba;
        }
    </style>
<?php
}
add_action('wp_head', 'wc_category_filter_styles');
?>
