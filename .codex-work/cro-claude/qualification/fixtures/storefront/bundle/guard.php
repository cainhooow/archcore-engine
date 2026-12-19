<?php
// Laboratório: nenhum e-mail sai, nenhuma requisição externa.
add_filter('pre_wp_mail', static function ($r, $a) { file_put_contents('/tmp/lab-mail.log', wp_json_encode([$a['to'], $a['subject']]) . "\n", FILE_APPEND); return true; }, 10, 2);
add_filter('pre_http_request', static fn() => new WP_Error('lab_network', 'Rede externa bloqueada'), PHP_INT_MAX);
if (!defined('DISABLE_WP_CRON')) define('DISABLE_WP_CRON', true);
add_action('after_setup_theme', static fn() => register_nav_menus(['principal' => 'Principal']));
// Ofertas de atualização do laboratório: só existem depois de updates-setup.php e enquanto não aplicadas.
function lab_update_offer($value, string $kind) {
    $lab = get_option('lab_updates');
    if (!$lab) return $value;
    $value = is_object($value) ? $value : (object) ['last_checked' => time()];
    $value->last_checked = time();
    $dir = WP_CONTENT_DIR . '/lab-updates';
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    if ($kind === 'plugins') {
        $file = 'lab-atualizavel/lab-atualizavel.php';
        $value->response = []; $value->translations = [];
        if (get_plugin_data(WP_PLUGIN_DIR . '/' . $file, false, false)['Version'] === '1.0') $value->response[$file] = (object) ['slug' => 'lab-atualizavel', 'plugin' => $file, 'new_version' => '2.0', 'package' => "$dir/plugin.zip"];
        if (!file_exists(WP_LANG_DIR . '/plugins/lab-atualizavel-pt_BR.mo')) $value->translations[] = ['type' => 'plugin', 'slug' => 'lab-atualizavel', 'language' => 'pt_BR', 'version' => '1.0', 'updated' => '2030-01-01 00:00:00', 'package' => "$dir/lang.zip", 'autoupdate' => false];
    } elseif ($kind === 'themes') {
        wp_clean_themes_cache(false);
        $value->response = wp_get_theme('lab-tema')->get('Version') === '1.0' ? ['lab-tema' => ['theme' => 'lab-tema', 'new_version' => '2.0', 'package' => "$dir/theme.zip", 'url' => '']] : [];
        $value->translations = [];
    } else {
        $current = trim((string) preg_replace("/.*\\\$wp_version = '([^']+)'.*/s", '$1', file_get_contents(ABSPATH . 'wp-includes/version.php')));
        $value->version_checked = $current; $value->translations = [];
        $value->updates = $current === $lab['from'] ? [(object) ['response' => 'upgrade', 'current' => $lab['core'], 'version' => $lab['core'], 'locale' => 'en_US', 'php_version' => '7.4', 'mysql_version' => '5.5.5', 'new_bundled' => '6.7', 'partial_version' => '', 'download' => "$dir/core.zip",
            'packages' => (object) ['full' => "$dir/core.zip", 'no_content' => '', 'new_bundled' => '', 'partial' => '', 'rollback' => '']]] : [];
    }
    return $value;
}
foreach (['plugins', 'themes', 'core'] as $lab_kind) add_filter('pre_site_transient_update_' . $lab_kind, static fn($v) => get_option('lab_updates') ? lab_update_offer(null, $lab_kind) : $v);
// Medição: consultas ao banco gastas em cada resposta REST do painel.
add_filter('rest_post_dispatch', static function ($r) { $r->header('X-Lab-Queries', (string) get_num_queries()); return $r; }, 99);
