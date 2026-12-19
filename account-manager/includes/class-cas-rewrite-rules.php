<?php

/**
 * Gerenciador de Regras de Reescrita de URL
 */

if (!defined('ABSPATH')) {
    exit;
}

class CAS_Rewrite_Rules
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
        add_action('init', array($this, 'add_rewrite_rules'));
        add_filter('query_vars', array($this, 'add_query_vars'));
        add_action('template_redirect', array($this, 'template_redirect'));
    }

    /**
     * Adicionar regras de reescrita para URLs personalizadas
     */
    public function add_rewrite_rules()
    {
        add_rewrite_rule('^my-account/edit-profile/?$', 'index.php?cas_page=edit-profile', 'top');
        add_rewrite_rule('^my-account/edit-password/?$', 'index.php?cas_page=edit-password', 'top');
    }

    /**
     * Adicionar query vars
     */
    public function add_query_vars($vars)
    {
        $vars[] = 'cas_page';
        return $vars;
    }

    /**
     * Template redirect para páginas personalizadas
     */
    public function template_redirect()
    {
        $cas_page = get_query_var('cas_page');

        if ($cas_page) {
            if (!is_user_logged_in()) {
                wp_redirect(wp_login_url());
                exit;
            }

            get_header();

            echo '<div class="container" style="padding: 2rem 0;">';

            switch ($cas_page) {
                case 'edit-profile':
                    echo do_shortcode('[account_edit_profile standalone="true"]');
                    break;
                case 'edit-address':
                    echo do_shortcode('[account_edit_address standalone="true"]');
                    break;
                case 'edit-password':
                    echo do_shortcode('[account_edit_password standalone="true"]');
                    break;
            }

            echo '</div>';

            get_footer();
            exit;
        }
    }

    /**
     * Flush rewrite rules
     */
    public static function flush_rewrite_rules()
    {
        $instance = self::get_instance();
        $instance->add_rewrite_rules();
        flush_rewrite_rules();
    }
}
