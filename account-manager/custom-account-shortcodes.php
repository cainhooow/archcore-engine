<?php

/**
 * Plugin Name: Custom Account Shortcodes Enhanced
 * Description: Fornece shortcodes para editar perfil, senha e endereços com suporte a modais e páginas individuais.
 * Version: 2.5.3
 * Requires PHP: 8.2
 * Author: Cainhooow
 * Requires Plugins: woocommerce, modal-api
 * Text Domain: custom-account-shortcodes
 */

if (!defined('ABSPATH')) {
    exit;
}

// Optional Core adapter: existing frontend remains functional when Core is inactive.
require_once __DIR__ . '/includes/core-integration.php';


// Definir constantes do plugin
define('CAS_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('CAS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('CAS_VERSION', '2.5.3');

/**
 * Classe principal do plugin
 */
class CustomAccountShortcodes
{
    /**
     * Instância única (Singleton)
     */
    private static $instance = null;

    /**
     * Construtor privado
     */
    private function __construct()
    {
        $this->load_dependencies();
        $this->init_hooks();
    }

    /**
     * Obter instância única
     */
    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Carregar dependências
     */
    private function load_dependencies()
    {
        require_once CAS_PLUGIN_PATH . 'includes/class-cas-assets.php';
        require_once CAS_PLUGIN_PATH . 'includes/class-cas-rewrite-rules.php';
        require_once CAS_PLUGIN_PATH . 'includes/class-cas-shortcodes.php';
        require_once CAS_PLUGIN_PATH . 'includes/class-cas-ajax.php';
        require_once CAS_PLUGIN_PATH . 'includes/class-cas-account-forms.php';
    }

    /**
     * Inicializar hooks
     */
    private function init_hooks()
    {
        // Ativação e desativação
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, 'cas_flush_rewrite_rules_deactivation');

        // Inicializar componentes
        add_action('init', array($this, 'init_components'));
    }

    /**
     * Inicializar componentes
     */
    public function init_components()
    {
        add_action('template_redirect', array('CAS_Account_Forms', 'process'), 1);
        CAS_Assets::get_instance();
        CAS_Rewrite_Rules::get_instance();
        CAS_Shortcodes::get_instance();
        CAS_Ajax::get_instance();
    }

    /**
     * Ativação do plugin
     */
    public function activate()
    {
        CAS_Rewrite_Rules::flush_rewrite_rules();
    }
}

/**
 * Função para desativação
 */
function cas_flush_rewrite_rules_deactivation()
{
    flush_rewrite_rules();
}

/**
 * Inicializar o plugin
 */
function cas_init()
{
    CustomAccountShortcodes::get_instance();
}

// Inicializar o plugin
add_action('plugins_loaded', 'cas_init');

/* MUNDO-229: conector do motor de identidade. Só liga se a opção mm_identity_mode for shadow/enforce (padrão: off = nenhuma mudança). */
add_action('plugins_loaded', static function () {
    $auto = __DIR__ . '/engine/vendor/autoload.php';
    if (!is_file($auto) || !is_file(__DIR__ . '/connector/Connector.php') || get_option('mm_identity_mode', 'off') === 'off') return;
    require_once $auto; require_once __DIR__ . '/connector/WpdbStore.php'; require_once __DIR__ . '/connector/Account.php'; require_once __DIR__ . '/connector/Mfa.php'; require_once __DIR__ . '/connector/External.php'; require_once __DIR__ . '/connector/Connector.php';
    \MundoMasculino\Identity\Wp\Connector::boot();
}, 20);
