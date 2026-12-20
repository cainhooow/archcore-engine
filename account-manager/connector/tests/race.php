<?php
// Um participante de corrida no WordPress real (MariaDB real). Chamado em paralelo pelo run-identity-race.sh.
// Uso: php race.php <modo> <índice> <instante-de-partida-epoch-segundos> [estado]
//   save    : primeira gravação do segredo do Google (com MM_IDENTITY_KEY definida) — imprime "saved"
//   secret  : criação/leitura do segredo interno — imprime o valor lido (deve ser igual em todos)
//   consume : consumo de um estado de uso único — imprime "won" ou "lost"
//   verify  : estado do segredo do Google (ok/ilegivel/...)   mkstate : cria um estado de teste e imprime o valor
declare(strict_types=1);
$wpLoad = getenv("MMID_WP") ?: "/var/www/html/wp-load.php"; // nome próprio: não sobrescrever o global $wp do WordPress
define("WP_USE_THEMES", false); require $wpLoad;
$d = WP_PLUGIN_DIR . '/account-manager';
require_once $d . '/engine/vendor/autoload.php'; require_once $d . '/connector/WpdbStore.php'; require_once $d . '/connector/Account.php';
require_once $d . '/connector/Mfa.php'; require_once $d . '/connector/External.php'; require_once $d . '/connector/Connector.php';
use MundoMasculino\Identity\Wp\{Connector, External};
[, $mode, $idx, $start] = array_pad($argv, 4, '0'); $state = $argv[4] ?? '';
while (time() < (int)$start) usleep(2000); /* barreira: todos partem juntos */
usleep(random_int(0, 40000));
try {
    if ($mode === 'save') { External::save(false, '123456789-r' . $idx . '.apps.googleusercontent.com', 'GOCSPX-race-secret-' . $idx . '-' . str_repeat('x', 12), 'race'); echo "saved\n"; }
    elseif ($mode === 'secret') { echo Connector::internalSecret(), "\n"; }
    elseif ($mode === 'consume') { echo External::consumeState($state) !== null ? "won\n" : "lost\n"; }
    elseif ($mode === 'verify') { echo External::secretState(), "\n"; }
    elseif ($mode === 'mkstate') { global $wpdb; $st = bin2hex(random_bytes(32)); $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", 'mm_g_' . hash('sha256', $st), wp_json_encode(['n' => 'n', 'p' => 'login', 'row' => '', 'to' => '', 'exp' => time() + 600]))); echo $st, "\n"; }
} catch (\Throwable $t) { echo 'ERR ', get_class($t), ': ', $t->getMessage(), "\n"; exit(2); }
