<?php
/**
 * Plugin Name: ArchGTi MundoM Core
 * Description: Design System, componentes e configuração visual versionada para o Mundo Masculino.
 * Version: 1.2.0-alpha.45
 * Author: ArchGTi / Cainhooow
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;
define('ARCHGTI_MUNDOM_VERSION', '1.2.0-alpha.45');
define('ARCHGTI_MUNDOM_FILE', __FILE__);
define('ARCHGTI_MUNDOM_DIR', __DIR__ . '/');
spl_autoload_register(static function ($class) {
    $prefix = 'ArchGTi\\MundoM\\Core\\';
    if (str_starts_with($class, $prefix)) {
        $file = ARCHGTI_MUNDOM_DIR . 'src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require_once $file;
    }
});
function archgti_mundom(): \ArchGTi\MundoM\Core\Runtime {
    return \ArchGTi\MundoM\Core\Runtime::instance();
}
register_activation_hook(__FILE__, static function () {
    get_role('administrator')?->add_cap('manage_archgti_mundom');
    archgti_mundom()->boot();
    archgti_mundom()->config()->initialize();
});
if (did_action('plugins_loaded')) archgti_mundom()->boot();
else add_action('plugins_loaded', static fn() => archgti_mundom()->boot(), 20);
