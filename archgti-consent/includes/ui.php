<?php
defined('ABSPATH') || exit;

function agco_config()
{
    $s = agco_settings();
    $ga = (array) get_option('agce_ga4', []);
    return [
        'cookie' => AGCO_COOKIE, 'policy' => (int) $s['policy'], 'days' => (int) $s['days'], 'gtm' => 'both' === $s['gtm'] ? 'both' : 'analytics',
        'ga' => (string) ($ga['id'] ?? ''), 'title' => $s['title'], 'text' => $s['text'],
        'privacy' => (string) get_privacy_policy_url(), 'categories' => agco_categories(),
    ];
}

/* No <head>, sem adiamento: outros scripts consultam window.agco antes de gravar ou enviar algo. */
add_action('wp_head', static function () {
    if (!agco_enabled()) return;
    echo '<script id="agco-config" data-no-optimize="1" data-no-defer="1">window.agcoConfig=' . wp_json_encode(agco_config(), JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
    echo '<script id="agco-js" data-no-optimize="1" data-no-defer="1" src="' . esc_url(plugins_url('assets/consent.js', AGCO_FILE) . '?ver=' . AGCO_VERSION) . '"></script>';
}, 1);
add_action('wp_enqueue_scripts', static function () {
    if (agco_enabled()) wp_enqueue_style('agco', plugins_url('assets/consent.css', AGCO_FILE), [], AGCO_VERSION);
});

function agco_preferences_link()
{
    return agco_enabled() ? '<a class="agco-open" href="#preferencias-de-cookies">Preferências de cookies</a>' : '';
}
add_shortcode('agco_preferencias', 'agco_preferences_link');
/* A retirada do consentimento precisa estar sempre ao alcance, mesmo sem o shortcode no rodapé. */
add_action('wp_footer', static function () {
    if (agco_enabled()) echo '<p class="agco-foot">' . agco_preferences_link() . '</p>';
}, 50);
