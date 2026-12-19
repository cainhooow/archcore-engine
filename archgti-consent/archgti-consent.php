<?php
/**
 * Plugin Name: ArchGTi Consent
 * Description: Consentimento de cookies e coleta de dados (Google Consent Mode v2, modo básico), com bloqueio no navegador e no servidor.
 * Version: 0.2.3
 * Author: Cainhooow
 * Author URI: https://archgti.com.br
 * Requires PHP: 8.0
 * Text Domain: archgti-consent
 */

defined('ABSPATH') || exit;

define('AGCO_VERSION', '0.2.3');
define('AGCO_FILE', __FILE__);

require __DIR__ . '/includes/state.php';
require __DIR__ . '/includes/gate.php';
require __DIR__ . '/includes/server.php';
require __DIR__ . '/includes/ui.php';
require __DIR__ . '/includes/admin.php';
