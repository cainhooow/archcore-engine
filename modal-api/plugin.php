<?php

/**
 * Plugin Name: Modal API
 * Description: API de modais estilizados para integração com outros plugins wordpress
 * Version: 1.2.1
 * Author: ArchGTi/Cainhooow
 * License: MIT
 * Text Domain: modal-api
 */

if (!defined('ABSPATH')) {
    exit;
}

// Optional Core adapter: existing frontend remains functional when Core is inactive.
require_once __DIR__ . '/includes/core-integration.php';


class MODAL_API
{
    private static $instance = null;

    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function __construct()
    {
        add_filter('wp_dark_mode_excluded_elements', [$this, 'dark_mode_exclusions']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_footer', [$this, 'render_modal_container']);
        add_action('admin_footer', [$this, 'render_modal_container']);
    }

    public function dark_mode_exclusions($selectors)
    {
        $own = '.modal-api-overlay, .archgti-modal, .archgti-modal *';
        return is_string($selectors) && trim($selectors) !== '' ? $selectors . ', ' . $own : $own;
    }

    public function enqueue_assets()
    {
        wp_enqueue_style(
            'modal-api-styles',
            plugin_dir_url(__FILE__) . 'assets/css/modal-api.css',
            [],
            '1.2.0'
        );

        wp_enqueue_script(
            'modal-api-sanitizer',
            plugin_dir_url(__FILE__) . 'assets/js/vendor/purify.min.js',
            [],
            '3.5.0',
            ['strategy' => 'defer', 'in_footer' => true]
        );

        wp_enqueue_script(
            'modal-api-script',
            plugin_dir_url(__FILE__) . 'assets/js/modal-api.js',
            ['jquery', 'modal-api-sanitizer'],
            '1.2.1',
            ['strategy' => 'defer', 'in_footer' => true]
        );
    }

    public function render_modal_container()
    {
        echo '<div id="modal-api-root"></div>';
    }
}

MODAL_API::get_instance();

/**
 * Função helper para outros plugins usarem
 * 
 * Exemplo de uso:
 * 
 * modal_api_create([
 *     'id' => 'meu-modal',
 *     'title' => 'Título do Modal',
 *     'body' => '<p>Conteúdo do modal</p>',
 *     'footer' => '<button type="button" class="my-close">Fechar</button>'
 * ]);
 */
function modal_api_create($args = [])
{
    $defaults = [
        'id' => 'modal-' . uniqid(),
        'title' => '',
        'body' => '',
        'footer' => '',
        'width' => 'var(--ag-modal-width,600px)',
        'show_close' => true
    ];

    $args = wp_parse_args($args, $defaults);
    $args['id'] = (string) $args['id'];
    $json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    ob_start();
?>

    <script>
        jQuery(document).ready(function($) {
            ModalAPI.create({
                id: <?php echo wp_json_encode($args['id'], $json_flags); ?>,
                title: <?php echo wp_json_encode($args['title'], $json_flags); ?>,
                body: <?php echo wp_json_encode($args['body'], $json_flags); ?>,
                footer: <?php echo wp_json_encode($args['footer'], $json_flags); ?>,
                width: <?php echo wp_json_encode($args['width'], $json_flags); ?>,
                showClose: <?php echo $args['show_close'] ? 'true' : 'false'; ?>
            })
        })
    </script>
<?php
    echo ob_get_clean();
}
