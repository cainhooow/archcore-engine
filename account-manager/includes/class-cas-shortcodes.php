<?php

/**
 * Gerenciador de Shortcodes
 */

if (!defined('ABSPATH')) {
    exit;
}

class CAS_Shortcodes
{
    private static $instance = null;
    private $rendering_native_account = false;

    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        // add_action('init', array($this, 'register_shortcodes'));
        $this->register_shortcodes();
        add_filter('wc_get_template', array($this, 'account_template'), 10, 3);
    }

    /**
     * Registrar shortcodes
     */
    public function register_shortcodes()
    {
        add_shortcode('mundom_account', array($this, 'account_dashboard_shortcode'));
        add_shortcode('account_actions', array($this, 'account_actions_shortcode'));
        add_shortcode('account_edit_profile', array($this, 'edit_profile_shortcode'));
        add_shortcode('account_edit_password', array($this, 'edit_password_shortcode'));
        add_shortcode('account_edit_address', array($this, 'edit_address_shortcode'));
        add_shortcode('account_orders', array($this, 'account_orders_shortcode'));
    }

    public function account_dashboard_shortcode()
    {
        if (!function_exists('WC') || !function_exists('wc_get_account_endpoint_url')) {
            return '<p role="status">A área da conta está temporariamente indisponível. Tente novamente mais tarde.</p>';
        }
        // WooCommerce owns authentication, form processing, nonces and order permissions.
        if (!is_user_logged_in() || is_wc_endpoint_url()) {
            $this->rendering_native_account = true;
            try {
                $content = do_shortcode('[woocommerce_my_account]');
            } finally {
                $this->rendering_native_account = false;
            }
            if (!is_user_logged_in()) {
                $content = '<section class="cas-card cas-generic-card">' . $content . '</section>';
            }
            return '<div class="cas-account-shell wp-dark-mode-ignore"><div class="cas-account cas-account-endpoint">'
                . $content . '</div></div>';
        }
        return $this->render_template('account-dashboard.php');
    }

    public function account_template($template, $template_name, $args)
    {
        $allowed = array('my-account.php', 'navigation.php', 'my-address.php', 'form-edit-account.php', 'form-edit-address.php', 'orders.php');
        if ($this->rendering_native_account && strpos($template_name, 'myaccount/') === 0
            && in_array(basename($template_name), $allowed, true)) {
            return CAS_PLUGIN_PATH . 'ui/woocommerce/' . basename($template_name);
        }
        return $template;
    }

    public function account_orders_shortcode($atts = array())
    {
        return $this->render_template('account-orders.php', $atts);
    }
    /**
     * Shortcode para botões de ação da conta
     */
    public function account_actions_shortcode($atts = array())
    {
        return $this->render_template('account-actions.php', $atts);
    }
    /**
     * Editar Perfil (nome, sobrenome, email)
     */
    public function edit_profile_shortcode($atts = array())
    {
        return $this->render_template('edit-profile.php', $atts);
    }
    /**
     * Editar Senha
     */
    public function edit_password_shortcode($atts = array())
    {
        return $this->render_template('edit-password.php', $atts);
    }

    public function edit_address_shortcode($atts = array())
    {
        return $this->render_template('edit-account-address.php', $atts);
    }

    private function render_template($template, $atts = array())
    {
        ob_start();
        require CAS_PLUGIN_PATH . 'ui/' . $template;
        return ob_get_clean();
    }
}
