<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Mundom_Bestsellers_Query
{
    const MAX_PAGE = 100;
    const MAX_RANDOM_PRODUCTS = 1000;

    private static function integer($value, $default, $max)
    {
        return is_scalar($value) && preg_match('/^[0-9]{1,10}$/D', (string) $value)
            ? min($max, max(1, (int) $value)) : $default;
    }

    public static function sanitize_settings($settings)
    {
        $settings = is_array($settings) ? $settings : [];
        $orderby = isset($settings['orderby']) && is_string($settings['orderby']) ? $settings['orderby'] : 'sales';
        $period = isset($settings['time_period']) && is_string($settings['time_period']) ? $settings['time_period'] : 'all_time';
        $categories = [];
        foreach (array_slice(is_array($settings['category'] ?? null) ? $settings['category'] : [], 0, 20) as $id) {
            if (is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0) $categories[] = (int) $id;
        }
        $template = self::integer($settings['loop_template'] ?? 0, 0, 2147483647);
        if ($template && ('elementor_library' !== get_post_type($template) || 'publish' !== get_post_status($template))) $template = 0;
        return [
            'posts_per_page' => self::integer($settings['posts_per_page'] ?? 8, 8, 100),
            'loop_template' => $template,
            'time_period' => in_array($period, ['all_time', '30_days', '90_days', '365_days'], true) ? $period : 'all_time',
            'exclude_out_of_stock' => ($settings['exclude_out_of_stock'] ?? '') === 'yes' ? 'yes' : 'no',
            'category' => array_values(array_unique($categories)),
            'orderby' => in_array($orderby, ['sales', 'title', 'date', 'price', 'rand'], true) ? $orderby : 'sales',
            'order' => is_string($settings['order'] ?? null) && strtoupper($settings['order']) === 'ASC' ? 'ASC' : 'DESC',
            'seed' => self::integer($settings['seed'] ?? 1, 1, 2147483647),
        ];
    }

    public static function invalidate_sales()
    {
        foreach ([30, 90, 365] as $days) delete_transient('mundom_bestsellers_sales_' . $days);
    }

    /** A home em cache não pode continuar exibindo um produto que mudou de disponibilidade. */
    public static function purge_showcase()
    {
        static $purged = false;
        if ($purged) return;
        $purged = true;
        do_action('litespeed_purge_url', home_url('/'));
    }

    public static function purge_on_product_status($new_status, $old_status, $post)
    {
        if ($new_status !== $old_status && 'product' === ($post->post_type ?? '') && ('publish' === $new_status || 'publish' === $old_status)) self::purge_showcase();
    }

    private static function period_sales($days)
    {
        global $wpdb;
        $key = 'mundom_bestsellers_sales_' . $days;
        $cached = get_transient($key);
        if (is_array($cached)) return $cached;
        // Quantidade líquida por produto pai, na data do pagamento do pedido original.
        // Reembolsos são linhas negativas do Analytics, vinculadas ao pedido original.
        $from = wp_date('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
        $until = current_time('mysql');
        $statuses = array_map(static function ($status) { return 'wc-' . $status; }, wc_get_is_paid_statuses());
        $placeholders = implode(',', array_fill(0, count($statuses), '%s'));
        $sql = "SELECT p.product_id, SUM(p.product_qty) AS qty
            FROM {$wpdb->prefix}wc_order_product_lookup p
            INNER JOIN {$wpdb->prefix}wc_order_stats s ON s.order_id=p.order_id
            INNER JOIN {$wpdb->prefix}wc_order_stats origin ON origin.order_id=IF(s.parent_id>0,s.parent_id,s.order_id)
            WHERE origin.date_paid >= %s AND origin.date_paid <= %s AND origin.status IN ($placeholders)
            GROUP BY p.product_id HAVING qty>0 ORDER BY qty DESC,p.product_id ASC LIMIT 1000";
        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge([$from, $until], $statuses)));
        $sales = [];
        if ($wpdb->last_error) return $sales;
        foreach ($rows as $row) $sales[(int) $row->product_id] = (int) $row->qty;
        // Três chaves fixas, sem HTML, dados pessoais ou parâmetros do visitante.
        set_transient($key, $sales, 5 * MINUTE_IN_SECONDS);
        return $sales;
    }

    public static function build_args($settings, $page = 1)
    {
        $settings = self::sanitize_settings($settings);
        $valid_page = is_scalar($page) && preg_match('/^[0-9]{1,3}$/D', (string) $page) && (int) $page >= 1 && (int) $page <= self::MAX_PAGE;
        $args = [
            'post_type' => 'product', 'post_status' => 'publish',
            'posts_per_page' => $settings['posts_per_page'], 'paged' => $valid_page ? (int) $page : 1,
            'order' => $settings['order'], 'ignore_sticky_posts' => true,
            'tax_query' => WC()->query->get_tax_query(),
            'meta_query' => WC()->query->get_meta_query(),
        ];
        if (!$valid_page) { $args['post__in'] = [0]; return $args; }
        $visibility = wc_get_product_visibility_term_ids();
        $excluded = array_filter([$visibility['exclude-from-catalog'] ?? 0]);
        if ($settings['exclude_out_of_stock'] === 'yes' || get_option('woocommerce_hide_out_of_stock_items') === 'yes') $excluded[] = $visibility['outofstock'] ?? 0;
        // Vitrine comprável: produto sem preço não pode ser adicionado ao carrinho. Encomendas (backorder) continuam elegíveis.
        if ($settings['exclude_out_of_stock'] === 'yes') $args['meta_query'][] = ['key'=>'_price','value'=>'','compare'=>'!='];
        if ($excluded) $args['tax_query'][] = ['taxonomy'=>'product_visibility','field'=>'term_taxonomy_id','terms'=>array_filter($excluded),'operator'=>'NOT IN'];
        if ($settings['category']) $args['tax_query'][] = ['taxonomy'=>'product_cat','field'=>'term_id','terms'=>$settings['category']];
        $sales = $settings['time_period'] !== 'all_time' ? self::period_sales((int) $settings['time_period']) : null;
        if (is_array($sales)) $args['post__in'] = array_keys($sales) ?: [0];
        if ($settings['orderby'] === 'sales') {
            if ($sales !== null) {
                if ($settings['order'] === 'ASC') asort($sales, SORT_NUMERIC);
                $args['post__in'] = array_keys($sales) ?: [0]; $args['orderby'] = 'post__in';
            } else { $args['meta_key'] = 'total_sales'; $args['orderby'] = ['meta_value_num'=>$settings['order'],'ID'=>'ASC']; }
        } elseif ($settings['orderby'] === 'price') {
            $args['meta_key'] = '_price'; $args['orderby'] = ['meta_value_num'=>$settings['order'],'ID'=>'ASC'];
        } elseif ($settings['orderby'] === 'rand') {
            // Leitura limitada e cache nativo de WP_Query, sem ORDER BY RAND nem cache por seed público.
            $pool_args = array_merge($args, ['fields'=>'ids','posts_per_page'=>self::MAX_RANDOM_PRODUCTS,'paged'=>1,'orderby'=>'ID','order'=>'ASC','no_found_rows'=>true]);
            $ids = (new WP_Query($pool_args))->posts;
            $seed = $settings['seed'];
            usort($ids, static function ($a, $b) use ($seed) { return strcmp(hash('sha256', $seed . ':' . $a), hash('sha256', $seed . ':' . $b)); });
            $args['post__in'] = $ids ?: [0]; $args['orderby'] = 'post__in';
        } else { $args['orderby'] = [$settings['orderby']=>$settings['order'],'ID'=>'ASC']; }
        return $args;
    }

    public static function render_items($query, $loop_template)
    {
        while ($query->have_posts()) {
            $query->the_post();
            $product = wc_get_product(get_the_ID());

            if ($loop_template && class_exists('Elementor\\Plugin')) {
                echo \Elementor\Plugin::instance()->frontend->get_builder_content_for_display($loop_template); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } elseif ($product) {
                self::render_default_product($product);
            }
        }
    }

    /** Nonce atual para páginas servidas pelo cache; admin-ajax não é armazenado. */
    public static function ajax_nonce()
    {
        nocache_headers();
        wp_send_json_success(['nonce' => wp_create_nonce('mundom_bestsellers_load_more')]);
    }

    public static function ajax_load_more()
    {
        if (!is_string($_POST['nonce'] ?? null)) wp_send_json_error(['message'=>'Requisição inválida.'], 400);
        check_ajax_referer('mundom_bestsellers_load_more', 'nonce');
        $page = $_POST['page'] ?? null;
        $raw = $_POST['query'] ?? null;
        if (!is_string($page) || !ctype_digit($page) || strlen($page)>3 || (int)$page<2 || (int)$page>self::MAX_PAGE || !is_string($raw) || strlen($raw)>4096) {
            wp_send_json_error(['message'=>'Consulta inválida.'], 400);
        }
        $page = (int) $page;
        $raw_query = json_decode(wp_unslash($raw), true, 8);
        if (!is_array($raw_query) || !class_exists('WooCommerce')) wp_send_json_error(['message'=>'Consulta inválida.'], 400);
        foreach ($raw_query as $key=>$value) {
            if ($key !== 'category' && !is_scalar($value)) wp_send_json_error(['message'=>'Consulta inválida.'], 400);
        }
        if (isset($raw_query['category']) && (!is_array($raw_query['category']) || count($raw_query['category'])>20 || count(array_filter($raw_query['category'], 'is_scalar'))!==count($raw_query['category']))) wp_send_json_error(['message'=>'Categorias inválidas.'], 400);

        $settings = self::sanitize_settings($raw_query);
        $query = new \WP_Query(self::build_args($settings, $page));

        ob_start();
        self::render_items($query, $settings['loop_template']);
        $html = ob_get_clean();
        $max_pages = min(self::MAX_PAGE, (int) $query->max_num_pages);

        wp_reset_postdata();

        wp_send_json_success([
            'html' => $html,
            'page' => $page,
            'hasMore' => $page < $max_pages,
        ]);
    }

    private static function render_default_product($product)
    {
        ?>
        <div class="product-item" style="text-align: center; padding: 15px; border: 1px solid #eee; border-radius: 8px; transition: all 0.3s;">
            <a href="<?php echo esc_url(get_permalink()); ?>" style="text-decoration: none; color: inherit;">
                <div class="product-image" style="margin-bottom: 15px;">
                    <?php echo $product->get_image('medium'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
                <h3 style="font-size: 16px; margin: 10px 0; font-weight: 600;">
                    <?php echo esc_html(get_the_title()); ?>
                </h3>
                <div class="price" style="font-size: 18px; color: #333; margin: 10px 0; font-weight: bold;">
                    <?php echo $product->get_price_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
                <span class="sales-badge" style="display: inline-block; background: #0073aa; color: white; padding: 5px 15px; border-radius: 20px; font-size: 12px; margin-top: 10px;">
                    <?php echo esc_html($product->get_total_sales()); ?> vendas
                </span>
            </a>
        </div>
        <?php
    }
}
