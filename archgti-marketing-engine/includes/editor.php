<?php
/** Telas "Modelos" e editor visual dentro da área Marketing, e os recursos carregados somente nelas. */

defined('ABSPATH') || exit;

function agme_editor_screen()
{
    if (!is_admin() || ($_GET['page'] ?? '') !== 'archgti-panel' || ($_GET['route'] ?? '') !== 'marketing') return '';
    $view = isset($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : '';
    return in_array($view, ['templates', 'editor'], true) ? $view : '';
}

/* Automações e segmentos: recursos carregados somente nessas duas telas. */
add_action('admin_enqueue_scripts', static function () {
    if (!is_admin() || ($_GET['page'] ?? '') !== 'archgti-panel' || ($_GET['route'] ?? '') !== 'marketing' || !in_array($_GET['view'] ?? '', ['automations', 'segments'], true) || !current_user_can(AGME_CAP)) return;
    $url = static function ($f) { return plugins_url("assets/$f", dirname(__DIR__) . '/archgti-marketing-engine.php'); };
    wp_enqueue_style('agme-flow', $url('flow.css'), [], AGME_VERSION);
    wp_enqueue_script('agme-flow-panels', $url('flow-panels.js'), [], AGME_VERSION, true);
    wp_enqueue_script('agme-flow', $url('flow.js'), ['agme-flow-panels'], AGME_VERSION, true);
    wp_add_inline_script('agme-flow', 'window.AGMEFlow=' . wp_json_encode(['rest' => rest_url('agme/v1'), 'nonce' => wp_create_nonce('wp_rest'), 'id' => absint($_GET['id'] ?? 0),
        'listUrl' => agme_panel_url('automations'), 'editorUrl' => agme_panel_url('automations', ['id' => '__ID__']), 'templatesUrl' => agme_panel_url('templates')], JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
}, 20);

add_action('admin_enqueue_scripts', static function () {
    $view = agme_editor_screen();
    if (!$view || !current_user_can(AGME_CAP)) return;
    $url = static function ($f) { return plugins_url("assets/$f", dirname(__DIR__) . '/archgti-marketing-engine.php'); };
    $template = 'editor' === $view ? absint($_GET['id'] ?? 0) : 0;
    $deps = ['agme-sortable'];
    if ($template) {
        wp_enqueue_media();
        if (wp_script_is('archpanel-media-picker', 'registered')) $deps[] = 'archpanel-media-picker';
    }
    wp_enqueue_style('agme-editor', $url('editor.css'), [], AGME_VERSION);
    wp_register_script('agme-sortable', $url('vendor/sortable.min.js'), [], '1.15.7', true);
    wp_enqueue_script('agme-editor', $url('editor.js'), $deps, AGME_VERSION, true);
    $brand = agme_brand();
    $starters = [];
    foreach (agme_starters() as $slug => $s) $starters[] = ['slug' => $slug, 'name' => $s['name']];
    wp_add_inline_script('agme-editor', 'window.AGMEEditor=' . wp_json_encode([
        'rest' => rest_url('agme/v1'), 'nonce' => wp_create_nonce('wp_rest'), 'template' => $template,
        'types' => agme_block_types(), 'textVars' => AGME_TEXT_VARS, 'urlVars' => AGME_URL_VARS, 'kinds' => AGME_KINDS, 'starters' => $starters,
        'fonts' => array_keys(AGME_FONTS), 'brand' => array_intersect_key($brand, array_flip(['bg', 'surface', 'text', 'muted', 'accent', 'on_accent'])),
        'recipients' => array_values(agme_test_recipients()),
        'listUrl' => agme_panel_url('templates'), 'editorUrl' => agme_panel_url('editor', ['id' => '__ID__']),
    ], JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
}, 20); // depois da ArchPanel, que registra o seletor de mídia compartilhado

function agme_view_templates()
{
    agme_seed_templates();
    echo '<div id="agme-app"><p>Carregando…</p><noscript>Os modelos precisam de JavaScript.</noscript></div>';
}

function agme_view_editor()
{
    echo '<div id="agme-app"><p>Carregando o editor…</p><noscript>O editor precisa de JavaScript.</noscript></div>';
}
