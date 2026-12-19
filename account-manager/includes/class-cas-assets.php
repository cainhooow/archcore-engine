<?php
/** Assets da conta e dos consumidores legados. */
defined('ABSPATH') || exit;

class CAS_Assets
{
    private static $instance = null;
    private $native_depth = 0;
    private const LEGACY = array('account_actions', 'account_edit_profile', 'account_edit_password', 'account_edit_address', 'account_orders');

    public static function get_instance()
    {
        if (self::$instance === null) self::$instance = new self();
        return self::$instance;
    }

    private function __construct()
    {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_filter('pre_do_shortcode_tag', array($this, 'before_shortcode'), 10, 2);
        add_filter('do_shortcode_tag', array($this, 'shortcode_assets'), 10, 2);
    }

    private function enqueue($native)
    {
        if ($native) {
            wp_enqueue_style('cas-account', CAS_PLUGIN_URL . 'assets/css/account.css', array(), CAS_VERSION);
            wp_enqueue_script('cas-account', CAS_PLUGIN_URL . 'assets/js/account.js', array(), CAS_VERSION, true);
        } else {
            wp_enqueue_style('cas-styles', CAS_PLUGIN_URL . 'assets/css/main.css', array(), CAS_VERSION);
            if (!wp_script_is('cas-scripts', 'registered')) {
                wp_register_script('cas-scripts', CAS_PLUGIN_URL . 'assets/js/script.js', array('jquery'), CAS_VERSION, array('in_footer' => true, 'strategy' => 'defer'));
                wp_localize_script('cas-scripts', 'casAjax', array('url' => admin_url('admin-ajax.php')));
            }
            wp_enqueue_script('cas-scripts');
        }
    }

    public function enqueue_assets()
    {
        $post = get_queried_object();
        $content = $post instanceof WP_Post ? $post->post_content : '';
        if ((function_exists('is_account_page') && is_account_page()) || has_shortcode($content, 'mundom_account')) {
            $this->enqueue(true);
        }
        if (!is_user_logged_in()) return;
        $route = get_query_var('cas_page');
        if (in_array($route, array('edit-profile', 'edit-password', 'edit-address'), true)) {
            $this->enqueue(false);
        }
        foreach (self::LEGACY as $tag) {
            if (has_shortcode($content, $tag)) {
                $this->enqueue(false);
                break;
            }
        }
    }

    public function before_shortcode($return, $tag)
    {
        if ($tag === 'mundom_account' && $return === false) ++$this->native_depth;
        return $return;
    }

    /** Fallback para Elementor, templates, shortcodes aninhados e fragmentos AJAX. */
    public function shortcode_assets($output, $tag)
    {
        $native = $tag === 'mundom_account';
        if ($native) $this->native_depth = max(0, $this->native_depth - 1);
        // O painel incorpora account_orders com seu próprio CSS.
        if ($tag === 'account_orders' && $this->native_depth > 0) return $output;
        if (!$native && (!in_array($tag, self::LEGACY, true) || !is_user_logged_in())) return $output;
        $this->enqueue($native);
        $handle = $native ? 'cas-account' : 'cas-styles';
        ob_start();
        // Styles enfileirados após wp_head precisam acompanhar o conteúdo renderizado.
        if (did_action('wp_head') || wp_doing_ajax()) wp_print_styles(array($handle));
        $styles = ob_get_clean();
        if (!$native) $output = '<div class="cas-legacy">' . $output . '</div>';
        ob_start();
        if (wp_doing_ajax() || did_action('wp_print_footer_scripts')) {
            // Modal API já fornece jQuery na página hospedeira. Não o reexecutar em fragmentos.
            $scripts = wp_scripts();
            if (!in_array($native ? 'cas-account' : 'cas-scripts', $scripts->done, true)) {
                $script = $native ? 'cas-account' : 'cas-scripts';
                $scripts->do_item($script);
                $scripts->done[] = $script;
            }
        }
        return $styles . $output . ob_get_clean();
    }
}
