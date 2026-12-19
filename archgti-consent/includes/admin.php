<?php
defined('ABSPATH') || exit;

function agco_save($input)
{
    $old = agco_settings();
    $rules = [];
    foreach (array_keys(agco_categories()) as $category) $rules[$category] = sanitize_textarea_field((string) ($input['rules'][$category] ?? ''));
    $enabled = empty($input['enabled']) ? '' : '1';
    update_option('agco_settings', [
        'enabled' => $enabled,
        // Nova versão pede a escolha de novo.
        'policy' => (int) $old['policy'] + (empty($input['renew']) ? 0 : 1),
        'days' => min(390, max(30, (int) ($input['days'] ?? 180))),
        'title' => sanitize_text_field((string) ($input['title'] ?? '')) ?: $old['title'],
        'text' => sanitize_textarea_field((string) ($input['text'] ?? '')) ?: $old['text'],
        'gtm' => 'both' === ($input['gtm'] ?? '') ? 'both' : 'analytics',
        'rules' => $rules,
        'since' => $enabled && !$old['enabled'] ? time() : (int) $old['since'],
    ], true);
    do_action('litespeed_purge_all');
}

add_action('admin_post_agco_save', static function () {
    if (!current_user_can('manage_options')) wp_die('Sem permissão.', '', ['response' => 403]);
    check_admin_referer('agco_save');
    agco_save(wp_unslash($_POST));
    wp_safe_redirect(add_query_arg('agco_saved', '1', wp_get_referer() ?: admin_url('options-general.php?page=agco')));
    exit;
});

function agco_admin()
{
    if (!current_user_can('manage_options')) return;
    $s = agco_settings();
    echo '<header class="ap-section-heading"><h1>Consentimento e privacidade</h1></header>';
    if (!empty($_GET['agco_saved'])) echo '<div class="notice notice-success"><p>Configurações salvas.</p></div>';
    if (!get_privacy_policy_url()) echo '<div class="notice notice-warning"><p>Nenhuma política de privacidade publicada: o card ficará sem o link.</p></div>';
    echo '<section class="ap-card"><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="agco_save">';
    wp_nonce_field('agco_save');
    echo '<p><label><input type="checkbox" name="enabled" value="1"' . checked($s['enabled'], '1', false) . '> Ativar o card e o bloqueio de coleta opcional</label></p>';
    echo '<p><label>Título<br><input type="text" class="regular-text" name="title" value="' . esc_attr($s['title']) . '"></label></p>';
    echo '<p><label>Texto<br><textarea class="large-text" rows="3" name="text">' . esc_textarea($s['text']) . '</textarea></label></p>';
    echo '<p><label>Validade da escolha (dias) <input type="number" min="30" max="390" name="days" value="' . (int) $s['days'] . '"></label></p>';
    echo '<p><label>Google Tag Manager carrega com <select name="gtm"><option value="both"' . selected($s['gtm'], 'both', false) . '>medição e publicidade permitidas</option><option value="analytics"' . selected($s['gtm'], 'analytics', false) . '>apenas medição (confira antes as tags do contêiner)</option></select></label></p>';
    echo '<p><label><input type="checkbox" name="renew" value="1"> Pedir a escolha de novo a todos (versão atual: ' . (int) $s['policy'] . ')</label></p>';
    echo '<h2>Scripts adicionais por categoria</h2><p>Um trecho do endereço ou do código por linha.</p>';
    foreach (agco_categories() as $key => [$label, $description]) {
        echo '<p><label><strong>' . esc_html($label) . '</strong> — ' . esc_html($description) . '<br><textarea class="large-text code" rows="2" name="rules[' . esc_attr($key) . ']">' . esc_textarea($s['rules'][$key] ?? '') . '</textarea></label></p>';
    }
    echo '<p><button class="button button-primary">Salvar</button></p></form></section>';
}

add_action('archpanel/register', static function ($registry) {
    $registry->route('consent', ['label' => 'Consentimento', 'capability' => 'manage_options', 'icon' => 'settings', 'owner' => 'archgti-consent', 'render' => 'agco_admin']);
});
add_action('admin_menu', static function () {
    add_options_page('Consentimento', 'Consentimento', 'manage_options', 'agco', static function () {
        echo '<div class="wrap">';
        agco_admin();
        echo '</div>';
    });
});
